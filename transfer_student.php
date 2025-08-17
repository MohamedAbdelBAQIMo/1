<?php
// transfer_student.php
require_once 'db_config.php';
require_once __DIR__ . '/functions.php'; // Ensure functions.php is included for role checks, sanitizeInput, logActivity, etc.

redirectIfNotLoggedIn();


$message = '';
$message_type = '';
$error_message = '';

// جلب قائمة الطلاب لملء قائمة الاختيار
$students = [];
// Fetch student name, student_code, class_id, and current teacher's name
$students_result_query = $conn->query("SELECT s.id, s.name, s.student_code, c.class_name AS current_class_name, t.name AS current_teacher_name FROM students s LEFT JOIN classes c ON s.class_id = c.id LEFT JOIN teachers t ON s.teacher_id = t.id ORDER BY s.name ASC");
if ($students_result_query && $students_result_query->num_rows > 0) {
    while ($row = $students_result_query->fetch_assoc()) {
        $students[] = $row;
    }
}

// جلب قائمة الفصول لملء قائمة الاختيار
$classes = [];
// Modified: Correctly join classes with teachers to get the teacher's profile name
// تم تعديل الاستعلام هنا لربط classes بـ teachers مباشرةً
$classes_result_query = $conn->query("SELECT c.id, c.class_name, c.class_code, t.name AS teacher_profile_name FROM classes c LEFT JOIN teachers t ON c.teacher_id = t.id ORDER BY c.class_name ASC");
if ($classes_result_query && $classes_result_query->num_rows > 0) {
    while ($row = $classes_result_query->fetch_assoc()) {
        $classes[] = $row;
    }
}

// معالجة بيانات النموذج عند الإرسال
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $student_id_to_transfer = sanitizeInput($_POST['student_id'] ?? '');
    $new_class_id = sanitizeInput($_POST['new_class_id'] ?? '');

    if (empty($student_id_to_transfer) || empty($new_class_id)) {
        $error_message = "الرجاء اختيار الطالب والفصل الجديد.";
    } elseif ($student_id_to_transfer == 'all' || $new_class_id == 'all') { // منع قيم "all"
        $error_message = "اختيار غير صالح. الرجاء اختيار طالب وفصل محددين.";
    } else {
        // جلب بيانات الطالب الحالي والفصل القديم والمعلم القديم لتسجيل النشاط
        $student_name = '';
        $student_code = '';
        $old_class_name = 'غير معروف';
        $old_teacher_name = 'غير محدد'; // Initialize old teacher name

        $stmt_get_info = $conn->prepare("SELECT s.name, s.student_code, c.class_name AS old_class_name, t.name AS old_teacher_name FROM students s LEFT JOIN classes c ON s.class_id = c.id LEFT JOIN teachers t ON s.teacher_id = t.id WHERE s.id = ?");
        $stmt_get_info->bind_param("i", $student_id_to_transfer);
        $stmt_get_info->execute();
        $res_info = $stmt_get_info->get_result();
        if ($res_info->num_rows > 0) {
            $info = $res_info->fetch_assoc();
            $student_name = $info['name'];
            $student_code = $info['student_code'];
            $old_class_name = $info['old_class_name'] ?? 'غير محدد';
            $old_teacher_name = $info['old_teacher_name'] ?? 'غير محدد'; // Get old teacher's name
        }
        $stmt_get_info->close();

        // جلب اسم الفصل الجديد ومعرفه المعلم الجديد (teachers.id)
        $new_class_name = '';
        $new_teacher_id_for_student_table = null; // This will be the teachers.id for the new class's teacher
        $new_teacher_name = 'غير محدد'; // Initialize new teacher name

        // Fetch new teacher's ID (teachers.id) and name for the new class
        $stmt_new_teacher = $conn->prepare("SELECT c.class_name, t.id AS teacher_profile_id, t.name AS teacher_name FROM classes c LEFT JOIN teachers t ON c.teacher_id = t.id WHERE c.id = ?"); // تم تعديل الاستعلام هنا
        $stmt_new_teacher->bind_param("i", $new_class_id);
        $stmt_new_teacher->execute();
        $res_new_teacher = $stmt_new_teacher->get_result();
        if ($row = $res_new_teacher->fetch_assoc()) {
            $new_class_name = $row['class_name'];
            $new_teacher_id_for_student_table = $row['teacher_profile_id'];
            $new_teacher_name = $row['teacher_name'] ?? 'غير محدد';
        }
        $stmt_new_teacher->close();


        // تحديث class_id و teacher_id للطالب
        $stmt_update = $conn->prepare("UPDATE students SET class_id = ?, teacher_id = ? WHERE id = ?"); // Added teacher_id
        $stmt_update->bind_param("iii", $new_class_id, $new_teacher_id_for_student_table, $student_id_to_transfer); // Updated types and parameters

        if ($stmt_update->execute()) {
            $_SESSION['message'] = "تم نقل الطالب **" . htmlspecialchars($student_name) . "** من الفصل **" . htmlspecialchars($old_class_name) . "** (المعلم: " . htmlspecialchars($old_teacher_name) . ") إلى الفصل **" . htmlspecialchars($new_class_name) . "** (المعلم: " . htmlspecialchars($new_teacher_name) . ") بنجاح."; // Updated message
            $_SESSION['message_type'] = "success";
            logActivity($conn, 'transfer_student', 'Transferred student: ' . $student_name . ' (Code: ' . $student_code . ') from ' . $old_class_name . ' (Teacher: ' . $old_teacher_name . ') to ' . $new_class_name . ' (Teacher: ' . $new_teacher_name . ').'); // Updated log
        } else {
            $error_message = "خطأ في نقل الطالب: " . $conn->error;
            logActivity($conn, 'transfer_student_failed', 'Failed to transfer student ' . $student_name . ' - Error: ' . $conn->error);
        }
        $stmt_update->close();
        header("Location: transfer_student.php");
        exit();
    }
}

