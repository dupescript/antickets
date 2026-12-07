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

// Check logged in status
$is_logged_in = isset($_SESSION['username']) || isset($_SESSION['user_id']) || isset($_SESSION['user']);
$user_id = $_SESSION['id'] ?? $_SESSION['user_id'] ?? null;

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

/* =========================================
   FETCH UPCOMING EVENTS
========================================= */

$events = [];

$result = $conn->query("
    SELECT *
    FROM events
    ORDER BY id DESC
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        if (isset($row["status"]) && strtoupper(trim($row["status"])) === "UNAVAILABLE") {
            continue;
        }

        $events[] = $row;
    }
}

$featured = array_slice($events, 0, 5);
$total_events = count($events);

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
    transition: color 160ms ease;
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

/* NOTIFICATION DROPDOWN */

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
    transition: background-color 160ms ease;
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
    padding: 59px 30px 55px;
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
    font-size: clamp(34px, 4vw, 53px);
    line-height: 1.2;
    letter-spacing: -1.5px;
    margin: 18px 0 15px;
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
    line-height: 1.9;
}

.hero-stats {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 22px;
    margin-top: 27px;
    color: var(--brown);
    font-size: 12px;
    font-weight: 700;
}

.hero-stats span {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.hero-stats i {
    color: var(--red);
}

.hero-stats .separator {
    width: 4px;
    height: 4px;
    border-radius: 50%;
    background: #627D98;
}

/* =========================================
   MAIN CONTENT
========================================= */

.main-container {
    width: 100%;
    max-width: 1280px;
    margin: 0 auto;
    padding: 55px 30px 90px;
    flex: 1;
}

.section-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 25px;
}

.section-overline {
    display: block;
    margin-bottom: 10px;
    color: var(--red);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.section-title {
    font-family: "Lora", serif;
    font-size: clamp(25px, 3vw, 33px);
    font-weight: 600;
    letter-spacing: -.6px;
    color: var(--navy);
}

.section-description {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.7;
    margin-top: 8px;
}

.section-link {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    color: var(--red);
    font-size: 12px;
    font-weight: 800;
    white-space: nowrap;
    padding-bottom: 5px;
}

.section-link:hover {
    gap: 13px;
}

/* =========================================
   FEATURED EVENTS
========================================= */

.featured-section {
    margin-bottom: 76px;
}

.featured-carousel {
    position: relative;
}

.featured-slider {
    display: flex;
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    scroll-behavior: smooth;
    scrollbar-width: none;
    border-radius: 16px;
    box-shadow: var(--shadow);
}

.featured-slider::-webkit-scrollbar {
    display: none;
}

.featured-card {
    flex: 0 0 100%;
    min-width: 0;
    display: grid;
    grid-template-columns: 43% 57%;
    min-height: 385px;
    scroll-snap-align: start;
    background: white;
    border: 1px solid var(--border);
    border-radius: 16px;
    overflow: hidden;
    position: relative;
    cursor: pointer;
}

.featured-info {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    justify-content: center;
    padding: 44px 48px;
}

.featured-label {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 12px;
    background: #FFE9D6;
    border-radius: 5px;
    color: var(--red);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 1.2px;
    text-transform: uppercase;
    margin-bottom: 20px;
}

.featured-info h3 {
    font-family: "Lora", serif;
    font-size: clamp(25px, 2.8vw, 36px);
    line-height: 1.25;
    font-weight: 600;
    letter-spacing: -.8px;
    margin-bottom: 13px;
    overflow-wrap: anywhere;
}

.featured-description {
    color: #627D98;
    font-size: 13px;
    line-height: 1.8;
    margin-bottom: 23px;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.featured-meta {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-bottom: 26px;
}

.featured-meta span {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    color: #627D98;
    font-size: 12px;
    line-height: 1.5;
}

.featured-meta i {
    width: 15px;
    margin-top: 2px;
    color: var(--red);
    text-align: center;
}

.primary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    min-height: 45px;
    padding: 0 23px;
    background: var(--red);
    color: white;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 800;
    min-height: 44px;
    transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1), background-color 160ms ease;
}
.primary-btn::before { content:""; position:absolute; inset:0; z-index:1; }

.primary-btn:hover {
    background: var(--red-dark);
    transform: translateY(-2px);
}
.primary-btn:active { transform: scale(0.97); }

