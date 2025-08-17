<?php
session_start();
require_once __DIR__ . '/db_config.php'; // تأكد من أن هذا المسار صحيح لملف الاتصال بقاعدة البيانات
require_once __DIR__ . '/functions.php'; // Ensure functions.php is included for role checks, sanitizeInput, logActivity, etc.


// التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$student_id = null;
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $student_id = (int)$_GET['id'];
} else {
    header("Location: students.php"); // توجيه لصفحة قائمة الطلاب
    exit();
}

$student_data = null;
$student_invoices = []; // NEW: Will hold all invoices for the student
$student_grades = [];
$student_attendance_summary = [];
$student_warnings = [];
$parent_communications = [];
$student_avg_grade = 'N/A';
$student_homework = [];


try {
    // 1. جلب البيانات الأساسية للطالب، بما في ذلك اسم المعلم من جدول teachers
    $stmt_student = $conn->prepare("SELECT s.*, c.class_name, c.class_code, t.name AS teacher_name
                                     FROM students s
                                     LEFT JOIN classes c ON s.class_id = c.id
                                     LEFT JOIN teachers t ON s.teacher_id = t.id
                                     WHERE s.id = ?");
    $stmt_student->bind_param("i", $student_id);
    $stmt_student->execute();
    $result_student = $stmt_student->get_result();
    if ($result_student->num_rows > 0) {
        $student_data = $result_student->fetch_assoc();
    }
    $stmt_student->close();

    // إذا لم يتم العثور على الطالب
    if (!$student_data) {
        header("Location: students.php?error=student_not_found");
        exit();
    }

    // 2. NEW: جلب جميع فواتير الطالب والمدفوعات المرتبطة بها
    $sql_invoices = "SELECT i.*, p.amount AS paid_amount, p.payment_date, p.payment_method, p.description AS payment_description
                     FROM invoices i
                     LEFT JOIN payments p ON i.payment_id = p.id
                     WHERE i.student_id = ?
                     ORDER BY i.due_date DESC";
    $stmt_invoices = $conn->prepare($sql_invoices);
    $stmt_invoices->bind_param("i", $student_id);
    $stmt_invoices->execute();
    $result_invoices = $stmt_invoices->get_result();
    while ($row = $result_invoices->fetch_assoc()) {
        $student_invoices[] = $row;
    }
    $stmt_invoices->close();

    // 3. درجات الطالب
    $stmt_grades = $conn->prepare("SELECT exam_name, grade, max_grade, grade_date, notes FROM grades WHERE student_id = ? ORDER BY grade_date DESC");
    $stmt_grades->bind_param("i", $student_id);
    $stmt_grades->execute();
    $result_grades = $stmt_grades->get_result();
    while ($row = $result_grades->fetch_assoc()) {
        $student_grades[] = $row;
    }
    $stmt_grades->close();

    // حساب متوسط الدرجات الكلي للطالب
    $total_grade_sum = 0;
    $total_max_grade_sum = 0;
    foreach ($student_grades as $grade_entry) {
        $total_grade_sum += $grade_entry['grade'];
        $total_max_grade_sum += $grade_entry['max_grade'];
    }
    $student_avg_grade = ($total_max_grade_sum > 0) ? number_format(($total_grade_sum / $total_max_grade_sum) * 100, 2) : 'N/A';

    // 4. ملخص حضور الطالب
    $stmt_attendance = $conn->prepare("SELECT status, COUNT(*) as count FROM attendance WHERE student_id = ? GROUP BY status");
    $stmt_attendance->bind_param("i", $student_id);
    $stmt_attendance->execute();
    $result_attendance = $stmt_attendance->get_result();
    $attendance_counts = ['present' => 0, 'absent' => 0, 'late' => 0];
    while ($row = $result_attendance->fetch_assoc()) {
        $attendance_counts[$row['status']] = $row['count'];
    }
    $stmt_attendance->close();

    $total_recorded_sessions = array_sum($attendance_counts);
    $attendance_percentage = ($total_recorded_sessions > 0) ? number_format(($attendance_counts['present'] / $total_recorded_sessions) * 100, 2) . '%' : '0%';

    $student_attendance_summary = [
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
        LEFT JOIN sessions s ON a.session_id = s.id
        LEFT JOIN classes c ON s.class_id = c.id
        LEFT JOIN teachers t ON c.teacher_id = t.id
        WHERE a.student_id = ?
        ORDER BY a.attendance_date DESC, s.start_time DESC
    ";
    $stmt_detailed_attendance = $conn->prepare($sql_detailed_attendance);
    $stmt_detailed_attendance->bind_param("i", $student_id);
    $stmt_detailed_attendance->execute();
    $result_detailed_attendance = $stmt_detailed_attendance->get_result();
    $student_data['detailed_attendance'] = [];
    while ($row = $result_detailed_attendance->fetch_assoc()) {
        $student_data['detailed_attendance'][] = $row;
    }
    $stmt_detailed_attendance->close();

    // 6. جلب الإنذارات والملاحظات
    $sql_warnings = "
        SELECT sw.warning_type, sw.description, sw.warning_date, sw.resolved_status, sw.issued_by, t.name AS student_teacher_name
        FROM student_warnings sw
        LEFT JOIN students st ON sw.student_id = st.id
        LEFT JOIN teachers t ON st.teacher_id = t.id
        WHERE sw.student_id = ?
        ORDER BY sw.warning_date DESC
    ";
    $stmt_warnings = $conn->prepare($sql_warnings);
    $stmt_warnings->bind_param("i", $student_id);
    $stmt_warnings->execute();
    $result_warnings = $stmt_warnings->get_result();
    while ($row = $result_warnings->fetch_assoc()) {
        $student_warnings[] = $row;
    }
    $stmt_warnings->close();

    // 7. جلب سجل التواصل مع ولي الأمر
    $sql_communications = "
        SELECT p.communication_date, p.communication_type, p.subject, p.summary, p.communicated_by, t.name AS student_teacher_name
        FROM parent_communications p
        LEFT JOIN students st ON p.student_id = st.id
        LEFT JOIN teachers t ON st.teacher_id = t.id
        WHERE p.student_id = ?
        ORDER BY p.communication_date DESC
    ";
    $stmt_communications = $conn->prepare($sql_communications);
    $stmt_communications->bind_param("i", $student_id);
    $stmt_communications->execute();
    $result_communications = $stmt_communications->get_result();
    while ($row = $result_communications->fetch_assoc()) {
        $parent_communications[] = $row;
    }
    $stmt_communications->close();

    // 8. جلب الواجبات المنزلية
    $sql_homework = "
        SELECT
            ha.id AS homework_id, ha.subject, ha.homework_text, ha.assignment_date, ha.due_date,
            shs.status AS submission_status, shs.submission_date, shs.notes AS submission_notes,
            shs.points_awarded, t.name AS teacher_name
        FROM homework_assignments ha
        LEFT JOIN student_homework_submissions shs ON ha.id = shs.homework_id AND shs.student_id = ?
        LEFT JOIN classes c ON ha.class_id = c.id
        LEFT JOIN teachers t ON ha.teacher_id = t.id
        WHERE ha.teacher_id = (SELECT teacher_id FROM students WHERE id = ?)
        ORDER BY ha.assignment_date DESC
    ";
    $stmt_homework = $conn->prepare($sql_homework);
    $stmt_homework->bind_param("ii", $student_id, $student_id);
    $stmt_homework->execute();
    $result_homework = $stmt_homework->get_result();
    while ($row = $result_homework->fetch_assoc()) {
        $student_homework[] = $row;
    }
    $stmt_homework->close();
    
} catch (Exception $e) {
    error_log("Error fetching student profile data: " . $e->getMessage());
    die("حدث خطأ أثناء جلب بيانات الطالب.");
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ملف الطالب: <?php echo htmlspecialchars($student_data['name']); ?> - السكرتير الذكي</title>
    <link rel="stylesheet" href="css_local/tailwind.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="css_local/cairo_font.css">
    <style>
        /* الأنماط الأساسية المتبقية التي قد لا تكون فئات Tailwind مباشرة */
        body {
            font-family: 'Cairo', sans-serif; /* يجب تضمين الخط */
            /* بقية أنماط body سيتم التحكم بها بفئات Tailwind */
        }
        /* تأثير النقاط للخلفية في رأس التقرير */
        .report-header-main::before {
            content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 100%;
            background: url('data:image/svg+xml;utf8,<svg width="100" height="100" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg"><circle cx="10" cy="10" r="2" fill="rgba(255,255,255,0.1)"/><circle cx="50" cy="50" r="2" fill="rgba(255,255,255,0.1)"/><circle cx="90" cy="90" r="2" fill="rgba(255,255,255,0.1)"/><circle cx="90" cy="10" r="2" fill="rgba(255,255,255,0.1)"/><circle cx="10" cy="90" r="2" fill="rgba(255,255,255,0.1)"/></svg>') repeat;
            opacity: 0.8; z-index: 1;
        }
        /* تأثير الزاوية المزخرفة في بطاقات الأقسام */
        .section-card::before {
            content: ''; position: absolute; top: 0; right: 0; width: 0; height: 0;
            border-top: 35px solid #4CAF50; /* أخضر */
            border-left: 35px solid transparent; z-index: 2;
        }

        /* أنماط خاصة بالطباعة (يفضل الاحتفاظ بها هنا لسهولة التحكم) */
        @media print {
            body {
                background-color: #fff !important; color: #000 !important; margin: 0 !important; padding: 0 !important;
                display: block !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important;
                font-family: 'Cairo', sans-serif !important; font-size: 10pt !important; line-height: 1.3 !important;
            }
            .no-print, .sidebar, .header, .footer { display: none !important; }
            .container { max-width: 100% !important; margin: 0 !important; padding: 0 !important; }
            .main-content { margin: 0 !important; padding: 15px !important; width: 100% !important; box-shadow: none !important; border: none !important; }
            .report-header-main {
                box-shadow: none !important; border: none !important; border-radius: 0 !important;
                background: #f0f0f0 !important; color: #000 !important;
                padding: 15px 25px !important; margin-bottom: 20px !important;
            }
            .report-header-main h2 {
                font-size: 1.8rem !important; text-shadow: none !important; letter-spacing: normal !important;
            }
            .report-header-main::before { display: none !important; }

            .section-card {
                box-shadow: none !important; border: 1px solid #ccc !important;
                background-color: #fff !important; color: #000 !important;
                margin-bottom: 15px !important; padding: 15px !important;
                position: static !important; border-radius: 5px !important;
            }
            .section-card::before { display: none !important; }
            .section-card h3 {
                font-size: 1.2rem !important; margin-bottom: 10px !important; padding-bottom: 5px !important;
                border-bottom: 1px solid #ddd !important; color: #000 !important;
            }
            .section-card h3 i { color: #000 !important; font-size: 1.1rem !important; }
            .section-card p, .report-table th, .report-table td, .summary-item {
                font-size: 0.9rem !important; line-height: 1.3 !important;
            }
            .section-card p strong { color: #333 !important; }
            .summary-grid { display: block !important; gap: 0 !important; margin-top: 10px !important; margin-bottom: 10px !important; }
            .summary-item {
                box-shadow: none !important; border: 1px solid #e0e0e0 !important;
                background-color: #f8f8f8 !important; color: #000 !important;
                margin-bottom: 5px !important; padding: 10px !important; border-radius: 5px !important;
                text-align: right !important;
            }
            .summary-item .value {
                font-size: 1.1rem !important; color: #333 !important; display: inline-block; margin-top: 0 !important; margin-right: 5px;
            }
            .summary-item i { color: #666 !important; font-size: 1.5em !important; margin-left: 5px !important; }

            .fees-status.paid { color: #008000 !important; }
            .fees-status.unpaid { color: #FF0000 !important; }

            .report-table { box-shadow: none !important; border: 1px solid #ccc !important; margin-top: 15px !important; }
            .report-table th, .report-table td {
                padding: 8px !important; border-color: #ccc !important; background-color: #f8f8f8 !important; color: #000 !important;
            }
            .report-table th { background-color: #eee !important; border-bottom: 1px solid #ccc !important; }
            .report-table tr:nth-child(even) { background-color: #e8e8e8 !important; }
            .no-data {
                box-shadow: none !important; border: 1px solid #ccc !important;
                padding: 15px !important; font-size: 1rem !important;
            }
            .detail-item strong { min-width: 80px !important; }

            .section-card, .report-table { page-break-inside: avoid; }
            @page { margin: 0.25in; }
        }
    </style>
</head>
<body class="bg-gray-100 text-gray-800 dark:bg-gray-900 dark:text-gray-100">
    <div class="container mx-auto p-4 md:p-6 lg:p-8">
        <div class="flex items-center justify-between mb-6 print:hidden">
            <h1 class="text-3xl font-extrabold text-gray-800 dark:text-gray-100">
                ملف الطالب: <?php echo htmlspecialchars($student_data['name']); ?>
            </h1>
            <a href="students.php" class="bg-gray-500 hover:bg-gray-600 text-white font-bold py-2 px-4 rounded-lg flex items-center transition duration-200">
                <i class="fas fa-arrow-right-from-bracket ml-2"></i> العودة لقائمة الطلاب
            </a>
        </div>

        <div class="bg-white dark:bg-gray-800 shadow-lg rounded-xl p-6 mb-8 hover:shadow-xl transition-shadow duration-300">
            <h2 class="text-2xl md:text-3xl font-bold text-gray-800 dark:text-gray-100 mb-5 pb-3 border-b-2 border-gray-200 dark:border-gray-700 flex items-center gap-3">
                <i class="fas fa-id-card text-blue-500"></i> البيانات الأساسية
            </h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-y-4 gap-x-6">
                <div class="flex items-center text-gray-700 dark:text-gray-300 text-lg">
                    <strong class="text-gray-900 dark:text-gray-100 ml-2 min-w-[120px] font-semibold">الاسم:</strong> <span><?php echo htmlspecialchars($student_data['name']); ?></span>
                </div>
                <div class="flex items-center text-gray-700 dark:text-gray-300 text-lg">
                    <strong class="text-gray-900 dark:text-gray-100 ml-2 min-w-[120px] font-semibold">الكود:</strong> <span><?php echo htmlspecialchars($student_data['student_code']); ?></span>
                </div>
                <div class="flex items-center text-gray-700 dark:text-gray-300 text-lg">
                    <strong class="text-gray-900 dark:text-gray-100 ml-2 min-w-[120px] font-semibold">المجموعة الحالية:</strong> <span><?php echo htmlspecialchars($student_data['class_name'] ?? 'غير محدد'); ?></span>
                </div>
                <div class="flex items-center text-gray-700 dark:text-gray-300 text-lg">
                    <strong class="text-gray-900 dark:text-gray-100 ml-2 min-w-[120px] font-semibold">رقم الهاتف:</strong> <span><?php echo htmlspecialchars($student_data['phone']); ?></span>
                </div>
                <div class="flex items-center text-gray-700 dark:text-gray-300 text-lg">
                    <strong class="text-gray-900 dark:text-gray-100 ml-2 min-w-[120px] font-semibold">هاتف ولي الأمر:</strong> <span><?php echo htmlspecialchars($student_data['parent_phone_number']); ?></span>
                </div>
                <div class="flex items-center text-gray-700 dark:text-gray-300 text-lg">
                    <strong class="text-gray-900 dark:text-gray-100 ml-2 min-w-[120px] font-semibold">العنوان:</strong> <span><?php echo htmlspecialchars($student_data['address']); ?></span>
                </div>
                <div class="flex items-center text-gray-700 dark:text-gray-300 text-lg">
                    <strong class="text-gray-900 dark:text-gray-100 ml-2 min-w-[120px] font-semibold">المعلم المسؤول:</strong> <span><?php echo htmlspecialchars($student_data['teacher_name'] ?? 'غير محدد'); ?></span>
                </div>
                <div class="flex items-center text-gray-700 dark:text-gray-300 text-lg">
                    <strong class="text-gray-900 dark:text-gray-100 ml-2 min-w-[120px] font-semibold">تاريخ الانضمام:</strong> <span><?php echo htmlspecialchars(date('Y-m-d', strtotime($student_data['created_at']))); ?></span>
                </div>
            </div>
        </div>

        <div class="bg-white dark:bg-gray-800 shadow-lg rounded-xl p-6 mb-8 hover:shadow-xl transition-shadow duration-300">
            <h2 class="text-2xl md:text-3xl font-bold text-gray-800 dark:text-gray-100 mb-5 pb-3 border-b-2 border-gray-200 dark:border-gray-700 flex items-center gap-3">
                <i class="fas fa-money-bill-wave text-green-500"></i> الرسوم والفواتير
            </h2>
            <?php
                $total_paid_amount = 0;
                $total_due_amount = 0;
                $unpaid_invoices = [];
                $paid_invoices = [];
                foreach ($student_invoices as $invoice) {
                    if ($invoice['status'] === 'paid') {
                        $total_paid_amount += $invoice['paid_amount'];
                        $paid_invoices[] = $invoice;
                    } elseif ($invoice['status'] === 'pending' || $invoice['status'] === 'overdue') {
                        $total_due_amount += $invoice['amount_due'];
                        $unpaid_invoices[] = $invoice;
                    }
                }
            ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-y-4 gap-x-6">
                <div class="flex items-center text-gray-700 dark:text-gray-300 text-lg">
                    <strong class="text-gray-900 dark:text-gray-100 ml-2 min-w-[120px] font-semibold">إجمالي الرسوم المستحقة:</strong> <span><?php echo number_format($total_due_amount, 2); ?> جنيه</span>
                </div>
                <div class="flex items-center text-gray-700 dark:text-gray-300 text-lg">
                    <strong class="text-gray-900 dark:text-gray-100 ml-2 min-w-[120px] font-semibold">إجمالي المدفوع:</strong> <span><?php echo number_format($total_paid_amount, 2); ?> جنيه</span>
                </div>
                <div class="flex items-center text-gray-700 dark:text-gray-300 text-lg">
                    <strong class="text-gray-900 dark:text-gray-100 ml-2 min-w-[120px] font-semibold">حالة الدفع:</strong>
                    <?php if ($total_due_amount > 0): ?>
                        <span class="bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300 px-3 py-1 rounded-full text-base font-medium flex items-center gap-1"><i class="fas fa-times-circle ml-1"></i> مطلوب دفع</span>
                    <?php else: ?>
                        <span class="bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300 px-3 py-1 rounded-full text-base font-medium flex items-center gap-1"><i class="fas fa-check-circle ml-1"></i> لا توجد مستحقات</span>
                    <?php endif; ?>
                </div>
            </div>
            <p class="mt-4 text-gray-600 dark:text-gray-300 text-sm">
                لعرض سجل الدفعات التفصيلي، يرجى مراجعة <a href="payments.php?student_id=<?php echo $student_data['id']; ?>" class="text-blue-500 hover:underline">صفحة المتحصلات</a>.
            </p>
        </div>
        
        <div class="bg-white dark:bg-gray-800 shadow-lg rounded-xl p-6 mb-8 hover:shadow-xl transition-shadow duration-300">
            <h3 class="text-2xl md:text-3xl font-bold text-gray-800 dark:text-gray-100 mb-5 pb-3 border-b-2 border-gray-200 dark:border-gray-700 flex items-center gap-3">
                <i class="fas fa-file-invoice text-yellow-500"></i> كشف الفواتير والمدفوعات
            </h3>
            <?php if (!empty($student_invoices)): ?>
            <div class="overflow-x-auto">
                <table class="min-w-full leading-normal bg-white dark:bg-gray-800 rounded-lg overflow-hidden">
                    <thead>
                        <tr class="bg-gray-100 dark:bg-gray-700">
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                تاريخ الاستحقاق
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                المبلغ المستحق
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                حالة الفاتورة
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                تاريخ الدفع
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                طريقة الدفع
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($student_invoices as $invoice): ?>
                        <tr class="border-b border-gray-200 dark:border-gray-700 last:border-b-0">
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($invoice['due_date']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo number_format($invoice['amount_due'], 2); ?> جنيه</td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap">
                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?php echo ($invoice['status'] == 'paid') ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?> dark:<?php echo ($invoice['status'] == 'paid') ? 'bg-green-900 text-green-200' : 'bg-red-900 text-red-200'; ?>">
                                    <?php
                                    switch ($invoice['status']) {
                                        case 'paid': echo 'مدفوعة'; break;
                                        case 'pending': echo 'قيد الانتظار'; break;
                                        case 'overdue': echo 'متأخرة'; break;
                                        default: echo 'غير معروف'; break;
                                    }
                                    ?>
                                </span>
                            </td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap">
                                <?php echo htmlspecialchars($invoice['payment_date'] ?? 'غير محدد'); ?>
                            </td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap">
                                <?php echo htmlspecialchars($invoice['payment_method'] ?? 'غير محدد'); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <p class="text-center text-lg text-gray-600 dark:text-gray-400 p-4">لا توجد فواتير مسجلة لهذا الطالب.</p>
            <?php endif; ?>
        </div>
        
        <div class="bg-white dark:bg-gray-800 shadow-lg rounded-xl p-6 mb-8 hover:shadow-xl transition-shadow duration-300">
            <h3 class="text-2xl md:text-3xl font-bold text-gray-800 dark:text-gray-100 mb-5 pb-3 border-b-2 border-gray-200 dark:border-gray-700 flex items-center gap-3">
                <i class="fas fa-graduation-cap text-yellow-500"></i> سجل الدرجات
            </h3>
            <?php if (!empty($student_grades)): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
                <div class="bg-purple-100 dark:bg-purple-900 text-purple-800 dark:text-purple-200 p-5 rounded-lg text-center font-semibold shadow-md flex flex-col items-center justify-center">
                    <i class="fas fa-chart-line text-4xl mb-2"></i> متوسط درجات الطالب الكلي: <div class="text-4xl font-extrabold mt-2"><?php echo $student_avg_grade; ?>%</div>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full leading-normal bg-white dark:bg-gray-800 rounded-lg overflow-hidden">
                    <thead>
                        <tr class="bg-gray-100 dark:bg-gray-700">
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                اسم الامتحان
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                الدرجة
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                الدرجة الكلية
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                النسبة المئوية
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                تاريخ الامتحان
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                ملاحظات
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($student_grades as $grade): ?>
                        <tr class="border-b border-gray-200 dark:border-gray-700 last:border-b-0">
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($grade['exam_name']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo number_format($grade['grade'], 2); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo number_format($grade['max_grade'], 2); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php
                                if ($grade['max_grade'] > 0) {
                                    echo number_format(($grade['grade'] / $grade['max_grade']) * 100, 2) . '%';
                                } else {
                                    echo 'N/A';
                                }
                            ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($grade['grade_date']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200"><?php echo htmlspecialchars($grade['notes']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <p class="text-center text-lg text-gray-600 dark:text-gray-400 p-4">لا توجد درجات مسجلة لهذا الطالب.</p>
            <?php endif; ?>
        </div>

        <div class="bg-white dark:bg-gray-800 shadow-lg rounded-xl p-6 mb-8 hover:shadow-xl transition-shadow duration-300">
            <h3 class="text-2xl md:text-3xl font-bold text-gray-800 dark:text-gray-100 mb-5 pb-3 border-b-2 border-gray-200 dark:border-gray-700 flex items-center gap-3">
                <i class="fas fa-clipboard-list text-yellow-500"></i> ملخص الحضور والغياب
            </h3>
            <?php if (!empty($student_attendance_summary) && $student_attendance_summary['total_sessions'] > 0): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
                <div class="bg-green-100 dark:bg-green-900 text-green-800 dark:text-green-200 p-5 rounded-lg text-center font-semibold shadow-md flex flex-col items-center justify-center">
                    <i class="fas fa-calendar-check text-4xl mb-2"></i> إجمالي الحصص المسجلة: <div class="text-4xl font-extrabold mt-2"><?php echo $student_attendance_summary['total_sessions']; ?></div>
                </div>
                <div class="bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-200 p-5 rounded-lg text-center font-semibold shadow-md flex flex-col items-center justify-center">
                    <i class="fas fa-user-check text-4xl mb-2"></i> عدد مرات الحضور: <div class="text-4xl font-extrabold mt-2"><?php echo $student_attendance_summary['present_count']; ?></div>
                </div>
                <div class="bg-red-100 dark:bg-red-900 text-red-800 dark:text-red-200 p-5 rounded-lg text-center font-semibold shadow-md flex flex-col items-center justify-center">
                    <i class="fas fa-user-times text-4xl mb-2"></i> عدد مرات الغياب: <div class="text-4xl font-extrabold mt-2"><?php echo $student_attendance_summary['absent_count']; ?></div>
                </div>
                <div class="bg-orange-100 dark:bg-orange-900 text-orange-800 dark:text-orange-200 p-5 rounded-lg text-center font-semibold shadow-md flex flex-col items-center justify-center">
                    <i class="fas fa-hourglass-half text-4xl mb-2"></i> عدد مرات التأخير: <div class="text-4xl font-extrabold mt-2"><?php echo $student_attendance_summary['late_count']; ?></div>
                </div>
                <div class="bg-blue-100 dark:bg-blue-900 text-blue-800 dark:text-blue-200 p-5 rounded-lg text-center font-semibold shadow-md flex flex-col items-center justify-center">
                    <i class="fas fa-chart-pie text-4xl mb-2"></i> نسبة الحضور: <div class="text-4xl font-extrabold mt-2"><?php echo $student_attendance_summary['attendance_percentage']; ?></div>
                </div>
            </div>
            <?php else: ?>
                <p class="text-center text-lg text-gray-600 dark:text-gray-400 p-4">لا توجد سجلات حضور لهذا الطالب.</p>
            <?php endif; ?>
        </div>

        <div class="bg-white dark:bg-gray-800 shadow-lg rounded-xl p-6 mb-8 hover:shadow-xl transition-shadow duration-300">
            <h3 class="text-2xl md:text-3xl font-bold text-gray-800 dark:text-gray-100 mb-5 pb-3 border-b-2 border-gray-200 dark:border-gray-700 flex items-center gap-3">
                <i class="fas fa-history text-gray-500"></i> سجل الحضور المفصل
            </h3>
            <?php if (!empty($student_data['detailed_attendance'])): ?>
            <div class="overflow-x-auto">
                <table class="min-w-full leading-normal bg-white dark:bg-gray-800 rounded-lg overflow-hidden">
                    <thead>
                        <tr class="bg-gray-100 dark:bg-gray-700">
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                التاريخ
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                اليوم
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                وقت الحصة
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                المعلم
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                الحالة
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                ملاحظات
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($student_data['detailed_attendance'] as $attendance): ?>
                        <tr class="border-b border-gray-200 dark:border-gray-700 last:border-b-0">
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($attendance['attendance_date']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php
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
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo date("h:i A", strtotime($attendance['start_time'])) . ' - ' . date("h:i A", strtotime($attendance['end_time'])); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($attendance['teacher_name'] ?? 'غير محدد'); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap">
                                <?php
                                $status_text = '';
                                $status_class = '';
                                switch ($attendance['status']) {
                                    case 'present':
                                        $status_text = 'حاضر';
                                        $status_class = 'paid';
                                        break;
                                    case 'absent':
                                        $status_text = 'غائب';
                                        $status_class = 'unpaid';
                                        break;
                                    case 'late':
                                        $status_text = 'متأخر';
                                        $status_class = 'status-unpaid';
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
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200"><?php echo htmlspecialchars($attendance['notes'] ?: 'لا يوجد'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <p class="text-center text-lg text-gray-600 dark:text-gray-400 p-4">لا يوجد سجل حضور مفصل لهذا الطالب.</p>
            <?php endif; ?>
        </div>

        <div class="bg-white dark:bg-gray-800 shadow-lg rounded-xl p-6 mb-8 hover:shadow-xl transition-shadow duration-300">
            <h3 class="text-2xl md:text-3xl font-bold text-gray-800 dark:text-gray-100 mb-5 pb-3 border-b-2 border-gray-200 dark:border-gray-700 flex items-center gap-3">
                <i class="fas fa-exclamation-triangle text-red-500"></i> الإنذارات والملاحظات
            </h3>
            <?php if (!empty($student_warnings)): ?>
            <div class="overflow-x-auto">
                <table class="min-w-full leading-normal bg-white dark:bg-gray-800 rounded-lg overflow-hidden">
                    <thead>
                        <tr class="bg-gray-100 dark:bg-gray-700">
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                نوع الإنذار
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                الوصف
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                تاريخ الإنذار
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                صادر عن
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                الحالة
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($student_warnings as $warning): ?>
                        <tr class="border-b border-gray-200 dark:border-gray-700 last:border-b-0">
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($warning['warning_type']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200"><?php echo htmlspecialchars($warning['description']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($warning['warning_date']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($warning['issued_by']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap">
                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?php echo ($warning['resolved_status'] == 'resolved') ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?> dark:<?php echo ($warning['resolved_status'] == 'resolved') ? 'bg-green-900 text-green-200' : 'bg-red-900 text-red-200'; ?>">
                                    <?php echo ($warning['resolved_status'] == 'resolved') ? 'تم الحل' : 'قيد الانتظار'; ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <p class="text-center text-lg text-gray-600 dark:text-gray-400 p-4">لا توجد إنذارات أو ملاحظات مسجلة لهذا الطالب.</p>
            <?php endif; ?>
        </div>

        <div class="bg-white dark:bg-gray-800 shadow-lg rounded-xl p-6 mb-8 hover:shadow-xl transition-shadow duration-300">
            <h3 class="text-2xl md:text-3xl font-bold text-gray-800 dark:text-gray-100 mb-5 pb-3 border-b-2 border-gray-200 dark:border-gray-700 flex items-center gap-3">
                <i class="fas fa-comments text-blue-500"></i> سجل التواصل مع ولي الأمر
            </h3>
            <?php if (!empty($parent_communications)): ?>
            <div class="overflow-x-auto">
                <table class="min-w-full leading-normal bg-white dark:bg-gray-800 rounded-lg overflow-hidden">
                    <thead>
                        <tr class="bg-gray-100 dark:bg-gray-700">
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                التاريخ والوقت
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                نوع التواصل
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                الموضوع
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                الملخص
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                تم التواصل بواسطة
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($parent_communications as $comm): ?>
                        <tr class="border-b border-gray-200 dark:border-gray-700 last:border-b-0">
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($comm['communication_date']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($comm['communication_type']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200"><?php echo htmlspecialchars($comm['subject']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200"><?php echo htmlspecialchars($comm['summary']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($comm['communicated_by']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <p class="text-center text-lg text-gray-600 dark:text-gray-400 p-4">لا يوجد سجل تواصل مع ولي الأمر لهذا الطالب.</p>
            <?php endif; ?>
        </div>

        <div class="bg-white dark:bg-gray-800 shadow-lg rounded-xl p-6 mb-8 hover:shadow-xl transition-shadow duration-300">
            <h3 class="text-2xl md:text-3xl font-bold text-gray-800 dark:text-gray-100 mb-5 pb-3 border-b-2 border-gray-200 dark:border-gray-700 flex items-center gap-3">
                <i class="fas fa-book-open text-gray-500"></i> الواجبات المنزلية
            </h3>
            <?php if (!empty($student_homework)): ?>
            <div class="overflow-x-auto">
                <table class="min-w-full leading-normal bg-white dark:bg-gray-800 rounded-lg overflow-hidden">
                    <thead>
                        <tr class="bg-gray-100 dark:bg-gray-700">
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                المادة
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                نص الواجب
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                تاريخ الإسناد
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                تاريخ الاستحقاق
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                حالة التسليم
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                النقاط الممنوحة
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                المعلم المسند
                            </th>
                            <th class="px-5 py-3 border-b-2 border-gray-200 dark:border-gray-600 text-right text-xs font-semibold text-gray-600 dark:text-gray-300 uppercase tracking-wider">
                                ملاحظات
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($student_homework as $homework): ?>
                        <tr class="border-b border-gray-200 dark:border-gray-700 last:border-b-0">
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($homework['subject']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200"><?php echo htmlspecialchars($homework['homework_text']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($homework['assignment_date']); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($homework['due_date'] ?: 'لا يوجد'); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap">
                                <?php
                                $status_text = 'لم يتم التسليم';
                                $status_class = 'unpaid';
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
                                    $status_class = 'fees-status';
                                }
                                ?>
                                <span class="fees-status <?php echo $status_class; ?>">
                                    <?php echo htmlspecialchars($status_text); ?>
                                </span>
                            </td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($homework['points_awarded'] ?: '0'); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200 whitespace-nowrap"><?php echo htmlspecialchars($homework['teacher_name'] ?? 'غير محدد'); ?></td>
                            <td class="px-5 py-4 text-sm text-gray-700 dark:text-gray-200"><?php echo htmlspecialchars($homework['submission_notes'] ?: 'لا يوجد'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <p class="text-center text-lg text-gray-600 dark:text-gray-400 p-4">لا توجد واجبات منزلية مسجلة لهذا الطالب.</p>
            <?php endif; ?>
        </div>


        <?php if ($student_data): ?>
        <div class="print:hidden text-center mb-8">
            <button class="bg-gray-600 hover:bg-gray-700 text-white font-bold py-3 px-6 rounded-lg shadow-md transition duration-300 inline-flex items-center gap-2" onclick="window.print()">
                <i class="fas fa-print"></i> طباعة التقرير
            </button>
        </div>
        <?php endif; ?>

        <div class="text-center mt-auto p-4 text-gray-600 dark:text-gray-400 text-sm print:hidden">
            <p>&copy; 2025 عبدالباقى كود آرت. جميع الحقوق محفوظة.</p>
        </div>
    </div>
</body>
</html>