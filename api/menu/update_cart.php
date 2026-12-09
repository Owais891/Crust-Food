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

$cartKey = (string)($_POST['cart_key'] ?? ($_POST['food_id'] ?? ''));
$action = $_POST['action'] ?? 'set'; // set, inc, dec, remove
$qty    = (int)($_POST['qty'] ?? 0);

list($foodId) = parse_cart_key($cartKey);
if (!isset($_SESSION['cart']) || !$foodId || !isset($_SESSION['cart'][$cartKey])) {
    json_response(['success' => false, 'message' => 'Invalid cart item']);
}

if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

if ($action === 'remove' || ($action === 'set' && $qty <= 0)) {
    unset($_SESSION['cart'][$cartKey]);
} elseif ($action === 'set') {
    $_SESSION['cart'][$cartKey] = min(99, max(1, $qty));
} elseif ($action === 'inc') {
    $_SESSION['cart'][$cartKey] = min(99, (int)$_SESSION['cart'][$cartKey] + 1);
} elseif ($action === 'dec') {
    $_SESSION['cart'][$cartKey] = max(0, (int)$_SESSION['cart'][$cartKey] - 1);
    if ($_SESSION['cart'][$cartKey] === 0) unset($_SESSION['cart'][$cartKey]);
}

json_response(['success' => true, 'count' => array_sum($_SESSION['cart'] ?? [])]);
