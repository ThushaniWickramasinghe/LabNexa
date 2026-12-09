
<?php
/**
 * LabNexa notification helper.
 *
 * Include this file after connecting to the database.
 */

function createNotification(
    mysqli $db,
    $userId,
    $reservationId,
    string $type,
    string $title,
    string $message,
    ?string $notificationKey = null
): bool {

    if ($notificationKey !== null) {
        $stmt = $db->prepare("
            INSERT IGNORE INTO notifications
            (UserId, ReservationId, NotificationType, Title, Message, NotificationKey)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        if (!$stmt) {
            return false;
        }

        $stmt->bind_param(
            "iissss",
            $userId,
            $reservationId,
            $type,
            $title,
            $message,
            $notificationKey
        );
    } else {
        $stmt = $db->prepare("
            INSERT INTO notifications
            (UserId, ReservationId, NotificationType, Title, Message)
            VALUES (?, ?, ?, ?, ?)
        ");

        if (!$stmt) {
            return false;
        }

        $stmt->bind_param(
            "iisss",
            $userId,
            $reservationId,
            $type,
            $title,
            $message
        );
    }

    $success = $stmt->execute();
    $stmt->close();

    return $success;
}
