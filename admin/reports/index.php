<?php
/**
 * CRUST FOOD - Reports hub.
 * Single page with tabbed report types. Each report has its own
 * date filters, results table and (where applicable) a Chart.js chart.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'reports.view';
require_once __DIR__ . '/../../includes/role_check.php';
require_once __DIR__ . '/reports_data.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Report type + filter inputs
 +----------------------------------------------------------------*/
$REPORT_TYPES = [
    'sales'      => ['label' => 'Sales',         'icon' => 'fa-chart-line'],
    'orders'     => ['label' => 'Orders',        'icon' => 'fa-receipt'],
    'food'       => ['label' => 'Food Sales',    'icon' => 'fa-burger'],
    'payments'   => ['label' => 'Payments',      'icon' => 'fa-money-bill-wave'],
    'inventory'  => ['label' => 'Inventory',     'icon' => 'fa-boxes-stacked'],
    'expenses'   => ['label' => 'Expenses',      'icon' => 'fa-wallet'],
    'pl'         => ['label' => 'Profit & Loss', 'icon' => 'fa-coins'],
    'delivery'   => ['label' => 'Delivery',      'icon' => 'fa-motorcycle'],
];
$REPORT_PERIODS = [
    'today' => 'Today',
    'week'  => 'This Week',
    'month' => 'This Month',
    'year'  => 'This Year',
];

$type = $_GET['type'] ?? 'sales';
if (!isset($REPORT_TYPES[$type])) {
    $type = 'sales';
}

$periodInput = $_GET['period'] ?? null;
if (is_string($periodInput) && isset($REPORT_PERIODS[$periodInput])) {
    $period = $periodInput;
} elseif ($periodInput === 'custom' || isset($_GET['from']) || isset($_GET['to'])) {
    $period = 'custom';
} else {
    $period = 'month';
}

if ($period === 'custom') {
    [$from, $to] = report_date_range($_GET['from'] ?? '', $_GET['to'] ?? '');
} else {
    [$from, $to] = report_period_range($period);
}

// Extra filters used by some reports
$orderType  = $_GET['order_type'] ?? '';
$orderStat  = $_GET['status']     ?? '';

/* ----------------------------------------------------------------
 |  Fetch data for the current report type
 +----------------------------------------------------------------*/
$data = null;
switch ($type) {
    case 'sales':
        $data = report_sales($pdo, $from, $to);
        $data['profit_loss'] = report_profit_loss($pdo, $from, $to);
        break;
    case 'orders':     $data = report_orders($pdo, $from, $to, $orderType, $orderStat); break;
    case 'food':       $data = report_food_sales($pdo, $from, $to); break;
    case 'payments':   $data = report_payments($pdo, $from, $to); break;
    case 'inventory':  $data = report_inventory($pdo); break;
    case 'expenses':   $data = report_expenses($pdo, $from, $to); break;
    case 'pl':         $data = report_profit_loss($pdo, $from, $to); break;
    case 'delivery':   $data = report_delivery($pdo, $from, $to); break;
}

/* ----------------------------------------------------------------
 |  Build the export URL (preserves all filters)
 +----------------------------------------------------------------*/
$exportQs  = http_build_query([
    'type'       => $type,
    'from'       => $from,
    'to'         => $to,
    'order_type' => $orderType,
    'status'     => $orderStat,
]);
$exportUrl = BASE_URL . '/admin/reports/export.php?' . $exportQs;

$page_title = 'Reports';
$active     = 'reports';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header no-print">
    <div>
        <h2><i class="fa-solid fa-chart-line text-warning me-2"></i>Reports</h2>
        <p class="breadcrumb-mini">Insights, summaries &amp; exports</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo e($exportUrl); ?>" class="btn-outline-crust">
            <i class="fa-solid fa-file-csv"></i> Export CSV
        </a>
        <button type="button" onclick="window.print()" class="btn-crust-dark">
            <i class="fa-solid fa-print"></i> Print
        </button>
    </div>
</div>

<!-- Report type tabs -->
<div class="crust-card no-print mb-3">
    <div class="card-body py-2">
        <div class="crust-tabs mb-0" style="border-bottom:none;">
            <?php foreach ($REPORT_TYPES as $key => $cfg): ?>
                <a href="?type=<?php echo e($key); ?>&amp;from=<?php echo e($from); ?>&amp;to=<?php echo e($to); ?>&amp;period=<?php echo e($period); ?>"
                   class="<?php echo $type === $key ? 'active' : ''; ?>">
                    <i class="fa-solid <?php echo e($cfg['icon']); ?> me-1"></i> <?php echo e($cfg['label']); ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php if (in_array($type, ['sales', 'pl'], true)): ?>
