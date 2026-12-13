<?php
/**
 * CRUST FOOD - Advance tables through automatic status timers.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'tables.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

csrf_verify();

try {
    $changes = sync_expired_dine_in_tables(db());
    json_response([
        'success' => true,
        'changed' => array_sum($changes),
        'cleaning' => $changes['cleaning'],
        'available' => $changes['available'],
    ]);
} catch (Throwable $e) {
    error_log('Expired table sync failed: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Could not update expired tables.'], 500);
}
