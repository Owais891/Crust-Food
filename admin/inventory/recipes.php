<?php
/**
 * CRUST FOOD - Manage recipe ingredients for a food item.
 *
 * URL: recipes.php?food_id=X
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/inventory_functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'inventory.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$foodIdInput = $_GET['food_id'] ?? '0';
$foodIdValue = is_scalar($foodIdInput) ? filter_var((string)$foodIdInput, FILTER_VALIDATE_INT) : false;
$foodId = $foodIdValue === false ? 0 : (int)$foodIdValue;

/* ----------------------------------------------------------------
 |  If no food_id, show a picker.
 +----------------------------------------------------------------*/
if ($foodId <= 0) {
    $foods = $pdo->query(
        "SELECT f.id, f.name,
                (SELECT COUNT(*) FROM recipes r WHERE r.food_id = f.id) AS has_recipe
         FROM food_items f
         ORDER BY f.name ASC"
    )->fetchAll();

    $page_title = 'Recipes';
    $active     = 'inventory';
    require __DIR__ . '/../../includes/header.php';
    ?>
    <div class="page-header">
        <div>
            <h2><i class="fa-solid fa-book-open me-2 text-warning"></i>Manage Recipe</h2>
            <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=recipes">Inventory / Recipes</a> / Select</p>
        </div>
        <a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=recipes" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
    </div>

    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-utensils me-2 text-warning"></i>Select a Food Item</h5></div>
        <div class="card-body">
            <?php if (!$foods): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-utensils"></i>
                    <h5>No food items</h5>
                    <p>Add food items first to manage their recipes.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table-crust">
                        <thead>
                            <tr>
                                <th>Food Item</th>
                                <th>Status</th>
                                <th class="text-end" style="width:140px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($foods as $f): ?>
                                <tr>
                                    <td class="fw-600"><?php echo e($f['name']); ?></td>
                                    <td>
                                        <?php if ((int)$f['has_recipe'] > 0): ?>
                                            <span class="badge-status badge-success">Has recipe</span>
                                        <?php else: ?>
                                            <span class="badge-status badge-secondary">No recipe</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="<?php echo BASE_URL; ?>/admin/inventory/recipes.php?food_id=<?php echo (int)$f['id']; ?>"
                                           class="btn-outline-crust btn-sm"><i class="fa-solid fa-pen"></i> Manage</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
    require __DIR__ . '/../../includes/footer.php';
    return;
}

/* ----------------------------------------------------------------
 |  Validate food item
 +----------------------------------------------------------------*/
$foodStmt = $pdo->prepare('SELECT id, name FROM food_items WHERE id = ?');
$foodStmt->execute([$foodId]);
$food = $foodStmt->fetch();
if (!$food) {
    set_flash('error', 'Food item not found.');
    redirect(BASE_URL . '/admin/inventory/?tab=recipes');
}

/* ----------------------------------------------------------------
 |  Ensure recipe row exists, fetch it.
 +----------------------------------------------------------------*/
$recipeStmt = $pdo->prepare('SELECT * FROM recipes WHERE food_id = ?');
$recipeStmt->execute([$foodId]);
$recipe = $recipeStmt->fetch();

