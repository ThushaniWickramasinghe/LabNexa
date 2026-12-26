
<?php
date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['USERID'])) {
    header('Location: login.php');
    exit();
}

require_once __DIR__ . '/../function.php';
require_once __DIR__ . '/../system/fine/fine_functions.php';

$db = dbConn();
$userId = (int)$_SESSION['USERID'];

/* =====================================================
   RETRIEVE OUTSTANDING FINES
===================================================== */

$sql = "
    SELECT
        lf.LateFeeId,
        lf.ReservationId,
        lf.OverdueDays,
        lf.DailyRate,
        lf.TotalFee,
        lf.PaidAmount,
        GREATEST(lf.TotalFee - lf.PaidAmount, 0) AS Outstanding,
        lf.FeeStatus,
        lf.CalculatedAt,
        eq.EquipmentName
    FROM late_fees lf
    INNER JOIN reservations r
        ON r.ReservationId = lf.ReservationId
    LEFT JOIN equipment eq
        ON eq.EquipmentId = r.EquipmentId
    WHERE r.UserId = ?
      AND lf.FeeStatus <> 'Waived'
      AND lf.TotalFee > lf.PaidAmount
    ORDER BY lf.CalculatedAt DESC
";

$stmt = $db->prepare($sql);

if (!$stmt) {
    die('Unable to retrieve outstanding fines. Please try again.');
}

$stmt->bind_param('i', $userId);

if (!$stmt->execute()) {
    die('Unable to retrieve outstanding fines. Please try again.');
}

$rows = $stmt->get_result();

/* =====================================================
   CALCULATE TOTAL OUTSTANDING AMOUNT
===================================================== */

$total = 0;

$sumSql = "
    SELECT
        COALESCE(
            SUM(GREATEST(lf.TotalFee - lf.PaidAmount, 0)),
            0
        ) AS total
    FROM late_fees lf
    INNER JOIN reservations r
        ON r.ReservationId = lf.ReservationId
    WHERE r.UserId = ?
      AND lf.FeeStatus <> 'Waived'
      AND lf.TotalFee > lf.PaidAmount
";

$sumStmt = $db->prepare($sumSql);

if ($sumStmt) {
    $sumStmt->bind_param('i', $userId);
    $sumStmt->execute();

    $sumResult = $sumStmt->get_result();
    $sumRow = $sumResult->fetch_assoc();

    $total = (float)($sumRow['total'] ?? 0);

    $sumStmt->close();
}

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>

/* =========================================================
   PAGE LAYOUT
========================================================= */

.fine-page {
    padding: 5px 2px 25px;
    background: #f4f7fb;
    min-height: 100vh;
}

/* =========================================================
   PAGE BANNER
========================================================= */

.fine-banner {
    background: linear-gradient(120deg, #102b50 0%, #174b7d 100%);
    color: #ffffff;
    border-radius: 14px;
    padding: 27px 30px;
    margin-bottom: 22px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    box-shadow: 0 5px 16px rgba(16, 43, 80, .13);
}

.fine-banner-content {
    width: 100%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
}

.fine-banner-title-area {
    display: flex;
    align-items: center;
    gap: 17px;
    min-width: 0;
}

.fine-banner-icon {
    width: 58px;
    height: 58px;
    min-width: 58px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(255, 255, 255, .16);
    border: 1px solid rgba(255, 255, 255, .30);
    border-radius: 14px;
    color: #ffffff;
    font-size: 25px;
}

.fine-banner-text {
    min-width: 0;
}

.fine-banner-text h2 {
    color: #ffffff;
    font-size: 25px;
    font-weight: 700;
    letter-spacing: -.3px;
    margin: 0 0 6px;
}

.fine-banner-text p {
    color: #d6e5f4;
    font-size: 13px;
    margin: 0;
    line-height: 1.6;
}

/* =========================================================
   BANNER ACTION BUTTONS
========================================================= */

.fine-banner-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.fine-banner-action-btn {
    min-height: 42px;
    padding: 10px 16px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none !important;
    transition: all .2s ease;
    white-space: nowrap;
}

.fine-back-btn {
    color: #ffffff !important;
    border: 1px solid rgba(255, 255, 255, .45);
    background: rgba(255, 255, 255, .08);
}

.fine-back-btn:hover {
    color: #102b50 !important;
    background: #ffffff;
    border-color: #ffffff;
    transform: translateY(-2px);
}

.fine-home-btn {
    color: #ffffff !important;
    background: rgba(255, 255, 255, .16);
    border: 1px solid rgba(255, 255, 255, .35);
}

.fine-home-btn:hover {
    color: #ffffff !important;
    background: rgba(255, 255, 255, .14);
    border-color: rgba(255, 255, 255, .35);
}

/* =========================================================
   FINE POLICY NOTICE
========================================================= */

.fine-notice-wrapper {
    margin-bottom: 22px;
}

.fine-rate-notice {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 17px 20px;
    margin-bottom: 0;
    border: 1px solid #cfe2f5;
    border-left: 4px solid #2878bd;
    border-radius: 12px;
    background: #f3f8fd;
    color: #294b6d;
}

.fine-rate-notice > .d-flex {
    align-items: flex-start;
    gap: 13px !important;
    width: 100%;
}

.fine-rate-notice > .d-flex > i {
    margin-top: 3px;
    color: #2878bd;
    font-size: 21px;
    flex-shrink: 0;
}

.fine-rate-notice h6 {
    margin: 0 0 5px;
    color: #173f65;
    font-size: 15px;
    font-weight: 700;
}

.fine-rate-notice p {
    margin: 0 0 5px;
    color: #526b83;
    font-size: 13px;
    line-height: 1.55;
}

.fine-rate-notice p:last-child {
    color: #173f65;
    font-size: 14px;
}

/* =========================================================
   OUTSTANDING FINE CARD
========================================================= */

.fine-card {
    background: #ffffff;
    border: 1px solid #e8eef4;
    border-radius: 13px;
    padding: 22px;
    box-shadow: 0 3px 15px rgba(16, 42, 67, .05);
}

.fine-card-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
}

