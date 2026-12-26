<?php
/**
 * LabNexa - Request a Reservation
 * The equipment is selected on Browse Equipment and cannot be changed here.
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

$db = dbConn();
$userId = (int)$_SESSION['USERID'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function reservationEscape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function reservationValidDate(string $value): bool
{
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

function reservationValidTime(string $value): bool
{
    $time = DateTime::createFromFormat('!H:i', $value);
    return $time && $time->format('H:i') === $value;
}

/* Time inputs accept any minute within the configured opening hours. */
function reservationIsWithinOperatingHours(string $time, string $opening, string $closing): bool
{
    return $time >= $opening && $time <= $closing;
}

$today = new DateTimeImmutable('today', new DateTimeZone('Asia/Colombo'));
$todayString = $today->format('Y-m-d');
$latestPickupDateString = $today->format('Y-m-d'); // Same-day pickup is allowed when a future time is available.


/* Load administrator-defined operating-day exceptions. Sundays are closed by default but may be opened by an administrator. */
$operatingDays = [];
$operatingCalendarReady = false;
$tableCheck = $db->query("SHOW TABLES LIKE 'lab_operating_days'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    $operatingCalendarReady = true;
    $calendarResult = $db->query("SELECT OperatingDate, DayType, Title, OpenTime, CloseTime FROM lab_operating_days");
    if ($calendarResult) {
        while ($calendarRow = $calendarResult->fetch_assoc()) {
            $operatingDays[$calendarRow['OperatingDate']] = [
                'type' => $calendarRow['DayType'],
                'title' => $calendarRow['Title'],
                'open' => $calendarRow['OpenTime'] ? substr($calendarRow['OpenTime'], 0, 5) : null,
                'close' => $calendarRow['CloseTime'] ? substr($calendarRow['CloseTime'], 0, 5) : null,
            ];
        }
    }
}

/* Calculate the pickup booking window as the next 3 OPEN laboratory working days.
   Sundays and dates marked Closed (including public holidays) are skipped.
   Dates explicitly marked Open by the administrator are counted, even Sundays. */
function reservationLatestPickupWorkingDate(string $reservationDate, array $operatingDays): string
{
    $day = new DateTimeImmutable($reservationDate, new DateTimeZone('Asia/Colombo'));
    $count = 0;
    for ($i = 0; $i < 90; $i++) {
        $day = $day->modify('+1 day');
        $date = $day->format('Y-m-d');
        $isOpen = false;
        if (isset($operatingDays[$date])) {
            $isOpen = ($operatingDays[$date]['type'] === 'Open');
        } else {
            $isOpen = ((int)$day->format('N') !== 7);
        }
        if ($isOpen) {
            $count++;
            if ($count === 3) return $date;
        }
    }
    return $day->format('Y-m-d');
}

/* Resolve the operating hours for a date. Regular Monday-Saturday hours are 7:30 AM-5:00 PM. */
function reservationOperatingHours(string $date, array $operatingDays): array
{
    /* An administrator-defined date always overrides the weekly default,
       including an explicitly opened Sunday. */
    if (isset($operatingDays[$date])) {
        $exception = $operatingDays[$date];
        if ($exception['type'] === 'Closed') {
            $label = trim((string)($exception['title'] ?? ''));
            return ['open' => false, 'start' => null, 'end' => null,
                'reason' => $label !== '' ? 'The laboratory is closed on this date (' . $label . ').' : 'The laboratory is closed on this date.'];
        }
        return ['open' => true, 'start' => $exception['open'], 'end' => $exception['close'], 'reason' => ''];
    }

    $day = new DateTimeImmutable($date, new DateTimeZone('Asia/Colombo'));
    if ((int)$day->format('N') === 7) {
        return ['open' => false, 'start' => null, 'end' => null, 'reason' => 'The laboratory is closed on Sundays unless the administrator has marked this Sunday as open.'];
    }

    return ['open' => true, 'start' => '07:30', 'end' => '17:00', 'reason' => ''];
}

/* Count open laboratory working days inclusively, using admin exceptions and Sunday rules. */
$latestPickupDateString = reservationLatestPickupWorkingDate($todayString, $operatingDays);

function reservationWorkingDaysCount(string $startDate, string $endDate, array $operatingDays): int
{
    $start = new DateTimeImmutable($startDate, new DateTimeZone('Asia/Colombo'));
    $end = new DateTimeImmutable($endDate, new DateTimeZone('Asia/Colombo'));
    if ($end < $start) return 0;
    $count = 0;
    for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
        $hours = reservationOperatingHours($day->format('Y-m-d'), $operatingDays);
        if ($hours['open']) $count++;
    }
    return $count;
}

/* Return the latest date that remains within 14 open working days from pickup. */
function reservationFourteenthWorkingDate(string $startDate, array $operatingDays): string
{
    $day = new DateTimeImmutable($startDate, new DateTimeZone('Asia/Colombo'));
    $count = 0;
    for ($i = 0; $i < 90; $i++, $day = $day->modify('+1 day')) {
        if (reservationOperatingHours($day->format('Y-m-d'), $operatingDays)['open']) $count++;
        if ($count >= 14) return $day->format('Y-m-d');
    }
    return $day->format('Y-m-d');
}

