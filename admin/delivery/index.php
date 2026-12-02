<?php
/**
 * CRUST FOOD - Delivery list.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'delivery.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Filters
 +----------------------------------------------------------------*/
$where  = [];
$params = [];

$status = $_GET['status'] ?? '';
if ($status !== '' && in_array($status, DELIVERY_STATUSES, true)) {
    $where[]  = 'd.status = ?';
    $params[] = $status;
}

$riderId = (int)($_GET['rider_id'] ?? 0);
if ($riderId > 0) {
    $where[]  = 'd.rider_id = ?';
    $params[] = $riderId;
} elseif ($riderId === -1) {
    // Special value: unassigned
    $where[] = 'd.rider_id IS NULL';
}

$date = $_GET['date'] ?? '';
if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $where[]  = 'DATE(d.created_at) = ?';
    $params[] = $date;
}

$whereSql = $where ? implode(' AND ', $where) : '1=1';

/* Pagination */
$perPage = 20;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM deliveries d WHERE $whereSql");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPage = max(1, (int)ceil($totalRows / $perPage));

$sql = "SELECT d.*, o.order_number, o.customer_name, o.customer_phone, o.total AS order_total,
               e.name AS rider_name
        FROM deliveries d
        JOIN orders o ON o.id = d.order_id
        LEFT JOIN employees e ON e.id = d.rider_id
        WHERE $whereSql
        ORDER BY d.created_at DESC
        LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$deliveries = $stmt->fetchAll();

/* Riders for filter dropdown */
$ridersStmt = $pdo->query("SELECT id, name FROM employees WHERE role = 'Delivery Rider' AND status = 'active' ORDER BY name ASC");
$riders = $ridersStmt->fetchAll();

/* Stats */
$activeDeliveries = (int)$pdo->query("SELECT COUNT(*) FROM deliveries WHERE status IN ('waiting','assigned','picked_up','on_the_way')")->fetchColumn();
$deliveredToday   = (int)$pdo->query("SELECT COUNT(*) FROM deliveries WHERE status = 'delivered' AND DATE(delivered_at) = CURDATE()")->fetchColumn();
$failedToday      = (int)$pdo->query("SELECT COUNT(*) FROM deliveries WHERE status = 'failed' AND DATE(updated_at) = CURDATE()")->fetchColumn();
$totalCharges     = (float)$pdo->query("SELECT COALESCE(SUM(charge),0) FROM deliveries WHERE status = 'delivered'")->fetchColumn();

$deliveryStatusColor = [
    'waiting'    => 'secondary',
    'assigned'   => 'info',
    'picked_up'  => 'warning',
    'on_the_way' => 'primary',
    'delivered'  => 'success',
    'failed'     => 'danger',
];

$page_title = 'Delivery';
$active     = 'delivery';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-motorcycle me-2 text-warning"></i>Delivery</h2>
        <p class="breadcrumb-mini">Manage delivery orders &amp; rider assignments</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo BASE_URL; ?>/admin/delivery/rider_dashboard.php" class="btn-crust-dark">
            <i class="fa-solid fa-route"></i> Rider Dashboard
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/orders/create.php" class="btn-crust">
            <i class="fa-solid fa-plus"></i> New Order
        </a>
    </div>
</div>

<!-- Stat cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-truck-fast"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $activeDeliveries; ?></p><p class="stat-label">Active Deliveries</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $deliveredToday; ?></p><p class="stat-label">Delivered Today</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-circle-xmark"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $failedToday; ?></p><p class="stat-label">Failed Today</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-purple-soft"><i class="fa-solid fa-sack-dollar"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($totalCharges); ?></p><p class="stat-label">Total Charges (Delivered)</p></div>
        </div>
    </div>
</div>

