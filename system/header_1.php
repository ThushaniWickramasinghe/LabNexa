
<?php

$adminName = trim(
    ($_SESSION['FIRSTNAME'] ?? '') . ' ' .
    ($_SESSION['LASTNAME'] ?? '')
);

if ($adminName === '') {
    $adminName = 'Administrator';
}

// Temporary notification count
$unreadNotificationCount = 2;

?>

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
            <h5><?= htmlspecialchars($pageTitle ?? 'Dashboard') ?></h5>
            <small>Laboratory Equipment Reservation System</small>
        </div>

    </div>

    <div class="header-right">

 
<?php
/* =====================================================
   FETCH ADMIN NOTIFICATIONS
===================================================== */

$unreadNotifications = 0;
$adminNotifications = [];

if (isset($conn) && $conn instanceof mysqli) {

    // Unread notification count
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

    // Latest notifications
    $notificationStmt = $conn->prepare("
        SELECT
            NotificationId,
            Title,
            Message,
            IsRead,
            CreatedAt
        FROM admin_notifications
        ORDER BY CreatedAt DESC
        LIMIT 10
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

<!-- ADMIN NOTIFICATION BELL -->

<div class="dropdown">

    <button
        class="btn position-relative"
        type="button"
        id="adminNotificationBell"
        data-bs-toggle="dropdown"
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
                <?= $unreadNotifications > 99 ? '99+' : $unreadNotifications ?>
            </span>

        <?php endif; ?>

    </button>

    <!-- NOTIFICATION DROPDOWN -->

    <div
        class="dropdown-menu dropdown-menu-end shadow"
        aria-labelledby="adminNotificationBell"
        style="width:350px;max-width:90vw;padding:0;border:1px solid #e9eff5;"
    >

        <div class="d-flex justify-content-between align-items-center p-3 border-bottom">

            <h6 class="mb-0 fw-bold">Notifications</h6>

            <small class="text-muted">
                <?= $unreadNotifications ?> unread
            </small>

        </div>

        <div style="max-height:380px;overflow-y:auto;">

            <?php if (!empty($adminNotifications)): ?>

                <?php foreach ($adminNotifications as $notification): ?>

                    <a
                        href="/labnexa/system/notification_read.php?id=<?= (int)$notification['NotificationId'] ?>"
                        class="dropdown-item p-3 border-bottom text-wrap"
                        style="<?= (int)$notification['IsRead'] === 0
                            ? 'background:#f0f6ff;'
                            : 'background:#fff;' ?>"
                    >

                        <div class="d-flex gap-3">

                            <div
                                class="rounded-circle d-flex align-items-center justify-content-center"
                                style="width:36px;height:36px;min-width:36px;background:#fff2e6;color:#d9822b;"
                            >
                                <i class="fas fa-tools"></i>
                            </div>

                            <div class="flex-grow-1">

                                <div class="d-flex justify-content-between align-items-start">

                                    <strong style="font-size:12px;color:#102a43;">
                                        <?= htmlspecialchars(
                                            $notification['Title'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </strong>

                                    <?php if ((int)$notification['IsRead'] === 0): ?>

                                        <span
                                            style="width:8px;height:8px;border-radius:50%;background:#1769aa;display:inline-block;"
                                        ></span>

                                    <?php endif; ?>

                                </div>

                                <p class="mb-1 mt-1"
                                   style="font-size:11px;color:#52677d;white-space:normal;">

                                    <?= htmlspecialchars(
                                        $notification['Message'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>

                                </p>

                                <small class="text-muted" style="font-size:10px;">

                                    <?= date(
                                        'd M Y, h:i A',
                                        strtotime($notification['CreatedAt'])
                                    ) ?>

                                </small>

                            </div>

                        </div>

                    </a>

                <?php endforeach; ?>

            <?php else: ?>

                <div class="text-center p-4">

                    <i class="far fa-bell fa-2x text-muted mb-2"></i>

                    <p class="mb-0 text-muted" style="font-size:12px;">
                        No notifications received.
                    </p>

                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

        <!-- Admin Profile -->
        <div class="admin-profile">

            <div class="admin-avatar">
                <i class="fas fa-user-shield"></i>
            </div>

            <div class="admin-details">
                <strong><?= htmlspecialchars($adminName) ?></strong>
                <small>System Administrator</small>
            </div>

        </div>

        <!-- Logout -->
        <a href="/labnexa/system/logout.php"
           class="header-logout"
           title="Logout">
            <i class="fas fa-sign-out-alt"></i>
        </a>

    </div>

</header>
