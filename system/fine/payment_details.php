<?php
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/fine_functions.php';

$db = dbConn();
$pageTitle = 'Fine Payment History';
$activePage = 'fine-management';

$search = trim((string)($_GET['q'] ?? ''));

$sql = "SELECT fp.PaymentId,fp.PaymentReference,fp.ReservationId,fp.Amount,fp.PaymentMethod,fp.PaidAt,fp.Notes,
u.UserName,u.FirstName,u.LastName,eq.EquipmentName
FROM fine_payments fp
LEFT JOIN users u ON u.UserId=fp.UserId
LEFT JOIN reservations r ON r.ReservationId=fp.ReservationId
LEFT JOIN equipment eq ON eq.EquipmentId=r.EquipmentId
WHERE (?='' OR fp.PaymentReference LIKE CONCAT('%',?,'%') OR CAST(fp.ReservationId AS CHAR) LIKE CONCAT('%',?,'%') OR u.UserName LIKE CONCAT('%',?,'%') OR u.FirstName LIKE CONCAT('%',?,'%') OR u.LastName LIKE CONCAT('%',?,'%'))
ORDER BY fp.PaidAt DESC,fp.PaymentId DESC";

$stmt = $db->prepare($sql);
$stmt->bind_param('ssssss', $search, $search, $search, $search, $search, $search);
$stmt->execute();
$rows = $stmt->get_result();

ob_start();
?>

<style>
    .fine-payment-page {
        padding: 25px;
        color: #294766;
    }

    /* PAGE HEADER */
    .fine-payment-title {
        color: #102a43;
        font-size: 23px;
        font-weight: 700;
        margin-bottom: 5px;
    }

    .fine-payment-subtitle {
        color: #71869d;
        font-size: 12px;
        margin-bottom: 0;
    }

    /* BACK BUTTON */
    .fine-payment-back-btn {
        background: #245f87;
        color: #fff;
        border: 1px solid #245f87;
        border-radius: 7px;
        padding: 9px 17px;
        font-size: 12px;
        font-weight: 600;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        transition: 0.2s ease;
    }

    .fine-payment-back-btn:hover {
        background: #194b6e;
        border-color: #194b6e;
        color: #fff;
    }

    /* SEARCH */
    .fine-payment-search {
        margin-bottom: 20px;
    }

    .fine-payment-search .form-control {
        height: 40px;
        border: 1px solid #dce5ee;
        border-radius: 7px 0 0 7px;
        color: #294766;
        font-size: 12px;
        box-shadow: none;
    }

    .fine-payment-search .form-control:focus {
        border-color: #245f87;
        box-shadow: 0 0 0 3px rgba(36, 95, 135, 0.10);
    }

    .fine-payment-search .form-control::placeholder {
        color: #9aaabd;
    }

    .fine-payment-search .btn {
        height: 40px;
        background: #245f87;
        border: 1px solid #245f87;
        border-radius: 0 7px 7px 0;
        padding: 0 20px;
        color: #fff;
        font-size: 12px;
        font-weight: 600;
    }

    .fine-payment-search .btn:hover {
        background: #194b6e;
        border-color: #194b6e;
    }

    /* TABLE CARD */
    .fine-payment-card {
        background: #fff;
        border: 1px solid #e9eff5;
        border-radius: 12px;
        box-shadow: 0 3px 12px rgba(16, 42, 67, 0.04);
        overflow: hidden;
    }

    .fine-payment-card-header {
        background: #fff;
        border-bottom: 1px solid #edf1f5;
        padding: 17px 22px;
    }

    .fine-payment-card-title {
        color: #102a43;
        font-size: 15px;
        font-weight: 700;
        margin: 0;
    }

    .fine-payment-card-description {
        color: #71869d;
        font-size: 11px;
        margin: 5px 0 0;
    }

    /* TABLE */
    .fine-payment-page .table {
        margin-bottom: 0;
        color: #294766;
        white-space: nowrap;
    }

    .fine-payment-page .table thead th {
        background: #f5f8fc;
        color: #71869d;
        font-size: 11px;
        font-weight: 700;
        padding: 13px 12px;
        border-bottom: 1px solid #e9eff5;
        vertical-align: middle;
    }

    .fine-payment-page .table tbody td {
        color: #294766;
        font-size: 12px;
        padding: 13px 12px;
        vertical-align: middle;
        border-bottom: 1px solid #edf1f5;
    }

    .fine-payment-page .table tbody tr:last-child td {
        border-bottom: none;
    }

    .fine-payment-page .table tbody tr:hover {
        background: #f8fbfe;
    }

    /* PAYMENT REFERENCE */
    .payment-reference {
        color: #245f87;
        font-weight: 700;
    }

    /* RESERVATION ID */
    .payment-reservation {
        color: #294766;
        font-weight: 600;
    }

    /* AMOUNT */
    .payment-amount {
        color: #245f87;
        font-weight: 700;
    }

    /* USER */
    .payment-user {
        color: #294766;
        font-weight: 600;
    }

    /* METHOD */
    .payment-method {
        display: inline-block;
        background: #eaf3fa;
        color: #245f87;
        border-radius: 5px;
        padding: 5px 9px;
        font-size: 10px;
        font-weight: 600;
    }

    /* DATE */
    .payment-date {
        color: #71869d;
    }

    /* NOTES */
    .payment-notes {
        color: #71869d;
        max-width: 180px;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* RECEIPT BUTTON */
    .payment-print-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #fff;
        color: #245f87;
        border: 1px solid #245f87;
        border-radius: 6px;
        padding: 6px 11px;
        font-size: 11px;
        font-weight: 600;
        text-decoration: none;
        transition: 0.2s ease;
    }

    .payment-print-btn:hover {
        background: #245f87;
        color: #fff;
    }

    /* EMPTY STATE */
    .payment-empty-state {
        padding: 35px 15px !important;
        color: #71869d !important;
        text-align: center;
        white-space: normal;
    }

    .payment-empty-state i {
        display: block;
        font-size: 25px;
        color: #aab8c6;
        margin-bottom: 10px;
    }

    /* RESPONSIVE */
    @media (max-width: 768px) {
        .fine-payment-page {
            padding: 15px;
        }

        .fine-payment-title {
            font-size: 20px;
        }

        .fine-payment-back-btn {
            padding: 8px 13px;
        }

        .fine-payment-card-header {
            padding: 15px 17px;
        }
    }
