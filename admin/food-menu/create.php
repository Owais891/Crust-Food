<?php
/**
 * CRUST FOOD - Create Food Item
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/inventory_functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'food.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

// Load active categories for select
$catsStmt = $pdo->prepare("SELECT id, name FROM categories WHERE status = 'active' ORDER BY sort_order ASC, name ASC");
$catsStmt->execute();
$categories = $catsStmt->fetchAll();

$errors = [];
$form = [
    'category_id'  => '',
    'name'         => '',
    'description'  => '',
    'price'        => '',
    'prep_time'    => 15,
    'is_available' => 0,
    'is_active'    => 1,
    'is_featured'  => 0,
    'image'        => '',
    'sizes'        => '',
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
        $chk = $pdo->prepare('SELECT 1 FROM categories WHERE id = ? AND status = "active"');
        $chk->execute([$form['category_id']]);
        if (!$chk->fetch()) {
            $errors[] = 'Selected category does not exist or is inactive.';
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

    // ---- Image upload (optional) ----
    if (!$errors && !empty($_FILES['image']['name'])) {
        $up = upload_file('image', 'food');
        if (isset($up['error'])) {
            $errors[] = $up['error'];
        } elseif ($up) {
            $form['image'] = $up['file'];
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO food_items
                                   (category_id, name, description, price, image, prep_time, is_available, is_active, is_featured, created_at, updated_at)
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())');
            $stmt->execute([
                $form['category_id'],
                $form['name'],
                $form['description'] ?: null,
                (float)$form['price'],
                $form['image'] ?: null,
                $form['prep_time'],
                $form['is_available'],
                $form['is_active'],
                $form['is_featured'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            save_food_sizes($pdo, $newId, $sizes);
            sync_food_availability($pdo);
            $pdo->commit();
            log_activity('Create Food Item', 'food-menu', 'Created food item: ' . $form['name'] . ' (ID #' . $newId . ')');
            set_flash('success', 'Food item "' . $form['name'] . '" added successfully.');
            redirect(BASE_URL . '/admin/food-menu/');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Could not save food item. ' . $e->getMessage();
        }
    }
}

$page_title = 'Add Food Item';
$active     = 'food-menu';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-plus me-2 text-warning"></i>Add Food Item</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/food-menu/">Food Menu</a> / Add</p>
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

                <?php if (!$categories): ?>
                    <div class="alert alert-warning">
                        <i class="fa-solid fa-triangle-exclamation me-2"></i>
                        No active categories exist yet. <a href="<?php echo BASE_URL; ?>/admin/categories/create.php">Create a category first</a>.
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/food-menu/create.php"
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
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Food Name <span class="required">*</span></label>
                            <input type="text" name="name" class="form-control"
                                   data-rules="required|max:150"
                                   value="<?php echo e($form['name']); ?>"
                                   placeholder="e.g. Chicken Tikka Pizza">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3"
                                  placeholder="Ingredients or short description..."><?php echo e($form['description']); ?></textarea>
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
                                       value="<?php echo e($form['price']); ?>"
                                       placeholder="0.00">
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Prep Time (minutes)</label>
                            <input type="number" name="prep_time" class="form-control"
                                   min="0" max="999"
                                   value="<?php echo (int)$form['prep_time']; ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Image</label>
                            <input type="file" name="image" class="form-control" accept="image/*">
                        </div>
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
                            <p class="fs-7 text-muted mb-0">Products without recipes are orderable but not stock-tracked. Products with recipes follow ingredient stock.</p>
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
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Save Food Item</button>
                        <a href="<?php echo BASE_URL; ?>/admin/food-menu/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-circle-info me-2 text-warning"></i>Tips</h5></div>
            <div class="card-body fs-7">
                <p><i class="fa-solid fa-check text-success me-2"></i>Use a clear, square image (recommended 600×600).</p>
                <p><i class="fa-solid fa-check text-success me-2"></i>Use <b>Customer menu</b> to list or hide a product.</p>
                <p><i class="fa-solid fa-check text-success me-2"></i>Availability follows recipe ingredient stock.</p>
                <p><i class="fa-solid fa-check text-success me-2"></i>Mark popular dishes as <b>Featured</b> to highlight them.</p>
                <p class="mb-0"><i class="fa-solid fa-check text-success me-2"></i>Prep time helps customers and kitchen staff.</p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
