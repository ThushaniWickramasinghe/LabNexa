
<?php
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

/* =====================================================
   OVERDUE IS A DISPLAY STATE, NOT A STORED WORKFLOW STATE
   Keep the database status as Handed Over until the equipment
   is physically returned. The displayed status is calculated below.
===================================================== */

/* =====================================================
   CSRF TOKEN
===================================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/* =====================================================
   HANDLE PRE-HANDOVER RESERVATION CANCELLATION
   Users may cancel Pending or Approved reservations only
   before the equipment has physically been handed over.
===================================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'cancel_reservation'
) {
    $reservationId = filter_input(
        INPUT_POST,
        'reservation_id',
        FILTER_VALIDATE_INT
    );

    $submittedToken = $_POST['csrf_token'] ?? '';

    try {
        if (
            empty($submittedToken) ||
            !hash_equals($csrfToken, $submittedToken)
        ) {
            throw new Exception(
                'Your request could not be verified. Please refresh the page and try again.'
            );
        }

        if (!$reservationId || $reservationId <= 0) {
            throw new Exception('Invalid reservation reference.');
        }

        $db->begin_transaction();

        /* VERIFY RESERVATION AND LOCK ITS RECORD */

        $checkSql = "
            SELECT
                r.ReservationId,
                r.EquipmentId,
                r.Status,
                r.ActualHandoverDate,
                e.EquipmentName
            FROM reservations r
            INNER JOIN equipment e
                ON r.EquipmentId = e.EquipmentId
            WHERE r.ReservationId = ?
              AND r.UserId = ?
            FOR UPDATE
        ";

        $checkStmt = $db->prepare($checkSql);

        if (!$checkStmt) {
            throw new Exception('Unable to verify the reservation.');
        }

        $checkStmt->bind_param("ii", $reservationId, $userId);

        if (!$checkStmt->execute()) {
            throw new Exception('Unable to retrieve reservation details.');
        }

        $reservationData = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();

        if (!$reservationData) {
            throw new Exception('Reservation not found.');
        }

        $cancellableStatuses = ['Pending', 'Approved'];

        if (!in_array($reservationData['Status'], $cancellableStatuses, true)) {
            throw new Exception(
                'Only Pending or Approved reservations can be cancelled.'
            );
        }

        if (!empty($reservationData['ActualHandoverDate'])) {
            throw new Exception(
                'This reservation cannot be cancelled because the equipment has already been handed over.'
            );
        }

        $equipmentId = (int)$reservationData['EquipmentId'];
        $equipmentName = $reservationData['EquipmentName'];

        /* GET USER NAME */

        $firstName = trim((string)($_SESSION['FIRSTNAME'] ?? ''));
        $lastName = trim((string)($_SESSION['LASTNAME'] ?? ''));

        $userName = trim($firstName . ' ' . $lastName);

        if ($userName === '') {
            $userName = 'A user';
        }

        /* UPDATE RESERVATION STATUS */

        $updateReservationSql = "
            UPDATE reservations
            SET Status = 'Cancelled'
            WHERE ReservationId = ?
              AND UserId = ?
              AND Status IN ('Pending', 'Approved')
              AND ActualHandoverDate IS NULL
        ";

        $updateReservationStmt = $db->prepare($updateReservationSql);

        if (!$updateReservationStmt) {
            throw new Exception('Unable to cancel the reservation.');
        }

        $updateReservationStmt->bind_param(
            "ii",
            $reservationId,
            $userId
        );

        if (!$updateReservationStmt->execute()) {
            throw new Exception('Unable to cancel the reservation.');
        }

        if ($updateReservationStmt->affected_rows !== 1) {
            throw new Exception(
                'The reservation could not be cancelled. Please refresh and try again.'
            );
        }

        $updateReservationStmt->close();

        /* RECORD USER CANCELLATION AUDIT HISTORY */

        $previousStatus = (string)$reservationData['Status'];
        $cancelledAt = date('Y-m-d H:i:s');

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
            VALUES (?, ?, ?, ?, 'User', ?, ?, 'Cancelled', ?)
        ";

        $auditStmt = $db->prepare($auditSql);

        if (!$auditStmt) {
            throw new Exception(
                'Unable to prepare the cancellation audit record. ' . $db->error
            );
        }

        $auditStmt->bind_param(
            'iississ',
            $reservationId,
            $equipmentId,
            $equipmentName,
            $previousStatus,
            $userId,
            $userName,
            $cancelledAt
        );

        if (!$auditStmt->execute()) {
            throw new Exception(
                'Unable to save the cancellation audit record. ' . $auditStmt->error
            );
        }

        $auditStmt->close();

        /* UPDATE EQUIPMENT AVAILABILITY SAFELY

           Restore equipment only when:
           - No other active reservation exists.
           - No unexpired temporary reservation hold exists.
           - No maintenance record is currently In Progress.

           Only Reserved equipment is changed. Under Maintenance and
           Unavailable statuses are deliberately preserved.
        */

        $updateEquipmentSql = "
            UPDATE equipment e
            SET e.AvailabilityStatus = 'Available'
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

              AND NOT EXISTS (
                  SELECT 1
                  FROM maintenance m
                  WHERE m.EquipmentId = e.EquipmentId
                    AND m.Status = 'In Progress'
              )
        ";

        $updateEquipmentStmt = $db->prepare($updateEquipmentSql);

        if (!$updateEquipmentStmt) {
            throw new Exception(
                'Unable to prepare equipment availability update. ' .
                $db->error
            );
        }

        $updateEquipmentStmt->bind_param(
            "i",
            $equipmentId
        );

        if (!$updateEquipmentStmt->execute()) {
            throw new Exception(
                'Unable to update equipment availability. ' .
                $updateEquipmentStmt->error
            );
        }

        $updateEquipmentStmt->close();

        /* SEND NOTIFICATION TO ADMINISTRATORS */

        $notificationTitle = 'Reservation Cancelled by User';

        $notificationMessage =
            $userName .
            ' has cancelled reservation #' .
            $reservationId .
            ' for ' .
            $equipmentName .
            '.';

        $notificationSql = "
            INSERT INTO admin_notifications (
                ReservationId,
                Title,
                Message,
                NotificationType,
                IsRead,
                CreatedAt
            )
            VALUES (?, ?, ?, 'Reservation', 0, NOW())
        ";

        $notificationStmt = $db->prepare($notificationSql);

        if (!$notificationStmt) {
            throw new Exception(
                'Unable to prepare the administrator notification. ' .
                $db->error
            );
        }

        $notificationStmt->bind_param(
            "iss",
            $reservationId,
            $notificationTitle,
            $notificationMessage
        );

        if (!$notificationStmt->execute()) {
            throw new Exception(
                'Unable to send the administrator notification. ' .
                $notificationStmt->error
            );
        }

        $notificationStmt->close();

        $db->commit();

        $_SESSION['reservation_cancel_result'] = [
            'type' => 'success',
            'message' => 'Your reservation has been cancelled successfully.'
        ];

    } catch (Throwable $exception) {
        try {
            $db->rollback();
        } catch (Throwable $rollbackException) {
            // Ignore rollback errors.
        }

        error_log(
            'Reservation cancellation error: ' .
            $exception->getMessage()
        );

        $_SESSION['reservation_cancel_result'] = [
            'type' => 'error',
            'message' => $exception->getMessage()
        ];
    }

    header("Location: my_reservations.php");
    exit();
}

