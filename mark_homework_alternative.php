<?php
// mark_homework_alternative.php - صفحة بديلة لتحديد حالة الواجب
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);
if (!isset($user_features['exam_management']) || $user_features['exam_management'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية لإدارة الواجبات. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$current_user_id = $_SESSION['user_id'];

$selected_homework_id = isset($_POST['homework_id']) ? sanitizeInput($_POST['homework_id']) : (isset($_GET['homework_id']) ? sanitizeInput($_GET['homework_id']) : null);
$student_code = isset($_POST['student_code']) ? sanitizeInput($_POST['student_code']) : '';

$message = '';
$message_type = '';
$homework_assignments = [];
$student_info = null;
$homework_details = null;

// --- تحديد المعلم المستهدف لعمليات الفلترة ---
$target_teacher_profile_id = null;
if (!$is_admin) {
    $effective_user_id = $is_teacher ? $current_user_id : ($is_secretary ? getReportsToUserId($conn, $current_user_id) : null);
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
        $_SESSION['message'] = "حسابك غير مرتبط بأي مدرس. ليس لديك صلاحية لتقييم الواجبات.";
        $_SESSION['message_type'] = "error";
        header("Location: homework.php");
        exit();
    }
}
// ---------------------------------------------

// Fetch all homeworks for the dropdown, filtered by user role
$homeworks = [];
$sql_homeworks_dropdown = "SELECT id, subject, assignment_date, homework_text FROM homework_assignments";
$params_homeworks_dropdown = [];
$types_homeworks_dropdown = "";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_homeworks_dropdown .= " WHERE teacher_id = ?";
    $params_homeworks_dropdown[] = $target_teacher_profile_id;
    $types_homeworks_dropdown .= "i";
} elseif (!$is_admin && $target_teacher_profile_id === null) {
    $sql_homeworks_dropdown .= " WHERE 1 = 0";
}
$sql_homeworks_dropdown .= " ORDER BY assignment_date DESC, subject ASC";

$stmt_homeworks_dropdown = $conn->prepare($sql_homeworks_dropdown);
if ($stmt_homeworks_dropdown) {
    if (!empty($params_homeworks_dropdown)) {
        $stmt_homeworks_dropdown->bind_param($types_homeworks_dropdown, ...$params_homeworks_dropdown);
    }
    $stmt_homeworks_dropdown->execute();
    $result_homeworks_dropdown = $stmt_homeworks_dropdown->get_result();
    while ($row = $result_homeworks_dropdown->fetch_assoc()) {
        $homeworks[] = $row;
    }
    $stmt_homeworks_dropdown->close();
} else {
    error_log("Error fetching homeworks for dropdown: " . $conn->error);
}

