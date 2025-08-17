<?php
// print_student_list.php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);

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

// --- تحديد المعلم المستهدف لعمليات الفلترة من جدول `teachers` ---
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
// ---------------------------------------------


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

$sql = "SELECT s.*, c.class_name
        FROM students s
        LEFT JOIN classes c ON s.class_id = c.id";

$where_clauses = [];
$params = [];
$param_types = "";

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
    <title>كشف طلاب: <?php echo htmlspecialchars($selected_class_name); ?></title>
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
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .header-print {
            background: linear-gradient(135deg, #2c3b41, #4CAF50);
            color: #ffffff;
            padding: 25px 30px;
            text-align: center;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.2);
            margin-bottom: 25px;
            border-bottom: 5px solid #fbc02d;
            position: relative;
            overflow: hidden;
        }
        .header-print::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 100 100"><circle cx="50" cy="50" r="40" fill="%23FFFFFF" opacity="0.1"/></svg>') repeat;
            opacity: 0.1;
            transform: rotate(45deg);
            z-index: 0;
        }
        .header-print h1 {
            margin: 0;
            font-size: 3.2rem;
            font-weight: 900;
            letter-spacing: 1px;
            text-shadow: 2px 2px 5px rgba(0, 0, 0, 0.3);
            position: relative;
            z-index: 1;
        }
        .header-print p {
            font-size: 1.5rem;
            margin-top: 10px;
            font-weight: 600;
            opacity: 0.9;
            position: relative;
            z-index: 1;
        }

        .container {
            flex-grow: 1;
            width: 95%;
            max-width: 1300px;
            margin: 20px auto;
            background-color: #fff;
            padding: 30px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, 0.1);
            border-radius: 12px;
            transition: all 0.3s ease;
        }
        .container:hover {
            box-shadow: 0 8px 35px rgba(0, 0, 0, 0.15);
        }

        .filter-section {
            background-color: #fcfdfe;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 30px;
            border: 1px solid #e0e6ed;
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            align-items: flex-end;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }
        .filter-group {
            flex: 1;
            min-width: 200px;
        }
        .filter-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #2c3e50;
            font-size: 1.05rem;
        }
        .filter-group select,
        .filter-group button {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #aebac9;
            border-radius: 8px;
            font-size: 1rem;
            background-color: #fefefe;
            color: #4a4a4a;
            box-sizing: border-box;
            transition: all 0.3s ease;
        }
        .filter-group select:focus,
        .filter-group input:focus {
            border-color: #3498db;
            box-shadow: 0 0 0 0.25rem rgba(52, 152, 219, 0.25);
            outline: none;
        }
        .filter-group button {
            background: linear-gradient(to right, #3498db, #2980b9);
            color: white;
            border: none;
            cursor: pointer;
            font-weight: 700;
            box-shadow: 0 4px 15px rgba(52, 152, 219, 0.3);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .filter-group button:hover {
            background: linear-gradient(to right, #2980b9, #3498db);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(52, 152, 219, 0.4);
        }

        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-top: 20px;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }
        table th, table td {
            border: 1px solid #e0e6ed;
            padding: 15px;
            text-align: right;
            font-size: 0.95rem;
            color: #4a4a4a;
            white-space: nowrap; /* يمنع التفاف النص */
            overflow: hidden; /* يخفي المحتوى الزائد */
            text-overflow: ellipsis; /* يظهر ثلاث نقاط للمحتوى المخفي */
        }
        table th {
            background-color: #eef2f6;
            color: #2c3e50;
            font-weight: 700;
        }
        table tr:nth-child(even) {
            background-color: #fbfdff;
        }
        table tr:hover {
            background-color: #eaf6ff;
        }
        .no-data {
            text-align: center;
            padding: 40px;
            font-size: 1.2rem;
            color: #a0a0a0;
            background-color: #ffffff;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }
        .print-button-container {
            text-align: center;
            margin-top: 30px;
            padding-bottom: 20px;
        }
        .print-button {
            padding: 15px 35px;
            background: linear-gradient(to right, #4CAF50, #8BC34A);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 1.2rem;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4);
            display: inline-flex;
            align-items: center;
            gap: 12px;
            font-weight: 700;
        }
        .print-button:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(76, 175, 80, 0.5);
        }

        /* أنماط خاصة بالطباعة */
        @media print {
            body {
                margin: 0;
                background-color: #fff;
            }
            .header-print {
                padding: 15px 20px;
                margin-bottom: 15px;
                box-shadow: none;
                border-bottom: 2px solid #fbc02d;
            }
            .header-print h1 {
                font-size: 2rem;
                text-shadow: none;
            }
            .header-print p {
                font-size: 1rem;
            }
            .container {
                box-shadow: none;
                border-radius: 0;
                padding: 0;
                margin: 10px auto;
            }
            .filter-section, .print-button-container {
                display: none;
            }
            table {
                font-size: 9pt;
                box-shadow: none;
                border-radius: 0;
            }
            table th, table td {
                padding: 8px 10px;
                border: 1px solid #ccc;
            }
            table th {
                background-color: #e8e8e8 !important;
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
            }
            table tr:nth-child(even) {
                background-color: #f2f2f2 !important;
                -webkit-print-color-adjust: exact;
                color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    <div class="header-print">
        <h1><i class="fas fa-file-invoice"></i> كشف بيانات الطلاب التفصيلي</h1>
        <p class="hide-on-print">التقرير الشامل لطلاب: <span style="font-weight: bold; color: #fbc02d;"><?php echo htmlspecialchars($selected_class_name); ?></span></p>
    </div>

    <div class="container">
        <div class="filter-section">
            <form method="GET" action="">
                <div class="filter-group">
                    <label for="class_filter">تحديد الفصل الدراسي:</label>
                    <select id="class_filter" name="class_filter">
                        <option value="all" <?php echo ($selected_class_id === 'all' || $selected_class_id === '') ? 'selected' : ''; ?>>جميع الفصول</option>
                        <?php foreach ($classes_for_filter as $class): ?>
                            <option value="<?php echo htmlspecialchars($class['id']); ?>"
                                <?php echo ($selected_class_id == $class['id']) ? 'selected' : ''; ?>>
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
                    <th>العنوان</th>
                    <th>الفصل</th>
                    <th>مصاريف الكلية</th>
                    <th>المبلغ المدفوع</th>
                    <th>حالة الدفع</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $student): ?>
                <tr>
                    <td><?php echo htmlspecialchars($student['student_code']); ?></td>
                    <td><?php echo htmlspecialchars($student['name']); ?></td>
                    <td><?php echo htmlspecialchars($student['phone']); ?></td>
                    <td><?php echo htmlspecialchars($student['parent_phone_number']); ?></td>
                    <td><?php echo htmlspecialchars($student['address']); ?></td>
                    <td><?php echo htmlspecialchars($student['class_name'] ? $student['class_name'] : 'غير محدد'); ?></td>
                    <td><?php echo number_format($student['total_fees'], 2); ?></td>
                    <td><?php echo number_format($student['paid_fees'], 2); ?></td>
                    <td>
                        <?php
                        if ($student['is_fees_paid']) {
                            echo '<span style="color:#28a745; font-weight:bold;">تم الدفع</span>';
                        } else {
                            echo '<span style="color:#e67e22; font-weight:bold;">مطلوب دفع</span>';
                        }
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
            <p class="no-data">لا توجد بيانات طلاب لعرضها في الفصل المحدد.</p>
        <?php endif; ?>

        <div class="print-button-container">
            <button onclick="window.print()" class="print-button">
                <i class="fas fa-print"></i> طباعة الكشف الحالي
            </button>
        </div>
    </div>
</body>
</html>