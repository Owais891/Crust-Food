<?php
/**
 * CRUST FOOD - Write off an outstanding supplier balance.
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

$idInput = $_POST['id'] ?? '';
$idValue = is_scalar($idInput) ? filter_var((string)$idInput, FILTER_VALIDATE_INT) : false;
$id = $idValue === false ? 0 : (int)$idValue;
if ($id <= 0) {
    set_flash('error', 'Invalid supplier ID.');
    redirect(BASE_URL . '/admin/suppliers/');
}

$pdo = db();

try {
    $pdo->beginTransaction();

    $supplierStmt = $pdo->prepare(
        'SELECT id, name, outstanding
         FROM suppliers
         WHERE id = ?
         FOR UPDATE'
    );
    $supplierStmt->execute([$id]);
    $supplier = $supplierStmt->fetch();
    if (!$supplier) {
        $pdo->rollBack();
        set_flash('error', 'Supplier not found.');
        redirect(BASE_URL . '/admin/suppliers/');
    }

    $balance = (float)$supplier['outstanding'];
    if ($balance <= 0) {
        $pdo->rollBack();
        set_flash('error', 'This supplier has no outstanding balance to write off.');
        redirect(BASE_URL . '/admin/suppliers/view.php?id=' . $id);
    }

    $pdo->prepare('UPDATE suppliers SET outstanding = 0, updated_at = NOW() WHERE id = ?')
        ->execute([$id]);
    $pdo->commit();

    log_activity(
        'Write Off Supplier Balance',
        'suppliers',
        'Wrote off ' . money($balance) . ' outstanding for supplier "' . $supplier['name'] . '" (ID #' . $id . '). Purchase history retained.'
    );
    set_flash(
        'success',
        'Outstanding balance of ' . money($balance) . ' was written off. Supplier purchase history was preserved.'
    );
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', 'Could not write off supplier balance. ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/suppliers/view.php?id=' . $id);
