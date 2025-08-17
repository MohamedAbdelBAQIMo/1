<?php
// classes.php
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';
redirectIfNotLoggedIn();

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$user_id = $_SESSION['user_id'];

// --- تحديد المعلم المستهدف لعمليات الفلترة ---
$target_teacher_profile_id = null;
if ($is_teacher) {
    $stmt_teacher_profile = $conn->prepare("SELECT associated_teacher_id FROM users WHERE id = ?");
    if ($stmt_teacher_profile) {
        $stmt_teacher_profile->bind_param("i", $user_id);
        $stmt_teacher_profile->execute();
        $result_teacher_profile = $stmt_teacher_profile->get_result();
        if ($row = $result_teacher_profile->fetch_assoc()) {
            $target_teacher_profile_id = $row['associated_teacher_id'];
        }
        $stmt_teacher_profile->close();
    }
} elseif (isSecretary()) {
    $reports_to_user_id = null;
    $stmt_secretary_user = $conn->prepare("SELECT reports_to_user_id FROM users WHERE id = ?");
    if ($stmt_secretary_user) {
        $stmt_secretary_user->bind_param("i", $user_id);
        $stmt_secretary_user->execute();
        $result_secretary_user = $stmt_secretary_user->get_result();
        if ($row = $result_secretary_user->fetch_assoc()) {
            $reports_to_user_id = $row['reports_to_user_id'];
        }
        $stmt_secretary_user->close();
    }
    if ($reports_to_user_id !== null) {
        $stmt_teacher_profile = $conn->prepare("SELECT associated_teacher_id FROM users WHERE id = ?");
        if ($stmt_teacher_profile) {
            $stmt_teacher_profile->bind_param("i", $reports_to_user_id);
            $stmt_teacher_profile->execute();
            $result_teacher_profile = $stmt_teacher_profile->get_result();
            if ($row = $result_teacher_profile->fetch_assoc()) {
                $target_teacher_profile_id = $row['associated_teacher_id'];
            }
            $stmt_teacher_profile->close();
        }
    }
}


if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    if (!$is_admin) {
        $_SESSION['message'] = "ليس لديك صلاحية لحذف الفصول.";
        $_SESSION['message_type'] = "error";
        header("Location: classes.php");
        exit();
    }
    $class_id = sanitizeInput($_GET['id']);
    
    $stmt_update_students = $conn->prepare("UPDATE students SET class_id = NULL WHERE class_id = ?");
    if ($stmt_update_students) {
        $stmt_update_students->bind_param("i", $class_id);
        $stmt_update_students->execute();
        $stmt_update_students->close();
    } else {
        error_log("Failed to prepare statement for updating students: " . $conn->error);
    }
    $stmt = $conn->prepare("DELETE FROM classes WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $class_id);
        if ($stmt->execute()) {
            $_SESSION['message'] = "تم حذف الفصل بنجاح.";
            $_SESSION['message_type'] = "success";
        } else {
            $_SESSION['message'] = "خطأ في حذف الفصل: " . $conn->error;
            $_SESSION['message_type'] = "error";
        }
        $stmt->close();
    } else {
        error_log("Failed to prepare statement for deleting class: " . $conn->error);
        $_SESSION['message'] = "خطأ في النظام: فشل تحضير الاستعلام.";
        $_SESSION['message_type'] = "error";
    }
    header("Location: classes.php");
    exit();
}

$sql_select = "SELECT c.*, t.name AS teacher_name 
               FROM classes c
               LEFT JOIN teachers t ON c.teacher_id = t.id";

$where_clauses = [];
$params = [];
$param_types = "";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $where_clauses[] = "c.teacher_id = ?";
    $params[] = $target_teacher_profile_id;
    $param_types .= "i";
}

