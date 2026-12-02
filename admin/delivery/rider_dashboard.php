<?php
/**
 * CRUST FOOD - Rider dashboard.
 *
 * Simplified view for delivery staff. Shows all active deliveries
 * where a rider_id is set. Provides quick status update buttons.
 *
 * Permission: delivery.manage OR role 'delivery_staff'.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';

$canManage = can('delivery.manage');
$cu        = current_user();
$isRider   = $cu && in_array($cu['role_name'] ?? '', ['delivery_staff', 'delivery_rider'], true);
if (!$canManage && !$isRider) {
    http_response_code(403);
    die('<div style="font-family:sans-serif;text-align:center;padding:60px;">
          <h2>403 - Access Denied</h2>
          <p>You do not have permission to access the rider dashboard.</p>
          <a href="' . BASE_URL . '/admin/dashboard/">Back to Dashboard</a>
        </div>');
}

$pdo = db();

/* Optional rider filter for managers */
$filterRider = (int)($_GET['rider_id'] ?? 0);

$activeStatuses = ['assigned', 'picked_up', 'on_the_way'];
$inPlaceholders = implode(',', array_fill(0, count($activeStatuses), '?'));

$where  = ["d.status IN ($inPlaceholders)"];
$params = $activeStatuses;

if ($canManage && $filterRider > 0) {
    $where[]  = 'd.rider_id = ?';
    $params[] = $filterRider;
} elseif (!$canManage) {
    // Non-managers see only their own assigned deliveries (filter by their employee record if any).
    // We try to match by email first, then by name.
    $matchedRiderId = null;
    if (!empty($cu['email'])) {
        $rs = $pdo->prepare("SELECT id FROM employees WHERE role = 'Delivery Rider' AND email = ? LIMIT 1");
        $rs->execute([$cu['email']]);
        $row = $rs->fetch();
        if ($row) $matchedRiderId = (int)$row['id'];
    }
    if (!$matchedRiderId && !empty($cu['name'])) {
        $rs = $pdo->prepare("SELECT id FROM employees WHERE role = 'Delivery Rider' AND name = ? LIMIT 1");
        $rs->execute([$cu['name']]);
        $row = $rs->fetch();
        if ($row) $matchedRiderId = (int)$row['id'];
    }
    if ($matchedRiderId) {
        $where[]  = 'd.rider_id = ?';
        $params[] = $matchedRiderId;
    } else {
        // No matching employee record -> show nothing
        $where[]  = '1=0';
    }
}

$whereSql = implode(' AND ', $where);

$sql = "SELECT d.*, o.order_number, o.customer_name, o.customer_phone, o.total AS order_total,
               e.name AS rider_name, e.phone AS rider_phone
        FROM deliveries d
        JOIN orders o ON o.id = d.order_id
        LEFT JOIN employees e ON e.id = d.rider_id
        WHERE $whereSql
        ORDER BY d.updated_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$deliveries = $stmt->fetchAll();

/* Riders for filter dropdown (managers only) */
$riders = [];
if ($canManage) {
    $ridersStmt = $pdo->query("SELECT id, name FROM employees WHERE role = 'Delivery Rider' AND status = 'active' ORDER BY name ASC");
    $riders = $ridersStmt->fetchAll();
}

/* Stats */
$totalActive = count($deliveries);
$deliveredToday = (int)$pdo->query("SELECT COUNT(*) FROM deliveries WHERE status = 'delivered' AND DATE(delivered_at) = CURDATE()")->fetchColumn();
$waitingCount   = (int)$pdo->query("SELECT COUNT(*) FROM deliveries WHERE status = 'waiting'")->fetchColumn();

$deliveryStatusColor = [
    'waiting'    => 'secondary',
    'assigned'   => 'info',
    'picked_up'  => 'warning',
    'on_the_way' => 'primary',
    'delivered'  => 'success',
    'failed'     => 'danger',
];

// Suggested next status progression
$nextStatus = [
    'assigned'   => ['picked_up'],
    'picked_up'  => ['on_the_way'],
    'on_the_way' => ['delivered', 'failed'],
];

$page_title = 'Rider Dashboard';
$active     = 'delivery';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-route me-2 text-warning"></i>Rider Dashboard</h2>
        <p class="breadcrumb-mini">Active deliveries ready to be fulfilled</p>
    </div>
    <?php if ($canManage): ?>
    <a href="<?php echo BASE_URL; ?>/admin/delivery/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Full Delivery List</a>
    <?php endif; ?>
</div>

<!-- Stat cards -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-truck-fast"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $totalActive; ?></p><p class="stat-label">My Active Deliveries</p></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $deliveredToday; ?></p><p class="stat-label">Delivered Today</p></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-hourglass-half"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $waitingCount; ?></p><p class="stat-label">Awaiting Assignment</p></div>
        </div>
    </div>
</div>

