<?php
/**
 * CRUST FOOD - Delete Food Item (POST-only)
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'food.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/food-menu/');
}

csrf_verify();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid food item ID.');
    redirect(BASE_URL . '/admin/food-menu/');
}

$item = find('food_items', $id);
if (!$item) {
    set_flash('error', 'Food item not found.');
    redirect(BASE_URL . '/admin/food-menu/');
}

try {
    $pdo = db();
    $stmt = $pdo->prepare('DELETE FROM food_items WHERE id = ?');
    $stmt->execute([$id]);

    // Remove image file if any
    if (!empty($item['image']) && !is_bundled_food_image($item['image'])) {
        $old = ROOT_PATH . '/uploads/food/' . $item['image'];
        if (is_file($old)) @unlink($old);
    }

    log_activity('Delete Food Item', 'food-menu', 'Deleted food item: ' . $item['name'] . ' (ID #' . $id . ')');
    set_flash('success', 'Food item "' . $item['name'] . '" deleted successfully.');
} catch (PDOException $e) {
    if ($e->getCode() === '23000' || strpos((string)$e->getMessage(), '1451') !== false) {
        set_flash('error', 'Cannot delete "' . $item['name'] . '" because it is referenced by existing orders. Consider marking it unavailable instead.');
    } else {
        set_flash('error', 'Could not delete food item. ' . $e->getMessage());
    }
} catch (Throwable $e) {
    set_flash('error', 'Unexpected error: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/food-menu/');
