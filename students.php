<?php
// students.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$current_user_id = $_SESSION['user_id'];
$current_user_role = $_SESSION['role'];
$message = '';
$message_type = '';

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();

// Get the associated teacher's profile ID (from teachers table) for the current user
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

// Determine user capabilities based on the new database structure
$can_view_all_students = $is_admin || ($target_teacher_profile_id !== null);
$can_add_student = $is_admin || ($target_teacher_profile_id !== null);
$can_edit_delete = $is_admin || $is_teacher;

$max_students_allowed_for_secretary = -1;
$current_students_count_for_secretary = 0;
if (isSecretary() && $target_teacher_profile_id !== null) {
    $plan_id_for_teacher = null;
    $user_id_for_teacher_profile = null;
    $stmt_get_user_id_from_teacher = $conn->prepare("SELECT id FROM users WHERE associated_teacher_id = ? AND role = 'teacher' LIMIT 1");
    if ($stmt_get_user_id_from_teacher) {
        $stmt_get_user_id_from_teacher->bind_param("i", $target_teacher_profile_id);
        $stmt_get_user_id_from_teacher->execute();
        $result_get_user_id_from_teacher = $stmt_get_user_id_from_teacher->get_result();
        if ($row_user_id = $result_get_user_id_from_teacher->fetch_assoc()) {
            $user_id_for_teacher_profile = $row_user_id['id'];
        }
        $stmt_get_user_id_from_teacher->close();
    }
    if ($user_id_for_teacher_profile !== null) {
        $stmt_teacher_plan = $conn->prepare("SELECT sp.max_students_for_secretary FROM center_subscriptions cs JOIN subscription_plans sp ON cs.plan_id = sp.id WHERE cs.center_id = ? AND cs.status = 'active' ORDER BY cs.end_date DESC LIMIT 1");
        if ($stmt_teacher_plan) {
            $stmt_teacher_plan->bind_param("i", $user_id_for_teacher_profile);
            $stmt_teacher_plan->execute();
            $result_plan_limit = $stmt_teacher_plan->get_result();
            if ($row_limit = $result_plan_limit->fetch_assoc()) {
                $max_students_allowed_for_secretary = $row_limit['max_students_for_secretary'];
            }
            $stmt_teacher_plan->close();
        }
    }
    $stmt_count = $conn->prepare("SELECT COUNT(*) AS total_students FROM students WHERE teacher_id = ?");
    $stmt_count->bind_param("i", $target_teacher_profile_id);
    $stmt_count->execute();
    $result_count = $stmt_count->get_result();
    $row_count = $result_count->fetch_assoc();
    $current_students_count_for_secretary = $row_count['total_students'];
    $stmt_count->close();
    if ($max_students_allowed_for_secretary != -1 && $current_students_count_for_secretary >= $max_students_allowed_for_secretary) {
        $_SESSION['message'] = "لقد وصل عدد الطلاب الذين يمكن إضافتهم للمدرس التابع له إلى الحد الأقصى ({$max_students_allowed_for_secretary}).";
        $_SESSION['message_type'] = "info";
        $can_add_student = false;
    }
}

$search_by_code_error = '';
if (isset($_POST['search_student_code_form']) && !empty($_POST['search_student_code_form'])) {
    $search_code = sanitizeInput($_POST['search_student_code_form']);
    try {
        $stmt_search = $conn->prepare("SELECT id FROM students WHERE student_code = ?");
        $stmt_search->bind_param("s", $search_code);
        $stmt_search->execute();
        $result_search = $stmt_search->get_result();
        $found_student = $result_search->fetch_assoc();
        $stmt_search->close();
        if ($found_student) {
            header("Location: student_profile.php?id=" . $found_student['id']);
            exit();
        } else {
            $search_by_code_error = "لم يتم العثور على طالب بهذا الكود.";
        }
    } catch (Exception $e) {
        error_log("Error searching student by code: " . $e->getMessage());
        $search_by_code_error = "حدث خطأ أثناء البحث عن الطالب.";
    }
}

