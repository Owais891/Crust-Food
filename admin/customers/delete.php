<?php
/**
 * CRUST FOOD - Delete Customer (POST-only)
 * Orders will keep their rows but lose the customer link (FK ON DELETE SET NULL).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'customers.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/customers/');
}

csrf_verify();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid customer ID.');
    redirect(BASE_URL . '/admin/customers/');
}

$pdo = db();
$customerStmt = $pdo->prepare('SELECT id, name FROM customers WHERE id = ?');
$customerStmt->execute([$id]);
$customer = $customerStmt->fetch();
if (!$customer) {
    set_flash('error', 'Customer not found.');
    redirect(BASE_URL . '/admin/customers/');
}

try {
    $stmt = $pdo->prepare('DELETE FROM customers WHERE id = ?');
    $stmt->execute([$id]);

    log_activity('Delete Customer', 'customers', 'Deleted customer: ' . $customer['name'] . ' (ID #' . $id . ')');
    set_flash('success', 'Customer "' . $customer['name'] . '" deleted successfully. Past orders were preserved but unlinked.');
} catch (PDOException $e) {
    set_flash('error', 'Could not delete customer. ' . $e->getMessage());
} catch (Throwable $e) {
    set_flash('error', 'Unexpected error: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/customers/');