<?php if ($canManage): ?>
<!-- Rider filter for managers -->
<form method="get" class="filter-bar">
    <div class="form-group">
        <label>Rider</label>
        <select name="rider_id" class="form-select" onchange="this.form.submit()">
            <option value="">All riders</option>
            <?php foreach ($riders as $r): ?>
                <option value="<?php echo (int)$r['id']; ?>" <?php echo $filterRider === (int)$r['id'] ? 'selected' : ''; ?>>
                    <?php echo e($r['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <a href="<?php echo BASE_URL; ?>/admin/delivery/rider_dashboard.php" class="btn-outline-crust">Reset</a>
    </div>
</form>
<?php endif; ?>

<!-- Active deliveries -->
<div class="crust-card">
    <div class="card-header">
        <h5><i class="fa-solid fa-list me-2 text-warning"></i>Active Deliveries</h5>
        <span class="badge-status badge-secondary"><?php echo count($deliveries); ?> record(s)</span>
    </div>
    <div class="card-body">
        <?php if (!$deliveries): ?>
            <div class="empty-state">
                <i class="fa-solid fa-motorcycle"></i>
                <h5>No active deliveries</h5>
                <p>All caught up! New assignments will appear here.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Address</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th class="text-end">Quick Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($deliveries as $d): ?>
                            <tr>
                                <td>
                                    <a href="<?php echo BASE_URL; ?>/admin/delivery/view.php?id=<?php echo (int)$d['id']; ?>" class="fw-600">
                                        <?php echo e($d['order_number']); ?>
                                    </a>
                                    <div><small class="text-muted">Charge: <?php echo money($d['charge']); ?></small></div>
                                </td>
                                <td><?php echo e($d['customer_name'] ?: 'Walk-in'); ?></td>
                                <td style="max-width:240px;"><?php echo e($d['address']); ?></td>
                                <td>
                                    <a href="tel:<?php echo e($d['customer_phone']); ?>"><?php echo e($d['customer_phone'] ?: '-'); ?></a>
                                </td>
                                <td>
                                    <span class="badge-status badge-<?php echo $deliveryStatusColor[$d['status']] ?? 'secondary'; ?>">
                                        <?php echo e(DELIVERY_STATUS_LABELS[$d['status']] ?? $d['status']); ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <?php $nexts = $nextStatus[$d['status']] ?? []; ?>
                                    <?php if ($nexts): ?>
                                        <?php foreach ($nexts as $ns): ?>
                                            <?php if ($ns === 'failed'): ?>
                                                <button type="button" class="action-btn danger"
                                                        data-bs-toggle="modal" data-bs-target="#failModal<?php echo (int)$d['id']; ?>"
                                                        title="Mark as Failed">
                                                    <i class="fa-solid fa-xmark"></i>
                                                </button>
                                                <!-- Fail Modal -->
                                                <div class="modal fade" id="failModal<?php echo (int)$d['id']; ?>" tabindex="-1">
                                                    <div class="modal-dialog">
                                                        <div class="modal-content">
                                                            <form method="post" action="<?php echo BASE_URL; ?>/admin/delivery/update_status.php">
                                                                <?php echo csrf_field(); ?>
                                                                <input type="hidden" name="delivery_id" value="<?php echo (int)$d['id']; ?>">
                                                                <input type="hidden" name="status" value="failed">
                                                                <div class="modal-header">
                                                                    <h5 class="modal-title"><i class="fa-solid fa-circle-xmark text-danger me-2"></i>Mark Delivery as Failed</h5>
                                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                                </div>
                                                                <div class="modal-body">
                                                                    <label class="form-label">Reason <span class="required">*</span></label>
                                                                    <textarea name="note" class="form-control" rows="3" required
                                                                              placeholder="e.g. customer not reachable, wrong address"></textarea>
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn-outline-crust" data-bs-dismiss="modal">Cancel</button>
                                                                    <button type="submit" class="btn btn-danger">Confirm Failure</button>
                                                                </div>
                                                            </form>
                                                        </div>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <form method="post" action="<?php echo BASE_URL; ?>/admin/delivery/update_status.php" style="display:inline;">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="delivery_id" value="<?php echo (int)$d['id']; ?>">
                                                    <input type="hidden" name="status" value="<?php echo e($ns); ?>">
                                                    <button type="submit" class="action-btn" title="Mark as <?php echo e(DELIVERY_STATUS_LABELS[$ns]); ?>">
                                                        <i class="fa-solid fa-<?php
                                                            echo ['picked_up'=>'box','on_the_way'=>'truck-fast','delivered'=>'circle-check'][$ns] ?? 'arrow-right';
                                                        ?>"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span class="text-muted fs-7">—</span>
                                    <?php endif; ?>
                                    <a href="<?php echo BASE_URL; ?>/admin/delivery/view.php?id=<?php echo (int)$d['id']; ?>"
                                       class="action-btn" title="View details"><i class="fa-solid fa-eye"></i></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
