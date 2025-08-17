<?php
// smart_secretary_app/index.php
session_start();

// IMPORTANT: For debugging, temporarily enable error reporting
// Remember to remove these lines in a production environment
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// تعيين المنطقة الزمنية لـ PHP لتكون نفس المنطقة الزمنية التي تم بها تسجيل البيانات أو منطقة زمنية متسقة
date_default_timezone_set('Africa/Cairo');

// تضمين ملفات الإعدادات والدوال المساعدة
require_once 'db_config.php';
require_once 'functions.php';

// التحقق مما إذا كان المستخدم مسجلاً للدخول، وإلا قم بتحويله إلى صفحة تسجيل الدخول
redirectIfNotLoggedIn();

$current_user_id = $_SESSION['user_id'];
$current_user_role = $_SESSION['role'];
$_SESSION['role_name'] = ''; // لتعريف اسم الدور بشكل أفضل في العرض

// ** الكود الخاص بالتحكم في تشغيل صوت الدخول **
$play_login_sound = false;
if (isset($_SESSION['play_login_sound']) && $_SESSION['play_login_sound'] === true) {
    $play_login_sound = true;
    unset($_SESSION['play_login_sound']); // قم بحذف المتغير بعد استخدامه لكي لا يتكرر الصوت عند تحديث الصفحة
}
// ** نهاية الكود الخاص بالتحكم في تشغيل صوت الدخول **

// تهيئة المتغيرات الإحصائية
$total_students = 0;
$total_male_students = 0;
$total_female_students = 0;
$total_teachers = 0;
$total_classes = 0;
$current_month_expenses = 0;
$current_month_payments = 0;
$current_month_profit = 0;
$general_absence_rate = 0;
$general_avg_academic_performance = 0;
$classes_performance_data = [];

// دالة مساعدة لبناء جزء WHERE بشكل آمن
function buildWhereClause($conditions_array) {
    if (empty($conditions_array)) {
        return '';
    }
    return ' WHERE ' . implode(" AND ", $conditions_array);
}

// دالة مساعدة جديدة لتنظيف المدخلات
function escapeAndValidate($conn, $data) {
    return mysqli_real_escape_string($conn, htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8'));
}

// NEW: Helper function to get teacher_profile_id from user_id
if (!function_exists('getTeacherProfileIdFromUserId')) {
    function getTeacherProfileIdFromUserId($conn, $user_id) {
        if ($user_id === null) return null;
        $stmt = $conn->prepare("SELECT associated_teacher_id FROM users WHERE id = ? AND role = 'teacher'");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $profile_id = $row['associated_teacher_id'];
                $stmt->close();
                return $profile_id;
            }
            $stmt->close();
        }
        return null;
    }
}

// تحديد معرف المدرس الذي ستُعرض بياناته بناءً على الدور الحالي
$target_teacher_user_id = null;
$target_teacher_profile_id = null;

if (isAdmin()) {
    $_SESSION['role_name'] = 'مدير';
} elseif (isTeacher()) {
    $_SESSION['role_name'] = 'مدرس';
    $target_teacher_user_id = $current_user_id;
    $target_teacher_profile_id = getTeacherProfileIdFromUserId($conn, $current_user_id);
} elseif (isSecretary()) {
    $_SESSION['role_name'] = 'سكرتير';
    $stmt_secretary_teacher = $conn->prepare("SELECT reports_to_user_id FROM users WHERE id = ?");
    if ($stmt_secretary_teacher === false) {
        error_log("SQL Prepare Error (secretary_teacher - index): " . $conn->error);
    } else {
        $stmt_secretary_teacher->bind_param("i", $current_user_id);
        $stmt_secretary_teacher->execute();
        $result_secretary_teacher = $stmt_secretary_teacher->get_result();
        if ($row = $result_secretary_teacher->fetch_assoc()) {
            $target_teacher_user_id = $row['reports_to_user_id'];
        }
        $stmt_secretary_teacher->close();

        if ($target_teacher_user_id !== null) {
            $target_teacher_profile_id = getTeacherProfileIdFromUserId($conn, $target_teacher_user_id);
        }

        if ($target_teacher_user_id === null || $target_teacher_profile_id === null) {
            $_SESSION['message'] = "حسابك كسكرتير غير مرتبط بأي مدرس أو بملف مدرس. يرجى التواصل مع المدير.";
            $_SESSION['message_type'] = "error";
            $target_teacher_user_id = null;
            $target_teacher_profile_id = null;
        }
    }
}

