<?php
session_start();
include 'db.php';
include 'audit.php';

if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    $username = $_SESSION['username'];
    $role_name = ($_SESSION['role_id'] == 2) ? "admin" : "user";
    $actionText = ($role_name == "admin") ? "Administrators atslēdzies" : "Lietotājs atslēdzies";

    addToLog($conn, $user_id, $username, $role_name, "LOGOUT", $actionText);
}

session_unset();
session_destroy();

header("Location: login.php");
exit;
