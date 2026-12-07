<?php
// Root entrypoint for shared hosting (Apache DirectoryIndex).
$query = $_SERVER['QUERY_STRING'] ?? '';
$target = 'homelogin.php' . ($query ? ('?' . $query) : '');
header('Location: ' . $target);
exit();
