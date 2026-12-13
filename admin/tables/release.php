<?php
/**
 * CRUST FOOD - Mark a table available after guests finish dining.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'tables.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(BASE_URL . '/admin/tables/');
}

csrf_verify();

$tableId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if ($tableId === false || $tableId < 1) {
    set_flash('error', 'Invalid table.');
    redirect(BASE_URL . '/admin/tables/');
}

$pdo = db();
try {
    $pdo->beginTransaction();

    $tableStmt = $pdo->prepare('SELECT table_number, status FROM tables WHERE id = ? FOR UPDATE');
    $tableStmt->execute([$tableId]);
    $table = $tableStmt->fetch();

    if (!$table || $table['status'] !== 'occupied') {
        $pdo->rollBack();
        set_flash('error', 'This table is not currently occupied.');
        redirect(BASE_URL . '/admin/tables/');
    }

    $activeOrderStmt = $pdo->prepare(
        "SELECT id
         FROM orders
         WHERE table_id = ?
           AND order_type = 'dine_in'
           AND status NOT IN ('completed', 'delivered', 'cancelled')
         LIMIT 1
         FOR UPDATE"
    );
    $activeOrderStmt->execute([$tableId]);
    if ($activeOrderStmt->fetchColumn()) {
        $pdo->rollBack();
        set_flash('error', "Complete or cancel this table's active orders before marking it available.");
        redirect(BASE_URL . '/admin/tables/');
    }

    $pdo->prepare("UPDATE tables SET status = 'available', updated_at = NOW() WHERE id = ?")
        ->execute([$tableId]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', 'Could not mark table available: ' . $e->getMessage());
    redirect(BASE_URL . '/admin/tables/');
}

log_activity('release', 'tables', 'Marked table ' . $table['table_number'] . ' available after guests finished dining.');
set_flash('success', 'Table marked available.');
redirect(BASE_URL . '/admin/tables/');
