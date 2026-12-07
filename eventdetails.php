<?php 
ob_start(); 
require_once __DIR__ . '/includes/session.php';
antickets_session_start();

date_default_timezone_set("Asia/Manila");

/* =========================================
   DATABASE CONNECTION
========================================= */

require_once __DIR__ . '/includes/config.php';
$conn = antickets_db_connect();

/* =========================================
   HELPERS & SESSION
========================================= */

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// Get selected event ID from URL
$event_id = $_GET['id'] ?? 0;
if (!$event_id) {
    $first = $conn->query("SELECT id FROM events ORDER BY id LIMIT 1")->fetch_assoc();
    $event_id = $first['id'] ?? 0;
}

$stmt = $conn->prepare("SELECT * FROM events WHERE id = ?");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();

if (!$event) {
    die("Event not found.");
}

// Format date nicely if available
$raw_date = $event['event_date'] ?? $event['date'] ?? '';
if (!empty($raw_date) && strtotime($raw_date)) {
    $formatted_date = date("F j, Y", strtotime($raw_date));
    $day_name = date("l", strtotime($raw_date));
} else {
    $formatted_date = 'Date to be announced';
    $day_name = '';
}

$time_label = !empty($event['event_time']) 
    ? date('g:i A', strtotime($event['event_time'])) . ' GMT+8' 
    : 'Time TBA';

$category = strtoupper($event['category'] ?? 'MUSICAL');
$title = !empty($event["title"]) ? $event["title"] : (!empty($event["event_name"]) ? $event["event_name"] : "Untitled Event");
$artist = $event["artist"] ?? $event["artist_team"] ?? "";

/* =========================================
   DYNAMIC TICKET PRICES (FROM DATABASE)
========================================= */

$legend_items = [];

// Fetch ticket types set by admin for this event
$tt_stmt = $conn->prepare("SELECT ticket_name, price FROM ticket_types WHERE event_id = ? AND UPPER(IFNULL(status, 'AVAILABLE')) = 'AVAILABLE' AND available_quantity > 0 ORDER BY price DESC");
$tt_stmt->bind_param("i", $event['id']);
$tt_stmt->execute();
$db_ticket_types = $tt_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$tt_stmt->close();

if (!empty($db_ticket_types)) { 
    $legend_items = $db_ticket_types; 
} else {
    // Fallback if admin hasn't added custom ticket types yet
    $base_price = (float)($event['price'] ?? 0);
    
    if ($category === 'SPORTS') {
        $multiplier_map = [
            'SVIP ( Court Side )' => 4500,
            'Lower Box'          => 3500,
            'Upper Box'          => 2500,
            'General Admission'  => 1500
        ];
        foreach ($multiplier_map as $n => $p) {
            $price = ($base_price > 0) ? round(($base_price * ($p / 1500)) / 10) * 10 : $p;
            $legend_items[] = ['ticket_name' => $n, 'price' => $price];
        }
    } else {
        $default_tiers = [
            'SVIP'               => 21000,
            'VIP Floor Standing' => 18000,
            'Floor Standing'     => 15000,
            'Upper Box'          => 12000,
            'Lower Box'          => 10000,
            'General Admission'  => 8000,
        ];
        foreach ($default_tiers as $n => $p) {
            $price = ($base_price > 0) ? round(($base_price * ($p / 8000)) / 10) * 10 : $p;
            $legend_items[] = ['ticket_name' => $n, 'price' => $price];
        }
    }
}

// Check logged-in status
$is_logged_in = isset($_SESSION['username']) || isset($_SESSION['user_id']) || isset($_SESSION['user']);
$user_id = $_SESSION['id'] ?? $_SESSION['user_id'] ?? null;

// Dynamic pages based on session
$home_page  = $is_logged_in ? 'homelogin.php' : 'homenotloggedin.php';
$events_page = 'event.php';

$avail_ticket_url = $is_logged_in 
    ? 'seatselection.php?id=' . (int)$event['id'] 
    : 'login.php?redirect=' . urlencode('seatselection.php?id=' . (int)$event['id']);

