<?php
/**
 * CRUST FOOD - Tables list (visual grid + list)
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'tables.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();
sync_expired_dine_in_tables($pdo);

// ---- Filter by status ----
$statusFilter = trim($_GET['status'] ?? '');
$search       = trim($_GET['search'] ?? '');

$where  = [];
$params = [];
if (in_array($statusFilter, TABLE_STATUSES, true)) {
    $where[]  = 'status = ?';
    $params[] = $statusFilter;
}
if ($search !== '') {
    $where[]  = 'table_number LIKE ?';
    $params[] = '%' . $search . '%';
}
$whereSql = $where ? implode(' AND ', $where) : '1=1';

$stmt = $pdo->prepare(
    "SELECT t.*,
            CASE
                WHEN t.status = 'occupied' THEN GREATEST(0, 3600 - TIMESTAMPDIFF(SECOND, COALESCE(t.updated_at, t.created_at, NOW()), NOW()))
                WHEN t.status = 'cleaning' THEN GREATEST(0, 1200 - TIMESTAMPDIFF(SECOND, COALESCE(t.updated_at, t.created_at, NOW()), NOW()))
                ELSE NULL
            END AS seconds_remaining,
            EXISTS (
                SELECT 1
                FROM orders active_order
                WHERE active_order.table_id = t.id
                  AND active_order.order_type = 'dine_in'
                  AND active_order.status NOT IN ('completed', 'delivered', 'cancelled')
            ) AS has_active_dine_in_order
     FROM tables t
     WHERE $whereSql
     ORDER BY t.table_number ASC"
);
$stmt->execute($params);
$tables = $stmt->fetchAll();
foreach ($tables as &$table) {
    $remainingSeconds = max(0, (int)($table['seconds_remaining'] ?? 0));
    $table['timer_label'] = $table['status'] === 'occupied' ? 'Cleaning in ' : 'Available in ';
    $table['timer_blocked'] = (bool)$table['has_active_dine_in_order'];
    $table['timer_text'] = $remainingSeconds > 0
        ? $table['timer_label'] . sprintf('%02d:%02d', (int)floor($remainingSeconds / 60), $remainingSeconds % 60)
        : ($table['timer_blocked'] ? 'Waiting for active order to finish' : 'Updating status...');
}
unset($table);
$tablesByCapacity = [2 => [], 4 => [], 6 => [], 'other' => []];
foreach ($tables as $table) {
    $capacity = (int)$table['capacity'];
    if (isset($tablesByCapacity[$capacity])) {
        $tablesByCapacity[$capacity][] = $table;
    } else {
        $tablesByCapacity['other'][] = $table;
    }
}
$floorPlanGroups = [
    ['position' => 'Left side', 'capacity' => 2, 'tables' => $tablesByCapacity[2]],
    ['position' => 'Middle', 'capacity' => 6, 'tables' => $tablesByCapacity[6]],
    ['position' => 'Right side', 'capacity' => 4, 'tables' => $tablesByCapacity[4]],
];
if ($tablesByCapacity['other']) {
    $floorPlanGroups[] = ['position' => 'Other capacities', 'capacity' => null, 'tables' => $tablesByCapacity['other']];
}

// ---- Stat counts (always reflect ALL tables, not filtered) ----
$countAvailable = count_rows('tables', "status = 'available'");
$countOccupied  = count_rows('tables', "status = 'occupied'");
$countReserved  = count_rows('tables', "status = 'reserved'");
$countCleaning  = count_rows('tables', "status = 'cleaning'");
$totalTables    = count_rows('tables');
$capacitySummary = $pdo->query(
    "SELECT capacity, COUNT(*) AS table_count
     FROM tables
     GROUP BY capacity
     ORDER BY capacity"
)->fetchAll();

// Status -> badge color map
$statusColors = [
    'available' => 'success',
    'occupied'  => 'danger',
    'reserved'  => 'warning',
    'cleaning'  => 'info',
];

$page_title = 'Tables';
$active     = 'tables';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-chair me-2 text-warning"></i>Restaurant Tables</h2>
        <p class="breadcrumb-mini">Dashboard / Tables</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/tables/create.php" class="btn-crust">
        <i class="fa-solid fa-plus"></i> Add Table
    </a>
</div>

<!-- Stats -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $countAvailable; ?></p><p class="stat-label">Available</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-users"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $countOccupied; ?></p><p class="stat-label">Occupied</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-clock"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $countReserved; ?></p><p class="stat-label">Reserved</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-broom"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $countCleaning; ?></p><p class="stat-label">Cleaning</p></div>
        </div>
    </div>
</div>

<div class="crust-card mb-4">
    <div class="card-header">
        <h5><i class="fa-solid fa-users me-2 text-warning"></i>Seating Capacity</h5>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <?php foreach ($capacitySummary as $capacityGroup): ?>
                <div class="col-sm-6 col-lg-4">
                    <div class="stat-card">
                        <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-chair"></i></div>
                        <div class="stat-info">
                            <p class="stat-value"><?php echo (int)$capacityGroup['table_count']; ?></p>
                            <p class="stat-label"><?php echo (int)$capacityGroup['capacity']; ?>-person tables</p>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Filter bar -->
<div class="crust-card mb-4">
    <div class="card-body">
        <form method="GET" class="filter-bar d-flex flex-wrap gap-3 align-items-end">
            <div class="form-group flex-grow-1" style="min-width:220px;">
                <label class="form-label">Search table number</label>
                <input type="text" name="search" class="form-control"
                       placeholder="e.g. T01, 5..."
                       value="<?php echo e($search); ?>">
            </div>
            <div class="form-group" style="min-width:180px;">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="">All statuses</option>
                    <?php foreach (TABLE_STATUSES as $s): ?>
                        <option value="<?php echo e($s); ?>" <?php echo $statusFilter === $s ? 'selected' : ''; ?>>
                            <?php echo e(TABLE_STATUS_LABELS[$s]); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group d-flex gap-2">
                <button type="submit" class="btn-crust-dark"><i class="fa-solid fa-filter"></i> Filter</button>
                <a href="<?php echo BASE_URL; ?>/admin/tables/" class="btn-outline-crust"><i class="fa-solid fa-rotate-left"></i> Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Visual grid of table tiles -->
<div class="crust-card mb-4">
    <div class="card-header">
        <h5><i class="fa-solid fa-table-cells me-2 text-warning"></i>Floor View (<?php echo count($tables); ?> tables)</h5>
        <small class="text-muted fs-7">Click a tile to edit it.</small>
    </div>
    <div class="card-body">
        <?php if (!$tables): ?>
            <div class="empty-state">
                <i class="fa-solid fa-chair"></i>
                <h5>No tables found</h5>
                <p>Add your first restaurant table or adjust filters.</p>
                <a href="<?php echo BASE_URL; ?>/admin/tables/create.php" class="btn-crust mt-2"><i class="fa-solid fa-plus"></i> Add Table</a>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($floorPlanGroups as $group): ?>
                    <div class="col-lg-4 <?php echo $group['capacity'] === 6 ? 'd-flex flex-column justify-content-center' : ''; ?>">
                        <h6 class="text-center mb-3">
                            <?php echo e($group['position']); ?>
                            <?php if ($group['capacity'] !== null): ?>
                                · <?php echo (int)$group['capacity']; ?> persons
                            <?php endif; ?>
                            <span class="text-muted">(<?php echo count($group['tables']); ?>)</span>
                        </h6>
                        <?php if ($group['tables']): ?>
                            <div class="tables-grid" <?php echo $group['capacity'] === 6 ? 'style="max-width:220px;margin:0 auto;grid-template-columns:minmax(180px,1fr);"' : ''; ?>>
                                <?php foreach ($group['tables'] as $t): ?>
                                    <a href="<?php echo BASE_URL; ?>/admin/tables/edit.php?id=<?php echo (int)$t['id']; ?>"
                                       class="table-tile status-<?php echo e($t['status']); ?> text-decoration-none">
                                        <div class="table-num"><?php echo e($t['table_number']); ?></div>
                                        <div class="table-cap">
                                            <i class="fa-solid fa-user-group me-1"></i><?php echo (int)$t['capacity']; ?> seats
                                            <?php if (!empty($t['location'])): ?> &middot; <?php echo e($t['location']); ?><?php endif; ?>
                                        </div>
                                        <span class="badge-status badge-<?php echo e($statusColors[$t['status']] ?? 'secondary'); ?>">
                                            <?php echo e(TABLE_STATUS_LABELS[$t['status']] ?? $t['status']); ?>
                                        </span>
                                        <?php if (in_array($t['status'], ['occupied', 'cleaning'], true)): ?>
                                            <div class="table-timer"
                                                 data-seconds="<?php echo max(0, (int)$t['seconds_remaining']); ?>"
                                                 data-label="<?php echo e($t['timer_label']); ?>"
                                                 data-blocked="<?php echo $t['timer_blocked'] ? '1' : '0'; ?>"
                                                 data-next-status="<?php echo $t['status'] === 'occupied' ? 'Cleaning' : 'Available'; ?>">
                                                <i class="fa-solid fa-hourglass-half"></i>
                                                <span><?php echo e($t['timer_text']); ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="text-center text-muted">No matching tables.</p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Detailed list -->
<div class="crust-card">
    <div class="card-header">
        <h5><i class="fa-solid fa-list me-2 text-warning"></i>All Tables (<?php echo count($tables); ?>)</h5>
    </div>
    <div class="card-body">
        <?php if (!$tables): ?>
            <div class="empty-state">
                <i class="fa-solid fa-chair"></i>
                <h5>No tables to display</h5>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th style="width:60px;">#</th>
                            <th>Table Number</th>
                            <th>Capacity</th>
                            <th>Location</th>
                            <th>Status</th>
                            <th class="text-end" style="width:140px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tables as $i => $t): ?>
                            <tr>
                                <td><?php echo $i + 1; ?></td>
                                <td class="fw-600"><?php echo e($t['table_number']); ?></td>
                                <td><?php echo (int)$t['capacity']; ?> seats</td>
                                <td><?php echo e($t['location'] ?: '-'); ?></td>
                                <td>
                                    <span class="badge-status badge-<?php echo e($statusColors[$t['status']] ?? 'secondary'); ?>">
                                        <?php echo e(TABLE_STATUS_LABELS[$t['status']] ?? $t['status']); ?>
                                    </span>
                                    <?php if (in_array($t['status'], ['occupied', 'cleaning'], true)): ?>
                                        <div class="table-timer"
                                             data-seconds="<?php echo max(0, (int)$t['seconds_remaining']); ?>"
                                             data-label="<?php echo e($t['timer_label']); ?>"
                                             data-blocked="<?php echo $t['timer_blocked'] ? '1' : '0'; ?>"
                                             data-next-status="<?php echo $t['status'] === 'occupied' ? 'Cleaning' : 'Available'; ?>">
                                            <i class="fa-solid fa-hourglass-half"></i>
                                            <span><?php echo e($t['timer_text']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <?php if ($t['status'] === 'occupied'): ?>
                                        <form method="POST" action="<?php echo BASE_URL; ?>/admin/tables/release.php"
                                              class="d-inline" style="display:inline!important;">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
                                            <button type="submit" class="action-btn" title="Mark available"
                                                    aria-label="Mark <?php echo e($t['table_number']); ?> available"
                                                    data-confirm="Confirm the guests have finished dining and mark this table available?">
                                                <i class="fa-solid fa-check"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="<?php echo BASE_URL; ?>/admin/tables/edit.php?id=<?php echo (int)$t['id']; ?>"
                                       class="action-btn" title="Edit">
                                        <i class="fa-solid fa-pen"></i>
                                    </a>
                                    <form method="POST" action="<?php echo BASE_URL; ?>/admin/tables/delete.php"
                                          class="d-inline" style="display:inline!important;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int)$t['id']; ?>">
                                        <button type="submit" class="action-btn danger" title="Delete" data-confirm="Delete this table?">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php if ($countOccupied > 0 || $countCleaning > 0): ?>
<script>
(function() {
    const tableTimers = document.querySelectorAll('.table-timer');
    const SYNC_URL = <?php echo json_encode(BASE_URL . '/api/tables/sync_expired.php'); ?>;
    const CSRF_TOKEN = <?php echo json_encode(csrf_token()); ?>;

    function updateCountdowns() {
        tableTimers.forEach(function(timer) {
            const text = timer.querySelector('span');
            let seconds = Math.max(0, parseInt(timer.dataset.seconds, 10) || 0);
            if (seconds > 0) {
                seconds--;
                timer.dataset.seconds = String(seconds);
                const minutes = Math.floor(seconds / 60);
                const remainder = seconds % 60;
                text.textContent = timer.dataset.label
                    + String(minutes).padStart(2, '0') + ':'
                    + String(remainder).padStart(2, '0');
            } else {
                text.textContent = timer.dataset.blocked === '1'
                    ? 'Waiting for active order to finish'
                    : 'Changing to ' + timer.dataset.nextStatus + '...';
            }
        });
    }

    async function syncExpiredTables() {
        try {
            const response = await fetch(SYNC_URL, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ csrf_token: CSRF_TOKEN })
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const result = await response.json();
            if (result.success && result.changed > 0) {
                window.location.reload();
            }
        } catch (err) {
            console.warn('Table availability sync failed:', err);
        }
    }

    window.setInterval(updateCountdowns, 1000);
    window.setInterval(syncExpiredTables, 30000);
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
