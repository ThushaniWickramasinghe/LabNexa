
<?php
date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['USERID'])) {
    header("Location: login.php");
    exit();
}

require_once '../function.php';

$db = dbConn();

$userId = (int)$_SESSION['USERID'];
$firstName = $_SESSION['FIRSTNAME'] ?? 'User';
$lastName = $_SESSION['LASTNAME'] ?? '';

$currentPage = 'user_dashboard.php';

$fullName = trim($firstName . ' ' . $lastName);

/* =====================================================
   HELPER FUNCTIONS
===================================================== */

function dashboardEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function dashboardMoney($amount): string
{
    return 'LKR ' . number_format((float)$amount, 2);
}

function dashboardDate($value): string
{
    if (empty($value)) {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp
        ? date('d M Y', $timestamp)
        : '—';
}

function dashboardDateTime($value): string
{
    if (empty($value)) {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp
        ? date('d M Y, h:i A', $timestamp)
        : '—';
}

function dashboardStatusClass($status): string
{
    switch (strtolower(trim((string)$status))) {
        case 'approved':
        case 'returned':
        case 'paid':
            return 'status-success';

        case 'handed over':
            return 'status-info';

        case 'pending':
        case 'partial':
            return 'status-warning';

        case 'overdue':
        case 'rejected':
        case 'unpaid':
            return 'status-danger';

        case 'cancelled':
        case 'waived':
            return 'status-secondary';

        default:
            return 'status-secondary';
    }
}

/* =====================================================
   INITIALIZE DASHBOARD DATA
===================================================== */

$totalReservations = 0;
$pendingRequests = 0;
$activeBookings = 0;
$checkedOut = 0;
$upcomingReturns = 0;

$totalOutstanding = 0;

$reservationError = '';
$fineError = '';

$statusCounts = [
    'Pending' => 0,
    'Approved' => 0,
    'Handed Over' => 0,
    'Returned' => 0,
    'Rejected' => 0,
    'Cancelled' => 0
];

$monthlyLabels = [];
$monthlyCounts = [];

$recentReservations = [];
$upcomingReturnRecords = [];
$recommendedEquipment = [];

/* =====================================================
   RESERVATION SUMMARY
===================================================== */

$summarySql = "
    SELECT
        COUNT(*) AS TotalReservations,

        SUM(
            CASE
                WHEN Status = 'Pending' THEN 1
                ELSE 0
            END
        ) AS PendingRequests,

        SUM(
            CASE
                WHEN Status IN ('Approved', 'Handed Over') THEN 1
                ELSE 0
            END
        ) AS ActiveBookings,

        SUM(
            CASE
                WHEN Status = 'Handed Over'
                AND ActualHandoverDate IS NOT NULL
                AND ActualReturnDate IS NULL
                THEN 1
                ELSE 0
            END
        ) AS CheckedOut

    FROM reservations
    WHERE UserId = ?
";

$summaryStmt = $db->prepare($summarySql);

if ($summaryStmt) {
    $summaryStmt->bind_param("i", $userId);

    if ($summaryStmt->execute()) {
        $summary = $summaryStmt->get_result()->fetch_assoc();

        if ($summary) {
            $totalReservations = (int)$summary['TotalReservations'];
            $pendingRequests = (int)$summary['PendingRequests'];
            $activeBookings = (int)$summary['ActiveBookings'];
            $checkedOut = (int)$summary['CheckedOut'];
        }
    }

    $summaryStmt->close();
} else {
    $reservationError = 'Unable to retrieve your reservation summary.';
}

/* =====================================================
   RESERVATION STATUS GRAPH
===================================================== */

$statusSql = "
    SELECT
        Status,
        COUNT(*) AS Total
    FROM reservations
    WHERE UserId = ?
    GROUP BY Status
";

$statusStmt = $db->prepare($statusSql);

if ($statusStmt) {
    $statusStmt->bind_param("i", $userId);

    if ($statusStmt->execute()) {
        $statusResult = $statusStmt->get_result();

        while ($row = $statusResult->fetch_assoc()) {
            $status = trim($row['Status']);

            if (isset($statusCounts[$status])) {
                $statusCounts[$status] = (int)$row['Total'];
            }
        }
    }

    $statusStmt->close();
}

/* =====================================================
   MONTHLY RESERVATION GRAPH
   LAST SIX MONTHS
===================================================== */

for ($i = 5; $i >= 0; $i--) {
    $monthDate = strtotime(date('Y-m-01') . " -$i months");

    $monthKey = date('Y-m', $monthDate);

    $monthlyLabels[$monthKey] = date('M Y', $monthDate);
    $monthlyCounts[$monthKey] = 0;
}

$monthStart = array_key_first($monthlyLabels);

$monthlySql = "
    SELECT
        DATE_FORMAT(RequestedAt, '%Y-%m') AS MonthKey,
        COUNT(*) AS Total
    FROM reservations
    WHERE UserId = ?
      AND RequestedAt >= ?
    GROUP BY DATE_FORMAT(RequestedAt, '%Y-%m')
    ORDER BY MonthKey ASC
";

$monthlyStmt = $db->prepare($monthlySql);

if ($monthlyStmt) {
    $monthStartDate = $monthStart . '-01 00:00:00';

    $monthlyStmt->bind_param(
        "is",
        $userId,
        $monthStartDate
    );

    if ($monthlyStmt->execute()) {
        $monthlyResult = $monthlyStmt->get_result();

        while ($row = $monthlyResult->fetch_assoc()) {
            $key = $row['MonthKey'];

            if (isset($monthlyCounts[$key])) {
                $monthlyCounts[$key] = (int)$row['Total'];
            }
        }
    }

    $monthlyStmt->close();
}

/* =====================================================
   OUTSTANDING FINE SUMMARY
===================================================== */

$fineSql = "
    SELECT
        COALESCE(
            SUM(
                CASE
                    WHEN FeeStatus <> 'Waived'
                    THEN GREATEST(TotalFee - PaidAmount, 0)
                    ELSE 0
                END
            ),
            0
        ) AS OutstandingAmount

    FROM late_fees lf

    INNER JOIN reservations r
        ON lf.ReservationId = r.ReservationId

    WHERE r.UserId = ?
";

$fineStmt = $db->prepare($fineSql);

if ($fineStmt) {
    $fineStmt->bind_param("i", $userId);

    if ($fineStmt->execute()) {
        $fineRow = $fineStmt->get_result()->fetch_assoc();

        $totalOutstanding = (float)(
            $fineRow['OutstandingAmount'] ?? 0
        );
    }

    $fineStmt->close();
} else {
    $fineError = 'Unable to retrieve fine information.';
}

/* =====================================================
   UPCOMING RETURNS
   NEXT SEVEN DAYS
===================================================== */

$returnSql = "
    SELECT
        r.ReservationId,
        r.EndDate,
        r.ReturnTime,
        r.ActualHandoverDate,
        r.ActualReturnDate,

        e.EquipmentName,
        e.SerialNumber

    FROM reservations r

    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId

    WHERE r.UserId = ?
      AND r.Status = 'Handed Over'
      AND r.ActualHandoverDate IS NOT NULL
      AND r.ActualReturnDate IS NULL

    ORDER BY r.EndDate ASC, r.ReturnTime ASC
";

$returnStmt = $db->prepare($returnSql);

if ($returnStmt) {
    $returnStmt->bind_param("i", $userId);

    if ($returnStmt->execute()) {
        $returnResult = $returnStmt->get_result();

        while ($row = $returnResult->fetch_assoc()) {

            $returnTime = !empty($row['ReturnTime'])
                ? $row['ReturnTime']
                : '23:59:59';

            if (strlen($returnTime) === 5) {
                $returnTime .= ':00';
            }

            $dueDateTime = $row['EndDate'] . ' ' . $returnTime;
            $dueTimestamp = strtotime($dueDateTime);

            if ($dueTimestamp === false) {
                continue;
            }

            $daysRemaining = (int)floor(
                ($dueTimestamp - time()) / 86400
            );

            $row['DueDateTime'] = $dueDateTime;
            $row['DaysRemaining'] = $daysRemaining;

            if (
                $dueTimestamp >= time() &&
                $dueTimestamp <= strtotime('+7 days')
            ) {
                $upcomingReturnRecords[] = $row;
            }
        }
    }

    $returnStmt->close();
}

$upcomingReturns = count($upcomingReturnRecords);

/* =====================================================
   RECENT RESERVATIONS
===================================================== */

$recentSql = "
    SELECT
        r.ReservationId,
        r.ReservationDate,
        r.StartDate,
        r.PickupTime,
        r.EndDate,
        r.ReturnTime,
        r.Status,
        r.ActualHandoverDate,
        r.ActualReturnDate,

        e.EquipmentName,
        e.SerialNumber,
        e.Category

    FROM reservations r

    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId

    WHERE r.UserId = ?

    ORDER BY r.RequestedAt DESC

    LIMIT 6
";

$recentStmt = $db->prepare($recentSql);

if ($recentStmt) {
    $recentStmt->bind_param("i", $userId);

    if ($recentStmt->execute()) {
        $recentResult = $recentStmt->get_result();

        while ($row = $recentResult->fetch_assoc()) {

            $displayStatus = $row['Status'];

            if (
                strcasecmp($displayStatus, 'Handed Over') === 0 &&
                empty($row['ActualReturnDate'])
            ) {
                $returnTime = !empty($row['ReturnTime'])
                    ? $row['ReturnTime']
                    : '23:59:59';

                if (strlen($returnTime) === 5) {
                    $returnTime .= ':00';
                }

                $dueTimestamp = strtotime(
                    $row['EndDate'] . ' ' . $returnTime
                );

                if (
                    $dueTimestamp !== false &&
                    $dueTimestamp < time()
                ) {
                    $displayStatus = 'Overdue';
                }
            }

            $row['DisplayStatus'] = $displayStatus;

            $recentReservations[] = $row;
        }
    }

    $recentStmt->close();
}

/* =====================================================
   RECOMMENDED AVAILABLE EQUIPMENT

   Location REMOVED because it does not exist
   in the current equipment table.
===================================================== */

$equipmentSql = "
    SELECT
        EquipmentId,
        EquipmentName,
        SerialNumber,
        Category,
        Description,
        EquipmentImage

    FROM equipment

    WHERE AvailabilityStatus = 'Available'

    ORDER BY CreatedAt DESC

    LIMIT 4
";

$equipmentResult = $db->query($equipmentSql);

if ($equipmentResult) {
    while ($row = $equipmentResult->fetch_assoc()) {
        $recommendedEquipment[] = $row;
    }
}

/* =====================================================
   DASHBOARD LAYOUT
===================================================== */

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<!-- CHART.JS -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>

/* =====================================================
   DASHBOARD GENERAL
===================================================== */

.user-dashboard {
    background: #f4f7fb;
    min-height: 100vh;
    padding: 8px 5px 30px;
    color: #102a43;
}

.dashboard-section {
    margin-top: 25px;
}

.dashboard-section-title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 16px;
}

.dashboard-section-title h4 {
    font-size: 17px;
    font-weight: 700;
    color: #102a43;
    margin: 0;
}

.dashboard-section-title p {
    font-size: 12px;
    color: #8294a7;
    margin: 5px 0 0;
}

.dashboard-view-link {
    font-size: 12px;
    font-weight: 600;
    color: #1769aa;
    text-decoration: none;
}

.dashboard-view-link:hover {
    color: #102a43;
}

/* =====================================================
   WELCOME BANNER
===================================================== */

.dashboard-welcome {
    position: relative;
    overflow: hidden;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    background: linear-gradient(120deg, #102b50, #1769aa);
    border-radius: 15px;
    padding: 30px;
    margin-bottom: 24px;
    color: white;
    box-shadow: 0 5px 18px rgba(16,43,80,.13);
}

.dashboard-welcome::after {
    content: '';
    position: absolute;
    width: 230px;
    height: 230px;
    border-radius: 50%;
    border: 35px solid rgba(255,255,255,.07);
    right: 100px;
    top: -120px;
    pointer-events: none;
}

.dashboard-welcome-content {
    position: relative;
    z-index: 1;
}

.dashboard-welcome h2 {
    font-size: 25px;
    font-weight: 700;
    margin: 0 0 8px;
    color: #fff;
}

.dashboard-welcome p {
    color: #d7e8f8;
    font-size: 13px;
    margin: 0;
    line-height: 1.7;
}

.dashboard-welcome-date {
    position: relative;
    z-index: 1;
    padding: 13px 17px;
    border-radius: 10px;
    background: rgba(255,255,255,.13);
    border: 1px solid rgba(255,255,255,.2);
    color: #fff;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

/* =====================================================
   STAT CARDS
===================================================== */

.dashboard-stat-card {
    display: flex;
    align-items: center;
    gap: 14px;
    min-height: 112px;
    padding: 19px;
    background: #fff;
    border: 1px solid #e7edf4;
    border-radius: 13px;
    text-decoration: none;
    box-shadow: 0 3px 14px rgba(16,42,67,.045);
    transition: .2s ease;
    height: 100%;
}

.dashboard-stat-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 22px rgba(16,42,67,.09);
    border-color: #cbddec;
}

.dashboard-stat-icon {
    width: 49px;
    height: 49px;
    min-width: 49px;
    display: flex;
    justify-content: center;
    align-items: center;
    border-radius: 12px;
    font-size: 21px;
}

.stat-blue {
    background: #eaf2fb;
    color: #1769aa;
}

.stat-orange {
    background: #fff3df;
    color: #d58a20;
}

.stat-green {
    background: #e7f7ef;
    color: #198754;
}

.stat-purple {
    background: #f0eafd;
    color: #7451b8;
}

.stat-red {
    background: #fdecec;
    color: #d9534f;
}

.dashboard-stat-info {
    min-width: 0;
}

.dashboard-stat-info h3 {
    font-size: 21px;
    font-weight: 700;
    margin: 0;
    color: #102a43;
    overflow-wrap: anywhere;
}

.dashboard-stat-info p {
    font-size: 11px;
    color: #8294a7;
    margin: 5px 0 0;
}

.dashboard-stat-arrow {
    margin-left: auto;
    color: #a6b4c2;
    font-size: 15px;
}

/* =====================================================
   GENERAL DASHBOARD CARDS
===================================================== */

.dashboard-card {
    height: 100%;
    background: #fff;
    border: 1px solid #e7edf4;
    border-radius: 13px;
    padding: 20px;
    box-shadow: 0 3px 14px rgba(16,42,67,.045);
}

.dashboard-card-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 20px;
}

.dashboard-card-heading h5 {
    font-size: 15px;
    font-weight: 700;
    color: #102a43;
    margin: 0;
}

.dashboard-card-heading p {
    color: #8294a7;
    font-size: 11px;
    margin: 5px 0 0;
}

.dashboard-chart-container {
    position: relative;
    height: 265px;
    width: 100%;
}

/* =====================================================
   RECENT RESERVATIONS
===================================================== */

.dashboard-table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.dashboard-table {
    width: 100%;
    min-width: 680px;
    border-collapse: collapse;
    margin: 0;
}

.dashboard-table thead th {
    background: #f5f8fb;
    color: #60758a;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .3px;
    padding: 13px 12px;
    border-bottom: 1px solid #e8eef4;
    white-space: nowrap;
}

.dashboard-table tbody td {
    color: #536b82;
    font-size: 12px;
    padding: 14px 12px;
    border-bottom: 1px solid #edf1f5;
    vertical-align: middle;
}

.dashboard-table tbody tr:last-child td {
    border-bottom: none;
}

.dashboard-table tbody tr:hover {
    background: #f9fbfd;
}

.dashboard-table strong {
    color: #102a43;
    font-weight: 600;
}

.dashboard-muted {
    color: #91a0ae;
    font-size: 10px;
    margin-top: 4px;
}

.dashboard-status {
    display: inline-flex;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.status-success {
    background: #e7f7ef;
    color: #16834a;
}

.status-info {
    background: #eaf2ff;
    color: #1769aa;
}

.status-warning {
    background: #fff2df;
    color: #b87512;
}

.status-danger {
    background: #fdecec;
    color: #c0392b;
}

.status-secondary {
    background: #edf0f3;
    color: #596b7c;
}

.dashboard-action-link {
    color: #1769aa;
    text-decoration: none;
    font-weight: 600;
    font-size: 11px;
}

.dashboard-action-link:hover {
    text-decoration: underline;
}

/* =====================================================
   UPCOMING RETURNS
===================================================== */

.upcoming-return-item {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 13px 0;
    border-bottom: 1px solid #edf1f5;
}

.upcoming-return-item:last-child {
    border-bottom: none;
}

.return-icon {
    width: 42px;
    height: 42px;
    min-width: 42px;
    display: flex;
    justify-content: center;
    align-items: center;
    background: #fff2df;
    color: #d58a20;
    border-radius: 11px;
    font-size: 18px;
}

.return-details {
    flex: 1;
    min-width: 0;
}

.return-details strong {
    display: block;
    color: #102a43;
    font-size: 12px;
    margin-bottom: 4px;
}

.return-details span {
    display: block;
    color: #8294a7;
    font-size: 10px;
}

.return-countdown {
    text-align: right;
    font-size: 10px;
    font-weight: 700;
    color: #b87512;
    white-space: nowrap;
}

/* =====================================================
   QUICK ACCESS
===================================================== */

.quick-access-card {
    display: flex;
    align-items: center;
    gap: 13px;
    height: 100%;
    padding: 17px;
    background: #fff;
    border: 1px solid #e7edf4;
    border-radius: 12px;
    text-decoration: none;
    transition: .2s ease;
}

.quick-access-card:hover {
    transform: translateY(-3px);
    border-color: #b9d3e9;
    box-shadow: 0 6px 18px rgba(16,42,67,.07);
}

.quick-access-icon {
    width: 43px;
    height: 43px;
    min-width: 43px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    background: #eaf2fb;
    color: #1769aa;
    font-size: 19px;
}

.quick-access-info strong {
    display: block;
    color: #102a43;
    font-size: 12px;
    margin-bottom: 4px;
}

.quick-access-info span {
    display: block;
    color: #8294a7;
    font-size: 10px;
}

/* =====================================================
   EQUIPMENT CARDS
===================================================== */

.recommended-equipment-card {
    height: 100%;
    background: #fff;
    border: 1px solid #e7edf4;
    border-radius: 12px;
    overflow: hidden;
    transition: .2s ease;
}

.recommended-equipment-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 7px 18px rgba(16,42,67,.08);
}

.recommended-equipment-image {
    width: 100%;
    height: 145px;
    object-fit: cover;
    background: #f1f5f9;
}

.recommended-equipment-placeholder {
    width: 100%;
    height: 145px;
    display: flex;
    justify-content: center;
    align-items: center;
    background: #edf3f9;
    color: #9aafc2;
    font-size: 40px;
}

.recommended-equipment-body {
    padding: 15px;
}

.recommended-equipment-body h6 {
    color: #102a43;
    font-size: 13px;
    font-weight: 700;
    margin: 0 0 6px;
}

.recommended-equipment-body p {
    color: #8294a7;
    font-size: 10px;
    margin: 0 0 12px;
}

.equipment-book-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: #1769aa;
    text-decoration: none;
    font-size: 11px;
    font-weight: 700;
}

