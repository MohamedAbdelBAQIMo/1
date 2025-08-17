<?php
require_once __DIR__ . '/db_config.php'; // تأكد من المسار الصحيح

header('Content-Type: application/json'); // Tell the browser the response is JSON

$response = ['success' => false, 'code' => '', 'message' => ''];

if (isset($_GET['class_id'])) {
    $class_id = (int)$_GET['class_id'];

    // 1. جلب كود الفصل (class_code) بناءً على class_id
    $class_code_prefix = '';
    try {
        $stmt_class = $conn->prepare("SELECT class_code FROM classes WHERE id = ?");
        if (!$stmt_class) {
            $response['message'] = 'خطأ في تحضير استعلام كود الفصل: ' . $conn->error;
            echo json_encode($response);
            exit();
        }
        $stmt_class->bind_param("i", $class_id);
        $stmt_class->execute();
        $result_class = $stmt_class->get_result();
        if ($result_class->num_rows == 0) {
            $response['message'] = 'لم يتم العثور على الفصل للمجموعة المحددة.';
            echo json_encode($response);
            exit();
        }
        $class_data = $result_class->fetch_assoc();
        $class_code = $class_data['class_code'];
        $stmt_class->close();

    } catch (Exception $e) {
        error_log("Error fetching class_code in get_next_student_code_number.php: " . $e->getMessage());
        $response['message'] = "خطأ في جلب كود الفصل.";
        echo json_encode($response);
        $conn->close();
        exit();
    }

    // 2. توليد الرقم التسلسلي للفصل
    // نحتاج إلى البحث عن آخر رقم تسلسلي للطلاب في نفس الفصل (بغض النظر عن السنة)
    // هذا الاستعلام يبحث عن الأكواد التي تبدأ بـ class_code مباشرة
    $like_pattern = $class_code . '%';
    $next_sequence_number = 1; // الرقم الافتراضي إذا لم يوجد طلاب سابقين

    try {
        // البحث عن أعلى رقم تسلسلي للطلاب في هذا الفصل
        // ORDER BY LENGTH(student_code) DESC, student_code DESC
        // هذا الترتيب يضمن أن "A100" يأتي بعد "A99" بشكل صحيح حتى لو كانت أطوال السلاسل مختلفة
        $stmt_sequence = $conn->prepare("SELECT student_code FROM students WHERE class_id = ? AND student_code LIKE ? ORDER BY LENGTH(student_code) DESC, student_code DESC LIMIT 1");
        if (!$stmt_sequence) {
            $response['message'] = 'خطأ في تحضير استعلام الرقم التسلسلي: ' . $conn->error;
            echo json_encode($response);
            exit();
        }
        $stmt_sequence->bind_param("is", $class_id, $like_pattern);
        $stmt_sequence->execute();
        $result_sequence = $stmt_sequence->get_result();

        if ($row_sequence = $result_sequence->fetch_assoc()) {
            $last_student_code = $row_sequence['student_code'];
            // استخراج الجزء الرقمي بعد كود الفصل (مثال: من "A015" نحصل على "015")
            $last_number_str = substr($last_student_code, strlen($class_code));
            
            // التأكد من أنه رقم قبل التحويل لتجنب الأخطاء
            if (is_numeric($last_number_str)) {
                $last_number = (int)$last_number_str;
                $next_sequence_number = $last_number + 1;
            }
        }
        $stmt_sequence->close();

        // 3. تجميع الكود الجديد
        // str_pad لضمان أن الرقم التسلسلي يحتوي على 3 خانات (مثال: 001, 012, 123)
        $new_code = $class_code . str_pad($next_sequence_number, 3, '0', STR_PAD_LEFT);

        $response['success'] = true;
        $response['code'] = $new_code;
        $response['message'] = "تم توليد الكود بنجاح: " . $new_code;

    } catch (Exception $e) {
        error_log("Error generating student code sequence in get_next_student_code_number.php: " . $e->getMessage());
        $response['message'] = "خطأ في توليد الكود التسلسلي: " . $e->getMessage();
    }

} else {
    $response['message'] = "معرف الفصل (class_id) مطلوب لتوليد الكود.";
}

echo json_encode($response);
$conn->close();
?>