<div class="crust-card no-print mb-3">
    <div class="card-body d-flex flex-wrap align-items-center gap-2 py-2">
        <span class="fw-600 me-1">Quick period:</span>
        <?php foreach ($REPORT_PERIODS as $periodKey => $periodLabel): ?>
            <a href="?type=<?php echo e($type); ?>&amp;period=<?php echo e($periodKey); ?>"
               class="<?php echo $period === $periodKey ? 'btn-crust' : 'btn-outline-crust'; ?> btn-sm text-decoration-none">
                <?php echo e($periodLabel); ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Filter bar -->
<form method="get" class="filter-bar no-print">
    <input type="hidden" name="type" value="<?php echo e($type); ?>">
    <?php if (in_array($type, ['sales', 'pl'], true)): ?>
        <input type="hidden" name="period" value="custom">
    <?php endif; ?>

    <?php if ($type === 'orders'): ?>
        <div class="form-group">
            <label>Order Type</label>
            <select name="order_type" class="form-select">
                <option value="">All types</option>
                <?php foreach (ORDER_TYPE_LABELS as $k => $lbl): ?>
                    <option value="<?php echo e($k); ?>" <?php echo $orderType === $k ? 'selected' : ''; ?>>
                        <?php echo e($lbl); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>Status</label>
            <select name="status" class="form-select">
                <option value="">All statuses</option>
                <?php foreach (ORDER_STATUSES as $s): ?>
                    <option value="<?php echo e($s); ?>" <?php echo $orderStat === $s ? 'selected' : ''; ?>>
                        <?php echo e(ORDER_STATUS_LABELS[$s]); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>

    <?php if ($type !== 'inventory'): ?>
        <div class="form-group">
            <label>From Date</label>
            <input type="date" name="from" class="form-control" value="<?php echo e($from); ?>">
        </div>
        <div class="form-group">
            <label>To Date</label>
            <input type="date" name="to" class="form-control" value="<?php echo e($to); ?>">
        </div>
    <?php endif; ?>

    <div class="form-group">
        <button type="submit" class="btn-crust"><i class="fa-solid fa-filter"></i> Apply</button>
    </div>
    <div class="form-group">
        <a href="?type=<?php echo e($type); ?>" class="btn-outline-crust"><i class="fa-solid fa-rotate-left"></i> Reset</a>
    </div>
</form>

<?php
/* =================================================================
 |  REPORT: SALES
 +================================================================= */
if ($type === 'sales'):
    $r = $data;
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-xl"><div class="stat-card">
        <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-sack-dollar"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($r['totals']['total']); ?></p><p class="stat-label">Net Sales</p></div>
    </div></div>
    <div class="col-6 col-xl"><div class="stat-card">
        <div class="stat-icon bg-green-soft"><i class="fa-solid fa-coins"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($r['profit_loss']['net_profit']); ?></p><p class="stat-label">Est. Net Profit</p></div>
    </div></div>
    <div class="col-6 col-xl"><div class="stat-card">
        <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-receipt"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo (int)$r['totals']['orders']; ?></p><p class="stat-label">Orders</p></div>
    </div></div>
    <div class="col-6 col-xl"><div class="stat-card">
        <div class="stat-icon bg-red-soft"><i class="fa-solid fa-tag"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($r['totals']['discount']); ?></p><p class="stat-label">Discounts</p></div>
    </div></div>
    <div class="col-6 col-xl"><div class="stat-card">
        <div class="stat-icon bg-green-soft"><i class="fa-solid fa-truck"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($r['totals']['delivery']); ?></p><p class="stat-label">Delivery Charges</p></div>
    </div></div>
</div>

<?php if ($r['profit_loss']['uncosted_foods'] > 0): ?>
    <div class="alert alert-warning">
        Profit is an estimate: <?php echo (int)$r['profit_loss']['uncosted_foods']; ?> sold food item(s)
        representing <?php echo money($r['profit_loss']['uncosted_sales']); ?> in sales have no complete ingredient cost.
        Add recipes and ingredient costs in Inventory to improve profit accuracy.
    </div>
<?php endif; ?>

<div class="grid-2 mb-4">
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-chart-line me-2 text-warning"></i>Sales Trend (<?php echo e($from); ?> → <?php echo e($to); ?>)</h5></div>
        <div class="card-body"><div class="chart-wrapper"><canvas id="salesChart"></canvas></div></div>
    </div>
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-chart-column me-2 text-warning"></i>Orders Per Day</h5></div>
        <div class="card-body"><div class="chart-wrapper"><canvas id="ordersChart"></canvas></div></div>
    </div>
