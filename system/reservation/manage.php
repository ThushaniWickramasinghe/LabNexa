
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
   APPROVE / REJECT / CANCEL RESERVATION
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    $reservationId = filter_input(INPUT_POST, 'reservation_id', FILTER_VALIDATE_INT);
    $rejectionReason = trim($_POST['rejection_reason'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {

        $_SESSION['reservation_message'] = [
            'type' => 'danger',
            'text' => 'Invalid request. Please try again.'
        ];

        header('Location: manage.php');
        exit();
    }

    if (!$reservationId || !in_array($action, ['approve', 'reject', 'cancel'], true)) {

        $_SESSION['reservation_message'] = [
            'type' => 'danger',
            'text' => 'Invalid reservation request.'
        ];

        header('Location: manage.php');
        exit();
    }

    if ($action === 'reject') {

        if ($rejectionReason === '') {
            $_SESSION['reservation_message'] = [
                'type' => 'danger',
                'text' => 'Please provide a reason for rejecting the reservation.'
            ];

            header('Location: manage.php');
            exit();
        }

        if (strlen($rejectionReason) > 1000) {
            $_SESSION['reservation_message'] = [
                'type' => 'danger',
                'text' => 'The rejection reason cannot exceed 1000 characters.'
            ];

            header('Location: manage.php');
            exit();
        }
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
                Status,
                ActualHandoverDate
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

        if ($action === 'approve' || $action === 'reject') {

            if ($reservation['Status'] !== 'Pending') {
                throw new Exception('Only Pending reservations can be approved or rejected.');
            }

        } elseif ($action === 'cancel') {

            if ($reservation['Status'] !== 'Approved') {
                throw new Exception('Only Approved reservations can be cancelled by the administrator.');
            }

            if (!empty($reservation['ActualHandoverDate'])) {
                throw new Exception('This reservation cannot be cancelled because the equipment has already been handed over.');
            }
        }


        /* APPROVE RESERVATION */

        if ($action === 'approve') {

            $equipmentCheck = $db->prepare("
                SELECT AvailabilityStatus
                FROM equipment
                WHERE EquipmentId = ?
                FOR UPDATE
            ");

            $equipmentCheck->bind_param('i', $reservation['EquipmentId']);
            $equipmentCheck->execute();

            $equipment = $equipmentCheck->get_result()->fetch_assoc();
            $equipmentCheck->close();

            if (!$equipment) {
                throw new Exception('The requested equipment was not found.');
            }

            if (!in_array($equipment['AvailabilityStatus'], ['Available', 'Reserved'], true)) {
                throw new Exception(
                    'This equipment cannot be approved because it is under maintenance or unavailable.'
                );
            }

            /* CHECK OVERLAPPING RESERVATIONS */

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

            $newStatus = 'Approved';
            $notificationType = 'RESERVATION_APPROVED';
            $notificationTitle = 'Reservation Approved';

            $notificationMessage =
                'Your reservation request for the selected laboratory equipment has been approved by the administrator. Please check your reservation details.';
        }


        /* REJECT RESERVATION */

        elseif ($action === 'reject') {

            $newStatus = 'Rejected';
            $notificationType = 'RESERVATION_REJECTED';
            $notificationTitle = 'Reservation Rejected';

            $notificationMessage =
                'Your reservation request for the selected laboratory equipment has been rejected by the administrator.'
                . "\n\nReason for rejection:\n"
                . $rejectionReason
                . "\n\nPlease contact the laboratory administrator if you need further information.";
        }


        /* CANCEL RESERVATION */

        else {

            $newStatus = 'Cancelled';
            $notificationType = 'RESERVATION_CANCELLED';
            $notificationTitle = 'Reservation Cancelled by Administrator';

            $notificationMessage =
                'Your approved reservation for the selected laboratory equipment has been cancelled by the administrator before handover. Please check your reservation details or contact the laboratory administrator if you need further information.';
        }


        /* UPDATE RESERVATION STATUS */

        if ($action === 'cancel') {

            $update = $db->prepare("
                UPDATE reservations
                SET Status = 'Cancelled'
                WHERE ReservationId = ?
                  AND Status = 'Approved'
                  AND ActualHandoverDate IS NULL
            ");

            $update->bind_param('i', $reservationId);

        } else {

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

            $update->bind_param('ssi', $newStatus, $newStatus, $reservationId);
        }

        $update->execute();

        if ($update->affected_rows !== 1) {
            throw new Exception('Unable to update the reservation.');
        }

        $update->close();


        /* RECORD ADMINISTRATOR CANCELLATION AUDIT HISTORY */

        if ($action === 'cancel') {

            $adminId = (int)($_SESSION['USERID'] ?? 0);

            if ($adminId <= 0) {
                throw new Exception(
                    'Unable to identify the administrator performing this cancellation.'
                );
            }

            $adminName = trim(
                (string)($_SESSION['FIRSTNAME'] ?? '') . ' ' .
                (string)($_SESSION['LASTNAME'] ?? '')
            );

            if ($adminName === '') {
                $adminName = 'Administrator';
            }

            $previousStatus = (string)$reservation['Status'];
            $equipmentId = (int)$reservation['EquipmentId'];
            $cancelledAt = date('Y-m-d H:i:s');

            $equipmentNameStmt = $db->prepare("
                SELECT EquipmentName
                FROM equipment
                WHERE EquipmentId = ?
            ");

            if (!$equipmentNameStmt) {
                throw new Exception(
                    'Unable to retrieve equipment details for cancellation audit history.'
                );
            }

            $equipmentNameStmt->bind_param('i', $equipmentId);

            if (!$equipmentNameStmt->execute()) {
                throw new Exception(
                    'Unable to retrieve equipment details for cancellation audit history.'
                );
            }

            $equipmentData = $equipmentNameStmt->get_result()->fetch_assoc();
            $equipmentNameStmt->close();

            if (!$equipmentData) {
                throw new Exception(
                    'Equipment not found for cancellation audit history.'
                );
            }

            $equipmentName = (string)$equipmentData['EquipmentName'];

            $auditSql = "
                INSERT INTO reservation_cancellation_audit (
                    ReservationId,
                    EquipmentId,
                    EquipmentName,
                    PreviousStatus,
                    ActorType,
                    ActorUserId,
                    ActorName,
                    Action,
                    CancelledAt
                )
                VALUES (?, ?, ?, ?, 'Administrator', ?, ?, 'Cancelled', ?)
            ";

            $auditStmt = $db->prepare($auditSql);

            if (!$auditStmt) {
                throw new Exception(
                    'Unable to prepare the administrator cancellation audit record. ' .
                    $db->error
                );
            }

            $auditStmt->bind_param(
                'iississ',
                $reservationId,
                $equipmentId,
                $equipmentName,
                $previousStatus,
                $adminId,
                $adminName,
                $cancelledAt
            );

            if (!$auditStmt->execute()) {
                throw new Exception(
                    'Unable to save the administrator cancellation audit record. ' .
                    $auditStmt->error
                );
            }

            $auditStmt->close();
        }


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


        /* RELEASE EQUIPMENT AFTER REJECTION OR CANCELLATION */

        if (in_array($action, ['reject', 'cancel'], true)) {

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


        /* APPROVAL DOES NOT RELEASE EQUIPMENT */

        $db->commit();

        $_SESSION['reservation_message'] = [
            'type' => 'success',
            'text' => ($action === 'approve')
                ? 'Reservation approved successfully. A notification has been sent to the user.'
                : (($action === 'reject')
                    ? 'Reservation rejected successfully. The rejection reason has been sent to the user.'
                    : 'Approved reservation cancelled successfully. A notification has been sent to the user.')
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
    'Handed Over',
    'Rejected',
    'Cancelled',
    'Returned'
];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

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
        r.ActualHandoverDate,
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

if ($statusFilter !== '') {
    $conditions[] = "r.Status = ?";
}

if ($selectedReservationId !== null) {
    $conditions[] = "r.ReservationId = ?";
}

if (!empty($conditions)) {
    $sql .= " WHERE " . implode(' AND ', $conditions);
}

$sql .= " ORDER BY r.ReservationId DESC";

$stmt = $db->prepare($sql);

if ($statusFilter !== '' && $selectedReservationId !== null) {

    $stmt->bind_param('si', $statusFilter, $selectedReservationId);

} elseif ($statusFilter !== '') {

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
        SUM(CASE WHEN Status = 'Handed Over' THEN 1 ELSE 0 END) AS handed_over,
        SUM(CASE WHEN Status = 'Rejected' THEN 1 ELSE 0 END) AS rejected,
        SUM(CASE WHEN Status = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled,
        SUM(CASE WHEN Status = 'Returned' THEN 1 ELSE 0 END) AS returned
    FROM reservations
");

$stats = $statsResult
    ? $statsResult->fetch_assoc()
    : [];

$totalReservations = (int)($stats['total'] ?? 0);
$pendingReservations = (int)($stats['pending'] ?? 0);
$approvedReservations = (int)($stats['approved'] ?? 0);
$handedOverReservations = (int)($stats['handed_over'] ?? 0);
$rejectedReservations = (int)($stats['rejected'] ?? 0);
$cancelledReservations = (int)($stats['cancelled'] ?? 0);
$returnedReservations = (int)($stats['returned'] ?? 0);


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

/* RESERVATION CATEGORY TABS */

.reservation-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 22px;
    margin-bottom: 18px;
    border-bottom: 1px solid #e9eff5;
}

.reservation-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 10px 16px;
    color: #71869d;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    border-bottom: 2px solid transparent;
    margin-bottom: -1px;
    transition: all .2s ease;
}

.reservation-tab:hover {
    color: #1769aa;
}

.reservation-tab.active {
    color: #1769aa;
    border-bottom-color: #1769aa;
}

.reservation-tab-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 21px;
    height: 21px;
    padding: 0 6px;
    border-radius: 20px;
    background: #edf2f7;
    color: #52677d;
    font-size: 10px;
}

.reservation-tab.active .reservation-tab-count {
    background: #eaf2ff;
    color: #1769aa;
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

.res-status-cancelled {
    color: #6c757d;
    background: #eef0f2;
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

/* REJECTION MODAL */

.rejection-modal .modal-content {
    border: none;
    border-radius: 12px;
    overflow: hidden;
}

.rejection-modal .modal-header {
    background: #f8fafc;
    border-bottom: 1px solid #e9eff5;
    padding: 18px 22px;
}

.rejection-modal .modal-title {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
}

.rejection-modal .modal-body {
    padding: 22px;
}

.rejection-modal .form-label {
    color: #294766;
    font-size: 12px;
    font-weight: 600;
}

.rejection-modal textarea {
    border: 1px solid #dce6f0;
    border-radius: 8px;
    font-size: 13px;
    resize: vertical;
}

.rejection-modal textarea:focus {
    border-color: #245f87;
    box-shadow: 0 0 0 3px rgba(36,95,135,.1);
}

.rejection-modal .modal-footer {
    border-top: 1px solid #e9eff5;
    padding: 15px 22px;
}

.rejection-submit {
    background: #d9534f;
    border: 1px solid #d9534f;
    color: #fff;
    border-radius: 7px;
    padding: 8px 17px;
    font-size: 12px;
    font-weight: 600;
}

.rejection-submit:hover {
    background: #bd3e3a;
    border-color: #bd3e3a;
    color: #fff;
}

@media(max-width:768px) {

    .reservation-table-card {
        padding: 15px;
    }

    .reservation-tabs {
        gap: 3px;
    }

    .reservation-tab {
        padding: 9px 10px;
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
            Review requests, approve or reject Pending reservations, and cancel Approved reservations before handover.
        </p>
    </div>

    <div class="d-flex align-items-center gap-2 ms-auto">

        <a href="../dashboard.php"
           class="btn btn-primary"
           style="background:#245f87;border-color:#245f87;border-radius:7px;font-size:12px;font-weight:600;padding:9px 17px;">

            <i class="fas fa-home me-2"></i>
            Home

        </a>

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

    </div>


    <!-- RESERVATION CATEGORY TABS -->

    <div class="reservation-tabs">

        <a
            href="manage.php?<?= http_build_query([
                'reservation_id' => $selectedReservationId
            ]) ?>"
            class="reservation-tab <?= $statusFilter === '' ? 'active' : '' ?>"
        >
            All

            <span class="reservation-tab-count">
                <?= number_format($totalReservations) ?>
            </span>
        </a>


        <a
            href="manage.php?<?= http_build_query([
                'status' => 'Pending',
                'reservation_id' => $selectedReservationId
            ]) ?>"
            class="reservation-tab <?= $statusFilter === 'Pending' ? 'active' : '' ?>"
        >
            Pending

            <span class="reservation-tab-count">
                <?= number_format($pendingReservations) ?>
            </span>
        </a>


        <a
            href="manage.php?<?= http_build_query([
                'status' => 'Approved',
                'reservation_id' => $selectedReservationId
            ]) ?>"
            class="reservation-tab <?= $statusFilter === 'Approved' ? 'active' : '' ?>"
        >
            Approved

            <span class="reservation-tab-count">
                <?= number_format($approvedReservations) ?>
            </span>
        </a>


        <!-- HANDED OVER CATEGORY -->

        <a
            href="manage.php?<?= http_build_query([
                'status' => 'Handed Over',
                'reservation_id' => $selectedReservationId
            ]) ?>"
            class="reservation-tab <?= $statusFilter === 'Handed Over' ? 'active' : '' ?>"
        >
            Handed Over

            <span class="reservation-tab-count">
                <?= number_format($handedOverReservations) ?>
            </span>
        </a>


        <a
            href="manage.php?<?= http_build_query([
                'status' => 'Rejected',
                'reservation_id' => $selectedReservationId
            ]) ?>"
            class="reservation-tab <?= $statusFilter === 'Rejected' ? 'active' : '' ?>"
        >
            Rejected

            <span class="reservation-tab-count">
                <?= number_format($rejectedReservations) ?>
            </span>
        </a>


        <a
            href="manage.php?<?= http_build_query([
                'status' => 'Cancelled',
                'reservation_id' => $selectedReservationId
            ]) ?>"
            class="reservation-tab <?= $statusFilter === 'Cancelled' ? 'active' : '' ?>"
        >
            Cancelled

            <span class="reservation-tab-count">
                <?= number_format($cancelledReservations) ?>
            </span>
        </a>


        <!-- RETURNED CATEGORY -->

        <a
            href="manage.php?<?= http_build_query([
                'status' => 'Returned',
                'reservation_id' => $selectedReservationId
            ]) ?>"
            class="reservation-tab <?= $statusFilter === 'Returned' ? 'active' : '' ?>"
        >
            Returned

            <span class="reservation-tab-count">
                <?= number_format($returnedReservations) ?>
            </span>
        </a>

    </div>


    <!-- TABLE -->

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
                    } elseif ($reservation['Status'] === 'Cancelled') {
                        $statusClass = 'res-status-cancelled';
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

                                <button
                                    type="button"
                                    class="reservation-action reservation-reject"
                                    data-bs-toggle="modal"
                                    data-bs-target="#rejectionModal"
                                    data-reservation-id="<?= (int)$reservation['ReservationId'] ?>">

                                    <i class="fas fa-times"></i>
                                    Reject

                                </button>


                            <?php elseif (
                                $reservation['Status'] === 'Approved' &&
                                empty($reservation['ActualHandoverDate'])
                            ): ?>

                                <!-- CANCEL APPROVED RESERVATION BEFORE HANDOVER -->

                                <form
                                    method="POST"
                                    style="display:inline-block;"
                                    onsubmit="return confirm('Are you sure you want to cancel this approved reservation before handover?');">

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
                                        value="cancel">

                                    <button
                                        type="submit"
                                        class="reservation-action reservation-reject">

                                        <i class="fas fa-ban"></i>
                                        Cancel

                                    </button>

                                </form>

                            <?php else: ?>

                                <small class="text-muted">
                                    No actions available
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

                        <?php elseif ($statusFilter !== ''): ?>

                            No <?= htmlspecialchars($statusFilter, ENT_QUOTES, 'UTF-8') ?>
                            reservations found.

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


<!-- =====================================================
     REJECTION REASON MODAL
===================================================== -->

<div
    class="modal fade rejection-modal"
    id="rejectionModal"
    tabindex="-1"
    aria-labelledby="rejectionModalLabel"
    aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <form method="POST" id="rejectionForm">

                <div class="modal-header">

                    <div>
                        <h5 class="modal-title" id="rejectionModalLabel">
                            <i class="fas fa-exclamation-circle text-danger me-2"></i>
                            Reject Reservation
                        </h5>

                        <small class="text-muted">
                            Provide a reason for rejecting this request.
                        </small>
                    </div>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Close">
                    </button>

                </div>


                <div class="modal-body">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">

                    <input
                        type="hidden"
                        name="reservation_id"
                        id="rejectionReservationId"
                        value="">

                    <input
                        type="hidden"
                        name="action"
                        value="reject">


                    <div class="mb-3">

                        <label for="rejectionReason" class="form-label">
                            Reason for Rejection
                            <span class="text-danger">*</span>
                        </label>

                        <textarea
                            name="rejection_reason"
                            id="rejectionReason"
                            class="form-control"
                            rows="4"
                            maxlength="1000"
                            placeholder="Enter the reason for rejecting this reservation..."
                            required></textarea>

                        <div class="d-flex justify-content-between mt-2">

                            <small class="text-muted">
                                This reason will be sent to the user as a notification.
                            </small>

                            <small class="text-muted">
                                Maximum 1000 characters
                            </small>

                        </div>

                    </div>

                </div>


                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal"
                        style="font-size:12px;border-radius:7px;padding:8px 17px;">

                        Cancel

                    </button>

                    <button
                        type="submit"
                        class="btn rejection-submit">

                        <i class="fas fa-times me-1"></i>
                        Confirm Rejection

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<script>
document.addEventListener('DOMContentLoaded', function () {

    const rejectionModal = document.getElementById('rejectionModal');

    if (rejectionModal) {

        rejectionModal.addEventListener('show.bs.modal', function (event) {

            const button = event.relatedTarget;

            if (!button) {
                return;
            }

            const reservationId = button.getAttribute('data-reservation-id');

            document.getElementById('rejectionReservationId').value = reservationId;

            document.getElementById('rejectionReason').value = '';
        });
    }

});
</script>


<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';

?>
