<?php
session_start(); // تأكد من استدعاء session_start()
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php'; // تأكد من تضمين functions.php لدوال مثل redirectIfNotLoggedIn, isAdmin, sanitizeInput

redirectIfNotLoggedIn(); // تأكد من تسجيل الدخول

$current_user_id = $_SESSION['user_id'];
$current_user_role = $_SESSION['role'];
$message = '';
$message_type = '';

// معالجة طلب AJAX لوضع علامة كمقروء
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'mark_read') {
    $notification_id = sanitizeInput($_POST['notification_id']);
    
    $sql_update = "UPDATE user_notifications SET is_read = 1 WHERE id = ?";
    $params_update = [$notification_id];
    $types_update = "i";

    if (!isAdmin()) { // If not admin, add user_id filter
        $sql_update .= " AND user_id = ?";
        $params_update[] = $current_user_id;
        $types_update .= "i";
    }

    $stmt = $conn->prepare($sql_update);
    if ($stmt) {
        $bind_args_update = [$types_update];
        foreach ($params_update as $key => &$value) {
            $bind_args_update[] = &$params_update[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_args_update);

        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo json_encode(['status' => 'success', 'message' => 'تم وضع علامة مقروء على الإشعار.']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'الإشعار غير موجود أو ليس لديك صلاحية لتعديله.']);
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'خطأ في تحديث الإشعار: ' . $conn->error]);
        }
        $stmt->close();
    } else {
        echo json_encode(['status' => 'error', 'message' => 'خطأ في تحضير استعلام التحديث: ' . $conn->error]);
    }
    exit();
}

// معالجة طلب AJAX لمسح كل الإشعارات المقروءة
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'clear_read') {
    $sql_clear = "DELETE FROM user_notifications WHERE is_read = 1";
    $params = [];
    $param_types = "";

    if (!isAdmin()) {
        $sql_clear .= " AND user_id = ?";
        $params[] = $current_user_id;
        $param_types .= "i";
    }

    $stmt = $conn->prepare($sql_clear);
    if ($stmt) {
        if (!empty($params)) {
            $bind_params = [$param_types];
            foreach ($params as $key => $value) {
                $bind_params[] = &$params[$key];
            }
            call_user_func_array([$stmt, 'bind_param'], $bind_params);
        }
        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'تم مسح ' . $stmt->affected_rows . ' إشعار مقروء.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'خطأ في مسح الإشعارات: ' . $conn->error]);
        }
        $stmt->close();
    } else {
        echo json_encode(['status' => 'error', 'message' => 'خطأ في تحضير استعلام المسح: ' . $conn->error]);
    }
    exit();
}

// معالجة حذف إشعار فردي
if ($_SERVER["REQUEST_METHOD"] == "GET" && isset($_GET['action']) && $_GET['action'] == 'delete_single' && isset($_GET['id'])) {
    $notification_id = sanitizeInput($_GET['id']);

    $sql_delete = "DELETE FROM user_notifications WHERE id = ?";
    $params = [$notification_id];
    $param_types = "i";

    if (!isAdmin()) {
        $sql_delete .= " AND user_id = ?";
        $params[] = $current_user_id;
        $param_types .= "i";
    }

    $stmt = $conn->prepare($sql_delete);
    if ($stmt) {
        if (!empty($params)) {
            $bind_params = [$param_types];
            foreach ($params as $key => $value) {
                $bind_params[] = &$params[$key];
            }
            call_user_func_array([$stmt, 'bind_param'], $bind_params);
        }
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                $_SESSION['message'] = "تم حذف الإشعار بنجاح.";
                $_SESSION['message_type'] = "success";
            } else {
                $_SESSION['message'] = "الإشعار غير موجود أو ليس لديك صلاحية لحذفه.";
                $_SESSION['message_type'] = "error";
            }
        } else {
            $_SESSION['message'] = "خطأ في حذف الإشعار: " . $conn->error;
            $_SESSION['message_type'] = "error";
        }
        $stmt->close();
    } else {
        $_SESSION['message'] = "خطأ في تحضير استعلام الحذف: " . $conn->error;
        $_SESSION['message_type'] = "error";
    }
    header("Location: notifications.php");
    exit();
}


