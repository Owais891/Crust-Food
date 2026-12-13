<?php
/**
 * CRUST FOOD - Remove a recipe ingredient (POST-only).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/inventory_functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'inventory.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/inventory/?tab=recipes');
}

csrf_verify();

$riIdInput = $_POST['recipe_ingredient_id'] ?? '';
$riIdValue = is_scalar($riIdInput) ? filter_var((string)$riIdInput, FILTER_VALIDATE_INT) : false;
$riId = $riIdValue === false ? 0 : (int)$riIdValue;
$foodIdInput = $_POST['food_id'] ?? '';
$foodIdValue = is_scalar($foodIdInput) ? filter_var((string)$foodIdInput, FILTER_VALIDATE_INT) : false;
$foodId = $foodIdValue === false ? 0 : (int)$foodIdValue;

if ($riId <= 0) {
    set_flash('error', 'Invalid ingredient ID.');
    redirect(BASE_URL . '/admin/inventory/?tab=recipes');
}

$pdo = db();

try {
    // Fetch ingredient name for logging
    $stmt = $pdo->prepare(
        "SELECT ri.*, ii.name AS item_name, f.name AS food_name
         FROM recipe_ingredients ri
         JOIN inventory_items ii ON ii.id = ri.item_id
         JOIN recipes r ON r.id = ri.recipe_id
         JOIN food_items f ON f.id = r.food_id
         WHERE ri.id = ?"
    );
    $stmt->execute([$riId]);
    $ri = $stmt->fetch();

    if (!$ri) {
        set_flash('error', 'Recipe ingredient not found.');
        redirect(BASE_URL . '/admin/inventory/?tab=recipes');
    }

    $pdo->beginTransaction();
    $del = $pdo->prepare('DELETE FROM recipe_ingredients WHERE id = ?');
    $del->execute([$riId]);

    sync_food_availability($pdo);
    $pdo->commit();

    log_activity('Remove Recipe Ingredient', 'inventory', 'Removed ingredient "' . $ri['item_name'] . '" from recipe for "' . $ri['food_name'] . '"');
    set_flash('success', 'Ingredient removed from recipe.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', 'Could not remove ingredient. ' . $e->getMessage());
}

if ($foodId > 0) {
    redirect(BASE_URL . '/admin/inventory/recipes.php?food_id=' . $foodId);
}
redirect(BASE_URL . '/admin/inventory/?tab=recipes');
