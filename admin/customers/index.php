<?php
/**
 * CRUST FOOD - Customers list.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'customers.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Build filter SQL
 +----------------------------------------------------------------*/
$where  = [];
$params = [];

$search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $where[] = '(c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ?)';
    $like    = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}

$status = $_GET['status'] ?? '';
if (in_array($status, ['active', 'inactive'], true)) {
    $where[]  = 'c.status = ?';
    $params[] = $status;
}

$whereSql = $where ? implode(' AND ', $where) : '1=1';

/* ----------------------------------------------------------------
 |  Pagination
 +----------------------------------------------------------------*/
$perPage = 20;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM customers c WHERE $whereSql");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPage = max(1, (int)ceil($totalRows / $perPage));

/* ----------------------------------------------------------------
 |  Fetch rows with order aggregates
 +----------------------------------------------------------------*/
$sql = "SELECT c.*,
            (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) AS orders_count,
            (SELECT COALESCE(SUM(o.total),0)
             FROM orders o
             WHERE o.customer_id = c.id AND o.status <> 'cancelled') AS total_spent,
            (SELECT MAX(o.created_at) FROM orders o WHERE o.customer_id = c.id) AS last_order_at
        FROM customers c
        WHERE $whereSql
        ORDER BY c.created_at DESC
        LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

/* ----------------------------------------------------------------
 |  Stat cards
 +----------------------------------------------------------------*/
$stats = $pdo->query(
    "SELECT COUNT(*) AS total_customers,
            COALESCE(SUM(c.status = 'active'),0) AS active_customers,
            COALESCE(SUM(c.created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')),0) AS new_this_month,
            (SELECT COALESCE(SUM(o.total),0)
             FROM orders o
             JOIN customers rc ON rc.id = o.customer_id
             WHERE o.status <> 'cancelled') AS total_revenue
     FROM customers c"
)->fetch();
$totalCustomers = (int)$stats['total_customers'];
$activeCount    = (int)$stats['active_customers'];
$newThisMonth   = (int)$stats['new_this_month'];
$totalRevenue   = (float)$stats['total_revenue'];

$page_title = 'Customers';
$active     = 'customers';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-users me-2 text-warning"></i>Customers</h2>
        <p class="breadcrumb-mini">Manage registered customers &amp; walk-in accounts</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/customers/create.php" class="btn-crust">
        <i class="fa-solid fa-plus"></i> Add Customer
    </a>
</div>

<!-- Stat cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-users"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $totalCustomers; ?></p><p class="stat-label">Total Customers</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $activeCount; ?></p><p class="stat-label">Active</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-purple-soft"><i class="fa-solid fa-user-plus"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $newThisMonth; ?></p><p class="stat-label">New This Month</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-sack-dollar"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($totalRevenue); ?></p><p class="stat-label">Total Revenue</p></div>
        </div>
    </div>
</div>

<!-- Filter bar -->
<form method="get" class="filter-bar">
    <div class="form-group" style="min-width:240px;">
        <label>Search</label>
        <input type="text" name="search" class="form-control" placeholder="Name, email or phone"
               value="<?php echo e($search); ?>">
    </div>
    <div class="form-group">
        <label>Status</label>
        <select name="status" class="form-select">
            <option value="">All</option>
            <option value="active"   <?php echo $status === 'active'   ? 'selected' : ''; ?>>Active</option>
            <option value="inactive" <?php echo $status === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
        </select>
    </div>
    <div class="form-group">
        <button type="submit" class="btn-crust"><i class="fa-solid fa-filter"></i> Filter</button>
    </div>
    <div class="form-group">
        <a href="<?php echo BASE_URL; ?>/admin/customers/" class="btn-outline-crust">Reset</a>
    </div>
</form>

<!-- Customers table -->
<div class="crust-card">
    <div class="card-body">
        <?php if (!$customers): ?>
            <div class="empty-state">
                <i class="fa-solid fa-users"></i>
                <h5>No customers found</h5>
                <p>Try adjusting your filters or add a new customer.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th class="text-center">Orders</th>
                            <th class="text-end">Total Spent</th>
                            <th>Status</th>
                            <th>Registered</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($customers as $c): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="nav-user-avatar"><?php echo e(strtoupper(substr($c['name'], 0, 1))); ?></div>
                                        <a href="<?php echo BASE_URL; ?>/admin/customers/view.php?id=<?php echo (int)$c['id']; ?>" class="fw-600">
                                            <?php echo e($c['name']); ?>
                                        </a>
                                    </div>
                                </td>
                                <td><?php echo e($c['email']); ?></td>
                                <td><?php echo e($c['phone'] ?: '-'); ?></td>
                                <td class="text-center">
                                    <span class="badge-status badge-info"><?php echo (int)$c['orders_count']; ?></span>
                                </td>
                                <td class="text-end fw-600"><?php echo money($c['total_spent']); ?></td>
                                <td>
                                    <?php if ($c['status'] === 'active'): ?>
                                        <span class="badge-status badge-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><?php echo e(fmt_date($c['created_at'])); ?></div>
                                    <?php if (!empty($c['last_order_at'])): ?>
                                        <small class="text-muted">Last order: <?php echo e(fmt_date($c['last_order_at'])); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo BASE_URL; ?>/admin/customers/view.php?id=<?php echo (int)$c['id']; ?>"
                                       class="action-btn" title="View"><i class="fa-solid fa-eye"></i></a>
                                    <a href="<?php echo BASE_URL; ?>/admin/customers/edit.php?id=<?php echo (int)$c['id']; ?>"
                                       class="action-btn" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <form method="post" action="<?php echo BASE_URL; ?>/admin/customers/delete.php"
                                          onsubmit="return confirm('Delete customer <?php echo e($c['name']); ?>? Their past orders will remain but lose the customer link.');"
                                          style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                                        <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                        <button type="submit" class="action-btn danger" title="Delete">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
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
