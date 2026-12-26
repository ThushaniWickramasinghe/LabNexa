
<?php
/**
 * LabNexa - Request a Reservation
 * Equipment and reservation dates/times are selected on Browse Equipment.
 * They cannot be changed on this page.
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
require_once 'reservation_hold_functions.php';

$db = dbConn();
$db->query("SET time_zone = '+05:30'");

labnexaReleaseExpiredEquipmentHolds($db);

$userId = (int)$_SESSION['USERID'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =====================================================
   HELPER FUNCTIONS
===================================================== */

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

function reservationIsWithinOperatingHours(
    string $time,
    string $opening,
    string $closing
): bool {
    return $time >= $opening && $time <= $closing;
}

/* =====================================================
   EQUIPMENT IMAGE PATH
===================================================== */

function reservationEquipmentImagePath(?string $storedImage): string
{
    $defaultImage = '../system/assets/images/default-equipment.png';

    $storedImage = trim((string)$storedImage);

    if ($storedImage === '') {
        return $defaultImage;
    }

    if (filter_var($storedImage, FILTER_VALIDATE_URL)) {
        $scheme = strtolower(
            (string)parse_url($storedImage, PHP_URL_SCHEME)
        );

        if (in_array($scheme, ['http', 'https'], true)) {
            return $storedImage;
        }

        return $defaultImage;
    }

    $storedImage = str_replace('\\', '/', $storedImage);
    $storedImage = strtok($storedImage, '?#');
    $storedImage = ltrim($storedImage, '/');

    $fileName = basename($storedImage);

    if ($fileName === '' || $fileName === '.' || $fileName === '..') {
        return $defaultImage;
    }

    return '../system/uploads/equipment/' . rawurlencode($fileName);
}

/* =====================================================
   CURRENT DATE
===================================================== */

$today = new DateTimeImmutable(
    'today',
    new DateTimeZone('Asia/Colombo')
);

$todayString = $today->format('Y-m-d');

/* =====================================================
   LOAD OPERATING CALENDAR
===================================================== */

$operatingDays = [];
$operatingCalendarReady = false;

$tableCheck = $db->query("SHOW TABLES LIKE 'lab_operating_days'");

