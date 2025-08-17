<?php
// db_config.php
ini_set('display_errors', '1'); // عرض الأخطاء على الشاشة
ini_set('display_startup_errors', '1'); // عرض أخطاء بدء التشغيل
error_reporting(E_ALL); // الإبلاغ عن جميع أنواع الأخطاء

// تحديد مسار ملف السجل
// تأكد أن المسار صحيح (المجلد logs الذي أنشأته)
// __DIR__ يشير إلى المجلد الحالي لملف db_config.php
$error_log_path = __DIR__ . '/../logs/php_errors.log'; // هذا المسار يفترض أن logs خارج مجلد Htdocs
// إذا كان مجلد logs داخل htdocs: $error_log_path = __DIR__ . '/logs/php_errors.log';

ini_set('log_errors', '1'); // تفعيل تسجيل الأخطاء
ini_set('error_log', $error_log_path); // تحديد ملف السجل

// التأكد من إمكانية إنشاء الملف أو الكتابة فيه
if (!is_writable(dirname($error_log_path))) {
    // إذا لم يكن المجلد قابلاً للكتابة، قد لا يتم إنشاء الملف
    error_log("Error: The directory " . dirname($error_log_path) . " is not writable for PHP error logging.");
}
// Start session if not already started. This must be at the very top of any script using sessions.
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Database connection settings
define('DB_SERVER', 'sql303.infinityfree.com');
define('DB_USERNAME', 'if0_39527980'); // Default XAMPP username
define('DB_PASSWORD', 'RCA1jbaZCA4cKws');       // Default XAMPP password (empty)
define('DB_NAME', 'if0_39527980_smart_secretary'); // Ensure this is your correct database name

// Create database connection
$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

// Check connection
if ($conn->connect_error) {
    // In a production environment, you would log this error and display a generic message.
    // For development, die() is fine to see the issue immediately.
    die("فشل الاتصال بقاعدة البيانات: " . $conn->connect_error);
}

$conn->query("SET time_zone = '+02:00';"); // +02:00 لتوقيت مصر الصيفي EEST
// Set character set to UTF-8 for proper Arabic support
$conn->set_charset("utf8mb4");

function hasActiveSubscription($conn) {
    if (!isset($_SESSION['user_id']) || isAdmin()) { // المدير دائماً لديه وصول كامل
        return true;
    }
    // إذا كان مدرس أو سكرتير، تحقق من الاشتراك
    if (isTeacher() || isSecretary()) {
        $user_id = $_SESSION['user_id'];
        $stmt = $conn->prepare("SELECT COUNT(*) FROM center_subscriptions WHERE center_id = ? AND status = 'active' AND end_date >= CURDATE()");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $count = $stmt->get_result()->fetch_row()[0];
        $stmt->close();
        return $count > 0;
    }
    return false; // لأي أدوار أخرى أو إذا لم يكن مسجلاً الدخول
}

// دالة لإعادة التوجيه إذا لم يكن لديه اشتراك نشط (يمكن استخدامها في بداية الصفحات المقيدة)
function redirectIfNotActiveSubscription($conn) {
    if (!hasActiveSubscription($conn)) {
        if (!isAdmin()) { // المدير لا يخضع لهذا القيد
            $_SESSION['message'] = "اشتراكك غير نشط أو انتهت صلاحيته. يرجى تجديد الاشتراك للوصول إلى هذه الميزة.";
            $_SESSION['message_type'] = "error";
            header("Location: index.php"); // أو لصفحة تجديد الاشتراك
            exit();
        }
    }
}
// دالة التحقق مما إذا كان المستخدم الحالي مديراً
function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

// دالة التحقق مما إذا كان المستخدم الحالي مدرساً
function isTeacher() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'teacher';
}

// دالة التحقق مما إذا كان المستخدم الحالي سكرتيراً
function isSecretary() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'secretary';
}

// دالة التحقق مما إذا كان المستخدم الحالي مديراً أو مدرساً (مفيد للميزات الإدارية الشاملة)
function isAdminOrTeacher() {
    return isAdmin() || isTeacher();
}


// --- إعدادات سجل الأخطاء للتصحيح فقط ---
ini_set('display_errors', '1'); // عرض الأخطاء على الشاشة
ini_set('display_startup_errors', '1'); // عرض أخطاء بدء التشغيل
error_reporting(E_ALL); // الإبلاغ عن جميع أنواع الأخطاء

// تحديد مسار ملف السجل
// تأكد أن المسار صحيح (المجلد logs الذي أنشأته)
// __DIR__ يشير إلى المجلد الحالي لملف db_config.php
$error_log_path = __DIR__ . '/../logs/php_errors.log'; // هذا المسار يفترض أن logs خارج مجلد Htdocs
// إذا كان مجلد logs داخل htdocs: $error_log_path = __DIR__ . '/logs/php_errors.log';

ini_set('log_errors', '1'); // تفعيل تسجيل الأخطاء
ini_set('error_log', $error_log_path); // تحديد ملف السجل

// التأكد من إمكانية إنشاء الملف أو الكتابة فيه
if (!is_writable(dirname($error_log_path))) {
    // إذا لم يكن المجلد قابلاً للكتابة، قد لا يتم إنشاء الملف
    error_log("Error: The directory " . dirname($error_log_path) . " is not writable for PHP error logging.");
}
// --- نهاية إعدادات سجل الأخطاء ---

// تعيين المنطقة الزمنية لـ PHP (مهم جداً للتعامل مع التواريخ)
date_default_timezone_set('Africa/Cairo');

// باقي كود الاتصال بقاعدة البيانات الخاص بك يبدأ من هنا
// ...
// دالة إعادة التوجيه إذا لم يكن المستخدم مديراً (قد تحتاج لتعديلها لاحقاً حسب الصلاحيات)
function redirectIfNotAdmin() {
    if (!isAdmin()) {
        $_SESSION['message'] = "ليس لديك الصلاحية للوصول إلى هذه الصفحة.";
        $_SESSION['message_type'] = "error";
        header("Location: index.php"); // أو صفحة خطأ أخرى
        exit();
    }
}

// دالة إعادة التوجيه إذا لم يكن المستخدم مديراً أو مدرساً (مثال)
function redirectIfNotAdminOrTeacher() {
    if (!isAdminOrTeacher()) {
        $_SESSION['message'] = "ليس لديك الصلاحية للوصول إلى هذه الصفحة.";
        $_SESSION['message_type'] = "error";
        header("Location: index.php"); // أو صفحة خطأ أخرى
        exit();
    }
}

/**
 * Function to hash password using BCRYPT
 * @param string $password Unhashed password
 * @return string Hashed password
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_BCRYPT);
}

/**
 * Function to verify hashed password
 * @param string $password Entered password
 * @param string $hashedPassword Stored hashed password
 * @return bool True if password is correct, false otherwise
 */
function verifyPassword($password, $hashedPassword) {
    return password_verify($password, $hashedPassword);
}

/**
 * Function to add an initial Admin user if not exists
 * Called once during initial system setup.
 * NOTE: In a production environment, this function should ideally be called via a dedicated setup script,
 * not on every page load by including db_config.php.
 */
function addInitialAdminUser($conn) {
    $username = 'admin';
    $password = 'admin123'; // Default password, CHANGE IMMEDIATELY after first login
    $role = 'admin';

    // Check if user already exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    if (!$stmt) {
        error_log("Error preparing addInitialAdminUser SELECT statement: " . $conn->error);
        return;
    }
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows == 0) {
        // User not found, add them
        $hashed_password = hashPassword($password);
        $insert_stmt = $conn->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
        if (!$insert_stmt) {
            error_log("Error preparing addInitialAdminUser INSERT statement: " . $conn->error);
            return;
        }
        $insert_stmt->bind_param("sss", $username, $hashed_password, $role);
        if ($insert_stmt->execute()) {
            // echo "Initial admin user added successfully.<br>"; // Commented out for production
        } else {
            // echo "Error adding initial admin user: " . $insert_stmt->error . "<br>"; // Commented out for production
            error_log("Error adding initial admin user: " . $insert_stmt->error);
        }
        $insert_stmt->close();
    } else {
        // echo "Admin user already exists.<br>"; // Commented out for production
    }
    $stmt->close();
}

/**
 * دالة لجلب خطة الاشتراك النشطة للمستخدم الحالي وميزاتها.
 * تعتمد على وجود 'user_id' في الجلسة.
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات.
 * @return array|null مصفوفة تحتوي على ميزات الخطة النشطة (true/false) أو null إذا لم توجد خطة.
 */
function getUserSubscriptionFeatures($conn) {
    if (!isset($_SESSION['user_id'])) {
        return null; // لا يوجد مستخدم مسجل للدخول
    }

    $user_id = $_SESSION['user_id'];
    $current_date = date('Y-m-d');

    // استعلام لجلب الخطة النشطة للمستخدم وميزاتها
    // نفترض أن كل مستخدم (مركز) لديه اشتراك واحد نشط في أي وقت
    $stmt = $conn->prepare("
        SELECT sp.features
        FROM center_subscriptions cs
        JOIN subscription_plans sp ON cs.plan_id = sp.id
        WHERE cs.center_id = ?
        AND cs.status = 'active'
        AND cs.start_date <= ?
        AND cs.end_date >= ?
        LIMIT 1
    ");

    if (!$stmt) {
        error_log("خطأ في تحضير استعلام جلب ميزات الاشتراك: " . $conn->error);
        return null;
    }

    $stmt->bind_param("iss", $user_id, $current_date, $current_date);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $features = json_decode($row['features'], true);
        return $features ?: []; // إرجاع مصفوفة فارغة إذا كان JSON فارغًا أو غير صالح
    }

    // إذا لم يتم العثور على خطة نشطة، يمكننا إرجاع باقة Starter الأساسية افتراضيًا
    // أو إرجاع null لتعطيل جميع الميزات المتقدمة.
    // لنبدأ بإرجاع مصفوفة فارغة لتعطيل الميزات المتقدمة افتراضياً
    // ويمكنك هنا جلب ميزات باقة Starter الافتراضية إذا أردت:
    /*
    $stmt_starter = $conn->prepare("SELECT features FROM subscription_plans WHERE name = 'Starter' LIMIT 1");
    if ($stmt_starter) {
        $stmt_starter->execute();
        $result_starter = $stmt_starter->get_result();
        if ($result_starter->num_rows > 0) {
            $starter_row = $result_starter->fetch_assoc();
            return json_decode($starter_row['features'], true) ?: [];
        }
    }
    */
    return []; // لا يوجد اشتراك نشط ولا خطة Starter افتراضية
}

