<?php
/**
 * CRUST FOOD - Customer order history.
 * Lists all orders placed by the logged-in customer.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/constants.php';

/* ---- Guard: must be logged in ---- */
if (!is_customer_logged_in()) {
    set_flash('info', 'Please log in to view your orders.');
    redirect(BASE_URL . '/customer/login.php?redirect=' . urlencode(BASE_URL . '/customer/orders.php'));
}

$pdo  = db();
$cust = current_customer();

/* Fetch all orders for this customer, newest first */
$stmt = $pdo->prepare(
    "SELECT o.*,
            (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS item_count
     FROM orders o
     WHERE o.customer_id = ?
     ORDER BY o.created_at DESC"
);
$stmt->execute([$cust['id']]);
$orders = $stmt->fetchAll();

$page_title = 'My Orders';
$active_page = 'orders';
require __DIR__ . '/header.php';
?>

<!-- Page header -->
<section style="background:linear-gradient(135deg,#111 0%,#292929 100%);color:#fff;padding:32px 0;">
    <div class="container">
        <h1 style="font-weight:900;font-size:30px;margin:0;">
            <i class="fa-solid fa-receipt me-2" style="color:var(--crust-highlight);" aria-hidden="true"></i>
            My <span style="color:var(--crust-highlight);">Orders</span>
        </h1>
        <p style="color:#c5c5c5;margin:6px 0 0;">Track all your past and current orders in one place.</p>
    </div>
</section>

<section style="padding:30px 0;">
    <div class="container">
        <?php if (empty($orders)): ?>
            <div class="crust-card">
                <div class="empty-state" style="padding:60px 20px;">
                    <i class="fa-solid fa-box-open"></i>
                    <h4>No orders yet</h4>
                    <p>You haven't placed any order. Let's get started!</p>
                    <a href="<?php echo BASE_URL; ?>/customer/menu.php" class="btn-crust mt-3" style="padding:12px 26px;">
                        <i class="fa-solid fa-utensils"></i> Browse Menu
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <p class="mb-0" style="color:#777;">Showing <strong><?php echo count($orders); ?></strong> order<?php echo count($orders) !== 1 ? 's' : ''; ?>.</p>
                <a href="<?php echo BASE_URL; ?>/customer/tracking.php" class="btn-outline-crust btn-sm">
                    <i class="fa-solid fa-magnifying-glass"></i> Track by Order Number
                </a>
            </div>

            <div class="row g-3">
                <?php foreach ($orders as $o):
                    $statusColor = ORDER_STATUS_COLORS[$o['status']] ?? 'secondary';
                    $typeLabel   = ORDER_TYPE_LABELS[$o['order_type']] ?? $o['order_type'];
                ?>
                    <div class="col-12">
                        <div class="crust-card" style="overflow:hidden;">
                            <div class="card-body p-0">
                                <div class="row g-0 align-items-center">
                                    <!-- Order # & date -->
                                    <div class="col-md-4 p-3">
                                        <div style="font-weight:800;color:#111;font-size:15px;"><?php echo e($o['order_number']); ?></div>
                                        <div style="color:#999;font-size:12px;">
                                            <i class="fa-regular fa-calendar" aria-hidden="true"></i> <?php echo fmt_datetime($o['created_at']); ?>
                                        </div>
                                        <div style="color:#999;font-size:12px;margin-top:2px;">
                                            <i class="fa-solid fa-<?php echo $o['order_type']==='delivery'?'motorcycle':($o['order_type']==='takeaway'?'bag-shopping':'utensils'); ?>" aria-hidden="true"></i>
                                            <?php echo e($typeLabel); ?>
                                            &middot; <?php echo e(ucfirst(str_replace('_',' ', $o['payment_method']))); ?>
                                        </div>
                                    </div>

                                    <!-- Items & total -->
                                    <div class="col-md-3 p-3 text-md-center">
                                        <div style="font-size:11px;color:#999;text-transform:uppercase;font-weight:600;">Items</div>
                                        <div style="font-weight:700;color:#111;font-size:16px;"><?php echo (int)$o['item_count']; ?></div>
                                    </div>
                                    <div class="col-md-2 p-3 text-md-center">
                                        <div style="font-size:11px;color:#999;text-transform:uppercase;font-weight:600;">Total</div>
                                        <div style="font-weight:800;color:#111;font-size:16px;"><?php echo money($o['total']); ?></div>
                                    </div>

                                    <!-- Status -->
                                    <div class="col-md-2 p-3 text-md-center">
                                        <div style="font-size:11px;color:#999;text-transform:uppercase;font-weight:600;">Status</div>
                                        <span class="badge-status badge-<?php echo e($statusColor); ?>">
                                            <?php echo e(order_status_label($o['status'], $o['order_type'])); ?>
                                        </span>
                                    </div>

                                    <!-- Track button -->
                                    <div class="col-md-1 p-3 text-end">
                                        <div class="d-flex gap-1 justify-content-end">
                                            <a href="<?php echo BASE_URL; ?>/customer/receipt.php?id=<?php echo (int)$o['id']; ?>" class="btn-outline-crust btn-sm" aria-label="View receipt for order <?php echo e($o['order_number']); ?>" style="padding:8px 10px;">
                                                <i class="fa-solid fa-receipt" aria-hidden="true"></i>
                                            </a>
                                            <a href="<?php echo BASE_URL; ?>/customer/tracking.php?id=<?php echo (int)$o['id']; ?>" class="btn-crust btn-sm" aria-label="Track order <?php echo e($o['order_number']); ?>" style="padding:8px 10px;">
                                                <i class="fa-solid fa-location-arrow" aria-hidden="true"></i>
                                            </a>
                                        </div>
                                    </div>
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
