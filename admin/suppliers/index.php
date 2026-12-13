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
$statusInput = $_GET['status'] ?? 'active';
$status = is_scalar($statusInput) ? trim((string)$statusInput) : 'active';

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
$activeSuppliers = count_rows('suppliers', "status = 'active'");
$archivedSuppliers = count_rows('suppliers', "status = 'inactive'");
$totalOutstanding = (float)$pdo->query("SELECT COALESCE(SUM(outstanding), 0) FROM suppliers")->fetchColumn();
$suppliersWithBalance = $pdo->query(
    'SELECT id, name, outstanding FROM suppliers WHERE outstanding > 0 ORDER BY name ASC'
)->fetchAll();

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
            <div class="stat-info"><p class="stat-value"><?php echo $activeSuppliers; ?></p><p class="stat-label">Active Suppliers</p></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-green-soft"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-info"><p class="stat-value"><?php echo $archivedSuppliers; ?></p><p class="stat-label">Archived Suppliers</p></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon bg-red-soft"><i class="fa-solid fa-money-bill-wave"></i></div>
            <div class="stat-info">
                <p class="stat-value"><?php echo money($totalOutstanding); ?></p>
                <p class="stat-label">Total Outstanding</p>
                <?php if ($totalOutstanding > 0): ?>
                    <button type="button" class="btn-outline-crust btn-sm mt-2"
                            data-bs-toggle="modal" data-bs-target="#supplierPaymentModal">
                        <i class="fa-solid fa-money-bill-wave"></i> Record Payment
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Filter bar -->
<div class="crust-card mb-4">
    <div class="card-body">
        <form method="GET" class="filter-bar d-flex flex-wrap gap-3 align-items-end">
            <div class="form-group flex-grow-1" style="min-width:240px;">
                <label class="form-label" for="supplier-search">Search</label>
                <div class="search-autocomplete">
                    <input type="text" id="supplier-search" name="search" class="form-control"
                           placeholder="Name, contact, phone, email..." autocomplete="off"
                           role="combobox" aria-autocomplete="list" aria-expanded="false"
                           aria-controls="supplier-search-suggestions"
                           value="<?php echo e($search); ?>">
                    <div id="supplier-search-suggestions" class="search-suggestions" role="listbox" hidden></div>
                </div>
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