.featured-image {
    position: relative;
    min-width: 0;
    min-height: 385px;
    background: #D9E2EC;
    overflow: hidden;
}

.featured-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform 240ms cubic-bezier(0.23, 1, 0.32, 1);
}

.featured-card:hover .featured-image img {
    transform: scale(1.035);
}

.featured-image::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(
        90deg,
        rgba(17,30,58,.06),
        transparent 40%
    );
    pointer-events: none;
}

.image-placeholder {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    gap: 13px;
    width: 100%;
    height: 100%;
    min-height: 200px;
    background: linear-gradient(135deg, #E9E1D7, #F4F7FA);
    color: #627D98;
}

.image-placeholder i {
    font-size: 38px;
    opacity: .65;
}

.image-placeholder span {
    font-family: "Lora", serif;
    font-size: 20px;
    font-weight: 600;
    letter-spacing: 1px;
}

.carousel-controls {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-top: 21px;
}

.carousel-progress {
    display: flex;
    align-items: center;
    gap: 9px;
}

.carousel-dot {
    width: 10px;
    height: 10px;
    padding: 17px 7px;
    box-sizing: content-box;
    background-clip: content-box;
    border: none;
    border-radius: 999px;
    background-color: #D9E2EC;
    transition: transform 180ms cubic-bezier(0.23, 1, 0.32, 1), background-color 180ms ease;
}

.carousel-dot.active {
    transform: scaleX(2.2);
    background-color: var(--red);
}

.carousel-arrows {
    display: flex;
    gap: 9px;
}

.carousel-arrow {
    width: 44px;
    height: 44px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: white;
    color: var(--navy);
    display: flex;
    align-items: center;
    justify-content: center;
    transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1), background-color 160ms ease, color 160ms ease, border-color 160ms ease;
}

.carousel-arrow:hover {
    background: var(--navy);
    color: white;
    border-color: var(--navy);
}
.carousel-arrow:active { transform: scale(0.97); }

/* =========================================
   UPCOMING EVENTS
========================================= */

.upcoming-section {
    scroll-margin-top: 30px;
}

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
.card-link::before { content:""; position:absolute; inset:0; z-index:1; }

.card-link:hover {
    color: var(--red-dark);
}

