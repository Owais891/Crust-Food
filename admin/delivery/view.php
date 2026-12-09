<?php
/**
 * CRUST FOOD - Delivery detail view.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'delivery.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    set_flash('error', 'Invalid delivery.');
    redirect(BASE_URL . '/admin/delivery/');
}

/* Delivery with order & rider info */
$stmt = $pdo->prepare(
    "SELECT d.*, o.order_number, o.customer_name, o.customer_phone, o.order_type, o.total AS order_total,
            o.status AS order_status, o.created_at AS order_created_at, o.payment_status,
            e.name AS rider_name, e.phone AS rider_phone
     FROM deliveries d
     JOIN orders o ON o.id = d.order_id
     LEFT JOIN employees e ON e.id = d.rider_id
     WHERE d.id = ?"
);
$stmt->execute([$id]);
$delivery = $stmt->fetch();

if (!$delivery) {
    set_flash('error', 'Delivery not found.');
    redirect(BASE_URL . '/admin/delivery/');
}

/* Assignment history */
$histStmt = $pdo->prepare(
    "SELECT da.*, e.name AS rider_name
     FROM delivery_assignments da
     LEFT JOIN employees e ON e.id = da.rider_id
     WHERE da.delivery_id = ?
     ORDER BY da.created_at ASC, da.id ASC"
);
$histStmt->execute([$id]);
$history = $histStmt->fetchAll();

/* Riders for assignment dropdown */
$ridersStmt = $pdo->query("SELECT id, name, phone FROM employees WHERE role = 'Delivery Rider' AND status = 'active' ORDER BY name ASC");
$riders = $ridersStmt->fetchAll();

$deliveryStatusColor = [
    'waiting'    => 'secondary',
    'assigned'   => 'info',
    'picked_up'  => 'warning',
    'on_the_way' => 'primary',
    'delivered'  => 'success',
    'failed'     => 'danger',
];

$page_title = 'Delivery #' . $delivery['order_number'];
$active     = 'delivery';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>
            <i class="fa-solid fa-motorcycle text-warning me-2"></i>
            <?php echo e($delivery['order_number']); ?>
            <span class="badge-status badge-<?php echo $deliveryStatusColor[$delivery['status']] ?? 'secondary'; ?> ms-2">
                <?php echo e(DELIVERY_STATUS_LABELS[$delivery['status']] ?? $delivery['status']); ?>
            </span>
        </h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/delivery/">Delivery</a> &rsaquo; <?php echo e($delivery['order_number']); ?></p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo BASE_URL; ?>/admin/delivery/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$delivery['order_id']; ?>" class="btn-crust-dark">
            <i class="fa-solid fa-receipt"></i> View Order
        </a>
    </div>
</div>

