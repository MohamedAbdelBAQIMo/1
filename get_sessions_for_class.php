<?php
// get_sessions_for_class.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

header('Content-Type: application/json');

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$user_id = $_SESSION['user_id'];

// تحديد المعلم المرتبط للمستخدم الحالي لعمليات الفلترة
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

$class_id = isset($_GET['class_id']) ? intval($_GET['class_id']) : 0;
$session_date = isset($_GET['session_date']) ? sanitizeInput($_GET['session_date']) : '';

$sessions = [];

if ($class_id > 0 && !empty($session_date)) {
    $sql_check_class_owner = "SELECT teacher_id FROM classes WHERE id = ?";
    $params_check_class_owner = [$class_id];
    $types_check_class_owner = "i";

    if (!$is_admin && $target_teacher_profile_id !== null) {
        $sql_check_class_owner .= " AND teacher_id = ?";
        $params_check_class_owner[] = $target_teacher_profile_id;
        $types_check_class_owner .= "i";
    }

    $stmt_check_class_owner = $conn->prepare($sql_check_class_owner);
    if ($stmt_check_class_owner) {
        $stmt_check_class_owner->bind_param($types_check_class_owner, ...$params_check_class_owner);
        $stmt_check_class_owner->execute();
        $class_is_authorized = $stmt_check_class_owner->get_result()->num_rows > 0;
        $stmt_check_class_owner->close();
    } else {
        error_log("Error in get_sessions_for_class.php check owner prepare: " . $conn->error);
        echo json_encode(['status' => 'error', 'message' => 'Query preparation failed.']);
        exit();
    }

    if ($class_is_authorized) {
        $stmt = $conn->prepare("SELECT id, start_time, end_time FROM sessions WHERE class_id = ? AND session_date = ? ORDER BY start_time ASC");
        if ($stmt) {
            $stmt->bind_param("is", $class_id, $session_date);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $sessions[] = $row;
            }
            $stmt->close();
            echo json_encode(['status' => 'success', 'sessions' => $sessions]);
        } else {
            error_log("Error in get_sessions_for_class.php session query prepare: " . $conn->error);
            echo json_encode(['status' => 'error', 'message' => 'Failed to prepare session query.']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Not authorized to access this class.']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Class ID and date are required.']);
}

$conn->close();
?>