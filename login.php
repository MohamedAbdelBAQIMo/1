<?php
// smart_secretary_app/login.php
// Start the session at the very beginning of the file to use $_SESSION variables
session_start();

require_once 'db_config.php'; // تضمين ملف إعدادات قاعدة البيانات والوظائف المساعدة

// التحقق مما إذا كان المستخدم مسجلاً للدخول بالفعل، إذا كان كذلك قم بتحويله إلى لوحة التحكم
if (isLoggedIn()) {
    header("Location: index.php");
    exit();
}

// ** الكود الجديد هنا للتحكم في تشغيل صوت الخروج **
$play_logout_sound = false;
if (isset($_SESSION['play_logout_sound']) && $_SESSION['play_logout_sound'] === true) {
    $play_logout_sound = true;
    unset($_SESSION['play_logout_sound']); // احذف المتغير بعد استخدامه لكي لا يتكرر الصوت عند تحديث الصفحة
}
// ** نهاية الكود الجديد **

$error_message = ''; // متغير لتخزين رسائل الأخطاء

// معالجة بيانات نموذج تسجيل الدخول عند إرساله
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = sanitizeInput($_POST['username']);
    $password = sanitizeInput($_POST['password']);

    if (empty($username) || empty($password)) {
        $error_message = "الرجاء إدخال اسم المستخدم وكلمة المرور.";
    } else {
        // البحث عن المستخدم في قاعدة البيانات
        $stmt = $conn->prepare("SELECT id, username, password, role FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows == 1) {
            $user = $result->fetch_assoc();
            // التحقق من كلمة المرور باستخدام الدالة verifyPassword من db_config.php
            if (verifyPassword($password, $user['password'])) {
                // كلمة المرور صحيحة، قم ببدء الجلسة وتخزين معلومات المستخدم
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                // تعيين اسم الدور لسهولة العرض
                $_SESSION['role_name'] = $_SESSION['role'] === 'admin' ? 'مدير' : ($_SESSION['role'] === 'teacher' ? 'مدرس' : ($_SESSION['role'] === 'secretary' ? 'سكرتير' : 'مستخدم عادي'));

                // تسجيل النشاط: تسجيل دخول المستخدم بنجاح
                logActivity($conn, 'user_login', 'User ' . $username . ' logged in successfully.');

                // ** إضافة هذا السطر لتشغيل الصوت عند الدخول لـ index.php **
                $_SESSION['play_login_sound'] = true; 

                // ** هنا المكان الصحيح للتحقق من حالة الاشتراك بعد تسجيل الدخول بنجاح **
                // هذا ينطبق على الأدوار التي تعتمد على الاشتراكات (المدرسين والسكرتارية)
                if (isTeacher() || isSecretary()) { // لا نتحقق للمدير
                    $stmt_sub_status = $conn->prepare("SELECT status FROM center_subscriptions WHERE center_id = ? AND status = 'active' ORDER BY end_date DESC LIMIT 1");
                    $stmt_sub_status->bind_param("i", $_SESSION['user_id']);
                    $stmt_sub_status->execute();
                    $result_sub_status = $stmt_sub_status->get_result();

                    if ($result_sub_status->num_rows === 0 || $result_sub_status->fetch_assoc()['status'] !== 'active') {
                        // لا يوجد اشتراك نشط لهذا المستخدم (مدرس/سكرتير)
                        $_SESSION['message'] = "اشتراكك غير نشط أو انتهت صلاحيته. يرجى التواصل مع الإدارة لتجديد الاشتراك.";
                        $_SESSION['message_type'] = "error";
                        // ** الأهم هنا: منعهم من الدخول أو إعادة توجيههم **
                        // قم بتسجيل الخروج لمنعهم من الوصول للصفحات المقيدة
                        session_destroy(); // تدمير الجلسة الحالية
                        header("Location: login.php"); // إعادة توجيههم لصفحة تسجيل الدخول مرة أخرى
                        exit();
                    }
                    $stmt_sub_status->close();
                }

                // إذا وصل الكود إلى هنا، فمعنى ذلك أن المستخدم إما مدير، أو مدرس/سكرتير لديه اشتراك نشط.
                header("Location: index.php"); // إعادة التوجيه إلى لوحة التحكم الرئيسية
                exit();
            } else {
                $error_message = "اسم المستخدم أو كلمة المرور غير صحيحة.";
            }
        } else {
            $error_message = "اسم المستخدم أو كلمة المرور غير صحيحة.";
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول - السكرتير الذكي</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js" integrity="sha512-v2CJ7UaYy4JwqLDIrZUI/4hqeoQieOmAZNXBeQyjo21dadnwR+8ZaIJVT8EE2iyI61OV8e6M8PP2/4hpQINQ/g==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <style>
        /* الأنماط الأساسية والتنسيق العام لصفحة تسجيل الدخول */
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6; /* لون خلفية فاتح وناعم جدا */
            display: flex;
            flex-direction: column; /* لجعل العناصر تتكدس رأسياً */
            align-items: center;
            min-height: 100vh; /* تأكد أن الـ body يملأ الشاشة بالكامل */
            margin: 0;
            color: #2c3e50; /* لون نص أساسي أزرق غامق */
            direction: rtl; /* لجعل الاتجاه من اليمين لليسار */
            text-align: right; /* لمحاذاة النص لليمين */
            background-image: linear-gradient(to top right, #eef2f6, #f8f9fa); /* خلفية متدرجة */
            position: relative; /* لجعل body هو النقطة المرجعية للفوتر المطلق */
            box-sizing: border-box; /* لضمان أن البادينج لا يزيد من حجم العنصر */
            padding-top: 40px; /* مسافة من الأعلى للمحتوى */
            padding-bottom: 120px; /* مساحة في الأسفل تكفي للفوتر */
            line-height: 1.6;
        }

        /* أنماط الفوتر المشتركة (هتتكرر في كل صفحة بس عشان الكود كامل هنا) */
        footer.bg-gradient-to-br {
            position: absolute; /* تحديد الموضع بشكل مطلق */
            bottom: 0; /* يلصق الفوتر بأسفل الصفحة */
            width: 100%; /* يتأكد إنه بياخد عرض الصفحة بالكامل */
            left: 0; /* يضبطه على اليسار */
            right: 0; /* يضبطه على اليمين */
        }
        
        /* أنماط الـ login-container */
        .login-container {
            background-color: #ffffff;
            padding: 40px;
            border-radius: 15px; /* حواف أكثر دائرية للرقي */
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2); /* ظل أقوى وعميق */
            width: 100%;
            max-width: 450px; /* عرض أكبر قليلاً */
            box-sizing: border-box;
            position: relative;
            z-index: 10;
            overflow: hidden; /* لإخفاء أي عناصر تخرج عن الحواف */
            margin: auto; /* هذا سيقوم بتوسيط العنصر عمودياً وأفقياً ضمن الـ flex container */
            flex-shrink: 0; /* يمنع الـ container من الانكماش إذا كان هناك مساحة قليلة */
            border: 1px solid #dcdfe4; /* حدود خفيفة */
        }
        
        .login-container h2 {
            text-align: center;
            color: #34495e; /* أزرق كحلي داكن */
            margin-bottom: 35px; /* مسافة أكبر */
            font-size: 36px; /* حجم خط أكبر جدا */
            font-weight: 800; /* خط أثقل جدا */
            text-shadow: 1px 1px 3px rgba(0,0,0,0.1); /* ظل نص أقوى */
            letter-spacing: 0.5px; /* تباعد أحرف خفيف */
        }
        
        .form-group {
            margin-bottom: 25px; /* مسافة أكبر */
        }
        
        .form-group label {
            display: block;
            margin-bottom: 10px; /* مسافة أكبر */
            font-weight: 700; /* خط أثقل */
            color: #2c3e50; /* أزرق غامق جدا */
            font-size: 1.1rem; /* حجم أكبر قليلا */
        }
        
        .form-group input[type="text"],
        .form-group input[type="password"] {
            width: 100%;
            padding: 16px 22px; /* بادينج أكبر */
            border: 1px solid #aebac9; /* حدود أغمق وأكثر تحديداً */
            border-radius: 10px; /* حواف دائرية أكبر */
            font-size: 18px; /* حجم خط أكبر */
            box-sizing: border-box;
            transition: all 0.4s ease-in-out; /* انتقال أكثر سلاسة */
            background-color: #fcfdfe; /* خلفية ناصعة البياض */
            color: #4a4a4a; /* لون نص داكن */
        }
        
        .form-group input[type="text"]:focus,
        .form-group input[type="password"]:focus {
            border-color: #4CAF50; /* أخضر زمردي عند التركيز */
            outline: none;
            box-shadow: 0 0 0 0.35rem rgba(76, 175, 80, 0.25); /* ظل تركيز أخضر أكبر */
        }
        
        .btn-primary {
            width: 100%;
            padding: 18px; /* بادينج أكبر */
            background: linear-gradient(to right, #4CAF50, #8BC34A); /* تدرج أخضر */
            color: #ffffff;
            border: none;
            border-radius: 10px; /* حواف دائرية أكبر */
            font-size: 20px; /* حجم خط أكبر */
            cursor: pointer;
            transition: all 0.4s ease-in-out; /* انتقال أكثر سلاسة */
            font-weight: 800; /* خط أثقل جدا */
            letter-spacing: 1px; /* تباعد أحرف مميز */
            box-shadow: 0 8px 30px rgba(76, 175, 80, 0.4); /* ظل زر أخضر قوي */
        }
        
        .btn-primary:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50); /* عكس التدرج عند التحويم */
            transform: translateY(-5px); /* حركة لأعلى عند التحويم */
            box-shadow: 0 12px 40px rgba(76, 175, 80, 0.55);
        }
        
        .error-message {
            color: #e74c3c; /* أحمر داكن */
            background-color: #ffebee; /* أحمر فاتح جدا */
            border: 1px solid #ffb2b2; /* حدود حمراء خفيفة */
            padding: 15px; /* بادينج أكبر */
            border-radius: 10px; /* حواف دائرية أكبر */
            text-align: center;
            margin-bottom: 25px; /* مسافة أكبر */
            font-size: 1.05rem; /* حجم خط أكبر قليلا */
            font-weight: 600;
        }
        
        .note {
            text-align: center;
            margin-top: 35px; /* مسافة أكبر */
            font-size: 1rem; /* حجم خط أكبر */
            color: #6c757d;
            line-height: 1.5;
        }
        
        .note strong {
            color: #2c3e50; /* أزرق غامق جدا */
            font-weight: 800; /* خط أثقل */
        }
        
        /* خلفية مجردة (اختياري) - لتأثير بصري إضافي */
        .login-container::before {
            content: '';
            position: absolute;
            top: -60%; /* أكبر لتأثير أفضل */
            right: -60%; /* أكبر */
            width: 220%; /* أكبر */
            height: 220%; /* أكبر */
            background: radial-gradient(circle at top left, rgba(76,175,80,0.15) 0%, transparent 40%), /* أخضر خفيف */
                                 radial-gradient(circle at bottom right, rgba(231,76,60,0.1) 0%, transparent 40%); /* أحمر خفيف */
            transform: rotate(45deg);
            z-index: -1;
            opacity: 0.7;
            transition: all 0.5s ease; /* انتقال سلس */
        }
        .login-container:hover::before {
             transform: rotate(50deg) scale(1.05); /* حركة خفيفة عند التحويم */
        }
    </style>
