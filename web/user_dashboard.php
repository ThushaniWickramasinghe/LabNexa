
<?php
session_start();

if (!isset($_SESSION['USERID'])) {
    header("Location: login.php");
    exit();
}

require_once '../function.php';

$db = dbConn();

$userId = $_SESSION['USERID'];
$userName = $_SESSION['FIRSTNAME'] ?? 'User';


// ==========================================
// GET RESERVATION STATISTICS
// ==========================================

$totalReservations = 0;
$approvedReservations = 0;
$pendingReservations = 0;

$reservationQuery = "
    SELECT
        COUNT(*) AS TotalReservations,
        SUM(CASE WHEN Status = 'Approved' THEN 1 ELSE 0 END) AS ApprovedReservations,
        SUM(CASE WHEN Status = 'Pending' THEN 1 ELSE 0 END) AS PendingReservations
    FROM reservations
    WHERE UserId = ?
";

$reservationStmt = $db->prepare($reservationQuery);

if ($reservationStmt) {
    $reservationStmt->bind_param("i", $userId);
    $reservationStmt->execute();

    $reservationResult = $reservationStmt->get_result();

    if ($reservationResult) {
        $reservationRow = $reservationResult->fetch_assoc();

        $totalReservations = (int) $reservationRow['TotalReservations'];
        $approvedReservations = (int) $reservationRow['ApprovedReservations'];
        $pendingReservations = (int) $reservationRow['PendingReservations'];
    }

    $reservationStmt->close();
}


// ==========================================
// GET OUTSTANDING LATE FEES
// ==========================================

$outstandingLateFees = 0.00;

$feeQuery = "
    SELECT COALESCE(
        SUM(GREATEST(lf.TotalFee - lf.PaidAmount, 0)),
        0
    ) AS OutstandingLateFees
    FROM late_fees lf
    INNER JOIN reservations r
        ON lf.ReservationId = r.ReservationId
    WHERE r.UserId = ?
    AND lf.FeeStatus IN ('Unpaid', 'Partially Paid')
";

$feeStmt = $db->prepare($feeQuery);

if ($feeStmt) {
    $feeStmt->bind_param("i", $userId);
    $feeStmt->execute();

    $feeResult = $feeStmt->get_result();

    if ($feeResult) {
        $feeRow = $feeResult->fetch_assoc();
        $outstandingLateFees = (float) $feeRow['OutstandingLateFees'];
    }

    $feeStmt->close();
}


// ==========================================
// GET RECENT RESERVATIONS
// ==========================================

$recentReservations = [];

$recentQuery = "
    SELECT
        r.ReservationId,
        r.ReservationDate,
        r.StartDate,
        r.EndDate,
        r.Status,
        r.EndDate,
        r.ReturnTime,
        r.ActualHandoverDate,
        r.ActualReturnDate,
        e.EquipmentName
    FROM reservations r
    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId
    WHERE r.UserId = ?
    ORDER BY r.RequestedAt DESC
    LIMIT 3
";

$recentStmt = $db->prepare($recentQuery);

if ($recentStmt) {
    $recentStmt->bind_param("i", $userId);
    $recentStmt->execute();

    $recentResult = $recentStmt->get_result();

    if ($recentResult) {
        while ($row = $recentResult->fetch_assoc()) {
            if (
                in_array($row['Status'], ['Handed Over', 'Overdue'], true) &&
                empty($row['ActualReturnDate']) &&
                !empty($row['EndDate'])
            ) {
                $dueTime = !empty($row['ReturnTime']) ? $row['ReturnTime'] : '23:59:59';
                if (strlen($dueTime) === 5) { $dueTime .= ':00'; }
                $dueTimestamp = strtotime($row['EndDate'] . ' ' . $dueTime);
                $row['DisplayStatus'] = ($dueTimestamp !== false && $dueTimestamp < time())
                    ? 'Overdue' : 'Handed Over';
            } else {
                $row['DisplayStatus'] = $row['Status'];
            }
            $recentReservations[] = $row;
        }
    }

    $recentStmt->close();
}


