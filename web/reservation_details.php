
<?php
date_default_timezone_set('Asia/Colombo');

include 'dashboard_header.php';
include 'dashboard_sidebar.php';

$db = dbConn();

$reservationId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$userId = (int)$_SESSION['USERID'];

$reservation = null;
$errorMessage = '';

/* =====================================================
   GET RESERVATION DETAILS
===================================================== */

if (!$reservationId || $reservationId <= 0) {

    $errorMessage = 'Invalid reservation reference.';

} else {

    $stmt = $db->prepare("
        SELECT
            r.ReservationId,
            r.UserId,
            r.EquipmentId,
            r.StartDate,
            r.PickupTime,
            r.EndDate,
            r.ReturnTime,
            r.ActualHandoverDate,
            r.ActualReturnDate,
            r.Purpose,
            r.Status,
            r.RequestedAt,
            r.ApprovedAt,

            e.EquipmentName,
            e.SerialNumber,
            e.Category,
            e.Description,
            e.EquipmentImage,

            COALESCE((
                SELECT SUM(lf.OverdueDays)
                FROM late_fees lf
                WHERE lf.ReservationId = r.ReservationId
            ), 0) AS RecordedOverdueDays,

            COALESCE((
                SELECT SUM(lf.TotalFee)
                FROM late_fees lf
                WHERE lf.ReservationId = r.ReservationId
            ), 0) AS TotalLateFee,

            COALESCE((
                SELECT SUM(lf.PaidAmount)
                FROM late_fees lf
                WHERE lf.ReservationId = r.ReservationId
            ), 0) AS PaidLateFee,

            COALESCE((
                SELECT SUM(
                    CASE
                        WHEN lf.FeeStatus IN ('Unpaid', 'Partially Paid')
                        THEN GREATEST(lf.TotalFee - lf.PaidAmount, 0)
                        ELSE 0
                    END
                )
                FROM late_fees lf
                WHERE lf.ReservationId = r.ReservationId
            ), 0) AS OutstandingLateFee

        FROM reservations r

        INNER JOIN equipment e
            ON r.EquipmentId = e.EquipmentId

        WHERE r.ReservationId = ?
          AND r.UserId = ?

        LIMIT 1
    ");

    if ($stmt) {

        $stmt->bind_param("ii", $reservationId, $userId);
        $stmt->execute();

        $result = $stmt->get_result();
        $reservation = $result->fetch_assoc();

        $stmt->close();

        if (!$reservation) {
            $errorMessage = 'Reservation not found or you do not have permission to view it.';
        }

    } else {

        $errorMessage = 'Unable to retrieve reservation details.';
    }
}

/* =====================================================
   FORMATTING FUNCTIONS
===================================================== */

function reservationDetailsEscape($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function reservationDetailsDate($date)
{
    if (empty($date)) {
        return 'Not available';
    }

    return date('d M Y', strtotime($date));
}

function reservationDetailsTime($time)
{
    if (empty($time)) {
        return 'Not available';
    }

    return date('h:i A', strtotime($time));
}

function reservationDetailsDateTime($dateTime)
{
    if (
        empty($dateTime) ||
        $dateTime === '0000-00-00 00:00:00'
    ) {
        return 'Not recorded yet';
    }

    return date('d M Y, h:i A', strtotime($dateTime));
}

/* =====================================================
   RESOLVE EQUIPMENT IMAGE PATH
===================================================== */

$defaultEquipmentImage = 'assets/images/default-equipment.png';
$equipmentImage = $defaultEquipmentImage;

if ($reservation) {

    $storedImage = trim((string)($reservation['EquipmentImage'] ?? ''));

    if ($storedImage !== '') {

        if (filter_var($storedImage, FILTER_VALIDATE_URL)) {

            $equipmentImage = $storedImage;

        } else {

            $normalizedImage = str_replace('\\', '/', $storedImage);
            $imageFileName = basename($normalizedImage);

            $possibleImages = [

                [
                    'file' => __DIR__ . '/../system/uploads/equipment/' . $imageFileName,
                    'url'  => '../system/uploads/equipment/' . rawurlencode($imageFileName)
                ],

                [
                    'file' => __DIR__ . '/assets/equipment_images/' . $imageFileName,
                    'url'  => 'assets/equipment_images/' . rawurlencode($imageFileName)
                ],

                [
                    'file' => __DIR__ . '/' . ltrim($normalizedImage, '/'),
                    'url'  => ltrim($normalizedImage, '/')
                ]
            ];

            foreach ($possibleImages as $image) {

                if (is_file($image['file'])) {

                    $equipmentImage = $image['url'];
                    break;
                }
            }
        }
    }
}

/* =====================================================
   CALCULATE DAYS TAKEN
===================================================== */

function reservationDetailsDaysTaken($handoverDate, $returnDate = null)
{
    if (empty($handoverDate)) {
        return null;
    }

    try {

        $timezone = new DateTimeZone('Asia/Colombo');

        $start = new DateTime(
            substr($handoverDate, 0, 10),
            $timezone
        );

        $endValue = !empty($returnDate)
            ? $returnDate
            : date('Y-m-d');

        $end = new DateTime(
            substr($endValue, 0, 10),
            $timezone
        );

        if ($end < $start) {
            return 0;
        }

        return (int)$start->diff($end)->days + 1;

    } catch (Throwable $e) {

        return null;
    }
}

/* =====================================================
   CALCULATE OVERDUE DAYS
===================================================== */

function reservationDetailsOverdueDays(
    $endDate,
    $returnTime,
    $comparisonDateTime = null
) {
    if (empty($endDate)) {
        return 0;
    }

    try {

        $timezone = new DateTimeZone('Asia/Colombo');

        $time = !empty($returnTime)
            ? $returnTime
            : '23:59:59';

        $dueDateTime = new DateTime(
            $endDate . ' ' . $time,
            $timezone
        );

        $comparison = !empty($comparisonDateTime)
            ? new DateTime($comparisonDateTime, $timezone)
            : new DateTime('now', $timezone);

        if ($comparison <= $dueDateTime) {
            return 0;
        }

        $secondsLate = $comparison->getTimestamp()
            - $dueDateTime->getTimestamp();

        return (int)ceil($secondsLate / 86400);

    } catch (Throwable $e) {

        return 0;
    }
}

/* =====================================================
   CALCULATE RESERVATION INFORMATION
===================================================== */

$daysTaken = null;
$daysLate = 0;
$isCurrentlyOverdue = false;

if ($reservation) {

    $actualHandover = $reservation['ActualHandoverDate'] ?? null;
    $actualReturn = $reservation['ActualReturnDate'] ?? null;

    if (!empty($actualHandover)) {

        $daysTaken = reservationDetailsDaysTaken(
            $actualHandover,
            $actualReturn
        );
    }

    if (!empty($actualReturn)) {

        $daysLate = (int)$reservation['RecordedOverdueDays'];

        if ($daysLate === 0) {

            $daysLate = reservationDetailsOverdueDays(
                $reservation['EndDate'],
                $reservation['ReturnTime'],
                $actualReturn
            );
        }

    } elseif ($reservation['Status'] === 'Handed Over') {

        $daysLate = reservationDetailsOverdueDays(
            $reservation['EndDate'],
            $reservation['ReturnTime']
        );

        $isCurrentlyOverdue = ($daysLate > 0);
    }
}

/* =====================================================
   STATUS DISPLAY
===================================================== */

$statusClass = 'pending';
$statusIcon = 'fa-clock';

if ($reservation) {

    switch (strtolower($reservation['Status'])) {

        case 'approved':
            $statusClass = 'approved';
            $statusIcon = 'fa-check-circle';
            break;

        case 'pending':
            $statusClass = 'pending';
            $statusIcon = 'fa-clock';
            break;

        case 'rejected':
            $statusClass = 'rejected';
            $statusIcon = 'fa-times-circle';
            break;

        case 'handed over':
            $statusClass = 'handed';
            $statusIcon = 'fa-box-open';
            break;

        case 'returned':
            $statusClass = 'returned';
            $statusIcon = 'fa-check-double';
            break;

        case 'cancelled':
            $statusClass = 'rejected';
            $statusIcon = 'fa-ban';
            break;
    }
}
?>

<style>

/* =====================================================
   PAGE
===================================================== */

.rdx-page {
    max-width: 1250px;
    margin: auto;
    padding: 5px 0 35px;
    color: #334e68;
}

/* =====================================================
   BACK AND HOME BUTTONS
===================================================== */

.rdx-top-action {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    width: 100%;
    margin: 0 0 14px;
}

.rdx-back,
.rdx-dashboard {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    gap: 9px;
    width: 100%;
    min-width: 0;
    min-height: 44px;
    padding: 10px 12px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    text-align: center;
    text-decoration: none !important;
    white-space: nowrap;
    transition: background .2s ease, transform .2s ease;
    box-sizing: border-box;
}

.rdx-back {
    background: #245f87;
    border: 1px solid #245f87;
    color: #ffffff !important;
}

.rdx-back:hover {
    background: #1c4d6e;
    border-color: #1c4d6e;
    color: #ffffff !important;
    transform: translateY(-1px);
}

.rdx-back-arrow {
    display: inline-block;
    width: 9px;
    height: 9px;
    border-left: 2px solid #ffffff;
    border-bottom: 2px solid #ffffff;
    transform: rotate(45deg);
    flex-shrink: 0;
}

/* HOME BUTTON */

.rdx-dashboard {
    background: #245f87 !important;
    border: 1px solid #245f87 !important;
    color: #ffffff !important;
}

.rdx-dashboard:hover {
    background: #1c4d6e !important;
    border-color: #1c4d6e !important;
    color: #ffffff !important;
    transform: translateY(-1px);
}

/* CSS-DRAWN HOME ICON - NO FONT AWESOME REQUIRED */

.rdx-home-icon {
    position: relative;
    display: inline-block !important;
    width: 17px !important;
    height: 17px !important;
    min-width: 17px !important;
    flex: 0 0 17px !important;
    vertical-align: middle;
}

/* Roof */

.rdx-home-icon::before {
    content: "";
    position: absolute;
    width: 11px;
    height: 11px;
    top: 0;
    left: 3px;
    border-left: 2px solid #ffffff;
    border-top: 2px solid #ffffff;
    transform: rotate(45deg);
    box-sizing: border-box;
}

/* House body */

.rdx-home-icon::after {
    content: "";
    position: absolute;
    width: 12px;
    height: 9px;
    left: 2.5px;
    bottom: 0;
    background: #ffffff;
    border-radius: 1px;
    box-sizing: border-box;
}

/* Door */

.rdx-home-icon span {
    position: absolute;
    z-index: 2;
    width: 3px;
    height: 5px;
    left: 7px;
    bottom: 0;
    background: #245f87;
    border-radius: 1px 1px 0 0;
}

/* =====================================================
   DARK BLUE BANNER
===================================================== */

.rdx-banner {
    background: linear-gradient(120deg, #102b50 0%, #174b7d 100%);
    color: white;
    border-radius: 14px;
    padding: 27px 30px;
    margin-bottom: 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    box-shadow: 0 5px 16px rgba(16,43,80,.13);
}

.rdx-banner-left {
    display: flex;
    align-items: center;
    gap: 17px;
    min-width: 0;
}

.rdx-banner-icon {
    width: 58px;
    height: 58px;
    min-width: 58px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(255,255,255,.16);
    border: 1px solid rgba(255,255,255,.3);
    border-radius: 14px;
    color: #ffffff;
}

.rdx-calendar-symbol {
    width: 27px;
    height: 25px;
    position: relative;
    border: 2px solid #ffffff;
    border-radius: 5px;
    display: block;
}

.rdx-calendar-symbol:before {
    content: '';
    position: absolute;
    left: -2px;
    right: -2px;
    top: 5px;
    height: 2px;
    background: #ffffff;
}

.rdx-calendar-symbol:after {
    content: '';
    position: absolute;
    width: 5px;
    height: 7px;
    left: 5px;
    top: -6px;
    border-left: 2px solid #ffffff;
    border-right: 2px solid #ffffff;
}

.rdx-banner-label {
    color: #b9d9f7;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.5px;
    margin-bottom: 6px;
}

.rdx-banner-title {
    font-size: 25px;
    font-weight: 700;
    color: #fff;
    margin: 0 0 6px;
}

.rdx-banner-subtitle {
    color: #d6e5f4;
    font-size: 13px;
    margin: 0;
    line-height: 1.6;
}

.rdx-banner-right {
    text-align: right;
    flex-shrink: 0;
}

.rdx-banner-reference {
    color: #d6e5f4;
    font-size: 12px;
    margin-top: 9px;
}

.rdx-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 15px;
    border-radius: 30px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.rdx-status.pending {
    color: #956000;
    background: #fff2d5;
}

.rdx-status.approved,
.rdx-status.returned {
    color: #14734a;
    background: #e2f5e9;
}

.rdx-status.rejected {
    color: #bd3c30;
    background: #ffebe8;
}

.rdx-status.handed {
    color: #155c9c;
    background: #e4f1ff;
}

.rdx-status.overdue {
    color: #bd3c30;
    background: #ffebe8;
}

/* =====================================================
   MAIN LAYOUT
===================================================== */

.rdx-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 320px;
    gap: 22px;
    align-items: start;
}

.rdx-main,
.rdx-sidebar {
    min-width: 0;
}

/* =====================================================
   GENERAL CARDS
===================================================== */

.rdx-section,
.rdx-side-panel {
    background: white;
    border: 1px solid #e5ebf2;
    border-radius: 12px;
    margin-bottom: 20px;
    overflow: hidden;
    box-shadow: 0 3px 12px rgba(16,42,67,.035);
}

.rdx-section-heading,
.rdx-side-heading {
    padding: 17px 21px;
    border-bottom: 1px solid #edf1f5;
    display: flex;
    align-items: center;
    gap: 11px;
}

.rdx-section-heading i,
.rdx-side-heading i {
    color: #1769aa;
    font-size: 17px;
}

.rdx-section-heading h5,
.rdx-side-heading h5 {
    color: #17324d;
    font-size: 15px;
    font-weight: 700;
    margin: 0;
}

.rdx-section-content {
    padding: 22px;
}

.rdx-side-content {
    padding: 19px;
}

/* =====================================================
   EQUIPMENT CARD
===================================================== */

.rdx-equipment {
    display: flex;
    align-items: center;
    gap: 23px;
}

.rdx-equipment-img {
    width: 165px;
    height: 145px;
    flex-shrink: 0;
    object-fit: contain;
    padding: 10px;
    border-radius: 11px;
    border: 1px solid #e8edf3;
    background: #f8fafc;
}

.rdx-equipment-name {
    font-size: 20px;
    font-weight: 700;
    color: #17324d;
    margin-bottom: 9px;
}

.rdx-category {
    display: inline-block;
    background: #edf4fc;
    color: #1769aa;
    padding: 6px 11px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 12px;
}

.rdx-equipment-meta {
    color: #647b90;
    font-size: 13px;
    margin-bottom: 7px;
}

.rdx-equipment-description {
    font-size: 14px;
    color: #647b90;
    line-height: 1.7;
    margin-top: 10px;
    overflow-wrap: anywhere;
}

/* =====================================================
   PICKUP AND RETURN SCHEDULE
===================================================== */

.rdx-schedule-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 17px;
}

.rdx-schedule-box {
    padding: 20px;
    background: #f8fafc;
    border: 1px solid #e5ebf2;
    border-radius: 10px;
}

.rdx-schedule-box.pickup {
    border-top: 3px solid #1769aa;
}

.rdx-schedule-box.return {
    border-top: 3px solid #15966b;
}

.rdx-schedule-type {
    font-size: 12px;
    font-weight: 700;
    color: #71869d;
    text-transform: uppercase;
    margin-bottom: 15px;
}

.rdx-schedule-type i {
    margin-right: 7px;
    font-size: 15px;
}

.rdx-schedule-date {
    font-size: 19px;
    color: #17324d;
    font-weight: 700;
    margin-bottom: 8px;
}

.rdx-schedule-time {
    color: #647b90;
    font-size: 14px;
}

.rdx-schedule-time i {
    margin-right: 6px;
    color: #1769aa;
}

/* =====================================================
   ACTUAL HANDOVER / RETURN
===================================================== */

.rdx-actual-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
}

