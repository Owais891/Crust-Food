<?php
/**
 * CRUST FOOD - Customer login page.
 * Split-screen themed layout, customer-themed (yellow/black).
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

/* Already logged in? Bounce to home or redirect target. */
if (is_customer_logged_in()) {
    $redirect = $_GET['redirect'] ?? (BASE_URL . '/customer/index.php');
    redirect($redirect);
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Please enter both email and password.';
    } else {
        $stmt = db()->prepare('SELECT * FROM customers WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $cust = $stmt->fetch();

        if (!$cust || !password_verify($password, $cust['password'])) {
            $error = 'Invalid email or password.';
        } elseif ($cust['status'] !== 'active') {
            $error = 'Your account has been deactivated. Please contact us.';
        } else {
            session_regenerate_id(true);
            $_SESSION['customer_id']   = $cust['id'];
            $_SESSION['customer_name'] = $cust['name'];
            log_activity('Customer Login', 'auth', 'Customer logged in: ' . $cust['email']);
            set_flash('success', 'Welcome back, ' . $cust['name'] . '!');

            $redirect = $_GET['redirect'] ?? (BASE_URL . '/customer/index.php');
            redirect($redirect);
        }
    }
}

$page_title = 'Customer Login';
require __DIR__ . '/header.php'; // for nav consistency (no flash display here is fine)
?>
<!-- Hide the default flash area since header already shows it; just style the page -->
<style>
    body { background:#f5f5f5; }
    .auth-wrap { min-height:calc(100vh - 60px); display:flex; align-items:center; justify-content:center; padding:40px 0; }
    .auth-card { display:grid; grid-template-columns:1fr 1fr; max-width:1000px; width:100%; background:#fff; border-radius:24px; overflow:hidden; box-shadow:0 30px 80px rgba(0,0,0,.18); }
    .auth-left { background:linear-gradient(135deg,#1a1a1a 0%,#292929 100%); color:#fff; padding:50px 40px; display:flex; flex-direction:column; justify-content:center; position:relative; overflow:hidden; }
    .auth-left:before { content:"\f805"; font-family:"Font Awesome 6 Free"; font-weight:900; position:absolute; right:-40px; bottom:-40px; font-size:280px; color:rgba(245,196,0,.08); }
    .auth-left .brand { display:flex; align-items:center; gap:12px; margin-bottom:36px; }
    .auth-left .brand-icon { width:50px; height:50px; background:var(--crust-primary); color:#fff; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:24px; }
    .auth-left .brand-text { font-size:24px; font-weight:800; }
    .auth-left h2 { font-size:26px; font-weight:700; margin-bottom:14px; line-height:1.3; }
    .auth-left p { color:#b5b5b5; font-size:14px; line-height:1.7; }
    .auth-left .features { list-style:none; padding:0; margin:28px 0 0; }
    .auth-left .features li { padding:8px 0; color:#d5d5d5; font-size:13px; display:flex; align-items:center; gap:10px; }
    .auth-left .features i { color:var(--crust-highlight); }
    .auth-right { padding:50px 45px; display:flex; flex-direction:column; justify-content:center; }
    .auth-right h3 { font-size:24px; font-weight:700; color:#111; margin-bottom:6px; }
    .auth-right .sub { color:#8a8a8a; font-size:13px; margin-bottom:26px; }
    .input-group-crust { position:relative; }
    .input-group-crust .icon { position:absolute; left:14px; top:50%; transform:translateY(-50%); color:#8a8a8a; z-index:4; }
    .input-group-crust input { padding-left:42px; padding-right:52px; }
    .form-control-crust { padding:12px 16px; border-radius:10px; border:1px solid #e0e0e0; font-size:14px; }
    .form-control-crust:focus { border-color:var(--crust-primary); box-shadow:0 0 0 .2rem rgba(140,29,52,.18); }
    .btn-login { background:var(--crust-primary); color:#fff; border:none; padding:13px; border-radius:10px; font-weight:700; font-size:15px; width:100%; min-height:48px; transition:all .2s ease; }
    .btn-login:hover { background:var(--crust-primary-dark); color:#fff; }
    .password-toggle { position:absolute;right:5px;top:50%;transform:translateY(-50%);width:44px;height:44px;background:transparent;border:0;border-radius:8px;color:#555; }
    .password-toggle:focus-visible { outline:3px solid var(--crust-primary);outline-offset:1px; }
    @media (max-width:768px) {
        .auth-card { grid-template-columns:1fr; }
        .auth-left { display:none; }
        .auth-right { padding:36px 24px; }
    }
</style>

<div class="auth-wrap">
    <div class="auth-card">
        <div class="auth-left">
            <div class="brand">
                <div class="brand-icon"><i class="fa-solid fa-pizza-slice" aria-hidden="true"></i></div>
                <div class="brand-text">CRUST<span style="color:var(--crust-highlight)">FOOD</span></div>
            </div>
            <h2>Welcome back to the<br>CRUST FOOD family!</h2>
            <p>Sign in to track your orders, save your favorite food, and enjoy a faster checkout experience every time you order.</p>
            <ul class="features">
                <li><i class="fa-solid fa-check-circle" aria-hidden="true"></i> Faster checkout with saved details</li>
                <li><i class="fa-solid fa-check-circle" aria-hidden="true"></i> Real-time order tracking</li>
                <li><i class="fa-solid fa-check-circle" aria-hidden="true"></i> Order history at your fingertips</li>
                <li><i class="fa-solid fa-check-circle" aria-hidden="true"></i> Exclusive deals for members</li>
            </ul>
        </div>
        <div class="auth-right">
            <h3>Customer Sign In</h3>
            <p class="sub">Enter your email and password to continue.</p>

            <?php if ($error): ?>
                <div class="alert alert-danger" role="alert" style="font-size:13px;"><?php echo e($error); ?></div>
            <?php endif; ?>

            <form method="post" action="<?php echo BASE_URL; ?>/customer/login.php<?php echo isset($_GET['redirect']) ? '?redirect='.urlencode($_GET['redirect']) : ''; ?>" data-validate>
                <?php echo csrf_field(); ?>
                <div class="mb-3">
                    <label class="form-label" for="email">Email Address <span class="required">*</span></label>
                    <div class="input-group-crust">
                        <i class="fa-solid fa-envelope icon"></i>
                        <input type="email" id="email" name="email" class="form-control form-control-crust" placeholder="you@example.com" data-rules="required|email" required autofocus value="<?php echo e($_POST['email'] ?? ''); ?>">
                    </div>
                    <div data-error-for="email" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password">Password <span class="required">*</span></label>
                    <div class="input-group-crust">
                        <i class="fa-solid fa-lock icon" aria-hidden="true"></i>
                        <input type="password" name="password" id="password" class="form-control form-control-crust" placeholder="********" data-rules="required" required>
                        <button type="button" class="password-toggle" data-toggle-password aria-controls="password" aria-label="Show password" aria-pressed="false">
                            <i class="fa-solid fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div data-error-for="password" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                </div>
                <button type="submit" class="btn-login">Sign In <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i></button>
            </form>

            <div class="text-center mt-4" style="font-size:13px;">
                New to CRUST FOOD?
                <a href="<?php echo BASE_URL; ?>/customer/register.php<?php echo isset($_GET['redirect']) ? '?redirect='.urlencode($_GET['redirect']) : ''; ?>" style="color:var(--crust-yellow-dark);font-weight:600;">Create an account</a>
            </div>
            <div class="text-center mt-2" style="font-size:12px;">
                <a href="<?php echo BASE_URL; ?>/customer/tracking.php" style="color:#999;">Track my order without logging in</a>
            </div>
            <div class="text-center mt-3" style="font-size:13px;">
                Restaurant staff?
                <a href="<?php echo BASE_URL; ?>/auth/login.php" style="color:var(--crust-yellow-dark);font-weight:600;">Admin sign in</a>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/footer.php'; ?>