include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<!-- Profile Update Success Message -->
<?php
if (isset($_SESSION['profile_update_success'])) {
    unset($_SESSION['profile_update_success']);
    ?>

    <script>
        document.addEventListener("DOMContentLoaded", function () {

            Swal.fire({
                icon: "success",
                title: "Profile Updated Successfully!",
                text: "Your profile information has been saved successfully.",
                confirmButtonText: "Continue",
                confirmButtonColor: "#1769aa",
                allowOutsideClick: false
            });

        });
    </script>

    <?php
}
?>

<style>

    .dashboard-welcome {
        background: linear-gradient(120deg, #102a43, #1769aa);
        color: white;
        padding: 30px;
        border-radius: 15px;
        margin-bottom: 28px;
        position: relative;
        overflow: hidden;
    }

    .dashboard-welcome h2 {
        font-size: 25px;
        font-weight: 700;
        margin-bottom: 8px;
    }

    .dashboard-welcome p {
        margin-bottom: 0;
        color: #e2edf8;
        font-size: 14px;
    }

    .welcome-icon {
        font-size: 75px;
        color: rgba(255,255,255,.18);
    }

    .dashboard-section-title {
        color: #102a43;
        font-size: 19px;
        font-weight: 700;
        margin-bottom: 18px;
    }

    .dashboard-stat-card {
        background: white;
        border: 1px solid #e5edf5;
        border-radius: 13px;
        padding: 22px;
        height: 100%;
        box-shadow: 0 4px 15px rgba(16,42,67,.04);
        transition: .2s ease;
    }

    .dashboard-stat-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 7px 20px rgba(16,42,67,.08);
    }

    .stat-icon {
        width: 46px;
        height: 46px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 11px;
        font-size: 22px;
        margin-bottom: 15px;
    }

    .stat-blue {
        background: #eaf2f9;
        color: #1769aa;
    }

    .stat-orange {
        background: #fff3e5;
        color: #e58b22;
    }

    .stat-green {
        background: #e6f6ed;
        color: #23965b;
    }

    .stat-red {
        background: #fdecec;
        color: #d9534f;
    }

    .stat-number {
        color: #102a43;
        font-size: 27px;
        font-weight: 700;
        margin-bottom: 3px;
    }

    .stat-label {
        color: #71869d;
        font-size: 13px;
    }

    .dashboard-content-card {
        background: white;
        border: 1px solid #e5edf5;
        border-radius: 13px;
        padding: 23px;
        height: 100%;
        box-shadow: 0 4px 15px rgba(16,42,67,.04);
    }

    .dashboard-table {
        font-size: 13px;
        vertical-align: middle;
    }

    .dashboard-table thead th {
        color: #71869d;
        font-weight: 600;
        background: #f7f9fc;
        border-bottom: 1px solid #e5edf5;
        padding: 13px;
    }

    .dashboard-table tbody td {
        padding: 14px 13px;
        color: #294766;
    }

    .status-badge {
        display: inline-block;
        padding: 5px 11px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
    }

    .status-approved {
        background: #e6f6ed;
        color: #23965b;
    }

    .status-pending {
        background: #fff3df;
        color: #c17b13;
    }

    .status-rejected {
        background: #fdecec;
        color: #d9534f;
    }

    .status-cancelled {
        background: #f0f1f3;
        color: #687787;
    }

    .status-handed-over {
        background: #e8f1ff;
        color: #2457a6;
    }

    .status-overdue {
        background: #fdecec;
        color: #d9534f;
    }

    .status-returned {
        background: #eaf2f9;
        color: #1769aa;
    }

    .quick-action {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 15px;
        border: 1px solid #e5edf5;
        border-radius: 10px;
        text-decoration: none;
        margin-bottom: 12px;
        transition: .2s ease;
    }

    .quick-action:hover {
        background: #f3f8fc;
        border-color: #b8d5ed;
        transform: translateX(3px);
    }

    .quick-action-icon {
        width: 43px;
        height: 43px;
        background: #eaf2f9;
        color: #1769aa;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        flex-shrink: 0;
    }

    .quick-action h6 {
        color: #102a43;
        font-size: 14px;
        font-weight: 700;
        margin-bottom: 3px;
    }

    .quick-action p {
        color: #71869d;
        font-size: 12px;
        margin: 0;
    }

    .quick-action-arrow {
        margin-left: auto;
        color: #71869d;
    }

    .dashboard-view-all {
        color: #1769aa;
        text-decoration: none;
        font-size: 13px;
        font-weight: 600;
    }

    .dashboard-view-all:hover {
        color: #102a43;
    }

    .dashboard-notice {
        background: #eaf2f9;
        border-left: 4px solid #1769aa;
        border-radius: 8px;
        padding: 15px;
        color: #294766;
        font-size: 13px;
        margin-top: 20px;
    }

    .no-reservations {
        text-align: center;
        padding: 30px 15px;
        color: #71869d;
    }

    .no-reservations i {
        font-size: 35px;
        color: #b8c9d9;
        display: block;
        margin-bottom: 10px;
    }

    @media(max-width: 576px) {

        .dashboard-welcome {
            padding: 23px;
        }

        .dashboard-welcome h2 {
            font-size: 21px;
        }

        .dashboard-content-card {
            padding: 16px;
        }
    }