.fine-card-heading h5 {
    color: #102a43;
    font-size: 17px;
    font-weight: 700;
    margin: 0;
}

.fine-total-outstanding {
    color: #c0392b;
    font-size: 15px;
    font-weight: 700;
    background: #fdecec;
    padding: 9px 14px;
    border-radius: 8px;
}

/* =========================================================
   FINE TABLE
========================================================= */

.fine-table {
    margin-bottom: 0;
    min-width: 950px;
}

.fine-table thead th {
    background: #f3f6fa;
    color: #425970;
    font-size: 12px;
    font-weight: 700;
    padding: 14px 13px;
    border-bottom: 1px solid #e2eaf2;
    white-space: nowrap;
}

.fine-table tbody td {
    color: #536b82;
    font-size: 13px;
    padding: 14px 13px;
    border-color: #edf1f5;
    vertical-align: middle;
}

.fine-table tbody tr:hover {
    background: #f8fbfe;
}

.fine-reservation-id {
    color: #174b7d !important;
    font-weight: 700;
    white-space: nowrap;
}

.fine-amount {
    font-weight: 600;
    white-space: nowrap;
}

.fine-paid {
    color: #16834a !important;
}

.fine-outstanding {
    color: #c0392b !important;
    font-weight: 700 !important;
    white-space: nowrap;
}

.fine-days {
    color: #34495e;
    font-weight: 600;
    text-align: center;
}

.fine-date {
    white-space: nowrap;
    font-size: 12px !important;
}

/* =========================================================
   FINE STATUS BADGES
========================================================= */

.fine-status-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.fine-status-unpaid {
    background: #fdecec;
    color: #c0392b;
}

.fine-status-partial {
    background: #fff2df;
    color: #b87512;
}

.fine-status-default {
    background: #edf0f3;
    color: #596b7c;
}

/* =========================================================
   PAYMENT INFORMATION
========================================================= */

.fine-payment-info {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    background: #f3f8fd;
    border: 1px solid #cfe2f5;
    border-radius: 10px;
    padding: 15px 17px;
    margin-top: 20px;
}

.fine-payment-info > i {
    color: #2878bd;
    font-size: 19px;
    margin-top: 2px;
    flex-shrink: 0;
}

.fine-payment-info p {
    color: #526b83;
    font-size: 13px;
    line-height: 1.6;
    margin: 0;
}

.fine-payment-info strong {
    color: #173f65;
}

/* =========================================================
   EMPTY STATE
========================================================= */

.empty-fines {
    text-align: center;
    padding: 45px 20px !important;
}

.empty-fines i {
    display: block;
    font-size: 45px;
    color: #16834a;
    margin-bottom: 13px;
}

.empty-fines strong {
    display: block;
    color: #34495e;
    font-size: 15px;
    margin-bottom: 7px;
}

.empty-fines span {
    color: #71869d;
    font-size: 13px;
}

/* =========================================================
   RESPONSIVE DESIGN
========================================================= */

@media (max-width: 768px) {

    .fine-page {
        padding: 15px 16px 25px;
    }

    .fine-banner {
        padding: 23px 21px;
    }

    .fine-banner-content {
        align-items: flex-start;
        flex-direction: column;
    }

    .fine-banner-title-area {
        align-items: flex-start;
    }

    .fine-banner-text h2 {
        font-size: 21px;
    }

    .fine-banner-text p {
        font-size: 12px;
    }

    .fine-banner-icon {
        width: 48px;
        height: 48px;
        min-width: 48px;
        font-size: 22px;
    }

    .fine-banner-actions {
        width: 100%;
    }

    .fine-banner-action-btn {
        flex: 1;
    }

    .fine-card {
        padding: 17px;
    }
}

