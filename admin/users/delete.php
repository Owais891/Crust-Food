<?php
/**
 * CRUST FOOD - Delete System User (POST-only).
 * Prevents: deleting yourself, deleting the last super_admin.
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

$me = current_user();

// Prevent deleting yourself
if ((int)$me['id'] === $id) {
    set_flash('error', 'You cannot delete your own account.');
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

// Prevent deleting the last super_admin
if ($user['role_name'] === 'super_admin') {
    $superCount = (int)$pdo->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'super_admin'")->fetchColumn();
    if ($superCount <= 1) {
        set_flash('error', 'Cannot delete the last super_admin account. Promote another user to super_admin first.');
        redirect(BASE_URL . '/admin/users/');
    }
}

try {
    // Soft-clean: null out any foreign keys the user might be referenced by
    // (orders.created_by, payments.received_by, etc. are nullable - safe to keep as-is).

    $del = $pdo->prepare('DELETE FROM users WHERE id = ?');
    $del->execute([$id]);

    log_activity('Delete User', 'users', 'Deleted user: ' . $user['name'] . ' (username: ' . $user['username'] . ', ID #' . $id . ')');
    set_flash('success', 'User "' . $user['name'] . '" deleted successfully.');
} catch (PDOException $e) {
    if ($e->getCode() === '23000' || strpos((string)$e->getMessage(), '1451') !== false) {
        // Instead of deleting, mark inactive (referential integrity protection)
        try {
            $pdo->prepare('UPDATE users SET status = ?, updated_at = NOW() WHERE id = ?')->execute(['inactive', $id]);
            set_flash('warning', 'User "' . $user['name'] . '" is referenced by other records and could not be hard-deleted. The account has been marked inactive instead.');
        } catch (Throwable $e2) {
            set_flash('error', 'Could not delete user. ' . $e2->getMessage());
        }
    } else {
        set_flash('error', 'Could not delete user. ' . $e->getMessage());
    }
} catch (Throwable $e) {
    set_flash('error', 'Unexpected error: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/users/');
