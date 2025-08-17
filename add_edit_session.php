<?php
// add_edit_session.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$current_user_id = $_SESSION['user_id'];
$current_user_role = $_SESSION['role'];
$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();



$session_id = isset($_GET['id']) ? sanitizeInput($_GET['id']) : null;
$edit_mode = ($session_id !== null);

$session_data = [
    'class_id' => '',
    'session_date' => date('Y-m-d'),
    'day_of_week' => '',
    'start_time' => '',
    'end_time' => '',
    'notes' => ''
];
$form_title = "إضافة جدول حصة جديد";
$error_message = '';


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
    if ($target_teacher_profile_id === null) {
        $_SESSION['message'] = "حسابك غير مرتبط بأي مدرس. لا يمكن إدارة جداول الحصص.";
        $_SESSION['message_type'] = "error";
        header("Location: sessions.php");
        exit();
    }
}


$available_classes = [];
$classes_sql = "SELECT id, class_name, class_code, teacher_id FROM classes";
$classes_params = [];
$classes_types = "";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $classes_sql .= " WHERE teacher_id = ?";
    $classes_params[] = $target_teacher_profile_id;
    $classes_types .= "i";
} elseif (!$is_admin && $target_teacher_profile_id === null) {
    $classes_sql .= " WHERE 1 = 0";
}
$classes_sql .= " ORDER BY class_name ASC";

$stmt_classes = $conn->prepare($classes_sql);
if ($stmt_classes) {
    if (!empty($classes_params)) {
        $bind_classes_params = [$classes_types];
        foreach ($classes_params as &$param) {
            $bind_classes_params[] = &$param;
        }
        call_user_func_array([$stmt_classes, 'bind_param'], $bind_classes_params);
    }
    $stmt_classes->execute();
    $classes_result = $stmt_classes->get_result();
    while ($row = $classes_result->fetch_assoc()) {
        $available_classes[] = $row;
    }
    $stmt_classes->close();
} else {
    error_log("Failed to prepare classes query: " . $conn->error);
    $error_message = "خطأ في جلب الفصول المتاحة.";
}


$days_of_week_en_to_ar = [
    'Sunday' => 'الأحد',
    'Monday' => 'الاثنين',
    'Tuesday' => 'الثلاثاء',
    'Wednesday' => 'الأربعاء',
    'Thursday' => 'الخميس',
    'Friday' => 'الجمعة',
    'Saturday' => 'السبت'
];


if ($edit_mode) {
    $form_title = "تعديل جدول الحصة";
    $fetch_sql = "SELECT s.id, s.class_id, s.session_date, s.day_of_week, s.start_time, s.end_time, s.notes, c.teacher_id 
                  FROM sessions s 
                  JOIN classes c ON s.class_id = c.id 
                  WHERE s.id = ?";
    
    $stmt_fetch = $conn->prepare($fetch_sql);
    $stmt_fetch->bind_param("i", $session_id);
    $stmt_fetch->execute();
    $result_fetch = $stmt_fetch->get_result();

    if ($result_fetch->num_rows == 1) {
        $session_data = $result_fetch->fetch_assoc();

        if (!$is_admin && $session_data['teacher_id'] !== $target_teacher_profile_id) {
            $_SESSION['message'] = "ليس لديك صلاحية لتعديل جدول الحصة هذا.";
            $_SESSION['message_type'] = "error";
            header("Location: sessions.php");
            exit();
        }

    } else {
        $_SESSION['message'] = "جدول الحصة غير موجود أو ليس لديك صلاحية لتعديله.";
        $_SESSION['message_type'] = "error";
        header("Location: sessions.php");
        exit();
    }
    $stmt_fetch->close();
}


