<?php
ob_start();
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();

/* =========================
   DATABASE CONNECTION
========================= */

require_once __DIR__ . '/../includes/config.php';
$conn = antickets_db_connect();

date_default_timezone_set('Asia/Manila');

/* =========================
   HELPER FUNCTION
========================= */

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

/* =========================
   FETCH USERS
========================= */

$users = [];
$error_message = '';

try {

    $result = $conn->query("
        SELECT
            id,
            fullname,
            email,
            status,
            last_login,
            email_verified
        FROM login
        WHERE LOWER(usertype) != 'admin'
        ORDER BY fullname ASC
    ");

} catch (Throwable $exception) {

    // Compatibility with databases that do not
    // have status, last_login or email_verified columns.

    try {

        $result = $conn->query("
            SELECT
                id,
                fullname,
                email,
                'ACTIVE' AS status,
                NULL AS last_login,
                1 AS email_verified
            FROM login
            WHERE LOWER(usertype) != 'admin'
            ORDER BY fullname ASC
        ");

    } catch (Throwable $exception) {

        $result = false;
        $error_message = "Unable to load users.";

    }
}

if ($result) {

    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }

}

/* =========================
   USER STATISTICS
========================= */

$total_users = count($users);
$active_users = 0;
$inactive_users = 0;
$pending_users = 0;

foreach ($users as $user_row) {

    $status = strtoupper(
        trim($user_row['status'] ?? 'ACTIVE')
    );

    $is_verified =
        !isset($user_row['email_verified']) ||
        (int)$user_row['email_verified'] === 1;

    if ($status === 'INACTIVE') {

        $inactive_users++;

    } elseif (!$is_verified) {

        // Registered but has not confirmed the email address yet.
        $pending_users++;

    } else {

        $active_users++;

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>User Management | ANTICKETS</title>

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
input,
select {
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
    transition: background-color 150ms ease, color 150ms ease;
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
    cursor: pointer;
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

/* TOP NAVIGATION */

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
    gap: 28px;
}

.notification {
    background: none;
    border: none;
    color: var(--brown);
    font-size: 20px;
    position: relative;
}

.notification-dot {
    position: absolute;
    top: -3px;
    right: -4px;
    width: 8px;
    height: 8px;
    background: var(--red);
    border-radius: 50%;
}

.topbar-admin {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 14px;
    font-weight: 600;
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
   MAIN CONTENT
========================= */

.content {
    padding: 35px;
    max-width: 1600px;
    margin: auto;
}

/* PAGE HEADER */

.page-heading {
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

/* =========================
   STATISTICS
========================= */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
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
    width: 60px;
    height: 60px;
    min-width: 60px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 23px;
}

.stat-icon.red {
    background: var(--red);
    color: white;
}

.stat-icon.navy {
    background: var(--navy);
    color: white;
}

.stat-icon.yellow {
    background: var(--yellow);
    color: var(--brown);
}

.stat-icon.gray {
    background: #E8EFF6;
    color: var(--brown);
}

.stat-info h3 {
    font-size: 13px;
    font-weight: 600;
    color: #243B53;
    margin-bottom: 8px;
}

.stat-info h2 {
    font-family: 'Lora', serif;
    font-size: 29px;
    font-weight: 700;
}

/* =========================
   USER MANAGEMENT SECTION
========================= */

.users-section {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 25px;
    box-shadow: 0 3px 10px rgba(58,31,22,0.04);
}

/* SECTION HEADER */

.users-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 24px;
}

.users-title {
    display: flex;
    align-items: center;
    gap: 12px;
}

.users-title-icon {
    width: 38px;
    height: 38px;
    background: var(--red);
    color: white;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.users-title h2 {
    font-family: 'Lora', serif;
    font-size: 21px;
    color: var(--navy);
}

.users-count {
    font-size: 12px;
    color: var(--muted);
    font-weight: 600;
}

/* =========================
   SEARCH AND FILTER
========================= */

.tools-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    margin-bottom: 22px;
}

.search-wrap {
    position: relative;
    flex: 1;
    max-width: 430px;
}

.search-wrap i {
    position: absolute;
    left: 16px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 15px;
    color: #627D98;
}

.search-input {
    width: 100%;
    height: 44px;
    padding: 0 15px 0 44px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: #F4F7FA;
    color: var(--navy);
    font-size: 13px;
    outline: none;
}

.search-input:focus {
    border-color: var(--red);
}

.search-input::placeholder {
    color: #94A3B8;
}

.status-select {
    min-width: 175px;
    height: 44px;
    padding: 0 15px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: #F4F7FA;
    color: var(--brown);
    font-size: 13px;
    font-weight: 600;
    outline: none;
    cursor: pointer;
}

.status-select:focus {
    border-color: var(--red);
}

/* =========================
   USERS TABLE
========================= */

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.users-table {
    width: 100%;
    min-width: 760px;
    border-collapse: collapse;
}

.users-table thead {
    background: #E8EFF6;
}

.users-table th {
    padding: 16px;
    text-align: left;
    font-size: 12px;
    font-weight: 700;
    color: var(--brown);
}

.users-table td {
    padding: 16px;
    font-size: 13px;
    color: var(--navy);
    border-bottom: 1px solid #E8EFF6;
    vertical-align: middle;
}

.users-table tbody tr:hover {
    background: #FFFAF2;
}

.users-table tbody tr:last-child td {
    border-bottom: none;
}

/* USER NAME */

.user-name {
    display: flex;
    align-items: center;
    gap: 12px;
}

.user-avatar {
    width: 38px;
    height: 38px;
    min-width: 38px;
    border-radius: 50%;
    background: #E8EFF6;
    color: var(--brown);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    font-weight: 700;
}

.user-name-text {
    font-weight: 700;
}

.user-email {
    color: #243B53;
}

/* STATUS BADGES */

.status-badge {
    display: inline-block;
    padding: 7px 14px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    min-width: 85px;
    text-align: center;
}

.status-badge.active {
    background: #DCEEDB;
    color: #276331;
}

.status-badge.inactive {
    background: #FFE9D6;
    color: #E67400;
}

.status-badge.other {
    background: #E8EFF6;
    color: var(--brown);
}

.status-badge.pending {
    background: #FEF3C7;
    color: #92400E;
}

/* VIEW USER BUTTON */

.view-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 9px 15px;
    border-radius: 8px;
    background: var(--red);
    color: white;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
    transition: background-color 150ms ease, color 150ms ease;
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
    cursor: pointer;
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

.view-btn:hover {
    background: #E67400;
}

/* EMPTY STATE */

.empty-state {
    text-align: center;
    padding: 45px 20px !important;
    color: var(--muted) !important;
}

.empty-state i {
    display: block;
    font-size: 30px;
    margin-bottom: 12px;
}

.alert-error {
    background: #FFE9D6;
    color: #E67400;
    border-radius: 9px;
    padding: 14px 18px;
    margin-bottom: 20px;
    font-size: 13px;
}

/* =========================
   RESPONSIVE
========================= */

@media (max-width: 1100px) {
    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }

    .stat-card {
        padding: 17px;
    }
}

@media (max-width: 850px) {
    .sidebar {
        z-index: 300;
        transform: translateX(-100%);
        transition: transform 240ms cubic-bezier(0.32, 0.72, 0, 1);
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
        padding: 24px 16px;
    }

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .search-input,
    .status-select {
        font-size: 16px;
        min-height: 44px;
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

    .page-heading h1 {
        font-size: 26px;
    }

    .users-section {
        padding: 17px;
    }

    .tools-row {
        flex-direction: column;
        align-items: stretch;
    }

    .search-wrap {
        max-width: none;
    }

    .status-select {
        width: 100%;
    }
}

@media (max-width: 700px) {
    .table-wrapper { overflow-x: auto; }

    .users-table {
        min-width: 0;
    }

    .users-table thead { display: none; }

    .users-table,
    .users-table tbody,
    .users-table tr,
    .users-table td {
        display: block;
        width: 100%;
    }

    .users-table tbody tr {
        border: 1px solid var(--border);
        border-radius: 12px;
        margin-bottom: 12px;
        padding: 6px 0;
        background: #fff;
    }

    .users-table tbody tr:last-child { margin-bottom: 0; }

    .users-table tbody tr:hover { background: #fff; }

    .users-table td {
        display: grid;
        grid-template-columns: 92px minmax(0, 1fr);
        align-items: center;
        gap: 12px;
        padding: 9px 16px;
        border-bottom: none;
        text-align: right;
        word-break: break-word;
    }

    .users-table td::before {
        content: attr(data-label);
        text-align: left;
        font-size: 10px;
        font-weight: 700;
        letter-spacing: .5px;
        text-transform: uppercase;
        color: var(--muted);
    }

    .users-table td > * { min-width: 0; }

    .users-table td .user-name {
        justify-content: flex-end;
        text-align: right;
    }

    .users-table td .status-badge {
        justify-self: end;
    }

    .users-table td .view-btn {
        justify-self: end;
    }

    .users-table td.empty-state {
        display: block;
        text-align: center;
        padding: 36px 16px !important;
    }

    .users-table td.empty-state::before { content: none; }
}

.stat-info h2 { font-family: 'DM Sans', sans-serif; font-variant-numeric: tabular-nums; }
.users-table td { font-variant-numeric: tabular-nums; }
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

<!-- =========================
     MAIN CONTENT
========================= -->

<div class="sidebar-overlay" id="sidebarOverlay" onclick="document.querySelector('.sidebar').classList.remove('open');this.classList.remove('show');"></div>
<div class="main">

    <!-- TOP NAVIGATION -->

    <header class="topbar">

        <div style="display:flex;align-items:center;gap:12px;min-width:0;">
            <button type="button" class="menu-toggle" aria-label="Toggle navigation menu" onclick="document.querySelector('.sidebar').classList.toggle('open');document.getElementById('sidebarOverlay').classList.toggle('show');">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="topbar-title">
                User Management
            </div>
        </div>

        <div class="topbar-right">
            <?php include 'admin_topbar.php'; ?>
        </div>

    </header>

    <main class="content">

        <!-- PAGE HEADING -->

        <section class="page-heading">

            <div class="page-label">
                USER MANAGEMENT
            </div>

            <h1>Manage Users</h1>

            <p>
                View and manage registered users on your platform.
            </p>

        </section>

        <?php if (!empty($error_message)): ?>

            <div class="alert-error">
                <?php echo e($error_message); ?>
            </div>

        <?php endif; ?>

        <!-- =========================
             STATISTICS
        ========================= -->

        <section class="stats-grid">

            <!-- TOTAL USERS -->

            <div class="stat-card">

                <div class="stat-icon red">
                    <i class="fa-solid fa-users"></i>
                </div>

                <div class="stat-info">
                    <h3>Total Users</h3>

                    <h2>
                        <?php echo number_format($total_users); ?>
                    </h2>
                </div>

            </div>

            <!-- ACTIVE USERS -->

            <div class="stat-card">

                <div class="stat-icon navy">
                    <i class="fa-solid fa-user-check"></i>
                </div>

                <div class="stat-info">
                    <h3>Active Users</h3>

                    <h2>
                        <?php echo number_format($active_users); ?>
                    </h2>
                </div>

            </div>

            <!-- PENDING USERS (email not verified) -->

            <div class="stat-card">

                <div class="stat-icon yellow">
                    <i class="fa-solid fa-user-clock"></i>
                </div>

                <div class="stat-info">
                    <h3>Pending Verification</h3>

                    <h2>
                        <?php echo number_format($pending_users); ?>
                    </h2>
                </div>

            </div>

            <!-- INACTIVE USERS -->

            <div class="stat-card">

                <div class="stat-icon gray">
                    <i class="fa-solid fa-user-xmark"></i>
                </div>

                <div class="stat-info">
                    <h3>Inactive Users</h3>

                    <h2>
                        <?php echo number_format($inactive_users); ?>
                    </h2>
                </div>

            </div>

        </section>

        <!-- =========================
             USER LIST
        ========================= -->

        <section class="users-section">

            <!-- SECTION HEADER -->

            <div class="users-header">

                <div class="users-title">

                    <div class="users-title-icon">
                        <i class="fa-solid fa-list"></i>
                    </div>

                    <h2>Registered Users</h2>

                </div>

                <div class="users-count" id="userCount">
                    <?php echo count($users); ?> User(s)
                </div>

            </div>

            <!-- SEARCH AND FILTER -->

            <div class="tools-row">

                <div class="search-wrap">

                    <i class="fa-solid fa-magnifying-glass"></i>

                    <input
                        type="search"
                        class="search-input"
                        id="userSearch"
                        placeholder="Search by name or email"
                        aria-label="Search users"
                    >

                </div>

                <select
                    class="status-select"
                    id="statusFilter"
                    aria-label="Filter users by status"
                >

                    <option value="all">
                        All Status
                    </option>

                    <option value="active">
                        Active
                    </option>

                    <option value="pending">
                        Pending Verification
                    </option>

                    <option value="inactive">
                        Inactive
                    </option>

                </select>

            </div>

            <!-- TABLE -->

            <div class="table-wrapper">

                <table class="users-table">

                    <thead>

                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th>Actions</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php foreach ($users as $user_item): ?>

                        <?php
                            $user_id = (int)$user_item['id'];

                            $name = $user_item['fullname'] ?? '';
                            $email = $user_item['email'] ?? '';

                            $status = strtoupper(
                                trim($user_item['status'] ?? 'ACTIVE')
                            );

                            $is_verified =
                                !isset($user_item['email_verified']) ||
                                (int)$user_item['email_verified'] === 1;

                            if ($status === 'INACTIVE') {
                                $display_status = 'INACTIVE';
                                $status_class = 'inactive';
                            } elseif (!$is_verified) {
                                $display_status = 'PENDING';
                                $status_class = 'pending';
                            } else {
                                $display_status = 'ACTIVE';
                                $status_class = 'active';
                            }

                            $last_login = !empty($user_item['last_login'])
                                ? strtotime($user_item['last_login'])
                                : false;

                            $initial = strtoupper(
                                substr(trim($name), 0, 1)
                            );

                            if ($initial === '') {
                                $initial = '?';
                            }
                        ?>

                        <tr
                            class="user-row"
                            data-status="<?php echo e(strtolower($display_status)); ?>"
                            data-search="<?php echo e(strtolower($name . ' ' . $email)); ?>"
                        >

                            <!-- NAME -->

                            <td data-label="Name">

                                <div class="user-name">

                                    <div class="user-avatar">
                                        <?php echo e($initial); ?>
                                    </div>

                                    <span class="user-name-text">
                                        <?php echo e($name); ?>
                                    </span>

                                </div>

                            </td>

                            <!-- EMAIL -->

                            <td class="user-email" data-label="Email">
                                <?php echo e($email); ?>
                            </td>

                            <!-- STATUS -->

                            <td data-label="Status">

                                <span class="status-badge <?php echo $status_class; ?>"<?php echo $display_status === 'PENDING' ? ' title="Email address not verified yet"' : ''; ?>>
                                    <?php echo e($display_status); ?>
                                </span>

                            </td>

                            <!-- LAST LOGIN -->

                            <td data-label="Last Login">

                                <?php if ($last_login): ?>

                                    <div>

                                        <?php
                                            echo date(
                                                'M d, Y',
                                                $last_login
                                            );
                                        ?>

                                        <div style="font-size:11px;color:#627D98;margin-top:4px;">

                                            <?php
                                                echo date(
                                                    'h:i A',
                                                    $last_login
                                                );
                                            ?>

                                        </div>

                                    </div>

                                <?php else: ?>

                                    <span style="color:#627D98;">
                                        Never
                                    </span>

                                <?php endif; ?>

                            </td>

                            <!-- ACTIONS -->

                            <td data-label="Actions">

                                <a
                                    href="viewuser.php?id=<?php echo $user_id; ?>"
                                    class="view-btn"
                                >
                                    <i class="fa-regular fa-eye"></i>
                                    View User
                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (empty($users)): ?>

                        <tr>

                            <td colspan="5" class="empty-state">

                                <i class="fa-solid fa-users"></i>

                                No registered users found.

                            </td>

                        </tr>

                    <?php endif; ?>

                    <tr id="noFilterResults" style="display:none;">

                        <td colspan="5" class="empty-state">
                            No users match your search or filter.
                        </td>

                    </tr>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

<!-- =========================
     SEARCH AND FILTER SCRIPT
========================= -->

<script>

const searchInput = document.getElementById('userSearch');
const statusFilter = document.getElementById('statusFilter');
const userRows = document.querySelectorAll('.user-row');
const userCount = document.getElementById('userCount');
const noFilterResults = document.getElementById('noFilterResults');

function applyFilters() {

    const searchTerm = searchInput.value.trim().toLowerCase();
    const selectedStatus = statusFilter.value;

    let visibleCount = 0;

    userRows.forEach(function(row) {

        const userText = row.dataset.search;
        const userStatus = row.dataset.status;

        const matchesSearch =
            searchTerm === '' ||
            userText.includes(searchTerm);

        const matchesStatus =
            selectedStatus === 'all' ||
            userStatus === selectedStatus;

        if (matchesSearch && matchesStatus) {

            row.style.display = '';
            visibleCount++;

        } else {

            row.style.display = 'none';

        }

    });

    userCount.textContent = visibleCount + ' User(s)';

    noFilterResults.style.display =
        visibleCount === 0 && userRows.length > 0
            ? ''
            : 'none';
}

searchInput.addEventListener('input', applyFilters);
statusFilter.addEventListener('change', applyFilters);

</script>

</body>
</html>

<?php
$conn->close();
ob_end_flush();
?>
