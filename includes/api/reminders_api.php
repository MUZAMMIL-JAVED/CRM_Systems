<?php
session_start();
require_once '../db.php';
require_once '../auth.php';

header('Content-Type: application/json');
$response = ['success' => false, 'message' => ''];

try {
    $action = $_POST['action'] ?? '';
    $currentUserId = $_SESSION['user_id'] ?? 0;

    if ($action === 'schedule_task') {
    $taskId = $_POST['task_id'] ?? 0;
    $reminderId = $_POST['reminder_id'] ?? 0;
    $newDate = $_POST['new_date'] ?? '';

    if (!$taskId || !$reminderId || !$newDate) throw new Exception("Missing data");

    // Validate date format
    if (!strtotime($newDate)) throw new Exception("Invalid date format");

    $conn->beginTransaction();

    // Update task ETA
    $stmt = $conn->prepare("UPDATE tasks SET eta_needed = ? WHERE id = ?");
    $stmt->execute([$newDate, $taskId]);

    // Mark old reminder as completed
    $stmt = $conn->prepare("UPDATE task_reminders SET status = 'Completed' WHERE id = ?");
    $stmt->execute([$reminderId]);

    // Create new reminder
    $stmt = $conn->prepare("
        INSERT INTO task_reminders (task_id, user_id, reminder_type, reminder_date)
        VALUES (?, ?, 'Scheduled', ?)
    ");
    $stmt->execute([$taskId, $currentUserId, $newDate]);

    // Log view to prevent re-alerting
    $stmt = $conn->prepare("
        INSERT INTO task_views (task_id, user_id, viewed_at)
        VALUES (?, ?, NOW())
        ON DUPLICATE KEY UPDATE viewed_at = NOW()
    ");
    $stmt->execute([$taskId, $currentUserId]);

    $conn->commit();

    $response = ['success' => true];
}


    elseif ($action === 'snooze_reminder') {
        $taskId = $_POST['task_id'] ?? 0;
        $reminderId = $_POST['reminder_id'] ?? 0;
        $snoozeMinutes = $_POST['minutes'] ?? 60;

        $newDate = date('Y-m-d H:i:s', strtotime("+$snoozeMinutes minutes"));

        // Update reminder with new time
        $stmt = $conn->prepare("
            UPDATE task_reminders 
            SET reminder_date = ?, reminder_type = 'Snoozed', status = 'Active'
            WHERE id = ?
        ");
        $stmt->execute([$newDate, $reminderId]);

        // Mark task as viewed
        $stmt = $conn->prepare("
            INSERT INTO task_views (task_id, user_id, viewed_at)
            VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE viewed_at = NOW()
        ");
        $stmt->execute([$taskId, $currentUserId]);

        $response = ['success' => true];
    }

    elseif ($action === 'mark_checked') {
        $taskId = $_POST['task_id'] ?? 0;
        $reminderId = $_POST['reminder_id'] ?? 0;

        // Log the view
        $stmt = $conn->prepare("
            INSERT INTO task_views (task_id, user_id, viewed_at)
            VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE viewed_at = NOW()
        ");
        $stmt->execute([$taskId, $currentUserId]);

        // Mark reminder as completed
        $stmt = $conn->prepare("UPDATE task_reminders SET status = 'Completed' WHERE id = ?");
        $stmt->execute([$reminderId]);

        $response = ['success' => true];
    }elseif ($action === 'create_reminder') {
    $taskId = $_POST['task_id'] ?? 0;
    $reminderType = $_POST['reminder_type'] ?? '';
    $reminderDate = $_POST['reminder_date'] ?? '';

    if (!$taskId || !$reminderType || !$reminderDate) {
        throw new Exception("Missing data for reminder");
    }

    if (!strtotime($reminderDate)) {
        throw new Exception("Invalid reminder date");
    }

    // Get assigned users for the task
    $stmt = $conn->prepare("SELECT user_id FROM task_assignments WHERE task_id = ?");
    $stmt->execute([$taskId]);
    $assignedUsers = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($assignedUsers)) {
        throw new Exception("No assigned users for this task");
    }

    // Insert reminder for each user
    $stmt = $conn->prepare("
        INSERT INTO task_reminders (task_id, user_id, reminder_type, reminder_date)
        VALUES (?, ?, ?, ?)
    ");

    foreach ($assignedUsers as $userId) {
        $stmt->execute([$taskId, $userId, $reminderType, $reminderDate]);
    }

    $response = ['success' => true];
}


} catch (Exception $e) {
    $response['message'] = 'Server error: ' . $e->getMessage();
}

echo json_encode($response);
?>
