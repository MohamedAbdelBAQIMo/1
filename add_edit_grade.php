<?php
// add_edit_grade.php
session_start();
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Set timezone to ensure consistent date/time handling
date_default_timezone_set('Africa/Cairo');

redirectIfNotLoggedIn();

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$current_user_id = $_SESSION['user_id'];
$grade_id = null;
$grade_data = [
    'student_id' => '',
    'student_code' => '',
    'student_name' => '',
    'exam_name' => '',
    'grade' => '',
    'max_grade' => '',
    'grade_date' => date('Y-m-d'),
    'notes' => '',
    'student_class_id' => '',
    'teacher_id' => ''
];
$form_title = "إضافة درجة جديدة";
$error_message = '';
$operation_success = false;

// --- تحديد المعلم المستهدف لعمليات الفلترة من جدول `teachers` ---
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
if (!$is_admin && $target_teacher_profile_id === null) {
    $_SESSION['message'] = "حسابك غير مرتبط بأي مدرس. ليس لديك صلاحية لإضافة أو تعديل الدرجات.";
    $_SESSION['message_type'] = "error";
    header("Location: grades.php");
    exit();
}
// ----------------------------------------------------------------

// إذا كان هناك معرف درجة في الرابط، فهذا يعني أننا في وضع التعديل
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $grade_id = sanitizeInput($_GET['id']);
    $form_title = "تعديل الدرجة";

    $stmt = $conn->prepare("SELECT g.*, s.student_code, s.name AS student_name, s.teacher_id, s.class_id AS student_class_id FROM grades g JOIN students s ON g.student_id = s.id WHERE g.id = ?");
    $stmt->bind_param("i", $grade_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 1) {
        $fetched_grade_data = $result->fetch_assoc();
        
        if (!$is_admin && $fetched_grade_data['teacher_id'] !== $target_teacher_profile_id) {
            $_SESSION['message'] = "ليس لديك صلاحية لتعديل هذه الدرجة.";
            $_SESSION['message_type'] = "error";
            header("Location: grades.php");
            exit();
        }

        $grade_data = $fetched_grade_data;

    } else {
        $_SESSION['message'] = "الدرجة غير موجودة.";
        $_SESSION['message_type'] = "error";
        header("Location: grades.php");
        exit();
    }
    $stmt->close();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $student_code = sanitizeInput($_POST['student_code'] ?? '');
    $exam_name = sanitizeInput($_POST['exam_name'] ?? '');
    $grade = sanitizeInput($_POST['grade'] ?? '');
    $max_grade = sanitizeInput($_POST['max_grade'] ?? '');
    $grade_date = sanitizeInput($_POST['grade_date'] ?? '');
    $notes = sanitizeInput($_POST['notes'] ?? '');

    $sql_student_lookup = "SELECT s.id, s.name, s.student_code, s.class_id, s.teacher_id FROM students s WHERE s.student_code = ?";
    $params_student = [$student_code];
    $param_types_student = "s";
    
    if (!$is_admin) {
        $sql_student_lookup .= " AND s.teacher_id = ?";
        $params_student[] = $target_teacher_profile_id;
        $param_types_student .= "i";
    }
    
    $stmt_student = $conn->prepare($sql_student_lookup);
    $bind_args_student = [$param_types_student];
    foreach ($params_student as $key => &$value) {
        $bind_args_student[] = &$params_student[$key];
    }
    call_user_func_array([$stmt_student, 'bind_param'], $bind_args_student);

    $stmt_student->execute();
    $res_student = $stmt_student->get_result();
    $student_info_for_alert = null;
    $student_id = null;
    if ($res_student->num_rows > 0) {
        $student_id_row = $res_student->fetch_assoc();
        $student_id = $student_id_row['id'];
        $student_info_for_alert = $student_id_row;
        $grade_data['student_class_id'] = $student_id_row['class_id'];
    } else {
        $error_message = "كود الطالب غير موجود أو لا ينتمي لفصولك.";
    }
    $stmt_student->close();
    
    if (empty($student_code) || empty($exam_name) || !is_numeric($grade) || !is_numeric($max_grade) || empty($grade_date)) {
        $error_message = "الرجاء ملء جميع الحقول المطلوبة.";
    } elseif ($grade < 0 || $max_grade <= 0) {
        $error_message = "الدرجة والدرجة الكلية يجب أن تكونا أرقاماً موجبة، والدرجة الكلية أكبر من صفر.";
    } elseif ($grade > $max_grade) {
        $error_message = "الدرجة لا يمكن أن تكون أكبر من الدرجة الكلية.";
    } elseif ($student_id === null) {
    } else {
        $operation_success = false;
        if ($grade_id) {
            $stmt = $conn->prepare("UPDATE grades SET student_id = ?, exam_name = ?, grade = ?, max_grade = ?, grade_date = ?, notes = ? WHERE id = ?");
            $stmt->bind_param("isddssi", $student_id, $exam_name, $grade, $max_grade, $grade_date, $notes, $grade_id);
            if ($stmt->execute()) {
                $_SESSION['message'] = "تم تحديث الدرجة بنجاح.";
                $_SESSION['message_type'] = "success";
                $operation_success = true;
            } else {
                $error_message = "خطأ في تحديث الدرجة: " . $conn->error;
            }
        } else {
            $stmt = $conn->prepare("INSERT INTO grades (student_id, exam_name, grade, max_grade, grade_date, notes) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isddss", $student_id, $exam_name, $grade, $max_grade, $grade_date, $notes);
            if ($stmt->execute()) {
                $_SESSION['message'] = "تم إضافة الدرجة بنجاح.";
                $_SESSION['message_type'] = "success";
                $operation_success = true;
            } else {
                $error_message = "خطأ في إضافة الدرجة: " . $conn->error;
            }
        }
        $stmt->close();

        if ($operation_success && $student_info_for_alert) {
            $student_id_for_points_update = $student_id;
            $new_total_points_for_student = calculateStudentTotalPointsFromGrades($conn, $student_id_for_points_update);
            $stmt_update_student_points = $conn->prepare("UPDATE students SET total_points = ? WHERE id = ?");
            if ($stmt_update_student_points) {
                $stmt_update_student_points->bind_param("di", $new_total_points_for_student, $student_id_for_points_update);
                $stmt_update_student_points->execute();
                $stmt_update_student_points->close();
                logActivity($conn, 'update_student_total_points', 'Awarded ' . $new_total_points_for_student . ' points to student ID: ' . $student_id_for_points_update . ' based on grades.');
            } else {
                error_log("Error preparing student total_points update: " . $conn->error);
            }

            $low_grades_alert_config = getAlertConfiguration($conn, 'low_grades');
            if ($low_grades_alert_config) {
                $threshold = $low_grades_alert_config['threshold_value'];
                $average_grade = calculateStudentAverageGrade($conn, $student_id);

                if ($average_grade <= $threshold) {
                    $notification_message = str_replace(
                        ['{student_name}', '{student_code}', '{average_grade}'],
                        [$student_info_for_alert['name'], $student_info_for_alert['student_code'], number_format($average_grade, 2)],
                        $low_grades_alert_config['message_template']
                    );
                    $link_url = "students.php?id=" . $student_id;

                    $target_roles_str = $low_grades_alert_config['target_role'];
                    $target_roles_array = explode(',', $target_roles_str);
                    $unique_user_ids_to_notify = [];

                    if (in_array('admin', $target_roles_array)) {
                        $admin_stmt = $conn->query("SELECT id FROM users WHERE role = 'admin'");
                        if ($admin_stmt) {
                            while($admin_row = $admin_stmt->fetch_assoc()) {
                                $unique_user_ids_to_notify[] = $admin_row['id'];
                            }
                            $admin_stmt->close();
                        }
                    }

                    if (in_array('teacher', $target_roles_array) && !empty($student_info_for_alert['teacher_id'])) {
                        $teacher_user_id_for_notification = null;
                        $stmt_get_teacher_user_id_by_profile = $conn->prepare("SELECT id FROM users WHERE associated_teacher_id = ? AND role = 'teacher'");
                        if ($stmt_get_teacher_user_id_by_profile) {
                             $stmt_get_teacher_user_id_by_profile->bind_param("i", $student_info_for_alert['teacher_id']);
                             $stmt_get_teacher_user_id_by_profile->execute();
                             $res_teacher_user_id = $stmt_get_teacher_user_id_by_profile->get_result();
                             if ($row_teacher_user_id = $res_teacher_user_id->fetch_assoc()) {
                                 $teacher_user_id_for_notification = $row_teacher_user_id['id'];
                             }
                             $stmt_get_teacher_user_id_by_profile->close();
                        }
                        if ($teacher_user_id_for_notification !== null && !in_array($teacher_user_id_for_notification, $unique_user_ids_to_notify)) {
                            $unique_user_ids_to_notify[] = $teacher_user_id_for_notification;
                        }
                    }

                    $check_duplicate_sql = "SELECT id FROM user_notifications WHERE user_id = ? AND notification_type = ? AND message LIKE ? AND created_at >= NOW() - INTERVAL 1 DAY LIMIT 1";

                    foreach ($unique_user_ids_to_notify as $notify_user_id) {
                        $check_duplicate_stmt = $conn->prepare($check_duplicate_sql);
                        $search_message_part = '%' . $student_info_for_alert['name'] . '%متوسط درجاته%';
                        $notification_type_val = $low_grades_alert_config['alert_type'];
                        $check_duplicate_stmt->bind_param("iss", $notify_user_id, $notification_type_val, $search_message_part);
                        $check_duplicate_stmt->execute();
                        $duplicate_exists = $check_duplicate_stmt->get_result()->num_rows > 0;
                        $check_duplicate_stmt->close();

                        if (!$duplicate_exists) {
                            createNotification($conn, $notify_user_id, $low_grades_alert_config['alert_type'], $notification_message, $link_url);
                        }
                    }
                }
            }
        }
    }

    if (!empty($error_message)) {
        $grade_data['student_code'] = $student_code;
        $grade_data['exam_name'] = $exam_name;
        $grade_data['grade'] = $grade;
        $grade_data['max_grade'] = $max_grade;
        $grade_data['grade_date'] = $grade_date;
        $grade_data['notes'] = $notes;
        if ($student_id) {
            $stmt_get_info = $conn->prepare("SELECT name, class_id FROM students WHERE id = ?");
            $stmt_get_info->bind_param("i", $student_id);
            $stmt_get_info->execute();
            $res_get_info = $stmt_get_info->get_result();
            if ($res_get_info->num_rows > 0) {
                $info_row = $res_get_info->fetch_assoc();
                $grade_data['student_name'] = $info_row['name'];
                $grade_data['student_class_id'] = $info_row['class_id'];
            }
            $stmt_get_info->close();
        } else {
            $grade_data['student_name'] = '';
            $grade_data['student_class_id'] = '';
        }
    }

    if ($operation_success) {
        header("Location: grades.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $form_title; ?> - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* الأنماط الأساسية والمشتركة لكل الصفحات */
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6;
            display: flex;
            flex-direction: column;
            direction: rtl;
            text-align: right;
            color: #2c3e50;
            min-height: 100vh;
            line-height: 1.6;
        }
        .sidebar {
            width: 250px;
            background-color: #2c3b41;
            color: #ffffff;
            padding: 20px;
            box-shadow: 4px 0 15px rgba(0, 0, 0, 0.2);
            height: 100vh;
            position: fixed;
            top: 0;
            right: 0;
            overflow-y: auto;
            border-left: 1px solid #4a627a;
            z-index: 1000;
        }
        .sidebar h2 {
            text-align: center;
            margin-bottom: 30px;
            color: #4CAF50;
            font-size: 26px;
            font-weight: 800;
            border-bottom: 2px solid #4a627a;
            padding-bottom: 15px;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.3);
        }
        .sidebar ul {
            list-style: none;
            padding: 0;
        }
        .sidebar ul li {
            margin-bottom: 8px;
        }
        .sidebar ul li a {
            display: block;
            color: #e0e0e0;
            text-decoration: none;
            padding: 14px 20px;
            border-radius: 10px;
            transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease;
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .sidebar ul li a i {
            color: #fbc02d;
            font-size: 1.2em;
        }
        .sidebar ul li a:hover, .sidebar ul li a.active {
            background-color: #4CAF50;
            color: #ffffff;
            transform: translateX(-5px);
            box-shadow: 2px 2px 10px rgba(0, 123, 255, 0.3);
        }
        .sidebar ul li a.active i {
            color: #ffffff;
        }
        .main-content {
            margin-right: 280px;
            padding: 30px;
            flex-grow: 1;
            max-width: calc(100% - 280px);
            box-sizing: border-box;
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
        }
        .header {
            background-color: #ffffff;
            padding: 20px 30px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid #e0e6ed;
        }
        .header h1 {
            margin: 0;
            color: #2c3e50;
            font-size: 32px;
            font-weight: 800;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
        }
        .user-info {
            font-size: 18px;
            color: #555;
            font-weight: 600;
        }
        .user-info span {
            font-weight: 800;
            color: #4CAF50;
        }
        .user-info a {
            margin-right: 20px;
            color: #e74c3c;
            text-decoration: none;
            font-weight: 700;
            transition: color 0.3s ease, transform 0.2s ease;
        }
        .user-info a:hover {
            color: #c0392b;
            transform: translateY(-2px);
        }
        /* أنماط النموذج العام (add_edit_*.php) */
        .form-container {
            background-color: #ffffff;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
            max-width: 650px;
            margin: 40px auto;
            border: 1px solid #dcdfe4;
        }
        .form-container h2 {
            text-align: center;
            color: #34495e;
            margin-bottom: 35px;
            font-size: 36px;
            font-weight: 800;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.1);
            letter-spacing: 0.5px;
        }
        .form-group {
            margin-bottom: 25px;
        }
        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group input[type="date"],
        .form-group input[type="email"],
        .form-group input[type="password"],
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 16px 22px;
            border: 1px solid #aebac9;
            border-radius: 10px;
            font-size: 18px;
            box-sizing: border-box;
            background-color: #fcfdfe;
            color: #4a4a4a;
            transition: all 0.4s ease-in-out;
        }
        .form-group input[type="text"]:focus,
        .form-group input[type="number"]:focus,
        .form-group input[type="date"]:focus,
        .form-group input[type="email"]:focus,
        .form-group input[type="password"]:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            border-color: #4CAF50;
            outline: none;
            box-shadow: 0 0 0 0.35rem rgba(76, 175, 80, 0.25);
        }
        .form-group input[readonly],
        .form-group select[disabled] {
            background-color: #eceff1;
            cursor: not-allowed;
            color: #6c757d;
            border-color: #dcdfe4;
        }
        textarea {
            resize: vertical;
            min-height: 100px;
        }
        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 20px;
            margin-top: 35px;
        }
        .btn-submit {
            padding: 16px 35px;
            background: linear-gradient(to right, #4CAF50, #8BC34A);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 19px;
            cursor: pointer;
            transition: all 0.4s ease-in-out;
            font-weight: 800;
            letter-spacing: 0.5px;
            box-shadow: 0 8px 30px rgba(76, 175, 80, 0.4);
        }
        .btn-submit:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50);
            transform: translateY(-3px);
            box-shadow: 0 12px 40px rgba(76, 175, 80, 0.55);
        }
        .btn-cancel {
            padding: 16px 35px;
            background: linear-gradient(to right, #7f8c8d, #95a5a6);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 19px;
            cursor: pointer;
            transition: all 0.4s ease-in-out;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-decoration: none;
            box-shadow: 0 6px 20px rgba(127, 140, 141, 0.3);
        }
        .btn-cancel:hover {
            background: linear-gradient(to right, #95a5a6, #7f8c8d);
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(127, 140, 141, 0.45);
        }
        .error-message {
            color: #e74c3c;
            background-color: #ffebee;
            border: 1px solid #ffb2b2;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            margin-bottom: 25px;
            font-size: 1.05rem;
            font-weight: 600;
        }
        #student_name_display {
            margin-top: 8px;
            font-weight: 700;
            color: #28a745;
            font-size: 0.95rem;
        }
        .student-lookup-feedback.error {
            color: #e74c3c;
        }
        .flash-message {
            padding: 18px;
            margin-bottom: 30px;
            border-radius: 12px;
            font-weight: 700;
            text-align: center;
            font-size: 1.1rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .flash-message.success {
            background-color: #e8f5e9;
            color: #28a745;
            border: 1px solid #a8e6a8;
        }
        .flash-message.error {
            background-color: #ffebee;
            color: #e74c3c;
            border: 1px solid #ffb2b2;
        }
        .flash-message.info {
            background-color: #e3f2fd;
            color: #3498db;
            border: 1px solid #a8d9f5;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <h2><i class="fas fa-robot"></i> السكرتير الذكي</h2>
        <ul>
            <li><a href="index.php"><i class="fas fa-tachometer-alt"></i> لوحة التحكم</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> إدارة الطلاب</a></li>
            <li><a href="teachers.php"><i class="fas fa-chalkboard-teacher"></i> إدارة المعلمين</a></li>
            <li><a href="classes.php"><i class="fas fa-users-class"></i> إدارة الفصول</a></li>
            <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
            <li><a href="attendance.php"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php" class="active"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
            <li><a href="payments.php" class="active"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1><?php echo $form_title; ?></h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role']) && $_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <div class="form-container">
            <h2><?php echo $form_title; ?></h2>
            <?php
            // Display flash messages
            if (isset($_SESSION['message'])): ?>
                <div class="flash-message <?php echo $_SESSION['message_type']; ?>">
                    <?php echo $_SESSION['message']; ?>
                </div>
                <?php
                // Clear the messages after displaying them
                unset($_SESSION['message']);
                unset($_SESSION['message_type']);
            endif;
            ?>
            <?php if (!empty($error_message)): ?>
                <div class="error-message"><?php echo $error_message; ?></div>
            <?php endif; ?>
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . ($grade_id ? "?id=" . $grade_id : ''); ?>" method="post">
                <div class="form-group">
                    <label for="student_code">كود الطالب: <span style="color: red;">*</span></label>
                    <input type="text" id="student_code" name="student_code" value="<?php echo htmlspecialchars($grade_data['student_code']); ?>" required <?php echo ($grade_id ? 'readonly' : ''); ?>>
                    <div id="student_name_display" class="student-lookup-feedback">
                        <?php echo htmlspecialchars($grade_data['student_name']); ?>
                    </div>
                </div>
                <div class="form-group">
                    <label for="exam_name">اسم الامتحان/التسميعة: <span style="color: red;">*</span></label>
                    <input list="recitations_datalist" id="exam_name" name="exam_name" value="<?php echo htmlspecialchars($grade_data['exam_name']); ?>" required placeholder="اكتب اسم التسميعة أو اختر من القائمة">
                    <datalist id="recitations_datalist">
                        </datalist>
                    </div>
                <div class="form-group">
                    <label for="grade">الدرجة: <span style="color: red;">*</span></label>
                    <input type="number" step="0.01" id="grade" name="grade" value="<?php echo htmlspecialchars($grade_data['grade']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="max_grade">الدرجة الكلية: <span style="color: red;">*</span></label>
                    <input type="number" step="0.01" id="max_grade" name="max_grade" value="<?php echo htmlspecialchars($grade_data['max_grade']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="grade_date">تاريخ الامتحان: <span style="color: red;">*</span></label>
                    <input type="date" id="grade_date" name="grade_date" value="<?php echo htmlspecialchars($grade_data['grade_date']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="notes">ملاحظات:</label>
                    <textarea id="notes" name="notes"><?php echo htmlspecialchars($grade_data['notes']); ?></textarea>
                </div>
                <div class="form-actions">
                    <a href="grades.php" class="btn-cancel"><i class="fas fa-times-circle"></i> إلغاء</a>
                    <button type="submit" class="btn-submit"><i class="fas fa-save"></i> حفظ</button>
                </div>
            </form>
        </div>

<script src="js_local/jquery.min.js"></script>
    <script>
        $(document).ready(function() {
            var initialStudentClassId = <?php echo json_encode($grade_data['student_class_id']); ?>;
            var initialExamName = <?php echo json_encode($grade_data['exam_name']); ?>;

            console.log("Initial student_class_id from PHP (on page load):", initialStudentClassId);

            function fetchStudentInfoAndRecitations() {
                var studentCode = $('#student_code').val().trim();
                var studentNameDisplay = $('#student_name_display');
                var recitationsDatalist = $('#recitations_datalist');

                studentNameDisplay.text('');
                studentNameDisplay.removeClass('success error');
                recitationsDatalist.empty();

                if (studentCode.length > 0) {
                    console.log("AJAX request to get_student_name.php for student_code:", studentCode);
                    $.ajax({
                        url: 'get_student_name.php',
                        type: 'GET',
                        data: { student_code: studentCode },
                        dataType: 'json',
                        success: function(response) {
                            console.log("Response from get_student_name.php:", response);
                            if (response.status === 'success') {
                                studentNameDisplay.text(response.student_name).removeClass('error').addClass('success');
                                if (response.class_id) {
                                    console.log("Student's class_id fetched:", response.class_id);
                                    fetchRecitationsByClass(response.class_id);
                                } else {
                                    console.log("No class_id found for student or class_id is null.");
                                    recitationsDatalist.empty();
                                    recitationsDatalist.append('<option value="لا توجد تسميعات لهذا الفصل">');
                                }
                            } else {
                                studentNameDisplay.text(response.message).removeClass('success').addClass('error');
                                recitationsDatalist.empty();
                            }
                        },
                        error: function(xhr, status, error) {
                            console.error("Error connecting to get_student_name.php:", status, error);
                            studentNameDisplay.text('خطأ في الاتصال بالخادم.').removeClass('success').addClass('error');
                            recitationsDatalist.empty();
                        }
                    });
                } else {
                    studentNameDisplay.text('');
                    studentNameDisplay.removeClass('success error');
                    recitationsDatalist.empty();
                    console.log("Student code is empty, clearing displays.");
                }
            }

            function fetchRecitationsByClass(classId) {
                var recitationsDatalist = $('#recitations_datalist');
                recitationsDatalist.empty();

                console.log("AJAX request to get_recitations_by_class.php for class_id:", classId);
                $.ajax({
                    url: 'get_recitations_by_class.php',
                    type: 'GET',
                    data: { class_id: classId },
                    dataType: 'json',
                    success: function(response) {
                        console.log("Response from get_recitations_by_class.php:", response);
                        if (response.status === 'success' && response.recitations.length > 0) {
                            $.each(response.recitations, function(index, recitation) {
                                recitationsDatalist.append('<option value="' + recitation.title + '">');
                            });
                            console.log("Recitations loaded:", response.recitations.map(r => r.title));
                        } else {
                            console.log("No recitations found for this class or API returned error.");
                            recitationsDatalist.append('<option value="لا توجد تسميعات لهذا الفصل">');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error("Error connecting to get_recitations_by_class.php:", status, error);
                        recitationsDatalist.empty();
                        recitationsDatalist.append('<option value="خطأ في جلب التسميعات">');
                    }
                });
            }

            $('#student_code').on('input', fetchStudentInfoAndRecitations);

            // Handle initial load for edit mode
            if ($('#student_code').val() !== '') {
                // If in edit mode, and we have an initial class ID, fetch recitations
                // This ensures the datalist is populated even if student_code is readonly
                if (initialStudentClassId) {
                    fetchStudentInfoAndRecitations(); // This will trigger fetching recitations
                } else {
                    // If student_code is present but no initial class_id (e.g. error in PHP fetch)
                    // We still try to fetch student info to get the class_id
                    fetchStudentInfoAndRecitations();
                }
            }
        });
    </script>
</body>
</html>
