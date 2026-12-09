<?php
include_once '../../function.php';


$db = dbConn();

// Get the booking_id from POST or GET request
$booking_id = $_GET['id']; // Or $_POST['booking_id'] if using POST

// Prepare the SQL statement
$sql = "SELECT *, r.id as r_id FROM reservation r RIGHT JOIN subjects s ON r.subject_id=s.id WHERE r.id = ?";
$stmt = $db->prepare($sql);

// Bind parameters and execute the statement
$stmt->bind_param('i', $booking_id);
$stmt->execute();

// Get the result
$result = $stmt->get_result();

// Fetch the booking data
$booking = $result->fetch_assoc();

// Send the booking data as JSON response
header('Content-Type: application/json');
echo json_encode($booking);

// Close the statement and connection
$stmt->close();
$db->close();
