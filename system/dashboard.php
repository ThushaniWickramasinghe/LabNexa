
<?php

require_once __DIR__ . '/init.php';

$pageTitle = 'Dashboard';
$activePage = 'dashboard';

$totalUsers = 0;
$totalEquipment = 0;
$pendingReservations = 0;
$approvedReservations = 0;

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
.dashboard-heading {
    margin-bottom: 25px;
}

.dashboard-heading h4 {
    color: #102a43;
    font-size: 22px;
    font-weight: 600;
    margin-bottom: 5px;
}

.dashboard-heading p {
    color: #71869d;
    font-size: 13px;
    margin: 0;
}

.stat-card {
    background: #ffffff;
    border: 1px solid #e8eef4;
    border-radius: 12px;
    padding: 22px;
    height: 100%;
    box-shadow: 0 3px 12px rgba(16,42,67,0.03);
}

.stat-card .stat-icon {
    width: 45px;
    height: 45px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
    margin-bottom: 15px;
}

.stat-card h3 {
    font-size: 27px;
    color: #102a43;
    font-weight: 700;
    margin-bottom: 5px;
}

.stat-card p {
    color: #71869d;
    font-size: 13px;
    margin: 0;
}

.stat-users .stat-icon {
    background: #eaf2f9;
    color: #1769aa;
}

.stat-equipment .stat-icon {
    background: #e8f7f0;
    color: #198754;
}

.stat-pending .stat-icon {
    background: #fff4df;
    color: #d18a00;
}

.stat-approved .stat-icon {
    background: #e8f2ff;
    color: #2675c7;
}

.dashboard-panel {
    background: #ffffff;
    border: 1px solid #e8eef4;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(16,42,67,0.03);
}

.dashboard-panel h5 {
    color: #102a43;
    font-size: 16px;
    font-weight: 600;
    margin-bottom: 18px;
}

.dashboard-table {
    min-width: 650px;
}

.dashboard-table th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    padding: 13px;
    white-space: nowrap;
}

.dashboard-table td {
    color: #294766;
    font-size: 12px;
    padding: 14px 13px;
    vertical-align: middle;
}

.status-badge {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
}

.status-pending {
    background: #fff4df;
    color: #b77900;
}

.status-approved {
    background: #e8f7ef;
    color: #198754;
}

.status-rejected {
    background: #fdebec;
    color: #dc3545;
}

.status-other {
    background: #edf1f5;
    color: #52677d;
}

.quick-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 13px;
    border: 1px solid #e8eef4;
    border-radius: 9px;
    color: #294766;
    text-decoration: none;
    font-size: 13px;
    margin-bottom: 10px;
    transition: 0.2s;
}

.quick-link:hover {
    background: #f5f8fc;
    color: #1769aa;
}

.quick-link i {
    width: 22px;
    color: #1769aa;
}
</style>

<div class="dashboard-heading">
    <h4>Welcome to LabNexa Admin Panel</h4>
    <p>Manage laboratory resources and reservations from one place.</p>
</div>

<div class="row g-4 mb-4">

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card stat-users">
            <div class="stat-icon">
                <i class="fas fa-users"></i>
            </div>
            <h3><?= $totalUsers ?></h3>
            <p>Registered Users</p>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card stat-equipment">
            <div class="stat-icon">
                <i class="fas fa-microscope"></i>
            </div>
            <h3><?= $totalEquipment ?></h3>
            <p>Total Equipment</p>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card stat-pending">
            <div class="stat-icon">
                <i class="fas fa-clock"></i>
            </div>
            <h3><?= $pendingReservations ?></h3>
            <p>Pending Reservations</p>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card stat-approved">
            <div class="stat-icon">
                <i class="fas fa-calendar-check"></i>
            </div>
            <h3><?= $approvedReservations ?></h3>
            <p>Approved Reservations</p>
        </div>
    </div>

</div>

<div class="row g-4">

    <div class="col-12 col-xl-8">

        <div class="dashboard-panel">

            <h5>Recent Reservation Requests</h5>

            <div class="table-responsive">

                <table class="table dashboard-table mb-0">

                    <thead>
                        <tr>
                            <th>Reservation ID</th>
                            <th>User</th>
                            <th>Equipment</th>
                            <th>Period</th>
                            <th>Status</th>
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
                            ?>

                            <tr>
                                <td>#<?= (int)$row['ReservationId'] ?></td>

                                <td>
                                    <?= htmlspecialchars(
                                        trim(($row['FirstName'] ?? '') . ' ' . ($row['LastName'] ?? ''))
                                    ) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['EquipmentName'] ?? 'N/A') ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($row['StartDate'] ?? '') ?>
                                    <br>
                                    <small>to <?= htmlspecialchars($row['EndDate'] ?? '') ?></small>
                                </td>

                                <td>
                                    <span class="status-badge <?= $statusClass ?>">
                                        <?= htmlspecialchars($status) ?>
                                    </span>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5" class="text-center py-4">
                                No reservation requests found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="text-end mt-3">
                <a href="<?= ADMIN_BASE_URL ?>reservation/manage.php"
                   class="btn btn-sm btn-outline-primary">
                    View All Requests
                </a>
            </div>

        </div>

    </div>


    <div class="col-12 col-xl-4">

        <div class="dashboard-panel">

            <h5>Quick Actions</h5>

            <a href="<?= ADMIN_BASE_URL ?>user/manage.php"
               class="quick-link">
                <i class="fas fa-users"></i>
                Manage Users
            </a>

            <a href="<?= ADMIN_BASE_URL ?>equipment/manage.php"
               class="quick-link">
                <i class="fas fa-microscope"></i>
                Manage Equipment
            </a>

            <a href="<?= ADMIN_BASE_URL ?>reservation/manage.php"
               class="quick-link">
                <i class="fas fa-calendar-alt"></i>
                Review Reservations
            </a>

            <a href="<?= ADMIN_BASE_URL ?>maintenance/manage.php"
               class="quick-link">
                <i class="fas fa-tools"></i>
                Equipment Maintenance
            </a>

            <a href="<?= ADMIN_BASE_URL ?>reports/utilization.php"
               class="quick-link">
                <i class="fas fa-chart-bar"></i>
                View Reports
            </a>

        </div>

    </div>

</div>

<?php

$content = ob_get_clean();

include __DIR__ . '/layouts.php';

