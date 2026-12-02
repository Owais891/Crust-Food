<?php
/**
 * CRUST FOOD - Forgot Password
 * Simple recovery: admin enters email, system generates a reset token
 * and displays a reset link (since no mail server is configured in XAMPP).
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$step = 'request';  // request | reset | done
$token = $_GET['token'] ?? '';
$email = '';
$resetEmail = '';

if ($token) {
    $stmt = db()->prepare("SELECT id, name FROM users WHERE reset_token = ? AND (reset_expires IS NULL OR reset_expires > NOW()) LIMIT 1");
    $stmt->execute([$token]);
    $u = $stmt->fetch();
    if (!$u) {
        $step = 'invalid';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_verify();
        $new = $_POST['password'] ?? '';
        $confirm = $_POST['confirm'] ?? '';
        if (strlen($new) < 6) {
            $error = 'Password must be at least 6 characters.';
        } elseif ($new !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            db()->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?")
                ->execute([$hash, $u['id']]);
            $step = 'done';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = trim($_POST['email'] ?? '');
    $stmt = db()->prepare("SELECT id, name FROM users WHERE email = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$email]);
    $u = $stmt->fetch();
    if (!$u) {
        $error = 'No active account found with that email.';
    } else {
        $token = bin2hex(random_bytes(24));
        $expires = date('Y-m-d H:i:s', time() + 3600);
        db()->prepare("UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?")
            ->execute([$token, $expires, $u['id']]);
        $resetEmail = $email;
        $resetLink = BASE_URL . '/auth/forgot-password.php?token=' . $token;
        $step = 'sent';
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Forgot Password - CRUST FOOD</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
<link href="<?php echo ASSETS_URL; ?>/css/style.css" rel="stylesheet">
<style>
body{background:#111;font-family:'Poppins',sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;}
.fpw-box{background:#fff;border-radius:16px;max-width:440px;width:100%;padding:40px;box-shadow:0 20px 60px rgba(0,0,0,.4);}
.fpw-box .brand{font-weight:800;font-size:24px;margin-bottom:6px;}
.fpw-box .brand span{color:var(--crust-yellow);}
.fpw-box .icon-circle{width:60px;height:60px;background:rgba(245,196,0,.15);border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;}
.fpw-box .icon-circle i{font-size:24px;color:var(--crust-yellow-dark);}
.btn-crust-w{background:var(--crust-yellow);color:var(--crust-black);border:none;padding:12px;border-radius:10px;font-weight:700;width:100%;}
.btn-crust-w:hover{background:var(--crust-black);color:var(--crust-yellow);}
</style>
</head><body>
<div class="fpw-box">
    <div class="brand text-center">CRUST<span>FOOD</span></div>
    <?php if ($step === 'sent'): ?>
        <div class="icon-circle"><i class="fa-solid fa-envelope"></i></div>
        <h5 class="text-center">Reset Link Generated</h5>
        <p class="text-muted text-center" style="font-size:13px;">A reset link was generated for <strong><?php echo e($resetEmail); ?></strong>.<br>
        Since no mail server is configured on XAMPP, use the link below:</p>
        <div class="alert alert-light" style="font-size:12px;word-break:break-all;">
            <a href="<?php echo e($resetLink); ?>"><?php echo e($resetLink); ?></a>
        </div>
        <a href="<?php echo e($resetLink); ?>" class="btn btn-crust-w">Continue to Reset</a>
    <?php elseif ($step === 'invalid'): ?>
        <div class="icon-circle"><i class="fa-solid fa-triangle-exclamation" style="color:#e3342f;"></i></div>
        <h5 class="text-center">Invalid or Expired Link</h5>
        <p class="text-muted text-center" style="font-size:13px;">This reset link is invalid or has expired.</p>
        <a href="forgot-password.php" class="btn btn-crust-w">Request New Link</a>
    <?php elseif ($step === 'done'): ?>
        <div class="icon-circle"><i class="fa-solid fa-check" style="color:#1f9d55;"></i></div>
        <h5 class="text-center">Password Updated</h5>
        <p class="text-muted text-center" style="font-size:13px;">Your password has been changed successfully.</p>
        <a href="login.php" class="btn btn-crust-w">Back to Login</a>
    <?php elseif ($token): ?>
        <div class="icon-circle"><i class="fa-solid fa-key"></i></div>
        <h5 class="text-center">Set New Password</h5>
        <?php if (!empty($error)): ?><div class="alert alert-danger" style="font-size:13px;"><?php echo e($error); ?></div><?php endif; ?>
        <form method="POST" data-validate>
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label class="form-label">New Password</label>
                <input type="password" name="password" class="form-control" data-rules="required|min:6" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Confirm Password</label>
                <input type="password" name="confirm" class="form-control" data-rules="required" required>
            </div>
            <button type="submit" class="btn btn-crust-w">Update Password</button>
        </form>
    <?php else: ?>
        <div class="icon-circle"><i class="fa-solid fa-lock"></i></div>
        <h5 class="text-center">Forgot Password?</h5>
        <p class="text-muted text-center" style="font-size:13px;">Enter your account email to generate a reset link.</p>
        <?php if (!empty($error)): ?><div class="alert alert-danger" style="font-size:13px;"><?php echo e($error); ?></div><?php endif; ?>
        <form method="POST" data-validate>
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label class="form-label">Email Address</label>
                <input type="email" name="email" class="form-control" value="<?php echo e($email); ?>" data-rules="required|email" required>
            </div>
            <button type="submit" class="btn btn-crust-w">Generate Reset Link</button>
        </form>
    <?php endif; ?>
    <p class="text-center mt-3"><a href="login.php" style="font-size:13px;color:#111;"><i class="fa-solid fa-arrow-left me-1"></i>Back to Login</a></p>
</div>
<script src="<?php echo ASSETS_URL; ?>/js/validation.js"></script>
</body></html>
