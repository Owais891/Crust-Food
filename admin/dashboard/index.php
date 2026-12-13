<?php
/**
 * CRUST FOOD - Admin Dashboard
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'dashboard.view';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();
sync_expired_dine_in_tables($pdo);
$quickMenuItems = [];
if (can('orders.manage')) {
    $quickMenuItems = $pdo->query(
        "SELECT f.id, f.category_id, f.name, f.image, f.price, f.is_active, f.is_available
         FROM food_items f
         ORDER BY f.is_featured DESC, f.name ASC"
    )->fetchAll();
}
$sizeOptionsByFood = [];
if ($quickMenuItems) {
    $foodIds = array_map(function ($item) { return (int)$item['id']; }, $quickMenuItems);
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
$availableTables = $pdo->query(
    "SELECT id, table_number, location, capacity
     FROM tables
     WHERE status = 'available'
     ORDER BY table_number"
)->fetchAll();
$activeCustomers = $pdo->query(
    "SELECT id, name, phone
     FROM customers
     WHERE status = 'active'
     ORDER BY name"
)->fetchAll();
$deliveryCharge = (float)setting('delivery_charge', 0);

$page_title = 'Dashboard';
$active = 'dashboard';
require __DIR__ . '/../../includes/header.php';
?>
<?php if (can('orders.manage')): ?>
    <div class="row g-3 align-items-start" id="dashboardOrderLayout">
        <section class="col-12" id="dashboardMenuSection" aria-labelledby="quick-menu-heading">
            <div class="crust-card">
                <div class="card-header flex-wrap gap-2">
                    <h5 id="quick-menu-heading"><i class="fa-solid fa-utensils me-2 text-warning"></i>Customer Menu</h5>
                    <button type="button" class="btn btn-sm btn-outline-crust" id="dashboardCartToggle"
                            aria-controls="dashboardCartPanel" aria-expanded="false">
                        <i class="fa-solid fa-cart-shopping me-1" aria-hidden="true"></i>Cart
                        <span class="badge-status badge-secondary ms-1" id="dashboardCartButtonCount">0</span>
                    </button>
                </div>
                <div class="card-body">
                    <?php if (!$quickMenuItems): ?>
                        <div class="empty-state"><i class="fa-solid fa-burger"></i><h5>No menu items</h5></div>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php foreach ($quickMenuItems as $item): ?>
                                <?php $imageUrl = food_image_url($item); ?>
                                <?php $canOrderItem = (int)$item['is_active'] === 1 && (int)$item['is_available'] === 1; ?>
                                <?php $itemSizes = $sizeOptionsByFood[(int)$item['id']] ?? []; ?>
                                <?php $displayPrice = $itemSizes ? (float)$itemSizes[0]['price'] : (float)$item['price']; ?>
                                <div class="col-6 col-lg-4 col-xxl-3">
                                    <div class="dashboard-menu-item border rounded p-1 w-100 h-100 text-start bg-white d-flex flex-column"
                                         data-id="<?php echo (int)$item['id']; ?>"
                                         data-name="<?php echo e($item['name']); ?>"
                                         data-price="<?php echo (float)$item['price']; ?>"
                                         data-sizes="<?php echo e(json_encode($itemSizes)); ?>">
                                        <?php if ($imageUrl && $canOrderItem): ?>
                                            <button type="button" class="dashboard-menu-image dashboard-menu-add p-0 border-0 bg-transparent w-100 mb-2"
                                                    aria-label="Add <?php echo e($item['name']); ?> to cart">
                                                <img src="<?php echo e($imageUrl); ?>" alt=""
                                                     class="w-100 rounded" style="height:160px;object-fit:cover;object-position:center;">
                                            </button>
                                        <?php elseif ($imageUrl): ?>
                                            <img src="<?php echo e($imageUrl); ?>" alt=""
                                                 class="w-100 rounded mb-2" style="height:160px;object-fit:cover;object-position:center;">
                                        <?php endif; ?>
                                        <span class="d-block fw-600" style="font-size:14px;"><?php echo e($item['name']); ?></span>
                                        <span class="d-block text-warning fw-700 mb-2">
                                            <?php echo $itemSizes ? 'From ' : ''; ?><?php echo money($displayPrice); ?>
                                        </span>
                                        <?php if (!$canOrderItem): ?>
                                            <span class="badge-status badge-secondary d-block">
                                                <?php echo (int)$item['is_active'] !== 1 ? 'Not listed' : 'Out of stock'; ?>
                                            </span>
                                        <?php else: ?>
                                            <button type="button" class="btn btn-sm btn-crust w-100 mt-auto dashboard-menu-add"
                                                <i class="fa-solid fa-cart-plus me-1"></i>Add to Cart
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <aside class="col-lg-4 d-none" id="dashboardCartPanel" aria-labelledby="dashboard-cart-heading">
            <div class="crust-card" style="position:sticky;top:90px;max-height:calc(100vh - 110px);overflow-y:auto;">
                <div class="card-header">
                    <h5 id="dashboard-cart-heading"><i class="fa-solid fa-cart-shopping me-2 text-warning"></i>Cart</h5>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge-status badge-secondary" id="dashboardCartCount">0 items</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="dashboardCartClose" aria-label="Close cart">
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div id="dashboardCartItems">
                        <div class="empty-state" style="padding:20px;">
                            <i class="fa-solid fa-basket-shopping"></i>
                            <p class="mb-0">Click a menu item to add it here.</p>
                        </div>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between fw-700">
                        <span>Subtotal</span>
                        <span id="dashboardCartSubtotal"><?php echo e(setting('currency_symbol', 'Rs ')); ?>0</span>
                    </div>
                    <div class="d-flex justify-content-between" id="dashboardDiscountRow" style="display:none;">
                        <span id="dashboardDiscountLabel">Discount</span>
                        <span id="dashboardDiscountAmount">- <?php echo e(setting('currency_symbol', 'Rs ')); ?>0</span>
                    </div>
                    <div class="d-flex justify-content-between" id="dashboardDeliveryRow" style="display:none;">
                        <span>Delivery Charge</span>
                        <span id="dashboardDeliveryAmount"><?php echo e(setting('currency_symbol', 'Rs ')); ?>0</span>
                    </div>
                    <div class="d-flex justify-content-between fw-700 fs-5 mt-2">
                        <span>Total</span>
                        <span class="text-warning" id="dashboardOrderTotal"><?php echo e(setting('currency_symbol', 'Rs ')); ?>0</span>
                    </div>
                    <hr>
                    <form method="post" action="<?php echo BASE_URL; ?>/admin/orders/create.php" id="dashboardOrderForm">
                        <?php echo csrf_field(); ?>
                        <div id="dashboardCartFields"></div>
                    <div class="row g-2 mb-3">
                        <div class="col-5">
                            <label class="form-label" for="dashboardDiscountType">Discount Type</label>
                            <select class="form-select" name="discount_type" id="dashboardDiscountType">
                                <option value="fixed">Fixed</option>
                                <option value="percent">Percent</option>
                            </select>
                        </div>
                        <div class="col-7">
                            <label class="form-label" for="dashboardDiscount">Discount</label>
                            <input class="form-control" type="number" name="discount" id="dashboardDiscount"
                                   min="0" step="0.01" value="0" required>
                        </div>
                        <div class="col-12">
                            <small class="text-danger" id="dashboardDiscountError" style="display:none;"></small>
                        </div>
                    </div>
                        <div class="mb-3">
                            <label class="form-label" for="dashboardOrderType">Order Type</label>
                            <select class="form-select" name="order_type" id="dashboardOrderType" required>
                                <?php foreach (['dine_in', 'takeaway', 'delivery'] as $type): ?>
                                    <?php $label = ORDER_TYPE_LABELS[$type]; ?>
                                    <option value="<?php echo e($type); ?>" <?php echo $type === 'dine_in' ? 'selected' : ''; ?>>
                                        <?php echo e($label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3" id="dashboardTableField">
                            <label class="form-label" for="dashboardTable">Table <span class="required">*</span></label>
                            <select class="form-select" name="table_id" id="dashboardTable">
                                <option value="">No table selected</option>
                                <?php foreach ($availableTables as $table): ?>
                                    <option value="<?php echo (int)$table['id']; ?>">
                                        <?php echo e($table['table_number']); ?> · <?php echo (int)$table['capacity']; ?> seats · <?php echo e($table['location']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3" id="dashboardDeliveryField" style="display:none;">
                            <label class="form-label" for="dashboardDeliveryAddress">Delivery Address</label>
                            <textarea class="form-control" name="delivery_address" id="dashboardDeliveryAddress"
                                      rows="2" maxlength="500"></textarea>
                        </div>
                        <div class="row g-2">
                            <div class="col-12">
                                <label class="form-label" for="dashboardCustomerName">Customer Name <span class="required">*</span></label>
                                <input class="form-control" name="customer_name" id="dashboardCustomerName"
                                       maxlength="120" placeholder="Enter customer name" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="dashboardCustomerPhone">Customer Phone <span class="required">*</span></label>
                                <input class="form-control" type="tel" name="customer_phone" id="dashboardCustomerPhone"
                                       maxlength="11" pattern="[0-9]{1,11}" inputmode="numeric"
                                       placeholder="03XXXXXXXXX" title="Enter up to 11 digits without spaces or dashes." required>
                            </div>
                        </div>
                        <div class="mt-3 mb-3">
                            <label class="form-label" for="dashboardExistingCustomer">Existing Customer (optional)</label>
                            <select class="form-select" name="customer_id" id="dashboardExistingCustomer">
                                <option value="">New Customer / Walk-in / Other</option>
                                <?php foreach ($activeCustomers as $customer): ?>
                                    <?php $customerPhoneDigits = preg_replace('/\D+/', '', (string)$customer['phone']); ?>
                                    <option value="<?php echo (int)$customer['id']; ?>"
                                            data-name="<?php echo e($customer['name']); ?>"
                                            data-phone="<?php echo e($customerPhoneDigits); ?>">
                                        <?php echo e($customer['name']); ?> · <?php echo e($customerPhoneDigits); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">Choose a saved customer, or keep this option selected and enter their details above.</small>
                        </div>
                        <div class="mt-3 mb-3">
                            <label class="form-label" for="dashboardPaymentMethod">Payment Method</label>
                            <select class="form-select" name="payment_method" id="dashboardPaymentMethod" required>
                                <?php foreach (PAYMENT_METHODS as $method): ?>
                                    <option value="<?php echo e($method); ?>">
                                        <?php echo e(PAYMENT_METHOD_LABELS[$method]); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3" id="dashboardPaymentReferenceField" style="display:none;">
                            <label class="form-label" for="dashboardPaymentReference">Payment Reference</label>
                            <input class="form-control" name="payment_reference" id="dashboardPaymentReference"
                                   maxlength="150">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="dashboardOrderInstructions">Special Instructions</label>
                            <textarea class="form-control" name="special_instructions" id="dashboardOrderInstructions"
                                      rows="2" maxlength="500"></textarea>
                        </div>
                        <button type="submit" class="btn-crust w-100" id="dashboardPlaceOrder" disabled>
                            <i class="fa-solid fa-receipt me-1"></i>Place Order &amp; Print Receipt
                        </button>
                    </form>
                </div>
            </div>
        </aside>
    </div>

    <script>
    const dashboardCart = [];
    const dashboardCartItems = document.getElementById('dashboardCartItems');
    const dashboardCartCount = document.getElementById('dashboardCartCount');
    const dashboardCartSubtotal = document.getElementById('dashboardCartSubtotal');
    const dashboardDiscountType = document.getElementById('dashboardDiscountType');
    const dashboardDiscountInput = document.getElementById('dashboardDiscount');
    const dashboardDiscountRow = document.getElementById('dashboardDiscountRow');
    const dashboardDiscountLabel = document.getElementById('dashboardDiscountLabel');
    const dashboardDiscountAmount = document.getElementById('dashboardDiscountAmount');
    const dashboardDiscountError = document.getElementById('dashboardDiscountError');
    const dashboardCartButtonCount = document.getElementById('dashboardCartButtonCount');
    const dashboardCartToggle = document.getElementById('dashboardCartToggle');
    const dashboardCartClose = document.getElementById('dashboardCartClose');
    const dashboardCartPanel = document.getElementById('dashboardCartPanel');
    const dashboardMenuSection = document.getElementById('dashboardMenuSection');
    const dashboardCurrency = <?php echo json_encode(setting('currency_symbol', 'Rs ')); ?>;
    const dashboardDeliveryCharge = <?php echo json_encode($deliveryCharge); ?>;
    const dashboardOrderType = document.getElementById('dashboardOrderType');
    const dashboardTableField = document.getElementById('dashboardTableField');
    const dashboardTable = document.getElementById('dashboardTable');
    const dashboardDeliveryField = document.getElementById('dashboardDeliveryField');
    const dashboardDeliveryAddress = document.getElementById('dashboardDeliveryAddress');
    const dashboardDeliveryRow = document.getElementById('dashboardDeliveryRow');
    const dashboardDeliveryAmount = document.getElementById('dashboardDeliveryAmount');
    const dashboardOrderTotal = document.getElementById('dashboardOrderTotal');
    const dashboardPaymentMethod = document.getElementById('dashboardPaymentMethod');
    const dashboardPaymentReferenceField = document.getElementById('dashboardPaymentReferenceField');
    const dashboardPaymentReference = document.getElementById('dashboardPaymentReference');
    const dashboardExistingCustomer = document.getElementById('dashboardExistingCustomer');
    const dashboardCustomerName = document.getElementById('dashboardCustomerName');
    const dashboardCustomerPhone = document.getElementById('dashboardCustomerPhone');
    const dashboardOrderForm = document.getElementById('dashboardOrderForm');
    const dashboardCartFields = document.getElementById('dashboardCartFields');
    const dashboardPlaceOrder = document.getElementById('dashboardPlaceOrder');

    dashboardCartToggle.addEventListener('click', () => {
        setDashboardCartOpen(dashboardCartPanel.classList.contains('d-none'));
    });
    dashboardCartClose.addEventListener('click', () => setDashboardCartOpen(false));

    document.querySelectorAll('.dashboard-menu-add').forEach(button => {
        button.addEventListener('click', () => {
            const menuItem = button.closest('.dashboard-menu-item');
            const id = Number(menuItem.dataset.id);
            const sizes = JSON.parse(menuItem.dataset.sizes).map(size => ({
                id: Number(size.id),
                name: size.size_name,
                price: Number(size.price)
            }));
            const selectedSize = sizes[0] || null;
            const sizeId = selectedSize ? selectedSize.id : 0;
            const item = dashboardCart.find(cartItem => cartItem.id === id && cartItem.sizeId === sizeId);
            if (item) {
                item.quantity++;
            } else {
                dashboardCart.push({
                    id,
                    name: menuItem.dataset.name,
                    price: selectedSize ? selectedSize.price : Number(menuItem.dataset.price),
                    sizeId,
                    sizeName: selectedSize ? selectedSize.name : '',
                    sizes,
                    quantity: 1
                });
            }
            renderDashboardCart();
            setDashboardCartOpen(true);
        });
    });

    dashboardOrderType.addEventListener('change', updateDashboardOrderType);
    dashboardDiscountType.addEventListener('change', updateDashboardTotals);
    dashboardDiscountInput.addEventListener('input', updateDashboardTotals);
    dashboardPaymentMethod.addEventListener('change', updateDashboardPaymentReference);
    dashboardExistingCustomer.addEventListener('change', () => {
        const option = dashboardExistingCustomer.options[dashboardExistingCustomer.selectedIndex];
        const hasExistingCustomer = dashboardExistingCustomer.value !== '';
        dashboardCustomerName.value = hasExistingCustomer ? option.dataset.name : '';
        dashboardCustomerPhone.value = hasExistingCustomer ? option.dataset.phone : '';
        dashboardCustomerName.readOnly = hasExistingCustomer;
        dashboardCustomerPhone.readOnly = hasExistingCustomer;
    });
    dashboardOrderForm.addEventListener('submit', event => {
        if (!dashboardCart.length) {
            event.preventDefault();
            return;
        }
        if (dashboardDiscountInput.classList.contains('is-invalid')) {
            event.preventDefault();
            return;
        }

        const hasCustomerName = dashboardCustomerName.value.trim() !== '';
        const hasCustomerPhone = dashboardCustomerPhone.value.trim() !== '';
        if (!hasCustomerName || !hasCustomerPhone) {
            event.preventDefault();
            alert('Customer name and phone are required.');
            (!hasCustomerName ? dashboardCustomerName : dashboardCustomerPhone).focus();
            return;
        }

        dashboardCartFields.replaceChildren();
        dashboardCart.forEach(item => {
            addDashboardCartField('food_id[]', item.id);
            addDashboardCartField('quantity[]', item.quantity);
            addDashboardCartField('size_id[]', item.sizeId);
            addDashboardCartField('item_notes[]', '');
        });
    });

    dashboardCartItems.addEventListener('click', event => {
        const button = event.target.closest('[data-cart-action]');
        if (!button) return;

        const index = Number(button.dataset.index);
        if (button.dataset.cartAction === 'remove') dashboardCart.splice(index, 1);
        if (button.dataset.cartAction === 'decrease') {
            dashboardCart[index].quantity--;
            if (dashboardCart[index].quantity <= 0) dashboardCart.splice(index, 1);
        }
        renderDashboardCart();
    });

    dashboardCartItems.addEventListener('change', event => {
        const select = event.target.closest('[data-cart-size]');
        if (!select) return;

        const index = Number(select.dataset.index);
        const item = dashboardCart[index];
        const size = item.sizes.find(option => option.id === Number(select.value));
        if (!size) return;

        const matchingItemIndex = dashboardCart.findIndex((cartItem, cartIndex) =>
            cartIndex !== index && cartItem.id === item.id && cartItem.sizeId === size.id
        );
        if (matchingItemIndex >= 0) {
            dashboardCart[matchingItemIndex].quantity += item.quantity;
            dashboardCart.splice(index, 1);
        } else {
            item.sizeId = size.id;
            item.sizeName = size.name;
            item.price = size.price;
        }
        renderDashboardCart();
    });

    function renderDashboardCart() {
        const totalQuantity = dashboardCart.reduce((total, item) => total + item.quantity, 0);
        const subtotal = dashboardCart.reduce((total, item) => total + item.price * item.quantity, 0);
        dashboardCartCount.textContent = totalQuantity + ' item' + (totalQuantity === 1 ? '' : 's');
        dashboardCartButtonCount.textContent = totalQuantity;
        updateDashboardTotals();

        if (!dashboardCart.length) {
            dashboardCartItems.innerHTML = '<div class="empty-state" style="padding:20px;"><i class="fa-solid fa-basket-shopping"></i><p class="mb-0">Click a menu item to add it here.</p></div>';
            return;
        }

        dashboardCartItems.innerHTML = dashboardCart.map((item, index) => `
            <div class="d-flex align-items-center gap-2 border-bottom pb-2 mb-2">
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-600 text-truncate">${escapeDashboardText(item.name)}</div>
                    ${item.sizes.length ? `
                        <select class="form-select form-select-sm my-1" data-cart-size data-index="${index}"
                                aria-label="Size for ${escapeDashboardText(item.name)}">
                            ${item.sizes.map(size => `
                                <option value="${size.id}" ${size.id === item.sizeId ? 'selected' : ''}>
                                    ${escapeDashboardText(size.name)} · ${dashboardCurrency}${size.price.toFixed(0)}
                                </option>
                            `).join('')}
                        </select>
                    ` : ''}
                    <small class="text-muted">${dashboardCurrency}${item.price.toFixed(0)} × ${item.quantity} = ${dashboardCurrency}${(item.price * item.quantity).toFixed(0)}</small>
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-cart-action="decrease" data-index="${index}" aria-label="Remove one ${escapeDashboardText(item.name)}">−</button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-cart-action="remove" data-index="${index}" aria-label="Remove ${escapeDashboardText(item.name)} from cart">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
        `).join('');
    }

    function setDashboardCartOpen(isOpen) {
        dashboardCartPanel.classList.toggle('d-none', !isOpen);
        dashboardMenuSection.classList.toggle('col-12', !isOpen);
        dashboardMenuSection.classList.toggle('col-lg-8', isOpen);
        dashboardCartToggle.setAttribute('aria-expanded', String(isOpen));
    }

    function updateDashboardOrderType() {
        const isDineIn = dashboardOrderType.value === 'dine_in';
        const isDelivery = dashboardOrderType.value === 'delivery';
        dashboardTableField.style.display = isDineIn ? '' : 'none';
        dashboardTable.required = isDineIn;
        dashboardDeliveryField.style.display = isDelivery ? '' : 'none';
        dashboardDeliveryAddress.required = isDelivery;
        updateDashboardTotals();
    }

    function updateDashboardPaymentReference() {
        const requiresReference = dashboardPaymentMethod.value !== 'cash';
        dashboardPaymentReferenceField.style.display = requiresReference ? '' : 'none';
        dashboardPaymentReference.required = requiresReference;
        if (!requiresReference) dashboardPaymentReference.value = '';
    }

    function updateDashboardTotals() {
        const subtotal = dashboardCart.reduce((total, item) => total + item.price * item.quantity, 0);
        const discountValueText = dashboardDiscountInput.value.trim();
        const discountValue = Number(discountValueText);
        const isPercent = dashboardDiscountType.value === 'percent';
        let discountError = '';

        if (discountValueText === '' || !Number.isFinite(discountValue) || discountValue < 0) {
            discountError = 'Enter a valid discount amount.';
        } else if (isPercent && discountValue > 100) {
            discountError = 'Percentage discount cannot exceed 100%.';
        } else if (!isPercent && discountValue > subtotal) {
            discountError = 'Fixed discount cannot exceed the subtotal.';
        }

        const discountIsValid = discountError === '';
        const discountAmount = discountIsValid
            ? (isPercent ? Math.round(subtotal * discountValue) / 100 : discountValue)
            : 0;
        const delivery = dashboardOrderType.value === 'delivery' ? dashboardDeliveryCharge : 0;
        dashboardDiscountInput.max = isPercent ? '100' : subtotal.toFixed(2);
        dashboardDiscountInput.classList.toggle('is-invalid', !discountIsValid);
        dashboardDiscountError.textContent = discountError;
        dashboardDiscountError.style.display = discountIsValid ? 'none' : 'block';
        dashboardDiscountRow.style.display = discountAmount > 0 ? 'flex' : 'none';
        dashboardDiscountLabel.textContent = isPercent
            ? 'Discount (' + discountValue + '%)'
            : 'Discount';
        dashboardDiscountAmount.textContent = '- ' + dashboardCurrency + discountAmount.toFixed(0);
        dashboardCartSubtotal.textContent = dashboardCurrency + subtotal.toFixed(0);
        dashboardDeliveryRow.style.display = delivery > 0 ? 'flex' : 'none';
        dashboardDeliveryAmount.textContent = dashboardCurrency + delivery.toFixed(0);
        dashboardOrderTotal.textContent = dashboardCurrency + (subtotal - discountAmount + delivery).toFixed(0);
        dashboardPlaceOrder.disabled = dashboardCart.length === 0 || !discountIsValid;
    }

    function addDashboardCartField(name, value) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = String(value);
        dashboardCartFields.appendChild(input);
    }

    function escapeDashboardText(value) {
        return String(value).replace(/[&<>"']/g, character => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        })[character]);
    }

    updateDashboardOrderType();
    updateDashboardPaymentReference();
    </script>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
