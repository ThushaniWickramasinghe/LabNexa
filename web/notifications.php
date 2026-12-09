
<?php
session_start();

if (!isset($_SESSION['USERID'])) {
    header("Location: login.php");
    exit();
}

require_once '../function.php';

$db = dbConn();
$userId = $_SESSION['USERID'];

// Mark one notification as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {

    $notificationId = filter_var(
        $_POST['notification_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    if ($notificationId) {
        $stmt = $db->prepare("
            UPDATE notifications
            SET IsRead = 1, ReadAt = NOW()
            WHERE NotificationId = ?
              AND UserId = ?
        ");

        $stmt->bind_param("ii", $notificationId, $userId);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: notifications.php");
    exit();
}

// Mark all notifications as read
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all_read'])) {

    $stmt = $db->prepare("
        UPDATE notifications
        SET IsRead = 1, ReadAt = NOW()
        WHERE UserId = ?
          AND IsRead = 0
    ");

    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $stmt->close();

    header("Location: notifications.php");
    exit();
}

// Get unread notification count
$stmt = $db->prepare("
    SELECT COUNT(*) AS UnreadCount
    FROM notifications
    WHERE UserId = ? AND IsRead = 0
");

$stmt->bind_param("i", $userId);
$stmt->execute();

$unreadCount = $stmt->get_result()->fetch_assoc()['UnreadCount'];

$stmt->close();

// Retrieve notifications
$stmt = $db->prepare("
    SELECT
        NotificationId,
        ReservationId,
        NotificationType,
        Title,
        Message,
        IsRead,
        CreatedAt
    FROM notifications
    WHERE UserId = ?
    ORDER BY CreatedAt DESC
");

$stmt->bind_param("i", $userId);
$stmt->execute();

$result = $stmt->get_result();

$notifications = [];

while ($row = $result->fetch_assoc()) {
    $notifications[] = $row;
}

$stmt->close();

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>
.notifications-page {
    padding: 25px;
    background: #f5f8fc;
    min-height: 100vh;
}

.notifications-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
}

.notifications-heading h2 {
    color: #102a43;
    font-weight: 700;
    margin-bottom: 5px;
}

.notifications-heading p {
    color: #71869d;
    margin: 0;
}

.notification-card {
    background: #fff;
    border-radius: 12px;
    padding: 19px;
    margin-bottom: 13px;
    display: flex;
    align-items: flex-start;
    gap: 15px;
    box-shadow: 0 3px 12px rgba(16,42,67,.05);
    border-left: 4px solid #1685d9;
}

.notification-card.unread {
    background: #f0f7ff;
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
}

.notification-content h5 {
    color: #123d73;
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 6px;
}

.notification-content p {
    color: #526b84;
    margin-bottom: 8px;
    line-height: 1.6;
}

.notification-date {
    color: #899bad;
    font-size: 12px;
}

.notification-action {
    margin-top: 9px;
}

.notification-action button {
    background: none;
    border: none;
    color: #1769aa;
    font-size: 13px;
    font-weight: 600;
    padding: 0;
}

.notification-empty {
    background: #fff;
    text-align: center;
    padding: 55px 20px;
    border-radius: 13px;
    color: #71869d;
}

.notification-empty i {
    font-size: 42px;
    color: #a9c6df;
    margin-bottom: 15px;
}

.btn-mark-all {
    background: #1769aa;
    border: none;
    color: white;
    padding: 9px 15px;
    border-radius: 7px;
    font-size: 13px;
    font-weight: 600;
}

.btn-mark-all:hover {
    background: #123d73;
    color: white;
}

@media(max-width: 600px) {
    .notifications-page {
        padding: 15px;
    }

    .notifications-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>

<div class="notifications-page">

    <div class="notifications-heading">

        <div>
            <h2>Notifications</h2>
            <p>
                Stay updated about your reservations, equipment and payments.
                <?php if ($unreadCount > 0): ?>
                    <strong><?= (int)$unreadCount ?> unread</strong>
                <?php endif; ?>
            </p>
        </div>

        <?php if ($unreadCount > 0): ?>
            <form method="POST">
                <button type="submit"
                        name="mark_all_read"
                        class="btn-mark-all">
                    <i class="bi bi-check2-all me-1"></i>
                    Mark All as Read
                </button>
            </form>
        <?php endif; ?>

    </div>

    <?php if (!empty($notifications)): ?>

        <?php foreach ($notifications as $notification): ?>

            <?php
            $icon = 'bi-bell';

            switch ($notification['NotificationType']) {
                case 'Approved':
                    $icon = 'bi-check-circle-fill';
                    break;

                case 'Rejected':
                    $icon = 'bi-x-circle-fill';
                    break;

                case 'Pickup Reminder':
                    $icon = 'bi-box-arrow-in-down';
                    break;

                case 'Return Reminder':
                    $icon = 'bi-calendar-check';
                    break;

                case 'Overdue':
                    $icon = 'bi-clock-history';
                    break;

                case 'Fine Added':
                    $icon = 'bi-exclamation-circle';
                    break;

                case 'Fine Paid':
                    $icon = 'bi-cash-coin';
                    break;
            }
            ?>

            <div class="notification-card
                <?= $notification['IsRead'] == 0 ? 'unread' : '' ?>">

                <div class="notification-icon">
                    <i class="bi <?= $icon ?>"></i>
                </div>

                <div class="notification-content">

                    <h5>
                        <?= htmlspecialchars($notification['Title']) ?>

                        <?php if ($notification['IsRead'] == 0): ?>
                            <span class="badge bg-primary ms-1">New</span>
                        <?php endif; ?>
                    </h5>

                    <p>
                        <?= nl2br(htmlspecialchars($notification['Message'])) ?>
                    </p>

                    <div class="notification-date">
                        <i class="bi bi-clock me-1"></i>
                        <?= date(
                            'd M Y, h:i A',
                            strtotime($notification['CreatedAt'])
                        ) ?>
                    </div>

                    <div class="notification-action">

                        <?php if (!empty($notification['ReservationId'])): ?>
                            <a href="reservation_details.php?id=<?= (int)$notification['ReservationId'] ?>"
                               class="text-decoration-none me-3">
                                View Reservation
                            </a>
                        <?php endif; ?>

                        <?php if ($notification['IsRead'] == 0): ?>
                            <form method="POST" class="d-inline">
                                <input type="hidden"
                                       name="notification_id"
                                       value="<?= (int)$notification['NotificationId'] ?>">

                                <button type="submit" name="mark_read">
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
            <p>You will receive updates about your reservations and equipment here.</p>
        </div>

    <?php endif; ?>

</div>

<?php include 'dashboard_footer.php'; ?>
