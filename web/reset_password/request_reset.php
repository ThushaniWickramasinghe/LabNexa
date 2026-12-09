<!-- request_reset.php -->
<?php
include '../../function.php';
date_default_timezone_set('Asia/Colombo');
include '../../mail.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    extract($_POST);

    // Generate a unique reset token and set expiration time to 1 hour from now
    $reset_token = bin2hex(random_bytes(16));
    $expiration_time = date("Y-m-d H:i:s", strtotime("+1 hour"));

    $db = dbConn();

    // Update the user's reset token and expiration time in the database
    $sql = "UPDATE users u 
            INNER JOIN students s ON u.UserId = s.UserId 
            SET u.reset_token = '$reset_token', u.resetexpiration = '$expiration_time'
            WHERE s.email = '$email'";
    $db->query($sql);

    // Retrieve the user's first name for personalized email content
    $sql = "SELECT u.*,s.* FROM users u 
            INNER JOIN students s ON u.UserId = s.UserId 
            WHERE s.email = '$email'";
    $result = $db->query($sql);

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $firstname = $row['FirstName'];

        // Compose the reset password email
        $msg = "<h1>RESET Password</h1>";
        $msg .= "<p>Now you can reset your password</p>";
        $msg .= "<a href='http://localhost/clms/web/reset_password/reset_password.php?token=$reset_token'>Click here to reset your account</a>";

        // Send the reset password email
        sendEmail($email, $firstname, "Reset password", $msg);

        echo "A reset link has been sent to your email.";
    } else {
        echo "No account found with that email address.";
    }
}
?>
