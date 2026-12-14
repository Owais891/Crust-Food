<?php
/**
 * CRUST FOOD - Payment detail.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'payments.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$paymentId = (int)($_GET['id'] ?? 0);
if (!$paymentId) {
    set_flash('error', 'Invalid payment.');
    redirect(BASE_URL . '/admin/payments/');
}

/* ----------------------------------------------------------------
 |  Handle refund POST (must run BEFORE any HTML output / header.php)
 +----------------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'refund') {
    csrf_verify();

    $payCheck = $pdo->prepare(
        "SELECT p.*, o.order_number FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.id = ?"
    );
    $payCheck->execute([$paymentId]);
    $payRow = $payCheck->fetch();

    if (!$payRow) {
        set_flash('error', 'Payment not found.');
        redirect(BASE_URL . '/admin/payments/');
    }

    if ($payRow['method'] !== 'cash') {
        set_flash('error', 'Only cash payments can be refunded from this system.');
        redirect(BASE_URL . '/admin/payments/view.php?id=' . $paymentId);
    }

    $refundAmount = (float)($_POST['refund_amount'] ?? 0);
    $refundReason = trim($_POST['refund_reason'] ?? '');

    if ($refundAmount <= 0 || $refundAmount > (float)$payRow['amount']) {
        set_flash('error', 'Refund amount must be greater than 0 and not exceed the payment amount.');
        redirect(BASE_URL . '/admin/payments/view.php?id=' . $paymentId);
    }
    if ($refundReason === '') {
        set_flash('error', 'Refund reason is required.');
        redirect(BASE_URL . '/admin/payments/view.php?id=' . $paymentId);
    }
    if ($payRow['status'] !== 'paid') {
        set_flash('error', 'Only paid payments can be refunded.');
        redirect(BASE_URL . '/admin/payments/view.php?id=' . $paymentId);
    }

    try {
        $pdo->beginTransaction();
        $lockStmt = $pdo->prepare(
            "SELECT p.* FROM payments p WHERE p.id = ? FOR UPDATE"
        );
        $lockStmt->execute([$paymentId]);
        $lockedPayment = $lockStmt->fetch();
        if (!$lockedPayment || $lockedPayment['status'] !== 'paid') {
            throw new RuntimeException('This payment is no longer refundable.');
        }

        $refundStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(amount),0) FROM payment_refunds WHERE payment_id = ?"
        );
        $refundStmt->execute([$paymentId]);
        $alreadyRefunded = (float)$refundStmt->fetchColumn();
        $refundable = round((float)$lockedPayment['amount'] - $alreadyRefunded, 2);
        if ($refundAmount > $refundable) {
            throw new RuntimeException(
                'Refund amount exceeds the remaining refundable amount of ' . money($refundable) . '.'
            );
        }

        $pdo->prepare(
            "INSERT INTO payment_refunds (payment_id, amount, reason, processed_by, created_at)
             VALUES (?, ?, ?, ?, NOW())"
        )->execute([$paymentId, $refundAmount, $refundReason, $_SESSION['user_id'] ?? null]);

        $newRefundedTotal = round($alreadyRefunded + $refundAmount, 2);
        $paymentStatus = $newRefundedTotal >= (float)$lockedPayment['amount'] ? 'refunded' : 'paid';
        $pdo->prepare("UPDATE payments SET status = ?, updated_at = NOW() WHERE id = ?")
            ->execute([$paymentStatus, $paymentId]);

        $orderBalanceStmt = $pdo->prepare(
            "SELECT o.total,
                    COALESCE(SUM(CASE WHEN p.status='paid' THEN p.amount ELSE 0 END),0)
                      - COALESCE((SELECT SUM(pr.amount)
                                  FROM payment_refunds pr
                                  JOIN payments rp ON rp.id=pr.payment_id
                                  WHERE rp.order_id=o.id),0) AS net_paid
             FROM orders o
             LEFT JOIN payments p ON p.order_id=o.id
             WHERE o.id=?
             GROUP BY o.id,o.total"
        );
        $orderBalanceStmt->execute([$payRow['order_id']]);
        $orderBalance = $orderBalanceStmt->fetch();
        $netPaid = round((float)($orderBalance['net_paid'] ?? 0), 2);
        $orderTotal = round((float)($orderBalance['total'] ?? 0), 2);
        $orderPaymentStatus = order_payment_status($orderTotal, $netPaid);
        $pdo->prepare("UPDATE orders SET payment_status = ?, payment_method = ?, updated_at=NOW() WHERE id=?")
            ->execute([$orderPaymentStatus, $lockedPayment['method'], $payRow['order_id']]);
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', 'Failed to issue refund: ' . $e->getMessage());
        redirect(BASE_URL . '/admin/payments/view.php?id=' . $paymentId);
    }

    log_activity('refund', 'payments', "Refunded {$refundAmount} for payment {$payRow['payment_number']}");
    set_flash('success', 'Refund issued successfully.');
    redirect(BASE_URL . '/admin/payments/view.php?id=' . $paymentId);
}

/* ----------------------------------------------------------------
 |  Fetch payment + order info
 +----------------------------------------------------------------*/
