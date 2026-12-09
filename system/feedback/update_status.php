<?php
include_once '../../function.php';


$db = dbConn();
$id = $_POST['id'];
$is_approved = $_POST['is_approved'];

// Prepare the SQL update statement
$sql = "UPDATE feedbacks SET is_approved=? WHERE feedback_id=?";
$stmt = $db->prepare($sql);

// Bind parameters and execute the statement
$stmt->bind_param('ii', $is_approved, $id);
$result = $stmt->execute();

// Check if the update was successful
if ($result) {
    echo json_encode(['status' => 'success', 'message' => 'Update successfully.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Failed to update']);
}

// Close the statement and connection
$stmt->close();
$db->close();
