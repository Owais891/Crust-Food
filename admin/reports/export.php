<?php
/**
 * CRUST FOOD - Reports CSV export.
 * Reads ?type= and date filters, runs the matching report query
 * (via reports_data.php helpers) and streams a CSV download.
 *
 * Permission: reports.view
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'reports.view';
require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/reports_data.php';

$pdo = db();

$type     = $_GET['type'] ?? 'sales';
$allowed  = ['sales','orders','food','payments','inventory','expenses','pl','delivery'];
if (!in_array($type, $allowed, true)) {
    $type = 'sales';
}

$fromRaw = $_GET['from'] ?? date('Y-m-01');
$toRaw   = $_GET['to']   ?? date('Y-m-d');
[$from, $to] = report_date_range($fromRaw, $toRaw);

$orderType = $_GET['order_type'] ?? '';
$orderStat = $_GET['status']     ?? '';

/* ----------------------------------------------------------------
 |  Build header & rows based on report type
 +----------------------------------------------------------------*/
$filename = 'report_' . $type . '_' . $from . '_to_' . $to . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

// Tell the browser to UTF-8 decode (Excel-friendly BOM)
echo "\xEF\xBB\xBF";

$out = fopen('php://output', 'w');

switch ($type) {

    case 'sales':
        $r = report_sales($pdo, $from, $to);
        $pl = report_profit_loss($pdo, $from, $to);
        fputcsv($out, ['Sales Report', '', "From: $from", "To: $to"]);
        fputcsv($out, []);
        fputcsv($out, ['Date', 'Orders', 'Gross', 'Discount', 'Delivery', 'Net Total']);
        foreach ($r['rows'] as $row) {
            fputcsv($out, [
                $row['d'],
                (int)$row['order_count'],
                $row['gross'],
                $row['discount'],
                $row['delivery'],
                $row['total'],
            ]);
        }
        fputcsv($out, []);
        fputcsv($out, ['TOTAL',
            (int)$r['totals']['orders'],
            $r['totals']['gross'],
            $r['totals']['discount'],
            $r['totals']['delivery'],
            $r['totals']['total'],
        ]);
        fputcsv($out, []);
        fputcsv($out, ['Estimated Food Cost', $pl['cogs']]);
        fputcsv($out, ['Refunds', $pl['refunds']]);
        fputcsv($out, ['Operating Expenses', $pl['expenses']]);
        fputcsv($out, ['Uncosted Food Sales', $pl['uncosted_sales']]);
        fputcsv($out, ['Estimated Net Profit / (Loss)', $pl['net_profit']]);
        break;

    case 'orders':
        $r = report_orders($pdo, $from, $to, $orderType, $orderStat);
        fputcsv($out, ['Orders Report', '', "From: $from", "To: $to",
                       'Type: ' . ($orderType ?: 'All'),
                       'Status: ' . ($orderStat ?: 'All')]);
        fputcsv($out, []);
        fputcsv($out, ['Order #', 'Date', 'Customer', 'Phone', 'Type', 'Items', 'Subtotal', 'Discount', 'Delivery', 'Total', 'Payment Method', 'Payment Status', 'Order Status']);
        foreach ($r['rows'] as $o) {
            fputcsv($out, [
                $o['order_number'],
                $o['created_at'],
                $o['customer_name'] ?? '',
                $o['customer_phone'] ?? '',
                $o['order_type'],
                (int)$o['items_count'],
                $o['subtotal'],
                $o['discount'],
                $o['delivery_charge'],
                $o['total'],
                $o['payment_method'] ?? '',
                $o['payment_status'],
                $o['status'],
            ]);
        }
        fputcsv($out, []);
        fputcsv($out, ['Status Summary']);
        fputcsv($out, ['Status', 'Count']);
        foreach ($r['status_counts'] as $s => $c) {
            fputcsv($out, [ORDER_STATUS_LABELS[$s] ?? $s, $c]);
        }
        break;

    case 'food':
        $r = report_food_sales($pdo, $from, $to, 500);
        fputcsv($out, ['Food Sales Report', '', "From: $from", "To: $to"]);
        fputcsv($out, []);
        fputcsv($out, ['Food ID', 'Food Name', 'Category', 'Unit Price', 'Qty Sold', 'Revenue']);
        foreach ($r['rows'] as $row) {
            fputcsv($out, [
                $row['id'],
                $row['name'],
                $row['category_name'] ?? '',
                $row['price'],
                (int)$row['qty_sold'],
                $row['revenue'],
            ]);
        }
        break;

    case 'payments':
        $r = report_payments($pdo, $from, $to);
        fputcsv($out, ['Payment Report', '', "From: $from", "To: $to"]);
        fputcsv($out, []);
        fputcsv($out, ['Method', 'Count', 'Total']);
        foreach ($r['rows'] as $row) {
            fputcsv($out, [
                PAYMENT_METHOD_LABELS[$row['method']] ?? $row['method'],
                (int)$row['cnt'],
                $row['total'],
            ]);
        }
        fputcsv($out, []);
        fputcsv($out, ['Status Breakdown']);
        fputcsv($out, ['Status', 'Count', 'Total']);
        foreach ($r['status_rows'] as $row) {
            fputcsv($out, [
                PAYMENT_STATUS_LABELS[$row['status']] ?? $row['status'],
                (int)$row['c'],
                $row['t'],
            ]);
        }
        break;

    case 'inventory':
        $r = report_inventory($pdo);
        fputcsv($out, ['Inventory Report', '', 'Generated: ' . date('Y-m-d H:i:s')]);
        fputcsv($out, []);
        fputcsv($out, ['Item', 'Category', 'Quantity', 'Unit', 'Min Quantity', 'Unit Cost', 'Stock Value', 'Low Stock?', 'Status']);
        foreach ($r['rows'] as $row) {
            fputcsv($out, [
                $row['name'],
                $row['category_name'] ?? '',
                $row['quantity'],
                $row['unit'],
                $row['min_quantity'],
                $row['unit_cost'],
                $row['stock_value'],
                (int)$row['is_low'] === 1 ? 'YES' : 'NO',
                $row['status'],
            ]);
        }
        fputcsv($out, []);
        fputcsv($out, ['Total Stock Value', '', '', '', '', '', $r['total_value']]);
        fputcsv($out, ['Low-Stock Items', count($r['low_stock'])]);
        break;

    case 'expenses':
        $r = report_expenses($pdo, $from, $to);
        fputcsv($out, ['Expense Report', '', "From: $from", "To: $to"]);
        fputcsv($out, []);
        fputcsv($out, ['Category Summary']);
        fputcsv($out, ['Category', 'Count', 'Total']);
        foreach ($r['rows'] as $row) {
            fputcsv($out, [$row['category'], (int)$row['cnt'], $row['total']]);
        }
        fputcsv($out, []);
        fputcsv($out, ['Total Expenses', '', $r['total']]);
        fputcsv($out, []);
        fputcsv($out, ['Expense Transactions']);
        fputcsv($out, ['Date', 'Title', 'Description', 'Category', 'Method', 'Amount']);
        foreach ($r['list'] as $row) {
            fputcsv($out, [
                $row['expense_date'],
                $row['title'],
                $row['description'] ?? '',
                $row['category_name'],
                PAYMENT_METHOD_LABELS[$row['payment_method']] ?? ucfirst($row['payment_method']),
                $row['amount'],
            ]);
        }
        break;

    case 'pl':
        $r = report_profit_loss($pdo, $from, $to);
        fputcsv($out, ['Profit & Loss Statement']);
        fputcsv($out, ['From', $from, 'To', $to]);
        fputcsv($out, ['Orders', (int)$r['orders']]);
        fputcsv($out, []);
        fputcsv($out, ['Line', 'Amount']);
        fputcsv($out, ['Gross Sales',        $r['gross']]);
        fputcsv($out, ['Less: Discounts',   -$r['discount']]);
        fputcsv($out, ['Net Sales',          $r['net_sales']]);
        fputcsv($out, ['Add: Delivery',      $r['delivery']]);
        fputcsv($out, ['Total Revenue',      $r['total_rev']]);
        fputcsv($out, ['Less: Refunds',     -$r['refunds']]);
        fputcsv($out, ['Net Revenue After Refunds', $r['net_revenue']]);
        fputcsv($out, ['Less: Estimated Food Cost', -$r['cogs']]);
        fputcsv($out, ['Less: Expenses',    -$r['expenses']]);
        fputcsv($out, ['ESTIMATED NET PROFIT / (LOSS)', $r['net_profit']]);
        fputcsv($out, ['Foods with cost tracked', $r['costed_foods'] . ' / ' . $r['sold_foods']]);
        fputcsv($out, ['Uncosted food sales', $r['uncosted_sales']]);
        break;

    case 'delivery':
        $r = report_delivery($pdo, $from, $to);
        fputcsv($out, ['Delivery Report', '', "From: $from", "To: $to"]);
        fputcsv($out, []);
        fputcsv($out, ['Status Breakdown']);
        fputcsv($out, ['Status', 'Count']);
        foreach ($r['status_counts'] as $s => $c) {
            fputcsv($out, [DELIVERY_STATUS_LABELS[$s] ?? $s, $c]);
        }
        fputcsv($out, []);
        fputcsv($out, ['Delivery Orders']);
        fputcsv($out, ['Order #', 'Date', 'Customer', 'Phone', 'Rider', 'Charge', 'Total', 'Order Status', 'Delivery Status', 'Delivered At']);
        foreach ($r['rows'] as $o) {
            fputcsv($out, [
                $o['order_number'],
                $o['created_at'],
                $o['customer_name'] ?? '',
                $o['customer_phone'] ?? '',
                $o['rider_name'] ?? 'Unassigned',
                $o['charge'],
                $o['total'],
                $o['order_status'],
                $o['delivery_status'] ?? '',
                $o['delivered_at'] ?? '',
            ]);
        }
        fputcsv($out, []);
        fputcsv($out, ['Rider Performance']);
        fputcsv($out, ['Rider', 'Assigned', 'Delivered', 'Failed', 'Success %']);
        foreach ($r['riders'] as $rdr) {
            $rate = $rdr['total_assigned'] > 0 ? round($rdr['delivered'] / $rdr['total_assigned'] * 100, 1) : 0;
            fputcsv($out, [
                $rdr['name'],
                (int)$rdr['total_assigned'],
                (int)$rdr['delivered'],
                (int)$rdr['failed'],
                $rate,
            ]);
        }
        break;
}

fclose($out);
exit;
