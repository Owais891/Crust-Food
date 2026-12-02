<?php
/**
 * CRUST FOOD - Reset a user's password (POST-only).
 * Generates a random temporary password, hashes it, stores it, and
 * surfaces the plain temp password to the admin exactly once via a
 * flash message so they can hand it to the user.
 *
 * Permission: users.manage
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'users.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/users/');
}

csrf_verify();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid user ID.');
    redirect(BASE_URL . '/admin/users/');
}

$pdo = db();
$stmt = $pdo->prepare('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
$stmt->execute([$id]);
$user = $stmt->fetch();
if (!$user) {
    set_flash('error', 'User not found.');
    redirect(BASE_URL . '/admin/users/');
}

/* Generate a random, easy-to-read temporary password.
   Pattern: Word + 2 digits + symbol -> at least 8 chars. */
function generate_temp_password(int $length = 10): string
{
    $words  = ['Crust','Burger','Pizza','Chef','Tasty','Spicy','Sizzle','Golden','Bite','Flame'];
    $shuffled = str_shuffle(implode('', $words));
    $word   = substr($shuffled, 0, 5);
    $digits = str_pad((string)random_int(0, 99), 2, '0', STR_PAD_LEFT);
    $symbols = ['@','#','$','!','&'];
    $symbol = $symbols[array_rand($symbols)];
    $tail   = strtoupper(bin2hex(random_bytes(1)));
    return $word . $digits . $symbol . $tail;
}

$tempPassword = generate_temp_password();
$hash = password_hash($tempPassword, PASSWORD_DEFAULT);

try {
    $upd = $pdo->prepare('UPDATE users SET password = ?, reset_token = NULL, reset_expires = NULL, updated_at = NOW() WHERE id = ?');
    $upd->execute([$hash, $id]);

    log_activity('Reset User Password', 'users', 'Admin reset password for user: ' . $user['name'] . ' (ID #' . $id . ')');

    // IMPORTANT: the temp password is shown to the admin EXACTLY ONCE.
    set_flash(
        'success',
        'Password reset for "' . $user['name'] . '". New temporary password: '
            . $tempPassword
            . ' — please share it securely and instruct the user to change it after login.'
    );
} catch (Throwable $e) {
    set_flash('error', 'Could not reset password. ' . $e->getMessage());
}

// If admin edited themselves or someone else, send back to the right page
$referrer = $_SERVER['HTTP_REFERER'] ?? '';
if ($referrer && strpos($referrer, 'edit.php') !== false) {
    redirect(BASE_URL . '/admin/users/edit.php?id=' . $id);
}
redirect(BASE_URL . '/admin/users/');
