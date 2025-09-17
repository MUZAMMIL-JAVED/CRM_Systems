<?php
require_once '../db.php';
require_once '../auth.php';

// Get all tasks that are overdue AND assigned to users
$stmt = $conn->prepare("
    SELECT ta.task_id, ta.user_id, t.eta_needed
    FROM tasks t
    JOIN task_assignments ta ON t.id = ta.task_id
    WHERE t.status != 'Resolved'
      AND t.eta_needed IS NOT NULL
      AND t.eta_needed <= NOW()
      AND NOT EXISTS (
          SELECT 1 FROM task_reminders r
          WHERE r.task_id = t.id 
            AND r.user_id = ta.user_id
            AND r.reminder_type = 'Overdue' 
            AND r.status = 'Active'
      )
");
$stmt->execute();
$overdueTasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Insert overdue reminders for each user-task pair
foreach ($overdueTasks as $task) {
    $insert = $conn->prepare("
        INSERT INTO task_reminders (task_id, user_id, reminder_type, reminder_date)
        VALUES (?, ?, 'Overdue', ?)
    ");
    $insert->execute([$task['task_id'], $task['user_id'], $task['eta_needed']]);
}

echo json_encode([
    'success' => true,
    'generated' => count($overdueTasks)
]);