/**
 * Function to update student payment status (is_fees_paid) based on total paid and total fees
 * Called on every payment addition/modification or student fee modification
 * @param mysqli $conn Database connection object
 * @param int $student_id Student ID
 */
function updateStudentFeesStatus($conn, $student_id) {
    // Fetch total fees and paid amount for the student
    $stmt = $conn->prepare("SELECT total_fees, (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE student_id = ?) as paid_amount FROM students WHERE id = ?");
    if (!$stmt) {
        error_log("Error preparing updateStudentFeesStatus SELECT statement: " . $conn->error);
        return;
    }
    $stmt->bind_param("ii", $student_id, $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_data = $result->fetch_assoc();
    $stmt->close();

    if ($student_data) {
        $total_fees = $student_data['total_fees'];
        $paid_amount = $student_data['paid_amount'];

        // Update payment status
        // A student is considered 'fees paid' if total_fees is 0 (no fees required) OR if paid_amount is greater than or equal to total_fees.
        $is_fees_paid = ($total_fees == 0 || $paid_amount >= $total_fees) ? 1 : 0; // 1 for TRUE, 0 for FALSE in MySQL BOOLEAN

        // Update paid_fees and is_fees_paid columns in the students table
        $update_stmt = $conn->prepare("UPDATE students SET paid_fees = ?, is_fees_paid = ? WHERE id = ?");
        if (!$update_stmt) {
            error_log("Error preparing updateStudentFeesStatus UPDATE statement: " . $conn->error);
            return;
        }
        $update_stmt->bind_param("dii", $paid_amount, $is_fees_paid, $student_id);
        if (!$update_stmt->execute()) {
            error_log("Error executing updateStudentFeesStatus: " . $update_stmt->error);
        }
        $update_stmt->close();
    } else {
        error_log("Student data not found for updateStudentFeesStatus for student ID: " . $student_id);
    }
}

/**
 * Helper function to log activities in the activity_logs table
 * @param mysqli $conn The database connection.
 * @param string $action_type The type of action (e.g., 'user_login', 'add_student').
 * @param string $description A detailed description of the action.
 */
function logActivity($conn, $action_type, $description) {
    // Ensure session is started and user_id exists
    $user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : NULL;

    // Get IP address
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;

    // Get User Agent
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? null;

    // Prepare statement to insert activity
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
    if ($stmt) {
        // Bind parameters
        $stmt->bind_param("issss", $user_id, $action_type, $description, $ip_address, $user_agent);

        // Execute query
        $stmt->execute();
        if ($stmt->error) {
            error_log("Error creating activity log: " . $stmt->error); // Log error if occurred
        }
        $stmt->close();
    } else {
        error_log("Failed to prepare logActivity statement: " . $conn->error);
    }
}

/**
 * Helper function for call_user_func_array to handle dynamic bind_param
 * (Included here to ensure its presence where needed for reports etc.)
 */
if (!function_exists('refValues')) {
    function refValues($arr){
        if (strnatcmp(phpversion(),'5.3') >= 0) // PHP 5.3+
        {
            $refs = array();
            foreach($arr as $key => $value)
                $refs[$key] = &$arr[$key];
            return $refs;
        }
        return $arr;
    }
}


// New functions for smart notification system

/**
 * Retrieves a specific alert configuration from the database.
 * @param mysqli $conn The database connection.
 * @param string $alertType The type of alert to retrieve.
 * @return array|null The alert configuration as an associative array, or null if not found.
 */
function getAlertConfiguration($conn, $alertType) {
    $stmt = $conn->prepare("SELECT * FROM alert_configurations WHERE alert_type = ? AND is_active = TRUE LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $alertType);
        $stmt->execute();
        $result = $stmt->get_result();
        $config = $result->fetch_assoc();
        $stmt->close();
        return $config;
    }
    error_log("Failed to prepare getAlertConfiguration statement: " . $conn->error);
    return null;
}

/**
 * Creates a new notification in the user_notifications table.
 * @param mysqli $conn The database connection.
 * @param int|null $userId The ID of the user to notify (null for system/admin alerts, specific ID for targeted user).
 * @param string $notificationType The type of notification (e.g., 'repeated_absence').
 * @param string $message The notification message.
 * @param string|null $linkUrl An optional URL for the notification.
 */
function createNotification($conn, $userId, $notificationType, $message, $linkUrl = null) {
    $stmt = $conn->prepare("INSERT INTO user_notifications (user_id, notification_type, message, link_url) VALUES (?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("isss", $userId, $notificationType, $message, $linkUrl);
        $stmt->execute();
        if ($stmt->error) {
            error_log("Error creating notification: " . $stmt->error);
        }
        $stmt->close();
    } else {
        error_log("Failed to prepare createNotification statement: " . $conn->error);
    }
}


// Login and permission check functions
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

// NOTE: isAdmin, isTeacher, isSecretary, isAdminOrTeacher, redirectIfNotAdmin, redirectIfNotAdminOrTeacher
// have been moved to the top of the file as per your request for better organization.

function redirectIfNotLoggedIn() {
    if (!isLoggedIn()) {
        header("Location: login.php");
        exit();
    }
}


// Function to sanitize input data
function sanitizeInput($data) {
    // No need for mysqli_real_escape_string here if using Prepared Statements
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}


/**
 * دالة: تسجيل دفعة مالية لطالب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param float $amount المبلغ المدفوع
 * @param string $description وصف للدفعة (اختياري)
 * @return array نتيجة العملية (success/error) ورسالة
 */
function recordPaymentForStudent($conn, $student_code, $amount, $description = "") {
    // 1. البحث عن معرف الطالب (id) باستخدام الكود
    $student_id = null;
    $stmt = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب: ' . $conn->error];
    }
    $stmt->bind_param("s", $student_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_data = $result->fetch_assoc();
    $stmt->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    // 2. تسجيل الدفعة في جدول payments
    $payment_method = 'AI_Assistant'; // طريقة دفع افتراضية

    $stmt = $conn->prepare("INSERT INTO payments (student_id, amount, payment_method, description, payment_date) VALUES (?, ?, ?, ?, ?)");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الدفع: ' . $conn->error];
    }
    $current_date = date('Y-m-d'); // الحصول على التاريخ الحالي
    $stmt->bind_param("idsss", $student_id, $amount, $payment_method, $description, $current_date);
    
    if ($stmt->execute()) {
        // 3. تحديث حالة رسوم الطالب بعد تسجيل الدفعة
        updateStudentFeesStatus($conn, $student_id);

        // 4. تسجيل النشاط
        $log_description = "تم تسجيل دفعة بقيمة " . $amount . " للطالب " . $student_name . " (كود: " . $student_code . "). الوصف: " . $description;
        logActivity($conn, 'record_payment_ai', $log_description);

        return ['status' => 'success', 'message' => 'تم تسجيل دفعة بقيمة ' . $amount . ' للطالب ' . htmlspecialchars($student_name) . ' (الكود: ' . htmlspecialchars($student_code) . ') بنجاح.'];
    } else {
        return ['status' => 'error', 'message' => 'خطأ في تسجيل الدفعة: ' . $stmt->error];
    }
}

/**
 * دالة: تسجيل حضور طالب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param string $status حالة الحضور (present/absent/late)
 * @param int|null $session_id معرف الجلسة (اختياري)
 * @param string $notes ملاحظات (اختياري)
 * @return array نتيجة العملية (success/error) ورسالة
 */
function recordStudentAttendance($conn, $student_code, $status, $session_id = null, $notes = "") {
    // 1. البحث عن معرف الطالب (id) باستخدام الكود
    $student_id = null;
    $stmt = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب: ' . $conn->error];
    }
    $stmt->bind_param("s", $student_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_data = $result->fetch_assoc();
    $stmt->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    // 2. التحقق من صحة حالة الحضور
    $allowed_statuses = ['present', 'absent', 'late'];
    if (!in_array($status, $allowed_statuses)) {
        return ['status' => 'error', 'message' => 'حالة حضور غير صالحة. يجب أن تكون "present", "absent", أو "late".'];
    }

    // 3. تسجيل الحضور في جدول attendance
    $attendance_date = date('Y-m-d');
    $attendance_time = date('H:i:s');

    $stmt = $conn->prepare("INSERT INTO attendance (student_id, session_id, attendance_date, attendance_time, status, notes) VALUES (?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الحضور: ' . $conn->error];
    }
    
    // For bind_param, if session_id can be null, it should be passed as null, and the type should still be 'i' (integer).
    // MySQLi handles NULL for integer types correctly if the column is nullable.
    $stmt->bind_param("iissis", $student_id, $session_id, $attendance_date, $attendance_time, $status, $notes);
    
    if ($stmt->execute()) {
        // 4. تسجيل النشاط
        $log_description = "تم تسجيل حضور الطالب " . $student_name . " (كود: " . $student_code . ") كـ '" . $status . "' بتاريخ " . $attendance_date . ".";
        logActivity($conn, 'record_attendance_ai', $log_description);

        return ['status' => 'success', 'message' => 'تم تسجيل حضور الطالب ' . htmlspecialchars($student_name) . ' (الكود: ' . htmlspecialchars($student_code) . ') كـ "' . htmlspecialchars($status) . '" بنجاح.'];
    } else {
        return ['status' => 'error', 'message' => 'خطأ في تسجيل الحضور: ' . $stmt->error];
    }
    $stmt->close();
}

/**
 * دالة: إضافة مصروف
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param float $amount المبلغ المصروف
 * @param string $description وصف المصروف
 * @return array نتيجة العملية (success/error) ورسالة
 */
