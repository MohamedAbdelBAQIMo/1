<?php
// smart_secretary_app/update_subscriptions_status.php
// هذا السكريبت يُشغل تلقائياً بواسطة Cron Job أو مهمة مجدولة.
// لا يجب أن يتم الوصول إليه مباشرة عبر المتصفح.

require_once 'db_config.php'; // تضمين ملف الاتصال بقاعدة البيانات

// تأمين السكريبت: تأكد أنه لا يمكن الوصول إليه مباشرة من الويب
// يمكنك إضافة مفتاح سري أو التحقق من IP معين إذا كان يُشغل كـ cron job
if (php_sapi_name() !== 'cli' && !isset($_GET['secret_key']) || (isset($_GET['secret_key']) && $_GET['secret_key'] !== 'YOUR_SECRET_CRON_KEY')) {
    http_response_code(403); // Forbidden
    echo "Access denied.";
    exit();
}

try {
    // 1. تحديد الاشتراكات المنتهية الصلاحية
    // ابحث عن الاشتراكات النشطة التي انتهى تاريخها
    $stmt = $conn->prepare("SELECT id, center_id, plan_id FROM center_subscriptions WHERE status = 'active' AND end_date < CURDATE()");
    $stmt->execute();
    $result = $stmt->get_result();

    $updated_subscriptions_count = 0;
    $expired_subs_details = [];

    if ($result->num_rows > 0) {
        // 2. تحديث حالة هذه الاشتراكات إلى 'expired'
        $stmt_update = $conn->prepare("UPDATE center_subscriptions SET status = 'expired' WHERE id = ?");

        while ($row = $result->fetch_assoc()) {
            $sub_id = $row['id'];
            $center_id = $row['center_id'];
            $plan_id = $row['plan_id'];

            $stmt_update->bind_param("i", $sub_id);
            if ($stmt_update->execute()) {
                $updated_subscriptions_count++;
                $expired_subs_details[] = "Subscription ID: {$sub_id} for Center ID: {$center_id} (Plan ID: {$plan_id})";
                logActivity($conn, 'subscription_expired', "Subscription ID {$sub_id} for user {$center_id} expired.");
            } else {
                error_log("Failed to update subscription ID {$sub_id} to expired: " . $stmt_update->error);
            }
        }
        $stmt_update->close();
    }
    $stmt->close();

    echo "Cron job completed: {$updated_subscriptions_count} subscriptions expired.\n";
    if (!empty($expired_subs_details)) {
        echo "Details:\n" . implode("\n", $expired_subs_details) . "\n";
    }

} catch (Exception $e) {
    error_log("Error in update_subscriptions_status.php cron job: " . $e->getMessage());
    echo "An error occurred: " . $e->getMessage() . "\n";
} finally {
    $conn->close();
}
?>