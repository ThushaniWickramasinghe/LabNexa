
<?php
/**
 * LabNexa - Returns & Overdue
 * Displays equipment return records, overdue reservations and fines.
 */

date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['USERID'])) {
    header("Location: login.php");
    exit();
}

require_once '../function.php';
require_once '../system/fine/fine_functions.php';

$db = dbConn();

$userId = (int) $_SESSION['USERID'];

$now = new DateTimeImmutable(
    'now',
    new DateTimeZone('Asia/Colombo')
);

/* =====================================================
   HELPER FUNCTIONS
===================================================== */

function returnsEscape($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function returnsFormatDate($date)
{
    if (empty($date)) {
        return 'Not available';
    }

    try {
        return (new DateTime($date))->format('d M Y');
    } catch (Exception $e) {
        return 'Not available';
    }
}

function returnsFormatDateTime($date, $time = null)
{
    if (empty($date)) {
        return 'Not available';
    }

    try {
        $dateTime = trim($date . ' ' . ($time ?? ''));
        return (new DateTime($dateTime))->format('d M Y, h:i A');
    } catch (Exception $e) {
        return 'Not available';
    }
}

function returnsGetDueDateTime($reservation)
{
    $endDate = $reservation['EndDate'] ?? null;
    $returnTime = $reservation['ReturnTime'] ?? null;

    if (empty($endDate)) {
        return null;
    }

    try {
        $time = !empty($returnTime)
            ? $returnTime
            : '23:59:59';

        return new DateTimeImmutable(
            $endDate . ' ' . $time,
            new DateTimeZone('Asia/Colombo')
        );
    } catch (Exception $e) {
        return null;
    }
}

function returnsCalculateOverdueDays($dueDateTime, $comparisonDateTime)
{
    if (!$dueDateTime || !$comparisonDateTime) {
        return 0;
    }

    if ($comparisonDateTime <= $dueDateTime) {
        return 0;
    }

    $seconds = $comparisonDateTime->getTimestamp()
        - $dueDateTime->getTimestamp();

    return (int) ceil($seconds / 86400);
}

function returnsCalculateDaysTaken($startDate, $endDate)
{
    if (empty($startDate) || empty($endDate)) {
        return 0;
    }

    try {
        $start = new DateTime($startDate);
        $end = new DateTime($endDate);

        return max(
            1,
            (int)$start->diff($end)->days + 1
        );
    } catch (Exception $e) {
        return 0;
    }
}

function returnsGetImagePath($image)
{
    $placeholder = '../system/assets/images/default-equipment.png';

    if (empty($image)) {
        return $placeholder;
    }

    $image = trim(str_replace('\\', '/', (string)$image));

    // Keep externally hosted images and site-root paths unchanged.
    if (
        filter_var($image, FILTER_VALIDATE_URL) ||
        strpos($image, '/') === 0
    ) {
        return $image;
    }

    // Equipment images are stored in system/uploads/equipment.
    // The database may contain only the filename or a relative path.
    $fileName = basename($image);

    if ($fileName === '' || $fileName === '.' || $fileName === '..') {
        return $placeholder;
    }

    $imagePath = '../system/uploads/equipment/' . rawurlencode($fileName);

    // Check the expected file location before returning its browser path.
    $physicalPath = __DIR__ . '/../system/uploads/equipment/' . $fileName;

    if (is_file($physicalPath)) {
        return $imagePath;
    }

    // Preserve a valid existing relative path as a fallback.
    $relativePhysicalPath = __DIR__ . '/' . ltrim($image, './');

    if (is_file($relativePhysicalPath)) {
        return ltrim($image, './');
    }

    return $imagePath;
}

function returnsGetStatusClass($status)
{
    switch (strtolower(trim((string)$status))) {
        case 'approved':
            return 'status-approved';

        case 'handed over':
            return 'status-handed-over';

        case 'overdue':
            return 'status-overdue';

        case 'returned':
            return 'status-returned';

        case 'rejected':
            return 'status-rejected';

        default:
            return 'status-pending';
    }
}

/* =====================================================
   GET ADMIN-CONTROLLED DAILY FINE RATE
===================================================== */

$dailyFineRate = (float)getLabNexaDailyFineRate($db);

/* =====================================================
   GET USER RESERVATIONS
===================================================== */

$reservations = [];

$sql = "
    SELECT
        r.ReservationId,
        r.UserId,
        r.EquipmentId,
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

        e.EquipmentName,
        e.EquipmentImage,
        e.SerialNumber,
        e.Category,

        COALESCE(f.TotalFee, 0) AS TotalFee,
        COALESCE(f.PaidAmount, 0) AS PaidAmount,
        COALESCE(f.OutstandingAmount, 0) AS OutstandingAmount,
        COALESCE(f.OverdueDays, 0) AS FineOverdueDays,

        lf.LateFeeId,
        lf.DailyRate AS SavedDailyRate,
        lf.OverdueDays AS SavedOverdueDays,
        lf.TotalFee AS SavedTotalFee

    FROM reservations r

    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId

    LEFT JOIN (
        SELECT
            ReservationId,
            SUM(TotalFee) AS TotalFee,
            SUM(PaidAmount) AS PaidAmount,
            SUM(GREATEST(TotalFee - PaidAmount, 0))
                AS OutstandingAmount,
            MAX(OverdueDays) AS OverdueDays
        FROM late_fees
        GROUP BY ReservationId
    ) f
        ON r.ReservationId = f.ReservationId

    LEFT JOIN late_fees lf
        ON lf.LateFeeId = (
            SELECT MAX(lf2.LateFeeId)
            FROM late_fees lf2
            WHERE lf2.ReservationId = r.ReservationId
        )

    WHERE r.UserId = ?

      AND (
            r.Status IN (
                'Approved',
                'Handed Over',
                'Overdue',
                'Returned'
            )
            OR r.ActualReturnDate IS NOT NULL
      )

    ORDER BY
        r.StartDate DESC,
        r.ReservationId DESC
";

$stmt = $db->prepare($sql);

if (!$stmt) {
    die('Unable to load return records.');
}

$stmt->bind_param('i', $userId);
$stmt->execute();

$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $reservations[] = $row;
}