/* =====================================================
   SUCCESS AND CANCELLATION MESSAGES
===================================================== */

$reservationSubmitted = (
    isset($_GET['request_submitted']) &&
    $_GET['request_submitted'] === '1'
);

$reservationCancelResult =
    $_SESSION['reservation_cancel_result'] ?? null;

unset($_SESSION['reservation_cancel_result']);

/* =====================================================
   RETRIEVE CATEGORIES
===================================================== */

$categories = [];

$categorySql = "
    SELECT c_id, c_name
    FROM category
    WHERE c_name IS NOT NULL
      AND TRIM(c_name) <> ''
    ORDER BY c_name ASC
";

$categoryResult = $db->query($categorySql);

if ($categoryResult) {
    while ($categoryRow = $categoryResult->fetch_assoc()) {
        $categoryId = (int)$categoryRow['c_id'];

        $categoryName = preg_replace(
            '/\s+/',
            ' ',
            trim((string)$categoryRow['c_name'])
        );

        if ($categoryId > 0 && $categoryName !== '') {
            $categories[$categoryId] = $categoryName;
        }
    }

    $categoryResult->free();
}

/* =====================================================
   RETRIEVE USER RESERVATIONS
===================================================== */

$sql = "
    SELECT
        r.ReservationId,
        r.ReservationDate,
        r.StartDate,
        r.EndDate,
        r.Purpose,
        r.Status,
        r.RequestedAt,
        r.PickupTime,
        r.ReturnTime,
        r.ActualHandoverDate,
        r.ActualReturnDate,

        e.EquipmentId,
        e.EquipmentName,
        e.SerialNumber,
        e.Category,
        e.EquipmentImage,

        c.c_id AS CategoryId,
        c.c_name AS CategoryName

    FROM reservations r

    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId

    LEFT JOIN category c
        ON LOWER(TRIM(c.c_name)) = LOWER(TRIM(e.Category))

    WHERE r.UserId = ?

    ORDER BY r.RequestedAt DESC
";

$stmt = $db->prepare($sql);

if (!$stmt) {
    die("Unable to retrieve your reservations. Please try again.");
}

$stmt->bind_param("i", $userId);

if (!$stmt->execute()) {
    die("Unable to retrieve your reservations. Please try again.");
}

$result = $stmt->get_result();

$reservations = [];

while ($row = $result->fetch_assoc()) {
    $storedStatus = trim((string)($row['Status'] ?? ''));
    $row['DisplayStatus'] = $storedStatus;

    if (
        strcasecmp($storedStatus, 'Handed Over') === 0 &&
        empty($row['ActualReturnDate']) &&
        !empty($row['EndDate'])
    ) {
        $dueTime = !empty($row['ReturnTime']) ? $row['ReturnTime'] : '23:59:59';
        if (strlen($dueTime) === 5) {
            $dueTime .= ':00';
        }
        $dueTimestamp = strtotime($row['EndDate'] . ' ' . $dueTime);
        if ($dueTimestamp !== false && $dueTimestamp < time()) {
            $row['DisplayStatus'] = 'Overdue';
        }
    }

    $reservations[] = $row;
}

$stmt->close();

/* =====================================================
   COUNT RESERVATION STATUSES
===================================================== */

$totalReservations = count($reservations);

$pendingCount = 0;
$approvedCount = 0;
$rejectedCount = 0;
$completedCount = 0;
$overdueCount = 0;

foreach ($reservations as $reservation) {
    $currentStatus = trim((string)($reservation['DisplayStatus'] ?? $reservation['Status'] ?? ''));

    switch (strtolower($currentStatus)) {
        case 'pending':
            $pendingCount++;
            break;

        case 'approved':
        case 'handed over':
            $approvedCount++;
            break;

        case 'overdue':
            $overdueCount++;
            break;

        case 'rejected':
            $rejectedCount++;
            break;

        case 'returned':
            $completedCount++;
            break;
    }
}