// Handle form submission for loading homework data
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'load_homework_data') {
    if (empty($selected_homework_id) || empty($student_code)) {
        $message = "الرجاء اختيار الواجب وإدخال كود الطالب.";
        $message_type = "error";
    } else {
        // Fetch homework details to check ownership
        $stmt_homework = $conn->prepare("SELECT id, subject, assignment_date, teacher_id FROM homework_assignments WHERE id = ?");
        if ($stmt_homework) {
            $stmt_homework->bind_param("i", $selected_homework_id);
            $stmt_homework->execute();
            $result_homework = $stmt_homework->get_result();
            if ($result_homework->num_rows > 0) {
                $homework_details = $result_homework->fetch_assoc();
            }
            $stmt_homework->close();
        }

        // --- Security Check: Verify homework ownership ---
        if (!$is_admin && ($homework_details === null || $homework_details['teacher_id'] !== $target_teacher_profile_id)) {
            $_SESSION['message'] = "ليس لديك صلاحية للوصول إلى هذا الواجب.";
            $_SESSION['message_type'] = "error";
            header("Location: mark_homework_alternative.php");
            exit();
        }
        // --- End Security Check ---

        // Fetch student data, filtered by teacher_id
        $sql_student = "SELECT id, name FROM students WHERE student_code = ?";
        $params_student = [$student_code];
        $types_student = "s";

        if (!$is_admin && $target_teacher_profile_id !== null) {
            $sql_student .= " AND teacher_id = ?";
            $params_student[] = $target_teacher_profile_id;
            $types_student .= "i";
        }
        $sql_student .= " LIMIT 1";

        $stmt_student = $conn->prepare($sql_student);
        if ($stmt_student) {
            $stmt_student->bind_param($types_student, ...$params_student);
            $stmt_student->execute();
            $result_student = $stmt_student->get_result();
            if ($result_student->num_rows > 0) {
                $student_info = $result_student->fetch_assoc();
            } else {
                $message = "لم يتم العثور على طالب بهذا الكود أو ليس لديك صلاحية الوصول إليه: " . htmlspecialchars($student_code);
                $message_type = "error";
            }
            $stmt_student->close();
        } else {
            error_log("Error preparing student lookup query: " . $conn->error);
            $message = "حدث خطأ في النظام أثناء البحث عن الطالب.";
            $message_type = "error";
        }
    }
}
else if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_homework_status') {
    $student_id = sanitizeInput($_POST['hidden_student_id']);
    $homework_id = sanitizeInput($_POST['hidden_homework_id']);
    $status = sanitizeInput($_POST['status']);
    $notes = sanitizeInput($_POST['notes']);
    $points_awarded = sanitizeInput($_POST['points_awarded'] ?? 0);
    
    // Check homework ownership
    $stmt_check_hw_owner = $conn->prepare("SELECT teacher_id FROM homework_assignments WHERE id = ?");
    if ($stmt_check_hw_owner) {
        $stmt_check_hw_owner->bind_param("i", $homework_id);
        $stmt_check_hw_owner->execute();
        $hw_owner_result = $stmt_check_hw_owner->get_result();
        $hw_owner_data = $hw_owner_result->fetch_assoc();
        $stmt_check_hw_owner->close();
    }
    // Check student ownership
    $stmt_check_student_owner = $conn->prepare("SELECT teacher_id FROM students WHERE id = ?");
    if ($stmt_check_student_owner) {
        $stmt_check_student_owner->bind_param("i", $student_id);
        $stmt_check_student_owner->execute();
        $student_owner_result = $stmt_check_student_owner->get_result();
        $student_owner_data = $student_owner_result->fetch_assoc();
        $stmt_check_student_owner->close();
    }

    if (!$is_admin && ($hw_owner_data['teacher_id'] !== $target_teacher_profile_id || $student_owner_data['teacher_id'] !== $target_teacher_profile_id)) {
        $_SESSION['message'] = "ليس لديك صلاحية لتقييم هذا الواجب لهذا الطالب.";
        $_SESSION['message_type'] = "error";
        header("Location: mark_homework_alternative.php");
        exit();
    }
    
    if (empty($student_id) || empty($homework_id) || empty($status)) {
        $message = "حدث خطأ في البيانات المرسلة. الرجاء التأكد من إدخال جميع الإجابات.";
        $message_type = "error";
    } else {
        try {
            $current_timestamp = date('Y-m-d H:i:s');
            $stmt_upsert = $conn->prepare("INSERT INTO student_homework_submissions (student_id, homework_id, status, submission_date, notes, points_awarded)
                                          VALUES (?, ?, ?, ?, ?, ?)
                                          ON DUPLICATE KEY UPDATE status = VALUES(status), submission_date = VALUES(submission_date), notes = VALUES(notes), points_awarded = VALUES(points_awarded)");
            $stmt_upsert->bind_param("iissdi", $student_id, $homework_id, $status, $current_timestamp, $notes, $points_awarded);
            $stmt_upsert->execute();
            $stmt_upsert->close();
            
            $_SESSION['message'] = "تم تحديث حالة الواجب بنجاح.";
            $_SESSION['message_type'] = "success";
            logActivity($conn, 'homework_status_update', 'Updated homework (ID: ' . $homework_id . ') for student (ID: ' . $student_id . '). Status: ' . $status);
            
            // Clear form data
            $selected_homework_id = null;
            $student_code = '';
            $student_info = null;
            $homework_details = null;

            header("Location: mark_homework_alternative.php");
            exit();
            
        } catch (Exception $e) {
            $_SESSION['message'] = "حدث خطأ أثناء حفظ حالة الواجب: " . $e->getMessage();
            $_SESSION['message_type'] = "error";
            error_log("Error saving homework status: " . $e->getMessage());
            logActivity($conn, 'homework_status_update_failed', 'Failed to update homework (ID: ' . $homework_id . ') for student (ID: ' . $student_id . '). Error: ' . $e->getMessage());
        }
    }
}

