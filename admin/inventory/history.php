<?php
/**
 * CRUST FOOD - Stock movement history for a single inventory item.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'inventory.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$item = find('inventory_items', $id);
if (!$item) {
    set_flash('error', 'Inventory item not found.');
    redirect(BASE_URL . '/admin/inventory/?tab=items');
}

$txnStmt = $pdo->prepare(
    "SELECT t.*, u.name AS user_name
     FROM inventory_transactions t
     LEFT JOIN users u ON u.id = t.created_by
     WHERE t.item_id = ?
     ORDER BY t.created_at DESC, t.id DESC"
);
$txnStmt->execute([$id]);
$transactions = $txnStmt->fetchAll();

$txnLabels = [
    'purchase'   => 'Purchase',
    'usage'      => 'Usage',
    'damage'     => 'Damage',
    'adjustment' => 'Adjustment',
];

/* Running balance (oldest → newest) */
$balanceStmt = $pdo->prepare(
    "SELECT type, quantity FROM inventory_transactions
     WHERE item_id = ?
     ORDER BY created_at ASC, id ASC"
);
$balanceStmt->execute([$id]);
$running = 0.0;
foreach ($balanceStmt->fetchAll() as $b) {
    if ($b['type'] === 'purchase') {
        $running += (float)$b['quantity'];
    } elseif ($b['type'] === 'adjustment') {
        // Adjustment qty is stored positive (abs). Sign depends on current vs previous balance — not stored.
        // We can't perfectly reverse-engineer signed adjustment from history alone; rely on item.quantity as the authoritative end value.
    } else {
        $running -= (float)$b['quantity'];
    }
}

$page_title = 'Stock History';
$active     = 'inventory';
require __DIR__ . '/../../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-clock-rotate-left me-2 text-warning"></i>Stock History</h2>
        <p class="breadcrumb-mini"><a href="<?php echo BASE_URL; ?>/admin/inventory/">Inventory</a> / History</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo BASE_URL; ?>/admin/inventory/adjust.php?id=<?php echo (int)$item['id']; ?>" class="btn-crust">
            <i class="fa-solid fa-sliders"></i> Adjust Stock
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/inventory/?tab=items" class="btn-outline-crust"><i class="fa-solid fa-arrow-left"></i> Back</a>
    </div>
</div>

<!-- Item summary -->
<div class="crust-card mb-4">
    <div class="card-body">
        <div class="row align-items-center">
            <div class="col-md-4">
                <h5 class="mb-1 fw-700"><?php echo e($item['name']); ?></h5>
                <p class="mb-0 text-muted fs-7">Unit: <?php echo e($item['unit']); ?> · ID #<?php echo (int)$item['id']; ?></p>
            </div>
            <div class="col-md-2">
                <div class="fs-7 text-muted">Current Quantity</div>
                <div class="fw-700 fs-5"><?php echo e(rtrim(rtrim(number_format((float)$item['quantity'], 3), '0'), '.')); ?> <?php echo e($item['unit']); ?></div>
            </div>
            <div class="col-md-2">
                <div class="fs-7 text-muted">Minimum Level</div>
                <div class="fw-600"><?php echo e(rtrim(rtrim(number_format((float)$item['min_quantity'], 3), '0'), '.')); ?> <?php echo e($item['unit']); ?></div>
            </div>
            <div class="col-md-2">
                <div class="fs-7 text-muted">Unit Cost</div>
                <div class="fw-600"><?php echo money($item['unit_cost']); ?></div>
            </div>
            <div class="col-md-2">
                <div class="fs-7 text-muted">Stock Value</div>
                <div class="fw-700 text-warning"><?php echo money((float)$item['quantity'] * (float)$item['unit_cost']); ?></div>
            </div>
        </div>
    </div>
</div>

<div class="crust-card">
    <div class="card-header">
        <h5><i class="fa-solid fa-list me-2 text-warning"></i>Movements (<?php echo count($transactions); ?>)</h5>
    </div>
    <div class="card-body">
        <?php if (!$transactions): ?>
            <div class="empty-state">
                <i class="fa-solid fa-clock-rotate-left"></i>
                <h5>No movements yet</h5>
                <p>This item has no recorded stock transactions.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table-crust">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Quantity</th>
                            <th>Unit Cost</th>
                            <th>Reference</th>
                            <th>Note</th>
                            <th>By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($transactions as $t):
                            $sign = ($t['type'] === 'purchase' || $t['type'] === 'adjustment') ? '+' : '-';
                        ?>
                            <tr>
                                <td><?php echo e(fmt_datetime($t['created_at'])); ?></td>
                                <td><span class="txn-<?php echo e($t['type']); ?>"><?php echo e($txnLabels[$t['type']] ?? $t['type']); ?></span></td>
                                <td class="txn-<?php echo e($t['type']); ?>"><?php echo e($sign . rtrim(rtrim(number_format((float)$t['quantity'], 3), '0'), '.')); ?> <?php echo e($item['unit']); ?></td>
                                <td><?php echo $t['unit_cost'] > 0 ? money($t['unit_cost']) : '—'; ?></td>
                                <td><?php echo e($t['reference'] ?: '—'); ?></td>
                                <td><?php echo e($t['note'] ?: '—'); ?></td>
                                <td><?php echo e($t['user_name'] ?: '—'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php';
