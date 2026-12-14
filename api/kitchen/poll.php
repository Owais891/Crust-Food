<?php
/**
 * CRUST FOOD - Kitchen polling API.
 * Returns JSON of active kitchen orders (pending / accepted / confirmed / preparing / ready / served).
 *
 * Response:
 *   { success: true, orders: [ { id, order_number, customer_name, order_type, status,
 *       created_at, elapsed_seconds, instructions, items: [ {name, qty, notes} ] } ] }
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'kitchen.view';
require_once __DIR__ . '/../../includes/role_check.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$pdo = db();
sync_expired_dine_in_tables($pdo);

$orders = $pdo->query(
    "SELECT o.id, o.order_number, o.customer_name, o.order_type, o.status,
            o.created_at, o.special_instructions, o.table_id,
            t.table_number
     FROM orders o
     LEFT JOIN tables t ON t.id = o.table_id
     WHERE o.status IN ('pending','accepted','confirmed','preparing','ready','served')
     ORDER BY
        FIELD(o.status, 'served','ready','preparing','accepted','confirmed','pending'),
        o.created_at ASC"
)->fetchAll();

if (!$orders) {
    echo json_encode(['success' => true, 'orders' => [], 'server_time' => time()]);
    exit;
}

$ids = array_column($orders, 'id');
$in  = implode(',', array_fill(0, count($ids), '?'));

$itemStmt = $pdo->prepare(
    "SELECT order_id, food_name, quantity, original_quantity, cancelled_quantity, item_status, notes
     FROM order_items
     WHERE order_id IN ($in)
     ORDER BY id"
);
$itemStmt->execute($ids);
$itemsByOrder = [];
foreach ($itemStmt->fetchAll() as $row) {
    $itemsByOrder[(int)$row['order_id']][] = [
        'name'  => $row['food_name'],
        'qty'   => (int)$row['quantity'],
        'original_qty' => (int)($row['original_quantity'] ?: $row['quantity']),
        'cancelled_qty' => (int)$row['cancelled_quantity'],
        'item_status' => $row['item_status'],
        'notes' => $row['notes'],
    ];
}

// Latest status-history note per order (for kitchen display).
$noteStmt = $pdo->prepare(
    "SELECT order_id, note
     FROM order_status_history
     WHERE id IN (
        SELECT MAX(id) FROM order_status_history WHERE order_id IN ($in) GROUP BY order_id
     )"
);
$noteStmt->execute($ids);
$notesByOrder = [];
foreach ($noteStmt->fetchAll() as $row) {
    $notesByOrder[(int)$row['order_id']] = $row['note'];
}

$now = time();
$out = [];
foreach ($orders as $o) {
    $elapsed = $now - strtotime($o['created_at']);
    $out[] = [
        'id'             => (int)$o['id'],
        'order_number'   => $o['order_number'],
        'customer_name'  => $o['customer_name'],
        'order_type'     => $o['order_type'],
        'status'         => $o['status'],
        'table_id'       => $o['table_id'] ? (int)$o['table_id'] : null,
        'table_number'   => $o['table_number'],
        'created_at'     => $o['created_at'],
        'elapsed_seconds'=> max(0, $elapsed),
        'instructions'   => $o['special_instructions'],
        'note'           => $notesByOrder[(int)$o['id']] ?? null,
        'items'          => $itemsByOrder[(int)$o['id']] ?? [],
    ];
}

echo json_encode([
    'success'     => true,
    'server_time' => $now,
    'orders'      => $out,
], JSON_UNESCAPED_UNICODE);
