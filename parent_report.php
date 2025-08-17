<?php
// parent_report.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/StudentReporter.php';
require_once __DIR__ . '/functions.php';

// --- Security Check ---
redirectIfNotLoggedIn();

$current_user_id = $_SESSION['user_id'];
$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();

$user_features = getUserSubscriptionFeatures($conn);

if (!isset($user_features['parent_portal']) || $user_features['parent_portal'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى تقرير ولي الأمر. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}
// --- End Security Check ---

// --- تحديد المعلم المستهدف لعمليات الفلترة من جدول `teachers` ---
$target_teacher_profile_id = null;
if (!$is_admin) {
    $effective_user_id = $is_teacher ? $current_user_id : (isSecretary() ? getReportsToUserId($conn, $current_user_id) : null);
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

$reporter = new StudentReporter($conn, $target_teacher_profile_id, $is_admin);

$students_list = $reporter->getAllStudents();

$selected_student_id = isset($_GET['student_id']) ? $reporter->sanitizeInput($_GET['student_id']) : '';
$searched_student_code = isset($_GET['student_code_search']) ? $reporter->sanitizeInput($_GET['student_code_search']) : '';

$student_data = null;
if (!empty($selected_student_id)) {
    $student_data = $reporter->getStudentProfile($selected_student_id);
} elseif (!empty($searched_student_code)) {
    $student_id_by_code = $reporter->getStudentIdByCode($searched_student_code);
    if ($student_id_by_code) {
        $student_data = $reporter->getStudentProfile($student_id_by_code);
        $selected_student_id = $student_id_by_code;
    } else {
        $student_data = ['error' => 'الطالب غير موجود بهذا الكود أو ليس لديك صلاحية الوصول إليه.'];
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تقرير ولي الأمر: <?php echo htmlspecialchars($student_data['name'] ?? 'الطالب'); ?> - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Add your CSS styles here as they were provided in the original file */
        /* ... All CSS code remains unchanged ... */
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6;
            margin: 0;
            display: flex;
            direction: rtl;
            text-align: right;
            color: #2c3e50;
            min-height: 100vh;
            flex-direction: column;
            line-height: 1.6;
        }

        .sidebar {
            width: 250px;
            background-color: #2c3b41;
            color: #ffffff;
            padding: 20px;
            box-shadow: 4px 0 15px rgba(0, 0, 0, 0.2);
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
            margin-bottom: 30px;
            color: #4CAF50;
            font-size: 26px;
            font-weight: 800;
            border-bottom: 2px solid #4a627a;
            padding-bottom: 15px;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.3);
        }
        .sidebar ul {
            list-style: none;
            padding: 0;
        }
        .sidebar ul li {
            margin-bottom: 8px;
        }
        .sidebar ul li a {
            display: block;
            color: #e0e0e0;
            text-decoration: none;
            padding: 14px 20px;
            border-radius: 10px;
            transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease;
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .sidebar ul li a i {
            color: #fbc02d;
            font-size: 1.2em;
        }
        .sidebar ul li a:hover, .sidebar ul li a.active {
            background-color: #4CAF50;
            color: #ffffff;
            transform: translateX(-5px);
            box-shadow: 2px 2px 10px rgba(0, 123, 255, 0.3);
        }
        .sidebar ul li a.active i {
            color: #ffffff;
        }
        .main-content {
            margin-right: 250px;
            padding: 30px;
            flex-grow: 1;
            width: calc(100% - 250px);
            display: flex;
            flex-direction: column;
        }
        .header {
            background-color: #ffffff;
            padding: 20px 30px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid #e0e6ed;
        }
        .header h1 {
            margin: 0;
            color: #2c3e50;
            font-size: 32px;
            font-weight: 800;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
        }
        .user-info {
            font-size: 18px;
            color: #555;
            font-weight: 600;
        }
        .user-info span {
            font-weight: 800;
            color: #4CAF50;
        }
        .user-info a {
            margin-right: 20px;
            color: #e74c3c;
            text-decoration: none;
            font-weight: 700;
            transition: color 0.3s ease, transform 0.2s ease;
        }
        .user-info a:hover {
            color: #c0392b;
            transform: translateY(-2px);
        }

        .filter-section {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            margin-bottom: 40px;
            display: flex;
            gap: 30px;
            flex-wrap: wrap;
            align-items: flex-end;
            border: 1px solid #dcdfe4;
            transition: all 0.3s ease;
        }
        .filter-section:hover {
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
        }
        .filter-group {
            flex: 1;
            min-width: 280px;
        }
        .filter-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        .filter-section select,
        .filter-section input[type="text"],
        .filter-section button {
            width: 100%;
            padding: 14px 20px;
            border: 1px solid #aebac9;
            border-radius: 10px;
            font-size: 18px;
            box-sizing: border-box;
            background-color: #fcfdfe;
            transition: all 0.4s ease-in-out;
        }
        .filter-section select:focus,
        .filter-section input[type="text"]:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 0.3rem rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .filter-section button {
            background: linear-gradient(to right, #4CAF50, #8BC34A);
            color: white;
            border: none;
            padding: 0;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 800;
            box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4);
            font-size: 19px;
            transition: all 0.4s ease-in-out;
            padding: 14px 20px;
        }
        .filter-section button:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50);
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(76, 175, 80, 0.5);
        }

        .report-section-header {
            background: linear-gradient(to right, #2c3e50, #34495e);
            color: white;
            padding: 25px 35px;
            border-radius: 15px;
            margin-bottom: 40px;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.25);
            text-align: center;
            position: relative;
            overflow: hidden;
            border: 1px solid #4a627a;
        }
        .report-section-header h2 {
            margin: 0;
            font-size: 38px;
            font-weight: 900;
            text-shadow: 2px 2px 5px rgba(0,0,0,0.4);
            position: relative;
            z-index: 2;
            letter-spacing: 1.5px;
            line-height: 1.2;
        }
        .report-section-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: url('data:image/svg+xml;utf8,<svg width="100" height="100" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg"><circle cx="10" cy="10" r="2" fill="rgba(255,255,255,0.1)"/><circle cx="50" cy="50" r="2" fill="rgba(255,255,255,0.1)"/><circle cx="90" cy="90" r="2" fill="rgba(255,255,255,0.1)"/><circle cx="90" cy="10" r="2" fill="rgba(255,255,255,0.1)"/><circle cx="10" cy="90" r="2" fill="rgba(255,255,255,0.1)"/></svg>') repeat;
            opacity: 0.8;
            z-index: 1;
        }

        .section-card {
            background-color: #ffffff;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            margin-bottom: 40px;
            border: 1px solid #dcdfe4;
            overflow: hidden;
            position: relative;
            transition: all 0.3s ease;
        }
        .section-card:hover {
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
        }
        .section-card::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 0;
            height: 0;
            border-top: 35px solid #4CAF50;
            border-left: 35px solid transparent;
            z-index: 2;
        }
        .section-card h3 {
            color: #2c3e50;
            margin-top: 0;
            margin-bottom: 25px;
            border-bottom: 3px solid #e0e6ed;
            padding-bottom: 15px;
            font-size: 28px;
            font-weight: 800;
            display: flex;
            align-items: center;
            gap: 12px;
            line-height: 1.2;
        }
        .section-card h3 i {
            color: #fbc02d;
            font-size: 26px;
        }
        .section-card p {
            margin-bottom: 12px;
            font-size: 18px;
            color: #4a4a4a;
            line-height: 1.8;
        }
        .section-card p strong {
            color: #222;
            margin-left: 10px;
            font-weight: 800;
        }
        .section-card .fees-status {
            font-weight: bold;
            font-size: 19px;
        }
        .section-card .fees-status.paid { color: #28a745; }
        .section-card .fees-status.unpaid { color: #dc3545; }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 25px;
            margin-top: 30px;
            margin-bottom: 30px;
        }
        .summary-item {
            background-color: #e3f2fd;
            border: 1px solid #bbdefb;
            padding: 25px;
            border-radius: 12px;
            text-align: center;
            font-size: 17px;
            color: #1a237e;
            font-weight: 600;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }
        .summary-item:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        .summary-item i {
            font-size: 2.2em;
            margin-bottom: 10px;
            color: #3f51b5;
        }
        .summary-item .value {
            font-size: 34px;
            font-weight: 900;
            margin-top: 10px;
            color: #3f51b5;
        }
        .summary-item.green-bg { background-color: #e8f5e9; color: #1b5e20; }
        .summary-item.green-bg .value { color: #2e7d32; }
        .summary-item.green-bg i { color: #28a745; }

        .summary-item.red-bg { background-color: #ffebee; color: #b71c1c; }
        .summary-item.red-bg .value { color: #c62828; }
        .summary-item.red-bg i { color: #e74c3c; }

        .summary-item.orange-bg { background-color: #fff3e0; color: #e65100; }
        .summary-item.orange-bg .value { color: #ff6f00; }
        .summary-item.orange-bg i { color: #f39c12; }

        .summary-item.purple-bg { background-color: #f3e5f5; color: #4a148c; }
        .summary-item.purple-bg .value { color: #6a1b9a; }
        .summary-item.purple-bg i { color: #9c27b0; }

        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 25px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            border-radius: 10px;
            overflow: hidden;
        }
        .report-table th, .report-table td {
            padding: 18px;
            border: 1px solid #e0e6ed;
            text-align: right;
            font-size: 17px;
            color: #4a4a4a;
        }
        .report-table th {
            background-color: #eef2f6;
            font-weight: 700;
            color: #2c3e50;
            border-bottom: 3px solid #d0d8e2;
            font-size: 1.1rem;
        }
        .report-table tr:nth-child(even) {
            background-color: #fbfdff;
        }
        .report-table tr:hover {
            background-color: #eaf6ff;
        }

        .print-button-container {
            text-align: left;
            margin-bottom: 40px;
        }
        .print-button {
            padding: 14px 30px;
            background: linear-gradient(to right, #607d8b, #78909c);
            color: white;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-size: 19px;
            font-weight: 700;
            transition: background-color 0.3s ease, transform 0.2s ease, box-shadow 0.3s ease;
            box-shadow: 0 6px 20px rgba(96, 125, 139, 0.4);
        }
        .print-button:hover {
            background: linear-gradient(to right, #78909c, #607d8b);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(96, 125, 139, 0.5);
        }
        .print-button i {
            margin-left: 10px;
        }

        .no-data {
            text-align: center;
            padding: 40px;
            font-size: 20px;
            color: #a0a0a0;
            background-color: #ffffff;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            border: 1px solid #dcdfe4;
        }

        @media print {
            body {
                background-color: #fff !important;
                color: #000 !important;
                margin: 0 !important;
                padding: 0 !important;
                display: block !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                font-family: 'Cairo', sans-serif !important;
                font-size: 10pt !important;
                line-height: 1.3 !important;
            }
            .sidebar, .header, .filter-section, .print-button-container, footer {
                display: none !important;
            }
            .main-content {
                margin: 0 !important;
                padding: 15px !important;
                width: 100% !important;
                box-shadow: none !important;
                border: none !important;
            }
            .report-section-header h2 {
                font-size: 1.5rem !important;
                padding: 10px !important;
                margin-bottom: 15px !important;
                background: none !important;
                color: #000 !important;
                text-shadow: none !important;
                border: 1px solid #ccc !important;
                border-radius: 5px !important;
            }
            .report-section-header::before { display: none !important; }

            .section-card {
                box-shadow: none !important;
                border: 1px solid #ccc !important;
                background-color: #fff !important;
                color: #000 !important;
                margin-bottom: 15px !important;
                padding: 15px !important;
                position: static !important;
                border-radius: 5px !important;
            }
            .section-card::before { display: none !important; }

            .section-card h3 {
                font-size: 1.2rem !important;
                margin-bottom: 10px !important;
                padding-bottom: 5px !important;
                border-bottom: 1px solid #ddd !important;
                color: #000 !important;
            }
            .section-card h3 i { color: #000 !important; font-size: 1.1rem !important; }

            .section-card p, .report-table th, .report-table td, .summary-item {
                font-size: 0.9rem !important;
                line-height: 1.3 !important;
            }
            .section-card p strong { color: #333 !important; }

            .summary-grid {
                display: block !important;
                gap: 0 !important;
                margin-top: 10px !important;
                margin-bottom: 10px !important;
            }
            .summary-item {
                box-shadow: none !important;
                border: 1px solid #e0e0e0 !important;
                background-color: #f8f8f8 !important;
                color: #000 !important;
                margin-bottom: 5px !important;
                padding: 10px !important;
                border-radius: 5px !important;
                text-align: right !important;
            }
            .summary-item .value {
                font-size: 1.2rem !important;
                color: #333 !important;
                display: inline-block;
                margin-top: 0 !important;
                margin-right: 5px;
            }
            .fees-status.paid { color: #008000 !important; }
            .fees-status.unpaid { color: #FF0000 !important; }

            .report-table {
                box-shadow: none !important;
                border: 1px solid #ccc !important;
                margin-top: 15px !important;
            }
            .report-table th, .report-table td {
                padding: 8px !important;
                border-color: #ccc !important;
                background-color: #f8f8f8 !important;
                color: #000 !important;
            }
            .report-table th {
                background-color: #eee !important;
                border-bottom: 1px solid #ccc !important;
            }
            .report-table tr:nth-child(even) {
                background-color: #e8e8e8 !important;
            }
            .section-card {
                page-break-inside: avoid;
            }
            .report-table {
                page-break-inside: avoid;
            }

            @page {
                margin: 0.25in;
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
            <?php if (isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
                <li><a href="subscriptions.php"><i class="fas fa-handshake"></i> إدارة الاشتراكات</a></li> <?php endif; ?>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>تقرير ولي الأمر: أداء الطالب</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars($_SESSION['role']); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <div class="filter-section">
            <form method="GET" action="">
                <div class="filter-group">
                    <label for="student_id"><i class="fas fa-user-graduate"></i> اختر طالباً بالاسم:</label>
                    <select id="student_id" name="student_id">
                        <option value="">-- اختر طالباً لعرض التقرير --</option>
                        <?php foreach ($students_list as $student): ?>
                            <option value="<?php echo $student['id']; ?>" <?php echo ($selected_student_id == $student['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($student['name'] . ' (' . $student['student_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="student_code_search"><i class="fas fa-barcode"></i> أو ابحث بكود الطالب:</label>
                    <input type="text" id="student_code_search" name="student_code_search" placeholder="أدخل كود الطالب" value="<?php echo htmlspecialchars($searched_student_code); ?>">
                </div>
                <div class="filter-group">
                    <button type="submit"><i class="fas fa-file-alt"></i> عرض التقرير</button>
                </div>
            </form>
        </div>

        <?php if ($student_data): ?>
        <?php if (isset($student_data['error'])): ?>
            <p class="no-data"><?php echo htmlspecialchars($student_data['error']); ?></p>
        <?php else: ?>
        <div class="print-button-container">
            <button class="print-button" onclick="window.print()">
                <i class="fas fa-print"></i> طباعة التقرير
            </button>
        </div>

        <div class="report-section-header">
            <h2>تقرير مفصل للطالب: <?php echo htmlspecialchars($student_data['name']); ?> (<?php echo htmlspecialchars($student_data['student_code']); ?>)</h2>
        </div>

        <div class="section-card student-info-box">
            <h3><i class="fas fa-user-circle"></i> البيانات الأساسية للطالب</h3>
            <p><strong><i class="fas fa-user"></i> اسم الطالب:</strong> <span><?php echo htmlspecialchars($student_data['name']); ?></span></p>
            <p><strong><i class="fas fa-id-card"></i> كود الطالب:</strong> <span><?php echo htmlspecialchars($student_data['student_code']); ?></span></p>
            <p><strong><i class="fas fa-users-class"></i> الفصل/المجموعة:</strong> <span><?php echo htmlspecialchars($student_data['class_name'] ? $student_data['class_name'] . ' (' . $student_data['class_code'] . ')' : 'غير محدد'); ?></span></p>
            <p><strong><i class="fas fa-chalkboard-teacher"></i> المعلم المسؤول:</strong> <span><?php echo htmlspecialchars($student_data['teacher_name'] ?? 'غير محدد'); ?></span></p> <p><strong><i class="fas fa-phone"></i> هاتف الطالب:</strong> <span><?php echo htmlspecialchars($student_data['phone']); ?></span></p>
            <p><strong><i class="fas fa-phone-alt"></i> هاتف ولي الأمر:</strong> <span><?php echo htmlspecialchars($student_data['parent_phone_number'] ?? 'غير متوفر'); ?></span></p>
            <p><strong><i class="fas fa-map-marker-alt"></i> العنوان:</strong> <span><?php echo htmlspecialchars($student_data['address']); ?></span></p>
            <p><strong><i class="fas fa-money-bill-wave"></i> إجمالي المصاريف الكلية:</strong> <span><?php echo number_format($student_data['total_fees'], 2); ?> جنيه</span></p>
            <p><strong><i class="fas fa-money-check-alt"></i> المبلغ المدفوع:</strong> <span><?php echo number_format($student_data['paid_fees'], 2); ?> جنيه</span></p>
            <p><strong><i class="fas fa-hand-holding-usd"></i> المبلغ المتبقي:</strong> <span class="fees-status <?php echo (($student_data['total_fees'] - $student_data['paid_fees']) <= 0) ? 'paid' : 'unpaid'; ?>">
                <?php echo number_format($student_data['total_fees'] - $student_data['paid_fees'], 2); ?> جنيه
                <div class="flex items-center text-black-700 dark:text-black-300 text-lg">
                    <strong class="text-black-900 dark:text-black-100 ml-2 min-w-[120px] font-semibold">تاريخ الانضمام:</strong> <span><?php echo !empty($student_data['created_at']) ? htmlspecialchars(date('Y-m-d', strtotime($student_data['created_at']))) : 'غير محدد'; ?></span>
                </div>
            </span></p>
            <p><strong><i class="fas fa-credit-card"></i> حالة الدفع:</strong> <span class="fees-status <?php echo ($student_data['is_fees_paid']) ? 'paid' : 'unpaid'; ?>">
                <?php echo ($student_data['is_fees_paid']) ? 'تم الدفع بالكامل' : 'مطلوب دفع'; ?>
            </span></p>
        </div>

        <div class="section-card report-table-section">
            <h3><i class="fas fa-wallet"></i> كشف حساب الدفعات</h3>
            <?php if (!empty($student_data['payments'])): ?>
            <table class="report-table">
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

        <div class="section-card report-table-section">
            <h3><i class="fas fa-graduation-cap"></i> سجل الدرجات</h3>
            <?php if (!empty($student_data['grades'])): ?>
            <div class="summary-grid">
                <div class="summary-item purple-bg">
                    <i class="fas fa-chart-line"></i> متوسط درجات الطالب الكلي: <div class="value"><?php echo $student_data['avg_grade']; ?></div>
                </div>
            </div>
            <table class="report-table">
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

        <div class="section-card report-table-section">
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
        
        <div class="section-card report-table-section">
            <h3><i class="fas fa-history"></i> سجل الحضور المفصل</h3>
            <?php if (!empty($student_data['detailed_attendance'])): ?>
            <table class="report-table">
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
                        <td><?php echo htmlspecialchars($attendance['notes'] ?: 'لا يوجد'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">لا يوجد سجل حضور مفصل لهذا الطالب.</p>
            <?php endif; ?>
        </div>
        <div class="section-card report-table-section">
            <h3><i class="fas fa-exclamation-triangle"></i> الإنذارات والملاحظات</h3>
            <?php if (!empty($student_data['warnings'])): ?>
            <table class="report-table">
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

        <div class="section-card report-table-section">
            <h3><i class="fas fa-comments"></i> سجل التواصل مع ولي الأمر</h3>
            <?php if (!empty($student_data['parent_communications'])): ?>
            <table class="report-table">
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

        
        <div class="section-card report-table-section">
            <h3><i class="fas fa-book-open"></i> الواجبات المنزلية</h3>
            <?php if (!empty($student_data['homework'])): ?>
            <table class="report-table">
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
        <?php endif; /* End of check for $student_data['error'] */ ?>
        <?php else: ?>
            <p class="no-data">الرجاء اختيار طالب من القائمة أو البحث بكود الطالب لعرض تقرير أدائه الشامل.</p>
        <?php endif; ?>

        <div class="footer">
            <p>&copy; 2025 عبدالباقى كود آرت. جميع الحقوق محفوظة.</p>
        </div>
    </div>
</body>
</html>