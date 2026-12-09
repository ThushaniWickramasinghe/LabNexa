
<?php
session_start();

include '../function.php';
include '../mail.php';

// Default values
$message = array();

$first_name = '';
$last_name = '';
$gender = '';
$grade = '';
$class = '';
$admission_number = '';
$email = '';
$address_line1 = '';
$address_line2 = '';
$address_line3 = '';
$telno = '';
$mobile_no = '';
$user_name = '';
$password = '';

// Process form submission before including header.php
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    extract($_POST);

    $first_name = dataClean($first_name);
    $last_name = dataClean($last_name);
    $address_line1 = dataClean($address_line1);
    $address_line2 = dataClean($address_line2);
    $address_line3 = dataClean($address_line3);
    $admission_number = dataClean($admission_number);

    // Required validation

    if (!isset($gender)) {
        $message['gender'] = "Gender is required";
    }

    if (empty($user_name)) {
        $message['user_name'] = "User Name is required";
    }

    if (empty($password)) {
        $message['password'] = "Password is required";
    }

    if (empty($address_line1)) {
        $message['address_line1'] = "The Address Line 1 should not be blank...!";
    }

    if (empty($address_line2)) {
        $message['address_line2'] = "The Address Line 2 should not be blank...!";
    }

    if (empty($mobile_no)) {
        $message['mobile_no'] = "The Mobile Number should not be blank...!";
    }

    // Advance validation

    if (empty($first_name)) {
        $message['first_name'] = "The first name should not be blank...!";
    } elseif (ctype_alpha(str_replace(' ', '', $first_name)) === false) {
        $message['first_name'] = "Only letters and white space allowed";
    }

    if (empty($last_name)) {
        $message['last_name'] = "The last name should not be blank...!";
    } elseif (ctype_alpha(str_replace(' ', '', $last_name)) === false) {
        $message['last_name'] = "Only letters and white space allowed";
    }

    // Email validation

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message['email'] = "Invalid Email Address...!";
    } else {
        $db = dbConn();
        $sql = "SELECT * FROM students WHERE Email='$email'";
        $result = $db->query($sql);

        if ($result->num_rows > 0) {
            $message['email'] = "This Email address already exists...!";
        }
    }

    // Admission number validation

    if (!empty($admission_number)) {
        $db = dbConn();
        $sql = "SELECT * FROM students WHERE Admission_number='$admission_number'";
        $result = $db->query($sql);

        if ($result->num_rows > 0) {
            $message['admission_number'] = "This Admission Number already exists...!";
        }
    }

    // Username validation

    if (!empty($user_name)) {
        $db = dbConn();
        $sql = "SELECT * FROM users WHERE UserName='$user_name'";
        $result = $db->query($sql);

        if ($result->num_rows > 0) {
            $message['user_name'] = "This User Name already exists...!";
        }
    }

    // Password validation

    if (!empty($password)) {
        if (strlen($password) < 8) {
            $message['password'] = "The password should be 8 characters or more";
        }
    }

    // Database insertion - original queries retained

    if (empty($message)) {

        $pw = password_hash($password, PASSWORD_DEFAULT);
        $db = dbConn();

        $sql = "INSERT INTO `users`(`UserName`, `Password`, `FirstName`, `LastName`,`UserType`,`Status`) VALUES ('$user_name','$pw','$first_name','$last_name','student', '1')";
        $db->query($sql);

        $user_id = $db->insert_id;
        $reg_number = date('Y') . date('m') . date('d') . $user_id;
        $_SESSION['RNO'] = $reg_number;

        $sql = "INSERT INTO `students`(`Email`, `AddressLine1`, `AddressLine2`, `AddressLine3`, `TelNo`, `MobileNo`, `Gender`, `ClassId`, `GradeId`, `Admission_number`,`RegNo`,`UserId`,`status`) VALUES ('$email','$address_line1','$address_line2','$address_line3','$telno','$mobile_no','$gender','$class','$grade','$admission_number','$reg_number','$user_id','1')";
        $db->query($sql);

        $msg = "<h1>SUCCESS</h1>";
        $msg .= "<h2>Congratulations</h2>";
        $msg .= "<p>Your account has been successfully created</p>";
        $msg .= "<a href='http://localhost/labnexa/verify.php'>Click here to verify your account</a>";

        sendEmail($email, $first_name, "Account Verification", $msg);

        header("Location: register_success.php");
        exit();
    }
}

