<?php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php'; // تأكد من وجود هذا الملف لإعداد الدوال

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);

// التحقق من ميزة التقارير الأكاديمية المتقدمة (advanced_academic_reports)
if (!isset($user_features['advanced_academic_reports']) || $user_features['advanced_academic_reports'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى تقرير أداء الطالب الشامل. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$user_id = $_SESSION['user_id'];

// --- تحديد المعلم المستهدف لعمليات الفلترة ---
$target_teacher_user_id = null;
if ($is_teacher) {
    $target_teacher_user_id = $user_id;
} elseif ($is_secretary) {
    $stmt_secretary_teacher = $conn->prepare("SELECT reports_to_user_id FROM users WHERE id = ?");
    if ($stmt_secretary_teacher) {
        $stmt_secretary_teacher->bind_param("i", $user_id);
        $stmt_secretary_teacher->execute();
        $result_secretary_teacher = $stmt_secretary_teacher->get_result();
        if ($row = $result_secretary_teacher->fetch_assoc()) {
            $target_teacher_user_id = $row['reports_to_user_id'];
        }
        $stmt_secretary_teacher->close();
    }
}
// ---------------------------------------------


// جلب جميع الطلاب لملء قائمة الاختيار بناءً على صلاحيات المستخدم
$students_list = [];
$sql_students_list = "SELECT id, name, student_code, teacher_id FROM students";
$params_students_list = [];
$param_types_students_list = "";

if (!$is_admin && $target_teacher_user_id !== null) {
    $sql_students_list .= " WHERE teacher_id = ?";
    $params_students_list[] = $target_teacher_user_id;
    $param_types_students_list .= "i";
}
$sql_students_list .= " ORDER BY name ASC";

$stmt_students_list = $conn->prepare($sql_students_list);
if ($stmt_students_list) {
    if (!empty($params_students_list)) {
        $stmt_students_list->bind_param($param_types_students_list, ...$params_students_list);
    }
    $stmt_students_list->execute();
    $result_students = $stmt_students_list->get_result();
    while ($row = $result_students->fetch_assoc()) {
        $students_list[] = $row;
    }
    $stmt_students_list->close();
}


$selected_student_id = isset($_GET['student_id']) ? sanitizeInput($_GET['student_id']) : '';
$searched_student_code = isset($_GET['student_code_search']) ? sanitizeInput($_GET['student_code_search']) : '';
$student_data = null;


// إذا تم البحث بكود الطالب، ابحث عن الـ ID أولاً
if (!empty($searched_student_code)) {
    $sql_id_by_code = "SELECT id FROM students";
    $params_id_by_code = [$searched_student_code];
    $param_types_id_by_code = "s";

    if (!$is_admin && $target_teacher_user_id !== null) {
        $sql_id_by_code .= " WHERE student_code = ? AND teacher_id = ?";
        $params_id_by_code[] = $target_teacher_user_id;
        $param_types_id_by_code .= "i";
    } else {
        $sql_id_by_code .= " WHERE student_code = ?";
    }
    
    $stmt_id_by_code = $conn->prepare($sql_id_by_code);
    if ($stmt_id_by_code) {
        $stmt_id_by_code->bind_param($param_types_id_by_code, ...$params_id_by_code);
        $stmt_id_by_code->execute();
        $result_id_by_code = $stmt_id_by_code->get_result();
        if ($row_id = $result_id_by_code->fetch_assoc()) {
            $selected_student_id = $row_id['id'];
        } else {
            $student_data = ['error' => 'الطالب غير موجود بهذا الكود.'];
        }
        $stmt_id_by_code->close();
    }
}


if (!empty($selected_student_id)) {
    // **تحقق الأمان**: تأكد أن الطالب المختار يخص المدرس المستهدف (مهم جداً لتجنب URL tampering)
    if (!$is_admin && $target_teacher_user_id !== null) {
        $stmt_check_student_owner = $conn->prepare("SELECT id FROM students WHERE id = ? AND teacher_id = ?");
        $stmt_check_student_owner->bind_param("ii", $selected_student_id, $target_teacher_user_id);
        $stmt_check_student_owner->execute();
        $is_owned_by_target_teacher = $stmt_check_student_owner->get_result()->num_rows > 0;
        $stmt_check_student_owner->close();

        if (!$is_owned_by_target_teacher) {
            $_SESSION['message'] = "ليس لديك صلاحية للوصول إلى بيانات هذا الطالب.";
            $_SESSION['message_type'] = "error";
            header("Location: student_performance_report.php");
            exit();
        }
    }

    // 1. جلب البيانات الأساسية للطالب، مع اسم المعلم والفصل
    $sql_student_data = "SELECT s.*, c.class_name, c.class_code, t.name AS teacher_name
                         FROM students s
                         LEFT JOIN classes c ON s.class_id = c.id
                         LEFT JOIN teachers t ON s.teacher_id = t.id
                         WHERE s.id = ?";
    $stmt_student = $conn->prepare($sql_student_data);
    $stmt_student->bind_param("i", $selected_student_id);
    $stmt_student->execute();
    $result_student = $stmt_student->get_result();
    if ($result_student->num_rows > 0) {
        $student_data = $result_student->fetch_assoc();
    }
    $stmt_student->close();
    
    // إذا كان الطالب موجوداً، ابدأ في جلب باقي البيانات
    if ($student_data) {
        // 2. كشف حساب الطالب (المدفوعات)
        $sql_payments = "SELECT amount, payment_date, payment_method, description FROM payments WHERE student_id = ? ORDER BY payment_date ASC";
        $stmt_payments = $conn->prepare($sql_payments);
        $stmt_payments->bind_param("i", $selected_student_id);
        $stmt_payments->execute();
        $result_payments = $stmt_payments->get_result();
        while ($row = $result_payments->fetch_assoc()) {
            $student_data['payments'][] = $row;
        }
        $stmt_payments->close();

        // 3. درجات الطالب
        $sql_grades = "SELECT exam_name, grade, max_grade, grade_date, notes FROM grades WHERE student_id = ? ORDER BY grade_date DESC";
        $stmt_grades = $conn->prepare($sql_grades);
        $stmt_grades->bind_param("i", $selected_student_id);
        $stmt_grades->execute();
        $result_grades = $stmt_grades->get_result();
        $student_data['grades'] = [];
        $total_grade_sum = 0;
        $total_max_grade_sum = 0;
        while ($row = $result_grades->fetch_assoc()) {
            $student_data['grades'][] = $row;
            $total_grade_sum += $row['grade'];
            $total_max_grade_sum += $row['max_grade'];
        }
        $stmt_grades->close();
        $student_data['avg_grade'] = ($total_max_grade_sum > 0) ? number_format(($total_grade_sum / $total_max_grade_sum) * 100, 2) . '%' : 'N/A';

        // 4. ملخص حضور الطالب
        $sql_attendance_summary = "SELECT status, COUNT(*) as count FROM attendance WHERE student_id = ? GROUP BY status";
        $stmt_attendance = $conn->prepare($sql_attendance_summary);
        $stmt_attendance->bind_param("i", $selected_student_id);
        $stmt_attendance->execute();
        $result_attendance = $stmt_attendance->get_result();
        $attendance_counts = ['present' => 0, 'absent' => 0, 'late' => 0];
        while ($row = $result_attendance->fetch_assoc()) {
            $attendance_counts[$row['status']] = $row['count'];
        }
        $stmt_attendance->close();
        $total_recorded_sessions = array_sum($attendance_counts);
        $attendance_percentage = ($total_recorded_sessions > 0) ? number_format(($attendance_counts['present'] / $total_recorded_sessions) * 100, 2) . '%' : '0%';
        $student_data['attendance_summary'] = [
            'total_sessions' => $total_recorded_sessions,
            'present_count' => $attendance_counts['present'],
            'absent_count' => $attendance_counts['absent'],
            'late_count' => $attendance_counts['late'],
            'attendance_percentage' => $attendance_percentage
        ];
        
        // 5. سجل الحضور المفصل
        $sql_detailed_attendance = "
            SELECT a.attendance_date, a.status, a.notes, s.day_of_week, s.start_time, s.end_time, t.name AS teacher_name
            FROM attendance a
            JOIN sessions s ON a.session_id = s.id
            JOIN students st ON a.student_id = st.id
            JOIN classes c ON st.class_id = c.id
            LEFT JOIN teachers t ON c.teacher_id = t.id
            WHERE a.student_id = ?
            ORDER BY a.attendance_date DESC, s.start_time DESC
        ";
        $stmt_detailed_attendance = $conn->prepare($sql_detailed_attendance);
        $stmt_detailed_attendance->bind_param("i", $selected_student_id);
        $stmt_detailed_attendance->execute();
        $result_detailed_attendance = $stmt_detailed_attendance->get_result();
        $student_data['detailed_attendance'] = [];
        while ($row = $result_detailed_attendance->fetch_assoc()) {
            $student_data['detailed_attendance'][] = $row;
        }
        $stmt_detailed_attendance->close();

        // 6. الإنذارات والملاحظات
        $sql_warnings = "
            SELECT w.warning_type, w.description, w.warning_date, w.resolved_status, u.username AS issued_by, t.name AS student_teacher_name
            FROM warnings w
            JOIN students st ON w.student_id = st.id
            LEFT JOIN users u ON w.recorded_by_user_id = u.id
            LEFT JOIN teachers t ON st.teacher_id = t.id
            WHERE w.student_id = ?
            ORDER BY w.warning_date DESC
        ";
        $stmt_warnings = $conn->prepare($sql_warnings);
        $stmt_warnings->bind_param("i", $selected_student_id);
        $stmt_warnings->execute();
        $result_warnings = $stmt_warnings->get_result();
        $student_data['warnings'] = [];
        while ($row = $result_warnings->fetch_assoc()) {
            $student_data['warnings'][] = $row;
        }
        $stmt_warnings->close();

        // 7. سجل التواصل مع ولي الأمر
        $sql_communications = "
            SELECT p.communication_type, p.subject, p.summary, p.communication_date, u.username AS communicated_by, t.name AS student_teacher_name
            FROM parent_communications p
            JOIN students st ON p.student_id = st.id
            LEFT JOIN users u ON p.communicated_by_user_id = u.id
            LEFT JOIN teachers t ON st.teacher_id = t.id
            WHERE p.student_id = ?
            ORDER BY p.communication_date DESC
        ";
        $stmt_communications = $conn->prepare($sql_communications);
        $stmt_communications->bind_param("i", $selected_student_id);
        $stmt_communications->execute();
        $result_communications = $stmt_communications->get_result();
        $student_data['parent_communications'] = [];
        while ($row = $result_communications->fetch_assoc()) {
            $student_data['parent_communications'][] = $row;
        }
        $stmt_communications->close();
        
        // 8. الواجبات المنزلية
        $sql_homework = "
            SELECT h.subject, h.homework_text, h.assignment_date, h.due_date, h.submission_status, h.points_awarded, t.name AS teacher_name, h.submission_notes
            FROM homework h
            JOIN students s ON h.student_id = s.id
            LEFT JOIN teachers t ON h.teacher_id = t.id
            WHERE h.student_id = ?
            ORDER BY h.assignment_date DESC
        ";
        $stmt_homework = $conn->prepare($sql_homework);
        $stmt_homework->bind_param("i", $selected_student_id);
        $stmt_homework->execute();
        $result_homework = $stmt_homework->get_result();
        $student_data['homework'] = [];
        while ($row = $result_homework->fetch_assoc()) {
            $student_data['homework'][] = $row;
        }
        $stmt_homework->close();
    }
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير ولي الأمر: <?php echo htmlspecialchars($student_data['name'] ?? 'الطالب'); ?> - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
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
            margin-right: 280px; /* لترك مساحة للشريط الجانبي */
            padding: 30px;
            flex-grow: 1;
            max-width: calc(100% - 280px); /* Adjust max-width */
            box-sizing: border-box; /* Include padding in element's total width and height */
            overflow-x: hidden; /* Prevent horizontal scroll */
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

        /* أنماط خاصة بصفحة تقرير الطالب */
        .filter-section {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px; /* حواف دائرية أكبر */
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08); /* ظل أقوى */
            margin-bottom: 30px; /* مسافة أكبر */
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            align-items: flex-end;
            border: 1px solid #e0e6ed; /* حدود خفيفة */
        }
        .filter-group {
            flex: 1;
            min-width: 250px;
        }
        .filter-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600; /* خط أثقل */
            color: #2c3e50; /* لون نص أساسي أزرق غامق */
            font-size: 1.05rem;
        }
        .filter-section select,
        .filter-section input[type="text"], /* Added for the new input */
        .filter-section button {
            width: 100%;
            padding: 12px 15px; /* بادينج أكبر */
            border: 1px solid #ced4da;
            border-radius: 8px; /* حواف دائرية أكبر */
            font-size: 16px;
            box-sizing: border-box;
            background-color: #fcfcfc;
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.06); /* ظل داخلي خفيف */
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .filter-section select:focus,
        .filter-section input[type="text"]:focus { /* Added for the new input */
            border-color: #4CAF50; /* أخضر زمردي عند التركيز */
            box-shadow: 0 0 0 3px rgba(76, 175, 80, 0.25); /* ظل تركيز أخضر */
            outline: none;
        }
        .filter-section button {
            background: linear-gradient(to right, #4CAF50, #8BC34A); /* تدرج أخضر */
            color: white;
            border: none;
            padding: 0; /* Remove padding here, handled by a/button tag */
            border-radius: 10px; /* h-auto is not useful for buttons */
            cursor: pointer;
            font-weight: 800; /* خط أثقل جدا */
            box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4); /* ظل زر أخضر قوي */
            font-size: 19px; /* حجم خط أكبر */
            transition: all 0.4s ease-in-out; /* انتقال أكثر سلاسة */
            padding: 14px 20px; /* Use padding for buttons */
        }
        .filter-section button:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50); /* عكس التدرج عند التحويم */
            transform: translateY(-3px); /* حركة لأعلى عند التحويم */
            box-shadow: 0 10px 30px rgba(76, 175, 80, 0.5);
        }

        .report-section-header {
            background: linear-gradient(to right, #2c3e50, #34495e); /* تدرج أزرق كحلي/رمادي داكن */
            color: white;
            padding: 25px 35px; /* بادينج أكبر */
            border-radius: 15px;
            margin-bottom: 40px;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.25); /* ظل أعمق */
            text-align: center;
            position: relative;
            overflow: hidden;
            border: 1px solid #4a627a; /* حدود قوية */
        }
        .report-section-header h2 {
            margin: 0;
            font-size: 38px; /* حجم خط أكبر جدا */
            font-weight: 900; /* خط أسود (Black) */
            text-shadow: 2px 2px 5px rgba(0,0,0,0.4); /* ظل نص أقوى */
            position: relative;
            z-index: 2;
            letter-spacing: 1.5px; /* تباعد أحرف مميز */
            line-height: 1.2;
        }
        /* تأثير مميز للخلفية (نقاط مضيئة) */
        .report-section-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: url('data:image/svg+xml;utf8,<svg width="100" height="100" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg"><circle cx="10" cy="10" r="2" fill="rgba(255,255,255,0.1)"/><circle cx="50" cy="50" r="2" fill="rgba(255,255,255,0.1)"/><circle cx="90" cy="90" r="2" fill="rgba(255,255,255,0.1)"/><circle cx="90" cy="10" r="2" fill="rgba(255,255,255,0.1)"/><circle cx="10" cy="90" r="2" fill="rgba(255,255,255,0.1)"/></svg>') repeat;
            opacity: 0.8;
            z-index: 1;
        }

        .section-card {
            background-color: #ffffff;
            padding: 30px; /* بادينج أكبر */
            border-radius: 15px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12); /* ظل أقوى */
            margin-bottom: 40px; /* مسافة أكبر */
            border: 1px solid #dcdfe4;
            overflow: hidden; /* لمنع أي ظلال داخلية من الخروج */
            position: relative; /* للعناصر الزخرفية */
            transition: all 0.3s ease;
        }
        .section-card:hover {
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15); /* ظل أكبر عند التحويم */
        }
        /* تأثير زخرفي لزاوية البطاقة */
        .section-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 0;
            height: 0;
            border-top: 35px solid #4CAF50; /* أخضر */
            border-left: 35px solid transparent;
            z-index: 2; /* ليكون فوق المحتوى */
        }
        .section-card h3 {
            color: #2c3e50; /* أزرق كحلي للعناوين الفرعية */
            margin-top: 0;
            margin-bottom: 25px; /* مسافة أكبر */
            border-bottom: 3px solid #e0e6ed; /* حدود أسمك جدا */
            padding-bottom: 15px;
            font-size: 28px; /* حجم خط أكبر جدا */
            font-weight: 800; /* خط أثقل جدا */
            display: flex;
            align-items: center;
            gap: 12px; /* مسافة أكبر بين الأيقونة والنص */
            line-height: 1.2;
        }
        .section-card h3 i {
            color: #fbc02d; /* أيقونات باللون الذهبي/الأصفر */
            font-size: 26px; /* حجم أيقونة أكبر */
        }
        .section-card p {
            margin-bottom: 12px; /* مسافة أكبر */
            font-size: 18px; /* حجم خط أكبر */
            color: #4a4a4a;
            line-height: 1.8; /* تباعد أسطر أكبر */
        }
        .section-card p strong {
            color: #222;
            margin-left: 10px; /* مسافة أكبر */
            font-weight: 800; /* خط أثقل جدا */
        }
        .section-card .fees-status {
            font-weight: bold;
            font-size: 19px; /* حجم خط أكبر */
        }
        .section-card .fees-status.paid { color: #28a745; } /* أخضر */
        .section-card .fees-status.unpaid { color: #dc3545; } /* أحمر */

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); /* حجم أكبر للبطاقات */
            gap: 25px; /* مسافة أكبر */
            margin-top: 30px;
            margin-bottom: 30px;
        }
        .summary-item {
            background-color: #e3f2fd; /* أزرق فاتح جدا */
            border: 1px solid #bbdefb;
            padding: 25px; /* بادينج أكبر */
            border-radius: 12px;
            text-align: center;
            font-size: 17px;
            color: #1a237e; /* أزرق غامق */
            font-weight: 600;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08); /* ظل أقوى */
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            display: flex; /* For icon alignment */
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .summary-item:hover {
            transform: translateY(-5px); /* حركة لأعلى عند التحويم */
            box-shadow: 0 8px 25px rgba(0,0,0,0.15); /* ظل أقوى عند التحويم */
        }
        .summary-item i {
            font-size: 2.2em; /* Larger icon size */
            margin-bottom: 10px;
            color: #3f51b5; /* Default blue for icons */
        }
        .summary-item .value {
            font-size: 34px; /* حجم خط أكبر */
            font-weight: 900; /* خط أسود */
            margin-top: 10px;
            color: #3f51b5;
        }
        .summary-item.green-bg { background-color: #e8f5e9; color: #1b5e20; }
        .summary-item.green-bg .value { color: #2e7d32; }
        .summary-item.green-bg i { color: #28a745; }

        .summary-item.red-bg { background-color: #ffebee; color: #b71c1c; }
        .summary-item.red-bg .value { color: #c62828; }
        .summary-item.red-bg i { color: #e74c3c; }

        .summary-item.orange-bg { background-color: #fff3cd; color: #e65100; }
        .summary-item.orange-bg .value { color: #ff6f00; }
        .summary-item.orange-bg i { color: #f39c12; }

        .summary-item.purple-bg { background-color: #f3e5f5; color: #4a148c; }
        .summary-item.purple-bg .value { color: #6a1b9a; }
        .summary-item.purple-bg i { color: #9c27b0; }


        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 25px; /* مسافة أكبر */
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            border-radius: 10px; /* حواف دائرية للجدول ككل */
            overflow: hidden; /* لضمان ظهور الحواف الدائرية */
        }
        .report-table th, .report-table td {
            padding: 18px; /* بادينج أكبر */
            border: 1px solid #e0e6ed; /* حدود الجدول */
            text-align: right;
            font-size: 17px; /* حجم خط أكبر */
            color: #4a4a4a;
        }
        .report-table th {
            background-color: #eef2f6; /* خلفية رأس الجدول فاتحة */
            font-weight: 700;
            color: #2c3e50; /* لون نص رأس الجدول */
            border-bottom: 3px solid #d0d8e2; /* حد سفلي لرأس الجدول أسمك */
            font-size: 1.1rem; /* حجم خط أكبر قليلا */
        }
        .report-table tr:nth-child(even) {
            background-color: #fbfdff; /* صفوف زوجية أفتح */
        }
        .report-table tr:hover {
            background-color: #eaf6ff; /* تأثير التحويم */
        }

        .print-button-container {
            text-align: left;
            margin-bottom: 40px; /* مسافة أكبر */
        }
        .print-button {
            padding: 14px 30px; /* بادينج أكبر */
            background: linear-gradient(to right, #607d8b, #78909c); /* تدرج رمادي أزرق */
            color: white;
            border: none;
            border-radius: 10px; /* حواف دائرية أكبر */
            cursor: pointer;
            font-size: 19px; /* حجم خط أكبر */
            font-weight: 700;
            transition: background-color 0.3s ease, transform 0.2s ease, box-shadow 0.3s ease;
            box-shadow: 0 6px 20px rgba(96, 125, 139, 0.4);
        }
        .print-button:hover {
            background: linear-gradient(to right, #78909c, #607d8b); /* عكس التدرج عند التحويم */
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(96, 125, 139, 0.5);
        }
        .print-button i {
            margin-left: 10px; /* مسافة بين الأيقونة والنص */
        }

        .no-data {
            text-align: center;
            padding: 40px; /* بادينج أكبر */
            font-size: 20px; /* حجم خط أكبر */
            color: #a0a0a0; /* لون رمادي أعمق */
            background-color: #ffffff;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            border: 1px solid #dcdfe4;
        }

        /* أنماط خاصة بالطباعة */
        @media print {
            body {
                background-color: #fff !important;
                color: #000 !important;
                margin: 0 !important;
                padding: 0 !important;
                display: block !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                font-family: 'Cairo', sans-serif !important;
                font-size: 10pt !important;
                line-height: 1.3 !important;
            }
            .sidebar, .header, .filter-section, .print-button-container, footer {
                display: none !important;
            }
            .main-content {
                margin: 0 !important;
                padding: 15px !important;
                width: 100% !important;
                box-shadow: none !important;
                border: none !important;
            }
            .report-section-header h2 {
                font-size: 1.5rem !important;
                padding: 10px !important;
                margin-bottom: 15px !important;
                background: none !important;
                color: #000 !important;
                text-shadow: none !important;
                border: 1px solid #ccc !important;
                border-radius: 5px !important;
            }
            .report-section-header::before { display: none !important; }

            .section-card {
                box-shadow: none !important;
                border: 1px solid #ccc !important;
                background-color: #fff !important;
                color: #000 !important;
                margin-bottom: 15px !important;
                padding: 15px !important;
                position: static !important;
                border-radius: 5px !important;
            }
            .section-card::before { display: none !important; }

            .section-card h3 {
                font-size: 1.2rem !important;
                margin-bottom: 10px !important;
                padding-bottom: 5px !important;
                border-bottom: 1px solid #ddd !important;
                color: #000 !important;
            }
            .section-card h3 i { color: #000 !important; font-size: 1.1rem !important; }

            .section-card p, .report-table th, .report-table td, .summary-item {
                font-size: 0.9rem !important;
                line-height: 1.3 !important;
            }
            .section-card p strong { color: #333 !important; }

            .summary-grid {
                display: block !important;
                gap: 0 !important;
                margin-top: 10px !important;
                margin-bottom: 10px !important;
            }
            .summary-item {
                box-shadow: none !important;
                border: 1px solid #e0e0e0 !important;
                background-color: #f8f8f8 !important;
                color: #000 !important;
                margin-bottom: 5px !important;
                padding: 10px !important;
                border-radius: 5px !important;
                text-align: right !important;
            }
            .summary-item .value {
                font-size: 1.2rem !important;
                color: #333 !important;
                display: inline-block;
                margin-top: 0 !important;
                margin-right: 5px;
            }
            .fees-status.paid { color: #008000 !important; }
            .fees-status.unpaid { color: #FF0000 !important; }

            .report-table {
                box-shadow: none !important;
                border: 1px solid #ccc !important;
                margin-top: 15px !important;
            }
            .report-table th, .report-table td {
                padding: 8px !important;
                border-color: #ccc !important;
                background-color: #f8f8f8 !important;
                color: #000 !important;
            }
            .report-table th {
                background-color: #eee !important;
                border-bottom: 1px solid #ccc !important;
            }
            .report-table tr:nth-child(even) {
                background-color: #e8e8e8 !important;
            }
            .section-card {
                page-break-inside: avoid;
            }
            .report-table {
                page-break-inside: avoid;
            }

            @page {
                margin: 0.25in;
            }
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
            <li><a href="classes.php"><i class="fas fa-users-class"></i> المجموعات</a></li>
            <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
            <li><a href="attendance.php"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
            <li><a href="payments.php"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
            <li><a href="reports.php" class="active"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <?php if (isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
                <li><a href="subscriptions.php"><i class="fas fa-handshake"></i> إدارة الاشتراكات</a></li> <?php endif; ?>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>تقرير ولي الأمر: أداء الطالب</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role']) && $_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <div class="filter-section">
            <form method="GET" action="">
                <div class="filter-group">
                    <label for="student_id"><i class="fas fa-user-graduate"></i> اختر طالباً بالاسم:</label>
                    <select id="student_id" name="student_id">
                        <option value="">-- اختر طالباً لعرض التقرير --</option>
                        <?php foreach ($students_list as $student): ?>
                            <option value="<?php echo $student['id']; ?>" <?php echo ($selected_student_id == $student['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($student['name'] . ' (' . $student['student_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="student_code_search"><i class="fas fa-barcode"></i> أو ابحث بكود الطالب:</label>
                    <input type="text" id="student_code_search" name="student_code_search" placeholder="أدخل كود الطالب" value="<?php echo htmlspecialchars($searched_student_code); ?>">
                </div>
                <div class="filter-group">
                    <button type="submit"><i class="fas fa-file-alt"></i> عرض التقرير</button>
                </div>
            </form>
        </div>

        <?php if ($student_data): ?>
        <?php if (isset($student_data['error'])): ?>
            <p class="no-data"><?php echo htmlspecialchars($student_data['error']); ?></p>
        <?php else: ?>
        <div class="print-button-container">
            <button class="print-button" onclick="window.print()">
                <i class="fas fa-print"></i> طباعة التقرير
            </button>
        </div>

        <div class="report-section-header">
            <h2>تقرير مفصل للطالب: <?php echo htmlspecialchars($student_data['name']); ?> (<?php echo htmlspecialchars($student_data['student_code']); ?>)</h2>
        </div>

        <div class="section-card student-info-box">
            <h3><i class="fas fa-user-circle"></i> البيانات الأساسية للطالب</h3>
            <p><strong><i class="fas fa-user"></i> اسم الطالب:</strong> <span><?php echo htmlspecialchars($student_data['name']); ?></span></p>
            <p><strong><i class="fas fa-id-card"></i> كود الطالب:</strong> <span><?php echo htmlspecialchars($student_data['student_code']); ?></span></p>
            <p><strong><i class="fas fa-users-class"></i> الفصل/المجموعة:</strong> <span><?php echo htmlspecialchars($student_data['class_name'] ? $student_data['class_name'] . ' (' . $student_data['class_code'] . ')' : 'غير محدد'); ?></span></p>
            <p><strong><i class="fas fa-chalkboard-teacher"></i> المعلم المسؤول:</strong> <span><?php echo htmlspecialchars($student_data['teacher_name'] ?? 'غير محدد'); ?></span></p> <p><strong><i class="fas fa-phone"></i> هاتف الطالب:</strong> <span><?php echo htmlspecialchars($student_data['phone']); ?></span></p>
            <p><strong><i class="fas fa-phone-alt"></i> هاتف ولي الأمر:</strong> <span><?php echo htmlspecialchars($student_data['parent_phone_number'] ?? 'غير متوفر'); ?></span></p>
            <p><strong><i class="fas fa-map-marker-alt"></i> العنوان:</strong> <span><?php echo htmlspecialchars($student_data['address']); ?></span></p>
            <p><strong><i class="fas fa-money-bill-wave"></i> إجمالي المصاريف الكلية:</strong> <span><?php echo number_format($student_data['total_fees'], 2); ?> جنيه</span></p>
            <p><strong><i class="fas fa-money-check-alt"></i> المبلغ المدفوع:</strong> <span><?php echo number_format($student_data['paid_fees'], 2); ?> جنيه</span></p>
            <p><strong><i class="fas fa-hand-holding-usd"></i> المبلغ المتبقي:</strong> <span class="fees-status <?php echo (($student_data['total_fees'] - $student_data['paid_fees']) <= 0) ? 'paid' : 'unpaid'; ?>">
                <?php echo number_format($student_data['total_fees'] - $student_data['paid_fees'], 2); ?> جنيه
            </span></p>
            <p><strong><i class="fas fa-credit-card"></i> حالة الدفع:</strong> <span class="fees-status <?php echo ($student_data['is_fees_paid']) ? 'paid' : 'unpaid'; ?>">
                <?php echo ($student_data['is_fees_paid']) ? 'تم الدفع بالكامل' : 'مطلوب دفع'; ?>
            </span></p>
        </div>

        <div class="section-card report-table-section">
            <h3><i class="fas fa-wallet"></i> كشف حساب الدفعات</h3>
            <?php if (!empty($student_data['payments'])): ?>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>المبلغ المدفوع</th>
                        <th>تاريخ الدفعة</th>
                        <th>طريقة الدفع</th>
                        <th>الوصف</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($student_data['payments'] as $payment): ?>
                    <tr>
                        <td><?php echo number_format($payment['amount'], 2); ?> جنيه</td>
                        <td><?php echo htmlspecialchars($payment['payment_date']); ?></td>
                        <td><?php echo htmlspecialchars($payment['payment_method']); ?></td>
                        <td><?php echo htmlspecialchars($payment['description']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">لا توجد دفعات مسجلة لهذا الطالب.</p>
            <?php endif; ?>
        </div>

        <div class="section-card report-table-section">
            <h3><i class="fas fa-graduation-cap"></i> سجل الدرجات</h3>
            <?php if (!empty($student_data['grades'])): ?>
            <div class="summary-cards-row">
                <div class="summary-card blue">
                    <h4>متوسط درجات الطالب الكلي</h4>
                    <div class="value"><?php echo $student_data['avg_grade']; ?>%</div>
                </div>
            </div>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>اسم الامتحان</th>
                        <th>الدرجة</th>
                        <th>الدرجة الكلية</th>
                        <th>النسبة المئوية</th>
                        <th>تاريخ الامتحان</th>
                        <th>ملاحظات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($student_data['grades'] as $grade): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($grade['exam_name']); ?></td> <td><?php echo number_format($grade['grade'], 2); ?></td>
                        <td><?php echo number_format($grade['max_grade'], 2); ?></td>
                        <td><?php
                            if ($grade['max_grade'] > 0) {
                                echo number_format(($grade['grade'] / $grade['max_grade']) * 100, 2) . '%';
                            } else {
                                echo 'N/A';
                            }
                        ?></td>
                        <td><?php echo htmlspecialchars($grade['grade_date']); ?></td>
                        <td><?php echo htmlspecialchars($grade['notes']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">لا توجد درجات مسجلة لهذا الطالب.</p>
            <?php endif; ?>
        </div>

        <div class="section-card report-table-section">
            <h3><i class="fas fa-clipboard-list"></i> ملخص الحضور والغياب</h3>
            <?php if (!empty($student_data['attendance_summary']) && $student_data['attendance_summary']['total_sessions'] > 0): ?>
            <div class="summary-cards-row">
                <div class="summary-card green">
                    <h4>إجمالي الحصص المسجلة</h4>
                    <div class="value"><?php echo $student_data['attendance_summary']['total_sessions']; ?></div>
                </div>
                <div class="summary-card blue">
                    <h4>عدد مرات الحضور</h4>
                    <div class="value"><?php echo $student_data['attendance_summary']['present_count']; ?></div>
                </div>
                <div class="summary-card red">
                    <h4>عدد مرات الغياب</h4>
                    <div class="value"><?php echo $student_data['attendance_summary']['absent_count']; ?></div>
                </div>
                <div class="summary-card orange">
                    <h4>عدد مرات التأخير</h4>
                    <div class="value"><?php echo $student_data['attendance_summary']['late_count']; ?></div>
                </div>
                <div class="summary-card green">
                    <h4>نسبة الحضور</h4>
                    <div class="value"><?php echo $student_data['attendance_summary']['attendance_percentage']; ?></div>
                </div>
            </div>
            <?php else: ?>
                <p class="no-data">لا توجد سجلات حضور لهذا الطالب.</p>
            <?php endif; ?>
        </div>
        
        <div class="section-card report-table-section">
            <h3><i class="fas fa-history"></i> سجل الحضور المفصل</h3>
            <?php if (!empty($student_data['detailed_attendance'])): ?>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>التاريخ</th>
                        <th>اليوم</th>
                        <th>وقت الحصة</th>
                        <th>المعلم</th> <th>الحالة</th>
                        <th>ملاحظات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($student_data['detailed_attendance'] as $attendance): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($attendance['attendance_date']); ?></td>
                        <td><?php
                            $days_of_week_ar = [
                                'Sunday' => 'الأحد',
                                'Monday' => 'الاثنين',
                                'Tuesday' => 'الثلاثاء',
                                'Wednesday' => 'الأربعاء',
                                'Thursday' => 'الخميس',
                                'Friday' => 'الجمعة',
                                'Saturday' => 'السبت'
                            ];
                            echo htmlspecialchars($days_of_week_ar[$attendance['day_of_week']] ?? 'غير محدد');
                        ?></td>
                        <td><?php echo date("h:i A", strtotime($attendance['start_time'])) . ' - ' . date("h:i A", strtotime($attendance['end_time'])); ?></td>
                        <td><?php echo htmlspecialchars($attendance['teacher_name'] ?? 'غير محدد'); ?></td> <td>
                            <?php
                            $status_text = '';
                            $status_class = '';
                            switch ($attendance['status']) {
                                case 'present':
                                    $status_text = 'حاضر';
                                    $status_class = 'paid'; // استخدم نفس الفئة لإظهار اللون الأخضر
                                    break;
                                case 'absent':
                                    $status_text = 'غائب';
                                    $status_class = 'unpaid'; // استخدم نفس الفئة لإظهار اللون الأحمر
                                    break;
                                case 'late':
                                    $status_text = 'متأخر';
                                    $status_class = 'status-unpaid'; // استخدم فئة مختلفة للبرتقالي
                                    break;
                                default:
                                    $status_text = 'غير محدد';
                                    $status_class = '';
                                    break;
                            }
                            ?>
                            <span class="fees-status <?php echo $status_class; ?>">
                                <?php echo htmlspecialchars($status_text); ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($attendance['notes'] ?: 'لا يوجد'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">لا يوجد سجل حضور مفصل لهذا الطالب.</p>
            <?php endif; ?>
        </div>
        <div class="section-card report-table-section">
            <h3><i class="fas fa-exclamation-triangle"></i> الإنذارات والملاحظات</h3>
            <?php if (!empty($student_data['warnings'])): ?>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>نوع الإنذار</th>
                        <th>الوصف</th>
                        <th>تاريخ الإنذار</th>
                        <th>صادر عن</th>
                        <th>المعلم المسؤول للطالب</th> <th>الحالة</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($student_data['warnings'] as $warning): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($warning['warning_type']); ?></td>
                        <td><?php echo htmlspecialchars($warning['description']); ?></td>
                        <td><?php echo htmlspecialchars($warning['warning_date']); ?></td>
                        <td><?php echo htmlspecialchars($warning['issued_by'] ?? ''); ?></td>
                        <td><?php echo htmlspecialchars($warning['student_teacher_name'] ?? 'غير محدد'); ?></td> <td>
                            <span class="fees-status <?php echo ($warning['resolved_status'] == 'resolved') ? 'paid' : 'unpaid'; ?>">
                                <?php echo ($warning['resolved_status'] == 'resolved') ? 'تم الحل' : 'قيد الانتظار'; ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">لا توجد إنذارات أو ملاحظات مسجلة لهذا الطالب.</p>
            <?php endif; ?>
        </div>

        <div class="section-card report-table-section">
            <h3><i class="fas fa-comments"></i> سجل التواصل مع ولي الأمر</h3>
            <?php if (!empty($student_data['parent_communications'])): ?>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>التاريخ والوقت</th>
                        <th>نوع التواصل</th>
                        <th>الموضوع</th>
                        <th>الملخص</th>
                        <th>المعلم المسؤول للطالب</th> <th>تم التواصل بواسطة</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($student_data['parent_communications'] as $comm): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($comm['communication_date']); ?></td>
                        <td><?php echo htmlspecialchars($comm['communication_type']); ?></td>
                        <td><?php echo htmlspecialchars($comm['subject']); ?></td>
                        <td><?php echo htmlspecialchars($comm['summary']); ?></td>
                        <td><?php echo htmlspecialchars($comm['student_teacher_name'] ?? 'غير محدد'); ?></td> <td><?php echo htmlspecialchars($comm['communicated_by'] ?? ''); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">لا يوجد سجل تواصل مع ولي الأمر لهذا الطالب.</p>
            <?php endif; ?>
        </div>

       
        <div class="section-card report-table-section">
            <h3><i class="fas fa-book-open"></i> الواجبات المنزلية</h3>
            <?php if (!empty($student_data['homework'])): ?>
            <table class="report-table">
                <thead>
                    <tr>
                        <th>المادة</th>
                        <th>نص الواجب</th>
                        <th>تاريخ الإسناد</th>
                        <th>تاريخ الاستحقاق</th>
                        <th>حالة التسليم</th>
                        <th>النقاط الممنوحة</th>
                        <th>المعلم المسند</th> <th>ملاحظات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($student_data['homework'] as $homework): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($homework['subject']); ?></td>
                        <td><?php echo htmlspecialchars($homework['homework_text']); ?></td>
                        <td><?php echo htmlspecialchars($homework['assignment_date']); ?></td>
                        <td><?php echo htmlspecialchars($homework['due_date'] ?: 'لا يوجد'); ?></td>
                        <td>
                            <?php
                            $status_text = 'لم يتم التسليم';
                            $status_class = 'unpaid'; // استخدم نفس الفئات لإظهار اللون
                            if ($homework['submission_status'] === 'submitted') {
                                $status_text = 'تم التسليم';
                                $status_class = 'paid';
                            } elseif ($homework['submission_status'] === 'graded') {
                                $status_text = 'تم التصحيح';
                                $status_class = 'paid';
                            } elseif ($homework['submission_status'] === 'unsolved') {
                                $status_text = 'لم يحل';
                                $status_class = 'unpaid';
                            } elseif ($homework['submission_status'] === 'assigned') {
                                $status_text = 'معين';
                                $status_class = 'fees-status'; // لا لون خاص، أو لون افتراضي
                            }
                            ?>
                            <span class="fees-status <?php echo $status_class; ?>">
                                <?php echo htmlspecialchars($status_text); ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($homework['points_awarded'] ?: '0'); ?></td>
                        <td><?php echo htmlspecialchars($homework['teacher_name'] ?? 'غير محدد'); ?></td> <td><?php echo htmlspecialchars($homework['submission_notes'] ?: 'لا يوجد'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">لا توجد واجبات منزلية مسجلة لهذا الطالب.</p>
            <?php endif; ?>
        </div>
        <?php endif; /* End of check for $student_data['error'] */ ?>
        <?php else: ?>
            <p class="no-data">الرجاء اختيار طالب من القائمة أو البحث بكود الطالب لعرض تقرير أدائه الشامل.</p>
        <?php endif; ?>

        <div class="footer">
            <p>&copy; 2025 عبدالباقى كود آرت. جميع الحقوق محفوظة.</p>
        </div>
    </div>
</body>
</html>