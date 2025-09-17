<?php
require_once '../includes/db.php'; // Ensure this includes the correct database connection
session_start();

// Ensure user is logged in and has the proper privileges
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'Manager') {
    // If not logged in or not authorized, redirect to login page
    header('Location: login.php');
    exit;
}

// Function to respond in JSON format
function jsonResponse($status, $message = '', $data = [])
{
    echo json_encode([
        'status' => $status,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}

// Check for the action being requested
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle the action based on the request parameter 'action'
    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        // Update worker details
        if ($action === 'update_worker') {
            if (isset($_POST['id'], $_POST['username'], $_POST['email'], $_POST['fullname'], $_POST['role'])) {
                $id = $_POST['id'];
                $username = $_POST['username'];
                $email = $_POST['email'];
                $fullname = $_POST['fullname'];
                $role = $_POST['role'];

                try {
                    // Check if the username or email already exists (for uniqueness)
                    $checkStmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE (username = ? OR email = ?) AND id != ?");
                    $checkStmt->execute([$username, $email, $id]);
                    $exists = $checkStmt->fetchColumn();

                    if ($exists > 0) {
                        jsonResponse('error', 'Username or email already exists.');
                    }

                    // Update the worker's details in the database
                    $updateStmt = $conn->prepare("UPDATE users SET username = ?, email = ?, fullname = ?, role = ? WHERE id = ?");
                    $updateStmt->execute([$username, $email, $fullname, $role, $id]);

                    jsonResponse('success', 'Worker details updated successfully!');
                } catch (Exception $e) {
                    jsonResponse('error', 'An error occurred while updating the worker details: ' . $e->getMessage());
                }
            } else {
                jsonResponse('error', 'Required parameters missing for updating worker.');
            }
        }

        // Delete worker
        if ($action === 'delete_worker') {
            if (isset($_POST['id'])) {
                $id = $_POST['id'];

                try {
                    // Delete the worker from the database
                    $deleteStmt = $conn->prepare("DELETE FROM users WHERE id = ?");
                    $deleteStmt->execute([$id]);

                    jsonResponse('success', 'Worker deleted successfully!');
                } catch (Exception $e) {
                    jsonResponse('error', 'An error occurred while deleting the worker: ' . $e->getMessage());
                }
            } else {
                jsonResponse('error', 'Required parameters missing for deleting worker.');
            }
        }

        // Invalid action handling
        jsonResponse('error', 'Invalid action specified.');
    } else {
        jsonResponse('error', 'No action specified.');
    }
} else {
    jsonResponse('error', 'Invalid request method.');
}
