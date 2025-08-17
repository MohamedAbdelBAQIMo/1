<?php
// functions.php

// دالة لجلب معرف المستخدم الذي يتبعه السكرتير
if (!function_exists('getReportsToUserId')) {
    function getReportsToUserId($conn, $user_id) {
        $stmt = $conn->prepare("SELECT reports_to_user_id FROM users WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $reports_to_user_id = $row['reports_to_user_id'];
                $stmt->close();
                return $reports_to_user_id;
            }
            $stmt->close();
        }
        return null;
    }
}

// دالة لجلب معرف المعلم من جدول teachers المرتبط بمعرف المستخدم
if (!function_exists('getTeacherProfileIdFromUserId')) {
    function getTeacherProfileIdFromUserId($conn, $user_id) {
        if ($user_id === null) return null;
        $stmt = $conn->prepare("SELECT associated_teacher_id FROM users WHERE id = ? AND role = 'teacher'");
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $profile_id = $row['associated_teacher_id'];
                $stmt->close();
                return $profile_id;
            }
            $stmt->close();
        }
        return null;
    }
}

// دالة لحساب متوسط درجات الطالب من جدول الدرجات
if (!function_exists('calculateStudentAverageGrade')) {
    function calculateStudentAverageGrade($conn, $studentId, $startDate = null, $endDate = null) {
        $sql = "SELECT COALESCE(SUM(grade), 0) AS total_grade, COALESCE(SUM(max_grade), 0) AS total_max_grade FROM grades WHERE student_id = ?";
        $params = [$studentId];
        $types = "i";

        if ($startDate && $endDate) {
            $sql .= " AND grade_date BETWEEN ? AND ?";
            $params[] = $startDate;
            $params[] = $endDate;
            $types .= "ss";
        }

        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $bind_args = [$types];
            foreach ($params as $key => &$value) {
                $bind_args[] = &$params[$key];
            }
            call_user_func_array([$stmt, 'bind_param'], $bind_args);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $stmt->close();

            if ($row['total_max_grade'] > 0) {
                return ($row['total_grade'] / $row['total_max_grade']) * 100;
            }
        } else {
            error_log("Error in calculateStudentAverageGrade prepare: " . $conn->error);
        }
        return 0;
    }
}

// دالة لحساب إجمالي نقاط الطالب من الدرجات
if (!function_exists('calculateStudentTotalPointsFromGrades')) {
    function calculateStudentTotalPointsFromGrades($conn, $studentId) {
        $stmt = $conn->prepare("SELECT grade, max_grade FROM grades WHERE student_id = ?");
        $stmt->bind_param("i", $studentId);
        $stmt->execute();
        $result = $stmt->get_result();

        $total_awarded_points = 0;
        while ($row = $result->fetch_assoc()) {
            if ($row['max_grade'] > 0) {
                $points_from_this_grade = ($row['grade'] / $row['max_grade']) * 10;
                $total_awarded_points += $points_from_this_grade;
            }
        }
        $stmt->close();
        return round($total_awarded_points);
    }
}


// دالة لتنظيف المدخلات لمنع هجمات XSS و SQL Injection
if (!function_exists('sanitizeInput')) {
    function sanitizeInput($data) {
        global $conn;

        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = sanitizeInput($value);
            }
        } else {
            $data = trim($data);
            $data = stripslashes($data);
            $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
            if ($conn) {
                $data = mysqli_real_escape_string($conn, $data);
            }
        }
        return $data;
    }
}

// دالة لإعادة التوجيه إذا لم يكن المستخدم مسجلاً دخوله
if (!function_exists('redirectIfNotLoggedIn')) {
    function redirectIfNotLoggedIn() {
        if (!isset($_SESSION['user_id'])) {
            header("Location: login.php");
            exit();
        }
    }
}

// دوال للتحقق من أدوار المستخدم
if (!function_exists('isAdmin')) {
    function isAdmin() {
        return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
    }
}

if (!function_exists('isTeacher')) {
    function isTeacher() {
        return isset($_SESSION['role']) && $_SESSION['role'] === 'teacher';
    }
}

if (!function_exists('isSecretary')) {
    function isSecretary() {
        return isset($_SESSION['role']) && $_SESSION['role'] === 'secretary';
    }
}

