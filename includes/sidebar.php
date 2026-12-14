<?php
/**
 * Admin Sidebar navigation.
 * Expects $active (string) to highlight the current menu item.
 */
$active = $active ?? '';
$user   = current_user();
$role   = $user ? $user['role_name'] : '';

// Menu definition: [key, label, icon, url, permission, badge?]
$menu = [
    ['dashboard',   'Dashboard',      'fa-gauge-high',        BASE_URL . '/admin/dashboard/',    'dashboard.view'],
    ['orders',      'Orders',         'fa-receipt',           BASE_URL . '/admin/orders/',       'orders.manage'],
    ['kitchen',     'Kitchen (KDS)',  'fa-utensils',          BASE_URL . '/admin/kitchen/',      'kitchen.view'],
    ['food-menu',   'Food Menu',      'fa-burger',            BASE_URL . '/admin/food-menu/',    'food.manage'],
    ['categories',  'Categories',     'fa-tags',              BASE_URL . '/admin/categories/',   'categories.manage'],
    ['tables',      'Tables',         'fa-chair',             BASE_URL . '/admin/tables/',       'tables.manage'],
    ['customers',   'Customers',      'fa-users',             BASE_URL . '/admin/customers/',    'customers.manage'],
    ['payments',    'Payments',       'fa-money-bill-wave',   BASE_URL . '/admin/payments/',     'payments.manage'],
    ['inventory',   'Inventory',      'fa-boxes-stacked',     BASE_URL . '/admin/inventory/',    'inventory.manage'],
    ['suppliers',   'Suppliers',      'fa-truck',             BASE_URL . '/admin/suppliers/',    'suppliers.manage'],
    ['purchases',   'Purchases',      'fa-cart-shopping',     BASE_URL . '/admin/purchases/',    'purchases.manage'],
    ['employees',   'Employees',      'fa-id-badge',          BASE_URL . '/admin/employees/',    'employees.manage'],
    ['expenses',    'Expenses',       'fa-wallet',            BASE_URL . '/admin/expenses/',     'expenses.manage'],
    ['delivery',    'Delivery',       'fa-motorcycle',        BASE_URL . '/admin/delivery/',     'delivery.manage'],
    ['reports',     'Reports',        'fa-chart-line',        BASE_URL . '/admin/reports/',      'reports.view'],
    ['users',       'Users',          'fa-user-shield',       BASE_URL . '/admin/users/',        'users.manage'],
    ['settings',    'Settings',       'fa-gear',              BASE_URL . '/admin/settings/',     'settings.manage'],
];
?>
<aside class="crust-sidebar" id="crustSidebar" aria-label="Admin navigation">
    <div class="sidebar-brand">
        <a href="<?php echo BASE_URL; ?>/admin/dashboard/">
            <img class="brand-logo" src="<?php echo ASSETS_URL; ?>/images/logo/crust-house-logo.png" alt="Crust House">
            <span class="brand-text">CRUST<span class="text-yellow">FOOD</span></span>
        </a>
        <button type="button" class="btn-toggle-sidebar d-lg-none" id="sidebarClose" aria-label="Close admin navigation">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    <?php if (!empty($pos_fullscreen)): ?>
        <div class="sidebar-module-heading" aria-hidden="true">
            <span>Modules</span>
        </div>
    <?php endif; ?>

    <nav class="sidebar-nav" aria-label="Admin sections">
        <?php foreach ($menu as $menuItem):
            list($key, $label, $icon, $url, $perm) = $menuItem;
            if (!can($perm)) continue;
            $isActive = ($active === $key);
        ?>
            <a href="<?php echo $url; ?>" class="nav-link <?php echo $isActive ? 'active' : ''; ?>" <?php echo $isActive ? 'aria-current="page"' : ''; ?>>
                <i class="fa-solid <?php echo $icon; ?>"></i>
                <span><?php echo $label; ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <a href="<?php echo BASE_URL; ?>/" target="_blank" class="nav-link">
            <i class="fa-solid fa-globe"></i><span>View Website</span>
        </a>
        <a href="<?php echo BASE_URL; ?>/auth/logout.php" class="nav-link text-danger"
           onclick="return confirm('Logout from CRUST FOOD admin?');">
            <i class="fa-solid fa-right-from-bracket"></i><span>Logout</span>
        </a>
    </div>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>
