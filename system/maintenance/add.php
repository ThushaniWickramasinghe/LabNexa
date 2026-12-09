
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Add Maintenance Record';
$activePage = 'maintenance';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errorMessage = '';

/* FETCH EQUIPMENT */

$equipmentResult = $db->query("
    SELECT EquipmentId, EquipmentName, SerialNumber, AvailabilityStatus
    FROM equipment
    ORDER BY EquipmentName ASC
");

if (!$equipmentResult) {
    die('Unable to load equipment: ' . htmlspecialchars($db->error));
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

        $equipmentId = (int)($_POST['equipment_id'] ?? 0);
        $maintenanceType = trim($_POST['maintenance_type'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $startDate = $_POST['start_date'] ?? '';
        $endDate = $_POST['end_date'] ?? '';
        $status = $_POST['status'] ?? 'In Progress';

        if (
            $equipmentId <= 0 ||
            $maintenanceType === '' ||
            $startDate === ''
        ) {
            $errorMessage = 'Please complete all required fields.';
        } elseif (!in_array($status, ['In Progress', 'Completed'], true)) {
            $errorMessage = 'Invalid maintenance status.';
        } elseif (
            $endDate !== '' &&
            $endDate < $startDate
        ) {
            $errorMessage = 'End date cannot be earlier than start date.';
        } elseif (
            $status === 'Completed' &&
            $endDate === ''
        ) {
            $errorMessage = 'Please enter an end date for completed maintenance.';
        } else {

            try {

                $db->begin_transaction();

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
                    throw new Exception('Selected equipment was not found.');
                }

                $previousStatus = $equipment['AvailabilityStatus'];

                if ($previousStatus === 'Reserved') {
                    throw new Exception(
                        'This equipment is currently reserved and cannot be placed under maintenance.'
                    );
                }

                if ($previousStatus === 'Under Maintenance') {
                    throw new Exception(
                        'This equipment is already under maintenance.'
                    );
                }

                /* INSERT MAINTENANCE RECORD */

                $stmt = $db->prepare("
                    INSERT INTO maintenance (
                        EquipmentId,
                        MaintenanceType,
                        Description,
                        StartDate,
                        EndDate,
                        Status,
                        PreviousAvailabilityStatus
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $endDateValue = $endDate !== '' ? $endDate : null;

                $stmt->bind_param(
                    "issssss",
                    $equipmentId,
                    $maintenanceType,
                    $description,
                    $startDate,
                    $endDateValue,
                    $status,
                    $previousStatus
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
                }

                $db->commit();

                header('Location: manage.php?success=added');
                exit;

            } catch (Exception $e) {

                $db->rollback();
                $errorMessage = $e->getMessage();
            }
        }
    }
}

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

</style>

<div class="maintenance-form">

    <h4>
        <i class="fas fa-tools"></i>
        Add Maintenance Record
    </h4>

    <?php if ($errorMessage): ?>
        <div class="alert alert-danger">
            <?= htmlspecialchars($errorMessage) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <div class="mb-3">

            <label>Equipment *</label>

            <select name="equipment_id" class="form-select" required>

                <option value="">Select Equipment</option>

                <?php while ($equipment = $equipmentResult->fetch_assoc()): ?>

                    <option
                        value="<?= (int)$equipment['EquipmentId'] ?>"
                        <?= (($_POST['equipment_id'] ?? '') == $equipment['EquipmentId']) ? 'selected' : '' ?>
                    >
                        <?= htmlspecialchars($equipment['EquipmentName']) ?>
                        (<?= htmlspecialchars($equipment['SerialNumber']) ?>)
                        - <?= htmlspecialchars($equipment['AvailabilityStatus']) ?>
                    </option>

                <?php endwhile; ?>

            </select>

            <div class="form-help">
                Equipment that is Reserved or already Under Maintenance cannot be selected.
            </div>

        </div>

        <div class="mb-3">

            <label>Maintenance Type *</label>

            <select name="maintenance_type" class="form-select" required>

                <option value="">Select Maintenance Type</option>

                <option value="Routine Maintenance"
                    <?= ($_POST['maintenance_type'] ?? '') === 'Routine Maintenance' ? 'selected' : '' ?>>
                    Routine Maintenance
                </option>

                <option value="Repair"
                    <?= ($_POST['maintenance_type'] ?? '') === 'Repair' ? 'selected' : '' ?>>
                    Repair
                </option>

                <option value="Inspection"
                    <?= ($_POST['maintenance_type'] ?? '') === 'Inspection' ? 'selected' : '' ?>>
                    Inspection
                </option>

                <option value="Calibration"
                    <?= ($_POST['maintenance_type'] ?? '') === 'Calibration' ? 'selected' : '' ?>>
                    Calibration
                </option>

                <option value="Other"
                    <?= ($_POST['maintenance_type'] ?? '') === 'Other' ? 'selected' : '' ?>>
                    Other
                </option>

            </select>

        </div>

        <div class="mb-3">

            <label>Description</label>

            <textarea
                name="description"
                class="form-control"
                rows="4"
                placeholder="Enter maintenance details..."
            ><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>

        </div>

        <div class="row">

            <div class="col-md-6 mb-3">

                <label>Start Date *</label>

                <input
                    type="date"
                    name="start_date"
                    class="form-control"
                    value="<?= htmlspecialchars($_POST['start_date'] ?? date('Y-m-d')) ?>"
                    required
                >

            </div>

            <div class="col-md-6 mb-3">

                <label>End Date</label>

                <input
                    type="date"
                    name="end_date"
                    class="form-control"
                    value="<?= htmlspecialchars($_POST['end_date'] ?? '') ?>"
                >

            </div>

        </div>

        <div class="mb-3">

            <label>Maintenance Status *</label>

            <select name="status" class="form-select" required>

                <option value="In Progress"
                    <?= ($_POST['status'] ?? 'In Progress') === 'In Progress' ? 'selected' : '' ?>>
                    In Progress
                </option>

                <option value="Completed"
                    <?= ($_POST['status'] ?? '') === 'Completed' ? 'selected' : '' ?>>
                    Completed
                </option>

            </select>

            <div class="form-help">
                In Progress automatically changes the equipment status to Under Maintenance.
            </div>

        </div>

        <div class="form-actions">

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save"></i>
                Save Maintenance Record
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
