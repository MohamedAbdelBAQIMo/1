<?php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php'; // تأكد من تضمين functions.php لدوال مثل redirectIfNotLoggedIn, isAdmin, sanitizeInput
redirectIfNotLoggedIn(); // تأكد من تسجيل الدخول

$user_features = getUserSubscriptionFeatures($conn);

// التحقق من ميزة إدارة الامتحانات (exam_management)
if (!isset($user_features['exam_management']) || $user_features['exam_management'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية لإدارة التسميعات. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php"); // أو صفحة أخرى لإظهار رسالة الخطأ
    exit();
}

$recitation_id = isset($_GET['id']) ? sanitizeInput($_GET['id']) : null;
$edit_mode = ($recitation_id !== null);

$title = '';
$description = '';
$recitation_date = date('Y-m-d');
$class_id = '';
$teacher_id = ''; // هذا سيخزن teachers.id الخاص بالمعلم
$page_title = $edit_mode ? 'تعديل التسميعة' : 'إضافة تسميعة جديدة';

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$current_user_id = $_SESSION['user_id'];
$current_username = $_SESSION['username'] ?? 'غير معروف';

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
    if ($target_teacher_profile_id === null) {
        $_SESSION['message'] = "حسابك غير مرتبط بملف معلم. ليس لديك صلاحية لإدارة التسميعات.";
        $_SESSION['message_type'] = "error";
        header("Location: manage_recitations.php");
        exit();
    }
}
// ---------------------------------------------


// جلب الفصول للقائمة المنسدلة بناءً على صلاحيات المستخدم
$classes = [];
$sql_classes = "SELECT id, class_name, class_code FROM classes";
$params_classes = [];
$param_types_classes = "";
if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_classes .= " WHERE teacher_id = ?";
    $params_classes[] = $target_teacher_profile_id;
    $param_types_classes .= "i";
} elseif (!$is_admin && $target_teacher_profile_id === null) {
    $sql_classes .= " WHERE 1 = 0";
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
    error_log("Error fetching classes for dropdown: " . $conn->error);
}


// جلب المعلمين للقائمة المنسدلة (من جدول teachers)
$teachers_dropdown = [];
$sql_teachers_dropdown = "SELECT id, name FROM teachers ORDER BY name ASC";
$stmt_teachers_dropdown = $conn->prepare($sql_teachers_dropdown);
if ($stmt_teachers_dropdown) {
    $stmt_teachers_dropdown->execute();
    $result_teachers_dropdown = $stmt_teachers_dropdown->get_result();
    while ($row = $result_teachers_dropdown->fetch_assoc()) {
        $teachers_dropdown[] = $row;
    }
    $stmt_teachers_dropdown->close();
}


if (!$edit_mode || !$is_admin) {
    $teacher_id = $target_teacher_profile_id;
}


