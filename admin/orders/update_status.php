<?php
/**
 * CRUST FOOD - Update order status (POST endpoint).
 * Handles inventory deduction when order preparation starts.
 *
 * Permission rules:
 *  - orders.manage → any valid status transition.
 *  - kitchen.view  → only forward kitchen transitions
 *                    (confirmed→preparing, preparing→ready, ready→completed).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/inventory_functions.php';

// Permission: full managers OR kitchen staff (for forward kitchen transitions)
$canManage  = can('orders.manage');
$canKitchen = can('kitchen.view');
if (!$canManage && !$canKitchen) {
    http_response_code(403);
    die('<div style="font-family:sans-serif;text-align:center;padding:60px;">
          <h2>403 - Access Denied</h2>
          <p>You do not have permission to update order status.</p>
          <a href="' . BASE_URL . '/admin/dashboard/">Back to Dashboard</a>
        </div>');
}

// Forward transitions kitchen staff are allowed to perform.
$kitchenTransitions = [
    'pending'   => 'accepted',
    'accepted'  => 'preparing',
    'confirmed' => 'preparing',
    'preparing' => 'ready',
    'ready'     => 'served',
    'served'    => 'completed',
];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/admin/orders/');
}

csrf_verify();

$orderId = (int)($_POST['order_id'] ?? 0);
$status  = $_POST['status'] ?? '';
$note    = trim($_POST['note'] ?? '');
$cancelReason = trim($_POST['cancel_reason'] ?? '');

if (!$orderId || !in_array($status, ORDER_STATUSES, true)) {
    set_flash('error', 'Invalid request.');
    redirect(BASE_URL . '/admin/orders/');
}

$order = find('orders', $orderId);
if (!$order) {
    set_flash('error', 'Order not found.');
    redirect(BASE_URL . '/admin/orders/');
}

if (($status === 'delivered' && $order['order_type'] !== 'delivery')
    || ($status === 'completed' && $order['order_type'] === 'delivery')
    || ($status === 'served' && $order['order_type'] !== 'dine_in')
    || (in_array($status, ['out_for_delivery', 'delivered'], true) && $order['order_type'] !== 'delivery')) {
    set_flash('error', 'The selected status is not valid for this order type.');
    redirect(BASE_URL . '/admin/orders/view.php?id=' . $orderId);
}

// Kitchen-only users are restricted to forward transitions.
if (!$canManage && $canKitchen) {
    $allowedNext = $kitchenTransitions[$order['status']] ?? null;
    if ($order['status'] === 'ready') {
        $allowedNext = $order['order_type'] === 'dine_in'
            ? 'served'
            : ($order['order_type'] === 'takeaway' ? 'completed' : null);
    }
    if ($allowedNext === null || $allowedNext !== $status) {
        set_flash('error', 'You can only advance orders through the kitchen workflow.');
        $back = ($_POST['return'] ?? '') === 'kitchen'
            ? BASE_URL . '/admin/kitchen/'
            : BASE_URL . '/admin/orders/view.php?id=' . $orderId;
        redirect($back);
    }
}

$pdo = db();

// Disallow transition from terminal states (unless full manager re-opening)
if (!$canManage && in_array($order['status'], ['cancelled', 'completed', 'delivered'], true) && $status !== $order['status']) {
    set_flash('error', 'Cannot modify a ' . $order['status'] . ' order.');
    redirect(BASE_URL . '/admin/orders/view.php?id=' . $orderId);
}

// Cancelled requires reason (full managers only)
if ($status === 'cancelled') {
    if (!$canManage) {
        set_flash('error', 'Kitchen staff cannot cancel orders.');
        redirect(BASE_URL . '/admin/orders/view.php?id=' . $orderId);
    }
    if ($cancelReason === '') {
        set_flash('error', 'A cancel reason is required.');
        redirect(BASE_URL . '/admin/orders/view.php?id=' . $orderId);
    }
}

try {
    $pdo->beginTransaction();

    // Deduct inventory when preparation starts, with a fallback for direct completion.
    if (in_array($status, ['preparing', 'completed', 'delivered'], true)
        && (int)$order['inventory_deducted'] === 0) {
        // commit nothing yet; the helper runs its own transaction so we commit ours first
        $pdo->commit();

        $result = deduct_inventory_for_order($orderId);
        if (!$result['success']) {
            $action = $status === 'preparing' ? 'start preparing order' : 'complete order';
            set_flash('error', 'Could not ' . $action . ': ' . $result['message']);
            $back = ($_POST['return'] ?? '') === 'kitchen'
                ? BASE_URL . '/admin/kitchen/'
                : BASE_URL . '/admin/orders/view.php?id=' . $orderId;
            redirect($back);
        }

        // Re-open a transaction for the status history + order update
        $pdo->beginTransaction();
    }

    // Cancel reason
    $cancelReasonVal = $status === 'cancelled' ? $cancelReason : ($order['status'] === 'cancelled' ? $order['cancel_reason'] : null);

    // Update order
    $upd = $pdo->prepare(
        "UPDATE orders
         SET status = ?, cancel_reason = ?
         WHERE id = ?"
    );
    $upd->execute([$status, $cancelReasonVal, $orderId]);

    if ($status === 'delivered' && $order['order_type'] === 'delivery') {
        $pdo->prepare(
            "UPDATE deliveries
             SET status = 'delivered', delivered_at = COALESCE(delivered_at, NOW()), updated_at = NOW()
             WHERE order_id = ?"
        )->execute([$orderId]);
    }

    // Insert into status history
    $noteVal = $note;
    if ($status === 'cancelled' && $cancelReason !== '') {
        $noteVal = 'Reason: ' . $cancelReason;
    }
    if ($noteVal === '') {
        $noteVal = 'Status updated to ' . order_status_label($status, $order['order_type']);
    }

    $pdo->prepare(
        "INSERT INTO order_status_history (order_id, status, note, changed_by, created_at)
         VALUES (?, ?, ?, ?, NOW())"
    )->execute([$orderId, $status, $noteVal, $_SESSION['user_id'] ?? null]);

    if ($status === 'cancelled' && $order['table_id']) {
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

    if (in_array($status, ['completed', 'delivered'], true) && $order['table_id']) {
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
    set_flash('error', 'Failed to update status: ' . $e->getMessage());
    redirect(BASE_URL . '/admin/orders/view.php?id=' . $orderId);
}

log_activity('update_status', 'orders', "Order {$order['order_number']} → {$status}");

// If kitchen staff initiated this from /admin/kitchen/, send them back there.
$redirect = $_POST['return'] ?? '';
if ($redirect === 'kitchen') {
    set_flash('success', 'Order status updated.');
    redirect(BASE_URL . '/admin/kitchen/');
}

set_flash('success', 'Order status updated to ' . order_status_label($status, $order['order_type']) . '.');
redirect(BASE_URL . '/admin/orders/view.php?id=' . $orderId);