</div>

<div class="crust-card">
    <div class="card-header"><h5><i class="fa-solid fa-table me-2 text-warning"></i>Daily Sales Breakdown</h5></div>
    <div class="card-body">
        <?php if (!$r['rows']): ?>
            <div class="empty-state"><i class="fa-solid fa-chart-line"></i><h5>No sales in this period</h5></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead><tr>
                        <th>Date</th><th>Orders</th><th>Gross</th><th>Discount</th>
                        <th>Delivery</th><th>Net Total</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($r['rows'] as $row): ?>
                            <tr>
                                <td><?php echo e(fmt_date($row['d'], 'd M, Y')); ?></td>
                                <td><?php echo (int)$row['order_count']; ?></td>
                                <td><?php echo money($row['gross']); ?></td>
                                <td><?php echo money($row['discount']); ?></td>
                                <td><?php echo money($row['delivery']); ?></td>
                                <td class="fw-600"><?php echo money($row['total']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr style="background:#fafafa;font-weight:700;">
                            <td>TOTAL</td>
                            <td><?php echo (int)$r['totals']['orders']; ?></td>
                            <td><?php echo money($r['totals']['gross']); ?></td>
                            <td><?php echo money($r['totals']['discount']); ?></td>
                            <td><?php echo money($r['totals']['delivery']); ?></td>
                            <td><?php echo money($r['totals']['total']); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
const salesLabels = <?php echo json_encode($r['labels']); ?>;
const salesData    = <?php echo json_encode($r['data']); ?>;
const orderCounts  = <?php echo json_encode($r['counts']); ?>;
Chart.defaults.font.family = 'Poppins, sans-serif';
Chart.defaults.color = '#666';
new Chart(document.getElementById('salesChart'), {
    type: 'line',
    data: { labels: salesLabels.length ? salesLabels : ['No data'], datasets: [{
        label: 'Net Sales', data: salesData.length ? salesData : [0],
        borderColor: '#F5C400', backgroundColor: 'rgba(245,196,0,.15)',
        fill: true, tension: .35, borderWidth: 3,
        pointBackgroundColor: '#111', pointRadius: 4
    }]},
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { callback: v => '<?php echo e(setting('currency_symbol', 'Rs ')); ?>' + v.toLocaleString() } } } }
});
new Chart(document.getElementById('ordersChart'), {
    type: 'bar',
    data: { labels: salesLabels.length ? salesLabels : ['No data'], datasets: [{
        label: 'Orders', data: orderCounts.length ? orderCounts : [0],
        backgroundColor: '#111', borderRadius: 6
    }]},
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true } } }
});
</script>

<?php
/* =================================================================
 |  REPORT: ORDERS
 +================================================================= */
elseif ($type === 'orders'):
    $r = $data;
?>
<div class="row g-3 mb-4">
    <?php foreach (ORDER_STATUSES as $s): ?>
        <div class="col-md-3 col-sm-6">
            <div class="stat-card">
                <div class="stat-icon bg-<?php echo ['pending'=>'yellow','confirmed'=>'blue','preparing'=>'red','ready'=>'blue','out_for_delivery'=>'purple','completed'=>'green','delivered'=>'green','cancelled'=>'red'][$s] ?? 'yellow'; ?>-soft">
                    <i class="fa-solid <?php echo ['pending'=>'fa-hourglass','confirmed'=>'fa-check','preparing'=>'fa-utensils','ready'=>'fa-bell','out_for_delivery'=>'fa-motorcycle','completed'=>'fa-circle-check','delivered'=>'fa-circle-check','cancelled'=>'fa-ban'][$s] ?? 'fa-circle'; ?>"></i>
                </div>
                <div class="stat-info">
                    <p class="stat-value"><?php echo (int)$r['status_counts'][$s]; ?></p>
                    <p class="stat-label"><?php echo e(ORDER_STATUS_LABELS[$s]); ?></p>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="crust-card">
    <div class="card-header">
        <h5><i class="fa-solid fa-receipt me-2 text-warning"></i>Orders (<?php echo count($r['rows']); ?>)</h5>
    </div>
    <div class="card-body">
        <?php if (!$r['rows']): ?>
            <div class="empty-state"><i class="fa-solid fa-receipt"></i><h5>No orders match these filters</h5></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead><tr>
                        <th>Order #</th><th>Date</th><th>Customer</th>
                        <th>Type</th><th>Items</th><th>Total</th>
                        <th>Payment</th><th>Status</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($r['rows'] as $o): ?>
                            <tr>
                                <td><a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$o['id']; ?>"><?php echo e($o['order_number']); ?></a></td>
                                <td><?php echo e(fmt_datetime($o['created_at'])); ?></td>
                                <td><?php echo e($o['customer_name'] ?: '-'); ?></td>
                                <td><?php echo e(ORDER_TYPE_LABELS[$o['order_type']] ?? $o['order_type']); ?></td>
                                <td><?php echo (int)$o['items_count']; ?></td>
                                <td class="fw-600"><?php echo money($o['total']); ?></td>
                                <td>
                                    <span class="badge-status badge-<?php echo $o['payment_status']==='paid'?'success':($o['payment_status']==='refunded'?'secondary':'danger'); ?>">
                                        <?php echo e(PAYMENT_STATUS_LABELS[$o['payment_status']] ?? $o['payment_status']); ?>
                                    </span>
                                </td>
                                <td><span class="badge-status badge-<?php echo ORDER_STATUS_COLORS[$o['status']] ?? 'secondary'; ?>"><?php echo e(order_status_label($o['status'], $o['order_type'])); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
