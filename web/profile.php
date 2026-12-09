
<?php
session_start();
require_once '../function.php';

if (!isset($_SESSION['USERID'])) {
    header("Location: login.php");
    exit();
}

$db = dbConn();
$userId = $_SESSION['USERID'];

$message = "";
$messageType = "";

$uploadDirectory = "assets/profile_images/";

if (!is_dir($uploadDirectory)) {
    mkdir($uploadDirectory, 0755, true);
}

// Get current user
$sql = "SELECT * FROM users WHERE UserId = ?";
$stmt = $db->prepare($sql);
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    die("User profile not found.");
}

// Process profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $address1 = trim($_POST['address1'] ?? '');
    $address2 = trim($_POST['address2'] ?? '');
    $address3 = trim($_POST['address3'] ?? '');
    $telNo = trim($_POST['tel_no'] ?? '');
    $mobileNo = trim($_POST['mobile_no'] ?? '');

    // Preserve values if validation fails
    $user['FirstName'] = $firstName;
    $user['LastName'] = $lastName;
    $user['Gender'] = $gender;
    $user['Email'] = $email;
    $user['AddressLine1'] = $address1;
    $user['AddressLine2'] = $address2;
    $user['AddressLine3'] = $address3;
    $user['TelNo'] = $telNo;
    $user['MobileNo'] = $mobileNo;

    if (
        empty($firstName) ||
        empty($lastName) ||
        empty($email) ||
        empty($mobileNo)
    ) {
        $message = "Please complete all required fields.";
        $messageType = "danger";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $messageType = "danger";

    } else {

        // Check duplicate email
        $checkSql = "SELECT UserId FROM users
                     WHERE Email = ? AND UserId != ?";

        $checkStmt = $db->prepare($checkSql);
        $checkStmt->bind_param("si", $email, $userId);
        $checkStmt->execute();
        $emailResult = $checkStmt->get_result();

        if ($emailResult->num_rows > 0) {

            $message = "This email address is already registered.";
            $messageType = "danger";

        } else {

            $profileImage = $user['profile_image'] ?? '';
            $newUploadedFile = "";

            // Profile picture upload
            if (
                isset($_FILES['profile_image']) &&
                $_FILES['profile_image']['error'] != UPLOAD_ERR_NO_FILE
            ) {

                if ($_FILES['profile_image']['error'] != UPLOAD_ERR_OK) {

                    $message = "There was a problem uploading your profile picture.";
                    $messageType = "danger";

                } elseif ($_FILES['profile_image']['size'] > 2 * 1024 * 1024) {

                    $message = "Profile picture must be smaller than 2 MB.";
                    $messageType = "danger";

                } else {

                    $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mimeType = finfo_file(
                        $fileInfo,
                        $_FILES['profile_image']['tmp_name']
                    );
                    finfo_close($fileInfo);

                    // JPG and PNG only
                    $allowedTypes = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png'
                    ];

                    if (!isset($allowedTypes[$mimeType])) {

                        $message = "Only JPG and PNG images are allowed.";
                        $messageType = "danger";

                    } else {

                        $extension = $allowedTypes[$mimeType];

                        $newFileName = 'user_' . $userId . '_' .
                                       bin2hex(random_bytes(8)) . '.' . $extension;

                        $destination = $uploadDirectory . $newFileName;

                        if (move_uploaded_file(
                            $_FILES['profile_image']['tmp_name'],
                            $destination
                        )) {
                            $profileImage = $destination;
                            $newUploadedFile = $destination;
                        } else {
                            $message = "Unable to save the profile picture.";
                            $messageType = "danger";
                        }
                    }
                }
            }

            // Save profile details
            if (empty($message)) {

                $updateSql = "UPDATE users SET
                                FirstName = ?,
                                LastName = ?,
                                Gender = ?,
                                Email = ?,
                                AddressLine1 = ?,
                                AddressLine2 = ?,
                                AddressLine3 = ?,
                                TelNo = ?,
                                MobileNo = ?,
                                profile_image = ?
                              WHERE UserId = ?";

                $updateStmt = $db->prepare($updateSql);

                $updateStmt->bind_param(
                    "ssssssssssi",
                    $firstName,
                    $lastName,
                    $gender,
                    $email,
                    $address1,
                    $address2,
                    $address3,
                    $telNo,
                    $mobileNo,
                    $profileImage,
                    $userId
                );

                if ($updateStmt->execute()) {

                    $_SESSION['FIRSTNAME'] = $firstName;

                    // Delete old profile picture after successful update
                    if (
                        !empty($newUploadedFile) &&
                        !empty($user['profile_image']) &&
                        $user['profile_image'] !== $newUploadedFile &&
                        file_exists($user['profile_image'])
                    ) {
                        unlink($user['profile_image']);
                    }

                    // Store success message for dashboard
                    $_SESSION['profile_update_success'] = true;

                    $updateStmt->close();
                    $checkStmt->close();

                    // Redirect away from editing page
                    header("Location: user_dashboard.php");
                    exit();

                } else {

                    if (
                        !empty($newUploadedFile) &&
                        file_exists($newUploadedFile)
                    ) {
                        unlink($newUploadedFile);
                    }

                    $message = "Unable to update your profile. Please try again.";
                    $messageType = "danger";
                }

                $updateStmt->close();
            }
        }

        $checkStmt->close();
    }
}

