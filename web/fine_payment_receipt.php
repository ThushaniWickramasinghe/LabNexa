
<?php
/**
 * LabNexa - User Fine Payment Receipt
 *
 * Allows a logged-in user to view and print
 * only their own fine payment receipt.
 */

date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* =====================================================
   LOGIN CHECK
===================================================== */

if (!isset($_SESSION['USERID'])) {
    header('Location: login.php');
    exit();
}

/* =====================================================
   DATABASE CONNECTION
===================================================== */

require_once __DIR__ . '/../function.php';
require_once __DIR__ . '/../system/fine/fine_functions.php';

$db = dbConn();

$userId = (int)$_SESSION['USERID'];

if (!$db || !($db instanceof mysqli) || $db->connect_error) {
    die('Database connection failed. Please try again later.');
}

/* =====================================================
   VALIDATE PAYMENT ID
===================================================== */

$paymentId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$paymentId || $paymentId <= 0) {
    http_response_code(400);
    exit('Invalid receipt request.');
}

/* =====================================================
   GET PAYMENT RECEIPT
   IMPORTANT:
   PaymentId AND UserId are checked together.
===================================================== */

$sql = "
    SELECT
        fp.PaymentId,
        fp.PaymentReference,
        fp.ReservationId,
        fp.Amount,
        fp.PaymentMethod,
        fp.PaidAt,
        fp.ReceivedBy,
        fp.Notes,

        u.FirstName,
        u.LastName,
        u.UserName,

        eq.EquipmentName

    FROM fine_payments fp

    LEFT JOIN users u
        ON u.UserId = fp.UserId

    LEFT JOIN reservations r
        ON r.ReservationId = fp.ReservationId

    LEFT JOIN equipment eq
        ON eq.EquipmentId = r.EquipmentId

    WHERE fp.PaymentId = ?
      AND fp.UserId = ?

    LIMIT 1
";

$stmt = $db->prepare($sql);

if (!$stmt) {
    die('Unable to load the payment receipt.');
}

$stmt->bind_param(
    'ii',
    $paymentId,
    $userId
);

$stmt->execute();

$receipt = $stmt->get_result()->fetch_assoc();

$stmt->close();

/* =====================================================
   ACCESS DENIED / RECEIPT NOT FOUND
===================================================== */

if (!$receipt) {
    http_response_code(404);
    exit('Receipt not found or you do not have permission to view it.');
}

/* =====================================================
   FORMAT RECEIPT DETAILS
===================================================== */

$fullName = trim(
    ($receipt['FirstName'] ?? '') . ' ' .
    ($receipt['LastName'] ?? '')
);

if ($fullName === '') {
    $fullName = $receipt['UserName'] ?? 'User';
}

$paymentDate = !empty($receipt['PaidAt'])
    ? date(
        'd M Y, h:i A',
        strtotime($receipt['PaidAt'])
    )
    : '—';

$receivedBy = !empty($receipt['ReceivedBy'])
    ? 'User ID: ' . (int)$receipt['ReceivedBy']
    : '—';

$paymentReference = $receipt['PaymentReference'] ?? '—';

$paymentAmount = formatLabNexaLkr(
    $receipt['Amount']
);

$equipmentName = $receipt['EquipmentName'] ?? '—';

$notes = trim((string)($receipt['Notes'] ?? ''));

if ($notes === '') {
    $notes = '—';
}

/* =====================================================
   ESCAPE OUTPUT
===================================================== */

