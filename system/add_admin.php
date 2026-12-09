<?php
session_start();

require_once '../function.php';

$db = dbConn();

$message = '';

if (!$db) {
    die("Database connection failed.");
}

// Temporary administrator details
$adminUsername = 'superadmin';
$adminPassword = '1234567';

$firstName = 'System';
$lastName = 'Administrator';
$userType = 'admin';
$status = '1';

// Check whether an administrator already exists
$stmt = $db->prepare("
    SELECT UserId
    FROM users
    WHERE UserType = 'admin'
    LIMIT 1
");

$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {

    $message = "A system administrator already exists. Only one administrator is allowed.";

    $stmt->close();

} else {

    $stmt->close();

    // Hash password
    $hashedPassword = password_hash(
        $adminPassword,
        PASSWORD_DEFAULT
    );

    // Insert administrator into users table
    $stmt = $db->prepare("
        INSERT INTO users
        (FirstName, LastName, UserName, Password, UserType, Status)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "ssssss",
        $firstName,
        $lastName,
        $adminUsername,
        $hashedPassword,
        $userType,
        $status
    );

    if ($stmt->execute()) {

        $message = "System administrator created successfully.";

    } else {

        $message = "Unable to create administrator: " . $stmt->error;
    }

    $stmt->close();
}

$db->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LabNexa - Administrator Setup</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>

<body class="bg-light">

<div class="container mt-5">
    <div class="card shadow-sm mx-auto" style="max-width: 550px;">
        <div class="card-body p-4 text-center">

            <h4 class="mb-3">LabNexa Administrator Setup</h4>

            <p><?= htmlspecialchars($message) ?></p>

            <?php if (strpos($message, 'successfully') !== false): ?>
                <p><strong>Username:</strong> superadmin</p>
                <p><strong>Temporary password:</strong> Ashani@125</p>
                <p class="text-danger">
                    Change this password after your first login.
                </p>
            <?php endif; ?>

        </div>
    </div>
</div>

</body>
</html>