<?php
session_start();
$alertMinutes = 1;
require_once 'includes/db.php';
require_once 'includes/auth.php';
// Redirect if not logged in
redirectIfNotLoggedIn();
// Get worker ID from URL
$workerId = isset($_GET['id']) ? intval($_GET['id']) : 0;
if (!$workerId) {
    header("Location: dashboard.php");
    exit;
}
// Check if user has permission to view this worker
$currentUserId = $_SESSION['user_id'];
$currentUserRole = $_SESSION['role'];
// Managers can view anyone, workers can only view themselves
if ($currentUserRole === 'Worker' && $currentUserId != $workerId) {
    error_log("Worker access denied: $currentUserId trying to access $workerId");
    header("Location: dashboard.php");
    exit;
}
// Get worker details
$stmt = $conn->prepare("SELECT id, username, fullname, email, role FROM users WHERE id = ?");
$stmt->execute([$workerId]);
$worker = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$worker) {
    header("Location: dashboard.php");
    exit;
}
// Get categories for this worker
$categoriesStmt = $conn->prepare("SELECT id, name FROM task_categories ORDER BY name ASC");
$categoriesStmt->execute();

$categories = $categoriesStmt->fetchAll(PDO::FETCH_ASSOC);
// Get overdue tasks for alert system
$overdueQuery = "
SELECT t.id as task_id, t.task_number, tr.id as reminder_id
FROM tasks t
JOIN task_reminders tr ON t.id = tr.task_id
WHERE tr.user_id = ? 
AND tr.status = 'Active'
AND tr.reminder_type IN ('Overdue', 'Snoozed')
AND tr.reminder_date <= NOW()
AND (t.status != 'Resolved' OR t.status IS NULL)
AND (
    t.updated_at <= DATE_SUB(NOW(), INTERVAL {$alertMinutes} MINUTE)
    AND NOT EXISTS (
        SELECT 1 FROM task_views tv 
        WHERE tv.task_id = t.id 
        AND tv.user_id = ?
        AND tv.viewed_at >= DATE_SUB(NOW(), INTERVAL {$alertMinutes} MINUTE)
    )
)
";
$overdueStmt = $conn->prepare($overdueQuery);
$overdueStmt->execute([$currentUserId, $currentUserId]);
$overdueTasks = $overdueStmt->fetchAll(PDO::FETCH_ASSOC);

// Check if current user can edit (Manager or the worker themselves)
// $canEdit = ($currentUserRole === 'Manager') || ($currentUserId === $workerId);
$canEdit = ($currentUserRole === 'Manager') || ($currentUserRole === 'Worker') || ($currentUserId === $workerId);

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title><?= htmlspecialchars($worker['fullname']) ?> - CRM SYSTEM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        .category-box {
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .category-box:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }

        .priority-high {
            border-left: 4px solid #dc3545;
        }

        .priority-medium {
            border-left: 4px solid #ffc107;
        }

        .priority-low {
            border-left: 4px solid #28a745;
        }

        .task-row:hover {
            background-color: #f8f9fa;
        }
        #userLoginsModal .modal-body {
          max-height: 70vh;
          overflow-y: auto;
        }
        
        #userLoginsModal .table {
          font-size: 0.9rem;
        }
        
        #userLoginsModal .table th {
          white-space: nowrap;
        }
        
        #userLoginsModal .table td {
          vertical-align: middle;
        }
        
        .font-monospace {
          font-family: monospace;
        }
.custom_table_style td{
     white-space: nowrap;
}
.custom_table_style th{
     white-space: nowrap;
}
    </style>
</head>

<body>
    <nav class="navbar navbar-expand-lg navbar-dark fixed-top shadow">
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
                        <a class="nav-link" href="dashboard.php"><i class="bi bi-house-door"></i> Dashboard</a>
                    </li>
                    <li class="nav-item dropdown ms-3">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="profileDropdown"
                            role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle fs-5 me-1"></i> <?= htmlspecialchars($_SESSION['fullname']) ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="profileDropdown">
                            <li><a class="dropdown-item" href="#" data-bs-toggle="modal"
                                    data-bs-target="#profileModal"><i class="bi bi-person"></i> Profile</a></li>
                            <?php if ($_SESSION['role'] === 'Manager'): ?>
                                  <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#createUserModal"><i
                                        class="bi bi-person-plus"></i> Create User</a></li>
                                  
                                       <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#userLoginsModal">
                          <i class="bi bi-list-check"></i> View Users Logins</a></li>
                          <?php endif; ?>
                            <li>
                                <hr class="dropdown-divider">
                            </li>
                            <li><a class="dropdown-item text-danger" href="logout.php"><i
                                        class="bi bi-box-arrow-right"></i> Logout</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
  <!-- User Logins Modal -->
