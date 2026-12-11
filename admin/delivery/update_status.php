<?php
/**
 * CRUST FOOD - Update delivery status (POST endpoint).
 *
 * Sets appropriate timestamps (picked_up_at / delivered_at).
 * Inserts a delivery_assignments record.
 * If status='delivered', also updates the linked order.status='delivered'.
 * If status='failed', requires a note (reason).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/inventory_functions.php';

/* Permission: delivery.manage OR role 'delivery_staff' */
$canManage = can('delivery.manage');
$cu        = current_user();
$isRider   = $cu && in_array($cu['role_name'] ?? '', ['delivery_staff', 'delivery_rider'], true);
if (!$canManage && !$isRider) {
    http_response_code(403);
    die('<div style="font-family:sans-serif;text-align:center;padding:60px;">
          <h2>403 - Access Denied</h2>
          <p>You do not have permission to update delivery status.</p>
          <a href="' . BASE_URL . '/admin/dashboard/">Back to Dashboard</a>
        </div>');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/delivery/');
}

csrf_verify();

$deliveryId = (int)($_POST['delivery_id'] ?? 0);
$status     = $_POST['status'] ?? '';
$note       = trim($_POST['note'] ?? '');

if ($deliveryId <= 0 || !in_array($status, DELIVERY_STATUSES, true)) {
    set_flash('error', 'Invalid delivery or status.');
    redirect(BASE_URL . '/admin/delivery/');
}

$delivery = find('deliveries', $deliveryId);
if (!$delivery) {
    set_flash('error', 'Delivery not found.');
    redirect(BASE_URL . '/admin/delivery/');
}

// Failed requires a note (reason)
if ($status === 'failed' && $note === '') {
    set_flash('error', 'A reason is required when marking a delivery as failed.');
    redirect(BASE_URL . '/admin/delivery/view.php?id=' . $deliveryId);
}

$pdo = db();
$order = find('orders', $delivery['order_id']);
if (!$order) {
    set_flash('error', 'The order linked to this delivery could not be found.');
    redirect(BASE_URL . '/admin/delivery/view.php?id=' . $deliveryId);
}

if (in_array($status, ['picked_up', 'on_the_way'], true)
    && !in_array($order['status'], ['ready', 'out_for_delivery'], true)) {
    set_flash('error', 'The order must be marked ready by the kitchen before rider pickup.');
    redirect(BASE_URL . '/admin/delivery/view.php?id=' . $deliveryId);
}
if ($status === 'delivered' && $order['status'] !== 'out_for_delivery') {
    set_flash('error', 'The order must be picked up and marked out for delivery first.');
    redirect(BASE_URL . '/admin/delivery/view.php?id=' . $deliveryId);
}

if ($status === 'delivered' && (int)$order['inventory_deducted'] === 0) {
    $inventoryResult = deduct_inventory_for_order((int)$order['id']);
    if (!$inventoryResult['success']) {
        set_flash('error', 'Could not complete delivery: ' . $inventoryResult['message']);
        redirect(BASE_URL . '/admin/delivery/view.php?id=' . $deliveryId);
    }
}

try {
    $pdo->beginTransaction();

    // Build update fields based on status
    $pickedUpAt  = $delivery['picked_up_at'];
    $deliveredAt = $delivery['delivered_at'];

    if (in_array($status, ['picked_up', 'on_the_way', 'delivered'], true) && empty($pickedUpAt)) {
        $pickedUpAt = date('Y-m-d H:i:s');
    }
    if ($status === 'delivered' && empty($deliveredAt)) {
        $deliveredAt = date('Y-m-d H:i:s');
    }

    // Update delivery
    $upd = $pdo->prepare(
        "UPDATE deliveries
         SET status = ?, picked_up_at = ?, delivered_at = ?, note = ?, updated_at = NOW()
         WHERE id = ?"
    );
    $upd->execute([
        $status,
        $pickedUpAt,
        $deliveredAt,
        $note !== '' ? $note : $delivery['note'],
        $deliveryId,
    ]);

    // Insert assignment record (status change history)
    $pdo->prepare(
        "INSERT INTO delivery_assignments (delivery_id, rider_id, status, note, created_at)
         VALUES (?, ?, ?, ?, NOW())"
    )->execute([
        $deliveryId,
        $delivery['rider_id'],
        $status,
        $note !== '' ? $note : null,
    ]);

    // Rider pickup sends the prepared order out for delivery.
    if (in_array($status, ['picked_up', 'on_the_way'], true) && $order['status'] === 'ready') {
        $pdo->prepare("UPDATE orders SET status = 'out_for_delivery', updated_at = NOW() WHERE id = ?")
            ->execute([$order['id']]);
        $pdo->prepare(
            "INSERT INTO order_status_history (order_id, status, note, changed_by, created_at)
             VALUES (?, 'out_for_delivery', ?, ?, NOW())"
        )->execute([
            $order['id'],
            'Order picked up by delivery rider',
            $_SESSION['user_id'] ?? null,
        ]);
    }

    // Update linked order when the delivery is completed or failed.
    if ($status === 'delivered') {
        $pdo->prepare("UPDATE orders SET status = 'delivered', updated_at = NOW() WHERE id = ?")
            ->execute([$order['id']]);
        $pdo->prepare(
            "INSERT INTO order_status_history (order_id, status, note, changed_by, created_at)
             VALUES (?, 'delivered', ?, ?, NOW())"
        )->execute([
            $order['id'],
            'Delivery completed',
            $_SESSION['user_id'] ?? null,
        ]);
    } elseif ($status === 'failed') {
        $pdo->prepare("UPDATE orders SET status = 'cancelled', cancel_reason = ?, updated_at = NOW() WHERE id = ?")
            ->execute(['Delivery failed: ' . $note, $order['id']]);
        $pdo->prepare(
            "INSERT INTO order_status_history (order_id, status, note, changed_by, created_at)
             VALUES (?, 'cancelled', ?, ?, NOW())"
        )->execute([
            $order['id'],
            'Delivery failed: ' . $note,
            $_SESSION['user_id'] ?? null,
        ]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    set_flash('error', 'Could not update delivery status. ' . $e->getMessage());
    redirect(BASE_URL . '/admin/delivery/view.php?id=' . $deliveryId);
}

log_activity('Update Delivery Status', 'delivery', 'Delivery #' . $deliveryId . ' → ' . $status);
set_flash('success', 'Delivery status updated to ' . (DELIVERY_STATUS_LABELS[$status] ?? $status) . '.');

// Rider dashboard users go back to rider_dashboard, others to the delivery view
if ($isRider && !$canManage) {
    redirect(BASE_URL . '/admin/delivery/rider_dashboard.php');
}
redirect(BASE_URL . '/admin/delivery/view.php?id=' . $deliveryId);
