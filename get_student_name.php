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

$student_code = isset($_GET['student_code']) ? sanitizeInput($_GET['student_code']) : '';

// **تم تعديل المتغير هنا ليشمل student_id**
$response = ['status' => 'error', 'message' => 'لم يتم العثور على الطالب.', 'student_name' => '', 'student_id' => null];

if (!empty($student_code)) {
    // **تم تعديل الاستعلام ليشمل s.id**
    $sql = "SELECT s.id, s.name, s.class_id, t.name AS teacher_name 
            FROM students s 
            LEFT JOIN teachers t ON s.teacher_id = t.id";

    $params = [$student_code];
    $param_types = "s";

    if (!$is_admin && $target_teacher_profile_id !== null) {
        $sql .= " WHERE s.student_code = ? AND s.teacher_id = ?";
        $params[] = $target_teacher_profile_id;
        $param_types .= "i";
    } else {
        $sql .= " WHERE s.student_code = ?";
    }
    $sql .= " LIMIT 1";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $bind_args = [$param_types];
        foreach ($params as $key => &$value) {
            $bind_args[] = &$params[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_args);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $student_data = $result->fetch_assoc();
            $response['status'] = 'success';
            $response['message'] = 'تم العثور على الطالب.';
            $response['student_name'] = $student_data['name'];
            $response['student_id'] = $student_data['id']; // **إضافة student_id للرد**
        }
        $stmt->close();
    } else {
        $response['message'] = 'خطأ في تحضير الاستعلام.';
        error_log("Error in get_student_name.php prepare: " . $conn->error);
    }
}

echo json_encode($response);
$conn->close();
?>