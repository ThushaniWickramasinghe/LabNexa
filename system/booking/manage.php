
<?php
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../fine/fine_functions.php';
require_once __DIR__ . '/../../web/notification_functions.php';

$db = dbConn();

$pageTitle = 'Booking Management';
$activePage = 'booking';

date_default_timezone_set('Asia/Colombo');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$success = '';
$error = '';

/* =========================================================
   DATE/TIME HELPERS
========================================================= */

function bookingDateTime($value)
{
    if (empty($value)) {
        return null;
    }

    return new DateTimeImmutable(
        $value,
        new DateTimeZone('Asia/Colombo')
    );
}

function bookingFormatDateTime($value)
{
    if (empty($value)) {
        return 'Not recorded';
    }

    return date('d M Y, h:i A', strtotime($value));
}

/* =========================================================
   RESTORE EQUIPMENT AVAILABILITY AFTER RETURN
========================================================= */

function bookingRestoreEquipmentAvailability($db, $equipmentId, $returnedReservationId)
{
    $stmt = $db->prepare("
        UPDATE equipment
        SET AvailabilityStatus = 'Available'
        WHERE EquipmentId = ?
          AND AvailabilityStatus = 'Reserved'
          AND NOT EXISTS (
              SELECT 1
              FROM reservations r
              WHERE r.EquipmentId = equipment.EquipmentId
                AND r.ReservationId <> ?
                AND r.Status IN (
                    'Pending',
                    'Approved',
                    'Handed Over',
                    'Overdue'
                )
          )
    ");

    if (!$stmt) {
        throw new RuntimeException(
            'Could not prepare the equipment availability update.'
        );
    }

    $stmt->bind_param(
        'ii',
        $equipmentId,
        $returnedReservationId
    );

    if (!$stmt->execute()) {
        $stmt->close();

        throw new RuntimeException(
            'Could not restore equipment availability.'
        );
    }

    $restored = ($stmt->affected_rows === 1);

    $stmt->close();

    return $restored;
}

/* =========================================================
   HANDLE HANDOVER AND RETURN
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

    $reservationId = filter_var(
        $_POST['reservation_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    if (
        !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token'] ?? ''
        ) ||
        !$reservationId ||
        !in_array($action, ['handover', 'return'], true)
    ) {
        $error = 'Invalid request. Please refresh the page and try again.';

    } else {

        try {

            $db->begin_transaction();

            $stmt = $db->prepare("
                SELECT
                    ReservationId,
                    UserId,
                    EquipmentId,
                    StartDate,
                    PickupTime,
                    EndDate,
                    ReturnTime,
                    Status,
                    ActualHandoverDate,
                    ActualReturnDate
                FROM reservations
                WHERE ReservationId = ?
                FOR UPDATE
            ");

            if (!$stmt) {
                throw new RuntimeException(
                    'Could not retrieve the reservation.'
                );
            }

            $stmt->bind_param('i', $reservationId);
            $stmt->execute();

            $r = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$r) {
                throw new RuntimeException(
                    'Reservation not found.'
                );
            }

            $now = new DateTimeImmutable(
                'now',
                new DateTimeZone('Asia/Colombo')
            );

            $nowString = $now->format('Y-m-d H:i:s');

            /* =============================================
               ACTUAL EQUIPMENT HANDOVER
            ============================================= */

            if ($action === 'handover') {

                if (
                    $r['Status'] !== 'Approved' ||
                    !empty($r['ActualHandoverDate'])
                ) {
                    throw new RuntimeException(
                        'Only approved reservations waiting for collection can be handed over.'
                    );
                }

                $approvedPickupTime = $r['PickupTime'] ?: '00:00:00';

                $approvedPickup = new DateTimeImmutable(
                    $r['StartDate'] . ' ' . $approvedPickupTime,
                    new DateTimeZone('Asia/Colombo')
                );

                if ($now < $approvedPickup) {
                    throw new RuntimeException(
                        'The equipment cannot be handed over before the approved pickup date and time.'
                    );
                }

                $pickupGraceEndsAt = $approvedPickup->modify('+2 days');

                if ($now >= $pickupGraceEndsAt) {
                    throw new RuntimeException(
                        'The two-day collection grace period has expired. This reservation should be cancelled and cannot be handed over.'
                    );
                }

                $outstanding = getLabNexaOutstandingFine(
                    $db,
                    (int)$r['UserId']
                );

                if ($outstanding > 0.009) {
                    throw new RuntimeException(
                        'Handover blocked. This user must pay all outstanding fines in cash first. Outstanding: ' .
                        formatLabNexaLkr($outstanding)
                    );
                }

                $up = $db->prepare("
                    UPDATE reservations
                    SET
                        Status = 'Handed Over',
                        ActualHandoverDate = ?
                    WHERE ReservationId = ?
                      AND Status = 'Approved'
                      AND ActualHandoverDate IS NULL
                ");

                if (!$up) {
                    throw new RuntimeException(
                        'Could not prepare the handover update.'
                    );
                }

                $up->bind_param(
                    'si',
                    $nowString,
                    $reservationId
                );

                $up->execute();

                if ($up->affected_rows !== 1) {
                    $up->close();

                    throw new RuntimeException(
                        'The reservation could not be handed over. Refresh and try again.'
                    );
                }

                $up->close();

                $success =
                    'Equipment handover recorded successfully. Actual handover: ' .
                    bookingFormatDateTime($nowString);

            } else {

                /* =============================================
                   ACTUAL EQUIPMENT RETURN
                ============================================= */

                if (
                    !in_array(
                        $r['Status'],
                        ['Handed Over', 'Overdue'],
                        true
                    ) ||
                    empty($r['ActualHandoverDate']) ||
                    !empty($r['ActualReturnDate'])
                ) {
                    throw new RuntimeException(
                        'Only equipment currently handed over can be returned.'
                    );
                }

                $handoverDateTime = bookingDateTime(
                    $r['ActualHandoverDate']
                );

                if (!$handoverDateTime) {
                    throw new RuntimeException(
                        'The actual handover date is missing. Return cannot be recorded.'
                    );
                }

                if ($now <= $handoverDateTime) {
                    throw new RuntimeException(
                        'Actual Return Date and Time must be later than the Actual Handover Date and Time.'
                    );
                }

                $actualReturn = $nowString;

                $daysTaken = (int)$handoverDateTime
                    ->diff($now)
                    ->format('%a');

                $daysTaken++;

                $daysLate = calculateLabNexaOverdueDays(
                    $r['EndDate'],
                    $r['ReturnTime'],
                    $actualReturn
                );

                $daysLate = max(0, (int)$daysLate);

                $rate = getLabNexaDailyFineRate($db);

                $amount = round(
                    $daysLate * $rate,
                    2
                );

                if ($actualReturn <= $r['ActualHandoverDate']) {
                    throw new RuntimeException(
                        'Actual Return Date must be after the Actual Handover Date.'
                    );
                }

                $up = $db->prepare("
                    UPDATE reservations
                    SET
                        Status = 'Returned',
                        ActualReturnDate = ?
                    WHERE ReservationId = ?
                      AND Status IN ('Handed Over', 'Overdue')
                      AND ActualHandoverDate IS NOT NULL
                      AND ActualReturnDate IS NULL
                      AND ActualHandoverDate < ?
                ");

                if (!$up) {
                    throw new RuntimeException(
                        'Could not prepare the return update.'
                    );
                }

                $up->bind_param(
                    'sis',
                    $actualReturn,
                    $reservationId,
                    $actualReturn
                );

                $up->execute();

                if ($up->affected_rows !== 1) {
                    $up->close();

                    throw new RuntimeException(
                        'The return could not be recorded. Check the handover and return dates.'
                    );
                }

                $up->close();

                /* =============================================
                   CREATE OR UPDATE LATE FINE
                ============================================= */

                if ($daysLate > 0 && $amount > 0) {

                    $fine = $db->prepare("
                        INSERT INTO late_fees
                        (
                            ReservationId,
                            OverdueDays,
                            DailyRate,
                            TotalFee,
                            PaidAmount,
                            FeeStatus,
                            CalculatedAt,
                            Remarks
                        )
                        VALUES (?, ?, ?, ?, 0.00, 'Unpaid', NOW(), ?)

                        ON DUPLICATE KEY UPDATE
                            OverdueDays = VALUES(OverdueDays),
                            DailyRate = VALUES(DailyRate),
                            TotalFee = VALUES(TotalFee),
                            CalculatedAt = VALUES(CalculatedAt),
                            FeeStatus = IF(
                                PaidAmount >= VALUES(TotalFee),
                                'Paid',
                                'Unpaid'
                            )
                    ");

                    if (!$fine) {
                        throw new RuntimeException(
                            'Could not prepare the overdue fine record.'
                        );
                    }

                    $remarks =
                        'Calculated when equipment was returned. ' .
                        'Actual handover: ' . $r['ActualHandoverDate'] .
                        '; approved due: ' . $r['EndDate'] . ' ' .
                        ($r['ReturnTime'] ?: '23:59:59') .
                        '; actual return: ' . $actualReturn .
                        '; days taken: ' . $daysTaken .
                        '; overdue days: ' . $daysLate;

                    $fine->bind_param(
                        'iidds',
                        $reservationId,
                        $daysLate,
                        $rate,
                        $amount,
                        $remarks
                    );

                    if (!$fine->execute()) {
                        $fine->close();

                        throw new RuntimeException(
                            'Could not save the overdue fine.'
                        );
                    }

                    $fine->close();

                    createNotification(
                        $db,
                        (int)$r['UserId'],
                        (int)$reservationId,
                        'Fine Added',
                        'Overdue Fine Added',
                        'Your equipment was returned ' . $daysLate .
                        ' overdue day(s). Fine amount: ' .
                        formatLabNexaLkr($amount) .
                        ' (' . formatLabNexaLkr($rate) .
                        ' per day). Please pay the outstanding amount in cash to laboratory staff before your next equipment handover.',
                        'fine_added_reservation_' . (int)$reservationId
                    );
                }

                /* =============================================
                   RESTORE EQUIPMENT AVAILABILITY
                ============================================= */

                $equipmentRestored = bookingRestoreEquipmentAvailability(
                    $db,
                    (int)$r['EquipmentId'],
                    (int)$reservationId
                );

                /* =============================================
                   SUCCESS MESSAGE
                ============================================= */

                $success =
                    'Equipment return recorded successfully. ' .
                    'Actual return: ' .
                    bookingFormatDateTime($actualReturn) .
                    '. Days taken: ' .
                    $daysTaken .
                    '. Days late: ' .
                    $daysLate . '.';

                if ($daysLate > 0 && $amount > 0) {

                    $success .=
                        ' Fine calculated: ' .
                        formatLabNexaLkr($amount) . '.';

                } else {

                    $success .= ' No overdue fine is due.';
                }

                if ($equipmentRestored) {

                    $success .=
                        ' Equipment availability has been restored to Available.';

                } else {

                    $success .=
                        ' Equipment availability was not changed because another active reservation may exist or the equipment has a different availability status.';
                }
            }

            $db->commit();

        } catch (Throwable $e) {

            $db->rollback();

            $error = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'The requested booking action failed. Please try again.';
        }
    }
}

/* =========================================================
   RETRIEVE BOOKING RECORDS
========================================================= */

$currentRate = getLabNexaDailyFineRate($db);

$sql = "
    SELECT
        r.ReservationId,
        r.UserId,
        r.EquipmentId,
        r.StartDate,
        r.PickupTime,
        r.EndDate,
        r.ReturnTime,

        CASE
            WHEN r.Status IN ('Handed Over', 'Overdue')
             AND r.ActualReturnDate IS NULL
             AND r.ActualHandoverDate IS NOT NULL
             AND TIMESTAMP(
                    r.EndDate,
                    COALESCE(TIME(r.ReturnTime), '23:59:59')
                 ) < NOW()
            THEN 'Overdue'

            WHEN r.Status = 'Overdue'
             AND r.ActualReturnDate IS NULL
            THEN 'Overdue'

            ELSE r.Status
        END AS Status,

        r.Status AS StoredStatus,
        r.RequestedAt,
        r.ApprovedAt,
        r.ActualHandoverDate,
        r.ActualReturnDate,
        r.Purpose,

        u.FirstName,
        u.LastName,
        u.UserName,

        e.EquipmentName,
        e.SerialNumber,

        COALESCE((
            SELECT SUM(lf.TotalFee - lf.PaidAmount)
            FROM late_fees lf
            WHERE lf.ReservationId IN (
                SELECT rr.ReservationId
                FROM reservations rr
                WHERE rr.UserId = r.UserId
            )
            AND lf.FeeStatus IN ('Unpaid', 'Partially Paid')
        ), 0) AS UserOutstanding,

        (
            SELECT lf.FeeStatus
            FROM late_fees lf
            WHERE lf.ReservationId = r.ReservationId
            LIMIT 1
        ) AS FineStatus,

        (
            SELECT lf.TotalFee
            FROM late_fees lf
            WHERE lf.ReservationId = r.ReservationId
            LIMIT 1
        ) AS FineAmount

    FROM reservations r

    INNER JOIN users u
        ON u.UserId = r.UserId

    INNER JOIN equipment e
        ON e.EquipmentId = r.EquipmentId

    WHERE r.Status IN (
        'Approved',
        'Handed Over',
        'Overdue',
        'Returned'
    )

    ORDER BY
        CASE r.Status
            WHEN 'Handed Over' THEN 1
            WHEN 'Overdue' THEN 2
            WHEN 'Approved' THEN 3
            ELSE 3
        END,
        r.StartDate DESC,
        r.ReservationId DESC
";

$result = $db->query($sql);

ob_start();
?>

<div class="container-fluid py-3">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

        <div>
            <h3 class="mb-1">Booking Management</h3>
            <p class="text-muted mb-0">
                Record equipment handovers and returns.
            </p>
        </div>

        <a href="../fine/manage.php" class="btn btn-outline-primary">
            <i class="fa-solid fa-money-bill-wave me-2"></i>
            Fine Management
        </a>

    </div>

    <?php if ($success): ?>

        <div class="alert alert-success">
            <?= labnexaFineEscape($success) ?>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="alert alert-danger">
            <?= labnexaFineEscape($error) ?>
        </div>

    <?php endif; ?>

    <div class="alert alert-info">

        <strong>Current overdue fine:</strong>

        <?= labnexaFineEscape(
            formatLabNexaLkr($currentRate)
        ) ?>

        per overdue day. All outstanding fines must be paid in cash before a new equipment handover.

    </div>

    <div class="card border-0 shadow-sm">

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>Reservation</th>
                            <th>User</th>
                            <th>Equipment</th>
                            <th>Pickup</th>
                            <th>Approved Return Due</th>
                            <th>Actual Handover</th>
                            <th>Actual Return</th>
                            <th>Days Taken</th>
                            <th>Days Late</th>
                            <th>Status</th>
                            <th>User Outstanding</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($result && $result->num_rows): ?>

                        <?php while ($b = $result->fetch_assoc()): ?>

                            <?php

                            $daysTaken = null;
                            $daysLate = null;

                            if (
                                !empty($b['ActualHandoverDate']) &&
                                !empty($b['ActualReturnDate'])
                            ) {

                                $handover = new DateTimeImmutable(
                                    $b['ActualHandoverDate'],
                                    new DateTimeZone('Asia/Colombo')
                                );

                                $returned = new DateTimeImmutable(
                                    $b['ActualReturnDate'],
                                    new DateTimeZone('Asia/Colombo')
                                );

                                $daysTaken =
                                    (int)$handover->diff($returned)->format('%a') + 1;

                                $daysLate = calculateLabNexaOverdueDays(
                                    $b['EndDate'],
                                    $b['ReturnTime'],
                                    $b['ActualReturnDate']
                                );

                                $daysLate = max(0, (int)$daysLate);
                            }

                            ?>

                            <tr>

                                <td>
                                    #<?= (int)$b['ReservationId'] ?>
                                </td>

                                <td>

                                    <?= labnexaFineEscape(
                                        trim(
                                            $b['FirstName'] . ' ' .
                                            $b['LastName']
                                        )
                                    ) ?>

                                    <div class="small text-muted">
                                        <?= labnexaFineEscape($b['UserName']) ?>
                                    </div>

                                </td>

                                <td>

                                    <?= labnexaFineEscape(
                                        $b['EquipmentName']
                                    ) ?>

                                    <div class="small text-muted">
                                        <?= labnexaFineEscape(
                                            $b['SerialNumber']
                                        ) ?>
                                    </div>

                                </td>

                                <td>

                                    <?= labnexaFineEscape(
                                        date(
                                            'd M Y',
                                            strtotime($b['StartDate'])
                                        )
                                    ) ?>

                                    <div class="small text-muted">
                                        <?= labnexaFineEscape(
                                            substr(
                                                (string)$b['PickupTime'],
                                                0,
                                                5
                                            )
                                        ) ?>
                                    </div>

                                </td>

                                <td>

                                    <?= labnexaFineEscape(
                                        date(
                                            'd M Y',
                                            strtotime($b['EndDate'])
                                        )
                                    ) ?>

                                    <div class="small text-muted">
                                        <?= labnexaFineEscape(
                                            substr(
                                                (string)$b['ReturnTime'],
                                                0,
                                                5
                                            )
                                        ) ?>
                                    </div>

                                </td>

                                <td>
                                    <?= labnexaFineEscape(
                                        bookingFormatDateTime(
                                            $b['ActualHandoverDate']
                                        )
                                    ) ?>
                                </td>

                                <td>
                                    <?= labnexaFineEscape(
                                        bookingFormatDateTime(
                                            $b['ActualReturnDate']
                                        )
                                    ) ?>
                                </td>

                                <td>
                                    <?= $daysTaken !== null
                                        ? (int)$daysTaken . ' day(s)'
                                        : '-' ?>
                                </td>

                                <td>

                                    <?php if ($daysLate !== null): ?>

                                        <span class="<?= $daysLate > 0
                                            ? 'text-danger fw-semibold'
                                            : 'text-success' ?>">

                                            <?= (int)$daysLate ?> day(s)

                                        </span>

                                    <?php else: ?>

                                        -

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <span class="badge <?= $b['Status'] === 'Handed Over'
                                        ? 'bg-primary'
                                        : ($b['Status'] === 'Overdue'
                                            ? 'bg-danger'
                                            : ($b['Status'] === 'Approved'
                                                ? 'bg-warning text-dark'
                                                : 'bg-success')) ?>">

                                        <?= labnexaFineEscape($b['Status']) ?>

                                    </span>

                                    <?php if (
                                        $b['Status'] === 'Returned' &&
                                        $b['FineAmount'] !== null
                                    ): ?>

                                        <div class="small text-muted mt-1">

                                            Fine:

                                            <?= labnexaFineEscape(
                                                formatLabNexaLkr(
                                                    $b['FineAmount']
                                                )
                                            ) ?>

                                            (<?= labnexaFineEscape(
                                                $b['FineStatus']
                                            ) ?>)

                                        </div>

                                    <?php endif; ?>

                                </td>

                                <td class="<?= ((float)$b['UserOutstanding'] > 0.009)
                                    ? 'text-danger fw-semibold'
                                    : '' ?>">

                                    <?= labnexaFineEscape(
                                        formatLabNexaLkr(
                                            $b['UserOutstanding']
                                        )
                                    ) ?>

                                </td>

                                <td>

                                    <?php if ($b['Status'] === 'Approved'): ?>

                                        <?php if ((float)$b['UserOutstanding'] > 0.009): ?>

                                            <!-- HANDOVER DISABLED BECAUSE OF OUTSTANDING FINE -->

                                            <button
                                                type="button"
                                                class="btn btn-sm btn-secondary"
                                                disabled
                                            >
                                                <i class="fa-solid fa-lock me-1"></i>
                                                Hand Over
                                            </button>

                                            <!-- VISIBLE WARNING -->

                                            <div class="alert alert-warning mt-2 mb-0 p-2"
                                                 style="min-width: 220px; max-width: 280px;">

                                                <div class="fw-semibold small mb-1">
                                                    <i class="fa-solid fa-circle-exclamation me-1"></i>
                                                    Handover Restricted
                                                </div>

                                                <div class="small">
                                                    This user has an outstanding fine of
                                                    <strong>
                                                        <?= labnexaFineEscape(
                                                            formatLabNexaLkr(
                                                                $b['UserOutstanding']
                                                            )
                                                        ) ?>
                                                    </strong>.
                                                </div>

                                                <div class="small mt-1">
                                                    Please ensure all outstanding fines are paid
                                                    before handing over the equipment.
                                                </div>

                                                <a href="../fine/manage.php"
                                                   class="btn btn-sm btn-outline-dark mt-2">

                                                    <i class="fa-solid fa-money-bill-wave me-1"></i>
                                                    View Fine Management

                                                </a>

                                            </div>

                                        <?php else: ?>

                                            <!-- NORMAL HANDOVER BUTTON -->

                                            <form method="post"
                                                  onsubmit="return confirm('Confirm that the equipment is physically handed over to this user?')">

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= labnexaFineEscape(
                                                        $_SESSION['csrf_token']
                                                    ) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="reservation_id"
                                                    value="<?= (int)$b['ReservationId'] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="handover"
                                                >

                                                <button class="btn btn-sm btn-primary">

                                                    <i class="fa-solid fa-box-open me-1"></i>
                                                    Hand Over

                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    <?php elseif (
                                        in_array(
                                            $b['Status'],
                                            ['Handed Over', 'Overdue'],
                                            true
                                        )
                                    ): ?>

                                        <form method="post"
                                              onsubmit="return confirm('Confirm that the equipment has been physically returned?')">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= labnexaFineEscape(
                                                    $_SESSION['csrf_token']
                                                ) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="reservation_id"
                                                value="<?= (int)$b['ReservationId'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="return"
                                            >

                                            <button class="btn btn-sm btn-success">

                                                <i class="fa-solid fa-rotate-left me-1"></i>
                                                Confirm Return

                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <span class="text-muted small">
                                            Completed
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="12"
                                class="text-center text-muted py-4">

                                No approved or active bookings found.

                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';
