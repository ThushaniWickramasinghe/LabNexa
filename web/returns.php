
<?php
session_start();

if (!isset($_SESSION['USERID'])) {
    header("Location: login.php");
    exit();
}

require_once '../function.php';

$db = dbConn();

$userId = $_SESSION['USERID'];

// Retrieve return and overdue records from the database
$sql = "
    SELECT
        r.ReservationId,
        r.StartDate,
        r.EndDate,
        r.ActualReturnDate,
        r.Status,
        e.EquipmentId,
        e.EquipmentName,
        e.SerialNumber,
        e.Category,
        e.EquipmentImage,
        e.Location,

        CASE
            WHEN r.ActualReturnDate IS NOT NULL
                 OR r.Status = 'Returned'
                THEN 'Returned'

            WHEN r.EndDate < CURDATE()
                 AND r.Status IN ('Approved', 'Overdue')
                THEN 'Overdue'

            ELSE r.Status
        END AS DisplayStatus,

        CASE
            WHEN r.ActualReturnDate IS NULL
                 AND r.Status <> 'Returned'
                 AND r.EndDate < CURDATE()
                THEN DATEDIFF(CURDATE(), r.EndDate)
            ELSE 0
        END AS OverdueDays,

        COALESCE(
            (
                SELECT SUM(
                    CASE
                        WHEN lf.FeeStatus IN ('Unpaid', 'Partially Paid')
                        THEN GREATEST(lf.TotalFee - lf.PaidAmount, 0)
                        ELSE 0
                    END
                )
                FROM late_fees lf
                WHERE lf.ReservationId = r.ReservationId
            ),
            0
        ) AS OutstandingFee

    FROM reservations r

    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId

    WHERE r.UserId = ?
      AND (
          r.Status IN ('Approved', 'Overdue', 'Returned')
          OR r.ActualReturnDate IS NOT NULL
      )

    ORDER BY
        CASE
            WHEN r.ActualReturnDate IS NULL
                 AND r.Status <> 'Returned'
                 AND r.EndDate < CURDATE()
                THEN 0
            ELSE 1
        END,
        r.EndDate ASC
";

$stmt = $db->prepare($sql);
$stmt->bind_param("i", $userId);
$stmt->execute();

$result = $stmt->get_result();

$returnRecords = [];

while ($row = $result->fetch_assoc()) {
    $returnRecords[] = $row;
}

$stmt->close();

// Calculate dashboard statistics
$totalRecords = count($returnRecords);
$overdueCount = 0;
$returnedCount = 0;
$activeCount = 0;
$totalOutstandingFees = 0;

foreach ($returnRecords as $record) {

    if ($record['DisplayStatus'] === 'Overdue') {
        $overdueCount++;
    } elseif ($record['DisplayStatus'] === 'Returned') {
        $returnedCount++;
    } else {
        $activeCount++;
    }

    $totalOutstandingFees += (float)$record['OutstandingFee'];
}

// Safe output
function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Date formatting
function formatDate($date)
{
    if (empty($date) || $date === '0000-00-00') {
        return 'Not returned yet';
    }

    return date('d M Y', strtotime($date));
}