<script>
(function() {
    const input = document.getElementById('supplier-search');
    const statusSelect = document.querySelector('select[name="status"]');
    const suggestionList = document.getElementById('supplier-search-suggestions');
    const suggestUrl = <?php echo json_encode(BASE_URL . '/api/suppliers/suggest.php'); ?>;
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
            option.className = 'search-suggestion';
            option.id = 'supplier-search-option-' + index;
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

    async function loadSuggestions() {
        const query = input.value.trim();
        const currentRequestId = ++requestId;
        window.clearTimeout(debounceTimer);
        closeSuggestions();
        if (!query) return;

        const params = new URLSearchParams({ q: query, status: statusSelect.value });
        debounceTimer = window.setTimeout(async function() {
            try {
                const response = await fetch(suggestUrl + '?' + params.toString(), {
                    credentials: 'same-origin'
                });
                if (!response.ok) throw new Error('HTTP ' + response.status);
                const data = await response.json();
                if (currentRequestId !== requestId) return;
                if (!data.success || !Array.isArray(data.names)) {
                    throw new Error('Invalid supplier suggestions response.');
                }
                renderSuggestions(data.names);
            } catch (err) {
                if (currentRequestId === requestId) {
                    console.warn('Supplier search suggestions failed:', err);
                }
            }
        }, 200);
    }

    input.addEventListener('input', loadSuggestions);
    statusSelect.addEventListener('change', loadSuggestions);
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

<!-- Suppliers table -->
<div class="crust-card">
    <div class="card-header">
        <h5><i class="fa-solid fa-list me-2 text-warning"></i>Suppliers (<?php echo count($suppliers); ?>)</h5>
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
                            <th class="text-end" style="width:180px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($suppliers as $s):
                            $canDelete = (int)$s['purchase_count'] === 0 && (float)$s['outstanding'] <= 0;
                            $canArchive = !$canDelete && $s['status'] === 'active';
                        ?>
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
                                    <?php if ((float)$s['outstanding'] > 0): ?>
                                        <button type="button" class="action-btn" title="Record Payment"
                                                data-bs-toggle="modal" data-bs-target="#supplierPaymentModal"
                                                data-supplier-id="<?php echo (int)$s['id']; ?>">
                                            <i class="fa-solid fa-money-bill-wave"></i>
                                        </button>
                                    <?php endif; ?>
                                    <a href="<?php echo BASE_URL; ?>/admin/suppliers/view.php?id=<?php echo (int)$s['id']; ?>"
                                       class="action-btn" title="View"><i class="fa-solid fa-eye"></i></a>
                                    <a href="<?php echo BASE_URL; ?>/admin/suppliers/edit.php?id=<?php echo (int)$s['id']; ?>"
                                       class="action-btn" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <?php if ($canDelete || $canArchive): ?>
                                        <form method="POST" action="<?php echo BASE_URL; ?>/admin/suppliers/delete.php"
                                              class="d-inline" style="display:inline!important;">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>">
                                            <button type="submit" class="action-btn danger"
                                                    title="<?php echo $canDelete ? 'Delete' : 'Archive'; ?>"
                                                    data-confirm="<?php echo $canDelete
                                                        ? 'Permanently delete this supplier?'
                                                        : 'This supplier has purchase history or an outstanding balance. Archive it and preserve those records?'; ?>">
                                                <i class="fa-solid <?php echo $canDelete ? 'fa-trash' : 'fa-box-archive'; ?>"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted fs-7">Archived</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($totalOutstanding > 0): ?>
<div class="modal fade" id="supplierPaymentModal" tabindex="-1" aria-labelledby="supplierPaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="<?php echo BASE_URL; ?>/admin/suppliers/pay.php">
                <?php echo csrf_field(); ?>
                <div class="modal-header">
                    <h5 class="modal-title" id="supplierPaymentModalLabel">Record Supplier Payment</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label" for="paymentSupplierSelect">Supplier <span class="required">*</span></label>
                        <select name="id" id="paymentSupplierSelect" class="form-select" required>
                            <option value="">— Select supplier —</option>
                            <?php foreach ($suppliersWithBalance as $supplierWithBalance): ?>
                                <option value="<?php echo (int)$supplierWithBalance['id']; ?>"
                                        data-outstanding="<?php echo number_format((float)$supplierWithBalance['outstanding'], 2, '.', ''); ?>">
                                    <?php echo e($supplierWithBalance['name']); ?>
                                    (Outstanding: <?php echo e(money($supplierWithBalance['outstanding'])); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="supplierPaymentAmount">Amount <span class="required">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text"><?php echo e(setting('currency_symbol', 'Rs ')); ?></span>
                            <input type="number" name="amount" id="supplierPaymentAmount" class="form-control"
                                   min="0.01" step="0.01" required disabled>
                        </div>
                        <small class="text-muted" id="supplierPaymentHint">Select a supplier to fill its outstanding balance.</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="supplierPaymentMethod">Payment Method <span class="required">*</span></label>
                        <select name="method" id="supplierPaymentMethod" class="form-select" required>
                            <?php foreach (PAYMENT_METHODS as $method): ?>
                                <option value="<?php echo e($method); ?>"><?php echo e(PAYMENT_METHOD_LABELS[$method]); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="supplierPaymentReference">Reference / Transaction ID</label>
                        <input type="text" name="reference" id="supplierPaymentReference" class="form-control" maxlength="150">
                    </div>
                    <p class="text-muted fs-7 mt-3 mb-0">You can edit the amount for a partial payment. Select one supplier for each payment.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-outline-crust" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-crust"><i class="fa-solid fa-check"></i> Save Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(function() {
    const modal = document.getElementById('supplierPaymentModal');
    const supplierSelect = document.getElementById('paymentSupplierSelect');
    const amountInput = document.getElementById('supplierPaymentAmount');
    const hint = document.getElementById('supplierPaymentHint');

    function updatePaymentAmount() {
        const option = supplierSelect.options[supplierSelect.selectedIndex];
        const outstanding = option && option.dataset.outstanding
            ? Number(option.dataset.outstanding)
            : 0;
        amountInput.disabled = outstanding <= 0;
        amountInput.value = outstanding > 0 ? outstanding.toFixed(2) : '';
        amountInput.max = outstanding > 0 ? outstanding.toFixed(2) : '';
        hint.textContent = outstanding > 0
            ? 'Full outstanding balance filled in. You may enter a smaller partial payment.'
            : 'Select a supplier to fill its outstanding balance.';
    }

    modal.addEventListener('show.bs.modal', function(event) {
        const trigger = event.relatedTarget;
        supplierSelect.value = trigger ? trigger.getAttribute('data-supplier-id') || '' : '';
        updatePaymentAmount();
    });
    supplierSelect.addEventListener('change', updatePaymentAmount);
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php';
