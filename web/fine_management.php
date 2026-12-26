
<?php
/**
 * LabNexa - User Fine Management
 * Displays fine summary, outstanding fines and payment history.
 * Includes independent search and filters for each tab.
 * Allows users to view and print individual payment receipts.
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
    die('Database connection failed. Please try again later.');
}

/* =========================================================
   FINE SUMMARY
========================================================= */

$summarySql = "
    SELECT
        COALESCE(SUM(
            CASE WHEN lf.FeeStatus <> 'Waived'
            THEN lf.TotalFee ELSE 0 END
        ), 0) AS TotalFines,

        COALESCE(SUM(
            CASE WHEN lf.FeeStatus <> 'Waived'
            THEN lf.PaidAmount ELSE 0 END
        ), 0) AS TotalPaid,

        COALESCE(SUM(
            CASE WHEN lf.FeeStatus <> 'Waived'
            THEN GREATEST(lf.TotalFee - lf.PaidAmount, 0)
            ELSE 0 END
        ), 0) AS Outstanding

    FROM late_fees lf
    INNER JOIN reservations r
        ON r.ReservationId = lf.ReservationId
    WHERE r.UserId = ?
";

$summaryStmt = $db->prepare($summarySql);

if (!$summaryStmt) {
    die('Unable to load fine information.');
}

$summaryStmt->bind_param('i', $userId);
$summaryStmt->execute();

$summary = $summaryStmt->get_result()->fetch_assoc() ?: [];

$summaryStmt->close();

$totalFines = (float) ($summary['TotalFines'] ?? 0);
$totalPaid = (float) ($summary['TotalPaid'] ?? 0);
$outstanding = (float) ($summary['Outstanding'] ?? 0);

/* =========================================================
   OUTSTANDING FINE RECORDS
========================================================= */

$outstandingSql = "
    SELECT
        lf.LateFeeId,
        lf.ReservationId,
        lf.OverdueDays,
        lf.DailyRate,
        lf.TotalFee,
        lf.PaidAmount,
        GREATEST(lf.TotalFee - lf.PaidAmount, 0) AS Balance,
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

    ORDER BY lf.CalculatedAt DESC, lf.LateFeeId DESC
";

$outstandingStmt = $db->prepare($outstandingSql);

if (!$outstandingStmt) {
    die('Unable to load outstanding fines.');
}

$outstandingStmt->bind_param('i', $userId);
$outstandingStmt->execute();

$outstandingRows = $outstandingStmt->get_result();

/* =========================================================
   PAYMENT HISTORY
========================================================= */

$paymentsSql = "
    SELECT
        fp.PaymentId,
        fp.PaymentReference,
        fp.ReservationId,
        fp.Amount,
        fp.PaymentMethod,
        fp.PaidAt,
        fp.Notes,
        fp.ReceivedBy,
        eq.EquipmentName

    FROM fine_payments fp
    INNER JOIN reservations r
        ON r.ReservationId = fp.ReservationId
    LEFT JOIN equipment eq
        ON eq.EquipmentId = r.EquipmentId

    WHERE fp.UserId = ?

    ORDER BY fp.PaidAt DESC, fp.PaymentId DESC
";

$paymentsStmt = $db->prepare($paymentsSql);

if (!$paymentsStmt) {
    die('Unable to load payment history.');
}

$paymentsStmt->bind_param('i', $userId);
$paymentsStmt->execute();

$paymentRows = $paymentsStmt->get_result();

$hasOutstandingFines = $outstandingRows->num_rows > 0;
$hasPayments = $paymentRows->num_rows > 0;

$outstandingCount = $outstandingRows->num_rows;
$paymentCount = $paymentRows->num_rows;

?>

<?php include __DIR__ . '/dashboard_header.php'; ?>
<?php include __DIR__ . '/dashboard_sidebar.php'; ?>

