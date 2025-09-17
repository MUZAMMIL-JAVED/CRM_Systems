<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$currentUserId = $_SESSION['user_id'] ?? 0;
$fullname = $_SESSION['fullname'] ?? 'Admin User';
$email = $_SESSION['email'] ?? 'admin@example.com';
$userRole = $_SESSION['role'] ?? 'Worker';

// Fetch tasks based on user role or other parameters
$tasksQuery = "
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
    GROUP BY ct.id
    ORDER BY ct.due_date ASC, ct.priority DESC
";
$tasksStmt = $conn->prepare($tasksQuery);
$tasksStmt->execute();
$tasks = $tasksStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch departments for the filter dropdown
$departmentsStmt = $conn->query("SELECT id, name FROM departments ORDER BY name");
$departments = $departmentsStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch subjects for the filter dropdown
$subjectsStmt = $conn->query("SELECT id, subject_name FROM department_subjects ORDER BY subject_name");
$subjects = $subjectsStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch users for the worker filter dropdown
$workersStmt = $conn->query("SELECT id, fullname FROM users WHERE role IN ('Worker', 'Manager') ORDER BY fullname");
$workers = $workersStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Tasks Overview | CRM SYSTEM</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />
  <link rel="stylesheet" href="assets/css/style.css">
  <!-- SweetAlert2 CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  <style>
    /* Color Tags for Priority Levels */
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
    /* Priority Levels - Badge Color */
    .badge-high {
      background-color: #f44336; /* Red for High priority */
      color: white;
    }
    .badge-medium {
      background-color: #ffc107; /* Yellow for Medium priority */
      color: black;
    }
    .badge-low {
      background-color: #4caf50; /* Green for Low priority */
      color: white;
    }

    /* Color Tags for Status */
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
    .quick-action-btn {
      padding: 0.25rem 0.5rem;
      font-size: 0.75rem;
      margin-right: 0.25rem;
    }
  </style>
</head>

