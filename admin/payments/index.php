<?php
/**
 * CRUST FOOD - Payments list.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'payments.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Filters
 +----------------------------------------------------------------*/
$where  = [];
$params = [];

$method = $_GET['method'] ?? '';
if ($method !== '' && in_array($method, PAYMENT_METHODS, true)) {
    $where[]  = 'p.method = ?';
    $params[] = $method;
}

$status = $_GET['status'] ?? '';
if ($status !== '' && array_key_exists($status, PAYMENT_STATUS_LABELS)) {
    $where[]  = 'p.status = ?';
    $params[] = $status;
}

$search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $where[]  = '(p.payment_number LIKE ? OR o.order_number LIKE ? OR p.reference LIKE ?)';
    $like     = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}

$dateFrom = $_GET['date_from'] ?? '';
if ($dateFrom !== '') {
    $where[]  = 'DATE(p.created_at) >= ?';
    $params[] = $dateFrom;
}
$dateTo = $_GET['date_to'] ?? '';
if ($dateTo !== '') {
    $where[]  = 'DATE(p.created_at) <= ?';
    $params[] = $dateTo;
}

$whereSql = $where ? implode(' AND ', $where) : '1=1';

/* Pagination */
$perPage = 20;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM payments p JOIN orders o ON o.id = p.order_id WHERE $whereSql"
);
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$sql = "SELECT p.*, o.order_number, o.customer_name, o.total AS order_total
        FROM payments p
        JOIN orders o ON o.id = p.order_id
        WHERE $whereSql
        ORDER BY p.created_at DESC
        LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();

/* Stat cards */
$paidToday = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'paid' AND DATE(created_at) = CURDATE()")->fetchColumn();
$pending   = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'pending'")->fetchColumn();
$refunded  = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'refunded'")->fetchColumn();

$page_title = 'Payments';
$active     = 'payments';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-money-bill-wave text-warning me-2"></i>Payments</h2>
        <p class="breadcrumb-mini">Track every payment received</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/payments/create.php" class="btn-crust">
        <i class="fa-solid fa-plus"></i> Record Payment
    </a>
</div>

<!-- Stats -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-sack-dollar"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($paidToday); ?></p><p class="stat-label">Paid Today</p></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-hourglass-half"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($pending); ?></p><p class="stat-label">Pending</p></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-rotate-left"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($refunded); ?></p><p class="stat-label">Refunded</p></div>
        </div>
    </div>
</div>

<!-- Filter bar -->
<form method="get" class="filter-bar">
    <div class="form-group">
        <label>Method</label>
        <select name="method" class="form-select">
            <option value="">All methods</option>
            <?php foreach (PAYMENT_METHODS as $m): ?>
                <option value="<?php echo e($m); ?>" <?php echo $method === $m ? 'selected' : ''; ?>>
                    <?php echo e(PAYMENT_METHOD_LABELS[$m]); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Status</label>
        <select name="status" class="form-select">
            <option value="">All statuses</option>
            <?php foreach (PAYMENT_STATUS_LABELS as $k => $lbl): ?>
                <option value="<?php echo e($k); ?>" <?php echo $status === $k ? 'selected' : ''; ?>><?php echo e($lbl); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group" style="min-width:220px;">
        <label>Search</label>
        <input type="text" name="search" class="form-control" placeholder="Payment #, order #, reference"
               value="<?php echo e($search); ?>">
    </div>
    <div class="form-group">
        <label>From</label>
        <input type="date" name="date_from" class="form-control" value="<?php echo e($dateFrom); ?>">
    </div>
    <div class="form-group">
        <label>To</label>
        <input type="date" name="date_to" class="form-control" value="<?php echo e($dateTo); ?>">
    </div>
    <div class="form-group">
        <button type="submit" class="btn-crust"><i class="fa-solid fa-filter"></i> Filter</button>
    </div>
    <div class="form-group">
        <a href="<?php echo BASE_URL; ?>/admin/payments/" class="btn-outline-crust">Reset</a>
    </div>
</form>

<!-- Table -->
<div class="crust-card">
    <div class="card-body">
        <?php if (!$payments): ?>
            <div class="empty-state">
                <i class="fa-solid fa-money-bill"></i>
                <h5>No payments found</h5>
                <p>Adjust filters or record a new payment.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th>Payment #</th>
                            <th>Order</th>
                            <th>Customer</th>
                            <th>Amount</th>
                            <th>Method</th>
                            <th>Status</th>
                            <th>Reference</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $p):
                            $payColor = ['pending' => 'warning', 'paid' => 'success', 'failed' => 'danger', 'refunded' => 'secondary'];
                        ?>
                            <tr>
                                <td>
                                    <a href="<?php echo BASE_URL; ?>/admin/payments/view.php?id=<?php echo (int)$p['id']; ?>" class="fw-600">
                                        <?php echo e($p['payment_number']); ?>
                                    </a>
                                </td>
                                <td><a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$p['order_id']; ?>"><?php echo e($p['order_number']); ?></a></td>
                                <td><?php echo e($p['customer_name'] ?: '-'); ?></td>
                                <td class="fw-600"><?php echo money($p['amount']); ?></td>
                                <td><?php echo e(PAYMENT_METHOD_LABELS[$p['method']] ?? $p['method']); ?></td>
                                <td><span class="badge-status badge-<?php echo $payColor[$p['status']] ?? 'secondary'; ?>"><?php echo e(PAYMENT_STATUS_LABELS[$p['status']] ?? $p['status']); ?></span></td>
                                <td><?php echo $p['reference'] ? e($p['reference']) : '-'; ?></td>
                                <td><?php echo e(fmt_datetime($p['created_at'])); ?></td>
                                <td>
                                    <a href="<?php echo BASE_URL; ?>/admin/payments/view.php?id=<?php echo (int)$p['id']; ?>" class="action-btn" title="View"><i class="fa-solid fa-eye"></i></a>
                                    <a href="<?php echo BASE_URL; ?>/admin/payments/print.php?id=<?php echo (int)$p['id']; ?>" target="_blank" class="action-btn" title="Print"><i class="fa-solid fa-print"></i></a>
                                    <?php if ($p['status'] === 'pending'): ?>
                                        <form method="post" action="<?php echo BASE_URL; ?>/admin/payments/delete.php"
                                              onsubmit="return confirm('Delete payment <?php echo e($p['payment_number']); ?>?');"
                                              style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                                            <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                            <button type="submit" class="action-btn danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <?php
                $queryParams = $_GET;
                unset($queryParams['page']);
                $baseQs = http_build_query($queryParams);
                ?>
                <ul class="pagination-crust">
                    <?php if ($page > 1): ?>
                        <li><a href="?<?php echo $baseQs ? $baseQs . '&page=' . ($page - 1) : 'page=' . ($page - 1); ?>">&laquo; Prev</a></li>
                    <?php endif; ?>
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <li class="<?php echo $i === $page ? 'active' : ''; ?>">
                            <a href="?<?php echo $baseQs ? $baseQs . '&page=' . $i : 'page=' . $i; ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    <?php if ($page < $totalPages): ?>
                        <li><a href="?<?php echo $baseQs ? $baseQs . '&page=' . ($page + 1) : 'page=' . ($page + 1); ?>">Next &raquo;</a></li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
