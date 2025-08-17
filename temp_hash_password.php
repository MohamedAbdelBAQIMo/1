<?php
// smart_secretary_app/temp_hash_password.php
require_once 'db_config.php'; // تضمين ملف إعدادات قاعدة البيانات الذي يحتوي على دالة hashPassword

$new_plain_password = 'YourNewSecurePassword'; // ***** غيّر هذه الكلمة إلى كلمة مرور جديدة قوية من اختيارك *****

$hashed_password = hashPassword($new_plain_password);

echo "كلمة المرور المشفرة لـ '" . htmlspecialchars($new_plain_password) . "':<br>";
echo "<strong>" . htmlspecialchars($hashed_password) . "</strong><br><br>";
echo "احفظ هذه الكلمة المشفرة لاستخدامها في الخطوة التالية. ثم احذف هذا الملف من الخادم فوراً.";

// لا تغلق الاتصال هنا لأننا لا نستخدم $conn مباشرة
// $conn->close();
?>