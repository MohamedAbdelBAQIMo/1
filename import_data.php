<?php
session_start(); // تأكد أن session_start() موجودة في بداية كل ملف يستخدم الجلسات
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php'; // تأكد من تضمين functions.php

// تأكد من أن وظيفتي redirectIfNotLoggedIn و isAdmin و sanitizeInput و logActivity موجودة ومتاحة
if (!function_exists('redirectIfNotLoggedIn')) {
    function redirectIfNotLoggedIn() {
        if (!isset($_SESSION['user_id'])) {
            header("Location: login.php");
            exit();
        }
    }
}
if (!function_exists('isAdmin')) {
    function isAdmin() {
        return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
    }
}
if (!function_exists('sanitizeInput')) {
    function sanitizeInput($data) {
        global $conn; // Access the database connection object
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
        // Check if the connection object is available before using it
        if ($conn) {
            $data = mysqli_real_escape_string($conn, $data);
        }
        return $data;
    }
}
if (!function_exists('logActivity')) {
    function logActivity($conn, $action_type, $description) {
        // Dummy function if not implemented, replace with actual logging
        // error_log("ACTIVITY LOG: User " . ($_SESSION['username'] ?? 'Guest') . " - " . $action_type . " - " . $description);
    }
}

redirectIfNotLoggedIn();

// التحقق من أن المستخدم لديه صلاحية الاستيراد (يمكن أن يكون المدير فقط)
if (!isAdmin()) {
    $_SESSION['message'] = "ليس لديك صلاحية لاستيراد البيانات.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php"); // أو أي صفحة أخرى
    exit();
}

$message = '';
$message_type = '';

$is_admin = isAdmin();
$current_user_id = $_SESSION['user_id'];

// --- تحديد المعلم المستهدف لعمليات الفلترة (للسكرتير والمدرس) ---
$target_teacher_user_id = null;
if (isTeacher()) {
    $target_teacher_user_id = $current_user_id;
} elseif (isSecretary()) {
    $stmt_secretary_teacher = $conn->prepare("SELECT reports_to_user_id FROM users WHERE id = ?");
    if ($stmt_secretary_teacher) {
        $stmt_secretary_teacher->bind_param("i", $current_user_id);
        $stmt_secretary_teacher->execute();
        $result_secretary_teacher = $stmt_secretary_teacher->get_result();
        if ($row = $result_secretary_teacher->fetch_assoc()) {
            $target_teacher_user_id = $row['reports_to_user_id'];
        }
        $stmt_secretary_teacher->close();
    }
}
// ----------------------------------------------------------------


