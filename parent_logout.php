<?php
// smart_secretary_app/parent_logout.php
session_start(); // ابدأ الجلسة للوصول إلى متغيرات الجلسة

// سجل نشاط تسجيل الخروج
require_once __DIR__ . '/db_config.php'; // لتضمين logActivity
if (isset($_SESSION['parent_phone_number'])) {
    logActivity($conn, 'parent_logout', 'ولي أمر سجل الخروج برقم: ' . $_SESSION['parent_phone_number']);
}

// قم بإزالة جميع متغيرات الجلسة الخاصة بولي الأمر
unset($_SESSION['parent_phone_number']);
unset($_SESSION['parent_linked_student_ids']);

// لتدمير الجلسة تمامًا، قم أيضاً بإلغاء تعيين ملف تعريف الارتباط الخاص بالجلسة.
// ملاحظة: هذا سيقوم بتدمير الجلسة بأكملها، بما في ذلك أي جلسات للمدير/المستخدمين العاديين
// إذا كنت تريد فصل الجلسات، ستحتاج إلى إدارة معقدة للجلسات.
// بالنسبة لهذا السيناريو البسيط، هذا كافٍ.
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// وأخيراً، قم بتدمير الجلسة
session_destroy();

// إعادة التوجيه إلى صفحة تسجيل الدخول لولي الأمر
header("Location: parent_login.php");
exit();
?>