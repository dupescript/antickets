<?php
$host = "localhost";
$user = "root";
$password = "";
$db = "user"; // Database name set to 'user'

$data = mysqli_connect($host, $user, $password, $db);

if ($data === false) {
    die("Database Connection Error: " . mysqli_connect_error());
}
?>