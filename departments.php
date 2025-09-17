<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/auth.php';
redirectIfNotLoggedIn();

$currentUserId = $_SESSION['user_id'] ?? 0;
$fullname = $_SESSION['fullname'] ?? 'Admin User';
$email = $_SESSION['email'] ?? 'admin@example.com';

// API endpoint for AJAX requests
if (isset($_GET['api'])) {
    header('Content-Type: application/json');
    
    try {
        if ($_GET['api'] === 'get_departments') {
            // Get all departments with their subjects
            $departments = [];
            $stmt = $conn->query("
                SELECT d.*, 
                       GROUP_CONCAT(DISTINCT CONCAT(ds.subject_name, ':::', ds.subject_code) ORDER BY ds.subject_name SEPARATOR '|||') as subjects_data
                FROM departments d
                LEFT JOIN department_subjects ds ON d.id = ds.department_id
                GROUP BY d.id
                ORDER BY d.name
            ");

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $subjects = [];
                if (!empty($row['subjects_data'])) {
                    $subjectPairs = explode('|||', $row['subjects_data']);
                    foreach ($subjectPairs as $pair) {
                        if (!empty($pair)) {
                            $parts = explode(':::', $pair);
                            $subjects[] = [
                                'name' => $parts[0] ?? '',
                                'code' => $parts[1] ?? ''
                            ];
                        }
                    }
                }
                
                $row['subjects'] = $subjects;
                $departments[] = $row;
            }
            
            echo json_encode(['status' => 'success', 'data' => $departments]);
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
        if ($_POST['api'] === 'add_department') {
            $name = trim($_POST['name']);
            $description = trim($_POST['description']);
            $subjects = $_POST['subjects'] ?? [];

            if (empty($name)) {
                throw new Exception("Department name is required");
            }

            // Start transaction
            $conn->beginTransaction();

            // Insert department
            $stmt = $conn->prepare("INSERT INTO departments (name, description) VALUES (?, ?)");
            $stmt->execute([$name, $description]);
            $departmentId = $conn->lastInsertId();

            // Insert subjects
            if (!empty($subjects)) {
                $subjectStmt = $conn->prepare("INSERT INTO department_subjects (department_id, subject_name, subject_code) VALUES (?, ?, ?)");
                foreach ($subjects as $subject) {
                    if (!empty($subject['name'])) {
                        $subjectStmt->execute([
                            $departmentId,
                            trim($subject['name']),
                            trim($subject['code'] ?? '')
                        ]);
                    }
                }
            }

            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Department added successfully!']);
            exit();
        }
        elseif ($_POST['api'] === 'update_department') {
            $departmentId = $_POST['department_id'];
            $name = trim($_POST['name']);
            $description = trim($_POST['description']);
            $subjects = $_POST['subjects'] ?? [];

            if (empty($name)) {
                throw new Exception("Department name is required");
            }

            // Start transaction
            $conn->beginTransaction();

            // Update department
            $stmt = $conn->prepare("UPDATE departments SET name = ?, description = ? WHERE id = ?");
            $stmt->execute([$name, $description, $departmentId]);

            // Delete existing subjects
            $deleteStmt = $conn->prepare("DELETE FROM department_subjects WHERE department_id = ?");
            $deleteStmt->execute([$departmentId]);

            // Insert new subjects
            if (!empty($subjects)) {
                $subjectStmt = $conn->prepare("INSERT INTO department_subjects (department_id, subject_name, subject_code) VALUES (?, ?, ?)");
                foreach ($subjects as $subject) {
                    if (!empty($subject['name'])) {
                        $subjectStmt->execute([
                            $departmentId,
                            trim($subject['name']),
                            trim($subject['code'] ?? '')
                        ]);
                    }
                }
            }

            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Department updated successfully!']);
            exit();
        }
        elseif ($_POST['api'] === 'delete_department') {
            $departmentId = $_POST['department_id'];

            // Delete department (subjects will be deleted automatically due to ON DELETE CASCADE)
            $stmt = $conn->prepare("DELETE FROM departments WHERE id = ?");
            $stmt->execute([$departmentId]);

            echo json_encode(['status' => 'success', 'message' => 'Department deleted successfully!']);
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
  <title>Departments Management | CRM SYSTEM</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />
  <link rel="stylesheet" href="assets/css/style.css">
  <!-- SweetAlert2 CSS -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  <style>
    /* Toast Notification Styles */
    .toast-container {
      position: fixed;
      top: 20px;
      right: 20px;
      z-index: 1100;
      width: 350px;
    }
    
    .custom-toast {
      border: none;
      box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
      overflow: hidden;
      margin-bottom: 1rem;
      opacity: 0;
      transform: translateX(100%);
      transition: all 0.3s ease;
    }
    
    .custom-toast.show {
      opacity: 1;
      transform: translateX(0);
    }
    
    .toast-body {
      padding: 1rem;
      display: flex;
      align-items: center;
    }
    
    .toast-icon {
      font-size: 1.5rem;
      margin-right: 0.75rem;
    }
    
    .success-toast {
      background-color: #d1e7dd;
      color: #0f5132;
      border-left: 4px solid #0f5132;
    }
    
    .error-toast {
      background-color: #f8d7da;
      color: #842029;
      border-left: 4px solid #842029;
    }
    
    .toast-progress {
      position: absolute;
      bottom: 0;
      left: 0;
      height: 4px;
      width: 100%;
      background-color: rgba(0,0,0,0.1);
    }
    
    .toast-progress-bar {
      height: 100%;
      background-color: currentColor;
      opacity: 0.5;
      width: 100%;
    }
    
    /* Table and Content Styles */
    .table-responsive {
      overflow-x: auto;
    }
    
    .custom_table_style th, .custom_table_style td {
      white-space: nowrap;
    }
    
    .subject-item {
      margin-bottom: 5px;
      padding: 5px;
      background-color: #f8f9fa;
      border-radius: 4px;
    }
    
    .subject-name {
      font-weight: 500;
    }
    
    .subject-code {
      font-size: 0.85rem;
      color: #6c757d;
    }
    
    .subject-list {
      max-width: 400px;
    }
    
    .subject-input-group {
      margin-bottom: 10px;
    }
    
    #subjectsContainer .row, #editSubjectsContainer .row {
      margin-bottom: 10px;
    }
    
    .card-header {
      background-color: #374151;
      color: white;
    }
  </style>
</head>

<body>

  <!-- Toast Notification Container -->
  <div class="toast-container" id="toastContainer"></div>

  <!-- Navigation -->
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
            <a class="nav-link" href="workers.php"><i class="bi bi-people-fill me-1"></i> Workers</a>
          </li>
          <li class="nav-item">
            <a class="nav-link active" href="departments.php"><i class="bi bi-building me-1"></i> Departments</a>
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

  <!-- Main Content -->
  <div class="container pt-3">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <h2><i class="bi bi-building me-2"></i> Departments Management</h2>
      <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addDepartmentModal">
        <i class="bi bi-plus-lg me-1"></i> Add New Department
      </button>
    </div>

    <div class="card shadow">
      <div class="card-header text-white">
        <h5><i class="bi bi-list-ul me-2"></i> All Departments</h5>
      </div>
      <div class="card-body">
        <div class="table-responsive custom_table_style">
          <table class="table table-hover" id="departmentsTable">
            <thead>
              <tr>
                <th>ID</th>
                <th>Name</th>
                <th>Description</th>
                <th>Subjects</th>
                <th>Created At</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody id="departmentsTableBody">
              <!-- Departments will be loaded here via AJAX -->
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <!-- Add Department Modal -->
  <div class="modal fade" id="addDepartmentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header text-white" style="background-color: #374151;">
          <h5 class="modal-title"><i class="bi bi-plus-lg me-1"></i> Add New Department</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form id="addDepartmentForm">
          <div class="modal-body">
            <div class="mb-3">
              <label for="deptName" class="form-label">Department Name <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="deptName" name="name" required>
            </div>
            <div class="mb-3">
              <label for="deptDesc" class="form-label">Description</label>
              <textarea class="form-control" id="deptDesc" name="description" rows="3"></textarea>
            </div>
            
            <div class="mb-3">
              <label class="form-label">Subjects</label>
              <div id="subjectsContainer">
                <div class="subject-input-group row g-2">
                  <div class="col-md-6">
                    <input type="text" class="form-control" name="subjects[0][name]" placeholder="Subject name">
                  </div>
                  <div class="col-md-4">
                    <input type="text" class="form-control" name="subjects[0][code]" placeholder="Subject code (optional)">
                  </div>
                  <div class="col-md-2">
                    <button type="button" class="btn btn-danger w-100 remove-subject-btn" disabled>
                      <i class="bi bi-trash"></i>
                    </button>
                  </div>
                </div>
              </div>
              <button type="button" id="addSubjectBtn" class="btn btn-sm btn-secondary mt-2">
                <i class="bi bi-plus"></i> Add Another Subject
              </button>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Save Department</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Edit Department Modal -->
  <div class="modal fade" id="editDepartmentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header text-white" style="background-color: #374151;">
          <h5 class="modal-title"><i class="bi bi-pencil me-1"></i> Edit Department</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form id="editDepartmentForm">
          <input type="hidden" name="department_id" id="editDeptId">
          <div class="modal-body">
            <div class="mb-3">
              <label for="editDeptName" class="form-label">Department Name <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="editDeptName" name="name" required>
            </div>
            <div class="mb-3">
              <label for="editDeptDesc" class="form-label">Description</label>
              <textarea class="form-control" id="editDeptDesc" name="description" rows="3"></textarea>
            </div>
            
            <div class="mb-3">
              <label class="form-label">Subjects</label>
              <div id="editSubjectsContainer">
                <!-- Subjects will be added here dynamically -->
              </div>
              <button type="button" id="editAddSubjectBtn" class="btn btn-sm btn-secondary mt-2">
                <i class="bi bi-plus"></i> Add Another Subject
              </button>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary">Update Department</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Delete Confirmation Modal -->
  <div class="modal fade" id="deleteDepartmentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header bg-danger text-white">
          <h5 class="modal-title">Confirm Delete</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p>Are you sure you want to delete the department "<strong id="deleteDeptName"></strong>"?</p>
          <p class="text-danger">This action cannot be undone. All subjects associated with this department will also be deleted.</p>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="button" id="confirmDeleteBtn" class="btn btn-danger">Delete Department</button>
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
      // Global variables
      let currentDepartmentId = null;
      
      // Show loading spinner
      function showLoading() {
        $('#loadingSpinner').show();
      }
      
      // Hide loading spinner
      function hideLoading() {
        $('#loadingSpinner').hide();
      }
      
      // Show toast notification
      function showAlert(type, message) {
        const toastId = 'toast-' + Date.now();
        const iconClass = type === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill';
        const toastClass = type === 'success' ? 'success-toast' : 'error-toast';
        
        const toast = $(`
          <div class="custom-toast ${toastClass}" id="${toastId}" role="alert">
            <div class="toast-body">
              <i class="bi ${iconClass} toast-icon"></i>
              <div>${message}</div>
              <button type="button" class="btn-close ms-auto" data-bs-dismiss="toast"></button>
            </div>
            <div class="toast-progress">
              <div class="toast-progress-bar"></div>
            </div>
          </div>
        `);
        
        $('#toastContainer').append(toast);
        
        // Show toast with animation
        setTimeout(() => {
          toast.addClass('show');
          
          // Animate progress bar
          toast.find('.toast-progress-bar').css('width', '0%');
        }, 10);
        
        // Auto-hide after 3 seconds
        setTimeout(() => {
          toast.removeClass('show');
          setTimeout(() => toast.remove(), 300);
        }, 3000);
        
        // Manual close handler
        toast.find('.btn-close').click(function() {
          toast.removeClass('show');
          setTimeout(() => toast.remove(), 300);
        });
      }
      
      // Load departments data
      function loadDepartments() {
        showLoading();
        $.get('departments.php?api=get_departments', function(response) {
          if (response.status === 'success') {
            renderDepartments(response.data);
          } else {
            showAlert('danger', 'Failed to load departments: ' + (response.message || 'Unknown error'));
          }
          hideLoading();
        }).fail(function() {
          showAlert('danger', 'Error loading departments');
          hideLoading();
        });
      }
      
      // Render departments table
      function renderDepartments(departments) {
        let html = '';
        
        departments.forEach(dept => {
          let subjectsHtml = '';
          if (dept.subjects && dept.subjects.length > 0) {
            dept.subjects.forEach(subject => {
              subjectsHtml += `
                <div class="subject-item">
                  <div class="subject-name">${escapeHtml(subject.name)}</div>
                  ${subject.code ? `<div class="subject-code">Code: ${escapeHtml(subject.code)}</div>` : ''}
                </div>
              `;
            });
          } else {
            subjectsHtml = '<span class="text-muted">No subjects</span>';
          }
          
          html += `
            <tr>
              <td>${dept.id}</td>
              <td>${escapeHtml(dept.name)}</td>
              <td>${escapeHtml(dept.description)}</td>
              <td class="subject-list">
                <div class="d-flex flex-column">${subjectsHtml}</div>
              </td>
              <td>${formatDate(dept.created_at)}</td>
              <td>
                <div class="d-flex gap-2">
                  <button class="btn btn-sm btn-primary edit-department-btn" 
                          data-dept-id="${dept.id}"
                          data-dept-name="${escapeHtml(dept.name)}"
                          data-dept-desc="${escapeHtml(dept.description)}"
                          data-dept-subjects='${JSON.stringify(dept.subjects)}'
                          title="Edit Department">
                    <i class="bi bi-pencil-fill"></i>
                  </button>
                  <button class="btn btn-sm btn-danger delete-department-btn" 
                          data-dept-id="${dept.id}"
                          data-dept-name="${escapeHtml(dept.name)}"
                          title="Delete Department">
                    <i class="bi bi-trash-fill"></i>
                  </button>
                </div>
              </td>
            </tr>
          `;
        });
        
        $('#departmentsTableBody').html(html);
      }
      
      // Helper function to escape HTML
      function escapeHtml(text) {
        return text.replace(/"/g, '&quot;')
                   .replace(/'/g, '&#39;')
                   .replace(/</g, '&lt;')
                   .replace(/>/g, '&gt;');
      }
      
      // Helper function to format date
      function formatDate(dateString) {
        const date = new Date(dateString);
        return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
      }
      
      // Add subject row
      let subjectCounter = 1;
      $('#addSubjectBtn').click(function() {
        const newRow = `
          <div class="subject-input-group row g-2">
            <div class="col-md-6">
              <input type="text" class="form-control" name="subjects[${subjectCounter}][name]" placeholder="Subject name">
            </div>
            <div class="col-md-4">
              <input type="text" class="form-control" name="subjects[${subjectCounter}][code]" placeholder="Subject code (optional)">
            </div>
            <div class="col-md-2">
              <button type="button" class="btn btn-danger w-100 remove-subject-btn">
                <i class="bi bi-trash"></i>
              </button>
            </div>
          </div>
        `;
        $('#subjectsContainer').append(newRow);
        subjectCounter++;
      });
      
      // Remove subject row (for add modal)
      $(document).on('click', '.remove-subject-btn:not(:disabled)', function() {
        if ($('#subjectsContainer .subject-input-group').length > 1) {
          $(this).closest('.subject-input-group').remove();
          // Reindex the remaining subjects
          reindexSubjects('#subjectsContainer');
        }
      });
      
      // Edit department button click
      $(document).on('click', '.edit-department-btn', function() {
        const deptId = $(this).data('dept-id');
        const deptName = $(this).data('dept-name');
        const deptDesc = $(this).data('dept-desc');
        const subjects = $(this).data('dept-subjects');
        
        currentDepartmentId = deptId;
        $('#editDeptId').val(deptId);
        $('#editDeptName').val(deptName);
        $('#editDeptDesc').val(deptDesc);
        
        // Clear existing subjects
        $('#editSubjectsContainer').empty();
        
        // Add subjects
        if (subjects && subjects.length > 0) {
          subjects.forEach((subject, index) => {
            const subjectRow = `
              <div class="subject-input-group row g-2">
                <div class="col-md-6">
                  <input type="text" class="form-control" name="subjects[${index}][name]" 
                    value="${escapeHtml(subject.name)}" placeholder="Subject name">
                </div>
                <div class="col-md-4">
                  <input type="text" class="form-control" name="subjects[${index}][code]" 
                    value="${escapeHtml(subject.code)}" placeholder="Subject code (optional)">
                </div>
                <div class="col-md-2">
                  <button type="button" class="btn btn-danger w-100 remove-edit-subject-btn">
                    <i class="bi bi-trash"></i>
                  </button>
                </div>
              </div>
            `;
            $('#editSubjectsContainer').append(subjectRow);
          });
        } else {
          // Add one empty subject row
          $('#editSubjectsContainer').append(`
            <div class="subject-input-group row g-2">
              <div class="col-md-6">
                <input type="text" class="form-control" name="subjects[0][name]" placeholder="Subject name">
              </div>
              <div class="col-md-4">
                <input type="text" class="form-control" name="subjects[0][code]" placeholder="Subject code (optional)">
              </div>
              <div class="col-md-2">
                <button type="button" class="btn btn-danger w-100 remove-edit-subject-btn" ${$('#editSubjectsContainer .subject-input-group').length === 0 ? 'disabled' : ''}>
                  <i class="bi bi-trash"></i>
                </button>
              </div>
            </div>
          `);
        }
        
        // Show modal
        $('#editDepartmentModal').modal('show');
      });
      
      // Add subject row in edit modal
      $('#editAddSubjectBtn').click(function() {
        const container = $('#editSubjectsContainer');
        const currentCount = container.find('.subject-input-group').length;
        
        const newRow = `
          <div class="subject-input-group row g-2">
            <div class="col-md-6">
              <input type="text" class="form-control" name="subjects[${currentCount}][name]" placeholder="Subject name">
            </div>
            <div class="col-md-4">
              <input type="text" class="form-control" name="subjects[${currentCount}][code]" placeholder="Subject code (optional)">
            </div>
            <div class="col-md-2">
              <button type="button" class="btn btn-danger w-100 remove-edit-subject-btn">
                <i class="bi bi-trash"></i>
              </button>
            </div>
          </div>
        `;
        container.append(newRow);
      });
      
      // Remove subject row in edit modal (immediate removal)
      $(document).on('click', '.remove-edit-subject-btn:not(:disabled)', function() {
        const container = $(this).closest('#editSubjectsContainer');
        $(this).closest('.subject-input-group').remove();
        // Reindex the remaining subjects
        reindexSubjects('#editSubjectsContainer');
      });
      
      // Reindex subject inputs after deletion
      function reindexSubjects(containerSelector) {
        $(containerSelector).find('.subject-input-group').each(function(index) {
          $(this).find('input[name^="subjects["]').each(function() {
            const name = $(this).attr('name');
            const newName = name.replace(/subjects\[\d+\]/, `subjects[${index}]`);
            $(this).attr('name', newName);
          });
        });
      }
      
      // Delete department button click
      $(document).on('click', '.delete-department-btn', function() {
        currentDepartmentId = $(this).data('dept-id');
        const deptName = $(this).data('dept-name');
        
        $('#deleteDeptName').text(deptName);
        $('#deleteDepartmentModal').modal('show');
      });
      
      // Confirm delete button click
      $('#confirmDeleteBtn').click(function() {
        showLoading();
        $('#deleteDepartmentModal').modal('hide');
        
        $.post('departments.php', {
          api: 'delete_department',
          department_id: currentDepartmentId
        }, function(response) {
          if (response.status === 'success') {
            showAlert('success', response.message);
            loadDepartments();
          } else {
            showAlert('danger', response.message || 'Failed to delete department');
          }
          hideLoading();
        }).fail(function() {
          showAlert('danger', 'Error deleting department');
          hideLoading();
        });
      });
      
      // Add department form submission
      $('#addDepartmentForm').submit(function(e) {
        e.preventDefault();
        showLoading();
        
        const formData = $(this).serializeArray();
        const subjects = [];
        
        // Collect subjects data
        $('[name^="subjects["]').each(function() {
          const name = $(this).attr('name');
          const matches = name.match(/subjects\[(\d+)\]\[(\w+)\]/);
          if (matches) {
            const index = matches[1];
            const field = matches[2];
            if (!subjects[index]) {
              subjects[index] = {};
            }
            subjects[index][field] = $(this).val();
          }
        });
        
        // Filter out empty subject names
        const filteredSubjects = subjects.filter(subject => subject && subject.name);
        
        $.post('departments.php', {
          api: 'add_department',
          name: $('#deptName').val(),
          description: $('#deptDesc').val(),
          subjects: filteredSubjects
        }, function(response) {
          if (response.status === 'success') {
            showAlert('success', response.message);
            $('#addDepartmentModal').modal('hide');
            $('#addDepartmentForm')[0].reset();
            $('#subjectsContainer').html(`
              <div class="subject-input-group row g-2">
                <div class="col-md-6">
                  <input type="text" class="form-control" name="subjects[0][name]" placeholder="Subject name">
                </div>
                <div class="col-md-4">
                  <input type="text" class="form-control" name="subjects[0][code]" placeholder="Subject code (optional)">
                </div>
                <div class="col-md-2">
                  <button type="button" class="btn btn-danger w-100 remove-subject-btn" disabled>
                    <i class="bi bi-trash"></i>
                  </button>
                </div>
              </div>
            `);
            subjectCounter = 1;
            loadDepartments();
          } else {
            showAlert('danger', response.message || 'Failed to add department');
          }
          hideLoading();
        }).fail(function() {
          showAlert('danger', 'Error adding department');
          hideLoading();
        });
      });
      
      // Edit department form submission
      $('#editDepartmentForm').submit(function(e) {
        e.preventDefault();
        showLoading();
        
        const formData = $(this).serializeArray();
        const subjects = [];
        
        // Collect subjects data
        $('[name^="subjects["]').each(function() {
          const name = $(this).attr('name');
          const matches = name.match(/subjects\[(\d+)\]\[(\w+)\]/);
          if (matches) {
            const index = matches[1];
            const field = matches[2];
            if (!subjects[index]) {
              subjects[index] = {};
            }
            subjects[index][field] = $(this).val();
          }
        });
        
        // Filter out empty subject names
        const filteredSubjects = subjects.filter(subject => subject && subject.name);
        
        $.post('departments.php', {
          api: 'update_department',
          department_id: $('#editDeptId').val(),
          name: $('#editDeptName').val(),
          description: $('#editDeptDesc').val(),
          subjects: filteredSubjects
        }, function(response) {
          if (response.status === 'success') {
            showAlert('success', response.message);
            $('#editDepartmentModal').modal('hide');
            loadDepartments();
          } else {
            showAlert('danger', response.message || 'Failed to update department');
          }
          hideLoading();
        }).fail(function() {
          showAlert('danger', 'Error updating department');
          hideLoading();
        });
      });
      
      // Initial load of departments
      loadDepartments();
    });
  </script>
</body>
</html>