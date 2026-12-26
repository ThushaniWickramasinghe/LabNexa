<?php
/**
 * Shared LabNexa fine helpers.
 * Include after system/init.php or web/function.php.
 */
date_default_timezone_set('Asia/Colombo');

if (!function_exists('labnexaFineEscape')) {
    function labnexaFineEscape($value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('formatLabNexaLkr')) {
    function formatLabNexaLkr($amount): string {
        return 'LKR ' . number_format((float)$amount, 2);
    }
}
if (!function_exists('getLabNexaDailyFineRate')) {
    function getLabNexaDailyFineRate(mysqli $db): float {
        $result = $db->query("SELECT DailyFineRate FROM fine_settings WHERE SettingId = 1 LIMIT 1");
        if (!$result || !$row = $result->fetch_assoc()) return 0.00;
        return max(0, (float)$row['DailyFineRate']);
    }
}
if (!function_exists('calculateLabNexaOverdueDays')) {
    function calculateLabNexaOverdueDays(string $dueDate, ?string $dueTime, string $actualReturnDateTime): int {
        $tz = new DateTimeZone('Asia/Colombo');
        $due = new DateTimeImmutable($dueDate . ' ' . ($dueTime ?: '23:59:59'), $tz);
        $returned = new DateTimeImmutable($actualReturnDateTime, $tz);
        if ($returned <= $due) return 0;
        return max(1, (int)ceil(($returned->getTimestamp() - $due->getTimestamp()) / 86400));
    }
}
if (!function_exists('getLabNexaOutstandingFine')) {
    function getLabNexaOutstandingFine(mysqli $db, int $userId): float {
        $stmt = $db->prepare("
            SELECT COALESCE(SUM(GREATEST(TotalFee - PaidAmount, 0)), 0) AS Outstanding
            FROM late_fees
            WHERE ReservationId IN (SELECT ReservationId FROM reservations WHERE UserId = ?)
              AND FeeStatus <> 'Waived'
              AND TotalFee > PaidAmount
        ");
        if (!$stmt) return 0.00;
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return max(0, (float)($row['Outstanding'] ?? 0));
    }
}
if (!function_exists('labnexaCreatePaymentReference')) {
    function labnexaCreatePaymentReference(int $paymentId, ?string $paidAt = null): string {
        $date = $paidAt ? date('Ymd', strtotime($paidAt)) : date('Ymd');
        return 'LAB-PAY-' . $date . '-' . str_pad((string)$paymentId, 6, '0', STR_PAD_LEFT);
    }
}
