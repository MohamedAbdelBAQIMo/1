<?php
session_start();
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';

// Check for user authentication
if (!isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
    exit();
}

$current_user_id = $_SESSION['user_id'];
$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();

// Get the student code from the AJAX request
$student_code = isset($_POST['student_code']) ? sanitizeInput($_POST['student_code']) : '';

if (empty($student_code)) {
    echo json_encode(['success' => false, 'message' => 'Student code cannot be empty.']);
    exit();
}

// Determine the associated teacher's profile ID for permission check
$target_teacher_profile_id = null;
if (!$is_admin) {
    $effective_user_id = $is_teacher ? $current_user_id : (isSecretary() ? getReportsToUserId($conn, $current_user_id) : null);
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

// Prepare the SQL query to find the student dynamically
$sql = "SELECT name FROM students WHERE student_code = ?";
$params = [$student_code];
$param_types = "s";

if (!$is_admin) {
    // Restrict the search to students associated with the current user's teacher profile
    if ($target_teacher_profile_id === null) {
        echo json_encode(['success' => false, 'message' => 'Account not linked to a teacher profile.']);
        exit();
    }
    $sql .= " AND teacher_id = ?";
    $params[] = $target_teacher_profile_id;
    $param_types .= "i";
}

$stmt = $conn->prepare($sql);
if ($stmt === false) {
    echo json_encode(['success' => false, 'message' => 'Database query error.']);
    error_log("SQL Prepare Error (lookup_student): " . $conn->error);
    exit();
}

// Use call_user_func_array to handle dynamic binding of parameters
$bind_args = [$param_types];
foreach ($params as $key => &$value) {
    $bind_args[] = &$params[$key];
}
call_user_func_array([$stmt, 'bind_param'], $bind_args);

$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $student = $result->fetch_assoc();
    echo json_encode(['success' => true, 'student_name' => $student['name']]);
} else {
    echo json_encode(['success' => false, 'message' => 'لم يتم العثور على الطالب.']);
}

$stmt->close();
$conn->close();
?>