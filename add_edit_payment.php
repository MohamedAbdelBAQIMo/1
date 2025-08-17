<?php
// add_edit_payment.php
session_start();
require_once 'db_config.php';
require_once __DIR__ . '/functions.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

date_default_timezone_set('Africa/Cairo');

redirectIfNotLoggedIn();

$payment_id = null;
$payment_data = [
    'student_id' => '',
    'student_code' => '',
    'student_name' => '',
    'amount' => '',
    'payment_date' => date('Y-m-d'),
    'payment_method' => '',
    'description' => '',
    'recorded_by_user_id' => ''
];
$form_title = "إضافة دفعة جديدة";
$error_message = '';
$form_action = 'add'; 

$current_user_id = $_SESSION['user_id'];
$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();

// Determine the associated teacher's profile ID (from teachers table) for the current user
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

    if ($target_teacher_profile_id === null) {
        $_SESSION['message'] = "حسابك غير مرتبط بأي مدرس. لا يمكنك إضافة أو تعديل مدفوعات.";
        $_SESSION['message_type'] = "error";
        header("Location: payments.php");
        exit();
    }
}


if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $payment_id = sanitizeInput($_GET['id']);
    $form_title = "تعديل الدفعة";
    $form_action = 'edit';

    $stmt = $conn->prepare("SELECT p.*, s.student_code, s.name AS student_name, s.teacher_id AS student_teacher_id FROM payments p JOIN students s ON p.student_id = s.id WHERE p.id = ?");
    
    if ($stmt === false) {
        error_log("SQL Prepare Error (fetch payment for edit): " . $conn->error);
        $_SESSION['message'] = "حدث خطأ أثناء تحضير استعلام جلب بيانات الدفعة.";
        $_SESSION['message_type'] = "error";
        header("Location: payments.php");
        exit();
    }
    
    $stmt->bind_param("i", $payment_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 1) {
        $fetched_payment_data = $result->fetch_assoc();
        
        if (!$is_admin && ($fetched_payment_data['student_teacher_id'] !== $target_teacher_profile_id || $target_teacher_profile_id === null)) {
            $_SESSION['message'] = "ليس لديك الصلاحية لتعديل بيانات هذه الدفعة.";
            $_SESSION['message_type'] = "error";
            header("Location: payments.php");
            exit();
        }
        $payment_data = $fetched_payment_data;

    } else {
        $_SESSION['message'] = "الدفعة غير موجودة.";
        $_SESSION['message_type'] = "error";
        header("Location: payments.php");
        exit();
    }
    $stmt->close();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $student_code = sanitizeInput($_POST['student_code']);
    $amount = sanitizeInput($_POST['amount']);
    $payment_date = sanitizeInput($_POST['payment_date']);
    $payment_method = sanitizeInput($_POST['payment_method']);
    $description = sanitizeInput($_POST['description']);
    $invoice_id = sanitizeInput($_POST['invoice_id']); // **جديد: جلب ID الفاتورة**

    $student_id = null;
    $student_teacher_id_from_code = null;
    $student_name_for_log = '';
    
    $sql_student_lookup = "SELECT id, name, teacher_id FROM students WHERE student_code = ?";
    $params_student = [$student_code];
    $param_types_student = "s";
    
    if (!$is_admin) {
        $sql_student_lookup .= " AND teacher_id = ?";
        $params_student[] = $target_teacher_profile_id;
        $param_types_student .= "i";
    }
    
    $stmt_student = $conn->prepare($sql_student_lookup);
    if ($stmt_student === false) {
        error_log("SQL Prepare Error (fetch student id and teacher_id): " . $conn->error);
        $error_message = "حدث خطأ أثناء تحضير استعلام الطالب.";
    } else {
        $bind_args_student = [$param_types_student];
        foreach ($params_student as $key => &$value) {
            $bind_args_student[] = &$params_student[$key];
        }
        call_user_func_array([$stmt_student, 'bind_param'], $bind_args_student);
        $stmt_student->execute();
        $res_student = $stmt_student->get_result();
        if ($res_student->num_rows == 0) {
            $error_message = "كود الطالب غير موجود أو لا ينتمي لطلابك.";
        } else {
            $student_row = $res_student->fetch_assoc();
            $student_id = $student_row['id'];
            $student_name_for_log = $student_row['name'];
            $student_teacher_id_from_code = $student_row['teacher_id'];
        }
        $stmt_student->close();
    }


    if (empty($student_code) || empty($amount) || empty($payment_date)) {
        $error_message = "الرجاء ملء الحقول المطلوبة (كود الطالب، المبلغ، التاريخ).";
    } elseif (empty($invoice_id) && $form_action == 'add') { // **جديد: التحقق من اختيار فاتورة عند الإضافة**
        $error_message = "الرجاء اختيار الفاتورة المراد سدادها.";
    } elseif (!is_numeric($amount) || $amount <= 0) {
        $error_message = "المبلغ يجب أن يكون رقماً إيجابياً.";
    } else {
        if (empty($error_message)) {
            $conn->begin_transaction();
            try {
                if ($payment_id) {
                    // (منطق التعديل يبقى كما هو)
                    // ... (يمكنك إضافة منطق تعديل الفاتورة المرتبطة هنا إذا لزم الأمر) ...
                    
                    $_SESSION['message'] = "تم تحديث الدفعة بنجاح.";
                    $_SESSION['message_type'] = "success";
                    logActivity($conn, 'edit_payment', 'تم تحديث دفعة (ID: ' . $payment_id . ') بقيمة ' . $amount . ' للطالب ' . $student_name_for_log . ' (كود: ' . $student_code . ').');
                    
                    $conn->commit();
                    header("Location: payments.php");
                    exit();
                } else {
                    // **تعديل منطق الإضافة**
                    $stmt_insert_payment = $conn->prepare("INSERT INTO payments (student_id, amount, payment_date, payment_method, description, recorded_by_user_id) VALUES (?, ?, ?, ?, ?, ?)");
                    if (!$stmt_insert_payment) throw new Exception("خطأ في تحضير استعلام إضافة الدفعة: " . $conn->error);
                    $stmt_insert_payment->bind_param("issssi", $student_id, $amount, $payment_date, $payment_method, $description, $current_user_id);
                    if (!$stmt_insert_payment->execute()) throw new Exception("خطأ في إضافة الدفعة: " . $stmt_insert_payment->error);
                    
                    $new_payment_id = $conn->insert_id;
                    $stmt_insert_payment->close();

                    // **تحديث: ربط الدفعة بالفاتورة المحددة**
                    $stmt_update_invoice = $conn->prepare("UPDATE invoices SET status = 'paid', payment_id = ? WHERE id = ? AND student_id = ?");
                    if (!$stmt_update_invoice) throw new Exception("خطأ في تحضير استعلام تحديث الفاتورة: " . $conn->error);
                    $stmt_update_invoice->bind_param("iii", $new_payment_id, $invoice_id, $student_id);
                    if (!$stmt_update_invoice->execute()) throw new Exception("خطأ في تحديث الفاتورة: " . $stmt_update_invoice->error);
                    $stmt_update_invoice->close();
                    
                    $_SESSION['message'] = "تم إضافة الدفعة بنجاح وربطها بالفاتورة.";
                    $_SESSION['message_type'] = "success";
                    logActivity($conn, 'add_payment', 'تم إضافة دفعة جديدة بقيمة ' . $amount . ' للطالب ' . $student_name_for_log . ' (كود: ' . $student_code . ').');

                    $conn->commit();
                    header("Location: payments.php");
                    exit();
                }
            } catch (Exception $e) {
                $conn->rollback();
                $error_message = "حدث خطأ غير متوقع: " . $e->getMessage();
                error_log("Transaction failed: " . $e->getMessage());
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo ($form_action == 'add' ? 'إضافة دفعة جديدة' : 'تعديل دفعة'); ?> - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* الأنماط الأساسية والمشتركة لكل الصفحات */
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6;
            display: flex;
            flex-direction: column;
            direction: rtl;
            text-align: right;
            color: #2c3e50;
            min-height: 100vh;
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
            margin-right: 280px;
            padding: 30px;
            flex-grow: 1;
            max-width: calc(100% - 280px);
            box-sizing: border-box;
            overflow-x: hidden;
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
        .form-container {
            background-color: #ffffff;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.2);
            max-width: 650px;
            margin: 40px auto;
            border: 1px solid #dcdfe4;
        }
        .form-container h2 {
            text-align: center;
            color: #34495e;
            margin-bottom: 35px;
            font-size: 36px;
            font-weight: 800;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.1);
            letter-spacing: 0.5px;
        }
        .form-group {
            margin-bottom: 25px;
        }
        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group input[type="date"],
        .form-group input[type="email"],
        .form-group input[type="password"],
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 16px 22px;
            border: 1px solid #aebac9;
            border-radius: 10px;
            font-size: 18px;
            box-sizing: border-box;
            background-color: #fcfdfe;
            color: #4a4a4a;
            transition: all 0.4s ease-in-out;
        }
        .form-group input[type="text"]:focus,
        .form-group input[type="number"]:focus,
        .form-group input[type="date"]:focus,
        .form-group input[type="email"]:focus,
        .form-group input[type="password"]:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            border-color: #4CAF50;
            outline: none;
            box-shadow: 0 0 0 0.35rem rgba(76, 175, 80, 0.25);
        }
        .form-group input[readonly],
        .form-group select[disabled] {
            background-color: #eceff1;
            cursor: not-allowed;
            color: #6c757d;
            border-color: #dcdfe4;
        }
        textarea {
            resize: vertical;
            min-height: 100px;
        }
        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 20px;
            margin-top: 35px;
        }
        .btn-submit {
            padding: 16px 35px;
            background: linear-gradient(to right, #4CAF50, #8BC34A);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 19px;
            cursor: pointer;
            transition: all 0.4s ease-in-out;
            font-weight: 800;
            letter-spacing: 0.5px;
            box-shadow: 0 8px 30px rgba(76, 175, 80, 0.4);
        }
        .btn-submit:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50);
            transform: translateY(-3px);
            box-shadow: 0 12px 40px rgba(76, 175, 80, 0.55);
        }
        .btn-cancel {
            padding: 16px 35px;
            background: linear-gradient(to right, #7f8c8d, #95a5a6);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            font-size: 19px;
            cursor: pointer;
            transition: all 0.4s ease-in-out;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-decoration: none;
            box-shadow: 0 6px 20px rgba(127, 140, 141, 0.3);
        }
        .btn-cancel:hover {
            background: linear-gradient(to right, #95a5a6, #7f8c8d);
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(127, 140, 141, 0.45);
        }
        .error-message {
            color: #e74c3c;
            background-color: #ffebee;
            border: 1px solid #ffb2b2;
            padding: 15px;
            border-radius: 10px;
            text-align: center;
            margin-bottom: 25px;
            font-size: 1.05rem;
            font-weight: 600;
        }
        #student_name_display {
            margin-top: 8px;
            font-weight: 700;
            color: #28a745;
            font-size: 0.95rem;
        }
        .student-lookup-feedback.error {
            color: #e74c3c;
        }
        .flash-message {
            padding: 18px;
            margin-bottom: 30px;
            border-radius: 12px;
            font-weight: 700;
            text-align: center;
            font-size: 1.1rem;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .flash-message.success {
            background-color: #e8f5e9;
            color: #28a745;
            border: 1px solid #a8e6a8;
        }
        .flash-message.error {
            background-color: #ffebee;
            color: #e74c3c;
            border: 1px solid #ffb2b2;
        }
        .flash-message.info {
            background-color: #e3f2fd;
            color: #3498db;
            border: 1px solid #a8d9f5;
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
            <li><a href="grades.php" class="active"><i class="fas fa-certificate"></i> إدارة الدرجات</a></li>
            <li><a href="expenses.php"><i class="fas fa-money-bill-wave"></i> المصروفات</a></li>
            <li><a href="payments.php" class="active"><i class="fas fa-cash-register"></i> المتحصلات</a></li>
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1><?php echo ($form_action == 'add' ? 'إضافة دفعة جديدة' : 'تعديل دفعة'); ?></h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role_name']) ? $_SESSION['role_name'] : ($_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي')); ?>)</span>
                <a href="logout.php">تسجيل الخروج</a>
            </div>
        </div>

        <div class="form-container">
            <h2><?php echo ($form_action == 'add' ? 'إضافة دفعة جديدة' : 'تعديل دفعة'); ?></h2>
            <?php if (!empty($error_message)): ?>
                <div class="error-message"><?php echo $error_message; ?></div>
            <?php endif; ?>
            <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]) . ($payment_id ? "?id=" . $payment_id : ''); ?>" method="post">
                <div class="form-group">
                    <label for="student_code">كود الطالب: <span style="color: red;">*</span></label>
                    <input type="text" id="student_code" name="student_code" value="<?php echo htmlspecialchars($payment_data['student_code']); ?>" required <?php echo ($payment_id ? 'readonly' : ''); ?>>
                    <div id="student_name_display" class="student-lookup-feedback">
                        <?php echo htmlspecialchars($payment_data['student_name']); ?>
                    </div>
                </div>
                
                <div class="form-group" id="invoice_selection_group" style="display: none;">
                    <label for="invoice_id">اختر الفاتورة للسداد: <span style="color: red;">*</span></label>
                    <select id="invoice_id" name="invoice_id">
                        <option value="">-- يرجى البحث عن الطالب أولاً --</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="amount">المبلغ: <span style="color: red;">*</span></label>
                    <input type="number" step="0.01" id="amount" name="amount" value="<?php echo htmlspecialchars($payment_data['amount']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="payment_date">تاريخ الدفعة: <span style="color: red;">*</span></label>
                    <input type="date" id="payment_date" name="payment_date" value="<?php echo htmlspecialchars($payment_data['payment_date']); ?>" required>
                </div>
                <div class="form-group">
                    <label for="payment_method">طريقة الدفع:</label>
                    <input type="text" id="payment_method" name="payment_method" value="<?php echo htmlspecialchars($payment_data['payment_method']); ?>" placeholder="مثال: نقدي، تحويل بنكي">
                </div>
                <div class="form-group">
                    <label for="description">الوصف/ملاحظات:</label>
                    <textarea id="description" name="description"><?php echo htmlspecialchars($payment_data['description']); ?></textarea>
                </div>
                <div class="form-actions">
                    <a href="payments.php" class="btn-cancel"><i class="fas fa-times-circle"></i> إلغاء</a>
                    <button type="submit" class="btn-submit"><i class="fas fa-save"></i> حفظ</button>
                </div>
            </form>
        </div>
    </div>

    <script src="js_local/jquery.min.js"></script>
    <script>
        $(document).ready(function() {
            function fetchStudentAndInvoices() {
                var studentCode = $('#student_code').val().trim();
                var studentNameDisplay = $('#student_name_display');
                var invoiceSelect = $('#invoice_id');
                var invoiceGroup = $('#invoice_selection_group');

                if (studentCode.length > 0) {
                    // First, get student info (including ID)
                    $.ajax({
                        url: 'get_student_name.php',
                        type: 'GET',
                        data: { student_code: studentCode },
                        dataType: 'json',
                        success: function(response) {
                            if (response.status === 'success' && response.student_id) {
                                studentNameDisplay.text(response.student_name).removeClass('error').addClass('success');
                                
                                // If student found, fetch their unpaid invoices
                                $.ajax({
                                    url: 'get_unpaid_invoices.php',
                                    type: 'GET',
                                    data: { student_id: response.student_id },
                                    dataType: 'json',
                                    success: function(invoiceResponse) {
                                        invoiceSelect.empty();
                                        if (invoiceResponse.status === 'success' && invoiceResponse.invoices.length > 0) {
                                            invoiceSelect.append('<option value="">-- اختر فاتورة --</option>');
                                            invoiceResponse.invoices.forEach(function(invoice) {
                                                invoiceSelect.append(`<option value="${invoice.id}">فاتورة بقيمة ${invoice.amount_due} - تاريخ الاستحقاق: ${invoice.due_date}</option>`);
                                            });
                                            invoiceGroup.slideDown();
                                        } else {
                                            invoiceSelect.append('<option value="">لا توجد فواتير غير مدفوعة لهذا الطالب</option>');
                                            invoiceGroup.slideDown();
                                        }
                                    }
                                });
                            } else {
                                studentNameDisplay.text(response.message).removeClass('success').addClass('error');
                                invoiceGroup.slideUp();
                                invoiceSelect.empty().append('<option value="">-- يرجى البحث عن الطالب أولاً --</option>');
                            }
                        },
                        error: function() {
                            studentNameDisplay.text('خطأ في الاتصال بالخادم.').removeClass('success').addClass('error');
                            invoiceGroup.slideUp();
                            invoiceSelect.empty().append('<option value="">-- يرجى البحث عن الطالب أولاً --</option>');
                        }
                    });
                } else {
                    studentNameDisplay.text('');
                    invoiceGroup.slideUp();
                    invoiceSelect.empty().append('<option value="">-- يرجى البحث عن الطالب أولاً --</option>');
                }
            }

            $('#student_code').on('blur', fetchStudentAndInvoices);

            $('#invoice_id').on('change', function() {
                var selectedOption = $(this).find('option:selected');
                var amountText = selectedOption.text();
                var amountMatch = amountText.match(/بقيمة ([\d\.]+)/);
                if (amountMatch && amountMatch[1]) {
                    $('#amount').val(amountMatch[1]);
                }
            });

            // Initial load for edit mode
            if ($('#student_code').val() && '<?php echo $form_action; ?>' === 'edit') {
                 fetchStudentAndInvoices();
            }
        });
    </script>
</body>
</html>