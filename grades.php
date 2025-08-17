<?php
// grades.php
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';
redirectIfNotLoggedIn();

// تحديد صلاحيات المستخدم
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

// جلب ميزات الاشتراك للمستخدم الحالي
$user_features = getUserSubscriptionFeatures($conn);

// التحقق من ميزة إدارة الامتحانات (grades_management)
if (!isset($user_features['grades_management']) || $user_features['grades_management'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى إدارة الدرجات والامتحانات. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

// معالجة عمليات الحذف (للمدير فقط)
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    if (!$is_admin) {
        $_SESSION['message'] = "ليس لديك صلاحية لحذف الدرجات.";
        $_SESSION['message_type'] = "error";
        header("Location: grades.php");
        exit();
    }
    $grade_id = sanitizeInput($_GET['id']);
    $stmt = $conn->prepare("DELETE FROM grades WHERE id = ?");
    $stmt->bind_param("i", $grade_id);
    if ($stmt->execute()) {
        $_SESSION['message'] = "تم حذف الدرجة بنجاح.";
        $_SESSION['message_type'] = "success";
    } else {
        $_SESSION['message'] = "خطأ في حذف الدرجة: " . $conn->error;
        $_SESSION['message_type'] = "error";
    }
    $stmt->close();
    header("Location: grades.php");
    exit();
}

// ---
// تحديث: جلب الطلاب والفصول لملء قوائم التصفية بناءً على صلاحيات المستخدم
// جلب الفصول
$classes_filter = [];
$sql_classes = "SELECT id, class_name, class_code FROM classes";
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
    $classes_res = $stmt_classes->get_result();
    if ($classes_res) {
        while ($row = $classes_res->fetch_assoc()) {
            $classes_filter[] = $row;
        }
    }
    $stmt_classes->close();
}

// جلب الطلاب
$students_filter = [];
$sql_students = "SELECT s.id, s.student_code, s.name FROM students s";
$params_students = [];
$param_types_students = "";
if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_students .= " WHERE s.teacher_id = ?";
    $params_students[] = $target_teacher_profile_id;
    $param_types_students .= "i";
}
$sql_students .= " ORDER BY s.name ASC";
$stmt_students = $conn->prepare($sql_students);
if ($stmt_students) {
    if (!empty($params_students)) {
        $stmt_students->bind_param($param_types_students, ...$params_students);
    }
    $stmt_students->execute();
    $students_res = $stmt_students->get_result();
    if ($students_res) {
        while ($row = $students_res->fetch_assoc()) {
            $students_filter[] = $row;
        }
    }
    $stmt_students->close();
}

// استعلام لجلب بيانات الدرجات مع أسماء الطلاب والفصول والمدرس
$sql = "SELECT g.*, s.name AS student_name, s.student_code, c.class_name, c.class_code, t.name AS teacher_profile_name, s.teacher_id
        FROM grades g
        JOIN students s ON g.student_id = s.id
        LEFT JOIN classes c ON s.class_id = c.id
        LEFT JOIN teachers t ON s.teacher_id = t.id";

$conditions = [];
$params = [];
$param_types = "";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $conditions[] = "s.teacher_id = ?";
    $params[] = $target_teacher_profile_id;
    $param_types .= "i";
}

if (isset($_GET['student_id']) && !empty($_GET['student_id'])) {
    $conditions[] = "s.id = ?";
    $params[] = sanitizeInput($_GET['student_id']);
    $param_types .= "i";
}
if (isset($_GET['class_id']) && !empty($_GET['class_id'])) {
    $conditions[] = "s.class_id = ?";
    $params[] = sanitizeInput($_GET['class_id']);
    $param_types .= "i";
}
if (isset($_GET['exam_name']) && !empty($_GET['exam_name'])) {
    $conditions[] = "g.exam_name LIKE ?";
    $params[] = "%" . sanitizeInput($_GET['exam_name']) . "%";
    $param_types .= "s";
}
if (isset($_GET['start_date']) && !empty($_GET['start_date'])) {
    $conditions[] = "g.grade_date >= ?";
    $params[] = sanitizeInput($_GET['start_date']);
    $param_types .= "s";
}
if (isset($_GET['end_date']) && !empty($_GET['end_date'])) {
    $conditions[] = "g.grade_date <= ?";
    $params[] = sanitizeInput($_GET['end_date']);
    $param_types .= "s";
}

