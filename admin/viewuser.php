<?php
ob_start();
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();

date_default_timezone_set("Asia/Manila");

/* ==========================================
   DATABASE CONNECTION
========================================== */

require_once __DIR__ . '/../includes/config.php';
$conn = antickets_db_connect();

/* ==========================================
   HELPER FUNCTIONS
========================================== */

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function columnExists($conn, $table, $column) {
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
    ");

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param("ss", $table, $column);
    $stmt->execute();

    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    $stmt->close();

    return (int)$row["total"] > 0;
}

function formatDateValue($value, $format = "M d, Y") {
    if (empty($value)) {
        return "Never";
    }

    $time = strtotime($value);

    return $time !== false
        ? date($format, $time)
        : "Not available";
}

/* ==========================================
   GET USER ID
========================================== */

$user_id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$user_id || $user_id < 1) {
    header("Location: usermanagement.php");
    exit;
}

/* ==========================================
   CHECK AVAILABLE COLUMNS
========================================== */

$has_last_login = columnExists($conn, "login", "last_login");
$has_user_status = columnExists($conn, "login", "status");
$has_email_verified = columnExists($conn, "login", "email_verified");

$has_ticket_category = columnExists(
    $conn,
    "orders",
    "ticket_category"
);

$has_order_status = columnExists(
    $conn,
    "orders",
    "status"
);

$has_order_payment_status = columnExists(
    $conn,
    "orders",
    "payment_status"
);

$has_order_user_id = columnExists(
    $conn,
    "orders",
    "user_id"
);

$has_order_login_id = columnExists(
    $conn,
    "orders",
    "login_id"
);

$has_order_id = columnExists($conn, "orders", "id");

/* ==========================================
   CSRF PROTECTION
========================================== */

if (empty($_SESSION["viewuser_csrf"])) {
    $_SESSION["viewuser_csrf"] = bin2hex(random_bytes(32));
}

$notice = "";
$notice_type = "";

