<?php
session_start();
require_once '../db.php';
require_once '../auth.php';

header('Content-Type: application/json');

$response = ['status' => 'error', 'message' => ''];

try {
    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    if ($action === 'create_user_dashboard') {
        redirectIfNotAuthorized('Manager');

        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $fullname = trim($_POST['fullname'] ?? '');
        $password = trim($_POST['password'] ?? '');
        $role = $_POST['role'] ?? 'Worker';

        if (empty($username) || empty($email) || empty($fullname) || empty($password)) {
            $response['message'] = 'All fields are required';
        } elseif (!in_array($role, ['Manager', 'Worker', 'Viewer'])) {
            $response['message'] = 'Invalid role';
        } else {
            $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
            $stmt->execute([$username, $email]);

            if ($stmt->rowCount() > 0) {
                $response['message'] = 'Username or email already exists';
            } else {
                try {
                    // Insert with raw password (as requested)
                    $stmt = $conn->prepare("
                        INSERT INTO users (username, email, fullname, password, role)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$username, $email, $fullname, $password, $role]);
                    $response = ['status' => 'success', 'message' => 'User created successfully'];
                } catch (PDOException $e) {
                    $response['message'] = 'Insert failed: ' . $e->getMessage();
                }
            }
        }
    }
    // Add new cases for edit and delete functionality
    elseif ($action === 'get_user') {
        $userId = $_GET['user_id'] ?? 0;
        $stmt = $conn->prepare("SELECT id, username, email, fullname, role FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            $response = ['status' => 'success', 'data' => $user];
        } else {
            $response['message'] = 'User not found';
        }
    }
    elseif ($action === 'update_user') {
        redirectIfNotAuthorized('Manager');
        
        $userId = $_POST['user_id'] ?? 0;
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $fullname = trim($_POST['fullname'] ?? '');
        $role = $_POST['role'] ?? 'Worker';
        
        if (empty($username) || empty($email) || empty($fullname)) {
            $response['message'] = 'All fields are required';
        } else {
            // Check if username or email exists for another user
            $stmt = $conn->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
            $stmt->execute([$username, $email, $userId]);
            
            if ($stmt->rowCount() > 0) {
                $response['message'] = 'Username or email already in use by another user';
            } else {
                // Build the update query
                $sql = "UPDATE users SET 
                        username = ?,
                        email = ?,
                        fullname = ?,
                        role = ?";
                
                $params = [$username, $email, $fullname, $role];
                
                // Add password update if provided
                if (!empty($_POST['password'])) {
                    $sql .= ", password = ?";
                    $params[] = $_POST['password']; // Using raw password as in create
                }
                
                $sql .= " WHERE id = ?";
                $params[] = $userId;
                
                $stmt = $conn->prepare($sql);
                $stmt->execute($params);
                
                $response = ['status' => 'success', 'message' => 'User updated successfully'];
            }
        }
    }
    elseif ($action === 'delete_user') {
        redirectIfNotAuthorized('Manager');
        
        $userId = $_POST['user_id'] ?? 0;
        
        // First check if user exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        
        if ($stmt->rowCount() === 0) {
            $response['message'] = 'User not found';
        } else {
            // Delete the user
            $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            
            $response = ['status' => 'success', 'message' => 'User deleted successfully'];
        }
    }// Add this case before the final else clause
elseif ($action === 'get_all_users') {
    redirectIfNotAuthorized('Manager');
    
    try {
        $stmt = $conn->prepare("SELECT id, username, email, fullname, password, role FROM users ORDER BY role, username");
        $stmt->execute();
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $response = [
            'status' => 'success',
            'data' => $users
        ];
    } catch (PDOException $e) {
        $response['message'] = 'Database error: ' . $e->getMessage();
    }
}
    else {
        $response['message'] = 'Invalid action';
    }
} catch (Exception $e) {
    $response['message'] = 'Server error: ' . $e->getMessage();
}

echo json_encode($response);
exit;