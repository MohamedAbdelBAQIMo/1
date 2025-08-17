<?php
// clear_read_notifications.php
require_once 'db_config.php';
header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['status' => 'error', 'message' => 'Not logged in.']);
    exit();
}

$user_id = $_SESSION['user_id'];

$stmt = $conn->prepare("DELETE FROM user_notifications WHERE user_id = ? AND is_read = TRUE");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Read notifications cleared.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to clear read notifications: ' . $stmt->error]);
    }
    $stmt->close();
} else {
    echo json_encode(['status' => 'error', 'message' => 'Database error.']);
}
?>