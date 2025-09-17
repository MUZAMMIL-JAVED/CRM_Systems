<?php
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function hasPermission($requiredRole) {
    if (!isset($_SESSION['role'])) return false;
    
    $roleHierarchy = [
        'Viewer' => 1,
        'Worker' => 2,
        'Manager' => 3
    ];
    
    return $roleHierarchy[$_SESSION['role']] >= $roleHierarchy[$requiredRole];
}

function redirectIfNotLoggedIn() {
    if (!isLoggedIn()) {
        header("Location: ../index.php");
        exit;
    }
}

function redirectIfNotAuthorized($requiredRole) {
    redirectIfNotLoggedIn();
    
    if (!hasPermission($requiredRole)) {
        header("Location: ../dashboard.php");
        exit;
    }
}
// function canEditTask($task, $userId, $role) {
//     if ($role === 'Manager') return true;
//     if ($role === 'Worker') return in_array($userId, $task['assignee_ids']);
//     return false;
// }

function canEditTask($task, $userId, $role) {
    // Managers can edit any task
    if ($role === 'Manager') return true;
    
    // Workers can only edit tasks assigned to them
    if ($role === 'Worker') return in_array($userId, $task['assignee_ids']);
    
    return false;
}


?>