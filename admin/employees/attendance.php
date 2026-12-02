<?php
/**
 * CRUST FOOD - Attendance management.
 *
 * Two modes:
 *  - "view": show attendance for a date (default today).
 *  - "save": POST upsert of attendance rows for a date.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'employees.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$dateParam = $_GET['date'] ?? date('Y-m-d');
// Validate date
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateParam)) {
    $dateParam = date('Y-m-d');
}

$employeeFilter = (int)($_GET['employee'] ?? 0);

/* ----------------------------------------------------------------
 |  Handle POST: save attendance
 +----------------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $postDate = $_POST['attendance_date'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $postDate)) {
        $postDate = date('Y-m-d');
    }

    $rows = $_POST['attendance'] ?? [];
    $allowedStatuses = ['present', 'absent', 'late', 'half_day', 'leave'];

    $upsert = $pdo->prepare(
        "INSERT INTO attendance (employee_id, date, check_in, check_out, status, note, created_at)
         VALUES (?, ?, ?, ?, ?, ?, NOW())
         ON DUPLICATE KEY UPDATE
            check_in = VALUES(check_in),
            check_out = VALUES(check_out),
            status = VALUES(status),
            note = VALUES(note)"
    );

    $saved = 0;
    foreach ($rows as $empId => $row) {
        $empId = (int)$empId;
        if ($empId <= 0) continue;

        $status = $row['status'] ?? 'present';
        if (!in_array($status, $allowedStatuses, true)) {
            $status = 'present';
        }

        // Skip "skip" status (don't insert anything for this employee)
        if ($status === 'skip') continue;

        $checkIn = trim($row['check_in'] ?? '');
        $checkOut = trim($row['check_out'] ?? '');
        $note = trim($row['note'] ?? '');

        // If status is absent/leave, clear time fields
        if (in_array($status, ['absent', 'leave'], true)) {
            $checkIn = '';
            $checkOut = '';
        }

        // Validate time format if provided
        if ($checkIn !== '' && !preg_match('/^\d{2}:\d{2}$/', $checkIn)) $checkIn = null;
        if ($checkOut !== '' && !preg_match('/^\d{2}:\d{2}$/', $checkOut)) $checkOut = null;
        if ($checkIn === '') $checkIn = null;
        if ($checkOut === '') $checkOut = null;

        $upsert->execute([
            $empId,
            $postDate,
            $checkIn,
            $checkOut,
            $status,
            $note !== '' ? $note : null,
        ]);
        $saved++;
    }

    log_activity('Save Attendance', 'employees', 'Saved attendance for ' . $saved . ' employee(s) on ' . $postDate);
    set_flash('success', 'Attendance saved for ' . $saved . ' employee(s) on ' . fmt_date($postDate) . '.');
    redirect(BASE_URL . '/admin/employees/attendance.php?date=' . urlencode($postDate));
}

/* ----------------------------------------------------------------
 |  Load employees (active preferred; show inactive only if filtered)
 +----------------------------------------------------------------*/
if ($employeeFilter > 0) {
    $empStmt = $pdo->prepare("SELECT * FROM employees WHERE id = ? ORDER BY name");
    $empStmt->execute([$employeeFilter]);
} else {
    $empStmt = $pdo->query("SELECT * FROM employees WHERE status = 'active' ORDER BY name ASC");
}
$employees = $empStmt->fetchAll();

/* Existing attendance for the date, keyed by employee_id */
$attStmt = $pdo->prepare("SELECT * FROM attendance WHERE date = ?");
$attStmt->execute([$dateParam]);
$existing = [];
foreach ($attStmt->fetchAll() as $row) {
    $existing[(int)$row['employee_id']] = $row;
}

/* Stats for the date */
$dayStatsStmt = $pdo->prepare(
    "SELECT status, COUNT(*) AS cnt FROM attendance WHERE date = ? GROUP BY status"
);
$dayStatsStmt->execute([$dateParam]);
$dayStats = [];
foreach ($dayStatsStmt->fetchAll() as $r) {
    $dayStats[$r['status']] = (int)$r['cnt'];
}

$attendanceStatusColor = [
    'present'   => 'success',
    'absent'    => 'danger',
    'late'      => 'warning',
    'half_day'  => 'info',
    'leave'     => 'secondary',
];

$page_title = 'Attendance';
$active     = 'employees';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-calendar-check me-2 text-warning"></i>Attendance</h2>
        <p class="breadcrumb-mini">Mark daily attendance for all active employees</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/employees/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back to Employees</a>
</div>