<div class="row g-3">
    <!-- Left: timeline + actions -->
    <div class="col-lg-8">
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-clock-rotate-left text-warning me-2"></i>Status Timeline</h5></div>
            <div class="card-body">
                <?php if (!$history): ?>
                    <div class="empty-state" style="padding:20px;"><i class="fa-solid fa-clock"></i><p>No updates yet. The delivery is still waiting for assignment.</p></div>
                <?php else: ?>
                    <ul class="status-timeline">
                        <?php foreach ($history as $h): ?>
                            <li>
                                <div class="fw-600">
                                    <span class="badge-status badge-<?php echo $deliveryStatusColor[$h['status']] ?? 'secondary'; ?>">
                                        <?php echo e(DELIVERY_STATUS_LABELS[$h['status']] ?? $h['status']); ?>
                                    </span>
                                    <?php if (!empty($h['rider_name'])): ?>
                                        <small class="text-muted ms-2"><i class="fa-solid fa-user"></i> <?php echo e($h['rider_name']); ?></small>
                                    <?php endif; ?>
                                </div>
                                <small class="text-muted"><?php echo e(fmt_datetime($h['created_at'])); ?></small>
                                <?php if (!empty($h['note'])): ?>
                                    <div class="fs-7 text-muted mt-1"><?php echo e($h['note']); ?></div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <!-- Assign Rider -->
        <div class="crust-card mb-3" id="assign">
            <div class="card-header"><h5><i class="fa-solid fa-user-plus text-warning me-2"></i>Assign / Change Rider</h5></div>
            <div class="card-body">
                <?php if (!$riders): ?>
                    <div class="empty-state" style="padding:20px;">
                        <i class="fa-solid fa-user-slash"></i>
                        <p class="mb-0">No active delivery riders found. Add an employee with role <b>Delivery Rider</b>.</p>
                    </div>
                <?php else: ?>
                    <form method="post" action="<?php echo BASE_URL; ?>/admin/delivery/assign.php">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="delivery_id" value="<?php echo (int)$delivery['id']; ?>">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-7">
                                <label class="form-label">Select Rider</label>
                                <select name="rider_id" class="form-select" required>
                                    <option value="">— Choose rider —</option>
                                    <?php foreach ($riders as $r): ?>
                                        <option value="<?php echo (int)$r['id']; ?>" <?php echo (int)$delivery['rider_id'] === (int)$r['id'] ? 'selected' : ''; ?>>
                                            <?php echo e($r['name']); ?> (<?php echo e($r['phone'] ?: '-'); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Note (optional)</label>
                                <input type="text" name="note" class="form-control" placeholder="e.g. urgent">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn-crust w-100"><i class="fa-solid fa-check"></i> Assign</button>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- Update Status -->
        <?php if (!in_array($delivery['status'], ['delivered', 'failed'], true)): ?>
        <div class="crust-card" id="status">
            <div class="card-header"><h5><i class="fa-solid fa-bolt text-warning me-2"></i>Update Status</h5></div>
            <div class="card-body">
                <form method="post" action="<?php echo BASE_URL; ?>/admin/delivery/update_status.php">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="delivery_id" value="<?php echo (int)$delivery['id']; ?>">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label class="form-label">New Status</label>
                            <select name="status" class="form-select" required>
                                <option value="">— Select status —</option>
                                <?php foreach (DELIVERY_STATUSES as $s): ?>
                                    <?php if ($s === $delivery['status']) continue; ?>
                                    <option value="<?php echo e($s); ?>"><?php echo e(DELIVERY_STATUS_LABELS[$s]); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Note (optional)</label>
                            <input type="text" name="note" class="form-control" placeholder="e.g. customer not reachable">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn-crust w-100"><i class="fa-solid fa-arrow-right"></i> Update</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Right: info cards -->
    <div class="col-lg-4">
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-circle-info text-warning me-2"></i>Delivery Info</h5></div>
            <div class="card-body">
                <table class="table table-borderless table-sm mb-0">
                    <tr><td class="text-muted">Order #</td><td class="fw-600"><?php echo e($delivery['order_number']); ?></td></tr>
                    <tr><td class="text-muted">Created</td><td><?php echo e(fmt_datetime($delivery['created_at'])); ?></td></tr>
                    <tr><td class="text-muted">Status</td><td>
                        <span class="badge-status badge-<?php echo $deliveryStatusColor[$delivery['status']] ?? 'secondary'; ?>">
                            <?php echo e(DELIVERY_STATUS_LABELS[$delivery['status']] ?? $delivery['status']); ?>
                        </span>
                    </td></tr>
                    <tr><td class="text-muted">Charge</td><td class="fw-700 text-warning"><?php echo money($delivery['charge']); ?></td></tr>
                    <tr><td class="text-muted">Assigned At</td><td><?php echo e(fmt_datetime($delivery['assigned_at'])); ?></td></tr>
                    <tr><td class="text-muted">Picked Up</td><td><?php echo e(fmt_datetime($delivery['picked_up_at'])); ?></td></tr>
                    <tr><td class="text-muted">Delivered</td><td><?php echo e(fmt_datetime($delivery['delivered_at'])); ?></td></tr>
                </table>
                <?php if (!empty($delivery['note'])): ?>
                    <hr>
                    <h6 class="fw-700 fs-7 text-uppercase text-muted">Delivery Note</h6>
                    <p class="mb-0"><?php echo e($delivery['note']); ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-user text-warning me-2"></i>Customer</h5></div>
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-2">
                    <div class="nav-user-avatar"><?php echo e(strtoupper(substr($delivery['customer_name'] ?: 'W', 0, 1))); ?></div>
                    <div>
                        <div class="fw-700"><?php echo e($delivery['customer_name'] ?: 'Walk-in'); ?></div>
                        <div class="text-muted fs-7"><i class="fa-solid fa-phone"></i> <?php echo e($delivery['customer_phone'] ?: '-'); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-location-dot text-warning me-2"></i>Delivery Address</h5></div>
            <div class="card-body">
                <p class="mb-0"><?php echo e($delivery['address']); ?></p>
            </div>
        </div>

        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-motorcycle text-warning me-2"></i>Rider</h5></div>
            <div class="card-body">
                <?php if (!empty($delivery['rider_name'])): ?>
                    <div class="d-flex align-items-center gap-3">
                        <div class="nav-user-avatar"><i class="fa-solid fa-motorcycle"></i></div>
                        <div>
                            <div class="fw-700"><?php echo e($delivery['rider_name']); ?></div>
                            <div class="text-muted fs-7"><i class="fa-solid fa-phone"></i> <?php echo e($delivery['rider_phone'] ?: '-'); ?></div>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="text-danger mb-0"><i class="fa-solid fa-circle-exclamation"></i> No rider assigned yet.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-receipt text-warning me-2"></i>Linked Order</h5></div>
            <div class="card-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr><td class="text-muted">Order Total</td><td class="fw-700"><?php echo money($delivery['order_total']); ?></td></tr>
                    <tr><td class="text-muted">Order Status</td><td>
                        <?php $orderColors = ['pending'=>'secondary','confirmed'=>'info','preparing'=>'warning','ready'=>'primary','out_for_delivery'=>'info','completed'=>'success','delivered'=>'success','cancelled'=>'danger']; ?>
                        <span class="badge-status badge-<?php echo $orderColors[$delivery['order_status']] ?? 'secondary'; ?>">
                            <?php echo e(order_status_label($delivery['order_status'], $delivery['order_type'])); ?>
                        </span>
                    </td></tr>
                    <tr><td class="text-muted">Payment</td><td>
                        <span class="badge-status badge-secondary"><?php echo e(ucfirst($delivery['payment_status'])); ?></span>
                    </td></tr>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
