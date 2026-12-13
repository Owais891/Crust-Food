<?php
/**
 * CRUST FOOD - Record a supplier payment (POST-only).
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

$purchaseIdInput = $_POST['id'] ?? null;
$purchaseId = is_scalar($purchaseIdInput) ? (int)$purchaseIdInput : 0;
if ($purchaseId <= 0) {
    set_flash('error', 'Invalid purchase ID.');
    redirect(BASE_URL . '/admin/purchases/');
}

$amountInput = $_POST['amount'] ?? null;
if (!is_string($amountInput)
    || !preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/D', trim((string)$amountInput))) {
    set_flash('error', 'Enter a valid payment amount with up to two decimal places.');
    redirect(BASE_URL . '/admin/purchases/view.php?id=' . $purchaseId);
}
$amount = round((float)$amountInput, 2);
if ($amount <= 0) {
    set_flash('error', 'Payment amount must be greater than zero.');
    redirect(BASE_URL . '/admin/purchases/view.php?id=' . $purchaseId);
}

$method = $_POST['method'] ?? null;
if (!is_string($method) || !in_array($method, PAYMENT_METHODS, true)) {
    set_flash('error', 'Select a valid payment method.');
    redirect(BASE_URL . '/admin/purchases/view.php?id=' . $purchaseId);
}

$referenceInput = $_POST['reference'] ?? '';
if (!is_string($referenceInput)) {
    set_flash('error', 'Payment reference must be text.');
    redirect(BASE_URL . '/admin/purchases/view.php?id=' . $purchaseId);
}
$reference = trim($referenceInput);
if (mb_strlen($reference) > 150) {
    set_flash('error', 'Payment reference must not exceed 150 characters.');
    redirect(BASE_URL . '/admin/purchases/view.php?id=' . $purchaseId);
}

$pdo = db();

try {
    $supplierLookup = $pdo->prepare('SELECT supplier_id FROM purchases WHERE id = ?');
    $supplierLookup->execute([$purchaseId]);
    $supplierId = $supplierLookup->fetchColumn();
    if ($supplierId === false) {
        set_flash('error', 'Purchase not found.');
        redirect(BASE_URL . '/admin/purchases/');
    }

    $pdo->beginTransaction();

    $supplierStmt = $pdo->prepare('SELECT id FROM suppliers WHERE id = ? FOR UPDATE');
    $supplierStmt->execute([(int)$supplierId]);
    if (!$supplierStmt->fetch()) {
        $pdo->rollBack();
        set_flash('error', 'The supplier for this purchase could not be found.');
        redirect(BASE_URL . '/admin/purchases/view.php?id=' . $purchaseId);
    }

    $purchaseStmt = $pdo->prepare('SELECT * FROM purchases WHERE id = ? FOR UPDATE');
    $purchaseStmt->execute([$purchaseId]);
    $purchase = $purchaseStmt->fetch();
    if (!$purchase) {
        $pdo->rollBack();
        set_flash('error', 'Purchase not found.');
        redirect(BASE_URL . '/admin/purchases/');
    }

    if ((int)$purchase['supplier_id'] !== (int)$supplierId) {
        $pdo->rollBack();
        set_flash('error', 'The supplier changed while processing. Please retry the payment.');
        redirect(BASE_URL . '/admin/purchases/view.php?id=' . $purchaseId);
    }

    if ($purchase['status'] !== 'received') {
        $pdo->rollBack();
        set_flash('error', 'Supplier payments can only be recorded after stock is received.');
        redirect(BASE_URL . '/admin/purchases/view.php?id=' . $purchaseId);
    }

    $due = round((float)$purchase['total'] - (float)$purchase['paid'], 2);
    if ($due <= 0) {
        $pdo->rollBack();
        set_flash('error', 'This purchase is already fully paid.');
        redirect(BASE_URL . '/admin/purchases/view.php?id=' . $purchaseId);
    }
    if ($amount > $due) {
        $pdo->rollBack();
        set_flash('error', 'Payment cannot exceed the remaining due of ' . money($due) . '.');
        redirect(BASE_URL . '/admin/purchases/view.php?id=' . $purchaseId);
    }

    $pdo->prepare(
        'INSERT INTO supplier_payments (supplier_id, purchase_id, amount, method, reference, recorded_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, NOW())'
    )->execute([
        (int)$purchase['supplier_id'],
        $purchaseId,
        $amount,
        $method,
        $reference !== '' ? $reference : null,
        $_SESSION['user_id'] ?? null,
    ]);

    $newPaid = round((float)$purchase['paid'] + $amount, 2);
    $pdo->prepare('UPDATE purchases SET paid = ?, updated_at = NOW() WHERE id = ?')
        ->execute([$newPaid, $purchaseId]);
    $pdo->prepare('UPDATE suppliers SET outstanding = GREATEST(outstanding - ?, 0), updated_at = NOW() WHERE id = ?')
        ->execute([$amount, (int)$purchase['supplier_id']]);

    $pdo->commit();

    log_activity(
        'Record Supplier Payment',
        'purchases',
        'Recorded ' . money($amount) . ' for purchase ' . $purchase['purchase_number'] . ' via ' . PAYMENT_METHOD_LABELS[$method]
    );
    set_flash(
        'success',
        'Supplier payment of ' . money($amount) . ' recorded. Purchase is now '
        . PURCHASE_PAYMENT_STATUS_LABELS[purchase_payment_status((float)$purchase['total'], $newPaid)] . '.'
    );
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', 'Failed to record supplier payment: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/purchases/view.php?id=' . $purchaseId);