$stmt->close();

/* =====================================================
   SYNCHRONIZE OVERDUE FINES

   - No fine before actual equipment handover.
   - Uncollected reservations are not overdue.
   - Returned reservations use ActualReturnDate.
   - Active reservations use the current date/time.
   - Existing fines retain their saved daily rate.
===================================================== */

if ($dailyFineRate > 0) {

    foreach ($reservations as $reservation) {

        $reservationId = (int)$reservation['ReservationId'];

        $handoverDate = $reservation['ActualHandoverDate'] ?? null;

        if (empty($handoverDate)) {
            continue;
        }

        $dueDateTime = returnsGetDueDateTime($reservation);

        if (!$dueDateTime) {
            continue;
        }

        $actualReturnDate = $reservation['ActualReturnDate'] ?? null;

        if (!empty($actualReturnDate)) {

            try {
                $comparisonDateTime = new DateTimeImmutable(
                    $actualReturnDate,
                    new DateTimeZone('Asia/Colombo')
                );
            } catch (Exception $e) {
                continue;
            }

        } else {

            $comparisonDateTime = $now;
        }

        $overdueDays = returnsCalculateOverdueDays(
            $dueDateTime,
            $comparisonDateTime
        );

        if ($overdueDays <= 0) {
            continue;
        }

        $lateFeeId = (int)($reservation['LateFeeId'] ?? 0);

        /* ---------------------------------------------
           UPDATE EXISTING FINE
        --------------------------------------------- */

        if ($lateFeeId > 0) {

            $savedDailyRate = (float)(
                $reservation['SavedDailyRate'] ?? 0
            );

            $savedOverdueDays = (int)(
                $reservation['SavedOverdueDays'] ?? 0
            );

            $paidAmount = (float)(
                $reservation['PaidAmount'] ?? 0
            );

            if ($savedDailyRate <= 0) {
                continue;
            }

            if ($overdueDays !== $savedOverdueDays) {

                $newTotalFee = $overdueDays * $savedDailyRate;

                $newTotalFee = max(
                    $newTotalFee,
                    $paidAmount
                );

                if ($newTotalFee <= $paidAmount) {
                    $feeStatus = 'Paid';
                } elseif ($paidAmount > 0) {
                    $feeStatus = 'Partial';
                } else {
                    $feeStatus = 'Unpaid';
                }

                $updateSql = "
                    UPDATE late_fees
                    SET
                        OverdueDays = ?,
                        TotalFee = ?,
                        FeeStatus = ?,
                        CalculatedAt = NOW()
                    WHERE LateFeeId = ?
                ";

                $updateStmt = $db->prepare($updateSql);

                if ($updateStmt) {
                    $updateStmt->bind_param(
                        'idsi',
                        $overdueDays,
                        $newTotalFee,
                        $feeStatus,
                        $lateFeeId
                    );

                    $updateStmt->execute();
                    $updateStmt->close();
                }
            }

        } else {

            /* -----------------------------------------
               CREATE NEW FINE
            ----------------------------------------- */

            $totalFee = $overdueDays * $dailyFineRate;

            $paidAmount = 0;
            $feeStatus = 'Unpaid';

            $insertSql = "
                INSERT INTO late_fees (
                    ReservationId,
                    OverdueDays,
                    DailyRate,
                    TotalFee,
                    PaidAmount,
                    FeeStatus,
                    CalculatedAt
                )
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ";

            $insertStmt = $db->prepare($insertSql);

            if ($insertStmt) {
                $insertStmt->bind_param(
                    'iiddds',
                    $reservationId,
                    $overdueDays,
                    $dailyFineRate,
                    $totalFee,
                    $paidAmount,
                    $feeStatus
                );

                $insertStmt->execute();
                $insertStmt->close();
            }
        }
    }
}

