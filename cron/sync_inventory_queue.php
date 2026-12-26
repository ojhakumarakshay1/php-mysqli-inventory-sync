<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/MarketplaceSyncClient.php';

$db = getDbConnection();
$client = new MarketplaceSyncClient();
$batchSize = 25;
$maxAttempts = 5;

$db->begin_transaction();

// Lock due jobs so overlapping cron runs never process the same row
$select = $db->prepare(
    "SELECT q.id, q.target_channel, q.available_qty, q.attempts, p.sku
     FROM inventory_sync_queue q
     INNER JOIN products p ON p.id = q.product_id
     WHERE q.status = 'PENDING' AND q.next_attempt_at <= NOW()
     ORDER BY q.id ASC
     LIMIT ?
     FOR UPDATE SKIP LOCKED"
);
$select->bind_param('i', $batchSize);
$select->execute();
$jobs = $select->get_result()->fetch_all(MYSQLI_ASSOC);
$select->close();

if (empty($jobs)) {
    $db->commit();
    echo "[" . gmdate('c') . "] No pending inventory sync jobs.\n";
    exit(0);
}

$ids = array_column($jobs, 'id');
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$types = str_repeat('i', count($ids));

$markProcessing = $db->prepare(
    "UPDATE inventory_sync_queue SET status = 'PROCESSING' WHERE id IN ({$placeholders})"
);
$markProcessing->bind_param($types, ...$ids);
$markProcessing->execute();
$markProcessing->close();
$db->commit();

foreach ($jobs as $job) {
    $jobId = (int)$job['id'];
    $attempts = (int)$job['attempts'] + 1;

    try {
        $client->pushStockUpdate($job['target_channel'], $job['sku'], (int)$job['available_qty']);

        $done = $db->prepare(
            "UPDATE inventory_sync_queue SET status = 'SYNCED', attempts = ?, last_error = NULL WHERE id = ?"
        );
        $done->bind_param('ii', $attempts, $jobId);
        $done->execute();
        $done->close();

        echo "[SYNCED] Job #{$jobId} -> {$job['target_channel']} ({$job['sku']} = {$job['available_qty']})\n";
    } catch (Throwable $e) {
        $nextStatus = $attempts >= $maxAttempts ? 'FAILED' : 'PENDING';
        $backoffSeconds = (2 ** $attempts) * 30;
        $errMsg = substr($e->getMessage(), 0, 500);

        $fail = $db->prepare(
            "UPDATE inventory_sync_queue
             SET status = ?, attempts = ?, last_error = ?,
                 next_attempt_at = DATE_ADD(NOW(), INTERVAL ? SECOND)
             WHERE id = ?"
        );
        $fail->bind_param('sisii', $nextStatus, $attempts, $errMsg, $backoffSeconds, $jobId);
        $fail->execute();
        $fail->close();

        echo "[RETRY/FAIL] Job #{$jobId} attempt {$attempts}: {$errMsg}\n";
    }
}
