<?php
/**
 * CRUST FOOD - Settings management.
 * Tabbed form to update restaurant configuration stored in the
 * settings table (key/value).
 *
 * Permission: settings.manage
 */
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth_check.php';
$required = 'settings.manage';
require_once __DIR__ . '/../../includes/role_check.php';

$pdo = db();

/* ----------------------------------------------------------------
 |  Field definitions: tab => [ [key, label, type, options?], ... ]
 +----------------------------------------------------------------*/
$TABS = [
    'general' => [
        'label' => 'General',
        'icon'  => 'fa-store',
        'fields'=> [
            ['key' => 'restaurant_name',     'label' => 'Restaurant Name',     'type' => 'text'],
            ['key' => 'restaurant_tagline',  'label' => 'Tagline',             'type' => 'text'],
            ['key' => 'currency',            'label' => 'Currency Code',       'type' => 'text', 'hint' => 'e.g. PKR, USD'],
            ['key' => 'currency_symbol',     'label' => 'Currency Symbol',     'type' => 'text', 'hint' => 'e.g. Rs, $'],
            ['key' => 'footer_text',         'label' => 'Footer Text',         'type' => 'text'],
            ['key' => 'opening_time',        'label' => 'Opening Time',        'type' => 'time'],
            ['key' => 'closing_time',        'label' => 'Closing Time',        'type' => 'time'],
        ],
    ],
    'tax' => [
        'label' => 'Tax & Charges',
        'icon'  => 'fa-percent',
        'fields'=> [
            ['key' => 'tax_enabled',      'label' => 'Enable Tax',       'type' => 'toggle', 'hint' => 'Apply tax to new orders'],
            ['key' => 'tax_percent',      'label' => 'Tax Percentage',   'type' => 'number', 'step' => '0.01', 'min' => '0', 'max' => '100'],
            ['key' => 'delivery_charge',  'label' => 'Delivery Charge',  'type' => 'number', 'step' => '0.01', 'min' => '0'],
        ],
    ],
    'contact' => [
        'label' => 'Contact',
        'icon'  => 'fa-address-book',
        'fields'=> [
            ['key' => 'restaurant_phone',   'label' => 'Phone',    'type' => 'text'],
            ['key' => 'restaurant_email',   'label' => 'Email',    'type' => 'email'],
            ['key' => 'restaurant_address', 'label' => 'Address',  'type' => 'textarea'],
        ],
    ],
    'social' => [
        'label' => 'Social Media',
        'icon'  => 'fa-share-nodes',
        'fields'=> [
            ['key' => 'facebook',  'label' => 'Facebook URL',  'type' => 'url'],
            ['key' => 'instagram', 'label' => 'Instagram URL', 'type' => 'url'],
            ['key' => 'twitter',   'label' => 'Twitter / X URL','type' => 'url'],
        ],
    ],
];

/* ----------------------------------------------------------------
 |  Handle POST: one form per tab.
 +----------------------------------------------------------------*/
$activeTab = $_GET['tab'] ?? 'general';
if (!isset($TABS[$activeTab])) {
    $activeTab = 'general';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $postedTab = $_POST['tab'] ?? 'general';
    if (!isset($TABS[$postedTab])) {
        set_flash('error', 'Unknown settings tab.');
        redirect(BASE_URL . '/admin/settings/');
    }

    try {
        foreach ($TABS[$postedTab]['fields'] as $f) {
            $key = $f['key'];
            if ($f['type'] === 'toggle') {
                $val = isset($_POST[$key]) ? '1' : '0';
            } else {
                $val = trim((string)($_POST[$key] ?? ''));
                // Basic type-based validation
                if (in_array($f['type'], ['number'], true) && $val !== '') {
                    if (!is_numeric($val)) {
                        $val = '0';
                    }
                }
                if ($f['type'] === 'email' && $val !== '' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
                    set_flash('error', 'Invalid email address for ' . $f['label'] . '.');
                    redirect(BASE_URL . '/admin/settings/?tab=' . $postedTab);
                }
                if ($f['type'] === 'url' && $val !== '' && !filter_var($val, FILTER_VALIDATE_URL)) {
                    set_flash('error', 'Invalid URL for ' . $f['label'] . '.');
                    redirect(BASE_URL . '/admin/settings/?tab=' . $postedTab);
                }
            }
            set_setting($key, $val);
        }

        log_activity('Update Settings', 'settings', 'Updated "' . $TABS[$postedTab]['label'] . '" settings tab.');
        set_flash('success', ucfirst($postedTab) . ' settings saved successfully.');
    } catch (Throwable $e) {
        set_flash('error', 'Could not save settings: ' . $e->getMessage());
    }
    redirect(BASE_URL . '/admin/settings/?tab=' . $postedTab);
}

