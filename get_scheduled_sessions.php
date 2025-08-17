<?php
require_once 'db_config.php';
// No redirectIfNotLoggedIn() here as it's an AJAX endpoint,
// but you might want some basic authentication check.

header('Content-Type: application/json');

$class_id = isset($_GET['class_id']) ? intval($_GET['class_id']) : 0;
$attendance_date = isset($_GET['attendance_date']) ? $_GET['attendance_date'] : '';

$sessions = [];

if ($class_id > 0 && !empty($attendance_date)) {
    // Calculate the day of the week from attendance_date
    $day_of_week_number = date('N', strtotime($attendance_date)); // 1 (for Monday) through 7 (for Sunday)

    // Adjust day_of_week_number if your database stores Sunday as a specific number
    // For example, if Sunday is 0: if ($day_of_week_number == 7) $day_of_week_number = 0;

    // **IMPORTANT:** The main attendance.php was updated to filter sessions by session_date.
    // This AJAX call also needs to align with that logic.
    // Assuming your 'sessions' table now has 'session_date' column.
    $stmt = $conn->prepare("SELECT id, start_time, end_time FROM sessions WHERE class_id = ? AND session_date = ? ORDER BY start_time ASC");
    $stmt->bind_param("is", $class_id, $attendance_date);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $sessions[] = $row;
    }
    $stmt->close();
}

echo json_encode($sessions);
?>