/* =====================================================
   RELOAD FINE TOTALS AFTER SYNCHRONIZATION
===================================================== */

foreach ($reservations as &$reservation) {

    $reservationId = (int)$reservation['ReservationId'];

    $fineSql = "
        SELECT
            COALESCE(SUM(TotalFee), 0) AS TotalFee,
            COALESCE(SUM(PaidAmount), 0) AS PaidAmount,
            COALESCE(
                SUM(GREATEST(TotalFee - PaidAmount, 0)),
                0
            ) AS OutstandingAmount,
            COALESCE(MAX(OverdueDays), 0) AS OverdueDays
        FROM late_fees
        WHERE ReservationId = ?
    ";

    $fineStmt = $db->prepare($fineSql);

    if ($fineStmt) {

        $fineStmt->bind_param('i', $reservationId);
        $fineStmt->execute();

        $fineResult = $fineStmt->get_result();
        $fineData = $fineResult->fetch_assoc();

        $reservation['TotalFee'] =
            (float)($fineData['TotalFee'] ?? 0);

        $reservation['PaidAmount'] =
            (float)($fineData['PaidAmount'] ?? 0);

        $reservation['OutstandingAmount'] =
            (float)($fineData['OutstandingAmount'] ?? 0);

        $reservation['FineOverdueDays'] =
            (int)($fineData['OverdueDays'] ?? 0);

        $fineStmt->close();
    }
}

unset($reservation);

/* =====================================================
   PREPARE STATISTICS
===================================================== */

$totalReservations = count($reservations);

$totalOverdue = 0;
$totalReturned = 0;
$totalActive = 0;
$totalOutstanding = 0;
$totalPaid = 0;

foreach ($reservations as $reservation) {

    $status = strtolower(trim($reservation['Status'] ?? ''));

    $actualReturnDate = $reservation['ActualReturnDate'] ?? null;

    if (!empty($actualReturnDate) || $status === 'returned') {

        $totalReturned++;

    } else {

        $dueDateTime = returnsGetDueDateTime($reservation);

        if (
            !empty($reservation['ActualHandoverDate']) &&
            $dueDateTime &&
            $now > $dueDateTime
        ) {
            $totalOverdue++;
        } else {
            $totalActive++;
        }
    }

    $totalOutstanding += (float)(
        $reservation['OutstandingAmount'] ?? 0
    );

    $totalPaid += (float)(
        $reservation['PaidAmount'] ?? 0
    );
}

/* =====================================================
   DISPLAY PAGE
===================================================== */

include 'dashboard_header.php';
include 'dashboard_sidebar.php';

?>

<style>
/* =====================================================
   RETURNS PAGE
===================================================== */

.returns-page {
    padding: 5px;
}

