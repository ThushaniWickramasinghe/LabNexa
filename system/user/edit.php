
<?php
require_once __DIR__ . '/../init.php';

$pageTitle = 'Edit User';
$activePage = 'users';

/* Helper */
if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

/* CSRF Token */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/* Get User ID from URL */
$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$userId || $userId <= 0) {
    $_SESSION['user_message'] = [
        'type' => 'error',
        'text' => 'Invalid user ID.'
    ];
    header('Location: manage.php');
    exit;
}

/* Retrieve User */
$stmt = $conn->prepare("
    SELECT UserId, UserName, FirstName, LastName, Gender, Email,
           AddressLine1, AddressLine2, AddressLine3, TelNo, MobileNo
    FROM users
    WHERE UserId = ?
      AND (UserType IS NULL OR LOWER(UserType) <> 'admin')
    LIMIT 1
");

$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    $_SESSION['user_message'] = [
        'type' => 'error',
        'text' => 'User account not found.'
    ];
    header('Location: manage.php');
    exit;
}

/* Default Values */
$firstName = $user['FirstName'];
$lastName = $user['LastName'];
$userName = $user['UserName'];
$email = $user['Email'];
$gender = $user['Gender'];

$addressLine1 = $user['AddressLine1'];
$addressLine2 = $user['AddressLine2'];
$addressLine3 = $user['AddressLine3'];

$telNo = $user['TelNo'];
$mobileNo = $user['MobileNo'];

$password = '';
$errors = [];

/* Phone Number Normalization */
function normalizePhoneNumber($number) {
    return preg_replace('/[\s-]+/', '', trim($number));
}