/* =====================================================
   HELPER FUNCTIONS
===================================================== */

function e($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function formatDate($date)
{
    if (empty($date) || $date === '0000-00-00') {
        return 'Not specified';
    }

    $timestamp = strtotime($date);

    if ($timestamp === false) {
        return 'Not specified';
    }

    return date('d M Y', $timestamp);
}

/* STATUS CLASS */

function getStatusClass($status)
{
    switch (strtolower(trim((string)$status))) {
        case 'approved':
            return 'ln-status-approved';

        case 'handed over':
            return 'ln-status-handed-over';

        case 'pending':
            return 'ln-status-pending';

        case 'rejected':
            return 'ln-status-rejected';

        case 'cancelled':
            return 'ln-status-cancelled';

        case 'returned':
            return 'ln-status-returned';

        case 'overdue':
            return 'ln-status-overdue';

        default:
            return 'ln-status-default';
    }
}

/* =====================================================
   EQUIPMENT IMAGE PATH
===================================================== */

function reservationListImagePath($storedImage)
{
    $defaultImage =
        '../system/assets/images/default-equipment.png';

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

    $fileName = basename($storedImage);

    if (
        $fileName === '' ||
        $fileName === '.' ||
        $fileName === '..'
    ) {
        return $defaultImage;
    }

    return '../system/uploads/equipment/' .
        rawurlencode($fileName);
}

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>

/* =========================================================
   PAGE LAYOUT
========================================================= */

.reservations-page {
    padding: 5px 2px 2px;
    background: #f4f7fb;
    min-height: 100vh;
}

/* =========================================================
   PAGE BANNER
========================================================= */

.reservations-banner {
    background: linear-gradient(120deg, #102b50 0%, #174b7d 100%);
    color: #ffffff;
    border-radius: 14px;
    padding: 27px 30px;
    margin-top: 0;
    margin-bottom: 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    box-shadow: 0 5px 16px rgba(16, 43, 80, .13);
}

.banner-content {
    width: 100%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
}

.banner-title-area {
    display: flex;
    align-items: center;
    gap: 17px;
    min-width: 0;
}

.banner-icon {
    width: 58px;
    height: 58px;
    min-width: 58px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(255, 255, 255, .16);
    border: 1px solid rgba(255, 255, 255, .30);
    border-radius: 14px;
    color: #ffffff;
    font-size: 25px;
}

.banner-text {
    min-width: 0;
}

.banner-title-area h2 {
    color: #ffffff;
    font-size: 25px;
    font-weight: 700;
    letter-spacing: -.3px;
    margin: 0 0 6px;
}

.banner-title-area p {
    color: #d6e5f4;
    font-size: 13px;
    margin: 0;
    line-height: 1.6;
    max-width: 570px;
}

.banner-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.banner-action-btn {
    min-height: 42px;
    padding: 10px 16px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none !important;
    transition: all .2s ease;
    white-space: nowrap;
}

.banner-back-btn {
    color: #ffffff !important;
    border: 1px solid rgba(255, 255, 255, .45);
    background: rgba(255, 255, 255, .08);
}

.banner-back-btn:hover {
    color: #102b50 !important;
    background: #ffffff;
    border-color: #ffffff;
    transform: translateY(-2px);
}

.banner-home-btn {
    color: #ffffff !important;
    background: rgba(255, 255, 255, .16);
    border: 1px solid rgba(255, 255, 255, .35);
}

.banner-home-btn:hover {
    color: #ffffff !important;
    background: rgba(255, 255, 255, .14);
    border-color: rgba(255, 255, 255, .35);
}



/* =========================================================
   STATISTICS
========================================================= */

.reservation-stat-card {
    background: #ffffff;
    border: 1px solid #eaf0f6;
    border-radius: 13px;
    padding: 20px;
    height: 100%;
    display: flex;
    align-items: center;
    gap: 15px;
    box-shadow: 0 3px 15px rgba(16,42,67,.05);
    transition: transform .2s ease, box-shadow .2s ease;
}

.reservation-stat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 7px 20px rgba(16,42,67,.09);
}

.stat-icon {
    width: 49px;
    height: 49px;
    min-width: 49px;
    border-radius: 12px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 21px;
    flex-shrink: 0;
}

.icon-blue {
    background: #eaf2f9;
    color: #1769aa;
}

.icon-orange {
    background: #fff2df;
    color: #d98719;
}

.icon-green {
    background: #e7f7ef;
    color: #16834a;
}

.icon-red {
    background: #fdecec;
    color: #d9534f;
}

.reservation-stat-card h3 {
    font-size: 24px;
    font-weight: 700;
    color: #102a43;
    margin: 0;
}

.reservation-stat-card p {
    color: #71869d;
    font-size: 13px;
    margin: 4px 0 0;
}

/* =========================================================
   FINE POLICY NOTICE
   Same design as fine_management.php
========================================================= */

.fine-notice-wrapper {
    margin-bottom: 22px;
}

.fine-rate-notice {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 17px 20px;
    margin-bottom: 0;
    border: 1px solid #cfe2f5;
    border-left: 4px solid #2878bd;
    border-radius: 12px;
    background: #f3f8fd;
    color: #294b6d;
}

.fine-rate-notice > .d-flex {
    align-items: flex-start;
    gap: 13px !important;
    width: 100%;
}

.fine-rate-notice > .d-flex > i {
    margin-top: 3px;
    color: #2878bd;
    font-size: 21px;
    flex-shrink: 0;
}

.fine-rate-notice h6 {
    margin: 0 0 5px;
    color: #173f65;
    font-size: 15px;
    font-weight: 700;
}

.fine-rate-notice p {
    margin: 0 0 5px;
    color: #526b83;
    font-size: 13px;
    line-height: 1.55;
}

.fine-rate-notice p:last-child {
    color: #173f65;
    font-size: 14px;
}

@media (max-width: 576px) {
    .fine-rate-notice {
        padding: 15px;
        gap: 10px;
    }

    .fine-rate-notice > .d-flex {
        gap: 10px !important;
    }
}

/* =========================================================
   SEARCH AND FILTER SECTION
========================================================= */

.reservation-filter-section {
    background: #ffffff;
    border: 1px solid #e8eef4;
    border-radius: 13px;
    padding: 20px;
    margin-top: 25px;
    box-shadow: 0 3px 15px rgba(16,42,67,.05);
}

.filter-section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 17px;
}

