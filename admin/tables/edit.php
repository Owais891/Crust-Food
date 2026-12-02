<?php
/**
 * CRUST FOOD - Edit Table
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'tables.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);

$table = find('tables', $id);
if (!$table) {
    set_flash('error', 'Table not found.');
    redirect(BASE_URL . '/admin/tables/');
}

$errors = [];
$form = [
    'table_number' => $table['table_number'],
    'capacity'     => (int)$table['capacity'],
    'location'     => $table['location'] ?? '',
    'status'       => $table['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $form['table_number'] = trim($_POST['table_number'] ?? '');
    $form['capacity']     = (int)($_POST['capacity'] ?? 4);
    $form['location']     = trim($_POST['location'] ?? '');
    $form['status']       = in_array($_POST['status'] ?? '', TABLE_STATUSES, true) ? $_POST['status'] : 'available';

    // ---- Validation ----
    if ($form['table_number'] === '') {
        $errors[] = 'Table number is required.';
    } elseif (mb_strlen($form['table_number']) > 20) {
        $errors[] = 'Table number must not exceed 20 characters.';
    } else {
        $chk = $pdo->prepare('SELECT 1 FROM tables WHERE table_number = ? AND id <> ?');
        $chk->execute([$form['table_number'], $id]);
        if ($chk->fetch()) {
            $errors[] = 'Another table already uses that number.';
        }
    }

    if ($form['capacity'] < 1 || $form['capacity'] > 999) {
        $errors[] = 'Capacity must be between 1 and 999.';
    }

    if ($form['location'] !== '' && mb_strlen($form['location']) > 80) {
        $errors[] = 'Location must not exceed 80 characters.';
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare('UPDATE tables
                                   SET table_number = ?, capacity = ?, location = ?, status = ?, updated_at = NOW()
                                   WHERE id = ?');
            $stmt->execute([
                $form['table_number'],
                $form['capacity'],
                $form['location'] ?: null,
                $form['status'],
                $id,
            ]);
            log_activity('Update Table', 'tables', 'Updated table: ' . $form['table_number'] . ' (ID #' . $id . ')');
            set_flash('success', 'Table updated successfully.');
            redirect(BASE_URL . '/admin/tables/');
        } catch (Throwable $e) {
            $errors[] = 'Could not update table. ' . $e->getMessage();
        }
    }
}

$statusColors = [
    'available' => 'success',
    'occupied'  => 'danger',
    'reserved'  => 'warning',
    'cleaning'  => 'info',
];

$page_title = 'Edit Table';
$active     = 'tables';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-pen me-2 text-warning"></i>Edit Table</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/tables/">Tables</a> / Edit</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/tables/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-chair me-2 text-warning"></i>Table Details</h5></div>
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

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/tables/edit.php?id=<?php echo $id; ?>" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Table Number <span class="required">*</span></label>
                            <input type="text" name="table_number" class="form-control"
                                   data-rules="required|max:20"
                                   value="<?php echo e($form['table_number']); ?>">
                            <small class="text-muted fs-7">Must be unique. Max 20 characters.</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Capacity (seats)</label>
                            <input type="number" name="capacity" class="form-control"
                                   min="1" max="999" value="<?php echo (int)$form['capacity']; ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Location</label>
                            <input type="text" name="location" class="form-control"
                                   maxlength="80" value="<?php echo e($form['location']); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <?php foreach (TABLE_STATUSES as $s): ?>
                                    <option value="<?php echo e($s); ?>" <?php echo $form['status'] === $s ? 'selected' : ''; ?>>
                                        <?php echo e(TABLE_STATUS_LABELS[$s]); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Update Table</button>
                        <a href="<?php echo BASE_URL; ?>/admin/tables/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-clock-rotate-left me-2 text-warning"></i>Record Info</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><b>Current status:</b><br>
                    <span class="badge-status badge-<?php echo e($statusColors[$table['status']] ?? 'secondary'); ?>">
                        <?php echo e(TABLE_STATUS_LABELS[$table['status']] ?? $table['status']); ?>
                    </span>
                </p>
                <p class="mb-2"><b>Created:</b><br><?php echo fmt_datetime($table['created_at']); ?></p>
                <p class="mb-2"><b>Last updated:</b><br><?php echo fmt_datetime($table['updated_at']); ?></p>
                <p class="mb-0"><b>Table ID:</b> #<?php echo (int)$table['id']; ?></p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
