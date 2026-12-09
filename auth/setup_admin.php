<?php
/**
 * Run from the project directory with: php auth/setup_admin.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found.');
}

require_once __DIR__ . '/../config/database.php';

$admin = db()->query("SELECT u.id
                      FROM users u
                      JOIN roles r ON r.id = u.role_id
                      WHERE r.name = 'super_admin'
                      ORDER BY u.id
                      LIMIT 1")->fetch();

if (!$admin) {
    fwrite(STDERR, "No Super Admin account found. Import database/database.sql first.\n");
    exit(1);
}

$passwordHash = '$2y$10$PDe.EWnw9jqVRi6XYDITK.VO.xVQfhRz.3s1W6g5Qd7OlvNDv4mvm';
$stmt = db()->prepare("UPDATE users
                       SET email = ?, username = ?, password = ?, status = 'active'
                       WHERE id = ?");
$stmt->execute(['crusthouse@gmail.com', 'crusthouse@gmail.com', $passwordHash, $admin['id']]);

fwrite(STDOUT, "Admin login configured for crusthouse@gmail.com.\n");
