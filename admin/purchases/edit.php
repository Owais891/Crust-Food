<?php
/**
 * CRUST FOOD - Edit purchase (only if status = pending).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'purchases.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$purchase = find('purchases', $id);
if (!$purchase) {
    set_flash('error', 'Purchase not found.');
    redirect(BASE_URL . '/admin/purchases/');
}

if ($purchase['status'] !== 'pending') {
    set_flash('error', 'Only pending purchases can be edited. This purchase is ' . ucfirst($purchase['status']) . '.');
    redirect(BASE_URL . '/admin/purchases/view.php?id=' . $id);
}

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
        $chk = $pdo->prepare("SELECT status FROM suppliers WHERE id = ?");
        $chk->execute([$supplierId]);
        $selectedSupplierStatus = $chk->fetchColumn();
        if ($selectedSupplierStatus === false
            || ($selectedSupplierStatus !== 'active' && $supplierId !== (int)$purchase['supplier_id'])) {
            $errors[] = 'Selected supplier does not exist.';
        }
    }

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

        try {
            $pdo->beginTransaction();

            // Update purchase header
            $pdo->prepare(
                "UPDATE purchases
                 SET supplier_id = ?, total = ?, note = ?, updated_at = NOW()
                 WHERE id = ?"
            )->execute([
                $supplierId,
                $total,
                $note !== '' ? $note : null,
                $id,
            ]);

            // Replace items
            $pdo->prepare('DELETE FROM purchase_items WHERE purchase_id = ?')->execute([$id]);
            $insItem = $pdo->prepare(
                "INSERT INTO purchase_items (purchase_id, item_id, quantity, unit_cost, subtotal)
                 VALUES (?, ?, ?, ?, ?)"
            );
            foreach ($cart as $c) {
                $insItem->execute([
                    $id,
                    $c['item_id'],
                    $c['quantity'],
                    $c['unit_cost'],
                    $c['subtotal'],
                ]);
            }

            $pdo->commit();

            log_activity('Update Purchase', 'purchases', 'Updated purchase ' . $purchase['purchase_number'] . ' (ID #' . $id . ', total ' . $total . ')');
            set_flash('success', 'Purchase updated successfully.');
            redirect(BASE_URL . '/admin/purchases/view.php?id=' . $id);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash('error', 'Failed to update purchase: ' . $e->getMessage());
            redirect(BASE_URL . '/admin/purchases/edit.php?id=' . $id);
        }
    } else {
        set_flash('error', implode(' ', $errors));
    }
}

/* ----------------------------------------------------------------
 |  Load data
 +----------------------------------------------------------------*/
$suppliersStmt = $pdo->prepare(
    "SELECT id, name, contact_person, status
     FROM suppliers
     WHERE status = 'active' OR id = ?
     ORDER BY name ASC"
);
$suppliersStmt->execute([(int)$purchase['supplier_id']]);
$suppliers = $suppliersStmt->fetchAll();
$items     = $pdo->query("SELECT id, name, unit, unit_cost FROM inventory_items WHERE status = 'active' ORDER BY name ASC")->fetchAll();

$existingItemsStmt = $pdo->prepare(
    "SELECT pi.*, ii.name AS item_name, ii.unit AS item_unit
     FROM purchase_items pi
     JOIN inventory_items ii ON ii.id = pi.item_id
     WHERE pi.purchase_id = ?
     ORDER BY ii.name ASC"
);
$existingItemsStmt->execute([$id]);
$existingItems = $existingItemsStmt->fetchAll();

$statusLabels = [
    'pending'   => 'Pending',
    'received'  => 'Received',
    'cancelled' => 'Cancelled',
];

