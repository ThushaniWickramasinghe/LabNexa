<?php
$currentPage = $activePage ?? 'dashboard';

function menuActive($page, $currentPage) {
    return $page === $currentPage ? 'active' : '';
}
?>

<aside class="admin-sidebar" id="adminSidebar">

    <nav class="sidebar-menu">

        <div class="sidebar-heading">MAIN MENU</div>
        <a href="/labnexa/system/dashboard.php"

           class="sidebar-link <?= menuActive('dashboard', $currentPage) ?>">
            <i class="fas fa-chart-pie"></i>
            <span>Dashboard</span>
        </a>


        <div class="sidebar-heading">USER MANAGEMENT</div>      
        <a href="/labnexa/system/user/manage.php"
           class="sidebar-link <?= menuActive('users', $currentPage) ?>">
            <i class="fas fa-users"></i>
            <span>Manage Users</span>
        </a>


        <div class="sidebar-heading">EQUIPMENT MANAGEMENT</div>

        <a href="/labnexa/system/equipment/manage.php"
           class="sidebar-link <?= menuActive('equipment', $currentPage) ?>">
            <i class="fas fa-microscope"></i>
            <span>Manage Equipment</span>

        </a>


        <a href="/labnexa/system/category/manage.php"
           class="sidebar-link <?= menuActive('category', $currentPage) ?>">
            <i class="fas fa-solid fa-layer-group "></i>
            <span>Manage Equipment Category</span>

        </a>


        <div class="sidebar-heading">RESERVATION MANAGEMENT</div>

        <a href="/labnexa/system/reservation/manage.php"
           class="sidebar-link <?= menuActive('reservation', $currentPage) ?>">
            <i class="fas fa-calendar-alt"></i>
            <span>Manage Reservation </span>
        </a>

        <a href="/labnexa/system/operatingcalendar/manage.php"
           class="sidebar-link <?= menuActive('operatingcalendar', $currentPage) ?>">
            <i class="fas fa-calendar-day"></i>
            <span>Lab Operating Calendar</span>
        </a>

        <div class="sidebar-heading">BOOKING MANAGEMENT</div>

        <a href="/labnexa/system/booking/manage.php"
           class="sidebar-link <?= menuActive('booking', $currentPage) ?>">
            <i class="fas fa-calendar-alt"></i>
            <span>Manage Bookings </span>
        </a>

        <div class="sidebar-heading">FINE MANAGEMENT</div>

        <a href="/labnexa/system/fine/manage.php"
           class="sidebar-link <?= menuActive('fine-management', $currentPage) ?>">
            <i class="fas fa-calendar-alt"></i>
            <span>Manage Fines </span>
        </a>

        <div class="sidebar-heading">REPORT MANAGEMENT</div>

        <a href="/labnexa/system/report/manage.php"
           class="sidebar-link <?= menuActive('reports', $currentPage) ?>">
            <i class="fas fa-chart-bar"></i>
            <span>Generate Reports</span>
        </a>


        <div class="sidebar-heading">MAINTENANCE</div>

        <a href="/labnexa/system/maintenance/manage.php"
           class="sidebar-link <?= menuActive('maintenance', $currentPage) ?>">
            <i class="fas fa-tools"></i>
            <span>Equipment Maintenance</span>
        </a>

        <a href="/labnexa/system/maintaintype/manage.php"
           class="sidebar-link <?= menuActive('maintaintype', $currentPage) ?>">
            <i class="fas fa-tools"></i>
            <span>Maintenance Type</span>
        </a>


        <div class="sidebar-heading">RULES AND GUIDELINES</div>

        <a href="/labnexa/system/guidelines/manage.php"
           class="sidebar-link <?= menuActive('guidelines', $currentPage) ?>">
            <i class="fas fa-tools"></i>
            <span>Guideline Management</span>
        </a>
        <a href="/labnexa/system/guidecategory/manage.php"
           class="sidebar-link <?= menuActive('guidecategory', $currentPage) ?>">
            <i class="fas fa-tools"></i>
            <span>Guideline Category Management</span>
        </a>


    </nav>

</aside>