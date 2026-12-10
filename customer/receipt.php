<?php
/**
 * CRUST FOOD - Customer order receipt.
 * Receipts are available only to the customer who placed the order.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/constants.php';

$orderId = (int)($_GET['id'] ?? 0);
if (!is_customer_logged_in()) {
    set_flash('info', 'Please log in to view your receipt.');
    redirect(BASE_URL . '/customer/login.php?redirect=' . urlencode(BASE_URL . '/customer/receipt.php?id=' . $orderId));
}

$pdo = db();
$stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND customer_id = ? LIMIT 1');
$stmt->execute([$orderId, (int)$_SESSION['customer_id']]);
$order = $stmt->fetch();
if (!$order) {
    set_flash('error', 'Receipt not found for your account.');
    redirect(BASE_URL . '/customer/orders.php');
}

$itemStmt = $pdo->prepare('SELECT food_name, quantity, price, subtotal FROM order_items WHERE order_id = ? ORDER BY id');
$itemStmt->execute([$orderId]);
$items = $itemStmt->fetchAll();

$page_title = 'Receipt ' . $order['order_number'];
$active_page = 'orders';
require __DIR__ . '/header.php';
?>

<style>
.receipt-wrap { max-width: 860px; margin: 32px auto; }
.receipt-card { background: #fff; border: 1px solid #e8e2df; border-radius: 16px; padding: 32px; box-shadow: 0 12px 35px rgba(30, 15, 20, .08); }
.receipt-brand { display: flex; align-items: center; gap: 12px; }
.receipt-mark { width: 48px; height: 48px; display: grid; place-items: center; border-radius: 14px; background: #5b1528; color: #f5c400; font-size: 24px; }
.receipt-brand h1 { margin: 0; color: #23171a; font-size: 23px; font-weight: 900; }
.receipt-brand p { margin: 2px 0 0; color: #777; font-size: 13px; }
.receipt-meta { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; margin: 24px 0; }
.receipt-meta strong { display: block; color: #30272a; font-size: 13px; }
.receipt-meta span { color: #696164; font-size: 14px; overflow-wrap: anywhere; }
.receipt-table { width: 100%; border-collapse: collapse; margin: 18px 0; }
.receipt-table th, .receipt-table td { border-bottom: 1px solid #eee8e5; padding: 12px 8px; text-align: left; }
.receipt-table th { color: #6b5b60; font-size: 12px; text-transform: uppercase; }
.receipt-table .number { text-align: right; white-space: nowrap; }
.receipt-total { max-width: 340px; margin-left: auto; }
.receipt-total > div { display: flex; justify-content: space-between; gap: 16px; padding: 6px 0; color: #64585b; }
.receipt-total .grand-total { margin-top: 6px; border-top: 2px solid #5b1528; padding-top: 12px; color: #21171a; font-size: 19px; font-weight: 900; }
.receipt-thanks { margin: 28px 0 0; padding: 16px; border-radius: 10px; background: #fff8df; color: #604d12; text-align: center; }
@media (max-width: 575px) {
    .receipt-wrap { margin: 16px auto; }
    .receipt-card { padding: 20px 16px; }
    .receipt-meta { grid-template-columns: 1fr; gap: 12px; }
    .receipt-table th, .receipt-table td { padding: 9px 5px; font-size: 12px; }
}
@media print {
    @page { margin: 14mm; }
    body { background: #fff !important; color: #111 !important; }
    header, footer, nav, .no-print, .customer-header, .customer-footer { display: none !important; }
    .receipt-wrap { max-width: none; margin: 0; }
    .receipt-card { border: 0; border-radius: 0; padding: 0; box-shadow: none; }
    .receipt-thanks { background: #fff !important; border: 1px solid #ddd; }
}
</style>

<section class="receipt-wrap container">
    <article class="receipt-card">
        <div class="receipt-brand">
            <div class="receipt-mark" aria-hidden="true"><i class="fa-solid fa-pizza-slice"></i></div>
            <div>
                <h1><?php echo e(setting('restaurant_name', 'CRUST HOUSE')); ?></h1>
                <p>Food Delivery System</p>
            </div>
        </div>

        <div class="receipt-meta">
            <div><strong>Order ID</strong><span><?php echo e($order['order_number']); ?></span></div>
            <div><strong>Order Date</strong><span><?php echo e(fmt_datetime($order['created_at'])); ?></span></div>
            <div><strong>Customer</strong><span><?php echo e($order['customer_name']); ?></span></div>
            <div><strong>Phone</strong><span><?php echo e($order['customer_phone']); ?></span></div>
            <div><strong>Delivery Address</strong><span><?php echo e($order['delivery_address'] ?: ORDER_TYPE_LABELS[$order['order_type']]); ?></span></div>
            <div><strong>Payment Method</strong><span><?php echo e(PAYMENT_METHOD_LABELS[$order['payment_method']] ?? ucfirst((string)$order['payment_method'])); ?></span></div>
            <div><strong>Payment Status</strong><span><?php echo e(PAYMENT_STATUS_LABELS[$order['payment_status']] ?? ucfirst($order['payment_status'])); ?></span></div>
            <div><strong>Order Status</strong><span><?php echo e(order_status_label($order['status'], $order['order_type'])); ?></span></div>
        </div>

        <table class="receipt-table">
            <thead>
                <tr><th>Product</th><th class="number">Quantity</th><th class="number">Unit Price</th><th class="number">Amount</th></tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td><?php echo e($item['food_name']); ?></td>
                        <td class="number"><?php echo (int)$item['quantity']; ?></td>
                        <td class="number"><?php echo e(money($item['price'])); ?></td>
                        <td class="number"><?php echo e(money($item['subtotal'])); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="receipt-total">
            <div><span>Subtotal</span><strong><?php echo e(money($order['subtotal'])); ?></strong></div>
            <div><span>Delivery Charge</span><strong><?php echo e(money($order['delivery_charge'])); ?></strong></div>
            <div class="grand-total"><span>Grand Total</span><span><?php echo e(money($order['total'])); ?></span></div>
        </div>

        <p class="receipt-thanks">Thank you for ordering from <?php echo e(setting('restaurant_name', 'CRUST HOUSE')); ?>. We appreciate your business!</p>
    </article>

    <div class="d-flex flex-wrap justify-content-center gap-2 mt-3 no-print">
        <button type="button" class="btn-crust" onclick="window.print()"><i class="fa-solid fa-print"></i> Print Receipt</button>
        <a class="btn-outline-crust" href="<?php echo BASE_URL; ?>/customer/index.php"><i class="fa-solid fa-house"></i> Back to Home</a>
        <a class="btn-crust-dark" href="<?php echo BASE_URL; ?>/customer/orders.php"><i class="fa-solid fa-receipt"></i> View My Orders</a>
    </div>
</section>

<?php require __DIR__ . '/footer.php'; ?>
