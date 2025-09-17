<?php
session_start();
require_once '../db.php';
require_once '../auth.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

try {
    $action = $_POST['action'] ?? $_GET['action'] ?? '';

    if ($action === 'get_todos') {
        // Get todos for a category
        $categoryId = $_GET['category_id'] ?? 0;
        $stmt = $conn->prepare("SELECT * FROM todo_items WHERE category_id = ? ORDER BY is_completed, created_at DESC");
        $stmt->execute([$categoryId]);
        $todos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $response = ['success' => true, 'data' => $todos];
    } elseif ($action === 'add_todo') {
        // Add a new todo item
        redirectIfNotAuthorized('Worker');

        $categoryId = $_POST['category_id'] ?? 0;
        $content = $_POST['content'] ?? '';

        if (empty($content)) {
            $response['message'] = 'Todo content is required';
        } else {
            $stmt = $conn->prepare("INSERT INTO todo_items (category_id, content) VALUES (?, ?)");
            $stmt->execute([$categoryId, $content]);
            $response = ['success' => true, 'message' => 'Todo item added successfully'];
        }
    } elseif ($action === 'update_todo') {
        // Update an existing todo item
        redirectIfNotAuthorized('Worker');

        $todoId = $_POST['todo_id'] ?? 0;
        $content = $_POST['content'] ?? '';

        if (empty($content)) {
            $response['message'] = 'Todo content is required';
        } else {
            $stmt = $conn->prepare("UPDATE todo_items SET content = ? WHERE id = ?");
            $stmt->execute([$content, $todoId]);
            $response = ['success' => true, 'message' => 'Todo item updated successfully'];
        }
    } elseif ($action === 'toggle_todo') {
        // Toggle todo completion status
        redirectIfNotAuthorized('Worker');

        $todoId = $_POST['todo_id'] ?? 0;
        $isCompleted = $_POST['is_completed'] ?? 0;

        $stmt = $conn->prepare("UPDATE todo_items SET is_completed = ? WHERE id = ?");
        $stmt->execute([$isCompleted, $todoId]);
        $response = ['success' => true, 'message' => 'Todo status updated'];
    } elseif ($action === 'delete_todo') {
        // Delete a todo item
        redirectIfNotAuthorized('Worker');

        $todoId = $_POST['todo_id'] ?? 0;

        $stmt = $conn->prepare("DELETE FROM todo_items WHERE id = ?");
        $stmt->execute([$todoId]);
        $response = ['success' => true, 'message' => 'Todo item deleted'];
    } elseif ($action === 'get_todo') {
        // Get a single todo item
        $todoId = $_GET['todo_id'] ?? 0;

        $stmt = $conn->prepare("SELECT * FROM todo_items WHERE id = ?");
        $stmt->execute([$todoId]);
        $todo = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($todo) {
            $response = ['success' => true, 'data' => $todo];
        } else {
            $response['message'] = 'Todo not found';
        }
    }
} catch (Exception $e) {
    $response['message'] = 'Server error: ' . $e->getMessage();
}

echo json_encode($response);
?>