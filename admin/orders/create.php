<?php
/**
 * CRUST FOOD - Create new order (POS-style).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/inventory_functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'orders.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();
sync_food_availability($pdo);
sync_expired_dine_in_tables($pdo);

/* ----------------------------------------------------------------
 |  Handle POST
 +----------------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $submissionKey = trim($_POST['submission_key'] ?? '');
    $expectedSubmissionKey = $_SESSION['order_submission_key'] ?? '';
    if ($submissionKey === ''
        || $expectedSubmissionKey === ''
        || !hash_equals($expectedSubmissionKey, $submissionKey)) {
        set_flash('error', 'This order was already submitted or the form has expired. Reload before trying again.');
        redirect(BASE_URL . '/admin/orders/create.php');
    }

    $order_type   = $_POST['order_type'] ?? 'dine_in';
    $table_id     = $_POST['table_id'] ?? null;
    $customerId   = (int)($_POST['customer_id'] ?? 0);
    $customerName = trim($_POST['customer_name'] ?? '');
    $customerPh   = trim($_POST['customer_phone'] ?? '');
    $address      = trim($_POST['delivery_address'] ?? '');
    $instructions = trim($_POST['special_instructions'] ?? '');
    $payMethod    = $_POST['payment_method'] ?? 'cash';
    $paymentReference = trim($_POST['payment_reference'] ?? '');
    $discountType = $_POST['discount_type'] ?? 'fixed';
    $discountInput = $_POST['discount'] ?? '0';
    $foodIds      = $_POST['food_id'] ?? [];
    $sizeIds      = $_POST['size_id'] ?? [];
    $qtys         = $_POST['quantity'] ?? [];
    $notes        = $_POST['item_notes'] ?? [];

    // Validate order type
    if (!array_key_exists($order_type, ORDER_TYPE_LABELS)) {
        $order_type = 'dine_in';
    }

    // Validate payment method
    if (!in_array($payMethod, PAYMENT_METHODS, true)) {
        $payMethod = 'cash';
    }
    if ($payMethod !== 'cash' && $paymentReference === '') {
        set_flash('error', 'Enter a transaction or reference number for the selected payment method.');
        redirect(BASE_URL . '/admin/orders/create.php');
    }

    if ($customerId > 0) {
        $customerStmt = $pdo->prepare("SELECT id, name, phone FROM customers WHERE id = ? AND status = 'active'");
        $customerStmt->execute([$customerId]);
        $selectedCustomer = $customerStmt->fetch();
        if (!$selectedCustomer) {
            set_flash('error', 'Selected customer was not found or is inactive.');
            redirect(BASE_URL . '/admin/orders/create.php');
        }
        $customerName = $selectedCustomer['name'];
        $customerPh = preg_replace('/\D+/', '', (string)$selectedCustomer['phone']);
    }

    if ($customerName === '' || $customerPh === '') {
        set_flash('error', 'Customer name and phone are required.');
        redirect(BASE_URL . '/admin/orders/create.php');
    }

    if (!preg_match('/^[0-9]{1,11}$/D', $customerPh)) {
        set_flash('error', 'Customer phone must contain only digits and be no more than 11 digits.');
        redirect(BASE_URL . '/admin/orders/create.php');
    }

    if (mb_strlen($customerName) > 120 || mb_strlen($customerPh) > 30) {
        set_flash('error', 'Customer name or phone is too long.');
        redirect(BASE_URL . '/admin/orders/create.php');
    }

    // Need at least one item with qty > 0
    $cart = [];
    if ($foodIds) {
        foreach ($foodIds as $i => $fid) {
            $qty = (int)($qtys[$i] ?? 0);
            if ($fid && $qty > 0) {
                $cart[] = [
                    'food_id' => (int)$fid,
                    'size_id' => (int)($sizeIds[$i] ?? 0),
                    'qty'     => $qty,
                    'notes'   => trim($notes[$i] ?? ''),
                ];
            }
        }
    }

    if (!$cart) {
        set_flash('error', 'Please add at least one item to the order.');
        redirect(BASE_URL . '/admin/orders/create.php');
    }

    // Validate table for dine-in
    $tableId = null;
    if ($order_type === 'dine_in') {
        $validatedTableId = is_scalar($table_id) ? filter_var($table_id, FILTER_VALIDATE_INT) : false;
        if ($validatedTableId === false || $validatedTableId < 1) {
            set_flash('error', 'Select an available table for dine-in orders.');
            redirect(BASE_URL . '/admin/orders/create.php');
        }
        $tableId = (int)$validatedTableId;
    }

    // Delivery address required for delivery
    if ($order_type === 'delivery' && $address === '') {
        set_flash('error', 'Delivery address is required for delivery orders.');
        redirect(BASE_URL . '/admin/orders/create.php');
    }

    // Validate every food id is real
    $requestedFoodIds = array_values(array_unique(array_column($cart, 'food_id')));
    $idList = implode(',', array_fill(0, count($requestedFoodIds), '?'));
    $checkStmt = $pdo->prepare("SELECT id, name, price FROM food_items WHERE id IN ($idList) AND is_active = 1 AND is_available = 1");
    $checkStmt->execute($requestedFoodIds);
    $foodMap = [];
    foreach ($checkStmt->fetchAll() as $f) {
        $foodMap[$f['id']] = $f;
    }
    if (count($foodMap) !== count(array_unique(array_column($cart, 'food_id')))) {
        set_flash('error', 'One or more selected items are unavailable.');
        redirect(BASE_URL . '/admin/orders/create.php');
    }

    $sizeOptionsByFood = [];
    $sizeStmt = $pdo->prepare(
        "SELECT food_id, id, size_name, price
         FROM food_item_sizes
         WHERE is_available = 1 AND food_id IN ($idList)
         ORDER BY sort_order, id"
    );
    $sizeStmt->execute($requestedFoodIds);
    foreach ($sizeStmt->fetchAll() as $size) {
        $sizeOptionsByFood[(int)$size['food_id']][(int)$size['id']] = $size;
    }

    foreach ($cart as &$cartItem) {
        $foodId = $cartItem['food_id'];
        $sizeOptions = $sizeOptionsByFood[$foodId] ?? [];
        if ($cartItem['size_id'] > 0) {
            $selectedSize = $sizeOptions[$cartItem['size_id']] ?? null;
            if (!$selectedSize) {
                set_flash('error', 'A selected size is no longer available.');
                redirect(BASE_URL . '/admin/orders/create.php');
            }
            $cartItem['price'] = (float)$selectedSize['price'];
            $cartItem['size_name'] = $selectedSize['size_name'];
        } elseif ($sizeOptions) {
            set_flash('error', 'Choose an available size for each size-priced item.');
            redirect(BASE_URL . '/admin/orders/create.php');
        } else {
            $cartItem['price'] = (float)$foodMap[$foodId]['price'];
            $cartItem['size_name'] = '';
        }
    }
    unset($cartItem);

    /* Compute totals (server-side, authoritative) */
    $subtotal = 0.0;
    foreach ($cart as $c) {
        $subtotal += $c['price'] * $c['qty'];
    }
    $subtotal = round($subtotal, 2);
    try {
        $discountAmount = calculate_order_discount($subtotal, $discountInput, $discountType);
    } catch (InvalidArgumentException $e) {
        set_flash('error', $e->getMessage());
        redirect(BASE_URL . '/admin/orders/create.php');
    }
    $discountValue = (float)$discountInput;

    $deliveryCharge = 0.0;
    if ($order_type === 'delivery') {
        $deliveryCharge = (float)setting('delivery_charge', 0);
    }

    $total = round($subtotal - $discountAmount + $deliveryCharge, 2);

    $orderNumber = generate_order_number();
    $paymentNumber = generate_payment_number();

    /* Insert order */
    try {
        $pdo->beginTransaction();

        if ($tableId !== null) {
            $tableLockStmt = $pdo->prepare("SELECT id FROM tables WHERE id = ? AND status = 'available' FOR UPDATE");
            $tableLockStmt->execute([$tableId]);
            if (!$tableLockStmt->fetchColumn()) {
                throw new RuntimeException('The selected table is no longer available.');
            }
        }

        if ($customerId === 0 && $customerName !== '' && $customerPh !== '') {
            $customerInsert = $pdo->prepare(
                "INSERT INTO customers (name, email, phone, status, created_at, updated_at)
                 VALUES (?, NULL, ?, 'active', NOW(), NOW())"
            );
            $customerInsert->execute([$customerName, $customerPh]);
            $customerId = (int)$pdo->lastInsertId();
        }

        $insOrder = $pdo->prepare(
            "INSERT INTO orders
                (order_number, customer_id, customer_name, customer_phone,
                 order_type, table_id, delivery_address, delivery_charge,
                 subtotal, discount, discount_type, tax, total,
                 payment_method, payment_status, status, special_instructions,
                 inventory_deducted, created_by, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, 'paid', 'pending', ?, 0, ?, NOW())"
        );
        $insOrder->execute([
            $orderNumber,
            $customerId ?: null,
            $customerName !== '' ? $customerName : null,
            $customerPh   !== '' ? $customerPh   : null,
            $order_type,
            $tableId,
            $order_type === 'delivery' ? $address : null,
            $deliveryCharge,
            $subtotal,
            $discountValue,
            $discountType,
            $total,
            $payMethod,
            $instructions !== '' ? $instructions : null,
            $_SESSION['user_id'] ?? null,
        ]);
        $newOrderId = (int)$pdo->lastInsertId();

        // Insert items
        $insItem = $pdo->prepare(
            "INSERT INTO order_items (order_id, food_id, food_name, price, quantity, subtotal, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        foreach ($cart as $c) {
            $itemNotes = [];
            if ($c['size_name'] !== '') {
                $itemNotes[] = 'Size: ' . $c['size_name'];
            }
            if ($c['notes'] !== '') {
                $itemNotes[] = $c['notes'];
            }
            $insItem->execute([
                $newOrderId,
                $c['food_id'],
                $foodMap[$c['food_id']]['name'],
                $c['price'],
                $c['qty'],
                $c['price'] * $c['qty'],
                $itemNotes ? implode(' | ', $itemNotes) : null,
            ]);
        }

        $pdo->prepare(
            "INSERT INTO payments
                (payment_number, order_id, amount, method, status, reference, received_by, created_at)
             VALUES (?, ?, ?, ?, 'paid', ?, ?, NOW())"
        )->execute([
            $paymentNumber,
            $newOrderId,
            $total,
            $payMethod,
            $paymentReference !== '' ? $paymentReference : null,
            $_SESSION['user_id'] ?? null,
        ]);

        // Initial status history
        $pdo->prepare(
            "INSERT INTO order_status_history (order_id, status, note, changed_by, created_at)
             VALUES (?, 'pending', 'Order placed and waiting for kitchen acceptance', ?, NOW())"
        )->execute([$newOrderId, $_SESSION['user_id'] ?? null]);

        if ($order_type === 'delivery') {
            $pdo->prepare(
                "INSERT INTO deliveries (order_id, address, charge, status, created_at)
                 VALUES (?, ?, ?, 'waiting', NOW())"
            )->execute([$newOrderId, $address, $deliveryCharge]);
        }

        // Mark table occupied for dine-in
        if ($tableId) {
            $pdo->prepare("UPDATE tables SET status = 'occupied', updated_at = NOW() WHERE id = ?")->execute([$tableId]);
        }

        $pdo->commit();
    } catch (Exception $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', 'Failed to create order: ' . $ex->getMessage());
        redirect(BASE_URL . '/admin/orders/create.php');
    }

    log_activity('create', 'orders', "Created order $orderNumber (total {$total})");
    unset($_SESSION['order_submission_key']);
    set_flash('success', "Order {$orderNumber} paid and sent to the kitchen.");
    redirect(BASE_URL . '/admin/orders/print.php?id=' . $newOrderId);
}

