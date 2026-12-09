
<?php
session_start();

if (!isset($_SESSION['USERID'])) {
    header("Location: login.php");
    exit();
}

require_once '../function.php';

$db = dbConn();

$userId = $_SESSION['USERID'];

// Retrieve reservations belonging to the logged-in user
$sql = "
    SELECT
        r.ReservationId,
        r.ReservationDate,
        r.StartDate,
        r.EndDate,
        r.Purpose,
        r.Status,
        r.RequestedAt,
        e.EquipmentId,
        e.EquipmentName,
        e.SerialNumber,
        e.Category,
        e.EquipmentImage,
        e.Location
    FROM reservations r
    INNER JOIN equipment e
        ON r.EquipmentId = e.EquipmentId
    WHERE r.UserId = ?
    ORDER BY r.RequestedAt DESC
";

$stmt = $db->prepare($sql);
$stmt->bind_param("i", $userId);
$stmt->execute();

$result = $stmt->get_result();

$reservations = [];

while ($row = $result->fetch_assoc()) {
    $reservations[] = $row;
}

$stmt->close();

// Count reservation statuses
$totalReservations = count($reservations);
$pendingCount = 0;
$approvedCount = 0;
$rejectedCount = 0;
$completedCount = 0;

foreach ($reservations as $reservation) {
    switch ($reservation['Status']) {
        case 'Pending':
            $pendingCount++;
            break;

        case 'Approved':
            $approvedCount++;
            break;

        case 'Rejected':
            $rejectedCount++;
            break;

        case 'Returned':
            $completedCount++;
            break;
    }
}

// Safe output
function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Format dates
function formatDate($date)
{
    if (empty($date) || $date === '0000-00-00') {
        return 'Not specified';
    }

    return date('d M Y', strtotime($date));
}

