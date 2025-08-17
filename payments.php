<?php
// payments.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$current_user_id = $_SESSION['user_id'];
$current_user_role = $_SESSION['role'];
$payments = [];
$total_payments_displayed = 0;
$message = '';
$message_type = '';

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();

$can_add_edit_payment = $is_admin || $is_secretary || $is_teacher;
$can_delete_payment = $is_admin;

// --- تحديد المعلم المستهدف لعمليات الفلترة ---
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
}

// --- معالجة الحذف (للمدير فقط) مع تحديث حالة الطالب ---
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    if (!$can_delete_payment) {
        $_SESSION['message'] = "ليس لديك صلاحية لحذف المتحصلات.";
        $_SESSION['message_type'] = "error";
        header("Location: payments.php");
        exit();
    }
    
    $payment_id_to_delete = sanitizeInput($_GET['id']);
    $student_id_to_update = null;

    $conn->begin_transaction();
    try {
        // البحث عن هوية الطالب قبل حذف الدفعة لتحديث حالته لاحقاً
        $stmt_get_student = $conn->prepare("SELECT student_id FROM payments WHERE id = ?");
        $stmt_get_student->bind_param("i", $payment_id_to_delete);
        $stmt_get_student->execute();
        $result_student = $stmt_get_student->get_result();
        if ($row = $result_student->fetch_assoc()) {
            $student_id_to_update = $row['student_id'];
        }
        $stmt_get_student->close();

        // حذف الدفعة
        $stmt_delete = $conn->prepare("DELETE FROM payments WHERE id = ?");
        $stmt_delete->bind_param("i", $payment_id_to_delete);
        $stmt_delete->execute();
        $stmt_delete->close();

        // تحديث رصيد الطالب وحالة الدفع
        if ($student_id_to_update && function_exists('updateStudentFeesStatus')) {
            updateStudentFeesStatus($conn, $student_id_to_update);
        }

        $conn->commit();
        $_SESSION['message'] = "تم حذف الدفعة وتحديث حالة الطالب بنجاح.";
        $_SESSION['message_type'] = "success";
        logActivity($conn, 'delete_payment', 'Deleted payment ID: ' . $payment_id_to_delete);
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['message'] = "خطأ في حذف الدفعة: " . $e->getMessage();
        $_SESSION['message_type'] = "error";
    }
    header("Location: payments.php");
    exit();
}


// --- الاستعلام الجديد والمخصص لجلب المتحصلات فقط ---
$sql = "SELECT 
            p.id AS payment_id, 
            p.amount AS payment_amount, 
            p.payment_date, 
            p.payment_method, 
            p.description AS payment_description,
            s.name AS student_name, 
            s.student_code, 
            s.teacher_id AS student_teacher_id,
            u.username as recorded_by
        FROM payments p
        JOIN students s ON p.student_id = s.id
        LEFT JOIN users u ON p.recorded_by_user_id = u.id";

$conditions = [];
$params = [];
$param_types = "";

// تطبيق الصلاحيات
if (!$is_admin && $target_teacher_profile_id !== null) {
    $conditions[] = "s.teacher_id = ?";
    $params[] = $target_teacher_profile_id;
    $param_types .= "i";
} elseif (!$is_admin && $target_teacher_profile_id === null) {
    $conditions[] = "0"; // To ensure no results are returned for unlinked users
}

// فلتر خاص بالسكريتر: عرض متحصلات اليوم فقط والتي سجلها هو فقط
if ($is_secretary) {
    $conditions[] = "p.payment_date = CURDATE()";
    $conditions[] = "p.recorded_by_user_id = ?";
    $params[] = $current_user_id;
    $param_types .= "i";
}