<!-- Date picker -->
<form method="get" class="filter-bar">
    <div class="form-group">
        <label>Date</label>
        <input type="date" name="date" class="form-control" value="<?php echo e($dateParam); ?>" max="<?php echo e(date('Y-m-d')); ?>">
    </div>
    <div class="form-group">
        <label>Filter Employee</label>
        <select name="employee" class="form-select">
            <option value="">All active employees</option>
            <?php
            $allEmpStmt = $pdo->query("SELECT id, name FROM employees ORDER BY name");
            foreach ($allEmpStmt->fetchAll() as $empOpt):
            ?>
                <option value="<?php echo (int)$empOpt['id']; ?>" <?php echo $employeeFilter === (int)$empOpt['id'] ? 'selected' : ''; ?>>
                    <?php echo e($empOpt['name']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <button type="submit" class="btn-crust"><i class="fa-solid fa-eye"></i> View</button>
    </div>
    <div class="form-group">
        <a href="<?php echo BASE_URL; ?>/admin/employees/attendance.php" class="btn-outline-crust">Today</a>
    </div>
</form>

<!-- Day stats -->
<div class="row g-3 mb-3">
    <?php foreach (['present','late','half_day','absent','leave'] as $s): ?>
        <div class="col">
            <div class="stat-card">
                <div class="stat-icon bg-<?php
                    echo ['present'=>'green-soft','late'=>'yellow-soft','half_day'=>'blue-soft','absent'=>'red-soft','leave'=>'purple-soft'][$s];
                ?>">
                    <i class="fa-solid fa-<?php
                        echo ['present'=>'check','late'=>'clock','half_day'=>'hourglass-half','absent'=>'xmark','leave'=>'plane'][$s];
                    ?>"></i>
                </div>
                <div class="stat-info">
                    <p class="stat-value"><?php echo (int)($dayStats[$s] ?? 0); ?></p>
                    <p class="stat-label"><?php echo e(ucfirst(str_replace('_',' ',$s))); ?></p>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Attendance form -->
<div class="crust-card">
    <div class="card-header">
        <h5><i class="fa-solid fa-list me-2 text-warning"></i>Attendance for <?php echo e(fmt_date($dateParam, 'd M, Y (D)')); ?></h5>
    </div>
    <div class="card-body">
        <?php if (!$employees): ?>
            <div class="empty-state">
                <i class="fa-solid fa-user-slash"></i>
                <h5>No employees to mark</h5>
                <p>There are no active employees matching the filter.</p>
            </div>
        <?php else: ?>
            <form method="POST" action="<?php echo BASE_URL; ?>/admin/employees/attendance.php">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="attendance_date" value="<?php echo e($dateParam); ?>">

                <div class="table-responsive">
                    <table class="table-crust">
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Role</th>
                                <th style="width:140px;">Check In</th>
                                <th style="width:140px;">Check Out</th>
                                <th style="width:180px;">Status</th>
                                <th>Note</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($employees as $emp): ?>
                                <?php $ex = $existing[(int)$emp['id']] ?? null; ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="food-thumb d-flex align-items-center justify-content-center bg-yellow-soft fw-700">
                                                <?php echo e(strtoupper(substr($emp['name'], 0, 1))); ?>
                                            </div>
                                            <div>
                                                <div class="fw-600"><?php echo e($emp['name']); ?></div>
                                                <small class="text-muted"><?php echo e($emp['phone'] ?: ''); ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td><span class="badge-status badge-info"><?php echo e($emp['role']); ?></span></td>
                                    <td>
                                        <input type="time" name="attendance[<?php echo (int)$emp['id']; ?>][check_in]"
                                               class="form-control form-control-sm"
                                               value="<?php echo !empty($ex['check_in']) ? e(date('H:i', strtotime($ex['check_in']))) : ''; ?>">
                                    </td>
                                    <td>
                                        <input type="time" name="attendance[<?php echo (int)$emp['id']; ?>][check_out]"
                                               class="form-control form-control-sm"
                                               value="<?php echo !empty($ex['check_out']) ? e(date('H:i', strtotime($ex['check_out']))) : ''; ?>">
                                    </td>
                                    <td>
                                        <select name="attendance[<?php echo (int)$emp['id']; ?>][status]" class="form-select form-select-sm">
                                            <option value="skip" <?php echo (!$ex) ? 'selected' : ''; ?>>— Skip —</option>
                                            <?php foreach (['present','absent','late','half_day','leave'] as $s): ?>
                                                <option value="<?php echo e($s); ?>" <?php echo $ex && $ex['status'] === $s ? 'selected' : ''; ?>>
                                                    <?php echo e(ucfirst(str_replace('_',' ',$s))); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="attendance[<?php echo (int)$emp['id']; ?>][note]"
                                               class="form-control form-control-sm"
                                               value="<?php echo $ex ? e($ex['note']) : ''; ?>"
                                               placeholder="Optional note">
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex gap-2 mt-4">
                    <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Save Attendance</button>
                    <a href="<?php echo BASE_URL; ?>/admin/employees/" class="btn-outline-crust">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
