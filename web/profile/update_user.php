<?php
include_once '../../function.php';


$db = dbConn();

// Retrieve POST data (or GET data if needed)
$userId = $_POST['id'];
$profile_image = $_POST['profile_image'];

// Prepare the SQL update statement
$sql = "UPDATE users SET profile_image=? WHERE UserId=?";
$stmt = $db->prepare($sql);

// Bind parameters and execute the statement
$stmt->bind_param('si', $profile_image, $userId);
$result = $stmt->execute();

// Check if the update was successful
if ($result) {
    echo json_encode(['status' => 'success', 'message' => 'Booking updated successfully.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Failed to update booking.']);
}

// Close the statement and connection
$stmt->close();
$db->close();
