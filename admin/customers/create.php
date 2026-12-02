<?php
/**
 * CRUST FOOD - Create Customer
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'customers.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$errors = [];
$form = [
    'name'    => '',
    'email'   => '',
    'phone'   => '',
    'address' => '',
    'status'  => 'active',
];
$generatedPassword = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $form['name']    = trim($_POST['name'] ?? '');
    $form['email']   = trim($_POST['email'] ?? '');
    $form['phone']   = trim($_POST['phone'] ?? '');
    $form['address'] = trim($_POST['address'] ?? '');
    $form['status']  = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';

    $rawPassword = (string)($_POST['password'] ?? '');

    // ---- Validation ----
    if ($form['name'] === '') {
        $errors[] = 'Customer name is required.';
    } elseif (mb_strlen($form['name']) > 120) {
        $errors[] = 'Name must not exceed 120 characters.';
    }

    if ($form['email'] === '') {
        $errors[] = 'Email is required.';
    } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    } elseif (mb_strlen($form['email']) > 150) {
        $errors[] = 'Email must not exceed 150 characters.';
    } else {
        $chk = $pdo->prepare('SELECT 1 FROM customers WHERE email = ?');
        $chk->execute([$form['email']]);
        if ($chk->fetch()) {
            $errors[] = 'A customer with this email already exists.';
        }
    }

    if ($form['phone'] === '') {
        $errors[] = 'Phone is required.';
    } elseif (mb_strlen($form['phone']) > 30) {
        $errors[] = 'Phone must not exceed 30 characters.';
    }

    // Password: auto-generate if empty
    if ($rawPassword === '') {
        $rawPassword = substr(str_shuffle('abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 10);
        $generatedPassword = $rawPassword;
    } elseif (strlen($rawPassword) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }

    if (!$errors) {
        try {
            $hash = password_hash($rawPassword, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('INSERT INTO customers
                                   (name, email, phone, password, address, status, created_at, updated_at)
                                   VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())');
            $stmt->execute([
                $form['name'],
                $form['email'],
                $form['phone'],
                $hash,
                $form['address'] ?: null,
                $form['status'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            log_activity('Create Customer', 'customers', 'Created customer: ' . $form['name'] . ' (ID #' . $newId . ')');
            set_flash('success', 'Customer "' . $form['name'] . '" added successfully.' . ($generatedPassword ? ' Generated password: ' . $generatedPassword : ''));
            redirect(BASE_URL . '/admin/customers/');
        } catch (Throwable $e) {
            $errors[] = 'Could not save customer. ' . $e->getMessage();
        }
    }
}

$page_title = 'Add Customer';
$active     = 'customers';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-user-plus me-2 text-warning"></i>Add Customer</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/customers/">Customers</a> / Add</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/customers/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-user me-2 text-warning"></i>Customer Details</h5></div>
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

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/customers/create.php" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name <span class="required">*</span></label>
                            <input type="text" name="name" class="form-control" data-rules="required|max:120"
                                   value="<?php echo e($form['name']); ?>" placeholder="e.g. Ahmed Khan">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone <span class="required">*</span></label>
                            <input type="text" name="phone" class="form-control" data-rules="required|max:30"
                                   value="<?php echo e($form['phone']); ?>" placeholder="+92 300 1234567">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Email <span class="required">*</span></label>
                        <input type="email" name="email" class="form-control" data-rules="required|email|max:150"
                               value="<?php echo e($form['email']); ?>" placeholder="customer@example.com">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="text" name="password" class="form-control"
                               value="<?php echo e($_POST['password'] ?? ''); ?>"
                               placeholder="Leave blank to auto-generate">
                        <small class="fs-7 text-muted">If left blank, a random 10-character password will be generated and shown after save.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea name="address" class="form-control" rows="2"
                                  placeholder="House #, Street, Area, City"><?php echo e($form['address']); ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="active"   <?php echo $form['status'] === 'active'   ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $form['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Save Customer</button>
                        <a href="<?php echo BASE_URL; ?>/admin/customers/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-circle-info me-2 text-warning"></i>Tips</h5></div>
            <div class="card-body fs-7">
                <p><i class="fa-solid fa-check text-success me-2"></i>Customers use the same account to place online orders.</p>
                <p><i class="fa-solid fa-check text-success me-2"></i>If you skip the password, a random one is generated for you to share with the customer.</p>
                <p class="mb-0"><i class="fa-solid fa-check text-success me-2"></i>Mark inactive to temporarily disable login.</p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php';
