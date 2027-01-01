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

$userName = trim(
    ($_SESSION['FIRSTNAME'] ?? '') . ' ' .
    ($_SESSION['LASTNAME'] ?? '')
);

if ($userName === '') {
    $userName = 'Registered User';
}

/* =====================================================
   HELPER FUNCTIONS
===================================================== */

function reportEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function reportDate($value): string
{
    if (empty($value) || $value === '0000-00-00') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false ? '—' : date('d M Y', $timestamp);
}

function reportDateTime($value): string
{
    if (empty($value) || $value === '0000-00-00 00:00:00') {
        return '—';
    }

    $timestamp = strtotime($value);

    return $timestamp === false
        ? '—'
        : date('d M Y, h:i A', $timestamp);
}

function reportMoney($amount): string
{
    return 'LKR ' . number_format((float)$amount, 2);
}

function reportStatusClass($status): string
{
    switch (strtolower(trim((string)$status))) {
        case 'approved':
        case 'returned':
        case 'paid':
            return 'status-approved';

        case 'handed over':
            return 'status-handed';

        case 'pending':
        case 'partial':
            return 'status-pending';

        case 'rejected':
        case 'overdue':
        case 'unpaid':
            return 'status-rejected';

        case 'cancelled':
        case 'waived':
            return 'status-cancelled';

        default:
            return 'status-default';
    }
}

function reportEquipmentAttribute($value): string
{
    return strtolower(trim((string)$value));
}

function isValidReportDate($date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    $dateObject = DateTime::createFromFormat('!Y-m-d', $date);

    return $dateObject &&
        $dateObject->format('Y-m-d') === $date;
}

/* =====================================================
   DATE FILTER VALUES
===================================================== */

$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');

if ($fromDate !== '' && !isValidReportDate($fromDate)) {
    $fromDate = '';
}

if ($toDate !== '' && !isValidReportDate($toDate)) {
    $toDate = '';
}

if ($fromDate !== '' && $toDate !== '' && $fromDate > $toDate) {
    $fromDate = '';
    $toDate = '';
}

/* =====================================================
   RETRIEVE USER RESERVATIONS
===================================================== */

$reservations = [];
$reservationError = '';

$reservationSql = "
    SELECT
        r.ReservationId,
        r.ReservationDate,
        r.StartDate,
        r.PickupTime,
        r.EndDate,
        r.ReturnTime,
        r.Purpose,
        r.Status,
        r.RequestedAt,
        r.ApprovedAt,
        r.ActualHandoverDate,
        r.ActualReturnDate,

        e.EquipmentId,
        e.EquipmentName,
        e.SerialNumber,
        e.Category

    FROM reservations r

    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId

    WHERE r.UserId = ?

    ORDER BY r.RequestedAt DESC
";

$reservationStmt = $db->prepare($reservationSql);

if ($reservationStmt) {
    $reservationStmt->bind_param("i", $userId);

    if ($reservationStmt->execute()) {
        $reservationResult = $reservationStmt->get_result();

        while ($row = $reservationResult->fetch_assoc()) {

            $storedStatus = trim((string)$row['Status']);
            $displayStatus = $storedStatus;

            if (
                strcasecmp($storedStatus, 'Handed Over') === 0 &&
                empty($row['ActualReturnDate']) &&
                !empty($row['EndDate'])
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

                if ($dueTimestamp !== false && $dueTimestamp < time()) {
                    $displayStatus = 'Overdue';
                }
            }

            $row['DisplayStatus'] = $displayStatus;
            $reservations[] = $row;
        }
    } else {
        $reservationError = 'Unable to retrieve reservation records.';
    }

    $reservationStmt->close();
} else {
    $reservationError = 'Unable to prepare the reservation report.';
}

/* =====================================================
   PREPARE RESERVATION REPORT DATA
===================================================== */

$totalReservations = count($reservations);

$pendingCount = 0;
$approvedCount = 0;
$rejectedCount = 0;
$cancelledCount = 0;
$returnedCount = 0;
$overdueCount = 0;
$handedOverCount = 0;

$usageRecords = [];
$overdueRecords = [];

foreach ($reservations as $reservation) {

    $status = trim((string)$reservation['DisplayStatus']);

    switch (strtolower($status)) {
        case 'pending':
            $pendingCount++;
            break;

        case 'approved':
            $approvedCount++;
            break;

        case 'handed over':
            $handedOverCount++;
            break;

        case 'overdue':
            $overdueCount++;
            break;

        case 'rejected':
            $rejectedCount++;
            break;

        case 'cancelled':
            $cancelledCount++;
            break;

        case 'returned':
            $returnedCount++;
            break;
    }

    if (!empty($reservation['ActualHandoverDate'])) {
        $usageRecords[] = $reservation;
    }

    $isCurrentOverdue = false;
    $isReturnedLate = false;
    $overdueDays = 0;

    if (!empty($reservation['EndDate'])) {

        $returnTime = !empty($reservation['ReturnTime'])
            ? $reservation['ReturnTime']
            : '23:59:59';

        if (strlen($returnTime) === 5) {
            $returnTime .= ':00';
        }

        $dueTimestamp = strtotime(
            $reservation['EndDate'] . ' ' . $returnTime
        );

        if ($dueTimestamp !== false) {

            if (!empty($reservation['ActualReturnDate'])) {

                $actualReturnTimestamp = strtotime(
                    $reservation['ActualReturnDate']
                );

                if (
                    $actualReturnTimestamp !== false &&
                    $actualReturnTimestamp > $dueTimestamp
                ) {
                    $isReturnedLate = true;

                    $overdueDays = (int)ceil(
                        ($actualReturnTimestamp - $dueTimestamp) / 86400
                    );
                }

            } elseif (
                !empty($reservation['ActualHandoverDate']) &&
                $dueTimestamp < time()
            ) {
                $isCurrentOverdue = true;

                $overdueDays = (int)ceil(
                    (time() - $dueTimestamp) / 86400
                );
            }
        }
    }

    if ($isCurrentOverdue || $isReturnedLate) {

        $reservation['OverdueDays'] = $overdueDays;

        $reservation['OverdueType'] = $isCurrentOverdue
            ? 'Currently Overdue'
            : 'Returned Late';

        $overdueRecords[] = $reservation;
    }
}

/* =====================================================
   RETRIEVE USER FINE RECORDS
===================================================== */

$fineRecords = [];

$totalFines = 0;
$totalPaid = 0;
$totalOutstanding = 0;
$totalWaived = 0;

$fineError = '';

