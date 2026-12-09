<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/tests/csrf_token_validation_test.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/functions.php';

$cases = [
    'matching non-empty token' => [str_repeat('a', 64), str_repeat('a', 64), true],
    'mismatched token' => [str_repeat('a', 64), str_repeat('b', 64), false],
    'missing session token' => ['', '', false],
    'missing submitted token' => [str_repeat('a', 64), '', false],
    'non-string submitted token' => [str_repeat('a', 64), ['token'], false],
    'non-string session token' => [['token'], str_repeat('a', 64), false],
];

$failed = 0;
foreach ($cases as $label => [$expected, $provided, $shouldPass]) {
    $passed = csrf_token_is_valid($expected, $provided) === $shouldPass;
    if (!$passed) {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
        continue;
    }
    echo "PASS: {$label}\n";
}

exit($failed === 0 ? 0 : 1);
