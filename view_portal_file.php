<?php
session_start();
require_once __DIR__ . '/db_config.php'; // تأكد من أن المسار صحيح

// التحقق من تسجيل الدخول (كما هو)
if (!isLoggedIn()) {
    $_SESSION['message'] = "يرجى تسجيل الدخول لعرض هذه الصفحة.";
    $_SESSION['message_type'] = "error";
    header("Location: portal_login.php");
    exit();
}

$file_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($file_id === 0) {
    $_SESSION['message'] = "معرف الملف غير صالح للعرض.";
    $_SESSION['message_type'] = "error";
    header("Location: student_portal_dashboard.php"); // يمكن التوجيه لصفحة مناسبة
    exit();
}

// جلب معلومات الملف الأساسية للعرض (الاسم الأصلي، نوع الملف)
$file_info = null;
try {
    $stmt = $conn->prepare("SELECT original_filename, file_mime_type FROM student_portal_files WHERE file_id = ? AND is_active = 1");
    if (!$stmt) {
        throw new Exception("خطأ في تحضير استعلام جلب معلومات الملف: " . $conn->error);
    }
    $stmt->bind_param("i", $file_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $file_info = $result->fetch_assoc();
    $stmt->close();
} catch (Exception $e) {
    error_log("Error fetching file info for view_portal_file: " . $e->getMessage());
    $_SESSION['message'] = "حدث خطأ أثناء جلب معلومات الملف.";
    $_SESSION['message_type'] = "error";
    header("Location: student_portal_dashboard.php"); // يمكن التوجيه لصفحة مناسبة
    exit();
}

if (!$file_info) {
    $_SESSION['message'] = "الملف غير موجود أو غير نشط.";
    $_SESSION['message_type'] = "error";
    header("Location: student_portal_dashboard.php"); // يمكن التوجيه لصفحة مناسبة
    exit();
}

$display_title = "معاينة الملف: " . htmlspecialchars($file_info['original_filename']);

// رسائل الفلاش (كما هو)
$message = '';
$message_type = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $display_title; ?></title>
    <link rel="stylesheet" href="css_local/tailwind.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="css_local/cairo_font.css">
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #f3f4f6;
            direction: rtl;
            text-align: right;
            color: #333;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .container {
            flex-grow: 1;
            padding: 2rem;
            max-width: 1200px;
            margin: 0 auto;
            width: 100%;
        }
        .header-controls {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            background-color: #ffffff;
            padding: 1rem 1.5rem;
            border-radius: 0.75rem;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            flex-wrap: wrap;
            gap: 1rem;
        }
        .header-controls h1 {
            font-size: 1.5rem;
            font-weight: bold;
            margin: 0;
            color: #343541;
            flex-grow: 1;
        }
        .action-buttons {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
        }
        .btn {
            background-color: #3b82f6;
            color: white;
            padding: 0.75rem 1.25rem;
            border-radius: 0.5rem;
            text-decoration: none;
            font-weight: bold;
            transition: background-color 0.2s, transform 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
        .btn:hover {
            background-color: #2563eb;
            transform: translateY(-2px);
        }
        .btn-green {
            background-color: #22c55e;
        }
        .btn-green:hover {
            background-color: #16a34a;
        }
        .btn-gray {
            background-color: #6b7280;
        }
        .btn-gray:hover {
            background-color: #4b5563;
        }
        .file-viewer-frame {
            border: 1px solid #e5e7eb;
            border-radius: 0.75rem;
            width: 100%;
            height: 80vh; /* ارتفاع مناسب للعرض */
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            background-color: #ffffff;
        }
        .flash-message {
            padding: 1rem;
            border-radius: 0.5rem;
            margin-bottom: 1rem;
            font-weight: bold;
            text-align: center;
        }
        .flash-message.success {
            background-color: #d1fae5;
            color: #065f46;
        }
        .flash-message.error {
            background-color: #fee2e2;
            color: #991b1b;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header-controls">
            <h1><?php echo $display_title; ?></h1>
            <div class="action-buttons">
                <a href="download_file.php?id=<?php echo htmlspecialchars($file_id); ?>&mode=download" class="btn btn-green">
                    <i class="fas fa-download"></i> تحميل
                </a>
                <button class="btn" onclick="printIframe()">
                    <i class="fas fa-print"></i> طباعة
                </button>
                <a href="student_portal_dashboard.php" class="btn btn-gray">
                    <i class="fas fa-arrow-right-from-bracket"></i> العودة
                </a>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="flash-message <?php echo $message_type; ?>"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <iframe id="fileViewer" class="file-viewer-frame" src="download_file.php?id=<?php echo htmlspecialchars($file_id); ?>&mode=inline" frameborder="0"></iframe>
    </div>

    <script>
        function printIframe() {
            const iframe = document.getElementById('fileViewer');
            try {
                // محاولة طباعة محتوى iframe مباشرة
                // هذا سيعمل إذا كان المتصفح يدعم الطباعة من iframes لنفس المصدر
                iframe.contentWindow.focus(); // نقل التركيز إلى iframe لضمان عمل print()
                iframe.contentWindow.print();
            } catch (e) {
                console.error("Failed to print iframe directly:", e);
                alert("قد لا تدعم بعض المتصفحات الطباعة المباشرة من المعاينة. يرجى محاولة تحميل الملف أولاً ثم طباعته.");
            }
        }
    </script>
</body>
</html>