<?php
/**
 * CRUST FOOD - Customer registration page.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_customer_logged_in()) {
    redirect(BASE_URL . '/customer/index.php');
}

$pdo   = db();
$error = '';
$form = ['name'=>'', 'email'=>'', 'phone'=>'', 'address'=>''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    $address  = trim($_POST['address'] ?? '');

    $form = compact('name','email','phone','address');

    /* ---- Validate ---- */
    $errors = [];
    if ($name === '') $errors[] = 'Name is required.';
    if ($email === '') $errors[] = 'Email is required.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email address.';
    if ($phone === '') $errors[] = 'Phone is required.';
    if (strlen($password) < 6) $errors[] = 'Password must be at least 6 characters.';
    if ($password !== $confirm) $errors[] = 'Passwords do not match.';

    /* Check email uniqueness */
    if ($email !== '') {
        $stmt = $pdo->prepare('SELECT id FROM customers WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) $errors[] = 'This email is already registered. Try logging in.';
    }

    if ($errors) {
        $error = implode(' ', $errors);
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO customers (name, email, phone, password, address, status, created_at)
                 VALUES (?, ?, ?, ?, ?, 'active', NOW())"
            );
            $stmt->execute([$name, $email, $phone, $hash, $address !== '' ? $address : null]);
            $newId = (int)$pdo->lastInsertId();

            session_regenerate_id(true);
            $_SESSION['customer_id']   = $newId;
            $_SESSION['customer_name'] = $name;
            log_activity('Customer Register', 'auth', 'New customer registered: ' . $email);
            set_flash('success', 'Welcome to CRUST FOOD, ' . $name . '! Your account is ready.');

            $redirect = $_GET['redirect'] ?? (BASE_URL . '/customer/index.php');
            redirect($redirect);
        } catch (Throwable $ex) {
            error_log('Customer registration failed: ' . $ex->getMessage());
            $error = 'Could not create your account. Please try again.';
        }
    }
}

