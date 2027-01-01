
<?php
/**
 * LabNexa: Pickup reminders, automatic cancellation,
 * return reminders and overdue notifications.
 *
 * Run hourly using Windows Task Scheduler or server cron.
 *
 * Timezone: Asia/Colombo
 *
 * PICKUP RULES:
 * - First pickup reminder based on ReservationDate.
 * - Reminder on the calendar day before pickup.
 * - One-time reminder 24 hours after pickup datetime.
 * - Automatic cancellation after 48 hours if not collected.
 *
 * RETURN RULES:
 * - Return reminder when approved return datetime is
 *   within the next 24 hours.
 * - Overdue notification after approved return datetime.
 *
 * EQUIPMENT RESTORATION:
 * - Only Reserved equipment can be restored.
 * - No active reservations may exist.
 * - No unexpired temporary holds may exist.
 * - No maintenance record may be In Progress.
 * - Under Maintenance and Unavailable are preserved.
 */

$labnexaCronIsCli = (PHP_SAPI === 'cli');
$labnexaCronIsInternalWebTrigger = (
    defined('LABNEXA_INTERNAL_CRON_TRIGGER') &&
    LABNEXA_INTERNAL_CRON_TRIGGER === true
);

// Direct browser access is blocked. Only the authenticated admin init.php
// should define LABNEXA_INTERNAL_CRON_TRIGGER before including this file.
if (!$labnexaCronIsCli && !$labnexaCronIsInternalWebTrigger) {
    http_response_code(403);
    exit("Access denied.\n");
}

/* Run at most once every five minutes across all admin sessions. */
$labnexaCronLockHandle = null;

if (!$labnexaCronIsCli) {
    $labnexaCronLockPath = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . 'labnexa_cron_web_trigger.lock';

    $labnexaCronLockHandle = @fopen($labnexaCronLockPath, 'c+');

    if (!$labnexaCronLockHandle || !flock($labnexaCronLockHandle, LOCK_EX | LOCK_NB)) {
        if (is_resource($labnexaCronLockHandle)) {
            fclose($labnexaCronLockHandle);
        }
        return;
    }

    rewind($labnexaCronLockHandle);
    $lastRun = (int) trim((string) stream_get_contents($labnexaCronLockHandle));

    if ($lastRun > 0 && (time() - $lastRun) < 300) {
        flock($labnexaCronLockHandle, LOCK_UN);
        fclose($labnexaCronLockHandle);
        return;
    }

    ftruncate($labnexaCronLockHandle, 0);
    rewind($labnexaCronLockHandle);
    fwrite($labnexaCronLockHandle, (string) time());
    fflush($labnexaCronLockHandle);
}

// Keep existing STDERR diagnostics safe when included by a web request.
if (!$labnexaCronIsCli && !defined('STDERR')) {
    define('STDERR', fopen('php://temp', 'w+'));
}

date_default_timezone_set('Asia/Colombo');

require_once __DIR__ . '/../../function.php';

$db = dbConn();

if (!$db || !($db instanceof mysqli) || $db->connect_error) {
    fwrite(STDERR, "Database connection failed.\n");
    if ($labnexaCronIsCli) {
        exit(1);
    }
    error_log('LabNexa cron: database connection failed.');
    return;
}

$timezone = new DateTimeZone('Asia/Colombo');
$now = new DateTimeImmutable('now', $timezone);
$today = $now->format('Y-m-d');


/* =============================================================
   NOTIFICATION FUNCTION
============================================================= */

function labnexaCronNotification(
    mysqli $db,
    int $userId,
    int $reservationId,
    string $type,
    string $title,
    string $message,
    string $key
): void {

    $stmt = $db->prepare("
        INSERT IGNORE INTO notifications
        (
            UserId,
            ReservationId,
            NotificationType,
            Title,
            Message,
            IsRead,
            CreatedAt,
            NotificationKey
        )
        VALUES (?, ?, ?, ?, ?, 0, NOW(), ?)
    ");

    if (!$stmt) {
        throw new RuntimeException(
            'Unable to prepare notification: ' . $db->error
        );
    }

    $stmt->bind_param(
        'iissss',
        $userId,
        $reservationId,
        $type,
        $title,
        $message,
        $key
    );

    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();

        throw new RuntimeException(
            'Unable to save notification: ' . $error
        );
    }

    $stmt->close();
}


