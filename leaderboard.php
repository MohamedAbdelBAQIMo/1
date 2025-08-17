<?php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);

if (!isset($user_features['points_rewards_contests']) || $user_features['points_rewards_contests'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى لوحة الشرف ونظام النقاط. هذه الميزة متاحة في باقة Professional.";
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
if (!$is_admin && $target_teacher_profile_id === null) {
    $_SESSION['message'] = "حسابك غير مرتبط بملف معلم. لا يمكنك عرض لوحة الشرف.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}
// ---------------------------------------------

$classes_for_filter = [];
$sql_classes_filter = "SELECT id, class_name, class_code FROM classes";
$params_classes = [];
$param_types_classes = '';
if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_classes_filter .= " WHERE teacher_id = ?";
    $params_classes[] = $target_teacher_profile_id;
    $param_types_classes .= "i";
}
$sql_classes_filter .= " ORDER BY class_name ASC";
$stmt_classes = $conn->prepare($sql_classes_filter);
if ($stmt_classes) {
    if (!empty($params_classes)) {
        $stmt_classes->bind_param($param_types_classes, ...$params_classes);
    }
    $stmt_classes->execute();
    $classes_result_query = $stmt_classes->get_result();
    while ($row = $classes_result_query->fetch_assoc()) {
        $classes_for_filter[] = $row;
    }
    $stmt_classes->close();
}


$selected_class_id = isset($_GET['class_filter']) ? sanitizeInput($_GET['class_filter']) : 'all';
$selected_gender = isset($_GET['gender_filter']) ? sanitizeInput($_GET['gender_filter']) : 'all';
$filter_period = isset($_GET['period_filter']) ? sanitizeInput($_GET['period_filter']) : 'all';
$start_date = isset($_GET['start_date']) ? sanitizeInput($_GET['start_date']) : '';
$end_date = isset($_GET['end_date']) ? sanitizeInput($_GET['end_date']) : '';

if (empty($start_date) || empty($end_date)) {
    if ($filter_period == 'this_week') {
        $start_date = date('Y-m-d', strtotime('last Sunday'));
        $end_date = date('Y-m-d', strtotime('this Saturday'));
    } elseif ($filter_period == 'this_month') {
        $start_date = date('Y-m-01');
        $end_date = date('Y-m-t');
    } else {
        $start_date = date('Y-m-d', strtotime('-1 year'));
        $end_date = date('Y-m-d');
    }
}


$sql = "SELECT
            s.id,
            s.name,
            s.student_code,
            s.gender,
            c.class_name,
            s.is_fees_paid,
            s.total_points,
            (SELECT COALESCE(SUM(g.grade), 0) FROM grades g WHERE g.student_id = s.id AND g.grade_date BETWEEN ? AND ?) AS total_grade,
            (SELECT COALESCE(SUM(g.max_grade), 0) FROM grades g WHERE g.student_id = s.id AND g.grade_date BETWEEN ? AND ?) AS total_max_grade,
            (SELECT COUNT(*) FROM attendance a WHERE a.student_id = s.id AND a.attendance_date BETWEEN ? AND ?) AS total_attendance_records,
            (SELECT COUNT(*) FROM attendance a WHERE a.student_id = s.id AND a.status = 'present' AND a.attendance_date BETWEEN ? AND ?) AS total_present
        FROM students s
        LEFT JOIN classes c ON s.class_id = c.id
        WHERE 1=1";

$params = [$start_date, $end_date, $start_date, $end_date, $start_date, $end_date, $start_date, $end_date];
$param_types = "ssssssss";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql .= " AND s.teacher_id = ?";
    $params[] = $target_teacher_profile_id;
    $param_types .= "i";
}

if ($selected_class_id !== 'all' && !empty($selected_class_id)) {
    $sql .= " AND s.class_id = ?";
    $params[] = $selected_class_id;
    $param_types .= "i";
}

if ($selected_gender !== 'all' && !empty($selected_gender)) {
    $sql .= " AND s.gender = ?";
    $params[] = $selected_gender;
    $param_types .= "s";
}


$sql .= " GROUP BY s.id, s.name, s.student_code, s.gender, c.class_name, s.is_fees_paid, s.total_points
          ORDER BY s.name ASC";

$stmt = $conn->prepare($sql);
if ($stmt) {
    $bind_args = [$param_types];
    foreach ($params as $key => &$value) {
        $bind_args[] = &$params[$key];
    }
    call_user_func_array([$stmt, 'bind_param'], $bind_args);
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    error_log("Failed to prepare leaderboard query: " . $conn->error);
    $result = null;
}

$all_students_data = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $all_students_data[] = $row;
    }
}
if (isset($stmt)) {
    $stmt->close();
}


$leaderboard_students = [];
$max_leaderboard_score = 0;

