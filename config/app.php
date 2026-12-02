<?php
/**
 * CRUST FOOD - Application Configuration
 */
require_once __DIR__ . '/constants.php';

// Application meta
define('APP_NAME', 'CRUST FOOD');
define('APP_TAGLINE', 'Restaurant Management System');
define('APP_VERSION', '1.0.0');

// Determine base URL automatically so the project works whether placed
// in the XAMPP htdocs root or a sub-folder.
function app_base_url()
{
    $script = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    // Strip known sub-folders so that base URL points to project root
    $strip = ['/admin/dashboard', '/admin/users', '/admin/categories', '/admin/food-menu',
              '/admin/orders', '/admin/kitchen', '/admin/tables', '/admin/customers',
              '/admin/payments', '/admin/inventory', '/admin/suppliers', '/admin/purchases',
              '/admin/employees', '/admin/expenses', '/admin/delivery', '/admin/reports',
              '/admin/settings', '/admin', '/customer', '/auth', '/api/orders', '/api/menu',
              '/api/inventory', '/api/kitchen', '/api/payments', '/api'];
    foreach ($strip as $s) {
        if (substr($script, -strlen($s)) === $s) {
            $script = substr($script, 0, -strlen($s));
            break;
        }
    }
    $script = rtrim($script, '/');
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $protocol . '://' . $host . $script;
}

define('BASE_URL', app_base_url());
define('ASSETS_URL', BASE_URL . '/assets');
define('UPLOADS_URL', BASE_URL . '/uploads');

// Filesystem paths
define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . '/uploads');

// Session
define('SESSION_NAME', 'CRUST_FOOD_SESSION');
define('SESSION_LIFETIME', 7200); // 2 hours

// Defaults
define('DEFAULT_CURRENCY', 'PKR');
define('DEFAULT_CURRENCY_SYMBOL', 'Rs ');

// Timezone
date_default_timezone_set('Asia/Karachi');
