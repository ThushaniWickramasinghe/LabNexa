
<?php
/**
 * LabNexa - Fine Rate Notice
 */

date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../function.php';
require_once __DIR__ . '/../system/fine/fine_functions.php';

/* Establish database connection */
$db = dbConn();

if (!$db || !($db instanceof mysqli) || $db->connect_error) {
    error_log('LabNexa: Database connection failed in fine_rate_notice.php');
    $dailyFineRate = 0.00;
} else {
    $dailyFineRate = getLabNexaDailyFineRate($db);
}
?>

<div class="fine-rate-notice">
    <div class="d-flex align-items-start gap-3">
        <i class="bi bi-info-circle-fill"></i>

        <div>
            <h6>Overdue Fine Policy</h6>

            <p>
                Equipment returned after the approved return date and time
                may be subject to an overdue fine.
            </p>

            <p class="mb-0">
                <strong>Daily Fine Rate:</strong>
                <?= htmlspecialchars(formatLabNexaLkr($dailyFineRate), ENT_QUOTES, 'UTF-8'); ?>
            </p>
        </div>
    </div>
</div>
