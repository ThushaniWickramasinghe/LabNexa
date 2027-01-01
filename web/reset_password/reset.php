
<?php
date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Enable detailed MySQLi errors temporarily for debugging.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../mail.php';

$db = dbConn();

$message = '';
$email = '';
$debugError = '';
$debugInfo = [];

if (empty($_SESSION['reset_csrf'])) {
    $_SESSION['reset_csrf'] = bin2hex(random_bytes(32));
}

/* =====================================================
   HELPER FUNCTION
===================================================== */

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =====================================================
   HANDLE PASSWORD RESET REQUEST
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');
    $csrf = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrf) ||
        !hash_equals($_SESSION['reset_csrf'], $csrf)
    ) {
        $message = 'Your request could not be processed. Please try again.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = 'Please enter a valid email address.';

    } else {

        $message = 'If an account exists with that email address, '
                 . 'a password reset link will be sent. Please check your inbox.';

        $transactionOpen = false;
        $stmt = null;

        try {

            /* -----------------------------------------
               STEP 1: FIND REGISTERED USER
            ----------------------------------------- */

            $debugInfo[] = 'Checking registered user...';

            $stmt = $db->prepare(
                "SELECT UserId, FirstName, Email
                 FROM users
                 WHERE Email = ? AND Status = 1
                 LIMIT 1"
            );

            $stmt->bind_param("s", $email);
            $stmt->execute();

            $result = $stmt->get_result();

            if ($result && $result->num_rows === 1) {

                $user = $result->fetch_assoc();

                $userId = (int)$user['UserId'];
                $firstName = $user['FirstName'];
                $registeredEmail = $user['Email'];

                $stmt->close();
                $stmt = null;

                $debugInfo[] = 'User found. User ID: ' . $userId;

                /* -------------------------------------
                   STEP 2: GENERATE RESET TOKEN
                ------------------------------------- */

                $token = bin2hex(random_bytes(32));

                $tokenHash = hash('sha256', $token);

                $expiresAt = date(
                    'Y-m-d H:i:s',
                    time() + (30 * 60)
                );

                $debugInfo[] = 'Reset token generated.';

                /* -------------------------------------
                   STEP 3: SAVE RESET TOKEN
                ------------------------------------- */

                $db->begin_transaction();
                $transactionOpen = true;

                // Invalidate previous unused tokens.
                $invalidate = $db->prepare(
                    "UPDATE password_resets
                     SET UsedAt = NOW()
                     WHERE UserId = ?
                     AND UsedAt IS NULL"
                );

                $invalidate->bind_param("i", $userId);
                $invalidate->execute();
                $invalidate->close();

                $debugInfo[] = 'Previous reset tokens invalidated.';

                // Insert new reset token.
                $insert = $db->prepare(
                    "INSERT INTO password_resets
                     (UserId, TokenHash, ExpiresAt)
                     VALUES (?, ?, ?)"
                );

                $insert->bind_param(
                    "iss",
                    $userId,
                    $tokenHash,
                    $expiresAt
                );

                $insert->execute();

                $resetId = $db->insert_id;

                $insert->close();

                $db->commit();
                $transactionOpen = false;

                $debugInfo[] = 'New reset token saved. Reset ID: ' . $resetId;

                /* -------------------------------------
                   STEP 4: CREATE RESET LINK
                ------------------------------------- */

                $resetLink =
                    "http://localhost/labnexa/web/reset_password/new_password.php?token="
                    . urlencode($token);

                $debugInfo[] = 'Reset link generated.';

                /* -------------------------------------
                   STEP 5: CREATE EMAIL MESSAGE
                ------------------------------------- */

                $mailMessage = "
                    <div style='font-family:Arial,sans-serif;
                                max-width:600px;
                                margin:auto;
                                padding:25px;
                                color:#334155;'>

                        <h2 style='color:#12345a;'>
                            LabNexa Password Reset
                        </h2>

                        <p>Hello " . e($firstName) . ",</p>

                        <p>
                            We received a request to reset the password
                            for your LabNexa account.
                        </p>

                        <p>
                            Click the button below to create a new password.
                        </p>

                        <p style='margin:25px 0;'>
                            <a href='" . e($resetLink) . "'
                               style='display:inline-block;
                                      padding:13px 24px;
                                      background:#075aa6;
                                      color:#ffffff;
                                      text-decoration:none;
                                      border-radius:7px;
                                      font-weight:bold;'>
                                Reset My Password
                            </a>
                        </p>

                        <p>
                            This link expires in 30 minutes and can only
                            be used once.
                        </p>

                        <p>
                            If you did not request a password reset,
                            you can safely ignore this email.
                        </p>

                        <hr>

                        <p style='font-size:12px;color:#64748b;'>
                            LabNexa - Laboratory Equipment Reservation System
                        </p>

                    </div>
                ";

                /* -------------------------------------
                   STEP 6: SEND EMAIL
                ------------------------------------- */

                $debugInfo[] = 'Attempting to send reset email to: '
                             . $registeredEmail;

                ob_start();

                try {

                    $sendResult = sendEmail(
                        $registeredEmail,
                        $firstName,
                        "LabNexa Password Reset",
                        $mailMessage
                    );

                } finally {

                    $mailOutput = ob_get_clean();
                }

                // Existing mail.php prints this success message.
                $emailSent = (
                    $sendResult === true ||
                    strpos(
                        (string)$mailOutput,
                        'Email has been sent successfully'
                    ) !== false
                );

                if ($emailSent) {

                    $debugInfo[] = 'Email accepted by SMTP successfully.';

                } else {

                    $debugInfo[] = 'Email sending failed.';
                    $debugInfo[] = 'Mailer response: ' . $mailOutput;

                    // Invalidate token if email could not be sent.
                    $removeToken = $db->prepare(
                        "UPDATE password_resets
                         SET UsedAt = NOW()
                         WHERE TokenHash = ?
                         AND UsedAt IS NULL"
                    );

                    $removeToken->bind_param("s", $tokenHash);
                    $removeToken->execute();
                    $removeToken->close();

                    error_log(
                        "LabNexa reset email failed for UserId "
                        . $userId . ". Mailer output: " . $mailOutput
                    );

                    $debugError = 'Email could not be sent. '
                                . 'Check the mailer response below.';
                }

            } else {

                if ($stmt) {
                    $stmt->close();
                    $stmt = null;
                }

                $debugInfo[] = 'No active user found for this email address.';
            }

        } catch (Throwable $error) {

            if ($transactionOpen) {

                try {
                    $db->rollback();
                    $transactionOpen = false;
                } catch (Throwable $rollbackError) {
                    error_log(
                        'LabNexa rollback error: '
                        . $rollbackError->getMessage()
                    );
                }
            }

            $debugError = $error->getMessage();

            $debugInfo[] = 'PROCESS FAILED: ' . $error->getMessage();

            error_log(
                "LabNexa password reset error: "
                . $error->getMessage()
            );

            if ($stmt) {
                try {
                    $stmt->close();
                } catch (Throwable $closeError) {
                    // Ignore statement close errors.
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Forgot Password - LabNexa</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <style>

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            margin: 0;
            background: linear-gradient(135deg, #f5faff, #eaf4ff);
            font-family: "Segoe UI", Arial, sans-serif;
        }

        .reset-card {
            width: 100%;
            max-width: 460px;
            padding: 38px;
            background: #fff;
            border: 1px solid #dbe9f8;
            border-radius: 16px;
            box-shadow: 0 15px 40px rgba(31,83,135,.12);
        }

        .reset-icon {
            width: 60px;
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 18px;
            border-radius: 15px;
            background: #eaf4ff;
            color: #075aa6;
            font-size: 27px;
        }

        h2 {
            color: #123d73;
            font-weight: 800;
            text-align: center;
            font-size: 25px;
        }

        .description {
            color: #607b9e;
            text-align: center;
            font-size: 14px;
            line-height: 1.6;
            margin: 12px 0 25px;
        }

        .form-label {
            color: #24466f;
            font-size: 14px;
            font-weight: 650;
        }

        .form-control {
            min-height: 45px;
            border-color: #cbdcf0;
            box-shadow: none !important;
        }

        .form-control:focus {
            border-color: #7eb8ff;
        }

        .btn-reset {
            width: 100%;
            min-height: 45px;
            border: 0;
            border-radius: 8px;
            background: linear-gradient(100deg,#07579f,#07539a);
            color: #fff;
            font-weight: 700;
        }

        .btn-reset:hover {
            color: #fff;
            filter: brightness(.93);
        }

        .back-link {
            display: block;
            margin-top: 20px;
            text-align: center;
            color: #075aa6;
            font-size: 14px;
            font-weight: 650;
            text-decoration: none;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        .debug-box {
            margin-top: 20px;
            padding: 15px;
            background: #fff8e6;
            border: 1px solid #f0d58a;
            border-radius: 8px;
            font-size: 12px;
            overflow-wrap: anywhere;
        }

        .debug-box h6 {
            color: #805500;
            font-weight: 700;
        }

        .debug-box ul {
            padding-left: 18px;
            margin-bottom: 0;
        }

        @media(max-width:480px) {
            .reset-card {
                padding: 28px 22px;
            }
        }

    </style>

</head>

<body>

<div class="reset-card">

    <div class="reset-icon">
        <i class="bi bi-envelope-lock"></i>
    </div>

    <h2>Forgot Password?</h2>

    <p class="description">
        Enter the email address associated with your LabNexa account.
        We will send you a link to reset your password.
    </p>

    <?php if ($message !== ''): ?>

        <div class="alert alert-info small" role="alert">
            <?= e($message); ?>
        </div>

    <?php endif; ?>

    <?php if ($debugError !== ''): ?>

        <div class="alert alert-danger small" role="alert">
            <strong>Debug Error:</strong><br>
            <?= e($debugError); ?>
        </div>

    <?php endif; ?>

    <?php if (!empty($debugInfo)): ?>

        <div class="debug-box">

            <h6>
                <i class="bi bi-bug me-1"></i>
                Temporary Diagnostic Information
            </h6>

            <ul>
                <?php foreach ($debugInfo as $info): ?>
                    <li><?= e($info); ?></li>
                <?php endforeach; ?>
            </ul>

        </div>

    <?php endif; ?>

    <form method="POST" action="">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION['reset_csrf']); ?>">

        <div class="mb-4">

            <label for="email" class="form-label">
                Registered Email Address
            </label>

            <input
                type="email"
                name="email"
                id="email"
                class="form-control"
                placeholder="Enter your registered email"
                value="<?= e($email); ?>"
                maxlength="254"
                required
            >

        </div>

        <button type="submit" class="btn btn-reset">
            Send Reset Link
            <i class="bi bi-arrow-right ms-2"></i>
        </button>

    </form>

    <a href="../login.php" class="back-link">
        <i class="bi bi-arrow-left me-1"></i>
        Back to Login
    </a>

</div>

</body>
</html>