function receiptEscape($value): string
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Fine Payment Receipt | LabNexa</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px 15px;
            background: #f2f5f9;
            color: #24364b;
            font-family: Arial, Helvetica, sans-serif;
        }

        .receipt-container {
            max-width: 760px;
            margin: 0 auto;
        }

        .receipt {
            padding: 38px;
            border: 1px solid #e1e7ef;
            border-radius: 14px;
            background: #fff;
            box-shadow: 0 5px 22px rgba(20, 45, 75, .07);
        }

        .receipt-header {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            padding-bottom: 23px;
            border-bottom: 2px solid #173e68;
        }

        .brand {
            margin-bottom: 5px;
            color: #173e68;
            font-size: 27px;
            font-weight: 800;
        }

        .brand-description {
            color: #8290a1;
            font-size: 12px;
        }

        .receipt-title {
            margin: 22px 0 0;
            color: #183b5d;
            font-size: 22px;
        }

        .receipt-reference {
            text-align: right;
        }

        .receipt-reference-label {
            margin-bottom: 7px;
            color: #7b8999;
            font-size: 12px;
        }

        .receipt-reference-value {
            color: #218052;
            font-size: 14px;
            font-weight: 700;
            overflow-wrap: anywhere;
        }

        .payment-id {
            margin-top: 7px;
            color: #7b8999;
            font-size: 12px;
        }

        .receipt-details {
            margin-top: 23px;
        }

        .receipt-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            padding: 15px 0;
            border-bottom: 1px solid #edf0f4;
        }

        .receipt-label {
            color: #748397;
            font-size: 13px;
        }

        .receipt-value {
            color: #30465d;
            font-size: 13px;
            font-weight: 600;
            text-align: right;
            overflow-wrap: anywhere;
        }

        .receipt-total {
            margin-top: 12px;
            padding: 19px;
            border: 1px solid #d9eee2;
            border-radius: 10px;
            background: #f0faf4;
        }

        .receipt-total .receipt-row {
            padding: 0;
            border: none;
        }

        .receipt-total .receipt-label {
            color: #276c49;
            font-size: 15px;
            font-weight: 700;
        }

        .receipt-total .receipt-value {
            color: #16804b;
            font-size: 23px;
            font-weight: 800;
        }

        .receipt-footer {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px dashed #dce3eb;
            color: #8793a2;
            font-size: 12px;
            line-height: 1.7;
            text-align: center;
        }

        .receipt-actions {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 10px;
            margin: 22px 0;
        }

        .receipt-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 42px;
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            color: #fff;
            background: #174b7d;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }

        .receipt-btn:hover {
            color: #fff;
            background: #10385f;
        }

        .receipt-btn.secondary {
            color: #40566d;
            border: 1px solid #dce3eb;
            background: #fff;
        }

        .receipt-btn.secondary:hover {
            background: #f3f6fa;
        }

        @media (max-width: 600px) {

            body {
                padding: 15px 10px;
            }

            .receipt {
                padding: 23px 18px;
            }

            .receipt-header {
                flex-direction: column;
            }

            .receipt-reference {
                text-align: left;
            }

            .receipt-row {
                gap: 12px;
            }

            .receipt-label,
            .receipt-value {
                font-size: 12px;
            }

            .receipt-total .receipt-value {
                font-size: 19px;
            }

        }

        @media print {

            body {
                padding: 0;
                background: #fff;
            }

            .receipt-container {
                max-width: 100%;
            }

            .receipt {
                border: none;
                border-radius: 0;
                box-shadow: none;
            }

            .receipt-actions {
                display: none;
            }

        }

    </style>

</head>

<body>

<div class="receipt-container">

    <div class="receipt">

        <!-- RECEIPT HEADER -->

        <div class="receipt-header">

            <div>

                <div class="brand">
                    LabNexa
                </div>

                <div class="brand-description">
                    Laboratory Equipment Reservation System
                </div>

                <h2 class="receipt-title">
                    Fine Payment Receipt
                </h2>

            </div>

            <div class="receipt-reference">

                <div class="receipt-reference-label">
                    Receipt Reference
                </div>

                <div class="receipt-reference-value">
                    <?= receiptEscape($paymentReference) ?>
                </div>

                <div class="payment-id">
                    Payment ID: #<?= (int)$receipt['PaymentId'] ?>
                </div>

            </div>

        </div>

        <!-- RECEIPT DETAILS -->

        <div class="receipt-details">

            <div class="receipt-row">

                <span class="receipt-label">
                    Received From
                </span>

                <span class="receipt-value">
                    <?= receiptEscape($fullName) ?>
                </span>

            </div>

            <div class="receipt-row">

                <span class="receipt-label">
                    Reservation ID
                </span>

                <span class="receipt-value">
                    #<?= (int)$receipt['ReservationId'] ?>
                </span>

            </div>

            <div class="receipt-row">

                <span class="receipt-label">
                    Equipment
                </span>

                <span class="receipt-value">
                    <?= receiptEscape($equipmentName) ?>
                </span>

            </div>

            <div class="receipt-row">

                <span class="receipt-label">
                    Payment Method
                </span>

                <span class="receipt-value">
                    <?= receiptEscape($receipt['PaymentMethod'] ?? '—') ?>
                </span>

            </div>

            <div class="receipt-row">

                <span class="receipt-label">
                    Payment Date
                </span>

                <span class="receipt-value">
                    <?= receiptEscape($paymentDate) ?>
                </span>

            </div>

            <div class="receipt-row">

                <span class="receipt-label">
                    Received By
                </span>

                <span class="receipt-value">
                    <?= receiptEscape($receivedBy) ?>
                </span>

            </div>

            <div class="receipt-row">

                <span class="receipt-label">
                    Notes
                </span>

                <span class="receipt-value">
                    <?= receiptEscape($notes) ?>
                </span>

            </div>

        </div>

        <!-- PAYMENT AMOUNT -->

        <div class="receipt-total">

            <div class="receipt-row">

                <span class="receipt-label">
                    Amount Received
                </span>

                <span class="receipt-value">
                    <?= receiptEscape($paymentAmount) ?>
                </span>

            </div>

        </div>

        <!-- RECEIPT FOOTER -->

        <div class="receipt-footer">

            This receipt confirms that the above payment was recorded in LabNexa.

            <br>

            Thank you.

        </div>

    </div>

    <!-- RECEIPT ACTIONS -->

    <div class="receipt-actions">

        <button
            type="button"
            class="receipt-btn"
            onclick="window.print()"
        >
            <i class="fas fa-print"></i>
            Print Receipt
        </button>

        <a
            href="fine_management.php"
            class="receipt-btn secondary"
        >
            Back to Fine management
        </a>

    </div>

</div>

</body>
</html>
