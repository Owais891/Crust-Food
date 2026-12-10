<?php
/**
 * API - Add item to cart (session-based).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/inventory_functions.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed'], 405);
}

csrf_verify();

$foodId = (int)($_POST['food_id'] ?? 0);
$sizeId = (int)($_POST['size_id'] ?? 0);
$qty    = min(99, max(1, (int)($_POST['qty'] ?? 1)));

if (!$foodId) {
    json_response(['success' => false, 'message' => 'Invalid food item']);
}

// Verify food exists and is available
<<<<<<< HEAD
$stmt = db()->prepare("SELECT f.id, f.name
                       FROM food_items f
                       JOIN categories c ON c.id = f.category_id AND c.status = 'active'
                       WHERE f.id = ? AND f.is_available = 1");
=======
sync_food_availability();
$stmt = db()->prepare("SELECT id, name, price FROM food_items WHERE id = ? AND is_available = 1");
>>>>>>> 022df24 (Update Admin Panel Only)
$stmt->execute([$foodId]);
$food = $stmt->fetch();
if (!$food) {
    json_response(['success' => false, 'message' => 'Item not available']);
}

$cartKey = (string)$foodId;
if ($sizeId > 0) {
    $sizeStmt = db()->prepare('SELECT id FROM food_item_sizes
                               WHERE id = ? AND food_id = ? AND is_available = 1');
    $sizeStmt->execute([$sizeId, $foodId]);
    if (!$sizeStmt->fetch()) {
        json_response(['success' => false, 'message' => 'That size is not available for this item']);
    }
    $cartKey .= ':' . $sizeId;
} else {
    $sizeStmt = db()->prepare('SELECT 1 FROM food_item_sizes
                               WHERE food_id = ? AND is_available = 1 LIMIT 1');
    $sizeStmt->execute([$foodId]);
    if ($sizeStmt->fetch()) {
        json_response(['success' => false, 'message' => 'Choose a size before adding this item']);
    }
}

if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];
$_SESSION['cart'][$cartKey] = min(99, ($_SESSION['cart'][$cartKey] ?? 0) + $qty);

$count = array_sum($_SESSION['cart']);
json_response(['success' => true, 'message' => $food['name'] . ' added to cart', 'count' => $count]);
