<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/tests/database_integrity_test.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$checks = [
    'No orphan order items' =>
        (int)$pdo->query("SELECT COUNT(*) FROM order_items oi LEFT JOIN orders o ON o.id=oi.order_id WHERE o.id IS NULL")->fetchColumn() === 0,
    'No orphan payments' =>
        (int)$pdo->query("SELECT COUNT(*) FROM payments p LEFT JOIN orders o ON o.id=p.order_id WHERE o.id IS NULL")->fetchColumn() === 0,
    'No negative order item quantities' =>
        (int)$pdo->query("SELECT COUNT(*) FROM order_items WHERE quantity < 0")->fetchColumn() === 0,
    'No negative order totals' =>
        (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE subtotal < 0 OR total < 0")->fetchColumn() === 0,
];

$failed = 0;
foreach ($checks as $label => $passed) {
    if ($passed) {
        echo "PASS: {$label}\n";
    } else {
        fwrite(STDERR, "FAIL: {$label}\n");
        $failed++;
    }
}

exit($failed === 0 ? 0 : 1);
