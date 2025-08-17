<?php
// add_edit_user.php
require_once 'db_config.php';
require_once 'functions.php'; // تأكد من وجود ملف functions.php الذي يحتوي على sanitizeInput و hashPassword و isAdmin و redirectIfNotLoggedIn و logActivity
redirectIfNotLoggedIn();
redirectIfNotAdmin(); // هذه الصفحة للمدير فقط!

$user_id = null;
$user_data = [
    'username' => '',
    'role' => 'user', // الدور الافتراضي عند الإضافة هو "user"
    'reports_to_user_id' => null, // افتراضيًا لا يتبع لأحد
    'associated_teacher_id' => null // افتراضيًا لا يرتبط بملف مدرس
];
$form_title = "إضافة مستخدم جديد";
$error_message = '';
$password_required = true; // كلمة المرور مطلوبة عند الإضافة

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

// 1. جلب قائمة المدرسين (المستخدمين ذوي الدور 'teacher') للـ 'سكرتارية':
$teachers_list_for_secretary = [];
$stmt_teachers_for_secretary = $conn->prepare("SELECT id, username FROM users WHERE role = 'teacher' ORDER BY username ASC");
if ($stmt_teachers_for_secretary) {
    $stmt_teachers_for_secretary->execute();
    $result_teachers_for_secretary = $stmt_teachers_for_secretary->get_result();
    while ($row = $result_teachers_for_secretary->fetch_assoc()) {
        $teachers_list_for_secretary[] = $row;
    }
    $stmt_teachers_for_secretary->close();
}

// 2. جلب قائمة ملفات المدرسين (من جدول 'teachers') لربط المستخدمين ذوي الدور 'teacher':
$teacher_profiles_list = [];
$stmt_teacher_profiles = $conn->prepare("SELECT id, name FROM teachers ORDER BY name ASC");
if ($stmt_teacher_profiles) {
    $stmt_teacher_profiles->execute();
    $result_teacher_profiles = $stmt_teacher_profiles->get_result();
    while ($row = $result_teacher_profiles->fetch_assoc()) {
        $teacher_profiles_list[] = $row;
    }
    $stmt_teacher_profiles->close();
}

// تحديد معرف الباقة الحالية للمستخدم (إذا كان وضع تعديل) أو الباقة الافتراضية
$current_user_plan_id = null;
$current_user_subscription_id = null; // لتتبع معرف الاشتراك في جدول center_subscriptions

// إذا كان هناك معرف مستخدم في الرابط، فهذا يعني أننا في وضع التعديل
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $user_id = sanitizeInput($_GET['id']);
    $form_title = "تعديل المستخدم";
    $password_required = false; // كلمة المرور ليست مطلوبة عند التعديل ما لم يتم إدخالها

    // تم تعديل الاستعلام لجلب associated_teacher_id
    $stmt = $conn->prepare("SELECT id, username, role, reports_to_user_id, associated_teacher_id FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 1) {
        $user_data = $result->fetch_assoc();

        // جلب الباقة الحالية للمستخدم
        $stmt_current_plan = $conn->prepare("SELECT id, plan_id FROM center_subscriptions WHERE center_id = ? AND status = 'active' ORDER BY end_date DESC LIMIT 1");
        if ($stmt_current_plan) {
            $stmt_current_plan->bind_param("i", $user_id);
            $stmt_current_plan->execute();
            $result_current_plan = $stmt_current_plan->get_result();
            if ($row_current_plan = $result_current_plan->fetch_assoc()) {
                $current_user_plan_id = $row_current_plan['plan_id'];
                $current_user_subscription_id = $row_current_plan['id'];
            }
            $stmt_current_plan->close();
        }

    } else {
        $_SESSION['message'] = "المستخدم غير موجود.";
        $_SESSION['message_type'] = "error";
        header("Location: users.php");
        exit();
    }
    $stmt->close();
}