$page_title = 'Edit Purchase';
$active     = 'purchases';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-pen me-2 text-warning"></i>Edit <?php echo e($purchase['purchase_number']); ?></h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/purchases/">Purchases</a> / Edit</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/purchases/view.php?id=<?php echo (int)$purchase['id']; ?>" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<form method="POST" action="<?php echo BASE_URL; ?>/admin/purchases/edit.php?id=<?php echo $id; ?>" id="purForm">
    <?php echo csrf_field(); ?>
    <div class="row g-3">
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
                            <tbody id="itemsBody"></tbody>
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
                              placeholder="Optional note..."><?php echo e($purchase['note'] ?? ''); ?></textarea>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="crust-card mb-3">
                <div class="card-header"><h5><i class="fa-solid fa-truck text-warning me-2"></i>Supplier</h5></div>
                <div class="card-body">
                    <label class="form-label">Supplier <span class="required">*</span></label>
                    <select name="supplier_id" class="form-select" required>
                        <option value="">— Select supplier —</option>
                        <?php foreach ($suppliers as $s): ?>
                            <option value="<?php echo (int)$s['id']; ?>"
                                <?php echo (int)$purchase['supplier_id'] === (int)$s['id'] ? 'selected' : ''; ?>>
                                <?php echo e($s['name']); ?>
                                <?php echo $s['contact_person'] ? ' (' . e($s['contact_person']) . ')' : ''; ?>
                                <?php echo $s['status'] === 'inactive' ? ' — Inactive (existing purchase)' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="crust-card">
                <div class="card-header"><h5><i class="fa-solid fa-circle-info text-warning me-2"></i>Notice</h5></div>
                <div class="card-body fs-7">
                    <p class="mb-0"><i class="fa-solid fa-triangle-exclamation text-warning me-2"></i>Editing is only allowed while the purchase is <b>Pending</b>. Once received, stock is already added to inventory.</p>
                </div>
            </div>

            <button type="submit" class="btn-crust w-100 mt-3" id="submitBtn">
                <i class="fa-solid fa-save"></i> Update Purchase
            </button>
        </div>
    </div>
</form>

<script>
const ITEMS = <?php echo json_encode($items); ?>;
const EXISTING = <?php echo json_encode(array_map(fn($i) => [
    'item_id'   => (int)$i['item_id'],
    'quantity'  => (float)$i['quantity'],
    'unit_cost' => (float)$i['unit_cost'],
], $existingItems)); ?>;
const CURRENCY = <?php echo json_encode(setting('currency_symbol', 'Rs ')); ?>;

const itemsBody   = document.getElementById('itemsBody');
const addRowBtn   = document.getElementById('addRowBtn');
const sumSubtotal = document.getElementById('sumSubtotal');
const sumTotal    = document.getElementById('sumTotal');
const purForm     = document.getElementById('purForm');

function fmtMoney(n) {
    return CURRENCY + Number(n).toLocaleString(undefined, {maximumFractionDigits: 0});
}

function makeRow(preselect) {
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

    const sel  = tr.querySelector('.item-sel');
    const qty  = tr.querySelector('.qty');
    const cost = tr.querySelector('.cost');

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

    if (preselect) {
        sel.value = preselect.item_id;
        qty.value  = preselect.quantity;
        cost.value = preselect.unit_cost.toFixed(2);
        recomputeRow(tr);
    } else {
        recomputeTotal();
    }
}

function recomputeRow(tr) {
    const qty  = parseFloat(tr.querySelector('.qty').value)  || 0;
    const cost = parseFloat(tr.querySelector('.cost').value) || 0;
    tr.querySelector('.subtotal').textContent = fmtMoney(qty * cost);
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

addRowBtn.addEventListener('click', () => makeRow(null));

// Pre-populate existing items
EXISTING.forEach(e => makeRow(e));

purForm.addEventListener('submit', e => {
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
    itemsBody.querySelectorAll('.pur-row').forEach(tr => {
        const sel = tr.querySelector('.item-sel');
        const qty = parseFloat(tr.querySelector('.qty').value) || 0;
        if (!sel.value || qty <= 0) tr.remove();
    });
});
</script>

<?php require __DIR__ . '/../../includes/footer.php';