// ----------------------------------------------------
// بيانات الإحصائيات الأساسية حسب الدور
// ----------------------------------------------------

// --- جلب عدد الطلاب (للمدير والمدرس والسكرتير) ---
$student_conditions_array = [];
$student_params = [];
$student_types = "";

if ($target_teacher_profile_id !== null) {
    $student_conditions_array[] = "teacher_id = ?";
    $student_params[] = $target_teacher_profile_id;
    $student_types .= "i";
}

$student_filter_clause = buildWhereClause($student_conditions_array);
$sql_total_students = "SELECT COUNT(*) AS count FROM students " . $student_filter_clause;
$stmt_total = $conn->prepare($sql_total_students);
if ($target_teacher_profile_id !== null) $stmt_total->bind_param($student_types, ...$student_params);
$stmt_total->execute();
$total_students = $stmt_total->get_result()->fetch_assoc()['count'];
$stmt_total->close();

$sql_male_students_conditions = $student_conditions_array;
$sql_male_students_conditions[] = "gender = 'ذكر'";
$sql_male_students_clause = buildWhereClause($sql_male_students_conditions);
$sql_male_students = "SELECT COUNT(*) AS count FROM students " . $sql_male_students_clause;
$stmt_male = $conn->prepare($sql_male_students);
if ($target_teacher_profile_id !== null) $stmt_male->bind_param($student_types, ...$student_params);
$stmt_male->execute();
$total_male_students = $stmt_male->get_result()->fetch_assoc()['count'];
$stmt_male->close();

$sql_female_students_conditions = $student_conditions_array;
$sql_female_students_conditions[] = "gender = 'أنثى'";
$sql_female_students_clause = buildWhereClause($sql_female_students_conditions);
$sql_female_students = "SELECT COUNT(*) AS count FROM students " . $sql_female_students_clause;
$stmt_female = $conn->prepare($sql_female_students);
if ($target_teacher_profile_id !== null) $stmt_female->bind_param($student_types, ...$student_params);
$stmt_female->execute();
$total_female_students = $stmt_female->get_result()->fetch_assoc()['count'];
$stmt_female->close();


// --- بيانات خاصة بالمدير (فقط المدير يرى إجمالي المعلمين) ---
if (isAdmin()) {
    $result = $conn->query("SELECT COUNT(*) AS count FROM teachers");
    if ($result) $total_teachers = $result->fetch_assoc()['count'];
}


// --- إجمالي الفصول (تم تصحيح الشرط لاستخدام `teacher_id` بدلاً من `user_id`) ---
$class_filter_conditions = [];
$class_filter_params = [];
$class_filter_types = "";

if ($target_teacher_profile_id !== null) {
    $class_filter_conditions[] = "teacher_id = ?";
    $class_filter_params[] = $target_teacher_profile_id;
    $class_filter_types .= "i";
}

$class_filter_clause = buildWhereClause($class_filter_conditions);
$sql_total_classes = "SELECT COUNT(class_code) AS count FROM classes " . $class_filter_clause;
$stmt_total_classes = $conn->prepare($sql_total_classes);
if ($target_teacher_profile_id !== null) $stmt_total_classes->bind_param($class_filter_types, ...$class_filter_params);
$stmt_total_classes->execute();
$total_classes = $stmt_total_classes->get_result()->fetch_assoc()['count'];
$stmt_total_classes->close();


// --- المصروفات والمتحصلات للشهر الحالي (لكل الأدوار) ---
$current_date_filter_format = '%Y-%m';
$current_date_filter_value = date('Y-m');

// المصروفات
$expense_current_conditions = [];
$expense_current_params = [];
$expense_current_types = "";