</style>


<!-- Welcome Section -->
<div class="dashboard-welcome">

    <div class="row align-items-center">

        <div class="col-md-9">

            <h2>
                Welcome back, <?= htmlspecialchars($userName); ?>!
            </h2>

            <p>
                Manage your laboratory equipment reservations
                and keep track of your research resources.
            </p>

        </div>

        <div class="col-md-3 text-md-end d-none d-md-block">
            <i class="bi bi-microscope welcome-icon"></i>
        </div>

    </div>

</div>


<!-- Statistics -->
<h5 class="dashboard-section-title">Reservation Overview</h5>

<div class="row g-3 mb-4">

    <!-- Total Reservations -->
    <div class="col-6 col-lg-3">

        <div class="dashboard-stat-card">

            <div class="stat-icon stat-blue">
                <i class="bi bi-calendar-check"></i>
            </div>

            <div class="stat-number">
                <?= $totalReservations; ?>
            </div>

            <div class="stat-label">
                Total Reservations
            </div>

        </div>

    </div>


    <!-- Approved Reservations -->
    <div class="col-6 col-lg-3">

        <div class="dashboard-stat-card">

            <div class="stat-icon stat-green">
                <i class="bi bi-check-circle"></i>
            </div>

            <div class="stat-number">
                <?= $approvedReservations; ?>
            </div>

            <div class="stat-label">
                Approved Reservations
            </div>

        </div>

    </div>


    <!-- Pending Requests -->
    <div class="col-6 col-lg-3">

        <div class="dashboard-stat-card">

            <div class="stat-icon stat-orange">
                <i class="bi bi-hourglass-split"></i>
            </div>

            <div class="stat-number">
                <?= $pendingReservations; ?>
            </div>

            <div class="stat-label">
                Pending Requests
            </div>

        </div>

    </div>


    <!-- Outstanding Late Fees -->
    <div class="col-6 col-lg-3">

        <div class="dashboard-stat-card">

            <div class="stat-icon stat-red">
                <i class="bi bi-cash-coin"></i>
            </div>

            <div class="stat-number">
                Rs. <?= number_format($outstandingLateFees, 2); ?>
            </div>

            <div class="stat-label">
                Outstanding Late Fees
            </div>

        </div>

    </div>

</div>


