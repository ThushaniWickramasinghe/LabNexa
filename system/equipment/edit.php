
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Edit Equipment';
$activePage = 'equipment';

/* CSRF Token */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


/* =====================================================
   VALIDATE EQUIPMENT ID
===================================================== */

$equipmentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$equipmentId || $equipmentId <= 0) {

    $_SESSION['equipment_message'] = [
        'type' => 'danger',
        'text' => 'Invalid equipment selected.'
    ];

    header('Location: manage.php');
    exit();
}


/* =====================================================
   LOAD EQUIPMENT
===================================================== */

$stmt = $db->prepare("
    SELECT *
    FROM equipment
    WHERE EquipmentId = ?
    LIMIT 1
");

$stmt->bind_param('i', $equipmentId);
$stmt->execute();

$equipment = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$equipment) {

    $_SESSION['equipment_message'] = [
        'type' => 'danger',
        'text' => 'Equipment record not found.'
    ];

    header('Location: manage.php');
    exit();
}


/* =====================================================
   LOAD ACTIVE CATEGORIES
===================================================== */

$categoryResult = $db->query("
    SELECT c_name
    FROM category
    WHERE c_status = 1
    ORDER BY c_name ASC
");

$categoryList = [];

while ($row = $categoryResult->fetch_assoc()) {
    $categoryList[] = $row['c_name'];
}


/* =====================================================
   EXISTING EQUIPMENT VALUES
===================================================== */

$serialNumber = $equipment['SerialNumber'] ?? '';
$equipmentName = $equipment['EquipmentName'] ?? '';
$category = $equipment['Category'] ?? '';
$description = $equipment['Description'] ?? '';
$currentImage = $equipment['EquipmentImage'] ?? '';

$errors = [];

$uploadDirectory = __DIR__ . '/../uploads/equipment/';

if (!is_dir($uploadDirectory)) {
    mkdir($uploadDirectory, 0755, true);
}


/* =====================================================
   HANDLE EQUIPMENT UPDATE
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {

        $errors[] = 'Invalid request. Please try again.';

    } else {

        $equipmentName = trim($_POST['equipment_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $description = trim($_POST['description'] ?? '');


        /* REQUIRED FIELD VALIDATION */

        if ($equipmentName === '') {
            $errors[] = 'Equipment name is required.';
        }

        if ($category === '') {
            $errors[] = 'Category is required.';
        }


        /* CATEGORY VALIDATION */

        if (!$errors) {

            $categoryCheck = $db->prepare("
                SELECT c_id
                FROM category
                WHERE c_name = ?
                AND c_status = 1
                LIMIT 1
            ");

            $categoryCheck->bind_param('s', $category);
            $categoryCheck->execute();

            if ($categoryCheck->get_result()->num_rows === 0) {
                $errors[] = 'Please select a valid active equipment category.';
            }

            $categoryCheck->close();
        }


        /* =====================================================
           HANDLE IMAGE UPLOAD
        ===================================================== */

        $newImagePath = $currentImage;
        $uploadedNewImage = false;

        if (
            isset($_FILES['equipment_image']) &&
            $_FILES['equipment_image']['error'] !== UPLOAD_ERR_NO_FILE
        ) {

            if ($_FILES['equipment_image']['error'] !== UPLOAD_ERR_OK) {

                $errors[] = 'There was a problem uploading the image.';

            } elseif ($_FILES['equipment_image']['size'] > 5 * 1024 * 1024) {

                $errors[] = 'Image size must not exceed 5 MB.';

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

                    $errors[] = 'Only JPG, JPEG and PNG images are allowed.';

                } else {

                    $extension = $allowedMimeTypes[$mimeType];

                    $newFileName = 'equipment_' .
                        bin2hex(random_bytes(12)) .
                        '.' . $extension;

                    $destination = $uploadDirectory . $newFileName;

                    if (
                        move_uploaded_file(
                            $_FILES['equipment_image']['tmp_name'],
                            $destination
                        )
                    ) {

                        $newImagePath = 'uploads/equipment/' . $newFileName;
                        $uploadedNewImage = true;

                    } else {

                        $errors[] = 'Unable to save the uploaded image.';
                    }
                }
            }
        }


        /* =====================================================
           UPDATE EQUIPMENT DATABASE RECORD
           AVAILABILITY STATUS IS NOT MODIFIED
        ===================================================== */

        if (!$errors) {

            $update = $db->prepare("
                UPDATE equipment
                SET
                    EquipmentName = ?,
                    Category = ?,
                    Description = ?,
                    EquipmentImage = ?
                WHERE EquipmentId = ?
            ");

            $update->bind_param(
                'ssssi',
                $equipmentName,
                $category,
                $description,
                $newImagePath,
                $equipmentId
            );

            if ($update->execute()) {

                /* DELETE OLD IMAGE AFTER SUCCESSFUL UPDATE */

                if ($uploadedNewImage && $currentImage !== '') {

                    $oldImage = realpath(__DIR__ . '/../' . $currentImage);
                    $uploadRoot = realpath($uploadDirectory);

                    if (
                        $oldImage &&
                        $uploadRoot &&
                        strpos(
                            $oldImage,
                            $uploadRoot . DIRECTORY_SEPARATOR
                        ) === 0 &&
                        is_file($oldImage)
                    ) {
                        unlink($oldImage);
                    }
                }

                $_SESSION['equipment_message'] = [
                    'type' => 'success',
                    'text' => 'Equipment details updated successfully.'
                ];

                $update->close();

                header('Location: manage.php');
                exit();

            } else {

                /* REMOVE NEW IMAGE IF DATABASE UPDATE FAILS */

                if ($uploadedNewImage) {

                    $newFile = $uploadDirectory . basename($newImagePath);

                    if (is_file($newFile)) {
                        unlink($newFile);
                    }
                }

                $errors[] = 'Unable to update equipment details. Please try again.';
            }

            $update->close();
        }
    }
}