if (isAdmin()) {
    // المدير يرى كل المصروفات
} elseif (isTeacher()) {
    $users_to_check_for_expenses = [$current_user_id];
    $stmt_secretaries = $conn->prepare("SELECT id FROM users WHERE role = 'secretary' AND reports_to_user_id = ?");
    if ($stmt_secretaries === false) {
        error_log("SQL Prepare Error (fetch secretaries for teacher expenses): " . $conn->error);
    } else {
        $stmt_secretaries->bind_param("i", $current_user_id);
        $stmt_secretaries->execute();
        $result_secretaries = $stmt_secretaries->get_result();
        while ($row = $result_secretaries->fetch_assoc()) {
            $users_to_check_for_expenses[] = $row['id'];
        }
        $stmt_secretaries->close();
    }
    $in_placeholders_expenses = implode(',', array_fill(0, count($users_to_check_for_expenses), '?'));
    $expense_current_conditions[] = "recorded_by_user_id IN (" . $in_placeholders_expenses . ")";
    $expense_current_params = array_merge($expense_current_params, $users_to_check_for_expenses);
    $expense_current_types .= str_repeat('i', count($users_to_check_for_expenses));
} elseif (isSecretary()) {
    $expense_current_conditions[] = "recorded_by_user_id = ?";
    $expense_current_params[] = $current_user_id;
    $expense_current_types .= "i";
}

$expense_current_conditions[] = "DATE_FORMAT(expense_date, ?) = ?";
$expense_current_params[] = $current_date_filter_format;
$expense_current_params[] = $current_date_filter_value;
$expense_current_types .= "ss";

$sql_expenses = "SELECT COALESCE(SUM(amount), 0) AS total_expenses FROM expenses " . buildWhereClause($expense_current_conditions);
$stmt_expenses = $conn->prepare($sql_expenses);
if ($stmt_expenses) {
    $bind_args_expenses = [$expense_current_types];
    foreach ($expense_current_params as $key => $value) {
        $bind_args_expenses[] = &$expense_current_params[$key];
    }
    call_user_func_array([$stmt_expenses, 'bind_param'], $bind_args_expenses);
    $stmt_expenses->execute();
    $current_month_expenses = $stmt_expenses->get_result()->fetch_assoc()['total_expenses'];
    $stmt_expenses->close();
} else {
    error_log("SQL Prepare Error (expenses query): " . $conn->error);
}

// المتحصلات
$payment_current_conditions = [];
$payment_current_params = [];
$payment_current_types = "";
$payment_join_clause = "";

if (isAdmin()) {
    // المدير يرى كل المتحصلات
} elseif (isTeacher()) {
    $payment_join_clause = "JOIN students s ON payments.student_id = s.id ";
    if ($target_teacher_profile_id !== null) {
        $payment_current_conditions[] = "s.teacher_id = ?";
        $payment_current_params[] = $target_teacher_profile_id;
        $payment_current_types .= "i";
    } else {
        $payment_current_conditions[] = "FALSE";
    }
} elseif (isSecretary()) {
    $payment_current_conditions[] = "recorded_by_user_id = ?";
    $payment_current_params[] = $current_user_id;
    $payment_current_types .= "i";
}

$payment_current_conditions[] = "DATE_FORMAT(payment_date, ?) = ?";
$payment_current_params[] = $current_date_filter_format;
$payment_current_params[] = $current_date_filter_value;
$payment_current_types .= "ss";

$sql_payments = "SELECT COALESCE(SUM(amount), 0) AS total_payments FROM payments " . $payment_join_clause . buildWhereClause($payment_current_conditions);
$stmt_payments = $conn->prepare($sql_payments);
if ($stmt_payments) {
    $bind_args_payments = [$payment_current_types];
    foreach ($payment_current_params as $key => $value) {
        $bind_args_payments[] = &$payment_current_params[$key];
    }
    call_user_func_array([$stmt_payments, 'bind_param'], $bind_args_payments);
    $stmt_payments->execute();
    $current_month_payments = $stmt_payments->get_result()->fetch_assoc()['total_payments'];
    $stmt_payments->close();
} else {
    error_log("SQL Prepare Error (payments query): " . $conn->error);
}

