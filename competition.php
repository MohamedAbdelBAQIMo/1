<?php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';
redirectIfNotLoggedIn();

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$user_id = $_SESSION['user_id'];

// التحقق من ميزات الاشتراك (افتراضاً أن هذه الميزة تتطلب باقة معينة)
$user_features = getUserSubscriptionFeatures($conn);
if (!isset($user_features['points_rewards_contests']) || $user_features['points_rewards_contests'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى لوحة الشرف. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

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


$ranking_report_results = [];
$start_date = isset($_GET['start_date']) ? sanitizeInput($_GET['start_date']) : date('Y-m-d', strtotime('last Sunday'));
$end_date = isset($_GET['end_date']) ? sanitizeInput($_GET['end_date']) : date('Y-m-d');


// استعلام SQL المصحح لجمع نقاط الطلاب من جداول مختلفة
// يجمع درجات الامتحانات من جدول grades ونقاط الواجبات من جدول student_homework_submissions
$sql_ranking = "
    SELECT
        s.id,
        s.name AS student_name,
        s.student_code,
        s.gender,
        c.class_name,
        s.is_fees_paid,
        COALESCE(SUM(g.grade), 0) AS exam_points,
        COALESCE(SUM(shs.points_awarded), 0) AS homework_points,
        (COALESCE(SUM(g.grade), 0) + COALESCE(SUM(shs.points_awarded), 0)) AS total_points
    FROM
        students s
    LEFT JOIN classes c ON s.class_id = c.id
    LEFT JOIN grades g ON s.id = g.student_id AND g.grade_date BETWEEN ? AND ?
    LEFT JOIN student_homework_submissions shs ON s.id = shs.student_id AND shs.submission_date BETWEEN ? AND ?
    WHERE s.teacher_id = ?
    GROUP BY s.id
    ORDER BY total_points DESC;
";

$params = [$start_date, $end_date, $start_date, $end_date, $target_teacher_profile_id];
$param_types = "ssssi";

$stmt_ranking = $conn->prepare($sql_ranking);
if ($stmt_ranking) {
    $stmt_ranking->bind_param($param_types, ...$params);
    $stmt_ranking->execute();
    $result_ranking = $stmt_ranking->get_result();
    if ($result_ranking && $result_ranking->num_rows > 0) {
        while ($row = $result_ranking->fetch_assoc()) {
            $ranking_report_results[] = $row;
        }
    }
    $stmt_ranking->close();
} else {
    error_log("SQL Prepare Error: " . $conn->error);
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
        .filter-section select,
        .filter-section input[type="date"] {
            padding: 10px 15px;
            border: 1px solid #ccc;
            border-radius: 8px;
            font-size: 1rem;
            min-width: 150px;
            background-color: #f8f8f8;
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .filter-section select:focus,
        .filter-section input[type="date"]:focus {
            border-color: #3498db;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.2);
            outline: none;
        }
        .filter-section .filter-button {
            background-color: #3498db;
            color: #fff;
            padding: 10px 15px;
            border-radius: 8px;
            transition: background-color 0.3s;
        }
        .filter-section .filter-button:hover {
            background-color: #2980b9;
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
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="competition.php" class="active"><i class="fas fa-trophy"></i> لوحة الشرف</a></li>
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
            <form action="competition.php" method="GET">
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
            <h3><i class="fas fa-award"></i> لوحة شرف الطلاب</h3>
            <?php if (!empty($ranking_report_results)): ?>
            <table class="leaderboard-table">
                <thead>
                    <tr>
                        <th>الترتيب</th>
                        <th>اسم الطالب</th>
                        <th>المجموعة</th>
                        <th>نقاط الامتحانات/التسميعات</th>
                        <th>نقاط الواجبات</th>
                        <th>إجمالي النقاط</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $rank = 1; ?>
                    <?php foreach ($ranking_report_results as $student): ?>
                        <tr class="
                            <?php if ($rank === 1) echo 'rank-1';
                                  elseif ($rank === 2) echo 'rank-2';
                                  elseif ($rank === 3) echo 'rank-3';
                                  elseif ($rank <= 10) echo 'rank-4-10'; ?>">
                            <td class="rank-cell"><?php echo $rank++; ?></td>
                            <td class="name-col"><?php echo htmlspecialchars($student['student_name'] . ' (' . $student['student_code'] . ')'); ?></td>
                            <td><?php echo htmlspecialchars($student['class_name'] ? $student['class_name'] : 'غير محدد'); ?></td>
                            <td><?php echo number_format($student['exam_points'], 2); ?></td>
                            <td><?php echo number_format($student['homework_points'], 2); ?></td>
                            <td class="score"><?php echo number_format($student['total_points'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">
                    لا توجد بيانات نقاط لعرض لوحة الشرف في هذه الفترة.
                    <br>
                    يرجى التأكد من إدخال درجات الامتحانات/التسميعات ونقاط الواجبات في الفترة المحددة.
                </p>
            <?php endif; ?>
        </div>
        <div class="footer">
            <p>&copy; <?php echo date('Y'); ?> السكرتير الذكي. جميع الحقوق محفوظة.</p>
        </div>
    </div>
</body>
</html>