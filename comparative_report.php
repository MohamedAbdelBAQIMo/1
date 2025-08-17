<?php
// comparative_report.php
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);

if (!isset($user_features['advanced_academic_reports']) || $user_features['advanced_academic_reports'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى التقارير المقارنة. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

$message = '';
$message_type = '';
$error_message = '';
$comparison_type = isset($_POST['comparison_type']) ? sanitizeInput($_POST['comparison_type']) : (isset($_GET['type']) ? sanitizeInput($_GET['type']) : 'classes');

// --- تحديد المعلم المستهدف لعمليات الفلترة من جدول `teachers` ---
$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$user_id = $_SESSION['user_id'];
$target_teacher_profile_id = null;
if (!$is_admin) {
    $effective_user_id = $is_teacher ? $user_id : (isSecretary() ? getReportsToUserId($conn, $user_id) : null);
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
// ---------------------------------------------


$allowed_class_ids = [];
$class_query_base = "SELECT c.id, c.class_name, c.class_code, t.name AS teacher_profile_name FROM classes c LEFT JOIN teachers t ON c.teacher_id = t.id";
$class_params = [];
$class_types = '';
if (!$is_admin && $target_teacher_profile_id !== null) {
    $class_query_base .= " WHERE c.teacher_id = ?";
    $class_params[] = $target_teacher_profile_id;
    $class_types .= 'i';
}
$class_query_base .= " ORDER BY c.class_name ASC";

$classes_stmt = $conn->prepare($class_query_base);
if ($classes_stmt) {
    if (!empty($class_params)) {
        $bind_args_classes = [$class_types];
        foreach ($class_params as $key => &$value) {
            $bind_args_classes[] = &$class_params[$key];
        }
        call_user_func_array([$classes_stmt, 'bind_param'], $bind_args_classes);
    }
    $classes_stmt->execute();
    $classes_result = $classes_stmt->get_result();
    $classes = [];
    while ($row = $classes_result->fetch_assoc()) {
        $classes[] = $row;
        $allowed_class_ids[] = $row['id'];
    }
    $classes_stmt->close();
} else {
    $error_message = "خطأ في تحضير استعلام الفصول.";
}

$students = [];
$students_query_base = "SELECT s.id, s.name, s.student_code, s.class_id, t.name AS teacher_name FROM students s LEFT JOIN teachers t ON s.teacher_id = t.id";
$students_params = [];
$students_types = '';
if (!$is_admin && $target_teacher_profile_id !== null) {
    $students_query_base .= " WHERE s.teacher_id = ?";
    $students_params[] = $target_teacher_profile_id;
    $students_types .= 'i';
} elseif (!$is_admin && $target_teacher_profile_id === null) {
     $students_query_base .= " WHERE 1 = 0";
}
$students_query_base .= " ORDER BY s.name ASC";

$students_stmt = $conn->prepare($students_query_base);
if ($students_stmt) {
    if (!empty($students_params)) {
        $bind_args_students = [$students_types];
        foreach ($students_params as $key => &$value) {
            $bind_args_students[] = &$students_params[$key];
        }
        call_user_func_array([$students_stmt, 'bind_param'], $bind_args_students);
    }
    $students_stmt->execute();
    $students_result = $students_stmt->get_result();
    while ($row = $students_result->fetch_assoc()) {
        $students[] = $row;
    }
    $students_stmt->close();
} else {
    $error_message = "خطأ في تحضير استعلام الطلاب.";
}


function getClassAnalysis($conn, $class_id, $is_admin, $allowed_class_ids) {
    if (!$is_admin && !in_array($class_id, $allowed_class_ids)) {
        return null;
    }
    $class_data_for_analysis = null;
    $stmt_class_info = $conn->prepare("SELECT c.id, c.class_name, c.class_code, t.name AS teacher_profile_name FROM classes c LEFT JOIN teachers t ON c.teacher_id = t.id WHERE c.id = ?");
    $stmt_class_info->bind_param("i", $class_id);
    $stmt_class_info->execute();
    $class_data_for_analysis = $stmt_class_info->get_result()->fetch_assoc();
    $stmt_class_info->close();
    if (!$class_data_for_analysis) return null;

    $analysis = [
        'type' => 'classes',
        'name' => $class_data_for_analysis['class_name'],
        'code' => $class_data_for_analysis['class_code'],
        'teacher_name' => $class_data_for_analysis['teacher_profile_name'] ?? 'غير محدد',
        'total_students' => 0,
        'total_grades_count' => 0,
        'avg_grade_percentage' => 0,
        'avg_attendance_percentage' => 0,
        'total_absences_count' => 0
    ];

    $stmt_students = $conn->prepare("SELECT COUNT(id) AS count FROM students WHERE class_id = ?");
    $stmt_students->bind_param("i", $class_id);
    $stmt_students->execute();
    $analysis['total_students'] = $stmt_students->get_result()->fetch_assoc()['count'];
    $stmt_students->close();

    $stmt_avg_grade = $conn->prepare("SELECT COALESCE(SUM(g.grade), 0) AS total_grade, COALESCE(SUM(g.max_grade), 0) AS total_max_grade FROM grades g JOIN students s ON g.student_id = s.id WHERE s.class_id = ?");
    $stmt_avg_grade->bind_param("i", $class_id);
    $stmt_avg_grade->execute();
    $res_avg_grade = $stmt_avg_grade->get_result()->fetch_assoc();
    $stmt_avg_grade->close();
    if ($res_avg_grade['total_max_grade'] > 0) {
        $analysis['avg_grade_percentage'] = ($res_avg_grade['total_grade'] / $res_avg_grade['total_max_grade']) * 100;
    }

    $stmt_attendance = $conn->prepare("SELECT COUNT(a.id) AS total_attendance_records, COUNT(CASE WHEN a.status = 'present' THEN a.id ELSE NULL END) AS total_present, COUNT(CASE WHEN a.status = 'absent' THEN a.id ELSE NULL END) AS total_absent_records FROM attendance a JOIN students s ON a.student_id = s.id WHERE s.class_id = ?");
    $stmt_attendance->bind_param("i", $class_id);
    $stmt_attendance->execute();
    $res_attendance = $stmt_attendance->get_result()->fetch_assoc();
    $stmt_attendance->close();
    if ($res_attendance['total_attendance_records'] > 0) {
        $analysis['avg_attendance_percentage'] = ($res_attendance['total_present'] / $res_attendance['total_attendance_records']) * 100;
    }
    $analysis['total_absences_count'] = $res_attendance['total_absent_records'];

    return $analysis;
}

function getStudentAnalysis($conn, $identifier, $is_id, $is_admin, $allowed_class_ids) {
    $student_data = null;
    $query = "SELECT s.id, s.name, s.student_code, s.class_id, t.name AS teacher_name FROM students s LEFT JOIN teachers t ON s.teacher_id = t.id WHERE ";
    if ($is_id) {
        $query .= "s.id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $identifier);
    } else {
        $query .= "s.student_code = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $identifier);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $student_data = $result->fetch_assoc();
    }
    $stmt->close();

    if (!$student_data) { return null; }

    if (!$is_admin && !in_array($student_data['class_id'], $allowed_class_ids)) {
        return null;
    }

    $student_id = $student_data['id'];
    $analysis = [
        'type' => 'students',
        'name' => $student_data['name'],
        'code' => $student_data['student_code'],
        'teacher_name' => $student_data['teacher_name'] ?? 'غير محدد',
        'total_students' => 0,
        'total_grades_count' => 0,
        'avg_grade_percentage' => 0,
        'avg_attendance_percentage' => 0,
        'total_absences_count' => 0,
    ];

    $stmt_grades_count = $conn->prepare("SELECT COUNT(id) AS count FROM grades WHERE student_id = ?");
    $stmt_grades_count->bind_param("i", $student_id);
    $stmt_grades_count->execute();
    $analysis['total_grades_count'] = $stmt_grades_count->get_result()->fetch_assoc()['count'];
    $stmt_grades_count->close();

    $stmt_avg_grade = $conn->prepare("SELECT COALESCE(SUM(grade), 0) AS total_grade, COALESCE(SUM(max_grade), 0) AS total_max_grade FROM grades WHERE student_id = ?");
    $stmt_avg_grade->bind_param("i", $student_id);
    $stmt_avg_grade->execute();
    $res_avg_grade = $stmt_avg_grade->get_result()->fetch_assoc();
    $stmt_avg_grade->close();
    if ($res_avg_grade['total_max_grade'] > 0) {
        $analysis['avg_grade_percentage'] = ($res_avg_grade['total_grade'] / $res_avg_grade['total_max_grade']) * 100;
    }

    $stmt_attendance = $conn->prepare("SELECT COUNT(id) AS total_attendance_records, COUNT(CASE WHEN status = 'present' THEN id ELSE NULL END) AS total_present, COUNT(CASE WHEN status = 'absent' THEN id ELSE NULL END) AS total_absent_records FROM attendance WHERE student_id = ?");
    $stmt_attendance->bind_param("i", $student_id);
    $stmt_attendance->execute();
    $res_attendance = $stmt_attendance->get_result()->fetch_assoc();
    $stmt_attendance->close();
    if ($res_attendance['total_attendance_records'] > 0) {
        $analysis['avg_attendance_percentage'] = ($res_attendance['total_present'] / $res_attendance['total_attendance_records']) * 100;
    }
    $analysis['total_absences_count'] = $res_attendance['total_absent_records'];

    return $analysis;
}


$comparison_results = [];
$winner_class1 = '';
$winner_class2 = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $comparison_type = sanitizeInput($_POST['comparison_type'] ?? 'classes');

    if ($comparison_type === 'classes') {
        $class1_id = sanitizeInput($_POST['class1_id'] ?? '');
        $class2_id = sanitizeInput($_POST['class2_id'] ?? '');

        if (empty($class1_id) || empty($class2_id) || $class1_id == $class2_id) {
            $error_message = "الرجاء اختيار فصلين مختلفين للمقارنة.";
        } else {
            if (!$is_admin && (!in_array($class1_id, $allowed_class_ids) || !in_array($class2_id, $allowed_class_ids))) {
                $error_message = "ليس لديك صلاحية لعرض أحد أو كلا الفصلين المحددين.";
            } else {
                $analysis1 = getClassAnalysis($conn, $class1_id, $is_admin, $allowed_class_ids, $target_teacher_profile_id);
                $analysis2 = getClassAnalysis($conn, $class2_id, $is_admin, $allowed_class_ids, $target_teacher_profile_id);
                if ($analysis1 === null || $analysis2 === null) {
                     $error_message = "لم يتم العثور على أحد الفصلين أو كلاهما أو ليس لديك صلاحية لعرضهم.";
                } else {
                    $comparison_results = [$analysis1, $analysis2];
                    logActivity($conn, 'compare_classes_report', 'Generated comparative report for classes: ' . $analysis1['name'] . ' vs ' . $analysis2['name']);
                }
            }
        }
    } elseif ($comparison_type === 'students') {
        $student1_identifier = sanitizeInput($_POST['student1_identifier'] ?? '');
        $student2_identifier = sanitizeInput($_POST['student2_identifier'] ?? '');
        $input_method = sanitizeInput($_POST['student_input_method'] ?? 'dropdown');

        $student1_analysis = null;
        $student2_analysis = null;

        if (empty($student1_identifier) || empty($student2_identifier) || $student1_identifier == $student2_identifier) {
            $error_message = "الرجاء اختيار طالبين مختلفين للمقارنة أو إدخال كودين مختلفين.";
        } else {
            if ($input_method === 'dropdown') {
                $student1_id = $student1_identifier;
                $student2_id = $student2_identifier;

                $student1_analysis = getStudentAnalysis($conn, $student1_id, true, $is_admin, $allowed_class_ids, $target_teacher_profile_id);
                $student2_analysis = getStudentAnalysis($conn, $student2_id, true, $is_admin, $allowed_class_ids, $target_teacher_profile_id);
            } elseif ($input_method === 'code') {
                $student1_code = $student1_identifier;
                $student2_code = $student2_identifier;

                $student1_analysis = getStudentAnalysis($conn, $student1_code, false, $is_admin, $allowed_class_ids, $target_teacher_profile_id);
                $student2_analysis = getStudentAnalysis($conn, $student2_code, false, $is_admin, $allowed_class_ids, $target_teacher_profile_id);
            }

            if ($student1_analysis === null || $student2_analysis === null) {
                $error_message = "لم يتم العثور على أحد الطالبين أو كلاهما. يرجى التحقق من الأكواد/الاختيارات، أو قد لا تملك صلاحية الوصول لهم.";
            } else {
                $comparison_results = [$student1_analysis, $student2_analysis];
                logActivity($conn, 'compare_students_report', 'Generated comparative report for students: ' . $student1_analysis['name'] . ' vs ' . $student2_analysis['name']);
            }
        }
    }

    if (!empty($comparison_results)) {
        $score1 = 0;
        $score2 = 0;
        if ($comparison_results[0]['type'] === 'classes') {
            if ($comparison_results[0]['total_students'] > $comparison_results[1]['total_students']) $score1++;
            elseif ($comparison_results[1]['total_students'] > $comparison_results[0]['total_students']) $score2++;
        } else {
            if ($comparison_results[0]['total_grades_count'] > $comparison_results[1]['total_grades_count']) $score1++;
            elseif ($comparison_results[1]['total_grades_count'] > $comparison_results[0]['total_grades_count']) $score2++;
        }

        if ($comparison_results[0]['avg_grade_percentage'] > $comparison_results[1]['avg_grade_percentage']) $score1++;
        elseif ($comparison_results[1]['avg_grade_percentage'] > $comparison_results[0]['avg_grade_percentage']) $score2++;

        if ($comparison_results[0]['avg_attendance_percentage'] > $comparison_results[1]['avg_attendance_percentage']) $score1++;
        elseif ($comparison_results[1]['avg_attendance_percentage'] > $comparison_results[0]['avg_attendance_percentage']) $score2++;

        if ($comparison_results[0]['total_absences_count'] < $comparison_results[1]['total_absences_count']) $score1++;
        elseif ($comparison_results[1]['total_absences_count'] < $comparison_results[0]['total_absences_count']) $score2++;

        if ($score1 > $score2) {
            $winner_class1 = 'winner-card';
        } elseif ($score2 > $score1) {
            $winner_class2 = 'winner-card';
        }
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
    <title>التقارير المقارنة - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* الأنماط الأساسية والمشتركة لكل الصفحات */
        body {
            font-family: 'Cairo', sans-serif;
            background: linear-gradient(-45deg, #1A1A1A, #121212, #1A1A1A, #1E2838); /* خلفية متدرجة متحركة */
            background-size: 400% 400%; /* حجم كبير للتدرج */
            animation: gradientBG 15s ease infinite; /* انيميشن الحركة */
            margin: 0;
            display: flex;
            direction: rtl;
            text-align: right;
            color: #E0E0E0; /* لون نص فاتح */
            min-height: 100vh;
            line-height: 1.6;
        }

        /* Keyframes للخلفية المتدرجة المتحركة */
        @keyframes gradientBG {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }

        .sidebar {
            width: 250px;
            background-color: #1D1F24; /* لون أغمق قليلاً من الخلفية */
            color: #ffffff;
            padding: 20px;
            box-shadow: 4px 0 20px rgba(0, 0, 0, 0.4); /* ظل أقوى وأكثر انتشاراً */
            height: 100vh;
            position: fixed;
            top: 0;
            right: 0;
            overflow-y: auto;
            border-left: 1px solid #333; /* خط فاصل خفيف */
            z-index: 1000;
        }
        .sidebar h2 {
            text-align: center;
            margin-bottom: 30px;
            color: #00FFC0; /* أخضر نيون */
            font-size: 26px;
            font-weight: 800;
            border-bottom: 2px solid #333;
            padding-bottom: 15px;
            text-shadow: 0 0 8px rgba(0,255,192,0.5); /* تأثير توهج */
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
            color: #A0A0A0; /* لون نص رمادي فاتح */
            text-decoration: none;
            padding: 14px 20px;
            border-radius: 5px; /* حواف أقل دائرية */
            transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease, box-shadow 0.3s ease;
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .sidebar ul li a i {
            color: #00FFC0; /* أيقونات خضراء نيون */
            font-size: 1.2em;
        }
        .sidebar ul li a:hover, .sidebar ul li a.active {
            background-color: #00BFFF; /* أزرق سماوي نابض بالحياة */
            color: #ffffff;
            transform: translateX(-8px); /* حركة جانبية أكثر وضوحاً */
            box-shadow: 0 0 15px rgba(0, 191, 255, 0.6); /* ظل متوهج */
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
            background-color: #282A2E; /* خلفية داكنة للعناصر الرئيسية */
            padding: 20px 30px;
            border-radius: 8px; /* حواف أقل دائرية */
            box-shadow: 0 5px 30px rgba(0, 0, 0, 0.3); /* ظل أقوى */
            margin-bottom: 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid #333;
        }
        .header h1 {
            margin: 0;
            color: #00BFFF; /* أزرق سماوي */
            font-size: 32px;
            font-weight: 800;
            text-shadow: 0 0 10px rgba(0,191,255,0.4);
        }
        .user-info {
            font-size: 18px;
            color: #A0A0A0;
            font-weight: 600;
        }
        .user-info span {
            font-weight: 800;
            color: #00FFC0; /* أخضر نيون */
        }
        .user-info a {
            margin-right: 20px;
            color: #FF4500; /* برتقالي محمر للخروج */
            text-decoration: none;
            font-weight: 700;
            transition: color 0.3s ease, transform 0.2s ease;
        }
        .user-info a:hover {
            color: #FF6347;
            transform: translateY(-2px);
        }
        /* أنماط النموذج العام (add_edit_*.php) أو التقارير المقارنة */
        .form-container, .report-display-container {
            background-color: #282A2E;
            padding: 35px;
            border-radius: 8px;
            box-shadow: 0 10px 50px rgba(0, 0, 0, 0.4); /* ظل أقوى وعميق */
            max-width: 900px;
            margin: 40px auto;
            border: 1px solid #333;
        }
        .form-container h2, .report-display-container h2 {
            text-align: center;
            color: #00BFFF; /* أزرق سماوي */
            margin-bottom: 35px;
            font-size: 36px;
            font-weight: 800;
            text-shadow: 0 0 10px rgba(0,191,255,0.4);
            letter-spacing: 0.5px;
        }
        .form-group {
            margin-bottom: 25px;
        }
        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            color: #E0E0E0; /* نص فاتح */
            font-size: 1.1rem;
        }
        .form-group select, .form-group input[type="text"] {
            width: 100%;
            padding: 16px 22px;
            border: 1px solid #555; /* حدود أغمق */
            border-radius: 5px;
            font-size: 18px;
            box-sizing: border-box;
            background-color: #333; /* خلفية داكنة */
            color: #E0E0E0; /* نص فاتح */
            transition: all 0.4s ease-in-out;
        }
        .form-group select:focus, .form-group input[type="text"]:focus {
            border-color: #00FFC0; /* توهج أخضر نيون عند التركيز */
            outline: none;
            box-shadow: 0 0 0 0.35rem rgba(0, 255, 192, 0.25);
        }
        .form-actions {
            display: flex;
            justify-content: center; /* توسيط الأزرار */
            gap: 20px;
            margin-top: 35px;
        }
        .btn-submit {
            padding: 16px 35px;
            background: linear-gradient(to right, #00BFFF, #0080FF); /* تدرج أزرق حيوي */
            color: #ffffff;
            border: none;
            border-radius: 5px;
            font-size: 19px;
            cursor: pointer;
            transition: all 0.4s ease-in-out;
            font-weight: 800;
            letter-spacing: 0.5px;
            box-shadow: 0 8px 30px rgba(0, 191, 255, 0.4); /* ظل متوهج */
        }
        .btn-submit:hover {
            background: linear-gradient(to right, #0080FF, #00BFFF);
            transform: translateY(-5px); /* حركة لأعلى أوضح */
            box-shadow: 0 12px 40px rgba(0, 191, 255, 0.6);
        }
        .btn-cancel {
            padding: 16px 35px;
            background: linear-gradient(to right, #444, #666); /* تدرج رمادي داكن */
            color: #ffffff;
            border: none;
            border-radius: 5px;
            font-size: 19px;
            cursor: pointer;
            transition: all 0.4s ease-in-out;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-decoration: none;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.2);
        }
        .btn-cancel:hover {
            background: linear-gradient(to right, #666, #444);
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.3);
        }
        .error-message, .flash-message.error, .flash-message.warning {
            color: #FF4500; /* لون خطأ برتقالي محمر */
            background-color: #3D2929; /* خلفية داكنة للخطأ */
            border: 1px solid #FF4500;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            margin-bottom: 25px;
            font-size: 1.05rem;
            font-weight: 600;
        }
        .flash-message.success {
            background-color: #293D29; /* خلفية داكنة للنجاح */
            color: #00FFC0;
            border: 1px solid #00FFC0;
        }
        .flash-message.info {
            background-color: #29293D;
            color: #00BFFF;
            border: 1px solid #00BFFF;
        }

        /* أنماط جدول المقارنة */
        .comparison-table-wrapper {
            display: flex;
            justify-content: space-around;
            gap: 20px;
            margin-top: 30px;
            flex-wrap: wrap;
            align-items: flex-start;
        }
        .comparison-card {
            background-color: #2D2F34; /* خلفية أغمق للبطاقات */
            border: 1px solid #444; /* حدود داكنة */
            border-radius: 5px; /* حواف حادة */
            box-shadow: 0 4px 20px rgba(0,0,0,0.3); /* ظل أقوى */
            padding: 25px;
            flex: 1;
            min-width: 350px;
            animation: fadeInUp 0.8s ease-out forwards;
            opacity: 0;
            transform: translateY(20px) scale(0.98);
            position: relative;
            overflow: hidden;
            transition: transform 0.3s ease-in-out, box-shadow 0.3s ease-in-out, border-color 0.3s ease-in-out;
        }
        .comparison-card:hover {
            transform: translateY(-10px) scale(1.02);
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.6), 0 0 30px #00BFFF;
            border-color: #00FFC0;
            z-index: 50;
        }
        .comparison-card.card1 {
            animation-delay: 0.1s;
        }
        .comparison-card.card2 {
            animation-delay: 0.3s;
        }
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .comparison-card h3 {
            text-align: center;
            color: #E0E0E0;
            margin-top: 0;
            margin-bottom: 20px;
            font-size: 24px;
            font-weight: 800;
            border-bottom: 2px solid #444;
            padding-bottom: 10px;
        }
        .comparison-card table {
            width: 100%;
            border-collapse: collapse;
        }
        .comparison-card th, .comparison-card td {
            text-align: right;
            padding: 12px 0;
            border-bottom: 1px dashed #444;
            font-size: 16px;
        }
        .comparison-card th {
            font-weight: 700;
            color: #A0A0A0;
            width: 50%;
        }
        .comparison-card td {
            color: #FFFFFF;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 5px;
        }
        .comparison-card td .value-and-star {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .comparison-card tr:last-child td, .comparison-card tr:last-child th {
            border-bottom: none;
        }
        .comparison-card.card1 { border-left: 5px solid #00BFFF; }
        .comparison-card.card2 { border-left: 5px solid #00FFC0; }

        .progress-bar-container {
            background-color: #444;
            border-radius: 5px;
            height: 8px;
            flex-grow: 1;
            overflow: hidden;
            position: relative;
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.5);
        }
        .progress-bar {
            height: 100%;
            width: 0%;
            border-radius: 5px;
            transition: width 1.5s ease-out;
            box-shadow: 0 0 5px rgba(0,191,255,0.7);
        }
        .progress-bar.blue { background-color: #00BFFF; }
        .progress-bar.red { background-color: #FF4500; }
        .advantage-star {
            color: #FFD700;
            font-size: 0.9em;
            margin-right: 5px;
            animation: pulse 1.5s infinite ease-in-out;
        }
        @keyframes pulse {
            0% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.2); opacity: 0.8; }
            100% { transform: scale(1); opacity: 1; }
        }
        .vs-text-container {
            display: flex;
            align-items: center;
            justify-content: center;
            flex-basis: 50px;
            font-size: 3.0rem;
            font-weight: 900;
            color: #FF4500;
            text-shadow: 0 0 20px rgba(255, 69, 0, 0.9);
            animation: bounceIn 1s ease-out forwards;
            opacity: 0;
            transform: rotate(-5deg);
        }
        @keyframes bounceIn {
            0% { opacity: 0; transform: scale(0.3) rotate(-90deg); }
            50% { opacity: 1; transform: scale(1.2) rotate(10deg); }
            70% { transform: scale(0.9) rotate(-5deg); }
            100% { transform: scale(1) rotate(0deg); }
        }
        .winner-card {
            box-shadow: 0 0 30px rgba(0, 255, 192, 0.7), 0 0 60px rgba(0, 191, 255, 0.5);
            animation: winner-glow 2s infinite alternate ease-in-out, fadeInUp 0.8s ease-out forwards;
            border: 2px solid #00FFC0;
        }
        @keyframes winner-glow {
            from { box-shadow: 0 0 20px rgba(0, 255, 192, 0.5), 0 0 40px rgba(0, 191, 255, 0.3); transform: scale(1); }
            50% { box-shadow: 0 0 40px rgba(0, 255, 192, 0.8), 0 0 80px rgba(0, 191, 255, 0.6); transform: scale(1.01); }
            to { box-shadow: 0 0 20px rgba(0, 255, 192, 0.5), 0 0 40px rgba(0, 191, 255, 0.3); transform: scale(1); }
        }
        .footer {
            text-align: center;
            padding: 20px;
            color: #6c757d;
            font-size: 14px;
            border-top: 1px solid #333;
            margin-top: auto;
        }
        .input-method-selector { display: flex; justify-content: center; gap: 25px; margin-bottom: 25px; padding: 15px; background-color: #333; border-radius: 8px; border: 1px solid #444; box-shadow: inset 0 2px 5px rgba(0,0,0,0.2); }
        .input-method-selector label { display: flex; align-items: center; cursor: pointer; color: #E0E0E0; font-size: 1rem; font-weight: 600; transition: color 0.3s ease; }
        .input-method-selector label:hover { color: #00BFFF; }
        .input-method-selector input[type="radio"] { -webkit-appearance: none; -moz-appearance: none; appearance: none; width: 20px; height: 20px; border: 2px solid #00BFFF; border-radius: 50%; margin-left: 10px; position: relative; cursor: pointer; outline: none; transition: all 0.3s ease; flex-shrink: 0; }
        .input-method-selector input[type="radio"]:checked { background-color: #00BFFF; border-color: #00BFFF; box-shadow: 0 0 0 4px rgba(0, 191, 255, 0.4); }
        .input-method-selector input[type="radio"]:checked::before { content: ''; position: absolute; top: 50%; left: 50%; width: 8px; height: 8px; background-color: white; border-radius: 50%; transform: translate(-50%, -50%); }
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
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="leaderboard.php"><i class="fas fa-trophy"></i> لوحة الشرف</a></li>
            <li><a href="transfer_student.php"><i class="fas fa-exchange-alt"></i> نقل الطلاب</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>
    <div class="main-content">
        <div class="header">
            <h1>التقارير المقارنة</h1>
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
            <h2>إنشاء تقرير مقارن</h2>
            <?php if (!empty($error_message)): ?>
                <div class="error-message"><?php echo $error_message; ?></div>
            <?php endif; ?>
            <form action="" method="post">
                <div class="form-group">
                    <label for="comparison_type">نوع المقارنة:</label>
                    <select id="comparison_type" name="comparison_type" class="p-2 border border-gray-300 rounded-md">
                        <option value="classes" <?php echo ($comparison_type === 'classes') ? 'selected' : ''; ?>>مقارنة بين الفصول</option>
                        <option value="students" <?php echo ($comparison_type === 'students') ? 'selected' : ''; ?>>مقارنة بين الطلاب</option>
                    </select>
                </div>

                <div id="class_comparison_options" style="display: <?php echo ($comparison_type === 'classes') ? 'block' : 'none'; ?>;">
                    <div class="form-group">
                        <label for="class1_id">اختر الفصل الأول:</label>
                        <select id="class1_id" name="class1_id">
                            <option value="">-- اختر فصلاً --</option>
                            <?php foreach ($classes as $class_item): ?>
                                <option value="<?php echo htmlspecialchars($class_item['id']); ?>">
                                    <?php echo htmlspecialchars($class_item['class_name'] . ' (' . $class_item['class_code'] . ') (المعلم: ' . ($class_item['teacher_profile_name'] ?? 'غير محدد') . ')'); ?>
                                </option>
                            <? endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="class2_id">اختر الفصل الثاني:</label>
                        <select id="class2_id" name="class2_id">
                            <option value="">-- اختر فصلاً --</option>
                            <?php foreach ($classes as $class_item): ?>
                                <option value="<?php echo htmlspecialchars($class_item['id']); ?>">
                                    <?php echo htmlspecialchars($class_item['class_name'] . ' (' . $class_item['class_code'] . ') (المعلم: ' . ($class_item['teacher_profile_name'] ?? 'غير محدد') . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div id="student_comparison_options" style="display: <?php echo ($comparison_type === 'students') ? 'block' : 'none'; ?>;">
                    <div class="form-group">
                        <label>طريقة إدخال الطلاب:</label>
                        <div class="input-method-selector">
                            <label for="input_method_dropdown">
                                <input type="radio" id="input_method_dropdown" name="student_input_method" value="dropdown" checked>
                                اختيار من قائمة
                            </label>
                            <label for="input_method_code">
                                <input type="radio" id="input_method_code" name="student_input_method" value="code">
                                إدخال الكود
                            </label>
                        </div>
                    </div>

                    <div id="student_dropdown_inputs">
                        <div class="form-group">
                            <label for="student1_id_dropdown">اختر الطالب الأول:</label>
                            <select id="student1_id_dropdown" name="student1_identifier">
                                <option value="">-- اختر طالب --</option>
                                <?php foreach ($students as $student_item): ?>
                                    <option value="<?php echo htmlspecialchars($student_item['id']); ?>">
                                        <?php echo htmlspecialchars($student_item['name'] . ' (' . $student_item['student_code'] . ') (المعلم: ' . ($student_item['teacher_name'] ?? 'غير محدد') . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="student2_id_dropdown">اختر الطالب الثاني:</label>
                            <select id="student2_id_dropdown" name="student2_identifier">
                                <option value="">-- اختر طالب --</option>
                                <?php foreach ($students as $student_item): ?>
                                    <option value="<?php echo htmlspecialchars($student_item['id']); ?>">
                                        <?php echo htmlspecialchars($student_item['name'] . ' (' . $student_item['student_code'] . ') (المعلم: ' . ($student_item['teacher_name'] ?? 'غير محدد') . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div id="student_code_inputs" style="display: none;">
                        <div class="form-group">
                            <label for="student1_code_input">كود الطالب الأول:</label>
                            <input type="text" id="student1_code_input" name="student1_identifier" placeholder="أدخل كود الطالب الأول">
                        </div>
                        <div class="form-group">
                            <label for="student2_code_input">كود الطالب الثاني:</label>
                            <input type="text" id="student2_code_input" name="student2_identifier" placeholder="أدخل كود الطالب الثاني">
                        </div>
                    </div>
                </div>

                <div class="form-actions" style="justify-content: center;">
                    <button type="submit" class="btn-submit"><i class="fas fa-chart-bar"></i> عرض المقارنة</button>
                </div>
            </form>
        </div>

        <?php if (!empty($comparison_results)): ?>
        <div class="report-display-container">
            <h2>نتائج المقارنة بين ال<?php echo ($comparison_results[0]['type'] === 'classes') ? 'فصول' : 'طلاب'; ?></h2>
            <div class="comparison-table-wrapper">
                <div class="comparison-card card1 <?php echo $winner_class1; ?>">
                    <h3>
                        <?php echo ($comparison_results[0]['type'] === 'classes') ? 'الفصل: ' : 'الطالب: '; ?>
                        <?php echo htmlspecialchars($comparison_results[0]['name'] . ' (' . $comparison_results[0]['code'] . ')'); ?>
                        <br>
                        <small style="font-size: 0.7em; color: #A0A0A0;">المعلم: <?php echo htmlspecialchars($comparison_results[0]['teacher_name']); ?></small> </h3>
                    <table>
                        <?php if ($comparison_results[0]['type'] === 'classes'): ?>
                            <tr>
                                <th>إجمالي الطلاب:</th>
                                <td>
                                    <div class="value-and-star">
                                        <?php echo $comparison_results[0]['total_students']; ?>
                                        <?php if ($comparison_results[0]['total_students'] > $comparison_results[1]['total_students']): ?>
                                            <i class="fas fa-star advantage-star"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="progress-bar-container">
                                        <div class="progress-bar blue" style="width: <?php echo (max($comparison_results[0]['total_students'], $comparison_results[1]['total_students']) > 0) ? (min(100, $comparison_results[0]['total_students'] / max($comparison_results[0]['total_students'], $comparison_results[1]['total_students']) * 100)) : 0; ?>%;"></div>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <tr>
                                <th>عدد الدرجات المسجلة:</th>
                                <td>
                                    <div class="value-and-star">
                                        <?php echo $comparison_results[0]['total_grades_count']; ?>
                                        <?php if ($comparison_results[0]['total_grades_count'] > $comparison_results[1]['total_grades_count']): ?>
                                            <i class="fas fa-star advantage-star"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="progress-bar-container">
                                        <div class="progress-bar blue" style="width: <?php echo (max($comparison_results[0]['total_grades_count'], $comparison_results[1]['total_grades_count']) > 0) ? (min(100, $comparison_results[0]['total_grades_count'] / max($comparison_results[0]['total_grades_count'], $comparison_results[1]['total_grades_count']) * 100)) : 0; ?>%;"></div>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>

                        <tr>
                            <th>متوسط الدرجة:</th>
                            <td>
                                <div class="value-and-star">
                                    <?php echo number_format($comparison_results[0]['avg_grade_percentage'], 2); ?>%
                                    <?php if ($comparison_results[0]['avg_grade_percentage'] > $comparison_results[1]['avg_grade_percentage']): ?>
                                        <i class="fas fa-star advantage-star"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="progress-bar-container">
                                    <div class="progress-bar blue" style="width: <?php echo number_format($comparison_results[0]['avg_grade_percentage'], 2); ?>%;"></div>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th>متوسط الحضور:</th>
                            <td>
                                <div class="value-and-star">
                                    <?php echo number_format($comparison_results[0]['avg_attendance_percentage'], 2); ?>%
                                    <?php if ($comparison_results[0]['avg_attendance_percentage'] > $comparison_results[1]['avg_attendance_percentage']): ?>
                                        <i class="fas fa-star advantage-star"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="progress-bar-container">
                                    <div class="progress-bar blue" style="width: <?php echo number_format($comparison_results[0]['avg_attendance_percentage'], 2); ?>%;"></div>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th>إجمالي الغياب:</th>
                            <td>
                                <div class="value-and-star">
                                    <?php echo $comparison_results[0]['total_absences_count']; ?>
                                    <?php if ($comparison_results[0]['total_absences_count'] < $comparison_results[1]['total_absences_count']): ?>
                                        <i class="fas fa-star advantage-star"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="progress-bar-container">
                                    <div class="progress-bar red" style="width: <?php
                                        $max_absences = max($comparison_results[0]['total_absences_count'], $comparison_results[1]['total_absences_count']);
                                        echo ($max_absences > 0) ? (min(100, $comparison_results[0]['total_absences_count'] / $max_absences * 100)) : 0;
                                    ?>%;"></div>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>

                <div class="vs-text-container">VS</div>

                <div class="comparison-card card2 <?php echo $winner_class2; ?>">
                    <h3>
                        <?php echo ($comparison_results[1]['type'] === 'classes') ? 'الفصل: ' : 'الطالب: '; ?>
                        <?php echo htmlspecialchars($comparison_results[1]['name'] . ' (' . $comparison_results[1]['code'] . ')'); ?>
                        <br>
                        <small style="font-size: 0.7em; color: #A0A0A0;">المعلم: <?php echo htmlspecialchars($comparison_results[1]['teacher_name']); ?></small> </h3>
                    <table>
                        <?php if ($comparison_results[1]['type'] === 'classes'): ?>
                            <tr>
                                <th>إجمالي الطلاب:</th>
                                <td>
                                    <div class="value-and-star">
                                        <?php echo $comparison_results[1]['total_students']; ?>
                                        <?php if ($comparison_results[1]['total_students'] > $comparison_results[0]['total_students']): ?>
                                            <i class="fas fa-star advantage-star"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="progress-bar-container">
                                        <div class="progress-bar blue" style="width: <?php echo (max($comparison_results[0]['total_students'], $comparison_results[1]['total_students']) > 0) ? (min(100, $comparison_results[1]['total_students'] / max($comparison_results[0]['total_students'], $comparison_results[1]['total_students']) * 100)) : 0; ?>%;"></div>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <tr>
                                <th>عدد الدرجات المسجلة:</th>
                                <td>
                                    <div class="value-and-star">
                                        <?php echo $comparison_results[1]['total_grades_count']; ?>
                                        <?php if ($comparison_results[1]['total_grades_count'] > $comparison_results[0]['total_grades_count']): ?>
                                            <i class="fas fa-star advantage-star"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="progress-bar-container">
                                        <div class="progress-bar blue" style="width: <?php echo (max($comparison_results[0]['total_grades_count'], $comparison_results[1]['total_grades_count']) > 0) ? (min(100, $comparison_results[1]['total_grades_count'] / max($comparison_results[0]['total_grades_count'], $comparison_results[1]['total_grades_count']) * 100)) : 0; ?>%;"></div>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>

                        <tr>
                            <th>متوسط الدرجة:</th>
                            <td>
                                <div class="value-and-star">
                                    <?php echo number_format($comparison_results[1]['avg_grade_percentage'], 2); ?>%
                                    <?php if ($comparison_results[1]['avg_grade_percentage'] > $comparison_results[0]['avg_grade_percentage']): ?>
                                        <i class="fas fa-star advantage-star"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="progress-bar-container">
                                    <div class="progress-bar blue" style="width: <?php echo number_format($comparison_results[1]['avg_grade_percentage'], 2); ?>%;"></div>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th>متوسط الحضور:</th>
                            <td>
                                <div class="value-and-star">
                                    <?php echo number_format($comparison_results[1]['avg_attendance_percentage'], 2); ?>%
                                    <?php if ($comparison_results[1]['avg_attendance_percentage'] > $comparison_results[0]['avg_attendance_percentage']): ?>
                                        <i class="fas fa-star advantage-star"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="progress-bar-container">
                                    <div class="progress-bar blue" style="width: <?php echo number_format($comparison_results[1]['avg_attendance_percentage'], 2); ?>%;"></div>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <th>إجمالي الغياب:</th>
                            <td>
                                <div class="value-and-star">
                                    <?php echo $comparison_results[1]['total_absences_count']; ?>
                                    <?php if ($comparison_results[1]['total_absences_count'] < $comparison_results[0]['total_absences_count']): ?>
                                        <i class="fas fa-star advantage-star"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="progress-bar-container">
                                    <div class="progress-bar red" style="width: <?php
                                        $max_absences = max($comparison_results[0]['total_absences_count'], $comparison_results[1]['total_absences_count']);
                                        echo ($max_absences > 0) ? (min(100, $comparison_results[1]['total_absences_count'] / $max_absences * 100)) : 0;
                                    ?>%;"></div>
                                </div>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php include 'footer.php'; ?>
    </div>
    <script>
        $(document).ready(function() {
            function toggleComparisonOptions() {
                var selectedType = $('#comparison_type').val();
                if (selectedType === 'classes') {
                    $('#class_comparison_options').show();
                    $('#student_comparison_options').hide();
                } else if (selectedType === 'students') {
                    $('#class_comparison_options').hide();
                    $('#student_comparison_options').show();
                    $('input[name="student_input_method"]:checked').trigger('change');
                }
            }

            function toggleStudentInputMethod() {
                var selectedMethod = $('input[name="student_input_method"]:checked').val();
                if (selectedMethod === 'dropdown') {
                    $('#student_dropdown_inputs').show();
                    $('#student_code_inputs').hide();
                    $('#student1_code_input, #student2_code_input').val('');
                } else if (selectedMethod === 'code') {
                    $('#student_dropdown_inputs').hide();
                    $('#student_code_inputs').show();
                    $('#student1_id_dropdown, #student2_id_dropdown').val('');
                }
            }
            $('#comparison_type').on('change', toggleComparisonOptions);
            $('input[name="student_input_method"]').on('change', toggleStudentInputMethod);
            toggleComparisonOptions();
            
            <?php if (!empty($comparison_results)): ?>
            setTimeout(function() {
                $('.progress-bar').each(function() {
                    var targetWidth = $(this).attr('style').match(/width:\s*(\d+(\.\d+)?%)?/)[1];
                    $(this).css('width', targetWidth);
                });
            }, 100);
            <?php endif; ?>
        });
    </script>
</body>
</html>