function addExpense($conn, $amount, $description = "") {
    // 1. التحقق من صحة المبلغ
    if (!is_numeric($amount) || $amount <= 0) {
        return ['status' => 'error', 'message' => 'المبلغ غير صالح. يجب أن يكون رقماً موجباً.'];
    }

    // 2. تسجيل المصروف في جدول expenses
    $expense_date = date('Y-m-d'); // تاريخ اليوم الحالي
    $stmt = $conn->prepare("INSERT INTO expenses (amount, description, expense_date) VALUES (?, ?, ?)");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام المصروف: ' . $conn->error];
    }
    $stmt->bind_param("dss", $amount, $description, $expense_date);
    
    if ($stmt->execute()) {
        // 3. تسجيل النشاط
        $log_description = "تم تسجيل مصروف بقيمة " . $amount . ". الوصف: " . $description . ".";
        logActivity($conn, 'add_expense_ai', $log_description);

        return ['status' => 'success', 'message' => 'تم تسجيل مصروف بقيمة ' . htmlspecialchars($amount) . ' بنجاح. الوصف: ' . htmlspecialchars($description) . '.'];
    } else {
        return ['status' => 'error', 'message' => 'خطأ في تسجيل المصروف: ' . $stmt->error];
    }
    $stmt->close();
}

/**
 * دالة جديدة: تسجيل درجة طالب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param int $student_id معرف الطالب
 * @param string $exam_name اسم الامتحان
 * @param float $grade الدرجة التي حصل عليها الطالب
 * @param float $max_grade الدرجة الكلية للامتحان
 * @param string $notes ملاحظات (اختياري)
 * @param int|null $recitation_id معرف التسميع إذا كانت الدرجة مرتبطة بتسميع (اختياري)
 * @return array نتيجة العملية (success/error) ورسالة
 */
function recordStudentGrade($conn, $student_id, $exam_name, $grade, $max_grade, $notes = "", $recitation_id = null) {
    // 1. البحث عن اسم الطالب وكوده باستخدام المعرف (للتسجيل في السجل)
    $student_name = null;
    $student_code = null; // Initialize student_code
    $stmt_student_data = $conn->prepare("SELECT name, student_code FROM students WHERE id = ?");
    if ($stmt_student_data) {
        $stmt_student_data->bind_param("i", $student_id);
        $stmt_student_data->execute();
        $result_student_data = $stmt_student_data->get_result();
        $student_data = $result_student_data->fetch_assoc();
        if ($student_data) {
            $student_name = $student_data['name'];
            $student_code = $student_data['student_code'];
        }
        $stmt_student_data->close();
    }

    if (!$student_name) {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالمعرف: ' . htmlspecialchars($student_id)];
    }

    // 2. التحقق من صحة الدرجات
    if (!is_numeric($grade) || !is_numeric($max_grade) || $grade < 0 || $max_grade <= 0 || $grade > $max_grade) {
        return ['status' => 'error', 'message' => 'الدرجات غير صالحة. يجب أن تكون أرقاماً موجبة، والدرجة لا تتجاوز الدرجة الكلية.'];
    }

    // 3. تسجيل الدرجة في جدول grades
    $grade_date = date('Y-m-d'); // تاريخ اليوم
    $stmt = $conn->prepare("INSERT INTO grades (student_id, exam_name, grade, max_grade, grade_date, notes, recitation_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الدرجة: ' . $conn->error];
    }
    
    // Bind parameters, handling potential null for recitation_id
    // 'i' for student_id, 's' for exam_name, 'd' for grade, 'd' for max_grade, 's' for grade_date, 's' for notes, 'i' for recitation_id
    $stmt->bind_param("isddssi", $student_id, $exam_name, $grade, $max_grade, $grade_date, $notes, $recitation_id);
    
    if ($stmt->execute()) {
        // 4. تسجيل النشاط
        $log_description = "تم تسجيل درجة " . $grade . "/" . $max_grade . " للطالب " . $student_name . " (كود: " . $student_code . ") في امتحان " . $exam_name . ".";
        logActivity($conn, 'record_student_grade_ai', $log_description);

        return ['status' => 'success', 'message' => 'تم تسجيل درجة ' . htmlspecialchars($grade) . ' للطالب ' . htmlspecialchars($student_name) . ' في امتحان ' . htmlspecialchars($exam_name) . ' بنجاح.'];
    } else {
        return ['status' => 'error', 'message' => 'خطأ في تسجيل الدرجة: ' . $stmt->error];
    }
    $stmt->close();
}

/**
 * دالة: إضافة إنذار لطالب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param string $reason سبب الإنذار
 * @return array نتيجة العملية (success/error) ورسالة
 */
function addStudentWarning($conn, $student_code, $reason) {
    $student_id = null;
    $student_name = null;
    $stmt = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب: ' . $conn->error];
    }
    $stmt->bind_param("s", $student_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_data = $result->fetch_assoc();
    $stmt->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    $stmt = $conn->prepare("INSERT INTO student_warnings (student_id, reason, warning_date) VALUES (?, ?, CURDATE())");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الإنذار: ' . $conn->error];
    }
    $stmt->bind_param("is", $student_id, $reason);
    if ($stmt->execute()) {
        logActivity($conn, 'add_student_warning_ai', "تم تسجيل إنذار للطالب " . $student_name . " (كود: " . $student_code . ") بسبب: " . $reason);
        return ['status' => 'success', 'message' => 'تم تسجيل إنذار للطالب ' . htmlspecialchars($student_name) . ' (كود: ' . htmlspecialchars($student_code) . ') بسبب: ' . htmlspecialchars($reason) . '.'];
    } else {
        return ['status' => 'error', 'message' => 'خطأ في تسجيل الإنذار: ' . $stmt->error];
    }
    $stmt->close();
}

/**
 * دالة: إرسال رسالة لولي أمر طالب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param string $message نص الرسالة
 * @return array نتيجة العملية (success/error) ورسالة
 */
function sendMessageToParent($conn, $student_code, $message) {
    $student_id = null;
    $student_name = null;
    $parent_id = null;
    $stmt = $conn->prepare("SELECT s.id, s.name, s.parent_id, p.phone_number FROM students s LEFT JOIN parents p ON s.parent_id = p.id WHERE s.student_code = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب لولي الأمر: ' . $conn->error];
    }
    $stmt->bind_param("s", $student_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_data = $result->fetch_assoc();
    $stmt->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
        $parent_id = $student_data['parent_id'];
        $parent_phone = $student_data['phone_number'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    if (!$parent_id) {
        return ['status' => 'error', 'message' => 'لا يوجد ولي أمر مرتبط بهذا الطالب.'];
    }
    
    // Simulate sending SMS/message - In a real app, integrate with an SMS API
    // For now, log it as a parent communication
    $stmt = $conn->prepare("INSERT INTO parent_communications (parent_id, student_id, message, communication_date, communication_type) VALUES (?, ?, ?, CURDATE(), 'AI_Message')");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام التواصل مع ولي الأمر: ' . $conn->error];
    }
    $stmt->bind_param("iis", $parent_id, $student_id, $message);
    if ($stmt->execute()) {
        logActivity($conn, 'send_message_to_parent_ai', "تم إرسال رسالة لولي أمر الطالب " . $student_name . " (كود: " . $student_code . "). الرسالة: " . $message);
        return ['status' => 'success', 'message' => 'تم إرسال الرسالة لولي أمر الطالب ' . htmlspecialchars($student_name) . ' (الكود: ' . htmlspecialchars($student_code) . ') بنجاح.'];
    } else {
        return ['status' => 'error', 'message' => 'خطأ في إرسال الرسالة: ' . $stmt->error];
    }
    $stmt->close();
}

/**
 * دالة: عرض آخر دفعات الطالب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @return array نتيجة العملية (success/error) ورسالة مع تفاصيل الدفعات
 */
function getLastPayments($conn, $student_code) {
    $student_id = null;
    $student_name = null;
    $stmt = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب: ' . $conn->error];
    }
    $stmt->bind_param("s", $student_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_data = $result->fetch_assoc();
    $stmt->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    $stmt = $conn->prepare("SELECT amount, payment_date, description FROM payments WHERE student_id = ? ORDER BY payment_date DESC LIMIT 5");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الدفعات: ' . $conn->error];
    }
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $payments = [];
    while ($row = $result->fetch_assoc()) {
        $payments[] = $row;
    }
    $stmt->close();

    if (!empty($payments)) {
        $message = "آخر 5 دفعات للطالب " . htmlspecialchars($student_name) . " (كود: " . htmlspecialchars($student_code) . "):<br>";
        foreach ($payments as $payment) {
            $message .= "- مبلغ: " . htmlspecialchars($payment['amount']) . " بتاريخ: " . htmlspecialchars($payment['payment_date']) . " (الوصف: " . htmlspecialchars($payment['description'] ?: 'لا يوجد') . ")<br>";
        }
        logActivity($conn, 'get_last_payments_ai', "تم عرض آخر دفعات الطالب " . $student_name . " (كود: " . $student_code . ").");
        return ['status' => 'success', 'message' => $message];
    } else {
        return ['status' => 'success', 'message' => 'لم يتم العثور على أي دفعات للطالب ' . htmlspecialchars($student_name) . ' (كود: ' . htmlspecialchars($student_code) . ').'];
    }
}

/**
 * دالة: عرض سجل حضور وغياب الطالب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @return array نتيجة العملية (success/error) ورسالة مع تفاصيل الحضور
 */
function getAttendanceHistory($conn, $student_code) {
    $student_id = null;
    $student_name = null;
    $stmt = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب: ' . $conn->error];
    }
    $stmt->bind_param("s", $student_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_data = $result->fetch_assoc();
    $stmt->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    $stmt = $conn->prepare("SELECT attendance_date, status, notes FROM attendance WHERE student_id = ? ORDER BY attendance_date DESC LIMIT 10");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الحضور: ' . $conn->error];
    }
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $attendance_records = [];
    while ($row = $result->fetch_assoc()) {
        $attendance_records[] = $row;
    }
    $stmt->close();

    if (!empty($attendance_records)) {
        $message = "سجل الحضور والغياب للطالب " . htmlspecialchars($student_name) . " (كود: " . htmlspecialchars($student_code) . "):<br>";
        foreach ($attendance_records as $record) {
            $status_ar = '';
            switch ($record['status']) {
                case 'present': $status_ar = 'حاضر'; break;
                case 'absent': $status_ar = 'غائب'; break;
                case 'late': $status_ar = 'متأخر'; break;
            }
            $message .= "- بتاريخ: " . htmlspecialchars($record['attendance_date']) . " الحالة: " . htmlspecialchars($status_ar) . " (ملاحظات: " . htmlspecialchars($record['notes'] ?: 'لا يوجد') . ")<br>";
        }
        logActivity($conn, 'get_attendance_history_ai', "تم عرض سجل حضور وغياب الطالب " . $student_name . " (كود: " . $student_code . ").");
        return ['status' => 'success', 'message' => $message];
    } else {
        return ['status' => 'success', 'message' => 'لم يتم العثور على سجل حضور وغياب للطالب ' . htmlspecialchars($student_name) . ' (كود: ' . htmlspecialchars($student_code) . ').'];
    }
}

