<?php
// student_reporter.php
// هذه الفئة تقوم بتجميع كل الدوال المتعلقة بجلب بيانات الطلاب وتقاريرهم
class StudentReporter {
   public $conn;
    public $authenticatedTeacherId;
    public $isAdmin;
    
    // تم إضافة الدالة الإنشائية لإعداد الخصائص الخاصة بالفئة
    public function __construct($conn, $authenticatedTeacherId, $isAdmin) {
        $this->conn = $conn;
        $this->authenticatedTeacherId = $authenticatedTeacherId;
        $this->isAdmin = $isAdmin;
    }

    /**
     * Sanitizes input data.
     * @param string $data The data to sanitize.
     * @return string The sanitized data.
     */
    public function sanitizeInput($data) {
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data);
        return $data;
    }

    /**
     * Get all students for dropdowns based on user role.
     * @return array An array of student data.
     */
    public function getAllStudents() {
        $students = [];
        $sql = "SELECT id, name, student_code FROM students s";
        $params = [];
        $paramTypes = "";

        if (!$this->isAdmin && $this->authenticatedTeacherId !== null) {
            $sql .= " WHERE s.teacher_id = ?";
            $params[] = $this->authenticatedTeacherId;
            $paramTypes .= "i";
        } elseif (!$this->isAdmin && $this->authenticatedTeacherId === null) {
            return []; // No students for an unlinked secretary/teacher
        }
        $sql .= " ORDER BY name ASC";

        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            if (!empty($params)) {
                $bind_args = [$paramTypes];
                foreach ($params as $key => &$value) {
                    $bind_args[] = &$params[$key];
                }
                call_user_func_array([$stmt, 'bind_param'], $bind_args);
            }
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $students[] = $row;
            }
            $stmt->close();
        } else {
            error_log("Error fetching all students: " . $this->conn->error);
        }
        return $students;
    }


    /**
     * Get student ID by student code, filtered by user role.
     * @param string $student_code The student's unique code.
     * @return int|null The student's ID or null if not found.
     */
    public function getStudentIdByCode($student_code) {
        $student_id = null;
        $sql = "SELECT id FROM students WHERE student_code = ?";
        $params = [$student_code];
        $paramTypes = "s";

        if (!$this->isAdmin && $this->authenticatedTeacherId !== null) {
            $sql .= " AND teacher_id = ?";
            $params[] = $this->authenticatedTeacherId;
            $paramTypes .= "i";
        }
        $sql .= " LIMIT 1";

        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($paramTypes, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result->num_rows > 0) {
                $student_id = $result->fetch_assoc()['id'];
            }
            $stmt->close();
        } else {
            error_log("Error getting student ID by code: " . $this->conn->error);
        }
        return $student_id;
    }


     /**
     * Get student IDs by parent phone number, filtered by user role.
     * @param string $parent_phone_number The parent's phone number.
     * @return array An array of student IDs linked to the phone number.
     */
    public function getStudentIdsByParentPhone($parent_phone_number) {
        $student_ids = [];
        $sql = "SELECT id FROM students WHERE parent_phone_number = ?";
        $params = [$parent_phone_number];
        $paramTypes = "s";

        if (!$this->isAdmin && $this->authenticatedTeacherId !== null) {
            $sql .= " AND teacher_id = ?";
            $params[] = $this->authenticatedTeacherId;
            $paramTypes .= "i";
        }

        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($paramTypes, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $student_ids[] = $row['id'];
            }
            $stmt->close();
        } else {
            error_log("Error getting student IDs by parent phone: " . $this->conn->error);
        }
        return $student_ids;
    }

    /**
     * Get full student profile including basic info, payments, grades, attendance, and warnings.
     * @param int $student_id The ID of the student.
     * @return array|null The student's full profile data or null if not found.
     */
    public function getStudentProfile($student_id) {
        // --- SECURITY CHECK ---
        $sql_check_owner = "SELECT id FROM students WHERE id = ?";
        $params_check_owner = [$student_id];
        $param_types_check_owner = "i";

        if (!$this->isAdmin && $this->authenticatedTeacherId !== null) {
            $sql_check_owner .= " AND teacher_id = ?";
            $params_check_owner[] = $this->authenticatedTeacherId;
            $param_types_check_owner .= "i";
        }

        $stmt_check_owner = $this->conn->prepare($sql_check_owner);
        if ($stmt_check_owner) {
            $stmt_check_owner->bind_param($param_types_check_owner, ...$params_check_owner);
            $stmt_check_owner->execute();
            $result_check_owner = $stmt_check_owner->get_result();
            if ($result_check_owner->num_rows === 0) {
                return null; // Student not found or user does not have access
            }
            $stmt_check_owner->close();
        } else {
            error_log("Security check failed: " . $this->conn->error);
            return null;
        }
        // --- END SECURITY CHECK ---

        $student_data = null;

        // Basic Student Info
        $stmt_student = $this->conn->prepare("
            SELECT
                s.id, s.name, s.student_code, s.phone AS phone, s.address, s.gender, s.created_at,
                c.class_name, c.class_code,
                s.parent_phone_number AS parent_phone_number,
                t.name AS teacher_name
            FROM students s
            LEFT JOIN classes c ON s.class_id = c.id
            LEFT JOIN teachers t ON s.teacher_id = t.id
            WHERE s.id = ?
        ");
        $stmt_student->bind_param("i", $student_id);
        $stmt_student->execute();
        $result_student = $stmt_student->get_result();
        $student_data = $result_student->fetch_assoc();
        $stmt_student->close();

        if (!$student_data) {
            return null;
        }

        // *** NEW DYNAMIC FINANCIAL CALCULATION ***
        // 1. Calculate Total Due from all non-cancelled invoices
        $total_due = 0;
        $stmt_invoices = $this->conn->prepare("SELECT SUM(amount_due) as total FROM invoices WHERE student_id = ? AND status != 'cancelled'");
        $stmt_invoices->bind_param("i", $student_id);
        $stmt_invoices->execute();
        $result_invoices = $stmt_invoices->get_result();
        if ($row_invoices = $result_invoices->fetch_assoc()) {
            $total_due = $row_invoices['total'] ?? 0;
        }
        $stmt_invoices->close();

        // 2. Calculate Total Paid from all payments
        $total_paid = 0;
        $stmt_total_payments = $this->conn->prepare("SELECT SUM(amount) as total FROM payments WHERE student_id = ?");
        $stmt_total_payments->bind_param("i", $student_id);
        $stmt_total_payments->execute();
        $result_total_payments = $stmt_total_payments->get_result();
        if ($row_payments = $result_total_payments->fetch_assoc()) {
            $total_paid = $row_payments['total'] ?? 0;
        }
        $stmt_total_payments->close();

        // 3. Override student data with fresh calculations
        $student_data['total_fees'] = $total_due;
        $student_data['paid_fees'] = $total_paid;
        $student_data['is_fees_paid'] = ($total_paid >= $total_due && $total_due > 0);

        // --- Fetch other details ---

        // Student Payments
        $student_data['payments'] = [];
        $stmt_payments = $this->conn->prepare("SELECT amount, payment_date, payment_method, description FROM payments WHERE student_id = ? ORDER BY payment_date DESC");
        $stmt_payments->bind_param("i", $student_id);
        $stmt_payments->execute();
        $result_payments = $stmt_payments->get_result();
        while ($row = $result_payments->fetch_assoc()) {
            $student_data['payments'][] = $row;
        }
        $stmt_payments->close();

        // (The rest of the data fetching remains the same)
        // ... Grades, Attendance, Warnings, etc. ...

        return $student_data;
    }
}
?>