</style>

<div class="container-fluid fine-payment-page">

    <!-- PAGE HEADER -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h3 class="fine-payment-title">Fine Payment History</h3>
            <p class="fine-payment-subtitle">
                All recorded fine payments and receipt references.
            </p>
        </div>

        <a href="manage.php" class="fine-payment-back-btn">
            <i class="fas fa-chevron-left me-2"></i>
            Fine Management
        </a>

    </div>

    <!-- SEARCH -->
    <form class="fine-payment-search" method="get">

        <div class="input-group">

            <input
                type="text"
                class="form-control"
                name="q"
                value="<?= labnexaFineEscape($search) ?>"
                placeholder="Search reference, reservation or user"
            >

            <button type="submit" class="btn">
                <i class="fas fa-search me-1"></i>
                Search
            </button>

        </div>

    </form>

    <!-- PAYMENT HISTORY TABLE -->
    <div class="fine-payment-card">

        <div class="fine-payment-card-header">

            <h5 class="fine-payment-card-title">
                <i class="fas fa-receipt me-2" style="color:#245f87;"></i>
                Payment Records
            </h5>

            <p class="fine-payment-card-description">
                View payment references, reservation details and receipt information.
            </p>

        </div>

        <div class="table-responsive">

            <table class="table table-hover align-middle">

                <thead>
                    <tr>
                        <th>Payment Reference</th>
                        <th>Reservation</th>
                        <th>User</th>
                        <th>Equipment</th>
                        <th>Amount</th>
                     
                        <th>Paid At</th>
                        <th>Notes</th>
                        <th>Receipt</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($rows->num_rows): ?>

                        <?php while ($r = $rows->fetch_assoc()): ?>

                            <tr>

                                <td>
                                    <span class="payment-reference">
                                        <?= labnexaFineEscape($r['PaymentReference'] ?? '') ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="payment-reservation">
                                        #<?= (int)$r['ReservationId'] ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="payment-user">
                                        <?= labnexaFineEscape(
                                            trim(($r['FirstName'] ?? '') . ' ' . ($r['LastName'] ?? '')) ?: ($r['UserName'] ?? '')
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= labnexaFineEscape($r['EquipmentName'] ?? '—') ?>
                                </td>

                                <td>
                                    <span class="payment-amount">
                                        <?= formatLabNexaLkr($r['Amount']) ?>
                                    </span>
                                </td>

                               

                                <td>
                                    <span class="payment-date">
                                        <?= labnexaFineEscape($r['PaidAt']) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="payment-notes"
                                         title="<?= labnexaFineEscape($r['Notes'] ?? '') ?>">
                                        <?= labnexaFineEscape($r['Notes'] ?? '') ?: '—' ?>
                                    </div>
                                </td>

                                <td>
                                    <a
                                        target="_blank"
                                        class="payment-print-btn"
                                        href="print_receipt.php?id=<?= (int)$r['PaymentId'] ?>"
                                    >
                                        <i class="fas fa-print"></i>
                                        Print
                                    </a>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" class="payment-empty-state">
                                <i class="fas fa-receipt"></i>
                                No payment records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../layouts.php';
?>