// Output escaping
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Include header after PHP processing
include 'header.php';
?>

<style>

/* ======================================
   LABNEXA REGISTRATION PAGE
====================================== */

body {
    background: #f0f5fa;
    color: #334155;
}

.registration-section {
    min-height: calc(100vh - 85px);
    padding: 40px 15px 55px;
    background: #f0f5fa;
}

.registration-wrapper {
    max-width: 1050px;
    margin: 0 auto;
}

/* Heading */

.registration-heading {
    text-align: center;
    margin-bottom: 28px;
}

.registration-heading .heading-icon {
    width: 55px;
    height: 55px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #dceeff;
    color: #1769aa;
    font-size: 25px;
    border-radius: 14px;
    margin: 0 auto 12px;
}

.registration-heading h2 {
    color: #12345a;
    font-size: 29px;
    font-weight: 800;
    margin-bottom: 7px;
}

.registration-heading p {
    color: #64748b;
    font-size: 14px;
    margin: 0;
}

/* Form card */

.registration-card {
    background: #ffffff;
    border: 1px solid #e3edf6;
    border-radius: 15px;
    padding: 35px 40px;
    box-shadow: 0 8px 30px rgba(16, 42, 67, 0.08);
}

/* Section headings */

.form-section-title {
    display: flex;
    align-items: center;
    gap: 11px;
    color: #12345a;
    font-size: 17px;
    font-weight: 750;
    padding-bottom: 12px;
    margin: 8px 0 22px;
    border-bottom: 1px solid #e5edf5;
}

.form-section-title i {
    width: 35px;
    height: 35px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #e5f2fc;
    color: #1769aa;
    border-radius: 9px;
    font-size: 18px;
}

/* Form controls */

.registration-card .form-group {
    margin-bottom: 18px;
}

.registration-card label {
    display: block;
    color: #334155;
    font-size: 13px;
    font-weight: 650;
    margin-bottom: 7px;
}

.required-mark {
    color: #dc3545;
}

.registration-card .form-control,
.registration-card .form-select {
    min-height: 44px;
    padding: 9px 13px;
    border: 1px solid #dbe5ef;
    border-radius: 7px;
    background-color: #ffffff;
    color: #334155;
    font-size: 14px;
    transition: all 0.2s ease;
}

.registration-card .form-control::placeholder {
    color: #9aa9b9;
}

.registration-card .form-control:focus,
.registration-card .form-select:focus {
    border-color: #1685d9;
    box-shadow: 0 0 0 3px rgba(22, 133, 217, 0.12);
}

/* Gender */

.gender-options {
    display: flex;
    gap: 28px;
    align-items: center;
    min-height: 40px;
}

.gender-options .form-check {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
}

.gender-options .form-check-input {
    width: 17px;
    height: 17px;
    margin: 0;
    cursor: pointer;
}

.gender-options .form-check-input:checked {
    background-color: #1685d9;
    border-color: #1685d9;
}

.gender-options .form-check-label {
    margin: 0;
    font-weight: 500;
    cursor: pointer;
}

/* Error messages */

.field-error {
    display: block;
    color: #dc3545;
    font-size: 12px;
    margin-top: 5px;
}

.password-hint {
    color: #718096;
    font-size: 12px;
    margin-top: 6px;
}

/* Submit button */