include 'dashboard_header.php';
include 'dashboard_sidebar.php';

$profilePicture = !empty($user['profile_image'])
    ? $user['profile_image']
    : 'assets/images/default-profile.png';
?>

<style>
.profile-container {
    max-width: 950px;
    margin: 0 auto;
}

.profile-card {
    background: #fff;
    border: 1px solid #e1eaf3;
    border-radius: 15px;
    padding: 30px;
    box-shadow: 0 5px 20px rgba(16,42,67,.05);
}

.profile-heading {
    color: #102a43;
    font-weight: 700;
    margin-bottom: 6px;
}

.profile-description {
    color: #71869d;
    margin-bottom: 25px;
}

.profile-section-title {
    color: #1769aa;
    font-size: 16px;
    font-weight: 700;
    margin: 25px 0 15px;
    padding-bottom: 9px;
    border-bottom: 1px solid #e7eef5;
}

.form-label {
    color: #294766;
    font-weight: 600;
    font-size: 14px;
}

.form-control, .form-select {
    border: 1px solid #d7e2ed;
    border-radius: 8px;
    padding: 10px 12px;
}

.form-control:focus, .form-select:focus {
    border-color: #1769aa;
    box-shadow: 0 0 0 3px rgba(23,105,170,.1);
}

.btn-update {
    background: #1769aa;
    color: white;
    border: none;
    padding: 11px 25px;
    border-radius: 8px;
    font-weight: 600;
}

.btn-update:hover {
    background: #102a43;
    color: white;
}

.profile-picture-section {
    text-align: center;
    margin-bottom: 25px;
}

.profile-picture {
    width: 115px;
    height: 115px;
    border-radius: 50%;
    object-fit: cover;
    border: 4px solid #eaf2f9;
    padding: 3px;
    background: white;
    margin-bottom: 12px;
}

.picture-help {
    font-size: 12px;
    color: #71869d;
    margin-top: 7px;
}

.readonly-field {
    background: #f1f5f9 !important;
    color: #71869d !important;
    cursor: not-allowed;
}

@media(max-width:576px) {
    .profile-card {
        padding: 20px;
    }
}
</style>

