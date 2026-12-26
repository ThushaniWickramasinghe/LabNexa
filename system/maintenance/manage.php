
<?php
require_once __DIR__ . '/../init.php';

$pageTitle = 'Maintenance Management';
$activePage = 'maintenance';

/* =====================================================
   CSRF TOKEN
===================================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* Escape output */
if (!function_exists('maintenanceEscape')) {
    function maintenanceEscape($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}


/* =====================================================
   CREATE OVERDUE MAINTENANCE NOTIFICATIONS
===================================================== */

try {

    $notificationSql = "
        INSERT INTO admin_notifications
        (
            MaintenanceId,
            NotificationType,
            Title,
            Message,
            IsRead,
            CreatedAt
        )
        SELECT
            m.MaintenanceId,
            'Maintenance Overdue',
            'Maintenance Overdue',
            CONCAT(
                'Maintenance for ',
                COALESCE(e.EquipmentName, 'Unknown Equipment'),
                ' (',
                m.MaintenanceType,
                ') has passed its expected completion date of ',
                DATE_FORMAT(m.EndDate, '%d %b %Y'),
                '. Overdue by ',
                DATEDIFF(CURDATE(), m.EndDate),
                ' day(s).'
            ),
            0,
            NOW()
        FROM maintenance m
        LEFT JOIN equipment e
            ON m.EquipmentId = e.EquipmentId
        WHERE m.Status = 'In Progress'
        AND m.EndDate IS NOT NULL
        AND m.EndDate < CURDATE()
        AND NOT EXISTS (
            SELECT 1
            FROM admin_notifications an
            WHERE an.MaintenanceId = m.MaintenanceId
            AND an.NotificationType = 'Maintenance Overdue'
        )
    ";

    $conn->query($notificationSql);

} catch (Throwable $e) {

    /* Log notification errors without breaking the page */
    error_log('Maintenance notification error: ' . $e->getMessage());
}


/* =====================================================
   HANDLE POST ACTIONS
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {

        $_SESSION['maintenance_message'] = [
            'type' => 'error',
            'text' => 'Invalid request. Please try again.'
        ];

        header('Location: manage.php');
        exit();
    }

    $action = $_POST['action'] ?? '';
    $maintenanceId = filter_input(INPUT_POST, 'maintenance_id', FILTER_VALIDATE_INT);

    if ($action === 'complete') {

        if (!$maintenanceId || $maintenanceId <= 0) {

            $_SESSION['maintenance_message'] = [
                'type' => 'error',
                'text' => 'Invalid maintenance record selected.'
            ];

            header('Location: manage.php');
            exit();
        }

        $transactionStarted = false;

        try {

            $conn->begin_transaction();
            $transactionStarted = true;

            /* Lock maintenance record */
            $stmt = $conn->prepare("
                SELECT MaintenanceId, EquipmentId, Status, StartDate
                FROM maintenance
                WHERE MaintenanceId = ?
                FOR UPDATE
            ");

            $stmt->bind_param('i', $maintenanceId);
            $stmt->execute();

            $maintenance = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$maintenance) {
                throw new Exception('Maintenance record not found.');
            }

            if ($maintenance['Status'] === 'Completed') {
                throw new Exception('This maintenance record is already completed.');
            }

            $equipmentId = (int)$maintenance['EquipmentId'];

            /* Check other active maintenance records */
            $stmt = $conn->prepare("
                SELECT COUNT(*) AS total
                FROM maintenance
                WHERE EquipmentId = ?
                AND Status = 'In Progress'
                AND MaintenanceId <> ?
            ");

            $stmt->bind_param('ii', $equipmentId, $maintenanceId);
            $stmt->execute();

            $otherRecords = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if ((int)$otherRecords['total'] > 0) {
                throw new Exception(
                    'This equipment has another ongoing maintenance record.'
                );
            }

            /*
             * Complete maintenance.
             * Keep the original expected EndDate unchanged.
             * Save the actual completion date separately.
             * Calculate actual duration inclusively.
             */
            $stmt = $conn->prepare("
                UPDATE maintenance
                SET
                    Status = 'Completed',
                    CompletedDate = CURDATE(),
                    ActualPeriod = DATEDIFF(CURDATE(), StartDate) + 1,
                    UpdatedAt = NOW()
                WHERE MaintenanceId = ?
            ");

            $stmt->bind_param('i', $maintenanceId);
            $stmt->execute();
            $stmt->close();

            /* Make equipment available */
            $stmt = $conn->prepare("
                UPDATE equipment
                SET AvailabilityStatus = 'Available'
                WHERE EquipmentId = ?
                AND AvailabilityStatus = 'Under Maintenance'
            ");

            $stmt->bind_param('i', $equipmentId);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            $transactionStarted = false;

            $_SESSION['maintenance_message'] = [
                'type' => 'success',
                'text' => 'Maintenance marked as completed successfully.'
            ];

        } catch (Throwable $e) {

            if ($transactionStarted) {
                $conn->rollback();
            }

            error_log('Maintenance completion error: ' . $e->getMessage());

            $_SESSION['maintenance_message'] = [
                'type' => 'error',
                'text' => $e->getMessage()
            ];
        }

    } else {

        $_SESSION['maintenance_message'] = [
            'type' => 'error',
            'text' => 'Invalid action.'
        ];
    }

    header('Location: manage.php');
    exit();
}


/* =====================================================
   SEARCH AND FILTER
===================================================== */

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$categoryFilter = trim($_GET['category'] ?? '');

$allowedStatuses = ['', 'In Progress', 'Completed'];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}


