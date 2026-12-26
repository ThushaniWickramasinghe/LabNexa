
<?php
/**
 * LabNexa - Fine Payment Summary
 * Displays the logged-in user's fine payment history.
 */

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
$userId = (int) $_SESSION['USERID'];

if (!$db || !($db instanceof mysqli) || $db->connect_error) {
    die('Unable to connect to the database. Please try again later.');
}

/* =====================================================
   RETRIEVE PAYMENT HISTORY
===================================================== */

$sql = "
    SELECT
        fp.PaymentId,
        fp.PaymentReference,
        fp.ReservationId,
        fp.Amount,
        fp.PaymentMethod,
        fp.PaidAt,
        fp.Notes,
        eq.EquipmentName
    FROM fine_payments fp
    INNER JOIN reservations r
        ON r.ReservationId = fp.ReservationId
    LEFT JOIN equipment eq
        ON eq.EquipmentId = r.EquipmentId
    WHERE fp.UserId = ?
    ORDER BY fp.PaidAt DESC, fp.PaymentId DESC
";

$paymentStmt = $db->prepare($sql);

if (!$paymentStmt) {
    die('Unable to retrieve payment history. Please try again.');
}

$paymentStmt->bind_param('i', $userId);

if (!$paymentStmt->execute()) {
    $paymentStmt->close();
    die('Unable to retrieve payment history. Please try again.');
}

$rows = $paymentStmt->get_result();

/*
 * Close the statement immediately after obtaining the result.
 * This prevents included files from accidentally overwriting
 * or closing the payment statement variable.
 */
$paymentStmt->close();

/* =====================================================
   CALCULATE TOTAL PAYMENTS
===================================================== */

$total = 0;

$sumStmt = $db->prepare("
    SELECT COALESCE(SUM(Amount), 0) AS total
    FROM fine_payments
    WHERE UserId = ?
");

if ($sumStmt) {

    $sumStmt->bind_param('i', $userId);
    $sumStmt->execute();

    $sumResult = $sumStmt->get_result();
    $sumRow = $sumResult->fetch_assoc();

    $total = (float) ($sumRow['total'] ?? 0);

    $sumStmt->close();
}

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>

/* =====================================================
   PAGE LAYOUT
===================================================== */

.fine-page {
    padding: 5px 2px 25px;
    background: #f4f7fb;
    min-height: 100vh;
}

/* =====================================================
   PAGE BANNER
===================================================== */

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

/* =====================================================
   BANNER BUTTONS
===================================================== */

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

/* =====================================================
   FINE POLICY NOTICE
===================================================== */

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

/* =====================================================
   PAYMENT CARD
===================================================== */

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

.fine-total-paid {
    color: #16834a;
    font-size: 15px;
    font-weight: 700;
    background: #e7f7ef;
    padding: 9px 14px;
    border-radius: 8px;
}

/* =====================================================
   PAYMENT TABLE
===================================================== */

.fine-table {
    margin-bottom: 0;
    min-width: 850px;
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

.payment-reference {
    color: #174b7d !important;
    font-weight: 700;
    white-space: nowrap;
}

.payment-amount {
    color: #16834a !important;
    font-weight: 700;
    white-space: nowrap;
}

.payment-method {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    background: #eaf2f9;
    color: #1769aa;
    font-size: 11px;
    font-weight: 700;
}

.payment-date {
    white-space: nowrap;
}

/* =====================================================
   VIEW RECEIPT BUTTON
===================================================== */

.view-receipt-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 8px 12px;
    border-radius: 7px;
    background: #edf5fc;
    border: 1px solid #d3e5f5;
    color: #174b7d;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    transition: all .2s ease;
}

.view-receipt-btn:hover {
    background: #174b7d;
    border-color: #174b7d;
    color: #ffffff;
}

/* =====================================================
   EMPTY STATE
===================================================== */

.empty-payment-history {
    text-align: center;
    padding: 45px 20px !important;
}

.empty-payment-history i {
    display: block;
    font-size: 43px;
    color: #a9bbcb;
    margin-bottom: 13px;
}

.empty-payment-history strong {
    display: block;
    color: #34495e;
    font-size: 15px;
    margin-bottom: 7px;
}

.empty-payment-history span {
    color: #71869d;
    font-size: 13px;
}

/* =====================================================
   RESPONSIVE DESIGN
===================================================== */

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

    <div class="fine-banner">

        <div class="fine-banner-content">

            <div class="fine-banner-title-area">

                <div class="fine-banner-icon">
                    <i class="bi bi-receipt"></i>
                </div>

                <div class="fine-banner-text">

                    <h2>Fine Payment History</h2>

                    <p>
                        View your recorded fine payments and payment receipts.
                    </p>

                </div>

            </div>

            <div class="fine-banner-actions">

                <a href="returns.php"
                   class="fine-banner-action-btn fine-back-btn">
                    <i class="bi bi-arrow-left"></i>
                    Back
                </a>

                <a href="user_dashboard.php"
                   class="fine-banner-action-btn fine-home-btn">
                    <i class="bi bi-house-door-fill"></i>
                    Home
                </a>

            </div>

        </div>

    </div>

    <div class="fine-notice-wrapper">
        <?php include __DIR__ . '/fine_rate_notice.php'; ?>
    </div>

    <div class="fine-card">

        <div class="fine-card-heading">

            <h5>
                <i class="bi bi-clock-history me-2"
                   style="color:#1769aa;"></i>
                Your Payments
            </h5>

            <div class="fine-total-paid">

                <i class="bi bi-check-circle-fill me-1"></i>

                Total Paid:
                <?= formatLabNexaLkr($total); ?>

            </div>

        </div>

        <div class="table-responsive">

            <table class="table fine-table table-hover align-middle">

                <thead>
                    <tr>
                        <th>Receipt Reference</th>
                        <th>Reservation</th>
                        <th>Equipment</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Paid Date</th>
                        <th>Receipt</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($rows->num_rows > 0): ?>

                        <?php while ($r = $rows->fetch_assoc()): ?>

                            <tr>

                                <td class="payment-reference">
                                    <?= labnexaFineEscape(
                                        $r['PaymentReference'] ?? ''
                                    ); ?>
                                </td>

                                <td>
                                    #<?= (int)$r['ReservationId']; ?>
                                </td>

                                <td>
                                    <?= labnexaFineEscape(
                                        $r['EquipmentName'] ?? '—'
                                    ); ?>
                                </td>

                                <td class="payment-amount">
                                    <?= formatLabNexaLkr($r['Amount']); ?>
                                </td>

                                <td>
                                    <span class="payment-method">
                                        <?= labnexaFineEscape(
                                            $r['PaymentMethod'] ?? '—'
                                        ); ?>
                                    </span>
                                </td>

                                <td class="payment-date">
                                    <?= labnexaFineEscape(
                                        $r['PaidAt'] ?? '—'
                                    ); ?>
                                </td>

                                <td>
                                    <a
                                        href="fine_payment_receipt.php?id=<?= (int)$r['PaymentId']; ?>"
                                        class="view-receipt-btn"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        <i class="bi bi-receipt"></i>
                                        View Receipt
                                    </a>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="empty-payment-history">

                                <i class="bi bi-receipt"></i>

                                <strong>No Payment Records Found</strong>

                                <span>
                                    No fine payments have been recorded for your account.
                                </span>

                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<?php
$db->close();

include 'dashboard_footer.php';
?>
