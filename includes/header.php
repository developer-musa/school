<?php
// Ensure config is loaded
if (!defined('BASE_URL')) {
    require_once __DIR__ . '/../config.php';
}

// Require authentication guard for all pages including header
require_once __DIR__ . '/../auth.php';

$pageTitle = $pageTitle ?? 'School Management System';
$activePage = $activePage ?? 'dashboard';
$bodyClass = $bodyClass ?? '';
$currentUser = get_logged_in_user();
$currentAdmin = get_logged_in_admin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base target="_self">
    <title><?= e($pageTitle); ?> - School Management System</title>
    <!-- Font Awesome Icons -->
    <link rel="stylesheet" href="<?= BASE_URL; ?>/assets/fontawesome/css/all.min.css">
    <!-- Custom Style -->
    <link rel="stylesheet" href="<?= BASE_URL; ?>/assets/css/style.css?v=<?= defined('BASE_PATH') && file_exists(BASE_PATH . '/assets/css/style.css') ? filemtime(BASE_PATH . '/assets/css/style.css') : time(); ?>">
    <script>
        window.BASE_URL = <?= json_encode(rtrim(BASE_URL, '/')); ?>;
    </script>
</head>
<body class="page-<?= e($activePage); ?><?= !empty($bodyClass) ? ' ' . e($bodyClass) : ''; ?>">
<div class="app-wrapper">
    <!-- Sidebar Navigation -->
    <?php include __DIR__ . '/sidebar.php'; ?>

    <!-- Main Content Area -->
    <div class="main-wrapper">
        <!-- Topbar Header -->
        <header class="topbar header-bar">
            <div class="topbar-left">
                <button type="button" class="sidebar-toggle header-action-btn" id="sidebarToggle" aria-label="Toggle Navigation">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <div class="topbar-title header-text-group">
                    <h1 class="header-main-title"><?= e($pageTitle); ?></h1>
                    <p class="header-sub-title"><i class="fa-solid fa-calendar-days"></i> <?= date('l, F j, Y'); ?></p>
                </div>
            </div>

            <div class="topbar-right">
                <div class="user-badge">
                    <div class="user-avatar header-icon-box">
                        <i class="fa-solid <?= $currentUser['icon'] ?? 'fa-user-shield'; ?>"></i>
                    </div>
                    <div class="user-info header-text-group">
                        <div class="user-name"><?= e($currentUser['name'] ?? 'User'); ?></div>
                        <div class="user-role"><?= e($currentUser['badge'] ?? 'Portal'); ?><?= !empty($currentUser['username']) ? ' &bull; @' . e($currentUser['username']) : ''; ?></div>
                    </div>
                </div>
                <a href="<?= BASE_URL; ?>/logout.php" class="btn btn-sm topbar-logout" title="Logout from Portal">
                    <i class="fa-solid fa-right-from-bracket"></i> <span>Logout</span>
                </a>
            </div>
        </header>

        <!-- Body Content -->
        <main class="content-body">
            <?= render_flash(); ?>
