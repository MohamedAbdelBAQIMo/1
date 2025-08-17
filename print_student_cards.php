<?php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

// تضمين جميع ملفات مكتبة الباركود بالترتيب الصحيح
// الملفات الأساسية
require_once __DIR__ . '/BarcodeGenerator/Barcode.php';
require_once __DIR__ . '/BarcodeGenerator/BarcodeBar.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeInterface.php';
require_once __DIR__ . '/BarcodeGenerator/Renderers/RendererInterface.php';

// ملفات معالجة الأخطاء
require_once __DIR__ . '/BarcodeGenerator/Exceptions/BarcodeException.php';
require_once __DIR__ . '/BarcodeGenerator/Exceptions/InvalidCharacterException.php';
require_once __DIR__ . '/BarcodeGenerator/Exceptions/InvalidCheckDigitException.php';
require_once __DIR__ . '/BarcodeGenerator/Exceptions/InvalidFormatException.php';
require_once __DIR__ . '/BarcodeGenerator/Exceptions/InvalidLengthException.php';
require_once __DIR__ . '/BarcodeGenerator/Exceptions/InvalidOptionException.php';
require_once __DIR__ . '/BarcodeGenerator/Exceptions/UnknownColorException.php';
require_once __DIR__ . '/BarcodeGenerator/Exceptions/UnknownTypeException.php';

// ملفات المساعدات
require_once __DIR__ . '/BarcodeGenerator/Helpers/BinarySequenceConverter.php';
require_once __DIR__ . '/BarcodeGenerator/Helpers/ColorHelper.php';
require_once __DIR__ . '/BarcodeGenerator/Helpers/StringHelpers.php';

// ملفات المخرجات (Renderers)
require_once __DIR__ . '/BarcodeGenerator/Renderers/PngRenderer.php';
require_once __DIR__ . '/BarcodeGenerator/Renderers/JpgRenderer.php';
require_once __DIR__ . '/BarcodeGenerator/Renderers/HtmlRenderer.php';
require_once __DIR__ . '/BarcodeGenerator/Renderers/DynamicHtmlRenderer.php';
require_once __DIR__ . '/BarcodeGenerator/Renderers/SvgRenderer.php';

// ملفات الأنواع (Types)
require_once __DIR__ . '/BarcodeGenerator/Types/TypeCodabar.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeCode11.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeCode39.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeCode32.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeCode39Checksum.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeCode39Extended.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeCode39ExtendedChecksum.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeCode93.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeEanUpcBase.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeEan8.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeEan13.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeUpcA.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeUpcE.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeUpcExtension2.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeUpcExtension5.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeInterleaved25Checksum.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeInterleaved25.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeITF14.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeCode128.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeCode128A.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeCode128B.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeCode128C.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeMsiChecksum.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeMsi.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypePostnet.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypePlanet.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeRms4cc.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeKix.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeIntelligentMailBarcode.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypePharmacode.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypePharmacodeTwoCode.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeStandard2of5.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeStandard2of5Checksum.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeTelepen.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeTelepenNumeric.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeUpcA.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeUpcE.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeUpcExtension2.php';
require_once __DIR__ . '/BarcodeGenerator/Types/TypeUpcExtension5.php';

// ملفات العرض (Renderers)
require_once __DIR__ . '/BarcodeGenerator/Renderers/PngRenderer.php';
require_once __DIR__ . '/BarcodeGenerator/Renderers/JpgRenderer.php';
require_once __DIR__ . '/BarcodeGenerator/Renderers/HtmlRenderer.php';
require_once __DIR__ . '/BarcodeGenerator/Renderers/DynamicHtmlRenderer.php';
require_once __DIR__ . '/BarcodeGenerator/Renderers/SvgRenderer.php';

// ملفات المولد الرئيسية
require_once __DIR__ . '/BarcodeGenerator/BarcodeGenerator.php';
require_once __DIR__ . '/BarcodeGenerator/BarcodeGeneratorPNG.php';
require_once __DIR__ . '/BarcodeGenerator/BarcodeGeneratorHTML.php';
require_once __DIR__ . '/BarcodeGenerator/BarcodeGeneratorDynamicHTML.php';
require_once __DIR__ . '/BarcodeGenerator/BarcodeGeneratorSVG.php';
require_once __DIR__ . '/BarcodeGenerator/BarcodeGeneratorJPG.php';


use Picqer\Barcode\BarcodeGeneratorPNG;

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);