/* =================================================================
 |  REPORT: FOOD SALES
 +================================================================= */
elseif ($type === 'food'):
    $r = $data;
?>
<div class="grid-2 mb-4">
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-chart-column me-2 text-warning"></i>Top Foods by Quantity Sold</h5></div>
        <div class="card-body"><div class="chart-wrapper"><canvas id="foodChart"></canvas></div></div>
    </div>
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-crown me-2 text-warning"></i>Summary</h5></div>
        <div class="card-body">
            <?php
            $totalQty = array_sum(array_map(fn($x)=>(int)$x['qty_sold'], $r['rows']));
            $totalRev = array_sum(array_map(fn($x)=>(float)$x['revenue'], $r['rows']));
            ?>
            <div class="d-flex justify-content-between mb-2"><span>Items sold</span><b><?php echo (int)$totalQty; ?></b></div>
            <div class="d-flex justify-content-between mb-2"><span>Revenue</span><b><?php echo money($totalRev); ?></b></div>
            <div class="d-flex justify-content-between mb-2"><span>Unique foods</span><b><?php echo count($r['rows']); ?></b></div>
            <hr>
            <p class="fs-7 text-muted mb-0">Date range: <b><?php echo e($from); ?></b> → <b><?php echo e($to); ?></b></p>
        </div>
    </div>
</div>

<div class="crust-card">
    <div class="card-header"><h5><i class="fa-solid fa-burger me-2 text-warning"></i>Food Sales Breakdown</h5></div>
    <div class="card-body">
        <?php if (!$r['rows']): ?>
            <div class="empty-state"><i class="fa-solid fa-burger"></i><h5>No food sold in this period</h5></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead><tr>
                        <th>#</th><th>Food</th><th>Category</th>
                        <th>Unit Price</th><th>Qty Sold</th><th>Revenue</th>
                    </tr></thead>
                    <tbody>
                        <?php $i = 1; foreach ($r['rows'] as $row): ?>
                            <tr>
                                <td><?php echo $i++; ?></td>
                                <td class="fw-600"><?php echo e($row['name']); ?></td>
                                <td><?php echo e($row['category_name'] ?: '-'); ?></td>
                                <td><?php echo money($row['price']); ?></td>
                                <td><?php echo (int)$row['qty_sold']; ?></td>
                                <td class="fw-600"><?php echo money($row['revenue']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
const foodLabels = <?php echo json_encode(array_slice($r['labels'], 0, 10)); ?>;
const foodData   = <?php echo json_encode(array_slice($r['data'], 0, 10)); ?>;
Chart.defaults.font.family = 'Poppins, sans-serif';
Chart.defaults.color = '#666';
new Chart(document.getElementById('foodChart'), {
    type: 'bar',
    data: { labels: foodLabels.length ? foodLabels : ['No data'], datasets: [{
        label: 'Qty Sold', data: foodData.length ? foodData : [0],
        backgroundColor: '#F5C400', borderRadius: 6
    }]},
    options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true } } }
});
</script>

<?php
/* =================================================================
 |  REPORT: PAYMENTS
 +================================================================= */
elseif ($type === 'payments'):
    $r = $data;
    $grandTotal = array_sum(array_map(fn($x)=>(float)$x['total'], $r['rows']));
    $grandCount = array_sum(array_map(fn($x)=>(int)$x['cnt'], $r['rows']));