.schedule-banner {
    background: linear-gradient(120deg, #102b50 0%, #174b7d 100%);
    border-radius: 14px;
    padding: 27px 30px;
    margin-top: 0;
    margin-bottom: 25px;
    color: #ffffff;
    box-shadow: 0 5px 16px rgba(16, 43, 80, 0.13);
}

.schedule-banner .banner-content {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.schedule-banner .banner-title-area {
    display: flex;
    align-items: center;
    gap: 17px;
    min-width: 0;
}

.schedule-banner .banner-icon {
    width: 58px;
    height: 58px;
    min-width: 58px;
    flex: 0 0 58px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(255, 255, 255, 0.16);
    border: 1px solid rgba(255, 255, 255, 0.30);
    border-radius: 14px;
    color: #ffffff;
    font-size: 25px;
    line-height: 1;
}

.schedule-banner .banner-icon i {
    display: inline-block;
    color: #ffffff !important;
    font-size: 25px;
    line-height: 1;
    font-weight: normal;
    font-style: normal;
    visibility: visible !important;
    opacity: 1 !important;
}

.schedule-banner .banner-text {
    min-width: 0;
}

.schedule-banner .banner-text h2 {
    color: #ffffff;
    font-size: 23px;
    font-weight: 700;
    margin: 0 0 5px;
}

.schedule-banner .banner-text p {
    color: rgba(255, 255, 255, 0.82);
    font-size: 13px;
    margin: 0;
}

.schedule-banner .banner-actions {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-shrink: 0;
}

.schedule-banner .banner-action-btn {
    min-height: 42px;
    padding: 10px 16px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border: 1px solid rgba(255, 255, 255, 0.35);
    border-radius: 8px;
    color: #ffffff;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: background 0.2s ease;
    white-space: nowrap;
}

.schedule-banner .banner-action-btn:hover {
    color: #ffffff;
    background: rgba(255, 255, 255, 0.14);
}

.schedule-banner .banner-back-btn {
    background: rgba(255, 255, 255, 0.08);
}

.schedule-banner .banner-home-btn {
    background: rgba(255, 255, 255, 0.16);
}

.returns-heading {
    margin-bottom: 25px;
}

.returns-heading h2 {
    font-size: 25px;
    font-weight: 700;
    color: #142b4a;
    margin-bottom: 6px;
}

.returns-heading p {
    color: #6c757d;
    margin-bottom: 0;
    font-size: 14px;
}

/* Statistics */

.return-stat-card {
    background: #ffffff;
    border: 1px solid #e8edf3;
    border-radius: 12px;
    padding: 20px;
    height: 100%;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.04);
}

.return-stat-card h6 {
    color: #6c757d;
    font-size: 13px;
    margin-bottom: 10px;
}

.return-stat-card h3 {
    color: #142b4a;
    font-size: 25px;
    font-weight: 700;
    margin: 0;
}

.return-stat-icon {
    width: 43px;
    height: 43px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
}

/* Return cards */

.return-card {
    background: #ffffff;
    border: 1px solid #e8edf3;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 18px;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.04);
    overflow: hidden;

    /* Prevent continuous shaking or movement */
    animation: none !important;
    transform: none !important;
    transition: none !important;
}

.return-card:hover {
    animation: none !important;
    transform: none !important;
    transition: none !important;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.04);
}

.return-card-content {
    display: flex;
    align-items: flex-start;
    gap: 20px;
}

.return-equipment-image {
    width: 115px;
    height: 115px;
    object-fit: contain;
    background: #f8fafc;
    border: 1px solid #edf0f4;
    border-radius: 10px;
    padding: 8px;
    flex-shrink: 0;

    animation: none !important;
    transform: none !important;
    transition: none !important;
}

.return-equipment-details {
    flex: 1;
    min-width: 0;
}

.return-equipment-details h5 {
    font-size: 17px;
    font-weight: 700;
    color: #142b4a;
    margin-bottom: 7px;
}

.return-equipment-details p {
    color: #6c757d;
    font-size: 13px;
    margin-bottom: 5px;
}

.return-details-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-top: 17px;
}

.return-detail-item {
    background: #f8fafc;
    padding: 11px 13px;
    border-radius: 8px;
}

.return-detail-item small {
    display: block;
    font-size: 11px;
    color: #778394;
    margin-bottom: 4px;
}

.return-detail-item strong {
    color: #253b57;
    font-size: 13px;
}

/* Status badges */

.return-status {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.status-approved {
    background: #e5f1ff;
    color: #1769aa;
}

.status-handed-over {
    background: #e6f7ee;
    color: #16834a;
}

.status-overdue {
    background: #ffe8e8;
    color: #c62828;
}

.status-returned {
    background: #e8f5e9;
    color: #2e7d32;
}

.status-rejected {
    background: #fce8e8;
    color: #b42318;
}

.status-pending {
    background: #fff4db;
    color: #946200;
}

/* Fine information */

.return-fine-section {
    margin-top: 18px;
    padding: 15px;
    background: #f8fafc;
    border: 1px solid #edf0f4;
    border-radius: 9px;
}

.return-fine-section h6 {
    font-size: 14px;
    font-weight: 700;
    color: #142b4a;
    margin-bottom: 12px;
}

.return-fine-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}

.return-fine-item small {
    display: block;
    color: #778394;
    font-size: 11px;
    margin-bottom: 4px;
}

