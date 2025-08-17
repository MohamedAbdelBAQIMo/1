<?php
// attendance_and_general_stats_report.php
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';
redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);

// التحقق من ميزة تقارير الحضور المتقدمة (advanced_attendance_reports)
if (!isset($user_features['advanced_attendance_reports']) || $user_features['advanced_attendance_reports'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى تقارير الحضور والإحصائيات العامة. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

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


// القيم الافتراضية للفلاتر
$selected_date_attendance = isset($_GET['attendance_date']) ? sanitizeInput($_GET['attendance_date']) : date('Y-m-d');


// ----------------------------------------------------
// إحصائيات عامة عن المركز (أو خاصة بالمعلم/السكرتير)
// ----------------------------------------------------
$total_students = 0;
$total_financial_dues_students = 0;
$total_teachers_count = 0;
$total_classes = 0;

$params_students = [];
$param_types_students = '';
$where_students = '';
$params_classes = [];
$param_types_classes = '';
$where_classes = '';
$params_teachers_count = [];
$param_types_teachers_count = '';
$where_teachers_count = '';


if (!$is_admin && $target_teacher_profile_id !== null) {
    $where_students = " WHERE s.teacher_id = ?";
    $params_students[] = $target_teacher_profile_id;
    $param_types_students .= "i";
    
    $where_classes = " WHERE c.teacher_id = ?";
    $params_classes[] = $target_teacher_profile_id;
    $param_types_classes .= "i";
    
    $where_teachers_count = " WHERE id = ?";
    $params_teachers_count[] = $target_teacher_profile_id;
    $param_types_teachers_count .= "i";
}

$sql_students_count = "SELECT COUNT(*) AS count FROM students s" . $where_students;
$stmt_students = $conn->prepare($sql_students_count);
if (!empty($params_students)) {
    $stmt_students->bind_param($param_types_students, ...$params_students);
}
$stmt_students->execute();
$total_students = $stmt_students->get_result()->fetch_assoc()['count'];
$stmt_students->close();

$sql_financial_dues_students = "SELECT COUNT(*) AS count FROM students s" . $where_students . " AND s.is_fees_paid = FALSE";
$stmt_financial_dues_students = $conn->prepare($sql_financial_dues_students);
if (!empty($params_students)) {
    $stmt_financial_dues_students->bind_param($param_types_students, ...$params_students);
}
$stmt_financial_dues_students->execute();
$total_financial_dues_students = $stmt_financial_dues_students->get_result()->fetch_assoc()['count'];
$stmt_financial_dues_students->close();

$sql_teachers_count = "SELECT COUNT(*) AS count FROM teachers" . $where_teachers_count;
$stmt_teachers_count = $conn->prepare($sql_teachers_count);
if (!empty($params_teachers_count)) {
    $stmt_teachers_count->bind_param($param_types_teachers_count, ...$params_teachers_count);
}
$stmt_teachers_count->execute();
$total_teachers_count = $stmt_teachers_count->get_result()->fetch_assoc()['count'];
$stmt_teachers_count->close();

$sql_classes_count = "SELECT COUNT(*) AS count FROM classes c" . $where_classes;
$stmt_total_classes = $conn->prepare($sql_classes_count);
if (!empty($params_classes)) {
    $stmt_total_classes->bind_param($param_types_classes, ...$params_classes);
}
$stmt_total_classes->execute();
$total_classes = $stmt_total_classes->get_result()->fetch_assoc()['count'];
$stmt_total_classes->close();


// ----------------------------------------------------
// توزيع الطلاب حسب الفصول/المراحل
// ----------------------------------------------------
$students_per_class = [];
$sql_students_per_class = "
    SELECT c.class_name, c.class_code, COUNT(s.id) AS student_count, t.name AS teacher_profile_name
    FROM classes c
    LEFT JOIN students s ON c.id = s.class_id
    LEFT JOIN teachers t ON c.teacher_id = t.id
";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_students_per_class .= " WHERE c.teacher_id = ?";
}

$sql_students_per_class .= " GROUP BY c.id, c.class_name, c.class_code, t.name ORDER BY c.class_name ASC";

$stmt_students_per_class = $conn->prepare($sql_students_per_class);
if ($stmt_students_per_class) {
    if (!$is_admin && $target_teacher_profile_id !== null) {
        $stmt_students_per_class->bind_param("i", $target_teacher_profile_id);
    }
    $stmt_students_per_class->execute();
    $result_students_per_class = $stmt_students_per_class->get_result();
    while ($row = $result_students_per_class->fetch_assoc()) {
        $students_per_class[] = $row;
    }
    $stmt_students_per_class->close();
}


// ----------------------------------------------------
// تحليل الحصص المجدولة (توزيع الحصص على الأسبوع)
// ----------------------------------------------------
$sessions_by_day = [];
$sql_sessions_by_day = "SELECT s.day_of_week, COUNT(s.id) AS sessions_count FROM sessions s JOIN classes c ON s.class_id = c.id";
$params_sessions_by_day = [];
$param_types_sessions_by_day = '';
if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_sessions_by_day .= " WHERE c.teacher_id = ?";
    $params_sessions_by_day[] = $target_teacher_profile_id;
    $param_types_sessions_by_day .= "i";
}
$sql_sessions_by_day .= " GROUP BY s.day_of_week ORDER BY FIELD(s.day_of_week, 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday')";
$stmt_sessions_by_day = $conn->prepare($sql_sessions_by_day);
if ($stmt_sessions_by_day) {
    if (!empty($params_sessions_by_day)) {
        $stmt_sessions_by_day->bind_param($param_types_sessions_by_day, ...$params_sessions_by_day);
    }
    $stmt_sessions_by_day->execute();
    $result_sessions_by_day = $stmt_sessions_by_day->get_result();
    while ($row = $result_sessions_by_day->fetch_assoc()) {
        $sessions_by_day[$row['day_of_week']] = $row['sessions_count'];
    }
    $stmt_sessions_by_day->close();
}

