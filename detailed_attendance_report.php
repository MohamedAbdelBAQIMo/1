<?php
// detailed_attendance_report.php
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);

if (!isset($user_features['advanced_attendance_reports']) || $user_features['advanced_attendance_reports'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى تقارير الحضور التفصيلية. هذه الميزة متاحة في باقة Professional.";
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


$classes = [];
$sql_classes = "SELECT id, class_name FROM classes";
$params_classes = [];
$param_types_classes = "";
if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_classes .= " WHERE teacher_id = ?";
    $params_classes[] = $target_teacher_profile_id;
    $param_types_classes .= "i";
}
$sql_classes .= " ORDER BY class_name ASC";
$stmt_classes = $conn->prepare($sql_classes);
if ($stmt_classes) {
    if (!empty($params_classes)) {
        $stmt_classes->bind_param($param_types_classes, ...$params_classes);
    }
    $stmt_classes->execute();
    $result_classes = $stmt_classes->get_result();
    while ($row = $result_classes->fetch_assoc()) {
        $classes[] = $row;
    }
    $stmt_classes->close();
} else {
    error_log("Failed to prepare statement for classes: " . $conn->error);
}

$teachers = [];
if ($is_admin) {
    $stmt_teachers_dropdown = $conn->prepare("SELECT id, name AS teacher_profile_name FROM teachers ORDER BY name ASC");
    if ($stmt_teachers_dropdown) {
        $stmt_teachers_dropdown->execute();
        $result_teachers_dropdown = $stmt_teachers_dropdown->get_result();
        while ($row = $result_teachers_dropdown->fetch_assoc()) {
            $teachers[] = $row;
        }
        $stmt_teachers_dropdown->close();
    }
}


$selected_class_id = isset($_GET['class_id']) ? sanitizeInput($_GET['class_id']) : '';
$selected_teacher_id = isset($_GET['teacher_id']) ? sanitizeInput($_GET['teacher_id']) : '';
$start_date = isset($_GET['start_date']) ? sanitizeInput($_GET['start_date']) : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? sanitizeInput($_GET['end_date']) : date('Y-m-d');

$attendance_records = [];
$students_in_class = [];
$session_dates = [];
$selected_class_teacher_name = 'غير محدد';

if (!empty($selected_class_id)) {
    $sql_get_class_teacher = "SELECT t.name AS teacher_profile_name FROM classes c LEFT JOIN teachers t ON c.teacher_id = t.id WHERE c.id = ?";
    $params_class_teacher = [$selected_class_id];
    $param_types_class_teacher = "i";

    if (!$is_admin && $target_teacher_profile_id !== null) {
        $sql_get_class_teacher .= " AND c.teacher_id = ?";
        $params_class_teacher[] = $target_teacher_profile_id;
        $param_types_class_teacher .= "i";
    }

    $stmt_get_class_teacher = $conn->prepare($sql_get_class_teacher);
    if ($stmt_get_class_teacher) {
        $bind_args_class_teacher = [$param_types_class_teacher];
        foreach ($params_class_teacher as $key => &$value) {
            $bind_args_class_teacher[] = &$params_class_teacher[$key];
        }
        call_user_func_array([$stmt_get_class_teacher, 'bind_param'], $bind_args_class_teacher);
        $stmt_get_class_teacher->execute();
        $result_class_teacher = $stmt_get_class_teacher->get_result();
        if ($row = $result_class_teacher->fetch_assoc()) {
            $selected_class_teacher_name = $row['teacher_profile_name'] ?? 'غير محدد';
        }
        $stmt_get_class_teacher->close();
    } else {
        error_log("Failed to prepare statement for class teacher: " . $conn->error);
    }
    
    if (!$is_admin && $selected_class_teacher_name === 'غير محدد') {
        $selected_class_id = '';
        $_SESSION['message'] = "ليس لديك صلاحية للوصول إلى هذا الفصل.";
        $_SESSION['message_type'] = "error";
        header("Location: detailed_attendance_report.php");
        exit();
    }


    $stmt_students = $conn->prepare("SELECT id, name AS student_name FROM students WHERE class_id = ? ORDER BY name ASC");
    $stmt_students->bind_param("i", $selected_class_id);
    $stmt_students->execute();
    $result_students = $stmt_students->get_result();
    while ($row = $result_students->fetch_assoc()) {
        $students_in_class[$row['id']] = $row['student_name'];
    }
    $stmt_students->close();

    $sql_attendance_dates = "SELECT DISTINCT a.attendance_date FROM attendance a
                             JOIN sessions s ON a.session_id = s.id
                             WHERE s.class_id = ? AND a.attendance_date BETWEEN ? AND ?";
    $param_types_dates = "iss";
    $params_dates = [$selected_class_id, $start_date, $end_date];

    $stmt_attendance_dates = $conn->prepare($sql_attendance_dates);
    if (!$stmt_attendance_dates) {
        die('MySQL prepare error (attendance dates): ' . $conn->error);
    }
    $stmt_attendance_dates->bind_param($param_types_dates, ...$params_dates);
    $stmt_attendance_dates->execute();
    $result_attendance_dates = $stmt_attendance_dates->get_result();
    while ($row = $result_attendance_dates->fetch_assoc()) {
        $session_dates[] = $row['attendance_date'];
    }
    $stmt_attendance_dates->close();

    if (!empty($students_in_class) && !empty($session_dates)) {
        $sql_attendance_records = "SELECT a.student_id, a.attendance_date, a.status FROM attendance a
                                   JOIN sessions s ON a.session_id = s.id
                                   WHERE s.class_id = ? AND a.attendance_date BETWEEN ? AND ?";
        $param_types_records = "iss";
        $params_records = [$selected_class_id, $start_date, $end_date];
        
        $stmt_attendance_records = $conn->prepare($sql_attendance_records);
        if (!$stmt_attendance_records) {
            die('MySQL prepare error (attendance records): ' . $conn->error);
        }
        $stmt_attendance_records->bind_param($param_types_records, ...$params_records);
        $stmt_attendance_records->execute();
        $result_attendance_records = $stmt_attendance_records->get_result();

        foreach ($students_in_class as $student_id => $student_name) {
            $attendance_records[$student_id] = [
                'name' => $student_name,
                'dates' => array_fill_keys($session_dates, 'N/A')
            ];
        }

        while ($row = $result_attendance_records->fetch_assoc()) {
            if (isset($attendance_records[$row['student_id']]['dates'][$row['attendance_date']])) {
                $attendance_records[$row['student_id']]['dates'][$row['attendance_date']] = $row['status'];
            }
        }
        $stmt_attendance_records->close();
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
    <title>تقرير الحضور التفصيلي - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* الأنماط الأساسية والمشتركة لكل الصفحات */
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
        .report-filters {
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
        .report-filters select,
        .report-filters input[type="date"] {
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
        .report-filters select:focus,
        .report-filters input[type="date"]:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 3px rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .report-filters button {
            padding: 12px 25px;
            background-color: #4CAF50;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 17px;
            font-weight: 700;
            transition: background-color 0.3s ease, transform 0.2s ease, box-shadow 0.3s ease;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }
        .report-filters button:hover {
            background-color: #45a049;
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.15);
        }
        .table-container {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            overflow-x: auto;
            border: 1px solid #e0e6ed;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            min-width: 800px;
        }
        table th, table td {
            padding: 14px 12px;
            border: 1px solid #e0e6ed;
            text-align: center;
            white-space: nowrap;
            font-size: 0.95rem;
            vertical-align: middle;
        }
        table th {
            background-color: #f5f8fa;
            font-weight: 700;
            color: #2c3e50;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 16px 12px;
        }
        table td {
            color: #34495e;
        }
        table tr:nth-child(even) {
            background-color: #fbfcfe;
        }
        table tr:hover {
            background-color: #e6f7ff;
        }
        .status-present, .status-absent, .status-late, .status-na {
            font-weight: bold;
            border-radius: 5px;
            padding: 5px 8px;
            display: inline-block;
            min-width: 60px;
            box-sizing: border-box;
        }
        .status-present {
            background-color: #d4edda;
            color: #155724;
        }
        .status-absent {
            background-color: #f8d7da;
            color: #721c24;
        }
        .status-late {
            background-color: #fff3cd;
            color: #856404;
        }
        .status-na {
            background-color: #e9ecef;
            color: #6c757d;
        }
        .no-data {
            text-align: center;
            padding: 40px;
            color: #6c757d;
            font-size: 20px;
            background-color: #fdfdfd;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            margin-top: 20px;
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
            <li><a href="classes.php"><i class="fas fa-users-class"></i>المجموعات</a></li>
            <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
            <li><a href="attendance.php" class="active"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
            <li><a href="payments.php"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
            <li><a href="reports.php" class="active"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>تقرير الحضور التفصيلي</h1>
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

        <div class="report-filters">
            <form method="GET" action="">
                <div class="filter-group">
                    <label for="class_id">الفصل:</label>
                    <select id="class_id" name="class_id" required>
                        <option value="">-- اختر فصلاً --</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo $class['id']; ?>" <?php echo ($selected_class_id == $class['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($is_admin): ?>
                <div class="filter-group">
                    <label for="teacher_id">المعلم:</label>
                    <select id="teacher_id" name="teacher_id">
                        <option value="">-- كل المعلمين --</option>
                        <?php foreach ($teachers as $teacher): ?>
                            <option value="<?php echo $teacher['user_id']; ?>" <?php echo ($selected_teacher_id == $teacher['user_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($teacher['teacher_profile_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="filter-group">
                    <label for="start_date">تاريخ البدء:</label>
                    <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" required>
                </div>
                <div class="filter-group">
                    <label for="end_date">تاريخ الانتهاء:</label>
                    <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" required>
                </div>
                <div class="filter-group">
                    <button type="submit">عرض التقرير</button>
                </div>
            </form>
        </div>

        <?php if (!empty($selected_class_id)): ?>
            <h3 style="text-align: center; margin-bottom: 20px;">
                تقرير الحضور التفصيلي للفصل: <?php echo htmlspecialchars($classes[array_search($selected_class_id, array_column($classes, 'id'))]['class_name']); ?>
                <br>
                المعلم المسؤول: <?php echo htmlspecialchars($selected_class_teacher_name); ?>
                <br>
                الفترة: من <?php echo htmlspecialchars($start_date); ?> إلى <?php echo htmlspecialchars($end_date); ?>
            </h3>
        <?php endif; ?>

        <div class="table-container">
            <?php if (!empty($selected_class_id) && !empty($attendance_records)): ?>
            <table>
                <thead>
                    <tr>
                        <th>اسم الطالب</th>
                        <th>إجمالي الحضور</th>
                        <th>إجمالي الغياب</th>
                        <th>إجمالي التأخير</th>
                        <th>نسبة الحضور</th>
                        <?php foreach ($session_dates as $date): ?>
                            <th><?php echo htmlspecialchars($date); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attendance_records as $student_id => $record): ?>
                        <?php
                            $present_count = 0;
                            $absent_count = 0;
                            $late_count = 0;
                            $total_possible_sessions = count($session_dates);

                            foreach ($record['dates'] as $status) {
                                if ($status == 'present') $present_count++;
                                elseif ($status == 'absent') $absent_count++;
                                elseif ($status == 'late') $late_count++;
                            }

                            $attendance_percentage = ($total_possible_sessions > 0) ? number_format(($present_count / $total_possible_sessions) * 100, 2) . '%' : '0%';
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($record['name']); ?></td>
                            <td><?php echo $present_count; ?></td>
                            <td><?php echo $absent_count; ?></td>
                            <td><?php echo $late_count; ?></td>
                            <td><?php echo $attendance_percentage; ?></td>
                            <?php foreach ($session_dates as $date): ?>
                                <?php
                                    $status = $record['dates'][$date];
                                    $class = '';
                                    $display_status = '';
                                    if ($status == 'present') {
                                        $class = 'status-present';
                                        $display_status = 'حاضر';
                                    } elseif ($status == 'absent') {
                                        $class = 'status-absent';
                                        $display_status = 'غائب';
                                    } elseif ($status == 'late') {
                                        $class = 'status-late';
                                        $display_status = 'متأخر';
                                    } else {
                                        $class = 'status-na';
                                        $display_status = '-'; // لا يوجد تسجيل لهذه الحصة في هذا التاريخ
                                    }
                                ?>
                                <td class="<?php echo $class; ?>"><?php echo $display_status; ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php elseif (!empty($selected_class_id)): ?>
                <p class="no-data">لا توجد سجلات حضور للفصل المحدد في هذه الفترة.</p>
            <?php else: ?>
                <p class="no-data">الرجاء اختيار فصل لعرض تقرير الحضور.</p>
            <?php endif; ?>
        </div>

        <div class="footer">
            <p>&copy; <?php echo date('Y'); ?> السكرتير الذكي. جميع الحقوق محفوظة.</p>
        </div>
    </div>
</body>
</html>