/* =====================================================
   FETCH EQUIPMENT CATEGORIES
===================================================== */

$categories = [];

$categoryResult = $conn->query("
    SELECT DISTINCT Category
    FROM equipment
    WHERE Category IS NOT NULL
    AND Category <> ''
    ORDER BY Category ASC
");

if ($categoryResult) {

    while ($categoryRow = $categoryResult->fetch_assoc()) {
        $categories[] = $categoryRow['Category'];
    }
}

/* Validate selected category */
if (
    $categoryFilter !== '' &&
    !in_array($categoryFilter, $categories, true)
) {
    $categoryFilter = '';
}


/* =====================================================
   MAINTENANCE STATISTICS
===================================================== */

$statisticsResult = $conn->query("
    SELECT
        COUNT(*) AS TotalRecords,
        SUM(CASE WHEN Status = 'In Progress' THEN 1 ELSE 0 END) AS InProgress,
        SUM(CASE WHEN Status = 'Completed' THEN 1 ELSE 0 END) AS Completed
    FROM maintenance
");

$statistics = $statisticsResult
    ? $statisticsResult->fetch_assoc()
    : [
        'TotalRecords' => 0,
        'InProgress' => 0,
        'Completed' => 0
    ];

$totalRecords = (int)($statistics['TotalRecords'] ?? 0);
$inProgressCount = (int)($statistics['InProgress'] ?? 0);
$completedCount = (int)($statistics['Completed'] ?? 0);


/* =====================================================
   FETCH MAINTENANCE RECORDS
===================================================== */

$sql = "
    SELECT
        m.MaintenanceId,
        m.EquipmentId,
        m.MaintenanceType,
        m.Description,
        m.StartDate,
        m.EndDate,
        m.CompletedDate,
        m.Period,
        m.ActualPeriod,
        m.Status,
        m.CreatedAt,
        e.EquipmentName,
        e.SerialNumber,
        e.Category,
        e.AvailabilityStatus
    FROM maintenance m
    LEFT JOIN equipment e
        ON m.EquipmentId = e.EquipmentId
    WHERE 1 = 1
";

$params = [];
$types = '';

/* Search */
if ($search !== '') {

    $sql .= "
        AND (
            e.EquipmentName LIKE ?
            OR e.SerialNumber LIKE ?
            OR e.Category LIKE ?
            OR m.MaintenanceType LIKE ?
            OR m.Description LIKE ?
        )
    ";

    $searchValue = "%{$search}%";

    $params = [
        $searchValue,
        $searchValue,
        $searchValue,
        $searchValue,
        $searchValue
    ];

    $types .= 'sssss';
}

/* Category filter */
if ($categoryFilter !== '') {

    $sql .= " AND e.Category = ? ";

    $params[] = $categoryFilter;
    $types .= 's';
}

/* Status tab filter */
if ($statusFilter !== '') {

    $sql .= " AND m.Status = ? ";

    $params[] = $statusFilter;
    $types .= 's';
}

$sql .= " ORDER BY m.MaintenanceId DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();

$maintenanceRecords = [];

while ($row = $result->fetch_assoc()) {
    $maintenanceRecords[] = $row;
}

$stmt->close();


/* =====================================================
   FEEDBACK MESSAGE
===================================================== */

$message = $_SESSION['maintenance_message'] ?? null;
unset($_SESSION['maintenance_message']);

/* Success message after adding a maintenance record */
if (!$message && ($_GET['success'] ?? '') === 'added') {

    $message = [
        'type' => 'success',
        'text' => 'Maintenance record added successfully.'
    ];
}

/* Success message after editing a maintenance record */
if (!$message && ($_GET['success'] ?? '') === 'updated') {

    $message = [
        'type' => 'success',
        'text' => 'Maintenance record updated successfully.'
    ];
}

ob_start();
?>

<style>
.maintenance-page-title {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.maintenance-page-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 24px;
}

.maintenance-stat-card {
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

.maintenance-stat-card h3 {
    color: #102a43;
    font-size: 27px;
    font-weight: 700;
    margin-bottom: 4px;
}

.maintenance-stat-card p {
    color: #71869d;
    font-size: 12px;
    margin: 0;
}

.maintenance-stat-icon {
    height: 48px;
    width: 48px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.maintenance-total-icon {
    background: #eaf2ff;
    color: #1769aa;
}

.maintenance-progress-icon {
    background: #fff2e6;
    color: #d9822b;
}

.maintenance-completed-icon {
    background: #e7f7ef;
    color: #15966b;
}

.maintenance-table-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.maintenance-table-title {
    font-size: 16px;
    font-weight: 700;
    color: #102a43;
}

/* Status tabs */

.maintenance-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 22px;
    margin-bottom: 18px;
    border-bottom: 1px solid #e9eff5;
}

.maintenance-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 10px 16px;
    color: #71869d;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    border-bottom: 2px solid transparent;
    margin-bottom: -1px;
    transition: all .2s ease;
}

.maintenance-tab:hover {
    color: #1769aa;
}

.maintenance-tab.active {
    color: #1769aa;
    border-bottom-color: #1769aa;
}

.maintenance-tab-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 21px;
    height: 21px;
    padding: 0 6px;
    border-radius: 20px;
    background: #edf2f7;
    color: #52677d;
    font-size: 10px;
}

.maintenance-tab.active .maintenance-tab-count {
    background: #eaf2ff;
    color: #1769aa;
}

/* Search and category filter */

.maintenance-filter-toolbar {
    width: 100%;
    max-width: 470px;
    margin-left: auto;
}

.maintenance-filter-toolbar .form-control {
    height: 40px;
    font-size: 12px;
    border-color: #dce6f0;
    box-shadow: none;
    border-radius: 0 8px 8px 0;
}

.maintenance-filter-toolbar .input-group-text {
    background: #fff;
    color: #71869d;
    border-color: #dce6f0;
    border-radius: 8px 0 0 8px;
}

.maintenance-filter-icon-btn {
    width: 40px;
    height: 40px;
    border: 1px solid #dce6f0;
    border-radius: 8px;
    background: #fff;
    color: #52677d;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
}

.maintenance-filter-icon-btn:hover,
.maintenance-filter-icon-btn[aria-expanded="true"] {
    background: #f0f5fb;
    color: #1769aa;
    border-color: #b9cfe3;
}

.maintenance-filter-panel {
    margin-top: 13px;
    padding: 15px;
    background: #f8fafc;
    border: 1px solid #e5edf5;
    border-radius: 9px;
}

.maintenance-filter-panel .form-label {
    color: #52677d;
    font-size: 11px;
    font-weight: 600;
    margin-bottom: 6px;
}

.maintenance-filter-panel .form-select {
    height: 39px;
    font-size: 12px;
    border-color: #dce6f0;
    box-shadow: none;
}

.maintenance-filter-panel .btn {
    height: 39px;
    font-size: 12px;
}

.maintenance-add-btn {
    min-height: 39px;
    padding: 9px 17px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
    background-color: #245f87;
    border-color: #245f87;
}

.maintenance-add-btn:hover {
    background-color: #194b6e;
    border-color: #194b6e;
}

.maintenance-table {
    margin-top: 18px;
}

.maintenance-table thead th {
    background: #f5f8fc;
    color: #71869d;
    font-size: 11px;
    font-weight: 600;
    padding: 14px 12px;
    white-space: nowrap;
    border-bottom: 1px solid #e9eff5;
}

.maintenance-table tbody td {
    padding: 13px 12px;
    vertical-align: middle;
    font-size: 12px;
    color: #294766;
}

.maintenance-equipment-name {
    color: #102a43;
    font-weight: 600;
    font-size: 12px;
}

.maintenance-serial {
    color: #8798a9;
    font-size: 10px;
    margin-top: 3px;
}

.maintenance-period {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 10px;
    color: #245f87;
    background: #eaf2ff;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.maintenance-actual-period {
    display: block;
    color: #168052;
    font-size: 10px;
    margin-top: 5px;
    white-space: nowrap;
}

.maintenance-overdue {
    display: inline-block;
    margin-top: 5px;
    padding: 4px 7px;
    border-radius: 5px;
    color: #b42318;
    background: #fdebea;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.maintenance-status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.maintenance-status-progress {
    color: #b77908;
    background: #fff4df;
}

.maintenance-status-completed {
    color: #168052;
    background: #e4f5ed;
}

.equipment-status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 600;
    white-space: nowrap;
}

