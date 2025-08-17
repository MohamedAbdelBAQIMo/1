<?php
// get_unpaid_invoices.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

header('Content-Type: application/json');

$student_id = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;
$invoices = [];
$status = 'error';
$message = 'Invalid student ID.';

if ($student_id > 0) {
    try {
        $stmt = $conn->prepare("SELECT id, amount_due, due_date FROM invoices WHERE student_id = ? AND (status = 'pending' OR status = 'overdue') ORDER BY due_date ASC");
        if ($stmt) {
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $invoices[] = $row;
            }
            $stmt->close();
            $status = 'success';
            $message = 'Invoices fetched successfully.';
        } else {
            throw new Exception("Failed to prepare statement: " . $conn->error);
        }
    } catch (Exception $e) {
        error_log("Error fetching unpaid invoices: " . $e->getMessage());
        $message = "Database query failed.";
    }
}

echo json_encode([
    'status' => $status,
    'message' => $message,
    'invoices' => $invoices
]);

$conn->close();
?>