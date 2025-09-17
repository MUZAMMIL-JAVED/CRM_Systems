<?php
session_start();
require 'includes/db.php';

// Redirect logged in user to dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}
$errors = [];
// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'signin') {
        $login = trim($_POST['signin_login'] ?? '');
        $password = trim($_POST['signin_password'] ?? '');

        if (!$login || !$password) {
            $errors['signin'] = "Login and password are required.";
        } else {
            $stmt = $conn->prepare("SELECT id, username, fullname, email, password, role FROM users WHERE username = :login OR email = :login");
            $stmt->bindParam(':login', $login, PDO::PARAM_STR);

            $stmt->execute();

            if ($stmt->rowCount() === 1) {
                // Fetch the result as an associative array
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $user_id = $user['id'];
                $username_db = $user['username'];
                $fullname_db = $user['fullname'];
                $email_db = $user['email'];
                $stored_password = $user['password'];
                $role_db = $user['role'];

                if ($password === $stored_password) { // Plain text compare (in production, use password_verify)
                    // Set all needed session variables
                    $_SESSION['user_id'] = $user_id;
                    $_SESSION['username'] = $username_db;
                    $_SESSION['fullname'] = $fullname_db;
                    $_SESSION['email'] = $email_db;
                    $_SESSION['role'] = $role_db;

                    header("Location: dashboard.php");
                    exit;
                } else {
                    $errors['signin'] = "Incorrect password.";
                }
            } else {
                $errors['signin'] = "User not found.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Admin Login - CRM SYSTEM</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        .card {
            border-radius: 1rem;
            width: 100%;
            max-width: 460px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
            background: #fff;
        }

        .form-control:focus {
            border-color: #3a3a3a;
            box-shadow: 0 0 8px rgba(15, 17, 17, 0.4);
        }

        .btn-primary {
            background-color: #374151;
            border: none;
            box-shadow: 0 4px 12px rgba(17, 21, 20, 0.5);
            transition: background-color 0.3s ease;
        }

        .btn-primary:hover {
            background-color: #3a3a3a;
        }

        .text-danger {
            font-size: 0.875rem;
        }

        .alert-danger {
            font-size: 0.9rem;
        }

        .card-header.text-center {
            background-color: #374151;
            color: white;
        }
    </style>
</head>

<body>
    <div class="container d-flex justify-content-center">
        <div class="card">
            <div class="card-header text-center">
                <h3><i class="bi bi-people"></i> CRM SYSTEM</h3>
            </div>
            <div class="card-body p-4">
                <?php if (!empty($errors['signin'])): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($errors['signin']); ?></div>
                <?php endif; ?>

                <form method="post" novalidate>
                    <input type="hidden" name="action" value="signin" />
                    <div class="mb-3">
                        <label for="signin_login" class="form-label">Username or Email</label>
                        <input type="text" class="form-control" id="signin_login" name="signin_login" required
                            autofocus />
                    </div>
                    <div class="mb-3">
                        <label for="signin_password" class="form-label">Password</label>
                        <input type="password" class="form-control" id="signin_password" name="signin_password"
                            required />
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-box-arrow-in-right"></i> Sign In
                    </button>
                </form>
            </div>
        </div>
    </div>
    <!-- Bootstrap Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>