$equipmentId = 0;
if (isset($_GET['equipment_id'])) {
    $equipmentId = (int)$_GET['equipment_id'];
} elseif (isset($_POST['equipment_id'])) {
    $equipmentId = (int)$_POST['equipment_id'];
}

if ($equipmentId <= 0) {
    header("Location: browse_equipment.php");
    exit();
}

/* Load the selected device from the database. */
$equipmentStmt = $db->prepare("
    SELECT
        EquipmentId,
        SerialNumber,
        EquipmentName,
        Category,
        Description,
        EquipmentImage,
        AvailabilityStatus
    FROM equipment
    WHERE EquipmentId = ?
    LIMIT 1
");

if (!$equipmentStmt) {
    die("Unable to load the selected equipment. Please try again.");
}

$equipmentStmt->bind_param("i", $equipmentId);
$equipmentStmt->execute();
$equipment = $equipmentStmt->get_result()->fetch_assoc();
$equipmentStmt->close();

if (!$equipment) {
    header("Location: browse_equipment.php");
    exit();
}

$errors = [];
$successMessage = '';

$pickupDate = '';
$pickupTime = '';
$returnDate = '';
$returnTime = '';
$purpose = '';
$agreed = false;

/* Read the current fine rate and effective date/time, if the fine migration is installed. */
$currentFineRate = null;
$fineRateUpdatedAt = null;

$fineSettingsCheck = $db->query("SHOW TABLES LIKE 'fine_settings'");
if ($fineSettingsCheck && $fineSettingsCheck->num_rows > 0) {
    $rateResult = $db->query("
        SELECT DailyFineRate, UpdatedAt
        FROM fine_settings
        WHERE SettingId = 1
        LIMIT 1
    ");

    if ($rateResult && $rateRow = $rateResult->fetch_assoc()) {
        $currentFineRate = (float)$rateRow['DailyFineRate'];
        $fineRateUpdatedAt = $rateRow['UpdatedAt'] ?? null;
    }
}

/* Handle reservation request. */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';

    $pickupDate = trim($_POST['pickup_date'] ?? '');
    $pickupTime = trim($_POST['pickup_time'] ?? '');
    $returnDate = trim($_POST['return_date'] ?? '');
    $returnTime = trim($_POST['return_time'] ?? '');
    $purpose = trim($_POST['purpose'] ?? '');
    $agreed = isset($_POST['agree']) && $_POST['agree'] === '1';

    if (!hash_equals($_SESSION['csrf_token'], $postedToken)) {
        $errors[] = "Your session validation failed. Please refresh the page and try again.";
    }

    if ($pickupDate === '' || !reservationValidDate($pickupDate)) {
        $errors[] = "Please select a valid pickup date.";
    }
    elseif ($pickupDate < $todayString || $pickupDate > $latestPickupDateString) {
        $errors[] = "The pickup date must be within the next 3 open laboratory working days. Sundays and closed holidays are excluded.";
    }

    if ($pickupTime === '' || !reservationValidTime($pickupTime)) {
        $errors[] = "Please select a valid pickup time.";
    }

    if ($returnDate === '' || !reservationValidDate($returnDate)) {
        $errors[] = "Please select a valid return date.";
    }

    if ($returnTime === '' || !reservationValidTime($returnTime)) {
        $errors[] = "Please select a valid return time.";
    }

    if ($purpose === '') {
        $errors[] = "Please enter the purpose for using this equipment.";
    } elseif ((function_exists('mb_strlen') ? mb_strlen($purpose) : strlen($purpose)) > 2000) {
        $errors[] = "The purpose must not exceed 2,000 characters.";
    }

    if (!$agreed) {
        $errors[] = "Please confirm that you agree to follow the equipment usage guidelines.";
    }

    $pickupDateTime = null;
    $returnDateTime = null;

    if (reservationValidDate($pickupDate) && reservationValidTime($pickupTime)) {
        $pickupDateTime = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            $pickupDate . ' ' . $pickupTime,
            new DateTimeZone('Asia/Colombo')
        );
    }

    if (reservationValidDate($returnDate) && reservationValidTime($returnTime)) {
        $returnDateTime = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            $returnDate . ' ' . $returnTime,
            new DateTimeZone('Asia/Colombo')
        );
    }

    $currentDateTime = new DateTimeImmutable('now', new DateTimeZone('Asia/Colombo'));
    if ($pickupDateTime && $pickupDateTime < $currentDateTime) {
        $errors[] = "The pickup date and time cannot be in the past. Select a future pickup time.";
    }

    if ($pickupDateTime && $returnDateTime && $returnDateTime <= $pickupDateTime) {
        $errors[] = "The return date and time must be later than the pickup date and time.";
    }

    if (reservationValidDate($pickupDate) && reservationValidDate($returnDate)) {
        $pickupDay = new DateTimeImmutable($pickupDate, new DateTimeZone('Asia/Colombo'));
        $returnDay = new DateTimeImmutable($returnDate, new DateTimeZone('Asia/Colombo'));

        if ($returnDay < $pickupDay) {
            $errors[] = "The return date cannot be earlier than the pickup date.";
        } else {
            $workingDays = reservationWorkingDaysCount($pickupDate, $returnDate, $operatingDays);
            if ($workingDays > 14) {
                $errors[] = "A reservation can be made for a maximum of 14 laboratory working days, excluding Sundays and dates marked closed in the operating calendar.";
            }
        }
    }

    /* Validate both selected dates against Sundays and the administrator's operating calendar. */
    if ($operatingCalendarReady) {
        if (reservationValidDate($pickupDate)) {
            $pickupHours = reservationOperatingHours($pickupDate, $operatingDays);
            if (!$pickupHours['open']) {
                $errors[] = 'Pickup date is unavailable. ' . $pickupHours['reason'];
            } elseif (reservationValidTime($pickupTime) && !reservationIsWithinOperatingHours($pickupTime, $pickupHours['start'], $pickupHours['end'])) {
                $errors[] = 'Please select a pickup time between ' . date('g:i A', strtotime($pickupHours['start'])) . ' and ' . date('g:i A', strtotime($pickupHours['end'])) . '.';
            }
        }

        if (reservationValidDate($returnDate)) {
            $returnHours = reservationOperatingHours($returnDate, $operatingDays);
            if (!$returnHours['open']) {
                $errors[] = 'Return date is unavailable. ' . $returnHours['reason'];
            } elseif (reservationValidTime($returnTime) && !reservationIsWithinOperatingHours($returnTime, $returnHours['start'], $returnHours['end'])) {
                $errors[] = 'Please select a return time between ' . date('g:i A', strtotime($returnHours['start'])) . ' and ' . date('g:i A', strtotime($returnHours['end'])) . '.';
            }
        }
    } else {
        $errors[] = 'The laboratory operating calendar has not been configured. Please contact the administrator.';
    }

    if (!$errors) {
        try {
            $db->begin_transaction();

            /*
             * Lock the equipment row while validating and creating the request.
             * This helps prevent two simultaneous requests for the same device.
             */
            $lockStmt = $db->prepare("
                SELECT EquipmentId, AvailabilityStatus
                FROM equipment
                WHERE EquipmentId = ?
                FOR UPDATE
            ");
            $lockStmt->bind_param("i", $equipmentId);
            $lockStmt->execute();
            $lockedEquipment = $lockStmt->get_result()->fetch_assoc();
            $lockStmt->close();

            if (!$lockedEquipment) {
                throw new RuntimeException("The selected equipment could not be found.");
            }

            if ($lockedEquipment['AvailabilityStatus'] !== 'Available') {
                throw new RuntimeException("This equipment is no longer available. Please choose another available device.");
            }

            /*
             * Check overlapping reservations.
             * Pending, Approved and Handed Over reservations block the time slot.
             * Rejected, Cancelled and Returned reservations do not block it.
             */
            $conflictStmt = $db->prepare("
                SELECT ReservationId
                FROM reservations
                WHERE EquipmentId = ?
                  AND Status IN ('Pending', 'Approved', 'Handed Over')
                  AND CONCAT(
                        StartDate, ' ',
                        COALESCE(PickupTime, '00:00:00')
                      ) < ?
                  AND CONCAT(
                        EndDate, ' ',
                        COALESCE(ReturnTime, '23:59:59')
                      ) > ?
                LIMIT 1
                FOR UPDATE
            ");

            $requestedReturn = $returnDate . ' ' . $returnTime . ':00';
            $requestedPickup = $pickupDate . ' ' . $pickupTime . ':00';

            $conflictStmt->bind_param(
                "iss",
                $equipmentId,
                $requestedReturn,
                $requestedPickup
            );
            $conflictStmt->execute();
            $reservationConflict = $conflictStmt->get_result()->fetch_assoc();
            $conflictStmt->close();

            if ($reservationConflict) {
                throw new RuntimeException("This equipment already has a reservation during the selected date and time range. Please choose another period.");
            }

            /*
             * Check maintenance periods.
             * Maintenance records with status In Progress block the equipment
             * from StartDate through EndDate (or indefinitely if EndDate is NULL).
             */
            $maintenanceStmt = $db->prepare("
                SELECT MaintenanceId
                FROM maintenance
                WHERE EquipmentId = ?
                  AND Status = 'In Progress'
                  AND StartDate <= ?
                  AND (EndDate IS NULL OR EndDate >= ?)
                LIMIT 1
                FOR UPDATE
            ");

            $maintenanceStmt->bind_param("iss", $equipmentId, $returnDate, $pickupDate);
            $maintenanceStmt->execute();
            $maintenanceConflict = $maintenanceStmt->get_result()->fetch_assoc();
            $maintenanceStmt->close();

            if ($maintenanceConflict) {
                throw new RuntimeException("This equipment is scheduled for maintenance during the selected period. Please choose another date.");
            }

            /* Create the reservation as Pending for administrator review. */
            $reservationDate = date('Y-m-d');

            $insertStmt = $db->prepare("
                INSERT INTO reservations
                    (
                        UserId,
                        EquipmentId,
                        ReservationDate,
                        StartDate,
                        PickupTime,
                        EndDate,
                        ReturnTime,
                        Purpose,
                        Status
                    )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')
            ");

            if (!$insertStmt) {
                throw new RuntimeException("Unable to prepare the reservation request.");
            }

            $insertStmt->bind_param(
                "iissssss",
                $userId,
                $equipmentId,
                $reservationDate,
                $pickupDate,
                $pickupTime,
                $returnDate,
                $returnTime,
                $purpose
            );

            if (!$insertStmt->execute()) {
                $insertStmt->close();
                throw new RuntimeException("Your reservation request could not be saved. Please try again.");
            }

            $newReservationId = $insertStmt->insert_id;
            $insertStmt->close();

            $db->commit();

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header("Location: my_reservations.php?request_submitted=1");
            exit();

        } catch (Throwable $e) {
            try {
                $db->rollback();
            } catch (Throwable $rollbackError) {
                // Keep the original error message for the user.
            }

            $errors[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : "An unexpected error occurred while submitting your reservation. Please try again.";
        }
    }
}

/* Refresh equipment details after POST validation, including current availability. */
$refreshStmt = $db->prepare("
    SELECT
        EquipmentId,
        SerialNumber,
        EquipmentName,
        Category,
        Description,
        EquipmentImage,
        AvailabilityStatus
    FROM equipment
    WHERE EquipmentId = ?
    LIMIT 1
");
$refreshStmt->bind_param("i", $equipmentId);
$refreshStmt->execute();
$equipment = $refreshStmt->get_result()->fetch_assoc();
$refreshStmt->close();

if (!$equipment) {
    header("Location: browse_equipment.php");
    exit();
}

$imagePath = trim($equipment['EquipmentImage'] ?? '');
if ($imagePath === '') {
    $imagePath = 'assets/images/default-equipment.png';
}

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>
    .reservation-page {
        padding: 25px;
    }

    .reservation-page .page-heading {
        color: #102a43;
        font-size: 27px;
        font-weight: 700;
        margin-bottom: 7px;
    }

    .reservation-page .page-subtitle {
        color: #71869d;
        margin-bottom: 22px;
    }

    .reservation-page .content-card {
        background: #ffffff;
        border: 1px solid #edf1f5;
        border-radius: 13px;
        padding: 25px;
        box-shadow: 0 3px 15px rgba(16, 42, 67, 0.06);
    }

    .selected-equipment-card {
        border: 1px solid #e3ebf2;
        border-radius: 12px;
        overflow: hidden;
        background: #ffffff;
        margin-bottom: 25px;
    }

    .selected-equipment-image {
        width: 100%;
        height: 235px;
        object-fit: cover;
        display: block;
        background: #f1f5f9;
    }

    .selected-equipment-details {
        padding: 20px;
    }

    .selected-equipment-title {
        color: #102a43;
        font-size: 20px;
        font-weight: 700;
        margin-bottom: 9px;
    }

    .selected-equipment-category {
        display: inline-block;
        background: #eaf2f9;
        color: #1769aa;
        padding: 5px 10px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        margin-bottom: 12px;
    }

    .selected-equipment-description {
        color: #71869d;
        font-size: 13px;
        line-height: 1.6;
        margin-bottom: 15px;
    }

    .selected-equipment-info {
        border-top: 1px solid #edf1f5;
        padding-top: 12px;
    }

    .selected-equipment-info p {
        color: #536b82;
        font-size: 13px;
        margin-bottom: 7px;
    }

    .selected-equipment-info i {
        color: #1769aa;
        width: 20px;
    }

    .reservation-section-title {
        color: #102a43;
        font-size: 18px;
        font-weight: 700;
        margin-bottom: 17px;
    }

    .reservation-page .form-label {
        color: #34495e;
        font-weight: 600;
    }

    .reservation-page .form-control {
        border-radius: 8px;
        border-color: #dce5ed;
        min-height: 44px;
    }

    .reservation-page textarea.form-control {
        min-height: 110px;
    }

    .reservation-page .form-control:focus {
        border-color: #1769aa;
        box-shadow: 0 0 0 3px rgba(23, 105, 170, 0.10);
    }

    .reservation-rules {
        background: #f4f8fc;
        border: 1px solid #e1ebf4;
        border-radius: 10px;
        padding: 15px 18px;
        color: #536b82;
        font-size: 13px;
        margin-bottom: 22px;
    }

    .reservation-rules ul {
        margin: 8px 0 0;
        padding-left: 19px;
    }

    .reservation-rules li {
        margin-bottom: 5px;
    }

    .equipment-available {
        display: inline-block;
        background: #e7f7ef;
        color: #16834a;
        padding: 5px 10px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
    }

    .equipment-unavailable {
        display: inline-block;
        background: #fdecec;
        color: #c0392b;
        padding: 5px 10px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
    }

    .btn-labnexa {
        background: #1769aa;
        color: #ffffff;
        border: none;
        border-radius: 8px;
        padding: 10px 20px;
        font-weight: 600;
    }

    .btn-labnexa:hover {
        background: #123d73;
        color: #ffffff;
    }

    /* Colour-coded dates in both reservation calendars. */
    .flatpickr-day.lab-open-day:not(.selected):not(.inRange) {
        background: #e7f7ef;
        border-color: #b8e6cb;
        color: #16834a;
        font-weight: 700;
    }
    .flatpickr-day.lab-special-open-day:not(.selected):not(.inRange) {
        background: #e8f1ff;
        border-color: #b8d2ff;
        color: #1769aa;
        font-weight: 700;
    }
    .flatpickr-day.lab-closed-day {
        background: #fdecec !important;
        border-color: #f5c6c6 !important;
        color: #b42318 !important;
        text-decoration: line-through;
        opacity: .75;
    }
    .flatpickr-day.lab-closed-day.flatpickr-disabled { cursor: not-allowed; }
    .flatpickr-day.lab-open-day:hover, .flatpickr-day.lab-special-open-day:hover {
        border-color: #1769aa;
    }
    .calendar-legend { display:flex; flex-wrap:wrap; gap:12px 18px; margin:0 0 18px; color:#536b82; font-size:13px; }
    .calendar-legend span { display:inline-flex; align-items:center; gap:7px; }
    .calendar-legend i { width:13px; height:13px; display:inline-block; border-radius:3px; border:1px solid transparent; }
    .calendar-legend .legend-working { background:#e7f7ef; border-color:#b8e6cb; }
    .calendar-legend .legend-special { background:#e8f1ff; border-color:#b8d2ff; }
    .calendar-legend .legend-closed { background:#fdecec; border-color:#f5c6c6; }

    @media (max-width: 768px) {
        .reservation-page {
            padding: 15px;
        }

        .reservation-page .content-card {
            padding: 18px;
        }

        .selected-equipment-image {
            height: 200px;
        }
    }
</style>

<div class="reservation-page">

    <h2 class="page-heading">Request a Reservation</h2>
    <p class="page-subtitle">
        Review your selected equipment and provide the pickup and return details.
    </p>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" role="alert">
            <strong>Please correct the following:</strong>
            <ul class="mb-0 mt-2">
                <?php foreach ($errors as $error): ?>
                    <li><?= reservationEscape($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($currentFineRate !== null): ?>
        <div class="alert alert-info d-flex align-items-start gap-2" role="alert">
            <i class="bi bi-info-circle mt-1"></i>
            <div>
                <strong>Overdue Fine Policy</strong><br>
                Equipment returned after the approved return date and time will incur a fine of
                <strong>LKR <?= number_format($currentFineRate, 2); ?> per overdue day</strong>.
                Any outstanding fine must be paid in cash to laboratory staff before collecting another reservation.
                <span class="d-block small text-muted mt-1">
                    Current rate
                    <?php if (!empty($fineRateUpdatedAt)): ?>
                        effective from <?= reservationEscape(date('d M Y, h:i A', strtotime($fineRateUpdatedAt))); ?>.
                    <?php else: ?>
                        (effective date/time not available).
                    <?php endif; ?>
                    Previously calculated fines retain the rate applied when they were calculated.
                </span>
            </div>
        </div>
    <?php else: ?>
        <div class="alert alert-warning" role="alert">
            <i class="bi bi-exclamation-triangle me-1"></i>
            The overdue fine rate is not available yet. Please contact the laboratory administrator.
        </div>
    <?php endif; ?>

    <?php if (!$operatingCalendarReady): ?>
        <div class="alert alert-warning" role="alert">
            <i class="bi bi-exclamation-triangle me-1"></i>
            The laboratory operating calendar is not configured yet. Reservation requests will be unavailable until the administrator applies the operating-calendar migration.
        </div>
    <?php else: ?>
        <div class="alert alert-info" role="alert">
            <i class="bi bi-clock me-1"></i>
            Regular laboratory hours are <strong>7:30 AM – 5:00 PM, Monday to Saturday</strong>. Sundays are closed by default, but an administrator may open a particular Sunday with special hours. Dates marked closed by the administrator are unavailable. Special opening hours are shown when you select a date.
        </div>
    <?php endif; ?>

    <div class="content-card">

        <h5 class="reservation-section-title">
            <i class="bi bi-check-circle me-2 text-primary"></i>
            Selected Equipment
        </h5>

        <div class="selected-equipment-card">
            <div class="row g-0">
                <div class="col-md-4">
                    <img
                        src="<?= reservationEscape($imagePath); ?>"
                        alt="<?= reservationEscape($equipment['EquipmentName']); ?>"
                        class="selected-equipment-image"
                        onerror="this.onerror=null;this.src='assets/images/default-equipment.png';"
                    >
                </div>

                <div class="col-md-8">
                    <div class="selected-equipment-details">
                        <h4 class="selected-equipment-title">
                            <?= reservationEscape($equipment['EquipmentName']); ?>
                        </h4>

                        <span class="selected-equipment-category">
                            <?= reservationEscape($equipment['Category'] ?: 'General Equipment'); ?>
                        </span>

                        <p class="selected-equipment-description">
                            <?= reservationEscape($equipment['Description'] ?: 'No description available for this equipment.'); ?>
                        </p>

                        <div class="selected-equipment-info">
                            <p>
                                <i class="bi bi-upc-scan"></i>
                                <strong>Serial Number:</strong>
                                <?= reservationEscape($equipment['SerialNumber']); ?>
                            </p>

                            <p class="mb-0">
                                <i class="bi bi-check-circle"></i>
                                <strong>Availability:</strong>
                                <?php if ($equipment['AvailabilityStatus'] === 'Available'): ?>
                                    <span class="equipment-available">Available</span>
                                <?php else: ?>
                                    <span class="equipment-unavailable">
                                        <?= reservationEscape($equipment['AvailabilityStatus']); ?>
                                    </span>
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($equipment['AvailabilityStatus'] !== 'Available'): ?>
            <div class="alert alert-warning">
                This equipment is currently not available for reservation.
                <a href="browse_equipment.php" class="alert-link">Browse other equipment</a>.
            </div>
        <?php else: ?>

            <h5 class="reservation-section-title">Reservation Details</h5>

            <div class="reservation-rules">
                <strong><i class="bi bi-info-circle me-1"></i> Reservation requirements</strong>
                <ul>
                    <li>Pickup date can be selected up to the next 3 open laboratory working days from the reservation date. Sundays and dates marked Closed (including public holidays) are excluded from this count.</li>
                    <li>Pickup time and return time are both required, including for one-day reservations.</li>
                    <li>Return date and time must be later than the selected pickup date and time.</li>
                    <li>A reservation can cover a maximum of 14 laboratory working days. Sundays and dates marked Closed in the operating calendar are excluded from the count.</li>
                    <li>Pickup and return dates must be laboratory working days. Sundays are closed by default, but an administrator may open a particular Sunday. Holidays and other dates marked closed by the administrator are unavailable.</li>
                    <li>Regular laboratory hours are 7:30 AM–5:00 PM, Monday to Saturday. Administrator-defined special opening hours apply to selected dates.</li>
                    <li>Requests that overlap another pending, approved or handed-over reservation, or an active maintenance period, cannot be submitted.</li>
                    <li>Your request will remain Pending until an administrator reviews it.</li>
                    <li>After approval, collect the equipment at the selected pickup date and time. You will receive pickup reminders after 1 day and 2 days if it has not been collected. If 3 calendar days have passed from the request date and the selected pickup time has also passed without handover, the reservation will be automatically cancelled and you will be notified.</li>
                </ul>
            </div>

            <div class="calendar-legend" aria-label="Calendar date legend">
                <span><i class="legend-working"></i> Working day (7:30 AM–5:00 PM)</span>
                <span><i class="legend-special"></i> Special opening hours</span>
                <span><i class="legend-closed"></i> Sunday / Holiday / Lab closed</span>
            </div>

            <form action="add_reservation.php?equipment_id=<?= (int)$equipmentId; ?>" method="post" id="reservationForm">
                <input type="hidden" name="csrf_token" value="<?= reservationEscape($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="equipment_id" value="<?= (int)$equipmentId; ?>">

                <div class="row g-3">

                    <div class="col-md-6">
                        <label for="pickupDate" class="form-label">Pickup Date <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            name="pickup_date"
                            id="pickupDate"
                            class="form-control js-lab-date"
                            placeholder="Select pickup date"
                            value="<?= reservationEscape($pickupDate); ?>"
                            autocomplete="off"
                            readonly
                            required
                        >
                    </div>

                    <div class="col-md-6">
                        <label for="pickupTime" class="form-label">Pickup Time <span class="text-danger">*</span></label>
                        <input type="text" name="pickup_time" id="pickupTime" class="form-control js-time-picker" value="<?= reservationEscape($pickupTime); ?>" placeholder="Select pickup time" autocomplete="off" required disabled>
                        <small class="text-muted" id="pickupTimeHint" aria-live="polite"></small>
                    </div>

                    <div class="col-md-6">
                        <label for="returnDate" class="form-label">Return Date <span class="text-danger">*</span></label>
                        <input
                            type="text"
                            name="return_date"
                            id="returnDate"
                            class="form-control js-lab-date"
                            placeholder="Select return date"
                            value="<?= reservationEscape($returnDate); ?>"
                            autocomplete="off"
                            readonly
                            required
                        >
                        <small class="text-muted">Maximum reservation period: 14 working days, excluding closed days.</small>
                    </div>

                    <div class="col-md-6">
                        <label for="returnTime" class="form-label">Return Time <span class="text-danger">*</span></label>
                        <input type="text" name="return_time" id="returnTime" class="form-control js-time-picker" value="<?= reservationEscape($returnTime); ?>" placeholder="Select return time" autocomplete="off" required disabled>
                        <small class="text-muted" id="returnTimeHint" aria-live="polite"></small>
                    </div>

                    <div class="col-md-12">
                        <label for="purpose" class="form-label">Research Purpose <span class="text-danger">*</span></label>
                        <textarea
                            name="purpose"
                            id="purpose"
                            class="form-control"
                            rows="4"
                            maxlength="2000"
                            placeholder="Explain why you need this equipment..."
                            required
                        ><?= reservationEscape($purpose); ?></textarea>
                    </div>

                    <div class="col-md-12">
                        <div class="form-check">
                            <input
                                class="form-check-input"
                                type="checkbox"
                                name="agree"
                                value="1"
                                id="agree"
                                <?= $agreed ? 'checked' : ''; ?>
                                required
                            >
                            <label class="form-check-label" for="agree">
                                I agree to follow the laboratory equipment usage guidelines.
                            </label>
                        </div>
                    </div>

                    <div class="col-md-12">
                        <button type="submit" class="btn btn-labnexa">
                            <i class="bi bi-send me-1"></i>
                            Submit Reservation Request
                        </button>

                        <a href="browse_equipment.php" class="btn btn-outline-secondary ms-2">
                            Cancel
                        </a>
                    </div>

                </div>
            </form>
        <?php endif; ?>

    </div>
</div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
(function () {
    const pickupDate = document.getElementById('pickupDate');
    const returnDate = document.getElementById('returnDate');
    const pickupTime = document.getElementById('pickupTime');
    const returnTime = document.getElementById('returnTime');
    const form = document.getElementById('reservationForm');
    if (!pickupDate || !returnDate || !pickupTime || !returnTime || !form || typeof flatpickr === 'undefined') return;

    const today = '<?= reservationEscape($todayString); ?>';
    const latestPickupDate = '<?= reservationEscape($latestPickupDateString); ?>';
    const nowTime = '<?= reservationEscape(date('H:i')); ?>';
    const operatingDays = <?= json_encode($operatingDays, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
    const defaultOpen = '07:30';
    const defaultClose = '17:00';
    let pickupPicker, returnPicker;
    let pickupTimePicker, returnTimePicker;

    // Time picker: minute-by-minute selection, limited to the selected date's
    // actual opening hours. This is a continuous time range, not fixed slots.
    function createTimePicker(input) {
        return flatpickr(input, {
            enableTime: true,
            noCalendar: true,
            dateFormat: 'H:i',
            altInput: true,
            altFormat: 'h:i K',
            time_24hr: false,
            minuteIncrement: 1,
            allowInput: false,
            disableMobile: true
        });
    }
    pickupTimePicker = createTimePicker(pickupTime);
    returnTimePicker = createTimePicker(returnTime);

    function localDateString(date) {
        return `${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;
    }
    function isSunday(dateString) {
        const p=dateString.split('-').map(Number);
        return new Date(p[0],p[1]-1,p[2]).getDay()===0;
    }
    function scheduleFor(dateString) {
        if (!dateString) return {open:false,kind:'closed'};
        const item=operatingDays[dateString];
        if (item && item.type==='Closed') return {open:false,kind:'closed',reason:item.title ? `Closed: ${item.title}` : 'Laboratory closed'};
        if (item && item.type==='Open') return {open:true,kind:'special',start:item.open,end:item.close,title:item.title || 'Special opening'};
        if (isSunday(dateString)) return {open:false,kind:'closed',reason:'Sunday - laboratory closed'};
        return {open:true,kind:'working',start:defaultOpen,end:defaultClose,title:'Regular working day'};
    }
    function isOpenDate(dateString) { return scheduleFor(dateString).open; }
    function isDateDisabled(date, isPickup) {
        const d=localDateString(date);
        return d<today || (isPickup && d>latestPickupDate) || !isOpenDate(d);
    }
    function markCalendarDay(_dObj, _dStr, _fp, dayElem) {
        const dateString=localDateString(dayElem.dateObj);
        const schedule=scheduleFor(dateString);
        dayElem.classList.remove('lab-open-day','lab-special-open-day','lab-closed-day');
        if (dateString < today) return;
        if (schedule.kind==='working') {
            dayElem.classList.add('lab-open-day');
            dayElem.title='Working day: 7:30 AM – 5:00 PM';
        } else if (schedule.kind==='special') {
            dayElem.classList.add('lab-special-open-day');
            dayElem.title=`${schedule.title}: ${formatTime(schedule.start)} – ${formatTime(schedule.end)}`;
        } else {
            dayElem.classList.add('lab-closed-day');
            dayElem.title=schedule.reason || 'Laboratory closed';
        }
    }
    function formatTime(value) {
        if(!value) return '';
        const [h,m]=value.split(':').map(Number);
        return `${h%12||12}:${String(m).padStart(2,'0')} ${h>=12?'PM':'AM'}`;
    }
    function toMinutes(value) {
        const [h,m]=value.split(':').map(Number);
        return h*60+m;
    }
    function fromMinutes(value) {
        return `${String(Math.floor(value/60)).padStart(2,'0')}:${String(value%60).padStart(2,'0')}`;
    }
    function setTimeBounds(input,dateString,label) {
        const schedule=scheduleFor(dateString);
        const timePicker = input === pickupTime ? pickupTimePicker : returnTimePicker;
        if (!dateString || !schedule.open) {
            if (timePicker) {
                timePicker.clear();
                timePicker.set('minTime', null);
                timePicker.set('maxTime', null);
                if (timePicker.altInput) timePicker.altInput.disabled = true;
            }
            input.disabled=true;
            input.value='';
            const hint=document.getElementById(label==='Pickup'?'pickupTimeHint':'returnTimeHint');
            if(hint) hint.textContent=dateString ? 'The laboratory is closed on this date.' : 'Select a date to view available times.';
            return;
        }

        let min=schedule.start;
        const max=schedule.end;
        if(label==='Pickup' && dateString===today && nowTime>min) min=nowTime;
        if(label==='Return' && pickupDate.value===dateString && pickupTime.value) {
            const afterPickup=fromMinutes(toMinutes(pickupTime.value)+1);
            if(afterPickup>min) min=afterPickup;
        }

        if(toMinutes(min)>toMinutes(max)) {
            if (timePicker) timePicker.clear();
            input.disabled=true;
            if (timePicker && timePicker.altInput) timePicker.altInput.disabled=true;
            const hint=document.getElementById(label==='Pickup'?'pickupTimeHint':'returnTimeHint');
            if(hint) hint.textContent='No available times remain within the laboratory opening hours for this date.';
            return;
        }

        input.disabled=false;
        if (timePicker) {
            timePicker.set('minTime', min);
            timePicker.set('maxTime', max);
            if (timePicker.altInput) timePicker.altInput.disabled=false;
            if(input.value && (input.value<min || input.value>max)) timePicker.clear();
        }
        const hint=document.getElementById(label==='Pickup'?'pickupTimeHint':'returnTimeHint');
        if(hint) hint.textContent=`Available time: ${formatTime(min)} – ${formatTime(max)} (every minute).`;
    }
    function maxWorkingDate(startDate) {
        let d=new Date(startDate+'T12:00:00'), count=0;
        for(let i=0;i<120;i++){
            const ds=localDateString(d);
            if(isOpenDate(ds)) count++;
            if(count===14) return ds;
            d.setDate(d.getDate()+1);
        }
        return localDateString(d);
    }
    function countWorkingDays(startDate,endDate) {
        let d=new Date(startDate+'T12:00:00'), end=new Date(endDate+'T12:00:00'), count=0;
        while(d<=end){if(isOpenDate(localDateString(d)))count++;d.setDate(d.getDate()+1);}
        return count;
    }
    function updateReturnPicker() {
        if (!pickupDate.value) {
            returnPicker.set('minDate',today);
            returnPicker.set('maxDate',null);
        } else {
            returnPicker.set('minDate',pickupDate.value);
            returnPicker.set('maxDate',maxWorkingDate(pickupDate.value));
        }
        if(returnDate.value && pickupDate.value && returnDate.value<pickupDate.value) returnPicker.clear();
        setTimeBounds(returnTime,returnDate.value,'Return');
    }

    const commonPickerOptions={dateFormat:'Y-m-d',minDate:today,disable:[date=>isDateDisabled(date,false)],onDayCreate:markCalendarDay};
    pickupPicker=flatpickr(pickupDate,{...commonPickerOptions,maxDate:latestPickupDate,disable:[date=>isDateDisabled(date,true)],onChange:(dates,dateStr)=>{
        setTimeBounds(pickupTime,dateStr,'Pickup');
        if(returnDate.value && countWorkingDays(dateStr,returnDate.value)>14) returnPicker.clear();
        updateReturnPicker();
    }});
    returnPicker=flatpickr(returnDate,{...commonPickerOptions,onChange:(dates,dateStr)=>setTimeBounds(returnTime,dateStr,'Return')});

    pickupTime.addEventListener('change',()=>setTimeBounds(returnTime,returnDate.value,'Return'));
    setTimeBounds(pickupTime,pickupDate.value,'Pickup');
    setTimeBounds(returnTime,returnDate.value,'Return');
    updateReturnPicker();

    form.addEventListener('submit',function(event){
        const pickup=pickupDate.value, returned=returnDate.value, startTime=pickupTime.value, endTime=returnTime.value;
        if(!pickup||!returned||!startTime||!endTime){alert('Please select pickup and return dates and times.');event.preventDefault();return;}
        if(pickup<today||pickup>latestPickupDate){alert('Pickup date must be within the next 3 open laboratory working days. Sundays and closed holidays are excluded.');event.preventDefault();return;}
        const ps=scheduleFor(pickup), rs=scheduleFor(returned);
        if(!ps.open||!rs.open){alert('Pickup and return dates must be laboratory working days.');event.preventDefault();return;}
        if(startTime<ps.start||startTime>ps.end||endTime<rs.start||endTime>rs.end){alert('Please choose times within the laboratory opening hours for the selected dates.');event.preventDefault();return;}
        if(returned<pickup){alert('Return date cannot be earlier than pickup date.');event.preventDefault();return;}
        const start=new Date(pickup+'T'+startTime+':00'), end=new Date(returned+'T'+endTime+':00');
        if(start<new Date()){alert('Pickup date and time cannot be in the past.');event.preventDefault();return;}
        if(end<=start){alert('Return date and time must be later than pickup date and time.');event.preventDefault();return;}
        if(countWorkingDays(pickup,returned)>14){alert('A reservation can cover a maximum of 14 working days, excluding Sundays and closed dates.');event.preventDefault();}
    });
})();
</script>

<?php include 'dashboard_footer.php'; ?>
