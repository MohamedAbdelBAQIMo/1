<?php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$current_user_id = $_SESSION['user_id'];
$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();

$student_id = null;
$student_data = [
    'student_code' => '',
    'name' => '',
    'phone' => '',
    'parent_phone_number' => '',
    'address' => '',
    'total_fees' => '0.00',
    'paid_fees' => '0.00',
    'last_payment_date' => null,
    'next_due_date' => null,
    'class_id' => null,
    'gender' => '',
    'teacher_id' => null
];
$form_action = 'add';
$form_message = '';
$form_message_type = '';

$target_teacher_profile_id = null;
$teacher_user_id_for_class_filter = null;

if (!$is_admin) {
    if ($is_teacher) {
        $teacher_user_id_for_class_filter = $current_user_id;
    } elseif ($is_secretary) {
        $stmt_secretary_teacher = $conn->prepare("SELECT reports_to_user_id FROM users WHERE id = ?");
        if ($stmt_secretary_teacher) {
            $stmt_secretary_teacher->bind_param("i", $current_user_id);
            $stmt_secretary_teacher->execute();
            $result_secretary_teacher = $stmt_secretary_teacher->get_result();
            if ($row = $result_secretary_teacher->fetch_assoc()) {
                $teacher_user_id_for_class_filter = $row['reports_to_user_id'];
            }
            $stmt_secretary_teacher->close();
        }
    }
    
    if ($teacher_user_id_for_class_filter !== null) {
        $stmt_get_profile_id = $conn->prepare("SELECT associated_teacher_id FROM users WHERE id = ?");
        if ($stmt_get_profile_id) {
            $stmt_get_profile_id->bind_param("i", $teacher_user_id_for_class_filter);
            $stmt_get_profile_id->execute();
            $result_get_profile_id = $stmt_get_profile_id->get_result();
            if ($row_profile = $result_get_profile_id->fetch_assoc()) {
                $target_teacher_profile_id = $row_profile['associated_teacher_id'];
            }
            $stmt_get_profile_id->close();
        }
    }
    
    if ($target_teacher_profile_id === null && !is_admin) {
        $_SESSION['message'] = "حسابك غير مرتبط بملف معلم. لا يمكنك إضافة أو تعديل الطلاب.";
        $_SESSION['message_type'] = "error";
        header("Location: students.php");
        exit();
    }
}

if ($form_action === 'add' && !$is_admin) {
    $student_data['teacher_id'] = $target_teacher_profile_id;
}

$classes = [];
try {
    $classes_sql = "SELECT id, class_name, class_code, monthly_fee FROM classes";
    $classes_params = [];
    $classes_types = "";
    if (!$is_admin && $target_teacher_profile_id !== null) {
        $classes_sql .= " WHERE teacher_id = ?";
        $classes_params[] = $target_teacher_profile_id;
        $classes_types .= "i";
    }
    $classes_sql .= " ORDER BY class_name ASC";
    $stmt_classes = $conn->prepare($classes_sql);
    if ($stmt_classes === false) {
        error_log("SQL Prepare Error (classes): " . $conn->error);
        $form_message = "An error occurred while preparing the classes query.";
        $form_message_type = "error";
    } else {
        if (!empty($classes_params)) {
            $stmt_classes->bind_param($classes_types, ...$classes_params);
        }
        $stmt_classes->execute();
        $classes_result = $stmt_classes->get_result();
        while ($row = $classes_result->fetch_assoc()) {
            $classes[] = $row;
        }
        $stmt_classes->close();
    }
} catch (Exception $e) {
    error_log("Error fetching classes for add_edit_student: " . $e->getMessage());
    $form_message = "An error occurred while fetching classes.";
    $form_message_type = "error";
}

$teachers_list = [];
if ($is_admin) {
    try {
        $stmt_teachers = $conn->prepare("SELECT id, name FROM teachers ORDER BY name ASC");
        if ($stmt_teachers === false) {
            error_log("SQL Prepare Error (teachers): " . $conn->error);
            $form_message = "An error occurred while preparing the teachers query.";
            $form_message_type = "error";
        } else {
            $stmt_teachers->execute();
            $result_teachers = $stmt_teachers->get_result();
            while ($row = $result_teachers->fetch_assoc()) {
                $teachers_list[] = $row;
            }
            $stmt_teachers->close();
        }
    } catch (Exception $e) {
        error_log("Error fetching teachers for add_edit_student: " . $e->getMessage());
        $form_message = "An error occurred while fetching the list of teachers.";
        $form_message_type = "error";
    }
}

