<?php
// check_monthly_fees.php
// هذا السكريبت يُشغل تلقائياً بواسطة Cron Job أو مهمة مجدولة.

require_once 'db_config.php';
require_once 'functions.php'; 



try {
    // 1. جلب الطلاب الذين حان موعد دفعهم اليوم أو قبل ذلك
    $stmt = $conn->prepare("
        SELECT 
            s.id, s.name, s.student_code, s.class_id, s.next_due_date,
            c.monthly_fee, c.payment_frequency
        FROM students s
        JOIN classes c ON s.class_id = c.id
        WHERE s.next_due_date <= CURDATE() AND s.next_due_date IS NOT NULL
    ");
    if (!$stmt) {
        throw new Exception("SQL Prepare Error for fetching students: " . $conn->error);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $created_invoices_count = 0;
    
    if ($result->num_rows > 0) {
        $stmt_insert_invoice = $conn->prepare("INSERT INTO invoices (student_id, class_id, amount_due, due_date, status) VALUES (?, ?, ?, ?, 'pending')");
        $stmt_update_next_due_date = $conn->prepare("UPDATE students SET next_due_date = ? WHERE id = ?");

        // تم تصحيح الخطأ الإملائي هنا
        if (!$stmt_insert_invoice || !$stmt_update_next_due_date) {
            throw new Exception("SQL Prepare Error for creating/updating invoices: " . $conn->error);
        }

        while ($student_data = $result->fetch_assoc()) {
            $student_id = $student_data['id'];
            $class_id = $student_data['class_id'];
            $monthly_fee = $student_data['monthly_fee'];
            $payment_frequency = $student_data['payment_frequency'];

            // إنشاء الفاتورة الجديدة
            $stmt_insert_invoice->bind_param("iids", $student_id, $class_id, $monthly_fee, $student_data['next_due_date']);
            if ($stmt_insert_invoice->execute()) {
                $created_invoices_count++;
                
                // تحديث تاريخ الاستحقاق التالي للطالب لمنع تكرار الفاتورة
                $next_due_date = null;
                if ($payment_frequency == 'monthly') {
                    $next_due_date = date('Y-m-d', strtotime('+1 month', strtotime($student_data['next_due_date'])));
                } elseif ($payment_frequency == 'bi-weekly') {
                    $next_due_date = date('Y-m-d', strtotime('+2 week', strtotime($student_data['next_due_date'])));
                }

                if ($next_due_date !== null) {
                    $stmt_update_next_due_date->bind_param("si", $next_due_date, $student_id);
                    $stmt_update_next_due_date->execute();
                }
            } else {
                error_log("Failed to create invoice for student ID {$student_id}: " . $stmt_insert_invoice->error);
            }
        }
        $stmt_insert_invoice->close();
        $stmt_update_next_due_date->close();
    }
    $stmt->close();

    logActivity($conn, 'cron_job_create_invoices', "Cron job completed. {$created_invoices_count} invoices were created for students with due dates today.");

    echo "Cron job completed: {$created_invoices_count} invoices created.\n";

} catch (Exception $e) {
    error_log("Error in check_monthly_fees.php cron job: " . $e->getMessage());
    echo "An error occurred: " . $e->getMessage() . "\n";
} finally {
    $conn->close();
}
?>