/* ==========================================
   SAVE USER DETAILS
========================================== */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["viewuser_csrf"], $token)
    ) {
        $notice = "Invalid request. Please refresh and try again.";
        $notice_type = "error";

    } elseif (($_POST["action"] ?? "") === "save_user") {

        $fullname = trim($_POST["fullname"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $status = strtoupper(trim($_POST["status"] ?? "ACTIVE"));

        if ($fullname === "" || $email === "") {

            $notice = "Please fill in the name and email.";
            $notice_type = "error";

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $notice = "Please enter a valid email address.";
            $notice_type = "error";

        } elseif (!in_array($status, ["ACTIVE", "INACTIVE"], true)) {

            $notice = "Invalid account status.";
            $notice_type = "error";

        } else {

            try {

                if ($has_user_status) {

                    $stmt = $conn->prepare("
                        UPDATE login
                        SET fullname = ?,
                            email = ?,
                            status = ?
                        WHERE id = ?
                          AND LOWER(usertype) != 'admin'
                    ");

                    $stmt->bind_param(
                        "sssi",
                        $fullname,
                        $email,
                        $status,
                        $user_id
                    );

                } else {

                    $stmt = $conn->prepare("
                        UPDATE login
                        SET fullname = ?,
                            email = ?
                        WHERE id = ?
                          AND LOWER(usertype) != 'admin'
                    ");

                    $stmt->bind_param(
                        "ssi",
                        $fullname,
                        $email,
                        $user_id
                    );
                }

                if ($stmt->execute()) {
                    $notice = "User information saved successfully.";
                    $notice_type = "success";
                } else {
                    $notice = "Unable to save user information.";
                    $notice_type = "error";
                }

                $stmt->close();

            } catch (Throwable $error) {

                error_log("View user update error: " . $error->getMessage());

                $notice = "Unable to save changes. Check the database fields or email constraints.";
                $notice_type = "error";
            }
        }
    }
}

/* ==========================================
   FETCH USER DETAILS
========================================== */

$user_data = null;

$last_login_sql = $has_last_login
    ? "last_login"
    : "NULL AS last_login";

$status_sql = $has_user_status
    ? "status"
    : "'ACTIVE' AS status";

$email_verified_sql = $has_email_verified
    ? "email_verified"
    : "1 AS email_verified";

$stmt = $conn->prepare("
    SELECT
        id,
        fullname,
        email,
        $status_sql,
        $email_verified_sql,
        $last_login_sql
    FROM login
    WHERE id = ?
      AND LOWER(usertype) != 'admin'
    LIMIT 1
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();
$user_data = $result->fetch_assoc();

$stmt->close();

if (!$user_data) {
    header("Location: usermanagement.php");
    exit;
}

$current_status = strtoupper(
    trim($user_data["status"] ?? "ACTIVE")
);

if (!in_array($current_status, ["ACTIVE", "INACTIVE"], true)) {
    $current_status = "ACTIVE";
}

$is_email_verified =
    !$has_email_verified ||
    (int)($user_data["email_verified"] ?? 1) === 1;

/* ==========================================
   TRANSACTION HISTORY
========================================== */

$transactions = [];
$transaction_error = false;

$total_orders = 0;
$total_spent = 0;

$order_user_column = null;

if ($has_order_user_id) {
    $order_user_column = "user_id";
} elseif ($has_order_login_id) {
    $order_user_column = "login_id";
}

if ($order_user_column !== null) {

    $plan_sql = $has_ticket_category
        ? "o.ticket_category AS plan"
        : "'STANDARD' AS plan";

    $order_id_sql = $has_order_id
        ? "o.id AS order_id"
        : "NULL AS order_id";

    $order_sort_sql = $has_order_id
        ? "o.created_at DESC, o.id DESC"
        : "o.created_at DESC";

    try {

        $stmt = $conn->prepare("
            SELECT
                $order_id_sql,
                e.title AS event_name,
                o.created_at AS payment_date,
                o.total_price AS amount,
                o.quantity,
                $plan_sql
            FROM orders o
            LEFT JOIN events e
                ON o.event_id = e.id
            WHERE o.$order_user_column = ?
            ORDER BY $order_sort_sql
        ");

        $stmt->bind_param("i", $user_id);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $transactions[] = $row;
            $total_orders++;
            $total_spent += (float)$row["amount"];
        }

        $stmt->close();

    } catch (Throwable $error) {

        error_log("Transaction history error: " . $error->getMessage());

        $transaction_error = true;
        $transactions = [];
        $total_orders = 0;
        $total_spent = 0;
    }

} else {

    $transaction_error = true;
}

/* ==========================================
   RECENT ORDER NOTIFICATIONS
========================================== */

$recent_orders = [];

try {

    $notification_user_sql = "'Customer' AS user_name";
    $notification_join_sql = "";

    if ($order_user_column !== null) {

        $notification_user_sql = "l.fullname AS user_name";

        $notification_join_sql = "
            LEFT JOIN login l
                ON o.$order_user_column = l.id
        ";
    }

    $notification_status_sql = $has_order_status
        ? "o.status AS order_status"
        : ($has_order_payment_status
            ? "o.payment_status AS order_status"
            : "'Recorded' AS order_status");

    $notification_id_sql = $has_order_id
        ? "o.id AS order_id"
        : "NULL AS order_id";

    $notification_sort_sql = $has_order_id
        ? "o.id DESC"
        : "o.created_at DESC";

    $result = $conn->query("
        SELECT
            $notification_id_sql,
            e.title AS event_title,
            $notification_user_sql,
            $notification_status_sql,
            o.created_at
        FROM orders o
        LEFT JOIN events e
            ON o.event_id = e.id
        $notification_join_sql
        ORDER BY $notification_sort_sql
        LIMIT 5
    ");

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $recent_orders[] = $row;
        }
    }

} catch (Throwable $error) {

    error_log("Notification error: " . $error->getMessage());

    $recent_orders = [];
}

/* ==========================================
   DISPLAY VALUES
========================================== */

$last_login = formatDateValue(
    $user_data["last_login"] ?? null,
    "M d, Y · h:i A"
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>View User | ANTICKETS</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Lora:wght@500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>

/* ==========================================
   COLORS AND RESET
========================================== */

:root {
    --red: #FF8A00;
    --yellow: #FF8A00;
    --cream: #F4F7FA;
    --navy: #102A43;
    --blue: #1976D2;
    --tan: #D9E2EC;
    --brown: #102A43;
    --white: #FFFFFF;
    --border: #D9E2EC;
    --muted: #627D98;
    --background: #F4F7FA;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background: var(--background);
    color: var(--navy);
    font-family: "DM Sans", sans-serif;
}

a {
    text-decoration: none;
}

button,
input {
    font-family: inherit;
}

button {
    cursor: pointer;
}

button:focus-visible,
a:focus-visible,
input:focus-visible {
    outline: 3px solid var(--yellow);
    outline-offset: 2px;
}

/* ==========================================
   SIDEBAR
========================================== */

.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    width: 250px;
    height: 100vh;
    background: var(--brown);
    color: white;
    display: flex;
    flex-direction: column;
    z-index: 100;
}

.sidebar-logo {
    height: 90px;
    display: flex;
    align-items: center;
    padding: 15px 25px;
    border-bottom: 1px solid rgba(255,255,255,.12);
}

.sidebar-logo img {
    width: 150px;
    max-height: 65px;
    object-fit: contain;
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 25px 20px;
    border-bottom: 1px solid rgba(255,255,255,.12);
}

.profile-icon {
    width: 43px;
    height: 43px;
    border: 1px solid rgba(255,255,255,.6);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.profile-name {
    font-size: 16px;
    font-weight: 700;
}

.profile-role {
    font-size: 12px;
    color: var(--tan);
    margin-top: 4px;
}

.sidebar-menu {
    padding: 20px 12px;
}

.sidebar-menu a {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 15px 17px;
    color: #E8EFF6;
    font-size: 14px;
    border-radius: 9px;
    margin-bottom: 7px;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), color 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.sidebar-menu a i {
    width: 20px;
    font-size: 18px;
    text-align: center;
}

.sidebar-menu a:hover {
    background: rgba(255,255,255,.12);
}

.sidebar-menu a.active {
    background: var(--cream);
    color: var(--brown);
    border-left: 4px solid var(--yellow);
    font-weight: 700;
}

/* ==========================================
   MAIN AND TOPBAR
========================================== */

.main {
    margin-left: 250px;
    min-height: 100vh;
}

.topbar {
    height: 75px;
    background: #F4F7FA;
    border-bottom: 1px solid var(--border);
    padding: 0 35px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.topbar-left {
    display: flex;
    align-items: center;
    gap: 12px;
}

.menu-toggle {
    display: none;
    width: 44px;
    height: 44px;
    align-items: center;
    justify-content: center;
    background: transparent;
    border: 1px solid var(--border);
    border-radius: 10px;
    color: var(--brown);
    font-size: 18px;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.menu-toggle:hover {
    background: #E8EFF6;
}

.menu-toggle:active {
    transform: scale(0.97);
}

.sidebar-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(16, 42, 67, 0.45);
    z-index: 200;
}

.sidebar-overlay.active {
    display: block;
}

.topbar-title {
    color: var(--brown);
    font-size: 15px;
    font-weight: 700;
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 20px;
}

.dropdown-wrapper {
    position: relative;
}

.notification {
    position: relative;
    width: 42px;
    height: 42px;
    background: transparent;
    border: none;
    border-radius: 10px;
    color: var(--brown);
    font-size: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.notification:hover,
.notification.active {
    background: #E8EFF6;
}

.notification-dot {
    position: absolute;
    top: 6px;
    right: 6px;
    width: 8px;
    height: 8px;
    background: var(--red);
    border: 1px solid white;
    border-radius: 50%;
}

.topbar-admin {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 5px 8px;
    border: none;
    border-radius: 10px;
    background: transparent;
    color: var(--navy);
    font-size: 14px;
    font-weight: 600;
}

.topbar-admin:hover,
.topbar-admin.active {
    background: #E8EFF6;
}

.topbar-avatar {
    width: 35px;
    height: 35px;
    border-radius: 50%;
    background: var(--brown);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
}

.dropdown-chevron {
    font-size: 10px;
    color: #627D98;
}

/* ==========================================
   DROPDOWN MENUS
========================================== */

.dropdown-menu {
    display: none;
    position: absolute;
    top: calc(100% + 14px);
    right: 0;
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    box-shadow: 0 12px 35px rgba(58,31,22,.14);
    z-index: 1000;
    overflow: hidden;
}

.dropdown-menu.show {
    display: block;
}

.notification-menu {
    width: 350px;
    max-width: calc(100vw - 30px);
}

.dropdown-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 18px 20px;
    border-bottom: 1px solid var(--border);
}

.dropdown-header h3 {
    font-family: "Lora", serif;
    font-size: 17px;
}

.dropdown-header span {
    font-size: 11px;
    color: var(--muted);
}

.notification-list {
    max-height: 320px;
    overflow-y: auto;
}

.notification-item {
    display: flex;
    gap: 12px;
    padding: 15px 18px;
    border-bottom: 1px solid #E8EFF6;
    color: var(--navy);
}

.notification-item:hover {
    background: #F4F7FA;
}

.notification-item-icon {
    width: 36px;
    height: 36px;
    min-width: 36px;
    background: #FFE9D6;
    color: var(--red);
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.notification-item-content {
    min-width: 0;
}

.notification-item-content strong {
    display: block;
    font-size: 12px;
    margin-bottom: 5px;
    overflow-wrap: anywhere;
}

.notification-item-content p {
    font-size: 12px;
    color: #627D98;
    margin-bottom: 5px;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.notification-item-content small {
    font-size: 11px;
    color: var(--blue);
    font-weight: 700;
}

.dropdown-empty {
    padding: 30px 20px;
    text-align: center;
    color: var(--muted);
    font-size: 13px;
}

.dropdown-footer {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 14px;
    background: #F4F7FA;
    color: var(--red);
    font-size: 12px;
    font-weight: 700;
}

.dropdown-footer:hover {
    background: var(--cream);
}

.admin-menu {
    width: 240px;
}

.admin-menu-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 18px;
}

.admin-menu-avatar {
    width: 42px;
    height: 42px;
    min-width: 42px;
    border-radius: 50%;
    background: var(--brown);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
}

.admin-menu-header strong {
    font-size: 13px;
}

.admin-menu-header p {
    margin-top: 4px;
    font-size: 11px;
    color: var(--muted);
}

.dropdown-divider {
    height: 1px;
    background: var(--border);
}

.admin-menu-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 18px;
    color: var(--navy);
    font-size: 13px;
    font-weight: 600;
}

.admin-menu-link i {
    width: 18px;
    color: var(--brown);
    text-align: center;
}

.admin-menu-link:hover {
    background: #F4F7FA;
}

.logout-link,
.logout-link i {
    color: var(--red);
}

/* ==========================================
   PAGE CONTENT
========================================== */

.content {
    max-width: 1550px;
    margin: auto;
    padding: 35px;
}

.page-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 28px;
}

.page-label {
    color: #627D98;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 4px;
    margin-bottom: 12px;
}

.page-heading h1 {
    font-family: "Lora", serif;
    font-size: 34px;
    margin-bottom: 9px;
}

.page-heading p {
    color: var(--muted);
    font-size: 14px;
}

.back-btn {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    min-height: 44px;
    padding: 10px 17px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: white;
    color: var(--brown);
    font-size: 14px;
    font-weight: 700;
    white-space: nowrap;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.back-btn:hover {
    background: #E8EFF6;
}

.back-btn:active {
    transform: scale(0.97);
}

/* ==========================================
   NOTICES
========================================== */

.notice {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 15px 18px;
    border-radius: 10px;
    margin-bottom: 22px;
    font-size: 13px;
    font-weight: 600;
}

.notice.success {
    background: #E1F1E1;
    color: #276331;
}

.notice.error {
    background: #FFE9D6;
    color: #E67400;
}

/* ==========================================
   USER SUMMARY
========================================== */

.user-summary {
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 22px 25px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 18px;
}

.user-summary-avatar {
    width: 58px;
    height: 58px;
    min-width: 58px;
    border-radius: 50%;
    background: var(--cream);
    color: var(--red);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
}

.user-summary-info {
    flex: 1;
    min-width: 0;
}

.user-summary-info h2 {
    font-family: "Lora", serif;
    font-size: 21px;
    margin-bottom: 7px;
    overflow-wrap: anywhere;
}

.user-summary-info p {
    font-size: 12px;
    color: var(--muted);
    overflow-wrap: anywhere;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 13px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.status-badge.active {
    background: #E1F1E1;
    color: #276331;
}

.status-badge.inactive {
    background: #FFE9D6;
    color: #E67400;
}

/* ==========================================
   STATS
========================================== */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 20px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 22px;
    display: flex;
    align-items: center;
    gap: 16px;
}

.stat-icon {
    width: 44px;
    height: 44px;
    min-width: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.stat-icon.red {
    background: #FFE9D6;
    color: var(--red);
}

.stat-icon.blue {
    background: #E6EFF2;
    color: var(--blue);
}

.stat-icon.yellow {
    background: #F4F7FA;
    color: #E67400;
}

.stat-label {
    font-size: 12px;
    color: var(--muted);
    margin-bottom: 7px;
}

.stat-value {
    font-family: "DM Sans", sans-serif;
    font-size: 22px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

/* ==========================================
   DETAILS AND HISTORY GRID
========================================== */

.user-view-grid {
    display: grid;
    grid-template-columns: minmax(290px, 360px) minmax(0, 1fr);
    gap: 24px;
    align-items: start;
}

.user-card,
.history-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 25px;
    box-shadow: 0 3px 10px rgba(58,31,22,.04);
}

.section-heading {
    display: flex;
    align-items: center;
    gap: 12px;
    padding-bottom: 20px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 24px;
}

.section-icon {
    width: 43px;
    height: 43px;
    min-width: 43px;
    border-radius: 10px;
    background: var(--red);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
}

.section-heading h2 {
    font-family: "Lora", serif;
    font-size: 19px;
    margin-bottom: 5px;
}

.section-heading p {
    font-size: 12px;
    color: var(--muted);
}

/* ==========================================
   EDIT USER FORM
========================================== */

.form-group {
    margin-bottom: 21px;
}

.form-group label {
    display: block;
    font-size: 13px;
    font-weight: 700;
    color: var(--brown);
    margin-bottom: 9px;
}

.form-control {
    width: 100%;
    min-height: 46px;
    border: 1px solid var(--border);
    border-radius: 9px;
    padding: 0 14px;
    background: #F4F7FA;
    color: var(--navy);
    font-size: 14px;
    outline: none;
    transition: border-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.form-control:focus {
    border-color: var(--red);
    background: white;
}

.status-control {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    background: #F4F7FA;
    border: 1px solid var(--border);
    border-radius: 9px;
    padding: 10px 13px;
}

.status-control p {
    font-size: 12px;
    color: var(--muted);
}

.btn-status-toggle {
    border: none;
    border-radius: 8px;
    min-height: 44px;
    background: #E1F1E1;
    color: #276331;
    font-size: 12px;
    font-weight: 700;
    padding: 8px 15px;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.btn-status-toggle:active:not(:disabled) {
    transform: scale(0.97);
}

.btn-status-toggle.inactive {
    background: #FFE9D6;
    color: #E67400;
}

.btn-status-toggle:disabled {
    opacity: .6;
    cursor: not-allowed;
}

.pending-note {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-top: 8px;
    padding: 9px 12px;
    border-radius: 8px;
    background: #FEF3C7;
    color: #92400E;
    font-size: 12px;
    font-weight: 600;
}

.btn-save {
    width: 100%;
    min-height: 46px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    border: none;
    border-radius: 9px;
    background: var(--red);
    color: white;
    font-size: 14px;
    font-weight: 700;
    margin-top: 26px;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.btn-save:hover {
    background: #E67400;
}

.btn-save:active {
    transform: scale(0.97);
}

.login-info {
    margin-top: 25px;
    padding-top: 22px;
    border-top: 1px solid var(--border);
}

.login-info-label {
    font-size: 12px;
    font-weight: 700;
    color: var(--brown);
    margin-bottom: 9px;
}

.login-info-val {
    display: flex;
    align-items: center;
    gap: 9px;
    font-size: 13px;
    color: var(--muted);
}

/* ==========================================
   TRANSACTION HISTORY
========================================== */

.history-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 22px;
}

.history-header h2 {
    font-family: "Lora", serif;
    font-size: 21px;
    margin-bottom: 6px;
}

.history-header p {
    font-size: 12px;
    color: var(--muted);
}

.history-count {
    padding: 8px 13px;
    background: var(--cream);
    border-radius: 20px;
    color: var(--brown);
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

.history-table {
    width: 100%;
    min-width: 590px;
    border-collapse: collapse;
}

.history-table thead {
    background: #E8EFF6;
}

.history-table th {
    padding: 15px;
    text-align: left;
    font-size: 12px;
    font-weight: 700;
    color: var(--brown);
}

.history-table td {
    padding: 17px 15px;
    border-bottom: 1px solid #E8EFF6;
    font-size: 13px;
    font-variant-numeric: tabular-nums;
}

.history-table tbody tr:last-child td {
    border-bottom: none;
}

.history-table tbody tr:hover {
    background: #FFFAF2;
}

.event-name {
    font-weight: 700;
}

.amount {
    font-weight: 700;
    color: var(--red);
    white-space: nowrap;
}

.plan-badge {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 20px;
    background: #E6EFF2;
    color: var(--blue);
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.empty-state {
    padding: 45px 20px !important;
    text-align: center;
    color: var(--muted);
}

.empty-state i {
    display: block;
    font-size: 30px;
    margin-bottom: 12px;
}

/* ==========================================
   RESPONSIVE
========================================== */

@media (max-width: 1150px) {
    .user-view-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 1000px) {
    .stats-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 850px) {
    .menu-toggle {
        display: inline-flex;
    }

    .sidebar {
        width: 250px;
        z-index: 300;
        transform: translateX(-100%);
        transition: transform 240ms cubic-bezier(0.32, 0.72, 0, 1);
    }

    .sidebar.open {
        transform: translateX(0);
    }

    .main {
        margin-left: 0;
    }

    .content {
        padding: 25px 20px;
    }
}

@media (max-width: 650px) {

    .topbar {
        padding: 0 18px;
    }

    .topbar-right {
        gap: 12px;
    }

    .topbar-admin > span,
    .dropdown-chevron {
        display: none;
    }

    .notification-menu {
        width: 290px;
        right: -65px;
    }

    .page-heading {
        flex-direction: column;
        align-items: flex-start;
    }

    .page-heading h1 {
        font-size: 27px;
    }

    .back-btn {
        width: 100%;
        justify-content: center;
    }

    .form-control {
        font-size: 16px;
    }

    .user-summary {
        flex-wrap: wrap;
    }

    .user-card,
    .history-card {
        padding: 19px;
    }

    .history-header {
        flex-wrap: wrap;
    }
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
        scroll-behavior: auto !important;
    }
}

</style>

</head>

<body>

<!-- ==========================================
     SIDEBAR
========================================== -->

<aside class="sidebar" id="sidebar">

    <div class="sidebar-logo">
        <img src="../assets/images/antickets_logo.png" alt="ANTICKETS Logo" width="150" height="45">
    </div>

    <a href="adminaccount.php" class="admin-profile" title="Admin Profile" style="text-decoration:none;color:inherit;">

        <div class="profile-icon">
            <i class="fa-solid fa-user"></i>
        </div>

        <div>
            <div class="profile-name">Admin</div>
            <div class="profile-role">Administrator</div>
        </div>

    </a>

    <nav class="sidebar-menu">

        <a href="admindashboard.php">
            <i class="fa-solid fa-house"></i>
            <span>Dashboard</span>
        </a>

        <a href="eventmanagement.php">
            <i class="fa-regular fa-calendar-days"></i>
            <span>Event Management</span>
        </a>

        <a href="ticketinventory.php">
            <i class="fa-solid fa-ticket"></i>
            <span>Ticket Inventory</span>
        </a>

        <a href="usermanagement.php" class="active">
            <i class="fa-solid fa-users"></i>
            <span>User Management</span>
        </a>

        <a href="sales.php">
            <i class="fa-solid fa-chart-column"></i>
            <span>Sales</span>
        </a>

                <a href="supportmessages.php">
            <i class="fa-solid fa-envelope-open-text"></i>
            <span>Support Messages</span>
        </a>

<a href="adminaccount.php">
            <i class="fa-solid fa-gear"></i>
            <span>Account</span>
        </a>

    </nav>

</aside>

<!-- ==========================================
     MAIN
========================================== -->

<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<div class="main">

    <header class="topbar">

        <div class="topbar-left">
            <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Toggle navigation" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="topbar-title">
                User Management / View User
            </div>
        </div>

        <div class="topbar-right">
            <?php include 'admin_topbar.php'; ?>
        </div>

    </header>

    <!-- ==========================================
         CONTENT
    ========================================== -->

    <main class="content">

        <section class="page-heading">

            <div>

                <div class="page-label">
                    USER MANAGEMENT
                </div>

                <h1>View User</h1>

                <p>
                    Manage user information and review transaction history.
                </p>

            </div>

            <a href="usermanagement.php" class="back-btn">

                <i class="fa-solid fa-arrow-left"></i>

                Back to Users

            </a>

        </section>

        <!-- NOTICE -->

        <?php if ($notice !== ""): ?>

            <div class="notice <?php echo h($notice_type); ?>">

                <i class="fa-solid <?php
                    echo $notice_type === "success"
                        ? "fa-circle-check"
                        : "fa-circle-exclamation";
                ?>"></i>

                <?php echo h($notice); ?>

            </div>

        <?php endif; ?>

        <!-- USER SUMMARY -->

        <section class="user-summary">

            <div class="user-summary-avatar">
                <i class="fa-solid fa-user"></i>
            </div>

            <div class="user-summary-info">

                <h2>
                    <?php echo h($user_data["fullname"]); ?>
                </h2>

                <p>

                    User ID: #<?php echo (int)$user_data["id"]; ?>

                    &nbsp; | &nbsp;

                    <?php echo h($user_data["email"]); ?>

                </p>

            </div>

            <span
                class="status-badge <?php
                    echo $current_status === "ACTIVE"
                        ? "active"
                        : "inactive";
                ?>"
                id="summaryStatus"
            >

                <i class="fa-solid fa-circle"></i>

                <span id="summaryStatusText">
                    <?php echo h($current_status); ?>
                </span>

            </span>

        </section>

        <!-- STATS -->

        <section class="stats-grid">

            <div class="stat-card">

                <div class="stat-icon red">
                    <i class="fa-solid fa-receipt"></i>
                </div>

                <div>

                    <div class="stat-label">
                        Total Transactions
                    </div>

                    <div class="stat-value">
                        <?php echo number_format($total_orders); ?>
                    </div>

                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon blue">
                    <i class="fa-solid fa-peso-sign"></i>
                </div>

                <div>

                    <div class="stat-label">
                        Total Spent
                    </div>

                    <div class="stat-value">
                        ₱<?php echo number_format($total_spent, 2); ?>
                    </div>

                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon yellow">
                    <i class="fa-regular fa-clock"></i>
                </div>

                <div>

                    <div class="stat-label">
                        Last Login
                    </div>

                    <div class="stat-value" style="font-size:16px;">
                        <?php echo h($last_login); ?>
                    </div>

                </div>

            </div>

        </section>

        <!-- MAIN GRID -->

        <div class="user-view-grid">

            <!-- USER DETAILS FORM -->

            <form method="POST" class="user-card">

                <input
                    type="hidden"
                    name="action"
                    value="save_user"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo h($_SESSION["viewuser_csrf"]); ?>"
                >

                <div class="section-heading">

                    <div class="section-icon">
                        <i class="fa-solid fa-user-pen"></i>
                    </div>

                    <div>

                        <h2>User Details</h2>

                        <p>Edit account information.</p>

                    </div>

                </div>

                <div class="form-group">

                    <label for="fullname">
                        Full Name
                    </label>

                    <input
                        type="text"
                        id="fullname"
                        name="fullname"
                        class="form-control"
                        value="<?php echo h($user_data["fullname"]); ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="email">
                        Email Address
                    </label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        value="<?php echo h($user_data["email"]); ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Account Status</label>

                    <input
                        type="hidden"
                        id="statusVal"
                        name="status"
                        value="<?php echo h($current_status); ?>"
                    >

                    <div class="status-control">

                        <p>
                            <?php echo $has_user_status
                                ? "Click to change status"
                                : "Status column unavailable"; ?>
                        </p>

                        <button
                            type="button"
                            id="statusToggleBtn"
                            class="btn-status-toggle <?php
                                echo $current_status === "INACTIVE"
                                    ? "inactive"
                                    : "";
                            ?>"
                            <?php echo !$has_user_status ? "disabled" : ""; ?>
                        >

                            <?php echo h($current_status); ?>

                        </button>

                    </div>

                    <?php if (!$is_email_verified): ?>

                        <p class="pending-note">

                            <i class="fa-solid fa-triangle-exclamation"></i>

                            Email not verified — this user appears as
                            Pending in User Management until the
                            verification link is completed.

                        </p>

                    <?php endif; ?>

                </div>

                <button type="submit" class="btn-save">

                    <i class="fa-solid fa-floppy-disk"></i>

                    Save Changes

                </button>

                <div class="login-info">

                    <div class="login-info-label">
                        Last Login
                    </div>

                    <div class="login-info-val">

                        <i class="fa-regular fa-clock"></i>

                        <?php echo h($last_login); ?>

                    </div>

                </div>

            </form>

            <!-- TRANSACTION HISTORY -->

            <section class="history-card">

                <div class="history-header">

                    <div>

                        <h2>Transaction History</h2>

                        <p>
                            Recorded purchases made by this user.
                        </p>

                    </div>

                    <span class="history-count">

                        <?php echo number_format($total_orders); ?>

                        Transactions

                    </span>

                </div>

                <?php if ($transaction_error): ?>

                    <div class="notice error">

                        <i class="fa-solid fa-circle-exclamation"></i>

                        Transaction records could not be loaded.
                        Check that the orders table links to users
                        through user_id or login_id.

                    </div>

                <?php endif; ?>

                <div class="table-wrap">

                    <table class="history-table">

                        <thead>

                            <tr>
                                <th>Event</th>
                                <th>Payment Date</th>
                                <th>Amount</th>
                                <th>Plan</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php if (!empty($transactions)): ?>

                            <?php foreach ($transactions as $transaction): ?>

                                <tr>

                                    <td class="event-name">

                                        <?php
                                            echo h(
                                                $transaction["event_name"]
                                                ?: "General Event"
                                            );
                                        ?>

                                    </td>

                                    <td>

                                        <?php
                                            echo h(
                                                formatDateValue(
                                                    $transaction["payment_date"],
                                                    "M d, Y"
                                                )
                                            );
                                        ?>

                                    </td>

                                    <td class="amount">

                                        ₱<?php
                                            echo number_format(
                                                (float)$transaction["amount"],
                                                2
                                            );
                                        ?>

                                    </td>

                                    <td>

                                        <span class="plan-badge">

                                            <?php
                                                echo h(
                                                    $transaction["plan"]
                                                    ?: "STANDARD"
                                                );
                                            ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="4" class="empty-state">

                                    <i class="fa-solid fa-receipt"></i>

                                    No transaction records available.

                                </td>

                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

        </div>

    </main>

</div>

<!-- ==========================================
     JAVASCRIPT
========================================== -->

<script>

/* ==========================================
   STATUS TOGGLE
========================================== */

const statusToggleBtn = document.getElementById("statusToggleBtn");
const statusVal = document.getElementById("statusVal");

const summaryStatus = document.getElementById("summaryStatus");
const summaryStatusText = document.getElementById("summaryStatusText");

if (statusToggleBtn && !statusToggleBtn.disabled) {

    statusToggleBtn.addEventListener("click", function() {

        const newStatus = statusVal.value === "ACTIVE"
            ? "INACTIVE"
            : "ACTIVE";

        statusVal.value = newStatus;
        statusToggleBtn.textContent = newStatus;
        summaryStatusText.textContent = newStatus;

        const isInactive = newStatus === "INACTIVE";

        statusToggleBtn.classList.toggle("inactive", isInactive);

        summaryStatus.classList.toggle("inactive", isInactive);
        summaryStatus.classList.toggle("active", !isInactive);

    });

}

</script>

<script>
function toggleSidebar() {
    var sb = document.getElementById("sidebar");
    var ov = document.getElementById("sidebarOverlay");
    var btn = document.getElementById("sidebarToggle");
    if (!sb || !ov) return;
    var isOpen = sb.classList.toggle("open");
    ov.classList.toggle("active", isOpen);
    if (btn) btn.setAttribute("aria-expanded", isOpen ? "true" : "false");
}
document.addEventListener("keydown", function(event) {
    if (event.key === "Escape") {
        var sb = document.getElementById("sidebar");
        if (sb && sb.classList.contains("open")) toggleSidebar();
    }
});
</script>

</body>
</html>

<?php
$conn->close();
ob_end_flush();
?>