$fineSql = "
    SELECT
        lf.LateFeeId,
        lf.ReservationId,
        lf.OverdueDays,
        lf.DailyRate,
        lf.TotalFee,
        lf.PaidAmount,
        lf.FeeStatus,
        lf.CalculatedAt,

        r.UserId,
        r.StartDate,
        r.EndDate,
        r.ActualReturnDate,

        e.EquipmentName,
        e.SerialNumber,
        e.Category

    FROM late_fees lf

    INNER JOIN reservations r
        ON lf.ReservationId = r.ReservationId

    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId

    WHERE r.UserId = ?

    ORDER BY lf.CalculatedAt DESC
";

$fineStmt = $db->prepare($fineSql);

if ($fineStmt) {

    $fineStmt->bind_param("i", $userId);

    if ($fineStmt->execute()) {

        $fineResult = $fineStmt->get_result();

        while ($row = $fineResult->fetch_assoc()) {

            $fineRecords[] = $row;

            $fineTotal = (float)$row['TotalFee'];
            $finePaid = (float)$row['PaidAmount'];

            if (strcasecmp($row['FeeStatus'], 'Waived') === 0) {
                $totalWaived += $fineTotal;
            } else {
                $totalFines += $fineTotal;
                $totalPaid += $finePaid;

                $totalOutstanding += max(
                    $fineTotal - $finePaid,
                    0
                );
            }
        }

    } else {
        $fineError = 'Unable to retrieve fine records.';
    }

    $fineStmt->close();

} else {
    $fineError = 'Unable to prepare the fine report.';
}

/* =====================================================
   RETRIEVE USER PAYMENT HISTORY
===================================================== */

$paymentRecords = [];
$paymentError = '';

$paymentSql = "
    SELECT
        fp.PaymentId,
        fp.PaymentReference,
        fp.ReservationId,
        fp.Amount,
        fp.PaymentMethod,
        fp.PaidAt,
        fp.Notes,

        e.EquipmentName,
        e.SerialNumber,
        e.Category

    FROM fine_payments fp

    INNER JOIN reservations r
        ON fp.ReservationId = r.ReservationId

    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId

    WHERE fp.UserId = ?
      AND r.UserId = ?

    ORDER BY fp.PaidAt DESC
";

$paymentStmt = $db->prepare($paymentSql);

if ($paymentStmt) {

    $paymentStmt->bind_param("ii", $userId, $userId);

    if ($paymentStmt->execute()) {

        $paymentResult = $paymentStmt->get_result();

        while ($row = $paymentResult->fetch_assoc()) {
            $paymentRecords[] = $row;
        }

    } else {
        $paymentError = 'Unable to retrieve payment history.';
    }

    $paymentStmt->close();

} else {
    $paymentError = 'Unable to prepare the payment report.';
}

/* =====================================================
   REPORT TOTALS
===================================================== */

$totalUsage = count($usageRecords);
$totalOverdueRecords = count($overdueRecords);

/* =====================================================
   DASHBOARD LAYOUT
===================================================== */

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>

/* GENERAL */

.reports-page {
    padding: 5px 2px 25px;
    background: #f4f7fb;
    min-height: 100vh;
}

.reports-banner {
    background: linear-gradient(120deg, #102b50 0%, #174b7d 100%);
    color: #fff;
    border-radius: 14px;
    padding: 27px 30px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    box-shadow: 0 5px 16px rgba(16,43,80,.13);
}

.reports-banner-content {
    display: flex;
    align-items: center;
    gap: 17px;
}

.reports-banner-icon {
    width: 58px;
    height: 58px;
    min-width: 58px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(255,255,255,.16);
    border: 1px solid rgba(255,255,255,.3);
    border-radius: 14px;
    font-size: 25px;
}

.reports-banner h2 {
    color: #fff;
    font-size: 25px;
    font-weight: 700;
    margin: 0 0 6px;
}

.reports-banner p {
    color: #d6e5f4;
    font-size: 13px;
    margin: 0;
    line-height: 1.6;
}

.reports-home-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 11px 16px;
    color: #fff !important;
    background: rgba(255,255,255,.12);
    border: 1px solid rgba(255,255,255,.35);
    border-radius: 8px;
    text-decoration: none;
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
}

.reports-home-btn:hover {
    background: rgba(255,255,255,.22);
}

/* SUMMARY CARDS */

.report-stat-card {
    background: #fff;
    border: 1px solid #e8eef4;
    border-radius: 13px;
    padding: 19px;
    height: 100%;
    display: flex;
    align-items: center;
    gap: 14px;
    box-shadow: 0 3px 15px rgba(16,42,67,.05);
    transition: .2s ease;
}

.report-stat-card:hover {
    transform: translateY(-3px);
}

.report-stat-icon {
    width: 48px;
    height: 48px;
    min-width: 48px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 21px;
}

.report-icon-blue {
    background: #eaf2f9;
    color: #1769aa;
}

.report-icon-green {
    background: #e7f7ef;
    color: #16834a;
}

.report-icon-orange {
    background: #fff2df;
    color: #d98719;
}

.report-icon-red {
    background: #fdecec;
    color: #d9534f;
}

.report-stat-card h3 {
    color: #102a43;
    font-size: 21px;
    font-weight: 700;
    margin: 0;
    overflow-wrap: anywhere;
}

.report-stat-card p {
    color: #71869d;
    font-size: 12px;
    margin: 5px 0 0;
}

/* FILTERS */

.report-filter-card {
    background: #fff;
    border: 1px solid #e8eef4;
    border-radius: 13px;
    padding: 20px;
    margin-top: 24px;
    box-shadow: 0 3px 15px rgba(16,42,67,.05);
}

.report-section-heading {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
    margin: 0 0 16px;
}

.report-section-heading i {
    color: #1769aa;
    margin-right: 8px;
}

.report-filter-card label {
    display: block;
    color: #425970;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 7px;
}

.report-filter-card .form-control {
    height: 42px;
    border: 1px solid #dfe7ef;
    border-radius: 8px;
    font-size: 13px;
    box-shadow: none;
}

.report-filter-card .form-control:focus {
    border-color: #1769aa;
    box-shadow: 0 0 0 3px rgba(23,105,170,.1);
}

.report-filter-btn {
    width: 100%;
    height: 42px;
    border: 1px solid #dfe7ef;
    background: #f5f8fb;
    color: #536b82;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
}

.report-filter-btn:hover {
    background: #eaf2f9;
    color: #1769aa;
}

.report-filter-hint {
    font-size: 11px;
    color: #71869d;
    margin-top: 13px;
    line-height: 1.6;
}

/* TABS */

.report-tabs-card {
    background: #fff;
    border: 1px solid #e8eef4;
    border-radius: 13px;
    padding: 10px;
    margin-top: 24px;
    box-shadow: 0 3px 15px rgba(16,42,67,.05);
}

.report-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.report-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border: 1px solid transparent;
    background: transparent;
    color: #60758a;
    padding: 12px 17px;
    border-radius: 9px;
    font-size: 13px;
    font-weight: 600;
}

