<?php
// class_performance_report.php
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);
$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$user_id = $_SESSION['user_id'];

// --- تحديد المعلم المستهدف لعمليات الفلترة من جدول `teachers` ---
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


// التحقق من ميزة تحليل الأداء الأكاديمي (academic_performance_analysis)
if (!isset($user_features['academic_performance_analysis']) || $user_features['academic_performance_analysis'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى تقارير أداء الفصول. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

// جلب جميع الفصول لعرضها في التقرير، مع جلب بيانات المعلم المسؤول
$classes_data = [];
$sql_classes = "SELECT c.id, c.class_name, c.class_code, t.name AS teacher_profile_name 
                FROM classes c 
                LEFT JOIN teachers t ON c.teacher_id = t.id";

$params_classes = [];
$param_types_classes = "";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_classes .= " WHERE c.teacher_id = ?";
    $params_classes[] = $target_teacher_profile_id;
    $param_types_classes .= "i";
}

$sql_classes .= " ORDER BY c.class_name ASC";

$stmt_classes = $conn->prepare($sql_classes);
if ($stmt_classes) {
    if (!empty($params_classes)) {
        $stmt_classes->bind_param($param_types_classes, ...$params_classes);
    }
    $stmt_classes->execute();
    $result_classes = $stmt_classes->get_result();
    while ($row = $result_classes->fetch_assoc()) {
        $classes_data[] = $row;
    }
    $stmt_classes->close();
} else {
    error_log("Failed to prepare statement for classes: " . $conn->error);
}

$report_data = [];

foreach ($classes_data as $class) {
    $class_id = $class['id'];
    $class_name = $class['class_name'];
    $teacher_name = $class['teacher_profile_name'] ?? 'غير محدد';

    // 1. عدد الطلاب في الفصل
    $total_students_in_class = 0;
    $stmt_students_count = $conn->prepare("SELECT COUNT(*) AS count FROM students WHERE class_id = ?");
    $stmt_students_count->bind_param("i", $class_id);
    $stmt_students_count->execute();
    $result_students_count = $stmt_students_count->get_result();
    if ($result_students_count) {
        $total_students_in_class = $result_students_count->fetch_assoc()['count'];
    }
    $stmt_students_count->close();

    // 2. عدد الذكور في الفصل
    $male_students_count = 0;
    $stmt_male_count = $conn->prepare("SELECT COUNT(*) AS count FROM students WHERE class_id = ? AND gender = 'ذكر'");
    $stmt_male_count->bind_param("i", $class_id);
    $stmt_male_count->execute();
    $result_male_count = $stmt_male_count->get_result();
    if ($result_male_count) {
        $male_students_count = $result_male_count->fetch_assoc()['count'];
    }
    $stmt_male_count->close();

    // 3. عدد الإناث في الفصل
    $female_students_count = 0;
    $stmt_female_count = $conn->prepare("SELECT COUNT(*) AS count FROM students WHERE class_id = ? AND gender = 'أنثى'");
    $stmt_female_count->bind_param("i", $class_id);
    $stmt_female_count->execute();
    $result_female_count = $stmt_female_count->get_result();
    if ($result_female_count) {
        $female_students_count = $result_female_count->fetch_assoc()['count'];
    }
    $stmt_female_count->close();


    // 4. متوسط درجات الطلاب في الفصل (إذا كانت هناك درجات مسجلة)
    $avg_grade_in_class = 'لا توجد درجات';
    $stmt_avg_grade = $conn->prepare("SELECT AVG(grade) AS avg_grade FROM grades g JOIN students s ON g.student_id = s.id WHERE s.class_id = ?");
    $stmt_avg_grade->bind_param("i", $class_id);
    $stmt_avg_grade->execute();
    $result_avg_grade = $stmt_avg_grade->get_result();
    if ($result_avg_grade && $row_avg_grade = $result_avg_grade->fetch_assoc()) {
        if ($row_avg_grade['avg_grade'] !== null) {
            $avg_grade_in_class = number_format($row_avg_grade['avg_grade'], 2);
        }
    }
    $stmt_avg_grade->close();

    // 5. عدد الحصص المسجلة لهذا الفصل (يمكن ربطها بالجدول الزمني)
    $total_sessions_for_class = 0;
    $stmt_sessions_count = $conn->prepare("SELECT COUNT(*) AS count FROM sessions WHERE class_id = ?");
    $stmt_sessions_count->bind_param("i", $class_id);
    $stmt_sessions_count->execute();
    $result_sessions_count = $stmt_sessions_count->get_result();
    if ($result_sessions_count) {
        $total_sessions_for_class = $result_sessions_count->fetch_assoc()['count'];
    }
    $stmt_sessions_count->close();

    // 6. حالة سداد الرسوم للطلاب في هذا الفصل
    $paid_students_count = 0;
    $unpaid_students_count = 0;
    $stmt_payment_status = $conn->prepare("SELECT SUM(CASE WHEN is_fees_paid = TRUE THEN 1 ELSE 0 END) AS paid, SUM(CASE WHEN is_fees_paid = FALSE THEN 1 ELSE 0 END) AS unpaid FROM students WHERE class_id = ?");
    $stmt_payment_status->bind_param("i", $class_id);
    $stmt_payment_status->execute();
    $result_payment_status = $stmt_payment_status->get_result();
    if ($result_payment_status && $row_payment_status = $result_payment_status->fetch_assoc()) {
        $paid_students_count = $row_payment_status['paid'];
        $unpaid_students_count = $row_payment_status['unpaid'];
    }
    $stmt_payment_status->close();


    $report_data[] = [
        'class_id' => $class_id,
        'class_name' => $class_name,
        'teacher_name' => $teacher_name,
        'total_students' => $total_students_in_class,
        'male_students' => $male_students_count,
        'female_students' => $female_students_count,
        'avg_grade' => $avg_grade_in_class,
        'total_sessions' => $total_sessions_for_class,
        'paid_students' => $paid_students_count,
        'unpaid_students' => $unpaid_students_count,
    ];
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير أداء الفصول - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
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

        /* أنماط خاصة بصفحة تقرير أداء الفصول */
        .report-section {
            background-color: #ffffff;
            padding: 35px; /* بادينج أكبر */
            border-radius: 15px; /* حواف دائرية أكبر */
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2); /* ظل أقوى وعميق */
            margin-bottom: 40px; /* مسافة أكبر */
            border: 1px solid #dcdfe4;
            transition: all 0.3s ease;
        }
        .report-section h3 {
            color: #34495e; /* أزرق كحلي داكن */
            margin-top: 0;
            margin-bottom: 35px;
            font-size: 36px;
            font-weight: 800;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.1);
            letter-spacing: 0.5px;
            text-align: center; /* Center the heading */
        }
        .class-card {
            background-color: #fbfdff; /* لون خلفية أفتح للبطاقة */
            border: 1px solid #e0e6ed; /* حدود فاتحة */
            border-radius: 12px; /* حواف دائرية أكبر */
            padding: 25px; /* بادينج أكبر */
            margin-bottom: 25px; /* مسافة أكبر بين البطاقات */
            box-shadow: 0 5px 20px rgba(0,0,0,0.05); /* ظل أنعم */
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .class-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.1);
        }
        .class-card h4 {
            color: #2c3e50; /* أزرق كحلي */
            margin-top: 0;
            margin-bottom: 20px;
            font-size: 24px; /* حجم خط أكبر */
            font-weight: 700; /* خط أثقل */
            border-bottom: 2px dashed #aebac9; /* خط فاصل أكثر بروزًا */
            padding-bottom: 12px;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
        }
        .class-card p {
            margin-bottom: 12px; /* مسافة أكبر بين الفقرات */
            font-size: 17px; /* حجم خط أكبر */
            color: #4a4a4a;
            display: flex; /* لتحسين محاذاة النص والقيمة */
            justify-content: space-between;
            align-items: center;
            line-height: 1.5;
        }
        .class-card p:last-child {
            margin-bottom: 0;
        }
        .class-card p strong {
            color: #4CAF50; /* أخضر زمردي للقيمة */
            font-weight: 800; /* خط أثقل */
            margin-left: 10px; /* مسافة أكبر بعد النص قبل القيمة */
        }
        .class-card .status-paid {
            color: #28a745; /* أخضر للطلاب المسددين */
            font-weight: bold;
            display: inline-flex; /* للحفاظ على الأيقونة والنص معا */
            align-items: center;
            gap: 5px;
        }
        .class-card .status-unpaid {
            color: #e74c3c; /* أحمر للطلاب غير المسددين */
            font-weight: bold;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .no-data {
            text-align: center;
            padding: 40px; /* بادينج أكبر */
            color: #a0a0a0;
            font-size: 20px;
            background-color: #ffffff;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            border: 1px solid #dcdfe4;
            margin-top: 20px;
        }
        .footer {
            text-align: center;
            padding: 20px;
            color: #6c757d;
            font-size: 14px;
            border-top: 1px solid #e9ecef;
            margin-top: auto; /* يدفع الفوتر للأسفل في حالة وجود مساحة فارغة */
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
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>تقرير أداء الفصول</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role']) && $_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <div class="report-section">
            <h3>ملخص أداء كل فصل</h3>
            <?php if (!empty($report_data)): ?>
                <?php foreach ($report_data as $data): ?>
                    <div class="class-card">
                        <h4><i class="fas fa-users-class"></i> الفصل: <?php echo htmlspecialchars($data['class_name']); ?></h4>
                        <p><strong><i class="fas fa-chalkboard-teacher"></i> المعلم المسؤول:</strong> <span><?php echo htmlspecialchars($data['teacher_name']); ?></span></p> <p><strong><i class="fas fa-user-graduate"></i> عدد الطلاب الكلي:</strong> <span><?php echo $data['total_students']; ?></span></p>
                        <p><strong><i class="fas fa-male"></i> عدد الطلاب الذكور:</strong> <span><?php echo $data['male_students']; ?></span></p> <p><strong><i class="fas fa-female"></i> عدد الطلاب الإناث:</strong> <span><?php echo $data['female_students']; ?></span></p> <p><strong><i class="fas fa-percent"></i> متوسط الدرجات:</strong> <span><?php echo $data['avg_grade']; ?></span></p>
                        <p><strong><i class="fas fa-calendar-alt"></i> عدد الحصص المسجلة:</strong> <span><?php echo $data['total_sessions']; ?></span></p>
                        <p><strong><i class="fas fa-money-check-alt"></i> حالة سداد الرسوم:</strong>
                            <span class="status-paid"><i class="fas fa-check-circle"></i> <?php echo $data['paid_students']; ?> طالب مسدد</span>
                            <span class="status-unpaid"><i class="fas fa-exclamation-triangle"></i> <?php echo $data['unpaid_students']; ?> طالب مطلوب منه دفع</span>
                        </p>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="no-data">لا توجد فصول لعرض تقرير أدائها.</p>
            <?php endif; ?>
        </div>

        <div class="footer">
            <p>&copy; <?php echo date('Y'); ?> السكرتير الذكي. جميع الحقوق محفوظة.</p>
        </div>
    </div>
</body>
</html>
