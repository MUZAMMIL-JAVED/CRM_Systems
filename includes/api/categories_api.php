<?php
session_start();
require_once '../db.php';
require_once '../auth.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

try {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_category') {
        // Add a new category
        redirectIfNotAuthorized('Manager');

        $name = $_POST['name'] ?? '';
        $userId = $_POST['user_id'] ?? 0;

        if (empty($name)) {
            $response['message'] = 'Category name is required';
        } else {
            $stmt = $conn->prepare("INSERT INTO task_categories (name) VALUES (?)");
            $stmt->execute([$name]);

            $response = ['success' => true, 'message' => 'Category added successfully'];
        }
    } elseif ($action === 'update_category') {
        // Update an existing category
        redirectIfNotAuthorized('Manager');

        $categoryId = $_POST['category_id'] ?? 0;
        $name = $_POST['name'] ?? '';

        if (empty($name)) {
            $response['message'] = 'Category name is required';
        } else {
            $stmt = $conn->prepare("UPDATE task_categories SET name = ? WHERE id = ?");
            $stmt->execute([$name, $categoryId]);
            $response = ['success' => true, 'message' => 'Category updated successfully'];
        }
    } elseif ($action === 'delete_category') {
        // Delete a category and all its tasks
        redirectIfNotAuthorized('Manager');

        $categoryId = $_POST['category_id'] ?? 0;

        $conn->beginTransaction();

        try {
            // First get all task IDs in this category
            $stmt = $conn->prepare("SELECT id FROM tasks WHERE category_id = ?");
            $stmt->execute([$categoryId]);
            $taskIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

            if (!empty($taskIds)) {
                // Delete task assignments
                $placeholders = implode(',', array_fill(0, count($taskIds), '?'));
                $stmt = $conn->prepare("DELETE FROM task_assignments WHERE task_id IN ($placeholders)");
                $stmt->execute($taskIds);

                // Delete task views
                $stmt = $conn->prepare("DELETE FROM task_views WHERE task_id IN ($placeholders)");
                $stmt->execute($taskIds);

                // Delete task reminders
                $stmt = $conn->prepare("DELETE FROM task_reminders WHERE task_id IN ($placeholders)");
                $stmt->execute($taskIds);

                // Delete tasks
                $stmt = $conn->prepare("DELETE FROM tasks WHERE id IN ($placeholders)");
                $stmt->execute($taskIds);
            }

            // Delete todos
            $stmt = $conn->prepare("DELETE FROM todo_items WHERE category_id = ?");
            $stmt->execute([$categoryId]);

            // Finally delete the category
            $stmt = $conn->prepare("DELETE FROM task_categories WHERE id = ?");
            $stmt->execute([$categoryId]);

            $conn->commit();
            $response = ['success' => true, 'message' => 'Category deleted successfully'];
        } catch (Exception $e) {
            $conn->rollBack();
            $response['message'] = 'Error deleting category: ' . $e->getMessage();
        }
    }
} catch (Exception $e) {
    $response['message'] = 'Server error: ' . $e->getMessage();
}

echo json_encode($response);
?>