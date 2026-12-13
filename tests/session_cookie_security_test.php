<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/auth/login.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['HTTPS'] = 'on';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../includes/functions.php';

$params = session_get_cookie_params();
$checks = [
    'session strict mode enabled' => ini_get('session.use_strict_mode') === '1',
    'session data lifetime matches configured cookie lifetime' =>
        (int)ini_get('session.gc_maxlifetime') === SESSION_LIFETIME,
    'session cookie uses configured lifetime' => $params['lifetime'] === SESSION_LIFETIME,
    'secure cookie enabled on HTTPS' => $params['secure'] === true,
    'HttpOnly cookie enabled' => $params['httponly'] === true,
    'SameSite Lax cookie configured' => strtolower($params['samesite'] ?? '') === 'lax',
];

$failed = 0;
foreach ($checks as $label => $passed) {
    if (!$passed) {
        $failed++;
        fwrite(STDERR, "FAIL: {$label}\n");
        continue;
    }
    echo "PASS: {$label}\n";
}

exit($failed === 0 ? 0 : 1);
