
<?php
require_once __DIR__ . '/../init.php';

$pageTitle = 'Add New User';
$activePage = 'users';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];

$firstName = '';
$lastName = '';
$userName = '';
$email = '';
$gender = '';
$addressLine1 = '';
$addressLine2 = '';
$addressLine3 = '';
$telNo = '';
$mobileNo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid request. Please try again.';
    } else {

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

        if ($firstName === '') {
            $errors[] = 'First name is required.';
        }

        if ($lastName === '') {
            $errors[] = 'Last name is required.';
        }

        if ($userName === '') {
            $errors[] = 'Username is required.';
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        if (strlen($password) < 8) {
            $errors[] = 'Password must contain at least 8 characters.';
        }

        if (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
            $errors[] = 'Please select a valid gender.';
        }

        // Check username and email duplicates
        if (!$errors) {

            $check = $conn->prepare("
                SELECT UserId
                FROM users
                WHERE UserName = ? OR Email = ?
                LIMIT 1
            ");

            $check->bind_param('ss', $userName, $email);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {
                $errors[] = 'This username or email address is already registered.';
            }

            $check->close();
        }

        // Create account
        if (!$errors) {

            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $userType = 'Student';
            $status = '1';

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

                $errors[] = 'Unable to create the user account. Please try again.';
            }

            $stmt->close();
        }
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
</style>

<div class="mb-4">

    <h3 class="user-form-title">Add New User</h3>

    <p class="user-form-description">
        Create a new user account for the LabNexa system.
    </p>

</div>


<div class="user-form-card">

    <?php if ($errors): ?>

        <div class="alert alert-danger">

            <ul class="mb-0">

                <?php foreach ($errors as $error): ?>

                    <li><?= htmlspecialchars($error) ?></li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>


    <form method="POST">

        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">


        <h6 class="form-section-title">Personal Information</h6>

        <div class="row g-3">

            <div class="col-md-6">
                <label>First Name *</label>

                <input type="text"
                       name="first_name"
                       class="form-control"
                       value="<?= htmlspecialchars($firstName) ?>"
                       required>
            </div>

            <div class="col-md-6">
                <label>Last Name *</label>

                <input type="text"
                       name="last_name"
                       class="form-control"
                       value="<?= htmlspecialchars($lastName) ?>"
                       required>
            </div>

            <div class="col-md-6">
                <label>Gender *</label>

                <select name="gender" class="form-select" required>

                    <option value="">Select Gender</option>

                    <option value="Male" <?= $gender === 'Male' ? 'selected' : '' ?>>
                        Male
                    </option>

                    <option value="Female" <?= $gender === 'Female' ? 'selected' : '' ?>>
                        Female
                    </option>

                    <option value="Other" <?= $gender === 'Other' ? 'selected' : '' ?>>
                        Other
                    </option>

                </select>
            </div>

            <div class="col-md-6">
                <label>Email Address *</label>

                <input type="email"
                       name="email"
                       class="form-control"
                       value="<?= htmlspecialchars($email) ?>"
                       required>
            </div>

        </div>


        <h6 class="form-section-title mt-4">Account Information</h6>

        <div class="row g-3">

            <div class="col-md-6">
                <label>Username *</label>

                <input type="text"
                       name="user_name"
                       class="form-control"
                       value="<?= htmlspecialchars($userName) ?>"
                       required>
            </div>

            <div class="col-md-6">
                <label>Password *</label>

                <input type="password"
                       name="password"
                       class="form-control"
                       minlength="8"
                       autocomplete="new-password"
                       required>

                <small class="text-muted">
                    Minimum 8 characters.
                </small>
            </div>

        </div>


        <h6 class="form-section-title mt-4">Contact Information</h6>

        <div class="row g-3">

            <div class="col-md-6">
                <label>Address Line 1</label>

                <input type="text"
                       name="address_line1"
                       class="form-control"
                       value="<?= htmlspecialchars($addressLine1) ?>">
            </div>

            <div class="col-md-6">
                <label>Address Line 2</label>

                <input type="text"
                       name="address_line2"
                       class="form-control"
                       value="<?= htmlspecialchars($addressLine2) ?>">
            </div>

            <div class="col-md-6">
                <label>Address Line 3</label>

                <input type="text"
                       name="address_line3"
                       class="form-control"
                       value="<?= htmlspecialchars($addressLine3) ?>">
            </div>

            <div class="col-md-6">
                <label>Telephone Number</label>

                <input type="text"
                       name="telno"
                       class="form-control"
                       value="<?= htmlspecialchars($telNo) ?>">
            </div>

            <div class="col-md-6">
                <label>Mobile Number</label>

                <input type="text"
                       name="mobile_no"
                       class="form-control"
                       value="<?= htmlspecialchars($mobileNo) ?>">
            </div>

        </div>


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
