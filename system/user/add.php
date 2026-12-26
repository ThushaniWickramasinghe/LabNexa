
<?php
require_once __DIR__ . '/../init.php';

$pageTitle = 'Add New User';
$activePage = 'users';

/* Helper */
if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

/* Phone Number Normalization */
if (!function_exists('normalizePhoneNumber')) {
    function normalizePhoneNumber($number) {
        return preg_replace('/[\s-]+/', '', trim($number));
    }
}

/* CSRF Token */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];
$errors = [];

$firstName = '';
$lastName = '';
$userName = '';
$email = '';
$password = '';
$gender = '';
$addressLine1 = '';
$addressLine2 = '';
$addressLine3 = '';
$telNo = '';
$mobileNo = '';

/* Form Submission */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* CSRF Validation */
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $errors['general'] = 'Invalid form submission. Please refresh the page and try again.';
    }

    /* Get Submitted Values */
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $userName = trim($_POST['user_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $gender = trim($_POST['gender'] ?? '');

    $addressLine1 = trim($_POST['address_line1'] ?? '');
    $addressLine2 = trim($_POST['address_line2'] ?? '');
    $addressLine3 = trim($_POST['address_line3'] ?? '');

    $telNo = trim($_POST['telno'] ?? '');
    $mobileNo = trim($_POST['mobile_no'] ?? '');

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

    /* Password */
    if ($password === '') {
        $errors['password'] = 'Password is required.';
    } elseif (strlen($password) < 8) {
        $errors['password'] = 'Password must contain at least 8 characters.';
    }

    /* Address Lines */
    if ($addressLine1 === '') {
        $errors['address_line1'] = 'Address Line 1 is required.';
    }

    if ($addressLine2 === '') {
        $errors['address_line2'] = 'Address Line 2 is required.';
    }

    /* Mobile Number - Required */
    $normalizedMobile = normalizePhoneNumber($mobileNo);

    if ($normalizedMobile === '') {
        $errors['mobile_no'] = 'Mobile number is required.';
    } elseif (!preg_match('/^(?:07\d{8}|\+947\d{8})$/', $normalizedMobile)) {
        $errors['mobile_no'] = 'Enter a valid Sri Lankan mobile number (07XXXXXXXX or +947XXXXXXXX).';
    }

    /* Telephone Number - Optional */
    $normalizedTel = normalizePhoneNumber($telNo);

    if ($normalizedTel !== '' && !preg_match('/^(?:0[1-9]\d{8}|\+94[1-9]\d{8})$/', $normalizedTel)) {
        $errors['telno'] = 'Enter a valid Sri Lankan telephone number.';
    }

    /* Check Duplicate Username */
    if ($userName !== '' && preg_match('/^[A-Za-z0-9._]{4,30}$/', $userName)) {
        $check = $conn->prepare("
            SELECT UserId
            FROM users
            WHERE UserName = ?
            LIMIT 1
        ");

        $check->bind_param('s', $userName);
        $check->execute();

        if ($check->get_result()->num_rows > 0) {
            $errors['user_name'] = 'This username is already registered.';
        }

        $check->close();
    }

    /* Check Duplicate Email */
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $check = $conn->prepare("
            SELECT UserId
            FROM users
            WHERE Email = ?
            LIMIT 1
        ");

        $check->bind_param('s', $email);
        $check->execute();

        if ($check->get_result()->num_rows > 0) {
            $errors['email'] = 'This email address is already registered.';
        }

        $check->close();
    }

    /* Create User Account */
    if (empty($errors)) {

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        $userType = 'Student';
        $status = '1';

        $mobileNo = $normalizedMobile;
        $telNo = $normalizedTel;

        $stmt = $conn->prepare("
            INSERT INTO users (
                UserName,
                Password,
                FirstName,
                LastName,
                Gender,
                Status,
                Email,
                AddressLine1,
                AddressLine2,
                AddressLine3,
                TelNo,
                MobileNo,
                UserType
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param(
            'sssssssssssss',
            $userName,
            $hashedPassword,
            $firstName,
            $lastName,
            $gender,
            $status,
            $email,
            $addressLine1,
            $addressLine2,
            $addressLine3,
            $telNo,
            $mobileNo,
            $userType
        );

        if ($stmt->execute()) {

            $_SESSION['user_message'] = [
                'type' => 'success',
                'text' => 'New user account created successfully.'
            ];

            $stmt->close();

            header('Location: manage.php');
            exit();

        } else {
            $errors['general'] = 'Unable to create the user account. Please try again.';
        }

        $stmt->close();
    }
}

ob_start();
?>

<style>
.user-form-card {
    background: #fff;
    border: 1px solid #e9eff5;
    border-radius: 12px;
    padding: 25px;
    box-shadow: 0 3px 12px rgba(16,42,67,.04);
}

.user-form-title {
    color: #102a43;
    font-size: 22px;
    font-weight: 700;
}

.user-form-description {
    color: #71869d;
    font-size: 12px;
    margin-bottom: 24px;
}

.user-form-card label {
    color: #294766;
    font-size: 12px;
    font-weight: 600;
    margin-bottom: 7px;
}

.user-form-card .form-control,
.user-form-card .form-select {
    min-height: 42px;
    border-color: #dce6f0;
    border-radius: 7px;
    font-size: 13px;
    box-shadow: none;
}

.user-form-card .form-control:focus,
.user-form-card .form-select:focus {
    border-color: #1769aa;
    box-shadow: 0 0 0 3px rgba(23,105,170,.1);
}

.form-section-title {
    color: #1769aa;
    font-size: 14px;
    font-weight: 600;
    padding-bottom: 10px;
    margin: 15px 0 18px;
    border-bottom: 1px solid #e9eff5;
}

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

/* BACK BUTTON */

.user-back-btn {
    background-color: #245f87;
    border-color: #245f87;
    font-size: 12px;
    font-weight: 600;
    padding: 10px 20px;
    border-radius: 6px;
}

.user-back-btn:hover {
    background-color: #194b6e;
    border-color: #194b6e;
}
</style>

<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">
    <div>
        <h3 class="user-form-title">Add New User</h3>
        <p class="user-form-description">
            Create a new user account for the LabNexa system.
        </p>
    </div>

    <a href="manage.php" class="btn btn-primary user-back-btn">
        <i class="fas fa-chevron-left me-2"></i>
        Back
    </a>
</div>

<div class="user-form-card">

    <form method="POST" novalidate>

        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

        <h6 class="form-section-title">Personal Information</h6>

        <div class="row g-3">

            <div class="col-md-6">
                <label>First Name *</label>
                <input type="text"
                       name="first_name"
                       class="form-control <?= isset($errors['first_name']) ? 'has-error' : '' ?>"
                       value="<?= e($firstName) ?>"
                       required>
                <?php if (isset($errors['first_name'])): ?>
                    <small class="field-error"><?= e($errors['first_name']) ?></small>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label>Last Name *</label>
                <input type="text"
                       name="last_name"
                       class="form-control <?= isset($errors['last_name']) ? 'has-error' : '' ?>"
                       value="<?= e($lastName) ?>"
                       required>
                <?php if (isset($errors['last_name'])): ?>
                    <small class="field-error"><?= e($errors['last_name']) ?></small>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label>Gender *</label>
                <select name="gender"
                        class="form-select <?= isset($errors['gender']) ? 'has-error' : '' ?>"
                        required>
                    <option value="">Select Gender</option>
                    <option value="Male" <?= $gender === 'Male' ? 'selected' : '' ?>>Male</option>
                    <option value="Female" <?= $gender === 'Female' ? 'selected' : '' ?>>Female</option>
                    <option value="Other" <?= $gender === 'Other' ? 'selected' : '' ?>>Other</option>
                </select>
                <?php if (isset($errors['gender'])): ?>
                    <small class="field-error"><?= e($errors['gender']) ?></small>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label>Email Address *</label>
                <input type="email"
                       name="email"
                       class="form-control <?= isset($errors['email']) ? 'has-error' : '' ?>"
                       value="<?= e($email) ?>"
                       required>
                <?php if (isset($errors['email'])): ?>
                    <small class="field-error"><?= e($errors['email']) ?></small>
                <?php endif; ?>
            </div>

        </div>

        <h6 class="form-section-title mt-4">Account Information</h6>

        <div class="row g-3">

            <div class="col-md-6">
                <label>Username *</label>
                <input type="text"
                       name="user_name"
                       class="form-control <?= isset($errors['user_name']) ? 'has-error' : '' ?>"
                       value="<?= e($userName) ?>"
                       minlength="4"
                       maxlength="30"
                       required>
                <?php if (isset($errors['user_name'])): ?>
                    <small class="field-error"><?= e($errors['user_name']) ?></small>
                <?php else: ?>
                    <small class="text-muted">4–30 characters. Letters, numbers, dots and underscores only.</small>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label>Password *</label>
                <input type="password"
                       name="password"
                       class="form-control <?= isset($errors['password']) ? 'has-error' : '' ?>"
                       minlength="8"
                       autocomplete="new-password"
                       required>
                <?php if (isset($errors['password'])): ?>
                    <small class="field-error"><?= e($errors['password']) ?></small>
                <?php else: ?>
                    <small class="text-muted">Minimum 8 characters.</small>
                <?php endif; ?>
            </div>

        </div>

        <h6 class="form-section-title mt-4">Contact Information</h6>

        <div class="row g-3">

            <div class="col-md-6">
                <label>Address Line 1 *</label>
                <input type="text"
                       name="address_line1"
                       class="form-control <?= isset($errors['address_line1']) ? 'has-error' : '' ?>"
                       value="<?= e($addressLine1) ?>"
                       required>
                <?php if (isset($errors['address_line1'])): ?>
                    <small class="field-error"><?= e($errors['address_line1']) ?></small>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label>Address Line 2 *</label>
                <input type="text"
                       name="address_line2"
                       class="form-control <?= isset($errors['address_line2']) ? 'has-error' : '' ?>"
                       value="<?= e($addressLine2) ?>"
                       required>
                <?php if (isset($errors['address_line2'])): ?>
                    <small class="field-error"><?= e($errors['address_line2']) ?></small>
                <?php endif; ?>
            </div>

            <div class="col-md-6">
                <label>Address Line 3</label>
                <input type="text"
                       name="address_line3"
                       class="form-control"
                       value="<?= e($addressLine3) ?>">
            </div>

            <div class="col-md-6">
            </div>

            <div class="col-md-6">
                <label>Mobile Number *</label>
                <input type="text"
                       name="mobile_no"
                       class="form-control <?= isset($errors['mobile_no']) ? 'has-error' : '' ?>"
                       value="<?= e($mobileNo) ?>"
                       placeholder="Eg:07XXXXXXXX or +947XXXXXXXX"
                       required>
                <?php if (isset($errors['mobile_no'])): ?>
                    <small class="field-error"><?= e($errors['mobile_no']) ?></small>
                <?php endif; ?>
            </div>
            
            <div class="col-md-6">
                <label>Telephone Number</label>
                <input type="text"
                       name="telno"
                       class="form-control <?= isset($errors['telno']) ? 'has-error' : '' ?>"
                       value="<?= e($telNo) ?>"
                       placeholder="Eg: 0112345678">
                <?php if (isset($errors['telno'])): ?>
                    <small class="field-error"><?= e($errors['telno']) ?></small>
                <?php endif; ?>
            </div>

        </div>

        <?php if (isset($errors['general'])): ?>
            <div class="field-error mt-3"><?= e($errors['general']) ?></div>
        <?php endif; ?>

        <div class="d-flex justify-content-end gap-2 mt-4">
            <a href="manage.php" class="btn btn-light border">
                Cancel
            </a>

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-user-plus me-2"></i>
                Create User
            </button>
        </div>

    </form>

</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../layouts.php';
?>
