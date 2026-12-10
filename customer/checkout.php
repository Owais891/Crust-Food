<?php
/**
 * CRUST FOOD - Customer Checkout page.
 *
 * Validates the cart, builds an order from $_SESSION['cart'], inserts
 * the order + items + status history + delivery row, then clears the
 * cart and redirects to the customer's receipt.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/inventory_functions.php';
require_once __DIR__ . '/../config/constants.php';

$pdo = db();
sync_food_availability($pdo);

/* ---- Guard: empty cart ---- */
if (empty($_SESSION['cart'])) {
    set_flash('error', 'Your cart is empty. Add some items first.');
    redirect(BASE_URL . '/customer/menu.php');
}

/* ---- Guard: must be logged in as customer ---- */
if (!is_customer_logged_in()) {
    set_flash('info', 'Please log in to complete your checkout.');
    redirect(BASE_URL . '/customer/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? (BASE_URL . '/customer/checkout.php')));
}

$customer = current_customer();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && empty($_SESSION['checkout_submit_token'])) {
    $_SESSION['checkout_submit_token'] = bin2hex(random_bytes(32));
}

/* ----------------------------------------------------------------
 |  Load cart items (server-side authoritative pricing)
 +----------------------------------------------------------------*/
function checkout_load_cart(PDO $pdo): array
{
    if (empty($_SESSION['cart'])) return [];
    $items = [];
    $removedUnavailable = false;
    foreach ($_SESSION['cart'] as $cartKey => $storedQty) {
        list($foodId, $sizeId) = parse_cart_key($cartKey);
        $qty = min(99, max(0, (int)$storedQty));
        if ($foodId <= 0 || $qty <= 0) {
            unset($_SESSION['cart'][$cartKey]);
            $removedUnavailable = true;
            continue;
        }
        $stmt = $pdo->prepare("SELECT f.id, f.name, f.price, f.description, c.name AS category_name,
                                      s.size_name, s.price AS size_price
                               FROM food_items f
                               JOIN categories c ON c.id = f.category_id
                               LEFT JOIN food_item_sizes s
                                 ON s.id = ? AND s.food_id = f.id AND s.is_available = 1
                               WHERE f.id = ? AND f.is_active = 1 AND f.is_available = 1 AND c.status = 'active'");
        $stmt->execute([$sizeId ?: null, $foodId]);
        $row = $stmt->fetch();
        if (!$row || ($sizeId > 0 && $row['size_name'] === null)) {
            unset($_SESSION['cart'][$cartKey]);
            $removedUnavailable = true;
            continue;
        }
        if ($sizeId === 0) {
            $sizeCheck = $pdo->prepare('SELECT 1 FROM food_item_sizes WHERE food_id = ? AND is_available = 1 LIMIT 1');
            $sizeCheck->execute([$foodId]);
            if ($sizeCheck->fetch()) {
                unset($_SESSION['cart'][$cartKey]);
                $removedUnavailable = true;
                continue;
            }
        }
        $price = $sizeId > 0 ? (float)$row['size_price'] : (float)$row['price'];
        $notes = [];
        if ($row['size_name'] !== null) $notes[] = 'Size: ' . $row['size_name'];
        if (in_array($row['category_name'], ['Regular Deals', 'Family Deals', 'Student Deals', 'Deals and Combos'], true)) {
            $notes[] = 'Deal contents: ' . $row['description'];
        }
        $items[] = [
            'id'       => (int)$row['id'],
            'name'     => $row['name'],
            'price'    => $price,
            'qty'      => $qty,
            'subtotal' => $price * $qty,
            'notes'    => $notes ? implode(' | ', $notes) : null,
        ];
    }
    if ($removedUnavailable) {
        set_flash('error', 'Unavailable or invalid items were removed from your cart. Please review your order.');
    }
    return $items;
}

function checkout_compute_totals(array $items, string $orderType, float $deliveryFlat): array
{
    $subtotal = 0.0;
    foreach ($items as $it) $subtotal += $it['subtotal'];
    $delivery = $orderType === 'delivery' ? $deliveryFlat : 0.0;
    $total = $subtotal + $delivery;
    return [$subtotal, $delivery, $total];
}

function checkout_post_string(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

$deliveryFlat   = (float)setting('delivery_charge', 0);
$cartItems      = checkout_load_cart($pdo);

if (empty($cartItems)) {
    unset($_SESSION['cart']);
    set_flash('error', 'The items in your cart are no longer available.');
    redirect(BASE_URL . '/customer/menu.php');
}

$checkoutOld = $_SESSION['checkout_old'] ?? [];
unset($_SESSION['checkout_old']);

/* ----------------------------------------------------------------
 |  Handle POST
 +----------------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $submittedToken = $_POST['submission_token'] ?? '';
    if (!isset($_SESSION['checkout_submit_token']) || !is_string($submittedToken)
        || !hash_equals($_SESSION['checkout_submit_token'], $submittedToken)) {
        set_flash('error', 'This checkout was already submitted or has expired. Please review your cart and try again.');
        redirect(BASE_URL . '/customer/cart.php');
    }

    $orderTypeInput = checkout_post_string('order_type');
    $validOrderType = in_array($orderTypeInput, ['dine_in','takeaway','delivery'], true);
    $orderType = $validOrderType ? $orderTypeInput : 'delivery';

    $tableNumber = checkout_post_string('table_number');
    $address     = checkout_post_string('delivery_address');
    $cityOrVillage = checkout_post_string('city_or_village');
    $custName    = checkout_post_string('customer_name');
    $custPhone   = checkout_post_string('customer_phone');
    $instructions= checkout_post_string('special_instructions');
    $payMethodInput = checkout_post_string('payment_method');
    $validPayMethod = in_array($payMethodInput, ['cash','card','bank_transfer','jazzcash','easypaisa'], true);
    $payMethod = $validPayMethod ? $payMethodInput : 'cash';

    /* ---- Validate ---- */
    $errors = [];
    if (!$validOrderType) $errors[] = 'Please select a valid order type.';
    if (!$validPayMethod) $errors[] = 'Please select a valid payment method.';
    if ($custName === '' || strlen($custName) > 150) $errors[] = 'Enter a customer name of no more than 150 characters.';
    if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $custPhone)) $errors[] = 'Enter a valid phone number.';
    if ($orderType === 'delivery' && $address === '') $errors[] = 'Delivery address is required.';
    if ($orderType === 'delivery' && $cityOrVillage === '') $errors[] = 'City or village is required.';
    if ($orderType === 'dine_in' && $tableNumber === '') $errors[] = 'Table number is required for dine-in orders.';

    $tableId = null;
    if ($orderType === 'dine_in' && $tableNumber !== '') {
        $stmt = $pdo->prepare("SELECT id FROM tables WHERE table_number = ? AND status = 'available' LIMIT 1");
        $stmt->execute([$tableNumber]);
        $tableId = $stmt->fetchColumn();
        if ($tableId === false) {
            $tableId = null;
            $errors[] = 'Please select an available table.';
        } else {
            $tableId = (int)$tableId;
        }
    }

    /* ---- Reload cart (could have changed) ---- */
    $cartItems = checkout_load_cart($pdo);
    if (empty($cartItems)) {
        set_flash('error', 'Your cart is empty.');
        redirect(BASE_URL . '/customer/menu.php');
    }

    if ($errors) {
        $_SESSION['checkout_old'] = [
            'order_type' => $orderType,
            'table_number' => $tableNumber,
            'delivery_address' => $address,
            'city_or_village' => $cityOrVillage,
            'customer_name' => $custName,
            'customer_phone' => $custPhone,
            'special_instructions' => $instructions,
            'payment_method' => $payMethod,
        ];
        set_flash('error', implode(' ', $errors));
        redirect(BASE_URL . '/customer/checkout.php');
    }

    /* ---- Compute totals (server-authoritative) ---- */
    [$subtotal, $delivery, $total] = checkout_compute_totals($cartItems, $orderType, $deliveryFlat);
    $fullDeliveryAddress = $orderType === 'delivery' ? $address . ', ' . $cityOrVillage : null;

    $orderNumber = generate_order_number();

    /* ---- Insert in a transaction ---- */
    try {
        $pdo->beginTransaction();

        $insOrder = $pdo->prepare(
            "INSERT INTO orders
                (order_number, customer_id, customer_name, customer_phone,
                 order_type, table_id, delivery_address, delivery_charge,
                 subtotal, discount, discount_type, tax, total,
                 payment_method, payment_status, status, special_instructions,
                 inventory_deducted, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'fixed', 0, ?, ?, 'pending', 'pending', ?, 0, NULL, NOW())"
        );
        $insOrder->execute([
            $orderNumber,
            (int)$customer['id'],
            $custName,
            $custPhone,
            $orderType,
            $tableId,
            $fullDeliveryAddress,
            $delivery,
            $subtotal,
            $total,
            $payMethod,
            $instructions !== '' ? $instructions : null,
        ]);
        $newOrderId = (int)$pdo->lastInsertId();

        /* Insert order items */
        $insItem = $pdo->prepare(
            "INSERT INTO order_items (order_id, food_id, food_name, price, quantity, subtotal, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        foreach ($cartItems as $it) {
            $insItem->execute([
                $newOrderId,
                $it['id'],
                $it['name'],
                $it['price'],
                $it['qty'],
                $it['subtotal'],
                $it['notes'],
            ]);
        }

        /* Initial status history */
        $pdo->prepare(
            "INSERT INTO order_status_history (order_id, status, note, changed_by, created_at)
             VALUES (?, 'pending', 'Order placed by customer', NULL, NOW())"
        )->execute([$newOrderId]);

        /* Delivery row */
        if ($orderType === 'delivery') {
            $pdo->prepare(
                "INSERT INTO deliveries (order_id, address, charge, status, created_at)
                 VALUES (?, ?, ?, 'waiting', NOW())"
            )->execute([$newOrderId, $fullDeliveryAddress, $delivery]);
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Checkout failed: ' . $ex->getMessage());
        $_SESSION['checkout_old'] = [
            'order_type' => $orderType,
            'table_number' => $tableNumber,
            'delivery_address' => $address,
            'city_or_village' => $cityOrVillage,
            'customer_name' => $custName,
            'customer_phone' => $custPhone,
            'special_instructions' => $instructions,
            'payment_method' => $payMethod,
        ];
        set_flash('error', 'Sorry, we could not place your order. Your details are saved; please try again.');
        redirect(BASE_URL . '/customer/checkout.php');
    }

    /* Clear the cart */
    unset($_SESSION['cart']);
    unset($_SESSION['checkout_old']);
    unset($_SESSION['checkout_submit_token']);

    log_activity('Place Order', 'orders', 'Customer placed order ' . $orderNumber . ' (Rs ' . number_format($total, 2) . ')');
    set_flash('success', "Order {$orderNumber} placed successfully! You can track its status anytime.");
    redirect(BASE_URL . '/customer/receipt.php?id=' . $newOrderId);
}

