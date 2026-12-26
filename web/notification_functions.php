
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
    ?string $notificationKey = null,
    ?int $paymentId = null
): bool {

    if ($notificationKey !== null) {

        $stmt = $db->prepare("
            INSERT IGNORE INTO notifications
            (
                UserId,
                ReservationId,
                PaymentId,
                NotificationType,
                Title,
                Message,
                NotificationKey
            )
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        if (!$stmt) {
            return false;
        }

        $stmt->bind_param(
            "iiissss",
            $userId,
            $reservationId,
            $paymentId,
            $type,
            $title,
            $message,
            $notificationKey
        );

    } else {

        $stmt = $db->prepare("
            INSERT INTO notifications
            (
                UserId,
                ReservationId,
                PaymentId,
                NotificationType,
                Title,
                Message
            )
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        if (!$stmt) {
            return false;
        }

        $stmt->bind_param(
            "iiisss",
            $userId,
            $reservationId,
            $paymentId,
            $type,
            $title,
            $message
        );
    }

    $success = $stmt->execute();
    $stmt->close();

    return $success;
}