.filter-section-heading h5 {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
    margin: 0;
}

.filter-section-heading h5 i {
    color: #1769aa;
    margin-right: 8px;
}

.filter-section-heading span {
    color: #71869d;
    font-size: 12px;
}

.reservation-filter-section label {
    display: block;
    color: #425970;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 7px;
}

.filter-input-wrapper {
    position: relative;
}

.filter-input-wrapper > i {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    color: #8297aa;
    font-size: 15px;
    pointer-events: none;
}

.reservation-filter-section .form-control,
.reservation-filter-section .form-select {
    height: 43px;
    border: 1px solid #dfe7ef;
    border-radius: 8px;
    color: #34495e;
    font-size: 13px;
    background-color: #ffffff;
    box-shadow: none;
    transition: all .2s ease;
}

.reservation-filter-section .search-input {
    padding-left: 39px;
}

.reservation-filter-section .form-control:focus,
.reservation-filter-section .form-select:focus {
    border-color: #1769aa;
    box-shadow: 0 0 0 3px rgba(23,105,170,.10);
}

.clear-filter-btn {
    height: 43px;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border: 1px solid #dfe7ef;
    background: #f5f8fb;
    color: #536b82;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    transition: all .2s ease;
}

.clear-filter-btn:hover {
    background: #eaf2f9;
    border-color: #1769aa;
    color: #1769aa;
}

.filter-results-info {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 15px;
    padding-top: 13px;
    border-top: 1px solid #edf1f5;
    color: #71869d;
    font-size: 12px;
}

.filter-results-info strong {
    color: #1769aa;
    font-weight: 700;
}

/* =========================================================
   RESERVATION LIST HEADING
========================================================= */

.reservation-list-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 30px 0 18px;
    flex-wrap: wrap;
    gap: 12px;
}

.reservation-list-heading h4 {
    color: #102a43;
    font-size: 20px;
    font-weight: 700;
    margin: 0;
}

.reservation-count {
    background: #eaf2f9;
    color: #1769aa;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

/* =========================================================
   RESERVATION CARDS
========================================================= */

.reservation-card {
    background: #ffffff;
    border: 1px solid #e8eef4;
    border-radius: 14px;
    overflow: hidden;
    height: 100%;
    box-shadow: 0 4px 15px rgba(16,42,67,.05);
    transition: transform .2s ease, box-shadow .2s ease;
}

.reservation-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 9px 24px rgba(16,42,67,.11);
}

.reservation-image-container {
    width: 100%;
    height: 210px;
    background: #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.reservation-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform .3s ease;
}

.reservation-card:hover .reservation-image {
    transform: scale(1.035);
}

.reservation-card-body {
    padding: 19px 19px 12px;
}

.reservation-card-body h5 {
    color: #102a43;
    font-size: 17px;
    font-weight: 700;
    margin-bottom: 9px;
}

.reservation-category {
    display: inline-block;
    background: #eaf2f9;
    color: #1769aa;
    font-size: 11px;
    font-weight: 600;
    padding: 6px 11px;
    border-radius: 20px;
    margin-bottom: 13px;
}

/* =========================================================
   RESERVATION STATUS BADGE
   Unique class names prevent conflicts with shared CSS.
========================================================= */

.ln-reservation-status {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: flex-start !important;
    gap: 8px !important;
    width: fit-content !important;
    max-width: 100%;
    min-height: 34px;
    padding: 7px 13px !important;
    border-radius: 20px !important;
    font-family: inherit !important;
    font-size: 12px !important;
    font-weight: 700 !important;
    line-height: 1.4 !important;
    letter-spacing: normal !important;
    text-indent: 0 !important;
    white-space: normal !important;
    visibility: visible !important;
    opacity: 1 !important;
}

.ln-status-dot {
    display: inline-block !important;
    width: 8px !important;
    height: 8px !important;
    min-width: 8px !important;
    border-radius: 50% !important;
    flex-shrink: 0 !important;
    background: currentColor !important;
}

.ln-status-label {
    display: inline-block !important;
    visibility: visible !important;
    opacity: 1 !important;
    font-size: 12px !important;
    font-weight: 700 !important;
    line-height: 1.4 !important;
    color: inherit !important;
}

.ln-status-approved {
    background: #e7f7ef !important;
    color: #16834a !important;
}

.ln-status-handed-over {
    background: #eaf2ff !important;
    color: #1769aa !important;
}

.ln-status-pending {
    background: #fff2df !important;
    color: #b87512 !important;
}

.ln-status-rejected {
    background: #fdecec !important;
    color: #c0392b !important;
}

.ln-status-cancelled {
    background: #edf0f3 !important;
    color: #596b7c !important;
}

.ln-status-returned {
    background: #eaf2f9 !important;
    color: #1769aa !important;
}

