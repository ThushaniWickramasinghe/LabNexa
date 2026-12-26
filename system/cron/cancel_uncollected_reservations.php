<?php
/**
 * DEPRECATED LabNexa scheduled-task entry point.
 * The pickup reminders, two-day collection grace period, automatic
 * cancellation, return reminders and overdue notifications are now handled
 * by LabNexa_return_reminders_auto_cancel.php.
 * Schedule ONLY that canonical file. This wrapper intentionally does nothing
 * to prevent duplicate processing when an old Task Scheduler entry remains.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI access only.\n");
}
echo "This LabNexa cron script is deprecated. Run LabNexa_return_reminders_auto_cancel.php instead.\n";