/* ----------------------------------------------------------------
 |  Page data: categories + food items + tables
 +----------------------------------------------------------------*/
$_SESSION['order_submission_key'] = bin2hex(random_bytes(32));
$categories = $pdo->query("SELECT * FROM categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();
$foods      = $pdo->query("SELECT id, category_id, name, description, price, image, is_available FROM food_items WHERE is_active = 1 AND is_available = 1 ORDER BY name")->fetchAll();
$tables     = $pdo->query("SELECT * FROM tables WHERE status = 'available' ORDER BY table_number")->fetchAll();
$customers  = $pdo->query("SELECT id, name, phone FROM customers WHERE status = 'active' ORDER BY name")->fetchAll();
$sizeOptionsByFood = [];
if ($foods) {
    $foodIds = array_map(function ($food) { return (int)$food['id']; }, $foods);
    $placeholders = implode(',', array_fill(0, count($foodIds), '?'));
    $sizeStmt = $pdo->prepare(
        "SELECT food_id, id, size_name, price
         FROM food_item_sizes
         WHERE is_available = 1 AND food_id IN ($placeholders)
         ORDER BY sort_order, id"
    );
    $sizeStmt->execute($foodIds);
    foreach ($sizeStmt->fetchAll() as $size) {
        $sizeOptionsByFood[(int)$size['food_id']][] = $size;
    }
}

$deliveryCharge = (float)setting('delivery_charge', 0);

$page_title = 'Create Order';
$active     = 'orders';
$pos_fullscreen = true;
$hide_admin_sidebar = true;
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header pos-page-header">
    <div>
        <h2><i class="fa-solid fa-cart-plus text-warning me-2"></i>Create Order</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/orders/">Orders</a> &rsaquo; New</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/orders/" class="btn-outline-crust">
        <i class="fa-solid fa-arrow-left"></i> Back
    </a>
</div>

<form method="post" id="orderForm" action="<?php echo BASE_URL; ?>/admin/orders/create.php">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="submission_key" value="<?php echo e($_SESSION['order_submission_key']); ?>">
    <div class="row g-3" id="posOrderLayout">
        <!-- Left: food selector -->
        <div class="col-lg-8">
            <div class="crust-card pos-menu-card">
                <div class="card-header">
                    <h5><i class="fa-solid fa-utensils text-warning me-2"></i>Customer Menu</h5>
                </div>
                <div class="card-body">
                    <div class="d-flex flex-wrap gap-2 align-items-center mb-3 pos-menu-toolbar">
                        <input type="search" id="posMenuSearch" class="form-control" placeholder="Search menu items..." aria-label="Search menu items">
                    </div>
                    <!-- Category tabs -->
                    <div class="crust-tabs" id="catTabs">
                        <a href="#" data-cat="0" class="active">All</a>
                        <?php foreach ($categories as $c): ?>
                            <a href="#" data-cat="<?php echo (int)$c['id']; ?>"><?php echo e($c['name']); ?></a>
                        <?php endforeach; ?>
                    </div>

                    <div class="row g-3" id="foodGrid">
                        <?php foreach ($foods as $f): ?>
                            <?php
                            $itemSizes = $sizeOptionsByFood[(int)$f['id']] ?? [];
                            $startingPrice = $itemSizes ? (float)$itemSizes[0]['price'] : (float)$f['price'];
                            $imageUrl = food_image_url($f);
                            ?>
                            <div class="col-12 col-sm-6 col-xl-4 food-item" data-cat="<?php echo (int)$f['category_id']; ?>"
                                 data-id="<?php echo (int)$f['id']; ?>"
                                 data-name="<?php echo e($f['name']); ?>"
                                 data-price="<?php echo (float)$f['price']; ?>">
                                <div class="pos-food-card h-100">
                                    <?php if ($imageUrl !== ''): ?>
                                        <img src="<?php echo e($imageUrl); ?>" class="pos-food-image" alt="<?php echo e($f['name']); ?>">
                                    <?php else: ?>
                                        <div class="pos-food-image pos-food-placeholder d-flex align-items-center justify-content-center">
                                            <i class="fa-solid fa-burger text-muted"></i>
                                        </div>
                                    <?php endif; ?>
                                    <div class="pos-food-details">
                                        <div class="pos-food-name" title="<?php echo e($f['name']); ?>"><?php echo e($f['name']); ?></div>
                                        <div class="text-warning fw-700 pos-food-price"><?php echo $itemSizes ? 'From ' : ''; ?><?php echo money($startingPrice); ?></div>
                                        <?php if ($itemSizes): ?>
                                            <select class="form-select form-select-sm food-size-select"
                                                    aria-label="Size for <?php echo e($f['name']); ?>">
                                                <?php foreach ($itemSizes as $index => $size): ?>
                                                    <option value="<?php echo (int)$size['id']; ?>"
                                                            data-size-name="<?php echo e($size['size_name']); ?>"
                                                            data-price="<?php echo (float)$size['price']; ?>"
                                                            <?php echo $index === 0 ? 'selected' : ''; ?>>
                                                        <?php echo e($size['size_name']); ?> · <?php echo e(money($size['price'])); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        <?php endif; ?>
                                    </div>
                                    <div class="pos-food-actions">
                                        <div class="quantity-control menu-quantity-control" data-id="<?php echo (int)$f['id']; ?>">
                                            <button type="button" class="menu-qty-minus" aria-label="Decrease quantity">−</button>
                                            <input type="number" class="menu-qty-input" min="1" step="1" value="1" aria-label="Quantity for <?php echo e($f['name']); ?>">
                                            <button type="button" class="menu-qty-plus" aria-label="Increase quantity">+</button>
                                        </div>
                                        <button type="button" class="btn btn-crust add-btn" <?php echo $f['is_available'] ? '' : 'disabled'; ?> aria-label="Add <?php echo e($f['name']); ?> to cart">
                                            <i class="fa-solid fa-cart-plus"></i> Add
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: cart + customer info -->
        <div class="col-lg-4">
            <div class="crust-card mb-3 pos-order-details">
                <div class="card-header">
                    <h5><i class="fa-solid fa-receipt text-warning me-2"></i>Order Details</h5>
                </div>
                <div class="card-body">
                    <!-- Order type -->
                    <label class="form-label">Order Type <span class="required">*</span></label>
                    <div class="btn-group w-100 mb-3" role="group">
                        <?php foreach (ORDER_TYPE_LABELS as $key => $label): ?>
                            <input type="radio" class="btn-check" name="order_type" id="ot_<?php echo e($key); ?>"
                                   value="<?php echo e($key); ?>" <?php echo $key === 'dine_in' ? 'checked' : ''; ?>>
                            <label class="btn btn-outline-dark" for="ot_<?php echo e($key); ?>"><?php echo e($label); ?></label>
                        <?php endforeach; ?>
                    </div>

                    <!-- Table select (dine-in only) -->
                    <div class="mb-3" id="tableField" style="display:block;">
                        <label class="form-label">Table <span class="required">*</span></label>
                        <select name="table_id" class="form-select" id="tableSelect" required>
                            <option value="">Select a table</option>
                            <?php foreach ($tables as $t): ?>
                                <option value="<?php echo (int)$t['id']; ?>">
                                    <?php echo e($t['table_number']); ?> (<?php echo e($t['location']); ?>, cap <?php echo (int)$t['capacity']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$tables): ?>
                            <small class="text-muted">No available tables right now.</small>
                        <?php endif; ?>
                    </div>

                    <!-- Delivery address -->
                    <div class="mb-3" id="deliveryField" style="display:none;">
                        <label class="form-label">Delivery Address <span class="required">*</span></label>
                        <textarea name="delivery_address" id="deliveryAddress" class="form-control" rows="2" placeholder="Full delivery address"></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="customerSelect">Existing Customer (optional)</label>
                        <select name="customer_id" id="customerSelect" class="form-select">
                        <option value="">New Customer / Walk-in / Other</option>
                            <?php foreach ($customers as $customer): ?>
                            <?php $customerPhoneDigits = preg_replace('/\D+/', '', (string)$customer['phone']); ?>
                                <option value="<?php echo (int)$customer['id']; ?>"
                                        data-name="<?php echo e($customer['name']); ?>"
                                    data-phone="<?php echo e($customerPhoneDigits); ?>">
                                <?php echo e($customer['name']); ?> · <?php echo e($customerPhoneDigits); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Choose a saved customer, or keep this option selected and enter their required details below.</small>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label" for="customerName">Customer Name <span class="required">*</span></label>
                            <input type="text" id="customerName" name="customer_name" class="form-control" maxlength="120" placeholder="Enter customer name" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="customerPhone">Customer Phone <span class="required">*</span></label>
                            <input type="tel" id="customerPhone" name="customer_phone" class="form-control"
                                   maxlength="11" pattern="[0-9]{1,11}" inputmode="numeric"
                                   placeholder="03XXXXXXXXX" title="Enter up to 11 digits without spaces or dashes." required>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Special Instructions</label>
                        <textarea name="special_instructions" class="form-control" rows="2" placeholder="e.g. less spicy, no onions"></textarea>
                    </div>

                    <hr>
                    <div class="mt-3">
                        <label class="form-label">Payment Method</label>
                        <select name="payment_method" id="paymentMethod" class="form-select">
                            <?php foreach (PAYMENT_METHODS as $m): ?>
                                <option value="<?php echo e($m); ?>"><?php echo e(PAYMENT_METHOD_LABELS[$m]); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mt-3" id="paymentReferenceField" style="display:none;">
                        <label class="form-label" for="paymentReference">
                            Transaction / Reference Number <span class="required">*</span>
                        </label>
                        <input type="text" name="payment_reference" id="paymentReference"
                               class="form-control" maxlength="150"
                               placeholder="Enter the payment reference">
                    </div>
                </div>
            </div>

            <!-- Cart -->
            <div class="crust-card mb-3">
                <div class="card-header">
                    <h5><i class="fa-solid fa-cart-shopping text-warning me-2"></i>Cart</h5>
                    <span class="badge-status badge-secondary" id="cartCount">0 items</span>
                </div>
                <div class="card-body">
                    <div id="cartList">
                        <div class="empty-state" style="padding:20px;">
                            <i class="fa-solid fa-basket-shopping"></i>
                            <p class="mb-0">Click items on the left to add them.</p>
                        </div>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between"><span>Subtotal</span><span id="sumSubtotal">Rs 0</span></div>
                    <div class="d-flex justify-content-between" id="sumDeliveryRow" style="display:none;">
                        <span>Delivery Charge</span><span id="sumDelivery">Rs 0</span>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between fw-700 fs-5">
                        <span>Total</span><span id="sumTotal" class="text-warning">Rs 0</span>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn-crust w-100" id="submitBtn" disabled>
                <i class="fa-solid fa-print"></i> Pay, Place Order &amp; Print Receipt
            </button>
        </div>
    </div>
</form>

<script>
const DELIVERY_CHG   = <?php echo json_encode($deliveryCharge); ?>;
const CURRENCY       = <?php echo json_encode(setting('currency_symbol', 'Rs ')); ?>;
const customerSelect = document.getElementById('customerSelect');
const customerNameInput = document.getElementById('customerName');
const customerPhoneInput = document.getElementById('customerPhone');
const paymentMethod = document.getElementById('paymentMethod');
const paymentReferenceField = document.getElementById('paymentReferenceField');
const paymentReference = document.getElementById('paymentReference');

customerSelect.addEventListener('change', () => {
    const option = customerSelect.options[customerSelect.selectedIndex];
    const hasExistingCustomer = customerSelect.value !== '';
    customerNameInput.value = hasExistingCustomer ? option.dataset.name : '';
    customerPhoneInput.value = hasExistingCustomer ? option.dataset.phone : '';
    customerNameInput.readOnly = hasExistingCustomer;
    customerPhoneInput.readOnly = hasExistingCustomer;
});

paymentMethod.addEventListener('change', () => {
    const requiresReference = paymentMethod.value !== 'cash';
    paymentReferenceField.style.display = requiresReference ? 'block' : 'none';
    paymentReference.required = requiresReference;
    if (!requiresReference) paymentReference.value = '';
});

let cart = []; // {id, sizeId, sizeName, name, price, qty, notes}

const cartList      = document.getElementById('cartList');
const cartCount     = document.getElementById('cartCount');
const sumSubtotal   = document.getElementById('sumSubtotal');
const sumDelivery   = document.getElementById('sumDelivery');
const sumDeliveryRow= document.getElementById('sumDeliveryRow');
const sumTotal      = document.getElementById('sumTotal');
const submitBtn     = document.getElementById('submitBtn');
const orderForm     = document.getElementById('orderForm');

// Category filter
document.querySelectorAll('#catTabs a').forEach(a => {
    a.addEventListener('click', e => {
        e.preventDefault();
        document.querySelectorAll('#catTabs a').forEach(x => x.classList.remove('active'));
        a.classList.add('active');
        const cat = a.dataset.cat;
        document.querySelectorAll('.food-item').forEach(item => {
            item.style.display = (cat === '0' || item.dataset.cat === cat) ? '' : 'none';
        });

        const posMenuSearch = document.getElementById('posMenuSearch');
        posMenuSearch.addEventListener('input', () => {
            const search = posMenuSearch.value.trim().toLowerCase();
            document.querySelectorAll('.food-item').forEach(item => {
                const matchesSearch = !search || item.dataset.name.toLowerCase().includes(search);
                const activeCat = document.querySelector('#catTabs a.active')?.dataset.cat || '0';
                const matchesCat = activeCat === '0' || item.dataset.cat === activeCat;
                item.style.display = matchesSearch && matchesCat ? '' : 'none';
            });
        });
    });
});

// Add to cart
document.querySelectorAll('.menu-quantity-control').forEach(control => {
    const input = control.querySelector('.menu-qty-input');
    control.querySelector('.menu-qty-minus').addEventListener('click', () => {
        input.value = Math.max(1, (parseInt(input.value, 10) || 1) - 1);
    });
    control.querySelector('.menu-qty-plus').addEventListener('click', () => {
        input.value = (parseInt(input.value, 10) || 1) + 1;
    });
    input.addEventListener('change', () => {
        input.value = Math.max(1, parseInt(input.value, 10) || 1);
    });
});

document.querySelectorAll('.add-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        const wrapper = btn.closest('.food-item');
        const id    = parseInt(wrapper.dataset.id);
        const name  = wrapper.dataset.name;
        const selectedQuantity = Math.max(1, parseInt(wrapper.querySelector('.menu-qty-input').value, 10) || 1);
        const sizeSelect = wrapper.querySelector('.food-size-select');
        const size = sizeSelect ? sizeSelect.options[sizeSelect.selectedIndex] : null;
        const sizeId = size ? parseInt(size.value) : 0;
        const sizeName = size ? size.dataset.sizeName : '';
        const price = size ? parseFloat(size.dataset.price) : parseFloat(wrapper.dataset.price);
        const found = cart.find(c => c.id === id && c.sizeId === sizeId);
        if (found) {
            found.qty += selectedQuantity;
        } else {
            cart.push({id, sizeId, sizeName, name, price, qty: selectedQuantity, notes: ''});
        }
        renderCart();
    });
});

