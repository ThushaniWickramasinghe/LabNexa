
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Edit Equipment';
$activePage = 'equipment';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$equipmentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$equipmentId || $equipmentId <= 0) {

    $_SESSION['equipment_message'] = [
        'type' => 'danger',
        'text' => 'Invalid equipment selected.'
    ];

    header('Location: manage.php');
    exit();
}


/* Load equipment */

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


/* Existing values */

$serialNumber = $equipment['SerialNumber'] ?? '';
$equipmentName = $equipment['EquipmentName'] ?? '';
$category = $equipment['Category'] ?? '';
$description = $equipment['Description'] ?? '';
$availabilityStatus = $equipment['AvailabilityStatus'] ?? 'Available';
$location = $equipment['Location'] ?? '';
$currentImage = $equipment['EquipmentImage'] ?? '';

$errors = [];

$uploadDirectory = __DIR__ . '/../uploads/equipment/';

if (!is_dir($uploadDirectory)) {
    mkdir($uploadDirectory, 0755, true);
}


/* Handle update */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {

        $errors[] = 'Invalid request. Please try again.';

    } else {

        $serialNumber = trim($_POST['serial_number'] ?? '');
        $equipmentName = trim($_POST['equipment_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $availabilityStatus = trim($_POST['availability_status'] ?? 'Available');
        $location = trim($_POST['location'] ?? '');

        $allowedStatuses = [
            'Available',
            'Unavailable',
            'Under Maintenance'
        ];

        if ($serialNumber === '') {
            $errors[] = 'Serial number is required.';
        }

        if ($equipmentName === '') {
            $errors[] = 'Equipment name is required.';
        }

        if ($category === '') {
            $errors[] = 'Category is required.';
        }

        if ($location === '') {
            $errors[] = 'Location is required.';
        }

        if (!in_array($availabilityStatus, $allowedStatuses, true)) {
            $errors[] = 'Please select a valid availability status.';
        }


        /* Check duplicate serial number */

        if (!$errors) {

            $check = $db->prepare("
                SELECT EquipmentId
                FROM equipment
                WHERE SerialNumber = ?
                AND EquipmentId <> ?
                LIMIT 1
            ");

            $check->bind_param('si', $serialNumber, $equipmentId);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {
                $errors[] = 'This serial number is already registered to another equipment item.';
            }

            $check->close();
        }


        /* Keep current image unless a new image is uploaded */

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
                $mimeType = $finfo->file($_FILES['equipment_image']['tmp_name']);

                if (!isset($allowedMimeTypes[$mimeType])) {

                    $errors[] = 'Only JPG, JPEG and PNG images are allowed.';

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

                        $newImagePath = 'uploads/equipment/' . $newFileName;
                        $uploadedNewImage = true;

                    } else {

                        $errors[] = 'Unable to save the uploaded image.';
                    }
                }
            }
        }


        /* Update database */

        if (!$errors) {

            $update = $db->prepare("
                UPDATE equipment
                SET
                    SerialNumber = ?,
                    EquipmentName = ?,
                    Category = ?,
                    Description = ?,
                    EquipmentImage = ?,
                    AvailabilityStatus = ?,
                    Location = ?
                WHERE EquipmentId = ?
            ");

            $update->bind_param(
                'sssssssi',
                $serialNumber,
                $equipmentName,
                $category,
                $description,
                $newImagePath,
                $availabilityStatus,
                $location,
                $equipmentId
            );

            if ($update->execute()) {

                // Delete the old image only after the database update succeeds.
                if ($uploadedNewImage && $currentImage !== '') {

                    $oldImage = realpath(__DIR__ . '/../' . $currentImage);
                    $uploadRoot = realpath($uploadDirectory);

                    if (
                        $oldImage &&
                        $uploadRoot &&
                        strpos($oldImage, $uploadRoot . DIRECTORY_SEPARATOR) === 0 &&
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

                // Remove the newly uploaded image if the update failed.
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


/* Display current image */

$currentImageFile = $currentImage !== ''
    ? __DIR__ . '/../' . $currentImage
    : '';

$currentImageUrl = $currentImage !== ''
    ? '../' . ltrim($currentImage, '/')
    : '';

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
</style>


<div class="mb-4">

    <h3 class="equipment-form-title">Edit Equipment</h3>

    <p class="equipment-form-description">
        Update the details of the selected laboratory equipment.
    </p>

</div>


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


        <h6 class="equipment-section-title">Equipment Information</h6>

        <div class="row g-3">

            <div class="col-md-6">

                <label>Equipment ID</label>

                <input
                    type="text"
                    class="form-control"
                    value="<?= (int)$equipmentId ?>"
                    readonly
                >

            </div>

            <div class="col-md-6">

                <label>Serial Number *</label>

                <input
                    type="text"
                    name="serial_number"
                    class="form-control"
                    value="<?= htmlspecialchars($serialNumber) ?>"
                    required
                >

            </div>

            <div class="col-md-6">

                <label>Equipment Name *</label>

                <input
                    type="text"
                    name="equipment_name"
                    class="form-control"
                    value="<?= htmlspecialchars($equipmentName) ?>"
                    required
                >

            </div>

            <div class="col-md-6">

                <label>Category *</label>

                <input
                    type="text"
                    name="category"
                    class="form-control"
                    list="equipmentCategories"
                    value="<?= htmlspecialchars($category) ?>"
                    required
                >

                <datalist id="equipmentCategories">
                    <option value="Computers">
                    <option value="Microscopes">
                    <option value="Oscilloscopes">
                    <option value="3D Printers">
                    <option value="Testing Equipment">
                    <option value="Measurement Devices">
                    <option value="Other">
                </datalist>

            </div>

            <div class="col-md-6">

                <label>Location *</label>

                <input
                    type="text"
                    name="location"
                    class="form-control"
                    value="<?= htmlspecialchars($location) ?>"
                    required
                >

            </div>

            <div class="col-md-6">

                <label>Availability Status *</label>

                <select
                    name="availability_status"
                    class="form-select"
                    required
                >

                    <option value="Available"
                        <?= $availabilityStatus === 'Available' ? 'selected' : '' ?>>
                        Available
                    </option>

                    <option value="Unavailable"
                        <?= $availabilityStatus === 'Unavailable' ? 'selected' : '' ?>>
                        Unavailable
                    </option>

                    <option value="Under Maintenance"
                        <?= $availabilityStatus === 'Under Maintenance' ? 'selected' : '' ?>>
                        Under Maintenance
                    </option>

                </select>

            </div>

            <div class="col-12">

                <label>Description</label>

                <textarea
                    name="description"
                    class="form-control"
                    rows="4"
                ><?= htmlspecialchars($description) ?></textarea>

            </div>

        </div>


        <h6 class="equipment-section-title mt-4">Equipment Image</h6>

        <div class="row g-3 align-items-center">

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

            <div class="col-md-8">

                <label>Replace Equipment Image</label>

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


        <div class="d-flex justify-content-end gap-2 mt-4">

            <a href="manage.php" class="btn btn-light border">
                Cancel
            </a>

            <button type="submit" class="btn btn-primary">

                <i class="fas fa-save me-2"></i>
                Save Changes

            </button>

        </div>

    </form>

</div>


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

        preview.appendChild(img);
    };

    reader.readAsDataURL(file);
});
</script>


<?php
$content = ob_get_clean();

include __DIR__ . '/../layouts.php';
?>