// Fetch past events for post-event surveys if logged in
$past_surveys = [];
if ($is_logged_in && $user_id) {
    $check_table = $conn->query("SHOW TABLES LIKE 'reservations'");
    if ($check_table && $check_table->num_rows > 0) {
        $survey_query = "SELECT e.id, e.title, e.event_date FROM events e 
                         INNER JOIN reservations r ON e.id = r.event_id 
                         WHERE r.user_id = ? AND e.event_date < CURDATE() 
                         ORDER BY e.event_date DESC LIMIT 5";
        $stmt = $conn->prepare($survey_query);
        if ($stmt) {
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($s_row = $res->fetch_assoc()) {
                $past_surveys[] = $s_row;
            }
            $stmt->close();
        }
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?php echo e($title); ?> | ANTICKETS</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Lora:wght@400;500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>

/* =========================================
   BRAND COLORS
========================================= */

:root {
    --red: #FF8A00;
    --red-dark: #E67400;
    --yellow: #FF8A00;
    --cream: #F4F7FA;
    --navy: #102A43;
    --blue: #1976D2;
    --tan: #D9E2EC;
    --brown: #102A43;

    --white: #FFFFFF;
    --background: #F4F7FA;
    --border: #D9E2EC;
    --muted: #627D98;

    --shadow: 0 8px 28px rgba(17, 30, 58, .055);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
    scroll-padding-top: 100px;
}

body {
    font-family: "DM Sans", sans-serif;
    background: var(--background);
    color: var(--navy);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}

a {
    text-decoration: none;
    color: inherit;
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
    outline-offset: 3px;
}

img {
    max-width: 100%;
}

/* =========================================
   NAVIGATION
========================================= */

.navbar {
    background: var(--navy);
    position: sticky;
    top: 0;
    width: 100%;
    z-index: 1000;
    box-shadow: 0 2px 12px rgba(17, 30, 58, 0.08);
}

.navbar-inner {
    max-width: 1400px;
    min-height: 86px;
    margin: auto;
    padding: 0 42px;

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 35px;
}

.logo {
    display: inline-flex;
    align-items: center;
    flex-shrink: 0;
}

.logo img {
    width: 160px;
    height: 58px;
    object-fit: contain;
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 34px;
    margin-left: auto;
}

.nav-link {
    position: relative;
    color: #E7EAF1;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 1px;
    padding: 12px 0;
    transition: color .2s;
}

.nav-link:hover,
.nav-link.active {
    color: white;
}

.nav-actions {
    display: flex;
    align-items: center;
    gap: 16px;
}

.nav-search {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 235px;
    min-height: 44px;
    height: 44px;
    padding: 0 15px;
    border-radius: 8px;
    background: rgba(255,255,255,.10);
    border: 1px solid rgba(255,255,255,.14);
    color: #CED5E1;
}

.nav-search:focus-within {
    border-color: var(--yellow);
}

.nav-search i {
    font-size: 13px;
}

.nav-search input {
    width: 100%;
    background: transparent;
    border: none;
    outline: none;
    color: white;
    font-size: 12px;
}

.nav-search input::placeholder {
    color: #BFC7D5;
}

/* Notification Dropdown Container */
.notification-container {
    position: relative;
    display: inline-block;
}

.nav-notification {
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 44px;
    min-height: 44px;
    color: #fff;
    background: none;
    border: none;
    cursor: pointer;
    padding: 8px;
    position: relative;
    font-size: 18px;
}

.nav-notification:hover {
    color: var(--yellow);
}

.notification-badge {
    position: absolute;
    top: 6px;
    right: 6px;
    width: 9px;
    height: 9px;
    background-color: var(--red);
    border-radius: 50%;
    border: 2px solid var(--navy);
}

.notification-dropdown {
    display: none;
    position: absolute;
    right: 0;
    top: 45px;
    background-color: #ffffff;
    min-width: 310px;
    box-shadow: 0px 8px 24px rgba(17, 30, 58, 0.15);
    border: 1px solid var(--border);
    border-radius: 12px;
    z-index: 1000;
    overflow: hidden;
}

.notification-dropdown.show {
    display: block;
}

.notification-header {
    background-color: var(--navy);
    color: #ffffff;
    padding: 14px 18px;
    font-weight: 700;
    font-size: 12px;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.notification-item {
    display: block;
    padding: 14px 18px;
    border-bottom: 1px solid var(--border);
    font-size: 13px;
    color: var(--navy);
    transition: background 0.2s;
}

.notification-item:hover {
    background-color: var(--cream);
}

.notification-item:last-child {
    border-bottom: none;
}

.notification-item .title {
    font-weight: 700;
    color: var(--red);
    margin-bottom: 4px;
}

.login-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 44px;
    padding: 10px 18px;
    border-radius: 8px;
    background: var(--yellow);
    color: var(--navy);
    font-size: 12px;
    font-weight: 800;
    white-space: nowrap;
    transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1), background-color 160ms ease;
}

.login-btn:hover {
    background: #FF8A00;
    transform: translateY(-1px);
}
.login-btn:active { transform: scale(0.97); }

.mobile-menu-btn {
    display: none;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border: 1px solid rgba(255,255,255,.25);
    border-radius: 8px;
    background: transparent;
    color: white;
    font-size: 18px;
}

/* =========================================
   BREADCRUMB HEADER
========================================= */

.breadcrumb-bar {
    background: var(--cream);
    border-bottom: 1px solid #D9E2EC;
    padding: 18px 0;
}

.breadcrumb-inner {
    max-width: 1280px;
    margin: auto;
    padding: 0 30px;
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 12px;
    font-weight: 700;
    color: #627D98;
}

.breadcrumb-inner a {
    color: var(--navy);
    transition: color 0.2s;
}

.breadcrumb-inner a:hover {
    color: var(--red);
}

.breadcrumb-inner i {
    font-size: 10px;
    color: var(--tan);
}

.breadcrumb-current {
    color: var(--red);
    font-weight: 800;
}

/* =========================================
   MAIN CONTENT CONTAINER
========================================= */

.main-container {
    width: 100%;
    max-width: 1280px;
    margin: 0 auto;
    padding: 45px 30px 90px;
    flex: 1;
}

.details-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 30px;
    align-items: stretch;
}

