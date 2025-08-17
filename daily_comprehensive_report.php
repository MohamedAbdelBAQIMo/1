<?php
//daily_comprehensive_report.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);

if (!isset($user_features['advanced_attendance_reports']) || $user_features['advanced_attendance_reports'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى التقارير المتقدمة. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

$report_date = isset($_POST['report_date']) ? sanitizeInput($_POST['report_date']) : date('Y-m-d');

$total_payments = 0;
$total_expenses = 0;
$net_profit = 0;

$payments_details = [];
$expenses_details = [];

$new_students_count = 0;
$new_students_by_gender = ['ذكر' => 0, 'أنثى' => 0];
$new_students_by_class = [];
$new_students_full_details = [];

$warnings_count = 0;
$warnings_details = [];

$communications_count = 0;
$communication_summary_by_outcome = [];
$communication_details = [];


$message = '';
$message_type = '';

$is_admin = isAdmin();
$current_user_id = $_SESSION['user_id'];

// --- تحديد المعلم المستهدف لعمليات الفلترة من جدول `teachers` ---
$target_teacher_profile_id = null;
if (!$is_admin) {
    $effective_user_id = isTeacher() ? $current_user_id : (isSecretary() ? getReportsToUserId($conn, $current_user_id) : null);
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


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $filter_financial_by_user_id = null;
    if (!$is_admin) {
        $filter_financial_by_user_id = $current_user_id;
    }
    $filter_student_class_by_teacher_id = $target_teacher_profile_id;
    
    // 1. Fetch Payments for the selected date
    $sql_payments = "
        SELECT p.student_id, p.amount, p.payment_date, p.description AS payment_description, s.name AS student_name, s.student_code, t.name AS teacher_name
        FROM payments p
        JOIN students s ON p.student_id = s.id
        LEFT JOIN teachers t ON s.teacher_id = t.id
        WHERE p.payment_date = ?
    ";
    $params_payments = [$report_date];
    $types_payments = "s";

    if ($filter_financial_by_user_id !== null) {
        $sql_payments .= " AND p.recorded_by_user_id = ?";
        $params_payments[] = $filter_financial_by_user_id;
        $types_payments .= "i";
    }

    $stmt_payments = $conn->prepare($sql_payments);
    if ($stmt_payments) {
        $stmt_payments->bind_param($types_payments, ...$params_payments);
        $stmt_payments->execute();
        $result_payments = $stmt_payments->get_result();

        while ($row = $result_payments->fetch_assoc()) {
            $payments_details[] = [
                'type' => 'متحصل',
                'amount' => $row['amount'],
                'description' => 'رسوم الطالب: ' . htmlspecialchars($row['student_name'] ?? '') . ' (كود: ' . htmlspecialchars($row['student_code'] ?? '') . ')',
                'notes' => htmlspecialchars($row['payment_description'] ?? ''),
                'time' => '',
                'student_name' => htmlspecialchars($row['student_name'] ?? ''),
                'student_code' => htmlspecialchars($row['student_code'] ?? ''),
                'teacher_name' => htmlspecialchars($row['teacher_name'] ?? 'غير محدد')
            ];
            $total_payments += $row['amount'];
        }
        $stmt_payments->close();
    } else {
        error_log("Error preparing payments query: " . $conn->error);
    }

    // 2. Fetch Expenses for the selected date
    $sql_expenses = "SELECT amount, description, expense_date FROM expenses WHERE expense_date = ?";
    $params_expenses = [$report_date];
    $types_expenses = "s";

    if ($filter_financial_by_user_id !== null) {
        $sql_expenses .= " AND recorded_by_user_id = ?";
        $params_expenses[] = $filter_financial_by_user_id;
        $types_expenses .= "i";
    }

    $stmt_expenses = $conn->prepare($sql_expenses);
    if ($stmt_expenses) {
        $stmt_expenses->bind_param($types_expenses, ...$params_expenses);
        $stmt_expenses->execute();
        $result_expenses = $stmt_expenses->get_result();

        while ($row = $result_expenses->fetch_assoc()) {
            $expenses_details[] = [
                'type' => 'مصروف',
                'amount' => $row['amount'],
                'description' => htmlspecialchars($row['description'] ?? ''),
                'notes' => '',
                'time' => ''
            ];
            $total_expenses += $row['amount'];
        }
        $stmt_expenses->close();
    } else {
        error_log("Error preparing expenses query: " . $conn->error);
    }

    $net_profit = $total_payments - $total_expenses;

    // 3. Fetch New Students details for the selected date
    $sql_new_students_details = "
        SELECT s.id, s.name, s.student_code, s.gender, c.class_name AS class_name, t.name AS teacher_name
        FROM students s
        LEFT JOIN classes c ON s.class_id = c.id
        LEFT JOIN teachers t ON s.teacher_id = t.id
        WHERE DATE(s.created_at) = ?
    ";
    $params_new_students = [$report_date];
    $types_new_students = "s";

    if ($filter_student_class_by_teacher_id !== null) {
        $sql_new_students_details .= " AND c.teacher_id = ?";
        $params_new_students[] = $filter_student_class_by_teacher_id;
        $types_new_students .= "i";
    }

    $stmt_new_students_details = $conn->prepare($sql_new_students_details);
    if ($stmt_new_students_details) {
        $stmt_new_students_details->bind_param($types_new_students, ...$params_new_students);
        $stmt_new_students_details->execute();
        $new_students_result = $stmt_new_students_details->get_result();

        while ($row = $new_students_result->fetch_assoc()) {
            $new_students_count++;
            
            $gender = htmlspecialchars($row['gender'] ?? 'غير محدد');
            if (isset($new_students_by_gender[$gender])) {
                $new_students_by_gender[$gender]++;
            } else {
                $new_students_by_gender[$gender] = 1;
            }

            $class_name = htmlspecialchars($row['class_name'] ?? 'غير محددة');
            if (!isset($new_students_by_class[$class_name])) {
                $new_students_by_class[$class_name] = ['total' => 0, 'ذكر' => 0, 'أنثى' => 0];
            }
            $new_students_by_class[$class_name]['total']++;
            if (isset($new_students_by_class[$class_name][$gender])) {
                $new_students_by_class[$class_name][$gender]++;
            }

            $new_students_full_details[] = [
                'student_name' => htmlspecialchars($row['name'] ?? ''),
                'student_code' => htmlspecialchars($row['student_code'] ?? ''),
                'gender' => $gender,
                'class_name' => $class_name,
                'teacher_name' => htmlspecialchars($row['teacher_name'] ?? 'غير محدد')
            ];
        }
        $stmt_new_students_details->close();
    } else {
        error_log("Error preparing new students query: " . $conn->error);
    }


    // 4. Fetch Warnings details for the selected date
    $sql_warnings = "
        SELECT sw.warning_type, sw.description, s.name AS student_name, s.student_code, t.name AS teacher_name
        FROM student_warnings sw
        JOIN students s ON sw.student_id = s.id
        LEFT JOIN classes c ON s.class_id = c.id
        LEFT JOIN teachers t ON s.teacher_id = t.id
        WHERE DATE(sw.warning_date) = ?
    ";
    $params_warnings = [$report_date];
    $types_warnings = "s";

    if ($filter_student_class_by_teacher_id !== null) {
        $sql_warnings .= " AND c.teacher_id = ?";
        $params_warnings[] = $filter_student_class_by_teacher_id;
        $types_warnings .= "i";
    }

    $stmt_warnings = $conn->prepare($sql_warnings);
    if ($stmt_warnings) {
        $stmt_warnings->bind_param($types_warnings, ...$params_warnings);
        $stmt_warnings->execute();
        $warnings_result = $stmt_warnings->get_result();

        $warnings_count = $warnings_result->num_rows;
        while ($row = $warnings_result->fetch_assoc()) {
            $warnings_details[] = [
                'warning_type' => htmlspecialchars($row['warning_type'] ?? ''),
                'student_name' => htmlspecialchars($row['student_name'] ?? ''),
                'student_code' => htmlspecialchars($row['student_code'] ?? ''),
                'description' => htmlspecialchars($row['description'] ?? ''),
                'teacher_name' => htmlspecialchars($row['teacher_name'] ?? 'غير محدد')
            ];
        }
        $stmt_warnings->close();
    } else {
        error_log("Error preparing warnings query: " . $conn->error);
    }


    // 5. Fetch Communication Logs details for the selected date
    $sql_communications = "
        SELECT 
            pc.communication_date, 
            pc.communication_type AS method,
            pc.subject,
            pc.summary AS notes,
            s.name AS student_name, 
            s.student_code,
            u.username AS communicated_by,
            t.name AS teacher_name
        FROM parent_communications pc
        LEFT JOIN students s ON pc.student_id = s.id
        LEFT JOIN users u ON pc.recorded_by_user_id = u.id
        LEFT JOIN classes c ON s.class_id = c.id
        LEFT JOIN teachers t ON c.teacher_id = t.id
        WHERE DATE(pc.communication_date) = ?
    ";
    $params_communications = [$report_date];
    $types_communications = "s";

    if ($filter_student_class_by_teacher_id !== null) {
        $sql_communications .= " AND c.teacher_id = ?";
        $params_communications[] = $filter_student_class_by_teacher_id;
        $types_communications .= "i";
    }
    $sql_communications .= " ORDER BY pc.communication_date ASC";

    $stmt_communications = $conn->prepare($sql_communications);
    if ($stmt_communications === false) {
        error_log("SQL Prepare Error (communications): " . $conn->error);
        $message = "حدث خطأ أثناء تحضير استعلام سجل التواصل.";
        $message_type = "error";
    } else {
        $stmt_communications->bind_param($types_communications, ...$params_communications);
        $stmt_communications->execute();
        $communications_result = $stmt_communications->get_result();

        $communications_count = $communications_result->num_rows;

        while ($row = $communications_result->fetch_assoc()) {
            $communication_details[] = [
                'student_name' => htmlspecialchars($row['student_name'] ?? 'غير محدد'),
                'student_code' => htmlspecialchars($row['student_code'] ?? 'غير محدد'),
                'method'       => htmlspecialchars($row['method'] ?? 'غير محدد'),
                'subject'      => htmlspecialchars($row['subject'] ?? 'لا يوجد موضوع'),
                'notes'        => htmlspecialchars($row['notes'] ?? 'لا يوجد'),
                'communicated_by' => htmlspecialchars($row['communicated_by'] ?? 'غير محدد'),
                'teacher_name' => htmlspecialchars($row['teacher_name'] ?? 'غير محدد')
            ];

            $method_for_summary = htmlspecialchars($row['method'] ?? 'غير محدد');
            if (!isset($communication_summary_by_outcome[$method_for_summary])) {
                $communication_summary_by_outcome[$method_for_summary] = 0;
            }
            $communication_summary_by_outcome[$method_for_summary]++;
        }
        $stmt_communications->close();
    }
    
    if (empty($payments_details) && empty($expenses_details) && $new_students_count == 0 && $warnings_count == 0 && $communications_count == 0) {
        $message = "لا توجد حركات أو أنشطة مسجلة في هذا التاريخ (" . htmlspecialchars($report_date) . ").";
        $message_type = "info";
    }

} else {
    $message = "الرجاء اختيار تاريخ لعرض التقرير اليومي الشامل.";
    $message_type = "info";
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
    <title>التقرير اليومي الشامل - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <style>
        /* Base styles */
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #f0f2f5;
            margin: 0;
            display: flex;
            direction: rtl;
            text-align: right;
            color: #333;
            min-height: 100vh;
            line-height: 1.6;
        }

        .sidebar {
            width: 280px;
            background-color: #2c3e50;
            color: #ecf0f1;
            padding: 25px;
            box-shadow: 6px 0 18px rgba(0, 0, 0, 0.25);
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
            margin-bottom: 40px;
            color: #27ae60;
            font-size: 28px;
            font-weight: 800;
            border-bottom: 2px solid #4a627a;
            padding-bottom: 18px;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.3);
        }

        .sidebar ul {
            list-style: none;
            padding: 0;
        }

        .sidebar ul li {
            margin-bottom: 10px;
        }

        .sidebar ul li a {
            display: block;
            color: #ecf0f1;
            text-decoration: none;
            padding: 15px 22px;
            border-radius: 12px;
            transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease;
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .sidebar ul li a i {
            color: #f39c12;
            font-size: 1.3em;
        }

        .sidebar ul li a:hover, .sidebar ul li a.active {
            background-color: #27ae60;
            color: #ffffff;
            transform: translateX(-8px);
            box-shadow: 0 4px 15px rgba(39, 174, 96, 0.4);
        }

        .sidebar ul li a.active i {
            color: #ffffff;
        }

        .main-content {
            margin-right: 300px;
            padding: 40px;
            flex-grow: 1;
            max-width: calc(100% - 300px);
            box-sizing: border-box;
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
        }

        .header {
            background-color: #ffffff;
            padding: 25px 35px;
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.1);
            margin-bottom: 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid #e0e6ed;
        }

        .header h1 {
            margin: 0;
            color: #2c3e50;
            font-size: 36px;
            font-weight: 800;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
        }

        .user-info {
            font-size: 1.1rem;
            color: #666;
            font-weight: 600;
        }

        .user-info span {
            font-weight: 800;
            color: #27ae60;
        }

        .user-info a {
            margin-right: 25px;
            color: #e74c3c;
            text-decoration: none;
            font-weight: 700;
            transition: color 0.3s ease, transform 0.2s ease;
        }

        .user-info a:hover {
            color: #c0392b;
            transform: translateY(-2px);
        }

        .form-container, .report-container {
            background-color: #ffffff;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
            margin-bottom: 40px;
            border: 2px solid #e0e6ed;
            transition: all 0.3s ease;
        }

        .form-container:hover, .report-container:hover {
            box-shadow: 0 15px 55px rgba(0, 0, 0, 0.22);
        }

        .form-group {
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 0;
            font-weight: 800;
            color: #2c3e50;
            font-size: 1.15rem;
            flex-basis: 150px;
            text-align: left;
        }
        .form-group label::after {
            display: none;
        }

        .form-group input[type="date"] {
            width: 100%;
            padding: 15px 20px;
            border: 1px solid #aebac9;
            border-radius: 12px;
            font-size: 1.05rem;
            background-color: #fcfdfe;
            color: #4a4a4a;
            box-sizing: border-box;
            transition: all 0.3s ease;
            box-shadow: inset 0 1px 3px rgba(0, 0, 0, 0.08);
            flex-grow: 1;
        }

        .form-group input[type="date"]:focus {
            border-color: #3498db;
            box-shadow: 0 0 0 0.25rem rgba(52, 152, 219, 0.25), inset 0 1px 3px rgba(0, 0, 0, 0.1);
            outline: none;
        }

        .btn-submit {
            background: linear-gradient(to right, #27ae60, #218838);
            color: white;
            border: none;
            padding: 16px 35px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 1.2rem;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 8px 25px rgba(39, 174, 96, 0.4);
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }

        .btn-submit:hover {
            background: linear-gradient(to right, #218838, #27ae60);
            transform: translateY(-4px);
            box-shadow: 0 12px 35px rgba(39, 174, 96, 0.55);
        }

        .flash-message {
            padding: 22px;
            margin-bottom: 35px;
            border-radius: 15px;
            font-weight: 700;
            text-align: center;
            font-size: 1.2rem;
            box-shadow: 0 6px 20px rgba(0,0,0,0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            border-left: 8px solid;
        }

        .flash-message i {
            font-size: 1.5em;
        }

        .flash-message.success {
            background-color: #e8f5e9;
            color: #28a745;
            border-color: #28a745;
        }

        .flash-message.error {
            background-color: #ffebee;
            color: #e74c3c;
            border-color: #e74c3c;
        }

        .flash-message.info {
            background-color: #e3f2fd;
            color: #3498db;
            border-color: #3498db;
        }

        /* Report Summary Styles */
        .report-summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
            padding: 20px;
            background-color: #f7f9fc;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid #e0e6ed;
        }

        .summary-item {
            text-align: center;
            padding: 15px;
            border-radius: 10px;
            background-color: #fff;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            border: 1px solid #f0f0f0;
            color: #2c3e50;
            font-weight: 600;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }

        .summary-item strong {
            display: block;
            font-size: 2em;
            margin-top: 10px;
            font-weight: 800;
        }
        .summary-item i {
            font-size: 1.5em;
            margin-bottom: 5px;
            color: #34495e;
        }

        .summary-item.income strong { color: #28a745; }
        .summary-item.expenses strong { color: #dc3545; }
        .summary-item.profit strong { color: #007bff; }
        .summary-item.profit.positive strong { color: #28a745; }
        .summary-item.profit.negative strong { color: #dc3545; }
        .summary-item.new-students strong { color: #6f42c1; }
        .summary-item.warnings strong { color: #ffc107; }
        .summary-item.communications strong { color: #17a2b8; }


        .report-details h3 {
            font-size: 1.5rem;
            color: #2c3e50;
            margin-top: 30px;
            margin-bottom: 20px;
            border-bottom: 1px dashed #ccc;
            padding-bottom: 10px;
        }

        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }

        .report-table th, .report-table td {
            border: 1px solid #e0e6ed;
            padding: 12px 15px;
            text-align: right;
            font-size: 0.95rem;
        }

        .report-table th {
            background-color: #f2f6f9;
            font-weight: bold;
            color: #555;
            text-transform: uppercase;
        }

        .report-table tr:nth-child(even) {
            background-color: #f9fcff;
        }

        .report-table tr:hover {
            background-color: #eef7f9;
        }

        .table-income-row {
            background-color: #e8f5e9 !important;
        }

        .table-expense-row {
            background-color: #ffebee !important;
        }

        /* Communication Outcomes List */
        .communication-outcomes-list {
            list-style: none;
            padding: 0;
            margin-bottom: 20px;
            background-color: #eef7f9;
            border: 1px solid #d0e8ef;
            border-radius: 10px;
            padding: 15px;
        }
        .communication-outcomes-list li {
            padding: 8px 0;
            border-bottom: 1px dashed #dbe9ed;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .communication-outcomes-list li:last-child {
            border-bottom: none;
        }
        .communication-outcomes-list li span:first-child {
            font-weight: bold;
            color: #2d6b7c;
        }
        .communication-outcomes-list li span:last-child {
            font-weight: bold;
            color: #1a4f5c;
            font-size: 1.1em;
        }

        /* New Students Breakdown Tables */
        .breakdown-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            margin-bottom: 25px;
        }
        .breakdown-table th, .breakdown-table td {
            border: 1px solid #e0e6ed;
            padding: 10px 12px;
            text-align: center;
            font-size: 0.9rem;
        }
        .breakdown-table th {
            background-color: #f2f6f9;
            font-weight: bold;
            color: #555;
        }
        .breakdown-table td {
            background-color: #fcfdfe;
        }
        .breakdown-table tr:nth-child(even) {
            background-color: #f9fcff;
        }
        .breakdown-table .total-row {
            font-weight: bold;
            background-color: #e6f7ff !important;
        }

        /* Warnings & Communications Details Tables */
        .details-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            margin-bottom: 25px;
        }
        .details-table th, .details-table td {
            border: 1px solid #e0e6ed;
            padding: 10px 12px;
            text-align: right;
            font-size: 0.9rem;
        }
        .details-table th {
            background-color: #f2f6f9;
            font-weight: bold;
            color: #555;
        }
        .details-table tr:nth-child(even) {
            background-color: #f9fcff;
        }

        /* --- Print Styles --- */
        @media print {
            body {
                background-color: #fff;
                margin: 0;
                padding: 0;
                display: block;
                direction: rtl;
                text-align: right;
                color: #000;
            }

            .sidebar, .header, .form-container, .flash-message, .btn-print, .user-info, footer {
                display: none !important;
            }

            .main-content {
                margin: 0;
                padding: 15mm;
                max-width: 100%;
                box-shadow: none;
                border: none;
                display: block;
            }

            .report-container {
                padding: 0;
                box-shadow: none;
                border: none;
                margin-bottom: 0;
            }

            .report-summary-grid {
                display: block;
                padding: 10px;
                background-color: #fff;
                border: 1px solid #ccc;
                box-shadow: none;
                gap: 0;
            }

            .summary-item {
                border-bottom: 1px dashed #eee;
                margin: 0;
                padding: 10px 0;
                box-shadow: none;
                border: none;
                align-items: flex-start;
            }
            .summary-item:last-child {
                border-bottom: none;
            }
            .summary-item strong {
                font-size: 1.5em;
                margin-top: 5px;
            }
            .summary-item i {
                display: none;
            }

            .report-details h3 {
                border-bottom: 2px solid #ccc;
                margin-top: 20px;
                margin-bottom: 15px;
                padding-bottom: 8px;
            }

            .report-table, .breakdown-table, .details-table {
                page-break-inside: avoid;
                width: 100%;
                margin-bottom: 20px;
            }

            .report-table th, .report-table td,
            .breakdown-table th, .breakdown-table td,
            .details-table th, .details-table td {
                border: 1px solid #ddd;
                padding: 8px 10px;
                font-size: 0.8rem;
            }

            .report-table th {
                background-color: #f2f2f2 !important;
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
            }

            .report-table tr:nth-child(even) {
                background-color: #f8f8f8 !important;
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
            }

            .communication-outcomes-list {
                background-color: #fff;
                border: 1px solid #ccc;
                box-shadow: none;
                padding: 10px;
            }
            .communication-outcomes-list li {
                padding: 5px 0;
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
            <li><a href="leaderboard.php"><i class="fas fa-trophy"></i> جدول الترتيب</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> الإشعارات</a></li>
            <li><a href="ai_assistant.php"><i class="fas fa-magic"></i> المساعد الذكي</a></li>
            <li><a href="print_student_cards.php"><i class="fas fa-id-card"></i> طباعة أكواد الطلاب</a></li>
            <li><a href="add_warning.php"><i class="fas fa-exclamation-triangle"></i> إضافة ملاحظة/إنذار</a></li>
            <li><a href="add_communication.php"><i class="fas fa-comments"></i> سجل تواصل ولي الأمر</a></li>
            <li><a href="manage_recitations.php"><i class="fas fa-book-reader"></i> إدارة التسميعات</a></li>
            <li><a href="add_edit_recitation.php"><i class="fas fa-plus-square"></i> إضافة تسميعة جديدة</a></li>
            <li><a href="correct_recitation.php"><i class="fas fa-check-double"></i> تصحيح التسميعات</a></li>
            <li><a href="daily_financial_report.php"><i class="fas fa-file-invoice-dollar"></i> تقرير مالي يومي</a></li>
            <li><a href="daily_comprehensive_report.php" class="active"><i class="fas fa-chart-pie"></i> تقرير يومي شامل</a></li> 

            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout_processing.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>التقرير اليومي الشامل</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars($is_admin ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="flash-message <?php echo htmlspecialchars($message_type); ?>">
                <?php
                if ($message_type == 'success') echo '<i class="fas fa-check-circle"></i>';
                else if ($message_type == 'error') echo '<i class="fas fa-times-circle"></i>';
                else echo '<i class="fas fa-info-circle"></i>';
                ?>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="form-container">
            <h3 style="text-align: center; margin-bottom: 20px; color: #2c3e50;">اختر تاريخ التقرير</h3>
            <form action="" method="POST" class="initial-form">
                <div class="form-group">
                    <label for="report_date">التاريخ:</label>
                    <input type="date" id="report_date" name="report_date" value="<?php echo htmlspecialchars($report_date); ?>" required>
                </div>
                <button type="submit" class="btn-submit w-full"><i class="fas fa-file-alt"></i> عرض التقرير</button>
            </form>
        </div>

        <?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($total_payments > 0 || $total_expenses > 0 || $new_students_count > 0 || $warnings_count > 0 || $communications_count > 0)): ?>
            <div class="report-container">
                <h2 style="text-align: center; margin-bottom: 30px; color: #2c3e50;">التقرير الشامل ليوم <?php echo htmlspecialchars($report_date); ?></h2>
                
                <div class="report-summary-grid">
                    <div class="summary-item income">
                        <i class="fas fa-plus-circle"></i>
                        إجمالي المتحصلات
                        <strong><?php echo number_format($total_payments, 2); ?> ج.م</strong>
                    </div>
                    <div class="summary-item expenses">
                        <i class="fas fa-minus-circle"></i>
                        إجمالي المصروفات
                        <strong><?php echo number_format($total_expenses, 2); ?> ج.م</strong>
                    </div>
                    <div class="summary-item profit <?php echo $net_profit >= 0 ? 'positive' : 'negative'; ?>">
                        <i class="fas fa-chart-line"></i>
                        صافي الربح
                        <strong><?php echo number_format($net_profit, 2); ?> ج.م</strong>
                    </div>
                    <div class="summary-item new-students">
                        <i class="fas fa-user-plus"></i>
                        طلاب جدد
                        <strong><?php echo $new_students_count; ?></strong>
                    </div>
                    <div class="summary-item warnings">
                        <i class="fas fa-exclamation-triangle"></i>
                        إنذارات مسجلة
                        <strong><?php echo $warnings_count; ?></strong>
                    </div>
                    <div class="summary-item communications">
                        <i class="fas fa-comments"></i>
                        تواصل مع أولياء الأمور
                        <strong><?php echo $communications_count; ?></strong>
                    </div>
                </div>

                <div class="report-details">
                    <h3>تفاصيل المتحصلات <i class="fas fa-cash-register"></i></h3>
                    <?php if (!empty($payments_details)): ?>
                        <table class="report-table">
                            <thead>
                                <tr>
                                    <th>النوع</th>
                                    <th>المبلغ (ج.م)</th>
                                    <th>الطالب</th>
                                    <th>المعلم المسؤول</th> <th>الوصف</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payments_details as $payment): ?>
                                    <tr class="table-income-row">
                                        <td><?php echo htmlspecialchars($payment['type']); ?></td>
                                        <td><?php echo number_format($payment['amount'], 2); ?></td>
                                        <td><?php echo htmlspecialchars($payment['student_name'] . ' (' . $payment['student_code'] . ')'); ?></td>
                                        <td><?php echo htmlspecialchars($payment['teacher_name']); ?></td> <td><?php echo empty($payment['notes']) ? 'لا يوجد' : htmlspecialchars($payment['notes']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>لا توجد متحصلات مسجلة في هذا التاريخ.</p>
                    <?php endif; ?>

                    <h3>تفاصيل المصروفات <i class="fas fa-money-bill-wave"></i></h3>
                    <?php if (!empty($expenses_details)): ?>
                        <table class="report-table">
                            <thead>
                                <tr>
                                    <th>النوع</th>
                                    <th>المبلغ (ج.م)</th>
                                    <th>الوصف</th>
                                    <th>ملاحظات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($expenses_details as $expense): ?>
                                    <tr class="table-expense-row">
                                        <td><?php echo htmlspecialchars($expense['type']); ?></td>
                                        <td><?php echo number_format($expense['amount'], 2); ?></td>
                                        <td><?php echo htmlspecialchars($expense['description']); ?></td>
                                        <td><?php echo empty($expense['notes']) ? 'لا يوجد' : htmlspecialchars($expense['notes']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>لا توجد مصروفات مسجلة في هذا التاريخ.</p>
                    <?php endif; ?>

                    <h3>الطلاب الجدد <i class="fas fa-user-plus"></i></h3>
                    <?php if ($new_students_count > 0): ?>
                        <p>إجمالي عدد الطلاب الجدد: <strong><?php echo $new_students_count; ?></strong></p>
                        <h4>توزيع حسب الجنس:</h4>
                        <table class="breakdown-table">
                            <thead>
                                <tr>
                                    <th>الجنس</th>
                                    <th>العدد</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($new_students_by_gender as $gender => $count): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($gender); ?></td>
                                        <td><?php echo $count; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <h4>توزيع حسب المجموعة:</h4>
                        <table class="breakdown-table">
                            <thead>
                                <tr>
                                    <th>المجموعة</th>
                                    <th>إجمالي</th>
                                    <th>ذكور</th>
                                    <th>إناث</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($new_students_by_class as $class_name => $data): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($class_name); ?></td>
                                        <td><?php echo $data['total']; ?></td>
                                        <td><?php echo $data['ذكر'] ?? 0; ?></td>
                                        <td><?php echo $data['أنثى'] ?? 0; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr class="total-row">
                                    <td>الإجمالي الكلي</td>
                                    <td><?php echo $new_students_count; ?></td>
                                    <td><?php echo $new_students_by_gender['ذكر'] ?? 0; ?></td>
                                    <td><?php echo $new_students_by_gender['أنثى'] ?? 0; ?></td>
                                </tr>
                            </tfoot>
                        </table>
                        <h4>تفاصيل الطلاب الجدد:</h4> <table class="details-table">
                            <thead>
                                <tr>
                                    <th>اسم الطالب</th>
                                    <th>كود الطالب</th>
                                    <th>الجنس</th>
                                    <th>المجموعة</th>
                                    <th>المعلم المسؤول</th> </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($new_students_full_details as $student): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($student['student_name']); ?></td>
                                        <td><?php echo htmlspecialchars($student['student_code']); ?></td>
                                        <td><?php echo htmlspecialchars($student['gender']); ?></td>
                                        <td><?php echo htmlspecialchars($student['class_name']); ?></td>
                                        <td><?php echo htmlspecialchars($student['teacher_name']); ?></td> </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>لم يتم تسجيل طلاب جدد في هذا التاريخ.</p>
                    <?php endif; ?>

                    <h3>تفاصيل الإنذارات والملاحظات <i class="fas fa-exclamation-triangle"></i></h3>
                    <?php if ($warnings_count > 0): ?>
                        <p>إجمالي عدد الإنذارات/الملاحظات المسجلة: <strong><?php echo $warnings_count; ?></strong></p>
                        <table class="details-table">
                            <thead>
                                <tr>
                                    <th>النوع</th>
                                    <th>اسم الطالب</th>
                                    <th>كود الطالب</th>
                                    <th>المعلم المسؤول</th> <th>الملاحظات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($warnings_details as $warning): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($warning['warning_type']); ?></td>
                                        <td><?php echo htmlspecialchars($warning['student_name']); ?></td>
                                        <td><?php echo htmlspecialchars($warning['student_code']); ?></td>
                                        <td><?php echo htmlspecialchars($warning['teacher_name']); ?></td> <td><?php echo empty($warning['description']) ? 'لا يوجد' : htmlspecialchars($warning['description']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>لم يتم تسجيل أي إنذارات/ملاحظات في هذا التاريخ.</p>
                    <?php endif; ?>

                    <h3>تفاصيل تواصل أولياء الأمور <i class="fas fa-comments"></i></h3>
                    <?php if ($communications_count > 0): ?>
                        <ul class="communication-outcomes-list">
                            <li><span>إجمالي عدد مرات التواصل:</span> <span><?php echo $communications_count; ?></span></li>
                            <?php 
                                ksort($communication_summary_by_outcome); 
                                foreach ($communication_summary_by_outcome as $outcome => $count): 
                            ?>
                                <li><span><?php echo htmlspecialchars($outcome); ?>:</span> <span><?php echo $count; ?></span></li>
                            <?php endforeach; ?>
                        </ul>

                        <h4>سجل التواصل:</h4>
                        <table class="details-table">
                            <thead>
                                <tr>
                                    <th>اسم الطالب</th>
                                    <th>كود الطالب</th>
                                    <th>طريقة التواصل</th>
                                    <th>الموضوع</th>
                                    <th>الملاحظات</th>
                                    <th>تم التواصل بواسطة</th>
                                    <th>المعلم المسؤول</th> </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($communication_details as $comm): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($comm['student_name'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($comm['student_code'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($comm['method'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($comm['subject'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($comm['notes'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($comm['communicated_by'] ?? ''); ?></td>
                                        <td><?php echo htmlspecialchars($comm['teacher_name'] ?? ''); ?></td> </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>لم يتم تسجيل أي تواصل مع أولياء الأمور في هذا التاريخ.</p>
                    <?php endif; ?>
                </div>

                <button onclick="window.print()" class="btn-submit w-full mt-8 btn-print">
                    <i class="fas fa-print"></i> طباعة التقرير الشامل
                </button>
            </div>
        <?php endif; ?>

        <?php include 'footer.php'; ?>
    </div>
</body>
</html>