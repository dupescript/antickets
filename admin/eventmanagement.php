<?php
ob_start();
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();

/* =========================
   DATABASE CONNECTION
========================= */

require_once __DIR__ . '/../includes/config.php';
$conn = antickets_db_connect();

/* =========================
   HELPER FUNCTIONS
========================= */

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* CSRF PROTECTION */

if (empty($_SESSION['event_csrf_token'])) {
    $_SESSION['event_csrf_token'] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION['event_csrf_token'];

/* =========================
   NOTIFICATIONS
========================= */

$pending_resets = [];
$result = $conn->query("
    SELECT id, email
    FROM password_resets
    WHERE status = 'pending' AND expires_at > NOW()
    ORDER BY id DESC
");
if ($result) {
    $pending_resets = $result->fetch_all(MYSQLI_ASSOC);
}

$completed_resets = [];
$result = $conn->query("
    SELECT id, email
    FROM password_resets
    WHERE status = 'completed'
    ORDER BY id DESC
");
if ($result) {
    $completed_resets = $result->fetch_all(MYSQLI_ASSOC);
}

$recent_orders = [];
try {
    $result = $conn->query("
        SELECT o.id, e.title AS event_title, l.fullname AS user_name, o.payment_status AS status
        FROM orders o
        LEFT JOIN events e ON o.event_id = e.id
        LEFT JOIN login l ON o.user_id = l.id
        ORDER BY o.id DESC
        LIMIT 5
    ");
    if ($result) {
        $recent_orders = $result->fetch_all(MYSQLI_ASSOC);
    }
} catch (Throwable $exception) {
    $recent_orders = [];
}

/* =========================
   EVENT ACTIONS
========================= */

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    $event_id = filter_var(
        $_POST['event_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $submitted_token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submitted_token) ||
        !hash_equals($csrf_token, $submitted_token)
    ) {
        http_response_code(403);
        $error_message = "Invalid request token.";
    } elseif (!$event_id || $event_id < 1) {
        $error_message = "Invalid event ID.";
    } elseif ($action === 'delete_event') {

        $stmt = $conn->prepare(
            "DELETE FROM events WHERE id = ?"
        );

        $stmt->bind_param("i", $event_id);

        if ($stmt->execute()) {
            $stmt->close();

            header("Location: eventmanagement.php?message=deleted");
            exit;
        }

        $error_message = "Unable to delete event.";
        $stmt->close();

    } elseif ($action === 'toggle_status') {

        $stmt = $conn->prepare("
            UPDATE events
            SET status = CASE
                WHEN UPPER(status) = 'AVAILABLE'
                THEN 'UNAVAILABLE'
                ELSE 'AVAILABLE'
            END
            WHERE id = ?
        ");

        $stmt->bind_param("i", $event_id);

        if ($stmt->execute()) {
            $stmt->close();

            header("Location: eventmanagement.php?message=updated");
            exit;
        }

        $error_message = "Unable to update event status.";
        $stmt->close();
    }
}

/* =========================
   EVENT FILTER
========================= */

$filter = $_GET['filter'] ?? 'all';

$allowed_filters = [
    'all',
    'sports',
    'musical'
];

if (!in_array($filter, $allowed_filters, true)) {
    $filter = 'all';
}

$sql = "SELECT * FROM events";

if ($filter === 'sports') {
    $sql .= " WHERE LOWER(TRIM(category)) = 'sports'";
} elseif ($filter === 'musical') {
    $sql .= " WHERE LOWER(TRIM(category)) = 'musical'";
}

$sql .= " ORDER BY id DESC";

$events_result = $conn->query($sql);

/* =========================
   EVENT COUNTS
========================= */

$total_events = 0;
$available_events = 0;
$unavailable_events = 0;

$count_result = $conn->query("
    SELECT
        COUNT(*) AS total,
        SUM(
            CASE
                WHEN UPPER(status) = 'AVAILABLE'
                THEN 1 ELSE 0
            END
        ) AS available,
        SUM(
            CASE
                WHEN UPPER(status) = 'UNAVAILABLE'
                THEN 1 ELSE 0
            END
        ) AS unavailable
    FROM events
");

if ($count_result) {
    $counts = $count_result->fetch_assoc();

    $total_events = (int)$counts['total'];
    $available_events = (int)$counts['available'];
    $unavailable_events = (int)$counts['unavailable'];
}

$message = $_GET['message'] ?? '';

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Event Management | ANTICKETS</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Lora:wght@500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>

/* =========================
   BRAND COLORS
========================= */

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
}

/* =========================
   GENERAL
========================= */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'DM Sans', sans-serif;
    background: #F4F7FA;
    color: var(--navy);
}

a {
    text-decoration: none;
}

button,
select,
input {
    font-family: inherit;
}

button {
    cursor: pointer;
}

/* =========================
   SIDEBAR
========================= */

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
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
    border-bottom: 1px solid rgba(255,255,255,0.12);
}

.sidebar-logo img {
    width: 150px;
    height: auto;
    max-height: 65px;
    object-fit: contain;
}

/* ADMIN PROFILE */

.admin-profile {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 25px 20px;
    border-bottom: 1px solid rgba(255,255,255,0.12);
}

.profile-icon {
    width: 43px;
    height: 43px;
    border: 1px solid rgba(255,255,255,0.6);
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 21px;
}

.profile-name {
    font-weight: 700;
    font-size: 16px;
}

.profile-role {
    font-size: 12px;
    color: var(--tan);
    margin-top: 4px;
}

/* SIDEBAR MENU */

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
    background: rgba(255,255,255,0.12);
}

.sidebar-menu a.active {
    background: var(--cream);
    color: var(--brown);
    font-weight: 700;
    border-left: 4px solid var(--yellow);
}

/* =========================
   MAIN CONTENT
========================= */

.main {
    margin-left: 250px;
    min-height: 100vh;
}

/* TOPBAR */

.topbar {
    height: 75px;
    background: #F4F7FA;
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 35px;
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
    font-size: 16px;
    font-weight: 700;
    color: var(--brown);
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 28px;
}

.dropdown-wrapper {
    position: relative;
}

.notification {
    width: 44px;
    height: 44px;
    min-width: 44px;
    min-height: 44px;
    background: transparent;
    border: none;
    border-radius: 10px;
    color: var(--brown);
    font-size: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
    cursor: pointer;
}

.notification:active {
    transform: scale(0.97);
}

.notification:hover,
.notification.active {
    background: #E8EFF6;
}

.notification-menu {
    width: 355px;
    max-width: calc(100vw - 30px);
}

.dropdown-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 19px 20px;
    border-bottom: 1px solid var(--border);
}

.dropdown-header h3 {
    font-family: 'Lora', serif;
    font-size: 17px;
}

.dropdown-header span {
    font-size: 11px;
    color: var(--muted);
}

.notification-list {
    max-height: 330px;
    overflow-y: auto;
}

.notification-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 16px 18px;
    border-bottom: 1px solid #E8EFF6;
    color: var(--navy);
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.notification-item:hover {
    background: #F4F7FA;
}

.notification-item-icon {
    width: 37px;
    height: 37px;
    min-width: 37px;
    border-radius: 10px;
    background: #FFE9D6;
    color: var(--red);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
}

.notification-item-content {
    min-width: 0;
}

.notification-item-content strong {
    display: block;
    font-size: 13px;
    margin-bottom: 5px;
    overflow-wrap: anywhere;
}

.notification-item-content p {
    font-size: 12px;
    color: #627D98;
    line-height: 1.5;
    margin-bottom: 5px;
    overflow-wrap: anywhere;
}

.notification-item-content small {
    font-size: 11px;
    color: var(--blue);
    font-weight: 700;
}

.notification-item-content form button {
    padding: 7px 16px;
    border: 1px solid #D9E2EC;
    border-radius: 8px;
    background: #fff;
    color: #102A43;
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    min-height: 36px;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.notification-item-content form button:hover {
    background: #E8EFF6;
}

.notification-item-content form button[value="approve"],
.notification-item-content form button[value="ack"] {
    background: #102A43;
    color: #fff;
    border-color: #102A43;
}

.notification-item-content form button[value="approve"]:hover,
.notification-item-content form button[value="ack"]:hover {
    background: #5a3326;
}

.dropdown-empty {
    padding: 35px 20px;
    text-align: center;
    color: var(--muted);
}

.dropdown-empty i {
    display: block;
    font-size: 27px;
    margin-bottom: 12px;
}

.dropdown-empty p {
    font-size: 13px;
}

.dropdown-footer {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 9px;
    padding: 15px;
    background: #F4F7FA;
    color: var(--red);
    font-size: 12px;
    font-weight: 700;
}

.dropdown-footer:hover {
    background: var(--cream);
}

.notification-dot {
    position: absolute;
    top: 6px;
    right: 6px;
    width: 8px;
    height: 8px;
    background: var(--red);
    border-radius: 50%;
    border: 1px solid white;
}

.topbar-admin {
    display: flex;
    align-items: center;
    gap: 12px;
    background: transparent;
    border: none;
    border-radius: 10px;
    min-height: 44px;
    padding: 6px 10px;
    font-family: inherit;
    font-size: 14px;
    font-weight: 600;
    color: var(--navy);
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
    cursor: pointer;
}

.topbar-admin:hover,
.topbar-admin.active {
    background: #E8EFF6;
}

.dropdown-chevron {
    font-size: 10px;
    color: #627D98;
    transition: transform 200ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.topbar-admin.active .dropdown-chevron {
    transform: rotate(180deg);
}

.dropdown-menu {
    display: none;
    position: absolute;
    top: calc(100% + 14px);
    right: 0;
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
    box-shadow: 0 12px 35px rgba(58,31,22,0.15);
    z-index: 1000;
    overflow: hidden;
}

.dropdown-menu.show {
    display: block;
}

.admin-menu {
    width: 245px;
}

.admin-menu-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 19px;
    color: inherit;
}

.admin-menu-avatar {
    width: 43px;
    height: 43px;
    min-width: 43px;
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
    font-size: 11px;
    color: var(--muted);
    margin-top: 4px;
}

.dropdown-divider {
    height: 1px;
    background: var(--border);
}

.admin-menu-link {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 15px 19px;
    color: var(--navy);
    font-size: 13px;
    font-weight: 600;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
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

/* =========================
   CONTENT AREA
========================= */

.content {
    padding: 35px;
    max-width: 1600px;
    margin: auto;
}

/* PAGE HEADING */

.page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 30px;
}

.page-label {
    color: #627D98;
    font-size: 12px;
    letter-spacing: 4px;
    font-weight: 700;
    margin-bottom: 12px;
}

.page-heading h1 {
    font-family: 'Lora', serif;
    font-size: 34px;
    font-weight: 700;
    color: var(--navy);
    margin-bottom: 9px;
}

.page-heading p {
    font-size: 14px;
    color: var(--muted);
}

/* CREATE EVENT BUTTON */

.create-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    min-height: 44px;
    background: var(--red);
    color: white;
    padding: 11px 22px;
    border-radius: 9px;
    font-size: 14px;
    font-weight: 700;
    white-space: nowrap;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.create-btn:hover {
    background: #E67400;
}

.create-btn:active {
    transform: scale(0.97);
}

/* =========================
   EVENT STATISTICS
========================= */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 23px;
    display: flex;
    align-items: center;
    gap: 18px;
    min-height: 125px;
    box-shadow: 0 3px 10px rgba(58,31,22,0.04);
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
    background: rgba(230, 116, 0, 0.12);
    color: var(--red);
}

.stat-icon.navy {
    background: rgba(16, 42, 67, 0.10);
    color: var(--navy);
}

.stat-icon.yellow {
    background: rgba(255, 138, 0, 0.16);
    color: #B85C00;
}

.stat-info h3 {
    font-size: 13px;
    font-weight: 600;
    color: #243B53;
    margin-bottom: 8px;
}

.stat-info h2 {
    font-family: 'DM Sans', sans-serif;
    font-size: 28px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

/* =========================
   EVENTS SECTION
========================= */

.events-section {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 25px;
    box-shadow: 0 3px 10px rgba(58,31,22,0.04);
}

.events-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 24px;
}

.events-title {
    display: flex;
    align-items: center;
    gap: 12px;
}

.events-title-icon {
    width: 38px;
    height: 38px;
    background: var(--red);
    color: white;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.events-title h2 {
    font-family: 'Lora', serif;
    font-size: 21px;
    color: var(--navy);
}

/* FILTER */

.filter-select {
    min-width: 170px;
    min-height: 44px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: #F4F7FA;
    padding: 0 15px;
    font-size: 14px;
    font-weight: 600;
    color: var(--brown);
    outline: none;
    cursor: pointer;
    transition: border-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.filter-select:focus {
    border-color: var(--red);
}

/* =========================
   EVENTS TABLE
========================= */

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.events-table {
    width: 100%;
    min-width: 1150px;
    border-collapse: collapse;
}

.events-table thead {
    background: #E8EFF6;
}

.events-table th {
    padding: 16px 13px;
    text-align: left;
    font-size: 12px;
    font-weight: 700;
    color: var(--brown);
    white-space: nowrap;
}

.events-table td {
    padding: 16px 13px;
    font-size: 13px;
    color: var(--navy);
    border-bottom: 1px solid #E8EFF6;
    vertical-align: middle;
    font-variant-numeric: tabular-nums;
}

.events-table tbody tr:hover {
    background: #FFFAF2;
}

.events-table tbody tr:last-child td {
    border-bottom: none;
}

/* EVENT IMAGE */

.event-image {
    width: 58px;
    height: 58px;
    border-radius: 9px;
    background: #E8EFF6;
    display: flex;
    justify-content: center;
    align-items: center;
    overflow: hidden;
    color: var(--brown);
    font-size: 20px;
}

.event-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.event-name {
    font-weight: 700;
    color: var(--navy);
}

/* STATUS BUTTON */

.status-btn {
    border: none;
    min-height: 44px;
    padding: 8px 14px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    min-width: 105px;
    transition: opacity 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.status-btn.available {
    background: #DCEEDB;
    color: #276331;
}

.status-btn.unavailable {
    background: #FFE9D6;
    color: #E67400;
}

.status-btn:hover {
    opacity: 0.9;
}

.status-btn:active {
    transform: scale(0.97);
}

/* ACTION BUTTONS */

.actions {
    display: flex;
    align-items: center;
    gap: 9px;
}

.action-btn {
    width: 44px;
    height: 44px;
    min-width: 44px;
    min-height: 44px;
    border-radius: 8px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 14px;
    border: 1px solid var(--border);
    background: #F4F7FA;
    color: var(--brown);
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.action-btn:active {
    transform: scale(0.97);
}

.action-btn:hover {
    background: #E8EFF6;
}

.action-btn.edit {
    color: var(--blue);
}

.action-btn.delete {
    color: var(--red);
}

.action-btn.delete:hover {
    background: #FFE9D6;
}

/* EMPTY TABLE */

.empty-state {
    text-align: center;
    padding: 45px 20px !important;
    color: var(--muted) !important;
}

.empty-state i {
    font-size: 30px;
    margin-bottom: 12px;
    display: block;
}

/* ALERTS */

.alert {
    padding: 14px 18px;
    border-radius: 9px;
    margin-bottom: 20px;
    font-size: 13px;
    font-weight: 600;
}

.alert.success {
    background: #DCEEDB;
    color: #276331;
}

.alert.error {
    background: #FFE9D6;
    color: #E67400;
}

/* =========================
   RESPONSIVE
========================= */

@media (max-width: 1100px) {
    .stats-grid {
        gap: 12px;
    }

    .stat-card {
        padding: 17px;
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

    .stats-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .topbar {
        padding: 0 18px;
    }

    .topbar-right {
        gap: 15px;
    }

    .page-heading {
        flex-direction: column;
        align-items: flex-start;
    }

    .page-heading h1 {
        font-size: 27px;
    }

    .events-section {
        padding: 17px;
    }

    .events-header {
        flex-direction: column;
        align-items: flex-start;
    }

    .filter-select {
        width: 100%;
        font-size: 16px;
    }
}


/* EVENT CATEGORY BADGES */
.category-badge {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 10px;
    border-radius: 8px;
    background: #E8EFF6;
    color: #102A43;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}
.category-badge.sports {
    background: #E4EDF5;
    color: #1976D2;
}
.category-badge.musical {
    background: #F4F7FA;
    color: #E67400;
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

<!-- =========================
     SIDEBAR
========================= -->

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

        <a href="eventmanagement.php" class="active">
            <i class="fa-regular fa-calendar-days"></i>
            <span>Event Management</span>
        </a>

        <a href="ticketinventory.php">
            <i class="fa-solid fa-ticket"></i>
            <span>Ticket Inventory</span>
        </a>

        <a href="usermanagement.php">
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

<!-- =========================
     MAIN
========================= -->

<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<div class="main">

    <!-- TOP NAVIGATION -->

    <header class="topbar">

        <div class="topbar-left">
            <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Toggle navigation" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="topbar-title">
                Event Management
            </div>
        </div>

        <div class="topbar-right">

            <div class="dropdown-wrapper">

                <button
                    type="button"
                    class="notification"
                    id="notificationBtn"
                    title="Notifications"
                    aria-label="Notifications"
                    aria-expanded="false"
                    aria-controls="notificationMenu"
                >
                    <i class="fa-solid fa-bell"></i>
                    <?php if ($recent_orders || $pending_resets || $completed_resets): ?>
                        <span class="notification-dot"></span>
                    <?php endif; ?>
                </button>

                <div class="dropdown-menu notification-menu" id="notificationMenu">

                    <div class="dropdown-header">
                        <h3>Notifications</h3>
                        <span>Recent Orders</span>
                    </div>

                    <div class="notification-list">

                        <?php foreach ($pending_resets as $reset): ?>
                            <div class="notification-item">
                                <div class="notification-item-icon">
                                    <i class="fa-solid fa-key"></i>
                                </div>
                                <div class="notification-item-content">
                                    <strong>Password reset request</strong>
                                    <p><?php echo e($reset['email']); ?></p>
                                    <form method="post" action="admin_topbar_action.php" style="display:flex;gap:6px;margin-top:6px;">
                                        <?php echo antickets_csrf_field(); ?>
                                        <input type="hidden" name="return" value="<?php echo e($_SERVER['REQUEST_URI'] ?? 'eventmanagement.php'); ?>">
                                        <input type="hidden" name="reset_id" value="<?php echo (int)$reset['id']; ?>">
                                        <button type="submit" name="reset_action" value="approve">Approve</button>
                                        <button type="submit" name="reset_action" value="reject">Reject</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php foreach ($completed_resets as $reset): ?>
                            <div class="notification-item">
                                <div class="notification-item-icon">
                                    <i class="fa-solid fa-circle-check"></i>
                                </div>
                                <div class="notification-item-content">
                                    <strong>Password changed</strong>
                                    <p><?php echo e($reset['email']); ?> changed their password.</p>
                                    <form method="post" action="admin_topbar_action.php" style="display:flex;gap:6px;margin-top:6px;">
                                        <?php echo antickets_csrf_field(); ?>
                                        <input type="hidden" name="return" value="<?php echo e($_SERVER['REQUEST_URI'] ?? 'eventmanagement.php'); ?>">
                                        <input type="hidden" name="reset_id" value="<?php echo (int)$reset['id']; ?>">
                                        <button type="submit" name="reset_action" value="ack">Approve</button>
                                        <button type="submit" name="reset_action" value="dismiss">Dismiss</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php foreach ($recent_orders as $order): ?>
                            <a href="sales.php" class="notification-item">
                                <div class="notification-item-icon">
                                    <i class="fa-solid fa-ticket"></i>
                                </div>
                                <div class="notification-item-content">
                                    <strong><?php echo e($order['user_name'] ?? 'Guest'); ?></strong>
                                    <p>
                                        Order #<?php echo (int)$order['id']; ?>
                                        â€” <?php echo e($order['event_title'] ?? 'General Event'); ?>
                                    </p>
                                    <small>Status: <?php echo e(ucfirst($order['status'] ?? 'Pending')); ?></small>
                                </div>
                            </a>
                        <?php endforeach; ?>

                        <?php if (!$recent_orders && !$pending_resets && !$completed_resets): ?>
                            <div class="dropdown-empty">
                                <i class="fa-regular fa-bell-slash"></i>
                                <p>No recent orders found.</p>
                            </div>
                        <?php endif; ?>

                    </div>

                    <a href="sales.php" class="dropdown-footer">
                        View Sales
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>

                </div>

            </div>

            <div class="dropdown-wrapper">

                <button
                    type="button"
                    class="topbar-admin"
                    id="adminBtn"
                    title="Admin Profile"
                    aria-label="Admin Profile"
                    aria-expanded="false"
                    aria-controls="adminMenu"
                >
                    <div class="topbar-avatar">
                        <i class="fa-solid fa-user"></i>
                    </div>

                    <span>Admin</span>

                    <i class="fa-solid fa-chevron-down dropdown-chevron"></i>
                </button>

                <div class="dropdown-menu admin-menu" id="adminMenu">

                    <a href="adminaccount.php" class="admin-menu-header">
                        <div class="admin-menu-avatar">
                            <i class="fa-solid fa-user"></i>
                        </div>
                        <div>
                            <strong>Administrator</strong>
                            <p>ANTICKETS Admin</p>
                        </div>
                    </a>

                    <div class="dropdown-divider"></div>

                    <a href="adminaccount.php" class="admin-menu-link">
                        <i class="fa-solid fa-user-gear"></i>
                        My Account
                    </a>

                    <a href="admindashboard.php" class="admin-menu-link">
                        <i class="fa-solid fa-house"></i>
                        Dashboard
                    </a>

                    <div class="dropdown-divider"></div>

                    <a
                        href="../logout.php"
                        class="admin-menu-link logout-link"
                        onclick="return confirm('Are you sure you want to log out?');"
                    >
                        <i class="fa-solid fa-right-from-bracket"></i>
                        Log Out
                    </a>

                </div>

            </div>

        </div>

    </header>

    <!-- MAIN CONTENT -->

    <main class="content">

        <!-- PAGE HEADER -->

        <section class="page-heading">

            <div>

                <div class="page-label">
                    EVENT MANAGEMENT
                </div>

                <h1>Manage Events</h1>

                <p>
                    Create, organize, and manage your posted events.
                </p>

            </div>

            <a href="create_event.php" class="create-btn">
                <i class="fa-solid fa-plus"></i>
                Create Event
            </a>

        </section>

        <!-- FEEDBACK -->

        <?php if ($message === 'deleted'): ?>

            <div class="alert success">
                Event deleted successfully.
            </div>

        <?php elseif ($message === 'updated'): ?>

            <div class="alert success">
                Event status updated successfully.
            </div>

        <?php endif; ?>

        <?php if (!empty($error_message)): ?>

            <div class="alert error">
                <?php echo e($error_message); ?>
            </div>

        <?php endif; ?>

        <!-- EVENT STATISTICS -->

        <section class="stats-grid">

            <!-- TOTAL EVENTS -->

            <div class="stat-card">

                <div class="stat-icon red">
                    <i class="fa-regular fa-calendar-days"></i>
                </div>

                <div class="stat-info">
                    <h3>Total Events</h3>

                    <h2>
                        <?php echo number_format($total_events); ?>
                    </h2>
                </div>

            </div>

            <!-- AVAILABLE EVENTS -->

            <div class="stat-card">

                <div class="stat-icon navy">
                    <i class="fa-solid fa-circle-check"></i>
                </div>

                <div class="stat-info">
                    <h3>Available Events</h3>

                    <h2>
                        <?php echo number_format($available_events); ?>
                    </h2>
                </div>

            </div>

            <!-- UNAVAILABLE EVENTS -->

            <div class="stat-card">

                <div class="stat-icon yellow">
                    <i class="fa-solid fa-circle-xmark"></i>
                </div>

                <div class="stat-info">
                    <h3>Unavailable Events</h3>

                    <h2>
                        <?php echo number_format($unavailable_events); ?>
                    </h2>
                </div>

            </div>

        </section>

        <!-- =========================
             POSTED EVENTS TABLE
        ========================= -->

        <section class="events-section">

            <div class="events-header">

                <div class="events-title">

                    <div class="events-title-icon">
                        <i class="fa-solid fa-list"></i>
                    </div>

                    <h2>Posted Events</h2>

                </div>

                <!-- FILTER -->

                <form method="GET" id="filterForm">

                    <select
                        name="filter"
                        class="filter-select"
                        aria-label="Filter events"
                        onchange="this.form.submit()"
                    >

                        <option
                            value="all"
                            <?php echo $filter === 'all' ? 'selected' : ''; ?>
                        >
                            All Events
                        </option>

                        <option
                            value="sports"
                            <?php echo $filter === 'sports' ? 'selected' : ''; ?>
                        >
                            Sports
                        </option>

                        <option
                            value="musical"
                            <?php echo $filter === 'musical' ? 'selected' : ''; ?>
                        >
                            Musical
                        </option>

                    </select>

                </form>

            </div>

            <!-- TABLE -->

            <div class="table-wrapper">

                <table class="events-table">

                    <thead>

                        <tr>
                            <th>Image</th>
                            <th>Event Name</th>
                            <th>Event Category</th>
                            <th>Artist / Team</th>
                            <th>Date</th>
                            <th>Venue</th>
                            <th>Time</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (
                        $events_result &&
                        $events_result->num_rows > 0
                    ): ?>

                        <?php while (
                            $row = $events_result->fetch_assoc()
                        ): ?>

                        <?php
                            $event_id = (int)$row['id'];

                            $status = strtoupper(
                                $row['status'] ?? 'AVAILABLE'
                            );

                            $status_class = (
                                $status === 'AVAILABLE'
                            ) ? 'available' : 'unavailable';

                            $event_name = $row['title']
                                ?? $row['event_name']
                                ?? 'Untitled Event';

                            $event_date = !empty($row['event_date'])
                                ? date('M d, Y', strtotime($row['event_date']))
                                : 'â€”';

                            $event_time = !empty($row['event_time'])
                                ? date('h:i A', strtotime($row['event_time']))
                                : 'â€”';
                        ?>

                        <tr>

                            <!-- IMAGE -->

                            <td>

                                <div class="event-image">

                                    <?php
                                    $event_image = '';
                                    if (!empty($row['image_path'])) {
                                        $raw_path = (string)$row['image_path'];
                                        $event_image = preg_match('#^https?://#i', $raw_path) ? $raw_path : '../' . ltrim($raw_path, '/');
                                    } elseif (!empty($row['image'])) {
                                        $event_image = '../uploads/' . basename($row['image']);
                                    }
                                    ?>
                                    <?php if ($event_image !== ''): ?>

                                        <img
                                            src="<?php echo e($event_image); ?>"
                                            alt="<?php echo e($event_name); ?>"
                                        >

                                    <?php else: ?>

                                        <i class="fa-regular fa-image"></i>

                                    <?php endif; ?>

                                </div>

                            </td>

                            <!-- EVENT NAME -->

                            <td>
                                <span class="event-name">
                                    <?php echo e($event_name); ?>
                                </span>
                            </td>

                            <!-- EVENT CATEGORY -->

                            <td>
                                <?php $category = strtolower(trim((string)($row['category'] ?? ''))); ?>
                                <?php if ($category === 'sports'): ?>
                                    <span class="category-badge sports"><i class="fa-solid fa-trophy"></i> Sports</span>
                                <?php elseif ($category === 'musical'): ?>
                                    <span class="category-badge musical"><i class="fa-solid fa-music"></i> Musical</span>
                                <?php else: ?>
                                    <span class="category-badge"><?php echo e($row['category'] ?: 'Uncategorized'); ?></span>
                                <?php endif; ?>
                            </td>

                            <!-- ARTIST -->

                            <td>
                                <?php echo e(($row['artist'] ?? '') ?: ($row['artist_team'] ?? 'â€”')); ?>
                            </td>

                            <!-- DATE -->

                            <td>
                                <?php echo e($event_date); ?>
                            </td>

                            <!-- VENUE -->

                            <td>
                                <?php echo e($row['venue'] ?? 'â€”'); ?>
                            </td>

                            <!-- TIME -->

                            <td>
                                <?php echo e($event_time); ?>
                            </td>

                            <!-- STATUS -->

                            <td>

                                <form method="POST">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo e($csrf_token); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="toggle_status"
                                    >

                                    <input
                                        type="hidden"
                                        name="event_id"
                                        value="<?php echo $event_id; ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="status-btn <?php echo $status_class; ?>"
                                        title="Click to change event availability"
                                    >
                                        <?php echo e($status); ?>
                                    </button>

                                </form>

                            </td>

                            <!-- ACTIONS -->

                            <td>

                                <div class="actions">

                                    <!-- VIEW -->

                                    <a
                                        href="view_ticket_buyers.php?id=<?php echo $event_id; ?>"
                                        class="action-btn"
                                        title="View Details"
                                        aria-label="View event details"
                                    >
                                        <i class="fa-solid fa-eye"></i>
                                    </a>

                                    <!-- EDIT -->

                                    <a
                                        href="edit_event.php?id=<?php echo $event_id; ?>"
                                        class="action-btn edit"
                                        title="Edit Event"
                                        aria-label="Edit event"
                                    >
                                        <i class="fa-solid fa-pen"></i>
                                    </a>

                                    <!-- DELETE -->

                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Are you sure you want to delete this event?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo e($csrf_token); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete_event"
                                        >

                                        <input
                                            type="hidden"
                                            name="event_id"
                                            value="<?php echo $event_id; ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="action-btn delete"
                                            title="Delete Event"
                                            aria-label="Delete event"
                                        >
                                            <i class="fa-solid fa-trash"></i>
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="9" class="empty-state">

                                <i class="fa-regular fa-calendar-xmark"></i>

                                No events found.

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

<script>
const adminBtn = document.getElementById("adminBtn");
const adminMenu = document.getElementById("adminMenu");

const notificationBtn = document.getElementById("notificationBtn");
const notificationMenu = document.getElementById("notificationMenu");

function closeAdminMenu() {
    adminMenu.classList.remove("show");
    adminBtn.classList.remove("active");
    adminBtn.setAttribute("aria-expanded", "false");
    notificationMenu.classList.remove("show");
    notificationBtn.classList.remove("active");
    notificationBtn.setAttribute("aria-expanded", "false");
}

function toggleDropdown(btn, menu) {
    return function(event) {
        event.stopPropagation();
        const shouldOpen = !menu.classList.contains("show");
        closeAdminMenu();
        if (shouldOpen) {
            menu.classList.add("show");
            btn.classList.add("active");
            btn.setAttribute("aria-expanded", "true");
        }
    };
}

adminBtn.addEventListener("click", toggleDropdown(adminBtn, adminMenu));
notificationBtn.addEventListener("click", toggleDropdown(notificationBtn, notificationMenu));

if (new URLSearchParams(location.search).get("open") === "notif") {
    notificationBtn.click();
}

document.addEventListener("click", function(event) {
    if (!event.target.closest(".dropdown-wrapper")) closeAdminMenu();
});

document.addEventListener("keydown", function(event) {
    if (event.key === "Escape") {
        closeAdminMenu();
        var sb = document.getElementById("sidebar");
        if (sb && sb.classList.contains("open")) toggleSidebar();
    }
});

function toggleSidebar() {
    var sb = document.getElementById("sidebar");
    var ov = document.getElementById("sidebarOverlay");
    var btn = document.getElementById("sidebarToggle");
    if (!sb || !ov) return;
    var isOpen = sb.classList.toggle("open");
    ov.classList.toggle("active", isOpen);
    if (btn) btn.setAttribute("aria-expanded", isOpen ? "true" : "false");
}
</script>

</body>
</html>

<?php
$conn->close();
ob_end_flush();
?>
