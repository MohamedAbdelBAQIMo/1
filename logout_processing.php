<?php
// logout_processing.php
session_start(); // ابدأ الجلسة للوصول إلى متغيرات الجلسة

require_once __DIR__ . '/db_config.php'; // تأكد من أن هذا المسار صحيح لملف الاتصال بقاعدة البيانات ووظائف المساعدة

// احتفظ باسم المستخدم لتسجيل النشاط قبل مسح الجلسة
$username_for_log = isset($_SESSION['username']) ? $_SESSION['username'] : 'Unknown User';

// تسجيل نشاط تسجيل الخروج في قاعدة البيانات (يحدث هنا قبل تدمير الجلسة)
logActivity($conn, 'user_logout', 'User ' . $username_for_log . ' logged out successfully.');

// الآن وبعد أن قمنا بتسجيل النشاط، يمكننا تدمير الجلسة بأمان.
// مسح جميع متغيرات الجلسة
$_SESSION = array();

// إذا كانت الجلسة تستخدم الكوكيز، فاحذف الكوكي الخاص بالجلسة أيضاً.
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
session_destroy(); // تدمير الجلسة بالكامل على الخادم

// المتغيرات التي ستعرض على هذه الصفحة
$flash_message_content = 'تم تسجيل الخروج بنجاح.';
$sound_file_path = 'assets/audio/logout.mp3';
$playback_rate = 1; // سرعة الصوت، يمكنك تغييرها
$redirect_delay = 21000; // 3000 مللي ثانية = 3 ثوانٍ قبل التحويل

// إغلاق اتصال قاعدة البيانات (إذا لم يكن هناك استخدام آخر له)
$conn->close();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الخروج...</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="js_local/jquery.min.js"></script> <style>
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            color: #2c3e50;
            direction: rtl;
            text-align: center;
            background-image: linear-gradient(to top right, #eef2f6, #f8f9fa);
        }
        .flash-card {
            background-color: #ffffff;
            padding: 40px 60px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
            width: 100%;
            max-width: 500px;
            box-sizing: border-box;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .flash-card.success {
            border: 2px solid #28a745;
        }
        .flash-card h2 {
            font-size: 2.5rem;
            font-weight: 800;
            color: #28a745;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            justify-content: center; /* توسيط العنوان والأيقونة */
        }
        .flash-card h2 i {
            font-size: 1.2em;
        }
        .flash-card p {
            font-size: 1.2rem;
            color: #555;
            margin-bottom: 30px;
        }
        .loading-spinner {
            border: 5px solid #f3f3f3;
            border-top: 5px solid #28a745;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin-top: 20px;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* أنماط زر تشغيل الصوت */
        #playAudioBtn {
            background-color: #4CAF50;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            cursor: pointer;
            margin-top: 15px;
            font-size: 1.1rem;
            transition: background-color 0.3s ease;
            display: none; /* مخفي افتراضيًا وسيظهر في حالة الفشل */
        }
        #playAudioBtn:hover {
            background-color: #45a049;
        }
    </style>
</head>
<body>
    <div class="flash-card success">
        <h2><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($flash_message_content); ?></h2>
        <p>جاري تحويلك إلى صفحة تسجيل الدخول...</p>
        <div class="loading-spinner"></div>
        <button id="playAudioBtn">تشغيل صوت الخروج</button>
    </div>

    <audio id="logoutSound" src="<?php echo htmlspecialchars($sound_file_path); ?>" preload="auto"></audio>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var logoutSound = document.getElementById('logoutSound');
            logoutSound.playbackRate = <?php echo $playback_rate; ?>; // استخدام سرعة التشغيل من PHP

            var playPromise = logoutSound.play();

            if (playPromise !== undefined) {
                playPromise.then(_ => {
                    // التشغيل التلقائي نجح
                }).catch(error => {
                    // التشغيل التلقائي فشل، اعرض زر التشغيل اليدوي
                    console.log('Autoplay for logout sound failed:', error);
                    $('#playAudioBtn').show(); // أظهر الزر
                    $('#playAudioBtn').on('click', function() {
                        logoutSound.play();
                        $(this).hide(); // إخفاء الزر بعد التشغيل
                    });
                });
            } else {
                // للمتصفحات القديمة التي لا تدعم الـ Promises، اعرض الزر مباشرة
                $('#playAudioBtn').show();
                $('#playAudioBtn').on('click', function() {
                    logoutSound.play();
                    $(this).hide();
                });
            }
        });

        // إعادة التوجيه بعد التأخير المحدد
        setTimeout(function() {
            window.location.href = 'login.php';
        }, <?php echo $redirect_delay; ?>);
    </script>
</body>
</html>