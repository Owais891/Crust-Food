<?php
/**
 * CRUST FOOD - Inventory dashboard (Items / Categories / Recipes / Movements).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'inventory.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Stat cards
 +----------------------------------------------------------------*/
$totalItems   = count_rows('inventory_items');
$totalValue   = (float)$pdo->query("SELECT COALESCE(SUM(quantity * unit_cost), 0) FROM inventory_items")->fetchColumn();
$lowStockCnt  = (int)$pdo->query("SELECT COUNT(*) FROM inventory_items WHERE quantity > 0 AND quantity <= min_quantity")->fetchColumn();
$outStockCnt  = (int)$pdo->query("SELECT COUNT(*) FROM inventory_items WHERE quantity <= 0")->fetchColumn();

/* ----------------------------------------------------------------
 |  Filter inputs (Items tab)
 +----------------------------------------------------------------*/
$searchInput = $_GET['search'] ?? '';
$search = is_scalar($searchInput) ? trim((string)$searchInput) : '';
$categoryInput = $_GET['category_id'] ?? '0';
$categoryValue = is_scalar($categoryInput)
    ? filter_var((string)$categoryInput, FILTER_VALIDATE_INT)
    : false;
$catFilter = $categoryValue === false ? 0 : (int)$categoryValue;
$stockInput = $_GET['stock'] ?? '';
$stockF = is_scalar($stockInput) ? trim((string)$stockInput) : '';
$tabInput = $_GET['tab'] ?? 'items';
$tab = is_scalar($tabInput) ? trim((string)$tabInput) : 'items';
if (!in_array($tab, ['items', 'categories', 'recipes', 'movements'], true)) {
    $tab = 'items';
}

/* ----------------------------------------------------------------
 |  Items tab data
 +----------------------------------------------------------------*/
$where  = [];
$params = [];
if ($search !== '') {
    $searchTerms = [$search];
    if (mb_strlen($search) > 3 && preg_match('/s$/i', $search)) {
        $searchTerms[] = mb_substr($search, 0, mb_strlen($search) - 1);
    }

    $searchConditions = [];
    foreach ($searchTerms as $searchTerm) {
        $searchPattern = '%' . $searchTerm . '%';
        $searchConditions[] = 'i.name LIKE ?';
        $params[] = $searchPattern;
    }
    foreach ($searchTerms as $searchTerm) {
        $searchConditions[] = 'EXISTS (
            SELECT 1
            FROM recipe_ingredients ri
            JOIN recipes r ON r.id = ri.recipe_id
            JOIN food_items f ON f.id = r.food_id
            WHERE ri.item_id = i.id AND f.name LIKE ?
        )';
        $params[] = '%' . $searchTerm . '%';
    }
    $where[] = '(' . implode(' OR ', $searchConditions) . ')';
}
if ($catFilter > 0) {
    $where[]  = 'i.category_id = ?';
    $params[] = $catFilter;
}
if ($stockF === 'low') {
    $where[] = 'i.quantity > 0 AND i.quantity <= i.min_quantity';
} elseif ($stockF === 'out') {
    $where[] = 'i.quantity <= 0';
} elseif ($stockF === 'expiring') {
    $where[] = 'i.expiry_date IS NOT NULL AND i.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)';
}
$whereSql = $where ? implode(' AND ', $where) : '1=1';

$sql = "SELECT i.*, c.name AS category_name
        FROM inventory_items i
        LEFT JOIN inventory_categories c ON c.id = i.category_id
        WHERE $whereSql
        ORDER BY i.name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();

/* Categories for filter dropdown */
$allCats = $pdo->query("SELECT id, name FROM inventory_categories ORDER BY name ASC")->fetchAll();

/* ----------------------------------------------------------------
 |  Categories tab data
 +----------------------------------------------------------------*/
$catRows = $pdo->query(
    "SELECT c.*,
            (SELECT COUNT(*) FROM inventory_items i WHERE i.category_id = c.id) AS item_count
     FROM inventory_categories c
     ORDER BY c.name ASC"
)->fetchAll();

/* ----------------------------------------------------------------
 |  Recipes tab data
 +----------------------------------------------------------------*/
$recipeRows = $pdo->query(
    "SELECT r.id AS recipe_id, r.yield, r.updated_at,
            f.id AS food_id, f.name AS food_name, f.image AS food_image,
            (SELECT COUNT(*) FROM recipe_ingredients ri WHERE ri.recipe_id = r.id) AS ingredient_count
     FROM recipes r
     JOIN food_items f ON f.id = r.food_id
     ORDER BY f.name ASC"
)->fetchAll();