/* =============================================================
   RESTORE EQUIPMENT AVAILABILITY

   Equipment is restored to Available only when:

   1. Current equipment status is Reserved.
   2. No active reservation exists.
   3. No unexpired temporary reservation hold exists.
   4. No maintenance record is In Progress.

   Under Maintenance and Unavailable statuses are preserved.

   Returns the number of equipment records updated.
============================================================= */

function labnexaRestoreEquipmentAvailability(
    mysqli $db,
    int $equipmentId
): int {

    $stmt = $db->prepare("
        UPDATE equipment e

        SET e.AvailabilityStatus = 'Available'

        WHERE e.EquipmentId = ?

          AND e.AvailabilityStatus = 'Reserved'

          /* Check active reservations */
          AND NOT EXISTS (
              SELECT 1
              FROM reservations r
              WHERE r.EquipmentId = e.EquipmentId
                AND r.Status IN (
                    'Pending',
                    'Approved',
                    'Handed Over',
                    'Overdue'
                )
          )

          /* Check active temporary reservation holds */
          AND NOT EXISTS (
              SELECT 1
              FROM equipment_reservation_holds h
              WHERE h.EquipmentId = e.EquipmentId
                AND h.ExpiresAt > NOW()
          )

          /* Check ongoing maintenance */
          AND NOT EXISTS (
              SELECT 1
              FROM maintenance m
              WHERE m.EquipmentId = e.EquipmentId
                AND m.Status = 'In Progress'
          )
    ");

    if (!$stmt) {
        throw new RuntimeException(
            'Unable to prepare equipment availability update: ' .
            $db->error
        );
    }

    $stmt->bind_param('i', $equipmentId);

    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();

        throw new RuntimeException(
            'Unable to restore equipment availability: ' . $error
        );
    }

    $updated = $stmt->affected_rows;

    $stmt->close();

    return $updated;
}


/* =============================================================
   GET APPROVED RESERVATIONS NOT YET HANDED OVER
============================================================= */

