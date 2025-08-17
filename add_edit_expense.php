<?php
// add_edit_expense.php
session_start(); // Ensure session is started at the very beginning
require_once 'db_config.php';
require_once 'functions.php'; // Include your functions file

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Set timezone to ensure consistent date/time handling
date_default_timezone_set('Africa/Cairo'); // Adjust to your server's timezone or a consistent one

redirectIfNotLoggedIn();

$expense_id = null;
$expense_data = [
    'description' => '',
    'amount' => '',
    'expense_date' => date('Y-m-d'), // تاريخ اليوم افتراضياً
    'type' => '',
    'recorded_by_user_id' => '' // New field to hold the user ID
];
$form_title = "إضافة مصروف جديد";
$error_message = '';

// Check permissions based on who is logged in
$current_user_id = $_SESSION['user_id'];
$is_admin = isAdmin();
$is_secretary = isSecretary();
$is_teacher = isTeacher(); // Added teacher role check

// Only admin, secretary or teacher can add/edit expenses
if (!$is_admin && !$is_secretary && !$is_teacher) {
    $_SESSION['message'] = "ليس لديك صلاحية لإضافة أو تعديل المصروفات.";
    $_SESSION['message_type'] = "error";
    header("Location: expenses.php");
    exit();
}

// إذا كان هناك معرف مصروف في الرابط، فهذا يعني أننا في وضع التعديل
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $expense_id = sanitizeInput($_GET['id']);
    $form_title = "تعديل المصروف";

    // Fetch expense data, including recorded_by_user_id
    $stmt = $conn->prepare("SELECT * FROM expenses WHERE id = ?");
    $stmt->bind_param("i", $expense_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 1) {
        $fetched_expense_data = $result->fetch_assoc();
        
        // Permission check for editing:
        // Admin can edit any expense.
        // Secretary/Teacher can only edit expenses they recorded.
        if (!$is_admin && $fetched_expense_data['recorded_by_user_id'] !== $current_user_id) {
            $_SESSION['message'] = "ليس لديك الصلاحية لتعديل هذا المصروف.";
            $_SESSION['message_type'] = "error";
            header("Location: expenses.php");
            exit();
        }

        $expense_data = $fetched_expense_data;

    } else {
        $_SESSION['message'] = "المصروف غير موجود.";
        $_SESSION['message_type'] = "error";
        header("Location: expenses.php");
        exit();
    }
    $stmt->close();
}

