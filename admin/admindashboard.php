<?php
ob_start();
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();

/* =========================
   DATABASE CONNECTION
========================= */

require_once __DIR__ . '/../includes/config.php';
$conn = antickets_db_connect();

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

/* =========================
   PASSWORD RESET REQUESTS
========================= */

$pending_resets = [];
$result = $conn->query("
    SELECT id, email, created_at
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

/* =========================
   DASHBOARD STATISTICS
========================= */

$total_events = 0;
$total_revenue = 0;
$total_tickets = 0;
$total_users = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM events
");

if ($result) {
    $total_events = (int)$result->fetch_assoc()["total"];
}

$result = $conn->query("
    SELECT
        COALESCE(SUM(total_price), 0) AS revenue,
        COALESCE(SUM(quantity), 0) AS tickets
    FROM orders
");

if ($result) {
    $row = $result->fetch_assoc();
    $total_revenue = (float)$row["revenue"];
    $total_tickets = (int)$row["tickets"];
}

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM login
    WHERE LOWER(usertype) != 'admin'
");

if ($result) {
    $total_users = (int)$result->fetch_assoc()["total"];
}

/* =========================
   RECENT ORDERS
========================= */

$recent_orders = [];

try {
    $result = $conn->query("
        SELECT
            o.id,
            e.title AS event_title,
            l.fullname AS user_name,
            o.payment_status AS status
        FROM orders o
        LEFT JOIN events e
            ON o.event_id = e.id
        LEFT JOIN login l
            ON o.user_id = l.id
        ORDER BY o.id DESC
        LIMIT 5
    ");

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $recent_orders[] = $row;
        }
    }
} catch (Throwable $exception) {
    $recent_orders = [];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Admin Dashboard | ANTICKETS</title>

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
    --text-muted: #627D98;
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

button {
    font-family: inherit;
    cursor: pointer;
}

button:focus-visible,
a:focus-visible {
    outline: 3px solid var(--yellow);
    outline-offset: 3px;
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
    z-index: 300;
    transition: transform 240ms cubic-bezier(0.32, 0.72, 0, 1);
}

.menu-toggle {
    display: none;
    width: 44px;
    height: 44px;
    border: none;
    border-radius: 9px;
    background: var(--navy);
    color: #fff;
    font-size: 18px;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.sidebar-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(16, 42, 67, 0.45);
    z-index: 200;
}
.sidebar-overlay.show { display: block; }

.sidebar-logo {
    height: 90px;
    display: flex;
    align-items: center;
    padding: 15px 25px;
    border-bottom: 1px solid rgba(255,255,255,0.12);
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
    transition: background-color 150ms ease, color 150ms ease;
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
   MAIN LAYOUT
========================= */

.main {
    margin-left: 250px;
    min-height: 100vh;
}

/* =========================
   TOP NAVBAR
========================= */

.topbar {
    height: 75px;
    background: #F4F7FA;
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 35px;
}

.topbar-title {
    font-size: 16px;
    font-weight: 700;
    color: var(--brown);
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 22px;
}

/* =========================
   DROPDOWN WRAPPERS
========================= */

.dropdown-wrapper {
    position: relative;
}

.notification {
    width: 44px;
    height: 44px;
    background: transparent;
    border: none;
    border-radius: 10px;
    color: var(--brown);
    font-size: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    transition: background-color 150ms ease;
    cursor: pointer;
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
    padding: 5px 8px;
    font-size: 14px;
    font-weight: 600;
    color: var(--navy);
    transition: background-color 150ms ease;
    cursor: pointer;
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
    transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1);
}

.topbar-admin.active .dropdown-chevron {
    transform: rotate(180deg);
}

/* =========================
   DROPDOWN MENUS
========================= */

.dropdown-menu {
    display: none;
    position: absolute;
    top: calc(100% + 14px);
    right: 0;
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
    box-shadow: 0 10px 24px rgba(16,42,67,0.12);
    z-index: 1000;
    overflow: hidden;
}

.dropdown-menu.show {
    display: block;
}

/* =========================
   NOTIFICATION DROPDOWN
========================= */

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
    color: var(--text-muted);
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
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.notification-item-content form button:active {
    transform: scale(0.97);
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
    color: var(--text-muted);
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

/* =========================
   ADMIN DROPDOWN
========================= */

.admin-menu {
    width: 245px;
}

.admin-menu-header {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 19px;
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
    color: var(--text-muted);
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
    transition: background-color 150ms ease;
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

/* =========================
   DASHBOARD CONTENT
========================= */

.content {
    padding: 35px;
    max-width: 1600px;
    margin: auto;
}

.page-label {
    color: #627D98;
    font-size: 12px;
    letter-spacing: 4px;
    font-weight: 700;
    margin-bottom: 12px;
}

.welcome-section {
    margin-bottom: 30px;
}

.welcome-section h1 {
    font-family: 'Lora', serif;
    font-size: 36px;
    font-weight: 700;
    color: var(--navy);
    margin-bottom: 10px;
}

.welcome-section p {
    font-size: 15px;
    color: var(--text-muted);
}

/* =========================
   STATISTIC CARDS
========================= */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 16px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 20px;
    min-height: 112px;
    display: flex;
    align-items: center;
    gap: 16px;
    box-shadow: 0 2px 8px rgba(16,42,67,0.04);
}

.stat-card.wide {
    grid-column: auto;
}

.stat-icon {
    width: 44px;
    height: 44px;
    min-width: 44px;
    border-radius: 10px;
    background: #F4F7FA;
    border: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.stat-icon.red {
    background: #FFF4E5;
    color: var(--red);
    border-color: #FFD9B3;
}

.stat-icon.navy {
    background: #E8EFF6;
    color: var(--navy);
}

.stat-icon.yellow {
    background: #FFF4E5;
    color: #B45309;
    border-color: #FFD9B3;
}

.stat-icon.tan {
    background: #F4F7FA;
    color: var(--brown);
}

.stat-icon.brown {
    background: #E8EFF6;
    color: var(--brown);
}

.stat-info {
    min-width: 0;
}

.stat-info h3 {
    font-size: 13px;
    font-weight: 600;
    color: #627D98;
    margin-bottom: 6px;
}

.stat-info h2 {
    font-family: 'DM Sans', sans-serif;
    font-size: 26px;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    color: var(--navy);
    overflow-wrap: anywhere;
}

/* =========================
   RECENT ORDERS
========================= */

.orders-section {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 25px;
    box-shadow: 0 3px 10px rgba(58,31,22,0.04);
}

.orders-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 22px;
}

.orders-title {
    display: flex;
    align-items: center;
    gap: 12px;
}

.orders-title-icon {
    width: 36px;
    height: 36px;
    background: var(--red);
    color: white;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.orders-title h2 {
    font-family: 'Lora', serif;
    font-size: 21px;
}

.view-orders-btn {
    background: var(--red);
    color: white;
    min-height: 44px;
    display: inline-flex;
    align-items: center;
    padding: 10px 18px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 700;
    transition: background-color 160ms ease, transform 160ms cubic-bezier(0.23, 1, 0.32, 1);
}

.view-orders-btn:hover {
    background: #E67400;
}
.view-orders-btn:active {
    transform: scale(0.97);
}

/* =========================
   ORDERS TABLE
========================= */

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.orders-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

.orders-table thead {
    background: #E8EFF6;
}

.orders-table th {
    padding: 16px;
    text-align: left;
    font-size: 13px;
    font-weight: 700;
    color: var(--brown);
}

.orders-table td {
    padding: 16px;
    font-size: 13px;
    font-variant-numeric: tabular-nums;
    border-bottom: 1px solid #E8EFF6;
}

.orders-table tbody tr:hover {
    background: #FFFAF2;
}

.orders-table tbody tr:last-child td {
    border-bottom: none;
}

.order-id {
    font-weight: 700;
}

.status {
    display: inline-block;
    padding: 6px 14px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 700;
    text-align: center;
    min-width: 85px;
}

.status.paid {
    background: #DCEEDB;
    color: #276331;
}

.status.pending {
    background: #FFE5AD;
    color: #E67400;
}

.status.cancelled {
    background: #FFE9D6;
    color: #E67400;
}

/* =========================
   RESPONSIVE
========================= */

@media (max-width: 1100px) {

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .stat-card,
    .stat-card.wide {
        grid-column: span 1;
    }
}

@media (max-width: 850px) {

    .sidebar {
        transform: translateX(-100%);
    }

    .sidebar.open {
        transform: translateX(0);
    }

    .menu-toggle {
        display: inline-flex;
    }

    .main {
        margin-left: 0;
    }

    .content {
        padding: 25px 18px;
    }
}

@media (max-width: 600px) {

    .topbar {
        padding: 0 16px;
        gap: 12px;
    }

    .topbar-right {
        gap: 12px;
    }

    .topbar-admin > span,
    .dropdown-chevron {
        display: none;
    }

    .notification-menu {
        width: min(320px, calc(100vw - 24px));
        right: -12px;
    }

    .admin-menu {
        width: 220px;
    }

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .welcome-section h1 {
        font-size: 26px;
    }

    .orders-section {
        padding: 18px;
    }

    .orders-header {
        flex-wrap: wrap;
    }
}

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        scroll-behavior: auto !important;
        transition-duration: 0.01ms !important;
        animation-duration: 0.01ms !important;
    }
}

</style>
</head>

<body>

<!-- =========================
     SIDEBAR
========================= -->

<aside class="sidebar">

    <div class="sidebar-logo">
        <img src="../assets/images/antickets_logo.png" alt="ANTICKETS Logo">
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

        <a href="admindashboard.php" class="active">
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
     MAIN DASHBOARD
========================= -->

<div class="sidebar-overlay" id="sidebarOverlay" onclick="document.querySelector('.sidebar').classList.remove('open');this.classList.remove('show');"></div>
<div class="main">

    <!-- TOP NAVBAR -->

    <header class="topbar">

        <div style="display:flex;align-items:center;gap:12px;min-width:0;">
            <button type="button" class="menu-toggle" aria-label="Toggle navigation menu" onclick="document.querySelector('.sidebar').classList.toggle('open');document.getElementById('sidebarOverlay').classList.toggle('show');">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="topbar-title">
                Admin Dashboard
            </div>
        </div>

        <div class="topbar-right">

            <!-- NOTIFICATION BUTTON -->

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

                    <?php if (!empty($recent_orders) || !empty($pending_resets) || !empty($completed_resets)): ?>
                        <span class="notification-dot"></span>
                    <?php endif; ?>

                </button>

                <!-- NOTIFICATION DROPDOWN -->

                <div
                    class="dropdown-menu notification-menu"
                    id="notificationMenu"
                >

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
                                    <p><?php echo e($reset["email"]); ?></p>
                                    <form method="post" action="admin_topbar_action.php" style="display:flex;gap:6px;margin-top:6px;">
                                        <?php echo antickets_csrf_field(); ?>
                                        <input type="hidden" name="return" value="<?php echo e($_SERVER['REQUEST_URI'] ?? 'admindashboard.php'); ?>">
                                        <input type="hidden" name="reset_id" value="<?php echo (int)$reset["id"]; ?>">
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
                                    <p><?php echo e($reset["email"]); ?> changed their password.</p>
                                    <form method="post" action="admin_topbar_action.php" style="display:flex;gap:6px;margin-top:6px;">
                                        <?php echo antickets_csrf_field(); ?>
                                        <input type="hidden" name="return" value="<?php echo e($_SERVER['REQUEST_URI'] ?? 'admindashboard.php'); ?>">
                                        <input type="hidden" name="reset_id" value="<?php echo (int)$reset["id"]; ?>">
                                        <button type="submit" name="reset_action" value="ack">Approve</button>
                                        <button type="submit" name="reset_action" value="dismiss">Dismiss</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php if (!empty($recent_orders)): ?>

                            <?php foreach ($recent_orders as $order): ?>

                                <a
                                    href="sales.php"
                                    class="notification-item"
                                >

                                    <div class="notification-item-icon">
                                        <i class="fa-solid fa-ticket"></i>
                                    </div>

                                    <div class="notification-item-content">

                                        <strong>
                                            <?php
                                                echo e(
                                                    $order["user_name"]
                                                    ?? "Guest"
                                                );
                                            ?>
                                        </strong>

                                        <p>
                                            Order #<?php
                                                echo (int)$order["id"];
                                            ?>
                                            —
                                            <?php
                                                echo e(
                                                    $order["event_title"]
                                                    ?? "General Event"
                                                );
                                            ?>
                                        </p>

                                        <small>
                                            Status:
                                            <?php
                                                echo e(
                                                    ucfirst(
                                                        $order["status"]
                                                        ?? "Pending"
                                                    )
                                                );
                                            ?>
                                        </small>

                                    </div>

                                </a>

                            <?php endforeach; ?>

                        <?php elseif (empty($pending_resets) && empty($completed_resets)): ?>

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

            <!-- ADMIN PROFILE BUTTON -->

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

                <!-- ADMIN DROPDOWN -->

                <div
                    class="dropdown-menu admin-menu"
                    id="adminMenu"
                >

                    <a href="adminaccount.php" class="admin-menu-header" style="text-decoration:none;color:inherit;">

                        <div class="admin-menu-avatar">
                            <i class="fa-solid fa-user"></i>
                        </div>

                        <div>

                            <strong>Administrator</strong>

                            <p>ANTICKETS Admin</p>

                        </div>

                    </a>

                    <div class="dropdown-divider"></div>

                    <a
                        href="adminaccount.php"
                        class="admin-menu-link"
                    >

                        <i class="fa-solid fa-user-gear"></i>

                        My Account

                    </a>

                    <a
                        href="admindashboard.php"
                        class="admin-menu-link"
                    >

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

    <!-- =========================
         CONTENT
    ========================= -->

    <main class="content">

        <!-- WELCOME -->

        <section class="welcome-section">

            <div class="page-label">
                DASHBOARD
            </div>

            <h1>Welcome, Admin!</h1>

            <p>
                Here's an overview of your events and sales.
            </p>

        </section>

        <!-- =========================
             STATISTICS
        ========================= -->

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

            <!-- TOTAL REVENUE -->

            <div class="stat-card">

                <div class="stat-icon navy">
                    <i class="fa-solid fa-peso-sign"></i>
                </div>

                <div class="stat-info">

                    <h3>Total Revenue</h3>

                    <h2>
                        ₱<?php echo number_format($total_revenue, 2); ?>
                    </h2>

                </div>

            </div>

            <!-- TICKETS SOLD -->

            <div class="stat-card">

                <div class="stat-icon yellow">
                    <i class="fa-solid fa-ticket"></i>
                </div>

                <div class="stat-info">

                    <h3>Total Tickets Sold</h3>

                    <h2>
                        <?php echo number_format($total_tickets); ?>
                    </h2>

                </div>

            </div>

            <!-- TOTAL USERS -->

            <div class="stat-card wide">

                <div class="stat-icon tan">
                    <i class="fa-solid fa-users"></i>
                </div>

                <div class="stat-info">

                    <h3>Total Users</h3>

                    <h2>
                        <?php echo number_format($total_users); ?>
                    </h2>

                </div>

            </div>

            <!-- TOTAL SALES -->

            <div class="stat-card wide">

                <div class="stat-icon brown">
                    <i class="fa-solid fa-money-bill-wave"></i>
                </div>

                <div class="stat-info">

                    <h3>Total Sales</h3>

                    <h2>
                        ₱<?php echo number_format($total_revenue, 2); ?>
                    </h2>

                </div>

            </div>

        </section>

        <!-- =========================
             RECENT ORDERS
        ========================= -->

        <section class="orders-section">

            <div class="orders-header">

                <div class="orders-title">

                    <div class="orders-title-icon">
                        <i class="fa-solid fa-list"></i>
                    </div>

                    <h2>Recent Orders</h2>

                </div>

                <a href="sales.php" class="view-orders-btn">

                    View All Orders

                    <i class="fa-solid fa-arrow-right"></i>

                </a>

            </div>

            <div class="table-wrapper">

                <table class="orders-table">

                    <thead>

                        <tr>
                            <th>Order ID</th>
                            <th>Event</th>
                            <th>User</th>
                            <th>Status</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!empty($recent_orders)): ?>

                        <?php foreach ($recent_orders as $order): ?>

                            <?php

                                $status = strtolower(
                                    trim($order["status"] ?? "pending")
                                );

                                if (
                                    in_array(
                                        $status,
                                        ["paid", "completed", "success"],
                                        true
                                    )
                                ) {

                                    $status_class = "paid";

                                } elseif (
                                    in_array(
                                        $status,
                                        ["cancelled", "canceled", "failed"],
                                        true
                                    )
                                ) {

                                    $status_class = "cancelled";

                                } else {

                                    $status_class = "pending";

                                }

                            ?>

                            <tr>

                                <td class="order-id">
                                    #<?php echo (int)$order["id"]; ?>
                                </td>

                                <td>
                                    <?php
                                        echo e(
                                            $order["event_title"]
                                            ?? "General Event"
                                        );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                        echo e(
                                            $order["user_name"]
                                            ?? "Guest"
                                        );
                                    ?>
                                </td>

                                <td>

                                    <span class="status <?php
                                        echo e($status_class);
                                    ?>">

                                        <?php echo e(ucfirst($status)); ?>

                                    </span>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td
                                colspan="4"
                                style="text-align:center;padding:30px;"
                            >

                                No recent orders found.

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

<!-- =========================
     DROPDOWN JAVASCRIPT
========================= -->

<script>

const notificationBtn = document.getElementById("notificationBtn");
const notificationMenu = document.getElementById("notificationMenu");

const adminBtn = document.getElementById("adminBtn");
const adminMenu = document.getElementById("adminMenu");

/* CLOSE ALL DROPDOWNS */

function closeDropdowns() {

    notificationMenu.classList.remove("show");
    adminMenu.classList.remove("show");

    notificationBtn.classList.remove("active");
    adminBtn.classList.remove("active");

    notificationBtn.setAttribute("aria-expanded", "false");
    adminBtn.setAttribute("aria-expanded", "false");

}

/* OPEN BELL WHEN LINKED FROM OTHER PAGES */

if (new URLSearchParams(location.search).get("open") === "notif") {
    notificationMenu.classList.add("show");
    notificationBtn.classList.add("active");
    notificationBtn.setAttribute("aria-expanded", "true");
}

/* NOTIFICATION BUTTON */

notificationBtn.addEventListener("click", function(event) {

    event.stopPropagation();

    const shouldOpen = !notificationMenu.classList.contains("show");

    closeDropdowns();

    if (shouldOpen) {

        notificationMenu.classList.add("show");
        notificationBtn.classList.add("active");

        notificationBtn.setAttribute("aria-expanded", "true");

    }

});

/* ADMIN PROFILE BUTTON */

adminBtn.addEventListener("click", function(event) {

    event.stopPropagation();

    const shouldOpen = !adminMenu.classList.contains("show");

    closeDropdowns();

    if (shouldOpen) {

        adminMenu.classList.add("show");
        adminBtn.classList.add("active");

        adminBtn.setAttribute("aria-expanded", "true");

    }

});

/* CLOSE WHEN CLICKING OUTSIDE */

document.addEventListener("click", function(event) {

    if (!event.target.closest(".dropdown-wrapper")) {
        closeDropdowns();
    }

});

/* CLOSE WITH ESCAPE */

document.addEventListener("keydown", function(event) {

    if (event.key === "Escape") {

        closeDropdowns();

    }

});

</script>

</body>
</html>

<?php
$conn->close();
ob_end_flush();
?>
