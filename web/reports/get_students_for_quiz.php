<?php
include_once '../../function.php';

$db = dbConn();

$quiz_id = $_POST['quiz_id'];

// Prepare the SQL statement
$sql = "SELECT * FROM quiz_results q LEFT JOIN quizzes a ON q.quiz_id=a.id LEFT JOIN students s ON s.UserId=q.user_id LEFT JOIN users u ON u.UserId=q.user_id WHERE quiz_id = '$quiz_id'";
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
