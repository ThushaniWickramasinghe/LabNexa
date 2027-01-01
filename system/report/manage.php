
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Report Management';
$activePage = 'reports';

date_default_timezone_set('Asia/Colombo');

/* =========================================================
   REPORT DEFINITIONS
========================================================= */

$reportTypes = [

    /* ================= EQUIPMENT REPORTS ================= */

    'equipment_all' => [
        'category' => 'Equipment Reports',
        'title' => 'Complete Equipment Inventory',
        'dateColumn' => 'e.CreatedAt',
        'sql' => "
            SELECT
                e.EquipmentId AS `Equipment ID`,
                e.SerialNumber AS `Serial Number`,
                e.EquipmentName AS `Equipment Name`,
                e.Category AS Category,
                e.Description AS Description,
                e.AvailabilityStatus AS Status,
                e.CreatedAt AS `Created Date`
            FROM equipment e
            WHERE 1=1 /*DATE_FILTER*/
            ORDER BY e.EquipmentName ASC
        "
    ],

    'equipment_available' => [
        'category' => 'Equipment Reports',
        'title' => 'Available Equipment',
        'dateColumn' => 'e.CreatedAt',
        'sql' => "
            SELECT
                e.EquipmentId AS `Equipment ID`,
                e.SerialNumber AS `Serial Number`,
                e.EquipmentName AS `Equipment Name`,
                e.Category AS Category,
                e.AvailabilityStatus AS Status,
                e.CreatedAt AS `Created Date`
            FROM equipment e
            WHERE e.AvailabilityStatus = 'Available'
            /*DATE_FILTER*/
            ORDER BY e.EquipmentName ASC
        "
    ],

    'equipment_reserved' => [
        'category' => 'Equipment Reports',
        'title' => 'Reserved Equipment',
        'dateColumn' => 'e.CreatedAt',
        'sql' => "
            SELECT
                e.EquipmentId AS `Equipment ID`,
                e.SerialNumber AS `Serial Number`,
                e.EquipmentName AS `Equipment Name`,
                e.Category AS Category,
                e.AvailabilityStatus AS Status
            FROM equipment e
            WHERE e.AvailabilityStatus = 'Reserved'
            /*DATE_FILTER*/
            ORDER BY e.EquipmentName ASC
        "
    ],

    'equipment_maintenance' => [
        'category' => 'Equipment Reports',
        'title' => 'Equipment Under Maintenance',
        'dateColumn' => 'e.CreatedAt',
        'sql' => "
            SELECT
                e.EquipmentId AS `Equipment ID`,
                e.SerialNumber AS `Serial Number`,
                e.EquipmentName AS `Equipment Name`,
                e.Category AS Category,
                e.AvailabilityStatus AS Status
            FROM equipment e
            WHERE e.AvailabilityStatus = 'Under Maintenance'
            /*DATE_FILTER*/
            ORDER BY e.EquipmentName ASC
        "
    ],

    'equipment_unavailable' => [
        'category' => 'Equipment Reports',
        'title' => 'Unavailable Equipment',
        'dateColumn' => 'e.CreatedAt',
        'sql' => "
            SELECT
                e.EquipmentId AS `Equipment ID`,
                e.SerialNumber AS `Serial Number`,
                e.EquipmentName AS `Equipment Name`,
                e.Category AS Category,
                e.AvailabilityStatus AS Status
            FROM equipment e
            WHERE e.AvailabilityStatus = 'Unavailable'
            /*DATE_FILTER*/
            ORDER BY e.EquipmentName ASC
        "
    ],

    /* ================= RESERVATION REPORTS ================= */

    'reservations_all' => [
        'category' => 'Reservation Reports',
        'title' => 'All Reservation Requests',
        'dateColumn' => 'r.RequestedAt',
        'sql' => "
            SELECT
                r.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                e.EquipmentName AS Equipment,
                r.StartDate AS `Pickup Date`,
                r.PickupTime AS `Pickup Time`,
                r.EndDate AS `Return Date`,
                r.ReturnTime AS `Return Time`,
                r.Status AS Status,
                r.RequestedAt AS `Requested Date`
            FROM reservations r
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE 1=1 /*DATE_FILTER*/
            ORDER BY r.RequestedAt DESC
        "
    ],

    'reservations_pending' => [
        'category' => 'Reservation Reports',
        'title' => 'Pending Reservations',
        'dateColumn' => 'r.RequestedAt',
        'sql' => "
            SELECT
                r.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                e.EquipmentName AS Equipment,
                r.StartDate AS `Pickup Date`,
                r.PickupTime AS `Pickup Time`,
                r.EndDate AS `Return Date`,
                r.ReturnTime AS `Return Time`,
                r.RequestedAt AS `Requested Date`
            FROM reservations r
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE r.Status = 'Pending' /*DATE_FILTER*/
            ORDER BY r.RequestedAt DESC
        "
    ],

    'reservations_approved' => [
        'category' => 'Reservation Reports',
        'title' => 'Approved Reservations',
        'dateColumn' => 'r.ApprovedAt',
        'sql' => "
            SELECT
                r.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                e.EquipmentName AS Equipment,
                r.StartDate AS `Pickup Date`,
                r.PickupTime AS `Pickup Time`,
                r.EndDate AS `Return Date`,
                r.ReturnTime AS `Return Time`,
                r.ApprovedAt AS `Approved Date`,
                r.Status AS Status
            FROM reservations r
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE r.Status = 'Approved' /*DATE_FILTER*/
            ORDER BY r.ApprovedAt DESC
        "
    ],

    'reservations_rejected' => [
        'category' => 'Reservation Reports',
        'title' => 'Rejected Reservations',
        'dateColumn' => 'r.RequestedAt',
        'sql' => "
            SELECT
                r.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                e.EquipmentName AS Equipment,
                r.StartDate AS `Pickup Date`,
                r.EndDate AS `Return Date`,
                r.RequestedAt AS `Requested Date`,
                r.Status AS Status
            FROM reservations r
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE r.Status = 'Rejected' /*DATE_FILTER*/
            ORDER BY r.RequestedAt DESC
        "
    ],

    'reservations_cancelled' => [
        'category' => 'Reservation Reports',
        'title' => 'Cancelled Reservations',
        'dateColumn' => 'r.RequestedAt',
        'sql' => "
            SELECT
                r.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                e.EquipmentName AS Equipment,
                r.StartDate AS `Pickup Date`,
                r.EndDate AS `Return Date`,
                r.RequestedAt AS `Requested Date`,
                r.Status AS Status
            FROM reservations r
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE r.Status = 'Cancelled' /*DATE_FILTER*/
            ORDER BY r.RequestedAt DESC
        "
    ],

    'reservations_returned' => [
        'category' => 'Reservation Reports',
        'title' => 'Returned Reservations',
        'dateColumn' => 'r.ActualReturnDate',
        'sql' => "
            SELECT
                r.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                e.EquipmentName AS Equipment,
                r.StartDate AS `Pickup Date`,
                r.EndDate AS `Expected Return`,
                r.ActualReturnDate AS `Actual Return`,
                r.Status AS Status
            FROM reservations r
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE r.Status = 'Returned' /*DATE_FILTER*/
            ORDER BY r.ActualReturnDate DESC
        "
    ],

    /* ================= USER REPORTS ================= */

    'users_all' => [
        'category' => 'User Reports',
        'title' => 'Registered Users',
        'dateColumn' => null,
        'sql' => "
            SELECT
                u.UserId AS `User ID`,
                u.UserName AS Username,
                CONCAT(u.FirstName, ' ', u.LastName) AS `Full Name`,
                u.Email AS Email,
                u.MobileNo AS `Mobile Number`,
                u.UserType AS `User Type`,
                CASE
                    WHEN u.Status = 1 THEN 'Active'
                    ELSE 'Inactive'
                END AS Status
            FROM users u
            WHERE LOWER(u.UserType) <> 'admin'
            ORDER BY u.FirstName ASC
        "
    ],

    'users_activity' => [
        'category' => 'User Reports',
        'title' => 'User Reservation Activity',
        'dateColumn' => null,
        'sql' => "
            SELECT
                u.UserId AS `User ID`,
                u.UserName AS Username,
                CONCAT(u.FirstName, ' ', u.LastName) AS `Full Name`,
                u.Email AS Email,
                COUNT(r.ReservationId) AS `Total Reservations`
            FROM users u
            LEFT JOIN reservations r ON u.UserId = r.UserId
            WHERE LOWER(u.UserType) <> 'admin'
            GROUP BY
                u.UserId,
                u.UserName,
                u.FirstName,
                u.LastName,
                u.Email
            ORDER BY COUNT(r.ReservationId) DESC
        "
    ],

    /* ================= MAINTENANCE REPORTS ================= */

    'maintenance_all' => [
        'category' => 'Maintenance Reports',
        'title' => 'All Maintenance Records',
        'dateColumn' => 'm.StartDate',
        'sql' => "
            SELECT
                m.MaintenanceId AS `Maintenance ID`,
                e.EquipmentName AS Equipment,
                m.MaintenanceType AS `Maintenance Type`,
                m.Description AS Description,
                m.StartDate AS `Start Date`,
                m.EndDate AS `Expected End Date`,
                m.CompletedDate AS `Completed Date`,
                m.Status AS Status
            FROM maintenance m
            INNER JOIN equipment e ON m.EquipmentId = e.EquipmentId
            WHERE 1=1 /*DATE_FILTER*/
            ORDER BY m.StartDate DESC
        "
    ],

    'maintenance_progress' => [
        'category' => 'Maintenance Reports',
        'title' => 'Ongoing Maintenance',
        'dateColumn' => 'm.StartDate',
        'sql' => "
            SELECT
                m.MaintenanceId AS `Maintenance ID`,
                e.EquipmentName AS Equipment,
                m.MaintenanceType AS `Maintenance Type`,
                m.Description AS Description,
                m.StartDate AS `Start Date`,
                m.EndDate AS `Expected End Date`,
                m.Status AS Status
            FROM maintenance m
            INNER JOIN equipment e ON m.EquipmentId = e.EquipmentId
            WHERE m.Status = 'In Progress' /*DATE_FILTER*/
            ORDER BY m.StartDate DESC
        "
    ],

    'maintenance_completed' => [
        'category' => 'Maintenance Reports',
        'title' => 'Completed Maintenance',
        'dateColumn' => 'm.CompletedDate',
        'sql' => "
            SELECT
                m.MaintenanceId AS `Maintenance ID`,
                e.EquipmentName AS Equipment,
                m.MaintenanceType AS `Maintenance Type`,
                m.Description AS Description,
                m.StartDate AS `Start Date`,
                m.CompletedDate AS `Completed Date`,
                m.Status AS Status
            FROM maintenance m
            INNER JOIN equipment e ON m.EquipmentId = e.EquipmentId
            WHERE m.Status = 'Completed' /*DATE_FILTER*/
            ORDER BY m.CompletedDate DESC
        "
    ],

    /* ================= BOOKING AND USAGE REPORTS ================= */

    'bookings_handover' => [
        'category' => 'Booking & Usage Reports',
        'title' => 'Equipment Handovers',
        'dateColumn' => 'r.ActualHandoverDate',
        'sql' => "
            SELECT
                r.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                e.EquipmentName AS Equipment,
                r.ActualHandoverDate AS `Handover Date`,
                r.EndDate AS `Expected Return Date`,
                r.ReturnTime AS `Expected Return Time`,
                r.Status AS Status
            FROM reservations r
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE r.ActualHandoverDate IS NOT NULL /*DATE_FILTER*/
            ORDER BY r.ActualHandoverDate DESC
        "
    ],

    'bookings_overdue' => [
        'category' => 'Booking & Usage Reports',
        'title' => 'Overdue Equipment',
        'dateColumn' => 'r.EndDate',
        'sql' => "
            SELECT
                r.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                u.MobileNo AS `Mobile Number`,
                e.EquipmentName AS Equipment,
                r.EndDate AS `Expected Return Date`,
                r.ReturnTime AS `Expected Return Time`,
                r.Status AS Status
            FROM reservations r
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE r.Status = 'Overdue' /*DATE_FILTER*/
            ORDER BY r.EndDate ASC
        "
    ],

    'bookings_returned' => [
        'category' => 'Booking & Usage Reports',
        'title' => 'Equipment Returns',
        'dateColumn' => 'r.ActualReturnDate',
        'sql' => "
            SELECT
                r.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                e.EquipmentName AS Equipment,
                r.EndDate AS `Expected Return Date`,
                r.ReturnTime AS `Expected Return Time`,
                r.ActualReturnDate AS `Actual Return Date`,
                r.Status AS Status
            FROM reservations r
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE r.ActualReturnDate IS NOT NULL /*DATE_FILTER*/
            ORDER BY r.ActualReturnDate DESC
        "
    ],

    /* ================= FINE AND PAYMENT REPORTS ================= */

    'fines_all' => [
        'category' => 'Fine & Payment Reports',
        'title' => 'All Fine Records',
        'dateColumn' => 'lf.CalculatedAt',
        'sql' => "
            SELECT
                lf.LateFeeId AS `Fine ID`,
                lf.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                e.EquipmentName AS Equipment,
                lf.OverdueDays AS `Overdue Days`,
                lf.DailyRate AS `Daily Rate`,
                lf.TotalFee AS `Total Fine`,
                lf.PaidAmount AS `Paid Amount`,
                GREATEST(lf.TotalFee - lf.PaidAmount, 0) AS `Outstanding Amount`,
                lf.FeeStatus AS Status,
                lf.CalculatedAt AS `Calculated Date`
            FROM late_fees lf
            INNER JOIN reservations r ON lf.ReservationId = r.ReservationId
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE 1=1 /*DATE_FILTER*/
            ORDER BY lf.CalculatedAt DESC
        "
    ],

    'fines_unpaid' => [
        'category' => 'Fine & Payment Reports',
        'title' => 'Unpaid Fines',
        'dateColumn' => 'lf.CalculatedAt',
        'sql' => "
            SELECT
                lf.LateFeeId AS `Fine ID`,
                lf.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                e.EquipmentName AS Equipment,
                lf.TotalFee AS `Total Fine`,
                lf.PaidAmount AS `Paid Amount`,
                GREATEST(lf.TotalFee - lf.PaidAmount, 0) AS `Outstanding Amount`,
                lf.FeeStatus AS Status
            FROM late_fees lf
            INNER JOIN reservations r ON lf.ReservationId = r.ReservationId
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE lf.FeeStatus = 'Unpaid' /*DATE_FILTER*/
            ORDER BY lf.CalculatedAt DESC
        "
    ],

    'fines_partial' => [
        'category' => 'Fine & Payment Reports',
        'title' => 'Partially Paid Fines',
        'dateColumn' => 'lf.CalculatedAt',
        'sql' => "
            SELECT
                lf.LateFeeId AS `Fine ID`,
                lf.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                e.EquipmentName AS Equipment,
                lf.TotalFee AS `Total Fine`,
                lf.PaidAmount AS `Paid Amount`,
                GREATEST(lf.TotalFee - lf.PaidAmount, 0) AS `Outstanding Amount`,
                lf.FeeStatus AS Status
            FROM late_fees lf
            INNER JOIN reservations r ON lf.ReservationId = r.ReservationId
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE lf.FeeStatus = 'Partially Paid' /*DATE_FILTER*/
            ORDER BY lf.CalculatedAt DESC
        "
    ],

    'fines_paid' => [
        'category' => 'Fine & Payment Reports',
        'title' => 'Paid Fines',
        'dateColumn' => 'lf.PaidAt',
        'sql' => "
            SELECT
                lf.LateFeeId AS `Fine ID`,
                lf.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                e.EquipmentName AS Equipment,
                lf.TotalFee AS `Total Fine`,
                lf.PaidAmount AS `Paid Amount`,
                lf.FeeStatus AS Status,
                lf.PaidAt AS `Paid Date`
            FROM late_fees lf
            INNER JOIN reservations r ON lf.ReservationId = r.ReservationId
            INNER JOIN users u ON r.UserId = u.UserId
            INNER JOIN equipment e ON r.EquipmentId = e.EquipmentId
            WHERE lf.FeeStatus = 'Paid' /*DATE_FILTER*/
            ORDER BY lf.PaidAt DESC
        "
    ],

    'payments_history' => [
        'category' => 'Fine & Payment Reports',
        'title' => 'Fine Payment History',
        'dateColumn' => 'fp.PaidAt',
        'sql' => "
            SELECT
                fp.PaymentId AS `Payment ID`,
                fp.ReservationId AS `Reservation ID`,
                CONCAT(u.FirstName, ' ', u.LastName) AS `User Name`,
                fp.Amount AS `Amount Paid`,
                fp.PaymentMethod AS `Payment Method`,
                fp.PaymentReference AS `Payment Reference`,
                fp.PaidAt AS `Payment Date`,
                fp.Notes AS Notes
            FROM fine_payments fp
            INNER JOIN users u ON fp.UserId = u.UserId
            WHERE 1=1 /*DATE_FILTER*/
            ORDER BY fp.PaidAt DESC
        "
    ]
];

