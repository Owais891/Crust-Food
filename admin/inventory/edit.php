<?php
/**
 * CRUST FOOD - Edit inventory item
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/inventory_functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'inventory.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$idInput = $_GET['id'] ?? '';
$id = is_scalar($idInput) ? filter_var((string)$idInput, FILTER_VALIDATE_INT) : false;
$id = $id === false ? 0 : (int)$id;
$item = find('inventory_items', $id);
if ($id <= 0 || !$item) {
    set_flash('error', 'Inventory item not found.');
    redirect(BASE_URL . '/admin/inventory/?tab=items');
}

$catsStmt = $pdo->query("SELECT id, name FROM inventory_categories ORDER BY name ASC");
$categories = $catsStmt->fetchAll();

$errors = [];
$form = [
    'category_id'  => (int)$item['category_id'],
    'name'         => $item['name'],
    'unit'         => $item['unit'],
    'min_quantity' => (float)$item['min_quantity'],
    'unit_cost'    => $item['unit_cost'],
    'expiry_date'  => $item['expiry_date'] ?? '',
    'status'       => $item['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $categoryInput = $_POST['category_id'] ?? '0';
    $categoryId = is_scalar($categoryInput)
        ? filter_var((string)$categoryInput, FILTER_VALIDATE_INT)
        : false;
    $form['category_id'] = $categoryId === false ? -1 : (int)$categoryId;
    $nameInput = $_POST['name'] ?? '';
    $form['name'] = is_scalar($nameInput) ? trim((string)$nameInput) : '';
    $unitInput = $_POST['unit'] ?? '';
    $form['unit'] = is_string($unitInput) && in_array($unitInput, INVENTORY_UNITS, true)
        ? $unitInput
        : $item['unit'];
    $minQuantityInput = $_POST['min_quantity'] ?? '';
    $form['min_quantity'] = is_scalar($minQuantityInput) ? trim((string)$minQuantityInput) : '';
    $unitCostInput = $_POST['unit_cost'] ?? '';
    $form['unit_cost'] = is_scalar($unitCostInput)
        ? trim((string)$unitCostInput)
        : '';
    $expiryInput = $_POST['expiry_date'] ?? '';
    $form['expiry_date'] = is_scalar($expiryInput)
        ? trim((string)$expiryInput)
        : '';
    $statusInput = $_POST['status'] ?? '';
    $form['status'] = is_string($statusInput) && in_array($statusInput, ['active', 'inactive'], true)
        ? $statusInput
        : $item['status'];

    if ($form['name'] === '') {
        $errors[] = 'Item name is required.';
    } elseif (mb_strlen($form['name']) > 150) {
        $errors[] = 'Name must not exceed 150 characters.';
    }
    if ($form['category_id'] < 0) {
        $errors[] = 'Select a valid category.';
    } elseif ($form['category_id'] > 0) {
        $chk = $pdo->prepare('SELECT 1 FROM inventory_categories WHERE id = ?');
        $chk->execute([$form['category_id']]);
        if (!$chk->fetch()) {
            $errors[] = 'Selected category does not exist.';
        }
    }
    if (!is_string($unitInput) || !in_array($unitInput, INVENTORY_UNITS, true)) {
        $errors[] = 'Select a valid inventory unit.';
    }
    if (!is_scalar($unitCostInput)) {
        $errors[] = 'Unit cost is invalid.';
    }
    if (!is_scalar($expiryInput)) {
        $errors[] = 'Expiry date is invalid.';
    }
    if (!is_string($statusInput) || !in_array($statusInput, ['active', 'inactive'], true)) {
        $errors[] = 'Select a valid inventory status.';
    }
    if (!preg_match('/^\d{1,9}(?:\.\d{1,3})?$/', (string)$form['min_quantity'])) {
        $errors[] = 'Minimum level must be a non-negative number with up to 3 decimal places.';
    } else {
        $form['min_quantity'] = (float)$form['min_quantity'];
    }
    if ($form['unit_cost'] !== ''
        && !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $form['unit_cost'])) {
        $errors[] = 'Unit cost must be a non-negative amount with up to 2 decimal places.';
    }
    if ($form['expiry_date'] !== '') {
        $dateParts = explode('-', $form['expiry_date']);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['expiry_date'])
            || count($dateParts) !== 3
            || !checkdate((int)($dateParts[1] ?? 0), (int)($dateParts[2] ?? 0), (int)($dateParts[0] ?? 0))) {
            $errors[] = 'Expiry date is invalid.';
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $lockStmt = $pdo->prepare('SELECT id, quantity, unit FROM inventory_items WHERE id = ? FOR UPDATE');
            $lockStmt->execute([$id]);
            $currentItem = $lockStmt->fetch();
            if (!$currentItem) {
                $pdo->rollBack();
                set_flash('error', 'Inventory item no longer exists.');
                redirect(BASE_URL . '/admin/inventory/?tab=items');
            }

            if ($form['unit'] !== $currentItem['unit']) {
                $referencesStmt = $pdo->prepare(
                    'SELECT
                        (SELECT COUNT(*) FROM inventory_transactions WHERE item_id = ?) +
                        (SELECT COUNT(*) FROM recipe_ingredients WHERE item_id = ?) +
                        (SELECT COUNT(*) FROM purchase_items WHERE item_id = ?)'
                );
                $referencesStmt->execute([$id, $id, $id]);
                if ((int)$referencesStmt->fetchColumn() > 0 || (float)$currentItem['quantity'] > 0) {
                    $pdo->rollBack();
                    $errors[] = 'Unit cannot be changed while stock, recipe, purchase, or transaction history uses the current unit.';
                }
            }

            if (!$errors) {
                $stmt = $pdo->prepare('UPDATE inventory_items
                                       SET category_id = ?, name = ?, unit = ?, min_quantity = ?,
                                           unit_cost = ?, expiry_date = ?, status = ?, updated_at = NOW()
                                       WHERE id = ?');
                $stmt->execute([
                    $form['category_id'] > 0 ? $form['category_id'] : null,
                    $form['name'],
                    $form['unit'],
                    $form['min_quantity'],
                    $form['unit_cost'] !== '' ? (float)$form['unit_cost'] : 0.00,
                    $form['expiry_date'] !== '' ? $form['expiry_date'] : null,
                    $form['status'],
                    $id,
                ]);
                sync_food_availability($pdo);
                $pdo->commit();
                log_activity('Update Inventory Item', 'inventory', 'Updated item: ' . $form['name'] . ' (ID #' . $id . ')');
                set_flash('success', 'Inventory item updated successfully.');
                redirect(BASE_URL . '/admin/inventory/?tab=items');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Could not update item. ' . $e->getMessage();
        }
    }
}

$page_title = 'Edit Inventory Item';
$active     = 'inventory';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-pen me-2 text-warning"></i>Edit Inventory Item</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/inventory/">Inventory</a> / Edit</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=items" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-box me-2 text-warning"></i>Item Details</h5></div>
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

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/inventory/edit.php?id=<?php echo $id; ?>" data-validate>
                    <?php echo csrf_field(); ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Category</label>
                            <select name="category_id" class="form-select">
                                <option value="0">— No category —</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?php echo (int)$c['id']; ?>"
                                        <?php echo $form['category_id'] === (int)$c['id'] ? 'selected' : ''; ?>>
                                        <?php echo e($c['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Item Name <span class="required">*</span></label>
                            <input type="text" name="name" class="form-control"
                                   data-rules="required|max:150"
                                   value="<?php echo e($form['name']); ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Unit <span class="required">*</span></label>
                            <select name="unit" class="form-select">
                                <?php foreach (INVENTORY_UNITS as $u): ?>
                                    <option value="<?php echo e($u); ?>" <?php echo $form['unit'] === $u ? 'selected' : ''; ?>><?php echo e($u); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Current Quantity</label>
                            <div class="form-control-plaintext fw-600">
                                <?php echo e(rtrim(rtrim(number_format((float)$item['quantity'], 3), '0'), '.')); ?> <?php echo e($item['unit']); ?>
                            </div>
                            <small class="text-muted fs-7">Use Adjust Stock to record quantity changes.</small>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Minimum Level</label>
                            <input type="number" name="min_quantity" class="form-control"
                                   step="0.001" min="0"
                                   value="<?php echo e($form['min_quantity']); ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Unit Cost</label>
                            <div class="input-group">
                                <span class="input-group-text"><?php echo e(setting('currency_symbol', 'Rs ')); ?></span>
                                <input type="number" name="unit_cost" class="form-control"
                                       step="0.01" min="0"
                                       value="<?php echo e($form['unit_cost']); ?>">
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Expiry Date</label>
                            <input type="date" name="expiry_date" class="form-control"
                                   value="<?php echo e($form['expiry_date']); ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="active"   <?php echo $form['status'] === 'active'   ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo $form['status'] === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Update Item</button>
                        <a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=items" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-clock-rotate-left me-2 text-warning"></i>Record Info</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><b>Created:</b><br><?php echo e(fmt_datetime($item['created_at'])); ?></p>
                <p class="mb-2"><b>Last updated:</b><br><?php echo e(fmt_datetime($item['updated_at'])); ?></p>
                <p class="mb-2"><b>Item ID:</b> #<?php echo (int)$item['id']; ?></p>
                <p class="mb-0">
                    <a href="<?php echo BASE_URL; ?>/admin/inventory/adjust.php?id=<?php echo (int)$item['id']; ?>" class="btn-outline-crust w-100 mt-2">
                        <i class="fa-solid fa-sliders"></i> Adjust Stock
                    </a>
                </p>
                <p class="mb-0">
                    <a href="<?php echo BASE_URL; ?>/admin/inventory/history.php?id=<?php echo (int)$item['id']; ?>" class="btn-outline-crust w-100 mt-2">
                        <i class="fa-solid fa-clock-rotate-left"></i> View History
                    </a>
                </p>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php';
