<?php
include_once '../../function.php';


$db = dbConn();

// Retrieve POST data
$id = $_POST['id'];


// Prepare the SQL statement
$sql = "DELETE FROM reservation WHERE id=?";
$stmt = $db->prepare($sql);

// Bind parameters and execute the statement
$stmt->bind_param('i', $id);
$result = $stmt->execute();

// Check if the insertion was successful
if ($result) {
    echo json_encode(['status' => 'success', 'message' => 'Booking delete successfully.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Failed to delete booking.']);
}

// Close the statement and connection
$stmt->close();
$db->close();