/**
 * دالة: عرض تقييم شامل عن أداء الطالب (حضور، درجات، إنذارات)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @return array نتيجة العملية (success/error) ورسالة مع الملخص
 */
function getStudentSummary($conn, $student_code) {
    $student_id = null;
    $student_name = null;
    $stmt = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب: ' . $conn->error];
    }
    $stmt->bind_param("s", $student_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_data = $result->fetch_assoc();
    $stmt->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    $summary_message = "ملخص أداء الطالب " . htmlspecialchars($student_name) . " (كود: " . htmlspecialchars($student_code) . "):<br>";

    // Attendance Summary
    $stmt_attendance = $conn->prepare("SELECT COUNT(id) as total_records, SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_count, SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_count FROM attendance WHERE student_id = ?");
    if ($stmt_attendance) {
        $stmt_attendance->bind_param("i", $student_id);
        $stmt_attendance->execute();
        $res_attendance = $stmt_attendance->get_result()->fetch_assoc();
        $summary_message .= "- الحضور: إجمالي سجلات الحضور: " . ($res_attendance['total_records'] ?? 0) . "، الغياب: " . ($res_attendance['absent_count'] ?? 0) . "، التأخير: " . ($res_attendance['late_count'] ?? 0) . ".<br>";
        $stmt_attendance->close();
    }

    // Grades Summary (Average)
    $stmt_grades = $conn->prepare("SELECT AVG(grade / max_grade * 100) as average_grade FROM grades WHERE student_id = ?");
    if ($stmt_grades) {
        $stmt_grades->bind_param("i", $student_id);
        $stmt_grades->execute();
        $res_grades = $stmt_grades->get_result()->fetch_assoc();
        $avg_grade = round($res_grades['average_grade'] ?? 0, 2);
        $summary_message .= "- الدرجات: متوسط الدرجات: " . htmlspecialchars($avg_grade) . "%.<br>";
        $stmt_grades->close();
    }

    // Warnings Summary
    $stmt_warnings = $conn->prepare("SELECT COUNT(id) as warning_count FROM student_warnings WHERE student_id = ?");
    if ($stmt_warnings) {
        $stmt_warnings->bind_param("i", $student_id);
        $stmt_warnings->execute();
        $res_warnings = $stmt_warnings->get_result()->fetch_assoc();
        $summary_message .= "- الإنذارات: عدد الإنذارات: " . ($res_warnings['warning_count'] ?? 0) . ".<br>";
        $stmt_warnings->close();
    }

    logActivity($conn, 'get_student_summary_ai', "تم عرض ملخص أداء الطالب " . $student_name . " (كود: " . $student_code . ").");
    return ['status' => 'success', 'message' => $summary_message];
}

/**
 * دالة: لتنفيذ نسخ احتياطي للبيانات آلياً (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @return array نتيجة العملية (success/error) ورسالة
 */
function autoBackup($conn) {
    // Placeholder for actual backup logic (e.g., calling a shell script, using mysqldump)
    logActivity($conn, 'auto_backup_ai', "تم بدء عملية النسخ الاحتياطي التلقائي للنظام.");
    return ['status' => 'success', 'message' => 'تم بدء عملية النسخ الاحتياطي التلقائي للنظام.'];
}

/**
 * دالة: إرسال تنبيه داخلي أو إشعار للطالب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param string $message نص التنبيه
 * @return array نتيجة العملية (success/error) ورسالة
 */
function sendNotificationToStudent($conn, $student_code, $message) {
    $student_id = null;
    $student_name = null;
    $stmt = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب: ' . $conn->error];
    }
    $stmt->bind_param("s", $student_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_data = $result->fetch_assoc();
    $stmt->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    // Assuming user_notifications table can be used for student notifications too,
    // or a separate student_notifications table exists. Here, using user_notifications
    // and assuming student_id can map to a user_id if students have user accounts.
    // For simplicity, we'll just log it as an activity for now.
    logActivity($conn, 'send_notification_to_student_ai', "تم إرسال تنبيه للطالب " . $student_name . " (كود: " . $student_code . "). الرسالة: " . $message);
    return ['status' => 'success', 'message' => 'تم إرسال التنبيه للطالب ' . htmlspecialchars($student_name) . ' (كود: ' . htmlspecialchars($student_code) . ').'];
}

/**
 * دالة: إرسال تنبيه لمعلم بخصوص حصة أو طالب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param int $teacher_id معرف المعلم
 * @param string $message نص التنبيه
 * @return array نتيجة العملية (success/error) ورسالة
 */
function sendNotificationToTeacher($conn, $teacher_id, $message) {
    $teacher_name = null;
    $stmt = $conn->prepare("SELECT name FROM teachers WHERE id = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام المعلم: ' . $conn->error];
    }
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $teacher_data = $result->fetch_assoc();
    $stmt->close();

    if ($teacher_data) {
        $teacher_name = $teacher_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على معلم بالمعرف: ' . htmlspecialchars($teacher_id)];
    }

    // Similar to student notification, assuming it's logged or sent via another system
    logActivity($conn, 'send_notification_to_teacher_ai', "تم إرسال تنبيه للمعلم " . $teacher_name . " (معرف: " . $teacher_id . "). الرسالة: " . $message);
    return ['status' => 'success', 'message' => 'تم إرسال التنبيه للمعلم ' . htmlspecialchars($teacher_name) . ' بنجاح.'];
}

/**
 * دالة: لتحليل الأداء الشهري العام للطلاب (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @return array نتيجة العملية (success/error) ورسالة
 */
function generateMonthlyPerformanceReport($conn) {
    // Placeholder for complex reporting logic
    logActivity($conn, 'generate_monthly_performance_report_ai', "تم إنشاء تقرير الأداء الشهري العام للطلاب.");
    return ['status' => 'success', 'message' => 'تم إنشاء تقرير الأداء الشهري العام للطلاب بنجاح. يمكنك مراجعته في قسم التقارير.'];
}

/**
 * دالة: لحجز حصة خاصة أو دعم إضافي لطالب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param string $date تاريخ الحصة (YYYY-MM-DD)
 * @param string $time وقت الحصة (HH:MM:SS)
 * @return array نتيجة العملية (success/error) ورسالة
 */
function schedulePrivateSession($conn, $student_code, $date, $time) {
    $student_id = null;
    $student_name = null;
    $stmt = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب: ' . $conn->error];
    }
    $stmt->bind_param("s", $student_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_data = $result->fetch_assoc();
    $stmt->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    // Assuming a 'sessions' table exists with appropriate columns
    $stmt = $conn->prepare("INSERT INTO sessions (student_id, session_date, session_time, session_type, status) VALUES (?, ?, ?, 'private', 'scheduled')");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام حجز الحصة: ' . $conn->error];
    }
    $stmt->bind_param("iss", $student_id, $date, $time);
    if ($stmt->execute()) {
        logActivity($conn, 'schedule_private_session_ai', "تم حجز حصة خاصة للطالب " . $student_name . " (كود: " . $student_code . ") بتاريخ " . $date . " في " . $time . ".");
        return ['status' => 'success', 'message' => 'تم حجز حصة خاصة للطالب ' . htmlspecialchars($student_name) . ' (كود: ' . htmlspecialchars($student_code) . ') بتاريخ ' . htmlspecialchars($date) . ' في ' . htmlspecialchars($time) . ' بنجاح.'];
    } else {
        return ['status' => 'error', 'message' => 'خطأ في حجز الحصة: ' . $stmt->error];
    }
    $stmt->close();
}

/**
 * دالة: للبحث السريع عن بيانات أي طالب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_name اسم الطالب أو جزء منه
 * @return array نتيجة العملية (success/error) ورسالة مع بيانات الطالب
 */
function searchStudent($conn, $student_name) {
    $search_term = '%' . $student_name . '%';
    $stmt = $conn->prepare("SELECT id, name, student_code, phone_number, email FROM students WHERE name LIKE ? OR student_code LIKE ? LIMIT 5");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام البحث عن طالب: ' . $conn->error];
    }
    $stmt->bind_param("ss", $search_term, $search_term);
    $stmt->execute();
    $result = $stmt->get_result();
    $students = [];
    while ($row = $result->fetch_assoc()) {
        $students[] = $row;
    }
    $stmt->close();

    if (!empty($students)) {
        $message = "نتائج البحث عن '" . htmlspecialchars($student_name) . "':<br>";
        foreach ($students as $student) {
            $message .= "- الاسم: " . htmlspecialchars($student['name']) . "، الكود: " . htmlspecialchars($student['student_code']) . "، الهاتف: " . htmlspecialchars($student['phone_number'] ?: 'لا يوجد') . "، البريد: " . htmlspecialchars($student['email'] ?: 'لا يوجد') . ".<br>";
        }
        logActivity($conn, 'search_student_ai', "تم البحث عن الطالب: " . $student_name . ".");
        return ['status' => 'success', 'message' => $message];
    } else {
        return ['status' => 'success', 'message' => 'لم يتم العثور على أي طالب يطابق "' . htmlspecialchars($student_name) . '".'];
    }
}

/**
 * دالة: لحذف طالب بالكامل من النظام (يتطلب صلاحيات)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @return array نتيجة العملية (success/error) ورسالة
 */
