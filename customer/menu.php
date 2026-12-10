<?php
/**
 * CRUST FOOD - Customer menu and deals.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/inventory_functions.php';

$pdo = db();
sync_food_availability($pdo);

/* ---- Filters from URL ---- */
$catId = isset($_GET['cat']) ? (int)$_GET['cat'] : 0;
$search = trim($_GET['q'] ?? '');
$categories = $pdo->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();

$sql = "SELECT f.*, c.name AS cat_name
        FROM food_items f
        JOIN categories c ON c.id = f.category_id
        WHERE f.is_active = 1 AND c.status = 'active'";
$params = [];
if ($catId > 0) {
    $sql .= ' AND f.category_id = ?';
    $params[] = $catId;
}
if ($search !== '') {
    $sql .= ' AND (f.name LIKE ? OR f.description LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
$sql .= ' ORDER BY c.sort_order, f.is_featured DESC, f.name';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$foods = $stmt->fetchAll();

$sizesByFood = [];
if ($foods) {
    $foodIds = array_map(function ($food) { return (int)$food['id']; }, $foods);
    $placeholders = implode(',', array_fill(0, count($foodIds), '?'));
    $sizeStmt = $pdo->prepare("SELECT food_id, id, size_name, price
                               FROM food_item_sizes
                               WHERE is_available = 1 AND food_id IN ($placeholders)
                               ORDER BY sort_order, id");
    $sizeStmt->execute($foodIds);
    foreach ($sizeStmt->fetchAll() as $size) {
        $sizesByFood[(int)$size['food_id']][] = $size;
    }
}

$dealCategoryNames = ['Regular Deals', 'Family Deals', 'Student Deals', 'Deals and Combos'];
$dealGroups = [];
$foodGroups = [];
foreach ($foods as $food) {
    if (in_array($food['cat_name'], $dealCategoryNames, true)) {
        $dealGroups[$food['cat_name']][] = $food;
    } else {
        $foodGroups[$food['cat_name']][] = $food;
    }
}

$currentCatName = 'All menu';
foreach ($categories as $category) {
    if ((int)$category['id'] === $catId) {
        $currentCatName = $category['name'];
        break;
    }
}

$page_title = 'Menu';
$active_page = 'menu';
require __DIR__ . '/header.php';
?>

<section class="menu-hero">
    <div class="container">
        <div class="menu-hero-copy">
            <span class="menu-eyebrow"><i class="fa-solid fa-fire" aria-hidden="true"></i> Made fresh at CRUST HOUSE</span>
            <h1>Good food.<br><span>Good company.</span></h1>
            <p>Explore the menu, find your favourites, and order in a few taps.</p>
        </div>
        <form method="get" action="<?php echo BASE_URL; ?>/customer/menu.php" class="menu-search" role="search">
            <?php if ($catId): ?><input type="hidden" name="cat" value="<?php echo $catId; ?>"><?php endif; ?>
            <label class="visually-hidden" for="menu-search">Search the menu</label>
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input id="menu-search" type="search" name="q" value="<?php echo e($search); ?>" placeholder="Search pizzas, burgers, deals..." autocomplete="off">
            <button type="submit" class="btn-crust">Search</button>
        </form>
    </div>
</section>

<nav class="menu-category-nav" aria-label="Menu categories">
    <div class="container">
        <a class="menu-category-link <?php echo $catId === 0 ? 'is-active' : ''; ?>" href="<?php echo BASE_URL; ?>/customer/menu.php">All items</a>
        <?php foreach ($categories as $category): ?>
            <a class="menu-category-link <?php echo $catId === (int)$category['id'] ? 'is-active' : ''; ?>"
               href="<?php echo BASE_URL; ?>/customer/menu.php?cat=<?php echo (int)$category['id']; ?>">
                <?php echo e($category['name']); ?>
            </a>
        <?php endforeach; ?>
    </div>
</nav>

<?php if ($search !== ''): ?>
    <div class="container menu-search-status" aria-live="polite">
        Results for <strong><?php echo e($search); ?></strong> in <strong><?php echo e($currentCatName); ?></strong>
        <a href="<?php echo BASE_URL; ?>/customer/menu.php<?php echo $catId ? '?cat=' . $catId : ''; ?>">Clear search</a>
    </div>
<?php endif; ?>

<?php if ($dealGroups): ?>
<section id="deals" class="menu-section menu-deals-section">
    <div class="container">
        <div class="menu-section-heading">
            <div>
                <span class="menu-eyebrow menu-eyebrow-dark">A little more for less</span>
                <h2>House <span>deals</span></h2>
                <p>Good food for solo cravings, family tables and student budgets.</p>
            </div>
            <span class="menu-section-count"><?php echo array_sum(array_map('count', $dealGroups)); ?> offers</span>
        </div>

        <?php foreach ($dealGroups as $groupName => $groupFoods): ?>
            <div class="deal-group">
                <h3><?php echo e($groupName); ?></h3>
                <div class="menu-grid menu-deal-grid">
                    <?php foreach ($groupFoods as $food): ?>
                        <?php
                        $foodId = (int)$food['id'];
                        $foodSizes = $sizesByFood[$foodId] ?? [];
                        $shownPrice = $foodSizes ? (float)$foodSizes[0]['price'] : (float)$food['price'];
                        $originalPrice = null;
                        if (preg_match('/Poster original price Rs ([0-9,]+); deal price Rs ([0-9,]+)/', (string)$food['description'], $priceMatch)) {
                            $originalPrice = (float)str_replace(',', '', $priceMatch[1]);
                        }
                        ?>
                        <article class="menu-card menu-deal-card">
                            <a class="menu-card-image" href="<?php echo BASE_URL; ?>/customer/food-details.php?id=<?php echo $foodId; ?>">
                                <?php if ($food['image']): ?>
                                    <img src="<?php echo UPLOADS_URL . '/food/' . e($food['image']); ?>" alt="<?php echo e($food['name']); ?>" loading="lazy" decoding="async" onerror="this.style.display='none';this.nextElementSibling.style.display='grid';">
                                    <span class="menu-image-fallback" aria-hidden="true" style="display:none"><i class="fa-solid fa-utensils"></i></span>
                                <?php else: ?>
                                    <span class="menu-image-fallback" aria-hidden="true"><i class="fa-solid fa-utensils"></i></span>
                                <?php endif; ?>
                                <span class="menu-deal-badge"><i class="fa-solid fa-tag" aria-hidden="true"></i> <?php echo e($groupName); ?></span>
                            </a>
                            <div class="menu-card-body">
                                <a class="menu-card-title" href="<?php echo BASE_URL; ?>/customer/food-details.php?id=<?php echo $foodId; ?>"><?php echo e($food['name']); ?></a>
                                <p class="menu-card-description"><?php echo e($food['description']); ?></p>
                                <?php if ($foodSizes): ?>
                                    <label class="visually-hidden" for="menu-size-<?php echo $foodId; ?>">Choose size for <?php echo e($food['name']); ?></label>
                                    <select class="menu-size-select" id="menu-size-<?php echo $foodId; ?>"
                                            onchange="document.getElementById('menu-price-<?php echo $foodId; ?>').textContent=this.options[this.selectedIndex].getAttribute('data-price-label')">
                                        <?php foreach ($foodSizes as $index => $size): ?>
                                            <option value="<?php echo (int)$size['id']; ?>"
                                                    data-price-label="<?php echo e(money($size['price'])); ?>"
                                                    <?php echo $index === 0 ? 'selected' : ''; ?>>
                                                <?php echo e($size['size_name']); ?> · <?php echo e(money($size['price'])); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                                <div class="menu-card-footer">
                                    <div class="menu-card-prices">
                                        <?php if ($originalPrice !== null): ?><del class="menu-original-price"><?php echo e(money($originalPrice)); ?></del><?php endif; ?>
                                        <strong id="menu-price-<?php echo $foodId; ?>" aria-live="polite" aria-atomic="true"><?php echo money($shownPrice); ?></strong>
                                    </div>
                                    <?php if ((int)$food['is_available'] === 1): ?>
                                    <button type="button" class="btn-crust menu-add-button"
                                            onclick="crustAddToCart(<?php echo $foodId; ?>,1,this<?php echo $foodSizes ? ',document.getElementById(\'menu-size-' . $foodId . '\').value' : ''; ?>)"
                                            aria-label="Add <?php echo e($food['name']); ?> to cart">
                                        <i class="fa-solid fa-plus" aria-hidden="true"></i><span>Add deal</span>
                                    </button>
                                    <?php else: ?>
                                    <button type="button" class="btn-crust menu-add-button is-unavailable" disabled aria-label="<?php echo e($food['name']); ?> is currently unavailable">
                                        <i class="fa-solid fa-ban" aria-hidden="true"></i><span>Unavailable</span>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="menu-section menu-products-section" id="food-menu">
    <div class="container">
        <div class="menu-section-heading">
            <div>
                <span class="menu-eyebrow menu-eyebrow-dark">The CRUST HOUSE menu</span>
                <h2><?php echo e($currentCatName); ?> <span>favourites</span></h2>
                <p>Choose your dish and size, then add it straight to your cart.</p>
            </div>
            <span class="menu-section-count"><?php echo count($foods); ?> items</span>
        </div>

        <?php if (!$foods): ?>
            <div class="menu-empty-state">
                <i class="fa-solid fa-utensils" aria-hidden="true"></i>
                <h3>No matching items</h3>
                <p>Try another category or clear your search.</p>
                <a class="btn-crust" href="<?php echo BASE_URL; ?>/customer/menu.php">Browse all items</a>
            </div>
        <?php elseif (!$foodGroups): ?>
            <p class="menu-filter-note">Showing deals above. Choose a food category to see individual dishes.</p>
        <?php else: ?>
            <?php foreach ($foodGroups as $groupName => $groupFoods): ?>
                <div class="menu-product-group">
                    <div class="menu-group-heading">
                        <h3><?php echo e($groupName); ?></h3>
                        <span><?php echo count($groupFoods); ?> items</span>
                    </div>
                    <div class="menu-grid">
                        <?php foreach ($groupFoods as $food): ?>
                            <?php
                            $foodId = (int)$food['id'];
                            $foodSizes = $sizesByFood[$foodId] ?? [];
                            $shownPrice = $foodSizes ? (float)$foodSizes[0]['price'] : (float)$food['price'];
                            ?>
                            <article class="menu-card">
                                <a class="menu-card-image" href="<?php echo BASE_URL; ?>/customer/food-details.php?id=<?php echo $foodId; ?>">
                                    <?php if ($food['image']): ?>
                                        <img src="<?php echo UPLOADS_URL . '/food/' . e($food['image']); ?>" alt="<?php echo e($food['name']); ?>" loading="lazy" decoding="async" onerror="this.style.display='none';this.nextElementSibling.style.display='grid';">
                                        <span class="menu-image-fallback" aria-hidden="true" style="display:none"><i class="fa-solid fa-utensils"></i></span>
                                    <?php else: ?>
                                        <span class="menu-image-fallback" aria-hidden="true"><i class="fa-solid fa-utensils"></i></span>
                                    <?php endif; ?>
                                    <?php if ($food['is_featured']): ?><span class="menu-featured-badge"><i class="fa-solid fa-star" aria-hidden="true"></i> Popular</span><?php endif; ?>
                                </a>
                                <div class="menu-card-body">
                                    <span class="menu-card-category"><?php echo e($groupName); ?></span>
                                    <a class="menu-card-title" href="<?php echo BASE_URL; ?>/customer/food-details.php?id=<?php echo $foodId; ?>"><?php echo e($food['name']); ?></a>
                                    <p class="menu-card-description"><?php echo e($food['description']); ?></p>
                                    <?php if ($foodSizes): ?>
                                        <label class="visually-hidden" for="menu-size-<?php echo $foodId; ?>">Choose size for <?php echo e($food['name']); ?></label>
                                        <select class="menu-size-select" id="menu-size-<?php echo $foodId; ?>"
                                                onchange="document.getElementById('menu-price-<?php echo $foodId; ?>').textContent=this.options[this.selectedIndex].getAttribute('data-price-label')">
                                            <?php foreach ($foodSizes as $index => $size): ?>
                                                <option value="<?php echo (int)$size['id']; ?>"
                                                        data-price-label="<?php echo e(money($size['price'])); ?>"
                                                        <?php echo $index === 0 ? 'selected' : ''; ?>>
                                                    <?php echo e($size['size_name']); ?> · <?php echo e(money($size['price'])); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php endif; ?>
                                    <div class="menu-card-footer">
                                        <div class="menu-card-prices">
                                            <strong id="menu-price-<?php echo $foodId; ?>" aria-live="polite" aria-atomic="true"><?php echo money($shownPrice); ?></strong>
                                        </div>
                                        <?php if ((int)$food['is_available'] === 1): ?>
                                        <button type="button" class="btn-crust menu-add-button"
                                                onclick="crustAddToCart(<?php echo $foodId; ?>,1,this<?php echo $foodSizes ? ',document.getElementById(\'menu-size-' . $foodId . '\').value' : ''; ?>)"
                                                aria-label="Add <?php echo e($food['name']); ?> to cart">
                                            <i class="fa-solid fa-plus" aria-hidden="true"></i><span>Add</span>
                                        </button>
                                        <?php else: ?>
                                        <button type="button" class="btn-crust menu-add-button is-unavailable" disabled aria-label="<?php echo e($food['name']); ?> is currently unavailable">
                                            <i class="fa-solid fa-ban" aria-hidden="true"></i><span>Unavailable</span>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/footer.php'; ?>
