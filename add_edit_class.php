<?php
// add_edit_class.php
require_once 'db_config.php';
require_once __DIR__ . '/functions.php'; // Ensure functions.php is included for role checks, sanitizeInput, logActivity, etc.

redirectIfNotLoggedIn();

$is_admin = isAdmin();
$current_user_id = $_SESSION['user_id'];
$class_id = null;
$class_data = [
    'class_name' => '',
    'class_code' => '',
    'teacher_id' => '', // Default empty - this will store a teachers.id
    'monthly_fee' => '0.00',
    'payment_frequency' => 'monthly'
];
$form_title = "إضافة مجموعة جديدة";
$error_message = '';

// Determine the associated teacher's profile ID (from teachers table) for the current user
$target_teacher_profile_id = null;
if (!$is_admin) {
    // Get the user_id of the teacher a secretary reports to, or the user_id of the teacher themselves
    $effective_user_id = isTeacher() ? $current_user_id : (isSecretary() ? getReportsToUserId($conn, $current_user_id) : null);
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


// If a teacher or secretary is adding a class, pre-select their teacher ID
if (!$is_admin && $target_teacher_profile_id !== null) {
    $class_data['teacher_id'] = $target_teacher_profile_id;
}


// Fetch list of teachers for the dropdown from the `teachers` table
$teachers = [];
$stmt_teachers_for_dropdown = $conn->prepare("SELECT id, name FROM teachers ORDER BY name ASC");
if ($stmt_teachers_for_dropdown) {
    $stmt_teachers_for_dropdown->execute();
    $result_teachers_for_dropdown = $stmt_teachers_for_dropdown->get_result();
    while ($row = $result_teachers_for_dropdown->fetch_assoc()) {
        $teachers[] = $row;
    }
    $stmt_teachers_for_dropdown->close();
}


// If a class ID is in the URL, it's an edit operation
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $class_id = sanitizeInput($_GET['id']);
    $form_title = "تعديل بيانات الفصل";

    $stmt = $conn->prepare("SELECT class_name, class_code, teacher_id, monthly_fee, payment_frequency FROM classes WHERE id = ?");
    $stmt->bind_param("i", $class_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 1) {
        $class_data = $result->fetch_assoc();

        // **Security Check**: If user is not an admin, ensure they own this class
        if (!$is_admin && $class_data['teacher_id'] !== $target_teacher_profile_id) {
            $_SESSION['message'] = "ليس لديك صلاحية لتعديل هذا الفصل.";
            $_SESSION['message_type'] = "error";
            header("Location: classes.php");
            exit();
        }

    } else {
        $_SESSION['message'] = "الفصل غير موجود.";
        $_SESSION['message_type'] = "error";
        header("Location: classes.php");
        exit();
    }
    $stmt->close();
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $class_name = sanitizeInput($_POST['class_name']);
    $class_code = sanitizeInput($_POST['class_code']);
    $monthly_fee = sanitizeInput($_POST['monthly_fee']);
    $payment_frequency = sanitizeInput($_POST['payment_frequency']);
    $teacher_id_from_form = sanitizeInput($_POST['teacher_id']);
    
    // Determine the teacher ID to save based on user role
    $teacher_id_to_save = $is_admin ? $teacher_id_from_form : $target_teacher_profile_id;

    if (empty($class_name) || empty($class_code)) {
        $error_message = "الرجاء ملء اسم وكود الفصل.";
    } elseif (!$is_admin && $teacher_id_to_save === null) {
        $error_message = "حسابك غير مرتبط بملف معلم. لا يمكن إضافة فصل.";
    } elseif ($is_admin && empty($teacher_id_to_save)) {
        $error_message = "يجب تحديد معلم مسؤول للفصل.";
    } else {
        // Check for duplicate class code for a specific teacher
        $code_check_sql = "SELECT id FROM classes WHERE class_code = ? AND teacher_id = ?";
        $code_check_params = [$class_code, $teacher_id_to_save];
        $code_check_param_types = "si";

        if ($class_id) {
            $code_check_sql .= " AND id != ?";
            $code_check_params[] = $class_id;
            $code_check_param_types .= "i";
        }
        
        $stmt_check_code = $conn->prepare($code_check_sql);
        $bind_args = [$code_check_param_types];
        foreach ($code_check_params as $key => &$value) {
            $bind_args[] = &$code_check_params[$key];
        }
        call_user_func_array([$stmt_check_code, 'bind_param'], $bind_args);
        $stmt_check_code->execute();
        $code_check_result = $stmt_check_code->get_result();

        if ($code_check_result->num_rows > 0) {
            $error_message = "كود الفصل هذا موجود بالفعل لدى هذا المعلم. الرجاء اختيار كود آخر.";
        } else {
            if ($class_id) {
                $stmt = $conn->prepare("UPDATE classes SET class_name = ?, class_code = ?, teacher_id = ?, monthly_fee = ?, payment_frequency = ? WHERE id = ?");
                $stmt->bind_param("ssidsi", $class_name, $class_code, $teacher_id_to_save, $monthly_fee, $payment_frequency, $class_id);
                
                if ($stmt->execute()) {
                    $_SESSION['message'] = "تم تحديث بيانات الفصل بنجاح.";
                    $_SESSION['message_type'] = "success";
                    header("Location: classes.php");
                    exit();
                } else {
                    $error_message = "خطأ في تحديث بيانات الفصل: " . $conn->error;
                }
            } else {
                $stmt = $conn->prepare("INSERT INTO classes (class_name, class_code, teacher_id, monthly_fee, payment_frequency) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("sidsi", $class_name, $class_code, $teacher_id_to_save, $monthly_fee, $payment_frequency);
                
                if ($stmt->execute()) {
                    $_SESSION['message'] = "تم إضافة الفصل بنجاح.";
                    $_SESSION['message_type'] = "success";
                    header("Location: classes.php");
                    exit();
                } else {
                    $error_message = "خطأ في إضافة الفصل: " . $conn->error;
                }
            }
            $stmt->close();
        }
        $stmt_check_code->close();
    }
    if (!empty($error_message)) {
        $class_data['class_name'] = $class_name;
        $class_data['class_code'] = $class_code;
        $class_data['teacher_id'] = $teacher_id_to_save;
        $class_data['monthly_fee'] = $monthly_fee;
        $class_data['payment_frequency'] = $payment_frequency;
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
            background-color: #eef2f6;
            display: flex;
            flex-direction: column;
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
            <h1><?php echo $form_title; ?></h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars($is_admin ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <div class="form-container">
            <h2><?php echo $form_title; ?></h2>
            <?php if (!empty($error_message)): ?>
                <div class="error-message"><?php echo $error_message; ?></div>
            <?php endif; ?>
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . ($class_id ? "?id=" . $class_id : ''); ?>" method="post">
                <div class="form-group">
                    <label for="class_name">اسم المجموعة <span style="color: red;">*</span></label>
                    <input type="text" id="class_name" name="class_name" value="<?php echo htmlspecialchars($class_data['class_name']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="class_code">كود المجموعة (حرف فريد، مثال: A, B, C): <span style="color: red;">*</span></label>
                    <input type="text" id="class_code" name="class_code" value="<?php echo htmlspecialchars($class_data['class_code']); ?>" maxlength="10" required>
                </div>
                <div class="form-group">
                    <label for="teacher_id">المعلم المسؤول:</label>
                    <select id="teacher_id" name="teacher_id" <?php echo isTeacher() && !$is_admin ? 'disabled' : ''; ?>>
                        <option value="">-- اختر معلماً --</option>
                        <?php foreach ($teachers as $teacher): ?>
                            <option value="<?php echo $teacher['id']; ?>" <?php echo ($class_data['teacher_id'] == $teacher['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($teacher['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isTeacher() && !$is_admin): ?>
                        <input type="hidden" name="teacher_id" value="<?php echo $target_teacher_profile_id; ?>">
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="monthly_fee">الرسوم الشهرية للمجموعة: <span style="color: red;">*</span></label>
                    <input type="number" step="0.01" id="monthly_fee" name="monthly_fee" value="<?php echo htmlspecialchars($class_data['monthly_fee'] ?? '0.00'); ?>" required>
                </div>
                <div class="form-group">
                    <label for="payment_frequency">تكرار الدفع: <span style="color: red;">*</span></label>
                    <select id="payment_frequency" name="payment_frequency" required>
                        <option value="monthly" <?php echo ($class_data['payment_frequency'] == 'monthly') ? 'selected' : ''; ?>>شهري</option>
                        <option value="bi-weekly" <?php echo ($class_data['payment_frequency'] == 'bi-weekly') ? 'selected' : ''; ?>>نصف شهري</option>
                    </select>
                </div>
                <div class="form-actions">
                    <a href="classes.php" class="btn-cancel"><i class="fas fa-times-circle"></i> إلغاء</a>
                    <button type="submit" class="btn-submit"><i class="fas fa-save"></i> حفظ</button>
                </div>
            </form>
        </div>
        <?php include 'footer.php'; ?>
    </div>
</body>
</html>