<?php
// smart_secretary_app/alert_settings.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php'; // تأكد من تضمين functions.php

redirectIfNotLoggedIn();
redirectIfNotAdmin(); // هذه الصفحة مخصصة للمدير فقط

$message = '';
$message_type = '';

// جلب جميع إعدادات التنبيه الموجودة لعرضها في النموذج
$all_alert_configs = [];
$stmt_all = $conn->query("SELECT * FROM alert_configurations ORDER BY alert_type ASC");
if ($stmt_all) {
    while($row = $stmt_all->fetch_assoc()) {
        $all_alert_configs[] = $row;
    }
    $stmt_all->close();
} else {
    $message = "خطأ في جلب إعدادات التنبيه: " . $conn->error;
    $message_type = "error";
}

// معالجة تحديث الإعدادات
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_alert_settings'])) {
    $success_count = 0;
    $error_count = 0;

    // بما أننا نرسل جميع الإعدادات مرة واحدة، نمر عليها بناءً على الـ IDs
    foreach ($all_alert_configs as $config_original) { // نستخدم all_alert_configs الأصلي لمعرفة الـ IDs
        $id = $config_original['id'];
        $alert_type = $config_original['alert_type']; // لرسائل الخطأ/النجاح

        // جلب القيم من الـ POST
        $threshold = isset($_POST['threshold_' . $id]) ? sanitizeInput($_POST['threshold_' . $id]) : null;
        $time_period = isset($_POST['time_period_' . $id]) ? sanitizeInput($_POST['time_period_' . $id]) : null; 
        $message_template = isset($_POST['message_template_' . $id]) ? sanitizeInput($_POST['message_template_' . $id]) : null;
        $target_role = isset($_POST['target_role_' . $id]) ? sanitizeInput($_POST['target_role_' . $id]) : null;
        $is_active = isset($_POST['is_active_' . $id]) ? 1 : 0; // يتم إرسال checkbox فقط إذا تم تحديده

        // بناء جملة التحديث ديناميكياً
        $update_parts = [];
        $params = [];
        $param_types = "";

        // إضافة الأعمدة التي يمكن تحديثها
        $update_parts[] = "threshold_value = ?"; $params[] = $threshold; $param_types .= "d"; // d for decimal
        // time_period موجودة فقط لبعض أنواع التنبيه (مثل الغياب المتكرر)
        // يجب أن نتحقق مما إذا كانت هذه القيمة موجودة في الأصل في هذا الإعداد قبل محاولة تحديثها
        if (isset($config_original['time_period'])) { 
            $update_parts[] = "time_period = ?"; $params[] = $time_period; $param_types .= "s";
        }
        $update_parts[] = "message_template = ?"; $params[] = $message_template; $param_types .= "s";
        $update_parts[] = "target_role = ?"; $params[] = $target_role; $param_types .= "s";
        $update_parts[] = "is_active = ?"; $params[] = $is_active; $param_types .= "i";

        if (!empty($update_parts)) {
            $sql_update = "UPDATE alert_configurations SET " . implode(", ", $update_parts) . " WHERE id = ?";
            $params[] = $id; // ID للمعامل الأخير
            $param_types .= "i"; // i for integer ID

            $stmt_update = $conn->prepare($sql_update);
            if ($stmt_update) {
                // Dynamic binding requires special handling
                $bind_params = [$param_types];
                foreach ($params as $key => $value) {
                    $bind_params[] = &$params[$key];
                }
                call_user_func_array([$stmt_update, 'bind_param'], $bind_params);

                if ($stmt_update->execute()) {
                    $success_count++;
                } else {
                    $error_count++;
                    error_log("Failed to update alert config " . $alert_type . ": " . $stmt_update->error);
                }
                $stmt_update->close();
            } else {
                $error_count++;
                error_log("Failed to prepare update alert config " . $alert_type . ": " . $conn->error);
            }
        }
    }

    if ($success_count > 0 || $error_count > 0) {
        $_SESSION['message'] = "تم تحديث " . $success_count . " إعدادات بنجاح. حدثت أخطاء في تحديث " . $error_count . " إعداد.";
        $_SESSION['message_type'] = ($error_count > 0) ? "warning" : "success";
    } else {
        $_SESSION['message'] = "لم يتم تحديث أي إعدادات.";
        $_SESSION['message_type'] = "info";
    }
    header("Location: alert_settings.php");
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
    <title>إعدادات التنبيهات - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* (احتفظ بأنماط الـ body, sidebar, header, form-container, flash-message من ملفاتك الأخرى) */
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
        .form-container {
            background-color: #ffffff;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
            max-width: 900px; /* يمكن أن تكون أوسع قليلاً لاستيعاب الإعدادات المتعددة */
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
        .alert-setting-group {
            border: 1px solid #e0e6ed;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
            background-color: #fcfdfe;
            position: relative;
        }
        .alert-setting-group h3 {
            font-size: 24px;
            font-weight: 700;
            color: #34495e;
            margin-top: 0;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px dashed #dcdfe4;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .alert-setting-group h3 i {
            color: #fbc02d;
            font-size: 1.1em;
        }
        .form-group {
            margin-bottom: 15px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2c3e50;
            font-size: 1rem;
        }
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 18px;
            border: 1px solid #aebac9;
            border-radius: 8px;
            font-size: 16px;
            box-sizing: border-box;
            background-color: #fcfdfe;
            color: #4a4a4a;
            transition: all 0.3s ease;
        }
        .form-group input[type="text"]:focus,
        .form-group input[type="number"]:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: #4CAF50;
            outline: none;
            box-shadow: 0 0 0 0.2rem rgba(76, 175, 80, 0.2);
        }
        textarea {
            min-height: 80px;
            resize: vertical;
        }
        .checkbox-group {
            display: flex;
            align-items: center;
            margin-top: 10px;
        }
        .checkbox-group input[type="checkbox"] {
            margin-left: 10px;
            width: 20px;
            height: 20px;
            accent-color: #4CAF50; /* لون أخضر للمربع */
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
        .footer { /* أضف أنماط الفوتر */ }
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
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
                <li><a href="subscriptions.php"><i class="fas fa-handshake"></i> إدارة الاشتراكات</a></li>
                <li><a href="alert_settings.php" class="active"><i class="fas fa-bell"></i> إعدادات التنبيهات</a></li>
            <?php endif; ?>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> إشعاراتي</a></li> <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>إعدادات التنبيهات</h1>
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

        <div class="form-container">
            <h2>إعدادات التنبيهات التلقائية</h2>
            <form action="" method="post">
                <input type="hidden" name="update_alert_settings" value="1">
                <?php if (empty($all_alert_configs)): ?>
                    <p class="no-data">لا توجد إعدادات تنبيه معرفة في قاعدة البيانات حالياً. يرجى إضافة إعدادات جديدة في قاعدة البيانات يدوياً.</p>
                <?php else: ?>
                    <?php foreach ($all_alert_configs as $config): ?>
                        <div class="alert-setting-group">
                            <h3><i class="fas fa-cog"></i> <?php
                                // ترجمة أنواع التنبيه للعرض
                                $alert_type_display = $config['alert_type'];
                                switch ($config['alert_type']) {
                                    case 'low_grades': $alert_type_display = 'انخفاض الدرجات'; break;
                                    case 'repeated_absence': $alert_type_display = 'الغياب المتكرر'; break;
                                    case 'overdue_payment': $alert_type_display = 'دفعة مستحقة متأخرة'; break; // مثال لنوع تنبيه آخر
                                    case 'new_student_enrollment': $alert_type_display = 'تسجيل طالب جديد'; break; // مثال آخر
                                    default: $alert_type_display = ucfirst(str_replace('_', ' ', $config['alert_type'])); break; // ترجمة افتراضية
                                }
                                echo htmlspecialchars($alert_type_display);
                            ?></h3>
                            
                            <div class="form-group">
                                <label for="threshold_<?php echo $config['id']; ?>">القيمة العتبة:</label>
                                <input type="number" step="0.01" id="threshold_<?php echo $config['id']; ?>" name="threshold_<?php echo $config['id']; ?>" value="<?php echo htmlspecialchars($config['threshold_value']); ?>" required>
                                <p style="font-size: 0.85rem; color: #777; margin-top: 5px;">
                                    <?php
                                    if ($config['alert_type'] == 'low_grades') echo ' (نسبة مئوية للدرجات)';
                                    else if ($config['alert_type'] == 'repeated_absence') echo ' (عدد مرات الغياب)';
                                    else echo ' (الحد الذي يتم عنده تشغيل التنبيه)'; // رسالة عامة
                                    ?>
                                </p>
                            </div>
                            
                            <?php if (isset($config['time_period']) && !empty($config['time_period'])): // يظهر فقط للتنبيهات التي تحتاج فترة زمنية ?>
                            <div class="form-group">
                                <label for="time_period_<?php echo $config['id']; ?>">الفترة الزمنية (للغياب أو التكرار):</label>
                                <select id="time_period_<?php echo $config['id']; ?>" name="time_period_<?php echo $config['id']; ?>">
                                    <option value="day" <?php echo ($config['time_period'] == 'day') ? 'selected' : ''; ?>>يوم</option>
                                    <option value="week" <?php echo ($config['time_period'] == 'week') ? 'selected' : ''; ?>>أسبوع</option>
                                    <option value="month" <?php echo ($config['time_period'] == 'month') ? 'selected' : ''; ?>>شهر</option>
                                    <option value="semester" <?php echo ($config['time_period'] == 'semester') ? 'selected' : ''; ?>>فصل دراسي</option>
                                    <option value="year" <?php echo ($config['time_period'] == 'year') ? 'selected' : ''; ?>>سنة</option>
                                </select>
                            </div>
                            <?php endif; ?>

                            <div class="form-group">
                                <label for="message_template_<?php echo $config['id']; ?>">قالب الرسالة:</label>
                                <textarea id="message_template_<?php echo $config['id']; ?>" name="message_template_<?php echo $config['id']; ?>" required><?php echo htmlspecialchars($config['message_template']); ?></textarea>
                                <p style="font-size: 0.85rem; color: #777; margin-top: 5px;">
                                    المتغيرات المتاحة: 
                                    <?php
                                    if ($config['alert_type'] == 'low_grades') echo '`{student_name}`, `{student_code}`, `{average_grade}`';
                                    else if ($config['alert_type'] == 'repeated_absence') echo '`{student_name}`, `{student_code}`, `{count}`, `{time_period}`';
                                    else if ($config['alert_type'] == 'overdue_payment') echo '`{student_name}`, `{student_code}`, `{amount_due}`, `{due_date}`';
                                    else if ($config['alert_type'] == 'new_student_enrollment') echo '`{student_name}`, `{student_code}`, `{class_name}`';
                                    else echo ' (لا توجد متغيرات محددة)'; // رسالة عامة
                                    ?>
                                </p>
                            </div>

                            <div class="form-group">
                                <label for="target_role_<?php echo $config['id']; ?>">الأدوار المستهدفة (فاصلة):</label>
                                <input type="text" id="target_role_<?php echo $config['id']; ?>" name="target_role_<?php echo $config['id']; ?>" value="<?php echo htmlspecialchars($config['target_role']); ?>" placeholder="مثال: admin,teacher" required>
                                <p style="font-size: 0.85rem; color: #777; margin-top: 5px;">
                                    الأدوار المتاحة: `admin`, `teacher`, `secretary`. افصل بينها بفاصلة (,).
                                </p>
                            </div>

                            <div class="form-group checkbox-group">
                                <input type="checkbox" id="is_active_<?php echo $config['id']; ?>" name="is_active_<?php echo $config['id']; ?>" value="1" <?php echo $config['is_active'] ? 'checked' : ''; ?>>
                                <label for="is_active_<?php echo $config['id']; ?>">تفعيل التنبيه</label>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <div class="form-actions">
                    <button type="submit" class="btn-submit"><i class="fas fa-save"></i> حفظ الإعدادات</button>
                </div>
            </form>
        </div>
        <?php include 'footer.php'; ?>
    </div>
</body>
</html>