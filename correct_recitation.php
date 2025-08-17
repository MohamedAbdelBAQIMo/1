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

$selected_recitation_id = isset($_POST['recitation_id']) ? sanitizeInput($_POST['recitation_id']) : (isset($_GET['recitation_id']) ? sanitizeInput($_GET['recitation_id']) : null);
$student_code = isset($_POST['student_code']) ? sanitizeInput($_POST['student_code']) : '';

$message = '';
$message_type = '';
$recitation_questions = [];
$student_info = null;
$recitation_details = null;

// --- تحديد المعلم المستهدف لعمليات الفلترة ---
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
        $_SESSION['message'] = "حسابك غير مرتبط بأي مدرس. ليس لديك صلاحية لتصحيح التسميعات.";
        $_SESSION['message_type'] = "error";
        header("Location: manage_recitations.php");
        exit();
    }
}
// ---------------------------------------------


// Fetch all recitations for the dropdown, filtered by user role
$recitations = [];
$sql_recitations_dropdown = "SELECT id, title, recitation_date FROM recitations";
$params_recitations_dropdown = [];
$types_recitations_dropdown = "";

if (!$is_admin && $target_teacher_profile_id !== null) {
    $sql_recitations_dropdown .= " WHERE teacher_id = ?";
    $params_recitations_dropdown[] = $target_teacher_profile_id;
    $types_recitations_dropdown .= "i";
} elseif (!$is_admin && $target_teacher_profile_id === null) {
    $sql_recitations_dropdown .= " WHERE 1 = 0";
}
$sql_recitations_dropdown .= " ORDER BY recitation_date DESC, title ASC";

$stmt_recitations_dropdown = $conn->prepare($sql_recitations_dropdown);
if ($stmt_recitations_dropdown) {
    if (!empty($params_recitations_dropdown)) {
        $stmt_recitations_dropdown->bind_param($types_recitations_dropdown, ...$params_recitations_dropdown);
    }
    $stmt_recitations_dropdown->execute();
    $result_recitations_dropdown = $stmt_recitations_dropdown->get_result();
    while ($row = $result_recitations_dropdown->fetch_assoc()) {
        $recitations[] = $row;
    }
    $stmt_recitations_dropdown->close();
} else {
    error_log("Error fetching recitations for dropdown: " . $conn->error);
}


