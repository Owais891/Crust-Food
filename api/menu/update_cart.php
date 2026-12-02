<?php
/**
 * API - Update cart item quantity or remove.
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
$action = $_POST['action'] ?? 'set'; // set, inc, dec, remove
$qty    = (int)($_POST['qty'] ?? 0);

if (!$foodId) json_response(['success' => false, 'message' => 'Invalid item']);

if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

if ($action === 'remove' || ($action === 'set' && $qty <= 0)) {
    unset($_SESSION['cart'][$foodId]);
} elseif ($action === 'set') {
    $_SESSION['cart'][$foodId] = max(1, $qty);
} elseif ($action === 'inc') {
    $_SESSION['cart'][$foodId] = ($_SESSION['cart'][$foodId] ?? 0) + 1;
} elseif ($action === 'dec') {
    $_SESSION['cart'][$foodId] = max(0, ($_SESSION['cart'][$foodId] ?? 0) - 1);
    if ($_SESSION['cart'][$foodId] === 0) unset($_SESSION['cart'][$foodId]);
}

json_response(['success' => true, 'count' => array_sum($_SESSION['cart'] ?? [])]);
