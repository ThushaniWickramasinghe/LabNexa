<?php
require_once __DIR__ . '/init.php';

$db = dbConn();

$pageTitle = 'Dashboard';
$activePage = 'dashboard';

date_default_timezone_set('Asia/Colombo');

/* ---------------------------------------
   HELPER FUNCTIONS
--------------------------------------- */

function labDashboardEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function labDashboardFetchOne($db, string $sql): array
{
    try {
        $result = $db->query($sql);

        if ($result) {
            return $result->fetch_assoc() ?: [];
        }
    } catch (Throwable $e) {
        error_log('LabNexa dashboard query error: ' . $e->getMessage());
    }

    return [];
}

function labDashboardFetchAll($db, string $sql): array
{
    try {
        $result = $db->query($sql);

        if ($result) {
            return $result->fetch_all(MYSQLI_ASSOC);
        }
    } catch (Throwable $e) {
        error_log('LabNexa dashboard query error: ' . $e->getMessage());
    }

    return [];
}

function labDashboardNumber($value): string
{
    return number_format((float)($value ?? 0));
}

/* ---------------------------------------
   DASHBOARD SUMMARY
--------------------------------------- */

$userStats = labDashboardFetchOne($db, "
    SELECT
        COUNT(*) AS TotalUsers,
        SUM(CASE WHEN Status = 1 THEN 1 ELSE 0 END) AS ActiveUsers
    FROM users
    WHERE UserType <> 'admin' OR UserType IS NULL
");

$equipmentStats = labDashboardFetchOne($db, "
    SELECT
        COUNT(*) AS TotalEquipment,
        SUM(AvailabilityStatus = 'Available') AS AvailableEquipment,
        SUM(AvailabilityStatus = 'Reserved') AS ReservedEquipment,
        SUM(AvailabilityStatus = 'Under Maintenance') AS MaintenanceEquipment,
        SUM(AvailabilityStatus = 'Unavailable') AS UnavailableEquipment
    FROM equipment
");

$reservationStats = labDashboardFetchOne($db, "
    SELECT
        COUNT(*) AS TotalReservations,
        SUM(Status = 'Pending') AS PendingReservations,
        SUM(Status = 'Approved') AS ApprovedReservations,
        SUM(Status = 'Handed Over') AS HandedOverReservations,
        SUM(Status = 'Overdue') AS OverdueReservations,
        SUM(Status = 'Returned') AS ReturnedReservations,
        SUM(Status = 'Rejected') AS RejectedReservations,
        SUM(Status = 'Cancelled') AS CancelledReservations
    FROM reservations
");

$maintenanceStats = labDashboardFetchOne($db, "
    SELECT
        COUNT(*) AS TotalMaintenance,
        SUM(Status = 'In Progress') AS OngoingMaintenance,
        SUM(Status = 'Completed') AS CompletedMaintenance
    FROM maintenance
");

$fineStats = labDashboardFetchOne($db, "
    SELECT
        COALESCE(SUM(TotalFee), 0) AS TotalFines,
        COALESCE(SUM(PaidAmount), 0) AS PaidFines,
        COALESCE(SUM(
            CASE
                WHEN FeeStatus <> 'Waived'
                THEN GREATEST(TotalFee - PaidAmount, 0)
                ELSE 0
            END
        ), 0) AS OutstandingFines
    FROM late_fees
");

/* ---------------------------------------
   RECENT RESERVATIONS
--------------------------------------- */

$recentReservations = labDashboardFetchAll($db, "
    SELECT
        r.ReservationId,
        r.StartDate,
        r.PickupTime,
        r.EndDate,
        r.ReturnTime,
        r.Status,
        r.RequestedAt,
        u.FirstName,
        u.LastName,
        e.EquipmentName,
        e.SerialNumber
    FROM reservations r
    LEFT JOIN users u ON r.UserId = u.UserId
    LEFT JOIN equipment e ON r.EquipmentId = e.EquipmentId
    ORDER BY r.RequestedAt DESC, r.ReservationId DESC
    LIMIT 8
");

/* ---------------------------------------
   CALENDAR RESERVATIONS
--------------------------------------- */

$calendarReservations = labDashboardFetchAll($db, "
    SELECT
        r.ReservationId,
        r.StartDate,
        r.PickupTime,
        r.EndDate,
        r.ReturnTime,
        r.Status,
        r.Purpose,
        u.FirstName,
        u.LastName,
        e.EquipmentName,
        e.SerialNumber
    FROM reservations r
    LEFT JOIN users u ON r.UserId = u.UserId
    LEFT JOIN equipment e ON r.EquipmentId = e.EquipmentId
    WHERE r.StartDate IS NOT NULL
    ORDER BY r.StartDate ASC, r.PickupTime ASC
    LIMIT 500
");

$calendarEvents = [];

foreach ($calendarReservations as $reservation) {

    $startDate = $reservation['StartDate'] ?? '';
    $endDate = $reservation['EndDate'] ?? '';

    if (empty($startDate)) {
        continue;
    }

    $pickupTime = !empty($reservation['PickupTime'])
        ? $reservation['PickupTime']
        : '00:00:00';

    $returnTime = !empty($reservation['ReturnTime'])
        ? $reservation['ReturnTime']
        : '23:59:00';

    $startTimestamp = strtotime($startDate . ' ' . $pickupTime);

    if ($startTimestamp === false) {
        continue;
    }

    $startDateTime = date('Y-m-d\TH:i:s', $startTimestamp);

    $endDateTime = null;

    if (!empty($endDate)) {
        $endTimestamp = strtotime($endDate . ' ' . $returnTime);

        if ($endTimestamp !== false && $endTimestamp > $startTimestamp) {
            $endDateTime = date('Y-m-d\TH:i:s', $endTimestamp);
        }
    }

    $userName = trim(
        ($reservation['FirstName'] ?? '') . ' ' .
        ($reservation['LastName'] ?? '')
    );

    $equipmentName = $reservation['EquipmentName'] ?? 'Equipment';
    $status = $reservation['Status'] ?? 'Pending';

    $calendarEvents[] = [
        'id' => (string)$reservation['ReservationId'],

        'title' => $equipmentName . ' · ' . ($userName ?: 'User'),

        'start' => $startDateTime,
        'end' => $endDateTime,

        'allDay' => false,

        'extendedProps' => [
            'reservationId' => $reservation['ReservationId'],
            'equipment' => $equipmentName,
            'serial' => $reservation['SerialNumber'] ?? 'N/A',
            'user' => $userName ?: 'N/A',
            'status' => $status,
            'pickup' => $startDate . ' ' . $pickupTime,
            'return' => !empty($endDate)
                ? $endDate . ' ' . $returnTime
                : 'N/A',
            'purpose' => $reservation['Purpose'] ?? 'N/A'
        ]
    ];
}

/* ---------------------------------------
   MONTHLY ANALYTICS
--------------------------------------- */

$currentYear = (int)date('Y');

$monthlyRows = labDashboardFetchAll($db, "
    SELECT
        MONTH(RequestedAt) AS MonthNumber,
        COUNT(*) AS TotalReservations
    FROM reservations
    WHERE YEAR(RequestedAt) = {$currentYear}
    GROUP BY MONTH(RequestedAt)
    ORDER BY MONTH(RequestedAt)
");

$monthlyReservationCounts = array_fill(1, 12, 0);

foreach ($monthlyRows as $row) {
    $month = (int)$row['MonthNumber'];

    if ($month >= 1 && $month <= 12) {
        $monthlyReservationCounts[$month] = (int)$row['TotalReservations'];
    }
}

/* ---------------------------------------
   STATUS ANALYTICS
--------------------------------------- */

$reservationStatusRows = labDashboardFetchAll($db, "
    SELECT Status, COUNT(*) AS Total
    FROM reservations
    GROUP BY Status
");

/*
 * Always include all four equipment statuses,
 * even when a status has zero equipment records.
 */

$equipmentStatusRows = labDashboardFetchAll($db, "
    SELECT
        status_list.AvailabilityStatus,
        COUNT(e.EquipmentId) AS Total
    FROM (
        SELECT 'Available' AS AvailabilityStatus
        UNION ALL
        SELECT 'Reserved'
        UNION ALL
        SELECT 'Under Maintenance'
        UNION ALL
        SELECT 'Unavailable'
    ) AS status_list
    LEFT JOIN equipment e
        ON e.AvailabilityStatus = status_list.AvailabilityStatus
    GROUP BY status_list.AvailabilityStatus
    ORDER BY FIELD(
        status_list.AvailabilityStatus,
        'Available',
        'Reserved',
        'Under Maintenance',
        'Unavailable'
    )
");

/* ---------------------------------------
   ONGOING MAINTENANCE
--------------------------------------- */

$ongoingMaintenance = labDashboardFetchAll($db, "
    SELECT
        m.MaintenanceId,
        m.MaintenanceType,
        m.StartDate,
        m.EndDate,
        m.Status,
        e.EquipmentName,
        e.SerialNumber
    FROM maintenance m
    LEFT JOIN equipment e ON m.EquipmentId = e.EquipmentId
    WHERE m.Status = 'In Progress'
    ORDER BY m.StartDate DESC
    LIMIT 5
");

/* ---------------------------------------
   GRAPH DATA
--------------------------------------- */

$monthLabels = [
    'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
    'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'
];

$monthlyValues = array_values($monthlyReservationCounts);

$reservationStatusLabels = [];
$reservationStatusValues = [];

foreach ($reservationStatusRows as $row) {
    $reservationStatusLabels[] = $row['Status'];
    $reservationStatusValues[] = (int)$row['Total'];
}

/* Equipment status data and shared colours */

$equipmentStatusLabels = [];
$equipmentStatusValues = [];

$equipmentColors = [
    'Available' => '#29945b',
    'Reserved' => '#2879b9',
    'Under Maintenance' => '#d99a36',
    'Unavailable' => '#d9534f'
];

foreach ($equipmentStatusRows as $row) {
    $equipmentStatusLabels[] = $row['AvailabilityStatus'];
    $equipmentStatusValues[] = (int)$row['Total'];
}

/* Match graph colours to the actual equipment status labels */

$equipmentChartColors = [];

foreach ($equipmentStatusLabels as $label) {
    $equipmentChartColors[] = $equipmentColors[$label] ?? '#8799aa';
}

/* ---------------------------------------
   SUMMARY VALUES
--------------------------------------- */

$totalUsers = (int)($userStats['TotalUsers'] ?? 0);
$activeUsers = (int)($userStats['ActiveUsers'] ?? 0);

$totalEquipment = (int)($equipmentStats['TotalEquipment'] ?? 0);
$availableEquipment = (int)($equipmentStats['AvailableEquipment'] ?? 0);

$totalReservations = (int)($reservationStats['TotalReservations'] ?? 0);
$pendingReservations = (int)($reservationStats['PendingReservations'] ?? 0);
$approvedReservations = (int)($reservationStats['ApprovedReservations'] ?? 0);
$overdueReservations = (int)($reservationStats['OverdueReservations'] ?? 0);

$ongoingMaintenanceCount = (int)($maintenanceStats['OngoingMaintenance'] ?? 0);

$totalFines = (float)($fineStats['TotalFines'] ?? 0);
$paidFines = (float)($fineStats['PaidFines'] ?? 0);
$outstandingFines = (float)($fineStats['OutstandingFines'] ?? 0);

ob_start();
?>

<style>
.dashboard-page {
    padding: 25px;
    color: #294766;
    background: #f7f9fc;
    min-height: 100vh;
}

.dashboard-page * {
    box-sizing: border-box;
}

.dashboard-page .dashboard-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 24px;
    flex-wrap: wrap;
}

.dashboard-page .dashboard-heading h2 {
    color: #102a43;
    font-size: 25px;
    font-weight: 700;
    margin: 0 0 6px;
}

.dashboard-page .dashboard-heading p {
    color: #71869d;
    font-size: 13px;
    margin: 0;
}

.dashboard-page .dashboard-date {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 9px;
    padding: 10px 15px;
    color: #294766;
    font-size: 13px;
    font-weight: 600;
}

/* SUMMARY CARDS */

.dashboard-page .summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 22px;
}

.dashboard-page .summary-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 19px;
    box-shadow: 0 3px 12px rgba(30,65,100,.035);
    display: flex;
    align-items: center;
    gap: 15px;
    min-width: 0;
}

.dashboard-page .summary-icon {
    width: 49px;
    height: 49px;
    min-width: 49px;
    border-radius: 11px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 21px;
}

.dashboard-page .icon-blue {
    background: #eaf3fc;
    color: #2474b5;
}

.dashboard-page .icon-green {
    background: #eaf7ef;
    color: #26935b;
}

.dashboard-page .icon-orange {
    background: #fff4e5;
    color: #d28a22;
}

.dashboard-page .icon-purple {
    background: #f1edfc;
    color: #8061c7;
}

.dashboard-page .icon-red {
    background: #fff0ef;
    color: #d75c55;
}

.dashboard-page .dashboard-card-link {
    text-decoration: none;
    color: inherit;
    cursor: pointer;
    transition: all .2s ease;
}

.dashboard-page .dashboard-card-link:hover {
    transform: translateY(-4px);
    border-color: #cbddec;
    box-shadow: 0 7px 20px rgba(30,65,100,.09);
}

.dashboard-page .dashboard-card-link:focus-visible {
    outline: 3px solid rgba(36,116,181,.35);
    outline-offset: 3px;
}

.dashboard-page .summary-info {
    min-width: 0;
}

.dashboard-page .summary-info h3 {
    font-size: 24px;
    font-weight: 700;
    color: #102a43;
    margin: 0 0 3px;
}

.dashboard-page .summary-info p {
    font-size: 12px;
    color: #71869d;
    margin: 0;
}

.dashboard-page .card-link-text {
    display: inline-block;
    margin-top: 7px;
    color: #2474b5;
    font-size: 11px;
    font-weight: 600;
}

.dashboard-page .card-link-text i {
    margin-left: 3px;
    font-size: 10px;
    transition: transform .2s ease;
}

.dashboard-page .dashboard-card-link:hover .card-link-text i {
    transform: translateX(4px);
}

/* DASHBOARD SECTIONS */

.dashboard-page .dashboard-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 3px 12px rgba(30,65,100,.035);
    margin-bottom: 20px;
    min-width: 0;
}

.dashboard-page .section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 17px;
    flex-wrap: wrap;
}

.dashboard-page .section-heading h5 {
    font-size: 16px;
    font-weight: 700;
    color: #102a43;
    margin: 0;
}

.dashboard-page .section-heading p {
    font-size: 12px;
    color: #8799aa;
    margin: 4px 0 0;
}

.dashboard-page .section-link {
    color: #2474b5;
    text-decoration: none;
    font-size: 12px;
    font-weight: 600;
}

.dashboard-page .section-link:hover {
    color: #102a43;
}

/* ---------------------------------------
   IMPROVED RESERVATION CALENDAR
--------------------------------------- */

.dashboard-page .calendar-card {
    padding: 22px;
}

.dashboard-page .calendar-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 18px;
}

.dashboard-page .calendar-heading {
    display: flex;
    align-items: center;
    gap: 11px;
}

.dashboard-page .calendar-heading-icon {
    width: 43px;
    height: 43px;
    border-radius: 10px;
    background: #eaf3fc;
    color: #2474b5;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 19px;
}

.dashboard-page .calendar-heading h5 {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}

.dashboard-page .calendar-heading p {
    color: #8799aa;
    font-size: 12px;
    margin: 4px 0 0;
}

.dashboard-page .calendar-summary {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 19px;
}

.dashboard-page .calendar-summary-item {
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 8px 12px;
    border: 1px solid #e9eff5;
    background: #fbfcfe;
    border-radius: 8px;
    font-size: 11px;
    color: #61768b;
}

.dashboard-page .calendar-summary-item strong {
    color: #102a43;
    font-size: 13px;
}

.dashboard-page .calendar-summary-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
}

.dashboard-page .calendar-filter-area {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    padding: 13px 0;
    margin-bottom: 8px;
    border-top: 1px solid #edf1f5;
    border-bottom: 1px solid #edf1f5;
}

.dashboard-page .calendar-filter-label {
    font-size: 11px;
    font-weight: 700;
    color: #71869d;
    margin-right: 4px;
}

.dashboard-page .calendar-filters {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
}

.dashboard-page .calendar-filter {
    border: 1px solid #e2eaf1;
    background: #fff;
    color: #52677d;
    border-radius: 20px;
    padding: 6px 11px;
    font-size: 11px;
    font-weight: 600;
    cursor: pointer;
    transition: all .2s ease;
}

.dashboard-page .calendar-filter:hover {
    border-color: #2474b5;
    color: #2474b5;
}

.dashboard-page .calendar-filter.active {
    background: #1769aa;
    border-color: #1769aa;
    color: #fff;
}

.dashboard-page .calendar-filter .filter-count {
    margin-left: 4px;
    opacity: .8;
}

.dashboard-page .calendar-instruction {
    color: #8799aa;
    font-size: 11px;
    margin: 12px 0 0;
}

/* FullCalendar appearance */

.dashboard-page #reservationCalendar {
    min-height: 500px;
    font-size: 12px;
}

.dashboard-page .fc {
    color: #294766;
}

.dashboard-page .fc .fc-toolbar {
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 19px !important;
}

.dashboard-page .fc .fc-toolbar-title {
    color: #102a43;
    font-size: 19px;
    font-weight: 700;
}

.dashboard-page .fc .fc-button {
    background: #fff;
    color: #52677d;
    border: 1px solid #dce6ef;
    border-radius: 7px;
    padding: 7px 12px;
    font-size: 11px;
    font-weight: 600;
    text-transform: none;
    box-shadow: none !important;
}

.dashboard-page .fc .fc-button:hover {
    background: #f0f6fb;
    border-color: #b9d0e4;
    color: #1769aa;
}

.dashboard-page .fc .fc-button-primary:not(:disabled).fc-button-active,
.dashboard-page .fc .fc-button-primary:not(:disabled):active {
    background: #1769aa;
    border-color: #1769aa;
    color: #fff;
}

.dashboard-page .fc .fc-button:disabled {
    opacity: .45;
}

.dashboard-page .fc .fc-button:focus {
    box-shadow: none !important;
}

.dashboard-page .fc .fc-daygrid-day {
    transition: background .15s ease;
}

.dashboard-page .fc .fc-daygrid-day-frame {
    min-height: 105px;
}

.dashboard-page .fc .fc-daygrid-day-number {
    color: #52677d;
    text-decoration: none;
    font-weight: 600;
    padding: 8px;
}

.dashboard-page .fc .fc-col-header-cell {
    background: #f6f9fc;
}

.dashboard-page .fc .fc-col-header-cell-cushion {
    color: #61768b;
    text-decoration: none;
    font-weight: 700;
    font-size: 11px;
    padding: 11px 5px;
}

.dashboard-page .fc .fc-day-today {
    background: #eff7fd !important;
}

.dashboard-page .fc .fc-day-today .fc-daygrid-day-number {
    background: #1769aa;
    color: #fff;
    border-radius: 50%;
    width: 27px;
    height: 27px;
    display: flex;
    justify-content: center;
    align-items: center;
    margin: 4px;
    padding: 0;
}

.dashboard-page .fc .fc-daygrid-event {
    border: none !important;
    border-radius: 5px;
    margin: 2px 4px;
    padding: 4px 6px;
    font-size: 10px;
    font-weight: 600;
    cursor: pointer;
}

.dashboard-page .fc .fc-event-time {
    font-weight: 700;
}

.dashboard-page .fc .fc-event-title {
    font-weight: 600;
}

.dashboard-page .fc .fc-daygrid-more-link {
    color: #1769aa;
    font-size: 10px;
    font-weight: 700;
    text-decoration: none;
}

.dashboard-page .fc .fc-timegrid-slot-label {
    color: #71869d;
    font-size: 10px;
}

.dashboard-page .fc .fc-timegrid-event {
    border: none;
    border-radius: 5px;
    padding: 3px;
    font-size: 10px;
    cursor: pointer;
}

.dashboard-page .fc .fc-list {
    border: 1px solid #e9eff5;
    border-radius: 8px;
    overflow: hidden;
}

.dashboard-page .fc .fc-list-day-cushion {
    background: #f5f8fb;
    color: #294766;
}

.dashboard-page .fc .fc-list-event:hover td {
    background: #f5f9fd;
}

.dashboard-page .fc .fc-list-event-title a {
    color: #294766;
    text-decoration: none;
    font-weight: 600;
}

.dashboard-page .fc .fc-list-event-time {
    color: #71869d;
}

.dashboard-page .fc .fc-list-empty {
    background: #fff;
}

.dashboard-page .fc .fc-list-empty-cushion {
    color: #8799aa;
}

.dashboard-page .fc .fc-highlight {
    background: rgba(36,116,181,.09);
}

/* CHARTS */

.dashboard-page .chart-grid {
    display: grid;
    grid-template-columns: 1.5fr 1fr;
    gap: 20px;
}

.dashboard-page .chart-container {
    position: relative;
    height: 290px;
    width: 100%;
}

/* STATUS LIST */

.dashboard-page .status-list {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.dashboard-page .status-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 13px;
    gap: 10px;
}

.dashboard-page .status-label {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #52677d;
}

.dashboard-page .status-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    display: inline-block;
}

.dashboard-page .status-count {
    font-weight: 700;
    color: #102a43;
}

/* TABLES */

.dashboard-page .table-responsive {
    overflow-x: auto;
}

.dashboard-page .dashboard-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

.dashboard-page .dashboard-table thead th {
    background: #f5f8fb;
    color: #61768b;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .35px;
    padding: 12px 13px;
    border-bottom: 1px solid #e9eff5;
    white-space: nowrap;
}

.dashboard-page .dashboard-table tbody td {
    padding: 13px;
    font-size: 12px;
    color: #52677d;
    border-bottom: 1px solid #edf1f5;
    vertical-align: middle;
}

.dashboard-page .dashboard-table tbody tr:last-child td {
    border-bottom: none;
}

.dashboard-page .dashboard-table tbody tr:hover {
    background: #fafcff;
}

.dashboard-page .table-primary-text {
    font-weight: 600;
    color: #294766;
}

.dashboard-page .table-secondary-text {
    font-size: 11px;
    color: #8a9aab;
    margin-top: 3px;
}

.dashboard-page .status-badge {
    display: inline-block;
    padding: 5px 9px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.dashboard-page .badge-pending {
    background: #fff4df;
    color: #b7791f;
}

.dashboard-page .badge-approved {
    background: #e8f2fc;
    color: #2474b5;
}

.dashboard-page .badge-handed {
    background: #f0eafd;
    color: #7755b5;
}

.dashboard-page .badge-returned {
    background: #e8f7ee;
    color: #23834b;
}

.dashboard-page .badge-overdue {
    background: #fff0ef;
    color: #cb4942;
}

.dashboard-page .badge-rejected,
.dashboard-page .badge-cancelled {
    background: #f0f1f3;
    color: #687789;
}

/* BOTTOM SECTIONS */

.dashboard-page .bottom-grid {
    display: grid;
    grid-template-columns: 1.3fr 1fr;
    gap: 20px;
}

.dashboard-page .maintenance-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 0;
    border-bottom: 1px solid #edf1f5;
}

.dashboard-page .maintenance-item:last-child {
    border-bottom: none;
}

.dashboard-page .maintenance-name {
    font-size: 13px;
    color: #294766;
    font-weight: 600;
}

.dashboard-page .maintenance-detail {
    color: #8a9aab;
    font-size: 11px;
    margin-top: 4px;
}

.dashboard-page .fine-summary {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 13px 0;
    border-bottom: 1px solid #edf1f5;
    font-size: 13px;
    gap: 10px;
}

.dashboard-page .fine-summary:last-child {
    border-bottom: none;
}

.dashboard-page .fine-summary span {
    color: #71869d;
}

.dashboard-page .fine-summary strong {
    color: #102a43;
    font-size: 14px;
}

/* RESERVATION DETAILS MODAL */

.dashboard-page .event-modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 99999;
    background: rgba(16,42,67,.48);
    align-items: center;
    justify-content: center;
    padding: 15px;
}

.dashboard-page .event-modal.show {
    display: flex;
}

.dashboard-page .event-modal-content {
    width: 100%;
    max-width: 480px;
    max-height: 90vh;
    overflow-y: auto;
    background: #fff;
    border-radius: 14px;
    padding: 24px;
    box-shadow: 0 12px 35px rgba(0,0,0,.15);
    animation: calendarModalIn .2s ease;
}

@keyframes calendarModalIn {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.dashboard-page .event-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
}

.dashboard-page .event-modal-header h5 {
    color: #102a43;
    font-weight: 700;
    margin: 0;
    font-size: 17px;
}

.dashboard-page .event-close {
    border: none;
    background: #f2f5f8;
    color: #71869d;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    font-size: 21px;
    cursor: pointer;
}

.dashboard-page .event-close:hover {
    background: #e7edf3;
    color: #102a43;
}

.dashboard-page .modal-reservation-id {
    background: #f2f7fc;
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 12px;
    color: #1769aa;
    font-size: 13px;
    font-weight: 700;
}

.dashboard-page .event-detail {
    padding: 12px 0;
    border-bottom: 1px solid #edf1f5;
    display: flex;
    justify-content: space-between;
    gap: 15px;
    font-size: 12px;
}

.dashboard-page .event-detail:last-child {
    border-bottom: none;
}

.dashboard-page .event-detail span {
    color: #71869d;
}

.dashboard-page .event-detail strong {
    color: #294766;
    text-align: right;
    overflow-wrap: anywhere;
    max-width: 65%;
}

.dashboard-page .modal-footer-actions {
    display: flex;
    justify-content: flex-end;
    gap: 9px;
    margin-top: 20px;
}

/* EMPTY STATES */

.dashboard-page .empty-state {
    text-align: center;
    color: #8a9aab;
    padding: 25px 10px;
    font-size: 13px;
}

.dashboard-page .empty-state i {
    font-size: 25px;
    margin-bottom: 8px;
    display: block;
}

/* RESPONSIVE */

@media (max-width: 1100px) {
    .dashboard-page .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .dashboard-page .chart-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 700px) {
    .dashboard-page {
        padding: 15px;
    }

    .dashboard-page .summary-grid {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .dashboard-page .summary-card {
        padding: 13px;
        gap: 10px;
    }

    .dashboard-page .summary-icon {
        width: 39px;
        height: 39px;
        min-width: 39px;
        font-size: 17px;
    }

    .dashboard-page .summary-info h3 {
        font-size: 20px;
    }

    .dashboard-page .summary-info p {
        font-size: 10px;
    }

    .dashboard-page .bottom-grid {
        grid-template-columns: 1fr;
    }

    .dashboard-page .dashboard-card {
        padding: 15px;
    }

    .dashboard-page .calendar-card {
        padding: 15px;
    }

    .dashboard-page #reservationCalendar {
        min-height: 420px;
    }

    .dashboard-page .fc .fc-toolbar {
        justify-content: center;
    }

    .dashboard-page .fc .fc-toolbar-title {
        font-size: 15px;
    }

    .dashboard-page .fc .fc-daygrid-day-frame {
        min-height: 75px;
    }

    .dashboard-page .calendar-summary-item {
        padding: 7px 9px;
    }
}

@media (max-width: 400px) {
    .dashboard-page .summary-grid {
        grid-template-columns: 1fr;
    }

    .dashboard-page .calendar-filters {
        gap: 5px;
    }

    .dashboard-page .calendar-filter {
        padding: 6px 8px;
        font-size: 10px;
    }
}

@media print {
    .dashboard-page {
        padding: 0;
        background: #fff;
    }

    .dashboard-page .event-modal {
        display: none !important;
    }
}
</style>

<div class="dashboard-page">

    <!-- PAGE HEADING -->

    <div class="dashboard-heading">
        <div>
            <h2>Dashboard Overview</h2>
            <p>Monitor laboratory activities, reservations and equipment.</p>
        </div>

        <div class="dashboard-date">
            <i class="far fa-calendar-alt me-2"></i>
            <?= date('d F Y') ?>
        </div>
    </div>

    <!-- SUMMARY CARDS -->

    <div class="summary-grid">

        <a href="/labnexa/system/user/manage.php"
           class="summary-card dashboard-card-link">
            <div class="summary-icon icon-blue">
                <i class="fas fa-users"></i>
            </div>
            <div class="summary-info">
                <h3><?= labDashboardNumber($totalUsers) ?></h3>
                <p>Registered Users</p>
                <span class="card-link-text">View Users <i class="fas fa-arrow-right"></i></span>
            </div>
        </a>

        <a href="/labnexa/system/equipment/manage.php"
           class="summary-card dashboard-card-link">
            <div class="summary-icon icon-green">
                <i class="fas fa-microchip"></i>
            </div>
            <div class="summary-info">
                <h3><?= labDashboardNumber($totalEquipment) ?></h3>
                <p>Total Equipment</p>
                <span class="card-link-text">View Equipment <i class="fas fa-arrow-right"></i></span>
            </div>
        </a>

        <a href="/labnexa/system/reservation/manage.php"
           class="summary-card dashboard-card-link">
            <div class="summary-icon icon-orange">
                <i class="fas fa-clock"></i>
            </div>
            <div class="summary-info">
                <h3><?= labDashboardNumber($pendingReservations) ?></h3>
                <p>Pending Reservations</p>
                <span class="card-link-text">Review Requests <i class="fas fa-arrow-right"></i></span>
            </div>
        </a>

        <a href="/labnexa/system/reservation/manage.php"
           class="summary-card dashboard-card-link">
            <div class="summary-icon icon-purple">
                <i class="fas fa-calendar-check"></i>
            </div>
            <div class="summary-info">
                <h3><?= labDashboardNumber($approvedReservations) ?></h3>
                <p>Approved Reservations</p>
                <span class="card-link-text">View Reservations <i class="fas fa-arrow-right"></i></span>
            </div>
        </a>

        <a href="/labnexa/system/equipment/manage.php"
           class="summary-card dashboard-card-link">
            <div class="summary-icon icon-blue">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="summary-info">
                <h3><?= labDashboardNumber($availableEquipment) ?></h3>
                <p>Available Equipment</p>
                <span class="card-link-text">View Equipment <i class="fas fa-arrow-right"></i></span>
            </div>
        </a>

        <a href="/labnexa/system/booking/manage.php"
           class="summary-card dashboard-card-link">
            <div class="summary-icon icon-red">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <div class="summary-info">
                <h3><?= labDashboardNumber($overdueReservations) ?></h3>
                <p>Overdue Reservations</p>
                <span class="card-link-text">View Overdue <i class="fas fa-arrow-right"></i></span>
            </div>
        </a>

        <a href="/labnexa/system/maintenance/manage.php"
           class="summary-card dashboard-card-link">
            <div class="summary-icon icon-orange">
                <i class="fas fa-tools"></i>
            </div>
            <div class="summary-info">
                <h3><?= labDashboardNumber($ongoingMaintenanceCount) ?></h3>
                <p>Ongoing Maintenance</p>
                <span class="card-link-text">View Maintenance <i class="fas fa-arrow-right"></i></span>
            </div>
        </a>

        <a href="/labnexa/system/user/manage.php"
           class="summary-card dashboard-card-link">
            <div class="summary-icon icon-green">
                <i class="fas fa-user-check"></i>
            </div>
            <div class="summary-info">
                <h3><?= labDashboardNumber($activeUsers) ?></h3>
                <p>Active Users</p>
                <span class="card-link-text">View Active Users <i class="fas fa-arrow-right"></i></span>
            </div>
        </a>

    </div>

    <!-- IMPROVED RESERVATION CALENDAR -->

    <div class="dashboard-card calendar-card">

        <div class="calendar-top">

            <div class="calendar-heading">

                <div class="calendar-heading-icon">
                    <i class="far fa-calendar-alt"></i>
                </div>

                <div>
                    <h5>Reservation Calendar</h5>
                    <p>View and track equipment reservations.</p>
                </div>

            </div>

            <a href="/labnexa/system/reservation/manage.php"
               class="section-link">
                Manage Reservations
                <i class="fas fa-arrow-right ms-1"></i>
            </a>

        </div>

        <!-- RESERVATION COUNTS -->

        <div class="calendar-summary">

            <div class="calendar-summary-item">
                <span class="calendar-summary-dot" style="background:#2879b9;"></span>
                Total
                <strong id="calendarTotalCount">0</strong>
            </div>

            <div class="calendar-summary-item">
                <span class="calendar-summary-dot" style="background:#d99a36;"></span>
                Pending
                <strong id="calendarPendingCount">0</strong>
            </div>

            <div class="calendar-summary-item">
                <span class="calendar-summary-dot" style="background:#2879b9;"></span>
                Approved
                <strong id="calendarApprovedCount">0</strong>
            </div>

            <div class="calendar-summary-item">
                <span class="calendar-summary-dot" style="background:#8564c5;"></span>
                Handed Over
                <strong id="calendarHandedCount">0</strong>
            </div>

            <div class="calendar-summary-item">
                <span class="calendar-summary-dot" style="background:#d9534f;"></span>
                Overdue
                <strong id="calendarOverdueCount">0</strong>
            </div>

        </div>

        <!-- STATUS FILTERS -->

        <div class="calendar-filter-area">

            <div class="calendar-filters">

                <span class="calendar-filter-label">FILTER:</span>

                <button type="button"
                        class="calendar-filter active"
                        data-status="All">
                    All
                    <span class="filter-count" id="filterAllCount">0</span>
                </button>

                <button type="button"
                        class="calendar-filter"
                        data-status="Pending">
                    Pending
                    <span class="filter-count" id="filterPendingCount">0</span>
                </button>

                <button type="button"
                        class="calendar-filter"
                        data-status="Approved">
                    Approved
                    <span class="filter-count" id="filterApprovedCount">0</span>
                </button>

                <button type="button"
                        class="calendar-filter"
                        data-status="Handed Over">
                    Handed Over
                    <span class="filter-count" id="filterHandedCount">0</span>
                </button>

                <button type="button"
                        class="calendar-filter"
                        data-status="Overdue">
                    Overdue
                    <span class="filter-count" id="filterOverdueCount">0</span>
                </button>

                <button type="button"
                        class="calendar-filter"
                        data-status="Returned">
                    Returned
                </button>

                <button type="button"
                        class="calendar-filter"
                        data-status="Rejected">
                    Rejected
                </button>

                <button type="button"
                        class="calendar-filter"
                        data-status="Cancelled">
                    Cancelled
                </button>

            </div>

        </div>

        <div id="reservationCalendar"></div>

        <p class="calendar-instruction">
            <i class="fas fa-info-circle me-1"></i>
            Select a reservation to view its complete details. Use the calendar buttons to change the view.
        </p>

    </div>

    <!-- ANALYTICS -->

    <div class="chart-grid">

        <div class="dashboard-card">

            <div class="section-heading">
                <div>
                    <h5>Monthly Reservation Trends</h5>
                    <p>Reservation requests received during <?= $currentYear ?>.</p>
                </div>
            </div>

            <div class="chart-container">
                <canvas id="monthlyReservationsChart"></canvas>
            </div>

        </div>

        <div class="dashboard-card">

            <div class="section-heading">
                <div>
                    <h5>Equipment Availability</h5>
                    <p>Current equipment status distribution.</p>
                </div>
            </div>

            <div class="chart-container">
                <canvas id="equipmentStatusChart"></canvas>
            </div>

        </div>

    </div>

    <!-- RESERVATION STATUS AND FINE SUMMARY -->

    <div class="bottom-grid">

        <div class="dashboard-card">

            <div class="section-heading">
                <div>
                    <h5>Reservation Status Overview</h5>
                    <p>Current distribution of reservation requests.</p>
                </div>
            </div>

            <?php if (!empty($reservationStatusRows)): ?>

                <div class="status-list">

                    <?php
                    $statusColors = [
                        'Pending' => '#d99a36',
                        'Approved' => '#2879b9',
                        'Handed Over' => '#8564c5',
                        'Overdue' => '#d9534f',
                        'Returned' => '#29945b',
                        'Rejected' => '#8b98a7',
                        'Cancelled' => '#a5aeb8'
                    ];

                    foreach ($reservationStatusRows as $statusRow):
                        $statusName = $statusRow['Status'] ?? 'Unknown';
                        $statusColor = $statusColors[$statusName] ?? '#8799aa';
                    ?>

                        <div class="status-item">
                            <div class="status-label">
                                <span class="status-dot"
                                      style="background:<?= labDashboardEscape($statusColor) ?>"></span>
                                <?= labDashboardEscape($statusName) ?>
                            </div>

                            <span class="status-count">
                                <?= labDashboardNumber($statusRow['Total']) ?>
                            </span>
                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty-state">
                    <i class="fas fa-chart-pie"></i>
                    No reservation data available.
                </div>

            <?php endif; ?>

        </div>

        <div class="dashboard-card">

            <div class="section-heading">
                <div>
                    <h5>Fine Summary</h5>
                    <p>Overview of laboratory late fees.</p>
                </div>

                <a href="/labnexa/system/fine/manage.php"
                   class="section-link">
                    View Fines <i class="fas fa-arrow-right ms-1"></i>
                </a>
            </div>

            <div class="fine-summary">
                <span>Total Generated Fines</span>
                <strong>Rs. <?= number_format($totalFines, 2) ?></strong>
            </div>

            <div class="fine-summary">
                <span>Collected Payments</span>
                <strong style="color:#26935b;">
                    Rs. <?= number_format($paidFines, 2) ?>
                </strong>
            </div>

            <div class="fine-summary">
                <span>Outstanding Balance</span>
                <strong style="color:#d9534f;">
                    Rs. <?= number_format($outstandingFines, 2) ?>
                </strong>
            </div>

            <div class="fine-summary">
                <span>Total Reservations</span>
                <strong><?= labDashboardNumber($totalReservations) ?></strong>
            </div>

        </div>

    </div>

    <!-- RECENT RESERVATIONS -->

    <div class="dashboard-card">

        <div class="section-heading">
            <div>
                <h5>Recent Reservations</h5>
                <p>Latest reservation requests submitted by users.</p>
            </div>

            <a href="/labnexa/system/reservation/manage.php"
               class="section-link">
                View All <i class="fas fa-arrow-right ms-1"></i>
            </a>
        </div>

        <div class="table-responsive">

            <table class="dashboard-table">

                <thead>
                    <tr>
                        <th>Reservation ID</th>
                        <th>User</th>
                        <th>Equipment</th>
                        <th>Pickup Date</th>
                        <th>Return Date</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!empty($recentReservations)): ?>

                        <?php foreach ($recentReservations as $reservation): ?>

                            <?php
                            $status = $reservation['Status'] ?? '';

                            $badgeClasses = [
                                'Pending' => 'badge-pending',
                                'Approved' => 'badge-approved',
                                'Handed Over' => 'badge-handed',
                                'Overdue' => 'badge-overdue',
                                'Returned' => 'badge-returned',
                                'Rejected' => 'badge-rejected',
                                'Cancelled' => 'badge-cancelled'
                            ];

                            $badgeClass = $badgeClasses[$status] ?? 'badge-cancelled';
                            ?>

                            <tr>

                                <td>
                                    <span class="table-primary-text">
                                        #<?= labDashboardEscape($reservation['ReservationId']) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="table-primary-text">
                                        <?= labDashboardEscape(
                                            trim(
                                                ($reservation['FirstName'] ?? '') . ' ' .
                                                ($reservation['LastName'] ?? '')
                                            )
                                        ) ?>
                                    </div>
                                </td>

                                <td>
                                    <div class="table-primary-text">
                                        <?= labDashboardEscape($reservation['EquipmentName'] ?? 'N/A') ?>
                                    </div>

                                    <div class="table-secondary-text">
                                        <?= labDashboardEscape($reservation['SerialNumber'] ?? '') ?>
                                    </div>
                                </td>

                                <td>
                                    <?= !empty($reservation['StartDate'])
                                        ? date('d M Y', strtotime($reservation['StartDate']))
                                        : 'N/A' ?>

                                    <div class="table-secondary-text">
                                        <?= !empty($reservation['PickupTime'])
                                            ? date('h:i A', strtotime($reservation['PickupTime']))
                                            : '' ?>
                                    </div>
                                </td>

                                <td>
                                    <?= !empty($reservation['EndDate'])
                                        ? date('d M Y', strtotime($reservation['EndDate']))
                                        : 'N/A' ?>

                                    <div class="table-secondary-text">
                                        <?= !empty($reservation['ReturnTime'])
                                            ? date('h:i A', strtotime($reservation['ReturnTime']))
                                            : '' ?>
                                    </div>
                                </td>

                                <td>
                                    <span class="status-badge <?= labDashboardEscape($badgeClass) ?>">
                                        <?= labDashboardEscape($status) ?>
                                    </span>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="far fa-calendar-times"></i>
                                    No reservations found.
                                </div>
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- MAINTENANCE AND EQUIPMENT STATUS -->

    <div class="bottom-grid">

        <div class="dashboard-card">

            <div class="section-heading">
                <div>
                    <h5>Ongoing Maintenance</h5>
                    <p>Equipment currently under maintenance.</p>
                </div>

                <a href="/labnexa/system/maintenance/manage.php"
                   class="section-link">
                    View All <i class="fas fa-arrow-right ms-1"></i>
                </a>
            </div>

            <?php if (!empty($ongoingMaintenance)): ?>

                <?php foreach ($ongoingMaintenance as $maintenance): ?>

                    <div class="maintenance-item">

                        <div>
                            <div class="maintenance-name">
                                <?= labDashboardEscape($maintenance['EquipmentName'] ?? 'Equipment') ?>
                            </div>

                            <div class="maintenance-detail">
                                <?= labDashboardEscape($maintenance['SerialNumber'] ?? '') ?>
                                &nbsp; | &nbsp;
                                <?= labDashboardEscape($maintenance['MaintenanceType'] ?? '') ?>
                            </div>

                            <div class="maintenance-detail">
                                Started:
                                <?= !empty($maintenance['StartDate'])
                                    ? date('d M Y', strtotime($maintenance['StartDate']))
                                    : 'N/A' ?>
                            </div>
                        </div>

                        <span class="status-badge badge-pending">
                            In Progress
                        </span>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="empty-state">
                    <i class="fas fa-tools"></i>
                    No ongoing maintenance records.
                </div>

            <?php endif; ?>

        </div>

        <div class="dashboard-card">

            <div class="section-heading">
                <div>
                    <h5>Equipment Status Distribution</h5>
                    <p>Summary of equipment availability.</p>
                </div>

                <a href="/labnexa/system/equipment/manage.php"
                   class="section-link">
                    Manage Equipment <i class="fas fa-arrow-right ms-1"></i>
                </a>
            </div>

            <?php if (!empty($equipmentStatusRows)): ?>

                <div class="status-list">

                    <?php
                    foreach ($equipmentStatusRows as $equipmentRow):
                        $equipmentStatus = $equipmentRow['AvailabilityStatus'] ?? 'Unknown';
                        $equipmentColor = $equipmentColors[$equipmentStatus] ?? '#8799aa';
                    ?>

                        <div class="status-item">

                            <div class="status-label">
                                <span class="status-dot"
                                      style="background:<?= labDashboardEscape($equipmentColor) ?>"></span>

                                <?= labDashboardEscape($equipmentStatus) ?>
                            </div>

                            <span class="status-count">
                                <?= labDashboardNumber($equipmentRow['Total']) ?>
                            </span>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty-state">
                    <i class="fas fa-microchip"></i>
                    No equipment records available.
                </div>

            <?php endif; ?>

        </div>

    </div>

    <!-- RESERVATION DETAILS MODAL -->

    <div class="event-modal" id="reservationEventModal">

        <div class="event-modal-content">

            <div class="event-modal-header">
                <h5>Reservation Details</h5>

                <button type="button"
                        class="event-close"
                        id="closeReservationModal"
                        aria-label="Close">
                    &times;
                </button>
            </div>

            <div id="reservationEventDetails"></div>

            <div class="modal-footer-actions">

                <button type="button"
                        class="btn btn-sm btn-outline-secondary"
                        id="cancelReservationModal">
                    Close
                </button>

                <a href="/labnexa/system/reservation/manage.php"
                   class="btn btn-sm btn-primary">
                    Manage Reservations
                </a>

            </div>

        </div>

    </div>

