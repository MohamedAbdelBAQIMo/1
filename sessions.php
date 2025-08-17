<?php
// sessions.php
session_start(); // تأكد أن session_start() موجودة في بداية كل ملف يستخدم الجلسات
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php'; // تأكد من تضمين functions.php

date_default_timezone_set('Africa/Cairo'); // تعيين المنطقة الزمنية لـ PHP (مهم جداً للتعامل مع التواريخ)

redirectIfNotLoggedIn(); // تأكد من تسجيل الدخول قبل أي عملية

$current_user_id = $_SESSION['user_id'];
$current_user_role = $_SESSION['role'];

$sessions = []; // مصفوفة لتخزين بيانات الحصص التي سيتم عرضها
$message = '';
$message_type = '';

// التاريخ المختار من الفلتر، لو مش موجود يبقى فاضي
$filter_date = isset($_GET['filter_date']) ? sanitizeInput($_GET['filter_date']) : '';
// مصطلح البحث من حقل البحث العام
$search_query = isset($_GET['search_query']) ? sanitizeInput($_GET['search_query']) : '';


// تحديد صلاحيات المستخدمين للإضافة/التعديل/الحذف
$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$can_add_edit_delete_session = $is_admin || $is_teacher;

// --- تحديد المعلم المستهدف لعمليات الفلترة من جدول `teachers` ---
$target_teacher_profile_id = null;
if (!$is_admin) {
    $effective_user_id = $is_teacher ? $current_user_id : (isSecretary() ? getReportsToUserId($conn, $current_user_id) : null);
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
    // لو السكرتير مش مرتبط بمعلم، نمنعه من أي إدارة أو عرض
    if ($is_secretary && $target_teacher_profile_id === null) {
        $_SESSION['message'] = "السكرتير غير مرتبط بأي مدرس. لا يمكن إدارة جداول الحصص.";
        $_SESSION['message_type'] = "error";
    }
}
// ---------------------------------------------


// --- معالجة عمليات الحذف ---
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    if (!$can_add_edit_delete_session) {
        $_SESSION['message'] = "ليس لديك صلاحية لحذف جداول الحصص.";
        $_SESSION['message_type'] = "error";
        header("Location: sessions.php?filter_date=" . urlencode($filter_date) . "&search_query=" . urlencode($search_query));
        exit();
    }

    $session_id_to_delete = sanitizeInput($_GET['id']);
    
    if (!$is_admin) {
        $stmt_check_ownership = $conn->prepare("SELECT s.id FROM sessions s JOIN classes c ON s.class_id = c.id WHERE s.id = ? AND c.teacher_id = ?");
        if ($stmt_check_ownership === false) {
            error_log("SQL Prepare Error (check_ownership): " . $conn->error);
            $_SESSION['message'] = "خطأ داخلي في النظام (تحقق الملكية).";
            $_SESSION['message_type'] = "error";
            header("Location: sessions.php?filter_date=" . urlencode($filter_date) . "&search_query=" . urlencode($search_query));
            exit();
        }
        $stmt_check_ownership->bind_param("ii", $session_id_to_delete, $target_teacher_profile_id);
        $stmt_check_ownership->execute();
        $result_ownership = $stmt_check_ownership->get_result();
        if ($result_ownership->num_rows === 0) {
            $_SESSION['message'] = "ليس لديك صلاحية لحذف جدول الحصة هذا.";
            $_SESSION['message_type'] = "error";
            header("Location: sessions.php?filter_date=" . urlencode($filter_date) . "&search_query=" . urlencode($search_query));
            exit();
        }
        $stmt_check_ownership->close();
    }

    $stmt_delete = $conn->prepare("DELETE FROM sessions WHERE id = ?");
    if ($stmt_delete === false) {
        error_log("SQL Prepare Error (delete_session): " . $conn->error);
        $_SESSION['message'] = "خطأ داخلي في النظام (حذف الحصة).";
        $message_type = "error";
    } else {
        $stmt_delete->bind_param("i", $session_id_to_delete);
        if ($stmt_delete->execute()) {
            $_SESSION['message'] = "تم حذف جدول الحصة بنجاح.";
            $_SESSION['message_type'] = "success";
        } else {
            $_SESSION['message'] = "خطأ في حذف جدول الحصة: " . $conn->error;
            $_SESSION['message_type'] = "error";
        }
        $stmt_delete->close();
    }
    header("Location: sessions.php?filter_date=" . urlencode($filter_date) . "&search_query=" . urlencode($search_query));
    exit();
}

// --- جلب بيانات جداول الحصص للعرض ---
$sql_select = "SELECT s.*, c.class_name, c.class_code, c.teacher_id, t.name AS teacher_profile_name
               FROM sessions s
               LEFT JOIN classes c ON s.class_id = c.id
               LEFT JOIN teachers t ON c.teacher_id = t.id";

$sql_where_parts = [];
$sql_params = [];
$sql_param_types = "";

if (!empty($filter_date)) {
    $sql_where_parts[] = "s.session_date = ?";
    $sql_params[] = $filter_date;
    $sql_param_types .= "s";
}

if (!empty($search_query)) {
    $sql_where_parts[] = "(c.class_name LIKE ? OR c.class_code LIKE ? OR s.day_of_week LIKE ? OR s.session_date LIKE ? OR t.name LIKE ?)";
    $like_search_query = "%" . $search_query . "%";
    $sql_params[] = $like_search_query;
    $sql_params[] = $like_search_query;
    $sql_params[] = $like_search_query;
    $sql_params[] = $like_search_query;
    $sql_params[] = $like_search_query;
    $sql_param_types .= "sssss";
}