.report-tab:hover {
    background: #f3f7fb;
    color: #1769aa;
}

.report-tab.active {
    background: #eaf2f9;
    border-color: #d6e6f5;
    color: #1769aa;
}

/* REPORT CONTENT */

.report-content-card {
    background: #fff;
    border: 1px solid #e8eef4;
    border-radius: 13px;
    padding: 22px;
    margin-top: 18px;
    box-shadow: 0 3px 15px rgba(16,42,67,.05);
}

.report-panel {
    display: none;
}

.report-panel.active {
    display: block;
}

.report-panel-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.report-panel-header h4 {
    color: #102a43;
    font-size: 18px;
    font-weight: 700;
    margin: 0 0 6px;
}

.report-panel-header p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.report-action-buttons {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.report-action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border: 1px solid #dfe7ef;
    background: #fff;
    color: #536b82;
    padding: 9px 13px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 600;
}

.report-action-btn:hover {
    background: #eaf2f9;
    color: #1769aa;
    border-color: #b9d3e9;
}

/* TABLES */

.report-table-wrapper {
    width: 100%;
    overflow-x: auto;
    border: 1px solid #e8eef4;
    border-radius: 10px;
}

.report-table {
    width: 100%;
    min-width: 750px;
    border-collapse: collapse;
    margin: 0;
}

.report-table thead th {
    background: #f4f7fb;
    color: #425970;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .3px;
    padding: 14px 13px;
    border-bottom: 1px solid #e5edf4;
    white-space: nowrap;
}

.report-table tbody td {
    color: #536b82;
    font-size: 12px;
    padding: 14px 13px;
    border-bottom: 1px solid #edf1f5;
    vertical-align: middle;
}

.report-table tbody tr:last-child td {
    border-bottom: none;
}

.report-table tbody tr:hover {
    background: #f9fbfd;
}

.report-table strong {
    color: #102a43;
    font-weight: 600;
}

.report-muted {
    color: #8a9bad;
    font-size: 11px;
}

/* STATUS */

