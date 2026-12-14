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
    if (!csrf_token_is_valid($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        unset($_SESSION['csrf_token']);
        redirect(BASE_URL . '/auth/login.php?error=session_expired');
    }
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

            $redirect = safe_local_redirect_url(
                $_GET['redirect'] ?? '',
                BASE_URL . '/admin/dashboard/'
            );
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
    <link href="<?php echo ASSETS_URL; ?>/css/style.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/style.css'); ?>" rel="stylesheet">
</head>
<body class="admin-login-page">
    <div class="login-wrapper">
        <div class="login-left">
            <div class="brand">
                <img class="brand-logo" src="<?php echo ASSETS_URL; ?>/images/logo/crust-house-logo.png" alt="Crust House">
                <div class="brand-text">CRUST<span style="color:var(--crust-highlight)">FOOD</span></div>
            </div>
            <h2>Welcome back to the<br>CRUST FOOD Admin Panel</h2>
            <p>Manage orders, kitchen, inventory, customers, payments, employees and more - all from one professional dashboard built for modern fast-food restaurants.</p>
            <ul class="features">
                <li><i class="fa-solid fa-check-circle" aria-hidden="true"></i> Real-time kitchen display system</li>
                <li><i class="fa-solid fa-check-circle" aria-hidden="true"></i> Automated inventory deduction</li>
                <li><i class="fa-solid fa-check-circle" aria-hidden="true"></i> Complete order & payment tracking</li>
                <li><i class="fa-solid fa-check-circle" aria-hidden="true"></i> Detailed business reports</li>
            </ul>
        </div>
        <div class="login-right">
            <h3>Sign In</h3>
            <p class="sub">Enter your credentials to access the dashboard.</p>

            <?php if ($error): ?>
                <div class="alert alert-danger" role="alert" style="font-size:13px;"><?php echo e($error); ?></div>
            <?php endif; ?>
            <?php if (!empty($_GET['error']) && $_GET['error'] === 'inactive'): ?>
                <div class="alert alert-warning" role="alert" style="font-size:13px;">Your account is inactive.</div>
            <?php endif; ?>
            <?php if (!empty($_GET['error']) && $_GET['error'] === 'session_expired'): ?>
                <div class="alert alert-warning" role="alert" style="font-size:13px;">Your session expired. Please enter your credentials again.</div>
            <?php endif; ?>

            <form method="POST" data-validate>
                <?php echo csrf_field(); ?>
                <div class="mb-3">
                    <label class="form-label" for="username">Username or Email <span class="required">*</span></label>
                    <div class="input-group-crust">
                        <i class="fa-solid fa-user icon"></i>
                        <input type="text" id="username" name="username" class="form-control form-control-lg-crust" placeholder="Username or email" data-rules="required" required autofocus>
                    </div>
                    <div data-error-for="username" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password">Password <span class="required">*</span></label>
                    <div class="input-group-crust">
                        <i class="fa-solid fa-lock icon" aria-hidden="true"></i>
                        <input type="password" name="password" id="password" class="form-control form-control-lg-crust" placeholder="********" data-rules="required" required>
                        <button type="button" class="password-toggle" data-toggle-password aria-controls="password" aria-label="Show password" aria-pressed="false"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                    </div>
                    <div data-error-for="password" class="text-danger mt-1" style="font-size:12px;display:none;"></div>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <label class="d-flex align-items-center gap-2" style="font-size:13px;">
                        <input type="checkbox" name="remember"> Remember me
                    </label>
                    <a href="<?php echo BASE_URL; ?>/auth/forgot-password.php" style="font-size:13px;color:var(--crust-black);font-weight:600;">Forgot password?</a>
                </div>
                <button type="submit" class="btn-login" id="loginSubmit">
                    <span id="loginSubmitLabel">Sign In</span>
                    <i class="fa-solid fa-arrow-right ms-1" aria-hidden="true"></i>
                </button>
            </form>

        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo ASSETS_URL; ?>/js/main.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/main.js'); ?>"></script>
    <script src="<?php echo ASSETS_URL; ?>/js/validation.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/validation.js'); ?>"></script>
    <script>
    window.addEventListener('pageshow', function () {
        const button = document.getElementById('loginSubmit');
        const label = document.getElementById('loginSubmitLabel');
        if (button) {
            button.disabled = false;
            button.removeAttribute('aria-busy');
        }
        if (label) label.textContent = 'Sign In';
    });
    </script>
</body>
</html>