$classes_for_filter = [];
$sql_classes_filter = "SELECT id, class_name FROM classes";
$params_classes_filter = [];
$param_types_classes_filter = "";
if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_classes_filter .= " WHERE teacher_id = ?";
    $params_classes_filter[] = $target_teacher_profile_id;
    $param_types_classes_filter .= "i";
}
$sql_classes_filter .= " ORDER BY class_name ASC";
$stmt_classes_filter = $conn->prepare($sql_classes_filter);
if ($stmt_classes_filter) {
    if (!empty($params_classes_filter)) {
        $stmt_classes_filter->bind_param($param_types_classes_filter, ...$params_classes_filter);
    }
    $stmt_classes_filter->execute();
    $classes_result_query = $stmt_classes_filter->get_result();
    if ($classes_result_query) {
        while ($row = $classes_result_query->fetch_assoc()) {
            $classes_for_filter[] = $row;
        }
    }
    $stmt_classes_filter->close();
}

if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    if (!$is_admin) {
        $_SESSION['message'] = "ليس لديك صلاحية لحذف الطلاب.";
        $_SESSION['message_type'] = "error";
        header("Location: students.php");
        exit();
    }
    $student_id = sanitizeInput($_GET['id']);
    $student_name = '';
    $stmt_get_name = $conn->prepare("SELECT name FROM students WHERE id = ?");
    $stmt_get_name->bind_param("i", $student_id);
    $stmt_get_name->execute();
    $result_name = $stmt_get_name->get_result();
    if ($result_name->num_rows > 0) {
        $student_data = $result_name->fetch_assoc();
        $student_name = $student_data['name'];
    }
    $stmt_get_name->close();
    $stmt = $conn->prepare("DELETE FROM students WHERE id = ?");
    $stmt->bind_param("i", $student_id);
    if ($stmt->execute()) {
        $_SESSION['message'] = "تم حذف الطالب بنجاح.";
        $_SESSION['message_type'] = "success";
        logActivity($conn, 'delete_student', 'Deleted student: ' . $student_name . ' (ID: ' . $student_id . ')');
    } else {
        $_SESSION['message'] = "خطأ في حذف الطالب: " . $conn->error;
        $_SESSION['message_type'] = "error";
        logActivity($conn, 'delete_student_failed', 'Failed to delete student ID: ' . $student_id . ' - Error: ' . $conn->error);
    }
    $stmt->close();
    header("Location: students.php");
    exit();
}

// ⬇️ *** الاستعلام المصحح والمحسن *** ⬇️
$sql = "SELECT
            s.id, s.name, s.student_code, s.phone, s.parent_phone_number, s.address,
            c.class_name, t.name AS teacher_name,
            COALESCE((SELECT SUM(amount_due) FROM invoices WHERE student_id = s.id), 0) AS total_fees_due,
            COALESCE((SELECT SUM(amount) FROM payments WHERE student_id = s.id), 0) AS total_paid_amount,
            (SELECT COUNT(id) FROM invoices WHERE student_id = s.id AND status = 'pending') AS pending_invoices_count
        FROM students s
        LEFT JOIN classes c ON s.class_id = c.id
        LEFT JOIN teachers t ON s.teacher_id = t.id";

$where_clauses = [];
$params = [];
$param_types = "";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $where_clauses[] = "s.teacher_id = ?";
    $params[] = $target_teacher_profile_id;
    $param_types .= "i";
} elseif (!$is_admin && $target_teacher_profile_id === null) {
    // This will effectively show no students for non-admins not linked to a teacher
    $where_clauses[] = "1 = 0"; 
}

if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search_term = "%" . sanitizeInput($_GET['search']) . "%";
    $where_clauses[] = "(s.name LIKE ? OR s.student_code LIKE ? OR s.phone LIKE ?)";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $param_types .= "sss";
}

if (isset($_GET['class_filter']) && $_GET['class_filter'] !== '' && $_GET['class_filter'] !== 'all') {
    $class_filter_id = sanitizeInput($_GET['class_filter']);
    $where_clauses[] = "s.class_id = ?";
    $params[] = $class_filter_id;
    $param_types .= "i";
}