/* =========================================================
   INPUT VALUES
========================================================= */

$selectedReport = $_POST['report_type'] ?? '';
$startDate = $_POST['start_date'] ?? '';
$endDate = $_POST['end_date'] ?? '';
$action = $_POST['action'] ?? '';

$rows = [];
$columns = [];
$error = '';
$reportGenerated = false;
$reportTitle = '';
$reportCategory = '';

/* =========================================================
   DATE VALIDATION
========================================================= */

function reportValidDate($date)
{
    if ($date === '') {
        return true;
    }

    $dateObject = DateTime::createFromFormat('!Y-m-d', $date);

    return $dateObject &&
        $dateObject->format('Y-m-d') === $date;
}

/* =========================================================
   GENERATE REPORT
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($reportTypes[$selectedReport])) {

        $error = 'Please select a valid report type.';

    } elseif (
        !reportValidDate($startDate) ||
        !reportValidDate($endDate)
    ) {

        $error = 'Please select valid dates.';

    } elseif (
        $startDate !== '' &&
        $endDate !== '' &&
        $startDate > $endDate
    ) {

        $error = 'The start date cannot be later than the end date.';

    } else {

        $report = $reportTypes[$selectedReport];

        $reportTitle = $report['title'];
        $reportCategory = $report['category'];

        $sql = $report['sql'];

        $useDateFilter = (
            !empty($report['dateColumn']) &&
            $startDate !== '' &&
            $endDate !== ''
        );

        if ($useDateFilter) {

            $dateCondition = ' AND DATE(' .
                $report['dateColumn'] .
                ') BETWEEN ? AND ';

            $dateCondition .= '?';

            $sql = str_replace(
                '/*DATE_FILTER*/',
                $dateCondition,
                $sql
            );

        } else {

            $sql = str_replace(
                '/*DATE_FILTER*/',
                '',
                $sql
            );
        }

        $stmt = $db->prepare($sql);

        if (!$stmt) {

            $error = 'Unable to prepare the report. Please check the database configuration.';

        } else {

            if ($useDateFilter) {
                $stmt->bind_param(
                    'ss',
                    $startDate,
                    $endDate
                );
            }

            if ($stmt->execute()) {

                $result = $stmt->get_result();

                while ($row = $result->fetch_assoc()) {
                    $rows[] = $row;
                }

                if (!empty($rows)) {
                    $columns = array_keys($rows[0]);
                }

                $reportGenerated = true;

            } else {

                $error = 'An error occurred while generating the report.';
            }

            $stmt->close();
        }
    }
}

