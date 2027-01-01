
<?php
$currentPage = basename($_SERVER['PHP_SELF']);
?>

<div class="dashboard-layout">

    <!-- Sidebar -->
    <aside class="dashboard-sidebar">

        <div class="sidebar-heading">
            USER PORTAL
        </div>

        <!-- Dashboard -->
        <a href="user_dashboard.php"
           class="sidebar-link <?= $currentPage == 'user_dashboard.php' ? 'active' : ''; ?>">
            <i class="bi bi-grid"></i>
            <span>Dashboard Overview</span>
        </a>

        <!-- Browse Equipment -->
        <a href="browse_equipment.php"
           class="sidebar-link <?= $currentPage == 'browse_equipment.php' ? 'active' : ''; ?>">
            <i class="bi bi-search"></i>
            <span>Browse Equipment</span>
        </a>

        <!-- My Reservations -->
        <a href="my_reservations.php"
           class="sidebar-link <?= $currentPage == 'my_reservations.php' ? 'active' : ''; ?>">
            <i class="bi bi-calendar-check"></i>
            <span>My Reservations</span>
        </a>

        <!-- Usage Schedule -->
        <a href="reservation_calendar.php"
           class="sidebar-link <?= $currentPage == 'reservation_calendar.php' ? 'active' : ''; ?>">
            <i class="bi bi-calendar3"></i>
            <span>Usage Schedule</span>
        </a>

        <!-- Returns and Overdue -->
        <a href="returns.php"
           class="sidebar-link <?= $currentPage == 'returns.php' ? 'active' : ''; ?>">
            <i class="bi bi-arrow-return-left"></i>
            <span>Returns & Overdue</span>
        </a>

        <!-- Fine Management -->
        <a href="fine_management.php"
           class="sidebar-link <?= $currentPage == 'fine_management.php' ? 'active' : ''; ?>">
            <i class="bi bi-cash-coin"></i>
            <span>Fine Management</span>
        </a>

        <!-- Reports -->
        <a href="reports.php"
           class="sidebar-link <?= $currentPage == 'reports.php' ? 'active' : ''; ?>">
            <i class="bi bi-file-earmark-bar-graph"></i>
            <span>Reports</span>
        </a>

        <!-- Guidelines -->
        <a href="guidelines.php"
           class="sidebar-link <?= $currentPage == 'guidelines.php' ? 'active' : ''; ?>">
            <i class="bi bi-info-circle"></i>
            <span>Rules & Guidelines</span>
        </a>

        <!-- Quick Notice -->
        <div class="sidebar-notice">
            <i class="bi bi-lightbulb"></i>

            <h6>Quick Lab Notice</h6>

            <p>
                Please return all equipment on or before the
                agreed return date.
            </p>
        </div>

    </aside>

    <!-- Main Page Content -->
    <main class="dashboard-content">
