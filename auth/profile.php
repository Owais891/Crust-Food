<?php
/**
 * CRUST FOOD - User Profile & Change Password
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth_check.php';

$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $name  = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if (!$name || !$email) {
            set_flash('error', 'Name and email are required.');
        } else {
            db()->prepare('UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?')
                ->execute([$name, $email, $phone, $user['id']]);
            log_activity('Update Profile', 'auth', 'Updated profile');
            set_flash('success', 'Profile updated successfully.');
        }
        redirect(BASE_URL . '/auth/profile.php');
    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!password_verify($current, $user['password'])) {
            set_flash('error', 'Current password is incorrect.');
        } elseif (strlen($new) < 6) {
            set_flash('error', 'New password must be at least 6 characters.');
        } elseif ($new !== $confirm) {
            set_flash('error', 'New passwords do not match.');
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            db()->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$hash, $user['id']]);
            log_activity('Change Password', 'auth', 'Changed password');
            set_flash('success', 'Password changed successfully.');
        }
        redirect(BASE_URL . '/auth/change-password.php');
    }
}

// Use shared layout
$page_title = 'My Profile';
$active = '';
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="crust-card mb-4">
            <div class="card-header"><h5><i class="fa-solid fa-user me-2 text-warning"></i>My Profile</h5></div>
            <div class="card-body">
                <form method="POST" data-validate>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="update_profile">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name <span class="required">*</span></label>
                            <input type="text" name="name" class="form-control" value="<?php echo e($user['name']); ?>" data-rules="required" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control" value="<?php echo e($user['username']); ?>" disabled>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email <span class="required">*</span></label>
                            <input type="email" name="email" class="form-control" value="<?php echo e($user['email']); ?>" data-rules="required|email" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control" value="<?php echo e($user['phone']); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Role</label>
                            <input type="text" class="form-control" value="<?php echo e(ucfirst(str_replace('_',' ',$user['role_name']))); ?>" disabled>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Last Login</label>
                            <input type="text" class="form-control" value="<?php echo fmt_datetime($user['last_login']); ?>" disabled>
                        </div>
                    </div>
                    <button type="submit" class="btn-crust"><i class="fa-solid fa-save me-1"></i>Save Changes</button>
                </form>
            </div>
        </div>

        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-key me-2 text-warning"></i>Change Password</h5></div>
            <div class="card-body">
                <form method="POST" data-validate>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="change_password">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Current Password <span class="required">*</span></label>
                            <input type="password" name="current_password" class="form-control" data-rules="required" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">New Password <span class="required">*</span></label>
                            <input type="password" name="new_password" class="form-control" data-rules="required|min:6" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Confirm Password <span class="required">*</span></label>
                            <input type="password" name="confirm_password" class="form-control" data-rules="required" required>
                        </div>
                    </div>
                    <button type="submit" class="btn-crust-dark"><i class="fa-solid fa-key me-1"></i>Update Password</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
