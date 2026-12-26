
<?php
require_once __DIR__ . '/../init.php';

$pageTitle = 'Edit User';
$activePage = 'users';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$userId || $userId <= 0) {
    $_SESSION['user_message'] = [
        'type' => 'error',
        'text' => 'Invalid user selected.'
    ];
    header('Location: manage.php');
    exit();
}

// Get existing user
$stmt = $conn->prepare("
    SELECT UserId, UserName, FirstName, LastName, Gender, Email,
           AddressLine1, AddressLine2, AddressLine3, TelNo, MobileNo
    FROM users
    WHERE UserId = ?
    AND (UserType IS NULL OR LOWER(UserType) <> 'admin')
    LIMIT 1
");
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    $_SESSION['user_message'] = [
        'type' => 'error',
        'text' => 'User not found.'
    ];
    header('Location: manage.php');
    exit();
}

$errors = [];

$firstName = $user['FirstName'] ?? '';
$lastName = $user['LastName'] ?? '';
$userName = $user['UserName'] ?? '';
$gender = $user['Gender'] ?? '';
$email = $user['Email'] ?? '';

$addressLine1 = $user['AddressLine1'] ?? '';
$addressLine2 = $user['AddressLine2'] ?? '';
$addressLine3 = $user['AddressLine3'] ?? '';