$current_month_profit = $current_month_payments - $current_month_expenses;


// --- KPI: معدل الغياب العام (للمدير والمدرس والسكرتير) ---
$attendance_conditions_kpi = [];
$attendance_params_kpi = [];
$attendance_types_kpi = "";
$attendance_join_needed_kpi = false;

if ($target_teacher_profile_id !== null) {
    $attendance_join_needed_kpi = true;
    $attendance_conditions_kpi[] = "s.teacher_id = ?";
    $attendance_params_kpi[] = $target_teacher_profile_id;
    $attendance_types_kpi .= "i";
}
$attendance_conditions_kpi[] = "a.status IN ('present', 'absent', 'late')";

$attendance_base_sql = "SELECT COUNT(*) AS total_records FROM attendance a " .
                            ($attendance_join_needed_kpi ? "JOIN students s ON a.student_id = s.id " : "") .
                            buildWhereClause($attendance_conditions_kpi);

$stmt_total_attendance = $conn->prepare($attendance_base_sql);
if ($stmt_total_attendance) {
    if (!empty($attendance_params_kpi)) {
        $bind_args_attendance_kpi = [$attendance_types_kpi];
        foreach ($attendance_params_kpi as $key => $value) {
            $bind_args_attendance_kpi[] = &$attendance_params_kpi[$key];
        }
        call_user_func_array([$stmt_total_attendance, 'bind_param'], $bind_args_attendance_kpi);
    }
    $stmt_total_attendance->execute();
    $total_attendance_records = $stmt_total_attendance->get_result()->fetch_assoc()['total_records'];
    $stmt_total_attendance->close();
} else {
    error_log("SQL Prepare Error (total_attendance_records query): " . $conn->error);
}

$absences_conditions_kpi = [];
$absences_params_kpi = [];
$absences_types_kpi = "";
if ($target_teacher_profile_id !== null) {
    $absences_conditions_kpi[] = "s.teacher_id = ?";
    $absences_params_kpi[] = $target_teacher_profile_id;
    $absences_types_kpi .= "i";
}
$absences_conditions_kpi[] = "a.status = 'absent'";

$absences_sql = "SELECT COUNT(*) AS total_absences FROM attendance a " .
                   ($attendance_join_needed_kpi ? "JOIN students s ON a.student_id = s.id " : "") .
                   buildWhereClause($absences_conditions_kpi);

$stmt_total_absences = $conn->prepare($absences_sql);
if ($stmt_total_absences) {
    if (!empty($absences_params_kpi)) {
        $bind_args_absences_kpi = [$absences_types_kpi];
        foreach ($absences_params_kpi as $key => $value) {
            $bind_args_absences_kpi[] = &$absences_params_kpi[$key];
        }
        call_user_func_array([$stmt_total_absences, 'bind_param'], $bind_args_absences_kpi);
    }
    $stmt_total_absences->execute();
    $total_absences = $stmt_total_absences->get_result()->fetch_assoc()['total_absences'];
    $stmt_total_absences->close();
} else {
    error_log("SQL Prepare Error (total_absences query): " . $conn->error);
}

if ($total_attendance_records > 0) {
    $general_absence_rate = ($total_absences / $total_attendance_records) * 100;
}


// --- KPI: متوسط الأداء الأكاديمي العام (للمدير والمدرس والسكرتير) ---
$grades_conditions_kpi = [];
$grades_params_kpi = [];
$grades_types_kpi = "";
$grades_join_needed_kpi = false;

if ($target_teacher_profile_id !== null) {
    $grades_join_needed_kpi = true;
    $grades_conditions_kpi[] = "s.teacher_id = ?";
    $grades_params_kpi[] = $target_teacher_profile_id;
    $grades_types_kpi .= "i";
}
$grades_conditions_kpi[] = "g.max_grade > 0";