// تطبيق الفلاتر (للمدير والمدرس فقط)
if ($is_admin || $is_teacher) {
    if (isset($_GET['student_id']) && !empty($_GET['student_id'])) {
        $conditions[] = "s.id = ?";
        $params[] = sanitizeInput($_GET['student_id']);
        $param_types .= "i";
    }
    if (isset($_GET['start_date']) && !empty($_GET['start_date'])) {
        $conditions[] = "p.payment_date >= ?";
        $params[] = sanitizeInput($_GET['start_date']);
        $param_types .= "s";
    }
    if (isset($_GET['end_date']) && !empty($_GET['end_date'])) {
        $conditions[] = "p.payment_date <= ?";
        $params[] = sanitizeInput($_GET['end_date']);
        $param_types .= "s";
    }
    if (isset($_GET['payment_method']) && !empty($_GET['payment_method'])) {
        $conditions[] = "p.payment_method LIKE ?";
        $params[] = "%" . sanitizeInput($_GET['payment_method']) . "%";
        $param_types .= "s";
    }
    if (isset($_GET['search_description']) && !empty($_GET['search_description'])) {
        $conditions[] = "p.description LIKE ?";
        $params[] = "%" . sanitizeInput($_GET['search_description']) . "%";
        $param_types .= "s";
    }
}

if (!empty($conditions)) {
    $sql .= " WHERE " . implode(" AND ", $conditions);
}

$sql .= " ORDER BY p.payment_date DESC, p.id DESC";

$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($param_types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $payments[] = $row;
            $total_payments_displayed += $row['payment_amount'];
        }
    }
    $stmt->close();
} else {
    error_log("SQL Prepare Error in payments.php: " . $conn->error);
}