$payStmt = $pdo->prepare(
    "SELECT p.*, o.order_number, o.customer_name, o.customer_phone, o.total AS order_total, o.status AS order_status,
            u.name AS received_by_name
     FROM payments p
     JOIN orders o ON o.id = p.order_id
     LEFT JOIN users u ON u.id = p.received_by
     WHERE p.id = ?"
);
$payStmt->execute([$paymentId]);
$payment = $payStmt->fetch();

if (!$payment) {
    set_flash('error', 'Payment not found.');
    redirect(BASE_URL . '/admin/payments/');
}
$canRefundCash = $payment['method'] === 'cash' && $payment['status'] === 'paid';
$refundRemainingStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(amount),0) FROM payment_refunds WHERE payment_id=?"
);
$refundRemainingStmt->execute([$paymentId]);
$refundRemaining = max(0, round((float)$payment['amount'] - (float)$refundRemainingStmt->fetchColumn(), 2));
$canRefundCash = $canRefundCash && $refundRemaining > 0;
$openRefundModal = $canRefundCash && ($_GET['refund'] ?? '') === '1';

// Refund history
$refStmt = $pdo->prepare(
    "SELECT pr.*, u.name AS processed_by_name
     FROM payment_refunds pr
     LEFT JOIN users u ON u.id = pr.processed_by
     WHERE pr.payment_id = ?
     ORDER BY pr.created_at DESC"
);
$refStmt->execute([$paymentId]);
$refunds = $refStmt->fetchAll();

$page_title = 'Payment ' . $payment['payment_number'];
$active     = 'payments';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>
            <i class="fa-solid fa-money-bill-wave text-warning me-2"></i>
            <?php echo e($payment['payment_number']); ?>
            <?php
            $payColor = ['paid' => 'success', 'failed' => 'danger', 'refunded' => 'secondary'];
            ?>
            <span class="badge-status badge-<?php echo $payColor[$payment['status']] ?? 'secondary'; ?> ms-2">
                <?php echo e(PAYMENT_STATUS_LABELS[$payment['status']] ?? $payment['status']); ?>
            </span>
        </h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/payments/">Payments</a> &rsaquo; <?php echo e($payment['payment_number']); ?></p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo BASE_URL; ?>/admin/payments/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <a href="<?php echo BASE_URL; ?>/admin/payments/print.php?id=<?php echo (int)$payment['id']; ?>" target="_blank" class="btn-crust-dark">
            <i class="fa-solid fa-print"></i> Print
        </a>
    </div>
</div>

