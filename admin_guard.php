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
function require_admin() {
    // If already known admin, short‑circuit (micro‑optimisation).
    if (isset($_SESSION['usertype']) && $_SESSION['usertype'] === 'admin') {
        return true;
    }
    // No admin session — redirect.  Preserve the original URL as a query
    // param so the login page can send the user back after approval.
    $requested = uri_string() ?: 'homelogin.php';
    header("Location: homelogin.php?redirect=" . rawurlencode($requested));
    die;
}
