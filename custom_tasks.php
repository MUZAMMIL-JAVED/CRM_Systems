<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$currentUserId = $_SESSION['user_id'] ?? 0;
$fullname = $_SESSION['fullname'] ?? 'Admin User';
$email = $_SESSION['email'] ?? 'admin@example.com';
$userRole = $_SESSION['role'] ?? 'Worker';

// Generate task number
function generateTaskNumber($conn) {
    $stmt = $conn->query("SELECT MAX(id) as max_id FROM custom_tasks");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $nextId = ($result['max_id'] ?? 0) + 1;
    return '#A' . str_pad($nextId, 6, '0', STR_PAD_LEFT);
}

// Check for overdue and unviewed tasks
function checkTaskAlerts($conn, $currentUserId) {
    $alerts = [];
    
    // Overdue tasks
    $stmt = $conn->prepare("SELECT id, task_number, title, due_date FROM custom_tasks 
        WHERE id IN (SELECT task_id FROM task_assignments WHERE user_id = ?)
        AND status NOT IN ('Completed', 'Resolved', 'Cancelled')
        AND due_date < NOW()");
    $stmt->execute([$currentUserId]);
    $alerts['overdue'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Unviewed tasks (not viewed in 24 hours)
    $stmt = $conn->prepare("SELECT id, task_number, title, created_at FROM custom_tasks 
        WHERE id IN (SELECT task_id FROM task_assignments WHERE user_id = ?)
        AND status NOT IN ('Completed', 'Resolved', 'Cancelled')
        AND (last_viewed IS NULL OR last_viewed < DATE_SUB(NOW(), INTERVAL 1 DAY))
        AND created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
    $stmt->execute([$currentUserId]);
    $alerts['unviewed'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    return $alerts;
}


$taskAlerts = checkTaskAlerts($conn, $currentUserId);

// API endpoint for AJAX requests
if (isset($_GET['api'])) {
    header('Content-Type: application/json');
    
    try {
        if ($_GET['api'] === 'get_tasks') {
    $search = $_GET['search'] ?? '';
    $status = $_GET['status'] ?? '';
    $priority = $_GET['priority'] ?? '';
    $worker = $_GET['worker'] ?? '';
    $department = $_GET['department'] ?? '';
    $manager = $_GET['manager'] ?? '';
    $subject = $_GET['subject'] ?? ''; // Add this line
    
    $query = "
        SELECT ct.*, 
               GROUP_CONCAT(DISTINCT u.fullname SEPARATOR ', ') as assigned_to_names,
               d.name as department_name,
               ds.subject_name as subject_name,
               creator.fullname as created_by_name,
               creator.id as created_by_id
        FROM custom_tasks ct
        LEFT JOIN task_assignments ta ON ct.id = ta.task_id
        LEFT JOIN users u ON ta.user_id = u.id
        LEFT JOIN departments d ON ct.department_id = d.id
        LEFT JOIN department_subjects ds ON ct.subject_id = ds.id
        LEFT JOIN users creator ON ct.created_by = creator.id
        WHERE 1=1
    ";
    
    $params = [];
    $groupBy = " GROUP BY ct.id";
    
    // Add the subject filter condition
    if (!empty($subject)) {
        $query .= " AND ct.subject_id = ?";
        $params[] = $subject;
    }
            
            if (!empty($search)) {
                $query .= " AND (ct.title LIKE ? OR ct.description LIKE ? OR ct.notes LIKE ? OR ct.task_number LIKE ?)";
                $params[] = "%$search%";
                $params[] = "%$search%";
                $params[] = "%$search%";
                $params[] = "%$search%";
            }
            
            if (!empty($status)) {
                $query .= " AND ct.status = ?";
                $params[] = $status;
            }
            
            if (!empty($priority)) {
                $query .= " AND ct.priority = ?";
                $params[] = $priority;
            }
            
            if (!empty($worker)) {
                $query .= " AND ta.user_id = ?";
                $params[] = $worker;
            }
            
            if (!empty($department)) {
                $query .= " AND ct.department_id = ?";
                $params[] = $department;
            }
            
            if (!empty($manager)) {
                $query .= " AND ct.created_by = ?";
                $params[] = $manager;
            }
            
            $query .= $groupBy . " ORDER BY ct.due_date ASC, ct.priority DESC";
            
            $stmt = $conn->prepare($query);
            $stmt->execute($params);
            $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode(['status' => 'success', 'data' => $tasks]);
            exit();
        }
        elseif ($_GET['api'] === 'get_users') {
            $role = $_GET['role'] ?? '';
            $query = "SELECT id, fullname FROM users WHERE 1=1";
            $params = [];
            
            if (!empty($role)) {
                $query .= " AND role = ?";
                $params[] = $role;
            } else {
                $query .= " AND role IN ('Worker', 'Manager')";
            }
            
            $query .= " ORDER BY fullname";
            $stmt = $conn->prepare($query);
            $stmt->execute($params);
            $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['status' => 'success', 'data' => $users]);
            exit();
        }
        elseif ($_GET['api'] === 'get_departments') {
            $stmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
            $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['status' => 'success', 'data' => $departments]);
            exit();
        }
        elseif ($_GET['api'] === 'get_subjects') {
            $departmentId = $_GET['department_id'] ?? 0;
            $stmt = $conn->prepare("SELECT id, subject_name FROM department_subjects WHERE department_id = ? ORDER BY subject_name");
            $stmt->execute([$departmentId]);
            $subjects = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['status' => 'success', 'data' => $subjects]);
            exit();
        }
        elseif ($_GET['api'] === 'mark_as_viewed') {
            $taskId = $_GET['task_id'];
            $stmt = $conn->prepare("UPDATE custom_tasks SET last_viewed = NOW() WHERE id = ?");
            $stmt->execute([$taskId]);
            echo json_encode(['status' => 'success', 'message' => 'Task marked as viewed']);
            exit();
        }
        elseif ($_GET['api'] === 'snooze_task') {
            $taskId = $_GET['task_id'];
            $days = $_GET['days'] ?? 1;
            $newDate = date('Y-m-d H:i:s', strtotime("+$days days"));
            $stmt = $conn->prepare("UPDATE custom_tasks SET due_date = ?, status = 'Pending' WHERE id = ?");
            $stmt->execute([$newDate, $taskId]);
            echo json_encode(['status' => 'success', 'message' => 'Task snoozed']);
            exit();
        }
        elseif ($_GET['api'] === 'quick_action') {
            $taskId = $_GET['task_id'];
            $action = $_GET['action'];
            
            switch ($action) {
                case 'complete':
                    $stmt = $conn->prepare("UPDATE custom_tasks SET status = 'Completed', date_finished = NOW() WHERE id = ?");
                    break;
                case 'reminder':
                    $stmt = $conn->prepare("UPDATE custom_tasks SET status = 'Pending', due_date = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE id = ?");
                    break;
                case 'incomplete':
                    $stmt = $conn->prepare("UPDATE custom_tasks SET status = 'In Progress' WHERE id = ?");
                    break;
                default:
                    throw new Exception("Invalid action");
            }
            
            $stmt->execute([$taskId]);
            echo json_encode(['status' => 'success', 'message' => 'Task updated']);
            exit();
        }
        elseif ($_GET['api'] === 'get_task_assignees') {
            $taskId = $_GET['task_id'];
            $stmt = $conn->prepare("
                SELECT u.id, u.fullname 
                FROM task_assignments ta
                JOIN users u ON ta.user_id = u.id
                WHERE ta.task_id = ?
            ");
            $stmt->execute([$taskId]);
            $assignees = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['status' => 'success', 'data' => $assignees]);
            exit();
        }
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        exit();
    }
}

// Handle form submissions via AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['api'])) {
    header('Content-Type: application/json');
    
    try {
        if ($_POST['api'] === 'add_task') {
            $title = trim($_POST['title']);
            $description = trim($_POST['description']);
            $notes = trim($_POST['notes'] ?? '');
            $priority = $_POST['priority'];
            $status = $_POST['status'];
            $assignedTo = $_POST['assigned_to']; // Array of user IDs
            $departmentId = $_POST['department_id'] ?? null;
            $subjectId = $_POST['subject_id'] ?? null;
            $dueDate = $_POST['due_date'] ? date('Y-m-d H:i:s', strtotime($_POST['due_date'])) : null;
            
            if (empty($title)) {
                throw new Exception("Task title is required");
            }
            
            if (empty($assignedTo)) {
                throw new Exception("You must assign the task to at least one person");
            }
            
            $taskNumber = generateTaskNumber($conn);
            
            $conn->beginTransaction();
            
            // Insert main task
            $stmt = $conn->prepare("
                INSERT INTO custom_tasks 
                (task_number, title, description, notes, priority, status, department_id, subject_id, due_date, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $taskNumber,
                $title, 
                $description,
                $notes,
                $priority, 
                $status,
                $departmentId, 
                $subjectId, 
                $dueDate,
                $currentUserId
            ]);
            
            $taskId = $conn->lastInsertId();
            
            // Insert task assignments
            $stmt = $conn->prepare("INSERT INTO task_assignments (task_id, user_id) VALUES (?, ?)");
            foreach ($assignedTo as $userId) {
                $stmt->execute([$taskId, $userId]);
            }
            
            $conn->commit();
            
            echo json_encode(['status' => 'success', 'message' => 'Task added successfully!']);
            exit();
        }
        elseif ($_POST['api'] === 'update_task') {
            $taskId = $_POST['task_id'];
            $title = trim($_POST['title']);
            $description = trim($_POST['description']);
            $notes = trim($_POST['notes'] ?? '');
            $priority = $_POST['priority'];
            $status = $_POST['status'];
            $assignedTo = $_POST['assigned_to']; // Array of user IDs
            $departmentId = $_POST['department_id'] ?? null;
            $subjectId = $_POST['subject_id'] ?? null;
            $dueDate = $_POST['due_date'] ? date('Y-m-d H:i:s', strtotime($_POST['due_date'])) : null;
            $dateFinished = $_POST['date_finished'] ? date('Y-m-d H:i:s', strtotime($_POST['date_finished'])) : null;
            
            if (empty($title)) {
                throw new Exception("Task title is required");
            }
            
            if (empty($assignedTo)) {
                throw new Exception("You must assign the task to at least one person");
            }
            
            $conn->beginTransaction();
            
            // Update main task
            $stmt = $conn->prepare("
                UPDATE custom_tasks SET
                title = ?, 
                description = ?, 
                notes = ?,
                priority = ?, 
                status = ?,
                department_id = ?, 
                subject_id = ?, 
                due_date = ?,
                date_finished = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $title, 
                $description,
                $notes,
                $priority, 
                $status, 
                $departmentId, 
                $subjectId, 
                $dueDate,
                $dateFinished,
                $taskId
            ]);
            
            // Update task assignments
            // First delete existing assignments
            $stmt = $conn->prepare("DELETE FROM task_assignments WHERE task_id = ?");
            $stmt->execute([$taskId]);
            
            // Then add new ones
            $stmt = $conn->prepare("INSERT INTO task_assignments (task_id, user_id) VALUES (?, ?)");
            foreach ($assignedTo as $userId) {
                $stmt->execute([$taskId, $userId]);
            }
            
            $conn->commit();
            
            echo json_encode(['status' => 'success', 'message' => 'Task updated successfully!']);
            exit();
        }
        elseif ($_POST['api'] === 'delete_task') {
            $taskId = $_POST['task_id'];
            
            $stmt = $conn->prepare("DELETE FROM custom_tasks WHERE id = ?");
            $stmt->execute([$taskId]);
            
            echo json_encode(['status' => 'success', 'message' => 'Task deleted successfully!']);
            exit();
        }
        elseif ($_POST['api'] === 'add_subject') {
            $departmentId = $_POST['department_id'];
            $subjectName = trim($_POST['subject_name']);
            $subjectCode = trim($_POST['subject_code'] ?? '');
            
            if (empty($departmentId)) {
                throw new Exception("Department is required");
            }
            
            if (empty($subjectName)) {
                throw new Exception("Subject name is required");
            }
            
            $stmt = $conn->prepare("
                INSERT INTO department_subjects 
                (department_id, subject_name, subject_code)
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$departmentId, $subjectName, $subjectCode]);
            
            $subjectId = $conn->lastInsertId();
            
            echo json_encode([
                'status' => 'success', 
                'message' => 'Subject added successfully!',
                'subject_id' => $subjectId,
                'subject_name' => $subjectName
            ]);
            exit();
        }
    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Tasks Management | CRM SYSTEM</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />
  <link rel="stylesheet" href="assets/css/style.css">
  <!-- SweetAlert2 CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  <style>
    .priority-high {
      background-color: #ffebee;
      border-left: 4px solid #f44336;
    }
    .priority-medium {
      background-color: #fff8e1;
      border-left: 4px solid #ffc107;
    }
    .priority-low {
      background-color: #e8f5e9;
      border-left: 4px solid #4caf50;
    }
    .status-pending {
      color: #9e9e9e;
    }
    .status-in-progress {
      color: #2196f3;
    }
    .status-completed, .status-resolved {
      color: #4caf50;
    }
    .status-cancelled {
      color: #f44336;
    }
    .table-responsive {
      overflow-x: auto;
    }
    .custom_table_style th, .custom_table_style td {
      white-space: nowrap;
    }
    .task-title {
      font-weight: 500;
    }
    .task-due {
      font-size: 0.85rem;
    }
    .overdue {
      color: #f44336;
      font-weight: bold;
    }
    .due-soon {
      color: #ff9800;
    }
    .add-subject-btn {
      cursor: pointer;
    }
    .filter-section {
      background-color: #f8f9fa;
      padding: 15px;
      border-radius: 5px;
      margin-bottom: 20px;
    }
    .badge-high {
      background-color: #f44336;
    }
    .badge-medium {
      background-color: #ffc107;
      color: #000;
    }
    .badge-low {
      background-color: #4caf50;
    }
    
    .quick-action-btn {
      padding: 0.25rem 0.5rem;
      font-size: 0.75rem;
      margin-right: 0.25rem;
    }
  </style>
