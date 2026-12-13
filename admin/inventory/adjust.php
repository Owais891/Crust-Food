<?php
/**
 * CRUST FOOD - Adjust inventory stock (add / remove / damage / adjustment)
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/inventory_functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'inventory.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$idInput = $_GET['id'] ?? '';
$id = is_scalar($idInput) ? filter_var((string)$idInput, FILTER_VALIDATE_INT) : false;
if ($id === false || $id < 1) {
    set_flash('error', 'Inventory item not found.');
    redirect(BASE_URL . '/admin/inventory/?tab=items');
}

$itemStmt = $pdo->prepare(
    'SELECT id, name, unit, quantity, min_quantity, unit_cost
     FROM inventory_items
     WHERE id = ?'
);
$itemStmt->execute([$id]);
$item = $itemStmt->fetch(PDO::FETCH_ASSOC);
if (!$item) {
    set_flash('error', 'Inventory item not found.');
    redirect(BASE_URL . '/admin/inventory/?tab=items');
}

$errors = [];
$form = [
    'mode'      => 'add',          // add | remove | adjustment
    'sub_type'  => 'purchase',     // when add: purchase ; when remove: usage | damage
    'quantity'  => '',
    'unit_cost' => $item['unit_cost'],
    'reference' => '',
    'note'      => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $modeInput = $_POST['mode'] ?? '';
    $form['mode'] = is_string($modeInput) && in_array($modeInput, ['add', 'remove', 'adjustment'], true)
        ? $modeInput
        : 'add';
    $form['quantity'] = is_scalar($_POST['quantity'] ?? null)
        ? trim((string)$_POST['quantity'])
        : '';
    $form['unit_cost'] = is_scalar($_POST['unit_cost'] ?? null)
        ? trim((string)$_POST['unit_cost'])
        : '';
    $form['reference'] = is_scalar($_POST['reference'] ?? null)
        ? trim((string)$_POST['reference'])
        : '';
    $form['note'] = is_scalar($_POST['note'] ?? null)
        ? trim((string)$_POST['note'])
        : '';

    if (!is_string($modeInput) || !in_array($modeInput, ['add', 'remove', 'adjustment'], true)) {
        $errors[] = 'Select a valid stock action.';
    }

    // Map mode to transaction type
    if ($form['mode'] === 'add') {
        $form['sub_type'] = 'purchase';
        $txnType = 'purchase';
        $sign    = 1; // adds to stock
    } elseif ($form['mode'] === 'remove') {
        $subTypeInput = $_POST['sub_type'] ?? '';
        $form['sub_type'] = is_string($subTypeInput) && in_array($subTypeInput, ['usage', 'damage'], true)
            ? $subTypeInput
            : 'usage';
        if (!is_string($subTypeInput) || !in_array($subTypeInput, ['usage', 'damage'], true)) {
            $errors[] = 'Select a valid removal reason.';
        }
        $txnType = $form['sub_type'];
        $sign    = -1;
    } else { // adjustment
        $txnType = 'adjustment';
        $sign    = 0;
    }

    $quantityPattern = $txnType === 'adjustment'
        ? '/^-?\d{1,9}(?:\.\d{1,3})?$/'
        : '/^\d{1,9}(?:\.\d{1,3})?$/';
    if (!preg_match($quantityPattern, $form['quantity']) || !is_numeric($form['quantity'])) {
        $errors[] = $txnType === 'adjustment'
            ? 'Adjustment quantity must be a non-zero number with up to 3 decimal places.'
            : 'Quantity must be a positive number with up to 3 decimal places.';
    } elseif (($txnType === 'adjustment' && (float)$form['quantity'] == 0.0)
        || ($txnType !== 'adjustment' && (float)$form['quantity'] <= 0)) {
        $errors[] = $txnType === 'adjustment'
            ? 'Adjustment quantity cannot be zero.'
            : 'Quantity must be greater than zero.';
    }
    if ($txnType === 'purchase' && $form['unit_cost'] !== ''
        && (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $form['unit_cost']) || !is_numeric($form['unit_cost']))) {
        $errors[] = 'Unit cost must be a non-negative amount with up to 2 decimal places.';
    }
    if (mb_strlen($form['reference']) > 150) {
        $errors[] = 'Reference must not exceed 150 characters.';
    }
    if (mb_strlen($form['note']) > 255) {
        $errors[] = 'Note must not exceed 255 characters.';
    }

    if (!$errors) {
        $qty = (float)$form['quantity'];
        $delta = $txnType === 'adjustment' ? $qty : $sign * $qty;
        $updated = false;

        try {
            $pdo->beginTransaction();

            $lockStmt = $pdo->prepare(
                'SELECT name, unit, quantity, min_quantity, unit_cost
                 FROM inventory_items
                 WHERE id = ?
                 FOR UPDATE'
            );
            $lockStmt->execute([$id]);
            $lockedItem = $lockStmt->fetch(PDO::FETCH_ASSOC);
            if (!$lockedItem) {
                $pdo->rollBack();
                set_flash('error', 'Inventory item no longer exists.');
                redirect(BASE_URL . '/admin/inventory/?tab=items');
            }

            $item = $lockedItem;
            $currentQty = (float)$lockedItem['quantity'];
            $newQty = round($currentQty + $delta, 3);
            if ($newQty < 0) {
                $pdo->rollBack();
                $errors[] = $txnType === 'adjustment'
                    ? 'Adjustment would make stock negative. Current stock: ' . $currentQty . ' ' . $item['unit'] . '.'
                    : 'Insufficient stock. Current stock: ' . $currentQty . ' ' . $item['unit'] . ', trying to remove ' . $qty . '.';
            } else {
                $newUnitCost = $txnType === 'purchase' && $form['unit_cost'] !== ''
                    ? (float)$form['unit_cost']
                    : (float)$lockedItem['unit_cost'];

                $pdo->prepare(
                    'UPDATE inventory_items
                     SET quantity = ?, unit_cost = ?, updated_at = NOW()
                     WHERE id = ?'
                )->execute([$newQty, $newUnitCost, $id]);

                $transactionQty = $txnType === 'adjustment' ? $qty : abs($qty);
                $transactionCost = $txnType === 'purchase' ? $newUnitCost : 0.00;
                $pdo->prepare(
                    "INSERT INTO inventory_transactions
                        (item_id, type, quantity, unit_cost, reference, note, created_by, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
                )->execute([
                    $id,
                    $txnType,
                    $transactionQty,
                    $transactionCost,
                    $form['reference'] !== '' ? $form['reference'] : null,
                    $form['note'] !== '' ? $form['note'] : null,
                    $_SESSION['user_id'] ?? null,
                ]);

                sync_food_availability($pdo);
                $pdo->commit();
                $updated = true;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Could not adjust stock. ' . $e->getMessage();
        }

        if ($updated) {
            $direction = $delta > 0 ? 'added' : 'removed';
            $description = sprintf(
                '%s %s %s %s for item "%s" (ID #%d) — new qty %s',
                ucfirst($txnType),
                abs($qty),
                $item['unit'],
                $direction,
                $item['name'],
                $id,
                $newQty
            );
            log_activity('Adjust Inventory', 'inventory', $description);
            set_flash('success', 'Stock adjusted successfully. New quantity: ' . rtrim(rtrim(number_format($newQty, 3), '0'), '.') . ' ' . $item['unit'] . '.');
            redirect(BASE_URL . '/admin/inventory/history.php?id=' . $id);
        }
    }
}

$page_title = 'Adjust Stock';
$active     = 'inventory';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-sliders me-2 text-warning"></i>Adjust Stock</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/inventory/">Inventory</a> / Adjust</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=items" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
</div>

<div class="row">
    <div class="col-lg-8">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-box me-2 text-warning"></i><?php echo e($item['name']); ?></h5></div>
            <div class="card-body">
                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $err): ?>
                                <li><?php echo e($err); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <table class="table table-borderless table-sm mb-4">
                    <tr>
                        <td class="text-muted" style="width:160px;">Current Quantity</td>
                        <td class="fw-700 fs-5"><?php echo e(rtrim(rtrim(number_format((float)$item['quantity'], 3), '0'), '.')); ?> <?php echo e($item['unit']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Minimum Level</td>
                        <td><?php echo e(rtrim(rtrim(number_format((float)$item['min_quantity'], 3), '0'), '.')); ?> <?php echo e($item['unit']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Unit Cost</td>
                        <td><?php echo money($item['unit_cost']); ?></td>
                    </tr>
                </table>

                <form method="POST" action="<?php echo BASE_URL; ?>/admin/inventory/adjust.php?id=<?php echo $id; ?>" data-validate id="adjustForm">
                    <?php echo csrf_field(); ?>

                    <label class="form-label">Action</label>
                    <div class="btn-group w-100 mb-3" role="group">
                        <input type="radio" class="btn-check" name="mode" id="m_add" value="add" <?php echo $form['mode'] === 'add' ? 'checked' : ''; ?>>
                        <label class="btn btn-outline-success" for="m_add"><i class="fa-solid fa-plus"></i> Add Stock (Purchase)</label>

                        <input type="radio" class="btn-check" name="mode" id="m_remove" value="remove" <?php echo $form['mode'] === 'remove' ? 'checked' : ''; ?>>
                        <label class="btn btn-outline-danger" for="m_remove"><i class="fa-solid fa-minus"></i> Remove Stock</label>

                        <input type="radio" class="btn-check" name="mode" id="m_adj" value="adjustment" <?php echo $form['mode'] === 'adjustment' ? 'checked' : ''; ?>>
                        <label class="btn btn-outline-info" for="m_adj"><i class="fa-solid fa-sliders"></i> Adjustment</label>
                    </div>

                    <!-- Remove subtype: usage or damage -->
                    <div class="mb-3" id="removeTypeField" style="display:none;">
                        <label class="form-label">Removal Reason</label>
                        <div class="btn-group w-100" role="group">
                            <input type="radio" class="btn-check" name="sub_type" id="s_usage" value="usage" <?php echo $form['sub_type'] === 'usage' ? 'checked' : ''; ?>>
                            <label class="btn btn-outline-warning" for="s_usage"><i class="fa-solid fa-utensils"></i> Usage (consumed)</label>

                            <input type="radio" class="btn-check" name="sub_type" id="s_damage" value="damage" <?php echo $form['sub_type'] === 'damage' ? 'checked' : ''; ?>>
                            <label class="btn btn-outline-danger" for="s_damage"><i class="fa-solid fa-triangle-exclamation"></i> Damage / Wastage</label>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label" id="qtyLabel">Quantity <span class="required">*</span></label>
                            <input type="number" name="quantity" class="form-control"
                                   step="0.001" min="0.001"
                                   value="<?php echo e($form['quantity']); ?>"
                                   placeholder="0.000">
                            <small class="text-muted fs-7" id="qtyHelp">Enter a positive quantity to add or remove.</small>
                        </div>
                        <div class="col-md-6 mb-3" id="costField" style="display:none;">
                            <label class="form-label">Unit Cost</label>
                            <div class="input-group">
                                <span class="input-group-text"><?php echo e(setting('currency_symbol', 'Rs ')); ?></span>
                                <input type="number" name="unit_cost" class="form-control"
                                       step="0.01" min="0"
                                       value="<?php echo e($form['unit_cost']); ?>">
                            </div>
                            <small class="text-muted fs-7">Per-unit purchase cost (recorded with this transaction).</small>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Reference <small class="text-muted">(optional)</small></label>
                        <input type="text" name="reference" class="form-control"
                               value="<?php echo e($form['reference']); ?>"
                               placeholder="e.g. PUR-20240101-AB12, invoice #">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Note <small class="text-muted">(optional)</small></label>
                        <textarea name="note" class="form-control" rows="2"
                                  placeholder="Short reason for this adjustment..."><?php echo e($form['note']); ?></textarea>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-check"></i> Apply Adjustment</button>
                        <a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=items" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-circle-info me-2 text-warning"></i>How it works</h5></div>
            <div class="card-body fs-7">
                <p><i class="fa-solid fa-plus text-success me-2"></i><b>Add Stock</b> creates a <b>purchase</b> transaction and increases stock. Use when receiving items outside the purchases module.</p>
                <p><i class="fa-solid fa-minus text-danger me-2"></i><b>Remove Stock</b> decreases stock as <b>usage</b> (consumed) or <b>damage</b> (wastage).</p>
                <p class="mb-0"><i class="fa-solid fa-sliders text-info me-2"></i><b>Adjustment</b> uses a signed quantity (positive adds, negative removes) for stock-take corrections.</p>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const modeRadios   = document.querySelectorAll('input[name="mode"]');
    const costField    = document.getElementById('costField');
    const removeField  = document.getElementById('removeTypeField');
    const qtyInput     = document.querySelector('input[name="quantity"]');
    const qtyLabel     = document.getElementById('qtyLabel');
    const qtyHelp      = document.getElementById('qtyHelp');

    function refresh() {
        const mode = document.querySelector('input[name="mode"]:checked').value;
        costField.style.display   = (mode === 'add') ? 'block' : 'none';
        removeField.style.display = (mode === 'remove') ? 'block' : 'none';
        if (mode === 'adjustment') {
            qtyInput.min = '';
            qtyInput.step = '0.001';
            qtyHelp.textContent = 'Use a positive value to add, negative (e.g. -2.5) to remove.';
        } else {
            qtyInput.min = '0.001';
            qtyHelp.textContent = 'Enter a positive quantity to add or remove.';
        }
    }
    modeRadios.forEach(r => r.addEventListener('change', refresh));
    refresh();
})();
</script>

<?php require __DIR__ . '/../../includes/footer.php';
