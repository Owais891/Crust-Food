<?php
/**
 * CRUST FOOD - Food details (single item) page.
 * ?id=X  -> show that food item, related items from same category.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/inventory_functions.php';

$pdo = db();
sync_food_availability($pdo);

/* ---- Handle "Order Now" POST: add to cart and go to checkout ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'order_now') {
    csrf_verify();
    $orderFoodId = (int)($_POST['food_id'] ?? 0);
    $orderSizeId = (int)($_POST['size_id'] ?? 0);
    $orderQty    = min(99, max(1, (int)($_POST['qty'] ?? 1)));

    if ($orderFoodId > 0) {
        $chk = $pdo->prepare("SELECT f.id FROM food_items f
                              JOIN categories c ON c.id = f.category_id AND c.status = 'active'
                              WHERE f.id = ? AND f.is_active = 1 AND f.is_available = 1");
        $chk->execute([$orderFoodId]);
        if ($chk->fetch()) {
            $sizeStmt = $pdo->prepare('SELECT id FROM food_item_sizes WHERE food_id = ? AND is_available = 1');
            $sizeStmt->execute([$orderFoodId]);
            $availableSizes = $sizeStmt->fetchAll();
            $cartKey = (string)$orderFoodId;
            if ($availableSizes) {
                $validSize = false;
                foreach ($availableSizes as $availableSize) {
                    if ((int)$availableSize['id'] === $orderSizeId) {
                        $validSize = true;
                        break;
                    }
                }
                if (!$validSize) {
                    set_flash('error', 'Choose an available size before ordering.');
                    redirect(BASE_URL . '/customer/food-details.php?id=' . $orderFoodId);
                }
                $cartKey .= ':' . $orderSizeId;
            } elseif ($orderSizeId > 0) {
                set_flash('error', 'That size is not available for this item.');
                redirect(BASE_URL . '/customer/food-details.php?id=' . $orderFoodId);
            }
            if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];
            $_SESSION['cart'][$cartKey] = min(99, ($_SESSION['cart'][$cartKey] ?? 0) + $orderQty);
            set_flash('success', 'Item added. Redirecting to cart...');
            redirect(BASE_URL . '/customer/cart.php');
        }
    }
    set_flash('error', 'Could not add this item to the cart.');
    redirect(BASE_URL . '/customer/menu.php');
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    set_flash('error', 'Invalid food item.');
    redirect(BASE_URL . '/customer/menu.php');
}

$stmt = $pdo->prepare("SELECT f.*, c.name AS cat_name
                       FROM food_items f
                       JOIN categories c ON c.id = f.category_id
                       WHERE f.id = ? AND f.is_active = 1 AND c.status = 'active'");
$stmt->execute([$id]);
$food = $stmt->fetch();

if (!$food) {
    $page_title = 'Item Not Found';
    $active_page = 'menu';
    require __DIR__ . '/header.php';
    ?>
    <div class="container" style="padding:60px 0;">
        <div class="empty-state crust-card" style="padding:60px 20px;">
            <i class="fa-solid fa-circle-exclamation" style="color:var(--crust-danger);"></i>
            <h4>Item not found</h4>
            <p>The item you are looking for may have been removed or is no longer available.</p>
            <a href="<?php echo BASE_URL; ?>/customer/menu.php" class="btn-crust mt-2"><i class="fa-solid fa-arrow-left"></i> Back to Menu</a>
        </div>
    </div>
    <?php
    require __DIR__ . '/footer.php';
    exit;
}
$foodSizes = food_size_options($pdo, $id);
$displayPrice = $foodSizes ? (float)$foodSizes[0]['price'] : (float)$food['price'];

/* ---- Related items (same category, exclude current) ---- */
$stmt = $pdo->prepare("SELECT f.*, c.name AS cat_name
                       FROM food_items f
                       JOIN categories c ON c.id = f.category_id
                       WHERE f.category_id = ? AND f.id <> ? AND f.is_active = 1 AND f.is_available = 1
                       ORDER BY f.is_featured DESC, f.name LIMIT 4");
$stmt->execute([$food['category_id'], $id]);
$related = $stmt->fetchAll();
$relatedSizes = [];
if ($related) {
    $relatedIds = array_map(function ($item) { return (int)$item['id']; }, $related);
    $placeholders = implode(',', array_fill(0, count($relatedIds), '?'));
    $relatedSizeStmt = $pdo->prepare("SELECT food_id, id, size_name, price
                                      FROM food_item_sizes
                                      WHERE is_available = 1 AND food_id IN ($placeholders)
                                      ORDER BY sort_order, id");
    $relatedSizeStmt->execute($relatedIds);
    foreach ($relatedSizeStmt->fetchAll() as $size) {
        $relatedSizes[(int)$size['food_id']][] = $size;
    }
}

$page_title = $food['name'];
$active_page = 'menu';
require __DIR__ . '/header.php';
?>

<!-- Breadcrumb -->
<div class="container" style="padding:18px 0;">
    <nav style="font-size:13px;color:#999;">
        <a href="<?php echo BASE_URL; ?>/customer/index.php" style="color:#999;">Home</a>
        <i class="fa-solid fa-angle-right mx-1" style="font-size:10px;"></i>
        <a href="<?php echo BASE_URL; ?>/customer/menu.php" style="color:#999;">Menu</a>
        <i class="fa-solid fa-angle-right mx-1" style="font-size:10px;"></i>
        <a href="<?php echo BASE_URL; ?>/customer/menu.php?cat=<?php echo (int)$food['category_id']; ?>" style="color:#999;"><?php echo e($food['cat_name']); ?></a>
        <i class="fa-solid fa-angle-right mx-1" style="font-size:10px;"></i>
        <span style="color:#111;font-weight:600;"><?php echo e($food['name']); ?></span>
    </nav>
</div>

<!-- Item details -->
<section style="padding:10px 0 40px;">
    <div class="container">
        <div class="crust-card" style="overflow:hidden;">
            <div class="row g-0">
                <!-- Left: image -->
                <div class="col-lg-6">
                    <div style="background:linear-gradient(135deg,#f5f5f5,#e8e8e8);min-height:380px;display:flex;align-items:center;justify-content:center;position:relative;">
                        <?php if (!empty($food['image'])): ?>
                            <img src="<?php echo UPLOADS_URL.'/food/'.e($food['image']); ?>" alt="<?php echo e($food['name']); ?>" style="width:100%;height:100%;max-height:480px;object-fit:cover;" onerror="this.style.display='none';document.getElementById('fdIcon').style.display='flex';">
                            <div id="fdIcon" style="display:none;align-items:center;justify-content:center;width:100%;height:100%;">
                                <i class="fa-solid fa-burger" style="font-size:120px;color:var(--crust-yellow);"></i>
                            </div>
                        <?php else: ?>
                            <i class="fa-solid fa-burger" style="font-size:120px;color:var(--crust-yellow);"></i>
                        <?php endif; ?>
                        <?php if ($food['is_featured']): ?>
                            <span style="position:absolute;top:18px;left:18px;background:var(--crust-primary);color:#fff;font-size:12px;font-weight:700;padding:5px 14px;border-radius:20px;">
                                <i class="fa-solid fa-star" aria-hidden="true"></i> Featured
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Right: info -->
                <div class="col-lg-6">
                    <div style="padding:32px;">
                        <span style="color:var(--crust-yellow-dark);font-size:12px;text-transform:uppercase;font-weight:700;letter-spacing:1px;"><?php echo e($food['cat_name']); ?></span>
                        <h1 style="font-weight:900;font-size:34px;margin:6px 0 14px;color:#111;"><?php echo e($food['name']); ?></h1>

                        <div class="d-flex gap-3 flex-wrap mb-3" style="font-size:13px;color:#777;">
                            <span><i class="fa-solid fa-clock me-1" style="color:var(--crust-yellow-dark);"></i> <?php echo (int)$food['prep_time']; ?> min prep</span>
                            <span>
                                <i class="fa-solid fa-circle me-1" style="font-size:8px;color:<?php echo $food['is_available'] ? 'var(--crust-success)' : 'var(--crust-danger)'; ?>;vertical-align:middle;"></i>
                                <?php echo $food['is_available'] ? 'Available now' : 'Currently unavailable'; ?>
                            </span>
                        </div>

                        <?php if (!empty($food['description'])): ?>
                            <p style="color:#555;font-size:15px;line-height:1.7;margin-bottom:24px;"><?php echo e($food['description']); ?></p>
                        <?php endif; ?>

                        <?php if ($foodSizes): ?>
                        <div class="mb-3">
                            <label for="food-size" style="font-size:13px;color:#555;font-weight:700;display:block;margin-bottom:6px;">Choose size</label>
                            <select id="food-size" class="form-select" style="max-width:320px;"
                                    onchange="document.getElementById('food-price').textContent=this.options[this.selectedIndex].getAttribute('data-price');document.getElementById('order-size-id').value=this.value;">
                                <?php foreach ($foodSizes as $index => $size): ?>
                                    <option value="<?php echo (int)$size['id']; ?>"
                                            data-price="<?php echo e(money($size['price'])); ?>"
                                            <?php echo $index === 0 ? 'selected' : ''; ?>>
                                        <?php echo e($size['size_name']); ?> · <?php echo e(money($size['price'])); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>

                        <div style="background:var(--crust-light-gray);border-radius:14px;padding:18px 20px;margin-bottom:24px;">
                            <div style="font-size:12px;color:#999;text-transform:uppercase;font-weight:600;">Price</div>
                                <div id="food-price" aria-live="polite" aria-atomic="true" style="font-size:36px;font-weight:900;color:#111;line-height:1.1;"><?php echo money($displayPrice); ?></div>
                        </div>

                        <?php if ($food['is_available']): ?>
                        <!-- Quantity selector + actions -->
                        <div class="d-flex align-items-center gap-3 flex-wrap mb-3">
                            <div>
                                <label style="font-size:13px;color:#777;font-weight:600;display:block;margin-bottom:6px;">Quantity</label>
                                <div class="input-group" style="width:140px;">
                                    <button type="button" class="btn btn-outline-dark" aria-label="Decrease quantity" onclick="var q=document.getElementById('qty');var v=Math.max(1,parseInt(q.value)-1);q.value=v;document.getElementById('qtyDisplay').textContent=v;">
                                        <i class="fa-solid fa-minus"></i>
                                    </button>
                                    <input type="number" id="qty" value="1" min="1" max="99" class="form-control text-center" style="font-weight:700;" readonly>
                                    <button type="button" class="btn btn-outline-dark" aria-label="Increase quantity" onclick="var q=document.getElementById('qty');var v=Math.min(99,parseInt(q.value)+1);q.value=v;document.getElementById('qtyDisplay').textContent=v;">
                                        <i class="fa-solid fa-plus"></i>
                                    </button>
                                </div>
                            </div>
                            <span id="qtyDisplay" style="display:none;">1</span>
                        </div>

                        <div class="d-flex gap-2 flex-wrap">
                            <button type="button" onclick="crustAddToCart(<?php echo (int)$food['id']; ?>, parseInt(document.getElementById('qty').value) || 1,this<?php echo $foodSizes ? ',document.getElementById(\'food-size\').value' : ''; ?>)" class="btn-crust-dark" style="padding:14px 28px;font-size:15px;">
                                <i class="fa-solid fa-cart-plus"></i> Add to Cart
                            </button>
                            <form method="post" action="<?php echo BASE_URL; ?>/customer/food-details.php" style="display:inline;">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="order_now">
                                <input type="hidden" name="food_id" value="<?php echo (int)$food['id']; ?>">
                                <input type="hidden" name="qty" id="qtyInput" value="1">
                                <input type="hidden" name="size_id" id="order-size-id" value="<?php echo $foodSizes ? (int)$foodSizes[0]['id'] : 0; ?>">
                                <button type="submit" class="btn-crust" style="padding:14px 28px;font-size:15px;" onclick="document.getElementById('qtyInput').value=document.getElementById('qty').value;">
                                    <i class="fa-solid fa-bolt"></i> Order Now
                                </button>
                            </form>
                            <a href="<?php echo BASE_URL; ?>/customer/menu.php" class="btn-outline-crust" style="padding:14px 24px;font-size:15px;">Continue Browsing</a>
                        </div>
                        <?php else: ?>
                        <div class="alert alert-warning" style="font-size:14px;">
                            <i class="fa-solid fa-triangle-exclamation me-2"></i> This item is currently unavailable. Please check back later.
                        </div>
                        <a href="<?php echo BASE_URL; ?>/customer/menu.php" class="btn-outline-crust">Back to Menu</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Related items -->
<?php if ($related): ?>
<section style="padding:30px 0;background:var(--crust-light-gray);">
    <div class="container">
        <h3 style="font-weight:800;margin-bottom:20px;">You may also <span style="color:var(--crust-yellow-dark);">like</span></h3>
        <div class="row g-4">
            <?php foreach ($related as $r): ?>
                <div class="col-sm-6 col-lg-3">
                    <div class="food-card" style="background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.06);height:100%;display:flex;flex-direction:column;">
                        <a href="<?php echo BASE_URL; ?>/customer/food-details.php?id=<?php echo (int)$r['id']; ?>" style="text-decoration:none;color:inherit;display:block;">
                            <div style="height:160px;background:linear-gradient(135deg,#f5f5f5,#e8e8e8);display:flex;align-items:center;justify-content:center;overflow:hidden;">
                                <?php if (!empty($r['image'])): ?>
                                    <img src="<?php echo UPLOADS_URL.'/food/'.e($r['image']); ?>" alt="<?php echo e($r['name']); ?>" style="width:100%;height:100%;object-fit:cover;" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                                    <div style="display:none;width:100%;height:100%;align-items:center;justify-content:center;">
                                        <i class="fa-solid fa-burger" style="font-size:48px;color:var(--crust-yellow);"></i>
                                    </div>
                                <?php else: ?>
                                    <i class="fa-solid fa-burger" style="font-size:48px;color:var(--crust-yellow);"></i>
                                <?php endif; ?>
                            </div>
                        </a>
                        <div style="padding:14px;flex:1;display:flex;flex-direction:column;">
                            <a href="<?php echo BASE_URL; ?>/customer/food-details.php?id=<?php echo (int)$r['id']; ?>" style="text-decoration:none;color:#111;">
                                <h6 style="font-weight:700;margin:0 0 6px;font-size:15px;"><?php echo e($r['name']); ?></h6>
                            </a>
                            <div class="d-flex justify-content-between align-items-center mt-auto">
                                <span style="font-weight:800;color:#111;font-size:16px;"><?php echo money($relatedSizes[(int)$r['id']][0]['price'] ?? $r['price']); ?></span>
                                <?php if (!empty($relatedSizes[(int)$r['id']])): ?>
                                    <a href="<?php echo BASE_URL; ?>/customer/food-details.php?id=<?php echo (int)$r['id']; ?>" class="btn-crust" style="padding:6px 12px;font-size:12px;" aria-label="Choose a size for <?php echo e($r['name']); ?>">Size</a>
                                <?php else: ?>
                                    <button type="button" onclick="crustAddToCart(<?php echo (int)$r['id']; ?>,1,this)" class="btn-crust" style="padding:6px 12px;font-size:12px;" aria-label="Add <?php echo e($r['name']); ?> to cart"><i class="fa-solid fa-plus" aria-hidden="true"></i></button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>
