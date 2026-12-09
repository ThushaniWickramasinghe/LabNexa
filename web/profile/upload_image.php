<?php
$uploadDir = 'profile_image/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $file = $_FILES['file'];
    $fileName = basename($file['name']);
    $targetFile = $uploadDir . $fileName;

    // Check for upload errors
    if ($file['error'] === UPLOAD_ERR_OK) {
        // Move the uploaded file to the upload directory
        if (move_uploaded_file($file['tmp_name'], $targetFile)) {
            echo json_encode(['status' => 'success', 'message' => 'File uploaded successfully.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Failed to move uploaded file.']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'File upload error.']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'No file uploaded.']);
}
