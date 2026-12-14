<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/tests/kds_status_workflow_test.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/constants.php';

$requiredSequence = ['pending', 'accepted', 'preparing', 'ready'];
$failed = 0;

foreach ($requiredSequence as $status) {
    if (!in_array($status, ORDER_STATUSES, true)) {
        fwrite(STDERR, "FAIL: missing order status {$status}\n");
        $failed++;
    } else {
        echo "PASS: order status {$status}\n";
    }
}

foreach (['served', 'completed', 'cancelled'] as $status) {
    if (!in_array($status, ORDER_STATUSES, true)) {
        fwrite(STDERR, "FAIL: missing terminal status {$status}\n");
        $failed++;
    } else {
        echo "PASS: order status {$status}\n";
    }
}

exit($failed === 0 ? 0 : 1);