@media (max-width: 576px) {

    .fine-rate-notice {
        padding: 15px;
        gap: 10px;
    }

    .fine-rate-notice > .d-flex {
        gap: 10px !important;
    }

    .fine-card-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media (max-width: 420px) {

    .fine-banner-title-area {
        gap: 12px;
    }

    .fine-banner-text h2 {
        font-size: 18px;
    }

    .fine-banner-icon {
        width: 46px;
        height: 46px;
        min-width: 46px;
        font-size: 21px;
    }

    .fine-banner-action-btn {
        padding: 9px 10px;
        font-size: 12px;
    }
}

</style>

<div class="container-fluid fine-page">

    <!-- PAGE BANNER -->

    <div class="fine-banner">

        <div class="fine-banner-content">

            <div class="fine-banner-title-area">

                <div class="fine-banner-icon">
                    <i class="bi bi-cash-coin"></i>
                </div>

                <div class="fine-banner-text">

                    <h2>Outstanding Fines</h2>

                    <p>
                        Review your unpaid and partially paid
                        overdue equipment fines.
                    </p>

                </div>

            </div>

            <div class="fine-banner-actions">

                <a
                    href="returns.php"
                    class="fine-banner-action-btn fine-back-btn"
                >
                    <i class="bi bi-arrow-left"></i>
                    Back
                </a>

                <a
                    href="user_dashboard.php"
                    class="fine-banner-action-btn fine-home-btn"
                >
                    <i class="bi bi-house-door-fill"></i>
                    Home
                </a>

            </div>

        </div>

    </div>

    <!-- FINE RATE NOTICE -->

    <div class="fine-notice-wrapper">

        <?php include __DIR__ . '/fine_rate_notice.php'; ?>

    </div>

    <!-- OUTSTANDING FINE DETAILS -->

    <div class="fine-card">

        <div class="fine-card-heading">

            <h5>
                <i class="bi bi-receipt me-2"
                   style="color:#1769aa;"></i>
                Outstanding Fine Details
            </h5>

            <div class="fine-total-outstanding">

                <i class="bi bi-exclamation-circle-fill me-1"></i>

                Outstanding Total:
                <?= formatLabNexaLkr($total); ?>

            </div>

        </div>

        <div class="table-responsive">

            <table class="table fine-table table-hover align-middle">

                <thead>

                    <tr>
                        <th>Reservation</th>
                        <th>Equipment</th>
                        <th>Overdue Days</th>
                        <th>Fine Total</th>
                        <th>Paid</th>
                        <th>Outstanding</th>
                        <th>Status</th>
                        <th>Last Calculated</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if ($rows->num_rows > 0): ?>

                        <?php while ($r = $rows->fetch_assoc()): ?>

                            <?php
                                $feeStatus = trim(
                                    (string)($r['FeeStatus'] ?? '')
                                );

                                $statusClass = 'fine-status-default';

                                if (strtolower($feeStatus) === 'unpaid') {
                                    $statusClass = 'fine-status-unpaid';
                                } elseif (
                                    in_array(
                                        strtolower($feeStatus),
                                        ['partial', 'partially paid'],
                                        true
                                    )
                                ) {
                                    $statusClass = 'fine-status-partial';
                                }
                            ?>

                            <tr>

                                <td class="fine-reservation-id">
                                    #<?= (int)$r['ReservationId']; ?>
                                </td>

                                <td>
                                    <?= labnexaFineEscape(
                                        $r['EquipmentName'] ?? '—'
                                    ); ?>
                                </td>

                                <td class="fine-days">
                                    <?= (int)$r['OverdueDays']; ?>
                                </td>

                                <td class="fine-amount">
                                    <?= formatLabNexaLkr($r['TotalFee']); ?>
                                </td>

                                <td class="fine-amount fine-paid">
                                    <?= formatLabNexaLkr($r['PaidAmount']); ?>
                                </td>

                                <td class="fine-outstanding">
                                    <?= formatLabNexaLkr($r['Outstanding']); ?>
                                </td>

                                <td>

                                    <span class="fine-status-badge <?= $statusClass; ?>">
                                        <?= labnexaFineEscape($feeStatus); ?>
                                    </span>

                                </td>

                                <td class="fine-date">
                                    <?= labnexaFineEscape(
                                        $r['CalculatedAt']
                                    ); ?>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="8" class="empty-fines">

                                <i class="bi bi-check-circle-fill"></i>

                                <strong>No Outstanding Fines</strong>

                                <span>
                                    You do not have any outstanding fines.
                                    Your account has no unpaid overdue fine balance.
                                </span>

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <!-- PAYMENT INFORMATION -->

        <div class="fine-payment-info">

            <i class="bi bi-info-circle-fill"></i>

            <p>
                <strong>Payment Information:</strong>
                Fine payments are currently recorded by laboratory
                administrators in cash. Please contact the laboratory
                staff to settle an outstanding balance.
            </p>

        </div>

    </div>

</div>

<?php
/*
 * Do not close $stmt here.
 * It may already have been closed by another included file.
 * PHP automatically releases the statement at the end of the request.
 */

include 'dashboard_footer.php';
?>
