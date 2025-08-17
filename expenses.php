<?php
// expenses.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$current_user_id = $_SESSION['user_id'];
$current_user_role = $_SESSION['role'];
$expenses = [];
$total_expenses_displayed = 0;
$message = '';
$message_type = '';

$is_admin = isAdmin();
$is_secretary = isSecretary();
$is_teacher = isTeacher();

$can_view_all_expenses_with_filters = $is_admin;
$can_view_my_expenses_only = $is_teacher || $is_secretary; // Teachers and Secretaries can view their own expenses
$can_add_edit_delete_expense = $is_admin || $is_secretary || $is_teacher; // ALL of them can add, edit, or delete their own expense

// --- معالجة عمليات الحذف ---
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    if (!$can_add_edit_delete_expense) {
        $_SESSION['message'] = "ليس لديك صلاحية لحذف المصروفات.";
        $_SESSION['message_type'] = "error";
        header("Location: expenses.php");
        exit();
    }

    $expense_id = sanitizeInput($_GET['id']);
    
    // Check if the user is authorized to delete this specific expense
    $stmt_check_owner = $conn->prepare("SELECT recorded_by_user_id FROM expenses WHERE id = ?");
    if ($stmt_check_owner) {
        $stmt_check_owner->bind_param("i", $expense_id);
        $stmt_check_owner->execute();
        $result_check_owner = $stmt_check_owner->get_result();
        if ($row = $result_check_owner->fetch_assoc()) {
            if (!$is_admin && $row['recorded_by_user_id'] !== $current_user_id) {
                $_SESSION['message'] = "ليس لديك صلاحية لحذف هذا المصروف.";
                $_SESSION['message_type'] = "error";
                header("Location: expenses.php");
                exit();
            }
        }
        $stmt_check_owner->close();
    }

    $stmt = $conn->prepare("DELETE FROM expenses WHERE id = ?");
    $stmt->bind_param("i", $expense_id);
    if ($stmt->execute()) {
        $_SESSION['message'] = "تم حذف المصروف بنجاح.";
        $_SESSION['message_type'] = "success";
        logActivity($conn, 'delete_expense', 'Deleted expense ID: ' . $expense_id . ' by user ID: ' . $current_user_id);
    } else {
        $_SESSION['message'] = "خطأ في حذف المصروف: " . $conn->error;
        $_SESSION['message_type'] = "error";
        logActivity($conn, 'delete_expense_failed', 'Failed to delete expense ID: ' . $expense_id . ' - Error: ' . $conn->error . ' by user ID: ' . $current_user_id);
    }
    $stmt->close();
    header("Location: expenses.php");
    exit();
}

// --- استعلام لجلب بيانات المصروفات ---
$sql = "SELECT e.*, u.username AS recorded_by_username FROM expenses e LEFT JOIN users u ON e.recorded_by_user_id = u.id";

$conditions = [];
$params = [];
$param_types = "";

if ($is_teacher) {
    // Teachers see their own expenses and expenses recorded by their secretaries
    $users_to_view_expenses = [$current_user_id];
    $stmt_secretaries = $conn->prepare("SELECT id FROM users WHERE reports_to_user_id = ? AND role = 'secretary'");
    if ($stmt_secretaries) {
        $stmt_secretaries->bind_param("i", $current_user_id);
        $stmt_secretaries->execute();
        $result_secretaries = $stmt_secretaries->get_result();
        while ($row = $result_secretaries->fetch_assoc()) {
            $users_to_view_expenses[] = $row['id'];
        }
        $stmt_secretaries->close();
    }
    $in_placeholders = implode(',', array_fill(0, count($users_to_view_expenses), '?'));
    $conditions[] = "e.recorded_by_user_id IN (" . $in_placeholders . ")";
    $params = array_merge($params, $users_to_view_expenses);
    $param_types .= str_repeat('i', count($users_to_view_expenses));
} elseif ($is_secretary) {
    // Secretaries only see their own expenses recorded on the current day
    $conditions[] = "e.recorded_by_user_id = ?";
    $params[] = $current_user_id;
    $param_types .= "i";
    $conditions[] = "e.expense_date = CURDATE()";
}

if ($can_view_all_expenses_with_filters) {
    if (isset($_GET['start_date']) && !empty($_GET['start_date'])) {
        $conditions[] = "e.expense_date >= ?";
        $params[] = sanitizeInput($_GET['start_date']);
        $param_types .= "s";
    }
    if (isset($_GET['end_date']) && !empty($_GET['end_date'])) {
        $conditions[] = "e.expense_date <= ?";
        $params[] = sanitizeInput($_GET['end_date']);
        $param_types .= "s";
    }
    if (isset($_GET['type']) && !empty($_GET['type'])) {
        $conditions[] = "e.type LIKE ?";
        $params[] = "%" . sanitizeInput($_GET['type']) . "%";
        $param_types .= "s";
    }
    if (isset($_GET['search_description']) && !empty($_GET['search_description'])) {
        $conditions[] = "e.description LIKE ?";
        $params[] = "%" . sanitizeInput($_GET['search_description']) . "%";
        $param_types .= "s";
    }
}

