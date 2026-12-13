<?php
/**
 * CRUST FOOD - Purchases list.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'purchases.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Filters
 +----------------------------------------------------------------*/
$search   = trim($_GET['search'] ?? '');
$suppF    = (int)($_GET['supplier_id'] ?? 0);
$statusF  = trim($_GET['status'] ?? '');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo   = trim($_GET['date_to'] ?? '');

$where  = [];
$params = [];
if ($search !== '') {
    $where[]  = 'p.purchase_number LIKE ?';
    $params[] = '%' . $search . '%';
}
if ($suppF > 0) {
    $where[]  = 'p.supplier_id = ?';
    $params[] = $suppF;
}
if (in_array($statusF, ['pending', 'received', 'cancelled'], true)) {
    $where[]  = 'p.status = ?';
    $params[] = $statusF;
}
if ($dateFrom !== '') {
    $where[]  = 'DATE(p.created_at) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[]  = 'DATE(p.created_at) <= ?';
    $params[] = $dateTo;
}
$whereSql = $where ? implode(' AND ', $where) : '1=1';

$sql = "SELECT p.*, s.name AS supplier_name,
               (SELECT COUNT(*) FROM purchase_items pi WHERE pi.purchase_id = p.id) AS item_count
        FROM purchases p
        JOIN suppliers s ON s.id = p.supplier_id
        WHERE $whereSql
        ORDER BY p.created_at DESC, p.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$purchases = $stmt->fetchAll();

/* Suppliers for filter */
$suppliers = $pdo->query("SELECT id, name FROM suppliers ORDER BY name ASC")->fetchAll();

/* Stats */
$totalPurchases  = count_rows('purchases');
$thisMonthCnt    = (int)$pdo->query("SELECT COUNT(*) FROM purchases WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())")->fetchColumn();
$pendingCnt      = count_rows('purchases', "status = 'pending'");
$totalValue      = (float)$pdo->query("SELECT COALESCE(SUM(total), 0) FROM purchases WHERE status <> 'cancelled'")->fetchColumn();

$statusLabels = [
    'pending'   => 'Pending',
    'received'  => 'Received',
    'cancelled' => 'Cancelled',
];
$statusColors = [
    'pending'   => 'warning',
    'received'  => 'success',
    'cancelled' => 'danger',
];

$page_title = 'Purchases';
$active     = 'purchases';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-cart-shopping me-2 text-warning"></i>Purchases</h2>
        <p class="breadcrumb-mini">Dashboard / Purchases</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/purchases/create.php" class="btn-crust">
        <i class="fa-solid fa-plus"></i> New Purchase
    </a>
</div>

<!-- Stats -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-cart-shopping"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $totalPurchases; ?></p><p class="stat-label">Total Purchases</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-calendar"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $thisMonthCnt; ?></p><p class="stat-label">This Month</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-hourglass-half"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $pendingCnt; ?></p><p class="stat-label">Pending</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-coins"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($totalValue); ?></p><p class="stat-label">Total Value</p></div>
        </div>
    </div>
</div>

