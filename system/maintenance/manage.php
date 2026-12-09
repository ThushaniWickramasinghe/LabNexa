
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Maintenance Management';
$activePage = 'maintenance';

date_default_timezone_set('Asia/Colombo');

/* =====================================
   CSRF TOKEN
===================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =====================================
   HELPER FUNCTION
===================================== */

function maintenanceEscape($value)
{
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/* =====================================
   SUCCESS / ERROR MESSAGES
===================================== */

$successMessages = [
    'added' => 'Maintenance record added successfully.',
    'updated' => 'Maintenance record updated successfully.',
    'deleted' => 'Maintenance record deleted successfully.',
    'completed' => 'Maintenance completed successfully. Equipment is now available.'
];

$errorMessages = [
    'notfound' => 'The requested maintenance record could not be found.'
];

$successMessage = $successMessages[$_GET['success'] ?? ''] ?? '';
$errorMessage = $errorMessages[$_GET['error'] ?? ''] ?? '';

/* =====================================
   MARK MAINTENANCE AS COMPLETED
===================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';
    $maintenanceId = (int)($_POST['maintenance_id'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $token)) {

        $errorMessage = 'Invalid security token. Please refresh the page.';

    } elseif ($action === 'complete' && $maintenanceId > 0) {

        try {

            $db->begin_transaction();

            /* LOCK MAINTENANCE RECORD */

            $stmt = $db->prepare("
                SELECT
                    MaintenanceId,
                    EquipmentId,
                    Status
                FROM maintenance
                WHERE MaintenanceId = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $maintenanceId);
            $stmt->execute();

            $record = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$record) {
                throw new Exception('Maintenance record not found.');
            }

            if ($record['Status'] !== 'In Progress') {
                throw new Exception(
                    'This maintenance record has already been completed.'
                );
            }

            $equipmentId = (int)$record['EquipmentId'];

            /* LOCK EQUIPMENT RECORD */

            $stmt = $db->prepare("
                SELECT AvailabilityStatus
                FROM equipment
                WHERE EquipmentId = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $equipmentId);
            $stmt->execute();

            $equipment = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$equipment) {
                throw new Exception('Equipment record not found.');
            }

            /* CHECK FOR OTHER ACTIVE MAINTENANCE RECORDS */

            $stmt = $db->prepare("
                SELECT COUNT(*) AS ActiveCount
                FROM maintenance
                WHERE EquipmentId = ?
                  AND MaintenanceId != ?
                  AND Status = 'In Progress'
            ");

            $stmt->bind_param(
                "ii",
                $equipmentId,
                $maintenanceId
            );

            $stmt->execute();

            $activeCount = (int)$stmt->get_result()
                ->fetch_assoc()['ActiveCount'];

            $stmt->close();

            if ($activeCount > 0) {
                throw new Exception(
                    'This equipment has another active maintenance record. Complete that record before making the equipment available.'
                );
            }

            /* UPDATE MAINTENANCE RECORD */

            $stmt = $db->prepare("
                UPDATE maintenance
                SET
                    Status = 'Completed',
                    EndDate = CURDATE()
                WHERE MaintenanceId = ?
                  AND Status = 'In Progress'
            ");

            $stmt->bind_param("i", $maintenanceId);
            $stmt->execute();

            if ($stmt->affected_rows !== 1) {
                throw new Exception(
                    'Unable to complete the maintenance record.'
                );
            }

            $stmt->close();

            /* MAKE EQUIPMENT AVAILABLE */

            $stmt = $db->prepare("
                UPDATE equipment
                SET AvailabilityStatus = 'Available'
                WHERE EquipmentId = ?
                  AND AvailabilityStatus = 'Under Maintenance'
            ");

            $stmt->bind_param("i", $equipmentId);
            $stmt->execute();
            $stmt->close();

            $db->commit();

            header('Location: manage.php?success=completed');
            exit;

        } catch (Exception $e) {

            $db->rollback();
            $errorMessage = $e->getMessage();

        }

    } else {

        $errorMessage = 'Invalid maintenance action.';

    }
}

