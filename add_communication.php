<?php
session_start();
require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/functions.php';

redirectIfNotLoggedIn();

$is_admin = isAdmin();
$is_teacher = isTeacher();
$is_secretary = isSecretary();
$current_user_id = $_SESSION['user_id'];
$current_username = $_SESSION['username'] ?? 'غير معروف';
$student_id = null;
$student_name = '';
$student_code = '';
$search_error = '';
$form_message = '';
$form_message_type = '';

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
        $_SESSION['message'] = "حسابك غير مرتبط بأي مدرس. ليس لديك صلاحية لإضافة سجل تواصل.";
        $_SESSION['message_type'] = "error";
        header("Location: index.php");
        exit();
    }
}

if (!$is_admin && $target_teacher_profile_id === null) {
    $_SESSION['message'] = "ليس لديك صلاحية لإضافة سجل تواصل.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}


if (isset($_GET['student_id']) && is_numeric($_GET['student_id'])) {
    $student_id = (int)$_GET['student_id'];
} elseif (isset($_POST['search_student_code_form']) && !empty($_POST['search_student_code_form'])) {
    $search_code_input = sanitizeInput($_POST['search_student_code_form']);
    try {
        $sql_search = "SELECT id FROM students WHERE student_code = ?";
        $params_search = [$search_code_input];
        $types_search = "s";
        if (!$is_admin) {
            $sql_search .= " AND teacher_id = ?";
            $params_search[] = $target_teacher_profile_id;
            $types_search .= "i";
        }
        $stmt_search = $conn->prepare($sql_search);
        if ($stmt_search) {
            $bind_args_search = [$types_search];
            foreach ($params_search as $key => &$value) {
                $bind_args_search[] = &$params_search[$key];
            }
            call_user_func_array([$stmt_search, 'bind_param'], $bind_args_search);
            $stmt_search->execute();
            $result_search = $stmt_search->get_result();
            $found_student = $result_search->fetch_assoc();
            $stmt_search->close();
            if ($found_student) {
                $student_id = $found_student['id'];
            } else {
                $search_error = "لم يتم العثور على طالب بالكود: " . htmlspecialchars($search_code_input) . " أو ليس لديك صلاحية الوصول إليه.";
            }
        } else {
            error_log("Error preparing student search query in add_communication: " . $conn->error);
            $search_error = "حدث خطأ أثناء البحث عن الطالب.";
        }
    } catch (Exception $e) {
        error_log("Exception searching student by code in add_communication: " . $e->getMessage());
        $search_error = "حدث خطأ أثناء البحث عن الطالب.";
    }
}

if ($student_id) {
    try {
        $sql_student_details = "SELECT name, student_code, teacher_id FROM students WHERE id = ?";
        $params_student_details = [$student_id];
        $types_student_details = "i";
        if (!$is_admin) {
            $sql_student_details .= " AND teacher_id = ?";
            $params_student_details[] = $target_teacher_profile_id;
            $types_student_details .= "i";
        }
        $stmt_student = $conn->prepare($sql_student_details);
        if ($stmt_student) {
            $bind_args_student_details = [$types_student_details];
            foreach ($params_student_details as $key => &$value) {
                $bind_args_student_details[] = &$params_student_details[$key];
            }
            call_user_func_array([$stmt_student, 'bind_param'], $bind_args_student_details);
            $stmt_student->execute();
            $result_student = $stmt_student->get_result();
            if ($row = $result_student->fetch_assoc()) {
                $student_name = $row['name'];
                $student_code = $row['student_code'];
                if (!$is_admin && $row['teacher_id'] !== $target_teacher_profile_id) {
                    $student_id = null;
                    $search_error = "ليس لديك صلاحية للوصول إلى هذا الطالب.";
                }
            } else {
                $student_id = null;
                $search_error = "الطالب غير موجود أو ليس لديك صلاحية الوصول إليه.";
            }
            $stmt_student->close();
        } else {
            error_log("Error preparing student details query in add_communication: " . $conn->error);
            $search_error = "حدث خطأ أثناء جلب بيانات الطالب.";
        }
    } catch (Exception $e) {
        error_log("Exception fetching student details in add_communication: " . $e->getMessage());
        $search_error = "حدث خطأ أثناء جلب بيانات الطالب.";
    }
}

if ($student_id && $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_communication'])) {
    $communication_date = sanitizeInput($_POST['communication_date']);
    $communication_type = sanitizeInput($_POST['communication_type']);
    $subject = sanitizeInput($_POST['subject']);
    $summary = sanitizeInput($_POST['summary']);

    try {
        $stmt = $conn->prepare("INSERT INTO parent_communications (student_id, communication_date, communication_type, subject, summary, communicated_by, recorded_by_user_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("issssis", $student_id, $communication_date, $communication_type, $subject, $summary, $current_username, $current_user_id);
        if ($stmt->execute()) {
            $form_message = "تم إضافة سجل التواصل بنجاح.";
            $form_message_type = "success";
            logActivity($conn, 'add_parent_communication', 'Added communication for student: ' . $student_name . ' (ID: ' . $student_id . '), Subject: ' . $subject);
        } else {
            $form_message = "خطأ في إضافة سجل التواصل: " . $stmt->error;
            $form_message_type = "error";
            error_log("Error adding communication: " . $stmt->error);
        }
        $stmt->close();
    } catch (Exception $e) {
        $form_message = "حدث خطأ غير متوقع: " . $e->getMessage();
        $form_message_type = "error";
        error_log("Exception in add_communication (form submission): " . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إضافة سجل تواصل مع ولي الأمر</title>
    <link rel="stylesheet" href="css_local/tailwind.min.css">
    <link rel="stylesheet" href="css_local/all.min.css">
    <link rel="stylesheet" href="css_local/cairo_font.css">
    <style>
        body { font-family: 'Cairo', sans-serif; background-color: #f7f7f8; color: #343541; margin: 0; min-height: 100vh; display: flex; flex-direction: column; direction: rtl; text-align: right; line-height: 1.5; }
        .dark body { background-color: #343541; color: #ececf1; }
        .form-container { background-color: #ffffff; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); padding: 25px; max-width: 700px; margin: 30px auto; }
        .dark .form-container { background-color: #40414f; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: bold; margin-bottom: 8px; color: #2c3e50; }
        .dark .form-group label { color: #ececf1; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%; padding: 12px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 1rem;
            background-color: #f0f0f0; color: #343541; transition: all 0.2s;
        }
        .dark .form-group input, .dark .form-group select, .dark .form-group textarea {
            background-color: #4e4f60; color: #ececf1; border-color: #5c5d6e;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2); outline: none;
        }
        .btn-submit {
            background-color: #22c55e; color: white; padding: 12px 25px; border: none; border-radius: 8px; cursor: pointer;
            font-size: 1.1rem; font-weight: bold; transition: all 0.2s;
        }
        .btn-submit:hover { background-color: #16a34a; transform: translateY(-2px); box-shadow: 0 4px 10px rgba(34,197,94,0.3); }
        .btn-cancel {
            background-color: #9ca3af; color: white; padding: 12px 25px; border: none; border-radius: 8px; cursor: pointer;
            font-size: 1.1rem; font-weight: bold; transition: all 0.2s; margin-right: 15px;
        }
        .btn-cancel:hover { background-color: #6b7280; transform: translateY(-2px); box-shadow: 0 4px 10px rgba(156,163,175,0.3); }
        .flash-message { padding: 15px; border-radius: 8px; margin-bottom: 20px; text-align: center; font-weight: bold; }
        .flash-message.success { background-color: #d1fae5; color: #059669; }
        .flash-message.error { background-color: #fee2e2; color: #ef4444; }
    </style>
</head>
<body class="bg-gray-100 text-gray-800 dark:bg-gray-900 dark:text-gray-100">
    <div class="container mx-auto p-4">
        <h1 class="text-3xl font-extrabold text-center mb-6 text-gray-800 dark:text-gray-100">
            إضافة سجل تواصل
            <?php if ($student_id): ?>
                مع ولي أمر الطالب: <?php echo htmlspecialchars($student_name); ?> (<?php echo htmlspecialchars($student_code); ?>)
            <?php endif; ?>
        </h1>

        <?php if (!empty($form_message)): ?>
            <div class="flash-message <?php echo $form_message_type; ?>"><?php echo htmlspecialchars($form_message); ?></div>
        <?php endif; ?>

        <?php if (!$student_id): ?>
            <div class="form-container text-center">
                <h2 class="text-2xl font-bold mb-4 text-gray-700 dark:text-gray-100">تحديد الطالب</h2>
                <form action="" method="POST">
                    <div class="form-group">
                        <label for="search_student_code_form">أدخل كود الطالب:</label>
                        <input type="text" id="search_student_code_form" name="search_student_code_form" placeholder="مثال: A1001" required>
                    </div>
                    <button type="submit" class="btn-submit">تحديد الطالب</button>
                    <?php if ($search_error): ?>
                        <p class="text-red-500 text-sm mt-3"><?php echo htmlspecialchars($search_error); ?></p>
                    <?php endif; ?>
                </form>
            </div>
        <?php else: ?>
            <div class="form-container">
                <form action="add_communication.php?student_id=<?php echo $student_id; ?>" method="POST">
                    <input type="hidden" name="submit_communication" value="1">
                    <div class="form-group">
                        <label for="communication_date">تاريخ ووقت التواصل:</label>
                        <input type="datetime-local" id="communication_date" name="communication_date" value="<?php echo date('Y-m-d\TH:i'); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="communication_type">نوع التواصل:</label>
                        <select id="communication_type" name="communication_type" required>
                            <option value="">-- اختر النوع --</option>
                            <option value="هاتف">هاتف</option>
                            <option value="اجتماع">اجتماع</option>
                            <option value="رسالة نصية">رسالة نصية</option>
                            <option value="بريد إلكتروني">بريد إلكتروني</option>
                            <option value="أخرى">أخرى</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="subject">الموضوع:</label>
                        <input type="text" id="subject" name="subject" placeholder="مثال: مناقشة مستوى الطالب، غياب متكرر" required>
                    </div>

                    <div class="form-group">
                        <label for="summary">ملخص التواصل:</label>
                        <textarea id="summary" name="summary" rows="5" required
                                  class="resize-y" placeholder="مثال: تم التواصل مع ولي الأمر لمناقشة تراجع مستوى الطالب في مادة الرياضيات وتم الاتفاق على خطة دعم."></textarea>
                    </div>

                    <div class="form-group">
                        <label for="communicated_by">تم التواصل بواسطة:</label>
                        <input type="text" id="communicated_by" name="communicated_by" required
                               value="<?php echo htmlspecialchars($current_username); ?>"
                               <?php echo (!$is_admin ? 'readonly' : ''); ?>
                               placeholder="مثال: السكرتير، معلم المادة، المرشد الطلابي">
                    </div>
                    
                    <div class="flex justify-end mt-6">
                        <button type="submit" class="btn-submit">إضافة سجل التواصل</button>
                        <a href="students.php?id=<?php echo $student_id; ?>" class="btn-cancel">إلغاء والعودة</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>