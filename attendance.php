<?php
// attendance.php
session_start();
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';
redirectIfNotLoggedIn();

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
    if (!$is_admin && $target_teacher_profile_id === null) {
        $_SESSION['message'] = "حسابك غير مرتبط بأي مدرس. ليس لديك صلاحية لتسجيل الحضور.";
        $_SESSION['message_type'] = "error";
        header("Location: index.php");
        exit();
    }
}
// ---------------------------------------------

$selected_class_id = isset($_GET['class_id']) ? sanitizeInput($_GET['class_id']) : '';
$selected_date = isset($_GET['attendance_date']) ? sanitizeInput($_GET['attendance_date']) : date('Y-m-d');
$selected_session_id = isset($_GET['session_id']) ? sanitizeInput($_GET['session_id']) : '';


$classes = [];
$sql_classes = "SELECT id, class_name, class_code FROM classes";
$params = [];
$param_types = "";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_classes .= " WHERE teacher_id = ?";
    $params[] = $target_teacher_profile_id;
    $param_types .= "i";
}
$sql_classes .= " ORDER BY class_name ASC";

$stmt_classes = $conn->prepare($sql_classes);

if ($stmt_classes) {
    if (!empty($params)) {
        $stmt_classes->bind_param($param_types, $params[0]);
    }
    $stmt_classes->execute();
    $classes_result_query = $stmt_classes->get_result();
    while ($row = $classes_result_query->fetch_assoc()) {
        $classes[] = $row;
    }
    $stmt_classes->close();
}


$scheduled_sessions = [];
if (!empty($selected_class_id) && !empty($selected_date)) {
    $sql_sessions = "SELECT id, start_time, end_time FROM sessions WHERE class_id = ? AND session_date = ?";
    $params_sessions = [$selected_class_id, $selected_date];
    $param_types_sessions = "is";

    $stmt = $conn->prepare($sql_sessions);
    if ($stmt) {
        $stmt->bind_param($param_types_sessions, ...$params_sessions);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $scheduled_sessions[] = $row;
        }
        $stmt->close();
    } else {
        error_log("Failed to prepare statement for scheduled sessions: " . $conn->error);
    }
}

$students_in_class = [];
if (!empty($selected_class_id) && !empty($selected_date) && !empty($selected_session_id)) {
    $sql_students = "SELECT id, student_code, name FROM students WHERE class_id = ?";
    $params_students = [$selected_class_id];
    $param_types_students = "i";

    $stmt = $conn->prepare($sql_students);
    if ($stmt) {
        $stmt->bind_param($param_types_students, ...$params_students);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $students_in_class[] = $row;
        }
        $stmt->close();
    } else {
        error_log("Failed to prepare statement for students in class: " . $conn->error);
    }
}

