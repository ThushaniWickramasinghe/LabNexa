
<?php

$adminName = trim(
    ($_SESSION['FIRSTNAME'] ?? '') . ' ' .
    ($_SESSION['LASTNAME'] ?? '')
);

if ($adminName === '') {
    $adminName = 'Administrator';
}

/* =====================================================
   FETCH ADMIN NOTIFICATIONS
===================================================== */

$unreadNotifications = 0;
$adminNotifications = [];

if (isset($conn) && $conn instanceof mysqli) {

    // Get total unread notification count
    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM admin_notifications
        WHERE IsRead = 0
    ");

    if ($countStmt) {
        $countStmt->execute();

        $countResult = $countStmt->get_result();

        $unreadNotifications = (int)(
            $countResult->fetch_assoc()['total'] ?? 0
        );

        $countStmt->close();
    }

    // Fetch ALL notifications (no LIMIT)
    $notificationStmt = $conn->prepare("
        SELECT
            NotificationId,
            Title,
            Message,
            IsRead,
            CreatedAt
        FROM admin_notifications
        ORDER BY CreatedAt DESC, NotificationId DESC
    ");

    if ($notificationStmt) {

        $notificationStmt->execute();

        $notificationResult = $notificationStmt->get_result();

        while ($row = $notificationResult->fetch_assoc()) {
            $adminNotifications[] = $row;
        }

        $notificationStmt->close();
    }
}

?>

<style>

/* =====================================================
   ADMIN NOTIFICATION DROPDOWN
===================================================== */

.admin-notification-dropdown {
    width: 380px;
    max-width: 90vw;
    padding: 0 !important;
    border: 1px solid #e9eff5 !important;
    border-radius: 10px !important;
    overflow: hidden;
}

/* Header */

.admin-notification-header {
    padding: 15px;
    background: #ffffff;
    border-bottom: 1px solid #e9eff5;
    position: sticky;
    top: 0;
    z-index: 2;
}

/* Scrollable notification list */

.admin-notification-list {
    max-height: 450px;
    overflow-y: auto;
    overflow-x: hidden;
    overscroll-behavior: contain;
}

/* Scrollbar */

.admin-notification-list::-webkit-scrollbar {
    width: 7px;
}

.admin-notification-list::-webkit-scrollbar-track {
    background: #f4f7fa;
}

.admin-notification-list::-webkit-scrollbar-thumb {
    background: #bdcbd8;
    border-radius: 10px;
}

.admin-notification-list::-webkit-scrollbar-thumb:hover {
    background: #8298ab;
}

/* Individual notification */

.admin-notification-item {
    display: block;
    padding: 14px 15px;
    text-decoration: none;
    border-bottom: 1px solid #edf1f5;
    white-space: normal;
    transition: background .2s ease;
}

.admin-notification-item:hover {
    background: #f5f8fc !important;
}

/* Unread */

.admin-notification-item.unread {
    background: #f0f6ff;
}

/* Icon */

.admin-notification-icon {
    width: 38px;
    height: 38px;
    min-width: 38px;
    border-radius: 50%;
    background: #fff2e6;
    color: #d9822b;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* Notification title */

.admin-notification-title {
    font-size: 12px;
    font-weight: 700;
    color: #102a43;
    overflow-wrap: anywhere;
}

/* Message */

.admin-notification-message {
    font-size: 11px;
    color: #52677d;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

/* Date */

.admin-notification-date {
    font-size: 10px;
    color: #8293a5;
}

/* Unread indicator */

.admin-notification-dot {
    width: 8px;
    height: 8px;
    min-width: 8px;
    border-radius: 50%;
    background: #1769aa;
    margin-top: 4px;
}

/* Empty state */

.admin-notification-empty {
    padding: 35px 15px;
    text-align: center;
    color: #8293a5;
}

@media (max-width: 576px) {

    .admin-notification-dropdown {
        width: 340px;
    }

    .admin-notification-list {
        max-height: 400px;
    }

}

</style>


<header class="admin-header">

    <div class="header-left">

        <button type="button"
                id="sidebarToggle"
                class="sidebar-toggle"
                aria-label="Toggle sidebar">

            <i class="fas fa-bars"></i>

        </button>

        <a class="admin-brand" href="<?= ADMIN_BASE_URL ?>dashboard.php">

            <i class="bi bi-cpu brand-icon"></i>

            <span>Lab<span class="brand-nexa">Nexa</span></span>

        </a>

        <div class="header-divider"></div>

        <div class="header-page-title">

            <h5><?= htmlspecialchars($pageTitle ?? 'Dashboard', ENT_QUOTES, 'UTF-8') ?></h5>

            <small>Laboratory Equipment Reservation System</small>

        </div>

    </div>


    <div class="header-right">


        <!-- =========================================
             ADMIN NOTIFICATION BELL
        ========================================== -->

        <div class="dropdown">

            <button
                class="btn position-relative"
                type="button"
                id="adminNotificationBell"
                data-bs-toggle="dropdown"
                data-bs-auto-close="outside"
                aria-expanded="false"
                aria-label="Notifications"
                style="border:none;background:transparent;color:#52677d;"
            >

                <i class="fas fa-bell fa-lg"></i>

                <?php if ($unreadNotifications > 0): ?>

                    <span
                        class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"
                        id="notificationCount"
                    >

                        <?= $unreadNotifications > 99
                            ? '99+'
                            : $unreadNotifications ?>

                    </span>

                <?php endif; ?>

            </button>


            <!-- NOTIFICATION DROPDOWN -->

            <div
                class="dropdown-menu dropdown-menu-end shadow admin-notification-dropdown"
                aria-labelledby="adminNotificationBell"
            >


                <!-- HEADER -->

                <div class="admin-notification-header">

                    <div class="d-flex justify-content-between align-items-center">

                        <h6 class="mb-0 fw-bold" style="color:#102a43;">

                            <i class="fas fa-bell me-2"></i>
                            Notifications

                        </h6>

                        <span class="badge bg-light text-primary">

                            <?= $unreadNotifications ?> unread

                        </span>

                    </div>

                    <small class="text-muted" style="font-size:10px;">

                        <?= count($adminNotifications) ?> notifications

                    </small>

                </div>


                <!-- SCROLLABLE NOTIFICATION LIST -->

                <div class="admin-notification-list">


                    <?php if (!empty($adminNotifications)): ?>


                        <?php foreach ($adminNotifications as $notification): ?>

                            <a
                                href="/labnexa/system/notification_read.php?id=<?= (int)$notification['NotificationId'] ?>"
                                class="admin-notification-item <?= (int)$notification['IsRead'] === 0 ? 'unread' : '' ?>"
                            >

                                <div class="d-flex gap-3">

                                    <!-- ICON -->

                                    <div class="admin-notification-icon">

                                        <i class="fas fa-bell"></i>

                                    </div>


                                    <!-- CONTENT -->

                                    <div class="flex-grow-1">

                                        <div class="d-flex justify-content-between align-items-start gap-2">

                                            <strong class="admin-notification-title">

                                                <?= htmlspecialchars(
                                                    $notification['Title'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>

                                            </strong>


                                            <?php if ((int)$notification['IsRead'] === 0): ?>

                                                <span class="admin-notification-dot"></span>

                                            <?php endif; ?>

                                        </div>


                                        <p class="mb-1 mt-1 admin-notification-message">

                                            <?= htmlspecialchars(
                                                $notification['Message'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>

                                        </p>


                                        <small class="admin-notification-date">

                                            <i class="far fa-clock me-1"></i>

                                            <?= !empty($notification['CreatedAt'])
                                                ? date(
                                                    'd M Y, h:i A',
                                                    strtotime($notification['CreatedAt'])
                                                )
                                                : '' ?>

                                        </small>

                                    </div>

                                </div>

                            </a>

                        <?php endforeach; ?>


                    <?php else: ?>


                        <div class="admin-notification-empty">

                            <i class="far fa-bell fa-2x mb-2"></i>

                            <p class="mb-0" style="font-size:12px;">

                                No notifications received.

                            </p>

                        </div>


                    <?php endif; ?>


                </div>

            </div>

        </div>


        <!-- =========================================
             ADMIN PROFILE
        ========================================== -->

        <div class="admin-profile">

            <div class="admin-avatar">

                <i class="fas fa-user-shield"></i>

            </div>

            <div class="admin-details">

                <strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong>

                <small>System Administrator</small>

            </div>

        </div>


        <!-- LOGOUT -->

        <a href="/labnexa/system/logout.php"
           class="header-logout"
           title="Logout">

            <i class="fas fa-sign-out-alt"></i>

        </a>


    </div>

</header>