$grades_sql = "SELECT SUM(g.grade) AS sum_grade, SUM(g.max_grade) AS sum_max_grade FROM grades g " .
              ($grades_join_needed_kpi ? "JOIN students s ON g.student_id = s.id " : "") .
              buildWhereClause($grades_conditions_kpi);

$stmt_grades_sum = $conn->prepare($grades_sql);
if ($stmt_grades_sum) {
    if (!empty($grades_params_kpi)) {
        $bind_args_grades_kpi = [$grades_types_kpi];
        foreach ($grades_params_kpi as $key => $value) {
            $bind_args_grades_kpi[] = &$grades_params_kpi[$key];
        }
        call_user_func_array([$stmt_grades_sum, 'bind_param'], $bind_args_grades_kpi);
    }
    $stmt_grades_sum->execute();
    $grades_sums = $stmt_grades_sum->get_result()->fetch_assoc();
    $total_all_grades_sum_grade = $grades_sums['sum_grade'] ?? 0;
    $total_all_grades_sum_max_grade = $grades_sums['sum_max_grade'] ?? 0;
    $stmt_grades_sum->close();
} else {
    error_log("SQL Prepare Error (grades_sum query): " . $conn->error);
}

if ($total_all_grades_sum_max_grade > 0) {
    $general_avg_academic_performance = ($total_all_grades_sum_grade / $total_all_grades_sum_max_grade) * 100;
}


// --- جلب بيانات أداء الفصول لإنشاء الرسوم البيانية (لكل الأدوار) ---
$classes_for_charts_conditions = [];
$classes_for_charts_params = [];
$classes_for_charts_types = "";

if ($target_teacher_profile_id !== null) {
    $classes_for_charts_conditions[] = "teacher_id = ?";
    $classes_for_charts_params[] = $target_teacher_profile_id;
    $classes_for_charts_types .= "i";
}
$classes_for_charts_clause = buildWhereClause($classes_for_charts_conditions);
$sql_classes_for_charts = "SELECT id, class_name, class_code FROM classes " . $classes_for_charts_clause;

