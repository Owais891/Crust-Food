<?php
/**
 * CRUST FOOD - Order tracking page.
 *
 * Logged-in customers can track their own orders by id; guests can use
 * the existing order-number flow. Falls back to a search form otherwise.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/constants.php';

$pdo = db();

$order = null;
$error = '';

/* ---- Resolve the order to track ---- */
if (isset($_GET['id']) && (int)$_GET['id'] > 0) {
    if (!is_customer_logged_in()) {
        $error = 'Please log in to track an order from your account.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? AND customer_id = ?");
        $stmt->execute([(int)$_GET['id'], (int)$_SESSION['customer_id']]);
        $order = $stmt->fetch();
        if (!$order) {
            $error = 'No order found in your account with that ID.';
        }
    }
} elseif (isset($_GET['number']) && trim($_GET['number']) !== '') {
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE order_number = ?");
    $stmt->execute([trim($_GET['number'])]);
    $order = $stmt->fetch();
    if ($order && is_customer_logged_in() && (int)$order['customer_id'] !== (int)($_SESSION['customer_id'] ?? 0)) {
        $error = 'This order does not belong to your account.';
        $order = null;
    }
    if (!$order) {
        $error = $error !== '' ? $error : 'No order found with number "' . e(trim($_GET['number'])) . '".';
    }
}

/* ---- Pull details when we have a valid order ---- */
$items      = [];
$history    = [];
$delivery   = null;
$prepTotal  = 0;