.return-fine-item strong {
    color: #253b57;
    font-size: 14px;
}

.return-fine-item.outstanding strong {
    color: #c62828;
}

/* Card footer */

.return-card-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 18px;
    padding-top: 15px;
    border-top: 1px solid #edf0f4;
}

.return-card-footer small {
    color: #778394;
    font-size: 12px;
}

.return-view-btn {
    background: #173b68;
    color: #ffffff;
    border: none;
    border-radius: 7px;
    padding: 8px 15px;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
}

.return-view-btn:hover {
    background: #24558e;
    color: #ffffff;
}


/* Search and filter */

.return-filter-panel {
    background: #ffffff;
    border: 1px solid #e8edf3;
    border-radius: 12px;
    padding: 16px;
    margin-bottom: 18px;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.035);
}

.return-filter-panel .form-control,
.return-filter-panel .form-select {
    min-height: 42px;
    border-color: #dce4ed;
    border-radius: 8px;
    font-size: 13px;
}

.return-filter-panel .form-control:focus,
.return-filter-panel .form-select:focus {
    border-color: #4779ad;
    box-shadow: 0 0 0 0.18rem rgba(23, 75, 125, 0.12);
}

.return-filter-label {
    display: block;
    color: #52647a;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 6px;
}

.return-filter-reset {
    min-height: 42px;
    border: 1px solid #dce4ed;
    border-radius: 8px;
    background: #f8fafc;
    color: #294765;
    font-size: 13px;
    font-weight: 600;
    padding: 8px 14px;
}

.return-filter-reset:hover {
    background: #edf3f9;
}

.return-filter-count {
    color: #6c757d;
    font-size: 12px;
    margin-top: 10px;
}

.return-no-filter-results {
    display: none;
    background: #ffffff;
    border: 1px dashed #cbd5e1;
    border-radius: 12px;
    padding: 35px 20px;
    text-align: center;
    color: #718096;
    margin-bottom: 18px;
}

.return-no-filter-results i {
    font-size: 30px;
    display: block;
    margin-bottom: 10px;
    color: #9aa8b8;
}

/* Empty state */

.return-empty-state {
    background: #ffffff;
    border: 1px solid #e8edf3;
    border-radius: 12px;
    padding: 50px 20px;
    text-align: center;
}

.return-empty-state i {
    font-size: 42px;
    color: #9aa8b8;
    margin-bottom: 15px;
}

.return-empty-state h5 {
    color: #253b57;
    font-weight: 700;
}

.return-empty-state p {
    color: #778394;
    font-size: 13px;
}

/* Responsive */

