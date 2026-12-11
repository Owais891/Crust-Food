<?php
/**
 * CRUST FOOD - Assign rider to a delivery (POST endpoint).
 *
 * Updates deliveries.rider_id, sets status='assigned', assigned_at=NOW(),
 * inserts a delivery_assignments record. The linked order stays in the kitchen
 * workflow until the rider picks it up.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'delivery.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/delivery/');
}

csrf_verify();

$deliveryId = (int)($_POST['delivery_id'] ?? 0);
$riderId    = (int)($_POST['rider_id'] ?? 0);
$note       = trim($_POST['note'] ?? '');

if ($deliveryId <= 0 || $riderId <= 0) {
    set_flash('error', 'Invalid delivery or rider.');
    redirect(BASE_URL . '/admin/delivery/');
}

$delivery = find('deliveries', $deliveryId);
if (!$delivery) {
    set_flash('error', 'Delivery not found.');
    redirect(BASE_URL . '/admin/delivery/');
}

// Verify rider exists and has Delivery Rider role
$pdo = db();
$rchk = $pdo->prepare("SELECT id, name FROM employees WHERE id = ? AND role = 'Delivery Rider'");
$rchk->execute([$riderId]);
$rider = $rchk->fetch();
if (!$rider) {
    set_flash('error', 'Selected rider does not exist or is not a Delivery Rider.');
    redirect(BASE_URL . '/admin/delivery/view.php?id=' . $deliveryId);
}

try {
    $pdo->beginTransaction();

    // Update delivery
    $upd = $pdo->prepare(
        "UPDATE deliveries
         SET rider_id = ?, status = 'assigned', assigned_at = COALESCE(assigned_at, NOW()), updated_at = NOW()
         WHERE id = ?"
    );
    $upd->execute([$riderId, $deliveryId]);

    // Insert assignment record
    $pdo->prepare(
        "INSERT INTO delivery_assignments (delivery_id, rider_id, status, note, created_at)
         VALUES (?, ?, 'assigned', ?, NOW())"
    )->execute([$deliveryId, $riderId, $note !== '' ? $note : null]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    set_flash('error', 'Could not assign rider. ' . $e->getMessage());
    redirect(BASE_URL . '/admin/delivery/view.php?id=' . $deliveryId);
}

log_activity('Assign Rider', 'delivery', 'Assigned rider ' . $rider['name'] . ' to delivery #' . $deliveryId);
set_flash('success', 'Rider "' . $rider['name'] . '" assigned successfully.');
redirect(BASE_URL . '/admin/delivery/view.php?id=' . $deliveryId);
