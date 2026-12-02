<?php
/**
 * CRUST FOOD - Delete inventory category (POST-only).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'inventory.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/inventory/?tab=categories');
}

csrf_verify();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid category ID.');
    redirect(BASE_URL . '/admin/inventory/?tab=categories');
}

$category = find('inventory_categories', $id);
if (!$category) {
    set_flash('error', 'Inventory category not found.');
    redirect(BASE_URL . '/admin/inventory/?tab=categories');
}

$pdo = db();

try {
    $stmt = $pdo->prepare('DELETE FROM inventory_categories WHERE id = ?');
    $stmt->execute([$id]);

    log_activity('Delete Inventory Category', 'inventory', 'Deleted category: ' . $category['name'] . ' (ID #' . $id . ')');
    set_flash('success', 'Inventory category "' . $category['name'] . '" deleted successfully.');
} catch (PDOException $e) {
    if ($e->getCode() === '23000' || strpos((string)$e->getMessage(), '1451') !== false) {
        set_flash('error', 'Cannot delete category "' . $category['name'] . '" because it has inventory items linked to it. Reassign those items first.');
    } else {
        set_flash('error', 'Could not delete category. ' . $e->getMessage());
    }
} catch (Throwable $e) {
    set_flash('error', 'Unexpected error: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/inventory/?tab=categories');