// جلب الإشعارات للمستخدم الحالي بناءً على دوره
$notifications = [];
$sql_select = "SELECT un.*, u.username AS sender_username
               FROM user_notifications un
               LEFT JOIN users u ON un.user_id = u.id";

$where_clauses = [];
$params = [];
$param_types = "";

if (!isAdmin()) {
    $where_clauses[] = "un.user_id = ?";
    $params[] = $current_user_id;
    $param_types .= "i";
}

// تصفية حسب الحالة (مقروء/غير مقروء/الكل)
if (isset($_GET['filter_status']) && ($_GET['filter_status'] === 'read' || $_GET['filter_status'] === 'unread')) {
    $status_filter = ($_GET['filter_status'] === 'read') ? 1 : 0;
    $where_clauses[] = "un.is_read = ?";
    $params[] = $status_filter;
    $param_types .= "i";
}

if (!empty($where_clauses)) {
    $sql_select .= " WHERE " . implode(" AND ", $where_clauses);
}

$sql_select .= " ORDER BY un.created_at DESC";

// تنفيذ الاستعلام
$result = null;
if (!empty($params)) {
    $stmt = $conn->prepare($sql_select);
    if ($stmt) {
        $bind_params = [$param_types];
        foreach ($params as $key => $value) {
            $bind_params[] = &$params[$key];
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_params);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
    } else {
        error_log("SQL Prepare Error (notifications-fetch): " . $conn->error);
    }
} else {
    $result = $conn->query($sql_select);
    if (!$result) {
        error_log("SQL Query Error (notifications-fetch): " . $conn->error);
    }
}

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $notifications[] = $row;
    }
}

// جلب عدد الإشعارات غير المقروءة
$unread_count = 0;
$stmt_unread = $conn->prepare("SELECT COUNT(id) AS count FROM user_notifications WHERE user_id = ? AND is_read = 0");
if ($stmt_unread) {
    $stmt_unread->bind_param("i", $current_user_id);
    $stmt_unread->execute();
    $result_unread = $stmt_unread->get_result();
    if ($row_unread = $result_unread->fetch_assoc()) {
        $unread_count = $row_unread['count'];
    }
    $stmt_unread->close();
}