$attendance_records = [];
if (!empty($selected_class_id) && !empty($selected_date) && !empty($selected_session_id)) {
    $sql_attendance = "SELECT student_id, status FROM attendance WHERE session_id = ? AND attendance_date = ?";
    $params_attendance = [$selected_session_id, $selected_date];
    $param_types_attendance = "is";

    $stmt = $conn->prepare($sql_attendance);
    if ($stmt) {
        $stmt->bind_param($param_types_attendance, ...$params_attendance);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $attendance_records[$row['student_id']] = ['status' => $row['status']];
        }
        $stmt->close();
    } else {
        error_log("Failed to prepare statement for attendance records: " . $conn->error);
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_attendance'])) {
    if (!empty($selected_class_id) && !empty($selected_date) && !empty($selected_session_id)) {
        
        $stmt_check_class_owner = $conn->prepare("SELECT teacher_id FROM classes WHERE id = ?");
        $stmt_check_class_owner->bind_param("i", $selected_class_id);
        $stmt_check_class_owner->execute();
        $class_owner_id = $stmt_check_class_owner->get_result()->fetch_assoc()['teacher_id'] ?? null;
        $stmt_check_class_owner->close();
        
        if (!$is_admin && $class_owner_id !== $target_teacher_profile_id) {
            $_SESSION['message'] = "ليس لديك صلاحية لتحديث الحضور لهذا الفصل.";
            $_SESSION['message_type'] = "error";
            header("Location: attendance.php");
            exit();
        }

        $current_time = date('H:i:s');
        $success_count = 0;
        $fail_count = 0;
        $repeated_absence_alert_config = getAlertConfiguration($conn, 'repeated_absence');

        $stmt_delete = $conn->prepare("DELETE FROM attendance WHERE session_id = ? AND attendance_date = ?");
        if ($stmt_delete) {
            $stmt_delete->bind_param("is", $selected_session_id, $selected_date);
            $stmt_delete->execute();
            $stmt_delete->close();
        } else {
            error_log("Failed to prepare delete attendance statement: " . $conn->error);
        }

        $students_for_update = [];
        $stmt_students_update = $conn->prepare("SELECT id, name, student_code FROM students WHERE class_id = ?");
        if ($stmt_students_update) {
            $stmt_students_update->bind_param("i", $selected_class_id);
            $stmt_students_update->execute();
            $res_students_update = $stmt_students_update->get_result();
            while($row = $res_students_update->fetch_assoc()) {
                $students_for_update[$row['id']] = ['name' => $row['name'], 'student_code' => $row['student_code']];
            }
            $stmt_students_update->close();
        } else {
            error_log("Failed to prepare statement for students for update: " . $conn->error);
        }

        foreach ($students_for_update as $student_id_val => $student_info) {
            $status = isset($_POST['attendance_status'][$student_id_val]) ? sanitizeInput($_POST['attendance_status'][$student_id_val]) : 'absent';
            $notes = ""; // Removed notes field from the form

            $stmt_insert = $conn->prepare("INSERT INTO attendance (student_id, session_id, attendance_date, attendance_time, status) VALUES (?, ?, ?, ?, ?)");
            if ($stmt_insert) {
                $stmt_insert->bind_param("iisss", $student_id_val, $selected_session_id, $selected_date, $current_time, $status);
                if ($stmt_insert->execute()) {
                    $success_count++;
                    if ($status == 'absent' && $repeated_absence_alert_config) {
                        $threshold = $repeated_absence_alert_config['threshold_value'];
                        $time_period = $repeated_absence_alert_config['time_period']; 

                        $start_period_date = '';
                        if ($time_period == 'month') {
                            $start_period_date = date('Y-m-01', strtotime($selected_date));
                        } elseif ($time_period == 'week') {
                            $start_of_week = date('N', strtotime($selected_date)) == 7 ? 'Sunday' : 'Monday'; 
                            $start_period_date = date('Y-m-d', strtotime($start_of_week . ' this week', strtotime($selected_date)));
                        } else { 
                            $start_period_date = date('Y-m-01', strtotime($selected_date));
                        }

                        $stmt_count_absences = $conn->prepare("SELECT COUNT(id) AS absence_count FROM attendance WHERE student_id = ? AND status = 'absent' AND attendance_date BETWEEN ? AND ?");
                        if ($stmt_count_absences) {
                            $stmt_count_absences->bind_param("iss", $student_id_val, $start_period_date, $selected_date);
                            $stmt_count_absences->execute();
                            $absence_result = $stmt_count_absences->get_result();
                            $absence_data = $absence_result->fetch_assoc();
                            $current_absences = $absence_data['absence_count'];
                            $stmt_count_absences->close();

                            if ($current_absences >= $threshold) {
                                $notification_message = str_replace(
                                    ['{student_name}', '{student_code}', '{count}', '{time_period}'],
                                    [$student_info['name'], $student_info['student_code'], $current_absences, $time_period == 'month' ? 'هذا الشهر' : 'هذا الأسبوع'],
                                    $repeated_absence_alert_config['message_template']
                                );
                                $link_url = "students.php?id=" . $student_id_val; 

                                $target_roles = explode(',', $repeated_absence_alert_config['target_role']);
                                $unique_user_ids_to_notify = [];

                                if (in_array('admin', $target_roles)) {
                                    $admin_users_stmt = $conn->query("SELECT id FROM users WHERE role = 'admin'");
                                    if ($admin_users_stmt) {
                                        while($admin_row = $admin_users_stmt->fetch_assoc()) {
                                            $unique_user_ids_to_notify[] = $admin_row['id'];
                                        }
                                        $admin_users_stmt->close();
                                    }
                                }
                                
                                foreach ($unique_user_ids_to_notify as $notify_user_id) {
                                    $check_notification_stmt = $conn->prepare("SELECT id FROM user_notifications WHERE user_id = ? AND notification_type = ? AND message LIKE ? AND created_at >= ? LIMIT 1");
                                    if ($check_notification_stmt) {
                                        $search_message = '%'. $student_info['name'] . '%غياب%'; 
                                        $check_notification_stmt->bind_param("isss", $notify_user_id, $repeated_absence_alert_config['alert_type'], $search_message, $start_period_date);
                                        $check_notification_stmt->execute();
                                        $existing_notification = $check_notification_stmt->get_result()->fetch_assoc();
                                        $check_notification_stmt->close();

                                        if (!$existing_notification) {
                                            createNotification($conn, $notify_user_id, $repeated_absence_alert_config['alert_type'], $notification_message, $link_url);
                                        }
                                    } else {
                                        error_log("Failed to prepare check notification statement: " . $conn->error);
                                    }
                                }
                            }
                        } else {
                            error_log("Failed to prepare count absences statement: " . $conn->error);
                        }
                    }
                } else {
                    $fail_count++;
                    error_log("Failed to insert attendance for student " . $student_id_val . ": " . $stmt_insert->error);
                }
                $stmt_insert->close();
            } else {
                error_log("Failed to prepare insert attendance statement: " . $conn->error);
            }
        }

        if ($success_count > 0 || $fail_count > 0) {
            $_SESSION['message'] = "تم تحديث سجلات الحضور بنجاح. (تم تحديث $success_count طالب).";
            $_SESSION['message_type'] = "success";
        } else {
            $_SESSION['message'] = "لم يتم تحديث أي سجلات حضور.";
            $_SESSION['message_type'] = "info";
        }
        header("Location: attendance.php?class_id=$selected_class_id&attendance_date=$selected_date&session_id=$selected_session_id");
        exit();
    } else {
        $error_message = "الرجاء اختيار الفصل والتاريخ والحصة لتسجيل الحضور.";
    }
}

