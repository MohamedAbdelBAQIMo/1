<?php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$user_features = getUserSubscriptionFeatures($conn);
if (!isset($user_features['exam_management']) || $user_features['exam_management'] !== true) {
    $_SESSION['message'] = "ليس لديك صلاحية لإدارة التسميعات. هذه الميزة متاحة في باقة Professional.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$current_user_id = $_SESSION['user_id'];
$recitation_id = isset($_GET['recitation_id']) ? sanitizeInput($_GET['recitation_id']) : null;
$message = '';
$message_type = '';

if ($recitation_id === null) {
    $_SESSION['message'] = "لم يتم تحديد تسميعة.";
    $_SESSION['message_type'] = "error";
    header("Location: manage_recitations.php");
    exit();
}

$recitation_data = null;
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
}

$stmt_recitation = $conn->prepare("SELECT title, teacher_id FROM recitations WHERE id = ?");
$stmt_recitation->bind_param("i", $recitation_id);
$stmt_recitation->execute();
$result_recitation = $stmt_recitation->get_result();
if ($result_recitation->num_rows > 0) {
    $recitation_data = $result_recitation->fetch_assoc();
}
$stmt_recitation->close();

if ($recitation_data === null) {
    $_SESSION['message'] = "التسميعة غير موجودة.";
    $_SESSION['message_type'] = "error";
    header("Location: manage_recitations.php");
    exit();
}

