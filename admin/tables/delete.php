<?php
/**
 * CRUST FOOD - Delete Table (POST-only)
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'tables.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/tables/');
}

csrf_verify();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid table ID.');
    redirect(BASE_URL . '/admin/tables/');
}

$table = find('tables', $id);
if (!$table) {
    set_flash('error', 'Table not found.');
    redirect(BASE_URL . '/admin/tables/');
}

try {
    $pdo = db();
    $stmt = $pdo->prepare('DELETE FROM tables WHERE id = ?');
    $stmt->execute([$id]);

    log_activity('Delete Table', 'tables', 'Deleted table: ' . $table['table_number'] . ' (ID #' . $id . ')');
    set_flash('success', 'Table "' . $table['table_number'] . '" deleted successfully.');
} catch (PDOException $e) {
    if ($e->getCode() === '23000' || strpos((string)$e->getMessage(), '1451') !== false) {
        set_flash('error', 'Cannot delete table "' . $table['table_number'] . '" because it is linked to reservations or orders. Remove those records first.');
    } else {
        set_flash('error', 'Could not delete table. ' . $e->getMessage());
    }
} catch (Throwable $e) {
    set_flash('error', 'Unexpected error: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/tables/');
