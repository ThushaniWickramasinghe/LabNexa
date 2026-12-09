<?php
include_once '../../function.php';

$db = dbConn();

$reservation_id = $_POST['reservation_id'];

// Prepare the SQL statement
$sql = "SELECT *, a.status AS attencance_status FROM attendance a LEFT JOIN students s ON s.StudentId =a.student_id LEFT JOIN users u ON s.userId=u.userId  WHERE reservation_id = '$reservation_id'";
$stmt = $db->prepare($sql);

$stmt->execute();

// Get the result
$result = $stmt->get_result();
// Fetch all rows
$students = [];
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}

// Send the students data as JSON response
header('Content-Type: application/json');
echo json_encode($students);

// Close the statement and connection
$stmt->close();
$db->close();