.ln-status-overdue {
    background: #fdecec !important;
    color: #c0392b !important;
}

.ln-status-default {
    background: #edf0f3 !important;
    color: #596b7c !important;
}

/* =========================================================
   RESERVATION DETAILS
========================================================= */

.reservation-details {
    border-top: 1px solid #edf1f5;
    margin-top: 13px;
    padding-top: 13px;
}

.reservation-details p {
    font-size: 13px;
    color: #536b82;
    margin-bottom: 10px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.reservation-details i {
    color: #1769aa;
    width: 20px;
}

.reservation-purpose {
    background: #f4f7fb;
    border: 1px solid #eaf0f6;
    padding: 12px;
    border-radius: 9px;
    margin-top: 12px;
    font-size: 13px;
    color: #536b82;
    line-height: 1.6;
}

.reservation-purpose strong {
    display: block;
    margin-bottom: 5px;
    color: #34495e;
}

/* =========================================================
   RESERVATION ACTION BUTTONS
========================================================= */

.reservation-card-footer {
    padding: 5px 19px 19px;
}

.reservation-actions {
    display: flex;
    flex-direction: column;
    gap: 9px;
}

.view-reservation-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    text-align: center;
    background: #1769aa;
    color: #ffffff;
    text-decoration: none;
    padding: 11px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    transition: all .2s ease;
    border: 1px solid #1769aa;
}

.view-reservation-btn:hover {
    background: #123d73;
    border-color: #123d73;
    color: #ffffff;
}

.cancel-reservation-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    background: #ffffff;
    color: #c0392b;
    border: 1px solid #e6b9b5;
    padding: 10px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    transition: all .2s ease;
}

.cancel-reservation-btn:hover {
    background: #fdecec;
    border-color: #c0392b;
    color: #a93226;
}

.cancel-reservation-form {
    width: 100%;
    margin: 0;
}

/* =========================================================
   NO FILTER RESULTS
========================================================= */

.no-filter-results {
    display: none;
    background: #ffffff;
    border: 1px solid #eaf0f6;
    border-radius: 14px;
    padding: 45px 20px;
    text-align: center;
    box-shadow: 0 3px 15px rgba(16,42,67,.04);
    margin-bottom: 20px;
}

.no-filter-results > i {
    font-size: 45px;
    color: #a9bbcb;
    margin-bottom: 15px;
    display: block;
}

.no-filter-results h4 {
    color: #102a43;
    font-weight: 700;
    font-size: 18px;
    margin-bottom: 8px;
}

.no-filter-results p {
    color: #71869d;
    font-size: 13px;
    margin-bottom: 17px;
}

.no-filter-results button {
    background: #1769aa;
    color: #ffffff;
    border: none;
    padding: 10px 18px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
}

/* =========================================================
   EMPTY STATE
========================================================= */

.empty-reservations {
    background: #ffffff;
    border: 1px solid #eaf0f6;
    border-radius: 14px;
    padding: 55px 20px;
    text-align: center;
    box-shadow: 0 3px 15px rgba(16,42,67,.04);
}

.empty-reservations > i {
    font-size: 52px;
    color: #a9bbcb;
    margin-bottom: 17px;
    display: block;
}

.empty-reservations h4 {
    color: #102a43;
    font-weight: 700;
    font-size: 19px;
    margin-bottom: 9px;
}

.empty-reservations p {
    color: #71869d;
    font-size: 13px;
    line-height: 1.7;
    margin-bottom: 20px;
}

.browse-btn {
    background: #1769aa;
    color: #ffffff;
    border: 1px solid #1769aa;
    padding: 11px 20px;
    border-radius: 8px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    font-size: 13px;
    font-weight: 600;
    transition: all .2s ease;
}

.browse-btn:hover {
    background: #123d73;
    border-color: #123d73;
    color: #ffffff;
}

/* =========================================================
   SUCCESS POPUP
========================================================= */

.labnexa-success-popup {
    border-radius: 16px;
    padding: 25px;
}

.labnexa-success-popup .swal2-title {
    color: #102a43;
    font-size: 22px;
    font-weight: 700;
}

.labnexa-success-button {
    border-radius: 8px !important;
    padding: 11px 25px !important;
    font-size: 14px !important;
    font-weight: 600 !important;
}

/* =========================================================
   RESPONSIVE DESIGN
========================================================= */

@media (max-width: 768px) {
    .reservations-page {
        padding: 15px 16px 25px;
    }

    .reservations-banner {
        padding: 23px 21px;
        margin-bottom: 22px;
    }

    .banner-content {
        align-items: flex-start;
        flex-direction: column;
    }

    .banner-title-area {
        align-items: flex-start;
    }

    .banner-title-area h2 {
        font-size: 21px;
    }

    .banner-title-area p {
        font-size: 12px;
    }

    .banner-icon {
        width: 48px;
        height: 48px;
        min-width: 48px;
        font-size: 22px;
    }

    .banner-actions {
        width: 100%;
    }

    .banner-action-btn {
        flex: 1;
    }

    .reservation-image-container {
        height: 190px;
    }

    .reservation-list-heading {
        align-items: flex-start;
    }

    .reservation-filter-section {
        padding: 17px;
    }
}

@media (max-width: 420px) {
    .banner-title-area {
        gap: 12px;
    }

    .banner-title-area h2 {
        font-size: 18px;
    }

    .banner-title-area p {
        font-size: 12px;
    }

    .banner-icon {
        width: 46px;
        height: 46px;
        min-width: 46px;
        font-size: 21px;
    }

    .banner-action-btn {
        padding: 9px 10px;
        font-size: 12px;
    }

    .reservation-stat-card {
        padding: 16px;
    }

    .filter-section-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}

