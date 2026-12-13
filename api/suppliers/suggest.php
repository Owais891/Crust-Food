<?php
/**
 * CRUST FOOD - Supplier suggestions for the supplier search filter.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'suppliers.manage';
require_once __DIR__ . '/../../includes/role_check.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$query = $_GET['q'] ?? '';
$statusInput = $_GET['status'] ?? '';
if (!is_string($query) || !is_string($statusInput)) {
    json_response(['success' => false, 'message' => 'Invalid search query.'], 400);
}

$query = trim(mb_substr($query, 0, 120));
$status = in_array($statusInput, ['active', 'inactive'], true) ? $statusInput : '';
if ($query === '') {
    json_response(['success' => true, 'names' => []]);
}

$stmt = db()->prepare(
    'SELECT DISTINCT name
     FROM suppliers
     WHERE (name LIKE ? OR contact_person LIKE ? OR phone LIKE ? OR email LIKE ?)'
     . ($status !== '' ? ' AND status = ?' : '') . '
     ORDER BY name
     LIMIT 10'
);
$like = $query . '%';
$params = [$like, $like, $like, $like];
if ($status !== '') {
    $params[] = $status;
}
$stmt->execute($params);

json_response(['success' => true, 'names' => $stmt->fetchAll(PDO::FETCH_COLUMN)]);
