<?php
/**
 * CRUST FOOD - Reports data helpers.
 * Shared by reports/index.php and reports/export.php so that the page
 * and the CSV export use exactly the same query logic.
 *
 * Requires db() and constants to be available before include.
 */

if (!function_exists('report_date_range')) {
    /**
     * Validate and return a [from, to] date pair (Y-m-d).
     * Defaults: from = first day of this month, to = today.
     */
    function report_date_range($fromRaw, $toRaw)
    {
        $from = trim((string)$fromRaw);
        $to   = trim((string)$toRaw);

        $fromTs = $from !== '' ? strtotime($from) : false;
        $toTs   = $to   !== '' ? strtotime($to)   : false;

        if ($fromTs === false) {
            $from = date('Y-m-01');
        } else {
            $from = date('Y-m-d', $fromTs);
        }
        if ($toTs === false) {
            $to = date('Y-m-d');
        } else {
            $to = date('Y-m-d', $toTs);
        }
        // Swap if reversed
        if (strtotime($from) > strtotime($to)) {
            [$from, $to] = [$to, $from];
        }
        return [$from, $to];
    }
}

if (!function_exists('report_period_range')) {
    /**
     * Return a calendar period through today for quick report filters.
     */
    function report_period_range(string $period, ?string $today = null): array
    {
        $today = $today ?? date('Y-m-d');
        $todayTs = strtotime($today);
        if ($todayTs === false || !in_array($period, ['today', 'week', 'month', 'year'], true)) {
            throw new InvalidArgumentException('Select a valid report period.');
        }

        $to = date('Y-m-d', $todayTs);
        switch ($period) {
            case 'today':
                $from = $to;
                break;
            case 'week':
                $from = date('Y-m-d', strtotime('monday this week', $todayTs));
                break;
            case 'month':
                $from = date('Y-m-01', $todayTs);
                break;
            case 'year':
                $from = date('Y-01-01', $todayTs);
                break;
        }

        return [$from, $to];
    }
}

if (!function_exists('report_sales')) {
    /**
     * Sales report: completed and delivered orders grouped by date.
     * Returns ['rows' => [...], 'labels' => [...], 'data' => [...], 'totals' => [...]]
     */
    function report_sales(PDO $pdo, $from, $to)
    {
        $sql = "SELECT DATE(created_at) AS d,
                       COUNT(*)           AS order_count,
                       COALESCE(SUM(subtotal),0)        AS gross,
                       COALESCE(SUM(CASE WHEN discount_type = 'percent'
                                          THEN subtotal * discount / 100
                                          ELSE discount END),0) AS discount,
                       COALESCE(SUM(delivery_charge),0) AS delivery,
                       COALESCE(SUM(total),0)           AS total
                  FROM orders
                 WHERE status IN ('completed', 'delivered')
                   AND DATE(created_at) BETWEEN ? AND ?
                 GROUP BY DATE(created_at)
                 ORDER BY DATE(created_at) ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$from, $to]);
        $rows = $stmt->fetchAll();

        $labels = [];
        $data   = [];
        $orderCounts = [];
        foreach ($rows as $r) {
            $labels[] = date('d M', strtotime($r['d']));
            $data[]   = (float)$r['total'];
            $orderCounts[] = (int)$r['order_count'];
        }

        $totals = [
            'orders'    => 0,
            'gross'     => 0.0,
            'discount'  => 0.0,
            'delivery'  => 0.0,
            'total'     => 0.0,
        ];
        foreach ($rows as $r) {
            $totals['orders']   += (int)$r['order_count'];
            $totals['gross']    += (float)$r['gross'];
            $totals['discount'] += (float)$r['discount'];
            $totals['delivery'] += (float)$r['delivery'];
            $totals['total']    += (float)$r['total'];
        }

        return [
            'rows'  => $rows,
            'labels'=> $labels,
            'data'  => $data,
            'counts'=> $orderCounts,
            'totals'=> $totals,
        ];
    }
}

