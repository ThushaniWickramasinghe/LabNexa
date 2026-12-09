
<?php
require_once '../function.php';

$db = dbConn();

$username = 'superadmin';
$password = '1234567';

$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = $db->prepare("
    SELECT UserId
    FROM users
    WHERE UserName = ?
    AND UserType = 'admin'
    LIMIT 1
");

$stmt->bind_param("s", $username);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows !== 1) {
    die("Admin account not found. Check the username and UserType.");
}

$stmt->close();

$update = $db->prepare("
    UPDATE users
    SET Password = ?, Status = '1'
    WHERE UserName = ?
    AND UserType = 'admin'
");

$update->bind_param("ss", $hash, $username);

if ($update->execute()) {

    // Verify the newly stored password
    $check = $db->prepare("
        SELECT Password
        FROM users
        WHERE UserName = ?
        AND UserType = 'admin'
        LIMIT 1
    ");

    $check->bind_param("s", $username);
    $check->execute();

    $saved = $check->get_result()->fetch_assoc();

    if ($saved && password_verify($password, $saved['Password'])) {
        echo "SUCCESS: Admin password has been reset and verified.";
        echo "<br>Username: superadmin";
        echo "<br>Password: 1234567";
    } else {
        echo "ERROR: Password verification failed after updating.";
    }

    $check->close();

} else {
    echo "Database update failed: " . htmlspecialchars($update->error);
}

$update->close();
$db->close();
?>
