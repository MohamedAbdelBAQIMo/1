<?php
session_start();
require_once __DIR__ . '/db_config.php'; // تأكد من أن هذا المسار صحيح لملف الاتصال بقاعدة البيانات

header('Content-Type: application/json');

// تحقق من تسجيل الدخول
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'غير مصرح لك بالوصول. يرجى تسجيل الدخول.']);
    exit();
}

$response = ['status' => 'error', 'message' => 'حدث خطأ غير معروف.'];

if (isset($_POST['query']) && !empty($_POST['query'])) {
    $user_query = trim($_POST['query']);
    $lower_query = mb_strtolower($user_query, 'UTF-8');

    // DEBUG: سجل استعلام المستخدم
    error_log("AI_QUERY_DEBUG: User query: " . $user_query);
    error_log("AI_QUERY_DEBUG: Lowercase query: " . $lower_query);

    $found_answer = false;
    $action_taken = false;

    // 1. جلب جميع الأوامر من قاعدة البيانات وفصلها حسب النوع
    $execute_commands = [];
    $navigate_commands = [];
    $faqs_data = [];

    try {
        $stmt_ai = $conn->prepare("SELECT command_keywords, action_type, target_page, function_name, expected_params, response_template FROM ai_commands ORDER BY id ASC"); // تم إضافة ORDER BY id ASC لضمان ترتيب ثابت
        $stmt_ai->execute();
        $result_ai = $stmt_ai->get_result();
        while ($row = $result_ai->fetch_assoc()) {
            if ($row['action_type'] === 'execute') {
                $execute_commands[] = $row;
            } else if ($row['action_type'] === 'navigate') {
                $navigate_commands[] = $row;
            }
        }
        $stmt_ai->close();

        $stmt_faq = $conn->prepare("SELECT question_keywords, answer_text FROM faqs ORDER BY id ASC"); // تم إضافة ORDER BY id ASC
        $stmt_faq->execute();
        $result_faq = $stmt_faq->get_result();
        while ($row = $result_faq->fetch_assoc()) {
            $faqs_data[] = $row;
        }
        $stmt_faq->close();

        // DEBUG: سجل الأوامر المفصولة
        error_log("AI_QUERY_DEBUG: Execute commands fetched: " . json_encode($execute_commands));
        error_log("AI_QUERY_DEBUG: Navigate commands fetched: " . json_encode($navigate_commands));

    } catch (Exception $e) {
        error_log("AI_QUERY_ERROR: Error fetching commands or FAQs: " . $e->getMessage());
        $response = ['status' => 'error', 'message' => 'حدث خطأ في جلب قائمة الأوامر أو الأسئلة الشائعة.'];
        echo json_encode($response);
        exit();
    }

    // 2. معالجة الأوامر بنوع "execute" أولاً (الأولوية القصوى)
    foreach ($execute_commands as $command) {
        $keywords_array = array_map('trim', explode(',', mb_strtolower($command['command_keywords'], 'UTF-8')));
        
        foreach ($keywords_array as $keyword) {
            if (!empty($keyword) && mb_strpos($lower_query, $keyword) !== false) {
                // DEBUG: سجل تطابق أمر التنفيذ
                error_log("AI_QUERY_DEBUG: Matched EXECUTE command keyword: " . $keyword . " for command: " . json_encode($command));

                // تم العثور على تطابق لأمر تنفيذ
                if ($command['function_name'] === 'recordPaymentForStudent') {
                    $student_code = null;
                    $amount = null;
                    $description = "";

                    if (preg_match('/(كود|طالب)\s*([a-zA-Z0-9]+)/u', $user_query, $student_matches)) {
                        $student_code = $student_matches[2];
                    }
                    if (preg_match('/مبلغ\s*(\d+(\.\d+)?)/u', $user_query, $amount_matches) ||
                        preg_match('/(\d+(\.\d+)?)\s*(مبلغ|جنيه|دولار)/u', $user_query, $amount_matches)) {
                        $amount = (float)$amount_matches[1];
                    } else if (preg_match('/سجل دفعة\s*(\d+(\.\d+)?)/u', $user_query, $amount_matches)) {
                        $amount = (float)$amount_matches[1];
                    }

                    $description_keywords = ['بوصف', 'وصف', 'لأجل', 'عن'];
                    $description_pattern = '/(?:' . implode('|', array_map('preg_quote', $description_keywords)) . ')\s*(.+)/u';
                    if (preg_match($description_pattern, $user_query, $desc_matches)) {
                        $description = trim($desc_matches[1]);
                    } else {
                        $temp_query = $user_query;
                        foreach ($keywords_array as $k) {
                            $temp_query = preg_replace('/' . preg_quote($k) . '/u', '', $temp_query);
                        }
                        if ($student_code) $temp_query = preg_replace('/(كود|طالب)\s*' . preg_quote($student_code) . '/u', '', $temp_query);
                        if ($amount !== null) $temp_query = preg_replace('/' . preg_quote($amount) . '\s*(مبلغ|جنيه|دولار)?/u', '', $temp_query);
                        
                        $temp_query = trim($temp_query);
                        if (!empty($temp_query)) {
                            $description = $temp_query;
                        }
                    }

                    error_log("AI_QUERY_DEBUG: Extracted parameters for recordPayment - Student Code: " . $student_code . ", Amount: " . $amount . ", Description: " . $description);

                    if ($student_code && $amount !== null) {
                        $execute_result = recordPaymentForStudent($conn, $student_code, $amount, $description);
                        $response = $execute_result;
                        $action_taken = true;
                        $found_answer = true;
                    } else {
                        $response = ['status' => 'error', 'message' => 'عذراً، لم أتمكن من استخراج كود الطالب أو المبلغ من أمرك لتسجيل الدفعة. يرجى التأكد من أن الأمر يحتوي على "كود الطالب" أو "الطالب" متبوعاً بكود الطالب، و "مبلغ" متبوعاً بالمبلغ. مثال: "سجل دفعة للطالب A1001 بمبلغ 500".'];
                        $action_taken = true;
                        $found_answer = true;
                    }
                }
                // ** منطق جديد لأمر تسجيل الحضور **
                else if ($command['function_name'] === 'recordStudentAttendance') {
                    $student_code = null;
                    $status = null;
                    $notes = "";

                    if (preg_match('/(كود|طالب)\s*([a-zA-Z0-9]+)/u', $user_query, $student_matches)) {
                        $student_code = $student_matches[2];
                    }

                    $status_keywords = [
                        'حاضر' => 'present',
                        'موجود' => 'present',
                        'غائب' => 'absent',
                        'متغيب' => 'absent',
                        'متأخر' => 'late',
                        'تأخير' => 'late'
                    ];
                    foreach ($status_keywords as $k => $s) {
                        if (mb_strpos($lower_query, mb_strtolower($k, 'UTF-8')) !== false) {
                            $status = $s;
                            break;
                        }
                    }

                    $notes_keywords = ['ملاحظات', 'بملاحظة', 'ملاحظة', 'وصف'];
                    $notes_pattern = '/(?:' . implode('|', array_map('preg_quote', $notes_keywords)) . ')\s*(.+)/u';
                    if (preg_match($notes_pattern, $user_query, $notes_matches)) {
                        $notes = trim($notes_matches[1]);
                    }

                    error_log("AI_QUERY_DEBUG: Extracted parameters for recordAttendance - Student Code: " . $student_code . ", Status: " . $status . ", Notes: " . $notes);

                    if ($student_code && $status) {
                        $execute_result = recordStudentAttendance($conn, $student_code, $status, null, $notes); // null for session_id for now
                        $response = $execute_result;
                        $action_taken = true;
                        $found_answer = true;
                    } else {
                        $response = ['status' => 'error', 'message' => 'عذراً، لم أتمكن من استخراج كود الطالب أو حالة الحضور من أمرك لتسجيل الحضور. يرجى التأكد من أن الأمر يحتوي على "كود الطالب" أو "الطالب" متبوعاً بكود الطالب، و "حاضر", "غائب", أو "متأخر". مثال: "سجل حضور الطالب A1001 غائب".'];
                        $action_taken = true;
                        $found_answer = true;
                    }
                }
                // ** منطق جديد لأمر إضافة مصروف **
                else if ($command['function_name'] === 'addExpense') {
                    $amount = null;
                    $description = "";

                    // استخراج المبلغ
                    if (preg_match('/مبلغ\s*(\d+(\.\d+)?)/u', $user_query, $amount_matches) ||
                        preg_match('/(\d+(\.\d+)?)\s*(مبلغ|جنيه|دولار)/u', $user_query, $amount_matches)) {
                        $amount = (float)$amount_matches[1];
                    } else if (preg_match('/(أضف|سجل|اضافة)\s*مصروف\s*(\d+(\.\d+)?)/u', $user_query, $amount_matches)) { // لأوامر مثل "أضف مصروف 500"
                        $amount = (float)$amount_matches[2];
                    }

                    // استخراج الوصف
                    $description_keywords = ['بوصف', 'وصف', 'لأجل', 'عن', 'بسبب'];
                    $description_pattern = '/(?:' . implode('|', array_map('preg_quote', $description_keywords)) . ')\s*(.+)/u';
                    if (preg_match($description_pattern, $user_query, $desc_matches)) {
                        $description = trim($desc_matches[1]);
                    } else {
                        $temp_query = $user_query;
                        foreach ($keywords_array as $k) {
                            $temp_query = preg_replace('/' . preg_quote($k) . '/u', '', $temp_query);
                        }
                        if ($amount !== null) $temp_query = preg_replace('/' . preg_quote($amount) . '\s*(مبلغ|جنيه|دولار)?/u', '', $temp_query);
                        
                        $temp_query = trim($temp_query);
                        if (!empty($temp_query)) {
                            $description = $temp_query;
                        }
                    }

                    error_log("AI_QUERY_DEBUG: Extracted parameters for addExpense - Amount: " . $amount . ", Description: " . $description);

                    if ($amount !== null) {
                        $execute_result = addExpense($conn, $amount, $description);
                        $response = $execute_result;
                        $action_taken = true;
                        $found_answer = true;
                    } else {
                        $response = ['status' => 'error', 'message' => 'عذراً، لم أتمكن من استخراج المبلغ من أمر إضافة المصروف. يرجى التأكد من أن الأمر يحتوي على "مبلغ" متبوعاً بالمبلغ. مثال: "أضف مصروف بمبلغ 500 إيجار".'];
                        $action_taken = true;
                        $found_answer = true;
                    }
                }
                // ** منطق جديد لأمر تسجيل درجة طالب **
                else if ($command['function_name'] === 'recordStudentGrade') {
                    $student_code = null;
                    $exam_name = null;
                    $grade = null;
                    $max_grade = null;
                    $notes = "";

                    // استخراج كود الطالب
                    if (preg_match('/(للطالب|كود)\s*([a-zA-Z0-9]+)/u', $user_query, $student_matches)) {
                        $student_code = $student_matches[2];
                    }
                    // استخراج الدرجة والدرجة الكلية
                    // يمكن أن تكون "درجة X" أو "جابت X من Y" أو "درجة X في امتحان"
                    if (preg_match('/(درجة|جاب|جابت)\s*(\d+(\.\d+)?)\s*(?:من\s*(\d+(\.\d+)?))?/u', $user_query, $grade_matches)) {
                        $grade = (float)$grade_matches[2];
                        if (isset($grade_matches[4]) && $grade_matches[4] !== '') {
                            $max_grade = (float)$grade_matches[4];
                        } else {
                            // إذا لم يتم تحديد الدرجة الكلية بشكل صريح، يمكن افتراضها 100 مثلاً، أو أن يكون الأمر أكثر تحديداً
                            $max_grade = 100; // افتراضياً الدرجة الكلية 100 إذا لم تذكر
                        }
                    }

                    // استخراج اسم الامتحان
                    // نبحث عن "في امتحان X" أو "في اختبار Y"
                    if (preg_match('/(في امتحان|في اختبار|اختبار)\s*([\p{L}\s\d]+)/u', $user_query, $exam_matches)) {
                        $exam_name = trim($exam_matches[2]);
                    } else if (preg_match('/امتحان\s*([\p{L}\s\d]+)/u', $user_query, $exam_matches)) {
                        $exam_name = trim($exam_matches[1]);
                    }

                    // استخراج الملاحظات (نفس طريقة الوصف في الدفعات والمصروفات)
                    $notes_keywords = ['ملاحظات', 'بملاحظة', 'ملاحظة', 'وصف'];
                    $notes_pattern = '/(?:' . implode('|', array_map('preg_quote', $notes_keywords)) . ')\s*(.+)/u';
                    if (preg_match($notes_pattern, $user_query, $notes_matches)) {
                        $notes = trim($notes_matches[1]);
                    }


                    error_log("AI_QUERY_DEBUG: Extracted parameters for recordGrade - Student Code: " . $student_code . ", Exam Name: " . $exam_name . ", Grade: " . $grade . ", Max Grade: " . $max_grade . ", Notes: " . $notes);

                    if ($student_code && $exam_name && $grade !== null && $max_grade !== null) {
                        $execute_result = recordStudentGrade($conn, $student_code, $grade, $max_grade, $exam_name, $notes);
                        $response = $execute_result;
                        $action_taken = true;
                        $found_answer = true;
                    } else {
                        $response = ['status' => 'error', 'message' => 'عذراً، لم أتمكن من استخراج كود الطالب أو اسم الامتحان أو الدرجة من أمر تسجيل الدرجة. يرجى التأكد من أن الأمر يحتوي على "كود الطالب"، "الدرجة"، و "اسم الامتحان". مثال: "سجل درجة 90 للطالب A1001 في امتحان الرياضيات".'];
                        $action_taken = true;
                        $found_answer = true;
                    }
                }
                break 2; // الخروج من الحلقتين بعد تنفيذ أمر execute
            }
        }
    }

    // 3. إذا لم يتم اتخاذ إجراء، معالجة الأوامر بنوع "navigate"
    if (!$action_taken) {
        foreach ($navigate_commands as $command) {
            $keywords_array = array_map('trim', explode(',', mb_strtolower($command['command_keywords'], 'UTF-8')));
            
            foreach ($keywords_array as $keyword) {
                if (!empty($keyword) && mb_strpos($lower_query, $keyword) !== false) {
                    // DEBUG: سجل تطابق أمر التنقل
                    error_log("AI_QUERY_DEBUG: Matched NAVIGATE command keyword: " . $keyword . " for command: " . json_encode($command));

                    $response = [
                        'status' => 'navigate',
                        'message' => 'جارٍ توجيهك إلى صفحة ' . htmlspecialchars($command['target_page']) . '...',
                        'target_url' => $command['target_page']
                    ];
                    $action_taken = true;
                    $found_answer = true;
                    break 2; // الخروج من الحلقتين بعد التوجيه
                }
            }
        }
    }

    // 4. إذا لم يتم اتخاذ أي إجراء (execute أو navigate)، حاول مطابقة الأسئلة الشائعة (faqs)
    if (!$action_taken) {
        foreach ($faqs_data as $faq) {
            $question_keywords = mb_strtolower($faq['question_keywords'], 'UTF-8');
            if (mb_strpos($lower_query, $question_keywords) !== false || mb_strpos($question_keywords, $lower_query) !== false) {
                // DEBUG: سجل تطابق الأسئلة الشائعة
                error_log("AI_QUERY_DEBUG: Matched FAQ: " . $question_keywords);

                $response = ['status' => 'success', 'message' => $faq['answer_text']];
                $found_answer = true;
                break; // الخروج بعد العثور على إجابة FAQ
            }
        }
    }

    // 5. إذا لم يتم العثور على أي تطابق، قدم رداً عاماً
    if (!$found_answer && !$action_taken) {
        // رسوم الطالب (المنطق القديم)
        if (preg_match('/رسوم الطالب (\d+)/u', $user_query, $matches) || preg_match('/رسوم الطالب كود (\d+)/u', $user_query, $matches)) {
            $student_code = $matches[1];
            try {
                $stmt = $conn->prepare("SELECT s.name, s.student_code, SUM(p.amount) as total_paid,
                                       (SELECT total_fees FROM students WHERE id = s.id) as total_fees_due
                                       FROM students s
                                       LEFT JOIN payments p ON s.id = p.student_id AND p.payment_method = 'payment'
                                       WHERE s.student_code = ? GROUP BY s.id");
                $stmt->bind_param("s", $student_code);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows > 0) {
                    $student_data = $result->fetch_assoc();
                    $message = "الطالب " . htmlspecialchars($student_data['name']) . " (الكود: " . htmlspecialchars($student_data['student_code']) . "): ";
                    $message .= "إجمالي المدفوع: " . ($student_data['total_paid'] ?? 0) . "، إجمالي الرسوم المستحقة: " . ($student_data['total_fees_due'] ?? 0) . ".";
                    $response = ['status' => 'success', 'message' => $message];
                    $found_answer = true;
                } else {
                    $response = ['status' => 'success', 'message' => "لم يتم العثور على طالب بالكود: " . htmlspecialchars($student_code) . " أو لا توجد بيانات دفع له."];
                    $found_answer = true;
                }
                $stmt->close();
            } catch (Exception $e) {
                error_log("Error fetching student payments (old logic): " . $e->getMessage());
                $response = ['status' => 'error', 'message' => "حدث خطأ أثناء جلب بيانات الدفع للطالب."];
                $found_answer = true;
            }
        }
        // غيابات الطالب (المنطق القديم)
        else if (preg_match('/كم غياب للطالب (\d+)/u', $user_query, $matches) || preg_match('/غيابات الطالب كود (\d+)/u', $user_query, $matches)) {
            $student_code = $matches[1];
            try {
                $stmt = $conn->prepare("SELECT s.name, s.student_code, COUNT(a.id) as absent_count
                                       FROM students s
                                       LEFT JOIN attendance a ON s.id = a.student_id
                                       WHERE s.student_code = ? AND a.status = 'absent'
                                       GROUP BY s.id");
                $stmt->bind_param("s", $student_code);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows > 0) {
                    $student_data = $result->fetch_assoc();
                    $message = "الطالب " . htmlspecialchars($student_data['name']) . " (الكود: " . htmlspecialchars($student_data['student_code']) . "): عدد الغيابات هو " . ($student_data['absent_count'] ?? 0) . ".";
                    $response = ['status' => 'success', 'message' => $message];
                    $found_answer = true;
                } else {
                    $response = ['status' => 'success', 'message' => "لم يتم العثور على طالب بالكود: " . htmlspecialchars($student_code) . " أو لا توجد سجلات غياب له."];
                    $found_answer = true;
                }
                $stmt->close();
            } catch (Exception $e) {
                error_log("Error fetching student absences (old logic): " . $e->getMessage());
                $response = ['status' => 'error', 'message' => "حدث خطأ أثناء جلب بيانات الغياب للطالب."];
                $found_answer = true;
            }
        }
        // ميعاد امتحان مادة (المنطق القديم)
        else if (preg_match('/ميعاد امتحان ([\p{L}\s\d]+)/u', $user_query, $matches)) {
            $subject_name = trim($matches[1]);
            $response = ['status' => 'success', 'message' => "عذراً، لا أستطيع العثور على موعد امتحان لـ '" . htmlspecialchars($subject_name) . "' حالياً في النظام. يرجى التحقق من لوحة الإشعارات أو جدول الفصول."];
            $found_answer = true;
        }
        // الرد العام
        if (!$found_answer) {
            $response = ['status' => 'success', 'message' => 'عذراً، لم أفهم سؤالك أو أمرك. يرجى إعادة الصياغة أو طرح سؤال مختلف.'];
        }
    }

} else {
    $response = ['status' => 'error', 'message' => 'الاستعلام فارغ.'];
}

// DEBUG: سجل الاستجابة النهائية
error_log("AI_QUERY_DEBUG: Final Response: " . json_encode($response));

echo json_encode($response);