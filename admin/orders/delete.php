<?php
/**
 * CRUST FOOD - Delete order (POST only, pending only).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'orders.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/admin/orders/');
}

csrf_verify();

$orderId = (int)($_POST['id'] ?? 0);
if (!$orderId) {
    set_flash('error', 'Invalid order.');
    redirect(BASE_URL . '/admin/orders/');
}

$order = find('orders', $orderId);
if (!$order) {
    set_flash('error', 'Order not found.');
    redirect(BASE_URL . '/admin/orders/');
}

if ($order['status'] !== 'pending') {
    set_flash('error', 'Only pending orders can be deleted.');
    redirect(BASE_URL . '/admin/orders/view.php?id=' . $orderId);
}

$pdo = db();
try {
    $pdo->beginTransaction();
    // order_items and order_status_history cascade on FK
    $pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([$orderId]);
    if ($order['table_id']) {
        $pdo->prepare(
            "UPDATE tables
             SET status = 'available', updated_at = NOW()
             WHERE id = ? AND status = 'occupied'
               AND NOT EXISTS (
                   SELECT 1
                   FROM orders active_order
                   WHERE active_order.table_id = ?
                     AND active_order.order_type = 'dine_in'
                     AND active_order.status NOT IN ('completed', 'delivered', 'cancelled')
               )"
        )->execute([$order['table_id'], $order['table_id']]);
    }
    $pdo->commit();
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', 'Failed to delete order: ' . $e->getMessage());
    redirect(BASE_URL . '/admin/orders/view.php?id=' . $orderId);
}

log_activity('delete', 'orders', "Deleted order {$order['order_number']}");
set_flash('success', "Order {$order['order_number']} deleted.");
redirect(BASE_URL . '/admin/orders/');
