<?php
/**
 * CRUST FOOD - Expenses list.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'expenses.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Filters
 +----------------------------------------------------------------*/
$where  = [];
$params = [];

$search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $where[] = '(e.title LIKE ? OR e.description LIKE ?)';
    $like    = '%' . $search . '%';
    array_push($params, $like, $like);
}

$categoryId = (int)($_GET['category_id'] ?? 0);
if ($categoryId > 0) {
    $where[]  = 'e.category_id = ?';
    $params[] = $categoryId;
}

$dateFrom = $_GET['date_from'] ?? '';
if ($dateFrom !== '') {
    $where[]  = 'e.expense_date >= ?';
    $params[] = $dateFrom;
}

$dateTo = $_GET['date_to'] ?? '';
if ($dateTo !== '') {
    $where[]  = 'e.expense_date <= ?';
    $params[] = $dateTo;
}

$whereSql = $where ? implode(' AND ', $where) : '1=1';

/* Pagination */
$perPage = 20;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM expenses e WHERE $whereSql");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPage = max(1, (int)ceil($totalRows / $perPage));

$sql = "SELECT e.*, ec.name AS category_name, u.name AS created_by_name
        FROM expenses e
        LEFT JOIN expense_categories ec ON ec.id = e.category_id
        LEFT JOIN users u ON u.id = e.created_by
        WHERE $whereSql
        ORDER BY e.expense_date DESC, e.id DESC
        LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$expenses = $stmt->fetchAll();

/* Categories for filter dropdown */
$catsStmt = $pdo->query("SELECT id, name FROM expense_categories ORDER BY name ASC");
$categories = $catsStmt->fetchAll();

/* Stats */
$totalExpenses = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses")->fetchColumn();
$thisMonth     = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE MONTH(expense_date) = MONTH(CURDATE()) AND YEAR(expense_date) = YEAR(CURDATE())")->fetchColumn();
$thisWeek      = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE YEARWEEK(expense_date, 1) = YEARWEEK(CURDATE(), 1)")->fetchColumn();
$today         = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date = CURDATE()")->fetchColumn();

$page_title = 'Expenses';
$active     = 'expenses';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-wallet me-2 text-warning"></i>Expenses</h2>
        <p class="breadcrumb-mini">Track business expenses by category &amp; date</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo BASE_URL; ?>/admin/expenses/categories.php" class="btn-crust-dark">
            <i class="fa-solid fa-tags"></i> Categories
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/expenses/create.php" class="btn-crust">
            <i class="fa-solid fa-plus"></i> Add Expense
        </a>
    </div>
</div>

<!-- Stat cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-wallet"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($totalExpenses); ?></p><p class="stat-label">Total Expenses</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-calendar-days"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($thisMonth); ?></p><p class="stat-label">This Month</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-purple-soft"><i class="fa-solid fa-calendar-week"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($thisWeek); ?></p><p class="stat-label">This Week</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-calendar-day"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($today); ?></p><p class="stat-label">Today</p></div>
        </div>
    </div>
</div>

<!-- Filter bar -->
<form method="get" class="filter-bar">
    <div class="form-group" style="min-width:200px;">
        <label>Search</label>
        <input type="text" name="search" class="form-control" placeholder="Title or description"
               value="<?php echo e($search); ?>">
    </div>
    <div class="form-group">
        <label>Category</label>
        <select name="category_id" class="form-select">
            <option value="">All</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?php echo (int)$c['id']; ?>" <?php echo $categoryId === (int)$c['id'] ? 'selected' : ''; ?>>
                    <?php echo e($c['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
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
        <a href="<?php echo BASE_URL; ?>/admin/expenses/" class="btn-outline-crust">Reset</a>
    </div>
</form>

<!-- Table -->
<div class="crust-card">
    <div class="card-body">
        <?php if (!$expenses): ?>
            <div class="empty-state">
                <i class="fa-solid fa-wallet"></i>
                <h5>No expenses found</h5>
                <p>Try adjusting your filters or record a new expense.</p>
                <a href="<?php echo BASE_URL; ?>/admin/expenses/create.php" class="btn-crust mt-2"><i class="fa-solid fa-plus"></i> Add Expense</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Category</th>
                            <th class="text-end">Amount</th>
                            <th>Date</th>
                            <th>Payment</th>
                            <th>Receipt</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($expenses as $ex): ?>
                            <tr>
                                <td>
                                    <div class="fw-600"><?php echo e($ex['title']); ?></div>
                                    <?php if (!empty($ex['description'])): ?>
                                        <small class="text-muted"><?php echo e(mb_strimwidth($ex['description'], 0, 80, '…')); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($ex['category_name'])): ?>
                                        <span class="badge-status badge-info"><?php echo e($ex['category_name']); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-600"><?php echo money($ex['amount']); ?></td>
                                <td><?php echo e(fmt_date($ex['expense_date'])); ?></td>
                                <td>
                                    <span class="badge-status badge-secondary">
                                        <?php echo e(PAYMENT_METHOD_LABELS[$ex['payment_method']] ?? ($ex['payment_method'] ?: '-')); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($ex['receipt'])): ?>
                                        <a href="<?php echo BASE_URL; ?>/admin/expenses/receipt.php?id=<?php echo (int)$ex['id']; ?>" target="_blank"
                                           class="action-btn" title="View receipt"><i class="fa-solid fa-file-invoice"></i></a>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo BASE_URL; ?>/admin/expenses/edit.php?id=<?php echo (int)$ex['id']; ?>"
                                       class="action-btn" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <form method="post" action="<?php echo BASE_URL; ?>/admin/expenses/delete.php"
                                          onsubmit="return confirm('Delete expense "<?php echo e($ex['title']); ?>"?');"
                                          style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                                        <input type="hidden" name="id" value="<?php echo (int)$ex['id']; ?>">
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
