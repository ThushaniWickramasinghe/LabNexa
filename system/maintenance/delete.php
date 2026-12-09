
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Delete Maintenance Record';
$activePage = 'maintenance';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$maintenanceId = (int)($_GET['id'] ?? $_POST['maintenance_id'] ?? 0);

if ($maintenanceId <= 0) {
    header('Location: manage.php');
    exit;
}

$errorMessage = '';

/* FETCH RECORD */

$stmt = $db->prepare("
    SELECT
        m.*,
        e.EquipmentName,
        e.SerialNumber,
        e.AvailabilityStatus
    FROM maintenance m
    INNER JOIN equipment e
        ON m.EquipmentId = e.EquipmentId
    WHERE m.MaintenanceId = ?
");

$stmt->bind_param("i", $maintenanceId);
$stmt->execute();

$maintenance = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$maintenance) {
    header('Location: manage.php?error=notfound');
    exit;
}

/* DELETE RECORD */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token'] ?? ''
        )
    ) {

        $errorMessage = 'Invalid security token. Please refresh the page.';

    } else {

        try {

            $db->begin_transaction();

            /* LOCK MAINTENANCE RECORD */

            $stmt = $db->prepare("
                SELECT *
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

            $equipmentId = (int)$record['EquipmentId'];

            /* LOCK EQUIPMENT */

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

            /* RESTORE EQUIPMENT STATUS IF APPROPRIATE */

            if (
                $record['Status'] === 'In Progress' &&
                $activeCount === 0 &&
                $equipment['AvailabilityStatus'] === 'Under Maintenance'
            ) {

                $previousStatus = $record['PreviousAvailabilityStatus'];

                $stmt = $db->prepare("
                    UPDATE equipment
                    SET AvailabilityStatus = ?
                    WHERE EquipmentId = ?
                ");

                $stmt->bind_param(
                    "si",
                    $previousStatus,
                    $equipmentId
                );

                $stmt->execute();
                $stmt->close();
            }

            /* DELETE MAINTENANCE RECORD */

            $stmt = $db->prepare("
                DELETE FROM maintenance
                WHERE MaintenanceId = ?
            ");

            $stmt->bind_param("i", $maintenanceId);
            $stmt->execute();
            $stmt->close();

            $db->commit();

            header('Location: manage.php?success=deleted');
            exit;

        } catch (Exception $e) {

            $db->rollback();
            $errorMessage = $e->getMessage();
        }
    }
}

ob_start();
?>

<style>
.delete-panel {
    background: #fff;
    border: 1px solid #e5edf5;
    border-radius: 12px;
    padding: 25px;
    max-width: 650px;
}

.delete-panel h4 {
    color: #102a43;
    font-weight: 700;
    margin-bottom: 15px;
}

.delete-warning {
    background: #fff3df;
    color: #9b681b;
    padding: 14px;
    border-radius: 8px;
    font-size: 13px;
    margin: 18px 0;
}

.delete-details {
    background: #f5f8fb;
    padding: 15px;
    border-radius: 8px;
    line-height: 1.9;
    color: #294766;
}

.delete-actions {
    display: flex;
    gap: 10px;
    margin-top: 22px;
}

</style>

<div class="delete-panel">

    <h4>
        <i class="fas fa-trash-alt"></i>
        Delete Maintenance Record
    </h4>

    <?php if ($errorMessage): ?>

        <div class="alert alert-danger">
            <?= htmlspecialchars($errorMessage) ?>
        </div>

    <?php endif; ?>

    <p>
        Are you sure you want to delete this maintenance record?
    </p>

    <div class="delete-details">

        <strong>Maintenance ID:</strong>
        #<?= (int)$maintenance['MaintenanceId'] ?>

        <br>

        <strong>Equipment:</strong>
        <?= htmlspecialchars($maintenance['EquipmentName']) ?>

        <br>

        <strong>Serial Number:</strong>
        <?= htmlspecialchars($maintenance['SerialNumber']) ?>

        <br>

        <strong>Maintenance Type:</strong>
        <?= htmlspecialchars($maintenance['MaintenanceType']) ?>

        <br>

        <strong>Start Date:</strong>
        <?= htmlspecialchars($maintenance['StartDate']) ?>

        <br>

        <strong>Status:</strong>
        <?= htmlspecialchars($maintenance['Status']) ?>

    </div>

    <div class="delete-warning">

        <i class="fas fa-exclamation-triangle"></i>

        Deleting this record cannot be undone. If this is the active maintenance record, the equipment's previous availability status will be restored.

    </div>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <input type="hidden"
               name="maintenance_id"
               value="<?= (int)$maintenanceId ?>">

        <div class="delete-actions">

            <button
                type="submit"
                class="btn btn-danger"
                onclick="return confirm('Are you sure you want to permanently delete this maintenance record?');"
            >
                <i class="fas fa-trash"></i>
                Delete Record
            </button>

            <a href="manage.php" class="btn btn-light">
                Cancel
            </a>

        </div>

    </form>

</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../layouts.php';
?>