.rdx-actual-item {
    padding: 18px;
    border: 1px solid #e5ebf2;
    border-radius: 10px;
    background: #fff;
}

.rdx-actual-label {
    font-size: 12px;
    font-weight: 700;
    color: #71869d;
    text-transform: uppercase;
    margin-bottom: 10px;
}

.rdx-actual-value {
    font-size: 14px;
    font-weight: 700;
    color: #294766;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.rdx-actual-note {
    color: #8b99a8;
    font-size: 12px;
    margin-top: 7px;
}

/* =====================================================
   PURPOSE
===================================================== */

.rdx-purpose {
    font-size: 14px;
    color: #536c82;
    line-height: 1.9;
    overflow-wrap: anywhere;
}

/* =====================================================
   TIMELINE
===================================================== */

.rdx-timeline {
    position: relative;
    padding-left: 35px;
}

.rdx-timeline:before {
    content: '';
    position: absolute;
    left: 12px;
    top: 13px;
    bottom: 18px;
    width: 2px;
    background: #e4ebf2;
}

.rdx-timeline-item {
    position: relative;
    padding-bottom: 27px;
}

.rdx-timeline-item:last-child {
    padding-bottom: 0;
}

.rdx-timeline-dot {
    position: absolute;
    left: -35px;
    top: 1px;
    width: 26px;
    height: 26px;
    border-radius: 50%;
    background: #eaf2fa;
    color: #2875b5;
    border: 2px solid white;
    box-shadow: 0 0 0 1px #dce7f1;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 11px;
    z-index: 1;
}

