
<?php
session_start();

if (!isset($_SESSION['USERID'])) {
    header("Location: login.php");
    exit();
}

require_once '../function.php';

$db = dbConn();

$userId = $_SESSION['USERID'];

// Search and filter values
$search = trim($_GET['search'] ?? '');
$status = trim($_GET['status'] ?? '');

$allowedStatuses = [
    'Available',
    'Reserved',
    'Under Maintenance',
    'Unavailable'
];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

// Equipment statistics
$statsQuery = "
    SELECT
        COUNT(*) AS TotalEquipment,
        SUM(CASE WHEN AvailabilityStatus = 'Available' THEN 1 ELSE 0 END) AS AvailableEquipment,
        SUM(CASE WHEN AvailabilityStatus = 'Reserved' THEN 1 ELSE 0 END) AS ReservedEquipment,
        SUM(CASE WHEN AvailabilityStatus = 'Under Maintenance' THEN 1 ELSE 0 END) AS MaintenanceEquipment
    FROM equipment
";

$statsResult = $db->query($statsQuery);
$stats = $statsResult ? $statsResult->fetch_assoc() : [];

$totalEquipment = $stats['TotalEquipment'] ?? 0;
$availableEquipment = $stats['AvailableEquipment'] ?? 0;
$reservedEquipment = $stats['ReservedEquipment'] ?? 0;
$maintenanceEquipment = $stats['MaintenanceEquipment'] ?? 0;

// Retrieve equipment from database
$sql = "
    SELECT
        EquipmentId,
        SerialNumber,
        EquipmentName,
        Category,
        Description,
        EquipmentImage,
        AvailabilityStatus,
        Location
    FROM equipment
    WHERE (
        EquipmentName LIKE ?
        OR SerialNumber LIKE ?
        OR Category LIKE ?
    )
";

if ($status !== '') {
    $sql .= " AND AvailabilityStatus = ?";
}

$sql .= " ORDER BY EquipmentName ASC";

$stmt = $db->prepare($sql);

$searchValue = "%" . $search . "%";

if ($status !== '') {
    $stmt->bind_param(
        "ssss",
        $searchValue,
        $searchValue,
        $searchValue,
        $status
    );
} else {
    $stmt->bind_param(
        "sss",
        $searchValue,
        $searchValue,
        $searchValue
    );
}

$stmt->execute();
$result = $stmt->get_result();

$equipmentList = [];

while ($row = $result->fetch_assoc()) {
    $equipmentList[] = $row;
}

$stmt->close();

// Escape output safely
function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

include 'dashboard_header.php';
include 'dashboard_sidebar.php';
?>

