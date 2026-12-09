
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Reservation Management';
$activePage = 'reservation';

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

        // Get the reservation and lock its record.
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


        /* CHECK EQUIPMENT AVAILABILITY BEFORE APPROVAL */

        if ($action === 'approve') {

            $conflict = $db->prepare("
                SELECT ReservationId
                FROM reservations
                WHERE EquipmentId = ?
                  AND ReservationId <> ?
                  AND Status = 'Approved'
                  AND TIMESTAMP(StartDate, PickupTime)
                      < TIMESTAMP(?, ?)
                  AND TIMESTAMP(EndDate, ReturnTime)
                      > TIMESTAMP(?, ?)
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
                    'This equipment already has an approved reservation during the requested period. You cannot approve this request.'
                );
            }

            // Equipment must be active and available.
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

            if ($equipment['AvailabilityStatus'] !== 'Available') {
                throw new Exception(
                    'This equipment is not currently available. It may be deactivated, reserved or under maintenance.'
                );
            }

            $newStatus = 'Approved';
            $notificationType = 'RESERVATION_APPROVED';
            $notificationTitle = 'Reservation Approved';
            $notificationMessage =
                'Your reservation request for the selected laboratory equipment has been approved by the administrator. Please check your reservation details.';
        }


        /* REJECT RESERVATION */

        else {

            $newStatus = 'Rejected';
            $notificationType = 'RESERVATION_REJECTED';
            $notificationTitle = 'Reservation Rejected';
            $notificationMessage =
                'Your reservation request for the selected laboratory equipment has been rejected by the administrator. Please contact the laboratory administrator if you need further information.';
        }


        /* UPDATE RESERVATION STATUS */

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


        /* CREATE USER NOTIFICATION */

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


        // Commit reservation update and notification together.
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
   GET RESERVATIONS
===================================================== */

$statusFilter = $_GET['status'] ?? '';

$allowedStatuses = [
    'Pending',
    'Approved',
    'Rejected'
];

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

if (in_array($statusFilter, $allowedStatuses, true)) {
    $sql .= " WHERE r.Status = ? ";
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

if (in_array($statusFilter, $allowedStatuses, true)) {
    $stmt->bind_param('s', $statusFilter);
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

    <div class="alert alert-<?= htmlspecialchars($message['type']) ?> alert-dismissible fade show">

        <?= htmlspecialchars($message['text']) ?>

        <button
            type="button"
            class="btn-close"
            data-bs-dismiss="alert">
        </button>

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

                    ?>

                    <tr>

                        <td>
                            <strong>
                                #<?= (int)$reservation['ReservationId'] ?>
                            </strong>
                            <br>
                            <small class="text-muted">
                                <?= htmlspecialchars($reservation['RequestedAt'] ?? '') ?>
                            </small>
                        </td>


                        <td>
                            <strong>
                                <?= htmlspecialchars($userName ?: $reservation['UserName']) ?>
                            </strong>
                            <br>
                            <small class="text-muted">
                                <?= htmlspecialchars($reservation['Email'] ?? '') ?>
                            </small>
                        </td>


                        <td>
                            <strong>
                                <?= htmlspecialchars($reservation['EquipmentName']) ?>
                            </strong>
                            <br>
                            <small class="text-muted">
                                <?= htmlspecialchars($reservation['SerialNumber']) ?>
                            </small>
                        </td>


                        <td>
                            <?= htmlspecialchars($reservation['StartDate']) ?>
                            <br>
                            <small class="text-muted">
                                <?= htmlspecialchars($reservation['PickupTime']) ?>
                            </small>
                        </td>


                        <td>
                            <?= htmlspecialchars($reservation['EndDate']) ?>
                            <br>
                            <small class="text-muted">
                                <?= htmlspecialchars($reservation['ReturnTime']) ?>
                            </small>
                        </td>


                        <td>
                            <?= htmlspecialchars($reservation['Purpose']) ?>
                        </td>


                        <td>
                            <span class="reservation-status <?= $statusClass ?>">
                                <?= htmlspecialchars($reservation['Status']) ?>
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
                                        value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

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
                                        value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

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
                        No reservation requests found.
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
