<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/tests/order_edit_schema_test.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$failed = 0;

$checks = [
    'orders support edit revisions' =>
        (bool)$pdo->query("SELECT 1 FROM information_schema.COLUMNS
                           WHERE TABLE_SCHEMA=DATABASE()
                             AND TABLE_NAME='orders'
                             AND COLUMN_NAME='edit_revision'")->fetchColumn(),
    'order items preserve original quantities' =>
        (bool)$pdo->query("SELECT 1 FROM information_schema.COLUMNS
                           WHERE TABLE_SCHEMA=DATABASE()
                             AND TABLE_NAME='order_items'
                             AND COLUMN_NAME='original_quantity'")->fetchColumn(),
    'order items preserve cancelled quantities' =>
        (bool)$pdo->query("SELECT 1 FROM information_schema.COLUMNS
                           WHERE TABLE_SCHEMA=DATABASE()
                             AND TABLE_NAME='order_items'
                             AND COLUMN_NAME='cancelled_quantity'")->fetchColumn(),
    'order modification audit table exists' =>
        (bool)$pdo->query("SELECT 1 FROM information_schema.TABLES
                           WHERE TABLE_SCHEMA=DATABASE()
                             AND TABLE_NAME='order_modifications'")->fetchColumn(),
];

foreach ($checks as $label => $passed) {
    if ($passed) {
        echo "PASS: {$label}\n";
    } else {
        fwrite(STDERR, "FAIL: {$label}\n");
        $failed++;
    }
}

exit($failed === 0 ? 0 : 1);
