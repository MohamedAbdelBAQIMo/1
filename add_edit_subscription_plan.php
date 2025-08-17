<?php
// smart_secretary_app/add_edit_subscription_plan.php

require_once 'db_config.php';
// تأكد من وجود الدوال في functions.php أو تم تضمينها بشكل صحيح
if (!function_exists('redirectIfNotLoggedIn')) {
    function redirectIfNotLoggedIn() {
        if (!isset($_SESSION['user_id'])) {
            header("Location: login.php");
            exit();
        }
    }
}
if (!function_exists('redirectIfNotAdmin')) {
    function redirectIfNotAdmin() {
        if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
            header("Location: index.php"); // أو صفحة خطأ صلاحية
            exit();
        }
    }
}
if (!function_exists('sanitizeInput')) {
    function sanitizeInput($data) {
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data);
        return $data;
    }
}

redirectIfNotLoggedIn();
redirectIfNotAdmin();

$plan_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$is_editing = $plan_id > 0;

$plan_name = '';
$price_per_month = '';
$discount_price = ''; // **جديد: لـ سعر الخصم**
$description = '';
$selected_features = [];
$is_active = true;

$message = '';
$message_type = ''; // 'success' or 'error'

// قائمة بجميع الميزات المتاحة
// يجب أن تكون هذه القائمة شاملة لجميع الميزات التي يمكن أن تتحكم فيها الباقات
$all_available_features = [
    'student_management' => 'إدارة الطلاب بالكامل (إضافة – حذف – بحث)',
    'attendance_reports' => 'الحضور والغياب مع تقارير يومية', // تقرير الحضور الأساسي
    'teachers_materials_management' => 'إدارة المدرسين والمواد',
    'basic_financial_reports' => 'تقارير مالية أساسية (دخل / مصروف)', // ميزة موجودة بالفعل، تشمل الملخصات
    'export_reports_pdf_excel' => 'طباعة التقارير كـ PDF أو Excel', // ميزة موجودة بالفعل
    'ai_assistant' => 'ذكاء اصطناعي (المساعد)',
    'points_rewards_contests' => 'نظام نقاط ومكافآت + مسابقات تفاعلية',
    'exam_management' => 'إدارة الامتحانات بالأسئلة والنتائج', // ميزة موجودة بالفعل
    'grades_management' => 'إدارة النتائج', // ميزة موجودة بالفعل
    'academic_performance_analysis' => 'تصدير وتحليل الأداء الأكاديمي لكل مجموعة', // ميزة موجودة بالفعل
    'HomeWork' => 'متابعة الواجبات', //
    'recition' => 'متابعة التسميعات', //
    'faster_support' => 'دعم فني أسرع',
    'parents_support' => 'التواصل مع ولى الأمر',
    'parents_portal' => 'بوابة ولى الأمر',


    // --- ميزات التقارير التفصيلية الجديدة (باقة Professional) ---
    'advanced_attendance_reports' => 'تقارير الحضور المتقدمة (تفصيلي، غائبين، إحصائيات عامة)', // لـ: detailed_attendance_report.php, absent_students_report.php, attendance_and_general_stats_report.php
    'advanced_academic_reports' => 'تقارير أكاديمية متقدمة (أداء الفصول، الدرجات المنخفضة، المقارنة)', // لـ: class_performance_report.php, low_grades_report.php, comparative_report.php, recitation_grades_report.php
    'advanced_export_import' => 'تصدير واستيراد البيانات المتقدم', // لـ: export_data.php, import_data.php
    'parent_portal' => 'تقرير ولى الأمر المتقدم', // لـ: export_data.php, import_data.php
    'comprehensive_daily_report' => 'التقرير اليومي الشامل', // لـ: daily_comprehensive_report.php
    'print_advanced_reports' => 'طباعة التقارير المتقدمة (عدا الأساسي)', // يمكن ربطها بالتقارير المتقدمة للتحكم في الطباعة أيضاً

    // أضف المزيد من الميزات هنا كما تحتاج
];


// جلب بيانات الخطة إذا كنا في وضع التعديل
if ($is_editing) {
    $stmt = $conn->prepare("SELECT * FROM subscription_plans WHERE id = ?");
    $stmt->bind_param("i", $plan_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 1) {
        $plan_data = $result->fetch_assoc();
        $plan_name = $plan_data['name'];
        $price_per_month = $plan_data['price_per_month'];
        $discount_price = $plan_data['discount_price']; // **جديد: جلب سعر الخصم**
        $description = $plan_data['description'];
        $selected_features = json_decode($plan_data['features'], true) ?: [];
        $is_active = (bool)$plan_data['is_active'];
    } else {
        $message = "لم يتم العثور على خطة الاشتراك.";
        $message_type = 'error';
        $is_editing = false; // العودة لوضع الإضافة إذا لم يتم العثور على الخطة
    }
    $stmt->close();
}