.equipment-book-link:hover {
    color: #102a43;
}

/* =====================================================
   EMPTY STATES
===================================================== */

.dashboard-empty {
    text-align: center;
    padding: 30px 15px;
    color: #8294a7;
}

.dashboard-empty i {
    display: block;
    font-size: 32px;
    margin-bottom: 10px;
    color: #b0bfcd;
}

.dashboard-empty h6 {
    color: #102a43;
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 6px;
}

.dashboard-empty p {
    font-size: 11px;
    margin: 0;
}

/* =====================================================
   RESPONSIVE
===================================================== */

@media (max-width: 768px) {

    .user-dashboard {
        padding: 12px;
    }

    .dashboard-welcome {
        align-items: flex-start;
        flex-direction: column;
        padding: 23px;
    }

    .dashboard-welcome h2 {
        font-size: 21px;
    }

    .dashboard-welcome-date {
        white-space: normal;
    }

    .dashboard-chart-container {
        height: 235px;
    }

    .dashboard-card {
        padding: 16px;
    }

    .upcoming-return-item {
        flex-wrap: wrap;
    }

    .return-countdown {
        width: 100%;
        text-align: left;
        padding-left: 55px;
    }
}

</style>

<div class="user-dashboard">

    <!-- WELCOME BANNER -->

    <div class="dashboard-welcome">

        <div class="dashboard-welcome-content">

            <h2>
                Welcome back, <?= dashboardEscape($firstName); ?>!
            </h2>

            <p>
                Manage your laboratory equipment reservations,
                monitor your usage and stay updated with LabNexa.
            </p>

        </div>

        <div class="dashboard-welcome-date">
            <i class="bi bi-calendar3 me-2"></i>
            <?= date('l, d F Y'); ?>
        </div>

    </div>

    <!-- SUMMARY CARDS -->

    <div class="row g-3">

        <div class="col-xl col-lg-4 col-md-6 col-12">

            <a href="my_reservations.php"
               class="dashboard-stat-card">

                <div class="dashboard-stat-icon stat-blue">
                    <i class="bi bi-calendar-check"></i>
                </div>

                <div class="dashboard-stat-info">
                    <h3><?= $totalReservations; ?></h3>
                    <p>Total Reservations</p>
                </div>

                <i class="bi bi-chevron-right dashboard-stat-arrow"></i>

            </a>

        </div>

        <div class="col-xl col-lg-4 col-md-6 col-12">

            <a href="my_reservations.php"
               class="dashboard-stat-card">

                <div class="dashboard-stat-icon stat-orange">
                    <i class="bi bi-hourglass-split"></i>
                </div>

                <div class="dashboard-stat-info">
                    <h3><?= $pendingRequests; ?></h3>
                    <p>Pending Requests</p>
                </div>

                <i class="bi bi-chevron-right dashboard-stat-arrow"></i>

            </a>

        </div>

        <div class="col-xl col-lg-4 col-md-6 col-12">

            <a href="my_reservations.php"
               class="dashboard-stat-card">

                <div class="dashboard-stat-icon stat-green">
                    <i class="bi bi-bookmark-check"></i>
                </div>

                <div class="dashboard-stat-info">
                    <h3><?= $activeBookings; ?></h3>
                    <p>Active Bookings</p>
                </div>

                <i class="bi bi-chevron-right dashboard-stat-arrow"></i>

            </a>

        </div>

        <div class="col-xl col-lg-4 col-md-6 col-12">

            <a href="returns.php"
               class="dashboard-stat-card">

                <div class="dashboard-stat-icon stat-purple">
                    <i class="bi bi-pc-display"></i>
                </div>

                <div class="dashboard-stat-info">
                    <h3><?= $checkedOut; ?></h3>
                    <p>Equipment Checked Out</p>
                </div>

                <i class="bi bi-chevron-right dashboard-stat-arrow"></i>

            </a>

        </div>

        <div class="col-xl col-lg-4 col-md-6 col-12">

            <a href="fine_management.php"
               class="dashboard-stat-card">

                <div class="dashboard-stat-icon stat-red">
                    <i class="bi bi-cash-coin"></i>
                </div>

                <div class="dashboard-stat-info">
                    <h3 style="font-size:15px;">
                        <?= dashboardEscape(dashboardMoney($totalOutstanding)); ?>
                    </h3>
                    <p>Outstanding Fines</p>
                </div>

                <i class="bi bi-chevron-right dashboard-stat-arrow"></i>

            </a>

        </div>

    </div>

    <!-- GRAPHS -->

    <div class="dashboard-section">

        <div class="dashboard-section-title">

            <div>
                <h4>Reservation Overview</h4>
                <p>Understand your reservation activity at a glance.</p>
            </div>

            <a href="reports.php" class="dashboard-view-link">
                View Detailed Reports
                <i class="bi bi-arrow-right ms-1"></i>
            </a>

        </div>

        <div class="row g-3">

            <!-- STATUS GRAPH -->

            <div class="col-lg-5">

                <div class="dashboard-card">

                    <div class="dashboard-card-heading">

                        <div>
                            <h5>Reservation Status</h5>
                            <p>Distribution of your reservation requests.</p>
                        </div>

                        <i class="bi bi-pie-chart text-primary"></i>

                    </div>

                    <div class="dashboard-chart-container">
                        <canvas id="reservationStatusChart"></canvas>
                    </div>

                </div>

            </div>

            <!-- MONTHLY GRAPH -->

            <div class="col-lg-7">

                <div class="dashboard-card">

                    <div class="dashboard-card-heading">

                        <div>
                            <h5>Monthly Reservation Activity</h5>
                            <p>Your reservation requests during the last six months.</p>
                        </div>

                        <i class="bi bi-bar-chart-line text-primary"></i>

                    </div>

                    <div class="dashboard-chart-container">
                        <canvas id="monthlyReservationChart"></canvas>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- RECENT RESERVATIONS -->

    <div class="dashboard-section">

        <div class="dashboard-section-title">

            <div>
                <h4>Recent Reservations</h4>
                <p>Your latest equipment reservation requests.</p>
            </div>

            <a href="my_reservations.php" class="dashboard-view-link">
                View All Reservations
                <i class="bi bi-arrow-right ms-1"></i>
            </a>

        </div>

        <div class="dashboard-card">

            <?php if ($reservationError !== ''): ?>

                <div class="alert alert-warning mb-0">
                    <?= dashboardEscape($reservationError); ?>
                </div>

            <?php elseif (empty($recentReservations)): ?>

                <div class="dashboard-empty">
                    <i class="bi bi-calendar-x"></i>
                    <h6>No Reservations Yet</h6>
                    <p>Browse available equipment to make your first reservation.</p>

                    <a href="browse_equipment.php"
                       class="btn btn-sm btn-primary mt-3">
                        Browse Equipment
                    </a>
                </div>

            <?php else: ?>

                <div class="dashboard-table-wrapper">

                    <table class="dashboard-table">

                        <thead>
                            <tr>
                                <th>Reservation</th>
                                <th>Equipment</th>
                                <th>Pickup Date</th>
                                <th>Return Date</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($recentReservations as $row): ?>

                                <tr>

                                    <td>
                                        <strong>
                                            #<?= (int)$row['ReservationId']; ?>
                                        </strong>

                                        <div class="dashboard-muted">
                                            <?= dashboardDate($row['ReservationDate']); ?>
                                        </div>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= dashboardEscape($row['EquipmentName']); ?>
                                        </strong>

                                        <div class="dashboard-muted">
                                            <?= dashboardEscape($row['SerialNumber']); ?>
                                        </div>
                                    </td>

                                    <td>
                                        <?= dashboardDate($row['StartDate']); ?>

                                        <div class="dashboard-muted">
                                            <?= dashboardEscape($row['PickupTime'] ?: '—'); ?>
                                        </div>
                                    </td>

                                    <td>
                                        <?= dashboardDate($row['EndDate']); ?>

                                        <div class="dashboard-muted">
                                            <?= dashboardEscape($row['ReturnTime'] ?: '—'); ?>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="dashboard-status <?= dashboardStatusClass($row['DisplayStatus']); ?>">
                                            <?= dashboardEscape($row['DisplayStatus']); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <a href="my_reservations.php"
                                           class="dashboard-action-link">
                                            View
                                            <i class="bi bi-arrow-up-right"></i>
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

    </div>

    <!-- UPCOMING RETURNS -->

    <div class="dashboard-section">

        <div class="dashboard-section-title">

            <div>
                <h4>Upcoming Equipment Returns</h4>
                <p>Equipment that should be returned within the next seven days.</p>
            </div>

            <a href="returns.php" class="dashboard-view-link">
                View Returns
                <i class="bi bi-arrow-right ms-1"></i>
            </a>

        </div>

        <div class="dashboard-card">

            <?php if (empty($upcomingReturnRecords)): ?>

                <div class="dashboard-empty">
                    <i class="bi bi-check-circle"></i>
                    <h6>No Upcoming Returns</h6>
                    <p>You do not have any equipment due for return within the next seven days.</p>
                </div>

            <?php else: ?>

                <?php foreach ($upcomingReturnRecords as $row): ?>

                    <div class="upcoming-return-item">

                        <div class="return-icon">
                            <i class="bi bi-arrow-return-left"></i>
                        </div>

                        <div class="return-details">

                            <strong>
                                <?= dashboardEscape($row['EquipmentName']); ?>
                            </strong>

                            <span>
                                Reservation #<?= (int)$row['ReservationId']; ?>
                                &nbsp; | &nbsp;
                                <?= dashboardEscape($row['SerialNumber']); ?>
                            </span>

                            <span>
                                Due:
                                <?= dashboardDateTime($row['DueDateTime']); ?>
                            </span>

                        </div>

                        <div class="return-countdown">

                            <?php if ($row['DaysRemaining'] === 0): ?>
                                Due today
                            <?php else: ?>
                                <?= (int)$row['DaysRemaining']; ?> day(s) left
                            <?php endif; ?>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </div>

    <!-- QUICK ACCESS -->

    <div class="dashboard-section">

        <div class="dashboard-section-title">

            <div>
                <h4>Quick Access</h4>
                <p>Navigate directly to the services you use most.</p>
            </div>

        </div>

        <div class="row g-3">

            <div class="col-lg-3 col-md-6">

                <a href="browse_equipment.php" class="quick-access-card">

                    <div class="quick-access-icon">
                        <i class="bi bi-search"></i>
                    </div>

                    <div class="quick-access-info">
                        <strong>Browse Equipment</strong>
                        <span>Explore available equipment</span>
                    </div>

                </a>

            </div>

            <div class="col-lg-3 col-md-6">

                <a href="add_reservation.php" class="quick-access-card">

                    <div class="quick-access-icon">
                        <i class="bi bi-calendar-plus"></i>
                    </div>

                    <div class="quick-access-info">
                        <strong>New Reservation</strong>
                        <span>Request equipment</span>
                    </div>

                </a>

            </div>

            <div class="col-lg-3 col-md-6">

                <a href="reservation_calendar.php" class="quick-access-card">

                    <div class="quick-access-icon">
                        <i class="bi bi-calendar3"></i>
                    </div>

                    <div class="quick-access-info">
                        <strong>Usage Schedule</strong>
                        <span>View your reservation schedule</span>
                    </div>

                </a>

            </div>

            <div class="col-lg-3 col-md-6">

                <a href="guidelines.php" class="quick-access-card">

                    <div class="quick-access-icon">
                        <i class="bi bi-journal-text"></i>
                    </div>

                    <div class="quick-access-info">
                        <strong>Rules & Guidelines</strong>
                        <span>Review laboratory guidelines</span>
                    </div>

                </a>

            </div>

        </div>

    </div>

    <!-- AVAILABLE EQUIPMENT -->

    <div class="dashboard-section">

        <div class="dashboard-section-title">

            <div>
                <h4>Available Equipment</h4>
                <p>Explore equipment currently marked as available.</p>
            </div>

            <a href="browse_equipment.php" class="dashboard-view-link">
                Browse All Equipment
                <i class="bi bi-arrow-right ms-1"></i>
            </a>

        </div>

        <?php if (empty($recommendedEquipment)): ?>

            <div class="dashboard-card">

                <div class="dashboard-empty">
                    <i class="bi bi-pc-display"></i>
                    <h6>No Available Equipment</h6>
                    <p>There is currently no equipment marked as available.</p>
                </div>

            </div>

        <?php else: ?>

            <div class="row g-3">

                <?php foreach ($recommendedEquipment as $equipment): ?>

                    <div class="col-xl-3 col-md-6">

                        <div class="recommended-equipment-card">

                            <?php if (!empty($equipment['EquipmentImage'])): ?>

                                <img
                                    src="../system/uploads/equipment/<?= rawurlencode(basename($equipment['EquipmentImage'])); ?>"
                                    alt="<?= dashboardEscape($equipment['EquipmentName']); ?>"
                                    class="recommended-equipment-image"
                                    onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                >

                                <div class="recommended-equipment-placeholder"
                                     style="display:none;">
                                    <i class="bi bi-pc-display"></i>
                                </div>

                            <?php else: ?>

                                <div class="recommended-equipment-placeholder">
                                    <i class="bi bi-pc-display"></i>
                                </div>

                            <?php endif; ?>

                            <div class="recommended-equipment-body">

                                <h6>
                                    <?= dashboardEscape($equipment['EquipmentName']); ?>
                                </h6>

                                <p>
                                    <?= dashboardEscape($equipment['Category']); ?>
                                    <br>
                                    <?= dashboardEscape($equipment['SerialNumber']); ?>
                                </p>

                                <a
                                    href="add_reservation.php?equipment=<?= (int)$equipment['EquipmentId']; ?>"
                                    class="equipment-book-link">

                                    Request Equipment
                                    <i class="bi bi-arrow-right"></i>

                                </a>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

