
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Equipment Management';
$activePage = 'equipment';

/* ---------------------------------
  CSRF TOKEN
--------------------------------- */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* ---------------------------------
  HANDLE POST ACTIONS
--------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $_SESSION['equipment_message'] = [
            'type' => 'error',
            'text' => 'Invalid security token. Please try again.'
        ];

        header('Location: manage.php');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $equipmentId = filter_var(
        $_POST['equipment_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    if (!$equipmentId || $equipmentId <= 0) {
        $_SESSION['equipment_message'] = [
            'type' => 'error',
            'text' => 'Invalid equipment ID.'
        ];

        header('Location: manage.php');
        exit;
    }

    /* ACTIVATE / DEACTIVATE */
    if ($action === 'toggle_status') {

        $newStatus = $_POST['new_status'] ?? '';

        if (!in_array($newStatus, ['Available', 'Unavailable'], true)) {

            $_SESSION['equipment_message'] = [
                'type' => 'error',
                'text' => 'Invalid equipment status.'
            ];
        } else {

            $stmt = $db->prepare("
                UPDATE equipment
                SET AvailabilityStatus = ?
                WHERE EquipmentId = ?
                AND AvailabilityStatus IN ('Available', 'Unavailable')
            ");

            $stmt->bind_param('si', $newStatus, $equipmentId);
            $stmt->execute();

            if ($stmt->affected_rows > 0) {
                $_SESSION['equipment_message'] = [
                    'type' => 'success',
                    'text' => 'Equipment status updated successfully.'
                ];
            } else {
                $_SESSION['equipment_message'] = [
                    'type' => 'error',
                    'text' => 'Equipment status could not be updated.'
                ];
            }

            $stmt->close();
        }

    /* DELETE EQUIPMENT */
    } elseif ($action === 'delete') {

        $stmt = $db->prepare("
            SELECT EquipmentImage
            FROM equipment
            WHERE EquipmentId = ?
        ");

        $stmt->bind_param('i', $equipmentId);
        $stmt->execute();

        $equipment = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$equipment) {

            $_SESSION['equipment_message'] = [
                'type' => 'error',
                'text' => 'Equipment not found.'
            ];
        } else {

            try {

                $deleteStmt = $db->prepare("
                    DELETE FROM equipment
                    WHERE EquipmentId = ?
                ");

                $deleteStmt->bind_param('i', $equipmentId);
                $deleteStmt->execute();

                $deleted = $deleteStmt->affected_rows > 0;
                $deleteStmt->close();

                if ($deleted) {

                    if (!empty($equipment['EquipmentImage'])) {

                        $imagePath = __DIR__ . '/../uploads/equipment/' .
                            basename($equipment['EquipmentImage']);

                        if (is_file($imagePath)) {
                            unlink($imagePath);
                        }
                    }

                    $_SESSION['equipment_message'] = [
                        'type' => 'success',
                        'text' => 'Equipment deleted successfully.'
                    ];
                } else {

                    $_SESSION['equipment_message'] = [
                        'type' => 'error',
                        'text' => 'Unable to delete this equipment.'
                    ];
                }

            } catch (mysqli_sql_exception $e) {

                $_SESSION['equipment_message'] = [
                    'type' => 'error',
                    'text' => 'Unable to delete this equipment because it may be linked to existing reservations.'
                ];
            }
        }

    } else {

        $_SESSION['equipment_message'] = [
            'type' => 'error',
            'text' => 'Invalid action.'
        ];
    }

    header('Location: manage.php');
    exit;
}


/* ---------------------------------
  FLASH MESSAGE
--------------------------------- */
$message = $_SESSION['equipment_message'] ?? null;
unset($_SESSION['equipment_message']);


/* ---------------------------------
  SEARCH AND FILTER VALUES
--------------------------------- */
$search = trim($_GET['search'] ?? '');
$categoryFilter = trim($_GET['category'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$allowedStatuses = [
    '',
    'Available',
    'Unavailable',
    'Under Maintenance'
];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}


/* ---------------------------------
  CATEGORY OPTIONS
--------------------------------- */
$categories = [];

$categoryResult = $db->query("
    SELECT DISTINCT Category
    FROM equipment
    WHERE Category IS NOT NULL
    AND Category <> ''
    ORDER BY Category ASC
");

while ($row = $categoryResult->fetch_assoc()) {
    $categories[] = $row['Category'];
}


/* ---------------------------------
  EQUIPMENT STATISTICS
--------------------------------- */
$statsResult = $db->query("
    SELECT
        COUNT(*) AS total,
        SUM(AvailabilityStatus = 'Available') AS available,
        SUM(AvailabilityStatus = 'Reserved') AS reserved,
        SUM(AvailabilityStatus = 'Unavailable') AS unavailable,
        SUM(AvailabilityStatus = 'Under Maintenance') AS maintenance
    FROM equipment
");

$stats = $statsResult ? $statsResult->fetch_assoc() : [
    'total' => 0,
    'available' => 0,
    'reserved' => 0,
    'unavailable' => 0,
    'maintenance' => 0
];


/* ---------------------------------
  TAB COUNTS
--------------------------------- */
$tabCountsResult = $db->query("
    SELECT
        COUNT(*) AS all_count,
        SUM(AvailabilityStatus = 'Available') AS available_count,
        SUM(AvailabilityStatus = 'Unavailable') AS unavailable_count,
        SUM(AvailabilityStatus = 'Under Maintenance') AS maintenance_count
    FROM equipment
");

$tabCounts = $tabCountsResult
    ? $tabCountsResult->fetch_assoc()
    : [
        'all_count' => 0,
        'available_count' => 0,
        'unavailable_count' => 0,
        'maintenance_count' => 0
    ];


/* ---------------------------------
  FETCH EQUIPMENT
--------------------------------- */
$sql = "
    SELECT
        EquipmentId,
        SerialNumber,
        EquipmentName,
        Category,
        Description,
        EquipmentImage,
        AvailabilityStatus
    FROM equipment
    WHERE 1 = 1
";

$params = [];
$types = '';

if ($search !== '') {

    $sql .= "
        AND (
            EquipmentName LIKE ?
            OR SerialNumber LIKE ?
            OR Category LIKE ?
        )
    ";

    $searchTerm = '%' . $search . '%';

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;

    $types .= 'sss';
}

if ($categoryFilter !== '') {

    $sql .= " AND Category = ?";

    $params[] = $categoryFilter;
    $types .= 's';
}

if ($statusFilter !== '') {

    $sql .= " AND AvailabilityStatus = ?";

    $params[] = $statusFilter;
    $types .= 's';
}

$sql .= " ORDER BY EquipmentId DESC";

$stmt = $db->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$equipmentResult = $stmt->get_result();


/* ---------------------------------
  TAB URL GENERATOR
--------------------------------- */
function equipmentTabUrl($status, $search, $category)
{
    $params = [];

    if ($search !== '') {
        $params['search'] = $search;
    }

    if ($category !== '') {
        $params['category'] = $category;
    }

    if ($status !== '') {
        $params['status'] = $status;
    }

    return 'manage.php' . (!empty($params)
        ? '?' . http_build_query($params)
        : '');
}


/* ---------------------------------
  PAGE CONTENT
--------------------------------- */
ob_start();
?>

<style>

/* ---------------------------------
   PAGE HEADING
--------------------------------- */
.equipment-page-title {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.equipment-page-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 24px;
}


/* ---------------------------------
   STAT CARDS
--------------------------------- */
.equipment-stat-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 21px;
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.equipment-stat-card h3 {
    color: #102a43;
    font-size: 27px;
    font-weight: 700;
    margin-bottom: 4px;
}

.equipment-stat-card p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.equipment-stat-icon {
    height: 48px;
    width: 48px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
}


/* ---------------------------------
   SEARCH AND FILTERS
--------------------------------- */
.equipment-filter-toolbar {
    width: 100%;
    max-width: 470px;
    margin-left: auto;
}

.equipment-filter-toolbar .form-control {
    height: 40px;
    font-size: 12px;
    border-color: #dce6f0;
    box-shadow: none;
}

.equipment-filter-toolbar .input-group-text {
    background: #fff;
    color: #71869d;
    border-color: #dce6f0;
}

.equipment-filter-icon-btn {
    width: 40px;
    height: 40px;
    border: 1px solid #dce6f0;
    border-radius: 8px;
    background: #fff;
    color: #52677d;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    text-decoration: none;
    cursor: pointer;
}

.equipment-filter-icon-btn:hover,
.equipment-filter-icon-btn[aria-expanded="true"] {
    background: #f0f5fb;
    color: #1769aa;
    border-color: #b9cfe3;
}

.equipment-filter-panel {
    margin-top: 13px;
    padding: 15px;
    background: #f8fafc;
    border: 1px solid #e5edf5;
    border-radius: 9px;
}

.equipment-filter-panel .form-label {
    color: #52677d;
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 6px;
}

.equipment-filter-panel .form-select {
    height: 39px;
    font-size: 12px;
    border-color: #dce6f0;
    box-shadow: none;
}

.equipment-filter-panel .btn {
    height: 39px;
    font-size: 12px;
}


/* ---------------------------------
   STATUS TABS - NO SCROLLING
--------------------------------- */
.equipment-status-tabs {
    display: flex;
    align-items: center;
    gap: 25px;
    border-bottom: 1px solid #e9eff5;
    margin-top: 22px;
    overflow: visible;
    white-space: normal;
    flex-wrap: wrap;
}

.equipment-status-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 11px 2px;
    margin-bottom: -1px;
    color: #71869d;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    border-bottom: 2px solid transparent;
    transition: all .2s ease;
}

.equipment-status-tab:hover {
    color: #1769aa;
}

.equipment-status-tab.active {
    color: #1769aa;
    border-bottom-color: #1769aa;
}

.equipment-tab-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 21px;
    height: 20px;
    padding: 0 6px;
    border-radius: 12px;
    background: #f0f4f8;
    color: #71869d;
    font-size: 10px;
    font-weight: 600;
}

.equipment-status-tab.active .equipment-tab-count {
    background: #e8f2fc;
    color: #1769aa;
}


/* ---------------------------------
   TABLE CARD
--------------------------------- */
.equipment-table-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.equipment-table-title {
    font-size: 16px;
    font-weight: 700;
    color: #102a43;
}

.equipment-table {
    margin-top: 18px;
    width: 100%;
}

.equipment-table thead th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    padding: 14px 12px;
    white-space: nowrap;
    border-bottom: 1px solid #e9eff5;
}

.equipment-table tbody td {
    padding: 13px 12px;
    vertical-align: middle;
    font-size: 12px;
    color: #294766;
}


/* ---------------------------------
   EQUIPMENT IMAGE
--------------------------------- */
.equipment-avatar {
    height: 42px;
    width: 42px;
    flex: 0 0 42px;
    border-radius: 8px;
    background: #eaf2f9;
    color: #1769aa;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-right: 10px;
    overflow: hidden;
}

.equipment-avatar img {
    height: 100%;
    width: 100%;
    object-fit: cover;
}

.equipment-name {
    color: #102a43;
    font-weight: 600;
    font-size: 12px;
}

.equipment-description {
    color: #8798a9;
    font-size: 10px;
    margin-top: 3px;
    max-width: 230px;
}


/* ---------------------------------
   CATEGORY
--------------------------------- */
.equipment-category {
    color: #52677d;
    font-size: 12px;
}


/* ---------------------------------
   STATUS BADGES
--------------------------------- */
.equipment-status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.status-available {
    color: #168052;
    background: #e4f5ed;
}

.status-reserved {
    color: #1769aa;
    background: #e8f2fc;
}

.status-unavailable {
    color: #b77908;
    background: #fff4df;
}

.status-maintenance {
    color: #a66b00;
    background: #fff4d6;
}


/* ---------------------------------
   ACTION BUTTONS
--------------------------------- */
.equipment-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border: 1px solid #e5edf5;
    border-radius: 7px;
    background: #fff;
    color: #52677d;
    text-decoration: none;
    cursor: pointer;
}

.equipment-action:hover {
    background: #f5f8fc;
    color: #1769aa;
}

.user-add-btn {
    min-height: 39px;
    padding: 9px 17px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
    background-color: #245f87;
    border-color: #245f87;
}

.user-add-btn:hover {
    background-color: #194b6e;
    border-color: #194b6e;
}

.equipment-action.activate {
    color: #16834a;
}

.equipment-action.deactivate {
    color: #d64545;
}

.equipment-action-form {
    display: inline-block;
    margin: 0 2px;
}


/* ---------------------------------
   EMPTY TABLE
--------------------------------- */
.equipment-empty {
    text-align: center;
    padding: 45px 15px !important;
    color: #8798a9 !important;
}


/* ---------------------------------
   RESPONSIVE
--------------------------------- */
@media (max-width: 768px) {

    .equipment-table-card {
        padding: 15px;
    }

    .equipment-filter-toolbar {
        max-width: 100%;
        margin-top: 15px;
    }

    .equipment-stat-card {
        padding: 15px;
    }

    .equipment-stat-card h3 {
        font-size: 23px;
    }

    .equipment-status-tabs {
        gap: 18px;
    }

    .equipment-status-tab {
        font-size: 11px;
    }

    .equipment-table {
        font-size: 11px;
    }

    .equipment-table thead th,
    .equipment-table tbody td {
        padding: 10px 7px;
    }
}

</style>


<!-- PAGE HEADING -->
<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

    <div>
        <h3 class="equipment-page-title">Equipment Management</h3>

        <p class="equipment-page-description">
            View, add and manage laboratory equipment.
        </p>
    </div>

    <div class="d-flex align-items-center gap-2 ms-auto">
        <a href="../dashboard.php"
           class="btn btn-primary"
           style="
               background-color: #245f87;
               border-color: #245f87;
               border-radius: 7px;
               font-size: 12px;
               font-weight: 600;
               padding: 9px 17px;
               text-decoration: none;
           ">
            <i class="fas fa-home me-2"></i>
            Home
        </a>

        <a href="add.php" class="btn btn-primary user-add-btn">
            <i class="fas fa-user-plus me-2"></i>
            Add New Equipment
        </a>
    </div>

</div>


<!-- FLASH MESSAGE -->
<?php if ($message): ?>

    <div class="alert alert-<?= $message['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show">

        <?= htmlspecialchars($message['text']) ?>

        <button type="button"
                class="btn-close"
                data-bs-dismiss="alert"></button>

    </div>

<?php endif; ?>


<!-- EQUIPMENT STATISTICS -->
<div class="row">

    <div class="col-lg col-md-4 col-6">
        <div class="equipment-stat-card">
            <div>
                <h3><?= number_format((int) ($stats['total'] ?? 0)) ?></h3>
                <p>Total Equipment</p>
            </div>

            <div class="equipment-stat-icon"
                 style="background:#eaf2ff;color:#1769aa;">
                <i class="fas fa-microscope"></i>
            </div>
        </div>
    </div>

    <div class="col-lg col-md-4 col-6">
        <div class="equipment-stat-card">
            <div>
                <h3><?= number_format((int) ($stats['available'] ?? 0)) ?></h3>
                <p>Available</p>
            </div>

            <div class="equipment-stat-icon"
                 style="background:#e7f7ef;color:#15966b;">
                <i class="fas fa-check-circle"></i>
            </div>
        </div>
    </div>

    <div class="col-lg col-md-4 col-6">
        <div class="equipment-stat-card">
            <div>
                <h3><?= number_format((int) ($stats['reserved'] ?? 0)) ?></h3>
                <p>Reserved</p>
            </div>

            <div class="equipment-stat-icon"
                 style="background:#eaf2ff;color:#1769aa;">
                <i class="fas fa-calendar-check"></i>
            </div>
        </div>
    </div>

    <div class="col-lg col-md-4 col-6">
        <div class="equipment-stat-card">
            <div>
                <h3><?= number_format((int) ($stats['unavailable'] ?? 0)) ?></h3>
                <p>Unavailable</p>
            </div>

            <div class="equipment-stat-icon"
                 style="background:#fff2e6;color:#d9822b;">
                <i class="fas fa-ban"></i>
            </div>
        </div>
    </div>

    <div class="col-lg col-md-4 col-6">
        <div class="equipment-stat-card">
            <div>
                <h3><?= number_format((int) ($stats['maintenance'] ?? 0)) ?></h3>
                <p>Under Maintenance</p>
            </div>

            <div class="equipment-stat-icon"
                 style="background:#fff4d6;color:#a66b00;">
                <i class="fas fa-tools"></i>
            </div>
        </div>
    </div>

</div>


<!-- EQUIPMENT TABLE CARD -->
<div class="equipment-table-card">

    <div class="d-flex flex-wrap justify-content-between align-items-center">

        <div>
            <h5 class="equipment-table-title mb-1">
                Laboratory Equipment
            </h5>

            <small class="text-muted">
                Equipment details and availability
            </small>
        </div>


        <!-- SEARCH AND FILTERS -->
        <form method="GET"
              action="manage.php"
              class="equipment-filter-toolbar">

            <input type="hidden"
                   name="status"
                   value="<?= htmlspecialchars($statusFilter) ?>">

            <div class="d-flex align-items-center gap-2">

                <div class="input-group flex-grow-1">

                    <span class="input-group-text">
                        <i class="fas fa-search"></i>
                    </span>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search equipment..."
                        value="<?= htmlspecialchars($search) ?>"
                        aria-label="Search equipment"
                    >

                </div>

                <button
                    type="button"
                    class="equipment-filter-icon-btn"
                    id="equipmentFilterToggle"
                    aria-label="Show filters"
                    aria-expanded="<?= $categoryFilter !== '' ? 'true' : 'false' ?>"
                    title="Filter equipment"
                >
                    <i class="fas fa-sliders-h"></i>
                </button>

                <a
                    href="manage.php"
                    class="equipment-filter-icon-btn"
                    aria-label="Clear search and filters"
                    title="Clear search and filters"
                >
                    <i class="fas fa-redo-alt"></i>
                </a>

            </div>


            <!-- FILTER PANEL -->
            <div
                class="equipment-filter-panel"
                id="equipmentFilterPanel"
                style="display: <?= $categoryFilter !== '' ? 'block' : 'none' ?>;"
            >

                <div class="row g-3 align-items-end">

                    <div class="col-md-10">

                        <label for="categoryFilter" class="form-label">
                            Equipment Category
                        </label>

                        <select
                            name="category"
                            id="categoryFilter"
                            class="form-select"
                        >

                            <option value="">All Categories</option>

                            <?php foreach ($categories as $category): ?>

                                <option
                                    value="<?= htmlspecialchars($category) ?>"
                                    <?= $categoryFilter === $category ? 'selected' : '' ?>
                                >
                                    <?= htmlspecialchars($category) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-2 d-grid">

                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter me-1"></i>
                            Filter
                        </button>

                    </div>

                </div>

            </div>

        </form>

    </div>


    <!-- STATUS TABS -->
    <div class="equipment-status-tabs">

        <a href="<?= htmlspecialchars(equipmentTabUrl('', $search, $categoryFilter)) ?>"
           class="equipment-status-tab <?= $statusFilter === '' ? 'active' : '' ?>">

            All

            <span class="equipment-tab-count">
                <?= number_format((int) ($tabCounts['all_count'] ?? 0)) ?>
            </span>

        </a>


        <a href="<?= htmlspecialchars(equipmentTabUrl('Available', $search, $categoryFilter)) ?>"
           class="equipment-status-tab <?= $statusFilter === 'Available' ? 'active' : '' ?>">

            Available

            <span class="equipment-tab-count">
                <?= number_format((int) ($tabCounts['available_count'] ?? 0)) ?>
            </span>

        </a>


        <a href="<?= htmlspecialchars(equipmentTabUrl('Unavailable', $search, $categoryFilter)) ?>"
           class="equipment-status-tab <?= $statusFilter === 'Unavailable' ? 'active' : '' ?>">

            Unavailable

            <span class="equipment-tab-count">
                <?= number_format((int) ($tabCounts['unavailable_count'] ?? 0)) ?>
            </span>

        </a>


        <a href="<?= htmlspecialchars(equipmentTabUrl('Under Maintenance', $search, $categoryFilter)) ?>"
           class="equipment-status-tab <?= $statusFilter === 'Under Maintenance' ? 'active' : '' ?>">

            Under Maintenance

            <span class="equipment-tab-count">
                <?= number_format((int) ($tabCounts['maintenance_count'] ?? 0)) ?>
            </span>

        </a>

    </div>


    <!-- EQUIPMENT DATA TABLE -->
    <div>

        <table class="table table-hover equipment-table">

            <thead>

                <tr>
                    <th>EQUIPMENT</th>
                    <th>EQUIPMENT ID</th>
                    <th>SERIAL NUMBER</th>
                    <th>CATEGORY</th>
                    <th>EQUIPMENT STATUS</th>
                    <th>ACTIONS</th>
                </tr>

            </thead>


            <tbody>

                <?php if ($equipmentResult->num_rows > 0): ?>

                    <?php while ($equipment = $equipmentResult->fetch_assoc()): ?>

                        <?php
                        $status = $equipment['AvailabilityStatus'];

                        if ($status === 'Available') {
                            $statusClass = 'status-available';
                        } elseif ($status === 'Reserved') {
                            $statusClass = 'status-reserved';
                        } elseif ($status === 'Unavailable') {
                            $statusClass = 'status-unavailable';
                        } elseif ($status === 'Under Maintenance') {
                            $statusClass = 'status-maintenance';
                        } else {
                            $statusClass = 'status-unavailable';
                        }

                        $imageFile = $equipment['EquipmentImage'] ?? '';

                        $imagePath = '../uploads/equipment/' .
                            rawurlencode(basename($imageFile));
                        ?>

                        <tr>

                            <td>

                                <div class="d-flex align-items-center">

                                    <div class="equipment-avatar">

                                        <?php
                                        $imageFullPath = __DIR__ .
                                            '/../uploads/equipment/' .
                                            basename($imageFile);
                                        ?>

                                        <?php if (
                                            !empty($imageFile) &&
                                            is_file($imageFullPath)
                                        ): ?>

                                            <img
                                                src="<?= htmlspecialchars($imagePath) ?>"
                                                alt="<?= htmlspecialchars($equipment['EquipmentName']) ?>"
                                            >

                                        <?php else: ?>

                                            <i class="fas fa-microscope"></i>

                                        <?php endif; ?>

                                    </div>


                                    <div>

                                        <div class="equipment-name">
                                            <?= htmlspecialchars($equipment['EquipmentName']) ?>
                                        </div>

                                        <?php if (!empty($equipment['Description'])): ?>

                                            <div class="equipment-description">
                                                <?= htmlspecialchars($equipment['Description']) ?>
                                            </div>

                                        <?php endif; ?>

                                    </div>

                                </div>

                            </td>


                            <td>
                                <?= (int) $equipment['EquipmentId'] ?>
                            </td>


                            <td>
                                <?= htmlspecialchars($equipment['SerialNumber'] ?? 'Not provided') ?>
                            </td>


                            <td>
                                <span class="equipment-category">
                                    <?= htmlspecialchars($equipment['Category'] ?? 'Not specified') ?>
                                </span>
                            </td>


                            <td>

                                <span class="equipment-status <?= $statusClass ?>">
                                    <?= htmlspecialchars($status) ?>
                                </span>

                            </td>


                            <td class="text-nowrap">

                                <!-- EDIT -->
                                <a
                                    href="edit.php?id=<?= (int) $equipment['EquipmentId'] ?>"
                                    class="equipment-action"
                                    title="Edit Equipment"
                                >
                                    <i class="fas fa-edit"></i>
                                </a>


                                <!-- ACTIVATE / DEACTIVATE -->
                                <?php if ($status === 'Available'): ?>

                                    <form
                                        method="POST"
                                        class="equipment-action-form"
                                        onsubmit="return confirm('Are you sure you want to deactivate this equipment?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="equipment_id"
                                            value="<?= (int) $equipment['EquipmentId'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="toggle_status"
                                        >

                                        <input
                                            type="hidden"
                                            name="new_status"
                                            value="Unavailable"
                                        >

                                        <button
                                            type="submit"
                                            class="equipment-action deactivate"
                                            title="Deactivate Equipment"
                                        >
                                            <i class="fas fa-toggle-on"></i>
                                        </button>

                                    </form>

                                <?php elseif ($status === 'Unavailable'): ?>

                                    <form
                                        method="POST"
                                        class="equipment-action-form"
                                        onsubmit="return confirm('Are you sure you want to activate this equipment?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="equipment_id"
                                            value="<?= (int) $equipment['EquipmentId'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="toggle_status"
                                        >

                                        <input
                                            type="hidden"
                                            name="new_status"
                                            value="Available"
                                        >

                                        <button
                                            type="submit"
                                            class="equipment-action activate"
                                            title="Activate Equipment"
                                        >
                                            <i class="fas fa-toggle-off"></i>
                                        </button>

                                    </form>

                                <?php endif; ?>


                                <!-- DELETE -->
                                <form
                                    method="POST"
                                    class="equipment-action-form"
                                    onsubmit="return confirm('Are you sure you want to permanently delete this equipment?');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="equipment_id"
                                        value="<?= (int) $equipment['EquipmentId'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="delete"
                                    >

                                    <button
                                        type="submit"
                                        class="equipment-action"
                                        title="Delete Equipment"
                                    >
                                        <i class="fas fa-trash-alt"></i>
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="6" class="equipment-empty">

                            <i class="fas fa-microscope fa-2x mb-3"></i>

                            <br>

                            No equipment found.

                        </td>

                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<!-- FILTER PANEL SCRIPT -->
<script>

// Automatically dismiss success messages after 2 seconds
setTimeout(function () {

    const alerts = document.querySelectorAll('.alert-success');

    alerts.forEach(function (alert) {

        alert.style.transition = 'opacity 0.5s ease';
        alert.style.opacity = '0';

        setTimeout(function () {
            alert.remove();
        }, 500);

    });

}, 2000);


document.addEventListener('DOMContentLoaded', function () {

    const filterToggle = document.getElementById('equipmentFilterToggle');
    const filterPanel = document.getElementById('equipmentFilterPanel');

    if (filterToggle && filterPanel) {

        filterToggle.addEventListener('click', function () {

            const isHidden = filterPanel.style.display === 'none';

            filterPanel.style.display = isHidden ? 'block' : 'none';

            filterToggle.setAttribute(
                'aria-expanded',
                isHidden ? 'true' : 'false'
            );

        });

    }

});

</script>


<?php
$stmt->close();

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';
?>