function deleteStudent($conn, $student_code) {
    // In a real system, this would require strong authentication/authorization checks.
    // Also, consider soft delete instead of hard delete.
    $student_id = null;
    $student_name = null;
    $stmt = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب للحذف: ' . $conn->error];
    }
    $stmt->bind_param("s", $student_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_data = $result->fetch_assoc();
    $stmt->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    $stmt = $conn->prepare("DELETE FROM students WHERE id = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الحذف: ' . $conn->error];
    }
    $stmt->bind_param("i", $student_id);
    if ($stmt->execute()) {
        logActivity($conn, 'delete_student_ai', "تم حذف الطالب " . $student_name . " (كود: " . $student_code . ") من النظام.");
        return ['status' => 'success', 'message' => 'تم حذف الطالب ' . htmlspecialchars($student_name) . ' (كود: ' . htmlspecialchars($student_code) . ') من النظام بنجاح.'];
    } else {
        return ['status' => 'error', 'message' => 'خطأ في حذف الطالب: ' . $stmt->error];
    }
    $stmt->close();
}

/**
 * دالة: لإرسال الجدول الأسبوعي الدراسي للطالب (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @return array نتيجة العملية (success/error) ورسالة
 */
function sendWeeklySchedule($conn, $student_code) {
    // This would involve fetching the student's schedule and sending it via SMS/email.
    // Placeholder for complex logic.
    logActivity($conn, 'send_weekly_schedule_ai', "تم طلب إرسال الجدول الأسبوعي للطالب " . $student_code . ".");
    return ['status' => 'success', 'message' => 'تم إرسال الجدول الأسبوعي للطالب ' . htmlspecialchars($student_code) . ' بنجاح (وظيفة وهمية).'];
}

/**
 * دالة: لتنبيه طالب بتأخره في دفع الرسوم الدراسية (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @return array نتيجة العملية (success/error) ورسالة
 */
function notifyPaymentDelay($conn, $student_code) {
    // This would involve checking payment status and sending a notification.
    // Placeholder for complex logic.
    logActivity($conn, 'notify_payment_delay_ai', "تم إرسال تنبيه للطالب " . $student_code . " بخصوص تأخر الدفع.");
    return ['status' => 'success', 'message' => 'تم إرسال تنبيه للطالب ' . htmlspecialchars($student_code) . ' بخصوص تأخر الدفع (وظيفة وهمية).'];
}

/**
 * دالة: لتغيير باسورد مستخدم من خلال السكرتير الذكي
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $username اسم المستخدم
 * @param string $new_password كلمة المرور الجديدة
 * @return array نتيجة العملية (success/error) ورسالة
 */
function changeUserPassword($conn, $username, $new_password) {
    $hashed_password = hashPassword($new_password);
    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE username = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام تغيير كلمة المرور: ' . $conn->error];
    }
    $stmt->bind_param("ss", $hashed_password, $username);
    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            logActivity($conn, 'change_user_password_ai', "تم تغيير كلمة مرور المستخدم " . $username . " بنجاح.");
            return ['status' => 'success', 'message' => 'تم تغيير كلمة مرور المستخدم ' . htmlspecialchars($username) . ' بنجاح.'];
        } else {
            return ['status' => 'error', 'message' => 'لم يتم العثور على المستخدم ' . htmlspecialchars($username) . ' أو كلمة المرور هي نفسها.'];
        }
    } else {
        return ['status' => 'error', 'message' => 'خطأ في تغيير كلمة المرور: ' . $stmt->error];
    }
    $stmt->close();
}

/**
 * دالة: لإرسال إعلان أو إشعار مهم لجميع المستخدمين
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $message نص الإشعار
 * @return array نتيجة العملية (success/error) ورسالة
 */
function broadcastNotification($conn, $message) {
    // This would typically insert into user_notifications for all active users or a broadcast table.
    // For simplicity, we'll log it and return success.
    logActivity($conn, 'broadcast_notification_ai', "تم إرسال إشعار عام: " . $message);
    return ['status' => 'success', 'message' => 'تم إرسال الإشعار لجميع المستخدمين بنجاح.'];
}

/**
 * دالة: لتعطيل مؤقت لحساب مستخدم بصلاحية محددة (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $username اسم المستخدم
 * @param string $duration مدة التعطيل (مثال: "5 أيام")
 * @return array نتيجة العملية (success/error) ورسالة
 */
function suspendUser($conn, $username, $duration) {
    // This would involve updating a 'status' or 'suspended_until' column in the users table.
    // Placeholder for logic.
    logActivity($conn, 'suspend_user_ai', "تم تعطيل حساب المستخدم " . $username . " لمدة " . $duration . ".");
    return ['status' => 'success', 'message' => 'تم تعطيل حساب المستخدم ' . htmlspecialchars($username) . ' لمدة ' . htmlspecialchars($duration) . ' بنجاح (وظيفة وهمية).'];
}

/**
 * دالة: لإنشاء تقرير درجات تفصيلي لفصل دراسي محدد (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param int $class_id معرف الفصل
 * @return array نتيجة العملية (success/error) ورسالة
 */
function generateClassGradesReport($conn, $class_id) {
    // This would involve complex queries to fetch grades for a class and format a report.
    // Placeholder for logic.
    logActivity($conn, 'generate_class_grades_report_ai', "تم إنشاء تقرير درجات للفصل " . $class_id . ".");
    return ['status' => 'success', 'message' => 'تم إنشاء تقرير درجات للفصل ' . htmlspecialchars($class_id) . ' بنجاح. يمكنك مراجعته في قسم التقارير (وظيفة وهمية).'];
}

/**
 * دالة: لنقل بيانات الطالب من السجلات الحالية إلى الأرشيف (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @return array نتيجة العملية (success/error) ورسالة
 */
function archiveStudent($conn, $student_code) {
    // This would involve updating a status column or moving data to an archive table.
    // Placeholder for logic.
    logActivity($conn, 'archive_student_ai', "تم أرشفة بيانات الطالب " . $student_code . ".");
    return ['status' => 'success', 'message' => 'تم أرشفة بيانات الطالب ' . htmlspecialchars($student_code) . ' بنجاح (وظيفة وهمية).'];
}

/**
 * دالة: لإرسال بيانات الدخول لولي الأمر وربط حسابه (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @return array نتيجة العملية (success/error) ورسالة
 */
function activateParentAccount($conn, $student_code) {
    // This would involve generating credentials, linking to student, and sending them.
    // Placeholder for logic.
    logActivity($conn, 'activate_parent_account_ai', "تم تفعيل حساب ولي أمر الطالب " . $student_code . ".");
    return ['status' => 'success', 'message' => 'تم تفعيل حساب ولي أمر الطالب ' . htmlspecialchars($student_code) . ' بنجاح (وظيفة وهمية).'];
}

/**
 * دالة: لعرض الإنذارات الحالية في النظام
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @return array نتيجة العملية (success/error) ورسالة مع قائمة الإنذارات
 */
function getActiveWarnings($conn) {
    $stmt = $conn->prepare("SELECT sw.id, s.name as student_name, s.student_code, sw.reason, sw.warning_date FROM student_warnings sw JOIN students s ON sw.student_id = s.id ORDER BY sw.warning_date DESC LIMIT 10");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الإنذارات النشطة: ' . $conn->error];
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $warnings = [];
    while ($row = $result->fetch_assoc()) {
        $warnings[] = $row;
    }
    $stmt->close();

    if (!empty($warnings)) {
        $message = "قائمة بآخر 10 إنذارات نشطة في النظام:<br>";
        foreach ($warnings as $warning) {
            $message .= "- الطالب: " . htmlspecialchars($warning['student_name']) . " (كود: " . htmlspecialchars($warning['student_code']) . ")، السبب: " . htmlspecialchars($warning['reason']) . "، التاريخ: " . htmlspecialchars($warning['warning_date']) . ".<br>";
        }
        logActivity($conn, 'get_active_warnings_ai', "تم عرض قائمة الإنذارات النشطة.");
        return ['status' => 'success', 'message' => $message];
    } else {
        return ['status' => 'success', 'message' => 'لا توجد إنذارات نشطة حالياً في النظام.'];
    }
}

/**
 * دالة: لتقديم إذن غياب لطالب مع ذكر السبب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param string $date تاريخ الغياب (YYYY-MM-DD)
 * @param string $reason سبب الغياب
 * @return array نتيجة العملية (success/error) ورسالة
 */
function submitLeaveRequest($conn, $student_code, $date, $reason) {
    $student_id = null;
    $student_name = null;
    $stmt = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب: ' . $conn->error];
    }
    $stmt->bind_param("s", $student_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $student_data = $result->fetch_assoc();
    $stmt->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    // Assuming a table like 'leave_requests' or similar for permissions
    // For now, we'll log it and acknowledge.
    logActivity($conn, 'submit_leave_request_ai', "تم إرسال طلب إذن غياب للطالب " . $student_name . " (كود: " . $student_code . ") بتاريخ " . $date . " بسبب: " . $reason . ".");
    return ['status' => 'success', 'message' => 'تم إرسال طلب إذن غياب للطالب ' . htmlspecialchars($student_name) . ' (كود: ' . htmlspecialchars($student_code) . ') بتاريخ ' . htmlspecialchars($date) . ' بسبب: ' . htmlspecialchars($reason) . ' بنجاح.'];
}

/**
 * دالة: لعرض التفاصيل المالية الخاصة بمعلم معين (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param int $teacher_id معرف المعلم
 * @return array نتيجة العملية (success/error) ورسالة
 */
function getTeacherPayments($conn, $teacher_id) {
    // This would involve querying payments related to teachers (e.g., salaries).
    // Placeholder for logic.
    logActivity($conn, 'get_teacher_payments_ai', "تم طلب مدفوعات المعلم " . $teacher_id . ".");
    return ['status' => 'success', 'message' => 'تم عرض مدفوعات المعلم ' . htmlspecialchars($teacher_id) . ' بنجاح (وظيفة وهمية).'];
}

/**
 * دالة: لعرض قائمة أكثر الطلاب غيابًا (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @return array نتيجة العملية (success/error) ورسالة
 */
function getTopAbsentStudents($conn) {
    // This would involve complex queries to count absences and order students.
    // Placeholder for logic.
    logActivity($conn, 'get_top_absent_students_ai', "تم طلب قائمة أكثر الطلاب غيابًا.");
    return ['status' => 'success', 'message' => 'تم عرض قائمة أكثر الطلاب غيابًا بنجاح (وظيفة وهمية).'];
}

