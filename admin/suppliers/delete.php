<?php
/**
 * CRUST FOOD - Delete supplier (POST-only).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'suppliers.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/suppliers/');
}

csrf_verify();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid supplier ID.');
    redirect(BASE_URL . '/admin/suppliers/');
}

$supplier = find('suppliers', $id);
if (!$supplier) {
    set_flash('error', 'Supplier not found.');
    redirect(BASE_URL . '/admin/suppliers/');
}

$pdo = db();

try {
    $stmt = $pdo->prepare('DELETE FROM suppliers WHERE id = ?');
    $stmt->execute([$id]);

    log_activity('Delete Supplier', 'suppliers', 'Deleted supplier: ' . $supplier['name'] . ' (ID #' . $id . ')');
    set_flash('success', 'Supplier "' . $supplier['name'] . '" deleted successfully.');
} catch (PDOException $e) {
    if ($e->getCode() === '23000' || strpos((string)$e->getMessage(), '1451') !== false) {
        set_flash('error', 'Cannot delete supplier "' . $supplier['name'] . '" because it has purchases linked to it. Set the supplier to Inactive instead.');
    } else {
        set_flash('error', 'Could not delete supplier. ' . $e->getMessage());
    }
} catch (Throwable $e) {
    set_flash('error', 'Unexpected error: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/suppliers/');