</div>

<!-- CHART.JS -->

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<!-- FULLCALENDAR -->

<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* ---------------------------------
       MONTHLY RESERVATION GRAPH
    --------------------------------- */

    const monthlyCanvas = document.getElementById('monthlyReservationsChart');

    if (monthlyCanvas && typeof Chart !== 'undefined') {

        new Chart(monthlyCanvas, {
            type: 'bar',

            data: {
                labels: <?= json_encode($monthLabels) ?>,

                datasets: [{
                    label: 'Reservations',
                    data: <?= json_encode($monthlyValues) ?>,
                    backgroundColor: '#2879b9',
                    borderRadius: 6,
                    maxBarThickness: 35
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
                        backgroundColor: '#102a43',
                        padding: 12
                    }
                },

                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        },
                        grid: {
                            color: '#edf1f5'
                        }
                    },

                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });

    }

    /* ---------------------------------
       EQUIPMENT STATUS GRAPH
    --------------------------------- */

    const equipmentCanvas = document.getElementById('equipmentStatusChart');

    if (equipmentCanvas && typeof Chart !== 'undefined') {

        new Chart(equipmentCanvas, {
            type: 'doughnut',

            data: {
                labels: <?= json_encode($equipmentStatusLabels) ?>,

                datasets: [{
                    data: <?= json_encode($equipmentStatusValues) ?>,

                    backgroundColor: <?= json_encode($equipmentChartColors) ?>,

                    borderWidth: 2,
                    borderColor: '#ffffff',
                    hoverOffset: 7
                }]
            },

            options: {
                responsive: true,
                maintainAspectRatio: false,

                cutout: '68%',

                plugins: {
                    legend: {
                        position: 'bottom',

                        labels: {
                            usePointStyle: true,
                            padding: 18,
                            font: {
                                size: 11
                            }
                        }
                    }
                }
            }
        });

    }

    /* ---------------------------------
       RESERVATION CALENDAR
    --------------------------------- */

    const calendarElement = document.getElementById('reservationCalendar');

    const calendarEvents = <?= json_encode(
        $calendarEvents,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    let calendar = null;
    let selectedStatus = 'All';

    const statusColors = {
        'Pending': '#d99a36',
        'Approved': '#2879b9',
        'Handed Over': '#8564c5',
        'Overdue': '#d9534f',
        'Returned': '#29945b',
        'Rejected': '#8799aa',
        'Cancelled': '#a5aeb8'
    };

    /* Count reservation statuses */

    const statusCounts = {
        'All': calendarEvents.length,
        'Pending': 0,
        'Approved': 0,
        'Handed Over': 0,
        'Overdue': 0,
        'Returned': 0,
        'Rejected': 0,
        'Cancelled': 0
    };

    calendarEvents.forEach(function (event) {

        const status = event.extendedProps.status;

        if (Object.prototype.hasOwnProperty.call(statusCounts, status)) {
            statusCounts[status]++;
        }

    });

    /* Display counts */

    function setCount(id, value) {

        const element = document.getElementById(id);

        if (element) {
            element.textContent = value || 0;
        }

    }

    setCount('calendarTotalCount', statusCounts.All);
    setCount('calendarPendingCount', statusCounts.Pending);
    setCount('calendarApprovedCount', statusCounts.Approved);
    setCount('calendarHandedCount', statusCounts['Handed Over']);
    setCount('calendarOverdueCount', statusCounts.Overdue);

    setCount('filterAllCount', statusCounts.All);
    setCount('filterPendingCount', statusCounts.Pending);
    setCount('filterApprovedCount', statusCounts.Approved);
    setCount('filterHandedCount', statusCounts['Handed Over']);
    setCount('filterOverdueCount', statusCounts.Overdue);

    /* Event filtering */

    function getFilteredEvents() {

        if (selectedStatus === 'All') {
            return calendarEvents;
        }

        return calendarEvents.filter(function (event) {
            return event.extendedProps.status === selectedStatus;
        });

    }

    /* Calendar initialization */

    if (calendarElement && typeof FullCalendar !== 'undefined') {

        calendar = new FullCalendar.Calendar(calendarElement, {

            initialView: 'dayGridMonth',

            height: 'auto',

            contentHeight: 'auto',

            expandRows: true,

            firstDay: 0,

            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,listWeek'
            },

            buttonText: {
                today: 'Today',
                month: 'Month',
                week: 'Week',
                list: 'List'
            },

            events: getFilteredEvents(),

            dayMaxEvents: 3,

            dayMaxEventRows: 3,

            moreLinkText: function (count) {
                return '+' + count + ' more';
            },

            nowIndicator: true,

            navLinks: false,

            eventDisplay: 'block',

            displayEventEnd: true,

            eventTimeFormat: {
                hour: '2-digit',
                minute: '2-digit',
                meridiem: 'short'
            },

            slotMinTime: '07:00:00',

            slotMaxTime: '21:00:00',

            allDaySlot: false,

            stickyHeaderDates: true,

            eventDidMount: function (info) {

                const status = info.event.extendedProps.status;
                const color = statusColors[status] || '#2879b9';

                info.el.style.backgroundColor = color;
                info.el.style.borderColor = color;
                info.el.style.color = '#ffffff';

                const data = info.event.extendedProps;

                info.el.title =
                    'Reservation #' + data.reservationId +
                    '\n' + data.equipment +
                    '\n' + data.user +
                    '\nStatus: ' + data.status;

            },

            eventClick: function (info) {

                info.jsEvent.preventDefault();

                const data = info.event.extendedProps;

                const details = document.getElementById('reservationEventDetails');

                function safeText(value) {

                    const element = document.createElement('span');

                    element.textContent = value || 'N/A';

                    return element.innerHTML;

                }

                const statusColor = statusColors[data.status] || '#8799aa';

                details.innerHTML = `

                    <div class="modal-reservation-id">
                        <i class="fas fa-calendar-check me-2"></i>
                        Reservation #${safeText(data.reservationId)}
                    </div>

                    <div class="event-detail">
                        <span>Equipment</span>
                        <strong>${safeText(data.equipment)}</strong>
                    </div>

                    <div class="event-detail">
                        <span>Serial Number</span>
                        <strong>${safeText(data.serial)}</strong>
                    </div>

                    <div class="event-detail">
                        <span>Reserved By</span>
                        <strong>${safeText(data.user)}</strong>
                    </div>

                    <div class="event-detail">
                        <span>Pickup Date & Time</span>
                        <strong>${safeText(data.pickup)}</strong>
                    </div>

                    <div class="event-detail">
                        <span>Expected Return</span>
                        <strong>${safeText(data.return)}</strong>
                    </div>

                    <div class="event-detail">
                        <span>Status</span>
                        <strong>
                            <span style="
                                display:inline-block;
                                padding:5px 10px;
                                border-radius:20px;
                                background:${statusColor};
                                color:#fff;
                                font-size:10px;
                            ">
                                ${safeText(data.status)}
                            </span>
                        </strong>
                    </div>

                    <div class="event-detail">
                        <span>Purpose</span>
                        <strong>${safeText(data.purpose)}</strong>
                    </div>

                `;

                document.getElementById('reservationEventModal')
                    .classList.add('show');

            }

        });

        calendar.render();

    } else if (calendarElement) {

        calendarElement.innerHTML =
            '<div class="empty-state">' +
            '<i class="far fa-calendar-times"></i>' +
            'Calendar could not be loaded. Please check your internet connection.' +
            '</div>';

    }

    /* ---------------------------------
       CALENDAR STATUS FILTER BUTTONS
    --------------------------------- */

    const filterButtons = document.querySelectorAll('.calendar-filter');

    filterButtons.forEach(function (button) {

        button.addEventListener('click', function () {

            selectedStatus = this.dataset.status;

            filterButtons.forEach(function (item) {
                item.classList.remove('active');
            });

            this.classList.add('active');

            if (calendar) {

                calendar.removeAllEvents();

                calendar.addEventSource(getFilteredEvents());

            }

        });

    });

    /* ---------------------------------
       CLOSE RESERVATION MODAL
    --------------------------------- */

    const modal = document.getElementById('reservationEventModal');

    const closeButton = document.getElementById('closeReservationModal');

    const cancelButton = document.getElementById('cancelReservationModal');

    function closeReservationModal() {

        if (modal) {
            modal.classList.remove('show');
        }

    }

    if (closeButton) {
        closeButton.addEventListener('click', closeReservationModal);
    }

    if (cancelButton) {
        cancelButton.addEventListener('click', closeReservationModal);
    }

    if (modal) {

        modal.addEventListener('click', function (event) {

            if (event.target === modal) {
                closeReservationModal();
            }

        });

    }

    document.addEventListener('keydown', function (event) {

        if (event.key === 'Escape') {
            closeReservationModal();
        }

    });

});
</script>

<?php
$content = ob_get_clean();

include __DIR__ . '/layouts.php';
?>