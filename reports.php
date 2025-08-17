<?php
// smart_secretary_app/reports.php
session_start();
require_once 'db_config.php';
require_once 'functions.php';

redirectIfNotLoggedIn();

$current_user_id = $_SESSION['user_id'];
$current_user_role = $_SESSION['role'];
$_SESSION['role_name'] = $_SESSION['role'] === 'admin' ? 'مدير' : ($_SESSION['role'] === 'teacher' ? 'مدرس' : ($_SESSION['role'] === 'secretary' ? 'سكرتير' : 'مستخدم عادي'));


// القيم الافتراضية للفلاتر
$start_date = isset($_GET['start_date']) ? sanitizeInput($_GET['start_date']) : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? sanitizeInput($_GET['end_date']) : date('Y-m-d');


// ** ضبط فلاتر التاريخ الفعلية للاستعلامات المالية إذا كان المستخدم سكرتيرًا **
$financial_report_start_date = $start_date;
$financial_report_end_date = $end_date;

if (isSecretary()) {
    $financial_report_start_date = date('Y-m-d'); // اجعلها اليوم الحالي
    $financial_report_end_date = date('Y-m-d');   // اجعلها اليوم الحالي
}


// ** تحديد شروط الفلترة بناءً على الدور **
$teacher_filter_sql_for_students_classes = ''; // شرط الفلترة على جداول الطلاب والفصول
$teacher_filter_param = [];
$teacher_filter_type = '';

$effective_user_id_for_financials = null; // المستخدم الذي ستُسحب منه البيانات المالية (المسجل)
// FIX: Initialize the variable to prevent 'Undefined variable' warning
$effective_teacher_id = null; // ID المعلم الذي ستُسحب منه بيانات الطلاب


if (isAdmin()) {
    // المدير يرى كل شيء
} elseif (isTeacher()) {
    $effective_user_id_for_financials = $current_user_id; // المدرس يرى مصروفاته ومتحصلاته
    $effective_teacher_id = $current_user_id;
    $teacher_filter_sql_for_students_classes = " AND s.teacher_id = ?";
} elseif (isSecretary()) {
    $effective_user_id_for_financials = $current_user_id; // السكرتير يرى مصروفاته ومتحصلاته
    $stmt_secretary_teacher = $conn->prepare("SELECT reports_to_user_id FROM users WHERE id = ?");
    if ($stmt_secretary_teacher) {
        $stmt_secretary_teacher->bind_param("i", $current_user_id);
        $stmt_secretary_teacher->execute();
        $result_secretary_teacher = $stmt_secretary_teacher->get_result();
        if ($row = $result_secretary_teacher->fetch_assoc()) {
            $effective_teacher_id = $row['reports_to_user_id'];
        }
        $stmt_secretary_teacher->close();

        if ($effective_teacher_id === null) {
            $_SESSION['message'] = "حسابك كسكرتير غير مرتبط بأي مدرس. لا يمكن عرض التقارير المالية.";
            $_SESSION['message_type'] = "error";
        } else {
            $teacher_filter_sql_for_students_classes = " AND s.teacher_id = ?";
        }
    }
}


// ----------------------------------------------------
// 3. الملخص المالي للفترة المحددة
// ----------------------------------------------------
$total_expenses = 0;
$total_payments = 0;
$net_profit = 0;

