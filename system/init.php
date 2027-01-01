
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../function.php';

if (!defined('ADMIN_BASE_URL')) {
    define('ADMIN_BASE_URL', '/labnexa/system/admin/');
}

if (
    !isset($_SESSION['USERID']) ||
    !isset($_SESSION['USERTYPE']) ||
    strtolower($_SESSION['USERTYPE']) !== 'admin'
) {
    header("Location: " . ADMIN_BASE_URL . "login.php");
    exit();
}

$conn = dbConn();

if (!$conn) {
    die("Database connection failed.");
}

/* =====================================================
   RUN RESERVATION REMINDERS AND OVERDUE CHECKS
   Triggered when an authenticated admin opens the system.
===================================================== */

if (!defined('LABNEXA_INTERNAL_CRON_TRIGGER')) {
    define('LABNEXA_INTERNAL_CRON_TRIGGER', true);
}

require_once __DIR__ . '/cron/LabNexa_return_reminders_auto_cancel.php';


/* =====================================================
   GENERATE MAINTENANCE OVERDUE NOTIFICATIONS
===================================================== */

if (isset($conn) && $conn instanceof mysqli) {

    try {

        $notificationSql = "
            INSERT INTO admin_notifications
            (
                MaintenanceId,
                NotificationType,
                Title,
                Message,
                IsRead,
                CreatedAt
            )
            SELECT
                m.MaintenanceId,
                'Maintenance Overdue',
                'Maintenance Overdue',
                CONCAT(
                    'Maintenance for ',
                    COALESCE(e.EquipmentName, 'Unknown Equipment'),
                    ' (Serial No: ',
                    COALESCE(e.SerialNumber, 'Not available'),
                    ') - ',
                    m.MaintenanceType,
                    ' has passed its expected completion date of ',
                    DATE_FORMAT(m.EndDate, '%d %b %Y'),
                    '. Overdue by ',
                    DATEDIFF(CURDATE(), m.EndDate),
                    ' day(s).'
                ),
                0,
                NOW()
            FROM maintenance m
            LEFT JOIN equipment e
                ON m.EquipmentId = e.EquipmentId
            WHERE m.Status = 'In Progress'
            AND m.EndDate IS NOT NULL
            AND m.EndDate < CURDATE()
            AND NOT EXISTS (
                SELECT 1
                FROM admin_notifications an
                WHERE an.MaintenanceId = m.MaintenanceId
                AND an.NotificationType = 'Maintenance Overdue'
            )
        ";

        $conn->query($notificationSql);

    } catch (Throwable $e) {

        error_log(
            'Maintenance notification error: ' . $e->getMessage()
        );

    }
}