/* =========================================================
   CALCULATE SUMMARY VALUES
========================================================= */

$totalRecords = count($rows);
$totalFine = 0;
$totalPaid = 0;
$totalOutstanding = 0;
$totalPayments = 0;

foreach ($rows as $row) {

    if (isset($row['Total Fine'])) {
        $totalFine += (float)$row['Total Fine'];
    }

    if (isset($row['Paid Amount'])) {
        $totalPaid += (float)$row['Paid Amount'];
    }

    if (isset($row['Outstanding Amount'])) {
        $totalOutstanding += (float)$row['Outstanding Amount'];
    }

    if (isset($row['Amount Paid'])) {
        $totalPayments += (float)$row['Amount Paid'];
    }
}

/* =========================================================
   CSV EXPORT
========================================================= */

if ($reportGenerated && $action === 'export') {

    $filename = 'LabNexa_' .
        preg_replace(
            '/[^a-zA-Z0-9]+/',
            '_',
            $reportTitle
        ) .
        '_' . date('Ymd_His') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');

    header(
        'Content-Disposition: attachment; filename="' .
        $filename . '"'
    );

    $output = fopen('php://output', 'w');

    // UTF-8 BOM for Microsoft Excel
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    if (!empty($columns)) {

        fputcsv($output, $columns);

        foreach ($rows as $row) {

            $values = [];

            foreach ($row as $value) {

                $value = (string)($value ?? '');

                // Prevent spreadsheet formula injection
                if (
                    $value !== '' &&
                    preg_match('/^[\s]*[=+\-@]/', $value)
                ) {
                    $value = "'" . $value;
                }

                $values[] = $value;
            }

            fputcsv($output, $values);
        }
    }

    fclose($output);
    exit;
}

