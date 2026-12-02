<?php
/**
 * CRUST FOOD - Create Employee
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'employees.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$errors = [];
$form = [
    'name'         => '',
    'role'         => EMPLOYEE_ROLES[0],
    'phone'        => '',
    'email'        => '',
    'address'      => '',
    'salary'       => '',
    'joining_date' => date('Y-m-d'),
    'status'       => 'active',
    'avatar'       => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $form['name']         = trim($_POST['name'] ?? '');
    $form['role']         = in_array($_POST['role'] ?? '', EMPLOYEE_ROLES, true) ? $_POST['role'] : EMPLOYEE_ROLES[0];
    $form['phone']        = trim($_POST['phone'] ?? '');
    $form['email']        = trim($_POST['email'] ?? '');
    $form['address']      = trim($_POST['address'] ?? '');
    $form['salary']       = trim($_POST['salary'] ?? '');
    $form['joining_date'] = trim($_POST['joining_date'] ?? '');
    $form['status']       = in_array($_POST['status'] ?? '', ['active', 'inactive', 'terminated'], true) ? $_POST['status'] : 'active';

    // ---- Validation ----
    if ($form['name'] === '') {
        $errors[] = 'Employee name is required.';
    } elseif (mb_strlen($form['name']) > 120) {
        $errors[] = 'Name must not exceed 120 characters.';
    }

    if ($form['salary'] === '' || !is_numeric($form['salary']) || (float)$form['salary'] < 0) {
        $errors[] = 'Salary is required and must be a non-negative number.';
    }

    if ($form['joining_date'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['joining_date'])) {
        $errors[] = 'Joining date is required (YYYY-MM-DD).';
    }

    if ($form['email'] !== '' && !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    // ---- Avatar upload (optional) ----
    if (!$errors && !empty($_FILES['avatar']['name'])) {
        $up = upload_file('avatar', 'employees');
        if (isset($up['error'])) {
            $errors[] = $up['error'];
        } elseif ($up) {
            $form['avatar'] = $up['file'];
        }
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare('INSERT INTO employees
                                   (name, role, phone, email, address, salary, joining_date, status, avatar, created_at, updated_at)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
            $stmt->execute([
                $form['name'],
                $form['role'],
                $form['phone'] ?: null,
                $form['email'] ?: null,
                $form['address'] ?: null,
                (float)$form['salary'],
                $form['joining_date'],
                $form['status'],
                $form['avatar'] ?: null,
            ]);
            $newId = (int)$pdo->lastInsertId();
            log_activity('Create Employee', 'employees', 'Created employee: ' . $form['name'] . ' (' . $form['role'] . ', ID #' . $newId . ')');
            set_flash('success', 'Employee "' . $form['name'] . '" added successfully.');
            redirect(BASE_URL . '/admin/employees/');
        } catch (Throwable $e) {
            $errors[] = 'Could not save employee. ' . $e->getMessage();
        }
    }
}

$page_title = 'Add Employee';
$active     = 'employees';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-user-plus me-2 text-warning"></i>Add Employee</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/employees/">Employees</a> / Add</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/employees/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-id-badge me-2 text-warning"></i>Employee Details</h5></div>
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

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/employees/create.php"
                      enctype="multipart/form-data" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name <span class="required">*</span></label>
                            <input type="text" name="name" class="form-control" data-rules="required|max:120"
                                   value="<?php echo e($form['name']); ?>" placeholder="e.g. Ahmed Khan">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Role <span class="required">*</span></label>
                            <select name="role" class="form-select" data-rules="required">
                                <?php foreach (EMPLOYEE_ROLES as $r): ?>
                                    <option value="<?php echo e($r); ?>" <?php echo $form['role'] === $r ? 'selected' : ''; ?>>
                                        <?php echo e($r); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control" value="<?php echo e($form['phone']); ?>"
                                   placeholder="+92 300 1234567">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" value="<?php echo e($form['email']); ?>"
                                   placeholder="employee@example.com">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Salary <span class="required">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><?php echo e(setting('currency_symbol', 'Rs ')); ?></span>
                                <input type="number" name="salary" class="form-control" data-rules="required|number"
                                       step="0.01" min="0" value="<?php echo e($form['salary']); ?>" placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Joining Date <span class="required">*</span></label>
                            <input type="date" name="joining_date" class="form-control" data-rules="required"
                                   value="<?php echo e($form['joining_date']); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="active"     <?php echo $form['status'] === 'active'     ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive"   <?php echo $form['status'] === 'inactive'   ? 'selected' : ''; ?>>Inactive</option>
                                <option value="terminated" <?php echo $form['status'] === 'terminated' ? 'selected' : ''; ?>>Terminated</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea name="address" class="form-control" rows="2"><?php echo e($form['address']); ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Avatar</label>
                        <input type="file" name="avatar" class="form-control" accept="image/*">
                        <small class="fs-7 text-muted">Square image recommended (max 5MB).</small>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Save Employee</button>
                        <a href="<?php echo BASE_URL; ?>/admin/employees/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-circle-info me-2 text-warning"></i>Roles</h5></div>
            <div class="card-body fs-7">
                <ul class="list-unstyled mb-0">
                    <?php foreach (EMPLOYEE_ROLES as $r): ?>
                        <li class="mb-2"><i class="fa-solid fa-circle-check text-success me-2"></i><?php echo e($r); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php';
