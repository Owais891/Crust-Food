<?php
/**
 * CRUST FOOD - Create purchase order (dynamic items, status starts as 'pending').
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'purchases.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Handle POST
 +----------------------------------------------------------------*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $supplierId = (int)($_POST['supplier_id'] ?? 0);
    $note       = trim($_POST['note'] ?? '');
    $itemIds    = $_POST['item_id']    ?? [];
    $qtys       = $_POST['quantity']   ?? [];
    $costs      = $_POST['unit_cost']  ?? [];

    $errors = [];

    if ($supplierId <= 0) {
        $errors[] = 'Please select a supplier.';
    } else {
        $chk = $pdo->prepare("SELECT 1 FROM suppliers WHERE id = ? AND status = 'active'");
        $chk->execute([$supplierId]);
        if (!$chk->fetch()) {
            $errors[] = 'Selected supplier does not exist or is inactive.';
        }
    }

    // Build cart
    $cart = [];
    if ($itemIds) {
        foreach ($itemIds as $i => $iid) {
            $iid = (int)$iid;
            if ($iid <= 0) continue;
            $qty  = (float)($qtys[$i]  ?? 0);
            $cost = trim($costs[$i] ?? '');
            if ($qty <= 0) continue;
            if ($cost === '' || !is_numeric($cost) || (float)$cost < 0) {
                $errors[] = 'Invalid unit cost for item row #' . ($i + 1) . '.';
                continue;
            }
            $cart[] = [
                'item_id'   => $iid,
                'quantity'  => $qty,
                'unit_cost' => (float)$cost,
                'subtotal'  => round($qty * (float)$cost, 2),
            ];
        }
    }

    if (!$cart && !$errors) {
        $errors[] = 'Please add at least one item to the purchase.';
    }

    if (!$errors) {
        // Validate all item IDs exist
        $idList = implode(',', array_fill(0, count($cart), '?'));
        $checkStmt = $pdo->prepare("SELECT id FROM inventory_items WHERE id IN ($idList)");
        $checkStmt->execute(array_column($cart, 'item_id'));
        $validIds = $checkStmt->fetchAll(PDO::FETCH_COLUMN);
        if (count($validIds) !== count(array_unique(array_column($cart, 'item_id')))) {
            $errors[] = 'One or more selected inventory items do not exist.';
        }
    }

    if (!$errors) {
        $total = round(array_sum(array_column($cart, 'subtotal')), 2);
        $purchaseNumber = generate_purchase_number();

        try {
            $pdo->beginTransaction();

            $insPur = $pdo->prepare(
                "INSERT INTO purchases
                    (purchase_number, supplier_id, total, paid, status, note, created_by, created_at, updated_at)
                 VALUES (?, ?, ?, 0.00, 'pending', ?, ?, NOW(), NOW())"
            );
            $insPur->execute([
                $purchaseNumber,
                $supplierId,
                $total,
                $note !== '' ? $note : null,
                $_SESSION['user_id'] ?? null,
            ]);
            $newPurId = (int)$pdo->lastInsertId();

            $insItem = $pdo->prepare(
                "INSERT INTO purchase_items (purchase_id, item_id, quantity, unit_cost, subtotal)
                 VALUES (?, ?, ?, ?, ?)"
            );
            foreach ($cart as $c) {
                $insItem->execute([
                    $newPurId,
                    $c['item_id'],
                    $c['quantity'],
                    $c['unit_cost'],
                    $c['subtotal'],
                ]);
            }

            $pdo->commit();

            log_activity('Create Purchase', 'purchases', 'Created purchase ' . $purchaseNumber . ' (supplier #' . $supplierId . ', total ' . $total . ')');
            set_flash('success', 'Purchase ' . $purchaseNumber . ' created. Status: Pending. Receive stock to add to inventory.');
            redirect(BASE_URL . '/admin/purchases/view.php?id=' . $newPurId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Failed to create purchase: ' . $e->getMessage());
            redirect(BASE_URL . '/admin/purchases/create.php');
        }
    } else {
        // Stash errors in flash (since we redirect-less here, show inline below by re-populating form)
        set_flash('error', implode(' ', $errors));
        redirect(BASE_URL . '/admin/purchases/create.php?supplier_id=' . $supplierId);
    }
}

/* ----------------------------------------------------------------
 |  Page data
 +----------------------------------------------------------------*/
$suppliers = $pdo->query("SELECT id, name, contact_person FROM suppliers WHERE status = 'active' ORDER BY name ASC")->fetchAll();
$items     = $pdo->query("SELECT id, name, unit, unit_cost FROM inventory_items WHERE status = 'active' ORDER BY name ASC")->fetchAll();

