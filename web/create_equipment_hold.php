
<?php

date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['USERID'])) {
    http_response_code(401);

    echo json_encode([
        'ok' => false,
        'message' => 'Please log in again.'
    ]);

    exit;
}

require_once '../function.php';
require_once 'reservation_hold_functions.php';

$db = dbConn();
$db->query("SET time_zone = '+05:30'");

$userId = (int)$_SESSION['USERID'];

function holdReply(
    bool $ok,
    string $message,
    array $extra = []
): void {
    echo json_encode(
        array_merge(
            [
                'ok' => $ok,
                'message' => $message
            ],
            $extra
        )
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| Release expired temporary holds
|--------------------------------------------------------------------------
*/

try {
    labnexaReleaseExpiredEquipmentHolds($db);
} catch (Throwable $e) {
    http_response_code(500);
    holdReply(false, 'Unable to check equipment availability. Please try again.');
}

/*
|--------------------------------------------------------------------------
| CSRF validation
|--------------------------------------------------------------------------
*/

$csrf = (string)($_POST['csrf_token'] ?? '');

if (
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $csrf)
) {
    http_response_code(403);

    holdReply(
        false,
        'Your session has expired. Refresh the page and try again.'
    );
}

/*
|--------------------------------------------------------------------------
| Receive and validate submitted values
|--------------------------------------------------------------------------
*/

$equipmentId = (int)($_POST['equipment_id'] ?? 0);

$pickupDate = trim((string)($_POST['pickup_date'] ?? ''));
$pickupTime = trim((string)($_POST['pickup_time'] ?? ''));

$returnDate = trim((string)($_POST['return_date'] ?? ''));
$returnTime = trim((string)($_POST['return_time'] ?? ''));

if (
    $equipmentId <= 0 ||
    !labnexaReservationDateValid($pickupDate) ||
    !labnexaReservationTimeValid($pickupTime) ||
    !labnexaReservationDateValid($returnDate) ||
    !labnexaReservationTimeValid($returnTime)
) {
    holdReply(
        false,
        'Please select valid pickup and return dates and times.'
    );
}

/*
|--------------------------------------------------------------------------
| Load laboratory operating calendar
|--------------------------------------------------------------------------
*/

$operatingDays = [];

$check = $db->query("SHOW TABLES LIKE 'lab_operating_days'");

if (!$check || !$check->num_rows) {
    holdReply(
        false,
        'The laboratory operating calendar is not configured.'
    );
}

$cal = $db->query("
    SELECT OperatingDate, DayType, Title, OpenTime, CloseTime
    FROM lab_operating_days
");

if (!$cal) {
    holdReply(false, 'Unable to load the laboratory operating calendar.');
}

while ($r = $cal->fetch_assoc()) {
    $operatingDays[$r['OperatingDate']] = [
        'type' => $r['DayType'],
        'title' => $r['Title'],
        'open' => $r['OpenTime']
            ? substr($r['OpenTime'], 0, 5)
            : null,
        'close' => $r['CloseTime']
            ? substr($r['CloseTime'], 0, 5)
            : null
    ];
}

/*
|--------------------------------------------------------------------------
| Validate reservation dates
|--------------------------------------------------------------------------
*/

$today = (
    new DateTimeImmutable(
        'today',
        new DateTimeZone('Asia/Colombo')
    )
)->format('Y-m-d');

$latest = labnexaLatestPickupDate(
    $today,
    $operatingDays
);

if ($pickupDate < $today || $pickupDate > $latest) {
    holdReply(
        false,
        'Pickup must be within the next 3 open laboratory working days. Sundays and closed dates are excluded.'
    );
}

if (
    $returnDate < $pickupDate ||
    labnexaWorkingDaysCount(
        $pickupDate,
        $returnDate,
        $operatingDays
    ) > 14
) {
    holdReply(
        false,
        'The return date must be on or after pickup and within 14 laboratory working days.'
    );
}

/*
|--------------------------------------------------------------------------
| Validate laboratory operating hours
|--------------------------------------------------------------------------
*/

$pickupHours = labnexaOperatingHoursForDate(
    $pickupDate,
    $operatingDays
);

$returnHours = labnexaOperatingHoursForDate(
    $returnDate,
    $operatingDays
);

if (!$pickupHours['open'] || !$returnHours['open']) {
    holdReply(
        false,
        'Pickup and return dates must be laboratory working days.'
    );
}

if (
    $pickupTime < $pickupHours['start'] ||
    $pickupTime > $pickupHours['end'] ||
    $returnTime < $returnHours['start'] ||
    $returnTime > $returnHours['end']
) {
    holdReply(
        false,
        'Please select times within the laboratory opening hours for the selected dates.'
    );
}

/*
|--------------------------------------------------------------------------
| Validate pickup and return datetime
|--------------------------------------------------------------------------
*/

$tz = new DateTimeZone('Asia/Colombo');

$start = DateTimeImmutable::createFromFormat(
    '!Y-m-d H:i',
    $pickupDate . ' ' . $pickupTime,
    $tz
);

$end = DateTimeImmutable::createFromFormat(
    '!Y-m-d H:i',
    $returnDate . ' ' . $returnTime,
    $tz
);

if (
    !$start ||
    !$end ||
    $start <= new DateTimeImmutable('now', $tz) ||
    $end <= $start
) {
    holdReply(
        false,
        'Choose a future pickup time and a return time later than pickup.'
    );
}

/*
|--------------------------------------------------------------------------
| Create temporary equipment hold
|--------------------------------------------------------------------------
*/

try {
    $db->begin_transaction();

    /*
     * Find this user's existing active temporary holds.
     */

    $oldHolds = $db->prepare("
        SELECT HoldId, EquipmentId
        FROM equipment_reservation_holds
        WHERE UserId = ?
          AND ExpiresAt > NOW()
        ORDER BY EquipmentId
        FOR UPDATE
    ");

    if (!$oldHolds) {
        throw new RuntimeException(
            'Unable to verify your existing equipment hold.'
        );
    }

    $oldHolds->bind_param('i', $userId);
    $oldHolds->execute();

    $oldRows = $oldHolds
        ->get_result()
        ->fetch_all(MYSQLI_ASSOC);

    $oldHolds->close();

    /*
     * Lock target equipment and previous equipment rows
     * in ascending order to reduce deadlock risk.
     */

    $equipmentIdsToLock = [$equipmentId];

    foreach ($oldRows as $oldHold) {
        $equipmentIdsToLock[] = (int)$oldHold['EquipmentId'];
    }

    $equipmentIdsToLock = array_values(
        array_unique($equipmentIdsToLock)
    );

    sort($equipmentIdsToLock, SORT_NUMERIC);

    $lockEquipment = $db->prepare("
        SELECT AvailabilityStatus
        FROM equipment
        WHERE EquipmentId = ?
        FOR UPDATE
    ");

    if (!$lockEquipment) {
        throw new RuntimeException(
            'Unable to lock equipment for reservation.'
        );
    }

    $lockedStatuses = [];

    foreach ($equipmentIdsToLock as $lockId) {
        $lockEquipment->bind_param('i', $lockId);
        $lockEquipment->execute();

        $lockRow = $lockEquipment
            ->get_result()
            ->fetch_assoc();

        if ($lockRow) {
            $lockedStatuses[$lockId] = $lockRow['AvailabilityStatus'];
        }
    }

    $lockEquipment->close();

    /*
     * Delete previous holds belonging to this user.
     */

    $deleteOld = $db->prepare("
        DELETE FROM equipment_reservation_holds
        WHERE UserId = ?
    ");

    if (!$deleteOld) {
        throw new RuntimeException(
            'Unable to replace your previous equipment hold.'
        );
    }

    $deleteOld->bind_param('i', $userId);
    $deleteOld->execute();
    $deleteOld->close();

    /*
     * Restore previous equipment safely.
     *
     * Active reservations or another live hold prevent release.
     * In Progress maintenance takes priority over Available.
     * Equipment with other statuses is not modified.
     */

    foreach ($oldRows as $oldHold) {
        $oldEquipmentId = (int)$oldHold['EquipmentId'];

        $release = $db->prepare("
            UPDATE equipment e

            SET e.AvailabilityStatus = CASE
                WHEN EXISTS (
                    SELECT 1
                    FROM maintenance m
                    WHERE m.EquipmentId = e.EquipmentId
                      AND m.Status = 'In Progress'
                )
                THEN 'Under Maintenance'
                ELSE 'Available'
            END

            WHERE e.EquipmentId = ?
              AND e.AvailabilityStatus = 'Reserved'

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

              AND NOT EXISTS (
                  SELECT 1
                  FROM equipment_reservation_holds h
                  WHERE h.EquipmentId = e.EquipmentId
                    AND h.ExpiresAt > NOW()
              )
        ");

        if (!$release) {
            throw new RuntimeException(
                'Unable to release your previous equipment hold.'
            );
        }

        $release->bind_param('i', $oldEquipmentId);
        $release->execute();
        $release->close();
    }

    /*
     * Verify the selected equipment exists.
     */

    if (!isset($lockedStatuses[$equipmentId])) {
        throw new RuntimeException(
            'The selected equipment could not be found.'
        );
    }

    /*
     * Re-read target equipment status after releasing old holds.
     */

    $refreshTarget = $db->prepare("
        SELECT AvailabilityStatus
        FROM equipment
        WHERE EquipmentId = ?
        FOR UPDATE
    ");

    if (!$refreshTarget) {
        throw new RuntimeException(
            'Unable to verify equipment availability.'
        );
    }

    $refreshTarget->bind_param('i', $equipmentId);
    $refreshTarget->execute();

    $eq = $refreshTarget
        ->get_result()
        ->fetch_assoc();

    $refreshTarget->close();

    if (!$eq || $eq['AvailabilityStatus'] !== 'Available') {
        throw new RuntimeException(
            'This equipment is no longer available. Please search again.'
        );
    }

    /*
     * Check another user's active temporary hold.
     */

    $otherHold = $db->prepare("
        SELECT HoldId
        FROM equipment_reservation_holds
        WHERE EquipmentId = ?
          AND ExpiresAt > NOW()
        LIMIT 1
        FOR UPDATE
    ");

    if (!$otherHold) {
        throw new RuntimeException(
            'Unable to verify temporary equipment holds.'
        );
    }

    $otherHold->bind_param('i', $equipmentId);
    $otherHold->execute();

    $hasOtherHold = $otherHold
        ->get_result()
        ->fetch_assoc();

    $otherHold->close();

    if ($hasOtherHold) {
        throw new RuntimeException(
            'This equipment is temporarily held by another user. Please try again shortly.'
        );
    }

    /*
     * Build requested datetime values.
     */

    $requestedStart = $pickupDate . ' ' . $pickupTime . ':00';
    $requestedEnd = $returnDate . ' ' . $returnTime . ':00';

    /*
     * Check overlapping active reservations.
     */

    $conf = $db->prepare("
        SELECT ReservationId
        FROM reservations
        WHERE EquipmentId = ?
          AND Status IN (
              'Pending',
              'Approved',
              'Handed Over',
              'Overdue'
          )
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

    if (!$conf) {
        throw new RuntimeException(
            'Unable to check existing reservations.'
        );
    }

    $conf->bind_param(
        'iss',
        $equipmentId,
        $requestedEnd,
        $requestedStart
    );

    $conf->execute();

    $has = $conf
        ->get_result()
        ->fetch_assoc();

    $conf->close();

    if ($has) {
        throw new RuntimeException(
            'This equipment is already reserved during your selected period. Please choose another device or period.'
        );
    }

    /*
     * Check overlapping In Progress maintenance.
     */

    $maint = $db->prepare("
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

    if (!$maint) {
        throw new RuntimeException(
            'Unable to check equipment maintenance.'
        );
    }

    $maint->bind_param(
        'iss',
        $equipmentId,
        $returnDate,
        $pickupDate
    );

    $maint->execute();

    $maintenance = $maint
        ->get_result()
        ->fetch_assoc();

    $maint->close();

    if ($maintenance) {
        throw new RuntimeException(
            'This equipment has maintenance during your selected period. Please choose another device or period.'
        );
    }

    /*
     * Create the temporary hold.
     */

    $token = bin2hex(random_bytes(32));

    $expires = (
        new DateTimeImmutable('now', $tz)
    )->modify('+10 minutes')->format('Y-m-d H:i:s');

    $ins = $db->prepare("
        INSERT INTO equipment_reservation_holds (
            EquipmentId,
            UserId,
            PickupDate,
            PickupTime,
            ReturnDate,
            ReturnTime,
            HoldToken,
            ExpiresAt
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    if (!$ins) {
        throw new RuntimeException(
            'Unable to create the temporary equipment hold.'
        );
    }

    $ins->bind_param(
        'iissssss',
        $equipmentId,
        $userId,
        $pickupDate,
        $pickupTime,
        $returnDate,
        $returnTime,
        $token,
        $expires
    );

    $ins->execute();
    $ins->close();

    /*
     * Mark equipment as Reserved.
     */

    $up = $db->prepare("
        UPDATE equipment
        SET AvailabilityStatus = 'Reserved'
        WHERE EquipmentId = ?
          AND AvailabilityStatus = 'Available'
    ");

    if (!$up) {
        throw new RuntimeException(
            'Unable to update equipment availability.'
        );
    }

    $up->bind_param('i', $equipmentId);
    $up->execute();

    if ($up->affected_rows !== 1) {
        $up->close();

        throw new RuntimeException(
            'The equipment could not be held. Please try again.'
        );
    }

    $up->close();

    /*
     * Commit transaction.
     */

    $db->commit();

    $_SESSION['labnexa_equipment_hold_token'] = $token;

    holdReply(
        true,
        'Equipment held for 10 minutes. Please complete your reservation.',
        [
            'redirect' =>
                'add_reservation.php?equipment_id=' .
                $equipmentId .
                '&hold_token=' .
                $token
        ]
    );

} catch (Throwable $e) {

    try {
        $db->rollback();
    } catch (Throwable $rollbackError) {
        // Ignore rollback errors.
    }

    http_response_code(409);

    holdReply(
        false,
        $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Unable to hold this equipment. Please try again.'
    );
}
