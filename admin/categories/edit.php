<?php
/**
 * CRUST FOOD - Edit Category
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'categories.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);

$category = find('categories', $id);
if (!$category) {
    set_flash('error', 'Category not found.');
    redirect(BASE_URL . '/admin/categories/');
}

$errors = [];
$form   = [
    'name'        => $category['name'],
    'description' => $category['description'] ?? '',
    'sort_order'  => (int)$category['sort_order'],
    'status'      => $category['status'],
    'image'       => $category['image'] ?? '',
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
        $chk = $pdo->prepare('SELECT 1 FROM categories WHERE name = ? AND id <> ?');
        $chk->execute([$form['name'], $id]);
        if ($chk->fetch()) {
            $errors[] = 'Another category already uses that name.';
        }
    }

    if ($form['description'] !== '' && mb_strlen($form['description']) > 255) {
        $errors[] = 'Description must not exceed 255 characters.';
    }

    // ---- Image upload (optional, replaces existing) ----
    if (!$errors && !empty($_FILES['image']['name'])) {
        $up = upload_file('image', 'categories');
        if (isset($up['error'])) {
            $errors[] = $up['error'];
        } elseif ($up) {
            // Remove old image file
            if (!empty($category['image'])) {
                $old = ROOT_PATH . '/uploads/categories/' . $category['image'];
                if (is_file($old)) @unlink($old);
            }
            $form['image'] = $up['file'];
        }
    }

    // ---- Remove image checkbox ----
    if (!$errors && isset($_POST['remove_image']) && $form['image']) {
        $old = ROOT_PATH . '/uploads/categories/' . $form['image'];
        if (is_file($old)) @unlink($old);
        $form['image'] = '';
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare('UPDATE categories
                                   SET name = ?, description = ?, image = ?, sort_order = ?, status = ?, updated_at = NOW()
                                   WHERE id = ?');
            $stmt->execute([
                $form['name'],
                $form['description'] ?: null,
                $form['image'] ?: null,
                $form['sort_order'],
                $form['status'],
                $id,
            ]);
            log_activity('Update Category', 'categories', 'Updated category: ' . $form['name'] . ' (ID #' . $id . ')');
            set_flash('success', 'Category updated successfully.');
            redirect(BASE_URL . '/admin/categories/');
        } catch (Throwable $e) {
            $errors[] = 'Could not update category. ' . $e->getMessage();
        }
    }
}

$page_title = 'Edit Category';
$active     = 'categories';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-pen me-2 text-warning"></i>Edit Category</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/categories/">Categories</a> / Edit</p>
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

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/categories/edit.php?id=<?php echo $id; ?>"
                      enctype="multipart/form-data" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="mb-3">
                        <label class="form-label">Category Name <span class="required">*</span></label>
                        <input type="text" name="name" class="form-control"
                               data-rules="required|max:100"
                               value="<?php echo e($form['name']); ?>">
                        <small class="text-muted fs-7">Max 100 characters. Must be unique.</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3"><?php echo e($form['description']); ?></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Sort Order</label>
                            <input type="number" name="sort_order" class="form-control"
                                   min="0" max="9999" value="<?php echo (int)$form['sort_order']; ?>">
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
                        <label class="form-label">Category Image</label>
                        <?php if (!empty($form['image'])): ?>
                            <div class="d-flex align-items-center gap-3 mb-2">
                                <img src="<?php echo e(UPLOADS_URL . '/categories/' . $form['image']); ?>"
                                     class="food-thumb-lg" alt=""
                                     onerror="this.style.display='none'">
                                <div>
                                    <p class="mb-1 fw-600"><?php echo e($form['image']); ?></p>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="remove_image" value="1" id="rmv">
                                        <label class="form-check-label fs-7" for="rmv">Remove current image</label>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                        <input type="file" name="image" class="form-control" accept="image/*">
                        <small class="text-muted fs-7">
                            <?php if (!empty($form['image'])): ?>
                                Upload a new image to replace the current one.
                            <?php else: ?>
                                Optional. Allowed: jpg, jpeg, png, gif, webp. Max 5 MB.
                            <?php endif; ?>
                        </small>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Update Category</button>
                        <a href="<?php echo BASE_URL; ?>/admin/categories/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-clock-rotate-left me-2 text-warning"></i>Record Info</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><b>Created:</b><br><?php echo fmt_datetime($category['created_at']); ?></p>
                <p class="mb-2"><b>Last updated:</b><br><?php echo fmt_datetime($category['updated_at']); ?></p>
                <p class="mb-0"><b>Category ID:</b> #<?php echo (int)$category['id']; ?></p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