if (isset($_GET['search']) && !empty($_GET['search'])) {
    $search_term = "%" . sanitizeInput($_GET['search']) . "%";
    $search_fields = "c.class_name LIKE ? OR c.class_code LIKE ? OR t.name LIKE ?";
    
    $search_params = [$search_term, $search_term, $search_term];
    $search_param_types = "sss";

    if (!empty($where_clauses)) {
        $where_clauses[] = "($search_fields)";
        $params = array_merge($params, $search_params);
        $param_types .= $search_param_types;
    } else {
        $where_clauses[] = $search_fields;
        $params = $search_params;
        $param_types = $search_param_types;
    }
}

if (!empty($where_clauses)) {
    $sql_select .= " WHERE " . implode(" AND ", $where_clauses);
}

$sql_select .= " ORDER BY c.class_name ASC";

$stmt = $conn->prepare($sql_select);

if ($stmt) {
    if (!empty($params)) {
        $bind_args = [$param_types];
        foreach ($params as $key => &$value) {
            $bind_args[] = &$params[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_args);
    }
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    error_log("Failed to prepare final query: " . $conn->error);
    $result = null;
}

$classes = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $classes[] = $row;
    }
}
if (isset($stmt)) {
    $stmt->close();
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
    <title>إدارة المجموعات - السكرتير الذكي</title>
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
        .search-box {
            display: flex;
            gap: 15px;
            flex-grow: 1;
            max-width: 500px;
        }
        .search-box input[type="text"] {
            padding: 12px 18px;
            border: 1px solid #aebac9;
            border-radius: 10px;
            font-size: 17px;
            flex-grow: 1;
            box-sizing: border-box;
            background-color: #fcfdfe;
            color: #4a4a4a;
            transition: all 0.3s ease;
        }
        .search-box input[type="text"]:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 0.25rem rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .search-box button {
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
        .search-box button:hover {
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
            <li><a href="classes.php" class="active"><i class="fas fa-users-class"></i> المجموعات</a></li>
            <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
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
            <h1>إدارة المجموعات</h1>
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

        <div class="controls">
            <?php if ($is_admin || ($is_teacher && $target_teacher_profile_id !== null)): ?>
            <a href="add_edit_class.php" class="add-button"><i class="fas fa-plus-circle"></i> إضافة مجموعة جديدة</a>
            <?php endif; ?>
            <form method="GET" action="" class="search-box">
                <input type="text" name="search" placeholder="ابحث باسم المجموعة، الكود، المعلم..." value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>">
                <button type="submit"><i class="fas fa-search"></i> بحث</button>
            </form>
        </div>

        <div class="table-container">
            <?php if (!empty($classes)): ?>
            <table>
                <thead>
                    <tr>
                        <th>اسم المجموعة</th>
                        <th>كود المجموعة</th>
                        <th>المعلم المسؤول</th>
                        <?php if ($is_admin || $is_teacher): ?>
                        <th>الإجراءات</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($classes as $class): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($class['class_name']); ?></td>
                        <td><?php echo htmlspecialchars($class['class_code']); ?></td>
                        <td><?php echo htmlspecialchars($class['teacher_name'] ? $class['teacher_name'] : 'غير محدد'); ?></td>
                        <?php if ($is_admin || ($is_teacher && $class['teacher_id'] == $target_teacher_profile_id)): ?>
                        <td class="action-buttons">
                            <a href="add_edit_class.php?id=<?php echo $class['id']; ?>" class="edit-btn"><i class="fas fa-edit"></i> تعديل</a>
                            <a href="classes.php?action=delete&id=<?php echo $class['id']; ?>" class="delete-btn" onclick="return confirm('هل أنت متأكد أنك تريد حذف هذا الفصل؟ سيتم فك ارتباط أي طلاب به.');"><i class="fas fa-trash-alt"></i> حذف</a>
                        </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">لا توجد بيانات فصول لعرضها.</p>
            <?php endif; ?>
        </div>
        <?php include 'footer.php'; ?>
    </div>
</body>
</html>
