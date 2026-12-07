<?php
/**
 * Shared admin authentication guard.
 *
 * Usage (add after session_start / $conn creation):
 *     require_once __DIR__ . '/admin_guard.php';
 * 
 * This sets $is_admin = true when the user is logged in as admin;
 * if not logged in as admin it dies() with a redirect to homelogin.php.
 * Page authors can also use `die('Admin access required.')` inline.
 *
 * Caveat: Some older pages test `user_id`/`user`; this guard checks
 * the modern trio `$_SESSION['usertype'] === 'admin'`. Adjust as needed
 * when those legacy fields are retired.
 */
require_once __DIR__ . '/session.php';

function require_admin() {
    antickets_session_start();
    // If already known admin, short-circuit (micro-optimisation).
    if (isset($_SESSION['usertype']) && strtolower(trim((string)$_SESSION['usertype'])) === 'admin') {
        return true;
    }
    // No admin session — redirect to login and preserve requested admin page.
    $requested = 'admin/' . basename((string)($_SERVER['PHP_SELF'] ?? 'admindashboard.php'));
    if (!empty($_SERVER['QUERY_STRING'])) {
        $requested .= '?' . $_SERVER['QUERY_STRING'];
    }
    header("Location: ../login.php?redirect=" . rawurlencode($requested));
    exit();
}