?>
<div class="grid-2 mb-4">
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-chart-pie me-2 text-warning"></i>Payments by Method</h5></div>
        <div class="card-body"><div class="chart-wrapper"><canvas id="payChart"></canvas></div></div>
    </div>
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-circle-info me-2 text-warning"></i>Payment Status</h5></div>
        <div class="card-body">
            <table class="table-crust">
                <thead><tr><th>Status</th><th>Count</th><th>Amount</th></tr></thead>
                <tbody>
                    <?php foreach ($r['status_rows'] as $s): ?>
                        <tr>
                            <td><span class="badge-status badge-<?php echo $s['status']==='paid'?'success':($s['status']==='failed'?'danger':($s['status']==='refunded'?'secondary':'warning')); ?>"><?php echo e(PAYMENT_STATUS_LABELS[$s['status']] ?? $s['status']); ?></span></td>
                            <td><?php echo (int)$s['c']; ?></td>
                            <td><?php echo money($s['t']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$r['status_rows']): ?>
                        <tr><td colspan="3" class="text-center text-muted">No payments in this range</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="crust-card">
    <div class="card-header"><h5><i class="fa-solid fa-money-bill-wave me-2 text-warning"></i>Payment Methods Breakdown</h5></div>
    <div class="card-body">
        <?php if (!$r['rows']): ?>
            <div class="empty-state"><i class="fa-solid fa-money-bill"></i><h5>No payments in this period</h5></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead><tr><th>Method</th><th>Count</th><th>Total</th><th>Share</th></tr></thead>
                    <tbody>
                        <?php foreach ($r['rows'] as $row): ?>
                            <tr>
                                <td class="fw-600"><?php echo e(PAYMENT_METHOD_LABELS[$row['method']] ?? $row['method']); ?></td>
                                <td><?php echo (int)$row['cnt']; ?></td>
                                <td><?php echo money($row['total']); ?></td>
                                <td>
                                    <div class="progress" style="height:8px;">
                                        <div class="progress-bar bg-warning" style="width:<?php echo $grandTotal>0 ? round($row['total']/$grandTotal*100) : 0; ?>%"></div>
                                    </div>
                                    <small><?php echo $grandTotal>0 ? round($row['total']/$grandTotal*100,1) : 0; ?>%</small>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr style="background:#fafafa;font-weight:700;">
                            <td>TOTAL</td><td><?php echo (int)$grandCount; ?></td>
                            <td colspan="2"><?php echo money($grandTotal); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
const payLabels = <?php echo json_encode($r['labels']); ?>;
const payData   = <?php echo json_encode($r['data']); ?>;
Chart.defaults.font.family = 'Poppins, sans-serif';
Chart.defaults.color = '#666';
new Chart(document.getElementById('payChart'), {
    type: 'doughnut',
    data: { labels: payLabels.length ? payLabels : ['No data'], datasets: [{
        data: payData.length ? payData : [0],
        backgroundColor: ['#F5C400','#111','#f6993f','#3490dc','#1f9d55','#adb5bd']
    }]},
    options: { responsive: true, maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } } }
});
</script>

<?php
/* =================================================================
 |  REPORT: INVENTORY
 +================================================================= */
elseif ($type === 'inventory'):
    $r = $data;
?>
<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="stat-card">
        <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-boxes-stacked"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo count($r['rows']); ?></p><p class="stat-label">Total Items</p></div>
    </div></div>
    <div class="col-md-4"><div class="stat-card">
        <div class="stat-icon bg-green-soft"><i class="fa-solid fa-coins"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($r['total_value']); ?></p><p class="stat-label">Stock Value</p></div>
    </div></div>
    <div class="col-md-4"><div class="stat-card">
        <div class="stat-icon bg-red-soft"><i class="fa-solid fa-triangle-exclamation"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo count($r['low_stock']); ?></p><p class="stat-label">Low-Stock Items</p></div>
    </div></div>
</div>

