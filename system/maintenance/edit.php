
<?php
require_once __DIR__ . '/../init.php';

date_default_timezone_set('Asia/Colombo');

$db = dbConn();

$pageTitle = 'Edit Maintenance Record';
$activePage = 'maintenance';


/* =====================================================
   CSRF TOKEN
===================================================== */

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];

$today = date('Y-m-d');


/* =====================================================
   VALIDATE MAINTENANCE ID
===================================================== */

$maintenanceId = (int)($_GET['id'] ?? $_POST['maintenance_id'] ?? 0);

if ($maintenanceId <= 0) {
    header('Location: manage.php');
    exit;
}


/* =====================================================
   DATE VALIDATION HELPER
===================================================== */

function validEditMaintenanceDate($date)
{
    if (!is_string($date) || $date === '') {
        return false;
    }

    $dateObject = DateTime::createFromFormat('!Y-m-d', $date);

    return $dateObject && $dateObject->format('Y-m-d') === $date;
}


/* =====================================================
   FETCH MAINTENANCE RECORD
===================================================== */

$stmt = $db->prepare("
    SELECT
        m.*,
        e.EquipmentName,
        e.SerialNumber,
        e.EquipmentImage,
        e.Category,
        e.AvailabilityStatus
    FROM maintenance m
    INNER JOIN equipment e
        ON m.EquipmentId = e.EquipmentId
    WHERE m.MaintenanceId = ?
");

$stmt->bind_param('i', $maintenanceId);
$stmt->execute();

$maintenance = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$maintenance) {
    header('Location: manage.php?error=notfound');
    exit;
}


/* =====================================================
   FETCH MAINTENANCE TYPES
===================================================== */