.rdx-timeline-item.completed .rdx-timeline-dot {
    background: #e3f5eb;
    color: #168052;
    box-shadow: 0 0 0 1px #cdebd9;
}

.rdx-timeline-item.current .rdx-timeline-dot {
    background: #2875b5;
    color: white;
    box-shadow: 0 0 0 3px #e3effb;
}

.rdx-timeline-title {
    color: #294766;
    font-size: 14px;
    font-weight: 700;
    margin-bottom: 5px;
}

.rdx-timeline-description {
    color: #71869d;
    font-size: 13px;
    line-height: 1.7;
}

.rdx-timeline-date {
    color: #1769aa;
    font-size: 13px;
    font-weight: 600;
    margin-top: 7px;
}

.rdx-timeline-item.inactive .rdx-timeline-title {
    color: #a1acb8;
}

.rdx-timeline-item.inactive .rdx-timeline-dot {
    background: #f1f3f6;
    color: #aab4bf;
    box-shadow: none;
}

/* =====================================================
   SUMMARY
===================================================== */

.rdx-summary-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid #f0f3f6;
}

.rdx-summary-row:first-child {
    padding-top: 0;
}

.rdx-summary-row:last-child {
    border-bottom: 0;
    padding-bottom: 0;
}

.rdx-summary-label {
    color: #8291a2;
    font-size: 13px;
}