if (!function_exists('report_orders')) {
    /**
     * Orders report: list of orders with type / status filters and
     * status-wise summary counts.
     */
    function report_orders(PDO $pdo, $from, $to, $type = '', $status = '')
    {
        $where  = ["DATE(o.created_at) BETWEEN ? AND ?"];
        $params = [$from, $to];

        if ($type !== '' && array_key_exists($type, ORDER_TYPE_LABELS)) {
            $where[]  = 'o.order_type = ?';
            $params[] = $type;
        }
        if ($status !== '' && in_array($status, ORDER_STATUSES, true)) {
            $where[]  = 'o.status = ?';
            $params[] = $status;
        }

        $whereSql = implode(' AND ', $where);

        $sql = "SELECT o.*,
                    (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS items_count
                  FROM orders o
                 WHERE $whereSql
                 ORDER BY o.created_at DESC
                 LIMIT 500";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        // Summary counts within date range (ignore type filter for status totals)
        $sumWhere  = ["DATE(created_at) BETWEEN ? AND ?"];
        $sumParams = [$from, $to];
        if ($type !== '' && array_key_exists($type, ORDER_TYPE_LABELS)) {
            $sumWhere[]  = 'order_type = ?';
            $sumParams[] = $type;
        }
        $sumSql = "SELECT status, COUNT(*) c FROM orders WHERE "
                . implode(' AND ', $sumWhere)
                . " GROUP BY status";
        $sumStmt = $pdo->prepare($sumSql);
        $sumStmt->execute($sumParams);
        $statusCounts = [];
        foreach (ORDER_STATUSES as $s) $statusCounts[$s] = 0;
        foreach ($sumStmt->fetchAll() as $r) $statusCounts[$r['status']] = (int)$r['c'];

        return ['rows' => $rows, 'status_counts' => $statusCounts];
    }
}

if (!function_exists('report_food_sales')) {
    /**
     * Top-selling foods by quantity and revenue.
     */
    function report_food_sales(PDO $pdo, $from, $to, $limit = 50)
    {
        $limit = max(1, min(500, (int)$limit));
        $sql = "SELECT fi.id,
                       fi.name,
                       fi.price,
                       c.name AS category_name,
                       SUM(oi.quantity)        AS qty_sold,
                       SUM(oi.subtotal)        AS revenue
                  FROM order_items oi
                  JOIN food_items fi ON fi.id = oi.food_id
                  LEFT JOIN categories c ON c.id = fi.category_id
                  JOIN orders o ON o.id = oi.order_id
                 WHERE o.status IN ('completed', 'delivered')
                   AND DATE(o.created_at) BETWEEN ? AND ?
                 GROUP BY oi.food_id
                 ORDER BY qty_sold DESC, revenue DESC
                 LIMIT $limit";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$from, $to]);
        $rows = $stmt->fetchAll();

        $labels = array_map(fn($r) => $r['name'], $rows);
        $qty    = array_map(fn($r) => (int)$r['qty_sold'], $rows);

        return ['rows' => $rows, 'labels' => $labels, 'data' => $qty];
    }
}

if (!function_exists('report_payments')) {
    /**
     * Payments grouped by method.
     */
    function report_payments(PDO $pdo, $from, $to)
    {
        $sql = "SELECT method,
                       COUNT(*)          AS cnt,
                       COALESCE(SUM(amount),0) AS total
                  FROM payments
                 WHERE DATE(created_at) BETWEEN ? AND ?
                 GROUP BY method
                 ORDER BY total DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$from, $to]);
        $rows = $stmt->fetchAll();

        // Ensure every method appears (even with 0)
        $byMethod = [];
        foreach (PAYMENT_METHODS as $m) $byMethod[$m] = ['cnt' => 0, 'total' => 0.0];
        foreach ($rows as $r) {
            $byMethod[$r['method']] = ['cnt' => (int)$r['cnt'], 'total' => (float)$r['total']];
        }

        // Status breakdown
        $statusSql = "SELECT status, COUNT(*) c, COALESCE(SUM(amount),0) t
                        FROM payments
                       WHERE DATE(created_at) BETWEEN ? AND ?
                       GROUP BY status";
        $statusStmt = $pdo->prepare($statusSql);
        $statusStmt->execute([$from, $to]);
        $statusRows = $statusStmt->fetchAll();

        $labels = [];
        $data   = [];
        foreach ($byMethod as $m => $info) {
            $labels[] = PAYMENT_METHOD_LABELS[$m] ?? $m;
            $data[]   = $info['total'];
        }

        return [
            'rows'        => $rows,
            'by_method'   => $byMethod,
            'status_rows' => $statusRows,
            'labels'      => $labels,
            'data'        => $data,
        ];
    }
}

if (!function_exists('report_inventory')) {
    /**
     * Current inventory snapshot.
     */
    function report_inventory(PDO $pdo)
    {
        $sql = "SELECT i.*,
                       c.name AS category_name,
                       (i.quantity * i.unit_cost) AS stock_value,
                       CASE WHEN i.quantity <= i.min_quantity THEN 1 ELSE 0 END AS is_low
                  FROM inventory_items i
                  LEFT JOIN inventory_categories c ON c.id = i.category_id
                 ORDER BY is_low DESC, i.name ASC";
        $rows = $pdo->query($sql)->fetchAll();

        $totalValue = 0.0;
        $lowStock   = [];
        foreach ($rows as $r) {
            $totalValue += (float)$r['stock_value'];
            if ((int)$r['is_low'] === 1) {
                $lowStock[] = $r;
            }
        }

        return [
            'rows'       => $rows,
            'total_value'=> $totalValue,
            'low_stock'  => $lowStock,
        ];
    }
}