/* ----------------------------------------------------------------
 |  Handle POST actions
 +----------------------------------------------------------------*/
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $action = $_POST['action'] ?? '';

    if ($action === 'add_ingredient') {
        $itemIdInput = $_POST['item_id'] ?? '';
        $itemIdValue = is_scalar($itemIdInput)
            ? filter_var((string)$itemIdInput, FILTER_VALIDATE_INT)
            : false;
        $itemId = $itemIdValue === false ? 0 : (int)$itemIdValue;
        $qtyInput = $_POST['quantity'] ?? '';
        $qtyValue = is_scalar($qtyInput) ? trim((string)$qtyInput) : '';
        $qtyValid = preg_match('/^\d{1,9}(?:\.\d{1,3})?$/', $qtyValue) === 1;
        $qty = $qtyValid ? (float)$qtyValue : 0.0;
        $unit   = '';

        if ($itemId <= 0) {
            $errors[] = 'Please select an inventory item.';
        } else {
            $chk = $pdo->prepare("SELECT unit FROM inventory_items WHERE id = ? AND status = 'active'");
            $chk->execute([$itemId]);
            $unit = $chk->fetchColumn();
            if ($unit === false) {
                $errors[] = 'Selected inventory item does not exist or is inactive.';
            }
        }
        if (!$qtyValid || $qty <= 0) {
            $errors[] = 'Quantity must be greater than zero with up to 3 decimal places.';
        }
        if (!$errors) {
            try {
                $pdo->beginTransaction();

                $lockItemStmt = $pdo->prepare(
                    "SELECT unit FROM inventory_items WHERE id = ? AND status = 'active' FOR UPDATE"
                );
                $lockItemStmt->execute([$itemId]);
                $lockedUnit = $lockItemStmt->fetchColumn();
                if ($lockedUnit === false) {
                    throw new RuntimeException('Selected inventory item no longer exists or is inactive.');
                }
                $unit = $lockedUnit;

                // Create recipe row if missing
                if (!$recipe) {
                    $pdo->prepare('INSERT INTO recipes (food_id, yield, created_at, updated_at) VALUES (?, 1.000, NOW(), NOW())')
                        ->execute([$foodId]);
                    $recipeId = (int)$pdo->lastInsertId();
                    $recipe = ['id' => $recipeId, 'food_id' => $foodId, 'yield' => 1.000];
                } else {
                    $recipeId = (int)$recipe['id'];
                }

                // Upsert ingredient (unique on recipe_id+item_id)
                $upsert = $pdo->prepare(
                    "INSERT INTO recipe_ingredients (recipe_id, item_id, quantity, unit)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE quantity = VALUES(quantity), unit = VALUES(unit)"
                );
                $upsert->execute([$recipeId, $itemId, $qty, $unit]);

                sync_food_availability($pdo);
                $pdo->commit();

                $ingStmt = $pdo->prepare('SELECT name FROM inventory_items WHERE id = ?');
                $ingStmt->execute([$itemId]);
                $ingName = $ingStmt->fetchColumn() ?: ('#' . $itemId);

                log_activity('Add Recipe Ingredient', 'inventory', 'Added ingredient "' . $ingName . '" (' . $qty . ' ' . $unit . ') to recipe for "' . $food['name'] . '"');
                set_flash('success', 'Ingredient added to recipe.');
                redirect(BASE_URL . '/admin/inventory/recipes.php?food_id=' . $foodId);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Could not add ingredient. ' . $e->getMessage();
            }
        }
    } elseif ($action === 'save_yield') {
        $yieldInput = $_POST['yield'] ?? '';
        $yieldValue = is_scalar($yieldInput) ? trim((string)$yieldInput) : '';
        if (!preg_match('/^\d{1,7}(?:\.\d{1,3})?$/', $yieldValue)
            || (float)$yieldValue <= 0) {
            $errors[] = 'Yield must be greater than zero with up to 3 decimal places.';
        } else {
            $yield = (float)$yieldValue;
        }
        if (!$errors) {
            try {
                $pdo->beginTransaction();
                if (!$recipe) {
                    $pdo->prepare('INSERT INTO recipes (food_id, yield, created_at, updated_at) VALUES (?, ?, NOW(), NOW())')
                        ->execute([$foodId, $yield]);
                } else {
                    $pdo->prepare('UPDATE recipes SET yield = ?, updated_at = NOW() WHERE id = ?')
                        ->execute([$yield, $recipe['id']]);
                }
                sync_food_availability($pdo);
                $pdo->commit();
                log_activity('Update Recipe Yield', 'inventory', 'Set yield=' . $yield . ' for recipe "' . $food['name'] . '"');
                set_flash('success', 'Recipe yield updated.');
                redirect(BASE_URL . '/admin/inventory/recipes.php?food_id=' . $foodId);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Could not save yield. ' . $e->getMessage();
            }
        }
    }
}

/* ----------------------------------------------------------------
 |  Fetch ingredients list
 +----------------------------------------------------------------*/
if ($recipe) {
    $ingStmt = $pdo->prepare(
        "SELECT ri.id, ri.quantity, ri.unit, ii.name AS item_name,
                ii.quantity AS stock, ii.unit AS stock_unit
         FROM recipe_ingredients ri
         JOIN inventory_items ii ON ii.id = ri.item_id
         WHERE ri.recipe_id = ?
         ORDER BY ii.name ASC"
    );
    $ingStmt->execute([$recipe['id']]);
    $ingredients = $ingStmt->fetchAll();
} else {
    $ingredients = [];
}

/* Inventory items for the add-ingredient select */
$itemsForSelect = $pdo->query("SELECT id, name, unit FROM inventory_items WHERE status = 'active' ORDER BY name ASC")->fetchAll();

