<?php
session_start();

require_once __DIR__ . '/../includes/config.php';
$conn = antickets_db_connect();
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["reset_id"])) {
    $action = $_POST["reset_action"] ?? "";
    $new_status = $action === "approve" ? "approved" : ($action === "dismiss" ? "dismissed" : ($action === "ack" ? "acknowledged" : "rejected"));
    $from_status = in_array($action, ["dismiss", "ack"], true) ? "completed" : "pending";
    $rid = (int)$_POST["reset_id"];

    $stmt = $conn->prepare("UPDATE password_resets SET status = ? WHERE id = ? AND status = ?");
    $stmt->bind_param("sis", $new_status, $rid, $from_status);
    $stmt->execute();
}

// only allow same-site relative paths to avoid open redirect
$return = (string)($_POST["return"] ?? "");
if ($return === "" || $return[0] !== "/" || strpos($return, "//") === 0 || strpos($return, "\\") !== false) {
    $return = "admindashboard.php";
}

header("Location: " . $return);
exit;
