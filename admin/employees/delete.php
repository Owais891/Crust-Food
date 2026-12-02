<?php
/**
 * CRUST FOOD - Delete Employee (POST-only).
 * Attendance cascades via FK ON DELETE CASCADE.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'employees.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/employees/');
}

csrf_verify();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid employee ID.');
    redirect(BASE_URL . '/admin/employees/');
}

$employee = find('employees', $id);
if (!$employee) {
    set_flash('error', 'Employee not found.');
    redirect(BASE_URL . '/admin/employees/');
}

try {
    $pdo = db();
    $stmt = $pdo->prepare('DELETE FROM employees WHERE id = ?');
    $stmt->execute([$id]);

    // Remove avatar file
    if (!empty($employee['avatar'])) {
        $old = ROOT_PATH . '/uploads/employees/' . $employee['avatar'];
        if (is_file($old)) @unlink($old);
    }

    log_activity('Delete Employee', 'employees', 'Deleted employee: ' . $employee['name'] . ' (ID #' . $id . ')');
    set_flash('success', 'Employee "' . $employee['name'] . '" deleted successfully. Their attendance records were also removed.');
} catch (PDOException $e) {
    if (strpos((string)$e->getMessage(), '1451') !== false) {
        set_flash('error', 'Cannot delete "' . $employee['name'] . '" because they are referenced by deliveries. Reassign deliveries first.');
    } else {
        set_flash('error', 'Could not delete employee. ' . $e->getMessage());
    }
} catch (Throwable $e) {
    set_flash('error', 'Unexpected error: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/employees/');
