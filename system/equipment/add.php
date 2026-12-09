
<?php
require_once __DIR__ . '/../init.php';

$db = dbConn();

$pageTitle = 'Add Equipment';
$activePage = 'equipment';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];

$serialNumber = '';
$equipmentName = '';
$category = '';
$description = '';
$availabilityStatus = 'Available';
$location = '';

$uploadDirectory = __DIR__ . '/../uploads/equipment/';

// Create upload directory if it does not exist.
if (!is_dir($uploadDirectory)) {
    mkdir($uploadDirectory, 0755, true);
}


/* Handle form submission */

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
            $errors[] = 'Please enter or select a category.';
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
                LIMIT 1
            ");

            $check->bind_param('s', $serialNumber);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {
                $errors[] = 'This serial number is already registered.';
            }

            $check->close();
        }


        /* Validate image */

        $imagePath = null;

        if (isset($_FILES['equipment_image']) &&
            $_FILES['equipment_image']['error'] !== UPLOAD_ERR_NO_FILE) {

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

                        $imagePath = 'uploads/equipment/' . $newFileName;

                    } else {

                        $errors[] = 'Unable to save the uploaded image.';
                    }
                }
            }
        }


        /* Insert equipment */

        if (!$errors) {

            $stmt = $db->prepare("
                INSERT INTO equipment (
                    SerialNumber,
                    EquipmentName,
                    Category,
                    Description,
                    EquipmentImage,
                    AvailabilityStatus,
                    Location
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                'sssssss',
                $serialNumber,
                $equipmentName,
                $category,
                $description,
                $imagePath,
                $availabilityStatus,
                $location
            );

            if ($stmt->execute()) {

                $_SESSION['equipment_message'] = [
                    'type' => 'success',
                    'text' => 'Equipment added successfully.'
                ];

                $stmt->close();

                header('Location: manage.php');
                exit();

            } else {

                // Remove the uploaded image if the database insert failed.
                if ($imagePath && is_file($uploadDirectory . basename($imagePath))) {
                    unlink($uploadDirectory . basename($imagePath));
                }

                $errors[] = 'Unable to add equipment. Please try again.';
            }

            $stmt->close();
        }
    }
}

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

    <h3 class="equipment-form-title">Add New Equipment</h3>

    <p class="equipment-form-description">
        Enter the equipment details to register a new laboratory resource.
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

                <label>Equipment Name *</label>

                <input
                    type="text"
                    name="equipment_name"
                    class="form-control"
                    placeholder="Enter equipment name"
                    value="<?= htmlspecialchars($equipmentName) ?>"
                    required
                >

            </div>

            <div class="col-md-6">

                <label>Serial Number *</label>

                <input
                    type="text"
                    name="serial_number"
                    class="form-control"
                    placeholder="Enter serial number"
                    value="<?= htmlspecialchars($serialNumber) ?>"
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
                    placeholder="Enter or select a category"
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
                    placeholder="Enter laboratory or room location"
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
                    placeholder="Enter equipment description, specifications or other details"
                ><?= htmlspecialchars($description) ?></textarea>

            </div>

        </div>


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
                    class="form-control"
                    accept=".jpg,.jpeg,.png,image/jpeg,image/png"
                >

                <small class="text-muted">
                    JPG, JPEG or PNG only. Maximum file size: 5 MB.
                </small>

            </div>

        </div>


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