// Handle form submission for loading recitation data
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'load_recitation_data') {
    if (empty($selected_recitation_id) || empty($student_code)) {
        $message = "الرجاء اختيار تسميعة وإدخال كود الطالب.";
        $message_type = "error";
    } else {
        // Fetch recitation details to check ownership
        $stmt_recitation = $conn->prepare("SELECT title, recitation_date, teacher_id FROM recitations WHERE id = ?");
        if ($stmt_recitation) {
            $stmt_recitation->bind_param("i", $selected_recitation_id);
            $stmt_recitation->execute();
            $result_recitation = $stmt_recitation->get_result();
            if ($result_recitation->num_rows > 0) {
                $recitation_details = $result_recitation->fetch_assoc();
            }
            $stmt_recitation->close();
        }

        // --- Security Check: Verify recitation ownership ---
        if (!$is_admin && ($recitation_details === null || $recitation_details['teacher_id'] !== $target_teacher_profile_id)) {
            $_SESSION['message'] = "ليس لديك صلاحية للوصول إلى هذه التسميعة.";
            $_SESSION['message_type'] = "error";
            header("Location: correct_recitation.php");
            exit();
        }
        // --- End Security Check ---

        // Fetch student data, filtered by teacher_id
        $sql_student = "SELECT id, name FROM students WHERE student_code = ?";
        $params_student = [$student_code];
        $types_student = "s";

        if (!$is_admin && $target_teacher_profile_id !== null) {
            $sql_student .= " AND teacher_id = ?";
            $params_student[] = $target_teacher_profile_id;
            $types_student .= "i";
        }
        $sql_student .= " LIMIT 1";

        $stmt_student = $conn->prepare($sql_student);
        if ($stmt_student) {
            $stmt_student->bind_param($types_student, ...$params_student);
            $stmt_student->execute();
            $result_student = $stmt_student->get_result();
            if ($result_student->num_rows > 0) {
                $student_info = $result_student->fetch_assoc();
            } else {
                $message = "لم يتم العثور على طالب بهذا الكود أو ليس لديك صلاحية الوصول إليه: " . htmlspecialchars($student_code);
                $message_type = "error";
            }
            $stmt_student->close();
        } else {
            error_log("Error preparing student lookup query: " . $conn->error);
            $message = "حدث خطأ في النظام أثناء البحث عن الطالب.";
            $message_type = "error";
        }

        // Fetch recitation questions and their choices
        if ($student_info && $recitation_details) {
            $stmt_questions_db = $conn->prepare("SELECT rq.id AS question_id, rq.question_text, rq.max_score, rc.id AS choice_id, rc.choice_text, rc.is_correct
                                             FROM recitation_questions rq
                                             LEFT JOIN recitation_choices rc ON rq.id = rc.question_id
                                             WHERE rq.recitation_id = ?
                                             ORDER BY rq.question_order ASC, rc.id ASC");
            if ($stmt_questions_db) {
                $stmt_questions_db->bind_param("i", $selected_recitation_id);
                $stmt_questions_db->execute();
                $result_questions_db = $stmt_questions_db->get_result();

                $current_question_id = null;
                while ($row = $result_questions_db->fetch_assoc()) {
                    if ($row['question_id'] !== $current_question_id) {
                        $recitation_questions[$row['question_id']] = [
                            'question_id' => $row['question_id'],
                            'question_text' => $row['question_text'],
                            'max_score' => $row['max_score'],
                            'choices' => []
                        ];
                        $current_question_id = $row['question_id'];
                    }
                    if ($row['choice_id'] !== null) {
                         $recitation_questions[$row['question_id']]['choices'][] = [
                            'choice_id' => $row['choice_id'],
                            'choice_text' => $row['choice_text'],
                            'is_correct' => $row['is_correct']
                        ];
                    }
                }
                $stmt_questions_db->close();

                if (empty($recitation_questions)) {
                    $message = "لا توجد أسئلة لهذه التسميعة. الرجاء إضافة أسئلة أولاً من صفحة إدارة التسميعات.";
                    $message_type = "info";
                }
            } else {
                error_log("Error preparing questions query: " . $conn->error);
                $message = "حدث خطأ في النظام أثناء جلب الأسئلة.";
                $message_type = "error";
            }
        }
    }
}
else if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_correction') {
    $student_id = sanitizeInput($_POST['hidden_student_id']);
    $recitation_id = sanitizeInput($_POST['hidden_recitation_id']);
    $answers = $_POST['answers'] ?? [];

    $stmt_student_code_reload = $conn->prepare("SELECT student_code FROM students WHERE id = ?");
    $stmt_student_code_reload->bind_param("i", $student_id);
    $stmt_student_code_reload->execute();
    $student_code = $stmt_student_code_reload->get_result()->fetch_assoc()['student_code'] ?? '';
    $stmt_student_code_reload->close();
    
    // Check recitation ownership
    $stmt_check_rec_owner = $conn->prepare("SELECT teacher_id FROM recitations WHERE id = ?");
    if ($stmt_check_rec_owner) {
        $stmt_check_rec_owner->bind_param("i", $recitation_id);
        $stmt_check_rec_owner->execute();
        $rec_owner_result = $stmt_check_rec_owner->get_result();
        $rec_owner_data = $rec_owner_result->fetch_assoc();
        $stmt_check_rec_owner->close();
    }
    // Check student ownership
    $stmt_check_student_owner = $conn->prepare("SELECT teacher_id FROM students WHERE id = ?");
    if ($stmt_check_student_owner) {
        $stmt_check_student_owner->bind_param("i", $student_id);
        $stmt_check_student_owner->execute();
        $student_owner_result = $stmt_check_student_owner->get_result();
        $student_owner_data = $student_owner_result->fetch_assoc();
        $stmt_check_student_owner->close();
    }

    if (!$is_admin && ($rec_owner_data['teacher_id'] !== $target_teacher_profile_id || $student_owner_data['teacher_id'] !== $target_teacher_profile_id)) {
        $_SESSION['message'] = "ليس لديك صلاحية لتصحيح هذه التسميعة لهذا الطالب.";
        $_SESSION['message_type'] = "error";
        header("Location: correct_recitation.php");
        exit();
    }
    
    if (empty($student_id) || empty($recitation_id) || empty($answers)) {
        $message = "حدث خطأ في البيانات المرسلة. الرجاء التأكد من إدخال جميع الإجابات.";
        $message_type = "error";
    } else {
        $conn->begin_transaction();
        $total_score_earned = 0;
        $max_recitation_score = 0;

        try {
            $stmt_correct_answers = $conn->prepare("SELECT rq.id AS question_id, rq.max_score, rc.id AS choice_id, rc.is_correct
                                                    FROM recitation_questions rq
                                                    JOIN recitation_choices rc ON rq.id = rc.question_id
                                                    WHERE rq.recitation_id = ?");
            $stmt_correct_answers->bind_param("i", $recitation_id);
            $stmt_correct_answers->execute();
            $result_correct_answers = $stmt_correct_answers->get_result();
            
            $correct_choices_map = [];
            $question_scores_map = [];
            while ($row = $result_correct_answers->fetch_assoc()) {
                $question_scores_map[$row['question_id']] = $row['max_score'];
                if ($row['is_correct']) {
                    $correct_choices_map[$row['question_id']] = $row['choice_id'];
                }
            }
            $stmt_correct_answers->close();

            $stmt_recitation_details = $conn->prepare("SELECT title, recitation_date FROM recitations WHERE id = ?");
            $stmt_recitation_details->bind_param("i", $recitation_id);
            $stmt_recitation_details->execute();
            $recitation_details_for_grade = $stmt_recitation_details->get_result()->fetch_assoc();
            $stmt_recitation_details->close();

            $recitation_title_for_grade = $recitation_details_for_grade['title'] ?? 'تسميعة غير معروفة';
            $recitation_grade_date = $recitation_details_for_grade['recitation_date'] ?? date('Y-m-d');

            $stmt_delete_old_answers = $conn->prepare("DELETE FROM student_recitation_answers WHERE student_id = ? AND recitation_id = ?");
            $stmt_delete_old_answers->bind_param("ii", $student_id, $recitation_id);
            $stmt_delete_old_answers->execute();
            $stmt_delete_old_answers->close();

            foreach ($answers as $question_id => $chosen_choice_id) {
                $question_id = sanitizeInput($question_id);
                $chosen_choice_id = sanitizeInput($chosen_choice_id);

                $is_correct = ($correct_choices_map[$question_id] == $chosen_choice_id) ? 1 : 0;
                $score_earned = $is_correct ? $question_scores_map[$question_id] : 0;

                $total_score_earned += $score_earned;
                $max_recitation_score += $question_scores_map[$question_id];

                $stmt_insert_answer = $conn->prepare("INSERT INTO student_recitation_answers (student_id, recitation_id, question_id, chosen_choice_id, is_correct, score_earned) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt_insert_answer->bind_param("iiiiii", $student_id, $recitation_id, $question_id, $chosen_choice_id, $is_correct, $score_earned);
                $stmt_insert_answer->execute();
                $stmt_insert_answer->close();
            }

            $grade_percentage = ($max_recitation_score > 0) ? ($total_score_earned / $max_recitation_score) * 100 : 0;
            $stmt_upsert_score = $conn->prepare("INSERT INTO student_recitation_scores (student_id, recitation_id, total_score_earned, max_recitation_score, grade_percentage)
                                                VALUES (?, ?, ?, ?, ?)
                                                ON DUPLICATE KEY UPDATE total_score_earned = VALUES(total_score_earned), max_recitation_score = VALUES(max_recitation_score), grade_percentage = VALUES(grade_percentage), submission_date = CURRENT_TIMESTAMP()");
            $stmt_upsert_score->bind_param("iiidd", $student_id, $recitation_id, $total_score_earned, $max_recitation_score, $grade_percentage);
            $stmt_upsert_score->execute();
            $stmt_upsert_score->close();

            $notes_for_grade = "درجة تسميعة: " . $recitation_title_for_grade;
            $current_timestamp = date('Y-m-d H:i:s');
            $stmt_upsert_grades = $conn->prepare("INSERT INTO grades (student_id, exam_name, grade, max_grade, grade_date, notes, recitation_id, created_at)
                                                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                                                ON DUPLICATE KEY UPDATE exam_name = VALUES(exam_name), grade = VALUES(grade), max_grade = VALUES(max_grade), grade_date = VALUES(grade_date), notes = VALUES(notes), created_at = VALUES(created_at)");
            $stmt_upsert_grades->bind_param("isidssis", $student_id, $recitation_title_for_grade, $total_score_earned, $max_recitation_score, $recitation_grade_date, $notes_for_grade, $recitation_id, $current_timestamp);
            $stmt_upsert_grades->execute();
            $stmt_upsert_grades->close();
            
            $conn->commit();
            $_SESSION['message'] = "تم تصحيح التسميعة وتسجيل درجة الطالب بنجاح! الدرجة: " . $total_score_earned . " / " . $max_recitation_score . " (" . number_format($grade_percentage, 2) . "%)";
            $_SESSION['message_type'] = "success";
            logActivity($conn, 'recitation_correction', 'Corrected recitation (ID: ' . $recitation_id . ') for student (ID: ' . $student_id . '). Score: ' . $total_score_earned . '/' . $max_recitation_score);
            
            $selected_recitation_id = null;
            $student_code = '';
            $recitation_questions = [];
            $student_info = null;
            $recitation_details = null;
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['message'] = "حدث خطأ أثناء حفظ التصحيح: " . $e->getMessage();
            $_SESSION['message_type'] = "error";
            error_log("Error saving recitation correction: " . $e->getMessage());
            logActivity($conn, 'recitation_correction_failed', 'Failed to correct recitation (ID: ' . $recitation_id . ') for student (ID: ' . $student_id . '). Error: ' . $e->getMessage());
        }
    }
}
$recitation_title = '';
if ($recitation_details && isset($recitation_details['title'])) {
    $recitation_title = $recitation_details['title'];
} else if ($selected_recitation_id) {
    $stmt_title = $conn->prepare("SELECT title FROM recitations WHERE id = ?");
    if ($stmt_title) {
        $stmt_title->bind_param("i", $selected_recitation_id);
        $stmt_title->execute();
        $result_title = $stmt_title->get_result();
        if ($result_title->num_rows > 0) {
            $recitation_title = $result_title->fetch_assoc()['title'];
        }
        $stmt_title->close();
    }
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
    <title>تصحيح التسميعات - السكرتير الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="css_local/cairo_font.css" rel="stylesheet">
    <script src="js_local/tailwind.min.js"></script>
    <link rel="stylesheet" href="css_local/fontawesome.min.css">
    <style>
        /* Base styles (similar to add_edit_recitation_questions.php for consistency) */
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
        .form-container {
            background-color: #ffffff;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
            margin-bottom: 40px;
            border: 2px solid #e0e6ed;
            transition: all 0.3s ease;
        }
        .form-container:hover {
            box-shadow: 0 15px 55px rgba(0, 0, 0, 0.22);
        }
        .form-group {
            margin-bottom: 25px;
        }
        .form-group label {
            display: block;
            margin-bottom: 12px;
            font-weight: 800;
            color: #2c3e50;
            font-size: 1.15rem;
            position: relative;
        }
        .form-group label::after {
            content: '';
            position: absolute;
            right: 0;
            bottom: 0;
            width: 30px;
            height: 3px;
            background-color: #27ae60;
            border-radius: 5px;
        }
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group select {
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
        }
        .form-group input[type="text"]:focus,
        .form-group input[type="number"]:focus,
        .form-group select:focus {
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
        .btn-secondary {
            background-color: #6c757d;
            color: white;
            border: none;
            padding: 16px 35px;
            border-radius: 12px;
            cursor: pointer;
            font-size: 1.2rem;
            font-weight: 700;
            transition: all 0.3s ease;
            box-shadow: 0 8px 25px rgba(108, 117, 125, 0.4);
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        .btn-secondary:hover {
            background-color: #5a6268;
            transform: translateY(-4px);
            box-shadow: 0 12px 35px rgba(108, 117, 125, 0.55);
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
        .recitation-form-header {
            text-align: center;
            margin-bottom: 30px;
            font-size: 1.8rem;
            color: #2c3e50;
            font-weight: 700;
            padding-bottom: 15px;
            border-bottom: 1px dashed #ccc;
        }
        .recitation-info-display {
            background-color: #eef7f9;
            border: 1px solid #d0e8ef;
            padding: 20px;
            border-radius: 15px;
            margin-bottom: 30px;
            font-size: 1.1rem;
            color: #2d6b7c;
            display: flex;
            flex-wrap: wrap;
            gap: 15px 30px;
            justify-content: center;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }
        .recitation-info-display strong {
            color: #1a4f5c;
        }
        .question-block {
            border: 1px solid #ddd;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            background-color: #fcfcfc;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }
        .question-block .question-text {
            font-weight: bold;
            font-size: 1.1rem;
            margin-bottom: 15px;
            color: #333;
            border-bottom: 1px dashed #eee;
            padding-bottom: 10px;
        }
        .question-block .choices-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .question-block .choices-list li {
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            padding: 10px 15px;
            border-radius: 8px;
            transition: background-color 0.2s ease;
            background-color: #f7f7f7;
            border: 1px solid #eee;
        }
        .question-block .choices-list li:hover {
            background-color: #eef2f6;
        }
        .question-block .choices-list input[type="radio"] {
            margin: 0;
            transform: scale(1.1);
            accent-color: #27ae60;
        }
        .question-block .choices-list label {
            flex-grow: 1;
            cursor: pointer;
            font-weight: normal;
            margin-bottom: 0;
            color: #555;
        }
        .question-block .choices-list li.correct-choice {
            background-color: #d4edda;
            border-color: #28a745;
        }
        .question-block .choices-list li.incorrect-choice {
            background-color: #f8d7da;
            border-color: #dc3545;
        }
        .initial-form .form-group {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        .initial-form .form-group label {
            flex-basis: 150px;
            margin-bottom: 0;
            text-align: left;
        }
        .initial-form .form-group label::after {
            display: none;
        }
        .initial-form .form-group select,
        .initial-form .form-group input[type="text"] {
            flex-grow: 1;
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
            <li><a href="correct_recitation.php" class="active"><i class="fas fa-check-double"></i> تصحيح التسميعات</a></li>
            
            <?php if (isAdmin()): ?>
                <li><a href="users.php"><i class="fas fa-user-shield"></i> إدارة المستخدمين</a></li>
            <?php endif; ?>
            <li><a href="logout_processing.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a></li>
        </ul>
    </div>
    <div class="main-content">
        <div class="header">
            <h1>تصحيح التسميعات</h1>
            <div class="user-info">
                <span>مرحباً، <?php echo htmlspecialchars($_SESSION['username']); ?> (<?php echo htmlspecialchars(isset($_SESSION['role']) && $_SESSION['role'] == 'admin' ? 'مدير' : 'مستخدم عادي'); ?>)</span>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> تسجيل الخروج</a>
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
            <h3 class="recitation-form-header">اختيار التسميعة والطالب</h3>
            <form action="" method="POST" class="initial-form">
                <input type="hidden" name="action" value="load_recitation_data">
                <div class="form-group">
                    <label for="recitation_select">اختر التسميعة:</label>
                    <select id="recitation_select" name="recitation_id" required>
                        <option value="">-- اختر تسميعة --</option>
                        <?php foreach ($recitations as $rec): ?>
                            <option value="<?php echo $rec['id']; ?>" <?php echo ($selected_recitation_id == $rec['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($rec['title']) . ' (' . htmlspecialchars($rec['recitation_date']) . ')'; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="student_code">كود الطالب:</label>
                    <input type="text" id="student_code" name="student_code" value="<?php echo htmlspecialchars($student_code); ?>" placeholder="أدخل كود الطالب (مثال: A001)" required>
                </div>
                <button type="submit" class="btn-submit"><i class="fas fa-search"></i> عرض أسئلة التسميعة</button>
            </form>
        </div>
        <?php if ($student_info && $recitation_details && !empty($recitation_questions)): ?>
            <div class="form-container">
                <h3 class="recitation-form-header">تصحيح تسميعة: "<?php echo htmlspecialchars($recitation_details['title']); ?>" بتاريخ: <?php echo htmlspecialchars($recitation_details['recitation_date']); ?></h3>
                <div class="recitation-info-display">
                    <span>الطالب: <strong><?php echo htmlspecialchars($student_info['name']); ?></strong></span>
                    <span>كود الطالب: <strong><?php echo htmlspecialchars($student_code); ?></strong></span>
                </div>
                <form action="" method="POST">
                    <input type="hidden" name="action" value="submit_correction">
                    <input type="hidden" name="hidden_student_id" value="<?php echo htmlspecialchars($student_info['id']); ?>">
                    <input type="hidden" name="hidden_recitation_id" value="<?php echo htmlspecialchars($selected_recitation_id); ?>">
                    <?php $q_counter = 1; ?>
                    <?php foreach ($recitation_questions as $question): ?>
                        <div class="question-block">
                            <p class="question-text">سؤال <?php echo $q_counter++; ?>: <?php echo htmlspecialchars($question['question_text']); ?> (الدرجة القصوى: <?php echo htmlspecialchars($question['max_score']); ?>)</p>
                            <ul class="choices-list">
                                <?php foreach ($question['choices'] as $c_index => $choice): ?>
                                    <li>
                                        <input type="radio"
                                               id="choice_<?php echo $question['question_id'] . '_' . $choice['choice_id']; ?>"
                                               name="answers[<?php echo $question['question_id']; ?>]"
                                               value="<?php echo htmlspecialchars($choice['choice_id']); ?>"
                                               required>
                                        <label for="choice_<?php echo $question['question_id'] . '_' . $choice['choice_id']; ?>">
                                            <?php echo htmlspecialchars($choice['choice_text']); ?>
                                        </label>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endforeach; ?>
                    <button type="submit" class="btn-submit mt-8 w-full"><i class="fas fa-check"></i> حفظ التصحيح</button>
                </form>
            </div>
        <?php elseif ($selected_recitation_id && $student_code && empty($recitation_questions) && empty($message)): ?>
            <div class="flash-message info">
                <i class="fas fa-info-circle"></i> لا توجد أسئلة لهذه التسميعة. الرجاء إضافة أسئلة لها من صفحة <a href="manage_recitations.php" class="text-blue-700 underline font-bold">إدارة التسميعات</a>.
            </div>
        <?php endif; ?>
        <?php include 'footer.php'; ?>
    </div>
</body>
</html>