.rdx-summary-value {
    color: #294766;
    font-size: 13px;
    font-weight: 700;
    text-align: right;
    overflow-wrap: anywhere;
}

/* =====================================================
   USAGE STATISTICS
===================================================== */

.rdx-stat {
    padding: 17px;
    border-radius: 9px;
    background: #f8fafc;
    border: 1px solid #edf1f5;
    margin-bottom: 12px;
}

.rdx-stat:last-child {
    margin-bottom: 0;
}

.rdx-stat-label {
    color: #8291a2;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    margin-bottom: 8px;
}

.rdx-stat-value {
    color: #17324d;
    font-size: 25px;
    font-weight: 700;
}

.rdx-stat-value.danger {
    color: #c0392b;
}

.rdx-stat-value.success {
    color: #168052;
}

.rdx-stat-note {
    font-size: 12px;
    color: #8291a2;
    margin-top: 6px;
}

/* =====================================================
   FINE SUMMARY
===================================================== */

.rdx-fee-row {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 0;
    border-bottom: 1px solid #edf1f5;
    font-size: 13px;
}

.rdx-fee-row:first-child {
    padding-top: 0;
}

.rdx-fee-row:last-child {
    border-bottom: none;
    padding-bottom: 0;
}

.rdx-fee-label {
    color: #8291a2;
}

.rdx-fee-amount {
    color: #294766;
    font-weight: 700;
    text-align: right;
}

.rdx-fee-row.outstanding .rdx-fee-amount {
    color: #c0392b;
}

.rdx-fee-row.paid .rdx-fee-amount {
    color: #168052;
}

/* =====================================================
   OVERDUE NOTICE
===================================================== */

.rdx-overdue {
    background: #fff4f1;
    border: 1px solid #f0d7d2;
    border-radius: 10px;
    padding: 17px;
    color: #a33c32;
    font-size: 13px;
    line-height: 1.8;
    margin-bottom: 18px;
}

.rdx-overdue strong {
    font-size: 14px;
}

/* =====================================================
   FINE POLICY
===================================================== */

.rdx-policy-panel {
    background: #f8fafc;
    border: 1px solid #e5edf5;
    border-radius: 9px;
    padding: 16px;
    font-size: 14px;
    line-height: 1.8;
}

.rdx-policy-panel p,
.rdx-policy-panel li {
    font-size: 14px;
    line-height: 1.8;
}