if ($edit_mode) {
    $stmt = $conn->prepare("SELECT title, description, recitation_date, class_id, teacher_id FROM recitations WHERE id = ?");
    $stmt->bind_param("i", $recitation_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $recitation_data = $result->fetch_assoc();
        $title = $recitation_data['title'];
        $description = $recitation_data['description'];
        $recitation_date = $recitation_data['recitation_date'];
        $class_id = $recitation_data['class_id'];
        $teacher_id = $recitation_data['teacher_id'];

        if (!$is_admin && $recitation_data['teacher_id'] !== $target_teacher_profile_id) {
            $_SESSION['message'] = "ليس لديك صلاحية لتعديل هذه التسميعة.";
            $_SESSION['message_type'] = "error";
            header("Location: manage_recitations.php");
            exit();
        }

    } else {
        $_SESSION['message'] = "التسميعة غير موجودة.";
        $_SESSION['message_type'] = "error";
        header("Location: manage_recitations.php");
        exit();
    }
    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = sanitizeInput($_POST['title']);
    $description = sanitizeInput($_POST['description']);
    $recitation_date = sanitizeInput($_POST['recitation_date']);
    $submitted_class_id = !empty($_POST['class_id']) ? sanitizeInput($_POST['class_id']) : null;
    $submitted_teacher_id = !empty($_POST['teacher_id']) ? sanitizeInput($_POST['teacher_id']) : null;

    $teacher_id_to_save = $is_admin ? $submitted_teacher_id : $target_teacher_profile_id;

    $is_class_authorized = false;
    if ($is_admin || $submitted_class_id === null) {
        $is_class_authorized = true;
    } else {
        foreach ($classes as $class_item) {
            if ($class_item['id'] == $submitted_class_id) {
                $is_class_authorized = true;
                break;
            }
        }
    }

    if (empty($title) || empty($recitation_date)) {
        $_SESSION['message'] = "الرجاء ملء حقول العنوان والتاريخ.";
        $_SESSION['message_type'] = "error";
    } elseif (!$is_class_authorized) {
        $_SESSION['message'] = "الفصل المحدد غير موجود أو ليس لديك صلاحية إدارته.";
        $_SESSION['message_type'] = "error";
    } else {
        if ($edit_mode) {
            $stmt = $conn->prepare("UPDATE recitations SET title = ?, description = ?, recitation_date = ?, class_id = ?, teacher_id = ? WHERE id = ?");
            $stmt->bind_param("sssiii", $title, $description, $recitation_date, $submitted_class_id, $teacher_id_to_save, $recitation_id);
            if ($stmt->execute()) {
                $_SESSION['message'] = "تم تحديث التسميعة بنجاح.";
                $_SESSION['message_type'] = "success";
                logActivity($conn, 'update_recitation', 'Updated recitation: ' . $title . ' (ID: ' . $recitation_id . ')');
                header("Location: manage_recitations.php");
                exit();
            } else {
                $_SESSION['message'] = "خطأ في تحديث التسميعة: " . $conn->error;
                $_SESSION['message_type'] = "error";
                logActivity($conn, 'update_recitation_failed', 'Failed to update recitation ID: ' . $recitation_id . ' - Error: ' . $conn->error);
            }
        } else {
            $stmt = $conn->prepare("INSERT INTO recitations (title, description, recitation_date, class_id, teacher_id) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssii", $title, $description, $recitation_date, $submitted_class_id, $teacher_id_to_save);
            if ($stmt->execute()) {
                $new_recitation_id = $conn->insert_id;
                $_SESSION['message'] = "تم إضافة التسميعة بنجاح. يمكنك الآن إضافة أسئلة لها.";
                $_SESSION['message_type'] = "success";
                logActivity($conn, 'add_recitation', 'Added new recitation: ' . $title . ' (ID: ' . $new_recitation_id . ')');
                header("Location: add_edit_recitation_questions.php?recitation_id=" . $new_recitation_id);
                exit();
            } else {
                $_SESSION['message'] = "خطأ في إضافة التسميعة: " . $conn->error;
                $_SESSION['message_type'] = "error";
                logActivity($conn, 'add_recitation_failed', 'Failed to add recitation: ' . $title . ' - Error: ' . $conn->error);
            }
        }
        $stmt->close();
    }
    if (!empty($_SESSION['message_type']) && $_SESSION['message_type'] === 'error') {
        $title = sanitizeInput($_POST['title']);
        $description = sanitizeInput($_POST['description']);
        $recitation_date = sanitizeInput($_POST['recitation_date']);
        $class_id = $submitted_class_id;
        $teacher_id = $teacher_id_to_save;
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
    <title><?php echo htmlspecialchars($page_title); ?> - السكرتير الذكي</title>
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
        /* أنماط النموذج المحسّنة (Form styles) */
        .form-container {
            background-color: #ffffff;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
            margin-bottom: 40px;
            border: 2px solid #e0e6ed;
            transition: all 0.3s ease;
        }
        .form-container:hover {
            box-shadow: 0 15px 55px rgba(0, 0, 0, 0.22);
        }
        .form-group {
            margin-bottom: 25px;
        }
        .form-group label {
            display: block;
            margin-bottom: 12px;
            font-weight: 800;
            color: #2c3e50;
            font-size: 1.15rem;
            position: relative;
        }
        .form-group label::after {
            content: '';
            position: absolute;
            right: 0;
            bottom: 0;
            width: 30px;
            height: 3px;
            background-color: #4CAF50;
            border-radius: 5px;
        }
        .form-group input[type="text"],
        .form-group input[type="date"],
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 15px 20px;
            border: 1px solid #aebac9;
            border-radius: 12px;
            font-size: 1.05rem;
            background-color: #fcfdfe;
            color: #4a4a4a;
            box-sizing: border-box;
            transition: all 0.3s ease;
            box-shadow: inset 0 1px 3px rgba(0, 0, 0, 0.08);
        }
        .form-group input[type="text"]:focus,
        .form-group input[type="date"]:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            border-color: #3498db;
            box-shadow: 0 0 0 0.25rem rgba(52, 152, 219, 0.25), inset 0 1px 3px rgba(0, 0, 0, 0.1);
            outline: none;
        }
        .btn-submit {
            background: linear-gradient(to right, #4CAF50, #28a745);
            color: white;
            border: none;
            padding: 16px 35px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 1.2rem;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 8px 25px rgba(76, 175, 80, 0.4);
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        .btn-submit:hover {
            background: linear-gradient(to right, #28a745, #4CAF50);
            transform: translateY(-4px);
            box-shadow: 0 12px 35px rgba(76, 175, 80, 0.55);
        }
        .btn-secondary {
            background-color: #6c757d;
            color: white;
            border: none;
            padding: 16px 35px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 1.2rem;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 8px 25px rgba(108, 117, 125, 0.4);
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        .btn-secondary:hover {
            background-color: #5a6268;
            transform: translateY(-4px);
            box-shadow: 0 12px 35px rgba(108, 117, 125, 0.55);
        }
        /* أنماط رسائل الفلاش المشتركة */
        .flash-message {
            padding: 22px;
            margin-bottom: 35px;
            border-radius: 15px;
            font-weight: 700;
            text-align: center;
            font-size: 1.2rem;
            box-shadow: 0 6px 20px rgba(0,0,0,0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            border-left: 8px solid;
        }
        .flash-message i {
            font-size: 1.5em;
        }
        .flash-message.success {
            background-color: #e8f5e9;
            color: #28a745;
            border-color: #28a745;
        }
        .flash-message.error {
            background-color: #ffebee;
            color: #e74c3c;
            border-color: #e74c3c;
        }
        .flash-message.info {
            background-color: #e3f2fd;
            color: #3498db;
            border-color: #3498db;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <h2><i class="fas fa-robot"></i> السكرتير الذكي</h2>
        <ul>
            <li><a href="index.php" class="active"><i class="fas fa-tachometer-alt"></i> لوحة التحكم</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> إدارة الطلاب</a></li>
            <li><a href="teachers.php"><i class="fas fa-chalkboard-teacher"></i> إدارة المعلمين</a></li>
            <li><a href="classes.php"><i class="fas fa-users-class"></i> المجموعات</a></li>
            <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
            <li><a href="attendance.php"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
            <li><a href="payments.php"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <li><a href="leaderboard.php"><i class="fas fa-chart-line"></i>جدول الترتيب</a></li>
            <li><a href="notifications.php"><i class="fas fa-chart-line"></i>الاشعارات</a></li>
            <li><a href="ai_assistant.php"><i class="fas fa-chart-line"></i>المساعد</a></li>
            <li><a href="print_student_cards.php"><i class="fas fa-chart-line"></i>طباعة أكواد الطلاب</a></li>
            <li><a href="add_warning.php"><i class="fas fa-chart-line"></i>إضافة ملاحظة/إنذار</a></li>
            <li><a href="add_communication.php"><i class="fas fa-chart-line"></i>إضافة سجل تواصل مع ولي الأمر</a></li>
            <li><a href="manage_recitations.php"><i class="fas fa-book-reader"></i> إدارة التسميعات</a></li>
            <li><a href="add_edit_recitation.php" class="active"><i class="fas fa-plus-square"></i> إضافة تسميعة جديدة</a></li>
            <li><a href="correct_recitation.php"><i class="fas fa-check-double"></i> تصحيح التسميعات</a></li>
            
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout_processing.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1><?php echo htmlspecialchars($page_title); ?></h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role']) && $_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="flash-message <?php echo $message_type; ?>">
                <?php
                if ($message_type == 'success') echo '<i class="fas fa-check-circle"></i>';
                else if ($message_type == 'error') echo '<i class="fas fa-times-circle"></i>';
                else echo '<i class="fas fa-info-circle"></i>';
                ?>
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <div class="form-container">
            <form action="" method="POST">
                <div class="form-group">
                    <label for="title">عنوان التسميعة:</label>
                    <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($title); ?>" required>
                </div>
                <div class="form-group">
                    <label for="description">وصف التسميعة (اختياري):</label>
                    <textarea id="description" name="description" rows="4"><?php echo htmlspecialchars($description); ?></textarea>
                </div>
                <div class="form-group">
                    <label for="recitation_date">تاريخ التسميعة:</label>
                    <input type="date" id="recitation_date" name="recitation_date" value="<?php echo htmlspecialchars($recitation_date); ?>" required>
                </div>
                <div class="form-group">
                    <label for="class_id">الفصل المرتبط (اختياري):</label>
                    <select id="class_id" name="class_id">
                        <option value="">-- اختر فصلاً --</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo htmlspecialchars($class['id']); ?>" <?php echo ($class_id == $class['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name'] . ' (' . $class['class_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="teacher_id">المعلم المرتبط (اختياري):</label>
                    <select id="teacher_id" name="teacher_id" <?php echo (!$is_admin ? 'disabled' : ''); ?>>
                        <option value="">-- اختر معلماً --</option>
                        <?php foreach ($teachers_dropdown as $teacher): ?>
                            <option value="<?php echo htmlspecialchars($teacher['id']); ?>" <?php echo ($teacher_id == $teacher['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($teacher['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$is_admin): ?>
                        <input type="hidden" name="teacher_id" value="<?php echo htmlspecialchars($target_teacher_profile_id); ?>">
                    <?php endif; ?>
                </div>

                <div class="flex justify-end mt-6">
                    <button type="submit" class="btn-submit"><i class="fas fa-save"></i> <?php echo $edit_mode ? 'حفظ التعديلات' : 'إضافة التسميعة'; ?></button>
                    <?php if ($edit_mode): ?>
                        <a href="add_edit_recitation_questions.php?recitation_id=<?php echo htmlspecialchars($recitation_id); ?>" class="btn-secondary ml-2"><i class="fas fa-edit"></i> إدارة الأسئلة</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <?php include 'footer.php'; ?>
    </div>
</body>
</html>