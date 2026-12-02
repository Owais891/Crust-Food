<?php
/**
 * CRUST FOOD - Expense Categories (inline CRUD on a single page).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'expenses.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Handle POST: add or delete category
 +----------------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');

        if ($name === '') {
            set_flash('error', 'Category name is required.');
        } elseif (mb_strlen($name) > 100) {
            set_flash('error', 'Category name must not exceed 100 characters.');
        } else {
            $chk = $pdo->prepare('SELECT 1 FROM expense_categories WHERE name = ?');
            $chk->execute([$name]);
            if ($chk->fetch()) {
                set_flash('error', 'A category with this name already exists.');
            } else {
                try {
                    $stmt = $pdo->prepare('INSERT INTO expense_categories (name, description, created_at) VALUES (?, ?, NOW())');
                    $stmt->execute([$name, $description ?: null]);
                    log_activity('Create Expense Category', 'expenses', 'Created expense category: ' . $name);
                    set_flash('success', 'Category "' . $name . '" added.');
                } catch (Throwable $e) {
                    set_flash('error', 'Could not save category. ' . $e->getMessage());
                }
            }
        }
        redirect(BASE_URL . '/admin/expenses/categories.php');
    }

    if ($action === 'delete') {
        $catId = (int)($_POST['id'] ?? 0);
        if ($catId <= 0) {
            set_flash('error', 'Invalid category ID.');
        } else {
            $cat = find('expense_categories', $catId);
            if (!$cat) {
                set_flash('error', 'Category not found.');
            } else {
                try {
                    $stmt = $pdo->prepare('DELETE FROM expense_categories WHERE id = ?');
                    $stmt->execute([$catId]);
                    log_activity('Delete Expense Category', 'expenses', 'Deleted expense category: ' . $cat['name']);
                    set_flash('success', 'Category "' . $cat['name'] . '" deleted. Related expenses are now uncategorized.');
                } catch (PDOException $e) {
                    set_flash('error', 'Could not delete category. ' . $e->getMessage());
                }
            }
        }
        redirect(BASE_URL . '/admin/expenses/categories.php');
    }

    set_flash('error', 'Unknown action.');
    redirect(BASE_URL . '/admin/expenses/categories.php');
}

/* ----------------------------------------------------------------
 |  List categories with expense counts
 +----------------------------------------------------------------*/
$catsStmt = $pdo->query(
    "SELECT ec.*,
            (SELECT COUNT(*) FROM expenses e WHERE e.category_id = ec.id) AS expense_count,
            (SELECT COALESCE(SUM(e.amount),0) FROM expenses e WHERE e.category_id = ec.id) AS total_amount
     FROM expense_categories ec
     ORDER BY ec.name ASC"
);
$categories = $catsStmt->fetchAll();

$totalCats = count($categories);
$totalAmount = array_sum(array_map(fn($c) => (float)$c['total_amount'], $categories));

$page_title = 'Expense Categories';
$active     = 'expenses';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-tags me-2 text-warning"></i>Expense Categories</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/expenses/">Expenses</a> / Categories</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/expenses/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-tags"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $totalCats; ?></p><p class="stat-label">Categories</p></div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-sack-dollar"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($totalAmount); ?></p><p class="stat-label">Categorized Expenses</p></div>
        </div>
    </div>
</div>

<div class="row g-3">
    <!-- Add form -->
    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-plus me-2 text-warning"></i>Add Category</h5></div>
            <div class="card-body">
                <form method="POST" action="<?php echo BASE_URL; ?>/admin/expenses/categories.php" data-validate>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add">

                    <div class="mb-3">
                        <label class="form-label">Name <span class="required">*</span></label>
                        <input type="text" name="name" class="form-control" data-rules="required|max:100"
                               placeholder="e.g. Utilities, Rent, Salaries">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3"
                                  placeholder="Optional notes about this category"></textarea>
                    </div>

                    <button type="submit" class="btn-crust w-100"><i class="fa-solid fa-save"></i> Save Category</button>
                </form>
            </div>
        </div>
    </div>

    <!-- List -->
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header">
                <h5><i class="fa-solid fa-list me-2 text-warning"></i>All Categories</h5>
                <span class="badge-status badge-secondary"><?php echo count($categories); ?> total</span>
            </div>
            <div class="card-body">
                <?php if (!$categories): ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-tags"></i>
                        <h5>No categories yet</h5>
                        <p>Add your first expense category using the form on the left.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table-crust">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Description</th>
                                    <th class="text-center">Expenses</th>
                                    <th class="text-end">Total Amount</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($categories as $c): ?>
                                    <tr>
                                        <td class="fw-600"><?php echo e($c['name']); ?></td>
                                        <td><?php echo e($c['description'] ?: '-'); ?></td>
                                        <td class="text-center">
                                            <span class="badge-status badge-info"><?php echo (int)$c['expense_count']; ?></span>
                                        </td>
                                        <td class="text-end fw-600"><?php echo money($c['total_amount']); ?></td>
                                        <td class="text-end">
                                            <form method="post" action="<?php echo BASE_URL; ?>/admin/expenses/categories.php"
                                                  onsubmit="return confirm('Delete category "<?php echo e($c['name']); ?>"? Related expenses will become uncategorized.');"
                                                  style="display:inline;">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                                <button type="submit" class="action-btn danger" title="Delete">
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
