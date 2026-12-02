<?php
/**
 * CRUST FOOD - Delete payment (POST only, pending only).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'payments.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/admin/payments/');
}

csrf_verify();

$paymentId = (int)($_POST['id'] ?? 0);
if (!$paymentId) {
    set_flash('error', 'Invalid payment.');
    redirect(BASE_URL . '/admin/payments/');
}

$payment = find('payments', $paymentId);
if (!$payment) {
    set_flash('error', 'Payment not found.');
    redirect(BASE_URL . '/admin/payments/');
}

// Only pending payments can be deleted
if ($payment['status'] !== 'pending') {
    set_flash('error', 'Only pending payments can be deleted.');
    redirect(BASE_URL . '/admin/payments/view.php?id=' . $paymentId);
}

$pdo = db();
try {
    // payment_refunds cascade on FK
    $pdo->prepare("DELETE FROM payments WHERE id = ?")->execute([$paymentId]);
} catch (Exception $e) {
    set_flash('error', 'Failed to delete payment: ' . $e->getMessage());
    redirect(BASE_URL . '/admin/payments/view.php?id=' . $paymentId);
}

log_activity('delete', 'payments', "Deleted payment {$payment['payment_number']}");
set_flash('success', "Payment {$payment['payment_number']} deleted.");
redirect(BASE_URL . '/admin/payments/');
