<?php
/**
 * CRUST FOOD - Edit Food Item
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/inventory_functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'food.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);

$item = find('food_items', $id);
if (!$item) {
    set_flash('error', 'Food item not found.');
    redirect(BASE_URL . '/admin/food-menu/');
}

// Load all categories (active + current category even if inactive) for the select
$catsStmt = $pdo->query("SELECT id, name, status FROM categories ORDER BY sort_order ASC, name ASC");
$categories = $catsStmt->fetchAll();

$errors = [];
$form = [
    'category_id'  => (int)$item['category_id'],
    'name'         => $item['name'],
    'description'  => $item['description'] ?? '',
    'price'        => $item['price'],
    'prep_time'    => (int)$item['prep_time'],
    'is_active'    => (int)$item['is_active'],
    'is_featured'  => (int)$item['is_featured'],
    'image'        => $item['image'] ?? '',
    'sizes'        => implode("\n", array_map(function ($size) {
        return $size['size_name'] . ': ' . number_format((float)$size['price'], 2, '.', '');
    }, food_size_options($pdo, $id))),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $form['category_id']  = (int)($_POST['category_id'] ?? 0);
    $form['name']         = trim($_POST['name'] ?? '');
    $form['description']  = trim($_POST['description'] ?? '');
    $form['price']        = trim($_POST['price'] ?? '');
    $form['prep_time']    = (int)($_POST['prep_time'] ?? 15);
    $form['is_active']    = isset($_POST['is_active']) ? 1 : 0;
    $form['is_featured']  = isset($_POST['is_featured'])  ? 1 : 0;
    $form['sizes']        = trim($_POST['sizes'] ?? '');
    $sizeError = null;
    $sizes = parse_food_sizes($form['sizes'], $sizeError);
    if ($sizeError) $errors[] = $sizeError;

    // ---- Validation ----
    if ($form['name'] === '') {
        $errors[] = 'Food name is required.';
    } elseif (mb_strlen($form['name']) > 150) {
        $errors[] = 'Name must not exceed 150 characters.';
    }

    if ($form['category_id'] <= 0) {
        $errors[] = 'Please select a category.';
    } else {
        $chk = $pdo->prepare('SELECT 1 FROM categories WHERE id = ?');
        $chk->execute([$form['category_id']]);
        if (!$chk->fetch()) {
            $errors[] = 'Selected category does not exist.';
        }
    }

    if ($form['price'] === '') {
        $errors[] = 'Price is required.';
    } elseif (!is_numeric($form['price']) || (float)$form['price'] < 0) {
        $errors[] = 'Price must be a non-negative number.';
    }

    if ($form['prep_time'] < 0 || $form['prep_time'] > 999) {
        $errors[] = 'Preparation time must be between 0 and 999 minutes.';
    }

    // ---- Image upload (optional, replaces existing) ----
    if (!$errors && !empty($_FILES['image']['name'])) {
        $up = upload_file('image', 'food');
        if (isset($up['error'])) {
            $errors[] = $up['error'];
        } elseif ($up) {
            if (!empty($item['image']) && !is_bundled_food_image($item['image'])) {
                $old = ROOT_PATH . '/uploads/food/' . $item['image'];
                if (is_file($old)) @unlink($old);
            }
            $form['image'] = $up['file'];
        }
    }

    // ---- Remove image checkbox ----
    if (!$errors && isset($_POST['remove_image']) && $form['image']) {
        $old = ROOT_PATH . '/uploads/food/' . $form['image'];
        if (!is_bundled_food_image($form['image']) && is_file($old)) @unlink($old);
        $form['image'] = '';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('UPDATE food_items
                                   SET category_id = ?, name = ?, description = ?, price = ?, image = ?,
                                       prep_time = ?, is_active = ?, is_featured = ?, updated_at = NOW()
                                   WHERE id = ?');
            $stmt->execute([
                $form['category_id'],
                $form['name'],
                $form['description'] ?: null,
                (float)$form['price'],
                $form['image'] ?: null,
                $form['prep_time'],
                $form['is_active'],
                $form['is_featured'],
                $id,
            ]);
            save_food_sizes($pdo, $id, $sizes);
            sync_food_availability($pdo);
            $pdo->commit();
            log_activity('Update Food Item', 'food-menu', 'Updated food item: ' . $form['name'] . ' (ID #' . $id . ')');
            set_flash('success', 'Food item updated successfully.');
            redirect(BASE_URL . '/admin/food-menu/');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Could not update food item. ' . $e->getMessage();
        }
    }
}

$page_title = 'Edit Food Item';
$active     = 'food-menu';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-pen me-2 text-warning"></i>Edit Food Item</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/food-menu/">Food Menu</a> / Edit</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/food-menu/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-burger me-2 text-warning"></i>Food Item Details</h5></div>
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

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/food-menu/edit.php?id=<?php echo $id; ?>"
                      enctype="multipart/form-data" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Category <span class="required">*</span></label>
                            <select name="category_id" class="form-select" data-rules="required">
                                <option value="">— Select category —</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?php echo (int)$c['id']; ?>"
                                        <?php echo $form['category_id'] === (int)$c['id'] ? 'selected' : ''; ?>>
                                        <?php echo e($c['name']); ?>
                                        <?php echo $c['status'] === 'inactive' ? ' (inactive)' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Food Name <span class="required">*</span></label>
                            <input type="text" name="name" class="form-control"
                                   data-rules="required|max:150"
                                   value="<?php echo e($form['name']); ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3"><?php echo e($form['description']); ?></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="food-sizes">Sizes and prices</label>
                        <textarea id="food-sizes" name="sizes" class="form-control" rows="4"
                                  placeholder="Small: 500&#10;Large: 700"><?php echo e($form['sizes']); ?></textarea>
                        <small class="text-muted">Optional: one option per line as <code>Size: price</code>. Leave blank for a single price.</small>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Price <span class="required">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text"><?php echo e(setting('currency_symbol', 'Rs ')); ?></span>
                                <input type="number" name="price" class="form-control"
                                       data-rules="required|number"
                                       step="0.01" min="0"
                                       value="<?php echo e($form['price']); ?>">
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Prep Time (minutes)</label>
                            <input type="number" name="prep_time" class="form-control"
                                   min="0" max="999" value="<?php echo (int)$form['prep_time']; ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Image</label>
                            <input type="file" name="image" class="form-control" accept="image/*">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Current Image</label>
                        <?php if (!empty($form['image'])): ?>
                            <div class="d-flex align-items-center gap-3">
                                <img src="<?php echo e(UPLOADS_URL . '/food/' . $form['image']); ?>"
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
                        <?php else: ?>
                            <div class="food-thumb-lg d-flex align-items-center justify-content-center bg-yellow-soft">
                                <i class="fa-solid fa-utensils fs-3"></i>
                            </div>
                            <small class="text-muted fs-7 d-block mt-1">No image set. Upload one below.</small>
                        <?php endif; ?>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label d-block">Customer menu</label>
                            <label class="switch">
                                <input type="checkbox" name="is_active" value="1" <?php echo $form['is_active'] ? 'checked' : ''; ?>>
                                <span class="slider"></span>
                            </label>
                            <span class="ms-2 fs-7 text-muted">List this product for customers.</span>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label d-block">Availability</label>
                            <p class="fs-7 text-muted mb-0">Managed automatically from recipe ingredient stock. Items without a recipe or with zero-stock ingredients are unavailable.</p>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label d-block">Featured</label>
                            <label class="switch">
                                <input type="checkbox" name="is_featured" value="1" <?php echo $form['is_featured'] ? 'checked' : ''; ?>>
                                <span class="slider"></span>
                            </label>
                            <span class="ms-2 fs-7 text-muted">Show on customer homepage.</span>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Update Food Item</button>
                        <a href="<?php echo BASE_URL; ?>/admin/food-menu/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-clock-rotate-left me-2 text-warning"></i>Record Info</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><b>Created:</b><br><?php echo fmt_datetime($item['created_at']); ?></p>
                <p class="mb-2"><b>Last updated:</b><br><?php echo fmt_datetime($item['updated_at']); ?></p>
                <p class="mb-0"><b>Item ID:</b> #<?php echo (int)$item['id']; ?></p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
