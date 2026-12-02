<?php
/**
 * CRUST FOOD - System Users management.
 * Lists admin / staff accounts with stats, filters, search.
 *
 * Permission: users.manage
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'users.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Filters
 +----------------------------------------------------------------*/
$where  = [];
$params = [];

$roleFilter = (int)($_GET['role_id'] ?? 0);
if ($roleFilter > 0) {
    $where[]  = 'u.role_id = ?';
    $params[] = $roleFilter;
}

$statusFilter = $_GET['status'] ?? '';
if (in_array($statusFilter, ['active', 'inactive'], true)) {
    $where[]  = 'u.status = ?';
    $params[] = $statusFilter;
}

$search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $where[]  = '(u.name LIKE ? OR u.username LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    $like     = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}

$whereSql = $where ? implode(' AND ', $where) : '1=1';

/* Pagination */
$perPage = 20;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $whereSql");
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $perPage));

$sql = "SELECT u.*, r.name AS role_name
          FROM users u
          JOIN roles r ON r.id = u.role_id
         WHERE $whereSql
         ORDER BY u.created_at DESC
         LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

/* Roles for filter dropdown */
$roles = $pdo->query("SELECT id, name, description FROM roles ORDER BY id ASC")->fetchAll();

/* ----------------------------------------------------------------
 |  Stat cards
 +----------------------------------------------------------------*/
$totalUsers  = count_rows('users');
$activeUsers = count_rows('users', "status = 'active'");
$adminCount  = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role_id IN (1,2)")->fetchColumn();
$inactiveCnt = count_rows('users', "status = 'inactive'");

$me = current_user();

$page_title = 'Users';
$active     = 'users';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-user-shield text-warning me-2"></i>System Users</h2>
        <p class="breadcrumb-mini">Manage admin &amp; staff accounts</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/users/create.php" class="btn-crust">
        <i class="fa-solid fa-plus"></i> Add User
    </a>
</div>

<!-- Stats -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-users"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $totalUsers; ?></p><p class="stat-label">Total Users</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $activeUsers; ?></p><p class="stat-label">Active</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-purple-soft"><i class="fa-solid fa-user-shield"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $adminCount; ?></p><p class="stat-label">Admins</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-circle-minus"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $inactiveCnt; ?></p><p class="stat-label">Inactive</p></div>
        </div>
    </div>
</div>

<!-- Filter bar -->
<form method="get" class="filter-bar">
    <div class="form-group" style="min-width:220px;">
        <label>Search</label>
        <input type="text" name="search" class="form-control" placeholder="Name, username, email, phone"
               value="<?php echo e($search); ?>">
    </div>
    <div class="form-group">
        <label>Role</label>
        <select name="role_id" class="form-select">
            <option value="0">All roles</option>
            <?php foreach ($roles as $r): ?>
                <option value="<?php echo (int)$r['id']; ?>" <?php echo $roleFilter === (int)$r['id'] ? 'selected' : ''; ?>>
                    <?php echo e(ucfirst(str_replace('_',' ',$r['name']))); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Status</label>
        <select name="status" class="form-select">
            <option value="">Any</option>
            <option value="active"   <?php echo $statusFilter === 'active'   ? 'selected' : ''; ?>>Active</option>
            <option value="inactive" <?php echo $statusFilter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
        </select>
    </div>
    <div class="form-group">
        <button type="submit" class="btn-crust"><i class="fa-solid fa-filter"></i> Filter</button>
    </div>
    <div class="form-group">
        <a href="<?php echo BASE_URL; ?>/admin/users/" class="btn-outline-crust">Reset</a>
    </div>
</form>

<!-- Users table -->
<div class="crust-card">
    <div class="card-header">
        <h5><i class="fa-solid fa-list me-2 text-warning"></i>Users (<?php echo $totalRows; ?>)</h5>
    </div>
    <div class="card-body">
        <?php if (!$users): ?>
            <div class="empty-state">
                <i class="fa-solid fa-user-slash"></i>
                <h5>No users found</h5>
                <p>Adjust filters or add a new user.</p>
                <a href="<?php echo BASE_URL; ?>/admin/users/create.php" class="btn-crust mt-2"><i class="fa-solid fa-plus"></i> Add User</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): 
                            $isMe = ((int)$u['id'] === (int)$me['id']);
                        ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="nav-user-avatar" style="width:36px;height:36px;font-size:14px;">
                                            <?php echo e(strtoupper(substr($u['name'],0,1))); ?>
                                        </span>
                                        <div>
                                            <div class="fw-600">
                                                <?php echo e($u['name']); ?>
                                                <?php if ($isMe): ?><span class="badge-status badge-info ms-1">You</span><?php endif; ?>
                                            </div>
                                            <?php if (!empty($u['phone'])): ?>
                                                <small class="text-muted"><?php echo e($u['phone']); ?></small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo e($u['username']); ?></td>
                                <td><?php echo e($u['email']); ?></td>
                                <td>
                                    <?php
                                    $roleColors = [
                                        'super_admin'      => 'danger',
                                        'restaurant_admin' => 'warning',
                                        'manager'          => 'info',
                                        'cashier'          => 'primary',
                                        'kitchen_staff'    => 'secondary',
                                        'delivery_staff'   => 'secondary',
                                        'customer'         => 'secondary',
                                    ];
                                    $rc = $roleColors[$u['role_name']] ?? 'secondary';
                                    ?>
                                    <span class="badge-status badge-<?php echo e($rc); ?>">
                                        <?php echo e(ucfirst(str_replace('_',' ',$u['role_name']))); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($u['status'] === 'active'): ?>
                                        <span class="badge-status badge-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-danger">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo e(fmt_datetime($u['last_login'])); ?></td>
                                <td class="text-end">
                                    <a href="<?php echo BASE_URL; ?>/admin/users/edit.php?id=<?php echo (int)$u['id']; ?>"
                                       class="action-btn" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <form method="post" action="<?php echo BASE_URL; ?>/admin/users/reset_password.php"
                                          onsubmit="return confirm('Reset password for <?php echo e($u['name']); ?>? A temporary password will be generated.');"
                                          style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                                        <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>">
                                        <button type="submit" class="action-btn" title="Reset Password"><i class="fa-solid fa-key"></i></button>
                                    </form>
                                    <?php if (!$isMe): ?>
                                        <form method="post" action="<?php echo BASE_URL; ?>/admin/users/delete.php"
                                              onsubmit="return confirm('Delete user <?php echo e($u['name']); ?>? This cannot be undone.');"
                                              style="display:inline;">
                                            <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                                            <input type="hidden" name="id" value="<?php echo (int)$u['id']; ?>">
                                            <button type="submit" class="action-btn danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    <?php else: ?>
                                        <button type="button" class="action-btn" title="Cannot delete yourself" disabled style="opacity:.4;cursor:not-allowed;">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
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