<div class="row g-3">
    <!-- Left: payment details -->
    <div class="col-lg-8">
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-circle-info text-warning me-2"></i>Payment Information</h5></div>
            <div class="card-body">
                <table class="table table-borderless table-sm mb-0">
                    <tr><td class="text-muted" style="width:180px;">Payment #</td><td class="fw-600"><?php echo e($payment['payment_number']); ?></td></tr>
                    <tr><td class="text-muted">Amount</td><td class="fw-700 fs-5 text-warning"><?php echo money($payment['amount']); ?></td></tr>
                    <tr><td class="text-muted">Method</td><td><?php echo e(PAYMENT_METHOD_LABELS[$payment['method']] ?? $payment['method']); ?></td></tr>
                    <tr><td class="text-muted">Status</td><td>
                        <span class="badge-status badge-<?php echo $payColor[$payment['status']] ?? 'secondary'; ?>"><?php echo e(PAYMENT_STATUS_LABELS[$payment['status']] ?? $payment['status']); ?></span>
                    </td></tr>
                    <tr><td class="text-muted">Reference</td><td><?php echo $payment['reference'] ? e($payment['reference']) : '-'; ?></td></tr>
                    <tr><td class="text-muted">Received by</td><td><?php echo e($payment['received_by_name'] ?: '-'); ?></td></tr>
                    <tr><td class="text-muted">Date</td><td><?php echo e(fmt_datetime($payment['created_at'])); ?></td></tr>
                </table>
            </div>
        </div>

        <!-- Refund history -->
        <div class="crust-card">
            <div class="card-header">
                <h5><i class="fa-solid fa-rotate-left text-warning me-2"></i>Refund History</h5>
                <?php if ($canRefundCash): ?>
                    <button class="btn-crust btn-sm" data-bs-toggle="modal" data-bs-target="#refundModal">
                        <i class="fa-solid fa-rotate-left"></i> Issue Refund
                    </button>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if (!$refunds): ?>
                    <div class="empty-state" style="padding:20px;">
                        <i class="fa-solid fa-rotate-left"></i>
                        <p class="mb-0">No refunds issued yet.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table-crust">
                            <thead>
                                <tr>
                                    <th>Amount</th>
                                    <th>Reason</th>
                                    <th>Processed by</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($refunds as $r): ?>
                                    <tr>
                                        <td class="fw-600 text-danger">- <?php echo money($r['amount']); ?></td>
                                        <td><?php echo e($r['reason'] ?: '-'); ?></td>
                                        <td><?php echo e($r['processed_by_name'] ?: '-'); ?></td>
                                        <td><?php echo e(fmt_datetime($r['created_at'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right: linked order -->
    <div class="col-lg-4">
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-receipt text-warning me-2"></i>Linked Order</h5></div>
            <div class="card-body">
                <table class="table table-borderless table-sm mb-0">
                    <tr><td class="text-muted">Order #</td><td>
                        <a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$payment['order_id']; ?>" class="fw-600">
                            <?php echo e($payment['order_number']); ?>
                        </a>
                    </td></tr>
                    <tr><td class="text-muted">Customer</td><td><?php echo e($payment['customer_name'] ?: 'Walk-in'); ?></td></tr>
                    <tr><td class="text-muted">Phone</td><td><?php echo e($payment['customer_phone'] ?: '-'); ?></td></tr>
                    <tr><td class="text-muted">Order Total</td><td class="fw-600"><?php echo money($payment['order_total']); ?></td></tr>
                    <tr><td class="text-muted">Order Status</td><td>
                        <span class="badge-status badge-<?php echo ORDER_STATUS_COLORS[$payment['order_status']] ?? 'secondary'; ?>">
                            <?php echo e(ORDER_STATUS_LABELS[$payment['order_status']] ?? $payment['order_status']); ?>
                        </span>
                    </td></tr>
                </table>
                <a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$payment['order_id']; ?>" class="btn-outline-crust w-100 mt-3">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i> View Order
                </a>
            </div>
        </div>

    </div>
</div>

<!-- Refund Modal -->
<?php if ($canRefundCash): ?>
<div class="modal fade" id="refundModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="<?php echo BASE_URL; ?>/admin/payments/view.php?id=<?php echo (int)$payment['id']; ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="refund">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fa-solid fa-rotate-left text-danger me-2"></i>Issue Refund</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Refund Amount <span class="required">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text"><?php echo e(setting('currency_symbol', 'Rs ')); ?></span>
                            <input type="number" name="refund_amount" class="form-control"
                                   min="0.01" max="<?php echo $refundRemaining; ?>"
                                   value="<?php echo $refundRemaining; ?>" step="0.01" required>
                        </div>
                        <small class="text-muted">Original payment: <?php echo money($payment['amount']); ?></small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reason <span class="required">*</span></label>
                        <textarea name="refund_reason" class="form-control" rows="3" required placeholder="Reason for refund"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-outline-crust" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger"><i class="fa-solid fa-rotate-left"></i> Confirm Refund</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($openRefundModal): ?>
    <script>
    window.addEventListener('load', function() {
        const modal = document.getElementById('refundModal');
        if (modal && window.bootstrap) {
            window.bootstrap.Modal.getOrCreateInstance(modal).show();
        }
    });
    </script>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php';