$preselectedSupplier = (int)($_GET['supplier_id'] ?? 0);

$page_title = 'New Purchase';
$active     = 'purchases';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-cart-plus me-2 text-warning"></i>New Purchase Order</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/purchases/">Purchases</a> / New</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/purchases/" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<?php if (!$suppliers): ?>
    <div class="crust-card">
        <div class="card-body">
            <div class="alert alert-warning mb-0">
                <i class="fa-solid fa-triangle-exclamation me-2"></i>
                No active suppliers exist. <a href="<?php echo BASE_URL; ?>/admin/suppliers/create.php">Add a supplier first</a>.
            </div>
        </div>
    </div>
<?php elseif (!$items): ?>
    <div class="crust-card">
        <div class="card-body">
            <div class="alert alert-warning mb-0">
                <i class="fa-solid fa-triangle-exclamation me-2"></i>
                No active inventory items exist. <a href="<?php echo BASE_URL; ?>/admin/inventory/create.php">Add inventory items first</a>.
            </div>
        </div>
    </div>
<?php else: ?>
<form method="POST" action="<?php echo BASE_URL; ?>/admin/purchases/create.php" id="purForm">
    <?php echo csrf_field(); ?>
    <div class="row g-3">
        <!-- Left: items -->
        <div class="col-lg-8">
            <div class="crust-card">
                <div class="card-header">
                    <h5><i class="fa-solid fa-boxes-stacked text-warning me-2"></i>Purchase Items</h5>
                    <button type="button" class="btn-crust btn-sm" id="addRowBtn">
                        <i class="fa-solid fa-plus"></i> Add Row
                    </button>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table-crust" id="itemsTable">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th style="width:120px;">Quantity</th>
                                    <th style="width:140px;">Unit Cost</th>
                                    <th style="width:140px;">Subtotal</th>
                                    <th style="width:60px;"></th>
                                </tr>
                            </thead>
                            <tbody id="itemsBody">
                                <!-- rows injected by JS -->
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-end mt-3">
                        <table class="table table-borderless table-sm" style="max-width:300px;">
                            <tr>
                                <td class="text-end text-muted">Subtotal</td>
                                <td class="text-end fw-600" id="sumSubtotal"><?php echo money(0); ?></td>
                            </tr>
                            <tr>
                                <td class="text-end text-muted fs-5 fw-700">Total</td>
                                <td class="text-end fw-800 fs-5 text-warning" id="sumTotal"><?php echo money(0); ?></td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>

            <div class="crust-card">
                <div class="card-header"><h5><i class="fa-solid fa-note-sticky text-warning me-2"></i>Notes</h5></div>
                <div class="card-body">
                    <textarea name="note" class="form-control" rows="2"
                              placeholder="Optional note about this purchase..."></textarea>
                </div>
            </div>
        </div>

        <!-- Right: supplier info -->
        <div class="col-lg-4">
            <div class="crust-card mb-3">
                <div class="card-header"><h5><i class="fa-solid fa-truck text-warning me-2"></i>Supplier</h5></div>
                <div class="card-body">
                    <label class="form-label">Supplier <span class="required">*</span></label>
                    <select name="supplier_id" class="form-select" required>
                        <option value="">— Select supplier —</option>
                        <?php foreach ($suppliers as $s): ?>
                            <option value="<?php echo (int)$s['id']; ?>"
                                <?php echo $preselectedSupplier === (int)$s['id'] ? 'selected' : ''; ?>>
                                <?php echo e($s['name']); ?>
                                <?php echo $s['contact_person'] ? ' (' . e($s['contact_person']) . ')' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="mt-3">
                        <a href="<?php echo BASE_URL; ?>/admin/suppliers/create.php" target="_blank" class="fs-7">
                            <i class="fa-solid fa-plus"></i> Add new supplier
                        </a>
                    </div>
                </div>
            </div>

            <div class="crust-card">
                <div class="card-header"><h5><i class="fa-solid fa-circle-info text-warning me-2"></i>How it works</h5></div>
                <div class="card-body fs-7">
                    <p><i class="fa-solid fa-check text-success me-2"></i>Purchase is created with status <b>Pending</b>. Stock is <b>not</b> added yet.</p>
                    <p><i class="fa-solid fa-check text-success me-2"></i>Click <b>Receive Stock</b> on the purchase page to add stock and update the supplier's outstanding balance.</p>
                    <p><i class="fa-solid fa-check text-success me-2"></i>After receiving stock, use <b>Record Payment</b> to enter full or partial supplier payments. The status changes to <b>Paid</b> when the remaining due reaches zero.</p>
                    <p class="mb-0"><i class="fa-solid fa-check text-success me-2"></i>You can edit the purchase while it remains pending.</p>
                </div>
            </div>

            <button type="submit" class="btn-crust w-100 mt-3" id="submitBtn">
                <i class="fa-solid fa-save"></i> Create Purchase
            </button>
        </div>
    </div>