// معالجة بيانات النموذج عند الإرسال
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = sanitizeInput($_POST['username']);
    $role = sanitizeInput($_POST['role']);
    $password = $_POST['password']; // لا نقوم بتنظيفها الآن لتشفيرها
    $confirm_password = $_POST['confirm_password'];
    $selected_plan_id = isset($_POST['plan_id']) ? (int)$_POST['plan_id'] : null;
    $reports_to_user_id = isset($_POST['reports_to_user_id']) && !empty($_POST['reports_to_user_id']) ? (int)sanitizeInput($_POST['reports_to_user_id']) : null; // جلب وحفظ الـ ID للمدرس التابع له السكرتارية
    $associated_teacher_id = isset($_POST['associated_teacher_id']) && !empty($_POST['associated_teacher_id']) ? (int)sanitizeInput($_POST['associated_teacher_id']) : null; // جلب وحفظ الـ ID لملف المدرس المرتبط

    // إذا كان في وضع التعديل ولم يتم إدخال كلمة مرور جديدة، استخدم القديمة
    if ($user_id && empty($password)) {
        $password_hashed = null; // لن نغير كلمة المرور
    } else {
        // كلمة مرور جديدة أو إضافة مستخدم جديد
        if (empty($password) && $password_required) {
            $error_message = "الرجاء إدخال كلمة المرور.";
        } elseif ($password !== $confirm_password) {
            $error_message = "كلمة المرور وتأكيد كلمة المرور غير متطابقين.";
        } elseif (strlen($password) < 6) {
            $error_message = "يجب أن تكون كلمة المرور 6 أحرف على الأقل.";
        } else {
            $password_hashed = hashPassword($password); // تشفير كلمة المرور
        }
    }

    // تحقق من أن السكرتارية تتبع لمدرس
    if ($role == 'secretary' && empty($reports_to_user_id)) {
        $error_message = "يجب تحديد المدرس الذي تتبع له السكرتارية.";
    }
    // تحقق من أن المدرس مرتبط بملف تعريف مدرس
    if ($role == 'teacher' && empty($associated_teacher_id)) {
        $error_message = "يجب ربط المستخدم من دور 'مدرس' بملف تعريف مدرس موجود.";
    }

    // تم تعديل هذا الشرط ليشمل الأدوار الجديدة
    if (empty($username) || ($user_id === null && empty($password_hashed) && $password_required)) {
        $error_message = "الرجاء ملء جميع الحقول المطلوبة.";
    } elseif (!in_array($role, ['admin', 'user', 'teacher', 'secretary'])) { // تم إضافة الأدوار الجديدة هنا
        $error_message = "الدور المحدد غير صالح.";
    } elseif ($selected_plan_id === null) {
        $error_message = "الرجاء اختيار باقة للمستخدم.";
    } else {
        // التحقق من تكرار اسم المستخدم
        $username_check_sql = "SELECT id FROM users WHERE username = ?";
        if ($user_id) { // إذا كنا في وضع التعديل، استبعد المستخدم الحالي من التحقق
            $username_check_sql .= " AND id != ?";
        }
        $stmt_check_username = $conn->prepare($username_check_sql);
        if ($user_id) {
            $stmt_check_username->bind_param("si", $username, $user_id);
        } else {
            $stmt_check_username->bind_param("s", $username);
        }
        $stmt_check_username->execute();
        $username_check_result = $stmt_check_username->get_result();

        if ($username_check_result->num_rows > 0) {
            $error_message = "اسم المستخدم هذا موجود بالفعل. الرجاء اختيار اسم آخر.";
        } else {
            // بدأ عملية حفظ المستخدم
            $conn->begin_transaction();
            $operation_success = false;

            try {
                if ($user_id) {
                    // تحديث المستخدم الموجود
                    // تعديل الاستعلام ليشمل reports_to_user_id و associated_teacher_id
                    $update_sql = "UPDATE users SET username = ?, role = ?, reports_to_user_id = ?, associated_teacher_id = ? WHERE id = ?";
                    $params = [$username, $role, $reports_to_user_id];
                    $types = "ssii"; // username, role, reports_to_user_id (s, s, i)

                    // تحديد قيمة associated_teacher_id بناءً على الدور الجديد
                    $actual_associated_teacher_id = null;
                    if ($role == 'teacher') {
                        $actual_associated_teacher_id = $associated_teacher_id; // القيمة المحددة من النموذج
                    }
                    $params[] = $actual_associated_teacher_id;
                    $types .= "i"; // associated_teacher_id

                    $params[] = $user_id;
                    $types .= "i"; // user_id

                    if ($password_hashed) {
                        $update_sql = "UPDATE users SET username = ?, password = ?, role = ?, reports_to_user_id = ?, associated_teacher_id = ? WHERE id = ?";
                        array_splice($params, 1, 0, [$password_hashed]); // Insert password after username
                        $types = "s" . $types; // add 's' for password
                    }

                    $stmt = $conn->prepare($update_sql);
                    if (!$stmt) { throw new Exception("خطأ في تحضير تحديث المستخدم: " . $conn->error); }
                    $stmt->bind_param($types, ...$params);

                    if (!$stmt->execute()) {
                        throw new Exception("خطأ في تحديث المستخدم: " . $conn->error);
                    }
                    $stmt->close();

                    // تحديث باقة الاشتراك للمستخدم الحالي
                    if ($selected_plan_id != $current_user_plan_id) {
                        // إغلاق الاشتراك القديم (إذا كان موجوداً)
                        if ($current_user_subscription_id) {
                            $stmt_end_old_sub = $conn->prepare("UPDATE center_subscriptions SET status = 'ended', end_date = CURDATE() WHERE id = ?");
                            if (!$stmt_end_old_sub) throw new Exception("خطأ في تحضير إنهاء الاشتراك القديم: " . $conn->error);
                            $stmt_end_old_sub->bind_param("i", $current_user_subscription_id);
                            if (!$stmt_end_old_sub->execute()) throw new Exception("خطأ في إنهاء الاشتراك القديم: " . $stmt_end_old_sub->error);
                            $stmt_end_old_sub->close();
                            logActivity($conn, 'subscription_change', "تم إنهاء الاشتراك القديم للمستخدم " . $username . " (ID: " . $user_id . ")");
                        }

                        // إنشاء اشتراك جديد
                        $start_date = date('Y-m-d');
                        $end_date = date('Y-m-d', strtotime('+1 year')); // افتراضياً سنة من الآن

                        $stmt_new_sub = $conn->prepare("INSERT INTO center_subscriptions (center_id, plan_id, start_date, end_date, status) VALUES (?, ?, ?, ?, 'active')");
                        if (!$stmt_new_sub) throw new Exception("خطأ في تحضير إنشاء الاشتراك الجديد: " . $conn->error);
                        $stmt_new_sub->bind_param("iiss", $user_id, $selected_plan_id, $start_date, $end_date);
                        if (!$stmt_new_sub->execute()) throw new Exception("خطأ في إنشاء الاشتراك الجديد: " . $stmt_new_sub->error);
                        $stmt_new_sub->close();
                        logActivity($conn, 'subscription_change', "تم تحديث اشتراك المستخدم " . $username . " (ID: " . $user_id . ") إلى الخطة ID: " . $selected_plan_id);
                    }

                    $_SESSION['message'] = "تم تحديث المستخدم بنجاح.";
                    $_SESSION['message_type'] = "success";
                    $operation_success = true;

                } else {
                    // إضافة مستخدم جديد
                    // تعديل الاستعلام ليشمل reports_to_user_id و associated_teacher_id
                    $insert_sql = "INSERT INTO users (username, password, role, reports_to_user_id, associated_teacher_id) VALUES (?, ?, ?, ?, ?)";
                    $stmt = $conn->prepare($insert_sql);
                    if (!$stmt) { throw new Exception("خطأ في تحضير إضافة المستخدم: " . $conn->error); }

                    // تحديد قيمة associated_teacher_id بناءً على الدور الجديد
                    $actual_associated_teacher_id = null;
                    if ($role == 'teacher') {
                        $actual_associated_teacher_id = $associated_teacher_id; // القيمة المحددة من النموذج
                    }

                    $stmt->bind_param("ssisi", $username, $password_hashed, $role, $reports_to_user_id, $actual_associated_teacher_id);
                    if (!$stmt->execute()) {
                        throw new Exception("خطأ في إضافة المستخدم: " . $conn->error);
                    }
                    $new_user_id = $conn->insert_id; // جلب الـ ID الخاص بالمستخدم الجديد
                    $stmt->close();

                    // إنشاء اشتراك للمستخدم الجديد
                    $start_date = date('Y-m-d');
                    $end_date = date('Y-m-d', strtotime('+1 year')); // اشتراك لمدة سنة افتراضياً

                    $stmt_sub = $conn->prepare("INSERT INTO center_subscriptions (center_id, plan_id, start_date, end_date, status) VALUES (?, ?, ?, ?, 'active')");
                    if (!$stmt_sub) throw new Exception("خطأ في تحضير إضافة اشتراك المستخدم الجديد: " . $conn->error);
                    $stmt_sub->bind_param("iiss", $new_user_id, $selected_plan_id, $start_date, $end_date);
                    if (!$stmt_sub->execute()) {
                        throw new Exception("خطأ في إضافة اشتراك المستخدم الجديد: " . $stmt_sub->error);
                    }
                    $stmt_sub->close();
                    logActivity($conn, 'new_user_subscription', "تم إضافة اشتراك للمستخدم الجديد " . $username . " (ID: " . $new_user_id . ") بالخطة ID: " . $selected_plan_id);

                    $_SESSION['message'] = "تم إضافة المستخدم بنجاح.";
                    $_SESSION['message_type'] = "success";
                    $operation_success = true;
                }

                $conn->commit(); // تأكيد جميع العمليات
                header("Location: users.php");
                exit();

            } catch (Exception $e) {
                $conn->rollback(); // التراجع عن جميع العمليات في حالة وجود خطأ
                $error_message = $e->getMessage();
            }
        }
        $stmt_check_username->close();
    }
    // في حالة وجود خطأ، تأكد من استعادة بيانات النموذج للعرض
    if (!empty($error_message)) {
        $user_data['username'] = $username;
        $user_data['role'] = $role;
        $user_data['reports_to_user_id'] = $reports_to_user_id; // استعادة قيمة reports_to_user_id في حالة الخطأ
        $user_data['associated_teacher_id'] = $associated_teacher_id; // استعادة قيمة associated_teacher_id في حالة الخطأ
        // هنا يجب أيضاً إعادة تعيين $current_user_plan_id إذا كانت عملية تعديل وفشلت
        if ($user_id) {
            $current_user_plan_id = $selected_plan_id; // للحفاظ على الاختيار في النموذج
        }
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
            right: 0; /* يضبطه على اليمين */
        }
    </style>
