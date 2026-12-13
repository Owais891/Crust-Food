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

$pdo = db();

try {
    $pdo->beginTransaction();

    $lockStmt = $pdo->prepare('SELECT id, name, outstanding FROM suppliers WHERE id = ? FOR UPDATE');
    $lockStmt->execute([$id]);
    $supplier = $lockStmt->fetch();
    if (!$supplier) {
        $pdo->rollBack();
        set_flash('error', 'Supplier not found.');
        redirect(BASE_URL . '/admin/suppliers/');
    }

    $purchaseCountStmt = $pdo->prepare('SELECT COUNT(*) FROM purchases WHERE supplier_id = ?');
    $purchaseCountStmt->execute([$id]);
    $purchaseCount = (int)$purchaseCountStmt->fetchColumn();
    $paymentCountStmt = $pdo->prepare('SELECT COUNT(*) FROM supplier_payments WHERE supplier_id = ?');
    $paymentCountStmt->execute([$id]);
    $paymentCount = (int)$paymentCountStmt->fetchColumn();

    if ($purchaseCount > 0 || $paymentCount > 0 || (float)$supplier['outstanding'] > 0) {
        $pdo->prepare("UPDATE suppliers SET status = 'inactive', updated_at = NOW() WHERE id = ?")
            ->execute([$id]);
        $pdo->commit();

        log_activity('Archive Supplier', 'suppliers', 'Archived supplier: ' . $supplier['name'] . ' (ID #' . $id . ')');
        set_flash(
            'success',
            'Supplier "' . $supplier['name'] . '" was archived because it has purchase or payment history, or an outstanding balance. Those records were preserved.'
        );
    } else {
        $pdo->prepare('DELETE FROM suppliers WHERE id = ?')->execute([$id]);
        $pdo->commit();

        log_activity('Delete Supplier', 'suppliers', 'Deleted supplier: ' . $supplier['name'] . ' (ID #' . $id . ')');
        set_flash('success', 'Supplier "' . $supplier['name'] . '" deleted successfully.');
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', 'Could not delete supplier. ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/suppliers/');