if (!isset($user_features['student_management']) || $user_features['student_management'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية الوصول إلى طباعة أكواد الطلاب. هذه الميزة متاحة في باقة Professional.";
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

$selected_class_id = isset($_GET['class_id']) && $_GET['class_id'] !== '' ? (int)$_GET['class_id'] : null;
$selected_class_name = 'جميع الطلاب';

// جلب قائمة الفصول للمستخدم الحالي لملء القائمة المنسدلة
$classes = [];
try {
    $sql_classes = "SELECT id, class_name FROM classes";
    $params_classes = [];
    $param_types_classes = "";
    if (!$is_admin && $target_teacher_profile_id !== null) {
        $sql_classes .= " WHERE teacher_id = ?";
        $params_classes[] = $target_teacher_profile_id;
        $param_types_classes .= "i";
    } elseif (!$is_admin && $target_teacher_profile_id === null) {
        $sql_classes .= " WHERE 1 = 0";
    }
    $sql_classes .= " ORDER BY class_name ASC";
    $stmt_classes = $conn->prepare($sql_classes);
    if ($stmt_classes) {
        if (!empty($params_classes)) {
            $stmt_classes->bind_param($param_types_classes, ...$params_classes);
        }
        $stmt_classes->execute();
        $result = $stmt_classes->get_result();
        while ($row = $result->fetch_assoc()) {
            $classes[] = $row;
        }
        $stmt_classes->close();
    }
} catch (Exception $e) {
    error_log("Error fetching classes for filter: " . $e->getMessage());
}

$students = [];
if (isset($_GET['class_id']) && $_GET['class_id'] !== '') {
    $selected_class_id = (int)$_GET['class_id'];
    
    $sql = "SELECT s.name, s.student_code, c.class_name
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

    if ($selected_class_id !== 0) {
        $is_class_authorized = false;
        $sql_check_class = "SELECT id, class_name FROM classes WHERE id = ?";
        $params_check_class = [$selected_class_id];
        $param_types_check_class = "i";

        if (!$is_admin && $target_teacher_profile_id !== null) {
            $sql_check_class .= " AND teacher_id = ?";
            $params_check_class[] = $target_teacher_profile_id;
            $param_types_check_class .= "i";
        }
        
        $stmt_check_class = $conn->prepare($sql_check_class);
        if ($stmt_check_class) {
            $stmt_check_class->bind_param($param_types_check_class, ...$params_check_class);
            $stmt_check_class->execute();
            $result_check_class = $stmt_check_class->get_result();
            if ($row_check = $result_check_class->fetch_assoc()) {
                $is_class_authorized = true;
                $selected_class_name = htmlspecialchars($row_check['class_name']);
            }
            $stmt_check_class->close();
        }
        
        if ($is_class_authorized) {
            $where_clauses[] = "s.class_id = ?";
            $params[] = $selected_class_id;
            $param_types .= "i";
        } else {
            $selected_class_id = null;
        }
    }


    if (!empty($where_clauses)) {
        $sql .= " WHERE " . implode(" AND ", $where_clauses);
    }

    $sql .= " ORDER BY s.student_code ASC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if (!empty($params)) {
            $stmt->bind_param($param_types, ...$params);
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
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>طباعة أكواد الطلاب - <?php echo htmlspecialchars($selected_class_name); ?></title>
    <link rel="stylesheet" href="css_local/tailwind.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css" integrity="sha512-DxV+EoADOkOygM4IR9yXP8Sb2qwgidEmeqAEmDKIOfPRQZOWbXCzLC6vjbZyy0vPisbH2SyW27+ddLVCN+OMzQ==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="css_local/cairo_font.css">
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #f0f2f5;
            color: #333;
            padding: 20px;
        }
        .print-area {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            page-break-inside: avoid;
        }
        .student-card {
            background-color: #ffffff;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.05);
            text-align: right;
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            height: 220px; /* تم تعديل المقاس */
            width: 320px; /* تم تعديل المقاس */
        }
        .student-card h3 {
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 10px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.2;
        }
        .student-card p {
            font-size: 1rem; /* تم تعديل المقاس */
            color: #555;
            margin-bottom: 6px;
        }
        .student-card p strong {
            color: #3498db;
        }
        .student-card .card-footer {
            margin-top: auto;
            padding-top: 10px;
            border-top: 1px solid #eee;
            text-align: center;
            font-size: 0.9rem; /* تم تعديل المقاس */
            color: #777;
        }
        @media print {
            body {
                background-color: #fff;
                margin: 0;
                padding: 0;
            }
            .print-area {
                grid-template-columns: repeat(3, 1fr);
                gap: 15px;
            }
            .student-card {
                box-shadow: none;
                border: 1px solid #ccc;
                page-break-inside: avoid;
                height: 200px; /* تم تعديل المقاس */
                width: 300px; /* تم تعديل المقاس */
            }
            .no-print {
                display: none;
            }
        }

        .header-section {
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
        .header-section h1 {
            margin: 0;
            color: #2c3e50;
            font-size: 32px;
            font-weight: 800;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
        }
        .header-section a {
            padding: 12px 25px;
            background: linear-gradient(to right, #4CAF50, #8BC34A);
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
            gap: 8px;
        }
        .header-section a:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4);
        }
        .header-section a i {
            font-size: 1.1em;
        }
        .filter-section {
            background-color: #ffffff;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
            display: flex;
            gap: 25px;
            flex-wrap: wrap;
            align-items: flex-end;
            border: 1px solid #dcdfe4;
        }
        .filter-section:hover {
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
        }
        .filter-group {
            flex: 1;
            min-width: 200px;
        }
        .filter-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 700;
            color: #2c3e50;
            font-size: 1.1rem;
        }
        .filter-group select,
        .filter-group button {
            width: 100%;
            padding: 14px 20px;
            border: 1px solid #aebac9;
            border-radius: 10px;
            font-size: 17px;
            box-sizing: border-box;
            background-color: #fcfdfe;
            color: #4a4a4a;
            transition: all 0.3s ease;
        }
        .filter-group select:focus,
        .filter-group button:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 0.25rem rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .filter-group button {
            background: linear-gradient(to right, #3498db, #2980b9);
            color: white;
            border: none;
            cursor: pointer;
            font-size: 18px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .filter-group button:hover {
            background: linear-gradient(to right, #2980b9, #3498db);
            transform: translateY(-3px);
            box-shadow: 8px 30px rgba(52, 152, 219, 0.55);
        }
    </style>
</head>
<body>
    <div class="header-section no-print">
        <h1><i class="fas fa-print mr-2"></i> طباعة أكواد الطلاب</h1>
        <a href="students.php">
            <i class="fas fa-arrow-right-from-bracket"></i> العودة
        </a>
    </div>

    <div class="filter-section no-print">
        <form action="" method="GET" class="w-full flex flex-wrap gap-4 items-end">
            <div class="filter-group">
                <label for="class_id">اختر المجموعة:</label>
                <select name="class_id" id="class_id">
                    <option value="">كل المجموعات</option>
                    <?php foreach ($classes as $class): ?>
                        <option value="<?php echo htmlspecialchars($class['id']); ?>" <?php echo ($selected_class_id == $class['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($class['class_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <button type="submit">
                    <i class="fas fa-filter"></i> عرض الطلاب
                </button>
            </div>
        </form>
    </div>

    <div class="container mx-auto p-4">
        <h2 class="text-3xl font-bold text-gray-800 mb-6 text-center no-print">
            أكواد الطلاب للمجموعة: <span class="text-blue-600"><?php echo htmlspecialchars($selected_class_name); ?></span>
        </h2>

        <div class="no-print mb-6 flex flex-wrap items-center justify-center gap-4">
            <button onclick="window.print()" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2.5 px-5 rounded-lg shadow-md transition duration-300 transform hover:scale-105">
                <i class="fas fa-print mr-2"></i> طباعة البطاقات الآن
            </button>
        </div>

        <div class="print-area">
            <?php if ($selected_class_id === null): ?>
                <p class="col-span-full text-center text-lg text-gray-600">الرجاء اختيار مجموعة لعرض وطباعة أكواد الطلاب.</p>
            <?php elseif (!empty($students)): ?>
                <?php foreach ($students as $student): ?>
                    <div class="student-card">
                        <div>
                            <h3><i class="fas fa-user-graduate mr-2 text-blue-500"></i> <?php echo htmlspecialchars($student['name']); ?></h3>
                            <p><strong>المجموعة:</strong> <?php echo htmlspecialchars($student['class_name'] ?? 'غير محدد'); ?></p>
                        </div>
                        <div class="card-footer">
                            <div class="barcode-container mt-4">
                                <?php
                                $generator = new Picqer\Barcode\BarcodeGeneratorPNG();
                                echo '<img src="data:image/png;base64,' . base64_encode($generator->getBarcode($student['student_code'], $generator::TYPE_CODE_128)) . '" alt="barcode" class="w-full h-12">';
                                ?>
                            </div>
                            <p class="text-sm font-mono mt-2"><strong>الكود:</strong> <?php echo htmlspecialchars($student['student_code']); ?></p>
                            <small>نظام السكرتير الذكي</small>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="col-span-full text-center text-lg text-gray-600">لا توجد بيانات طلاب لعرضها في هذه المجموعة.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>