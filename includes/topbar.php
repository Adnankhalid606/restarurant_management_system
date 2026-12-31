<?php

require_once __DIR__ . '/helpers.php';
start_secure_session();

$role = $_SESSION["role"] ?? "staff";
$user_name = $_SESSION["user_name"] ?? "Staff";

if (!isset($base_path)) {
    $base_path = file_exists('./config/database.php') ? './' : '../';
}

$page_title = $page_title ?? 'Dashboard';

$role_badge_class = 'bg-secondary-subtle text-secondary';
if ($role === 'admin') {
    $role_badge_class = 'bg-danger-subtle text-danger border-danger-subtle';
} elseif ($role === 'waiter') {
    $role_badge_class = 'bg-primary-subtle text-primary border-primary-subtle';
} elseif ($role === 'kitchen') {
    $role_badge_class = 'bg-warning-subtle text-warning-emphasis border-warning-subtle';
}
?>

<header class="app-topbar">
    <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" type="button" aria-label="Toggle Sidebar">
            <i class="bi bi-list fs-5"></i>
        </button>
        <button class="topbar-collapse-btn d-none d-lg-inline-flex" id="sidebarCollapseBtn" type="button" aria-label="Collapse navigation rail" aria-expanded="true" title="Toggle compact sidebar">
            <i class="bi bi-layout-sidebar-inset"></i>
        </button>

        <div>
            <h1 class="topbar-title">
                <?php echo htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8'); ?>
            </h1>
            <?php if (!empty($page_subtitle)) { ?>
                <div class="topbar-breadcrumb">
                    <?php echo htmlspecialchars($page_subtitle, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php } ?>
        </div>
    </div>

    <div class="topbar-right">
        <!-- Appearance Settings -->
        <button class="appearance-btn" type="button" data-bs-toggle="offcanvas" data-bs-target="#appearancePanel" aria-controls="appearancePanel" aria-label="Open appearance settings" title="Appearance settings">
            <i class="bi bi-gear-fill" aria-hidden="true"></i>
        </button>

        <!-- Theme Toggle Switch (Single accessible pill control) -->
        <button class="theme-toggle-btn" 
                id="themeToggleBtn" 
                type="button" 
                role="switch" 
                aria-checked="false" 
                aria-label="Switch to dark mode" 
                title="Switch to dark mode">
            <span class="theme-toggle-track">
                <span class="theme-toggle-thumb">
                    <i class="bi bi-sun-fill theme-icon-sun"></i>
                    <i class="bi bi-moon-stars-fill theme-icon-moon"></i>
                </span>
            </span>
        </button>

        <!-- Live Shift Date Pill -->
        <span class="rb-pill d-none d-md-inline-flex">
            <i class="bi bi-calendar3"></i>
            <span><?php echo formatDate('now'); ?></span>
        </span>

        <!-- Staff Identity & Role -->
        <div class="d-flex align-items-center gap-2">
            <span class="fw-semibold rb-text-primary d-none d-sm-inline">
                <?php echo htmlspecialchars($user_name, ENT_QUOTES, 'UTF-8'); ?>
            </span>
            <span class="badge border <?php echo $role_badge_class; ?> text-capitalize px-2 py-1">
                <?php echo htmlspecialchars($role, ENT_QUOTES, 'UTF-8'); ?>
            </span>
        </div>
    </div>
</header>
