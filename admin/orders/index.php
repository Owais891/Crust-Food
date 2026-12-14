<?php
/**
 * CRUST FOOD - Orders list.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'orders.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Build filter SQL
 +----------------------------------------------------------------*/
$where  = [];
$params = [];

$status = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
if ($status === 'fulfilled') {
    $where[] = "o.status IN ('completed','delivered')";
} elseif ($status !== '' && in_array($status, ORDER_STATUSES, true)) {
    $where[]      = 'o.status = ?';
    $params[]     = $status;
}

$type = $_GET['order_type'] ?? '';
if ($type !== '' && array_key_exists($type, ORDER_TYPE_LABELS)) {
    $where[]      = 'o.order_type = ?';
    $params[]     = $type;
}

$search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $where[]      = '(o.order_number LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ?)';
    $like         = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}

$dateFrom = $_GET['date_from'] ?? '';
if ($dateFrom !== '') {
    $where[]      = 'DATE(o.created_at) >= ?';
    $params[]     = $dateFrom;
}

$dateTo = $_GET['date_to'] ?? '';
if ($dateTo !== '') {
    $where[]      = 'DATE(o.created_at) <= ?';
    $params[]     = $dateTo;
}

$whereSql = $where ? implode(' AND ', $where) : '1=1';

/* ----------------------------------------------------------------
 |  Pagination
 +----------------------------------------------------------------*/
$perPage = 20;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM orders o WHERE $whereSql");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPage = max(1, (int)ceil($totalRows / $perPage));

/* ----------------------------------------------------------------
 |  Fetch rows
 +----------------------------------------------------------------*/
