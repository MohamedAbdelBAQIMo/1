<?php
// add_edit_teacher.php
require_once 'db_config.php'; //
redirectIfNotLoggedIn(); //

$teacher_id = null; //
$teacher_data = [ //
    'name' => '', //
    'phone' => '', //
    'email' => '' //
];
$form_title = "إضافة معلم جديد"; //
$error_message = ''; //
$old_teacher_name = ''; // لتخزين اسم المعلم القديم في حالة التعديل

// إذا كان هناك معرف معلم في الرابط، فهذا يعني أننا في وضع التعديل
if (isset($_GET['id']) && is_numeric($_GET['id'])) { //
    $teacher_id = sanitizeInput($_GET['id']); //
    $form_title = "تعديل بيانات المعلم"; //

    $stmt = $conn->prepare("SELECT * FROM teachers WHERE id = ?"); //
    $stmt->bind_param("i", $teacher_id); //
    $stmt->execute(); //
    $result = $stmt->get_result(); //

    if ($result->num_rows == 1) { //
        $teacher_data = $result->fetch_assoc(); //
        $old_teacher_name = $teacher_data['name']; // حفظ الاسم القديم للسجل
    } else {
        $_SESSION['message'] = "المعلم غير موجود."; //
        $_SESSION['message_type'] = "error"; //
        header("Location: teachers.php"); //
        exit(); //
    }
    $stmt->close(); //
}

