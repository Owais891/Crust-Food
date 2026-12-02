<?php
/**
 * CRUST FOOD - Delete Expense (POST-only).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'expenses.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/expenses/');
}

csrf_verify();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid expense ID.');
    redirect(BASE_URL . '/admin/expenses/');
}

$expense = find('expenses', $id);
if (!$expense) {
    set_flash('error', 'Expense not found.');
    redirect(BASE_URL . '/admin/expenses/');
}

try {
    $pdo = db();
    $stmt = $pdo->prepare('DELETE FROM expenses WHERE id = ?');
    $stmt->execute([$id]);

    // Remove receipt file
    if (!empty($expense['receipt'])) {
        $old = ROOT_PATH . '/uploads/expenses/' . $expense['receipt'];
        if (is_file($old)) @unlink($old);
    }

    log_activity('Delete Expense', 'expenses', 'Deleted expense: ' . $expense['title'] . ' (ID #' . $id . ')');
    set_flash('success', 'Expense "' . $expense['title'] . '" deleted successfully.');
} catch (Throwable $e) {
    set_flash('error', 'Could not delete expense. ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/expenses/');