// معالجة رسائل الفلاش (إذا كانت موجودة)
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
    <title>إشعاراتي - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
                   /* الأنماط العامة للصفحة */
        body {
            font-family: 'Cairo', sans-serif; /* خط عربي أنيق */
            background-color: #eef2f6; /* لون خلفية فاتح وناعم جدا */
            margin: 0;
            display: flex;
            direction: rtl;
            text-align: right;
            color: #2c3e50; /* لون نص أساسي أزرق غامق */
            min-height: 100vh;
            flex-direction: column;
            line-height: 1.6; /* تحسين تباعد الأسطر */
        }

        /* أنماط الشريط الجانبي والرأس - ستظل كما هي من style.css أو أكوادك السابقة */
        .sidebar {
            width: 250px;
            background-color: #2c3b41;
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
            margin-right: 250px;
            padding: 30px;
            flex-grow: 1;
            width: calc(100% - 250px);
            display: flex;
            flex-direction: column; /* لجعل المحتوى الرئيسي عمودياً ويدعم footer */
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
        /* الأنماط الأساسية والمشتركة لكل الصفحات 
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
        /* أنماط خاصة بلوحة التحكم */
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 30px; /* مسافة أكبر */
            margin-bottom: 40px;
        }
        .card {
            background-color: #ffffff;
            padding: 25px; /* بادينج أصغر قليلا للبطاقة */
            border-radius: 15px; /* حواف دائرية أكبر */
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12); /* ظل أقوى وعميق */
            text-align: center;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border: 1px solid #dcdfe4; /* حدود خفيفة */
            position: relative; /* للعنصر الزخرفي */
            overflow: hidden; /* لإخفاء أي عناصر تخرج عن الحواف */
        }  */
        .card:hover {
            transform: translateY(-8px); /* حركة لأعلى عند التحويم */
            box-shadow: 0 15px 45px rgba(0, 0, 0, 0.18); /* ظل أقوى عند التحويم */
        }
        /* تأثير زخرفي لزاوية البطاقة */
        .card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 0;
            height: 0;
            border-top: 30px solid #4CAF50; /* حجم أصغر للتأثير الزخرفي */
            border-left: 30px solid transparent; /* حجم أصغر للتأثير الزخرفي */
            z-index: 2;
        }
        .card h3 {
            margin-top: 0;
            margin-bottom: 12px; /* مسافة أقل بعد العنوان */
            color: #2c3e50; /* أزرق كحلي */
            font-size: 22px; /* حجم خط أصغر قليلا */
            font-weight: 700; /* خط أثقل */
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            justify-content: center; /* توسيط العنوان */
            gap: 8px; /* مسافة أقل بين الأيقونة والنص */
        }
        .card h3 i {
            font-size: 1.0em; /* حجم أيقونة أصغر قليلاً */
            color: #fbc02d; /* لون ذهبي للأيقونات */
        }
        .card .value {
            font-size: 42px; /* حجم خط أصغر قليلا للقيم */
            font-weight: 900; /* خط أسود (Black) */
            color: #4CAF50; /* أخضر زمردي */
            line-height: 1.2;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.1);
        }
        .card.expenses .value { color: #e74c3c; } /* أحمر */
        .card.payments .value { color: #28a745; } /* أخضر */
        .card.profit .value { color: #3498db; } /* أزرق */
        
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

        .footer {
            text-align: center;
            padding: 20px;
            color: #6c757d;
            font-size: 14px;
            border-top: 1px solid #e9ecef;
            margin-top: auto; /* يدفع الفوتر للأسفل في حالة وجود مساحة فارغة */
        }
        /* أنماط جديدة للرسوم البيانية */
        .chart-container-card {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            margin-bottom: 30px;
            border: 1px solid #dcdfe4;
            transition: all 0.3s ease;
            height: 400px; /* ارتفاع ثابت للرسم البياني */
            display: flex;
            flex-direction: column;
            justify-content: space-between; /* لتحسين التباعد داخل البطاقة */
        }
        .chart-container-card:hover {
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
        }
        .chart-container-card h3 {
            color: #2c3e50;
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e0e6ed;
            text-align: center;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        .chart-container-card h3 i {
            font-size: 1.1em;
            color: #fbc02d;
        }
        .chart-canvas-wrapper { /* لتضمين Canvas بشكل أفضل */
            position: relative;
            flex-grow: 1;
            width: 100%;
            /* min-height: 0; */ /* مهم في flex-direction column لمنع التمدد */
        }
        .chart-canvas-wrapper canvas {
            max-height: 100%; /* تأكد أن الكانفاس لا يتجاوز الارتفاع المتاح */
        }


        /* CSS styles (kept as in your provided code, assume they are either inline or in style.css) */
        body { font-family: 'Cairo', sans-serif; background-color: #eef2f6; margin: 0; display: flex; direction: rtl; text-align: right; color: #2c3e50; min-height: 100vh; line-height: 1.6; }
        .main-content { margin-right: 280px; padding: 30px; flex-grow: 1; max-width: calc(100% - 280px); box-sizing: border-box; overflow-x: hidden; display: flex; flex-direction: column; }
        .container { background-color: #ffffff; padding: 30px; border-radius: 15px; box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1); margin-bottom: 40px; border: 1px solid #e0e6ed; }
        .container h2 { font-size: 28px; font-weight: 800; color: #34495e; margin-bottom: 25px; padding-bottom: 15px; border-bottom: 2px dashed #dcdfe4; display: flex; align-items: center; gap: 12px; }
        .container h2 i { color: #f39c12; font-size: 1.1em; }

        .notification-filters { display: flex; justify-content: flex-end; margin-bottom: 20px; gap: 15px; }
        .notification-filters select { padding: 8px 12px; border: 1px solid #aebac9; border-radius: 8px; font-size: 1rem; background-color: #fcfdfe; transition: all 0.3s ease; }
        .notification-filters select:focus { border-color: #3498db; outline: none; box-shadow: 0 0 0 0.2rem rgba(52, 152, 219, 0.25); }

        .notification-list { list-style: none; padding: 0; }
        .notification-item { background-color: #fbfdff; border: 1px solid #e0e6ed; border-radius: 10px; padding: 15px 20px; margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center; transition: all 0.3s ease; box-shadow: 0 2px 8px rgba(0,0,0,0.05); }
        .notification-item.unread { background-color: #e3f2fd; /* لون مختلف للإشعارات غير المقروءة */ border-color: #bbdefb; font-weight: 600; }
        .notification-item.unread:hover { background-color: #d0e8fd; }
        .notification-item:hover { transform: translateY(-2px); box-shadow: 0 4px 15px rgba(0,0,0,0.1); }

        .notification-content { flex-grow: 1; padding-left: 15px; }
        .notification-content p { margin: 0; font-size: 1.05rem; color: #2c3e50; }
        .notification-content .message-text { line-height: 1.5; }
        .notification-content .notification-date { font-size: 0.85rem; color: #7f8c8d; margin-top: 5px; }

        .notification-actions { display: flex; gap: 10px; align-items: center; }
        .notification-actions a { padding: 8px 12px; border-radius: 8px; text-decoration: none; font-size: 0.9rem; font-weight: 600; transition: all 0.3s ease; }
        .notification-actions .view-link { background-color: #3498db; color: white; box-shadow: 0 2px 5px rgba(52, 152, 219, 0.2); }
        .notification-actions .view-link:hover { background-color: #2980b9; transform: translateY(-1px); }
        .notification-actions .mark-read-btn { background-color: #2ecc71; color: white; box-shadow: 0 2px 5px rgba(46, 204, 113, 0.2); }
        .notification-actions .mark-read-btn:hover { background-color: #27ae60; transform: translateY(-1px); }
        .notification-actions .delete-btn { background-color: #e74c3c; color: white; box-shadow: 0 2px 5px rgba(231, 76, 60, 0.2); }
        .notification-actions .delete-btn:hover { background-color: #c0392b; transform: translateY(-1px); }
        .no-notifications { text-align: center; padding: 40px; font-size: 20px; color: #a0a0a0; background-color: #fdfdfd; border-radius: 15px; box-shadow: 0 5px 20px rgba(0,0,0,0.08); border: 1px solid #dcdfe4; }
        .unread-count-box { background-color: #ffedc2; /* خلفية صفراء فاتحة */ color: #b07c00; /* نص أصفر داكن */ padding: 10px 15px; border-radius: 8px; font-weight: 700; font-size: 1.1rem; text-align: center; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border: 1px solid #ffdb91; }
        .unread-count-box strong { color: #f39c12; /* لون برتقالي للقيمة */ font-size: 1.2em; margin-left: 5px; }
    </style>
</head>
<body>
    <div class="sidebar">
        <h2><i class="fas fa-robot"></i> السكرتير الذكي</h2>
        <ul>
            <li><a href="index.php" class="active"><i class="fas fa-tachometer-alt"></i> لوحة التحكم</a></li>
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
                <li><a href="alert_settings.php"><i class="fas fa-bell"></i> إعدادات التنبيهات</a></li>
            <?php endif; ?>
            <li><a href="notifications.php" class="active"><i class="fas fa-bell"></i> الإشعارات <span id="unread_notifications_count" class="notification-count"></span></a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>الإشعارات</h1>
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

        <div class="table-container">
            <?php if (!empty($notifications)): ?>
                <?php foreach ($notifications as $notification): ?>
                    <div class="notification-item <?php echo $notification['is_read'] ? '' : 'unread'; ?>">
                        <div class="icon">
                            <?php
                                // أيقونات مختلفة لأنواع الإشعارات
                                switch ($notification['notification_type']) {
                                    case 'repeated_absence':
                                        echo '<i class="fas fa-user-times"></i>';
                                        break;
                                    case 'low_grades':
                                        echo '<i class="fas fa-chart-line-down"></i>';
                                        break;
                                    case 'overdue_payment':
                                        echo '<i class="fas fa-money-bill-wave-alt"></i>';
                                        break;
                                    case 'unauthorized_access':
                                        echo '<i class="fas fa-shield-alt"></i>';
                                        break;
                                    case 'top_student_congratulations':
                                        echo '<i class="fas fa-trophy"></i>';
                                        break;
                                    default:
                                        echo '<i class="fas fa-info-circle"></i>';
                                }
                            ?>
                        </div>
                        <div class="content">
                            <p><?php echo htmlspecialchars($notification['message']); ?></p>
                            <small>تاريخ الإشعار: <?php echo htmlspecialchars($notification['created_at']); ?></small>
                        </div>
                        <div class="actions">
                            <?php if (!empty($notification['link_url'])): ?>
                                <a href="<?php echo htmlspecialchars($notification['link_url']); ?>">عرض التفاصيل</a>
                            <?php endif; ?>
                            <?php if (!$notification['is_read']): ?>
                                <button class="mark-as-read-btn" data-notification-id="<?php echo $notification['id']; ?>">وضع علامة كمقروء</button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <button class="clear-all-btn" id="clear_all_notifications">مسح كل الإشعارات المقروءة</button>
            <?php else: ?>
                <p class="no-notifications">لا توجد إشعارات حالياً.</p>
            <?php endif; ?>
        </div>
    </div>

    <script>
        $(document).ready(function() {
            // دالة لجلب عدد الإشعارات غير المقروءة وتحديث العداد
            function updateUnreadNotificationsCount() {
                $.ajax({
                    url: 'get_unread_notifications_count.php', // ملف جديد سنقوم بإنشائه
                    type: 'GET',
                    success: function(count) {
                        if (count > 0) {
                            $('#unread_notifications_count').text(count).show();
                        } else {
                            $('#unread_notifications_count').text('').hide();
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error("Error fetching unread notifications count:", status, error);
                    }
                });
            }

            // استدعاء الدالة عند تحميل الصفحة
            updateUnreadNotificationsCount();

            // تحديث العداد كل فترة زمنية (مثلاً كل 30 ثانية)
            setInterval(updateUnreadNotificationsCount, 30000); // 30 ثانية

            // معالجة النقر على زر "وضع علامة كمقروء"
            $('.mark-as-read-btn').on('click', function() {
                var notificationId = $(this).data('notification-id');
                var $button = $(this); // حفظ مرجع للزر

                $.ajax({
                    url: 'notifications.php', // التغيير هنا: إرسال إلى نفس الصفحة
                    type: 'POST',
                    data: { action: 'mark_read', notification_id: notificationId }, // إرسال action للملف
                    dataType: 'json', // توقع استجابة JSON
                    success: function(response) {
                        if (response.status === 'success') {
                            $button.closest('.notification-item').removeClass('unread').addClass('read');
                            $button.remove(); // إزالة الزر بعد التعليم كمقروء
                            updateUnreadNotificationsCount(); // تحديث العداد
                        } else {
                            alert('حدث خطأ: ' + response.message);
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error("Error marking notification as read:", status, error);
                        alert('حدث خطأ أثناء معالجة طلبك.');
                    }
                });
            });

            // معالجة النقر على زر "مسح كل الإشعارات المقروءة"
            $('#clear_all_notifications').on('click', function() {
                if (confirm('هل أنت متأكد أنك تريد مسح جميع الإشعارات المقروءة؟')) {
                    $.ajax({
                        url: 'notifications.php', // التغيير هنا: إرسال إلى نفس الصفحة
                        type: 'POST',
                        data: { action: 'clear_read' }, // إرسال action للملف
                        dataType: 'json', // توقع استجابة JSON
                        success: function(response) {
                            if (response.status === 'success') {
                                location.reload(); // إعادة تحميل الصفحة لرؤية التغييرات
                            } else {
                                alert('حدث خطأ: ' + response.message);
                            }
                        },
                        error: function(xhr, status, error) {
                            console.error("Error clearing read notifications:", status, error);
                            alert('حدث خطأ أثناء معالجة طلبك.');
                        }
                    });
                }
            });
        });
    </script>
</body>
</html>