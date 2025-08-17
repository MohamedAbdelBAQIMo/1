<?php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';
redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);

if (!isset($user_features['advanced_academic_reports']) || $user_features['advanced_academic_reports'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى كشوف درجات التسميع/الامتحان. هذه الميزة متاحة في باقة Professional.";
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
}
// ---------------------------------------------

$selected_class_id = isset($_POST['class_id']) ? sanitizeInput($_POST['class_id']) : '';
$selected_exam_name = isset($_POST['exam_name']) ? sanitizeInput($_POST['exam_name']) : '';
$report_results = [];

$classes = [];
$sql_classes = "SELECT id, class_name, class_code FROM classes";
$params_classes = [];
$param_types_classes = "";
if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_classes .= " WHERE teacher_id = ?";
    $params_classes[] = $target_teacher_profile_id;
    $param_types_classes .= "i";
} elseif (!$is_admin && $target_teacher_profile_id === null) {
    $sql_classes .= " WHERE 1 = 0";
}
$sql_classes .= " ORDER BY class_name ASC";
$stmt_classes = $conn->prepare($sql_classes);
if ($stmt_classes) {
    if (!empty($params_classes)) {
        $stmt_classes->bind_param($param_types_classes, ...$params_classes);
    }
    $stmt_classes->execute();
    $classes_query = $stmt_classes->get_result();
    while ($row = $classes_query->fetch_assoc()) {
        $classes[] = $row;
    }
    $stmt_classes->close();
} else {
    $error_message .= "خطأ في جلب الفصول: " . $conn->error . "<br>";
}

$exam_names = [];
$sql_exams = "SELECT DISTINCT g.exam_name FROM grades g JOIN students s ON g.student_id = s.id";
$params_exams = [];
$param_types_exams = "";

// A class is selected, filter exams by that class
if (!empty($selected_class_id) && $selected_class_id !== 'all') {
    $sql_exams .= " WHERE s.class_id = ?";
    $params_exams[] = $selected_class_id;
    $param_types_exams .= "i";
}
// Apply teacher filter if not admin
if (!$is_admin && $target_teacher_profile_id !== null) {
    // If class filter is already there, append with AND
    if (strpos($sql_exams, 'WHERE') !== false) {
        $sql_exams .= " AND s.teacher_id = ?";
    } else {
        $sql_exams .= " WHERE s.teacher_id = ?";
    }
    $params_exams[] = $target_teacher_profile_id;
    $param_types_exams .= "i";
} elseif (!$is_admin && $target_teacher_profile_id === null) {
    $sql_exams .= " WHERE 1 = 0";
}

$sql_exams .= " ORDER BY g.exam_name ASC";

$stmt_exams = $conn->prepare($sql_exams);
if ($stmt_exams) {
    if (!empty($params_exams)) {
        $bind_args = [$param_types_exams];
        foreach ($params_exams as $key => &$value) {
            $bind_args[] = &$params_exams[$key];
        }
        call_user_func_array([$stmt_exams, 'bind_param'], $bind_args);
    }
    $stmt_exams->execute();
    $exams_query = $stmt_exams->get_result();
    while ($row = $exams_query->fetch_assoc()) {
        $exam_names[] = $row['exam_name'];
    }
    $stmt_exams->close();
} else {
    $error_message .= "خطأ في جلب أسماء الامتحانات: " . $conn->error . "<br>";
}


