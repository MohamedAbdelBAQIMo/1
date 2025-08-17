<?php
// smart_secretary_app/subscriptions.php

// تضمين ملف الاتصال بقاعدة البيانات ووظائف التحقق من الصلاحيات
require_once 'db_config.php';
redirectIfNotLoggedIn(); // التحقق مما إذا كان المستخدم مسجلاً للدخول
redirectIfNotAdmin();    // التحقق مما إذا كان المستخدم مديراً

// دالة لجلب جميع خطط الاشتراك
function getSubscriptionPlans($conn) {
    $sql = "SELECT * FROM subscription_plans ORDER BY price_per_month ASC";
    $result = $conn->query($sql);
    $plans = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $plans[] = $row;
        }
    }
    return $plans;
}

// دالة لجلب جميع اشتراكات المراكز
function getCenterSubscriptions($conn) {
    // نفترض أن جدول users هو الجدول الذي يمثل المراكز/الحسابات
    // و أن 'id' في جدول users هو الـ center_id
    // يرجى تعديل الـ JOIN إذا كان اسم جدول المراكز مختلفًا
    $sql = "SELECT cs.*, sp.name as plan_name, sp.price_per_month, u.username as center_username
            FROM center_subscriptions cs
            JOIN subscription_plans sp ON cs.plan_id = sp.id
            JOIN users u ON cs.center_id = u.id -- تأكد من أن هذا الـ JOIN صحيح بناءً على هيكل جدول المستخدمين الخاص بك
            ORDER BY cs.end_date DESC";
    $result = $conn->query($sql);
    $subscriptions = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $subscriptions[] = $row;
        }
    }
    return $subscriptions;
}

$subscription_plans = getSubscriptionPlans($conn);
$center_subscriptions = getCenterSubscriptions($conn);