<div class="crust-card">
    <div class="card-header"><h5><i class="fa-solid fa-boxes-stacked me-2 text-warning"></i>Inventory Snapshot</h5></div>
    <div class="card-body">
        <?php if (!$r['rows']): ?>
            <div class="empty-state"><i class="fa-solid fa-boxes-stacked"></i><h5>No inventory items found</h5></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead><tr>
                        <th>Item</th><th>Category</th><th>Quantity</th>
                        <th>Min Qty</th><th>Unit Cost</th><th>Stock Value</th><th>Status</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($r['rows'] as $row): ?>
                            <tr class="<?php echo (int)$row['is_low'] === 1 ? 'low-stock' : ''; ?>">
                                <td class="fw-600"><?php echo e($row['name']); ?></td>
                                <td><?php echo e($row['category_name'] ?: '-'); ?></td>
                                <td><?php echo e(rtrim(rtrim(number_format((float)$row['quantity'], 3), '0'), '.')); ?> <?php echo e($row['unit']); ?></td>
                                <td><?php echo e(rtrim(rtrim(number_format((float)$row['min_quantity'], 3), '0'), '.')); ?> <?php echo e($row['unit']); ?></td>
                                <td><?php echo money($row['unit_cost']); ?></td>
                                <td class="fw-600"><?php echo money($row['stock_value']); ?></td>
                                <td>
                                    <?php if ((int)$row['is_low'] === 1): ?>
                                        <span class="badge-status badge-danger"><i class="fa-solid fa-triangle-exclamation"></i> Low</span>
                                    <?php elseif ($row['status'] === 'inactive'): ?>
                                        <span class="badge-status badge-secondary">Inactive</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-success">OK</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
/* =================================================================
 |  REPORT: EXPENSES
 +================================================================= */
elseif ($type === 'expenses'):
    $r = $data;
?>
<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="stat-card">
        <div class="stat-icon bg-red-soft"><i class="fa-solid fa-wallet"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($r['total']); ?></p><p class="stat-label">Total Expenses</p></div>
    </div></div>
    <div class="col-md-4"><div class="stat-card">
        <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-layer-group"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo count($r['rows']); ?></p><p class="stat-label">Categories</p></div>
    </div></div>
    <div class="col-md-4"><div class="stat-card">
        <div class="stat-icon bg-purple-soft"><i class="fa-solid fa-receipt"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo count($r['list']); ?></p><p class="stat-label">Transactions</p></div>
    </div></div>
</div>

<div class="grid-2 mb-4">
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-chart-column me-2 text-warning"></i>Expenses by Category</h5></div>
        <div class="card-body"><div class="chart-wrapper"><canvas id="expChart"></canvas></div></div>
    </div>
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-list me-2 text-warning"></i>Category Summary</h5></div>
        <div class="card-body">
            <?php if (!$r['rows']): ?>
                <div class="empty-state" style="padding:30px;"><i class="fa-solid fa-folder-open"></i><p class="mb-0">No expenses in this period</p></div>
            <?php else: ?>
                <table class="table-crust">
                    <thead><tr><th>Category</th><th>Count</th><th>Total</th></tr></thead>
                    <tbody>
                        <?php foreach ($r['rows'] as $row): ?>
                            <tr>
                                <td class="fw-600"><?php echo e($row['category']); ?></td>
                                <td><?php echo (int)$row['cnt']; ?></td>
                                <td><?php echo money($row['total']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr style="background:#fafafa;font-weight:700;">
                            <td>TOTAL</td><td><?php echo array_sum(array_map(fn($x)=>(int)$x['cnt'], $r['rows'])); ?></td>
                            <td><?php echo money($r['total']); ?></td>
                        </tr>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="crust-card">
    <div class="card-header"><h5><i class="fa-solid fa-receipt me-2 text-warning"></i>Expense Transactions</h5></div>
    <div class="card-body">
        <?php if (!$r['list']): ?>
            <div class="empty-state"><i class="fa-solid fa-receipt"></i><h5>No expense transactions</h5></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead><tr>
                        <th>Date</th><th>Title</th><th>Category</th>
                        <th>Method</th><th>Amount</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($r['list'] as $row): ?>
                            <tr>
                                <td><?php echo e(fmt_date($row['expense_date'])); ?></td>
                                <td class="fw-600"><?php echo e($row['title']); ?></td>
                                <td><?php echo e($row['category_name']); ?></td>
                                <td><?php echo e(PAYMENT_METHOD_LABELS[$row['payment_method']] ?? ucfirst($row['payment_method'])); ?></td>
                                <td class="fw-600" style="color:var(--crust-danger)"><?php echo money($row['amount']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
const expLabels = <?php echo json_encode($r['labels']); ?>;
const expData   = <?php echo json_encode($r['data']); ?>;
Chart.defaults.font.family = 'Poppins, sans-serif';
Chart.defaults.color = '#666';
new Chart(document.getElementById('expChart'), {
    type: 'bar',
    data: { labels: expLabels.length ? expLabels : ['No data'], datasets: [{
        label: 'Expenses', data: expData.length ? expData : [0],
        backgroundColor: '#e3342f', borderRadius: 6
    }]},
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { callback: v => '<?php echo e(setting('currency_symbol', 'Rs ')); ?>' + v.toLocaleString() } } } }
});
</script>

