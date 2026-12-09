<?php
/**
 * CRUST FOOD - Customer Cart page.
 *
 * Reads $_SESSION['cart'] = [food_id => qty, ...].
 * Handles its own POST for inc/dec/set/remove (PRG pattern).
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Handle POST: update / remove cart items (PRG)
 +----------------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action  = $_POST['action'] ?? '';
    $foodId  = (int)($_POST['food_id'] ?? 0);
    $qty     = max(0, (int)($_POST['qty'] ?? 0));

    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }

    if ($foodId > 0) {
        if ($action === 'inc') {
            $_SESSION['cart'][$foodId] = ($_SESSION['cart'][$foodId] ?? 0) + 1;
        } elseif ($action === 'dec') {
            $_SESSION['cart'][$foodId] = max(0, ($_SESSION['cart'][$foodId] ?? 0) - 1);
            if ($_SESSION['cart'][$foodId] <= 0) unset($_SESSION['cart'][$foodId]);
        } elseif ($action === 'set') {
            if ($qty <= 0) {
                unset($_SESSION['cart'][$foodId]);
            } else {
                $_SESSION['cart'][$foodId] = min(99, $qty);
            }
        } elseif ($action === 'remove') {
            unset($_SESSION['cart'][$foodId]);
        } elseif ($action === 'clear') {
            $_SESSION['cart'] = [];
        }
    }

    redirect(BASE_URL . '/customer/cart.php');
}

/* ----------------------------------------------------------------
 |  Load cart items + compute totals
 +----------------------------------------------------------------*/
$cartItems = [];
$subtotal  = 0.0;

if (!empty($_SESSION['cart'])) {
    $ids = array_keys($_SESSION['cart']);
    $place = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, name, description, price, image, prep_time
                           FROM food_items WHERE id IN ($place)");
    $stmt->execute(array_map('intval', $ids));
    $rows = $stmt->fetchAll();
    foreach ($rows as $r) {
        $qty = (int)($_SESSION['cart'][$r['id']] ?? 0);
        if ($qty <= 0) continue;
        $lineSub = (float)$r['price'] * $qty;
        $subtotal += $lineSub;
        $cartItems[] = [
            'id'          => (int)$r['id'],
            'name'        => $r['name'],
            'description' => $r['description'],
            'price'       => (float)$r['price'],
            'image'       => $r['image'],
            'prep_time'   => (int)$r['prep_time'],
            'qty'         => $qty,
            'subtotal'    => $lineSub,
        ];
    }
}

$taxPct         = (float)setting('tax_percent', 0);
$deliveryCharge = (float)setting('delivery_charge', 0);
$tax            = round($subtotal * $taxPct / 100, 2);
$total          = $subtotal + $tax + $deliveryCharge;

$page_title = 'Cart';
$active_page = 'cart';
require __DIR__ . '/header.php';
?>

<!-- Page header -->
<section style="background:linear-gradient(135deg,#111 0%,#292929 100%);color:#fff;padding:32px 0;">
    <div class="container">
        <h1 style="font-weight:900;font-size:30px;margin:0;">
            <i class="fa-solid fa-cart-shopping me-2" style="color:var(--crust-highlight);" aria-hidden="true"></i>
            Your <span style="color:var(--crust-highlight);">Cart</span>
        </h1>
        <p style="color:#c5c5c5;margin:6px 0 0;">Review your items and proceed to checkout.</p>
    </div>
</section>