if ($order) {
    $items = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
    $items->execute([$order['id']]);
    $items = $items->fetchAll();

    $hstmt = $pdo->prepare("SELECT * FROM order_status_history WHERE order_id = ? ORDER BY created_at ASC");
    $hstmt->execute([$order['id']]);
    $history = $hstmt->fetchAll();

    if ($order['order_type'] === 'delivery') {
        $dstmt = $pdo->prepare("SELECT d.*, e.name AS rider_name
                                FROM deliveries d
                                LEFT JOIN employees e ON e.id = d.rider_id
                                WHERE d.order_id = ?");
        $dstmt->execute([$order['id']]);
        $delivery = $dstmt->fetch();
    }
}

/* ---- Timeline steps ---- */
$timelineSteps = $order && $order['order_type'] !== 'delivery'
    ? ['pending', 'confirmed', 'preparing', 'ready', 'completed']
    : ['pending', 'confirmed', 'preparing', 'ready', 'out_for_delivery', 'delivered'];
$legacyDeliveryComplete = $order && $order['order_type'] === 'delivery' && $order['status'] === 'completed';
$currentIdx = $order
    ? ($legacyDeliveryComplete ? count($timelineSteps) - 1 : array_search($order['status'], $timelineSteps, true))
    : false;
$isCancelled = $order && $order['status'] === 'cancelled';
$isComplete = $order && in_array($order['status'], ['completed', 'delivered'], true);

/* Estimated time: 45 min prep + 15 min for delivery if applicable,
   minus the minutes elapsed since the order was placed. */
$estimatedMinutes = 45;
if ($order) {
    $base = ($order['order_type'] === 'delivery') ? 60 : 45;
    $elapsed = (time() - strtotime($order['created_at'])) / 60;
    $estimatedMinutes = max(0, (int)round($base - $elapsed));
}

$page_title = $order ? 'Track ' . $order['order_number'] : 'Track Order';
$active_page = 'track';
require __DIR__ . '/header.php';
?>

<!-- Page header -->
<section style="background:linear-gradient(135deg,#111 0%,#292929 100%);color:#fff;padding:32px 0;">
    <div class="container">
        <h1 style="font-weight:900;font-size:30px;margin:0;">
            <i class="fa-solid fa-location-arrow me-2" style="color:var(--crust-highlight);" aria-hidden="true"></i>
            Track <span style="color:var(--crust-highlight);">Order</span>
        </h1>
        <p style="color:#c5c5c5;margin:6px 0 0;">Follow your order from preparation through completion.</p>
    </div>
</section>

<section style="padding:30px 0;">
    <div class="container">
        <?php if (!$order): ?>
            <!-- Search form -->
            <div class="row justify-content-center">
                <div class="col-lg-7 col-md-10">
                    <div class="crust-card">
                        <div class="card-body" style="padding:36px;">
                            <div class="text-center mb-4">
                                <div style="width:80px;height:80px;background:var(--crust-light-gray);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
                                    <i class="fa-solid fa-magnifying-glass" style="font-size:32px;color:var(--crust-yellow-dark);"></i>
                                </div>
                                <h4 style="font-weight:800;">Enter your order number</h4>
                                <p style="color:#777;">Find your order using the order number from your confirmation email or receipt.</p>
                            </div>
                            <?php if ($error): ?>
                                <div class="alert alert-danger" role="alert" style="font-size:13px;">
                                    <i class="fa-solid fa-circle-exclamation me-2"></i><?php echo $error; ?>
                                </div>
                            <?php endif; ?>
                            <form method="get" action="<?php echo BASE_URL; ?>/customer/tracking.php" data-validate>
                                <div class="input-group input-group-lg mb-3">
                                    <label class="visually-hidden" for="order-number">Order number</label>
                                    <span class="input-group-text" style="background:var(--crust-light-gray);" aria-hidden="true"><i class="fa-solid fa-hashtag"></i></span>
                                    <input type="text" id="order-number" name="number" class="form-control form-control-lg" placeholder="e.g. ORD-20241202-AB12" data-rules="required" required autofocus value="<?php echo e($_GET['number'] ?? ''); ?>">
                                    <button type="submit" class="btn-crust" style="padding:0 24px;">Track</button>
                                </div>
                                <div data-error-for="number" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                            </form>
                            <?php if (is_customer_logged_in()): ?>
                                <div class="text-center mt-4" style="font-size:13px;color:#777;">
                                    <i class="fa-solid fa-user me-1"></i>
                                    Logged in as <strong><?php echo e(current_customer()['name']); ?></strong> &middot;
                                    <a href="<?php echo BASE_URL; ?>/customer/orders.php" style="color:var(--crust-yellow-dark);font-weight:600;">View all my orders</a>
                                </div>
                            <?php else: ?>
                                <div class="text-center mt-4" style="font-size:13px;color:#777;">
                                    <a href="<?php echo BASE_URL; ?>/customer/login.php" style="color:var(--crust-yellow-dark);font-weight:600;">Log in</a> to see all your orders in one place.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- Tracking detail -->
            <div class="row g-4">
                <!-- Left: status timeline -->
                <div class="col-lg-8">
                    <div class="crust-card mb-3">
                        <div class="card-header">
                            <h5><i class="fa-solid fa-route me-2" style="color:var(--crust-yellow-dark);"></i>Order Status</h5>
                            <span style="font-size:13px;color:#999;"><?php echo e($order['order_number']); ?></span>
                        </div>
                        <div class="card-body">
                            <!-- Big current status -->
                            <div class="text-center" style="background:var(--crust-light-gray);border-radius:14px;padding:24px;margin-bottom:24px;">
                                <div style="font-size:11px;color:#999;text-transform:uppercase;font-weight:600;letter-spacing:1px;">Current Status</div>
                                <div style="font-size:28px;font-weight:900;color:#111;margin:6px 0;">
                                    <?php if ($isCancelled): ?>
                                        <span style="color:var(--crust-danger);">Cancelled</span>
                                    <?php else: ?>
                                        <?php echo e(order_status_label($order['status'], $order['order_type'])); ?>
                                    <?php endif; ?>
                                </div>
                                <?php if (!$isCancelled && !$isComplete): ?>
                                    <div style="font-size:13px;color:#777;">
                                        <i class="fa-solid fa-clock me-1" style="color:var(--crust-yellow-dark);"></i>
                                        Estimated time: ~<?php echo $estimatedMinutes; ?> minutes from order placed
                                    </div>
                                <?php elseif ($isComplete): ?>
                                    <div style="font-size:13px;color:var(--crust-success);"><i class="fa-solid fa-circle-check me-1"></i> Order delivered. Thank you!</div>
                                <?php endif; ?>
                            </div>

                            <!-- Timeline -->
                            <?php if ($isCancelled): ?>
                                <div class="alert alert-danger" style="font-size:13px;">
                                    <i class="fa-solid fa-ban me-2"></i>
                                    This order was cancelled.
                                    <?php if (!empty($order['cancel_reason'])): ?>
                                        Reason: <?php echo e($order['cancel_reason']); ?>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <ul aria-label="Order progress" style="list-style:none;padding:0;margin:0;">
                                    <?php foreach ($timelineSteps as $i => $step):
                                        $done = $i <= $currentIdx;
                                        $isCurrent = $i === $currentIdx;
                                        $historyForStep = null;
                                        foreach ($history as $h) {
                                            if ($h['status'] === $step || ($legacyDeliveryComplete && $step === 'delivered' && $h['status'] === 'completed')) {
                                                $historyForStep = $h;
                                                break;
                                            }
                                        }
                                        $label = ORDER_STATUS_LABELS[$step] ?? ucfirst($step);
                                        if ($step === 'ready' && $order['order_type'] === 'delivery') $label = 'Ready for Delivery';
                                    ?>
                                        <li<?php echo $isCurrent ? ' aria-current="step"' : ''; ?> style="display:flex;gap:14px;padding-bottom:18px;position:relative;">
                                            <!-- connector -->
                                            <?php if ($i < count($timelineSteps) - 1): ?>
                                                <div aria-hidden="true" style="position:absolute;left:14px;top:30px;bottom:0;width:2px;background:<?php echo $done ? 'var(--crust-primary)' : '#e6e6e6'; ?>;"></div>
                                            <?php endif; ?>
                                            <!-- circle -->
                                            <div aria-hidden="true" style="width:30px;height:30px;border-radius:50%;background:<?php echo $done ? 'var(--crust-primary)' : '#fff'; ?>;border:2px solid <?php echo $done ? 'var(--crust-primary)' : '#e6e6e6'; ?>;display:flex;align-items:center;justify-content:center;flex-shrink:0;color:<?php echo $done ? '#fff' : 'var(--crust-text-muted)'; ?>;font-size:13px;font-weight:700;">
                                                <?php if ($done): ?><i class="fa-solid fa-check"></i><?php else: echo $i + 1; endif; ?>
                                            </div>
                                            <!-- content -->
                                            <div style="flex:1;padding-top:4px;">
                                                <div style="font-weight:<?php echo $isCurrent ? '800' : '600'; ?>;color:<?php echo $done ? '#111' : '#999'; ?>;">
                                                    <?php echo e($label); ?>
                                                    <?php if ($isCurrent): ?>
                                                        <span class="badge-status badge-warning ms-1">In progress</span>
                                                    <?php endif; ?>
                                                </div>
                                                <?php if ($historyForStep): ?>
                                                    <small style="color:#999;"><?php echo fmt_datetime($historyForStep['created_at']); ?>
                                                        <?php if (!empty($historyForStep['note'])): ?> &middot; <?php echo e($historyForStep['note']); ?><?php endif; ?>
                                                    </small>
                                                <?php elseif ($done): ?>
                                                    <small style="color:#999;">Completed</small>
                                                <?php else: ?>
                                                    <small style="color:#bbb;">Pending</small>
                                                <?php endif; ?>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Order items -->
                    <div class="crust-card">
                        <div class="card-header">
                            <h5><i class="fa-solid fa-utensils me-2" style="color:var(--crust-yellow-dark);"></i>Order Items (<?php echo count($items); ?>)</h5>
                        </div>
                        <div class="card-body p-0">
                            <table class="table-crust mb-0">
                                <thead>
                                    <tr>
                                        <th>Item</th>
                                        <th style="width:80px;text-align:center;">Qty</th>
                                        <th style="width:120px;text-align:right;">Price</th>
                                        <th style="width:120px;text-align:right;">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($items as $it): ?>
                                        <tr>
                                            <td>
                                                <div style="font-weight:600;"><?php echo e($it['food_name']); ?></div>
                                                <?php if (!empty($it['notes'])): ?>
                                                    <small style="color:#777;"><?php echo e($it['notes']); ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td style="text-align:center;"><?php echo (int)$it['quantity']; ?></td>
                                            <td style="text-align:right;"><?php echo money($it['price']); ?></td>
                                            <td style="text-align:right;font-weight:700;"><?php echo money($it['subtotal']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Right: order info -->
                <div class="col-lg-4">
                    <div class="crust-card mb-3">
                        <div class="card-header">
                            <h5><i class="fa-solid fa-info-circle me-2" style="color:var(--crust-yellow-dark);"></i>Order Info</h5>
                        </div>
                        <div class="card-body" style="font-size:13px;">
                            <div class="mb-2">
                                <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Order Number</div>
                                <div style="font-weight:700;color:#111;"><?php echo e($order['order_number']); ?></div>
                            </div>
                            <div class="mb-2">
                                <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Placed On</div>
                                <div><?php echo fmt_datetime($order['created_at']); ?></div>
                            </div>
                            <div class="mb-2">
                                <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Order Type</div>
                                <div>
                                    <i class="fa-solid fa-<?php echo $order['order_type']==='delivery'?'motorcycle':($order['order_type']==='takeaway'?'bag-shopping':'utensils'); ?> me-1" style="color:var(--crust-yellow-dark);"></i>
                                    <?php echo e(ORDER_TYPE_LABELS[$order['order_type']] ?? ucfirst($order['order_type'])); ?>
                                </div>
                            </div>
                            <?php if ($order['order_type'] === 'delivery' && !empty($order['delivery_address'])): ?>
                                <div class="mb-2">
                                    <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Delivery Address</div>
                                    <div><?php echo e($order['delivery_address']); ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($order['customer_name'])): ?>
                                <div class="mb-2">
                                    <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Customer</div>
                                    <div><?php echo e($order['customer_name']); ?> &middot; <?php echo e($order['customer_phone']); ?></div>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($order['special_instructions'])): ?>
                                <div class="mb-2">
                                    <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Instructions</div>
                                    <div style="font-style:italic;">"<?php echo e($order['special_instructions']); ?>"</div>
                                </div>
                            <?php endif; ?>
                            <div class="mb-2">
                                <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Payment</div>
                                <div>
                                    <?php echo e(ucfirst(str_replace('_',' ', $order['payment_method'] ?? 'cash'))); ?>
                                    &middot;
                                    <span class="badge-status badge-<?php echo $order['payment_status']==='paid'?'success':'warning'; ?>"><?php echo e(ucfirst($order['payment_status'])); ?></span>
                                </div>
                            </div>

                            <?php if ($delivery): ?>
                                <div class="mb-2">
                                    <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Delivery Status</div>
                                    <div>
                                        <span class="badge-status badge-info"><?php echo e(DELIVERY_STATUS_LABELS[$delivery['status']] ?? ucfirst($delivery['status'])); ?></span>
                                        <?php if (!empty($delivery['rider_name'])): ?>
                                            <div><small style="color:#999;">Rider: <?php echo e($delivery['rider_name']); ?></small></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Totals -->
                    <div class="crust-card">
                        <div class="card-header">
                            <h5><i class="fa-solid fa-calculator me-2" style="color:var(--crust-yellow-dark);"></i>Payment Summary</h5>
                        </div>
                        <div class="card-body" style="font-size:13px;">
                            <div class="d-flex justify-content-between mb-1"><span style="color:#777;">Subtotal</span><span><?php echo money($order['subtotal']); ?></span></div>
                            <?php if ((float)$order['delivery_charge'] > 0): ?>
                                <div class="d-flex justify-content-between mb-1"><span style="color:#777;">Delivery</span><span><?php echo money($order['delivery_charge']); ?></span></div>
                            <?php endif; ?>
                            <?php if ((float)$order['discount'] > 0): ?>
                                <div class="d-flex justify-content-between mb-1"><span style="color:var(--crust-danger);">Discount</span><span>- <?php echo money($order['discount']); ?></span></div>
                            <?php endif; ?>
                            <hr>
                            <div class="d-flex justify-content-between align-items-center">
                                <span style="font-weight:700;font-size:16px;">Total</span>
                                <span style="font-weight:900;font-size:20px;color:#111;"><?php echo money($order['total']); ?></span>
                            </div>
                        </div>
                    </div>

                    <a href="<?php echo BASE_URL; ?>/customer/tracking.php" class="btn-outline-crust w-100 mt-3" style="padding:10px;text-align:center;">
                        <i class="fa-solid fa-magnifying-glass"></i> Track Another Order
                    </a>
                    <?php if (is_customer_logged_in()): ?>
                        <a href="<?php echo BASE_URL; ?>/customer/orders.php" class="btn-crust-dark w-100 mt-2" style="padding:10px;text-align:center;">
                            <i class="fa-solid fa-list"></i> My All Orders
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/footer.php'; ?>