.report-status {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.status-approved {
    background: #e7f7ef;
    color: #16834a;
}

.status-handed {
    background: #eaf2ff;
    color: #1769aa;
}

.status-pending {
    background: #fff2df;
    color: #b87512;
}

.status-rejected {
    background: #fdecec;
    color: #c0392b;
}

.status-cancelled,
.status-default {
    background: #edf0f3;
    color: #596b7c;
}

/* EMPTY STATE */

.report-empty {
    text-align: center;
    padding: 45px 20px;
    color: #71869d;
}

.report-empty i {
    display: block;
    font-size: 40px;
    color: #a9bbcb;
    margin-bottom: 13px;
}

.report-empty h5 {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 7px;
}

.report-empty p {
    font-size: 12px;
    margin: 0;
}

/* FINE SUMMARY */

.fine-summary-box {
    background: #f5f8fb;
    border: 1px solid #e5edf4;
    border-radius: 10px;
    padding: 16px;
    height: 100%;
}

.fine-summary-box p {
    color: #71869d;
    font-size: 12px;
    margin: 0 0 7px;
}

.fine-summary-box h5 {
    color: #102a43;
    font-size: 19px;
    font-weight: 700;
    margin: 0;
}

/* NOTES */

.report-footer-note {
    margin-top: 18px;
    padding: 13px 15px;
    background: #f4f7fb;
    border: 1px solid #e8eef4;
    border-radius: 9px;
    color: #71869d;
    font-size: 11px;
    line-height: 1.6;
}

/* PRINT HEADER */

.report-print-header {
    display: none;
}

/* RESPONSIVE */

@media (max-width: 768px) {

    .reports-page {
        padding: 15px;
    }

    .reports-banner {
        padding: 22px 20px;
        align-items: flex-start;
        flex-direction: column;
    }

    .reports-banner h2 {
        font-size: 21px;
    }

    .reports-banner-icon {
        width: 49px;
        height: 49px;
        min-width: 49px;
        font-size: 22px;
    }

    .reports-home-btn {
        width: 100%;
    }

    .report-tabs {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .report-tab {
        padding: 11px 8px;
        font-size: 12px;
    }

    .report-content-card {
        padding: 16px;
    }

    .report-panel-header {
        flex-direction: column;
    }
}

/* =====================================================
   PRINT / PDF DESIGN
===================================================== */

@media print {

    @page {
        size: A4 landscape;
        margin: 13mm;
    }

    html,
    body {
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
        background: #fff !important;
        font-family: Arial, sans-serif !important;
    }

    /* Hide dashboard elements and page controls */

    .dashboard-sidebar,
    .dashboard-header,
    .dashboard-footer,
    header,
    footer,
    nav,
    aside,
    .sidebar,
    .reports-banner,
    .report-filter-card,
    .report-tabs-card,
    .report-action-buttons,
    .report-stat-card {
        display: none !important;
    }

    /* Prevent dashboard layout positioning */

    .dashboard-content,
    .dashboard-main,
    .main-content,
    .content-wrapper,
    .reports-page {
        width: 100% !important;
        max-width: none !important;
        margin: 0 !important;
        padding: 0 !important;
        position: static !important;
        transform: none !important;
        background: #fff !important;
        overflow: visible !important;
    }

    /* PDF heading - separate lines to avoid overlap */

    .report-print-header {
        display: block !important;
        width: 100% !important;
        position: relative !important;
        float: none !important;
        clear: both !important;
        margin: 0 0 22px 0 !important;
        padding: 0 0 14px 0 !important;
        border-bottom: 2px solid #174b7d !important;
        color: #102a43 !important;
        overflow: visible !important;
        line-height: 1.5 !important;
    }

    .report-print-header h2 {
        display: block !important;
        position: static !important;
        float: none !important;
        clear: both !important;
        font-size: 23px !important;
        font-weight: 700 !important;
        line-height: 1.3 !important;
        margin: 0 0 8px 0 !important;
        padding: 0 !important;
        color: #102a43 !important;
    }

    .report-print-header h4 {
        display: block !important;
        position: static !important;
        float: none !important;
        clear: both !important;
        font-size: 16px !important;
        font-weight: 600 !important;
        line-height: 1.4 !important;
        margin: 0 0 9px 0 !important;
        padding: 0 !important;
        color: #174b7d !important;
    }

    .report-print-header p {
        display: block !important;
        position: static !important;
        float: none !important;
        clear: both !important;
        font-size: 10px !important;
        line-height: 1.6 !important;
        margin: 3px 0 !important;
        padding: 0 !important;
        color: #536b82 !important;
        overflow-wrap: anywhere !important;
    }

    .report-print-header hr {
        display: none !important;
    }

    .report-content-card {
        display: block !important;
        width: 100% !important;
        position: static !important;
        margin: 0 !important;
        padding: 0 !important;
        border: none !important;
        box-shadow: none !important;
        overflow: visible !important;
    }

    .report-panel {
        display: none !important;
        position: static !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    .report-panel.active {
        display: block !important;
    }

    .report-panel-header {
        display: block !important;
        margin: 0 0 15px 0 !important;
        padding: 0 !important;
    }

    .report-panel-header h4 {
        font-size: 15px !important;
        color: #102a43 !important;
    }

    .report-panel-header p {
        font-size: 10px !important;
    }

    .report-table-wrapper {
        width: 100% !important;
        overflow: visible !important;
        border: 1px solid #ddd !important;
        border-radius: 0 !important;
    }

    .report-table {
        width: 100% !important;
        min-width: 0 !important;
        border-collapse: collapse !important;
        table-layout: auto !important;
    }

    .report-table thead {
        display: table-header-group !important;
    }

    .report-table tbody {
        display: table-row-group !important;
    }

    .report-table thead th {
        background: #eaf0f6 !important;
        color: #102a43 !important;
        font-size: 8px !important;
        padding: 7px 5px !important;
        border: 1px solid #ddd !important;
        white-space: normal !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .report-table tbody td {
        color: #333 !important;
        font-size: 8px !important;
        padding: 7px 5px !important;
        border: 1px solid #ddd !important;
        overflow-wrap: anywhere !important;
    }

    .report-table tr {
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }

    .report-status {
        border: 1px solid #ccc !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .fine-summary-box {
        border: 1px solid #ddd !important;
        background: #fff !important;
        break-inside: avoid !important;
    }

    .report-footer-note {
        color: #555 !important;
        background: #fff !important;
        border: 1px solid #ddd !important;
        break-inside: avoid !important;
    }

    .report-empty {
        padding: 20px !important;
    }

    /* Avoid splitting section headings from their tables */

    .report-section-heading {
        break-after: avoid !important;
        page-break-after: avoid !important;
    }

    .report-panel .row {
        break-inside: avoid;
    }
}

</style>

<div class="reports-page">

    <!-- PAGE BANNER -->

    <div class="reports-banner">

        <div class="reports-banner-content">

            <div class="reports-banner-icon">
                <i class="bi bi-file-earmark-bar-graph"></i>
            </div>

            <div>
                <h2>My Reports</h2>
                <p>
                    View your reservation history, equipment usage,
                    overdue records and fine information in one place.
                </p>
            </div>

        </div>

        <a href="user_dashboard.php" class="reports-home-btn">
            <i class="bi bi-house-door"></i>
            Dashboard
        </a>

    </div>

    <!-- SUMMARY CARDS -->

    <div class="row g-3">

        <div class="col-xl-3 col-md-6">
            <div class="report-stat-card">
                <div class="report-stat-icon report-icon-blue">
                    <i class="bi bi-calendar-check"></i>
                </div>
                <div>
                    <h3><?= $totalReservations; ?></h3>
                    <p>Total Reservations</p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="report-stat-card">
                <div class="report-stat-icon report-icon-green">
                    <i class="bi bi-pc-display"></i>
                </div>
                <div>
                    <h3><?= $totalUsage; ?></h3>
                    <p>Equipment Usage Records</p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="report-stat-card">
                <div class="report-stat-icon report-icon-orange">
                    <i class="bi bi-exclamation-triangle"></i>
                </div>
                <div>
                    <h3><?= $totalOverdueRecords; ?></h3>
                    <p>Overdue Records</p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="report-stat-card">
                <div class="report-stat-icon report-icon-red">
                    <i class="bi bi-cash-coin"></i>
                </div>
                <div>
                    <h3><?= reportEscape(reportMoney($totalOutstanding)); ?></h3>
                    <p>Outstanding Fines</p>
                </div>
            </div>
        </div>

    </div>

    <!-- FILTERS -->

    <div class="report-filter-card">

        <h5 class="report-section-heading">
            <i class="bi bi-funnel"></i>
            Report Filters
        </h5>

        <div class="row g-3">

            <div class="col-lg-4 col-md-6">
                <label for="reportSearch">Search Records</label>
                <input
                    type="text"
                    id="reportSearch"
                    class="form-control"
                    placeholder="Equipment, serial number or reservation ID..."
                >
            </div>

            <div class="col-lg-4 col-md-6">
                <label for="reportEquipment">Equipment</label>
                <select id="reportEquipment" class="form-control">
                    <option value="">All Equipment</option>
                </select>
            </div>

            <div class="col-lg-4 col-md-6">
                <label for="reportCategory">Equipment Category</label>
                <select id="reportCategory" class="form-control">
                    <option value="">All Categories</option>
                </select>
            </div>

            <div class="col-lg-3 col-md-6">
                <label for="reportStatus">Reservation / Fine Status</label>
                <select id="reportStatus" class="form-control">
                    <option value="">All Statuses</option>
                    <option value="pending">Pending</option>
                    <option value="approved">Approved</option>
                    <option value="handed over">Handed Over</option>
                    <option value="returned">Returned</option>
                    <option value="rejected">Rejected</option>
                    <option value="cancelled">Cancelled</option>
                    <option value="overdue">Overdue</option>
                    <option value="currently overdue">Currently Overdue</option>
                    <option value="returned late">Returned Late</option>
                    <option value="unpaid">Unpaid</option>
                    <option value="partial">Partial</option>
                    <option value="paid">Paid</option>
                    <option value="waived">Waived</option>
                </select>
            </div>

            <div class="col-lg-3 col-md-6">
                <label for="reportFromDate">From Date</label>
                <input
                    type="date"
                    id="reportFromDate"
                    class="form-control"
                    value="<?= reportEscape($fromDate); ?>"
                >
            </div>

            <div class="col-lg-3 col-md-6">
                <label for="reportToDate">To Date</label>
                <input
                    type="date"
                    id="reportToDate"
                    class="form-control"
                    value="<?= reportEscape($toDate); ?>"
                >
            </div>

            <div class="col-lg-3 col-md-6 d-flex align-items-end gap-2">

                <button type="button" id="applyReportFilter" class="report-filter-btn">
                    <i class="bi bi-filter me-1"></i>
                    Apply
                </button>

                <button type="button" id="clearReportFilter" class="report-filter-btn">
                    <i class="bi bi-arrow-counterclockwise me-1"></i>
                    Clear
                </button>

            </div>

        </div>

        <div class="report-filter-hint">
            <i class="bi bi-info-circle me-1"></i>
            Filters apply to the currently selected report. Search checks equipment names,
            serial numbers and record IDs. Date filters use the relevant date for each report.
            Summary cards display your overall records.
        </div>

    </div>

    <!-- REPORT TABS -->

    <div class="report-tabs-card">

        <div class="report-tabs">

            <button type="button" class="report-tab active" data-tab="reservations">
                <i class="bi bi-calendar-check"></i>
                Reservations
            </button>

            <button type="button" class="report-tab" data-tab="usage">
                <i class="bi bi-pc-display"></i>
                Equipment Usage
            </button>

            <button type="button" class="report-tab" data-tab="overdue">
                <i class="bi bi-exclamation-triangle"></i>
                Overdue
            </button>

            <button type="button" class="report-tab" data-tab="fines">
                <i class="bi bi-cash-coin"></i>
                Fines
            </button>

        </div>

    </div>

    <div class="report-content-card">

        <!-- PRINT HEADER -->

        <div class="report-print-header">

            <h2>LabNexa - My Reports</h2>

            <h4 id="printReportTitle">My Reservation Report</h4>

            <p>
                Prepared for:
                <strong><?= reportEscape($userName); ?></strong>
            </p>

            <p>
                Generated on:
                <?= date('d M Y, h:i A'); ?>
            </p>

            <p id="printDateRange"></p>

        </div>

        <!-- =================================================
             RESERVATION REPORT
        ================================================== -->

        <section class="report-panel active" id="panel-reservations">

            <div class="report-panel-header">

                <div>
                    <h4>My Reservation Report</h4>
                    <p>
                        A summary of your equipment reservation requests
                        and their current statuses.
                    </p>
                </div>

                <div class="report-action-buttons">

                    <button type="button" class="report-action-btn export-csv">
                        <i class="bi bi-file-earmark-spreadsheet"></i>
                        Export CSV
                    </button>

                    <button type="button" class="report-action-btn print-report">
                        <i class="bi bi-file-earmark-pdf"></i>
                        Print / Save as PDF
                    </button>

                </div>

            </div>

            <div class="row g-3 mb-4">

                <?php
                $reservationSummary = [
                    ['Pending', $pendingCount],
                    ['Approved / Handed Over', $approvedCount + $handedOverCount],
                    ['Returned', $returnedCount],
                    ['Rejected', $rejectedCount],
                    ['Cancelled', $cancelledCount],
                    ['Overdue', $overdueCount]
                ];
                ?>

                <?php foreach ($reservationSummary as $summary): ?>

                    <div class="col-md-4 col-6">
                        <div class="fine-summary-box">
                            <p><?= reportEscape($summary[0]); ?></p>
                            <h5><?= (int)$summary[1]; ?></h5>
                        </div>
                    </div>

                <?php endforeach; ?>

            </div>

            <?php if ($reservationError !== ''): ?>

                <div class="alert alert-danger">
                    <?= reportEscape($reservationError); ?>
                </div>

            <?php elseif (empty($reservations)): ?>

                <div class="report-empty">
                    <i class="bi bi-calendar-x"></i>
                    <h5>No Reservation Records</h5>
                    <p>You have not made any equipment reservations yet.</p>
                </div>

            <?php else: ?>

                <div class="report-table-wrapper">

                    <table class="report-table" id="reservationReportTable">

                        <thead>
                            <tr>
                                <th>Reservation ID</th>
                                <th>Equipment</th>
                                <th>Category</th>
                                <th>Requested Date</th>
                                <th>Pickup Date</th>
                                <th>Return Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($reservations as $row): ?>

                                <tr
                                    data-report-date="<?= reportEscape(substr((string)$row['ReservationDate'], 0, 10)); ?>"
                                    data-equipment="<?= reportEscape(reportEquipmentAttribute($row['EquipmentName'])); ?>"
                                    data-category="<?= reportEscape(reportEquipmentAttribute($row['Category'])); ?>"
                                    data-status="<?= reportEscape(strtolower($row['DisplayStatus'])); ?>"
                                >

                                    <td>
                                        <strong>#<?= (int)$row['ReservationId']; ?></strong>
                                    </td>

                                    <td>
                                        <strong><?= reportEscape($row['EquipmentName']); ?></strong>
                                        <div class="report-muted">
                                            <?= reportEscape($row['SerialNumber']); ?>
                                        </div>
                                    </td>

                                    <td><?= reportEscape($row['Category']); ?></td>

                                    <td><?= reportDate($row['ReservationDate']); ?></td>

                                    <td>
                                        <?= reportDate($row['StartDate']); ?>
                                        <div class="report-muted">
                                            <?= reportEscape($row['PickupTime'] ?: '—'); ?>
                                        </div>
                                    </td>

                                    <td>
                                        <?= reportDate($row['EndDate']); ?>
                                        <div class="report-muted">
                                            <?= reportEscape($row['ReturnTime'] ?: '—'); ?>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="report-status <?= reportStatusClass($row['DisplayStatus']); ?>">
                                            <?= reportEscape($row['DisplayStatus']); ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

        <!-- =================================================
             EQUIPMENT USAGE REPORT
        ================================================== -->

        <section class="report-panel" id="panel-usage">

            <div class="report-panel-header">

                <div>
                    <h4>Equipment Usage Report</h4>
                    <p>
                        Details of equipment physically handed over
                        to you and their return information.
                    </p>
                </div>

                <div class="report-action-buttons">

                    <button type="button" class="report-action-btn export-csv">
                        <i class="bi bi-file-earmark-spreadsheet"></i>
                        Export CSV
                    </button>

                    <button type="button" class="report-action-btn print-report">
                        <i class="bi bi-file-earmark-pdf"></i>
                        Print / Save as PDF
                    </button>

                </div>

            </div>

            <?php if (empty($usageRecords)): ?>

                <div class="report-empty">
                    <i class="bi bi-pc-display"></i>
                    <h5>No Equipment Usage Records</h5>
                    <p>Equipment usage records will appear after an item has been handed over to you.</p>
                </div>

            <?php else: ?>

                <div class="report-table-wrapper">

                    <table class="report-table" id="usageReportTable">

                        <thead>
                            <tr>
                                <th>Reservation ID</th>
                                <th>Equipment</th>
                                <th>Category</th>
                                <th>Pickup Date</th>
                                <th>Actual Handover</th>
                                <th>Expected Return</th>
                                <th>Actual Return</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($usageRecords as $row): ?>

                                <tr
                                    data-report-date="<?= reportEscape(substr((string)$row['ActualHandoverDate'], 0, 10)); ?>"
                                    data-equipment="<?= reportEscape(reportEquipmentAttribute($row['EquipmentName'])); ?>"
                                    data-category="<?= reportEscape(reportEquipmentAttribute($row['Category'])); ?>"
                                    data-status="<?= reportEscape(strtolower($row['DisplayStatus'])); ?>"
                                >

                                    <td>
                                        <strong>#<?= (int)$row['ReservationId']; ?></strong>
                                    </td>

                                    <td>
                                        <strong><?= reportEscape($row['EquipmentName']); ?></strong>
                                        <div class="report-muted">
                                            <?= reportEscape($row['SerialNumber']); ?>
                                        </div>
                                    </td>

                                    <td><?= reportEscape($row['Category']); ?></td>

                                    <td>
                                        <?= reportDate($row['StartDate']); ?>
                                        <div class="report-muted">
                                            <?= reportEscape($row['PickupTime'] ?: '—'); ?>
                                        </div>
                                    </td>

                                    <td><?= reportDateTime($row['ActualHandoverDate']); ?></td>

                                    <td>
                                        <?= reportDate($row['EndDate']); ?>
                                        <div class="report-muted">
                                            <?= reportEscape($row['ReturnTime'] ?: '—'); ?>
                                        </div>
                                    </td>

                                    <td><?= reportDateTime($row['ActualReturnDate']); ?></td>

                                    <td>
                                        <span class="report-status <?= reportStatusClass($row['DisplayStatus']); ?>">
                                            <?= reportEscape($row['DisplayStatus']); ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

        <!-- =================================================
             OVERDUE REPORT
        ================================================== -->

        <section class="report-panel" id="panel-overdue">

            <div class="report-panel-header">

                <div>
                    <h4>Overdue Report</h4>
                    <p>
                        Current overdue equipment and previously
                        returned equipment that was returned late.
                    </p>
                </div>

                <div class="report-action-buttons">

                    <button type="button" class="report-action-btn export-csv">
                        <i class="bi bi-file-earmark-spreadsheet"></i>
                        Export CSV
                    </button>

                    <button type="button" class="report-action-btn print-report">
                        <i class="bi bi-file-earmark-pdf"></i>
                        Print / Save as PDF
                    </button>

                </div>

            </div>

            <?php if (empty($overdueRecords)): ?>

                <div class="report-empty">
                    <i class="bi bi-check-circle"></i>
                    <h5>No Overdue Records</h5>
                    <p>You currently have no overdue or late-return records.</p>
                </div>

            <?php else: ?>

                <div class="report-table-wrapper">

                    <table class="report-table" id="overdueReportTable">

                        <thead>
                            <tr>
                                <th>Reservation ID</th>
                                <th>Equipment</th>
                                <th>Category</th>
                                <th>Expected Return</th>
                                <th>Actual Return</th>
                                <th>Overdue Days</th>
                                <th>Record Type</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($overdueRecords as $row): ?>

                                <tr
                                    data-report-date="<?= reportEscape(substr((string)$row['EndDate'], 0, 10)); ?>"
                                    data-equipment="<?= reportEscape(reportEquipmentAttribute($row['EquipmentName'])); ?>"
                                    data-category="<?= reportEscape(reportEquipmentAttribute($row['Category'])); ?>"
                                    data-status="<?= reportEscape(strtolower($row['OverdueType'])); ?>"
                                >

                                    <td>
                                        <strong>#<?= (int)$row['ReservationId']; ?></strong>
                                    </td>

                                    <td>
                                        <strong><?= reportEscape($row['EquipmentName']); ?></strong>
                                        <div class="report-muted">
                                            <?= reportEscape($row['SerialNumber']); ?>
                                        </div>
                                    </td>

                                    <td><?= reportEscape($row['Category']); ?></td>

                                    <td>
                                        <?= reportDate($row['EndDate']); ?>
                                        <div class="report-muted">
                                            <?= reportEscape($row['ReturnTime'] ?: '—'); ?>
                                        </div>
                                    </td>

                                    <td><?= reportDateTime($row['ActualReturnDate']); ?></td>

                                    <td>
                                        <strong><?= (int)$row['OverdueDays']; ?></strong>
                                        day(s)
                                    </td>

                                    <td>
                                        <span class="report-status <?= $row['OverdueType'] === 'Currently Overdue' ? 'status-rejected' : 'status-pending'; ?>">
                                            <?= reportEscape($row['OverdueType']); ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

            <div class="report-footer-note">
                <i class="bi bi-info-circle me-1"></i>
                Overdue days are calculated from the expected return date and time.
                This report does not modify reservation statuses or fine records.
            </div>

        </section>

        <!-- =================================================
             FINE REPORT
        ================================================== -->

        <section class="report-panel" id="panel-fines">

            <div class="report-panel-header">

                <div>
                    <h4>Fine Report</h4>
                    <p>
                        Your recorded fines, payment history and
                        outstanding fine balance.
                    </p>
                </div>

                <div class="report-action-buttons">

                    <button
                        type="button"
                        class="report-action-btn export-csv"
                        data-table="fineReportTable"
                    >
                        <i class="bi bi-file-earmark-spreadsheet"></i>
                        Export Fine Records
                    </button>

                    <button type="button" class="report-action-btn print-report">
                        <i class="bi bi-file-earmark-pdf"></i>
                        Print / Save as PDF
                    </button>

                </div>

            </div>

            <!-- FINE SUMMARY -->

            <div class="row g-3 mb-4">

                <div class="col-lg-3 col-md-6">
                    <div class="fine-summary-box">
                        <p>Total Recorded Fines</p>
                        <h5><?= reportEscape(reportMoney($totalFines)); ?></h5>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <div class="fine-summary-box">
                        <p>Total Paid</p>
                        <h5><?= reportEscape(reportMoney($totalPaid)); ?></h5>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <div class="fine-summary-box">
                        <p>Outstanding Balance</p>
                        <h5><?= reportEscape(reportMoney($totalOutstanding)); ?></h5>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <div class="fine-summary-box">
                        <p>Waived Fines</p>
                        <h5><?= reportEscape(reportMoney($totalWaived)); ?></h5>
                    </div>
                </div>

            </div>

            <!-- FINE RECORDS -->

            <h5 class="report-section-heading">
                <i class="bi bi-receipt"></i>
                Fine Records
            </h5>

            <?php if ($fineError !== ''): ?>

                <div class="alert alert-danger">
                    <?= reportEscape($fineError); ?>
                </div>

            <?php elseif (empty($fineRecords)): ?>

                <div class="report-empty">
                    <i class="bi bi-cash-stack"></i>
                    <h5>No Fine Records</h5>
                    <p>You currently have no recorded equipment fines.</p>
                </div>

            <?php else: ?>

                <div class="report-table-wrapper mb-4">

                    <table class="report-table" id="fineReportTable">

                        <thead>
                            <tr>
                                <th>Fine ID</th>
                                <th>Reservation ID</th>
                                <th>Equipment</th>
                                <th>Category</th>
                                <th>Overdue Days</th>
                                <th>Daily Rate</th>
                                <th>Total Fine</th>
                                <th>Paid Amount</th>
                                <th>Outstanding</th>
                                <th>Status</th>
                                <th>Calculated Date</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($fineRecords as $row): ?>

                                <?php
                                $fineTotal = (float)$row['TotalFee'];
                                $finePaid = (float)$row['PaidAmount'];

                                $fineOutstanding = (
                                    strcasecmp($row['FeeStatus'], 'Waived') === 0
                                ) ? 0 : max($fineTotal - $finePaid, 0);
                                ?>

                                <tr
                                    data-report-date="<?= reportEscape(substr((string)$row['CalculatedAt'], 0, 10)); ?>"
                                    data-equipment="<?= reportEscape(reportEquipmentAttribute($row['EquipmentName'])); ?>"
                                    data-category="<?= reportEscape(reportEquipmentAttribute($row['Category'])); ?>"
                                    data-status="<?= reportEscape(strtolower($row['FeeStatus'])); ?>"
                                >

                                    <td>#<?= (int)$row['LateFeeId']; ?></td>

                                    <td>#<?= (int)$row['ReservationId']; ?></td>

                                    <td>
                                        <strong><?= reportEscape($row['EquipmentName']); ?></strong>
                                        <div class="report-muted">
                                            <?= reportEscape($row['SerialNumber']); ?>
                                        </div>
                                    </td>

                                    <td><?= reportEscape($row['Category']); ?></td>

                                    <td><?= (int)$row['OverdueDays']; ?></td>

                                    <td><?= reportEscape(reportMoney($row['DailyRate'])); ?></td>

                                    <td>
                                        <strong><?= reportEscape(reportMoney($fineTotal)); ?></strong>
                                    </td>

                                    <td><?= reportEscape(reportMoney($finePaid)); ?></td>

                                    <td>
                                        <strong><?= reportEscape(reportMoney($fineOutstanding)); ?></strong>
                                    </td>

                                    <td>
                                        <span class="report-status <?= reportStatusClass($row['FeeStatus']); ?>">
                                            <?= reportEscape($row['FeeStatus']); ?>
                                        </span>
                                    </td>

                                    <td><?= reportDateTime($row['CalculatedAt']); ?></td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

            <!-- PAYMENT HISTORY -->

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

                <h5 class="report-section-heading mb-0">
                    <i class="bi bi-credit-card"></i>
                    Payment History
                </h5>

                <div class="report-action-buttons">

                    <button
                        type="button"
                        class="report-action-btn export-csv"
                        data-table="paymentReportTable"
                    >
                        <i class="bi bi-file-earmark-spreadsheet"></i>
                        Export Payment History
                    </button>

                </div>

            </div>

            <?php if ($paymentError !== ''): ?>

                <div class="alert alert-danger">
                    <?= reportEscape($paymentError); ?>
                </div>

            <?php elseif (empty($paymentRecords)): ?>

                <div class="report-empty">
                    <i class="bi bi-wallet2"></i>
                    <h5>No Payment History</h5>
                    <p>Your recorded fine payments will appear here.</p>
                </div>

            <?php else: ?>

                <div class="report-table-wrapper">

                    <table class="report-table" id="paymentReportTable">

                        <thead>
                            <tr>
                                <th>Payment Reference</th>
                                <th>Reservation ID</th>
                                <th>Equipment</th>
                                <th>Category</th>
                                <th>Amount Paid</th>
                                <th>Payment Method</th>
                                <th>Payment Date</th>
                                <th>Notes</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($paymentRecords as $row): ?>

                                <tr
                                    data-report-date="<?= reportEscape(substr((string)$row['PaidAt'], 0, 10)); ?>"
                                    data-equipment="<?= reportEscape(reportEquipmentAttribute($row['EquipmentName'])); ?>"
                                    data-category="<?= reportEscape(reportEquipmentAttribute($row['Category'])); ?>"
                                    data-status=""
                                >

                                    <td>
                                        <strong><?= reportEscape($row['PaymentReference']); ?></strong>
                                    </td>

                                    <td>#<?= (int)$row['ReservationId']; ?></td>

                                    <td><?= reportEscape($row['EquipmentName']); ?></td>

                                    <td><?= reportEscape($row['Category']); ?></td>

                                    <td>
                                        <strong><?= reportEscape(reportMoney($row['Amount'])); ?></strong>
                                    </td>

                                    <td><?= reportEscape($row['PaymentMethod']); ?></td>

                                    <td><?= reportDateTime($row['PaidAt']); ?></td>

                                    <td><?= reportEscape($row['Notes'] ?: '—'); ?></td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

            <div class="report-footer-note">
                <i class="bi bi-info-circle me-1"></i>
                Fine and payment information is retrieved from existing
                LabNexa records. Waived fines are excluded from the
                outstanding balance.
            </div>

        </section>

    </div>

</div>

<!-- =====================================================
     REPORT JAVASCRIPT
===================================================== -->

<script>
document.addEventListener('DOMContentLoaded', function () {

    const tabs = document.querySelectorAll('.report-tab');
    const panels = document.querySelectorAll('.report-panel');

    const searchInput = document.getElementById('reportSearch');
    const equipmentSelect = document.getElementById('reportEquipment');
    const categorySelect = document.getElementById('reportCategory');
    const statusSelect = document.getElementById('reportStatus');

    const fromDate = document.getElementById('reportFromDate');
    const toDate = document.getElementById('reportToDate');

    const applyFilter = document.getElementById('applyReportFilter');
    const clearFilter = document.getElementById('clearReportFilter');

    const printTitle = document.getElementById('printReportTitle');
    const printDateRange = document.getElementById('printDateRange');

    let activeTab = 'reservations';

    const reportTitles = {
        reservations: 'My Reservation Report',
        usage: 'Equipment Usage Report',
        overdue: 'Overdue Report',
        fines: 'Fine Report'
    };

    /* =================================================
       POPULATE EQUIPMENT AND CATEGORY FILTERS
    ================================================= */

    function populateSelect(selectElement, attributeName, defaultText) {

        const values = new Set();

        document.querySelectorAll(
            '.report-panel tbody tr[data-' + attributeName + ']'
        ).forEach(function (row) {

            const value = row.dataset[attributeName] || '';

            if (value.trim() !== '') {
                values.add(value);
            }

        });

        Array.from(values).sort().forEach(function (value) {

            const option = document.createElement('option');

            option.value = value;
            option.textContent = value.charAt(0).toUpperCase() + value.slice(1);

            selectElement.appendChild(option);

        });
    }

    populateSelect(equipmentSelect, 'equipment', 'All Equipment');
    populateSelect(categorySelect, 'category', 'All Categories');

    /* =================================================
       TAB SWITCHING
    ================================================= */

    function showReport(tabName) {

        activeTab = tabName;

        tabs.forEach(function (tab) {

            tab.classList.toggle(
                'active',
                tab.dataset.tab === tabName
            );

        });

        panels.forEach(function (panel) {

            panel.classList.toggle(
                'active',
                panel.id === 'panel-' + tabName
            );

        });

        applyFilters();
    }

    tabs.forEach(function (tab) {

        tab.addEventListener('click', function () {
            showReport(tab.dataset.tab);
        });

    });

    /* =================================================
       FILTER LOGIC
    ================================================= */

    function applyFilters() {

        const search = searchInput.value.trim().toLowerCase();
        const selectedEquipment = equipmentSelect.value.toLowerCase();
        const selectedCategory = categorySelect.value.toLowerCase();
        const selectedStatus = statusSelect.value.toLowerCase();

        const start = fromDate.value;
        const end = toDate.value;

        if (start && end && start > end) {
            alert('The From Date cannot be later than the To Date.');
            return false;
        }

        const activePanel = document.getElementById('panel-' + activeTab);

        if (!activePanel) {
            return false;
        }

        activePanel.querySelectorAll('tbody tr').forEach(function (row) {

            const rowDate = row.dataset.reportDate || '';
            const equipment = row.dataset.equipment || '';
            const category = row.dataset.category || '';
            const status = row.dataset.status || '';

            const rowText = row.innerText.toLowerCase();

            let visible = true;

            /* SEARCH */

            if (search && !rowText.includes(search)) {
                visible = false;
            }

            /* EQUIPMENT */

            if (
                selectedEquipment &&
                equipment !== selectedEquipment
            ) {
                visible = false;
            }

            /* CATEGORY */

            if (
                selectedCategory &&
                category !== selectedCategory
            ) {
                visible = false;
            }

            /* STATUS */

            if (
                selectedStatus &&
                status !== selectedStatus
            ) {
                visible = false;
            }

            /* FROM DATE */

            if (
                start &&
                (!rowDate || rowDate < start)
            ) {
                visible = false;
            }

            /* TO DATE */

            if (
                end &&
                (!rowDate || rowDate > end)
            ) {
                visible = false;
            }

            row.style.display = visible ? '' : 'none';

        });

        return true;
    }

    applyFilter.addEventListener('click', function () {
        applyFilters();
    });

    /* =================================================
       AUTOMATIC FILTERING
    ================================================= */

    searchInput.addEventListener('input', applyFilters);
    equipmentSelect.addEventListener('change', applyFilters);
    categorySelect.addEventListener('change', applyFilters);
    statusSelect.addEventListener('change', applyFilters);
    fromDate.addEventListener('change', applyFilters);
    toDate.addEventListener('change', applyFilters);

    /* =================================================
       CLEAR FILTERS
    ================================================= */

    clearFilter.addEventListener('click', function () {

        searchInput.value = '';
        equipmentSelect.value = '';
        categorySelect.value = '';
        statusSelect.value = '';

        fromDate.value = '';
        toDate.value = '';

        document.querySelectorAll(
            '.report-panel tbody tr'
        ).forEach(function (row) {
            row.style.display = '';
        });

    });

    /* =================================================
       CSV EXPORT
    ================================================= */

    function exportCurrentReport(button) {

        const panel = button.closest('.report-panel');

        if (!panel) {
            return;
        }

        const selectedTable = button.dataset.table
            ? document.getElementById(button.dataset.table)
            : null;

        const tables = selectedTable
            ? [selectedTable]
            : Array.from(panel.querySelectorAll('table.report-table'));

        if (tables.length === 0) {
            alert('There is no report data to export.');
            return;
        }

        let csvRows = [];

        tables.forEach(function (table, index) {

            if (index > 0) {
                csvRows.push([]);
            }

            const tableHeading = table.id === 'fineReportTable'
                ? 'Fine Records'
                : table.id === 'paymentReportTable'
                    ? 'Payment History'
                    : (reportTitles[activeTab] || 'LabNexa Report');

            csvRows.push([tableHeading]);

            const headings = Array.from(
                table.querySelectorAll('thead th')
            ).map(function (cell) {
                return cell.innerText.trim();
            });

            csvRows.push(headings);

            table.querySelectorAll('tbody tr').forEach(function (row) {

                if (row.style.display === 'none') {
                    return;
                }

                const cells = Array.from(
                    row.querySelectorAll('td')
                ).map(function (cell) {
                    return cell.innerText.replace(/\s+/g, ' ').trim();
                });

                csvRows.push(cells);

            });

        });

        const hasData = tables.some(function (table) {

            return Array.from(
                table.querySelectorAll('tbody tr')
            ).some(function (row) {
                return row.style.display !== 'none';
            });

        });

        if (!hasData) {
            alert('There are no matching records to export.');
            return;
        }

        const csvContent = csvRows.map(function (row) {

            return row.map(function (value) {

                const safeValue = String(value ?? '')
                    .replace(/"/g, '""');

                return '"' + safeValue + '"';

            }).join(',');

        }).join('\r\n');

        const blob = new Blob(
            ['\uFEFF' + csvContent],
            { type: 'text/csv;charset=utf-8;' }
        );

        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');

        link.href = url;

        let fileName = button.dataset.table
            ? button.dataset.table.replace('ReportTable', '')
            : activeTab;

        link.download =
            'LabNexa_' +
            fileName +
            '_Report_' +
            new Date().toISOString().slice(0, 10) +
            '.csv';

        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);

        URL.revokeObjectURL(url);
    }

    document.querySelectorAll('.export-csv').forEach(function (button) {

        button.addEventListener('click', function () {
            exportCurrentReport(button);
        });

    });

    /* =================================================
       PRINT / SAVE AS PDF
    ================================================= */

    document.querySelectorAll('.print-report').forEach(function (button) {

        button.addEventListener('click', function () {

            if (!applyFilters()) {
                return;
            }

            printTitle.textContent =
                reportTitles[activeTab] || 'My Reports';

            const start = fromDate.value;
            const end = toDate.value;

            if (start || end) {

                printDateRange.textContent =
                    'Selected period: ' +
                    (start || 'Beginning') +
                    ' to ' +
                    (end || 'Present');

            } else {

                printDateRange.textContent =
                    'Date range: All available records';

            }

            const originalTitle = document.title;

            document.title =
                'LabNexa_' +
                activeTab +
                '_Report_' +
                new Date().toISOString().slice(0, 10);

            window.addEventListener('afterprint', function restoreTitle() {

                document.title = originalTitle;

                window.removeEventListener('afterprint', restoreTitle);

            });

            window.print();

        });

    });

    /* =================================================
       INITIAL FILTER
    ================================================= */

    if (
        searchInput.value ||
        equipmentSelect.value ||
        categorySelect.value ||
        statusSelect.value ||
        fromDate.value ||
        toDate.value
    ) {
        applyFilters();
    }

});
</script>

<?php include 'dashboard_footer.php'; ?>