/* ----------------------------------------------------------------
 |  Compute totals for display
 +----------------------------------------------------------------*/
$requestedOrderType = $checkoutOld['order_type'] ?? 'delivery';
$preOrderType = in_array($requestedOrderType, ['dine_in', 'takeaway', 'delivery'], true)
    ? $requestedOrderType
    : 'delivery';
[$subtotal, $delivery, $total] = checkout_compute_totals($cartItems, $preOrderType, $deliveryFlat);

$page_title = 'Checkout';
$active_page = 'cart';
require __DIR__ . '/header.php';
?>

<!-- Page header -->
<section style="background:linear-gradient(135deg,#111 0%,#292929 100%);color:#fff;padding:32px 0;">
    <div class="container">
        <h1 style="font-weight:900;font-size:30px;margin:0;">
            <i class="fa-solid fa-credit-card me-2" style="color:var(--crust-highlight);" aria-hidden="true"></i>
            <span style="color:var(--crust-highlight);">Checkout</span>
        </h1>
        <p style="color:#c5c5c5;margin:6px 0 0;">Just one more step - confirm your details and place the order.</p>
    </div>
</section>

<section style="padding:30px 0;">
    <div class="container">
        <form method="post" action="<?php echo BASE_URL; ?>/customer/checkout.php" data-validate
              data-disable-on-submit data-submitting-label="Placing your order...">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="submission_token" value="<?php echo e($_SESSION['checkout_submit_token']); ?>">
            <div class="row g-4">
                <!-- Left: form -->
                <div class="col-lg-8">
                    <!-- Order type -->
                    <div class="crust-card mb-3">
                        <div class="card-header">
                            <h5><i class="fa-solid fa-truck me-2" style="color:var(--crust-yellow-dark);"></i>Order Type</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <label class="d-flex align-items-center gap-2 p-3" style="border:2px solid var(--crust-border);border-radius:10px;cursor:pointer;transition:all .15s;" id="lbl_delivery">
                                        <input type="radio" name="order_type" value="delivery" id="ot_delivery" <?php echo $preOrderType === 'delivery' ? 'checked' : ''; ?> onchange="checkoutToggle()">
                                        <div>
                                            <i class="fa-solid fa-motorcycle" style="color:var(--crust-yellow-dark);"></i>
                                            <strong>Delivery</strong>
                                            <div><small style="color:#999;">Get it at home (+<?php echo money($deliveryFlat); ?>)</small></div>
                                        </div>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="d-flex align-items-center gap-2 p-3" style="border:2px solid var(--crust-border);border-radius:10px;cursor:pointer;transition:all .15s;" id="lbl_takeaway">
                                        <input type="radio" name="order_type" value="takeaway" id="ot_takeaway" <?php echo $preOrderType === 'takeaway' ? 'checked' : ''; ?> onchange="checkoutToggle()">
                                        <div>
                                            <i class="fa-solid fa-bag-shopping" style="color:var(--crust-yellow-dark);"></i>
                                            <strong>Takeaway</strong>
                                            <div><small style="color:#999;">Pick it up yourself</small></div>
                                        </div>
                                    </label>
                                </div>
                                <div class="col-md-4">
                                    <label class="d-flex align-items-center gap-2 p-3" style="border:2px solid var(--crust-border);border-radius:10px;cursor:pointer;transition:all .15s;" id="lbl_dine_in">
                                        <input type="radio" name="order_type" value="dine_in" id="ot_dine_in" <?php echo $preOrderType === 'dine_in' ? 'checked' : ''; ?> onchange="checkoutToggle()">
                                        <div>
                                            <i class="fa-solid fa-utensils" style="color:var(--crust-yellow-dark);"></i>
                                            <strong>Dine-In</strong>
                                            <div><small style="color:#999;">Eat at our restaurant</small></div>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <!-- Table number (dine_in) -->
                            <div class="mt-3" id="tableField" style="<?php echo $preOrderType === 'dine_in' ? '' : 'display:none;'; ?>">
                                <label class="form-label" for="table_number">Table Number <span class="required" aria-hidden="true">*</span></label>
                                <input type="text" name="table_number" id="table_number" class="form-control" placeholder="e.g. T-01" list="tableList" autocomplete="off" data-rules="required" value="<?php echo e($checkoutOld['table_number'] ?? ''); ?>">
                                <div data-error-for="table_number" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                                <datalist id="tableList">
                                    <?php
                                    $tables = $pdo->query("SELECT table_number, location FROM tables ORDER BY table_number")->fetchAll();
                                    foreach ($tables as $t): ?>
                                        <option value="<?php echo e($t['table_number']); ?>"><?php echo e($t['location']); ?></option>
                                    <?php endforeach; ?>
                                </datalist>
                                <small style="color:#999;">Tip: try one of the suggested table numbers shown when you start typing.</small>
                            </div>

                            <!-- Delivery address -->
                            <div class="mt-3" id="deliveryField" style="<?php echo $preOrderType === 'delivery' ? '' : 'display:none;'; ?>">
                                <label class="form-label" for="delivery_address">Street Address <span class="required" aria-hidden="true">*</span></label>
                                <textarea name="delivery_address" id="delivery_address" class="form-control" rows="2" placeholder="House #, street, and area" data-rules="required"><?php echo e($checkoutOld['delivery_address'] ?? ($customer['address'] ?? '')); ?></textarea>
                                <div data-error-for="delivery_address" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                                <label class="form-label mt-2" for="city_or_village">City or Village <span class="required" aria-hidden="true">*</span></label>
                                <input type="text" name="city_or_village" id="city_or_village" class="form-control" placeholder="Your city or village" data-rules="required" value="<?php echo e($checkoutOld['city_or_village'] ?? ''); ?>">
                                <div data-error-for="city_or_village" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Customer info -->
                    <div class="crust-card mb-3">
                        <div class="card-header">
                            <h5><i class="fa-solid fa-user me-2" style="color:var(--crust-yellow-dark);"></i>Contact Information</h5>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="customer_name">Full Name <span class="required" aria-hidden="true">*</span></label>
                                    <input type="text" id="customer_name" name="customer_name" class="form-control" data-rules="required|max:150" maxlength="150" value="<?php echo e($checkoutOld['customer_name'] ?? ($customer['name'] ?? '')); ?>" autocomplete="name" required>
                                    <div data-error-for="customer_name" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="customer_phone">Phone <span class="required" aria-hidden="true">*</span></label>
                                    <input type="tel" id="customer_phone" name="customer_phone" class="form-control" data-rules="required|phone|max:20" maxlength="20" value="<?php echo e($checkoutOld['customer_phone'] ?? ($customer['phone'] ?? '')); ?>" placeholder="03xx-xxxxxxx" autocomplete="tel" required>
                                    <div data-error-for="customer_phone" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Special instructions + payment -->
                    <div class="crust-card mb-3">
                        <div class="card-header">
                            <h5><i class="fa-solid fa-pen me-2" style="color:var(--crust-yellow-dark);"></i>Instructions & Payment</h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label" for="special_instructions">Special Instructions (optional)</label>
                                <textarea id="special_instructions" name="special_instructions" class="form-control" rows="2" placeholder="e.g. less spicy, no onions, ring the bell, etc."><?php echo e($checkoutOld['special_instructions'] ?? ''); ?></textarea>
                            </div>
                            <label class="form-label" for="payment_method">Payment Method</label>
                            <select id="payment_method" name="payment_method" class="form-select">
                                <option value="cash" <?php echo ($checkoutOld['payment_method'] ?? 'cash') === 'cash' ? 'selected' : ''; ?>>Cash on Delivery / Pickup</option>
                                <option value="card" <?php echo ($checkoutOld['payment_method'] ?? '') === 'card' ? 'selected' : ''; ?>>Debit / Credit Card</option>
                                <option value="bank_transfer" <?php echo ($checkoutOld['payment_method'] ?? '') === 'bank_transfer' ? 'selected' : ''; ?>>Bank Transfer</option>
                                <option value="jazzcash" <?php echo ($checkoutOld['payment_method'] ?? '') === 'jazzcash' ? 'selected' : ''; ?>>JazzCash</option>
                                <option value="easypaisa" <?php echo ($checkoutOld['payment_method'] ?? '') === 'easypaisa' ? 'selected' : ''; ?>>EasyPaisa</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Right: order summary -->
                <div class="col-lg-4">
                    <div class="crust-card" style="position:sticky;top:90px;">
                        <div class="card-header">
                            <h5><i class="fa-solid fa-receipt me-2" style="color:var(--crust-yellow-dark);"></i>Your Order</h5>
                        </div>
                        <div class="card-body">
                            <div style="max-height:280px;overflow-y:auto;margin-bottom:14px;">
                                <?php foreach ($cartItems as $it): ?>
                                    <div class="d-flex justify-content-between mb-2 pb-2 border-bottom">
                                        <div>
                                            <div style="font-weight:600;font-size:13px;color:#111;"><?php echo e($it['name']); ?></div>
                                            <small style="color:#999;"><?php echo $it['qty']; ?> x <?php echo money($it['price']); ?></small>
                                            <?php if ($it['notes']): ?><div style="color:#675e60;font-size:11px;margin-top:3px;"><?php echo e($it['notes']); ?></div><?php endif; ?>
                                        </div>
                                        <div style="font-weight:700;color:#111;"><?php echo money($it['subtotal']); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="d-flex justify-content-between mb-1"><span style="color:#777;">Subtotal</span><span><?php echo money($subtotal); ?></span></div>
                            <div class="d-flex justify-content-between mb-1" id="deliveryRow"><span style="color:#777;">Delivery Charge</span><span><?php echo money($delivery); ?></span></div>
                            <hr>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span style="font-weight:700;font-size:16px;">Total</span>
                                <span id="grandTotal" style="font-weight:900;font-size:22px;color:#111;"><?php echo money($total); ?></span>
                            </div>

                            <button type="submit" class="btn-crust w-100" style="padding:14px;font-size:15px;">
                                <i class="fa-solid fa-check"></i> Place Order
                            </button>
                            <span class="visually-hidden" data-submit-status role="status" aria-live="polite"></span>
                            <a href="<?php echo BASE_URL; ?>/customer/cart.php" class="btn-outline-crust w-100 mt-2" style="padding:10px;font-size:14px;text-align:center;">
                                <i class="fa-solid fa-arrow-left"></i> Back to Cart
                            </a>
                            <p class="text-center mt-2" style="font-size:11px;color:#999;">
                                <i class="fa-solid fa-lock"></i> Your order is secured with CSRF protection.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</section>

