<?php
/**
 * CRUST FOOD - Edit Customer
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'customers.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);

$customer = find('customers', $id);
if (!$customer) {
    set_flash('error', 'Customer not found.');
    redirect(BASE_URL . '/admin/customers/');
}

$errors = [];
$form = [
    'name'    => $customer['name'],
    'email'   => $customer['email'],
    'phone'   => $customer['phone'],
    'address' => $customer['address'] ?? '',
    'status'  => $customer['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $form['name']    = trim($_POST['name'] ?? '');
    $form['email']   = trim($_POST['email'] ?? '');
    $form['phone']   = trim($_POST['phone'] ?? '');
    $form['address'] = trim($_POST['address'] ?? '');
    $form['status']  = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    $rawPassword     = (string)($_POST['password'] ?? '');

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
    } else {
        $chk = $pdo->prepare('SELECT 1 FROM customers WHERE email = ? AND id != ?');
        $chk->execute([$form['email'], $id]);
        if ($chk->fetch()) {
            $errors[] = 'Another customer already uses this email.';
        }
    }

    if ($form['phone'] === '') {
        $errors[] = 'Phone is required.';
    }

    if ($rawPassword !== '' && strlen($rawPassword) < 6) {
        $errors[] = 'New password must be at least 6 characters.';
    }

    if (!$errors) {
        try {
            if ($rawPassword !== '') {
                $hash = password_hash($rawPassword, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('UPDATE customers
                                       SET name = ?, email = ?, phone = ?, address = ?, status = ?, password = ?, updated_at = NOW()
                                       WHERE id = ?');
                $stmt->execute([
                    $form['name'], $form['email'], $form['phone'],
                    $form['address'] ?: null, $form['status'], $hash, $id,
                ]);
            } else {
                $stmt = $pdo->prepare('UPDATE customers
                                       SET name = ?, email = ?, phone = ?, address = ?, status = ?, updated_at = NOW()
                                       WHERE id = ?');
                $stmt->execute([
                    $form['name'], $form['email'], $form['phone'],
                    $form['address'] ?: null, $form['status'], $id,
                ]);
            }
            log_activity('Update Customer', 'customers', 'Updated customer: ' . $form['name'] . ' (ID #' . $id . ')');
            set_flash('success', 'Customer updated successfully.');
            redirect(BASE_URL . '/admin/customers/');
        } catch (Throwable $e) {
            $errors[] = 'Could not update customer. ' . $e->getMessage();
        }
    }
}

$page_title = 'Edit Customer';
$active     = 'customers';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-pen me-2 text-warning"></i>Edit Customer</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/customers/">Customers</a> / Edit</p>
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

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/customers/edit.php?id=<?php echo $id; ?>" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name <span class="required">*</span></label>
                            <input type="text" name="name" class="form-control" data-rules="required|max:120"
                                   value="<?php echo e($form['name']); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone <span class="required">*</span></label>
                            <input type="text" name="phone" class="form-control" data-rules="required|max:30"
                                   value="<?php echo e($form['phone']); ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Email <span class="required">*</span></label>
                        <input type="email" name="email" class="form-control" data-rules="required|email|max:150"
                               value="<?php echo e($form['email']); ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">New Password</label>
                        <input type="text" name="password" class="form-control"
                               value="<?php echo e($_POST['password'] ?? ''); ?>"
                               placeholder="Leave blank to keep current password">
                        <small class="fs-7 text-muted">Only fill this in if you want to reset the customer's password.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea name="address" class="form-control" rows="2"><?php echo e($form['address']); ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="active"   <?php echo $form['status'] === 'active'   ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo $form['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Update Customer</button>
                        <a href="<?php echo BASE_URL; ?>/admin/customers/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-clock-rotate-left me-2 text-warning"></i>Record Info</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><b>Customer ID:</b><br>#<?php echo (int)$customer['id']; ?></p>
                <p class="mb-2"><b>Registered:</b><br><?php echo e(fmt_datetime($customer['created_at'])); ?></p>
                <p class="mb-0"><b>Last updated:</b><br><?php echo e(fmt_datetime($customer['updated_at'])); ?></p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php';