if (!empty($conditions)) {
    $sql .= " WHERE " . implode(" AND ", $conditions);
}

$sql .= " ORDER BY g.grade_date DESC, s.name ASC";

$grades = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($params)) {
        $bind_params = [$param_types];
        foreach ($params as $key => &$value) {
            $bind_params[] = &$params[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $grades[] = $row;
    }
    $stmt->close();
} else {
    error_log("Failed to prepare grades query: " . $conn->error);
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
    <title>إدارة الدرجات - السكرتير الذكي</title>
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
        .controls {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            border: 1px solid #dcdfe4;
            transition: all 0.3s ease;
        }
        .controls:hover {
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
        }
        .grade-filters {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
            display: flex;
            gap: 25px;
            flex-wrap: wrap;
            align-items: flex-end;
            border: 1px solid #dcdfe4;
            transition: all 0.3s ease;
        }
        .grade-filters:hover {
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
        }
        .grade-filters .filter-group {
            flex: 1;
            min-width: 180px;
        }
        .grade-filters .filter-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        .grade-filters select,
        .grade-filters input[type="text"],
        .grade-filters input[type="date"] {
            padding: 14px 20px;
            border: 1px solid #aebac9;
            border-radius: 10px;
            font-size: 17px;
            width: 100%;
            box-sizing: border-box;
            background-color: #fcfdfe;
            color: #4a4a4a;
            transition: all 0.3s ease;
        }
        .grade-filters select:focus,
        .grade-filters input[type="text"]:focus,
        .grade-filters input[type="date"]:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 0.25rem rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .grade-filters button {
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
        .grade-filters button:hover {
            background: linear-gradient(to right, #2980b9, #3498db);
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(52, 152, 219, 0.55);
        }
        .add-button-container {
            margin-bottom: 30px;
            text-align: left;
        }
        .add-button {
            padding: 12px 25px;
            background: linear-gradient(to right, #4CAF50, #8BC34A);
            color: white;
            border: none;
            border-radius: 10px;
            text-decoration: none;
            font-size: 17px;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(76, 175, 80, 0.3);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .add-button:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4);
        }
        .add-button i {
            font-size: 1.1em;
        }
        .table-container {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            overflow-x: auto;
            border: 1px solid #dcdfe4;
            margin-bottom: 40px;
            transition: all 0.3s ease;
        }
        .table-container:hover {
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
        }
        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-top: 15px;
            border-radius: 10px;
            overflow: hidden;
        }
        table th, table td {
            padding: 18px;
            border-bottom: 1px solid #e0e6ed;
            text-align: right;
            font-size: 16px;
            color: #4a4a4a;
        }
        table th {
            background-color: #eef2f6;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.1rem;
            border-top: 1px solid #e0e6ed;
        }
        table tr:first-child th:first-child { border-top-right-radius: 10px; }
        table tr:first-child th:last-child { border-top-left-radius: 10px; }
        table tr:last-child td:first-child { border-bottom-right-radius: 10px; }
        table tr:last-child td:last-child { border-bottom-left-radius: 10px; }
        table tr:nth-child(even) {
            background-color: #fbfdff;
        }
        table tr:hover {
            background-color: #eaf6ff;
        }
        .action-buttons a {
            margin-left: 10px;
            padding: 8px 14px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 15px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
        }
        .action-buttons a i {
            font-size: 1em;
        }
        .action-buttons .edit-btn {
            background-color: #f39c12;
            color: white;
            box-shadow: 0 2px 8px rgba(243, 156, 18, 0.3);
        }
        .action-buttons .edit-btn:hover {
            background-color: #e67e22;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(243, 156, 18, 0.4);
        }
        .action-buttons .delete-btn {
            background-color: #e74c3c;
            color: white;
            box-shadow: 0 2px 8px rgba(231, 76, 60, 0.3);
        }
        .action-buttons .delete-btn:hover {
            background-color: #c0392b;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(231, 76, 60, 0.4);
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
        .status-paid { color: #28a745; font-weight: bold; }
        .status-unpaid { color: #e67e22; font-weight: bold; }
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
            <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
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
            <h1>إدارة الدرجات</h1>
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

        <div class="grade-filters">
            <form method="GET" action="">
                <div class="filter-group">
                    <label for="student_id">الطالب:</label>
                    <select id="student_id" name="student_id">
                        <option value="">-- كل الطلاب --</option>
                        <?php foreach ($students_filter as $student): ?>
                            <option value="<?php echo $student['id']; ?>" <?php echo (isset($_GET['student_id']) && $_GET['student_id'] == $student['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($student['name'] . ' (' . $student['student_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="class_id">الفصل:</label>
                    <select id="class_id" name="class_id">
                        <option value="">-- كل الفصول --</option>
                        <?php foreach ($classes_filter as $class): ?>
                            <option value="<?php echo $class['id']; ?>" <?php echo (isset($_GET['class_id']) && $_GET['class_id'] == $class['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name'] . ' (' . $class['class_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="exam_name">اسم الامتحان:</label>
                    <input type="text" id="exam_name" name="exam_name" value="<?php echo isset($_GET['exam_name']) ? htmlspecialchars($_GET['exam_name']) : ''; ?>" placeholder="اسم الامتحان">
                </div>
                <div class="filter-group">
                    <label for="start_date">من تاريخ:</label>
                    <input type="date" id="start_date" name="start_date" value="<?php echo isset($_GET['start_date']) ? htmlspecialchars($_GET['start_date']) : ''; ?>">
                </div>
                <div class="filter-group">
                    <label for="end_date">إلى تاريخ:</label>
                    <input type="date" id="end_date" name="end_date" value="<?php echo isset($_GET['end_date']) ? htmlspecialchars($_GET['end_date']) : ''; ?>">
                </div>
                <div class="filter-group">
                    <button type="submit"><i class="fas fa-filter"></i> تصفية</button>
                </div>
            </form>
        </div>

        <div class="add-button-container">
            <a href="add_edit_grade.php" class="add-button"><i class="fas fa-plus-circle"></i> إضافة درجة جديدة</a>
        </div>

        <div class="table-container">
            <?php if (!empty($grades)): ?>
            <table>
                <thead>
                    <tr>
                        <th>الطالب</th>
                        <th>الفصل</th>
                        <th>اسم الامتحان</th>
                        <th>الدرجة</th>
                        <th>الدرجة الكلية</th>
                        <th>النسبة المئوية</th>
                        <th>التاريخ</th>
                        <th>ملاحظات</th>
                        <th>المعلم</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($grades as $grade): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($grade['student_name'] . ' (' . $grade['student_code'] . ')'); ?></td>
                        <td><?php echo htmlspecialchars($grade['class_name'] ? $grade['class_name'] . ' (' . $grade['class_code'] . ')' : 'غير محدد'); ?></td>
                        <td><?php echo htmlspecialchars($grade['exam_name']); ?></td>
                        <td><?php echo number_format($grade['grade'], 2); ?></td>
                        <td><?php echo number_format($grade['max_grade'], 2); ?></td>
                        <td><?php 
                            if ($grade['max_grade'] > 0) {
                                echo number_format(($grade['grade'] / $grade['max_grade']) * 100, 2) . '%';
                            } else {
                                echo 'N/A';
                            }
                        ?></td>
                        <td><?php echo htmlspecialchars($grade['grade_date']); ?></td>
                        <td><?php echo htmlspecialchars($grade['notes']); ?></td>
                        <td><?php echo htmlspecialchars($grade['teacher_profile_name'] ?? ($grade['teacher_username'] ?? 'غير محدد')); ?></td>
                        <td class="action-buttons">
                            <?php if ($is_admin || ($is_teacher && $grade['teacher_id'] == $user_id)): ?>
                            <a href="add_edit_grade.php?id=<?php echo $grade['id']; ?>" class="edit-btn"><i class="fas fa-edit"></i> تعديل</a>
                            <?php endif; ?>
                            <?php if ($is_admin): ?>
                            <a href="grades.php?action=delete&id=<?php echo $grade['id']; ?>" class="delete-btn" onclick="return confirm('هل أنت متأكد أنك تريد حذف هذه الدرجة؟');"><i class="fas fa-trash-alt"></i> حذف</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">لا توجد درجات لعرضها.</p>
            <?php endif; ?>
        </div>
        <?php include 'footer.php'; ?>
    </div>
</body>
</html>
