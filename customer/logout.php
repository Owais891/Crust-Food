<?php
/**
 * CRUST FOOD - Customer logout.
 * Clears the customer session (preserving any staff session) and
 * redirects back to the customer home page.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_customer_logged_in()) {
    $cust = current_customer();
    log_activity('Customer Logout', 'auth', 'Customer logged out: ' . ($cust['email'] ?? ''));
    unset($_SESSION['customer_id']);
    set_flash('success', 'You have been logged out. See you soon!');
}

redirect(BASE_URL . '/customer/index.php');
?>