</head>
<body>
<div class="sidebar">
    <h2><i class="fas fa-robot"></i> السكرتير الذكي</h2>
    <ul>
        <li><a href="index.php"><i class="fas fa-tachometer-alt"></i> لوحة التحكم</a></li>
        <li><a href="students.php"><i class="fas fa-user-graduate"></i> إدارة الطلاب</a></li>

        <?php if (isAdmin() || isTeacher()): ?>
            <li><a href="teachers.php"><i class="fas fa-chalkboard-teacher"></i> إدارة المعلمين</a></li>
        <?php endif; ?>

        <?php if (isAdmin() || isTeacher()): ?>
            <li><a href="classes.php"><i class="fas fa-users-class"></i> المجموعات</a></li>
        <?php endif; ?>

        <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>

        <li><a href="attendance.php"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>

        <?php if (isAdmin() || isTeacher()): ?>
            <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
        <?php endif; ?>

        <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
        <li><a href="payments.php"><i class="fas fa-cash-register"></i> المتحصلات</a></li>

        <?php if (isAdmin() || isTeacher()): ?>
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
        <?php endif; ?>

        <?php if (isAdmin()): ?>
            <li><a href="users.php" class="active"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <li><a href="subscriptions.php"><i class="fas fa-handshake"></i> إدارة الاشتراكات</a></li>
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
            <?php
            // Display flash messages
            if (isset($_SESSION['message'])): ?>
                <div class="flash-message <?php echo $_SESSION['message_type']; ?>">
                    <?php echo $_SESSION['message']; ?>
                </div>
                <?php
                // Clear the messages after displaying them
                unset($_SESSION['message']);
                unset($_SESSION['message_type']);
            endif;
            ?>
            <?php if (!empty($error_message)): ?>
                <div class="error-message"><?php echo $error_message; ?></div>
            <?php endif; ?>
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . ($user_id ? "?id=" . $user_id : ''); ?>" method="post">
                <div class="form-group">
                    <label for="username">اسم المستخدم: <span style="color: red;">*</span></label>
                    <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($user_data['username']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="password">كلمة المرور: <?php echo ($password_required ? '<span style="color: red;">*</span>' : '(اترك فارغاً لعدم التغيير)'); ?></label>
                    <input type="password" id="password" name="password" <?php echo ($password_required ? 'required' : ''); ?>>
                </div>
                <div class="form-group">
                    <label for="confirm_password">تأكيد كلمة المرور: <?php echo ($password_required ? '<span style="color: red;">*</span>' : '(اترك فارغاً لعدم التغيير)'); ?></label>
                    <input type="password" id="confirm_password" name="confirm_password" <?php echo ($password_required ? 'required' : ''); ?>>
                    <p class="note">يجب أن تكون كلمة المرور 6 أحرف على الأقل.</p>
                </div>
                
                <div class="form-group">
                    <label for="role">الدور: <span style="color: red;">*</span></label>
                    <select id="role" name="role" required>
                        <option value="user" <?php echo ($user_data['role'] == 'user') ? 'selected' : ''; ?>>مستخدم عادي</option>
                        <option value="teacher" <?php echo ($user_data['role'] == 'teacher') ? 'selected' : ''; ?>>مدرس</option>
                        <option value="admin" <?php echo ($user_data['role'] == 'admin') ? 'selected' : ''; ?>>مدير</option>
                        <option value="secretary" <?php echo ($user_data['role'] == 'secretary') ? 'selected' : ''; ?>>سكرتارية</option>
                    </select>
                </div>

                <div class="form-group" id="teacher_selection_group" style="display: <?php echo ($user_data['role'] == 'secretary') ? 'block' : 'none'; ?>;">
                    <label for="reports_to_user_id">تابع للمدرس (حساب المستخدم):</label>
                    <select id="reports_to_user_id" name="reports_to_user_id">
                        <option value="">-- لا يتبع لمدرس --</option>
                        <?php 
                        // تم تعديل منطق تحديد القيمة المختارة ليعتمد على $user_data['reports_to_user_id']
                        // في حالة التعديل، أو $_POST['reports_to_user_id'] في حالة فشل الإرسال
                        $selected_reports_to_user_id_display = (isset($_POST['reports_to_user_id']) && $user_data['role'] == 'secretary' && !empty($_POST['reports_to_user_id'])) ? (int)$_POST['reports_to_user_id'] : ($user_data['reports_to_user_id'] ?? '');

                        foreach ($teachers_list_for_secretary as $teacher_user): 
                        ?>
                            <option value="<?php echo htmlspecialchars($teacher_user['id']); ?>" 
                                <?php echo ($selected_reports_to_user_id_display == $teacher_user['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($teacher_user['username']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" id="teacher_profile_selection_group" style="display: <?php echo ($user_data['role'] == 'teacher') ? 'block' : 'none'; ?>;">
                    <label for="associated_teacher_id">ملف المدرس المرتبط (من جدول المعلمين):</label>
                    <select id="associated_teacher_id" name="associated_teacher_id">
                        <option value="">-- اختر ملف مدرس --</option>
                        <?php 
                        // تم تعديل منطق تحديد القيمة المختارة ليعتمد على $user_data['associated_teacher_id']
                        // في حالة التعديل، أو $_POST['associated_teacher_id'] في حالة فشل الإرسال
                        $selected_associated_teacher_id_display = (isset($_POST['associated_teacher_id']) && $user_data['role'] == 'teacher' && !empty($_POST['associated_teacher_id'])) ? (int)$_POST['associated_teacher_id'] : ($user_data['associated_teacher_id'] ?? '');
                        
                        foreach ($teacher_profiles_list as $teacher_profile): 
                        ?>
                            <option value="<?php echo htmlspecialchars($teacher_profile['id']); ?>" 
                                <?php echo ($selected_associated_teacher_id_display == $teacher_profile['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($teacher_profile['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="plan_id">باقة الاشتراك: <span style="color: red;">*</span></label>
                    <select id="plan_id" name="plan_id" required>
                        <option value="">-- اختر باقة --</option>
                        <?php foreach ($available_plans as $plan): ?>
                            <option value="<?php echo htmlspecialchars($plan['id']); ?>"
                                <?php echo ($plan['id'] == $current_user_plan_id) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($plan['name']); ?> (<?php echo htmlspecialchars($plan['price_per_month']); ?> جنيه/شهر)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-actions">
                    <a href="users.php" class="btn-cancel"><i class="fas fa-times-circle"></i> إلغاء</a>
                    <button type="submit" class="btn-submit"><i class="fas fa-save"></i> حفظ</button>
                </div>
            </form>
        </div>

        <div class="footer">
            <p>&copy; <?php echo date('Y'); ?> السكرتير الذكي. جميع الحقوق محفوظة.</p>
        </div>
    </div>
    
    <script src="js_local/jquery.min.js"></script>
    <script>
        $(document).ready(function() {
            var roleSelect = $('#role');
            var teacherSelectionGroup = $('#teacher_selection_group'); // for reports_to_user_id (secretary)
            var reportsToUserIdSelect = $('#reports_to_user_id');

            var teacherProfileSelectionGroup = $('#teacher_profile_selection_group'); // for associated_teacher_id (teacher)
            var associatedTeacherIdSelect = $('#associated_teacher_id');

            // Function to control the visibility of teacher selection fields
            function toggleTeacherSelectionFields() {
                // Hide both by default
                teacherSelectionGroup.hide();
                reportsToUserIdSelect.removeAttr('required');
                reportsToUserIdSelect.val(''); // Clear selection when hidden

                teacherProfileSelectionGroup.hide();
                associatedTeacherIdSelect.removeAttr('required');
                associatedTeacherIdSelect.val(''); // Clear selection when hidden

                if (roleSelect.val() === 'secretary') {
                    teacherSelectionGroup.show();
                    reportsToUserIdSelect.attr('required', 'required'); // Make required for secretary
                } else if (roleSelect.val() === 'teacher') {
                    teacherProfileSelectionGroup.show();
                    associatedTeacherIdSelect.attr('required', 'required'); // Make required for teacher
                }
            }

            // On role change
            roleSelect.on('change', toggleTeacherSelectionFields);

            // On page load (for cases where role comes from database)
            toggleTeacherSelectionFields();
        });
    </script>
</body>
</html>