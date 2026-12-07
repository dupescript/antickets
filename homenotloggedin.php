<?php
// Compatibility redirect: this project uses homelogin.php as the main home page.
$query = $_SERVER['QUERY_STRING'] ?? '';
$target = 'homelogin.php' . ($query ? ('?' . $query) : '');
header('Location: ' . $target);
exit();
