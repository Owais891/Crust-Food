<?php
/**
 * CRUST FOOD - Edit inventory category.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'inventory.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$idInput = $_GET['id'] ?? '';
$idValue = is_scalar($idInput) ? filter_var((string)$idInput, FILTER_VALIDATE_INT) : false;
$id = $idValue === false ? 0 : (int)$idValue;
$category = find('inventory_categories', $id);
if (!$category) {
    set_flash('error', 'Inventory category not found.');
    redirect(BASE_URL . '/admin/inventory/?tab=categories');
}

$errors = [];
$form = [
    'name'        => $category['name'],
    'description' => $category['description'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $nameInput = $_POST['name'] ?? '';
    $descriptionInput = $_POST['description'] ?? '';
    $form['name'] = is_scalar($nameInput) ? trim((string)$nameInput) : '';
    $form['description'] = is_scalar($descriptionInput) ? trim((string)$descriptionInput) : '';

    if (!is_scalar($nameInput) || $form['name'] === '') {
        $errors[] = 'Category name is required.';
    } elseif (mb_strlen($form['name']) > 100) {
        $errors[] = 'Name must not exceed 100 characters.';
    } else {
        $chk = $pdo->prepare('SELECT 1 FROM inventory_categories WHERE name = ? AND id <> ?');
        $chk->execute([$form['name'], $id]);
        if ($chk->fetch()) {
            $errors[] = 'Another category already uses that name.';
        }
    }
    if (!is_scalar($descriptionInput)) {
        $errors[] = 'Description is invalid.';
    } elseif ($form['description'] !== '' && mb_strlen($form['description']) > 255) {
        $errors[] = 'Description must not exceed 255 characters.';
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare('UPDATE inventory_categories SET name = ?, description = ? WHERE id = ?');
            $stmt->execute([$form['name'], $form['description'] ?: null, $id]);
            log_activity('Update Inventory Category', 'inventory', 'Updated category: ' . $form['name'] . ' (ID #' . $id . ')');
            set_flash('success', 'Inventory category updated successfully.');
            redirect(BASE_URL . '/admin/inventory/?tab=categories');
        } catch (Throwable $e) {
            $errors[] = 'Could not update category. ' . $e->getMessage();
        }
    }
}

$page_title = 'Edit Inventory Category';
$active     = 'inventory';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-pen me-2 text-warning"></i>Edit Inventory Category</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=categories">Inventory Categories</a> / Edit</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=categories" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-folder me-2 text-warning"></i>Category Details</h5></div>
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

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/inventory/categories_edit.php?id=<?php echo $id; ?>" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="mb-3">
                        <label class="form-label">Category Name <span class="required">*</span></label>
                        <input type="text" name="name" class="form-control"
                               data-rules="required|max:100"
                               value="<?php echo e($form['name']); ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3"><?php echo e($form['description']); ?></textarea>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Update Category</button>
                        <a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=categories" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-clock-rotate-left me-2 text-warning"></i>Record Info</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><b>Created:</b><br><?php echo e(fmt_datetime($category['created_at'])); ?></p>
                <p class="mb-0"><b>Category ID:</b> #<?php echo (int)$category['id']; ?></p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php';