<!-- =====================================================
     DASHBOARD GRAPHS
===================================================== -->

<script>

document.addEventListener('DOMContentLoaded', function () {

    if (typeof Chart === 'undefined') {
        return;
    }

    Chart.defaults.font.family = 'Arial, sans-serif';
    Chart.defaults.color = '#71869d';

    /* ================================================
       RESERVATION STATUS DOUGHNUT GRAPH
    ================================================ */

    const statusCanvas = document.getElementById(
        'reservationStatusChart'
    );

    if (statusCanvas) {

        new Chart(statusCanvas, {

            type: 'doughnut',

            data: {

                labels: [
                    'Pending',
                    'Approved',
                    'Handed Over',
                    'Returned',
                    'Rejected',
                    'Cancelled'
                ],

                datasets: [{

                    data: <?= json_encode(array_values($statusCounts)); ?>,

                    backgroundColor: [
                        '#f0ad4e',
                        '#28a66a',
                        '#4285c5',
                        '#20a4a8',
                        '#dc5b5b',
                        '#9aa8b5'
                    ],

                    borderWidth: 2,
                    borderColor: '#ffffff',
                    hoverOffset: 7

                }]

            },

            options: {

                responsive: true,
                maintainAspectRatio: false,
                cutout: '65%',

                plugins: {

                    legend: {
                        position: 'bottom',

                        labels: {
                            usePointStyle: true,
                            pointStyle: 'circle',
                            padding: 16,
                            boxWidth: 8,

                            font: {
                                size: 10
                            }
                        }
                    },

                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                return context.label + ': ' + context.raw;
                            }
                        }
                    }

                }

            }

        });

    }

    /* ================================================
       MONTHLY RESERVATION BAR GRAPH
    ================================================ */

    const monthlyCanvas = document.getElementById(
        'monthlyReservationChart'
    );

    if (monthlyCanvas) {

        new Chart(monthlyCanvas, {

            type: 'bar',

            data: {

                labels: <?= json_encode(array_values($monthlyLabels)); ?>,

                datasets: [{

                    label: 'Reservation Requests',

                    data: <?= json_encode(array_values($monthlyCounts)); ?>,

                    backgroundColor: '#2676b9',

                    hoverBackgroundColor: '#102b50',

                    borderRadius: 6,

                    maxBarThickness: 45

                }]

            },

            options: {

                responsive: true,
                maintainAspectRatio: false,

                plugins: {

                    legend: {
                        display: false
                    },

                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                return 'Requests: ' + context.raw;
                            }
                        }
                    }

                },

                scales: {

                    x: {
                        grid: {
                            display: false
                        },

                        ticks: {
                            font: {
                                size: 10
                            }
                        }
                    },

                    y: {

                        beginAtZero: true,

                        ticks: {
                            precision: 0,
                            stepSize: 1,

                            font: {
                                size: 10
                            }
                        },

                        grid: {
                            color: '#edf1f5'
                        }

                    }

                }

            }

        });

    }

});

</script>

<?php include 'dashboard_footer.php'; ?>