</form>

<script>
const ITEMS = <?php echo json_encode($items); ?>;
const CURRENCY = <?php echo json_encode(setting('currency_symbol', 'Rs ')); ?>;

const itemsBody   = document.getElementById('itemsBody');
const addRowBtn   = document.getElementById('addRowBtn');
const sumSubtotal = document.getElementById('sumSubtotal');
const sumTotal    = document.getElementById('sumTotal');
const purForm     = document.getElementById('purForm');

function fmtMoney(n) {
    return CURRENCY + Number(n).toLocaleString(undefined, {maximumFractionDigits: 0});
}

function makeRow() {
    const tr = document.createElement('tr');
    tr.className = 'pur-row';

    const options = '<option value="">— Select item —</option>' +
        ITEMS.map(i => `<option value="${i.id}" data-unit="${i.unit}" data-cost="${i.unit_cost}">${i.name} (${i.unit})</option>`).join('');

    tr.innerHTML = `
        <td><select name="item_id[]" class="form-select form-select-sm item-sel" required>${options}</select></td>
        <td><input type="number" name="quantity[]" class="form-control form-control-sm qty" step="0.001" min="0.001" value="" placeholder="0"></td>
        <td><input type="number" name="unit_cost[]" class="form-control form-control-sm cost" step="0.01" min="0" value="" placeholder="0.00"></td>
        <td class="text-end fw-600 subtotal">${fmtMoney(0)}</td>
        <td class="text-end"><button type="button" class="action-btn danger remove-row" title="Remove"><i class="fa-solid fa-xmark"></i></button></td>
    `;

    const sel = tr.querySelector('.item-sel');
    const qty = tr.querySelector('.qty');
    const cost= tr.querySelector('.cost');
    const sub = tr.querySelector('.subtotal');

    sel.addEventListener('change', () => {
        const opt = sel.options[sel.selectedIndex];
        if (opt && opt.dataset.cost) {
            cost.value = parseFloat(opt.dataset.cost).toFixed(2);
        }
        recomputeRow(tr);
    });
    qty.addEventListener('input',  () => recomputeRow(tr));
    cost.addEventListener('input', () => recomputeRow(tr));

    tr.querySelector('.remove-row').addEventListener('click', () => {
        tr.remove();
        recomputeTotal();
    });

    itemsBody.appendChild(tr);
    recomputeTotal();
}

function recomputeRow(tr) {
    const qty  = parseFloat(tr.querySelector('.qty').value)  || 0;
    const cost = parseFloat(tr.querySelector('.cost').value) || 0;
    const sub  = qty * cost;
    tr.querySelector('.subtotal').textContent = fmtMoney(sub);
    recomputeTotal();
}

function recomputeTotal() {
    let total = 0;
    itemsBody.querySelectorAll('.pur-row').forEach(tr => {
        const qty  = parseFloat(tr.querySelector('.qty').value)  || 0;
        const cost = parseFloat(tr.querySelector('.cost').value) || 0;
        total += qty * cost;
    });
    sumSubtotal.textContent = fmtMoney(total);
    sumTotal.textContent    = fmtMoney(total);
}

addRowBtn.addEventListener('click', makeRow);

// Start with one empty row
makeRow();

purForm.addEventListener('submit', e => {
    // Validate at least one item with qty > 0
    let hasItem = false;
    itemsBody.querySelectorAll('.pur-row').forEach(tr => {
        const sel = tr.querySelector('.item-sel');
        const qty = parseFloat(tr.querySelector('.qty').value) || 0;
        if (sel.value && qty > 0) hasItem = true;
    });
    if (!hasItem) {
        e.preventDefault();
        alert('Please add at least one item with a quantity greater than zero.');
        return;
    }
    // Remove empty rows so they don't cause server-side issues
    itemsBody.querySelectorAll('.pur-row').forEach(tr => {
        const sel = tr.querySelector('.item-sel');
        const qty = parseFloat(tr.querySelector('.qty').value) || 0;
        if (!sel.value || qty <= 0) {
            tr.remove();
        }
    });
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php';
