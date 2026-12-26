
<?php
/**
 * LabNexa - User Notifications
 *
 * Payment notifications:
 * - Fine Paid / Partial Payment -> Exact payment receipt
 * - Fine Added -> Outstanding fine summary
 *
 * Reservation notifications:
 * - Open the related reservation
 *
 * Security:
 * - All notification actions are restricted to the logged-in user.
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

$db = dbConn();
$userId = (int)$_SESSION['USERID'];

if (!$db || !($db instanceof mysqli) || $db->connect_error) {
    die("Database connection failed.");
}

/* =====================================================
   HELPER: GET EXACT PAYMENT ID
===================================================== */

function getNotificationPaymentId(array $notification): int
{
    // First use the PaymentId column.
    $paymentId = (int)($notification['PaymentId'] ?? 0);

    if ($paymentId > 0) {
        return $paymentId;
    }

    // Recover the exact payment ID from NotificationKey.
    $notificationKey = trim(
        (string)($notification['NotificationKey'] ?? '')
    );

    if (
        preg_match(
            '/^fine_payment_(\d+)$/',
            $notificationKey,
            $matches
        )
    ) {
        return (int)$matches[1];
    }

    return 0;
}

/* =====================================================
   HELPER: GET NOTIFICATION DESTINATION
===================================================== */

function getNotificationDestination(array $notification): string
{
    $type = strtolower(
        trim($notification['NotificationType'] ?? '')
    );

    $title = strtolower(
        trim($notification['Title'] ?? '')
    );

    // Exact payment receipt.
    $paymentId = getNotificationPaymentId($notification);

    $isPaymentNotification =
        strpos($type, 'payment') !== false ||
        strpos($type, 'paid') !== false ||
        strpos($type, 'fine payment') !== false ||
        strpos($title, 'payment') !== false;

    if ($paymentId > 0 && $isPaymentNotification) {
        return 'fine_payment_receipt.php?id=' . $paymentId;
    }

    // Fine added notification.
    if (in_array($type, [
        'fine added',
        'fineadded',
        'fine_added'
    ], true)) {
        return 'fine_outstanding_summary.php';
    }

    // Reservation notification.
    if (!empty($notification['ReservationId'])) {
        return 'reservation_details.php?id=' .
            (int)$notification['ReservationId'];
    }

    return 'notifications.php';
}

/* =====================================================
   OPEN NOTIFICATION
   MARK AS READ AND REDIRECT TO RELATED PAGE
===================================================== */

