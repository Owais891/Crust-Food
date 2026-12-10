<?php
/**
 * CRUST FOOD - Food Menu list
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'food.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();
require_once __DIR__ . '/../../includes/inventory_functions.php';
sync_food_availability($pdo);

// ---- Filters ----
$search    = trim($_GET['search'] ?? '');
$catFilter = (int)($_GET['category_id'] ?? 0);
$avail     = trim($_GET['available']  ?? '');
$listingStatus = trim($_GET['active'] ?? '');
$feat      = trim($_GET['featured']   ?? '');

$where  = [];
$params = [];
if ($search !== '') {
    $where[]  = 'f.name LIKE ?';
    $params[] = '%' . $search . '%';
}
if ($catFilter > 0) {
    $where[]  = 'f.category_id = ?';
    $params[] = $catFilter;
}
if ($avail === 'yes') { $where[] = 'f.is_available = 1'; }
if ($avail === 'no')  { $where[] = 'f.is_available = 0'; }
if ($listingStatus === 'yes') { $where[] = 'f.is_active = 1'; }
if ($listingStatus === 'no')  { $where[] = 'f.is_active = 0'; }
if ($feat  === 'yes') { $where[] = 'f.is_featured = 1'; }
if ($feat  === 'no')  { $where[] = 'f.is_featured = 0'; }
$whereSql = $where ? implode(' AND ', $where) : '1=1';

$sql = "SELECT f.*, c.name AS category_name
              , EXISTS (
                  SELECT 1
                  FROM recipes r
                  JOIN recipe_ingredients ri ON ri.recipe_id = r.id
                  WHERE r.food_id = f.id
              ) AS has_recipe
        FROM food_items f
        LEFT JOIN categories c ON c.id = f.category_id
        WHERE $whereSql
        ORDER BY f.is_featured DESC, f.name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();

$defaultFoodImages = [
    1  => 'burger-classic.jpg',
    2  => 'burger-chicken.jpg',
    3  => 'burger-double.jpg',
    4  => 'pizza-cheese.jpg',
    5  => 'pizza-pepperoni.jpg',
    6  => 'pizza-bbq.jpg',
    7  => 'burger-zinger.jpg',
    8  => 'meal-combo.jpg',
    9  => 'fried-chicken.jpg',
    10 => 'fried-chicken-wings.jpg',
    11 => 'fries.jpg',
    12 => 'loaded-fries.jpg',
    13 => 'chicken-nuggets.jpg',
    14 => 'soft-drink.jpg',
    15 => 'water-bottle.jpg',
    16 => 'meal-combo.jpg',
    17 => 'burger-double.jpg',
    18 => 'fried-chicken.jpg',
];
$defaultFoodImagesByCategory = [
    1 => 'burger-classic.jpg',
    2 => 'pizza-cheese.jpg',
    3 => 'burger-zinger.jpg',
    4 => 'fried-chicken.jpg',
    5 => 'fries.jpg',
    6 => 'chicken-nuggets.jpg',
    7 => 'soft-drink.jpg',
    8 => 'meal-combo.jpg',
];

// Category dropdown source (all categories, regardless of status, so admin can see orphan items)
$catsStmt = $pdo->query("SELECT id, name, status FROM categories ORDER BY name ASC");
$allCats  = $catsStmt->fetchAll();

// ---- Stats ----
$totalItems   = count_rows('food_items');
$availableItm = count_rows('food_items', "is_available = 1");
$featuredItm  = count_rows('food_items', "is_featured = 1");
$outOfStock   = count_rows(
    'food_items',
    "is_available = 0 AND EXISTS (
        SELECT 1 FROM recipes r
        JOIN recipe_ingredients ri ON ri.recipe_id = r.id
        WHERE r.food_id = food_items.id
    )"
);

$page_title = 'Food Menu';
$active     = 'food-menu';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-burger me-2 text-warning"></i>Food Menu</h2>
        <p class="breadcrumb-mini">Dashboard / Food Menu</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/food-menu/create.php" class="btn-crust">
        <i class="fa-solid fa-plus"></i> Add Food Item
    </a>
</div>

<!-- Stats -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-burger"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $totalItems; ?></p><p class="stat-label">Total Items</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $availableItm; ?></p><p class="stat-label">Available</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-purple-soft"><i class="fa-solid fa-crown"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $featuredItm; ?></p><p class="stat-label">Featured</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-circle-minus"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $outOfStock; ?></p><p class="stat-label">Out of Stock</p></div>
        </div>
    </div>
</div>

<!-- Filter bar -->
<div class="crust-card mb-4">
    <div class="card-body">
        <form method="GET" class="filter-bar d-flex flex-wrap gap-3 align-items-end">
            <div class="form-group flex-grow-1" style="min-width:220px;">
                <label class="form-label">Search by name</label>
                <input type="text" name="search" class="form-control"
                       placeholder="e.g. Margherita, Zinger..."
                       value="<?php echo e($search); ?>">
            </div>
            <div class="form-group" style="min-width:200px;">
                <label class="form-label">Category</label>
                <select name="category_id" class="form-select">
                    <option value="0">All categories</option>
                    <?php foreach ($allCats as $c): ?>
                        <option value="<?php echo (int)$c['id']; ?>"
                            <?php echo $catFilter === (int)$c['id'] ? 'selected' : ''; ?>>
                            <?php echo e($c['name']); ?>
                            <?php echo $c['status'] === 'inactive' ? ' (inactive)' : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="min-width:150px;">
                <label class="form-label">Available</label>
                <select name="available" class="form-select">
                    <option value="">Any</option>
                    <option value="yes" <?php echo $avail === 'yes' ? 'selected' : ''; ?>>Yes</option>
                    <option value="no"  <?php echo $avail === 'no'  ? 'selected' : ''; ?>>No</option>
                </select>
            </div>
            <div class="form-group" style="min-width:150px;">
                <label class="form-label">Customer menu</label>
                <select name="active" class="form-select">
                    <option value="">Any</option>
                    <option value="yes" <?php echo $listingStatus === 'yes' ? 'selected' : ''; ?>>Listed</option>
                    <option value="no"  <?php echo $listingStatus === 'no'  ? 'selected' : ''; ?>>Hidden</option>
                </select>
            </div>
            <div class="form-group" style="min-width:150px;">
                <label class="form-label">Featured</label>
                <select name="featured" class="form-select">
                    <option value="">Any</option>
                    <option value="yes" <?php echo $feat === 'yes' ? 'selected' : ''; ?>>Yes</option>
                    <option value="no"  <?php echo $feat === 'no'  ? 'selected' : ''; ?>>No</option>
                </select>
            </div>
            <div class="form-group d-flex gap-2">
                <button type="submit" class="btn-crust-dark"><i class="fa-solid fa-filter"></i> Filter</button>
                <a href="<?php echo BASE_URL; ?>/admin/food-menu/" class="btn-outline-crust"><i class="fa-solid fa-rotate-left"></i> Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Food items table -->
<div class="crust-card">
    <div class="card-header">
        <div>
            <h5><i class="fa-solid fa-list me-2 text-warning"></i>All Food Items (<?php echo count($items); ?>)</h5>
            <small class="text-muted">Products without recipes are orderable but not stock-tracked; recipe-backed products follow ingredient stock.</small>
        </div>
    </div>
    <div class="card-body">
        <?php if (!$items): ?>
            <div class="empty-state">
                <i class="fa-solid fa-utensils"></i>
                <h5>No food items found</h5>
                <p>Add your first menu item or adjust filters.</p>
                <a href="<?php echo BASE_URL; ?>/admin/food-menu/create.php" class="btn-crust mt-2"><i class="fa-solid fa-plus"></i> Add Food Item</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th style="width:70px;">Image</th>
                            <th>Name</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Prep</th>
                            <th>Customer menu</th>
                            <th>Available</th>
                            <th>Featured</th>
                            <th class="text-end" style="width:140px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $it): ?>
                            <?php
                            $defaultImage = $defaultFoodImages[(int)$it['id']]
                                ?? $defaultFoodImagesByCategory[(int)$it['category_id']]
                                ?? '';
                            $imageUrl = !empty($it['image'])
                                ? UPLOADS_URL . '/food/' . $it['image']
                                : ($defaultImage ? ASSETS_URL . '/images/food/' . $defaultImage : '');
                            ?>
                            <tr>
                                <td>
                                    <?php if ($imageUrl): ?>
                                        <img src="<?php echo e($imageUrl); ?>"
                                             class="food-thumb" alt="<?php echo e($it['name']); ?>"
                                             onerror="this.style.display='none'">
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="fw-600"><?php echo e($it['name']); ?></span>
                                    <?php if (!empty($it['description'])): ?>
                                        <div class="fs-7 text-muted" style="max-width:380px;">
                                            <?php echo e(mb_strimwidth($it['description'], 0, 80, '…')); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($it['category_name'])): ?>
                                        <span class="badge-status badge-secondary"><?php echo e($it['category_name']); ?></span>
                                    <?php else: ?>
                                        <span class="badge-status badge-danger">No category</span>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-600"><?php echo money($it['price']); ?></td>
                                <td><?php echo (int)$it['prep_time']; ?> min</td>
                                <td>
                                    <?php if ((int)$it['is_active'] === 1): ?>
                                        <span class="badge-status badge-success">Listed</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-secondary">Hidden</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!(int)$it['has_recipe']): ?>
                                        <span class="badge-status badge-warning" title="Orderable, but stock is not tracked until a recipe is configured.">Available · untracked</span>
                                    <?php elseif ((int)$it['is_available'] === 1): ?>
                                        <span class="badge-status badge-success">Available</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-danger">Out of stock</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ((int)$it['is_featured'] === 1): ?>
                                        <span class="badge-status badge-warning"><i class="fa-solid fa-crown"></i> Featured</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-secondary">No</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo BASE_URL; ?>/admin/food-menu/edit.php?id=<?php echo (int)$it['id']; ?>"
                                       class="action-btn" title="Edit">
                                        <i class="fa-solid fa-pen"></i>
                                    </a>
                                    <form method="POST" action="<?php echo BASE_URL; ?>/admin/food-menu/delete.php"
                                          class="d-inline" style="display:inline!important;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int)$it['id']; ?>">
                                        <button type="submit" class="action-btn danger" title="Delete" data-confirm="Delete this food item?">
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
<?php require __DIR__ . '/../../includes/footer.php'; ?>
