<?php
/**
 * CRUST FOOD - Customer name suggestions for the customer search filter.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'customers.manage';
require_once __DIR__ . '/../../includes/role_check.php';

header('Cache-Control: no-store, no-cache, must-revalidate');

$query = $_GET['q'] ?? '';
if (!is_string($query)) {
    json_response(['success' => false, 'message' => 'Invalid search query.'], 400);
}

$query = trim($query);
if ($query === '') {
    json_response(['success' => true, 'names' => []]);
}

$query = mb_substr($query, 0, 120);
$stmt = db()->prepare(
    'SELECT DISTINCT name
     FROM customers
     WHERE name LIKE ?
     ORDER BY name
     LIMIT 10'
);
$stmt->execute([$query . '%']);

json_response(['success' => true, 'names' => $stmt->fetchAll(PDO::FETCH_COLUMN)]);