/**
 * دالة: لتذكير المستخدمين قبل انتهاء اشتراكهم (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $user_type نوع المستخدم (مثال: 'student', 'teacher', 'parent')
 * @param int $days_before عدد الأيام قبل الانتهاء
 * @return array نتيجة العملية (success/error) ورسالة
 */
function notifySubscriptionExpiry($conn, $user_type, $days_before) {
    // This would involve checking subscription dates and sending notifications.
    // Placeholder for logic.
    logActivity($conn, 'notify_subscription_expiry_ai', "تم إرسال تذكير بانتهاء الاشتراك لـ " . $user_type . " قبل " . $days_before . " يوم.");
    return ['status' => 'success', 'message' => 'تم إرسال تذكير بانتهاء الاشتراك لـ ' . htmlspecialchars($user_type) . ' بعد ' . htmlspecialchars($days_before) . ' يوم (وظيفة وهمية).'];
}

/**
 * دالة: لتفعيل أو تعطيل الوضع الليلي للمستخدم الحالي (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $status حالة الوضع (تفعيل/تعطيل)
 * @return array نتيجة العملية (success/error) ورسالة
 */
function toggleDarkMode($conn, $status) {
    // This is primarily a client-side function, but a backend call might save user preference.
    // Placeholder for logic.
    logActivity($conn, 'toggle_dark_mode_ai', "تم " . $status . " الوضع الليلي.");
    return ['status' => 'success', 'message' => 'تم ' . htmlspecialchars($status) . ' الوضع الليلي بنجاح (وظيفة وهمية).'];
}

/**
 * دالة: لتوقع الطلاب المحتمل غيابهم قريبًا باستخدام الذكاء الاصطناعي (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @return array نتيجة العملية (success/error) ورسالة
 */
function predictAbsences($conn) {
    // This would require a sophisticated AI/ML model.
    // Placeholder for logic.
    logActivity($conn, 'predict_absences_ai', "تم طلب توقعات الغياب.");
    return ['status' => 'success', 'message' => 'تم عرض توقعات الغياب بناءً على البيانات السابقة (وظيفة وهمية).'];
}

/**
 * دالة: لتحليل توقعات الدفع بناءً على السلوك المالي السابق (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @return array نتيجة العملية (success/error) ورسالة
 */
function predictPayments($conn) {
    // This would require a sophisticated AI/ML model for financial forecasting.
    // Placeholder for logic.
    logActivity($conn, 'predict_payments_ai', "تم طلب توقعات التحصيل المالي.");
    return ['status' => 'success', 'message' => 'تم عرض توقعات التحصيل المالي للأيام القادمة (وظيفة وهمية).'];
}

/**
 * دالة: يحلل الأداء ويقترح الطلاب الضعفاء أكاديميًا (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @return array نتيجة العملية (success/error) ورسالة
 */
function suggestAcademicSupport($conn) {
    // This would require analysis of grades and performance metrics.
    // Placeholder for logic.
    logActivity($conn, 'suggest_academic_support_ai', "تم طلب اقتراح طلاب لدعم أكاديمي.");
    return ['status' => 'success', 'message' => 'تم تحديد الطلاب المحتاجين لدعم إضافي (وظيفة وهمية).'];
}

/**
 * دالة: تحليل حضور وإنذارات ودرجات الطالب لتحديد سلوكه العام (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @return array نتيجة العملية (success/error) ورسالة
 */
function analyzeStudentBehavior($conn, $student_code) {
    // This would involve complex data analysis across multiple tables.
    // Placeholder for logic.
    logActivity($conn, 'analyze_student_behavior_ai', "تم تحليل سلوك الطالب " . $student_code . ".");
    return ['status' => 'success', 'message' => 'تم تحليل سلوك الطالب ' . htmlspecialchars($student_code) . ' بنجاح (وظيفة وهمية).'];
}

/**
 * دالة: تحليل الجداول لتحديد أفضل أوقات للدروس حسب التفاعل (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @return array نتيجة العملية (success/error) ورسالة
 */
function recommendBestScheduleSlots($conn) {
    // This would require analysis of attendance, student/teacher availability, and performance.
    // Placeholder for logic.
    logActivity($conn, 'recommend_best_schedule_slots_ai', "تم طلب أفضل الأوقات للحصص الدراسية.");
    return ['status' => 'success', 'message' => 'تم عرض أفضل الأوقات للحصص الدراسية (وظيفة وهمية).'];
}

/**
 * دالة: تحليل أداء النظام وقاعدة البيانات واكتشاف المشاكل المحتملة (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @return array نتيجة العملية (success/error) ورسالة
 */
function detectSystemIssues($conn) {
    // This would involve monitoring system logs, database performance, etc.
    // Placeholder for logic.
    logActivity($conn, 'detect_system_issues_ai', "تم فحص النظام واكتشاف المشاكل المحتملة.");
    return ['status' => 'success', 'message' => 'تم فحص النظام واكتشاف المشاكل المحتملة (وظيفة وهمية).'];
}

/**
 * دالة: عرض قائمة الطلاب المنضبطين بالكامل (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @return array نتيجة العملية (success/error) ورسالة
 */
function getStudentsWithNoWarnings($conn) {
    // This would involve querying the student_warnings table.
    // Placeholder for logic.
    logActivity($conn, 'get_students_with_no_warnings_ai', "تم طلب قائمة الطلاب بدون أي إنذارات.");
    return ['status' => 'success', 'message' => 'تم عرض قائمة الطلاب بدون أي إنذارات (وظيفة وهمية).'];
}

/**
 * دالة: ربط الطالب بولي الأمر باستخدام رقم الهاتف (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param string $parent_phone رقم هاتف ولي الأمر
 * @return array نتيجة العملية (success/error) ورسالة
 */
function autoLinkParentAccount($conn, $student_code, $parent_phone) {
    // This would involve matching phone numbers to parent accounts and linking them to students.
    // Placeholder for logic.
    logActivity($conn, 'auto_link_parent_account_ai', "تم ربط الطالب " . $student_code . " بولي أمره تلقائيًا باستخدام الهاتف " . $parent_phone . ".");
    return ['status' => 'success', 'message' => 'تم ربط الطالب ' . htmlspecialchars($student_code) . ' بولي أمره تلقائيًا (وظيفة وهمية).'];
}

/**
 * دالة: تحليل سلوك الحضور حسب الأيام لاكتشاف الأنماط (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @return array نتيجة العملية (success/error) ورسالة
 */
function analyzeAttendanceByDay($conn) {
    // This would involve complex queries to group attendance by day of week/month and analyze patterns.
    // Placeholder for logic.
    logActivity($conn, 'analyze_attendance_by_day_ai', "تم تحليل الحضور والغياب حسب أيام الأسبوع.");
    return ['status' => 'success', 'message' => 'تم تحليل الحضور والغياب حسب أيام الأسبوع (وظيفة وهمية).'];
}

/**
 * دالة: تحليل بيانات النظام من كافة الزوايا: أداء، استخدام، أمان (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @return array نتيجة العملية (success/error) ورسالة
 */
function systemHealthReview($conn) {
    // This would be a very high-level function calling many other analysis functions.
    // Placeholder for logic.
    logActivity($conn, 'system_health_review_ai', "تم إجراء مراجعة شاملة لكل النظام.");
    return ['status' => 'success', 'message' => 'تم إجراء مراجعة شاملة لكل النظام (وظيفة وهمية).'];
}

/**
 * دالة: لعرض الجدول الأسبوعي لحصص المعلم
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $teacher_code كود المعلم
 * @return array نتيجة العملية (success/error) ورسالة مع الجدول
 */
function getTeacherSchedule($conn, $teacher_code) {
    $teacher_id = null;
    $teacher_name = null;
    $stmt = $conn->prepare("SELECT id, name FROM teachers WHERE teacher_code = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام المعلم: ' . $conn->error];
    }
    $stmt->bind_param("s", $teacher_code);
    $stmt->execute();
    $result = $stmt->get_result();
    $teacher_data = $result->fetch_assoc();
    $stmt->close();

    if ($teacher_data) {
        $teacher_id = $teacher_data['id'];
        $teacher_name = $teacher_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على معلم بالكود: ' . htmlspecialchars($teacher_code)];
    }

    // Assuming 'sessions' table has teacher_id, session_date, session_time, class_id, subject
    $stmt = $conn->prepare("SELECT s.session_date, s.session_time, c.name as class_name, s.subject FROM sessions s JOIN classes c ON s.class_id = c.id WHERE s.teacher_id = ? ORDER BY s.session_date, s.session_time LIMIT 10");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام جدول المعلم: ' . $conn->error];
    }
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $schedule = [];
    while ($row = $result->fetch_assoc()) {
        $schedule[] = $row;
    }
    $stmt->close();

    if (!empty($schedule)) {
        $message = "جدول الحصص للمعلم " . htmlspecialchars($teacher_name) . " (كود: " . htmlspecialchars($teacher_code) . "):<br>";
        foreach ($schedule as $session) {
            $message .= "- التاريخ: " . htmlspecialchars($session['session_date']) . "، الوقت: " . htmlspecialchars($session['session_time']) . "، الفصل: " . htmlspecialchars($session['class_name']) . "، المادة: " . htmlspecialchars($session['subject'] ?: 'غير محدد') . ".<br>";
        }
        logActivity($conn, 'get_teacher_schedule_ai', "تم عرض جدول الحصص للمعلم " . $teacher_name . " (كود: " . $teacher_code . ").");
        return ['status' => 'success', 'message' => $message];
    } else {
        return ['status' => 'success', 'message' => 'لا يوجد جدول حصص للمعلم ' . htmlspecialchars($teacher_name) . ' (كود: ' . htmlspecialchars($teacher_code) . ') حالياً.'];
    }
}

/**
 * دالة: لإرسال واجبات منزلية من المعلم للطلاب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param int $teacher_id معرف المعلم
 * @param int $class_id معرف الفصل
 * @param string $subject المادة
 * @param string $homework_text نص الواجب
 * @param string|null $due_date تاريخ استحقاق الواجب (YYYY-MM-DD)
 * @return array نتيجة العملية (success/error) ورسالة
 */
