<?php
/**
 * CRUST FOOD - Logout
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    log_activity('Logout', 'auth', 'User logged out');
    session_unset();
    session_destroy();
}
redirect(BASE_URL . '/auth/login.php');