$typeResult = $db->query("
    SELECT mtid, mttype
    FROM maintaintype
    WHERE status = 1
    ORDER BY mttype ASC
");

if (!$typeResult) {
    die('Unable to load maintenance types.');
}

$maintenanceTypes = [];

while ($row = $typeResult->fetch_assoc()) {
    $maintenanceTypes[] = $row;
}


/* =====================================================
   GET CURRENT MAINTENANCE TYPE ID
===================================================== */

$maintenanceTypeId = '';

foreach ($maintenanceTypes as $type) {

    if ($type['mttype'] === $maintenance['MaintenanceType']) {
        $maintenanceTypeId = $type['mtid'];
        break;
    }
}


/* =====================================================
   INITIAL FORM VALUES
===================================================== */

$formType = $maintenanceTypeId;
$formDescription = $maintenance['Description'] ?? '';
$formStartDate = $maintenance['StartDate'];
$formEndDate = $maintenance['EndDate'] ?? '';

/*
   The minimum End Date is always the current date
   when the edit page is loaded.

   The previous End Date is not used as a restriction.
*/

$minimumEndDate = $today;


/* =====================================================
   PROCESS FORM
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $formType = trim($_POST['maintenance_type'] ?? '');
    $formDescription = trim(dataClean($_POST['description'] ?? ''));

    // Preserve the original Start Date.
    $formStartDate = $maintenance['StartDate'];

    $formEndDate = trim($_POST['end_date'] ?? '');

    // Get the actual date when the user submits the edit form.
    $editingDate = date('Y-m-d');


    /* CSRF VALIDATION */

    if (
        empty($_SESSION['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token'] ?? ''
        )
    ) {
        $errors['general'] = 'Invalid security token. Please refresh the page.';
    }


    /* MAINTENANCE TYPE VALIDATION */

    if (
        $formType === '' ||
        !filter_var($formType, FILTER_VALIDATE_INT) ||
        (int)$formType <= 0
    ) {

        $errors['maintenance_type'] = 'Please select a valid maintenance type.';

    } else {

        $validTypeIds = array_column($maintenanceTypes, 'mtid');

        if (!in_array((int)$formType, array_map('intval', $validTypeIds), true)) {
            $errors['maintenance_type'] = 'Selected maintenance type is unavailable.';
        }
    }


    /* START DATE VALIDATION */

    if (
        $formStartDate === '' ||
        !validEditMaintenanceDate($formStartDate)
    ) {
        $errors['start_date'] = 'The original start date is invalid.';
    }


    /* END DATE VALIDATION */

    if (
        $formEndDate === '' ||
        !validEditMaintenanceDate($formEndDate)
    ) {

        $errors['end_date'] = 'Please enter a valid end date.';

    } elseif ($formEndDate < $editingDate) {

        $errors['end_date'] = 'End date cannot be earlier than the editing date.';

    } elseif (
        validEditMaintenanceDate($formStartDate) &&
        $formEndDate < $formStartDate
    ) {

        $errors['end_date'] = 'End date cannot be earlier than the maintenance start date.';

    }


    /* DESCRIPTION VALIDATION */

    if (mb_strlen($formDescription) > 1000) {
        $errors['description'] = 'Description cannot exceed 1000 characters.';
    }


    /* =====================================================
       UPDATE MAINTENANCE RECORD
    ===================================================== */

    if (empty($errors)) {

        $transactionStarted = false;

        try {

            $db->begin_transaction();
            $transactionStarted = true;


            /* GET SELECTED MAINTENANCE TYPE */

            $typeId = (int)$formType;

            $stmt = $db->prepare("
                SELECT mttype
                FROM maintaintype
                WHERE mtid = ?
                AND status = 1
            ");

            $stmt->bind_param('i', $typeId);
            $stmt->execute();

            $typeRecord = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$typeRecord) {
                throw new Exception('Selected maintenance type is unavailable.');
            }

            $maintenanceType = $typeRecord['mttype'];


            /* LOCK MAINTENANCE RECORD */

            $stmt = $db->prepare("
                SELECT EquipmentId, StartDate
                FROM maintenance
                WHERE MaintenanceId = ?
                FOR UPDATE
            ");

            $stmt->bind_param('i', $maintenanceId);
            $stmt->execute();

            $currentRecord = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$currentRecord) {
                throw new Exception('Maintenance record not found.');
            }

            $equipmentId = (int)$currentRecord['EquipmentId'];

            // Preserve the original Start Date.
            $formStartDate = $currentRecord['StartDate'];

            if (!validEditMaintenanceDate($formStartDate)) {
                throw new Exception('The existing maintenance start date is invalid.');
            }


            /* REVALIDATE END DATE */

            // Check the actual current date again before updating.
            $lockedToday = date('Y-m-d');

            if (
                !validEditMaintenanceDate($formEndDate) ||
                $formEndDate < $lockedToday
            ) {
                throw new Exception(
                    'Invalid end date. Please select today or a future date.'
                );
            }

            if ($formEndDate < $formStartDate) {
                throw new Exception(
                    'End date cannot be earlier than the maintenance start date.'
                );
            }


            /* LOCK EQUIPMENT RECORD */

            $stmt = $db->prepare("
                SELECT AvailabilityStatus
                FROM equipment
                WHERE EquipmentId = ?
                FOR UPDATE
            ");

            $stmt->bind_param('i', $equipmentId);
            $stmt->execute();

            $equipment = $stmt->get_result()->fetch_assoc();

            $stmt->close();

            if (!$equipment) {
                throw new Exception('Equipment record not found.');
            }


            /* CALCULATE MAINTENANCE PERIOD */

            $start = new DateTime($formStartDate);
            $end = new DateTime($formEndDate);

            // Inclusive maintenance period.
            $period = (int)$start->diff($end)->days + 1;


            /* SET MAINTENANCE STATUS AUTOMATICALLY */

            $formStatus = 'In Progress';

            $completedDate = null;
            $actualPeriod = null;


            /* UPDATE MAINTENANCE RECORD */

            $stmt = $db->prepare("
                UPDATE maintenance
                SET
                    MaintenanceType = ?,
                    Description = ?,
                    StartDate = ?,
                    EndDate = ?,
                    Period = ?,
                    Status = ?,
                    CompletedDate = ?,
                    ActualPeriod = ?
                WHERE MaintenanceId = ?
            ");

            $stmt->bind_param(
                'ssssissii',
                $maintenanceType,
                $formDescription,
                $formStartDate,
                $formEndDate,
                $period,
                $formStatus,
                $completedDate,
                $actualPeriod,
                $maintenanceId
            );

            $stmt->execute();
            $stmt->close();


            /* UPDATE EQUIPMENT AVAILABILITY */

            $stmt = $db->prepare("
                UPDATE equipment
                SET AvailabilityStatus = 'Under Maintenance'
                WHERE EquipmentId = ?
            ");

            $stmt->bind_param('i', $equipmentId);
            $stmt->execute();
            $stmt->close();


            /* COMMIT TRANSACTION */

            $db->commit();
            $transactionStarted = false;


            /* SUCCESS MESSAGE AFTER EDITING */

            $_SESSION['maintenance_message'] = [
                'type' => 'success',
                'text' => 'Maintenance record updated successfully.'
            ];

            header('Location: manage.php');
            exit();


        } catch (Throwable $e) {

            if ($transactionStarted) {
                $db->rollback();
            }

            $errors['general'] = $e->getMessage();
        }
    }
}


/* =====================================================
   PAGE CONTENT
===================================================== */

ob_start();
?>

<style>

/* PAGE HEADING */

.maintenance-heading {
    color: #102a43;
    font-size: 23px;
    font-weight: 700;
    margin-bottom: 5px;
}

.maintenance-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 24px;
}


/* FORM CARD */

.maintenance-form-card {
    width: 100%;
    background: #ffffff;
    border: 1px solid #e4eaf1;
    border-radius: 10px;
    padding: 25px;
    box-shadow: 0 4px 15px rgba(16, 42, 67, 0.035);
}


/* SECTION HEADING */

.maintenance-section-title {
    color: #244e70;
    font-size: 13px;
    font-weight: 700;
    padding-bottom: 12px;
    margin: 8px 0 20px;
    border-bottom: 1px solid #e8edf3;
}

.maintenance-form-card label {
    display: block;
    color: #344f68;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 8px;
}


/* INPUTS */

.maintenance-form-card .form-control,
.maintenance-form-card .form-select {
    min-height: 43px;
    padding: 9px 12px;
    font-size: 13px;
    color: #344f68;
    background-color: #fbfcfe;
    border: 1px solid #dce4ed;
    border-radius: 6px;
    box-shadow: none;
}

.maintenance-form-card textarea.form-control {
    min-height: 110px;
    resize: vertical;
}

.maintenance-form-card .form-control:focus,
.maintenance-form-card .form-select:focus {
    background-color: #ffffff;
    border-color: #397da9;
    box-shadow: 0 0 0 3px rgba(57, 125, 169, 0.09);
}


/* READ-ONLY START DATE */

.maintenance-form-card input[readonly] {
    background-color: #edf2f6;
    color: #71869d;
    cursor: not-allowed;
}


/* EQUIPMENT INFORMATION */

.equipment-selection-area {
    padding: 16px;
    background: #f8fafc;
    border: 1px solid #e4eaf1;
    border-radius: 9px;
}

.selected-equipment {
    display: flex;
    align-items: center;
    gap: 20px;
    padding: 20px;
    background: #e5f2ff;
    border: 2px solid #1976b9;
    border-left: 7px solid #07558c;
    border-radius: 10px;
    box-shadow: 0 4px 12px rgba(7, 85, 140, 0.15);
}

.selected-equipment-image-wrapper {
    width: 120px;
    height: 110px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border: 2px solid #b7d7f0;
    border-radius: 9px;
    background: #ffffff;
}

.selected-equipment-image {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.equipment-image-placeholder {
    color: #9aabba;
    font-size: 25px;
}

.selected-equipment-details {
    flex: 1;
    min-width: 0;
}

.selected-equipment-label {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 12px;
    margin-bottom: 10px;
    color: #ffffff;
    background: #198754;
    border-radius: 5px;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.5px;
}

.selected-equipment-name {
    display: block;
    color: #073e65;
    font-size: 17px;
    font-weight: 800;
    margin-bottom: 8px;
}

.selected-equipment-serial,
.selected-equipment-category,
.selected-equipment-status {
    display: block;
    color: #345d7d;
    font-size: 12px;
    font-weight: 600;
    margin-top: 5px;
}


/* HELP TEXT */

.form-help {
    color: #71869d;
    font-size: 11px;
    margin-top: 7px;
}


/* VALIDATION */

.field-error {
    display: block;
    color: #dc3545;
    font-size: 11px;
    margin-top: 6px;
}

.has-error {
    border-color: #dc3545 !important;
}


/* STATUS INFORMATION */

.maintenance-status-info {
    background: #f0f6fb;
    border: 1px solid #dceaf5;
    border-radius: 7px;
    padding: 12px 14px;
    color: #345c7b;
    font-size: 12px;
}


/* BUTTONS */

.maintenance-form-card .btn {
    min-height: 39px;
    padding: 9px 17px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
}

.maintenance-form-card .btn-primary {
    background-color: #245f87;
    border-color: #245f87;
}

.maintenance-form-card .btn-primary:hover {
    background-color: #194b6e;
    border-color: #194b6e;
}

.maintenance-form-card .btn-secondary {
    color: #52677b;
    background-color: #f7f9fb;
    border-color: #dce4ed;
}

.maintenance-form-card .btn-secondary:hover {
    background-color: #edf2f6;
}


/* BACK BUTTON */

.equipment-back-btn {
    background-color: #245f87;
    border-color: #245f87;
    font-size: 12px;
    font-weight: 600;
    padding: 10px 20px;
    border-radius: 6px;
}

.equipment-back-btn:hover {
    background-color: #194b6e;
    border-color: #194b6e;
}


/* RESPONSIVE */

@media (max-width: 767px) {

    .maintenance-form-card {
        padding: 18px;
    }

}

@media (max-width: 575px) {

    .selected-equipment {
        flex-wrap: wrap;
        gap: 12px;
    }

    .selected-equipment-image-wrapper {
        width: 90px;
        height: 90px;
    }

    .selected-equipment-name {
        font-size: 14px;
    }

}

</style>


<!-- PAGE HEADING -->

<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

    <div>

        <h2 class="maintenance-heading">
            Edit Maintenance Record
        </h2>

        <p class="maintenance-description">
            Update the maintenance period and maintenance information.
        </p>

    </div>

    <a href="manage.php" class="btn btn-primary equipment-back-btn">
        <i class="fas fa-chevron-left me-2"></i>
        Back
    </a>

</div>


<!-- MAINTENANCE FORM -->

<div class="maintenance-form-card">

    <form method="POST"
          action="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>"
          novalidate>

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
        >

        <input
            type="hidden"
            name="maintenance_id"
            value="<?= (int)$maintenanceId ?>"
        >


        <!-- GENERAL ERROR -->

        <?php if (!empty($errors['general'])): ?>

            <div class="alert alert-danger py-2 mb-4">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?= htmlspecialchars($errors['general']) ?>
            </div>

        <?php endif; ?>


        <!-- EQUIPMENT DETAILS -->

        <h5 class="maintenance-section-title">
            Equipment Details
        </h5>

        <div class="equipment-selection-area mb-4">

            <div class="selected-equipment">

                <div class="selected-equipment-image-wrapper">

                    <?php if (!empty($maintenance['EquipmentImage'])): ?>

                        <img
                            src="/labnexa/system/uploads/equipment/<?= rawurlencode(basename($maintenance['EquipmentImage'])) ?>"
                            class="selected-equipment-image"
                            alt="Equipment image"
                            onerror="this.style.display='none';"
                        >

                    <?php else: ?>

                        <i class="fas fa-image equipment-image-placeholder"></i>

                    <?php endif; ?>

                </div>


                <div class="selected-equipment-details">

                    <div class="selected-equipment-label">
                        <i class="fas fa-check-circle"></i>
                        EQUIPMENT ASSIGNED
                    </div>

                    <span class="selected-equipment-name">
                        <?= htmlspecialchars($maintenance['EquipmentName']) ?>
                    </span>

                    <span class="selected-equipment-serial">
                        Serial Number:
                        <?= htmlspecialchars($maintenance['SerialNumber']) ?>
                    </span>

                    <span class="selected-equipment-category">
                        Category:
                        <?= htmlspecialchars($maintenance['Category'] ?? 'Uncategorized') ?>
                    </span>

                    <span class="selected-equipment-status">
                        Equipment Status:
                        Under Maintenance
                    </span>

                </div>

            </div>

            <div class="form-help">
                The equipment assigned to this maintenance record cannot be changed.
            </div>

        </div>


        <!-- MAINTENANCE INFORMATION -->

        <h5 class="maintenance-section-title">
            Maintenance Information
        </h5>


        <!-- MAINTENANCE TYPE -->

        <div class="mb-4">

            <label for="maintenance_type">
                Maintenance Type <span class="text-danger">*</span>
            </label>

            <select
                name="maintenance_type"
                id="maintenance_type"
                class="form-select <?= !empty($errors['maintenance_type']) ? 'has-error' : '' ?>"
                required
            >

                <option value="">Select Maintenance Type</option>

                <?php foreach ($maintenanceTypes as $type): ?>

                    <option
                        value="<?= (int)$type['mtid'] ?>"
                        <?= (string)$formType === (string)$type['mtid'] ? 'selected' : '' ?>
                    >
                        <?= htmlspecialchars($type['mttype']) ?>
                    </option>

                <?php endforeach; ?>

                <?php
                $currentTypeExists = false;

                foreach ($maintenanceTypes as $type) {
                    if ($type['mttype'] === $maintenance['MaintenanceType']) {
                        $currentTypeExists = true;
                        break;
                    }
                }
                ?>

                <?php if (!$currentTypeExists): ?>

                    <option value="" disabled>
                        Current type: <?= htmlspecialchars($maintenance['MaintenanceType']) ?> (Inactive)
                    </option>

                <?php endif; ?>

            </select>

            <?php if (!empty($errors['maintenance_type'])): ?>

                <span class="field-error">
                    <?= htmlspecialchars($errors['maintenance_type']) ?>
                </span>

            <?php endif; ?>

        </div>


        <!-- DESCRIPTION -->

        <div class="mb-4">

            <label for="description">
                Description
            </label>

            <textarea
                name="description"
                id="description"
                class="form-control <?= !empty($errors['description']) ? 'has-error' : '' ?>"
                rows="4"
                maxlength="1000"
                placeholder="Enter maintenance details..."
            ><?= htmlspecialchars($formDescription) ?></textarea>

            <?php if (!empty($errors['description'])): ?>

                <span class="field-error">
                    <?= htmlspecialchars($errors['description']) ?>
                </span>

            <?php endif; ?>

        </div>


        <!-- MAINTENANCE PERIOD -->

        <h5 class="maintenance-section-title">
            Maintenance Period
        </h5>


        <div class="row">

            <div class="col-md-6 mb-4">

                <label for="start_date">
                    Start Date
                </label>

                <input
                    type="date"
                    name="start_date"
                    id="start_date"
                    class="form-control"
                    value="<?= htmlspecialchars($maintenance['StartDate']) ?>"
                    readonly
                >

                <div class="form-help">
                    The original start date cannot be changed.
                </div>

            </div>


            <div class="col-md-6 mb-4">

                <label for="end_date">
                    Expected End Date <span class="text-danger">*</span>
                </label>

                <input
                    type="date"
                    name="end_date"
                    id="end_date"
                    class="form-control <?= !empty($errors['end_date']) ? 'has-error' : '' ?>"
                    value="<?= htmlspecialchars($formEndDate) ?>"
                    min="<?= htmlspecialchars($minimumEndDate) ?>"
                    required
                >

                <?php if (!empty($errors['end_date'])): ?>

                    <span class="field-error">
                        <?= htmlspecialchars($errors['end_date']) ?>
                    </span>

                <?php endif; ?>

                <div class="form-help">
                    You can select the editing date or any future date.
                </div>

            </div>

        </div>


        <div class="maintenance-status-info mb-4">

            <i class="fas fa-calendar-alt me-2"></i>

            The maintenance status will automatically be set to
            <strong>In Progress</strong>. The expected maintenance
            period will be recalculated using the selected end date.

        </div>


        <!-- FORM BUTTONS -->

        <div class="d-flex justify-content-end gap-2 mt-4">

            <a href="manage.php" class="btn btn-secondary">
                Cancel
            </a>

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save me-2"></i>
                Update Maintenance Record
            </button>

        </div>

    </form>

</div>


<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';

?>
