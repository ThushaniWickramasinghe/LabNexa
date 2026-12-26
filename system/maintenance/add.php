
<?php
require_once __DIR__ . '/../init.php';

/* Always use Sri Lankan local time */
date_default_timezone_set('Asia/Colombo');

$db = dbConn();

$pageTitle = 'Add Maintenance Record';
$activePage = 'maintenance';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];

$equipmentId = '';
$maintenanceTypeId = '';
$description = '';
$endDate = '';

/* Current date in Sri Lanka */
$today = (new DateTimeImmutable(
    'now',
    new DateTimeZone('Asia/Colombo')
))->format('Y-m-d');


/* =====================================================
   EQUIPMENT IMAGE PATH
===================================================== */

function equipmentImagePath($image)
{
    if (empty($image)) {
        return '';
    }

    return '/labnexa/system/uploads/equipment/' .
        rawurlencode(basename($image));
}


/* =====================================================
   FETCH AVAILABLE EQUIPMENT
===================================================== */

$equipmentResult = $db->query("
    SELECT EquipmentId, EquipmentName, SerialNumber,
           EquipmentImage, Category
    FROM equipment
    WHERE AvailabilityStatus = 'Available'
    ORDER BY EquipmentName ASC
");

if (!$equipmentResult) {
    die('Unable to load equipment.');
}

$equipmentList = [];
$equipmentCategories = [];

while ($row = $equipmentResult->fetch_assoc()) {

    $equipmentList[] = $row;

    if (!empty($row['Category'])) {
        $equipmentCategories[] = $row['Category'];
    }
}

$equipmentCategories = array_values(
    array_unique($equipmentCategories)
);

sort($equipmentCategories);


/* =====================================================
   FETCH ACTIVE MAINTENANCE TYPES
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
   DATE VALIDATION HELPER
===================================================== */

function validMaintenanceDate($date)
{
    $dateObject = DateTime::createFromFormat('!Y-m-d', $date);

    return $dateObject && $dateObject->format('Y-m-d') === $date;
}


/* =====================================================
   PROCESS FORM
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /*
       Generate the date when the administrator submits
       the maintenance form, using Sri Lankan local time.
    */

    $startDate = (new DateTimeImmutable(
        'now',
        new DateTimeZone('Asia/Colombo')
    ))->format('Y-m-d');

    /* Use the same date for validation and display */
    $today = $startDate;

    $equipmentId = trim($_POST['equipment_id'] ?? '');
    $maintenanceTypeId = trim($_POST['maintenance_type'] ?? '');
    $description = trim(dataClean($_POST['description'] ?? ''));
    $endDate = trim($_POST['end_date'] ?? '');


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


    /* EQUIPMENT VALIDATION */

    if ($equipmentId === '') {

        $errors['equipment_id'] = 'Please select equipment.';

    } elseif (
        !filter_var($equipmentId, FILTER_VALIDATE_INT) ||
        (int)$equipmentId <= 0
    ) {

        $errors['equipment_id'] = 'Please select valid equipment.';
    }


    /* MAINTENANCE TYPE VALIDATION */

    if ($maintenanceTypeId === '') {

        $errors['maintenance_type'] = 'Please select a maintenance type.';

    } elseif (
        !filter_var($maintenanceTypeId, FILTER_VALIDATE_INT) ||
        (int)$maintenanceTypeId <= 0
    ) {

        $errors['maintenance_type'] = 'Please select a valid maintenance type.';
    }


    /* END DATE VALIDATION */

    if ($endDate === '') {

        $errors['end_date'] = 'Please select an end date.';

    } elseif (!validMaintenanceDate($endDate)) {

        $errors['end_date'] = 'Please enter a valid end date.';

    } elseif ($endDate < $today) {

        $errors['end_date'] = 'End date cannot be earlier than today.';
    }


    /* DESCRIPTION VALIDATION */

    if (mb_strlen($description) > 1000) {
        $errors['description'] = 'Description cannot exceed 1000 characters.';
    }


    /* =====================================================
       SAVE MAINTENANCE RECORD
    ===================================================== */

    if (empty($errors)) {

        $transactionStarted = false;

        try {

            $db->begin_transaction();
            $transactionStarted = true;


            /* CHECK ACTIVE MAINTENANCE TYPE */

            $typeId = (int)$maintenanceTypeId;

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


            /* CALCULATE MAINTENANCE PERIOD */

            $start = new DateTime($startDate);
            $end = new DateTime($endDate);

            $period = (int)$start->diff($end)->days + 1;


            /* LOCK AND CHECK EQUIPMENT */

            $selectedEquipmentId = (int)$equipmentId;

            $stmt = $db->prepare("
                SELECT AvailabilityStatus
                FROM equipment
                WHERE EquipmentId = ?
                FOR UPDATE
            ");

            $stmt->bind_param('i', $selectedEquipmentId);
            $stmt->execute();

            $equipment = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$equipment) {
                throw new Exception('Selected equipment was not found.');
            }

            if ($equipment['AvailabilityStatus'] !== 'Available') {
                throw new Exception(
                    'This equipment is no longer available. Please select another device.'
                );
            }


            /* INSERT MAINTENANCE RECORD */

            $status = 'In Progress';

            $stmt = $db->prepare("
                INSERT INTO maintenance (
                    EquipmentId,
                    MaintenanceType,
                    Description,
                    StartDate,
                    EndDate,
                    Period,
                    Status
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                'issssis',
                $selectedEquipmentId,
                $maintenanceType,
                $description,
                $startDate,
                $endDate,
                $period,
                $status
            );

            $stmt->execute();
            $stmt->close();


            /* UPDATE EQUIPMENT STATUS */

            $stmt = $db->prepare("
                UPDATE equipment
                SET AvailabilityStatus = 'Under Maintenance'
                WHERE EquipmentId = ?
                AND AvailabilityStatus = 'Available'
            ");

            $stmt->bind_param('i', $selectedEquipmentId);
            $stmt->execute();

            if ($stmt->affected_rows !== 1) {

                $stmt->close();

                throw new Exception(
                    'Unable to update equipment status. Please try again.'
                );
            }

            $stmt->close();


            /* COMMIT TRANSACTION */

            $db->commit();
            $transactionStarted = false;

            header('Location: manage.php?success=added');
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
   GET SELECTED EQUIPMENT DETAILS
===================================================== */

$selectedEquipment = null;

if ($equipmentId !== '' && filter_var($equipmentId, FILTER_VALIDATE_INT)) {

    foreach ($equipmentList as $equipment) {

        if ((string)$equipment['EquipmentId'] === (string)$equipmentId) {
            $selectedEquipment = $equipment;
            break;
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

.maintenance-form-card input[readonly] {
    background-color: #f0f3f7;
    cursor: not-allowed;
}


/* EQUIPMENT SELECTION AREA */

.equipment-selection-area {
    padding: 16px;
    background: #f8fafc;
    border: 1px solid #e4eaf1;
    border-radius: 9px;
}

.equipment-filter-row {
    display: flex;
    gap: 10px;
    align-items: center;
    margin-bottom: 15px;
}

.equipment-search {
    flex: 1;
    min-width: 0;
}

.equipment-search .input-group-text {
    color: #71869d;
    background: #ffffff;
    border-color: #dce4ed;
    font-size: 13px;
}

.equipment-search .form-control {
    min-height: 42px;
    background: #ffffff;
}

.equipment-category-filter {
    width: 200px;
    flex-shrink: 0;
}

.equipment-category-filter .form-select {
    background-color: #ffffff;
}


/* RESET BUTTON */

.clear-filter-btn {
    min-height: 42px;
    padding: 8px 12px;
    color: #52677b;
    background: #ffffff;
    border: 1px solid #dce4ed;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}

.clear-filter-btn:hover {
    color: #245f87;
    background: #f0f6fb;
    border-color: #b9d0e2;
}


/* RESULTS HEADER */

.equipment-results-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
}

.equipment-results-title {
    color: #344f68;
    font-size: 12px;
    font-weight: 700;
    margin: 0;
}

.equipment-count {
    color: #71869d;
    font-size: 11px;
}


/* EQUIPMENT GRID */

.equipment-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    max-height: 340px;
    overflow-y: auto;
    padding: 2px 5px 5px 2px;
}

.equipment-card {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
    padding: 11px;
    background: #ffffff;
    border: 1px solid #e1e8ef;
    border-radius: 8px;
    transition: border-color 0.2s ease, background 0.2s ease;
}

.equipment-card:hover {
    border-color: #9dbdd3;
    background: #fbfdff;
}

.equipment-card.selected {
    border: 1px solid #397da9;
    background: #f0f6fb;
}

.equipment-card-image-wrapper {
    width: 76px;
    height: 76px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border: 1px solid #e4eaf1;
    border-radius: 7px;
    background: #f5f8fb;
}

.equipment-card-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.equipment-image-placeholder {
    color: #9aabba;
    font-size: 23px;
}

.equipment-card-details {
    flex: 1;
    min-width: 0;
}

.equipment-card-name {
    display: block;
    color: #244e70;
    font-size: 12px;
    font-weight: 700;
    line-height: 1.4;
    margin-bottom: 5px;
}

.equipment-card-serial {
    display: block;
    color: #71869d;
    font-size: 10px;
    margin-bottom: 4px;
    overflow-wrap: anywhere;
}

.equipment-card-category {
    display: block;
    color: #397da9;
    font-size: 10px;
    margin-bottom: 8px;
}

.equipment-select-btn {
    padding: 5px 10px;
    color: #245f87;
    background: #f0f6fb;
    border: 1px solid #d5e5f0;
    border-radius: 5px;
    font-size: 10px;
    font-weight: 600;
    cursor: pointer;
}

.equipment-select-btn:hover {
    color: #ffffff;
    background: #245f87;
    border-color: #245f87;
}

.equipment-card.selected .equipment-select-btn {
    color: #ffffff;
    background: #245f87;
    border-color: #245f87;
}


/* NO RESULTS */

.equipment-no-results {
    grid-column: 1 / -1;
    padding: 30px 15px;
    text-align: center;
    color: #71869d;
    background: #ffffff;
    border: 1px dashed #dce4ed;
    border-radius: 7px;
}

.equipment-no-results i {
    display: block;
    font-size: 25px;
    margin-bottom: 10px;
    color: #a7b6c4;
}

.equipment-no-results strong {
    display: block;
    color: #52677b;
    font-size: 12px;
    margin-bottom: 5px;
}

.equipment-no-results span {
    font-size: 11px;
}


/* SELECTED EQUIPMENT */

.selected-equipment {
    display: flex;
    align-items: center;
    gap: 20px;
    padding: 20px;
    margin-top: 20px;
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
.selected-equipment-category {
    display: block;
    color: #345d7d;
    font-size: 12px;
    font-weight: 600;
    margin-top: 5px;
}

.remove-equipment {
    flex-shrink: 0;
    padding: 9px 13px;
    color: #dc3545;
    background: #ffffff;
    border: 1px solid #dc3545;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
}

.remove-equipment:hover {
    color: #ffffff;
    background: #dc3545;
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


/* RESPONSIVE */

@media (max-width: 767px) {

    .maintenance-form-card {
        padding: 18px;
    }

    .equipment-grid {
        grid-template-columns: 1fr;
    }

}

@media (max-width: 575px) {

    .equipment-filter-row {
        flex-wrap: wrap;
    }

    .equipment-search {
        flex-basis: 100%;
    }

    .equipment-category-filter {
        flex: 1;
        width: auto;
    }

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

    .remove-equipment {
        margin-left: auto;
    }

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

</style>


<!-- PAGE HEADING -->

<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

    <div>

        <h2 class="maintenance-heading">
            Add Maintenance Record
        </h2>

        <p class="maintenance-description">
            Record maintenance details for available laboratory equipment.
        </p>

    </div>

    <a href="manage.php" class="btn btn-primary equipment-back-btn">
        <i class="fas fa-chevron-left me-2"></i>
        Back
    </a>

</div>


<!-- MAINTENANCE FORM -->

<div class="maintenance-form-card">

    <form method="POST" action="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>" novalidate>

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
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


            <!-- SEARCH AND FILTER -->

            <div class="equipment-filter-row">

                <div class="input-group equipment-search">

                    <span class="input-group-text">
                        <i class="fas fa-search"></i>
                    </span>

                    <input
                        type="text"
                        id="equipment_search"
                        class="form-control"
                        placeholder="Search equipment name or serial number..."
                        autocomplete="off"
                    >

                </div>


                <div class="equipment-category-filter">

                    <select
                        id="equipment_category"
                        class="form-select"
                        aria-label="Filter by category"
                    >

                        <option value="">All Categories</option>

                        <?php foreach ($equipmentCategories as $category): ?>

                            <option value="<?= htmlspecialchars($category) ?>">
                                <?= htmlspecialchars($category) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <button
                    type="button"
                    id="clear_filters"
                    class="clear-filter-btn"
                    title="Clear search and category filter"
                >
                    <i class="fas fa-undo me-1"></i>
                    Reset
                </button>

            </div>


            <!-- EQUIPMENT RESULTS HEADER -->

            <div class="equipment-results-header">

                <h6 class="equipment-results-title">
                    <i class="fas fa-microscope me-1"></i>
                    Available Equipment
                </h6>

                <span class="equipment-count" id="equipment_count"></span>

            </div>


            <!-- EQUIPMENT CARDS -->

            <div class="equipment-grid" id="equipment_results"></div>


            <!-- SELECTED EQUIPMENT -->

            <div
                id="selected_equipment"
                class="selected-equipment"
                style="<?= $selectedEquipment ? '' : 'display:none;' ?>"
            >

                <div class="selected-equipment-image-wrapper">

                    <img
                        src="<?= htmlspecialchars(equipmentImagePath($selectedEquipment['EquipmentImage'] ?? '')) ?>"
                        class="selected-equipment-image"
                        id="selected_equipment_image"
                        alt="Selected equipment"
                        style="<?= empty($selectedEquipment['EquipmentImage']) ? 'display:none;' : '' ?>"
                        onerror="this.style.display='none';"
                    >

                    <i
                        class="fas fa-image equipment-image-placeholder"
                        id="selected_equipment_placeholder"
                        style="<?= !empty($selectedEquipment['EquipmentImage']) ? 'display:none;' : '' ?>"
                    ></i>

                </div>


                <div class="selected-equipment-details">

                    <div class="selected-equipment-label">
                        <i class="fas fa-check-circle"></i>
                        EQUIPMENT SELECTED SUCCESSFULLY
                    </div>

                    <span
                        class="selected-equipment-name"
                        id="selected_equipment_name"
                    >
                        <?= $selectedEquipment ? htmlspecialchars($selectedEquipment['EquipmentName']) : '' ?>
                    </span>

                    <span
                        class="selected-equipment-serial"
                        id="selected_equipment_serial"
                    >
                        <?= $selectedEquipment ? 'Serial Number: ' . htmlspecialchars($selectedEquipment['SerialNumber']) : '' ?>
                    </span>

                    <span
                        class="selected-equipment-category"
                        id="selected_equipment_category"
                    >
                        <?= $selectedEquipment ? 'Category: ' . htmlspecialchars($selectedEquipment['Category']) : '' ?>
                    </span>

                </div>


                <button
                    type="button"
                    id="remove_equipment"
                    class="remove-equipment"
                >
                    <i class="fas fa-times me-1"></i>
                    Remove
                </button>

            </div>


            <input
                type="hidden"
                name="equipment_id"
                id="equipment_id"
                value="<?= htmlspecialchars($equipmentId) ?>"
            >


            <?php if (!empty($errors['equipment_id'])): ?>

                <span class="field-error">
                    <?= htmlspecialchars($errors['equipment_id']) ?>
                </span>

            <?php endif; ?>


            <div class="form-help">
                Search or filter the available equipment and click Select Equipment.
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
                        <?= (string)$maintenanceTypeId === (string)$type['mtid'] ? 'selected' : '' ?>
                    >
                        <?= htmlspecialchars($type['mttype']) ?>
                    </option>

                <?php endforeach; ?>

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
            ><?= htmlspecialchars($description) ?></textarea>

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
                    id="start_date"
                    class="form-control"
                    value="<?= htmlspecialchars($today) ?>"
                    min="<?= htmlspecialchars($today) ?>"
                    max="<?= htmlspecialchars($today) ?>"
                    readonly
                >

                <div class="form-help">
                    Automatically set to today's date.
                </div>

            </div>


            <div class="col-md-6 mb-4">

                <label for="end_date">
                    End Date <span class="text-danger">*</span>
                </label>

                <input
                    type="date"
                    name="end_date"
                    id="end_date"
                    class="form-control <?= !empty($errors['end_date']) ? 'has-error' : '' ?>"
                    value="<?= htmlspecialchars($endDate) ?>"
                    min="<?= htmlspecialchars($today) ?>"
                    required
                >

                <?php if (!empty($errors['end_date'])): ?>

                    <span class="field-error">
                        <?= htmlspecialchars($errors['end_date']) ?>
                    </span>

                <?php endif; ?>

                <div class="form-help">
                    Select today or a future date.
                </div>

            </div>

        </div>


        <!-- MAINTENANCE STATUS -->

        <h5 class="maintenance-section-title">
            Maintenance Status
        </h5>


        <div class="maintenance-status-info mb-4">

            <i class="fas fa-clock me-2"></i>

            <strong>In Progress</strong>

            <span class="ms-1">
                - The maintenance status will automatically be set to In Progress when this record is saved.
            </span>

        </div>


        <div class="maintenance-status-info mb-4">

            <i class="fas fa-calendar-alt me-2"></i>

            The maintenance period will be calculated automatically in days based on the selected dates.

        </div>


        <!-- FORM BUTTONS -->

        <div class="d-flex justify-content-end gap-2 mt-4">

            <a href="manage.php" class="btn btn-secondary">
                <i class="fas fa-chevron-left me-2"></i>
                Back
            </a>

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save me-2"></i>
                Save Maintenance Record
            </button>

        </div>

    </form>

</div>


<script>

document.addEventListener('DOMContentLoaded', function () {

    const equipmentList = <?= json_encode(
        $equipmentList,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    const searchInput = document.getElementById('equipment_search');
    const categoryFilter = document.getElementById('equipment_category');

    const resultsContainer = document.getElementById('equipment_results');
    const equipmentCount = document.getElementById('equipment_count');

    const equipmentIdInput = document.getElementById('equipment_id');

    const selectedBox = document.getElementById('selected_equipment');
    const selectedName = document.getElementById('selected_equipment_name');
    const selectedSerial = document.getElementById('selected_equipment_serial');
    const selectedCategory = document.getElementById('selected_equipment_category');

    const selectedImage = document.getElementById('selected_equipment_image');
    const selectedPlaceholder = document.getElementById('selected_equipment_placeholder');

    const removeButton = document.getElementById('remove_equipment');
    const clearFiltersButton = document.getElementById('clear_filters');

    const imageBasePath = '/labnexa/system/uploads/equipment/';

    let currentSelectedId = equipmentIdInput.value;


    /* GET EQUIPMENT IMAGE PATH */

    function getEquipmentImage(image) {

        if (!image) {
            return '';
        }

        const filename = String(image)
            .split('/')
            .pop()
            .split('\\')
            .pop();

        return imageBasePath + encodeURIComponent(filename);
    }


    /* CREATE EQUIPMENT CARD */

    function createEquipmentCard(equipment) {

        const card = document.createElement('div');
        card.className = 'equipment-card';

        if (String(equipment.EquipmentId) === String(currentSelectedId)) {
            card.classList.add('selected');
        }


        /* IMAGE */

        const imageWrapper = document.createElement('div');
        imageWrapper.className = 'equipment-card-image-wrapper';

        const placeholder = document.createElement('i');
        placeholder.className = 'fas fa-image equipment-image-placeholder';

        const imagePath = getEquipmentImage(equipment.EquipmentImage);

        if (imagePath) {

            const image = document.createElement('img');

            image.className = 'equipment-card-image';
            image.alt = equipment.EquipmentName;
            image.src = imagePath;

            image.onerror = function () {
                this.remove();
                imageWrapper.appendChild(placeholder);
            };

            imageWrapper.appendChild(image);

        } else {

            imageWrapper.appendChild(placeholder);

        }


        /* DETAILS */

        const details = document.createElement('div');
        details.className = 'equipment-card-details';

        const name = document.createElement('span');
        name.className = 'equipment-card-name';
        name.textContent = equipment.EquipmentName;

        const serial = document.createElement('span');
        serial.className = 'equipment-card-serial';
        serial.textContent = 'Serial: ' + equipment.SerialNumber;

        const category = document.createElement('span');
        category.className = 'equipment-card-category';
        category.textContent = equipment.Category || 'Uncategorized';


        /* SELECT BUTTON */

        const selectButton = document.createElement('button');

        selectButton.type = 'button';
        selectButton.className = 'equipment-select-btn';

        updateSelectButton(selectButton, equipment);

        selectButton.addEventListener('click', function () {
            selectEquipment(equipment);
        });


        details.appendChild(name);
        details.appendChild(serial);
        details.appendChild(category);
        details.appendChild(selectButton);

        card.appendChild(imageWrapper);
        card.appendChild(details);

        return card;
    }


    /* UPDATE SELECT BUTTON */

    function updateSelectButton(button, equipment) {

        const isSelected =
            String(equipment.EquipmentId) === String(currentSelectedId);

        if (isSelected) {

            button.innerHTML =
                '<i class="fas fa-check me-1"></i> Selected';

        } else {

            button.innerHTML =
                '<i class="fas fa-plus me-1"></i> Select Equipment';

        }
    }


    /* DISPLAY EQUIPMENT */

    function displayEquipment() {

        const searchValue = searchInput.value.trim().toLowerCase();
        const selectedCategoryFilter = categoryFilter.value;

        resultsContainer.innerHTML = '';

        const filteredEquipment = equipmentList.filter(function (equipment) {

            const name = String(equipment.EquipmentName || '').toLowerCase();
            const serial = String(equipment.SerialNumber || '').toLowerCase();
            const category = String(equipment.Category || '');

            const matchesSearch =
                name.includes(searchValue) ||
                serial.includes(searchValue);

            const matchesCategory =
                selectedCategoryFilter === '' ||
                category === selectedCategoryFilter;

            return matchesSearch && matchesCategory;

        });


        equipmentCount.textContent =
            filteredEquipment.length + ' equipment found';


        if (filteredEquipment.length === 0) {

            const noResults = document.createElement('div');

            noResults.className = 'equipment-no-results';

            noResults.innerHTML = `
                <i class="fas fa-search"></i>
                <strong>No equipment found</strong>
                <span>Try another search term or clear the filters.</span>
            `;

            resultsContainer.appendChild(noResults);

            return;
        }


        filteredEquipment.forEach(function (equipment) {

            const card = createEquipmentCard(equipment);

            resultsContainer.appendChild(card);

        });

    }


    /* SELECT EQUIPMENT */

    function selectEquipment(equipment) {

        currentSelectedId = String(equipment.EquipmentId);

        equipmentIdInput.value = equipment.EquipmentId;

        selectedName.textContent = equipment.EquipmentName;

        selectedSerial.textContent =
            'Serial Number: ' + equipment.SerialNumber;

        selectedCategory.textContent =
            'Category: ' + (equipment.Category || 'Uncategorized');


        /* UPDATE SELECTED IMAGE */

        const imagePath = getEquipmentImage(equipment.EquipmentImage);

        selectedImage.onerror = function () {

            this.style.display = 'none';
            selectedPlaceholder.style.display = 'block';

        };

        if (imagePath) {

            selectedImage.src = imagePath;
            selectedImage.style.display = 'block';
            selectedPlaceholder.style.display = 'none';

        } else {

            selectedImage.removeAttribute('src');
            selectedImage.style.display = 'none';
            selectedPlaceholder.style.display = 'block';

        }


        /* SHOW SELECTED EQUIPMENT */

        selectedBox.style.display = 'flex';

        displayEquipment();

    }


    /* REMOVE SELECTED EQUIPMENT */

    function removeEquipment() {

        currentSelectedId = '';

        equipmentIdInput.value = '';

        selectedName.textContent = '';
        selectedSerial.textContent = '';
        selectedCategory.textContent = '';

        selectedImage.removeAttribute('src');
        selectedImage.style.display = 'none';

        selectedPlaceholder.style.display = 'block';

        selectedBox.style.display = 'none';

        displayEquipment();

    }


    /* CLEAR SEARCH AND FILTERS */

    function clearFilters() {

        searchInput.value = '';
        categoryFilter.value = '';

        displayEquipment();

        searchInput.focus();

    }


    /* EVENT LISTENERS */

    searchInput.addEventListener('input', displayEquipment);

    categoryFilter.addEventListener('change', displayEquipment);

    clearFiltersButton.addEventListener('click', clearFilters);

    removeButton.addEventListener('click', removeEquipment);


    /* INITIAL DISPLAY */

    displayEquipment();

});

</script>


<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';

?>