.rdx-policy-panel p:last-child {
    margin-bottom: 0;
}

/* =====================================================
   ERROR
===================================================== */

.rdx-error {
    background: white;
    border: 1px solid #e5ebf2;
    border-radius: 12px;
    padding: 45px 20px;
    text-align: center;
}

.rdx-error-icon {
    font-size: 38px;
    color: #d69b36;
    margin-bottom: 15px;
}

.rdx-error h5 {
    font-size: 18px;
    color: #17324d;
    font-weight: 700;
}

.rdx-error p {
    color: #8291a2;
    font-size: 14px;
    margin-bottom: 20px;
}

/* =====================================================
   RESPONSIVE
===================================================== */

@media(max-width:1000px) {

    .rdx-layout {
        grid-template-columns: minmax(0, 1fr) 285px;
        gap: 15px;
    }
}

@media(max-width:767px) {

    .rdx-layout {
        grid-template-columns: 1fr;
    }

    .rdx-sidebar {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }

    .rdx-side-panel {
        margin-bottom: 0;
    }

    .rdx-top-action {
        grid-column: 1 / -1;
    }

    .rdx-banner {
        padding: 22px;
        align-items: flex-start;
        flex-direction: column;
    }

    .rdx-banner-right {
        text-align: left;
    }
}

@media(max-width:520px) {

    .rdx-page {
        padding-left: 0;
        padding-right: 0;
    }

    .rdx-banner {
        padding: 19px;
    }

    .rdx-banner-left {
        align-items: flex-start;
        gap: 12px;
    }

    .rdx-banner-icon {
        width: 48px;
        height: 48px;
        min-width: 48px;
    }

    .rdx-banner-title {
        font-size: 20px;
    }

    .rdx-sidebar {
        grid-template-columns: 1fr;
    }

    .rdx-section-content {
        padding: 17px;
    }

    .rdx-equipment {
        align-items: flex-start;
        flex-direction: column;
    }

    .rdx-equipment-img {
        width: 100%;
        height: 175px;
    }

    .rdx-schedule-grid,
    .rdx-actual-grid {
        grid-template-columns: 1fr;
    }

    .rdx-back,
    .rdx-dashboard {
        min-height: 44px;
        padding: 10px 8px;
        font-size: 12px;
        gap: 6px;
    }
}

</style>

