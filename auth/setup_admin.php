<?php
/**
 * CRUST FOOD - One-time admin password setup script.
 *
 * HOW TO USE:
 *   1. Make sure database.sql has been imported.
 *   2. Visit http://localhost/crust-food/auth/setup_admin.php in your browser.
 *   3. The script sets the admin password to  Admin@2024
 *   4. DELETE this file after running.
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$result = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'setup') {
    $password = 'Admin@2024';
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = db()->prepare("UPDATE users SET password = ?, status = 'active' WHERE username = 'admin'");
    $stmt->execute([$hash]);
    $count = $stmt->rowCount();
    $result = '<div class="alert alert-success"><strong>Done!</strong> Admin password has been set to <code>' . $password . '</code>. Rows updated: ' . $count . '.<br>Please <b>delete this file</b> now and <a href="login.php">login here</a>.</div>';
}
?>
<!DOCTYPE html>
<html><head><title>CRUST FOOD - Admin Setup</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{font-family:sans-serif;background:#f5f5f5;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;}.box{background:#fff;padding:40px;border-radius:12px;max-width:500px;box-shadow:0 4px 20px rgba(0,0,0,.1);}.brand{font-weight:800;font-size:24px;margin-bottom:20px;} .brand span{color:#F5C400;}</style>
</head><body>
<div class="box">
    <div class="brand">CRUST<span>FOOD</span></div>
    <h4>Admin Password Setup</h4>
    <p class="text-muted">This script sets the default admin password to <code>Admin@2024</code>.</p>
    <?php echo $result; ?>
    <form method="POST">
        <input type="hidden" name="action" value="setup">
        <button type="submit" class="btn btn-warning w-100" style="background:#F5C400;border:none;font-weight:600;">Set Admin Password Now</button>
    </form>
    <p class="text-danger mt-3" style="font-size:13px;"><strong>Important:</strong> Delete this file after running!</p>
</div>
</body></html>