/* =====================================================
   CURRENT IMAGE DISPLAY
===================================================== */

$currentImageFile = $currentImage !== ''
    ? __DIR__ . '/../' . $currentImage
    : '';

$currentImageUrl = $currentImage !== ''
    ? '../' . ltrim($currentImage, '/')
    : '';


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

/* Buttons */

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

.equipment-id-field {
    background: #f5f8fc !important;
    color: #71869d !important;
    cursor: not-allowed;
}

</style>


<!-- PAGE HEADING -->

<div class="d-flex justify-content-between align-items-center mb-4">

    <div>

        <h3 class="equipment-form-title">
            Edit Equipment
        </h3>

        <p class="equipment-form-description">
            Update the details of the selected laboratory equipment.
        </p>

    </div>

    <a href="manage.php"
       class="btn btn-primary"
       style="background-color: #245f87; border-color: #245f87; font-size: 12px; font-weight: 600; padding: 10px 20px;">

        <i class="fas fa-chevron-left me-2"></i>
        Back

    </a>

</div>


<!-- EDIT EQUIPMENT FORM -->

<div class="equipment-form-card">

    <?php if ($errors): ?>

        <div class="alert alert-danger">

            <ul class="mb-0">

                <?php foreach ($errors as $error): ?>

                    <li><?= htmlspecialchars($error) ?></li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>


    <form method="POST" enctype="multipart/form-data">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
        >


        <!-- EQUIPMENT INFORMATION -->

        <h6 class="equipment-section-title">
            Equipment Information
        </h6>


        <div class="row g-3">


            <!-- EQUIPMENT ID -->

            <div class="col-md-6">

                <label for="equipment_id">
                    Equipment ID
                </label>

                <input
                    type="text"
                    id="equipment_id"
                    class="form-control equipment-id-field"
                    value="<?= (int)$equipmentId ?>"
                    readonly
                    aria-readonly="true"
                >

            </div>


            <!-- SERIAL NUMBER -->

            <div class="col-md-6">

                <label for="serial_number">
                    Serial Number
                </label>

                <input
                    type="text"
                    id="serial_number"
                    class="form-control equipment-id-field"
                    value="<?= htmlspecialchars($serialNumber) ?>"
                    readonly
                    aria-readonly="true"
                >

            </div>


            <!-- EQUIPMENT NAME -->

            <div class="col-md-6">

                <label for="equipment_name">
                    Equipment Name <span class="text-danger">*</span>
                </label>

                <input
                    type="text"
                    id="equipment_name"
                    name="equipment_name"
                    class="form-control"
                    value="<?= htmlspecialchars($equipmentName) ?>"
                    required
                >

            </div>


            <!-- CATEGORY -->

            <div class="col-md-6">

                <label for="category">
                    Category <span class="text-danger">*</span>
                </label>

                <select
                    id="category"
                    name="category"
                    class="form-select"
                    required
                >

                    <option value="">
                        Select Equipment Category
                    </option>

                    <?php foreach ($categoryList as $categoryName): ?>

                        <option
                            value="<?= htmlspecialchars($categoryName) ?>"
                            <?= $category === $categoryName ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($categoryName) ?>
                        </option>

                    <?php endforeach; ?>

                    <?php
                    if (
                        $category !== '' &&
                        !in_array($category, $categoryList, true)
                    ):
                    ?>

                        <option
                            value="<?= htmlspecialchars($category) ?>"
                            selected
                        >
                            <?= htmlspecialchars($category) ?> (Inactive)
                        </option>

                    <?php endif; ?>

                </select>

            </div>


            <!-- DESCRIPTION -->

            <div class="col-12">

                <label for="description">
                    Description
                </label>

                <textarea
                    id="description"
                    name="description"
                    class="form-control"
                    rows="4"
                ><?= htmlspecialchars($description) ?></textarea>

            </div>

        </div>


        <!-- EQUIPMENT IMAGE -->

        <h6 class="equipment-section-title mt-4">
            Equipment Image
        </h6>


        <div class="row g-3 align-items-center">


            <!-- CURRENT IMAGE PREVIEW -->

            <div class="col-md-4">

                <div class="equipment-image-preview" id="imagePreview">

                    <?php if ($currentImageFile !== '' && is_file($currentImageFile)): ?>

                        <img
                            src="<?= htmlspecialchars($currentImageUrl) ?>"
                            alt="Current equipment image"
                        >

                    <?php else: ?>

                        <i class="fas fa-camera fa-2x"></i>

                    <?php endif; ?>

                </div>

            </div>


            <!-- IMAGE UPLOAD -->

            <div class="col-md-8">

                <label for="equipmentImage">
                    Replace Equipment Image
                </label>

                <input
                    type="file"
                    name="equipment_image"
                    id="equipmentImage"
                    class="form-control"
                    accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                >

                <small class="text-muted">
                    Select a new image to replace the existing one.
                    Leave empty to keep the current image.
                    JPG, JPEG or PNG only. Maximum 5 MB.
                </small>

            </div>

        </div>


        <!-- FORM BUTTONS -->

        <div class="d-flex justify-content-end gap-2 mt-4">

            <a href="manage.php" class="btn btn-light border">
                Cancel
            </a>

            <button type="submit" class="btn btn-primary">

                <i class="fas fa-save me-2"></i>
                Update Equipment

            </button>

        </div>

    </form>

</div>


<!-- IMAGE PREVIEW SCRIPT -->

<script>

document.getElementById('equipmentImage').addEventListener('change', function () {

    const file = this.files[0];
    const preview = document.getElementById('imagePreview');

    if (!file) {
        return;
    }

    const allowedTypes = ['image/jpeg', 'image/png'];

    if (!allowedTypes.includes(file.type)) {

        alert('Please select a JPG, JPEG or PNG image.');

        this.value = '';
        return;
    }

    if (file.size > 5 * 1024 * 1024) {

        alert('Image size must not exceed 5 MB.');

        this.value = '';
        return;
    }

    const reader = new FileReader();

    reader.onload = function (event) {

        preview.innerHTML = '';

        const img = document.createElement('img');

        img.src = event.target.result;
        img.alt = 'New equipment image preview';

        preview.appendChild(img);
    };

    reader.readAsDataURL(file);

});

</script>


<?php

$content = ob_get_clean();

include __DIR__ . '/../layouts.php';

?>