<!-- Filter bar -->
<div class="crust-card mb-4">
    <div class="card-body">
        <form method="GET" class="filter-bar d-flex flex-wrap gap-3 align-items-end">
            <div class="form-group flex-grow-1" style="min-width:200px;">
                <label class="form-label">Search (Purchase #)</label>
                <input type="text" name="search" class="form-control"
                       placeholder="PUR-..."
                       value="<?php echo e($search); ?>">
            </div>
            <div class="form-group" style="min-width:200px;">
                <label class="form-label">Supplier</label>
                <select name="supplier_id" class="form-select">
                    <option value="0">All suppliers</option>
                    <?php foreach ($suppliers as $s): ?>
                        <option value="<?php echo (int)$s['id']; ?>"
                            <?php echo $suppF === (int)$s['id'] ? 'selected' : ''; ?>>
                            <?php echo e($s['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="min-width:150px;">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="">All</option>
                    <?php foreach ($statusLabels as $k => $v): ?>
                        <option value="<?php echo e($k); ?>" <?php echo $statusF === $k ? 'selected' : ''; ?>><?php echo e($v); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="min-width:150px;">
                <label class="form-label">From Date</label>
                <input type="date" name="date_from" class="form-control" value="<?php echo e($dateFrom); ?>">
            </div>
            <div class="form-group" style="min-width:150px;">
                <label class="form-label">To Date</label>
                <input type="date" name="date_to" class="form-control" value="<?php echo e($dateTo); ?>">
            </div>
            <div class="form-group d-flex gap-2">
                <button type="submit" class="btn-crust-dark"><i class="fa-solid fa-filter"></i> Filter</button>
                <a href="<?php echo BASE_URL; ?>/admin/purchases/" class="btn-outline-crust"><i class="fa-solid fa-rotate-left"></i> Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Purchases table -->
<div class="crust-card">
    <div class="card-header">
        <h5><i class="fa-solid fa-list me-2 text-warning"></i>All Purchases (<?php echo count($purchases); ?>)</h5>
    </div>
    <div class="card-body">
        <?php if (!$purchases): ?>
            <div class="empty-state">
                <i class="fa-solid fa-cart-shopping"></i>
                <h5>No purchases found</h5>
                <p>Create your first purchase order to start tracking stock inflow.</p>
                <a href="<?php echo BASE_URL; ?>/admin/purchases/create.php" class="btn-crust mt-2"><i class="fa-solid fa-plus"></i> New Purchase</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th>Purchase #</th>
                            <th>Supplier</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Paid</th>
                            <th>Due</th>
                            <th>Payment Status</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th class="text-end" style="width:170px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($purchases as $p):
                            $due = max(0, round((float)$p['total'] - (float)$p['paid'], 2));
                            $paymentStatus = purchase_payment_status((float)$p['total'], (float)$p['paid']);
                        ?>
                            <tr>
                                <td class="fw-600"><?php echo e($p['purchase_number']); ?></td>
                                <td><?php echo e($p['supplier_name']); ?></td>
                                <td><?php echo (int)$p['item_count']; ?></td>
                                <td class="fw-600"><?php echo money($p['total']); ?></td>
                                <td><?php echo money($p['paid']); ?></td>
                                <td <?php echo $due > 0 ? 'class="text-danger fw-600"' : ''; ?>><?php echo money($due); ?></td>
                                <td>
                                    <span class="badge-status badge-<?php echo PURCHASE_PAYMENT_STATUS_COLORS[$paymentStatus]; ?>">
                                        <?php echo e(PURCHASE_PAYMENT_STATUS_LABELS[$paymentStatus]); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge-status badge-<?php echo $statusColors[$p['status']] ?? 'secondary'; ?>">
                                        <?php echo e($statusLabels[$p['status']] ?? $p['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo e(fmt_date($p['created_at'])); ?></td>
                                <td class="text-end">
                                    <a href="<?php echo BASE_URL; ?>/admin/purchases/view.php?id=<?php echo (int)$p['id']; ?>"
                                       class="action-btn" title="View"><i class="fa-solid fa-eye"></i></a>
                                    <?php if ($p['status'] === 'pending'): ?>
                                        <form method="POST" action="<?php echo BASE_URL; ?>/admin/purchases/receive.php"
                                              class="d-inline" style="display:inline!important;"
                                              onsubmit="return confirm('Receive this purchase? Stock will be added to inventory and supplier outstanding balance updated.');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                            <button type="submit" class="action-btn" title="Receive Stock" style="color:var(--crust-success);">
                                                <i class="fa-solid fa-truck-ramp-box"></i>
                                            </button>
                                        </form>
                                        <a href="<?php echo BASE_URL; ?>/admin/purchases/edit.php?id=<?php echo (int)$p['id']; ?>"
                                           class="action-btn" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                        <form method="POST" action="<?php echo BASE_URL; ?>/admin/purchases/delete.php"
                                              class="d-inline" style="display:inline!important;">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                            <button type="submit" class="action-btn danger" title="Delete" data-confirm="Delete this purchase?">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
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
