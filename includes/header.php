<?php
/**
 * Admin layout header.
 * Expects: $page_title, $active (sidebar key)
 */
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth_check.php';

$page_title = $page_title ?? 'Dashboard';
$active     = $active ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($page_title); ?> - CRUST FOOD Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>/css/style.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/style.css'); ?>" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>/css/dashboard.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/dashboard.css'); ?>" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>/css/admin.css" rel="stylesheet">
    <link href="<?php echo ASSETS_URL; ?>/css/responsive.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/responsive.css'); ?>" rel="stylesheet">
</head>
<body class="admin-body<?php echo !empty($pos_fullscreen) ? ' pos-fullscreen' : ''; ?>">
<a class="skip-link" href="#admin-main">Skip to main content</a>
<div class="admin-wrapper">
    <?php if (empty($hide_admin_sidebar)): ?>
        <?php require __DIR__ . '/sidebar.php'; ?>
    <?php endif; ?>
    <div class="admin-content" id="adminContent">
        <?php require __DIR__ . '/navbar.php'; ?>
        <main class="admin-main" id="admin-main" tabindex="-1">
            <div aria-live="polite" aria-atomic="true">
            <?php foreach (get_flash() as $f): ?>
                <div class="alert alert-<?php echo $f['type'] === 'error' ? 'danger' : $f['type']; ?> alert-dismissible fade show" role="alert">
                    <?php echo e($f['message']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endforeach; ?>
            </div>
