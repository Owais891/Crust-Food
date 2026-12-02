<?php
/**
 * CRUST FOOD - Employee profile + attendance summary.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'employees.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    set_flash('error', 'Invalid employee.');
    redirect(BASE_URL . '/admin/employees/');
}

$employee = find('employees', $id);
if (!$employee) {
    set_flash('error', 'Employee not found.');
    redirect(BASE_URL . '/admin/employees/');
}

/* Attendance summary this month */
$summaryStmt = $pdo->prepare(
    "SELECT status, COUNT(*) AS cnt
     FROM attendance
     WHERE employee_id = ? AND MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())
     GROUP BY status"
);
$summaryStmt->execute([$id]);
$summary = [];
foreach ($summaryStmt->fetchAll() as $row) {
    $summary[$row['status']] = (int)$row['cnt'];
}

/* Recent attendance (last 15) */
$recentStmt = $pdo->prepare(
    "SELECT * FROM attendance WHERE employee_id = ? ORDER BY date DESC LIMIT 15"
);
$recentStmt->execute([$id]);
$recent = $recentStmt->fetchAll();

$attendanceStatusColor = [
    'present'   => 'success',
    'absent'    => 'danger',
    'late'      => 'warning',
    'half_day'  => 'info',
    'leave'     => 'secondary',
];

$page_title = 'Employee: ' . $employee['name'];
$active     = 'employees';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2>
            <i class="fa-solid fa-id-badge text-warning me-2"></i>
            <?php echo e($employee['name']); ?>
            <span class="badge-status badge-info ms-2"><?php echo e($employee['role']); ?></span>
            <?php
            $statusColor = ['active' => 'success', 'inactive' => 'secondary', 'terminated' => 'danger'];
            ?>
            <span class="badge-status badge-<?php echo $statusColor[$employee['status']] ?? 'secondary'; ?> ms-1">
                <?php echo e(ucfirst($employee['status'])); ?>
            </span>
        </h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/employees/">Employees</a> &rsaquo; <?php echo e($employee['name']); ?></p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo BASE_URL; ?>/admin/employees/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <a href="<?php echo BASE_URL; ?>/admin/employees/attendance.php" class="btn-crust-dark"><i class="fa-solid fa-calendar-check"></i> Attendance</a>
        <a href="<?php echo BASE_URL; ?>/admin/employees/edit.php?id=<?php echo (int)$employee['id']; ?>" class="btn-crust">
            <i class="fa-solid fa-pen"></i> Edit
        </a>
    </div>
</div>

<div class="row g-3">
    <!-- Left: profile + summary -->
    <div class="col-lg-4">
        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-id-card me-2 text-warning"></i>Profile</h5></div>
            <div class="card-body">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <?php if (!empty($employee['avatar'])): ?>
                        <img src="<?php echo e(UPLOADS_URL . '/employees/' . $employee['avatar']); ?>"
                             class="food-thumb-lg" alt="" style="border-radius:50%;"
                             onerror="this.style.display='none'">
                    <?php else: ?>
                        <div class="food-thumb-lg d-flex align-items-center justify-content-center bg-yellow-soft fw-700 fs-3"
                             style="border-radius:50%;">
                            <?php echo e(strtoupper(substr($employee['name'], 0, 1))); ?>
                        </div>
                    <?php endif; ?>
                    <div>
                        <div class="fw-700 fs-5"><?php echo e($employee['name']); ?></div>
                        <small class="text-muted">Employee #<?php echo (int)$employee['id']; ?></small>
                    </div>
                </div>
                <table class="table table-borderless table-sm mb-0">
                    <tr><td class="text-muted"><i class="fa-solid fa-briefcase me-1"></i>Role</td><td class="fw-600"><?php echo e($employee['role']); ?></td></tr>
                    <tr><td class="text-muted"><i class="fa-solid fa-phone me-1"></i>Phone</td><td><?php echo e($employee['phone'] ?: '-'); ?></td></tr>
                    <tr><td class="text-muted"><i class="fa-solid fa-envelope me-1"></i>Email</td><td><?php echo e($employee['email'] ?: '-'); ?></td></tr>
                    <tr><td class="text-muted"><i class="fa-solid fa-location-dot me-1"></i>Address</td><td><?php echo e($employee['address'] ?: '-'); ?></td></tr>
                    <tr><td class="text-muted"><i class="fa-solid fa-calendar-day me-1"></i>Joined</td><td><?php echo e(fmt_date($employee['joining_date'])); ?></td></tr>
                </table>
            </div>
        </div>

        <div class="crust-card mb-3">
            <div class="card-header"><h5><i class="fa-solid fa-sack-dollar me-2 text-warning"></i>Salary</h5></div>
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted">Monthly Salary</span>
                    <span class="fw-700 fs-4 text-warning"><?php echo money($employee['salary']); ?></span>
                </div>
            </div>
        </div>

        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-calendar-check me-2 text-warning"></i>This Month Attendance</h5></div>
            <div class="card-body">
                <?php if (!$summary): ?>
                    <p class="text-muted mb-0">No attendance records this month.</p>
                <?php else: ?>
                    <table class="table table-sm table-borderless mb-0">
                        <?php foreach (['present','late','half_day','absent','leave'] as $s): ?>
                            <?php if (isset($summary[$s])): ?>
                                <tr>
                                    <td>
                                        <span class="badge-status badge-<?php echo $attendanceStatusColor[$s]; ?>"><?php echo e(ucfirst(str_replace('_',' ',$s))); ?></span>
                                    </td>
                                    <td class="text-end fw-600"><?php echo $summary[$s]; ?> day(s)</td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right: recent attendance -->
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header">
                <h5><i class="fa-solid fa-clock-rotate-left me-2 text-warning"></i>Recent Attendance (Last 15)</h5>
                <a href="<?php echo BASE_URL; ?>/admin/employees/attendance.php?employee=<?php echo (int)$employee['id']; ?>" class="fs-7">Manage all</a>
            </div>
            <div class="card-body">
                <?php if (!$recent): ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-calendar-xmark"></i>
                        <h5>No attendance recorded yet</h5>
                        <p>Use the Attendance page to mark this employee's first entry.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table-crust">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Check In</th>
                                    <th>Check Out</th>
                                    <th>Status</th>
                                    <th>Note</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent as $a): ?>
                                    <tr>
                                        <td class="fw-600"><?php echo e(fmt_date($a['date'], 'd M, Y (D)')); ?></td>
                                        <td><?php echo $a['check_in'] ? e(date('h:i A', strtotime($a['check_in']))) : '-'; ?></td>
                                        <td><?php echo $a['check_out'] ? e(date('h:i A', strtotime($a['check_out']))) : '-'; ?></td>
                                        <td>
                                            <span class="badge-status badge-<?php echo $attendanceStatusColor[$a['status']] ?? 'secondary'; ?>">
                                                <?php echo e(ucfirst(str_replace('_',' ',$a['status']))); ?>
                                            </span>
                                        </td>
                                        <td><?php echo e($a['note'] ?: '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