.equipment-status-maintenance {
    color: #7654b5;
    background: #f0eaff;
}

.equipment-status-available {
    color: #168052;
    background: #e4f5ed;
}

.equipment-status-other {
    color: #52677d;
    background: #edf1f5;
}

.maintenance-action {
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

.maintenance-action:hover {
    background: #f5f8fc;
}

.maintenance-action-form {
    display: inline-block;
    margin: 0 2px;
}

.maintenance-empty {
    text-align: center;
    padding: 45px 15px !important;
    color: #8798a9 !important;
}

@media(max-width: 768px) {
    .maintenance-table-card {
        padding: 15px;
    }

    .maintenance-filter-toolbar {
        max-width: 100%;
        margin-top: 15px;
    }

    .maintenance-tabs {
        gap: 3px;
    }

    .maintenance-tab {
        padding: 9px 10px;
    }
}
</style>


<!-- PAGE HEADING -->

<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

    <div>
        <h3 class="maintenance-page-title">Maintenance Management</h3>

        <p class="maintenance-page-description">
            View and manage equipment maintenance records.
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

        <a href="add.php" class="btn btn-primary maintenance-add-btn">
            <i class="fas fa-plus me-2"></i>
            Add Maintenance
        </a>
    </div>

</div>


<!-- FEEDBACK MESSAGE -->

<?php if ($message): ?>

    <div
        class="alert alert-<?= ($message['type'] ?? '') === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show"
        id="maintenanceFeedbackMessage"
        role="alert"
    >

        <?php if (($message['type'] ?? '') === 'success'): ?>

            <i class="fas fa-check-circle me-2"></i>

        <?php else: ?>

            <i class="fas fa-exclamation-circle me-2"></i>

        <?php endif; ?>

        <?= maintenanceEscape($message['text'] ?? '') ?>

        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

    </div>

<?php endif; ?>


<!-- MAINTENANCE STATISTICS -->

<div class="row">

    <div class="col-lg-4 col-md-6 col-12">
        <div class="maintenance-stat-card">
            <div>
                <h3><?= number_format($totalRecords) ?></h3>
                <p>Total Records</p>
            </div>

            <div class="maintenance-stat-icon maintenance-total-icon">
                <i class="fas fa-tools"></i>
            </div>
        </div>
    </div>

    <div class="col-lg-4 col-md-6 col-12">
        <div class="maintenance-stat-card">
            <div>
                <h3><?= number_format($inProgressCount) ?></h3>
                <p>In Progress</p>
            </div>

            <div class="maintenance-stat-icon maintenance-progress-icon">
                <i class="fas fa-wrench"></i>
            </div>
        </div>
    </div>

    <div class="col-lg-4 col-md-6 col-12">
        <div class="maintenance-stat-card">
            <div>
                <h3><?= number_format($completedCount) ?></h3>
                <p>Completed</p>
            </div>

            <div class="maintenance-stat-icon maintenance-completed-icon">
                <i class="fas fa-check-circle"></i>
            </div>
        </div>
    </div>

</div>


<!-- MAINTENANCE TABLE -->

<div class="maintenance-table-card">

    <div class="d-flex flex-wrap justify-content-between align-items-center">

        <div>
            <h5 class="maintenance-table-title mb-1">Maintenance Records</h5>
            <small class="text-muted">Equipment maintenance details</small>
        </div>

        <!-- SEARCH AND CATEGORY FILTER -->

        <form method="GET" class="maintenance-filter-toolbar">

            <input
                type="hidden"
                name="status"
                value="<?= maintenanceEscape($statusFilter) ?>"
            >

            <input
                type="hidden"
                name="search"
                value="<?= maintenanceEscape($search) ?>"
            >

            <div class="d-flex align-items-center gap-2">

                <div class="input-group flex-grow-1">

                    <span class="input-group-text">
                        <i class="fas fa-search"></i>
                    </span>

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search maintenance..."
                        value="<?= maintenanceEscape($search) ?>"
                        aria-label="Search maintenance records"
                    >

                </div>

                <button
                    type="button"
                    class="maintenance-filter-icon-btn"
                    id="toggleMaintenanceFilters"
                    aria-label="Show filters"
                    aria-expanded="<?= $categoryFilter !== '' ? 'true' : 'false' ?>"
                    title="Filter by category"
                >
                    <i class="fas fa-sliders-h"></i>
                </button>

                <a
                    href="manage.php?status=<?= urlencode($statusFilter) ?>"
                    class="maintenance-filter-icon-btn"
                    aria-label="Clear search and category filter"
                    title="Clear search and category filter"
                >
                    <i class="fas fa-redo-alt"></i>
                </a>

            </div>


            <!-- CATEGORY FILTER PANEL -->

            <div
                class="maintenance-filter-panel"
                id="maintenanceFilterPanel"
                style="display: <?= $categoryFilter !== '' ? 'block' : 'none' ?>;"
            >

                <div class="row g-3 align-items-end">

                    <div class="col-md-10">

                        <label for="maintenanceCategoryFilter" class="form-label">
                            Equipment Category
                        </label>

                        <select
                            name="category"
                            id="maintenanceCategoryFilter"
                            class="form-select"
                        >

                            <option value="">All Categories</option>

                            <?php foreach ($categories as $category): ?>

                                <option
                                    value="<?= maintenanceEscape($category) ?>"
                                    <?= $categoryFilter === $category ? 'selected' : '' ?>
                                >
                                    <?= maintenanceEscape($category) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-2 d-grid">

                        <button type="submit" class="btn btn-primary" title="Apply Filter">
                            <i class="fas fa-filter me-1"></i>
                        </button>

                    </div>

                </div>

            </div>

        </form>

    </div>


    <!-- STATUS TABS -->

    <div class="maintenance-tabs">

        <a
            href="manage.php?<?= http_build_query([
                'search' => $search,
                'category' => $categoryFilter
            ]) ?>"
            class="maintenance-tab <?= $statusFilter === '' ? 'active' : '' ?>"
        >
            All

            <span class="maintenance-tab-count">
                <?= number_format($totalRecords) ?>
            </span>
        </a>


        <a
            href="manage.php?<?= http_build_query([
                'search' => $search,
                'category' => $categoryFilter,
                'status' => 'In Progress'
            ]) ?>"
            class="maintenance-tab <?= $statusFilter === 'In Progress' ? 'active' : '' ?>"
        >
            In Progress

            <span class="maintenance-tab-count">
                <?= number_format($inProgressCount) ?>
            </span>
        </a>


        <a
            href="manage.php?<?= http_build_query([
                'search' => $search,
                'category' => $categoryFilter,
                'status' => 'Completed'
            ]) ?>"
            class="maintenance-tab <?= $statusFilter === 'Completed' ? 'active' : '' ?>"
        >
            Completed

            <span class="maintenance-tab-count">
                <?= number_format($completedCount) ?>
            </span>
        </a>

    </div>


    <!-- TABLE -->

    <div class="table-responsive">

        <table class="table table-hover maintenance-table">

            <thead>
                <tr>
                    <th>RECORD ID</th>
                    <th>EQUIPMENT</th>
                    <th>MAINTENANCE TYPE</th>
                    <th>DESCRIPTION</th>
                    <th>START DATE</th>
                    <th>END DATE</th>
                    <th>PERIOD</th>
                    <th>MAINTENANCE STATUS</th>
                    <th>EQUIPMENT STATUS</th>
                    <th>ACTIONS</th>
                </tr>
            </thead>

            <tbody>

            <?php if (count($maintenanceRecords) > 0): ?>

                <?php foreach ($maintenanceRecords as $record): ?>

                    <?php
                    $maintenanceStatus = $record['Status'] ?? '';
                    $equipmentStatus = $record['AvailabilityStatus'] ?? '';

                    $isCompleted = $maintenanceStatus === 'Completed';
                    $isInProgress = $maintenanceStatus === 'In Progress';

                    $isOverdue = (
                        $isInProgress &&
                        !empty($record['EndDate']) &&
                        $record['EndDate'] < date('Y-m-d')
                    );
                    ?>

                    <tr>

                        <td>
                            <?= (int)$record['MaintenanceId'] ?>
                        </td>

                        <td>

                            <div class="maintenance-equipment-name">
                                <?= maintenanceEscape($record['EquipmentName'] ?? 'Unknown Equipment') ?>
                            </div>

                            <div class="maintenance-serial">
                                Serial No:
                                <?= maintenanceEscape($record['SerialNumber'] ?? 'Not available') ?>
                            </div>

                        </td>

                        <td>
                            <?= maintenanceEscape($record['MaintenanceType']) ?>
                        </td>

                        <td>
                            <?= maintenanceEscape($record['Description']) ?>
                        </td>

                        <td>
                            <?= !empty($record['StartDate'])
                                ? date('d M Y', strtotime($record['StartDate']))
                                : '-' ?>
                        </td>

                        <td>

                            <?= !empty($record['EndDate'])
                                ? date('d M Y', strtotime($record['EndDate']))
                                : '-' ?>

                            <?php if ($isOverdue): ?>

                                <span class="maintenance-overdue">
                                    <i class="fas fa-exclamation-triangle me-1"></i>
                                    Overdue
                                </span>

                            <?php endif; ?>

                            <?php if ($isCompleted && !empty($record['CompletedDate'])): ?>

                                <div class="maintenance-serial">
                                    Completed:
                                    <?= date('d M Y', strtotime($record['CompletedDate'])) ?>
                                </div>

                            <?php endif; ?>

                        </td>

                        <!-- MAINTENANCE PERIOD -->

                        <td>

                            <span class="maintenance-period">
                                <i class="fas fa-calendar-day"></i>

                                <?= (int)($record['Period'] ?? 0) ?>

                                <?= (int)($record['Period'] ?? 0) === 1 ? 'Day' : 'Days' ?>
                            </span>

                            <?php if (
                                $isCompleted &&
                                $record['ActualPeriod'] !== null
                            ): ?>

                                <span class="maintenance-actual-period">
                                    Actual:
                                    <?= (int)$record['ActualPeriod'] ?>
                                    <?= (int)$record['ActualPeriod'] === 1 ? 'Day' : 'Days' ?>
                                </span>

                            <?php endif; ?>

                        </td>

                        <td>

                            <?php if ($isCompleted): ?>

                                <span class="maintenance-status maintenance-status-completed">
                                    <i class="fas fa-check-circle me-1"></i>
                                    Completed
                                </span>

                            <?php else: ?>

                                <span class="maintenance-status maintenance-status-progress">
                                    <i class="fas fa-clock me-1"></i>
                                    In Progress
                                </span>

                            <?php endif; ?>

                        </td>

                        <td>

                            <?php if ($equipmentStatus === 'Under Maintenance'): ?>

                                <span class="equipment-status equipment-status-maintenance">
                                    Under Maintenance
                                </span>

                            <?php elseif ($equipmentStatus === 'Available'): ?>

                                <span class="equipment-status equipment-status-available">
                                    Available
                                </span>

                            <?php else: ?>

                                <span class="equipment-status equipment-status-other">
                                    <?= maintenanceEscape($equipmentStatus ?: 'Unknown') ?>
                                </span>

                            <?php endif; ?>

                        </td>

                        <td class="text-nowrap">

                            <!-- EDIT -->

                            <a
                                href="edit.php?id=<?= (int)$record['MaintenanceId'] ?>"
                                class="maintenance-action"
                                title="Edit Maintenance"
                            >
                                <i class="fas fa-edit"></i>
                            </a>


                            <!-- COMPLETE -->

                            <?php if ($isInProgress): ?>

                                <form
                                    method="POST"
                                    class="maintenance-action-form"
                                    onsubmit="return confirm('Are you sure you want to mark this maintenance as completed?');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= maintenanceEscape($_SESSION['csrf_token']) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="maintenance_id"
                                        value="<?= (int)$record['MaintenanceId'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="complete"
                                    >

                                    <button
                                        type="submit"
                                        class="maintenance-action"
                                        title="Mark as Completed"
                                    >
                                        <i class="fas fa-check"></i>
                                    </button>

                                </form>

                            <?php endif; ?>


                            <!-- DELETE -->

                            <a
                                href="delete.php?id=<?= (int)$record['MaintenanceId'] ?>"
                                class="maintenance-action"
                                title="Delete Maintenance"
                                onclick="return confirm('Are you sure you want to delete this maintenance record?');"
                            >
                                <i class="fas fa-trash-alt"></i>
                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="10" class="maintenance-empty">

                        <i class="fas fa-tools fa-2x mb-3"></i>

                        <br>

                        No maintenance records found.

                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>


