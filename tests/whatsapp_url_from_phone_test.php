<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/admin/settings/index.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/functions.php';

$cases = [
    'local Pakistani number' => ['0313-0538880', 'https://wa.me/923130538880'],
    'international number' => ['+92 313 053 8880', 'https://wa.me/923130538880'],
    'international dialing prefix' => ['0092 313 0538880', 'https://wa.me/923130538880'],
    'invalid number' => ['not a phone number', null],
    'empty number' => ['', null],
];

$failed = 0;
foreach ($cases as $label => [$phone, $expected]) {
    $actual = whatsapp_url_from_phone($phone);
    if ($actual !== $expected) {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
        continue;
    }
    echo "PASS: {$label}\n";
}

exit($failed === 0 ? 0 : 1);
