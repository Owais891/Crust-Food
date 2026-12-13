<?php
/**
 * CRUST FOOD - Customer profile / order history.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'customers.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    set_flash('error', 'Invalid customer.');
    redirect(BASE_URL . '/admin/customers/');
}

$customerStmt = $pdo->prepare(
    'SELECT id, name, email, phone, address, status, created_at, updated_at
     FROM customers
     WHERE id = ?'
);
$customerStmt->execute([$id]);
$customer = $customerStmt->fetch();
if (!$customer) {
    set_flash('error', 'Customer not found.');
    redirect(BASE_URL . '/admin/customers/');
}

/* Aggregates */
$aggStmt = $pdo->prepare(
    "SELECT COUNT(*) AS total_orders,
            COALESCE(SUM(total),0) AS total_spent,
            MAX(created_at) AS last_order_at
     FROM orders
     WHERE customer_id = ? AND status <> 'cancelled'"
);
$aggStmt->execute([$id]);
$agg = $aggStmt->fetch();

/* Order history */
$ordStmt = $pdo->prepare(
    "SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC LIMIT 50"
);
$ordStmt->execute([$id]);
$orders = $ordStmt->fetchAll();

$page_title = 'Customer: ' . $customer['name'];
$active     = 'customers';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>
            <i class="fa-solid fa-user text-warning me-2"></i>
            <?php echo e($customer['name']); ?>
            <?php if ($customer['status'] === 'active'): ?>
                <span class="badge-status badge-success ms-2">Active</span>
            <?php else: ?>
                <span class="badge-status badge-secondary ms-2">Inactive</span>
            <?php endif; ?>
        </h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/customers/">Customers</a> &rsaquo; <?php echo e($customer['name']); ?></p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo BASE_URL; ?>/admin/customers/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <a href="<?php echo BASE_URL; ?>/admin/customers/edit.php?id=<?php echo (int)$customer['id']; ?>" class="btn-crust-dark">
            <i class="fa-solid fa-pen"></i> Edit
        </a>
    </div>
</div>

<div class="row g-3">
    <!-- Left: profile -->
    <div class="col-lg-4">
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-id-card me-2 text-warning"></i>Profile</h5></div>
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="nav-user-avatar" style="width:56px;height:56px;font-size:24px;">
                        <?php echo e(strtoupper(substr($customer['name'], 0, 1))); ?>
                    </div>
                    <div>
                        <div class="fw-700 fs-5"><?php echo e($customer['name']); ?></div>
                        <small class="text-muted">Customer #<?php echo (int)$customer['id']; ?></small>
                    </div>
                </div>
                <table class="table table-borderless table-sm mb-0">
                    <tr><td class="text-muted"><i class="fa-solid fa-envelope me-1"></i>Email</td><td class="fw-600"><?php echo e($customer['email']); ?></td></tr>
                    <tr><td class="text-muted"><i class="fa-solid fa-phone me-1"></i>Phone</td><td class="fw-600"><?php echo e($customer['phone'] ?: '-'); ?></td></tr>
                    <tr><td class="text-muted"><i class="fa-solid fa-location-dot me-1"></i>Address</td><td><?php echo e($customer['address'] ?: '-'); ?></td></tr>
                    <tr><td class="text-muted"><i class="fa-solid fa-calendar me-1"></i>Joined</td><td><?php echo e(fmt_date($customer['created_at'])); ?></td></tr>
                </table>
            </div>
        </div>

        <div class="row g-2">
            <div class="col-6">
                <div class="stat-card">
                    <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-receipt"></i></div>
                    <div class="stat-info"><p class="stat-value"><?php echo (int)$agg['total_orders']; ?></p><p class="stat-label">Orders</p></div>
                </div>
            </div>
            <div class="col-6">
                <div class="stat-card">
                    <div class="stat-icon bg-green-soft"><i class="fa-solid fa-sack-dollar"></i></div>
                    <div class="stat-info"><p class="stat-value"><?php echo money($agg['total_spent']); ?></p><p class="stat-label">Total Spent</p></div>
                </div>
            </div>
            <div class="col-12">
                <div class="crust-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <span class="text-muted"><i class="fa-solid fa-clock-rotate-left me-1"></i>Last Order</span>
                            <span class="fw-600"><?php echo !empty($agg['last_order_at']) ? e(fmt_datetime($agg['last_order_at'])) : 'Never'; ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right: order history -->
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header">
                <h5><i class="fa-solid fa-receipt me-2 text-warning"></i>Order History</h5>
                <span class="badge-status badge-secondary"><?php echo count($orders); ?> order(s)</span>
            </div>
            <div class="card-body">
                <?php if (!$orders): ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-box-open"></i>
                        <h5>No orders yet</h5>
                        <p>This customer has not placed any orders.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table-crust">
                            <thead>
                                <tr>
                                    <th>Order #</th>
                                    <th>Date</th>
                                    <th>Type</th>
                                    <th class="text-end">Total</th>
                                    <th>Status</th>
                                    <th class="text-end">View</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orders as $o): ?>
                                    <tr>
                                        <td>
                                            <a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$o['id']; ?>" class="fw-600">
                                                <?php echo e($o['order_number']); ?>
                                            </a>
                                        </td>
                                        <td>
                                            <div><?php echo e(fmt_date($o['created_at'])); ?></div>
                                            <small class="text-muted"><?php echo e(date('h:i A', strtotime($o['created_at']))); ?></small>
                                        </td>
                                        <td>
                                            <span class="badge-status badge-info">
                                                <?php echo e(ORDER_TYPE_LABELS[$o['order_type']] ?? $o['order_type']); ?>
                                            </span>
                                        </td>
                                        <td class="text-end fw-600"><?php echo money($o['total']); ?></td>
                                        <td>
                                            <?php $payColors = ['paid'=>'success','failed'=>'danger','refunded'=>'secondary']; ?>
                                            <span class="badge-status badge-<?php echo $payColors[$o['payment_status']] ?? 'secondary'; ?>">
                                                <?php echo e(PAYMENT_STATUS_LABELS[$o['payment_status']] ?? $o['payment_status']); ?>
                                            </span>
                                            <span class="badge-status badge-secondary ms-1">
                                                <?php echo e(order_status_label($o['status'], $o['order_type'])); ?>
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$o['id']; ?>"
                                               class="action-btn" title="View Order"><i class="fa-solid fa-eye"></i></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
