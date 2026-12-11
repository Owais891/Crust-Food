<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/admin/orders/create.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/functions.php';

$fallback = BASE_URL . '/admin/dashboard/';
$cases = [
    'same-origin absolute URL' => [
        BASE_URL . '/admin/orders/',
        BASE_URL . '/admin/orders/',
    ],
    'same-app root-relative path' => [
        '/crust-food/admin/orders/create.php',
        '/crust-food/admin/orders/create.php',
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
        '/another-app/admin/orders/',
        $fallback,
    ],
    'non-string redirect value' => [
        ['https://outside.example/collect'],
        $fallback,
    ],
    'URL containing header line breaks' => [
        BASE_URL . "/admin/orders/\r\nLocation: https://outside.example",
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
