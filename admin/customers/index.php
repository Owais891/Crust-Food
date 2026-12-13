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
$sql = "SELECT c.id, c.name, c.email, c.phone, c.status, c.created_at,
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
        <label for="customer-search">Search</label>
        <div class="customer-search-autocomplete">
        <input type="text" id="customer-search" name="search" class="form-control"
               placeholder="Name, email or phone" autocomplete="off"
               role="combobox" aria-autocomplete="list" aria-expanded="false"
               aria-controls="customer-search-suggestions"
               value="<?php echo e($search); ?>">
            <div id="customer-search-suggestions" class="customer-search-suggestions" role="listbox" hidden></div>
        </div>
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

<script>
(function() {
    const input = document.getElementById('customer-search');
    const suggestionList = document.getElementById('customer-search-suggestions');
    const suggestUrl = <?php echo json_encode(BASE_URL . '/api/customers/suggest.php'); ?>;
    let debounceTimer = null;
    let requestId = 0;
    let suggestions = [];
    let activeIndex = -1;

    function closeSuggestions() {
        suggestionList.hidden = true;
        suggestionList.replaceChildren();
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        suggestions = [];
        activeIndex = -1;
    }

    function selectSuggestion(name) {
        input.value = name;
        closeSuggestions();
    }

    function renderSuggestions(names) {
        closeSuggestions();
        if (!names.length) return;

        suggestions = names;
        names.forEach(function(name, index) {
            const option = document.createElement('button');
            option.type = 'button';
            option.className = 'customer-search-suggestion';
            option.id = 'customer-search-option-' + index;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.textContent = name;
            option.addEventListener('mousedown', function(event) {
                event.preventDefault();
            });
            option.addEventListener('click', function() {
                selectSuggestion(name);
            });
            suggestionList.appendChild(option);
        });

        suggestionList.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    }

    input.addEventListener('input', function() {
        const query = input.value.trim();
        const currentRequestId = ++requestId;
        window.clearTimeout(debounceTimer);
        closeSuggestions();
        if (!query) return;

        debounceTimer = window.setTimeout(async function() {
            try {
                const response = await fetch(suggestUrl + '?q=' + encodeURIComponent(query), {
                    credentials: 'same-origin'
                });
                if (!response.ok) throw new Error('HTTP ' + response.status);
                const data = await response.json();
                if (currentRequestId !== requestId) return;
                if (!data.success || !Array.isArray(data.names)) {
                    throw new Error('Invalid customer suggestions response.');
                }
                renderSuggestions(data.names);
            } catch (err) {
                if (currentRequestId === requestId) {
                    console.warn('Customer name suggestions failed:', err);
                }
            }
        }, 200);
    });

    input.addEventListener('keydown', function(event) {
        if (!suggestions.length) return;

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const direction = event.key === 'ArrowDown' ? 1 : -1;
            activeIndex = activeIndex === -1
                ? (direction === 1 ? 0 : suggestions.length - 1)
                : (activeIndex + direction + suggestions.length) % suggestions.length;
            suggestionList.querySelectorAll('[role="option"]').forEach(function(option, index) {
                const isActive = index === activeIndex;
                option.setAttribute('aria-selected', isActive ? 'true' : 'false');
                if (isActive) input.setAttribute('aria-activedescendant', option.id);
            });
        } else if (event.key === 'Enter' && activeIndex >= 0) {
            event.preventDefault();
            selectSuggestion(suggestions[activeIndex]);
        } else if (event.key === 'Escape') {
            closeSuggestions();
        }
    });

    document.addEventListener('click', function(event) {
        if (!suggestionList.contains(event.target) && event.target !== input) {
            closeSuggestions();
        }
    });
})();
</script>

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
