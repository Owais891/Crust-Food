<?php
/**
 * CRUST FOOD - Admin Dashboard
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';

// ---------- Stats ----------
$pdo = db();
$today = date('Y-m-d');
$monthStart = date('Y-m-01');

// Sales include fulfilled orders only, counting each order once.
$totalSales = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE status IN ('completed','delivered')")->fetchColumn();

// Today's fulfilled sales
$todayRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE DATE(created_at) = '$today' AND status IN ('completed','delivered')")->fetchColumn();

// Order counts
$totalOrders    = count_rows('orders');
$pendingOrders  = count_rows('orders', "status = 'pending'");
$completedOrders= count_rows('orders', "status IN ('completed','delivered')");
$cancelledOrders= count_rows('orders', "status = 'cancelled'");

// People
$totalCustomers = count_rows('customers');
$totalEmployees = count_rows('employees', "status = 'active'");
$availableTables= count_rows('tables', "status = 'available'");
$lowStockItems  = count_rows('inventory_items', "quantity <= min_quantity");

// Monthly revenue + expenses
$monthRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE created_at >= '$monthStart' AND status IN ('completed','delivered')")->fetchColumn();
$totalExpenses = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses")->fetchColumn();
$estProfit = $totalSales - $totalExpenses;

// ---------- Charts data ----------
// Daily sales (last 7 days)
$dailyLabels = []; $dailyData = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $dailyLabels[] = date('D', strtotime($d));
    $rev = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE DATE(created_at) = '$d' AND status IN ('completed','delivered')")->fetchColumn();
    $dailyData[] = $rev;
}
// Monthly revenue (last 6 months)
$monthlyLabels = []; $monthlyData = [];
for ($i = 5; $i >= 0; $i--) {
    $d = date('Y-m-01', strtotime("-$i month"));
    $monthlyLabels[] = date('M Y', strtotime($d));
    $end = date('Y-m-t', strtotime($d));
    $rev = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE created_at BETWEEN '$d' AND '$end 23:59:59' AND status IN ('completed','delivered')")->fetchColumn();
    $monthlyData[] = $rev;
}
// Order status breakdown
$statusRows = $pdo->query("SELECT status, COUNT(*) c FROM orders GROUP BY status")->fetchAll();
$statusData = [];
foreach (ORDER_STATUSES as $s) $statusData[$s] = 0;
foreach ($statusRows as $r) $statusData[$r['status']] = (int)$r['c'];

// Top selling foods
$topFoods = $pdo->query("SELECT fi.name, SUM(oi.quantity) qty
                          FROM order_items oi
                          JOIN food_items fi ON fi.id = oi.food_id
                          JOIN orders o ON o.id = oi.order_id
                          WHERE o.status IN ('completed','delivered')
                          GROUP BY oi.food_id ORDER BY qty DESC LIMIT 5")->fetchAll();
$topFoodLabels = array_column($topFoods, 'name');
$topFoodData    = array_column($topFoods, 'qty');

// Payment method stats
$payRows = $pdo->query("SELECT payment_method, COUNT(*) c FROM orders WHERE payment_method IS NOT NULL GROUP BY payment_method")->fetchAll();
$payLabels = []; $payData = [];
foreach ($payRows as $r) { $payLabels[] = PAYMENT_METHOD_LABELS[$r['payment_method']] ?? $r['payment_method']; $payData[] = (int)$r['c']; }

// Recent orders
$recentOrders = $pdo->query("SELECT * FROM orders ORDER BY created_at DESC LIMIT 6")->fetchAll();

// Recent transactions
$recentPays = $pdo->query("SELECT p.*, o.order_number FROM payments p JOIN orders o ON o.id = p.order_id ORDER BY p.created_at DESC LIMIT 5")->fetchAll();

$page_title = 'Dashboard';
$active = 'dashboard';
require __DIR__ . '/../../includes/header.php';
?>
<!-- Stats Grid -->
<div class="dashboard-stats">
    <div class="stat-card">
        <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-sack-dollar"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($totalSales); ?></p><p class="stat-label">Total Sales</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-green-soft"><i class="fa-solid fa-money-bill-trend-up"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($todayRevenue); ?></p><p class="stat-label">Today's Revenue</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-blue-soft"><i class="fa-solid fa-receipt"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo $totalOrders; ?></p><p class="stat-label">Total Orders</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-red-soft"><i class="fa-solid fa-hourglass-half"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo $pendingOrders; ?></p><p class="stat-label">Pending Orders</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-green-soft"><i class="fa-solid fa-circle-check"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo $completedOrders; ?></p><p class="stat-label">Completed Orders</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-purple-soft"><i class="fa-solid fa-users"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo $totalCustomers; ?></p><p class="stat-label">Customers</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-dark-soft"><i class="fa-solid fa-id-badge"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo $totalEmployees; ?></p><p class="stat-label">Employees</p></div>
    </div>
    <div class="stat-card">
        <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-coins"></i></div>
        <div class="stat-info"><p class="stat-value"><?php echo money($estProfit); ?></p><p class="stat-label">Estimated Profit</p></div>
    </div>
</div>

<!-- Secondary stats -->
<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="crust-card p-3 d-flex align-items-center gap-3">
        <div class="stat-icon bg-red-soft"><i class="fa-solid fa-triangle-exclamation"></i></div>
        <div><div class="fw-700" style="font-size:20px;color:var(--crust-danger)"><?php echo $lowStockItems; ?></div><small class="text-muted">Low-stock items</small></div>
    </div></div>
    <div class="col-md-3"><div class="crust-card p-3 d-flex align-items-center gap-3">
        <div class="stat-icon bg-green-soft"><i class="fa-solid fa-chair"></i></div>
        <div><div class="fw-700" style="font-size:20px"><?php echo $availableTables; ?></div><small class="text-muted">Available tables</small></div>
    </div></div>
    <div class="col-md-3"><div class="crust-card p-3 d-flex align-items-center gap-3">
        <div class="stat-icon bg-danger" style="background:rgba(227,52,47,.12)!important;color:#e3342f"><i class="fa-solid fa-ban"></i></div>
        <div><div class="fw-700" style="font-size:20px"><?php echo $cancelledOrders; ?></div><small class="text-muted">Cancelled orders</small></div>
    </div></div>
    <div class="col-md-3"><div class="crust-card p-3 d-flex align-items-center gap-3">
        <div class="stat-icon bg-purple-soft"><i class="fa-solid fa-wallet"></i></div>
        <div><div class="fw-700" style="font-size:20px"><?php echo money($totalExpenses); ?></div><small class="text-muted">Total expenses</small></div>
    </div></div>
</div>

<!-- Charts -->
<div class="grid-2 mb-4">
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-chart-line me-2 text-warning"></i>Daily Sales (Last 7 days)</h5></div>
        <div class="card-body"><div class="chart-wrapper"><canvas id="dailyChart" role="img" aria-label="Daily sales chart for the last seven days"></canvas></div></div>
    </div>
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-chart-pie me-2 text-warning"></i>Order Status</h5></div>
        <div class="card-body"><div class="chart-wrapper"><canvas id="statusChart" role="img" aria-label="Order counts grouped by status"></canvas></div></div>
    </div>
</div>

<div class="grid-2 mb-4">
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-chart-column me-2 text-warning"></i>Monthly Revenue</h5></div>
        <div class="card-body"><div class="chart-wrapper"><canvas id="monthlyChart" role="img" aria-label="Revenue for the last six months"></canvas></div></div>
    </div>
    <div class="crust-card">
        <div class="card-header"><h5><i class="fa-solid fa-crown me-2 text-warning"></i>Top Selling Items</h5></div>
        <div class="card-body"><div class="chart-wrapper"><canvas id="topFoodsChart" role="img" aria-label="Top five selling food items"></canvas></div></div>
    </div>
</div>

<!-- Recent orders + payments -->
<div class="grid-2">
    <div class="crust-card">
        <div class="card-header">
            <h5><i class="fa-solid fa-clock-rotate-left me-2 text-warning"></i>Recent Orders</h5>
            <a href="<?php echo BASE_URL; ?>/admin/orders/" class="btn-sm btn-outline-crust">View All</a>
        </div>
        <div class="card-body">
            <?php if (!$recentOrders): ?>
                <div class="empty-state"><i class="fa-solid fa-receipt"></i><h5>No orders yet</h5></div>
            <?php else: foreach ($recentOrders as $o): ?>
                <div class="recent-order-item">
                    <div class="info">
                        <div class="order-no"><?php echo e($o['order_number']); ?>
                            <span class="badge-status badge-<?php echo ORDER_STATUS_COLORS[$o['status']] ?? 'secondary'; ?>"><?php echo e(order_status_label($o['status'], $o['order_type'])); ?></span>
                        </div>
                        <div class="order-meta"><?php echo e($o['customer_name'] ?? 'Walk-in'); ?> &middot; <?php echo ORDER_TYPE_LABELS[$o['order_type']] ?? $o['order_type']; ?> &middot; <?php echo fmt_datetime($o['created_at']); ?></div>
                    </div>
                    <div class="text-end">
                        <div class="fw-700" style="color:var(--crust-black)"><?php echo money($o['total']); ?></div>
                        <a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo $o['id']; ?>" class="fs-7">View</a>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
    <div class="crust-card">
        <div class="card-header">
            <h5><i class="fa-solid fa-money-bill-wave me-2 text-warning"></i>Recent Payments</h5>
            <a href="<?php echo BASE_URL; ?>/admin/payments/" class="btn-sm btn-outline-crust">View All</a>
        </div>
        <div class="card-body">
            <?php if (!$recentPays): ?>
                <div class="empty-state"><i class="fa-solid fa-money-bill"></i><h5>No payments yet</h5></div>
            <?php else: foreach ($recentPays as $p): ?>
                <div class="recent-order-item">
                    <div class="info">
                        <div class="order-no"><?php echo e($p['payment_number']); ?></div>
                        <div class="order-meta"><?php echo e($p['order_number']); ?> &middot; <?php echo PAYMENT_METHOD_LABELS[$p['method']] ?? $p['method']; ?> &middot; <?php echo fmt_datetime($p['created_at']); ?></div>
                    </div>
                    <div class="text-end">
                        <div class="fw-700" style="color:var(--crust-success)"><?php echo money($p['amount']); ?></div>
                        <span class="badge-status badge-success"><?php echo PAYMENT_STATUS_LABELS[$p['status']] ?? $p['status']; ?></span>
                    </div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

<script>
// Chart data from PHP
const dailyLabels  = <?php echo json_encode($dailyLabels); ?>;
const dailyData    = <?php echo json_encode($dailyData); ?>;
const monthlyLabels= <?php echo json_encode($monthlyLabels); ?>;
const monthlyData  = <?php echo json_encode($monthlyData); ?>;
const statusLabels = <?php echo json_encode(array_map(fn($s)=>ORDER_STATUS_LABELS[$s], ORDER_STATUSES)); ?>;
const statusData   = <?php echo json_encode(array_values($statusData)); ?>;
const topFoodLabels= <?php echo json_encode($topFoodLabels); ?>;
const topFoodData  = <?php echo json_encode($topFoodData); ?>;
const payLabels    = <?php echo json_encode($payLabels); ?>;
const payData      = <?php echo json_encode($payData); ?>;

if (typeof Chart === 'undefined') {
    document.querySelectorAll('.chart-wrapper').forEach(function (container) {
        const message = document.createElement('p');
        message.className = 'text-muted text-center';
        message.setAttribute('role', 'status');
        message.textContent = 'Charts could not be loaded. Refresh the page when the chart service is available.';
        container.replaceChildren(message);
    });
} else {
const primary = '#8c1d34', charcoal = '#242326';
Chart.defaults.font.family = 'Poppins, sans-serif';
Chart.defaults.color = '#666';

new Chart(document.getElementById('dailyChart'), {
    type: 'line',
    data: { labels: dailyLabels, datasets: [{
        label: 'Sales', data: dailyData, borderColor: primary, backgroundColor: 'rgba(140,29,52,.15)',
        fill: true, tension: .35, borderWidth: 3, pointBackgroundColor: charcoal, pointRadius: 5
    }]},
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { callback: v => 'Rs ' + v.toLocaleString() } } } }
});

new Chart(document.getElementById('statusChart'), {
    type: 'doughnut',
    data: { labels: statusLabels, datasets: [{
        data: statusData, backgroundColor: ['#adb5bd','#3490dc','#f6993f','#007bff','#17a2b8','#28a745','#e3342f']
    }]},
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } } }
});

new Chart(document.getElementById('monthlyChart'), {
    type: 'bar',
    data: { labels: monthlyLabels, datasets: [{
        label: 'Revenue', data: monthlyData, backgroundColor: charcoal, borderRadius: 6
    }]},
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { callback: v => 'Rs ' + v.toLocaleString() } } } }
});

new Chart(document.getElementById('topFoodsChart'), {
    type: 'bar',
    data: { labels: topFoodLabels.length ? topFoodLabels : ['No data'], datasets: [{
        label: 'Sold', data: topFoodData.length ? topFoodData : [0], backgroundColor: '#b54716', borderRadius: 6
    }]},
    options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
        scales: { x: { beginAtZero: true } } }
});
}
</script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
