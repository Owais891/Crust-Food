<?php
/**
 * CRUST FOOD - Customer profile page.
 * Shows profile info, edit form (name/phone/address), password change form.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/constants.php';

if (!is_customer_logged_in()) {
    set_flash('info', 'Please log in to view your profile.');
    redirect(BASE_URL . '/customer/login.php?redirect=' . urlencode(BASE_URL . '/customer/profile.php'));
}

$pdo = db();

/* ---- Handle profile update ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'profile') {
    csrf_verify();
    $name    = trim($_POST['name'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');

    $errors = [];
    if ($name === '') $errors[] = 'Name is required.';
    if ($phone === '') $errors[] = 'Phone is required.';

    if ($errors) {
        set_flash('error', implode(' ', $errors));
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE customers SET name = ?, phone = ?, address = ? WHERE id = ?");
            $stmt->execute([$name, $phone, $address !== '' ? $address : null, $_SESSION['customer_id']]);
            $_SESSION['customer_name'] = $name;
            log_activity('Update Profile', 'customers', 'Customer updated their profile');
            set_flash('success', 'Profile updated successfully.');
        } catch (Throwable $ex) {
            set_flash('error', 'Could not update profile. Please try again.');
        }
    }
    redirect(BASE_URL . '/customer/profile.php');
}

/* ---- Handle password change ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'password') {
    csrf_verify();
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    $cust = current_customer();
    $errors = [];
    if (!$cust || !password_verify($current, $cust['password'])) {
        $errors[] = 'Current password is incorrect.';
    }
    if (strlen($new) < 6) $errors[] = 'New password must be at least 6 characters.';
    if ($new !== $confirm) $errors[] = 'New passwords do not match.';

    if ($errors) {
        set_flash('error', implode(' ', $errors));
    } else {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        try {
            $stmt = $pdo->prepare("UPDATE customers SET password = ? WHERE id = ?");
            $stmt->execute([$hash, $_SESSION['customer_id']]);
            log_activity('Change Password', 'auth', 'Customer changed their password');
            set_flash('success', 'Password changed successfully.');
        } catch (Throwable $ex) {
            set_flash('error', 'Could not change password. Please try again.');
        }
    }
    redirect(BASE_URL . '/customer/profile.php#password');
}

/* ---- Load fresh customer data + stats ---- */
$cust = current_customer();

$stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM orders WHERE customer_id = ?");
$stmt->execute([$_SESSION['customer_id']]);
$totalOrders = (int)$stmt->fetch()['c'];

$stmt = $pdo->prepare("SELECT COALESCE(SUM(total),0) AS s FROM orders WHERE customer_id = ? AND status IN ('completed','delivered')");
$stmt->execute([$_SESSION['customer_id']]);
$totalSpent = (float)$stmt->fetch()['s'];

$stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM orders WHERE customer_id = ? AND status IN ('completed','delivered')");
$stmt->execute([$_SESSION['customer_id']]);
$completedOrders = (int)$stmt->fetch()['c'];

$page_title = 'My Profile';
$active_page = 'profile';
require __DIR__ . '/header.php';
?>

<!-- Page header -->
<section style="background:linear-gradient(135deg,#111 0%,#292929 100%);color:#fff;padding:32px 0;">
    <div class="container">
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <div style="width:64px;height:64px;background:var(--crust-primary);color:#fff;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:800;" aria-hidden="true">
                <?php echo e(strtoupper(substr($cust['name'],0,1))); ?>
            </div>
            <div>
                <h1 style="font-weight:900;font-size:26px;margin:0;">Hi, <?php echo e($cust['name']); ?>!</h1>
                <p style="color:#c5c5c5;margin:4px 0 0;"><?php echo e($cust['email']); ?> &middot; Member since <?php echo fmt_date($cust['created_at']); ?></p>
            </div>
        </div>
    </div>
</section>