// Status styling
function getStatusClass($status)
{
    switch ($status) {
        case 'Approved':
            return 'status-approved';

        case 'Pending':
            return 'status-pending';

        case 'Rejected':
            return 'status-rejected';

        case 'Cancelled':
            return 'status-cancelled';

        case 'Returned':
            return 'status-returned';

        case 'Overdue':
            return 'status-overdue';

        default:
            return 'status-default';
    }
}

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>
    .reservations-page {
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
    .reservation-stat-card {
        background: #ffffff;
        border: 1px solid #edf1f5;
        border-radius: 13px;
        padding: 18px;
        height: 100%;
        display: flex;
        align-items: center;
        gap: 14px;
        box-shadow: 0 3px 15px rgba(16, 42, 67, 0.05);
    }

    .stat-icon {
        width: 45px;
        height: 45px;
        border-radius: 11px;
        display: flex;
        justify-content: center;
        align-items: center;
        font-size: 20px;
        flex-shrink: 0;
    }

    .icon-blue {
        background: #eaf2f9;
        color: #1769aa;
    }

    .icon-orange {
        background: #fff2df;
        color: #d98719;
    }

    .icon-green {
        background: #e7f7ef;
        color: #16834a;
    }

    .icon-red {
        background: #fdecec;
        color: #d9534f;
    }

    .reservation-stat-card h3 {
        font-size: 23px;
        font-weight: 700;
        color: #102a43;
        margin: 0;
    }

    .reservation-stat-card p {
        color: #71869d;
        font-size: 12px;
        margin: 3px 0 0;
    }

    /* Reservation heading */
    .reservation-list-heading {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin: 28px 0 18px;
        flex-wrap: wrap;
        gap: 10px;
    }

    .reservation-list-heading h4 {
        color: #102a43;
        font-size: 20px;
        font-weight: 700;
        margin: 0;
    }

    .reservation-count {
        color: #71869d;
        font-size: 13px;
    }

    /* Reservation cards */
    .reservation-card {
        background: #ffffff;
        border: 1px solid #e8eef4;
        border-radius: 13px;
        overflow: hidden;
        height: 100%;
        box-shadow: 0 3px 15px rgba(16, 42, 67, 0.05);
        transition: 0.2s ease;
    }

    .reservation-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 7px 20px rgba(16, 42, 67, 0.10);
    }

    .reservation-image-container {
        height: 190px;
        background: #f1f5f9;
        overflow: hidden;
    }

    .reservation-image {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .reservation-card-body {
        padding: 18px;
    }

    .reservation-card-body h5 {
        color: #102a43;
        font-size: 17px;
        font-weight: 700;
        margin-bottom: 7px;
    }

    .reservation-category {
        display: inline-block;
        background: #eaf2f9;
        color: #1769aa;
        font-size: 11px;
        font-weight: 600;
        padding: 5px 10px;
        border-radius: 20px;
        margin-bottom: 13px;
    }

    .reservation-status {
        display: inline-block;
        padding: 5px 11px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
    }

    .status-approved {
        background: #e7f7ef;
        color: #16834a;
    }

    .status-pending {
        background: #fff2df;
        color: #b87512;
    }

    .status-rejected {
        background: #fdecec;
        color: #c0392b;
    }

    .status-cancelled {
        background: #edf0f3;
        color: #596b7c;
    }

    .status-returned {
        background: #eaf2f9;
        color: #1769aa;
    }

    .status-overdue {
        background: #fdecec;
        color: #c0392b;
    }

    .status-default {
        background: #edf0f3;
        color: #596b7c;
    }

    .reservation-details {
        border-top: 1px solid #edf1f5;
        margin-top: 13px;
        padding-top: 12px;
    }

    .reservation-details p {
        font-size: 12px;
        color: #536b82;
        margin-bottom: 9px;
        line-height: 1.5;
        overflow-wrap: anywhere;
    }

    .reservation-details i {
        color: #1769aa;
        width: 19px;
    }

    .reservation-purpose {
        background: #f6f9fc;
        padding: 10px;
        border-radius: 8px;
        margin-top: 10px;
        font-size: 12px;
        color: #536b82;
        line-height: 1.5;
    }

    .reservation-card-footer {
        padding: 0 18px 18px;
    }

    .view-reservation-btn {
        display: block;
        width: 100%;
        text-align: center;
        background: #1769aa;
        color: #ffffff;
        text-decoration: none;
        padding: 10px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
    }

    .view-reservation-btn:hover {
        background: #123d73;
        color: #ffffff;
    }

    /* Empty state */
    .empty-reservations {
        background: #ffffff;
        border: 1px solid #edf1f5;
        border-radius: 13px;
        padding: 55px 20px;
        text-align: center;
    }

    .empty-reservations i {
        font-size: 55px;
        color: #a9bbcb;
        margin-bottom: 15px;
    }

    .empty-reservations h4 {
        color: #102a43;
        font-weight: 700;
    }

    .empty-reservations p {
        color: #71869d;
        font-size: 14px;
    }

    .browse-btn {
        background: #1769aa;
        color: #ffffff;
        border: none;
        padding: 10px 20px;
        border-radius: 8px;
        text-decoration: none;
        display: inline-block;
        font-size: 13px;
        font-weight: 600;
    }

    .browse-btn:hover {
        background: #123d73;
        color: #ffffff;
    }

    @media (max-width: 768px) {
        .reservations-page {
            padding: 15px;
        }

        .reservation-image-container {
            height: 180px;
        }
    }
</style>

<div class="reservations-page">

    <!-- Page heading -->
    <div class="page-heading">
        <h2>My Reservations</h2>
        <p>View and manage your laboratory equipment reservations.</p>
    </div>

    <!-- Reservation statistics -->
    <div class="row g-3">

        <div class="col-xl-3 col-md-6">
            <div class="reservation-stat-card">
                <div class="stat-icon icon-blue">
                    <i class="bi bi-calendar-check"></i>
                </div>
                <div>
                    <h3><?= e($totalReservations); ?></h3>
                    <p>Total Reservations</p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="reservation-stat-card">
                <div class="stat-icon icon-orange">
                    <i class="bi bi-clock-history"></i>
                </div>
                <div>
                    <h3><?= e($pendingCount); ?></h3>
                    <p>Pending Requests</p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="reservation-stat-card">
                <div class="stat-icon icon-green">
                    <i class="bi bi-check-circle"></i>
                </div>
                <div>
                    <h3><?= e($approvedCount); ?></h3>
                    <p>Approved Reservations</p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="reservation-stat-card">
                <div class="stat-icon icon-red">
                    <i class="bi bi-x-circle"></i>
                </div>
                <div>
                    <h3><?= e($rejectedCount); ?></h3>
                    <p>Rejected Requests</p>
                </div>
            </div>
        </div>

    </div>

    <!-- Reservation list -->
    <div class="reservation-list-heading">
        <h4>My Equipment Reservations</h4>

        <span class="reservation-count">
            <?= count($reservations); ?> reservation(s) found
        </span>
    </div>

    <?php if (!empty($reservations)): ?>

        <div class="row g-4">

            <?php foreach ($reservations as $reservation): ?>

                <?php
                    $imagePath = trim($reservation['EquipmentImage'] ?? '');

                    if ($imagePath === '') {
                        $imagePath = 'assets/images/default-equipment.png';
                    }

                    $statusClass = getStatusClass($reservation['Status']);
                ?>

                <div class="col-xl-4 col-lg-6 col-md-6">

                    <div class="reservation-card">

                        <!-- Equipment image -->
                        <div class="reservation-image-container">

                            <img
                                src="<?= e($imagePath); ?>"
                                alt="<?= e($reservation['EquipmentName']); ?>"
                                class="reservation-image"
                                onerror="this.onerror=null; this.src='assets/images/default-equipment.png';"
                            >

                        </div>

                        <!-- Reservation information -->
                        <div class="reservation-card-body">

                            <h5>
                                <?= e($reservation['EquipmentName']); ?>
                            </h5>

                            <span class="reservation-category">
                                <?= e($reservation['Category'] ?: 'General Equipment'); ?>
                            </span>

                            <div class="mb-3">
                                <span class="reservation-status <?= $statusClass; ?>">
                                    <?= e($reservation['Status']); ?>
                                </span>
                            </div>

                            <div class="reservation-details">

                                <p>
                                    <i class="bi bi-hash"></i>
                                    <strong>Reservation ID:</strong>
                                    <?= e($reservation['ReservationId']); ?>
                                </p>

                                <p>
                                    <i class="bi bi-upc-scan"></i>
                                    <strong>Serial Number:</strong>
                                    <?= e($reservation['SerialNumber']); ?>
                                </p>

                                <p>
                                    <i class="bi bi-calendar-event"></i>
                                    <strong>Requested Date:</strong>
                                    <?= e(formatDate($reservation['ReservationDate'])); ?>
                                </p>

                                <p>
                                    <i class="bi bi-calendar-range"></i>
                                    <strong>Reservation Period:</strong>
                                    <?= e(formatDate($reservation['StartDate'])); ?>
                                    -
                                    <?= e(formatDate($reservation['EndDate'])); ?>
                                </p>

                                <p>
                                    <i class="bi bi-geo-alt"></i>
                                    <strong>Location:</strong>
                                    <?= e($reservation['Location'] ?: 'Not specified'); ?>
                                </p>

                                <?php if (!empty($reservation['Purpose'])): ?>
                                    <div class="reservation-purpose">
                                        <strong>
                                            <i class="bi bi-info-circle"></i>
                                            Research Purpose:
                                        </strong>
                                        <div>
                                            <?= nl2br(e($reservation['Purpose'])); ?>
                                        </div>
                                    </div>
                                <?php endif; ?>

                            </div>

                        </div>

                        <!-- View reservation -->
                        <div class="reservation-card-footer">

                            <a
                                href="reservation_details.php?id=<?= (int)$reservation['ReservationId']; ?>"
                                class="view-reservation-btn"
                            >
                                <i class="bi bi-eye"></i>
                                View Reservation
                            </a>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty-reservations">

            <i class="bi bi-calendar-x"></i>

            <h4>No Reservations Yet</h4>

            <p>
                You have not made any equipment reservations.
                Browse the available laboratory equipment to get started.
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