<script>
var DELIVERY_FLAT = <?php echo json_encode($deliveryFlat); ?>;
var SUBTOTAL = <?php echo json_encode($subtotal); ?>;
var SYMBOL = <?php echo json_encode(setting('currency_symbol','Rs ')); ?>;

function fmt(n) { return SYMBOL + Number(n).toFixed(0); }

function checkoutToggle() {
    var t = document.querySelector('input[name="order_type"]:checked').value;
    var showTable = t === 'dine_in';
    var showAddr  = t === 'delivery';
    var tableField = document.getElementById('tableField');
    var deliveryField = document.getElementById('deliveryField');
    var tableInput = document.getElementById('table_number');
    var addressInput = document.getElementById('delivery_address');
    var cityInput = document.getElementById('city_or_village');
    tableField.style.display = showTable ? 'block' : 'none';
    deliveryField.style.display = showAddr ? 'block' : 'none';
    tableInput.required = showTable;
    tableInput.setAttribute('data-rules', showTable ? 'required' : '');
    addressInput.required = showAddr;
    addressInput.setAttribute('data-rules', showAddr ? 'required' : '');
    cityInput.required = showAddr;
    cityInput.setAttribute('data-rules', showAddr ? 'required' : '');

    // Highlight selected card
    ['delivery','takeaway','dine_in'].forEach(function(k){
        var lbl = document.getElementById('lbl_'+k);
        if (lbl) lbl.style.borderColor = (t === k) ? 'var(--crust-yellow)' : 'var(--crust-border)';
    });

    // Recompute totals
    var delivery = t === 'delivery' ? DELIVERY_FLAT : 0;
    var total = SUBTOTAL + delivery;
    document.querySelector('#deliveryRow span:last-child').textContent = fmt(delivery);
    document.getElementById('grandTotal').textContent = fmt(total);
}
checkoutToggle();
</script>

<?php require __DIR__ . '/footer.php'; ?>
