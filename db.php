<?php
$servername = "localhost:3306";
$username = "root";
$password = "";
$database = "todo_app";

$conn = mysqli_connect($servername, $username, $password, $database);

if (!$conn) {
    die("Datubāzes savienojuma kļūda: " . mysqli_connect_error());
}