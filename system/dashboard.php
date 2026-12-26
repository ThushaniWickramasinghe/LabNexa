
<?php

require_once __DIR__ . '/init.php';

$pageTitle = 'Dashboard';
$activePage = 'dashboard';

$totalUsers = 0;
$totalEquipment = 0;
$pendingReservations = 0;
$approvedReservations = 0;


/* =====================================================
   DASHBOARD STATISTICS
===================================================== */

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE LOWER(UserType) != 'admin'
");

if ($result) {
    $totalUsers = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM equipment
");

if ($result) {
    $totalEquipment = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM reservations
    WHERE Status = 'Pending'
");

if ($result) {
    $pendingReservations = (int)$result->fetch_assoc()['total'];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM reservations
    WHERE Status = 'Approved'
");

if ($result) {
    $approvedReservations = (int)$result->fetch_assoc()['total'];
}


/* =====================================================
   RECENT RESERVATIONS
===================================================== */

$recentReservations = $conn->query("
    SELECT
        r.ReservationId,
        r.UserId,
        r.EquipmentId,
        r.StartDate,
        r.EndDate,
        r.Status,
        r.RequestedAt,
        e.EquipmentName,
        u.FirstName,
        u.LastName
    FROM reservations r
    LEFT JOIN equipment e ON r.EquipmentId = e.EquipmentId
    LEFT JOIN users u ON r.UserId = u.UserId
    ORDER BY r.RequestedAt DESC
    LIMIT 6
");


ob_start();
?>

<style>

/* =====================================================
   DASHBOARD HEADING
===================================================== */

.dashboard-heading {
    margin-bottom: 24px;
}

.dashboard-heading h4 {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.dashboard-heading p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}


/* =====================================================
   STATISTIC CARDS
===================================================== */

.dashboard-stat-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 21px;
    height: 100%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.dashboard-stat-card h3 {
    color: #102a43;
    font-size: 27px;
    font-weight: 700;
    margin-bottom: 4px;
}

.dashboard-stat-card p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.dashboard-stat-icon {
    height: 48px;
    width: 48px;
    flex: 0 0 48px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.stat-users .dashboard-stat-icon {
    background: #eaf2ff;
    color: #1769aa;
}

.stat-equipment .dashboard-stat-icon {
    background: #e7f7ef;
    color: #15966b;
}

.stat-pending .dashboard-stat-icon {
    background: #fff2e6;
    color: #d9822b;
}

.stat-approved .dashboard-stat-icon {
    background: #e8f2ff;
    color: #2675c7;
}


/* =====================================================
   DASHBOARD PANELS
===================================================== */

.dashboard-panel {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;
    height: 100%;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.dashboard-panel-title {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 5px;
}

.dashboard-panel-description {
    color: #8798a9;
    font-size: 11px;
    margin-bottom: 18px;
}


/* =====================================================
   RESERVATION TABLE
===================================================== */

.dashboard-table {
    margin-top: 10px;
    min-width: 650px;
}

.dashboard-table thead th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    padding: 14px 12px;
    white-space: nowrap;
    border-bottom: 1px solid #e9eff5;
}

.dashboard-table tbody td {
    padding: 13px 12px;
    vertical-align: middle;
    font-size: 12px;
    color: #294766;
    border-bottom-color: #edf1f5;
}

.dashboard-table tbody tr:last-child td {
    border-bottom: none;
}

.dashboard-table tbody tr:hover {
    background: #f9fbfd;
}

.dashboard-reservation-id {
    color: #1769aa;
    font-weight: 600;
}

.dashboard-user-name {
    color: #102a43;
    font-weight: 600;
}

.dashboard-equipment-name {
    color: #294766;
    font-weight: 500;
}

.dashboard-period {
    color: #52677d;
    font-size: 11px;
    line-height: 1.7;
}


/* =====================================================
   RESERVATION STATUS
===================================================== */

.dashboard-status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.status-pending {
    color: #b77908;
    background: #fff4df;
}

.status-approved {
    color: #168052;
    background: #e4f5ed;
}

.status-rejected {
    color: #dc3545;
    background: #fdebec;
}

.status-other {
    color: #52677d;
    background: #edf1f5;
}


/* =====================================================
   VIEW ALL BUTTON
===================================================== */

.dashboard-view-btn {
    min-height: 36px;
    padding: 8px 15px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
    color: #245f87;
    border-color: #245f87;
}

.dashboard-view-btn:hover {
    background: #245f87;
    border-color: #245f87;
    color: #fff;
}


/* =====================================================
   QUICK ACTIONS
===================================================== */

.dashboard-quick-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px;
    border: 1px solid #e9eff5;
    border-radius: 9px;
    color: #294766;
    text-decoration: none;
    font-size: 12px;
    font-weight: 500;
    margin-bottom: 10px;
    transition: all .2s ease;
}

.dashboard-quick-link:last-child {
    margin-bottom: 0;
}

.dashboard-quick-link:hover {
    background: #f5f8fc;
    border-color: #dce6f0;
    color: #1769aa;
}

.dashboard-quick-icon {
    width: 35px;
    height: 35px;
    flex: 0 0 35px;
    border-radius: 8px;
    background: #eaf2f9;
    color: #1769aa;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
}

.dashboard-quick-text {
    flex-grow: 1;
}

.dashboard-quick-arrow {
    color: #9aabba;
    font-size: 11px;
}


/* =====================================================
   RESPONSIVE DESIGN
===================================================== */

@media (max-width: 768px) {

    .dashboard-heading h4 {
        font-size: 20px;
    }

    .dashboard-panel {
        padding: 15px;
    }

    .dashboard-stat-card {
        padding: 18px;
    }

    .dashboard-stat-card h3 {
        font-size: 24px;
    }

}

</style>


<!-- =====================================================
     DASHBOARD HEADING
===================================================== -->

<div class="dashboard-heading">

    <h4>Welcome to LabNexa Admin Panel</h4>

    <p>
        Manage laboratory resources and reservations from one place.
    </p>

</div>


<!-- =====================================================
     DASHBOARD STATISTICS
===================================================== -->

<div class="row g-3 mb-4">

    <!-- REGISTERED USERS -->

    <div class="col-12 col-sm-6 col-xl-3">

        <div class="dashboard-stat-card stat-users">

            <div>
                <h3><?= number_format($totalUsers) ?></h3>
                <p>Registered Users</p>
            </div>

            <div class="dashboard-stat-icon">
                <i class="fas fa-users"></i>
            </div>

        </div>

    </div>


    <!-- TOTAL EQUIPMENT -->

    <div class="col-12 col-sm-6 col-xl-3">

        <div class="dashboard-stat-card stat-equipment">

            <div>
                <h3><?= number_format($totalEquipment) ?></h3>
                <p>Total Equipment</p>
            </div>

            <div class="dashboard-stat-icon">
                <i class="fas fa-microscope"></i>
            </div>

        </div>

    </div>


    <!-- PENDING RESERVATIONS -->

    <div class="col-12 col-sm-6 col-xl-3">

        <div class="dashboard-stat-card stat-pending">

            <div>
                <h3><?= number_format($pendingReservations) ?></h3>
                <p>Pending Reservations</p>
            </div>

            <div class="dashboard-stat-icon">
                <i class="fas fa-clock"></i>
            </div>

        </div>

    </div>


    <!-- APPROVED RESERVATIONS -->

    <div class="col-12 col-sm-6 col-xl-3">

        <div class="dashboard-stat-card stat-approved">

            <div>
                <h3><?= number_format($approvedReservations) ?></h3>
                <p>Approved Reservations</p>
            </div>

            <div class="dashboard-stat-icon">
                <i class="fas fa-calendar-check"></i>
            </div>

        </div>

    </div>

</div>


<!-- =====================================================
     RECENT RESERVATIONS AND QUICK ACTIONS
===================================================== -->

<div class="row g-3">


    <!-- RECENT RESERVATIONS -->

    <div class="col-12 col-xl-8">

        <div class="dashboard-panel">

            <h5 class="dashboard-panel-title">
                Recent Reservation Requests
            </h5>

            <p class="dashboard-panel-description">
                Latest equipment reservation requests submitted by users.
            </p>


            <div class="table-responsive">

                <table class="table table-hover dashboard-table mb-0">

                    <thead>

                        <tr>
                            <th>RESERVATION ID</th>
                            <th>USER</th>
                            <th>EQUIPMENT</th>
                            <th>PERIOD</th>
                            <th>STATUS</th>
                        </tr>

                    </thead>


                    <tbody>

                    <?php if ($recentReservations && $recentReservations->num_rows > 0): ?>

                        <?php while ($row = $recentReservations->fetch_assoc()): ?>

                            <?php

                            $status = $row['Status'] ?? '';
                            $statusClass = 'status-other';

                            if ($status === 'Pending') {
                                $statusClass = 'status-pending';
                            } elseif ($status === 'Approved') {
                                $statusClass = 'status-approved';
                            } elseif ($status === 'Rejected') {
                                $statusClass = 'status-rejected';
                            }

                            $fullName = trim(
                                ($row['FirstName'] ?? '') . ' ' .
                                ($row['LastName'] ?? '')
                            );

                            ?>

                            <tr>

                                <td>
                                    <span class="dashboard-reservation-id">
                                        #<?= (int)$row['ReservationId'] ?>
                                    </span>
                                </td>


                                <td>
                                    <span class="dashboard-user-name">
                                        <?= htmlspecialchars($fullName !== '' ? $fullName : 'Not provided') ?>
                                    </span>
                                </td>


                                <td>
                                    <span class="dashboard-equipment-name">
                                        <?= htmlspecialchars($row['EquipmentName'] ?? 'N/A') ?>
                                    </span>
                                </td>


                                <td>
                                    <div class="dashboard-period">

                                        <?= htmlspecialchars($row['StartDate'] ?? '') ?>

                                        <br>

                                        <small>
                                            To <?= htmlspecialchars($row['EndDate'] ?? '') ?>
                                        </small>

                                    </div>
                                </td>


                                <td>

                                    <span class="dashboard-status <?= $statusClass ?>">
                                        <?= htmlspecialchars($status) ?>
                                    </span>

                                </td>

                            </tr>

                        <?php endwhile; ?>


                    <?php else: ?>

                        <tr>

                            <td colspan="5" class="text-center py-4">

                                <i class="fas fa-calendar-times fa-2x mb-2 d-block text-muted"></i>

                                <span class="text-muted" style="font-size:12px;">
                                    No reservation requests found.
                                </span>

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- VIEW ALL REQUESTS -->

            <div class="text-end mt-3">

                <a href="<?= ADMIN_BASE_URL ?>reservation/manage.php"
                   class="btn btn-outline-primary dashboard-view-btn">

                    View All Requests
                    <i class="fas fa-arrow-right ms-2"></i>

                </a>

            </div>

        </div>

    </div>


    <!-- QUICK ACTIONS -->

    <div class="col-12 col-xl-4">

        <div class="dashboard-panel">

            <h5 class="dashboard-panel-title">
                Quick Actions
            </h5>

            <p class="dashboard-panel-description">
                Access frequently used management sections.
            </p>


            <a href="<?= ADMIN_BASE_URL ?>user/manage.php"
               class="dashboard-quick-link">

                <span class="dashboard-quick-icon">
                    <i class="fas fa-users"></i>
                </span>

                <span class="dashboard-quick-text">
                    Manage Users
                </span>

                <i class="fas fa-chevron-right dashboard-quick-arrow"></i>

            </a>


            <a href="<?= ADMIN_BASE_URL ?>equipment/manage.php"
               class="dashboard-quick-link">

                <span class="dashboard-quick-icon">
                    <i class="fas fa-microscope"></i>
                </span>

                <span class="dashboard-quick-text">
                    Manage Equipment
                </span>

                <i class="fas fa-chevron-right dashboard-quick-arrow"></i>

            </a>


            <a href="<?= ADMIN_BASE_URL ?>reservation/manage.php"
               class="dashboard-quick-link">

                <span class="dashboard-quick-icon">
                    <i class="fas fa-calendar-alt"></i>
                </span>

                <span class="dashboard-quick-text">
                    Review Reservations
                </span>

                <i class="fas fa-chevron-right dashboard-quick-arrow"></i>

            </a>


            <a href="<?= ADMIN_BASE_URL ?>maintenance/manage.php"
               class="dashboard-quick-link">

                <span class="dashboard-quick-icon">
                    <i class="fas fa-tools"></i>
                </span>

                <span class="dashboard-quick-text">
                    Equipment Maintenance
                </span>

                <i class="fas fa-chevron-right dashboard-quick-arrow"></i>

            </a>


            <a href="<?= ADMIN_BASE_URL ?>reports/utilization.php"
               class="dashboard-quick-link">

                <span class="dashboard-quick-icon">
                    <i class="fas fa-chart-bar"></i>
                </span>

                <span class="dashboard-quick-text">
                    View Reports
                </span>

                <i class="fas fa-chevron-right dashboard-quick-arrow"></i>

            </a>

        </div>

    </div>

</div>


<?php

$content = ob_get_clean();

include __DIR__ . '/layouts.php';

?>