$stmt = $db->prepare("
    SELECT
        ReservationId,
        UserId,
        EquipmentId,
        ReservationDate,
        StartDate,
        PickupTime
    FROM reservations
    WHERE Status = 'Approved'
      AND ActualHandoverDate IS NULL
");

if (!$stmt) {
    fwrite(
        STDERR,
        "Unable to prepare reservation query: {$db->error}\n"
    );
    if ($labnexaCronIsCli) {
        exit(1);
    }
    return;
}

if (!$stmt->execute()) {
    fwrite(
        STDERR,
        "Unable to retrieve reservations: {$stmt->error}\n"
    );

    $stmt->close();
    if ($labnexaCronIsCli) {
        exit(1);
    }
    return;
}

$result = $stmt->get_result();

$reservations = [];

while ($row = $result->fetch_assoc()) {
    $reservations[] = $row;
}

$stmt->close();


/* =============================================================
   COUNTERS
============================================================= */

$approachingReminders = 0;
$tomorrowReminders = 0;
$cancelled = 0;
$equipmentRestored = 0;
$returnTomorrowReminders = 0;
$overdueNotifications = 0;
$errors = 0;


/* =============================================================
   PROCESS PICKUP REMINDERS AND AUTOMATIC CANCELLATION
============================================================= */

foreach ($reservations as $reservation) {

    $reservationId = (int)$reservation['ReservationId'];
    $userId = (int)$reservation['UserId'];
    $equipmentId = (int)$reservation['EquipmentId'];

    try {

        $reservationDate = new DateTimeImmutable(
            $reservation['ReservationDate'] . ' 00:00:00',
            $timezone
        );

        $pickupDate = new DateTimeImmutable(
            $reservation['StartDate'] . ' 00:00:00',
            $timezone
        );

        $dayBeforePickup = $pickupDate
            ->modify('-1 day')
            ->format('Y-m-d');

        $firstReminderDate = $reservationDate
            ->modify('+1 day')
            ->format('Y-m-d');


        /* ---------------------------------------------
           FIRST PICKUP REMINDER
        --------------------------------------------- */

        if (
            $today >= $firstReminderDate &&
            $today < $dayBeforePickup
        ) {

            labnexaCronNotification(
                $db,
                $userId,
                $reservationId,
                'PickupReminder',
                'Equipment Pickup Is Approaching',
                'Your approved equipment reservation is waiting for pickup. Please check your reservation and collect the equipment on the selected pickup date and time.',
                'pickup_approaching_' . $reservationId
            );

            $approachingReminders++;
        }


        /* ---------------------------------------------
           PICKUP TOMORROW REMINDER
        --------------------------------------------- */

        if (
            $today === $dayBeforePickup &&
            $today >= $reservationDate->format('Y-m-d')
        ) {

            labnexaCronNotification(
                $db,
                $userId,
                $reservationId,
                'PickupReminder',
                'Your Equipment Pickup Is Tomorrow',
                'Reminder: tomorrow is your scheduled equipment pickup date. Please collect the equipment at your selected pickup time. If you cannot collect it at that time, a two-day collection grace period will apply before automatic cancellation.',
                'pickup_tomorrow_' . $reservationId
            );

            $tomorrowReminders++;
        }


        /* ---------------------------------------------
           CALCULATE PICKUP GRACE PERIOD
        --------------------------------------------- */

        $pickupTime = $reservation['PickupTime'] ?: '00:00:00';

        if (strlen($pickupTime) === 5) {
            $pickupTime .= ':00';
        }

        $pickupDateTime = new DateTimeImmutable(
            $reservation['StartDate'] . ' ' . $pickupTime,
            $timezone
        );

        $graceReminderAt = $pickupDateTime->modify('+1 day');
        $graceEndsAt = $pickupDateTime->modify('+2 days');


        /* ---------------------------------------------
           24-HOUR COLLECTION REMINDER
        --------------------------------------------- */

        if (
            $now >= $graceReminderAt &&
            $now < $graceEndsAt
        ) {

            labnexaCronNotification(
                $db,
                $userId,
                $reservationId,
                'PickupReminder',
                'Equipment Collection Reminder',
                'Your equipment has not yet been collected. Please collect it within the remaining grace period. The reservation will be cancelled after the two-day collection grace period expires.',
                'pickup_grace_24h_' . $reservationId
            );
        }


        /* ---------------------------------------------
           AUTOMATIC CANCELLATION AFTER 48 HOURS
        --------------------------------------------- */

        if ($now >= $graceEndsAt) {

            $db->begin_transaction();

            try {

                $update = $db->prepare("
                    UPDATE reservations
                    SET Status = 'Cancelled'
                    WHERE ReservationId = ?
                      AND Status = 'Approved'
                      AND ActualHandoverDate IS NULL
                ");

                if (!$update) {
                    throw new RuntimeException(
                        'Unable to prepare cancellation: ' . $db->error
                    );
                }

                $update->bind_param('i', $reservationId);

                if (!$update->execute()) {

                    $error = $update->error;
                    $update->close();

                    throw new RuntimeException(
                        'Unable to cancel reservation: ' . $error
                    );
                }

                $changed = $update->affected_rows;

                $update->close();


                if ($changed > 0) {

                    $equipmentRestored +=
                        labnexaRestoreEquipmentAvailability(
                            $db,
                            $equipmentId
                        );

                    labnexaCronNotification(
                        $db,
                        $userId,
                        $reservationId,
                        'ReservationCancelled',
                        'Reservation Expired and Cancelled',
                        'Your reservation was automatically cancelled because the equipment was not collected within the two-day grace period after the approved pickup date and time.',
                        'auto_cancel_missed_pickup_' . $reservationId
                    );

                    $cancelled++;
                }

                $db->commit();

            } catch (Throwable $e) {

                $db->rollback();
                throw $e;
            }
        }

    } catch (Throwable $e) {

        $errors++;

        fwrite(
            STDERR,
            'Reservation ' . $reservationId . ': ' .
            $e->getMessage() . "\n"
        );
    }
}


/* =============================================================
   GET HANDED-OVER RESERVATIONS

   Do not require ActualHandoverDate IS NOT NULL here.
   Status Handed Over or Overdue identifies reservations
   that still need to be returned.
============================================================= */

$returnStmt = $db->prepare("
    SELECT
        ReservationId,
        UserId,
        EndDate,
        ReturnTime
    FROM reservations
    WHERE Status IN ('Handed Over', 'Overdue')
      AND ActualReturnDate IS NULL
      AND EndDate IS NOT NULL
      AND ReturnTime IS NOT NULL
");

if (!$returnStmt) {

    fwrite(
        STDERR,
        "Unable to prepare return reminder query: {$db->error}\n"
    );

    if ($labnexaCronIsCli) {
        exit(1);
    }
    return;
}

if (!$returnStmt->execute()) {

    fwrite(
        STDERR,
        "Unable to retrieve handed-over reservations: {$returnStmt->error}\n"
    );

    $returnStmt->close();
    if ($labnexaCronIsCli) {
        exit(1);
    }
    return;
}

$returnResult = $returnStmt->get_result();

$handedOverReservations = [];

while ($row = $returnResult->fetch_assoc()) {
    $handedOverReservations[] = $row;
}

$returnStmt->close();


/* =============================================================
   PROCESS RETURN REMINDERS AND OVERDUE NOTIFICATIONS
============================================================= */

foreach ($handedOverReservations as $reservation) {

    $reservationId = (int)$reservation['ReservationId'];
    $userId = (int)$reservation['UserId'];

    try {

        $returnTime = $reservation['ReturnTime'];

        if (strlen($returnTime) === 5) {
            $returnTime .= ':00';
        }

        $returnDateTime = new DateTimeImmutable(
            $reservation['EndDate'] . ' ' . $returnTime,
            $timezone
        );


        /* ---------------------------------------------
           RETURN REMINDER

           Send once when the approved return datetime
           falls within the next 24 hours.

           NotificationKey prevents duplicate reminders.
        --------------------------------------------- */

        $reminderWindowEndsAt = $now->modify('+24 hours');

        if (
            $returnDateTime > $now &&
            $returnDateTime <= $reminderWindowEndsAt
        ) {

            labnexaCronNotification(
                $db,
                $userId,
                $reservationId,
                'ReturnReminder',
                'Equipment Return Is Approaching',
                'Reminder: your borrowed equipment is due to be returned within the next 24 hours. Please return it by your approved return date and time to avoid an overdue fine.',
                'return_tomorrow_' . $reservationId
            );

            $returnTomorrowReminders++;
        }


        /* ---------------------------------------------
           OVERDUE NOTIFICATION

           Sent once after the approved return datetime.
        --------------------------------------------- */

        if ($now > $returnDateTime) {

            labnexaCronNotification(
                $db,
                $userId,
                $reservationId,
                'EquipmentOverdue',
                'Equipment Return Is Overdue',
                'Your equipment has not been returned by the approved return date and time. Your reservation is now overdue. A late-return fine will be added according to the applicable daily fine rate until the equipment is returned.',
                'equipment_overdue_' . $reservationId
            );

            $overdueNotifications++;
        }

    } catch (Throwable $e) {

        $errors++;

        fwrite(
            STDERR,
            'Return reminder for reservation ' .
            $reservationId . ': ' .
            $e->getMessage() . "\n"
        );
    }
}


/* =============================================================
   FINAL OUTPUT
============================================================= */

if ($labnexaCronIsCli) {
    echo "Pickup reminder and expiry job completed.\n";
    echo "Pickup-approaching reminders processed: {$approachingReminders}\n";
    echo "Pickup-tomorrow reminders processed: {$tomorrowReminders}\n";
    echo "Reservations cancelled after pickup deadline: {$cancelled}\n";
    echo "Equipment availability restored: {$equipmentRestored}\n";
    echo "Return-tomorrow reminders processed: {$returnTomorrowReminders}\n";
    echo "Overdue notifications processed: {$overdueNotifications}\n";
    echo "Errors: {$errors}\n";

    if ($errors > 0) {
        exit(1);
    }

    exit(0);
}

// Release the shared web-trigger lock after the checks finish.
if (is_resource($labnexaCronLockHandle)) {
    flock($labnexaCronLockHandle, LOCK_UN);
    fclose($labnexaCronLockHandle);
}