.info-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 32px;
    box-shadow: var(--shadow);
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    position: relative;
}

/* Banner Image */
.banner-image {
    width: 100%;
    height: 250px;
    border-radius: 12px;
    overflow: hidden;
    margin-bottom: 24px;
    background: #E8EFF6;
    position: relative;
}

.banner-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.image-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: 12px;
    width: 100%;
    height: 100%;
    background: linear-gradient(135deg, #E9E1D7, #F4F7FA);
    color: #627D98;
}

.image-placeholder i {
    font-size: 40px;
    opacity: .65;
}

.image-placeholder span {
    font-family: "Lora", serif;
    font-size: 20px;
    font-weight: 600;
}

/* Event Titles & Meta */
.event-category-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    background: var(--cream);
    color: var(--red);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    border-radius: 6px;
    margin-bottom: 14px;
}

.event-title {
    font-family: "Lora", serif;
    font-size: clamp(24px, 2.5vw, 32px);
    font-weight: 700;
    line-height: 1.25;
    color: var(--navy);
    margin-bottom: 8px;
}

.artist-subtitle {
    font-size: 14px;
    font-weight: 700;
    color: var(--red);
    margin-bottom: 22px;
}

.meta-box {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
    padding: 20px;
    background: var(--background);
    border-radius: 12px;
    border: 1px solid var(--border);
    margin-bottom: 26px;
}

.meta-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
}

.meta-item i {
    font-size: 16px;
    color: var(--red);
    margin-top: 2px;
}

.meta-item strong {
    display: block;
    font-size: 13px;
    color: var(--navy);
    line-height: 1.3;
}

.meta-item span {
    display: block;
    font-size: 11px;
    color: var(--muted);
    margin-top: 3px;
}

.about-section h3 {
    font-family: "Lora", serif;
    font-size: 18px;
    font-weight: 600;
    color: var(--navy);
    margin-bottom: 10px;
}

.about-text {
    font-size: 13px;
    line-height: 1.8;
    color: #627D98;
}

/* Right Card: Seating Map & Pricing */
.map-container {
    background: var(--background);
    border: 1px solid var(--border);
    border-radius: 12px;
    padding: 20px;
    text-align: center;
    margin-bottom: 24px;
}

.map-container img {
    max-height: 260px;
    width: auto;
    max-width: 100%;
    object-fit: contain;
}

.price-legend-title {
    font-family: "Lora", serif;
    font-size: 17px;
    font-weight: 600;
    color: var(--navy);
    margin-bottom: 14px;
}

.price-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
    margin-bottom: 28px;
}

.price-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 14px;
    background: var(--background);
    border: 1px solid var(--border);
    border-radius: 8px;
    font-size: 12px;
}

.price-item strong {
    color: var(--navy);
}

.price-item span {
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    color: var(--red);
}

