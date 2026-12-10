<?php
/**
 * CRUST FOOD - Categories list
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'categories.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

// ---- Filters ----
$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');

$where  = [];
$params = [];
if ($search !== '') {
    $where[]  = 'c.name LIKE ?';
    $params[] = '%' . $search . '%';
}
if (in_array($status, ['active', 'inactive'], true)) {
    $where[]  = 'c.status = ?';
    $params[] = $status;
}
$whereSql = $where ? implode(' AND ', $where) : '1=1';

$sql = "SELECT c.*,
               (SELECT COUNT(*) FROM food_items f WHERE f.category_id = c.id) AS food_count
        FROM categories c
        WHERE $whereSql
        ORDER BY c.sort_order ASC, c.name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$categories = $stmt->fetchAll();

$defaultCategoryImages = [
    'burgers'          => 'burger-classic.jpg',
    'pizza'             => 'pizza-cheese.jpg',
    'zinger'            => 'burger-zinger.jpg',
    'fried chicken'     => 'fried-chicken.jpg',
    'fries'             => 'fries.jpg',
    'snacks'            => 'chicken-nuggets.jpg',
    'drinks'            => 'soft-drink.jpg',
    'deals and combos'  => 'meal-combo.jpg',
];

$totalCategories = count_rows('categories');
$activeCount     = count_rows('categories', "status = 'active'");
$inactiveCount   = count_rows('categories', "status = 'inactive'");

$page_title = 'Categories';
$active     = 'categories';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-tags me-2 text-warning"></i>Categories</h2>
        <p class="breadcrumb-mini">Dashboard / Categories</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/categories/create.php" class="btn-crust">
        <i class="fa-solid fa-plus"></i> Add Category
    </a>
</div>

<!-- Stats -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-tags"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $totalCategories; ?></p><p class="stat-label">Total Categories</p></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $activeCount; ?></p><p class="stat-label">Active</p></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-circle-minus"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $inactiveCount; ?></p><p class="stat-label">Inactive</p></div>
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
                       placeholder="e.g. Pizza, Burgers..."
                       value="<?php echo e($search); ?>">
            </div>
            <div class="form-group" style="min-width:180px;">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="">All statuses</option>
                    <option value="active"   <?php echo $status === 'active'   ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo $status === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <div class="form-group d-flex gap-2">
                <button type="submit" class="btn-crust-dark"><i class="fa-solid fa-filter"></i> Filter</button>
                <a href="<?php echo BASE_URL; ?>/admin/categories/" class="btn-outline-crust"><i class="fa-solid fa-rotate-left"></i> Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Categories table -->
<div class="crust-card">
    <div class="card-header">
        <h5><i class="fa-solid fa-list me-2 text-warning"></i>All Categories (<?php echo count($categories); ?>)</h5>
    </div>
    <div class="card-body">
        <?php if (!$categories): ?>
            <div class="empty-state">
                <i class="fa-solid fa-tags"></i>
                <h5>No categories found</h5>
                <p>Start by adding your first food category.</p>
                <a href="<?php echo BASE_URL; ?>/admin/categories/create.php" class="btn-crust mt-2"><i class="fa-solid fa-plus"></i> Add Category</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th style="width:60px;">#</th>
                            <th>Name</th>
                            <th>Description</th>
                            <th>Items</th>
                            <th style="width:120px;">Sort Order</th>
                            <th style="width:120px;">Status</th>
                            <th style="width:140px;" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $i => $cat): ?>
                            <?php
                            $defaultImage = $defaultCategoryImages[mb_strtolower(trim($cat['name']))] ?? '';
                            $imageUrl = !empty($cat['image'])
                                ? UPLOADS_URL . '/categories/' . $cat['image']
                                : ($defaultImage ? ASSETS_URL . '/images/food/' . $defaultImage : '');
                            ?>
                            <tr>
                                <td><?php echo $i + 1; ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <?php if ($imageUrl): ?>
                                            <img src="<?php echo e($imageUrl); ?>"
                                                 class="food-thumb" alt="<?php echo e($cat['name']); ?>"
                                                 onerror="this.style.display='none'">
                                        <?php else: ?>
                                            <div class="food-thumb d-flex align-items-center justify-content-center bg-yellow-soft">
                                                <i class="fa-solid fa-tag"></i>
                                            </div>
                                        <?php endif; ?>
                                        <span class="fw-600"><?php echo e($cat['name']); ?></span>
                                    </div>
                                </td>
                                <td><?php echo e($cat['description'] ?: '-'); ?></td>
                                <td>
                                    <span class="badge-status badge-secondary"><?php echo (int)$cat['food_count']; ?> items</span>
                                </td>
                                <td><?php echo (int)$cat['sort_order']; ?></td>
                                <td>
                                    <?php if ($cat['status'] === 'active'): ?>
                                        <span class="badge-status badge-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-danger">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo BASE_URL; ?>/admin/categories/edit.php?id=<?php echo (int)$cat['id']; ?>"
                                       class="action-btn" title="Edit">
                                        <i class="fa-solid fa-pen"></i>
                                    </a>
                                    <form method="POST" action="<?php echo BASE_URL; ?>/admin/categories/delete.php"
                                          class="d-inline" style="display:inline!important;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int)$cat['id']; ?>">
                                        <button type="submit" class="action-btn danger" title="Delete" data-confirm="Delete this category?">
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