foreach ($all_students_data as $student) {
    $avg_grade_percentage = ($student['total_max_grade'] > 0) ? ($student['total_grade'] / $student['total_max_grade'] * 100) : 0;
    
    $attendance_percentage = ($student['total_attendance_records'] > 0) ? ($student['total_present'] / $student['total_attendance_records']) * 100 : 0;
    $attendance_score = 0;
    if ($attendance_percentage >= 90) {
        $attendance_score = 10;
    } elseif ($attendance_percentage >= 75) {
        $attendance_score = 5;
    }
    $activity_points = $student['total_points'];
    $final_total_score = $avg_grade_percentage + $attendance_score + $activity_points;
    $leaderboard_students[] = [
        'id' => $student['id'],
        'name' => $student['name'],
        'student_code' => $student['student_code'],
        'gender' => $student['gender'],
        'class_name' => $student['class_name'],
        'avg_grade_percentage' => $avg_grade_percentage,
        'attendance_percentage' => $attendance_percentage,
        'is_fees_paid' => $student['is_fees_paid'],
        'activity_points' => $activity_points,
        'final_total_score' => $final_total_score
    ];

    if ($final_total_score > $max_leaderboard_score) {
        $max_leaderboard_score = $final_total_score;
    }
}

usort($leaderboard_students, function($a, $b) {
    return $b['final_total_score'] <=> $a['final_total_score'];
});