</style>

<div class="reservations-page">

    <!-- PAGE BANNER -->

    <div class="reservations-banner">
        <div class="banner-content">

            <div class="banner-title-area">

                <div class="banner-icon">
                    <i class="bi bi-calendar2-check"></i>
                </div>

                <div class="banner-text">
                    <h2>My Reservations</h2>

                    <p>
                        View your equipment reservation requests,
                        track their approval status, and manage your
                        laboratory equipment reservations.
                    </p>
                </div>

            </div>

            <div class="banner-actions">

                <a href="javascript:void(0)"
                   class="banner-action-btn banner-back-btn"
                   onclick="if (history.length > 1) { history.back(); } else { window.location.href='user_dashboard.php'; }">

                    <i class="bi bi-arrow-left"></i>
                    Back

                </a>

                <a href="user_dashboard.php"
                   class="banner-action-btn banner-home-btn">

                    <i class="bi bi-house-door-fill"></i>
                    Home

                </a>

            </div>

        </div>
    </div>

    <!-- FINE POLICY NOTICE -->

    <div class="fine-notice-wrapper">
        <?php include __DIR__ . '/fine_rate_notice.php'; ?>
    </div>

    <!-- RESERVATION STATISTICS -->

    <div class="row g-3">

        <div class="col-xl-3 col-md-6">
            <div class="reservation-stat-card">

                <div class="stat-icon icon-blue">
                    <i class="bi bi-calendar-check"></i>
                </div>

                <div>
                    <h3><?= e($totalReservations); ?></h3>
                    <p>Total Reservations</p>
                </div>

            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="reservation-stat-card">

                <div class="stat-icon icon-orange">
                    <i class="bi bi-clock-history"></i>
                </div>

                <div>
                    <h3><?= e($pendingCount); ?></h3>
                    <p>Pending Requests</p>
                </div>

            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="reservation-stat-card">

                <div class="stat-icon icon-green">
                    <i class="bi bi-check-circle"></i>
                </div>

                <div>
                    <h3><?= e($approvedCount); ?></h3>
                    <p>Approved Reservations</p>
                </div>

            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="reservation-stat-card">

                <div class="stat-icon icon-red">
                    <i class="bi bi-x-circle"></i>
                </div>

                <div>
                    <h3><?= e($rejectedCount); ?></h3>
                    <p>Rejected Requests</p>
                </div>

            </div>
        </div>

    </div>

    <?php if (!empty($reservations)): ?>

        <!-- SEARCH AND FILTER SECTION -->

        <div class="reservation-filter-section">

            <div class="filter-section-heading">

                <h5>
                    <i class="bi bi-funnel-fill"></i>
                    Search and Filter Reservations
                </h5>

                <span>Find your reservations easily</span>

            </div>

            <div class="row g-3 align-items-end">

                <div class="col-lg-5 col-md-12">

                    <label for="reservationSearch">
                        Search Reservations
                    </label>

                    <div class="filter-input-wrapper">

                        <i class="bi bi-search"></i>

                        <input
                            type="text"
                            id="reservationSearch"
                            class="form-control search-input"
                            placeholder="Equipment name, serial number or reservation ID..."
                            autocomplete="off"
                        >

                    </div>

                </div>

                <div class="col-lg-3 col-md-6">

                    <label for="statusFilter">Filter by Status</label>

                    <select id="statusFilter" class="form-select">

                        <option value="">All Statuses</option>
                        <option value="Pending">Pending</option>
                        <option value="Approved">Approved</option>
                        <option value="Handed Over">Handed Over</option>
                        <option value="Rejected">Rejected</option>
                        <option value="Returned">Returned</option>
                        <option value="Cancelled">Cancelled</option>
                        <option value="Overdue">Overdue</option>

                    </select>

                </div>

                <div class="col-lg-2 col-md-6">

                    <label for="categoryFilter">Filter by Category</label>

                    <select id="categoryFilter" class="form-select">

                        <option value="">All Categories</option>

                        <?php foreach ($categories as $categoryId => $categoryName): ?>

                            <option value="<?= (int)$categoryId; ?>">
                                <?= e($categoryName); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-lg-2 col-md-12">

                    <button
                        type="button"
                        class="clear-filter-btn"
                        id="clearFilters"
                    >
                        <i class="bi bi-arrow-counterclockwise"></i>
                        Clear Filters
                    </button>

                </div>

            </div>

            <div class="filter-results-info">

                <span>
                    <i class="bi bi-info-circle me-1"></i>
                    Showing
                    <strong id="visibleReservationCount"><?= $totalReservations; ?></strong>
                    of <strong><?= $totalReservations; ?></strong> reservations
                </span>

                <span id="activeFilterText">All reservations</span>

            </div>

        </div>

    <?php endif; ?>

    <!-- RESERVATION LIST HEADING -->

    <div class="reservation-list-heading">

        <h4>
            <i class="bi bi-list-ul me-2" style="color:#1769aa;"></i>
            My Equipment Reservations
        </h4>

        <span class="reservation-count">

            <i class="bi bi-box-seam me-1"></i>

            <span id="reservationCountLabel">
                <?= count($reservations); ?>
            </span>

            reservation(s) found

        </span>

    </div>

    <?php if (!empty($reservations)): ?>

        <!-- RESERVATION CARDS -->

        <div class="row g-4" id="reservationCardsContainer">

            <?php foreach ($reservations as $reservation): ?>

                <?php

                    $imagePath = reservationListImagePath(
                        $reservation['EquipmentImage'] ?? ''
                    );

                    /*
                     * Read the actual database status.
                     * Use Unknown only if the database value is empty.
                     */

                    $displayStatus = trim(
                        (string)($reservation['DisplayStatus'] ?? $reservation['Status'] ?? '')
                    );

                    if ($displayStatus === '') {
                        $displayStatus = 'Unknown';
                    }

                    $statusClass = getStatusClass($displayStatus);

                    $categoryName = preg_replace(
                        '/\s+/',
                        ' ',
                        trim((string)($reservation['CategoryName'] ?? ''))
                    );

                    $categoryId = (int)($reservation['CategoryId'] ?? 0);

                    if ($categoryName === '') {
                        $categoryName = preg_replace(
                            '/\s+/',
                            ' ',
                            trim((string)($reservation['Category'] ?? ''))
                        );
                    }

                    $searchText = strtolower(
                        $reservation['EquipmentName'] . ' ' .
                        $reservation['SerialNumber'] . ' ' .
                        $categoryName . ' ' .
                        $reservation['ReservationId']
                    );

                ?>

                <div
                    class="col-xl-4 col-lg-6 col-md-6 reservation-item"
                    data-search="<?= e($searchText); ?>"
                    data-status="<?= e($displayStatus); ?>"
                    data-category="<?= $categoryId; ?>"
                >

                    <div class="reservation-card">

                        <!-- EQUIPMENT IMAGE -->

                        <div class="reservation-image-container">

                            <img
                                src="<?= e($imagePath); ?>"
                                alt="<?= e($reservation['EquipmentName']); ?>"
                                class="reservation-image"
                                onerror="this.onerror=null; this.src='../system/assets/images/default-equipment.png';"
                            >

                        </div>

                        <!-- RESERVATION INFORMATION -->

                        <div class="reservation-card-body">

                            <h5>
                                <?= e($reservation['EquipmentName']); ?>
                            </h5>

                            <span class="reservation-category">

                                <i class="bi bi-tag-fill me-1"></i>

                                <?= e(
                                    $categoryName ?: 'General Equipment'
                                ); ?>

                            </span>

                            <!-- UPDATED STATUS BADGE -->

                            <div class="mb-3">

                                <span class="ln-reservation-status <?= e($statusClass); ?>">

                                    <span class="ln-status-dot"></span>

                                    <span class="ln-status-label">
                                        <?= e($displayStatus); ?>
                                    </span>

                                </span>

                            </div>

                            <!-- RESERVATION DETAILS -->

                            <div class="reservation-details">

                                <p>
                                    <i class="bi bi-hash"></i>
                                    <strong>Reservation ID:</strong>
                                    <?= e($reservation['ReservationId']); ?>
                                </p>

                                <p>
                                    <i class="bi bi-upc-scan"></i>
                                    <strong>Serial Number:</strong>
                                    <?= e($reservation['SerialNumber']); ?>
                                </p>

                                <p>
                                    <i class="bi bi-calendar-event"></i>
                                    <strong>Requested Date:</strong>
                                    <?= e(formatDate($reservation['ReservationDate'])); ?>
                                </p>

                                <p>
                                    <i class="bi bi-calendar-range"></i>
                                    <strong>Reservation Period:</strong>
                                    <?= e(formatDate($reservation['StartDate'])); ?>
                                    -
                                    <?= e(formatDate($reservation['EndDate'])); ?>
                                </p>

                                <?php if (!empty($reservation['Purpose'])): ?>

                                    <div class="reservation-purpose">

                                        <strong>
                                            <i class="bi bi-info-circle me-1"></i>
                                            Research Purpose:
                                        </strong>

                                        <div>
                                            <?= nl2br(e($reservation['Purpose'])); ?>
                                        </div>

                                    </div>

                                <?php endif; ?>

                            </div>

                        </div>

                        <!-- RESERVATION ACTIONS -->

                        <div class="reservation-card-footer">

                            <div class="reservation-actions">

                                <a
                                    href="reservation_details.php?id=<?= (int)$reservation['ReservationId']; ?>"
                                    class="view-reservation-btn"
                                >
                                    <i class="bi bi-eye"></i>
                                    View Reservation
                                </a>

                                <?php if (
                                    in_array($reservation['Status'], ['Pending', 'Approved'], true) &&
                                    empty($reservation['ActualHandoverDate'])
                                ): ?>

                                    <form
                                        method="POST"
                                        action="my_reservations.php"
                                        class="cancel-reservation-form"
                                        onsubmit="return confirmReservationCancellation();"
                                    >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="cancel_reservation"
                                        >

                                        <input
                                            type="hidden"
                                            name="reservation_id"
                                            value="<?= (int)$reservation['ReservationId']; ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($csrfToken); ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="cancel-reservation-btn"
                                        >
                                            <i class="bi bi-x-circle"></i>
                                            Cancel Reservation
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </div>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

        <!-- NO MATCHING FILTER RESULTS -->

        <div class="no-filter-results" id="noFilterResults">

            <i class="bi bi-search"></i>

            <h4>No Matching Reservations</h4>

            <p>
                No reservations match your search or selected filters.
                Try changing your search or clearing the filters.
            </p>

            <button type="button" id="clearFiltersEmpty">
                <i class="bi bi-arrow-counterclockwise me-1"></i>
                Clear Filters
            </button>

        </div>

    <?php else: ?>

        <!-- EMPTY RESERVATIONS -->

        <div class="empty-reservations">

            <i class="bi bi-calendar-x"></i>

            <h4>No Reservations Yet</h4>

            <p>
                You have not made any equipment reservations.
                Browse the available laboratory equipment to get started.
            </p>

            <a href="browse_equipment.php" class="browse-btn">

                <i class="bi bi-search"></i>
                Browse Equipment

            </a>

        </div>

    <?php endif; ?>

