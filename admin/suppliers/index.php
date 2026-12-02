<?php
/**
 * CRUST FOOD - Suppliers list.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'suppliers.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Filters
 +----------------------------------------------------------------*/
$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');

$where  = [];
$params = [];
if ($search !== '') {
    $where[]  = '(s.name LIKE ? OR s.contact_person LIKE ? OR s.phone LIKE ? OR s.email LIKE ?)';
    $like     = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($status, ['active', 'inactive'], true)) {
    $where[]  = 's.status = ?';
    $params[] = $status;
}
$whereSql = $where ? implode(' AND ', $where) : '1=1';

$sql = "SELECT s.*,
               (SELECT COUNT(*) FROM purchases p WHERE p.supplier_id = s.id) AS purchase_count
        FROM suppliers s
        WHERE $whereSql
        ORDER BY s.name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$suppliers = $stmt->fetchAll();

/* Stats */
$totalSuppliers = count_rows('suppliers');
$activeSuppliers = count_rows('suppliers', "status = 'active'");
$totalOutstanding = (float)$pdo->query("SELECT COALESCE(SUM(outstanding), 0) FROM suppliers")->fetchColumn();

$page_title = 'Suppliers';
$active     = 'suppliers';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-truck me-2 text-warning"></i>Suppliers</h2>
        <p class="breadcrumb-mini">Dashboard / Suppliers</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/suppliers/create.php" class="btn-crust">
        <i class="fa-solid fa-plus"></i> Add Supplier
    </a>
</div>

<!-- Stats -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-truck"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $totalSuppliers; ?></p><p class="stat-label">Total Suppliers</p></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $activeSuppliers; ?></p><p class="stat-label">Active</p></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-money-bill-wave"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo money($totalOutstanding); ?></p><p class="stat-label">Total Outstanding</p></div>
        </div>
    </div>
</div>

<!-- Filter bar -->
<div class="crust-card mb-4">
    <div class="card-body">
        <form method="GET" class="filter-bar d-flex flex-wrap gap-3 align-items-end">
            <div class="form-group flex-grow-1" style="min-width:240px;">
                <label class="form-label">Search</label>
                <input type="text" name="search" class="form-control"
                       placeholder="Name, contact, phone, email..."
                       value="<?php echo e($search); ?>">
            </div>
            <div class="form-group" style="min-width:180px;">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="">All statuses</option>
                    <option value="active"   <?php echo $status === 'active'   ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo $status === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <div class="form-group d-flex gap-2">
                <button type="submit" class="btn-crust-dark"><i class="fa-solid fa-filter"></i> Filter</button>
                <a href="<?php echo BASE_URL; ?>/admin/suppliers/" class="btn-outline-crust"><i class="fa-solid fa-rotate-left"></i> Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Suppliers table -->
<div class="crust-card">
    <div class="card-header">
        <h5><i class="fa-solid fa-list me-2 text-warning"></i>All Suppliers (<?php echo count($suppliers); ?>)</h5>
    </div>
    <div class="card-body">
        <?php if (!$suppliers): ?>
            <div class="empty-state">
                <i class="fa-solid fa-truck"></i>
                <h5>No suppliers found</h5>
                <p>Add your first supplier to start recording purchases.</p>
                <a href="<?php echo BASE_URL; ?>/admin/suppliers/create.php" class="btn-crust mt-2"><i class="fa-solid fa-plus"></i> Add Supplier</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Contact Person</th>
                            <th>Phone</th>
                            <th>Email</th>
                            <th>Outstanding</th>
                            <th>Status</th>
                            <th class="text-end" style="width:140px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($suppliers as $s): ?>
                            <tr>
                                <td>
                                    <span class="fw-600"><?php echo e($s['name']); ?></span>
                                    <div class="fs-7 text-muted"><?php echo (int)$s['purchase_count']; ?> purchase(s)</div>
                                </td>
                                <td><?php echo e($s['contact_person'] ?: '—'); ?></td>
                                <td><?php echo e($s['phone'] ?: '—'); ?></td>
                                <td><?php echo $s['email'] ? '<a href="mailto:' . e($s['email']) . '">' . e($s['email']) . '</a>' : '—'; ?></td>
                                <td>
                                    <?php if ((float)$s['outstanding'] > 0): ?>
                                        <span class="fw-700 text-danger"><?php echo money($s['outstanding']); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted"><?php echo money(0); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($s['status'] === 'active'): ?>
                                        <span class="badge-status badge-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-danger">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="<?php echo BASE_URL; ?>/admin/suppliers/view.php?id=<?php echo (int)$s['id']; ?>"
                                       class="action-btn" title="View"><i class="fa-solid fa-eye"></i></a>
                                    <a href="<?php echo BASE_URL; ?>/admin/suppliers/edit.php?id=<?php echo (int)$s['id']; ?>"
                                       class="action-btn" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <form method="POST" action="<?php echo BASE_URL; ?>/admin/suppliers/delete.php"
                                          class="d-inline" style="display:inline!important;">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>">
                                        <button type="submit" class="action-btn danger" title="Delete" data-confirm="Delete this supplier?">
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
<?php require __DIR__ . '/../../includes/footer.php';
