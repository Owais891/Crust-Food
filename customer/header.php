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
    <title><?php echo e($page_title); ?> - CRUST FOOD</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>/css/style.css" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>/css/responsive.css" rel="stylesheet">
    <style>
        body { font-family: 'Poppins', sans-serif; background: #fff; }
        .site-nav { background: #111; padding: 14px 0; position: sticky; top: 0; z-index: 1030; box-shadow: 0 2px 12px rgba(0,0,0,.1); }
        .site-nav .container { display: flex; align-items: center; justify-content: space-between; gap: 20px; }
        .site-logo { display: flex; align-items: center; gap: 10px; color: #fff; font-weight: 800; font-size: 22px; text-decoration: none; }
        .site-logo .logo-icon { width: 40px; height: 40px; background: var(--crust-yellow); color: #111; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 18px; }
        .site-logo:hover { color: var(--crust-yellow); }
        .site-nav-links { display: flex; align-items: center; gap: 6px; list-style: none; padding: 0; margin: 0; }
        .site-nav-links a { color: #c5c5c5; text-decoration: none; padding: 8px 14px; border-radius: 8px; font-size: 14px; font-weight: 500; transition: all .15s; }
        .site-nav-links a:hover, .site-nav-links a.active { color: var(--crust-yellow); background: rgba(245,196,0,.1); }
        .cart-badge { position: relative; }
        .cart-badge .count { position: absolute; top: -6px; right: -6px; background: var(--crust-yellow); color: #111; font-size: 11px; font-weight: 700; border-radius: 10px; padding: 1px 6px; min-width: 18px; text-align: center; }
        .site-footer { background: #111; color: #b5b5b5; padding: 50px 0 20px; margin-top: 60px; }
        .site-footer h6 { color: #fff; font-weight: 700; margin-bottom: 18px; font-size: 15px; }
        .site-footer a { color: #b5b5b5; text-decoration: none; display: block; padding: 4px 0; font-size: 14px; }
        .site-footer a:hover { color: var(--crust-yellow); }
        .site-footer .footer-brand { display: flex; align-items: center; gap: 10px; color: #fff; font-weight: 800; font-size: 22px; margin-bottom: 14px; }
        .site-footer .footer-brand .logo-icon { width: 40px; height: 40px; background: var(--crust-yellow); color: #111; border-radius: 10px; display: flex; align-items: center; justify-content: center; }
        .social-icons a { display: inline-flex; width: 38px; height: 38px; align-items: center; justify-content: center; background: #292929; border-radius: 10px; margin-right: 8px; color: #b5b5b5; transition: all .2s; }
        .social-icons a:hover { background: var(--crust-yellow); color: #111; }
        .footer-bottom { border-top: 1px solid #292929; padding-top: 20px; margin-top: 30px; text-align: center; font-size: 13px; }
        .mobile-menu-toggle { display: none; background: none; border: none; color: #fff; font-size: 22px; }
        @media (max-width: 768px) {
            .mobile-menu-toggle { display: block; }
            .site-nav-links { display: none; position: absolute; top: 100%; left: 0; right: 0; background: #111; flex-direction: column; padding: 14px; gap: 0; }
            .site-nav-links.open { display: flex; }
            .site-nav-links a { padding: 12px 14px; border-radius: 0; }
        }
    </style>
</head>
<body class="<?php echo e($body_class); ?>">
<nav class="site-nav">
    <div class="container">
        <a href="<?php echo BASE_URL; ?>/customer/index.php" class="site-logo">
            <span class="logo-icon"><i class="fa-solid fa-pizza-slice"></i></span>
            <span>CRUST<span style="color:var(--crust-yellow)">FOOD</span></span>
        </a>
        <button class="mobile-menu-toggle" onclick="document.getElementById('navLinks').classList.toggle('open')"><i class="fa-solid fa-bars"></i></button>
        <ul class="site-nav-links" id="navLinks">
            <li><a href="<?php echo BASE_URL; ?>/customer/index.php" class="<?php echo ($active_page ?? '')==='home'?'active':''; ?>">Home</a></li>
            <li><a href="<?php echo BASE_URL; ?>/customer/menu.php" class="<?php echo ($active_page ?? '')==='menu'?'active':''; ?>">Menu</a></li>
            <li><a href="<?php echo BASE_URL; ?>/customer/menu.php?cat=8" class="<?php echo ($active_page ?? '')==='deals'?'active':''; ?>">Deals</a></li>
            <li><a href="<?php echo BASE_URL; ?>/customer/tracking.php" class="<?php echo ($active_page ?? '')==='track'?'active':''; ?>">Track Order</a></li>
            <li><a href="<?php echo BASE_URL; ?>/customer/contact.php" class="<?php echo ($active_page ?? '')==='contact'?'active':''; ?>">Contact</a></li>
            <li>
                <a href="<?php echo BASE_URL; ?>/customer/cart.php" class="cart-badge">
                    <i class="fa-solid fa-cart-shopping"></i> Cart
                    <?php if ($cartCount > 0): ?><span class="count" id="cartCount"><?php echo $cartCount; ?></span><?php endif; ?>
                </a>
            </li>
            <?php if (is_customer_logged_in()): ?>
                <li><a href="<?php echo BASE_URL; ?>/customer/orders.php"><i class="fa-solid fa-receipt"></i> My Orders</a></li>
                <li><a href="<?php echo BASE_URL; ?>/customer/profile.php"><i class="fa-solid fa-user"></i> <?php echo e(current_customer()['name']); ?></a></li>
                <li><a href="<?php echo BASE_URL; ?>/customer/logout.php"><i class="fa-solid fa-right-from-bracket"></i></a></li>
            <?php else: ?>
                <li><a href="<?php echo BASE_URL; ?>/customer/login.php" style="background:var(--crust-yellow);color:#111;font-weight:600;">Login</a></li>
            <?php endif; ?>
        </ul>
    </div>
</nav>
<main>
<?php foreach (get_flash() as $f): ?>
    <div class="container mt-3">
        <div class="alert alert-<?php echo $f['type']==='error'?'danger':$f['type']; ?> alert-dismissible fade show">
            <?php echo e($f['message']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
<?php endforeach; ?>
