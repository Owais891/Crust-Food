<?php
/**
 * CRUST FOOD - Delete purchase (POST-only, only if status = pending).
 * Cascades purchase_items automatically via the FK ON DELETE CASCADE.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'purchases.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/purchases/');
}

csrf_verify();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid purchase ID.');
    redirect(BASE_URL . '/admin/purchases/');
}

$purchase = find('purchases', $id);
if (!$purchase) {
    set_flash('error', 'Purchase not found.');
    redirect(BASE_URL . '/admin/purchases/');
}

if ($purchase['status'] !== 'pending') {
    set_flash('error', 'Only pending purchases can be deleted. This purchase is ' . ucfirst($purchase['status']) . '. Received purchases already affected stock and cannot be removed.');
    redirect(BASE_URL . '/admin/purchases/view.php?id=' . $id);
}

$pdo = db();

try {
    // purchase_items cascade-delete via FK
    $stmt = $pdo->prepare('DELETE FROM purchases WHERE id = ?');
    $stmt->execute([$id]);

    log_activity('Delete Purchase', 'purchases', 'Deleted purchase ' . $purchase['purchase_number'] . ' (ID #' . $id . ', total ' . $purchase['total'] . ')');
    set_flash('success', 'Purchase ' . $purchase['purchase_number'] . ' deleted successfully.');
} catch (PDOException $e) {
    if ($e->getCode() === '23000' || strpos((string)$e->getMessage(), '1451') !== false) {
        set_flash('error', 'Cannot delete purchase because it is referenced by other records.');
    } else {
        set_flash('error', 'Could not delete purchase. ' . $e->getMessage());
    }
} catch (Throwable $e) {
    set_flash('error', 'Unexpected error: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/purchases/');