<style>
    .fine-page {
        padding: 5px;
        max-width: 1500px;
        margin: 0 auto;
        color: #24364b;
    }

    /* PAGE BANNER */

    .fine-hero {
        background: linear-gradient(120deg, #102b50 0%, #174b7d 100%);
        border-radius: 14px;
        padding: 27px 30px;
        margin: 0 0 25px;
        color: #fff;
        box-shadow: 0 5px 16px rgba(16, 43, 80, .13);
    }

    .fine-hero-content {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
    }

    .fine-hero-heading {
        display: flex;
        align-items: center;
        gap: 17px;
        min-width: 0;
    }

    .fine-hero-icon {
        width: 58px;
        height: 58px;
        min-width: 58px;
        flex: 0 0 58px;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, .16);
        border: 1px solid rgba(255, 255, 255, .30);
        border-radius: 14px;
        color: #fff !important;
    }

    .fine-hero-icon svg {
        display: block;
        width: 29px;
        height: 29px;
        flex: 0 0 29px;
        color: #fff;
        stroke: #fff;
    }

    .fine-hero-text {
        min-width: 0;
    }

    .fine-hero h2 {
        margin: 0 0 5px;
        color: #fff !important;
        font-size: 23px;
        font-weight: 700;
    }

    .fine-hero p {
        margin: 0;
        color: rgba(255, 255, 255, .82) !important;
        font-size: 13px;
    }

    .fine-hero-actions {
        display: flex;
        align-items: center;
        gap: 9px;
        flex-shrink: 0;
    }

    .fine-hero .banner-action-btn {
        min-height: 42px;
        padding: 10px 16px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        border: 1px solid rgba(255, 255, 255, .35);
        border-radius: 8px;
        color: #fff !important;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        transition: background .2s ease;
        white-space: nowrap;
    }

    .fine-hero .banner-action-btn:hover {
        color: #fff !important;
        background: rgba(255, 255, 255, .14);
    }

    .fine-hero .banner-back-btn {
        background: rgba(255, 255, 255, .08);
    }

    .fine-hero .banner-home-btn {
        background: rgba(255, 255, 255, .16);
    }

    /* FINE RATE NOTICE */

    .fine-rate-notice {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        padding: 17px 20px;
        margin-bottom: 22px;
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

    /* SUMMARY CARDS */

    .fine-summary-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 17px;
        margin-bottom: 24px;
    }

    .fine-summary-card {
        display: flex;
        align-items: center;
        gap: 15px;
        min-height: 116px;
        padding: 20px;
        border: 1px solid #e8edf3;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 3px 13px rgba(25, 48, 75, .055);
    }

    .fine-summary-icon {
        width: 49px;
        height: 49px;
        display: grid;
        place-items: center;
        flex: 0 0 49px;
        border-radius: 13px;
        font-size: 20px;
    }

    .fine-summary-label {
        margin-bottom: 5px;
        color: #738196;
        font-size: 13px;
        font-weight: 600;
    }

    .fine-summary-value {
        color: #183653;
        font-size: clamp(18px, 2vw, 23px);
        font-weight: 750;
        line-height: 1.25;
        overflow-wrap: anywhere;
    }

    .fine-summary-subtext {
        margin-top: 4px;
        color: #8995a5;
        font-size: 11px;
    }

    .fine-summary-card.total .fine-summary-icon {
        color: #2865a5;
        background: #eaf2fc;
    }

    .fine-summary-card.paid .fine-summary-icon {
        color: #238452;
        background: #e8f7ef;
    }

    .fine-summary-card.balance .fine-summary-icon {
        color: #c24e3e;
        background: #fff0ed;
    }

    .fine-summary-card.balance .fine-summary-value {
        color: <?= $outstanding > 0 ? "'#c24e3e'" : "'#238452'" ?>;
    }

    /* TAB DESIGN */

    .fine-tabs-wrapper {
        margin-bottom: 22px;
    }

    .fine-tabs {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 20px;
        padding: 0;
        border: none;
        background: transparent;
    }

    .fine-tab {
        position: relative;
        display: flex;
        align-items: center;
        gap: 15px;
        min-height: 82px;
        padding: 16px 20px;
        border: 1px solid #e3eaf2;
        border-radius: 12px;
        color: #52677d;
        text-align: left;
        cursor: pointer;
        transition: all .22s ease;
        box-shadow: 0 3px 12px rgba(25, 48, 75, .045);
    }

    .fine-tab.outstanding-tab {
        background: linear-gradient(120deg, #fff8f0, #fff1e6);
        border-color: #f1dfca;
    }

    .fine-tab.payment-tab {
        background: linear-gradient(120deg, #f0f7ff, #e9f2ff);
        border-color: #d7e5f5;
    }

    .fine-tab.outstanding-tab:hover {
        background: linear-gradient(120deg, #fff1e2, #ffe8d6);
        border-color: #eacba9;
        transform: translateY(-2px);
    }

    .fine-tab.payment-tab:hover {
        background: linear-gradient(120deg, #e5f1ff, #dceaff);
        border-color: #bcd3ed;
        transform: translateY(-2px);
    }

    .fine-tab.active.outstanding-tab {
        border-color: #e8bd91;
        box-shadow: 0 4px 14px rgba(190, 125, 58, .12);
    }

    .fine-tab.active.payment-tab {
        border-color: #a9c9e8;
        box-shadow: 0 4px 14px rgba(39, 105, 165, .12);
    }

    .fine-tab.active::after {
        content: "";
        position: absolute;
        left: 20px;
        right: 20px;
        bottom: 0;
        height: 3px;
        border-radius: 5px 5px 0 0;
    }

    .fine-tab.active.outstanding-tab::after {
        background: #d58a3d;
    }

    .fine-tab.active.payment-tab::after {
        background: #2878bd;
    }

    .fine-tab-icon {
        width: 45px;
        height: 45px;
        min-width: 45px;
        display: grid;
        place-items: center;
        border-radius: 11px;
        font-size: 18px;
    }

    .outstanding-tab .fine-tab-icon {
        color: #b8732e;
        background: #ffe5c9;
    }

    .payment-tab .fine-tab-icon {
        color: #2166a1;
        background: #dceafb;
    }

    .fine-tab-text {
        display: flex;
        flex-direction: column;
        gap: 4px;
        min-width: 0;
        flex: 1;
    }

    .fine-tab-title {
        color: #29445f;
        font-size: 14px;
        font-weight: 700;
    }

    .fine-tab-description {
        color: #8795a5;
        font-size: 11px;
        font-weight: 400;
    }

    .fine-tab-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 29px;
        height: 29px;
        padding: 0 8px;
        border-radius: 8px;
        font-size: 12px;
        font-weight: 700;
    }

    .outstanding-tab .fine-tab-count {
        color: #98601f;
        background: #ffe3c3;
    }

    .payment-tab .fine-tab-count {
        color: #205e94;
        background: #d8eafb;
    }

    .fine-tab-panel {
        display: none;
    }

    .fine-tab-panel.active {
        display: block;
        animation: fineTabFade .25s ease;
    }

    @keyframes fineTabFade {
        from {
            opacity: 0;
            transform: translateY(5px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    /* CONTENT SECTIONS */

    .fine-section {
        margin-bottom: 22px;
        overflow: hidden;
        border: 1px solid #e8edf3;
        border-radius: 14px;
        background: #fff;
        box-shadow: 0 3px 13px rgba(25, 48, 75, .055);
    }

    .fine-section-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 19px 22px;
        border-bottom: 1px solid #edf1f5;
    }

    .fine-section-heading {
        display: flex;
        align-items: center;
        gap: 11px;
        min-width: 0;
    }

    .fine-section-heading-icon {
        width: 37px;
        height: 37px;
        display: grid;
        place-items: center;
        flex: 0 0 37px;
        border-radius: 10px;
        color: #27649d;
        background: #edf4fb;
        font-size: 16px;
    }

    .fine-section-header h3 {
        margin: 0;
        color: #193b5b;
        font-size: 17px;
        font-weight: 700;
    }

    .fine-section-header p {
        margin: 3px 0 0;
        color: #8491a1;
        font-size: 12px;
    }

    .fine-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 28px;
        height: 25px;
        padding: 0 8px;
        border-radius: 20px;
        color: #526b83;
        background: #f0f3f7;
        font-size: 12px;
        font-weight: 700;
    }

    /* SEARCH AND FILTER TOOLBAR */

    .fine-filter-area {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        padding: 17px 20px;
        background: #fbfcfe;
        border-bottom: 1px solid #edf1f5;
    }

    .fine-search-box {
        position: relative;
        flex: 1 1 260px;
        min-width: 190px;
    }

    .fine-search-box i {
        position: absolute;
        left: 13px;
        top: 50%;
        transform: translateY(-50%);
        color: #8b9aab;
        font-size: 14px;
        pointer-events: none;
    }

    .fine-search-input {
        width: 100%;
        height: 42px;
        padding: 9px 13px 9px 38px;
        border: 1px solid #dfe6ee;
        border-radius: 8px;
        outline: none;
        color: #344b62;
        background: #fff;
        font-size: 13px;
        transition: border-color .2s, box-shadow .2s;
    }

    .fine-search-input:focus,
    .fine-filter-select:focus {
        border-color: #78a9d5;
        box-shadow: 0 0 0 3px rgba(40, 120, 189, .10);
    }

    .fine-search-input::placeholder {
        color: #9aa6b4;
    }

    .fine-filter-select {
        height: 42px;
        min-width: 165px;
        padding: 8px 32px 8px 12px;
        border: 1px solid #dfe6ee;
        border-radius: 8px;
        outline: none;
        color: #52677d;
        background-color: #fff;
        font-size: 13px;
        cursor: pointer;
    }

    .fine-clear-btn {
        height: 42px;
        padding: 8px 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        border: 1px solid #dfe6ee;
        border-radius: 8px;
        color: #60758a;
        background: #fff;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        transition: all .2s ease;
        white-space: nowrap;
    }

    .fine-clear-btn:hover {
        color: #245f95;
        border-color: #b8d2eb;
        background: #f0f7fd;
    }

    .fine-filter-result {
        width: 100%;
        margin-top: -3px;
        color: #8995a5;
        font-size: 11px;
    }

    .fine-filter-result strong {
        color: #526b83;
    }

    /* TABLES */

    .fine-table-wrap {
        width: 100%;
        overflow-x: auto;
    }

    .fine-table {
        width: 100%;
        min-width: 760px;
        margin: 0;
        border-collapse: separate;
        border-spacing: 0;
    }

    .fine-table thead th {
        padding: 12px 15px;
        border: 0;
        color: #64758a;
        background: #f7f9fc;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: .35px;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .fine-table tbody td {
        padding: 15px;
        border-top: 1px solid #edf1f5;
        color: #40536a;
        font-size: 13px;
        vertical-align: middle;
    }

    .fine-table tbody tr:hover {
        background: #fbfdff;
    }

    .fine-reservation {
        color: #245d91;
        font-weight: 700;
        white-space: nowrap;
    }

    .fine-equipment {
        min-width: 150px;
        color: #2b4057;
        font-weight: 600;
    }

    .fine-amount {
        font-weight: 700;
        white-space: nowrap;
    }

    .fine-amount.paid {
        color: #238452;
    }

    .fine-amount.balance {
        color: #c24e3e;
    }

    .fine-status {
        display: inline-flex;
        align-items: center;
        padding: 5px 9px;
        border-radius: 20px;
        color: #986719;
        background: #fff5dc;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }

    .fine-status.paid {
        color: #207447;
        background: #e8f7ef;
    }

    .fine-empty-state {
        padding: 34px 18px !important;
        text-align: center;
    }

    .fine-empty-icon {
        width: 48px;
        height: 48px;
        display: grid;
        place-items: center;
        margin: 0 auto 10px;
        border-radius: 50%;
        color: #258354;
        background: #eaf7ef;
        font-size: 20px;
    }

    .fine-empty-state strong {
        display: block;
        margin-bottom: 4px;
        color: #304b63;
        font-size: 14px;
    }

    .fine-empty-state span {
        color: #8995a5;
        font-size: 12px;
    }

    .fine-no-results {
        display: none;
        padding: 28px 15px !important;
        text-align: center;
        color: #8491a1 !important;
        font-size: 13px !important;
    }

    /* PAYMENT RECEIPT BUTTON */

    .fine-receipt-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 8px 12px;
        border: 1px solid #cfe0f1;
        border-radius: 7px;
        color: #245f95;
        background: #f0f7fd;
        font-size: 12px;
        font-weight: 600;
        text-decoration: none;
        white-space: nowrap;
        transition: all .2s ease;
    }

    .fine-receipt-btn:hover {
        color: #fff;
        border-color: #245f95;
        background: #245f95;
    }

    /* PAYMENT HELP */

    .fine-payment-help {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        margin: 0 20px 20px;
        padding: 14px 16px;
        border: 1px solid #dceaf6;
        border-radius: 10px;
        color: #526b83;
        background: #f5f9fd;
        font-size: 13px;
        line-height: 1.6;
    }

    .fine-payment-help i {
        margin-top: 2px;
        color: #2878bd;
        font-size: 17px;
    }

    .fine-payment-help strong {
        color: #244b70;
    }

    .fine-reference {
        color: #285d8d;
        font-size: 12px;
        font-weight: 700;
        overflow-wrap: anywhere;
    }

    .fine-date {
        color: #66778b;
        white-space: nowrap;
    }

    /* RESPONSIVE */

    @media (max-width: 991px) {
        .fine-summary-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .fine-summary-card.balance {
            grid-column: 1 / -1;
        }
    }

    @media (max-width: 767px) {
        .fine-page {
            padding: 15px;
        }

        .fine-hero {
            padding: 23px 21px;
        }

        .fine-hero-content {
            align-items: flex-start;
            flex-direction: column;
        }

        .fine-hero-heading {
            align-items: flex-start;
        }

        .fine-hero-icon {
            width: 48px;
            height: 48px;
            min-width: 48px;
            flex-basis: 48px;
        }

        .fine-hero h2 {
            font-size: 20px;
        }

        .fine-hero-actions {
            width: 100%;
        }

        .fine-hero .banner-action-btn {
            flex: 1;
        }

        .fine-summary-grid {
            grid-template-columns: 1fr;
            gap: 11px;
        }

        .fine-summary-card.balance {
            grid-column: auto;
        }

        .fine-summary-card {
            min-height: 94px;
            padding: 16px;
        }

        .fine-section-header {
            padding: 16px;
        }

        .fine-section-header h3 {
            font-size: 15px;
        }

        .fine-payment-help {
            margin: 0 14px 14px;
            padding: 12px;
        }

        .fine-tabs {
            gap: 9px;
        }

        .fine-tab {
            min-height: 75px;
            padding: 12px;
            gap: 9px;
        }

        .fine-tab-icon {
            width: 38px;
            height: 38px;
            min-width: 38px;
            font-size: 16px;
        }

        .fine-tab-title {
            font-size: 12px;
        }

        .fine-tab-description {
            font-size: 10px;
        }

        .fine-filter-area {
            padding: 14px;
        }

        .fine-search-box {
            flex-basis: 100%;
        }

        .fine-filter-select {
            flex: 1;
            min-width: 0;
        }
    }

    @media (max-width: 480px) {
        .fine-tabs {
            grid-template-columns: 1fr;
            gap: 10px;
        }

        .fine-tab {
            min-height: 68px;
        }

        .fine-tab.active::after {
            left: 15px;
            right: 15px;
        }

        .fine-filter-area {
            gap: 9px;
        }

        .fine-filter-select {
            flex-basis: 100%;
        }

        .fine-clear-btn {
            width: 100%;
        }
    }
</style>

<div class="container-fluid fine-page">

    <!-- PAGE BANNER -->

    <section class="fine-hero">
        <div class="fine-hero-content">

            <div class="fine-hero-heading">

                <div class="fine-hero-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none"
                         xmlns="http://www.w3.org/2000/svg">

                        <path d="M7 3.75H14.5L19 8.25V19.5C19 20.3284 18.3284 21 17.5 21H7C6.17157 21 5.5 20.3284 5.5 19.5V5.25C5.5 4.42157 6.17157 3.75 7 3.75Z"
                              stroke="currentColor" stroke-width="1.7"
                              stroke-linecap="round" stroke-linejoin="round"/>

                        <path d="M14 4V9H19"
                              stroke="currentColor" stroke-width="1.7"
                              stroke-linecap="round" stroke-linejoin="round"/>

                        <path d="M8.5 13H15.5M8.5 16H15.5"
                              stroke="currentColor" stroke-width="1.7"
                              stroke-linecap="round"/>

                        <path d="M12 10.5V18.5M14 12H11.25C10.56 12 10 12.56 10 13.25C10 13.94 10.56 14.5 11.25 14.5H12.75C13.44 14.5 14 15.06 14 15.75C14 16.44 13.44 17 12.75 17H10"
                              stroke="currentColor" stroke-width="1.25"
                              stroke-linecap="round"/>
                    </svg>
                </div>

                <div class="fine-hero-text">
                    <h2>Fine Management</h2>
                    <p>Keep track of your overdue fines, outstanding balance and payment records.</p>
                </div>

            </div>

            <div class="fine-hero-actions">

                <button
                    type="button"
                    class="banner-action-btn banner-back-btn"
                    onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href='returns.php'; }">

                    <i class="bi bi-arrow-left" aria-hidden="true"></i>
                    Back
                </button>

                <a href="user_dashboard.php" class="banner-action-btn banner-home-btn">
                    <i class="bi bi-house-door-fill" aria-hidden="true"></i>
                    Home
                </a>

            </div>

        </div>
    </section>

    <!-- CURRENT FINE RATE -->

    <?php include __DIR__ . '/fine_rate_notice.php'; ?>

    <!-- FINE SUMMARY -->

    <section class="fine-summary-grid" aria-label="Fine summary">

        <div class="fine-summary-card total">

            <div class="fine-summary-icon">
                <i class="fas fa-file-invoice"></i>
            </div>

            <div>
                <div class="fine-summary-label">Total Fines</div>

                <div class="fine-summary-value">
                    <?= labnexaFineEscape(formatLabNexaLkr($totalFines)) ?>
                </div>

                <div class="fine-summary-subtext">
                    All fines recorded on your account
                </div>
            </div>

        </div>

        <div class="fine-summary-card paid">

            <div class="fine-summary-icon">
                <i class="fas fa-check-circle"></i>
            </div>

            <div>
                <div class="fine-summary-label">Total Paid</div>

                <div class="fine-summary-value">
                    <?= labnexaFineEscape(formatLabNexaLkr($totalPaid)) ?>
                </div>

                <div class="fine-summary-subtext">
                    Payments recorded by laboratory staff
                </div>
            </div>

        </div>

        <div class="fine-summary-card balance">

            <div class="fine-summary-icon">
                <i class="fas fa-wallet"></i>
            </div>

            <div>
                <div class="fine-summary-label">Outstanding Balance</div>

                <div class="fine-summary-value">
                    <?= labnexaFineEscape(formatLabNexaLkr($outstanding)) ?>
                </div>

                <div class="fine-summary-subtext">
                    <?= $outstanding > 0
                        ? 'Amount remaining to be paid'
                        : 'You have no outstanding fine balance' ?>
                </div>
            </div>

        </div>

    </section>

    <!-- FINE TABS -->

    <div class="fine-tabs-wrapper">

        <div class="fine-tabs" role="tablist" aria-label="Fine information">

            <button
                type="button"
                class="fine-tab outstanding-tab active"
                id="outstandingTab"
                role="tab"
                aria-selected="true"
                aria-controls="outstandingPanel"
                onclick="showFineTab('outstanding')">

                <span class="fine-tab-icon">
                    <i class="fas fa-hourglass-half"></i>
                </span>

                <span class="fine-tab-text">
                    <span class="fine-tab-title">Outstanding Fines</span>
                    <span class="fine-tab-description">Unpaid and partially paid fines</span>
                </span>

                <span class="fine-tab-count">
                    <?= $outstandingCount ?>
                </span>

            </button>

            <button
                type="button"
                class="fine-tab payment-tab"
                id="paymentTab"
                role="tab"
                aria-selected="false"
                aria-controls="paymentPanel"
                onclick="showFineTab('payments')">

                <span class="fine-tab-icon">
                    <i class="fas fa-history"></i>
                </span>

                <span class="fine-tab-text">
                    <span class="fine-tab-title">Payment History</span>
                    <span class="fine-tab-description">Previously recorded payments</span>
                </span>

                <span class="fine-tab-count">
                    <?= $paymentCount ?>
                </span>

            </button>

        </div>

        <!-- OUTSTANDING FINES TAB -->

        <div
            class="fine-tab-panel active"
            id="outstandingPanel"
            role="tabpanel"
            aria-labelledby="outstandingTab">

            <section class="fine-section">

                <div class="fine-section-header">

                    <div class="fine-section-heading">

                        <div class="fine-section-heading-icon">
                            <i class="fas fa-hourglass-half"></i>
                        </div>

                        <div>
                            <h3>Outstanding Fines</h3>
                            <p>Review any unpaid or partially paid fines.</p>
                        </div>

                    </div>

                    <span class="fine-count">
                        <?= $outstandingCount ?>
                    </span>

                </div>

                <!-- OUTSTANDING SEARCH AND FILTER -->

                <div class="fine-filter-area">

                    <div class="fine-search-box">
                        <i class="fas fa-search"></i>

                        <input
                            type="search"
                            id="outstandingSearch"
                            class="fine-search-input"
                            placeholder="Search reservation ID or equipment..."
                            autocomplete="off"
                            aria-label="Search outstanding fines">
                    </div>

                    <select
                        id="outstandingStatusFilter"
                        class="fine-filter-select"
                        aria-label="Filter outstanding fines by status">

                        <option value="all">All Fine Statuses</option>
                        <option value="unpaid">Unpaid</option>
                        <option value="partial">Partially Paid</option>

                    </select>

                    <button
                        type="button"
                        class="fine-clear-btn"
                        onclick="clearFineFilters('outstanding')">

                        <i class="fas fa-times"></i>
                        Clear
                    </button>

                    <div class="fine-filter-result" id="outstandingResult">
                        Showing <strong><?= $outstandingCount ?></strong>
                        outstanding fine record(s).
                    </div>

                </div>

                <!-- OUTSTANDING TABLE -->

                <div class="fine-table-wrap">

                    <table class="table fine-table" id="outstandingTable">

                        <thead>
                            <tr>
                                <th>Reservation</th>
                                <th>Equipment</th>
                                <th>Overdue Days</th>
                                <th>Total Fine</th>
                                <th>Paid</th>
                                <th>Remaining Balance</th>
                                <th>Status</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if ($hasOutstandingFines): ?>

                            <?php while ($fine = $outstandingRows->fetch_assoc()): ?>

                                <?php
                                    $feeStatus = (string) ($fine['FeeStatus'] ?? 'Unpaid');
                                    $statusClass = strtolower($feeStatus) === 'paid' ? 'paid' : '';
                                ?>

                                <tr
                                    class="outstanding-data-row"
                                    data-status="<?= labnexaFineEscape(strtolower($feeStatus)) ?>">

                                    <td>
                                        <span class="fine-reservation">
                                            #<?= (int) $fine['ReservationId'] ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="fine-equipment">
                                            <?= labnexaFineEscape($fine['EquipmentName'] ?? 'Equipment') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= (int) $fine['OverdueDays'] ?>
                                        day<?= (int) $fine['OverdueDays'] === 1 ? '' : 's' ?>
                                    </td>

                                    <td class="fine-amount">
                                        <?= labnexaFineEscape(formatLabNexaLkr($fine['TotalFee'])) ?>
                                    </td>

                                    <td class="fine-amount paid">
                                        <?= labnexaFineEscape(formatLabNexaLkr($fine['PaidAmount'])) ?>
                                    </td>

                                    <td class="fine-amount balance">
                                        <?= labnexaFineEscape(formatLabNexaLkr($fine['Balance'])) ?>
                                    </td>

                                    <td>
                                        <span class="fine-status <?= $statusClass ?>">
                                            <?= labnexaFineEscape($feeStatus) ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7" class="fine-empty-state">

                                    <div class="fine-empty-icon">
                                        <i class="fas fa-check"></i>
                                    </div>

                                    <strong>You are all clear!</strong>

                                    <span>
                                        You do not have any outstanding fines at the moment.
                                    </span>

                                </td>
                            </tr>

                        <?php endif; ?>

                            <tr class="fine-no-results" id="outstandingNoResults">
                                <td colspan="7">
                                    <i class="fas fa-search me-1"></i>
                                    No outstanding fines match your search or selected filter.
                                </td>
                            </tr>

                        </tbody>

                    </table>

                </div>

                <?php if ($outstanding > 0): ?>

                    <div class="fine-payment-help">

                        <i class="fas fa-info-circle"></i>

                        <div>
                            <strong>How to settle your fine</strong><br>

                            Fine payments are currently accepted and recorded by
                            laboratory administrators in cash.

                            Please contact the laboratory staff to settle your
                            outstanding balance.

                            Your payment record will appear in the Payment History
                            section after it has been recorded.
                        </div>

                    </div>

                <?php endif; ?>

            </section>

        </div>

        <!-- PAYMENT HISTORY TAB -->

        <div
            class="fine-tab-panel"
            id="paymentPanel"
            role="tabpanel"
            aria-labelledby="paymentTab">

            <section class="fine-section">

                <div class="fine-section-header">

                    <div class="fine-section-heading">

                        <div class="fine-section-heading-icon">
                            <i class="fas fa-history"></i>
                        </div>

                        <div>
                            <h3>Payment History</h3>
                            <p>View the fine payments recorded for your account.</p>
                        </div>

                    </div>

                    <span class="fine-count">
                        <?= $paymentCount ?>
                    </span>

                </div>

                <!-- PAYMENT SEARCH AND FILTER -->

                <div class="fine-filter-area">

                    <div class="fine-search-box">
                        <i class="fas fa-search"></i>

                        <input
                            type="search"
                            id="paymentSearch"
                            class="fine-search-input"
                            placeholder="Search receipt, reservation or equipment..."
                            autocomplete="off"
                            aria-label="Search payment history">
                    </div>

                    <select
                        id="paymentMethodFilter"
                        class="fine-filter-select"
                        aria-label="Filter payments by payment method">

                        <option value="all">All Payment Methods</option>
                        <option value="cash">Cash</option>
                        <option value="bank transfer">Bank Transfer</option>
                        <option value="card">Card</option>

                    </select>

                    <button
                        type="button"
                        class="fine-clear-btn"
                        onclick="clearFineFilters('payments')">

                        <i class="fas fa-times"></i>
                        Clear
                    </button>

                    <div class="fine-filter-result" id="paymentResult">
                        Showing <strong><?= $paymentCount ?></strong>
                        payment record(s).
                    </div>

                </div>

                <!-- PAYMENT TABLE -->

                <div class="fine-table-wrap">

                    <table class="table fine-table" id="paymentTable">

                        <thead>
                            <tr>
                                <th>Receipt Reference</th>
                                <th>Reservation</th>
                                <th>Equipment</th>
                                <th>Amount Paid</th>
                                <th>Payment Method</th>
                                <th>Payment Date</th>
                                <th>Receipt</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if ($hasPayments): ?>

                            <?php while ($payment = $paymentRows->fetch_assoc()): ?>

                                <tr class="payment-data-row">

                                    <td>
                                        <span class="fine-reference">
                                            <?= labnexaFineEscape($payment['PaymentReference'] ?? '—') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="fine-reservation">
                                            #<?= (int) $payment['ReservationId'] ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="fine-equipment">
                                            <?= labnexaFineEscape($payment['EquipmentName'] ?? 'Equipment') ?>
                                        </span>
                                    </td>

                                    <td class="fine-amount paid">
                                        <?= labnexaFineEscape(formatLabNexaLkr($payment['Amount'])) ?>
                                    </td>

                                    <td>
                                        <?= labnexaFineEscape($payment['PaymentMethod'] ?? '—') ?>
                                    </td>

                                    <td class="fine-date">

                                        <?php
                                            $paidAt = $payment['PaidAt'] ?? '';

                                            echo $paidAt !== ''
                                                ? labnexaFineEscape(date('d M Y, h:i A', strtotime($paidAt)))
                                                : '—';
                                        ?>

                                    </td>

                                    <!-- VIEW RECEIPT BUTTON -->

                                    <td>
                                        <a
                                            href="fine_payment_receipt.php?id=<?= (int) $payment['PaymentId'] ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="fine-receipt-btn"
                                            title="View and print this payment receipt">

                                            <i class="fas fa-file-invoice"></i>
                                            View Receipt

                                        </a>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7" class="fine-empty-state">

                                    <div class="fine-empty-icon"
                                         style="color:#3975aa;background:#edf4fb;">

                                        <i class="fas fa-receipt"></i>

                                    </div>

                                    <strong>No payment records yet</strong>

                                    <span>
                                        Your recorded fine payments will be listed here.
                                    </span>

                                </td>
                            </tr>

                        <?php endif; ?>

                            <tr class="fine-no-results" id="paymentNoResults">
                                <td colspan="7">
                                    <i class="fas fa-search me-1"></i>
                                    No payment records match your search or selected filter.
                                </td>
                            </tr>

                        </tbody>

                    </table>

                </div>

            </section>

        </div>

    </div>

</div>

<!-- TAB SWITCHING AND INDEPENDENT FILTERS -->

<script>

/* =====================================================
   TAB SWITCHING
===================================================== */

function showFineTab(tabName) {

    const outstandingTab = document.getElementById('outstandingTab');
    const paymentTab = document.getElementById('paymentTab');

    const outstandingPanel = document.getElementById('outstandingPanel');
    const paymentPanel = document.getElementById('paymentPanel');

    if (tabName === 'outstanding') {

        outstandingTab.classList.add('active');
        paymentTab.classList.remove('active');

        outstandingTab.setAttribute('aria-selected', 'true');
        paymentTab.setAttribute('aria-selected', 'false');

        outstandingPanel.classList.add('active');
        paymentPanel.classList.remove('active');

    } else {

        paymentTab.classList.add('active');
        outstandingTab.classList.remove('active');

        paymentTab.setAttribute('aria-selected', 'true');
        outstandingTab.setAttribute('aria-selected', 'false');

        paymentPanel.classList.add('active');
        outstandingPanel.classList.remove('active');
    }
}


/* =====================================================
   OUTSTANDING FINES SEARCH AND FILTER
===================================================== */

function filterOutstandingFines() {

    const searchInput = document.getElementById('outstandingSearch');
    const statusFilter = document.getElementById('outstandingStatusFilter');

    const searchText = searchInput.value.trim().toLowerCase();
    const selectedStatus = statusFilter.value.toLowerCase();

    const rows = document.querySelectorAll('.outstanding-data-row');

    const noResults = document.getElementById('outstandingNoResults');
    const resultText = document.getElementById('outstandingResult');

    let visibleCount = 0;

    rows.forEach(function(row) {

        const rowText = row.textContent.toLowerCase();
        const rowStatus = row.getAttribute('data-status').toLowerCase();

        const matchesSearch = rowText.includes(searchText);

        let matchesStatus = true;

        if (selectedStatus === 'unpaid') {

            matchesStatus = rowStatus.includes('unpaid') &&
                            !rowStatus.includes('partial');

        } else if (selectedStatus === 'partial') {

            matchesStatus = rowStatus.includes('partial');

        }

        const shouldShow = matchesSearch && matchesStatus;

        row.style.display = shouldShow ? '' : 'none';

        if (shouldShow) {
            visibleCount++;
        }
    });

    noResults.style.display =
        rows.length > 0 && visibleCount === 0 ? 'table-row' : 'none';

    resultText.innerHTML =
        'Showing <strong>' + visibleCount + '</strong> of <strong>' +
        rows.length + '</strong> outstanding fine record(s).';
}


/* =====================================================
   PAYMENT HISTORY SEARCH AND FILTER
===================================================== */

function filterPaymentHistory() {

    const searchInput = document.getElementById('paymentSearch');
    const methodFilter = document.getElementById('paymentMethodFilter');

    const searchText = searchInput.value.trim().toLowerCase();
    const selectedMethod = methodFilter.value.toLowerCase();

    const rows = document.querySelectorAll('.payment-data-row');

    const noResults = document.getElementById('paymentNoResults');
    const resultText = document.getElementById('paymentResult');

    let visibleCount = 0;

    rows.forEach(function(row) {

        const rowText = row.textContent.toLowerCase();

        const methodCell = row.cells[4];

        const paymentMethod = methodCell
            ? methodCell.textContent.trim().toLowerCase()
            : '';

        const matchesSearch = rowText.includes(searchText);

        const matchesMethod =
            selectedMethod === 'all' ||
            paymentMethod === selectedMethod;

        const shouldShow = matchesSearch && matchesMethod;

        row.style.display = shouldShow ? '' : 'none';

        if (shouldShow) {
            visibleCount++;
        }
    });

    noResults.style.display =
        rows.length > 0 && visibleCount === 0 ? 'table-row' : 'none';

    resultText.innerHTML =
        'Showing <strong>' + visibleCount + '</strong> of <strong>' +
        rows.length + '</strong> payment record(s).';
}


/* =====================================================
   CLEAR FILTERS
===================================================== */

function clearFineFilters(tabName) {

    if (tabName === 'outstanding') {

        document.getElementById('outstandingSearch').value = '';
        document.getElementById('outstandingStatusFilter').value = 'all';

        filterOutstandingFines();

    } else {

        document.getElementById('paymentSearch').value = '';
        document.getElementById('paymentMethodFilter').value = 'all';

        filterPaymentHistory();
    }
}


/* =====================================================
   EVENT LISTENERS
===================================================== */

document.addEventListener('DOMContentLoaded', function() {

    const outstandingSearch =
        document.getElementById('outstandingSearch');

    const outstandingStatusFilter =
        document.getElementById('outstandingStatusFilter');

    const paymentSearch =
        document.getElementById('paymentSearch');

    const paymentMethodFilter =
        document.getElementById('paymentMethodFilter');


    outstandingSearch.addEventListener('input', filterOutstandingFines);

    outstandingStatusFilter.addEventListener(
        'change',
        filterOutstandingFines
    );

    paymentSearch.addEventListener('input', filterPaymentHistory);

    paymentMethodFilter.addEventListener(
        'change',
        filterPaymentHistory
    );

});

</script>

<?php
$outstandingStmt->close();
$paymentsStmt->close();

include __DIR__ . '/dashboard_footer.php';
?>
