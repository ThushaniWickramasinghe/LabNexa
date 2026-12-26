
<?php

require_once __DIR__ . '/init.php';

/* =====================================================
   VALIDATE NOTIFICATION ID
===================================================== */

$notificationId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$notificationId || $notificationId <= 0) {
    header('Location: /labnexa/system/');
    exit();
}


/* =====================================================
   FETCH SELECTED NOTIFICATION
===================================================== */

$stmt = $conn->prepare("
    SELECT
        NotificationId,
        ReservationId,
        Title,
        Message,
        NotificationType,
        CreatedAt,
        IsRead
    FROM admin_notifications
    WHERE NotificationId = ?
    LIMIT 1
");

if (!$stmt) {
    die('Unable to retrieve notification.');
}

$stmt->bind_param('i', $notificationId);
$stmt->execute();

$notification = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$notification) {
    header('Location: /labnexa/system/');
    exit();
}


/* =====================================================
   MARK NOTIFICATION AS READ
===================================================== */

$stmt = $conn->prepare("
    UPDATE admin_notifications
    SET
        IsRead = 1,
        ReadAt = NOW()
    WHERE NotificationId = ?
");

if ($stmt) {
    $stmt->bind_param('i', $notificationId);
    $stmt->execute();
    $stmt->close();
}


/* =====================================================
   DETERMINE NOTIFICATION ACTION
===================================================== */

$isReservationNotification =
    ($notification['NotificationType'] === 'Reservation')
    && !empty($notification['ReservationId'])
    && (int)$notification['ReservationId'] > 0;

$isMaintenanceNotification =
    ($notification['NotificationType'] === 'Maintenance Overdue');

$reservationId = $isReservationNotification
    ? (int)$notification['ReservationId']
    : 0;


/* =====================================================
   BACK BUTTON DESTINATION
===================================================== */

if ($isReservationNotification) {

    $backUrl = 'reservation/manage.php?reservation_id=' . $reservationId;

} else {

    $backUrl = 'maintenance/manage.php';

}


/* =====================================================
   PAGE SETTINGS
===================================================== */

$pageTitle = 'Notification Details';
$activePage = 'maintenance';

ob_start();

?>

<style>

/* =====================================================
   NOTIFICATION DETAILS PAGE
===================================================== */

.notification-page-title {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.notification-page-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 24px;
}

.notification-card {
    background: #ffffff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(16, 42, 67, .04);
}

.notification-icon {
    width: 48px;
    height: 48px;
    min-width: 48px;
    border-radius: 10px;
    background: #fff2e6;
    color: #d9822b;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
}

.notification-title {
    color: #102a43;
    font-size: 16px;
    font-weight: 700;
    margin-bottom: 5px;
}

.notification-date {
    color: #71869d;
    font-size: 11px;
}

.notification-section-title {
    color: #102a43;
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 10px;
}

.notification-message {
    color: #52677d;
    font-size: 13px;
    line-height: 1.8;
    margin-bottom: 22px;
    overflow-wrap: anywhere;
}

.notification-divider {
    border-color: #e9eff5;
    margin: 20px 0;
}

/* Primary button */

.notification-btn-primary {
    background: #245f87;
    color: #ffffff;
    border: 1px solid #245f87;
    border-radius: 6px;
    padding: 9px 15px;
    font-size: 12px;
    font-weight: 500;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    transition: .2s ease;
}

.notification-btn-primary:hover {
    background: #194b6e;
    border-color: #194b6e;
    color: #ffffff;
}

/* Back button */

.notification-btn-back {
    background: #245f87;
    color: #ffffff;
    border: 1px solid #245f87;
    border-radius: 6px;
    padding: 8px 13px;
    font-size: 12px;
    font-weight: 500;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    transition: .2s ease;
}

.notification-btn-back:hover {
    background: #194b6e;
    border-color: #194b6e;
    color: #ffffff;
}

/* Responsive */

@media (max-width: 576px) {

    .notification-card {
        padding: 15px;
    }

    .notification-page-title {
        font-size: 20px;
    }

    .notification-header {
        gap: 12px;
    }

    .notification-btn-primary,
    .notification-btn-back {
        font-size: 11px;
        padding: 8px 11px;
    }

}

</style>


<div class="container-fluid">

    <!-- PAGE HEADING -->

    <div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

        <div>

            <h3 class="notification-page-title">
                Notification Details
            </h3>

            <p class="notification-page-description">
                View notification information and system updates.
            </p>

        </div>

        <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>"
           class="notification-btn-back">

            <i class="fas fa-chevron-left me-2"></i>
            Back

        </a>

    </div>


    <!-- NOTIFICATION CARD -->

    <div class="notification-card">

        <!-- NOTIFICATION HEADER -->

        <div class="d-flex align-items-center notification-header gap-3">

            <div class="notification-icon">

                <?php if ($isReservationNotification): ?>

                    <i class="fas fa-calendar-check"></i>

                <?php else: ?>

                    <i class="fas fa-tools"></i>

                <?php endif; ?>

            </div>

            <div class="flex-grow-1">

                <h5 class="notification-title">

                    <?= htmlspecialchars(
                        $notification['Title'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                </h5>

                <small class="notification-date">

                    <i class="far fa-clock me-1"></i>

                    <?= date(
                        'd M Y, h:i A',
                        strtotime($notification['CreatedAt'])
                    ) ?>

                </small>

            </div>

        </div>


        <hr class="notification-divider">


        <!-- NOTIFICATION MESSAGE -->

        <h6 class="notification-section-title">
            Notification Message
        </h6>

        <p class="notification-message">

            <?= nl2br(htmlspecialchars(
                $notification['Message'],
                ENT_QUOTES,
                'UTF-8'
            )) ?>

        </p>


        <!-- RESERVATION ACTION -->

        <?php if ($isReservationNotification): ?>

            <a href="reservation/manage.php?reservation_id=<?= $reservationId ?>"
               class="notification-btn-primary">

                <i class="fas fa-eye"></i>
                View Reservation Request

            </a>


        <!-- MAINTENANCE ACTION -->

        <?php elseif ($isMaintenanceNotification): ?>

            <a href="maintenance/manage.php?status=In+Progress"
               class="notification-btn-primary">

                <i class="fas fa-tools"></i>
                View Maintenance Records

            </a>

        <?php endif; ?>

    </div>

</div>


<?php

$content = ob_get_clean();

include __DIR__ . '/layouts.php';

?>