function renderCart() {
    if (!cart.length) {
        cartList.innerHTML = '<div class="empty-state" style="padding:20px;"><i class="fa-solid fa-basket-shopping"></i><p class="mb-0">Click items on the left to add them.</p></div>';
        submitBtn.disabled = true;
    } else {
        submitBtn.disabled = false;
        cartList.innerHTML = cart.map((c, i) => `
            <div class="d-flex gap-2 align-items-center border-bottom pb-2 mb-2">
                <div class="flex-grow-1">
                    <div class="fw-600" style="font-size:13px;">${escapeHtml(c.name)}${c.sizeName ? ' · ' + escapeHtml(c.sizeName) : ''}</div>
                    <small class="text-muted">${CURRENCY}${c.price.toFixed(0)} x ${c.qty} = ${CURRENCY}${(c.price * c.qty).toFixed(0)}</small>
                    <input type="text" class="form-control form-control-sm mt-1" placeholder="Notes (optional)" value="${escapeAttr(c.notes)}" data-idx="${i}" data-field="notes">
                </div>
                <div class="d-flex align-items-center gap-1">
                    <button type="button" class="btn btn-sm btn-outline-secondary qty-dec" data-idx="${i}">-</button>
                    <input type="number" min="1" value="${c.qty}" class="form-control form-control-sm text-center" style="width:55px;" data-idx="${i}" data-field="qty">
                    <button type="button" class="btn btn-sm btn-outline-secondary qty-inc" data-idx="${i}">+</button>
                    <button type="button" class="btn btn-sm btn-outline-danger remove-item" data-idx="${i}"><i class="fa-solid fa-xmark"></i></button>
                </div>
            </div>
        `).join('');

        cartList.querySelectorAll('.qty-inc').forEach(b => b.addEventListener('click', e => {
            const i = parseInt(b.dataset.idx); cart[i].qty++; renderCart();
        }));
        cartList.querySelectorAll('.qty-dec').forEach(b => b.addEventListener('click', e => {
            const i = parseInt(b.dataset.idx);
            if (cart[i].qty > 1) { cart[i].qty--; renderCart(); }
        }));
        cartList.querySelectorAll('input[data-field="qty"]').forEach(inp => inp.addEventListener('change', e => {
            const i = parseInt(inp.dataset.idx);
            cart[i].qty = Math.max(1, parseInt(inp.value) || 1); renderCart();
        }));
        cartList.querySelectorAll('input[data-field="notes"]').forEach(inp => inp.addEventListener('input', e => {
            const i = parseInt(inp.dataset.idx); cart[i].notes = inp.value;
        }));
        cartList.querySelectorAll('.remove-item').forEach(b => b.addEventListener('click', e => {
            const i = parseInt(b.dataset.idx); cart.splice(i, 1); renderCart();
        }));
    }
    updateTotals();
}