if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $class_id = sanitizeInput($_POST['class_id']);
    $session_date = sanitizeInput($_POST['session_date']);
    $day_of_week = sanitizeInput($_POST['day_of_week']);
    $start_time = sanitizeInput($_POST['start_time']);
    $end_time = sanitizeInput($_POST['end_time']);
    $notes = sanitizeInput($_POST['notes']);

    $session_data['class_id'] = $class_id;
    $session_data['session_date'] = $session_date;
    $session_data['day_of_week'] = $day_of_week;
    $session_data['start_time'] = $start_time;
    $session_data['end_time'] = $end_time;
    $session_data['notes'] = $notes;

    if (empty($class_id) || empty($session_date) || empty($day_of_week) || empty($start_time) || empty($end_time)) {
        $error_message = "الرجاء ملء جميع الحقول المطلوبة.";
    } elseif (!array_key_exists($day_of_week, $days_of_week_en_to_ar)) {
        $error_message = "يوم الأسبوع المدخل غير صالح.";
    } elseif (strtotime($start_time) >= strtotime($end_time)) {
        $error_message = "وقت البدء يجب أن يكون قبل وقت الانتهاء.";
    } else {
        $selected_class_teacher_id = null;
        foreach ($available_classes as $class) {
            if ($class['id'] == $class_id) {
                $selected_class_teacher_id = $class['teacher_id'];
                break;
            }
        }

        if ($selected_class_teacher_id === null) {
            $error_message = "الفصل المحدد غير صالح.";
        } elseif (!$is_admin && $selected_class_teacher_id !== $target_teacher_profile_id) {
            $error_message = "ليس لديك صلاحية لإدارة جداول الحصص لهذا الفصل.";
        } else {
            $overlap_sql = "SELECT id FROM sessions WHERE class_id = ? AND session_date = ?
                            AND (
                                (start_time <= ? AND end_time > ?) OR
                                (start_time < ? AND end_time >= ?) OR
                                (start_time >= ? AND end_time <= ?)
                            )";
            if ($session_id) {
                $overlap_sql .= " AND id != ?";
            }
            
            $stmt_overlap = $conn->prepare($overlap_sql);
            if ($session_id) {
                $stmt_overlap->bind_param("isssssssi", $class_id, $session_date, $start_time, $start_time, $end_time, $end_time, $start_time, $end_time, $session_id);
            } else {
                $stmt_overlap->bind_param("isssssss", $class_id, $session_date, $start_time, $start_time, $end_time, $end_time, $start_time, $end_time);
            }
            $stmt_overlap->execute();
            $overlap_result = $stmt_overlap->get_result();

            if ($overlap_result->num_rows > 0) {
                $error_message = "يوجد تداخل في أوقات الحصص لنفس الفصل في هذا اليوم والتاريخ.";
            } else {
                try {
                    if ($edit_mode) {
                        $stmt = $conn->prepare("UPDATE sessions SET class_id = ?, session_date = ?, day_of_week = ?, start_time = ?, end_time = ?, notes = ? WHERE id = ?");
                        $stmt->bind_param("isssssi", $class_id, $session_date, $day_of_week, $start_time, $end_time, $notes, $session_id);
                        if ($stmt->execute()) {
                            $_SESSION['message'] = "تم تحديث جدول الحصة بنجاح.";
                            $_SESSION['message_type'] = "success";
                            logActivity($conn, 'edit_session', 'Edited session ID: ' . $session_id . ' for class: ' . $class_id . ' on date: ' . $session_date);
                            header("Location: sessions.php?date=" . urlencode($session_date));
                            exit();
                        } else {
                            $error_message = "خطأ في تحديث جدول الحصة: " . $conn->error;
                            logActivity($conn, 'edit_session_failed', 'Failed to edit session ID: ' . $session_id . ' - Error: ' . $conn->error);
                        }
                    } else {
                        $stmt = $conn->prepare("INSERT INTO sessions (class_id, session_date, day_of_week, start_time, end_time, notes) VALUES (?, ?, ?, ?, ?, ?)");
                        $stmt->bind_param("isssss", $class_id, $session_date, $day_of_week, $start_time, $end_time, $notes);
                        if ($stmt->execute()) {
                            $_SESSION['message'] = "تم إضافة جدول الحصة بنجاح.";
                            $_SESSION['message_type'] = "success";
                            logActivity($conn, 'add_session', 'Added new session for class: ' . $class_id . ' on date: ' . $session_date);
                            header("Location: sessions.php?date=" . urlencode($session_date));
                            exit();
                        } else {
                            $error_message = "خطأ في إضافة جدول الحصة: " . $conn->error;
                            logActivity($conn, 'add_session_failed', 'Failed to add session for class: ' . $class_id . ' - Error: ' . $conn->error);
                        }
                    }
                    $stmt->close();
                } catch (Exception $e) {
                    $error_message = "حدث خطأ غير متوقع: " . $e->getMessage();
                    error_log("Error in add_edit_session.php: " . $e->getMessage());
                }
            }
            $stmt_overlap->close();
        }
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
        .form-group select,
        .form-group input[type="time"] {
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
        .form-group select:focus,
        .form-group input[type="time"]:focus {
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
        .footer {
            text-align: center;
            padding: 20px;
            color: #6c757d;
            font-size: 14px;
            border-top: 1px solid #e9ecef;
            margin-top: auto;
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
            <li><a href="sessions.php" class="active"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
            <li><a href="attendance.php"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php" class="active"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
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
            <h1><?php echo $form_title; ?></h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role']) && $_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <div class="form-container">
            <h2><?php echo $form_title; ?></h2>
            <?php if (!empty($error_message)): ?>
                <div class="error-message"><?php echo $error_message; ?></div>
            <?php endif; ?>
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . ($session_id ? "?id=" . $session_id : ''); ?>" method="post">
                <div class="form-group">
                    <label for="class_id">الفصل/المجموعة: <span style="color: red;">*</span></label>
                    <select id="class_id" name="class_id" required <?php echo empty($available_classes) ? 'disabled' : ''; ?>>
                        <option value="">-- اختر فصلاً --</option>
                        <?php foreach ($available_classes as $class): ?>
                            <option value="<?php echo htmlspecialchars($class['id']); ?>" <?php echo ($session_data['class_id'] == $class['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name'] . ' (' . $class['class_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (empty($available_classes)): ?>
                        <p class="text-red-500 text-sm mt-2">لا توجد فصول متاحة لإضافة حصص إليها. يرجى إضافة فصول أولاً.</p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="session_date">تاريخ الحصة: <span style="color: red;">*</span></label>
                    <input type="date" id="session_date" name="session_date" value="<?php echo htmlspecialchars($session_data['session_date']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="day_of_week">اليوم: <span style="color: red;">*</span></label>
                    <select id="day_of_week" name="day_of_week" required>
                        <option value="">-- سيتم التحديد تلقائياً --</option>
                        <?php foreach ($days_of_week_en_to_ar as $en_day => $ar_day): ?>
                            <option value="<?php echo $en_day; ?>" <?php echo ($session_data['day_of_week'] == $en_day) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($ar_day); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="start_time">وقت البدء: <span style="color: red;">*</span></label>
                    <input type="time" id="start_time" name="start_time" value="<?php echo htmlspecialchars($session_data['start_time']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="end_time">وقت الانتهاء: <span style="color: red;">*</span></label>
                    <input type="time" id="end_time" name="end_time" value="<?php echo htmlspecialchars($session_data['end_time']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="notes">ملاحظات (اختياري):</label>
                    <textarea id="notes" name="notes" rows="3"><?php echo htmlspecialchars($session_data['notes']); ?></textarea>
                </div>

                <div class="form-actions">
                    <a href="sessions.php?date=<?php echo urlencode($session_data['session_date']); ?>" class="btn-cancel"><i class="fas fa-times-circle"></i> إلغاء</a>
                    <button type="submit" class="btn-submit"><i class="fas fa-save"></i> حفظ</button>
                </div>
            </form>
        </div>

        <?php include 'footer.php'; ?>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sessionDateInput = document.getElementById('session_date');
            const dayOfWeekSelect = document.getElementById('day_of_week');

            // Mapping from JavaScript's getDay() (0 for Sunday, 1 for Monday...)
            // to your database's English day names.
            const daysMap = [
                'Sunday', 'Monday', 'Tuesday', 'Wednesday',
                'Thursday', 'Friday', 'Saturday'
            ];

            function updateDayOfWeek() {
                const selectedDate = sessionDateInput.value;
                if (selectedDate) {
                    const dateObj = new Date(selectedDate + 'T00:00:00'); // Add T00:00:00 to avoid timezone issues
                    const dayIndex = dateObj.getDay(); // 0 for Sunday, 1 for Monday...
                    const dayName = daysMap[dayIndex];
                    dayOfWeekSelect.value = dayName;
                } else {
                    dayOfWeekSelect.value = ""; // Clear if no date selected
                }
            }

            // Call on page load if a date is already set (e.g., in edit mode)
            updateDayOfWeek();

            // Add event listener for when the date input changes
            sessionDateInput.addEventListener('change', updateDayOfWeek);
        });
    </script>
</body>
</html>