</head>

<body>
  <!-- Alerts Modal -->
  <?php if (!empty($taskAlerts['overdue']) || !empty($taskAlerts['unviewed'])): ?>
  <div class="modal fade" id="taskAlertsModal" tabindex="-1" aria-hidden="false" data-bs-backdrop="static">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header bg-danger text-white">
          <h5 class="modal-title">Task Alerts</h5>
        </div>
        <div class="modal-body">
          <?php if (!empty($taskAlerts['overdue'])): ?>
            <h6 class="fw-bold">Overdue Tasks</h6>
            <?php foreach ($taskAlerts['overdue'] as $task): ?>
              <div class="alert alert-danger mb-2">
                <strong><?= htmlspecialchars($task['task_number']) ?></strong>: <?= htmlspecialchars($task['title']) ?>
                <div class="mt-2">
                  <button class="btn btn-sm btn-outline-primary snooze-btn" data-task-id="<?= $task['id'] ?>" data-days="1">Snooze 1 Day</button>
                  <button class="btn btn-sm btn-outline-primary snooze-btn" data-task-id="<?= $task['id'] ?>" data-days="3">Snooze 3 Days</button>
                  <button class="btn btn-sm btn-outline-success mark-viewed-btn" data-task-id="<?= $task['id'] ?>">Mark as Viewed</button>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
          
          <?php if (!empty($taskAlerts['unviewed'])): ?>
            <h6 class="fw-bold mt-3">Unviewed Tasks</h6>
            <?php foreach ($taskAlerts['unviewed'] as $task): ?>
              <div class="alert alert-warning mb-2">
                <strong><?= htmlspecialchars($task['task_number']) ?></strong>: <?= htmlspecialchars($task['title']) ?>
                <div class="mt-2">
                  <button class="btn btn-sm btn-outline-success mark-viewed-btn" data-task-id="<?= $task['id'] ?>">Mark as Viewed</button>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>


  <nav class="navbar navbar-expand-lg navbar-dark fixed-top shadow ">
    <div class="container">
      <a class="navbar-brand d-flex align-items-center" href="dashboard.php">
        <i class="bi bi-people me-2 fs-4"></i> CRM SYSTEM
      </a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarMenu"
        aria-controls="navbarMenu" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="navbarMenu">
        <ul class="navbar-nav ms-auto align-items-center">
          <li class="nav-item">
            <a class="nav-link" href="workers.php"><i class="bi bi-people-fill me-1"></i> Workers</a>
          </li>
          <li class="nav-item">
            <a class="nav-link" href="departments.php"><i class="bi bi-building me-1"></i> Departments</a>
          </li>
          <li class="nav-item">
            <a class="nav-link active" href="custom_tasks.php"><i class="bi bi-list-task me-1"></i> Tasks</a>
          </li>
          <li class="nav-item dropdown ms-3">
            <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="profileDropdown" role="button"
              data-bs-toggle="dropdown" aria-expanded="false">
              <i class="bi bi-person-circle fs-5 me-1"></i> <?php echo htmlspecialchars($fullname); ?>
            </a>
            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="profileDropdown">
              <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#profileModal"><i
                    class="bi bi-person"></i> Profile</a></li>
              <?php if ($userRole === 'Manager'): ?>
                <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#createUserModal"><i
                      class="bi bi-person-plus"></i> Create User</a></li>
              <?php endif; ?>
              <li>
                <hr class="dropdown-divider">
              </li>
              <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right"></i>
                  Logout</a></li>
            </ul>
          </li>
        </ul>
      </div>
    </div>
  </nav>

  <div class="container pt-3">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <h2><i class="bi bi-list-task me-2"></i> Tasks Management</h2>
      <div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTaskModal">
          <i class="bi bi-plus-lg me-1"></i> Add New Task
        </button>
        <?php if (!empty($taskAlerts['overdue']) || !empty($taskAlerts['unviewed'])): ?>
          <button class="btn btn-danger ms-2" data-bs-toggle="modal" data-bs-target="#taskAlertsModal">
            <i class="bi bi-exclamation-triangle me-1"></i> Task Alerts
          </button>
        <?php endif; ?>
      </div>
    </div>

    <!-- Filter Section -->
    <div class="filter-section mb-4">
      <form id="filterForm">
        <div class="row g-3">
          
          <div class="col-md-2">
            <label for="departmentFilter" class="form-label">Department</label>
            <select class="form-select" id="departmentFilter">
              <option value="">All Departments</option>
            </select>
          </div>
          <!-- In your filter section, after the department filter -->
            <div class="col-md-2">
              <label for="subjectFilter" class="form-label">Subject</label>
              <select class="form-select" id="subjectFilter" disabled>
                <option value="">Select Subject</option>
              </select>
            </div>
          <div class="col-md-1 d-flex align-items-end">
            <button type="button" id="resetFilters" class="btn btn-secondary w-100">
              <i class="bi bi-arrow-counterclockwise"></i>
            </button>
          </div>
        </div>
      </form>
    </div>

    <div class="card shadow">
      <div class="card-header text-white" style="background-color: #374151;">
        <h5><i class="bi bi-list-ul me-2"></i> All Tasks</h5>
      </div>
      <div class="card-body">
        <div class="table-responsive custom_table_style">
          <table class="table table-hover" id="tasksTable">
    <thead>
        <tr>
            <th>Task #</th>
            <th>Title</th>
            <th>Description</th>
            <th>Assigned To</th>
            <th>Department</th>
            <th>Subject</th>
            <th>Priority</th>
            <th>Status</th>
            <th>ETA Date</th>
            <th>Finished Date</th>
            <th>Created By</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody id="tasksTableBody">
        <!-- Tasks will be loaded here via AJAX -->
    </tbody>
