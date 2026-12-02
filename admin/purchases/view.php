<?php
/**
 * CRUST FOOD - Purchase detail view.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'purchases.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    set_flash('error', 'Invalid purchase ID.');
    redirect(BASE_URL . '/admin/purchases/');
}

$purStmt = $pdo->prepare(
    "SELECT p.*, s.name AS supplier_name, s.contact_person, s.phone, s.email, s.outstanding AS supplier_outstanding,
            u.name AS created_by_name
     FROM purchases p
     JOIN suppliers s ON s.id = p.supplier_id
     LEFT JOIN users u ON u.id = p.created_by
     WHERE p.id = ?"
);
$purStmt->execute([$id]);
$purchase = $purStmt->fetch();

if (!$purchase) {
    set_flash('error', 'Purchase not found.');
    redirect(BASE_URL . '/admin/purchases/');
}

$itemsStmt = $pdo->prepare(
    "SELECT pi.*, ii.name AS item_name, ii.unit AS item_unit
     FROM purchase_items pi
     JOIN inventory_items ii ON ii.id = pi.item_id
     WHERE pi.purchase_id = ?
     ORDER BY ii.name ASC"
);
$itemsStmt->execute([$id]);
$items = $itemsStmt->fetchAll();

$statusLabels = [
    'pending'   => 'Pending',
    'received'  => 'Received',
    'cancelled' => 'Cancelled',
];
$statusColors = [
    'pending'   => 'warning',
    'received'  => 'success',
    'cancelled' => 'danger',
];

$due = (float)$purchase['total'] - (float)$purchase['paid'];

$page_title = 'Purchase ' . $purchase['purchase_number'];
$active     = 'purchases';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2>
            <i class="fa-solid fa-cart-shopping text-warning me-2"></i>
            <?php echo e($purchase['purchase_number']); ?>
            <span class="badge-status badge-<?php echo $statusColors[$purchase['status']] ?? 'secondary'; ?> ms-2">
                <?php echo e($statusLabels[$purchase['status']] ?? $purchase['status']); ?>
            </span>
        </h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/purchases/">Purchases</a> &rsaquo; <?php echo e($purchase['purchase_number']); ?></p>
    </div>
    <div class="d-flex gap-2">
        <?php if ($purchase['status'] === 'pending'): ?>
            <form method="POST" action="<?php echo BASE_URL; ?>/admin/purchases/receive.php"
                  onsubmit="return confirm('Receive this purchase? Stock will be added to inventory and supplier outstanding balance updated by <?php echo e(money($due)); ?>.');">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int)$purchase['id']; ?>">
                <button type="submit" class="btn-crust">
                    <i class="fa-solid fa-truck-ramp-box"></i> Receive Stock
                </button>
            </form>
            <a href="<?php echo BASE_URL; ?>/admin/purchases/edit.php?id=<?php echo (int)$purchase['id']; ?>" class="btn-crust-dark">
                <i class="fa-solid fa-pen"></i> Edit
            </a>
        <?php endif; ?>
        <a href="<?php echo BASE_URL; ?>/admin/purchases/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
    </div>
</div>

<div class="row g-3">
    <!-- Left: items + totals -->
    <div class="col-lg-8">
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-boxes-stacked text-warning me-2"></i>Purchase Items (<?php echo count($items); ?>)</h5></div>
            <div class="card-body">
                <?php if (!$items): ?>
                    <div class="empty-state" style="padding:20px;">
                        <i class="fa-solid fa-boxes-stacked"></i>
                        <p class="mb-0">No items in this purchase.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table-crust">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Quantity</th>
                                    <th>Unit Cost</th>
                                    <th>Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $it): ?>
                                    <tr>
                                        <td class="fw-600"><?php echo e($it['item_name']); ?>
                                            <div class="fs-7 text-muted"><?php echo e($it['item_unit']); ?></div>
                                        </td>
                                        <td><?php echo e(rtrim(rtrim(number_format((float)$it['quantity'], 3), '0'), '.')); ?> <?php echo e($it['item_unit']); ?></td>
                                        <td><?php echo money($it['unit_cost']); ?></td>
                                        <td class="fw-600"><?php echo money($it['subtotal']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-note-sticky text-warning me-2"></i>Note</h5></div>
            <div class="card-body">
                <?php echo $purchase['note'] ? nl2br(e($purchase['note'])) : '<span class="text-muted">No note.</span>'; ?>
            </div>
        </div>
    </div>

    <!-- Right: purchase info + totals -->
    <div class="col-lg-4">
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-circle-info text-warning me-2"></i>Purchase Information</h5></div>
            <div class="card-body">
                <table class="table table-borderless table-sm mb-0">
                    <tr><td class="text-muted" style="width:130px;">Purchase #</td><td class="fw-600"><?php echo e($purchase['purchase_number']); ?></td></tr>
                    <tr><td class="text-muted">Status</td><td>
                        <span class="badge-status badge-<?php echo $statusColors[$purchase['status']] ?? 'secondary'; ?>">
                            <?php echo e($statusLabels[$purchase['status']] ?? $purchase['status']); ?>
                        </span>
                    </td></tr>
                    <tr><td class="text-muted">Created by</td><td><?php echo e($purchase['created_by_name'] ?: '—'); ?></td></tr>
                    <tr><td class="text-muted">Created at</td><td><?php echo e(fmt_datetime($purchase['created_at'])); ?></td></tr>
                    <?php if ($purchase['status'] === 'received'): ?>
                        <tr><td class="text-muted">Received at</td><td><?php echo e(fmt_datetime($purchase['updated_at'])); ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>

        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-truck text-warning me-2"></i>Supplier</h5></div>
            <div class="card-body">
                <table class="table table-borderless table-sm mb-0">
                    <tr><td class="text-muted" style="width:130px;">Name</td><td>
                        <a href="<?php echo BASE_URL; ?>/admin/suppliers/view.php?id=<?php echo (int)$purchase['supplier_id']; ?>" class="fw-600">
                            <?php echo e($purchase['supplier_name']); ?>
                        </a>
                    </td></tr>
                    <tr><td class="text-muted">Contact</td><td><?php echo e($purchase['contact_person'] ?: '—'); ?></td></tr>
                    <tr><td class="text-muted">Phone</td><td><?php echo e($purchase['phone'] ?: '—'); ?></td></tr>
                    <tr><td class="text-muted">Outstanding</td><td class="<?php echo (float)$purchase['supplier_outstanding'] > 0 ? 'text-danger fw-600' : ''; ?>">
                        <?php echo money($purchase['supplier_outstanding']); ?>
                    </td></tr>
                </table>
            </div>
        </div>

        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-coins text-warning me-2"></i>Totals</h5></div>
            <div class="card-body">
                <table class="table table-borderless table-sm mb-0">
                    <tr>
                        <td class="text-muted">Total</td>
                        <td class="text-end fw-700"><?php echo money($purchase['total']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Paid</td>
                        <td class="text-end text-success fw-600"><?php echo money($purchase['paid']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted fw-700">Due</td>
                        <td class="text-end fw-800 <?php echo $due > 0 ? 'text-danger' : 'text-success'; ?>">
                            <?php echo money($due); ?>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <?php if ($purchase['status'] === 'pending'): ?>
            <form method="POST" action="<?php echo BASE_URL; ?>/admin/purchases/delete.php"
                  onsubmit="return confirm('Delete this pending purchase? This cannot be undone.');">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int)$purchase['id']; ?>">
                <button type="submit" class="btn btn-outline-danger w-100 mt-3">
                    <i class="fa-solid fa-trash"></i> Delete Purchase
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
