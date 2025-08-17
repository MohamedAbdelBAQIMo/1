<?php
session_start();
// db_config.php لا يزال مطلوبًا لاتصال قاعدة البيانات والمعالجة الخلفية
require_once __DIR__ . '/db_config.php';
$user_features = getUserSubscriptionFeatures($conn);

if (!isset($user_features['ai_assistant']) || $user_features['ai_assistant'] !== true) {
    // توجيه المستخدم إذا لم يكن لديه الميزة
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى المساعد الذكي. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php"); // أو صفحة أخرى لإظهار رسالة الخطأ
    exit();
}

// تحقق من تسجيل الدخول
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// جلب الأوامر المتاحة من قاعدة البيانات لمرشد الأوامر
$ai_commands = [];
try {
    $stmt = $conn->prepare("SELECT command_keywords, description, target_page FROM ai_commands ORDER BY command_keywords ASC");
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $ai_commands[] = $row;
    }
    $stmt->close();
} catch (Exception $e) {
    error_log("Error fetching AI commands for guide: " . $e->getMessage());
    // يمكنك إضافة رسالة خطأ للمستخدم هنا إذا أردت
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>مساعدي الذكي - Smart Secretary</title>
    <link rel="stylesheet" href="css_local/tailwind.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="css_local/cairo_font.css">

    <style>
        /* الأنماط الأساسية والمشتركة لكل الصفحات (من style.css) */
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #f7f7f8;
            color: #343541;
            margin: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            direction: rtl;
            text-align: right;
            line-height: 1.5;
            overflow-x: hidden; /* لمنع ظهور شريط التمرير الأفقي بسبب اللوحة الجانبية */
        }
        .dark body {
            background-color: #343541;
            color: #ececf1;
        }

        /* أنماط الشريط الجانبي (للمراجع فقط إذا كان نظامك يستخدمه في صفحات أخرى) */
        .sidebar { /* قد لا يظهر هذا في ai_assistant.php مباشرة */
            width: 250px; background-color: #202123; color: #ececf1; padding: 20px; box-shadow: 4px 0 15px rgba(0, 0, 0, 0.4); height: 100vh; position: fixed; top: 0; right: 0; overflow-y: auto; border-left: 1px solid #3e3f4b; z-index: 1000;
        }
        .sidebar h2 { text-align: center; margin-bottom: 30px; color: #4CAF50; font-size: 26px; font-weight: 800; border-bottom: 2px solid #4a627a; padding-bottom: 15px; text-shadow: 1px 1px 3px rgba(0,0,0,0.3); }
        .sidebar ul { list-style: none; padding: 0; }
        .sidebar ul li { margin-bottom: 8px; }
        .sidebar ul li a { display: block; color: #cfcfd1; text-decoration: none; padding: 12px 15px; border-radius: 8px; transition: background-color 0.3s ease, color 0.3s ease; font-size: 1.1rem; font-weight: 600; display: flex; align-items: center; gap: 10px; }
        .sidebar ul li a i { color: #fbc02d; font-size: 1.2em; }
        .sidebar ul li a:hover, .sidebar ul li a.active { background-color: #3e3f4b; color: #ececf1; transform: none; box-shadow: none; }
        
        /* أنماط الهيدر */
        .main-content { /* قد لا يظهر في ai_assistant.php مباشرة */
            margin-right: 280px; padding: 30px; flex-grow: 1; max-width: calc(100% - 280px); box-sizing: border-box; overflow-x: hidden; display: flex; flex-direction: column;
        }
        .header { /* قد لا يظهر في ai_assistant.php مباشرة */
            background-color: #ffffff; padding: 20px 30px; border-radius: 15px; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08); margin-bottom: 40px; display: flex; justify-content: space-between; align-items: center; border: 1px solid #e0e6ed;
        }
        .header h1 { margin: 0; color: #2c3e50; font-size: 32px; font-weight: 800; text-shadow: 1px 1px 2px rgba(0,0,0,0.05); }
        .user-info { font-size: 18px; color: #555; font-weight: 600; }
        .user-info span { font-weight: 800; color: #4CAF50; }
        .user-info a { margin-right: 20px; color: #e74c3c; text-decoration: none; font-weight: 700; transition: color 0.3s ease, transform 0.2s ease; }
        .user-info a:hover { color: #c0392b; transform: translateY(-2px); }

        /* أنماط الـ Dashboard Cards (للمراجع فقط) */
        .dashboard-cards { /* قد لا يظهر في ai_assistant.php مباشرة */
            display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 30px; margin-bottom: 40px;
        }
        .card { /* قد لا يظهر في ai_assistant.php مباشرة */
            background-color: #ffffff; padding: 25px; border-radius: 15px; box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12); text-align: center; transition: transform 0.3s ease, box-shadow 0.3s ease; border: 1px solid #dcdfe4; position: relative; overflow: hidden;
        }
        .card:hover { transform: translateY(-8px); box-shadow: 0 15px 45px rgba(0, 0, 0, 0.18); }
        .card::before { content: ''; position: absolute; top: 0; right: 0; width: 0; height: 0; border-top: 30px solid #4CAF50; border-left: 30px solid transparent; z-index: 2; }
        .card h3 { margin-top: 0; margin-bottom: 12px; color: #2c3e50; font-size: 22px; font-weight: 700; letter-spacing: 0.5px; display: flex; align-items: center; justify-content: center; gap: 8px; }
        .card h3 i { font-size: 1.0em; color: #fbc02d; }
        .card .value { font-size: 42px; font-weight: 900; color: #4CAF50; line-height: 1.2; text-shadow: 1px 1px 2px rgba(0,0,0,0.1); }
        .card.expenses .value { color: #e74c3c; }
        .card.payments .value { color: #28a745; }
        .card.profit .value { color: #3498db; }

        /* أنماط رسائل الفلاش المشتركة (للمراجع فقط) */
        .flash-message { padding: 18px; margin-bottom: 30px; border-radius: 12px; font-weight: 700; text-align: center; font-size: 1.1rem; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .flash-message.success { background-color: #e8f5e9; color: #28a745; border: 1px solid #a8e6a8; }
        .flash-message.error { background-color: #ffebee; color: #e74c3c; border: 1px solid #ffb2b2; }
        .flash-message.info { background-color: #e3f2fd; color: #3498db; border: 1px solid #a8d9f5; }

        .footer { /* قد لا يظهر في ai_assistant.php مباشرة */
            text-align: center; padding: 20px; color: #6c757d; font-size: 14px; border-top: 1px solid #e9ecef; margin-top: auto;
        }

        /* أنماط جديدة لعداد الإشعارات */
        .notification-count {
            background-color: #da3e33; color: white; font-size: 0.75em; padding: 3px 7px; border-radius: 10px; margin-right: auto; min-width: 20px; text-align: center; font-weight: bold; display: inline-block; line-height: 1.2;
        }
        .header .notification-icon {
            position: relative; font-size: 1.4rem; color: #6a6a70; cursor: pointer; margin-left: 15px; transition: color 0.2s ease;
        }
        .header .notification-icon:hover { color: #343541; }
        .dark .header .notification-icon { color: #ececf1; }
        .dark .header .notification-icon:hover { color: #bbbbbb; }
        .header .notification-icon .count {
            top: -6px; right: -6px; background-color: #da3e33; font-size: 0.65rem; padding: 2px 6px;
        }

        /* أنماط مؤشر الكتابة (خاصة بالمساعد الذكي) */
        .dot-typing {
            position: relative; width: 7px; height: 7px; border-radius: 50%; background-color: #b0b0b0; animation: dot-typing 1.2s infinite ease-in-out;
        }
        .dot-typing::before, .dot-typing::after {
            content: ''; position: absolute; width: 7px; height: 7px; border-radius: 50%; background-color: #b0b0b0; animation: dot-typing 1.2s infinite ease-in-out;
        }
        .dot-typing::before { left: -10px; animation-delay: 0.1s; }
        .dot-typing::after { left: 10px; animation-delay: 0.2s; }
        @keyframes dot-typing {
            0% { background-color: #b0b0b0; transform: scale(1); }
            50% { background-color: #e0e0e0; transform: scale(1.1); }
            100% { background-color: #b0b0b0; transform: scale(1); }
        }

        /* أنميشن ظهور الرسائل (Fade In Up) - خاص بالمساعد الذكي */
        @keyframes fade-in-up {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fade-in-up { animation: fade-in-up 0.3s ease-out forwards; }

        /* تحسين شكل شريط التمرير (خاص بالمساعد الذكي) */
        #chat-box::-webkit-scrollbar { width: 5px; }
        #chat-box::-webkit-scrollbar-track { background: #f0f0f0; }
        #chat-box::-webkit-scrollbar-thumb { background: #bdbdbd; border-radius: 3px; }
        #chat-box::-webkit-scrollbar-thumb:hover { background: #969696; }

        /* الوضع الداكن لجميع الأنماط المخصصة */
        .dark #chat-box::-webkit-scrollbar-track { background: #2c2c2c; }
        .dark #chat-box::-webkit-scrollbar-thumb { background: #555555; }
        .dark .dot-typing, .dark .dot-typing::before, .dark .dot-typing::after { background-color: #bbbbbb; color: #bbbbbb; }
        .dark @keyframes dot-typing {
            0% { background-color: #bbbbbb; }
            50% { background-color: #dddddd; }
            100% { background-color: #bbbbbb; }
        }

        /* أنماط محددة لفقاعات الدردشة والمدخلات لتبدو مثل ChatGPT (فئات Tailwind مباشرة) */
        .chat-container {
            max-width: 800px;
            margin: 20px auto;
            background-color: #ffffff;
            box-shadow: 0 0px 15px rgba(0, 0, 0, 0.08);
            border-radius: 12px;
            display: flex;
            flex-direction: column;
            min-height: calc(100vh - 40px);
            overflow: hidden;
            position: relative;
        }
        .dark .chat-container {
            background-color: #343541;
            box-shadow: 0 0px 15px rgba(0, 0, 0, 0.3);
        }

        #chat-box {
            flex-grow: 1;
            height: auto;
            min-height: 400px;
            max-height: calc(100vh - 200px);
            background-color: transparent;
            border: none;
            padding: 20px;
            overflow-y: auto;
            margin-left: 0;
            transition: margin-left 0.3s ease-in-out;
        }
        .chat-box-expanded {
            margin-left: 280px !important;
        }

        /* منطقة الإدخال */
        .input-area {
            background-color: #ffffff;
            padding: 15px 20px;
            border-top: 1px solid #e0e0e0;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.05);
            transition: margin-left 0.3s ease-in-out;
            margin-left: 0;
        }
        .input-area-expanded {
            margin-left: 280px !important;
        }
        .dark .input-area {
            background-color: #343541;
            border-top: 1px solid #4a4b5b;
            box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.2);
        }

        .input-area input[type="text"] {
            flex-grow: 1;
            border: 1px solid #d1d5db;
            background-color: #f0f0f0;
            padding: 12px 18px;
            border-radius: 25px;
            font-size: 1rem;
            color: #343541;
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
            text-align: right; /* النص داخل حقل الإدخال لليمين */
        }
        .input-area input[type="text"]:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
        }
        .dark .input-area input[type="text"] {
            background-color: #4e4f60;
            border-color: #5c5d6e;
            color: #ececf1;
        }
        .dark .input-area input[type="text"]:focus {
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        .input-area input[type="text"]::placeholder {
            color: #9ca3af; /* لون placeholder */
        }
        .dark .input-area input[type="text"]::placeholder {
            color: #999;
        }


        .input-area button {
            background-color: #3b82f6;
            color: white;
            padding: 12px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.2s ease, transform 0.2s ease, box-shadow 0.2s ease;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            cursor: pointer;
            border: none;
            font-size: 1.1rem;
        }
        .input-area button:hover {
            background-color: #2563eb;
            transform: translateY(-1px);
        }
        .input-area button:active {
            transform: translateY(0);
        }
        .input-area button#voice-button {
            background-color: #22c55e;
        }
        .input-area button#voice-button:hover {
            background-color: #16a34a;
        }
        .input-area button.recording {
            background-color: #ef4444;
        }
        .input-area button.recording:hover {
            background-color: #dc2626;
        }

        /* أنماط مرشد الأوامر الجانبي */
        .command-guide-panel {
            position: fixed;
            top: 0;
            left: -280px;
            width: 270px;
            height: 100%;
            background-color: #f0f0f0;
            box-shadow: -4px 0 15px rgba(0, 0, 0, 0.2);
            padding: 20px;
            transition: left 0.3s ease-in-out;
            z-index: 100;
            overflow-y: auto;
            direction: rtl;
            text-align: right;
            border-right: 1px solid #e0e0e0;
        }
        .dark .command-guide-panel {
            background-color: #202123;
            box-shadow: -4px 0 15px rgba(0, 0, 0, 0.5);
            border-right: 1px solid #3e3f4b;
        }

        .command-guide-panel.open {
            left: 0;
        }

        .command-guide-toggle-button {
            position: fixed;
            top: 20px;
            left: 10px;
            background-color: #3b82f6;
            color: white;
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15);
            cursor: pointer;
            z-index: 101;
            transition: background-color 0.2s ease, transform 0.2s ease;
        }
        .command-guide-toggle-button:hover {
            background-color: #2563eb;
            transform: scale(1.05);
        }
        .command-guide-toggle-button .fa-arrow-left-long,
        .command-guide-toggle-button .fa-arrow-right-long {
            transition: transform 0.3s ease-in-out;
        }
        /* تعديل إظهار/إخفاء الأسهم */
        .command-guide-toggle-button .fa-arrow-left-long {
            display: block; /* السهم لليسار يظهر في البداية (لوحة مغلقة) */
        }
        .command-guide-toggle-button .fa-arrow-right-long {
            display: none; /* السهم لليمين يختفي في البداية */
        }
        .command-guide-toggle-button.open .fa-arrow-left-long {
            display: none; /* إخفاء سهم اليسار عند الفتح */
        }
        .command-guide-toggle-button.open .fa-arrow-right-long {
            display: block; /* إظهار سهم اليمين عند الفتح */
        }


        .command-guide-panel h3 {
            font-size: 1.5rem;
            font-weight: bold;
            color: #343541;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e0e0e0;
            text-align: center;
        }
        .dark .command-guide-panel h3 {
            color: #ececf1;
            border-bottom: 1px solid #4a4b5b;
        }

        .command-guide-list ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .command-guide-list li {
            /* هذه الأنماط تم استبدالها بفئات Tailwind مباشرة في HTML */
        }
        .command-guide-list li strong {
            /* هذه الأنماط تم استبدالها بفئات Tailwind مباشرة في HTML */
        }
        .command-guide-list li span {
            /* هذه الأنماط تم استبدالها بفئات Tailwind مباشرة في HTML */
        }

    </style>
</head>
<body>

<div class="chat-container">
    <h2 class="text-2xl md:text-3xl font-extrabold p-6 text-center text-gray-800 dark:text-gray-100 border-b border-gray-100 dark:border-gray-700">
        <i class="fas fa-robot text-blue-600 mr-3"></i> مساعدي الذكي
    </h2>

    <div id="chat-box" class="flex flex-col space-y-4">
        <div class="flex justify-start animate-fade-in-up">
            <div class="p-3 rounded-xl shadow-sm max-w-[80%] bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-100">
                <p class="text-sm md:text-base">مرحباً بك! أنا مساعدك الذكي هنا للإجابة على أسئلتك وتلقي أوامرك. يمكنك أيضاً رؤية قائمة بالأوامر المتاحة من الزر في الجانب الأيسر.</p>
            </div>
        </div>
        <div id="typing-indicator" class="flex justify-start hidden animate-fade-in-up">
            <div class="p-3 rounded-xl shadow-sm max-w-[80%] bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-100 flex items-center">
                <div class="dot-typing"></div>
                <span class="mr-3 text-sm italic">يكتب...</span>
            </div>
        </div>
    </div>

    <div class="input-area">
        <input type="text" id="user-input" placeholder="اكتب رسالتك هنا...">
        <button id="send-button">
            <i class="fas fa-paper-plane"></i>
        </button>
        <button id="voice-button">
            <i class="fas fa-microphone"></i>
        </button>
    </div>
</div>

<div id="command-guide-panel" class="command-guide-panel">
    <h3><i class="fas fa-list-check ml-2"></i> مرشد الأوامر</h3>
    <div class="command-guide-list">
        <ul>
            <?php if (!empty($ai_commands)): ?>
                <?php foreach ($ai_commands as $cmd):
                    // عرض أول كلمة مفتاحية كاسم للأمر
                    $command_name = explode(',', $cmd['command_keywords'])[0];
                ?>
                    <li data-command="<?php echo htmlspecialchars($command_name); ?>"
                        class="bg-white hover:bg-gray-50 text-gray-800 dark:bg-gray-700 dark:hover:bg-gray-600 dark:text-gray-100
                                border border-gray-200 dark:border-gray-600 rounded-lg p-3 mb-2 cursor-pointer shadow-sm
                                transition duration-200 ease-in-out transform hover:scale-105">
                        <strong class="block text-blue-600 dark:text-blue-400 text-lg mb-1"><?php echo htmlspecialchars($command_name); ?></strong>
                        <span class="block text-gray-600 dark:text-gray-300 text-sm"><?php echo htmlspecialchars($cmd['description']); ?></span>
                    </li>
                <?php endforeach; ?>
            <?php else: ?>
                <li><p class="text-sm text-gray-600 dark:text-gray-400">لا توجد أوامر متاحة حالياً.</p></li>
            <?php endif; ?>
        </ul>
    </div>
</div>

<button id="command-guide-toggle" class="command-guide-toggle-button">
    <i class="fas fa-arrow-left-long"></i> <i class="fas fa-arrow-right-long"></i> </button>

<script src="js_local/jquery.min.js"></script>

<script>
$(document).ready(function() {
    const chatBox = $('#chat-box');
    const userInput = $('#user-input');
    const sendButton = $('#send-button');
    const voiceButton = $('#voice-button');
    const typingIndicator = $('#typing-indicator');
    const commandGuidePanel = $('#command-guide-panel');
    const commandGuideToggle = $('#command-guide-toggle');
    const chatContainer = $('.chat-container');
    const inputArea = $('.input-area');

    // وظيفة لإضافة رسالة إلى صندوق الدردشة مع تأثير الظهور
    function addMessage(sender, message) {
        let messageClass = sender === 'user' ? 'justify-end' : 'justify-start';
        // فئات Tailwind للفقاعات
        let bubbleClasses = sender === 'user' ?
            'p-3 rounded-xl shadow-sm max-w-[80%] bg-blue-500 text-white' :
            'p-3 rounded-xl shadow-sm max-w-[80%] bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-100';

        const messageElement = $(`
            <div class="flex ${messageClass} animate-fade-in-up">
                <div class="${bubbleClasses}">
                    <p class="text-sm md:text-base">${message}</p>
                </div>
            </div>
        `);

        chatBox.append(messageElement);
        chatBox.scrollTop(chatBox[0].scrollHeight); // التمرير لأسفل تلقائياً
    }

    sendButton.on('click', sendMessage);
    userInput.on('keypress', function(e) {
        if (e.which === 13) { // Enter key
            sendMessage();
        }
    });

    function sendMessage() {
        const query = userInput.val().trim();
        if (query === '') return;

        addMessage('user', query);
        userInput.val(''); // مسح مربع الإدخال

        typingIndicator.removeClass('hidden'); // إظهار مؤشر الكتابة
        chatBox.scrollTop(chatBox[0].scrollHeight); // التمرير لأسفل ليرى المستخدم مؤشر الكتابة

        $.ajax({
            url: 'process_ai_query.php',
            method: 'POST',
            data: { query: query },
            dataType: 'json',
            success: function(response) {
                typingIndicator.addClass('hidden'); // إخفاء مؤشر الكتابة

                if (response.status === 'navigate') {
                    addMessage('assistant', response.message);
                    setTimeout(() => {
                        window.location.href = response.target_url; // توجيه المتصفح للصفحة المطلوبة
                    }, 1500); // تأخير بسيط للسماح للمستخدم بقراءة رسالة التوجيه
                } else if (response.status === 'success') {
                    addMessage('assistant', response.message);
                } else {
                    addMessage('assistant', 'عذراً، حدث خطأ: ' + (response.message || 'خطأ غير معروف.'));
                }
            },
            error: function(xhr, status, error) {
                typingIndicator.addClass('hidden'); // إخفاء مؤشر الكتابة في حالة الخطأ
                console.error('AJAX Error:', status, error, xhr.responseText);
                addMessage('assistant', 'عذراً، لا يمكنني التواصل مع الخادم في الوقت الحالي.');
            }
        });
    }

    // وظيفة للتعرف على الكلام (للأوامر الصوتية)
    if ('webkitSpeechRecognition' in window) {
        const recognition = new webkitSpeechRecognition();
        recognition.continuous = false;
        recognition.lang = 'ar-SA';

        recognition.onstart = function() {
            voiceButton.find('i').removeClass('fa-microphone').addClass('fa-spinner fa-spin');
            voiceButton.addClass('recording').removeClass('bg-green-600 hover:bg-green-700');
            typingIndicator.removeClass('hidden');
            chatBox.scrollTop(chatBox[0].scrollHeight);
        };

        recognition.onresult = function(event) {
            const transcript = event.results[0][0].transcript;
            userInput.val(transcript);
            sendMessage();
        };

        recognition.onerror = function(event) {
            typingIndicator.addClass('hidden');
            console.error('Speech recognition error:', event.error);
            addMessage('assistant', 'عذراً، لم أتمكن من فهم الكلام. يرجى المحاولة مرة أخرى.');
            voiceButton.find('i').removeClass('fa-spinner fa-spin').addClass('fa-microphone');
            voiceButton.removeClass('recording').addClass('bg-green-600 hover:bg-green-700');
        };

        recognition.onend = function() {
            voiceButton.find('i').removeClass('fa-spinner fa-spin').addClass('fa-microphone');
            voiceButton.removeClass('recording').addClass('bg-green-600 hover:bg-green-700');
            if (userInput.val().trim() === '' && !typingIndicator.hasClass('hidden')) {
                typingIndicator.addClass('hidden');
            }
        };

        voiceButton.on('click', function() {
            recognition.start();
        });
    } else {
        voiceButton.hide();
        console.warn('Web Speech API is not supported in this browser.');
    }

    // منطق إظهار/إخفاء مرشد الأوامر
    commandGuideToggle.on('click', function() {
        commandGuidePanel.toggleClass('open');
        commandGuideToggle.toggleClass('open');
        if (commandGuidePanel.hasClass('open')) {
            chatContainer.addClass('chat-box-expanded');
            inputArea.addClass('input-area-expanded');
            commandGuideToggle.find('.fa-arrow-left-long').hide();
            commandGuideToggle.find('.fa-arrow-right-long').show();
        } else {
            chatContainer.removeClass('chat-box-expanded');
            inputArea.removeClass('input-area-expanded');
            commandGuideToggle.find('.fa-arrow-left-long').show();
            commandGuideToggle.find('.fa-arrow-right-long').hide();
        }
    });

    // عند النقر على أمر من القائمة، يتم إدخاله في مربع الإدخال
    $('.command-guide-list li').on('click', function() {
        const command = $(this).data('command');
        userInput.val(command);
        commandGuideToggle.click(); // إغلاق اللوحة بعد اختيار الأمر
        userInput.focus(); // تركيز على مربع الإدخال
    });

    // إغلاق اللوحة الجانبية عند النقر خارجها
    $(document).on('click', function(event) {
        if (commandGuidePanel.hasClass('open') && !$(event.target).closest('#command-guide-panel').length && !$(event.target).closest('#command-guide-toggle').length) {
            commandGuideToggle.click();
        }
    });
});
</script>

</body>
</html>