// دالة لتحديد اسم الدور للعرض
if (!function_exists('getRoleName')) {
    function getRoleName($role_slug) {
        switch ($role_slug) {
            case 'admin': return 'مدير';
            case 'teacher': return 'معلم';
            case 'secretary': return 'سكرتير';
            case 'parent': return 'ولي أمر';
            case 'user': return 'مستخدم عادي';
            default: return 'غير معروف';
        }
    }
}

// الدوال الخاصة بالتنبيهات
if (!function_exists('getAlertConfiguration')) {
    function getAlertConfiguration($conn, $alert_type) {
        $stmt = $conn->prepare("SELECT threshold_value, time_period, message_template, target_role, is_active FROM alert_configurations WHERE alert_type = ? AND is_active = 1 LIMIT 1");
        if ($stmt === false) {
            error_log("Failed to prepare getAlertConfiguration: " . $conn->error);
            return false;
        }
        $stmt->bind_param("s", $alert_type);
        $stmt->execute();
        $result = $stmt->get_result();
        $config = $result->fetch_assoc();
        $stmt->close();
        return $config;
    }
}

if (!function_exists('createNotification')) {
    function createNotification($conn, $user_id, $notification_type, $message, $link_url = NULL) {
        $stmt = $conn->prepare("INSERT INTO user_notifications (user_id, notification_type, message, link_url, created_at) VALUES (?, ?, ?, ?, NOW())");
        if ($stmt === false) {
            error_log("Failed to prepare createNotification: " . $conn->error);
            return false;
        }
        $stmt->bind_param("isss", $user_id, $notification_type, $message, $link_url);
        if ($stmt->execute()) {
            return true;
        } else {
            error_log("Failed to create notification for user " . $user_id . ": " . $conn->error);
            return false;
        }
        $stmt->close();
    }
}

// دالة لتسجيل الأنشطة في قاعدة البيانات
if (!function_exists('logActivity')) {
    function logActivity($conn, $action_type, $description, $user_id = null, $ip_address = null, $user_agent = null) {
        if ($user_id === null && isset($_SESSION['user_id'])) {
            $user_id = $_SESSION['user_id'];
        }
        if ($ip_address === null) {
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
        }
        if ($user_agent === null) {
            $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'UNKNOWN';
        }

        $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("issss", $user_id, $action_type, $description, $ip_address, $user_agent);
            $stmt->execute();
            $stmt->close();
        } else {
            error_log("Failed to prepare logActivity statement: " . $conn->error);
        }
    }
}

// دالة لتحديث حالة سداد المصاريف للطالب (جديدة أو معدلة)
if (!function_exists('updateStudentFeesStatus')) {
    function updateStudentFeesStatus($conn, $student_id) {
        $stmt = $conn->prepare("SELECT total_fees, paid_fees FROM students WHERE id = ?");
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $student_data = $result->fetch_assoc();
        $stmt->close();

        if ($student_data) {
            $is_fees_paid = ($student_data['total_fees'] <= $student_data['paid_fees']) ? 1 : 0;
            $stmt_update = $conn->prepare("UPDATE students SET is_fees_paid = ? WHERE id = ?");
            $stmt_update->bind_param("ii", $is_fees_paid, $student_id);
            $stmt_update->execute();
            $stmt_update->close();
        }
    }
}

