<?php
/**
 * CRUST FOOD - Edit System User.
 *
 * Permission: users.manage
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'users.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ?');
$stmt->execute([$id]);
$user = $stmt->fetch();
if (!$user) {
    set_flash('error', 'User not found.');
    redirect(BASE_URL . '/admin/users/');
}

/* Load roles (exclude 'customer') */
$roles = $pdo->query("SELECT id, name, description FROM roles WHERE name <> 'customer' ORDER BY id ASC")->fetchAll();

$errors = [];
$form = [
    'name'     => $user['name'],
    'email'    => $user['email'],
    'username' => $user['username'],
    'phone'    => $user['phone'] ?? '',
    'role_id'  => (int)$user['role_id'],
    'status'   => $user['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $form['name']     = trim($_POST['name'] ?? '');
    $form['email']    = trim($_POST['email'] ?? '');
    $form['username'] = trim($_POST['username'] ?? '');
    $form['phone']    = trim($_POST['phone'] ?? '');
    $form['role_id']  = (int)($_POST['role_id'] ?? 0);
    $form['status']   = in_array($_POST['status'] ?? '', ['active','inactive'], true) ? $_POST['status'] : 'active';
    $password         = (string)($_POST['password'] ?? '');

    /* ---- Validation ---- */
    if ($form['name'] === '') {
        $errors[] = 'Name is required.';
    } elseif (mb_strlen($form['name']) > 100) {
        $errors[] = 'Name must not exceed 100 characters.';
    }

    if ($form['email'] === '') {
        $errors[] = 'Email is required.';
    } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email address is invalid.';
    } else {
        $chk = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
        $chk->execute([$form['email'], $id]);
        if ($chk->fetch()) {
            $errors[] = 'Another user already uses that email.';
        }
    }

    if ($form['username'] === '') {
        $errors[] = 'Username is required.';
    } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,80}$/', $form['username'])) {
        $errors[] = 'Username must be 3-80 chars and may only contain letters, numbers, dots, dashes and underscores.';
    } else {
        $chk = $pdo->prepare('SELECT 1 FROM users WHERE username = ? AND id <> ?');
        $chk->execute([$form['username'], $id]);
        if ($chk->fetch()) {
            $errors[] = 'That username is already taken.';
        }
    }

    if ($form['role_id'] <= 0) {
        $errors[] = 'Please select a role.';
    } else {
        $chk = $pdo->prepare('SELECT 1 FROM roles WHERE id = ? AND name <> ?');
        $chk->execute([$form['role_id'], 'customer']);
        if (!$chk->fetch()) {
            $errors[] = 'Selected role does not exist.';
        }
    }

    // If changing role away from super_admin, make sure we don't drop the last one
    if ($user['role_name'] === 'super_admin' && $form['role_id'] !== (int)$user['role_id']) {
        $superCount = (int)$pdo->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'super_admin'")->fetchColumn();
        if ($superCount <= 1) {
            $errors[] = 'Cannot change role: this is the last super_admin account.';
        }
    }

    // Optional password change
    if ($password !== '' && strlen($password) < 6) {
        $errors[] = 'New password must be at least 6 characters.';
    }

    if ($form['phone'] !== '' && mb_strlen($form['phone']) > 30) {
        $errors[] = 'Phone must not exceed 30 characters.';
    }

    /* ---- Update ---- */
    if (!$errors) {
        try {
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    "UPDATE users
                        SET role_id = ?, name = ?, email = ?, username = ?,
                            password = ?, phone = ?, status = ?, updated_at = NOW()
                      WHERE id = ?"
                );
                $stmt->execute([
                    $form['role_id'],
                    $form['name'],
                    $form['email'],
                    $form['username'],
                    $hash,
                    $form['phone'] !== '' ? $form['phone'] : null,
                    $form['status'],
                    $id,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    "UPDATE users
                        SET role_id = ?, name = ?, email = ?, username = ?,
                            phone = ?, status = ?, updated_at = NOW()
                      WHERE id = ?"
                );
                $stmt->execute([
                    $form['role_id'],
                    $form['name'],
                    $form['email'],
                    $form['username'],
                    $form['phone'] !== '' ? $form['phone'] : null,
                    $form['status'],
                    $id,
                ]);
            }

            log_activity('Update User', 'users', 'Updated user: ' . $form['name'] . ' (ID #' . $id . ')');
            set_flash('success', 'User "' . $form['name'] . '" updated successfully.');
            redirect(BASE_URL . '/admin/users/');
        } catch (Throwable $e) {
            $errors[] = 'Could not update user. ' . $e->getMessage();
        }
    }
}