if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

$homework_title = '';
if ($homework_details && isset($homework_details['subject'])) {
    $homework_title = $homework_details['subject'];
} else if ($selected_homework_id) {
    $stmt_title = $conn->prepare("SELECT subject FROM homework_assignments WHERE id = ?");
    if ($stmt_title) {
        $stmt_title->bind_param("i", $selected_homework_id);
        $stmt_title->execute();
        $result_title = $stmt_title->get_result();
        if ($result_title->num_rows > 0) {
            $homework_title = $result_title->fetch_assoc()['subject'];
        }
        $stmt_title->close();
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تحديد حالة الواجب - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <style>
        /* Base styles (similar to correct_recitation.php for consistency) */
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #f0f2f5;
            margin: 0;
            display: flex;
            direction: rtl;
            text-align: right;
            color: #333;
            min-height: 100vh;
            line-height: 1.6;
        }
        .sidebar {
            width: 280px;
            background-color: #2c3e50;
            color: #ecf0f1;
            padding: 25px;
            box-shadow: 6px 0 18px rgba(0, 0, 0, 0.25);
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
            margin-bottom: 40px;
            color: #27ae60;
            font-size: 28px;
            font-weight: 800;
            border-bottom: 2px solid #4a627a;
            padding-bottom: 18px;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.3);
        }
        .sidebar ul {
            list-style: none;
            padding: 0;
        }
        .sidebar ul li {
            margin-bottom: 10px;
        }
        .sidebar ul li a {
            display: block;
            color: #ecf0f1;
            text-decoration: none;
            padding: 15px 22px;
            border-radius: 12px;
            transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease;
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .sidebar ul li a i {
            color: #f39c12;
            font-size: 1.3em;
        }
        .sidebar ul li a:hover, .sidebar ul li a.active {
            background-color: #27ae60;
            color: #ffffff;
            transform: translateX(-8px);
            box-shadow: 0 4px 15px rgba(39, 174, 96, 0.4);
        }
        .sidebar ul li a.active i {
            color: #ffffff;
        }
        .main-content {
            margin-right: 300px;
            padding: 40px;
            flex-grow: 1;
            max-width: calc(100% - 300px);
            box-sizing: border-box;
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
        }
        .header {
            background-color: #ffffff;
            padding: 25px 35px;
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.1);
            margin-bottom: 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid #e0e6ed;
        }
        .header h1 {
            margin: 0;
            color: #2c3e50;
            font-size: 36px;
            font-weight: 800;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
        }
        .user-info {
            font-size: 1.1rem;
            color: #666;
            font-weight: 600;
        }
        .user-info span {
            font-weight: 800;
            color: #27ae60;
        }
        .user-info a {
            margin-right: 25px;
            color: #e74c3c;
            text-decoration: none;
            font-weight: 700;
            transition: color 0.3s ease, transform 0.2s ease;
        }
        .user-info a:hover {
            color: #c0392b;
            transform: translateY(-2px);
        }
        .form-container {
            background-color: #ffffff;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
            margin-bottom: 40px;
            border: 2px solid #e0e6ed;
            transition: all 0.3s ease;
        }
        .form-container:hover {
            box-shadow: 0 15px 55px rgba(0, 0, 0, 0.22);
        }
        .form-group {
            margin-bottom: 25px;
        }
        .form-group label {
            display: block;
            margin-bottom: 12px;
            font-weight: 800;
            color: #2c3e50;
            font-size: 1.15rem;
            position: relative;
        }
        .form-group label::after {
            content: '';
            position: absolute;
            right: 0;
            bottom: 0;
            width: 30px;
            height: 3px;
            background-color: #27ae60;
            border-radius: 5px;
        }
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group select {
            width: 100%;
            padding: 15px 20px;
            border: 1px solid #aebac9;
            border-radius: 12px;
            font-size: 1.05rem;
            background-color: #fcfdfe;
            color: #4a4a4a;
            box-sizing: border-box;
            transition: all 0.3s ease;
            box-shadow: inset 0 1px 3px rgba(0, 0, 0, 0.08);
        }
        .form-group input[type="text"]:focus,
        .form-group input[type="number"]:focus,
        .form-group select:focus {
            border-color: #3498db;
            box-shadow: 0 0 0 0.25rem rgba(52, 152, 219, 0.25), inset 0 1px 3px rgba(0, 0, 0, 0.1);
            outline: none;
        }
        .btn-submit {
            background: linear-gradient(to right, #27ae60, #218838);
            color: white;
            border: none;
            padding: 16px 35px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 1.2rem;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 8px 25px rgba(39, 174, 96, 0.4);
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        .btn-submit:hover {
            background: linear-gradient(to right, #218838, #27ae60);
            transform: translateY(-4px);
            box-shadow: 0 12px 35px rgba(39, 174, 96, 0.55);
        }
        .btn-secondary {
            background-color: #6c757d;
            color: white;
            border: none;
            padding: 16px 35px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 1.2rem;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 8px 25px rgba(108, 117, 125, 0.4);
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        .btn-secondary:hover {
            background-color: #5a6268;
            transform: translateY(-4px);
            box-shadow: 0 12px 35px rgba(108, 117, 125, 0.55);
        }
        .flash-message {
            padding: 22px;
            margin-bottom: 35px;
            border-radius: 15px;
            font-weight: 700;
            text-align: center;
            font-size: 1.2rem;
            box-shadow: 0 6px 20px rgba(0,0,0,0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            border-left: 8px solid;
        }
        .flash-message i {
            font-size: 1.5em;
        }
        .flash-message.success {
            background-color: #e8f5e9;
            color: #28a745;
            border-color: #28a745;
        }
        .flash-message.error {
            background-color: #ffebee;
            color: #e74c3c;
            border-color: #e74c3c;
        }
        .flash-message.info {
            background-color: #e3f2fd;
            color: #3498db;
            border-color: #3498db;
        }
        .homework-form-header {
            text-align: center;
            margin-bottom: 30px;
            font-size: 1.8rem;
            color: #2c3e50;
            font-weight: 700;
            padding-bottom: 15px;
            border-bottom: 1px dashed #ccc;
        }
        .homework-info-display {
            background-color: #eef7f9;
            border: 1px solid #d0e8ef;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 30px;
            font-size: 1.1rem;
            color: #2d6b7c;
            display: flex;
            flex-wrap: wrap;
            gap: 15px 30px;
            justify-content: center;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .homework-info-display strong {
            color: #1a4f5c;
        }
        .initial-form .form-group {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        .initial-form .form-group label {
            flex-basis: 150px;
            margin-bottom: 0;
            text-align: left;
        }
        .initial-form .form-group label::after {
            display: none;
        }
        .initial-form .form-group select,
        .initial-form .form-group input[type="text"] {
            flex-grow: 1;
        }
        .submit-buttons-container {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-top: 30px;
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
            <li><a href="classes.php"><i class="fas fa-users-class"></i> المجموعات</a></li>
            <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
            <li><a href="attendance.php"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
            <li><a href="payments.php"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <li><a href="leaderboard.php"><i class="fas fa-trophy"></i> جدول الترتيب</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> الإشعارات</a></li>
            <li><a href="ai_assistant.php"><i class="fas fa-magic"></i> المساعد الذكي</a></li>
            <li><a href="print_student_cards.php"><i class="fas fa-id-card"></i> طباعة أكواد الطلاب</a></li>
            <li><a href="add_warning.php"><i class="fas fa-exclamation-triangle"></i> إضافة ملاحظة/إنذار</a></li>
            <li><a href="add_communication.php"><i class="fas fa-comments"></i> سجل تواصل ولي الأمر</a></li>
            <li><a href="manage_homework.php" class="active"><i class="fas fa-book-reader"></i> إدارة الواجبات</a></li>
            <li><a href="add_edit_homework.php"><i class="fas fa-plus-square"></i> إضافة واجب جديد</a></li>
            <li><a href="mark_homework_alternative.php"><i class="fas fa-check-double"></i> تصحيح الواجبات</a></li>
            
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout_processing.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>
    <div class="main-content">
        <div class="header">
            <h1>تحديد حالة الواجب</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role']) && $_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a>
            </div>
        </div>
        <?php if (!empty($message)): ?>
            <div class="flash-message <?php echo $message_type; ?>">
                <?php
                if ($message_type == 'success') echo '<i class="fas fa-check-circle"></i>';
                else if ($message_type == 'error') echo '<i class="fas fa-times-circle"></i>';
                else echo '<i class="fas fa-info-circle"></i>';
                ?>
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        <div class="form-container">
            <h3 class="homework-form-header">اختيار الواجب والطالب</h3>
            <form action="" method="POST" class="initial-form">
                <input type="hidden" name="action" value="load_homework_data">
                <div class="form-group">
                    <label for="homework_select">اختر الواجب:</label>
                    <select id="homework_select" name="homework_id" required>
                        <option value="">-- اختر الواجب --</option>
                        <?php foreach ($homeworks as $hw): ?>
                            <option value="<?php echo htmlspecialchars($hw['id']); ?>" <?php echo ($selected_homework_id == $hw['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($hw['subject']) . ' (' . htmlspecialchars($hw['assignment_date']) . ')'; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="student_code">كود الطالب:</label>
                    <input type="text" id="student_code" name="student_code" value="<?php echo htmlspecialchars($student_code); ?>" placeholder="أدخل كود الطالب (مثال: A001)" required>
                </div>
                <button type="submit" class="btn-submit"><i class="fas fa-search"></i> عرض حالة الواجب</button>
            </form>
        </div>
        <?php if ($student_info && $homework_details): ?>
            <div class="form-container">
                <h3 class="homework-form-header">تحديد حالة واجب: "<?php echo htmlspecialchars($homework_details['subject']); ?>"</h3>
                <div class="homework-info-display">
                    <span>الطالب: <strong><?php echo htmlspecialchars($student_info['name']); ?></strong></span>
                    <span>كود الطالب: <strong><?php echo htmlspecialchars($student_code); ?></strong></span>
                </div>
                <form action="" method="POST">
                    <input type="hidden" name="action" value="submit_homework_status">
                    <input type="hidden" name="hidden_student_id" value="<?php echo htmlspecialchars($student_info['id']); ?>">
                    <input type="hidden" name="hidden_homework_id" value="<?php echo htmlspecialchars($selected_homework_id); ?>">

                    <div class="form-group">
                        <label for="status"><i class="fas fa-check-circle"></i> حالة الواجب:</label>
                        <select id="status" name="status" required>
                            <option value="unsubmitted">لم يحل</option>
                            <option value="submitted">تم الحل</option>
                            <option value="graded">تم التقييم</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="notes"><i class="fas fa-comment"></i> ملاحظات (اختياري):</label>
                        <textarea id="notes" name="notes" placeholder="ملاحظات حول أداء الطالب في الواجب..."></textarea>
                    </div>

                    <div class="form-group">
                        <label for="points_awarded"><i class="fas fa-star"></i> النقاط الممنوحة (اختياري، افتراضي 0):</label>
                        <input type="number" step="0.01" id="points_awarded" name="points_awarded" value="0" min="0">
                    </div>
                    
                    <div class="submit-buttons-container">
                        <button type="submit" class="btn-submit"><i class="fas fa-save"></i> حفظ الحالة</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>
        <?php include 'footer.php'; ?>
    </div>
</body>
</html>