/* =====================================
   SEARCH AND FILTER
===================================== */

$search = trim($_GET['search'] ?? '');
$filter = $_GET['status'] ?? 'All';

$allowedFilters = [
    'All',
    'In Progress',
    'Completed'
];

if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'All';
}

/* =====================================
   DASHBOARD STATISTICS
===================================== */

$statsQuery = $db->query("
    SELECT
        COUNT(*) AS TotalRecords,
        SUM(CASE WHEN Status = 'In Progress' THEN 1 ELSE 0 END) AS InProgress,
        SUM(CASE WHEN Status = 'Completed' THEN 1 ELSE 0 END) AS Completed
    FROM maintenance
");

if (!$statsQuery) {
    die('Unable to load maintenance statistics: ' . maintenanceEscape($db->error));
}

$stats = $statsQuery->fetch_assoc();

$totalRecords = (int)($stats['TotalRecords'] ?? 0);
$inProgressCount = (int)($stats['InProgress'] ?? 0);
$completedCount = (int)($stats['Completed'] ?? 0);

/* =====================================
   EQUIPMENT UNDER MAINTENANCE
===================================== */

$equipmentQuery = $db->query("
    SELECT COUNT(*) AS Total
    FROM equipment
    WHERE AvailabilityStatus = 'Under Maintenance'
");

if (!$equipmentQuery) {
    die('Unable to load equipment statistics: ' . maintenanceEscape($db->error));
}

$equipmentUnderMaintenance = (int)(
    $equipmentQuery->fetch_assoc()['Total'] ?? 0
);

/* =====================================
   FETCH MAINTENANCE RECORDS
===================================== */

$sql = "
    SELECT
        m.MaintenanceId,
        m.EquipmentId,
        m.MaintenanceType,
        m.Description,
        m.StartDate,
        m.EndDate,
        m.Status,
        m.CreatedAt,
        m.UpdatedAt,

        e.EquipmentName,
        e.SerialNumber,
        e.Category,
        e.AvailabilityStatus,
        e.Location

    FROM maintenance m

    INNER JOIN equipment e
        ON m.EquipmentId = e.EquipmentId

    WHERE 1 = 1
";

$params = [];
$types = '';

if ($filter !== 'All') {
    $sql .= " AND m.Status = ?";
    $params[] = $filter;
    $types .= 's';
}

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

    $searchValue = '%' . $search . '%';

    for ($i = 0; $i < 5; $i++) {
        $params[] = $searchValue;
        $types .= 's';
    }
}

$sql .= "
    ORDER BY
        CASE
            WHEN m.Status = 'In Progress' THEN 0
            ELSE 1
        END,
        m.StartDate DESC,
        m.MaintenanceId DESC
";

$stmt = $db->prepare($sql);

if (!$stmt) {
    die('Unable to prepare maintenance query: ' . maintenanceEscape($db->error));
}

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

/* =====================================
   PAGE CONTENT
===================================== */

ob_start();
?>

<style>

.maintenance-page {
    color: #294766;
}

.maintenance-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 24px;
}

.maintenance-heading h2 {
    color: #102a43;
    font-size: 25px;
    font-weight: 700;
    margin-bottom: 5px;
}

.maintenance-heading p {
    color: #71869d;
    font-size: 14px;
    margin: 0;
}

.btn-add-maintenance {
    background: #1769aa;
    color: #fff;
    border: none;
    border-radius: 7px;
    padding: 10px 16px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
}

.btn-add-maintenance:hover {
    background: #123d73;
    color: #fff;
}

/* STATISTICS */

.maintenance-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));
    gap: 15px;
    margin-bottom: 22px;
}