<?php
/* =================================================================
 |  REPORT: PROFIT & LOSS
 +================================================================= */
elseif ($type === 'pl'):
    $r = $data;
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-xl"><div class="stat-card">
        <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-sack-dollar"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($r['gross']); ?></p><p class="stat-label">Gross Sales</p></div>
    </div></div>
    <div class="col-6 col-xl"><div class="stat-card">
        <div class="stat-icon bg-red-soft"><i class="fa-solid fa-tag"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($r['discount']); ?></p><p class="stat-label">Discounts</p></div>
    </div></div>
    <div class="col-6 col-xl"><div class="stat-card">
        <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-box-open"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($r['cogs']); ?></p><p class="stat-label">Est. Food Cost</p></div>
    </div></div>
    <div class="col-6 col-xl"><div class="stat-card">
        <div class="stat-icon bg-purple-soft"><i class="fa-solid fa-wallet"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($r['expenses']); ?></p><p class="stat-label">Expenses</p></div>
    </div></div>
    <div class="col-6 col-xl"><div class="stat-card">
        <div class="stat-icon bg-green-soft"><i class="fa-solid fa-coins"></i></div>
        <div class="stat-info"><p class="stat-value" style="color:<?php echo $r['net_profit']>=0?'var(--crust-success)':'var(--crust-danger)'; ?>"><?php echo money($r['net_profit']); ?></p><p class="stat-label">Est. Net Profit</p></div>
    </div></div>
</div>

<div class="crust-card">
    <div class="card-header"><h5><i class="fa-solid fa-file-invoice-dollar me-2 text-warning"></i>Profit &amp; Loss Statement</h5></div>
    <div class="card-body">
        <p class="text-muted mb-3">Period: <b><?php echo e(fmt_date($from)); ?></b> → <b><?php echo e(fmt_date($to)); ?></b> &middot; <?php echo (int)$r['orders']; ?> orders</p>

        <table class="table-crust">
            <tbody>
                <tr>
                    <td>Gross Sales (subtotal)</td>
                    <td class="text-end"><?php echo money($r['gross']); ?></td>
                </tr>
                <tr>
                    <td>Less: Discounts Given</td>
                    <td class="text-end" style="color:var(--crust-danger)">(<?php echo money($r['discount']); ?>)</td>
                </tr>
                <tr style="background:#fafafa;font-weight:700;">
                    <td>Net Sales</td>
                    <td class="text-end"><?php echo money($r['net_sales']); ?></td>
                </tr>
                <tr>
                    <td>Add: Delivery Charges</td>
                    <td class="text-end"><?php echo money($r['delivery']); ?></td>
                </tr>
                <tr style="background:#fafafa;font-weight:700;">
                    <td>Total Revenue (before refunds)</td>
                    <td class="text-end"><?php echo money($r['total_rev']); ?></td>
                </tr>
                <tr>
                    <td>Less: Refunds Issued</td>
                    <td class="text-end" style="color:var(--crust-danger)">(<?php echo money($r['refunds']); ?>)</td>
                </tr>
                <tr style="background:#fafafa;font-weight:700;">
                    <td>Net Revenue (after refunds)</td>
                    <td class="text-end"><?php echo money($r['net_revenue']); ?></td>
                </tr>
                <tr>
                    <td>Less: Estimated Food Cost</td>
                    <td class="text-end" style="color:var(--crust-danger)">(<?php echo money($r['cogs']); ?>)</td>
                </tr>
                <tr>
                    <td>Less: Operating Expenses</td>
                    <td class="text-end" style="color:var(--crust-danger)">(<?php echo money($r['expenses']); ?>)</td>
                </tr>
                <tr style="background:#111;color:#F5C400;font-weight:800;font-size:16px;">
                    <td>ESTIMATED NET PROFIT / (LOSS)</td>
                    <td class="text-end"><?php echo money($r['net_profit']); ?></td>
                </tr>
            </tbody>
        </table>

        <p class="fs-7 text-muted mt-3 mb-0">
            <i class="fa-solid fa-circle-info me-1"></i>
            Profit uses completed/delivered sales, recorded refunds and expenses, plus recipe costs based on current inventory unit costs.
            <?php if ($r['uncosted_foods'] > 0): ?>
                Costs are missing for <?php echo (int)$r['uncosted_foods']; ?> sold food item(s)
                (<?php echo money($r['uncosted_sales']); ?> sales), so actual profit may be lower.
            <?php else: ?>
                All foods sold in this period have recipe costs configured; historical ingredient costs are not snapshot per order.
            <?php endif; ?>
        </p>
    </div>
