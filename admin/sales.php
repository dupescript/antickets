<?php
ob_start();
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();

date_default_timezone_set('Asia/Manila');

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

function run_query($conn, $sql, $types = '', $params = []) {
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception("Unable to prepare query.");
    }

    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();

    return $result;
}

function valid_date($date) {
    if (!is_string($date) ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    $parsed = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsed &&
        $parsed->format('Y-m-d') === $date;
}

/* =========================
   DATE RANGE FILTER
========================= */

$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';

if (!valid_date($start_date)) {
    $start_date = '';
}

if (!valid_date($end_date)) {
    $end_date = '';
}

if (
    $start_date !== '' &&
    $end_date !== '' &&
    $start_date > $end_date
) {
    [$start_date, $end_date] = [$end_date, $start_date];
}

$range_sql = '';
$range_types = '';
$range_params = [];

if ($start_date !== '') {
    $range_sql .= " AND DATE(o.created_at) >= ?";
    $range_types .= 's';
    $range_params[] = $start_date;
}

if ($end_date !== '') {
    $range_sql .= " AND DATE(o.created_at) <= ?";
    $range_types .= 's';
    $range_params[] = $end_date;
}

/* =========================
   SALES STATISTICS
========================= */

$total_sales = 0;
$tickets_sold = 0;
$total_events = 0;
$total_users = 0;

$event_rows = [];
$top_events = [];

$error_message = '';

try {

    $row = run_query(
        $conn,
        "
        SELECT
            COALESCE(SUM(o.total_price), 0) AS rev,
            COALESCE(SUM(o.quantity), 0) AS qty
        FROM orders o
        WHERE 1=1 $range_sql
        ",
        $range_types,
        $range_params
    )->fetch_assoc();

    $total_sales = (float)$row['rev'];
    $tickets_sold = (int)$row['qty'];

    $total_events = (int)$conn->query("
        SELECT COUNT(*) AS cnt
        FROM events
    ")->fetch_assoc()['cnt'];

    $total_users = (int)$conn->query("
        SELECT COUNT(*) AS cnt
        FROM login
        WHERE LOWER(usertype) != 'admin'
    ")->fetch_assoc()['cnt'];

    /* =========================
       EVENT PERFORMANCE
    ========================= */

    $result = run_query(
        $conn,
        "
        SELECT
            e.title,
            COALESCE(SUM(o.quantity), 0) AS tickets_sold,
            COALESCE(SUM(o.total_price), 0) AS total_sales
        FROM events e
        LEFT JOIN orders o
            ON o.event_id = e.id
            $range_sql
        GROUP BY e.id, e.title
        ORDER BY
            total_sales DESC,
            tickets_sold DESC,
            e.title ASC
        ",
        $range_types,
        $range_params
    );

    while ($row = $result->fetch_assoc()) {
        $event_rows[] = $row;
    }

    $selling_events = array_filter(
        $event_rows,
        function ($row) {
            return (float)$row['total_sales'] > 0;
        }
    );

    $top_events = array_slice(
        array_values($selling_events),
        0,
        3
    );

} catch (Throwable $exception) {
    $error_message = "Unable to load sales report.";
}

/* =========================
   SALES CHART
========================= */

$chart_end = $end_date !== ''
    ? $end_date
    : date('Y-m-d');

$chart_start = $start_date !== ''
    ? $start_date
    : date(
        'Y-m-d',
        strtotime($chart_end . ' -28 days')
    );

$chart_labels = [];
$chart_values = [0, 0, 0, 0, 0];

$start_timestamp = strtotime($chart_start);
$end_timestamp = strtotime($chart_end . ' 23:59:59');

$total_seconds = max(
    1,
    $end_timestamp - $start_timestamp
);

$slice = max(1, $total_seconds / 5);

for ($i = 0; $i < 5; $i++) {
    $chart_labels[] = date(
        'M j',
        (int)($start_timestamp + $i * $slice)
    );
}

try {

    $result = run_query(
        $conn,
        "
        SELECT
            o.created_at,
            o.total_price
        FROM orders o
        WHERE DATE(o.created_at) >= ?
          AND DATE(o.created_at) <= ?
        ",
        'ss',
        [$chart_start, $chart_end]
    );

    while ($row = $result->fetch_assoc()) {

        $timestamp = strtotime($row['created_at']);

        if ($timestamp === false) {
            continue;
        }

        $index = (int)floor(
            ($timestamp - $start_timestamp) / $slice
        );

        $index = max(0, min(4, $index));

        $chart_values[$index] += (float)$row['total_price'];
    }

} catch (Throwable $exception) {
    $error_message = "Some sales chart data could not be loaded.";
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Sales Reports | ANTICKETS</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Lora:wght@500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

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
   MAIN LAYOUT
========================= */

.main {
    margin-left: 250px;
    min-height: 100vh;
}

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

.notification {
    background: none;
    border: none;
    color: var(--brown);
    font-size: 20px;
    position: relative;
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
   CONTENT
========================= */

.content {
    padding: 35px;
    max-width: 1600px;
    margin: auto;
}

/* PAGE HEADING */

.page-heading {
    margin-bottom: 27px;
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
    color: var(--navy);
    margin-bottom: 9px;
}

.page-heading p {
    font-size: 14px;
    color: var(--muted);
}

/* =========================
   DATE FILTER
========================= */

.filter-section {
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    padding: 20px 24px;
    margin-bottom: 25px;
}

.filter-form {
    display: flex;
    align-items: end;
    flex-wrap: wrap;
    gap: 15px;
}

.filter-field {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.filter-field label {
    font-size: 12px;
    font-weight: 700;
    color: var(--brown);
}

.filter-input {
    min-height: 44px;
    width: 190px;
    padding: 0 13px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: #F4F7FA;
    color: var(--navy);
    font-size: 14px;
    outline: none;
    transition: border-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.filter-input:focus {
    border-color: var(--red);
}

.generate-btn {
    min-height: 44px;
    padding: 0 22px;
    border: none;
    border-radius: 8px;
    background: var(--red);
    color: white;
    font-size: 14px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 9px;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.generate-btn:hover {
    background: #E67400;
}

.generate-btn:active {
    transform: scale(0.97);
}

.reset-btn {
    min-height: 44px;
    padding: 0 18px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: #F4F7FA;
    color: var(--brown);
    font-size: 14px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.reset-btn:active {
    transform: scale(0.97);
}

.reset-btn:hover {
    background: #E8EFF6;
}

/* =========================
   STATISTICS
========================= */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 20px;
    margin-bottom: 25px;
}
    gap: 18px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
    min-height: 120px;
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

.stat-icon.blue {
    background: rgba(56, 136, 169, 0.14);
    color: var(--blue);
}

.stat-info {
    min-width: 0;
}

.stat-info h3 {
    font-size: 12px;
    font-weight: 600;
    color: #243B53;
    margin-bottom: 8px;
}

.stat-info h2 {
    font-family: 'DM Sans', sans-serif;
    font-size: clamp(19px, 2vw, 27px);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}

/* =========================
   REPORT SECTION
========================= */

.report-section {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 25px;
    box-shadow: 0 3px 10px rgba(58,31,22,0.04);
}

.report-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 25px;
    flex-wrap: wrap;
}

.report-title {
    display: flex;
    align-items: center;
    gap: 12px;
}

.report-title-icon {
    width: 40px;
    height: 40px;
    border-radius: 9px;
    background: var(--red);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
}

.report-title h2 {
    font-family: 'Lora', serif;
    font-size: 21px;
    color: var(--navy);
}

/* TABS */

.tabs {
    display: flex;
    align-items: center;
    gap: 8px;
    background: #F4F7FA;
    padding: 5px;
    border-radius: 9px;
}

.tab-btn {
    border: none;
    border-radius: 7px;
    min-height: 44px;
    padding: 10px 16px;
    background: transparent;
    color: var(--brown);
    font-size: 13px;
    font-weight: 700;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.tab-btn:active {
    transform: scale(0.97);
}

.tab-btn.active {
    background: var(--brown);
    color: white;
}

.tab-btn:hover:not(.active) {
    background: #D9E2EC;
}

.tab-content {
    display: none;
}

.tab-content.active {
    display: block;
}

/* =========================
   CHART
========================= */

.chart-container {
    background: #F4F7FA;
    border: 1px solid #E8EFF6;
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 27px;
}

.chart-heading {
    margin-bottom: 18px;
}

.chart-heading h3 {
    font-size: 16px;
    font-weight: 700;
    color: var(--navy);
    margin-bottom: 5px;
}

.chart-heading p {
    font-size: 12px;
    color: var(--muted);
}

.chart-wrapper {
    position: relative;
    width: 100%;
    height: 285px;
}

/* =========================
   TABLES
========================= */

.table-heading {
    font-family: 'Lora', serif;
    font-size: 18px;
    margin-bottom: 17px;
    color: var(--navy);
}

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

.sales-table {
    width: 100%;
    min-width: 560px;
    border-collapse: collapse;
}

.sales-table thead {
    background: #E8EFF6;
}

.sales-table th {
    padding: 15px 17px;
    text-align: left;
    font-size: 12px;
    font-weight: 700;
    color: var(--brown);
}

.sales-table td {
    padding: 16px 17px;
    border-bottom: 1px solid #E8EFF6;
    font-size: 13px;
    color: var(--navy);
    font-variant-numeric: tabular-nums;
}

.sales-table tbody tr:hover {
    background: #FFFAF2;
}

.sales-table tbody tr:last-child td {
    border-bottom: none;
}

.event-name {
    font-weight: 700;
}

.sales-amount {
    font-weight: 700;
    color: var(--red);
}

.empty-state {
    text-align: center !important;
    padding: 35px 20px !important;
    color: var(--muted) !important;
}

.alert {
    padding: 14px 18px;
    background: #FFE9D6;
    color: #E67400;
    border-radius: 9px;
    margin-bottom: 20px;
    font-size: 13px;
}

/* =========================
   RESPONSIVE
========================= */

@media (max-width: 1200px) {
    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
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

@media (max-width: 600px) {
    .topbar {
        padding: 0 18px;
    }

    .topbar-right {
        gap: 15px;
    }

    .page-heading h1 {
        font-size: 27px;
    }

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .filter-field,
    .filter-input {
        width: 100%;
    }

    .filter-input {
        font-size: 16px;
    }

    .generate-btn,
    .reset-btn {
        justify-content: center;
    }

    .report-section {
        padding: 17px;
    }

    .tabs {
        width: 100%;
    }

    .tab-btn {
        flex: 1;
        padding: 10px 8px;
    }

    .chart-container {
        padding: 14px;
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

        <a href="sales.php" class="active">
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
                Sales Reports
            </div>
        </div>

        <div class="topbar-right">
            <?php include 'admin_topbar.php'; ?>
        </div>

    </header>

    <!-- MAIN CONTENT -->

    <main class="content">

        <!-- PAGE HEADING -->

        <section class="page-heading">

            <div class="page-label">
                SALES ANALYTICS
            </div>

            <h1>Sales Reports</h1>

            <p>
                Monitor ticket sales, revenue, and event performance.
            </p>

        </section>

        <?php if ($error_message !== ''): ?>

            <div class="alert">
                <?php echo e($error_message); ?>
            </div>

        <?php endif; ?>

        <!-- =========================
             DATE FILTER
        ========================= -->

        <section class="filter-section">

            <form
                method="GET"
                action="sales.php"
                class="filter-form"
            >

                <div class="filter-field">

                    <label for="start_date">
                        Start Date
                    </label>

                    <input
                        type="date"
                        id="start_date"
                        name="start_date"
                        class="filter-input"
                        value="<?php echo e($start_date); ?>"
                    >

                </div>

                <div class="filter-field">

                    <label for="end_date">
                        End Date
                    </label>

                    <input
                        type="date"
                        id="end_date"
                        name="end_date"
                        class="filter-input"
                        value="<?php echo e($end_date); ?>"
                    >

                </div>

                <button type="submit" class="generate-btn">

                    <i class="fa-solid fa-filter"></i>

                    Generate Report

                </button>

                <a href="sales.php" class="reset-btn">
                    Reset
                </a>

            </form>

        </section>

        <!-- =========================
             STATISTICS
        ========================= -->

        <section class="stats-grid">

            <!-- TOTAL SALES -->

            <div class="stat-card">

                <div class="stat-icon red">
                    <i class="fa-solid fa-peso-sign"></i>
                </div>

                <div class="stat-info">

                    <h3>Total Sales</h3>

                    <h2>
                        ₱<?php echo number_format($total_sales, 2); ?>
                    </h2>

                </div>

            </div>

            <!-- TICKETS SOLD -->

            <div class="stat-card">

                <div class="stat-icon navy">
                    <i class="fa-solid fa-ticket"></i>
                </div>

                <div class="stat-info">

                    <h3>Tickets Sold</h3>

                    <h2>
                        <?php echo number_format($tickets_sold); ?>
                    </h2>

                </div>

            </div>

            <!-- TOTAL EVENTS -->

            <div class="stat-card">

                <div class="stat-icon yellow">
                    <i class="fa-regular fa-calendar-days"></i>
                </div>

                <div class="stat-info">

                    <h3>Total Events</h3>

                    <h2>
                        <?php echo number_format($total_events); ?>
                    </h2>

                </div>

            </div>

            <!-- TOTAL USERS -->

            <div class="stat-card">

                <div class="stat-icon blue">
                    <i class="fa-solid fa-users"></i>
                </div>

                <div class="stat-info">

                    <h3>Total Users</h3>

                    <h2>
                        <?php echo number_format($total_users); ?>
                    </h2>

                </div>

            </div>

        </section>

        <!-- =========================
             REPORTS
        ========================= -->

        <section class="report-section">

            <div class="report-header">

                <div class="report-title">

                    <div class="report-title-icon">
                        <i class="fa-solid fa-chart-line"></i>
                    </div>

                    <h2>Sales Analytics</h2>

                </div>

                <div class="tabs" role="tablist" aria-label="Sales report views">

                    <button
                        type="button"
                        class="tab-btn active"
                        id="overviewTab"
                        role="tab"
                        aria-selected="true"
                        aria-controls="sales-overview"
                        onclick="switchTab('sales-overview', this)"
                    >
                        Sales Overview
                    </button>

                    <button
                        type="button"
                        class="tab-btn"
                        id="performanceTab"
                        role="tab"
                        aria-selected="false"
                        aria-controls="event-performance"
                        onclick="switchTab('event-performance', this)"
                    >
                        Event Performance
                    </button>

                </div>

            </div>

            <!-- SALES OVERVIEW TAB -->

            <div
                id="sales-overview"
                class="tab-content active"
                role="tabpanel"
                aria-labelledby="overviewTab"
            >

                <div class="chart-container">

                    <div class="chart-heading">

                        <h3>Sales Performance</h3>

                        <p>
                            Revenue trend for the selected reporting period.
                        </p>

                    </div>

                    <div class="chart-wrapper">
                        <canvas
                            id="salesChart"
                            aria-label="Sales performance chart"
                            role="img"
                        ></canvas>
                    </div>

                </div>

                <!-- TOP SELLING EVENTS -->

                <h3 class="table-heading">
                    Top Selling Events
                </h3>

                <div class="table-wrapper">

                    <table class="sales-table">

                        <thead>

                            <tr>
                                <th>Event Name</th>
                                <th>Tickets Sold</th>
                                <th>Total Sales</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php if (!empty($top_events)): ?>

                            <?php foreach ($top_events as $event): ?>

                                <tr>

                                    <td class="event-name">
                                        <?php echo e($event['title']); ?>
                                    </td>

                                    <td>
                                        <?php
                                            echo number_format(
                                                (int)$event['tickets_sold']
                                            );
                                        ?>
                                    </td>

                                    <td>
                                        <span class="sales-amount">
                                            ₱<?php
                                                echo number_format(
                                                    (float)$event['total_sales'],
                                                    2
                                                );
                                            ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="3" class="empty-state">
                                    No event sales recorded yet.
                                </td>

                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

            <!-- EVENT PERFORMANCE TAB -->

            <div
                id="event-performance"
                class="tab-content"
                role="tabpanel"
                aria-labelledby="performanceTab"
                hidden
            >

                <h3 class="table-heading">
                    Event Performance
                </h3>

                <div class="table-wrapper">

                    <table class="sales-table">

                        <thead>

                            <tr>
                                <th>Event Name</th>
                                <th>Tickets Sold</th>
                                <th>Total Revenue</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php if (!empty($event_rows)): ?>

                            <?php foreach ($event_rows as $event): ?>

                                <tr>

                                    <td class="event-name">
                                        <?php echo e($event['title']); ?>
                                    </td>

                                    <td>
                                        <?php
                                            echo number_format(
                                                (int)$event['tickets_sold']
                                            );
                                        ?>
                                    </td>

                                    <td>
                                        <span class="sales-amount">
                                            ₱<?php
                                                echo number_format(
                                                    (float)$event['total_sales'],
                                                    2
                                                );
                                            ?>
                                        </span>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="3" class="empty-state">
                                    No events found.
                                </td>

                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </section>

    </main>

</div>

<!-- =========================
     JAVASCRIPT
========================= -->

<script>

/* =========================
   TAB SWITCHING
========================= */

function switchTab(tabId, button) {

    document.querySelectorAll('.tab-content').forEach(
        function(content) {
            content.classList.remove('active');
            content.hidden = true;
        }
    );

    document.querySelectorAll('.tab-btn').forEach(
        function(tab) {
            tab.classList.remove('active');
            tab.setAttribute('aria-selected', 'false');
        }
    );

    const selectedContent = document.getElementById(tabId);

    selectedContent.hidden = false;
    selectedContent.classList.add('active');

    button.classList.add('active');
    button.setAttribute('aria-selected', 'true');
}

/* =========================
   SALES CHART
========================= */

const salesData = <?php echo json_encode($chart_values); ?>;

const salesLabels = <?php echo json_encode($chart_labels); ?>;

if (window.Chart) {

    const chartElement = document.getElementById('salesChart');

    new Chart(chartElement, {

        type: 'line',

        data: {

            labels: salesLabels,

            datasets: [{

                label: 'Sales Revenue',

                data: salesData,

                borderColor: '#FF8A00',

                backgroundColor: 'rgba(179,30,43,0.08)',

                borderWidth: 3,

                tension: 0.35,

                pointBackgroundColor: '#FF8A00',

                pointBorderColor: '#FFFFFF',

                pointBorderWidth: 2,

                pointRadius: 5,

                pointHoverRadius: 7,

                fill: true

            }]

        },

        options: {

            responsive: true,

            maintainAspectRatio: false,

            plugins: {

                legend: {
                    display: false
                },

                tooltip: {

                    backgroundColor: '#102A43',

                    padding: 12,

                    callbacks: {

                        label: function(context) {

                            return '₱' +
                                context.parsed.y.toLocaleString(
                                    'en-PH',
                                    {
                                        minimumFractionDigits: 2,
                                        maximumFractionDigits: 2
                                    }
                                );

                        }

                    }

                }

            },

            scales: {

                y: {

                    beginAtZero: true,

                    ticks: {

                        color: '#627D98',

                        callback: function(value) {
                            return '₱' + Number(value).toLocaleString();
                        }

                    },

                    grid: {
                        color: '#E8EFF6'
                    },

                    border: {
                        display: false
                    }

                },

                x: {

                    ticks: {
                        color: '#627D98'
                    },

                    grid: {
                        display: false
                    },

                    border: {
                        display: false
                    }

                }

            }

        }

    });

}

</script>

<script>
function toggleSidebar() {
    var sb = document.getElementById('sidebar');
    var ov = document.getElementById('sidebarOverlay');
    var btn = document.getElementById('sidebarToggle');
    if (!sb || !ov) return;
    var isOpen = sb.classList.toggle('open');
    ov.classList.toggle('active', isOpen);
    if (btn) btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
}
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        var sb = document.getElementById('sidebar');
        if (sb && sb.classList.contains('open')) toggleSidebar();
    }
});
</script>

</body>
</html>

<?php
$conn->close();
ob_end_flush();
?>
