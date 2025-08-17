<?php
// mark_notification_as_read.php
require_once 'db_config.php';
header('Content-Type: application/json');

if (!isLoggedIn()) {
    echo json_encode(['status' => 'error', 'message' => 'Not logged in.']);
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['notification_id'])) {
    $notification_id = sanitizeInput($_POST['notification_id']);
    $user_id = $_SESSION['user_id'];

    $stmt = $conn->prepare("UPDATE user_notifications SET is_read = TRUE WHERE id = ? AND user_id = ?");
    if ($stmt) {
        $stmt->bind_param("ii", $notification_id, $user_id);
        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'Notification marked as read.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Failed to mark notification as read.']);
        }
        $stmt->close();
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error.']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request.']);
}
?>