<?php
/**
 * Admin top navbar.
 * Expects $page_title (string).
 */
$page_title = $page_title ?? 'Dashboard';
$user = current_user();
?>
<nav class="crust-navbar" aria-label="Admin toolbar">
    <button type="button" class="btn-menu" id="sidebarToggle" aria-controls="crustSidebar" aria-expanded="false" aria-label="Open admin navigation">
        <i class="fa-solid fa-bars" aria-hidden="true"></i>
    </button>
    <h1 class="navbar-title"><?php echo e($page_title); ?></h1>

    <div class="navbar-right">
        <form class="navbar-search d-none d-md-flex" action="<?php echo BASE_URL; ?>/admin/orders/" method="get">
            <label class="visually-hidden" for="admin-order-search">Search order number</label>
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" id="admin-order-search" name="q" class="form-control" placeholder="Search order number..." autocomplete="off">
        </form>

        <div class="dropdown">
            <button type="button" class="nav-icon-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
                <i class="fa-solid fa-bell" aria-hidden="true"></i>
                <span class="badge-dot"></span>
            </button>
            <div class="dropdown-menu dropdown-menu-end notif-menu">
                <h6 class="dropdown-header">Notifications</h6>
                <?php
                try {
                    $pending = count_rows('orders', "status = 'pending'");
                    $low = count_rows('inventory_items', "quantity <= min_quantity");
                } catch (Throwable $e) { $pending = 0; $low = 0; }
                ?>
                <a class="dropdown-item" href="<?php echo BASE_URL; ?>/admin/orders/?status=pending">
                    <i class="fa-solid fa-receipt text-warning"></i> <?php echo $pending; ?> pending orders
                </a>
                <a class="dropdown-item" href="<?php echo BASE_URL; ?>/admin/inventory/?filter=low">
                    <i class="fa-solid fa-boxes-stacked text-danger"></i> <?php echo $low; ?> low-stock items
                </a>
                <div class="dropdown-divider"></div>
                <a class="dropdown-item text-center" href="<?php echo BASE_URL; ?>/admin/dashboard/">View all</a>
            </div>
        </div>

        <div class="dropdown">
            <button type="button" class="nav-user" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu for <?php echo e($user['name'] ?? 'Admin'); ?>">
                <span class="nav-user-avatar"><?php echo e(strtoupper(substr($user['name'] ?? 'A',0,1))); ?></span>
                <span class="nav-user-info">
                    <span class="nav-user-name"><?php echo e($user['name'] ?? 'Admin'); ?></span>
                    <span class="nav-user-role"><?php echo e(ucfirst(str_replace('_',' ',$user['role_name'] ?? ''))); ?></span>
                </span>
                <i class="fa-solid fa-chevron-down"></i>
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                <a class="dropdown-item" href="<?php echo BASE_URL; ?>/auth/profile.php"><i class="fa-solid fa-user me-2"></i>My Profile</a>
                <a class="dropdown-item" href="<?php echo BASE_URL; ?>/auth/change-password.php"><i class="fa-solid fa-key me-2"></i>Change Password</a>
                <div class="dropdown-divider"></div>
                <a class="dropdown-item text-danger" href="<?php echo BASE_URL; ?>/auth/logout.php"><i class="fa-solid fa-right-from-bracket me-2"></i>Logout</a>
            </div>
        </div>
    </div>
</nav>
