<?php 
ob_start(); 
require_once __DIR__ . '/includes/config.php';
antickets_session_start();

date_default_timezone_set("Asia/Manila");

/* =========================================
   DATABASE CONNECTION
========================================= */

$conn = antickets_db_connect();

/* =========================================
   HELPERS
========================================= */

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function get_event_title($event) {
    return !empty($event["title"]) 
        ? $event["title"] 
        : (!empty($event["event_name"]) ? $event["event_name"] : "Untitled Event");
}

function event_image($event) {
    $img_value = !empty($event["image"]) ? $event["image"] : (!empty($event["image_path"]) ? $event["image_path"] : "");

    if (empty($img_value)) {
        return null;
    }

    $filename = basename($img_value);
    $path = __DIR__ . "/uploads/" . $filename;

    if (is_file($path)) {
        return "uploads/" . rawurlencode($filename);
    }

    if (is_file(__DIR__ . "/" . $img_value)) {
        return rawurlencode($img_value);
    }

    return null;
}

function event_date_label($event) {
    $date_str = $event["event_date"] ?? $event["date"] ?? "";
    if (empty($date_str)) {
        return "Date to be announced";
    }

    $timestamp = strtotime($date_str);

    return $timestamp !== false
        ? date("F j, Y", $timestamp)
        : "Date to be announced";
}

function event_month($event) {
    $date_str = $event["event_date"] ?? $event["date"] ?? "";
    $timestamp = strtotime($date_str);
    return $timestamp !== false ? strtoupper(date("M", $timestamp)) : "TBA";
}

function event_day($event) {
    $date_str = $event["event_date"] ?? $event["date"] ?? "";
    $timestamp = strtotime($date_str);
    return $timestamp !== false ? date("d", $timestamp) : "—";
}

function event_time_label($event) {
    if (empty($event["event_time"])) {
        return "Time TBA";
    }

    $timestamp = strtotime($event["event_time"]);

    return $timestamp !== false
        ? date("g:i A", $timestamp)
        : "Time TBA";
}

/* =========================================
   SESSION & FILTERS
========================================= */

$is_logged_in = isset($_SESSION['username']) || isset($_SESSION['user_id']) || isset($_SESSION['user']);
$user_id = $_SESSION['id'] ?? $_SESSION['user_id'] ?? null;

// Unified Dynamic Navigation Targets
$home_page = 'homelogin.php';
$events_page = 'event.php';

// Get selected category filter if passed in URL
$selected_category = strtoupper($_GET['category'] ?? 'ALL');

if ($selected_category !== 'ALL' && !empty($selected_category)) {
    $stmt = $conn->prepare("SELECT * FROM events WHERE UPPER(category) = ? ORDER BY id DESC");
    $stmt->bind_param("s", $selected_category);
    $stmt->execute();
    $events_result = $stmt->get_result();
} else {
    $events_result = $conn->query("SELECT * FROM events ORDER BY id DESC");
}

$events = [];
if ($events_result) {
    while ($row = $events_result->fetch_assoc()) {
        if (isset($row["status"]) && strtoupper(trim($row["status"])) === "UNAVAILABLE") {
            continue;
        }
        $events[] = $row;
    }
}
$total_events = count($events);

// Fetch notifications/surveys if logged in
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

<title>Discover Events | ANTICKETS</title>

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

.nav-link.active::after {
    content: "";
    position: absolute;
    bottom: 4px;
    left: 0;
    width: 100%;
    height: 2px;
    border-radius: 2px;
    background: var(--yellow);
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
    font-size: 14px;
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
   HERO INTRO
========================================= */

.hero-intro {
    position: relative;
    overflow: hidden;
    background: var(--cream);
    border-bottom: 1px solid #D9E2EC;
}

.hero-intro::before {
    content: "";
    position: absolute;
    width: 340px;
    height: 340px;
    border-radius: 50%;
    right: -180px;
    top: -200px;
    border: 65px solid rgba(179,30,43,.045);
}

.hero-intro-inner {
    max-width: 1280px;
    margin: auto;
    padding: 50px 30px 45px;
    text-align: center;
    position: relative;
}

.eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    color: var(--red);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2.4px;
    text-transform: uppercase;
}

.eyebrow::before,
.eyebrow::after {
    content: "";
    width: 22px;
    height: 1px;
    background: var(--navy);
    opacity: .35;
}

