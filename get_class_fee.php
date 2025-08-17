<?php
// get_class_fee.php
session_start();
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit();
}

header('Content-Type: application/json');

$response = ['success' => false, 'monthly_fee' => '0.00'];

if (isset($_GET['class_id']) && is_numeric($_GET['class_id'])) {
    $class_id = (int)sanitizeInput($_GET['class_id']);

    $stmt = $conn->prepare("SELECT monthly_fee FROM classes WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $class_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($row = $result->fetch_assoc()) {
            $response['success'] = true;
            $response['monthly_fee'] = $row['monthly_fee'];
        }
        $stmt->close();
    }
}

echo json_encode($response);
$conn->close();
?>