<section style="padding:30px 0;">
    <div class="container">
        <!-- Stats -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon bg-yellow-soft"><i class="fa-solid fa-receipt"></i></div>
                    <div class="stat-info">
                        <div class="stat-value"><?php echo $totalOrders; ?></div>
                        <div class="stat-label">Total Orders</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon bg-green-soft"><i class="fa-solid fa-circle-check"></i></div>
                    <div class="stat-info">
                        <div class="stat-value"><?php echo $completedOrders; ?></div>
                        <div class="stat-label">Completed Orders</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="stat-icon bg-dark-soft"><i class="fa-solid fa-wallet"></i></div>
                    <div class="stat-info">
                        <div class="stat-value"><?php echo money($totalSpent); ?></div>
                        <div class="stat-label">Total Spent</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <!-- Left: profile info card -->
            <div class="col-lg-4">
                <div class="crust-card">
                    <div class="card-header">
                        <h5><i class="fa-solid fa-id-card me-2" style="color:var(--crust-yellow-dark);"></i>Account Info</h5>
                    </div>
                    <div class="card-body" style="font-size:14px;">
                        <div class="mb-3">
                            <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Full Name</div>
                            <div style="font-weight:600;color:#111;"><?php echo e($cust['name']); ?></div>
                        </div>
                        <div class="mb-3">
                            <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Email</div>
                            <div style="font-weight:600;color:#111;"><?php echo e($cust['email']); ?></div>
                        </div>
                        <div class="mb-3">
                            <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Phone</div>
                            <div style="font-weight:600;color:#111;"><?php echo e($cust['phone']); ?></div>
                        </div>
                        <div class="mb-3">
                            <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Address</div>
                            <div style="font-weight:600;color:#111;"><?php echo e($cust['address'] ?: 'Not set'); ?></div>
                        </div>
                        <div class="mb-3">
                            <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Status</div>
                            <span class="badge-status badge-<?php echo $cust['status']==='active'?'success':'danger'; ?>"><?php echo e(ucfirst($cust['status'])); ?></span>
                        </div>
                        <div class="mb-3">
                            <div style="color:#999;font-size:11px;text-transform:uppercase;font-weight:600;">Member Since</div>
                            <div style="font-weight:600;color:#111;"><?php echo fmt_date($cust['created_at']); ?></div>
                        </div>
                        <hr>
                        <a href="<?php echo BASE_URL; ?>/customer/orders.php" class="btn-outline-crust w-100" style="text-align:center;padding:10px;">
                            <i class="fa-solid fa-receipt"></i> View My Orders
                        </a>
                        <a href="<?php echo BASE_URL; ?>/customer/logout.php" class="btn btn-outline-danger w-100 mt-2" style="padding:10px;">
                            <i class="fa-solid fa-right-from-bracket"></i> Logout
                        </a>
                    </div>
                </div>
            </div>

            <!-- Right: edit forms -->
            <div class="col-lg-8">
                <!-- Edit profile -->
                <div class="crust-card mb-3">
                    <div class="card-header">
                        <h5><i class="fa-solid fa-pen me-2" style="color:var(--crust-yellow-dark);"></i>Edit Profile</h5>
                    </div>
                    <div class="card-body">
                        <form method="post" action="<?php echo BASE_URL; ?>/customer/profile.php" data-validate>
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="form" value="profile">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="profile-name">Full Name <span class="required">*</span></label>
                                    <input type="text" id="profile-name" name="name" class="form-control" data-rules="required" required value="<?php echo e($cust['name']); ?>">
                                    <div data-error-for="name" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="profile-phone">Phone <span class="required">*</span></label>
                                    <input type="tel" id="profile-phone" name="phone" class="form-control" data-rules="required|phone" required value="<?php echo e($cust['phone']); ?>">
                                    <div data-error-for="phone" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="profile-address">Address</label>
                                    <textarea id="profile-address" name="address" class="form-control" rows="3" placeholder="House #, Street, Area, City"><?php echo e($cust['address']); ?></textarea>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="profile-email">Email (read-only)</label>
                                    <input type="email" id="profile-email" class="form-control" value="<?php echo e($cust['email']); ?>" disabled>
                                    <small style="color:#999;">Email cannot be changed. Contact us if you need to update it.</small>
                                </div>
                            </div>
                            <button type="submit" class="btn-crust mt-3"><i class="fa-solid fa-save"></i> Save Changes</button>
                        </form>
                    </div>
                </div>

                <!-- Change password -->
                <div class="crust-card" id="password">
                    <div class="card-header">
                        <h5><i class="fa-solid fa-key me-2" style="color:var(--crust-yellow-dark);"></i>Change Password</h5>
                    </div>
                    <div class="card-body">
                        <form method="post" action="<?php echo BASE_URL; ?>/customer/profile.php#password" data-validate>
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="form" value="password">
                            <div class="row g-3">
                                <div class="col-md-12">
                                    <label class="form-label" for="current-password">Current Password <span class="required">*</span></label>
                                    <div class="password-field">
                                    <input type="password" id="current-password" name="current_password" class="form-control" data-rules="required" required>
                                    <button type="button" class="password-toggle" data-toggle-password aria-controls="current-password" aria-label="Show password" aria-pressed="false"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                                    </div>
                                    <div data-error-for="current_password" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="new-password">New Password <span class="required">*</span></label>
                                    <div class="password-field">
                                    <input type="password" id="new-password" name="new_password" class="form-control" data-rules="required|min:6" required>
                                    <button type="button" class="password-toggle" data-toggle-password aria-controls="new-password" aria-label="Show password" aria-pressed="false"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                                    </div>
                                    <div data-error-for="new_password" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="confirm-password">Confirm New Password <span class="required">*</span></label>
                                    <div class="password-field">
                                    <input type="password" id="confirm-password" name="confirm_password" class="form-control" data-rules="required|match:new-password" required>
                                    <button type="button" class="password-toggle" data-toggle-password aria-controls="confirm-password" aria-label="Show password" aria-pressed="false"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                                    </div>
                                    <div data-error-for="confirm_password" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                                </div>
                            </div>
                            <button type="submit" class="btn-crust-dark mt-3"><i class="fa-solid fa-lock"></i> Update Password</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/footer.php'; ?>