$page_title = 'Edit User';
$active     = 'users';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-pen me-2 text-warning"></i>Edit User</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/users/">Users</a> / <?php echo e($user['name']); ?></p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/users/" class="btn-outline-crust">
        <i class="fa-solid fa-arrow-left"></i> Back
    </a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header">
                <h5><i class="fa-solid fa-user-shield me-2 text-warning"></i>User Details</h5>
            </div>
            <div class="card-body">
                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $err): ?>
                                <li><?php echo e($err); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/users/edit.php?id=<?php echo $id; ?>" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name <span class="required">*</span></label>
                            <input type="text" name="name" class="form-control"
                                   data-rules="required|max:100"
                                   value="<?php echo e($form['name']); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control"
                                   value="<?php echo e($form['phone']); ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email <span class="required">*</span></label>
                            <input type="email" name="email" class="form-control"
                                   data-rules="required|email"
                                   value="<?php echo e($form['email']); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username <span class="required">*</span></label>
                            <input type="text" name="username" class="form-control"
                                   data-rules="required|min:3|max:80"
                                   value="<?php echo e($form['username']); ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">New Password</label>
                            <div class="input-group">
                                <input type="password" name="password" id="pwField"
                                       class="form-control"
                                       placeholder="Leave blank to keep current">
                                <button type="button" class="btn btn-outline-secondary" id="togglePw">
                                    <i class="fa-solid fa-eye"></i>
                                </button>
                            </div>
                            <small class="text-muted fs-7">Min 6 characters. Leave blank to keep current password.</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Role <span class="required">*</span></label>
                            <select name="role_id" class="form-select" data-rules="required">
                                <option value="">— Select role —</option>
                                <?php foreach ($roles as $r): ?>
                                    <option value="<?php echo (int)$r['id']; ?>"
                                        <?php echo $form['role_id'] === (int)$r['id'] ? 'selected' : ''; ?>>
                                        <?php echo e(ucfirst(str_replace('_',' ',$r['name']))); ?>
                                        <?php if (!empty($r['description'])): ?> — <?php echo e($r['description']); ?><?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="active"   <?php echo $form['status'] === 'active'   ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $form['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Update User</button>
                        <a href="<?php echo BASE_URL; ?>/admin/users/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-clock-rotate-left me-2 text-warning"></i>Record Info</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><b>User ID:</b><br>#<?php echo (int)$user['id']; ?></p>
                <p class="mb-2"><b>Created:</b><br><?php echo e(fmt_datetime($user['created_at'])); ?></p>
                <p class="mb-2"><b>Last updated:</b><br><?php echo e(fmt_datetime($user['updated_at'])); ?></p>
                <p class="mb-2"><b>Last login:</b><br><?php echo e(fmt_datetime($user['last_login'])); ?></p>
                <p class="mb-0"><b>Current role:</b><br><?php echo e(ucfirst(str_replace('_',' ',$user['role_name']))); ?></p>
            </div>
        </div>
        <div class="crust-card mt-3">
            <div class="card-header"><h5><i class="fa-solid fa-key me-2 text-warning"></i>Password Reset</h5></div>
            <div class="card-body fs-7">
                <p class="mb-3">Need to reset the password quickly without typing a new one here?</p>
                <form method="post" action="<?php echo BASE_URL; ?>/admin/users/reset_password.php"
                      onsubmit="return confirm('Generate a new temporary password for <?php echo e($user['name']); ?>?');">
                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                    <input type="hidden" name="id" value="<?php echo (int)$user['id']; ?>">
                    <button type="submit" class="btn-crust-dark w-100">
                        <i class="fa-solid fa-shuffle-key"></i> Generate Temp Password
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function(){
    const pw = document.getElementById('pwField');
    const btn = document.getElementById('togglePw');
    if (!pw || !btn) return;
    btn.addEventListener('click', () => {
        const isPw = pw.type === 'password';
        pw.type = isPw ? 'text' : 'password';
        btn.innerHTML = isPw ? '<i class="fa-solid fa-eye-slash"></i>' : '<i class="fa-solid fa-eye"></i>';
    });
})();
</script>

<?php require __DIR__ . '/../../includes/footer.php';