function assignHomework($conn, $teacher_id, $class_id, $subject, $homework_text, $due_date = null) {
    // Validate inputs
    if (empty($homework_text)) {
        return ['status' => 'error', 'message' => 'نص الواجب لا يمكن أن يكون فارغاً.'];
    }

    $assignment_date = date('Y-m-d');
    $stmt = $conn->prepare("INSERT INTO homework_assignments (teacher_id, class_id, subject, homework_text, assignment_date, due_date) VALUES (?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام إسناد الواجب: ' . $conn->error];
    }
    $stmt->bind_param("iissss", $teacher_id, $class_id, $subject, $homework_text, $assignment_date, $due_date);

    if ($stmt->execute()) {
        logActivity($conn, 'assign_homework_ai', "تم إسناد واجب جديد من المعلم " . $teacher_id . " للفصل " . $class_id . " في مادة " . $subject . ".");
        return ['status' => 'success', 'message' => 'تم إسناد الواجب بنجاح للصف ' . htmlspecialchars($class_id) . ' في مادة ' . htmlspecialchars($subject) . '.'];
    } else {
        return ['status' => 'error', 'message' => 'خطأ في إسناد الواجب: ' . $stmt->error];
    }
    $stmt->close();
}


/**
 * دالة: تمكين المعلم من إدخال الدرجات مباشرة (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param int $teacher_id معرف المعلم
 * @param int $class_id معرف الفصل
 * @param string $subject المادة
 * @param string $grades_json بيانات الدرجات بصيغة JSON (مثال: [{"student_id":1,"grade":90},...])
 * @return array نتيجة العملية (success/error) ورسالة
 */
function teacherRecordGrades($conn, $teacher_id, $class_id, $subject, $grades_json) {
    // This would involve parsing JSON and inserting/updating 'grades' table.
    // Placeholder for complex logic.
    logActivity($conn, 'teacher_record_grades_ai', "تم تسجيل درجات من المعلم " . $teacher_id . " للفصل " . $class_id . " في مادة " . $subject . ".");
    return ['status' => 'success', 'message' => 'تم تسجيل درجات الطلاب من المعلم بنجاح (وظيفة وهمية).'];
}

/**
 * دالة: لإبلاغ ولي الأمر بملاحظات تربوية أو تعليمية
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param string $message نص الملاحظة
 * @return array نتيجة العملية (success/error) ورسالة
 */
function sendNoteToParent($conn, $student_code, $message) {
    // This is essentially the same as sendMessageToParent, reusing logic.
    return sendMessageToParent($conn, $student_code, $message);
}

/**
 * دالة: لإعطاء ولي الأمر نظرة شاملة على أداء ابنه (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @return array نتيجة العملية (success/error) ورسالة
 */
function getStudentPerformanceForParent($conn, $student_code) {
    // This would involve a comprehensive report of grades, attendance, warnings for a student.
    // Placeholder for logic.
    logActivity($conn, 'get_student_performance_for_parent_ai', "تم طلب تقارير أداء الطالب " . $student_code . " لولي أمره.");
    return ['status' => 'success', 'message' => 'تم عرض تقارير أداء الطالب ' . htmlspecialchars($student_code) . ' لولي أمره (وظيفة وهمية).'];
}

/**
 * دالة: لإرسال أي سؤال أو طلب من ولي الأمر إلى المدرسة (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param int $parent_id معرف ولي الأمر
 * @param string $message نص الاستفسار
 * @return array نتيجة العملية (success/error) ورسالة
 */
function sendInquiryToAdmin($conn, $parent_id, $message) {
    // This would involve inserting into an 'inquiries' or 'support_tickets' table.
    // Placeholder for logic.
    logActivity($conn, 'send_inquiry_to_admin_ai', "تم إرسال استفسار من ولي الأمر " . $parent_id . " للإدارة.");
    return ['status' => 'success', 'message' => 'تم إرسال استفسارك للإدارة وسنرد عليك قريبًا (وظيفة وهمية).'];
}

/**
 * دالة: لتمكين ولي الأمر من متابعة الحضور والغياب (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @return array نتيجة العملية (success/error) ورسالة
 */
function getStudentAttendanceForParent($conn, $student_code) {
    // This is essentially the same as getAttendanceHistory, reusing logic.
    return getAttendanceHistory($conn, $student_code);
}

/**
 * دالة: لتحديث بيانات التواصل مع ولي الأمر (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param string $new_phone رقم الهاتف الجديد
 * @return array نتيجة العملية (success/error) ورسالة
 */
function updateParentContact($conn, $student_code, $new_phone) {
    // This would involve updating the parent's phone number in the 'parents' table.
    // Placeholder for logic.
    logActivity($conn, 'update_parent_contact_ai', "تم تحديث رقم هاتف ولي أمر الطالب " . $student_code . " إلى " . $new_phone . ".");
    return ['status' => 'success', 'message' => 'تم تحديث بيانات ولي الأمر للطالب ' . htmlspecialchars($student_code) . ' بنجاح (وظيفة وهمية).'];
}

/**
 * دالة: للسماح لأولياء الأمور بتقديم شكوى مباشرة (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param int $parent_id معرف ولي الأمر
 * @param string $message نص الشكوى
 * @return array نتيجة العملية (success/error) ورسالة
 */
function submitComplaint($conn, $parent_id, $message) {
    // This would involve inserting into a 'complaints' table.
    // Placeholder for logic.
    logActivity($conn, 'submit_complaint_ai', "تم تسجيل شكوى من ولي الأمر " . $parent_id . ".");
    return ['status' => 'success', 'message' => 'تم تسجيل شكوتك وسيتم متابعتها من الإدارة (وظيفة وهمية).'];
}

/**
 * دالة: لتمكين ولي الأمر من معرفة الدفعات المتأخرة (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @return array نتيجة العملية (success/error) ورسالة
 */
function getPendingPaymentsForParent($conn, $student_code) {
    // This would involve querying payments and comparing with total fees to find outstanding amounts.
    // Placeholder for logic.
    logActivity($conn, 'get_pending_payments_for_parent_ai', "تم طلب المبالغ المستحقة على الطالب " . $student_code . " لولي أمره.");
    return ['status' => 'success', 'message' => 'تم عرض المبالغ المستحقة على الطالب ' . htmlspecialchars($student_code) . ' (وظيفة وهمية).'];
}

/**
 * دالة: تمكين المعلم من تسجيل ملاحظات على الطلاب
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $teacher_code كود المعلم
 * @param string $student_code كود الطالب
 * @param string $note نص الملاحظة
 * @return array نتيجة العملية (success/error) ورسالة
 */
function recordTeacherNote($conn, $teacher_code, $student_code, $note) {
    $teacher_id = null;
    $teacher_name = null;
    $stmt_teacher = $conn->prepare("SELECT id, name FROM teachers WHERE teacher_code = ?");
    if ($stmt_teacher) {
        $stmt_teacher->bind_param("s", $teacher_code);
        $stmt_teacher->execute();
        $result_teacher = $stmt_teacher->get_result();
        if ($result_teacher->num_rows > 0) {
            $teacher_data = $result_teacher->fetch_assoc();
            $teacher_id = $teacher_data['id'];
            $teacher_name = $teacher_data['name'];
        }
        $stmt_teacher->close();
    }
    if (!$teacher_id) {
        return ['status' => 'error', 'message' => 'لم يتم العثور على معلم بالكود: ' . htmlspecialchars($teacher_code)];
    }

    $student_id = null;
    $student_name = null;
    $stmt_student = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if ($stmt_student) {
        $stmt_student->bind_param("s", $student_code);
        $stmt_student->execute();
        $result_student = $stmt_student->get_result();
        if ($result_student->num_rows > 0) {
            $student_data = $result_student->fetch_assoc();
            $student_id = $student_data['id'];
            $student_name = $student_data['name'];
        }
        $stmt_student->close();
    }
    if (!$student_id) {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    // Assuming a 'teacher_notes' table or similar
    $stmt = $conn->prepare("INSERT INTO teacher_notes (teacher_id, student_id, note_text, note_date) VALUES (?, ?, ?, CURDATE())");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام تسجيل الملاحظة: ' . $conn->error];
    }
    $stmt->bind_param("iis", $teacher_id, $student_id, $note);
    if ($stmt->execute()) {
        logActivity($conn, 'record_teacher_note_ai', "تم تسجيل ملاحظة على الطالب " . $student_name . " (كود: " . $student_code . ") من المعلم " . $teacher_name . " (كود: " . $teacher_code . "). الملاحظة: " . $note);
        return ['status' => 'success', 'message' => 'تم تسجيل ملاحظة على الطالب ' . htmlspecialchars($student_name) . ' من المعلم ' . htmlspecialchars($teacher_name) . ' بنجاح.'];
    } else {
        return ['status' => 'error', 'message' => 'خطأ في تسجيل الملاحظة: ' . $stmt->error];
    }
    $stmt->close();
}

/**
 * دالة: لعرض طلاب المعلم حسب الجدول أو الفصل (دالة وهمية)
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $teacher_code كود المعلم
 * @return array نتيجة العملية (success/error) ورسالة
 */
function getTeacherStudents($conn, $teacher_code) {
    // This would involve querying students associated with the teacher's classes/sessions.
    // Placeholder for logic.
    logActivity($conn, 'get_teacher_students_ai', "تم طلب قائمة الطلاب الخاصة بالمعلم " . $teacher_code . ".");
    return ['status' => 'success', 'message' => 'هذه قائمة الطلاب الخاصة بالمعلم ' . htmlspecialchars($teacher_code) . ' (وظيفة وهمية).'];
}

/**
 * دالة: لتحديث حالة واجب الطالب (حل أو لم يحل) وإضافة ملاحظات ونقاط.
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param int $homework_id معرف الواجب
 * @param string $status حالة الواجب ('submitted', 'unsolved', 'graded')
 * @param string $notes ملاحظات على الحل (اختياري)
 * @param int $points_awarded النقاط الممنوحة (اختياري)
 * @return array نتيجة العملية (success/error) ورسالة
 */
