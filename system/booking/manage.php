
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

                /* CHECK ALL OUTSTANDING FINES */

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
                                IF(PaidAmount > 0, 'Partial', 'Unpaid')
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
   BOOKING STATISTICS
========================================================= */

$statsResult = $db->query("
    SELECT
        COUNT(*) AS total,

        SUM(
            CASE
                WHEN Status = 'Approved'
                THEN 1 ELSE 0
            END
        ) AS approved,

        SUM(
            CASE
                WHEN Status IN ('Handed Over', 'Overdue')
                     AND ActualReturnDate IS NULL
                THEN 1 ELSE 0
            END
        ) AS handed_over,

        SUM(
            CASE
                WHEN ActualHandoverDate IS NOT NULL
                     AND ActualReturnDate IS NULL
                     AND TIMESTAMP(
                         EndDate,
                         COALESCE(TIME(ReturnTime), '23:59:59')
                     ) < NOW()
                     AND Status IN ('Handed Over', 'Overdue')
                THEN 1 ELSE 0
            END
        ) AS overdue

    FROM reservations

    WHERE Status IN (
        'Approved',
        'Handed Over',
        'Overdue',
        'Returned'
    )
");

if (!$statsResult) {
    throw new RuntimeException(
        'Could not retrieve booking statistics: ' . $db->error
    );
}

$bookingStats = $statsResult->fetch_assoc();

$totalBookings = (int)($bookingStats['total'] ?? 0);
$approvedBookings = (int)($bookingStats['approved'] ?? 0);
$handedOverBookings = (int)($bookingStats['handed_over'] ?? 0);
$overdueBookings = (int)($bookingStats['overdue'] ?? 0);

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
            SELECT SUM(
                GREATEST(lf.TotalFee - lf.PaidAmount, 0)
            )
            FROM late_fees lf
            INNER JOIN reservations rr
                ON rr.ReservationId = lf.ReservationId
            WHERE rr.UserId = r.UserId
              AND lf.FeeStatus <> 'Waived'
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

    ORDER BY r.ReservationId DESC
";

$result = $db->query($sql);

if (!$result) {
    throw new RuntimeException(
        'Could not retrieve booking records: ' . $db->error
    );
}

ob_start();
?>

<style>
.booking-page {
    padding: 25px;
    color: #294766;
}

.booking-page .booking-heading {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.booking-page .booking-subtitle {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 0;
}

/* BOOKING STATISTIC CARDS */

.booking-stat-card {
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

.booking-stat-card h3 {
    color: #102a43;
    font-size: 25px;
    font-weight: 700;
    margin-bottom: 4px;
}

.booking-stat-card p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.booking-stat-icon {
    width: 43px;
    height: 43px;
    border-radius: 11px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 18px;
}

.booking-total {
    color: #1769aa;
    background: #eaf2ff;
}

.booking-approved {
    color: #168052;
    background: #e4f5ed;
}

.booking-handed {
    color: #1769aa;
    background: #eaf2ff;
}

.booking-overdue {
    color: #d9534f;
    background: #fff0ed;
}

.booking-page .top-action {
    background: #245f87;
    border: 1px solid #245f87;
    color: #fff;
    border-radius: 7px;
    font-size: 12px;
    font-weight: 600;
    padding: 9px 17px;
    text-decoration: none;
    white-space: nowrap;
}

.booking-page .top-action:hover {
    background: #194b6e;
    border-color: #194b6e;
    color: #fff;
}

.booking-page .top-action.fine-action {
    background: #fff;
    color: #245f87;
    border-color: #245f87;
}

.booking-page .top-action.fine-action:hover {
    background: #245f87;
    color: #fff;
}

.booking-page .booking-alert {
    border: none;
    border-radius: 9px;
    padding: 14px 17px;
    font-size: 12px;
    line-height: 1.7;
}

.booking-page .booking-info {
    background: #eaf3fa;
    color: #245f87;
    border-left: 4px solid #245f87;
}

.booking-page .booking-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.booking-page .booking-search-filter {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 15px;
}

.booking-page .search-box {
    position: relative;
    flex: 1;
    min-width: 220px;
    max-width: 420px;
}

.booking-page .search-box i {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    color: #8295a8;
    font-size: 13px;
}

.booking-page .search-box input {
    width: 100%;
    height: 40px;
    padding: 8px 12px 8px 36px;
    border: 1px solid #dce5ee;
    border-radius: 7px;
    font-size: 12px;
    color: #294766;
    outline: none;
}

.booking-page .search-box input:focus {
    border-color: #245f87;
    box-shadow: 0 0 0 3px rgba(36,95,135,.10);
}

/* BOOKING CATEGORY TABS */

.booking-page .booking-category-tabs {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    margin: 5px 0 18px;
    border-bottom: 1px solid #e9eff5;
}

.booking-page .booking-tab {
    border: none;
    background: transparent;
    color: #71869d;
    padding: 11px 16px;
    font-size: 12px;
    font-weight: 600;
    border-bottom: 3px solid transparent;
    cursor: pointer;
    transition: all .2s ease;
    margin-bottom: -1px;
}

.booking-page .booking-tab:hover {
    color: #245f87;
    background: #f5f8fc;
}

.booking-page .booking-tab.active {
    color: #245f87;
    border-bottom-color: #245f87;
}

/* CATEGORY COUNT BADGES */

.booking-page .booking-tab-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 21px;
    height: 21px;
    padding: 0 6px;
    margin-left: 4px;
    border-radius: 20px;
    background: #edf2f7;
    color: #71869d;
    font-size: 10px;
    font-weight: 700;
}

.booking-page .booking-tab.active .booking-tab-count {
    background: #e3eff8;
    color: #245f87;
}

.booking-page .result-count {
    color: #8295a8;
    font-size: 11px;
    margin-bottom: 12px;
}

.booking-page .table-responsive {
    border-radius: 8px;
}

.booking-page table {
    margin-bottom: 0;
    min-width: 1250px;
}

.booking-page table thead th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    padding: 14px 12px;
    white-space: nowrap;
    border-bottom: 1px solid #e9eff5;
}

.booking-page table tbody td {
    padding: 13px 12px;
    vertical-align: middle;
    font-size: 12px;
    color: #294766;
    border-bottom: 1px solid #edf1f5;
}

.booking-page table tbody tr:last-child td {
    border-bottom: none;
}

.booking-page table tbody tr:hover {
    background: #f8fbfe;
}

.booking-page .small.text-muted {
    font-size: 11px;
    color: #8295a8 !important;
}

.booking-page .booking-status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.booking-page .status-approved {
    background: #fff4dc;
    color: #986b12;
}

.booking-page .status-handed {
    background: #eaf2ff;
    color: #1769aa;
}

.booking-page .status-overdue {
    background: #fdebea;
    color: #b42318;
}

.booking-page .status-returned {
    background: #e4f5ed;
    color: #168052;
}

.booking-page .btn {
    font-size: 11px;
    font-weight: 600;
    border-radius: 6px;
    padding: 7px 11px;
    white-space: nowrap;
}

.booking-page .btn-primary {
    background: #245f87;
    border-color: #245f87;
}

.booking-page .btn-primary:hover {
    background: #194b6e;
    border-color: #194b6e;
}

.booking-page .btn-success {
    background: #168052;
    border-color: #168052;
}

.booking-page .btn-success:hover {
    background: #116b43;
    border-color: #116b43;
}

.booking-page .btn-secondary {
    background: #8295a8;
    border-color: #8295a8;
}

.booking-page .alert-warning {
    background: #fff8e8;
    border: 1px solid #f5dfaa;
    color: #856404;
    border-radius: 8px;
}

.booking-page .alert-warning .btn-outline-dark {
    color: #245f87;
    border-color: #245f87;
    background: #fff;
}

.booking-page .alert-warning .btn-outline-dark:hover {
    color: #fff;
    background: #245f87;
}

.booking-page .text-danger {
    color: #c0392b !important;
}

.booking-page .text-success {
    color: #168052 !important;
}

@media (max-width: 768px) {
    .booking-page {
        padding: 15px;
    }

    .booking-page .booking-card {
        padding: 15px;
    }

    .booking-page .booking-heading {
        font-size: 20px;
    }

    .booking-page .search-box {
        max-width: 100%;
    }
}

@media (max-width: 576px) {
    .booking-page .booking-category-tabs {
        gap: 2px;
    }

    .booking-page .booking-tab {
        padding: 10px 9px;
        font-size: 11px;
    }
}
</style>

<div class="booking-page">

    <!-- PAGE HEADING AND NAVIGATION -->

    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">

        <div>
            <h3 class="booking-heading">Booking Management</h3>

            <p class="booking-subtitle">
                Record equipment handovers and returns.
            </p>
        </div>

        <div class="d-flex align-items-center flex-wrap gap-2 ms-auto">

            <a href="../dashboard.php"
               class="btn top-action"
               onclick="if (document.referrer && new URL(document.referrer).origin === window.location.origin) { history.back(); return false; }">

                <i class="fas fa-chevron-left me-2"></i>
                Back

            </a>

            <a href="../dashboard.php" class="btn top-action">

                <i class="fas fa-home me-2"></i>
                Home

            </a>

            <a href="../fine/manage.php" class="btn top-action fine-action">

                <i class="fa-solid fa-money-bill-wave me-2"></i>
                Fine Management

            </a>

        </div>

    </div>

    <?php if ($success): ?>

        <div class="alert alert-success booking-alert">
            <?= labnexaFineEscape($success) ?>
        </div>

    <?php endif; ?>

    <?php if ($error): ?>

        <div class="alert alert-danger booking-alert">
            <?= labnexaFineEscape($error) ?>
        </div>

    <?php endif; ?>

    <!-- BOOKING STATISTICS -->

    <div class="row">

        <div class="col-xl-3 col-md-6 col-sm-6">
            <div class="booking-stat-card">
                <div>
                    <h3><?= number_format($totalBookings) ?></h3>
                    <p>Total Bookings</p>
                </div>
                <div class="booking-stat-icon booking-total">
                    <i class="fas fa-calendar-alt"></i>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 col-sm-6">
            <div class="booking-stat-card">
                <div>
                    <h3><?= number_format($approvedBookings) ?></h3>
                    <p>Approved</p>
                </div>
                <div class="booking-stat-icon booking-approved">
                    <i class="fas fa-check-circle"></i>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 col-sm-6">
            <div class="booking-stat-card">
                <div>
                    <h3><?= number_format($handedOverBookings) ?></h3>
                    <p>Handed Over</p>
                </div>
                <div class="booking-stat-icon booking-handed">
                    <i class="fas fa-box-open"></i>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 col-sm-6">
            <div class="booking-stat-card">
                <div>
                    <h3><?= number_format($overdueBookings) ?></h3>
                    <p>Overdue</p>
                </div>
                <div class="booking-stat-icon booking-overdue">
                    <i class="fas fa-exclamation-circle"></i>
                </div>
            </div>
        </div>

    </div>

    <div class="alert booking-alert booking-info mb-4">

        <strong>Current overdue fine:</strong>

        <?= labnexaFineEscape(
            formatLabNexaLkr($currentRate)
        ) ?>

        per overdue day. All outstanding fines must be paid in cash before a new equipment handover.

    </div>

    <div class="booking-card">

        <!-- SEARCH -->

        <div class="booking-search-filter">

            <div class="search-box">

                <i class="fa-solid fa-search"></i>

                <input
                    type="search"
                    id="bookingSearch"
                    placeholder="Search reservation, user or equipment..."
                    autocomplete="off"
                >

            </div>

        </div>

        <!-- BOOKING STATUS CATEGORY TABS -->

        <div class="booking-category-tabs">

            <button
                type="button"
                class="booking-tab active"
                data-status="all">

                All
                <span class="booking-tab-count" id="countAll">0</span>

            </button>

            <button
                type="button"
                class="booking-tab"
                data-status="Approved">

                Approved
                <span class="booking-tab-count" id="countApproved">0</span>

            </button>

            <button
                type="button"
                class="booking-tab"
                data-status="Handed Over">

                Handed Over
                <span class="booking-tab-count" id="countHandedOver">0</span>

            </button>

            <button
                type="button"
                class="booking-tab"
                data-status="Overdue">

                Overdue
                <span class="booking-tab-count" id="countOverdue">0</span>

            </button>

            <button
                type="button"
                class="booking-tab"
                data-status="Returned">

                Returned
                <span class="booking-tab-count" id="countReturned">0</span>

            </button>

        </div>

        <div class="result-count" id="bookingResultCount">
            Showing all booking records
        </div>

        <div class="table-responsive">

            <table class="table table-hover align-middle" id="bookingTable">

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

                        <tr data-status="<?= labnexaFineEscape($b['Status']) ?>">

                            <td>
                                <strong>#<?= (int)$b['ReservationId'] ?></strong>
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

                                <span class="booking-status <?= $b['Status'] === 'Handed Over'
                                    ? 'status-handed'
                                    : ($b['Status'] === 'Overdue'
                                        ? 'status-overdue'
                                        : ($b['Status'] === 'Approved'
                                            ? 'status-approved'
                                            : 'status-returned')) ?>">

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

                                        <button
                                            type="button"
                                            class="btn btn-sm btn-secondary"
                                            disabled
                                        >
                                            <i class="fa-solid fa-lock me-1"></i>
                                            Hand Over
                                        </button>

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

                                    <?php if ((float)$b['UserOutstanding'] > 0.009): ?>

                                        <a href="../fine/manage.php"
                                           class="btn btn-sm btn-primary">

                                            <i class="fa-solid fa-money-bill-wave me-1"></i>
                                            Pay Fine

                                        </a>

                                    <?php else: ?>

                                        <span class="text-muted small">
                                            Completed
                                        </span>

                                    <?php endif; ?>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                    <tr id="bookingNoResults" style="display:none;">
                        <td colspan="12" class="text-center text-muted py-4">
                            <i class="fa-solid fa-search me-1"></i>
                            No matching booking records found.
                        </td>
                    </tr>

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

<script>
document.addEventListener('DOMContentLoaded', function () {

    const searchInput = document.getElementById('bookingSearch');
    const categoryTabs = document.querySelectorAll('.booking-tab');
    const table = document.getElementById('bookingTable');
    const resultCount = document.getElementById('bookingResultCount');
    const noResults = document.getElementById('bookingNoResults');

    if (!searchInput || !table) {
        return;
    }

    let selectedStatus = 'all';

    // Get all booking records once.
    const rows = Array.from(
        table.querySelectorAll('tbody tr[data-status]')
    );

    /* =============================================
       UPDATE CATEGORY COUNTS
    ============================================= */

    function updateCategoryCounts() {

        const counts = {
            all: rows.length,
            Approved: 0,
            'Handed Over': 0,
            Overdue: 0,
            Returned: 0
        };

        rows.forEach(function (row) {

            const status = row.getAttribute('data-status');

            if (Object.prototype.hasOwnProperty.call(counts, status)) {
                counts[status]++;
            }

        });

        document.getElementById('countAll').textContent =
            counts.all;

        document.getElementById('countApproved').textContent =
            counts.Approved;

        document.getElementById('countHandedOver').textContent =
            counts['Handed Over'];

        document.getElementById('countOverdue').textContent =
            counts.Overdue;

        document.getElementById('countReturned').textContent =
            counts.Returned;
    }

    /* =============================================
       FILTER BOOKING RECORDS
    ============================================= */

    function filterBookings() {

        const searchValue = searchInput.value
            .trim()
            .toLowerCase();

        let visibleCount = 0;

        rows.forEach(function (row) {

            const rowText = row.textContent.toLowerCase();
            const rowStatus = row.getAttribute('data-status');

            const matchesSearch =
                searchValue === '' ||
                rowText.includes(searchValue);

            const matchesStatus =
                selectedStatus === 'all' ||
                rowStatus === selectedStatus;

            if (matchesSearch && matchesStatus) {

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

        resultCount.textContent =
            'Showing ' + visibleCount +
            ' of ' + rows.length + ' booking record(s)';
    }

    /* =============================================
       CATEGORY TAB CLICK EVENTS
    ============================================= */

    categoryTabs.forEach(function (tab) {

        tab.addEventListener('click', function () {

            categoryTabs.forEach(function (item) {
                item.classList.remove('active');
            });

            this.classList.add('active');

            selectedStatus = this.getAttribute('data-status');

            filterBookings();

        });

    });

    /* =============================================
       SEARCH EVENT
    ============================================= */

    searchInput.addEventListener('input', filterBookings);

    /* =============================================
       INITIALIZE COUNTS AND FILTER
    ============================================= */

    updateCategoryCounts();
    filterBookings();

});
</script>

<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';
?>