function updateTotals() {
    let subtotal = 0;
    cart.forEach(c => subtotal += c.price * c.qty);

    const orderType = document.querySelector('input[name="order_type"]:checked').value;
    const delivery  = orderType === 'delivery' ? DELIVERY_CHG : 0;
    sumDeliveryRow.style.display = orderType === 'delivery' ? 'flex' : 'none';

    const total = subtotal + delivery;

    cartCount.textContent     = cart.reduce((s, c) => s + c.qty, 0) + ' item' + (cart.reduce((s, c) => s + c.qty, 0) !== 1 ? 's' : '');
    sumSubtotal.textContent   = CURRENCY + subtotal.toFixed(0);
    sumDelivery.textContent   = CURRENCY + delivery.toFixed(0);
    sumTotal.textContent      = CURRENCY + total.toFixed(0);
}

// Order type change → toggle fields
document.querySelectorAll('input[name="order_type"]').forEach(r => {
    r.addEventListener('change', () => {
        const t = r.value;
        const isDineIn = t === 'dine_in';
        const isDelivery = t === 'delivery';
        document.getElementById('tableField').style.display    = t === 'dine_in'  ? 'block' : 'none';
        document.getElementById('tableSelect').required = isDineIn;
        document.getElementById('deliveryField').style.display = isDelivery ? 'block' : 'none';
        document.getElementById('deliveryAddress').required = isDelivery;
        updateTotals();
    });
});


