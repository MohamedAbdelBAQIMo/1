<?php
// print_unpaid_students.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);

// You can create a new feature key if you want to restrict this specific report
if (!isset($user_features['student_management']) || $user_features['student_management'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى طباعة قوائم الطلاب. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$user_id = $_SESSION['user_id'];

// --- تحديد المعلم المستهدف لعمليات الفلترة ---
$target_teacher_profile_id = null;
if (!$is_admin) {
    $effective_user_id = $is_teacher ? $user_id : (isSecretary() ? getReportsToUserId($conn, $user_id) : null);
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

$classes_for_filter = [];
$sql_classes = "SELECT id, class_name FROM classes";
$params_classes = [];
$param_types_classes = "";
if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_classes .= " WHERE teacher_id = ?";
    $params_classes[] = $target_teacher_profile_id;
    $param_types_classes .= "i";
}
$sql_classes .= " ORDER BY class_name ASC";
$stmt_classes = $conn->prepare($sql_classes);
if ($stmt_classes) {
    if (!empty($params_classes)) {
        $stmt_classes->bind_param($param_types_classes, ...$params_classes);
    }
    $stmt_classes->execute();
    $result_classes = $stmt_classes->get_result();
    while ($row = $result_classes->fetch_assoc()) {
        $classes_for_filter[] = $row;
    }
    $stmt_classes->close();
} else {
    error_log("Failed to prepare statement for classes: " . $conn->error);
}

$selected_class_id = isset($_GET['class_filter']) ? sanitizeInput($_GET['class_filter']) : 'all';
$selected_class_name = 'جميع الطلاب';

// ** الاستعلام المحدث والأكثر أمانًا باستخدام استعلامات فرعية **
$sql = "SELECT 
        s.id, s.name, s.student_code, s.phone, s.parent_phone_number,
        c.class_name,
        (SELECT COALESCE(SUM(amount_due), 0) FROM invoices WHERE student_id = s.id AND (status = 'pending' OR status = 'overdue')) AS total_fees_due,
        (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE student_id = s.id) AS total_paid_amount
        FROM students s 
        LEFT JOIN classes c ON s.class_id = c.id";

$where_clauses = [];
$params = [];
$param_types = "";

// Filter for unpaid students based on the new invoices system
$where_clauses[] = "(SELECT COUNT(id) FROM invoices WHERE student_id = s.id AND (status = 'pending' OR status = 'overdue')) > 0";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $where_clauses[] = "s.teacher_id = ?";
    $params[] = $target_teacher_profile_id;
    $param_types .= "i";
}

if ($selected_class_id !== '' && $selected_class_id !== 'all') {
    $is_class_authorized = false;
    foreach ($classes_for_filter as $class_item) {
        if ($class_item['id'] == $selected_class_id) {
            $is_class_authorized = true;
            $selected_class_name = $class_item['class_name'];
            break;
        }
    }
    if (!$is_class_authorized) {
        $selected_class_id = 'all';
        $selected_class_name = 'جميع الطلاب';
    } else {
        $where_clauses[] = "s.class_id = ?";
        $params[] = $selected_class_id;
        $param_types .= "i";
    }
}

if (!empty($where_clauses)) {
    $sql .= " WHERE " . implode(" AND ", $where_clauses);
}

$sql .= " ORDER BY s.student_code ASC";

$students = [];
$stmt = $conn->prepare($sql);
if ($stmt) {
    if (!empty($params)) {
        $bind_params = [$param_types];
        foreach ($params as &$param) {
            $bind_params[] = &$param;
        }
        call_user_func_array([$stmt, 'bind_param'], $bind_params);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            // Calculate the remaining balance
            $row['remaining_balance'] = $row['total_fees_due'] - $row['total_paid_amount'];
            $students[] = $row;
        }
    }
    $stmt->close();
} else {
    error_log("Failed to prepare final query: " . $conn->error);
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>كشف الطلاب غير المسددين للمصروفات</title>
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            margin: 0;
            direction: rtl;
            text-align: right;
            color: #333;
            line-height: 1.6;
            background-color: #f0f2f5;
        }
        .header-print {
            background: linear-gradient(135deg, #c0392b, #e74c3c);
            color: #ffffff;
            padding: 25px 30px;
            text-align: center;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.2);
            margin-bottom: 25px;
            border-bottom: 5px solid #f1c40f;
        }
        .header-print h1 {
            margin: 0;
            font-size: 2.8rem;
            font-weight: 900;
        }
        .header-print p {
            font-size: 1.3rem;
            margin-top: 10px;
            font-weight: 600;
        }
        .container {
            width: 95%;
            max-width: 1300px;
            margin: 20px auto;
            background-color: #fff;
            padding: 30px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, 0.1);
            border-radius: 12px;
        }
        .filter-section {
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
            border: 1px solid #e0e6ed;
            display: flex;
            gap: 20px;
            align-items: flex-end;
        }
        .filter-group { flex: 1; }
        .filter-group label { display: block; margin-bottom: 8px; font-weight: 600; }
        .filter-group select, .filter-group button { width: 100%; padding: 12px 15px; border: 1px solid #aebac9; border-radius: 8px; font-size: 1rem; }
        .filter-group button { background: #e74c3c; color: white; border: none; cursor: pointer; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        table th, table td { border: 1px solid #e0e6ed; padding: 12px; }
        table th { background-color: #eef2f6; }
        .no-data { text-align: center; padding: 40px; font-size: 1.2rem; color: #a0a0a0; }
        .print-button-container { text-align: center; margin-top: 30px; }
        .print-button { padding: 15px 35px; background: #e74c3c; color: white; border: none; border-radius: 10px; font-size: 1.2rem; cursor: pointer; }
        @media print {
            .filter-section, .print-button-container { display: none; }
            body { background-color: #fff; }
            .container { box-shadow: none; border: none; padding: 0; margin: 10px auto; }
        }
    </style>
</head>
<body>
    <div class="header-print">
        <h1><i class="fas fa-file-invoice-dollar"></i> كشف الطلاب غير المسددين للمصروفات</h1>
        <p>التقرير الشامل للطلاب الذين عليهم مستحقات مالية</p>
    </div>
    <div class="container">
        <div class="filter-section">
            <form method="GET" action="" class="w-full flex gap-4">
                <div class="filter-group">
                    <label for="class_filter">تحديد الفصل الدراسي:</label>
                    <select id="class_filter" name="class_filter">
                        <option value="all">جميع الفصول</option>
                        <?php foreach ($classes_for_filter as $class): ?>
                            <option value="<?php echo htmlspecialchars($class['id']); ?>" <?php echo ($selected_class_id == $class['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <button type="submit"><i class="fas fa-filter"></i> تطبيق الفلتر</button>
                </div>
            </form>
        </div>
        <?php if (!empty($students)): ?>
        <table>
            <thead>
                <tr>
                    <th>الكود</th>
                    <th>الاسم</th>
                    <th>الهاتف</th>
                    <th>هاتف ولي الأمر</th>
                    <th>الفصل</th>
                    <th>المصاريف المستحقة</th>
                    <th>المبلغ المدفوع</th>
                    <th>المبلغ المتبقي</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $student): ?>
                <tr>
                    <td><?php echo htmlspecialchars($student['student_code']); ?></td>
                    <td><?php echo htmlspecialchars($student['name']); ?></td>
                    <td><?php echo htmlspecialchars($student['phone']); ?></td>
                    <td><?php echo htmlspecialchars($student['parent_phone_number']); ?></td>
                    <td><?php echo htmlspecialchars($student['class_name'] ? $student['class_name'] : 'غير محدد'); ?></td>
                    
                    <td><?php echo number_format($student['total_fees_due'], 2); ?></td>
                    <td><?php echo number_format($student['total_paid_amount'], 2); ?></td>
                    <td><?php echo number_format($student['remaining_balance'], 2); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
            <p class="no-data">لا يوجد طلاب غير مسددين للمصروفات بناءً على الفلتر الحالي.</p>
        <?php endif; ?>
        <div class="print-button-container">
            <button onclick="window.print()" class="print-button">
                <i class="fas fa-print"></i> طباعة الكشف الحالي
            </button>
        </div>
    </div>
</body>
</html>