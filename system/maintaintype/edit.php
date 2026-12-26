
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Edit Maintenance Type';
$activePage = 'maintaintype';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];
$maintenanceType = '';
$maintenanceTypeId = 0;


/* =====================================================
   GET MAINTENANCE TYPE DETAILS
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $maintenanceTypeId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

    if (!$maintenanceTypeId) {
        header('Location: manage.php');
        exit();
    }

    $stmt = $db->prepare("
        SELECT mtid, mttype, status
        FROM maintaintype
        WHERE mtid = ?
    ");

    $stmt->bind_param('i', $maintenanceTypeId);
    $stmt->execute();

    $maintenanceRecord = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$maintenanceRecord) {
        $_SESSION['maintaintype_message'] = [
            'type' => 'danger',
            'text' => 'Maintenance type not found.'
        ];

        header('Location: manage.php');
        exit();
    }

    $maintenanceType = $maintenanceRecord['mttype'];
}


/* =====================================================
   UPDATE MAINTENANCE TYPE
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $maintenanceTypeId = filter_input(
        INPUT_POST,
        'id',
        FILTER_VALIDATE_INT
    );

    $maintenanceType = trim(dataClean($_POST['mttype'] ?? ''));

    /* CSRF VALIDATION */

    if (!hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )) {
        $errors['general'] = 'Invalid request. Please try again.';
    }


    /* MAINTENANCE TYPE ID VALIDATION */

    if (!$maintenanceTypeId) {
        $errors['general'] = 'Invalid maintenance type selected.';
    }


    /* REQUIRED VALIDATION */

    if ($maintenanceType === '') {
        $errors['mttype'] = 'Please enter a maintenance type.';
    } elseif (mb_strlen($maintenanceType) > 100) {
        $errors['mttype'] = 'Maintenance type cannot exceed 100 characters.';
    }


    /* CHECK WHETHER MAINTENANCE TYPE EXISTS */

    if (empty($errors)) {

        $check = $db->prepare("
            SELECT mtid
            FROM maintaintype
            WHERE mtid = ?
        ");

        $check->bind_param('i', $maintenanceTypeId);
        $check->execute();

        $existingRecord = $check->get_result()->fetch_assoc();
        $check->close();

        if (!$existingRecord) {
            $errors['general'] = 'Maintenance type not found.';
        }
    }


    /* DUPLICATE MAINTENANCE TYPE VALIDATION */

    if (empty($errors)) {

        $check = $db->prepare("
            SELECT mtid
            FROM maintaintype
            WHERE LOWER(mttype) = LOWER(?)
            AND mtid != ?
        ");

        $check->bind_param('si', $maintenanceType, $maintenanceTypeId);
        $check->execute();

        $duplicate = $check->get_result()->fetch_assoc();
        $check->close();

        if ($duplicate) {
            $errors['mttype'] = 'This maintenance type already exists.';
        }
    }


    /* UPDATE DATABASE */

    if (empty($errors)) {

        $stmt = $db->prepare("
            UPDATE maintaintype
            SET mttype = ?
            WHERE mtid = ?
        ");

        $stmt->bind_param('si', $maintenanceType, $maintenanceTypeId);

        if ($stmt->execute()) {

            $_SESSION['maintaintype_message'] = [
                'type' => 'success',
                'text' => 'Maintenance type updated successfully.'
            ];

            $stmt->close();

            header('Location: manage.php');
            exit();

        } else {

            $errors['general'] = 'Unable to update the maintenance type.';
        }

        $stmt->close();
    }
}


/* =====================================================
   PAGE CONTENT
===================================================== */

ob_start();
?>

<style>

/* PAGE HEADING */

.maintaintype-heading {
    color: #102a43;
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 5px;
}

.maintaintype-description {
    color: #71869d;
    font-size: 12px;
    font-weight: 400;
    margin-bottom: 0;
}


/* MAINTENANCE TYPE CARD */

.maintaintype-card {
    background: #ffffff;
    border: 1px solid #e4eaf1;
    border-radius: 10px;
    padding: 25px;
    box-shadow: 0 4px 15px rgba(16, 42, 67, 0.035);
}


/* CARD SECTION HEADING */

.maintaintype-card-title {
    color: #244e70;
    font-size: 13px;
    font-weight: 700;
    padding-bottom: 12px;
    margin: 0 0 22px;
    border-bottom: 1px solid #e8edf3;
}


/* FORM */

.maintaintype-form label {
    display: block;
    color: #344f68;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 8px;
}

.maintaintype-form .form-control {
    min-height: 43px;
    padding: 9px 12px;
    font-size: 13px;
    color: #344f68;
    background-color: #fbfcfe;
    border: 1px solid #dce4ed;
    border-radius: 6px;
    box-shadow: none;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.maintaintype-form .form-control:focus {
    background-color: #ffffff;
    border-color: #397da9;
    box-shadow: 0 0 0 3px rgba(57, 125, 169, 0.09);
}


/* VALIDATION MESSAGE */

.maintaintype-form .text-danger {
    display: block;
    font-size: 11px;
    margin-top: 6px;
}


/* BUTTONS */

.maintaintype-btn {
    min-height: 39px;
    padding: 9px 17px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
}

.maintaintype-form .btn-primary {
    background-color: #245f87;
    border-color: #245f87;
}

.maintaintype-form .btn-primary:hover {
    background-color: #194b6e;
    border-color: #194b6e;
}

.maintaintype-form .btn-secondary {
    color: #52677b;
    background-color: #f7f9fb;
    border-color: #dce4ed;
}

.maintaintype-form .btn-secondary:hover {
    color: #344f68;
    background-color: #edf2f6;
    border-color: #dce4ed;
}


/* RESPONSIVE DESIGN */

@media (max-width: 767px) {

    .maintaintype-card {
        padding: 18px;
    }

}

</style>


<!-- PAGE HEADING -->

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4">

    <div>

        <h2 class="maintaintype-heading">
            Edit Maintenance Type
        </h2>

        <p class="maintaintype-description">
            Update the details of an existing maintenance type.
        </p>

    </div>

</div>


<!-- MAINTENANCE TYPE FORM -->

<div class="row">

    <div class="col-lg-6 col-md-8">

        <div class="maintaintype-card">

            <?php if (!empty($errors['general'])): ?>

                <div class="alert alert-danger">
                    <?= htmlspecialchars($errors['general']) ?>
                </div>

            <?php endif; ?>


            <form
                action="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>"
                method="POST"
                class="maintaintype-form"
            >

                <input
                    type="hidden"
                    name="id"
                    value="<?= (int)$maintenanceTypeId ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                >


                <!-- SECTION HEADING -->

                <h5 class="maintaintype-card-title">
                    Maintenance Type Details
                </h5>


                <!-- MAINTENANCE TYPE NAME -->

                <div class="mb-4">

                    <label for="mttype">
                        Maintenance Type <span class="text-danger">*</span>
                    </label>

                    <input
                        type="text"
                        class="form-control"
                        id="mttype"
                        name="mttype"
                        placeholder="Enter maintenance type"
                        maxlength="100"
                        value="<?= htmlspecialchars($maintenanceType) ?>"
                        required
                    >

                    <?php if (!empty($errors['mttype'])): ?>

                        <small class="text-danger">
                            <?= htmlspecialchars($errors['mttype']) ?>
                        </small>

                    <?php endif; ?>

                </div>


                <!-- FORM BUTTONS -->

                <div class="d-flex justify-content-end gap-2">

                    <a href="manage.php" class="btn btn-secondary maintaintype-btn">
                        <i class="fas fa-chevron-left me-2"></i>
                        Back
                    </a>

                    <button type="submit" class="btn btn-primary maintaintype-btn">
                        <i class="fas fa-save me-2"></i>
                        Update Maintenance Type
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>


<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';

?>