if (isset($_GET['open_notification'])) {

    $notificationId = filter_var(
        $_GET['open_notification'],
        FILTER_VALIDATE_INT
    );

    if ($notificationId && $notificationId > 0) {

        $stmt = $db->prepare("
            SELECT
                NotificationId,
                ReservationId,
                PaymentId,
                NotificationKey,
                NotificationType,
                Title
            FROM notifications
            WHERE NotificationId = ?
              AND UserId = ?
            LIMIT 1
        ");

        if ($stmt) {

            $stmt->bind_param("ii", $notificationId, $userId);
            $stmt->execute();

            $notification = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if ($notification) {

                // Mark this user's notification as read.
                $updateStmt = $db->prepare("
                    UPDATE notifications
                    SET IsRead = 1,
                        ReadAt = NOW()
                    WHERE NotificationId = ?
                      AND UserId = ?
                      AND IsRead = 0
                ");

                if ($updateStmt) {

                    $updateStmt->bind_param(
                        "ii",
                        $notificationId,
                        $userId
                    );

                    $updateStmt->execute();
                    $updateStmt->close();
                }

                $destination = getNotificationDestination(
                    $notification
                );

                header("Location: " . $destination);
                exit();
            }
        }
    }

    header("Location: notifications.php");
    exit();
}

/* =====================================================
   MARK ONE NOTIFICATION AS READ
===================================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['mark_read'])
) {

    $notificationId = filter_var(
        $_POST['notification_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    if ($notificationId && $notificationId > 0) {

        $stmt = $db->prepare("
            UPDATE notifications
            SET IsRead = 1,
                ReadAt = NOW()
            WHERE NotificationId = ?
              AND UserId = ?
              AND IsRead = 0
        ");

        if ($stmt) {

            $stmt->bind_param("ii", $notificationId, $userId);
            $stmt->execute();
            $stmt->close();
        }
    }

    header("Location: notifications.php");
    exit();
}

/* =====================================================
   MARK ALL NOTIFICATIONS AS READ
===================================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['mark_all_read'])
) {

    $stmt = $db->prepare("
        UPDATE notifications
        SET IsRead = 1,
            ReadAt = NOW()
        WHERE UserId = ?
          AND IsRead = 0
    ");

    if ($stmt) {

        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: notifications.php");
    exit();
}

/* =====================================================
   GET UNREAD NOTIFICATION COUNT
===================================================== */

$unreadCount = 0;

$stmt = $db->prepare("
    SELECT COUNT(*) AS UnreadCount
    FROM notifications
    WHERE UserId = ?
      AND IsRead = 0
");

if ($stmt) {

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $unreadCount = (int)(
        $stmt->get_result()->fetch_assoc()['UnreadCount'] ?? 0
    );

    $stmt->close();
}

/* =====================================================
   RETRIEVE NOTIFICATIONS
===================================================== */

$notifications = [];

$stmt = $db->prepare("
    SELECT
        NotificationId,
        ReservationId,
        PaymentId,
        NotificationKey,
        NotificationType,
        Title,
        Message,
        IsRead,
        CreatedAt
    FROM notifications
    WHERE UserId = ?
    ORDER BY CreatedAt DESC
");

if ($stmt) {

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $notifications[] = $row;
    }

    $stmt->close();
}

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>

/* =========================================================
   PAGE LAYOUT
========================================================= */

.notifications-page {
    padding: 5px 2px 25px;
    background: #f4f7fb;
    min-height: 100vh;
}

/* =========================================================
   DARK BLUE PAGE BANNER
========================================================= */

.notifications-banner {
    background: linear-gradient(120deg, #102b50 0%, #174b7d 100%);
    color: #ffffff;
    border-radius: 14px;
    padding: 27px 30px;
    margin-bottom: 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    box-shadow: 0 5px 16px rgba(16, 43, 80, .13);
}

.notifications-banner-content {
    width: 100%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
}

.notifications-banner-title-area {
    display: flex;
    align-items: center;
    gap: 17px;
    min-width: 0;
}

.notifications-banner-icon {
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

.notifications-banner-text {
    min-width: 0;
}

.notifications-banner-text h2 {
    color: #ffffff;
    font-size: 25px;
    font-weight: 700;
    letter-spacing: -.3px;
    margin: 0 0 6px;
}

.notifications-banner-text p {
    color: #d6e5f4;
    font-size: 13px;
    margin: 0;
    line-height: 1.6;
}

/* =========================================================
   BANNER ACTION BUTTONS
========================================================= */

.notifications-banner-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.notifications-banner-action-btn {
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

.notifications-back-btn {
    color: #ffffff !important;
    border: 1px solid rgba(255, 255, 255, .45);
    background: rgba(255, 255, 255, .08);
}

.notifications-back-btn:hover {
    color: #102b50 !important;
    background: #ffffff;
    border-color: #ffffff;
    transform: translateY(-2px);
}

.notifications-home-btn {
    color: #102b50 !important;
    background: #ffffff;
    border: 1px solid #ffffff;
}

.notifications-home-btn:hover {
    color: #102b50 !important;
    background: #e9f2fa;
    border-color: #e9f2fa;
    transform: translateY(-2px);
}

/* =========================================================
   NOTIFICATIONS HEADING
========================================================= */

.notifications-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 20px;
    padding: 0 2px;
}

.notifications-heading h4 {
    color: #102a43;
    font-size: 18px;
    font-weight: 700;
    margin-bottom: 5px;
}

.notifications-heading p {
    color: #71869d;
    font-size: 13px;
    margin: 0;
}

.notifications-unread-count {
    color: #1769aa;
    font-weight: 700;
    margin-left: 5px;
}

/* =========================================================
   NOTIFICATION CARDS
========================================================= */

.notification-card {
    background: #ffffff;
    border-radius: 12px;
    padding: 19px;
    margin-bottom: 13px;
    display: flex;
    align-items: flex-start;
    gap: 15px;
    box-shadow: 0 3px 12px rgba(16,42,67,.05);
    border-left: 4px solid #1685d9;
    transition: box-shadow .2s ease, transform .2s ease;
}

.notification-card:hover {
    box-shadow: 0 5px 16px rgba(16,42,67,.09);
    transform: translateY(-1px);
}

.notification-card.unread {
    background: #f0f7ff;
    border-left-color: #1769aa;
}

.notification-icon {
    width: 43px;
    height: 43px;
    min-width: 43px;
    border-radius: 50%;
    background: #eaf2f9;
    color: #1769aa;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 19px;
}

.notification-content {
    flex: 1;
    min-width: 0;
}

.notification-content h5 {
    color: #123d73;
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 6px;
}

.notification-content p {
    color: #526b84;
    font-size: 13px;
    margin-bottom: 8px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.notification-date {
    color: #899bad;
    font-size: 12px;
}

.notification-action {
    margin-top: 10px;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.notification-action a,
.notification-action button {
    background: none;
    border: none;
    color: #1769aa;
    font-size: 13px;
    font-weight: 600;
    padding: 0;
    text-decoration: none;
}

.notification-action a:hover,
.notification-action button:hover {
    color: #123d73;
    text-decoration: underline;
}

/* =========================================================
   MARK ALL BUTTON
========================================================= */

.btn-mark-all {
    background: #1769aa;
    border: none;
    color: white;
    padding: 9px 15px;
    border-radius: 7px;
    font-size: 13px;
    font-weight: 600;
    transition: background .2s ease;
    white-space: nowrap;
}

.btn-mark-all:hover {
    background: #123d73;
    color: white;
}

/* =========================================================
   EMPTY STATE
========================================================= */

.notification-empty {
    background: #fff;
    text-align: center;
    padding: 55px 20px;
    border-radius: 13px;
    color: #71869d;
    box-shadow: 0 3px 12px rgba(16,42,67,.05);
}

.notification-empty i {
    font-size: 42px;
    color: #a9c6df;
    margin-bottom: 15px;
}

.notification-empty h5 {
    color: #34495e;
    font-weight: 700;
    margin-bottom: 8px;
}

.notification-empty p {
    font-size: 13px;
    margin: 0;
}

/* =========================================================
   RESPONSIVE DESIGN
========================================================= */

@media(max-width: 768px) {

    .notifications-page {
        padding: 15px 16px 25px;
    }

    .notifications-banner {
        padding: 23px 21px;
    }

    .notifications-banner-content {
        align-items: flex-start;
        flex-direction: column;
    }

    .notifications-banner-title-area {
        align-items: flex-start;
    }

    .notifications-banner-text h2 {
        font-size: 21px;
    }

    .notifications-banner-text p {
        font-size: 12px;
    }

    .notifications-banner-icon {
        width: 48px;
        height: 48px;
        min-width: 48px;
        font-size: 22px;
    }

    .notifications-banner-actions {
        width: 100%;
    }

    .notifications-banner-action-btn {
        flex: 1;
    }

    .notifications-heading {
        align-items: flex-start;
    }
}

@media(max-width: 600px) {

    .notifications-heading {
        flex-direction: column;
    }

    .btn-mark-all {
        width: 100%;
    }

    .notification-card {
        padding: 16px;
        gap: 12px;
    }

    .notification-icon {
        width: 39px;
        height: 39px;
        min-width: 39px;
        font-size: 17px;
    }
}

@media(max-width: 420px) {

    .notifications-banner-title-area {
        gap: 12px;
    }

    .notifications-banner-text h2 {
        font-size: 18px;
    }

    .notifications-banner-icon {
        width: 46px;
        height: 46px;
        min-width: 46px;
        font-size: 21px;
    }

    .notifications-banner-action-btn {
        padding: 9px 10px;
        font-size: 12px;
    }

    .notification-content h5 {
        font-size: 14px;
    }
}

</style>

<div class="container-fluid notifications-page">

    <!-- =================================================
         DARK BLUE PAGE BANNER
    ================================================== -->

    <div class="notifications-banner">

        <div class="notifications-banner-content">

            <div class="notifications-banner-title-area">

                <div class="notifications-banner-icon">
                    <i class="bi bi-bell-fill"></i>
                </div>

                <div class="notifications-banner-text">

                    <h2>Notifications</h2>

                    <p>
                        Stay updated about your reservations,
                        equipment and payments.
                    </p>

                </div>

            </div>

            <div class="notifications-banner-actions">

                <a
                    href="user_dashboard.php"
                    class="notifications-banner-action-btn notifications-back-btn"
                >
                    <i class="bi bi-arrow-left"></i>
                    Back
                </a>

                <a
                    href="user_dashboard.php"
                    class="notifications-banner-action-btn notifications-home-btn"
                >
                    <i class="bi bi-house-door-fill"></i>
                    Home
                </a>

            </div>

        </div>

    </div>

    <!-- =================================================
         NOTIFICATIONS HEADING
    ================================================== -->

    <div class="notifications-heading">

        <div>

            <h4>All Notifications</h4>

            <p>
                Review your latest updates.

                <?php if ($unreadCount > 0): ?>

                    <span class="notifications-unread-count">
                        <?= (int)$unreadCount ?> unread
                    </span>

                <?php endif; ?>

            </p>

        </div>

        <?php if ($unreadCount > 0): ?>

            <form method="POST">

                <button
                    type="submit"
                    name="mark_all_read"
                    value="1"
                    class="btn-mark-all"
                >
                    <i class="bi bi-check2-all me-1"></i>
                    Mark All as Read
                </button>

            </form>

        <?php endif; ?>

    </div>

    <!-- =================================================
         NOTIFICATION LIST
    ================================================== -->

    <?php if (!empty($notifications)): ?>

        <?php foreach ($notifications as $notification): ?>

            <?php

            $icon = 'bi-bell';

            $type = strtolower(
                trim($notification['NotificationType'] ?? '')
            );

            switch ($type) {

                case 'approved':
                case 'reservationapproved':
                case 'reservation_approved':
                    $icon = 'bi-check-circle-fill';
                    break;

                case 'rejected':
                case 'reservationrejected':
                case 'reservation_rejected':
                    $icon = 'bi-x-circle-fill';
                    break;

                case 'pickup reminder':
                case 'pickupreminder':
                case 'pickup_reminder':
                    $icon = 'bi-box-arrow-in-down';
                    break;

                case 'return reminder':
                case 'returnreminder':
                case 'return_reminder':
                    $icon = 'bi-calendar-check';
                    break;

                case 'overdue':
                case 'equipmentoverdue':
                case 'equipment_overdue':
                    $icon = 'bi-clock-history';
                    break;

                case 'fine added':
                case 'fineadded':
                case 'fine_added':
                    $icon = 'bi-exclamation-circle';
                    break;

                case 'fine paid':
                case 'finepaid':
                case 'fine_paid':
                case 'partial payment':
                case 'partialpayment':
                case 'partial_payment':
                case 'payment received':
                case 'paymentreceived':
                case 'fine payment':
                    $icon = 'bi-cash-coin';
                    break;
            }

            $isUnread = ((int)$notification['IsRead'] === 0);

            $paymentId = getNotificationPaymentId($notification);

            $destination = getNotificationDestination($notification);

            $hasPayment = ($paymentId > 0);

            $isFineAdded = in_array($type, [
                'fine added',
                'fineadded',
                'fine_added'
            ], true);

            $hasReservation = !empty($notification['ReservationId']);

            ?>

            <div class="notification-card <?= $isUnread ? 'unread' : ''; ?>">

                <div class="notification-icon">

                    <i class="bi <?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8'); ?>"></i>

                </div>

                <div class="notification-content">

                    <h5>

                        <?= htmlspecialchars(
                            $notification['Title'] ?? 'Notification',
                            ENT_QUOTES,
                            'UTF-8'
                        ); ?>

                        <?php if ($isUnread): ?>

                            <span class="badge bg-primary ms-1">
                                New
                            </span>

                        <?php endif; ?>

                    </h5>

                    <p>
                        <?= nl2br(
                            htmlspecialchars(
                                $notification['Message'] ?? '',
                                ENT_QUOTES,
                                'UTF-8'
                            )
                        ); ?>
                    </p>

                    <div class="notification-date">

                        <i class="bi bi-clock me-1"></i>

                        <?= !empty($notification['CreatedAt'])
                            ? date(
                                'd M Y, h:i A',
                                strtotime($notification['CreatedAt'])
                            )
                            : 'Date unavailable'; ?>

                    </div>

                    <div class="notification-action">

                        <?php if ($hasPayment): ?>

                            <a
                                href="notifications.php?open_notification=<?= (int)$notification['NotificationId']; ?>"
                            >
                                <i class="bi bi-receipt me-1"></i>
                                View Payment Receipt
                            </a>

                        <?php elseif ($isFineAdded): ?>

                            <a
                                href="notifications.php?open_notification=<?= (int)$notification['NotificationId']; ?>"
                            >
                                <i class="bi bi-wallet2 me-1"></i>
                                View Outstanding Fine
                            </a>

                        <?php elseif ($hasReservation): ?>

                            <a
                                href="notifications.php?open_notification=<?= (int)$notification['NotificationId']; ?>"
                            >
                                <i class="bi bi-eye me-1"></i>
                                View Reservation
                            </a>

                        <?php endif; ?>

                        <?php if ($isUnread): ?>

                            <form method="POST" class="d-inline">

                                <input
                                    type="hidden"
                                    name="notification_id"
                                    value="<?= (int)$notification['NotificationId']; ?>"
                                >

                                <button
                                    type="submit"
                                    name="mark_read"
                                    value="1"
                                >
                                    <i class="bi bi-check2 me-1"></i>
                                    Mark as Read
                                </button>

                            </form>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="notification-empty">

            <i class="bi bi-bell-slash d-block"></i>

            <h5>No Notifications Yet</h5>

            <p>
                You will receive updates about your reservations
                and equipment here.
            </p>

        </div>

    <?php endif; ?>

</div>

<?php include 'dashboard_footer.php'; ?>
