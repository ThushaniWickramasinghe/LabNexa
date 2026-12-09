<?php
include_once '../../function.php';


$db = dbConn();

// Get the teacher_id from POST request
$teacher_id = $_POST['teacher_id'];

// Prepare the SQL statement
// $sql = "SELECT * FROM reservation WHERE teacher_id = ?";
$sql = "SELECT *, r.id AS reservation_id FROM reservation r RIGHT JOIN computer_labs c ON c.id=r.lab LEFT JOIN subjects s ON  r.subject_id=s.id WHERE teacher_id = ?";
$stmt = $db->prepare($sql);

// Bind parameters and execute the statement
$stmt->bind_param('i', $teacher_id);
$stmt->execute();

// Get the result
$result = $stmt->get_result();

// Fetch all rows
$bookings = [];
while ($row = $result->fetch_assoc()) {
    $bookings[] = $row;
}

// Send the bookings data as JSON response
header('Content-Type: application/json');
echo json_encode($bookings);

// Close the statement and connection
$stmt->close();
$db->close();
