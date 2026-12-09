<?php
/**
 * CRUST FOOD - Edit Expense
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'expenses.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);

$expense = find('expenses', $id);
if (!$expense) {
    set_flash('error', 'Expense not found.');
    redirect(BASE_URL . '/admin/expenses/');
}

$catsStmt = $pdo->query("SELECT id, name FROM expense_categories ORDER BY name ASC");
$categories = $catsStmt->fetchAll();

$errors = [];
$form = [
    'category_id'    => (int)$expense['category_id'],
    'title'          => $expense['title'],
    'description'    => $expense['description'] ?? '',
    'amount'         => $expense['amount'],
    'expense_date'   => $expense['expense_date'],
    'payment_method' => $expense['payment_method'] ?: 'cash',
    'receipt'        => $expense['receipt'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $form['category_id']    = (int)($_POST['category_id'] ?? 0);
    $form['title']          = trim($_POST['title'] ?? '');
    $form['description']    = trim($_POST['description'] ?? '');
    $form['amount']         = trim($_POST['amount'] ?? '');
    $form['expense_date']   = trim($_POST['expense_date'] ?? date('Y-m-d'));
    $form['payment_method'] = in_array($_POST['payment_method'] ?? '', PAYMENT_METHODS, true) ? $_POST['payment_method'] : 'cash';

    if ($form['title'] === '') {
        $errors[] = 'Title is required.';
    }
    if ($form['amount'] === '' || !is_numeric($form['amount']) || (float)$form['amount'] <= 0) {
        $errors[] = 'Amount must be greater than 0.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['expense_date'])) {
        $errors[] = 'Expense date is required (YYYY-MM-DD).';
    }

    if ($form['category_id'] > 0) {
        $chk = $pdo->prepare('SELECT 1 FROM expense_categories WHERE id = ?');
        $chk->execute([$form['category_id']]);
        if (!$chk->fetch()) {
            $errors[] = 'Selected category does not exist.';
            $form['category_id'] = 0;
        }
    } else {
        $form['category_id'] = null;
    }

    // Receipt upload
    if (!$errors && !empty($_FILES['receipt']['name'])) {
        $up = upload_file('receipt', 'expenses', ['jpg','jpeg','png','gif','webp','pdf']);
        if (isset($up['error'])) {
            $errors[] = $up['error'];
        } elseif ($up) {
            if (!empty($expense['receipt'])) {
                $old = ROOT_PATH . '/uploads/expenses/' . $expense['receipt'];
                if (is_file($old)) @unlink($old);
            }
            $form['receipt'] = $up['file'];
        }
    }
    // Remove receipt
    if (!$errors && isset($_POST['remove_receipt']) && $form['receipt']) {
        $old = ROOT_PATH . '/uploads/expenses/' . $form['receipt'];
        if (is_file($old)) @unlink($old);
        $form['receipt'] = '';
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare('UPDATE expenses
                                   SET category_id = ?, title = ?, description = ?, amount = ?,
                                       expense_date = ?, payment_method = ?, receipt = ?, updated_at = NOW()
                                   WHERE id = ?');
            $stmt->execute([
                $form['category_id'],
                $form['title'],
                $form['description'] ?: null,
                (float)$form['amount'],
                $form['expense_date'],
                $form['payment_method'],
                $form['receipt'] ?: null,
                $id,
            ]);
            log_activity('Update Expense', 'expenses', 'Updated expense: ' . $form['title'] . ' (ID #' . $id . ')');
            set_flash('success', 'Expense updated successfully.');
            redirect(BASE_URL . '/admin/expenses/');
        } catch (Throwable $e) {
            $errors[] = 'Could not update expense. ' . $e->getMessage();
        }
    }
}

$page_title = 'Edit Expense';
$active     = 'expenses';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-pen me-2 text-warning"></i>Edit Expense</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/expenses/">Expenses</a> / Edit</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/expenses/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-wallet me-2 text-warning"></i>Expense Details</h5></div>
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

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/expenses/edit.php?id=<?php echo $id; ?>"
                      enctype="multipart/form-data" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Title <span class="required">*</span></label>
                            <input type="text" name="title" class="form-control" data-rules="required|max:150"
                                   value="<?php echo e($form['title']); ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Category</label>
                            <select name="category_id" class="form-select">
                                <option value="">— None —</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?php echo (int)$c['id']; ?>" <?php echo $form['category_id'] === (int)$c['id'] ? 'selected' : ''; ?>>
                                        <?php echo e($c['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="2"><?php echo e($form['description']); ?></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Amount <span class="required">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><?php echo e(setting('currency_symbol', 'Rs ')); ?></span>
                                <input type="number" name="amount" class="form-control" data-rules="required|number"
                                       step="0.01" min="0.01" value="<?php echo e($form['amount']); ?>">
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Expense Date <span class="required">*</span></label>
                            <input type="date" name="expense_date" class="form-control" data-rules="required"
                                   value="<?php echo e($form['expense_date']); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Payment Method</label>
                            <select name="payment_method" class="form-select">
                                <?php foreach (PAYMENT_METHODS as $m): ?>
                                    <option value="<?php echo e($m); ?>" <?php echo $form['payment_method'] === $m ? 'selected' : ''; ?>>
                                        <?php echo e(PAYMENT_METHOD_LABELS[$m]); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Receipt</label>
                        <?php if (!empty($form['receipt'])): ?>
                            <div class="d-flex align-items-center gap-3 mb-2">
                                <a href="<?php echo BASE_URL; ?>/admin/expenses/receipt.php?id=<?php echo (int)$id; ?>" target="_blank"
                                   class="btn-outline-crust"><i class="fa-solid fa-file-invoice"></i> View Receipt</a>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="remove_receipt" value="1" id="rmv">
                                    <label class="form-check-label fs-7" for="rmv">Remove receipt</label>
                                </div>
                            </div>
                        <?php endif; ?>
                        <input type="file" name="receipt" class="form-control" accept="image/*,.pdf">
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Update Expense</button>
                        <a href="<?php echo BASE_URL; ?>/admin/expenses/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-clock-rotate-left me-2 text-warning"></i>Record Info</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><b>Expense ID:</b><br>#<?php echo (int)$expense['id']; ?></p>
                <p class="mb-2"><b>Created:</b><br><?php echo e(fmt_datetime($expense['created_at'])); ?></p>
                <p class="mb-0"><b>Last updated:</b><br><?php echo e(fmt_datetime($expense['updated_at'])); ?></p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php';
