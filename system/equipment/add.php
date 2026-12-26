
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Add Equipment';
$activePage = 'equipment';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];
$errors = [];

$equipmentName = '';
$category = '';
$description = '';
$availabilityStatus = 'Available';

$uploadDirectory = __DIR__ . '/../uploads/equipment/';

// Create upload directory if it does not exist.
if (!is_dir($uploadDirectory)) {
    mkdir($uploadDirectory, 0755, true);
}


/* =====================================================
   HANDLE FORM SUBMISSION
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* CSRF Validation */
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {

        $errors['general'] = 'Invalid request. Please refresh the page and try again.';

    } else {

        /* Get Submitted Values */
        $equipmentName = trim($_POST['equipment_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $description = trim($_POST['description'] ?? '');


        /* REQUIRED FIELD VALIDATION */

        if ($equipmentName === '') {
            $errors['equipment_name'] = 'Equipment name is required.';
        }


        /* CATEGORY VALIDATION */

        if ($category === '') {

            $errors['category'] = 'Please select a category.';

        } else {

            $checkCategory = $db->prepare("
                SELECT c_id
                FROM category
                WHERE c_name = ? AND c_status = 1
                LIMIT 1
            ");

            $checkCategory->bind_param('s', $category);
            $checkCategory->execute();

            if ($checkCategory->get_result()->num_rows === 0) {
                $errors['category'] = 'Please select a valid category.';
            }

            $checkCategory->close();
        }


        /* VALIDATE IMAGE */

        $imagePath = null;

        if (
            isset($_FILES['equipment_image']) &&
            $_FILES['equipment_image']['error'] !== UPLOAD_ERR_NO_FILE
        ) {

            if ($_FILES['equipment_image']['error'] !== UPLOAD_ERR_OK) {

                $errors['equipment_image'] = 'There was a problem uploading the image.';

            } elseif ($_FILES['equipment_image']['size'] > 5 * 1024 * 1024) {

                $errors['equipment_image'] = 'Image size must not exceed 5 MB.';

            } else {

                $allowedMimeTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png'
                ];

                $finfo = new finfo(FILEINFO_MIME_TYPE);

                $mimeType = $finfo->file(
                    $_FILES['equipment_image']['tmp_name']
                );

                if (!isset($allowedMimeTypes[$mimeType])) {

                    $errors['equipment_image'] = 'Only JPG, JPEG and PNG images are allowed.';

                } else {

                    $extension = $allowedMimeTypes[$mimeType];

                    $newFileName = 'equipment_' .
                        bin2hex(random_bytes(12)) .
                        '.' . $extension;

                    $destination = $uploadDirectory . $newFileName;

                    if (move_uploaded_file(
                        $_FILES['equipment_image']['tmp_name'],
                        $destination
                    )) {

                        $imagePath = 'uploads/equipment/' . $newFileName;

                    } else {

                        $errors['equipment_image'] = 'Unable to save the uploaded image.';
                    }
                }
            }
        }


        /* INSERT EQUIPMENT AND GENERATE SERIAL NUMBER */

        if (empty($errors)) {

            // Temporary unique value used until EquipmentId is generated.
            $temporarySerialNumber = 'TMP' . bin2hex(random_bytes(8));

            $db->begin_transaction();

            try {

                $stmt = $db->prepare("
                    INSERT INTO equipment (
                        SerialNumber,
                        EquipmentName,
                        Category,
                        Description,
                        EquipmentImage,
                        AvailabilityStatus
                    )
                    VALUES (?, ?, ?, ?, ?, 'Available')
                ");

                $stmt->bind_param(
                    'sssss',
                    $temporarySerialNumber,
                    $equipmentName,
                    $category,
                    $description,
                    $imagePath
                );

                if (!$stmt->execute()) {
                    throw new Exception('Unable to insert equipment.');
                }

                // Get the automatically generated EquipmentId.
                $equipmentId = $db->insert_id;

                $stmt->close();


                // Generate the LabNexa serial number.
                $serialNumber = 'LNX-EQ-' . str_pad(
                    $equipmentId,
                    4,
                    '0',
                    STR_PAD_LEFT
                );


                // Update the temporary serial number.
                $updateStmt = $db->prepare("
                    UPDATE equipment
                    SET SerialNumber = ?
                    WHERE EquipmentId = ?
                ");

                $updateStmt->bind_param(
                    'si',
                    $serialNumber,
                    $equipmentId
                );

                if (!$updateStmt->execute()) {
                    throw new Exception('Unable to generate equipment serial number.');
                }

                $updateStmt->close();

                // Save both operations permanently.
                $db->commit();

                $_SESSION['equipment_message'] = [
                    'type' => 'success',
                    'text' => 'Equipment added successfully.'
                ];

                header('Location: manage.php');
                exit();

            } catch (Exception $e) {

                // Undo database changes if anything fails.
                $db->rollback();

                // Remove uploaded image if database operation fails.
                if (
                    $imagePath &&
                    is_file($uploadDirectory . basename($imagePath))
                ) {
                    unlink($uploadDirectory . basename($imagePath));
                }

                $errors['general'] = 'Unable to add equipment. Please try again.';
            }

        } else {

            // Remove uploaded image if validation fails.
            if (
                $imagePath &&
                is_file($uploadDirectory . basename($imagePath))
            ) {
                unlink($uploadDirectory . basename($imagePath));
            }
        }
    }
}


/* =====================================================
   PAGE CONTENT
===================================================== */

ob_start();
?>

<style>
.equipment-form-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 25px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.equipment-form-title {
    color: #102a43;
    font-size: 22px;
    font-weight: 700;
}

.equipment-form-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 24px;
}

.equipment-form-card label {
    color: #294766;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 7px;
}

.equipment-form-card .form-control,
.equipment-form-card .form-select {
    min-height: 42px;
    border-color: #dce6f0;
    border-radius: 7px;
    font-size: 13px;
    box-shadow: none;
}

.equipment-form-card .form-control:focus,
.equipment-form-card .form-select:focus {
    border-color: #1769aa;
    box-shadow: 0 0 0 3px rgba(23,105,170,.1);
}

.equipment-form-card textarea.form-control {
    min-height: 100px;
}

.equipment-section-title {
    color: #1769aa;
    font-size: 14px;
    font-weight: 600;
    padding-bottom: 10px;
    margin: 15px 0 18px;
    border-bottom: 1px solid #e9eff5;
}

.equipment-image-preview {
    width: 130px;
    height: 110px;
    border: 1px dashed #cbd8e5;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    background: #f7faff;
    color: #8ba0b5;
}

.equipment-image-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

/* VALIDATION ERROR STYLES */

.field-error {
    display: block;
    color: #dc3545;
    font-size: 12px;
    margin-top: 5px;
}

.has-error {
    border-color: #dc3545 !important;
}

/* BUTTON STYLES - MATCH EDIT USER PAGE */

.equipment-form-card .btn {
    min-height: 39px;
    padding: 9px 17px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
}

.equipment-form-card .btn-primary {
    background-color: #245f87;
    border-color: #245f87;
}

.equipment-form-card .btn-primary:hover {
    background-color: #194b6e;
    border-color: #194b6e;
}

.equipment-form-card .btn-light {
    color: #52677b;
    background-color: #f7f9fb;
    border-color: #dce4ed !important;
}

.equipment-form-card .btn-light:hover {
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
</style>


<!-- PAGE HEADING -->

<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">

    <div>
        <h3 class="equipment-form-title">Add New Equipment</h3>

        <p class="equipment-form-description">
            Enter the equipment details to register a new laboratory resource.
        </p>
    </div>

    <a href="manage.php" class="btn btn-primary equipment-back-btn">
        <i class="fas fa-chevron-left me-2"></i>
        Back
    </a>

</div>


<!-- EQUIPMENT FORM -->

<div class="equipment-form-card">

    <form method="POST" enctype="multipart/form-data" novalidate>

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($csrfToken) ?>"
        >


        <!-- EQUIPMENT INFORMATION -->

        <h6 class="equipment-section-title">Equipment Information</h6>

        <div class="row g-3">

            <div class="col-md-6">

                <label>Equipment Name *</label>

                <input
                    type="text"
                    name="equipment_name"
                    class="form-control <?= isset($errors['equipment_name']) ? 'has-error' : '' ?>"
                    placeholder="Enter equipment name"
                    value="<?= htmlspecialchars($equipmentName) ?>"
                    required
                >

                <?php if (isset($errors['equipment_name'])): ?>
                    <small class="field-error">
                        <?= htmlspecialchars($errors['equipment_name']) ?>
                    </small>
                <?php endif; ?>

            </div>


            <!-- CATEGORY DROPDOWN -->

            <div class="col-md-6">

                <label>Category *</label>

                <select
                    name="category"
                    class="form-select <?= isset($errors['category']) ? 'has-error' : '' ?>"
                    required
                >

                    <option value="">Select a category</option>

                    <?php
                    $categoryResult = $db->query("
                        SELECT c_name
                        FROM category
                        WHERE c_status = 1
                        ORDER BY c_name ASC
                    ");

                    while ($categoryRow = $categoryResult->fetch_assoc()):
                    ?>

                        <option
                            value="<?= htmlspecialchars($categoryRow['c_name']) ?>"
                            <?= $category === $categoryRow['c_name'] ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($categoryRow['c_name']) ?>
                        </option>

                    <?php endwhile; ?>

                </select>

                <?php if (isset($errors['category'])): ?>
                    <small class="field-error">
                        <?= htmlspecialchars($errors['category']) ?>
                    </small>
                <?php endif; ?>

            </div>


            <div class="col-12">

                <label>Description</label>

                <textarea
                    name="description"
                    class="form-control"
                    rows="4"
                    placeholder="Enter equipment description, specifications or other details"
                ><?= htmlspecialchars($description) ?></textarea>

            </div>

        </div>


        <!-- EQUIPMENT IMAGE -->

        <h6 class="equipment-section-title mt-4">Equipment Image</h6>

        <div class="row g-3 align-items-center">

            <div class="col-md-4">

                <div class="equipment-image-preview" id="imagePreview">

                    <i class="fas fa-camera fa-2x"></i>

                </div>

            </div>


            <div class="col-md-8">

                <label>Upload Equipment Image</label>

                <input
                    type="file"
                    name="equipment_image"
                    id="equipmentImage"
                    class="form-control <?= isset($errors['equipment_image']) ? 'has-error' : '' ?>"
                    accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                >

                <small class="text-muted">
                    JPG, JPEG or PNG only. Maximum file size: 5 MB.
                </small>

                <?php if (isset($errors['equipment_image'])): ?>
                    <small class="field-error">
                        <?= htmlspecialchars($errors['equipment_image']) ?>
                    </small>
                <?php endif; ?>

            </div>

        </div>


        <!-- GENERAL ERROR MESSAGE -->

        <?php if (isset($errors['general'])): ?>
            <div class="field-error mt-3">
                <?= htmlspecialchars($errors['general']) ?>
            </div>
        <?php endif; ?>


        <!-- FORM BUTTONS -->

        <div class="d-flex justify-content-end gap-2 mt-4">

            <a href="manage.php" class="btn btn-light border">
                Cancel
            </a>

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-plus me-2"></i>
                Add Equipment
            </button>

        </div>

    </form>

</div>


<!-- IMAGE PREVIEW -->

<script>
document.getElementById('equipmentImage').addEventListener('change', function () {

    const file = this.files[0];
    const preview = document.getElementById('imagePreview');

    if (!file) {
        preview.innerHTML = '<i class="fas fa-camera fa-2x"></i>';
        return;
    }

    const allowedTypes = ['image/jpeg', 'image/png'];

    if (!allowedTypes.includes(file.type)) {

        alert('Please select a JPG, JPEG or PNG image.');

        this.value = '';

        preview.innerHTML = '<i class="fas fa-camera fa-2x"></i>';

        return;
    }

    if (file.size > 5 * 1024 * 1024) {

        alert('Image size must not exceed 5 MB.');

        this.value = '';

        preview.innerHTML = '<i class="fas fa-camera fa-2x"></i>';

        return;
    }

    const reader = new FileReader();

    reader.onload = function (event) {

        preview.innerHTML = '';

        const img = document.createElement('img');
        img.src = event.target.result;

        preview.appendChild(img);
    };

    reader.readAsDataURL(file);
});
</script>


<?php
$content = ob_get_clean();

include __DIR__ . '/../layouts.php';
?>
