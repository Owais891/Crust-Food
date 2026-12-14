<?php
/**
 * CRUST FOOD - Printable kitchen prep ticket.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';

if (!can('orders.manage') && !can('kitchen.view')) {
    http_response_code(403);
    die('403 - Access denied.');
}

$orderId = (int)($_GET['id'] ?? 0);
$pdo = db();
$orderStmt = $pdo->prepare(
    "SELECT o.*, t.table_number
     FROM orders o
     LEFT JOIN tables t ON t.id = o.table_id
     WHERE o.id = ?"
);
$orderStmt->execute([$orderId]);
$order = $orderStmt->fetch();

if (!$order) {
    set_flash('error', 'Order not found.');
    redirect(BASE_URL . '/admin/kitchen/');
}

$itemStmt = $pdo->prepare(
    "SELECT food_name, quantity, original_quantity, cancelled_quantity, item_status, notes
     FROM order_items
     WHERE order_id = ?
     ORDER BY id"
);
$itemStmt->execute([$orderId]);
$items = $itemStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kitchen Ticket - <?php echo e($order['order_number']); ?></title>
    <style>
        body { margin: 0; color: #111; font: 16px/1.4 Arial, sans-serif; }
        .ticket { max-width: 420px; margin: 20px auto; padding: 18px; }
        .ticket-header, .ticket-actions { text-align: center; }
        .ticket-header h1 { margin: 0 0 8px; font-size: 24px; }
        .order-meta { display: flex; justify-content: space-between; gap: 12px; }
        .items { list-style: none; margin: 18px 0; padding: 0; }
        .items li { border-top: 1px dashed #555; padding: 12px 0; }
        .item-name { font-size: 20px; font-weight: 700; }
        .item-qty { float: right; font-size: 22px; font-weight: 700; }
        .item-notes { margin-top: 5px; font-size: 15px; }
        .instructions { border: 2px solid #111; padding: 10px; font-weight: 700; }
        .ticket-actions { margin: 0 0 18px; }
        .ticket-actions button, .ticket-actions a { margin: 4px; padding: 8px 14px; }
        @media print {
            .ticket { margin: 0; padding: 0; }
            .ticket-actions { display: none; }
        }
    </style>
</head>
<body>
<main class="ticket">
    <div class="ticket-actions">
        <button type="button" onclick="window.print()">Print Kitchen Ticket</button>
        <a href="<?php echo BASE_URL; ?>/admin/kitchen/">Back to Kitchen</a>
    </div>
    <header class="ticket-header">
        <h1>KITCHEN PREP TICKET</h1>
        <strong><?php echo e($order['order_number']); ?></strong>
    </header>
    <hr>
    <div class="order-meta">
        <span><?php echo e(ORDER_TYPE_LABELS[$order['order_type']] ?? $order['order_type']); ?></span>
        <time><?php echo e(date('d M Y, h:i A', strtotime($order['created_at']))); ?></time>
    </div>
    <?php if (!empty($order['table_number'])): ?>
        <p><strong>Table:</strong> <?php echo e($order['table_number']); ?></p>
    <?php endif; ?>
    <ul class="items">
        <?php foreach ($items as $item): ?>
            <?php if ((int)$item['quantity'] <= 0) continue; ?>
            <li>
                <span class="item-qty">×<?php echo (int)$item['quantity']; ?></span>
                <div class="item-name"><?php echo e($item['food_name']); ?></div>
                <?php if ((int)$item['cancelled_quantity'] > 0): ?>
                    <div class="item-notes">Cancelled quantity: <?php echo (int)$item['cancelled_quantity']; ?> · Original: <?php echo (int)$item['original_quantity']; ?></div>
                <?php endif; ?>
                <?php if (!empty($item['notes'])): ?>
                    <div class="item-notes"><?php echo e($item['notes']); ?></div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if (!empty($order['special_instructions'])): ?>
        <div class="instructions">
            <div>SPECIAL INSTRUCTIONS</div>
            <?php echo e($order['special_instructions']); ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
