<?php

$adminName = trim(
    ($_SESSION['FIRSTNAME'] ?? '') . ' ' .
    ($_SESSION['LASTNAME'] ?? '')
);

if ($adminName === '') {
    $adminName = 'Administrator';
}
?>

<header class="admin-header">

    <div class="header-left">

        <button type="button"
                id="sidebarToggle"
                class="sidebar-toggle"
                aria-label="Toggle sidebar">
            <i class="fas fa-bars"></i>
        </button>

        <a class="admin-brand" href="<?= ADMIN_BASE_URL ?>dashboard.php">
            <i class="bi bi-cpu brand-icon"></i>
            <span>Lab<span class="brand-nexa">Nexa</span></span>
        </a>

        <div class="header-divider"></div>

        <div class="header-page-title">
            <h5><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></h5>
            <small>Laboratory Equipment Reservation System</small>
        </div>

    </div>

    <div class="header-right">

        <div class="admin-profile">

            <div class="admin-avatar">
                <i class="fas fa-user-shield"></i>
            </div>

            <div class="admin-details">
                <strong><?= htmlspecialchars($adminName) ?></strong>
                <small>System Administrator</small>
            </div>

        </div>

       <a href="/labnexa/system/logout.php"
           class="header-logout"
           title="Logout">
            <i class="fas fa-sign-out-alt"></i>
        </a>

    </div>

</header>