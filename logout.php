<?php
// logout.php
session_start();

require_once 'db_config.php'; // تضمين ملف إعدادات قاعدة البيانات ووظائف المساعدة

// Get username for logging before the session is cleared (it will be cleared by logout_processing.php)
$username_for_log = isset($_SESSION['username']) ? $_SESSION['username'] : 'Unknown User';

// Set the flag for logActivity and for the logout processing page
$_SESSION['flash_message'] = ['type' => 'success', 'message' => 'تم تسجيل الخروج بنجاح.'];
$_SESSION['play_logout_sound'] = true; // This flag will be consumed by logout_processing.php

// Log user logout activity (this happens *before* redirecting to processing page)
logActivity($conn, 'user_logout', 'User ' . $username_for_log . ' logged out successfully.');

// Redirect to the intermediate processing page
header("Location: logout_processing.php");
exit();
?>