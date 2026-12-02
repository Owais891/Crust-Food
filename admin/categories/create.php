<?php
/**
 * CRUST FOOD - Create Category
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'categories.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();
$errors = [];
$form  = [
    'name'        => '',
    'description' => '',
    'sort_order'  => 0,
    'status'      => 'active',
    'image'       => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $form['name']        = trim($_POST['name'] ?? '');
    $form['description'] = trim($_POST['description'] ?? '');
    $form['sort_order']  = (int)($_POST['sort_order'] ?? 0);
    $form['status']      = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';

    // ---- Validation ----
    if ($form['name'] === '') {
        $errors[] = 'Category name is required.';
    } elseif (mb_strlen($form['name']) > 100) {
        $errors[] = 'Category name must not exceed 100 characters.';
    } else {
        // Unique check
        $chk = $pdo->prepare('SELECT 1 FROM categories WHERE name = ?');
        $chk->execute([$form['name']]);
        if ($chk->fetch()) {
            $errors[] = 'A category with that name already exists.';
        }
    }

    if ($form['description'] !== '' && mb_strlen($form['description']) > 255) {
        $errors[] = 'Description must not exceed 255 characters.';
    }

    // ---- Image upload (optional) ----
    if (!$errors && !empty($_FILES['image']['name'])) {
        $up = upload_file('image', 'categories');
        if (isset($up['error'])) {
            $errors[] = $up['error'];
        } elseif ($up) {
            $form['image'] = $up['file'];
        }
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare('INSERT INTO categories (name, description, image, sort_order, status, created_at, updated_at)
                                   VALUES (?, ?, ?, ?, ?, NOW(), NOW())');
            $stmt->execute([
                $form['name'],
                $form['description'] ?: null,
                $form['image'] ?: null,
                $form['sort_order'],
                $form['status'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            log_activity('Create Category', 'categories', 'Created category: ' . $form['name'] . ' (ID #' . $newId . ')');
            set_flash('success', 'Category "' . $form['name'] . '" created successfully.');
            redirect(BASE_URL . '/admin/categories/');
        } catch (Throwable $e) {
            $errors[] = 'Could not save category. ' . $e->getMessage();
        }
    }
}

$page_title = 'Add Category';
$active     = 'categories';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-plus me-2 text-warning"></i>Add Category</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/categories/">Categories</a> / Add</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/categories/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-tag me-2 text-warning"></i>Category Details</h5></div>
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

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/categories/create.php" enctype="multipart/form-data" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="mb-3">
                        <label class="form-label">Category Name <span class="required">*</span></label>
                        <input type="text" name="name" class="form-control"
                               data-rules="required|max:100"
                               value="<?php echo e($form['name']); ?>"
                               placeholder="e.g. Pizza, Burgers, Beverages">
                        <small class="text-muted fs-7">Max 100 characters. Must be unique.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3"
                                  placeholder="Short description of this category..."><?php echo e($form['description']); ?></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Sort Order</label>
                            <input type="number" name="sort_order" class="form-control"
                                   min="0" max="9999"
                                   value="<?php echo (int)$form['sort_order']; ?>">
                            <small class="text-muted fs-7">Lower numbers appear first.</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="active"   <?php echo $form['status'] === 'active'   ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $form['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Category Image <small class="text-muted">(optional)</small></label>
                        <input type="file" name="image" class="form-control" accept="image/*">
                        <small class="text-muted fs-7">Allowed: jpg, jpeg, png, gif, webp. Max 5 MB.</small>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Save Category</button>
                        <a href="<?php echo BASE_URL; ?>/admin/categories/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-circle-info me-2 text-warning"></i>Tips</h5></div>
            <div class="card-body fs-7">
                <p><i class="fa-solid fa-check text-success me-2"></i>Categories group your food items on the menu.</p>
                <p><i class="fa-solid fa-check text-success me-2"></i>Use <b>Sort Order</b> to control the display position.</p>
                <p><i class="fa-solid fa-check text-success me-2"></i>Set a category to <b>Inactive</b> to hide it from customers without deleting it.</p>
                <p class="mb-0"><i class="fa-solid fa-check text-success me-2"></i>Categories with food items cannot be deleted.</p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