// معالجة إرسال النموذج (إضافة أو تعديل)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $plan_name = sanitizeInput($_POST['plan_name']);
    $price_per_month = (float)$_POST['price_per_month'];
    $discount_price = isset($_POST['discount_price']) ? (float)$_POST['discount_price'] : NULL; // **جديد: معالجة سعر الخصم**
    $description = sanitizeInput($_POST['description']);
    $new_features = [];
    foreach ($all_available_features as $feature_key => $feature_label) {
        $new_features[$feature_key] = isset($_POST['features'][$feature_key]);
    }
    $features_json = json_encode($new_features);
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    // **التحقق من صحة سعر الخصم**
    if ($discount_price !== NULL && $discount_price < 0) {
        $message = "سعر الخصم يجب أن يكون قيمة موجبة أو صفر.";
        $message_type = 'error';
    } elseif ($discount_price !== NULL && $discount_price > $price_per_month) {
        $message = "سعر الخصم لا يمكن أن يكون أكبر من السعر الشهري الأصلي.";
        $message_type = 'error';
    } else {
        if ($is_editing) {
            // تعديل خطة موجودة
            // **جديد: إضافة discount_price في UPDATE**
            $stmt = $conn->prepare("UPDATE subscription_plans SET name = ?, price_per_month = ?, discount_price = ?, description = ?, features = ?, is_active = ? WHERE id = ?");
            $stmt->bind_param("sddssii", $plan_name, $price_per_month, $discount_price, $description, $features_json, $is_active, $plan_id);
            if ($stmt->execute()) {
                $message = "تم تحديث خطة الاشتراك بنجاح.";
                $message_type = 'success';
            } else {
                $message = "خطأ في تحديث خطة الاشتراك: " . $stmt->error;
                $message_type = 'error';
            }
            $stmt->close();
        } else {
            // إضافة خطة جديدة
            // **جديد: إضافة discount_price في INSERT**
            $stmt = $conn->prepare("INSERT INTO subscription_plans (name, price_per_month, discount_price, description, features, is_active) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sddssi", $plan_name, $price_per_month, $discount_price, $description, $features_json, $is_active);
            if ($stmt->execute()) {
                $message = "تم إضافة خطة الاشتراك بنجاح.";
                $message_type = 'success';
                // إعادة توجيه لمنع إعادة إرسال النموذج عند التحديث
                header("Location: subscriptions.php?message=" . urlencode($message) . "&type=" . $message_type);
                exit();
            } else {
                $message = "خطأ في إضافة خطة الاشتراك: " . $stmt->error;
                $message_type = 'error';
            }
            $stmt->close();
        }
    }
}

?>
<!DOCTYPE html>
<html lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $is_editing ? 'تعديل خطة اشتراك' : 'إضافة خطة اشتراك جديدة'; ?> - سكرتيرك الذكي</title>
    <link rel="stylesheet" href="css_local/style.css">
    <link rel="stylesheet" href="css_local/tailwind.min.css">
    <link rel="stylesheet" href="css_local/all.min.css">
    <link rel="stylesheet" href="css_local/cairo_font.css">
</head>
<body class="bg-gray-100 font-cairo">



    <div class="container mx-auto p-6">
        <h1 class="text-3xl font-bold text-gray-800 mb-6 text-center">
            <?php echo $is_editing ? 'تعديل خطة اشتراك' : 'إضافة خطة اشتراك جديدة'; ?>
        </h1>

        <?php if ($message): ?>
            <div class="p-4 mb-4 text-sm rounded-lg <?php echo $message_type === 'success' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>" role="alert">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <div class="bg-white p-6 rounded-lg shadow-md max-w-2xl mx-auto">
            <form action="" method="POST">
                <div class="mb-4">
                    <label for="plan_name" class="block text-gray-700 text-sm font-bold mb-2">اسم الخطة:</label>
                    <input type="text" id="plan_name" name="plan_name" value="<?php echo htmlspecialchars($plan_name); ?>"
                           class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                           required>
                </div>

                <div class="mb-4">
                    <label for="price_per_month" class="block text-gray-700 text-sm font-bold mb-2">السعر الشهري الأصلي (جنيه):</label>
                    <input type="number" step="0.01" id="price_per_month" name="price_per_month" value="<?php echo htmlspecialchars($price_per_month); ?>"
                           class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                           required min="0">
                </div>

                <div class="mb-4">
                    <label for="discount_price" class="block text-gray-700 text-sm font-bold mb-2">سعر الخصم الشهري (جنيه): <span class="text-gray-500 text-xs">(اختياري، اتركه فارغًا لغياب الخصم)</span></label>
                    <input type="number" step="0.01" id="discount_price" name="discount_price" value="<?php echo htmlspecialchars($discount_price); ?>"
                           class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                           min="0">
                </div>

                <div class="mb-4">
                    <label for="description" class="block text-gray-700 text-sm font-bold mb-2">الوصف:</label>
                    <textarea id="description" name="description" rows="4"
                              class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"><?php echo htmlspecialchars($description); ?></textarea>
                </div>

                <div class="mb-4">
                    <label class="block text-gray-700 text-sm font-bold mb-2">الميزات المضمنة:</label>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <?php foreach ($all_available_features as $feature_key => $feature_label): ?>
                            <div class="flex items-center">
                                <input type="checkbox" id="feature_<?php echo $feature_key; ?>" name="features[<?php echo $feature_key; ?>]"
                                       class="form-checkbox h-5 w-5 text-blue-600"
                                       <?php echo isset($selected_features[$feature_key]) && $selected_features[$feature_key] ? 'checked' : ''; ?>>
                                <label for="feature_<?php echo $feature_key; ?>" class="ml-2 text-gray-700"><?php echo htmlspecialchars($feature_label); ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="mb-6">
                    <label for="is_active" class="block text-gray-700 text-sm font-bold mb-2">حالة الخطة:</label>
                    <input type="checkbox" id="is_active" name="is_active"
                           class="form-checkbox h-5 w-5 text-blue-600"
                           <?php echo $is_active ? 'checked' : ''; ?>>
                    <label for="is_active" class="ml-2 text-gray-700">تفعيل الخطة</label>
                </div>

                <div class="flex items-center justify-between">
                    <button type="submit"
                            class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:shadow-outline">
                        <?php echo $is_editing ? 'تحديث الخطة' : 'إضافة الخطة'; ?>
                    </button>
                    <a href="subscriptions.php" class="inline-block align-baseline font-bold text-sm text-blue-500 hover:text-blue-800">
                        إلغاء والعودة
                    </a>
                </div>
            </form>
        </div>
    </div>

</body>
</html>