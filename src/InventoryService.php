<?php
declare(strict_types=1);

final class InventoryService
{
    private mysqli $db;

    /** @var string[] */
    private array $channels = ['shopify', 'amazon', 'ebay'];

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    /**
     * Atomically reserves stock for an incoming marketplace order
     * and enqueues outbound stock updates for all connected channels.
     *
     * @return array{status: string, message: string, available_after?: int}
     */
    public function allocateOrder(
        string $marketplace,
        string $externalOrderId,
        string $sku,
        int $qty
    ): array {
        if ($qty <= 0) {
            throw new InvalidArgumentException('Quantity must be greater than zero.');
        }

        $this->db->begin_transaction();

        try {
            // 1. Lock the SKU row to prevent concurrent overselling across webhooks
            $stmt = $this->db->prepare(
                'SELECT id, qty_on_hand, qty_reserved FROM products WHERE sku = ? FOR UPDATE'
            );
            $stmt->bind_param('s', $sku);
            $stmt->execute();
            $product = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$product) {
                $this->db->rollback();
                return ['status' => 'error', 'message' => "Unknown SKU: {$sku}"];
            }

            $productId = (int)$product['id'];

            // 2. Idempotency check: ignore duplicate webhook deliveries
            $dupStmt = $this->db->prepare(
                'SELECT id FROM order_allocations
                 WHERE marketplace = ? AND external_order_id = ? AND product_id = ?
                 LIMIT 1'
            );
            $dupStmt->bind_param('ssi', $marketplace, $externalOrderId, $productId);
            $dupStmt->execute();
            $existing = $dupStmt->get_result()->fetch_assoc();
            $dupStmt->close();

            if ($existing) {
                $this->db->commit();
                return ['status' => 'duplicate', 'message' => 'Order already allocated.'];
            }

            // 3. Verify sellable stock
            $available = (int)$product['qty_on_hand'] - (int)$product['qty_reserved'];
            if ($available < $qty) {
                $this->db->rollback();
                return [
                    'status' => 'insufficient_stock',
                    'message' => "Requested {$qty}, only {$available} available for {$sku}."
                ];
            }

            // 4. Update reserved count
            $newReserved = (int)$product['qty_reserved'] + $qty;
            $updStmt = $this->db->prepare(
                'UPDATE products SET qty_reserved = ? WHERE id = ?'
            );
            $updStmt->bind_param('ii', $newReserved, $productId);
            $updStmt->execute();
            $updStmt->close();

            // 5. Record allocation
            $allocStmt = $this->db->prepare(
                'INSERT INTO order_allocations (marketplace, external_order_id, product_id, qty)
                 VALUES (?, ?, ?, ?)'
            );
            $allocStmt->bind_param('ssii', $marketplace, $externalOrderId, $productId, $qty);
            $allocStmt->execute();
            $allocStmt->close();

            // 6. Enqueue outbound sync jobs for all marketplaces
            $availableAfter = (int)$product['qty_on_hand'] - $newReserved;
            $queueStmt = $this->db->prepare(
                'INSERT INTO inventory_sync_queue (product_id, target_channel, available_qty)
                 VALUES (?, ?, ?)'
            );

            foreach ($this->channels as $channel) {
                $queueStmt->bind_param('isi', $productId, $channel, $availableAfter);
                $queueStmt->execute();
            }
            $queueStmt->close();

            $this->db->commit();

            return [
                'status' => 'allocated',
                'message' => 'Stock reserved and marketplace sync queued.',
                'available_after' => $availableAfter,
            ];
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }
}