/* =========================================
   EMPTY AND SEARCH STATES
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

    .navbar-inner {
        padding: 0 25px;
        gap: 20px;
    }

    .nav-links {
        gap: 20px;
    }

    .nav-search {
        width: 180px;
    }

    .featured-info {
        padding: 35px;
    }

    .events-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 850px) {

    .navbar-inner {
        flex-wrap: wrap;
        min-height: 75px;
        padding: 10px 20px;
    }

    .mobile-menu-btn {
        display: flex;
        margin-left: auto;
    }

    .nav-links,
    .nav-actions {
        display: none;
        width: 100%;
    }

    .navbar.menu-open .nav-links,
    .navbar.menu-open .nav-actions {
        display: flex;
    }

    .nav-links {
        flex-direction: column;
        align-items: stretch;
        gap: 0;
        order: 3;
        margin: 0;
    }

    .nav-link {
        padding: 13px 0;
    }

    .nav-link.active::after {
        width: 35px;
    }

    .nav-actions {
        order: 4;
        flex-wrap: wrap;
        padding: 8px 0 12px;
    }

    .nav-search {
        flex: 1;
        min-width: 180px;
    }

    .nav-search input {
        font-size: 16px;
    }

    .featured-card {
        grid-template-columns: 1fr;
    }

    .featured-image {
        min-height: 270px;
        height: 270px;
        grid-row: 1;
    }

    .featured-info {
        padding: 32px;
    }

    .footer-inner {
        gap: 30px;
    }
}

@media (max-width: 600px) {

    .hero-intro-inner {
        padding: 48px 20px;
    }

    .hero-intro h1 {
        letter-spacing: -.8px;
    }

    .hero-stats {
        flex-wrap: wrap;
        gap: 12px;
    }

    .main-container {
        padding: 38px 18px 65px;
    }

    .section-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .featured-section {
        margin-bottom: 55px;
    }

    .featured-info {
        padding: 25px;
    }

    .featured-info h3 {
        font-size: 26px;
    }

    .featured-image {
        height: 230px;
        min-height: 230px;
    }

    .events-grid {
        grid-template-columns: 1fr;
        gap: 20px;
    }

    .event-image {
        height: 220px;
    }

    .event-content h3 {
        min-height: auto;
    }

    .cta-banner {
        flex-direction: column;
        align-items: flex-start;
        padding: 30px 25px;
        margin-top: 55px;
    }

    .footer-inner {
        grid-template-columns: 1fr 1fr;
        gap: 35px 20px;
    }

    .footer-brand {
        grid-column: 1 / -1;
    }

    .footer-bottom-inner {
        flex-direction: column;
        align-items: flex-start;
    }
}

@media (prefers-reduced-motion: reduce) {
    *,
    *::before,
    *::after {
        scroll-behavior: auto !important;
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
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

        <a href="homelogin.php" class="logo">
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

            <a href="homelogin.php" class="nav-link active">
                HOME
            </a>

            <a href="event.php" class="nav-link">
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

                    <button
                        type="button"
                        class="nav-notification"
                        title="Notifications"
                        onclick="toggleNotificationMenu()"
                        aria-label="Notifications"
                    >
                        <i class="fa-regular fa-bell"></i>
                        <?php if (!empty($past_surveys)): ?>
                            <span class="notification-badge"></span>
                        <?php endif; ?>
                    </button>

                    <div class="notification-dropdown" id="notificationDropdown">

                        <div class="notification-header">
                            Notifications
                        </div>

                        <?php if (!empty($past_surveys)): ?>

                            <?php foreach ($past_surveys as $survey): ?>
                                <a href="eventsurvey.php?event_id=<?php echo (int)$survey['id']; ?>" class="notification-item">
                                    <div class="title">How was the event?</div>
                                    <div>Please take a quick survey for <strong><?php echo e($survey['title']); ?></strong></div>
                                </a>
                            <?php endforeach; ?>

                        <?php else: ?>

                            <div class="notification-item" style="cursor: default; color: var(--muted);">
                                No new notifications.
                            </div>

                        <?php endif; ?>

                    </div>

                </div>

                <!-- ACCOUNT BUTTON -->
                <a href="profile.php" class="login-btn">
                    <i class="fa-regular fa-user"></i>
                    Account
                </a>

            <?php else: ?>

                <!-- LOGIN BUTTON -->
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
            YOUR NEXT EXPERIENCE AWAITS
        </div>

        <h1>
            Find Your Next <span>Unforgettable</span> Event.
        </h1>

        <p>
            Discover concerts, live performances, sports events, and
            exciting experiences—all in one place with ANTICKETS.
        </p>

        <div class="hero-stats">

            <span>
                <i class="fa-solid fa-ticket"></i>
                <?php echo number_format($total_events); ?> Upcoming Events
            </span>

            <span class="separator"></span>

            <span>
                <i class="fa-solid fa-calendar-check"></i>
                Explore What's Next
            </span>

        </div>

    </div>

</section>

<!-- =========================================
     MAIN
========================================= -->

<main class="main-container">

    <!-- FEATURED EVENTS -->

    <section class="featured-section">

        <div class="section-header">

            <div>

                <span class="section-overline">
                    HANDPICKED FOR YOU
                </span>

                <h2 class="section-title">
                    Featured Events
                </h2>

                <p class="section-description">
                    Explore the events taking center stage.
                </p>

            </div>

            <a href="event.php" class="section-link">

                Explore All Events

                <i class="fa-solid fa-arrow-right"></i>

            </a>

        </div>

        <div class="featured-carousel">

            <div
                class="featured-slider"
                id="featuredSlider"
                aria-label="Featured events"
            >

                <?php if (!empty($featured)): ?>

                    <?php foreach ($featured as $event): ?>

                        <?php 
                            $image = event_image($event);
                            $title = get_event_title($event);
                            $artist = $event["artist"] ?? $event["artist_team"] ?? "";
                        ?>

                        <article class="featured-card">

                            <div class="featured-info">

                                <span class="featured-label">

                                    <i class="fa-solid fa-star"></i>

                                    Featured Event

                                </span>

                                <h3>
                                    <?php echo e($title); ?>
                                </h3>

                                <?php if (!empty($event["description"])): ?>

                                    <p class="featured-description">
                                        <?php echo e($event["description"]); ?>
                                    </p>

                                <?php endif; ?>

                                <div class="featured-meta">

                                    <span>

                                        <i class="fa-regular fa-calendar"></i>

                                        <?php echo e(event_date_label($event)); ?>

                                    </span>

                                    <?php if (!empty($event["venue"])): ?>

                                        <span>

                                            <i class="fa-solid fa-location-dot"></i>

                                            <?php echo e($event["venue"]); ?>

                                        </span>

                                    <?php endif; ?>

                                    <?php if (!empty($artist)): ?>

                                        <span>

                                            <i class="fa-solid fa-microphone"></i>

                                            <?php echo e($artist); ?>

                                        </span>

                                    <?php endif; ?>

                                </div>

                                <a
                                    href="eventdetails.php?id=<?php echo (int)$event["id"]; ?>"
                                    class="primary-btn"
                                >

                                    View Event Details

                                    <i class="fa-solid fa-arrow-right"></i>

                                </a>

                            </div>

                            <a class="featured-image" href="eventdetails.php?id=<?php echo (int)$event["id"]; ?>" aria-label="View event details">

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

                            </a>

                        </article>

                    <?php endforeach; ?>

                <?php else: ?>

                    <article class="featured-card">

                        <div class="featured-info">

                            <span class="featured-label">
                                Coming Soon
                            </span>

                            <h3>More Events Are on the Way</h3>

                            <p class="featured-description">
                                Stay tuned for upcoming experiences
                                and exciting announcements.
                            </p>

                            <a href="event.php" class="primary-btn">

                                Browse Events

                                <i class="fa-solid fa-arrow-right"></i>

                            </a>

                        </div>

                        <div class="featured-image">

                            <div class="image-placeholder">

                                <i class="fa-solid fa-ticket"></i>

                                <span>ANTICKETS</span>

                            </div>

                        </div>

                    </article>

                <?php endif; ?>

            </div>

            <?php if (count($featured) > 1): ?>

                <div class="carousel-controls">

                    <div class="carousel-progress" id="carouselDots">

                        <?php foreach ($featured as $index => $event): ?>

                            <button
                                type="button"
                                class="carousel-dot <?php echo $index === 0 ? "active" : ""; ?>"
                                data-index="<?php echo $index; ?>"
                                aria-label="Go to featured event <?php echo $index + 1; ?>"
                                aria-current="<?php echo $index === 0 ? "true" : "false"; ?>"
                            ></button>

                        <?php endforeach; ?>

                    </div>

                    <div class="carousel-arrows">

                        <button
                            type="button"
                            class="carousel-arrow"
                            id="prevSlide"
                            aria-label="Previous featured event"
                        >

                            <i class="fa-solid fa-arrow-left"></i>

                        </button>

                        <button
                            type="button"
                            class="carousel-arrow"
                            id="nextSlide"
                            aria-label="Next featured event"
                        >

                            <i class="fa-solid fa-arrow-right"></i>

                        </button>

                    </div>

                </div>

            <?php endif; ?>

        </div>

    </section>

    <!-- =========================================
         UPCOMING EVENTS
    ========================================= -->

    <section class="upcoming-section" id="upcomingEvents">

        <div class="section-header">

            <div>

                <span class="section-overline">
                    DON'T MISS OUT
                </span>

                <h2 class="section-title">
                    Upcoming Events
                </h2>

                <p class="section-description">
                    Browse what's happening next and plan your experience.
                </p>

            </div>

            <a href="event.php" class="section-link">

                View All Events

                <i class="fa-solid fa-arrow-right"></i>

            </a>

        </div>

        <div class="events-grid" id="eventsGrid">

            <?php if (!empty($events)): ?>

                <?php foreach ($events as $event): ?>

                    <?php 
                        $image = event_image($event); 
                        $title = get_event_title($event);
                        $artist = $event["artist"] ?? $event["artist_team"] ?? "";
                    ?>

                    <article
                        class="event-card"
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
                                    href="eventdetails.php?id=<?php echo (int)$event["id"]; ?>"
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

                    <h3>No Upcoming Events Yet</h3>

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

    </section>

    <!-- =========================================
         CTA BANNER
    ========================================= -->

    <section class="cta-banner">

        <div class="cta-content">

            <span>ANTICKETS EXPERIENCE</span>

            <h2>Ready for Your Next Event?</h2>

            <p>
                Browse all available upcoming shows, concerts, and sports events.
            </p>

        </div>

        <a href="event.php" class="cta-btn">

            Explore All Events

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

            <a href="homelogin.php">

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

            <a href="homelogin.php">
                Home
            </a>

            <a href="event.php">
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

            <a href="profile.php">
                My Account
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
   MOBILE NAVIGATION & DROPDOWN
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
   FEATURED CAROUSEL
========================================= */