</div>

<!-- =====================================================
     SEARCH AND FILTER JAVASCRIPT
===================================================== -->

<?php if (!empty($reservations)): ?>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const searchInput = document.getElementById('reservationSearch');
    const statusFilter = document.getElementById('statusFilter');
    const categoryFilter = document.getElementById('categoryFilter');

    const clearFiltersButton = document.getElementById('clearFilters');
    const clearFiltersEmptyButton = document.getElementById('clearFiltersEmpty');

    const reservationItems = document.querySelectorAll('.reservation-item');

    const visibleCount = document.getElementById('visibleReservationCount');
    const reservationCountLabel = document.getElementById('reservationCountLabel');

    const noFilterResults = document.getElementById('noFilterResults');
    const activeFilterText = document.getElementById('activeFilterText');

    /* APPLY SEARCH AND FILTERS */

    function applyReservationFilters() {

        const searchValue = searchInput.value.trim().toLowerCase();

        const selectedStatus = statusFilter.value;
        const selectedCategory = categoryFilter.value;

        let visibleReservations = 0;

        reservationItems.forEach(function (item) {

            const searchData = item.dataset.search || '';
            const reservationStatus = item.dataset.status || '';
            const reservationCategory = item.dataset.category || '';

            const matchesSearch =
                searchData.includes(searchValue);

            const matchesStatus =
                selectedStatus === '' ||
                reservationStatus === selectedStatus;

            const matchesCategory =
                selectedCategory === '' ||
                reservationCategory === selectedCategory;

            const shouldShow =
                matchesSearch &&
                matchesStatus &&
                matchesCategory;

            if (shouldShow) {
                item.style.display = '';
                visibleReservations++;
            } else {
                item.style.display = 'none';
            }

        });

        visibleCount.textContent = visibleReservations;
        reservationCountLabel.textContent = visibleReservations;

        if (visibleReservations === 0) {
            noFilterResults.style.display = 'block';
        } else {
            noFilterResults.style.display = 'none';
        }

        const activeFilters = [];

        if (searchValue !== '') {
            activeFilters.push(
                'Search: "' + searchInput.value.trim() + '"'
            );
        }

        if (selectedStatus !== '') {
            activeFilters.push('Status: ' + selectedStatus);
        }

        if (selectedCategory !== '') {
            const selectedOption =
                categoryFilter.options[categoryFilter.selectedIndex];

            activeFilters.push(
                'Category: ' + selectedOption.text
            );
        }

        if (activeFilters.length > 0) {
            activeFilterText.textContent = activeFilters.join(' | ');
        } else {
            activeFilterText.textContent = 'All reservations';
        }

    }

    /* CLEAR ALL FILTERS */

    function clearAllFilters() {

        searchInput.value = '';
        statusFilter.value = '';
        categoryFilter.value = '';

        applyReservationFilters();

    }

    /* EVENT LISTENERS */

    searchInput.addEventListener('input', applyReservationFilters);
    statusFilter.addEventListener('change', applyReservationFilters);
    categoryFilter.addEventListener('change', applyReservationFilters);

    clearFiltersButton.addEventListener('click', clearAllFilters);

    if (clearFiltersEmptyButton) {
        clearFiltersEmptyButton.addEventListener(
            'click',
            clearAllFilters
        );
    }

    applyReservationFilters();

});

