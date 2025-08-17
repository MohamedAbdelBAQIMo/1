<?php
// users.php
require_once 'db_config.php';
redirectIfNotLoggedIn();
redirectIfNotAdmin();


// معالجة عمليات الحذف
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $user_id = sanitizeInput($_GET['id']);

    // منع حذف حساب المدير الحالي أو المستخدم رقم 1 (admin)
    if ($user_id == $_SESSION['user_id'] || $user_id == 1) { // يفترض أن ID 1 هو المستخدم الأولي admin
        $_SESSION['message'] = "لا يمكنك حذف حساب المدير الحالي أو الحساب الإداري الرئيسي.";
        $_SESSION['message_type'] = "error";
    } else {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        if ($stmt->execute()) {
            $_SESSION['message'] = "تم حذف المستخدم بنجاح.";
            $_SESSION['message_type'] = "success";
        } else {
            $_SESSION['message'] = "خطأ في حذف المستخدم: " . $conn->error;
            $_SESSION['message_type'] = "error";
        }
        $stmt->close();
    }
    header("Location: users.php");
    exit();
}

// استعلام لجلب بيانات المستخدمين
$sql = "SELECT id, username, role, created_at FROM users";

$conditions = [];
$params = [];
$param_types = "";

// معالجة البحث
if (isset($_GET['search']) && !empty($_GET['search'])) {
    $conditions[] = "username LIKE ?";
    $params[] = "%" . sanitizeInput($_GET['search']) . "%";
    $param_types .= "s";
}
if (isset($_GET['role']) && !empty($_GET['role'])) {
    $conditions[] = "role = ?";
    $params[] = sanitizeInput($_GET['role']);
    $param_types .= "s";
}


if (!empty($conditions)) {
    $sql .= " WHERE " . implode(" AND ", $conditions);
}

$sql .= " ORDER BY username ASC";

$users = [];
if (!empty($params)) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($param_types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    $stmt->close();
} else {
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $users[] = $row;
        }
    }
}