if ($effective_user_id_for_financials !== null || isAdmin()) {
    // إجمالي المصروفات
    $sql_expenses = "SELECT COALESCE(SUM(amount), 0) AS total_expenses FROM expenses";
    $params_expenses = [];
    $param_types_expenses = "";
    $conditions_expenses = [];

    $conditions_expenses[] = "expense_date BETWEEN ? AND ?";
    $params_expenses[] = $financial_report_start_date;
    $params_expenses[] = $financial_report_end_date;
    $param_types_expenses .= "ss";

    if (!isAdmin()) {
        $conditions_expenses[] = "recorded_by_user_id = ?";
        $params_expenses[] = $effective_user_id_for_financials;
        $param_types_expenses .= "i";
    }

    $sql_expenses .= " WHERE " . implode(" AND ", $conditions_expenses);
    $stmt_expenses = $conn->prepare($sql_expenses);
    $stmt_expenses->bind_param($param_types_expenses, ...$params_expenses);
    $stmt_expenses->execute();
    $result_expenses = $stmt_expenses->get_result();
    if ($result_expenses) {
        $total_expenses = $result_expenses->fetch_assoc()['total_expenses'];
    }
    $stmt_expenses->close();

    // إجمالي المتحصلات
    $sql_payments = "SELECT COALESCE(SUM(amount), 0) AS total_payments FROM payments";
    $params_payments = [];
    $param_types_payments = "";
    $conditions_payments = [];

    $conditions_payments[] = "payment_date BETWEEN ? AND ?";
    $params_payments[] = $financial_report_start_date;
    $params_payments[] = $financial_report_end_date;
    $param_types_payments .= "ss";

    if (!isAdmin()) {
        $conditions_payments[] = "recorded_by_user_id = ?";
        $params_payments[] = $effective_user_id_for_financials;
        $param_types_payments .= "i";
    }
    
    $sql_payments .= " WHERE " . implode(" AND ", $conditions_payments);
    $stmt_payments = $conn->prepare($sql_payments);
    $stmt_payments->bind_param($param_types_payments, ...$params_payments);
    $stmt_payments->execute();
    $result_payments = $stmt_payments->get_result();
    if ($result_payments) {
        $total_payments = $result_payments->fetch_assoc()['total_payments'];
    }
    $stmt_payments->close();

    $net_profit = $total_payments - $total_expenses;
}


// ----------------------------------------------------
// 4. إحصائيات عامة (للمدير والمدرس فقط)
// ----------------------------------------------------
if (!isSecretary()) {
    $total_students = 0;
    $total_active_students = 0;
    $total_teachers = 0;
    $total_classes = 0;

    $params_students = [];
    $param_types_students = '';
    $where_students = 'WHERE 1=1';

    if (isTeacher()) {
        $where_students .= " AND s.teacher_id = ?";
        $params_students[] = $effective_teacher_id;
        $param_types_students .= "i";
    }

    $sql_students_count = "SELECT COUNT(*) AS count FROM students s " . $where_students;
    $stmt_students = $conn->prepare($sql_students_count);
    if (!empty($params_students)) {
        $stmt_students->bind_param($param_types_students, ...$params_students);
    }
    $stmt_students->execute();
    $result_students = $stmt_students->get_result();
    if ($result_students) {
        $total_students = $result_students->fetch_assoc()['count'];
    }
    $stmt_students->close();

    $sql_active_students_count = "SELECT COUNT(*) AS count FROM students s " . $where_students . " AND s.is_fees_paid = FALSE";
    $stmt_active_students = $conn->prepare($sql_active_students_count);
    if (!empty($params_students)) {
        $stmt_active_students->bind_param($param_types_students, ...$params_students);
    }
    $stmt_active_students->execute();
    $result_active_students = $stmt_active_students->get_result();
    if ($result_active_students) {
        $total_active_students = $result_active_students->fetch_assoc()['count'];
    }
    $stmt_active_students->close();

    if (isAdmin()) {
        $result_teachers = $conn->query("SELECT COUNT(*) AS count FROM users WHERE role = 'teacher'");
        if ($result_teachers) {
            $total_teachers = $result_teachers->fetch_assoc()['count'];
        }
    }

    $sql_classes_count = "SELECT COUNT(*) AS count FROM classes c WHERE 1=1";
    $params_classes = [];
    $param_types_classes = '';
    if (isTeacher()) {
        $sql_classes_count .= " AND c.teacher_id = ?";
        $params_classes[] = $effective_teacher_id;
        $param_types_classes .= 'i';
    }
    $stmt_classes = $conn->prepare($sql_classes_count);
    if (!empty($params_classes)) {
        $stmt_classes->bind_param($param_types_classes, ...$params_classes);
    }
    $stmt_classes->execute();
    $result_classes = $stmt_classes->get_result();
    if ($result_classes) {
        $total_classes = $result_classes->fetch_assoc()['count'];
    }
    $stmt_classes->close();
}


