<?php
// mark_homework_alternative.php - صفحة بديلة لتحديد حالة الواجب
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/StudentReporter.php'; 
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);

if (!isset($user_features['exam_management']) || $user_features['exam_management'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية لإدارة الواجبات. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

$message = '';
$message_type = '';
$error_message = '';

$is_admin = isAdmin();
$current_user_id = $_SESSION['user_id'];

$authenticated_teacher_profile_id = null;

if (!$is_admin) {
    $stmt_get_teacher_id = $conn->prepare("SELECT associated_teacher_id FROM users WHERE id = ?");
    if ($stmt_get_teacher_id) {
        $stmt_get_teacher_id->bind_param("i", $current_user_id);
        $stmt_get_teacher_id->execute();
        $result_get_teacher_id = $stmt_get_teacher_id->get_result();
        if ($row = $result_get_teacher_id->fetch_assoc()) {
            $authenticated_teacher_profile_id = $row['associated_teacher_id'];
        }
        $stmt_get_teacher_id->close();
    }
}

if (!$is_admin && $authenticated_teacher_profile_id === null) {
    $_SESSION['message'] = "حسابك غير مرتبط بملف معلم. ليس لديك صلاحية لإدارة الواجبات.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

$reporter = new StudentReporter($conn, $authenticated_teacher_profile_id, $is_admin);

$students_list = $reporter->getAllStudents();

$homework_assignments = [];
$sql_homework_assignments = "SELECT ha.id, ha.subject, ha.homework_text, ha.assignment_date, ha.due_date, ha.teacher_id FROM homework_assignments ha";
$params_homework_assignments = [];
$param_types_homework_assignments = "";

if (!$is_admin && $authenticated_teacher_profile_id !== null) {
    $sql_homework_assignments .= " WHERE ha.teacher_id = ?";
    $params_homework_assignments[] = $authenticated_teacher_profile_id;
    $param_types_homework_assignments .= "i";
} elseif (!$is_admin) {
    $sql_homework_assignments .= " WHERE 1 = 0";
}
$sql_homework_assignments .= " ORDER BY ha.assignment_date DESC";

$stmt_homework_assignments = $conn->prepare($sql_homework_assignments);
if ($stmt_homework_assignments) {
    if (!empty($params_homework_assignments)) {
        $stmt_homework_assignments->bind_param($param_types_homework_assignments, ...$params_homework_assignments);
    }
    $stmt_homework_assignments->execute();
    $result_homework_assignments = $stmt_homework_assignments->get_result();
    while ($row = $result_homework_assignments->fetch_assoc()) {
        $display_text = mb_substr($row['homework_text'], 0, 50, 'UTF-8') . (mb_strlen($row['homework_text'], 'UTF-8') > 50 ? '...' : '');
        $homework_assignments[] = [
            'id' => $row['id'],
            'display_name' => htmlspecialchars($row['subject'] . ' - ' . $display_text . ' (تاريخ الإسناد: ' . $row['assignment_date'] . ')'),
            'teacher_id' => $row['teacher_id']
        ];
    }
    $stmt_homework_assignments->close();
} else {
    error_log("Error fetching homework assignments for mark_homework_alternative.php: " . $conn->error);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_code = sanitizeInput($_POST['student_code'] ?? '');
    $homework_id = sanitizeInput($_POST['homework_id'] ?? '');
    $status = sanitizeInput($_POST['status'] ?? '');
    $notes = sanitizeInput($_POST['notes'] ?? '');
    $points_awarded = sanitizeInput($_POST['points_awarded'] ?? 0);

    $student_id_for_marking = null;
    $student_is_authorized = false;
    $homework_is_authorized = false;
    
    // --- Security Check: Verify student and homework assignment ownership ---
    if ($is_admin) {
        $student_is_authorized = true;
        $homework_is_authorized = true;
    } else {
        $student_id_from_code = $reporter->getStudentIdByCode($student_code);
        if ($student_id_from_code) {
            $student_is_authorized = true;
            $student_id_for_marking = $student_id_from_code;
        } else {
             $error_message = "لم يتم العثور على طالب بالكود: " . htmlspecialchars($student_code) . " أو أنك لا تملك صلاحية الوصول إليه.";
        }
        
        $stmt_check_homework_owner = $conn->prepare("SELECT id FROM homework_assignments WHERE id = ? AND teacher_id = ? LIMIT 1");
        if ($stmt_check_homework_owner) {
            $stmt_check_homework_owner->bind_param("ii", $homework_id, $authenticated_teacher_profile_id);
            $stmt_check_homework_owner->execute();
            if ($stmt_check_homework_owner->get_result()->num_rows > 0) {
                $homework_is_authorized = true;
            } else {
                $error_message = "الواجب المحدد غير صحيح أو غير مرتبط بالمعلم المعتمد.";
            }
            $stmt_check_homework_owner->close();
        }
    }
    // --- End Security Check ---

    if (!$student_is_authorized || !$homework_is_authorized) {
        $message = $error_message ?: "ليس لديك صلاحية لتقييم واجب هذا الطالب أو هذا الواجب.";
        $message_type = "error";
    } elseif (empty($student_code) || empty($homework_id) || empty($status)) {
        $message = 'الرجاء ملء جميع الحقول المطلوبة (كود الطالب، الواجب، والحالة).';
        $message_type = 'error';
    } elseif (!is_numeric($points_awarded) || $points_awarded < 0) {
        $message = 'النقاط الممنوحة يجب أن تكون رقماً موجباً أو صفراً.';
        $message_type = 'error';
    } else {
        $response = markHomeworkStatus($conn, $student_id_for_marking, $homework_id, $status, $notes, (int)$points_awarded);
        $message = $response['message'];
        $message_type = $response['status'];
    }
}

if ($conn && $conn->ping()) {
    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تحديد حالة الواجب - السكرتير الذكي (صفحة بديلة)</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        /* General styles, similar to other admin pages */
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
            width: 250px; background-color: #2c3b41; color: #ffffff; padding: 20px; box-shadow: 4px 0 15px rgba(0, 0, 0, 0.2); height: 100vh; position: fixed; top: 0; right: 0; overflow-y: auto; border-left: 1px solid #4a627a; z-index: 1000;
        }
        .sidebar h2 { text-align: center; margin-bottom: 30px; color: #4CAF50; font-size: 26px; font-weight: 800; border-bottom: 2px solid #4a627a; padding-bottom: 15px; text-shadow: 1px 1px 3px rgba(0,0,0,0.3); }
        .sidebar ul { list-style: none; padding: 0; }
        .sidebar ul li { margin-bottom: 8px; }
        .sidebar ul li a { display: block; color: #e0e0e0; text-decoration: none; padding: 14px 20px; border-radius: 10px; transition: background-color 0.3s ease, color 0.3s ease, transform 0.2s ease; font-size: 1.1rem; font-weight: 600; display: flex; align-items: center; gap: 12px; }
        .sidebar ul li a i { color: #fbc02d; font-size: 1.2em; }
        .sidebar ul li a:hover, .sidebar ul li a.active { background-color: #4CAF50; color: #ffffff; transform: translateX(-5px); box-shadow: 2px 2px 10px rgba(0, 123, 255, 0.3); }
        .sidebar ul li a.active i { color: #ffffff; }
        .main-content {
            margin-right: 250px; padding: 30px; flex-grow: 1; width: calc(100% - 250px); display: flex; flex-direction: column;
        }
        .header {
            background-color: #ffffff; padding: 20px 30px; border-radius: 15px; box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08); margin-bottom: 40px; display: flex; justify-content: space-between; align-items: center; border: 1px solid #e0e6ed;
        }
        .header h1 { margin: 0; color: #2c3e50; font-size: 32px; font-weight: 800; text-shadow: 1px 1px 2px rgba(0,0,0,0.05); }
        .user-info { font-size: 18px; color: #555; font-weight: 600; }
        .user-info span { font-weight: 800; color: #4CAF50; }
        .user-info a { margin-right: 20px; color: #e74c3c; text-decoration: none; font-weight: 700; transition: color 0.3s ease, transform 0.2s ease; }
        .user-info a:hover { color: #c0392b; transform: translateY(-2px); }

        /* Form specific styles */
        .form-container {
            background-color: #ffffff;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.12);
            margin-bottom: 40px;
            border: 1px solid #dcdfe4;
            transition: all 0.3s ease;
        }
        .form-container:hover {
            box-shadow: 12px 40px rgba(0, 0, 0, 0.15);
        }
        .form-container h3 {
            color: #2c3e50;
            margin-top: 0;
            margin-bottom: 30px;
            border-bottom: 3px solid #e0e6ed;
            padding-bottom: 15px;
            font-size: 28px;
            font-weight: 800;
            display: flex;
            align-items: center;
            gap: 12px;
            line-height: 1.2;
        }
        .form-container h3 i {
            color: #fbc02d;
            font-size: 26px;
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
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 14px 20px;
            border: 1px solid #aebac9;
            border-radius: 10px;
            font-size: 18px;
            box-sizing: border-box;
            background-color: #fcfdfe;
            transition: all 0.4s ease-in-out;
        }
        .form-group input[type="text"]:focus,
        .form-group input[type="number"]:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            border-color: #4CAF50;
            box-shadow: 0 0 0 0.3rem rgba(76, 175, 80, 0.25);
            outline: none;
        }
        .form-group textarea {
            min-height: 120px;
            resize: vertical;
        }
        .submit-button {
            background: linear-gradient(to right, #4CAF50, #8BC34A);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 10px;
            cursor: pointer;
            font-size: 20px;
            font-weight: 800;
            box-shadow: 0 6px 20px rgba(76, 175, 80, 0.4);
            transition: background 0.3s ease, transform 0.2s ease, box-shadow 0.3s ease;
            display: block;
            width: 100%;
            max-width: 300px;
            margin: 0 auto;
        }
        .submit-button:hover {
            background: linear-gradient(to right, #8BC34A, #4CAF50);
            transform: translateY(-3px);
            box-shadow: 0 10px 30px rgba(76, 175, 80, 0.5);
        }
        /* Flash message styles */
        .flash-message {
            padding: 18px; margin-bottom: 30px; border-radius: 12px; font-weight: 700; text-align: center; font-size: 1.1rem; box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .flash-message.success { background-color: #e8f5e9; color: #28a745; border: 1px solid #a8e6a8; }
        .flash-message.error { background-color: #ffebee; color: #e74c3c; border: 1px solid #ffb2b2; }
        .flash-message.info { background-color: #e3f2fd; color: #3498db; border: 1px solid #a8d9f5; }
        .footer {
            text-align: center; padding: 20px; color: #6c757d; font-size: 14px; border-top: 1px solid #e9ecef; margin-top: auto;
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
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="leaderboard.php"><i class="fas fa-trophy"></i> لوحة الشرف</a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>

    <div class="main-content">
        <div class="header">
            <h1>تحديد حالة الواجب</h1>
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

        <div class="form-container">
            <h3><i class="fas fa-tasks"></i> تحديد حالة الواجب للطالب</h3>
            <form action="mark_homework_alternative.php" method="POST">
                <div class="form-group">
                    <label for="student_code"><i class="fas fa-user-graduate"></i> كود الطالب:</label>
                    <input type="text" id="student_code" name="student_code" placeholder="أدخل كود الطالب (مثال: A001)" required>
                </div>

                <div class="form-group">
                    <label for="homework_id"><i class="fas fa-file-alt"></i> الواجب:</label>
                    <select id="homework_id" name="homework_id" required>
                        <option value="">-- اختر الواجب --</option>
                        <?php foreach ($homework_assignments as $hw): ?>
                            <option value="<?php echo htmlspecialchars($hw['id']); ?>">
                                <?php echo $hw['display_name']; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="status"><i class="fas fa-check-circle"></i> حالة الواجب:</label>
                    <select id="status" name="status" required>
                        <option value="">-- اختر الحالة --</option>
                        <option value="submitted">تم الحل</option>
                        <option value="unsolved">لم يحل</option>
                        <option value="graded">تم التقييم</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="notes"><i class="fas fa-comment"></i> ملاحظات (اختياري):</label>
                    <textarea id="notes" name="notes" placeholder="ملاحظات حول أداء الطالب في الواجب..."></textarea>
                </div>

                <div class="form-group">
                    <label for="points_awarded"><i class="fas fa-star"></i> النقاط الممنوحة (اختياري، افتراضي 0):</label>
                    <input type="number" id="points_awarded" name="points_awarded" value="0" min="0">
                </div>

                <button type="submit" class="submit-button">
                    <i class="fas fa-save ml-2"></i> حفظ حالة الواجب
                </button>
            </form>
        </div>

        <?php include 'footer.php'; ?>
    </div>
</body>
</html>