if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $selected_class_id = sanitizeInput($_POST['class_id'] ?? '');
    $selected_exam_name = sanitizeInput($_POST['exam_name'] ?? '');

    if (empty($selected_class_id) || empty($selected_exam_name)) {
        $error_message = "الرجاء اختيار المجموعة واسم التسميع/الامتحان لعرض التقرير.";
    } else {
        $is_class_authorized = false;
        foreach ($classes as $class_item) {
            if ($class_item['id'] == $selected_class_id) {
                $is_class_authorized = true;
                break;
            }
        }
        if (!$is_admin && !$is_class_authorized) {
            $error_message = "ليس لديك صلاحية للوصول إلى هذا الفصل.";
        } else {
            $sql_report = "
                SELECT
                    s.name AS student_name,
                    s.student_code,
                    g.grade,
                    g.max_grade,
                    g.notes,
                    t.name AS teacher_name
                FROM
                    grades g
                JOIN
                    students s ON g.student_id = s.id
                LEFT JOIN
                    classes c ON s.class_id = c.id
                LEFT JOIN
                    teachers t ON s.teacher_id = t.id
                WHERE
                    s.class_id = ? AND g.exam_name = ?
            ";
            $params_report = [$selected_class_id, $selected_exam_name];
            $param_types_report = "is";

            if (!$is_admin && $target_teacher_profile_id !== null) {
                $sql_report .= " AND s.teacher_id = ?";
                $params_report[] = $target_teacher_profile_id;
                $param_types_report .= "i";
            }

            $sql_report .= " ORDER BY s.name ASC";
            
            $stmt = $conn->prepare($sql_report);

            if ($stmt) {
                $bind_args_report = [$param_types_report];
                foreach ($params_report as $key => &$value) {
                    $bind_args_report[] = &$params_report[$key];
                }
                call_user_func_array([$stmt, 'bind_param'], $bind_args_report);
                
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows > 0) {
                    while ($row = $result->fetch_assoc()) {
                        $report_results[] = $row;
                    }
                    $message = "تم عرض كشف درجات المجموعة بنجاح.";
                    $message_type = "success";
                    $class_name_for_log = '';
                    foreach ($classes as $class) {
                        if ($class['id'] == $selected_class_id) {
                            $class_name_for_log = $class['class_name'];
                            break;
                        }
                    }
                    logActivity($conn, 'recitation_grades_report_view', "عرض كشف درجات للمجموعة '$class_name_for_log' في '$selected_exam_name'.");

                } else {
                    $message = "لا توجد درجات مسجلة لهذه المجموعة في هذا التسميع/الامتحان.";
                    $message_type = "info";
                }
                $stmt->close();
            } else {
                $error_message = "خطأ في تحضير الاستعلام: " . $conn->error;
            }
        }
    }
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
    <title>كشف درجات التسميع/الامتحان - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <link rel="stylesheet" href="css_local/print.css" media="print">
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            background: linear-gradient(-45deg, #1A1A1A, #121212, #1A1A1A, #1E2838);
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
            color: #A0A0A0;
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
        .form-group select {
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
        .form-group select:focus {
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
            <li><a href="reports.php" class="active"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <li><a href="leaderboard.php"><i class="fas fa-trophy"></i> جدول الترتيب</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> الإشعارات</a></li>
            <li><a href="ai_assistant.php"><i class="fas fa-magic"></i> المساعد الذكي</a></li>
            <li><a href="print_student_cards.php"><i class="fas fa-id-card"></i> طباعة أكواد الطلاب</a></li>
            <li><a href="add_warning.php"><i class="fas fa-exclamation-triangle"></i> إضافة ملاحظة/إنذار</a></li>
            <li><a href="add_communication.php"><i class="fas fa-comments"></i> سجل تواصل ولي الأمر</a></li>
            <li><a href="manage_recitations.php"><i class="fas fa-book-reader"></i> إدارة التسميعات</a></li>
            <li><a href="add_edit_recitation.php"><i class="fas fa-plus-square"></i> إضافة تسميعة جديدة</a></li>
            <li><a href="correct_recitation.php"><i class="fas fa-check-double"></i> تصحيح التسميعات</a></li>
            <li><a href="daily_financial_report.php"><i class="fas fa-file-invoice-dollar"></i> تقرير مالي يومي</a></li>
            <li><a href="daily_comprehensive_report.php" class="active"><i class="fas fa-chart-pie"></i> تقرير يومي شامل</a></li> 

            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout_processing.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>كشف درجات التسميع/الامتحان</h1>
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
        <div class="form-container no-print"> <h2>اختر الفلاتر لعرض التقرير</h2>
            <?php if (!empty($error_message)): ?>
                <div class="error-message"><?php echo $error_message; ?></div>
            <?php endif; ?>
            <form action="" method="post">
                <div class="form-group">
                    <label for="class_id">اختر المجموعة (الفصل):</label>
                    <select id="class_id" name="class_id">
                        <option value="">-- اختر مجموعة --</option>
                        <?php foreach ($classes as $class_item): ?>
                            <option value="<?php echo htmlspecialchars($class_item['id']); ?>"
                                <?php echo ($selected_class_id == $class_item['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class_item['class_name'] . ' (' . $class_item['class_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="exam_name">اختر التسميع/الامتحان:</label>
                    <select id="exam_name" name="exam_name">
                        <option value="">-- اختر تسميع/امتحان --</option>
                        <?php foreach ($exam_names as $exam): ?>
                            <option value="<?php echo htmlspecialchars($exam); ?>"
                                <?php echo ($selected_exam_name == $exam) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($exam); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn-submit"><i class="fas fa-file-alt"></i> عرض التقرير</button>
                    <?php if (!empty($report_results)): ?>
                        <button type="button" class="btn-print" onclick="window.print()"><i class="fas fa-print"></i> طباعة التقرير</button>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <?php if (!empty($report_results)): ?>
        <div class="report-display-container">
            <h2 class="print-title">
                كشف درجات المجموعة:
                <?php
                $current_class_name = '';
                foreach ($classes as $class) {
                    if ($class['id'] == $selected_class_id) {
                        $current_class_name = $class['class_name'] . ' (' . $class['class_code'] . ')';
                        break;
                    }
                }
                echo htmlspecialchars($current_class_name);
                ?>
                <br>
                التسميع/الامتحان: <?php echo htmlspecialchars($selected_exam_name); ?>
                <br>
                <small style="font-size: 14pt; color: #666;">تاريخ الطباعة: <?php echo date('Y-m-d H:i'); ?></small>
            </h2>

            <h2 class="no-print">
                كشف درجات المجموعة:
                <?php
                echo htmlspecialchars($current_class_name);
                ?>
                <br>
                التسميع/الامتحان: <?php echo htmlspecialchars($selected_exam_name); ?>
            </h2>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>اسم الطالب</th>
                        <th>كود الطالب</th>
                        <th>الدرجة</th>
                        <th>الدرجة الكلية</th>
                        <th>ملاحظات</th>
                        <th>المعلم المسؤول</th> </tr>
                </thead>
                <tbody>
                    <?php foreach ($report_results as $student_grade): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($student_grade['student_name']); ?></td>
                        <td><?php echo htmlspecialchars($student_grade['student_code']); ?></td>
                        <td><?php echo htmlspecialchars($student_grade['grade']); ?></td>
                        <td><?php echo htmlspecialchars($student_grade['max_grade']); ?></td>
                        <td><?php echo htmlspecialchars($student_grade['notes'] ?: 'لا يوجد'); ?></td>
                        <td><?php echo htmlspecialchars($student_grade['teacher_name'] ?? 'غير محدد'); ?></td> </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php include 'footer.php'; ?>
    </div>
</body>
</html>