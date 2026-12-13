<?php
/**
 * CRUST FOOD - Inventory item and recipe-food search suggestions.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'inventory.manage';
require_once __DIR__ . '/../../includes/role_check.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$query = $_GET['q'] ?? '';
if (!is_string($query)) {
    json_response(['success' => false, 'message' => 'Invalid search query.'], 400);
}

$query = trim(mb_substr($query, 0, 120));
if ($query === '') {
    json_response(['success' => true, 'names' => []]);
}

$searchTerms = [$query];
if (mb_strlen($query) > 3 && preg_match('/s$/i', $query)) {
    $searchTerms[] = mb_substr($query, 0, mb_strlen($query) - 1);
}

$itemConditions = [];
$foodConditions = [];
$params = [];
foreach ($searchTerms as $searchTerm) {
    $itemConditions[] = 'name LIKE ?';
    $params[] = $searchTerm . '%';
}
foreach ($searchTerms as $searchTerm) {
    $foodConditions[] = 'f.name LIKE ?';
    $params[] = '%' . $searchTerm . '%';
}

$stmt = db()->prepare(
    'SELECT name
     FROM inventory_items
     WHERE ' . implode(' OR ', $itemConditions) . '
     UNION
     SELECT f.name
     FROM food_items f
     WHERE EXISTS (
         SELECT 1
         FROM recipes r
         JOIN recipe_ingredients ri ON ri.recipe_id = r.id
         WHERE r.food_id = f.id
     )
       AND (' . implode(' OR ', $foodConditions) . ')
     ORDER BY name
     LIMIT 10'
);
$stmt->execute($params);

json_response(['success' => true, 'names' => $stmt->fetchAll(PDO::FETCH_COLUMN)]);
