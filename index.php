<?php
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

if (!is_logged_in()) {
    redirect(BASE_URL . '/auth/login.php');
}

if (!can('dashboard.view') && can('orders.manage')) {
    redirect(BASE_URL . '/admin/orders/create.php');
}

redirect(BASE_URL . '/admin/dashboard/');
