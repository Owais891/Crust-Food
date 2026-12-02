<?php
/**
 * CRUST FOOD - Create Expense
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'expenses.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$catsStmt = $pdo->query("SELECT id, name FROM expense_categories ORDER BY name ASC");
$categories = $catsStmt->fetchAll();

$errors = [];
$form = [
    'category_id'    => '',
    'title'          => '',
    'description'    => '',
    'amount'         => '',
    'expense_date'   => date('Y-m-d'),
    'payment_method' => 'cash',
    'receipt'        => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $form['category_id']    = (int)($_POST['category_id'] ?? 0);
    $form['title']          = trim($_POST['title'] ?? '');
    $form['description']    = trim($_POST['description'] ?? '');
    $form['amount']         = trim($_POST['amount'] ?? '');
    $form['expense_date']   = trim($_POST['expense_date'] ?? date('Y-m-d'));
    $form['payment_method'] = in_array($_POST['payment_method'] ?? '', PAYMENT_METHODS, true) ? $_POST['payment_method'] : 'cash';

    // Validation
    if ($form['title'] === '') {
        $errors[] = 'Title is required.';
    } elseif (mb_strlen($form['title']) > 150) {
        $errors[] = 'Title must not exceed 150 characters.';
    }
    if ($form['amount'] === '' || !is_numeric($form['amount']) || (float)$form['amount'] <= 0) {
        $errors[] = 'Amount is required and must be greater than 0.';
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
            $form['receipt'] = $up['file'];
        }
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare('INSERT INTO expenses
                                   (category_id, title, description, amount, expense_date, payment_method, receipt, created_by, created_at, updated_at)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
            $stmt->execute([
                $form['category_id'],
                $form['title'],
                $form['description'] ?: null,
                (float)$form['amount'],
                $form['expense_date'],
                $form['payment_method'],
                $form['receipt'] ?: null,
                $_SESSION['user_id'] ?? null,
            ]);
            $newId = (int)$pdo->lastInsertId();
            log_activity('Create Expense', 'expenses', 'Created expense: ' . $form['title'] . ' (' . money($form['amount']) . ', ID #' . $newId . ')');
            set_flash('success', 'Expense "' . $form['title'] . '" recorded successfully.');
            redirect(BASE_URL . '/admin/expenses/');
        } catch (Throwable $e) {
            $errors[] = 'Could not save expense. ' . $e->getMessage();
        }
    }
}

$page_title = 'Add Expense';
$active     = 'expenses';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-plus me-2 text-warning"></i>Add Expense</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/expenses/">Expenses</a> / Add</p>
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

                <?php if (!$categories): ?>
                    <div class="alert alert-warning">
                        <i class="fa-solid fa-triangle-exclamation me-2"></i>
                        No expense categories exist yet. <a href="<?php echo BASE_URL; ?>/admin/expenses/categories.php">Create one first</a> or leave the category blank.
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/expenses/create.php"
                      enctype="multipart/form-data" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Title <span class="required">*</span></label>
                            <input type="text" name="title" class="form-control" data-rules="required|max:150"
                                   value="<?php echo e($form['title']); ?>" placeholder="e.g. Monthly electricity bill">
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
                        <textarea name="description" class="form-control" rows="2"
                                  placeholder="Optional notes"><?php echo e($form['description']); ?></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Amount <span class="required">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><?php echo e(setting('currency_symbol', 'Rs ')); ?></span>
                                <input type="number" name="amount" class="form-control" data-rules="required|number"
                                       step="0.01" min="0.01" value="<?php echo e($form['amount']); ?>" placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Expense Date <span class="required">*</span></label>
                            <input type="date" name="expense_date" class="form-control" data-rules="required"
                                   value="<?php echo e($form['expense_date']); ?>" max="<?php echo e(date('Y-m-d')); ?>">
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
                        <input type="file" name="receipt" class="form-control" accept="image/*,.pdf">
                        <small class="fs-7 text-muted">Upload receipt image or PDF (max 5MB).</small>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Save Expense</button>
                        <a href="<?php echo BASE_URL; ?>/admin/expenses/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-tags me-2 text-warning"></i>Categories</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><i class="fa-solid fa-check text-success me-2"></i>Categorize expenses for clearer reports.</p>
                <p class="mb-2"><i class="fa-solid fa-check text-success me-2"></i>Keep receipts for tax and audit purposes.</p>
                <p class="mb-0">
                    <a href="<?php echo BASE_URL; ?>/admin/expenses/categories.php" class="fw-600">
                        <i class="fa-solid fa-arrow-right text-warning me-1"></i>Manage categories
                    </a>
                </p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php';
