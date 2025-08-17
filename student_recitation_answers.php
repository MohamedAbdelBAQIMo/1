<?php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);

if (!isset($user_features['exam_management']) || $user_features['exam_management'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية لعرض إجابات التسميعات. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

$message = '';
$message_type = '';
$error_message = '';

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
    if ($target_teacher_profile_id === null) {
        $_SESSION['message'] = "حسابك غير مرتبط بأي مدرس. ليس لديك صلاحية لعرض إجابات التسميعات.";
        $_SESSION['message_type'] = "error";
        header("Location: manage_recitations.php");
        exit();
    }
}
// ---------------------------------------------


$selected_student_identifier = '';
$selected_recitation_id = '';
$input_method = isset($_POST['student_input_method']) ? sanitizeInput($_POST['student_input_method']) : 'dropdown';
$recitation_details = null;
$student_answers = [];
$student_info_for_print = '';

// جلب قائمة الطلاب لملء الفلتر (لطريقة الـ dropdown)
$students = [];
$sql_students_list = "SELECT id, name, student_code, teacher_id FROM students";
$params_students_list = [];
$param_types_students_list = "";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_students_list .= " WHERE teacher_id = ?";
    $params_students_list[] = $target_teacher_profile_id;
    $param_types_students_list .= "i";
} elseif (!$is_admin && $target_teacher_profile_id === null) {
    $sql_students_list .= " WHERE 1 = 0";
}
$sql_students_list .= " ORDER BY name ASC";

$stmt_students_list = $conn->prepare($sql_students_list);
if ($stmt_students_list) {
    if (!empty($params_students_list)) {
        $stmt_students_list->bind_param($param_types_students_list, ...$params_students_list);
    }
    $stmt_students_list->execute();
    $students_query = $stmt_students_list->get_result();
    while ($row = $students_query->fetch_assoc()) {
        $students[] = $row;
    }
    $stmt_students_list->close();
} else {
    $error_message .= "خطأ في جلب الطلاب: " . $conn->error . "<br>";
}

// جلب قائمة التسميعات/الامتحانات لملء الفلتر
$recitations = [];
$sql_recitations_list = "SELECT id, title, recitation_date, teacher_id FROM recitations";
$params_recitations_list = [];
$param_types_recitations_list = "";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_recitations_list .= " WHERE teacher_id = ?";
    $params_recitations_list[] = $target_teacher_profile_id;
    $param_types_recitations_list .= "i";
} elseif (!$is_admin && $target_teacher_profile_id === null) {
    $sql_recitations_list .= " WHERE 1 = 0";
}
$sql_recitations_list .= " ORDER BY recitation_date DESC, title ASC";

$stmt_recitations_list = $conn->prepare($sql_recitations_list);
if ($stmt_recitations_list) {
    if (!empty($params_recitations_list)) {
        $stmt_recitations_list->bind_param($param_types_recitations_list, ...$params_recitations_list);
    }
    $stmt_recitations_list->execute();
    $recitations_query = $stmt_recitations_list->get_result();
    while ($row = $recitations_query->fetch_assoc()) {
        $recitations[] = $row;
    }
    $stmt_recitations_list->close();
} else {
    $error_message .= "خطأ في جلب التسميعات/الامتحانات: " . $conn->error . "<br>";
}

