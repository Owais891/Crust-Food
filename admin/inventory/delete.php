<?php
/**
 * CRUST FOOD - Delete inventory item (POST-only, only when unused and empty).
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

$idInput = $_POST['id'] ?? '';
$idValue = is_scalar($idInput) ? filter_var((string)$idInput, FILTER_VALIDATE_INT) : false;
$id = $idValue === false ? 0 : (int)$idValue;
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

    $lockStmt = $pdo->prepare('SELECT id, name, quantity FROM inventory_items WHERE id = ? FOR UPDATE');
    $lockStmt->execute([$id]);
    $item = $lockStmt->fetch();
    if (!$item) {
        $pdo->rollBack();
        set_flash('error', 'Inventory item no longer exists.');
        redirect(BASE_URL . '/admin/inventory/?tab=items');
    }

    if ((float)$item['quantity'] != 0.0) {
        $pdo->rollBack();
        set_flash('error', 'Cannot delete "' . $item['name'] . '" while its quantity is not zero. Adjust the stock to zero or set the item to Inactive.');
        redirect(BASE_URL . '/admin/inventory/?tab=items');
    }

    // Check for transactions referencing this item
    $txnCountStmt = $pdo->prepare('SELECT COUNT(*) FROM inventory_transactions WHERE item_id = ?');
    $txnCountStmt->execute([$id]);
    $txnCount = (int)$txnCountStmt->fetchColumn();
    if ($txnCount > 0) {
        $pdo->rollBack();
        set_flash('error', 'Cannot delete "' . $item['name'] . '" because it has ' . $txnCount . ' stock transaction(s) linked to it. Stock history must be preserved for audit. You can set the item to Inactive instead.');
        redirect(BASE_URL . '/admin/inventory/?tab=items');
    }

    $referenceStmt = $pdo->prepare(
        'SELECT
            (SELECT COUNT(*) FROM recipe_ingredients WHERE item_id = ?) +
            (SELECT COUNT(*) FROM purchase_items WHERE item_id = ?)'
    );
    $referenceStmt->execute([$id, $id]);
    if ((int)$referenceStmt->fetchColumn() > 0) {
        $pdo->rollBack();
        set_flash('error', 'Cannot delete "' . $item['name'] . '" because it is referenced by a recipe or purchase. Remove those references first.');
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
