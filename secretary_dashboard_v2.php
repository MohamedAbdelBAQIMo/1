<?php
// secretary_dashboard_v2.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$is_admin = isAdmin();
$is_secretary = isSecretary();
$is_teacher = isTeacher();

if (!$is_secretary && !$is_admin) {
    $_SESSION['message'] = "ليس لديك صلاحية للوصول إلى هذه الصفحة.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

$message = '';
$message_type = '';
$student_info = null;
$attendance_status_today = 'لم يتم التسجيل';
$homework_status = [];
$attendance_history = [];

// قيمة ابتدائية للمتغيرات لمنع التحذيرات
$student_code = '';
$last_class_id = '';
$last_session_date = '';
$last_session_id = '';

// Check if there is a message from a previous redirect
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

// تحديد المعلم المستهدف لعمليات الفلترة
$target_teacher_profile_id = null;
if (!$is_admin) {
    $effective_user_id = $is_teacher ? $_SESSION['user_id'] : ($is_secretary ? getReportsToUserId($conn, $_SESSION['user_id']) : null);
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

// جلب الفصول للمدرس الحالي أو جميع الفصول للمدير
$classes_list = [];
$sql_classes = "SELECT id, class_name, class_code FROM classes";
$params_classes = [];
$types_classes = "";
if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_classes .= " WHERE teacher_id = ?";
    $params_classes[] = $target_teacher_profile_id;
    $types_classes .= "i";
} elseif (!$is_admin && $target_teacher_profile_id === null) {
    // لا يوجد فصول لعرضها إذا كان السكرتير غير مرتبط بمدرس
}
$sql_classes .= " ORDER BY class_name ASC";
$stmt_classes = $conn->prepare($sql_classes);
if ($stmt_classes) {
    if (!empty($params_classes)) {
        $stmt_classes->bind_param($types_classes, ...$params_classes);
    }
    $stmt_classes->execute();
    $result_classes = $stmt_classes->get_result();
    while ($row = $result_classes->fetch_assoc()) {
        $classes_list[] = $row;
    }
    $stmt_classes->close();
} else {
    error_log("Error fetching classes for secretary dashboard: " . $conn->error);
}

// معالجة البحث عن الطالب
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'search_student') {
    $student_code = sanitizeInput($_POST['student_code'] ?? '');
    $class_id = sanitizeInput($_POST['class_id'] ?? '');
    $session_date = sanitizeInput($_POST['session_date'] ?? '');
    $session_id = sanitizeInput($_POST['session_id'] ?? '');
    
    // حفظ بيانات البحث الأخيرة لاستخدامها في إعادة تحميل الصفحة
    $_SESSION['last_search'] = [
        'student_code' => $student_code,
        'class_id' => $class_id,
        'session_date' => $session_date,
        'session_id' => $session_id
    ];

    if (empty($student_code) || empty($class_id) || empty($session_date) || empty($session_id)) {
        $message = "الرجاء إدخال كود الطالب واختيار الفصل والتاريخ والحصة.";
        $message_type = "error";
    } else {
        $sql = "SELECT s.id, s.name, s.student_code, s.is_fees_paid, s.teacher_id, s.total_fees - s.paid_fees AS remaining_fees,
                       t.name AS teacher_name, c.class_name, s.parent_phone_number
                FROM students s
                LEFT JOIN teachers t ON s.teacher_id = t.id
                LEFT JOIN classes c ON s.class_id = c.id
                WHERE s.student_code = ? AND s.class_id = ?";
        $params = [$student_code, $class_id];
        $types = "si";

        if (!$is_admin && $target_teacher_profile_id !== null) {
            $sql .= " AND s.teacher_id = ?";
            $params[] = $target_teacher_profile_id;
            $types .= "i";
        }
        $sql .= " LIMIT 1";

        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $student_info = $result->fetch_assoc();
            } else {
                $message = "لم يتم العثور على طالب بهذا الكود في الفصل المحدد.";
                $message_type = "error";
            }
            $stmt->close();

            if ($student_info) {
                // جلب حالة الحضور الحالية للطالب في الحصة المحددة
                $stmt_attendance = $conn->prepare("SELECT status FROM attendance WHERE student_id = ? AND session_id = ? LIMIT 1");
                $stmt_attendance->bind_param("ii", $student_info['id'], $session_id);
                $stmt_attendance->execute();
                $result_attendance = $stmt_attendance->get_result();
                $attendance_status_today = $result_attendance->fetch_assoc()['status'] ?? 'لم يتم التسجيل';
                $stmt_attendance->close();

                // جلب حالة الواجبات للطالب (مع فلترة بتاريخ التسليم)
                $stmt_homework = $conn->prepare("
                    SELECT ha.id, ha.subject, ha.assignment_date, ha.due_date, shs.status AS submission_status, shs.notes, shs.points_awarded
                    FROM homework_assignments ha
                    LEFT JOIN student_homework_submissions shs ON ha.id = shs.homework_id AND shs.student_id = ?
                    WHERE ha.teacher_id = ? AND ha.due_date = ?
                    ORDER BY ha.assignment_date DESC
                ");
                $stmt_homework->bind_param("iis", $student_info['id'], $student_info['teacher_id'], $session_date);
                $stmt_homework->execute();
                $result_homework = $stmt_homework->get_result();
                while ($row = $result_homework->fetch_assoc()) {
                    $homework_status[] = $row;
                }
                $stmt_homework->close();
                
                // Fetch last 5 attendance records
                $stmt_attendance_history = $conn->prepare("
                    SELECT a.status, a.attendance_date, c.class_name
                    FROM attendance a
                    JOIN sessions s ON a.session_id = s.id
                    JOIN classes c ON s.class_id = c.id
                    WHERE a.student_id = ?
                    ORDER BY a.attendance_date DESC LIMIT 5
                ");
                $stmt_attendance_history->bind_param("i", $student_info['id']);
                $stmt_attendance_history->execute();
                $result_attendance_history = $stmt_attendance_history->get_result();
                while ($row = $result_attendance_history->fetch_assoc()) {
                    $attendance_history[] = $row;
                }
                $stmt_attendance_history->close();
            }
        }
    }
}


