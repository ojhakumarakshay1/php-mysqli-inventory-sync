<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/InventoryService.php';

function assertSame(mixed $expected, mixed $actual, string $label): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL [{$label}]: Expected " . var_export($expected, true) . ", got " . var_export($actual, true) . "\n");
        exit(1);
    }
    echo "PASS [{$label}]\n";
}

$db = getDbConnection();
$service = new InventoryService($db);

// Reset fixture state
$db->query("DELETE FROM inventory_sync_queue");
$db->query("DELETE FROM order_allocations");
$db->query("UPDATE products SET qty_on_hand = 5, qty_reserved = 0 WHERE sku = 'MERAKI-MR46-HW'");

// Test 1: Normal allocation
$res1 = $service->allocateOrder('shopify', 'ORD-1001', 'MERAKI-MR46-HW', 3);
assertSame('allocated', $res1['status'], 'Allocates available stock');
assertSame(2, $res1['available_after'], 'Calculates remaining stock accurately');

// Test 2: Idempotency on duplicate webhook
$res2 = $service->allocateOrder('shopify', 'ORD-1001', 'MERAKI-MR46-HW', 3);
assertSame('duplicate', $res2['status'], 'Prevents double-deduction on duplicate webhook');

// Test 3: Oversell protection
$res3 = $service->allocateOrder('ebay', 'EBAY-999', 'MERAKI-MR46-HW', 3);
assertSame('insufficient_stock', $res3['status'], 'Blocks overselling when only 2 remain');

echo "\nAll tests passed.\n";
