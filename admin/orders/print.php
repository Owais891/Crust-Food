<?php
/**
 * CRUST FOOD - Printable order receipt.
 * Standalone page (no admin sidebar).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'orders.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$orderId = (int)($_GET['id'] ?? 0);
$order   = $orderId ? find('orders', $orderId) : null;
if (!$order) {
    set_flash('error', 'Order not found.');
    redirect(BASE_URL . '/admin/orders/');
}

$pdo = db();
$itemStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id");
$itemStmt->execute([$orderId]);
$items = $itemStmt->fetchAll();
$table = null;
if (!empty($order['table_id'])) {
    $tableStmt = $pdo->prepare('SELECT table_number, location FROM tables WHERE id = ?');
    $tableStmt->execute([(int)$order['table_id']]);
    $table = $tableStmt->fetch() ?: null;
}
$paymentStmt = $pdo->prepare('SELECT id, payment_number, reference, method, status FROM payments WHERE order_id = ? ORDER BY created_at DESC LIMIT 1');
$paymentStmt->execute([$orderId]);
$payment = $paymentStmt->fetch() ?: null;

$paidStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(p.amount),0) AS paid,
            COALESCE((SELECT SUM(pr.amount) FROM payment_refunds pr
                      JOIN payments pp ON pp.id = pr.payment_id
                      WHERE pp.order_id = ?),0) AS refunded
     FROM payments p WHERE p.order_id = ? AND p.status = 'paid'"
);
$paidStmt->execute([$orderId, $orderId]);
$paymentTotals = $paidStmt->fetch() ?: ['paid'=>0,'refunded'=>0];
$netPaid = max(0, round((float)$paymentTotals['paid'] - (float)$paymentTotals['refunded'], 2));
$remainingBalance = max(0, round((float)$order['total'] - $netPaid, 2));

$modStmt = $pdo->prepare(
    "SELECT om.reason, om.created_at, u.name AS changed_by_name
     FROM order_modifications om
     LEFT JOIN users u ON u.id = om.changed_by
     WHERE om.order_id = ?
     ORDER BY om.revision DESC, om.id DESC
     LIMIT 1"
);
$modStmt->execute([$orderId]);
$latestModification = $modStmt->fetch() ?: null;

$restaurantName = setting('restaurant_name', 'CRUST FOOD');
$restaurantAddr = setting('restaurant_address', '');
$restaurantPh   = setting('restaurant_phone', '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt - <?php echo e($order['order_number']); ?></title>
    <link href="<?php echo ASSETS_URL; ?>/css/style.css" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>/css/admin.css" rel="stylesheet">
    <style>
        body { background: #fff; font-family: 'Courier New', monospace; }
        .receipt-wrap { max-width: 360px; margin: 20px auto; padding: 16px; }
        .receipt-actions { text-align:center; margin: 12px 0 20px; }
        .receipt-actions button {
            background:#111; color:#F5C400; border:none;
            padding:10px 24px; border-radius:8px; font-weight:700; cursor:pointer;
        }
        .receipt-actions .refund-action {
            display:inline-block; background:#b42318; color:#fff; border:none;
            padding:10px 16px; border-radius:8px; font-weight:700; text-decoration:none;
        }
        @media print { .receipt-actions { display:none; } }
        .receipt-logo { display:block; width:76px; height:74px; object-fit:contain; margin:0 auto 8px; }
    </style>
</head>
<body>
<div class="receipt-wrap">
    <div class="receipt-actions no-print">
        <button onclick="window.print()"><i class="fa-solid fa-print"></i> Print Receipt</button>
        <?php if ($payment && $payment['method'] === 'cash' && $payment['status'] === 'paid' && can('payments.manage')): ?>
            <a class="refund-action" href="<?php echo BASE_URL; ?>/admin/payments/view.php?id=<?php echo (int)$payment['id']; ?>&amp;refund=1" style="margin-left:10px;">
                <i class="fa-solid fa-rotate-left"></i> Refund Cash
            </a>
        <?php endif; ?>
        <a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$order['id']; ?>" style="margin-left:10px;">Back</a>
    </div>
    <div class="receipt">
        <img class="receipt-logo" src="<?php echo ASSETS_URL; ?>/images/logo/crust-house-logo.png" alt="Crust House logo">
        <h3><?php echo e($restaurantName); ?></h3>
        <p style="text-align:center; margin:4px 0;">
            <?php echo e($restaurantAddr); ?><br>
            <?php if ($restaurantPh): ?>Tel: <?php echo e($restaurantPh); ?><?php endif; ?>
        </p>
        <hr>
        <table>
            <tr><td>Order ID</td><td class="text-right"><?php echo (int)$order['id']; ?></td></tr>
            <tr><td>Order #</td><td class="text-right"><?php echo e($order['order_number']); ?></td></tr>
            <tr><td>Date</td><td class="text-right"><?php echo e(date('d M, Y h:i A', strtotime($order['created_at']))); ?></td></tr>
            <tr><td>Type</td><td class="text-right"><?php echo e(ORDER_TYPE_LABELS[$order['order_type']] ?? $order['order_type']); ?></td></tr>
            <?php if ($table): ?>
                <tr><td>Table</td><td class="text-right"><?php echo e($table['table_number']); ?> · <?php echo e($table['location']); ?></td></tr>
            <?php endif; ?>
            <?php if ($order['order_type'] === 'delivery' && !empty($order['delivery_address'])): ?>
                <tr><td>Delivery Address</td><td class="text-right"><?php echo e($order['delivery_address']); ?></td></tr>
            <?php endif; ?>
            <?php if ($order['customer_name']): ?>
                <tr><td>Customer</td><td class="text-right"><?php echo e($order['customer_name']); ?></td></tr>
            <?php endif; ?>
            <?php if ($order['customer_phone']): ?>
                <tr><td>Phone</td><td class="text-right"><?php echo e($order['customer_phone']); ?></td></tr>
            <?php endif; ?>
            <?php if (!empty($order['special_instructions'])): ?>
                <tr><td>Instructions</td><td class="text-right"><?php echo e($order['special_instructions']); ?></td></tr>
            <?php endif; ?>
            <?php if ($latestModification): ?>
                <tr>
                    <td>Last Adjustment</td>
                    <td class="text-right">
                        <?php echo e($latestModification['reason']); ?><br>
                        <?php echo e(date('d M Y, h:i A', strtotime($latestModification['created_at']))); ?>
                        <?php if (!empty($latestModification['changed_by_name'])): ?> · <?php echo e($latestModification['changed_by_name']); ?><?php endif; ?>
                    </td>
                </tr>
            <?php endif; ?>
        </table>
        <hr>
        <table>
            <thead>
                <tr>
                    <th style="text-align:left;">Item</th>
                    <th style="text-align:center;">Qty</th>
                    <th style="text-align:center;">Cancel</th>
                    <th style="text-align:right;">Amt</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td>
                            <?php echo e($it['food_name']); ?>
                            <?php if ((int)$it['cancelled_quantity'] > 0): ?>
                                <br><small><?php echo (int)$it['original_quantity']; ?> original · <?php echo (int)$it['cancelled_quantity']; ?> cancelled · <?php echo (int)$it['quantity']; ?> billed</small>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:center;"><?php echo (int)$it['quantity']; ?></td>
                        <td style="text-align:center;"><?php echo (int)$it['cancelled_quantity']; ?></td>
                        <td style="text-align:right;"><?php echo e(money($it['subtotal'])); ?></td>
                    </tr>
                    <?php if (!empty($it['notes'])): ?>
                        <tr><td colspan="3" style="font-size:11px; font-style:italic; padding-left:8px;">~ <?php echo e($it['notes']); ?></td></tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
        <hr>
        <table>
            <tr><td>Subtotal</td><td class="text-right"><?php echo e(money($order['subtotal'])); ?></td></tr>
            <?php if ((float)$order['discount'] > 0): ?>
                <tr>
                    <td>Discount<?php echo $order['discount_type'] === 'percent' ? ' (' . e($order['discount']) . '%)' : ''; ?></td>
                    <td class="text-right">- <?php echo e(money($order['discount_type'] === 'percent' ? $order['subtotal'] * $order['discount'] / 100 : $order['discount'])); ?></td>
                </tr>
            <?php endif; ?>
            <?php if ((float)$order['delivery_charge'] > 0): ?>
                <tr><td>Delivery</td><td class="text-right"><?php echo e(money($order['delivery_charge'])); ?></td></tr>
            <?php endif; ?>
            <tr style="font-size:14px; font-weight:bold;">
                <td>TOTAL</td><td class="text-right"><?php echo e(money($order['total'])); ?></td>
            </tr>
            <tr><td>Paid Amount</td><td class="text-right"><?php echo e(money($netPaid)); ?></td></tr>
            <tr><td>Remaining Balance</td><td class="text-right"><?php echo e(money($remainingBalance)); ?></td></tr>
        </table>
        <hr>
        <p style="text-align:center;">
            Payment: <?php echo e(PAYMENT_METHOD_LABELS[$order['payment_method']] ?? $order['payment_method']); ?> (<?php echo e(PAYMENT_STATUS_LABELS[$order['payment_status']] ?? $order['payment_status']); ?>)<br>
            <?php if ($payment): ?>
                Payment #: <?php echo e($payment['payment_number']); ?><br>
                <?php if (!empty($payment['reference'])): ?>Reference: <?php echo e($payment['reference']); ?><br><?php endif; ?>
            <?php endif; ?>
            <br>
            Thank you for dining with us!<br>
            <?php echo e(setting('restaurant_tagline', 'Premium Fast Food Restaurant')); ?>
        </p>
    </div>
</div>
</body>
</html>