$conn->close();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>التقارير - السكرتير الذكي</title>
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
            color: #ffffff; /* أيقونة بيضاء في الحالة النشطة */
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
        .report-filters { background-color: #ffffff; padding: 25px; border-radius: 15px; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08); margin-bottom: 30px; display: flex; gap: 25px; flex-wrap: wrap; align-items: flex-end; border: 1px solid #dcdfe4; transition: all 0.3s ease; }
        .report-filters:hover { box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12); }
        .report-filters .filter-group { flex: 1; min-width: 180px; }
        .report-filters .filter-group label { display: block; margin-bottom: 10px; font-weight: 700; color: #2c3e50; font-size: 1.1rem; }
        .report-filters input[type="date"], .report-filters button { padding: 14px 20px; border: 1px solid #aebac9; border-radius: 10px; font-size: 17px; width: 100%; box-sizing: border-box; background-color: #fcfdfe; color: #4a4a4a; transition: all 0.3s ease; }
        .report-filters input[type="date"]:focus { border-color: #4CAF50; box-shadow: 0 0 0 0.25rem rgba(76, 175, 80, 0.25); outline: none; }
        .report-filters button { background: linear-gradient(to right, #3498db, #2980b9); color: white; border: none; cursor: pointer; font-size: 18px; font-weight: 700; transition: all 0.3s ease; box-shadow: 0 6px 20px rgba(52, 152, 219, 0.4); display: flex; align-items: center; gap: 8px; }
        .report-filters button:hover { background: linear-gradient(to right, #2980b9, #3498db); transform: translateY(-3px); box-shadow: 0 8px 30px rgba(52, 152, 219, 0.55); }
        .report-section { background-color: #ffffff; padding: 30px; border-radius: 15px; box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12); margin-bottom: 40px; border: 1px solid #dcdfe4; transition: all 0.3s ease; }
        .report-section:hover { box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15); }
        .report-section h3 { color: #2c3e50; margin-top: 0; margin-bottom: 25px; border-bottom: 3px solid #e0e6ed; padding-bottom: 15px; font-size: 28px; font-weight: 800; display: flex; align-items: center; gap: 12px; line-height: 1.2; }
        .report-section h3 i { color: #fbc02d; font-size: 26px; }
        .report-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 30px; margin-top: 20px; }
        .report-card { background-color: #fcfdfe; padding: 25px; border-radius: 12px; text-align: center; font-size: 18px; font-weight: 700; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); transition: transform 0.3s ease, box-shadow 0.3s ease; border: 1px solid #dcdfe4; position: relative; overflow: hidden; }
        .report-card:hover { transform: translateY(-5px); box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15); }
        .report-card::before { content: ''; position: absolute; top: 0; right: 0; width: 0; height: 0; border-top: 25px solid rgba(255,255,255,0.2); border-left: 25px solid transparent; z-index: 2; }
        .report-card h4 { margin-top: 0; margin-bottom: 12px; color: #34495e; font-size: 1.2rem; font-weight: 800; letter-spacing: 0.2px; }
        .report-card .value { font-size: 2.8rem; font-weight: 900; line-height: 1.2; text-shadow: 1px 1px 2px rgba(0,0,0,0.1); }
        .report-card.total-expenses { background-color: #ffebee; border-color: #ffcdd2; } .report-card.total-expenses .value { color: #e74c3c; }
        .report-card.total-payments { background-color: #e8f5e9; border-color: #c8e6c9; } .report-card.total-payments .value { color: #28a745; }
        .report-card.net-profit { background-color: #e3f2fd; border-color: #bbdefb; } .report-card.net-profit .value { color: #3498db; }
        .report-card.total-students { background-color: #fffde7; border-color: #fff9c4; } .report-card.total-students .value { color: #f39c12; }
        .report-card.active-students { background-color: #fbe9e7; border-color: #ffccbc; } .report-card.active-students .value { color: #e67e22; }
        .report-card.total-teachers { background-color: #e0f2f7; border-color: #b2ebf2; } .report-card.total-teachers .value { color: #00bcd4; }
        .report-card.total-classes { background-color: #f3f3f3; border-color: #e0e0e0; } .report-card.total-classes .value { color: #7f8c8d; }
        .detailed-reports-links-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; list-style: none; padding: 0; margin-top: 25px; }
        .detailed-reports-links-grid li a { display: flex; align-items: center; justify-content: center; gap: 10px; background-color: #fcfdfe; color: #3498db; text-decoration: none; padding: 20px; border-radius: 12px; text-align: center; font-weight: 700; transition: all 0.4s ease-in-out; border: 1px solid #dcdfe4; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); font-size: 1.05rem; line-height: 1.3; }
        .detailed-reports-links-grid li a:hover { background: linear-gradient(to right, #3498db, #2980b9); color: #ffffff; transform: translateY(-5px); box-shadow: 0 8px 30px rgba(52, 152, 219, 0.4); }
        .detailed-reports-links-grid li a i { font-size: 1.3em; color: #3498db; transition: color 0.3s ease; }
        .detailed-reports-links-grid li a:hover i { color: #ffffff; }
        .flash-message { padding: 18px; margin-bottom: 30px; border-radius: 12px; font-weight: 700; text-align: center; font-size: 1.1rem; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .flash-message.success { background-color: #e8f5e9; color: #28a745; border: 1px solid #a8e6a8; }
        .flash-message.error { background-color: #ffebee; color: #e74c3c; border: 1px solid #ffb2b2; }
        .flash-message.info { background-color: #e3f2fd; color: #3498db; border: 1px solid #a8d9f5; }
        footer.bg-gradient-to-br { position: absolute; bottom: 0; width: 100%; left: 0; right: 0; }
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
            <li><a href="reports.php" class="active"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <li><a href="leaderboard.php"><i class="fas fa-chart-line"></i>جدول الترتيب</a></li>
            <li><a href="notifications.php"><i class="fas fa-chart-line"></i>الاشعارات</a></li>
            <li><a href="ai_assistant.php"><i class="fas fa-chart-line"></i>المساعد</a></li>
            <li><a href="print_student_cards.php"><i class="fas fa-chart-line"></i>طباعة أكواد الطلاب</a></li>
            <li><a href="add_warning.php"><i class="fas fa-chart-line"></i>إضافة ملاحظة/إنذار</a></li>
            <li><a href="add_communication.php"><i class="fas fa-chart-line"></i>إضافة سجل تواصل مع ولي الأمر</a></li>
            <li><a href="manage_recitations.php"><i class="fas fa-book-reader"></i> إدارة التسميعات</a></li>
            <li><a href="add_edit_recitation.php"><i class="fas fa-plus-square"></i> إضافة تسميعة جديدة</a></li>
            <li><a href="correct_recitation.php"><i class="fas fa-check-double"></i> تصحيح التسميعات</a></li>
            <li><a href="student_recitation_answers.php"><i class="fas fa-check-double"></i> عرض اجابات الطالب</a></li>
            <li><a href="add_homework.php"><i class="fas fa-check-double"></i> اضافة الواجبات</a></li>
            <li><a href="mark_homework.php"><i class="fas fa-check-double"></i> تصحيح الواجبات</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
                <li><a href="subscriptions.php"><i class="fas fa-handshake"></i> إدارة الاشتراكات</a></li> <?php endif; ?>
            <li><a href="logout_processing.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>التقارير والإحصائيات</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars($_SESSION['role_name']); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <?php if (!empty($_SESSION['message'])): ?>
            <div class="flash-message <?php echo $_SESSION['message_type']; ?>">
                <?php echo $_SESSION['message']; ?>
            </div>
            <?php
            unset($_SESSION['message']);
            unset($_SESSION['message_type']);
            ?>
        <?php endif; ?>

  <div class="report-section">
            <h3><i class="fas fa-dollar-sign"></i> الملخص المالي
                <?php if (isSecretary()): ?>
                    لليوم: (<?php echo htmlspecialchars(date('Y-m-d')); ?>)
                <?php else: ?>
                    للفترة: (<?php echo htmlspecialchars($start_date); ?> إلى <?php echo htmlspecialchars($end_date); ?>)
                <?php endif; ?>
            </h3>
            <?php if (!isSecretary()): // إخفاء فلاتر التاريخ عن السكرتير ?>
            <div class="report-filters">
                <form method="GET" action="">
                    <div class="filter-group">
                        <label for="start_date">تاريخ البدء:</label>
                        <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>">
                    </div>
                    <div class="filter-group">
                        <label for="end_date">تاريخ الانتهاء:</label>
                        <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>">
                    </div>
                    <div class="filter-group">
                        <button type="submit"><i class="fas fa-chart-pie"></i> عرض التقارير</button>
                    </div>
                </form>
            </div>
            <?php endif; // نهاية إخفاء فلاتر التاريخ ?>

            <?php if ($effective_teacher_id !== null || isAdmin()): ?>
            <div class="report-cards">
                <div class="report-card total-payments">
                    <h4>إجمالي المتحصلات</h4>
                    <div class="value"><?php echo number_format($total_payments, 2); ?> جنيه</div>
                </div>
                <div class="report-card total-expenses">
                    <h4>إجمالي المصروفات</h4>
                    <div class="value"><?php echo number_format($total_expenses, 2); ?> جنيه</div>
                </div>
                <div class="report-card net-profit">
                    <h4>صافي الربح</h4>
                    <div class="value"><?php echo number_format($net_profit, 2); ?> جنيه</div>
                </div>
            </div>
            <?php else: ?>
                <div class="flash-message info">
                    <?php if (isSecretary()): ?>
                        لا يمكن عرض الملخص المالي لأن حساب السكرتير الخاص بك غير مرتبط بمدرس. يرجى التواصل مع المدير.
                    <?php else: ?>
                        لا تتوفر بيانات لعرضها.
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
 <?php if (isAdmin()): ?>
        <div class="report-section">
            <h3><i class="fas fa-chart-bar"></i> إحصائيات عامة عن المركز</h3>
            <div class="report-cards">
                <div class="report-card total-students">
                    <h4>إجمالي الطلاب</h4>
                    <div class="value"><?php echo $total_students; ?></div>
                </div>
                 <div class="report-card active-students">
                    <h4>طلاب مطلوب منهم دفع</h4>
                    <div class="value"><?php echo $total_active_students; ?></div>
                </div>
                <div class="report-card total-teachers">
                    <h4>إجمالي المعلمين</h4>
                    <div class="value"><?php echo $total_teachers; ?></div>
                </div>
                <div class="report-card total-classes">
                    <h4>إجمالي الفصول</h4>
                    <div class="value"><?php echo $total_classes; ?></div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="report-section">
            <h3><i class="fas fa-link"></i> الوصول السريع للتقارير التفصيلية</h3>
            <ul class="detailed-reports-links-grid">
                <li><a href="print_unpaid_students.php"><i class="fas fa-hand-holding-usd"></i> تقرير سداد الطلاب (الغير مسددين)</a></li>
                <li><a href="class_performance_report.php"><i class="fas fa-chart-pie"></i> تقرير أداء الفصول</a></li>
                <li><a href="detailed_attendance_report.php"><i class="fas fa-user-check"></i> تقرير الحضور التفصيلي</a></li>
                <li><a href="student_performance_report.php"><i class="fas fa-id-card"></i> تقرير أداء الطالب الشامل</a></li>
                <li><a href="attendance_and_general_stats_report.php"><i class="fas fa-chart-area"></i> تقارير الحضور والإحصائيات العامة</a></li>
                <li><a href="parent_report.php"><i class="fas fa-users"></i> تقرير ولي الأمر الشامل</a></li>
                <li><a href="low_grades_report.php"><i class="fas fa-users"></i>  تقرير الطلاب ذوي الدرجات المنخفضة</a></li>
                <li><a href="competition.php"><i class="fas fa-users"></i>المسابقة</a></li>
                <li><a href="absent_students_report.php"><i class="fas fa-users"></i>تقرير الغائبين</a></li>
                <li><a href="comparative_report.php"><i class="fas fa-users"></i>تقرير مقارنة</a></li>
                <?php if (isSecretary() || isAdmin() || isTeacher()): ?>

                    <li><a href="print_student_list.php"><i class="fas fa-print"></i> طباعة كشف ببيانات الطلاب</a></li>
                    <li><a href="daily_financial_report.php"><i class="fas fa-file-invoice-dollar"></i> تقرير مالي يومي</a></li>
                    <li><a href="daily_comprehensive_report.php"><i class="fas fa-file-alt"></i> تقرير يومي شامل</a></li>
                <?php endif; ?>

                    <li><a href="recitation_grades_report.php"><i class="fas fa-scroll"></i> طباعة درجات التسميع</a></li>
            </ul>
        </div>
    </div>
</body>
</html>