<?php
include '../../function.php';

// Extract the token from the URL after the $_GET superglobal is populated
$token = $_GET['token'];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    extract($_POST);

    $db = dbConn();

    // Hash the new password
    $hashed_password = password_hash($new_password, PASSWORD_BCRYPT);

    // Verify the reset token and check if it's still valid
    $sql = "SELECT * FROM users WHERE reset_token = '$token' AND resetexpiration > NOW()";
    $result = $db->query($sql);

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $userid = $row['UserId'];

        // Update the user's password and clear the reset token and expiration time
        $update_sql = "UPDATE users SET password = '$hashed_password', reset_token = NULL, resetexpiration = NULL WHERE userid = '$userid'";
        if ($db->query($update_sql) === TRUE) {
            echo "Your password has been reset successfully.";
        } else {
            echo "Error updating record: " . $db->error;
        }
    } else {
        echo "Invalid or expired token.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
</head>
<body>
    <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] . '?token=' . $token); ?>" method="POST">
        <label for="new_password">Enter your new password:</label>
        <input type="password" id="new_password" name="new_password" required>
        <button type="submit">Reset Password</button>
    </form>
</body>
</html>