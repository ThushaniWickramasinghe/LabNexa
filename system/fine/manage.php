
<?php
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/fine_functions.php';
require_once __DIR__ . '/../../web/notification_functions.php';

$db = dbConn();

$pageTitle = 'Fine Management';
$activePage = 'fine-management';

date_default_timezone_set('Asia/Colombo');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$success = '';
$error = '';

/* =====================================================
   RECORD CASH PAYMENT
===================================================== */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'collect_payment'
) {
    if (
        !hash_equals(
            $_SESSION['csrf_token'],
            (string)($_POST['csrf_token'] ?? '')
        )
    ) {
        $error = 'Invalid request token. Please refresh and try again.';

    } else {

        $lateFeeId = filter_var(
            $_POST['late_fee_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $amount = filter_var(
            $_POST['amount'] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        $notes = trim((string)($_POST['notes'] ?? ''));
        $adminId = (int)($_SESSION['USERID'] ?? 0);

        if (!$lateFeeId || $amount === false || $amount <= 0) {

            $error = 'Enter a valid payment amount.';

        } else {

            try {

                $db->begin_transaction();

                /* GET AND LOCK FINE RECORD */

                $stmt = $db->prepare("
                    SELECT
                        lf.LateFeeId,
                        lf.ReservationId,
                        lf.TotalFee,
                        lf.PaidAmount,
                        lf.FeeStatus,
                        r.UserId
                    FROM late_fees lf
                    INNER JOIN reservations r
                        ON r.ReservationId = lf.ReservationId
                    WHERE lf.LateFeeId = ?
                    FOR UPDATE
                ");

                if (!$stmt) {
                    throw new Exception('Unable to load fine record.');
                }

                $stmt->bind_param('i', $lateFeeId);
                $stmt->execute();

                $fine = $stmt->get_result()->fetch_assoc();

                $stmt->close();

                if (
                    !$fine ||
                    $fine['FeeStatus'] === 'Waived'
                ) {
                    throw new Exception('Fine record not found or waived.');
                }

                /* VALIDATE PAYMENT AMOUNT */

                $balance = max(
                    0,
                    (float)$fine['TotalFee'] -
                    (float)$fine['PaidAmount']
                );

                if ($amount > $balance + 0.00001) {
                    throw new Exception(
                        'Payment cannot exceed the outstanding balance of ' .
                        formatLabNexaLkr($balance) . '.'
                    );
                }

                /* INSERT PAYMENT RECORD */

                $temporaryReference =
                    'PENDING-' . bin2hex(random_bytes(16));

                $paymentMethod = 'Cash';

                $paidBy = $adminId > 0 ? $adminId : null;

                $userId = (int)$fine['UserId'];
                $reservationId = (int)$fine['ReservationId'];

                $paymentStmt = $db->prepare("
                    INSERT INTO fine_payments
                    (
                        LateFeeId,
                        ReservationId,
                        UserId,
                        Amount,
                        PaymentMethod,
                        ReceivedBy,
                        PaidAt,
                        Notes,
                        PaymentReference
                    )
                    VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?)
                ");

                if (!$paymentStmt) {
                    throw new Exception('Unable to prepare payment record.');
                }

                $paymentStmt->bind_param(
                    'iiidsiss',
                    $lateFeeId,
                    $reservationId,
                    $userId,
                    $amount,
                    $paymentMethod,
                    $paidBy,
                    $notes,
                    $temporaryReference
                );

                if (!$paymentStmt->execute()) {
                    throw new Exception(
                        'Unable to save payment: ' . $paymentStmt->error
                    );
                }

                $paymentId = (int)$paymentStmt->insert_id;

                $paymentStmt->close();

                /* GENERATE FINAL PAYMENT REFERENCE */

                $reference = labnexaCreatePaymentReference($paymentId);

                $refStmt = $db->prepare("
                    UPDATE fine_payments
                    SET PaymentReference = ?
                    WHERE PaymentId = ?
                ");

                if (!$refStmt) {
                    throw new Exception('Unable to prepare payment reference.');
                }

                $refStmt->bind_param(
                    'si',
                    $reference,
                    $paymentId
                );

                if (!$refStmt->execute()) {
                    throw new Exception('Unable to create payment reference.');
                }

                $refStmt->close();

                /* UPDATE FINE BALANCE */

                $newPaid = (float)$fine['PaidAmount'] + $amount;

                $newStatus = (
                    $newPaid + 0.00001 >= (float)$fine['TotalFee']
                ) ? 'Paid' : 'Partial';

                $update = $db->prepare("
                    UPDATE late_fees
                    SET
                        PaidAmount = ?,
                        FeeStatus = ?,
                        PaidAt = CASE
                            WHEN ? = 'Paid' THEN NOW()
                            ELSE NULL
                        END
                    WHERE LateFeeId = ?
                ");

                if (!$update) {
                    throw new Exception('Unable to prepare fine balance update.');
                }

                $update->bind_param(
                    'dssi',
                    $newPaid,
                    $newStatus,
                    $newStatus,
                    $lateFeeId
                );

                if (!$update->execute()) {
                    throw new Exception('Unable to update fine balance.');
                }

                $update->close();

                /* CREATE PAYMENT NOTIFICATION */

                if (function_exists('createNotification')) {

                    $notificationCreated = createNotification(
                        $db,
                        $userId,
                        $reservationId,
                        'Fine Payment',
                        'Fine Payment Received',
                        'A cash payment of ' .
                            formatLabNexaLkr($amount) .
                            ' was recorded. Receipt reference: ' .
                            $reference,
                        'fine_payment_' . $paymentId,
                        $paymentId
                    );

                    if (!$notificationCreated) {
                        throw new Exception(
                            'Payment was saved, but the notification could not be created.'
                        );
                    }
                }

                /* COMMIT TRANSACTION */

                $db->commit();

                $success =
                    'Payment recorded successfully. Reference: ' .
                    $reference;

            } catch (Throwable $e) {

                $db->rollback();

                $error = $e->getMessage();
            }
        }
    }
}

/* =====================================================
   FINE STATISTICS
===================================================== */

$stats = [
    'imposed' => 0,
    'collected' => 0,
    'outstanding' => 0,
    'count' => 0
];

$result = $db->query("
    SELECT
        COALESCE(
            SUM(
                CASE
                    WHEN FeeStatus <> 'Waived'
                    THEN TotalFee
                    ELSE 0
                END
            ), 0
        ) imposed,

        COALESCE(
            SUM(
                CASE
                    WHEN FeeStatus <> 'Waived'
                    THEN PaidAmount
                    ELSE 0
                END
            ), 0
        ) collected,

        COALESCE(
            SUM(
                CASE
                    WHEN FeeStatus <> 'Waived'
                    THEN GREATEST(TotalFee - PaidAmount, 0)
                    ELSE 0
                END
            ), 0
        ) outstanding,

        COUNT(
            CASE
                WHEN FeeStatus <> 'Waived' THEN 1
            END
        ) fine_count

    FROM late_fees
");

if ($result) {
    $stats = $result->fetch_assoc();
}

/* =====================================================
   GET FINE RECORDS
===================================================== */

$fines = $db->query("
    SELECT
        lf.LateFeeId,
        lf.ReservationId,
        lf.OverdueDays,
        lf.DailyRate,
        lf.TotalFee,
        lf.PaidAmount,
        GREATEST(lf.TotalFee - lf.PaidAmount, 0) Outstanding,
        lf.FeeStatus,
        lf.CalculatedAt,
        u.UserName,
        u.FirstName,
        u.LastName,
        e.EquipmentName

    FROM late_fees lf

    INNER JOIN reservations r
        ON r.ReservationId = lf.ReservationId

    INNER JOIN users u
        ON u.UserId = r.UserId

    INNER JOIN equipment e
        ON e.EquipmentId = r.EquipmentId

    WHERE lf.FeeStatus <> 'Waived'

    ORDER BY
        (lf.TotalFee - lf.PaidAmount) DESC,
        lf.CalculatedAt DESC
");

/* =====================================================
   GET RECENT PAYMENTS
===================================================== */

$payments = $db->query("
    SELECT
        fp.PaymentId,
        fp.PaymentReference,
        fp.ReservationId,
        fp.Amount,
        fp.PaidAt,
        fp.PaymentMethod,
        fp.ReceivedBy,
        fp.Notes,
        u.UserName,
        u.FirstName,
        u.LastName

    FROM fine_payments fp

    LEFT JOIN users u
        ON u.UserId = fp.UserId

    ORDER BY
        fp.PaidAt DESC,
        fp.PaymentId DESC

    LIMIT 100
");

ob_start();
?>

<style>
/* =====================================================
   LABNEXA FINE MANAGEMENT DESIGN
===================================================== */

.fine-page {
    font-family: 'Poppins', sans-serif;
    color: #294766;
}

.fine-page .page-heading h3 {
    font-size: 23px;
    font-weight: 700;
    color: #102a43;
    margin-bottom: 5px;
}

.fine-page .page-heading p {
    font-size: 12px;
    color: #71869d;
}

/* =====================================================
   BUTTON DESIGN - MATCHING BOOKING MANAGEMENT
===================================================== */

.fine-page .btn {
    font-family: 'Poppins', sans-serif !important;
    font-size: 11px !important;
    font-weight: 600 !important;
    border-radius: 6px !important;
    padding: 7px 11px !important;
    white-space: nowrap;
    text-decoration: none !important;
    box-shadow: none !important;
    transition: all 0.2s ease !important;
}

/* TOP NAVIGATION BUTTONS */

.fine-page .top-action {
    background: #245f87 !important;
    border: 1px solid #245f87 !important;
    color: #ffffff !important;
    border-radius: 7px !important;
    font-size: 12px !important;
    font-weight: 600 !important;
    padding: 9px 17px !important;
    text-decoration: none !important;
    white-space: nowrap;
}

.fine-page .top-action:hover {
    background: #194b6e !important;
    border-color: #194b6e !important;
    color: #ffffff !important;
}

/* SECONDARY TOP BUTTON */

.fine-page .top-action.fine-action {
    background: #ffffff !important;
    color: #245f87 !important;
    border: 1px solid #245f87 !important;
}

.fine-page .top-action.fine-action:hover {
    background: #245f87 !important;
    color: #ffffff !important;
}

/* PRIMARY BUTTON */

.fine-page .btn-primary {
    background: #245f87 !important;
    background-color: #245f87 !important;
    border: 1px solid #245f87 !important;
    color: #ffffff !important;
}

.fine-page .btn-primary:hover {
    background: #194b6e !important;
    background-color: #194b6e !important;
    border-color: #194b6e !important;
    color: #ffffff !important;
}

/* SUCCESS BUTTON */

.fine-page .btn-success {
    background: #168052 !important;
    background-color: #168052 !important;
    border: 1px solid #168052 !important;
    color: #ffffff !important;
}

.fine-page .btn-success:hover {
    background: #116b43 !important;
    background-color: #116b43 !important;
    border-color: #116b43 !important;
    color: #ffffff !important;
}

/* SECONDARY BUTTON */

.fine-page .btn-secondary {
    background: #8295a8 !important;
    border: 1px solid #8295a8 !important;
    color: #ffffff !important;
}

.fine-page .btn-secondary:hover {
    background: #6c8094 !important;
    border-color: #6c8094 !important;
    color: #ffffff !important;
}

/* OUTLINE SECONDARY */

.fine-page .btn-outline-secondary {
    background: #ffffff !important;
    border: 1px solid #245f87 !important;
    color: #245f87 !important;
}

.fine-page .btn-outline-secondary:hover {
    background: #245f87 !important;
    border-color: #245f87 !important;
    color: #ffffff !important;
}

/* OUTLINE PRIMARY */

.fine-page .btn-outline-primary {
    background: #ffffff !important;
    border: 1px solid #245f87 !important;
    color: #245f87 !important;
}

.fine-page .btn-outline-primary:hover {
    background: #245f87 !important;
    border-color: #245f87 !important;
    color: #ffffff !important;
}

/* CASH PAYMENT BUTTON */

.fine-page .payment-form button.btn {
    width: 100% !important;
    padding: 8px 12px !important;
    font-size: 11px !important;
    font-weight: 600 !important;
    border-radius: 6px !important;
}

/* RECEIPT / PRINT BUTTON */

.fine-page a.btn.receipt-btn {
    width: 34px !important;
    height: 34px !important;
    min-width: 34px !important;
    padding: 0 !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    border-radius: 7px !important;
    background: #eaf3fa !important;
    border: 1px solid #cbdfea !important;
    color: #245f87 !important;
    font-size: 12px !important;
}

.fine-page a.btn.receipt-btn:hover {
    background: #245f87 !important;
    border-color: #245f87 !important;
    color: #ffffff !important;
}

/* BUTTON ICONS */

.fine-page .btn i {
    vertical-align: middle;
}

/* =====================================================
   STATISTICS
===================================================== */

.fine-page .fine-stat-card {
    background: #fff;
    border: 1px solid #e9eff5 !important;
    border-radius: 11px;
    height: 100%;
    transition: 0.2s ease;
}

.fine-page .fine-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 18px rgba(16,42,67,.07) !important;
}

.fine-page .stat-icon {
    width: 45px;
    height: 45px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.fine-page .stat-icon.blue {
    background: #eaf3fa;
    color: #245f87;
}

.fine-page .stat-icon.green {
    background: #e4f5ed;
    color: #168052;
}

.fine-page .stat-icon.orange {
    background: #fff3e5;
    color: #e58a21;
}

.fine-page .stat-label {
    font-size: 12px;
    color: #71869d;
    font-weight: 500;
}

.fine-page .stat-value {
    font-size: 22px;
    font-weight: 600;
    color: #102a43;
    margin-top: 7px;
}

/* =====================================================
   PANELS AND TABLES
===================================================== */

.fine-page .fine-panel {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 11px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(16,42,67,.035);
}

.fine-page .panel-heading {
    padding: 17px 20px;
    border-bottom: 1px solid #edf1f5;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}

.fine-page .panel-heading h5 {
    font-size: 15px;
    font-weight: 600;
    color: #102a43;
    margin: 0;
}

.fine-page .panel-heading p {
    font-size: 12px;
    color: #8295a8;
    margin: 4px 0 0;
}

.fine-page .table {
    font-size: 12px;
    color: #294766;
}

.fine-page .table thead th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.35px;
    white-space: nowrap;
    padding: 14px 13px;
    border-bottom: 1px solid #e9eff5;
}

.fine-page .table tbody td {
    padding: 14px 13px;
    border-color: #edf1f5;
    vertical-align: middle;
}

.fine-page .table tbody tr:hover {
    background: #f8fbfe;
}

.fine-page .reservation-number {
    color: #245f87;
    font-weight: 600;
}

.fine-page .user-name {
    font-weight: 500;
    color: #294766;
}

.fine-page .equipment-name {
    color: #536b82;
    font-weight: 500;
}

.fine-page .amount-text {
    font-weight: 600;
    color: #294766;
    white-space: nowrap;
}

.fine-page .outstanding-text {
    color: #c0392b;
    font-weight: 600;
    white-space: nowrap;
}

/* =====================================================
   STATUS BADGES
===================================================== */

.fine-page .status-badge {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.fine-page .status-paid {
    background: #e4f5ed;
    color: #168052;
}

.fine-page .status-partial {
    background: #fff3df;
    color: #b87517;
}

.fine-page .status-other {
    background: #edf1f5;
    color: #657b90;
}

/* =====================================================
   PAYMENT FORM
===================================================== */

.fine-page .payment-form {
    min-width: 190px;
    max-width: 220px;
}

.fine-page .payment-form .form-control {
    border: 1px solid #dce5ed;
    border-radius: 6px;
    font-size: 11px;
    padding: 8px 10px;
}

.fine-page .payment-form .form-control:focus {
    border-color: #79a9c9;
    box-shadow: 0 0 0 3px rgba(36,95,135,.08);
}

/* =====================================================
   EMPTY STATES AND ALERTS
===================================================== */

.fine-page .empty-state {
    padding: 35px 15px !important;
    color: #8295a8;
    text-align: center;
}

.fine-page .empty-state i {
    display: block;
    font-size: 25px;
    margin-bottom: 10px;
    color: #bdcbd7;
}

.fine-page .alert {
    border-radius: 8px;
    font-size: 13px;
}

.fine-page .payment-reference {
    font-weight: 600;
    color: #245f87;
    white-space: nowrap;
}

.fine-page .view-all-link {
    font-size: 12px;
    font-weight: 600;
    color: #245f87;
    text-decoration: none;
}

.fine-page .view-all-link:hover {
    color: #194b6e;
    text-decoration: underline;
}

/* =====================================================
   SEARCH AND FILTER CONTROLS
===================================================== */

.fine-page .table-filter-controls {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

.fine-page .table-filter-controls .form-control,
.fine-page .table-filter-controls .form-select {
    font-size: 12px;
    border: 1px solid #dce5ed;
    border-radius: 7px;
    min-height: 36px;
}

.fine-page .table-filter-controls .form-control:focus,
.fine-page .table-filter-controls .form-select:focus {
    border-color: #79a9c9;
    box-shadow: 0 0 0 3px rgba(36,95,135,.08);
}

.fine-page .search-control {
    width: 210px;
}

.fine-page .filter-control {
    width: 150px;
}

.fine-page .filter-empty {
    display: none;
    text-align: center;
    padding: 25px 15px;
    color: #8295a8;
    font-size: 12px;
}

/* =====================================================
   RESPONSIVE DESIGN
===================================================== */

@media (max-width: 768px) {

    .fine-page .page-heading h3 {
        font-size: 20px;
    }

    .fine-page .stat-value {
        font-size: 19px;
    }

    .fine-page .panel-heading {
        padding: 15px;
    }

    .fine-page .table-filter-controls {
        width: 100%;
    }

    .fine-page .search-control {
        width: 100%;
    }

    .fine-page .filter-control {
        flex: 1;
        width: auto;
    }
}
</style>

<div class="container-fluid py-3 fine-page">

    <!-- PAGE HEADER -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div class="page-heading">
            <h3>Fine Management</h3>

            <p class="mb-0">
                Manage overdue fines and record equipment return payments.
            </p>
        </div>

        <div class="d-flex gap-2 flex-wrap">

            <a href="../dashboard.php" class="btn top-action">

                <i class="fas fa-home me-2"></i>
                Home
            </a>

            <a href="settings.php" class="btn top-action">
                <i class="fas fa-sliders-h me-2"></i>
                Fine Settings
            </a>

            <a href="payment_details.php" class="btn top-action fine-action">
                <i class="fas fa-receipt me-2"></i>
                Payment History
            </a>

        </div>

    </div>

    <!-- ALERT MESSAGES -->

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <?= labnexaFineEscape($success) ?>

            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?= labnexaFineEscape($error) ?>

            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- FINE STATISTICS -->

    <div class="row g-3 mb-4">

        <div class="col-xl-4 col-md-4 col-sm-6">
            <div class="fine-stat-card shadow-sm">
                <div class="card-body p-3">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <div class="stat-label">Total Fine Imposed</div>

                            <div class="stat-value">
                                <?= formatLabNexaLkr($stats['imposed']) ?>
                            </div>
                        </div>

                        <div class="stat-icon blue">
                            <i class="fas fa-file-invoice-dollar"></i>
                        </div>

                    </div>

                </div>
            </div>
        </div>

        <div class="col-xl-4 col-md-4 col-sm-6">
            <div class="fine-stat-card shadow-sm">
                <div class="card-body p-3">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <div class="stat-label">Total Collected</div>

                            <div class="stat-value">
                                <?= formatLabNexaLkr($stats['collected']) ?>
                            </div>
                        </div>

                        <div class="stat-icon green">
                            <i class="fas fa-circle-check"></i>
                        </div>

                    </div>

                </div>
            </div>
        </div>

        <div class="col-xl-4 col-md-4 col-sm-6">
            <div class="fine-stat-card shadow-sm">
                <div class="card-body p-3">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <div class="stat-label">Outstanding Balance</div>

                            <div class="stat-value">
                                <?= formatLabNexaLkr($stats['outstanding']) ?>
                            </div>
                        </div>

                        <div class="stat-icon orange">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>

                    </div>

                </div>
            </div>
        </div>

    </div>

    <!-- FINE RECORDS -->

    <div class="fine-panel mb-4">

        <div class="panel-heading">

            <div>
                <h5>
                    <i class="fas fa-file-invoice-dollar me-2 text-primary"></i>
                    Fine Records
                </h5>

                <p>
                    View overdue fines and collect outstanding payments.
                </p>
            </div>

            <div class="table-filter-controls">

                <input
                    type="search"
                    id="fineSearch"
                    class="form-control search-control"
                    placeholder="Search fines..."
                    aria-label="Search fine records"
                >

                <select
                    id="fineStatusFilter"
                    class="form-select filter-control"
                    aria-label="Filter fine records by status"
                >
                    <option value="">All Statuses</option>
                    <option value="Unpaid">Unpaid</option>
                    <option value="Partial">Partial</option>
                    <option value="Paid">Paid</option>
                </select>

            </div>

        </div>

        <div class="table-responsive">

            <table id="fineRecordsTable" class="table table-hover align-middle mb-0">

                <thead>
                    <tr>
                        <th>Reservation</th>
                        <th>User</th>
                        <th>Equipment</th>
                        <th>Overdue</th>
                        <th>Total</th>
                        <th>Paid</th>
                        <th>Outstanding</th>
                        <th>Status</th>
                        <th style="min-width:230px">Record Cash Payment</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($fines && $fines->num_rows): ?>

                        <?php while ($f = $fines->fetch_assoc()): ?>

                            <tr
                                class="fine-record-row"
                                data-status="<?= labnexaFineEscape($f['FeeStatus']) ?>"
                            >

                                <td>
                                    <span class="reservation-number">
                                        #<?= (int)$f['ReservationId'] ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="user-name">
                                        <?= labnexaFineEscape(
                                            trim($f['FirstName'] . ' ' . $f['LastName'])
                                            ?: $f['UserName']
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="equipment-name">
                                        <?= labnexaFineEscape($f['EquipmentName']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= (int)$f['OverdueDays'] ?> day(s)
                                </td>

                                <td>
                                    <span class="amount-text">
                                        <?= formatLabNexaLkr($f['TotalFee']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= formatLabNexaLkr($f['PaidAmount']) ?>
                                </td>

                                <td>
                                    <span class="outstanding-text">
                                        <?= formatLabNexaLkr($f['Outstanding']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?php
                                    $statusClass = 'status-other';

                                    if ($f['FeeStatus'] === 'Paid') {
                                        $statusClass = 'status-paid';
                                    } elseif ($f['FeeStatus'] === 'Partial') {
                                        $statusClass = 'status-partial';
                                    }
                                    ?>

                                    <span class="status-badge <?= $statusClass ?>">
                                        <?= labnexaFineEscape($f['FeeStatus']) ?>
                                    </span>
                                </td>

                                <td>

                                    <?php if ((float)$f['Outstanding'] > 0): ?>

                                        <form method="post" class="payment-form d-flex flex-column gap-2">

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="collect_payment"
                                            >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= labnexaFineEscape($_SESSION['csrf_token']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="late_fee_id"
                                                value="<?= (int)$f['LateFeeId'] ?>"
                                            >

                                            <input
                                                class="form-control form-control-sm"
                                                type="number"
                                                name="amount"
                                                min="0.01"
                                                max="<?= number_format((float)$f['Outstanding'], 2, '.', '') ?>"
                                                step="0.01"
                                                placeholder="Amount (max <?= number_format((float)$f['Outstanding'], 2) ?>)"
                                                required
                                            >

                                            <input
                                                class="form-control form-control-sm"
                                                name="notes"
                                                maxlength="255"
                                                placeholder="Optional note"
                                            >

                                            <button
                                                class="btn btn-sm btn-primary"
                                                type="submit"
                                                onclick="return confirm('Record this cash payment?')"
                                            >
                                                <i class="fas fa-cash-register me-1"></i>
                                                Record Payment
                                            </button>

                                        </form>

                                    <?php else: ?>

                                        <span class="text-success fw-semibold">
                                            <i class="fas fa-check-circle me-1"></i>
                                            Fully paid
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" class="empty-state">
                                <i class="fas fa-file-invoice"></i>
                                No fine records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

            <div id="fineFilterEmpty" class="filter-empty">
                <i class="fas fa-search me-2"></i>
                No fine records match your search or selected filter.
            </div>

        </div>

    </div>

    <!-- RECENT PAYMENTS -->

    <div class="fine-panel">

        <div class="panel-heading">

            <div>
                <h5>
                    <i class="fas fa-history me-2 text-primary"></i>
                    Recent Payments
                </h5>

                <p>
                    Review the latest fine payments recorded in LabNexa.
                </p>
            </div>

            <div class="table-filter-controls">

                <input
                    type="search"
                    id="paymentSearch"
                    class="form-control search-control"
                    placeholder="Search payments..."
                    aria-label="Search recent payments"
                >

                <a href="payment_details.php" class="view-all-link align-self-center">
                    View all payments
                    <i class="fas fa-arrow-right ms-1"></i>
                </a>

            </div>

        </div>

        <div class="table-responsive">

            <table id="recentPaymentsTable" class="table table-hover align-middle mb-0">

                <thead>
                    <tr>
                        <th>Payment Reference</th>
                        <th>Reservation</th>
                        <th>User</th>
                        <th>Amount</th>
                        <th>Payment Date</th>
                        <th>Receipt</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($payments && $payments->num_rows): ?>

                        <?php while ($p = $payments->fetch_assoc()): ?>

                            <tr class="payment-record-row">

                                <td>
                                    <span class="payment-reference">
                                        <?= labnexaFineEscape($p['PaymentReference'] ?? '') ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="reservation-number">
                                        #<?= (int)$p['ReservationId'] ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="user-name">
                                        <?= labnexaFineEscape(
                                            trim(
                                                ($p['FirstName'] ?? '') . ' ' .
                                                ($p['LastName'] ?? '')
                                            ) ?: ($p['UserName'] ?? '')
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="amount-text">
                                        <?= formatLabNexaLkr($p['Amount']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= labnexaFineEscape($p['PaidAt']) ?>
                                </td>

                                <td>
                                    <a
                                        class="btn btn-sm btn-outline-secondary receipt-btn"
                                        target="_blank"
                                        href="print_receipt.php?id=<?= (int)$p['PaymentId'] ?>"
                                        title="Print Receipt"
                                    >
                                        <i class="fas fa-print"></i>
                                    </a>
                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="empty-state">
                                <i class="fas fa-receipt"></i>
                                No payments recorded yet.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

            <div id="paymentFilterEmpty" class="filter-empty">
                <i class="fas fa-search me-2"></i>
                No payments match your search.
            </div>

        </div>

    </div>

</div>

<!-- =====================================================
     SEARCH AND FILTER FUNCTIONALITY
===================================================== -->

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* ==========================================
       FINE RECORDS SEARCH AND STATUS FILTER
    ========================================== */

    const fineSearch = document.getElementById('fineSearch');
    const fineStatusFilter = document.getElementById('fineStatusFilter');
    const fineRows = document.querySelectorAll('.fine-record-row');
    const fineFilterEmpty = document.getElementById('fineFilterEmpty');

    function filterFineRecords() {

        const searchValue = fineSearch.value.toLowerCase().trim();
        const statusValue = fineStatusFilter.value.toLowerCase();

        let visibleCount = 0;

        fineRows.forEach(function (row) {

            const rowText = row.innerText.toLowerCase();
            const rowStatus = (row.dataset.status || '').toLowerCase();

            const matchesSearch = rowText.includes(searchValue);

            const matchesStatus =
                statusValue === '' || rowStatus === statusValue;

            const showRow = matchesSearch && matchesStatus;

            row.style.display = showRow ? '' : 'none';

            if (showRow) {
                visibleCount++;
            }
        });

        fineFilterEmpty.style.display =
            fineRows.length > 0 && visibleCount === 0 ? 'block' : 'none';
    }

    fineSearch.addEventListener('input', filterFineRecords);

    fineStatusFilter.addEventListener('change', filterFineRecords);


    /* ==========================================
       RECENT PAYMENTS SEARCH ONLY
    ========================================== */

    const paymentSearch = document.getElementById('paymentSearch');
    const paymentRows = document.querySelectorAll('.payment-record-row');
    const paymentFilterEmpty = document.getElementById('paymentFilterEmpty');

    function filterRecentPayments() {

        const searchValue = paymentSearch.value.toLowerCase().trim();

        let visibleCount = 0;

        paymentRows.forEach(function (row) {

            const rowText = row.innerText.toLowerCase();

            const showRow = rowText.includes(searchValue);

            row.style.display = showRow ? '' : 'none';

            if (showRow) {
                visibleCount++;
            }
        });

        paymentFilterEmpty.style.display =
            paymentRows.length > 0 && visibleCount === 0 ? 'block' : 'none';
    }

    paymentSearch.addEventListener('input', filterRecentPayments);

});
</script>

<?php
$content = ob_get_clean();

include __DIR__ . '/../layouts.php';
?>