if (!empty($conditions)) {
    $sql .= " WHERE " . implode(" AND ", $conditions);
}

$sql .= " ORDER BY e.expense_date DESC, e.created_at DESC";

if (!empty($params)) {
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $bind_params = [$param_types];
        foreach ($params as &$param) {
            $bind_params[] = &$param;
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        error_log("SQL Prepare Error: " . $conn->error);
        $result = null;
    }
} else {
    $result = $conn->query($sql);
}

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $expenses[] = $row;
        $total_expenses_displayed += $row['amount'];
    }
}
if (isset($stmt)) {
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
    <title>إدارة المصروفات - السكرتير الذكي</title>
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
        .expense-filters {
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
        .expense-filters:hover {
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
        }
        .expense-filters .filter-group {
            flex: 1;
            min-width: 180px;
        }
        .expense-filters .filter-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        .expense-filters select,
        .expense-filters input[type="text"],
        .expense-filters input[type="date"] {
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
        .expense-filters select:focus,
        .expense-filters input[type="text"]:focus,
        .expense-filters input[type="date"]:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 0.25rem rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .expense-filters button {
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
        .expense-filters button:hover {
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
            color: #e74c3c;
            font-size: 1.3em;
            margin-left: 8px;
            font-weight: 800;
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
            <li><a href="attendance.php" class="active"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php" class="active"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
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
            <h1>إدارة المصروفات</h1>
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

        <?php if ($can_add_edit_delete_expense): ?>
            <div class="add-button-container">
                <a href="add_edit_expense.php" class="add-button"><i class="fas fa-plus-circle"></i> إضافة مصروف جديد</a>
            </div>
        <?php endif; ?>
        
        <?php if ($can_view_all_expenses_with_filters): ?>
            <div class="expense-filters">
                <form method="GET" action="">
                    <div class="filter-group">
                        <label for="start_date">من تاريخ:</label>
                        <input type="date" id="start_date" name="start_date" value="<?php echo isset($_GET['start_date']) ? htmlspecialchars($_GET['start_date']) : ''; ?>">
                    </div>
                    <div class="filter-group">
                        <label for="end_date">إلى تاريخ:</label>
                        <input type="date" id="end_date" name="end_date" value="<?php echo isset($_GET['end_date']) ? htmlspecialchars($_GET['end_date']) : ''; ?>">
                    </div>
                    <div class="filter-group">
                        <label for="type">نوع المصروف:</label>
                        <input type="text" id="type" name="type" value="<?php echo isset($_GET['type']) ? htmlspecialchars($_GET['type']) : ''; ?>" placeholder="مثال: إيجار، مرتبات">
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
            <?php if (!empty($expenses)): ?>
            <table>
                <thead>
                    <tr>
                        <th>التاريخ</th>
                        <th>الوصف</th>
                        <th>النوع</th>
                        <th>المبلغ</th>
                        <?php if ($can_add_edit_delete_expense): ?>
                            <th>الإجراءات</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($expenses as $expense): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($expense['expense_date']); ?></td>
                        <td><?php echo htmlspecialchars($expense['description']); ?></td>
                        <td><?php echo htmlspecialchars($expense['type']); ?></td>
                        <td><?php echo number_format($expense['amount'], 2); ?> جنيه</td>
                        <?php if ($can_add_edit_delete_expense): ?>
                            <td class="action-buttons">
                                <a href="add_edit_expense.php?id=<?php echo htmlspecialchars($expense['id']); ?>" class="edit-btn"><i class="fas fa-edit"></i> تعديل</a>
                                <a href="expenses.php?action=delete&id=<?php echo htmlspecialchars($expense['id']); ?>" class="delete-btn" onclick="return confirm('هل أنت متأكد أنك تريد حذف هذا المصروف؟');"><i class="fas fa-trash-alt"></i> حذف</a>
                            </td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="summary-box">
                إجمالي المصروفات المعروضة: <strong><?php echo number_format($total_expenses_displayed, 2); ?> جنيه</strong>
            </div>
            <?php else: ?>
                <p class="no-data">لا توجد مصروفات لعرضها.</p>
            <?php endif; ?>
        </div>
        
        <?php include 'footer.php'; ?>
    </div>
</body>
</html>