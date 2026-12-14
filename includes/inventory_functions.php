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
                 WHERE r.food_id = f.id AND (ii.quantity <= 0 OR ii.status <> 'active')
             )
             THEN 1 ELSE 0
         END"
    );
}

function deduct_inventory_for_order($orderId)
{
    $pdo = db();
    $orderId = (int)$orderId;

    try {
        $pdo->beginTransaction();

        // Lock the order so concurrent status updates cannot deduct it twice.
        $check = $pdo->prepare('SELECT inventory_deducted FROM orders WHERE id = ? FOR UPDATE');
        $check->execute([$orderId]);
        $row = $check->fetch();
        if (!$row) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Order not found.'];
        }

        /**
         * Adjust inventory after an order item quantity changes.
         * Positive quantities add usage; negative quantities restore stock.
         */
        function adjust_inventory_for_order_changes($pdo, $deltaByFood)
        {
            $deltaByFood = array_filter(
                array_map('intval', $deltaByFood),
                function ($delta) { return $delta !== 0; }
            );
            if (!$deltaByFood) {
                return ['success' => true];
            }

            try {
                $adjustments = [];
                foreach ($deltaByFood as $foodId => $delta) {
                    $ri = $pdo->prepare(
                        "SELECT ri.item_id, ri.quantity, ii.name, r.yield
                         FROM recipe_ingredients ri
                         JOIN inventory_items ii ON ii.id = ri.item_id
                         JOIN recipes r ON r.id = ri.recipe_id
                         WHERE r.food_id = ?"
                    );
                    $ri->execute([(int)$foodId]);
                    foreach ($ri->fetchAll() as $ing) {
                        $yield = (float)$ing['yield'];
                        $ingredientQuantity = (float)$ing['quantity'];
                        if ($yield <= 0 || $ingredientQuantity <= 0) {
                            throw new RuntimeException('Invalid recipe quantities for ' . $ing['name'] . '.');
                        }
                        $need = $ingredientQuantity * $delta / $yield;
                        $adjustments[(int)$ing['item_id']]['need'] =
                            ($adjustments[(int)$ing['item_id']]['need'] ?? 0) + $need;
                        $adjustments[(int)$ing['item_id']]['name'] = $ing['name'];
                    }
                }

                ksort($adjustments, SORT_NUMERIC);
                $stockStmt = $pdo->prepare('SELECT name, quantity FROM inventory_items WHERE id = ? FOR UPDATE');
                foreach ($adjustments as $itemId => &$adjustment) {
                    $stockStmt->execute([$itemId]);
                    $stock = $stockStmt->fetch();
                    if (!$stock) {
                        throw new RuntimeException('Inventory item not found: ' . $adjustment['name']);
                    }
                    $amount = (float)$adjustment['need'];
                    if ($amount > 0) {
                        $amount = max(0.001, ceil($amount * 1000 - 1e-9) / 1000);
                        if ((float)$stock['quantity'] < $amount) {
                            throw new RuntimeException(
                                'Insufficient stock of ' . $stock['name']
                                . ': need ' . $amount . ', have ' . $stock['quantity']
                            );
                        }
                        $adjustment['signed_amount'] = $amount;
                    } else {
                        $adjustment['signed_amount'] = $amount;
                    }
                }
                unset($adjustment);

                $updateUsage = $pdo->prepare('UPDATE inventory_items SET quantity = quantity - ?, updated_at = NOW() WHERE id = ?');
                $updateRestore = $pdo->prepare('UPDATE inventory_items SET quantity = quantity + ?, updated_at = NOW() WHERE id = ?');
                $transaction = $pdo->prepare(
                    "INSERT INTO inventory_transactions
                        (item_id, type, quantity, reference, note, created_by)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );

                $reference = 'Order edit';
                foreach ($adjustments as $itemId => $adjustment) {
                    $amount = (float)$adjustment['signed_amount'];
                    if ($amount > 0) {
                        $updateUsage->execute([$amount, $itemId]);
                        $transaction->execute([
                            $itemId,
                            'usage',
                            $amount,
                            $reference,
                            'Ingredient usage added by order quantity increase',
                            $_SESSION['user_id'] ?? null,
                        ]);
                    } elseif ($amount < 0) {
                        $restoreAmount = abs($amount);
                        $updateRestore->execute([$restoreAmount, $itemId]);
                        $transaction->execute([
                            $itemId,
                            'adjustment',
                            $restoreAmount,
                            $reference,
                            'Stock restored by cancelled/reduced order quantity',
                            $_SESSION['user_id'] ?? null,
                        ]);
                    }
                }

                sync_food_availability($pdo);
                return ['success' => true];
            } catch (Throwable $e) {
                return ['success' => false, 'message' => $e->getMessage()];
            }
        }
        if ((int)$row['inventory_deducted'] === 1) {
            $pdo->commit();
            return ['success' => true];
        }

        $items = $pdo->prepare('SELECT oi.food_id, oi.quantity FROM order_items oi WHERE oi.order_id = ?');
        $items->execute([$orderId]);

        $deductions = [];
        foreach ($items->fetchAll() as $item) {
            $orderedQuantity = (float)$item['quantity'];
            if ($orderedQuantity <= 0) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Order contains an invalid item quantity.'];
            }

            $ri = $pdo->prepare(
                "SELECT ri.item_id, ri.quantity, ii.name, r.yield
                 FROM recipe_ingredients ri
                 JOIN inventory_items ii ON ii.id = ri.item_id
                 JOIN recipes r ON r.id = ri.recipe_id
                 WHERE r.food_id = ?"
            );
            $ri->execute([$item['food_id']]);

            foreach ($ri->fetchAll() as $ing) {
                $yield = (float)$ing['yield'];
                $ingredientQuantity = (float)$ing['quantity'];
                if ($yield <= 0 || $ingredientQuantity <= 0) {
                    $pdo->rollBack();
                    return [
                        'success' => false,
                        'message' => 'Recipe quantity and yield must be greater than zero for ' . $ing['name'] . '.',
                    ];
                }
                $need = $ingredientQuantity * $orderedQuantity / $yield;
                if (isset($deductions[$ing['item_id']])) {
                    $deductions[$ing['item_id']]['need'] += $need;
                } else {
                    $deductions[$ing['item_id']] = [
                        'need'  => $need,
                        'name'  => $ing['name'],
                    ];
                }
            }
        }

        foreach ($deductions as &$deduction) {
            $deduction['need'] = max(0.001, ceil($deduction['need'] * 1000 - 1e-9) / 1000);
        }
        unset($deduction);

        // Lock stock rows in a stable order so competing orders cannot overspend inventory.
        ksort($deductions, SORT_NUMERIC);
        $stockStmt = $pdo->prepare('SELECT name, quantity FROM inventory_items WHERE id = ? FOR UPDATE');
        foreach ($deductions as $itemId => $d) {
            $stockStmt->execute([$itemId]);
            $stock = $stockStmt->fetch();
            if (!$stock) {
                $pdo->rollBack();
                return [
                    'success' => false,
                    'message' => 'Inventory item not found: ' . $d['name'],
                ];
            }
            $deductions[$itemId]['stock'] = (float)$stock['quantity'];
            $deductions[$itemId]['name'] = $stock['name'];
            if ($deductions[$itemId]['stock'] < $d['need']) {
                $pdo->rollBack();
                return [
                    'success' => false,
                    'message' => 'Insufficient stock of ' . $stock['name']
                        . ': need ' . $d['need'] . ', have ' . $deductions[$itemId]['stock'],
                ];
            }
        }

        $upd = $pdo->prepare('UPDATE inventory_items SET quantity = quantity - ?, updated_at = NOW() WHERE id = ?');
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
                'Auto-deducted when order preparation begins',
                $_SESSION['user_id'] ?? null,
            ]);
        }

        $pdo->prepare('UPDATE orders SET inventory_deducted = 1 WHERE id = ?')
            ->execute([$orderId]);

        sync_food_availability($pdo);
        $pdo->commit();
        return ['success' => true];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['success' => false, 'message' => $e->getMessage()];
    }
}
