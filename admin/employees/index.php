<?php
/**
 * CRUST FOOD - Employees list.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'employees.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Filters
 +----------------------------------------------------------------*/
$where  = [];
$params = [];

$search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $where[] = '(e.name LIKE ? OR e.phone LIKE ? OR e.email LIKE ?)';
    $like    = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}

$role = $_GET['role'] ?? '';
if ($role !== '' && in_array($role, EMPLOYEE_ROLES, true)) {
    $where[]  = 'e.role = ?';
    $params[] = $role;
}

$status = $_GET['status'] ?? '';
if (in_array($status, ['active', 'inactive', 'terminated'], true)) {
    $where[]  = 'e.status = ?';
    $params[] = $status;
}

$whereSql = $where ? implode(' AND ', $where) : '1=1';

/* Pagination */
$perPage = 20;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM employees e WHERE $whereSql");
$countStmt->execute($params);
$totalRows = (int)$countStmt->fetchColumn();
$totalPage = max(1, (int)ceil($totalRows / $perPage));

$sql = "SELECT e.* FROM employees e
        WHERE $whereSql
        ORDER BY e.name ASC
        LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$employees = $stmt->fetchAll();

/* Stats */
$totalEmp      = count_rows('employees');
$activeEmp     = count_rows('employees', "status = 'active'");
$monthlySalary = (float)$pdo->query("SELECT COALESCE(SUM(salary),0) FROM employees WHERE status = 'active'")->fetchColumn();
$presentToday  = (int)$pdo->query("SELECT COUNT(*) FROM attendance WHERE date = CURDATE() AND status = 'present'")->fetchColumn();

$page_title = 'Employees';
$active     = 'employees';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-id-badge me-2 text-warning"></i>Employees</h2>
        <p class="breadcrumb-mini">Manage staff, attendance &amp; salaries</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo BASE_URL; ?>/admin/employees/attendance.php" class="btn-crust-dark">
            <i class="fa-solid fa-calendar-check"></i> Attendance
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/employees/create.php" class="btn-crust">
            <i class="fa-solid fa-plus"></i> Add Employee
        </a>
    </div>
</div>

<!-- Stat cards -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-users"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $totalEmp; ?></p><p class="stat-label">Total Employees</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $activeEmp; ?></p><p class="stat-label">Active</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-sack-dollar"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($monthlySalary); ?></p><p class="stat-label">Monthly Salary (Active)</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-purple-soft"><i class="fa-solid fa-user-check"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $presentToday; ?></p><p class="stat-label">Present Today</p></div>
        </div>
    </div>
</div>

<!-- Filter bar -->
<form method="get" class="filter-bar">
    <div class="form-group" style="min-width:220px;">
        <label>Search</label>
        <input type="text" name="search" class="form-control" placeholder="Name, phone or email"
               value="<?php echo e($search); ?>">
    </div>
    <div class="form-group">
        <label>Role</label>
        <select name="role" class="form-select">
            <option value="">All roles</option>
            <?php foreach (EMPLOYEE_ROLES as $r): ?>
                <option value="<?php echo e($r); ?>" <?php echo $role === $r ? 'selected' : ''; ?>><?php echo e($r); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label>Status</label>
        <select name="status" class="form-select">
            <option value="">All</option>
            <option value="active"     <?php echo $status === 'active'     ? 'selected' : ''; ?>>Active</option>
            <option value="inactive"   <?php echo $status === 'inactive'   ? 'selected' : ''; ?>>Inactive</option>
            <option value="terminated" <?php echo $status === 'terminated' ? 'selected' : ''; ?>>Terminated</option>
        </select>
    </div>
    <div class="form-group">
        <button type="submit" class="btn-crust"><i class="fa-solid fa-filter"></i> Filter</button>
    </div>
    <div class="form-group">
        <a href="<?php echo BASE_URL; ?>/admin/employees/" class="btn-outline-crust">Reset</a>
    </div>
</form>

<!-- Table -->
<div class="crust-card">
    <div class="card-body">
        <?php if (!$employees): ?>
            <div class="empty-state">
                <i class="fa-solid fa-id-badge"></i>
                <h5>No employees found</h5>
                <p>Try adjusting your filters or add a new employee.</p>
                <a href="<?php echo BASE_URL; ?>/admin/employees/create.php" class="btn-crust mt-2"><i class="fa-solid fa-plus"></i> Add Employee</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Role</th>
                            <th>Phone</th>
                            <th class="text-end">Salary</th>
                            <th>Joining Date</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($employees as $emp): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <?php if (!empty($emp['avatar'])): ?>
                                            <img src="<?php echo e(UPLOADS_URL . '/employees/' . $emp['avatar']); ?>"
                                                 class="food-thumb" alt=""
                                                 onerror="this.style.display='none'">
                                        <?php else: ?>
                                            <div class="food-thumb d-flex align-items-center justify-content-center bg-yellow-soft fw-700">
                                                <?php echo e(strtoupper(substr($emp['name'], 0, 1))); ?>
                                            </div>
                                        <?php endif; ?>
                                        <div>
                                            <a href="<?php echo BASE_URL; ?>/admin/employees/view.php?id=<?php echo (int)$emp['id']; ?>" class="fw-600">
                                                <?php echo e($emp['name']); ?>
                                            </a>
                                            <small class="text-muted d-block"><?php echo e($emp['email'] ?: '-'); ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="badge-status badge-info"><?php echo e($emp['role']); ?></span></td>
                                <td><?php echo e($emp['phone'] ?: '-'); ?></td>
                                <td class="text-end fw-600"><?php echo money($emp['salary']); ?></td>
                                <td><?php echo e(fmt_date($emp['joining_date'])); ?></td>
                                <td>
                                    <?php
                                    $statusColor = ['active' => 'success', 'inactive' => 'secondary', 'terminated' => 'danger'];
                                    ?>
                                    <span class="badge-status badge-<?php echo $statusColor[$emp['status']] ?? 'secondary'; ?>">
                                        <?php echo e(ucfirst($emp['status'])); ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo BASE_URL; ?>/admin/employees/view.php?id=<?php echo (int)$emp['id']; ?>"
                                       class="action-btn" title="View"><i class="fa-solid fa-eye"></i></a>
                                    <a href="<?php echo BASE_URL; ?>/admin/employees/edit.php?id=<?php echo (int)$emp['id']; ?>"
                                       class="action-btn" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <a href="<?php echo BASE_URL; ?>/admin/employees/attendance.php?employee=<?php echo (int)$emp['id']; ?>"
                                       class="action-btn" title="Attendance"><i class="fa-solid fa-calendar-check"></i></a>
                                    <form method="post" action="<?php echo BASE_URL; ?>/admin/employees/delete.php"
                                          onsubmit="return confirm('Delete employee <?php echo e($emp['name']); ?>? This will also delete their attendance records.');"
                                          style="display:inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                                        <input type="hidden" name="id" value="<?php echo (int)$emp['id']; ?>">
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
