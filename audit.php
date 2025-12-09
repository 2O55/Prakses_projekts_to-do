<?php
function addToLog($conn, $user_id, $username, $role_name, $action_type, $action) {
    $sql = "INSERT INTO audit_log (user_id, username, role_name, action_type, action) 
            VALUES (?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("issss", $user_id, $username, $role_name, $action_type, $action);
    $stmt->execute();
}
