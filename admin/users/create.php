<?php
/**
 * CRUST FOOD - Create System User.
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

/* Load roles (exclude 'customer' role – that's for the public site) */
$roles = $pdo->query("SELECT id, name, description FROM roles WHERE name <> 'customer' ORDER BY id ASC")->fetchAll();

$errors = [];
$form = [
    'name'     => '',
    'email'    => '',
    'username' => '',
    'phone'    => '',
    'role_id'  => '',
    'status'   => 'active',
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
    } elseif (mb_strlen($form['email']) > 150) {
        $errors[] = 'Email must not exceed 150 characters.';
    } else {
        $chk = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
        $chk->execute([$form['email']]);
        if ($chk->fetch()) {
            $errors[] = 'Another user already uses that email.';
        }
    }

    if ($form['username'] === '') {
        $errors[] = 'Username is required.';
    } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,80}$/', $form['username'])) {
        $errors[] = 'Username must be 3-80 chars and may only contain letters, numbers, dots, dashes and underscores.';
    } else {
        $chk = $pdo->prepare('SELECT 1 FROM users WHERE username = ?');
        $chk->execute([$form['username']]);
        if ($chk->fetch()) {
            $errors[] = 'That username is already taken.';
        }
    }

    if ($password === '') {
        $errors[] = 'Password is required.';
    } elseif (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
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

    if ($form['phone'] !== '' && mb_strlen($form['phone']) > 30) {
        $errors[] = 'Phone must not exceed 30 characters.';
    }

    /* ---- Insert ---- */
    if (!$errors) {
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                "INSERT INTO users
                    (role_id, name, email, username, password, phone, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())"
            );
            $stmt->execute([
                $form['role_id'],
                $form['name'],
                $form['email'],
                $form['username'],
                $hash,
                $form['phone'] !== '' ? $form['phone'] : null,
                $form['status'],
            ]);
            $newId = (int)$pdo->lastInsertId();

            log_activity('Create User', 'users', 'Created user: ' . $form['name'] . ' (username: ' . $form['username'] . ', ID #' . $newId . ')');
            set_flash('success', 'User "' . $form['name'] . '" created successfully.');
            redirect(BASE_URL . '/admin/users/');
        } catch (Throwable $e) {
            $errors[] = 'Could not create user. ' . $e->getMessage();
        }
    }
}

$page_title = 'Add User';
$active     = 'users';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-user-plus me-2 text-warning"></i>Add User</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/users/">Users</a> / Add</p>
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

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/users/create.php" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name <span class="required">*</span></label>
                            <input type="text" name="name" class="form-control"
                                   data-rules="required|max:100"
                                   value="<?php echo e($form['name']); ?>"
                                   placeholder="e.g. Ali Raza">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control"
                                   value="<?php echo e($form['phone']); ?>"
                                   placeholder="03xx-xxxxxxx">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email <span class="required">*</span></label>
                            <input type="email" name="email" class="form-control"
                                   data-rules="required|email"
                                   value="<?php echo e($form['email']); ?>"
                                   placeholder="user@crustfood.com">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Username <span class="required">*</span></label>
                            <input type="text" name="username" class="form-control"
                                   data-rules="required|min:3|max:80"
                                   value="<?php echo e($form['username']); ?>"
                                   placeholder="unique username">
                            <small class="text-muted fs-7">3-80 chars: letters, numbers, . _ -</small>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Password <span class="required">*</span></label>
                            <div class="input-group">
                                <input type="password" name="password" id="pwField"
                                       class="form-control"
                                       data-rules="required|min:6"
                                       placeholder="Min 6 characters">
                                <button type="button" class="btn btn-outline-secondary" id="togglePw">
                                    <i class="fa-solid fa-eye"></i>
                                </button>
                            </div>
                            <small class="text-muted fs-7">Will be hashed securely (bcrypt).</small>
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
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Create User</button>
                        <a href="<?php echo BASE_URL; ?>/admin/users/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-circle-info me-2 text-warning"></i>Role Guide</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><b class="text-danger">Super Admin</b> — full access to everything.</p>
                <p class="mb-2"><b class="text-warning">Restaurant Admin</b> — manage the entire restaurant.</p>
                <p class="mb-2"><b class="text-info">Manager</b> — daily operations (no users/settings).</p>
                <p class="mb-2"><b class="text-primary">Cashier</b> — orders, payments, customers.</p>
                <p class="mb-2"><b>Kitchen Staff</b> — view &amp; update kitchen orders.</p>
                <p class="mb-0"><b>Delivery Staff</b> — manage assigned deliveries.</p>
            </div>
        </div>
        <div class="crust-card mt-3">
            <div class="card-header"><h5><i class="fa-solid fa-shield-halved me-2 text-warning"></i>Security Tips</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><i class="fa-solid fa-check text-success me-2"></i>Use a strong, unique password.</p>
                <p class="mb-2"><i class="fa-solid fa-check text-success me-2"></i>Deactivate users instead of deleting when possible.</p>
                <p class="mb-0"><i class="fa-solid fa-check text-success me-2"></i>You can reset any user's password from the list.</p>
            </div>
        </div>
    </div>
</div>

<script>
// Show/hide password toggle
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