.registration-submit {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 13px 20px;
    margin-top: 10px;
    background: linear-gradient(110deg, #12345a, #1769aa);
    color: #ffffff;
    border: none;
    border-radius: 8px;
    font-size: 15px;
    font-weight: 700;
    transition: 0.3s;
    cursor: pointer;
}

.registration-submit:hover {
    background: linear-gradient(110deg, #0b263f, #10558e);
    transform: translateY(-2px);
    box-shadow: 0 6px 15px rgba(18, 52, 90, 0.2);
}

.registration-submit:focus-visible,
.registration-footer a:focus-visible {
    outline: 3px solid #1685d9;
    outline-offset: 3px;
}

/* Login link */

.registration-footer {
    text-align: center;
    color: #64748b;
    font-size: 13px;
    margin-top: 20px;
}

.registration-footer a {
    color: #1769aa;
    font-weight: 700;
    text-decoration: none;
}

.registration-footer a:hover {
    text-decoration: underline;
}

/* Responsive layout */

@media (max-width: 767px) {

    .registration-section {
        padding: 28px 12px 40px;
    }

    .registration-card {
        padding: 25px 20px;
    }

    .registration-heading h2 {
        font-size: 25px;
    }
}

@media (max-width: 420px) {

    .registration-card {
        padding: 22px 16px;
    }

    .form-section-title {
        font-size: 15px;
    }
}

</style>


<main id="main">

    <section class="registration-section">

        <div class="registration-wrapper">

            <!-- Page Heading -->

            <div class="registration-heading">

                <div class="heading-icon">
                    <i class="bi bi-person-plus-fill"></i>
                </div>

                <h2>Create Your Account</h2>

                <p>
                    Register with LabNexa to access laboratory resources
                    and manage your equipment reservations.
                </p>

            </div>


            <!-- Registration Form -->

            <div class="registration-card">

                <form
                    action="<?= e($_SERVER['PHP_SELF']); ?>"
                    method="post"
                    role="form"
                    novalidate>


                    <!-- Personal Details -->

                    <h5 class="form-section-title">
                        <i class="bi bi-person"></i>
                        Personal Details
                    </h5>

                    <div class="row">

                        <div class="form-group col-md-6">

                            <label for="first_name">
                                First Name <span class="required-mark">*</span>
                            </label>

                            <input
                                type="text"
                                name="first_name"
                                class="form-control"
                                id="first_name"
                                value="<?= e(@$first_name); ?>"
                                placeholder="Enter your first name"
                                required>

                            <span class="field-error">
                                <?= e(@$message['first_name']); ?>
                            </span>

                        </div>


                        <div class="form-group col-md-6">

                            <label for="last_name">
                                Last Name <span class="required-mark">*</span>
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                name="last_name"
                                id="last_name"
                                value="<?= e(@$last_name); ?>"
                                placeholder="Enter your last name"
                                required>

                            <span class="field-error">
                                <?= e(@$message['last_name']); ?>
                            </span>

                        </div>

                    </div>


                    <!-- Gender -->

                    <div class="form-group">

                        <label>
                            Gender <span class="required-mark">*</span>
                        </label>

                        <div class="gender-options">

                            <div class="form-check">

                                <input
                                    class="form-check-input"
                                    type="radio"
                                    name="gender"
                                    id="male"
                                    value="male"
                                    <?= (@$gender == 'male') ? 'checked' : ''; ?>>

                                <label class="form-check-label" for="male">
                                    Male
                                </label>

                            </div>


                            <div class="form-check">

                                <input
                                    class="form-check-input"
                                    type="radio"
                                    name="gender"
                                    id="female"
                                    value="female"
                                    <?= (@$gender == 'female') ? 'checked' : ''; ?>>

                                <label class="form-check-label" for="female">
                                    Female
                                </label>

                            </div>

                        </div>

                        <span class="field-error">
                            <?= e(@$message['gender']); ?>
                        </span>

                    </div>


                    <!-- Academic Details -->

                    <h5 class="form-section-title mt-4">

                        <i class="bi bi-mortarboard"></i>
                        Academic Details

                    </h5>

                    <div class="row">

                        <div class="form-group col-md-4">

                            <label for="grade">
                                Select Grade
                            </label>

                            <select
                                class="form-select"
                                id="grade"
                                name="grade"
                                required>

                                <option value="">Select Grade</option>

                                <?php for ($i = 1; $i <= 13; $i++): ?>

                                    <option
                                        value="<?= $i; ?>"
                                        <?= (@$grade == $i) ? 'selected' : ''; ?>>

                                        Grade <?= $i; ?>

                                    </option>

                                <?php endfor; ?>

                            </select>

                        </div>


                        <div class="form-group col-md-4">

                            <label for="class">
                                Select Class
                            </label>

                            <select
                                class="form-select"
                                id="class"
                                name="class"
                                required>

                                <option value="">Select Class</option>

                                <?php foreach (range('A', 'I') as $letter): ?>

                                    <option
                                        value="<?= $letter; ?>"
                                        <?= (@$class == $letter) ? 'selected' : ''; ?>>

                                        Class <?= $letter; ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <div class="form-group col-md-4">

                            <label for="admission_number">
                                Admission Number
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                name="admission_number"
                                id="admission_number"
                                value="<?= e(@$admission_number); ?>"
                                placeholder="Admission Number">

                            <span class="field-error">
                                <?= e(@$message['admission_number']); ?>
                            </span>

                        </div>

                    </div>


                    <!-- Contact Details -->

                    <h5 class="form-section-title mt-4">

                        <i class="bi bi-telephone"></i>
                        Contact Details

                    </h5>


                    <div class="form-group">

                        <label for="email">
                            Email Address <span class="required-mark">*</span>
                        </label>

                        <input
                            type="email"
                            class="form-control"
                            name="email"
                            id="email"
                            value="<?= e(@$email); ?>"
                            placeholder="example@email.com"
                            required>

                        <span class="field-error">
                            <?= e(@$message['email']); ?>
                        </span>

                    </div>


                    <div class="row">

                        <div class="form-group col-md-4">

                            <label for="address_line1">
                                Address Line 1 <span class="required-mark">*</span>
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                name="address_line1"
                                id="address_line1"
                                value="<?= e(@$address_line1); ?>"
                                placeholder="House / Street"
                                required>

                            <span class="field-error">
                                <?= e(@$message['address_line1']); ?>
                            </span>

                        </div>


                        <div class="form-group col-md-4">

                            <label for="address_line2">
                                Address Line 2 <span class="required-mark">*</span>
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                name="address_line2"
                                id="address_line2"
                                value="<?= e(@$address_line2); ?>"
                                placeholder="Town / City"
                                required>

                            <span class="field-error">
                                <?= e(@$message['address_line2']); ?>
                            </span>

                        </div>


                        <div class="form-group col-md-4">

                            <label for="address_line3">
                                Address Line 3
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                name="address_line3"
                                id="address_line3"
                                value="<?= e(@$address_line3); ?>"
                                placeholder="District">

                        </div>

                    </div>


                    <div class="row">

                        <div class="form-group col-md-6">

                            <label for="telno">
                                Telephone Number (Home)
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                name="telno"
                                id="telno"
                                value="<?= e(@$telno); ?>"
                                placeholder="Home telephone number">

                        </div>


                        <div class="form-group col-md-6">

                            <label for="mobile_no">
                                Mobile Number <span class="required-mark">*</span>
                            </label>

                            <input
                                type="text"
                                class="form-control"
                                name="mobile_no"
                                id="mobile_no"
                                value="<?= e(@$mobile_no); ?>"
                                placeholder="Mobile number"
                                required>

                            <span class="field-error">
                                <?= e(@$message['mobile_no']); ?>
                            </span>

                        </div>

                    </div>


                    <!-- User Account Details -->

                    <h5 class="form-section-title mt-4">

                        <i class="bi bi-shield-lock"></i>
                        User Account Details

                    </h5>


                    <div class="form-group">

                        <label for="user_name">
                            Username <span class="required-mark">*</span>
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            name="user_name"
                            id="user_name"
                            value="<?= e(@$user_name); ?>"
                            placeholder="Choose a username"
                            required>

                        <span class="field-error">
                            <?= e(@$message['user_name']); ?>
                        </span>

                    </div>


                    <div class="form-group">

                        <label for="password">
                            Password <span class="required-mark">*</span>
                        </label>

                        <input
                            type="password"
                            class="form-control"
                            name="password"
                            id="password"
                            placeholder="Create a password"
                            required>

                        <div class="password-hint">
                            Password must contain at least 8 characters.
                        </div>

                        <span class="field-error">
                            <?= e(@$message['password']); ?>
                        </span>

                    </div>


                    <!-- Submit -->

                    <button type="submit" class="registration-submit">

                        <i class="bi bi-person-check"></i>
                        Create Account

                    </button>


                    <div class="registration-footer">

                        Already have an account?

                        <a href="login.php">Login here</a>

                    </div>

                </form>

            </div>

        </div>

    </section>

</main>
