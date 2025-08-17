<?php
// export_data.php
session_start();
require_once 'db_config.php';
require_once __DIR__ . '/functions.php'; // تأكد من أن هذا المسار صحيح

// تأكد من أن هذه الدوال موجودة ومتاحة (مثلاً في functions.php)
if (!function_exists('redirectIfNotLoggedIn')) {
    function redirectIfNotLoggedIn() {
        if (!isset($_SESSION['user_id'])) {
            header("Location: login.php");
            exit();
        }
    }
}
if (!function_exists('isAdmin')) {
    function isAdmin() {
        return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
    }
}
if (!function_exists('sanitizeInput')) {
    function sanitizeInput($data) {
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data);
        return $data;
    }
}

redirectIfNotLoggedIn();

// التحقق من أن المستخدم لديه صلاحية التصدير (يمكن أن يكون المدير فقط)
if (!isAdmin()) {
    $_SESSION['message'] = "ليس لديك صلاحية لتصدير البيانات.";
    $_SESSION['message_type'] = "error";
    header("Location: index.php");
    exit();
}

$data_type = isset($_GET['type']) ? sanitizeInput($_GET['type']) : 'students';

if ($data_type === 'students') {
    // جلب بيانات الطلاب
    $sql = "SELECT s.student_code, s.name, s.gender, s.phone, s.parent_phone_number, s.address, s.total_fees, s.paid_fees, s.is_fees_paid, c.class_name 
            FROM students s
            LEFT JOIN classes c ON s.class_id = c.id
            ORDER BY s.name ASC";
    $result = $conn->query($sql);

    if ($result) {
        if ($result->num_rows > 0) {
            $filename = "students_data_" . date('Ymd_His') . ".csv";
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');

            $output = fopen('php://output', 'w');
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

            // إضافة رؤوس الأعمدة
            fputcsv($output, [
                'كود الطالب', 'اسم الطالب', 'الجنس', 'الهاتف', 'هاتف ولي الأمر', 'العنوان',
                'المصاريف الكلية', 'المبلغ المدفوع', 'حالة الدفع', 'الفصل'
            ]);

            // إضافة بيانات الطلاب
            while ($row = $result->fetch_assoc()) {
                $payment_status = $row['is_fees_paid'] ? 'تم الدفع' : 'مطلوب دفع';
                fputcsv($output, [
                    $row['student_code'],
                    $row['name'],
                    $row['gender'],
                    $row['phone'],
                    $row['parent_phone_number'],
                    $row['address'],
                    $row['total_fees'],
                    $row['paid_fees'],
                    $payment_status,
                    $row['class_name']
                ]);
            }
            fclose($output);
            $result->close();
            exit();
        } else {
            $_SESSION['message'] = "لا توجد بيانات طلاب لتصديرها.";
            $_SESSION['message_type'] = "info";
        }
    } else {
        $_SESSION['message'] = "خطأ في الاستعلام عند جلب بيانات الطلاب: " . $conn->error;
        $_SESSION['message_type'] = "error";
    }
} elseif ($data_type === 'grades') {
    // مثال على كيفية إضافة نوع بيانات آخر للتصدير (الدرجات)
    $sql = "SELECT g.id, g.exam_name, g.grade, g.max_grade, g.grade_date, s.name AS student_name, s.student_code
            FROM grades g
            LEFT JOIN students s ON g.student_id = s.id
            ORDER BY g.grade_date DESC";
    $result = $conn->query($sql);

    if ($result) {
        if ($result->num_rows > 0) {
            $filename = "grades_data_" . date('Ymd_His') . ".csv";
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');

            $output = fopen('php://output', 'w');
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

            fputcsv($output, [
                'معرّف الدرجة', 'اسم الامتحان', 'الدرجة', 'الدرجة الكلية', 'التاريخ', 'اسم الطالب', 'كود الطالب'
            ]);

            while ($row = $result->fetch_assoc()) {
                fputcsv($output, [
                    $row['id'],
                    $row['exam_name'],
                    $row['grade'],
                    $row['max_grade'],
                    $row['grade_date'],
                    $row['student_name'],
                    $row['student_code']
                ]);
            }
            fclose($output);
            $result->close();
            exit();
        } else {
            $_SESSION['message'] = "لا توجد بيانات درجات لتصديرها.";
            $_SESSION['message_type'] = "info";
        }
    } else {
        $_SESSION['message'] = "خطأ في الاستعلام عند جلب بيانات الدرجات: " . $conn->error;
        $_SESSION['message_type'] = "error";
    }
}
// يمكن إضافة المزيد من أنواع البيانات (مثل payments, attendance, etc.) بنفس الطريقة
else {
    $_SESSION['message'] = "نوع بيانات غير مدعوم للتصدير.";
    $_SESSION['message_type'] = "error";
}

// إعادة التوجيه في حالة عدم وجود بيانات أو خطأ
header("Location: reports.php");
exit();
?>