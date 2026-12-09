
<?php
session_start();
require_once '../function.php';

$message = [];
$username = '';
$password = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    extract($_POST);

    $username = dataClean($username);
    $password = dataClean($password);
    $message = array();

    if (empty($username)) {
        $message['username'] = "User Name should not be empty...!";
    }

    if (empty($password)) {
        $message['password'] = "Password should not be empty...!";
    }

    if (empty($message)) {

        $db = dbConn();

        $sql = "SELECT * FROM users WHERE UserName='$username' and Status=1";
        $result = $db->query($sql);

        if ($result && $result->num_rows == 1) {

            $row = $result->fetch_assoc();

            if (password_verify($password, $row['Password'])) {

                $_SESSION['USERID'] = $row['UserId'];
                $_SESSION['FIRSTNAME'] = $row['FirstName'];
                $_SESSION['USERTYPE'] = $row['UserType'];

                

                    header("Location:user_dashboard.php");
                    exit();

               } else {

                $message['password'] = "Invalid User Name or Password...!";

            }

        } else {

            $message['password'] = "Invalid User Name or Password...!";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>LabNexa - Login</title>

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <style>

        :root {
            --lab-navy: #123d73;
            --lab-blue: #075aa6;
            --lab-text: #24466f;
            --lab-muted: #607b9e;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            width: 100%;
            min-height: 100%;
            margin: 0 !important;
            padding: 0 !important;
        }

        body {
            font-family: "Segoe UI", Arial, sans-serif;
            background: linear-gradient(135deg, #f5faff, #eaf4ff);
        }

        /* Remove global styles.css spacing */
        #main,
        main#main,
        .login-page {
            margin-top: 0 !important;
            margin-bottom: 0 !important;
            padding-top: 0 !important;
            padding-bottom: 0 !important;
        }

        /* Main page */
        .login-page {
            width: 100%;
            min-height: 100vh;
            min-height: 100dvh;

            display: flex;
            align-items: center;
            justify-content: center;

            padding: 25px 16px !important;

            color: var(--lab-text);
            background: linear-gradient(135deg, #f5faff, #eaf4ff);
        }

        .login-section {
            width: 100%;
            max-width: 1100px;
            margin: 0 auto !important;
            padding: 0 !important;
        }

        /* Main login card */
        .login-card {
            display: grid;
            grid-template-columns: 1fr 1fr;

            width: 100%;
            min-height: 570px;
            height: auto;

            overflow: hidden;
            border: 1px solid #dbe9f8;
            border-radius: 18px;
            background: #fff;

            box-shadow: 0 16px 45px rgba(31, 83, 135, .14);
        }

        /* Left panel */
        .hero-panel {
            position: relative;

            display: flex;
            flex-direction: column;
            justify-content: space-between;

            padding: clamp(22px, 3vw, 42px);
            overflow: hidden;

            color: #fff;

            background:
                linear-gradient(
                    115deg,
                    rgba(8, 49, 94, .94),
                    rgba(8, 83, 145, .78) 58%,
                    rgba(10, 91, 150, .58)
                ),
                url("https://images.unsplash.com/photo-1579154204601-01588f351e67?auto=format&fit=crop&w=1400&q=85")
                center / cover;
        }

        /* Brand */
        .brand {
            position: relative;
            z-index: 1;

            display: flex;
            align-items: center;
            gap: 13px;
        }

        .brand-icon {
            display: grid;
            place-items: center;

            width: 52px;
            height: 52px;
            flex: 0 0 52px;

            border: 1px solid rgba(255,255,255,.45);
            border-radius: 14px;
            background: rgba(255,255,255,.14);

            font-size: 1.8rem;
        }

        .brand h1 {
            margin: 0;
            color: #fff;

            font-size: clamp(1.7rem, 2.5vw, 2.2rem);
            font-weight: 800;
            letter-spacing: -.04em;
        }

        .brand p {
            margin: 3px 0 0;
            color: #d8ebff;

            font-size: .85rem;
            line-height: 1.4;
        }

        /* Welcome message */
        .hero-copy {
            position: relative;
            z-index: 1;

            max-width: 450px;
            margin-top: auto;
            padding-top: 15px;
        }

        .welcome-pill {
            display: inline-block;

            margin-bottom: 13px;
            padding: 6px 12px;

            border: 1px solid rgba(255,255,255,.38);
            border-radius: 999px;
            background: rgba(255,255,255,.13);

            color: #fff;
            font-size: .8rem;
        }

        .hero-copy h2 {
            margin: 0;
            color: #fff;

            font-size: clamp(1.7rem, 3vw, 2.4rem);
            font-weight: 750;
            line-height: 1.2;
        }

        .hero-copy p {
            margin: 12px 0 0;
            color: #e1effb;

            font-size: .93rem;
            line-height: 1.6;
        }

        .hero-bottom {
            position: relative;
            z-index: 1;

            margin-top: 20px;
            color: #d8ebff;

            font-size: .82rem;
        }

        /* Right panel */
        .login-panel {
            display: flex;
            flex-direction: column;
            justify-content: center;

            padding: 35px clamp(22px, 3.5vw, 46px);

            background: linear-gradient(145deg, #fff, #fcfdff);
        }

        .login-heading-icon {
            display: grid;
            place-items: center;

            width: 43px;
            height: 43px;
            margin-bottom: 12px;

            border-radius: 12px;
            background: #eaf4ff;
            color: var(--lab-blue);

            font-size: 1.3rem;
        }

        .login-panel h2 {
            margin: 0 0 6px;
            color: var(--lab-navy);

            font-size: clamp(1.7rem, 2.7vw, 2.2rem);
            font-weight: 800;
            letter-spacing: -.04em;
        }

        .intro {
            max-width: 400px;
            margin-bottom: 17px;

            color: var(--lab-muted);
            font-size: .88rem;
            line-height: 1.5;
        }

        /* Form */
        .form-label {
            margin-bottom: 5px;
            color: #24466f;

            font-size: .87rem;
            font-weight: 650;
        }

        .login-panel .form-control {
            min-height: 43px;

            border: 1.5px solid #cbdcf0;
            border-left: 0;

            color: var(--lab-text);
            font-size: .9rem;

            box-shadow: none;
        }

        .login-panel .input-group-text {
            min-width: 43px;

            display: flex;
            justify-content: center;

            border: 1.5px solid #cbdcf0;
            border-right: 0;

            background: #fff;
            color: #536e8e;
            font-size: 1rem;
        }

        .login-panel .input-group:focus-within .input-group-text,
        .login-panel .input-group:focus-within .form-control,
        .login-panel .input-group:focus-within .password-toggle {
            border-color: #7eb8ff;
        }

        .login-panel .form-control::placeholder {
            color: #8298b2;
        }

        .password-toggle {
            min-width: 43px;

            border: 1.5px solid #cbdcf0;
            border-left: 0;

            color: #536e8e;
            background: #fff;
        }

        .password-toggle:hover {
            color: var(--lab-blue);
            background: #f5f9ff;
        }

        .login-panel form .mb-3 {
            margin-bottom: 12px !important;
        }

        /* Forgot password */
        .forgot-row {
            display: flex;
            justify-content: flex-end;

            margin: 7px 0 15px;
        }

        .forgot-link {
            color: var(--lab-blue);
            font-size: .85rem;
            font-weight: 650;
            text-decoration: none;
        }

        .forgot-link:hover {
            text-decoration: underline;
        }

        /* Login button */
        .btn-login {
            min-height: 44px;

            border: 0;
            border-radius: 9px;

            color: #fff;
            background: linear-gradient(100deg, #07579f, #07539a);

            font-size: .95rem;
            font-weight: 700;

            transition: filter .2s, transform .2s;
        }

        .btn-login:hover {
            color: #fff;
            filter: brightness(.93);
            transform: translateY(-1px);
        }

        /* Sign Up Text */
        .signup-text {
            margin: 15px 0 8px;

            color: #607b9e;
            font-size: .85rem;
            text-align: center;
        }

        /* Sign Up button */
        .btn-signup {
            min-height: 44px;

            display: flex;
            align-items: center;
            justify-content: center;

            border: 1.5px solid #075aa6;
            border-radius: 9px;

            color: #075aa6;
            background: #fff;

            font-size: .95rem;
            font-weight: 700;
            text-decoration: none;

            transition: all .2s;
        }

        .btn-signup:hover {
            color: #fff;
            background: #075aa6;
            border-color: #075aa6;
            transform: translateY(-1px);
        }

        .login-note {
            margin-top: 15px;

            color: #7188a4;
            font-size: .78rem;
            text-align: center;
        }

        .login-alert {
            padding: 9px 12px;
            margin-bottom: 12px;
            font-size: .85rem;
        }

        /* Short desktop screens */
        @media (min-width: 801px) and (max-height: 650px) {

            .login-page {
                align-items: flex-start;
            }

            .login-card {
                min-height: 550px;
                height: auto;
            }

            .hero-panel,
            .login-panel {
                padding: 22px 25px;
            }

            .hero-copy {
                padding-top: 8px;
            }

            .hero-copy p {
                margin-top: 8px;
                line-height: 1.4;
            }

            .hero-bottom {
                margin-top: 10px;
            }

            .login-heading-icon {
                width: 38px;
                height: 38px;
                margin-bottom: 8px;
            }

            .intro {
                margin-bottom: 10px;
            }

            .login-panel form .mb-3 {
                margin-bottom: 8px !important;
            }

            .forgot-row {
                margin: 5px 0 10px;
            }

            .signup-text {
                margin: 10px 0 6px;
            }

            .login-note {
                margin-top: 9px;
            }
        }

        /* Tablet and mobile */
        @media (max-width: 800px) {

            .login-page {
                min-height: 100vh;
                min-height: 100dvh;
                padding: 14px !important;
            }

            .login-card {
                grid-template-columns: 1fr;
                min-height: 0;
                height: auto;
            }

            .hero-panel {
                min-height: 230px;
                padding: 24px;
            }

            .hero-copy {
                padding-top: 25px;
            }

            .hero-copy h2 {
                font-size: 1.7rem;
            }

            .hero-copy p {
                font-size: .88rem;
            }

            .hero-bottom {
                margin-top: 18px;
            }

            .login-panel {
                padding: 28px 25px;
            }
        }

        /* Small mobile screens */
        @media (max-width: 420px) {

            .brand {
                align-items: flex-start;
            }

            .brand-icon {
                width: 44px;
                height: 44px;
                flex-basis: 44px;
                font-size: 1.5rem;
            }

            .brand p {
                max-width: 220px;
                font-size: .78rem;
            }

            .login-panel {
                padding: 25px 20px;
            }
        }

    </style>
</head>

<body>

<main id="main" class="login-page">

    <section class="login-section" aria-label="LabNexa login">

        <div class="login-card">

            <!-- Branding panel -->
            <div class="hero-panel">

                <div class="brand">

                    <div class="brand-icon">
                        <i class="bi bi-cpu"></i>
                    </div>

                    <div>
                        <h1>LabNexa</h1>
                        <p>
                            <i class="bi bi-flask me-1"></i>
                            Laboratory Equipment Reservation System
                        </p>
                    </div>

                </div>

                <div class="hero-copy">

                    <span class="welcome-pill">
                        <i class="bi bi-stars me-2"></i>
                        Welcome to LabNexa
                    </span>

                    <h2>Your journey starts with the right equipment.</h2>

                    <p>
                        Check availability, reserve shared laboratory
                        equipment, and keep your bookings organized
                        in one place.
                    </p>

                </div>

                <div class="hero-bottom">
                    <i class="bi bi-shield-check me-2"></i>
                    Secure access for registered users
                </div>

            </div>


            <!-- Login panel -->
            <div class="login-panel">

                <div class="login-heading-icon">
                    <i class="bi bi-person-lock"></i>
                </div>

                <h2>Welcome Back!</h2>

                <p class="intro">
                    Log in to reserve laboratory equipment and
                    manage your bookings.
                </p>

                <!-- Error message -->
                <?php if (isset($message['password'])): ?>

                    <div class="alert alert-danger login-alert" role="alert">
                        <?= htmlspecialchars($message['password']); ?>
                    </div>

                <?php endif; ?>


                <form action="<?= htmlspecialchars($_SERVER['PHP_SELF']); ?>"
                      method="post">

                    <!-- Username -->
                    <div class="mb-3">

                        <label for="username" class="form-label">
                            User Name
                        </label>

                        <div class="input-group">

                            <span class="input-group-text">
                                <i class="bi bi-person-fill"></i>
                            </span>

                            <input
                                type="text"
                                class="form-control <?= isset($message['username']) ? 'is-invalid' : ''; ?>"
                                name="username"
                                id="username"
                                placeholder="Enter your user name"
                                autocomplete="username"
                                value="<?= htmlspecialchars($username); ?>"
                                required
                            >

                        </div>

                        <?php if (isset($message['username'])): ?>
                            <div class="text-danger small mt-1">
                                <?= htmlspecialchars($message['username']); ?>
                            </div>
                        <?php endif; ?>

                    </div>


                    <!-- Password -->
                    <div class="mb-2">

                        <label for="password" class="form-label">
                            Password
                        </label>

                        <div class="input-group">

                            <span class="input-group-text">
                                <i class="bi bi-lock-fill"></i>
                            </span>

                            <input
                                type="password"
                                class="form-control"
                                name="password"
                                id="password"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >

                            <button
                                class="btn password-toggle"
                                type="button"
                                id="togglePassword"
                                aria-label="Show password"
                                aria-pressed="false"
                            >
                                <i class="bi bi-eye-fill" id="eyeIcon"></i>
                            </button>

                        </div>

                        <?php if (isset($message['password']) && ($username === '' || empty($password))): ?>
                            <div class="text-danger small mt-1">
                                <?= htmlspecialchars($message['password']); ?>
                            </div>
                        <?php endif; ?>

                    </div>


                    <!-- Forgot password -->
                    <div class="forgot-row">

                        <a href="reset_password/reset.php" class="forgot-link">
                            Forgot Password?
                        </a>

                    </div>


                    <!-- Login Button -->
                    <button type="submit" class="btn btn-login w-100">
                        Login
                        <i class="bi bi-arrow-right ms-2"></i>
                    </button>

                    <!-- Sign Up Text -->
                    <p class="signup-text">
                        Don't have an account?
                    </p>

                    <!-- Sign Up Button -->
                    <a href="register_user.php" class="btn btn-signup w-100">
                        Sign Up
                        <i class="bi bi-person-plus ms-2"></i>
                    </a>

                </form>


                <div class="login-note">
                    <i class="bi bi-info-circle me-1"></i>
                    Please use your registered LabNexa account.
                </div>

            </div>

        </div>

    </section>

</main>


<!-- Show / Hide Password -->
<script>
    document.addEventListener('DOMContentLoaded', function () {

        const passwordInput = document.getElementById('password');
        const toggleButton = document.getElementById('togglePassword');
        const eyeIcon = document.getElementById('eyeIcon');

        if (passwordInput && toggleButton && eyeIcon) {

            toggleButton.addEventListener('click', function () {

                const showPassword = passwordInput.type === 'password';

                passwordInput.type = showPassword ? 'text' : 'password';

                eyeIcon.className = showPassword
                    ? 'bi bi-eye-slash-fill'
                    : 'bi bi-eye-fill';

                toggleButton.setAttribute(
                    'aria-label',
                    showPassword ? 'Hide password' : 'Show password'
                );

                toggleButton.setAttribute(
                    'aria-pressed',
                    String(showPassword)
                );

            });

        }

    });
</script>

</body>
</html>
