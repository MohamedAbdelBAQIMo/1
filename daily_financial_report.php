<?php

//daily_financial_report.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

$user_features = getUserSubscriptionFeatures($conn);

// التحقق من ميزة التقارير المالية الأساسية (basic_financial_reports)
// هذه الميزة متاحة في باقة Starter (أو Professional بالطبع)
if (!isset($user_features['basic_financial_reports']) || $user_features['basic_financial_reports'] !== true) {
    // توجيه المستخدم إذا لم يكن لديه الميزة
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى التقارير المالية الأساسية. هذه الميزة متاحة في باقة Starter.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php"); // أو صفحة أخرى لإظهار رسالة الخطأ
    exit();
}

redirectIfNotLoggedIn();

$report_date = isset($_POST['report_date']) ? sanitizeInput($_POST['report_date']) : date('Y-m-d');

$total_payments = 0;
$total_expenses = 0;
$net_profit = 0;

$payments_details = [];
$expenses_details = [];

$message = '';
$message_type = '';

$is_admin = isAdmin(); // تم تصحيح هذا السطر
$current_user_id = $_SESSION['user_id'];
$filter_by_recorded_by_user_id = null;

// Determine if filtering by recorded_by_user_id is needed
if (!$is_admin) { // تم تصحيح هذا السطر
    $filter_by_recorded_by_user_id = $current_user_id;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Fetch Payments for the selected date
    $sql_payments = "
        SELECT p.student_id, p.amount, p.payment_date, p.description AS payment_description, s.name AS student_name, s.student_code
        FROM payments p
        JOIN students s ON p.student_id = s.id
        WHERE p.payment_date = ?
    ";
    $params_payments = [$report_date];
    $types_payments = "s";

    if ($filter_by_recorded_by_user_id !== null) {
        $sql_payments .= " AND p.recorded_by_user_id = ?";
        $params_payments[] = $filter_by_recorded_by_user_id;
        $types_payments .= "i";
    }

    $stmt_payments = $conn->prepare($sql_payments);
    if ($stmt_payments) {
        $stmt_payments->bind_param($types_payments, ...$params_payments);
        $stmt_payments->execute();
        $result_payments = $stmt_payments->get_result();

        while ($row = $result_payments->fetch_assoc()) {
            $payments_details[] = [
                'type' => 'متحصل',
                'amount' => $row['amount'],
                'description' => 'رسوم الطالب: ' . htmlspecialchars($row['student_name']) . ' (كود: ' . htmlspecialchars($row['student_code']) . ')',
                'notes' => htmlspecialchars($row['payment_description']),
                'time' => ''
            ];
            $total_payments += $row['amount'];
        }
        $stmt_payments->close();
    } else {
        error_log("Error preparing payments query: " . $conn->error);
    }

    // Fetch Expenses for the selected date
    $sql_expenses = "SELECT amount, description, expense_date FROM expenses WHERE expense_date = ?";
    $params_expenses = [$report_date];
    $types_expenses = "s";

    if ($filter_by_recorded_by_user_id !== null) {
        $sql_expenses .= " AND recorded_by_user_id = ?";
        $params_expenses[] = $filter_by_recorded_by_user_id;
        $types_expenses .= "i";
    }

    $stmt_expenses = $conn->prepare($sql_expenses);
    if ($stmt_expenses) {
        $stmt_expenses->bind_param($types_expenses, ...$params_expenses);
        $stmt_expenses->execute();
        $result_expenses = $stmt_expenses->get_result();

        while ($row = $result_expenses->fetch_assoc()) {
            $expenses_details[] = [
                'type' => 'مصروف',
                'amount' => $row['amount'],
                'description' => htmlspecialchars($row['description']),
                'notes' => '',
                'time' => ''
            ];
            $total_expenses += $row['amount'];
        }
        $stmt_expenses->close();
    } else {
        error_log("Error preparing expenses query: " . $conn->error);
    }

    $net_profit = $total_payments - $total_expenses;

    if (empty($payments_details) && empty($expenses_details)) {
        $message = "لا توجد حركات مالية مسجلة في هذا التاريخ (" . htmlspecialchars($report_date) . ").";
        $message_type = "info";
    }

} else {
    // Initial load, no specific date submitted yet
    $message = "الرجاء اختيار تاريخ لعرض التقرير المالي اليومي.";
    $message_type = "info";
}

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
    <title>التقرير المالي اليومي - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <style>
        /* Base styles */
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #f0f2f5;
            margin: 0;
            display: flex;
            direction: rtl;
            text-align: right;
            color: #333;
            min-height: 100vh;
            line-height: 1.6;
        }

        .sidebar {
            width: 280px;
            background-color: #2c3e50;
            color: #ecf0f1;
            padding: 25px;
            box-shadow: 6px 0 18px rgba(0, 0, 0, 0.25);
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
            margin-bottom: 40px;
            color: #27ae60;
            font-size: 28px;
            font-weight: 800;
            border-bottom: 2px solid #4a627a;
            padding-bottom: 18px;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.3);
        }

        .sidebar ul {
            list-style: none;
            padding: 0;
        }

        .sidebar ul li {
            margin-bottom: 10px;
        }

        .sidebar ul li a {
            display: block;
            color: #ecf0f1;
            text-decoration: none;
            padding: 15px 22px;
            border-radius: 12px;
            transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease;
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .sidebar ul li a i {
            color: #f39c12;
            font-size: 1.3em;
        }

        .sidebar ul li a:hover, .sidebar ul li a.active {
            background-color: #27ae60;
            color: #ffffff;
            transform: translateX(-8px);
            box-shadow: 0 4px 15px rgba(39, 174, 96, 0.4);
        }

        .sidebar ul li a.active i {
            color: #ffffff;
        }

        .main-content {
            margin-right: 300px;
            padding: 40px;
            flex-grow: 1;
            max-width: calc(100% - 300px); 
            box-sizing: border-box;
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
        }

        .header {
            background-color: #ffffff;
            padding: 25px 35px;
            border-radius: 20px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.1);
            margin-bottom: 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid #e0e6ed;
        }

        .header h1 {
            margin: 0;
            color: #2c3e50;
            font-size: 36px;
            font-weight: 800;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
        }

        .user-info {
            font-size: 1.1rem;
            color: #666;
            font-weight: 600;
        }

        .user-info span {
            font-weight: 800;
            color: #27ae60;
        }

        .user-info a {
            margin-right: 25px;
            color: #e74c3c;
            text-decoration: none;
            font-weight: 700;
            transition: color 0.3s ease, transform 0.2s ease;
        }

        .user-info a:hover {
            color: #c0392b;
            transform: translateY(-2px);
        }

        .form-container, .report-container {
            background-color: #ffffff;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
            margin-bottom: 40px;
            border: 2px solid #e0e6ed;
            transition: all 0.3s ease;
        }

        .form-container:hover, .report-container:hover {
            box-shadow: 0 15px 55px rgba(0, 0, 0, 0.22);
        }

        .form-group {
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 0;
            font-weight: 800;
            color: #2c3e50;
            font-size: 1.15rem;
            flex-basis: 150px;
            text-align: left;
        }
        .form-group label::after {
            display: none;
        }

        .form-group input[type="date"] {
            width: 100%;
            padding: 15px 20px;
            border: 1px solid #aebac9;
            border-radius: 12px;
            font-size: 1.05rem;
            background-color: #fcfdfe;
            color: #4a4a4a;
            box-sizing: border-box;
            transition: all 0.3s ease;
            box-shadow: inset 0 1px 3px rgba(0, 0, 0, 0.08);
            flex-grow: 1;
        }

        .form-group input[type="date"]:focus {
            border-color: #3498db;
            box-shadow: 0 0 0 0.25rem rgba(52, 152, 219, 0.25), inset 0 1px 3px rgba(0, 0, 0, 0.1);
            outline: none;
        }

        .btn-submit {
            background: linear-gradient(to right, #27ae60, #218838);
            color: white;
            border: none;
            padding: 16px 35px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 1.2rem;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 8px 25px rgba(39, 174, 96, 0.4);
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }

        .btn-submit:hover {
            background: linear-gradient(to right, #218838, #27ae60);
            transform: translateY(-4px);
            box-shadow: 0 12px 35px rgba(39, 174, 96, 0.55);
        }

        .flash-message {
            padding: 22px;
            margin-bottom: 35px;
            border-radius: 15px;
            font-weight: 700;
            text-align: center;
            font-size: 1.2rem;
            box-shadow: 0 6px 20px rgba(0,0,0,0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            border-left: 8px solid;
        }

        .flash-message i {
            font-size: 1.5em;
        }

        .flash-message.success {
            background-color: #e8f5e9;
            color: #28a745;
            border-color: #28a745;
        }

        .flash-message.error {
            background-color: #ffebee;
            color: #e74c3c;
            border-color: #e74c3c;
        }

        .flash-message.info {
            background-color: #e3f2fd;
            color: #3498db;
            border-color: #3498db;
        }

        .report-summary {
            display: flex;
            justify-content: space-around;
            margin-bottom: 30px;
            padding: 20px;
            background-color: #f7f9fc;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid #e0e6ed;
            font-size: 1.1rem;
        }

        .summary-item {
            text-align: center;
            padding: 15px;
            border-radius: 10px;
            flex: 1;
            margin: 0 10px;
            color: #2c3e50;
            font-weight: 600;
        }

        .summary-item strong {
            display: block;
            font-size: 2em;
            margin-top: 10px;
            font-weight: 800;
        }

        .summary-item.income strong {
            color: #28a745; /* Green for income */
        }
        .summary-item.expenses strong {
            color: #dc3545; /* Red for expenses */
        }
        .summary-item.profit strong {
            color: #007bff; /* Blue for profit */
        }
        .summary-item.profit.positive strong {
            color: #28a745; /* Green for positive profit */
        }
        .summary-item.profit.negative strong {
            color: #dc3545; /* Red for negative profit */
        }


        .report-details h3 {
            font-size: 1.5rem;
            color: #2c3e50;
            margin-top: 30px;
            margin-bottom: 20px;
            border-bottom: 1px dashed #ccc;
            padding-bottom: 10px;
        }

        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }

        .report-table th, .report-table td {
            border: 1px solid #e0e6ed;
            padding: 12px 15px;
            text-align: right;
            font-size: 0.95rem;
        }

        .report-table th {
            background-color: #f2f6f9;
            font-weight: bold;
            color: #555;
            text-transform: uppercase;
        }

        .report-table tr:nth-child(even) {
            background-color: #f9fcff;
        }

        .report-table tr:hover {
            background-color: #eef7f9;
        }

        .table-income-row {
            background-color: #e8f5e9 !important;
        }

        .table-expense-row {
            background-color: #ffebee !important;
        }

        /* --- Print Styles --- */
        @media print {
            body {
                background-color: #fff;
                margin: 0;
                padding: 0;
                display: block;
                direction: rtl;
                text-align: right;
                color: #000;
            }

            .sidebar, .header, .form-container, .flash-message, .btn-print, .user-info, footer {
                display: none !important;
            }

            .main-content {
                margin: 0;
                padding: 20mm;
                max-width: 100%;
                box-shadow: none;
                border: none;
                display: block;
            }

            .report-container {
                padding: 0;
                box-shadow: none;
                border: none;
                margin-bottom: 0;
            }

            .report-summary {
                flex-direction: column;
                align-items: stretch;
                padding: 10px;
                background-color: #fff;
                border: 1px solid #ccc;
                box-shadow: none;
            }

            .summary-item {
                border-bottom: 1px dashed #eee;
                margin: 0;
                padding: 10px 0;
            }
            .summary-item:last-child {
                border-bottom: none;
            }

            .report-details h3 {
                border-bottom: 2px solid #ccc;
                margin-top: 20px;
                margin-bottom: 15px;
                padding-bottom: 8px;
            }

            .report-table {
                page-break-inside: avoid;
            }

            .report-table th, .report-table td {
                border: 1px solid #ddd;
                padding: 8px 10px;
                font-size: 0.85rem;
            }

            .report-table th {
                background-color: #f2f2f2 !important;
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
            }

            .report-table tr:nth-child(even) {
                background-color: #f8f8f8 !important;
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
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
            <li><a href="reports.php"><i class="fas fa-chart-line"></i> التقارير</a></li>
            <li><a href="leaderboard.php"><i class="fas fa-trophy"></i> جدول الترتيب</a></li>
            <li><a href="notifications.php"><i class="fas fa-bell"></i> الإشعارات</a></li>
            <li><a href="ai_assistant.php"><i class="fas fa-magic"></i> المساعد الذكي</a></li>
            <li><a href="print_student_cards.php"><i class="fas fa-id-card"></i> طباعة أكواد الطلاب</a></li>
            <li><a href="add_warning.php"><i class="fas fa-exclamation-triangle"></i> إضافة ملاحظة/إنذار</a></li>
            <li><a href="add_communication.php"><i class="fas fa-comments"></i> سجل تواصل ولي الأمر</a></li>
            <li><a href="manage_recitations.php"><i class="fas fa-book-reader"></i> إدارة التسميعات</a></li>
            <li><a href="add_edit_recitation.php"><i class="fas fa-plus-square"></i> إضافة تسميعة جديدة</a></li>
            <li><a href="correct_recitation.php"><i class="fas fa-check-double"></i> تصحيح التسميعات</a></li>
            <li><a href="daily_financial_report.php" class="active"><i class="fas fa-file-invoice-dollar"></i> تقرير مالي يومي</a></li>
            
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout_processing.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>التقرير المالي اليومي</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars($is_admin ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a>
            </div>
        </div>

        <?php if (!empty($message)): ?>
            <div class="flash-message <?php echo htmlspecialchars($message_type); ?>">
                <?php
                if ($message_type == 'success') echo '<i class="fas fa-check-circle"></i>';
                else if ($message_type == 'error') echo '<i class="fas fa-times-circle"></i>';
                else echo '<i class="fas fa-info-circle"></i>';
                ?>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="form-container">
            <h3 style="text-align: center; margin-bottom: 20px; color: #2c3e50;">اختر تاريخ التقرير</h3>
            <form action="" method="POST" class="initial-form">
                <div class="form-group">
                    <label for="report_date">التاريخ:</label>
                    <input type="date" id="report_date" name="report_date" value="<?php echo htmlspecialchars($report_date); ?>" required>
                </div>
                <button type="submit" class="btn-submit w-full"><i class="fas fa-file-alt"></i> عرض التقرير</button>
            </form>
        </div>

        <?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && (count($payments_details) > 0 || count($expenses_details) > 0)): ?>
            <div class="report-container">
                <h2 style="text-align: center; margin-bottom: 30px; color: #2c3e50;">التقرير المالي ليوم <?php echo htmlspecialchars($report_date); ?></h2>
                
                <div class="report-summary">
                    <div class="summary-item income">
                        إجمالي المتحصلات <i class="fas fa-plus-circle"></i>
                        <strong><?php echo number_format(htmlspecialchars($total_payments), 2); ?> ج.م</strong>
                    </div>
                    <div class="summary-item expenses">
                        إجمالي المصروفات <i class="fas fa-minus-circle"></i>
                        <strong><?php echo number_format(htmlspecialchars($total_expenses), 2); ?> ج.م</strong>
                    </div>
                    <div class="summary-item profit <?php echo $net_profit >= 0 ? 'positive' : 'negative'; ?>">
                        صافي الربح <i class="fas fa-chart-line"></i>
                        <strong><?php echo number_format(htmlspecialchars($net_profit), 2); ?> ج.م</strong>
                    </div>
                </div>

                <div class="report-details">
                    <h3>تفاصيل المتحصلات <i class="fas fa-cash-register"></i></h3>
                    <?php if (!empty($payments_details)): ?>
                        <table class="report-table">
                            <thead>
                                <tr>
                                    <th>النوع</th>
                                    <th>المبلغ (ج.م)</th>
                                    <th>الوصف</th>
                                    <th>ملاحظات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payments_details as $payment): ?>
                                    <tr class="table-income-row">
                                        <td><?php echo htmlspecialchars($payment['type']); ?></td>
                                        <td><?php echo number_format(htmlspecialchars($payment['amount']), 2); ?></td>
                                        <td><?php echo htmlspecialchars($payment['description']); ?></td>
                                        <td><?php echo empty($payment['notes']) ? 'لا يوجد' : htmlspecialchars($payment['notes']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>لا توجد متحصلات مسجلة في هذا التاريخ.</p>
                    <?php endif; ?>

                    <h3>تفاصيل المصروفات <i class="fas fa-money-bill-wave"></i></h3>
                    <?php if (!empty($expenses_details)): ?>
                        <table class="report-table">
                            <thead>
                                <tr>
                                    <th>النوع</th>
                                    <th>المبلغ (ج.م)</th>
                                    <th>الوصف</th>
                                    <th>ملاحظات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($expenses_details as $expense): ?>
                                    <tr class="table-expense-row">
                                        <td><?php echo htmlspecialchars($expense['type']); ?></td>
                                        <td><?php echo number_format(htmlspecialchars($expense['amount']), 2); ?></td>
                                        <td><?php echo htmlspecialchars($expense['description']); ?></td>
                                        <td><?php echo empty($expense['notes']) ? 'لا يوجد' : htmlspecialchars($expense['notes']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>لا توجد مصروفات مسجلة في هذا التاريخ.</p>
                    <?php endif; ?>
                </div>

                <button onclick="window.print()" class="btn-submit w-full mt-8 btn-print">
                    <i class="fas fa-print"></i> طباعة التقرير
                </button>
            </div>
        <?php endif; ?>

        <?php include 'footer.php'; ?>
    </div>
</body>
</html>