$telNo = $user['TelNo'] ?? '';
$mobileNo = $user['MobileNo'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $errors['form'] = 'Invalid request. Please try again.';
    } else {

        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $gender = trim($_POST['gender'] ?? '');
        $email = trim($_POST['email'] ?? '');

        $addressLine1 = trim($_POST['address_line1'] ?? '');
        $addressLine2 = trim($_POST['address_line2'] ?? '');
        $addressLine3 = trim($_POST['address_line3'] ?? '');

        $telNo = trim($_POST['telno'] ?? '');
        $mobileNo = trim($_POST['mobile_no'] ?? '');

        $newPassword = $_POST['password'] ?? '';

        // First name
        if ($firstName === '') {
            $errors['first_name'] = 'The first name should not be blank...!';
        } elseif (!preg_match('/^[a-zA-Z ]+$/', $firstName)) {
            $errors['first_name'] = 'Only letters and white space allowed';
        }

        // Last name
        if ($lastName === '') {
            $errors['last_name'] = 'The last name should not be blank...!';
        } elseif (!preg_match('/^[a-zA-Z ]+$/', $lastName)) {
            $errors['last_name'] = 'Only letters and white space allowed';
        }

        // Gender
        if (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
            $errors['gender'] = 'Gender is required';
        }

        // Email
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Invalid Email Address...!';
        }

        // Address
        if ($addressLine1 === '') {
            $errors['address_line1'] = 'The Address Line 1 should not be blank...!';
        }

        if ($addressLine2 === '') {
            $errors['address_line2'] = 'The Address Line 2 should not be blank...!';
        }

        // Mobile number
        if ($mobileNo === '') {
            $errors['mobile_no'] = 'The Mobile Number should not be blank...!';
        }

        // Optional password
        if ($newPassword !== '' && strlen($newPassword) < 8) {
            $errors['password'] = 'The password should be 8 characters or more';
        }

        // Check duplicate email, excluding current user
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $check = $conn->prepare("
                SELECT UserId
                FROM users
                WHERE Email = ?
                AND UserId <> ?
                LIMIT 1
            ");

            $check->bind_param('si', $email, $userId);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {
                $errors['email'] = 'This Email address already exists...!';
            }

            $check->close();
        }

        // Update user
        if (empty($errors)) {

            if ($newPassword !== '') {

                $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

                $update = $conn->prepare("
                    UPDATE users
                    SET FirstName = ?,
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

                $update->bind_param(
                    'ssssssssssi',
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

                $update = $conn->prepare("
                    UPDATE users
                    SET FirstName = ?,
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

                $update->bind_param(
                    'sssssssssi',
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

            if ($update->execute()) {

                $_SESSION['user_message'] = [
                    'type' => 'success',
                    'text' => 'User details updated successfully.'
                ];

                $update->close();
                header('Location: manage.php');
                exit();

            } else {
                $errors['form'] = 'Unable to update user details. Please try again.';
            }

            $update->close();
        }
    }
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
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
</style>

<div class="d-flex flex-wrap justify-content-between align-items-start mb-4">
    <div>
        <h3 class="user-form-title">Edit User Details</h3>
    <p class="user-form-description">
        Update the selected user's personal and contact information.
    </p>
     </div>
    
    <a href="manage.php" class="btn btn-primary">
        <i class="fas fa-chevron-left me-2"></i>
        Back
    </a>
</div>

<div class="user-form-card">

    <?php if (isset($errors['form'])): ?>
        <div class="text-danger small mb-3">
            <?= e($errors['form']) ?>
        </div>
    <?php endif; ?>

    <form method="POST" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">

        <h6 class="form-section-title">Account Information</h6>

        <div class="row g-3">

            <div class="col-md-6">
                <label>User ID</label>
                <input type="text" class="form-control"
                       value="<?= (int)$user['UserId'] ?>" readonly>
            </div>

            <div class="col-md-6">
                <label>Username</label>
                <input type="text" class="form-control"
                       value="<?= e($userName) ?>" readonly>
            </div>

        </div>

        <h6 class="form-section-title mt-4">Personal Information</h6>

        <div class="row g-3">

            <div class="col-md-6">
                <label>First Name *</label>
                <input type="text" name="first_name"
                       class="form-control <?= isset($errors['first_name']) ? 'has-error' : '' ?>"
                       value="<?= e($firstName) ?>">
                <span class="field-error"><?= e($errors['first_name'] ?? '') ?></span>
            </div>

            <div class="col-md-6">
                <label>Last Name *</label>
                <input type="text" name="last_name"
                       class="form-control <?= isset($errors['last_name']) ? 'has-error' : '' ?>"
                       value="<?= e($lastName) ?>">
                <span class="field-error"><?= e($errors['last_name'] ?? '') ?></span>
            </div>

            <div class="col-md-6">
                <label>Gender *</label>
                <select name="gender"
                        class="form-select <?= isset($errors['gender']) ? 'has-error' : '' ?>">
                    <option value="">Select Gender</option>
                    <option value="Male" <?= $gender === 'Male' ? 'selected' : '' ?>>Male</option>
                    <option value="Female" <?= $gender === 'Female' ? 'selected' : '' ?>>Female</option>
                    <option value="Other" <?= $gender === 'Other' ? 'selected' : '' ?>>Other</option>
                </select>
                <span class="field-error"><?= e($errors['gender'] ?? '') ?></span>
            </div>

            <div class="col-md-6">
                <label>Email Address *</label>
                <input type="email" name="email"
                       class="form-control <?= isset($errors['email']) ? 'has-error' : '' ?>"
                       value="<?= e($email) ?>">
                <span class="field-error"><?= e($errors['email'] ?? '') ?></span>
            </div>

        </div>

        <h6 class="form-section-title mt-4">Change Password</h6>

        <div class="row g-3">
            <div class="col-md-6">
                <label>New Password</label>
                <input type="password" name="password"
                       class="form-control <?= isset($errors['password']) ? 'has-error' : '' ?>"
                       autocomplete="new-password">
                <small class="text-muted">Leave blank if you do not want to change the password.</small>
                <span class="field-error"><?= e($errors['password'] ?? '') ?></span>
            </div>
        </div>

        <h6 class="form-section-title mt-4">Contact Information</h6>

        <div class="row g-3">

            <div class="col-md-6">
                <label>Address Line 1 *</label>
                <input type="text" name="address_line1"
                       class="form-control <?= isset($errors['address_line1']) ? 'has-error' : '' ?>"
                       value="<?= e($addressLine1) ?>">
                <span class="field-error"><?= e($errors['address_line1'] ?? '') ?></span>
            </div>

            <div class="col-md-6">
                <label>Address Line 2 *</label>
                <input type="text" name="address_line2"
                       class="form-control <?= isset($errors['address_line2']) ? 'has-error' : '' ?>"
                       value="<?= e($addressLine2) ?>">
                <span class="field-error"><?= e($errors['address_line2'] ?? '') ?></span>
            </div>

            <div class="col-md-6">
                <label>Address Line 3</label>
                <input type="text" name="address_line3" class="form-control"
                       value="<?= e($addressLine3) ?>">
            </div>

            <div class="col-md-6">
                <label>Telephone Number</label>
                <input type="text" name="telno" class="form-control"
                       value="<?= e($telNo) ?>">
            </div>

            <div class="col-md-6">
                <label>Mobile Number *</label>
                <input type="text" name="mobile_no"
                       class="form-control <?= isset($errors['mobile_no']) ? 'has-error' : '' ?>"
                       value="<?= e($mobileNo) ?>">
                <span class="field-error"><?= e($errors['mobile_no'] ?? '') ?></span>
            </div>

        </div>

        <div class="d-flex justify-content-end gap-2 mt-4">
            <a href="manage.php" class="btn btn-light border">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save me-2"></i>Update User
            </button>
        </div>

    </form>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/../layouts.php';
?>