/* =========================================================
   FORMAT CURRENCY
========================================================= */

function reportFormatLkr($amount)
{
    return 'LKR ' . number_format((float)$amount, 2);
}

/* =========================================================
   BUILD PAGE CONTENT
========================================================= */

ob_start();
?>

<style>
/* =========================================================
   REPORT MANAGEMENT
========================================================= */

.report-page {
    padding: 25px;
    color: #294766;
}

.report-page .report-heading {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.report-page .report-subtitle {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 0;
}

/* REPORT STATISTICS */

.report-stat-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 18px;
    min-height: 100px;
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.report-stat-card h3 {
    color: #102a43;
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 4px;
}

.report-stat-card p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.report-stat-icon {
    width: 43px;
    height: 43px;
    border-radius: 11px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 18px;
}

.report-icon-blue {
    color: #1769aa;
    background: #eaf2ff;
}

.report-icon-green {
    color: #168052;
    background: #e4f5ed;
}

.report-icon-orange {
    color: #d9822b;
    background: #fff3e6;
}

.report-icon-red {
    color: #c0392b;
    background: #fff0ed;
}

/* REPORT CARDS */

.report-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 22px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.report-card-heading {
    color: #102a43;
    font-size: 15px;
    font-weight: 700;
    margin-bottom: 20px;
}

.report-card-heading i {
    color: #245f87;
}

/* FORM */

.report-page .form-label {
    color: #52677d;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 7px;
}

.report-page .form-control,
.report-page .form-select {
    min-height: 41px;
    border: 1px solid #dce5ee;
    border-radius: 7px;
    font-size: 12px;
    color: #294766;
    box-shadow: none;
}

.report-page .form-control:focus,
.report-page .form-select:focus {
    border-color: #245f87;
    box-shadow: 0 0 0 3px rgba(36,95,135,.10);
}

.report-page .btn-generate {
    min-height: 41px;
    background: #245f87;
    border: 1px solid #245f87;
    color: #fff;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
    padding: 9px 20px;
}

.report-page .btn-generate:hover {
    background: #194b6e;
    border-color: #194b6e;
    color: #fff;
}

.report-help-text {
    color: #8295a8;
    font-size: 11px;
    margin-top: 12px;
}

/* REPORT CATEGORY INFORMATION */

.report-category-list {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}

.report-category-item {
    border: 1px solid #e9eff5;
    background: #fbfdff;
    border-radius: 9px;
    padding: 15px;
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 72px;
}

.report-category-item .category-icon {
    width: 38px;
    height: 38px;
    border-radius: 9px;
    background: #eaf2ff;
    color: #245f87;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    font-size: 15px;
}

.report-category-item strong {
    display: block;
    color: #294766;
    font-size: 12px;
    margin-bottom: 3px;
}

.report-category-item small {
    display: block;
    color: #8295a8;
    font-size: 10px;
}

/* REPORT RESULTS */

.report-result-heading {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 4px;
}

.report-result-subtitle {
    color: #8295a8;
    font-size: 11px;
}

.report-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.report-action-btn {
    border: 1px solid #dce5ee;
    background: #fff;
    color: #245f87;
    border-radius: 7px;
    padding: 9px 13px;
    font-size: 11px;
    font-weight: 600;
    text-decoration: none;
}

.report-action-btn:hover {
    background: #245f87;
    border-color: #245f87;
    color: #fff;
}

.report-page .result-count {
    color: #8295a8;
    font-size: 11px;
    margin-bottom: 12px;
}

.report-page .search-box {
    position: relative;
    width: 100%;
    max-width: 350px;
}

.report-page .search-box i {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    color: #8295a8;
    font-size: 12px;
}

.report-page .search-box input {
    width: 100%;
    height: 39px;
    padding: 8px 12px 8px 35px;
    border: 1px solid #dce5ee;
    border-radius: 7px;
    font-size: 12px;
    color: #294766;
    outline: none;
}

.report-page .search-box input:focus {
    border-color: #245f87;
    box-shadow: 0 0 0 3px rgba(36,95,135,.10);
}

/* TABLE */

.report-page .table-responsive {
    border-radius: 8px;
}

.report-page .report-table {
    min-width: 750px;
    margin-bottom: 0;
}

.report-page .report-table thead th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    padding: 14px 12px;
    white-space: nowrap;
    border-bottom: 1px solid #e9eff5;
}