const slider = document.getElementById("featuredSlider");

const carouselDots = Array.from(
    document.querySelectorAll(".carousel-dot")
);

const featuredCards = Array.from(
    slider ? slider.querySelectorAll(".featured-card") : []
);

let activeSlide = 0;

function goToSlide(index) {

    const count = featuredCards.length;

    if (count === 0 || !slider) {
        return;
    }

    activeSlide = ((index % count) + count) % count;

    slider.scrollTo({
        left: featuredCards[activeSlide].offsetLeft
            - featuredCards[0].offsetLeft,
        behavior: "smooth"
    });

    updateDots();

}

function updateDots() {

    carouselDots.forEach(function(dot, index) {

        const isActive = index === activeSlide;

        dot.classList.toggle("active", isActive);

        dot.setAttribute(
            "aria-current",
            isActive ? "true" : "false"
        );

    });

}

const prevSlide = document.getElementById("prevSlide");
const nextSlide = document.getElementById("nextSlide");

if (prevSlide) {

    prevSlide.addEventListener("click", function() {
        goToSlide(activeSlide - 1);
    });

}

if (nextSlide) {

    nextSlide.addEventListener("click", function() {
        goToSlide(activeSlide + 1);
    });

}

carouselDots.forEach(function(dot) {

    dot.addEventListener("click", function() {

        goToSlide(Number(this.dataset.index));

    });

});

