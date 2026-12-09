<?php
include_once '../../function.php';


$db = dbConn();

// Retrieve POST data (or GET data if needed)
$booking_id = $_POST['id'];
$date = $_POST['date'];
$period = $_POST['period'];
$lab = $_POST['lab'];
$teacher_id = $_POST['teacher_id'];
$grade = $_POST['grade'];
$class = $_POST['class'];
$subject_id = $_POST['subject_id'];


$sql1 = "SELECT * FROM reservation WHERE (date=? AND period=? AND lab=?) AND id!=?";
$stmt1 = $db->prepare($sql1);
$stmt1->bind_param('sssi', $date, $period, $lab, $booking_id);
$stmt1->execute();
$result1 = $stmt1->get_result();
$data1 = $result1->fetch_assoc();
if (!empty($data1)) {
    echo json_encode(['status' => 'error', 'message' => 'Lab is not available.']);
    die();
}
$sql2 = "SELECT * FROM reservation WHERE grade=? AND class=? AND date=? AND period=? AND id!=?";
$stmt2 = $db->prepare($sql2);
$stmt2->bind_param('isssi', $grade, $class, $date, $period, $booking_id);
$stmt2->execute();
$result2 = $stmt2->get_result();
$data2 = $result2->fetch_assoc();
if (!empty($data2)) {
    echo json_encode(['status' => 'error', 'message' => 'Students are not available.']);
    die();
}

// Prepare the SQL update statement
$sql = "UPDATE reservation SET date=?, period=?, lab=?, teacher_id=?, grade=?, class=?, subject_id=? WHERE id=?";
$stmt = $db->prepare($sql);

// Bind parameters and execute the statement
$stmt->bind_param('ssisisii', $date, $period, $lab, $teacher_id, $grade, $class, $subject_id,  $booking_id);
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