</table>
        </div>
      </div>
    </div>
  </div>

  <!-- Add Task Modal -->
  <div class="modal fade" id="addTaskModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header text-white" style="background-color: #374151;">
          <h5 class="modal-title"><i class="bi bi-plus-lg me-1"></i> Add New Task</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form id="addTaskForm">
          <div class="modal-body">
            <div class="mb-3">
              <label for="taskTitle" class="form-label">Title <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="taskTitle" name="title" required>
            </div>
            <div class="mb-3">
              <label for="taskDescription" class="form-label">Description</label>
              <textarea class="form-control" id="taskDescription" name="description" rows="3"></textarea>
            </div>
            <div class="mb-3">
              <label for="taskNotes" class="form-label">Notes</label>
              <textarea class="form-control" id="taskNotes" name="notes" rows="2"></textarea>
            </div>
            <div class="row">
              <div class="col-md-4 mb-3">
                <label for="taskPriority" class="form-label">Priority <span class="text-danger">*</span></label>
                <select class="form-select" id="taskPriority" name="priority" required>
                  <option value="High">High</option>
                  <option value="Medium" selected>Medium</option>
                  <option value="Low">Low</option>
                </select>
              </div>
              <div class="col-md-4 mb-3">
                <label for="taskStatus" class="form-label">Status <span class="text-danger">*</span></label>
                <select class="form-select" id="taskStatus" name="status" required>
                  <option value="Pending" selected>Pending</option>
                  <option value="In Progress">In Progress</option>
                  <option value="Resolved">Resolved</option>
                  <option value="Completed">Completed</option>
                  <option value="Cancelled">Cancelled</option>
                </select>
              </div>
              <div class="col-md-4 mb-3">
                <label for="taskAssignedTo" class="form-label">Assigned To <span class="text-danger">*</span></label>