// معالجة بيانات النموذج عند الإرسال
if ($_SERVER["REQUEST_METHOD"] == "POST") { //
    $name = sanitizeInput($_POST['name']); //
    $phone = sanitizeInput($_POST['phone']); //
    $email = sanitizeInput($_POST['email']); //

    if (empty($name)) { //
        $error_message = "الرجاء إدخال اسم المعلم."; //
        logActivity($conn, 'teacher_form_validation_error', 'Failed to add/edit teacher - Missing name. Attempted name: ' . $name);
    } elseif (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) { //
        $error_message = "البريد الإلكتروني المدخل غير صالح."; //
        logActivity($conn, 'teacher_form_validation_error', 'Failed to add/edit teacher - Invalid email. Attempted email: ' . $email);
    } else {
        if ($teacher_id) {
            // تحديث بيانات المعلم الموجود
            $stmt = $conn->prepare("UPDATE teachers SET name = ?, phone = ?, email = ? WHERE id = ?"); //
            $stmt->bind_param("sssi", $name, $phone, $email, $teacher_id); //
            if ($stmt->execute()) { //
                $_SESSION['message'] = "تم تحديث بيانات المعلم بنجاح."; //
                $_SESSION['message_type'] = "success"; //
                logActivity($conn, 'edit_teacher', 'Updated teacher: ' . $old_teacher_name . ' (ID: ' . $teacher_id . ') to ' . $name);
                header("Location: teachers.php"); //
                exit(); //
            } else {
                $error_message = "خطأ في تحديث بيانات المعلم: " . $conn->error; //
                logActivity($conn, 'edit_teacher_failed', 'Failed to update teacher ID: ' . $teacher_id . ' - Error: ' . $conn->error);
            }
        } else {
            // إضافة معلم جديد
            $stmt = $conn->prepare("INSERT INTO teachers (name, phone, email) VALUES (?, ?, ?)"); //
            $stmt->bind_param("sss", $name, $phone, $email); //
            if ($stmt->execute()) { //
                $_SESSION['message'] = "تم إضافة المعلم بنجاح."; //
                $_SESSION['message_type'] = "success"; //
                logActivity($conn, 'add_teacher', 'Added new teacher: ' . $name . ' (ID: ' . $conn->insert_id . ')');
                header("Location: teachers.php"); //
                exit(); //
            } else {
                $error_message = "خطأ في إضافة المعلم: " . $conn->error; //
                logActivity($conn, 'add_teacher_failed', 'Failed to add teacher ' . $name . ' - Error: ' . $conn->error);
            }
        }
        $stmt->close(); //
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
            color: #ffffff; /* أيقونة بيضاء في الحالة النشطة */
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
            padding: 35px; /* بادينج أكبر */
            border-radius: 15px; /* حواف دائرية أكبر */
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2); /* ظل أقوى وعميق */
            max-width: 650px; /* عرض أكبر للنموذج */
            margin: 40px auto; /* توسيط مع مسافة أكبر */
            border: 1px solid #dcdfe4;
        }
        .form-container h2 {
            text-align: center;
            color: #34495e; /* أزرق كحلي داكن */
            margin-bottom: 35px;
            font-size: 36px;
            font-weight: 800;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.1);
            letter-spacing: 0.5px;
        }
        .form-group {
            margin-bottom: 25px; /* مسافة أكبر */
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
        .form-group select,
        /* **تم التعديل هنا** - إضافة input[type="time"] للستايل العام */
        .form-group input[type="time"] { 
            width: 100%;
            padding: 16px 22px; /* بادينج أكبر */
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
        .form-group select:focus,
        /* **تم التعديل هنا** - إضافة input[type="time"]:focus */
        .form-group input[type="time"]:focus {
            border-color: #4CAF50;
            outline: none;
            box-shadow: 0 0 0 0.35rem rgba(76, 175, 80, 0.25);
        }
        .form-group input[readonly],
        .form-group select[disabled] {
            background-color: #eceff1; /* لون خلفية أغمق للـ readonly/disabled */
            cursor: not-allowed;
            color: #6c757d;
            border-color: #dcdfe4;
        }
        textarea {
            resize: vertical;
            min-height: 100px; /* ارتفاع أكبر للـ textarea */
        }
        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 20px; /* مسافة أكبر بين الأزرار */
            margin-top: 35px; /* مسافة أكبر */
        }
        .btn-submit {
            padding: 16px 35px; /* بادينج أكبر */
            background: linear-gradient(to right, #4CAF50, #8BC34A); /* تدرج أخضر */
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 19px; /* حجم خط أكبر */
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
            background: linear-gradient(to right, #7f8c8d, #95a5a6); /* تدرج رمادي */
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
        #student_name_display { /* أنماط خاصة بعرض اسم الطالب بجلب AJAX */
            margin-top: 8px;
            font-weight: 700;
            color: #28a745; /* لون أخضر لتأكيد اسم الطالب */
            font-size: 0.95rem;
        }
        .student-lookup-feedback.error {
            color: #e74c3c; /* أحمر للخطأ */
        }


        /* أنماط رسائل الفلاش المشتركة */
        .flash-message {
            padding: 18px; /* بادينج أكبر */
            margin-bottom: 30px; /* مسافة أكبر */
            border-radius: 12px; /* حواف دائرية أكبر */
            font-weight: 700; /* خط أثقل */
            text-align: center;
            font-size: 1.1rem; /* حجم خط أكبر */
            box-shadow: 0 4px 15px rgba(0,0,0,0.1); /* ظل خفيف */
        }
        .flash-message.success {
            background-color: #e8f5e9; /* أخضر فاتح جدا */
            color: #28a745;
            border: 1px solid #a8e6a8;
        }
        .flash-message.error {
            background-color: #ffebee; /* أحمر فاتح جدا */
            color: #e74c3c;
            border: 1px solid #ffb2b2;
        }
        .flash-message.info {
            background-color: #e3f2fd; /* أزرق فاتح جدا */
            color: #3498db;
            border: 1px solid #a8d9f5;
        }

        /* أنماط الفوتر المشتركة */
        footer.bg-gradient-to-br {
            position: absolute; /* تحديد الموضع بشكل مطلق */
            bottom: 0; /* يلصق الفوتر بأسفل الصفحة */
            width: 100%; /* يتأكد إنه بياخد عرض الصفحة بالكامل */
            left: 0; /* يضبطه على اليسار */
            ي right: 0; /* يضبطه على اليمين */
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <h2>السكرتير الذكي</h2>
        <ul>
            <li><a href="index.php">لوحة التحكم</a></li>
            <li><a href="students.php">إدارة الطلاب</a></li>
            <li><a href="teachers.php" class="active">إدارة المعلمين</a></li>
            <li><a href="classes.php">إدارة الفصول</a></li>
            <li><a href="sessions.php">جداول الحصص</a></li>
            <li><a href="attendance.php">تسجيل الحضور</a></li>
            <li><a href="grades.php">إدارة الدرجات</a></li>
            <li><a href="expenses.php">المصروفات</a></li>
            <li><a href="payments.php">المتحصلات</a></li>
            <li><a href="reports.php">التقارير</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php">إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout.php">تسجيل الخروج</a></li>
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
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . ($teacher_id ? "?id=" . $teacher_id : ''); ?>" method="post">
                <div class="form-group">
                    <label for="name">اسم المعلم: <span style="color: red;">*</span></label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($teacher_data['name']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="phone">رقم الهاتف:</label>
                    <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($teacher_data['phone']); ?>">
                </div>
                <div class="form-group">
                    <label for="email">البريد الإلكتروني:</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($teacher_data['email']); ?>">
                </div>
                <div class="form-actions">
                    <a href="teachers.php" class="btn-cancel">إلغاء</a>
                    <button type="submit" class="btn-submit">حفظ</button>
                </div>
            </form>
        </div>

        <div class="footer">
            <p>&copy; <?php echo date('Y'); ?> السكرتير الذكي. جميع الحقوق محفوظة.</p>
        </div>
    </div>
</body>
</html>