<div class="rdx-page">

    <?php if ($errorMessage !== ''): ?>

        <div class="rdx-error">

            <div class="rdx-error-icon">
                <i class="fas fa-exclamation-circle"></i>
            </div>

            <h5>Unable to Display Reservation</h5>

            <p><?= reservationDetailsEscape($errorMessage); ?></p>

            <div class="rdx-top-action" style="max-width:380px;margin:0 auto;">

                <a href="my_reservations.php" class="rdx-back">
                    <span class="rdx-back-arrow"></span>
                    Back
                </a>

                <a href="user_dashboard.php" class="rdx-dashboard">
                    <span class="rdx-home-icon" aria-hidden="true"><span></span></span>
                    Home
                </a>

            </div>

        </div>

    <?php else: ?>

        <!-- DARK BLUE HEADING -->

        <div class="rdx-banner">

            <div class="rdx-banner-left">

                <div class="rdx-banner-icon" aria-hidden="true">
                    <span class="rdx-calendar-symbol"></span>
                </div>

                <div>

                                      <h2 class="rdx-banner-title">
                        Reservation Details
                    </h2>

                    <p class="rdx-banner-subtitle">
                        View your equipment reservation, collection, return and payment information.
                    </p>

                </div>

            </div>

            <div class="rdx-banner-right">

                <span class="rdx-status <?= reservationDetailsEscape($statusClass); ?>">
                    <i class="fas <?= reservationDetailsEscape($statusIcon); ?>"></i>
                    <?= reservationDetailsEscape($reservation['Status']); ?>
                </span>

                <?php if ($isCurrentlyOverdue): ?>

                    <span class="rdx-status overdue ms-1">
                        <i class="fas fa-exclamation-triangle"></i>
                        Overdue
                    </span>

                <?php endif; ?>

                <div class="rdx-banner-reference">
                    Reservation ID: #<?= (int)$reservation['ReservationId']; ?>
                </div>

            </div>

        </div>

        <!-- MAIN CONTENT -->

        <div class="rdx-layout">

            <!-- LEFT COLUMN -->

            <div class="rdx-main">

                <!-- EQUIPMENT INFORMATION -->

                <div class="rdx-section">

                    <div class="rdx-section-heading">
                        <i class="fas fa-microchip"></i>
                        <h5>Equipment Information</h5>
                    </div>

                    <div class="rdx-section-content">

                        <div class="rdx-equipment">

                            <img
                                src="<?= reservationDetailsEscape($equipmentImage); ?>"
                                alt="<?= reservationDetailsEscape($reservation['EquipmentName']); ?>"
                                class="rdx-equipment-img"
                                onerror="this.onerror=null;this.src='assets/images/default-equipment.png';"
                            >

                            <div class="flex-grow-1">

                                <div class="rdx-equipment-name">
                                    <?= reservationDetailsEscape($reservation['EquipmentName']); ?>
                                </div>

                                <span class="rdx-category">
                                    <?= reservationDetailsEscape($reservation['Category']); ?>
                                </span>

                                <div class="rdx-equipment-meta">
                                    <i class="fas fa-barcode me-1"></i>
                                    Serial Number:
                                    <strong>
                                        <?= reservationDetailsEscape($reservation['SerialNumber']); ?>
                                    </strong>
                                </div>

                                <?php if (!empty($reservation['Description'])): ?>

                                    <div class="rdx-equipment-description">
                                        <?= nl2br(reservationDetailsEscape($reservation['Description'])); ?>
                                    </div>

                                <?php endif; ?>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- PICKUP AND RETURN -->

                <div class="rdx-section">

                    <div class="rdx-section-heading">
                        <i class="fas fa-calendar-alt"></i>
                        <h5>Pickup & Return Schedule</h5>
                    </div>

                    <div class="rdx-section-content">

                        <div class="rdx-schedule-grid">

                            <div class="rdx-schedule-box pickup">

                                <div class="rdx-schedule-type">
                                    <i class="fas fa-box-open text-primary"></i>
                                    Scheduled Pickup
                                </div>

                                <div class="rdx-schedule-date">
                                    <?= reservationDetailsDate($reservation['StartDate']); ?>
                                </div>

                                <div class="rdx-schedule-time">
                                    <i class="far fa-clock"></i>
                                    <?= reservationDetailsTime($reservation['PickupTime']); ?>
                                </div>

                            </div>

                            <div class="rdx-schedule-box return">

                                <div class="rdx-schedule-type">
                                    <i class="fas fa-undo text-success"></i>
                                    Expected Return
                                </div>

                                <div class="rdx-schedule-date">
                                    <?= reservationDetailsDate($reservation['EndDate']); ?>
                                </div>

                                <div class="rdx-schedule-time">
                                    <i class="far fa-clock"></i>
                                    <?= reservationDetailsTime($reservation['ReturnTime']); ?>
                                </div>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- ACTUAL HANDOVER AND RETURN -->

                <?php if (
                    !empty($reservation['ActualHandoverDate']) ||
                    !empty($reservation['ActualReturnDate'])
                ): ?>

                    <div class="rdx-section">

                        <div class="rdx-section-heading">
                            <i class="fas fa-clipboard-check"></i>
                            <h5>Actual Handover & Return</h5>
                        </div>

                        <div class="rdx-section-content">

                            <div class="rdx-actual-grid">

                                <?php if (!empty($reservation['ActualHandoverDate'])): ?>

                                    <div class="rdx-actual-item">

                                        <div class="rdx-actual-label">
                                            Actual Handover
                                        </div>

                                        <div class="rdx-actual-value">
                                            <i class="fas fa-calendar-check text-success me-1"></i>
                                            <?= reservationDetailsDateTime($reservation['ActualHandoverDate']); ?>
                                        </div>

                                        <div class="rdx-actual-note">
                                            Equipment collection date and time.
                                        </div>

                                    </div>

                                <?php endif; ?>

                                <?php if (!empty($reservation['ActualReturnDate'])): ?>

                                    <div class="rdx-actual-item">

                                        <div class="rdx-actual-label">
                                            Actual Return
                                        </div>

                                        <div class="rdx-actual-value">
                                            <i class="fas fa-undo text-primary me-1"></i>
                                            <?= reservationDetailsDateTime($reservation['ActualReturnDate']); ?>
                                        </div>

                                        <div class="rdx-actual-note">
                                            Equipment return date and time.
                                        </div>

                                    </div>

                                <?php endif; ?>

                            </div>

                        </div>

                    </div>

                <?php endif; ?>

                <!-- PURPOSE -->

                <div class="rdx-section">

                    <div class="rdx-section-heading">
                        <i class="fas fa-flask"></i>
                        <h5>Research / Usage Purpose</h5>
                    </div>

                    <div class="rdx-section-content">

                        <div class="rdx-purpose">
                            <?= nl2br(reservationDetailsEscape($reservation['Purpose'])); ?>
                        </div>

                    </div>

                </div>

                <!-- RESERVATION PROGRESS -->

                <div class="rdx-section">

                    <div class="rdx-section-heading">
                        <i class="fas fa-history"></i>
                        <h5>Reservation Progress</h5>
                    </div>

                    <div class="rdx-section-content">

                        <div class="rdx-timeline">

                            <div class="rdx-timeline-item completed">

                                <span class="rdx-timeline-dot">
                                    <i class="fas fa-check"></i>
                                </span>

                                <div class="rdx-timeline-title">
                                    Reservation Request Submitted
                                </div>

                                <div class="rdx-timeline-description">
                                    Your equipment reservation request was received.
                                </div>

                                <div class="rdx-timeline-date">
                                    <?= reservationDetailsDateTime($reservation['RequestedAt']); ?>
                                </div>

                            </div>

                            <?php if (!empty($reservation['ApprovedAt'])): ?>

                                <div class="rdx-timeline-item completed">

                                    <span class="rdx-timeline-dot">
                                        <i class="fas fa-check"></i>
                                    </span>

                                    <div class="rdx-timeline-title">
                                        Reservation Approved
                                    </div>

                                    <div class="rdx-timeline-description">
                                        Your reservation has been approved by the administrator.
                                    </div>

                                    <div class="rdx-timeline-date">
                                        <?= reservationDetailsDateTime($reservation['ApprovedAt']); ?>
                                    </div>

                                </div>

                            <?php elseif ($reservation['Status'] === 'Pending'): ?>

                                <div class="rdx-timeline-item current">

                                    <span class="rdx-timeline-dot">
                                        <i class="fas fa-clock"></i>
                                    </span>

                                    <div class="rdx-timeline-title">
                                        Waiting for Approval
                                    </div>

                                    <div class="rdx-timeline-description">
                                        Your request is waiting for administrator review.
                                    </div>

                                </div>

                            <?php elseif ($reservation['Status'] === 'Rejected'): ?>

                                <div class="rdx-timeline-item">

                                    <span class="rdx-timeline-dot" style="background:#fff0ed;color:#c0392b;">
                                        <i class="fas fa-times"></i>
                                    </span>

                                    <div class="rdx-timeline-title">
                                        Reservation Rejected
                                    </div>

                                    <div class="rdx-timeline-description">
                                        Your reservation request was rejected.
                                    </div>

                                </div>

                            <?php elseif ($reservation['Status'] === 'Cancelled'): ?>

                                <div class="rdx-timeline-item">

                                    <span class="rdx-timeline-dot" style="background:#fff0ed;color:#c0392b;">
                                        <i class="fas fa-ban"></i>
                                    </span>

                                    <div class="rdx-timeline-title">
                                        Reservation Cancelled
                                    </div>

                                    <div class="rdx-timeline-description">
                                        This reservation was cancelled.
                                    </div>

                                </div>

                            <?php else: ?>

                                <div class="rdx-timeline-item inactive">

                                    <span class="rdx-timeline-dot">
                                        <i class="fas fa-clock"></i>
                                    </span>

                                    <div class="rdx-timeline-title">
                                        Approval Information
                                    </div>

                                    <div class="rdx-timeline-description">
                                        Approval date has not been recorded.
                                    </div>

                                </div>

                            <?php endif; ?>

                            <?php if (!empty($reservation['ActualHandoverDate'])): ?>

                                <div class="rdx-timeline-item completed">

                                    <span class="rdx-timeline-dot">
                                        <i class="fas fa-box-open"></i>
                                    </span>

                                    <div class="rdx-timeline-title">
                                        Equipment Handed Over
                                    </div>

                                    <div class="rdx-timeline-description">
                                        The equipment was collected.
                                    </div>

                                    <div class="rdx-timeline-date">
                                        <?= reservationDetailsDateTime($reservation['ActualHandoverDate']); ?>
                                    </div>

                                </div>

                            <?php elseif (
                                in_array($reservation['Status'], ['Approved', 'Pending'], true)
                            ): ?>

                                <div class="rdx-timeline-item inactive">

                                    <span class="rdx-timeline-dot">
                                        <i class="fas fa-box"></i>
                                    </span>

                                    <div class="rdx-timeline-title">
                                        Equipment Collection
                                    </div>

                                    <div class="rdx-timeline-description">
                                        Waiting for equipment handover.
                                    </div>

                                </div>

                            <?php endif; ?>

                            <?php if (!empty($reservation['ActualReturnDate'])): ?>

                                <div class="rdx-timeline-item completed">

                                    <span class="rdx-timeline-dot">
                                        <i class="fas fa-check-double"></i>
                                    </span>

                                    <div class="rdx-timeline-title">
                                        Equipment Returned
                                    </div>

                                    <div class="rdx-timeline-description">
                                        Equipment return was recorded successfully.
                                    </div>

                                    <div class="rdx-timeline-date">
                                        <?= reservationDetailsDateTime($reservation['ActualReturnDate']); ?>
                                    </div>

                                </div>

                            <?php elseif ($reservation['Status'] === 'Handed Over'): ?>

                                <div class="rdx-timeline-item current">

                                    <span class="rdx-timeline-dot">
                                        <i class="fas fa-clock"></i>
                                    </span>

                                    <div class="rdx-timeline-title">
                                        Awaiting Equipment Return
                                    </div>

                                    <div class="rdx-timeline-description">
                                        Please return the equipment by the approved return date and time.
                                    </div>

                                </div>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            </div>

            <!-- RIGHT SIDEBAR -->

            <div class="rdx-sidebar">

                <!-- BACK AND HOME BUTTONS -->

                <div class="rdx-top-action">

                    <a href="my_reservations.php" class="rdx-back">
                        <span class="rdx-back-arrow"></span>
                        Back
                    </a>

                    <a href="user_dashboard.php" class="rdx-dashboard">
                        <span class="rdx-home-icon" aria-hidden="true"><span></span></span>
                        Home
                    </a>

                </div>

                <!-- RESERVATION SUMMARY -->

                <div class="rdx-side-panel">

                    <div class="rdx-side-heading">
                        <i class="fas fa-clipboard-list"></i>
                        <h5>Reservation Summary</h5>
                    </div>

                    <div class="rdx-side-content">

                        <div class="rdx-summary-row">
                            <span class="rdx-summary-label">Reservation ID</span>
                            <span class="rdx-summary-value">
                                #<?= (int)$reservation['ReservationId']; ?>
                            </span>
                        </div>

                        <div class="rdx-summary-row">
                            <span class="rdx-summary-label">Current Status</span>
                            <span class="rdx-summary-value">
                                <?= reservationDetailsEscape($reservation['Status']); ?>
                            </span>
                        </div>

                        <div class="rdx-summary-row">
                            <span class="rdx-summary-label">Requested On</span>
                            <span class="rdx-summary-value">
                                <?= reservationDetailsDate($reservation['RequestedAt']); ?>
                            </span>
                        </div>

                        <div class="rdx-summary-row">
                            <span class="rdx-summary-label">Pickup Date</span>
                            <span class="rdx-summary-value">
                                <?= reservationDetailsDate($reservation['StartDate']); ?>
                            </span>
                        </div>

                        <div class="rdx-summary-row">
                            <span class="rdx-summary-label">Return Date</span>
                            <span class="rdx-summary-value">
                                <?= reservationDetailsDate($reservation['EndDate']); ?>
                            </span>
                        </div>

                    </div>

                </div>

                <!-- EQUIPMENT USAGE -->

                <?php if (
                    $daysTaken !== null ||
                    $reservation['Status'] === 'Handed Over' ||
                    !empty($reservation['ActualReturnDate'])
                ): ?>

                    <div class="rdx-side-panel">

                        <div class="rdx-side-heading">
                            <i class="fas fa-chart-bar"></i>
                            <h5>Equipment Usage</h5>
                        </div>

                        <div class="rdx-side-content">

                            <?php if ($daysTaken !== null): ?>

                                <div class="rdx-stat">

                                    <div class="rdx-stat-label">
                                        <?= !empty($reservation['ActualReturnDate'])
                                            ? 'Total Days Used'
                                            : 'Days Used So Far'; ?>
                                    </div>

                                    <div class="rdx-stat-value">
                                        <?= (int)$daysTaken; ?>
                                        <small style="font-size:13px;font-weight:500;">days</small>
                                    </div>

                                    <div class="rdx-stat-note">
                                        Calculated from actual handover.
                                    </div>

                                </div>

                            <?php endif; ?>

                            <?php if (
                                !empty($reservation['ActualReturnDate']) ||
                                $reservation['Status'] === 'Handed Over'
                            ): ?>

                                <div class="rdx-stat">

                                    <div class="rdx-stat-label">
                                        <?= !empty($reservation['ActualReturnDate'])
                                            ? 'Total Days Late'
                                            : 'Current Days Overdue'; ?>
                                    </div>

                                    <div class="rdx-stat-value <?= $daysLate > 0 ? 'danger' : 'success'; ?>">
                                        <?= (int)$daysLate; ?>
                                        <small style="font-size:13px;font-weight:500;">days</small>
                                    </div>

                                    <div class="rdx-stat-note">
                                        <?= $daysLate > 0
                                            ? 'Return is overdue.'
                                            : 'No overdue days recorded.'; ?>
                                    </div>

                                </div>

                            <?php endif; ?>

                        </div>

                    </div>

                <?php endif; ?>

                <!-- LATE FEE SUMMARY -->

                <?php if (
                    (float)$reservation['TotalLateFee'] > 0 ||
                    (float)$reservation['OutstandingLateFee'] > 0
                ): ?>

                    <div class="rdx-side-panel">

                        <div class="rdx-side-heading">
                            <i class="fas fa-money-bill-wave"></i>
                            <h5>Late Fee Summary</h5>
                        </div>

                        <div class="rdx-side-content">

                            <div class="rdx-fee-row">
                                <span class="rdx-fee-label">Total Fine</span>
                                <span class="rdx-fee-amount">
                                    Rs. <?= number_format((float)$reservation['TotalLateFee'], 2); ?>
                                </span>
                            </div>

                            <div class="rdx-fee-row paid">
                                <span class="rdx-fee-label">Amount Paid</span>
                                <span class="rdx-fee-amount">
                                    Rs. <?= number_format((float)$reservation['PaidLateFee'], 2); ?>
                                </span>
                            </div>

                            <div class="rdx-fee-row outstanding">
                                <span class="rdx-fee-label">Outstanding</span>
                                <span class="rdx-fee-amount">
                                    Rs. <?= number_format((float)$reservation['OutstandingLateFee'], 2); ?>
                                </span>
                            </div>

                        </div>

                    </div>

                <?php endif; ?>

                <!-- OVERDUE NOTICE -->

                <?php if ($isCurrentlyOverdue): ?>

                    <div class="rdx-overdue">

                        <strong>
                            <i class="fas fa-exclamation-triangle me-1"></i>
                            Equipment Overdue
                        </strong>

                        <div class="mt-2">
                            Your equipment is currently
                            <?= (int)$daysLate; ?> day(s) overdue.

                            Please return it as soon as possible.
                            A late fee may apply according to the laboratory's current fine rate.
                        </div>

                    </div>

                <?php endif; ?>

                <!-- APPROVAL INFORMATION -->

                <?php if (!empty($reservation['ApprovedAt'])): ?>

                    <div class="rdx-side-panel">

                        <div class="rdx-side-heading">
                            <i class="fas fa-check-circle"></i>
                            <h5>Approval Information</h5>
                        </div>

                        <div class="rdx-side-content">

                            <div class="rdx-summary-row">
                                <span class="rdx-summary-label">Approved On</span>
                                <span class="rdx-summary-value">
                                    <?= reservationDetailsDateTime($reservation['ApprovedAt']); ?>
                                </span>
                            </div>

                        </div>

                    </div>

                <?php endif; ?>

                <!-- OVERDUE FINE POLICY -->

                <div class="rdx-side-panel">

                    <div class="rdx-side-heading">
                        <i class="fas fa-info-circle"></i>
                        <h5>Overdue Fine Policy</h5>
                    </div>

                    <div class="rdx-side-content">

                        <div class="rdx-policy-panel">
                            <?php include __DIR__ . '/fine_rate_notice.php'; ?>
                        </div>

                    </div>

                </div>

            </div>

        </div>

    <?php endif; ?>

</div>

<?php include 'dashboard_footer.php'; ?>