$page_title = 'Recipe: ' . $food['name'];
$active     = 'inventory';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-book-open me-2 text-warning"></i>Recipe: <?php echo e($food['name']); ?></h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=recipes">Inventory / Recipes</a> / <?php echo e($food['name']); ?></p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=recipes" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <?php foreach ($errors as $err): ?>
                <li><?php echo e($err); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <!-- Ingredients list -->
        <div class="crust-card mb-3">
            <div class="card-header">
                <h5><i class="fa-solid fa-list me-2 text-warning"></i>Ingredients (<?php echo count($ingredients); ?>)</h5>
            </div>
            <div class="card-body">
                <?php if (!$ingredients): ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-basket-shopping"></i>
                        <h5>No ingredients yet</h5>
                        <p>Add ingredients below. Their stock will be deducted when an order for "<?php echo e($food['name']); ?>" moves to Preparing.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table-crust">
                            <thead>
                                <tr>
                                    <th>Inventory Item</th>
                                    <th>Quantity in Batch</th>
                                    <th>Current Stock</th>
                                    <th class="text-end" style="width:80px;">Remove</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($ingredients as $ing): ?>
                                    <tr>
                                        <td class="fw-600"><?php echo e($ing['item_name']); ?></td>
                                        <td><?php echo e(rtrim(rtrim(number_format((float)$ing['quantity'], 3), '0'), '.')); ?> <?php echo e($ing['unit']); ?> <small class="text-muted">per batch</small></td>
                                        <td>
                                            <?php
                                                $stockNum = rtrim(rtrim(number_format((float)$ing['stock'], 3), '0'), '.');
                                                $lowClass = ((float)$ing['stock'] <= 0) ? 'text-danger' : '';
                                            ?>
                                            <span class="<?php echo e($lowClass); ?>"><?php echo e($stockNum); ?> <?php echo e($ing['stock_unit']); ?></span>
                                        </td>
                                        <td class="text-end">
                                            <form method="POST" action="<?php echo BASE_URL; ?>/admin/inventory/recipes_remove.php"
                                                  class="d-inline" style="display:inline!important;"
                                                  onsubmit="return confirm('Remove this ingredient?');">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="recipe_ingredient_id" value="<?php echo (int)$ing['id']; ?>">
                                                <input type="hidden" name="food_id" value="<?php echo $foodId; ?>">
                                                <button type="submit" class="action-btn danger" title="Remove">
                                                    <i class="fa-solid fa-xmark"></i>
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

        <!-- Add ingredient -->
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-plus me-2 text-warning"></i>Add Ingredient</h5></div>
            <div class="card-body">
                <form method="POST" action="<?php echo BASE_URL; ?>/admin/inventory/recipes.php?food_id=<?php echo $foodId; ?>" data-validate>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add_ingredient">

                    <div class="row g-2 align-items-end">
                        <div class="col-md-6">
                            <label class="form-label">Inventory Item <span class="required">*</span></label>
                            <select name="item_id" class="form-select" data-rules="required">
                                <option value="">— Select item —</option>
                                <?php foreach ($itemsForSelect as $it): ?>
                                    <option value="<?php echo (int)$it['id']; ?>"><?php echo e($it['name']); ?> (<?php echo e($it['unit']); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Quantity used in one recipe batch <span class="required">*</span></label>
                            <input type="number" name="quantity" class="form-control"
                                   step="0.001" min="0.001"
                                   value="" placeholder="0.000" data-rules="required">
                        </div>
                    </div>
                    <small class="text-muted">The inventory item’s unit is used automatically.</small>

                    <div class="mt-3">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-plus"></i> Add to Recipe</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <!-- Yield -->
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-scale-balanced me-2 text-warning"></i>Recipe Yield</h5></div>
            <div class="card-body">
                <form method="POST" action="<?php echo BASE_URL; ?>/admin/inventory/recipes.php?food_id=<?php echo $foodId; ?>">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="save_yield">
                    <label class="form-label">Yield (servings per recipe)</label>
                    <input type="number" name="yield" class="form-control"
                           step="0.001" min="0.001"
                           value="<?php echo e($recipe ? rtrim(rtrim(number_format((float)$recipe['yield'], 3), '0'), '.') : '1'); ?>">
                    <small class="text-muted fs-7">Deducted stock = batch ingredient quantity ÷ yield × ordered servings.</small>
                    <div class="mt-3">
                        <button type="submit" class="btn-crust-dark w-100"><i class="fa-solid fa-save"></i> Save Yield</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-circle-info me-2 text-warning"></i>How recipes work</h5></div>
            <div class="card-body fs-7">
                <p><i class="fa-solid fa-check text-success me-2"></i>Each ingredient's stock is automatically deducted when an order for this food item moves to <b>Preparing</b>.</p>
                <p><i class="fa-solid fa-check text-success me-2"></i>Quantity is per single serving (multiplied by the number of servings ordered).</p>
                <p class="mb-0"><i class="fa-solid fa-check text-success me-2"></i>If stock is insufficient, the order cannot move to Preparing until restocked.</p>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