$sql = "SELECT o.*,
            (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS items_count
        FROM orders o
        WHERE $whereSql
        ORDER BY o.created_at DESC
        LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

/* ----------------------------------------------------------------
 |  Quick stats
 +----------------------------------------------------------------*/
$pendingCount   = count_rows('orders', "status = 'pending'");
$preparingCount = count_rows('orders', "status IN ('confirmed','preparing')");
$todayRevenue   = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE DATE(created_at) = CURDATE() AND status IN ('completed','delivered')")->fetchColumn();

$page_title = 'Orders';
$active     = 'orders';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-receipt text-warning me-2"></i>Orders</h2>
        <p class="breadcrumb-mini">Manage all customer orders</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/orders/create.php" class="btn-crust">
        <i class="fa-solid fa-plus"></i> New Order
    </a>
</div>

<!-- Stat cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-receipt"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $totalRows; ?></p><p class="stat-label">Filtered Orders</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-hourglass-half"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $pendingCount; ?></p><p class="stat-label">Pending</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-utensils"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $preparingCount; ?></p><p class="stat-label">In Kitchen</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-sack-dollar"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($todayRevenue); ?></p><p class="stat-label">Today's Revenue</p></div>
        </div>
    </div>
</div>

<!-- Filter bar -->
<form method="get" class="filter-bar" aria-label="Filter orders">
    <div class="form-group">
        <label for="filter-status">Status</label>
        <select id="filter-status" name="status" class="form-select">
            <option value="">All statuses</option>
            <option value="fulfilled" <?php echo $status === 'fulfilled' ? 'selected' : ''; ?>>Completed / Delivered</option>
            <?php foreach (ORDER_STATUSES as $s): ?>
                <option value="<?php echo e($s); ?>" <?php echo $status === $s ? 'selected' : ''; ?>>
                    <?php echo e(ORDER_STATUS_LABELS[$s]); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label for="filter-order-type">Order Type</label>
        <select id="filter-order-type" name="order_type" class="form-select">
            <option value="">All types</option>
            <?php foreach (ORDER_TYPE_LABELS as $key => $label): ?>
                <option value="<?php echo e($key); ?>" <?php echo $type === $key ? 'selected' : ''; ?>>
                    <?php echo e($label); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group" style="min-width:220px;">
        <label for="filter-search">Search</label>
        <input type="search" id="filter-search" name="search" class="form-control" placeholder="Order #, customer, phone"
               value="<?php echo e($search); ?>">
    </div>
    <div class="form-group">
        <label for="filter-date-from">From</label>
        <input type="date" id="filter-date-from" name="date_from" class="form-control" value="<?php echo e($dateFrom); ?>">
    </div>
    <div class="form-group">
        <label for="filter-date-to">To</label>
        <input type="date" id="filter-date-to" name="date_to" class="form-control" value="<?php echo e($dateTo); ?>">
    </div>
    <div class="form-group">
        <button type="submit" class="btn-crust"><i class="fa-solid fa-filter"></i> Filter</button>
    </div>
    <div class="form-group">
        <a href="<?php echo BASE_URL; ?>/admin/orders/" class="btn-outline-crust">Reset</a>
    </div>
</form>

<!-- Orders table -->
<div class="crust-card">
    <div class="card-body">
        <?php if (!$orders): ?>
            <div class="empty-state">
                <i class="fa-solid fa-receipt"></i>
                <h5>No orders found</h5>
                <p>Try adjusting your filters or create a new order.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <caption class="visually-hidden">Orders matching the selected filters</caption>
                    <thead>
                        <tr>
                            <th scope="col">Order #</th>
                            <th scope="col">Customer</th>
                            <th scope="col">Type</th>
                            <th scope="col">Items</th>
                            <th scope="col">Total</th>
                            <th scope="col">Payment</th>
                            <th scope="col">Status</th>
                            <th scope="col">Date</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $o): ?>
                            <tr>
                                <td>
                                    <a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$o['id']; ?>" class="fw-600">
                                        <?php echo e($o['order_number']); ?>
                                    </a>
                                </td>
                                <td>
                                    <div><?php echo e($o['customer_name'] ?: 'Walk-in'); ?></div>
                                    <small class="text-muted"><?php echo e($o['customer_phone'] ?: '-'); ?></small>
                                </td>
                                <td>
                                    <span class="badge-status badge-info">
                                        <?php echo e(ORDER_TYPE_LABELS[$o['order_type']] ?? $o['order_type']); ?>
                                    </span>
                                </td>
                                <td><?php echo (int)$o['items_count']; ?></td>
                                <td class="fw-600"><?php echo money($o['total']); ?></td>
                                <td>
                                    <?php
                                    $payColor = ['paid' => 'success', 'failed' => 'danger', 'refunded' => 'secondary'];
                                    ?>
                                    <span class="badge-status badge-<?php echo $payColor[$o['payment_status']] ?? 'secondary'; ?>">
                                        <?php echo e(PAYMENT_STATUS_LABELS[$o['payment_status']] ?? $o['payment_status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge-status badge-<?php echo ORDER_STATUS_COLORS[$o['status']] ?? 'secondary'; ?>">
                                        <?php echo e(order_status_label($o['status'], $o['order_type'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <div><?php echo e(fmt_date($o['created_at'])); ?></div>
                                    <small class="text-muted"><?php echo e(date('h:i A', strtotime($o['created_at']))); ?></small>
                                </td>
                                <td>
                                    <a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$o['id']; ?>"
                                       class="action-btn" aria-label="View order <?php echo e($o['order_number']); ?>"><i class="fa-solid fa-eye" aria-hidden="true"></i></a>
                                    <a href="<?php echo BASE_URL; ?>/admin/orders/print.php?id=<?php echo (int)$o['id']; ?>"
                                       class="action-btn" aria-label="Print order <?php echo e($o['order_number']); ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-print" aria-hidden="true"></i></a>
                                    <?php if ($o['status'] === 'pending'): ?>
                                        <form method="post" action="<?php echo BASE_URL; ?>/admin/orders/delete.php"
                                              onsubmit="const reason=prompt('Cancellation reason:'); if(!reason || !reason.trim()) return false; this.querySelector('[name=cancel_reason]').value=reason;"
                                              style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                                            <input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>">
                                            <input type="hidden" name="cancel_reason" value="">
                                            <button type="submit" class="action-btn danger" aria-label="Cancel order <?php echo e($o['order_number']); ?>" title="Cancel order">
                                               <i class="fa-solid fa-ban" aria-hidden="true"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($totalPage > 1): ?>
                <?php
                $queryParams = $_GET;
                unset($queryParams['page']);
                $baseQs = http_build_query($queryParams);
                ?>
                <nav aria-label="Order pages"><ul class="pagination-crust">
                    <?php if ($page > 1): ?>
                        <li><a href="?<?php echo $baseQs ? $baseQs . '&page=' . ($page - 1) : 'page=' . ($page - 1); ?>">&laquo; Prev</a></li>
                    <?php endif; ?>
                    <?php for ($i = 1; $i <= $totalPage; $i++): ?>
                        <li class="<?php echo $i === $page ? 'active' : ''; ?>">
                            <a href="?<?php echo $baseQs ? $baseQs . '&page=' . $i : 'page=' . $i; ?>" <?php echo $i === $page ? 'aria-current="page"' : ''; ?>><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    <?php if ($page < $totalPage): ?>
                        <li><a href="?<?php echo $baseQs ? $baseQs . '&page=' . ($page + 1) : 'page=' . ($page + 1); ?>">Next &raquo;</a></li>
                    <?php endif; ?>
                </ul></nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