$message = '';
$message_type = '';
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
    <title>تسجيل الحضور - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* Common styles */
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6;
            margin: 0;
            display: flex;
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

        /* Attendance form styles */
        .attendance-form, .scanner-section {
            background-color: #ffffff;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
            border: 1px solid #e0e6ed;
        }
        .form-group, .filter-group {
            margin-bottom: 20px;
        }
        .form-group label, .filter-group label {
            display: block;
            font-weight: 700;
            margin-bottom: 8px;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        .form-group select, .form-group input, .filter-group select, .filter-group input[type="date"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 1rem;
        }
        .form-actions {
            margin-top: 30px;
            text-align: left;
        }
        .btn-submit {
            padding: 14px 25px;
            background: linear-gradient(to right, #3498db, #2980b9);
            color: white;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-size: 18px;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 6px 20px rgba(52, 152, 219, 0.4);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .btn-submit:hover {
            background: linear-gradient(to right, #2980b9, #3498db);
            transform: translateY(-3px);
            box-shadow: 8px 30px rgba(52, 152, 219, 0.55);
        }

        .student-list-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        .student-list-table th, .student-list-table td {
            padding: 12px 15px;
            border: 1px solid #e0e0e0;
            text-align: right;
        }
        .student-list-table th {
            background-color: #f8f9fa;
            font-weight: 700;
        }

        /* New styles for scanner section */
        .scanner-section h2 {
            font-size: 1.5rem;
            font-weight: 700;
            color: #34495e;
            margin-bottom: 1rem;
            text-align: center;
        }
        .scanner-section p {
            text-align: center;
            color: #555;
            margin-bottom: 1.5rem;
        }
        .scanner-input {
            width: 100%;
            padding: 1rem;
            text-align: center;
            font-size: 1.5rem;
            letter-spacing: 2px;
            border: 2px dashed #95a5a6;
            border-radius: 10px;
            transition: all 0.3s ease;
        }
        .scanner-input:focus {
            outline: none;
            border-color: #3498db;
            box-shadow: 0 0 0 4px rgba(52, 152, 219, 0.2);
        }
        .scanner-results {
            margin-top: 1.5rem;
            text-align: center;
            font-size: 1.1rem;
            font-weight: 600;
            display: none;
        }
        .scanner-results.success {
            color: #27ae60;
        }
        .scanner-results.error {
            color: #e74c3c;
        }
        
        /* New styles for radio buttons and absent highlighting */
        .attendance-status-radio {
            display: flex;
            gap: 15px;
            justify-content: flex-end; /* Align radio buttons to the right */
        }
        .attendance-status-radio label {
            display: flex;
            align-items: center;
            cursor: pointer;
            font-size: 1rem;
            font-weight: normal;
        }
        .attendance-status-radio input[type="radio"] {
            margin-left: 5px; /* Add space between radio button and text */
            transform: scale(1.2); /* Make radio button slightly larger */
        }
        .absent-row {
            background-color: #ffe6e6; /* Light red background for absent students */
        }
        .absent-row td {
            border-color: #ffcccc; /* Lighter red border for absent students */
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
            <li><a href="attendance.php" class="active"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
            <li><a href="payments.php"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>تسجيل الحضور</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username'] ?? ''); ?> (<?php echo htmlspecialchars($is_admin ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="flash-message <?php echo htmlspecialchars($message_type); ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="attendance-form">
            <h2>تحديد الحصة</h2>
            <form action="attendance.php" method="GET">
                <div class="filter-group">
                    <label for="class_id">اختر المجموعة:</label>
                    <select id="class_id" name="class_id" required>
                        <option value="">-- اختر مجموعة --</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo htmlspecialchars($class['id'] ?? ''); ?>" <?php echo ($selected_class_id == ($class['id'] ?? '')) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(($class['class_name'] ?? '') . ' (' . ($class['class_code'] ?? '') . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="attendance_date">تاريخ الحصة:</label>
                    <input type="date" id="attendance_date" name="attendance_date" value="<?php echo htmlspecialchars($selected_date ?? ''); ?>" required>
                </div>
                <div class="filter-group">
                    <label for="session_id">اختر الحصة:</label>
                    <select id="session_id" name="session_id" required>
                        <option value="">-- اختر حصة --</option>
                        <?php foreach ($scheduled_sessions as $session): ?>
                            <option value="<?php echo htmlspecialchars($session['id'] ?? ''); ?>" <?php echo ($selected_session_id == ($session['id'] ?? '')) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(($session['start_time'] ?? '') . ' - ' . ($session['end_time'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn-submit"><i class="fas fa-search"></i> عرض الطلاب</button>
                </div>
            </form>
        </div>

        <?php if (!empty($selected_class_id) && !empty($selected_date) && !empty($selected_session_id)): ?>
            <div class="scanner-section">
                <h2>تسجيل الحضور بالباركود</h2>
                <p>قم بمسح باركود الطالب لتسجيل حضوره تلقائياً.</p>
                <input type="text" id="barcode_input" class="scanner-input" placeholder="امسح الباركود هنا..." autofocus autocomplete="off">
                <div id="scannerResult" class="scanner-results"></div>
            </div>
        <?php endif; ?>

        <?php if (!empty($selected_class_id) && !empty($selected_date) && !empty($selected_session_id) && !empty($students_in_class)): ?>
            <div class="attendance-form">
                <h2>تسجيل الحضور اليدوي</h2>
                <form action="attendance.php?class_id=<?php echo htmlspecialchars($selected_class_id ?? ''); ?>&attendance_date=<?php echo htmlspecialchars($selected_date ?? ''); ?>&session_id=<?php echo htmlspecialchars($selected_session_id ?? ''); ?>" method="POST">
                    <input type="hidden" name="update_attendance" value="1">
                    <table class="student-list-table">
                        <thead>
                            <tr>
                                <th>اسم الطالب</th>
                                <th>كود الطالب</th>
                                <th>الحالة</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students_in_class as $student): ?>
                                <?php $record = $attendance_records[$student['id']] ?? ['status' => 'absent']; ?>
                                <tr class="<?php echo (($record['status'] ?? '') == 'absent') ? 'absent-row' : ''; ?>">
                                    <td><?php echo htmlspecialchars($student['name'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($student['student_code'] ?? ''); ?></td>
                                    <td>
                                        <div class="attendance-status-radio">
                                            <label>
                                                <input type="radio" name="attendance_status[<?php echo htmlspecialchars($student['id'] ?? ''); ?>]" value="present" <?php echo (($record['status'] ?? '') == 'present') ? 'checked' : ''; ?>>
                                                حاضر
                                            </label>
                                            <label>
                                                <input type="radio" name="attendance_status[<?php echo htmlspecialchars($student['id'] ?? ''); ?>]" value="absent" <?php echo (($record['status'] ?? '') == 'absent') ? 'checked' : ''; ?>>
                                                غائب
                                            </label>
                                            <label>
                                                <input type="radio" name="attendance_status[<?php echo htmlspecialchars($student['id'] ?? ''); ?>]" value="late" <?php echo (($record['status'] ?? '') == 'late') ? 'checked' : ''; ?>>
                                                متأخر
                                            </label>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="form-actions">
                        <button type="submit" class="btn-submit"><i class="fas fa-save"></i> حفظ الحضور</button>
                    </div>
                </form>
            </div>
        <?php elseif (!empty($selected_class_id) && !empty($selected_date) && !empty($selected_session_id)): ?>
            <div class="flash-message info">
                لا يوجد طلاب في هذه المجموعة.
            </div>
        <?php endif; ?>

        <?php include 'footer.php'; ?>
    </div>

    <script>
    $(document).ready(function() {
        // Update sessions when class is changed
        $('#class_id, #attendance_date').change(function() {
            var classId = $('#class_id').val();
            var attendanceDate = $('#attendance_date').val();
            if (classId && attendanceDate) {
                $.ajax({
                    url: 'get_scheduled_sessions.php',
                    type: 'GET',
                    data: { class_id: classId, attendance_date: attendanceDate },
                    dataType: 'json',
                    success: function(sessions) {
                        var sessionIdSelect = $('#session_id');
                        sessionIdSelect.empty().append('<option value="">-- اختر حصة --</option>');
                        sessions.forEach(function(session) {
                            var sessionTime = (session.start_time || '').substring(0, 5) + ' - ' + (session.end_time || '').substring(0, 5);
                            sessionIdSelect.append('<option value="' + session.id + '">' + sessionTime + '</option>');
                        });
                        // Select the previous session if it exists
                        var previousSessionId = "<?php echo htmlspecialchars($selected_session_id ?? ''); ?>";
                        if (previousSessionId) {
                            sessionIdSelect.val(previousSessionId);
                        }
                    },
                    error: function() {
                        $('#session_id').empty().append('<option value="">-- فشل جلب الحصص --</option>');
                    }
                });
            } else {
                $('#session_id').empty().append('<option value="">-- اختر حصة --</option>');
            }
        });

        // Barcode scanner logic
        var barcodeInput = document.getElementById('barcode_input');
        if (barcodeInput) {
            var scanBuffer = "";
            var lastKeyTime = 0;

            $(document).on('keypress', function(e) {
                var currentTime = new Date().getTime();
                if (e.key !== 'Enter' && (currentTime - lastKeyTime > 50 || e.key.length > 1)) {
                    scanBuffer = "";
                }
                scanBuffer += e.key;
                lastKeyTime = currentTime;
            });

            $('#barcode_input').on('keydown', function(e) {
                if (e.which == 13) {
                    e.preventDefault();
                    var scannedCode = $(this).val();
                    if (scannedCode.length > 0) {
                        var classId = $('#class_id').val();
                        var attendanceDate = $('#attendance_date').val();
                        var sessionId = $('#session_id').val();

                        if (!classId || !attendanceDate || !sessionId) {
                            $('#scannerResult').show().removeClass('success').addClass('error').text('الرجاء اختيار فصل وتاريخ وحصة أولاً.');
                            $(this).val('').focus();
                            return;
                        }

                        $.ajax({
                            url: 'process_attendance_scan.php',
                            type: 'POST',
                            data: {
                                student_code_scan: scannedCode,
                                class_id: classId,
                                attendance_date: attendanceDate,
                                session_id: sessionId
                            },
                            dataType: 'json',
                            success: function(response) {
                                var resultDiv = $('#scannerResult');
                                resultDiv.show();
                                if (response.success) {
                                    resultDiv.removeClass('error').addClass('success').text(response.message);
                                    // Update the radio button and remove highlight
                                    var studentRow = $('tr').has('input[name="attendance_status[' + response.student_id + ']"]');
                                    studentRow.removeClass('absent-row');
                                    $('input[name="attendance_status[' + response.student_id + ']"][value="present"]').prop('checked', true);
                                } else {
                                    resultDiv.removeClass('success').addClass('error').text(response.message);
                                }
                                $('#barcode_input').val('').focus();
                            },
                            error: function(xhr, status, error) {
                                var resultDiv = $('#scannerResult');
                                resultDiv.show().removeClass('success').addClass('error').text('حدث خطأ في الاتصال بالخادم.');
                                console.error("Error processing scan: " + error);
                                $('#barcode_input').val('').focus();
                            }
                        });
                    }
                }
            });
        }
        
        // Add change event listener to radio buttons
        $('input[type="radio"]').on('change', function() {
            var studentRow = $(this).closest('tr');
            if ($(this).val() === 'absent') {
                studentRow.addClass('absent-row');
            } else {
                studentRow.removeClass('absent-row');
            }
        });
    });
    </script>
</body>
</html>