.report-page .report-table tbody td {
    padding: 12px;
    vertical-align: middle;
    font-size: 11px;
    color: #294766;
    border-bottom: 1px solid #edf1f5;
    max-width: 280px;
}

.report-page .report-table tbody tr:last-child td {
    border-bottom: none;
}

.report-page .report-table tbody tr:hover {
    background: #f8fbfe;
}

/* ALERTS */

.report-page .report-alert {
    border: none;
    border-radius: 9px;
    padding: 13px 16px;
    font-size: 12px;
}

.report-page .empty-report {
    text-align: center;
    padding: 40px 15px;
    color: #8295a8;
}

.report-page .empty-report i {
    font-size: 35px;
    margin-bottom: 12px;
    color: #aab8c5;
}

.report-page .empty-report h6 {
    color: #52677d;
    font-weight: 700;
}

/* RESPONSIVE */

@media(max-width: 992px) {
    .report-category-list {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 768px) {
    .report-page {
        padding: 15px;
    }

    .report-page .report-heading {
        font-size: 20px;
    }

    .report-card {
        padding: 16px;
    }

    .report-category-list {
        grid-template-columns: 1fr;
    }

    .report-page .search-box {
        max-width: 100%;
    }

    .report-actions {
        width: 100%;
    }
}

/* PRINT */

.report-print-header {
    display: none;
}

@media print {

    body * {
        visibility: hidden !important;
    }

    #reportResults,
    #reportResults * {
        visibility: visible !important;
    }

    #reportResults {
        position: absolute;
        left: 0;
        top: 0;
        width: 100%;
        padding: 0;
        margin: 0;
        border: none;
        box-shadow: none;
    }

    .no-print {
        display: none !important;
    }

    .report-print-header {
        display: block;
        margin-bottom: 20px;
    }

    .report-print-header h2 {
        color: #102a43;
        font-size: 23px;
        font-weight: 700;
    }

    .report-print-header h4 {
        font-size: 16px;
        color: #294766;
    }

    .report-page .report-table {
        min-width: 0;
        width: 100%;
    }

    .report-page .report-table th,
    .report-page .report-table td {
        font-size: 9px;
        padding: 7px;
        color: #000;
    }

    .report-page .report-table th {
        background: #eee !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    @page {
        size: landscape;
        margin: 12mm;
    }
}
</style>

