<?php
/**
 * API - Add item to cart (session-based).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed'], 405);
}

csrf_verify();

$foodId = (int)($_POST['food_id'] ?? 0);
$qty    = max(1, (int)($_POST['qty'] ?? 1));

if (!$foodId) {
    json_response(['success' => false, 'message' => 'Invalid food item']);
}

// Verify food exists and is available
$stmt = db()->prepare("SELECT id, name, price FROM food_items WHERE id = ? AND is_available = 1");
$stmt->execute([$foodId]);
$food = $stmt->fetch();
if (!$food) {
    json_response(['success' => false, 'message' => 'Item not available']);
}

if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];
$_SESSION['cart'][$foodId] = ($_SESSION['cart'][$foodId] ?? 0) + $qty;

$count = array_sum($_SESSION['cart']);
json_response(['success' => true, 'message' => $food['name'] . ' added to cart', 'count' => $count]);
