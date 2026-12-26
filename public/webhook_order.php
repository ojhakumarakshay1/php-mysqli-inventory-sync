<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/InventoryService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

$rawBody = file_get_contents('php://input');
$data = json_decode($rawBody ?: '', true);

if (!is_array($data) || empty($data['marketplace']) || empty($data['order_id']) || empty($data['sku']) || empty($data['qty'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON payload. Required: marketplace, order_id, sku, qty']);
    exit;
}

try {
    $db = getDbConnection();
    $service = new InventoryService($db);

    $result = $service->allocateOrder(
        trim((string)$data['marketplace']),
        trim((string)$data['order_id']),
        trim((string)$data['sku']),
        (int)$data['qty']
    );

    $code = match ($result['status']) {
        'allocated', 'duplicate' => 200,
        'insufficient_stock' => 409,
        default => 422,
    };

    http_response_code($code);
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    error_log('Webhook allocation error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}
