<?php
// process_attendance_scan.php
session_start();
header('Content-Type: application/json');
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';

$response = [
    'success' => false,
    'message' => 'حدث خطأ غير معروف.',
    'student_id' => null
];

// تأكد من أن الطلب من نوع POST وأن البيانات المطلوبة موجودة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['student_code_scan'], $_POST['class_id'], $_POST['attendance_date'], $_POST['session_id'])) {
    
    $student_code = sanitizeInput($_POST['student_code_scan']);
    $class_id = (int)sanitizeInput($_POST['class_id']);
    $attendance_date = sanitizeInput($_POST['attendance_date']);
    $session_id = (int)sanitizeInput($_POST['session_id']);
    $current_time = date('H:i:s');

    // تحقق من صلاحية المستخدم
    if (!isLoggedIn()) {
        $response['message'] = 'ليس لديك صلاحية لتسجيل الحضور.';
        echo json_encode($response);
        exit;
    }

    $is_admin = isAdmin();
    $current_user_id = $_SESSION['user_id'];
    $target_teacher_profile_id = null;

    if (!$is_admin) {
        $effective_user_id = isTeacher() ? $current_user_id : (isSecretary() ? getReportsToUserId($conn, $current_user_id) : null);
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
        $stmt_class_owner = $conn->prepare("SELECT teacher_id FROM classes WHERE id = ?");
        $stmt_class_owner->bind_param("i", $class_id);
        $stmt_class_owner->execute();
        $class_owner_id = $stmt_class_owner->get_result()->fetch_assoc()['teacher_id'] ?? null;
        $stmt_class_owner->close();

        if ($class_owner_id !== $target_teacher_profile_id) {
            $response['message'] = 'ليس لديك صلاحية لتسجيل الحضور لهذا الفصل.';
            echo json_encode($response);
            exit;
        }
    }

    // 1. البحث عن الطالب باستخدام الكود
    $stmt_student = $conn->prepare("SELECT id, name FROM students WHERE student_code = ? AND class_id = ?");
    if ($stmt_student === false) {
        error_log("SQL Prepare Error (student lookup): " . $conn->error);
        $response['message'] = 'خطأ في قاعدة البيانات.';
        echo json_encode($response);
        exit;
    }
    $stmt_student->bind_param("si", $student_code, $class_id);
    $stmt_student->execute();
    $result_student = $stmt_student->get_result();
    $student = $result_student->fetch_assoc();
    $stmt_student->close();

    if (!$student) {
        $response['message'] = 'كود الطالب غير صحيح أو لا ينتمي لهذا الفصل.';
        echo json_encode($response);
        exit;
    }

    $student_id = $student['id'];
    $student_name = $student['name'];

    // 2. التحقق مما إذا كان الحضور مسجلاً بالفعل
    $stmt_check = $conn->prepare("SELECT id FROM attendance WHERE student_id = ? AND session_id = ? AND attendance_date = ?");
    if ($stmt_check === false) {
        error_log("SQL Prepare Error (attendance check): " . $conn->error);
        $response['message'] = 'خطأ في قاعدة البيانات.';
        echo json_encode($response);
        exit;
    }
    $stmt_check->bind_param("iis", $student_id, $session_id, $attendance_date);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    $stmt_check->close();

    if ($result_check->num_rows > 0) {
        $response['message'] = "تم تسجيل حضور الطالب '{$student_name}' بالفعل لهذه الحصة.";
        $response['success'] = true;
        $response['student_id'] = $student_id;
        echo json_encode($response);
        exit;
    }

    // 3. تسجيل الحضور
    $status = 'present'; // افتراضيًا، الماسح يسجل الحضور
    $notes = 'تم التسجيل عبر الباركود.';
    $stmt_insert = $conn->prepare("INSERT INTO attendance (student_id, session_id, attendance_date, attendance_time, status, notes) VALUES (?, ?, ?, ?, ?, ?)");

    if ($stmt_insert === false) {
        error_log("SQL Prepare Error (attendance insert): " . $conn->error);
        $response['message'] = 'خطأ في قاعدة البيانات.';
        echo json_encode($response);
        exit;
    }

    $stmt_insert->bind_param("iissss", $student_id, $session_id, $attendance_date, $current_time, $status, $notes);
    
    if ($stmt_insert->execute()) {
        $response['success'] = true;
        $response['message'] = "تم تسجيل حضور الطالب '{$student_name}' بنجاح.";
        $response['student_id'] = $student_id;
    } else {
        error_log("SQL Execute Error (attendance insert): " . $stmt_insert->error);
        $response['message'] = 'فشل تسجيل الحضور.';
    }
    $stmt_insert->close();

} else {
    $response['message'] = 'بيانات غير كافية أو طلب غير صالح.';
}

echo json_encode($response);

$conn->close();
?>