/* Form Submission */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* CSRF Validation */
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $errors['general'] = 'Invalid form submission. Please refresh the page and try again.';
    }

    /* Get Values */
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $userName = trim($_POST['user_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $gender = trim($_POST['gender'] ?? '');

    $addressLine1 = trim($_POST['address_line1'] ?? '');
    $addressLine2 = trim($_POST['address_line2'] ?? '');
    $addressLine3 = trim($_POST['address_line3'] ?? '');

    $telNo = trim($_POST['telno'] ?? '');
    $mobileNo = trim($_POST['mobile_no'] ?? '');

    $password = $_POST['password'] ?? '';

    /* First Name */
    if ($firstName === '') {
        $errors['first_name'] = 'First name is required.';
    } elseif (!preg_match('/^[A-Za-z ]+$/', $firstName)) {
        $errors['first_name'] = 'Only letters and spaces are allowed.';
    }

    /* Last Name */
    if ($lastName === '') {
        $errors['last_name'] = 'Last name is required.';
    } elseif (!preg_match('/^[A-Za-z ]+$/', $lastName)) {
        $errors['last_name'] = 'Only letters and spaces are allowed.';
    }

    /* Username */
    if ($userName === '') {
        $errors['user_name'] = 'Username is required.';
    } elseif (!preg_match('/^[A-Za-z0-9._]{4,30}$/', $userName)) {
        $errors['user_name'] = 'Username must contain 4–30 characters and only letters, numbers, dots and underscores.';
    }

    /* Gender */
    if ($gender === '') {
        $errors['gender'] = 'Gender is required.';
    } elseif (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
        $errors['gender'] = 'Please select a valid gender.';
    }

    /* Email */
    if ($email === '') {
        $errors['email'] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    /* Address Line 1 */
    if ($addressLine1 === '') {
        $errors['address_line1'] = 'Address Line 1 is required.';
    }

    /* Address Line 2 */
    if ($addressLine2 === '') {
        $errors['address_line2'] = 'Address Line 2 is required.';
    }

    /* Mobile Number - Required */
    $normalizedMobile = normalizePhoneNumber($mobileNo);

    if ($mobileNo === '') {
        $errors['mobile_no'] = 'Mobile number is required.';
    } elseif (!preg_match('/^(?:07\d{8}|\+947\d{8})$/', $normalizedMobile)) {
        $errors['mobile_no'] = 'Enter a valid Sri Lankan mobile number (e.g. 0712345678 or +94712345678).';
    }

    /* Telephone Number - Optional */
    $normalizedTel = normalizePhoneNumber($telNo);

    if ($telNo !== '' &&
        !preg_match('/^(?:0[1-9]\d{8}|\+94[1-9]\d{8})$/', $normalizedTel)) {
        $errors['telno'] = 'Enter a valid Sri Lankan telephone number.';
    }

    /* Password - Optional */
    if ($password !== '' && strlen($password) < 8) {
        $errors['password'] = 'Password must contain at least 8 characters.';
    }

    /* Duplicate Username */
    if (!isset($errors['user_name'])) {
        $checkUsername = $conn->prepare("
            SELECT UserId
            FROM users
            WHERE UserName = ? AND UserId <> ?
            LIMIT 1
        ");

        $checkUsername->bind_param("si", $userName, $userId);
        $checkUsername->execute();

        if ($checkUsername->get_result()->num_rows > 0) {
            $errors['user_name'] = 'This username is already registered.';
        }

        $checkUsername->close();
    }

    /* Duplicate Email */
    if (!isset($errors['email'])) {
        $checkEmail = $conn->prepare("
            SELECT UserId
            FROM users
            WHERE Email = ? AND UserId <> ?
            LIMIT 1
        ");

        $checkEmail->bind_param("si", $email, $userId);
        $checkEmail->execute();

        if ($checkEmail->get_result()->num_rows > 0) {
            $errors['email'] = 'This email address is already registered.';
        }

        $checkEmail->close();
    }

    /* Update Database */
    if (empty($errors)) {

        if ($password !== '') {

            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $updateStmt = $conn->prepare("
                UPDATE users
                SET UserName = ?,
                    FirstName = ?,
                    LastName = ?,
                    Gender = ?,
                    Email = ?,
                    AddressLine1 = ?,
                    AddressLine2 = ?,
                    AddressLine3 = ?,
                    TelNo = ?,
                    MobileNo = ?,
                    Password = ?
                WHERE UserId = ?
                  AND (UserType IS NULL OR LOWER(UserType) <> 'admin')
            ");

            $updateStmt->bind_param(
                "sssssssssssi",
                $userName,
                $firstName,
                $lastName,
                $gender,
                $email,
                $addressLine1,
                $addressLine2,
                $addressLine3,
                $telNo,
                $mobileNo,
                $hashedPassword,
                $userId
            );

        } else {

            $updateStmt = $conn->prepare("
                UPDATE users
                SET UserName = ?,
                    FirstName = ?,
                    LastName = ?,
                    Gender = ?,
                    Email = ?,
                    AddressLine1 = ?,
                    AddressLine2 = ?,
                    AddressLine3 = ?,
                    TelNo = ?,
                    MobileNo = ?
                WHERE UserId = ?
                  AND (UserType IS NULL OR LOWER(UserType) <> 'admin')
            ");

            $updateStmt->bind_param(
                "ssssssssssi",
                $userName,
                $firstName,
                $lastName,
                $gender,
                $email,
                $addressLine1,
                $addressLine2,
                $addressLine3,
                $telNo,
                $mobileNo,
                $userId
            );
        }

        if ($updateStmt->execute()) {

            $_SESSION['user_message'] = [
                'type' => 'success',
                'text' => 'User details updated successfully.'
            ];

            $updateStmt->close();
            header('Location: manage.php');
            exit;

        } else {
            $errors['general'] = 'Unable to update user details. Please try again.';
            $updateStmt->close();
        }
    }
}

ob_start();
?>

<style>

/* PAGE HEADING - MATCH EDIT EQUIPMENT */

.user-page-title {
    color: #102a43;
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 5px;
}

.user-page-description {
    color: #71869d;
    font-size: 12px;
    font-weight: 400;
    margin-bottom: 0;
}

/* Edit User Form */
.user-form-card {
    background: #ffffff;
    border: 1px solid #e4eaf1;
    border-radius: 10px;
    padding: 28px;
    box-shadow: 0 4px 15px rgba(16, 42, 67, 0.035);
}

/* Labels */
.user-form-card label {
    display: block;
    color: #344f68;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 8px;
}

/* Input Fields */
.user-form-card .form-control,
.user-form-card .form-select {
    min-height: 43px;
    padding: 9px 12px;
    border: 1px solid #dce4ed;
    border-radius: 6px;
    background-color: #fbfcfe;
    color: #344f68;
    font-size: 13px;
    box-shadow: none;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.user-form-card .form-control:focus,
.user-form-card .form-select:focus {
    background-color: #ffffff;
    border-color: #397da9;
    box-shadow: 0 0 0 3px rgba(57, 125, 169, 0.09);
}

/* Read-only User ID */
.user-form-card input[readonly] {
    background-color: #eef2f6;
    color: #718096;
    border-color: #e1e7ee;
    cursor: not-allowed;
}

/* Section Headings */
.user-form-card .form-section-title {
    display: flex;
    align-items: center;
    color: #1769aa;
    font-size: 13px;
    font-weight: 700;
    padding-bottom: 11px;
    margin: 17px 0 20px;
    border-bottom: 1px solid #e8edf3;
}

/* Required Field Indicator */
.user-form-card .text-danger {
    font-size: 12px;
}

/* Validation Errors */
.user-form-card .field-error {
    display: block;
    color: #dc3545;
    font-size: 11px;
    margin-top: 5px;
}

.user-form-card .has-error {
    border-color: #dc3545 !important;
    background-color: #fffafa;
}

/* Password Help Text */
.user-form-card small.text-muted {
    display: block;
    color: #8a99a9 !important;
    font-size: 11px;
    margin-top: 7px;
}

/* Buttons */
.user-form-card .btn {
    min-height: 39px;
    padding: 9px 17px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
}

.user-form-card .btn-primary {
    background-color: #245f87;
    border-color: #245f87;
}

.user-form-card .btn-primary:hover {
    background-color: #194b6e;
    border-color: #194b6e;
}

.user-form-card .btn-light {
    color: #52677b;
    background-color: #f7f9fb;
    border-color: #dce4ed !important;
}

.user-form-card .btn-light:hover {
    background-color: #edf2f6;
}

/* Responsive Design */
@media (max-width: 767px) {
    .user-form-card {
        padding: 18px;
    }
}

</style>

<div class="container-fluid">

    <!-- PAGE HEADER -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="user-page-title">Edit User</h2>
            <p class="user-page-description">
                Update the selected user's personal and contact information.
            </p>
        </div>

<a href="manage.php" class="btn btn-primary"
   style="background-color: #245f87; border-color: #245f87; font-size: 12px; font-weight: 600; padding: 10px 20px;">
    <i class="fas fa-chevron-left me-2"></i>
    Back
</a>
    </div>

    <!-- USER FORM -->
    <div class="user-form-card">

        <form method="POST" action="" novalidate>

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($csrfToken) ?>">

            <!-- ACCOUNT DETAILS -->
            <h5 class="form-section-title">Account Details</h5>

            <div class="row">

                <div class="col-md-6 mb-3">
                    <label for="user_id">User ID</label>
                    <input type="text"
                           id="user_id"
                           class="form-control"
                           value="<?= e($user['UserId']) ?>"
                           readonly>
                </div>

                <div class="col-md-6 mb-3">
                    <label for="user_name">Username <span class="text-danger">*</span></label>
                    <input type="text"
                           id="user_name"
                           name="user_name"
                           class="form-control <?= isset($errors['user_name']) ? 'has-error' : '' ?>"
                           value="<?= e($userName) ?>"
                           minlength="4"
                           maxlength="30"
                           required>

                    <?php if (isset($errors['user_name'])): ?>
                        <span class="field-error"><?= e($errors['user_name']) ?></span>
                    <?php endif; ?>
                </div>

            </div>

            <!-- PERSONAL DETAILS -->
            <h5 class="form-section-title">Personal Details</h5>

            <div class="row">

                <div class="col-md-6 mb-3">
                    <label for="first_name">First Name <span class="text-danger">*</span></label>
                    <input type="text"
                           id="first_name"
                           name="first_name"
                           class="form-control <?= isset($errors['first_name']) ? 'has-error' : '' ?>"
                           value="<?= e($firstName) ?>"
                           required>

                    <?php if (isset($errors['first_name'])): ?>
                        <span class="field-error"><?= e($errors['first_name']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="col-md-6 mb-3">
                    <label for="last_name">Last Name <span class="text-danger">*</span></label>
                    <input type="text"
                           id="last_name"
                           name="last_name"
                           class="form-control <?= isset($errors['last_name']) ? 'has-error' : '' ?>"
                           value="<?= e($lastName) ?>"
                           required>

                    <?php if (isset($errors['last_name'])): ?>
                        <span class="field-error"><?= e($errors['last_name']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="col-md-6 mb-3">
                    <label for="gender">Gender <span class="text-danger">*</span></label>
                    <select id="gender"
                            name="gender"
                            class="form-select <?= isset($errors['gender']) ? 'has-error' : '' ?>"
                            required>

                        <option value="">Select Gender</option>
                        <option value="Male" <?= $gender === 'Male' ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= $gender === 'Female' ? 'selected' : '' ?>>Female</option>
                        <option value="Other" <?= $gender === 'Other' ? 'selected' : '' ?>>Other</option>

                    </select>

                    <?php if (isset($errors['gender'])): ?>
                        <span class="field-error"><?= e($errors['gender']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="col-md-6 mb-3">
                    <label for="email">Email Address <span class="text-danger">*</span></label>
                    <input type="email"
                           id="email"
                           name="email"
                           class="form-control <?= isset($errors['email']) ? 'has-error' : '' ?>"
                           value="<?= e($email) ?>"
                           required>

                    <?php if (isset($errors['email'])): ?>
                        <span class="field-error"><?= e($errors['email']) ?></span>
                    <?php endif; ?>
                </div>

            </div>

            <!-- PASSWORD SETTINGS -->
            <h5 class="form-section-title">Password Settings</h5>

            <div class="row">

                <div class="col-md-6 mb-3">
                    <label for="password">New Password</label>
                    <input type="password"
                           id="password"
                           name="password"
                           class="form-control <?= isset($errors['password']) ? 'has-error' : '' ?>"
                           minlength="8"
                           placeholder="Leave blank to keep current password">

                    <?php if (isset($errors['password'])): ?>
                        <span class="field-error"><?= e($errors['password']) ?></span>
                    <?php endif; ?>

                    <small class="text-muted">
                        Leave blank if you do not want to change the password.
                    </small>
                </div>

            </div>

            <!-- CONTACT DETAILS -->
            <h5 class="form-section-title">Contact Details</h5>

            <div class="row">

                <div class="col-md-6 mb-3">
                    <label for="address_line1">Address Line 1 <span class="text-danger">*</span></label>
                    <input type="text"
                           id="address_line1"
                           name="address_line1"
                           class="form-control <?= isset($errors['address_line1']) ? 'has-error' : '' ?>"
                           value="<?= e($addressLine1) ?>"
                           required>

                    <?php if (isset($errors['address_line1'])): ?>
                        <span class="field-error"><?= e($errors['address_line1']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="col-md-6 mb-3">
                    <label for="address_line2">Address Line 2 <span class="text-danger">*</span></label>
                    <input type="text"
                           id="address_line2"
                           name="address_line2"
                           class="form-control <?= isset($errors['address_line2']) ? 'has-error' : '' ?>"
                           value="<?= e($addressLine2) ?>"
                           required>

                    <?php if (isset($errors['address_line2'])): ?>
                        <span class="field-error"><?= e($errors['address_line2']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="col-md-6 mb-3">
                    <label for="address_line3">Address Line 3</label>
                    <input type="text"
                           id="address_line3"
                           name="address_line3"
                           class="form-control"
                           value="<?= e($addressLine3) ?>">
                </div>

                <div class="col-md-6 mb-3">
                    <label for="mobile_no">Mobile Number <span class="text-danger">*</span></label>
                    <input type="tel"
                           id="mobile_no"
                           name="mobile_no"
                           class="form-control <?= isset($errors['mobile_no']) ? 'has-error' : '' ?>"
                           value="<?= e($mobileNo) ?>"
                           placeholder="0712345678"
                           required>

                    <?php if (isset($errors['mobile_no'])): ?>
                        <span class="field-error"><?= e($errors['mobile_no']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="col-md-6 mb-3">
                    <label for="telno">Telephone Number</label>
                    <input type="tel"
                           id="telno"
                           name="telno"
                           class="form-control <?= isset($errors['telno']) ? 'has-error' : '' ?>"
                           value="<?= e($telNo) ?>"
                           placeholder="0112345678">

                    <?php if (isset($errors['telno'])): ?>
                        <span class="field-error"><?= e($errors['telno']) ?></span>
                    <?php endif; ?>
                </div>

            </div>

            <!-- FORM BUTTONS -->
            <div class="d-flex justify-content-end gap-2 mt-4">

                <a href="manage.php" class="btn btn-light border">
                    Cancel
                </a>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-2"></i>
                    Update User
                </button>

            </div>

        </form>

    </div>

</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../layouts.php';
?>