// كود جلب قائمة الطلاب للفلترة (للمدير والمدرس فقط)
$students_filter = [];
if ($is_admin || $is_teacher) {
    $students_sql = "SELECT id, name, student_code FROM students";
    $student_filter_params = [];
    $student_filter_types = "";

    if (!$is_admin && $target_teacher_profile_id !== null) {
        $students_sql .= " WHERE teacher_id = ?";
        $student_filter_params[] = $target_teacher_profile_id;
        $student_filter_types = "i";
    }

    $stmt_students = $conn->prepare($students_sql . " ORDER BY name ASC");
    if ($stmt_students) {
        if (!empty($student_filter_params)) {
            $stmt_students->bind_param($student_filter_types, ...$student_filter_params);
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
    <title>إدارة المتحصلات - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* Common and basic styles for all pages */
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
        .payment-filters {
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
        .payment-filters:hover {
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
        }
        .payment-filters .filter-group {
            flex: 1;
            min-width: 180px;
        }
        .payment-filters .filter-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        .payment-filters select,
        .payment-filters input[type="text"],
        .payment-filters input[type="date"] {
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
        .payment-filters select:focus,
        .payment-filters input[type="text"]:focus,
        .payment-filters input[type="date"]:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 0.25rem rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .payment-filters button {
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
        .payment-filters button:hover {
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
        /* Common flash message styles */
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

        /* Styles for summary-box */
        .summary-box {
            background-color: #fbfdff;
            border: 1px solid #dcdfe4;
            padding: 25px;
            border-radius: 12px;
            margin-top: 30px;
            text-align: center;
            font-size: 1.2rem;
            font-weight: 700;
            color: #2c3e50;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }
        .summary-box strong {
            color: #28a745; /* Changed to green for positive payments */
            font-size: 1.3em;
            margin-left: 8px;
            font-weight: 800;
        }
        
        /* Styles for table columns */
        .table-container table th:nth-child(1),
        .table-container table td:nth-child(1) {
            min-width: 150px;
        }
        .table-container table th:nth-child(5),
        .table-container table td:nth-child(5) {
            min-width: 150px;
        }

        /* Common footer styles */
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
            <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
            <li><a href="payments.php" class="active"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>إدارة المتحصلات</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role_name']) ? $_SESSION['role_name'] : ($current_user_role == 'admin' ? 'مدير' : 'مستخدم عادي')); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="flash-message <?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <?php if ($is_secretary): ?>
            <div class="flash-message info">
                <i class="fas fa-info-circle"></i> يمكنك فقط رؤية المتحصلات التي سجلتها اليوم: <strong><?php echo date('Y-m-d'); ?></strong>
            </div>
        <?php endif; ?>

        <?php if ($can_add_edit_payment): ?>
            <div class="add-button-container">
                <a href="add_edit_payment.php" class="add-button"><i class="fas fa-plus-circle"></i> إضافة دفعة جديدة</a>
            </div>
        <?php endif; ?>

        <?php if ($is_admin || $is_teacher): ?>
            <div class="payment-filters">
                <form method="GET" action="">
                    <div class="filter-group">
                        <label for="student_id">الطالب:</label>
                        <select id="student_id" name="student_id">
                            <option value="">-- كل الطلاب --</option>
                            <?php foreach ($students_filter as $student): ?>
                                <option value="<?php echo htmlspecialchars($student['id']); ?>" <?php echo (isset($_GET['student_id']) && $_GET['student_id'] == $student['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($student['name'] . ' (' . $student['student_code'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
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
                        <label for="payment_method">طريقة الدفع:</label>
                        <input type="text" id="payment_method" name="payment_method" value="<?php echo isset($_GET['payment_method']) ? htmlspecialchars($_GET['payment_method']) : ''; ?>" placeholder="مثال: نقدي، تحويل">
                    </div>
                    <div class="filter-group">
                        <label for="search_description">بحث في الوصف:</label>
                        <input type="text" id="search_description" name="search_description" value="<?php echo isset($_GET['search_description']) ? htmlspecialchars($_GET['search_description']) : ''; ?>" placeholder="بحث بالوصف">
                    </div>
                    <div class="filter-group">
                        <button type="submit"><i class="fas fa-filter"></i> تصفية</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="table-container">
            <?php if (!empty($payments)): ?>
                <table>
                    <thead>
                        <tr>
                            <th>الطالب (الكود)</th>
                            <th>المبلغ المدفوع</th>
                            <th>تاريخ الدفع</th>
                            <th>طريقة الدفع</th>
                            <th>الوصف</th>
                            <th>تم التسجيل بواسطة</th>
                            <?php if ($can_add_edit_payment || $can_delete_payment): ?>
                                <th>الإجراءات</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($payment['student_name'] . ' (' . $payment['student_code'] . ')'); ?></td>
                                <td><?php echo number_format($payment['payment_amount'], 2); ?> جنيه</td>
                                <td><?php echo htmlspecialchars($payment['payment_date']); ?></td>
                                <td><?php echo htmlspecialchars($payment['payment_method'] ?: 'غير محدد'); ?></td>
                                <td><?php echo htmlspecialchars($payment['payment_description'] ?: 'لا يوجد'); ?></td>
                                <td><?php echo htmlspecialchars($payment['recorded_by']); ?></td>
                                <?php if ($can_add_edit_payment || $can_delete_payment): ?>
                                    <td class="action-buttons">
                                        <?php if ($can_add_edit_payment): ?>
                                            <a href="add_edit_payment.php?id=<?php echo htmlspecialchars($payment['payment_id']); ?>" class="edit-btn"><i class="fas fa-edit"></i> تعديل</a>
                                        <?php endif; ?>
                                        <?php if ($can_delete_payment): ?>
                                            <a href="payments.php?action=delete&id=<?php echo htmlspecialchars($payment['payment_id']); ?>" class="delete-btn" onclick="return confirm('هل أنت متأكد؟ سيتم حذف هذه الدفعة نهائياً وتحديث رصيد الطالب.');"><i class="fas fa-trash-alt"></i> حذف</a>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="summary-box">
                    إجمالي المتحصلات المعروضة: <strong><?php echo number_format($total_payments_displayed, 2); ?> جنيه</strong>
                </div>
            <?php else: ?>
                <p class="no-data">
                    <?php
                    if ($is_secretary && $target_teacher_profile_id === null) {
                        echo "لا يمكنك عرض المتحصلات لأن حسابك غير مرتبط بمدرس.";
                    } else if ($is_secretary) {
                        echo "لا توجد متحصلات لليوم " . date('Y-m-d') . ".";
                    } else {
                        echo "لا توجد متحصلات لعرضها بناءً على الفلاتر المحددة أو صلاحياتك.";
                    }
                    ?>
                </p>
            <?php endif; ?>
        </div>

        <?php include 'footer.php'; ?>
    </div>
</body>
</html>