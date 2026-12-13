<?php
/**
 * CRUST FOOD - Printable payment receipt.
 * Standalone (no admin sidebar).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'payments.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$paymentId = (int)($_GET['id'] ?? 0);
if (!$paymentId) {
    redirect(BASE_URL . '/admin/payments/');
}

$pdo = db();
$stmt = $pdo->prepare(
    "SELECT p.*, o.order_number, o.customer_name, o.customer_phone
     FROM payments p
     JOIN orders o ON o.id = p.order_id
     WHERE p.id = ?"
);
$stmt->execute([$paymentId]);
$payment = $stmt->fetch();
if (!$payment) {
    redirect(BASE_URL . '/admin/payments/');
}

$restaurantName = setting('restaurant_name', 'CRUST FOOD');
$restaurantAddr = setting('restaurant_address', '');
$restaurantPh   = setting('restaurant_phone', '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payment Receipt - <?php echo e($payment['payment_number']); ?></title>
    <link href="<?php echo ASSETS_URL; ?>/css/style.css" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>/css/admin.css" rel="stylesheet">
    <style>
        body { background:#fff; font-family:'Courier New', monospace; }
        .receipt-wrap { max-width: 380px; margin: 20px auto; padding: 16px; }
        .receipt-actions { text-align:center; margin: 12px 0 20px; }
        .receipt-actions button {
            background:#111; color:#F5C400; border:none;
            padding:10px 24px; border-radius:8px; font-weight:700; cursor:pointer;
        }
        .receipt-actions .refund-action {
            display:inline-block; background:#b42318; color:#fff; border:none;
            padding:10px 16px; border-radius:8px; font-weight:700; text-decoration:none;
        }
        .receipt-logo { display:block; width:76px; height:74px; object-fit:contain; margin:0 auto 8px; }
        @media print { .receipt-actions { display:none; } }
    </style>
</head>
<body>
<div class="receipt-wrap">
    <div class="receipt-actions no-print">
        <button onclick="window.print()"><i class="fa-solid fa-print"></i> Print Receipt</button>
        <?php if ($payment['method'] === 'cash' && $payment['status'] === 'paid'): ?>
            <a class="refund-action" href="<?php echo BASE_URL; ?>/admin/payments/view.php?id=<?php echo (int)$payment['id']; ?>&amp;refund=1" style="margin-left:10px;">
                <i class="fa-solid fa-rotate-left"></i> Refund Cash
            </a>
        <?php endif; ?>
        <a href="<?php echo BASE_URL; ?>/admin/payments/view.php?id=<?php echo (int)$payment['id']; ?>" style="margin-left:10px;">Back</a>
    </div>
    <div class="receipt">
        <img class="receipt-logo" src="<?php echo ASSETS_URL; ?>/images/logo/crust-house-logo.png" alt="Crust House logo">
        <h3><?php echo e($restaurantName); ?></h3>
        <p style="text-align:center; margin:4px 0;">
            <?php echo e($restaurantAddr); ?><br>
            <?php if ($restaurantPh): ?>Tel: <?php echo e($restaurantPh); ?><?php endif; ?>
        </p>
        <hr>
        <h4 style="text-align:center;">PAYMENT RECEIPT</h4>
        <hr>
        <table>
            <tr><td>Payment #</td><td class="text-right"><?php echo e($payment['payment_number']); ?></td></tr>
            <tr><td>Date</td><td class="text-right"><?php echo e(date('d M, Y h:i A', strtotime($payment['created_at']))); ?></td></tr>
            <tr><td>Order #</td><td class="text-right"><?php echo e($payment['order_number']); ?></td></tr>
            <?php if ($payment['customer_name']): ?>
                <tr><td>Customer</td><td class="text-right"><?php echo e($payment['customer_name']); ?></td></tr>
            <?php endif; ?>
            <?php if ($payment['customer_phone']): ?>
                <tr><td>Phone</td><td class="text-right"><?php echo e($payment['customer_phone']); ?></td></tr>
            <?php endif; ?>
        </table>
        <hr>
        <table>
            <tr style="font-size:14px;">
                <td style="font-weight:bold;">Amount Paid</td>
                <td class="text-right" style="font-weight:bold;"><?php echo e(money($payment['amount'])); ?></td>
            </tr>
            <tr><td>Method</td><td class="text-right"><?php echo e(PAYMENT_METHOD_LABELS[$payment['method']] ?? $payment['method']); ?></td></tr>
            <tr>
                <td>Status</td>
                <td class="text-right"><?php echo e(PAYMENT_STATUS_LABELS[$payment['status']] ?? $payment['status']); ?></td>
            </tr>
            <?php if ($payment['reference']): ?>
                <tr><td>Reference</td><td class="text-right"><?php echo e($payment['reference']); ?></td></tr>
            <?php endif; ?>
        </table>
        <hr>
        <p style="text-align:center;">
            Thank you!<br>
            This is a computer generated receipt.
        </p>
    </div>
</div>
</body>
</html>