<select class="form-select" id="taskAssignedTo" name="assigned_to[]" multiple="multiple" required>
  <!-- Users will be loaded via AJAX -->
</select>

              </div>
            </div>
            <div class="row">
              <div class="col-md-6 mb-3">
                <label for="taskDepartment" class="form-label">Department</label>
                <select class="form-select" id="taskDepartment" name="department_id">
                  <option value="">Select Department</option>
                </select>
              </div>
              <div class="col-md-6 mb-3">
                <label for="taskSubject" class="form-label">Subject</label>
                <div class="input-group">
                  <select class="form-select" id="taskSubject" name="subject_id" disabled>
                    <option value="">Select Subject</option>
                  </select>
                  <span class="input-group-text add-subject-btn" id="addSubjectBtn">
                    <i class="bi bi-plus"></i>
                  </span>
                </div>
              </div>
            </div>
            <div class="mb-3">
              <label for="taskDueDate" class="form-label">ETA Needed</label>
              <input type="datetime-local" class="form-control" id="taskDueDate" name="due_date">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Save Task</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Edit Task Modal -->
  <div class="modal fade" id="editTaskModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header text-white" style="background-color: #374151;">
          <h5 class="modal-title"><i class="bi bi-pencil me-1"></i> Edit Task</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form id="editTaskForm">
          <input type="hidden" id="editTaskId" name="task_id">
          <div class="modal-body">
            <div class="mb-3">
              <label for="editTaskTitle" class="form-label">Title <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="editTaskTitle" name="title" required>
            </div>
            <div class="mb-3">
              <label for="editTaskDescription" class="form-label">Description</label>
              <textarea class="form-control" id="editTaskDescription" name="description" rows="3"></textarea>
            </div>
            <div class="mb-3">
              <label for="editTaskNotes" class="form-label">Notes</label>
              <textarea class="form-control" id="editTaskNotes" name="notes" rows="2"></textarea>
            </div>
            <div class="row">
              <div class="col-md-3 mb-3">
                <label for="editTaskPriority" class="form-label">Priority <span class="text-danger">*</span></label>
                <select class="form-select" id="editTaskPriority" name="priority" required>
                  <option value="High">High</option>
                  <option value="Medium">Medium</option>
                  <option value="Low">Low</option>
                </select>
              </div>
              <div class="col-md-3 mb-3">
                <label for="editTaskStatus" class="form-label">Status <span class="text-danger">*</span></label>
                <select class="form-select" id="editTaskStatus" name="status" required>
                  <option value="Pending">Pending</option>
                  <option value="In Progress">In Progress</option>
                  <option value="Resolved">Resolved</option>
                  <option value="Completed">Completed</option>
                  <option value="Cancelled">Cancelled</option>
                </select>
              </div>
              <div class="col-md-3 mb-3">
                <label for="editTaskAssignedTo" class="form-label">Assigned To <span class="text-danger">*</span></label>
                <select class="form-select" id="editTaskAssignedTo" name="assigned_to[]" multiple="multiple" required>
  <!-- Users will be loaded via AJAX -->
