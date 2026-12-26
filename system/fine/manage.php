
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

                /* -------------------------------------
                   GET AND LOCK FINE RECORD
                ------------------------------------- */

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

                /* -------------------------------------
                   VALIDATE PAYMENT AMOUNT
                ------------------------------------- */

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

                /* -------------------------------------
                   INSERT PAYMENT RECORD
                ------------------------------------- */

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

                /* -------------------------------------
                   GENERATE FINAL PAYMENT REFERENCE
                ------------------------------------- */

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

                /* -------------------------------------
                   UPDATE FINE BALANCE
                ------------------------------------- */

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

                /* -------------------------------------
                   CREATE PAYMENT NOTIFICATION
                   PaymentId links notification to
                   the exact payment receipt.
                ------------------------------------- */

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

                /* -------------------------------------
                   COMMIT TRANSACTION
                ------------------------------------- */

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

<div class="container-fluid py-3">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

        <div>
            <h3 class="mb-1">Fine Management</h3>
            <p class="text-muted mb-0">
                Manage overdue fines and record cash payments.
            </p>
        </div>

        <div class="d-flex gap-2 flex-wrap">

            <a href="settings.php" class="btn btn-outline-secondary">
                <i class="fas fa-cog me-1"></i>
                Fine Settings
            </a>

            <a href="payment_details.php" class="btn btn-outline-primary">
                <i class="fas fa-receipt me-1"></i>
                Payment History
            </a>

        </div>

    </div>

    <?php if ($success): ?>
        <div class="alert alert-success">
            <?= labnexaFineEscape($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <?= labnexaFineEscape($error) ?>
        </div>
    <?php endif; ?>

    <!-- FINE STATISTICS -->

    <div class="row g-3 mb-4">

        <?php foreach ([
            ['Total Fine Imposed', $stats['imposed'], 'fa-file-invoice-dollar'],
            ['Total Collected', $stats['collected'], 'fa-circle-check'],
            ['Outstanding Balance', $stats['outstanding'], 'fa-money-bill-wave']
        ] as $card): ?>

            <div class="col-md-4">

                <div class="card shadow-sm border-0 h-100">

                    <div class="card-body">

                        <div class="text-muted">
                            <?= $card[0] ?>
                        </div>

                        <h3 class="mt-2 mb-0">
                            <?= formatLabNexaLkr($card[1]) ?>
                        </h3>

                    </div>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

    <!-- FINE RECORDS -->

    <div class="card border-0 shadow-sm mb-4">

        <div class="card-header bg-white">
            <h5 class="mb-0">Fine Records</h5>
        </div>

        <div class="table-responsive">

            <table class="table table-hover align-middle mb-0">

                <thead class="table-light">

                    <tr>
                        <th>Reservation</th>
                        <th>User</th>
                        <th>Equipment</th>
                        <th>Overdue</th>
                        <th>Total</th>
                        <th>Paid</th>
                        <th>Outstanding</th>
                        <th>Status</th>
                        <th style="min-width:260px">
                            Record Cash Payment
                        </th>
                    </tr>

                </thead>

                <tbody>

                    <?php if ($fines && $fines->num_rows): ?>

                        <?php while ($f = $fines->fetch_assoc()): ?>

                            <tr>

                                <td>
                                    #<?= (int)$f['ReservationId'] ?>
                                </td>

                                <td>
                                    <?= labnexaFineEscape(
                                        trim($f['FirstName'] . ' ' . $f['LastName'])
                                        ?: $f['UserName']
                                    ) ?>
                                </td>

                                <td>
                                    <?= labnexaFineEscape($f['EquipmentName']) ?>
                                </td>

                                <td>
                                    <?= (int)$f['OverdueDays'] ?> day(s)
                                </td>

                                <td>
                                    <?= formatLabNexaLkr($f['TotalFee']) ?>
                                </td>

                                <td>
                                    <?= formatLabNexaLkr($f['PaidAmount']) ?>
                                </td>

                                <td class="fw-bold text-danger">
                                    <?= formatLabNexaLkr($f['Outstanding']) ?>
                                </td>

                                <td>
                                    <span class="badge bg-<?= $f['FeeStatus'] === 'Paid' ? 'success' : 'warning' ?>">
                                        <?= labnexaFineEscape($f['FeeStatus']) ?>
                                    </span>
                                </td>

                                <td>

                                    <?php if ((float)$f['Outstanding'] > 0): ?>

                                        <form method="post" class="d-flex flex-column gap-2">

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

                                        <span class="text-success">
                                            Fully paid
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                No fine records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- RECENT PAYMENTS -->

    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white d-flex justify-content-between">

            <h5 class="mb-0">Recent Payments</h5>

            <a href="payment_details.php">View all</a>

        </div>

        <div class="table-responsive">

            <table class="table table-hover align-middle mb-0">

                <thead class="table-light">

                    <tr>
                        <th>Reference</th>
                        <th>Reservation</th>
                        <th>User</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Date</th>
                        <th>Receipt</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if ($payments && $payments->num_rows): ?>

                        <?php while ($p = $payments->fetch_assoc()): ?>

                            <tr>

                                <td class="fw-semibold">
                                    <?= labnexaFineEscape($p['PaymentReference'] ?? '') ?>
                                </td>

                                <td>
                                    #<?= (int)$p['ReservationId'] ?>
                                </td>

                                <td>
                                    <?= labnexaFineEscape(
                                        trim(
                                            ($p['FirstName'] ?? '') . ' ' .
                                            ($p['LastName'] ?? '')
                                        ) ?: ($p['UserName'] ?? '')
                                    ) ?>
                                </td>

                                <td>
                                    <?= formatLabNexaLkr($p['Amount']) ?>
                                </td>

                                <td>
                                    <?= labnexaFineEscape($p['PaymentMethod']) ?>
                                </td>

                                <td>
                                    <?= labnexaFineEscape($p['PaidAt']) ?>
                                </td>

                                <td>

                                    <a
                                        class="btn btn-sm btn-outline-secondary"
                                        target="_blank"
                                        href="print_receipt.php?id=<?= (int)$p['PaymentId'] ?>"
                                    >
                                        <i class="fas fa-print"></i>
                                    </a>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="text-center text-muted py-3">
                                No payments recorded yet.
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
