<?php
// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "labnexa";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Super admin details
$superAdminUsername = 'superadmin';
$superAdminEmail = 'superadmin@gmail.com';
$superAdminPassword = '1234567';

// Hash the password
$hashedPassword = password_hash($superAdminPassword, PASSWORD_BCRYPT);

// Insert super admin into the database
// $sql = "INSERT INTO users (username, password, email, role) VALUES ('$superAdminUsername', '$hashedPassword', '$superAdminEmail', 'super_admin')";
$sql = "INSERT INTO users(FirstName,LastName,UserName,Password,UserType,Status) VALUES ('','','$superAdminUsername','$hashedPassword','admin','1')";

if ($conn->query($sql) === TRUE) {

    $UserId = $conn->insert_id;
    $sql1 = "INSERT INTO labstaff(AppDate,DesignationId,service,UserId) VALUES ('','','','$UserId')";
    if ($conn->query($sql1) === TRUE) {
        echo "Super admin user added successfully";
        $modules = array("1", "2", "3", "4", "8", "9", "10", "11", "13", "15", "16", "17", "18", "19", "20", "21", "22","23","24");
        foreach ($modules as $module) {
            // Use prepared statements to prevent SQL injection
            $stmt = $db->prepare("INSERT INTO user_modules (UserId, ModuleId) VALUES (?, ?)");
            $stmt->bind_param("ii", $UserId, $module); // Assuming UserId and ModuleIds are integers
            $stmt->execute();
            // Check for errors
            if ($stmt->error) {
                echo "Error: " . $stmt->error;
            }
        }
    } else {
        echo "Error: " . $sql . "<br>" . $conn->error;
    }
} else {
    echo "Error: " . $sql . "<br>" . $conn->error;
}

$conn->close();