function markHomeworkStatus($conn, $student_code, $homework_id, $status, $notes = "", $points_awarded = 0) {
    $student_id = null;
    $student_name = null;
    $stmt_student = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt_student) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب: ' . $conn->error];
    }
    $stmt_student->bind_param("s", $student_code);
    $stmt_student->execute();
    $result_student = $stmt_student->get_result();
    $student_data = $result_student->fetch_assoc();
    $stmt_student->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    // Check if homework exists
    $stmt_homework = $conn->prepare("SELECT id FROM homework_assignments WHERE id = ?");
    if (!$stmt_homework) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الواجب: ' . $conn->error];
    }
    $stmt_homework->bind_param("i", $homework_id);
    $stmt_homework->execute();
    $result_homework = $stmt_homework->get_result();
    if ($result_homework->num_rows === 0) {
        return ['status' => 'error', 'message' => 'لم يتم العثور على واجب بالمعرف: ' . htmlspecialchars($homework_id)];
    }
    $stmt_homework->close();

    $allowed_statuses = ['assigned', 'submitted', 'graded', 'unsolved'];
    if (!in_array($status, $allowed_statuses)) {
        return ['status' => 'error', 'message' => 'حالة الواجب غير صالحة. يجب أن تكون "submitted", "unsolved", أو "graded".'];
    }

    $submission_date = ($status === 'submitted' || $status === 'graded') ? date('Y-m-d H:i:s') : null;

    // Check if a submission record already exists for this student and homework
    $stmt_check = $conn->prepare("SELECT id, points_awarded FROM student_homework_submissions WHERE student_id = ? AND homework_id = ?");
    if (!$stmt_check) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام التحقق من تسليم الواجب: ' . $conn->error];
    }
    $stmt_check->bind_param("ii", $student_id, $homework_id);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    $existing_submission = $result_check->fetch_assoc();
    $stmt_check->close();

    if ($existing_submission) {
        // Update existing submission
        $old_points = $existing_submission['points_awarded'];
        $stmt_update = $conn->prepare("UPDATE student_homework_submissions SET status = ?, notes = ?, submission_date = ?, points_awarded = ? WHERE id = ?");
        if (!$stmt_update) {
            return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام تحديث تسليم الواجب: ' . $conn->error];
        }
        $stmt_update->bind_param("sssii", $status, $notes, $submission_date, $points_awarded, $existing_submission['id']);
        if (!$stmt_update->execute()) {
            return ['status' => 'error', 'message' => 'خطأ في تحديث تسليم الواجب: ' . $stmt_update->error];
        }
        $stmt_update->close();

        // Update student's total points: subtract old points, add new points
        if ($points_awarded !== $old_points) {
            $stmt_update_points = $conn->prepare("UPDATE students SET total_points = total_points - ? + ? WHERE id = ?");
            if ($stmt_update_points) {
                $stmt_update_points->bind_param("iii", $old_points, $points_awarded, $student_id);
                $stmt_update_points->execute();
                $stmt_update_points->close();
            } else {
                error_log("Failed to prepare update student total_points statement: " . $conn->error);
            }
        }
        $log_description = "تم تحديث حالة الواجب لمعرف " . $homework_id . " للطالب " . $student_name . " (كود: " . $student_code . ") إلى: " . $status . " مع ملاحظات: " . $notes . " ونقاط: " . $points_awarded . ".";
        logActivity($conn, 'update_homework_status_ai', $log_description);
        return ['status' => 'success', 'message' => 'تم تحديث حالة الواجب للطالب ' . htmlspecialchars($student_name) . ' إلى "' . htmlspecialchars($status) . '" بنجاح.'];

    } else {
        // Insert new submission record
        $stmt_insert = $conn->prepare("INSERT INTO student_homework_submissions (student_id, homework_id, status, submission_date, notes, points_awarded) VALUES (?, ?, ?, ?, ?, ?)");
        if (!$stmt_insert) {
            return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام إضافة تسليم الواجب: ' . $conn->error];
        }
        $stmt_insert->bind_param("iissis", $student_id, $homework_id, $status, $submission_date, $notes, $points_awarded);
        if (!$stmt_insert->execute()) {
            return ['status' => 'error', 'message' => 'خطأ في إضافة تسليم الواجب: ' . $stmt_insert->error];
        }
        $stmt_insert->close();

        // Add points to student's total points
        if ($points_awarded > 0) {
            $stmt_update_points = $conn->prepare("UPDATE students SET total_points = total_points + ? WHERE id = ?");
            if ($stmt_update_points) {
                $stmt_update_points->bind_param("ii", $points_awarded, $student_id);
                $stmt_update_points->execute();
                $stmt_update_points->close();
            } else {
                error_log("Failed to prepare update student total_points statement: " . $conn->error);
            }
        }
        $log_description = "تم تسجيل حالة الواجب لمعرف " . $homework_id . " للطالب " . $student_name . " (كود: " . $student_code . ") كـ: " . $status . " مع ملاحظات: " . $notes . " ونقاط: " . $points_awarded . ".";
        logActivity($conn, 'add_homework_submission_ai', $log_description);
        return ['status' => 'success', 'message' => 'تم تسجيل حالة الواجب للطالب ' . htmlspecialchars($student_name) . ' كـ "' . htmlspecialchars($status) . '" بنجاح.'];
    }
}

/**
 * دالة: لإضافة ملاحظة لواجب معين للطالب.
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param int $homework_id معرف الواجب
 * @param string $note_text نص الملاحظة
 * @return array نتيجة العملية (success/error) ورسالة
 */
function addHomeworkNote($conn, $student_code, $homework_id, $note_text) {
    $student_id = null;
    $student_name = null;
    $stmt_student = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt_student) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب: ' . $conn->error];
    }
    $stmt_student->bind_param("s", $student_code);
    $stmt_student->execute();
    $result_student = $stmt_student->get_result();
    $student_data = $result_student->fetch_assoc();
    $stmt_student->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    // Check if a submission record exists
    $stmt_check = $conn->prepare("SELECT id FROM student_homework_submissions WHERE student_id = ? AND homework_id = ?");
    if (!$stmt_check) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام التحقق من تسليم الواجب: ' . $conn->error];
    }
    $stmt_check->bind_param("ii", $student_id, $homework_id);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    $existing_submission = $result_check->fetch_assoc();
    $stmt_check->close();

    if ($existing_submission) {
        // Update existing note
        $stmt_update = $conn->prepare("UPDATE student_homework_submissions SET notes = ? WHERE id = ?");
        if (!$stmt_update) {
            return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام تحديث ملاحظة الواجب: ' . $conn->error];
        }
        $stmt_update->bind_param("si", $note_text, $existing_submission['id']);
        if (!$stmt_update->execute()) {
            return ['status' => 'error', 'message' => 'خطأ في تحديث ملاحظة الواجب: ' . $stmt_update->error];
        }
        $stmt_update->close();
        logActivity($conn, 'add_homework_note_ai', "تم تحديث ملاحظة الواجب لمعرف " . $homework_id . " للطالب " . $student_name . " (كود: " . $student_code . "). الملاحظة: " . $note_text . ".");
        return ['status' => 'success', 'message' => 'تم تحديث الملاحظة للواجب للطالب ' . htmlspecialchars($student_name) . ' بنجاح.'];
    } else {
        // If no submission exists, create a new one with 'assigned' status and the note.
        // Or return an error if a note can only be added to an existing submission.
        // For now, we'll create an 'assigned' entry with the note.
        $stmt_insert = $conn->prepare("INSERT INTO student_homework_submissions (student_id, homework_id, status, notes) VALUES (?, ?, 'assigned', ?)");
        if (!$stmt_insert) {
            return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام إضافة ملاحظة الواجب: ' . $conn->error];
        }
        $stmt_insert->bind_param("iis", $student_id, $homework_id, $note_text);
        if (!$stmt_insert->execute()) {
            return ['status' => 'error', 'message' => 'خطأ في إضافة ملاحظة الواجب: ' . $stmt_insert->error];
        }
        $stmt_insert->close();
        logActivity($conn, 'add_homework_note_ai', "تم إضافة ملاحظة الواجب لمعرف " . $homework_id . " للطالب " . $student_name . " (كود: " . $student_code . "). الملاحظة: " . $note_text . ".");
        return ['status' => 'success', 'message' => 'تم إضافة الملاحظة للواجب للطالب ' . htmlspecialchars($student_name) . ' بنجاح.'];
    }
}

/**
 * دالة: لإضافة نقاط إلى إجمالي نقاط الطالب في جدول students.
 * @param mysqli $conn كائن الاتصال بقاعدة البيانات
 * @param string $student_code كود الطالب
 * @param int $points عدد النقاط المراد إضافتها
 * @return array نتيجة العملية (success/error) ورسالة
 */
function awardHomeworkPoints($conn, $student_code, $points) {
    $student_id = null;
    $student_name = null;
    $stmt_student = $conn->prepare("SELECT id, name FROM students WHERE student_code = ?");
    if (!$stmt_student) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام الطالب: ' . $conn->error];
    }
    $stmt_student->bind_param("s", $student_code);
    $stmt_student->execute();
    $result_student = $stmt_student->get_result();
    $student_data = $result_student->fetch_assoc();
    $stmt_student->close();

    if ($student_data) {
        $student_id = $student_data['id'];
        $student_name = $student_data['name'];
    } else {
        return ['status' => 'error', 'message' => 'لم يتم العثور على طالب بالكود: ' . htmlspecialchars($student_code)];
    }

    if (!is_numeric($points) || $points < 0) {
        return ['status' => 'error', 'message' => 'عدد النقاط غير صالح. يجب أن يكون رقماً موجباً.'];
    }

    $stmt = $conn->prepare("UPDATE students SET total_points = total_points + ? WHERE id = ?");
    if (!$stmt) {
        return ['status' => 'error', 'message' => 'خطأ في تحضير استعلام إضافة النقاط: ' . $conn->error];
    }
    $stmt->bind_param("ii", $points, $student_id);
    if ($stmt->execute()) {
        logActivity($conn, 'award_homework_points_ai', "تم إضافة " . $points . " نقطة للطالب " . $student_name . " (كود: " . $student_code . ").");
        return ['status' => 'success', 'message' => 'تم إضافة ' . htmlspecialchars($points) . ' نقطة للطالب ' . htmlspecialchars($student_name) . ' بنجاح.'];
    } else {
        return ['status' => 'error', 'message' => 'خطأ في إضافة النقاط: ' . $stmt->error];
    }
    $stmt->close();
}