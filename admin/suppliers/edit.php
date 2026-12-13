<?php
/**
 * CRUST FOOD - Edit supplier.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'suppliers.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$supplier = find('suppliers', $id);
if (!$supplier) {
    set_flash('error', 'Supplier not found.');
    redirect(BASE_URL . '/admin/suppliers/');
}

$errors = [];
$form = [
    'name'           => $supplier['name'],
    'contact_person' => $supplier['contact_person'] ?? '',
    'phone'          => preg_replace('/\D/', '', $supplier['phone'] ?? ''),
    'email'          => $supplier['email'] ?? '',
    'address'        => $supplier['address'] ?? '',
    'outstanding'    => $supplier['outstanding'],
    'status'         => $supplier['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $form['name']           = trim($_POST['name'] ?? '');
    $form['contact_person'] = trim($_POST['contact_person'] ?? '');
    $phoneInput = $_POST['phone'] ?? '';
    $form['phone'] = is_scalar($phoneInput) ? trim((string)$phoneInput) : '';
    $form['email']          = trim($_POST['email'] ?? '');
    $form['address']        = trim($_POST['address'] ?? '');
    $form['outstanding']    = trim($_POST['outstanding'] ?? '0');
    $form['status']         = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';

    if ($form['name'] === '') {
        $errors[] = 'Supplier name is required.';
    } elseif (mb_strlen($form['name']) > 150) {
        $errors[] = 'Name must not exceed 150 characters.';
    }
    if ($form['email'] !== '' && !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email address is invalid.';
    }
    if (!is_scalar($phoneInput)
        || ($form['phone'] !== '' && !preg_match('/^[0-9]{11}$/D', $form['phone']))) {
        $errors[] = 'Phone number must contain exactly 11 digits.';
    }
    if ($form['outstanding'] !== '' && (!is_numeric($form['outstanding']) || (float)$form['outstanding'] < 0)) {
        $errors[] = 'Outstanding balance must be a non-negative number.';
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare('UPDATE suppliers
                                   SET name = ?, contact_person = ?, phone = ?, email = ?, address = ?,
                                       outstanding = ?, status = ?, updated_at = NOW()
                                   WHERE id = ?');
            $stmt->execute([
                $form['name'],
                $form['contact_person'] ?: null,
                $form['phone']          ?: null,
                $form['email']          ?: null,
                $form['address']        ?: null,
                $form['outstanding'] !== '' ? (float)$form['outstanding'] : 0.00,
                $form['status'],
                $id,
            ]);
            log_activity('Update Supplier', 'suppliers', 'Updated supplier: ' . $form['name'] . ' (ID #' . $id . ')');
            set_flash('success', 'Supplier updated successfully.');
            redirect(BASE_URL . '/admin/suppliers/');
        } catch (Throwable $e) {
            $errors[] = 'Could not update supplier. ' . $e->getMessage();
        }
    }
}

$page_title = 'Edit Supplier';
$active     = 'suppliers';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-pen me-2 text-warning"></i>Edit Supplier</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/suppliers/">Suppliers</a> / Edit</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/suppliers/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-truck me-2 text-warning"></i>Supplier Details</h5></div>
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

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/suppliers/edit.php?id=<?php echo $id; ?>" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Supplier Name <span class="required">*</span></label>
                            <input type="text" name="name" class="form-control"
                                   data-rules="required|max:150"
                                   value="<?php echo e($form['name']); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Contact Person</label>
                            <input type="text" name="contact_person" class="form-control"
                                   value="<?php echo e($form['contact_person']); ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone</label>
                            <input type="tel" name="phone" class="form-control" inputmode="numeric"
                                   pattern="[0-9]{11}" title="Enter exactly 11 digits."
                                   oninput="this.value = this.value.replace(/\D/g, '').slice(0, 11)"
                                   value="<?php echo e($form['phone']); ?>">
                            <small class="text-muted fs-7">Enter exactly 11 digits, without spaces or dashes.</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control"
                                   value="<?php echo e($form['email']); ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea name="address" class="form-control" rows="3"><?php echo e($form['address']); ?></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Outstanding Balance</label>
                            <div class="input-group">
                                <span class="input-group-text"><?php echo e(setting('currency_symbol', 'Rs ')); ?></span>
                                <input type="number" name="outstanding" class="form-control"
                                       step="0.01" min="0"
                                       value="<?php echo e($form['outstanding']); ?>">
                            </div>
                            <small class="text-muted fs-7">Auto-updated when purchases are received. Manual override allowed.</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="active"   <?php echo $form['status'] === 'active'   ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $form['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Update Supplier</button>
                        <a href="<?php echo BASE_URL; ?>/admin/suppliers/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-clock-rotate-left me-2 text-warning"></i>Record Info</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><b>Created:</b><br><?php echo e(fmt_datetime($supplier['created_at'])); ?></p>
                <p class="mb-2"><b>Last updated:</b><br><?php echo e(fmt_datetime($supplier['updated_at'])); ?></p>
                <p class="mb-0"><b>Supplier ID:</b> #<?php echo (int)$supplier['id']; ?></p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php';