// Status styling
function getReturnStatusClass($status)
{
    switch ($status) {
        case 'Returned':
            return 'status-returned';

        case 'Overdue':
            return 'status-overdue';

        case 'Approved':
            return 'status-active';

        default:
            return 'status-default';
    }
}

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>
    .returns-page {
        padding: 25px;
    }

    .page-heading {
        margin-bottom: 25px;
    }

    .page-heading h2 {
        color: #102a43;
        font-size: 27px;
        font-weight: 700;
        margin-bottom: 7px;
    }

    .page-heading p {
        color: #71869d;
        margin: 0;
    }

    /* Statistics */
    .return-stat-card {
        background: #ffffff;
        border: 1px solid #edf1f5;
        border-radius: 13px;
        padding: 19px;
        height: 100%;
        display: flex;
        align-items: center;
        gap: 14px;
        box-shadow: 0 3px 15px rgba(16, 42, 67, 0.05);
    }

    .return-stat-icon {
        width: 47px;
        height: 47px;
        border-radius: 11px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 21px;
        flex-shrink: 0;
    }

    .icon-blue {
        background: #eaf2f9;
        color: #1769aa;
    }

    .icon-green {
        background: #e7f7ef;
        color: #16834a;
    }

    .icon-red {
        background: #fdecec;
        color: #c0392b;
    }

    .icon-orange {
        background: #fff2df;
        color: #d98719;
    }

    .return-stat-card h3 {
        color: #102a43;
        font-size: 22px;
        font-weight: 700;
        margin: 0;
    }

    .return-stat-card p {
        color: #71869d;
        font-size: 12px;
        margin: 3px 0 0;
    }

    /* Section heading */
    .return-section-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        margin: 28px 0 18px;
    }

    .return-section-heading h4 {
        color: #102a43;
        font-size: 20px;
        font-weight: 700;
        margin: 0;
    }

    .return-section-heading span {
        color: #71869d;
        font-size: 13px;
    }

    /* Return cards */
    .return-card {
        background: #ffffff;
        border: 1px solid #e8eef4;
        border-radius: 14px;
        overflow: hidden;
        height: 100%;
        box-shadow: 0 3px 15px rgba(16, 42, 67, 0.05);
        transition: 0.2s ease;
    }

    .return-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 7px 20px rgba(16, 42, 67, 0.10);
    }

    .return-image-container {
        height: 195px;
        background: #f1f5f9;
        overflow: hidden;
    }

    .return-image {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .return-card-body {
        padding: 19px;
    }

    .return-card-body h5 {
        color: #102a43;
        font-size: 17px;
        font-weight: 700;
        margin-bottom: 8px;
    }

    .return-category {
        display: inline-block;
        background: #eaf2f9;
        color: #1769aa;
        font-size: 11px;
        font-weight: 600;
        padding: 5px 10px;
        border-radius: 20px;
        margin-bottom: 13px;
    }

    /* Status badges */
    .return-status {
        display: inline-block;
        padding: 6px 11px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
    }

    .status-returned {
        background: #e7f7ef;
        color: #16834a;
    }

    .status-overdue {
        background: #fdecec;
        color: #c0392b;
    }

    .status-active {
        background: #eaf2f9;
        color: #1769aa;
    }

    .status-default {
        background: #edf0f3;
        color: #596b7c;
    }

    /* Details */
    .return-details {
        border-top: 1px solid #edf1f5;
        padding-top: 13px;
        margin-top: 13px;
    }

    .return-details p {
        color: #536b82;
        font-size: 12px;
        margin-bottom: 9px;
        line-height: 1.5;
    }

    .return-details i {
        color: #1769aa;
        width: 19px;
    }

    /* Overdue information */
    .overdue-information {
        background: #fff4f2;
        border: 1px solid #f9d7d2;
        border-radius: 9px;
        padding: 12px;
        margin-top: 13px;
    }

    .overdue-information p {
        color: #b33b30;
        font-size: 12px;
        margin: 0 0 5px;
    }

    .overdue-information strong {
        font-size: 14px;
    }

    /* Returned information */
    .returned-information {
        background: #eff9f3;
        border: 1px solid #d4eddd;
        border-radius: 9px;
        padding: 12px;
        margin-top: 13px;
        color: #16834a;
        font-size: 12px;
    }

    /* Fee information */
    .fee-information {
        display: flex;
        justify-content: space-between;
        gap: 10px;
        background: #f3f7fb;
        padding: 11px;
        border-radius: 8px;
        margin-top: 12px;
        color: #536b82;
        font-size: 12px;
    }

    .fee-information strong {
        color: #102a43;
    }

    .return-card-footer {
        padding: 0 19px 19px;
    }

    .view-details-btn {
        display: block;
        width: 100%;
        background: #1769aa;
        color: #ffffff;
        text-align: center;
        text-decoration: none;
        border-radius: 8px;
        padding: 10px;
        font-size: 13px;
        font-weight: 600;
    }

    .view-details-btn:hover {
        background: #123d73;
        color: #ffffff;
    }

    /* Empty state */
    .empty-returns {
        background: #ffffff;
        border: 1px solid #edf1f5;
        border-radius: 13px;
        text-align: center;
        padding: 55px 20px;
    }

    .empty-returns i {
        color: #a9bbcb;
        font-size: 55px;
        margin-bottom: 15px;
    }

    .empty-returns h4 {
        color: #102a43;
        font-weight: 700;
    }

    .empty-returns p {
        color: #71869d;
        font-size: 14px;
    }

    .browse-btn {
        display: inline-block;
        background: #1769aa;
        color: #ffffff;
        padding: 10px 20px;
        border-radius: 8px;
        text-decoration: none;
        font-size: 13px;
        font-weight: 600;
    }

    .browse-btn:hover {
        background: #123d73;
        color: #ffffff;
    }

    @media (max-width: 768px) {
        .returns-page {
            padding: 15px;
        }

        .return-image-container {
            height: 180px;
        }
    }
</style>

<div class="returns-page">

    <!-- Page heading -->
    <div class="page-heading">
        <h2>Returns & Overdue</h2>
        <p>Track your equipment returns, expected return dates and overdue records.</p>
    </div>

    <!-- Statistics -->
    <div class="row g-3">

        <div class="col-xl-3 col-md-6">
            <div class="return-stat-card">
                <div class="return-stat-icon icon-blue">
                    <i class="bi bi-clipboard-check"></i>
                </div>
                <div>
                    <h3><?= e($totalRecords); ?></h3>
                    <p>Total Return Records</p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="return-stat-card">
                <div class="return-stat-icon icon-green">
                    <i class="bi bi-check-circle"></i>
                </div>
                <div>
                    <h3><?= e($returnedCount); ?></h3>
                    <p>Returned Equipment</p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="return-stat-card">
                <div class="return-stat-icon icon-red">
                    <i class="bi bi-exclamation-circle"></i>
                </div>
                <div>
                    <h3><?= e($overdueCount); ?></h3>
                    <p>Overdue Equipment</p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="return-stat-card">
                <div class="return-stat-icon icon-orange">
                    <i class="bi bi-cash-stack"></i>
                </div>
                <div>
                    <h3>Rs. <?= number_format($totalOutstandingFees, 2); ?></h3>
                    <p>Outstanding Late Fees</p>
                </div>
            </div>
        </div>

    </div>

    <!-- Return records -->
    <div class="return-section-heading">

        <h4>Equipment Return Records</h4>

        <span>
            <?= count($returnRecords); ?> record(s) found
        </span>

    </div>

    <?php if (!empty($returnRecords)): ?>

        <div class="row g-4">

            <?php foreach ($returnRecords as $record): ?>

                <?php
                    $imagePath = trim($record['EquipmentImage'] ?? '');

                    if ($imagePath === '') {
                        $imagePath = 'assets/images/default-equipment.png';
                    }

                    $displayStatus = $record['DisplayStatus'];
                    $statusClass = getReturnStatusClass($displayStatus);
                ?>

                <div class="col-xl-4 col-lg-6 col-md-6">

                    <div class="return-card">

                        <!-- Equipment image -->
                        <div class="return-image-container">

                            <img
                                src="<?= e($imagePath); ?>"
                                alt="<?= e($record['EquipmentName']); ?>"
                                class="return-image"
                                onerror="this.onerror=null; this.src='assets/images/default-equipment.png';"
                            >

                        </div>

                        <!-- Equipment information -->
                        <div class="return-card-body">

                            <h5>
                                <?= e($record['EquipmentName']); ?>
                            </h5>

                            <span class="return-category">
                                <?= e($record['Category'] ?: 'General Equipment'); ?>
                            </span>

                            <div class="mb-3">
                                <span class="return-status <?= $statusClass; ?>">
                                    <?= e($displayStatus); ?>
                                </span>
                            </div>

                            <div class="return-details">

                                <p>
                                    <i class="bi bi-hash"></i>
                                    <strong>Reservation ID:</strong>
                                    <?= e($record['ReservationId']); ?>
                                </p>

                                <p>
                                    <i class="bi bi-upc-scan"></i>
                                    <strong>Serial Number:</strong>
                                    <?= e($record['SerialNumber']); ?>
                                </p>

                                <p>
                                    <i class="bi bi-calendar-event"></i>
                                    <strong>Borrowed From:</strong>
                                    <?= e(formatDate($record['StartDate'])); ?>
                                </p>

                                <p>
                                    <i class="bi bi-calendar-check"></i>
                                    <strong>Expected Return:</strong>
                                    <?= e(formatDate($record['EndDate'])); ?>
                                </p>

                                <p>
                                    <i class="bi bi-geo-alt"></i>
                                    <strong>Location:</strong>
                                    <?= e($record['Location'] ?: 'Not specified'); ?>
                                </p>

                                <?php if ($displayStatus === 'Overdue'): ?>

                                    <div class="overdue-information">

                                        <p>
                                            <i class="bi bi-exclamation-triangle"></i>
                                            <strong>Overdue Return</strong>
                                        </p>

                                        <p>
                                            <strong>
                                                <?= (int)$record['OverdueDays']; ?>
                                                day(s) overdue
                                            </strong>
                                        </p>

                                        <p>
                                            Please return this equipment as soon as possible.
                                        </p>

                                    </div>

                                <?php elseif ($displayStatus === 'Returned'): ?>

                                    <div class="returned-information">

                                        <i class="bi bi-check-circle"></i>

                                        <strong> Equipment Returned</strong>

                                        <p class="mb-0 mt-2">
                                            Actual Return Date:
                                            <?= e(formatDate($record['ActualReturnDate'])); ?>
                                        </p>

                                    </div>

                                <?php else: ?>

                                    <div class="returned-information">
                                        <i class="bi bi-clock"></i>
                                        <strong>Awaiting Return</strong>
                                        <p class="mb-0 mt-2">
                                            Please return the equipment by the expected return date.
                                        </p>
                                    </div>

                                <?php endif; ?>

                                <?php if ((float)$record['OutstandingFee'] > 0): ?>

                                    <div class="fee-information">

                                        <span>
                                            <i class="bi bi-cash-coin"></i>
                                            Outstanding Late Fee
                                        </span>

                                        <strong>
                                            Rs. <?= number_format(
                                                (float)$record['OutstandingFee'],
                                                2
                                            ); ?>
                                        </strong>

                                    </div>

                                <?php endif; ?>

                            </div>

                        </div>

                        <!-- Details button -->
                        <div class="return-card-footer">

                            <a
                                href="reservation_details.php?id=<?= (int)$record['ReservationId']; ?>"
                                class="view-details-btn"
                            >
                                <i class="bi bi-eye"></i>
                                View Reservation Details
                            </a>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty-returns">

            <i class="bi bi-box-seam"></i>

            <h4>No Return Records</h4>

            <p>
                You currently have no approved equipment reservations
                or overdue return records.
            </p>

            <a href="browse_equipment.php" class="browse-btn">
                <i class="bi bi-search"></i>
                Browse Equipment
            </a>

        </div>

    <?php endif; ?>

</div>

<?php
include 'dashboard_footer.php';
?>
