<?php
// smart_secretary_app/parent_portal_dashboard.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/StudentReporter.php'; // تضمين كلاس StudentReporter
require_once __DIR__ . '/functions.php'; // تأكد من تضمين functions.php (للصلاحيات مثل getUserSubscriptionFeatures)

// التحقق مما إذا كان ولي الأمر مسجلاً للدخول إلى البوابة
if (!isset($_SESSION['parent_phone_number']) || !isset($_SESSION['parent_linked_student_ids'])) {
    header("Location: parent_login.php");
    exit();
}

$parent_phone_number = $_SESSION['parent_phone_number'];
$linked_student_ids = $_SESSION['parent_linked_student_ids'];

// تم تحديث هذا السطر ليمرر المتغيرات المطلوبة في الدالة الإنشائية
// بما أن هذا البورتال لولي الأمر، لا يتم تطبيق فلترة خاصة بالمعلم، لذا يتم إرسال null و false
$reporter = new StudentReporter($conn, null, false);
$students_data = [];

// جلب بيانات كل طالب مرتبط بولي الأمر
foreach ($linked_student_ids as $student_id) {
    // تم تعديل هذا السطر لإضافة الوسيطين المفقودين
    $student_profile = $reporter->getStudentProfile($student_id);
    if ($student_profile) {
        $students_data[] = $student_profile;
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>بوابة ولي الأمر - لوحة التحكم</title>
    <link rel="stylesheet" href="css/style.css"> <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css" integrity="sha512-DxV+EoADOkOygM4IR9yXP8Sb2qwgidEmeqAEmDKIOfPRQZOWbXCzLC6vjbZyy0vPisbH2SyW27+ddLVCN+OMzQ==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <script src="js_local/jquery.min.js"></script>
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* الأنماط الأساسية من student_performance_report.php أو أنماطك المشتركة */
        body { font-family: 'Cairo', sans-serif; background-color: #eef2f6; color: #2c3e50; line-height: 1.6; padding: 20px; }
        .main-container { max-width: 1200px; margin: 0 auto; background-color: #ffffff; padding: 30px; border-radius: 15px; box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1); border: 1px solid #e0e6ed; }
        h1, h2, h3 { color: #2c3e50; font-weight: 800; margin-bottom: 20px; }
        h1 { font-size: 2.5rem; text-align: center; border-bottom: 2px solid #dcdfe4; padding-bottom: 15px; margin-bottom: 30px; }
        h2 { font-size: 2rem; margin-top: 30px; border-bottom: 1px dashed #aebac9; padding-bottom: 10px; }
        .student-section { margin-bottom: 50px; background-color: #f8f9fa; padding: 25px; border-radius: 10px; border: 1px solid #e9ecef; box-shadow: 0 4px 15px rgba(0,0,0,0.05); }

        .header-parent {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background-color: #ffffff;
            padding: 15px 30px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 40px;
            border: 1px solid #e0e6ed;
        }
        .header-parent h1 {
            margin: 0;
            color: #2c3e50;
            font-size: 2rem;
            font-weight: 800;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
            border-bottom: none; /* Override general h1 style */
            padding-bottom: 0; /* Override general h1 style */
        }
        .user-info-parent {
            font-size: 1.1rem;
            color: #555;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .user-info-parent span {
            font-weight: 800;
            color: #4CAF50;
        }
        .user-info-parent a {
            color: #e74c3c;
            text-decoration: none;
            font-weight: 700;
            transition: color 0.3s ease, transform 0.2s ease;
        }
        .user-info-parent a:hover {
            color: #c0392b;
            transform: translateY(-2px);
        }

        /* أنماط البطاقات والجداول من student_performance_report.php */
        .student-info-box, .report-table-section {
            background-color: #ffffff;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1); /* ظل أضعف قليلاً للمحافظة على الفخامة */
            margin-bottom: 30px;
            border: 1px solid #dcdfe4;
        }
        .student-info-box h3, .report-table-section h3 {
            color: #34495e;
            font-size: 1.8rem;
            font-weight: 700;
            border-bottom: 2px dashed #aebac9;
            padding-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .student-info-box h3 i, .report-table-section h3 i { color: #fbc02d; font-size: 1.1em; }
        .student-info-box p { margin-bottom: 10px; font-size: 1rem; color: #4a4a4a; display: flex; justify-content: space-between; align-items: center; }
        .student-info-box p strong { color: #2c3e50; font-weight: 700; }
        .fees-status { font-weight: 800; font-size: 1rem; padding: 4px 10px; border-radius: 5px; }
        .fees-status.paid { color: #155724; background-color: #d4edda; border: 1px solid #c3e6cb; }
        .fees-status.unpaid { color: #856404; background-color: #fff3cd; border: 1px solid #ffeeba; }

        .report-table-section table { width: 100%; border-collapse: separate; border-spacing: 0; margin-top: 20px; border-radius: 10px; overflow: hidden; min-width: 700px; }
        .report-table-section th, .report-table-section td { padding: 15px 20px; border-bottom: 1px solid #e0e6ed; text-align: right; font-size: 0.9rem; color: #4a4a4a; }
        .report-table-section th { background-color: #f5f8fa; font-weight: 700; color: #555; text-transform: uppercase; letter-spacing: 0.5px; border-top: 1px solid #e0e6ed; }
        .report-table-section tr:first-child th:first-child { border-top-right-radius: 10px; }
        .report-table-section tr:first-child th:last-child { border-top-left-radius: 10px; }
        .report-table-section tr:nth-child(even) { background-color: #fbfdfe; }
        .report-table-section tr:hover { background-color: #eaf6ff; }
        .no-data { text-align: center; padding: 40px; font-size: 1.1rem; color: #a0a0a0; background-color: #fdfdfd; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border: 1px solid #e0e6ed; }

        .summary-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-top: 20px; margin-bottom: 20px; }
        .summary-item { background-color: #e3f2fd; border: 1px solid #bbdefb; padding: 20px; border-radius: 10px; text-align: center; font-size: 1rem; color: #1a237e; font-weight: 600; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .summary-item i { font-size: 1.8em; margin-bottom: 8px; color: #3f51b5; }
        .summary-item .value { font-size: 2.2rem; font-weight: 800; margin-top: 8px; color: #3f51b5; }
        .summary-item.green-bg { background-color: #e8f5e9; color: #1b5e20; } .summary-item.green-bg .value { color: #2e7d32; } .summary-item.green-bg i { color: #28a745; }
        .summary-item.red-bg { background-color: #ffebee; color: #b71c1c; } .summary-item.red-bg .value { color: #c62828; } .summary-item.red-bg i { color: #e74c3c; }
        .summary-item.orange-bg { background-color: #fff3e0; color: #e65100; } .summary-item.orange-bg .value { color: #ff6f00; } .summary-item.orange-bg i { color: #f39c12; }
        .summary-item.purple-bg { background-color: #f3e5f5; color: #4a148c; } .summary-item.purple-bg .value { color: #6a1b9a; } .summary-item.purple-bg i { color: #9c27b0; }

        .logout-btn-parent {
            background-color: #ffffffff;
            color: black;
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 3px 10px rgba(231,76,60,0.3);
        }
        .logout-btn-parent:hover {
            background-color: #ffffffff;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(231,76,60,0.4);
        }
        /* New style for status-unpaid used in attendance table (for 'late') */
        .fees-status.status-unpaid {
            color: #e67e22; /* Orange color for 'late' status */
            background-color: #ffe0b2; /* Light orange background */
            border: 1px solid #ffcc80;
        }
    </style>
</head>
<body>
    <div class="header-parent">
        <h1>بوابة ولي الأمر</h1>
        <div class="user-info-parent">
            <span>مرحباً، ولي أمر الطالب برقم: <strong><?php echo htmlspecialchars($parent_phone_number); ?></strong></span>
            <a href="parent_logout.php" class="logout-btn-parent"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a>
        </div>
    </div>

    <div class="main-container">
        <?php if (empty($students_data)): ?>
            <p class="no-data">لم يتم العثور على بيانات لأي طالب مرتبط بهذا الرقم. الرجاء التأكد من رقم الهاتف أو التواصل مع الإدارة.</p>
        <?php else: ?>
            <?php foreach ($students_data as $student_data): ?>
                <div class="student-section">
                    <h1>تقرير شامل للطالب: <?php echo htmlspecialchars($student_data['name']); ?> (<?php echo htmlspecialchars($student_data['student_code']); ?>)</h1>

                    <div class="student-info-box">
                        <h3><i class="fas fa-user-circle"></i> البيانات الأساسية للطالب</h3>
                        <p><strong>اسم الطالب:</strong> <span><?php echo htmlspecialchars($student_data['name']); ?></span></p>
                        <p><strong>كود الطالب:</strong> <span><?php echo htmlspecialchars($student_data['student_code']); ?></span></p>
                        <p><strong>الفصل/المجموعة:</strong> <span><?php echo htmlspecialchars($student_data['class_name'] ? $student_data['class_name'] . ' (' . $student_data['class_code'] . ')' : 'غير محدد'); ?></span></p>
                        <p><strong><i class="fas fa-chalkboard-teacher"></i> المعلم المسؤول:</strong> <span><?php echo htmlspecialchars($student_data['teacher_name'] ?? 'غير محدد'); ?></span></p> <p><strong>هاتف الطالب:</strong> <span><?php echo htmlspecialchars($student_data['phone']); ?></span></p>
                        <p><strong>هاتف ولي الأمر:</strong> <span><?php echo htmlspecialchars($student_data['parent_phone_number'] ?? 'غير متوفر'); ?></span></p>
                        <p><strong>العنوان:</strong> <span><?php echo htmlspecialchars($student_data['address']); ?></span></p>
                        <p><strong>إجمالي المصاريف الكلية:</strong> <span><?php echo number_format($student_data['total_fees'], 2); ?> جنيه</span></p>
                        <p><strong>المبلغ المدفوع:</strong> <span><?php echo number_format($student_data['paid_fees'], 2); ?> جنيه</span></p>
                        <p><strong>المبلغ المتبقي:</strong> <span class="fees-status <?php echo (($student_data['total_fees'] - $student_data['paid_fees']) <= 0) ? 'paid' : 'unpaid'; ?>">
                            <?php echo number_format($student_data['total_fees'] - $student_data['paid_fees'], 2); ?> جنيه
                           <div class="flex items-center text-gray-700 dark:text-gray-300 text-lg">
                    <strong class="text-gray-900 dark:text-gray-100 ml-2 min-w-[120px] font-semibold">تاريخ الانضمام:</strong> <span><?php echo !empty($student_data['created_at']) ? htmlspecialchars(date('Y-m-d', strtotime($student_data['created_at']))) : 'غير محدد'; ?></span>
                </div>
                        </span></p>
                        <p><strong>حالة الدفع:</strong> <span class="fees-status <?php echo ($student_data['is_fees_paid']) ? 'paid' : 'unpaid'; ?>">
                            <?php echo ($student_data['is_fees_paid']) ? 'تم الدفع بالكامل' : 'مطلوب دفع'; ?>
                        </span></p>
                    </div>

                    <div class="report-table-section">
                        <h3><i class="fas fa-wallet"></i> كشف حساب الدفعات</h3>
                        <?php if (!empty($student_data['payments'])): ?>
                        <table>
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

                    <div class="report-table-section">
                        <h3><i class="fas fa-graduation-cap"></i> سجل الدرجات</h3>
                        <?php if (!empty($student_data['grades'])): ?>
                        <div class="summary-grid">
                            <div class="summary-item purple-bg">
                                <i class="fas fa-chart-line"></i> متوسط درجات الطالب الكلي: <div class="value"><?php echo $student_data['avg_grade']; ?></div>
                            </div>
                        </div>
                        <table>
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

                    <div class="report-table-section">
                        <h3><i class="fas fa-clipboard-list"></i> ملخص الحضور والغياب</h3>
                        <?php if (!empty($student_data['attendance_summary']) && $student_data['attendance_summary']['total_sessions'] > 0): ?>
                        <div class="summary-grid">
                            <div class="summary-item green-bg">
                                <i class="fas fa-calendar-check"></i> إجمالي الحصص المسجلة: <div class="value"><?php echo $student_data['attendance_summary']['total_sessions']; ?></div>
                            </div>
                            <div class="summary-item blue-bg">
                                <i class="fas fa-user-check"></i> عدد مرات الحضور: <div class="value"><?php echo $student_data['attendance_summary']['present_count']; ?></div>
                            </div>
                            <div class="summary-item red-bg">
                                <i class="fas fa-user-times"></i> عدد مرات الغياب: <div class="value"><?php echo $student_data['attendance_summary']['absent_count']; ?></div>
                            </div>
                            <div class="summary-item orange-bg">
                                <i class="fas fa-hourglass-half"></i> عدد مرات التأخير: <div class="value"><?php echo $student_data['attendance_summary']['late_count']; ?></div>
                            </div>
                            <div class="summary-item blue-bg">
                                <i class="fas fa-chart-pie"></i> نسبة الحضور: <div class="value"><?php echo $student_data['attendance_summary']['attendance_percentage']; ?></div>
                            </div>
                        </div>
                        <?php else: ?>
                            <p class="no-data">لا توجد سجلات حضور لهذا الطالب.</p>
                        <?php endif; ?>
                    </div>

                    <div class="report-table-section">
                        <h3><i class="fas fa-history"></i> سجل الحضور المفصل</h3>
                        <?php if (!empty($student_data['detailed_attendance'])): ?>
                        <table>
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

                    <div class="report-table-section">
                        <h3><i class="fas fa-exclamation-triangle"></i> الإنذارات والملاحظات</h3>
                        <?php if (!empty($student_data['warnings'])): ?>
                        <table>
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

                    <div class="report-table-section">
                        <h3><i class="fas fa-comments"></i> سجل التواصل مع ولي الأمر</h3>
                        <?php if (!empty($student_data['parent_communications'])): ?>
                        <table>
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

                   
                    <div class="report-table-section">
                        <h3><i class="fas fa-book-open"></i> الواجبات المنزلية</h3>
                        <?php if (!empty($student_data['homework'])): ?>
                        <table>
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
                </div> 
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</body>
</html>