/* Food items without recipes (for "Add Recipe" select) */
$noRecipeFoods = $pdo->query(
    "SELECT f.id, f.name
     FROM food_items f
     LEFT JOIN recipes r ON r.food_id = f.id
     WHERE r.id IS NULL
     ORDER BY f.name ASC"
)->fetchAll();

/* ----------------------------------------------------------------
 |  Stock movements tab data
 +----------------------------------------------------------------*/
$mTypeInput = $_GET['mtype'] ?? '';
$mType = is_scalar($mTypeInput) ? trim((string)$mTypeInput) : '';
$mWhere  = [];
$mParams = [];
if (in_array($mType, ['purchase', 'usage', 'damage', 'adjustment'], true)) {
    $mWhere[]  = 't.type = ?';
    $mParams[] = $mType;
}
$mWhereSql = $mWhere ? implode(' AND ', $mWhere) : '1=1';

$mSql = "SELECT t.*, i.name AS item_name, i.unit AS item_unit, u.name AS user_name
         FROM inventory_transactions t
         JOIN inventory_items i ON i.id = t.item_id
         LEFT JOIN users u ON u.id = t.created_by
         WHERE $mWhereSql
         ORDER BY t.created_at DESC, t.id DESC
         LIMIT 300";
$mStmt = $pdo->prepare($mSql);
$mStmt->execute($mParams);
$movements = $mStmt->fetchAll();

$txnLabels = [
    'purchase'   => 'Purchase',
    'usage'      => 'Usage',
    'damage'     => 'Damage',
    'adjustment' => 'Adjustment',
];

$page_title = 'Inventory';
$active     = 'inventory';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-boxes-stacked me-2 text-warning"></i>Inventory</h2>
        <p class="breadcrumb-mini">Dashboard / Inventory</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo BASE_URL; ?>/admin/inventory/categories_create.php" class="btn-outline-crust">
            <i class="fa-solid fa-folder-plus"></i> Add Category
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/inventory/create.php" class="btn-crust">
            <i class="fa-solid fa-plus"></i> Add Item
        </a>
    </div>
</div>

<!-- Stats -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-boxes-stacked"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $totalItems; ?></p><p class="stat-label">Total Items</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-coins"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($totalValue); ?></p><p class="stat-label">Total Stock Value</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $lowStockCnt; ?></p><p class="stat-label">Low Stock</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-dark-soft"><i class="fa-solid fa-circle-xmark"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $outStockCnt; ?></p><p class="stat-label">Out of Stock</p></div>
        </div>
    </div>
</div>

<!-- Tabs -->
<div class="crust-tabs">
    <a href="?tab=items"        class="<?php echo $tab === 'items' ? 'active' : ''; ?>">Items</a>
    <a href="?tab=categories"   class="<?php echo $tab === 'categories' ? 'active' : ''; ?>">Categories</a>
    <a href="?tab=recipes"      class="<?php echo $tab === 'recipes' ? 'active' : ''; ?>">Recipes</a>
    <a href="?tab=movements"    class="<?php echo $tab === 'movements' ? 'active' : ''; ?>">Stock Movements</a>
</div>