$stmt_classes_charts = $conn->prepare($sql_classes_for_charts);
if ($stmt_classes_charts) {
    if (!empty($classes_for_charts_params)) {
        $bind_args_classes_charts = [$classes_for_charts_types];
        foreach ($classes_for_charts_params as $key => $value) {
            $bind_args_classes_charts[] = &$classes_for_charts_params[$key];
        }
        call_user_func_array([$stmt_classes_charts, 'bind_param'], $bind_args_classes_charts);
    }
    $stmt_classes_charts->execute();
    $classes_for_charts_query = $stmt_classes_charts->get_result();

    if ($classes_for_charts_query) {
        while ($class = $classes_for_charts_query->fetch_assoc()) {
            $class_id = $class['id'];
            $class_name = $class['class_name'];

            // عدد الطلاب الكلي، الذكور، والإناث في الفصل
            $male_students_in_class = 0;
            $female_students_in_class = 0;
            $stmt_gender_count = $conn->prepare("SELECT gender, COUNT(*) AS count FROM students WHERE class_id = ? GROUP BY gender");
            if ($stmt_gender_count) {
                $stmt_gender_count->bind_param("i", $class_id);
                $stmt_gender_count->execute();
                $result_gender_count = $stmt_gender_count->get_result();
                while($row_gender = $result_gender_count->fetch_assoc()){
                    if($row_gender['gender'] == 'ذكر') $male_students_in_class = $row_gender['count'];
                    if($row_gender['gender'] == 'أنثى') $female_students_in_class = $row_gender['count'];
                }
                $total_students_in_class = $male_students_in_class + $female_students_in_class;
                $stmt_gender_count->close();
            } else {
                error_log("SQL Prepare Error (gender count): " . $conn->error);
            }

            // متوسط درجات الطلاب في الفصل
            $avg_grade_in_class = 0;
            $stmt_avg_grade = $conn->prepare("SELECT AVG(g.grade / g.max_grade * 100) AS avg_grade_percentage FROM grades g JOIN students s ON g.student_id = s.id WHERE s.class_id = ? AND g.max_grade > 0");
            if ($stmt_avg_grade) {
                $stmt_avg_grade->bind_param("i", $class_id);
                $stmt_avg_grade->execute();
                $result_avg_grade = $stmt_avg_grade->get_result();
                if ($result_avg_grade && $row_avg_grade = $result_avg_grade->fetch_assoc()) {
                    $avg_grade_in_class = $row_avg_grade['avg_grade_percentage'] ?? 0;
                }
                $stmt_avg_grade->close();
            } else {
                error_log("SQL Prepare Error (avg_grade): " . $conn->error);
            }

            // حالة سداد الرسوم للطلاب في هذا الفصل
            $paid_students_in_class = 0;
            $unpaid_students_in_class = 0;
            $stmt_payment_status = $conn->prepare("SELECT SUM(CASE WHEN is_fees_paid = TRUE THEN 1 ELSE 0 END) AS paid, SUM(CASE WHEN is_fees_paid = FALSE THEN 1 ELSE 0 END) AS unpaid FROM students WHERE class_id = ?");
            if ($stmt_payment_status) {
                $stmt_payment_status->bind_param("i", $class_id);
                $stmt_payment_status->execute();
                $result_payment_status = $stmt_payment_status->get_result();
                if ($result_payment_status && $row_payment_status = $result_payment_status->fetch_assoc()) {
                    $paid_students_in_class = $row_payment_status['paid'];
                    $unpaid_students_in_class = $row_payment_status['unpaid'];
                }
                $stmt_payment_status->close();
            } else {
                error_log("SQL Prepare Error (payment_status): " . $conn->error);
            }

            $classes_performance_data[] = [
                'id' => $class_id,
                'name' => htmlspecialchars($class_name),
                'code' => htmlspecialchars($class['class_code']),
                'total_students' => $total_students_in_class,
                'male_students' => $male_students_in_class,
                'female_students' => $female_students_in_class,
                'avg_grade' => number_format($avg_grade_in_class, 2),
                'paid_students' => $paid_students_in_class,
                'unpaid_students' => $unpaid_students_in_class,
            ];
        }
    } else {
        error_log("SQL Prepare Error (classes_for_charts): " . $conn->error);
    }
    $stmt_classes_charts->close();
}


