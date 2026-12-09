
<?php
session_start();

require_once '../function.php';

// Redirect an already logged-in admin
if (
    isset($_SESSION['USERID']) &&
    isset($_SESSION['USERTYPE']) &&
    strtolower($_SESSION['USERTYPE']) === 'admin'
) {
    header("Location: dashboard.php");
    exit();
}

$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {

        $errorMessage = "Please enter your username and password.";

    } else {

        $db = dbConn();

        $sql = "SELECT UserId, UserName, Password, FirstName,
                       LastName, UserType, Status
                FROM users
                WHERE UserName = ?
                AND UserType = 'admin'
                LIMIT 1";

        $stmt = $db->prepare($sql);

        if (!$stmt) {
            $errorMessage = "Unable to process your login. Please try again.";
        } else {

            $stmt->bind_param("s", $username);
            $stmt->execute();

            $result = $stmt->get_result();

            if ($result && $result->num_rows === 1) {

                $admin = $result->fetch_assoc();

                if (
                    (string)$admin['Status'] === '1' &&
                    password_verify($password, $admin['Password'])
                ) {

                    // Secure session regeneration
                    session_regenerate_id(true);

                    // Store admin session details
                    $_SESSION['USERID'] = $admin['UserId'];
                    $_SESSION['FIRSTNAME'] = $admin['FirstName'];
                    $_SESSION['LASTNAME'] = $admin['LastName'];
                    $_SESSION['USERTYPE'] = 'admin';

                    // Directly access the admin dashboard
                    header("Location: dashboard.php");
                    exit();

                } else {

                    $errorMessage = "Invalid username or password.";
                }

            } else {

                $errorMessage = "Invalid username or password.";
            }

            $stmt->close();
        }

        $db->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>LabNexa | Admin Login</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 25px;
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #dceafa, #eef5fc, #d6e7f8);
        }

        .login-container {
            width: 100%;
            max-width: 1050px;
            min-height: 570px;
            display: flex;
            background: #ffffff;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 15px 45px rgba(16, 42, 67, 0.15);
        }

        .brand-section {
            width: 45%;
            background: linear-gradient(145deg, #102a43, #1769aa);
            color: #ffffff;
            padding: 65px 45px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: flex-start;
        }

        .brand-icon {
            width: 75px;
            height: 75px;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 34px;
            margin-bottom: 28px;
        }

        .brand-section h1 {
            font-size: 34px;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .brand-section h3 {
            font-size: 18px;
            font-weight: 500;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .brand-section p {
            font-size: 14px;
            line-height: 1.9;
            color: #e2edf8;
            max-width: 350px;
        }

        .brand-line {
            width: 65px;
            height: 4px;
            background: #70c3ff;
            border-radius: 5px;
            margin: 20px 0;
        }

        .form-section {
            width: 55%;
            padding: 65px 70px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .form-section h2 {
            font-size: 27px;
            color: #102a43;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .form-description {
            color: #71869d;
            font-size: 13px;
            margin-bottom: 32px;
        }

        .form-label {
            color: #294766;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 9px;
        }

        .input-group {
            height: 52px;
            border: 1px solid #dce6f0;
            border-radius: 10px;
            overflow: hidden;
            background: #f8fbfe;
        }

        .input-group:focus-within {
            border-color: #1769aa;
            box-shadow: 0 0 0 3px rgba(23, 105, 170, 0.10);
        }

        .input-group-text {
            background: transparent;
            border: none;
            color: #71869d;
            padding-left: 16px;
        }

        .input-group .form-control {
            border: none;
            background: transparent;
            box-shadow: none;
            font-size: 14px;
            padding-left: 10px;
        }

        .password-toggle {
            border: none;
            background: transparent;
            color: #71869d;
            padding: 0 16px;
            cursor: pointer;
        }

        .login-button {
            width: 100%;
            height: 52px;
            background: linear-gradient(90deg, #1769aa, #1685d9);
            border: none;
            border-radius: 10px;
            color: #ffffff;
            font-size: 15px;
            font-weight: 600;
            margin-top: 12px;
            transition: 0.3s;
        }

        .login-button:hover {
            background: linear-gradient(90deg, #102a43, #1769aa);
            transform: translateY(-2px);
            box-shadow: 0 7px 18px rgba(23, 105, 170, 0.2);
        }

        .login-footer {
            text-align: center;
            font-size: 11px;
            color: #8a9bad;
            margin-top: 35px;
        }

        .alert {
            font-size: 13px;
            border-radius: 9px;
        }

        @media (max-width: 850px) {
            .login-container {
                max-width: 600px;
                flex-direction: column;
            }

            .brand-section,
            .form-section {
                width: 100%;
            }

            .brand-section {
                padding: 35px;
            }

            .brand-icon {
                width: 55px;
                height: 55px;
                font-size: 25px;
                margin-bottom: 15px;
            }

            .brand-section h1 {
                font-size: 28px;
            }

            .brand-section p {
                max-width: none;
            }

            .form-section {
                padding: 40px 35px;
            }
        }

        @media (max-width: 480px) {
            body {
                padding: 12px;
            }

            .brand-section,
            .form-section {
                padding: 30px 22px;
            }

            .form-section h2 {
                font-size: 23px;
            }
        }
    </style>
</head>

<body>

<div class="login-container">

    <div class="brand-section">

        <div class="brand-icon">
            <i class="fas fa-microscope"></i>
        </div>

        <h1>LabNexa</h1>

        <div class="brand-line"></div>

        <h3>Laboratory Equipment Reservation System</h3>

        <p>
            Manage laboratory equipment, reservations and users
            through one centralized platform.
        </p>

        <p class="mt-4">
            <i class="fas fa-shield-alt me-2"></i>
            System Administrator Access
        </p>

    </div>


    <div class="form-section">

        <h2>Welcome Back!</h2>

        <p class="form-description">
            Sign in to access the LabNexa administration dashboard.
        </p>

        <?php if ($errorMessage !== ''): ?>

            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?= htmlspecialchars($errorMessage) ?>
            </div>

        <?php endif; ?>


        <form method="POST" action="">

            <div class="mb-4">

                <label class="form-label">Username</label>

                <div class="input-group">

                    <span class="input-group-text">
                        <i class="fas fa-user"></i>
                    </span>

                    <input
                        type="text"
                        name="username"
                        class="form-control"
                        placeholder="Enter admin username"
                        value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                        required
                        autocomplete="username"
                    >

                </div>

            </div>


            <div class="mb-4">

                <label class="form-label">Password</label>

                <div class="input-group">

                    <span class="input-group-text">
                        <i class="fas fa-lock"></i>
                    </span>

                    <input
                        type="password"
                        name="password"
                        id="password"
                        class="form-control"
                        placeholder="Enter your password"
                        required
                        autocomplete="current-password"
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        id="togglePassword"
                        aria-label="Show password"
                    >
                        <i class="fas fa-eye"></i>
                    </button>

                </div>

            </div>


            <button type="submit" class="login-button">
                <i class="fas fa-sign-in-alt me-2"></i>
                Sign In
            </button>

        </form>


        <div class="login-footer">
            © <?= date('Y') ?> LabNexa. All Rights Reserved.
        </div>

    </div>

</div>


<script>
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');

    togglePassword.addEventListener('click', function () {

        const isPassword = passwordInput.type === 'password';

        passwordInput.type = isPassword ? 'text' : 'password';

        this.innerHTML = isPassword
            ? '<i class="fas fa-eye-slash"></i>'
            : '<i class="fas fa-eye"></i>';

    });
</script>

</body>
</html>