// دالة لتسجيل أو تحديث حالة حضور الطالب
if (!function_exists('markAttendanceStatus')) {
    function markAttendanceStatus($conn, $student_id, $attendance_date, $status, $session_id) {
        try {
            $stmt = $conn->prepare("
                INSERT INTO attendance (student_id, session_id, attendance_date, status) 
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE status = VALUES(status)
            ");
            if ($stmt === false) {
                throw new Exception("Failed to prepare statement: " . $conn->error);
            }
            $stmt->bind_param("iiss", $student_id, $session_id, $attendance_date, $status);
            $stmt->execute();
            $stmt->close();
            logActivity($conn, 'mark_attendance', "Updated attendance for student ID {$student_id}, session ID {$session_id} to status '{$status}'");
            return ['status' => 'success', 'message' => 'تم تحديث حالة الحضور بنجاح.'];
        } catch (Exception $e) {
            error_log("Error marking attendance: " . $e->getMessage());
            return ['status' => 'error', 'message' => "حدث خطأ في النظام أثناء تحديث الحضور: " . $e->getMessage()];
        }
    }
}

// دالة لتسجيل أو تحديث حالة الواجب
if (!function_exists('markHomeworkStatus')) {
    function markHomeworkStatus($conn, $student_id, $homework_id, $status, $notes, $points_awarded) {
        try {
            $submission_date = date('Y-m-d H:i:s');
            $stmt = $conn->prepare("
                INSERT INTO student_homework_submissions (student_id, homework_id, status, submission_date, notes, points_awarded) 
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE status = VALUES(status), submission_date = VALUES(submission_date), notes = VALUES(notes), points_awarded = VALUES(points_awarded)
            ");
            if ($stmt === false) {
                throw new Exception("Failed to prepare statement: " . $conn->error);
            }
            $stmt->bind_param("iissdi", $student_id, $homework_id, $status, $submission_date, $notes, $points_awarded);
            $stmt->execute();
            $stmt->close();
            logActivity($conn, 'mark_homework', "Updated homework status for student ID {$student_id}, homework ID {$homework_id} to status '{$status}'");
            return ['status' => 'success', 'message' => 'تم تحديث حالة الواجب بنجاح.'];
        } catch (Exception $e) {
            error_log("Error marking homework: " . $e->getMessage());
            return ['status' => 'error', 'message' => "حدث خطأ في النظام أثناء تحديث الواجب: " . $e->getMessage()];
        }
    }
}
if (!function_exists('sendSmsToParent')) {
    function sendSmsToParent($to_number, $message) {
        // يجب استبدال هذه البيانات ببيانات حسابك في Twilio
        $account_sid = 'AC90587fd88b37d4ea98ce4892a848a57b'; // Account SID الخاص بك
        $auth_token = '9014d0b64419b824ee9d322d17637401';   // Auth Token الخاص بك
        $twilio_number = '+1507200808';     // رقم هاتف Twilio الخاص بك

        require_once __DIR__ . '/twilio/src/Twilio/autoload.php';
        
        try {
            $client = new Client($account_sid, $auth_token);
            $client->messages->create(
                $to_number,
                [
                    'from' => $twilio_number,
                    'body' => $message
                ]
            );
            return ['status' => 'success', 'message' => 'تم إرسال الرسالة بنجاح.'];
        } catch (Exception $e) {
            error_log("Twilio SMS Error: " . $e->getMessage());
            return ['status' => 'error', 'message' => 'حدث خطأ في إرسال الرسالة: ' . $e->getMessage()];
        }
    }
}
if (!function_exists('updateStudentFeesStatus')) {
    function updateStudentFeesStatus($conn, $student_id, $current_payment_date = null) {
        $stmt = $conn->prepare("SELECT total_fees, paid_fees FROM students WHERE id = ?");
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $student_data = $result->fetch_assoc();
        $stmt->close();

        if ($student_data) {
            $is_fees_paid = ($student_data['total_fees'] <= $student_data['paid_fees']) ? 1 : 0;
            
            // إضافة سطر لجلب تاريخ آخر دفعة
            $last_payment_date = $current_payment_date;
            
            // Calculate next_due_date based on last payment date
            $next_due_date = null;
            if ($last_payment_date) {
                $last_payment_timestamp = strtotime($last_payment_date);
                $next_due_date = date('Y-m-d', strtotime('first day of next month', $last_payment_timestamp));
            }
            
            $update_stmt = $conn->prepare("UPDATE students SET is_fees_paid = ?, last_payment_date = ?, next_due_date = ? WHERE id = ?");
            if (!$update_stmt) {
                error_log("Error preparing updateStudentFeesStatus UPDATE statement: " . $conn->error);
                return;
            }
            $update_stmt->bind_param("isssi", $is_fees_paid, $last_payment_date, $next_due_date, $student_id);
            if (!$update_stmt->execute()) {
                error_log("Error executing updateStudentFeesStatus: " . $update_stmt->error);
            }
            $update_stmt->close();
        }
    }
}


?>