// معالجة تحديث الحضور أو الواجب
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && ($_POST['action'] === 'update_attendance' || $_POST['action'] === 'update_homework')) {
    $student_id = sanitizeInput($_POST['student_id']);
    $session_id = sanitizeInput($_POST['session_id']);
    $session_date = sanitizeInput($_POST['session_date']);
    $student_code = sanitizeInput($_POST['student_code_hidden']);
    $class_id = sanitizeInput($_POST['class_id']);
    
    $sql = "SELECT id, teacher_id, parent_phone_number, name FROM students WHERE id = ?";
    $params = [$student_id];
    $types = "i";
    if (!$is_admin && $target_teacher_profile_id !== null) {
        $sql .= " AND teacher_id = ?";
        $params[] = $target_teacher_profile_id;
        $types .= "i";
    }
    $stmt = $conn->prepare($sql);
    $student_info_for_update = null;
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $student_info_for_update = $result->fetch_assoc();
        $student_is_authorized = $result->num_rows > 0;
        $stmt->close();
    } else {
        $student_is_authorized = false;
    }
    
    if (!$student_is_authorized) {
        $message = "ليس لديك صلاحية لتحديث بيانات هذا الطالب.";
        $message_type = "error";
    } else {
        if ($_POST['action'] === 'update_attendance') {
            $status = sanitizeInput($_POST['attendance_status']);
            $response = markAttendanceStatus($conn, $student_id, $session_date, $status, $session_id);
            $message = $response['message'];
            $message_type = $response['status'];
            if ($status === 'absent' && !empty($student_info_for_update['parent_phone_number'])) {
                $telegram_message = "عزيزي ولي الأمر، تم تسجيل غياب الطالب " . $student_info_for_update['name'] . " في حصة اليوم " . $session_date . ".";
                sendTelegramMessage('2029948817', $telegram_message);
            }
        } elseif ($_POST['action'] === 'update_homework') {
            $status = sanitizeInput($_POST['homework_status'] ?? '');
            $homework_id = sanitizeInput($_POST['homework_id']);
            $notes = sanitizeInput($_POST['notes'] ?? '');
            
            $points_awarded = 0;
            switch ($status) {
                case 'submitted':
                    $points_awarded = 10;
                    break;
                case 'graded':
                    $points_awarded = 5;
                    break;
                case 'unsolved':
                    $points_awarded = -10;
                    break;
                default:
                    $points_awarded = 0;
                    break;
            }
            
            $response = markHomeworkStatus($conn, $student_code, $homework_id, $status, $notes, (int)$points_awarded);
            $message = $response['message'];
            $message_type = $response['status'];
        }
    }
    
    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $message_type;
    $_SESSION['last_search'] = [
        'student_code' => $student_code,
        'class_id' => $class_id,
        'session_date' => $session_date,
        'session_id' => $session_id
    ];
    header("Location: secretary_dashboard_v2.php");
    exit();
}