<style>
    .equipment-page {
        padding: 25px;
    }

    .page-heading {
        margin-bottom: 25px;
    }

    .page-heading h2 {
        color: #102a43;
        font-weight: 700;
        font-size: 27px;
        margin-bottom: 7px;
    }

    .page-heading p {
        color: #71869d;
        margin: 0;
    }

    /* Statistics */
    .equipment-stat-card {
        background: #ffffff;
        border-radius: 13px;
        padding: 20px;
        height: 100%;
        box-shadow: 0 3px 15px rgba(16, 42, 67, 0.06);
        border: 1px solid #edf1f5;
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .equipment-stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 21px;
        flex-shrink: 0;
    }

    .stat-blue {
        background: #eaf2f9;
        color: #1769aa;
    }

    .stat-green {
        background: #e7f7ef;
        color: #16834a;
    }

    .stat-orange {
        background: #fff2df;
        color: #d98719;
    }

    .stat-red {
        background: #fdecec;
        color: #d9534f;
    }

    .equipment-stat-card h3 {
        font-size: 23px;
        color: #102a43;
        font-weight: 700;
        margin: 0;
    }

    .equipment-stat-card p {
        font-size: 13px;
        color: #71869d;
        margin: 3px 0 0;
    }

    /* Search section */
    .equipment-search-section {
        background: #ffffff;
        padding: 20px;
        border-radius: 13px;
        margin: 25px 0;
        box-shadow: 0 3px 15px rgba(16, 42, 67, 0.05);
        border: 1px solid #edf1f5;
    }

    .equipment-search-section .form-control,
    .equipment-search-section .form-select {
        min-height: 45px;
        border-radius: 8px;
        border-color: #dce5ed;
    }

    .equipment-search-section .form-control:focus,
    .equipment-search-section .form-select:focus {
        border-color: #1769aa;
        box-shadow: 0 0 0 3px rgba(23, 105, 170, 0.10);
    }

    .search-btn {
        background: #1769aa;
        color: #ffffff;
        border: none;
        border-radius: 8px;
        padding: 10px 22px;
        min-height: 45px;
        font-weight: 600;
    }

    .search-btn:hover {
        background: #123d73;
        color: #ffffff;
    }

    .reset-btn {
        min-height: 45px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 10px 18px;
        border-radius: 8px;
    }

    /* Equipment cards */
    .equipment-section-title {
        color: #102a43;
        font-size: 20px;
        font-weight: 700;
        margin-bottom: 18px;
    }

    .equipment-card {
        background: #ffffff;
        border: 1px solid #e8eef4;
        border-radius: 14px;
        overflow: hidden;
        height: 100%;
        box-shadow: 0 4px 15px rgba(16, 42, 67, 0.06);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .equipment-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 8px 22px rgba(16, 42, 67, 0.12);
    }

    .equipment-image-container {
        width: 100%;
        height: 210px;
        background: #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
    }

    .equipment-image {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .equipment-image-placeholder {
        color: #91a4b7;
        font-size: 55px;
    }

    .equipment-card-body {
        padding: 19px;
    }

    .equipment-card h5 {
        color: #102a43;
        font-size: 17px;
        font-weight: 700;
        margin-bottom: 7px;
    }

    .equipment-category {
        display: inline-block;
        background: #eaf2f9;
        color: #1769aa;
        padding: 5px 10px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
        margin-bottom: 12px;
    }

    .equipment-description {
        color: #71869d;
        font-size: 13px;
        line-height: 1.6;
        min-height: 42px;
        margin-bottom: 15px;
    }

    .equipment-info {
        border-top: 1px solid #edf1f5;
        padding-top: 12px;
        margin-top: 10px;
    }

    .equipment-info p {
        color: #536b82;
        font-size: 12px;
        margin-bottom: 7px;
    }

    .equipment-info i {
        color: #1769aa;
        width: 18px;
    }

    .equipment-status {
        display: inline-block;
        padding: 5px 10px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
    }

    .status-available {
        background: #e7f7ef;
        color: #16834a;
    }

    .status-reserved {
        background: #fff2df;
        color: #b87512;
    }

    .status-maintenance {
        background: #fdecec;
        color: #c0392b;
    }

    .status-unavailable {
        background: #edf0f3;
        color: #596b7c;
    }

    .equipment-card-footer {
        padding: 0 19px 19px;
    }

    .reserve-btn {
        width: 100%;
        background: #1769aa;
        color: #ffffff;
        border: none;
        border-radius: 8px;
        padding: 10px;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        display: block;
        text-align: center;
    }

    .reserve-btn:hover {
        background: #123d73;
        color: #ffffff;
    }

    .reserve-disabled {
        width: 100%;
        background: #e9eef3;
        color: #8293a3;
        border: none;
        border-radius: 8px;
        padding: 10px;
        font-size: 13px;
        font-weight: 600;
        cursor: not-allowed;
    }

    /* Empty state */
    .empty-equipment {
        background: #ffffff;
        border-radius: 13px;
        padding: 55px 20px;
        text-align: center;
        border: 1px solid #edf1f5;
    }

    .empty-equipment i {
        font-size: 55px;
        color: #a9bbcb;
        margin-bottom: 15px;
    }

    .empty-equipment h4 {
        color: #102a43;
        font-weight: 700;
    }

    .empty-equipment p {
        color: #71869d;
    }

    @media (max-width: 768px) {
        .equipment-page {
            padding: 15px;
        }

        .equipment-image-container {
            height: 190px;
        }
    }
</style>

<div class="equipment-page">

    <!-- Page heading -->
    <div class="page-heading">
        <h2>Browse Equipment</h2>
        <p>Explore laboratory equipment and check availability for your research.</p>
    </div>

    <!-- Equipment statistics -->
    <div class="row g-3">

        <div class="col-xl-3 col-md-6">
            <div class="equipment-stat-card">
                <div class="equipment-stat-icon stat-blue">
                    <i class="bi bi-tools"></i>
                </div>
                <div>
                    <h3><?= e($totalEquipment); ?></h3>
                    <p>Total Equipment</p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="equipment-stat-card">
                <div class="equipment-stat-icon stat-green">
                    <i class="bi bi-check-circle"></i>
                </div>
                <div>
                    <h3><?= e($availableEquipment); ?></h3>
                    <p>Available Equipment</p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="equipment-stat-card">
                <div class="equipment-stat-icon stat-orange">
                    <i class="bi bi-calendar-check"></i>
                </div>
                <div>
                    <h3><?= e($reservedEquipment); ?></h3>
                    <p>Reserved Equipment</p>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="equipment-stat-card">
                <div class="equipment-stat-icon stat-red">
                    <i class="bi bi-tools"></i>
                </div>
                <div>
                    <h3><?= e($maintenanceEquipment); ?></h3>
                    <p>Under Maintenance</p>
                </div>
            </div>
        </div>

    </div>

    <!-- Search and filter -->
    <div class="equipment-search-section">

        <form method="GET" action="browse_equipment.php">
            <div class="row g-3 align-items-end">

                <div class="col-lg-6">
                    <label class="form-label fw-semibold">Search Equipment</label>
                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search by equipment name, serial number or category..."
                        value="<?= e($search); ?>"
                    >
                </div>

                <div class="col-lg-3">
                    <label class="form-label fw-semibold">Availability</label>
                    <select name="status" class="form-select">
                        <option value="">All Equipment</option>
                        <?php foreach ($allowedStatuses as $option): ?>
                            <option
                                value="<?= e($option); ?>"
                                <?= ($status === $option) ? 'selected' : ''; ?>
                            >
                                <?= e($option); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-lg-3 d-flex gap-2">
                    <button type="submit" class="search-btn">
                        <i class="bi bi-search"></i> Search
                    </button>

                    <a href="browse_equipment.php" class="btn btn-outline-secondary reset-btn">
                        Reset
                    </a>
                </div>

            </div>
        </form>

    </div>

    <!-- Equipment cards -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="equipment-section-title mb-0">Available Laboratory Resources</h4>
        <span class="text-muted small">
            <?= count($equipmentList); ?> equipment item(s) found
        </span>
    </div>

    <?php if (count($equipmentList) > 0): ?>

        <div class="row g-4">

            <?php foreach ($equipmentList as $equipment): ?>

                <?php
                    $availability = $equipment['AvailabilityStatus'] ?? '';

                    $statusClass = 'status-unavailable';

                    if ($availability === 'Available') {
                        $statusClass = 'status-available';
                    } elseif ($availability === 'Reserved') {
                        $statusClass = 'status-reserved';
                    } elseif ($availability === 'Under Maintenance') {
                        $statusClass = 'status-maintenance';
                    }

                    $imagePath = trim($equipment['EquipmentImage'] ?? '');

                    if ($imagePath === '') {
                        $imagePath = 'assets/images/default-equipment.png';
                    }
                ?>

                <div class="col-xl-4 col-lg-6 col-md-6">

                    <div class="equipment-card">

                        <!-- Equipment photo -->
                        <div class="equipment-image-container">

                            <img
                                src="<?= e($imagePath); ?>"
                                alt="<?= e($equipment['EquipmentName']); ?>"
                                class="equipment-image"
                                onerror="this.onerror=null; this.src='assets/images/default-equipment.png';"
                            >

                        </div>

                        <!-- Equipment details -->
                        <div class="equipment-card-body">

                            <h5><?= e($equipment['EquipmentName']); ?></h5>

                            <span class="equipment-category">
                                <?= e($equipment['Category'] ?: 'General Equipment'); ?>
                            </span>

                            <p class="equipment-description">
                                <?= e($equipment['Description'] ?: 'No description available for this equipment.'); ?>
                            </p>

                            <div class="mb-3">
                                <span class="equipment-status <?= $statusClass; ?>">
                                    <?= e($availability); ?>
                                </span>
                            </div>

                            <div class="equipment-info">

                                <p>
                                    <i class="bi bi-upc-scan"></i>
                                    <strong>Serial No:</strong>
                                    <?= e($equipment['SerialNumber']); ?>
                                </p>

                                <p>
                                    <i class="bi bi-geo-alt"></i>
                                    <strong>Location:</strong>
                                    <?= e($equipment['Location'] ?: 'Not specified'); ?>
                                </p>

                            </div>

                        </div>

                        <!-- Reservation button -->
                        <div class="equipment-card-footer">

                            <?php if ($availability === 'Available'): ?>

                                <a
                                    href="add_reservation.php?equipment_id=<?= (int)$equipment['EquipmentId']; ?>"
                                    class="reserve-btn"
                                >
                                    <i class="bi bi-calendar-plus"></i>
                                    Reserve Equipment
                                </a>

                            <?php else: ?>

                                <button type="button" class="reserve-disabled" disabled>
                                    <?= $availability === 'Reserved'
                                        ? 'Currently Reserved'
                                        : 'Not Available for Reservation'; ?>
                                </button>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty-equipment">
            <i class="bi bi-search"></i>
            <h4>No Equipment Found</h4>
            <p>No equipment matches your search. Try another search term or filter.</p>

            <a href="browse_equipment.php" class="btn btn-primary">
                View All Equipment
            </a>
        </div>

    <?php endif; ?>

</div>

<?php
include 'dashboard_footer.php';
?>