<section style="padding:30px 0;">
    <div class="container">
        <?php if (empty($cartItems)): ?>
            <!-- Empty state -->
            <div class="crust-card">
                <div class="empty-state" style="padding:60px 20px;">
                    <i class="fa-solid fa-basket-shopping"></i>
                    <h4>Your cart is empty</h4>
                    <p>Looks like you haven't added anything yet. Let's fix that!</p>
                    <a href="<?php echo BASE_URL; ?>/customer/menu.php" class="btn-crust mt-3" style="padding:12px 26px;">
                        <i class="fa-solid fa-utensils"></i> Browse Menu
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <!-- Left: cart items -->
                <div class="col-lg-8">
                    <div class="crust-card">
                        <div class="card-header">
                            <h5><i class="fa-solid fa-receipt me-2" style="color:var(--crust-yellow-dark);"></i>Items in cart (<?php echo count($cartItems); ?>)</h5>
                            <form method="post" action="<?php echo BASE_URL; ?>/customer/cart.php" style="display:inline;" onsubmit="return confirm('Remove all items from cart?');">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="clear">
                                <input type="hidden" name="food_id" value="0">
                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i> Clear Cart</button>
                            </form>
                        </div>
                        <div class="card-body p-0">
                            <!-- Desktop table -->
                            <div class="d-none d-md-block table-responsive">
                                <table class="table-crust mb-0" aria-label="Items in your shopping cart">
                                    <thead>
                                        <tr>
                                            <th>Item</th>
                                            <th style="width:160px;">Quantity</th>
                                            <th style="width:120px;text-align:right;">Subtotal</th>
                                            <th style="width:60px;"><span class="visually-hidden">Actions</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($cartItems as $it): ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center gap-3">
                                                        <div style="width:64px;height:64px;border-radius:10px;overflow:hidden;background:linear-gradient(135deg,#f5f5f5,#e8e8e8);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                                            <?php if (!empty($it['image'])): ?>
                                                                <img src="<?php echo UPLOADS_URL.'/food/'.e($it['image']); ?>" alt="<?php echo e($it['name']); ?>" style="width:100%;height:100%;object-fit:cover;" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                                                                <div style="display:none;width:100%;height:100%;align-items:center;justify-content:center;" aria-hidden="true"><i class="fa-solid fa-burger" style="font-size:24px;color:var(--crust-primary);"></i></div>
                                                            <?php else: ?>
                                                                <i class="fa-solid fa-burger" style="font-size:24px;color:var(--crust-primary);" aria-hidden="true"></i>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div>
                                                            <div style="font-weight:700;color:#111;"><?php echo e($it['name']); ?></div>
                                                            <small style="color:#999;"><?php echo money($it['price']); ?> each</small><br>
                                                            <a href="<?php echo BASE_URL; ?>/customer/food-details.php?id=<?php echo $it['id']; ?>" style="font-size:12px;color:var(--crust-yellow-dark);">View details</a>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="d-flex align-items-center gap-1">
                                                        <form method="post" action="<?php echo BASE_URL; ?>/customer/cart.php" style="display:inline;">
                                                            <?php echo csrf_field(); ?>
                                                            <input type="hidden" name="action" value="dec">
                                                            <input type="hidden" name="food_id" value="<?php echo $it['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-dark" style="width:38px;height:38px;padding:0;" aria-label="Decrease quantity of <?php echo e($it['name']); ?>"><i class="fa-solid fa-minus" aria-hidden="true"></i></button>
                                                        </form>
                                                        <span style="display:inline-block;min-width:36px;text-align:center;font-weight:700;font-size:15px;" aria-label="Quantity of <?php echo e($it['name']); ?>" aria-live="polite"><?php echo $it['qty']; ?></span>
                                                        <form method="post" action="<?php echo BASE_URL; ?>/customer/cart.php" style="display:inline;">
                                                            <?php echo csrf_field(); ?>
                                                            <input type="hidden" name="action" value="inc">
                                                            <input type="hidden" name="food_id" value="<?php echo $it['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-dark" style="width:38px;height:38px;padding:0;" aria-label="Increase quantity of <?php echo e($it['name']); ?>"><i class="fa-solid fa-plus" aria-hidden="true"></i></button>
                                                        </form>
                                                    </div>
                                                </td>
                                                <td style="text-align:right;font-weight:700;color:#111;"><?php echo money($it['subtotal']); ?></td>
                                                <td style="text-align:center;">
                                                    <form method="post" action="<?php echo BASE_URL; ?>/customer/cart.php" style="display:inline;" onsubmit="return confirm('Remove this item?');">
                                                        <?php echo csrf_field(); ?>
                                                        <input type="hidden" name="action" value="remove">
                                                        <input type="hidden" name="food_id" value="<?php echo $it['id']; ?>">
                                                        <button type="submit" class="action-btn danger" aria-label="Remove <?php echo e($it['name']); ?> from cart"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Mobile cards -->
                            <div class="d-md-none p-3">
                                <?php foreach ($cartItems as $it): ?>
                                    <div class="d-flex gap-3 mb-3 p-3" style="background:var(--crust-light-gray);border-radius:12px;">
                                        <div style="width:60px;height:60px;border-radius:10px;overflow:hidden;background:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                            <?php if (!empty($it['image'])): ?>
                                                <img src="<?php echo UPLOADS_URL.'/food/'.e($it['image']); ?>" alt="<?php echo e($it['name']); ?>" style="width:100%;height:100%;object-fit:cover;" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                                                <div style="display:none;width:100%;height:100%;align-items:center;justify-content:center;" aria-hidden="true"><i class="fa-solid fa-burger" style="font-size:22px;color:var(--crust-primary);"></i></div>
                                            <?php else: ?>
                                                <i class="fa-solid fa-burger" style="font-size:22px;color:var(--crust-primary);" aria-hidden="true"></i>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div style="font-weight:700;color:#111;"><?php echo e($it['name']); ?></div>
                                            <small style="color:#999;"><?php echo money($it['price']); ?> each</small>
                                            <div style="font-weight:800;color:#111;margin-top:2px;"><?php echo money($it['subtotal']); ?></div>
                                            <div class="d-flex align-items-center gap-1 mt-2">
                                                <form method="post" action="<?php echo BASE_URL; ?>/customer/cart.php" style="display:inline;">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="dec">
                                                    <input type="hidden" name="food_id" value="<?php echo $it['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-dark" style="width:38px;height:38px;padding:0;" aria-label="Decrease quantity of <?php echo e($it['name']); ?>">-</button>
                                                </form>
                                                <span style="min-width:30px;text-align:center;font-weight:700;" aria-label="Quantity of <?php echo e($it['name']); ?>" aria-live="polite"><?php echo $it['qty']; ?></span>
                                                <form method="post" action="<?php echo BASE_URL; ?>/customer/cart.php" style="display:inline;">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="inc">
                                                    <input type="hidden" name="food_id" value="<?php echo $it['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-dark" style="width:38px;height:38px;padding:0;" aria-label="Increase quantity of <?php echo e($it['name']); ?>">+</button>
                                                </form>
                                                <form method="post" action="<?php echo BASE_URL; ?>/customer/cart.php" style="display:inline;margin-left:auto;" onsubmit="return confirm('Remove this item?');">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="action" value="remove">
                                                    <input type="hidden" name="food_id" value="<?php echo $it['id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove <?php echo e($it['name']); ?> from cart"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="mt-3">
                        <a href="<?php echo BASE_URL; ?>/customer/menu.php" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Continue Shopping</a>
                    </div>
                </div>

                <!-- Right: order summary -->
                <div class="col-lg-4">
                    <div class="crust-card" style="position:sticky;top:90px;">
                        <div class="card-header">
                            <h5><i class="fa-solid fa-calculator me-2" style="color:var(--crust-yellow-dark);"></i>Order Summary</h5>
                        </div>
                        <div class="card-body">
                            <div class="d-flex justify-content-between mb-2"><span style="color:#777;">Subtotal</span><span style="font-weight:600;"><?php echo money($subtotal); ?></span></div>
                            <div class="d-flex justify-content-between mb-2"><span style="color:#777;">Tax (<?php echo $taxPct; ?>%)</span><span style="font-weight:600;"><?php echo money($tax); ?></span></div>
                            <div class="d-flex justify-content-between mb-2"><span style="color:#777;">Delivery Charge</span><span style="font-weight:600;"><?php echo money($deliveryCharge); ?></span></div>
                            <hr>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span style="font-weight:700;font-size:16px;">Total</span>
                                <span class="cart-summary-total" style="font-weight:900;font-size:22px;"><?php echo money($total); ?></span>
                            </div>

                            <a href="<?php echo BASE_URL; ?>/customer/checkout.php" class="btn-crust w-100" style="padding:14px;font-size:15px;">
                                Proceed to Checkout <i class="fa-solid fa-arrow-right"></i>
                            </a>
                            <?php if (!is_customer_logged_in()): ?>
                                <p class="text-center mt-2" style="font-size:12px;color:#999;">
                                    <i class="fa-solid fa-circle-info"></i> You'll need to log in to complete your order.
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/footer.php'; ?>
