<?php
/**
 * CRUST FOOD - Project root router.
 *
 * The customer-facing website lives in /customer.
 * Admin / staff users access the system via /auth/login.php.
 *
 * Any request that hits the project root is sent to the customer
 * home page. Pretty URLs are handled by .htaccess when available.
 */
header('Location: customer/index.php');
exit;
?>