function getStudentDetailsByIdentifier($conn, $identifier, $is_id_type, $is_admin, $target_teacher_profile_id) {
    $sql_student_details = "SELECT id, name, student_code, teacher_id FROM students WHERE ";
    $params = [];
    $types = "";

    if ($is_id_type) {
        $sql_student_details .= "id = ?";
        $params[] = $identifier;
        $types .= "i";
    } else {
        $sql_student_details .= "student_code = ?";
        $params[] = $identifier;
        $types .= "s";
    }

    if (!$is_admin && $target_teacher_profile_id !== null) {
        $sql_student_details .= " AND teacher_id = ?";
        $params[] = $target_teacher_profile_id;
        $types .= "i";
    }
    $sql_student_details .= " LIMIT 1";

    $stmt = $conn->prepare($sql_student_details);
    if ($stmt) {
        $bind_args = [$types];
        foreach ($params as $key => &$value) {
            $bind_args[] = &$params[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_args);
        $stmt->execute();
        $result = $stmt->get_result();
        $student_data = $result->fetch_assoc();
        $stmt->close();
        return $student_data;
    }
    error_log("Error preparing student details query in getStudentDetailsByIdentifier: " . $conn->error);
    return null;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $selected_recitation_id = sanitizeInput($_POST['recitation_id'] ?? '');
    $input_method = sanitizeInput($_POST['student_input_method'] ?? 'dropdown');

    $student_data = null;
    if ($input_method === 'dropdown') {
        $selected_student_identifier = sanitizeInput($_POST['student_id_dropdown'] ?? '');
        if (!empty($selected_student_identifier)) {
            $student_data = getStudentDetailsByIdentifier($conn, $selected_student_identifier, true, $is_admin, $target_teacher_profile_id);
        }
    } elseif ($input_method === 'code') {
        $selected_student_identifier = sanitizeInput($_POST['student_code_input'] ?? '');
        if (!empty($selected_student_identifier)) {
            $student_data = getStudentDetailsByIdentifier($conn, $selected_student_identifier, false, $is_admin, $target_teacher_profile_id);
        }
    }

    if (empty($selected_student_identifier) || empty($selected_recitation_id) || !$student_data) {
        $error_message = "الرجاء اختيار طالب (أو إدخال كود صحيح) والتسميع/الامتحان لعرض إجاباته. تأكد أن الطالب يخصك.";
    } else {
        $selected_student_id = $student_data['id'];
        $student_info_for_print = htmlspecialchars($student_data['name'] . ' (كود: ' . $student_data['student_code'] . ')');

        $recitation_is_authorized = false;
        if ($is_admin) {
            $recitation_is_authorized = true;
        } else {
            foreach ($recitations as $rec) {
                if ($rec['id'] == $selected_recitation_id && $rec['teacher_id'] == $target_teacher_profile_id) {
                    $recitation_is_authorized = true;
                    break;
                }
            }
        }
        if (!$recitation_is_authorized) {
            $_SESSION['message'] = "ليس لديك صلاحية للوصول إلى هذه التسميعة.";
            $_SESSION['message_type'] = "error";
            header("Location: student_recitation_answers.php");
            exit();
        }

        $stmt_recitation_details = $conn->prepare("SELECT id, title, recitation_date FROM recitations WHERE id = ?");
        if ($stmt_recitation_details) {
            $stmt_recitation_details->bind_param("i", $selected_recitation_id);
            $stmt_recitation_details->execute();
            $recitation_details = $stmt_recitation_details->get_result()->fetch_assoc();
            $stmt_recitation_details->close();
        } else {
            $error_message .= "خطأ في تحضير استعلام تفاصيل التسميع: " . $conn->error . "<br>";
        }

        $stmt_answers = $conn->prepare("
            SELECT
                rq.question_text,
                rq.max_score AS max_question_score,
                sra.score_earned,
                sra.is_correct,
                rc.choice_text AS student_chosen_answer_text,
                (SELECT GROUP_CONCAT(rc_correct.choice_text SEPARATOR ' / ')
                 FROM recitation_choices rc_correct
                 WHERE rc_correct.question_id = rq.id AND rc_correct.is_correct = 1) AS correct_answer_text_options
            FROM
                student_recitation_answers sra
            JOIN
                recitation_questions rq ON sra.question_id = rq.id
            LEFT JOIN
                recitation_choices rc ON sra.chosen_choice_id = rc.id
            WHERE
                sra.student_id = ? AND sra.recitation_id = ?
            ORDER BY
                rq.question_order ASC
        ");

        if ($stmt_answers) {
            $stmt_answers->bind_param("ii", $selected_student_id, $selected_recitation_id);
            $stmt_answers->execute();
            $result_answers = $stmt_answers->get_result();

            if ($result_answers->num_rows > 0) {
                while ($row = $result_answers->fetch_assoc()) {
                    $student_answers[] = $row;
                }
                $message = "تم عرض إجابات الطالب بنجاح.";
                $message_type = "success";

                $recitation_name_for_log = $recitation_details ? $recitation_details['title'] : 'غير معروف';
                logActivity($conn, 'student_answers_report_view', "عرض إجابات الطالب '$student_info_for_print' في تسميع '$recitation_name_for_log'.");
            } else {
                $message = "لا توجد إجابات مسجلة لهذا الطالب في هذا التسميع/الامتحان.";
                $message_type = "info";
            }
            $stmt_answers->close();
        } else {
            $error_message .= "خطأ في تحضير استعلام الإجابات: " . $conn->error;
        }
    }
}

if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

$school_logo_path = 'images/school_logo.png';
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إجابات الطالب في التسميع - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <link rel="stylesheet" href="css_local/print.css" media="print">
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            background: linear-gradient(-45deg, #fff5f5ff, #121212, #1A1A1A, #1E2838);
            background-size: 400% 400%;
            animation: gradientBG 15s ease infinite;
            margin: 0;
            display: flex;
            direction: rtl;
            text-align: right;
            color: #E0E0E0;
            min-height: 100vh;
            line-height: 1.6;
        }

        @keyframes gradientBG {
            0% {
                background-position: 0% 50%;
            }
            50% {
                background-position: 100% 50%;
            }
            100% {
                background-position: 0% 50%;
            }
        }

        .sidebar {
            width: 250px;
            background-color: #1D1F24;
            color: #ffffff;
            padding: 20px;
            box-shadow: 4px 0 20px rgba(0, 0, 0, 0.4);
            height: 100vh;
            position: fixed;
            top: 0;
            right: 0;
            overflow-y: auto;
            border-left: 1px solid #333;
            z-index: 1000;
        }
        .sidebar h2 {
            text-align: center;
            margin-bottom: 30px;
            color: #00FFC0;
            font-size: 26px;
            font-weight: 800;
            border-bottom: 2px solid #333;
            padding-bottom: 15px;
            text-shadow: 0 0 8px rgba(0,255,192,0.5);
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
            color: #A0A0A0;
            text-decoration: none;
            padding: 14px 20px;
            border-radius: 5px;
            transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease, box-shadow 0.3s ease;
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .sidebar ul li a i {
            color: #00FFC0;
            font-size: 1.2em;
        }
        .sidebar ul li a:hover, .sidebar ul li a.active {
            background-color: #00BFFF;
            color: #ffffff;
            transform: translateX(-8px);
            box-shadow: 0 0 15px rgba(0, 191, 255, 0.6);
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
            background-color: #282A2E;
            padding: 20px 30px;
            border-radius: 8px;
            box-shadow: 0 5px 30px rgba(0, 0, 0, 0.3);
            margin-bottom: 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid #333;
        }
        .header h1 {
            margin: 0;
            color: #00BFFF;
            font-size: 32px;
            font-weight: 800;
            text-shadow: 0 0 10px rgba(0,191,255,0.4);
        }
        .user-info {
            font-size: 18px;
            color: #ff0000ff;
            font-weight: 600;
        }
        .user-info span {
            font-weight: 800;
            color: #00FFC0;
        }
        .user-info a {
            margin-right: 20px;
            color: #FF4500;
            text-decoration: none;
            font-weight: 700;
            transition: color 0.3s ease, transform 0.2s ease;
        }
        .user-info a:hover {
            color: #FF6347;
            transform: translateY(-2px);
        }
        .form-container, .report-display-container {
            background-color: #282A2E;
            padding: 35px;
            border-radius: 8px;
            box-shadow: 0 10px 50px rgba(0, 0, 0, 0.4);
            max-width: 900px;
            margin: 40px auto;
            border: 1px solid #333;
        }
        .form-container h2, .report-display-container h2 {
            text-align: center;
            color: #00BFFF;
            margin-bottom: 35px;
            font-size: 36px;
            font-weight: 800;
            text-shadow: 0 0 10px rgba(0,191,255,0.4);
            letter-spacing: 0.5px;
        }
        .form-group {
            margin-bottom: 25px;
        }
        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            color: #E0E0E0;
            font-size: 1.1rem;
        }
        .form-group select, .form-group input[type="text"] {
            width: 100%;
            padding: 16px 22px;
            border: 1px solid #555;
            border-radius: 5px;
            font-size: 18px;
            box-sizing: border-box;
            background-color: #333;
            color: #E0E0E0;
            transition: all 0.4s ease-in-out;
        }
        .form-group select:focus, .form-group input[type="text"]:focus {
            border-color: #00FFC0;
            outline: none;
            box-shadow: 0 0 0 0.35rem rgba(0, 255, 192, 0.25);
        }
        .form-actions {
            display: flex;
            justify-content: center;
            gap: 20px;
            margin-top: 35px;
        }
        .btn-submit {
            padding: 16px 35px;
            background: linear-gradient(to right, #00BFFF, #0080FF);
            color: #ffffff;
            border: none;
            border-radius: 5px;
            font-size: 19px;
            cursor: pointer;
            transition: all 0.4s ease-in-out;
            font-weight: 800;
            letter-spacing: 0.5px;
            box-shadow: 0 8px 30px rgba(0, 191, 255, 0.4);
        }
        .btn-submit:hover {
            background: linear-gradient(to right, #0080FF, #00BFFF);
            transform: translateY(-5px);
            box-shadow: 0 12px 40px rgba(0, 191, 255, 0.6);
        }
        .btn-print {
            padding: 16px 35px;
            background: linear-gradient(to right, #00FFC0, #00CC99);
            color: #1A1A1A;
            border: none;
            border-radius: 5px;
            font-size: 19px;
            cursor: pointer;
            transition: all 0.4s ease-in-out;
            font-weight: 800;
            letter-spacing: 0.5px;
            box-shadow: 0 8px 30px rgba(0, 255, 192, 0.4);
            margin-right: 15px;
        }
        .btn-print:hover {
            background: linear-gradient(to right, #00CC99, #00FFC0);
            transform: translateY(-5px);
            box-shadow: 0 12px 40px rgba(0, 255, 192, 0.6);
        }
        .error-message, .flash-message.error, .flash-message.warning {
            color: #FF4500;
            background-color: #3D2929;
            border: 1px solid #FF4500;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            margin-bottom: 25px;
            font-size: 1.05rem;
            font-weight: 600;
        }
        .flash-message.success {
            background-color: #293D29;
            color: #00FFC0;
            border: 1px solid #00FFC0;
        }
        .flash-message.info {
            background-color: #29293D;
            color: #00BFFF;
            border: 1px solid #00BFFF;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background-color: #2D2F34;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 5px 25px rgba(0,0,0,0.5);
        }
        .report-table th, .report-table td {
            padding: 15px;
            text-align: right;
            border-bottom: 1px solid #3c3e42;
        }
        .report-table th {
            background-color: #1D1F24;
            color: #00BFFF;
            font-weight: 700;
            font-size: 1.1rem;
            position: sticky;
            top: 0;
            z-index: 1;
        }
        .report-table tbody tr:last-child td {
            border-bottom: none;
        }
        .report-table tbody tr:hover {
            background-color: #3A3D42;
            transition: background-color 0.3s ease;
        }
        .report-table td {
            color: #E0E0E0;
        }
        .report-table td span.correct { color: #00FFC0; font-weight: bold; }
        .report-table td span.incorrect { color: #FF4500; font-weight: bold; }
        .footer {
            text-align: center;
            padding: 20px;
            color: #6c757d;
            font-size: 14px;
            border-top: 1px solid #333;
            margin-top: auto;
        }
        .print-title {
            display: none;
        }
        @media print {
            .no-screen-display {
                display: block !important;
            }
        }
        .no-screen-display {
            display: none;
        }
        .input-method-selector {
            display: flex;
            justify-content: center;
            gap: 25px;
            margin-bottom: 25px;
            padding: 15px;
            background-color: #333;
            border-radius: 8px;
            border: 1px solid #444;
            box-shadow: inset 0 2px 5px rgba(0,0,0,0.2);
        }
        .input-method-selector label {
            display: flex;
            align-items: center;
            cursor: pointer;
            color: #E0E0E0;
            font-size: 1rem;
            font-weight: 600;
            transition: color 0.3s ease;
        }
        .input-method-selector label:hover {
            color: #00BFFF;
        }
        .input-method-selector input[type="radio"] {
            -webkit-appearance: none;
            -moz-appearance: none;
            appearance: none;
            width: 20px;
            height: 20px;
            border: 2px solid #00BFFF;
            border-radius: 50%;
            margin-left: 10px;
            position: relative;
            cursor: pointer;
            outline: none;
            transition: all 0.3s ease;
            flex-shrink: 0;
        }
        .input-method-selector input[type="radio"]:checked {
            background-color: #00BFFF;
            border-color: #00BFFF;
            box-shadow: 0 0 0 4px rgba(0, 191, 255, 0.4);
        }
        .input-method-selector input[type="radio"]:checked::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 8px;
            height: 8px;
            background-color: white;
            border-radius: 50%;
            transform: translate(-50%, -50%);
        }
    </style>
</head>
<body>
    <div class="report-print-header no-screen-display">
        <?php if (file_exists($school_logo_path)): ?>
            <img src="<?php echo $school_logo_path; ?>" alt="شعار المدرسة" class="logo">
        <?php endif; ?>
        <h1>تقرير إجابات الطالب في التسميع/الامتحان</h1>
        <p class="subtitle">اسم الطالب: <?php echo $student_info_for_print; ?></p>
        <p class="subtitle">التسميع/الامتحان: <?php echo $recitation_details ? htmlspecialchars($recitation_details['title']) : 'غير محدد'; ?> - التاريخ: <?php echo $recitation_details ? htmlspecialchars($recitation_details['recitation_date']) : 'غير محدد'; ?></p>
        <p class="subtitle">تاريخ الطباعة: <?php echo date('Y-m-d H:i'); ?></p>
    </div>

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
            <li><a href="reports.php" class="active"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="leaderboard.php"><i class="fas fa-trophy"></i> لوحة الشرف</a></li>
            <li><a href="transfer_student.php"><i class="fas fa-exchange-alt"></i> نقل الطلاب</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>
    <div class="main-content">
        <div class="header">
            <h1>إجابات الطالب في التسميع</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role']) && $_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>
        <?php if (!empty($message)): ?>
            <div class="flash-message <?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        <div class="form-container no-print">
            <h2>اختر الطالب والتسميع</h2>
            <?php if (!empty($error_message)): ?>
                <div class="error-message"><?php echo $error_message; ?></div>
            <?php endif; ?>
            <form action="" method="post">
                <div class="form-group">
                    <label>طريقة إدخال الطالب:</label>
                    <div class="input-method-selector">
                        <label for="input_method_dropdown">
                            <input type="radio" id="input_method_dropdown" name="student_input_method" value="dropdown" <?php echo ($input_method === 'dropdown') ? 'checked' : ''; ?>>
                            اختيار من قائمة
                        </label>
                        <label for="input_method_code">
                            <input type="radio" id="input_method_code" name="student_input_method" value="code" <?php echo ($input_method === 'code') ? 'checked' : ''; ?>>
                            إدخال الكود
                        </label>
                    </div>
                </div>
                <div id="student_dropdown_inputs" style="display: <?php echo ($input_method === 'dropdown') ? 'block' : 'none'; ?>;">
                    <div class="form-group">
                        <label for="student_id_dropdown">اختر الطالب:</label>
                        <select id="student_id_dropdown" name="student_id_dropdown">
                            <option value="">-- اختر طالب --</option>
                            <?php foreach ($students as $student_item): ?>
                                <option value="<?php echo htmlspecialchars($student_item['id']); ?>"
                                    <?php echo ($selected_student_identifier == $student_item['id'] && $input_method === 'dropdown') ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($student_item['name'] . ' (' . $student_item['student_code'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div id="student_code_inputs" style="display: <?php echo ($input_method === 'code') ? 'block' : 'none'; ?>;">
                    <div class="form-group">
                        <label for="student_code_input">كود الطالب:</label>
                        <input type="text" id="student_code_input" name="student_code_input" placeholder="أدخل كود الطالب"
                            value="<?php echo ($input_method === 'code' && !empty($selected_student_identifier)) ? htmlspecialchars($selected_student_identifier) : ''; ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label for="recitation_id">اختر التسميع/الامتحان:</label>
                    <select id="recitation_id" name="recitation_id">
                        <option value="">-- اختر تسميع/امتحان --</option>
                        <?php foreach ($recitations as $recitation_item): ?>
                            <option value="<?php echo htmlspecialchars($recitation_item['id']); ?>"
                                <?php echo ($selected_recitation_id == $recitation_item['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($recitation_item['title'] . ' بتاريخ ' . $recitation_item['recitation_date']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn-submit"><i class="fas fa-eye"></i> عرض الإجابات</button>
                    <?php if (!empty($student_answers)): ?>
                        <button type="button" class="btn-print" onclick="window.print()"><i class="fas fa-print"></i> طباعة الإجابات</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        <?php if (!empty($student_answers)): ?>
        <div class="report-display-container">
            <h2 class="no-print">
                إجابات الطالب: <?php echo $student_info_for_print; ?>
                <br>
                التسميع/الامتحان: <?php echo $recitation_details ? htmlspecialchars($recitation_details['title']) : 'غير محدد'; ?>
            </h2>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>السؤال</th>
                        <th>إجابة الطالب</th>
                        <th>هل الإجابة صحيحة؟</th>
                        <th>الدرجة المكتسبة</th>
                        <th>الدرجة الكلية للسؤال</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $total_score_obtained = 0;
                    $total_max_score = 0;
                    foreach ($student_answers as $answer):
                        $total_score_obtained += $answer['score_earned'];
                        $total_max_score += $answer['max_question_score'];
                    ?>
                    <tr>
                        <td><?php echo nl2br(htmlspecialchars($answer['question_text'])); ?></td>
                        <td>
                            <?php
                                if (!empty($answer['student_chosen_answer_text'])) {
                                    echo htmlspecialchars($answer['student_chosen_answer_text']);
                                } else {
                                    echo "لم يتم تحديد إجابة (اختيارية)";
                                }
                            ?>
                        </td>
                        <td><?php echo $answer['is_correct'] ? '<span class="correct">نعم</span>' : '<span class="incorrect">لا</span>'; ?></td>
                        <td><?php echo htmlspecialchars($answer['score_earned']); ?></td>
                        <td><?php echo htmlspecialchars($answer['max_question_score']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="3">الدرجة الكلية للتسميع:</th>
                        <td><?php echo $total_score_obtained; ?></td>
                        <td><?php echo $total_max_score; ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>
        <?php include 'footer.php'; ?>
    </div>
    <script>
        $(document).ready(function() {
            function toggleStudentInputMethod() {
                var selectedMethod = $('input[name="student_input_method"]:checked').val();
                if (selectedMethod === 'dropdown') {
                    $('#student_dropdown_inputs').show();
                    $('#student_code_inputs').hide();
                    $('#student_code_input').val('');
                } else if (selectedMethod === 'code') {
                    $('#student_dropdown_inputs').hide();
                    $('#student_code_inputs').show();
                    $('#student_id_dropdown').val('');
                }
            }
            $('input[name="student_input_method"]').on('change', toggleStudentInputMethod);
            toggleStudentInputMethod();
        });
    </script>
</body>
</html>