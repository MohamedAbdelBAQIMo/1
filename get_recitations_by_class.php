<?php
session_start();
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$user_id = $_SESSION['user_id'];

// --- تحديد المعلم المستهدف لعمليات الفلترة من جدول `teachers` ---
$target_teacher_profile_id = null;
if (!$is_admin) {
    $effective_user_id = $is_teacher ? $user_id : (isSecretary() ? getReportsToUserId($conn, $user_id) : null);
    if ($effective_user_id !== null) {
        $stmt_profile_id = $conn->prepare("SELECT associated_teacher_id FROM users WHERE id = ?");
        if ($stmt_profile_id) {
            $stmt_profile_id->bind_param("i", $effective_user_id);
            $stmt_profile_id->execute();
            $result_profile_id = $stmt_profile_id->get_result();
            if ($row_profile = $result_profile_id->fetch_assoc()) {
                $target_teacher_profile_id = $row_profile['associated_teacher_id'];
            }
            $stmt_profile_id->close();
        }
    }
}
// ---------------------------------------------

header('Content-Type: application/json');

$class_id = isset($_GET['class_id']) ? sanitizeInput($_GET['class_id']) : '';

$recitations = [];

if (!empty($class_id)) {
    $sql = "SELECT id, title FROM recitations WHERE class_id = ?";
    $params = [$class_id];
    $param_types = "i";

    if (!$is_admin && $target_teacher_profile_id !== null) {
        $sql .= " AND teacher_id = ?";
        $params[] = $target_teacher_profile_id;
        $param_types .= "i";
    }
    $sql .= " ORDER BY title ASC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $bind_args = [$param_types];
        foreach ($params as $key => &$value) {
            $bind_args[] = &$params[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_args);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $recitations[] = $row;
        }
        $stmt->close();
        echo json_encode(['status' => 'success', 'recitations' => $recitations]);
    } else {
        error_log("Error in get_recitations_by_class.php prepare: " . $conn->error);
        echo json_encode(['status' => 'error', 'message' => 'Query preparation failed.']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Class ID is required.']);
}

$conn->close();