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

$idInput = $_POST['id'] ?? '';
$idValue = is_scalar($idInput) ? filter_var((string)$idInput, FILTER_VALIDATE_INT) : false;
$id = $idValue === false ? 0 : (int)$idValue;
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
    $pdo->beginTransaction();

    $lockStmt = $pdo->prepare('SELECT id FROM inventory_categories WHERE id = ? FOR UPDATE');
    $lockStmt->execute([$id]);
    if (!$lockStmt->fetch()) {
        $pdo->rollBack();
        set_flash('error', 'Inventory category no longer exists.');
        redirect(BASE_URL . '/admin/inventory/?tab=categories');
    }

    $itemCountStmt = $pdo->prepare('SELECT COUNT(*) FROM inventory_items WHERE category_id = ?');
    $itemCountStmt->execute([$id]);
    $itemCount = (int)$itemCountStmt->fetchColumn();
    if ($itemCount > 0) {
        $pdo->rollBack();
        set_flash('error', 'Cannot delete category "' . $category['name'] . '" because it has ' . $itemCount . ' inventory item(s) linked to it. Reassign those items first.');
        redirect(BASE_URL . '/admin/inventory/?tab=categories');
    }

    $stmt = $pdo->prepare('DELETE FROM inventory_categories WHERE id = ?');
    $stmt->execute([$id]);

    $pdo->commit();
    log_activity('Delete Inventory Category', 'inventory', 'Deleted category: ' . $category['name'] . ' (ID #' . $id . ')');
    set_flash('success', 'Inventory category "' . $category['name'] . '" deleted successfully.');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e->getCode() === '23000' || strpos((string)$e->getMessage(), '1451') !== false) {
        set_flash('error', 'Cannot delete category "' . $category['name'] . '" because it has inventory items linked to it. Reassign those items first.');
    } else {
        set_flash('error', 'Could not delete category. ' . $e->getMessage());
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', 'Unexpected error: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/inventory/?tab=categories');
