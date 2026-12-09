<?php
include_once '../../function.php';

$db = dbConn();

// Retrieve POST data
$date = $_POST['date'];
$period = $_POST['period'];
$lab = $_POST['lab']; // format: YYYY-MM-DD
$teacher_id = $_POST['teacher_id']; // format: HH:MM:SS
$grade = $_POST['grade'];
$class = $_POST['class'];
$subject_id = $_POST['subject_id'];
$status = "false";

$sql1 = "SELECT * FROM reservation WHERE date=? AND period=? AND lab=?";
$stmt1 = $db->prepare($sql1);
$stmt1->bind_param('sss', $date, $period, $lab);
$stmt1->execute();
$result1 = $stmt1->get_result();
$data1 = $result1->fetch_assoc();
if (!empty($data1)) {
    echo json_encode(['status' => 'error', 'message' => 'Lab is not available.']);
    die();
}
$sql2 = "SELECT * FROM reservation WHERE grade=? AND class=? AND date=? AND period=?";
$stmt2 = $db->prepare($sql2);
$stmt2->bind_param('isss', $grade, $class, $date, $period);
$stmt2->execute();
$result2 = $stmt2->get_result();
$data2 = $result2->fetch_assoc();
if (!empty($data2)) {
    echo json_encode(['status' => 'error', 'message' => 'Students are not available.']);
    die();
}
// Prepare the SQL statement
$sql = "INSERT INTO reservation (date, period, lab, teacher_id, grade, class, rstatus, subject_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
$stmt = $db->prepare($sql);

// Bind parameters and execute the statement
$stmt->bind_param('sisiissi', $date, $period, $lab, $teacher_id, $grade, $class, $status, $subject_id);
$result = $stmt->execute();

// Check if the insertion was successful
if ($result) {
    echo json_encode(['status' => 'success', 'message' => 'Booking added successfully.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Failed to add booking.']);
}

// Close the statement and connection
$stmt->close();
$db->close();