.hero-intro h1 {
    font-family: "Lora", serif;
    font-size: clamp(32px, 3.8vw, 48px);
    line-height: 1.2;
    letter-spacing: -1.5px;
    margin: 14px 0 12px;
    color: var(--navy);
}

.hero-intro h1 span {
    color: var(--red);
}

.hero-intro p {
    max-width: 570px;
    margin: auto;
    color: #627D98;
    font-size: 14px;
    line-height: 1.8;
}

/* =========================================
   MAIN CONTENT & FILTERS
========================================= */

.main-container {
    width: 100%;
    max-width: 1280px;
    margin: 0 auto;
    padding: 45px 30px 90px;
    flex: 1;
}

.filter-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    background: white;
    border: 1px solid var(--border);
    padding: 16px 24px;
    border-radius: 12px;
    box-shadow: var(--shadow);
    margin-bottom: 40px;
    flex-wrap: wrap;
}

.category-pills {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.pill-btn {
    min-height: 44px;
    padding: 10px 18px;
    border-radius: 6px;
    border: 1px solid var(--border);
    background: var(--background);
    color: var(--navy);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.5px;
    transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1), background-color 160ms ease, color 160ms ease, border-color 160ms ease;
}
.pill-btn:active { transform: scale(0.97); }

.pill-btn:hover,
.pill-btn.active {
    background: var(--red);
    color: white;
    border-color: var(--red);
}

.filter-actions {
    display: flex;
    align-items: center;
    gap: 12px;
}

.date-filter-box {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 44px;
    padding: 8px 14px;
    border: 1px solid var(--border);
    border-radius: 6px;
    background: var(--background);
    font-size: 12px;
    color: var(--navy);
    font-weight: 600;
}

.date-filter-box input[type="date"] {
    border: none;
    background: transparent;
    outline: none;
    color: var(--navy);
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
}

.clear-btn {
    background: none;
    border: none;
    color: var(--red);
    font-size: 12px;
    font-weight: 800;
    display: none;
}

/* =========================================
   UPCOMING EVENTS GRID
========================================= */

.events-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 25px;
}

.event-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 13px;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    min-width: 0;
    transition: transform 200ms cubic-bezier(0.23, 1, 0.32, 1);
    position: relative;
    cursor: pointer;
}

.event-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 20px rgba(17,30,58,.08);
}

.event-image {
    position: relative;
    height: 210px;
    overflow: hidden;
    background: #E8EFF6;
}

.event-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform 240ms cubic-bezier(0.23, 1, 0.32, 1);
}

.event-card:hover .event-image img {
    transform: scale(1.05);
}

.date-badge {
    position: absolute;
    top: 15px;
    left: 15px;
    min-width: 58px;
    padding: 9px 11px;
    border-radius: 8px;
    background: white;
    box-shadow: 0 3px 12px rgba(0,0,0,.08);
    text-align: center;
}

.date-badge strong {
    display: block;
    color: var(--navy);
    font-family: "Lora", serif;
    font-size: 22px;
    line-height: 1.2;
}

.date-badge span {
    display: block;
    margin-top: 3px;
    color: var(--red);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1px;
}

.event-content {
    display: flex;
    flex-direction: column;
    flex: 1;
    padding: 23px;
}

.event-category {
    color: var(--red);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    margin-bottom: 11px;
}

.event-content h3 {
    font-family: "Lora", serif;
    font-size: 19px;
    line-height: 1.4;
    font-weight: 600;
    margin-bottom: 17px;
    min-height: 52px;
    overflow-wrap: anywhere;
}

.event-meta {
    display: flex;
    flex-direction: column;
    gap: 11px;
    margin-bottom: 22px;
}

.event-meta span {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    font-size: 12px;
    color: #627D98;
    line-height: 1.5;
}

.event-meta i {
    width: 14px;
    margin-top: 2px;
    color: var(--red);
    text-align: center;
}

.event-bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding-top: 17px;
    margin-top: auto;
    border-top: 1px solid #F4F7FA;
}

.event-price-label {
    display: block;
    font-size: 10px;
    color: var(--muted);
    margin-bottom: 5px;
}

.event-price {
    font-size: 17px;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    color: var(--navy);
}

.card-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--red);
    font-size: 12px;
    font-weight: 800;
    white-space: nowrap;
}

.card-link::before {
    content: "";
    position: absolute;
    inset: 0;
    z-index: 1;
}

.card-link:hover {
    color: var(--red-dark);
}