<?php if ($tab === 'items'): ?>
    <!-- ============== ITEMS TAB ============== -->
    <div class="crust-card mb-4">
        <div class="card-body">
            <form method="GET" class="filter-bar d-flex flex-wrap gap-3 align-items-end">
                <input type="hidden" name="tab" value="items">
                <div class="form-group flex-grow-1" style="min-width:220px;">
                    <label class="form-label" for="inventory-search">Search</label>
                    <div class="search-autocomplete">
                        <input type="text" id="inventory-search" name="search" class="form-control"
                               placeholder="Inventory item or menu food..." value="<?php echo e($search); ?>"
                               autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false"
                               aria-controls="inventory-search-suggestions">
                        <div id="inventory-search-suggestions" class="search-suggestions" role="listbox" hidden></div>
                    </div>
                    <small class="text-muted">Searching a menu food also shows its recipe ingredients.</small>
                </div>
                <div class="form-group" style="min-width:200px;">
                    <label class="form-label">Category</label>
                    <select name="category_id" class="form-select">
                        <option value="0">All categories</option>
                        <?php foreach ($allCats as $c): ?>
                            <option value="<?php echo (int)$c['id']; ?>"
                                <?php echo $catFilter === (int)$c['id'] ? 'selected' : ''; ?>>
                                <?php echo e($c['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="min-width:160px;">
                    <label class="form-label">Stock</label>
                    <select name="stock" class="form-select">
                        <option value="">All</option>
                        <option value="low"      <?php echo $stockF === 'low' ? 'selected' : ''; ?>>Low stock</option>
                        <option value="out"      <?php echo $stockF === 'out' ? 'selected' : ''; ?>>Out of stock</option>
                        <option value="expiring" <?php echo $stockF === 'expiring' ? 'selected' : ''; ?>>Expiring (7d)</option>
                    </select>
                </div>
                <div class="form-group d-flex gap-2">
                    <button type="submit" class="btn-crust-dark"><i class="fa-solid fa-filter"></i> Filter</button>
                    <a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=items" class="btn-outline-crust"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <script>
    (function() {
        const input = document.getElementById('inventory-search');
        const suggestionList = document.getElementById('inventory-search-suggestions');
        const suggestUrl = <?php echo json_encode(BASE_URL . '/api/inventory/suggest.php'); ?>;
        let debounceTimer = null;
        let requestId = 0;
        let suggestions = [];
        let activeIndex = -1;

        function closeSuggestions() {
            suggestionList.hidden = true;
            suggestionList.replaceChildren();
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            suggestions = [];
            activeIndex = -1;
        }

        function selectSuggestion(name) {
            input.value = name;
            closeSuggestions();
        }

        function renderSuggestions(names) {
            closeSuggestions();
            if (!names.length) return;

            suggestions = names;
            names.forEach(function(name, index) {
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'search-suggestion';
                option.id = 'inventory-search-option-' + index;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                option.textContent = name;
                option.addEventListener('mousedown', function(event) {
                    event.preventDefault();
                });
                option.addEventListener('click', function() {
                    selectSuggestion(name);
                });
                suggestionList.appendChild(option);
            });

            suggestionList.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        input.addEventListener('input', function() {
            const query = input.value.trim();
            const currentRequestId = ++requestId;
            window.clearTimeout(debounceTimer);
            closeSuggestions();
            if (!query) return;

            debounceTimer = window.setTimeout(async function() {
                try {
                    const response = await fetch(suggestUrl + '?q=' + encodeURIComponent(query), {
                        credentials: 'same-origin'
                    });
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    const data = await response.json();
                    if (currentRequestId !== requestId) return;
                    if (!data.success || !Array.isArray(data.names)) {
                        throw new Error('Invalid inventory suggestions response.');
                    }
                    renderSuggestions(data.names);
                } catch (err) {
                    if (currentRequestId === requestId) {
                        console.warn('Inventory search suggestions failed:', err);
                    }
                }
            }, 200);
        });

        input.addEventListener('keydown', function(event) {
            if (!suggestions.length) return;

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const direction = event.key === 'ArrowDown' ? 1 : -1;
                activeIndex = activeIndex === -1
                    ? (direction === 1 ? 0 : suggestions.length - 1)
                    : (activeIndex + direction + suggestions.length) % suggestions.length;
                suggestionList.querySelectorAll('[role="option"]').forEach(function(option, index) {
                    const isActive = index === activeIndex;
                    option.setAttribute('aria-selected', isActive ? 'true' : 'false');
                    if (isActive) input.setAttribute('aria-activedescendant', option.id);
                });
            } else if (event.key === 'Enter' && activeIndex >= 0) {
                event.preventDefault();
                selectSuggestion(suggestions[activeIndex]);
            } else if (event.key === 'Escape') {
                closeSuggestions();
            }
        });

        document.addEventListener('click', function(event) {
            if (!suggestionList.contains(event.target) && event.target !== input) {
                closeSuggestions();
            }
        });
    })();
    </script>

    <div class="crust-card">
        <div class="card-header">
            <h5><i class="fa-solid fa-list me-2 text-warning"></i>Inventory Items (<?php echo count($items); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if (!$items): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-boxes-stacked"></i>
                    <h5>No items found</h5>
                    <p>Add your first inventory item or adjust filters.</p>
                    <a href="<?php echo BASE_URL; ?>/admin/inventory/create.php" class="btn-crust mt-2"><i class="fa-solid fa-plus"></i> Add Item</a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table-crust">
                        <thead>
                            <tr>
                                <th>Item</th>
                                <th>Category</th>
                                <th>Quantity</th>
                                <th>Min Level</th>
                                <th>Unit Cost</th>
                                <th>Total Value</th>
                                <th>Status</th>
                                <th>Expiry</th>
                                <th class="text-end" style="width:170px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $it):
                                $qty   = (float)$it['quantity'];
                                $min   = (float)$it['min_quantity'];
                                $value = $qty * (float)$it['unit_cost'];
                                if ($qty <= 0) {
                                    $statusLabel = 'Out of stock';
                                    $statusClass = 'badge-danger';
                                    $rowClass    = 'low-stock';
                                } elseif ($qty <= $min) {
                                    $statusLabel = 'Low stock';
                                    $statusClass = 'badge-warning';
                                    $rowClass    = 'low-stock';
                                } else {
                                    $statusLabel = 'Available';
                                    $statusClass = 'badge-success';
                                    $rowClass    = '';
                                }
                            ?>
                                <tr class="<?php echo $rowClass; ?>">
                                    <td>
                                        <span class="fw-600"><?php echo e($it['name']); ?></span>
                                        <div class="fs-7 text-muted"><?php echo e($it['unit']); ?>
                                            <?php if ($it['status'] === 'inactive'): ?>
                                                <span class="badge-status badge-secondary ms-1">inactive</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td><?php echo e($it['category_name'] ?: '—'); ?></td>
                                    <td class="fw-600"><?php echo e(rtrim(rtrim(number_format($qty, 3), '0'), '.')); ?> <?php echo e($it['unit']); ?></td>
                                    <td><?php echo e(rtrim(rtrim(number_format($min, 3), '0'), '.')); ?> <?php echo e($it['unit']); ?></td>
                                    <td><?php echo money($it['unit_cost']); ?></td>
                                    <td class="fw-600"><?php echo money($value); ?></td>
                                    <td><span class="badge-status <?php echo $statusClass; ?>"><?php echo e($statusLabel); ?></span></td>
                                    <td><?php echo $it['expiry_date'] ? e(fmt_date($it['expiry_date'])) : '—'; ?></td>
                                    <td class="text-end">
                                        <a href="<?php echo BASE_URL; ?>/admin/inventory/edit.php?id=<?php echo (int)$it['id']; ?>"
                                           class="action-btn" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                        <a href="<?php echo BASE_URL; ?>/admin/inventory/adjust.php?id=<?php echo (int)$it['id']; ?>"
                                           class="action-btn" title="Adjust stock"><i class="fa-solid fa-sliders"></i></a>
                                        <a href="<?php echo BASE_URL; ?>/admin/inventory/history.php?id=<?php echo (int)$it['id']; ?>"
                                           class="action-btn" title="History"><i class="fa-solid fa-clock-rotate-left"></i></a>
                                        <form method="POST" action="<?php echo BASE_URL; ?>/admin/inventory/delete.php"
                                              class="d-inline" style="display:inline!important;">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="id" value="<?php echo (int)$it['id']; ?>">
                                            <button type="submit" class="action-btn danger" title="Delete" data-confirm="Delete this inventory item?">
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

<?php elseif ($tab === 'categories'): ?>
    <!-- ============== CATEGORIES TAB ============== -->
    <div class="crust-card">
        <div class="card-header">
            <h5><i class="fa-solid fa-folder-tree me-2 text-warning"></i>Inventory Categories (<?php echo count($catRows); ?>)</h5>
            <a href="<?php echo BASE_URL; ?>/admin/inventory/categories_create.php" class="btn-crust btn-sm">
                <i class="fa-solid fa-plus"></i> Add Category
            </a>
        </div>
        <div class="card-body">
            <?php if (!$catRows): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-folder-tree"></i>
                    <h5>No categories yet</h5>
                    <p>Group your inventory items by category.</p>
                    <a href="<?php echo BASE_URL; ?>/admin/inventory/categories_create.php" class="btn-crust mt-2"><i class="fa-solid fa-plus"></i> Add Category</a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table-crust">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Description</th>
                                <th>Items</th>
                                <th>Created</th>
                                <th class="text-end" style="width:140px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($catRows as $c): ?>
                                <tr>
                                    <td class="fw-600"><?php echo e($c['name']); ?></td>
                                    <td><?php echo e($c['description'] ?: '—'); ?></td>
                                    <td><span class="badge-status badge-secondary"><?php echo (int)$c['item_count']; ?> items</span></td>
                                    <td><?php echo e(fmt_date($c['created_at'])); ?></td>
                                    <td class="text-end">
                                        <a href="<?php echo BASE_URL; ?>/admin/inventory/categories_edit.php?id=<?php echo (int)$c['id']; ?>"
                                           class="action-btn" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                        <form method="POST" action="<?php echo BASE_URL; ?>/admin/inventory/categories_delete.php"
                                              class="d-inline" style="display:inline!important;">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                            <button type="submit" class="action-btn danger" title="Delete" data-confirm="Delete this inventory category?">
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

<?php elseif ($tab === 'recipes'): ?>
    <!-- ============== RECIPES TAB ============== -->
    <div class="crust-card mb-4">
        <div class="card-header">
            <h5><i class="fa-solid fa-book-open me-2 text-warning"></i>Add Recipe</h5>
        </div>
        <div class="card-body">
            <?php if ($noRecipeFoods): ?>
                <form method="GET" action="<?php echo BASE_URL; ?>/admin/inventory/recipes.php" class="d-flex gap-2 align-items-end">
                    <div class="form-group flex-grow-1">
                        <label class="form-label">Select a food item</label>
                        <select name="food_id" class="form-select" required>
                            <option value="">— Choose a food item —</option>
                            <?php foreach ($noRecipeFoods as $f): ?>
                                <option value="<?php echo (int)$f['id']; ?>"><?php echo e($f['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn-crust"><i class="fa-solid fa-plus"></i> Create / Manage Recipe</button>
                </form>
            <?php else: ?>
                <p class="mb-0 text-muted"><i class="fa-solid fa-circle-check text-success me-2"></i>All food items already have a recipe.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="crust-card">
        <div class="card-header">
            <h5><i class="fa-solid fa-list me-2 text-warning"></i>Recipes (<?php echo count($recipeRows); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if (!$recipeRows): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-book-open"></i>
                    <h5>No recipes yet</h5>
                    <p>Create recipes for menu foods to track their ingredients. Stock is deducted when an order moves to Preparing.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table-crust">
                        <thead>
                            <tr>
                                <th>Food Item</th>
                                <th>Ingredients</th>
                                <th>Yield</th>
                                <th>Updated</th>
                                <th class="text-end" style="width:120px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recipeRows as $r): ?>
                                <tr>
                                    <td class="fw-600"><?php echo e($r['food_name']); ?></td>
                                    <td><span class="badge-status badge-primary"><?php echo (int)$r['ingredient_count']; ?> ingredient(s)</span></td>
                                    <td><?php echo e(rtrim(rtrim(number_format((float)$r['yield'], 3), '0'), '.')); ?></td>
                                    <td><?php echo e(fmt_date($r['updated_at'])); ?></td>
                                    <td class="text-end">
                                        <a href="<?php echo BASE_URL; ?>/admin/inventory/recipes.php?food_id=<?php echo (int)$r['food_id']; ?>"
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

<?php elseif ($tab === 'movements'): ?>
    <!-- ============== MOVEMENTS TAB ============== -->
    <div class="crust-card mb-4">
        <div class="card-body">
            <form method="GET" class="filter-bar d-flex flex-wrap gap-3 align-items-end">
                <input type="hidden" name="tab" value="movements">
                <div class="form-group" style="min-width:200px;">
                    <label class="form-label">Type</label>
                    <select name="mtype" class="form-select">
                        <option value="">All types</option>
                        <?php foreach ($txnLabels as $k => $v): ?>
                            <option value="<?php echo e($k); ?>" <?php echo $mType === $k ? 'selected' : ''; ?>><?php echo e($v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group d-flex gap-2">
                    <button type="submit" class="btn-crust-dark"><i class="fa-solid fa-filter"></i> Filter</button>
                    <a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=movements" class="btn-outline-crust"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="crust-card">
        <div class="card-header">
            <h5><i class="fa-solid fa-arrow-right-arrow-left me-2 text-warning"></i>Stock Movements (<?php echo count($movements); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if (!$movements): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-arrow-right-arrow-left"></i>
                    <h5>No stock movements</h5>
                    <p>Stock transactions will appear here as you adjust items, receive purchases, or complete orders.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table-crust">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Item</th>
                                <th>Type</th>
                                <th>Quantity</th>
                                <th>Reference</th>
                                <th>Note</th>
                                <th>By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($movements as $m):
                                $movementQuantity = (float)$m['quantity'];
                                $sign = $m['type'] === 'adjustment'
                                    ? ($movementQuantity < 0 ? '-' : '+')
                                    : ($m['type'] === 'purchase' ? '+' : '-');
                            ?>
                                <tr>
                                    <td><?php echo e(fmt_datetime($m['created_at'])); ?></td>
                                    <td class="fw-600"><?php echo e($m['item_name']); ?></td>
                                    <td><span class="txn-<?php echo e($m['type']); ?>"><?php echo e($txnLabels[$m['type']] ?? $m['type']); ?></span></td>
                                    <td class="txn-<?php echo e($m['type']); ?>"><?php echo e($sign . rtrim(rtrim(number_format(abs($movementQuantity), 3), '0'), '.')); ?> <?php echo e($m['item_unit']); ?></td>
                                    <td><?php echo e($m['reference'] ?: '—'); ?></td>
                                    <td><?php echo e($m['note'] ?: '—'); ?></td>
                                    <td><?php echo e($m['user_name'] ?: '—'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php';
