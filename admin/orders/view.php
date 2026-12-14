<?php
/**
 * CRUST FOOD - Order detail view.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'orders.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$orderId = (int)($_GET['id'] ?? 0);
if (!$orderId) {
    set_flash('error', 'Invalid order.');
    redirect(BASE_URL . '/admin/orders/');
}

$order = find('orders', $orderId);
if (!$order) {
    set_flash('error', 'Order not found.');
    redirect(BASE_URL . '/admin/orders/');
}

// Items
$itemStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id");
$itemStmt->execute([$orderId]);
$items = $itemStmt->fetchAll();

// Status history
$histStmt = $pdo->prepare(
    "SELECT osh.*, u.name AS user_name
     FROM order_status_history osh
     LEFT JOIN users u ON u.id = osh.changed_by
     WHERE osh.order_id = ?
     ORDER BY osh.created_at ASC, osh.id ASC"
);
$histStmt->execute([$orderId]);
$history = $histStmt->fetchAll();

$modStmt = $pdo->prepare(
    "SELECT om.*, u.name AS user_name
     FROM order_modifications om
     LEFT JOIN users u ON u.id = om.changed_by
     WHERE om.order_id = ?
     ORDER BY om.revision DESC, om.id DESC"
);
$modStmt->execute([$orderId]);
$modifications = $modStmt->fetchAll();

// Payment records
$payStmt = $pdo->prepare("SELECT * FROM payments WHERE order_id = ? ORDER BY created_at DESC");
$payStmt->execute([$orderId]);
$payments = $payStmt->fetchAll();

// Table info if dine-in
$table = null;
if ($order['table_id']) {
    $table = find('tables', $order['table_id']);
}

// Next statuses (UI suggestion based on current status)
$nextStatusMap = [
    'pending'          => ['accepted', 'cancelled'],
    'accepted'         => ['preparing', 'cancelled'],
    'confirmed'        => ['preparing', 'cancelled'],
    'preparing'        => ['ready'],
    'ready'            => $order['order_type'] === 'delivery' ? ['cancelled'] : ['served', 'cancelled'],
    'served'           => ['completed', 'cancelled'],
    'out_for_delivery' => ['delivered', 'cancelled'],
    'completed'        => [],
    'delivered'        => [],
    'cancelled'        => [],
];

$page_title = 'Order ' . $order['order_number'];
$active     = 'orders';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>
            <i class="fa-solid fa-receipt text-warning me-2"></i>
            <?php echo e($order['order_number']); ?>
            <span class="badge-status badge-<?php echo ORDER_STATUS_COLORS[$order['status']] ?? 'secondary'; ?> ms-2">
                <?php echo e(order_status_label($order['status'], $order['order_type'])); ?>
            </span>
        </h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/orders/">Orders</a> &rsaquo; <?php echo e($order['order_number']); ?></p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo BASE_URL; ?>/admin/orders/" class="btn-outline-crust">
            <i class="fa-solid fa-arrow-left"></i> Back
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/orders/print.php?id=<?php echo (int)$order['id']; ?>" target="_blank" class="btn-crust-dark">
            <i class="fa-solid fa-print"></i> Print
        </a>
        <?php if (!in_array($order['status'], ['completed','delivered','cancelled'], true)): ?>
            <a href="<?php echo BASE_URL; ?>/admin/orders/edit.php?id=<?php echo (int)$order['id']; ?>" class="btn-outline-crust">
                <i class="fa-solid fa-pen-to-square"></i> Edit Order
            </a>
        <?php endif; ?>
        <a href="<?php echo BASE_URL; ?>/admin/kitchen/ticket.php?id=<?php echo (int)$order['id']; ?>" target="_blank" rel="noopener noreferrer" class="btn-outline-crust">
            <i class="fa-solid fa-utensils"></i> Kitchen Ticket
        </a>
    </div>
</div>

<div class="row g-3">
    <!-- Left: items + totals -->
    <div class="col-lg-8">
        <div class="crust-card mb-3">
            <div class="card-header">
                <h5><i class="fa-solid fa-list text-warning me-2"></i>Order Items</h5>
                <span class="badge-status badge-secondary"><?php echo count($items); ?> item(s)</span>
            </div>
            <div class="card-body">
                <?php if (!$items): ?>
                    <div class="empty-state"><i class="fa-solid fa-box-open"></i><h5>No items</h5></div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table-crust">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th class="text-center">Qty</th>
                                    <th class="text-center">Original</th>
                                    <th class="text-center">Cancelled</th>
                                    <th class="text-end">Price</th>
                                    <th class="text-end">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $it): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-600"><?php echo e($it['food_name']); ?></div>
                                            <?php if (!empty($it['notes'])): ?>
                                                <small class="text-muted"><i class="fa-solid fa-note-sticky"></i> <?php echo e($it['notes']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center"><?php echo (int)$it['quantity']; ?></td>
                                        <td class="text-center"><?php echo (int)($it['original_quantity'] ?: $it['quantity']); ?></td>
                                        <td class="text-center text-danger fw-700"><?php echo (int)$it['cancelled_quantity']; ?></td>
                                        <td class="text-end"><?php echo money($it['price']); ?></td>
                                        <td class="text-end fw-600"><?php echo money($it['subtotal']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <div class="crust-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2"><span class="text-muted">Subtotal</span><span class="fw-600"><?php echo money($order['subtotal']); ?></span></div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-muted">
                                Discount
                                <?php if ($order['discount_type'] === 'percent'): ?>
                                    <small>(<?php echo e($order['discount']); ?>%)</small>
                                <?php endif; ?>
                            </span>
                            <span class="text-danger">- <?php echo money($order['discount_type'] === 'percent' ? $order['subtotal'] * $order['discount'] / 100 : $order['discount']); ?></span>
                        </div>
                        <?php if ((float)$order['delivery_charge'] > 0): ?>
                            <div class="d-flex justify-content-between mb-2"><span class="text-muted">Delivery Charge</span><span class="fw-600"><?php echo money($order['delivery_charge']); ?></span></div>
                        <?php endif; ?>
                        <hr>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-700">Total</span>
                            <span class="fw-700 fs-4 text-warning"><?php echo money($order['total']); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!empty($order['special_instructions'])): ?>
                <div class="col-md-6">
                    <div class="crust-card">
                        <div class="card-body">
                            <h6 class="fw-700 mb-2"><i class="fa-solid fa-note-sticky text-warning me-1"></i>Special Instructions</h6>
                            <p class="mb-0"><?php echo e($order['special_instructions']); ?></p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Status timeline -->
        <div class="crust-card mt-3">
            <div class="card-header">
                <h5><i class="fa-solid fa-clock-rotate-left text-warning me-2"></i>Status Timeline</h5>
            </div>
            <div class="card-body">
                <?php if (!$history): ?>
                    <div class="empty-state" style="padding:20px;"><i class="fa-solid fa-clock"></i><p>No history yet.</p></div>
                <?php else: ?>
                    <ul class="status-timeline">
                        <?php foreach ($history as $h): ?>
                            <li>
                                <div class="fw-600">
                                    <span class="badge-status badge-<?php echo ORDER_STATUS_COLORS[$h['status']] ?? 'secondary'; ?>">
                                        <?php echo e(order_status_label($h['status'], $order['order_type'])); ?>
                                    </span>
                                </div>
                                <small class="text-muted">
                                    <?php echo e(fmt_datetime($h['created_at'])); ?>
                                    <?php if (!empty($h['user_name'])): ?> &middot; by <?php echo e($h['user_name']); ?><?php endif; ?>
                                </small>
                                <?php if (!empty($h['note'])): ?>
                                    <div class="fs-7 text-muted mt-1"><?php echo e($h['note']); ?></div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="crust-card mt-3">
            <div class="card-header">
                <h5><i class="fa-solid fa-pen-to-square text-warning me-2"></i>Modification History</h5>
            </div>
            <div class="card-body">
                <?php if (!$modifications): ?>
                    <div class="empty-state" style="padding:20px;">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                        <p class="mb-0">No order modifications have been recorded.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($modifications as $mod): ?>
                        <div class="border rounded p-3 mb-2">
                            <div class="d-flex justify-content-between gap-2">
                                <div class="fw-700">Revision <?php echo (int)$mod['revision']; ?></div>
                                <small class="text-muted"><?php echo e(fmt_datetime($mod['created_at'])); ?></small>
                            </div>
                            <div class="fs-7 text-muted mt-1">
                                <?php echo e($mod['reason']); ?>
                                <?php if (!empty($mod['user_name'])): ?> &middot; by <?php echo e($mod['user_name']); ?><?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right: info + actions -->
    <div class="col-lg-4">
        <div class="crust-card mb-3">
            <div class="card-header">
                <h5><i class="fa-solid fa-circle-info text-warning me-2"></i>Order Info</h5>
            </div>
            <div class="card-body">
                <table class="table table-borderless table-sm mb-0">
                    <tr><td class="text-muted">Order #</td><td class="fw-600"><?php echo e($order['order_number']); ?></td></tr>
                    <tr><td class="text-muted">Date</td><td><?php echo e(fmt_datetime($order['created_at'])); ?></td></tr>
                    <tr>
                        <td class="text-muted">Type</td>
                        <td><span class="badge-status badge-info"><?php echo e(ORDER_TYPE_LABELS[$order['order_type']] ?? $order['order_type']); ?></span></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Status</td>
                        <td><span class="badge-status badge-<?php echo ORDER_STATUS_COLORS[$order['status']] ?? 'secondary'; ?>"><?php echo e(order_status_label($order['status'], $order['order_type'])); ?></span></td>
                    </tr>
                    <?php if ($table): ?>
                        <tr><td class="text-muted">Table</td><td><?php echo e($table['table_number']); ?> (<?php echo e($table['location']); ?>)</td></tr>
                    <?php endif; ?>
                    <?php if ($order['order_type'] === 'delivery' && !empty($order['delivery_address'])): ?>
                        <tr><td class="text-muted">Address</td><td><?php echo e($order['delivery_address']); ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>

        <!-- Customer -->
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-user text-warning me-2"></i>Customer</h5></div>
            <div class="card-body">
                <div class="d-flex align-items-center gap-3">
                    <div class="nav-user-avatar"><?php echo e(strtoupper(substr($order['customer_name'] ?: 'W', 0, 1))); ?></div>
                    <div>
                        <div class="fw-700"><?php echo e($order['customer_name'] ?: 'Walk-in customer'); ?></div>
                        <?php if ($order['customer_phone']): ?>
                                            <div class="text-muted fs-7"><i class="fa-solid fa-phone"></i> <?php echo e($order['customer_phone']); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Payment info -->
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-credit-card text-warning me-2"></i>Payment</h5></div>
            <div class="card-body">
                <table class="table table-sm table-borderless mb-0">
                    <tr>
                        <td class="text-muted">Payment Status</td>
                        <td>
                            <?php
                            $payColor = ['paid' => 'success', 'failed' => 'danger', 'refunded' => 'secondary'];
                            ?>
                            <span class="badge-status badge-<?php echo $payColor[$order['payment_status']] ?? 'secondary'; ?>">
                                <?php echo e(PAYMENT_STATUS_LABELS[$order['payment_status']] ?? $order['payment_status']); ?>
                            </span>
                        </td>
                    </tr>
                    <tr>
                        <td class="text-muted">Method</td>
                        <td><?php echo e(PAYMENT_METHOD_LABELS[$order['payment_method']] ?? ($order['payment_method'] ?: '-')); ?></td>
                    </tr>
                </table>
                <?php if ($payments): ?>
                    <hr>
                    <h6 class="fw-700 fs-7 text-uppercase text-muted">Recorded payments</h6>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($payments as $p): ?>
                            <li class="d-flex justify-content-between align-items-center py-1">
                                <div>
                                    <span class="fw-600"><?php echo e($p['payment_number']); ?></span>
                                    <small class="text-muted d-block"><?php echo e(fmt_datetime($p['created_at'])); ?></small>
                                </div>
                                <div class="text-end">
                                    <div class="fw-700"><?php echo money($p['amount']); ?></div>
                                    <a href="<?php echo BASE_URL; ?>/admin/payments/view.php?id=<?php echo (int)$p['id']; ?>" class="fs-7">View</a>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($order['cancel_reason'])): ?>
            <div class="crust-card mb-3 border-danger">
                <div class="card-body">
                    <h6 class="fw-700 text-danger"><i class="fa-solid fa-ban me-1"></i>Cancel Reason</h6>
                    <p class="mb-0"><?php echo e($order['cancel_reason']); ?></p>
                </div>
            </div>
        <?php endif; ?>

        <!-- Actions -->
        <?php $nexts = $nextStatusMap[$order['status']] ?? []; ?>
        <?php if ($nexts): ?>
            <div class="crust-card">
                <div class="card-header"><h5><i class="fa-solid fa-bolt text-warning me-2"></i>Update Status</h5></div>
                <div class="card-body">
                    <?php if (in_array('cancelled', $nexts, true)): ?>
                        <button type="button" class="btn btn-outline-danger w-100 mb-2" data-bs-toggle="modal" data-bs-target="#cancelModal">
                            <i class="fa-solid fa-ban"></i> Cancel Order
                        </button>
                    <?php endif; ?>
                    <?php foreach ($nexts as $ns): ?>
                        <?php if ($ns === 'cancelled') continue; ?>
                        <form method="post" action="<?php echo BASE_URL; ?>/admin/orders/update_status.php" class="mb-2">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="order_id" value="<?php echo (int)$order['id']; ?>">
                            <input type="hidden" name="status" value="<?php echo e($ns); ?>">
                            <button type="submit" class="btn-crust w-100">
                                <i class="fa-solid fa-arrow-right"></i> Mark as <?php echo e(order_status_label($ns, $order['order_type'])); ?>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Cancel Modal -->
<div class="modal fade" id="cancelModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="<?php echo BASE_URL; ?>/admin/orders/update_status.php">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="order_id" value="<?php echo (int)$order['id']; ?>">
                <input type="hidden" name="status" value="cancelled">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fa-solid fa-ban text-danger me-2"></i>Cancel Order</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label">Cancel Reason <span class="required">*</span></label>
                    <textarea name="cancel_reason" class="form-control" rows="3" required placeholder="Why is this order being cancelled?"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-outline-crust" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-danger">Confirm Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
