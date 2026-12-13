<?php
/**
 * CRUST FOOD - Supplier detail view.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'suppliers.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    set_flash('error', 'Invalid supplier ID.');
    redirect(BASE_URL . '/admin/suppliers/');
}

$supplier = find('suppliers', $id);
if (!$supplier) {
    set_flash('error', 'Supplier not found.');
    redirect(BASE_URL . '/admin/suppliers/');
}

/* Purchase history for this supplier */
$purStmt = $pdo->prepare(
    "SELECT p.*,
            (SELECT COUNT(*) FROM purchase_items pi WHERE pi.purchase_id = p.id) AS item_count
     FROM purchases p
     WHERE p.supplier_id = ?
     ORDER BY p.created_at DESC, p.id DESC"
);
$purStmt->execute([$id]);
$purchases = $purStmt->fetchAll();

$supplierPaymentsStmt = $pdo->prepare(
    "SELECT sp.*, p.purchase_number, u.name AS recorded_by_name
     FROM supplier_payments sp
     LEFT JOIN purchases p ON p.id = sp.purchase_id
     LEFT JOIN users u ON u.id = sp.recorded_by
     WHERE sp.supplier_id = ?
     ORDER BY sp.created_at DESC, sp.id DESC"
);
$supplierPaymentsStmt->execute([$id]);
$supplierPayments = $supplierPaymentsStmt->fetchAll();

$totalPurchased = (float)array_sum(array_map(fn($p) => (float)$p['total'], $purchases));
$totalPaid      = (float)array_sum(array_map(fn($p) => (float)$p['paid'], $purchases));
$unlinkedPaymentsStmt = $pdo->prepare(
    'SELECT COALESCE(SUM(amount), 0) FROM supplier_payments WHERE supplier_id = ? AND purchase_id IS NULL'
);
$unlinkedPaymentsStmt->execute([$id]);
$totalPaid += (float)$unlinkedPaymentsStmt->fetchColumn();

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

