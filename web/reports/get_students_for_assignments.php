<?php
include_once '../../function.php';

$db = dbConn();

$assignment_id = $_POST['assignment_id'];

// Prepare the SQL statement
// $sql = "SELECT * FROM assignment_answers a LEFT JOIN students s ON s.StudentId =a.student_id LEFT JOIN users u ON s.UserId=u.userId  WHERE assignment_id = '$assignment_id'";
$sql = "SELECT * FROM assignment_answers a LEFT JOIN users u ON a.student_id=u.userId LEFT JOIN students s ON u.userId=s.UserId LEFT JOIN class c ON s.ClassId=c.id LEFT JOIN grades g ON g.id=s.GradeId   WHERE assignment_id = '$assignment_id'";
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
