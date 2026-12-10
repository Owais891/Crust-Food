<?php
/**
 * CRUST FOOD - Inventory deduction helper.
 *
 * Recipe-backed foods follow ingredient stock. Foods without recipes remain
 * orderable but are not inventory-tracked until a recipe is configured.
 *
 * Returns ['success'=>true] on success,
 * or ['success'=>false,'message'=>string] on failure (transaction rolled back).
 */
function sync_food_availability($pdo = null)
{
    $pdo = $pdo ?: db();
    $pdo->exec(
        "UPDATE food_items f
         SET f.is_available = CASE
             WHEN NOT EXISTS (
                 SELECT 1
                 FROM recipes r
                 JOIN recipe_ingredients ri ON ri.recipe_id = r.id
                 WHERE r.food_id = f.id
             )
              OR NOT EXISTS (
                 SELECT 1
                 FROM recipes r
                 JOIN recipe_ingredients ri ON ri.recipe_id = r.id
                 JOIN inventory_items ii ON ii.id = ri.item_id
                 WHERE r.food_id = f.id AND ii.quantity <= 0
             )
             THEN 1 ELSE 0
         END"
    );
}

function deduct_inventory_for_order($orderId)
{
    $pdo = db();
    $orderId = (int)$orderId;

    // Already deducted? be safe and short-circuit.
    $check = $pdo->prepare('SELECT inventory_deducted FROM orders WHERE id = ?');
    $check->execute([$orderId]);
    $row = $check->fetch();
    if (!$row) {
        return ['success' => false, 'message' => 'Order not found.'];
    }
    if ((int)$row['inventory_deducted'] === 1) {
        return ['success' => true];
    }

    $pdo->beginTransaction();
    try {
        // Pull all order items (food_id + qty).
        $items = $pdo->prepare('SELECT oi.food_id, oi.quantity FROM order_items oi WHERE oi.order_id = ?');
        $items->execute([$orderId]);

        $deductions = []; // item_id => ['need'=>x, 'name'=>, 'stock'=>]
        foreach ($items->fetchAll() as $item) {
            // Sum every ingredient required by the food's recipe.
            $ri = $pdo->prepare(
                "SELECT ri.item_id, ri.quantity, ii.name, ii.quantity AS stock
                 FROM recipe_ingredients ri
                 JOIN inventory_items ii ON ii.id = ri.item_id
                 JOIN recipes r ON r.id = ri.recipe_id
                 WHERE r.food_id = ?"
            );
            $ri->execute([$item['food_id']]);

            foreach ($ri->fetchAll() as $ing) {
                $need = (float)$ing['quantity'] * (float)$item['quantity'];
                if (isset($deductions[$ing['item_id']])) {
                    $deductions[$ing['item_id']]['need'] += $need;
                } else {
                    $deductions[$ing['item_id']] = [
                        'need'  => $need,
                        'name'  => $ing['name'],
                        'stock' => (float)$ing['stock'],
                    ];
                }
            }
        }

        // 1) Verify sufficiency BEFORE writing anything.
        foreach ($deductions as $itemId => $d) {
            if ($d['stock'] < $d['need']) {
                $pdo->rollBack();
                return [
                    'success' => false,
                    'message' => 'Insufficient stock of ' . $d['name']
                        . ': need ' . $d['need'] . ', have ' . $d['stock'],
                ];
            }
        }

        // 2) Apply the deductions and record transactions.
        $upd = $pdo->prepare('UPDATE inventory_items SET quantity = quantity - ? WHERE id = ?');
        $txn = $pdo->prepare(
            "INSERT INTO inventory_transactions
                (item_id, type, quantity, reference, note, created_by)
             VALUES (?, 'usage', ?, ?, ?, ?)"
        );

        foreach ($deductions as $itemId => $d) {
            $upd->execute([$d['need'], $itemId]);
            $txn->execute([
                $itemId,
                $d['need'],
                'Order #' . $orderId,
                'Auto-deducted on order completion',
                $_SESSION['user_id'] ?? null,
            ]);
        }

        $pdo->prepare('UPDATE orders SET inventory_deducted = 1 WHERE id = ?')
            ->execute([$orderId]);

        sync_food_availability($pdo);
        $pdo->commit();
        return ['success' => true];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['success' => false, 'message' => $e->getMessage()];
    }
}