</select>

              </div>
              <div class="col-md-3 mb-3">
                <label for="editTaskFinishedDate" class="form-label">Finished Date</label>
                <input type="datetime-local" class="form-control" id="editTaskFinishedDate" name="date_finished">
              </div>
            </div>
            <div class="row">
              <div class="col-md-6 mb-3">
                <label for="editTaskDepartment" class="form-label">Department</label>
                <select class="form-select" id="editTaskDepartment" name="department_id">
                  <option value="">Select Department</option>
                </select>
              </div>
              <div class="col-md-6 mb-3">
                <label for="editTaskSubject" class="form-label">Subject</label>
                <div class="input-group">
                  <select class="form-select" id="editTaskSubject" name="subject_id">
                    <option value="">Select Subject</option>
                  </select>
                  <span class="input-group-text add-subject-btn" id="editAddSubjectBtn">
                    <i class="bi bi-plus"></i>
                  </span>
                </div>
              </div>
            </div>
            <div class="mb-3">
              <label for="editTaskDueDate" class="form-label">ETA Needed</label>
              <input type="datetime-local" class="form-control" id="editTaskDueDate" name="due_date">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Update Task</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Add Subject Modal -->
  <div class="modal fade" id="addSubjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header text-white" style="background-color: #374151;">
          <h5 class="modal-title"><i class="bi bi-plus-lg me-1"></i> Add New Subject</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form id="addSubjectForm">
          <input type="hidden" id="subjectDepartmentId" name="department_id">
          <div class="modal-body">
            <div class="mb-3">
              <label for="subjectName" class="form-label">Subject Name <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="subjectName" name="subject_name" required>
            </div>
            <div class="mb-3">
              <label for="subjectCode" class="form-label">Subject Code (Optional)</label>
              <input type="text" class="form-control" id="subjectCode" name="subject_code">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Add Subject</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Delete Confirmation Modal -->
  <div class="modal fade" id="deleteTaskModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header bg-danger text-white">
          <h5 class="modal-title">Confirm Delete</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p>Are you sure you want to delete the task "<strong id="deleteTaskTitle"></strong>"?</p>
          <p class="text-danger">This action cannot be undone.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="button" id="confirmDeleteBtn" class="btn btn-danger">Delete Task</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Profile Modal -->
  <div class="modal fade" id="profileModal" tabindex="-1" aria-hidden="true" aria-labelledby="profileModalLabel">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content shadow-lg rounded">
        <div class="modal-header text-white" style="background-color: #374151;">
          <h5 class="modal-title" id="profileModalLabel"><i class="bi bi-person-circle"></i> Profile</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <dl class="row">
            <dt class="col-sm-4 fw-semibold">Full Name</dt>
            <dd class="col-sm-8"><?php echo htmlspecialchars($fullname); ?></dd>

            <dt class="col-sm-4 fw-semibold">Email</dt>
            <dd class="col-sm-8"><?php echo htmlspecialchars($email); ?></dd>

            <dt class="col-sm-4 fw-semibold">Username</dt>
            <dd class="col-sm-8"><?php echo htmlspecialchars($_SESSION['username']); ?></dd>
          </dl>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary shadow-sm" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Create User Modal (for Managers) -->
  <?php if ($userRole === 'Manager'): ?>
  <div class="modal fade" id="createUserModal" tabindex="-1" aria-hidden="true" aria-labelledby="createUserModalLabel">
    <div class="modal-dialog modal-dialog-centered">
      <form id="createUserForm" class="modal-content">
        <div class="modal-header text-white" style="background-color: #374151;">
          <h5 class="modal-title" id="createUserModalLabel"><i class="bi bi-person-plus"></i> Create User</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div id="createUserMsg" class="mb-3"></div>
          <div class="mb-3">
            <label for="new_username" class="form-label">Username <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="new_username" name="username" required />
          </div>
          <div class="mb-3">
            <label for="new_email" class="form-label">Email <span class="text-danger">*</span></label>
            <input type="email" class="form-control" id="new_email" name="email" required />
          </div>
          <div class="mb-3">
            <label for="new_fullname" class="form-label">Full Name <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="new_fullname" name="fullname" required />
          </div>
          <div class="mb-3">
            <label for="new_password" class="form-label">Password <span class="text-danger">*</span></label>
            <input type="password" class="form-control" id="new_password" name="password" required />
          </div>
          <div class="mb-3">
            <label for="new_role" class="form-label">Role <span class="text-danger">*</span></label>
            <select class="form-select" id="new_role" name="role" required>
              <option value="Manager">Manager</option>
              <option value="Worker" selected>Worker</option>
              <option value="Viewer">Viewer</option>
            </select>
          </div>
        </div>
        <div class="modal-footer">
          <button type="submit" class="btn btn-success">Create User</button>
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <footer class="footer py-3 text-center">
    <div class="container">
      <small>Copyright &copy; 2025 CRM SYSTEM Developed by ZEETECH.</small>
    </div>
  </footer>

  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <!-- SweetAlert2 JS -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  

  <script>
    $(document).ready(function() {
      
      // When department filter changes, load subjects for that department
// When department filter changes, load subjects for that department
  $('#departmentFilter').on('change', function() {
    const departmentId = $(this).val();
    if (departmentId) {
        loadSubjects(departmentId, '#subjectFilter');
        $('#subjectFilter').prop('disabled', false);
    } else {
        $('#subjectFilter').html('<option value="">Select Subject</option>').prop('disabled', true);
    }
  });
// Function to load subjects for filter dropdown
function loadSubjectsForFilter(departmentId, selectElement) {
    if (!departmentId) {
        $(selectElement).html('<option value="">Select Subject</option>').prop('disabled', true);
        return;
    }
    
    $.get('custom_tasks.php?api=get_subjects', { department_id: departmentId }, function(response) {
        if (response.status === 'success') {
            let options = '<option value="">All Subjects</option>';
            response.data.forEach(subject => {
                options += `<option value="${subject.id}">${escapeHtml(subject.subject_name)}</option>`;
            });
            $(selectElement).html(options).prop('disabled', false);
        }
    });
}

      
      
      // Global variables
      let currentTaskId = null;
      let currentDepartmentId = null;
      
      // Show alerts modal if there are any
      <?php if (!empty($taskAlerts['overdue']) || !empty($taskAlerts['unviewed'])): ?>
        $('#taskAlertsModal').modal('show');
      <?php endif; ?>
      
      // Load tasks data with filters
      function loadTasks() {
    const department = $('#departmentFilter').val();
    const subject = $('#subjectFilter').val();

    $.get('custom_tasks.php?api=get_tasks', {
        department: department,
        subject: subject
    }, function(response) {
        if (response.status === 'success') {
            renderTasks(response.data);
        } else {
            showAlert('error', 'Failed to load tasks: ' + (response.message || 'Unknown error'));
        }
    }).fail(function() {
        showAlert('error', 'Error loading tasks');
    });
  }
    // Add subject filter to the change event listeners
    $('#subjectFilter').on('change', function() {
        loadTasks();
    });
      
      // Render tasks table
function renderTasks(tasks) {
    let html = '';
    
    tasks.forEach(task => {
        const dueDate = task.due_date ? new Date(task.due_date) : null;
        const finishedDate = task.date_finished ? new Date(task.date_finished) : null;
        const now = new Date();
        let dueClass = '';
        let dueText = '';
        
        if (dueDate) {
            const diffDays = Math.floor((dueDate - now) / (1000 * 60 * 60 * 24));
            
            if (dueDate < now && !['Completed', 'Resolved'].includes(task.status)) {
                dueClass = 'overdue';
                dueText = 'Overdue';
            } else if (diffDays <= 3 && !['Completed', 'Resolved'].includes(task.status)) {
                dueClass = 'due-soon';
                dueText = 'Due soon';
            } else {
                dueText = dueDate.toLocaleDateString();
            }
        }
        
        // Determine priority badge class
        let priorityBadgeClass = '';
        if (task.priority === 'High') priorityBadgeClass = 'badge-high';
        else if (task.priority === 'Medium') priorityBadgeClass = 'badge-medium';
        else if (task.priority === 'Low') priorityBadgeClass = 'badge-low';
        
        html += `
            <tr class="priority-${task.priority.toLowerCase()}">
                <td>${escapeHtml(task.task_number)}</td>
                <td class="task-title">${escapeHtml(task.title)}</td>
                <td>${task.description ? escapeHtml(task.description) : '-'}</td>
                <td>${escapeHtml(task.assigned_to_names)}</td>
                <td>${task.department_name ? escapeHtml(task.department_name) : '-'}</td>
                <td>${task.subject_name ? escapeHtml(task.subject_name) : '-'}</td>
                <td><span class="badge ${priorityBadgeClass}">${task.priority}</span></td>
                <td class="status-${task.status.toLowerCase().replace(' ', '-')}">${task.status}</td>
                <td>
                    ${dueDate ? `
                        <div>${dueDate.toLocaleDateString()}</div>
                        ${!['Completed', 'Resolved'].includes(task.status) ? `<small class="task-due ${dueClass}">${dueText}</small>` : ''}
                    ` : '-'}
                </td>
                <td>${finishedDate ? finishedDate.toLocaleDateString() : '-'}</td>
                <td>${escapeHtml(task.created_by_name)}</td>
                <td>
                    <div class="d-flex gap-2">
                        <button class="btn btn-sm btn-primary edit-task-btn" 
                                data-task-id="${task.id}"
                                data-task-title="${escapeHtml(task.title)}"
                                data-task-description="${escapeHtml(task.description || '')}"
                                data-task-notes="${escapeHtml(task.notes || '')}"
                                data-task-priority="${task.priority}"
                                data-task-status="${task.status}"
                                data-task-assigned-to="${task.assigned_to_names}"
                                data-task-department-id="${task.department_id || ''}"
                                data-task-subject-id="${task.subject_id || ''}"
                                data-task-due-date="${task.due_date ? task.due_date.substring(0, 16) : ''}"
                                data-task-finished-date="${task.date_finished ? task.date_finished.substring(0, 16) : ''}"
                                title="Edit Task">
                            <i class="bi bi-pencil-fill"></i>
                        </button>
                        <button class="btn btn-sm btn-danger delete-task-btn" 
                                data-task-id="${task.id}"
                                data-task-title="${escapeHtml(task.title)}"
                                title="Delete Task">
                            <i class="bi bi-trash-fill"></i>
                        </button>
                        <div class="dropdown d-inline-block">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-lightning-charge"></i>
                            </button>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item quick-action" href="#" data-action="complete" data-task-id="${task.id}">Complete</a></li>
                                <li><a class="dropdown-item quick-action" href="#" data-action="reminder" data-task-id="${task.id}">Reminder</a></li>
                                <li><a class="dropdown-item quick-action" href="#" data-action="incomplete" data-task-id="${task.id}">Incomplete</a></li>
                            </ul>
                        </div>
                    </div>
                </td>
            </tr>
        `;
    });
    
    $('#tasksTableBody').html(html || '<tr><td colspan="12" class="text-center">No tasks found</td></tr>');
}
      
      // Helper function to escape HTML
      function escapeHtml(text) {
        return text ? text.toString()
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;')
          .replace(/'/g, '&#039;') : '';
      }
      
      // Show alert using SweetAlert2
      function showAlert(type, message) {
        const Toast = Swal.mixin({
          toast: true,
          position: 'top-end',
          showConfirmButton: false,
          timer: 3000,
          timerProgressBar: true,
          didOpen: (toast) => {
            toast.addEventListener('mouseenter', Swal.stopTimer)
            toast.addEventListener('mouseleave', Swal.resumeTimer)
          }
        });
        
        Toast.fire({
          icon: type,
          title: message
        });
      }
      
      // Load users for dropdown
   function loadUsers(selectElement, selectedUserIds = [], role = '') {
  $.get('custom_tasks.php?api=get_users', { role: role }, function(response) {
    if (response.status === 'success') {
      let options = role ? '<option value="">All ' + role + 's</option>' : '<option value="">Select User</option>';
      response.data.forEach(user => {
        const selected = selectedUserIds.includes(user.id.toString()) ? 'selected' : '';
        options += `<option value="${user.id}" ${selected}>${escapeHtml(user.fullname)}</option>`;
      });
      $(selectElement).html(options);
    }
  });
}

      
      // Load departments for dropdown
     function loadDepartments(selectElement, selectedDepartmentId = null) {
    $.get('custom_tasks.php?api=get_departments', function(response) {
      if (response.status === 'success') {
        let options = '<option value="">Select Department</option>';
        response.data.forEach(dept => {
          const selected = selectedDepartmentId && dept.id == selectedDepartmentId ? 'selected' : '';
          options += `<option value="${dept.id}" ${selected}>${escapeHtml(dept.name)}</option>`;
        });
        $(selectElement).html(options);
      }
    });
  }
      
      // Load subjects for dropdown based on department
      function loadSubjects(departmentId, selectElement) {
    if (!departmentId) {
      $(selectElement).html('<option value="">Select Subject</option>').prop('disabled', true);
      return;
    }

    $.get('custom_tasks.php?api=get_subjects', { department_id: departmentId }, function(response) {
      if (response.status === 'success') {
        let options = '<option value="">Select Subject</option>';
        response.data.forEach(subject => {
          options += `<option value="${subject.id}">${escapeHtml(subject.subject_name)}</option>`;
        });
        $(selectElement).html(options).prop('disabled', false);
      }
    });
  }
      
      // Load task assignees
      function loadTaskAssignees(taskId, selectElement) {
        $.get('custom_tasks.php?api=get_task_assignees', { task_id: taskId }, function(response) {
          if (response.status === 'success') {
            const selectedUserIds = response.data.map(user => user.id);
            loadUsers(selectElement, selectedUserIds);
          }
        });
      }
      
      // When department changes in add task modal, load subjects
      $('#taskDepartment').on('change', function() {
        const departmentId = $(this).val();
        currentDepartmentId = departmentId;
        loadSubjects(departmentId, '#taskSubject');
      });
      
      // When department changes in edit task modal, load subjects
      $('#editTaskDepartment').on('change', function() {
        const departmentId = $(this).val();
        currentDepartmentId = departmentId;
        loadSubjects(departmentId, '#editTaskSubject', null, true);
      });
      
      // Add subject button click in add task modal
      $('#addSubjectBtn').click(function() {
        const departmentId = $('#taskDepartment').val();
        if (!departmentId) {
          showAlert('error', 'Please select a department first');
          return;
        }
        $('#subjectDepartmentId').val(departmentId);
        $('#addSubjectForm')[0].reset();
        $('#addSubjectModal').modal('show');
      });
      
      // Add subject button click in edit task modal
      $('#editAddSubjectBtn').click(function() {
        const departmentId = $('#editTaskDepartment').val();
        if (!departmentId) {
          showAlert('error', 'Please select a department first');
          return;
        }
        $('#subjectDepartmentId').val(departmentId);
        $('#addSubjectForm')[0].reset();
        $('#addSubjectModal').modal('show');
      });
      
      // Add subject form submission
      $('#addSubjectForm').submit(function(e) {
        e.preventDefault();
        const formData = $(this).serialize() + '&api=add_subject';
        
        $.post('custom_tasks.php', formData, function(response) {
          if (response.status === 'success') {
            showAlert('success', response.message);
            $('#addSubjectModal').modal('hide');
            
            // Add the new subject to the appropriate dropdown
            const subjectSelect = currentTaskId ? '#editTaskSubject' : '#taskSubject';
            $(subjectSelect).append(`<option value="${response.subject_id}" selected>${escapeHtml(response.subject_name)}</option>`);
            $(subjectSelect).trigger('change');
          } else {
            showAlert('error', response.message || 'Failed to add subject');
          }
        }).fail(function() {
          showAlert('error', 'Error adding subject');
        });
      });
      
      // Add task form submission
      $('#addTaskForm').submit(function(e) {
        e.preventDefault();
        const formData = $(this).serializeArray();
        formData.push({name: 'api', value: 'add_task'});
        
        // Convert form data to object
        let formDataObj = {};
        $.each(formData, function(i, field) {
          if (field.name === 'assigned_to[]') {
            if (!formDataObj['assigned_to']) {
              formDataObj['assigned_to'] = [];
            }
            formDataObj['assigned_to'].push(field.value);
          } else {
            formDataObj[field.name] = field.value;
          }
        });
        
        $.ajax({
          url: 'custom_tasks.php',
          type: 'POST',
          data: formDataObj,
          success: function(response) {
            if (response.status === 'success') {
              showAlert('success', response.message);
              $('#addTaskModal').modal('hide');
              $('#addTaskForm')[0].reset();
              loadTasks();
            } else {
              showAlert('error', response.message || 'Failed to add task');
            }
          },
          error: function() {
            showAlert('error', 'Error adding task');
          }
        });
      });
      
      // Edit task button click
     // Edit task button click
$(document).on('click', '.edit-task-btn', function() {
  currentTaskId = $(this).data('task-id');
  
  // Get basic task info from data attributes
  const task = {
    id: currentTaskId,
    title: $(this).data('task-title'),
    description: $(this).data('task-description'),
    notes: $(this).data('task-notes'),
    priority: $(this).data('task-priority'),
    status: $(this).data('task-status'),
    departmentId: $(this).data('task-department-id'),
    subjectId: $(this).data('task-subject-id'),
    dueDate: $(this).data('task-due-date'),
    finishedDate: $(this).data('task-finished-date')
  };

  // Populate the form with basic task info
  $('#editTaskId').val(task.id);
  $('#editTaskTitle').val(task.title);
  $('#editTaskDescription').val(task.description);
  $('#editTaskNotes').val(task.notes);
  $('#editTaskPriority').val(task.priority);
  $('#editTaskStatus').val(task.status);
  $('#editTaskDueDate').val(task.dueDate);
  $('#editTaskFinishedDate').val(task.finishedDate);

  // Load departments and subjects
  loadDepartments('#editTaskDepartment', task.departmentId);
  if (task.departmentId) {
    loadSubjects(task.departmentId, '#editTaskSubject', task.subjectId);
  }

  // First load all users, then load the assigned users for this task
  $.get('custom_tasks.php?api=get_users', function(usersResponse) {
    if (usersResponse.status === 'success') {
      // Now get the assigned users for this task
      $.get('custom_tasks.php?api=get_task_assignees', { task_id: currentTaskId }, function(assigneesResponse) {
        if (assigneesResponse.status === 'success') {
          const assignedUserIds = assigneesResponse.data.map(user => user.id.toString());
          
          // Build the options, marking assigned users as selected
          let options = '';
          usersResponse.data.forEach(user => {
            const selected = assignedUserIds.includes(user.id.toString()) ? 'selected' : '';
            options += `<option value="${user.id}" ${selected}>${escapeHtml(user.fullname)}</option>`;
          });
          
          $('#editTaskAssignedTo').html(options);
        }
      });
    }
  });

  $('#editTaskModal').modal('show');
});

      
      // Edit task form submission
      $('#editTaskForm').submit(function(e) {
        e.preventDefault();
        const formData = $(this).serializeArray();
        formData.push({name: 'api', value: 'update_task'});
        
        // Convert form data to object
        let formDataObj = {};
        $.each(formData, function(i, field) {
          if (field.name === 'assigned_to[]') {
            if (!formDataObj['assigned_to']) {
              formDataObj['assigned_to'] = [];
            }
            formDataObj['assigned_to'].push(field.value);
          } else {
            formDataObj[field.name] = field.value;
          }
        });
        
        $.ajax({
          url: 'custom_tasks.php',
          type: 'POST',
          data: formDataObj,
          success: function(response) {
            if (response.status === 'success') {
              showAlert('success', response.message);
              $('#editTaskModal').modal('hide');
              loadTasks();
            } else {
              showAlert('error', response.message || 'Failed to update task');
            }
          },
          error: function() {
            showAlert('error', 'Error updating task');
          }
        });
      });
      
      // Delete task button click
      $(document).on('click', '.delete-task-btn', function() {
        currentTaskId = $(this).data('task-id');
        $('#deleteTaskTitle').text($(this).data('task-title'));
        $('#deleteTaskModal').modal('show');
      });
      
      // Confirm delete button click
      $('#confirmDeleteBtn').click(function() {
        $('#deleteTaskModal').modal('hide');
        
        $.post('custom_tasks.php', {
          api: 'delete_task',
          task_id: currentTaskId
        }, function(response) {
          if (response.status === 'success') {
            showAlert('success', response.message);
            loadTasks();
          } else {
            showAlert('error', response.message || 'Failed to delete task');
          }
        }).fail(function() {
          showAlert('error', 'Error deleting task');
        });
      });
      
      // Quick action button click
      $(document).on('click', '.quick-action', function(e) {
        e.preventDefault();
        const taskId = $(this).data('task-id');
        const action = $(this).data('action');
        
        $.get('custom_tasks.php?api=quick_action', { 
          task_id: taskId,
          action: action
        }, function(response) {
          if (response.status === 'success') {
            showAlert('success', response.message);
            loadTasks();
          } else {
            showAlert('error', response.message || 'Failed to update task');
          }
        });
      });
      
      // Mark task as viewed
      $(document).on('click', '.mark-viewed-btn', function() {
  const taskId = $(this).data('task-id');
  $.get('custom_tasks.php?api=mark_as_viewed', { task_id: taskId }, function(response) {
    if (response.status === 'success') {
      showAlert('success', response.message);
      $('#taskAlertsModal').modal('hide');
      loadTasks(); // Reload tasks to reflect the "viewed" update
    }
  });
});

$(document).on('click', '.snooze-btn', function() {
  const taskId = $(this).data('task-id');
  const days = $(this).data('days');
  $.get('custom_tasks.php?api=snooze_task', { task_id: taskId, days: days }, function(response) {
    if (response.status === 'success') {
      showAlert('success', response.message);
      $('#taskAlertsModal').modal('hide');
      loadTasks(); // Reload tasks to reflect the snooze
    }
  });
});

      
      // Filter tasks when department or subject filter values change
  $('#departmentFilter, #subjectFilter').on('change', function() {
    loadTasks();
  });
    // Reset filters
  $('#resetFilters').click(function() {
    $('#filterForm')[0].reset();
    $('#subjectFilter').html('<option value="">Select Subject</option>').prop('disabled', true);
    loadTasks();
  });
      
      // When add task modal is shown, load users and departments
      $('#addTaskModal').on('show.bs.modal', function() {
  loadUsers('#taskAssignedTo');
        loadDepartments('#taskDepartment');
        $('#taskSubject').html('<option value="">Select Subject</option>').prop('disabled', true);
      });
      
      loadDepartments('#departmentFilter');
      loadTasks();
    });
  </script>
</body>
</html>