/* CANCELLATION CONFIRMATION */

function confirmReservationCancellation() {

    return confirm(
        'Are you sure you want to cancel this reservation request? This action cannot be undone.'
    );

}

</script>

<?php endif; ?>

<!-- =====================================================
     RESERVATION SUCCESS AND CANCELLATION POPUPS
===================================================== -->

<?php if ($reservationSubmitted || $reservationCancelResult): ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>

document.addEventListener('DOMContentLoaded', function () {

    if (window.history.replaceState) {

        const cleanUrl = new URL(window.location.href);

        cleanUrl.searchParams.delete('request_submitted');

        window.history.replaceState(
            {},
            document.title,
            cleanUrl.pathname + cleanUrl.search + cleanUrl.hash
        );

    }

    <?php if ($reservationSubmitted): ?>

        Swal.fire({

            icon: 'success',

            title: 'Reservation Submitted Successfully!',

            html: `
                <p style="font-size:14px; color:#536b82; line-height:1.7; margin:0;">
                    Your equipment reservation request has been submitted successfully.
                    <br><br>
                    <strong style="color:#1769aa;">
                        Your request is now pending administrator approval.
                    </strong>
                </p>
            `,

            confirmButtonText: 'View My Reservations',

            confirmButtonColor: '#1769aa',

            allowOutsideClick: false,

            allowEscapeKey: false,

            width: '480px',

            customClass: {
                popup: 'labnexa-success-popup',
                confirmButton: 'labnexa-success-button'
            }

        });

    <?php elseif ($reservationCancelResult): ?>

        Swal.fire({

            icon: <?= json_encode($reservationCancelResult['type']); ?>,

            title: <?= json_encode(
                $reservationCancelResult['type'] === 'success'
                    ? 'Reservation Cancelled'
                    : 'Cancellation Unsuccessful'
            ); ?>,

            text: <?= json_encode($reservationCancelResult['message']); ?>,

            confirmButtonText: 'OK',

            confirmButtonColor: '#1769aa',

            customClass: {
                popup: 'labnexa-success-popup',
                confirmButton: 'labnexa-success-button'
            }

        });

    <?php endif; ?>

});

</script>

<?php endif; ?>

<?php include 'dashboard_footer.php'; ?>