// Close the connection at the very end of the script
if ($conn && $conn->ping()) {
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة التحكم - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6;
            margin: 0;
            display: flex;
            direction: rtl;
            text-align: right;
            color: #2c3e50;
            min-height: 100vh;
            flex-direction: column;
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
            margin-right: 250px;
            padding: 50px;
            flex-grow: 1;
            width: calc(100% - 350px);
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

        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 30px;
            margin-bottom: 40px;
        }
        .card {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            text-align: center;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            border: 1px solid #dcdfe4;
            position: relative;
            overflow: hidden;
        }
        .card:hover {
            transform: translateY(-8px);
            box-shadow: 0 15px 45px rgba(0, 0, 0, 0.18);
        }
        .card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 0;
            height: 0;
            border-top: 30px solid #4CAF50;
            border-left: 30px solid transparent;
            z-index: 2;
        }
        .card h3 {
            margin-top: 0;
            margin-bottom: 12px;
            color: #2c3e50;
            font-size: 22px;
            font-weight: 700;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .card h3 i {
            font-size: 1.0em;
            color: #fbc02d;
        }
        .card .value {
            font-size: 42px;
            font-weight: 900;
            color: #4CAF50;
            line-height: 1.2;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.1);
        }
        .card.expenses .value { color: #e74c3c; }
        .card.payments .value { color: #28a745; }
        .card.profit .value { color: #3498db; }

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

        .footer {
            text-align: center;
            padding: 20px;
            color: #6c757d;
            font-size: 14px;
            border-top: 1px solid #e9ecef;
            margin-top: auto;
        }
        .chart-container-card {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            margin-bottom: 30px;
            border: 1px solid #dcdfe4;
            transition: all 0.3s ease;
            height: 400px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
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
        .chart-canvas-wrapper {
            position: relative;
            flex-grow: 1;
            width: 100%;
        }
        .chart-canvas-wrapper canvas {
            max-height: 100%;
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
            <li><a href="secretary_dashboard_v2.php"><i class="fas fa-chalkboard-teacher"></i>شاشة السكرتير السهلة</a></li>
            <li><a href="classes.php"><i class="fas fa-users-class"></i> المجموعات</a></li>
            <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
            <li><a href="attendance.php"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
            <li><a href="payments.php"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <li><a href="leaderboard.php"><i class="fas fa-chart-bar"></i> جدول الترتيب</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> الاشعارات</a></li>
            <li><a href="ai_assistant.php"><i class="fas fa-robot"></i> المساعد</a></li>
            <li><a href="print_student_cards.php"><i class="fas fa-print"></i> طباعة أكواد الطلاب</a></li>
            <li><a href="add_warning.php"><i class="fas fa-exclamation-triangle"></i> إضافة ملاحظة/إنذار</a></li>
            <li><a href="add_communication.php"><i class="fas fa-comments"></i> إضافة سجل تواصل مع ولي الأمر</a></li>
            <li><a href="manage_recitations.php"><i class="fas fa-book-reader"></i> إدارة التسميعات</a></li>
            <li><a href="add_edit_recitation.php"><i class="fas fa-plus-square"></i> إضافة تسميعة جديدة</a></li>
            <li><a href="correct_recitation.php"><i class="fas fa-check-double"></i> تصحيح التسميعات</a></li>
            <li><a href="student_recitation_answers.php"><i class="fas fa-file-alt"></i> عرض اجابات الطالب</a></li>
            <li><a href="add_homework.php"><i class="fas fa-pencil-alt"></i> اضافة الواجبات</a></li>
            <li><a href="mark_homework_alternative.php"><i class="fas fa-marker"></i> تصحيح الواجبات</a></li>
            <li><a href="alert_settings.php"><i class="fas fa-cogs"></i> ادارة التنبيهات</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
                <li><a href="subscriptions.php"><i class="fas fa-handshake"></i> إدارة الاشتراكات</a></li> <?php endif; ?>
            <li><a href="logout_processing.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>
    <div class="main-content">
        <div class="header">
            <h1>مرحباً بك في لوحة التحكم!</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars($_SESSION['role_name']); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <?php if (!empty($_SESSION['message'])): ?>
            <div class="flash-message <?php echo htmlspecialchars($_SESSION['message_type']); ?>">
                <?php echo htmlspecialchars($_SESSION['message']); ?>
            </div>
            <?php
            unset($_SESSION['message']);
            unset($_SESSION['message_type']);
            ?>
        <?php endif; ?>

        <div class="dashboard-cards">
            <?php if (!isSecretary()): ?>
            <div class="card">
                <h3><i class="fas fa-user-graduate"></i> إجمالي الطلاب</h3>
                <div class="value"><?php echo htmlspecialchars($total_students); ?></div>
            </div>
            <div class="card">
                <h3><i class="fas fa-male"></i> طلاب ذكور</h3>
                <div class="value"><?php echo htmlspecialchars($total_male_students); ?></div>
            </div>
            <div class="card">
                <h3><i class="fas fa-female"></i> طالبات إناث</h3>
                <div class="value"><?php echo htmlspecialchars($total_female_students); ?></div>
            </div>
            <?php endif; ?>

            <?php if (isAdmin()): ?>
            <div class="card">
                <h3><i class="fas fa-chalkboard-teacher"></i> إجمالي المعلمين</h3>
                <div class="value"><?php echo htmlspecialchars($total_teachers); ?></div>
            </div>
            <?php endif; ?>

            <?php if (!isSecretary()): ?>
            <div class="card">
                <h3><i class="fas fa-users-class"></i> إجمالي الفصول</h3>
                <div class="value"><?php echo htmlspecialchars($total_classes); ?></div>
            </div>
            <?php endif; ?>
            <?php if (!isSecretary()): ?>
            <div class="card expenses">
                <h3><i class="fas fa-file-invoice-dollar"></i> مصروفات هذا الشهر</h3>
                <div class="value"><?php echo number_format(htmlspecialchars($current_month_expenses), 2); ?> جنيه</div>
            </div>
            <div class="card payments">
                <h3><i class="fas fa-money-check-alt"></i> متحصلات هذا الشهر</h3>
                <div class="value"><?php echo number_format(htmlspecialchars($current_month_payments), 2); ?> جنيه</div>
            </div>
            <div class="card profit">
                <h3><i class="fas fa-hand-holding-usd"></i> صافي الربح هذا الشهر</h3>
                <div class="value"><?php echo number_format(htmlspecialchars($current_month_profit), 2); ?> جنيه</div>
            </div>
            <?php endif; ?>
            <?php if (!isSecretary()): ?>
            <div class="card">
                <h3><i class="fas fa-percentage"></i> معدل الغياب العام</h3>
                <div class="value"><?php echo number_format(htmlspecialchars($general_absence_rate), 2); ?>%</div>
            </div>
            <div class="card">
                <h3><i class="fas fa-graduation-cap"></i> متوسط الأداء الأكاديمي العام</h3>
                <div class="value"><?php echo number_format(htmlspecialchars($general_avg_academic_performance), 2); ?>%</div>
            </div>
            <?php endif; ?>
        </div>

        <?php if (!isSecretary()): ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            <?php foreach ($classes_performance_data as $class_data): ?>
            <div class="chart-container-card">
                <h3><i class="fas fa-chart-bar"></i> أداء الفصل: <?php echo htmlspecialchars($class_data['name']); ?> (<?php echo htmlspecialchars($class_data['code']); ?>)</h3>
                <div class="chart-canvas-wrapper">
                    <canvas id="classChart<?php echo htmlspecialchars($class_data['id']); ?>"></canvas>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php include 'footer.php'; ?>
    </div>

    <?php if ($play_login_sound): ?>
        <audio id="loginSound" src="assets/audio/login.mp3" preload="auto"></audio>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                var loginSound = document.getElementById('loginSound');
                loginSound.playbackRate = 0.9;
                var playPromise = loginSound.play();
                if (playPromise !== undefined) {
                    playPromise.then(_ => {
                    }).catch(error => {
                        console.log('Autoplay failed:', error);
                    });
                }
            });
        </script>
    <?php endif; ?>
    <?php if (!isSecretary()): ?>
    <script>
        $(document).ready(function() {
            const classesPerformance = <?php echo json_encode($classes_performance_data); ?>;
            classesPerformance.forEach(classData => {
                const ctx = document.getElementById('classChart' + classData.id).getContext('2d');
                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: ['إجمالي الطلاب', 'ذكور', 'إناث', 'متوسط الدرجة', 'طلاب مسددين', 'طلاب غير مسددين'],
                        datasets: [{
                            label: 'العدد / النسبة',
                            data: [
                                classData.total_students,
                                classData.male_students,
                                classData.female_students,
                                parseFloat(classData.avg_grade),
                                classData.paid_students,
                                classData.unpaid_students
                            ],
                            backgroundColor: [
                                'rgba(54, 162, 235, 0.6)',
                                'rgba(75, 192, 192, 0.6)',
                                'rgba(255, 99, 132, 0.6)',
                                'rgba(153, 102, 255, 0.6)',
                                'rgba(40, 167, 69, 0.6)',
                                'rgba(220, 53, 69, 0.6)'
                            ],
                            borderColor: [
                                'rgba(54, 162, 235, 1)',
                                'rgba(75, 192, 192, 1)',
                                'rgba(255, 99, 132, 1)',
                                'rgba(153, 102, 255, 1)',
                                'rgba(40, 167, 69, 1)',
                                'rgba(220, 53, 69, 1)'
                            ],
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                title: {
                                    display: true,
                                    text: 'العدد / النسبة (%)'
                                }
                            }
                        },
                        plugins: {
                            legend: {
                                display: false
                            },
                            title: {
                                display: true,
                                text: 'ملخص أداء الفصل'
                            }
                        }
                    }
                });
            });
        });
    </script>
    <?php endif; ?>
</body>
</html>