if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_where_parts[] = "c.teacher_id = ?";
    $sql_params[] = $target_teacher_profile_id;
    $sql_param_types .= "i";
} elseif (!$is_admin && $target_teacher_profile_id === null) {
    $sql_where_parts[] = "FALSE";
}

if (!empty($sql_where_parts)) {
    $sql_select .= " WHERE " . implode(" AND ", $sql_where_parts);
}

$sql_select .= " ORDER BY s.session_date ASC, s.start_time ASC";

$stmt = $conn->prepare($sql_select);
if ($stmt === false) {
    error_log("SQL Prepare Error: " . $conn->error . " | Query: " . $sql_select);
    $message = "خطأ داخلي في النظام أثناء جلب البيانات. يرجى مراجعة المسؤول.";
    $message_type = "error";
    $sessions = [];
} else {
    if (!empty($sql_params)) {
        $bind_args = [$sql_param_types];
        foreach ($sql_params as $key => &$value) {
            $bind_args[] = &$sql_params[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_args);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $sessions[] = $row;
        }
    }
    $stmt->close();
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
    <title>جداول الحصص - السكرتير الذكي</title>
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
            flex-wrap: wrap;
            gap: 15px;
        }
        .controls:hover {
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
        }
        .search-form {
            display: flex;
            gap: 15px;
            flex-grow: 1;
            justify-content: flex-end;
            flex-wrap: wrap;
        }
        .search-form input[type="text"],
        .search-form input[type="date"] {
            padding: 12px 18px;
            border: 1px solid #aebac9;
            border-radius: 10px;
            font-size: 17px;
            width: 200px;
            box-sizing: border-box;
            background-color: #fcfdfe;
            color: #4a4a4a;
            transition: all 0.3s ease;
        }
        .search-form input[type="text"]:focus,
        .search-form input[type="date"]:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 0.25rem rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .search-form button {
            padding: 12px 25px;
            background: linear-gradient(to right, #3498db, #2980b9);
            color: white;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-size: 17px;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(52, 152, 219, 0.3);
        }
        .search-form button:hover {
            background: linear-gradient(to right, #2980b9, #3498db);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(52, 152, 219, 0.4);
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
        .status-paid { color: #28a745; font-weight: bold; }
        .status-unpaid { color: #e67e22; font-weight: bold; }

        /* أنماط الفوتر المشتركة */
        footer {
            margin-top: auto;
            padding: 20px;
            text-align: center;
            color: #6c757d;
            font-size: 14px;
            border-top: 1px solid #e9ecef;
            background-color: #ffffff;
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
            <h1>جداول الحصص</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role_name']) ? $_SESSION['role_name'] : ($_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي')); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="flash-message <?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <div class="controls">
            <?php // زر إضافة حصة جديدة يظهر للمدير والمدرس فقط
            if ($can_add_edit_delete_session): ?>
                <a href="add_edit_session.php" class="add-button"><i class="fas fa-plus-circle"></i> إضافة جدول حصة جديد</a>
            <?php else: ?>
                <div></div>
            <?php endif; ?>
            <form method="GET" action="" class="search-form">
                <input type="text" name="search_query" placeholder="ابحث باسم/كود الفصل، اليوم، التاريخ، المدرس..." value="<?php echo htmlspecialchars($search_query); ?>">
                <input type="date" name="filter_date" value="<?php echo htmlspecialchars($filter_date); ?>">
                <button type="submit"><i class="fas fa-search"></i> بحث</button>
            </form>
        </div>

        <div class="table-container">
            <?php if (!empty($sessions)): ?>
            <table>
                <thead>
                    <tr>
                        <th>المجموعة</th>
                        <th>التاريخ</th>
                        <th>اليوم</th>
                        <th>وقت البدء</th>
                        <th>وقت الانتهاء</th>
                        <th>المدرس</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sessions as $session): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($session['class_name'] . ' (' . $session['class_code'] . ')'); ?></td>
                        <td><?php echo htmlspecialchars($session['session_date']); ?></td>
                        <td><?php
                            $days_of_week_ar = [
                                'Sunday' => 'الأحد',
                                'Monday' => 'الاثنين',
                                'Tuesday' => 'الثلاثاء',
                                'Wednesday' => 'الأربعاء',
                                'Thursday' => 'الخميس',
                                'Friday' => 'الجمعة',
                                'Saturday' => 'السبت'
                            ];
                            echo htmlspecialchars($days_of_week_ar[$session['day_of_week']] ?? 'غير محدد');
                        ?></td>
                        <td><?php echo date("h:i A", strtotime($session['start_time'])); ?></td>
                        <td><?php echo date("h:i A", strtotime($session['end_time'])); ?></td>
                        <td><?php echo htmlspecialchars($session['teacher_profile_name'] ?? 'غير محدد'); ?></td>
                        <td class="action-buttons">
                            <?php // أزرار التعديل والحذف تظهر للمدير والمدرس فقط، مع فلترة ملكية المدرس
                            if (isAdmin() || (isTeacher() && $session['teacher_id'] == $target_teacher_profile_id)): ?>
                                <a href="add_edit_session.php?id=<?php echo $session['id']; ?>" class="edit-btn"><i class="fas fa-edit"></i> تعديل</a>
                                <a href="sessions.php?action=delete&id=<?php echo $session['id']; ?>&filter_date=<?php echo urlencode($filter_date); ?>&search_query=<?php echo urlencode($search_query); ?>" class="delete-btn" onclick="return confirm('هل أنت متأكد أنك تريد حذف جدول الحصة هذا؟');"><i class="fas fa-trash-alt"></i> حذف</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">لا توجد جداول حصص لعرضها.</p>
            <?php endif; ?>
        </div>

        <?php include 'footer.php'; ?>
    </div>
</body>
</html>