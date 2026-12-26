
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Reservation Management';
$activePage = 'reservation';

date_default_timezone_set('Asia/Colombo');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/* =====================================================
   APPROVE / REJECT RESERVATION
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    $reservationId = filter_input(INPUT_POST, 'reservation_id', FILTER_VALIDATE_INT);

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {

        $_SESSION['reservation_message'] = [
            'type' => 'danger',
            'text' => 'Invalid request. Please try again.'
        ];

        header('Location: manage.php');
        exit();
    }

    if (!$reservationId || !in_array($action, ['approve', 'reject'], true)) {

        $_SESSION['reservation_message'] = [
            'type' => 'danger',
            'text' => 'Invalid reservation request.'
        ];

        header('Location: manage.php');
        exit();
    }

    try {

        $db->begin_transaction();

        /* GET AND LOCK THE SELECTED RESERVATION */

        $stmt = $db->prepare("
            SELECT
                ReservationId,
                UserId,
                EquipmentId,
                StartDate,
                PickupTime,
                EndDate,
                ReturnTime,
                Purpose,
                Status
            FROM reservations
            WHERE ReservationId = ?
            FOR UPDATE
        ");

        $stmt->bind_param('i', $reservationId);
        $stmt->execute();

        $reservation = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$reservation) {
            throw new Exception('Reservation not found.');
        }

        if ($reservation['Status'] !== 'Pending') {
            throw new Exception('This reservation has already been processed.');
        }


        /* =================================================
           APPROVE RESERVATION
        ================================================= */

        if ($action === 'approve') {

            /*
             * LOCK THE EQUIPMENT ROW.
             *
             * Reserved is an expected status because LabNexa
             * temporarily reserves equipment when a user
             * submits a reservation request.
             */

            $equipmentCheck = $db->prepare("
                SELECT AvailabilityStatus
                FROM equipment
                WHERE EquipmentId = ?
                FOR UPDATE
            ");

            $equipmentCheck->bind_param(
                'i',
                $reservation['EquipmentId']
            );

            $equipmentCheck->execute();

            $equipment = $equipmentCheck->get_result()->fetch_assoc();
            $equipmentCheck->close();

            if (!$equipment) {
                throw new Exception('The requested equipment was not found.');
            }

            /*
             * Allow Available or Reserved.
             * Do not allow Under Maintenance or Unavailable.
             */

            if (!in_array(
                $equipment['AvailabilityStatus'],
                ['Available', 'Reserved'],
                true
            )) {

                throw new Exception(
                    'This equipment cannot be approved because it is under maintenance or unavailable.'
                );
            }


            /*
             * CHECK OVERLAPPING RESERVATIONS.
             *
             * Exclude the current reservation.
             * Check other Pending, Approved and Handed Over
             * reservations to prevent overlapping requests.
             */

            $conflict = $db->prepare("
                SELECT ReservationId
                FROM reservations
                WHERE EquipmentId = ?
                  AND ReservationId <> ?
                  AND Status IN ('Pending', 'Approved', 'Handed Over')
                  AND TIMESTAMP(
                        StartDate,
                        COALESCE(PickupTime, '00:00:00')
                      ) < TIMESTAMP(?, ?)
                  AND TIMESTAMP(
                        EndDate,
                        COALESCE(ReturnTime, '23:59:59')
                      ) > TIMESTAMP(?, ?)
                LIMIT 1
            ");

            $conflict->bind_param(
                'iissss',
                $reservation['EquipmentId'],
                $reservationId,
                $reservation['EndDate'],
                $reservation['ReturnTime'],
                $reservation['StartDate'],
                $reservation['PickupTime']
            );

            $conflict->execute();

            $existingReservation = $conflict->get_result()->fetch_assoc();
            $conflict->close();

            if ($existingReservation) {

                throw new Exception(
                    'This equipment already has another pending, approved or handed-over reservation during the requested period. You cannot approve this request.'
                );
            }


            /*
             * APPROVAL DETAILS
             */

            $newStatus = 'Approved';

            $notificationType = 'RESERVATION_APPROVED';

            $notificationTitle = 'Reservation Approved';

            $notificationMessage =
                'Your reservation request for the selected laboratory equipment has been approved by the administrator. Please check your reservation details.';
        }


        /* =================================================
           REJECT RESERVATION
        ================================================= */

        else {

            $newStatus = 'Rejected';

            $notificationType = 'RESERVATION_REJECTED';

            $notificationTitle = 'Reservation Rejected';

            $notificationMessage =
                'Your reservation request for the selected laboratory equipment has been rejected by the administrator. Please contact the laboratory administrator if you need further information.';
        }


        /* =================================================
           UPDATE RESERVATION STATUS
        ================================================= */

        $update = $db->prepare("
            UPDATE reservations
            SET
                Status = ?,
                ApprovedAt = CASE
                    WHEN ? = 'Approved' THEN NOW()
                    ELSE NULL
                END
            WHERE ReservationId = ?
              AND Status = 'Pending'
        ");

        $update->bind_param(
            'ssi',
            $newStatus,
            $newStatus,
            $reservationId
        );

        $update->execute();

        if ($update->affected_rows !== 1) {
            throw new Exception('Unable to update the reservation.');
        }

        $update->close();


        /* =================================================
           CREATE USER NOTIFICATION
        ================================================= */

        $notificationKey = 'reservation_' .
            $reservationId . '_' .
            strtolower($newStatus);

        $notification = $db->prepare("
            INSERT INTO notifications
            (
                UserId,
                ReservationId,
                NotificationType,
                Title,
                Message,
                IsRead,
                CreatedAt,
                ReadAt,
                NotificationKey
            )
            VALUES (?, ?, ?, ?, ?, 0, NOW(), NULL, ?)
            ON DUPLICATE KEY UPDATE
                Title = VALUES(Title),
                Message = VALUES(Message)
        ");

        $notification->bind_param(
            'iissss',
            $reservation['UserId'],
            $reservationId,
            $notificationType,
            $notificationTitle,
            $notificationMessage,
            $notificationKey
        );

        $notification->execute();
        $notification->close();


        /*
         * RELEASE EQUIPMENT AFTER REJECTION.
         *
         * A rejected request must no longer keep the equipment
         * marked as Reserved. However, preserve Reserved when
         * another active reservation or live temporary hold exists.
         * Preserve maintenance restrictions as well.
         *
         * Only update equipment that is currently Reserved. This
         * avoids overwriting an administrator-set Unavailable or
         * Under Maintenance status.
         */
        if ($action === 'reject') {

            // Lock the equipment row before recalculating its status.
            $equipmentLock = $db->prepare("
                SELECT EquipmentId, AvailabilityStatus
                FROM equipment
                WHERE EquipmentId = ?
                FOR UPDATE
            ");

            $equipmentLock->bind_param('i', $reservation['EquipmentId']);
            $equipmentLock->execute();
            $lockedEquipment = $equipmentLock->get_result()->fetch_assoc();
            $equipmentLock->close();

            if (!$lockedEquipment) {
                throw new Exception('The requested equipment was not found while releasing the rejected reservation.');
            }

            if ($lockedEquipment['AvailabilityStatus'] === 'Reserved') {

                $restoreEquipment = $db->prepare("
                    UPDATE equipment e
                    SET e.AvailabilityStatus = CASE
                        WHEN EXISTS (
                            SELECT 1
                            FROM reservations r
                            WHERE r.EquipmentId = e.EquipmentId
                              AND r.Status IN ('Pending', 'Approved', 'Handed Over', 'Overdue')
                        ) THEN 'Reserved'
                        WHEN EXISTS (
                            SELECT 1
                            FROM maintenance m
                            WHERE m.EquipmentId = e.EquipmentId
                              AND m.Status = 'In Progress'
                        ) THEN 'Under Maintenance'
                        WHEN EXISTS (
                            SELECT 1
                            FROM equipment_reservation_holds h
                            WHERE h.EquipmentId = e.EquipmentId
                              AND h.ExpiresAt > NOW()
                        ) THEN 'Reserved'
                        ELSE 'Available'
                    END
                    WHERE e.EquipmentId = ?
                      AND e.AvailabilityStatus = 'Reserved'
                ");

                $restoreEquipment->bind_param('i', $reservation['EquipmentId']);
                $restoreEquipment->execute();
                $restoreEquipment->close();
            }
        }

        /*
         * IMPORTANT:
         *
         * Approval does not release equipment. Approved equipment
         * remains Reserved until it is physically returned or the
         * reservation is otherwise released.
         */

        $db->commit();

        $_SESSION['reservation_message'] = [
            'type' => 'success',
            'text' => ($action === 'approve')
                ? 'Reservation approved successfully. A notification has been sent to the user.'
                : 'Reservation rejected successfully. A notification has been sent to the user.'
        ];

    } catch (Throwable $e) {

        $db->rollback();

        $_SESSION['reservation_message'] = [
            'type' => 'danger',
            'text' => $e->getMessage()
        ];
    }

    header('Location: manage.php');
    exit();
}


/* =====================================================
   RECONCILE EQUIPMENT LEFT RESERVED WITHOUT AN ACTIVE CLAIM
===================================================== */

/*
 * This also repairs equipment left as Reserved by an older
 * rejected/cancelled request. Do not release equipment while
 * another active reservation or unexpired temporary hold exists.
 * An in-progress maintenance record takes priority over Available.
 * Only currently Reserved equipment is considered, so manually
 * selected Unavailable / Under Maintenance statuses are preserved.
 */
$reconcileEquipmentSql = "
    UPDATE equipment e
    SET e.AvailabilityStatus = CASE
        WHEN EXISTS (
            SELECT 1
            FROM maintenance m
            WHERE m.EquipmentId = e.EquipmentId
              AND m.Status = 'In Progress'
        ) THEN 'Under Maintenance'
        ELSE 'Available'
    END
    WHERE e.AvailabilityStatus = 'Reserved'
      AND NOT EXISTS (
          SELECT 1
          FROM reservations r
          WHERE r.EquipmentId = e.EquipmentId
            AND r.Status IN ('Pending', 'Approved', 'Handed Over', 'Overdue')
      )
      AND NOT EXISTS (
          SELECT 1
          FROM equipment_reservation_holds h
          WHERE h.EquipmentId = e.EquipmentId
            AND h.ExpiresAt > NOW()
      )
";

if (!$db->query($reconcileEquipmentSql)) {
    error_log('LabNexa equipment status reconciliation failed: ' . $db->error);
}


/* =====================================================
   GET FILTERS
===================================================== */

$statusFilter = $_GET['status'] ?? '';

$allowedStatuses = [
    'Pending',
    'Approved',
    'Rejected'
];

$selectedReservationId = filter_input(
    INPUT_GET,
    'reservation_id',
    FILTER_VALIDATE_INT
);

if (!$selectedReservationId || $selectedReservationId <= 0) {
    $selectedReservationId = null;
}


/* =====================================================
   GET RESERVATIONS
===================================================== */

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
        u.UserName,
        u.FirstName,
        u.LastName,
        u.Email,
        e.EquipmentName,
        e.SerialNumber,
        e.AvailabilityStatus
    FROM reservations r
    INNER JOIN users u
        ON r.UserId = u.UserId
    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId
";

$conditions = [];

if (in_array($statusFilter, $allowedStatuses, true)) {
    $conditions[] = "r.Status = ?";
}

if ($selectedReservationId !== null) {
    $conditions[] = "r.ReservationId = ?";
}

if (!empty($conditions)) {
    $sql .= " WHERE " . implode(' AND ', $conditions);
}

$sql .= " ORDER BY
    CASE
        WHEN r.Status = 'Pending' THEN 1
        WHEN r.Status = 'Approved' THEN 2
        ELSE 3
    END,
    r.RequestedAt DESC
";

$stmt = $db->prepare($sql);

$validStatusFilter = in_array(
    $statusFilter,
    $allowedStatuses,
    true
);

if ($validStatusFilter && $selectedReservationId !== null) {

    $stmt->bind_param(
        'si',
        $statusFilter,
        $selectedReservationId
    );

} elseif ($validStatusFilter) {

    $stmt->bind_param('s', $statusFilter);

} elseif ($selectedReservationId !== null) {

    $stmt->bind_param('i', $selectedReservationId);

}

$stmt->execute();

$result = $stmt->get_result();

$reservations = [];

while ($row = $result->fetch_assoc()) {
    $reservations[] = $row;
}

$stmt->close();


/* =====================================================
   RESERVATION STATISTICS
===================================================== */

$statsResult = $db->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN Status = 'Pending' THEN 1 ELSE 0 END) AS pending,
        SUM(CASE WHEN Status = 'Approved' THEN 1 ELSE 0 END) AS approved,
        SUM(CASE WHEN Status = 'Rejected' THEN 1 ELSE 0 END) AS rejected
    FROM reservations
");

$stats = $statsResult->fetch_assoc();

$totalReservations = (int)($stats['total'] ?? 0);
$pendingReservations = (int)($stats['pending'] ?? 0);
$approvedReservations = (int)($stats['approved'] ?? 0);
$rejectedReservations = (int)($stats['rejected'] ?? 0);


/* =====================================================
   FLASH MESSAGE
===================================================== */

$message = $_SESSION['reservation_message'] ?? null;
unset($_SESSION['reservation_message']);


/* =====================================================
   PAGE CONTENT
===================================================== */

ob_start();
?>

<style>

.reservation-heading {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.reservation-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 24px;
}

.reservation-stat-card {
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

.reservation-stat-card h3 {
    color: #102a43;
    font-size: 25px;
    font-weight: 700;
    margin-bottom: 4px;
}

.reservation-stat-card p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.reservation-stat-icon {
    width: 43px;
    height: 43px;
    border-radius: 11px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 18px;
}

.res-total {
    color: #1769aa;
    background: #eaf2ff;
}

.res-pending {
    color: #c58a19;
    background: #fff4df;
}

.res-approved {
    color: #168052;
    background: #e4f5ed;
}

.res-rejected {
    color: #d9534f;
    background: #fff0ed;
}

.reservation-table-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.reservation-table-title {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
}

.reservation-table {
    margin-top: 18px;
}

.reservation-table thead th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    padding: 14px 12px;
    white-space: nowrap;
}

.reservation-table tbody td {
    padding: 13px 12px;
    vertical-align: middle;
    color: #294766;
    font-size: 12px;
}

.reservation-status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.res-status-pending {
    color: #a66b00;
    background: #fff4df;
}

.res-status-approved {
    color: #168052;
    background: #e4f5ed;
}

.res-status-rejected {
    color: #d9534f;
    background: #fff0ed;
}

.reservation-action {
    border: none;
    border-radius: 6px;
    padding: 7px 10px;
    font-size: 11px;
    font-weight: 600;
    cursor: pointer;
    margin: 2px;
}

.reservation-approve {
    color: #fff;
    background: #168052;
}

.reservation-approve:hover {
    background: #116943;
}

.reservation-reject {
    color: #fff;
    background: #d9534f;
}

.reservation-reject:hover {
    background: #bd3e3a;
}

.reservation-filter {
    max-width: 190px;
    min-width: 150px;
    border: 1px solid #dce6f0;
    border-radius: 8px;
    padding: 8px 10px;
    font-size: 12px;
}

.reservation-empty {
    text-align: center;
    padding: 40px 15px !important;
    color: #8798a9 !important;
}

.reservation-selected-row {
    background: #f0f7ff !important;
}

.reservation-selected-label {
    display: inline-block;
    margin-top: 5px;
    padding: 4px 8px;
    background: #eaf2ff;
    color: #1769aa;
    border-radius: 5px;
    font-size: 10px;
    font-weight: 600;
}

.reservation-clear-filter {
    color: #245f87;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
}

.reservation-clear-filter:hover {
    color: #194b6e;
    text-decoration: underline;
}

@media(max-width:768px) {
    .reservation-table-card {
        padding: 15px;
    }
}

</style>


<!-- PAGE HEADING -->

<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

    <div>
        <h3 class="reservation-heading">
            Reservation Management
        </h3>

        <p class="reservation-description">
            Review, approve or reject equipment reservation requests.
        </p>
    </div>

</div>


<!-- MESSAGE -->

<?php if ($message): ?>

    <div class="alert alert-<?= htmlspecialchars($message['type'], ENT_QUOTES, 'UTF-8') ?> alert-dismissible fade show">

        <?= htmlspecialchars($message['text'], ENT_QUOTES, 'UTF-8') ?>

        <button
            type="button"
            class="btn-close"
            data-bs-dismiss="alert">
        </button>

    </div>

<?php endif; ?>


<!-- SELECTED RESERVATION NOTICE -->

<?php if ($selectedReservationId !== null): ?>

    <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center">

        <div>
            <i class="fas fa-info-circle me-2"></i>

            Showing reservation request
            <strong>#<?= (int)$selectedReservationId ?></strong>
        </div>

        <a href="manage.php" class="reservation-clear-filter">
            View All Reservations
        </a>

    </div>

<?php endif; ?>


<!-- STATISTICS -->

<div class="row">

    <div class="col-xl-3 col-md-6 col-sm-6">
        <div class="reservation-stat-card">
            <div>
                <h3><?= number_format($totalReservations) ?></h3>
                <p>Total Reservations</p>
            </div>
            <div class="reservation-stat-icon res-total">
                <i class="fas fa-calendar-alt"></i>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 col-sm-6">
        <div class="reservation-stat-card">
            <div>
                <h3><?= number_format($pendingReservations) ?></h3>
                <p>Pending Requests</p>
            </div>
            <div class="reservation-stat-icon res-pending">
                <i class="fas fa-hourglass-half"></i>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 col-sm-6">
        <div class="reservation-stat-card">
            <div>
                <h3><?= number_format($approvedReservations) ?></h3>
                <p>Approved</p>
            </div>
            <div class="reservation-stat-icon res-approved">
                <i class="fas fa-check-circle"></i>
            </div>
        </div>
    </div>

    <div class="col-xl-3 col-md-6 col-sm-6">
        <div class="reservation-stat-card">
            <div>
                <h3><?= number_format($rejectedReservations) ?></h3>
                <p>Rejected</p>
            </div>
            <div class="reservation-stat-icon res-rejected">
                <i class="fas fa-times-circle"></i>
            </div>
        </div>
    </div>

</div>


<!-- RESERVATION TABLE -->

<div class="reservation-table-card">

    <div class="d-flex flex-wrap justify-content-between align-items-center">

        <div>
            <h5 class="reservation-table-title mb-1">
                Equipment Reservation Requests
            </h5>

            <small class="text-muted">
                View and manage user requests
            </small>
        </div>


        <!-- STATUS FILTER -->

        <form method="GET">

            <?php if ($selectedReservationId !== null): ?>

                <input
                    type="hidden"
                    name="reservation_id"
                    value="<?= (int)$selectedReservationId ?>">

            <?php endif; ?>

            <select
                name="status"
                class="reservation-filter"
                onchange="this.form.submit()">

                <option value="">All Reservations</option>

                <option value="Pending"
                    <?= $statusFilter === 'Pending' ? 'selected' : '' ?>>
                    Pending
                </option>

                <option value="Approved"
                    <?= $statusFilter === 'Approved' ? 'selected' : '' ?>>
                    Approved
                </option>

                <option value="Rejected"
                    <?= $statusFilter === 'Rejected' ? 'selected' : '' ?>>
                    Rejected
                </option>

            </select>

        </form>

    </div>


    <div class="table-responsive">

        <table class="table table-hover reservation-table">

            <thead>
                <tr>
                    <th>RESERVATION</th>
                    <th>USER</th>
                    <th>EQUIPMENT</th>
                    <th>START</th>
                    <th>END</th>
                    <th>PURPOSE</th>
                    <th>STATUS</th>
                    <th>ACTIONS</th>
                </tr>
            </thead>

            <tbody>

            <?php if (count($reservations) > 0): ?>

                <?php foreach ($reservations as $reservation): ?>

                    <?php

                    $statusClass = 'res-status-pending';

                    if ($reservation['Status'] === 'Approved') {
                        $statusClass = 'res-status-approved';
                    } elseif ($reservation['Status'] === 'Rejected') {
                        $statusClass = 'res-status-rejected';
                    }

                    $userName = trim(
                        ($reservation['FirstName'] ?? '') . ' ' .
                        ($reservation['LastName'] ?? '')
                    );

                    $isSelectedReservation =
                        $selectedReservationId !== null
                        && (int)$reservation['ReservationId'] === $selectedReservationId;

                    ?>

                    <tr class="<?= $isSelectedReservation ? 'reservation-selected-row' : '' ?>">

                        <td>
                            <strong>
                                #<?= (int)$reservation['ReservationId'] ?>
                            </strong>

                            <?php if ($isSelectedReservation): ?>
                                <br>
                                <span class="reservation-selected-label">
                                    <i class="fas fa-eye me-1"></i>
                                    Selected Request
                                </span>
                            <?php endif; ?>

                            <br>

                            <small class="text-muted">
                                <?= htmlspecialchars($reservation['RequestedAt'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                            </small>
                        </td>


                        <td>
                            <strong>
                                <?= htmlspecialchars($userName ?: $reservation['UserName'], ENT_QUOTES, 'UTF-8') ?>
                            </strong>
                            <br>
                            <small class="text-muted">
                                <?= htmlspecialchars($reservation['Email'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                            </small>
                        </td>


                        <td>
                            <strong>
                                <?= htmlspecialchars($reservation['EquipmentName'], ENT_QUOTES, 'UTF-8') ?>
                            </strong>
                            <br>
                            <small class="text-muted">
                                <?= htmlspecialchars($reservation['SerialNumber'], ENT_QUOTES, 'UTF-8') ?>
                            </small>
                        </td>


                        <td>
                            <?= htmlspecialchars($reservation['StartDate'], ENT_QUOTES, 'UTF-8') ?>
                            <br>
                            <small class="text-muted">
                                <?= htmlspecialchars($reservation['PickupTime'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                            </small>
                        </td>


                        <td>
                            <?= htmlspecialchars($reservation['EndDate'], ENT_QUOTES, 'UTF-8') ?>
                            <br>
                            <small class="text-muted">
                                <?= htmlspecialchars($reservation['ReturnTime'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                            </small>
                        </td>


                        <td>
                            <?= htmlspecialchars($reservation['Purpose'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        </td>


                        <td>
                            <span class="reservation-status <?= $statusClass ?>">
                                <?= htmlspecialchars($reservation['Status'], ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </td>


                        <td class="text-nowrap">

                            <?php if ($reservation['Status'] === 'Pending'): ?>

                                <!-- APPROVE -->

                                <form
                                    method="POST"
                                    style="display:inline-block;"
                                    onsubmit="return confirm('Are you sure you want to approve this reservation?');">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                                    <input
                                        type="hidden"
                                        name="reservation_id"
                                        value="<?= (int)$reservation['ReservationId'] ?>">

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="approve">

                                    <button
                                        type="submit"
                                        class="reservation-action reservation-approve">

                                        <i class="fas fa-check"></i>
                                        Approve

                                    </button>

                                </form>


                                <!-- REJECT -->

                                <form
                                    method="POST"
                                    style="display:inline-block;"
                                    onsubmit="return confirm('Are you sure you want to reject this reservation?');">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                                    <input
                                        type="hidden"
                                        name="reservation_id"
                                        value="<?= (int)$reservation['ReservationId'] ?>">

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="reject">

                                    <button
                                        type="submit"
                                        class="reservation-action reservation-reject">

                                        <i class="fas fa-times"></i>
                                        Reject

                                    </button>

                                </form>

                            <?php else: ?>

                                <small class="text-muted">
                                    Already processed
                                </small>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="8" class="reservation-empty">
                        <i class="fas fa-calendar-times fa-2x mb-3"></i>
                        <br>

                        <?php if ($selectedReservationId !== null): ?>

                            Reservation request #<?= (int)$selectedReservationId ?>
                            could not be found.

                        <?php else: ?>

                            No reservation requests found.

                        <?php endif; ?>

                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';

?>