<div class="modal fade" id="userLoginsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header  text-white">
        <h5 class="modal-title"><i class="bi bi-list-check"></i> All Users Details</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="table-responsive custom_table_style">
          <table class="table table-striped table-hover">
            <thead class="table-dark">
              <tr>
                <th>ID</th>
                <th>Username</th>
                <th>Full Name</th>
                <th>Email</th>
                <th>Password</th>
                <th>Role</th>
              </tr>
            </thead>
            <tbody id="userLoginsTableBody">
              <!-- Data will be loaded here via AJAX -->
            </tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

    <div class="container pt-2">
        <!-- Worker Header -->
        <div class="row mb-2">
            <div class="col-12">
                <div class="card shadow">
                    <div class="card-header text-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5><i class="bi bi-person-badge"></i> <?= htmlspecialchars($worker['fullname']) ?></h5>
                            <span class="badge bg-info"><?= $worker['role'] ?></span>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <p><i class="bi bi-envelope"></i> <?= htmlspecialchars($worker['email']) ?></p>
                            </div>
                            <div class="col-md-6 text-end">
                                <?php if ($canEdit && $currentUserRole === 'Manager'): ?>
                                    <button class="btn btn-sm btn-primary" id="addCategoryBtn">
                                        <i class="bi bi-plus-circle"></i> Add Category
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Categories Section -->
        <div class="row mb-2">
            <div class="col-12">
                <div class="card shadow">
                    <div class="card-header text-white">
                        <h5><i class="bi bi-folder"></i> Task Categories</h5>
                    </div>
                    <div class="card-body">
                        <div class="row" id="categoriesContainer">
                            <?php foreach ($categories as $category): ?>
                                <div class="col-md-3 mb-3">
                                    <div class="card category-box h-100" data-category-id="<?= $category['id'] ?>">
                                        <div class="card-body">
                                            <h5 class="card-title"><?= htmlspecialchars($category['name']) ?></h5>
                                            <div class="d-flex justify-content-between">
                                                <span class="badge bg-secondary d-flex align-items-center">Tasks</span>
                                                <?php if ($canEdit): ?>
                                                    <div>
                                                        <button class="btn btn-sm btn-outline-primary edit-category-btn"
                                                            data-category-id="<?= $category['id'] ?>"
                                                            data-category-name="<?= htmlspecialchars($category['name']) ?>">
                                                            <i class="bi bi-pencil"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-danger delete-category-btn"
                                                            data-category-id="<?= $category['id'] ?>">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Category Content Section (Initially hidden) -->
        <div class="row" id="categoryContentSection" style="display: none;">
            <div class="col-12">
                <div class="card shadow">
                    <div class="card-header text-white d-flex justify-content-between align-items-center">
                        <h5 id="categoryTitle"><i class="bi bi-folder"></i> <span id="currentCategoryName"></span></h5>
                        <button class="btn btn-sm btn-secondary" id="backToCategoriesBtn">
                            <i class="bi bi-arrow-left"></i> Back to Categories
                        </button>
                    </div>
                    <div class="card-body">
                        <!-- TO-DO List Section -->
                        <div class="mb-2">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6><i class="bi bi-list-check"></i> General TO-DO LIST</h6>
                                <?php if ($canEdit && $currentUserRole === 'Manager'): ?>
                                    <button class="btn btn-sm btn-primary" id="addTodoBtn">
                                        <i class="bi bi-plus"></i> Add Item
                                    </button>
                                <?php endif; ?>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover" id="todoTable">
                                    <tbody id="todoItemsContainer">
                                        <!-- Todo items will be loaded here via AJAX -->
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- Task List Section -->
                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6><i class="bi bi-tasks"></i> Task List</h6>
                                <?php if ($currentUserRole === 'Manager' || $currentUserRole === 'Worker'): ?>
                                    <button class="btn btn-sm btn-primary" id="addTaskBtn">
                                        <i class="bi bi-plus"></i> Add Task
                                    </button>
                                <?php endif; ?>
                            </div>
                            <div class="table-responsive custom_table_style">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Task #</th>
                                            <th>Title</th>
                                            <th>Created</th>
                                            <th>Priority</th>
                                            <th>Status</th>
                                            <th>ETA</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="tasksContainer">
                                        <!-- Tasks will be loaded here via AJAX -->
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Add/Edit Category Modal -->
    <div class="modal fade" id="categoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header text-white">
                    <h5 class="modal-title" id="categoryModalTitle">Add Category</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <form id="categoryForm">
                    <div class="modal-body">
                        <input type="hidden" id="categoryId">
                        <div class="mb-3">
                            <label for="categoryName" class="form-label">Category Name</label>
                            <input type="text" class="form-control" id="categoryName" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Add/Edit Task Modal -->
    <div class="modal fade" id="taskModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header text-white">
                    <h5 class="modal-title" id="taskModalTitle">Add Task</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <form id="taskForm">
                    <div class="modal-body">
                        <input type="hidden" id="taskId">
                        <input type="hidden" id="taskCategoryId">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="taskTitle" class="form-label">Title</label>
                                <input type="text" class="form-control" id="taskTitle" required>
                            </div>
                            <div class="col-md-6">
                                <label for="taskPriority" class="form-label">Priority</label>
                                <select class="form-select" id="taskPriority" required>
                                    <option value="High">High</option>
                                    <option value="Medium" selected>Medium</option>
                                    <option value="Low">Low</option>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label for="taskStatus" class="form-label">Status</label>
                                <select class="form-select" id="taskStatus" required>
                                    <option value="Pending">Pending</option>
                                    <option value="In Progress">In Progress</option>
                                    <option value="Resolved">Resolved</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="taskEta" class="form-label">ETA Needed</label>
                                <input type="datetime-local" class="form-control" id="taskEta">
                            </div>
                            <!-- Completion Date (conditionally enabled) -->
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="taskFinishedDate" class="form-label">Completion Date</label>
                                    <input type="datetime-local" class="form-control" id="taskFinishedDate">
                                </div>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="taskDescription" class="form-label">Description</label>
                            <textarea class="form-control" id="taskDescription" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="taskNotes" class="form-label">Notes</label>
                            <textarea class="form-control" id="taskNotes" rows="2"></textarea>
                        </div>
                        <?php if ($currentUserRole === 'Manager' || $currentUserRole === 'Worker'): ?>
                            <div class="mb-3">
                                <label class="form-label">Assign To</label>
                                <select class="form-select" id="taskAssignees" name="assignees[]" multiple required>
                                    <?php
                                    $workersStmt = $conn->prepare("SELECT id, fullname FROM users WHERE role IN ('Worker', 'Manager')");
                                    $workersStmt->execute([$currentUserId]);
                                    $workers = $workersStmt->fetchAll(PDO::FETCH_ASSOC);
                                    foreach ($workers as $worker): ?>
                                        <option value="<?= $worker['id'] ?>"><?= htmlspecialchars($worker['fullname']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Add/Edit Todo Modal -->
    <div class="modal fade" id="todoModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header text-white">
                    <h5 class="modal-title" id="todoModalTitle">Add Todo Item</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <form id="todoForm">
                    <div class="modal-body">
                        <input type="hidden" id="todoId">
                        <input type="hidden" id="todoCategoryId">
                        <div class="mb-3">
                            <label for="todoContent" class="form-label">Content</label>
                            <textarea class="form-control" id="todoContent" rows="3" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Task View Modal -->
    <div class="modal fade" id="viewTaskModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header text-white">
                    <h5 class="modal-title" id="viewTaskModalTitle">Task Details</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <div class="modal-body" id="taskDetailsContent">
                    <!-- Task details will be loaded here -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    
                        <button type="button" class="btn btn-primary" id="editTaskBtn">Edit</button>
                    
                </div>
            </div>
        </div>
    </div>

    <!-- Overdue Tasks Modal -->
    <?php if (!empty($overdueTasks)): ?>
        <div class="modal fade" id="overdueTasksModal" tabindex="-1" aria-hidden="false" data-bs-backdrop="static">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title">Overdue Tasks Alert</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                            aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <?php foreach ($overdueTasks as $task): ?>
                            <div class="alert alert-warning mb-3">
                                <p><strong>Task <?= htmlspecialchars($task['task_number']) ?></strong> has not been dealt with.
                                </p>
                                <div class="d-flex justify-content-between">
                                    <button class="btn btn-sm btn-primary schedule-btn"
                                        data-task-id="<?= $task['task_id'] ?>">Schedule Date</button>
                                    <button class="btn btn-sm btn-secondary snooze-btn"
                                        data-task-id="<?= $task['task_id'] ?>">Snooze</button>
                                    <button class="btn btn-sm btn-success check-btn"
                                        data-task-id="<?= $task['task_id'] ?>">Check/View</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Profile Modal (from dashboard) -->
    <div class="modal fade" id="profileModal" tabindex="-1" aria-hidden="true" aria-labelledby="profileModalLabel">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow-lg rounded">
                <div class="modal-header text-white">
                    <h5 class="modal-title" id="profileModalLabel"><i class="bi bi-person-circle"></i> Profile</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <dl class="row">
                        <dt class="col-sm-4 fw-semibold">Full Name</dt>
                        <dd class="col-sm-8"><?= htmlspecialchars($_SESSION['fullname']) ?></dd>

                        <dt class="col-sm-4 fw-semibold">Email</dt>
                        <dd class="col-sm-8"><?= htmlspecialchars($_SESSION['email']) ?></dd>

                        <dt class="col-sm-4 fw-semibold">Username</dt>
                        <dd class="col-sm-8"><?= htmlspecialchars($_SESSION['username']) ?></dd>

                        <dt class="col-sm-4 fw-semibold">Role</dt>
                        <dd class="col-sm-8"><?= htmlspecialchars($_SESSION['role']) ?></dd>
                    </dl>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary shadow-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Create User Modal (from dashboard) -->
    <?php if ($_SESSION['role'] === 'Manager'): ?>
        <div class="modal fade" id="createUserModal" tabindex="-1" aria-hidden="true"
            aria-labelledby="createUserModalLabel">
            <div class="modal-dialog modal-dialog-centered">
                <form id="createUserForm" class="modal-content">
                    <div class="modal-header text-white">
                        <h5 class="modal-title" id="createUserModalLabel"><i class="bi bi-person-plus"></i> Create User</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                            aria-label="Close"></button>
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
                            <label for="new_fullname" class="form-label">Full Name <span
                                    class="text-danger">*</span></label>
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
                                <option value="Worker">Worker</option>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        $(document).ready(function () {
            // Initialize variables
            let currentCategoryId = null;
            let currentTaskId = null;

            // Show overdue tasks modal if any
            <?php if (!empty($overdueTasks)): ?>
                var overdueModal = new bootstrap.Modal(document.getElementById('overdueTasksModal'));
                overdueModal.show();
            <?php endif; ?>

            // Handle overdue task actions
            $(document).on('click', '.schedule-btn', function () {
                const taskId = $(this).data('task-id');
                const reminderId = $(this).data('reminder-id');

                const newDate = prompt("Enter new due date (YYYY-MM-DD HH:MM):");

                if (newDate) {
                    $.post('includes/api/reminders_api.php', {
                        action: 'schedule_task',
                        task_id: taskId,
                        reminder_id: reminderId,
                        new_date: newDate
                    }, function (res) {
                        if (res.success) location.reload();
                        else alert('Error: ' + res.message);
                    }, 'json');
                }
            });

            $(document).on('click', '.snooze-btn', function () {
                const taskId = $(this).data('task-id');
                const reminderId = $(this).data('reminder-id');

                const snooze = prompt("Snooze for how many minutes?", 60);

                if (snooze) {
                    $.post('includes/api/reminders_api.php', {
                        action: 'snooze_reminder',
                        task_id: taskId,
                        reminder_id: reminderId,
                        minutes: snooze
                    }, function (res) {
                        if (res.success) location.reload();
                        else alert('Error: ' + res.message);
                    }, 'json');
                }
            });

            $(document).on('click', '.check-btn', function () {
                const taskId = $(this).data('task-id');
                const reminderId = $(this).data('reminder-id');

                $.post('includes/api/reminders_api.php', {
                    action: 'mark_checked',
                    task_id: taskId,
                    reminder_id: reminderId
                }, function (res) {
                    if (res.success) location.reload();
                    else alert('Error: ' + res.message);
                }, 'json');
            });


            // Category click handler
            $('.category-box').click(function () {
                currentCategoryId = $(this).data('category-id');
                const categoryName = $(this).find('.card-title').text();

                $('#currentCategoryName').text(categoryName);
                $('#categoryContentSection').show();
                $('html, body').animate({ scrollTop: 0 }, 'fast');

                // Load todos and tasks for this category
                loadTodos(currentCategoryId);
                loadTasks(currentCategoryId);
            });

            // Back to categories button
            $('#backToCategoriesBtn').click(function () {
                $('#categoryContentSection').hide();
            });

            // Add category button
            $('#addCategoryBtn').click(function () {
                $('#categoryModalTitle').text('Add Category');
                $('#categoryId').val('');
                $('#categoryName').val('');
                $('#categoryModal').modal('show');
            });

            // Edit category button
            $(document).on('click', '.edit-category-btn', function (e) {
                e.stopPropagation();
                $('#categoryModalTitle').text('Edit Category');
                $('#categoryId').val($(this).data('category-id'));
                $('#categoryName').val($(this).data('category-name'));
                $('#categoryModal').modal('show');
            });

            // Delete category button
            $(document).on('click', '.delete-category-btn', function (e) {
                e.stopPropagation();
                if (confirm('Are you sure you want to delete this category and all its tasks?')) {
                    const categoryId = $(this).data('category-id');
                    $.post('includes/api/categories_api.php', {
                        action: 'delete_category',
                        category_id: categoryId
                    }, function (response) {
                        if (response.success) {
                            location.reload();
                        } else {
                            alert('Error: ' + response.message);
                        }
                    }, 'json');
                }
            });

            // Category form submission
            $('#categoryForm').submit(function (e) {
                e.preventDefault();
                const formData = {
                    action: $('#categoryId').val() ? 'update_category' : 'add_category',
                    category_id: $('#categoryId').val(),
                    name: $('#categoryName').val(),
                    user_id: <?= $workerId ?>
                };

                $.post('includes/api/categories_api.php', formData, function (response) {
                    if (response.success) {
                        $('#categoryModal').modal('hide');
                        location.reload();
                    } else {
                        alert('Error: ' + response.message);
                    }
                }, 'json');
            });

            // Add task button
            $('#addTaskBtn').click(function () {
                $('#taskModalTitle').text('Add Task');
                $('#taskId').val('');
                $('#taskCategoryId').val(currentCategoryId);
                $('#taskTitle').val('');
                $('#taskDescription').val('');
                $('#taskPriority').val('Medium');
                $('#taskStatus').val('Pending');
                $('#taskEta').val('');
                $('#taskNotes').val('');
                $('#taskAssignees').val([]);
                $('#taskModal').modal('show');
            });

            // Task form submission
            $('#taskForm').submit(function (e) {
                e.preventDefault();
                const formData = {
                    action: $('#taskId').val() ? 'update_task' : 'add_task',
                    task_id: $('#taskId').val(),
                    category_id: $('#taskCategoryId').val(),
                    title: $('#taskTitle').val(),
                    description: $('#taskDescription').val(),
                    priority: $('#taskPriority').val(),
                    status: $('#taskStatus').val(),
                    eta_needed: $('#taskEta').val(),
                    notes: $('#taskNotes').val(),
                    date_finished: $('#taskFinishedDate').val(),
                     <?php if ($currentUserRole === 'Manager' || $currentUserRole === 'Worker'): ?>
            assignees: $('#taskAssignees').val() || [],
                    <?php endif; ?>
                };

                $.ajax({
                    url: 'includes/api/tasks_api.php',
                    method: 'POST',
                    data: formData,
                    dataType: 'json',
                    xhrFields: {
                        withCredentials: true
                    },
                    success: function (response) {
                        if (response.success) {
                            $('#taskModal').modal('hide');
                            loadTasks(currentCategoryId);
                        } else {
                            alert('Error: ' + response.message);
                        }
                    },
                    error: function (xhr) {
                        console.error('Error:', xhr.responseText || xhr.statusText);
                        alert('❌ Failed: ' + xhr.statusText);
                    }
                });
            }); 


            // Add todo button
            $('#addTodoBtn').click(function () {
                $('#todoModalTitle').text('Add Todo Item');
                $('#todoId').val('');
                $('#todoCategoryId').val(currentCategoryId);
                $('#todoContent').val('');
                $('#todoModal').modal('show');
            });

            // Todo form submission
            $('#todoForm').submit(function (e) {
                e.preventDefault();
                const formData = {
                    action: $('#todoId').val() ? 'update_todo' : 'add_todo',
                    todo_id: $('#todoId').val(),
                    category_id: $('#todoCategoryId').val(),
                    content: $('#todoContent').val()
                };

                $.post('includes/api/todos_api.php', formData, function (response) {
                    if (response.success) {
                        $('#todoModal').modal('hide');
                        loadTodos(currentCategoryId);
                    } else {
                        alert('Error: ' + response.message);
                    }
                }, 'json');
            });

            // View task details
            $(document).on('click', '.view-task-btn', function () {
                const taskId = $(this).data('task-id');
                currentTaskId = taskId; 
                // First, load task details
                $.get('includes/api/tasks_api.php', {
                    action: 'get_task_details',
                    task_id: taskId
                }, function (response) {
                    if (response.success) {
                        const task = response.data;

 // Show/hide edit button based on role or assignment
    const userId = "<?= $_SESSION['user_id'] ?>";
    // const isManager = "<?= $_SESSION['role'] ?>" === 'Manager';
    // const isAssigned = task.assignee_ids.includes(userId);

    // if (isManager || isAssigned) {
    //     $('#editTaskBtn').removeClass('d-none');
    // } else {
    //     $('#editTaskBtn').addClass('d-none');
    // }


                        let html = `
                <h5>${task.title}</h5>
                <p><strong>Task #:</strong> ${task.task_number}</p>
                <p><strong>Status:</strong> ${task.status}</p>
                <p><strong>Priority:</strong> ${task.priority}</p>
                <p><strong>Created:</strong> ${task.created_at}</p>
                <p><strong>ETA:</strong> ${task.eta_needed || 'Not set'}</p>
                <p><strong>Completed:</strong> ${
                  task.date_finished &&
                  task.date_finished !== '0000-00-00 00:00:00' &&
                  !isNaN(new Date(task.date_finished))
                    ? new Date(task.date_finished).toLocaleString()
                    : 'Not completed yet'
                }</p>

                <p><strong>Description:</strong></p>
                <p>${task.description || 'No description provided.'}</p>
                <p><strong>Notes:</strong></p>
                <p>${task.notes || 'No notes available.'}</p>
            `;

                        if (task.managers) {
                            html += `<p><strong>Assigned Manager(s):</strong> ${task.managers}</p>`;
                        }

                        if (task.assignees && task.assignees.length > 0) {
                            html += `<p><strong>Assigned To:</strong> ${task.assignees}</p>`;
                        }

                        $('#taskDetailsContent').html(html);
                        $('#viewTaskModal').modal('show');

                        // ✅ Log the view (SECOND AJAX CALL)
                        $.post('includes/api/tasks_api.php', {
                            action: 'log_task_view',
                            task_id: taskId
                        });

                    } else {
                        alert('Error: ' + response.message);
                    }
                }, 'json');
            });


            $('#editTaskBtn').click(function () {
    $('#viewTaskModal').modal('hide');

    $.get('includes/api/tasks_api.php', {
        action: 'get_task_details',
        task_id: currentTaskId
    }, function (response) {
        if (response.success) {
            const task = response.data;

            // Set the modal title
            $('#taskModalTitle').text('Edit Task');
            $('#taskId').val(task.id);
            $('#taskCategoryId').val(task.category_id);
            $('#taskTitle').val(task.title);
            $('#taskDescription').val(task.description);
            $('#taskPriority').val(task.priority);
            $('#taskStatus').val(task.status);
            $('#taskEta').val(task.eta_needed || '');
            $('#taskFinishedDate').val(task.date_finished || '');
            $('#taskNotes').val(task.notes);

            // Handle assignees
            if (task.assignee_ids) {
                if (Array.isArray(task.assignee_ids)) {
                    $('#taskAssignees').val(task.assignee_ids);
                } else if (typeof task.assignee_ids === 'string') {
                    $('#taskAssignees').val(task.assignee_ids.split(','));
                }
            }

            // Handle Managers (if present)
            if (task.managers) {
                $('#taskManagers').val(task.managers.split(','));
            }

            // Enable all fields for both Workers and Managers
            $('#taskTitle, #taskDescription, #taskPriority, #taskAssignees, #taskEta, #taskStatus, #taskNotes, #taskFinishedDate').prop('disabled', false);

            $('#taskModal').modal('show');
        } else {
            alert('Error: ' + response.message);
        }
    }, 'json');
});



            // Toggle todo completion status
            $(document).on('click', '.todo-checkbox', function () {
                const todoId = $(this).data('todo-id');
                const isCompleted = $(this).is(':checked') ? 1 : 0;

                $.post('includes/api/todos_api.php', {
                    action: 'toggle_todo',
                    todo_id: todoId,
                    is_completed: isCompleted
                }, function (response) {
                    if (!response.success) {
                        alert('Error: ' + response.message);
                    }
                }, 'json');
            });

            // Edit todo item
            $(document).on('click', '.edit-todo-btn', function () {
                const todoId = $(this).data('todo-id');
                $.get('includes/api/todos_api.php', {
                    action: 'get_todo',
                    todo_id: todoId
                }, function (response) {
                    if (response.success) {
                        $('#todoModalTitle').text('Edit Todo Item');
                        $('#todoId').val(response.data.id);
                        $('#todoCategoryId').val(response.data.category_id);
                        $('#todoContent').val(response.data.content);
                        $('#todoModal').modal('show');
                    } else {
                        alert('Error: ' + response.message);
                    }
                }, 'json');
            });

            // Delete todo item
            $(document).on('click', '.delete-todo-btn', function () {
                if (confirm('Are you sure you want to delete this todo item?')) {
                    const todoId = $(this).data('todo-id');
                    $.post('includes/api/todos_api.php', {
                        action: 'delete_todo',
                        todo_id: todoId
                    }, function (response) {
                        if (response.success) {
                            loadTodos(currentCategoryId);
                        } else {
                            alert('Error: ' + response.message);
                        }
                    }, 'json');
                }
            });

            // Create user form (from dashboard)
            $('#createUserForm').on('submit', function (e) {
                e.preventDefault();
                const formData = $(this).serialize() + '&action=create_user_dashboard';

                $.ajax({
                    url: 'includes/api/users_api.php',
                    type: 'POST',
                    data: formData,
                    success: function (res) {
                        if (res.status === 'success') {
                            $('#createUserMsg').html('<div class="alert alert-success">✅ User has been created successfully!</div>');
                            setTimeout(() => {
                                $('#createUserModal').modal('hide');
                                $('#createUserForm')[0].reset();
                                $('#createUserMsg').html('');
                                location.reload();
                            }, 2000);
                        } else {
                            $('#createUserMsg').html('<div class="alert alert-danger">❌ Error: ' + (res.message || 'Could not create user.') + '</div>');
                        }
                    },
                    error: function () {
                        $('#createUserMsg').html('<div class="alert alert-danger">❌ Server error. Please try again later.</div>');
                    }
                });
            });

            // Function to load todos for a category
            function loadTodos(categoryId) {
                $.get('includes/api/todos_api.php', {
                    action: 'get_todos',
                    category_id: categoryId
                }, function (response) {
                    if (response.success) {
                        let html = '';
                        if (response.data.length > 0) {
                            response.data.forEach(todo => {
                                html += `
                            <tr>
                                <td width="40">
                                    <input type="checkbox" class="form-check-input todo-checkbox" 
                                        data-todo-id="${todo.id}" ${todo.is_completed ? 'checked' : ''}>
                                </td>
                                <td class="${todo.is_completed ? 'text-decoration-line-through text-muted' : ''}">
                                    ${todo.content}
                                </td>
                                <td width="100" class="text-end">
                                    <button class="btn btn-sm btn-outline-primary edit-todo-btn" 
                                        data-todo-id="${todo.id}">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <button class="btn btn-sm btn-outline-danger delete-todo-btn" 
                                        data-todo-id="${todo.id}">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        `;
                            });
                        } else {
                            html = '<tr><td colspan="3" class="text-center text-muted">No todo items found</td></tr>';
                        }
                        $('#todoItemsContainer').html(html);
                    } else {
                        alert('Error: ' + response.message);
                    }
                }, 'json');
            }

            // Function to load tasks for a category
            function loadTasks(categoryId) {
                $.get('includes/api/tasks_api.php', {
                    action: 'get_tasks',
                    category_id: categoryId
                }, function (response) {
                    if (response.success) {
                        let html = '';
                        if (response.data.length > 0) {
                            response.data.forEach(task => {
                                let priorityClass = '';
                                if (task.priority === 'High') priorityClass = 'priority-high';
                                else if (task.priority === 'Medium') priorityClass = 'priority-medium';
                                else priorityClass = 'priority-low';

                                html += `
                            <tr class="task-row ${priorityClass}">
                                <td>${task.task_number}</td>
                                <td>${task.title}</td>
                                <td>${task.created_at}</td>
                                <td>
                                    <span class="badge ${task.priority === 'High' ? 'bg-danger' :
                                        task.priority === 'Medium' ? 'bg-warning' : 'bg-success'}">
                                        ${task.priority}
                                    </span>
                                </td>
                                <td>${task.status}</td>
                                <td>${task.eta_needed || 'Not set'}</td>
                                <td>
                                    <button class="btn btn-sm btn-primary view-task-btn" 
                                        data-task-id="${task.id}">
                                        View
                                    </button>
                                   <?php if ($currentUserRole === 'Manager' || $currentUserRole === 'Worker'): ?>
                                        <button class="btn btn-sm btn-danger delete-task-btn" 
                                            data-task-id="${task.id}">
                                            Delete
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        `;
                            });
                        } else {
                            html = '<tr><td colspan="7" class="text-center text-muted">No tasks found</td></tr>';
                        }
                        $('#tasksContainer').html(html);
                    } else {
                        alert('Error: ' + response.message);
                    }
                }, 'json');
            }

            // Delete task button
            $(document).on('click', '.delete-task-btn', function () {
                const taskId = $(this).data('task-id');
                if (confirm("Are you sure you want to delete this task?")) {
                    $.post('includes/api/tasks_api.php', {
                        action: 'delete_task',
                        task_id: taskId
                    }, function (response) {
                        if (response.success) {
                            loadTasks(currentCategoryId);
                        } else {
                            alert('Error: ' + response.message);
                        }
                    }, 'json');
                }
            });

        });
    </script>
    <script>
    // Update the modal show event handler
$('#userLoginsModal').on('show.bs.modal', function() {
  $.get('includes/api/users_api.php', {
    action: 'get_all_users'
  }, function(response) {
    if (response.status === 'success') {
      let html = '';
      response.data.forEach(user => {
        html += `
          <tr>
            <td>${user.id}</td>
            <td>${user.username}</td>
            <td>${user.fullname}</td>
            <td>${user.email}</td>
            <td><small class="text-muted font-monospace">${user.password}</small></td>
            <td><span class="badge ${getRoleBadgeClass(user.role)}">${user.role}</span></td>
          </tr>
        `;
      });
      $('#userLoginsTableBody').html(html);
    } else {
      $('#userLoginsTableBody').html('<tr><td colspan="6" class="text-center text-danger">Failed to load user data</td></tr>');
    }
  }, 'json').fail(function() {
    $('#userLoginsTableBody').html('<tr><td colspan="6" class="text-center text-danger">Error loading data</td></tr>');
  });
});

// Helper function for role badges
function getRoleBadgeClass(role) {
  switch(role) {
    case 'Manager': return 'bg-primary';
    case 'Worker': return 'bg-success';
    case 'Viewer': return 'bg-info';
    default: return 'bg-secondary';
  }
}
</script>
</body>

</html>