
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Edit Maintenance Record';
$activePage = 'maintenance';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errorMessage = '';

$maintenanceId = (int)($_GET['id'] ?? $_POST['maintenance_id'] ?? 0);

if ($maintenanceId <= 0) {
    header('Location: manage.php');
    exit;
}

/* FETCH MAINTENANCE RECORD */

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

/* PROCESS FORM */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token'] ?? ''
        )
    ) {

        $errorMessage = 'Invalid security token. Please refresh the page.';

    } else {

        $maintenanceType = trim($_POST['maintenance_type'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $startDate = $_POST['start_date'] ?? '';
        $endDate = $_POST['end_date'] ?? '';
        $status = $_POST['status'] ?? '';

        if ($maintenanceType === '' || $startDate === '') {

            $errorMessage = 'Please complete all required fields.';

        } elseif (!in_array($status, ['In Progress', 'Completed'], true)) {

            $errorMessage = 'Invalid maintenance status.';

        } elseif ($endDate !== '' && $endDate < $startDate) {

            $errorMessage = 'End date cannot be earlier than start date.';

        } elseif ($status === 'Completed' && $endDate === '') {

            $errorMessage = 'Please enter an end date for completed maintenance.';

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

                $currentRecord = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$currentRecord) {
                    throw new Exception('Maintenance record not found.');
                }

                $equipmentId = (int)$currentRecord['EquipmentId'];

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

                $previousStatus = $currentRecord['PreviousAvailabilityStatus'];

                /* UPDATE MAINTENANCE RECORD */

                $endDateValue = $endDate !== '' ? $endDate : null;

                $stmt = $db->prepare("
                    UPDATE maintenance
                    SET
                        MaintenanceType = ?,
                        Description = ?,
                        StartDate = ?,
                        EndDate = ?,
                        Status = ?
                    WHERE MaintenanceId = ?
                ");

                $stmt->bind_param(
                    "sssssi",
                    $maintenanceType,
                    $description,
                    $startDate,
                    $endDateValue,
                    $status,
                    $maintenanceId
                );

                $stmt->execute();
                $stmt->close();

                /* UPDATE EQUIPMENT STATUS */

                if ($status === 'In Progress') {

                    $stmt = $db->prepare("
                        UPDATE equipment
                        SET AvailabilityStatus = 'Under Maintenance'
                        WHERE EquipmentId = ?
                    ");

                    $stmt->bind_param("i", $equipmentId);
                    $stmt->execute();
                    $stmt->close();

                } else {

                    /*
                     * Restore the original equipment status
                     * only if this record was controlling its
                     * Under Maintenance status.
                     */

                    if ($equipment['AvailabilityStatus'] === 'Under Maintenance') {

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
                }

                $db->commit();

                header('Location: manage.php?success=updated');
                exit;

            } catch (Exception $e) {

                $db->rollback();
                $errorMessage = $e->getMessage();
            }
        }
    }
}

/* USE POST VALUES AFTER VALIDATION ERROR */

$formType = $_POST['maintenance_type'] ?? $maintenance['MaintenanceType'];
$formDescription = $_POST['description'] ?? $maintenance['Description'];
$formStartDate = $_POST['start_date'] ?? $maintenance['StartDate'];
$formEndDate = $_POST['end_date'] ?? $maintenance['EndDate'];
$formStatus = $_POST['status'] ?? $maintenance['Status'];

ob_start();
?>

<style>
.maintenance-form {
    background: #fff;
    border: 1px solid #e5edf5;
    border-radius: 12px;
    padding: 25px;
    max-width: 850px;
}

.maintenance-form h4 {
    color: #102a43;
    font-weight: 700;
    margin-bottom: 22px;
}

.maintenance-form label {
    color: #294766;
    font-weight: 600;
    font-size: 13px;
    margin-bottom: 7px;
}

.maintenance-form .form-control,
.maintenance-form .form-select {
    border: 1px solid #dce5ee;
    border-radius: 7px;
    padding: 10px 12px;
}

.maintenance-form .form-control:focus,
.maintenance-form .form-select:focus {
    border-color: #1769aa;
    box-shadow: 0 0 0 2px rgba(23,105,170,.1);
}

.form-help {
    color: #71869d;
    font-size: 12px;
    margin-top: 5px;
}

.form-actions {
    display: flex;
    gap: 10px;
    margin-top: 22px;
}

.equipment-info {
    background: #f5f8fb;
    padding: 13px;
    border-radius: 8px;
    margin-bottom: 20px;
    color: #294766;
}

</style>

<div class="maintenance-form">

    <h4>
        <i class="fas fa-edit"></i>
        Edit Maintenance Record
    </h4>

    <?php if ($errorMessage): ?>
        <div class="alert alert-danger">
            <?= htmlspecialchars($errorMessage) ?>
        </div>
    <?php endif; ?>

    <div class="equipment-info">

        <strong>Equipment:</strong>
        <?= htmlspecialchars($maintenance['EquipmentName']) ?>

        <br>

        <strong>Serial Number:</strong>
        <?= htmlspecialchars($maintenance['SerialNumber']) ?>

        <br>

        <strong>Current Equipment Status:</strong>
        <?= htmlspecialchars($maintenance['AvailabilityStatus']) ?>

    </div>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <input type="hidden"
               name="maintenance_id"
               value="<?= (int)$maintenanceId ?>">

        <div class="mb-3">

            <label>Maintenance Type *</label>

            <select name="maintenance_type" class="form-select" required>

                <?php
                $types = [
                    'Routine Maintenance',
                    'Repair',
                    'Inspection',
                    'Calibration',
                    'Other'
                ];
                ?>

                <option value="">Select Maintenance Type</option>

                <?php foreach ($types as $type): ?>

                    <option
                        value="<?= htmlspecialchars($type) ?>"
                        <?= $formType === $type ? 'selected' : '' ?>
                    >
                        <?= htmlspecialchars($type) ?>
                    </option>

                <?php endforeach; ?>

                <?php if (!in_array($formType, $types, true)): ?>
                    <option value="<?= htmlspecialchars($formType) ?>" selected>
                        <?= htmlspecialchars($formType) ?>
                    </option>
                <?php endif; ?>

            </select>

        </div>

        <div class="mb-3">

            <label>Description</label>

            <textarea
                name="description"
                class="form-control"
                rows="4"
            ><?= htmlspecialchars($formDescription ?? '') ?></textarea>

        </div>

        <div class="row">

            <div class="col-md-6 mb-3">

                <label>Start Date *</label>

                <input
                    type="date"
                    name="start_date"
                    class="form-control"
                    value="<?= htmlspecialchars($formStartDate) ?>"
                    required
                >

            </div>

            <div class="col-md-6 mb-3">

                <label>End Date</label>

                <input
                    type="date"
                    name="end_date"
                    class="form-control"
                    value="<?= htmlspecialchars($formEndDate ?? '') ?>"
                >

            </div>

        </div>

        <div class="mb-3">

            <label>Maintenance Status *</label>

            <select name="status" class="form-select" required>

                <option value="In Progress"
                    <?= $formStatus === 'In Progress' ? 'selected' : '' ?>>
                    In Progress
                </option>

                <option value="Completed"
                    <?= $formStatus === 'Completed' ? 'selected' : '' ?>>
                    Completed
                </option>

            </select>

            <div class="form-help">
                Changing the status to Completed restores the equipment's previous availability status.
            </div>

        </div>

        <div class="form-actions">

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save"></i>
                Update Maintenance Record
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
