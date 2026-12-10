<?php
/**
 * CRUST FOOD - Customer site header.
 * Expects $page_title, $body_class (optional)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$page_title = $page_title ?? 'Home';
$body_class = $body_class ?? '';
$siteName = setting('restaurant_name', 'CRUST HOUSE');
$cartCount = 0;
if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $qty) $cartCount += (int)$qty;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($page_title); ?> - <?php echo e($siteName); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>/css/style.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/style.css'); ?>" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>/css/responsive.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/responsive.css'); ?>" rel="stylesheet">
    <?php if (($active_page ?? '') === 'menu'): ?>
        <link href="<?php echo ASSETS_URL; ?>/css/menu.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/menu.css'); ?>" rel="stylesheet">
    <?php endif; ?>
</head>
<body class="<?php echo e($body_class); ?>">
<a class="skip-link" href="#main-content">Skip to content</a>
<nav class="site-nav" aria-label="Main navigation">
    <div class="container">
        <a href="<?php echo BASE_URL; ?>/customer/index.php" class="site-logo">
            <span class="logo-icon"><i class="fa-solid fa-pizza-slice"></i></span>
            <span><?php echo e($siteName); ?></span>
        </a>
        <button type="button" class="mobile-menu-toggle" data-nav-toggle aria-controls="navLinks" aria-expanded="false" aria-label="Open navigation menu">
            <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>
        <ul class="site-nav-links" id="navLinks">
            <li><a href="<?php echo BASE_URL; ?>/customer/index.php" class="<?php echo ($active_page ?? '')==='home'?'active':''; ?>" <?php echo ($active_page ?? '')==='home'?'aria-current="page"':''; ?>>Home</a></li>
            <li><a href="<?php echo BASE_URL; ?>/customer/menu.php" class="<?php echo ($active_page ?? '')==='menu'?'active':''; ?>" <?php echo ($active_page ?? '')==='menu'?'aria-current="page"':''; ?>>Menu</a></li>
            <li><a href="<?php echo BASE_URL; ?>/customer/menu.php#deals" class="<?php echo ($active_page ?? '')==='deals'?'active':''; ?>" <?php echo ($active_page ?? '')==='deals'?'aria-current="page"':''; ?>>Deals</a></li>
            <li><a href="<?php echo BASE_URL; ?>/customer/tracking.php" class="<?php echo ($active_page ?? '')==='track'?'active':''; ?>" <?php echo ($active_page ?? '')==='track'?'aria-current="page"':''; ?>>Track Order</a></li>
            <li><a href="<?php echo BASE_URL; ?>/customer/contact.php" class="<?php echo ($active_page ?? '')==='contact'?'active':''; ?>" <?php echo ($active_page ?? '')==='contact'?'aria-current="page"':''; ?>>Contact</a></li>
            <li>
                <a href="<?php echo BASE_URL; ?>/customer/cart.php" class="cart-badge" aria-label="Shopping cart">
                    <i class="fa-solid fa-cart-shopping"></i> Cart
                    <span class="count" id="cartCount" aria-live="polite" aria-atomic="true" <?php echo $cartCount > 0 ? '' : 'hidden'; ?>><?php echo $cartCount; ?></span>
                </a>
            </li>
            <?php if (is_customer_logged_in()): ?>
                <li><a href="<?php echo BASE_URL; ?>/customer/orders.php"><i class="fa-solid fa-receipt"></i> My Orders</a></li>
                <li><a href="<?php echo BASE_URL; ?>/customer/profile.php"><i class="fa-solid fa-user"></i> <?php echo e(current_customer()['name']); ?></a></li>
                <li><a href="<?php echo BASE_URL; ?>/customer/logout.php" aria-label="Sign out"><i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i><span class="visually-hidden">Sign out</span></a></li>
            <?php else: ?>
                <li><a href="<?php echo BASE_URL; ?>/customer/login.php" class="site-login-link">Sign in</a></li>
            <?php endif; ?>
        </ul>
    </div>
</nav>
<main id="main-content" tabindex="-1">
<?php foreach (get_flash() as $f): ?>
    <div class="container mt-3">
        <div class="alert alert-<?php echo $f['type']==='error'?'danger':$f['type']; ?> alert-dismissible fade show"
             role="<?php echo $f['type']==='error'?'alert':'status'; ?>" aria-live="<?php echo $f['type']==='error'?'assertive':'polite'; ?>">
            <?php echo e($f['message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Dismiss notification"></button>
        </div>
    </div>
<?php endforeach; ?>