<body>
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
            <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'workers.php') ? 'active' : ''; ?>" href="workers.php">
              <i class="bi bi-people-fill me-1"></i> Workers
            </a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'departments.php') ? 'active' : ''; ?>" href="departments.php">
              <i class="bi bi-building me-1"></i> Departments
            </a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?php echo (basename($_SERVER['PHP_SELF']) == 'custom_tasks.php') ? 'active' : ''; ?>" href="custom_tasks.php">
              <i class="bi bi-list-task me-1"></i> Tasks
            </a>
          </li>
          <li class="nav-item dropdown ms-3">
            <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="profileDropdown" role="button"
              data-bs-toggle="dropdown" aria-expanded="false">
              <i class="bi bi-person-circle fs-5 me-1"></i> <?php echo htmlspecialchars($fullname); ?>
            </a>
            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="profileDropdown">
              <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#profileModal"><i
                    class="bi bi-person"></i> Profile</a></li>
              <li>
                <hr class="dropdown-divider">
              </li>
              <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a></li>
            </ul>
          </li>
        </ul>
      </div>
    </div>
  </nav>

  <div class="container pt-3">
    <h2 class="mb-4"><i class="bi bi-list-task me-2"></i> Tasks Overview</h2>

    <!-- Filter Section (in one row) -->
    <div class="filter-section mb-4">
      <form id="filterForm">
        <div class="row g-3">
          <div class="col-md-2">
            <label for="searchInput" class="form-label">Search</label>
            <input type="text" class="form-control" id="searchInput" placeholder="Search tasks...">
          </div>
          <div class="col-md-2">
            <label for="statusFilter" class="form-label">Status</label>
            <select class="form-select" id="statusFilter">
              <option value="">All Statuses</option>
              <option value="Pending">Pending</option>
              <option value="In Progress">In Progress</option>
              <option value="Resolved">Resolved</option>
              <option value="Completed">Completed</option>
              <option value="Cancelled">Cancelled</option>
            </select>
          </div>
          <div class="col-md-2">
            <label for="priorityFilter" class="form-label">Priority</label>
            <select class="form-select" id="priorityFilter">
              <option value="">All Priorities</option>
              <option value="High">High</option>
              <option value="Medium">Medium</option>
              <option value="Low">Low</option>
            </select>
          </div>
          <div class="col-md-2">
            <label for="workerFilter" class="form-label">Worker</label>
            <select class="form-select" id="workerFilter">
              <option value="">All Workers</option>
              <?php foreach ($workers as $worker): ?>
                <option value="<?= $worker['id'] ?>"><?= htmlspecialchars($worker['fullname']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2">
            <label for="departmentFilter" class="form-label">Department</label>
            <select class="form-select" id="departmentFilter">
              <option value="">All Departments</option>
              <?php foreach ($departments as $department): ?>
                <option value="<?= $department['id'] ?>"><?= htmlspecialchars($department['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-2">
            <label for="subjectFilter" class="form-label">Subject</label>
            <select class="form-select" id="subjectFilter">
              <option value="">All Subjects</option>
              <?php foreach ($subjects as $subject): ?>
                <option value="<?= $subject['id'] ?>"><?= htmlspecialchars($subject['subject_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <!-- Reset Button aligned in same row -->
        <div class="col-md-12 text-end mt-3">
          <button type="button" id="resetFilters" class="btn btn-secondary">Reset Filters</button>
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
              <?php foreach ($tasks as $task): ?>
                <tr class="priority-<?php echo strtolower($task['priority']); ?>">
                  <td><?php echo htmlspecialchars($task['task_number']); ?></td>
                  <td class="task-title"><?php echo htmlspecialchars($task['title']); ?></td>
                                    <td><?php echo htmlspecialchars($task['assigned_to_names']); ?></td>
                  <td><?php echo htmlspecialchars($task['department_name']); ?></td>
                  <td><?php echo htmlspecialchars($task['subject_name']); ?></td>
                  <td>
                    <span class="badge badge-<?php echo strtolower($task['priority']); ?>">
                      <?php echo htmlspecialchars($task['priority']); ?>
                    </span>
                  </td>
                  <td><?php echo $task['status']; ?></td>
                  <td><?php echo $task['due_date'] ? date('Y-m-d', strtotime($task['due_date'])) : '-'; ?></td>
                  <td><?php echo $task['date_finished'] ? date('Y-m-d', strtotime($task['date_finished'])) : '-'; ?></td>
                  <td><?php echo htmlspecialchars($task['created_by_name']); ?></td>
                  <td>
                    <div class="d-flex gap-2">
                      <!-- Action Dropdown -->
                      <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                          <i class="bi bi-lightning-charge"></i> Actions
                        </button>
                        <ul class="dropdown-menu">
                          <li><a class="dropdown-item quick-action" href="#" data-action="complete" data-task-id="<?php echo $task['id']; ?>">Complete</a></li>
                          <li><a class="dropdown-item quick-action" href="#" data-action="reminder" data-task-id="<?php echo $task['id']; ?>">Set Reminder</a></li>
                          <li><a class="dropdown-item quick-action" href="#" data-action="incomplete" data-task-id="<?php echo $task['id']; ?>">Incomplete</a></li>
                        </ul>
                      </div>
                      <!-- Delete Task Button -->
                      <button class="btn btn-sm btn-danger delete-task-btn" data-task-id="<?php echo $task['id']; ?>" data-task-title="<?php echo htmlspecialchars($task['title']); ?>">
                        <i class="bi bi-trash-fill"></i> Delete
                      </button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <footer class="footer py-3 text-center">
    <div class="container">
      <small>Copyright &copy; 2025 CRM SYSTEM Developed by ZEETECH.</small>
    </div>
  </footer>

  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <script>
    $(document).ready(function() {
      // Handle quick actions (Complete, Incomplete, Set Reminder)
      $(document).on('click', '.quick-action', function(e) {
        e.preventDefault();
        const taskId = $(this).data('task-id');
        const action = $(this).data('action');

        $.get('custom_tasks.php?api=quick_action', { task_id: taskId, action: action }, function(response) {
          if (response.status === 'success') {
            alert('Task updated successfully!');
            location.reload();
          } else {
            alert('Error: ' + response.message);
          }
        });
      });

      // Delete task
      $(document).on('click', '.delete-task-btn', function() {
        const taskId = $(this).data('task-id');
        const taskTitle = $(this).data('task-title');

        Swal.fire({
          title: 'Are you sure?',
          text: 'You are about to delete the task "' + taskTitle + '"',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: '#d33',
          cancelButtonColor: '#3085d6',
          confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
          if (result.isConfirmed) {
            $.post('custom_tasks.php', { api: 'delete_task', task_id: taskId }, function(response) {
              if (response.status === 'success') {
                Swal.fire('Deleted!', response.message, 'success');
                location.reload();
              } else {
                Swal.fire('Error!', response.message, 'error');
              }
            });
          }
        });
      });

      // Filter tasks when filter values change
      $('#filterForm').on('change keyup', function() {
        loadTasks();
      });

      function loadTasks() {
        const search = $('#searchInput').val();
        const status = $('#statusFilter').val();
        const priority = $('#priorityFilter').val();
        const worker = $('#workerFilter').val();
        const department = $('#departmentFilter').val();
        const subject = $('#subjectFilter').val();
        
        $.get('custom_tasks.php?api=get_tasks', {
          search: search,
          status: status,
          priority: priority,
          worker: worker,
          department: department,
          subject: subject
        }, function(response) {
          if (response.status === 'success') {
            renderTasks(response.data);
          } else {
            alert('Error: ' + response.message);
          }
        });
      }

      function renderTasks(tasks) {
        let html = '';
        
        tasks.forEach(task => {
          html += `
            <tr class="priority-${task.priority.toLowerCase()}">
              <td>${task.task_number}</td>
              <td>${task.title}</td>
              <td>${task.assigned_to_names}</td>
              <td>${task.department_name}</td>
              <td>${task.subject_name}</td>
              <td><span class="badge badge-${task.priority.toLowerCase()}">${task.priority}</span></td>
              <td>${task.status}</td>
              <td>${task.due_date ? new Date(task.due_date).toLocaleDateString() : '-'}</td>
              <td>${task.date_finished ? new Date(task.date_finished).toLocaleDateString() : '-'}</td>
              <td>${task.created_by_name}</td>
              <td>
                <div class="d-flex gap-2">
                  <div class="dropdown d-inline-block">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                      <i class="bi bi-lightning-charge"></i> Actions
                    </button>
                    <ul class="dropdown-menu">
                      <li><a class="dropdown-item quick-action" href="#" data-action="complete" data-task-id="${task.id}">Complete</a></li>
                      <li><a class="dropdown-item quick-action" href="#" data-action="reminder" data-task-id="${task.id}">Set Reminder</a></li>
                      <li><a class="dropdown-item quick-action" href="#" data-action="incomplete" data-task-id="${task.id}">Incomplete</a></li>
                    </ul>
                  </div>
                  <button class="btn btn-sm btn-danger delete-task-btn" data-task-id="${task.id}" data-task-title="${task.title}">
                    <i class="bi bi-trash-fill"></i> Delete
                  </button>
                </div>
              </td>
            </tr>
          `;
        });

        $('#tasksTableBody').html(html);
      }

      // Reset filters
      $('#resetFilters').click(function() {
        $('#filterForm')[0].reset();
        loadTasks();
      });

      // Initial load of tasks
      loadTasks();
    });
  </script>
</body>
</html>

