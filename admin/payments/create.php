<?php
/**
 * CRUST FOOD - Record a payment.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'payments.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Orders available for payment (not fully paid yet)
 +----------------------------------------------------------------*/
$orderStmt = $pdo->query(
    "SELECT id, order_number, customer_name, total,
            (SELECT COALESCE(SUM(amount),0) FROM payments p WHERE p.order_id = orders.id AND p.status = 'paid') AS paid_amount
     FROM orders
     WHERE status NOT IN ('cancelled')
     ORDER BY created_at DESC
     LIMIT 200"
);
$orderList = $orderStmt->fetchAll();

/* ----------------------------------------------------------------
 |  Handle POST
 +----------------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $orderId = (int)($_POST['order_id'] ?? 0);
    $amount  = (float)($_POST['amount'] ?? 0);
    $method  = $_POST['method'] ?? 'cash';
    $status  = $_POST['status'] ?? 'paid';
    $reference = trim($_POST['reference'] ?? '');

    if (!$orderId) {
        set_flash('error', 'Please select an order.');
        redirect(BASE_URL . '/admin/payments/create.php');
    }
    $order = find('orders', $orderId);
    if (!$order) {
        set_flash('error', 'Order not found.');
        redirect(BASE_URL . '/admin/payments/create.php');
    }
    if ($amount <= 0) {
        set_flash('error', 'Amount must be greater than 0.');
        redirect(BASE_URL . '/admin/payments/create.php');
    }
    if (!in_array($method, PAYMENT_METHODS, true)) {
        set_flash('error', 'Invalid payment method.');
        redirect(BASE_URL . '/admin/payments/create.php');
    }
    if (!is_string($status) || !in_array($status, ['paid', 'failed'], true)) {
        set_flash('error', 'Select a valid payment status.');
        redirect(BASE_URL . '/admin/payments/create.php');
    }

    $paymentNumber = generate_payment_number();

    try {
        $pdo->beginTransaction();

        $lockOrder = $pdo->prepare('SELECT id, total, payment_status FROM orders WHERE id=? FOR UPDATE');
        $lockOrder->execute([$orderId]);
        $lockedOrder = $lockOrder->fetch();
        if (!$lockedOrder) {
            throw new RuntimeException('Order not found.');
        }

        $paidStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(p.amount),0)
              - COALESCE((SELECT SUM(pr.amount)
                          FROM payment_refunds pr
                          JOIN payments rp ON rp.id=pr.payment_id
                          WHERE rp.order_id=?),0)
             FROM payments p
             WHERE p.order_id=? AND p.status='paid'"
        );
        $paidStmt->execute([$orderId, $orderId]);
        $netPaid = round((float)$paidStmt->fetchColumn(), 2);
        $orderTotal = round((float)$lockedOrder['total'], 2);
        $remaining = round($orderTotal - $netPaid, 2);
        if ($status === 'paid' && $amount > max(0, $remaining)) {
            throw new RuntimeException(
                'Payment amount exceeds the remaining balance of ' . money(max(0, $remaining)) . '.'
            );
        }

        $pdo->prepare(
            "INSERT INTO payments
                (payment_number, order_id, amount, method, status, reference, received_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
        )->execute([
            $paymentNumber,
            $orderId,
            $amount,
            $method,
            $status,
            $reference !== '' ? $reference : null,
            $_SESSION['user_id'] ?? null,
        ]);

        $newPaymentId = (int)$pdo->lastInsertId();

        $newNetPaid = $status === 'paid'
            ? round($netPaid + $amount, 2)
            : $netPaid;
        $orderPaymentStatus = order_payment_status($orderTotal, $newNetPaid);
        $pdo->prepare("UPDATE orders SET payment_status = ?, payment_method = ?, updated_at=NOW() WHERE id = ?")
            ->execute([$orderPaymentStatus, $method, $orderId]);

        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', 'Failed to record payment: ' . $e->getMessage());
        redirect(BASE_URL . '/admin/payments/create.php');
    }

    log_activity('create', 'payments', "Recorded payment {$paymentNumber} for order {$order['order_number']} ({$amount})");
    set_flash('success', "Payment {$paymentNumber} recorded successfully.");
    redirect(BASE_URL . '/admin/payments/view.php?id=' . $newPaymentId);
}

$page_title = 'Record Payment';
$active     = 'payments';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-cash-register text-warning me-2"></i>Record Payment</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/payments/">Payments</a> &rsaquo; New</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/payments/" class="btn-outline-crust">
        <i class="fa-solid fa-arrow-left"></i> Back
    </a>
</div>

<div class="row">
    <div class="col-lg-7">
        <div class="crust-card">
            <div class="card-header">
                <h5><i class="fa-solid fa-money-bill text-warning me-2"></i>Payment Details</h5>
            </div>
            <div class="card-body">
                <form method="post" action="<?php echo BASE_URL; ?>/admin/payments/create.php" id="payForm">
                    <?php echo csrf_field(); ?>

                    <div class="mb-3">
                        <label class="form-label">Order <span class="required">*</span></label>
                        <select name="order_id" id="orderSelect" class="form-select" required>
                            <option value="">-- Select order --</option>
                            <?php foreach ($orderList as $o): $due = max(0, $o['total'] - $o['paid_amount']); ?>
                                <option value="<?php echo (int)$o['id']; ?>"
                                        data-total="<?php echo (float)$o['total']; ?>"
                                        data-paid="<?php echo (float)$o['paid_amount']; ?>"
                                        data-due="<?php echo (float)$due; ?>">
                                    <?php echo e($o['order_number']); ?>
                                    - <?php echo e($o['customer_name'] ?: 'Walk-in'); ?>
                                    (Due: <?php echo money($due); ?> / Total: <?php echo money($o['total']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$orderList): ?>
                            <small class="text-muted">No orders available for payment right now.</small>
                        <?php endif; ?>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Amount <span class="required">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><?php echo e(setting('currency_symbol', 'Rs ')); ?></span>
                                <input type="number" name="amount" id="amountInput" class="form-control"
                                       step="0.01" min="0.01" required>
                            </div>
                            <small class="text-muted" id="dueHint"></small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Method <span class="required">*</span></label>
                            <select name="method" class="form-select">
                                <?php foreach (PAYMENT_METHODS as $m): ?>
                                    <option value="<?php echo e($m); ?>"><?php echo e(PAYMENT_METHOD_LABELS[$m]); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="paid">Paid</option>
                                <option value="failed">Failed</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Reference / Transaction ID</label>
                            <input type="text" name="reference" class="form-control" placeholder="e.g. TXN-12345">
                        </div>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-check"></i> Save Payment</button>
                        <a href="<?php echo BASE_URL; ?>/admin/payments/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="crust-card">
            <div class="card-header">
                <h5><i class="fa-solid fa-circle-info text-warning me-2"></i>Order Summary</h5>
            </div>
            <div class="card-body">
                <div id="orderSummary" class="empty-state" style="padding:24px;">
                    <i class="fa-solid fa-receipt"></i>
                    <p class="mb-0">Pick an order to see its summary.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const CURRENCY = <?php echo json_encode(setting('currency_symbol', 'Rs ')); ?>;
document.getElementById('orderSelect').addEventListener('change', function() {
    const opt = this.options[this.selectedIndex];
    const summary = document.getElementById('orderSummary');
    const amountInput = document.getElementById('amountInput');
    const dueHint = document.getElementById('dueHint');

    if (!this.value) {
        summary.innerHTML = '<div class="empty-state" style="padding:24px;"><i class="fa-solid fa-receipt"></i><p class="mb-0">Pick an order to see its summary.</p></div>';
        amountInput.value = '';
        dueHint.textContent = '';
        return;
    }
    const total = parseFloat(opt.dataset.total);
    const paid  = parseFloat(opt.dataset.paid);
    const due   = parseFloat(opt.dataset.due);

    summary.innerHTML = `
        <table class="table table-borderless table-sm mb-0">
            <tr><td class="text-muted">Order Total</td><td class="text-end fw-600">${CURRENCY}${total.toFixed(0)}</td></tr>
            <tr><td class="text-muted">Already Paid</td><td class="text-end text-success">${CURRENCY}${paid.toFixed(0)}</td></tr>
            <tr><td class="fw-700">Outstanding</td><td class="text-end fw-700 text-danger">${CURRENCY}${due.toFixed(0)}</td></tr>
        </table>`;

    amountInput.value = due.toFixed(2);
    dueHint.textContent = 'Outstanding amount auto-filled. Adjust if needed.';
});
</script>

<?php require __DIR__ . '/../../includes/footer.php';