if (!empty($where_clauses)) {
    $sql .= " WHERE " . implode(" AND ", $where_clauses);
}

$sql .= " GROUP BY s.id ORDER BY s.student_code ASC";

$students = [];
// Removed the check for "WHERE 0" as the logic now correctly handles showing no results
$stmt = $conn->prepare($sql);
if ($stmt === false) {
    error_log("SQL Prepare Error: " . $conn->error . " | Query: " . $sql);
    $message = "خطأ داخلي في النظام أثناء جلب البيانات. يرجى مراجعة المسؤول.";
    $message_type = "error";
} else {
    if (!empty($params)) {
        $stmt->bind_param($param_types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $students[] = $row;
        }
    }
    $stmt->close();
}


if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة الطلاب - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* Your CSS styles remain unchanged */
        body { font-family: 'Cairo', sans-serif; background-color: #eef2f6; margin: 0; display: flex; direction: rtl; text-align: right; color: #2c3e50; min-height: 100vh; line-height: 1.6; }
        .sidebar { width: 250px; background-color: #2c3b41; color: #ffffff; padding: 20px; box-shadow: 4px 0 15px rgba(0, 0, 0, 0.2); height: 100vh; position: fixed; top: 0; right: 0; overflow-y: auto; border-left: 1px solid #4a627a; z-index: 1000; }
        .sidebar h2 { text-align: center; margin-bottom: 30px; color: #4CAF50; font-size: 26px; font-weight: 800; border-bottom: 2px solid #4a627a; padding-bottom: 15px; text-shadow: 1px 1px 2px rgba(0,0,0,0.05); }
        .sidebar ul { list-style: none; padding: 0; }
        .sidebar ul li { margin-bottom: 8px; }
        .sidebar ul li a { display: block; color: #e0e0e0; text-decoration: none; padding: 14px 20px; border-radius: 10px; transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease; font-size: 1.1rem; font-weight: 600; display: flex; align-items: center; gap: 12px; }
        .sidebar ul li a i { color: #fbc02d; font-size: 1.2em; }
        .sidebar ul li a:hover, .sidebar ul li a.active { background-color: #4CAF50; color: #ffffff; transform: translateX(-5px); box-shadow: 2px 2px 10px rgba(0, 123, 255, 0.3); }
        .sidebar ul li a.active i { color: #ffffff; }
        .main-content { margin-right: 280px; padding: 30px; flex-grow: 1; max-width: calc(100% - 280px); box-sizing: border-box; overflow-x: hidden; display: flex; flex-direction: column; }
        .header { background-color: #ffffff; padding: 20px 30px; border-radius: 15px; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08); margin-bottom: 40px; display: flex; justify-content: space-between; align-items: center; border: 1px solid #e0e6ed; }
        .header h1 { margin: 0; color: #2c3e50; font-size: 32px; font-weight: 800; text-shadow: 1px 1px 2px rgba(0,0,0,0.05); }
        .user-info { font-size: 18px; color: #555; font-weight: 600; }
        .user-info span { font-weight: 800; color: #4CAF50; }
        .user-info a { margin-right: 20px; color: #e74c3c; text-decoration: none; font-weight: 700; transition: color 0.3s ease, transform 0.2s ease; }
        .user-info a:hover { color: #c0392b; transform: translateY(-2px); }
        .controls { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; background-color: #ffffff; padding: 25px; border-radius: 15px; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08); border: 1px solid #dcdfe4; transition: all 0.3s ease; flex-wrap: wrap; gap: 20px; }
        .controls:hover { box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12); }
        .search-box { display: flex; gap: 15px; flex-grow: 1; max-width: 500px; }
        .search-box input[type="text"] { padding: 12px 18px; border: 1px solid #aebac9; border-radius: 10px; font-size: 17px; flex-grow: 1; box-sizing: border-box; background-color: #fcfdfe; color: #4a4a4a; transition: all 0.3s ease; }
        .search-box input[type="text"]:focus { border-color: #4CAF50; box-shadow: 0 0 0 0.25rem rgba(76, 175, 80, 0.25); outline: none; }
        .search-box button { padding: 12px 25px; background: linear-gradient(to right, #3498db, #2980b9); color: white; border: none; border-radius: 10px; cursor: pointer; font-size: 17px; font-weight: 700; transition: all 0.3s ease; box-shadow: 0 4px 15px rgba(52, 152, 219, 0.3); }
        .search-box button:hover { background: linear-gradient(to right, #2980b9, #3498db); transform: translateY(-2px); box-shadow: 0 6px 20px rgba(52, 152, 219, 0.4); }
        .add-button { padding: 12px 25px; background: linear-gradient(to right, #4CAF50, #8BC34A); color: white; border: none; border-radius: 10px; text-decoration: none; font-size: 17px; font-weight: 700; transition: all 0.3s ease; box-shadow: 0 4px 15px rgba(76, 175, 80, 0.3); display: flex; align-items: center; gap: 8px; }
        .add-button:hover { background: linear-gradient(to right, #8BC34A, #4CAF50); transform: translateY(-2px); box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4); }
        .add-button i { font-size: 1.1em; }
        .table-container { background-color: #ffffff; padding: 25px; border-radius: 15px; box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12); overflow-x: auto; border: 1px solid #dcdfe4; margin-bottom: 40px; transition: all 0.3s ease; }
        .table-container:hover { box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15); }
        table { width: 100%; border-collapse: separate; border-spacing: 0; margin-top: 15px; border-radius: 10px; overflow: hidden; }
        table th, table td { padding: 18px; border-bottom: 1px solid #e0e6ed; text-align: right; font-size: 16px; color: #4a4a4a; }
        table th { background-color: #eef2f6; font-weight: 700; color: #2c3e50; font-size: 1.1rem; border-top: 1px solid #e0e6ed; }
        table tr:first-child th:first-child { border-top-right-radius: 10px; }
        table tr:first-child th:last-child { border-top-left-radius: 10px; }
        table tr:last-child td:first-child { border-bottom-right-radius: 10px; }
        table tr:last-child td:last-child { border-bottom-left-radius: 10px; }
        table tr:nth-child(even) { background-color: #fbfdff; }
        table tr:hover { background-color: #eaf6ff; }
        .action-buttons a { margin-left: 10px; padding: 8px 14px; border-radius: 8px; text-decoration: none; font-size: 15px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; transition: all 0.3s ease; }
        .action-buttons a i { font-size: 1em; }
        .action-buttons .edit-btn { background-color: #f39c12; color: white; box-shadow: 0 2px 8px rgba(243, 156, 18, 0.3); }
        .action-buttons .edit-btn:hover { background-color: #e67e22; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(243, 156, 18, 0.4); }
        .action-buttons .delete-btn { background-color: #e74c3c; color: white; box-shadow: 0 2px 8px rgba(231, 76, 60, 0.3); }
        .action-buttons .delete-btn:hover { background-color: #c0392b; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(231, 76, 60, 0.4); }
        .no-data { text-align: center; padding: 40px; font-size: 20px; color: #a0a0a0; background-color: #ffffff; border-radius: 15px; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08); border: 1px solid #dcdfe4; }
        .flash-message { padding: 18px; margin-bottom: 30px; border-radius: 12px; font-weight: 700; text-align: center; font-size: 1.1rem; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .flash-message.success { background-color: #e8f5e9; color: #28a745; border: 1px solid #a8e6a8; }
        .flash-message.error { background-color: #ffebee; color: #e74c3c; border: 1px solid #ffb2b2; }
        .flash-message.info { background-color: #e3f2fd; color: #3498db; border: 1px solid #a8d9f5; }
        .status-paid { color: #28a745; font-weight: bold; }
        .status-unpaid { color: #e67e22; font-weight: bold; }
        .footer { text-align: center; padding: 20px; color: #6c757d; font-size: 14px; border-top: 1px solid #e9ecef; margin-top: auto; }
        .search-by-code-box { background-color: #ffffff; padding: 25px; border-radius: 15px; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08); border: 1px solid #dcdfe4; transition: all 0.3s ease; }
        .search-by-code-box:hover { box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12); }
        .search-by-code-box h2 { font-size: 22px; font-weight: 700; color: #2c3e50; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .search-by-code-box input[type="text"] { padding: 12px 18px; border: 1px solid #aebac9; border-radius: 10px; font-size: 17px; flex-grow: 1; box-sizing: border-box; background-color: #fcfdfe; color: #4a4a4a; transition: all 0.3s ease; }
        .search-by-code-box input[type="text"]:focus { border-color: #3498db; box-shadow: 0 0 0 0.25rem rgba(52, 152, 219, 0.25); outline: none; }
        .search-by-code-box button { padding: 12px 25px; background: linear-gradient(to right, #3498db, #2980b9); color: white; border: none; border-radius: 10px; cursor: pointer; font-size: 17px; font-weight: 700; transition: all 0.3s ease; box-shadow: 0 4px 15px rgba(52, 152, 219, 0.3); }
        .search-by-code-box button:hover { background: linear-gradient(to right, #2980b9, #3498db); transform: translateY(-2px); box-shadow: 0 6px 20px rgba(52, 152, 219, 0.4); }
    </style>
</head>
<body>
<div class="sidebar">
    <h2><i class="fas fa-robot"></i> السكرتير الذكي</h2>
    <ul>
        <li><a href="index.php"><i class="fas fa-tachometer-alt"></i> لوحة التحكم</a></li>
        <li><a href="students.php" class="active"><i class="fas fa-user-graduate"></i> إدارة الطلاب</a></li>
        <li><a href="teachers.php"><i class="fas fa-chalkboard-teacher"></i> إدارة المعلمين</a></li>
        <li><a href="classes.php"><i class="fas fa-users-class"></i> إدارة الفصول</a></li>
        <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
        <li><a href="attendance.php"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
        <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
        <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
        <li><a href="payments.php"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
        <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
        <li><a href="add_warning.php"><i class="fas fa-exclamation-triangle"></i> إضافة ملاحظة/إنذار</a></li>
        <?php if (isAdmin()): ?>
            <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
        <?php endif; ?>
        <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
    </ul>
</div>

<div class="main-content">
    <div class="header">
        <h1>إدارة الطلاب</h1>
        <div class="user-info">
            <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role_name']) ? $_SESSION['role_name'] : ($_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي')); ?>)</span>
            <a href="logout.php">تسجيل الخروج</a>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="flash-message <?php echo $message_type; ?>">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <div class="controls">
        <?php if ($can_add_student): ?>
            <a href="add_edit_student.php" class="add-button"><i class="fas fa-plus-circle"></i> إضافة طالب جديد</a>
            <?php if (isSecretary() && $max_students_allowed_for_secretary != -1): ?>
                <p style="font-size: 0.95rem; color: #555;">الحد الأقصى للطلاب المسموح بهم: <strong><?php echo $max_students_allowed_for_secretary; ?></strong>، عدد الطلاب الحاليين: <strong><?php echo $current_students_count_for_secretary; ?></strong></p>
            <?php endif; ?>
        <?php endif; ?>
        <a href="transfer_student.php" class="add-button"><i class="fas fa-exchange-alt"></i> تحويل طالب</a>
        <a href="print_student_cards.php" class="add-button"><i class="fas fa-print"></i> طباعة أكواد الطلاب</a>
    </div>

    <div class="search-by-code-box" style="margin-bottom: 20px;">
        <h2><i class="fas fa-magnifying-glass"></i> البحث عن طالب بالكود</h2>
        <form action="students.php" method="POST" class="flex items-center gap-4">
            <input type="text" name="search_student_code_form" placeholder="أدخل كود الطالب" required class="flex-grow p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-6 rounded-lg transition duration-200">
                <i class="fas fa-search"></i> بحث
            </button>
        </form>
        <?php if ($search_by_code_error): ?>
            <p class="text-red-500 text-sm mt-2"><?php echo htmlspecialchars($search_by_code_error); ?></p>
        <?php endif; ?>
    </div>

    <?php if ($can_view_all_students): ?>
        <div class="controls">
            <form action="students.php" method="GET" class="w-full flex flex-wrap items-center justify-between gap-4">
                <div class="search-box">
                    <input type="text" name="search" placeholder="ابحث بالاسم، الكود، أو الهاتف" value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                    <button type="submit"><i class="fas fa-search"></i> بحث</button>
                </div>
                <div class="filter-box flex items-center gap-4">
                    <label for="class_filter" class="font-semibold text-gray-700">تصفية حسب الفصل:</label>
                    <select id="class_filter" name="class_filter" onchange="this.form.submit()" class="p-3 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500">
                        <option value="all">كل الفصول</option>
                        <?php foreach ($classes_for_filter as $class): ?>
                            <option value="<?php echo htmlspecialchars($class['id']); ?>" <?php echo (isset($_GET['class_filter']) && $_GET['class_filter'] == $class['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>

        <div class="table-container">
            <?php if (!empty($students)): ?>
                <table>
                    <thead>
                    <tr>
                        <th>الكود</th>
                        <th>الاسم</th>
                        <th>الهاتف</th>
                        <th>هاتف ولي الأمر</th>
                        <th>العنوان</th>
                        <th>الفصل</th>
                        <th>المدرس</th>
                        <th>المصاريف الكلية</th>
                        <th>المبلغ المدفوع</th>
                        <th>حالة الدفع</th>
                        <?php if ($can_edit_delete): ?>
                            <th>الإجراءات</th>
                        <?php endif; ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($students as $student): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($student['student_code']); ?></td>
                            <td>
                                <a href="student_profile.php?id=<?php echo htmlspecialchars($student['id']); ?>"
                                   class="text-blue-600 hover:text-blue-800 hover:underline font-semibold">
                                    <?php echo htmlspecialchars($student['name']); ?>
                                </a>
                            </td>
                            <td><?php echo htmlspecialchars($student['phone']); ?></td>
                            <td><?php echo htmlspecialchars($student['parent_phone_number']); ?></td>
                            <td><?php echo htmlspecialchars($student['address']); ?></td>
                            <td><?php echo htmlspecialchars($student['class_name'] ? $student['class_name'] : 'غير محدد'); ?></td>
                            <td><?php echo htmlspecialchars($student['teacher_name'] ? $student['teacher_name'] : 'غير محدد'); ?></td>
                            <td><?php echo number_format($student['total_fees_due'], 2); ?></td>
                            <td><?php echo number_format($student['total_paid_amount'], 2); ?></td>
                            <td>
                                <?php
                                if ($student['pending_invoices_count'] == 0) {
                                    echo '<span class="status-paid"><i class="fas fa-check-circle"></i> تم الدفع</span>';
                                } else {
                                    echo '<span class="status-unpaid"><i class="fas fa-exclamation-triangle"></i> مطلوب دفع</span>';
                                }
                                ?>
                            </td>
                            <?php if ($can_edit_delete): ?>
                                <td class="action-buttons">
                                    <a href="add_edit_student.php?id=<?php echo $student['id']; ?>" class="edit-btn"><i class="fas fa-edit"></i> تعديل</a>
                                    <a href="students.php?action=delete&id=<?php echo $student['id']; ?>" class="delete-btn" onclick="return confirm('هل أنت متأكد أنك تريد حذف هذا الطالب؟');"><i class="fas fa-trash-alt"></i> حذف</a>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="no-data">لا توجد بيانات طلاب لعرضها.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="flash-message info">
            ليس لديك الصلاحية لعرض قائمة الطلاب.
        </div>
    <?php endif; ?>

    <?php include 'footer.php'; ?>
</div>
</body>
</html>