<!-- Filter bar -->
<form method="get" class="filter-bar">
    <div class="form-group">
        <label>Status</label>
        <select name="status" class="form-select">
            <option value="">All</option>
            <?php foreach (DELIVERY_STATUSES as $s): ?>
                <option value="<?php echo e($s); ?>" <?php echo $status === $s ? 'selected' : ''; ?>>
                    <?php echo e(DELIVERY_STATUS_LABELS[$s]); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Rider</label>
        <select name="rider_id" class="form-select">
            <option value="">All</option>
            <option value="-1" <?php echo $riderId === -1 ? 'selected' : ''; ?>>Unassigned</option>
            <?php foreach ($riders as $r): ?>
                <option value="<?php echo (int)$r['id']; ?>" <?php echo $riderId === (int)$r['id'] ? 'selected' : ''; ?>>
                    <?php echo e($r['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Date</label>
        <input type="date" name="date" class="form-control" value="<?php echo e($date); ?>">
    </div>
    <div class="form-group">
        <button type="submit" class="btn-crust"><i class="fa-solid fa-filter"></i> Filter</button>
    </div>
    <div class="form-group">
        <a href="<?php echo BASE_URL; ?>/admin/delivery/" class="btn-outline-crust">Reset</a>
    </div>
</form>

<!-- Table -->
<div class="crust-card">
    <div class="card-body">
        <?php if (!$deliveries): ?>
            <div class="empty-state">
                <i class="fa-solid fa-motorcycle"></i>
                <h5>No deliveries found</h5>
                <p>Delivery records are created automatically when delivery orders are placed.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Address</th>
                            <th>Rider</th>
                            <th class="text-end">Charge</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($deliveries as $d): ?>
                            <tr>
                                <td>
                                    <a href="<?php echo BASE_URL; ?>/admin/delivery/view.php?id=<?php echo (int)$d['id']; ?>" class="fw-600">
                                        <?php echo e($d['order_number']); ?>
                                    </a>
                                </td>
                                <td>
                                    <div><?php echo e($d['customer_name'] ?: 'Walk-in'); ?></div>
                                    <small class="text-muted"><?php echo e($d['customer_phone'] ?: '-'); ?></small>
                                </td>
                                <td>
                                    <span class="fs-7"><?php echo e(mb_strimwidth($d['address'], 0, 50, '…')); ?></span>
                                </td>
                                <td>
                                    <?php if (!empty($d['rider_name'])): ?>
                                        <span class="badge-status badge-info"><?php echo e($d['rider_name']); ?></span>
                                    <?php else: ?>
                                        <span class="text-danger">Unassigned</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-600"><?php echo money($d['charge']); ?></td>
                                <td>
                                    <span class="badge-status badge-<?php echo $deliveryStatusColor[$d['status']] ?? 'secondary'; ?>">
                                        <?php echo e(DELIVERY_STATUS_LABELS[$d['status']] ?? $d['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div><?php echo e(fmt_date($d['created_at'])); ?></div>
                                    <small class="text-muted"><?php echo e(date('h:i A', strtotime($d['created_at']))); ?></small>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo BASE_URL; ?>/admin/delivery/view.php?id=<?php echo (int)$d['id']; ?>"
                                       class="action-btn" title="View"><i class="fa-solid fa-eye"></i></a>
                                    <?php if (empty($d['rider_id'])): ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/delivery/view.php?id=<?php echo (int)$d['id']; ?>#assign"
                                           class="action-btn" title="Assign Rider"><i class="fa-solid fa-user-plus"></i></a>
                                    <?php endif; ?>
                                    <?php if (!in_array($d['status'], ['delivered', 'failed'], true)): ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/delivery/view.php?id=<?php echo (int)$d['id']; ?>#status"
                                           class="action-btn" title="Update Status"><i class="fa-solid fa-bolt"></i></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPage > 1): ?>
                <?php
                $queryParams = $_GET;
                unset($queryParams['page']);
                $baseQs = http_build_query($queryParams);
                ?>
                <ul class="pagination-crust">
                    <?php if ($page > 1): ?>
                        <li><a href="?<?php echo $baseQs ? $baseQs . '&page=' . ($page - 1) : 'page=' . ($page - 1); ?>">&laquo; Prev</a></li>
                    <?php endif; ?>
                    <?php for ($i = 1; $i <= $totalPage; $i++): ?>
                        <li class="<?php echo $i === $page ? 'active' : ''; ?>">
                            <a href="?<?php echo $baseQs ? $baseQs . '&page=' . $i : 'page=' . $i; ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    <?php if ($page < $totalPage): ?>
                        <li><a href="?<?php echo $baseQs ? $baseQs . '&page=' . ($page + 1) : 'page=' . ($page + 1); ?>">Next &raquo;</a></li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