<div class="profile-container">

    <div class="mb-4">
        <h3 class="profile-heading">My Profile</h3>
        <p class="profile-description">
            View and update your personal information.
        </p>
    </div>

    <div class="profile-card">

        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= htmlspecialchars($messageType); ?> alert-dismissible fade show">
                <?= htmlspecialchars($message); ?>
                <button type="button" class="btn-close"
                        data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <form method="POST" action="profile.php"
              enctype="multipart/form-data">

            <!-- Profile Picture -->
            <div class="profile-picture-section">

                <img src="<?= htmlspecialchars($profilePicture); ?>"
                     alt="Profile Picture"
                     class="profile-picture"
                     id="profilePreview"
                     onerror="this.onerror=null;this.src='assets/images/default-profile.png';">

                <div>
                    <label for="profile_image"
                           class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-camera me-1"></i>
                        Change Profile Picture
                    </label>

                    <input type="file"
                           name="profile_image"
                           id="profile_image"
                           class="d-none"
                           accept=".jpg,.jpeg,.png,image/jpeg,image/png">

                    <p class="picture-help">
                        JPG or PNG only. Maximum size: 2 MB.
                    </p>
                </div>
            </div>

            <!-- Personal Information -->
            <h6 class="profile-section-title">
                <i class="bi bi-person me-2"></i>
                Personal Information
            </h6>

            <div class="row">

                <div class="col-md-6 mb-3">
                    <label class="form-label">First Name *</label>
                    <input type="text" name="first_name"
                           class="form-control"
                           value="<?= htmlspecialchars($user['FirstName'] ?? ''); ?>"
                           required>
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Last Name *</label>
                    <input type="text" name="last_name"
                           class="form-control"
                           value="<?= htmlspecialchars($user['LastName'] ?? ''); ?>"
                           required>
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Gender</label>
                    <select name="gender" class="form-select">
                        <option value="">Select Gender</option>
                        <option value="Male" <?= ($user['Gender'] == 'Male') ? 'selected' : ''; ?>>Male</option>
                        <option value="Female" <?= ($user['Gender'] == 'Female') ? 'selected' : ''; ?>>Female</option>
                        <option value="Other" <?= ($user['Gender'] == 'Other') ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Email Address *</label>
                    <input type="email" name="email"
                           class="form-control"
                           value="<?= htmlspecialchars($user['Email'] ?? ''); ?>"
                           required>
                </div>

            </div>

            <!-- Address Information -->
            <h6 class="profile-section-title">
                <i class="bi bi-geo-alt me-2"></i>
                Address Information
            </h6>

            <div class="row">

                <div class="col-md-12 mb-3">
                    <label class="form-label">Address Line 1</label>
                    <input type="text" name="address1"
                           class="form-control"
                           value="<?= htmlspecialchars($user['AddressLine1'] ?? ''); ?>">
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Address Line 2</label>
                    <input type="text" name="address2"
                           class="form-control"
                           value="<?= htmlspecialchars($user['AddressLine2'] ?? ''); ?>">
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Address Line 3</label>
                    <input type="text" name="address3"
                           class="form-control"
                           value="<?= htmlspecialchars($user['AddressLine3'] ?? ''); ?>">
                </div>

            </div>

            <!-- Contact Information -->
            <h6 class="profile-section-title">
                <i class="bi bi-telephone me-2"></i>
                Contact Information
            </h6>

            <div class="row">

                <div class="col-md-6 mb-3">
                    <label class="form-label">Telephone Number</label>
                    <input type="text" name="tel_no"
                           class="form-control"
                           value="<?= htmlspecialchars($user['TelNo'] ?? ''); ?>">
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Mobile Number *</label>
                    <input type="text" name="mobile_no"
                           class="form-control"
                           value="<?= htmlspecialchars($user['MobileNo'] ?? ''); ?>"
                           required>
                </div>

            </div>

            <!-- Account Information -->
            <h6 class="profile-section-title">
                <i class="bi bi-shield-lock me-2"></i>
                Account Information
            </h6>

            <div class="row">

                <div class="col-md-6 mb-3">
                    <label class="form-label">Username</label>
                    <input type="text" class="form-control readonly-field"
                           value="<?= htmlspecialchars($user['UserName'] ?? ''); ?>"
                           readonly>
                    <small class="text-muted">Username cannot be changed.</small>
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">User ID</label>
                    <input type="text" class="form-control readonly-field"
                           value="<?= htmlspecialchars($user['UserId']); ?>"
                           readonly>
                    <small class="text-muted">User ID cannot be changed.</small>
                </div>

            </div>

            <div class="d-flex justify-content-end mt-4">
                <button type="submit" class="btn btn-update">
                    <i class="bi bi-check-circle me-2"></i>
                    Save Changes
                </button>
            </div>

        </form>
    </div>
</div>

<script>
document.getElementById('profile_image').addEventListener('change', function(event) {

    const file = event.target.files[0];

    if (!file) return;

    const allowedTypes = ['image/jpeg', 'image/png'];

    if (!allowedTypes.includes(file.type)) {
        alert('Please select a JPG or PNG image only.');
        this.value = '';
        return;
    }

    if (file.size > 2 * 1024 * 1024) {
        alert('The image size must be less than 2 MB.');
        this.value = '';
        return;
    }

    document.getElementById('profilePreview').src =
        URL.createObjectURL(file);
});
</script>

<?php include 'dashboard_footer.php'; ?>