$page_title = 'Register';
require __DIR__ . '/header.php';
?>
<style>
    body { background:#f5f5f5; }
    .auth-wrap { min-height:calc(100vh - 60px); display:flex; align-items:center; justify-content:center; padding:40px 0; }
    .auth-card { display:grid; grid-template-columns:1fr 1.2fr; max-width:1100px; width:100%; background:#fff; border-radius:24px; overflow:hidden; box-shadow:0 30px 80px rgba(0,0,0,.18); }
    .auth-left { background:linear-gradient(135deg,#1a1a1a 0%,#292929 100%); color:#fff; padding:50px 40px; display:flex; flex-direction:column; justify-content:center; position:relative; overflow:hidden; }
    .auth-left:before { content:"\f234"; font-family:"Font Awesome 6 Free"; font-weight:900; position:absolute; right:-30px; bottom:-40px; font-size:260px; color:rgba(245,196,0,.08); }
    .auth-left .brand { display:flex; align-items:center; gap:12px; margin-bottom:36px; }
    .auth-left .brand-icon { width:50px; height:50px; background:var(--crust-primary); color:#fff; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:24px; }
    .auth-left .brand-text { font-size:24px; font-weight:800; }
    .auth-left h2 { font-size:26px; font-weight:700; margin-bottom:14px; line-height:1.3; }
    .auth-left p { color:#b5b5b5; font-size:14px; line-height:1.7; }
    .auth-left .features { list-style:none; padding:0; margin:28px 0 0; }
    .auth-left .features li { padding:8px 0; color:#d5d5d5; font-size:13px; display:flex; align-items:center; gap:10px; }
    .auth-left .features i { color:var(--crust-highlight); }
    .auth-right { padding:50px 45px; }
    .auth-right h3 { font-size:24px; font-weight:700; color:#111; margin-bottom:6px; }
    .auth-right .sub { color:#8a8a8a; font-size:13px; margin-bottom:26px; }
    .form-control-crust { padding:12px 16px; border-radius:10px; border:1px solid #e0e0e0; font-size:14px; }
    .form-control-crust:focus { border-color:var(--crust-primary); box-shadow:0 0 0 .2rem rgba(140,29,52,.18); }
    .btn-register { background:var(--crust-primary); color:#fff; border:none; padding:13px; border-radius:10px; font-weight:700; font-size:15px; width:100%; min-height:48px; transition:all .2s ease; }
    .btn-register:hover { background:var(--crust-primary-dark); color:#fff; }
    .password-field { position:relative; }
    .password-field input { padding-right:52px; }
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
            <h2>Join the<br>CRUST FOOD family</h2>
            <p>Create a free account and unlock faster checkout, order tracking, exclusive deals and more - all in one place.</p>
            <ul class="features">
                <li><i class="fa-solid fa-gift" aria-hidden="true"></i> Exclusive member-only deals</li>
                <li><i class="fa-solid fa-bolt" aria-hidden="true"></i> Express checkout</li>
                <li><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> Full order history</li>
                <li><i class="fa-solid fa-map-location-dot" aria-hidden="true"></i> Saved addresses</li>
            </ul>
        </div>
        <div class="auth-right">
            <h3>Create Account</h3>
            <p class="sub">Fill in the form below to get started.</p>

            <?php if ($error): ?>
                <div class="alert alert-danger" role="alert" style="font-size:13px;"><?php echo e($error); ?></div>
            <?php endif; ?>

            <form method="post" action="<?php echo BASE_URL; ?>/customer/register.php<?php echo isset($_GET['redirect']) ? '?redirect='.urlencode($_GET['redirect']) : ''; ?>" data-validate>
                <?php echo csrf_field(); ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="name">Full Name <span class="required">*</span></label>
                        <input type="text" id="name" name="name" class="form-control form-control-crust" data-rules="required" required value="<?php echo e($form['name']); ?>" placeholder="John Doe">
                        <div data-error-for="name" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">Email <span class="required">*</span></label>
                        <input type="email" id="email" name="email" class="form-control form-control-crust" data-rules="required|email" required value="<?php echo e($form['email']); ?>" placeholder="you@example.com">
                        <div data-error-for="email" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="phone">Phone <span class="required">*</span></label>
                        <input type="tel" id="phone" name="phone" class="form-control form-control-crust" data-rules="required|phone" required value="<?php echo e($form['phone']); ?>" placeholder="03xx-xxxxxxx">
                        <div data-error-for="phone" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="address">Address</label>
                        <input type="text" id="address" name="address" class="form-control form-control-crust" value="<?php echo e($form['address']); ?>" placeholder="House #, Street, City">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="password">Password <span class="required">*</span></label>
                        <div class="password-field">
                        <input type="password" name="password" id="password" class="form-control form-control-crust" data-rules="required|min:6" required placeholder="Min 6 characters">
                        <button type="button" class="password-toggle" data-toggle-password aria-controls="password" aria-label="Show password" aria-pressed="false"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                        </div>
                        <div data-error-for="password" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="confirm_password">Confirm Password <span class="required">*</span></label>
                        <div class="password-field">
                        <input type="password" name="confirm_password" id="confirm_password" class="form-control form-control-crust" data-rules="required|match:password" required placeholder="Re-enter password">
                        <button type="button" class="password-toggle" data-toggle-password aria-controls="confirm_password" aria-label="Show password" aria-pressed="false"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                        </div>
                        <div data-error-for="confirm_password" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                    </div>
                </div>
                <div class="mt-3">
                    <label class="d-flex align-items-center gap-2" style="font-size:13px;">
                        <input type="checkbox" required>
                        I agree to the <a href="#" style="color:var(--crust-yellow-dark);">Terms of Service</a> and <a href="#" style="color:var(--crust-yellow-dark);">Privacy Policy</a>
                    </label>
                </div>
                <button type="submit" class="btn-register mt-3">Create Account <i class="fa-solid fa-arrow-right ms-1"></i></button>
            </form>

            <div class="text-center mt-4" style="font-size:13px;">
                Already have an account?
                <a href="<?php echo BASE_URL; ?>/customer/login.php<?php echo isset($_GET['redirect']) ? '?redirect='.urlencode($_GET['redirect']) : ''; ?>" style="color:var(--crust-yellow-dark);font-weight:600;">Sign in here</a>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/footer.php'; ?>
