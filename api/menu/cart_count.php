<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
header('Content-Type: application/json');
$count = array_sum($_SESSION['cart'] ?? []);
json_response(['success' => true, 'count' => $count]);
