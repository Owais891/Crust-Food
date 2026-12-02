<?php
/**
 * Authentication check for admin / staff pages.
 * Include this at the very top of every admin page.
 *
 * Usage:
 *   require_once __DIR__ . '/../../includes/auth_check.php';
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

if (!is_logged_in()) {
    $login_url = BASE_URL . '/auth/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? '');
    redirect($login_url);
}

// Block inactive users
$user = current_user();
if ($user && $user['status'] !== 'active') {
    session_destroy();
    redirect(BASE_URL . '/auth/login.php?error=inactive');
}