$display_leaderboard = $leaderboard_students;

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
    <title>لوحة الشرف - السكرتير الذكي</title>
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
        .leaderboard-section {
            background-color: #ffffff;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            margin-bottom: 40px;
            border: 1px solid #dcdfe4;
            transition: all 0.3s ease;
        }
        .leaderboard-section:hover {
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
        }
        .leaderboard-section h3 {
            color: #2c3e50;
            margin-top: 0;
            margin-bottom: 25px;
            border-bottom: 3px solid #e0e6ed;
            padding-bottom: 15px;
            font-size: 28px;
            font-weight: 800;
            display: flex;
            align-items: center;
            gap: 12px;
            line-height: 1.2;
        }
        .leaderboard-section h3 i {
            color: #fbc02d;
            font-size: 26px;
        }
        .leaderboard-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-top: 15px;
            border-radius: 10px;
            overflow: hidden;
        }
        .leaderboard-table th, .leaderboard-table td {
            padding: 18px;
            border-bottom: 1px solid #e0e6ed;
            text-align: right;
            font-size: 16px;
            color: #4a4a4a;
        }
        .leaderboard-table th {
            background-color: #eef2f6;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.1rem;
            border-top: 1px solid #e0e6ed;
        }
        .leaderboard-table tr:first-child th:first-child { border-top-right-radius: 10px; }
        .leaderboard-table tr:first-child th:last-child { border-top-left-radius: 10px; }
        .leaderboard-table tr:nth-child(even) {
            background-color: #fbfdff;
        }
        .leaderboard-table tr:hover {
            background-color: #eaf6ff;
        }
        .leaderboard-table .rank {
            font-weight: bold;
            font-size: 1.2em;
            color: #3498db;
        }
        .leaderboard-table .name-col {
            font-weight: 700;
            color: #2c3e50;
        }
        .leaderboard-table .score {
            font-weight: 800;
            color: #4CAF50;
            font-size: 1.1em;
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

        /* أنماط رسائل الفلاش المشتركة */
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
        .filter-section {
            background-color: #ffffff;
            padding: 20px 30px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
            border: 1px solid #e0e6ed;
            display: flex;
            align-items: center;
            gap: 20px;
        }
        .filter-section h3 {
            margin: 0;
            font-size: 22px;
            color: #2c3e50;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .filter-section h3 i {
            color: #fbc02d;
            font-size: 20px;
        }
        .filter-section form {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .filter-section label {
            font-weight: 600;
            color: #555;
            font-size: 1rem;
        }
        .filter-section select {
            padding: 10px 15px;
            border: 1px solid #ccc;
            border-radius: 8px;
            font-size: 1rem;
            min-width: 180px;
            background-color: #f8f8f8;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .filter-section select:focus {
            border-color: #3498db;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.2);
            outline: none;
        }

        /* أنماط تمييز الطلاب */
        .leaderboard-table .rank-top1 {
            background-color: #ffeb3b;
            font-weight: bolder;
            color: #c0392b;
            font-size: 1.4em;
            box-shadow: inset 0 0 10px rgba(255,193,7,0.5);
        }
        .leaderboard-table .rank-top3 {
            background-color: #c8e6c9;
            font-weight: bold;
            color: #2c3e50;
        }
        .leaderboard-table .rank-bottom10 {
            background-color: #ffebee;
            color: #e74c3c;
        }
        .leaderboard-table .rank-bottom3 {
            background-color: #f8d7da;
            font-weight: bolder;
            color: #dc3545;
        }
        .leaderboard-table tr.top-1-row { background-color: #fffacd; }
        .leaderboard-table tr.top-10-row { background-color: #e0f2f7; }
        .leaderboard-table tr.bottom-10-row { background-color: #f8d7da; }
        .leaderboard-table tr.bottom-3-row { background-color: #f5c6cb; }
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
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="leaderboard.php" class="active"><i class="fas fa-trophy"></i> لوحة الشرف</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>
    <div class="main-content">
        <div class="header">
            <h1>لوحة الشرف</h1>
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

        <div class="filter-section">
            <h3><i class="fas fa-filter"></i> تصفية لوحة الشرف</h3>
            <form action="leaderboard.php" method="GET">
                <label for="class_filter">تصفية حسب الفصل:</label>
                <select name="class_filter" id="class_filter">
                    <option value="all">كل الفصول</option>
                    <?php foreach ($classes_for_filter as $class): ?>
                        <option value="<?php echo htmlspecialchars($class['id']); ?>"
                            <?php echo ($selected_class_id == $class['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($class['class_name'] . ' (' . $class['class_code'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="gender_filter">تصفية حسب الجنس:</label>
                <select name="gender_filter" id="gender_filter">
                    <option value="all" <?php echo ($selected_gender == 'all') ? 'selected' : ''; ?>>الكل</option>
                    <option value="ذكر" <?php echo ($selected_gender == 'ذكر') ? 'selected' : ''; ?>>ذكر</option>
                    <option value="أنثى" <?php echo ($selected_gender == 'أنثى') ? 'selected' : ''; ?>>أنثى</option>
                </select>

                <label for="period_filter">الفترة الزمنية:</label>
                <select name="period_filter" id="period_filter">
                    <option value="all" <?php echo ($filter_period == 'all') ? 'selected' : ''; ?>>كل الأوقات</option>
                    <option value="this_month" <?php echo ($filter_period == 'this_month') ? 'selected' : ''; ?>>هذا الشهر</option>
                    <option value="this_week" <?php echo ($filter_period == 'this_week') ? 'selected' : ''; ?>>هذا الأسبوع</option>
                </select>

                <div class="flex items-center gap-2">
                    <label for="start_date">من:</label>
                    <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
                </div>
                <div class="flex items-center gap-2">
                    <label for="end_date">إلى:</label>
                    <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                </div>
                
                <button type="submit" class="bg-blue-500 hover:bg-blue-600 text-white font-bold py-2 px-4 rounded-lg shadow transition duration-200"><i class="fas fa-filter"></i> تطبيق الفلتر</button>
            </form>
        </div>
        <div class="leaderboard-section">
            <h3><i class="fas fa-award"></i> ترتيب الطلاب</h3>
            <?php if (!empty($display_leaderboard)): ?>
            <table class="leaderboard-table">
                <thead>
                    <tr>
                        <th>الترتيب</th>
                        <th>كود الطالب</th>
                        <th>اسم الطالب</th>
                        <th>الفصل</th>
                        <th>متوسط الدرجة (%)</th>
                        <th>نسبة الحضور (%)</th>
                        <th>حالة السداد</th>
                        <th>نقاط الأنشطة/الواجبات</th>
                        <th>النقاط الكلية (شاملة)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $rank = 1; ?>
                    <?php
                    $total_students = count($display_leaderboard);
                    foreach ($display_leaderboard as $index => $student):
                    ?>
                    <?php
                        $row_class = '';
                        $rank_cell_class = 'rank';
                        
                        if ($rank === 1) {
                            $row_class = 'top-1-row';
                            $rank_cell_class .= ' rank-top1';
                        }
                        elseif ($rank > ($total_students - 3) && $total_students >= 3) {
                            $row_class = 'bottom-3-row';
                            $rank_cell_class .= ' rank-bottom3';
                        }
                        elseif ($rank > ($total_students - 10) && $total_students >= 10) {
                            $row_class = 'bottom-10-row';
                            $rank_cell_class .= ' rank-bottom10';
                        }
                        elseif ($rank <= 10) {
                            $row_class = 'top-10-row';
                        }
                    ?>
                    <tr class="<?php echo $row_class; ?>">
                        <td class="<?php echo $rank_cell_class; ?>"><?php echo $rank++; ?></td>
                        <td><?php echo htmlspecialchars($student['student_code']); ?></td>
                        <td class="name-col"><?php echo htmlspecialchars($student['name']); ?></td>
                        <td><?php echo htmlspecialchars($student['class_name'] ? $student['class_name'] : 'غير محدد'); ?></td>
                        <td><?php echo number_format($student['avg_grade_percentage'], 2); ?>%</td>
                        <td><?php echo number_format($student['attendance_percentage'], 2); ?>%</td>
                        <td><?php echo $student['is_fees_paid'] ? '<span style="color: #28a745; font-weight: bold;">مسدد</span>' : '<span style="color: #e67e22; font-weight: bold;">غير مسدد</span>'; ?></td>
                        <td class="score"><?php echo htmlspecialchars($student['activity_points']); ?></td>
                        <td class="score"><?php echo number_format($student['final_total_score'], 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">لا توجد بيانات لعرض لوحة الشرف في الوقت الحالي. الرجاء إضافة طلاب ودرجات وسجلات حضور ونقاط الأنشطة.</p>
            <?php endif; ?>
        </div>
        <?php include 'footer.php'; ?>
    </div>
</body>
</html>