</head>
<body>
    <div class="login-container">
        <h2>تسجيل الدخول</h2>
        <?php if (!empty($error_message)): ?>
            <div class="error-message"><?php echo $error_message; ?></div>
        <?php endif; ?>
        <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="post">
            <div class="form-group">
                <label for="username">اسم المستخدم:</label>
                <input type="text" id="username" name="username" required autocomplete="off">
            </div>
            <div class="form-group">
                <label for="password">كلمة المرور:</label>
                <input type="password" id="password" name="password" required autocomplete="off">
            </div>
            <button type="submit" class="btn-primary">دخول</button>
        </form>
        <div class="note">
            <p><strong>ملاحظة:</strong> اسم المستخدم وكلمة المرور الافتراضية للمدير هما: <br>
            اسم المستخدم: <strong>admin</strong> | كلمة المرور: <strong>admin123</strong></p>
            <p>يرجى تغييرها بعد أول تسجيل دخول.</p>
        </div>
    </div>
<?php include 'footer.php'; ?>

<?php if ($play_logout_sound): ?>
    <audio id="logoutSound" src="assets/audio/logout.mp3" preload="auto"></audio>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var logoutSound = document.getElementById('logoutSound');
            // ** السطر الجديد هنا لإبطاء سرعة الصوت **
            logoutSound.playbackRate = 0.8; // يمكنك تغيير هذه القيمة (0.7، 0.6، إلخ)

            var playPromise = logoutSound.play();

            if (playPromise !== undefined) {
                playPromise.then(_ => {
                    // التشغيل تم بنجاح
                }).catch(error => {
                    console.log('تشغيل صوت الخروج تلقائياً فشل:', error);
                    // يمكنك إضافة زر أو رسالة هنا لتشغيل الصوت يدوياً إذا لزم الأمر
                });
            }
        });
    </script>
<?php endif; ?>
</body>
</html>