@media (max-width: 767px) {

    .returns-page {
        padding: 15px;
    }

    .schedule-banner {
        padding: 23px 21px;
    }

    .schedule-banner .banner-title-area {
        align-items: flex-start;
    }

    .schedule-banner .banner-icon {
        width: 48px;
        height: 48px;
        min-width: 48px;
        flex-basis: 48px;
        font-size: 22px;
    }

    .schedule-banner .banner-icon i {
        font-size: 22px;
    }

    .schedule-banner .banner-content {
        align-items: flex-start;
        flex-direction: column;
    }

    .schedule-banner .banner-text h2 {
        font-size: 20px;
    }

    .schedule-banner .banner-actions {
        width: 100%;
    }

    .schedule-banner .banner-action-btn {
        flex: 1;
    }

    .return-card-content {
        flex-direction: column;
    }

    .return-equipment-image {
        width: 90px;
        height: 90px;
    }

    .return-details-grid {
        grid-template-columns: 1fr;
    }

    .return-fine-grid {
        grid-template-columns: 1fr;
    }

    .return-card-footer {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>

<div class="returns-page">

    <!-- PAGE BANNER -->

    <div class="schedule-banner">
        <div class="banner-content">

            <div class="banner-title-area">
                <div class="banner-icon">
                    <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                </div>

                <div class="banner-text">
                    <h2>Returns & Overdue</h2>
                    <p>
                        View your equipment return records, overdue reservations
                        and outstanding fines.
                    </p>
                </div>
            </div>

            <div class="banner-actions">
                <button
                    type="button"
                    class="banner-action-btn banner-back-btn"
                    onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href='user_dashboard.php'; }"
                >
                    <i class="bi bi-arrow-left"></i>
                    Back
                </button>

                <a
                    href="user_dashboard.php"
                    class="banner-action-btn banner-home-btn"
                >
                    <i class="bi bi-house-door-fill"></i>
                    Home
                </a>
            </div>

        </div>
    </div>

    <!-- STATISTICS -->

    <div class="row g-3 mb-4">

        <div class="col-xl-3 col-md-6">
            <div class="return-stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6>Total Reservations</h6>
                        <h3><?= $totalReservations ?></h3>
                    </div>

                    <div class="return-stat-icon"
                         style="background:#e5f1ff;color:#1769aa;">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="return-stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6>Active Reservations</h6>
                        <h3><?= $totalActive ?></h3>
                    </div>

                    <div class="return-stat-icon"
                         style="background:#e6f7ee;color:#16834a;">
                        <i class="fas fa-box-open"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="return-stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6>Overdue Equipment</h6>
                        <h3><?= $totalOverdue ?></h3>
                    </div>

                    <div class="return-stat-icon"
                         style="background:#ffe8e8;color:#c62828;">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="return-stat-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h6>Returned Equipment</h6>
                        <h3><?= $totalReturned ?></h3>
                    </div>

                    <div class="return-stat-icon"
                         style="background:#e8f5e9;color:#2e7d32;">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- FINE PAYMENT SUMMARY -->

    <div class="row g-3 mb-4">

        <!-- TOTAL FINE PAID -->
        <div class="col-md-6">
            <a href="fine_paid_summary.php" class="text-decoration-none text-reset d-block">
            <div class="return-stat-card h-100">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                    <div>
                        <h6 class="mb-2">Total Fine Paid</h6>

                        <h3 style="color:#16834a;">
                            Rs. <?= number_format($totalPaid, 2) ?>
                        </h3>
                    </div>

                    <div class="return-stat-icon"
                         style="background:#e6f7ee;color:#16834a;">
                        <i class="fas fa-check-circle"></i>
                    </div>

                </div>
            </div>
            </a>
        </div>

        <!-- TOTAL OUTSTANDING FINE -->
        <div class="col-md-6">
            <a href="fine_outstanding_summary.php" class="text-decoration-none text-reset d-block">
            <div class="return-stat-card h-100">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                    <div>
                        <h6 class="mb-2">Total Outstanding Fine</h6>

                        <h3 style="color:#c62828;">
                            Rs. <?= number_format($totalOutstanding, 2) ?>
                        </h3>
                    </div>

                    <div class="return-stat-icon"
                         style="background:#ffe8e8;color:#c62828;">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>

                </div>
            </div>
            </a>
        </div>

    </div>

    <!-- RETURN RECORDS -->

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">

        <div>
            <h5 class="mb-1" style="color:#142b4a;font-weight:700;">
                Equipment Return Records
            </h5>

            <small class="text-muted">
                Your approved, handed-over, overdue and returned equipment.
            </small>
        </div>

        <span class="text-muted small">
            <?= $totalReservations ?> record(s)
        </span>

    </div>

    <?php if (empty($reservations)): ?>

        <div class="return-empty-state">
            <i class="fas fa-box-open"></i>

            <h5>No Return Records Found</h5>

            <p>
                You do not have any equipment return records at the moment.
            </p>
        </div>

    <?php else: ?>

        <!-- SEARCH AND FILTER -->
        <div class="return-filter-panel">
            <div class="row g-3 align-items-end">
                <div class="col-lg-7 col-md-6">
                    <label for="returnSearch" class="return-filter-label">
                        <i class="fas fa-search me-1"></i> Search Equipment
                    </label>
                    <input
                        type="search"
                        id="returnSearch"
                        class="form-control"
                        placeholder="Search by equipment name, serial number, category or reservation ID..."
                        autocomplete="off"
                    >
                </div>

                <div class="col-lg-3 col-md-4">
                    <label for="returnStatusFilter" class="return-filter-label">
                        <i class="fas fa-filter me-1"></i> Filter by Status
                    </label>
                    <select id="returnStatusFilter" class="form-select">
                        <option value="all">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="overdue">Overdue</option>
                        <option value="returned">Returned</option>
                    </select>
                </div>

                <div class="col-lg-2 col-md-2">
                    <button type="button" id="resetReturnFilters" class="return-filter-reset w-100">
                        <i class="fas fa-undo me-1"></i> Reset
                    </button>
                </div>
            </div>

            <div class="return-filter-count" id="returnFilterCount" aria-live="polite">
                Showing <?= $totalReservations ?> of <?= $totalReservations ?> record(s)
            </div>
        </div>

        <div class="return-no-filter-results" id="returnNoFilterResults">
            <i class="fas fa-search"></i>
            <strong>No matching records found</strong>
            <div class="small mt-1">Try changing your search text or status filter.</div>
        </div>

        <?php foreach ($reservations as $reservation): ?>

            <?php

            $reservationId = (int)$reservation['ReservationId'];

            $status = $reservation['Status'] ?? 'Pending';

            $actualReturnDate = $reservation['ActualReturnDate'] ?? null;

            $dueDateTime = returnsGetDueDateTime($reservation);

            $isReturned = (
                !empty($actualReturnDate) ||
                strtolower($status) === 'returned'
            );

            $isOverdue = false;
            $currentOverdueDays = 0;

            if (
                !$isReturned &&
                !empty($reservation['ActualHandoverDate']) &&
                $dueDateTime &&
                $now > $dueDateTime
            ) {
                $isOverdue = true;

                $currentOverdueDays = returnsCalculateOverdueDays(
                    $dueDateTime,
                    $now
                );
            }

            if ($isReturned && $dueDateTime) {

                try {
                    $returnedAt = new DateTimeImmutable(
                        $actualReturnDate,
                        new DateTimeZone('Asia/Colombo')
                    );

                    $currentOverdueDays = returnsCalculateOverdueDays(
                        $dueDateTime,
                        $returnedAt
                    );

                    $isOverdue = $currentOverdueDays > 0;

                } catch (Exception $e) {
                    $currentOverdueDays = 0;
                }
            }

            $displayStatus = $status;

            if ($isReturned) {
                $displayStatus = 'Returned';
            } elseif ($isOverdue) {
                $displayStatus = 'Overdue';
            }

            $filterStatus = $isReturned
                ? 'returned'
                : ($isOverdue ? 'overdue' : 'active');

            $totalFee = (float)($reservation['TotalFee'] ?? 0);

            $paidAmount = (float)($reservation['PaidAmount'] ?? 0);

            $outstandingAmount = (float)(
                $reservation['OutstandingAmount'] ?? 0
            );

            $imagePath = returnsGetImagePath(
                $reservation['EquipmentImage'] ?? ''
            );

            ?>

            <div
                class="return-card"
                data-search="<?= returnsEscape(
                    ($reservation['EquipmentName'] ?? '') . ' ' .
                    ($reservation['SerialNumber'] ?? '') . ' ' .
                    ($reservation['Category'] ?? '') . ' ' .
                    $reservationId
                ) ?>"
                data-status="<?= returnsEscape($filterStatus) ?>"
            >

                <div class="return-card-content">

                    <!-- EQUIPMENT IMAGE -->

                    <img
                        src="<?= returnsEscape($imagePath) ?>"
                        alt="<?= returnsEscape($reservation['EquipmentName'] ?? 'Equipment') ?>"
                        class="return-equipment-image"
                        onerror="this.onerror=null; this.src='../system/assets/images/default-equipment.png';"
                    >

                    <!-- EQUIPMENT DETAILS -->

                    <div class="return-equipment-details">

                        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">

                            <div>
                                <h5>
                                    <?= returnsEscape(
                                        $reservation['EquipmentName'] ?? 'Unknown Equipment'
                                    ) ?>
                                </h5>

                                <p>
                                    <i class="fas fa-barcode me-1"></i>
                                    Serial Number:
                                    <?= returnsEscape(
                                        $reservation['SerialNumber'] ?? 'Not available'
                                    ) ?>
                                </p>

                                <p>
                                    <i class="fas fa-layer-group me-1"></i>
                                    Category:
                                    <?= returnsEscape(
                                        $reservation['Category'] ?? 'Not available'
                                    ) ?>
                                </p>
                            </div>

                            <span class="return-status <?= returnsGetStatusClass($displayStatus) ?>">
                                <?= returnsEscape($displayStatus) ?>
                            </span>

                        </div>

                        <!-- RESERVATION DETAILS -->

                        <div class="return-details-grid">

                            <div class="return-detail-item">
                                <small>Pickup Date & Time</small>

                                <strong>
                                    <?= returnsEscape(
                                        returnsFormatDateTime(
                                            $reservation['StartDate'] ?? '',
                                            $reservation['PickupTime'] ?? ''
                                        )
                                    ) ?>
                                </strong>
                            </div>

                            <div class="return-detail-item">
                                <small>Approved Return Date & Time</small>

                                <strong>
                                    <?= returnsEscape(
                                        returnsFormatDateTime(
                                            $reservation['EndDate'] ?? '',
                                            $reservation['ReturnTime'] ?? ''
                                        )
                                    ) ?>
                                </strong>
                            </div>

                            <div class="return-detail-item">
                                <small>Actual Handover Date</small>

                                <strong>
                                    <?= returnsEscape(
                                        returnsFormatDate(
                                            $reservation['ActualHandoverDate'] ?? ''
                                        )
                                    ) ?>
                                </strong>
                            </div>

                            <div class="return-detail-item">
                                <small>Actual Return Date</small>

                                <strong>
                                    <?= !empty($actualReturnDate)
                                        ? returnsEscape(
                                            returnsFormatDate($actualReturnDate)
                                        )
                                        : 'Not yet returned' ?>
                                </strong>
                            </div>

                        </div>

                        <!-- OVERDUE INFORMATION -->

                        <?php if ($isOverdue): ?>

                            <div class="alert alert-danger mt-3 mb-0 py-2">
                                <i class="fas fa-exclamation-circle me-2"></i>

                                <strong>
                                    <?= $currentOverdueDays ?>
                                    overdue day(s).
                                </strong>

                                Please return the equipment as soon as possible.
                            </div>

                        <?php elseif (!$isReturned && !empty($reservation['ActualHandoverDate'])): ?>

                            <div class="alert alert-success mt-3 mb-0 py-2">
                                <i class="fas fa-check-circle me-2"></i>

                                Equipment is currently within the approved
                                return period.
                            </div>

                        <?php endif; ?>

                        <!-- FINE INFORMATION -->

                        <?php if ($totalFee > 0 || $outstandingAmount > 0): ?>

                            <div class="return-fine-section">

                                <h6>
                                    <i class="fas fa-money-bill-wave me-2"></i>
                                    Fine Information
                                </h6>

                                <div class="return-fine-grid">

                                    <div class="return-fine-item">
                                        <small>Total Fine</small>

                                        <strong>
                                            Rs. <?= number_format($totalFee, 2) ?>
                                        </strong>
                                    </div>

                                    <div class="return-fine-item">
                                        <small>Amount Paid</small>

                                        <strong>
                                            Rs. <?= number_format($paidAmount, 2) ?>
                                        </strong>
                                    </div>

                                    <div class="return-fine-item outstanding">
                                        <small>Outstanding Amount</small>

                                        <strong>
                                            Rs. <?= number_format($outstandingAmount, 2) ?>
                                        </strong>
                                    </div>

                                </div>

                            </div>

                        <?php endif; ?>

                        <!-- CARD FOOTER -->

                        <div class="return-card-footer">

                            <small>
                                Reservation ID:
                                #<?= $reservationId ?>
                            </small>

                            <a
                                href="view_reservation.php?id=<?= $reservationId ?>"
                                class="return-view-btn"
                            >
                                <i class="fas fa-eye me-1"></i>
                                View Details
                            </a>

                        </div>

                    </div>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('returnSearch');
    const statusFilter = document.getElementById('returnStatusFilter');
    const resetButton = document.getElementById('resetReturnFilters');
    const resultCount = document.getElementById('returnFilterCount');
    const noResults = document.getElementById('returnNoFilterResults');
    const cards = Array.from(document.querySelectorAll('.return-card'));
    const totalCards = cards.length;

    if (!searchInput || !statusFilter || !resetButton) {
        return;
    }

    function applyReturnFilters() {
        const searchTerm = searchInput.value.trim().toLowerCase();
        const selectedStatus = statusFilter.value;
        let visibleCount = 0;

        cards.forEach(function (card) {
            const searchableText = (card.dataset.search || '').toLowerCase();
            const cardStatus = (card.dataset.status || '').toLowerCase();

            const matchesSearch = searchableText.includes(searchTerm);
            const matchesStatus =
                selectedStatus === 'all' || cardStatus === selectedStatus;

            const shouldShow = matchesSearch && matchesStatus;

            card.style.display = shouldShow ? '' : 'none';

            if (shouldShow) {
                visibleCount++;
            }
        });

        if (resultCount) {
            resultCount.textContent =
                'Showing ' + visibleCount + ' of ' + totalCards + ' record(s)';
        }

        if (noResults) {
            noResults.style.display =
                visibleCount === 0 ? 'block' : 'none';
        }
    }

    searchInput.addEventListener('input', applyReturnFilters);
    statusFilter.addEventListener('change', applyReturnFilters);

    resetButton.addEventListener('click', function () {
        searchInput.value = '';
        statusFilter.value = 'all';
        applyReturnFilters();
        searchInput.focus();
    });

    applyReturnFilters();
});
</script>

<?php
include 'dashboard_footer.php';
?>