// معالجة بيانات النموذج عند الإرسال
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['import_type']) && $_POST['import_type'] === 'students') {
    $file_upload_name = 'csv_file';

    if (isset($_FILES[$file_upload_name]) && $_FILES[$file_upload_name]['error'] == UPLOAD_ERR_OK) {
        $file_tmp_path = $_FILES[$file_upload_name]['tmp_name'];
        $file_name = $_FILES[$file_upload_name]['name'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $mime_type = mime_content_type($file_tmp_path);

        if ($file_ext == 'csv' || $mime_type == 'text/csv' || $mime_type == 'application/vnd.ms-excel') {
            $handle = fopen($file_tmp_path, 'r');
            if ($handle !== FALSE) {
                fgetcsv($handle); // تخطي الصف الأول (رؤوس الأعمدة)

                $imported_count = 0;
                $updated_count = 0;
                $skipped_count = 0;
                $error_rows = [];

                while (($data = fgetcsv($handle, 1000, ',')) !== FALSE) {
                    if (empty(array_filter($data))) {
                        continue;
                    }

                    // الأعمدة المتوقعة:
                    // 0: student_code, 1: name, 2: gender, 3: phone, 4: parent_phone_number,
                    // 5: address, 6: total_fees, 7: paid_fees, 8: is_fees_paid (text), 9: class_name
                    
                    if (count($data) < 10) {
                        $error_rows[] = "الصف " . (count($error_rows) + 2) . ": عدد أعمدة غير كافٍ. تم تخطيه.";
                        $skipped_count++;
                        continue;
                    }

                    $student_code = sanitizeInput($data[0] ?? '');
                    $name = sanitizeInput($data[1] ?? '');
                    $gender = sanitizeInput($data[2] ?? '');
                    $phone = sanitizeInput($data[3] ?? '');
                    $parent_phone_number = sanitizeInput($data[4] ?? '');
                    $address = sanitizeInput($data[5] ?? '');
                    $total_fees = (float)sanitizeInput($data[6] ?? 0);
                    $paid_fees = (float)sanitizeInput($data[7] ?? 0);
                    $is_fees_paid_text = sanitizeInput($data[8] ?? '');
                    $class_name_from_csv = sanitizeInput($data[9] ?? '');

                    $is_fees_paid = (strtolower($is_fees_paid_text) == 'تم الدفع' || strtolower($is_fees_paid_text) == 'paid') ? 1 : 0;

                    // جلب class_id من class_name مع فلترة صلاحيات المدرس
                    $class_id = null;
                    $class_found_and_authorized = false;
                    if (!empty($class_name_from_csv)) {
                        $sql_get_class_id = "SELECT id FROM classes WHERE class_name = ?";
                        $params_get_class_id = [$class_name_from_csv];
                        $types_get_class_id = "s";

                        if (!$is_admin && $target_teacher_user_id !== null) {
                            $sql_get_class_id .= " AND teacher_id = ?";
                            $params_get_class_id[] = $target_teacher_user_id;
                            $types_get_class_id .= "i";
                        }
                        $sql_get_class_id .= " LIMIT 1";

                        $stmt_class = $conn->prepare($sql_get_class_id);
                        if ($stmt_class) {
                            $bind_args_class = [$types_get_class_id];
                            foreach ($params_get_class_id as $key => &$value) {
                                $bind_args_class[] = &$params_get_class_id[$key];
                            }
                            call_user_func_array([$stmt_class, 'bind_param'], $bind_args_class);
                            $stmt_class->execute();
                            $result_class = $stmt_class->get_result();
                            if ($result_class->num_rows > 0) {
                                $class_id = $result_class->fetch_assoc()['id'];
                                $class_found_and_authorized = true;
                            }
                            $stmt_class->close();
                        }
                    }
                    
                    // تحقق من البيانات الأساسية وصلاحية الفصل
                    if (empty($student_code) || empty($name) || !in_array($gender, ['ذكر', 'أنثى']) || $total_fees < 0) {
                        $error_rows[] = "الصف " . (count($error_rows) + 2) . ": بيانات أساسية مفقودة أو غير صالحة للطالب " . htmlspecialchars($student_code) . ". (مثل كود أو اسم فارغ، أو جنس غير صحيح). تم تخطيه.";
                        $skipped_count++;
                        continue;
                    }

                    if (!$class_found_and_authorized && !empty($class_name_from_csv)) {
                        $error_rows[] = "الصف " . (count($error_rows) + 2) . ": الفصل '" . htmlspecialchars($class_name_from_csv) . "' غير موجود أو ليس لديك صلاحية إدارته. تم تخطيه.";
                        $skipped_count++;
                        continue;
                    }

                    // التحقق مما إذا كان الطالب موجوداً بالفعل (عبر student_code)
                    $stmt_check = $conn->prepare("SELECT id FROM students WHERE student_code = ? LIMIT 1");
                    if (!$stmt_check) {
                        $error_rows[] = "الصف " . (count($error_rows) + 2) . ": خطأ في تحضير استعلام التحقق: " . $conn->error;
                        $skipped_count++;
                        continue;
                    }
                    $stmt_check->bind_param("s", $student_code);
                    $stmt_check->execute();
                    $result_check = $stmt_check->get_result();
                    $existing_student_id = null;
                    if ($result_check->num_rows > 0) {
                        $existing_student_id = $result_check->fetch_assoc()['id'];
                    }
                    $stmt_check->close();

                    if ($existing_student_id) {
                        // تحديث الطالب الموجود
                        $stmt_update = $conn->prepare("UPDATE students SET name = ?, gender = ?, phone = ?, parent_phone_number = ?, address = ?, total_fees = ?, paid_fees = ?, is_fees_paid = ?, class_id = ? WHERE id = ?");
                        if (!$stmt_update) {
                            $error_rows[] = "الصف " . (count($error_rows) + 2) . ": خطأ في تحضير استعلام التحديث: " . $conn->error;
                            $skipped_count++;
                            continue;
                        }
                        $stmt_update->bind_param("ssssssddii", $name, $gender, $phone, $parent_phone_number, $address, $total_fees, $paid_fees, $is_fees_paid, $class_id, $existing_student_id);
                        if ($stmt_update->execute()) {
                            $updated_count++;
                            logActivity($conn, 'import_update_student', 'Updated student via CSV import: ' . $name . ' (Code: ' . $student_code . ')');
                        } else {
                            $error_rows[] = "الصف " . (count($error_rows) + 2) . ": فشل تحديث الطالب " . htmlspecialchars($student_code) . ": " . $stmt_update->error;
                            $skipped_count++;
                        }
                        $stmt_update->close();
                    } else {
                        // إضافة طالب جديد
                        $stmt_insert = $conn->prepare("INSERT INTO students (student_code, name, gender, phone, parent_phone_number, address, total_fees, paid_fees, is_fees_paid, class_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        if (!$stmt_insert) {
                            $error_rows[] = "الصف " . (count($error_rows) + 2) . ": خطأ في تحضير استعلام الإضافة: " . $conn->error;
                            $skipped_count++;
                            continue;
                        }
                        $stmt_insert->bind_param("ssssssddii", $student_code, $name, $gender, $phone, $parent_phone_number, $address, $total_fees, $paid_fees, $is_fees_paid, $class_id);
                        if ($stmt_insert->execute()) {
                            $imported_count++;
                            logActivity($conn, 'import_add_student', 'Added new student via CSV import: ' . $name . ' (Code: ' . $student_code . ')');
                        } else {
                            $error_rows[] = "الصف " . (count($error_rows) + 2) . ": فشل إضافة الطالب " . htmlspecialchars($student_code) . ": " . $stmt_insert->error;
                            $skipped_count++;
                        }
                        $stmt_insert->close();
                    }
                }
                fclose($handle);

                $_SESSION['message_type'] = "success";
                $_SESSION['message'] = "تمت عملية الاستيراد بنجاح! تم إضافة $imported_count طالب جديد، وتحديث $updated_count طالب. تم تخطي $skipped_count صفوف بسبب أخطاء.";
                if (!empty($error_rows)) {
                    $_SESSION['message'] .= "<br>الأخطاء: <ul style='text-align: left; direction: ltr; margin-top: 10px;'><li>" . implode("</li><li>", $error_rows) . "</li></ul>";
                    $_SESSION['message_type'] = "warning";
                }
            } else {
                $_SESSION['message'] = "خطأ في فتح ملف CSV.";
                $_SESSION['message_type'] = "error";
            }
        } else {
            $_SESSION['message'] = "نوع ملف غير صالح. الرجاء تحميل ملف CSV.";
            $_SESSION['message_type'] = "error";
        }
    } else {
        $_SESSION['message'] = "خطأ في تحميل الملف. يرجى التأكد من اختيار ملف.";
        $_SESSION['message_type'] = "error";
    }
    header("Location: import_data.php");
    exit();
}

// معالجة رسائل الفلاش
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
    <title>استيراد البيانات - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* الأنماط الأساسية والمشتركة لكل الصفحات */
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6; /* لون خلفية فاتح وناعم جدا */
            margin: 0;
            display: flex;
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
            margin-right: 280px; /* هامش أكبر لضمان عدم التداخل */
            padding: 30px;
            flex-grow: 1;
            max-width: calc(100% - 280px); 
            box-sizing: border-box; /* لضمان أن البادينج لا يضيف للwidth الكلي */
            overflow-x: hidden; /* لإخفاء أي محتوى يخرج أفقيا */
            display: flex;
            flex-direction: column;
        }
        .header {
            background-color: #ffffff;
            padding: 20px 30px;
            border-radius: 15px; /* حواف دائرية أكبر */
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08); /* ظل أقوى */
            margin-bottom: 40px; /* مسافة أكبر */
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid #e0e6ed; /* حدود خفيفة */
        }
        .header h1 {
            margin: 0;
            color: #2c3e50; /* أزرق كحلي */
            font-size: 32px; /* حجم خط أكبر */
            font-weight: 800; /* خط أثقل */
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
        }
        .user-info {
            font-size: 18px; /* حجم خط أكبر */
            color: #555;
            font-weight: 600;
        }
        .user-info span {
            font-weight: 800; /* خط أثقل */
            color: #4CAF50; /* أخضر زمردي */
        }
        .user-info a {
            margin-right: 20px; /* مسافة أكبر */
            color: #e74c3c; /* أحمر داكن */
            text-decoration: none;
            font-weight: 700;
            transition: color 0.3s ease, transform 0.2s ease;
        }
        .user-info a:hover {
            color: #c0392b;
            transform: translateY(-2px);
        }
        /* أنماط النموذج العام (add_edit_*.php) أو استيراد البيانات */
        .form-container {
            background-color: #ffffff;
            padding: 35px; /* بادينج أكبر */
            border-radius: 15px; /* حواف دائرية أكبر */
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2); /* ظل أقوى وعميق */
            max-width: 700px; /* عرض أكبر للنموذج */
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
        .form-group input[type="file"] {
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
        .form-group input[type="file"]:focus {
            border-color: #4CAF50;
            outline: none;
            box-shadow: 0 0 0 0.35rem rgba(76, 175, 80, 0.25);
        }
        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 20px;
            margin-top: 35px;
        }
        .btn-submit {
            padding: 16px 35px;
            background: linear-gradient(to right, #3498db, #2980b9); /* تدرج أزرق */
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 19px;
            cursor: pointer;
            transition: all 0.4s ease-in-out;
            font-weight: 800;
            letter-spacing: 0.5px;
            box-shadow: 0 8px 30px rgba(52, 152, 219, 0.4);
        }
        .btn-submit:hover {
            background: linear-gradient(to right, #2980b9, #3498db);
            transform: translateY(-3px);
            box-shadow: 0 12px 40px rgba(52, 152, 219, 0.55);
        }
        .error-message, .flash-message.error, .flash-message.warning {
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
        .flash-message.success {
            background-color: #e8f5e9;
            color: #28a745;
            border: 1px solid #a8e6a8;
        }
        .flash-message.info {
            background-color: #e3f2fd;
            color: #3498db;
            border: 1px solid #a8d9f5;
        }

        /* أنماط الفوتر المشتركة */
        .footer {
            text-align: center;
            padding: 20px;
            color: #6c757d;
            font-size: 14px;
            border-top: 1px solid #e9ecef;
            margin-top: auto; /* يدفع الفوتر للأسفل في حالة وجود مساحة فارغة */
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
            <h1>استيراد البيانات</h1>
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

        <div class="form-container">
            <h2>استيراد بيانات الطلاب من ملف CSV</h2>
            <p style="text-align: center; color: #555; margin-bottom: 20px;">
                يرجى التأكد أن ملف CSV الخاص بك يحتوي على الأعمدة بالترتيب التالي:
                <br>
                `كود الطالب, اسم الطالب, الجنس, الهاتف, هاتف ولي الأمر, العنوان, المصاريف الكلية, المبلغ المدفوع, حالة الدفع, الفصل`
                <br>
                **ملاحظة:** سيتم إضافة الطلاب الجدد، وتحديث بيانات الطلاب الموجودين بناءً على "كود الطالب".
                <br>
                **لتحميل نموذج لملف CSV،** يمكنك <a href="export_data.php?type=students" style="color: #3498db; font-weight: bold;">تصدير بيانات الطلاب الحالية</a>.
            </p>
            <form action="" method="post" enctype="multipart/form-data">
                <input type="hidden" name="import_type" value="students">
                <div class="form-group">
                    <label for="csv_file">اختر ملف CSV:</label>
                    <input type="file" id="csv_file" name="csv_file" accept=".csv" required>
                </div>
                <div class="form-actions" style="justify-content: center;">
                    <button type="submit" class="btn-submit"><i class="fas fa-file-import"></i> استيراد البيانات</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
