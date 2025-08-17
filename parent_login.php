<?php
// smart_secretary_app/parent_login.php
session_start(); // ابدأ الجلسة للوصول إلى متغيرات الجلسة
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/StudentReporter.php'; // تضمين كلاس StudentReporter

$message = '';
$message_type = '';

// التحقق مما إذا كان ولي الأمر مسجلاً للدخول بالفعل
if (isset($_SESSION['parent_phone_number'])) {
    header("Location: parent_portal_dashboard.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $parent_phone_number = sanitizeInput($_POST['parent_phone_number']);

    if (empty($parent_phone_number)) {
        $message = "الرجاء إدخال رقم هاتف ولي الأمر.";
        $message_type = "error";
    } else {
        // تم إصلاح الخطأ: يجب تمرير 3 وسائط إلى الدالة الإنشائية
        $reporter = new StudentReporter($conn, null, false);
        $student_ids = $reporter->getStudentIdsByParentPhone($parent_phone_number);

        if (!empty($student_ids)) {
            // تم العثور على طلاب مرتبطين بهذا الرقم
            $_SESSION['parent_phone_number'] = $parent_phone_number;
            $_SESSION['parent_linked_student_ids'] = $student_ids;
            logActivity($conn, 'parent_login', 'ولي أمر سجل الدخول برقم: ' . $parent_phone_number);
            header("Location: parent_portal_dashboard.php");
            exit();
        } else {
            $message = "رقم الهاتف غير مسجل لدينا، أو لا يوجد طلاب مرتبطون به.";
            $message_type = "error";
            logActivity($conn, 'parent_login_failed', 'فشل دخول ولي أمر برقم: ' . $parent_phone_number);
        }
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>بوابة ولي الأمر - تسجيل الدخول</title>
    <link rel="stylesheet" href="css_local/tailwind.min.css">
    <link rel="stylesheet" href="css_local/all.min.css">
    <link rel="stylesheet" href="css_local/cairo_font.css">
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #f0f2f5;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            direction: rtl;
            text-align: right;
        }
        .login-container {
            background-color: #ffffff;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 450px;
            border: 1px solid #e0e6ed;
        }
        .login-container h2 {
            text-align: center;
            color: #2c3e50;
            margin-bottom: 30px;
            font-size: 2.2rem;
            font-weight: 800;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #555;
            font-weight: 600;
        }
        .form-group input[type="text"],
        .form-group input[type="tel"] { /* استخدام type="tel" لتحسين تجربة الهاتف */
            width: 100%;
            padding: 14px 18px;
            border: 1px solid #ced4da;
            border-radius: 8px;
            font-size: 1rem;
            background-color: #fcfcfc;
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.06);
            transition: border-color 0.3s ease, box-shadow 0.3s ease;
        }
        .form-group input:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 3px rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .btn-submit {
            width: 100%;
            background: linear-gradient(45deg, #4CAF50, #8BC34A);
            color: white;
            padding: 15px;
            border: none;
            border-radius: 10px;
            font-size: 1.15rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 5px 20px rgba(76, 175, 80, 0.3);
        }
        .btn-submit:hover {
            background: linear-gradient(45deg, #8BC34A, #4CAF50);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(76, 175, 80, 0.45);
        }
        .flash-message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 8px;
            font-weight: 600;
            text-align: center;
        }
        .flash-message.error {
            background-color: #ffebee;
            color: #e74c3c;
            border: 1px solid #ffb2b2;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <h2>بوابة ولي الأمر</h2>
        <?php if ($message): ?>
            <div class="flash-message <?php echo $message_type; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        <form action="" method="POST">
            <div class="form-group">
                <label for="parent_phone_number">رقم هاتف ولي الأمر:</label>
                <input type="tel" id="parent_phone_number" name="parent_phone_number" placeholder="أدخل رقم الهاتف" required>
            </div>
            <button type="submit" class="btn-submit">دخول البوابة</button>
        </form>
    </div>
</body>
</html>