let scrollFrame = null;

if (slider) {
    slider.addEventListener("scroll", function() {

        if (scrollFrame !== null) {
            cancelAnimationFrame(scrollFrame);
        }

        scrollFrame = requestAnimationFrame(function() {

            if (featuredCards.length === 0) {
                return;
            }

            const firstOffset = featuredCards[0].offsetLeft;
            const relativeScroll = slider.scrollLeft;

            let closestIndex = 0;
            let closestDistance = Infinity;

            featuredCards.forEach(function(card, index) {

                const distance = Math.abs(
                    card.offsetLeft - firstOffset - relativeScroll
                );

                if (distance < closestDistance) {
                    closestDistance = distance;
                    closestIndex = index;
                }

            });

            activeSlide = closestIndex;
            updateDots();

        });

    });
}

/* =========================================
   LIVE EVENT SEARCH
========================================= */

const searchInput = document.getElementById("topNavSearch");
const eventCards = Array.from(
    document.querySelectorAll("#eventsGrid .event-card")
);

const noSearchResults = document.getElementById("noSearchResults");
const upcomingEvents = document.getElementById("upcomingEvents");

function filterEvents() {

    if (!searchInput) return;

    const query = searchInput.value
        .toLowerCase()
        .trim();

    let visibleCount = 0;

    eventCards.forEach(function(card) {

        const searchableText = card.dataset.search || "";

        const matches = searchableText.includes(query);

        card.style.display = matches ? "" : "none";

        if (matches) {
            visibleCount++;
        }

    });

    if (noSearchResults) {
        noSearchResults.style.display =
            query !== "" && visibleCount === 0 && eventCards.length > 0
                ? "block"
                : "none";
    }

}

if (searchInput) {
    searchInput.addEventListener("input", filterEvents);

    searchInput.addEventListener("keydown", function(event) {

        if (event.key === "Enter") {

            event.preventDefault();

            filterEvents();

            if (upcomingEvents) {
                upcomingEvents.scrollIntoView({
                    behavior: "smooth",
                    block: "start"
                });
            }

            if (navbar && navbar.classList.contains("menu-open")) {
                mobileMenuBtn.click();
            }

        }

    });
}

</script>

</body>
</html>

<?php
ob_end_flush();
?>