// معالجة رسائل الفلاش (رسائل النجاح/الفشل)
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
    <title>نقل الطلاب بين الفصول - السكرتير الذكي</title>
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
            text-shadow: 1px 1px 3px rgba(0,0,0,0.1);
            letter-spacing: 0.5px;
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
        /* أنماط النموذج العام (add_edit_*.php) أو استيراد البيانات */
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
        .form-group select {
            width: 100%;
            padding: 16px 22px;
            border: 1px solid #aebac9;
            border-radius: 10px;
            font-size: 18px;
            box-sizing: border-box;
            background-color: #fcfdfe;
            color: #4a4a4a;
            transition: all 0.4s ease-in-out;
        }
        .form-group input[type="text"]:focus,
        .form-group select:focus {
            border-color: #4CAF50;
            outline: none;
            box-shadow: 0 0 0 0.35rem rgba(76, 175, 80, 0.25);
        }
        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 20px;
            margin-top: 35px;
        }
        .btn-submit {
            padding: 16px 35px;
            background: linear-gradient(to right, #4CAF50, #8BC34A); /* تدرج أخضر */
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 19px;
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
        .error-message, .flash-message.error, .flash-message.warning {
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
        .flash-message.success {
            background-color: #e8f5e9;
            color: #28a745;
            border: 1px solid #a8e6a8;
        }
        .flash-message.info {
            background-color: #e3f2fd;
            color: #3498db;
            border: 1px solid #a8d9f5;
        }

        /* أنماط الفوتر المشتركة */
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
            <li><a href="classes.php"><i class="fas fa-users-class"></i>المجموعات</a></li>
            <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
            <li><a href="attendance.php"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
            <li><a href="payments.php"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="leaderboard.php" class="active"><i class="fas fa-trophy"></i> لوحة الشرف</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>
    <div class="main-content">
        <div class="header">
            <h1>نقل الطلاب بين الفصول</h1>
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
            <h2>نقل طالب إلى فصل جديد</h2>
            <?php if (!empty($error_message)): ?>
                <div class="error-message"><?php echo $error_message; ?></div>
            <?php endif; ?>
            <form action="" method="post">
                <div class="form-group">
                    <label for="student_search">ابحث عن الطالب بالاسم أو الكود:</label>
                    <input type="text" id="student_search" placeholder="اكتب اسم الطالب أو الكود..." class="w-full p-3 border border-gray-300 rounded-md">
                </div>
                <div class="form-group">
                    <label for="student_id">اختر الطالب:</label>
                    <select id="student_id" name="student_id" required>
                        <option value="">-- اختر طالب --</option>
                        <?php foreach ($students as $student_item): ?>
                            <option value="<?php echo htmlspecialchars($student_item['id']); ?>"
                                data-name="<?php echo htmlspecialchars($student_item['name']); ?>"
                                data-code="<?php echo htmlspecialchars($student_item['student_code']); ?>"
                                data-current-class="<?php echo htmlspecialchars($student_item['current_class_name'] ?? 'غير محدد'); ?>"
                                data-current-teacher="<?php echo htmlspecialchars($student_item['current_teacher_name'] ?? 'غير محدد'); ?>"> <?php echo htmlspecialchars($student_item['name'] . ' (الكود: ' . $student_item['student_code'] . ' - الفصل الحالي: ' . ($student_item['current_class_name'] ?? 'غير محدد') . ' - المعلم: ' . ($student_item['current_teacher_name'] ?? 'غير محدد') . ')'); ?> </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="new_class_id">الفصل الجديد:</label>
                    <select id="new_class_id" name="new_class_id" required>
                        <option value="">-- اختر فصلاً جديداً --</option>
                        <?php foreach ($classes as $class_item): ?>
                            <option value="<?php echo htmlspecialchars($class_item['id']); ?>"
                                <?php echo ($class_item['id'] == ($new_class_id ?? '')) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class_item['class_name'] . ' (' . $class_item['class_code'] . ') (المعلم: ' . ($class_item['teacher_profile_name'] ?? ($class_item['teacher_username'] ?? 'غير محدد')) . ')'); ?> </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn-submit"><i class="fas fa-exchange-alt"></i> نقل الطالب</button>
                    <a href="students.php" class="btn-cancel"><i class="fas fa-times-circle"></i> إلغاء</a>
                </div>
            </form>
        </div>
        <?php include 'footer.php'; ?>
    </div>

    <script>
        $(document).ready(function() {
            const studentSearchInput = $('#student_search');
            const studentSelect = $('#student_id');
            const studentOptions = studentSelect.find('option');

            // Store all options initially, excluding the "select a student" option
            const searchableOptions = studentOptions.filter(function() {
                return $(this).val() !== '';
            });

            studentSearchInput.on('keyup', function() {
                const searchValue = $(this).val().toLowerCase();
                let firstVisibleOptionFound = false;

                searchableOptions.each(function() {
                    const optionText = $(this).text().toLowerCase();
                    if (optionText.includes(searchValue)) {
                        $(this).show();
                        if (!firstVisibleOptionFound) {
                            // Select the first matching option if nothing is selected
                            if (studentSelect.val() === "") {
                                studentSelect.val($(this).val());
                            }
                            firstVisibleOptionFound = true;
                        }
                    } else {
                        $(this).hide();
                        // If the currently selected option is hidden, reset the selection
                        if (studentSelect.val() === $(this).val()) {
                            studentSelect.val("");
                        }
                    }
                });

                // If no options are visible, reset select value
                if (!firstVisibleOptionFound && searchValue !== "") {
                    studentSelect.val("");
                } else if (searchValue === "") {
                    // If search input is cleared, show all options and reset selection
                    studentOptions.show();
                    studentSelect.val("");
                }
            });

            // Handle selection from dropdown to clear search and set value
            studentSelect.on('change', function() {
                if ($(this).val() !== "") {
                    studentSearchInput.val(""); // Clear search when an option is explicitly selected
                    studentOptions.show(); // Show all options again
                }
            });
        });
    </script>
</body>
</html>