if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

$student_code_prefill = '';
$last_class_id = '';
$last_session_date = '';
$last_session_id = '';

if (isset($_SESSION['last_search'])) {
    $student_code_prefill = $_SESSION['last_search']['student_code'];
    $last_class_id = $_SESSION['last_search']['class_id'];
    $last_session_date = $_SESSION['last_search']['session_date'];
    $last_session_id = $_SESSION['last_search']['session_id'];
    unset($_SESSION['last_search']);
    
    $sql = "SELECT s.id, s.name, s.student_code, s.is_fees_paid, s.teacher_id, s.total_fees - s.paid_fees AS remaining_fees,
                   t.name AS teacher_name, c.class_name, s.parent_phone_number
            FROM students s
            LEFT JOIN teachers t ON s.teacher_id = t.id
            LEFT JOIN classes c ON s.class_id = c.id
            WHERE s.student_code = ? AND s.class_id = ?";
    $params = [$student_code_prefill, $last_class_id];
    $types = "si";

    if (!$is_admin && $target_teacher_profile_id !== null) {
        $sql .= " AND s.teacher_id = ?";
        $params[] = $target_teacher_profile_id;
        $types .= "i";
    }
    $sql .= " LIMIT 1";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $student_info = $result->fetch_assoc();
        } else {
            $message = "لم يتم العثور على طالب بهذا الكود في الفصل المحدد.";
            $message_type = "error";
        }
        $stmt->close();

        if ($student_info) {
            $stmt_attendance = $conn->prepare("SELECT status FROM attendance WHERE student_id = ? AND session_id = ? LIMIT 1");
            $stmt_attendance->bind_param("ii", $student_info['id'], $last_session_id);
            $stmt_attendance->execute();
            $result_attendance = $stmt_attendance->get_result();
            $attendance_status_today = $result_attendance->fetch_assoc()['status'] ?? 'لم يتم التسجيل';
            $stmt_attendance->close();

            // جلب حالة الواجبات للطالب (مع فلترة بتاريخ التسليم)
            $stmt_homework = $conn->prepare("
                SELECT ha.id, ha.subject, ha.assignment_date, ha.due_date, shs.status AS submission_status, shs.notes, shs.points_awarded
                FROM homework_assignments ha
                LEFT JOIN student_homework_submissions shs ON ha.id = shs.homework_id AND shs.student_id = ?
                WHERE ha.teacher_id = ? AND ha.due_date = ?
                ORDER BY ha.assignment_date DESC
            ");
            $stmt_homework->bind_param("iis", $student_info['id'], $student_info['teacher_id'], $last_session_date);
            $stmt_homework->execute();
            $result_homework = $stmt_homework->get_result();
            while ($row = $result_homework->fetch_assoc()) {
                $homework_status[] = $row;
            }
            $stmt_homework->close();
            
            $stmt_attendance_history = $conn->prepare("
                SELECT a.status, a.attendance_date, c.class_name
                FROM attendance a
                JOIN sessions s ON a.session_id = s.id
                JOIN classes c ON s.class_id = c.id
                WHERE a.student_id = ?
                ORDER BY a.attendance_date DESC LIMIT 5
            ");
            $stmt_attendance_history->bind_param("i", $student_info['id']);
            $stmt_attendance_history->execute();
            $result_attendance_history = $stmt_attendance_history->get_result();
            while ($row = $result_attendance_history->fetch_assoc()) {
                $attendance_history[] = $row;
            }
            $stmt_attendance_history->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة تحكم السكرتير - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6;
            margin: 0;
            display: flex;
            direction: rtl;
            text-align: right;
            color: #2c3e50;
            min-height: 100vh;
            flex-direction: column;
            line-height: 1.6;
        }
        /* Mobile styles */
        .sidebar {
            width: 100%;
            height: auto;
            position: relative;
            box-shadow: none;
            overflow-y: visible;
        }
        .main-content {
            margin-right: 0;
            padding: 15px;
        }
        .header {
            flex-direction: column;
            gap: 10px;
        }
        .form-container, .card-container {
            padding: 20px;
        }
        .form-container h3, .card-container h3 {
            font-size: 22px;
            padding-bottom: 10px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            font-size: 1rem;
        }
        .form-group input, .form-group select {
            padding: 10px 15px;
            font-size: 16px;
        }
        .submit-button {
            padding: 12px 20px;
            font-size: 18px;
            max-width: 100%;
        }

        /* Desktop styles */
        @media (min-width: 768px) {
            body {
                flex-direction: row;
            }
            .sidebar {
                width: 250px;
                height: 100vh;
                position: fixed;
                top: 0;
                right: 0;
                box-shadow: 4px 0 15px rgba(0, 0, 0, 0.2);
            }
            .main-content {
                             padding: 30px; flex-grow: 1; width: calc(100% - 250px); display: flex; flex-direction: column;

            }
            .header {
                flex-direction: row;
                gap: 0;
            }
            .form-container, .card-container {
                padding: 40px;
            }
            .form-container h3, .card-container h3 {
                font-size: 28px;
                padding-bottom: 15px;
            }
            .form-group {
                margin-bottom: 25px;
            }
            .form-group label {
                font-size: 1.1rem;
            }
            .form-group input, .form-group select {
                padding: 14px 20px;
                font-size: 18px;
            }
            .submit-button {
                padding: 15px 30px;
                font-size: 20px;
                max-width: 300px;
            }
        }
        
        .form-container, .card-container {
            background-color: #ffffff;
            border-radius: 15px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            margin-bottom: 40px;
            border: 1px solid #dcdfe4;
            transition: all 0.3s ease;
        }
        .form-container:hover, .card-container:hover {
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
        }
        .form-container h3, .card-container h3 {
            color: #2c3e50;
            margin-top: 0;
            margin-bottom: 30px;
            border-bottom: 3px solid #e0e6ed;
            padding-bottom: 15px;
            font-weight: 800;
            display: flex;
            align-items: center;
            gap: 12px;
            line-height: 1.2;
        }
        .form-container h3 i, .card-container h3 i {
            color: #fbc02d;
            font-size: 26px;
        }
        .form-group {
            margin-bottom: 25px;
        }
        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            color: #2c3e50;
        }
        .form-group input[type="text"], .form-group input[type="date"], .form-group select, .form-group input[type="submit"] {
            width: 100%;
            border: 1px solid #aebac9;
            border-radius: 10px;
            box-sizing: border-box;
            background-color: #fcfdfe;
            transition: all 0.4s ease-in-out;
        }
        .form-group input[type="text"]:focus, .form-group input[type="date"]:focus, .form-group select:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 0.3rem rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .submit-button {
            background: linear-gradient(to right, #4CAF50, #8BC34A);
            color: white;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 800;
            box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4);
            transition: background 0.3s ease, transform 0.2s ease, box-shadow 0.3s ease;
            display: block;
        }
        .submit-button:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50);
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(76, 175, 80, 0.5);
        }
        .card-details {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        .card-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            background-color: #f7f9fc;
            border-radius: 8px;
            border: 1px solid #e0e6ed;
        }
        .card-item span:first-child {
            font-weight: 700;
            color: #2c3e50;
        }
        .card-item span:last-child {
            font-weight: 600;
            color: #4CAF50;
        }
        .status-paid { color: #28a745; }
        .status-unpaid { color: #e67e22; }
        .status-present { color: #28a745; }
        .status-late { color: #f39c12; }
        .status-absent { color: #e74c3c; }
        .status-unsubmitted { color: #6c757d; }
        .flash-message {
            padding: 18px; margin-bottom: 30px; border-radius: 12px; font-weight: 700; text-align: center; font-size: 1.1rem; box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .flash-message.success { background-color: #e8f5e9; color: #28a745; border: 1px solid #a8e6a8; }
        .flash-message.error { background-color: #ffebee; color: #e74c3c; border: 1px solid #ffb2b2; }
        .flash-message.info { background-color: #e3f2fd; color: #3498db; border: 1px solid #a8d9f5; }

        .update-form {
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap; /* Added for responsiveness */
        }
        .update-form .form-group {
            flex-grow: 1; /* Added for responsiveness */
            margin-bottom: 0;
        }
        .update-form button {
            margin-top: 10px; /* Added for responsiveness */
        }

        .no-data {
            text-align: center;
            padding: 20px;
            color: #a0a0a0;
        }
    </style>
</head>
<body>
    
    <div class="main-content">
        <div class="header">
            <h1>لوحة تحكم السكرتير</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(getRoleName($_SESSION['role'])); ?>)</span>
                <a href="index.php">العودة للرئيسية</a>
            </div>
        </div>
        <?php if (!empty($message)): ?>
            <div class="flash-message <?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        
        <div class="form-container">
            <h3><i class="fas fa-user-check"></i> البحث عن طالب</h3>
            <form action="secretary_dashboard_v2.php" method="POST">
                <input type="hidden" name="action" value="search_student">
                <div class="form-group">
                    <label for="student_code">كود الطالب:</label>
                    <input type="text" id="student_code" name="student_code" placeholder="أدخل كود الطالب (مثال: A001)" required value="<?php echo htmlspecialchars($student_code); ?>">
                </div>
                <div class="form-group">
                    <label for="class_id">الفصل:</label>
                    <select id="class_id" name="class_id" required>
                        <option value="">-- اختر فصلاً --</option>
                        <?php foreach ($classes_list as $class): ?>
                            <option value="<?php echo htmlspecialchars($class['id']); ?>" <?php echo (isset($last_class_id) && $last_class_id == $class['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name'] . ' (' . $class['class_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="session_date">تاريخ الحصة:</label>
                    <input type="date" id="session_date" name="session_date" required value="<?php echo htmlspecialchars($last_session_date); ?>">
                </div>
                <div class="form-group">
                    <label for="session_id">الحصة:</label>
                    <select id="session_id" name="session_id" required>
                        <option value="">-- اختر حصة --</option>
                        </select>
                </div>
                <button type="submit" class="submit-button">
                    <i class="fas fa-search"></i> بحث
                </button>
            </form>
        </div>

        <?php if ($student_info): ?>
        <div class="card-container">
            <h3><i class="fas fa-info-circle"></i> معلومات الطالب</h3>
            <div class="card-details">
                <div class="card-item">
                    <span>اسم الطالب:</span>
                    <span><?php echo htmlspecialchars($student_info['name']); ?></span>
                </div>
                <div class="card-item">
                    <span>المدرس:</span>
                    <span><?php echo htmlspecialchars($student_info['teacher_name']); ?></span>
                </div>
                <div class="card-item">
                    <span>الفصل:</span>
                    <span><?php echo htmlspecialchars($student_info['class_name']); ?></span>
                </div>
                <div class="card-item">
                    <span>حالة المصاريف:</span>
                    <span class="<?php echo $student_info['is_fees_paid'] ? 'status-paid' : 'status-unpaid'; ?>">
                        <?php echo $student_info['is_fees_paid'] ? 'مدفوعة بالكامل' : 'متبقي: ' . number_format($student_info['remaining_fees'], 2) . ' جنيه'; ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="form-container">
            <h3><i class="fas fa-calendar-check"></i> تسجيل الحضور</h3>
            <div class="card-details">
                <div class="card-item">
                    <span>حالة الحضور في الحصة المحددة:</span>
                    <span>
                        <strong class="
                            <?php if ($attendance_status_today === 'present') echo 'status-present';
                            elseif ($attendance_status_today === 'late') echo 'status-late';
                            elseif ($attendance_status_today === 'absent') echo 'status-absent';
                            ?>">
                            <?php
                            if ($attendance_status_today === 'present') echo 'حاضر';
                            elseif ($attendance_status_today === 'late') echo 'متأخر';
                            elseif ($attendance_status_today === 'absent') echo 'غائب';
                            else echo 'لم يتم التسجيل';
                            ?>
                        </strong>
                    </span>
                </div>
            </div>
            <form action="secretary_dashboard_v2.php" method="POST" class="mt-4 update-form">
                <input type="hidden" name="action" value="update_attendance">
                <input type="hidden" name="student_id" value="<?php echo htmlspecialchars($student_info['id']); ?>">
                <input type="hidden" name="student_code_hidden" value="<?php echo htmlspecialchars($student_info['student_code']); ?>">
                <input type="hidden" name="class_id" value="<?php echo htmlspecialchars($last_class_id ?? ''); ?>">
                <input type="hidden" name="session_date" value="<?php echo htmlspecialchars($last_session_date ?? ''); ?>">
                <input type="hidden" name="session_id" value="<?php echo htmlspecialchars($last_session_id ?? ''); ?>">
                
                <div class="form-group w-full">
                    <label for="attendance_status" class="sr-only">تحديث حالة الحضور:</label>
                    <select id="attendance_status" name="attendance_status" class="w-full" required <?php echo ($attendance_status_today !== 'لم يتم التسجيل') ? 'disabled' : ''; ?>>
                        <option value="">-- اختر حالة --</option>
                        <option value="present" <?php echo ($attendance_status_today === 'present') ? 'selected' : ''; ?>>حاضر</option>
                        <option value="late" <?php echo ($attendance_status_today === 'late') ? 'selected' : ''; ?>>متأخر</option>
                        <option value="absent" <?php echo ($attendance_status_today === 'absent') ? 'selected' : ''; ?>>غائب</option>
                    </select>
                </div>
                <button type="submit" class="submit-button flex-shrink-0" <?php echo ($attendance_status_today !== 'لم يتم التسجيل') ? 'disabled' : ''; ?>><i class="fas fa-save"></i> حفظ الحضور</button>
            </form>
            <?php if ($attendance_status_today !== 'لم يتم التسجيل'): ?>
            <div class="flash-message info mt-4">
                تم تسجيل حضور هذا الطالب بالفعل. لا يمكنك تحديث الحالة مرة أخرى.
            </div>
            <?php endif; ?>
        </div>
        
        <div class="card-container">
            <h3><i class="fas fa-history"></i> سجل الحضور (آخر 5 حصص)</h3>
            <?php if (!empty($attendance_history)): ?>
                <div class="card-details">
                    <?php foreach ($attendance_history as $record): ?>
                        <div class="card-item">
                            <span><?php echo htmlspecialchars($record['attendance_date'] . ' في ' . $record['class_name']); ?>:</span>
                            <span class="<?php
                                if ($record['status'] === 'present') echo 'status-present';
                                elseif ($record['status'] === 'late') echo 'status-late';
                                elseif ($record['status'] === 'absent') echo 'status-absent';
                                ?>">
                                <?php
                                if ($record['status'] === 'present') echo 'حاضر';
                                elseif ($record['status'] === 'late') echo 'متأخر';
                                elseif ($record['status'] === 'absent') echo 'غائب';
                                ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="no-data">لا يوجد سجل حضور لهذا الطالب.</p>
            <?php endif; ?>
        </div>

        <div class="card-container">
            <h3><i class="fas fa-book"></i> حالة الواجبات (آخر الواجبات)</h3>
            <?php if (!empty($homework_status)): ?>
                <div class="card-details">
                    <?php foreach ($homework_status as $hw): ?>
                        <div class="card-item">
                            <span><?php echo htmlspecialchars($hw['subject'] . ' (تاريخ التسليم: ' . $hw['due_date'] . ')'); ?>:</span>
                            <span class="<?php
                                if ($hw['submission_status'] === 'submitted' || $hw['submission_status'] === 'graded') echo 'status-present';
                                elseif ($hw['submission_status'] === 'unsolved' || $hw['submission_status'] === 'unsubmitted' || $hw['submission_status'] === null) echo 'status-absent';
                                else echo 'status-unpaid';
                                ?>">
                                <?php
                                if ($hw['submission_status'] === 'submitted') echo 'تم الحل';
                                elseif ($hw['submission_status'] === 'graded') echo 'تم التقييم';
                                elseif ($hw['submission_status'] === 'unsolved') echo 'لم يحل';
                                else echo 'لم يتم التسجيل';
                                ?>
                            </span>
                        </div>
                        <?php if ($hw['submission_status'] === 'unsolved' || $hw['submission_status'] === 'unsubmitted' || $hw['submission_status'] === null): ?>
                            <form action="secretary_dashboard_v2.php" method="POST" class="mt-2 update-form">
                                <input type="hidden" name="action" value="update_homework">
                                <input type="hidden" name="student_id" value="<?php echo htmlspecialchars($student_info['id']); ?>">
                                <input type="hidden" name="homework_id" value="<?php echo htmlspecialchars($hw['id']); ?>">
                                <input type="hidden" name="student_code_hidden" value="<?php echo htmlspecialchars($student_code); ?>">
                                <input type="hidden" name="class_id" value="<?php echo htmlspecialchars($last_class_id ?? ''); ?>">
                                <input type="hidden" name="session_date" value="<?php echo htmlspecialchars($last_session_date ?? ''); ?>">
                                <input type="hidden" name="session_id" value="<?php echo htmlspecialchars($last_session_id ?? ''); ?>">
                                <div class="form-group w-full">
                                    <label for="homework_status_<?php echo $hw['id']; ?>" class="sr-only">تحديث حالة الواجب:</label>
                                    <select id="homework_status_<?php echo $hw['id']; ?>" name="homework_status" class="w-full" required>
                                        <option value="">-- اختر حالة --</option>
                                        <option value="submitted">تم الحل</option>
                                        <option value="graded">تم التقييم</option>
                                        <option value="unsolved">لم يحل</option>
                                    </select>
                                </div>
                                <button type="submit" class="submit-button flex-shrink-0"><i class="fas fa-save"></i> حفظ الواجب</button>
                            </form>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="no-data">لا توجد واجبات مسجلة لهذا الطالب في تاريخ الحصة المحدد.</p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
    </div>

    <script>
        $(document).ready(function() {
            const classSelect = $('#class_id');
            const dateInput = $('#session_date');
            const sessionSelect = $('#session_id');
            const lastSessionId = '<?php echo $last_session_id ?? ''; ?>';

            function loadSessions() {
                const classId = classSelect.val();
                const sessionDate = dateInput.val();
                if (classId && sessionDate) {
                    $.ajax({
                        url: 'get_sessions_for_class.php',
                        method: 'GET',
                        data: { class_id: classId, session_date: sessionDate },
                        dataType: 'json',
                        success: function(response) {
                            sessionSelect.empty().append('<option value="">-- اختر حصة --</option>');
                            if (response.status === 'success' && response.sessions.length > 0) {
                                response.sessions.forEach(session => {
                                    const isSelected = (lastSessionId == session.id) ? 'selected' : '';
                                    sessionSelect.append(`<option value="${session.id}" ${isSelected}>
                                        ${session.start_time.substring(0, 5)} - ${session.end_time.substring(0, 5)}
                                    </option>`);
                                });
                            } else {
                                sessionSelect.append('<option value="">لا توجد حصص لهذا اليوم</option>');
                            }
                        },
                        error: function() {
                            sessionSelect.empty().append('<option value="">خطأ في تحميل الحصص</option>');
                        }
                    });
                } else {
                    sessionSelect.empty().append('<option value="">-- اختر حصة --</option>');
                }
            }

            classSelect.on('change', loadSessions);
            dateInput.on('change', loadSessions);

            // Initial load for sessions if class and date are already set
            if (classSelect.val() && dateInput.val()) {
                loadSessions();
            }
        });
    </script>
</body>
</html>