</div>

<?php
/* =================================================================
 |  REPORT: DELIVERY
 +================================================================= */
elseif ($type === 'delivery'):
    $r = $data;
?>
<div class="row g-3 mb-4">
    <?php foreach (DELIVERY_STATUSES as $s): ?>
        <div class="col-md-2 col-sm-4">
            <div class="stat-card">
                <div class="stat-icon bg-<?php echo ['waiting'=>'yellow','assigned'=>'blue','picked_up'=>'purple','on_the_way'=>'blue','delivered'=>'green','failed'=>'red'][$s] ?? 'yellow'; ?>-soft">
                    <i class="fa-solid <?php echo ['waiting'=>'fa-clock','assigned'=>'fa-user-check','picked_up'=>'fa-hand-holding','on_the_way'=>'fa-motorcycle','delivered'=>'fa-circle-check','failed'=>'fa-circle-xmark'][$s] ?? 'fa-circle'; ?>"></i>
                </div>
                <div class="stat-info">
                    <p class="stat-value"><?php echo (int)$r['status_counts'][$s]; ?></p>
                    <p class="stat-label"><?php echo e(DELIVERY_STATUS_LABELS[$s]); ?></p>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="grid-2 mb-4">
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-motorcycle me-2 text-warning"></i>Delivery Orders (<?php echo count($r['rows']); ?>)</h5></div>
        <div class="card-body">
            <?php if (!$r['rows']): ?>
                <div class="empty-state"><i class="fa-solid fa-motorcycle"></i><h5>No delivery orders in this period</h5></div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table-crust">
                        <thead><tr>
                            <th>Order #</th><th>Date</th><th>Customer</th>
                            <th>Rider</th><th>Charge</th><th>Total</th><th>Status</th>
                        </tr></thead>
                        <tbody>
                            <?php foreach ($r['rows'] as $o): ?>
                                <tr>
                                    <td><a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$o['id']; ?>"><?php echo e($o['order_number']); ?></a></td>
                                    <td><?php echo e(fmt_datetime($o['created_at'])); ?></td>
                                    <td><?php echo e($o['customer_name'] ?: '-'); ?><br><small class="text-muted"><?php echo e($o['customer_phone'] ?: ''); ?></small></td>
                                    <td><?php if (!empty($o['rider_name'])): echo e($o['rider_name']); else: ?><span class="text-muted">Unassigned</span><?php endif; ?></td>
                                    <td><?php echo money($o['charge']); ?></td>
                                    <td class="fw-600"><?php echo money($o['total']); ?></td>
                                    <td>
                                        <?php if ($o['delivery_status']): ?>
                                            <span class="badge-status badge-<?php echo $o['delivery_status']==='delivered'?'success':($o['delivery_status']==='failed'?'danger':($o['delivery_status']==='on_the_way'?'info':'warning')); ?>">
                                                <?php echo e(DELIVERY_STATUS_LABELS[$o['delivery_status']] ?? $o['delivery_status']); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge-status badge-secondary">No record</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-user-tie me-2 text-warning"></i>Rider Performance</h5></div>
        <div class="card-body">
            <?php if (!$r['riders']): ?>
                <div class="empty-state"><i class="fa-solid fa-user-tie"></i><h5>No rider assignments in this period</h5></div>
            <?php else: ?>
                <table class="table-crust">
                    <thead><tr>
                        <th>Rider</th><th>Assigned</th><th>Delivered</th><th>Failed</th><th>Success %</th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($r['riders'] as $rdr): 
                            $rate = $rdr['total_assigned'] > 0 ? round($rdr['delivered'] / $rdr['total_assigned'] * 100, 1) : 0;
                        ?>
                            <tr>
                                <td class="fw-600"><?php echo e($rdr['name']); ?></td>
                                <td><?php echo (int)$rdr['total_assigned']; ?></td>
                                <td style="color:var(--crust-success);font-weight:600"><?php echo (int)$rdr['delivered']; ?></td>
                                <td style="color:var(--crust-danger)"><?php echo (int)$rdr['failed']; ?></td>
                                <td>
                                    <div class="progress" style="height:8px;">
                                        <div class="progress-bar bg-success" style="width:<?php echo $rate; ?>%"></div>
                                    </div>
                                    <small><?php echo $rate; ?>%</small>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php';