// معالجة رسائل الفلاش
$message = '';
$message_type = '';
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
    <title>إدارة المستخدمين - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* الأنماط الأساسية والمشتركة لكل الصفحات */
        html, body { /* **تم التعديل هنا** - نطبق min-height و flex على html و body معًا */
            height: 100%; /* عشان min-height: 100vh يشتغل صح */
            margin: 0;
            padding: 0;
            box-sizing: border-box; /* ده مهم لكل العناصر */
        }
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6; /* لون خلفية فاتح وناعم جدا */
            display: flex;
            flex-direction: column; /* لجعل العناصر تتكدس رأسياً */
            direction: rtl;
            text-align: right;
            color: #2c3e50; /* لون نص أساسي أزرق غامق */
            line-height: 1.6;
            position: relative; /* عشان الفوتر اللي absolute يتموضع بالنسبة للـ body */
            padding-bottom: 120px; /* مساحة كافية للفوتر الثابت في الأسفل (حوالي 120-150px كويسة) */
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
        /* أنماط مشتركة للعناصر التحكم (controls) */
        .controls {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px; /* مسافة أكبر */
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            border: 1px solid #dcdfe4;
            transition: all 0.3s ease;
        }
        .controls:hover {
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12); /* ظل أكبر عند التحويم */
        }
        /* أنماط فلاتر المستخدمين (user-filters) */
        .user-filters {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px; /* حواف دائرية أكبر */
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08); /* ظل أقوى */
            margin-bottom: 30px; /* مسافة أكبر */
            display: flex;
            gap: 25px; /* مسافة أكبر */
            flex-wrap: wrap;
            align-items: flex-end;
            border: 1px solid #dcdfe4; /* حدود خفيفة */
            transition: all 0.3s ease;
        }
        .user-filters:hover {
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12); /* ظل أكبر عند التحويم */
        }
        .user-filters .filter-group {
            flex: 1;
            min-width: 180px;
        }
        .user-filters .filter-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        .user-filters select,
        .user-filters input[type="text"] {
            padding: 14px 20px; /* بادينج أكبر */
            border: 1px solid #aebac9;
            border-radius: 10px;
            font-size: 17px;
            width: 100%;
            box-sizing: border-box;
            background-color: #fcfdfe;
            color: #4a4a4a;
            transition: all 0.3s ease;
        }
        .user-filters select:focus,
        .user-filters input[type="text"]:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 0.25rem rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .user-filters button {
            padding: 14px 25px; /* بادينج أكبر */
            background: linear-gradient(to right, #3498db, #2980b9); /* تدرج أزرق */
            color: white;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-size: 18px;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 6px 20px rgba(52, 152, 219, 0.4);
            display: flex; /* عشان الأيقونة */
            align-items: center;
            gap: 8px;
        }
        .user-filters button:hover {
            background: linear-gradient(to right, #2980b9, #3498db);
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(52, 152, 219, 0.55);
        }

        /* أنماط زر الإضافة (add-button-container) */
        .add-button-container {
            margin-bottom: 30px;
            text-align: left;
        }
        .add-button {
            padding: 12px 25px;
            background: linear-gradient(to right, #4CAF50, #8BC34A); /* تدرج أخضر */
            color: white;
            border: none;
            border-radius: 10px;
            text-decoration: none;
            font-size: 17px;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(76, 175, 80, 0.3);
            display: flex;
            align-items: center;
            gap: 8px; /* مسافة بين الأيقونة والنص */
        }
        .add-button:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4);
        }
        .add-button i {
            font-size: 1.1em;
        }

        /* أنماط الجداول المشتركة */
        .table-container {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            overflow-x: auto; /* للسماح بالتمرير الأفقي للجداول الكبيرة */
            border: 1px solid #dcdfe4;
            margin-bottom: 40px; /* مسافة من الأسفل */
            transition: all 0.3s ease;
        }
        .table-container:hover {
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15); /* ظل أكبر عند التحويم */
        }
        table {
            width: 100%;
            border-collapse: separate; /* عشان نقدر نستخدم border-radius على الخلايا */
            border-spacing: 0; /* لإزالة المسافات بين الخلايا */
            margin-top: 15px;
            border-radius: 10px; /* حواف دائرية للجدول ككل */
            overflow: hidden; /* لإخفاء المحتوى الزائد عن الحواف الدائرية */
        }
        table th, table td {
            padding: 18px; /* بادينج أكبر */
            border-bottom: 1px solid #e0e6ed; /* حدود سفلية فقط */
            text-align: right;
            font-size: 16px; /* حجم خط مناسب */
            color: #4a4a4a;
        }
        table th {
            background-color: #eef2f6; /* خلفية رأس الجدول فاتحة */
            font-weight: 700;
            color: #2c3e50; /* لون نص رأس الجدول */
            font-size: 1.1rem;
            border-top: 1px solid #e0e6ed; /* حد علوي لرأس الجدول */
        }
        /* عشان نظبط الـ border-radius للخلايا في الزوايا */
        table tr:first-child th:first-child { border-top-right-radius: 10px; }
        table tr:first-child th:last-child { border-top-left-radius: 10px; }
        table tr:last-child td:first-child { border-bottom-right-radius: 10px; }
        table tr:last-child td:last-child { border-bottom-left-radius: 10px; }

        table tr:nth-child(even) {
            background-color: #fbfdff; /* صفوف زوجية أفتح */
        }
        table tr:hover {
            background-color: #eaf6ff; /* تأثير التحويم */
        }
        .action-buttons a {
            margin-left: 10px; /* مسافة بين الأزرار */
            padding: 8px 14px; /* بادينج أكبر */
            border-radius: 8px; /* حواف دائرية أكبر */
            text-decoration: none;
            font-size: 15px; /* حجم خط أكبر */
            font-weight: 600;
            display: inline-flex; /* لترتيب الأيقونات والنص */
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
        }
        .action-buttons a i {
            font-size: 1em;
        }
        .action-buttons .edit-btn {
            background-color: #f39c12; /* برتقالي */
            color: white;
            box-shadow: 0 2px 8px rgba(243, 156, 18, 0.3);
        }
        .action-buttons .edit-btn:hover {
            background-color: #e67e22; /* برتقالي أغمق */
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(243, 156, 18, 0.4);
        }
        .action-buttons .delete-btn {
            background-color: #e74c3c; /* أحمر */
            color: white;
            box-shadow: 0 2px 8px rgba(231, 76, 60, 0.3);
        }
        .action-buttons .delete-btn:hover {
            background-color: #c0392b; /* أحمر أغمق */
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(231, 76, 60, 0.4);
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
        /* أنماط رسائل الفلاش المشتركة */
        .flash-message {
            padding: 18px; /* بادينج أكبر */
            margin-bottom: 30px; /* مسافة أكبر */
            border-radius: 12px; /* حواف دائرية أكبر */
            font-weight: 700; /* خط أثقل */
            text-align: center;
            font-size: 1.1rem; /* حجم خط أكبر */
            box-shadow: 0 4px 15px rgba(0,0,0,0.1); /* ظل خفيف */
        }
        .flash-message.success {
            background-color: #e8f5e9; /* أخضر فاتح جدا */
            color: #28a745;
            border: 1px solid #a8e6a8;
        }
        .flash-message.error {
            background-color: #ffebee; /* أحمر فاتح جدا */
            color: #e74c3c;
            border: 1px solid #ffb2b2;
        }
        .flash-message.info {
            background-color: #e3f2fd; /* أزرق فاتح جدا */
            color: #3498db;
            border: 1px solid #a8d9f5;
        }
        .status-paid { color: #28a745; font-weight: bold; }
        .status-unpaid { color: #e67e22; font-weight: bold; } /* برتقالي غامق */

        /* أنماط الفوتر المشتركة */
        footer.bg-gradient-to-br {
            position: absolute; /* تحديد الموضع بشكل مطلق */
            bottom: 0; /* يلصق الفوتر بأسفل الصفحة */
            width: 100%; /* يتأكد إنه بياخد عرض الصفحة بالكامل */
            left: 0; /* يضبطه على اليسار */
            right: 0; /* يضبطه على اليمين */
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
            <li><a href="classes.php"><i class="fas fa-users-class"></i> إدارة الفصول</a></li>
            <li><a href="sessions.php"><i class="fas fa-calendar-alt"></i> جداول الحصص</a></li>
            <li><a href="attendance.php"><i class="fas fa-check-circle"></i> تسجيل الحضور</a></li>
            <li><a href="grades.php"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
            <li><a href="payments.php"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php" class="active"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>إدارة المستخدمين</h1>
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

        <div class="user-filters">
            <form method="GET" action="">
                <div class="filter-group">
                    <label for="search">اسم المستخدم:</label>
                    <input type="text" id="search" name="search" value="<?php echo isset($_GET['search']) ? htmlspecialchars($_GET['search']) : ''; ?>" placeholder="اسم المستخدم">
                </div>
                <div class="filter-group">
                    <label for="role">الدور:</label>
                    <select id="role" name="role">
                        <option value="">-- كل الأدوار --</option>
                        <option value="admin" <?php echo (isset($_GET['role']) && $_GET['role'] == 'admin') ? 'selected' : ''; ?>>مدير</option>
                        <option value="user" <?php echo (isset($_GET['role']) && $_GET['role'] == 'user') ? 'selected' : ''; ?>>مستخدم عادي</option>
                    </select>
                </div>
                <div class="filter-group">
                    <button type="submit"><i class="fas fa-filter"></i> تصفية</button>
                </div>
            </form>
        </div>

        <div class="add-button-container">
            <a href="add_edit_user.php" class="add-button"><i class="fas fa-user-plus"></i> إضافة مستخدم جديد</a>
        </div>

        <div class="table-container">
            <?php if (!empty($users)): ?>
            <table>
                <thead>
                    <tr>
                        <th>اسم المستخدم</th>
                        <th>الدور</th>
                        <th>تاريخ الإنشاء</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($user['username']); ?></td>
                        <td><?php echo htmlspecialchars($user['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?></td>
                        <td><?php echo htmlspecialchars($user['created_at']); ?></td>
                        <td class="action-buttons">
                            <a href="add_edit_user.php?id=<?php echo $user['id']; ?>" class="edit-btn"><i class="fas fa-edit"></i> تعديل</a>
                            <?php if ($user['id'] != $_SESSION['user_id'] && $user['id'] != 1): // منع حذف المستخدم الحالي أو ID 1 ?>
                                <a href="users.php?action=delete&id=<?php echo $user['id']; ?>" class="delete-btn" onclick="return confirm('هل أنت متأكد أنك تريد حذف هذا المستخدم؟');"><i class="fas fa-trash-alt"></i> حذف</a>
                            <?php else: ?>
                                <span style="color: #6c757d; font-size: 14px;">(لا يمكن حذف)</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p class="no-data">لا توجد بيانات مستخدمين لعرضها.</p>
            <?php endif; ?>
        </div>