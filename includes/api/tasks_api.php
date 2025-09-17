<?php
session_start();
require_once '../db.php';
require_once '../auth.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

try {
    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    if ($action === 'get_tasks') {
        // Get tasks for a category
        $categoryId = $_GET['category_id'] ?? 0;
        $stmt = $conn->prepare("
            SELECT t.*, GROUP_CONCAT(u.fullname SEPARATOR ', ') as assignees
            FROM tasks t
            LEFT JOIN task_assignments ta ON t.id = ta.task_id
            LEFT JOIN users u ON ta.user_id = u.id
            WHERE t.category_id = ?
            GROUP BY t.id
            ORDER BY 
                CASE t.priority 
                    WHEN 'High' THEN 1 
                    WHEN 'Medium' THEN 2 
                    WHEN 'Low' THEN 3 
                END,
                t.eta_needed ASC
        ");
        $stmt->execute([$categoryId]);
        $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Format dates
        foreach ($tasks as &$task) {
            $task['created_at'] = date('M j, Y H:i', strtotime($task['created_at']));
            $task['eta_needed'] = $task['eta_needed'] ? date('M j, Y H:i', strtotime($task['eta_needed'])) : null;
        }

        $response = ['success' => true, 'data' => $tasks];
    } elseif ($action === 'get_task_details') {
        // Get detailed task information
        $taskId = $_GET['task_id'] ?? 0;
        $stmt = $conn->prepare("
            SELECT t.*, 
                GROUP_CONCAT(DISTINCT u.fullname SEPARATOR ', ') as assignees,
                GROUP_CONCAT(DISTINCT u.id SEPARATOR ',') as assignee_ids,
                GROUP_CONCAT(DISTINCT m.fullname SEPARATOR ', ') as managers
            FROM tasks t
            LEFT JOIN task_assignments ta ON t.id = ta.task_id
            LEFT JOIN users u ON ta.user_id = u.id
            LEFT JOIN users m ON ta.assigned_by = m.id
            WHERE t.id = ?
            GROUP BY t.id
        ");

        $stmt->execute([$taskId]);
        $task = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($task) {
            // Format dates
            $task['created_at'] = date('M j, Y H:i', strtotime($task['created_at']));
            $task['updated_at'] = date('M j, Y H:i', strtotime($task['updated_at']));
            $task['eta_needed'] = $task['eta_needed'] ? date('Y-m-d\TH:i', strtotime($task['eta_needed'])) : null;
$task['date_finished'] = $task['date_finished'] ? date('Y-m-d\TH:i', strtotime($task['date_finished'])) : null;


            // Convert assignee_ids to array
            $task['assignee_ids'] = $task['assignee_ids'] ? explode(',', $task['assignee_ids']) : [];

            $response = ['success' => true, 'data' => $task];
        } else {
            $response['message'] = 'Task not found';
        }
    } elseif ($action === 'add_task') {
    // Allow both Manager and Worker to add tasks
    if (!in_array($_SESSION['role'], ['Manager', 'Worker'])) {
        redirectIfNotAuthorized('Manager');
    }

    // Get input parameters
    $categoryId = $_POST['category_id'] ?? 0;
    $title = $_POST['title'] ?? '';
    $description = $_POST['description'] ?? '';
    $priority = $_POST['priority'] ?? 'Medium';
    $status = $_POST['status'] ?? 'Pending';
    $etaNeeded = $_POST['eta_needed'] ?? null;
    $notes = $_POST['notes'] ?? '';
    $dateFinished = $_POST['date_finished'] ?? null;
    $assignees = $_POST['assignees'] ?? [];

    // If a Worker is adding the task and no assignees are provided, assign the task to themselves
   if ($_SESSION['role'] === 'Worker' && empty($assignees)) {
    $assignees[] = $_SESSION['user_id'];  // Assign to self by default
}

    // Generate task number (e.g., #A000123)
    $taskNumber = '#A' . str_pad(mt_rand(1, 999999), 6, '0', STR_PAD_LEFT);

    $conn->beginTransaction();

    try {
        // Insert task
        $stmt = $conn->prepare("
            INSERT INTO tasks (category_id, title, description, priority, status, task_number, eta_needed, notes, date_finished)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$categoryId, $title, $description, $priority, $status, $taskNumber, $etaNeeded, $notes, $dateFinished]);

        $taskId = $conn->lastInsertId();

        // Insert task assignments
        foreach ($assignees as $userId) {
            $stmt = $conn->prepare("
                INSERT INTO task_assignments (task_id, user_id, assigned_by)
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$taskId, $userId, $_SESSION['user_id']]);
        }

        // Insert Overdue Reminders for each assignee (e.g., 5-minute alert)
        foreach ($assignees as $userId) {
            $stmt = $conn->prepare("
                INSERT INTO task_reminders (task_id, user_id, reminder_type, reminder_date, created_at)
                VALUES (?, ?, 'Overdue', DATE_ADD(NOW(), INTERVAL 120 MINUTE), NOW())
            ");
            $stmt->execute([$taskId, $userId]);
        }

        $conn->commit();
        $response = ['success' => true, 'message' => 'Task added successfully'];
    } catch (Exception $e) {
        $conn->rollBack();
        $response['message'] = 'Error adding task: ' . $e->getMessage();
    }
}


 elseif ($action === 'update_task') {
    $taskId = $_POST['task_id'] ?? 0;

    // Allow Manager and Worker to update tasks
    if ($_SESSION['role'] === 'Viewer') {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }

    // Update task details (allow any Worker to edit any task)
    $title = $_POST['title'] ?? '';
    $description = $_POST['description'] ?? '';
    $priority = $_POST['priority'] ?? 'Medium';
    $status = $_POST['status'] ?? 'Pending';
    $etaNeeded = $_POST['eta_needed'] ?? null;
    $notes = $_POST['notes'] ?? '';
    $dateFinished = $_POST['date_finished'] ?? null;
    $assignees = $_POST['assignees'] ?? [];

    // Update task
    $stmt = $conn->prepare("
        UPDATE tasks 
        SET title = ?, description = ?, priority = ?, status = ?, eta_needed = ?, notes = ?, date_finished = ? 
        WHERE id = ?
    ");
    $stmt->execute([$title, $description, $priority, $status, $etaNeeded, $notes, $dateFinished, $taskId]);

    // Update task assignments (allow Worker to reassign tasks)
    if ($_SESSION['role'] === 'Manager' || $_SESSION['role'] === 'Worker') {
        // Remove previous task assignments
        // Assign new users (for Worker and Manager)
        foreach ($assignees as $userId) {
            $stmt = $conn->prepare("
                INSERT INTO task_assignments (task_id, user_id, assigned_by)
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$taskId, $userId, $_SESSION['user_id']]);
        }
    }

    $response = ['success' => true, 'message' => 'Task updated successfully'];
}


 elseif ($action === 'delete_task') {
    $taskId = $_POST['task_id'] ?? 0;

    // Allow both Manager and Worker to delete tasks
    if ($_SESSION['role'] === 'Viewer') {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }

    // Delete task assignments first
    $stmt = $conn->prepare("DELETE FROM task_assignments WHERE task_id = ?");
    $stmt->execute([$taskId]);

    // Delete task views
    $stmt = $conn->prepare("DELETE FROM task_views WHERE task_id = ?");
    $stmt->execute([$taskId]);

    // Delete task reminders
    $stmt = $conn->prepare("DELETE FROM task_reminders WHERE task_id = ?");
    $stmt->execute([$taskId]);

    // Finally delete the task
    $stmt = $conn->prepare("DELETE FROM tasks WHERE id = ?");
    $stmt->execute([$taskId]);

    $response = ['success' => true, 'message' => 'Task deleted successfully'];
}
// Add this to the existing try-catch block
elseif ($action === 'update_task_status') {
    // Update task status
    $taskId = $_POST['task_id'] ?? 0;
    $status = $_POST['status'] ?? 'Pending';
    $dateFinished = ($status === 'Resolved') ? date('Y-m-d H:i:s') : null;

    $stmt = $conn->prepare("UPDATE tasks SET status = ?, date_finished = ? WHERE id = ?");
    $stmt->execute([$status, $dateFinished, $taskId]);

    $response = ['success' => true, 'message' => 'Task status updated'];
    // If marking as resolved, complete any active reminders
    if ($status === 'Resolved') {
        $stmt = $conn->prepare("
            UPDATE task_reminders 
            SET status = 'Completed'
            WHERE task_id = ? AND status = 'Active'
        ");
        $stmt->execute([$taskId]);
    }

    $response = ['success' => true, 'message' => 'Task status updated'];
}elseif ($action === 'get_tasks_dashboard') {
    $title = $_GET['title'] ?? '';
$status = $_GET['status'] ?? [];
$priority = $_GET['priority'] ?? [];
$worker_id = $_GET['worker_id'] ?? [];
$manager_id = $_GET['manager_id'] ?? [];
$category_id = $_GET['category_id'] ?? [];

$query = "SELECT t.*, 
    GROUP_CONCAT(DISTINCT u.fullname SEPARATOR ', ') as assigned_workers,
    GROUP_CONCAT(DISTINCT m.fullname SEPARATOR ', ') as managers
    FROM tasks t
    LEFT JOIN task_assignments ta ON t.id = ta.task_id
    LEFT JOIN users u ON ta.user_id = u.id
    LEFT JOIN users m ON ta.assigned_by = m.id
    WHERE 1=1";

$params = [];

if (!empty($title)) {
    $query .= " AND t.title LIKE ?";
    $params[] = "%$title%";
}

if (!empty($status)) {
    $placeholders = implode(',', array_fill(0, count($status), '?'));
    $query .= " AND t.status IN ($placeholders)";
    $params = array_merge($params, $status);
}

if (!empty($priority)) {
    $placeholders = implode(',', array_fill(0, count($priority), '?'));
    $query .= " AND t.priority IN ($placeholders)";
    $params = array_merge($params, $priority);
}

if (!empty($worker_id)) {
    $placeholders = implode(',', array_fill(0, count($worker_id), '?'));
    $query .= " AND u.id IN ($placeholders)";
    $params = array_merge($params, $worker_id);
}

if (!empty($manager_id)) {
    $placeholders = implode(',', array_fill(0, count($manager_id), '?'));
    $query .= " AND m.id IN ($placeholders)";
    $params = array_merge($params, $manager_id);
}

if (!empty($category_id)) {
    $placeholders = implode(',', array_fill(0, count($category_id), '?'));
    $query .= " AND t.category_id IN ($placeholders)";
    $params = array_merge($params, $category_id);
}

$query .= " GROUP BY t.id ORDER BY t.priority DESC, t.eta_needed ASC";

$stmt = $conn->prepare($query);
$stmt->execute($params);
$tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($tasks as &$task) {
    $task['created_at'] = date('Y-m-d H:i', strtotime($task['created_at']));
    $task['eta_needed'] = $task['eta_needed'] ? date('Y-m-d H:i', strtotime($task['eta_needed'])) : '';
    $task['date_finished'] = $task['date_finished'] ? date('Y-m-d H:i', strtotime($task['date_finished'])) : '';
}

$response = ['success' => true, 'data' => $tasks];
} elseif ($action === 'log_task_view') {
    $taskId = $_POST['task_id'] ?? 0;
    $userId = $_SESSION['user_id'];

    // Check if the user already viewed this task
    $stmt = $conn->prepare("SELECT id FROM task_views WHERE task_id = ? AND user_id = ?");
    $stmt->execute([$taskId, $userId]);

    if ($stmt->rowCount() === 0) {
        // Only insert if no previous view found
        $stmt = $conn->prepare("
            INSERT INTO task_views (task_id, user_id, viewed_at)
            VALUES (?, ?, NOW())
        ");
        $stmt->execute([$taskId, $userId]);
    }

    $response = ['success' => true, 'message' => 'View logged (if first time)'];
}


} catch (Exception $e) {
    $response['message'] = 'Server error: ' . $e->getMessage();
}

echo json_encode($response);
?>