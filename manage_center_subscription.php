<?php
// smart_secretary_app/manage_center_subscription.php

require_once 'db_config.php';
redirectIfNotLoggedIn();
redirectIfNotAdmin(); // هذه الصفحة للمدير فقط!

$subscription_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$subscription_data = null;
$message = '';
$message_type = '';

if ($subscription_id === 0) {
    $_SESSION['message'] = "لم يتم تحديد اشتراك لعرضه.";
    $_SESSION['message_type'] = "error";
    header("Location: subscriptions.php");
    exit();
}

// جلب جميع خطط الاشتراك المتاحة
$available_plans = [];
$stmt_plans = $conn->prepare("SELECT id, name, price_per_month FROM subscription_plans WHERE is_active = 1 ORDER BY name ASC");
if ($stmt_plans) {
    $stmt_plans->execute();
    $result_plans = $stmt_plans->get_result();
    while ($row = $result_plans->fetch_assoc()) {
        $available_plans[] = $row;
    }
    $stmt_plans->close();
}

// جلب بيانات الاشتراك المحدد والمستخدم المرتبط به
$stmt_sub = $conn->prepare("
    SELECT cs.*, sp.name as plan_name, sp.price_per_month, u.username as center_username
    FROM center_subscriptions cs
    JOIN subscription_plans sp ON cs.plan_id = sp.id
    JOIN users u ON cs.center_id = u.id
    WHERE cs.id = ?
");
if (!$stmt_sub) {
    $_SESSION['message'] = "خطأ في تحضير استعلام جلب بيانات الاشتراك: " . $conn->error;
    $_SESSION['message_type'] = "error";
    header("Location: subscriptions.php");
    exit();
}
$stmt_sub->bind_param("i", $subscription_id);
$stmt_sub->execute();
$result_sub = $stmt_sub->get_result();

if ($result_sub->num_rows === 1) {
    $subscription_data = $result_sub->fetch_assoc();
} else {
    $_SESSION['message'] = "الاشتراك غير موجود.";
    $_SESSION['message_type'] = "error";
    header("Location: subscriptions.php");
    exit();
}
$stmt_sub->close();


// معالجة بيانات النموذج عند الإرسال (تحديث الاشتراك)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // التأكد من أن جميع متغيرات POST موجودة، ثم تنظيفها
    // القيم الافتراضية هنا ستمنع تمرير قيم null غير متوقعة لـ bind_param
    $new_plan_id = isset($_POST['plan_id']) ? (int)sanitizeInput($_POST['plan_id']) : 0;
    $new_start_date = isset($_POST['start_date']) ? sanitizeInput($_POST['start_date']) : '';
    $new_end_date = isset($_POST['end_date']) ? sanitizeInput($_POST['end_date']) : '';
    $new_status = isset($_POST['status']) ? sanitizeInput($_POST['status']) : '';

    // ... (بقية الكود الخاص بالتحقق من صحة المدخلات والتحديث) ...
    // تحقق من أن الباقة المختارة موجودة ونشطة
    $is_valid_plan = false;
    foreach ($available_plans as $plan) {
        if ($plan['id'] == $new_plan_id) {
            $is_valid_plan = true;
            break;
        }
    }

    if (!$is_valid_plan) {
        $message = "الباقة المختارة غير صالحة.";
        $message_type = "error";
    } elseif (empty($new_start_date) || empty($new_end_date)) {
        $message = "تواريخ البدء والانتهاء مطلوبة.";
        $message_type = "error";
    } elseif (strtotime($new_start_date) > strtotime($new_end_date)) {
        $message = "تاريخ البدء لا يمكن أن يكون بعد تاريخ الانتهاء.";
        $message_type = "error";
    } elseif (!in_array($new_status, ['active', 'expired', 'cancelled', 'pending'])) { // يمكنك إضافة حالات أخرى
        $message = "حالة الاشتراك غير صالحة.";
        $message_type = "error";
    } else { // All validation passed
        $sql_update = "UPDATE center_subscriptions SET plan_id = ?, start_date = ?, end_date = ?, status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?";
        $stmt_update = $conn->prepare($sql_update);

        if ($stmt_update === false) {
            $message = "خطأ في تحضير استعلام التحديث: " . $conn->error;
            $message_type = "error";
            error_log("Failed to prepare UPDATE statement in manage_center_subscription.php: " . $conn->error);
        } else {
            // **** بداية أكواد التشخيص - أضف هذه السطور ****
            error_log("Debugging bind_param variables:");
            error_log("new_plan_id: " . var_export($new_plan_id, true));
            error_log("new_start_date: " . var_export($new_start_date, true));
            error_log("new_end_date: " . var_export($new_end_date, true));
            error_log("new_status: " . var_export($new_status, true));
            error_log("subscription_id: " . var_export($subscription_id, true));
            // **** نهاية أكواد التشخيص ****

            if ($stmt_update->bind_param("isssi", $new_plan_id, $new_start_date, $new_end_date, $new_status, $subscription_id) === false) { // السطر 94
                $message = "خطأ في ربط المعاملات لاستعلام التحديث: " . $stmt_update->error;
                $message_type = "error";
                error_log("Failed to bind parameters in manage_center_subscription.php: " . $stmt_update->error);
            } else {
                if ($stmt_update->execute()) { // السطر 95 (الخطأ يظهر هنا)
                    $message = "تم تحديث الاشتراك بنجاح.";
                    $message_type = "success";
                    logActivity($conn, 'manage_subscription', "تم تحديث الاشتراك ID: " . $subscription_id . " للمستخدم: " . $subscription_data['center_username']);
                    
                    // تحديث مصفوفة $subscription_data مباشرةً بعد نجاح التحديث
                    $subscription_data['plan_id'] = $new_plan_id;
                    $subscription_data['start_date'] = $new_start_date;
                    $subscription_data['end_date'] = $new_end_date;
                    $subscription_data['status'] = $new_status;
                    // لإظهار اسم الخطة الجديد، يمكنك إعادة جلب اسم الخطة من $available_plans
                    foreach ($available_plans as $plan) {
                        if ($plan['id'] == $new_plan_id) {
                            $subscription_data['plan_name'] = $plan['name'];
                            $subscription_data['price_per_month'] = $plan['price_per_month'];
                            break;
                        }
                    }

                } else {
                    $message = "خطأ في تحديث الاشتراك: " . $stmt_update->error;
                    $message_type = "error";
                    error_log("Failed to execute UPDATE statement in manage_center_subscription.php: " . $stmt_update->error);
                }
            }
            $stmt_update->close();
        }
    }
}
// معالجة رسائل الفلاش (رسائل النجاح/الفشل)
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
    <title>إدارة الاشتراك: <?php echo htmlspecialchars($subscription_data['center_username'] ?? ''); ?> - سكرتيرك الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* الأنماط الأساسية والمشتركة لكل الصفحات */
        body { font-family: 'Cairo', sans-serif; background-color: #eef2f6; margin: 0; display: flex; direction: rtl; text-align: right; color: #2c3e50; min-height: 100vh; line-height: 1.6; }
        .sidebar { width: 250px; background-color: #2c3b41; color: #ffffff; padding: 20px; box-shadow: 4px 0 15px rgba(0, 0, 0, 0.2); height: 100vh; position: fixed; top: 0; right: 0; overflow-y: auto; border-left: 1px solid #4a627a; z-index: 1000; }
        .sidebar h2 { text-align: center; margin-bottom: 30px; color: #4CAF50; font-size: 26px; font-weight: 800; border-bottom: 2px solid #4a627a; padding-bottom: 15px; text-shadow: 1px 1px 3px rgba(0,0,0,0.3); }
        .sidebar ul { list-style: none; padding: 0; }
        .sidebar ul li { margin-bottom: 8px; }
        .sidebar ul li a { display: block; color: #e0e0e0; text-decoration: none; padding: 14px 20px; border-radius: 10px; transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease; font-size: 1.1rem; font-weight: 600; display: flex; align-items: center; gap: 12px; }
        .sidebar ul li a i { color: #fbc02d; font-size: 1.2em; }
        .sidebar ul li a:hover, .sidebar ul li a.active { background-color: #4CAF50; color: #ffffff; transform: translateX(-5px); box-shadow: 2px 2px 10px rgba(0, 123, 255, 0.3); }
        .sidebar ul li a.active i { color: #ffffff; }
        .main-content { margin-right: 280px; padding: 30px; flex-grow: 1; max-width: calc(100% - 280px); box-sizing: border-box; overflow-x: hidden; display: flex; flex-direction: column; }
        .header { background-color: #ffffff; padding: 20px 30px; border-radius: 15px; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08); margin-bottom: 40px; display: flex; justify-content: space-between; align-items: center; border: 1px solid #e0e6ed; }
        .header h1 { margin: 0; color: #2c3e50; font-size: 32px; font-weight: 800; text-shadow: 1px 1px 2px rgba(0,0,0,0.05); }
        .user-info { font-size: 18px; color: #555; font-weight: 600; }
        .user-info span { font-weight: 800; color: #4CAF50; }
        .user-info a { margin-right: 20px; color: #e74c3c; text-decoration: none; font-weight: 700; transition: color 0.3s ease, transform 0.2s ease; }
        .user-info a:hover { color: #c0392b; transform: translateY(-2px); }

        /* أنماط خاصة بصفحة إدارة الاشتراك */
        .form-container { background-color: #ffffff; padding: 35px; border-radius: 15px; box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2); max-width: 700px; margin: 40px auto; border: 1px solid #dcdfe4; }
        .form-container h2 { text-align: center; color: #34495e; margin-bottom: 35px; font-size: 36px; font-weight: 800; text-shadow: 1px 1px 3px rgba(0,0,0,0.1); letter-spacing: 0.5px; }
        .form-group { margin-bottom: 25px; }
        .form-group label { display: block; margin-bottom: 10px; font-weight: 700; color: #2c3e50; font-size: 1.1rem; }
        .form-group input[type="text"], .form-group input[type="date"], .form-group select { width: 100%; padding: 16px 22px; border: 1px solid #aebac9; border-radius: 10px; font-size: 18px; box-sizing: border-box; background-color: #fcfdfe; color: #4a4a4a; transition: all 0.4s ease-in-out; }
        .form-group input[type="text"]:focus, .form-group input[type="date"]:focus, .form-group select:focus { border-color: #4CAF50; outline: none; box-shadow: 0 0 0 0.35rem rgba(76, 175, 80, 0.25); }
        .form-group input[readonly], .form-group select[disabled] { background-color: #eceff1; cursor: not-allowed; color: #6c757d; border-color: #dcdfe4; }
        .form-actions { display: flex; justify-content: flex-end; gap: 20px; margin-top: 35px; }
        .btn-submit { padding: 16px 35px; background: linear-gradient(to right, #4CAF50, #8BC34A); color: #ffffff; border: none; border-radius: 10px; font-size: 19px; cursor: pointer; transition: all 0.4s ease-in-out; font-weight: 800; letter-spacing: 0.5px; box-shadow: 0 8px 30px rgba(76, 175, 80, 0.4); }
        .btn-submit:hover { background: linear-gradient(to right, #8BC34A, #4CAF50); transform: translateY(-3px); box-shadow: 0 12px 40px rgba(76, 175, 80, 0.55); }
        .btn-cancel { padding: 16px 35px; background: linear-gradient(to right, #7f8c8d, #95a5a6); color: #ffffff; border: none; border-radius: 10px; font-size: 19px; cursor: pointer; transition: all 0.4s ease-in-out; font-weight: 800; letter-spacing: 0.5px; text-decoration: none; box-shadow: 0 6px 20px rgba(127, 140, 141, 0.3); }
        .btn-cancel:hover { background: linear-gradient(to right, #95a5a6, #7f8c8d); transform: translateY(-3px); box-shadow: 0 8px 30px rgba(127, 140, 141, 0.45); }
        .flash-message { padding: 18px; margin-bottom: 30px; border-radius: 12px; font-weight: 700; text-align: center; font-size: 1.1rem; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .flash-message.success { background-color: #e8f5e9; color: #28a745; border: 1px solid #a8e6a8; }
        .flash-message.error { background-color: #ffebee; color: #e74c3c; border: 1px solid #ffb2b2; }
        .flash-message.info { background-color: #e3f2fd; color: #3498db; border: 1px solid #a8d9f5; }

        .current-plan-info { background-color: #e8f5e9; border: 1px solid #a8e6a8; border-radius: 10px; padding: 20px; margin-bottom: 25px; display: flex; align-items: center; gap: 15px; font-size: 1.05rem; font-weight: 600; color: #155724; }
        .current-plan-info i { font-size: 1.5em; color: #28a745; }
        .current-plan-info strong { color: #2c3e50; font-size: 1.1em; }
    </style>
</head>
<body>
    <div class="sidebar">
        <h2><i class="fas fa-robot"></i> السكرتير الذكي</h2>
        <ul>
            <li><a href="index.php"><i class="fas fa-tachometer-alt"></i> لوحة التحكم</a></li>
            <li><a href="students.php"><i class="fas fa-user-graduate"></i> إدارة الطلاب</a></li>
            <li><a href="teachers.php"><i class="fas fa-chalkboard-teacher"></i> إدارة المعلمين</a></li>
            <li><a href="classes.php"><i class="fas fa-users-class"></i> المجموعات</a></li>
            <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
            <li><a href="attendance.php"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
            <li><a href="payments.php"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
                <li><a href="subscriptions.php" class="active"><i class="fas fa-handshake"></i> إدارة الاشتراكات</a></li>
            <?php endif; ?>
            <li><a href="logout_processing.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>إدارة الاشتراك: <?php echo htmlspecialchars($subscription_data['center_username'] ?? ''); ?></h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role']) && $_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <div class="form-container">
            <h2>تفاصيل الاشتراك</h2>
            <?php if (!empty($message)): ?>
                <div class="flash-message <?php echo $message_type; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <div class="current-plan-info">
                <i class="fas fa-info-circle"></i>
                <div>
                    الاشتراك الحالي للمركز <strong><?php echo htmlspecialchars($subscription_data['center_username']); ?></strong> هو باقة
                    <strong><?php echo htmlspecialchars($subscription_data['plan_name']); ?></strong> بسعر
                    <strong><?php echo number_format($subscription_data['price_per_month'], 2); ?> جنيه/شهرياً</strong>.
                </div>
            </div>

            <form action="" method="POST">
                <div class="form-group">
                    <label for="plan_id">الباقة:</label>
                    <select id="plan_id" name="plan_id" required>
                        <?php foreach ($available_plans as $plan): ?>
                            <option value="<?php echo htmlspecialchars($plan['id']); ?>"
                                <?php echo ($subscription_data['plan_id'] == $plan['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($plan['name'] . ' (' . number_format($plan['price_per_month'], 2) . ' جنيه/شهرياً)'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="start_date">تاريخ البدء:</label>
                    <input type="date" id="start_date" name="start_date"
                           value="<?php echo htmlspecialchars($subscription_data['start_date']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="end_date">تاريخ الانتهاء:</label>
                    <input type="date" id="end_date" name="end_date"
                           value="<?php echo htmlspecialchars($subscription_data['end_date']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="status">الحالة:</label>
                    <select id="status" name="status" required>
                        <option value="active" <?php echo ($subscription_data['status'] == 'active') ? 'selected' : ''; ?>>نشط</option>
                        <option value="expired" <?php echo ($subscription_data['status'] == 'expired') ? 'selected' : ''; ?>>منتهي</option>
                        <option value="cancelled" <?php echo ($subscription_data['status'] == 'cancelled') ? 'selected' : ''; ?>>ملغى</option>
                        <option value="pending" <?php echo ($subscription_data['status'] == 'pending') ? 'selected' : ''; ?>>معلق</option>
                    </select>
                </div>

                <div class="form-actions">
                    <a href="subscriptions.php" class="btn-cancel"><i class="fas fa-times-circle"></i> إلغاء</a>
                    <button type="submit" class="btn-submit"><i class="fas fa-save"></i> حفظ التغييرات</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