.maintenance-stat {
    background: #fff;
    border: 1px solid #e5edf5;
    border-radius: 12px;
    padding: 17px;
    display: flex;
    align-items: center;
    gap: 13px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.stat-icon {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
}

.icon-blue {
    background: #eaf2f9;
    color: #1769aa;
}

.icon-orange {
    background: #fff3df;
    color: #d88916;
}

.icon-green {
    background: #e5f6eb;
    color: #21834b;
}

.icon-red {
    background: #fdeaea;
    color: #c03939;
}

.stat-label {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 4px;
}

.stat-value {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
}

/* PANEL */

.maintenance-panel {
    background: #fff;
    border: 1px solid #e5edf5;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 22px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.maintenance-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 18px;
}

.maintenance-toolbar h5 {
    color: #102a43;
    font-weight: 700;
    margin: 0;
}

/* SEARCH */

.maintenance-search {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.maintenance-search input {
    min-width: 240px;
    padding: 9px 12px;
    border: 1px solid #dce5ee;
    border-radius: 7px;
    outline: none;
    font-size: 13px;
}

.maintenance-search input:focus {
    border-color: #1769aa;
}

/* FILTERS */

.maintenance-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    margin-bottom: 18px;
}

.maintenance-filters a {
    text-decoration: none;
    background: #f1f5f9;
    color: #526b82;
    border-radius: 7px;
    padding: 7px 12px;
    font-size: 12px;
    font-weight: 600;
}

.maintenance-filters a.active {
    background: #1769aa;
    color: #fff;
}

/* TABLE */

.maintenance-table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.maintenance-table {
    width: 100%;
    min-width: 1250px;
    border-collapse: collapse;
}

.maintenance-table th {
    background: #f5f8fb;
    color: #526b82;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .4px;
    padding: 13px 11px;
    text-align: left;
    white-space: nowrap;
}

.maintenance-table td {
    padding: 13px 11px;
    border-bottom: 1px solid #edf1f5;
    font-size: 13px;
    vertical-align: middle;
}

.maintenance-table tbody tr:hover td {
    background: #fbfdff;
}

.primary-text {
    color: #102a43;
    font-weight: 600;
}

.secondary-text {
    color: #8294a6;
    font-size: 11px;
    margin-top: 4px;
}

.maintenance-badge {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.badge-progress {
    background: #fff0d5;
    color: #bd7610;
}

.badge-completed {
    background: #e5f6eb;
    color: #21834b;
}

.badge-equipment {
    background: #fdeaea;
    color: #c03939;
}

.badge-available {
    background: #e5f6eb;
    color: #21834b;
}

.action-buttons {
    display: flex;
    align-items: center;
    gap: 7px;
}

.action-btn {
    width: 32px;
    height: 32px;
    border: none;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    font-size: 12px;
    cursor: pointer;
}

.btn-edit {
    background: #eaf2f9;
    color: #1769aa;
}

.btn-edit:hover {
    background: #d7e9f8;
    color: #123d73;
}

.btn-delete {
    background: #fdeaea;
    color: #c03939;
}

.btn-delete:hover {
    background: #fbd6d6;
    color: #a52a2a;
}

.btn-complete {
    background: #e5f6eb;
    color: #21834b;
}

.btn-complete:hover {
    background: #d2efdd;
    color: #176b3b;
}

.description-cell {
    max-width: 200px;
    color: #71869d;
    font-size: 12px;
}

.empty-state {
    text-align: center;
    padding: 45px 15px;
    color: #8294a6;
}

.empty-state i {
    font-size: 38px;
    display: block;
    margin-bottom: 12px;
}

.empty-state h6 {
    color: #294766;
    font-weight: 600;
}

@media(max-width:768px) {

    .maintenance-heading h2 {
        font-size: 21px;
    }

    .maintenance-panel {
        padding: 13px;
    }

    .maintenance-search {
        width: 100%;
    }

    .maintenance-search input {
        min-width: 0;
        width: 100%;
    }

}

</style>

<div class="maintenance-page">

    <!-- PAGE HEADING -->

    <div class="maintenance-heading">

        <div>

            <h2>
                <i class="fas fa-tools"></i>
                Maintenance Management
            </h2>

            <p>
                Manage equipment maintenance records and monitor maintenance status.
            </p>

        </div>

        <a href="add.php" class="btn-add-maintenance">
            <i class="fas fa-plus"></i>
            Add Maintenance Record
        </a>

    </div>

    <!-- ALERT MESSAGES -->

    <?php if ($successMessage): ?>

        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <?= maintenanceEscape($successMessage) ?>
        </div>

    <?php endif; ?>

    <?php if ($errorMessage): ?>

        <div class="alert alert-danger">
            <i class="fas fa-exclamation-circle"></i>
            <?= maintenanceEscape($errorMessage) ?>
        </div>

    <?php endif; ?>

    <!-- STATISTICS -->

    <div class="maintenance-stats">

        <div class="maintenance-stat">
            <div class="stat-icon icon-blue">
                <i class="fas fa-clipboard-list"></i>
            </div>
            <div>
                <div class="stat-label">Total Records</div>
                <div class="stat-value"><?= $totalRecords ?></div>
            </div>
        </div>

        <div class="maintenance-stat">
            <div class="stat-icon icon-orange">
                <i class="fas fa-tools"></i>
            </div>
            <div>
                <div class="stat-label">In Progress</div>
                <div class="stat-value"><?= $inProgressCount ?></div>
            </div>
        </div>

        <div class="maintenance-stat">
            <div class="stat-icon icon-green">
                <i class="fas fa-check-circle"></i>
            </div>
            <div>
                <div class="stat-label">Completed</div>
                <div class="stat-value"><?= $completedCount ?></div>
            </div>
        </div>

        <div class="maintenance-stat">
            <div class="stat-icon icon-red">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <div>
                <div class="stat-label">Equipment Under Maintenance</div>
                <div class="stat-value"><?= $equipmentUnderMaintenance ?></div>
            </div>
        </div>

    </div>

    <!-- MAINTENANCE RECORDS -->

    <div class="maintenance-panel">

        <div class="maintenance-toolbar">

            <h5>
                <i class="fas fa-list"></i>
                Maintenance Records
            </h5>

            <form method="GET" class="maintenance-search">

                <input
                    type="text"
                    name="search"
                    placeholder="Search equipment or maintenance..."
                    value="<?= maintenanceEscape($search) ?>"
                >

                <?php if ($filter !== 'All'): ?>
                    <input
                        type="hidden"
                        name="status"
                        value="<?= maintenanceEscape($filter) ?>"
                    >
                <?php endif; ?>

                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fas fa-search"></i>
                    Search
                </button>

                <a href="manage.php" class="btn btn-light btn-sm">
                    Reset
                </a>

            </form>

        </div>

        <!-- FILTERS -->

        <div class="maintenance-filters">

            <?php foreach ($allowedFilters as $status): ?>

                <a
                    href="?status=<?= urlencode($status) ?>&search=<?= urlencode($search) ?>"
                    class="<?= $filter === $status ? 'active' : '' ?>"
                >
                    <?= maintenanceEscape($status) ?>
                </a>

            <?php endforeach; ?>

        </div>

        <!-- TABLE -->

        <div class="maintenance-table-wrapper">

            <table class="maintenance-table">

                <thead>
                    <tr>
                        <th>Record ID</th>
                        <th>Equipment</th>
                        <th>Maintenance Type</th>
                        <th>Description</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Maintenance Status</th>
                        <th>Equipment Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($maintenanceRecords)): ?>

                    <tr>
                        <td colspan="9">

                            <div class="empty-state">
                                <i class="fas fa-tools"></i>
                                <h6>No Maintenance Records Found</h6>
                                <p>
                                    Add a maintenance record to start managing equipment maintenance.
                                </p>
                                <a href="add.php" class="btn btn-primary btn-sm">
                                    <i class="fas fa-plus"></i>
                                    Add Maintenance
                                </a>
                            </div>

                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($maintenanceRecords as $record): ?>

                        <?php

                        $statusClass = $record['Status'] === 'Completed'
                            ? 'badge-completed'
                            : 'badge-progress';

                        $equipmentStatusClass =
                            $record['AvailabilityStatus'] === 'Under Maintenance'
                                ? 'badge-equipment'
                                : (
                                    $record['AvailabilityStatus'] === 'Available'
                                        ? 'badge-available'
                                        : ''
                                );

                        ?>

                        <tr>

                            <td>
                                <span class="primary-text">
                                    #<?= (int)$record['MaintenanceId'] ?>
                                </span>
                            </td>

                            <td>
                                <div class="primary-text">
                                    <?= maintenanceEscape($record['EquipmentName']) ?>
                                </div>
                                <div class="secondary-text">
                                    Serial: <?= maintenanceEscape($record['SerialNumber']) ?>
                                </div>
                            </td>

                            <td>
                                <?= maintenanceEscape($record['MaintenanceType']) ?>
                            </td>

                            <td>
                                <div class="description-cell">
                                    <?php if (!empty($record['Description'])): ?>
                                        <?= maintenanceEscape(
                                            mb_strimwidth(
                                                $record['Description'],
                                                0,
                                                65,
                                                '...'
                                            )
                                        ) ?>
                                    <?php else: ?>
                                        <span class="secondary-text">
                                            No description
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td>
                                <?= date(
                                    'd M Y',
                                    strtotime($record['StartDate'])
                                ) ?>
                            </td>

                            <td>
                                <?php if (!empty($record['EndDate'])): ?>
                                    <?= date(
                                        'd M Y',
                                        strtotime($record['EndDate'])
                                    ) ?>
                                <?php else: ?>
                                    <span class="secondary-text">
                                        Not completed
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="maintenance-badge <?= $statusClass ?>">
                                    <?= maintenanceEscape($record['Status']) ?>
                                </span>
                            </td>

                            <td>

                                <?php if ($equipmentStatusClass !== ''): ?>

                                    <span class="maintenance-badge <?= $equipmentStatusClass ?>">
                                        <?= maintenanceEscape($record['AvailabilityStatus']) ?>
                                    </span>

                                <?php else: ?>

                                    <span class="maintenance-badge"
                                          style="background:#f1f5f9;color:#526b82;">
                                        <?= maintenanceEscape($record['AvailabilityStatus']) ?>
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <div class="action-buttons">

                                    <?php if ($record['Status'] === 'In Progress'): ?>

                                        <!-- MARK AS COMPLETED -->

                                        <form
                                            method="POST"
                                            onsubmit="return confirm('Mark this maintenance record as completed and make the equipment available?');"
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
                                                class="action-btn btn-complete"
                                                title="Mark as Completed"
                                            >
                                                <i class="fas fa-check"></i>
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                    <!-- EDIT -->

                                    <a
                                        href="edit.php?id=<?= (int)$record['MaintenanceId'] ?>"
                                        class="action-btn btn-edit"
                                        title="Edit Maintenance Record"
                                    >
                                        <i class="fas fa-edit"></i>
                                    </a>

                                    <!-- DELETE -->

                                    <a
                                        href="delete.php?id=<?= (int)$record['MaintenanceId'] ?>"
                                        class="action-btn btn-delete"
                                        title="Delete Maintenance Record"
                                    >
                                        <i class="fas fa-trash-alt"></i>
                                    </a>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <div class="secondary-text" style="margin-top:15px;">
            Showing <?= count($maintenanceRecords) ?> maintenance record(s).
        </div>

    </div>

</div>

<?php
$content = ob_get_clean();

include __DIR__ . '/../layouts.php';
?>
