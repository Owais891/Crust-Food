<?php
/**
 * CRUST FOOD - Delete Category (POST-only)
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'categories.manage';
require_once __DIR__ . '/../../includes/role_check.php';

// POST-only endpoint
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/categories/');
}

csrf_verify();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid category ID.');
    redirect(BASE_URL . '/admin/categories/');
}

$category = find('categories', $id);
if (!$category) {
    set_flash('error', 'Category not found.');
    redirect(BASE_URL . '/admin/categories/');
}

try {
    $pdo = db();
    $stmt = $pdo->prepare('DELETE FROM categories WHERE id = ?');
    $stmt->execute([$id]);

    // Remove image file if any
    if (!empty($category['image'])) {
        $old = ROOT_PATH . '/uploads/categories/' . $category['image'];
        if (is_file($old)) @unlink($old);
    }

    log_activity('Delete Category', 'categories', 'Deleted category: ' . $category['name'] . ' (ID #' . $id . ')');
    set_flash('success', 'Category "' . $category['name'] . '" deleted successfully.');
} catch (PDOException $e) {
    // FK constraint from food_items will land here (code 23000)
    if ($e->getCode() === '23000' || strpos((string)$e->getMessage(), '1451') !== false) {
        set_flash('error', 'Cannot delete category "' . $category['name'] . '" because it has food items linked to it. Reassign or delete those items first.');
    } else {
        set_flash('error', 'Could not delete category. ' . $e->getMessage());
    }
} catch (Throwable $e) {
    set_flash('error', 'Unexpected error: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/categories/');
