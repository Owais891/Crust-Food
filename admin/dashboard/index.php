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
         WHERE f.is_active = 1 AND f.is_available = 1
         ORDER BY f.is_featured DESC, f.name ASC"
    )->fetchAll();
}
if (can('orders.manage')) {
    $quickCategories = $pdo->query(
        "SELECT id, name
         FROM categories
         WHERE status = 'active'
         ORDER BY sort_order, name"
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
$_SESSION['order_submission_key'] = bin2hex(random_bytes(32));

$dashboardStats = [
    'today_orders' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE DATE(created_at)=CURDATE()")->fetchColumn(),
    'today_revenue' => (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE DATE(created_at)=CURDATE() AND status IN ('completed','delivered')")->fetchColumn(),
    'pending_orders' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending','accepted','confirmed','preparing','ready','served')")->fetchColumn(),
    'completed_orders' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('completed','delivered')")->fetchColumn(),
    'cancelled_orders' => (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status='cancelled'")->fetchColumn(),
    'customers' => (int)$pdo->query("SELECT COUNT(*) FROM customers WHERE status='active'")->fetchColumn(),
    'low_stock' => (int)$pdo->query("SELECT COUNT(*) FROM inventory_items WHERE status='active' AND quantity <= min_quantity")->fetchColumn(),
];
$dashboardStats['best_seller'] = $pdo->query(
    "SELECT food_name
     FROM order_items
     GROUP BY food_name
     ORDER BY SUM(quantity) DESC
     LIMIT 1"
)->fetchColumn() ?: 'No sales yet';

$page_title = 'Dashboard';
$active = 'dashboard';
$pos_fullscreen = true;
require __DIR__ . '/../../includes/header.php';
?>
<?php if (can('orders.manage')): ?>
    <div class="row g-2 mb-3 pos-kpi-row" aria-label="Today's restaurant summary">
        <div class="col-6 col-md-3 col-xl-2">
            <div class="pos-kpi-card"><span>Today's Orders</span><strong><?php echo (int)$dashboardStats['today_orders']; ?></strong></div>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <div class="pos-kpi-card"><span>Today's Revenue</span><strong><?php echo money($dashboardStats['today_revenue']); ?></strong></div>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <div class="pos-kpi-card"><span>Active Orders</span><strong><?php echo (int)$dashboardStats['pending_orders']; ?></strong></div>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <div class="pos-kpi-card"><span>Completed</span><strong><?php echo (int)$dashboardStats['completed_orders']; ?></strong></div>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <div class="pos-kpi-card"><span>Cancelled</span><strong><?php echo (int)$dashboardStats['cancelled_orders']; ?></strong></div>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <div class="pos-kpi-card"><span>Active Customers</span><strong><?php echo (int)$dashboardStats['customers']; ?></strong></div>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <div class="pos-kpi-card"><span>Low Stock Items</span><strong><?php echo (int)$dashboardStats['low_stock']; ?></strong></div>
        </div>
        <div class="col-12 col-md-6 col-xl-4">
            <div class="pos-kpi-card"><span>Best-Selling Product</span><strong><?php echo e($dashboardStats['best_seller']); ?></strong></div>
        </div>
    </div>
    <div class="row g-3 align-items-start" id="dashboardOrderLayout">
        <section class="col-lg-8" id="dashboardMenuSection" aria-labelledby="quick-menu-heading">
            <div class="crust-card">
                <div class="card-header flex-wrap gap-2">
                    <h5 id="quick-menu-heading"><i class="fa-solid fa-utensils me-2 text-warning"></i>Customer Menu</h5>
                    <span class="badge-status badge-secondary" id="dashboardCartButtonCount">0 items</span>
                </div>
                <div class="card-body">
                    <?php if (!$quickMenuItems): ?>
                        <div class="empty-state"><i class="fa-solid fa-burger"></i><h5>No menu items</h5></div>
                    <?php else: ?>
                        <div class="d-flex flex-wrap gap-2 align-items-center mb-3 pos-menu-toolbar">
                            <input type="search" id="dashboardMenuSearch" class="form-control" style="max-width:280px"
                                   placeholder="Search food items..." aria-label="Search food items">
                            <button type="button" class="btn btn-sm btn-crust dashboard-category-filter active" data-category="0">All</button>
                            <?php foreach ($quickCategories as $category): ?>
                                <button type="button" class="btn btn-sm btn-outline-crust dashboard-category-filter"
                                        data-category="<?php echo (int)$category['id']; ?>">
                                    <?php echo e($category['name']); ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <div class="pos-menu-grid-scroll">
                        <div class="row g-3">
                            <?php foreach ($quickMenuItems as $item): ?>
                                <?php $imageUrl = food_image_url($item); ?>
                                <?php $canOrderItem = (int)$item['is_active'] === 1 && (int)$item['is_available'] === 1; ?>
                                <?php $itemSizes = $sizeOptionsByFood[(int)$item['id']] ?? []; ?>
                                <?php $displayPrice = $itemSizes ? (float)$itemSizes[0]['price'] : (float)$item['price']; ?>
                                <div class="col-12 col-md-6 col-xl-4">
                                    <div class="dashboard-menu-item border rounded p-1 w-100 h-100 text-start bg-white d-flex flex-column"
                                         data-category="<?php echo (int)$item['category_id']; ?>"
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
                                            <div class="quantity-control mb-2 align-self-center" aria-label="Quantity for <?php echo e($item['name']); ?>">
                                                <button type="button" class="dashboard-item-minus" aria-label="Decrease quantity">−</button>
                                                <input type="number" class="dashboard-item-qty" min="1" max="999" step="1" value="1" aria-label="Quantity">
                                                <button type="button" class="dashboard-item-plus" aria-label="Increase quantity">+</button>
                                            </div>
                                            <div class="dashboard-quick-qty mb-2" aria-label="Quick quantity">
                                                <button type="button" data-quick-qty="1">+1</button>
                                                <button type="button" data-quick-qty="5">+5</button>
                                                <button type="button" data-quick-qty="10">+10</button>
                                            </div>
                                            <button type="button" class="btn btn-sm btn-crust w-100 mt-auto dashboard-menu-add">
                                                <i class="fa-solid fa-cart-plus me-1"></i>Add to Cart
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <aside class="col-lg-4" id="dashboardCartPanel" aria-labelledby="dashboard-cart-heading">
            <div class="crust-card pos-cart-panel">
                <div class="card-header">
                    <h5 id="dashboard-cart-heading"><i class="fa-solid fa-cart-shopping me-2 text-warning"></i>Cart &amp; Receipt</h5>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge-status badge-secondary" id="dashboardCartCount">0 items</span>
                    </div>
                </div>
                <div class="card-body pos-cart-body">
                    <div class="pos-cart-scroll-zone" id="dashboardCartItems">
                        <div class="empty-state" style="padding:20px;">
                            <i class="fa-solid fa-basket-shopping"></i>
                            <p class="mb-0">Click a menu item to add it here.</p>
                        </div>
                    </div>
                    <div class="pos-cart-summary-zone">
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
                    <div class="pos-live-receipt" id="dashboardLiveReceipt" aria-label="Live receipt preview">
                        <div class="pos-live-receipt-empty">Receipt preview will appear here.</div>
                    </div>
                    </div>
                    <div class="pos-cart-footer-zone">
                    <form method="post" action="<?php echo BASE_URL; ?>/admin/orders/create.php" id="dashboardOrderForm">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="submission_key" value="<?php echo e($_SESSION['order_submission_key']); ?>">
                        <div id="dashboardCartFields"></div>
                    <div class="pos-cart-fields-scroll">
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
                        <div class="mt-3 mb-3 d-none" id="dashboardExistingCustomerField">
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
                        <div class="mb-3 d-none" id="dashboardSpecialInstructionsField">
                            <label class="form-label" for="dashboardOrderInstructions">Special Instructions</label>
                            <textarea class="form-control" name="special_instructions" id="dashboardOrderInstructions"
                                      rows="2" maxlength="500"></textarea>
                        </div>
                    </div>
                        <button type="submit" class="btn-crust w-100" id="dashboardPlaceOrder" disabled>
                            <i class="fa-solid fa-receipt me-1"></i>Place Order &amp; Print Receipt
                        </button>
                    </form>
                    </div>
                </div>
            </div>
        </aside>
    </div>

    <script>
    const dashboardDraftKey = 'crustFoodDashboardDraft';
    let dashboardSavedDraft = null;
    try {
        dashboardSavedDraft = JSON.parse(localStorage.getItem(dashboardDraftKey) || 'null');
    } catch (error) {
        dashboardSavedDraft = null;
    }
    const dashboardCart = Array.isArray(dashboardSavedDraft) ? dashboardSavedDraft.filter(item =>
        item && Number(item.id) > 0 && Number(item.quantity) >= 1
    ).map(item => ({
        ...item,
        quantity: Math.min(999, Math.max(1, parseInt(item.quantity, 10) || 1)),
        note: typeof item.note === 'string' ? item.note : ''
    })) : [];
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
    const dashboardLiveReceipt = document.getElementById('dashboardLiveReceipt');

    document.querySelectorAll('.dashboard-menu-add').forEach(button => {
        button.addEventListener('click', () => {
            const menuItem = button.closest('.dashboard-menu-item');
            const quantityInput = menuItem.querySelector('.dashboard-item-qty');
            const selectedQuantity = Math.min(999, Math.max(1, parseInt(quantityInput ? quantityInput.value : '1', 10) || 1));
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
                item.quantity += selectedQuantity;
            } else {
                dashboardCart.push({
                    id,
                    name: menuItem.dataset.name,
                    price: selectedSize ? selectedSize.price : Number(menuItem.dataset.price),
                    sizeId,
                    sizeName: selectedSize ? selectedSize.name : '',
                    sizes,
                    quantity: selectedQuantity
                });
            }
            renderDashboardCart();
        });
    });

    document.querySelectorAll('.dashboard-menu-item').forEach(menuItem => {
        const input = menuItem.querySelector('.dashboard-item-qty');
        if (!input) return;
        menuItem.querySelector('.dashboard-item-minus')?.addEventListener('click', () => {
            input.value = Math.max(1, (parseInt(input.value, 10) || 1) - 1);
        });
        menuItem.querySelector('.dashboard-item-plus')?.addEventListener('click', () => {
            input.value = Math.min(999, (parseInt(input.value, 10) || 1) + 1);
        });
        input.addEventListener('change', () => {
            input.value = Math.min(999, Math.max(1, parseInt(input.value, 10) || 1));
        });
        menuItem.querySelectorAll('[data-quick-qty]').forEach(chip => {
            chip.addEventListener('click', () => {
                const preset = parseInt(chip.dataset.quickQty, 10) || 0;
                input.value = Math.min(999, Math.max(1, (parseInt(input.value, 10) || 1) + preset));
            });
        });
    });

    const dashboardMenuSearch = document.getElementById('dashboardMenuSearch');
    let dashboardSelectedCategory = '0';
    function filterDashboardMenu() {
        const search = (dashboardMenuSearch?.value || '').trim().toLowerCase();
        document.querySelectorAll('.dashboard-menu-item').forEach(menuItem => {
            const categoryMatches = dashboardSelectedCategory === '0'
                || menuItem.dataset.category === dashboardSelectedCategory;
            const nameMatches = !search
                || menuItem.dataset.name.toLowerLowerCase().includes(search);
            menuItem.closest('[class*="col-"]').style.display =
                categoryMatches && nameMatches ? '' : 'none';
        });
    }
    document.querySelectorAll('.dashboard-category-filter').forEach(button => {
        button.addEventListener('click', () => {
            dashboardSelectedCategory = button.dataset.category;
            document.querySelectorAll('.dashboard-category-filter').forEach(item => {
                item.classList.toggle('active', item === button);
            });
            filterDashboardMenu();
        });
    });
    dashboardMenuSearch?.addEventListener('input', filterDashboardMenu);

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
            addDashboardCartField('item_notes[]', item.note || '');
        });
        try {
            localStorage.removeItem(dashboardDraftKey);
        } catch (error) {}
    });

    dashboardCartItems.addEventListener('click', event => {
        const button = event.target.closest('[data-cart-action]');
        if (!button) return;

        const index = Number(button.dataset.index);
        if (button.dataset.cartAction === 'remove') dashboardCart.splice(index, 1);
        if (button.dataset.cartAction === 'increase') {
            dashboardCart[index].quantity = Math.min(999, dashboardCart[index].quantity + 1);
        }
        if (button.dataset.cartAction === 'increase-by') {
            const increaseBy = parseInt(button.dataset.increase, 10) || 0;
            dashboardCart[index].quantity = Math.min(999, dashboardCart[index].quantity + increaseBy);
        }
        if (button.dataset.cartAction === 'reduce') {
            const reduceBy = parseInt(button.dataset.reduce, 10) || 0;
            dashboardCart[index].quantity = Math.max(1, dashboardCart[index].quantity - reduceBy);
        }
        if (button.dataset.cartAction === 'decrease') {
            dashboardCart[index].quantity--;
            if (dashboardCart[index].quantity <= 0) dashboardCart.splice(index, 1);
        }
        renderDashboardCart();
    });

    dashboardCartItems.addEventListener('change', event => {
        const input = event.target.closest('[data-cart-quantity]');
        if (!input) return;
        const index = Number(input.dataset.index);
        dashboardCart[index].quantity = Math.min(999, Math.max(1, parseInt(input.value, 10) || 1));
        renderDashboardCart();
    });

    dashboardCartItems.addEventListener('input', event => {
        const input = event.target.closest('[data-cart-note]');
        if (!input) return;
        const index = Number(input.dataset.index);
        dashboardCart[index].note = input.value;
        try {
            localStorage.setItem(dashboardDraftKey, JSON.stringify(dashboardCart));
        } catch (error) {}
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
        try {
            localStorage.setItem(dashboardDraftKey, JSON.stringify(dashboardCart));
        } catch (error) {
            console.warn('Could not persist dashboard cart draft:', error);
        }
        dashboardCartCount.textContent = totalQuantity + ' item' + (totalQuantity === 1 ? '' : 's');
        dashboardCartButtonCount.textContent = totalQuantity;
        updateDashboardTotals();

        if (!dashboardCart.length) {
            dashboardCartItems.innerHTML = '<div class="empty-state" style="padding:20px;"><i class="fa-solid fa-basket-shopping"></i><p class="mb-0">Click a menu item to add it here.</p></div>';
            try {
                localStorage.removeItem(dashboardDraftKey);
            } catch (error) {}
            return;
        }

        dashboardCartItems.innerHTML = dashboardCart.map((item, index) => `
            <div class="dashboard-cart-line" data-cart-line="${index}">
                <div class="dashboard-cart-line-main">
                    <div class="min-w-0">
                        <div class="fw-700">${escapeDashboardText(item.name)}</div>
                        ${item.sizes.length ? `
                            <select class="form-select form-select-sm mt-1" data-cart-size data-index="${index}"
                                    aria-label="Size for ${escapeDashboardText(item.name)}">
                                ${item.sizes.map(size => `
                                    <option value="${size.id}" ${size.id === item.sizeId ? 'selected' : ''}>
                                        ${escapeDashboardText(size.name)} · ${dashboardCurrency}${size.price.toFixed(0)}
                                    </option>
                                `).join('')}
                            </select>
                        ` : ''}
                    </div>
                    <strong class="dashboard-cart-line-total">${dashboardCurrency}${(item.price * item.quantity).toFixed(0)}</strong>
                </div>
                <div class="dashboard-cart-line-controls">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-cart-action="reduce" data-reduce="5" data-index="${index}" aria-label="Reduce ${escapeDashboardText(item.name)} by 5">−5</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-cart-action="reduce" data-reduce="10" data-index="${index}" aria-label="Reduce ${escapeDashboardText(item.name)} by 10">−10</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-cart-action="increase-by" data-increase="5" data-index="${index}" aria-label="Increase ${escapeDashboardText(item.name)} by 5">+5</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-cart-action="increase-by" data-increase="10" data-index="${index}" aria-label="Increase ${escapeDashboardText(item.name)} by 10">+10</button>
                    <div class="quantity-control cart-quantity-control">
                        <button type="button" data-cart-action="decrease" data-index="${index}" aria-label="Decrease ${escapeDashboardText(item.name)} quantity">−</button>
                        <input type="number" min="1" max="999" step="1" value="${item.quantity}" data-cart-quantity data-index="${index}"
                               aria-label="Quantity for ${escapeDashboardText(item.name)}">
                        <button type="button" data-cart-action="increase" data-index="${index}" aria-label="Increase ${escapeDashboardText(item.name)} quantity">+</button>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger ms-auto" data-cart-action="remove" data-index="${index}" aria-label="Remove ${escapeDashboardText(item.name)} from cart" title="Clear item">
                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                    </button>
                </div>
                <input type="text" class="form-control form-control-sm dashboard-cart-note" maxlength="255"
                       value="${escapeAttrDashboard(item.note || '')}" data-cart-note data-index="${index}"
                       placeholder="Item note, e.g. No onions">
                <small class="text-muted">${dashboardCurrency}${item.price.toFixed(0)} × ${item.quantity} = ${dashboardCurrency}${(item.price * item.quantity).toFixed(0)}</small>
            </div>
        `).join('');
    }

    function setDashboardCartOpen(isOpen) {
        dashboardCartPanel.classList.toggle('d-none', false);
        dashboardMenuSection.classList.toggle('col-12', false);
        dashboardMenuSection.classList.add('col-lg-8');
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

    function renderDashboardLiveReceipt(subtotal, discountAmount, delivery, total) {
        if (!dashboardCart.length) {
            dashboardLiveReceipt.innerHTML = '<div class="pos-live-receipt-empty">Receipt preview will appear here.</div>';
            return;
        }
        const rows = dashboardCart.map(item => `
            <div class="pos-live-receipt-row">
                <span>${escapeDashboardText(item.name)}${item.sizeName ? ' · ' + escapeDashboardText(item.sizeName) : ''}<small>x ${item.quantity}</small></span>
                <strong>${dashboardCurrency}${(item.price * item.quantity).toFixed(0)}</strong>
            </div>
        `).join('');
        dashboardLiveReceipt.innerHTML = `
            <div class="pos-live-receipt-brand">CRUST FOOD</div>
            ${rows}
            <div class="pos-live-receipt-total"><span>Subtotal</span><strong>${dashboardCurrency}${subtotal.toFixed(0)}</strong></div>
            ${discountAmount > 0 ? `<div class="pos-live-receipt-total"><span>Discount</span><strong>- ${dashboardCurrency}${discountAmount.toFixed(0)}</strong></div>` : ''}
            ${delivery > 0 ? `<div class="pos-live-receipt-total"><span>Delivery</span><strong>${dashboardCurrency}${delivery.toFixed(0)}</strong></div>` : ''}
            <div class="pos-live-receipt-total pos-live-receipt-payable"><span>Payable</span><strong>${dashboardCurrency}${total.toFixed(0)}</strong></div>
        `;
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
        const total = subtotal - discountAmount + delivery;
        dashboardOrderTotal.textContent = dashboardCurrency + total.toFixed(0);
        renderDashboardLiveReceipt(subtotal, discountAmount, delivery, total);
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

    function escapeAttrDashboard(value) {
        return escapeDashboardText(value).replace(/`/g, '&#96;');
    }

    renderDashboardCart();
    updateDashboardOrderType();
    updateDashboardPaymentReference();
    </script>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
