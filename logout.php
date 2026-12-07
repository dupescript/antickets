<?php
require_once __DIR__ . '/includes/session.php';
antickets_session_start();

// Clear all session data, including the session cookie
$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

header("Location: homelogin.php");
exit();