/* =========================================
   EMPTY STATES
========================================= */

.empty-state {
    grid-column: 1 / -1;
    padding: 65px 20px;
    text-align: center;
    background: white;
    border: 1px dashed var(--tan);
    border-radius: 13px;
}

.empty-state i {
    font-size: 35px;
    color: var(--red);
    margin-bottom: 18px;
}

.empty-state h3 {
    font-family: "Lora", serif;
    font-size: 23px;
    margin-bottom: 10px;
}

.empty-state p {
    color: var(--muted);
    font-size: 13px;
}

#noSearchResults {
    display: none;
}

/* =========================================
   CTA BANNER
========================================= */

.cta-banner {
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
    padding: 38px 44px;
    margin-top: 75px;
    border-radius: 15px;
    background: var(--navy);
    color: white;
}

.cta-banner::after {
    content: "";
    position: absolute;
    right: -60px;
    top: -110px;
    width: 300px;
    height: 300px;
    border: 55px solid rgba(255,194,71,.07);
    border-radius: 50%;
    pointer-events: none;
}

.cta-content {
    position: relative;
    z-index: 1;
}

.cta-content > span {
    color: var(--yellow);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 2px;
}

.cta-content h2 {
    font-family: "Lora", serif;
    font-size: clamp(22px, 3vw, 29px);
    font-weight: 500;
    margin: 11px 0;
}

.cta-content p {
    font-size: 13px;
    line-height: 1.7;
    color: #C8D0DD;
}

.cta-btn {
    position: relative;
    z-index: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    min-height: 46px;
    padding: 0 22px;
    border-radius: 8px;
    background: var(--yellow);
    color: var(--navy);
    font-size: 12px;
    font-weight: 800;
    white-space: nowrap;
}

.cta-btn:hover {
    background: #FF8A00;
}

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