if (!function_exists('report_expenses')) {
    /**
     * Expenses grouped by category for a date range.
     */
    function report_expenses(PDO $pdo, $from, $to)
    {
        $sql = "SELECT COALESCE(ec.name, 'Uncategorized') AS category,
                       COUNT(*)            AS cnt,
                       COALESCE(SUM(e.amount),0) AS total
                  FROM expenses e
                  LEFT JOIN expense_categories ec ON ec.id = e.category_id
                 WHERE e.expense_date BETWEEN ? AND ?
                 GROUP BY ec.id, ec.name
                 ORDER BY total DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$from, $to]);
        $rows = $stmt->fetchAll();

        // Recent expense rows (for table)
        $listSql = "SELECT e.*, COALESCE(ec.name,'Uncategorized') AS category_name
                      FROM expenses e
                      LEFT JOIN expense_categories ec ON ec.id = e.category_id
                     WHERE e.expense_date BETWEEN ? AND ?
                     ORDER BY e.expense_date DESC, e.id DESC
                     LIMIT 300";
        $listStmt = $pdo->prepare($listSql);
        $listStmt->execute([$from, $to]);
        $list = $listStmt->fetchAll();

        $labels = array_map(fn($r) => $r['category'], $rows);
        $data   = array_map(fn($r) => (float)$r['total'], $rows);

        $grandTotal = 0.0;
        foreach ($rows as $r) $grandTotal += (float)$r['total'];

        return [
            'rows'  => $rows,
            'list'  => $list,
            'labels'=> $labels,
            'data'  => $data,
            'total' => $grandTotal,
        ];
    }
}

if (!function_exists('report_profit_loss')) {
    /**
     * Profit & Loss summary for a date range.
     */
    function report_profit_loss(PDO $pdo, $from, $to)
    {
        // Revenue figures include completed and delivered orders only.
        $sql = "SELECT
                    COALESCE(SUM(subtotal),0) AS gross,
                    COALESCE(SUM(CASE WHEN discount_type = 'percent'
                                       THEN subtotal * discount / 100
                                       ELSE discount END),0) AS discount,
                    COALESCE(SUM(delivery_charge),0) AS delivery,
                    COALESCE(SUM(total),0)           AS total,
                    COUNT(*)                         AS orders
                  FROM orders
                 WHERE status IN ('completed', 'delivered')
                   AND DATE(created_at) BETWEEN ? AND ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$from, $to]);
        $sales = $stmt->fetch();

        // Refunds (joined to orders to apply date filter)
        $refSql = "SELECT COALESCE(SUM(pr.amount),0) AS refunds
                     FROM payment_refunds pr
                     JOIN payments p ON p.id = pr.payment_id
                     JOIN orders o ON o.id = p.order_id
                    WHERE DATE(pr.created_at) BETWEEN ? AND ?";
        $refStmt = $pdo->prepare($refSql);
        $refStmt->execute([$from, $to]);
        $refunds = (float)$refStmt->fetchColumn();

        // Expenses
        $expSql = "SELECT COALESCE(SUM(amount),0) AS expenses
                     FROM expenses
                    WHERE expense_date BETWEEN ? AND ?";
        $expStmt = $pdo->prepare($expSql);
        $expStmt->execute([$from, $to]);
        $expenses = (float)$expStmt->fetchColumn();

        // Estimate food cost only for sold foods with complete recipes and non-zero ingredient costs.
        $costSql = "SELECT
                        COALESCE(SUM(CASE
                            WHEN rc.food_id IS NOT NULL
                             AND rc.ingredient_count > 0
                             AND rc.uncosted_ingredients = 0
                            THEN oi.quantity * rc.unit_cost
                            ELSE 0
                        END), 0) AS cogs,
                        COUNT(DISTINCT oi.food_id) AS sold_foods,
                        COUNT(DISTINCT CASE
                            WHEN rc.food_id IS NOT NULL
                             AND rc.ingredient_count > 0
                             AND rc.uncosted_ingredients = 0
                            THEN oi.food_id
                        END) AS costed_foods,
                        COUNT(DISTINCT CASE
                            WHEN rc.food_id IS NULL
                              OR rc.ingredient_count = 0
                              OR rc.uncosted_ingredients > 0
                            THEN oi.food_id
                        END) AS uncosted_foods,
                        COALESCE(SUM(CASE
                            WHEN rc.food_id IS NULL
                              OR rc.ingredient_count = 0
                              OR rc.uncosted_ingredients > 0
                            THEN oi.subtotal
                            ELSE 0
                        END), 0) AS uncosted_sales
                    FROM order_items oi
                    JOIN orders o ON o.id = oi.order_id
                    LEFT JOIN (
                        SELECT r.food_id,
                               SUM((ri.quantity / r.yield) * ii.unit_cost) AS unit_cost,
                               COUNT(*) AS ingredient_count,
                               SUM(CASE WHEN ii.unit_cost <= 0 THEN 1 ELSE 0 END) AS uncosted_ingredients
                          FROM recipes r
                          JOIN recipe_ingredients ri ON ri.recipe_id = r.id
                          JOIN inventory_items ii ON ii.id = ri.item_id
                         WHERE r.yield > 0
                         GROUP BY r.food_id
                    ) rc ON rc.food_id = oi.food_id
                   WHERE o.status IN ('completed', 'delivered')
                     AND DATE(o.created_at) BETWEEN ? AND ?";
        $costStmt = $pdo->prepare($costSql);
        $costStmt->execute([$from, $to]);
        $foodCosts = $costStmt->fetch();

        $gross      = (float)$sales['gross'];
        $discount   = (float)$sales['discount'];
        $netSales   = $gross - $discount;
        $delivery   = (float)$sales['delivery'];
        $totalRev   = (float)$sales['total'];
        $cogs       = (float)$foodCosts['cogs'];
        $netRevenue = $totalRev - $refunds;
        $netProfit  = $netRevenue - $cogs - $expenses;

        return [
            'orders'    => (int)$sales['orders'],
            'gross'     => $gross,
            'discount'  => $discount,
            'net_sales' => $netSales,
            'delivery'  => $delivery,
            'total_rev' => $totalRev,
            'refunds'   => $refunds,
            'net_revenue' => $netRevenue,
            'cogs'      => $cogs,
            'sold_foods' => (int)$foodCosts['sold_foods'],
            'costed_foods' => (int)$foodCosts['costed_foods'],
            'uncosted_foods' => (int)$foodCosts['uncosted_foods'],
            'uncosted_sales' => (float)$foodCosts['uncosted_sales'],
            'expenses'  => $expenses,
            'net_profit'=> $netProfit,
        ];
    }
}

