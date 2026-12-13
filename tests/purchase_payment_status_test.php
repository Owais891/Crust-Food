<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/admin/purchases/view.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/functions.php';

$cases = [
    'unpaid purchase' => [600, 0, 'unpaid'],
    'partially paid purchase' => [600, 200, 'partial'],
    'fully paid purchase' => [600, 600, 'paid'],
    'rounding to paid' => [600, 600.001, 'paid'],
    'zero total purchase' => [0, 0, 'paid'],
];

$failed = 0;
foreach ($cases as $label => [$total, $paid, $expected]) {
    $actual = purchase_payment_status($total, $paid);
    if ($actual !== $expected) {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}; expected {$expected}, got {$actual}\n");
        continue;
    }
    echo "PASS: {$label}\n";
}

exit($failed === 0 ? 0 : 1);