@media (max-width: 1150px) {
    .navbar-inner { padding: 0 25px; gap: 20px; }
    .nav-links { gap: 20px; }
    .nav-search { width: 180px; }
    .events-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

@media (max-width: 850px) {
    .navbar-inner { flex-wrap: wrap; min-height: 75px; padding: 10px 20px; }
    .mobile-menu-btn { display: flex; margin-left: auto; }
    .nav-links, .nav-actions { display: none; width: 100%; }
    .navbar.menu-open .nav-links, .navbar.menu-open .nav-actions { display: flex; }
    .nav-links { flex-direction: column; align-items: stretch; gap: 0; order: 3; margin: 0; }
    .nav-link { padding: 13px 0; }
    .nav-link.active::after { width: 35px; }
    .nav-actions { order: 4; flex-wrap: wrap; padding: 8px 0 12px; }
    .nav-search { flex: 1; min-width: 180px; }
    .nav-search input,
    .date-filter-box input[type="date"] { font-size: 16px; }
    .filter-bar { flex-direction: column; align-items: stretch; }
    .footer-inner { gap: 30px; }
}

@media (max-width: 600px) {
    .hero-intro-inner { padding: 40px 20px; }
    .main-container { padding: 35px 18px 65px; }
    .events-grid { grid-template-columns: 1fr; gap: 20px; }
    .event-image { height: 220px; }
    .event-content h3 { min-height: auto; }
    .cta-banner { flex-direction: column; align-items: flex-start; padding: 30px 25px; margin-top: 55px; }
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
     HERO INTRO
========================================= -->

<section class="hero-intro">

    <div class="hero-intro-inner">

        <div class="eyebrow">
            EXPLORE ALL EVENTS
        </div>

        <h1>
            Discover <span>Unforgettable</span> Experiences.
        </h1>

        <p>
            Filter by category, search by artist or venue, and book your tickets effortlessly.
        </p>

    </div>

</section>

<!-- =========================================
     MAIN CONTENT
========================================= -->

<main class="main-container">

    <!-- FILTER BAR -->
    <div class="filter-bar">
        
        <div class="category-pills">
            <button class="pill-btn <?php echo ($selected_category === 'ALL') ? 'active' : ''; ?>" data-cat="ALL" onclick="selectCategory('ALL', this)">
                ALL EVENTS
            </button>
            <button class="pill-btn <?php echo ($selected_category === 'MUSICAL' || $selected_category === 'MUSIC') ? 'active' : ''; ?>" data-cat="MUSICAL" onclick="selectCategory('MUSICAL', this)">
                MUSICAL EVENTS
            </button>
            <button class="pill-btn <?php echo ($selected_category === 'SPORTS') ? 'active' : ''; ?>" data-cat="SPORTS" onclick="selectCategory('SPORTS', this)">
                SPORTS EVENTS
            </button>
        </div>

        <div class="filter-actions">
            <div class="date-filter-box">
                <i class="fa-regular fa-calendar" style="color: var(--red);"></i>
                <input type="date" id="eventDatePicker" onchange="applyAllFilters()">
            </div>
            <button type="button" id="clearDateBtn" class="clear-btn" onclick="clearDateFilter()">
                <i class="fa-solid fa-xmark"></i> Clear Date
            </button>
        </div>

    </div>

    <!-- EVENTS GRID -->
    <div class="events-grid" id="eventsGrid">

        <?php if (!empty($events)): ?>

            <?php foreach ($events as $event): ?>

                <?php 
                    $image = event_image($event); 
                    $title = get_event_title($event);
                    $artist = $event["artist"] ?? $event["artist_team"] ?? "";
                    $cat = strtoupper($event['category'] ?? 'ALL');
                    $evt_date = $event['event_date'] ?? $event['date'] ?? '';
                    $details_link = "eventdetails.php?id=" . (int)$event["id"];
                ?>

                <article
                    class="event-card"
                    data-category="<?php echo e($cat); ?>"
                    data-date="<?php echo e($evt_date); ?>"
                    data-search="<?php
                        echo e(
                            strtolower(
                                $title . " " .
                                ($event["category"] ?? "") . " " .
                                ($event["venue"] ?? "") . " " .
                                $artist
                            )
                        );
                    ?>"
                >

                    <div class="event-image">

                        <?php if ($image): ?>

                            <img
                                src="<?php echo e($image); ?>"
                                alt="<?php echo e($title); ?>"
                                loading="lazy"
                            >

                        <?php else: ?>

                            <div class="image-placeholder">

                                <i class="fa-solid fa-ticket"></i>

                                <span>ANTICKETS</span>

                            </div>

                        <?php endif; ?>

                        <div class="date-badge">

                            <strong>
                                <?php echo e(event_day($event)); ?>
                            </strong>

                            <span>
                                <?php echo e(event_month($event)); ?>
                            </span>

                        </div>

                    </div>

                    <div class="event-content">

                        <div class="event-category">

                            <?php
                                echo e(
                                    !empty($event["category"])
                                        ? $event["category"]
                                        : "Live Event"
                                );
                            ?>

                        </div>

                        <h3>
                            <?php echo e($title); ?>
                        </h3>

                        <div class="event-meta">

                            <span>

                                <i class="fa-regular fa-calendar"></i>

                                <?php echo e(event_date_label($event)); ?>

                                ·

                                <?php echo e(event_time_label($event)); ?>

                            </span>

                            <?php if (!empty($event["venue"])): ?>

                                <span>

                                    <i class="fa-solid fa-location-dot"></i>

                                    <?php echo e($event["venue"]); ?>

                                </span>

                            <?php endif; ?>

                        </div>

                        <div class="event-bottom">

                            <div>

                                <span class="event-price-label">
                                    Ticket Price
                                </span>

                                <strong class="event-price">

                                    <?php if (
                                        isset($event["price"]) &&
                                        is_numeric($event["price"])
                                    ): ?>

                                        ₱<?php
                                            echo number_format(
                                                (float)$event["price"],
                                                2
                                            );
                                        ?>

                                    <?php else: ?>

                                        TBA

                                    <?php endif; ?>

                                </strong>

                            </div>

                            <a
                                href="<?php echo $details_link; ?>"
                                class="card-link"
                            >

                                View Details

                                <i class="fa-solid fa-arrow-right"></i>

                            </a>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty-state">

                <i class="fa-regular fa-calendar-xmark"></i>

                <h3>No Upcoming Events Found</h3>

                <p>
                    Check back soon for new event announcements.
                </p>

            </div>

        <?php endif; ?>

    </div>

    <!-- SEARCH EMPTY STATE -->
    <div class="empty-state" id="noSearchResults">

        <i class="fa-solid fa-magnifying-glass"></i>

        <h3>No Matching Events</h3>

        <p>
            Try searching with a different event name,
            category, artist, or venue.
        </p>

    </div>

    <!-- CTA BANNER -->
    <section class="cta-banner">

        <div class="cta-content">

            <span>JOIN ANTICKETS</span>

            <h2>Great Experiences Start Here.</h2>

            <p>
                Get ready for unforgettable moments with live events.
            </p>

        </div>

        <a href="<?php echo $is_logged_in ? 'profile.php' : 'login.php'; ?>" class="cta-btn">

            <?php echo $is_logged_in ? 'My Profile' : 'Get Started'; ?>

            <i class="fa-solid fa-arrow-right"></i>

        </a>

    </section>

</main>

<!-- =========================================
     FOOTER
========================================= -->

<footer class="footer">

    <div class="footer-inner">

        <div class="footer-brand">

            <a href="<?php echo $home_page; ?>">

                <img
                    src="assets/images/antickets_logo.png"
                    alt="ANTICKETS"
                >

            </a>

            <p>
                Your destination for concerts, sports, live shows,
                and unforgettable experiences.
            </p>

        </div>

        <div class="footer-column">

            <h4>EXPLORE</h4>

            <a href="<?php echo $home_page; ?>">
                Home
            </a>

            <a href="<?php echo $events_page; ?>">
                Events
            </a>

            <a href="about.php">
                About Us
            </a>

            <a href="contact.php">
                Contact Us
            </a>

        </div>

        <div class="footer-column">

            <h4>HELP & INFORMATION</h4>

            <a href="faqs.php">
                Frequently Asked Questions
            </a>

            <a href="privacy.php">
                Privacy and Policy
            </a>

            <a href="terms.php">
                Terms and Conditions
            </a>

            <a href="<?php echo $is_logged_in ? 'profile.php' : 'login.php'; ?>">
                <?php echo $is_logged_in ? 'My Profile' : 'Login / Create Account'; ?>
            </a>

        </div>

    </div>

    <div class="footer-bottom">

        <div class="footer-bottom-inner">

            <span>
                &copy; <?php echo date("Y"); ?> ANTICKETS.
                All rights reserved.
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

/* =========================================
   MOBILE NAVIGATION & DROPDOWNS
========================================= */

const navbar = document.getElementById("navbar");
const mobileMenuBtn = document.getElementById("mobileMenuBtn");

if (mobileMenuBtn) {
    mobileMenuBtn.addEventListener("click", function() {

        const isOpen = navbar.classList.toggle("menu-open");

        mobileMenuBtn.setAttribute(
            "aria-expanded",
            isOpen ? "true" : "false"
        );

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

/* =========================================
   LIVE FILTERING & SEARCH
========================================= */

let currentCategory = <?php echo json_encode($selected_category, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

function selectCategory(category, btnElement) {
    currentCategory = category.toUpperCase();
    
    document.querySelectorAll('.pill-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    if (btnElement) btnElement.classList.add('active');
    
    applyAllFilters();
}

const topNavSearch = document.getElementById("topNavSearch");
const eventDatePicker = document.getElementById("eventDatePicker");
const eventCards = Array.from(document.querySelectorAll("#eventsGrid .event-card"));
const noSearchResults = document.getElementById("noSearchResults");

function applyAllFilters() {
    const query = topNavSearch ? topNavSearch.value.toLowerCase().trim() : '';
    const selectedDate = eventDatePicker ? eventDatePicker.value : '';
    const clearBtn = document.getElementById('clearDateBtn');
    
    if (clearBtn) clearBtn.style.display = selectedDate ? 'inline-flex' : 'none';

    let visibleCount = 0;

    eventCards.forEach(function(card) {
        const cardCat = (card.dataset.category || '').toUpperCase();
        const cardDate = card.dataset.date || '';
        const searchableText = card.dataset.search || '';

        const matchesCat = (currentCategory === 'ALL' || cardCat.includes(currentCategory) || (currentCategory === 'MUSICAL' && cardCat.includes('MUSIC')));
        const matchesDate = (!selectedDate || cardDate.startsWith(selectedDate));
        const matchesText = (!query || searchableText.includes(query));

        if (matchesCat && matchesDate && matchesText) {
            card.style.display = 'flex';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });

    if (noSearchResults) {
        noSearchResults.style.display = (visibleCount === 0 && eventCards.length > 0) ? 'block' : 'none';
    }
}

function clearDateFilter() {
    if (eventDatePicker) eventDatePicker.value = '';
    applyAllFilters();
}

if (topNavSearch) {
    topNavSearch.addEventListener("input", applyAllFilters);
}

</script>

</body>
</html>
<?php ob_end_flush(); ?>