.guidelines-box {
    background: #F4F7FA;
    border: 1px solid #D9E2EC;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 30px;
}

.guidelines-box h4 {
    font-size: 13px;
    font-weight: 800;
    color: var(--brown);
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.guidelines-list {
    padding-left: 18px;
    font-size: 12px;
    color: #243B53;
    line-height: 1.7;
}

/* CTA Avail Button */
.avail-btn-container {
    margin-top: auto;
}

.btn-avail {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    width: 100%;
    min-height: 48px;
    padding: 16px;
    background: var(--red);
    color: white;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 800;
    letter-spacing: 1px;
    text-transform: uppercase;
    transition: background-color 160ms ease, transform 160ms cubic-bezier(0.23, 1, 0.32, 1);
}

.btn-avail:hover {
    background: var(--red-dark);
    transform: translateY(-2px);
}
.btn-avail:active { transform: scale(0.97); }

/* =========================================
   FOOTER
========================================= */

.footer {
    background: var(--navy);
    color: white;
    margin-top: auto;
}

.footer-inner {
    max-width: 1280px;
    margin: auto;
    padding: 55px 30px 40px;
    display: grid;
    grid-template-columns: 1.3fr 1fr 1fr;
    gap: 60px;
}

.footer-brand img {
    width: 165px;
    height: 65px;
    object-fit: contain;
    object-position: left center;
    margin-bottom: 15px;
}

.footer-brand p {
    max-width: 300px;
    color: #B9C2D0;
    font-size: 12px;
    line-height: 1.9;
}

.footer-column h4 {
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 1px;
    margin-bottom: 20px;
}

.footer-column a {
    display: block;
    color: #B9C2D0;
    font-size: 12px;
    margin-bottom: 15px;
    transition: color 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.footer-column a:hover {
    color: var(--yellow);
}

.footer-bottom {
    border-top: 1px solid rgba(255,255,255,.12);
}

.footer-bottom-inner {
    max-width: 1280px;
    margin: auto;
    padding: 21px 30px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    color: #AAB5C5;
    font-size: 11px;
}

.footer-bottom-inner span:last-child {
    display: inline-flex;
    align-items: center;
    gap: 7px;
}

.footer-bottom-inner i {
    color: var(--yellow);
}

/* =========================================
   RESPONSIVE
========================================= */

@media (max-width: 950px) {
    .details-grid { grid-template-columns: 1fr; }
    .meta-box { grid-template-columns: 1fr; }
    .price-grid { grid-template-columns: 1fr; }
}

@media (max-width: 850px) {
    .navbar-inner { flex-wrap: wrap; min-height: 75px; padding: 10px 20px; }
    .mobile-menu-btn { display: flex; margin-left: auto; }
    .nav-links, .nav-actions { display: none; width: 100%; }
    .navbar.menu-open .nav-links, .navbar.menu-open .nav-actions { display: flex; }
    .nav-links { flex-direction: column; align-items: stretch; gap: 0; order: 3; margin: 0; }
    .nav-link { padding: 13px 0; }
    .nav-actions { order: 4; flex-wrap: wrap; padding: 8px 0 12px; }
    .nav-search { flex: 1; min-width: 180px; }
    .nav-search input { font-size: 16px; }
    .footer-inner { gap: 30px; }
}

@media (max-width: 600px) {
    .main-container { padding: 30px 18px 65px; }
    .info-card { padding: 22px; }
    .banner-image { height: 200px; }
    .footer-inner { grid-template-columns: 1fr 1fr; gap: 35px 20px; }
    .footer-brand { grid-column: 1 / -1; }
    .footer-bottom-inner { flex-direction: column; align-items: flex-start; }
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

<!-- =========================================
     NAVBAR
========================================= -->

<header class="navbar" id="navbar">

    <div class="navbar-inner">

        <a href="<?php echo $home_page; ?>" class="logo">
            <img src="assets/images/antickets_logo.png" alt="ANTICKETS" width="140" height="44">
        </a>

        <button
            type="button"
            class="mobile-menu-btn"
            id="mobileMenuBtn"
            aria-label="Toggle navigation"
            aria-expanded="false"
            aria-controls="navLinks"
        >
            <i class="fa-solid fa-bars"></i>
        </button>

        <nav class="nav-links" id="navLinks">

            <a href="<?php echo $home_page; ?>" class="nav-link">
                HOME
            </a>

            <a href="<?php echo $events_page; ?>" class="nav-link active">
                EVENTS
            </a>

        </nav>

        <div class="nav-actions">

            <label class="nav-search" for="topNavSearch">

                <i class="fa-solid fa-magnifying-glass"></i>

                <input
                    type="search"
                    id="topNavSearch"
                    placeholder="Search events..."
                    aria-label="Search events"
                    autocomplete="off"
                >

            </label>

            <?php if ($is_logged_in): ?>
                <!-- NOTIFICATION DROPDOWN -->
                <div class="notification-container">
                    <button type="button" class="nav-notification" title="Notifications" onclick="toggleNotificationMenu()" aria-label="Notifications">
                        <i class="fa-regular fa-bell"></i>
                        <?php if (!empty($past_surveys)): ?>
                            <span class="notification-badge"></span>
                        <?php endif; ?>
                    </button>
                    <div class="notification-dropdown" id="notificationDropdown">
                        <div class="notification-header">Notifications</div>
                        <?php if (!empty($past_surveys)): ?>
                            <?php foreach ($past_surveys as $survey): ?>
                                <a href="eventsurvey.php?event_id=<?php echo (int)$survey['id']; ?>" class="notification-item">
                                    <div class="title">How was the event?</div>
                                    <div>Please take a quick survey for <strong><?php echo e($survey['title']); ?></strong></div>
                                </a>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="notification-item" style="cursor: default; color: var(--muted);">No new notifications.</div>
                        <?php endif; ?>
                    </div>
                </div>

                <a href="profile.php" class="login-btn">
                    <i class="fa-regular fa-user"></i>
                    Account
                </a>
            <?php else: ?>
                <a href="login.php" class="login-btn">
                    <i class="fa-regular fa-user"></i>
                    Login / Sign Up
                </a>
            <?php endif; ?>

        </div>

    </div>

</header>

<!-- =========================================
     BREADCRUMB
========================================= -->

<div class="breadcrumb-bar">
    <div class="breadcrumb-inner">
        <a href="<?php echo $home_page; ?>">Home</a>
        <i class="fa-solid fa-chevron-right"></i>
        <a href="<?php echo $events_page; ?>">Events</a>
        <i class="fa-solid fa-chevron-right"></i>
        <span class="breadcrumb-current"><?php echo e($title); ?></span>
    </div>
</div>

<!-- =========================================
     MAIN CONTENT
========================================= -->

<main class="main-container">

    <div class="details-grid">

        <!-- LEFT CARD: EVENT OVERVIEW -->
        <div class="info-card">

            <div>

                <div class="banner-image">
                    <?php 
                        $img_file = $event['image'] ?? $event['image_path'] ?? '';
                        if (!empty($img_file) && file_exists(__DIR__ . "/uploads/" . basename($img_file))): 
                    ?>
                        <img src="uploads/<?php echo e(rawurlencode(basename($img_file))); ?>" alt="<?php echo e($title); ?>">
                    <?php else: ?>
                        <div class="image-placeholder">
                            <i class="fa-solid fa-ticket"></i>
                            <span>ANTICKETS</span>
                        </div>
                    <?php endif; ?>
                </div>

                <span class="event-category-badge">
                    <i class="fa-solid fa-tag"></i>
                    <?php echo e($category); ?>
                </span>

                <h1 class="event-title">
                    <?php echo e($title); ?>
                </h1>

                <?php if (!empty($artist)): ?>
                    <div class="artist-subtitle">
                        <i class="fa-solid fa-microphone"></i> <?php echo e($artist); ?>
                    </div>
                <?php endif; ?>

                <div class="meta-box">

                    <div class="meta-item">
                        <i class="fa-regular fa-calendar"></i>
                        <div>
                            <strong><?php echo e($formatted_date); ?></strong>
                            <span><?php echo e($day_name ? $day_name . ' · ' . $time_label : $time_label); ?></span>
                        </div>
                    </div>

                    <div class="meta-item">
                        <i class="fa-solid fa-location-dot"></i>
                        <div>
                            <strong><?php echo e($event['venue'] ?? 'Venue TBA'); ?></strong>
                            <span>Live Venue</span>
                        </div>
                    </div>

                </div>

                <div class="about-section">
                    <h3>About the Event</h3>
                    <p class="about-text">
                        <?php 
                            $default_desc = "Experience live performances, incredible atmosphere, and unforgettable moments at " . $title . ". Secure your seats now before tickets run out.";
                            echo e(!empty($event['description']) ? $event['description'] : $default_desc);
                        ?>
                    </p>
                </div>

            </div>

        </div>

        <!-- RIGHT CARD: SEATING & RESERVATION -->
        <div class="info-card">

            <div>

                <div class="map-container">
                    <?php if ($category === 'SPORTS'): ?>
                        <img src="assets/images/sports_map.png" alt="Sports Seating Layout" width="498" height="395" onerror="this.src='assets/images/price_legend.png'">
                    <?php else: ?>
                        <img src="assets/images/concert_map_transparent.png" alt="Concert Seating Layout" width="645" height="515" onerror="this.src='assets/images/price_legend.png'">
                    <?php endif; ?>
                </div>

                <h3 class="price-legend-title">Ticket Pricing Breakdown</h3>

                <div class="price-grid">
                    <?php foreach ($legend_items as $tt): ?>
                        <div class="price-item">
                            <strong><?php echo e($tt['ticket_name']); ?></strong>
                            <span>₱<?php echo number_format($tt['price']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="guidelines-box">
                    <h4><i class="fa-solid fa-circle-info"></i> Ticket Guidelines</h4>
                    <ol class="guidelines-list">
                        <li>Select your preferred tier and seats on the interactive map.</li>
                        <li>Prices vary depending on section proximity to the stage/court.</li>
                        <li>All ticket reservations are non-refundable and non-transferable.</li>
                    </ol>
                </div>

            </div>

            <div class="avail-btn-container">
                <a href="<?php echo $avail_ticket_url; ?>" class="btn-avail">
                    Select Seats & Avail Tickets
                    <i class="fa-solid fa-arrow-right"></i>
                </a>
            </div>

        </div>

    </div>

</main>

<!-- =========================================
     FOOTER
========================================= -->

<footer class="footer">

    <div class="footer-inner">

        <div class="footer-brand">

            <a href="<?php echo $home_page; ?>">
                <img src="assets/images/antickets_logo.png" alt="ANTICKETS">
            </a>

            <p>
                Your destination for concerts, sports, live shows,
                and unforgettable experiences.
            </p>

        </div>

        <div class="footer-column">

            <h4>EXPLORE</h4>

            <a href="<?php echo $home_page; ?>">Home</a>
            <a href="<?php echo $events_page; ?>">Events</a>
            <a href="about.php">About Us</a>
            <a href="contact.php">Contact Us</a>

        </div>

        <div class="footer-column">

            <h4>HELP & INFORMATION</h4>

            <a href="faqs.php">Frequently Asked Questions</a>
            <a href="privacy.php">Privacy and Policy</a>
            <a href="terms.php">Terms and Conditions</a>
            <a href="<?php echo $is_logged_in ? 'profile.php' : 'login.php'; ?>">
                <?php echo $is_logged_in ? 'My Profile' : 'Login / Create Account'; ?>
            </a>

        </div>

    </div>

    <div class="footer-bottom">

        <div class="footer-bottom-inner">

            <span>
                &copy; <?php echo date("Y"); ?> ANTICKETS. All rights reserved.
            </span>

            <span>
                <i class="fa-solid fa-ticket"></i>
                Your Ticket to Great Experiences
            </span>

        </div>

    </div>

</footer>

<!-- =========================================
     JAVASCRIPT
========================================= -->

<script>

const navbar = document.getElementById("navbar");
const mobileMenuBtn = document.getElementById("mobileMenuBtn");

if (mobileMenuBtn) {
    mobileMenuBtn.addEventListener("click", function() {
        const isOpen = navbar.classList.toggle("menu-open");
        mobileMenuBtn.setAttribute("aria-expanded", isOpen ? "true" : "false");
        mobileMenuBtn.innerHTML = isOpen
            ? '<i class="fa-solid fa-xmark"></i>'
            : '<i class="fa-solid fa-bars"></i>';
    });
}

function toggleNotificationMenu() {
    const dropdown = document.getElementById('notificationDropdown');
    if (dropdown) dropdown.classList.toggle('show');
}

window.addEventListener('click', function(event) {
    if (!event.target.closest('.notification-container')) {
        const dropdown = document.getElementById('notificationDropdown');
        if (dropdown && dropdown.classList.contains('show')) {
            dropdown.classList.remove('show');
        }
    }
});

</script>

</body>
</html>
<?php ob_end_flush(); ?>