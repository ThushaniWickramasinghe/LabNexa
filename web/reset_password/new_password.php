
<?php
date_default_timezone_set('Asia/Colombo');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../function.php';

$db = dbConn();

$message = '';
$success = false;
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['new_password_csrf'])) {
    $_SESSION['new_password_csrf'] = bin2hex(random_bytes(32));
}

$validTokenFormat = preg_match('/^[a-f0-9]{64}$/', $token) === 1;

if (!$validTokenFormat) {
    $message = 'This password reset link is invalid or has expired.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $validTokenFormat) {

    $csrf = $_POST['csrf_token'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (
        !hash_equals($_SESSION['new_password_csrf'], $csrf)
    ) {
        $message = 'Your request could not be processed. Please try again.';

    } elseif (strlen($password) < 8) {
        $message = 'Your password must contain at least 8 characters.';

    } elseif ($password !== $confirmPassword) {
        $message = 'The passwords do not match.';

    } else {

        $tokenHash = hash('sha256', $token);

        try {

            $db->begin_transaction();

            // Lock the reset token while processing it.
            $stmt = $db->prepare(
                "SELECT PasswordResetId, UserId
                 FROM password_resets
                 WHERE TokenHash = ?
                   AND ExpiresAt > NOW()
                   AND UsedAt IS NULL
                 LIMIT 1
                 FOR UPDATE"
            );

            $stmt->bind_param("s", $tokenHash);
            $stmt->execute();

            $result = $stmt->get_result();

            if (!$result || $result->num_rows !== 1) {

                $db->rollback();

                $message = 'This password reset link is invalid or has expired.';

            } else {

                $reset = $result->fetch_assoc();

                $resetId = (int)$reset['PasswordResetId'];
                $userId = (int)$reset['UserId'];

                // Hash the new password.
                $passwordHash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Update the user's password.
                $updateUser = $db->prepare(
                    "UPDATE users
                     SET Password = ?
                     WHERE UserId = ? AND Status = 1"
                );

                $updateUser->bind_param(
                    "si",
                    $passwordHash,
                    $userId
                );

                $updateUser->execute();

                if ($updateUser->affected_rows !== 1) {

                    $db->rollback();

                    $message = 'Your password could not be updated. Please request a new reset link.';

                } else {

                    // Mark the token as used.
                    $used = $db->prepare(
                        "UPDATE password_resets
                         SET UsedAt = NOW()
                         WHERE PasswordResetId = ?"
                    );

                    $used->bind_param("i", $resetId);
                    $used->execute();

                    // Invalidate any other outstanding reset links.
                    $invalidate = $db->prepare(
                        "UPDATE password_resets
                         SET UsedAt = NOW()
                         WHERE UserId = ?
                           AND UsedAt IS NULL"
                    );

                    $invalidate->bind_param("i", $userId);
                    $invalidate->execute();

                    $db->commit();

                    $success = true;
                    $message = 'Your password has been changed successfully.';

                    // Prevent reuse of the submitted form.
                    unset($_SESSION['new_password_csrf']);
                }
            }

        } catch (Throwable $error) {

            $db->rollback();

            error_log(
                "LabNexa password update error: "
                . $error->getMessage()
            );

            $message = 'Something went wrong. Please request a new password reset link.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reset Password - LabNexa</title>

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

        .password-hint {
            color: #7188a4;
            font-size: 12px;
            margin-top: 6px;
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
        <i class="bi bi-shield-lock"></i>
    </div>

    <?php if ($success): ?>

        <h2>Password Updated!</h2>

        <p class="description">
            Your LabNexa password has been successfully changed.
            You can now log in using your new password.
        </p>

        <div class="alert alert-success text-center small">
            <i class="bi bi-check-circle me-1"></i>
            <?= e($message); ?>
        </div>

        <a href="../login.php" class="btn btn-reset text-decoration-none d-flex align-items-center justify-content-center">
            Go to Login
            <i class="bi bi-arrow-right ms-2"></i>
        </a>

    <?php elseif ($validTokenFormat): ?>

        <h2>Create New Password</h2>

        <p class="description">
            Enter your new password below.
            Your new password must contain at least 8 characters.
        </p>

        <?php if ($message !== ''): ?>
            <div class="alert alert-danger small" role="alert">
                <?= e($message); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <input type="hidden"
                   name="token"
                   value="<?= e($token); ?>">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION['new_password_csrf']); ?>">

            <div class="mb-3">

                <label for="password" class="form-label">
                    New Password
                </label>

                <input
                    type="password"
                    name="password"
                    id="password"
                    class="form-control"
                    placeholder="Enter new password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <div class="password-hint">
                    Minimum 8 characters.
                </div>

            </div>

            <div class="mb-4">

                <label for="confirm_password" class="form-label">
                    Confirm New Password
                </label>

                <input
                    type="password"
                    name="confirm_password"
                    id="confirm_password"
                    class="form-control"
                    placeholder="Confirm your new password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

            </div>

            <button type="submit" class="btn btn-reset">
                Update Password
                <i class="bi bi-arrow-right ms-2"></i>
            </button>

        </form>

    <?php else: ?>

        <h2>Invalid Reset Link</h2>

        <p class="description">
            This password reset link is invalid or has expired.
            Please request a new password reset link.
        </p>

        <a href="reset.php" class="btn btn-reset text-decoration-none d-flex align-items-center justify-content-center">
            Request New Reset Link
            <i class="bi bi-arrow-right ms-2"></i>
        </a>

    <?php endif; ?>

    <?php if (!$success): ?>
        <a href="../login.php" class="back-link">
            <i class="bi bi-arrow-left me-1"></i>
            Back to Login
        </a>
    <?php endif; ?>

</div>

</body>
</html>
