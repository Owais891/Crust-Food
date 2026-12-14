<?php
/**
 * Edit an existing order while preserving original quantities and audit history.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/inventory_functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'orders.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();
$orderId = (int)($_GET['id'] ?? 0);
if (!$orderId) {
    set_flash('error', 'Invalid order.');
    redirect(BASE_URL . '/admin/orders/');
}

$orderStmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
$orderStmt->execute([$orderId]);
$order = $orderStmt->fetch();
if (!$order) {
    set_flash('error', 'Order not found.');
    redirect(BASE_URL . '/admin/orders/');
}

if (in_array($order['status'], ['completed', 'delivered', 'cancelled'], true)) {
    set_flash('error', 'Completed, delivered, and cancelled orders cannot be quantity-edited.');
    redirect(BASE_URL . '/admin/orders/view.php?id=' . $orderId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $reason = trim($_POST['modification_reason'] ?? '');
    $submittedRevision = (int)($_POST['edit_revision'] ?? -1);
    $submissionKey = trim($_POST['submission_key'] ?? '');
    $expectedSubmissionKeys = $_SESSION['order_edit_submission_keys'] ?? [];
    $expectedSubmissionKey = is_array($expectedSubmissionKeys)
        ? ($expectedSubmissionKeys[$orderId] ?? '')
        : '';
    if ($submissionKey === ''
        || $expectedSubmissionKey === ''
        || !hash_equals($expectedSubmissionKey, $submissionKey)) {
        set_flash('error', 'This edit was already submitted or the form has expired. Reload the order.');
        redirect(BASE_URL . '/admin/orders/edit.php?id=' . $orderId);
    }
    $managerAuthorized = isset($_POST['manager_authorization']);
    $refundAmount = (float)($_POST['refund_amount'] ?? 0);

    if ($reason === '') {
        set_flash('error', 'A modification reason is required.');
        redirect(BASE_URL . '/admin/orders/edit.php?id=' . $orderId);
    }
    if ($submittedRevision !== (int)$order['edit_revision']) {
        set_flash('error', 'This order changed while you were editing it. Reload and try again.');
        redirect(BASE_URL . '/admin/orders/edit.php?id=' . $orderId);
    }
    if (in_array($order['status'], ['preparing', 'ready', 'served', 'completed', 'delivered'], true)
        && !$managerAuthorized) {
        set_flash('error', 'Manager authorization is required to edit an order already sent to preparation.');
        redirect(BASE_URL . '/admin/orders/edit.php?id=' . $orderId);
    }

    $itemIds = $_POST['item_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    $notes = $_POST['item_notes'] ?? [];
    $addFoodIds = $_POST['add_food_id'] ?? [];
    $addQuantities = $_POST['add_quantity'] ?? [];
    $addNotes = $_POST['add_item_notes'] ?? [];

    try {
        $pdo->beginTransaction();

        $lockStmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $lockStmt->execute([$orderId]);
        $lockedOrder = $lockStmt->fetch();
        if (!$lockedOrder) {
            throw new RuntimeException('Order not found.');
        }
        if ((int)$submittedRevision !== (int)$lockedOrder['edit_revision']) {
            throw new RuntimeException('This order changed while you were editing it.');
        }
        if (in_array($lockedOrder['status'], ['completed', 'delivered', 'cancelled'], true)) {
            throw new RuntimeException('This order is already terminal and cannot be modified.');
        }

        $itemsStmt = $pdo->prepare(
            "SELECT * FROM order_items WHERE order_id = ? ORDER BY id FOR UPDATE"
        );
        $itemsStmt->execute([$orderId]);
        $existingItems = $itemsStmt->fetchAll();
        $beforeItems = [];
        $deltaByFood = [];

        foreach ($existingItems as $existing) {
            $beforeItems[] = [
                'item_id' => (int)$existing['id'],
                'food_id' => (int)$existing['food_id'],
                'food_name' => $existing['food_name'],
                'price' => (float)$existing['price'],
                'original_quantity' => (int)($existing['original_quantity'] ?: $existing['quantity']),
                'quantity' => (int)$existing['quantity'],
                'cancelled_quantity' => (int)$existing['cancelled_quantity'],
                'subtotal' => (float)$existing['subtotal'],
                'notes' => $existing['notes'] ?? '',
            ];
        }

        $itemUpdate = $pdo->prepare(
            "UPDATE order_items
             SET quantity = ?, original_quantity = ?, cancelled_quantity = ?, subtotal = ?, notes = ?, item_status = ?
             WHERE id = ? AND order_id = ?"
        );

        $keptIds = [];
        foreach ($itemIds as $index => $rawItemId) {
            $itemId = (int)$rawItemId;
            $newQuantity = (int)($quantities[$index] ?? 0);
            if ($newQuantity < 0) {
                throw new RuntimeException('Quantities cannot be negative.');
            }

            $existing = null;
            foreach ($existingItems as $candidate) {
                if ((int)$candidate['id'] === $itemId) {
                    $existing = $candidate;
                    break;
                }
            }

            // Items omitted from the submitted editable cart were removed by the manager.
            foreach ($existingItems as $existing) {
                $itemId = (int)$existing['id'];
                if (isset($keptIds[$itemId])) {
                    continue;
                }
                $originalQuantity = (int)($existing['original_quantity'] ?: $existing['quantity']);
                $oldRemaining = (int)$existing['quantity'];
                $itemUpdate->execute([
                    0,
                    max(1, $originalQuantity),
                    max(0, $originalQuantity),
                    0,
                    $existing['notes'],
                    'cancelled',
                    $itemId,
                    $orderId,
                ]);
                $delta = 0 - $oldRemaining;
                if ($delta !== 0) {
                    $foodId = (int)$existing['food_id'];
                    $deltaByFood[$foodId] = ($deltaByFood[$foodId] ?? 0) + $delta;
                }
            }
            if (!$existing) {
                throw new RuntimeException('An order item could not be found.');
            }

            $originalQuantity = (int)($existing['original_quantity'] ?: $existing['quantity']);
            if ($originalQuantity < 1) {
                $originalQuantity = (int)$existing['quantity'];
            }
            $cancelledQuantity = max(0, $originalQuantity - $newQuantity);
            $itemStatus = $newQuantity === 0 ? 'cancelled' : 'active';
            $subtotal = round((float)$existing['price'] * $newQuantity, 2);
            $itemNote = trim($notes[$index] ?? '');

            $itemUpdate->execute([
                $newQuantity,
                $originalQuantity,
                $cancelledQuantity,
                $subtotal,
                $itemNote !== '' ? $itemNote : null,
                $itemStatus,
                $itemId,
                $orderId,
            ]);
            $keptIds[$itemId] = true;

            $oldRemaining = (int)$existing['quantity'];
            $delta = $newQuantity - $oldRemaining;
            if ($delta !== 0) {
                $foodId = (int)$existing['food_id'];
                $deltaByFood[$foodId] = ($deltaByFood[$foodId] ?? 0) + $delta;
            }
        }

        $foodStmt = $pdo->prepare(
            "SELECT id, name, price FROM food_items
             WHERE id = ? AND is_active = 1 AND is_available = 1"
        );
        $sizeStmt = $pdo->prepare(
            "SELECT id, size_name, price FROM food_item_sizes
             WHERE id = ? AND food_id = ? AND is_available = 1"
        );
        $insertItem = $pdo->prepare(
            "INSERT INTO order_items
             (order_id, food_id, food_name, price, quantity, original_quantity,
              cancelled_quantity, subtotal, notes, item_status)
             VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, 'active')"
        );

        $hasAddedItems = false;
        foreach ($addFoodIds as $index => $rawFoodId) {
            $foodId = (int)$rawFoodId;
            $qty = (int)($addQuantities[$index] ?? 0);
            if ($foodId <= 0 || $qty <= 0) {
                continue;
            }
            $foodStmt->execute([$foodId]);
            $food = $foodStmt->fetch();
            if (!$food) {
                throw new RuntimeException('A newly selected menu item is unavailable.');
            }
            $sizeId = (int)($_POST['add_size_id'][$index] ?? 0);
            $price = (float)$food['price'];
            $foodName = $food['name'];
            if ($sizeId > 0) {
                $sizeStmt->execute([$sizeId, $foodId]);
                $size = $sizeStmt->fetch();
                if (!$size) {
                    throw new RuntimeException('A selected size is no longer available.');
                }
                $price = (float)$size['price'];
                $foodName .= ' · ' . $size['size_name'];
            }
            $itemNote = trim($addNotes[$index] ?? '');
            $subtotal = round($price * $qty, 2);
            $insertItem->execute([
                $orderId,
                $foodId,
                $foodName,
                $price,
                $qty,
                $qty,
                $subtotal,
                $itemNote !== '' ? $itemNote : null,
            ]);
            $deltaByFood[$foodId] = ($deltaByFood[$foodId] ?? 0) + $qty;
            $hasAddedItems = true;
        }

        $activeItemsStmt = $pdo->prepare(
            "SELECT price, quantity FROM order_items WHERE order_id = ? AND quantity > 0"
        );
        $activeItemsStmt->execute([$orderId]);
        $subtotal = 0.0;
        foreach ($activeItemsStmt->fetchAll() as $activeItem) {
            $subtotal += (float)$activeItem['price'] * (int)$activeItem['quantity'];
        }
        $subtotal = round($subtotal, 2);

        $discountAmount = (float)$lockedOrder['discount'];
        if ($lockedOrder['discount_type'] === 'percent') {
            $discountAmount = round($subtotal * (float)$lockedOrder['discount'] / 100, 2);
        }
        $total = round($subtotal - $discountAmount + (float)$lockedOrder['delivery_charge'], 2);
        if ($total < 0) {
            $total = 0.0;
        }

        $paidStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(p.amount), 0) -
                    COALESCE((SELECT SUM(pr.amount)
                              FROM payment_refunds pr
                              JOIN payments pp ON pp.id = pr.payment_id
                              WHERE pp.order_id = ?), 0) AS net_paid
             FROM payments p
             WHERE p.order_id = ? AND p.status = 'paid'"
        );
        $paidStmt->execute([$orderId, $orderId]);
        $netPaid = max(0, round((float)$paidStmt->fetchColumn(), 2));
        $oldTotal = (float)$lockedOrder['total'];

        $newRevision = (int)$lockedOrder['edit_revision'] + 1;
        $pdo->prepare(
            "UPDATE orders
             SET subtotal = ?, discount = ?, total = ?, edit_revision = ?, updated_at = NOW()
             WHERE id = ?"
        )->execute([
            $subtotal,
            $lockedOrder['discount'],
            $total,
            $newRevision,
            $orderId,
        ]);

        $afterItemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id");
        $afterItemsStmt->execute([$orderId]);
        $afterItems = $afterItemsStmt->fetchAll();
        $beforeSnapshot = json_encode([
            'revision' => (int)$lockedOrder['edit_revision'],
            'subtotal' => (float)$lockedOrder['subtotal'],
            'discount' => (float)$lockedOrder['discount'],
            'total' => $oldTotal,
            'items' => $beforeItems,
        ], JSON_UNESCAPED_UNICODE);
        $afterSnapshot = json_encode([
            'revision' => $newRevision,
            'subtotal' => $subtotal,
            'discount' => (float)$lockedOrder['discount'],
            'total' => $total,
            'items' => $afterItems,
        ], JSON_UNESCAPED_UNICODE);

        $modStmt = $pdo->prepare(
            "INSERT INTO order_modifications
             (order_id, revision, reason, before_snapshot, after_snapshot, changed_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())"
        );
        $modStmt->execute([
            $orderId,
            $newRevision,
            $reason,
            $beforeSnapshot,
            $afterSnapshot,
            $_SESSION['user_id'] ?? null,
        ]);

        $changeSummary = [];
        foreach ($beforeItems as $before) {
            foreach ($afterItems as $after) {
                if ((int)$before['item_id'] === (int)$after['id']) {
                    if ((int)$before['quantity'] !== (int)$after['quantity']) {
                        $changeSummary[] = $after['food_name'] . ' ' . (int)$before['quantity'] . ' -> ' . (int)$after['quantity']
                            . ' (' . (int)$after['cancelled_quantity'] . ' cancelled)';
                    } elseif ((string)($before['notes'] ?? '') !== (string)($after['notes'] ?? '')) {
                        $changeSummary[] = $after['food_name'] . ' notes updated';
                    }
                    break;
                }
            }
        }
        if ($hasAddedItems) {
            $changeSummary[] = 'New menu item(s) added';
        }
        if (!$changeSummary && !$hasAddedItems && $refundAmount <= 0) {
            throw new RuntimeException('No order changes were detected.');
        }

        $pdo->prepare(
            "INSERT INTO order_status_history (order_id, status, note, changed_by, created_at)
             VALUES (?, ?, ?, ?, NOW())"
        )->execute([
            $orderId,
            $lockedOrder['status'],
            'Order edited: ' . implode('; ', $changeSummary) . '. Reason: ' . $reason,
            $_SESSION['user_id'] ?? null,
        ]);

        if ((int)$lockedOrder['inventory_deducted'] === 1) {
            $adjustResult = adjust_inventory_for_order_changes($pdo, $deltaByFood);
            if (!$adjustResult['success']) {
                throw new RuntimeException($adjustResult['message']);
            }
        }

        $refundDue = max(0, round($netPaid - $total, 2));
        if ($refundAmount > 0) {
            if ($refundAmount > $refundDue) {
                throw new RuntimeException('Refund amount cannot exceed the amount overpaid after this edit.');
            }
            $paymentStmt = $pdo->prepare(
                "SELECT p.* FROM payments p
                 WHERE p.order_id = ? AND p.status = 'paid'
                 ORDER BY p.created_at DESC, p.id DESC LIMIT 1"
            );
            $paymentStmt->execute([$orderId]);
            $payment = $paymentStmt->fetch();
            if (!$payment) {
                throw new RuntimeException('No paid payment is available for a recorded refund.');
            }
            $pdo->prepare(
                "INSERT INTO payment_refunds (payment_id, amount, reason, processed_by, created_at)
                 VALUES (?, ?, ?, ?, NOW())"
            )->execute([
                $payment['id'],
                $refundAmount,
                'Order modification: ' . $reason,
                $_SESSION['user_id'] ?? null,
            ]);
            $netPaid = round($netPaid - $refundAmount, 2);
        }

        $newPaymentStatus = order_payment_status($total, $netPaid);
        $pdo->prepare("UPDATE orders SET payment_status = ? WHERE id = ?")
            ->execute([$newPaymentStatus, $orderId]);

        $pdo->commit();
        if (!isset($_SESSION['order_edit_submission_keys']) || !is_array($_SESSION['order_edit_submission_keys'])) {
            $_SESSION['order_edit_submission_keys'] = [];
        }
        unset($_SESSION['order_edit_submission_keys'][$orderId]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', 'Could not edit order: ' . $e->getMessage());
        redirect(BASE_URL . '/admin/orders/edit.php?id=' . $orderId);
    }

    log_activity('edit', 'orders', "Edited order {$order['order_number']} with revision " . ((int)$order['edit_revision'] + 1));
    set_flash('success', 'Order updated and the bill recalculated.');
    redirect(BASE_URL . '/admin/orders/view.php?id=' . $orderId);
}

$itemStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id");
$itemStmt->execute([$orderId]);
$items = $itemStmt->fetchAll();

if (!isset($_SESSION['order_edit_submission_keys']) || !is_array($_SESSION['order_edit_submission_keys'])) {
    $_SESSION['order_edit_submission_keys'] = [];
}
$_SESSION['order_edit_submission_keys'][$orderId] = bin2hex(random_bytes(32));

$paidStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(p.amount),0) -
            COALESCE((SELECT SUM(pr.amount) FROM payment_refunds pr
                      JOIN payments pp ON pp.id = pr.payment_id
                      WHERE pp.order_id = ?),0) AS net_paid
     FROM payments p
     WHERE p.order_id = ? AND p.status = 'paid'"
);
$paidStmt->execute([$orderId, $orderId]);
$netPaid = max(0, round((float)$paidStmt->fetchColumn(), 2));

$categories = $pdo->query("SELECT id, name FROM categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();
$foods = $pdo->query(
    "SELECT id, category_id, name, price, image
     FROM food_items
     WHERE is_active = 1 AND is_available = 1
     ORDER BY name"
)->fetchAll();
$sizeOptions = [];
if ($foods) {
    $ids = array_values(array_unique(array_map(function ($f) { return (int)$f['id']; }, $foods)));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $sizeStmt = $pdo->prepare(
        "SELECT food_id, id, size_name, price
         FROM food_item_sizes
         WHERE is_available = 1 AND food_id IN ($placeholders)
         ORDER BY sort_order, id"
    );
    $sizeStmt->execute($ids);
    foreach ($sizeStmt->fetchAll() as $size) {
        $sizeOptions[(int)$size['food_id']][] = $size;
    }
}

$page_title = 'Edit Order ' . $order['order_number'];
$active = 'orders';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-pen-to-square text-warning me-2"></i>Edit <?php echo e($order['order_number']); ?></h2>
        <p class="breadcrumb-mini">Change quantities, cancel items, or add menu items.</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$orderId; ?>" class="btn-outline-crust">
        <i class="fa-solid fa-arrow-left"></i> Back
    </a>
</div>

<form method="post" id="editOrderForm">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="edit_revision" value="<?php echo (int)$order['edit_revision']; ?>">
    <input type="hidden" name="submission_key" value="<?php echo e($_SESSION['order_edit_submission_keys'][$orderId] ?? ''); ?>">

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="crust-card mb-3">
                <div class="card-header">
                    <h5><i class="fa-solid fa-list text-warning me-2"></i>Order Items</h5>
                    <span class="badge-status badge-secondary" id="editItemCount"><?php echo count($items); ?> item(s)</span>
                </div>
                <div class="card-body">
                    <?php foreach ($items as $it): ?>
                        <?php
                        $original = (int)($it['original_quantity'] ?: $it['quantity']);
                        $current = (int)$it['quantity'];
                        $cancelled = (int)$it['cancelled_quantity'];
                        ?>
                        <div class="border rounded p-3 mb-3 edit-order-item">
                            <input type="hidden" name="item_id[]" value="<?php echo (int)$it['id']; ?>">
                            <div class="d-flex flex-wrap gap-3 align-items-center">
                                <div class="flex-grow-1">
                                    <div class="fw-700"><?php echo e($it['food_name']); ?></div>
                                    <small class="text-muted">
                                        Unit <?php echo money($it['price']); ?>
                                        <?php if ($original > 0): ?> · Original: <?php echo $original; ?> · Cancelled: <span class="cancelled-count"><?php echo $cancelled; ?></span><?php endif; ?>
                                    </small>
                                </div>
                                <div class="quantity-control" aria-label="Quantity for <?php echo e($it['food_name']); ?>">
                                    <button type="button" class="edit-qty-reduce" data-reduce="5" aria-label="Reduce quantity by 5">−5</button>
                                    <button type="button" class="edit-qty-reduce" data-reduce="10" aria-label="Reduce quantity by 10">−10</button>
                                    <button type="button" class="qty-minus" aria-label="Decrease quantity">−</button>
                                    <input type="number" name="quantity[]" min="0" step="1" value="<?php echo $current; ?>" class="edit-quantity">
                                    <button type="button" class="qty-plus" aria-label="Increase quantity">+</button>
                                </div>
                                <div class="text-end" style="min-width:120px;">
                                    <small class="text-muted d-block">Line total</small>
                                    <strong class="edit-line-total"><?php echo money((float)$it['price'] * $current); ?></strong>
                                </div>
                                <button type="button" class="btn btn-outline-danger remove-edit-item"
                                        aria-label="Remove <?php echo e($it['food_name']); ?>">
                                    <i class="fa-solid fa-trash" aria-hidden="true"></i> Remove
                                </button>
                            </div>
                            <input type="text" name="item_notes[]" class="form-control form-control-sm mt-2"
                                   maxlength="255" value="<?php echo e($it['notes'] ?: ''); ?>" placeholder="Item notes / special instructions">
                        </div>
                    <?php endforeach; ?>

                    <div id="addedItems"></div>
                    <button type="button" class="btn-outline-crust" id="addOrderItem">
                        <i class="fa-solid fa-plus"></i> Add menu item
                    </button>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="crust-card mb-3">
                <div class="card-header"><h5><i class="fa-solid fa-calculator text-warning me-2"></i>Updated Bill</h5></div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2"><span>Subtotal</span><strong id="editSubtotal"><?php echo money($order['subtotal']); ?></strong></div>
                    <?php if ((float)$order['discount'] > 0): ?>
                        <div class="d-flex justify-content-between mb-2"><span>Discount</span><strong class="text-danger" id="editDiscount"><?php echo money($order['discount_type'] === 'percent' ? (float)$order['subtotal'] * (float)$order['discount'] / 100 : (float)$order['discount']); ?></strong></div>
                    <?php else: ?>
                        <div class="d-flex justify-content-between mb-2"><span>Discount</span><strong id="editDiscount"><?php echo money(0); ?></strong></div>
                    <?php endif; ?>
                    <?php if ((float)$order['delivery_charge'] > 0): ?>
                        <div class="d-flex justify-content-between mb-2"><span>Delivery</span><strong><?php echo money($order['delivery_charge']); ?></strong></div>
                    <?php endif; ?>
                    <hr>
                    <div class="d-flex justify-content-between fs-5"><span>New total</span><strong class="text-warning" id="editTotal"><?php echo money($order['total']); ?></strong></div>
                    <div class="d-flex justify-content-between mt-2"><span>Net paid</span><strong><?php echo money($netPaid); ?></strong></div>
                    <div class="d-flex justify-content-between mt-1"><span>Overpayment / refund due</span><strong class="text-danger" id="refundDue">Rs 0</strong></div>
                </div>
            </div>

            <div class="crust-card mb-3">
                <div class="card-header"><h5><i class="fa-solid fa-shield text-warning me-2"></i>Authorization</h5></div>
                <div class="card-body">
                    <label class="form-label" for="modificationReason">Modification reason <span class="required">*</span></label>
                    <textarea id="modificationReason" name="modification_reason" class="form-control mb-3" rows="3" required placeholder="Customer requested 5 burgers cancelled"></textarea>

                    <?php if (in_array($order['status'], ['preparing', 'ready', 'served'], true)): ?>
                        <label class="d-flex gap-2 align-items-start mb-3">
                            <input type="checkbox" name="manager_authorization" value="1" required>
                            <span>I confirm manager authorization for reducing an item already sent to preparation.</span>
                        </label>
                    <?php endif; ?>

                    <label class="form-label" for="refundAmount">Record cash refund (optional)</label>
                    <input type="number" name="refund_amount" id="refundAmount" class="form-control" min="0" step="0.01" value="0">
                    <small class="text-muted">The system never refunds money automatically. Enter an approved refund amount separately.</small>
                </div>
            </div>

            <button type="submit" class="btn-crust w-100" id="saveEditBtn">
                <i class="fa-solid fa-save"></i> Save Order Changes
            </button>
        </div>
    </div>
</form>

<script>
const editSubtotal = document.getElementById('editSubtotal');
const editDiscount = document.getElementById('editDiscount');
const editTotal = document.getElementById('editTotal');
const refundDue = document.getElementById('refundDue');
const deliveryCharge = <?php echo json_encode((float)$order['delivery_charge']); ?>;
const discountType = <?php echo json_encode($order['discount_type']); ?>;
const discountValue = <?php echo json_encode((float)$order['discount']); ?>;
const netPaid = <?php echo json_encode($netPaid); ?>;
const currency = <?php echo json_encode(setting('currency_symbol', 'Rs ')); ?>;
let addedIndex = 0;

function moneyValue(value) {
    return currency + Number(value).toFixed(2);
}

function calculateEditTotal() {
    let subtotal = 0;
    document.querySelectorAll('.edit-order-item').forEach(row => {
        const quantityInput = row.querySelector('.edit-quantity');
        const quantity = Math.max(0, parseInt(quantityInput.value, 10) || 0);
        const priceText = row.querySelector('input[name="item_id[]"]') ? null : null;
        const price = parseFloat(row.dataset.price || '0');
        if (quantityInput) {
            const lineTotal = row.querySelector('.edit-line-total');
            if (lineTotal && price) lineTotal.textContent = moneyValue(price * quantity);
        }
        subtotal += price * quantity;
    });

    document.querySelectorAll('.added-order-item').forEach(row => {
        const select = row.querySelector('.add-food-select');
        const option = select && select.options[select.selectedIndex];
        const sizeSelect = row.querySelector('.add-size-select');
        const sizeOption = sizeSelect && sizeSelect.options[sizeSelect.selectedIndex];
        const price = parseFloat(sizeOption && sizeOption.dataset.price
            ? sizeOption.dataset.price
            : (option ? option.dataset.price : '0'));
        const quantity = Math.max(1, parseInt(row.querySelector('.edit-quantity').value, 10) || 1);
        subtotal += price * quantity;
    });

    const discount = discountType === 'percent'
        ? Math.round(subtotal * discountValue / 100 * 100) / 100
        : discountValue;
    const total = Math.max(0, Math.round((subtotal - discount + deliveryCharge) * 100) / 100);
    const overpaid = Math.max(0, Math.round((netPaid - total) * 100) / 100);
    editSubtotal.textContent = moneyValue(subtotal);
    editDiscount.textContent = moneyValue(discount);
    editTotal.textContent = moneyValue(total);
    refundDue.textContent = moneyValue(overpaid);
    document.getElementById('refundAmount').max = overpaid.toFixed(2);
}

document.querySelectorAll('.edit-order-item').forEach(row => {
    const price = <?php
        echo '({';
        $priceMap = [];
        foreach ($items as $it) {
            $priceMap[(int)$it['id']] = (float)$it['price'];
        }
        $pairs = [];
        foreach ($priceMap as $itemId => $price) {
            $pairs[] = json_encode((string)$itemId) . ':' . json_encode($price);
        }
        echo implode(',', $pairs);
        echo '})';
    ?>[row.querySelector('input[name="item_id[]"]').value] || 0;
    row.dataset.price = price;
    const input = row.querySelector('.edit-quantity');
    const original = parseInt(input.dataset.original || '0', 10);
    row.querySelector('.qty-minus').addEventListener('click', () => {
        input.value = Math.max(0, (parseInt(input.value, 10) || 0) - 1);
        updateCancelledLabel(row);
        calculateEditTotal();
    });
    row.querySelector('.qty-plus').addEventListener('click', () => {
        input.value = (parseInt(input.value, 10) || 0) + 1;
        updateCancelledLabel(row);
        calculateEditTotal();
    });
    row.querySelectorAll('.edit-qty-reduce').forEach(button => {
        button.addEventListener('click', () => {
            const reduceBy = parseInt(button.dataset.reduce, 10) || 0;
            input.value = Math.max(0, (parseInt(input.value, 10) || 0) - reduceBy);
            updateCancelledLabel(row);
            calculateEditTotal();
        });
    });
    input.addEventListener('change', () => {
        input.value = Math.max(0, parseInt(input.value, 10) || 0);
        updateCancelledLabel(row);
        calculateEditTotal();
    });
    const removeButton = row.querySelector('.remove-edit-item');
    if (removeButton) {
        removeButton.addEventListener('click', () => {
            if (!confirm('Remove this item from the order?')) return;
            row.remove();
            calculateEditTotal();
        });
    }
});

function updateCancelledLabel(row) {
    const originalText = row.querySelector('small.text-muted');
    const label = row.querySelector('.cancelled-count');
    if (!label) return;
    const original = parseInt(originalText.textContent.match(/Original: (\d+)/)?.[1] || '0', 10);
    const quantity = Math.max(0, parseInt(row.querySelector('.edit-quantity').value, 10) || 0);
    label.textContent = Math.max(0, original - quantity);
}

const foodOptions = <?php
$foodJson = [];
foreach ($foods as $food) {
    $foodJson[] = [
        'id' => (int)$food['id'],
        'name' => $food['name'],
        'price' => (float)$food['price'],
        'sizes' => $sizeOptions[(int)$food['id']] ?? [],
    ];
}
echo json_encode($foodJson, JSON_UNESCAPED_UNICODE);
?>;

document.getElementById('addOrderItem').addEventListener('click', () => {
    const wrapper = document.createElement('div');
    wrapper.className = 'border rounded p-3 mb-3 added-order-item';
    wrapper.innerHTML = `
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <select class="form-select add-food-select" name="add_food_id[]" style="max-width:260px;" required>
                <option value="">Select menu item</option>
                ${foodOptions.map(f => `<option value="${f.id}" data-price="${f.price}">${escapeHtml(f.name)} · Rs ${f.price.toFixed(2)}</option>`).join('')}
            </select>
            <select class="form-select add-size-select" name="add_size_id[]" style="max-width:180px;"></select>
            <div class="quantity-control">
                <button type="button" class="qty-minus">−</button>
                <input type="number" name="add_quantity[]" min="1" value="1" class="edit-quantity">
                <button type="button" class="qty-plus">+</button>
            </div>
            <button type="button" class="btn btn-outline-danger remove-added-item"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <input type="text" name="add_item_notes[]" class="form-control form-control-sm mt-2" maxlength="255" placeholder="Item notes (optional)">`;
    document.getElementById('addedItems').appendChild(wrapper);

    const select = wrapper.querySelector('.add-food-select');
    const sizeSelect = wrapper.querySelector('.add-size-select');
    select.addEventListener('change', () => {
        const food = foodOptions.find(f => f.id === parseInt(select.value, 10));
        sizeSelect.innerHTML = '';
        if (food && food.sizes && food.sizes.length) {
            food.sizes.forEach(size => {
                const option = document.createElement('option');
                option.value = size.id;
                option.textContent = size.size_name + ' · Rs ' + parseFloat(size.price).toFixed(2);
                option.dataset.price = size.price;
                sizeSelect.appendChild(option);
            });
        }
        calculateEditTotal();
    });
    sizeSelect.addEventListener('change', calculateEditTotal);
    const input = wrapper.querySelector('.edit-quantity');
    wrapper.querySelector('.qty-minus').addEventListener('click', () => {
        input.value = Math.max(1, (parseInt(input.value, 10) || 1) - 1);
        calculateEditTotal();
    });
    wrapper.querySelector('.qty-plus').addEventListener('click', () => {
        input.value = (parseInt(input.value, 10) || 1) + 1;
        calculateEditTotal();
    });
    input.addEventListener('change', () => {
        input.value = Math.max(1, parseInt(input.value, 10) || 1);
        calculateEditTotal();
    });
    wrapper.querySelector('.remove-added-item').addEventListener('click', () => {
        wrapper.remove();
        calculateEditTotal();
    });
});

document.getElementById('editOrderForm').addEventListener('submit', () => {
    const button = document.getElementById('saveEditBtn');
    button.disabled = true;
    button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Saving...';
});

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

calculateEditTotal();
</script>

<?php require __DIR__ . '/../../includes/footer.php';
