<?php
/**
 * CRUST FOOD - Customer Menu page.
 * Lists all available food items with category filter and search.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = db();

/* ---- Filters from URL ---- */
$catId = isset($_GET['cat']) ? (int)$_GET['cat'] : 0;
$search = trim($_GET['q'] ?? '');

/* ---- Categories for the filter bar ---- */
$categories = $pdo->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();

/* ---- Build the food query ---- */
$sql = "SELECT f.*, c.name AS cat_name
        FROM food_items f
        JOIN categories c ON c.id = f.category_id
        WHERE f.is_available = 1";
$params = [];

if ($catId > 0) {
    $sql .= " AND f.category_id = ?";
    $params[] = $catId;
}
if ($search !== '') {
    $sql .= " AND (f.name LIKE ? OR f.description LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
$sql .= " ORDER BY c.sort_order, f.name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$foods = $stmt->fetchAll();

/* ---- Current category label ---- */
$currentCatName = 'All Items';
if ($catId > 0) {
    foreach ($categories as $c) {
        if ((int)$c['id'] === $catId) { $currentCatName = $c['name']; break; }
    }
}

$page_title = 'Menu';
$active_page = 'menu';
require __DIR__ . '/header.php';
?>

<!-- Page hero -->
<section style="background:linear-gradient(135deg,#111 0%,#292929 100%);color:#fff;padding:40px 0;">
    <div class="container">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h1 style="font-weight:900;font-size:34px;margin:0;">
                    Our <span style="color:var(--crust-highlight);">Menu</span>
                </h1>
                <p style="color:#c5c5c5;margin:6px 0 0;">Browse, search and order your favorites in a few taps.</p>
            </div>
            <form method="GET" action="" class="d-flex" role="search" aria-label="Search menu" style="min-width:280px;max-width:420px;flex:1;">
                <?php if ($catId): ?><input type="hidden" name="cat" value="<?php echo $catId; ?>"><?php endif; ?>
                <div class="input-group">
                    <label class="visually-hidden" for="menu-search">Search food items</label>
                    <span class="input-group-text" style="background:#292929;border:none;color:var(--crust-highlight);" aria-hidden="true"><i class="fa-solid fa-magnifying-glass"></i></span>
                    <input type="search" id="menu-search" name="q" value="<?php echo e($search); ?>" class="form-control" placeholder="Search food items..." style="background:#292929;border:none;color:#fff;" autocomplete="off">
                    <button type="submit" class="btn-crust"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Search</button>
                </div>
            </form>
        </div>
    </div>
</section>

<!-- Category filter pills -->
<section style="padding:24px 0;background:#fff;">
    <div class="container">
        <div class="d-flex flex-wrap gap-2 justify-content-center">
            <a href="<?php echo BASE_URL; ?>/customer/menu.php" class="btn btn-sm <?php echo $catId === 0 ? 'btn-crust' : 'btn-outline-crust'; ?> rounded-pill" style="padding:7px 18px;" <?php echo $catId === 0 ? 'aria-current="page"' : ''; ?>>
                <i class="fa-solid fa-utensils me-1"></i> All Items
            </a>
            <?php foreach ($categories as $c): ?>
                <a href="<?php echo BASE_URL; ?>/customer/menu.php?cat=<?php echo (int)$c['id']; ?>" class="btn btn-sm <?php echo $catId === (int)$c['id'] ? 'btn-crust' : 'btn-outline-crust'; ?> rounded-pill" style="padding:7px 18px;" <?php echo $catId === (int)$c['id'] ? 'aria-current="page"' : ''; ?>>
                    <?php echo e($c['name']); ?>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($search !== ''): ?>
            <p class="text-center mt-3 mb-0" style="color:#777;">
                Showing results for "<strong><?php echo e($search); ?></strong>" in <strong><?php echo e($currentCatName); ?></strong>
                &middot; <a href="<?php echo BASE_URL; ?>/customer/menu.php<?php echo $catId ? '?cat='.$catId : ''; ?>" style="color:var(--crust-yellow-dark);">clear search</a>
            </p>
        <?php endif; ?>
    </div>
</section>

<!-- Food grid -->
<section style="padding:30px 0;background:var(--crust-light-gray);">
    <div class="container">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h2 style="font-weight:800;margin:0;font-size:22px;" aria-live="polite"><?php echo e($currentCatName); ?>
                <span style="color:#999;font-weight:500;font-size:14px;">&middot; <?php echo count($foods); ?> item<?php echo count($foods) !== 1 ? 's' : ''; ?> found</span>
            </h2>
        </div>

        <?php if (!$foods): ?>
            <div class="crust-card">
                <div class="empty-state">
                    <i class="fa-solid fa-utensils"></i>
                    <h5>No items found</h5>
                    <p>Try a different category or search keyword.</p>
                    <a href="<?php echo BASE_URL; ?>/customer/menu.php" class="btn-crust mt-2"><i class="fa-solid fa-rotate-left"></i> Reset Filters</a>
                </div>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($foods as $f): ?>
                    <div class="col-sm-6 col-lg-3">
                        <div class="food-card" style="background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.06);transition:all .2s;height:100%;display:flex;flex-direction:column;">
                            <a href="<?php echo BASE_URL; ?>/customer/food-details.php?id=<?php echo (int)$f['id']; ?>" style="text-decoration:none;color:inherit;display:block;">
                                <div style="height:180px;background:linear-gradient(135deg,#f5f5f5,#e8e8e8);display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden;">
                                    <?php if (!empty($f['image'])): ?>
                                        <img src="<?php echo UPLOADS_URL.'/food/'.e($f['image']); ?>" alt="<?php echo e($f['name']); ?>" style="width:100%;height:100%;object-fit:cover;" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                                        <div style="display:none;width:100%;height:100%;align-items:center;justify-content:center;">
                                            <i class="fa-solid fa-burger" style="font-size:64px;color:var(--crust-yellow);"></i>
                                        </div>
                                    <?php else: ?>
                                        <i class="fa-solid fa-burger" style="font-size:64px;color:var(--crust-yellow);"></i>
                                    <?php endif; ?>
                                    <?php if ($f['is_featured']): ?>
                                        <span style="position:absolute;top:10px;left:10px;background:var(--crust-primary);color:#fff;font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;"><i class="fa-solid fa-star" aria-hidden="true"></i> Featured</span>
                                    <?php endif; ?>
                                </div>
                            </a>
                            <div style="padding:16px;flex:1;display:flex;flex-direction:column;">
                                <small style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;"><?php echo e($f['cat_name']); ?></small>
                                <a href="<?php echo BASE_URL; ?>/customer/food-details.php?id=<?php echo (int)$f['id']; ?>" style="text-decoration:none;color:#111;">
                                    <h5 style="font-weight:700;margin:4px 0;font-size:16px;"><?php echo e($f['name']); ?></h5>
                                </a>
                                <p style="color:#777;font-size:12px;margin-bottom:12px;flex:1;"><?php echo e($f['description']); ?></p>
                                <div class="d-flex justify-content-between align-items-center">
                                    <span style="font-weight:800;color:#111;font-size:18px;"><?php echo money($f['price']); ?></span>
                                    <button type="button" onclick="crustAddToCart(<?php echo (int)$f['id']; ?>,1,this)" class="btn-crust" style="padding:7px 14px;font-size:13px;" aria-label="Add <?php echo e($f['name']); ?> to cart"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add</button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/footer.php'; ?>