if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $student_id = (int)$_GET['id'];
    $form_action = 'edit';
    try {
        $stmt = $conn->prepare("SELECT student_code, name, phone, parent_phone_number, address, total_fees, paid_fees, last_payment_date, next_due_date, class_id, gender, teacher_id FROM students WHERE id = ?");
        if ($stmt === false) {
            error_log("SQL Prepare Error (edit_fetch): " . $conn->error);
            $_SESSION['message'] = "An error occurred while preparing to fetch student data.";
            $_SESSION['message_type'] = "error";
            header("Location: students.php");
            exit();
        }
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $fetched_data = $result->fetch_assoc();
        $stmt->close();
        if (!$fetched_data) {
            $_SESSION['message'] = "Student not found.";
            $_SESSION['message_type'] = "error";
            header("Location: students.php");
            exit();
        }
        if (!$is_admin && $fetched_data['teacher_id'] !== $target_teacher_profile_id) {
            $_SESSION['message'] = "You do not have permission to edit this student's data.";
            $_SESSION['message_type'] = "error";
            header("Location: students.php");
            exit();
        }
        $student_data = $fetched_data;
    } catch (Exception $e) {
        error_log("Error fetching student for edit: " . $e->getMessage());
        $_SESSION['message'] = "An error occurred while fetching student data for editing.";
        $_SESSION['message_type'] = "error";
        header("Location: students.php");
        exit();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $student_code = sanitizeInput($_POST['student_code'] ?? '');
    if ($form_action == 'add' && isset($_POST['student_code_generated'])) {
        $student_code = sanitizeInput($_POST['student_code_generated'] ?? '');
    }
    $name = sanitizeInput($_POST['name'] ?? '');
    $phone = sanitizeInput($_POST['phone'] ?? '');
    $parent_phone_number = sanitizeInput($_POST['parent_phone_number'] ?? '');
    $address = sanitizeInput($_POST['address'] ?? '');
    $total_fees = floatval(sanitizeInput($_POST['total_fees'] ?? '0.00'));
    $paid_fees = floatval(sanitizeInput($_POST['paid_fees'] ?? '0.00'));
    $last_payment_date = !empty($_POST['last_payment_date']) ? sanitizeInput($_POST['last_payment_date']) : NULL;
    $next_due_date = !empty($_POST['next_due_date']) ? sanitizeInput($_POST['next_due_date']) : NULL;
    $class_id = (!empty($_POST['class_id'])) ? intval($_POST['class_id']) : NULL;
    $gender = sanitizeInput($_POST['gender'] ?? '');
    
    $teacher_for_student = $is_admin ? (!empty($_POST['teacher_id']) ? intval($_POST['teacher_id']) : NULL) : $target_teacher_profile_id;
    
    if (empty($name) || empty($student_code) || empty($gender) || $total_fees < 0 || $teacher_for_student === null) {
        $form_message = "Please fill in all required fields and ensure data validity (Name, Code, Gender, Fees, and Teacher).";
        $form_message_type = "error";
    }

    if (empty($form_message) && $form_action == 'add' && isSecretary()) {
        $max_students_allowed_for_secretary = -1;
        $plan_id_for_teacher = null;
        $user_id_for_teacher_profile = null;
        $stmt_get_user_id_from_teacher = $conn->prepare("SELECT id FROM users WHERE associated_teacher_id = ? AND role = 'teacher' LIMIT 1");
        if ($stmt_get_user_id_from_teacher) {
            $stmt_get_user_id_from_teacher->bind_param("i", $target_teacher_profile_id);
            $stmt_get_user_id_from_teacher->execute();
            $result_get_user_id_from_teacher = $stmt_get_user_id_from_teacher->get_result();
            if ($row_user_id = $result_get_user_id_from_teacher->fetch_assoc()) {
                $user_id_for_teacher_profile = $row_user_id['id'];
            }
            $stmt_get_user_id_from_teacher->close();
        }
        if ($user_id_for_teacher_profile !== null) {
            $stmt_teacher_plan = $conn->prepare("SELECT sp.max_students_for_secretary FROM center_subscriptions cs JOIN subscription_plans sp ON cs.plan_id = sp.id WHERE cs.center_id = ? AND cs.status = 'active' ORDER BY cs.end_date DESC LIMIT 1");
            if ($stmt_teacher_plan) {
                $stmt_teacher_plan->bind_param("i", $user_id_for_teacher_profile);
                $stmt_teacher_plan->execute();
                $result_plan_limit = $stmt_teacher_plan->get_result();
                if ($row_limit = $result_plan_limit->fetch_assoc()) {
                    $max_students_allowed_for_secretary = $row_limit['max_students_for_secretary'];
                }
                $stmt_teacher_plan->close();
            }
        }
        $current_students_count_for_teacher = 0;
        $stmt_count = $conn->prepare("SELECT COUNT(*) AS total_students FROM students WHERE teacher_id = ?");
        if ($stmt_count) {
            $stmt_count->bind_param("i", $target_teacher_profile_id);
            $stmt_count->execute();
            $result_count = $stmt_count->get_result();
            $row_count = $result_count->fetch_assoc();
            $current_students_count_for_teacher = $row_count['total_students'];
            $stmt_count->close();
        }
        if ($max_students_allowed_for_secretary != -1 && $current_students_count_for_teacher >= $max_students_allowed_for_secretary) {
            $form_message = "Cannot add student. The number of registered students for the associated teacher has reached the maximum allowed in the plan ({$max_students_allowed_for_secretary}).";
            $form_message_type = "error";
        }
    }

    if ($form_action == 'add') {
        // Updated check for duplicate student code, now also checks for teacher_id to allow codes to be reused by different teachers
        $stmt_check_code = $conn->prepare("SELECT id FROM students WHERE student_code = ? AND teacher_id = ?");
        $stmt_check_code->bind_param("si", $student_code, $teacher_for_student);
        $stmt_check_code->execute();
        $stmt_check_code->store_result();
        if ($stmt_check_code->num_rows > 0) {
            $form_message = "Student code already exists for this teacher. Please use another code or check the list.";
            $form_message_type = "error";
        }
        $stmt_check_code->close();
    }

    if (empty($form_message)) {
        try {
            if ($form_action == 'add') {
                $sql_insert = "INSERT INTO students (student_code, name, phone, parent_phone_number, address, total_fees, paid_fees, is_fees_paid, last_payment_date, next_due_date, class_id, gender, teacher_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = $conn->prepare($sql_insert);
                if ($stmt === false) {
                    error_log("SQL Prepare Error (add): " . $conn->error);
                    $form_message = "An error occurred while preparing the add query.";
                    $form_message_type = "error";
                } else {
                    $is_fees_paid = ($total_fees > 0 && $paid_fees >= $total_fees) ? 1 : 0;
                    $stmt->bind_param("ssssssddssisi", $student_code, $name, $phone, $parent_phone_number, $address, $total_fees, $paid_fees, $is_fees_paid, $last_payment_date, $next_due_date, $class_id, $gender, $teacher_for_student);
                    if ($stmt->execute()) {
                        $_SESSION['message'] = "Student added successfully.";
                        $_SESSION['message_type'] = "success";
                        logActivity($conn, 'add_student', 'Added new student: ' . $name . ' (Code: ' . $student_code . ') by user ' . $_SESSION['username']);
                        header("Location: students.php");
                        exit();
                    } else {
                        $form_message = "Error adding student: " . $stmt->error;
                        $form_message_type = "error";
                        error_log("Error in add_edit_student (DB execute - add): " . $stmt->error);
                    }
                    $stmt->close();
                }
            } else {
                $sql_update = "UPDATE students SET student_code = ?, name = ?, phone = ?, parent_phone_number = ?, address = ?, total_fees = ?, paid_fees = ?, is_fees_paid = ?, last_payment_date = ?, next_due_date = ?, class_id = ?, gender = ?, teacher_id = ? WHERE id = ?";
                $stmt = $conn->prepare($sql_update);
                if ($stmt === false) {
                    error_log("SQL Prepare Error (edit): " . $conn->error);
                    $form_message = "An error occurred while preparing the update query.";
                    $form_message_type = "error";
                } else {
                    $is_fees_paid = ($total_fees > 0 && $paid_fees >= $total_fees) ? 1 : 0;
                    $stmt->bind_param("ssssssddssisii", $student_code, $name, $phone, $parent_phone_number, $address, $total_fees, $paid_fees, $is_fees_paid, $last_payment_date, $next_due_date, $class_id, $gender, $teacher_for_student, $student_id);
                    if ($stmt->execute()) {
                        $_SESSION['message'] = "Student updated successfully.";
                        $_SESSION['message_type'] = "success";
                        logActivity($conn, 'edit_student', 'Edited student: ' . $name . ' (ID: ' . $student_id . ') by user ' . $_SESSION['username']);
                        updateStudentFeesStatus($conn, $student_id);
                        header("Location: students.php");
                        exit();
                    } else {
                        $form_message = "Error updating student: " . $stmt->error;
                        $form_message_type = "error";
                        error_log("Error in add_edit_student (DB execute - edit): " . $stmt->error);
                    }
                    $stmt->close();
                }
            }
        } catch (Exception $e) {
            $form_message = "An unexpected error occurred: " . $e->getMessage();
            $form_message_type = "error";
            error_log("Exception in add_edit_student (PHP logic): " . $e->getMessage());
        }
    }
    $student_data['student_code'] = $student_code;
    $student_data['name'] = $name;
    $student_data['phone'] = $phone;
    $student_data['parent_phone_number'] = $parent_phone_number;
    $student_data['address'] = $address;
    $student_data['total_fees'] = $total_fees;
    $student_data['paid_fees'] = $paid_fees;
    $student_data['last_payment_date'] = $last_payment_date;
    $student_data['next_due_date'] = $next_due_date;
    $student_data['class_id'] = $class_id;
    $student_data['gender'] = $gender;
    $student_data['teacher_id'] = $teacher_for_student;
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo ($form_action == 'add' ? 'إضافة' : 'تعديل'); ?> طالب</title>
     <link rel="stylesheet" href="css_local/tailwind.min.css">
    <link rel="stylesheet" href="css_local/all.min.css">
    <link rel="stylesheet" href="css_local/cairo_font.css">
    <style>
        /* Base styles and general layout */
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #eef2f6;
            margin: 0;
            display: flex;
            flex-direction: column;
            direction: rtl;
            text-align: right;
            color: #2c3e50;
            min-height: 100vh;
            line-height: 1.6;
        }
        .container {
            flex-grow: 1;
            padding: 1rem;
            max-width: 960px;
            margin-left: auto;
            margin-right: auto;
        }
        .form-container {
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
            padding: 25px;
            max-width: 700px;
            margin: 30px auto;
        }
        .dark .form-container {
            background-color: #40414f;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
            color: #2c3e50;
        }
        .dark .form-group label {
            color: #ececf1;
        }
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 1rem;
            background-color: #f0f0f0;
            color: #343541;
            transition: all 0.2s;
        }
        .dark .form-group input,
        .dark .form-group select,
        .dark .form-group textarea {
            background-color: #4e4f60;
            color: #ececf1;
            border-color: #5c5d6e;
        }
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
            outline: none;
        }
        .gender-options {
            display: flex;
            gap: 20px;
            margin-top: 10px;
        }
        .gender-option {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
        }
        .gender-option input[type="radio"] {
            -webkit-appearance: none;
            -moz-appearance: none;
            appearance: none;
            width: 20px;
            height: 20px;
            border: 2px solid #3b82f6;
            border-radius: 50%;
            outline: none;
            position: relative;
            transition: all 0.2s;
        }
        .gender-option input[type="radio"]:checked {
            background-color: #3b82f6;
            border-color: #3b82f6;
        }
        .gender-option input[type="radio"]:checked::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background-color: white;
        }
        .dark .gender-option input[type="radio"] { border-color: #60a5fa; }
        .dark .gender-option input[type="radio"]:checked { background-color: #60a5fa; border-color: #60a5fa; }
        .form-actions {
            display: flex;
            justify-content: flex-end;
            margin-top: 30px;
        }
        .btn-submit {
            background-color: #22c55e;
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1.1rem;
            font-weight: bold;
            transition: all 0.2s;
        }
        .btn-submit:hover {
            background-color: #16a34a;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(34,197,94,0.3);
        }
        .btn-cancel {
            background-color: #9ca3af;
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1.1rem;
            font-weight: bold;
            transition: all 0.2s;
            margin-right: 15px;
        }
        .btn-cancel:hover {
            background-color: #6b7280;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(156,163,175,0.3);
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
            color: #059669;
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
    <div class="container mx-auto p-4">
        <h1 class="text-3xl font-extrabold text-center mb-6 text-gray-800 dark:text-gray-100">
            <?php echo ($form_action == 'add' ? 'إضافة طالب جديد' : 'تعديل بيانات الطالب: ' . htmlspecialchars($student_data['name'])); ?>
        </h1>
        <?php if (!empty($form_message)): ?>
            <div class="flash-message <?php echo $form_message_type; ?>"><?php echo htmlspecialchars($form_message); ?></div>
        <?php endif; ?>
        <div class="form-container">
            <form action="add_edit_student.php<?php echo ($form_action == 'edit' ? '?id=' . htmlspecialchars($student_id) : ''); ?>" method="POST">
                <div class="form-group">
                    <label for="name">اسم الطالب:</label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($student_data['name'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label>الجنس:</label>
                    <div class="gender-options">
                        <label class="gender-option">
                            <input type="radio" name="gender" value="ذكر" <?php echo (isset($student_data['gender']) && $student_data['gender'] == 'ذكر') ? 'checked' : ''; ?> required>
                            <span>ذكر</span>
                        </label>
                        <label class="gender-option">
                            <input type="radio" name="gender" value="أنثى" <?php echo (isset($student_data['gender']) && $student_data['gender'] == 'أنثى') ? 'checked' : ''; ?> required>
                            <span>أنثى</span>
                        </label>
                    </div>
                </div>
                <?php if (isAdmin()): ?>
                <div class="form-group">
                    <label for="teacher_id">المدرس المسؤول:</label>
                    <select id="teacher_id" name="teacher_id" required>
                        <option value="">-- اختر مدرسًا --</option>
                        <?php foreach ($teachers_list as $teacher): ?>
                            <option value="<?php echo htmlspecialchars($teacher['id']); ?>"
                                <?php echo (isset($student_data['teacher_id']) && $student_data['teacher_id'] == $teacher['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($teacher['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php else: ?>
                    <div class="form-group">
                        <label for="teacher_name_display">المدرس المسؤول:</label>
                        <?php
                            $teacher_name_display = 'غير محدد';
                            if ($target_teacher_profile_id !== null) {
                                $stmt_get_teacher_name = $conn->prepare("SELECT name FROM teachers WHERE id = ?");
                                if ($stmt_get_teacher_name) {
                                    $stmt_get_teacher_name->bind_param("i", $target_teacher_profile_id);
                                    $stmt_get_teacher_name->execute();
                                    $result_get_teacher_name = $stmt_get_teacher_name->get_result();
                                    if ($row = $result_get_teacher_name->fetch_assoc()) {
                                        $teacher_name_display = $row['name'];
                                    }
                                    $stmt_get_teacher_name->close();
                                } else {
                                    error_log("SQL Prepare Error (teacher_name_display): " . $conn->error);
                                }
                            }
                            echo htmlspecialchars($teacher_name_display);
                        ?>
                        <input type="hidden" name="teacher_id" value="<?php echo htmlspecialchars($target_teacher_profile_id); ?>">
                    </div>
                <?php endif; ?>
                <div class="form-group">
                    <label for="student_code">كود الطالب:</label>
                    <input type="text" id="student_code" name="student_code"
                           value="<?php echo htmlspecialchars($student_data['student_code'] ?? ''); ?>"
                           <?php echo ($form_action == 'add' ? 'readonly' : ''); ?> required>
                    <?php if ($form_action == 'add'): ?>
                        <input type="hidden" id="student_code_generated" name="student_code_generated" value="">
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="class_id">المجموعة / الفصل:</label>
                    <select id="class_id" name="class_id">
                        <option value="">-- اختر مجموعة --</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo htmlspecialchars($class['id']); ?>"
                                <?php echo (isset($student_data['class_id']) && $student_data['class_id'] == $class['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($class['class_name'] . ' (' . $class['class_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="phone">رقم هاتف الطالب:</label>
                    <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($student_data['phone'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="parent_phone_number">رقم هاتف ولي الأمر:</label>
                    <input type="text" id="parent_phone_number" name="parent_phone_number" value="<?php echo htmlspecialchars($student_data['parent_phone_number'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="address">العنوان:</label>
                    <textarea id="address" name="address" rows="3" class="resize-y"><?php echo htmlspecialchars($student_data['address'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label for="total_fees">إجمالي المصاريف الكلية:</label>
                    <input type="number" step="0.01" id="total_fees" name="total_fees" value="<?php echo htmlspecialchars($student_data['total_fees'] ?? '0.00'); ?>" required>
                </div>
                <div class="form-group">
                    <label for="paid_fees">المبلغ المدفوع حتى الآن:</label>
                    <input type="number" step="0.01" id="paid_fees" name="paid_fees" value="<?php echo htmlspecialchars($student_data['paid_fees'] ?? '0.00'); ?>">
                </div>
                <div class="form-group">
                    <label for="last_payment_date">تاريخ آخر دفعة:</label>
                    <input type="date" id="last_payment_date" name="last_payment_date" value="<?php echo htmlspecialchars($student_data['last_payment_date'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="next_due_date">تاريخ استحقاق الدفعة القادمة:</label>
                    <input type="date" id="next_due_date" name="next_due_date" value="<?php echo htmlspecialchars($student_data['next_due_date'] ?? ''); ?>">
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn-submit"><?php echo ($form_action == 'add' ? 'إضافة الطالب' : 'تعديل الطالب'); ?></button>
                    <a href="students.php" class="btn-cancel">إلغاء والعودة</a>
                </div>
            </form>
        </div>
    </div>
    <script src="js_local/jquery.min.js"></script>
    <script>
        $(document).ready(function() {
            function generateStudentCode() {
                const classId = $('#class_id').val();
                if (classId) {
                    $.ajax({
                        url: 'get_next_student_code_number.php',
                        method: 'GET',
                        data: { class_id: classId },
                        dataType: 'json',
                        success: function(response) {
                            if (response.success) {
                                $('#student_code').val(response.code);
                                $('#student_code_generated').val(response.code);
                            } else {
                                alert('Error generating code: ' + response.message);
                                $('#student_code').val('');
                                $('#student_code_generated').val('');
                            }
                        },
                        error: function() {
                            alert('Error connecting to server to generate code.');
                            $('#student_code').val('');
                            $('#student_code_generated').val('');
                        }
                    });
                } else {
                    $('#student_code').val('');
                    $('#student_code_generated').val('');
                }
            }
            
            // Function to fetch monthly fee and populate total_fees field
            function fetchMonthlyFee() {
                const classId = $('#class_id').val();
                if (classId) {
                    $.ajax({
                        url: 'get_class_fee.php',
                        method: 'GET',
                        data: { class_id: classId },
                        dataType: 'json',
                        success: function(response) {
                            if (response.success) {
                                $('#total_fees').val(response.monthly_fee);
                            } else {
                                $('#total_fees').val('0.00');
                                console.error('Error fetching monthly fee: ' + response.message);
                            }
                        },
                        error: function() {
                            $('#total_fees').val('0.00');
                            console.error('Error connecting to server to fetch monthly fee.');
                        }
                    });
                } else {
                    $('#total_fees').val('0.00');
                }
            }

            <?php if ($form_action == 'add'): ?>
                $('#class_id').on('change', function() {
                    generateStudentCode();
                    fetchMonthlyFee(); // Call new function on class change
                });
                if ($('#class_id').val()) {
                    generateStudentCode();
                    fetchMonthlyFee();
                }
            <?php else: ?>
                // In edit mode, only fetch the monthly fee when the class is loaded
                fetchMonthlyFee(); 
            <?php endif; ?>
        });
    </script>
</body>
</html>