// On submit, build the hidden fields from the JS cart
orderForm.addEventListener('submit', e => {
    if (!cart.length) {
        e.preventDefault();
        alert('Add at least one item first.');
        return;
    }
    // Remove any prior hidden rows
    orderForm.querySelectorAll('.cart-hidden').forEach(n => n.remove());

    cart.forEach((c, i) => {
        const f = document.createElement('input');
        f.type = 'hidden'; f.name = 'food_id[]'; f.value = c.id; f.classList.add('cart-hidden');
        orderForm.appendChild(f);

        const q = document.createElement('input');
        q.type = 'hidden'; q.name = 'quantity[]'; q.value = c.qty; q.classList.add('cart-hidden');
        orderForm.appendChild(q);

        const s = document.createElement('input');
        s.type = 'hidden'; s.name = 'size_id[]'; s.value = c.sizeId; s.classList.add('cart-hidden');
        orderForm.appendChild(s);

        const n = document.createElement('input');
        n.type = 'hidden'; n.name = 'item_notes[]'; n.value = c.notes; n.classList.add('cart-hidden');
        orderForm.appendChild(n);
    });
});

function escapeHtml(s){return String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
function escapeAttr(s){return String(s).replace(/"/g,'&quot;');}
</script>

<?php require __DIR__ . '/../../includes/footer.php';