$days_of_week_ar = [
    'Sunday' => 'الأحد', 'Monday' => 'الاثنين', 'Tuesday' => 'الثلاثاء', 'Wednesday' => 'الأربعاء',
    'Thursday' => 'الخميس', 'Friday' => 'الجمعة', 'Saturday' => 'السبت'
];


// ----------------------------------------------------
// جلب بيانات الحضور اليومي لجميع الفصول في تاريخ محدد
// ----------------------------------------------------
$daily_attendance_by_class = [];
$sql_daily_attendance = "
    SELECT
        st.name AS student_name,
        st.student_code,
        c.class_name,
        c.class_code,
        a.status,
        a.notes,
        sess.start_time,
        sess.end_time,
        t.name AS teacher_name
    FROM attendance a
    JOIN students st ON a.student_id = st.id
    JOIN sessions sess ON a.session_id = sess.id
    LEFT JOIN classes c ON st.class_id = c.id
    LEFT JOIN teachers t ON st.teacher_id = t.id
    WHERE a.attendance_date = ?
";
$params_daily_attendance = [$selected_date_attendance];
$types_daily_attendance = "s";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_daily_attendance .= " AND c.teacher_id = ?";
    $params_daily_attendance[] = $target_teacher_profile_id;
    $types_daily_attendance .= "i";
}

$sql_daily_attendance .= " ORDER BY c.class_name ASC, st.name ASC, sess.start_time ASC";

