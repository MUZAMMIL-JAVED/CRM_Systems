<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/auth.php';
// redirectIfNotLoggedIn();
// redirectIfNotAuthorized('Manager');

$currentUserId = $_SESSION['user_id'] ?? 0;
$fullname = $_SESSION['fullname'] ?? 'Admin User';
$email = $_SESSION['email'] ?? 'admin@example.com';

// Get all workers
$stmt = $conn->prepare("SELECT id, username, email, fullname, role FROM users WHERE role IN ('Worker', 'Manager', 'Viewer') ORDER BY id, fullname");
$stmt->execute();
$workers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count active overdue reminders for current user
$reminderBadgeStmt = $conn->prepare("
    SELECT COUNT(*) FROM task_reminders
    WHERE user_id = ? AND reminder_type = 'Overdue' AND status = 'Active' AND reminder_date <= NOW()
");
$reminderBadgeStmt->execute([$currentUserId]);
$overdueCount = $reminderBadgeStmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Workers Management | CRM SYSTEM</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />
  <link rel="stylesheet" href="assets/css/style.css">
  <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
  <!-- SweetAlert2 CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  <style>
    .table-responsive {
      overflow-x: auto;
    }
    .custom_table_style th, .custom_table_style td {
      white-space: nowrap;
    }
    .role-badge {
      font-size: 0.8rem;
      padding: 0.35em 0.65em;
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
              <a class="nav-link" href="workers.php"><i class="bi bi-people-fill me-1"></i> Workers</a>
            </li>
            <li class="nav-item">
              <a class="nav-link" href="departments.php"><i class="bi bi-building me-1"></i> Departments</a>
            </li>
            <li class="nav-item">
      <a class="nav-link" href="custom_tasks.php"><i class="bi bi-building me-1"></i> Tasks</a>
    </li>
          <li class="nav-item dropdown ms-3">
            <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="profileDropdown" role="button"
              data-bs-toggle="dropdown" aria-expanded="false">
              <i class="bi bi-person-circle fs-5 me-1"></i> <?php echo htmlspecialchars($fullname); ?>
            </a>
            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="profileDropdown">
              <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#profileModal"><i
                    class="bi bi-person"></i> Profile</a></li>
              <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#createUserModal"><i
                    class="bi bi-person-plus"></i> Create User</a></li>
              <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#userLoginsModal">
                  <i class="bi bi-list-check"></i> View Users Logins</a></li>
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
      <h2><i class="bi bi-people-fill me-2"></i> Workers Management</h2>
      <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createUserModal">
        <i class="bi bi-plus-lg me-1"></i> Add New User
      </button>
    </div>

    <div class="card shadow">
      <div class="card-header text-white" style="background-color: #374151;">
        <h5><i class="bi bi-list-ul me-2"></i> All Users</h5>
      </div>
      <div class="card-body">
        <div class="table-responsive custom_table_style">
          <table class="table table-hover" id="workersTable">
            <thead>
              <tr>
                <th>ID</th>
                <th>Full Name</th>
                <th>Username</th>
                <th>Email</th>
                <th>Role</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($workers as $worker): ?>
                <tr>
                  <td><?= $worker['id'] ?></td>
                  <td><?= htmlspecialchars($worker['fullname']) ?></td>
                  <td><?= htmlspecialchars($worker['username']) ?></td>
                  <td><?= htmlspecialchars($worker['email']) ?></td>
                  <td>
                    <span class="badge role-badge 
                      <?= $worker['role'] === 'Manager' ? 'bg-primary' : 
                         ($worker['role'] === 'Worker' ? 'bg-success' : 'bg-info') ?>">
                      <?= $worker['role'] ?>
                    </span>
                  </td>
                  <td>
                    <div class="d-flex gap-2">
                      <button class="btn btn-sm btn-primary edit-worker-btn" 
                              data-worker-id="<?= $worker['id'] ?>"
                              title="Edit User">
                        <i class="bi bi-pencil-fill"></i>
                      </button>
                      <button class="btn btn-sm btn-danger delete-worker-btn" 
                              data-worker-id="<?= $worker['id'] ?>"
                              data-worker-name="<?= htmlspecialchars($worker['fullname']) ?>"
                              title="Delete User">
                        <i class="bi bi-trash-fill"></i>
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

  <!-- Create User Modal (same as in dashboard.php) -->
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

  <!-- Edit User Modal -->
  <div class="modal fade" id="editUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header text-white" style="background-color: #374151;">
          <h5 class="modal-title">Edit User</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form id="editUserForm">
          <div class="modal-body">
            <input type="hidden" id="editUserId" name="user_id">
            <div class="mb-3">
              <label for="editUsername" class="form-label">Username</label>
              <input type="text" class="form-control" id="editUsername" name="username" required>
            </div>
            <div class="mb-3">
              <label for="editEmail" class="form-label">Email</label>
              <input type="email" class="form-control" id="editEmail" name="email" required>
            </div>
            <div class="mb-3">
              <label for="editFullname" class="form-label">Full Name</label>
              <input type="text" class="form-control" id="editFullname" name="fullname" required>
            </div>
            <div class="mb-3">
              <label for="editRole" class="form-label">Role</label>
              <select class="form-select" id="editRole" name="role" required>
                <option value="Manager">Manager</option>
                <option value="Worker">Worker</option>
                <option value="Viewer">Viewer</option>
              </select>
            </div>
            <div class="mb-3">
              <label for="editPassword" class="form-label">New Password (leave blank to keep current)</label>
              <input type="password" class="form-control" id="editPassword" name="password">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Save Changes</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Profile Modal (same as in dashboard.php) -->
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

  <!-- User Logins Modal (same as in dashboard.php) -->
  <div class="modal fade" id="userLoginsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
      <div class="modal-content">
        <div class="modal-header text-white" style="background-color: #374151;">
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

  <footer class="footer py-3 text-center">
    <div class="container">
      <small>Copyright &copy; 2025 CRM SYSTEM Developed by ZEETECH.</small>
    </div>
  </footer>

  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
  <!-- SweetAlert2 JS -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <script>
    $(document).ready(function() {
      // Load user logins data when modal is shown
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

      // Create user form submission
      $('#createUserForm').on('submit', function(e) {
        e.preventDefault();
        const formData = $(this).serialize() + '&action=create_user_dashboard';

        $.ajax({
          url: 'includes/api/users_api.php',
          type: 'POST',
          data: formData,
          success: function(res) {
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
          error: function() {
            $('#createUserMsg').html('<div class="alert alert-danger">❌ Server error. Please try again later.</div>');
          }
        });
      });

      // Edit worker button click
      $(document).on('click', '.edit-worker-btn', function(e) {
        e.stopPropagation();
        const workerId = $(this).data('worker-id');
        
        $.get('includes/api/users_api.php', {
          action: 'get_user',
          user_id: workerId
        }, function(response) {
          if (response.status === 'success') {
            // Populate the edit form
            $('#editUserId').val(response.data.id);
            $('#editUsername').val(response.data.username);
            $('#editEmail').val(response.data.email);
            $('#editFullname').val(response.data.fullname);
            $('#editRole').val(response.data.role);
            
            // Show the edit modal
            $('#editUserModal').modal('show');
          } else {
            Swal.fire('Error', response.message || 'Failed to load user data', 'error');
          }
        }, 'json').fail(function(xhr, status, error) {
          Swal.fire('Error', 'Failed to load user data: ' + error, 'error');
          console.error('Error loading user:', status, error);
        });
      });

      // Edit user form submission
      $('#editUserForm').submit(function(e) {
        e.preventDefault();
        const formData = $(this).serialize() + '&action=update_user';
        
        $.ajax({
          url: 'includes/api/users_api.php',
          type: 'POST',
          data: formData,
          dataType: 'json',
          success: function(response) {
            if (response.status === 'success') {
              Swal.fire({
                title: 'Success!',
                text: response.message || 'User updated successfully',
                icon: 'success'
              }).then(() => {
                $('#editUserModal').modal('hide');
                location.reload();
              });
            } else {
              Swal.fire({
                title: 'Error',
                text: response.message || 'Failed to update user',
                icon: 'error'
              });
            }
          },
          error: function(xhr, status, error) {
            Swal.fire({
              title: 'Error',
              text: 'An error occurred: ' + error,
              icon: 'error'
            });
            console.error('Update error:', status, error, xhr.responseText);
          }
        });
      });

      // Delete worker button click
      $(document).on('click', '.delete-worker-btn', function(e) {
        e.stopPropagation();
        const workerId = $(this).data('worker-id');
        const workerName = $(this).data('worker-name');
        
        Swal.fire({
          title: 'Confirm Delete',
          html: `Are you sure you want to delete <strong>${workerName}</strong>?<br><br>
                 This action cannot be undone.`,
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: '#d33',
          confirmButtonText: 'Delete',
          cancelButtonText: 'Cancel'
        }).then((result) => {
          if (result.isConfirmed) {
            $.post('includes/api/users_api.php', {
              action: 'delete_user',
              user_id: workerId
            }, function(response) {
              if (response.status === 'success') {
                Swal.fire({
                  title: 'Deleted!',
                  text: response.message,
                  icon: 'success',
                  confirmButtonText: 'OK'
                }).then(() => {
                  location.reload();
                });
              } else {
                Swal.fire('Error', response.message || 'Failed to delete user', 'error');
              }
            }, 'json');
          }
        });
      });
    });
  </script>
</body>
</html>