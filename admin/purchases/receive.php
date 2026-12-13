<?php
/**
 * CRUST FOOD - Receive purchase (POST-only).
 *
 * Marks purchase as 'received', adds stock to each inventory item, records
 * a 'purchase' inventory_transaction per item, and updates the supplier's
 * outstanding balance by (total - paid).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/inventory_functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'purchases.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/purchases/');
}

csrf_verify();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid purchase ID.');
    redirect(BASE_URL . '/admin/purchases/');
}

$pdo = db();

try {
    $supplierLookup = $pdo->prepare('SELECT supplier_id FROM purchases WHERE id = ?');
    $supplierLookup->execute([$id]);
    $supplierId = $supplierLookup->fetchColumn();
    if ($supplierId === false) {
        set_flash('error', 'Purchase not found.');
        redirect(BASE_URL . '/admin/purchases/');
    }

    $pdo->beginTransaction();

    $supplierLock = $pdo->prepare('SELECT id FROM suppliers WHERE id = ? FOR UPDATE');
    $supplierLock->execute([(int)$supplierId]);
    if (!$supplierLock->fetch()) {
        $pdo->rollBack();
        set_flash('error', 'The supplier for this purchase could not be found.');
        redirect(BASE_URL . '/admin/purchases/view.php?id=' . $id);
    }

    // Lock purchase row
    $purStmt = $pdo->prepare('SELECT * FROM purchases WHERE id = ? FOR UPDATE');
    $purStmt->execute([$id]);
    $purchase = $purStmt->fetch();

    if (!$purchase) {
        $pdo->rollBack();
        set_flash('error', 'Purchase not found.');
        redirect(BASE_URL . '/admin/purchases/');
    }

    if ((int)$purchase['supplier_id'] !== (int)$supplierId) {
        $pdo->rollBack();
        set_flash('error', 'The supplier changed while processing. Please retry receiving the purchase.');
        redirect(BASE_URL . '/admin/purchases/view.php?id=' . $id);
    }

    if ($purchase['status'] !== 'pending') {
        $pdo->rollBack();
        set_flash('error', 'Only pending purchases can be received. Current status: ' . ucfirst($purchase['status']) . '.');
        redirect(BASE_URL . '/admin/purchases/view.php?id=' . $id);
    }

    // Fetch items
    $itemsStmt = $pdo->prepare('SELECT * FROM purchase_items WHERE purchase_id = ?');
    $itemsStmt->execute([$id]);
    $items = $itemsStmt->fetchAll();

    if (!$items) {
        $pdo->rollBack();
        set_flash('error', 'This purchase has no items. Add items before receiving.');
        redirect(BASE_URL . '/admin/purchases/view.php?id=' . $id);
    }

    // Update inventory + insert transactions
    $updInv = $pdo->prepare('UPDATE inventory_items SET quantity = quantity + ?, unit_cost = ?, updated_at = NOW() WHERE id = ?');
    $insTxn = $pdo->prepare(
        "INSERT INTO inventory_transactions
            (item_id, type, quantity, unit_cost, reference, note, created_by, created_at)
         VALUES (?, 'purchase', ?, ?, ?, ?, ?, NOW())"
    );

    foreach ($items as $it) {
        $updInv->execute([
            (float)$it['quantity'],
            (float)$it['unit_cost'],
            (int)$it['item_id'],
        ]);
        $insTxn->execute([
            (int)$it['item_id'],
            (float)$it['quantity'],
            (float)$it['unit_cost'],
            'Purchase ' . $purchase['purchase_number'],
            'Stock received from supplier',
            $_SESSION['user_id'] ?? null,
        ]);
    }

    sync_food_availability($pdo);

    // Mark purchase as received
    $pdo->prepare("UPDATE purchases SET status = 'received', updated_at = NOW() WHERE id = ?")
        ->execute([$id]);

    // Update supplier outstanding balance
    $due = (float)$purchase['total'] - (float)$purchase['paid'];
    if ($due > 0) {
        $pdo->prepare('UPDATE suppliers SET outstanding = outstanding + ?, updated_at = NOW() WHERE id = ?')
            ->execute([$due, (int)$purchase['supplier_id']]);
    }

    $pdo->commit();

    log_activity(
        'Receive Purchase',
        'purchases',
        'Received purchase ' . $purchase['purchase_number'] . ' (ID #' . $id . ') — ' . count($items) . ' item(s), total ' . $purchase['total'] . ', supplier outstanding +' . $due
    );
    set_flash('success', 'Purchase received. Stock added to inventory and supplier outstanding balance updated by ' . money($due) . '.');
    redirect(BASE_URL . '/admin/purchases/view.php?id=' . $id);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', 'Failed to receive purchase: ' . $e->getMessage());
    redirect(BASE_URL . '/admin/purchases/view.php?id=' . $id);
}