<div class="report-page">

    <!-- PAGE HEADING -->

    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">

        <div>
            <h3 class="report-heading">Report Management</h3>

            <p class="report-subtitle">
                Generate and review reports related to laboratory equipment and system activities.
            </p>
        </div>

        <div class="d-flex align-items-center gap-2 ms-auto">

            <a href="../dashboard.php" class="btn top-action"
               style="background:#245f87;border:1px solid #245f87;color:#fff;border-radius:7px;font-size:12px;font-weight:600;padding:9px 16px;">

                <i class="fas fa-home me-2"></i>
                Home

            </a>

        </div>

    </div>

    <?php if ($error !== ''): ?>

        <div class="alert alert-danger report-alert">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </div>

    <?php endif; ?>

    <!-- REPORT CATEGORY OVERVIEW -->

    <div class="report-card">

        <h5 class="report-card-heading">
            <i class="fas fa-chart-pie me-2"></i>
            Available Report Categories
        </h5>

        <div class="report-category-list">

            <div class="report-category-item">
                <div class="category-icon">
                    <i class="fas fa-microscope"></i>
                </div>
                <div>
                    <strong>Equipment Reports</strong>
                    <small>Inventory and equipment availability</small>
                </div>
            </div>

            <div class="report-category-item">
                <div class="category-icon">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <div>
                    <strong>Reservation Reports</strong>
                    <small>Requests and reservation statuses</small>
                </div>
            </div>

            <div class="report-category-item">
                <div class="category-icon">
                    <i class="fas fa-users"></i>
                </div>
                <div>
                    <strong>User Reports</strong>
                    <small>Registered users and activity</small>
                </div>
            </div>

            <div class="report-category-item">
                <div class="category-icon">
                    <i class="fas fa-tools"></i>
                </div>
                <div>
                    <strong>Maintenance Reports</strong>
                    <small>Ongoing and completed maintenance</small>
                </div>
            </div>

            <div class="report-category-item">
                <div class="category-icon">
                    <i class="fas fa-box-open"></i>
                </div>
                <div>
                    <strong>Booking & Usage Reports</strong>
                    <small>Handovers, returns and overdue items</small>
                </div>
            </div>

            <div class="report-category-item">
                <div class="category-icon">
                    <i class="fas fa-money-bill-wave"></i>
                </div>
                <div>
                    <strong>Fine & Payment Reports</strong>
                    <small>Fines, outstanding balances and payments</small>
                </div>
            </div>

        </div>

    </div>

    <!-- GENERATE REPORT FORM -->

    <div class="report-card">

        <h5 class="report-card-heading">
            <i class="fas fa-file-alt me-2"></i>
            Generate a Report
        </h5>

        <form method="POST" action="manage.php">

            <div class="row g-3 align-items-end">

                <div class="col-lg-5 col-md-12">

                    <label class="form-label">
                        Select Report
                    </label>

                    <select name="report_type"
                            class="form-select"
                            required>

                        <option value="">
                            Choose a report type
                        </option>

                        <?php
                        $lastCategory = '';

                        foreach ($reportTypes as $key => $report):

                            if ($lastCategory !== $report['category']):

                                if ($lastCategory !== '') {
                                    echo '</optgroup>';
                                }

                                $lastCategory = $report['category'];
                        ?>

                            <optgroup label="<?= htmlspecialchars($lastCategory) ?>">

                        <?php endif; ?>

                            <option
                                value="<?= htmlspecialchars($key) ?>"
                                <?= $selectedReport === $key ? 'selected' : '' ?>
                            >
                                <?= htmlspecialchars($report['title']) ?>
                            </option>

                        <?php endforeach; ?>

                        <?php if ($lastCategory !== ''): ?>
                            </optgroup>
                        <?php endif; ?>

                    </select>

                </div>

                <div class="col-lg-2 col-md-6">

                    <label class="form-label">
                        Start Date
                    </label>

                    <input
                        type="date"
                        name="start_date"
                        class="form-control"
                        value="<?= htmlspecialchars($startDate) ?>"
                    >

                </div>

                <div class="col-lg-2 col-md-6">

                    <label class="form-label">
                        End Date
                    </label>

                    <input
                        type="date"
                        name="end_date"
                        class="form-control"
                        value="<?= htmlspecialchars($endDate) ?>"
                    >

                </div>

                <div class="col-lg-3 col-md-12">

                    <button
                        type="submit"
                        name="action"
                        value="generate"
                        class="btn btn-generate w-100"
                    >

                        <i class="fas fa-chart-bar me-2"></i>
                        Generate Report

                    </button>

                </div>

            </div>

            <div class="report-help-text">

                <i class="fas fa-info-circle me-1"></i>

                Select both dates to filter the report by a date range.
                Leave both dates empty to display all available records.
                Date filters are available for reports with a supported date field.

            </div>

        </form>

    </div>

    <!-- REPORT RESULTS -->

    <?php if ($reportGenerated): ?>

        <div class="report-card" id="reportResults">

            <div class="report-print-header">

                <h2>LabNexa</h2>

                <h4>
                    <?= htmlspecialchars($reportTitle) ?>
                </h4>

                <p>
                    Laboratory Equipment Reservation System
                </p>

                <p>
                    Generated on:
                    <?= date('d M Y, h:i A') ?>
                </p>

                <?php if ($startDate && $endDate): ?>

                    <p>
                        Report Period:
                        <?= htmlspecialchars($startDate) ?>
                        to
                        <?= htmlspecialchars($endDate) ?>
                    </p>

                <?php endif; ?>

            </div>

            <!-- RESULT HEADING -->

            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">

                <div>

                    <h5 class="report-result-heading">
                        <?= htmlspecialchars($reportTitle) ?>
                    </h5>

                    <div class="report-result-subtitle">

                        <?= htmlspecialchars($reportCategory) ?>

                        <?php if ($startDate && $endDate): ?>

                            <span class="mx-1">|</span>

                            <?= htmlspecialchars($startDate) ?>
                            to
                            <?= htmlspecialchars($endDate) ?>

                        <?php endif; ?>

                    </div>

                </div>

                <div class="report-actions no-print">

                    <form method="POST" action="manage.php">

                        <input
                            type="hidden"
                            name="report_type"
                            value="<?= htmlspecialchars($selectedReport) ?>"
                        >

                        <input
                            type="hidden"
                            name="start_date"
                            value="<?= htmlspecialchars($startDate) ?>"
                        >

                        <input
                            type="hidden"
                            name="end_date"
                            value="<?= htmlspecialchars($endDate) ?>"
                        >

                        <button
                            type="submit"
                            name="action"
                            value="export"
                            class="report-action-btn"
                        >

                            <i class="fas fa-file-excel me-1"></i>
                            Export Excel (CSV)

                        </button>

                    </form>

                    <button
                        type="button"
                        onclick="window.print()"
                        class="report-action-btn"
                    >

                        <i class="fas fa-print me-1"></i>
                        Print / Save PDF

                    </button>

                </div>

            </div>

            <!-- SUMMARY CARDS -->

            <div class="row">

                <div class="col-xl-3 col-md-6 col-sm-6">

                    <div class="report-stat-card">

                        <div>
                            <h3><?= number_format($totalRecords) ?></h3>
                            <p>Total Records</p>
                        </div>

                        <div class="report-stat-icon report-icon-blue">
                            <i class="fas fa-database"></i>
                        </div>

                    </div>

                </div>

                <?php if (isset($rows[0]['Total Fine'])): ?>

                    <div class="col-xl-3 col-md-6 col-sm-6">

                        <div class="report-stat-card">

                            <div>
                                <h3 style="font-size:17px;">
                                    <?= reportFormatLkr($totalFine) ?>
                                </h3>
                                <p>Total Fine Amount</p>
                            </div>

                            <div class="report-stat-icon report-icon-orange">
                                <i class="fas fa-file-invoice-dollar"></i>
                            </div>

                        </div>

                    </div>

                <?php endif; ?>

                <?php if (isset($rows[0]['Paid Amount'])): ?>

                    <div class="col-xl-3 col-md-6 col-sm-6">

                        <div class="report-stat-card">

                            <div>
                                <h3 style="font-size:17px;">
                                    <?= reportFormatLkr($totalPaid) ?>
                                </h3>
                                <p>Total Paid Amount</p>
                            </div>

                            <div class="report-stat-icon report-icon-green">
                                <i class="fas fa-check-circle"></i>
                            </div>

                        </div>

                    </div>

                <?php endif; ?>

                <?php if (isset($rows[0]['Outstanding Amount'])): ?>

                    <div class="col-xl-3 col-md-6 col-sm-6">

                        <div class="report-stat-card">

                            <div>
                                <h3 style="font-size:17px;">
                                    <?= reportFormatLkr($totalOutstanding) ?>
                                </h3>
                                <p>Outstanding Amount</p>
                            </div>

                            <div class="report-stat-icon report-icon-red">
                                <i class="fas fa-exclamation-circle"></i>
                            </div>

                        </div>

                    </div>

                <?php endif; ?>

                <?php if (isset($rows[0]['Amount Paid'])): ?>

                    <div class="col-xl-3 col-md-6 col-sm-6">

                        <div class="report-stat-card">

                            <div>
                                <h3 style="font-size:17px;">
                                    <?= reportFormatLkr($totalPayments) ?>
                                </h3>
                                <p>Total Payments Received</p>
                            </div>

                            <div class="report-stat-icon report-icon-green">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>

                        </div>

                    </div>

                <?php endif; ?>

            </div>

            <!-- SEARCH -->

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3 no-print">

                <div class="search-box">

                    <i class="fas fa-search"></i>

                    <input
                        type="search"
                        id="reportSearch"
                        placeholder="Search report records..."
                        autocomplete="off"
                    >

                </div>

                <div class="result-count" id="reportResultCount">
                    Showing <?= number_format($totalRecords) ?> record(s)
                </div>

            </div>

            <!-- DATA TABLE -->

            <?php if (!empty($rows)): ?>

                <div class="table-responsive">

                    <table class="table table-hover report-table"
                           id="reportTable">

                        <thead>

                            <tr>

                                <?php foreach ($columns as $column): ?>

                                    <th>
                                        <?= htmlspecialchars($column) ?>
                                    </th>

                                <?php endforeach; ?>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($rows as $row): ?>

                                <tr>

                                    <?php foreach ($row as $value): ?>

                                        <td>
                                            <?= htmlspecialchars(
                                                (string)($value ?? '-'),
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </td>

                                    <?php endforeach; ?>

                                </tr>

                            <?php endforeach; ?>

                            <tr id="reportNoResults" style="display:none;">

                                <td
                                    colspan="<?= max(1, count($columns)) ?>"
                                    class="text-center py-4"
                                >

                                    <i class="fas fa-search me-1"></i>
                                    No matching records found.

                                </td>

                            </tr>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty-report">

                    <i class="fas fa-folder-open d-block"></i>

                    <h6>No Records Found</h6>

                    <p class="mb-0">
                        There are no records available for this report or date range.
                    </p>

                </div>

            <?php endif; ?>

            <div class="text-end mt-3 no-print">

                <small class="text-muted" style="font-size:10px;">
                    LabNexa | Laboratory Equipment Reservation System
                </small>

            </div>

        </div>

    <?php else: ?>

        <!-- INITIAL EMPTY STATE -->

        <div class="report-card">

            <div class="empty-report">

                <i class="fas fa-chart-bar d-block"></i>

                <h6>Ready to Generate Reports</h6>

                <p class="mb-0">
                    Select a report type and date range, then click
                    Generate Report to view the results.
                </p>

            </div>

        </div>

    <?php endif; ?>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const searchInput = document.getElementById('reportSearch');
    const table = document.getElementById('reportTable');
    const resultCount = document.getElementById('reportResultCount');
    const noResults = document.getElementById('reportNoResults');

    if (!searchInput || !table) {
        return;
    }

    function filterReport() {

        const searchValue = searchInput.value
            .trim()
            .toLowerCase();

        const rows = table.querySelectorAll('tbody tr:not(#reportNoResults)');

        let visibleCount = 0;

        rows.forEach(function (row) {

            const rowText = row.textContent.toLowerCase();

            const matches = (
                searchValue === '' ||
                rowText.includes(searchValue)
            );

            if (matches) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }

        });

        if (noResults) {
            noResults.style.display =
                visibleCount === 0 ? '' : 'none';
        }

        if (resultCount) {
            resultCount.textContent =
                'Showing ' + visibleCount +
                ' of ' + rows.length + ' record(s)';
        }
    }

    searchInput.addEventListener('input', filterReport);

});
</script>

<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';
?>
