<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/customer/login.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/functions.php';

$fallback = BASE_URL . '/customer/index.php';
$cases = [
    'same-origin absolute URL' => [
        BASE_URL . '/customer/orders.php',
        BASE_URL . '/customer/orders.php',
    ],
    'same-app root-relative path' => [
        '/crust-food/customer/checkout.php',
        '/crust-food/customer/checkout.php',
    ],
    'external absolute URL' => [
        'https://outside.example/collect',
        $fallback,
    ],
    'protocol-relative URL' => [
        '//outside.example/collect',
        $fallback,
    ],
    'path outside application base' => [
        '/another-app/customer/orders.php',
        $fallback,
    ],
    'non-string redirect value' => [
        ['https://outside.example/collect'],
        $fallback,
    ],
    'URL containing header line breaks' => [
        BASE_URL . "/customer/orders.php\r\nLocation: https://outside.example",
        $fallback,
    ],
];

$failed = 0;
foreach ($cases as $label => [$input, $expected]) {
    $actual = safe_local_redirect_url($input, $fallback);
    if ($actual !== $expected) {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
        continue;
    }
    echo "PASS: {$label}\n";
}

exit($failed === 0 ? 0 : 1);
