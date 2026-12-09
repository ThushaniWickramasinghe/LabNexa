
<?php
/**
 * ==========================================================
 * LabNexa - Automatic Reservation Reminder System
 * ==========================================================
 *
 * Notifications:
 * 1. Equipment collection reminder - 24 hours before
 * 2. Equipment collection reminder - 2 hours before
 * 3. Equipment return reminder - 24 hours before
 * 4. Equipment return reminder - 2 hours before
 * 5. Equipment overdue notification
 *
 * Run this file every 15 minutes using Windows Task Scheduler.
 */

// ----------------------------------------------------------
// 1. CONFIGURATION
// ----------------------------------------------------------

date_default_timezone_set('Asia/Colombo');

require_once __DIR__ . '/../function.php';
require_once __DIR__ . '/notification_functions.php';

$db = dbConn();

if (!$db) {
    die("LabNexa: Database connection failed.");
}

// ----------------------------------------------------------
// 2. GET CURRENT DATE AND TIME
// ----------------------------------------------------------

$now = new DateTime('now', new DateTimeZone('Asia/Colombo'));

$nowTimestamp = $now->getTimestamp();

// ----------------------------------------------------------
// 3. GET APPROVED RESERVATIONS
// ----------------------------------------------------------

$sql = "
    SELECT
        r.ReservationId,
        r.UserId,
        r.EquipmentId,
        r.StartDate,
        r.EndDate,
        r.PickupTime,
        r.ReturnTime,
        r.ActualReturnDate,
        r.Status,

        e.EquipmentName,

        TIMESTAMP(
            r.StartDate,
            COALESCE(r.PickupTime, '09:00:00')
        ) AS PickupDateTime,

        TIMESTAMP(
            r.EndDate,
            COALESCE(r.ReturnTime, '17:00:00')
        ) AS ReturnDateTime

    FROM reservations r

    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId

    WHERE r.Status IN ('Approved', 'Overdue')
      AND r.ActualReturnDate IS NULL

    ORDER BY r.StartDate ASC
";

$result = $db->query($sql);

if (!$result) {
    die("LabNexa: Unable to retrieve reservations. " . $db->error);
}

// ----------------------------------------------------------
// 4. HELPER FUNCTION TO CALCULATE REMAINING MINUTES
// ----------------------------------------------------------

function getRemainingMinutes($dateTime, $nowTimestamp)
{
    $targetTimestamp = strtotime($dateTime);

    return (int) floor(
        ($targetTimestamp - $nowTimestamp) / 60
    );
}

// ----------------------------------------------------------
// 5. PROCESS EACH RESERVATION
// ----------------------------------------------------------

$notificationsCreated = 0;

while ($reservation = $result->fetch_assoc()) {

    $reservationId = (int)$reservation['ReservationId'];

    $userId = $reservation['UserId'];

    $equipmentName = $reservation['EquipmentName'];

    $pickupDateTime = $reservation['PickupDateTime'];

    $returnDateTime = $reservation['ReturnDateTime'];

    // ------------------------------------------------------
    // A. EQUIPMENT COLLECTION REMINDERS
    // ------------------------------------------------------

    $pickupMinutes = getRemainingMinutes(
        $pickupDateTime,
        $nowTimestamp
    );

    // 24-hour collection reminder
    if ($pickupMinutes >= 1425 && $pickupMinutes <= 1440) {

        $created = createNotification(
            $db,
            $userId,
            $reservationId,
            'Pickup Reminder',
            'Equipment Collection Reminder',
            "Your reserved equipment, {$equipmentName}, is scheduled for collection within 24 hours.",
            "pickup_24h_{$reservationId}"
        );

        if ($created) {
            $notificationsCreated++;
        }
    }

    // 2-hour collection reminder
    if ($pickupMinutes >= 105 && $pickupMinutes <= 120) {

        $created = createNotification(
            $db,
            $userId,
            $reservationId,
            'Pickup Reminder',
            'Equipment Collection Soon',
            "Your collection time for {$equipmentName} is approaching. Please collect the equipment within approximately 2 hours.",
            "pickup_2h_{$reservationId}"
        );

        if ($created) {
            $notificationsCreated++;
        }
    }

    // ------------------------------------------------------
    // B. EQUIPMENT RETURN REMINDERS
    // ------------------------------------------------------

    $returnMinutes = getRemainingMinutes(
        $returnDateTime,
        $nowTimestamp
    );

    // 24-hour return reminder
    if ($returnMinutes >= 1425 && $returnMinutes <= 1440) {

        $created = createNotification(
            $db,
            $userId,
            $reservationId,
            'Return Reminder',
            'Equipment Return Reminder',
            "The return deadline for {$equipmentName} is within 24 hours. Please arrange to return the equipment on time.",
            "return_24h_{$reservationId}"
        );

        if ($created) {
            $notificationsCreated++;
        }
    }

    // 2-hour return reminder
    if ($returnMinutes >= 105 && $returnMinutes <= 120) {

        $created = createNotification(
            $db,
            $userId,
            $reservationId,
            'Return Reminder',
            'Equipment Return Due Soon',
            "Please return {$equipmentName} within approximately 2 hours to avoid an overdue return.",
            "return_2h_{$reservationId}"
        );

        if ($created) {
            $notificationsCreated++;
        }
    }

    // ------------------------------------------------------
    // C. OVERDUE EQUIPMENT NOTIFICATION
    // ------------------------------------------------------

    if ($returnMinutes < 0) {

        $created = createNotification(
            $db,
            $userId,
            $reservationId,
            'Overdue',
            'Equipment Return Overdue',
            "{$equipmentName} has passed its approved return date and time. Please return the equipment immediately or contact laboratory staff.",
            "overdue_{$reservationId}"
        );

        if ($created) {
            $notificationsCreated++;
        }

    }

}

// ----------------------------------------------------------
// 6. CLOSE DATABASE CONNECTION
// ----------------------------------------------------------

$result->free();

$db->close();

// ----------------------------------------------------------
// 7. DISPLAY EXECUTION RESULT
// ----------------------------------------------------------

echo "============================================\n";
echo "LabNexa Reservation Reminder System\n";
echo "============================================\n";

echo "Execution time: " . $now->format('d-m-Y h:i:s A') . "\n";

echo "New notifications created: " . $notificationsCreated . "\n";

echo "Reminder checking completed successfully.\n";

?>