$page_title = 'Supplier: ' . $supplier['name'];
$active     = 'suppliers';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-truck text-warning me-2"></i><?php echo e($supplier['name']); ?></h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/suppliers/">Suppliers</a> &rsaquo; <?php echo e($supplier['name']); ?></p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo BASE_URL; ?>/admin/suppliers/edit.php?id=<?php echo (int)$supplier['id']; ?>" class="btn-crust-dark">
            <i class="fa-solid fa-pen"></i> Edit
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/suppliers/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <!-- Supplier info -->
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-circle-info text-warning me-2"></i>Supplier Information</h5></div>
            <div class="card-body">
                <table class="table table-borderless table-sm mb-0">
                    <tr><td class="text-muted" style="width:130px;">Name</td><td class="fw-600"><?php echo e($supplier['name']); ?></td></tr>
                    <tr><td class="text-muted">Contact Person</td><td><?php echo e($supplier['contact_person'] ?: '—'); ?></td></tr>
                    <tr><td class="text-muted">Phone</td><td><?php echo e($supplier['phone'] ?: '—'); ?></td></tr>
                    <tr><td class="text-muted">Email</td><td><?php echo $supplier['email'] ? '<a href="mailto:' . e($supplier['email']) . '">' . e($supplier['email']) . '</a>' : '—'; ?></td></tr>
                    <tr><td class="text-muted">Address</td><td><?php echo $supplier['address'] ? nl2br(e($supplier['address'])) : '—'; ?></td></tr>
                    <tr><td class="text-muted">Status</td><td>
                        <?php if ($supplier['status'] === 'active'): ?>
                            <span class="badge-status badge-success">Active</span>
                        <?php else: ?>
                            <span class="badge-status badge-danger">Inactive</span>
                        <?php endif; ?>
                    </td></tr>
                    <tr><td class="text-muted">Created</td><td><?php echo e(fmt_datetime($supplier['created_at'])); ?></td></tr>
                </table>
            </div>
        </div>

        <!-- Outstanding balance -->
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-money-bill-wave text-warning me-2"></i>Outstanding Balance</h5></div>
            <div class="card-body text-center">
                <p class="fs-2 fw-800 <?php echo (float)$supplier['outstanding'] > 0 ? 'text-danger' : 'text-success'; ?> mb-1">
                    <?php echo money($supplier['outstanding']); ?>
                </p>
                <p class="fs-7 text-muted mb-3">
                    <?php echo (float)$supplier['outstanding'] > 0 ? 'Amount owed to this supplier' : 'No outstanding amount'; ?>
                </p>
                <?php if ($supplier['status'] === 'active'): ?>
                    <a href="<?php echo BASE_URL; ?>/admin/purchases/create.php?supplier_id=<?php echo (int)$supplier['id']; ?>" class="btn-crust w-100">
                        <i class="fa-solid fa-cart-plus"></i> New Purchase
                    </a>
                <?php endif; ?>
                <?php if ((float)$supplier['outstanding'] > 0): ?>
                    <button type="button" class="btn-crust w-100 mt-2" data-bs-toggle="modal" data-bs-target="#supplierBalancePaymentModal">
                        <i class="fa-solid fa-money-bill-wave"></i> Record Payment
                    </button>
                <?php endif; ?>
                <?php if ((float)$supplier['outstanding'] > 0): ?>
                    <form method="POST" action="<?php echo BASE_URL; ?>/admin/suppliers/write_off_balance.php"
                          class="mt-2"
                          data-confirm="<?php echo e('Write off the outstanding balance of ' . money($supplier['outstanding']) . '? This is not a payment; purchase history will be kept.'); ?>">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="id" value="<?php echo (int)$supplier['id']; ?>">
                        <button type="submit" class="btn-outline-crust w-100">
                            <i class="fa-solid fa-eraser"></i> Write Off Outstanding Balance
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- Mini stats -->
        <div class="row g-2">
            <div class="col-4">
                <div class="stat-card">
                    <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-cart-shopping"></i></div>
                    <div class="stat-info"><p class="stat-value"><?php echo count($purchases); ?></p><p class="stat-label">Purchases</p></div>
                </div>
            </div>
            <div class="col-4">
                <div class="stat-card">
                    <div class="stat-icon bg-green-soft"><i class="fa-solid fa-coins"></i></div>
                    <div class="stat-info"><p class="stat-value"><?php echo money($totalPurchased); ?></p><p class="stat-label">Total Bought</p></div>
                </div>
            </div>
            <div class="col-4">
                <div class="stat-card">
                    <div class="stat-icon bg-green-soft"><i class="fa-solid fa-money-bill-wave"></i></div>
                    <div class="stat-info"><p class="stat-value"><?php echo money($totalPaid); ?></p><p class="stat-label">Total Paid</p></div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="crust-card mb-3">
            <div class="card-header">
                <h5><i class="fa-solid fa-money-bill-wave text-warning me-2"></i>Supplier Payment History (<?php echo count($supplierPayments); ?>)</h5>
            </div>
            <div class="card-body">
                <?php if (!$supplierPayments): ?>
                    <p class="text-muted mb-0">No supplier payments recorded yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table-crust">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Amount</th>
                                    <th>Applied to</th>
                                    <th>Method</th>
                                    <th>Reference</th>
                                    <th>Recorded by</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($supplierPayments as $payment): ?>
                                    <tr>
                                        <td><?php echo e(fmt_datetime($payment['created_at'])); ?></td>
                                        <td class="fw-600 text-success"><?php echo money($payment['amount']); ?></td>
                                        <td>
                                            <?php if ($payment['purchase_number']): ?>
                                                <a href="<?php echo BASE_URL; ?>/admin/purchases/view.php?id=<?php echo (int)$payment['purchase_id']; ?>">
                                                    <?php echo e($payment['purchase_number']); ?>
                                                </a>
                                            <?php else: ?>
                                                Supplier balance
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo e(PAYMENT_METHOD_LABELS[$payment['method']] ?? $payment['method']); ?></td>
                                        <td><?php echo e($payment['reference'] ?: '—'); ?></td>
                                        <td><?php echo e($payment['recorded_by_name'] ?: '—'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="crust-card">
            <div class="card-header">
                <h5><i class="fa-solid fa-clock-rotate-left text-warning me-2"></i>Purchase History (<?php echo count($purchases); ?>)</h5>
            </div>
            <div class="card-body">
                <?php if (!$purchases): ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-cart-shopping"></i>
                        <h5>No purchases yet</h5>
                        <p>This supplier has no recorded purchases.</p>
                        <a href="<?php echo BASE_URL; ?>/admin/purchases/create.php?supplier_id=<?php echo (int)$supplier['id']; ?>" class="btn-crust mt-2">
                            <i class="fa-solid fa-plus"></i> Create Purchase
                        </a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table-crust">
                            <thead>
                                <tr>
                                    <th>Purchase #</th>
                                    <th>Date</th>
                                    <th>Items</th>
                                    <th>Total</th>
                                    <th>Paid</th>
                                    <th>Payment Status</th>
                                    <th>Status</th>
                                    <th class="text-end" style="width:80px;">View</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($purchases as $p):
                                    $paymentStatus = purchase_payment_status((float)$p['total'], (float)$p['paid']);
                                ?>
                                    <tr>
                                        <td class="fw-600"><?php echo e($p['purchase_number']); ?></td>
                                        <td><?php echo e(fmt_date($p['created_at'])); ?></td>
                                        <td><?php echo (int)$p['item_count']; ?></td>
                                        <td class="fw-600"><?php echo money($p['total']); ?></td>
                                        <td><?php echo money($p['paid']); ?></td>
                                        <td>
                                            <span class="badge-status badge-<?php echo PURCHASE_PAYMENT_STATUS_COLORS[$paymentStatus]; ?>">
                                                <?php echo e(PURCHASE_PAYMENT_STATUS_LABELS[$paymentStatus]); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge-status badge-<?php echo $statusColors[$p['status']] ?? 'secondary'; ?>">
                                                <?php echo e($statusLabels[$p['status']] ?? $p['status']); ?>
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <a href="<?php echo BASE_URL; ?>/admin/purchases/view.php?id=<?php echo (int)$p['id']; ?>"
                                               class="action-btn" title="View"><i class="fa-solid fa-eye"></i></a>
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

<?php if ((float)$supplier['outstanding'] > 0): ?>
<div class="modal fade" id="supplierBalancePaymentModal" tabindex="-1" aria-labelledby="supplierBalancePaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="<?php echo BASE_URL; ?>/admin/suppliers/pay.php">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int)$supplier['id']; ?>">
                <div class="modal-header">
                    <h5 class="modal-title" id="supplierBalancePaymentModalLabel">Record Payment to Supplier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">Outstanding balance: <strong><?php echo money($supplier['outstanding']); ?></strong></p>
                    <div class="mb-3">
                        <label class="form-label">Amount <span class="required">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text"><?php echo e(setting('currency_symbol', 'Rs ')); ?></span>
                            <input type="number" name="amount" class="form-control" min="0.01"
                                   max="<?php echo number_format((float)$supplier['outstanding'], 2, '.', ''); ?>"
                                   step="0.01" value="<?php echo number_format((float)$supplier['outstanding'], 2, '.', ''); ?>" required>
                        </div>
                        <small class="text-muted">Payments are applied to the oldest unpaid received purchases first. Any remainder is applied to the supplier balance.</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Payment Method <span class="required">*</span></label>
                        <select name="method" class="form-select" required>
                            <?php foreach (PAYMENT_METHODS as $method): ?>
                                <option value="<?php echo e($method); ?>"><?php echo e(PAYMENT_METHOD_LABELS[$method]); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Reference / Transaction ID</label>
                        <input type="text" name="reference" class="form-control" maxlength="150">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-outline-crust" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-crust"><i class="fa-solid fa-check"></i> Save Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php';
