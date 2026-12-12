<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/admin/dashboard/index.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/functions.php';

$validCases = [
    'fixed discount' => [400, 50, 'fixed', 50.0],
    'percentage discount' => [400, 10, 'percent', 40.0],
    'decimal percentage rounded to cents' => [333.33, 12.5, 'percent', 41.67],
    'full percentage discount' => [250, 100, 'percent', 250.0],
    'zero discount' => [250, 0, 'fixed', 0.0],
];

$failed = 0;
foreach ($validCases as $label => [$subtotal, $value, $type, $expected]) {
    $actual = calculate_order_discount($subtotal, $value, $type);
    if (abs($actual - $expected) > 0.000001) {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
        continue;
    }
    echo "PASS: {$label}\n";
}

$invalidCases = [
    'negative discount' => [400, -1, 'fixed'],
    'fixed discount above subtotal' => [400, 401, 'fixed'],
    'percentage above 100' => [400, 100.01, 'percent'],
    'unsupported discount type' => [400, 10, 'other'],
    'more than two decimal places' => [400, 1.234, 'fixed'],
    'non-numeric discount' => [400, 'invalid', 'fixed'],
];

foreach ($invalidCases as $label => [$subtotal, $value, $type]) {
    try {
        calculate_order_discount($subtotal, $value, $type);
        $failed++;
        fwrite(STDERR, "FAIL: {$label} was accepted\n");
    } catch (InvalidArgumentException $e) {
        echo "PASS: {$label} rejected\n";
    }
}

exit($failed === 0 ? 0 : 1);