// معالجة بيانات النموذج عند الإرسال
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $description = sanitizeInput($_POST['description']);
    $amount = sanitizeInput($_POST['amount']);
    $expense_date = sanitizeInput($_POST['expense_date']);
    $type = sanitizeInput($_POST['type']);

    if (empty($description) || empty($amount) || empty($expense_date)) {
        $error_message = "الرجاء ملء جميع الحقول المطلوبة (الوصف، المبلغ، التاريخ).";
    } elseif (!is_numeric($amount) || $amount <= 0) {
        $error_message = "المبلغ يجب أن يكون رقماً إيجابياً.";
    } else {
        if ($expense_id) {
            // تحديث المصروف الموجود
            $stmt = $conn->prepare("UPDATE expenses SET description = ?, amount = ?, expense_date = ?, type = ?, recorded_by_user_id = ? WHERE id = ?");
            if ($stmt === false) {
                error_log("SQL Prepare Error (update expense): " . $conn->error);
                $error_message = "حدث خطأ أثناء تحضير استعلام التحديث.";
            } else {
                $stmt->bind_param("sdsisi", $description, $amount, $expense_date, $type, $current_user_id, $expense_id);
                if ($stmt->execute()) {
                    // إضافة تسجيل النشاط هنا
                    logActivity($conn, 'edit_expense', 'تم تحديث مصروف (ID: ' . $expense_id . ') إلى: ' . $description . ' بقيمة ' . $amount . ' جنيه.');
                    $_SESSION['message'] = "تم تحديث المصروف بنجاح.";
                    $_SESSION['message_type'] = "success";
                    header("Location: expenses.php");
                    exit();
                } else {
                    $error_message = "خطأ في تحديث المصروف: " . $stmt->error;
                }
            }
        } else {
            // إضافة مصروف جديد
            $stmt = $conn->prepare("INSERT INTO expenses (description, amount, expense_date, type, recorded_by_user_id) VALUES (?, ?, ?, ?, ?)");
            if ($stmt === false) {
                error_log("SQL Prepare Error (insert expense): " . $conn->error);
                $error_message = "حدث خطأ أثناء تحضير استعلام الإضافة.";
            } else {
                $stmt->bind_param("sdsis", $description, $amount, $expense_date, $type, $current_user_id);
                if ($stmt->execute()) {
                    // إضافة تسجيل النشاط هنا
                    logActivity($conn, 'add_expense', 'تم إضافة مصروف جديد: ' . $description . ' بقيمة ' . $amount . ' جنيه.');
                    $_SESSION['message'] = "تم إضافة المصروف بنجاح.";
                    $_SESSION['message_type'] = "success";
                    header("Location: expenses.php");
                    exit();
                } else {
                    $error_message = "خطأ في إضافة المصروف: " . $stmt->error;
                }
            }
        }
        if ($stmt) $stmt->close();
    }
    // في حالة وجود خطأ، تأكد من استعادة بيانات النموذج للعرض
    if (!empty($error_message)) {
        $expense_data['description'] = $description;
        $expense_data['amount'] = $amount;
        $expense_data['expense_date'] = $expense_date;
        $expense_data['type'] = $type;
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $form_title; ?> - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* الأنماط الأساسية والمشتركة لكل الصفحات */
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6; /* لون خلفية فاتح وناعم جدا */
            display: flex;
            flex-direction: column;
            direction: rtl;
            text-align: right;
            color: #2c3e50; /* لون نص أساسي أزرق غامق */
            min-height: 100vh;
            line-height: 1.6;
        }
        .sidebar {
            width: 250px;
            background-color: #2c3b41; /* لون أزرق كحلي داكن */
            color: #ffffff;
            padding: 20px;
            box-shadow: 4px 0 15px rgba(0, 0, 0, 0.2); /* ظل أقوى */
            height: 100vh;
            position: fixed;
            top: 0;
            right: 0;
            overflow-y: auto;
            border-left: 1px solid #4a627a; /* خط فاصل خفيف */
            z-index: 1000; /* لضمان ظهوره فوق أي محتوى آخر */
        }
        .sidebar h2 {
            text-align: center;
            margin-bottom: 30px;
            color: #4CAF50; /* أخضر زمردي */
            font-size: 26px; /* حجم خط أكبر */
            font-weight: 800; /* خط أثقل */
            border-bottom: 2px solid #4a627a; /* خط فاصل أسمك */
            padding-bottom: 15px;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.3);
        }
        .sidebar ul {
            list-style: none;
            padding: 0;
        }
        .sidebar ul li {
            margin-bottom: 8px; /* مسافة أقل بين العناصر */
        }
        .sidebar ul li a {
            display: block;
            color: #e0e0e0; /* لون نص فاتح */
            text-decoration: none;
            padding: 14px 20px; /* بادينج أكبر */
            border-radius: 10px; /* حواف دائرية أكبر */
            transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease;
            font-size: 1.1rem; /* حجم خط أكبر */
            font-weight: 600;
            display: flex; /* لترتيب الأيقونات والنص */
            align-items: center;
            gap: 12px; /* مسافة بين الأيقونة والنص */
        }
        .sidebar ul li a i {
            color: #fbc02d; /* أيقونات باللون الذهبي */
            font-size: 1.2em; /* حجم أيقونة أكبر */
        }
        .sidebar ul li a:hover, .sidebar ul li a.active {
            background-color: #4CAF50; /* أخضر زمردي عند التحويم */
            color: #ffffff;
            transform: translateX(-5px); /* حركة جانبية */
            box-shadow: 2px 2px 10px rgba(0, 123, 255, 0.3); /* ظل خفيف */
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
        /* أنماط النموذج العام (add_edit_*.php) */
        .form-container {
            background-color: #ffffff;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
            max-width: 650px;
            margin: 40px auto;
            border: 1px solid #dcdfe4;
        }
        .form-container h2 {
            text-align: center;
            color: #34495e;
            margin-bottom: 35px;
            font-size: 36px;
            font-weight: 800;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.1);
            letter-spacing: 0.5px;
        }
        .form-group {
            margin-bottom: 25px;
        }
        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group input[type="date"],
        .form-group input[type="email"],
        .form-group input[type="password"],
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 16px 22px;
            border: 1px solid #aebac9;
            border-radius: 10px;
            font-size: 18px;
            box-sizing: border-box;
            background-color: #fcfdfe;
            color: #4a4a4a;
            transition: all 0.4s ease-in-out;
        }
        .form-group input[type="text"]:focus,
        .form-group input[type="number"]:focus,
        .form-group input[type="date"]:focus,
        .form-group input[type="email"]:focus,
        .form-group input[type="password"]:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            border-color: #4CAF50;
            outline: none;
            box-shadow: 0 0 0 0.35rem rgba(76, 175, 80, 0.25);
        }
        .form-group input[readonly],
        .form-group select[disabled] {
            background-color: #eceff1;
            cursor: not-allowed;
            color: #6c757d;
            border-color: #dcdfe4;
        }
        textarea {
            resize: vertical;
            min-height: 100px;
        }
        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 20px;
            margin-top: 35px;
        }
        .btn-submit {
            padding: 16px 35px;
            background: linear-gradient(to right, #4CAF50, #8BC34A);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 19px;
            cursor: pointer;
            transition: all 0.4s ease-in-out;
            font-weight: 800;
            letter-spacing: 0.5px;
            box-shadow: 0 8px 30px rgba(76, 175, 80, 0.4);
        }
        .btn-submit:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50);
            transform: translateY(-3px);
            box-shadow: 0 12px 40px rgba(76, 175, 80, 0.55);
        }
        .btn-cancel {
            padding: 16px 35px;
            background: linear-gradient(to right, #7f8c8d, #95a5a6);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 19px;
            cursor: pointer;
            transition: all 0.4s ease-in-out;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-decoration: none;
            box-shadow: 0 6px 20px rgba(127, 140, 141, 0.3);
        }
        .btn-cancel:hover {
            background: linear-gradient(to right, #95a5a6, #7f8c8d);
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(127, 140, 141, 0.45);
        }
        .error-message {
            color: #e74c3c;
            background-color: #ffebee;
            border: 1px solid #ffb2b2;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            margin-bottom: 25px;
            font-size: 1.05rem;
            font-weight: 600;
        }
        #student_name_display {
            margin-top: 8px;
            font-weight: 700;
            color: #28a745;
            font-size: 0.95rem;
        }
        .student-lookup-feedback.error {
            color: #e74c3c;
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
    </style>
</head>
<body>
    <div class="sidebar">
        <h2><i class="fas fa-robot"></i> السكرتير الذكي</h2>
        <ul>
            <li><a href="index.php"><i class="fas fa-tachometer-alt"></i> لوحة التحكم</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> إدارة الطلاب</a></li>
            <li><a href="teachers.php"><i class="fas fa-chalkboard-teacher"></i> إدارة المعلمين</a></li>
            <li><a href="classes.php" class="active"><i class="fas fa-users-class"></i> إدارة الفصول</a></li>
            <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
            <li><a href="attendance.php"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php" class="active"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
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
            <h1><?php echo $form_title; ?></h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role']) && $_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <div class="form-container">
            <h2><?php echo $form_title; ?></h2>
            <?php if (!empty($error_message)): ?>
                <div class="error-message"><?php echo $error_message; ?></div>
            <?php endif; ?>
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . ($expense_id ? "?id=" . $expense_id : ''); ?>" method="post">
                <div class="form-group">
                    <label for="description">الوصف: <span style="color: red;">*</span></label>
                    <textarea id="description" name="description" required><?php echo htmlspecialchars($expense_data['description']); ?></textarea>
                </div>
                <div class="form-group">
                    <label for="amount">المبلغ: <span style="color: red;">*</span></label>
                    <input type="number" step="0.01" id="amount" name="amount" value="<?php echo htmlspecialchars($expense_data['amount']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="expense_date">تاريخ المصروف: <span style="color: red;">*</span></label>
                    <input type="date" id="expense_date" name="expense_date" value="<?php echo htmlspecialchars($expense_data['expense_date']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="type">نوع المصروف:</label>
                    <input type="text" id="type" name="type" value="<?php echo htmlspecialchars($expense_data['type']); ?>" placeholder="مثال: إيجار، مرتبات، مستلزمات">
                </div>
                <div class="form-actions">
                    <a href="expenses.php" class="btn-cancel"><i class="fas fa-times-circle"></i> إلغاء</a>
                    <button type="submit" class="btn-submit"><i class="fas fa-save"></i> حفظ</button>
                </div>
            </form>
        </div>
    </body>
</html>
<?php
if ($conn && $conn->ping()) {
    $conn->close();
}
?>