?>
<!DOCTYPE html>
<html lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة الاشتراكات - سكرتيرك الذكي</title>
    <link rel="stylesheet" href="css_local/style.css">
    <link rel="stylesheet" href="css_local/tailwind.min.css">
   <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css" integrity="sha512-DxV+EoADOkOygM4IR9yXP8Sb2qwgidEmeqAEmDKIOfPRQZOWbXCzLC6vjbZyy0vPisbH2SyW27+ddLVCN+OMzQ==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="css_local/cairo_font.css">
    <style>
        /* الأنماط العامة للصفحة */
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6; /* لون خلفية فاتح وناعم جدا */
            margin: 0;
            display: flex;
            direction: rtl;
            text-align: right;
            color: #2c3e50; /* لون نص أساسي أزرق غامق */
            min-height: 100vh;
            flex-direction: column;
            line-height: 1.6; /* تحسين تباعد الأسطر */
        }

        /* أنماط الشريط الجانبي والرأس - ستظل كما هي من style.css أو أكوادك السابقة */
        .sidebar {
            width: 250px;
            background-color: #2c3b41;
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
            margin-right: 250px;
            padding: 30px;
            flex-grow: 1;
            width: calc(100% - 250px);
            display: flex;
            flex-direction: column; /* لجعل المحتوى الرئيسي عمودياً ويدعم footer */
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
        
        /* أنماط جديدة ومحسنة لإدارة الاشتراكات */
        .container {
            padding-top: 40px; /* مسافة علوية لتجنب التداخل مع الشريط العلوي */
            padding-bottom: 40px;
        }

        /* تحسين بطاقات الأقسام (خطط الاشتراك واشتراكات المراكز) */
        .bg-white.p-6.rounded-lg.shadow-md {
            background: linear-gradient(145deg, #ffffff, #f0f3f6); /* تدرج لون خفيف للخلفية */
            padding: 35px; /* زيادة البادينج */
            border-radius: 20px; /* حواف دائرية أكبر */
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15); /* ظل أقوى وأكثر عمقاً */
            border: 1px solid #e0e6ed; /* حدود خفيفة */
            transition: all 0.4s ease-in-out; /* انتقال سلس */
            position: relative; /* للعنصر الزخرفي */
            overflow: hidden; /* لضمان عدم خروج الظلال الزخرفية */
        }
        .bg-white.p-6.rounded-lg.shadow-md:hover {
            transform: translateY(-8px); /* حركة لأعلى عند التحويم */
            box-shadow: 0 18px 60px rgba(0, 0, 0, 0.25); /* ظل أكبر عند التحويم */
        }

        /* تأثير زخرفي على زاوية البطاقة */
        .bg-white.p-6.rounded-lg.shadow-md::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 0;
            height: 0;
            border-top: 50px solid #4CAF50; /* لون أخضر زمردي */
            border-left: 50px solid transparent;
            z-index: 2; /* يضمن ظهوره فوق الخلفية */
            box-shadow: -2px 2px 10px rgba(0, 123, 255, 0.3); /* ظل خفيف على الزاوية */
        }
        
        /* عناوين الأقسام */
        .bg-white.p-6.rounded-lg.shadow-md h2 {
            font-size: 2.2rem; /* حجم خط أكبر */
            font-weight: 800; /* خط أثقل */
            color: #34495e; /* لون أزرق كحلي داكن */
            border-bottom: 3px solid #dcdfe4; /* خط فاصل أسمك */
            padding-bottom: 15px;
            margin-bottom: 30px;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
            display: flex; /* لترتيب الأيقونات والنص */
            align-items: center;
            gap: 12px; /* مسافة بين الأيقونة والنص */
        }
        .bg-white.p-6.rounded-lg.shadow-md h2 i {
            color: #f39c12; /* أيقونة باللون الذهبي */
            font-size: 1.1em;
        }

        /* زر إضافة خطة جديدة */
        .bg-green-500.hover\:bg-green-600 {
            background: linear-gradient(45deg, #27ae60, #2ecc71); /* تدرج أخضر */
            border-radius: 12px; /* حواف دائرية أكبر */
            padding: 12px 25px; /* بادينج أكبر */
            font-size: 1.05rem;
            font-weight: 700;
            box-shadow: 0 5px 20px rgba(39, 174, 96, 0.3); /* ظل للزر */
            transition: all 0.3s ease;
        }
        .bg-green-500.hover\:bg-green-600:hover {
            transform: translateY(-3px); /* حركة لأعلى عند التحويم */
            box-shadow: 0 8px 25px rgba(39, 174, 96, 0.45);
        }
        .bg-green-500.hover\:bg-green-600 i {
            font-size: 1.1em;
            margin-right: 10px; /* مسافة بين الأيقونة والنص */
        }

        /* الجداول */
        .min-w-full.bg-white {
            border-collapse: separate; /* للسماح بـ border-radius للخلايا */
            border-spacing: 0;
            border-radius: 15px; /* حواف دائرية للجدول بالكامل */
            overflow: hidden; /* لضمان تطبيق border-radius */
            box-shadow: 0 5px 20px rgba(0,0,0,0.05); /* ظل خفيف للجدول */
            border: 1px solid #e0e6ed;
        }

        /* رؤوس الجدول */
        .min-w-full.bg-white thead th {
            background-color: #f5f8fa; /* خلفية أفتح لرؤوس الجدول */
            padding: 18px 25px; /* بادينج أكبر */
            font-size: 0.95rem;
            font-weight: 700;
            color: #555; /* لون نص أغمق قليلاً */
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #dcdfe4; /* حد سفلي أثقل */
            text-align: right;
        }
        /* حواف دائرية لرؤوس الجدول */
        .min-w-full.bg-white thead tr:first-child th:first-child { border-top-right-radius: 15px; }
        .min-w-full.bg-white thead tr:first-child th:last-child { border-top-left-radius: 15px; }

        /* خلايا الجسم الجدول */
        .min-w-full.bg-white tbody td {
            padding: 15px 25px; /* بادينج أكبر للخلايا */
            border-bottom: 1px solid #eef2f6; /* حد سفلي خفيف جداً */
            color: #4a4a4a;
            font-size: 0.95rem;
            text-align: right;
        }
        .min-w-full.bg-white tbody tr:last-child td {
            border-bottom: none; /* إزالة الحد السفلي لآخر صف */
        }

        /* تأثير التظليل للصفوف */
        .min-w-full.bg-white tbody tr:nth-child(even) {
            background-color: #fbfdfe; /* لون أفتح للصفوف الزوجية */
        }
        .min-w-full.bg-white tbody tr:hover {
            background-color: #eaf6ff; /* لون أزرق فاتح عند التحويم */
            transform: scale(1.005); /* تكبير طفيف عند التحويم */
            box-shadow: 0 2px 10px rgba(0, 123, 255, 0.08); /* ظل خفيف */
            transition: all 0.2s ease-out;
        }

        /* دمج الألوان لحالة الاشتراك */
        .px-2.py-1.font-semibold.leading-tight.rounded-full {
            padding: 5px 12px; /* بادينج أكبر */
            font-size: 0.85rem;
            border-radius: 9999px; /* لجعلها دائرية بالكامل */
            transition: all 0.2s ease;
        }
        .px-2.py-1.font-semibold.leading-tight.rounded-full.bg-green-200.text-green-800 {
            background-color: #d4edda; /* أخضر فاتح */
            color: #155724; /* أخضر داكن */
            border: 1px solid #c3e6cb;
        }
        .px-2.py-1.font-semibold.leading-tight.rounded-full.bg-red-200.text-red-800 {
            background-color: #f8d7da; /* أحمر فاتح */
            color: #721c24; /* أحمر داكن */
            border: 1px solid #f5c6cb;
        }
        .px-2.py-1.font-semibold.leading-tight.rounded-full.bg-yellow-200.text-yellow-800 {
            background-color: #fff3cd; /* أصفر فاتح */
            color: #856404; /* أصفر داكن */
            border: 1px solid #ffeeba;
        }

        /* زر التعديل (في الجدول) */
        .text-blue-600.hover\:text-blue-900 {
            color: #3498db; /* أزرق فاتح */
            font-weight: 600;
            transition: color 0.2s ease, transform 0.2s ease;
        }
        .text-blue-600.hover\:text-blue-900:hover {
            color: #2980b9; /* أزرق أغمق */
            transform: translateX(-2px); /* حركة خفيفة */
        }
        .list-disc.list-inside {
            list-style-type: none; /* إزالة النقاط الافتراضية */
            padding-left: 0; /* إزالة البادينج */
        }
        .list-disc.list-inside li::before {
            content: "•"; /* إضافة نقطة مخصصة */
            color: #4CAF50; /* لون أخضر للنقطة */
            display: inline-block;
            width: 1em;
            margin-left: -1em;
            font-size: 1.2em;
            vertical-align: middle;
        }
        .list-disc.list-inside li {
            margin-bottom: 5px; /* مسافة بين عناصر القائمة */
        }
    </style>
</head>
<body class="bg-gray-100 font-cairo">

    <?php // أو يمكنك تضمين شريط التنقل يدوياً هنا ?>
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
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <li><a href="leaderboard.php"><i class="fas fa-chart-line"></i>جدول الترتيب</a></li>
            <li><a href="notifications.php"><i class="fas fa-chart-line"></i>الاشعارات</a></li>
            <li><a href="ai_assistant.php"><i class="fas fa-chart-line"></i>المساعد</a></li>
            <li><a href="print_student_cards.php"><i class="fas fa-chart-line"></i>طباعة أكواد الطلاب</a></li>
            <li><a href="add_warning.php"><i class="fas fa-chart-line"></i>إضافة ملاحظة/إنذار</a></li>
            <li><a href="add_communication.php"><i class="fas fa-chart-line"></i>إضافة سجل تواصل مع ولي الأمر</a></li>
            <li><a href="manage_recitations.php"><i class="fas fa-book-reader"></i> إدارة التسميعات</a></li>
            <li><a href="add_edit_recitation.php"><i class="fas fa-plus-square"></i> إضافة تسميعة جديدة</a></li>
            <li><a href="correct_recitation.php"><i class="fas fa-check-double"></i> تصحيح التسميعات</a></li>
            <li><a href="student_recitation_answers.php"><i class="fas fa-check-double"></i> عرض اجابات الطالب</a></li>
            <li><a href="add_homework.php"><i class="fas fa-check-double"></i> اضافة الواجبات</a></li>
            <li><a href="mark_homework.php"><i class="fas fa-check-double"></i> تصحيح الواجبات</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
                <li><a href="subscriptions.php" class="active"><i class="fas fa-handshake"></i> إدارة الاشتراكات</a></li> <?php endif; ?>
            <li><a href="logout_processing.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>


    <div class="main-content">
        <div class="header">
            <h1>إدارة الاشتراكات</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role']) && $_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <div class="container mx-auto p-6">
            <h1 class="text-3xl font-bold text-gray-800 mb-6 text-center">إدارة الاشتراكات</h1>

            <div class="bg-white p-6 rounded-lg shadow-md mb-8">
                <div class="flex justify-between items-center mb-4">
                    <h2 class="text-2xl font-semibold text-gray-700"><i class="fas fa-tags"></i> خطط الاشتراك المتاحة</h2>
                    <a href="add_edit_subscription_plan.php" class="bg-green-500 hover:bg-green-600 text-white font-bold py-2 px-4 rounded-lg flex items-center">
                        <i class="fas fa-plus ml-2"></i> إضافة خطة جديدة
                    </a>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full bg-white">
                        <thead class="bg-gray-200 text-gray-600 uppercase text-sm leading-normal">
                            <tr>
                                <th class="py-3 px-6 text-left">الاسم</th>
                                <th class="py-3 px-6 text-left">السعر / شهرياً</th>
                                <th class="py-3 px-6 text-left">الميزات الرئيسية</th>
                                <th class="py-3 px-6 text-left">الحالة</th>
                                <th class="py-3 px-6 text-left">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody class="text-gray-600 text-sm font-light">
                            <?php if (empty($subscription_plans)): ?>
                                <tr>
                                    <td colspan="5" class="py-3 px-6 text-center">لا توجد خطط اشتراك معرفة حالياً.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($subscription_plans as $plan): ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-100">
                                        <td class="py-3 px-6 text-left whitespace-nowrap"><?php echo htmlspecialchars($plan['name']); ?></td>
                                        <td class="py-3 px-6 text-left"><?php echo htmlspecialchars($plan['price_per_month']); ?> جنيه</td>
                                        <td class="py-3 px-6 text-left">
                                            <?php
                                            $features = json_decode($plan['features'], true);
                                            if (!empty($features)) {
                                                echo '<ul class="list-disc list-inside">';
                                                foreach ($features as $key => $value) {
                                                    // يمكنك عرض الميزات هنا بشكل أفضل، هذا مثال بسيط
                                                    // ستحتاج إلى ربط مفاتيح JSON بميزات معروفة
                                                    if ($value === true) {
                                                        echo '<li>' . str_replace('_', ' ', ucfirst($key)) . '</li>';
                                                    }
                                                }
                                                echo '</ul>';
                                            } else {
                                                echo 'لا توجد ميزات محددة.';
                                            }
                                            ?>
                                        </td>
                                        <td class="py-3 px-6 text-left">
                                            <span class="px-2 py-1 font-semibold leading-tight rounded-full <?php echo $plan['is_active'] ? 'bg-green-200 text-green-800' : 'bg-red-200 text-red-800'; ?>">
                                                <?php echo $plan['is_active'] ? 'نشطة' : 'غير نشطة'; ?>
                                            </span>
                                        </td>
                                        <td class="py-3 px-6 text-left">
                                            <a href="add_edit_subscription_plan.php?id=<?php echo $plan['id']; ?>" class="text-blue-600 hover:text-blue-900 ml-2"><i class="fas fa-edit"></i> تعديل</a>
                                            </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white p-6 rounded-lg shadow-md">
                <h2 class="text-2xl font-semibold text-gray-700"><i class="fas fa-handshake"></i> اشتراكات المراكز/الحسابات</h2>
                <div class="overflow-x-auto">
                    <table class="min-w-full bg-white">
                        <thead class="bg-gray-200 text-gray-600 uppercase text-sm leading-normal">
                            <tr>
                                <th class="py-3 px-6 text-left">اسم المركز/الحساب</th>
                                <th class="py-3 px-6 text-left">الخطة</th>
                                <th class="py-3 px-6 text-left">تاريخ البدء</th>
                                <th class="py-3 px-6 text-left">تاريخ الانتهاء</th>
                                <th class="py-3 px-6 text-left">الحالة</th>
                                <th class="py-3 px-6 text-left">آخر دفعة</th>
                                <th class="py-3 px-6 text-left">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody class="text-gray-600 text-sm font-light">
                            <?php if (empty($center_subscriptions)): ?>
                                <tr>
                                    <td colspan="7" class="py-3 px-6 text-center">لا توجد اشتراكات مراكز مسجلة حالياً.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($center_subscriptions as $sub): ?>
                                    <tr class="border-b border-gray-200 hover:bg-gray-100">
                                        <td class="py-3 px-6 text-left"><?php echo htmlspecialchars($sub['center_username']); ?></td>
                                        <td class="py-3 px-6 text-left"><?php echo htmlspecialchars($sub['plan_name']) . ' (' . number_format($sub['price_per_month'], 2) . ' جنيه)'; ?></td>
                                        <td class="py-3 px-6 text-left"><?php echo htmlspecialchars($sub['start_date']); ?></td>
                                        <td class="py-3 px-6 text-left"><?php echo htmlspecialchars($sub['end_date']); ?></td>
                                        <td class="py-3 px-6 text-left">
                                            <span class="px-2 py-1 font-semibold leading-tight rounded-full <?php
                                                if ($sub['status'] == 'active') echo 'bg-green-200 text-green-800';
                                                elseif ($sub['status'] == 'expired') echo 'bg-red-200 text-red-800';
                                                else echo 'bg-yellow-200 text-yellow-800';
                                            ?>">
                                                <?php echo htmlspecialchars($sub['status']); ?>
                                            </span>
                                        </td>
                                        <td class="py-3 px-6 text-left"><?php echo htmlspecialchars($sub['last_payment_date'] ?: 'لا يوجد'); ?></td>
                                        <td class="py-3 px-6 text-left">
                                            <a href="manage_center_subscription.php?id=<?php echo $sub['id']; ?>" class="text-blue-600 hover:text-blue-900 ml-2"><i class="fas fa-cogs"></i> إدارة</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</body>
</html>