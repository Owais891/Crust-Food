<?php
/**
 * CRUST FOOD - Record a supplier balance payment (POST-only).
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

$supplierIdInput = $_POST['id'] ?? null;
$supplierId = is_scalar($supplierIdInput) ? (int)$supplierIdInput : 0;
if ($supplierId <= 0) {
    set_flash('error', 'Invalid supplier ID.');
    redirect(BASE_URL . '/admin/suppliers/');
}

$amountInput = $_POST['amount'] ?? null;
if (!is_string($amountInput)
    || !preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/D', trim($amountInput))) {
    set_flash('error', 'Enter a valid payment amount with up to two decimal places.');
    redirect(BASE_URL . '/admin/suppliers/view.php?id=' . $supplierId);
}
$amount = round((float)$amountInput, 2);
if ($amount <= 0) {
    set_flash('error', 'Payment amount must be greater than zero.');
    redirect(BASE_URL . '/admin/suppliers/view.php?id=' . $supplierId);
}

$method = $_POST['method'] ?? null;
if (!is_string($method) || !in_array($method, PAYMENT_METHODS, true)) {
    set_flash('error', 'Select a valid payment method.');
    redirect(BASE_URL . '/admin/suppliers/view.php?id=' . $supplierId);
}

$referenceInput = $_POST['reference'] ?? '';
if (!is_string($referenceInput)) {
    set_flash('error', 'Payment reference must be text.');
    redirect(BASE_URL . '/admin/suppliers/view.php?id=' . $supplierId);
}
$reference = trim($referenceInput);
if (mb_strlen($reference) > 150) {
    set_flash('error', 'Payment reference must not exceed 150 characters.');
    redirect(BASE_URL . '/admin/suppliers/view.php?id=' . $supplierId);
}

$pdo = db();

try {
    $pdo->beginTransaction();

    $supplierStmt = $pdo->prepare('SELECT id, name, outstanding FROM suppliers WHERE id = ? FOR UPDATE');
    $supplierStmt->execute([$supplierId]);
    $supplier = $supplierStmt->fetch();
    if (!$supplier) {
        $pdo->rollBack();
        set_flash('error', 'Supplier not found.');
        redirect(BASE_URL . '/admin/suppliers/');
    }

    $outstanding = round((float)$supplier['outstanding'], 2);
    if ($outstanding <= 0) {
        $pdo->rollBack();
        set_flash('error', 'This supplier has no outstanding balance to pay.');
        redirect(BASE_URL . '/admin/suppliers/view.php?id=' . $supplierId);
    }
    if ($amount > $outstanding) {
        $pdo->rollBack();
        set_flash('error', 'Payment cannot exceed the outstanding balance of ' . money($outstanding) . '.');
        redirect(BASE_URL . '/admin/suppliers/view.php?id=' . $supplierId);
    }

    $purchasesStmt = $pdo->prepare(
        "SELECT id, total, paid
         FROM purchases
         WHERE supplier_id = ? AND status = 'received' AND total > paid
         ORDER BY created_at ASC, id ASC
         FOR UPDATE"
    );
    $purchasesStmt->execute([$supplierId]);
    $unpaidPurchases = $purchasesStmt->fetchAll();

    $remaining = $amount;
    $allocated = 0.0;
    $insertPayment = $pdo->prepare(
        'INSERT INTO supplier_payments (supplier_id, purchase_id, amount, method, reference, recorded_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, NOW())'
    );
    $updatePurchase = $pdo->prepare('UPDATE purchases SET paid = ?, updated_at = NOW() WHERE id = ?');

    foreach ($unpaidPurchases as $purchase) {
        if ($remaining <= 0) {
            break;
        }

        $purchaseDue = round((float)$purchase['total'] - (float)$purchase['paid'], 2);
        $paymentAmount = min($remaining, $purchaseDue);
        if ($paymentAmount <= 0) {
            continue;
        }

        $insertPayment->execute([
            $supplierId,
            (int)$purchase['id'],
            $paymentAmount,
            $method,
            $reference !== '' ? $reference : null,
            $_SESSION['user_id'] ?? null,
        ]);
        $updatePurchase->execute([
            round((float)$purchase['paid'] + $paymentAmount, 2),
            (int)$purchase['id'],
        ]);

        $allocated = round($allocated + $paymentAmount, 2);
        $remaining = round($remaining - $paymentAmount, 2);
    }

    if ($remaining > 0) {
        $insertPayment->execute([
            $supplierId,
            null,
            $remaining,
            $method,
            $reference !== '' ? $reference : null,
            $_SESSION['user_id'] ?? null,
        ]);
    }

    $newOutstanding = round($outstanding - $amount, 2);
    $pdo->prepare('UPDATE suppliers SET outstanding = ?, updated_at = NOW() WHERE id = ?')
        ->execute([$newOutstanding, $supplierId]);

    $pdo->commit();

    log_activity(
        'Record Supplier Payment',
        'suppliers',
        'Recorded ' . money($amount) . ' to supplier ' . $supplier['name']
        . ' via ' . PAYMENT_METHOD_LABELS[$method]
        . ($allocated > 0 ? '; applied to received purchases: ' . money($allocated) : '')
    );

    set_flash(
        'success',
        'Payment of ' . money($amount) . ' recorded. Remaining supplier balance: ' . money($newOutstanding) . '.'
    );
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', 'Failed to record supplier payment: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/suppliers/view.php?id=' . $supplierId);