$stmt_daily_attendance = $conn->prepare($sql_daily_attendance);
if ($stmt_daily_attendance) {
    $bind_args = [$types_daily_attendance];
    foreach ($params_daily_attendance as $key => &$value) {
        $bind_args[] = &$params_daily_attendance[$key];
    }
    call_user_func_array([$stmt_daily_attendance, 'bind_param'], $bind_args);
    $stmt_daily_attendance->execute();
    $result_daily_attendance = $stmt_daily_attendance->get_result();
    $daily_attendance_by_class = [];
    while ($row = $result_daily_attendance->fetch_assoc()) {
        $class_identifier = $row['class_name'] . ' (' . $row['class_code'] . ')';
        if (!isset($daily_attendance_by_class[$class_identifier])) {
            $daily_attendance_by_class[$class_identifier] = [];
        }
        $daily_attendance_by_class[$class_identifier][] = $row;
    }
    $stmt_daily_attendance->close();
} else {
    error_log("SQL Prepare Error (daily_attendance): " . $conn->error);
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
    <title>تقارير الحضور والإحصائيات العامة - السكرتير الذكي</title>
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
        .report-section {
            background-color: #ffffff;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
            margin-bottom: 40px;
            border: 1px solid #dcdfe4;
        }
        .report-section h3 {
            color: #34495e;
            margin-top: 0;
            margin-bottom: 35px;
            font-size: 36px;
            font-weight: 800;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.1);
            letter-spacing: 0.5px;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
        }
        .report-section h3 i {
            color: #fbc02d;
            font-size: 1.2em;
        }
        .filter-section {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            align-items: flex-end;
            border: 1px solid #e0e6ed;
        }
        .filter-group {
            flex: 1;
            min-width: 180px;
        }
        .filter-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2c3e50;
            font-size: 1.05rem;
        }
        .filter-section input[type="date"],
        .filter-section button {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ced4da;
            border-radius: 8px;
            font-size: 16px;
            box-sizing: border-box;
            background-color: #fcfcfc;
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.06);
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .filter-section input[type="date"]:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 3px rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .filter-section button {
            background: linear-gradient(to right, #4CAF50, #8BC34A);
            color: white;
            border: none;
            cursor: pointer;
            transition: background-color 0.3s ease, transform 0.2s ease, box-shadow 0.3s ease;
            font-size: 17px;
            font-weight: 700;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }
        .filter-section button:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50);
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.15);
        }
        .summary-cards-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 25px;
            margin-bottom: 25px;
        }
        .summary-card {
            background-color: #f8f9fa;
            border: 1px solid #e0e6ed;
            padding: 25px;
            border-radius: 12px;
            text-align: center;
            font-size: 18px;
            color: #2c3e50;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .summary-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
        .summary-card i {
            font-size: 2.5em;
            margin-bottom: 10px;
            color: #fbc02d;
        }
        .summary-card .value {
            font-size: 42px;
            font-weight: 900;
            margin-top: 8px;
            color: #4CAF50;
            line-height: 1.2;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.1);
        }
        .summary-card.yellow {
            background-color: #fffde7;
            border-color: #fff9c4;
            color: #856404;
        }
        .summary-card.yellow i, .summary-card.yellow .value { color: #fbc02d; }
        .summary-card.orange {
            background-color: #fff3e0;
            border-color: #ffcc80;
            color: #e65100;
        }
        .summary-card.orange i, .summary-card.orange .value { color: #ff9800; }
        .summary-card.green {
            background-color: #e8f5e9;
            border-color: #a8e6a8;
            color: #155724;
        }
        .summary-card.green i, .summary-card.green .value { color: #28a745; }
        .summary-card.blue {
            background-color: #e3f2fd;
            border-color: #a8d9f5;
            color: #3498db;
        }
        .summary-card.blue i, .summary-card.blue .value { color: #2196f3; }
        .summary-card.purple {
            background-color: #f3e5f5;
            border-color: #e1bee7;
            color: #6a1b9a;
        }
        .summary-card.purple i, .summary-card.purple .value { color: #9c27b0; }
        .summary-card.gray {
            background-color: #eceff1;
            border-color: #cfd8dc;
            color: #455a64;
        }
        .summary-card.gray i, .summary-card.gray .value { color: #78909c; }
        .attendance-table-per-class {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 25px;
            border: 1px solid #dcdfe4;
            overflow-x: auto;
        }
        .attendance-table-per-class h4 {
            color: #2c3e50;
            margin-top: 0;
            margin-bottom: 20px;
            font-size: 24px;
            font-weight: 700;
            border-bottom: 2px dashed #aebac9;
            padding-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .attendance-table-per-class h4 i {
            color: #fbc02d;
            font-size: 1em;
        }
        .attendance-table-per-class table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-top: 20px;
            border-radius: 10px;
            overflow: hidden;
            min-width: 700px;
        }
        .attendance-table-per-class th, .attendance-table-per-class td {
            padding: 18px;
            border-bottom: 1px solid #e0e6ed;
            text-align: right;
            font-size: 16px;
            color: #4a4a4a;
        }
        .attendance-table-per-class th {
            background-color: #eef2f6;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.05rem;
            border-top: 1px solid #e0e6ed;
        }
        .attendance-table-per-class table tr:first-child th:first-child { border-top-right-radius: 10px; }
        .attendance-table-per-class table tr:first-child th:last-child { border-top-left-radius: 10px; }
        .attendance-table-per-class table tr:last-child td:first-child { border-bottom-right-radius: 10px; }
        .attendance-table-per-class table tr:last-child td:last-child { border-bottom-left-radius: 10px; }
        .attendance-table-per-class tr:nth-child(even) {
            background-color: #fbfdff;
        }
        .attendance-table-per-class tr:hover {
            background-color: #eaf6ff;
        }
        .attendance-table-per-class .status-present {
            background-color: #d4edda;
            color: #155724;
            font-weight: bold;
            border-radius: 5px;
            padding: 5px 8px;
            display: inline-block;
        }
        .attendance-table-per-class .status-absent {
            background-color: #f8d7da;
            color: #721c24;
            font-weight: bold;
            border-radius: 5px;
            padding: 5px 8px;
            display: inline-block;
        }
        .attendance-table-per-class .status-late {
            background-color: #fff3cd;
            color: #856404;
            font-weight: bold;
            border-radius: 5px;
            padding: 5px 8px;
            display: inline-block;
        }
        .no-data {
            text-align: center;
            padding: 40px;
            font-size: 20px;
            color: #a0a0a0;
            background-color: #ffffff;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            border: 1px solid #dcdfe4;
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
            <li><a href="classes.php"><i class="fas fa-users-class"></i> المجموعات</a></li>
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
            <h1>تقارير الحضور والإحصائيات العامة</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role_name']) ? $_SESSION['role_name'] : ($current_user_role == 'admin' ? 'مدير' : 'مستخدم عادي')); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>
        <div class="report-filters">
            <form method="GET" action="">
                <div class="filter-group">
                    <label for="attendance_date"><i class="fas fa-calendar-day"></i> اختر تاريخ:</label>
                    <input type="date" id="attendance_date" name="attendance_date" value="<?php echo htmlspecialchars($selected_date_attendance); ?>">
                </div>
                <div class="filter-group">
                    <button type="submit"><i class="fas fa-search"></i> عرض حضور هذا اليوم</button>
                </div>
            </form>
        </div>
        <div class="report-section">
            <h3><i class="fas fa-chart-pie"></i> إحصائيات عامة عن المركز
            <?php if (isTeacher() || isSecretary()): ?>
                (بياناتك الشخصية)
            <?php endif; ?>
            </h3>
            <div class="summary-cards-row">
                <div class="summary-card yellow">
                    <i class="fas fa-user-graduate"></i> إجمالي الطلاب: <div class="value"><?php echo $total_students; ?></div>
                </div>
                <div class="summary-card orange">
                    <i class="fas fa-money-bill-wave"></i> طلاب مطلوب منهم دفع: <div class="value"><?php echo $total_financial_dues_students; ?></div>
                </div>
                <div class="summary-card green">
                    <i class="fas fa-chalkboard-teacher"></i> إجمالي المعلمين: <div class="value"><?php echo $total_teachers_count; ?></div>
                </div>
                <div class="summary-card blue">
                    <i class="fas fa-users-class"></i> إجمالي الفصول: <div class="value"><?php echo $total_classes; ?></div>
                </div>
            </div>
        </div>
        <div class="report-section">
            <h3><i class="fas fa-sitemap"></i> توزيع الطلاب حسب الفصول</h3>
            <?php if (!empty($students_per_class)): ?>
            <div class="summary-cards-row">
                <?php foreach ($students_per_class as $class_dist): ?>
                    <div class="summary-card purple">
                        <i class="fas fa-school"></i> <?php echo htmlspecialchars($class_dist['class_name'] . ' (' . $class_dist['class_code'] . ')'); ?>
                        <p style="font-size: 0.9em; margin-top: 5px; margin-bottom: 0;">المعلم: <?php echo htmlspecialchars($class_dist['teacher_profile_name'] ?? ($class_dist['teacher_username'] ?? 'غير محدد')); ?></p> <div class="value"><?php echo $class_dist['student_count']; ?> طالب</div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
                <p class="no-data">لا توجد فصول أو طلاب لعرض التوزيع.</p>
            <?php endif; ?>
        </div>
        <div class="report-section">
            <h3><i class="fas fa-calendar-alt"></i> تحليل الحصص المجدولة حسب اليوم</h3>
            <?php if (!empty($sessions_by_day)): ?>
            <div class="summary-cards-row">
                <?php foreach ($days_of_week_ar as $en_day => $ar_day): ?>
                    <div class="summary-card gray">
                        <i class="fas fa-calendar-day"></i> <?php echo htmlspecialchars($ar_day); ?>:
                        <div class="value"><?php echo $sessions_by_day[$en_day] ?? 0; ?> حصة</div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
                <p class="no-data">لا توجد حصص مجدولة لعرض التحليل.</p>
            <?php endif; ?>
        </div>
        <div class="report-section">
            <h3><i class="fas fa-clipboard-list"></i> تقرير الحضور اليومي (تاريخ: <?php echo htmlspecialchars($selected_date_attendance); ?>)</h3>
            <div class="filter-section" style="box-shadow: none; margin-bottom: 15px; padding: 0;">
                <form method="GET" action="">
                    <div class="filter-group">
                        <label for="attendance_date"><i class="fas fa-calendar-day"></i> اختر تاريخ:</label>
                        <input type="date" id="attendance_date" name="attendance_date" value="<?php echo htmlspecialchars($selected_date_attendance); ?>">
                    </div>
                    <div class="filter-group">
                        <button type="submit"><i class="fas fa-search"></i> عرض حضور هذا اليوم</button>
                    </div>
                </form>
            </div>
            <?php if (!empty($daily_attendance_by_class)): ?>
                <?php foreach ($daily_attendance_by_class as $class_name => $students_attendance): ?>
                    <div class="attendance-table-per-class">
                        <h4><i class="fas fa-chalkboard"></i> الفصل: <?php echo htmlspecialchars($class_name); ?></h4>
                        <table>
                            <thead>
                                <tr>
                                    <th>اسم الطالب</th>
                                    <th>كود الطالب</th>
                                    <th>المعلم المسؤول</th> <th>وقت الحصة</th>
                                    <th>الحالة</th>
                                    <th>ملاحظات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students_attendance as $record): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($record['student_name']); ?></td>
                                        <td><?php echo htmlspecialchars($record['student_code']); ?></td>
                                        <td><?php echo htmlspecialchars($record['teacher_name'] ?? 'غير محدد'); ?></td> <td><?php echo date("h:i A", strtotime($record['start_time'])) . ' - ' . date("h:i A", strtotime($record['end_time'])); ?></td>
                                        <td>
                                            <?php
                                            $status_class = '';
                                            $display_status = '';
                                            if ($record['status'] == 'present') { $status_class = 'status-present'; $display_status = 'حاضر'; }
                                            elseif ($record['status'] == 'absent') { $status_class = 'status-absent'; $display_status = 'غائب'; }
                                            elseif ($record['status'] == 'late') { $status_class = 'status-late'; $display_status = 'متأخر'; }
                                            ?>
                                            <span class="<?php echo $status_class; ?>"><?php echo $display_status; ?></span>
                                        </td>
                                        <td><?php echo htmlspecialchars($record['notes']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="no-data">لا توجد سجلات حضور لهذا اليوم (<?php echo htmlspecialchars($selected_date_attendance); ?>).</p>
            <?php endif; ?>
        </div>
        <div class="footer">
            <p>&copy; <?php echo date('Y'); ?> السكرتير الذكي. جميع الحقوق محفوظة.</p>
        </div>
    </div>
</body>
</html>
