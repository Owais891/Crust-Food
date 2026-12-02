<?php
/**
 * Role-based access check.
 * Include AFTER auth_check.php.
 *
 * Usage:
 *   $required = 'food.manage';
 *   require_once __DIR__ . '/../../includes/role_check.php';
 */
if (!function_exists('can') || !is_logged_in()) {
    redirect(BASE_URL . '/auth/login.php');
}
if (!can($required)) {
    http_response_code(403);
    die('<div style="font-family:sans-serif;text-align:center;padding:60px;">
          <h2>403 - Access Denied</h2>
          <p>You do not have permission (<b>' . htmlspecialchars($required) . '</b>) to access this page.</p>
          <a href="' . BASE_URL . '/admin/dashboard/" style="color:#F5C400;font-weight:bold;">Back to Dashboard</a>
        </div>');
}
