<?php
/**
 * CRUST FOOD - Admin / Staff Login
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    redirect(BASE_URL . '/admin/dashboard/');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$username || !$password) {
        $error = 'Please enter both username and password.';
    } else {
        $stmt = db()->prepare('SELECT u.*, r.name AS role_name
                               FROM users u JOIN roles r ON r.id = u.role_id
                               WHERE u.username = ? OR u.email = ? LIMIT 1');
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            $error = 'Invalid username or password.';
        } elseif ($user['status'] !== 'active') {
            $error = 'Your account has been deactivated. Contact the administrator.';
        } else {
            // Regenerate session id to prevent fixation
            session_regenerate_id(true);
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['role_name'] = $user['role_name'];

            // Update last login
            db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
            log_activity('Login', 'auth', 'User logged in: ' . $user['username']);

            $redirect = $_GET['redirect'] ?? (BASE_URL . '/admin/dashboard/');
            redirect($redirect);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - CRUST FOOD Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>/css/style.css" rel="stylesheet">
    <style>
        body { background: var(--crust-black); font-family: var(--font); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .login-wrapper { display: grid; grid-template-columns: 1fr 1fr; max-width: 1000px; width: 100%; background: #fff; border-radius: 20px; overflow: hidden; box-shadow: 0 30px 80px rgba(0,0,0,.5); }
        .login-left { background: linear-gradient(135deg, #1a1a1a 0%, #292929 100%); color: #fff; padding: 50px 40px; display: flex; flex-direction: column; justify-content: center; position: relative; overflow: hidden; }
        .login-left:before { content: "\f805"; font-family: "Font Awesome 6 Free"; font-weight: 900; position: absolute; right: -40px; bottom: -40px; font-size: 280px; color: rgba(245,196,0,.08); }
        .login-left .brand { display: flex; align-items: center; gap: 12px; margin-bottom: 40px; }
        .login-left .brand-icon { width: 50px; height: 50px; background: var(--crust-yellow); color: var(--crust-black); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px; }
        .login-left .brand-text { font-size: 26px; font-weight: 800; }
        .login-left h2 { font-size: 28px; font-weight: 700; margin-bottom: 16px; }
        .login-left p { color: #b5b5b5; font-size: 14px; line-height: 1.7; }
        .login-left .features { list-style: none; padding: 0; margin: 30px 0 0; }
        .login-left .features li { padding: 8px 0; color: #d5d5d5; font-size: 13px; display: flex; align-items: center; gap: 10px; }
        .login-left .features i { color: var(--crust-yellow); }
        .login-right { padding: 50px 45px; display: flex; flex-direction: column; justify-content: center; }
        .login-right h3 { font-size: 24px; font-weight: 700; color: var(--crust-black); margin-bottom: 6px; }
        .login-right .sub { color: var(--crust-text-muted); font-size: 13px; margin-bottom: 30px; }
        .form-control-lg-crust { padding: 12px 16px; border-radius: 10px; border: 1px solid #e0e0e0; font-size: 14px; }
        .form-control-lg-crust:focus { border-color: var(--crust-yellow); box-shadow: 0 0 0 .2rem rgba(245,196,0,.2); }
        .input-group-crust { position: relative; }
        .input-group-crust .icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--crust-text-muted); z-index: 4; }
        .input-group-crust input { padding-left: 42px; }
        .btn-login { background: var(--crust-yellow); color: var(--crust-black); border: none; padding: 13px; border-radius: 10px; font-weight: 700; font-size: 15px; width: 100%; transition: all .2s ease; }
        .btn-login:hover { background: var(--crust-black); color: var(--crust-yellow); }
        .demo-creds { background: var(--crust-light-gray); border-radius: 10px; padding: 14px; margin-top: 20px; font-size: 12px; }
        .demo-creds strong { color: var(--crust-black); }
        @media (max-width: 768px) { .login-wrapper { grid-template-columns: 1fr; } .login-left { display: none; } }
    </style>
</head>
<body>
    <div class="login-wrapper">
        <div class="login-left">
            <div class="brand">
                <div class="brand-icon"><i class="fa-solid fa-pizza-slice"></i></div>
                <div class="brand-text">CRUST<span style="color:var(--crust-yellow)">FOOD</span></div>
            </div>
            <h2>Welcome back to the<br>CRUST FOOD Admin Panel</h2>
            <p>Manage orders, kitchen, inventory, customers, payments, employees and more - all from one professional dashboard built for modern fast-food restaurants.</p>
            <ul class="features">
                <li><i class="fa-solid fa-check-circle"></i> Real-time kitchen display system</li>
                <li><i class="fa-solid fa-check-circle"></i> Automated inventory deduction</li>
                <li><i class="fa-solid fa-check-circle"></i> Complete order & payment tracking</li>
                <li><i class="fa-solid fa-check-circle"></i> Detailed business reports</li>
            </ul>
        </div>
        <div class="login-right">
            <h3>Sign In</h3>
            <p class="sub">Enter your credentials to access the dashboard.</p>

            <?php if ($error): ?>
                <div class="alert alert-danger" style="font-size:13px;"><?php echo e($error); ?></div>
            <?php endif; ?>
            <?php if (!empty($_GET['error']) && $_GET['error'] === 'inactive'): ?>
                <div class="alert alert-warning" style="font-size:13px;">Your account is inactive.</div>
            <?php endif; ?>

            <form method="POST" data-validate>
                <?php echo csrf_field(); ?>
                <div class="mb-3">
                    <label class="form-label">Username or Email</label>
                    <div class="input-group-crust">
                        <i class="fa-solid fa-user icon"></i>
                        <input type="text" name="username" class="form-control form-control-lg-crust" placeholder="admin" data-rules="required" autofocus>
                    </div>
                    <div data-error-for="username" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <div class="input-group-crust">
                        <i class="fa-solid fa-lock icon"></i>
                        <input type="password" name="password" id="password" class="form-control form-control-lg-crust" placeholder="********" data-rules="required">
                        <button type="button" class="btn-toggle-pw" style="position:absolute;right:14px;top:50%;transform:translateY(-50%);background:none;border:none;color:#999;" onclick="var p=document.getElementById('password');p.type=p.type==='password'?'text':'password';this.querySelector('i').className=p.type==='password'?'fa-solid fa-eye':'fa-solid fa-eye-slash';"><i class="fa-solid fa-eye"></i></button>
                    </div>
                    <div data-error-for="password" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <label class="d-flex align-items-center gap-2" style="font-size:13px;">
                        <input type="checkbox" name="remember"> Remember me
                    </label>
                    <a href="<?php echo BASE_URL; ?>/auth/forgot-password.php" style="font-size:13px;color:var(--crust-black);font-weight:600;">Forgot password?</a>
                </div>
                <button type="submit" class="btn-login">Sign In <i class="fa-solid fa-arrow-right ms-1"></i></button>
            </form>

            <div class="demo-creds">
                <strong><i class="fa-solid fa-circle-info me-1"></i>Default credentials:</strong><br>
                Username: <code>admin</code> &nbsp; Password: <code>Admin@2024</code><br>
                <small class="text-muted">Run <code>auth/setup_admin.php</code> once if login fails.</small>
            </div>

            <p class="text-center mt-3" style="font-size:13px;">
                Are you a customer? <a href="<?php echo BASE_URL; ?>/customer/login.php" style="color:var(--crust-black);font-weight:600;">Customer Login</a>
            </p>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo ASSETS_URL; ?>/js/validation.js"></script>
</body>
</html>
