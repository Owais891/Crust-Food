<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/tests/order_payment_status_test.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/functions.php';

$cases = [
    'fully paid order' => [2750, 2750, 'paid'],
    'partial outstanding balance' => [2750, 1000, 'failed'],
    'fully refunded order' => [2750, 0, 'refunded'],
    'negative net paid treated as refunded' => [2750, -100, 'refunded'],
];

$failed = 0;
foreach ($cases as $label => [$total, $netPaid, $expected]) {
    $actual = order_payment_status($total, $netPaid);
    if ($actual !== $expected) {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}; expected {$expected}, got {$actual}\n");
        continue;
    }
    echo "PASS: {$label}\n";
}

exit($failed === 0 ? 0 : 1);
