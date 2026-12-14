<?php
/**
 * CRUST FOOD - Kitchen Display System (KDS).
 * Auto-polls api/kitchen/poll.php every 10s and re-renders the board.
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'kitchen.view';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

// Initial server-side render data (same query as the API).
$orders = $pdo->query(
    "SELECT o.id, o.order_number, o.customer_name, o.order_type, o.status,
            o.created_at, o.special_instructions, o.table_id,
            t.table_number
     FROM orders o
     LEFT JOIN tables t ON t.id = o.table_id
     WHERE o.status IN ('pending','accepted','confirmed','preparing','ready','served')
     ORDER BY
        FIELD(o.status, 'served','ready','preparing','accepted','confirmed','pending'),
        o.created_at ASC"
)->fetchAll();

$initialKdsOrders = [];
foreach ($orders as $order) {
    $initialKdsOrders[] = [
        'id' => (int)$order['id'],
        'order_number' => $order['order_number'],
        'customer_name' => $order['customer_name'],
        'order_type' => $order['order_type'],
        'status' => $order['status'],
        'table_number' => $order['table_number'],
    ];
}

$ids = array_column($orders, 'id');
$itemsByOrder = [];
if ($ids) {
    $in = implode(',', array_fill(0, count($ids), '?'));
    $itemStmt = $pdo->prepare("SELECT order_id, food_name, quantity, original_quantity, cancelled_quantity, item_status, notes FROM order_items WHERE order_id IN ($in) ORDER BY id");
    $itemStmt->execute($ids);
    foreach ($itemStmt->fetchAll() as $row) {
        $itemsByOrder[(int)$row['order_id']][] = $row;
    }
}

// Counts
$pendingCount   = count_rows('orders', "status = 'pending'");
$acceptedCount  = count_rows('orders', "status IN ('accepted','confirmed')");
$confirmedCount = count_rows('orders', "status = 'confirmed'");
$preparingCount = count_rows('orders', "status = 'preparing'");
$readyCount     = count_rows('orders', "status = 'ready'");
$servedCount    = count_rows('orders', "status = 'served'");

$page_title = 'Kitchen Display';
$active     = 'kitchen';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-utensils text-warning me-2"></i>Kitchen Display System</h2>
        <p class="breadcrumb-mini">Live order board &middot; auto-refresh every 10s</p>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <span class="badge-status badge-secondary">New: <?php echo $pendingCount; ?></span>
        <span class="badge-status badge-info">Accepted: <?php echo $acceptedCount; ?></span>
        <span class="badge-status badge-info">Confirmed: <?php echo $confirmedCount; ?></span>
        <span class="badge-status badge-warning">Preparing: <?php echo $preparingCount; ?></span>
        <span class="badge-status badge-primary">Ready: <?php echo $readyCount; ?></span>
        <span class="badge-status badge-success">Served: <?php echo $servedCount; ?></span>
        <button class="btn-outline-crust" id="voiceAnnouncementBtn" type="button" aria-pressed="false">
            <i class="fa-solid fa-volume-xmark"></i> Voice: Off
        </button>
        <button class="btn-outline-crust" id="refreshBtn" type="button">
            <i class="fa-solid fa-rotate"></i> Refresh
        </button>
    </div>
</div>
<span id="voiceAnnouncementStatus" class="visually-hidden" aria-live="polite"></span>

<div id="kdsContainer" aria-live="polite" aria-busy="false">
    <?php if (!$orders): ?>
        <div class="crust-card">
            <div class="card-body">
                <div class="empty-state">
                    <i class="fa-solid fa-utensils"></i>
                    <h5>No active orders</h5>
                    <p>The kitchen is all caught up. New confirmed orders will appear here automatically.</p>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="kds-board" id="kdsBoard">
            <?php foreach ($orders as $o):
                $items = $itemsByOrder[(int)$o['id']] ?? [];
                $elapsed = max(0, time() - strtotime($o['created_at']));
                $mins = (int)floor($elapsed / 60);
                $secs = $elapsed % 60;
                $elapsedStr = $mins . 'm ' . $secs . 's';
            ?>
                <div class="kds-card status-<?php echo e($o['status']); ?>" data-order-id="<?php echo (int)$o['id']; ?>">
                    <div class="kds-head">
                        <div>
                            <div class="kds-no"><?php echo e($o['order_number']); ?></div>
                            <span class="badge-status badge-info"><?php echo e(ORDER_TYPE_LABELS[$o['order_type']] ?? $o['order_type']); ?></span>
                            <?php if (!empty($o['table_number'])): ?>
                                <span class="badge-status badge-secondary ms-1">Table <?php echo e($o['table_number']); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="text-end">
                            <div class="kds-time">
                                <i class="fa-solid fa-clock"></i> <?php echo e($elapsedStr); ?>
                            </div>
                            <span class="badge-status badge-<?php echo ORDER_STATUS_COLORS[$o['status']] ?? 'secondary'; ?>">
                                <?php echo e(order_status_label($o['status'], $o['order_type'])); ?>
                            </span>
                        </div>
                    </div>

                    <ul class="kds-items">
                        <?php foreach ($items as $it): ?>
                            <li>
                                <span><?php echo e($it['food_name']); ?>
                                    <?php if (!empty($it['notes'])): ?>
                                        <small class="text-muted d-block fs-7">↳ <?php echo e($it['notes']); ?></small>
                                    <?php endif; ?>
                                    <?php if ((int)$it['cancelled_quantity'] > 0): ?>
                                        <small class="text-danger d-block fs-7">
                                            Cancelled: <?php echo (int)$it['cancelled_quantity']; ?>
                                            · Original: <?php echo (int)$it['original_quantity']; ?>
                                        </small>
                                    <?php endif; ?>
                                </span>
                                <span class="qty <?php echo (int)$it['quantity'] === 0 ? 'text-danger' : ''; ?>">
                                    <?php echo (int)$it['quantity'] === 0 ? 'CANCELLED' : 'x' . (int)$it['quantity']; ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <?php if (!empty($o['special_instructions'])): ?>
                        <div class="kds-instructions">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <?php echo e($o['special_instructions']); ?>
                        </div>
                    <?php endif; ?>

                    <div class="kds-actions">
                        <a href="<?php echo BASE_URL; ?>/admin/kitchen/ticket.php?id=<?php echo (int)$o['id']; ?>"
                           class="btn btn-outline-dark" target="_blank" rel="noopener noreferrer">
                            <i class="fa-solid fa-print"></i> Ticket
                        </a>
                        <?php if (in_array($o['status'], ['pending','confirmed'], true)): ?>
                            <?php $nextStatus = $o['status'] === 'pending' ? 'accepted' : 'preparing'; ?>
                            <?php $actionLabel = $o['status'] === 'pending' ? 'Accept Order' : 'Start Preparing'; ?>
                            <form method="post" action="<?php echo BASE_URL; ?>/admin/orders/update_status.php">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>">
                                <input type="hidden" name="status" value="<?php echo e($nextStatus); ?>">
                                <input type="hidden" name="return" value="kitchen">
                                <button type="submit" class="btn btn-<?php echo $o['status'] === 'pending' ? 'secondary' : 'warning'; ?>">
                                    <i class="fa-solid fa-<?php echo $o['status'] === 'pending' ? 'check' : 'fire'; ?>"></i> <?php echo e($actionLabel); ?>
                                </button>
                            </form>
                        <?php elseif ($o['status'] === 'accepted'): ?>
                            <form method="post" action="<?php echo BASE_URL; ?>/admin/orders/update_status.php">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>">
                                <input type="hidden" name="status" value="preparing">
                                <input type="hidden" name="return" value="kitchen">
                                <button type="submit" class="btn btn-warning">
                                    <i class="fa-solid fa-fire"></i> Start Preparing
                                </button>
                            </form>
                        <?php elseif ($o['status'] === 'preparing'): ?>
                            <form method="post" action="<?php echo BASE_URL; ?>/admin/orders/update_status.php">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>">
                                <input type="hidden" name="status" value="ready">
                                <input type="hidden" name="return" value="kitchen">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fa-solid fa-check"></i> Mark Ready
                                </button>
                            </form>
                        <?php elseif ($o['status'] === 'ready'): ?>
                            <?php if ($o['order_type'] === 'delivery'): ?>
                                <span class="badge-status badge-primary">Ready for Delivery</span>
                            <?php elseif ($o['order_type'] === 'takeaway'): ?>
                                <form method="post" action="<?php echo BASE_URL; ?>/admin/orders/update_status.php">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>">
                                    <input type="hidden" name="status" value="completed">
                                    <input type="hidden" name="return" value="kitchen">
                                    <button type="submit" class="btn btn-success"
                                            onclick="return confirm('Complete this takeaway order?');">
                                        <i class="fa-solid fa-circle-check"></i> Complete
                                    </button>
                                </form>
                            <?php else: ?>
                                <form method="post" action="<?php echo BASE_URL; ?>/admin/orders/update_status.php">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>">
                                    <input type="hidden" name="status" value="served">
                                    <input type="hidden" name="return" value="kitchen">
                                    <button type="submit" class="btn btn-success"
                                            onclick="return confirm('Mark this order as served?');">
                                        <i class="fa-solid fa-bell-concierge"></i> Mark Served
                                    </button>
                                </form>
                            <?php endif; ?>
                        <?php elseif ($o['status'] === 'served'): ?>
                            <form method="post" action="<?php echo BASE_URL; ?>/admin/orders/update_status.php">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>">
                                <input type="hidden" name="status" value="completed">
                                <input type="hidden" name="return" value="kitchen">
                                <button type="submit" class="btn btn-success"
                                        onclick="return confirm('Complete this order?');">
                                    <i class="fa-solid fa-circle-check"></i> Complete
                                </button>
                            </form>
                        <?php endif; ?>

                        <a href="<?php echo BASE_URL; ?>/admin/orders/view.php?id=<?php echo (int)$o['id']; ?>"
                           class="btn btn-outline-secondary">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
(function() {
    const POLL_URL      = <?php echo json_encode(BASE_URL . '/api/kitchen/poll.php'); ?>;
    const container     = document.getElementById('kdsContainer');
    const refreshBtn    = document.getElementById('refreshBtn');
    const voiceAnnouncementBtn = document.getElementById('voiceAnnouncementBtn');
    const voiceAnnouncementStatus = document.getElementById('voiceAnnouncementStatus');
    let   pollTimer     = null;

    const ORDER_TYPE_LABELS = <?php echo json_encode(ORDER_TYPE_LABELS); ?>;
    const ORDER_STATUS_LABELS = <?php echo json_encode(ORDER_STATUS_LABELS); ?>;
    const ORDER_STATUS_COLORS = <?php echo json_encode(ORDER_STATUS_COLORS); ?>;
    const INITIAL_ORDERS = <?php echo json_encode($initialKdsOrders, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const STATUS_STORAGE_KEY = 'crustKdsOrderStatuses';
    const VOICE_STORAGE_KEY = 'crustKdsVoiceEnabled';
    const voiceSupported = 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window;

    function readStoredStatuses() {
        try {
            const stored = sessionStorage.getItem(STATUS_STORAGE_KEY);
            if (stored) {
                const parsed = JSON.parse(stored);
                if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
                    return new Map(Object.entries(parsed));
                }
            }
        } catch (err) {
            console.warn('Could not restore kitchen order statuses:', err);
        }
        return new Map(INITIAL_ORDERS.map(o => [String(o.id), o.status]));
    }

    function readVoiceSetting() {
        try {
            return sessionStorage.getItem(VOICE_STORAGE_KEY) === 'true';
        } catch (err) {
            console.warn('Could not restore kitchen voice setting:', err);
            return false;
        }
    }

    function storeSessionValue(key, value) {
        try {
            sessionStorage.setItem(key, value);
        } catch (err) {
            console.warn('Could not save kitchen session setting:', err);
        }
    }

    let knownOrderStatuses = readStoredStatuses();
    let voiceEnabled = voiceSupported && readVoiceSetting();

    function speak(message) {
        if (!voiceEnabled || !voiceSupported) return;
        window.speechSynthesis.speak(new SpeechSynthesisUtterance(message));
    }

    function announceNewReadyOrders(orders) {
        const currentStatuses = {};
        orders.forEach(function(order) {
            const key = String(order.id);
            if (order.status === 'pending' && knownOrderStatuses.get(key) !== 'pending') {
                const message = 'New order ' + order.order_number + ' is waiting for acceptance.';
                voiceAnnouncementStatus.textContent = message;
                speak(message);
            }
            if (order.status === 'ready' && knownOrderStatuses.get(key) !== 'ready') {
                if (order.order_type !== 'delivery') {
                    const customer = order.customer_name ? order.customer_name + ', ' : '';
                    const message = 'Order ' + order.order_number + '. ' + customer + 'your order is ready for serving.';
                    voiceAnnouncementStatus.textContent = message;
                    speak(message);
                }
            }
            currentStatuses[key] = order.status;
        });
        knownOrderStatuses = new Map(Object.entries(currentStatuses));
        storeSessionValue(STATUS_STORAGE_KEY, JSON.stringify(currentStatuses));
    }

    function updateVoiceButton() {
        voiceAnnouncementBtn.disabled = !voiceSupported;
        voiceAnnouncementBtn.setAttribute('aria-pressed', voiceEnabled ? 'true' : 'false');
        voiceAnnouncementBtn.innerHTML = voiceEnabled
            ? '<i class="fa-solid fa-volume-high"></i> Voice: On'
            : '<i class="fa-solid fa-volume-xmark"></i> Voice: Off';
        if (!voiceSupported) {
            voiceAnnouncementStatus.textContent = 'Voice announcements are not supported in this browser.';
        }
    }

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({
            '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
        })[c]);
    }

    function fmtElapsed(sec) {
        sec = Math.max(0, parseInt(sec) || 0);
        const m = Math.floor(sec / 60);
        const s = sec % 60;
        return m + 'm ' + s + 's';
    }

    function actionButtons(o) {
        const csrf = <?php echo json_encode(csrf_field()); ?>;
        const updateUrl = <?php echo json_encode(BASE_URL . '/admin/orders/update_status.php'); ?>;
        const viewUrl   = <?php echo json_encode(BASE_URL . '/admin/orders/'); ?> + 'view.php?id=' + o.id;
        const ticketUrl = <?php echo json_encode(BASE_URL . '/admin/kitchen/ticket.php'); ?> + '?id=' + o.id;

        let btn = '';
        if (o.status === 'pending') {
            btn = `<form method="post" action="${updateUrl}">
                ${csrf}
                <input type="hidden" name="order_id" value="${o.id}">
                <input type="hidden" name="status" value="accepted">
                <input type="hidden" name="return" value="kitchen">
                <button type="submit" class="btn btn-secondary"><i class="fa-solid fa-check"></i> Accept Order</button>
            </form>`;
        } else if (o.status === 'confirmed') {
            btn = `<form method="post" action="${updateUrl}">
                ${csrf}
                <input type="hidden" name="order_id" value="${o.id}">
                <input type="hidden" name="status" value="preparing">
                <input type="hidden" name="return" value="kitchen">
                <button type="submit" class="btn btn-warning"><i class="fa-solid fa-fire"></i> Start</button>
            </form>`;
        } else if (o.status === 'accepted') {
            btn = `<form method="post" action="${updateUrl}">
                ${csrf}
                <input type="hidden" name="order_id" value="${o.id}">
                <input type="hidden" name="status" value="preparing">
                <input type="hidden" name="return" value="kitchen">
                <button type="submit" class="btn btn-warning"><i class="fa-solid fa-fire"></i> Start Preparing</button>
            </form>`;
        } else if (o.status === 'preparing') {
            btn = `<form method="post" action="${updateUrl}">
                ${csrf}
                <input type="hidden" name="order_id" value="${o.id}">
                <input type="hidden" name="status" value="ready">
                <input type="hidden" name="return" value="kitchen">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Mark Ready</button>
            </form>`;
        } else if (o.status === 'ready') {
            if (o.order_type === 'delivery') {
                btn = '<span class="badge-status badge-primary">Ready for Delivery</span>';
            } else if (o.order_type === 'takeaway') {
                btn = `<form method="post" action="${updateUrl}">
                    ${csrf}
                    <input type="hidden" name="order_id" value="${o.id}">
                    <input type="hidden" name="status" value="completed">
                    <input type="hidden" name="return" value="kitchen">
                    <button type="submit" class="btn btn-success" onclick="return confirm('Complete this takeaway order?');">
                        <i class="fa-solid fa-circle-check"></i> Complete
                    </button>
                </form>`;
            } else {
                btn = `<form method="post" action="${updateUrl}">
                    ${csrf}
                    <input type="hidden" name="order_id" value="${o.id}">
                    <input type="hidden" name="status" value="served">
                    <input type="hidden" name="return" value="kitchen">
                    <button type="submit" class="btn btn-success" onclick="return confirm('Mark this order as served?');">
                        <i class="fa-solid fa-bell-concierge"></i> Mark Served
                    </button>
                </form>`;
            }
        } else if (o.status === 'served') {
            btn = `<form method="post" action="${updateUrl}">
                ${csrf}
                <input type="hidden" name="order_id" value="${o.id}">
                <input type="hidden" name="status" value="completed">
                <input type="hidden" name="return" value="kitchen">
                <button type="submit" class="btn btn-success" onclick="return confirm('Complete this order?');">
                    <i class="fa-solid fa-circle-check"></i> Complete
                </button>
            </form>`;
        }
        return `<a href="${ticketUrl}" class="btn btn-outline-dark" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-print"></i> Ticket</a>`
            + btn + `<a href="${viewUrl}" class="btn btn-outline-secondary"><i class="fa-solid fa-eye"></i></a>`;
    }

    function renderBoard(data) {
        if (!data.orders || !data.orders.length) {
            container.innerHTML = `<div class="crust-card"><div class="card-body">
                <div class="empty-state">
                    <i class="fa-solid fa-utensils"></i>
                    <h5>No active orders</h5>
                    <p>The kitchen is all caught up.</p>
                </div>
            </div></div>`;
            return;
        }
        const html = data.orders.map(o => {
            const items = (o.items || []).map(it => `
                <li>
                    <span>${esc(it.name)}
                        ${it.notes ? `<small class="text-muted d-block fs-7">↳ ${esc(it.notes)}</small>` : ''}
                        ${parseInt(it.cancelled_qty || 0) > 0
                            ? `<small class="text-danger d-block fs-7">Cancelled: ${parseInt(it.cancelled_qty)} · Original: ${parseInt(it.original_qty)}</small>`
                            : ''}
                    </span>
                    <span class="qty ${parseInt(it.qty) === 0 ? 'text-danger' : ''}">
                        ${parseInt(it.qty) === 0 ? 'CANCELLED' : 'x' + parseInt(it.qty)}
                    </span>
                </li>`).join('');

            const instr = o.instructions
                ? `<div class="kds-instructions"><i class="fa-solid fa-triangle-exclamation"></i> ${esc(o.instructions)}</div>`
                : '';

            return `<div class="kds-card status-${esc(o.status)}" data-order-id="${o.id}">
                <div class="kds-head">
                    <div>
                        <div class="kds-no">${esc(o.order_number)}</div>
                        <span class="badge-status badge-info">${esc(ORDER_TYPE_LABELS[o.order_type] || o.order_type)}</span>
                        ${o.table_number ? `<span class="badge-status badge-secondary ms-1">Table ${esc(o.table_number)}</span>` : ''}
                    </div>
                    <div class="text-end">
                        <div class="kds-time"><i class="fa-solid fa-clock"></i> ${fmtElapsed(o.elapsed_seconds)}</div>
                        <span class="badge-status badge-${ORDER_STATUS_COLORS[o.status] || 'secondary'}">
                            ${esc(o.status === 'ready' && o.order_type === 'delivery' ? 'Ready for Delivery' : (ORDER_STATUS_LABELS[o.status] || o.status))}
                        </span>
                    </div>
                </div>
                <ul class="kds-items">${items}</ul>
                ${instr}
                <div class="kds-actions">${actionButtons(o)}</div>
            </div>`;
        }).join('');

        container.innerHTML = `<div class="kds-board" id="kdsBoard">${html}</div>`;
    }

    async function poll() {
        try {
            container.setAttribute('aria-busy', 'true');
            const res = await fetch(POLL_URL, { credentials: 'same-origin' });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            if (data && data.success) {
                announceNewReadyOrders(data.orders || []);
                renderBoard(data);
            }
        } catch (err) {
            // Silent fail - keep showing the previous render.
            console.warn('KDS poll failed:', err);
        } finally {
            container.setAttribute('aria-busy', 'false');
        }
    }

    if (voiceSupported) {
        voiceAnnouncementBtn.addEventListener('click', function() {
            voiceEnabled = !voiceEnabled;
            storeSessionValue(VOICE_STORAGE_KEY, voiceEnabled ? 'true' : 'false');
            updateVoiceButton();
            if (voiceEnabled) {
                speak('Voice announcements enabled.');
            } else {
                window.speechSynthesis.cancel();
            }
        });
    }

    updateVoiceButton();
    announceNewReadyOrders(INITIAL_ORDERS);
    refreshBtn && refreshBtn.addEventListener('click', poll);

    // Kick off polling every 10 seconds.
    pollTimer = setInterval(poll, 10000);

    // Pause polling when the tab is hidden, resume when visible.
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            clearInterval(pollTimer);
            pollTimer = null;
        } else if (!pollTimer) {
            poll();
            pollTimer = setInterval(poll, 10000);
        }
    });
})();
</script>

<?php require __DIR__ . '/../../includes/footer.php';