if (!$is_admin && $recitation_data['teacher_id'] !== $target_teacher_profile_id) {
    $_SESSION['message'] = "ليس لديك صلاحية لإدارة أسئلة هذه التسميعة.";
    $_SESSION['message_type'] = "error";
    header("Location: manage_recitations.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$is_admin && $recitation_data['teacher_id'] !== $target_teacher_profile_id) {
        $_SESSION['message'] = "ليس لديك صلاحية لإدارة أسئلة هذه التسميعة.";
        $_SESSION['message_type'] = "error";
        header("Location: manage_recitations.php");
        exit();
    }
    $conn->begin_transaction();
    try {
        $stmt_delete_choices = $conn->prepare("DELETE rc FROM recitation_choices rc JOIN recitation_questions rq ON rc.question_id = rq.id WHERE rq.recitation_id = ?");
        $stmt_delete_choices->bind_param("i", $recitation_id);
        $stmt_delete_choices->execute();
        $stmt_delete_choices->close();
        
        $stmt_delete_questions = $conn->prepare("DELETE FROM recitation_questions WHERE recitation_id = ?");
        $stmt_delete_questions->bind_param("i", $recitation_id);
        $stmt_delete_questions->execute();
        $stmt_delete_questions->close();
        
        $question_order = 0;
        if (isset($_POST['question_text']) && is_array($_POST['question_text'])) {
            foreach ($_POST['question_text'] as $index => $question_text) {
                if (empty(trim($question_text))) continue;
                $max_score = isset($_POST['max_score'][$index]) ? (int)sanitizeInput($_POST['max_score'][$index]) : 1;
                $question_order++;
                $stmt_insert_q = $conn->prepare("INSERT INTO recitation_questions (recitation_id, question_text, question_order, max_score) VALUES (?, ?, ?, ?)");
                $stmt_insert_q->bind_param("isii", $recitation_id, $question_text, $question_order, $max_score);
                $stmt_insert_q->execute();
                $new_question_id = $conn->insert_id;
                $stmt_insert_q->close();
                $correct_choice_index = isset($_POST['correct_choice'][$index]) ? (int)sanitizeInput($_POST['correct_choice'][$index]) : -1;
                if (isset($_POST['choice_text'][$index]) && is_array($_POST['choice_text'][$index])) {
                    foreach ($_POST['choice_text'][$index] as $c_index => $choice_text) {
                        if (empty(trim($choice_text))) continue;
                        $is_correct = ($c_index == $correct_choice_index) ? 1 : 0;
                        $stmt_insert_c = $conn->prepare("INSERT INTO recitation_choices (question_id, choice_text, is_correct) VALUES (?, ?, ?)");
                        $stmt_insert_c->bind_param("isi", $new_question_id, $choice_text, $is_correct);
                        $stmt_insert_c->execute();
                        $stmt_insert_c->close();
                    }
                }
            }
        }
        $conn->commit();
        $_SESSION['message'] = "تم حفظ الأسئلة والخيارات بنجاح.";
        $_SESSION['message_type'] = "success";
        logActivity($conn, 'manage_recitation_questions', 'Managed questions for recitation: ' . $recitation_data['title'] . ' (ID: ' . $recitation_id . ')');
        header("Location: add_edit_recitation_questions.php?recitation_id=" . $recitation_id);
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['message'] = "حدث خطأ أثناء حفظ الأسئلة: " . $e->getMessage();
        $_SESSION['message_type'] = "error";
        error_log("Error saving recitation questions: " . $e->getMessage());
        logActivity($conn, 'manage_recitation_questions_failed', 'Failed to manage questions for recitation ID: ' . $recitation_id . ' - Error: ' . $e->getMessage());
    }
}
$questions = [];
$stmt_q = $conn->prepare("SELECT id, question_text, max_score FROM recitation_questions WHERE recitation_id = ? ORDER BY question_order ASC");
$stmt_q->bind_param("i", $recitation_id);
$stmt_q->execute();
$result_q = $stmt_q->get_result();
while ($row_q = $result_q->fetch_assoc()) {
    $question_id = $row_q['id'];
    $row_q['choices'] = [];
    $stmt_c = $conn->prepare("SELECT id, choice_text, is_correct FROM recitation_choices WHERE question_id = ? ORDER BY id ASC");
    $stmt_c->bind_param("i", $question_id);
    $stmt_c->execute();
    $result_c = $stmt_c->get_result();
    while ($row_c = $result_c->fetch_assoc()) {
        $row_q['choices'][] = $row_c;
    }
    $stmt_c->close();
    $questions[] = $row_q;
}
$stmt_q->close();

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
    <title>إدارة أسئلة التسميعة - <?php echo htmlspecialchars($recitation_data['title']); ?></title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <script src="js_local/jquery.min.js"></script>
    <style>
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #f0f4f8;
            margin: 0;
            display: flex;
            direction: rtl;
            text-align: right;
            color: #2c3e50;
            min-height: 100vh;
            line-height: 1.6;
            scroll-behavior: smooth;
        }
        .sidebar {
            width: 280px;
            background-color: #2a3d4f;
            color: #ffffff;
            padding: 25px;
            box-shadow: 6px 0 20px rgba(0, 0, 0, 0.25);
            height: 100vh;
            position: fixed;
            top: 0;
            right: 0;
            overflow-y: auto;
            border-left: 1px solid #4a627a;
            z-index: 1000;
            transition: all 0.3s ease;
        }
        .sidebar h2 {
            text-align: center;
            margin-bottom: 35px;
            color: #66bb6a;
            font-size: 28px;
            font-weight: 900;
            border-bottom: 3px solid #4a627a;
            padding-bottom: 18px;
            text-shadow: 1px 1px 4px rgba(0,0,0,0.4);
        }
        .sidebar ul {
            list-style: none;
            padding: 0;
        }
        .sidebar ul li {
            margin-bottom: 10px;
        }
        .sidebar ul li a {
            display: flex;
            align-items: center;
            gap: 15px;
            color: #e6eef5;
            text-decoration: none;
            padding: 16px 22px;
            border-radius: 12px;
            transition: all 0.3s ease;
            font-size: 1.15rem;
            font-weight: 700;
            position: relative;
            overflow: hidden;
        }
        .sidebar ul li a::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 5px;
            height: 100%;
            background-color: #66bb6a;
            transform: translateX(100%);
            transition: transform 0.3s ease;
            border-radius: 0 12px 12px 0;
        }
        .sidebar ul li a:hover::before,
        .sidebar ul li a.active::before {
            transform: translateX(0);
        }
        .sidebar ul li a i {
            color: #ffca28;
            font-size: 1.3em;
            transition: color 0.3s ease;
        }
        .sidebar ul li a:hover, .sidebar ul li a.active {
            background-color: #3e5f7a;
            color: #ffffff;
            transform: translateX(-8px);
            box-shadow: 3px 3px 15px rgba(0, 123, 255, 0.3);
        }
        .sidebar ul li a.active i {
            color: #ffffff;
        }
        .main-content {
            margin-right: 310px;
            padding: 35px;
            flex-grow: 1;
            max-width: calc(100% - 310px);
            box-sizing: border-box;
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
            gap: 30px;
        }
        .header {
            background-color: #ffffff;
            padding: 25px 35px;
            border-radius: 20px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid #e0e6ed;
        }
        .header h1 {
            margin: 0;
            color: #2c3e50;
            font-size: 34px;
            font-weight: 900;
            text-shadow: 1px 1px 3px rgba(0,0,0,0.08);
        }
        .user-info {
            font-size: 19px;
            color: #555;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .user-info span {
            font-weight: 800;
            color: #66bb6a;
        }
        .user-info a {
            color: #e74c3c;
            text-decoration: none;
            font-weight: 700;
            transition: color 0.3s ease, transform 0.2s ease;
            padding: 8px 12px;
            border-radius: 8px;
            background-color: #fde6e6;
        }
        .user-info a:hover {
            color: #c0392b;
            transform: translateY(-2px);
            background-color: #fcc;
        }
        .form-container {
            background-color: #ffffff;
            padding: 45px;
            border-radius: 25px;
            box-shadow: 0 12px 45px rgba(0, 0, 0, 0.18);
            border: 2px solid #e0e6ed;
            transition: all 0.3s ease;
        }
        .form-container:hover {
            box-shadow: 0 18px 60px rgba(0, 0, 0, 0.25);
        }
        .form-group {
            margin-bottom: 30px;
        }
        .form-group label {
            display: block;
            margin-bottom: 15px;
            font-weight: 800;
            color: #2c3e50;
            font-size: 1.2rem;
            position: relative;
            padding-bottom: 5px;
        }
        .form-group label::after {
            content: '';
            position: absolute;
            right: 0;
            bottom: 0;
            width: 40px;
            height: 4px;
            background-color: #66bb6a;
            border-radius: 5px;
        }
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 16px 22px;
            border: 1px solid #c5d0db;
            border-radius: 15px;
            font-size: 1.1rem;
            background-color: #fcfdfe;
            color: #333;
            box-sizing: border-box;
            transition: all 0.3s ease;
            box-shadow: inset 0 2px 5px rgba(0, 0, 0, 0.08);
        }
        .form-group input[type="text"]:focus,
        .form-group input[type="number"]:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            border-color: #3498db;
            box-shadow: 0 0 0 0.3rem rgba(52, 152, 219, 0.2), inset 0 2px 5px rgba(0, 0, 0, 0.1);
            outline: none;
        }
        .btn-submit {
            background: linear-gradient(to right, #66bb6a, #43a047);
            color: white;
            border: none;
            padding: 18px 40px;
            border-radius: 15px;
            cursor: pointer;
            font-size: 1.3rem;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 10px 30px rgba(102, 187, 106, 0.4);
            display: inline-flex;
            align-items: center;
            gap: 12px;
            width: auto;
            min-width: 200px;
            justify-content: center;
        }
        .btn-submit:hover {
            background: linear-gradient(to right, #43a047, #66bb6a);
            transform: translateY(-5px);
            box-shadow: 0 15px 45px rgba(102, 187, 106, 0.6);
        }
        .btn-secondary {
            background-color: #7f8c8d;
            color: white;
            border: none;
            padding: 18px 40px;
            border-radius: 15px;
            cursor: pointer;
            font-size: 1.3rem;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 10px 30px rgba(127, 140, 141, 0.4);
            display: inline-flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            width: auto;
            min-width: 200px;
            justify-content: center;
            margin-top: 20px;
        }
        .btn-secondary:hover {
            background-color: #616e70;
            transform: translateY(-5px);
            box-shadow: 0 15px 45px rgba(127, 140, 141, 0.6);
        }
        .flash-message {
            padding: 25px;
            margin-bottom: 40px;
            border-radius: 18px;
            font-weight: 700;
            text-align: center;
            font-size: 1.25rem;
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
            border-left: 10px solid;
        }
        .flash-message i {
            font-size: 1.8em;
            line-height: 1;
        }
        .flash-message.success {
            background-color: #e8f5e9;
            color: #2e7d32;
            border-color: #4CAF50;
        }
        .flash-message.error {
            background-color: #ffebee;
            color: #d32f2f;
            border-color: #e74c3c;
        }
        .flash-message.info {
            background-color: #e3f2fd;
            color: #1976d2;
            border-color: #3498db;
        }
        .question-block {
            border: 2px solid #e0e6ed;
            border-radius: 20px;
            padding: 40px;
            margin-bottom: 35px;
            background-color: #fefefe;
            box-shadow: 0 6px 25px rgba(0, 0, 0, 0.08);
            position: relative;
            transition: all 0.3s ease;
            overflow: hidden;
        }
        .question-block:hover {
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.15);
        }
        .question-block::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 100%;
            height: 8px;
            background: linear-gradient(to right, #66bb6a, #c8e6c9);
            border-radius: 18px 18px 0 0;
        }
        .question-block .question-number {
            position: absolute;
            top: 0px;
            right: 30px;
            background-color: #ffc107;
            color: #333;
            padding: 10px 20px;
            border-radius: 0 0 12px 12px;
            font-weight: 900;
            font-size: 1.2rem;
            box-shadow: 0 5px 15px rgba(0,0,0,0.25);
            z-index: 15;
            transform: translateY(0);
            transition: transform 0.2s ease;
        }
        .question-block:hover .question-number {
            transform: translateY(-5px);
        }
        .question-block .delete-question-btn {
            position: absolute;
            top: 25px;
            left: 25px;
            background-color: #ef5350;
            color: white;
            border: none;
            border-radius: 10px;
            padding: 10px 18px;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 3px 10px rgba(0,0,0,0.2);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .question-block .delete-question-btn:hover {
            background-color: #d32f2f;
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.3);
        }
        .choices-group {
            margin-top: 30px;
            padding-top: 30px;
            border-top: 3px dashed #e0e6ed;
        }
        .choice-item {
            display: flex;
            align-items: center;
            gap: 18px;
            margin-bottom: 18px;
            background-color: #f7f9fb;
            padding: 18px;
            border-radius: 12px;
            border: 1px solid #dce4ee;
            transition: all 0.2s ease;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        .choice-item:hover {
            background-color: #eef3f7;
            border-color: #c9d7e6;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        .choice-item input[type="radio"] {
            margin-right: 0;
            transform: scale(1.6);
            cursor: pointer;
            accent-color: #66bb6a;
        }
        .choice-item input[type="text"] {
            flex-grow: 1;
            padding: 14px 18px;
            border-radius: 10px;
            border: 1px solid #c5d0db;
            background-color: #ffffff;
            box-shadow: inset 0 1px 4px rgba(0, 0, 0, 0.06);
            font-size: 1.05rem;
        }
        .choice-item input[type="text"]:focus {
            border-color: #3498db;
            box-shadow: 0 0 0 0.2rem rgba(52, 152, 219, 0.2), inset 0 1px 4px rgba(0, 0, 0, 0.1);
            outline: none;
        }
        .add-choice-btn {
            background: linear-gradient(to right, #4CAF50, #388e3c);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 1.05rem;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-top: 20px;
            box-shadow: 0 5px 15px rgba(76, 175, 80, 0.3);
        }
        .add-choice-btn:hover {
            background: linear-gradient(to right, #388e3c, #4CAF50);
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(76, 175, 80, 0.45);
        }
        .remove-choice-btn {
            background-color: #ff7043;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 10px;
            cursor: pointer;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            box-shadow: 0 2px 8px rgba(255, 112, 67, 0.3);
        }
        .remove-choice-btn:hover {
            background-color: #e64a19;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(255, 112, 67, 0.45);
        }
        .add-question-btn-container {
            text-align: center;
            margin-top: 50px;
            margin-bottom: 30px;
        }
        .add-question-btn {
            background: linear-gradient(to right, #3f51b5, #303f9f);
            color: white;
            border: none;
            padding: 20px 45px;
            border-radius: 18px;
            cursor: pointer;
            font-size: 1.4rem;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 10px 35px rgba(63, 81, 181, 0.4);
            display: inline-flex;
            align-items: center;
            gap: 15px;
        }
        .add-question-btn:hover {
            background: linear-gradient(to right, #303f9f, #3f51b5);
            transform: translateY(-6px);
            box-shadow: 0 15px 50px rgba(63, 81, 181, 0.6);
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
        <li><a href="leaderboard.php"><i class="fas fa-chart-line"></i>جدول الترتيب</a></li>
        <li><a href="notifications.php"><i class="fas fa-chart-line"></i>الاشعارات</a></li>
        <li><a href="ai_assistant.php"><i class="fas fa-chart-line"></i>المساعد</a></li>
        <li><a href="print_student_cards.php"><i class="fas fa-chart-line"></i>طباعة أكواد الطلاب</a></li>
        <li><a href="add_warning.php"><i class="fas fa-chart-line"></i>إضافة ملاحظة/إنذار</a></li>
        <li><a href="add_communication.php"><i class="fas fa-chart-line"></i>إضافة سجل تواصل مع ولي الأمر</a></li>
        <li><a href="manage_recitations.php" class="active"><i class="fas fa-book-reader"></i> إدارة التسميعات</a></li>
        <li><a href="add_edit_recitation.php"><i class="fas fa-plus-square"></i> إضافة تسميعة جديدة</a></li>
        <li><a href="correct_recitation.php"><i class="fas fa-check-double"></i> تصحيح التسميعات</a></li>

        <?php if (isAdmin()): ?>
            <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
        <?php endif; ?>
        <li><a href="logout_processing.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
    </ul>
</div>
<div class="main-content">
    <div class="header">
        <h1>إدارة أسئلة التسميعة: <?php echo htmlspecialchars($recitation_data['title']); ?></h1>
        <div class="user-info">
            <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role']) && $_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?>)</span>
            <a href="logout.php">تسجيل الخروج <i class="fas fa-sign-out-alt"></i></a>
        </div>
    </div>
    <?php if (!empty($message)): ?>
        <div class="flash-message <?php echo $message_type; ?>">
            <?php
            if ($message_type == 'success') echo '<i class="fas fa-check-circle"></i>';
            else if ($message_type == 'error') echo '<i class="fas fa-times-circle"></i>';
            else echo '<i class="fas fa-info-circle"></i>';
            ?>
            <?php echo $message; ?>
        </div>
    <?php endif; ?>
    <div class="form-container">
        <form action="" method="POST" id="recitationQuestionsForm">
            <div id="questionsContainer">
                <?php if (empty($questions)): ?>
                    <div class="question-block" data-question-index="0">
                        <span class="question-number">1</span>
                        <button type="button" class="delete-question-btn" onclick="removeQuestion(this)"><i class="fas fa-times"></i> حذف السؤال</button>
                        <div class="form-group">
                            <label>نص السؤال:</label>
                            <textarea name="question_text[0]" rows="3" required></textarea>
                        </div>
                        <div class="form-group">
                            <label>درجة السؤال:</label>
                            <input type="number" name="max_score[0]" value="10" min="1" required>
                        </div>
                        <div class="choices-group">
                            <label>خيارات الإجابة (اختر الإجابة الصحيحة):</label>
                            <div id="choices-0">
                                <div class="choice-item">
                                    <input type="radio" name="correct_choice[0]" value="0" required>
                                    <input type="text" name="choice_text[0][0]" placeholder="الخيار 1" required>
                                    <button type="button" class="remove-choice-btn" onclick="removeChoice(this)">-</button>
                                </div>
                                <div class="choice-item">
                                    <input type="radio" name="correct_choice[0]" value="1" required>
                                    <input type="text" name="choice_text[0][1]" placeholder="الخيار 2" required>
                                    <button type="button" class="remove-choice-btn" onclick="removeChoice(this)">-</button>
                                </div>
                            </div>
                            <button type="button" class="add-choice-btn" onclick="addChoice(this, 0)"><i class="fas fa-plus"></i> إضافة خيار</button>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($questions as $q_index => $question): ?>
                        <div class="question-block" data-question-index="<?php echo $q_index; ?>">
                            <span class="question-number"><?php echo $q_index + 1; ?></span>
                            <button type="button" class="delete-question-btn" onclick="removeQuestion(this)"><i class="fas fa-times"></i> حذف السؤال</button>
                            <div class="form-group">
                                <label>نص السؤال:</label>
                                <textarea name="question_text[<?php echo $q_index; ?>]" rows="3" required><?php echo htmlspecialchars($question['question_text']); ?></textarea>
                            </div>
                            <div class="form-group">
                                <label>درجة السؤال:</label>
                                <input type="number" name="max_score[<?php echo $q_index; ?>]" value="<?php echo htmlspecialchars($question['max_score']); ?>" min="1" required>
                            </div>
                            <div class="choices-group">
                                <label>خيارات الإجابة (اختر الإجابة الصحيحة):</label>
                                <div id="choices-<?php echo $q_index; ?>">
                                    <?php foreach ($question['choices'] as $c_index => $choice): ?>
                                        <div class="choice-item">
                                            <input type="radio" name="correct_choice[<?php echo $q_index; ?>]" value="<?php echo $c_index; ?>" <?php echo $choice['is_correct'] ? 'checked' : ''; ?> required>
                                            <input type="text" name="choice_text[<?php echo $q_index; ?>][<?php echo $c_index; ?>]" value="<?php echo htmlspecialchars($choice['choice_text']); ?>" placeholder="الخيار <?php echo $c_index + 1; ?>" required>
                                            <button type="button" class="remove-choice-btn" onclick="removeChoice(this)">-</button>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button type="button" class="add-choice-btn" onclick="addChoice(this, <?php echo $q_index; ?>)"><i class="fas fa-plus"></i> إضافة خيار</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="add-question-btn-container">
                <button type="button" class="add-question-btn" onclick="addQuestion()"><i class="fas fa-plus-circle"></i> إضافة سؤال جديد</button>
            </div>
            <div class="flex flex-col md:flex-row gap-4 mt-8">
                <button type="submit" class="btn-submit flex-1"><i class="fas fa-save"></i> حفظ الأسئلة</button>
                <a href="manage_recitations.php" class="btn-secondary flex-1"><i class="fas fa-arrow-alt-circle-right"></i> العودة لإدارة التسميعات</a>
            </div>
        </form>
    </div>
    <?php include 'footer.php'; ?>
</div>
<script>
    let questionIndex = <?php echo empty($questions) ? 0 : count($questions); ?>;
    function addQuestion() {
        const questionsContainer = document.getElementById('questionsContainer');
        const newQuestionBlock = document.createElement('div');
        newQuestionBlock.classList.add('question-block');
        newQuestionBlock.dataset.questionIndex = questionIndex;
        newQuestionBlock.innerHTML = `
            <span class="question-number">${questionIndex + 1}</span>
            <button type="button" class="delete-question-btn" onclick="removeQuestion(this)"><i class="fas fa-times"></i> حذف السؤال</button>
            <div class="form-group">
                <label>نص السؤال:</label>
                <textarea name="question_text[${questionIndex}]" rows="3" required></textarea>
            </div>
            <div class="form-group">
                <label>درجة السؤال:</label>
                <input type="number" name="max_score[${questionIndex}]" value="10" min="1" required>
            </div>
            <div class="choices-group">
                <label>خيارات الإجابة (اختر الإجابة الصحيحة):</label>
                <div id="choices-${questionIndex}">
                    <div class="choice-item">
                        <input type="radio" name="correct_choice[${questionIndex}]" value="0" required>
                        <input type="text" name="choice_text[${questionIndex}][0]" placeholder="الخيار 1" required>
                        <button type="button" class="remove-choice-btn" onclick="removeChoice(this)">-</button>
                    </div>
                    <div class="choice-item">
                        <input type="radio" name="correct_choice[${questionIndex}]" value="1" required>
                        <input type="text" name="choice_text[${questionIndex}][1]" placeholder="الخيار 2" required>
                        <button type="button" class="remove-choice-btn" onclick="removeChoice(this)">-</button>
                    </div>
                </div>
                <button type="button" class="add-choice-btn" onclick="addChoice(this, ${questionIndex})"><i class="fas fa-plus"></i> إضافة خيار</button>
            </div>
        `;
        questionsContainer.appendChild(newQuestionBlock);
        questionIndex++;
        updateQuestionNumbers();
    }
    function removeQuestion(button) {
        const questionBlock = button.closest('.question-block');
        if (document.querySelectorAll('.question-block').length > 1) {
            questionBlock.remove();
            updateQuestionNumbers();
        } else {
            alert('لا يمكن حذف جميع الأسئلة. يجب أن يكون هناك سؤال واحد على الأقل.');
        }
    }
    function addChoice(button, qIndex) {
        const choicesContainer = document.getElementById(`choices-${qIndex}`);
        const choiceCount = choicesContainer.children.length;
        const newChoiceItem = document.createElement('div');
        newChoiceItem.classList.add('choice-item');
        newChoiceItem.innerHTML = `
            <input type="radio" name="correct_choice[${qIndex}]" value="${choiceCount}" required>
            <input type="text" name="choice_text[${qIndex}][${choiceCount}]" placeholder="الخيار ${choiceCount + 1}" required>
            <button type="button" class="remove-choice-btn" onclick="removeChoice(this)">-</button>
        `;
        choicesContainer.appendChild(newChoiceItem);
    }
    function removeChoice(button) {
        const choiceItem = button.closest('.choice-item');
        const choicesContainer = choiceItem.parentElement;
        if (choicesContainer.children.length > 2) {
            choiceItem.remove();
            Array.from(choicesContainer.children).forEach((item, index) => {
                const radio = item.querySelector('input[type="radio"]');
                if (radio) radio.value = index;
                const textInput = item.querySelector('input[type="text"]');
                if (textInput) textInput.name = textInput.name.replace(/\[\d+\]$/, `[${index}]`);
            });
        } else {
            alert('يجب أن يكون هناك خياران على الأقل لكل سؤال.');
        }
    }
    function updateQuestionNumbers() {
        document.querySelectorAll('.question-block').forEach((block, index) => {
            const questionNumberSpan = block.querySelector('.question-number');
            if (questionNumberSpan) {
                questionNumberSpan.textContent = index + 1;
            }
            const oldIndex = parseInt(block.dataset.questionIndex);
            block.dataset.questionIndex = index;
            block.querySelectorAll('[name^="question_text["]').forEach(el => {
                el.name = `question_text[${index}]`;
            });
            block.querySelectorAll('[name^="max_score["]').forEach(el => {
                el.name = `max_score[${index}]`;
            });
            block.querySelectorAll('[name^="correct_choice["]').forEach(el => {
                el.name = `correct_choice[${index}]`;
            });
            block.querySelectorAll('[name^="choice_text[' + oldIndex + ']"]').forEach(el => {
                const choiceMatch = el.name.match(/\[\d+\]\[(\d+)\]$/);
                if (choiceMatch && choiceMatch[1]) {
                    const choiceIndex = choiceMatch[1];
                    el.name = `choice_text[${index}][${choiceIndex}]`;
                }
            });
            const choicesDiv = block.querySelector('[id^="choices-"]');
            if (choicesDiv) {
                choicesDiv.id = `choices-${index}`;
            }
            const addChoiceBtn = block.querySelector('.add-choice-btn');
            if (addChoiceBtn) {
                addChoiceBtn.setAttribute('onclick', `addChoice(this, ${index})`);
            }
        });
    }
    document.addEventListener('DOMContentLoaded', updateQuestionNumbers);
</script>
</body>
</html>