if ($tableCheck && $tableCheck->num_rows > 0) {

    $operatingCalendarReady = true;

    $calendarResult = $db->query("
        SELECT
            OperatingDate,
            DayType,
            Title,
            OpenTime,
            CloseTime
        FROM lab_operating_days
    ");

    if ($calendarResult) {
        while ($calendarRow = $calendarResult->fetch_assoc()) {

            $operatingDays[$calendarRow['OperatingDate']] = [
                'type' => $calendarRow['DayType'],
                'title' => $calendarRow['Title'],
                'open' => $calendarRow['OpenTime']
                    ? substr($calendarRow['OpenTime'], 0, 5)
                    : null,
                'close' => $calendarRow['CloseTime']
                    ? substr($calendarRow['CloseTime'], 0, 5)
                    : null,
            ];
        }
    }
}

/* =====================================================
   CALCULATE PICKUP BOOKING WINDOW
===================================================== */

function reservationLatestPickupWorkingDate(
    string $reservationDate,
    array $operatingDays
): string {

    $day = new DateTimeImmutable(
        $reservationDate,
        new DateTimeZone('Asia/Colombo')
    );

    $count = 0;

    for ($i = 0; $i < 90; $i++) {

        $day = $day->modify('+1 day');
        $date = $day->format('Y-m-d');

        if (isset($operatingDays[$date])) {
            $isOpen = ($operatingDays[$date]['type'] === 'Open');
        } else {
            $isOpen = ((int)$day->format('N') !== 7);
        }

        if ($isOpen) {
            $count++;

            if ($count === 3) {
                return $date;
            }
        }
    }

    return $day->format('Y-m-d');
}

/* =====================================================
   GET OPERATING HOURS FOR A DATE
===================================================== */

function reservationOperatingHours(
    string $date,
    array $operatingDays
): array {

    if (isset($operatingDays[$date])) {

        $exception = $operatingDays[$date];

        if ($exception['type'] === 'Closed') {

            $label = trim((string)($exception['title'] ?? ''));

            return [
                'open' => false,
                'start' => null,
                'end' => null,
                'reason' => $label !== ''
                    ? 'The laboratory is closed on this date (' . $label . ').'
                    : 'The laboratory is closed on this date.'
            ];
        }

        return [
            'open' => true,
            'start' => $exception['open'],
            'end' => $exception['close'],
            'reason' => ''
        ];
    }

    $day = new DateTimeImmutable(
        $date,
        new DateTimeZone('Asia/Colombo')
    );

    if ((int)$day->format('N') === 7) {
        return [
            'open' => false,
            'start' => null,
            'end' => null,
            'reason' => 'The laboratory is closed on Sundays unless the administrator has marked this Sunday as open.'
        ];
    }

    return [
        'open' => true,
        'start' => '07:30',
        'end' => '17:00',
        'reason' => ''
    ];
}

$latestPickupDateString = reservationLatestPickupWorkingDate(
    $todayString,
    $operatingDays
);

/* =====================================================
   COUNT OPEN WORKING DAYS
===================================================== */

function reservationWorkingDaysCount(
    string $startDate,
    string $endDate,
    array $operatingDays
): int {

    $start = new DateTimeImmutable(
        $startDate,
        new DateTimeZone('Asia/Colombo')
    );

    $end = new DateTimeImmutable(
        $endDate,
        new DateTimeZone('Asia/Colombo')
    );

    if ($end < $start) {
        return 0;
    }

    $count = 0;

    for (
        $day = $start;
        $day <= $end;
        $day = $day->modify('+1 day')
    ) {

        $hours = reservationOperatingHours(
            $day->format('Y-m-d'),
            $operatingDays
        );

        if ($hours['open']) {
            $count++;
        }
    }

    return $count;
}

/* =====================================================
   GET FOURTEENTH WORKING DATE
===================================================== */

function reservationFourteenthWorkingDate(
    string $startDate,
    array $operatingDays
): string {

    $day = new DateTimeImmutable(
        $startDate,
        new DateTimeZone('Asia/Colombo')
    );

    $count = 0;

    for ($i = 0; $i < 90; $i++, $day = $day->modify('+1 day')) {

        if (
            reservationOperatingHours(
                $day->format('Y-m-d'),
                $operatingDays
            )['open']
        ) {
            $count++;
        }

        if ($count >= 14) {
            return $day->format('Y-m-d');
        }
    }

    return $day->format('Y-m-d');
}

/* =====================================================
   GET EQUIPMENT ID
===================================================== */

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

/* =====================================================
   VERIFY TEMPORARY HOLD
===================================================== */

$holdToken = trim(
    (string)($_GET['hold_token'] ?? $_POST['hold_token'] ?? '')
);

if (
    $holdToken === '' ||
    empty($_SESSION['labnexa_equipment_hold_token']) ||
    !hash_equals(
        (string)$_SESSION['labnexa_equipment_hold_token'],
        $holdToken
    )
) {

    $_SESSION['browse_message'] =
        'Please select an available device and reservation period again.';

    header('Location: browse_equipment.php');
    exit();
}

$holdStmt = $db->prepare("
    SELECT
        HoldId,
        EquipmentId,
        UserId,
        PickupDate,
        PickupTime,
        ReturnDate,
        ReturnTime,
        HoldToken,
        ExpiresAt
    FROM equipment_reservation_holds
    WHERE EquipmentId = ?
      AND UserId = ?
      AND HoldToken = ?
      AND ExpiresAt > NOW()
    LIMIT 1
");

$holdStmt->bind_param('iis', $equipmentId, $userId, $holdToken);
$holdStmt->execute();

$activeHold = $holdStmt->get_result()->fetch_assoc();

$holdStmt->close();

if (!$activeHold) {

    unset($_SESSION['labnexa_equipment_hold_token']);

    $_SESSION['browse_message'] =
        'Your 10-minute equipment hold has expired. Please search again.';

    header('Location: browse_equipment.php');
    exit();
}

$holdValid = true;

$pickupDate = $activeHold['PickupDate'];
$pickupTime = substr($activeHold['PickupTime'], 0, 5);

$returnDate = $activeHold['ReturnDate'];
$returnTime = substr($activeHold['ReturnTime'], 0, 5);

/* =====================================================
   LOAD SELECTED EQUIPMENT
===================================================== */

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
$purpose = '';
$agreed = false;

/* =====================================================
   CURRENT FINE RATE
===================================================== */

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

/* =====================================================
   HANDLE RESERVATION SUBMISSION
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postedToken = $_POST['csrf_token'] ?? '';

    $postedHoldToken = trim(
        (string)($_POST['hold_token'] ?? '')
    );

    if (
        $postedHoldToken === '' ||
        !hash_equals($holdToken, $postedHoldToken)
    ) {
        $errors[] =
            'The equipment hold could not be verified. Please start again from Browse Equipment.';
    }

    // Always use dates and times from the verified temporary hold.
    $pickupDate = $activeHold['PickupDate'];
    $pickupTime = substr($activeHold['PickupTime'], 0, 5);

    $returnDate = $activeHold['ReturnDate'];
    $returnTime = substr($activeHold['ReturnTime'], 0, 5);

    $purpose = trim($_POST['purpose'] ?? '');
    $agreed = isset($_POST['agree']) && $_POST['agree'] === '1';

    if (
        !hash_equals(
            $_SESSION['csrf_token'],
            (string)$postedToken
        )
    ) {
        $errors[] =
            "Your session validation failed. Please refresh the page and try again.";
    }

    if (
        $pickupDate === '' ||
        !reservationValidDate($pickupDate)
    ) {
        $errors[] = "Please select a valid pickup date.";

    } elseif (
        $pickupDate < $todayString ||
        $pickupDate > $latestPickupDateString
    ) {
        $errors[] =
            "The pickup date must be within the next 3 open laboratory working days. Sundays and closed holidays are excluded.";
    }

    if (
        $pickupTime === '' ||
        !reservationValidTime($pickupTime)
    ) {
        $errors[] = "Please select a valid pickup time.";
    }

    if (
        $returnDate === '' ||
        !reservationValidDate($returnDate)
    ) {
        $errors[] = "Please select a valid return date.";
    }

    if (
        $returnTime === '' ||
        !reservationValidTime($returnTime)
    ) {
        $errors[] = "Please select a valid return time.";
    }

    if ($purpose === '') {

        $errors[] = "Please enter the purpose for using this equipment.";

    } elseif (
        (function_exists('mb_strlen')
            ? mb_strlen($purpose)
            : strlen($purpose)) > 2000
    ) {
        $errors[] = "The purpose must not exceed 2,000 characters.";
    }

    if (!$agreed) {
        $errors[] =
            "Please confirm that you agree to follow the equipment usage guidelines.";
    }

    /* Validate pickup and return datetime */

    $pickupDateTime = null;
    $returnDateTime = null;

    if (
        reservationValidDate($pickupDate) &&
        reservationValidTime($pickupTime)
    ) {
        $pickupDateTime = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            $pickupDate . ' ' . $pickupTime,
            new DateTimeZone('Asia/Colombo')
        );
    }

    if (
        reservationValidDate($returnDate) &&
        reservationValidTime($returnTime)
    ) {
        $returnDateTime = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            $returnDate . ' ' . $returnTime,
            new DateTimeZone('Asia/Colombo')
        );
    }

    $currentDateTime = new DateTimeImmutable(
        'now',
        new DateTimeZone('Asia/Colombo')
    );

    if (
        $pickupDateTime &&
        $pickupDateTime < $currentDateTime
    ) {
        $errors[] =
            "The pickup date and time cannot be in the past. Select a future pickup time.";
    }

    if (
        $pickupDateTime &&
        $returnDateTime &&
        $returnDateTime <= $pickupDateTime
    ) {
        $errors[] =
            "The return date and time must be later than the pickup date and time.";
    }

    /* Validate maximum 14 working days */

    if (
        reservationValidDate($pickupDate) &&
        reservationValidDate($returnDate)
    ) {

        $pickupDay = new DateTimeImmutable(
            $pickupDate,
            new DateTimeZone('Asia/Colombo')
        );

        $returnDay = new DateTimeImmutable(
            $returnDate,
            new DateTimeZone('Asia/Colombo')
        );

        if ($returnDay < $pickupDay) {

            $errors[] =
                "The return date cannot be earlier than the pickup date.";

        } else {

            $workingDays = reservationWorkingDaysCount(
                $pickupDate,
                $returnDate,
                $operatingDays
            );

            if ($workingDays > 14) {
                $errors[] =
                    "A reservation can be made for a maximum of 14 laboratory working days, excluding Sundays and dates marked closed in the operating calendar.";
            }
        }
    }

    /* Validate operating days and hours */

    if ($operatingCalendarReady) {

        if (reservationValidDate($pickupDate)) {

            $pickupHours = reservationOperatingHours(
                $pickupDate,
                $operatingDays
            );

            if (!$pickupHours['open']) {

                $errors[] =
                    'Pickup date is unavailable. ' . $pickupHours['reason'];

            } elseif (
                reservationValidTime($pickupTime) &&
                !reservationIsWithinOperatingHours(
                    $pickupTime,
                    $pickupHours['start'],
                    $pickupHours['end']
                )
            ) {

                $errors[] =
                    'Please select a pickup time between ' .
                    date('g:i A', strtotime($pickupHours['start'])) .
                    ' and ' .
                    date('g:i A', strtotime($pickupHours['end'])) .
                    '.';
            }
        }

        if (reservationValidDate($returnDate)) {

            $returnHours = reservationOperatingHours(
                $returnDate,
                $operatingDays
            );

            if (!$returnHours['open']) {

                $errors[] =
                    'Return date is unavailable. ' . $returnHours['reason'];

            } elseif (
                reservationValidTime($returnTime) &&
                !reservationIsWithinOperatingHours(
                    $returnTime,
                    $returnHours['start'],
                    $returnHours['end']
                )
            ) {

                $errors[] =
                    'Please select a return time between ' .
                    date('g:i A', strtotime($returnHours['start'])) .
                    ' and ' .
                    date('g:i A', strtotime($returnHours['end'])) .
                    '.';
            }
        }

    } else {

        $errors[] =
            'The laboratory operating calendar has not been configured. Please contact the administrator.';
    }

    /* =================================================
       SAVE RESERVATION
    ================================================= */

    if (!$errors) {

        try {

            $db->begin_transaction();

            /* Lock equipment row */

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
                throw new RuntimeException(
                    "The selected equipment could not be found."
                );
            }

            if ($lockedEquipment['AvailabilityStatus'] !== 'Reserved') {
                throw new RuntimeException(
                    "Your temporary equipment hold is no longer active. Please search again."
                );
            }

            /* Verify temporary hold again inside transaction */

            $verifyHoldStmt = $db->prepare("
                SELECT HoldId
                FROM equipment_reservation_holds
                WHERE EquipmentId = ?
                  AND UserId = ?
                  AND HoldToken = ?
                  AND ExpiresAt > NOW()
                FOR UPDATE
            ");

            $verifyHoldStmt->bind_param(
                'iis',
                $equipmentId,
                $userId,
                $holdToken
            );

            $verifyHoldStmt->execute();

            $verifiedHold = $verifyHoldStmt->get_result()->fetch_assoc();

            $verifyHoldStmt->close();

            if (!$verifiedHold) {
                throw new RuntimeException(
                    "Your 10-minute equipment hold has expired. Please search again."
                );
            }

            /*
             * The current user's verified token must be the only active hold
             * for this equipment. This guards against inconsistent duplicate
             * hold rows.
             */
            $otherHoldStmt = $db->prepare("
                SELECT HoldId
                FROM equipment_reservation_holds
                WHERE EquipmentId = ?
                  AND ExpiresAt > NOW()
                  AND HoldId <> ?
                LIMIT 1
                FOR UPDATE
            ");

            $verifiedHoldId = (int)$verifiedHold['HoldId'];
            $otherHoldStmt->bind_param(
                'ii',
                $equipmentId,
                $verifiedHoldId
            );
            $otherHoldStmt->execute();
            $otherActiveHold = $otherHoldStmt->get_result()->fetch_assoc();
            $otherHoldStmt->close();

            if ($otherActiveHold) {
                throw new RuntimeException(
                    "This equipment is currently held by another user. Please return to Browse Equipment and try again."
                );
            }

            /* Check reservation conflicts */

            $conflictStmt = $db->prepare("
                SELECT ReservationId
                FROM reservations
                WHERE EquipmentId = ?
                  AND Status IN ('Pending', 'Approved', 'Handed Over', 'Overdue')
                  AND CONCAT(
                        StartDate,
                        ' ',
                        COALESCE(PickupTime, '00:00:00')
                      ) < ?
                  AND CONCAT(
                        EndDate,
                        ' ',
                        COALESCE(ReturnTime, '23:59:59')
                      ) > ?
                LIMIT 1
                FOR UPDATE
            ");

            $requestedReturn =
                $returnDate . ' ' . $returnTime . ':00';

            $requestedPickup =
                $pickupDate . ' ' . $pickupTime . ':00';

            $conflictStmt->bind_param(
                "iss",
                $equipmentId,
                $requestedReturn,
                $requestedPickup
            );

            $conflictStmt->execute();

            $reservationConflict =
                $conflictStmt->get_result()->fetch_assoc();

            $conflictStmt->close();

            if ($reservationConflict) {
                throw new RuntimeException(
                    "This equipment already has a reservation during the selected date and time range. Please choose another period."
                );
            }

            /* Check maintenance periods */

            $maintenanceStmt = $db->prepare("
                SELECT MaintenanceId
                FROM maintenance
                WHERE EquipmentId = ?
                  AND Status = 'In Progress'
                  AND StartDate <= ?
                  AND (
                        EndDate IS NULL
                        OR EndDate >= ?
                      )
                LIMIT 1
                FOR UPDATE
            ");

            $maintenanceStmt->bind_param(
                "iss",
                $equipmentId,
                $returnDate,
                $pickupDate
            );

            $maintenanceStmt->execute();

            $maintenanceConflict =
                $maintenanceStmt->get_result()->fetch_assoc();

            $maintenanceStmt->close();

            if ($maintenanceConflict) {
                throw new RuntimeException(
                    "This equipment is scheduled for maintenance during the selected period. Please choose another date."
                );
            }

            /* Create Pending reservation */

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
                throw new RuntimeException(
                    "Unable to prepare the reservation request."
                );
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

                $insertError = $insertStmt->error;
                $insertStmt->close();

                throw new RuntimeException(
                    "Your reservation request could not be saved: " . $insertError
                );
            }

            $newReservationId = (int)$insertStmt->insert_id;

            $insertStmt->close();

            /* Get user full name */

            $userNameStmt = $db->prepare("
                SELECT FirstName, LastName
                FROM users
                WHERE UserId = ?
                LIMIT 1
            ");

            if (!$userNameStmt) {
                throw new RuntimeException(
                    'Unable to retrieve the reservation user details: ' . $db->error
                );
            }

            $userNameStmt->bind_param("i", $userId);
            $userNameStmt->execute();

            $reservationUser = $userNameStmt->get_result()->fetch_assoc();

            $userNameStmt->close();

            if (!$reservationUser) {
                throw new RuntimeException(
                    'Unable to identify the user who submitted this reservation.'
                );
            }

            $userFullName = trim(
                ($reservationUser['FirstName'] ?? '') . ' ' .
                ($reservationUser['LastName'] ?? '')
            );

            if ($userFullName === '') {
                $userFullName = 'A registered user';
            }

            /* Create admin reservation notification */

            $notificationType = 'Reservation';
            $notificationTitle = 'New Equipment Reservation';

            $notificationMessage =
                $userFullName .
                ' has submitted a reservation request for ' .
                $equipment['EquipmentName'] .
                '. Reservation ID: ' .
                $newReservationId . '.';

            $adminNotificationStmt = $db->prepare("
                INSERT INTO admin_notifications
                (
                    MaintenanceId,
                    ReservationId,
                    NotificationType,
                    Title,
                    Message,
                    IsRead,
                    CreatedAt
                )
                VALUES (NULL, ?, ?, ?, ?, 0, NOW())
            ");

            if (!$adminNotificationStmt) {
                throw new RuntimeException(
                    'Unable to prepare the admin notification: ' . $db->error
                );
            }

            $adminNotificationStmt->bind_param(
                "isss",
                $newReservationId,
                $notificationType,
                $notificationTitle,
                $notificationMessage
            );

            if (!$adminNotificationStmt->execute()) {

                $notificationError = $adminNotificationStmt->error;
                $adminNotificationStmt->close();

                throw new RuntimeException(
                    'Unable to create the admin notification: ' . $notificationError
                );
            }

            $adminNotificationStmt->close();

            /* Consume temporary hold */

            $consumeHoldStmt = $db->prepare("
                DELETE FROM equipment_reservation_holds
                WHERE EquipmentId = ?
                  AND UserId = ?
                  AND HoldToken = ?
                  AND ExpiresAt > NOW()
            ");

            $consumeHoldStmt->bind_param(
                'iis',
                $equipmentId,
                $userId,
                $holdToken
            );

            $consumeHoldStmt->execute();

            if ($consumeHoldStmt->affected_rows !== 1) {

                $consumeHoldStmt->close();

                throw new RuntimeException(
                    'Your equipment hold expired before submission. Please search again.'
                );
            }

            $consumeHoldStmt->close();

            /* Commit reservation and notification together */

            $db->commit();

            unset($_SESSION['labnexa_equipment_hold_token']);

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header("Location: my_reservations.php?request_submitted=1");
            exit();

        } catch (Throwable $e) {

            try {
                $db->rollback();
            } catch (Throwable $rollbackError) {
                // Preserve the original error.
            }

            $errors[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : "An unexpected error occurred while submitting your reservation. Please try again.";
        }
    }
}

/* =====================================================
   REFRESH EQUIPMENT DETAILS
===================================================== */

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

$imagePath = reservationEquipmentImagePath(
    $equipment['EquipmentImage'] ?? ''
);

$pickupTimeDisplay = date('h:i A', strtotime($pickupTime));
$returnTimeDisplay = date('h:i A', strtotime($returnTime));

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>
    .reservation-page {
        max-width: 1250px;
        margin: 0 auto;
        padding: 26px;
        color: #334155;
    }

    /* DARK BLUE HEADER */

    .reservation-banner {
        background: linear-gradient(120deg, #102b50 0%, #174b7d 100%);
        border-radius: 14px;
        padding: 27px 30px;
        margin-bottom: 25px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        color: #fff;
        box-shadow: 0 5px 16px rgba(16, 43, 80, .13);
    }

    .reservation-banner-left {
        display: flex;
        align-items: center;
        gap: 18px;
    }

    .reservation-banner-icon {
        width: 57px;
        height: 57px;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255,255,255,.13);
        border: 1px solid rgba(255,255,255,.18);
        border-radius: 13px;
        font-size: 25px;
        color: #fff;
    }

    .reservation-banner-label {
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 1.5px;
        color: #b9d9f7;
        margin-bottom: 6px;
    }

    .reservation-banner-title {
        font-size: 26px;
        font-weight: 700;
        color: #fff;
        margin: 0 0 6px;
    }

    .reservation-banner-subtitle {
        font-size: 13px;
        color: #d6e5f4;
        margin: 0;
        line-height: 1.5;
    }

    .reservation-banner-right {
        text-align: right;
        flex-shrink: 0;
    }

    .reservation-banner-status {
        display: inline-block;
        background: rgba(255,255,255,.14);
        border: 1px solid rgba(255,255,255,.22);
        color: #fff;
        border-radius: 20px;
        padding: 7px 13px;
        font-size: 12px;
        font-weight: 600;
        margin-bottom: 10px;
    }

    .reservation-banner-reference {
        color: #d6e5f4;
        font-size: 12px;
    }

    /* CARDS */

    .reservation-card {
        background: #fff;
        border: 1px solid #e5ebf2;
        border-radius: 13px;
        padding: 25px;
        margin-bottom: 22px;
        box-shadow: 0 3px 12px rgba(16,42,67,.04);
    }

    .reservation-section-title {
        display: flex;
        align-items: center;
        gap: 11px;
        color: #102a43;
        font-size: 17px;
        font-weight: 700;
        padding-bottom: 15px;
        border-bottom: 1px solid #edf1f5;
        margin: 0 0 20px;
    }

    .section-number {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 31px;
        height: 31px;
        flex-shrink: 0;
        border-radius: 9px;
        background: #eaf2fb;
        color: #1769aa;
        font-size: 14px;
        font-weight: 700;
    }

    /* EQUIPMENT */

    .equipment-summary {
        display: flex;
        gap: 25px;
        align-items: center;
    }

    .equipment-summary-image {
        width: 205px;
        height: 175px;
        flex-shrink: 0;
        object-fit: contain;
        border-radius: 12px;
        background: #f5f8fc;
        padding: 12px;
        border: 1px solid #e8edf3;
    }

    .equipment-summary-content {
        min-width: 0;
        flex: 1;
    }

    .equipment-summary-title {
        color: #102a43;
        font-size: 21px;
        font-weight: 700;
        margin-bottom: 9px;
    }

    .equipment-category {
        display: inline-block;
        padding: 5px 11px;
        background: #edf5ff;
        color: #1769aa;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        margin-bottom: 10px;
    }

    .equipment-description {
        color: #71869d;
        font-size: 14px;
        line-height: 1.7;
        margin-bottom: 12px;
    }

    .equipment-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 12px 24px;
        font-size: 13px;
        color: #536b82;
    }

    .equipment-meta i {
        color: #1769aa;
        margin-right: 5px;
    }

    .equipment-available {
        display: inline-flex;
        align-items: center;
        gap: 5px;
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

    /* SCHEDULE */

    .schedule-intro {
        color: #71869d;
        font-size: 13px;
        margin-top: -9px;
        margin-bottom: 20px;
    }

    .schedule-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }

    .schedule-box {
        background: #f8fafc;
        border: 1px solid #e5ebf2;
        border-radius: 12px;
        padding: 21px;
    }

    .schedule-box.pickup-box {
        border-top: 3px solid #1769aa;
    }

    .schedule-box.return-box {
        border-top: 3px solid #15966b;
    }

    .schedule-box-heading {
        display: flex;
        align-items: center;
        gap: 9px;
        color: #102a43;
        font-size: 15px;
        font-weight: 700;
        margin-bottom: 20px;
    }

    .schedule-box-heading i {
        font-size: 19px;
        color: #1769aa;
    }

    .return-box .schedule-box-heading i {
        color: #15966b;
    }

    .schedule-field {
        margin-bottom: 13px;
    }

    .schedule-field:last-child {
        margin-bottom: 0;
    }

    .schedule-field label {
        display: block;
        font-size: 12px;
        font-weight: 600;
        color: #71869d;
        margin-bottom: 6px;
    }

    .schedule-input-wrap {
        position: relative;
    }

    .schedule-input-wrap i {
        position: absolute;
        left: 13px;
        top: 50%;
        transform: translateY(-50%);
        color: #1769aa;
        z-index: 2;
    }

    .schedule-input {
        width: 100%;
        height: 48px;
        padding: 10px 12px 10px 39px;
        border: 1px solid #dce5ed;
        border-radius: 8px;
        background: #fff;
        color: #102a43;
        font-size: 14px;
        font-weight: 600;
        outline: none;
        cursor: default;
    }

    .schedule-note {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        margin-top: 16px;
        padding: 11px 13px;
        background: #edf5ff;
        border-radius: 8px;
        color: #476985;
        font-size: 12px;
        line-height: 1.5;
    }

    .schedule-note i {
        color: #1769aa;
        margin-top: 1px;
    }

    /* FINE POLICY */

    .fine-policy {
        display: flex;
        align-items: flex-start;
        gap: 13px;
        background: #eff7ff;
        border: 1px solid #d8eaff;
        border-radius: 11px;
        padding: 17px 19px;
        margin-bottom: 22px;
    }

    .fine-policy-icon {
        width: 39px;
        height: 39px;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 9px;
        background: #dceeff;
        color: #1769aa;
        font-size: 19px;
    }

    .fine-policy-title {
        color: #174a73;
        font-weight: 700;
        font-size: 14px;
        margin-bottom: 5px;
    }

    .fine-policy-text {
        color: #536b82;
        font-size: 13px;
        line-height: 1.7;
        margin: 0 0 5px;
    }

    .fine-policy-rate {
        color: #123d73;
        font-weight: 700;
    }

    /* PURPOSE */

    .purpose-section {
        margin-top: 5px;
    }

    .reservation-page .form-label {
        color: #34495e;
        font-size: 14px;
        font-weight: 700;
        margin-bottom: 8px;
    }

    .reservation-page .form-control {
        border: 1px solid #dce5ed;
        border-radius: 8px;
        padding: 12px 14px;
        font-size: 14px;
    }

    .reservation-page .form-control:focus {
        border-color: #1769aa;
        box-shadow: 0 0 0 3px rgba(23,105,170,.10);
    }

    .reservation-page textarea.form-control {
        min-height: 135px;
        resize: vertical;
    }

    .purpose-hint {
        color: #8394a7;
        font-size: 12px;
        margin-top: 7px;
    }

    /* GUIDELINES */

    .guidelines-details {
        border: 1px solid #e1eaf2;
        border-radius: 11px;
        overflow: hidden;
        margin-top: 22px;
        margin-bottom: 20px;
        background: #fff;
    }

    .guidelines-details summary {
        list-style: none;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 18px 20px;
        background: #f7f9fc;
        color: #102a43;
        font-size: 14px;
        font-weight: 700;
        cursor: pointer;
    }

    .guidelines-details summary::-webkit-details-marker {
        display: none;
    }

    .guidelines-details summary .guideline-heading {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .guidelines-details summary .guideline-heading i {
        color: #1769aa;
        font-size: 18px;
    }

    .guidelines-details summary .toggle-icon {
        color: #71869d;
        transition: transform .2s ease;
    }

    .guidelines-details[open] summary .toggle-icon {
        transform: rotate(180deg);
    }

    .guidelines-content {
        padding: 17px 21px 18px;
        border-top: 1px solid #e8edf3;
    }

    .guidelines-content ol {
        margin: 0;
        padding-left: 20px;
    }

    .guidelines-content li {
        color: #536b82;
        font-size: 13px;
        line-height: 1.8;
        padding-left: 4px;
        margin-bottom: 9px;
    }

    .guidelines-content li:last-child {
        margin-bottom: 0;
    }

    .calendar-legend {
        display: flex;
        flex-wrap: wrap;
        gap: 10px 18px;
        margin: 0 0 20px;
        color: #536b82;
        font-size: 12px;
    }

    .calendar-legend span {
        display: inline-flex;
        align-items: center;
        gap: 7px;
    }

    .calendar-legend i {
        width: 12px;
        height: 12px;
        display: inline-block;
        border-radius: 3px;
        border: 1px solid transparent;
    }

    .calendar-legend .legend-working {
        background: #e7f7ef;
        border-color: #b8e6cb;
    }

    .calendar-legend .legend-special {
        background: #e8f1ff;
        border-color: #b8d2ff;
    }

    .calendar-legend .legend-closed {
        background: #fdecec;
        border-color: #f5c6c6;
    }

    /* HOLD TIMER */

    .hold-panel {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 14px;
        flex-wrap: wrap;
        background: #fff8e8;
        border: 1px solid #f5dfaa;
        border-radius: 10px;
        padding: 14px 17px;
        margin-bottom: 22px;
    }

    .hold-panel-info {
        display: flex;
        align-items: center;
        gap: 11px;
    }

    .hold-panel-icon {
        width: 36px;
        height: 36px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #ffedc2;
        color: #9a6700;
        border-radius: 9px;
        font-size: 18px;
    }

    .hold-panel-title {
        color: #76500b;
        font-size: 13px;
        font-weight: 700;
        margin-bottom: 2px;
    }

    .hold-panel-description {
        color: #8a713e;
        font-size: 12px;
        margin: 0;
    }

    .hold-timer {
        color: #9a5700;
        font-size: 18px;
        font-weight: 800;
        background: #ffedc2;
        padding: 7px 13px;
        border-radius: 8px;
        min-width: 120px;
        text-align: center;
    }

    /* AGREEMENT */

    .agreement-box {
        background: #f8fafc;
        border: 1px solid #e5ebf2;
        border-radius: 9px;
        padding: 15px;
        margin-top: 20px;
    }

    .agreement-box .form-check {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding-left: 0;
        margin: 0;
    }

    .agreement-box .form-check-input {
        float: none;
        flex-shrink: 0;
        margin: 3px 0 0;
        width: 17px;
        height: 17px;
        cursor: pointer;
    }

    .agreement-box .form-check-label {
        color: #34495e;
        font-size: 13px;
        line-height: 1.6;
        cursor: pointer;
    }

    /* ACTIONS */

    .reservation-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        align-items: center;
        margin-top: 22px;
        padding-top: 20px;
        border-top: 1px solid #edf1f5;
    }

    .btn-labnexa {
        background: #1769aa;
        color: #fff;
        border: 1px solid #1769aa;
        border-radius: 8px;
        padding: 12px 24px;
        font-size: 14px;
        font-weight: 700;
        transition: .2s ease;
    }

    .btn-labnexa:hover {
        background: #123d73;
        border-color: #123d73;
        color: #fff;
        transform: translateY(-1px);
    }

    .btn-labnexa:disabled {
        opacity: .6;
        cursor: not-allowed;
        transform: none;
    }

    .reservation-cancel {
        border-radius: 8px;
        padding: 12px 20px;
        font-size: 13px;
        font-weight: 600;
    }

    .action-hint {
        color: #8394a7;
        font-size: 12px;
        margin-left: auto;
    }

    .reservation-alert {
        border-radius: 10px;
        font-size: 13px;
    }

    /* RESPONSIVE */

    @media (max-width: 768px) {

        .reservation-page {
            padding: 16px;
        }

        .reservation-banner {
            padding: 22px;
            align-items: flex-start;
            flex-direction: column;
        }

        .reservation-banner-right {
            text-align: left;
        }

        .reservation-banner-title {
            font-size: 22px;
        }

        .reservation-card {
            padding: 18px;
        }

        .equipment-summary {
            align-items: flex-start;
            flex-direction: column;
            gap: 15px;
        }

        .equipment-summary-image {
            width: 100%;
            height: 210px;
        }

        .schedule-grid {
            grid-template-columns: 1fr;
            gap: 13px;
        }

        .action-hint {
            width: 100%;
            margin-left: 0;
        }
    }

    @media (max-width: 480px) {

        .reservation-banner-left {
            align-items: flex-start;
            gap: 12px;
        }

        .reservation-banner-icon {
            width: 43px;
            height: 43px;
            font-size: 19px;
        }

        .reservation-banner-title {
            font-size: 19px;
        }

        .reservation-banner-subtitle {
            font-size: 12px;
        }

        .hold-panel {
            align-items: flex-start;
        }

        .hold-timer {
            width: 100%;
        }

        .reservation-actions {
            flex-direction: column;
            align-items: stretch;
        }

        .reservation-actions .btn,
        .reservation-actions a {
            width: 100%;
            text-align: center;
            margin: 0 !important;
        }
    }
</style>

<div class="reservation-page">

    <!-- DARK BLUE RESERVATION HEADER -->

    <div class="reservation-banner">

        <div class="reservation-banner-left">

            <div class="reservation-banner-icon">
                <i class="bi bi-calendar2-check"></i>
            </div>

            <div>

                <div class="reservation-banner-label">
                    LABNEXA / EQUIPMENT RESERVATION
                </div>

                <h2 class="reservation-banner-title">
                    Request a Reservation
                </h2>

                <p class="reservation-banner-subtitle">
                    Review your selected equipment and confirm your reservation details.
                </p>

            </div>

        </div>

        <div class="reservation-banner-right">

            <span class="reservation-banner-status">
                <i class="bi bi-hourglass-split me-1"></i>
                Temporary Hold
            </span>

            <div class="reservation-banner-reference">
                Equipment ID: #<?= (int)$equipmentId; ?>
            </div>

        </div>

    </div>


    <!-- VALIDATION ERRORS -->

    <?php if (!empty($errors)): ?>

        <div class="alert alert-danger reservation-alert" role="alert">

            <strong>
                <i class="bi bi-exclamation-circle me-1"></i>
                Please correct the following:
            </strong>

            <ul class="mb-0 mt-2">
                <?php foreach ($errors as $error): ?>
                    <li><?= reservationEscape($error); ?></li>
                <?php endforeach; ?>
            </ul>

        </div>

    <?php endif; ?>


    <!-- OPERATING HOURS -->

    <?php if (!$operatingCalendarReady): ?>

        <div class="alert alert-warning reservation-alert">

            <i class="bi bi-exclamation-triangle me-1"></i>

            The laboratory operating calendar is not configured yet. Reservation requests will be unavailable until the administrator applies the operating-calendar migration.

        </div>

    <?php else: ?>

        <div class="alert alert-info reservation-alert">

            <i class="bi bi-clock me-1"></i>

            <strong>Laboratory working hours:</strong>

            7:30 AM – 5:00 PM, Monday to Saturday.

            Sundays are closed by default. Administrators may configure special opening hours or mark specific dates as closed.

        </div>

    <?php endif; ?>


    <!-- SELECTED EQUIPMENT -->

    <div class="reservation-card">

        <h5 class="reservation-section-title">

            <span class="section-number">1</span>

            Selected Equipment

        </h5>

        <div class="equipment-summary">

            <img
                src="<?= reservationEscape($imagePath); ?>"
                alt="<?= reservationEscape($equipment['EquipmentName']); ?>"
                class="equipment-summary-image"
                onerror="this.onerror=null;this.src='../system/assets/images/default-equipment.png';"
            >

            <div class="equipment-summary-content">

                <h4 class="equipment-summary-title">
                    <?= reservationEscape($equipment['EquipmentName']); ?>
                </h4>

                <span class="equipment-category">
                    <?= reservationEscape(
                        $equipment['Category'] ?: 'General Equipment'
                    ); ?>
                </span>

                <p class="equipment-description">
                    <?= reservationEscape(
                        $equipment['Description'] ?: 'No description available for this equipment.'
                    ); ?>
                </p>

                <div class="equipment-meta">

                    <span>
                        <i class="bi bi-upc-scan"></i>
                        <strong>Serial Number:</strong>
                        <?= reservationEscape($equipment['SerialNumber']); ?>
                    </span>

                    <span>
                        <i class="bi bi-check-circle"></i>
                        <strong>Availability:</strong>

                        <?php if ($equipment['AvailabilityStatus'] === 'Reserved'): ?>

                            <span class="equipment-available">
                                <i class="bi bi-check-circle-fill"></i>
                                Temporarily held for you
                            </span>

                        <?php else: ?>

                            <span class="equipment-unavailable">
                                <?= reservationEscape(
                                    $equipment['AvailabilityStatus']
                                ); ?>
                            </span>

                        <?php endif; ?>

                    </span>

                </div>

            </div>

        </div>

    </div>


    <?php if (!$holdValid || $equipment['AvailabilityStatus'] !== 'Reserved'): ?>

        <div class="alert alert-warning reservation-alert">

            This equipment is currently not available for reservation.

            <a href="browse_equipment.php" class="alert-link">
                Browse other equipment
            </a>.

        </div>

    <?php else: ?>


        <!-- TEMPORARY EQUIPMENT HOLD -->

        <div class="hold-panel">

            <div class="hold-panel-info">

                <div class="hold-panel-icon">
                    <i class="bi bi-hourglass-split"></i>
                </div>

                <div>

                    <div class="hold-panel-title">
                        Your equipment is temporarily held
                    </div>

                    <p class="hold-panel-description">
                        Complete your request before the timer expires.
                    </p>

                </div>

            </div>

            <strong
                class="hold-timer"
                id="holdCountdown"
                data-expires="<?= reservationEscape($activeHold['ExpiresAt']); ?>"
            >
                10:00 remaining
            </strong>

        </div>


        <form
            action="add_reservation.php?equipment_id=<?= (int)$equipmentId; ?>&hold_token=<?= reservationEscape($holdToken); ?>"
            method="post"
            id="reservationForm"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= reservationEscape($_SESSION['csrf_token']); ?>"
            >

            <input
                type="hidden"
                name="equipment_id"
                value="<?= (int)$equipmentId; ?>"
            >

            <input
                type="hidden"
                name="hold_token"
                value="<?= reservationEscape($holdToken); ?>"
            >


            <!-- RESERVATION SCHEDULE -->

            <div class="reservation-card">

                <h5 class="reservation-section-title">

                    <span class="section-number">2</span>

                    Reservation Schedule

                </h5>

                <p class="schedule-intro">
                    These dates and times were selected in Browse Equipment and cannot be changed here.
                </p>

                <div class="schedule-grid">

                    <!-- PICKUP -->

                    <div class="schedule-box pickup-box">

                        <div class="schedule-box-heading">
                            <i class="bi bi-box-arrow-in-down"></i>
                            Equipment Collection
                        </div>

                        <div class="schedule-field">

                            <label for="pickupDate">Pickup Date</label>

                            <div class="schedule-input-wrap">

                                <i class="bi bi-calendar-event"></i>

                                <input
                                    type="text"
                                    name="pickup_date"
                                    id="pickupDate"
                                    class="schedule-input"
                                    value="<?= reservationEscape($pickupDate); ?>"
                                    readonly
                                    required
                                    aria-readonly="true"
                                >

                            </div>

                        </div>

                        <div class="schedule-field">

                            <label for="pickupTime">Pickup Time</label>

                            <div class="schedule-input-wrap">

                                <i class="bi bi-clock"></i>

                                <input
                                    type="text"
                                    name="pickup_time"
                                    id="pickupTime"
                                    class="schedule-input"
                                    value="<?= reservationEscape($pickupTimeDisplay); ?>"
                                    readonly
                                    required
                                    aria-readonly="true"
                                >

                            </div>

                        </div>

                    </div>


                    <!-- RETURN -->

                    <div class="schedule-box return-box">

                        <div class="schedule-box-heading">
                            <i class="bi bi-box-arrow-up"></i>
                            Equipment Return
                        </div>

                        <div class="schedule-field">

                            <label for="returnDate">Return Date</label>

                            <div class="schedule-input-wrap">

                                <i class="bi bi-calendar-check"></i>

                                <input
                                    type="text"
                                    name="return_date"
                                    id="returnDate"
                                    class="schedule-input"
                                    value="<?= reservationEscape($returnDate); ?>"
                                    readonly
                                    required
                                    aria-readonly="true"
                                >

                            </div>

                        </div>

                        <div class="schedule-field">

                            <label for="returnTime">Return Time</label>

                            <div class="schedule-input-wrap">

                                <i class="bi bi-clock-history"></i>

                                <input
                                    type="text"
                                    name="return_time"
                                    id="returnTime"
                                    class="schedule-input"
                                    value="<?= reservationEscape($returnTimeDisplay); ?>"
                                    readonly
                                    required
                                    aria-readonly="true"
                                >

                            </div>

                        </div>

                    </div>

                </div>

                <div class="schedule-note">

                    <i class="bi bi-info-circle"></i>

                    <span>
                        Your reservation period is limited to a maximum of 14 laboratory working days. The pickup and return dates must be open laboratory days.
                    </span>

                </div>

            </div>


            <!-- PURPOSE AND CONFIRMATION -->

            <div class="reservation-card">

                <h5 class="reservation-section-title">

                    <span class="section-number">3</span>

                    Research Purpose and Confirmation

                </h5>

                <div class="purpose-section">

                    <label for="purpose" class="form-label">

                        Why do you need this equipment?

                        <span class="text-danger">*</span>

                    </label>

                    <textarea
                        name="purpose"
                        id="purpose"
                        class="form-control"
                        rows="5"
                        maxlength="2000"
                        placeholder="Describe your research, experiment, practical activity, or other reason for requesting this equipment..."
                        required
                    ><?= reservationEscape($purpose); ?></textarea>

                    <div class="purpose-hint">

                        <i class="bi bi-lightbulb me-1"></i>

                        Provide a clear explanation of how you intend to use the equipment. Maximum 2,000 characters.

                    </div>

                </div>


                <!-- OVERDUE FINE POLICY -->

                <?php if ($currentFineRate !== null): ?>

                    <div class="fine-policy mt-4">

                        <div class="fine-policy-icon">
                            <i class="bi bi-cash-coin"></i>
                        </div>

                        <div>

                            <div class="fine-policy-title">
                                Overdue Fine Policy
                            </div>

                            <p class="fine-policy-text">

                                Equipment returned after the approved return date and time will incur a fine of

                                <span class="fine-policy-rate">
                                    LKR <?= number_format($currentFineRate, 2); ?> per overdue day.
                                </span>

                                Outstanding fines must be paid in cash to laboratory staff before collecting another reservation.

                            </p>

                            <small class="text-muted">

                                <?php if (!empty($fineRateUpdatedAt)): ?>

                                    Current rate effective from
                                    <?= reservationEscape(date(
                                        'd M Y, h:i A',
                                        strtotime($fineRateUpdatedAt)
                                    )); ?>.

                                <?php else: ?>

                                    Current rate effective date/time is not available.

                                <?php endif; ?>

                                Previously calculated fines retain the rate applied when they were calculated.

                            </small>

                        </div>

                    </div>

                <?php else: ?>

                    <div class="alert alert-warning reservation-alert mt-4">

                        <i class="bi bi-exclamation-triangle me-1"></i>

                        The overdue fine rate is not available yet. Please contact the laboratory administrator.

                    </div>

                <?php endif; ?>


                <!-- GUIDELINES -->

                <details class="guidelines-details">

                    <summary>

                        <span class="guideline-heading">
                            <i class="bi bi-journal-check"></i>
                            Reservation Requirements and Guidelines
                        </span>

                        <i class="bi bi-chevron-down toggle-icon"></i>

                    </summary>

                    <div class="guidelines-content">

                        <ol>

                            <li>
                                Pickup date can be selected up to the next 3 open laboratory working days from the reservation date. Sundays and dates marked Closed (including public holidays) are excluded from this count.
                            </li>

                            <li>
                                Pickup time and return time are both required, including for one-day reservations.
                            </li>

                            <li>
                                Return date and time must be later than the selected pickup date and time.
                            </li>

                            <li>
                                A reservation can cover a maximum of 14 laboratory working days. Sundays and dates marked Closed in the operating calendar are excluded from the count.
                            </li>

                            <li>
                                Pickup and return dates must be laboratory working days. Sundays are closed by default, but an administrator may open a particular Sunday.
                            </li>

                            <li>
                                Regular laboratory hours are 7:30 AM–5:00 PM, Monday to Saturday. Administrator-defined special opening hours apply to selected dates.
                            </li>

                            <li>
                                Requests that overlap another pending, approved or handed-over reservation, or an active maintenance period, cannot be submitted.
                            </li>

                            <li>
                                Your request will remain Pending until an administrator reviews it.
                            </li>

                            <li>
                                After approval, collect the equipment at the selected pickup date and time. You will receive pickup reminders if it has not been collected. If the applicable collection deadline passes without handover, the reservation may be automatically cancelled according to the laboratory collection policy.
                            </li>

                        </ol>

                    </div>

                </details>


                <!-- CALENDAR LEGEND -->

                <div class="calendar-legend" aria-label="Calendar date legend">

                    <span>
                        <i class="legend-working"></i>
                        Working day
                    </span>

                    <span>
                        <i class="legend-special"></i>
                        Special opening hours
                    </span>

                    <span>
                        <i class="legend-closed"></i>
                        Sunday / Holiday / Lab closed
                    </span>

                </div>


                <!-- AGREEMENT -->

                <div class="agreement-box">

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

                            I have read and agree to follow the laboratory equipment usage guidelines. I understand that I am responsible for the equipment during the approved reservation period.

                            <span class="text-danger">*</span>

                        </label>

                    </div>

                </div>


                <!-- FORM ACTIONS -->

                <div class="reservation-actions">

                    <button type="submit" class="btn btn-labnexa">

                        <i class="bi bi-send me-2"></i>

                        Submit Reservation Request

                    </button>

                    <a
                        href="browse_equipment.php"
                        class="btn btn-outline-secondary reservation-cancel"
                    >

                        <i class="bi bi-arrow-left me-1"></i>

                        Back to Browse Equipment

                    </a>

                    <span class="action-hint">

                        <i class="bi bi-shield-check me-1"></i>

                        Your request will be reviewed by the administrator.

                    </span>

                </div>

            </div>

        </form>

    <?php endif; ?>

</div>


<script>
/* =====================================================
   TEMPORARY HOLD COUNTDOWN
===================================================== */

(function () {

    const el = document.getElementById('holdCountdown');

    if (!el) {
        return;
    }

    const expiry = new Date(
        el.dataset.expires.replace(' ', 'T') + '+05:30'
    ).getTime();

    function tick() {

        const left = Math.max(
            0,
            Math.floor((expiry - Date.now()) / 1000)
        );

        const minutes = String(
            Math.floor(left / 60)
        ).padStart(2, '0');

        const seconds = String(
            left % 60
        ).padStart(2, '0');

        el.textContent = minutes + ':' + seconds + ' remaining';

        if (left <= 0) {

            const submit = document.querySelector(
                '#reservationForm button[type="submit"]'
            );

            if (submit) {
                submit.disabled = true;
            }

            el.textContent = 'Hold expired';

            setTimeout(function () {
                window.location.href = 'browse_equipment.php?hold_expired=1';
            }, 1200);
        }
    }

    tick();

    setInterval(tick, 1000);

})();
</script>

<?php include 'dashboard_footer.php'; ?>