<!-- Main Dashboard Content -->
<div class="row g-4">

    <!-- Recent Reservations -->
    <div class="col-lg-8">

        <div class="dashboard-content-card">

            <div class="d-flex justify-content-between align-items-center mb-3">

                <h5 class="dashboard-section-title mb-0">
                    Recent Reservations
                </h5>

                <a href="my_reservations.php"
                   class="dashboard-view-all">

                    View All <i class="bi bi-arrow-right"></i>

                </a>

            </div>

            <div class="table-responsive">

                <table class="table dashboard-table">

                    <thead>

                        <tr>
                            <th>Equipment</th>
                            <th>Reservation Date</th>
                            <th>Status</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (!empty($recentReservations)): ?>

                            <?php foreach ($recentReservations as $reservation): ?>

                                <?php
                                $status = $reservation['DisplayStatus'] ?? $reservation['Status'];

                                $statusClass = 'status-pending';

                                switch ($status) {
                                    case 'Approved':
                                        $statusClass = 'status-approved';
                                        break;

                                    case 'Handed Over':
                                        $statusClass = 'status-handed-over';
                                        break;

                                    case 'Pending':
                                        $statusClass = 'status-pending';
                                        break;

                                    case 'Rejected':
                                        $statusClass = 'status-rejected';
                                        break;

                                    case 'Cancelled':
                                        $statusClass = 'status-cancelled';
                                        break;

                                    case 'Overdue':
                                        $statusClass = 'status-overdue';
                                        break;

                                    case 'Returned':
                                        $statusClass = 'status-returned';
                                        break;
                                }
                                ?>

                                <tr>

                                    <td>
                                        <i class="bi bi-box-seam me-2 text-primary"></i>

                                        <?= htmlspecialchars($reservation['EquipmentName']); ?>
                                    </td>

                                    <td>
                                        <?= date(
                                            'd M Y',
                                            strtotime($reservation['ReservationDate'])
                                        ); ?>
                                    </td>

                                    <td>
                                        <span class="status-badge <?= $statusClass; ?>">
                                            <?= htmlspecialchars($status); ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="3">

                                    <div class="no-reservations">

                                        <i class="bi bi-calendar-x"></i>

                                        <strong>No Reservations Yet</strong>

                                        <p class="mb-0 mt-2">
                                            You have not made any equipment reservations.
                                        </p>

                                    </div>

                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>


    <!-- Quick Actions -->
    <div class="col-lg-4">

        <div class="dashboard-content-card">

            <h5 class="dashboard-section-title">
                Quick Actions
            </h5>


            <a href="browse_equipment.php" class="quick-action">

                <div class="quick-action-icon">
                    <i class="bi bi-search"></i>
                </div>

                <div>
                    <h6>Browse Equipment</h6>
                    <p>Explore available laboratory equipment</p>
                </div>

                <i class="bi bi-chevron-right quick-action-arrow"></i>

            </a>


            <a href="add_reservation.php" class="quick-action">

                <div class="quick-action-icon">
                    <i class="bi bi-calendar-plus"></i>
                </div>

                <div>
                    <h6>New Reservation</h6>
                    <p>Request laboratory equipment</p>
                </div>

                <i class="bi bi-chevron-right quick-action-arrow"></i>

            </a>


            <a href="reservation_calendar.php" class="quick-action">

                <div class="quick-action-icon">
                    <i class="bi bi-calendar3"></i>
                </div>

                <div>
                    <h6>Usage Schedule</h6>
                    <p>View your reservation calendar</p>
                </div>

                <i class="bi bi-chevron-right quick-action-arrow"></i>

            </a>


            <a href="profile.php" class="quick-action">

                <div class="quick-action-icon">
                    <i class="bi bi-person"></i>
                </div>

                <div>
                    <h6>My Profile</h6>
                    <p>Manage your personal information</p>
                </div>

                <i class="bi bi-chevron-right quick-action-arrow"></i>

            </a>

        </div>

    </div>

</div>


<!-- Information Notice -->
<div class="dashboard-notice">

    <i class="bi bi-info-circle me-2"></i>

    Please check your reservation status regularly and return
    laboratory equipment within the approved reservation period.

</div>


<?php include 'dashboard_footer.php'; ?>