if (!function_exists('report_delivery')) {
    /**
     * Delivery orders + status breakdown + rider performance.
     */
    function report_delivery(PDO $pdo, $from, $to)
    {
        // Delivery orders (joined with deliveries table)
        $sql = "SELECT o.id, o.order_number, o.customer_name, o.customer_phone,
                       o.total, o.status AS order_status,
                       o.created_at,
                       d.status AS delivery_status,
                       d.delivered_at,
                       e.name AS rider_name,
                       d.charge
                  FROM orders o
                  LEFT JOIN deliveries d ON d.order_id = o.id
                  LEFT JOIN employees e ON e.id = d.rider_id
                 WHERE o.order_type = 'delivery'
                   AND DATE(o.created_at) BETWEEN ? AND ?
                 ORDER BY o.created_at DESC
                 LIMIT 500";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$from, $to]);
        $rows = $stmt->fetchAll();

        // Status breakdown (from deliveries table within the date range)
        $statusSql = "SELECT d.status, COUNT(*) c
                        FROM deliveries d
                        JOIN orders o ON o.id = d.order_id
                       WHERE DATE(o.created_at) BETWEEN ? AND ?
                       GROUP BY d.status";
        $statusStmt = $pdo->prepare($statusSql);
        $statusStmt->execute([$from, $to]);
        $statusRows = $statusStmt->fetchAll();

        $statusCounts = [];
        foreach (DELIVERY_STATUSES as $s) $statusCounts[$s] = 0;
        foreach ($statusRows as $r) $statusCounts[$r['status']] = (int)$r['c'];

        // Rider performance: count delivered per rider
        $riderSql = "SELECT e.id, e.name,
                            COUNT(d.id)        AS total_assigned,
                            SUM(CASE WHEN d.status = 'delivered' THEN 1 ELSE 0 END) AS delivered,
                            SUM(CASE WHEN d.status = 'failed'    THEN 1 ELSE 0 END) AS failed
                       FROM deliveries d
                       JOIN orders o ON o.id = d.order_id
                       LEFT JOIN employees e ON e.id = d.rider_id
                      WHERE DATE(o.created_at) BETWEEN ? AND ?
                        AND d.rider_id IS NOT NULL
                      GROUP BY e.id, e.name
                      ORDER BY delivered DESC, total_assigned DESC";
        $riderStmt = $pdo->prepare($riderSql);
        $riderStmt->execute([$from, $to]);
        $riderRows = $riderStmt->fetchAll();

        return [
            'rows'         => $rows,
            'status_counts'=> $statusCounts,
            'riders'       => $riderRows,
        ];
    }
}
