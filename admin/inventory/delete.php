<?php
/**
 * CRUST FOOD - Delete inventory item (POST-only, blocks if transactions exist).
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'inventory.manage';
require_once __DIR__ . '/../../includes/role_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Invalid request method.');
    redirect(BASE_URL . '/admin/inventory/?tab=items');
}

csrf_verify();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'Invalid item ID.');
    redirect(BASE_URL . '/admin/inventory/?tab=items');
}

$item = find('inventory_items', $id);
if (!$item) {
    set_flash('error', 'Inventory item not found.');
    redirect(BASE_URL . '/admin/inventory/?tab=items');
}

$pdo = db();

try {
    $pdo->beginTransaction();

    // Check for transactions referencing this item
    $txnCount = (int)$pdo->query("SELECT COUNT(*) FROM inventory_transactions WHERE item_id = " . (int)$id)->fetchColumn();
    if ($txnCount > 0) {
        $pdo->rollBack();
        set_flash('error', 'Cannot delete "' . $item['name'] . '" because it has ' . $txnCount . ' stock transaction(s) linked to it. Stock history must be preserved for audit. You can set the item to Inactive instead.');
        redirect(BASE_URL . '/admin/inventory/?tab=items');
    }

    $stmt = $pdo->prepare('DELETE FROM inventory_items WHERE id = ?');
    $stmt->execute([$id]);

    $pdo->commit();

    log_activity('Delete Inventory Item', 'inventory', 'Deleted item: ' . $item['name'] . ' (ID #' . $id . ')');
    set_flash('success', 'Inventory item "' . $item['name'] . '" deleted successfully.');
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($e->getCode() === '23000' || strpos((string)$e->getMessage(), '1451') !== false) {
        set_flash('error', 'Cannot delete "' . $item['name'] . '" because it is referenced by recipes or purchase items. Remove those references first.');
    } else {
        set_flash('error', 'Could not delete item. ' . $e->getMessage());
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', 'Unexpected error: ' . $e->getMessage());
}

redirect(BASE_URL . '/admin/inventory/?tab=items');
