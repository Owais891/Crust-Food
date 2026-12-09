<?php
/**
 * CRUST FOOD - Serve expense receipts to authorized staff only.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'expenses.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$expenseId = (int)($_GET['id'] ?? 0);
if ($expenseId <= 0) {
    http_response_code(404);
    exit;
}

$stmt = db()->prepare('SELECT receipt FROM expenses WHERE id = ? LIMIT 1');
$stmt->execute([$expenseId]);
$filename = basename((string)$stmt->fetchColumn());
$mimeTypes = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'pdf'  => 'application/pdf',
];
$extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

if (
    !preg_match('/\A[A-Za-z0-9_-]+\.(jpg|jpeg|png|gif|webp|pdf)\z/i', $filename)
    || !isset($mimeTypes[$extension])
) {
    http_response_code(404);
    exit;
}

$path = UPLOAD_PATH . '/expenses/' . $filename;
if (!is_file($path)) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mimeTypes[$extension]);
header('Content-Disposition: inline; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
exit;