<script>

/* =====================================================
   AUTO DISMISS SUCCESS MESSAGE AFTER 2 SECONDS
===================================================== */

document.addEventListener('DOMContentLoaded', function () {

    const feedbackMessage = document.getElementById(
        'maintenanceFeedbackMessage'
    );

    if (feedbackMessage && feedbackMessage.classList.contains('alert-success')) {

        setTimeout(function () {

            feedbackMessage.style.transition = 'opacity 0.4s ease';
            feedbackMessage.style.opacity = '0';

            setTimeout(function () {
                feedbackMessage.remove();
            }, 400);

        }, 2000);

    }


    /* =====================================================
       TOGGLE CATEGORY FILTER
    ===================================================== */

    const toggleButton = document.getElementById(
        'toggleMaintenanceFilters'
    );

    const filterPanel = document.getElementById(
        'maintenanceFilterPanel'
    );

    if (toggleButton && filterPanel) {

        toggleButton.addEventListener('click', function () {

            const isHidden = filterPanel.style.display === 'none';

            filterPanel.style.display = isHidden ? 'block' : 'none';

            toggleButton.setAttribute(
                'aria-expanded',
                isHidden ? 'true' : 'false'
            );

        });

    }

});

</script>


<?php
$content = ob_get_clean();

include __DIR__ . '/../layouts.php';
?>