/* Read current values */
$values = [];
foreach ($TABS as $tab) {
    foreach ($tab['fields'] as $f) {
        $default = $f['key'] === 'currency'        ? DEFAULT_CURRENCY
                 : ($f['key'] === 'currency_symbol' ? DEFAULT_CURRENCY_SYMBOL
                 : null);
        $values[$f['key']] = setting($f['key'], $default);
    }
}

$page_title = 'Settings';
$active     = 'settings';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
    <div>
        <h2><i class="fa-solid fa-gear text-warning me-2"></i>Settings</h2>
        <p class="breadcrumb-mini">Configure your restaurant</p>
    </div>
</div>

<!-- Tabs -->
<div class="crust-tabs no-print mb-3">
    <?php foreach ($TABS as $key => $cfg): ?>
        <a href="?tab=<?php echo e($key); ?>" class="<?php echo $activeTab === $key ? 'active' : ''; ?>">
            <i class="fa-solid <?php echo e($cfg['icon']); ?> me-1"></i> <?php echo e($cfg['label']); ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="row">
    <div class="col-lg-9">
        <div class="crust-card">
            <div class="card-header">
                <h5><i class="fa-solid <?php echo e($TABS[$activeTab]['icon']); ?> me-2 text-warning"></i><?php echo e($TABS[$activeTab]['label']); ?> Settings</h5>
            </div>
            <div class="card-body">
                <form method="post" action="<?php echo BASE_URL; ?>/admin/settings/">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="tab" value="<?php echo e($activeTab); ?>">

                    <?php foreach ($TABS[$activeTab]['fields'] as $f):
                        $val = $values[$f['key']];
                    ?>
                        <div class="mb-3">
                            <?php if ($f['type'] === 'toggle'): ?>
                                <label class="form-label d-block"><?php echo e($f['label']); ?></label>
                                <label class="switch">
                                    <input type="checkbox" name="<?php echo e($f['key']); ?>" value="1" <?php echo $val === '1' ? 'checked' : ''; ?>>
                                    <span class="slider"></span>
                                </label>
                                <?php if (!empty($f['hint'])): ?>
                                    <span class="ms-2 fs-7 text-muted"><?php echo e($f['hint']); ?></span>
                                <?php endif; ?>
                            <?php elseif ($f['type'] === 'textarea'): ?>
                                <label class="form-label"><?php echo e($f['label']); ?></label>
                                <textarea name="<?php echo e($f['key']); ?>" class="form-control" rows="3"><?php echo e($val); ?></textarea>
                            <?php else: ?>
                                <label class="form-label"><?php echo e($f['label']); ?></label>
                                <input type="<?php echo e($f['type']); ?>"
                                       name="<?php echo e($f['key']); ?>"
                                       class="form-control"
                                       value="<?php echo e($val); ?>"
                                       <?php if (isset($f['step'])): ?> step="<?php echo e($f['step']); ?>"<?php endif; ?>
                                       <?php if (isset($f['min'])):  ?> min="<?php  echo e($f['min']);  ?>"<?php endif; ?>
                                       <?php if (isset($f['max'])):  ?> max="<?php  echo e($f['max']);  ?>"<?php endif; ?>>
                            <?php endif; ?>
                            <?php if (!empty($f['hint']) && $f['type'] !== 'toggle'): ?>
                                <small class="text-muted fs-7"><?php echo e($f['hint']); ?></small>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn-crust"><i class="fa-solid fa-save"></i> Save Settings</button>
                        <a href="<?php echo BASE_URL; ?>/admin/settings/" class="btn-outline-crust">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-3">
        <div class="crust-card">
            <div class="card-header"><h5><i class="fa-solid fa-circle-info me-2 text-warning"></i>About</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><b>App:</b><br><?php echo e(APP_NAME); ?> v<?php echo e(APP_VERSION); ?></p>
                <p class="mb-2"><b>Tagline:</b><br><?php echo e(APP_TAGLINE); ?></p>
                <p class="mb-2"><b>Timezone:</b><br>Asia/Karachi</p>
                <hr>
                <p class="mb-0"><i class="fa-solid fa-lightbulb text-warning me-2"></i>Settings are stored in the <code>settings</code> table and cached on first read.</p>
            </div>
        </div>
        <div class="crust-card mt-3">
            <div class="card-header"><h5><i class="fa-solid fa-list-check me-2 text-warning"></i>Tips</h5></div>
            <div class="card-body fs-7">
                <p class="mb-2"><i class="fa-solid fa-check text-success me-2"></i>Set <b>tax_enabled</b> off to skip tax on new orders.</p>
                <p class="mb-2"><i class="fa-solid fa-check text-success me-2"></i>Delivery charge applies to delivery orders only.</p>
                <p class="mb-0"><i class="fa-solid fa-check text-success me-2"></i>Opening / closing times are shown on the customer site.</p>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php';
