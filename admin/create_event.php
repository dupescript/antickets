<?php
ob_start();
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();
date_default_timezone_set("Asia/Manila");

/* =========================================
   DATABASE CONNECTION
========================================= */

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/ticket_tiers.php';
$conn = antickets_db_connect();

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$message = "";
$message_type = "";

/* =========================================
   DATABASE TABLES
========================================= */

$conn->query("
    CREATE TABLE IF NOT EXISTS events (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        category VARCHAR(100),
        event_date VARCHAR(50),
        event_time VARCHAR(50),
        venue VARCHAR(255),
        artist VARCHAR(255),
        description TEXT NULL,
        ticket_category VARCHAR(100),
        capacity INT DEFAULT 0,
        price DECIMAL(10,2) DEFAULT 0,
        image VARCHAR(255),
        status VARCHAR(50) DEFAULT 'AVAILABLE'
    )
");

$required_columns = [
    "category" => "VARCHAR(100)",
    "event_date" => "VARCHAR(50)",
    "event_time" => "VARCHAR(50)",
    "venue" => "VARCHAR(255)",
    "artist" => "VARCHAR(255)",
    "description" => "TEXT NULL",
    "ticket_category" => "VARCHAR(100)",
    "capacity" => "INT DEFAULT 0",
    "price" => "DECIMAL(10,2) DEFAULT 0",
    "image" => "VARCHAR(255)",
    "status" => "VARCHAR(50) DEFAULT 'AVAILABLE'"
];

foreach ($required_columns as $column => $definition) {
    $check = $conn->query("SHOW COLUMNS FROM events LIKE '$column'");

    if ($check && $check->num_rows === 0) {
        $conn->query("ALTER TABLE events ADD COLUMN $column $definition");
    }
}

$conn->query("
    CREATE TABLE IF NOT EXISTS ticket_types (
        id INT AUTO_INCREMENT PRIMARY KEY,
        event_id INT NOT NULL,
        ticket_name VARCHAR(100) NOT NULL,
        total_quantity INT NOT NULL DEFAULT 0,
        available_quantity INT NOT NULL DEFAULT 0,
        sold_quantity INT NOT NULL DEFAULT 0,
        price DECIMAL(10,2) NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'Available'
    )
");

/* =========================================
   CSRF TOKEN
========================================= */

if (empty($_SESSION["create_event_csrf"])) {
    $_SESSION["create_event_csrf"] = bin2hex(random_bytes(32));
}

/* =========================================
   FORM VALUES
========================================= */

$fields = [
    "event_name" => "",
    "category" => "",
    "event_date" => "",
    "event_time" => "",
    "venue" => "",
    "artist" => "",
    "description" => "",
    "ticket_category" => "",
    "capacity" => "",
    "price" => ""
];

foreach ($fields as $key => $default) {
    if (isset($_POST[$key]) && is_string($_POST[$key])) {
        $fields[$key] = trim($_POST[$key]);
    }
}

/* =========================================
   SAVE EVENT
========================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrf = $_POST["csrf_token"] ?? "";

    $event_name = $fields["event_name"];
    $category = $fields["category"];
    $event_date = $fields["event_date"];
    $event_time = $fields["event_time"];
    $venue = $fields["venue"];
    $artist = $fields["artist"];
    $description = $fields["description"];
    $ticket_category = $fields["ticket_category"];

    $capacity = filter_var(
        $fields["capacity"],
        FILTER_VALIDATE_INT
    );

    $price = filter_var(
        $fields["price"],
        FILTER_VALIDATE_FLOAT
    );

    $allowed_categories = ["Musical", "Sports"];
    $canonical_ticket = in_array($category, $allowed_categories, true)
        ? antickets_normalize_tier($ticket_category, $category)
        : null;
    if ($canonical_ticket !== null) {
        $ticket_category = $canonical_ticket;
    }

    if (
        !is_string($csrf) ||
        !hash_equals($_SESSION["create_event_csrf"], $csrf)
    ) {
        $message = "Invalid request. Please refresh the page.";
        $message_type = "error";

    } elseif ($event_name === "") {

        $message = "Please enter the event name.";
        $message_type = "error";

    } elseif (!in_array($category, $allowed_categories, true)) {

        $message = "Please select a valid event category.";
        $message_type = "error";

    } elseif (
        $event_date === "" ||
        $event_time === "" ||
        $venue === ""
    ) {

        $message = "Please complete the event date, time, and venue.";
        $message_type = "error";

    } elseif (mb_strlen($description) > 10000) {

        $message = "Event description must not exceed 10,000 characters.";
        $message_type = "error";

    } elseif ($canonical_ticket === null) {

        $valid_for_category = implode(", ", antickets_tier_names($category));
        $message = "Please select a valid seat-map ticket tier for {$category} ({$valid_for_category}).";
        $message_type = "error";

    } elseif ($capacity === false || $capacity <= 0) {

        $message = "Ticket capacity must be greater than zero.";
        $message_type = "error";

    } elseif (
        $price === false ||
        !is_finite($price) ||
        $price < 0
    ) {

        $message = "Please enter a valid ticket price.";
        $message_type = "error";

    } else {

        $image_name = "";
        $uploaded_path = "";
        $upload_valid = true;

        /* IMAGE VALIDATION */

        if (
            isset($_FILES["event_image"]) &&
            $_FILES["event_image"]["error"] !== UPLOAD_ERR_NO_FILE
        ) {

            $file = $_FILES["event_image"];

            if ($file["error"] !== UPLOAD_ERR_OK) {

                $message = "The image could not be uploaded.";
                $message_type = "error";
                $upload_valid = false;

            } elseif ($file["size"] > 5 * 1024 * 1024) {

                $message = "Image must be smaller than 5 MB.";
                $message_type = "error";
                $upload_valid = false;

            } else {

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file["tmp_name"]);

                $allowed_mimes = [
                    "image/jpeg" => "jpg",
                    "image/png" => "png",
                    "image/webp" => "webp"
                ];

                if (!isset($allowed_mimes[$mime])) {

                    $message = "Only JPG, PNG, and WEBP images are allowed.";
                    $message_type = "error";
                    $upload_valid = false;

                } else {

                    $upload_dir = __DIR__ . "/../uploads/";

                    if (
                        !is_dir($upload_dir) &&
                        !mkdir($upload_dir, 0755, true)
                    ) {

                        $message = "Unable to create the uploads folder.";
                        $message_type = "error";
                        $upload_valid = false;

                    } else {

                        $image_name =
                            bin2hex(random_bytes(16)) .
                            "." .
                            $allowed_mimes[$mime];

                        $uploaded_path = $upload_dir . $image_name;

                        if (!move_uploaded_file(
                            $file["tmp_name"],
                            $uploaded_path
                        )) {

                            $message = "Unable to save the uploaded image.";
                            $message_type = "error";
                            $upload_valid = false;
                        }
                    }
                }
            }
        }

        /* DATABASE TRANSACTION */

        if ($upload_valid) {

            try {

                $conn->begin_transaction();

                $stmt = $conn->prepare("
                    INSERT INTO events (
                        title,
                        category,
                        event_date,
                        event_time,
                        venue,
                        artist,
                        description,
                        ticket_category,
                        capacity,
                        price,
                        image,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'AVAILABLE')
                ");

                $stmt->bind_param(
                    "ssssssssids",
                    $event_name,
                    $category,
                    $event_date,
                    $event_time,
                    $venue,
                    $artist,
                    $description,
                    $ticket_category,
                    $capacity,
                    $price,
                    $image_name
                );

                if (!$stmt->execute()) {
                    throw new Exception("Unable to insert event.");
                }

                $new_event_id = $conn->insert_id;
                $stmt->close();

                /* CREATE TICKET INVENTORY */

                $ticket_stmt = $conn->prepare("
                    INSERT INTO ticket_types (
                        event_id,
                        ticket_name,
                        total_quantity,
                        available_quantity,
                        sold_quantity,
                        price,
                        status
                    )
                    VALUES (?, ?, ?, ?, 0, ?, 'Available')
                ");

                $ticket_stmt->bind_param(
                    "isiid",
                    $new_event_id,
                    $ticket_category,
                    $capacity,
                    $capacity,
                    $price
                );

                if (!$ticket_stmt->execute()) {
                    throw new Exception("Unable to create ticket inventory.");
                }

                $ticket_stmt->close();
                $conn->commit();

                header("Location: eventmanagement.php");
                exit;

            } catch (Throwable $error) {

                $conn->rollback();

                if (
                    $uploaded_path !== "" &&
                    file_exists($uploaded_path)
                ) {
                    unlink($uploaded_path);
                }

                error_log(
                    "Create event error: " . $error->getMessage()
                );

                $message = "Unable to save event. Please check your database configuration.";
                $message_type = "error";
            }
        }
    }
}

/* =========================================
   VENUE SUGGESTIONS
========================================= */

$venues = [];

try {
    $result = $conn->query("
        SELECT DISTINCT venue
        FROM events
        WHERE venue IS NOT NULL
          AND venue != ''
        ORDER BY venue
    ");

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $venues[] = $row["venue"];
        }
    }

} catch (Throwable $error) {
    error_log("Venue lookup error: " . $error->getMessage());
}

/* =========================================
   RECENT ORDER NOTIFICATIONS
========================================= */

$recent_orders = [];

try {
    $result = $conn->query("
        SELECT
            o.event_id,
            o.created_at,
            e.title AS event_title
        FROM orders o
        LEFT JOIN events e
            ON o.event_id = e.id
        ORDER BY o.created_at DESC
        LIMIT 5
    ");

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $recent_orders[] = $row;
        }
    }

} catch (Throwable $error) {
    $recent_orders = [];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Create Event | ANTICKETS</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Lora:wght@500;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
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
    font-family: "DM Sans", sans-serif;
    background: var(--background);
    color: var(--navy);
}

a {
    text-decoration: none;
}

button,
input,
select,
textarea {
    font-family: inherit;
}

button {
    cursor: pointer;
}

button:focus-visible,
a:focus-visible,
input:focus-visible,
select:focus-visible,
textarea:focus-visible {
    outline: 3px solid var(--yellow);
    outline-offset: 2px;
}

/* SIDEBAR */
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
    border-bottom: 1px solid rgba(255,255,255,.12);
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

/* MAIN LAYOUT */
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
    position: sticky;
    top: 0;
    z-index: 90;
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
    font-size: 15px;
    font-weight: 700;
    color: var(--brown);
}

.topbar-right {
    display: flex;
    align-items: center;
    gap: 20px;
}

/* TOPBAR BUTTONS */
.dropdown-wrapper {
    position: relative;
}

.notification {
    width: 42px;
    height: 42px;
    position: relative;
    border: none;
    border-radius: 10px;
    background: transparent;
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

/* DROPDOWN MENUS */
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
    padding: 18px 20px;
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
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
    align-items: flex-start;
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
    border-radius: 9px;
    background: #FFE9D6;
    color: var(--red);
    display: flex;
    align-items: center;
    justify-content: center;
}

.notification-item-content strong {
    display: block;
    font-size: 12px;
    margin-bottom: 5px;
}

.notification-item-content p {
    font-size: 12px;
    color: #627D98;
    margin-bottom: 5px;
    line-height: 1.5;
}

.notification-item-content small {
    font-size: 11px;
    color: var(--blue);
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

/* PAGE HEADER */
.content {
    padding: 35px;
    max-width: 1500px;
    margin: auto;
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

.back-btn:hover {
    background: #E8EFF6;
}

/* FORM CARD */
.form-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    box-shadow: 0 3px 10px rgba(58,31,22,.04);
    padding: 30px;
    margin-bottom: 25px;
}

.section-heading {
    display: flex;
    align-items: center;
    gap: 13px;
    padding-bottom: 20px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 25px;
}

.section-icon {
    width: 45px;
    height: 45px;
    min-width: 45px;
    border-radius: 11px;
    background: var(--red);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}

.section-icon.blue {
    background: var(--blue);
}

.section-icon.yellow {
    background: #F4F7FA;
    color: #E67400;
}

.section-heading h2 {
    font-family: "Lora", serif;
    font-size: 20px;
    margin-bottom: 5px;
}

.section-heading p {
    font-size: 12px;
    color: var(--muted);
}

/* FORM FIELDS */
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group:last-child {
    margin-bottom: 0;
}

.form-label {
    display: block;
    margin-bottom: 9px;
    color: var(--brown);
    font-size: 13px;
    font-weight: 700;
}

.form-label .required {
    color: var(--red);
}

.form-input,
.form-select {
    width: 100%;
    min-height: 47px;
    padding: 0 14px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: #F4F7FA;
    color: var(--navy);
    font-size: 14px;
    outline: none;
    transition: border-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.form-input:focus,
.form-select:focus {
    border-color: var(--red);
    background: white;
}

.form-input::placeholder {
    color: #627D98;
}

.form-select {
    cursor: pointer;
}

.form-select.empty {
    color: #94A3B8;
}

.form-select option {
    color: var(--navy);
}

.form-hint {
    margin-top: 8px;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.5;
}

/* EVENT DESCRIPTION */
.description-group {
    grid-column: 1 / -1;
}

.form-textarea {
    width: 100%;
    min-height: 160px;
    padding: 16px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: #F4F7FA;
    color: var(--navy);
    font-size: 14px;
    line-height: 1.8;
    resize: vertical;
    outline: none;
    transition: border-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), box-shadow 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.form-textarea:focus {
    border-color: var(--red);
    background: white;
    box-shadow: 0 0 0 3px rgba(179,30,43,.08);
}

.form-textarea::placeholder {
    color: #627D98;
}

.description-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 10px;
}

.description-footer .form-hint {
    margin-top: 0;
}

.character-counter {
    color: var(--muted);
    font-size: 11px;
    font-weight: 600;
}

/* TICKET AND IMAGE GRID */
.details-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 25px;
}

.details-grid .form-card {
    margin-bottom: 0;
}

/* TICKET PREVIEW */
.ticket-summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 17px;
    background: #F4F7FA;
    border: 1px solid var(--border);
    border-radius: 10px;
    margin-top: 22px;
}

.ticket-summary-label {
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 6px;
}

.ticket-summary-value {
    font-family: "Lora", serif;
    font-size: 18px;
    font-weight: 700;
}

.ticket-summary-icon {
    width: 43px;
    height: 43px;
    border-radius: 10px;
    background: #FFE9D6;
    color: var(--red);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 19px;
}

.ticket-note {
    font-size: 12px;
    color: var(--muted);
    line-height: 1.6;
    margin-top: 14px;
}

/* IMAGE UPLOAD */
.image-upload-box {
    position: relative;
    width: 100%;
    min-height: 250px;
    border: 2px dashed var(--tan);
    border-radius: 12px;
    background: #F4F7FA;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
}

.image-upload-content {
    padding: 30px;
    position: relative;
    z-index: 1;
}

.upload-icon {
    width: 60px;
    height: 60px;
    margin: 0 auto 16px;
    border-radius: 15px;
    background: var(--cream);
    color: var(--red);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
}

.image-upload-content h3 {
    font-family: "Lora", serif;
    font-size: 17px;
    margin-bottom: 8px;
}

.image-upload-content p {
    color: var(--muted);
    font-size: 12px;
    margin-bottom: 18px;
}

.upload-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 11px 17px;
    border-radius: 9px;
    background: var(--brown);
    color: white;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}

.upload-btn:hover {
    background: var(--red);
}

.image-upload-box.has-image {
    border-style: solid;
}

.image-preview {
    display: none;
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.image-upload-box.has-image .image-preview {
    display: block;
}

.image-upload-box.has-image .image-upload-content {
    background: rgba(255,255,255,.94);
    border-radius: 12px;
    padding: 16px;
}

.image-upload-box.has-image .upload-icon,
.image-upload-box.has-image .image-upload-content h3,
.image-upload-box.has-image .image-upload-content p {
    display: none;
}

.file-name {
    margin-top: 12px;
    font-size: 12px;
    color: var(--muted);
    overflow-wrap: anywhere;
}

.file-input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
    overflow: hidden;
}

/* ACTION BAR */
.action-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-top: 25px;
    padding: 23px 27px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 14px;
}

.action-bar p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.6;
}

.action-buttons {
    display: flex;
    align-items: center;
    gap: 12px;
}

.btn-cancel {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    min-height: 45px;
    padding: 0 20px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: white;
    color: var(--brown);
    font-size: 14px;
    font-weight: 700;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.btn-cancel:hover {
    background: #E8EFF6;
}

.btn-cancel:active {
    transform: scale(0.97);
}

.btn-save {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    min-height: 45px;
    padding: 0 25px;
    border: none;
    border-radius: 9px;
    background: var(--red);
    color: white;
    font-size: 14px;
    font-weight: 700;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.btn-save:hover {
    background: #E67400;
}

.btn-save:active {
    transform: scale(0.97);
}

.btn-save:disabled {
    opacity: .6;
    cursor: wait;
}

/* ALERT */
.alert-box {
    padding: 15px 18px;
    border-radius: 10px;
    margin-bottom: 22px;
    font-size: 13px;
    font-weight: 600;
}

.alert-box.error {
    background: #FFE9D6;
    color: #E67400;
}

.alert-box.success {
    background: #E1F1E1;
    color: #276331;
}

/* RESPONSIVE */
@media (max-width: 1150px) {
    .details-grid {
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

    .form-grid {
        grid-template-columns: 1fr;
        gap: 0;
    }

    .description-group {
        grid-column: auto;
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

    .form-card {
        padding: 20px;
    }

    .form-input,
    .form-select,
    .form-textarea {
        font-size: 16px;
    }

    .action-bar {
        flex-direction: column;
        align-items: stretch;
    }

    .action-buttons {
        flex-direction: column;
    }

    .btn-save,
    .btn-cancel,
    .back-btn {
        width: 100%;
        justify-content: center;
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

<!-- SIDEBAR -->
<aside class="sidebar" id="sidebar">

    <div class="sidebar-logo">
        <img src="../assets/images/antickets_logo.png" alt="ANTICKETS Logo" width="150" height="45">
    </div>

    <a href="adminaccount.php"
       class="admin-profile"
       title="Admin Profile"
       style="text-decoration:none;color:inherit;">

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

        <a href="adminaccount.php">
            <i class="fa-solid fa-gear"></i>
            <span>Account</span>
        </a>

    </nav>
</aside>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<!-- MAIN -->
<div class="main">

    <!-- TOPBAR -->
    <header class="topbar">

        <div class="topbar-left">
            <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Toggle navigation" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="topbar-title">
                Event Management / Create Event
            </div>
        </div>

        <div class="topbar-right">
            <?php if (file_exists(__DIR__ . '/admin_topbar.php')) {
                include __DIR__ . '/admin_topbar.php';
            } else { ?>
                <a href="eventmanagement.php?open=notif" class="notification"
                   title="Notifications" aria-label="Notifications">
                    <i class="fa-solid fa-bell"></i>
                </a>
                <a href="adminaccount.php" class="topbar-admin">
                    <span class="topbar-avatar">
                        <i class="fa-solid fa-user"></i>
                    </span>
                    <span>Admin</span>
                </a>
            <?php } ?>
        </div>

    </header>

    <!-- CONTENT -->
    <main class="content">

        <!-- PAGE HEADER -->
        <section class="page-heading">

            <div>
                <div class="page-label">
                    EVENT MANAGEMENT
                </div>

                <h1>Create New Event</h1>

                <p>
                    Set up your event details, description,
                    ticket information, and promotional image.
                </p>
            </div>

            <a href="eventmanagement.php" class="back-btn">
                <i class="fa-solid fa-arrow-left"></i>
                Back to Events
            </a>

        </section>

        <!-- ERROR MESSAGE -->
        <?php if ($message !== ""): ?>
            <div class="alert-box <?php echo e($message_type); ?>">
                <i class="fa-solid fa-circle-exclamation"></i>
                <?php echo e($message); ?>
            </div>
        <?php endif; ?>

        <!-- CREATE EVENT FORM -->
        <form
            id="createEventForm"
            method="POST"
            action="create_event.php"
            enctype="multipart/form-data"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e($_SESSION["create_event_csrf"]); ?>"
            >

            <!-- BASIC INFORMATION -->
            <section class="form-card">

                <div class="section-heading">

                    <div class="section-icon">
                        <i class="fa-regular fa-calendar-days"></i>
                    </div>

                    <div>
                        <h2>Basic Information</h2>
                        <p>Enter the essential details about your event.</p>
                    </div>

                </div>

                <div class="form-grid">

                    <!-- EVENT NAME -->
                    <div class="form-group">

                        <label class="form-label" for="event_name">
                            Event Name
                            <span class="required">*</span>
                        </label>

                        <input
                            type="text"
                            id="event_name"
                            name="event_name"
                            class="form-input"
                            placeholder="e.g. ANTICKETS Music Festival"
                            value="<?php echo e($fields["event_name"]); ?>"
                            maxlength="255"
                            required
                        >

                    </div>

                    <!-- CATEGORY -->
                    <div class="form-group">

                        <label class="form-label" for="category">
                            Event Category
                            <span class="required">*</span>
                        </label>

                        <select
                            id="category"
                            name="category"
                            class="form-select"
                            required
                        >

                            <option value="">Select category</option>

                            <option
                                value="Musical"
                                <?php echo $fields["category"] === "Musical" ? "selected" : ""; ?>
                            >
                                Musical
                            </option>

                            <option
                                value="Sports"
                                <?php echo $fields["category"] === "Sports" ? "selected" : ""; ?>
                            >
                                Sports
                            </option>

                        </select>

                    </div>

                    <!-- DATE -->
                    <div class="form-group">

                        <label class="form-label" for="event_date">
                            Event Date
                            <span class="required">*</span>
                        </label>

                        <input
                            type="date"
                            id="event_date"
                            name="event_date"
                            class="form-input"
                            value="<?php echo e($fields["event_date"]); ?>"
                            required
                        >

                    </div>

                    <!-- TIME -->
                    <div class="form-group">

                        <label class="form-label" for="event_time">
                            Event Time
                            <span class="required">*</span>
                        </label>

                        <input
                            type="time"
                            id="event_time"
                            name="event_time"
                            class="form-input"
                            value="<?php echo e($fields["event_time"]); ?>"
                            required
                        >

                    </div>

                    <!-- VENUE -->
                    <div class="form-group">

                        <label class="form-label" for="venue">
                            Event Venue
                            <span class="required">*</span>
                        </label>

                        <input
                            type="text"
                            id="venue"
                            name="venue"
                            list="venueList"
                            class="form-input"
                            placeholder="Enter or select a venue"
                            value="<?php echo e($fields["venue"]); ?>"
                            maxlength="255"
                            required
                        >

                        <datalist id="venueList">
                            <?php foreach ($venues as $venue): ?>
                                <option value="<?php echo e($venue); ?>"></option>
                            <?php endforeach; ?>
                        </datalist>

                        <div class="form-hint">
                            Previously used venues will appear as suggestions.
                        </div>

                    </div>

                    <!-- ARTIST -->
                    <div class="form-group">

                        <label class="form-label" for="artist">
                            Event Artist / Team
                        </label>

                        <input
                            type="text"
                            id="artist"
                            name="artist"
                            class="form-input"
                            placeholder="Enter artist, performer, or team"
                            value="<?php echo e($fields["artist"]); ?>"
                            maxlength="255"
                        >

                    </div>

                    <!-- EVENT DESCRIPTION -->
                    <div class="form-group description-group">

                        <label class="form-label" for="description">
                            Event Description
                        </label>

                        <textarea
                            id="description"
                            name="description"
                            class="form-textarea"
                            placeholder="Describe your event, featured performers, highlights, and what attendees can expect..."
                            maxlength="10000"
                            rows="6"
                        ><?php echo e($fields["description"]); ?></textarea>

                        <div class="description-footer">

                            <span class="form-hint">
                                <i class="fa-solid fa-circle-info"></i>
                                This description will appear in the event details.
                            </span>

                            <span class="character-counter">
                                <span id="descriptionCount">0</span> / 10000
                            </span>

                        </div>

                    </div>

                </div>

            </section>

            <!-- TICKET AND IMAGE -->
            <div class="details-grid">

                <!-- TICKET DETAILS -->
                <section class="form-card">

                    <div class="section-heading">

                        <div class="section-icon blue">
                            <i class="fa-solid fa-ticket"></i>
                        </div>

                        <div>
                            <h2>Ticket Information</h2>
                            <p>Configure the ticket category and pricing.</p>
                        </div>

                    </div>

                    <!-- TICKET CATEGORY -->
                    <div class="form-group">

                        <label class="form-label" for="ticket_category">
                            Ticket Category / Section Name
                            <span class="required">*</span>
                        </label>

                        <input
                            type="text"
                            name="ticket_category"
                            id="ticket_category"
                            class="form-input"
                            list="ticketCategorySuggestions"
                            placeholder="e.g. SVIP, VIP Floor Standing, Lower Box, Upper Box"
                            value="<?php echo e($fields["ticket_category"]); ?>"
                            required
                        >
                        <datalist id="ticketCategorySuggestions">
                            <?php foreach (antickets_tier_names($fields["category"] !== "" ? $fields["category"] : "Musical") as $tierOpt): ?>
                                <option value="<?php echo e($tierOpt); ?>">
                            <?php endforeach; ?>
                        </datalist>
                        <p class="form-hint" id="ticketTierHint">Choose a tier matching the seat map for the selected category.</p>

                    </div>

                    <!-- CAPACITY -->
                    <div class="form-group">

                        <label class="form-label" for="capacity">
                            Ticket Capacity
                            <span class="required">*</span>
                        </label>

                        <input
                            type="number"
                            id="capacity"
                            name="capacity"
                            class="form-input"
                            min="1"
                            step="1"
                            placeholder="Enter total ticket capacity"
                            value="<?php echo e($fields["capacity"]); ?>"
                            required
                        >

                    </div>

                    <!-- PRICE -->
                    <div class="form-group">

                        <label class="form-label" for="price">
                            Ticket Price (₱)
                            <span class="required">*</span>
                        </label>

                        <input
                            type="number"
                            id="price"
                            name="price"
                            class="form-input"
                            min="0"
                            step="0.01"
                            placeholder="Enter ticket price"
                            value="<?php echo e($fields["price"]); ?>"
                            required
                        >

                    </div>

                    <!-- LIVE TICKET SUMMARY -->
                    <div class="ticket-summary">

                        <div>
                            <div class="ticket-summary-label">
                                Selected Ticket
                            </div>

                            <div class="ticket-summary-value" id="ticketPreviewName">
                                Not selected
                            </div>

                            <div class="form-hint" id="ticketPreviewDetails">
                                Set the category, capacity, and price.
                            </div>
                        </div>

                        <div class="ticket-summary-icon">
                            <i class="fa-solid fa-ticket"></i>
                        </div>

                    </div>

                    <p class="ticket-note">
                        <i class="fa-solid fa-circle-info"></i>
                        Ticket details are automatically added to Ticket Inventory
                        when you save the event.
                    </p>

                </section>

                <!-- IMAGE UPLOAD -->
                <section class="form-card">

                    <div class="section-heading">

                        <div class="section-icon yellow">
                            <i class="fa-regular fa-image"></i>
                        </div>

                        <div>
                            <h2>Event Image</h2>
                            <p>Upload a promotional image for the event.</p>
                        </div>

                    </div>

                    <div class="image-upload-box" id="imageUploadBox">

                        <img
                            id="imagePreview"
                            class="image-preview"
                            alt="Event image preview"
                        >

                        <div class="image-upload-content">

                            <div class="upload-icon">
                                <i class="fa-solid fa-cloud-arrow-up"></i>
                            </div>

                            <h3>Upload Event Poster</h3>

                            <p>
                                JPG, PNG, or WEBP · Maximum 5 MB
                            </p>

                            <label for="event_image" class="upload-btn">
                                <i class="fa-solid fa-upload"></i>
                                Choose Image
                            </label>

                        </div>

                    </div>

                    <input
                        type="file"
                        id="event_image"
                        name="event_image"
                        class="file-input"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >

                    <div class="file-name" id="fileName">
                        No image selected
                    </div>

                </section>

            </div>

            <!-- SAVE ACTIONS -->
            <div class="action-bar">

                <p>
                    <i class="fa-solid fa-circle-info"></i>
                    Saving will create the event, its description,
                    and its initial ticket inventory.
                </p>

                <div class="action-buttons">

                    <a href="eventmanagement.php" class="btn-cancel">
                        <i class="fa-solid fa-xmark"></i>
                        Cancel
                    </a>

                    <button
                        type="submit"
                        class="btn-save"
                        id="saveEventBtn"
                    >
                        <i class="fa-solid fa-floppy-disk"></i>
                        Create Event
                    </button>

                </div>

            </div>

        </form>

    </main>

</div>

<script>
/* SELECT PLACEHOLDER */
document.querySelectorAll(".form-select").forEach(function(select) {

    function updatePlaceholder() {
        select.classList.toggle("empty", select.value === "");
    }

    select.addEventListener("change", updatePlaceholder);
    updatePlaceholder();
});

/* SYNC TIER SUGGESTIONS WITH EVENT CATEGORY */
const categorySelect = document.getElementById("category");
const tierDatalist = document.getElementById("ticketCategorySuggestions");
const tierHint = document.getElementById("ticketTierHint");
const tiersByCategory = {
    "Sports": <?php echo json_encode(antickets_tier_names("Sports"), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
    "Musical": <?php echo json_encode(antickets_tier_names("Musical"), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
};

function syncCategoryTiers() {
    if (!categorySelect || !tierDatalist) return;
    const cat = categorySelect.value === "Sports" ? "Sports" : "Musical";
    const list = tiersByCategory[cat] || tiersByCategory["Musical"];
    tierDatalist.innerHTML = "";
    list.forEach(function(tierName) {
        const opt = document.createElement("option");
        opt.value = tierName;
        tierDatalist.appendChild(opt);
    });
    if (tierHint) {
        tierHint.textContent = "Available " + cat + " seat-map tiers: " + list.join(", ");
    }
}
if (categorySelect) {
    categorySelect.addEventListener("change", syncCategoryTiers);
    syncCategoryTiers();
}

/* LIVE TICKET PREVIEW */
const ticketCategory = document.getElementById("ticket_category");
const capacityInput = document.getElementById("capacity");
const priceInput = document.getElementById("price");

const ticketPreviewName = document.getElementById("ticketPreviewName");
const ticketPreviewDetails = document.getElementById("ticketPreviewDetails");

function updateTicketPreview() {
    const category = ticketCategory.value;
    const capacity = capacityInput.value;
    const price = priceInput.value;

    ticketPreviewName.textContent = category || "Not selected";

    if (category && capacity && price !== "") {

        const formattedPrice = Number(price).toLocaleString("en-PH", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });

        ticketPreviewDetails.textContent =
            Number(capacity).toLocaleString("en-PH") +
            " tickets · ₱" +
            formattedPrice +
            " each";

    } else {
        ticketPreviewDetails.textContent =
            "Set the category, capacity, and price.";
    }
}

ticketCategory.addEventListener("change", updateTicketPreview);
capacityInput.addEventListener("input", updateTicketPreview);
priceInput.addEventListener("input", updateTicketPreview);
updateTicketPreview();

/* DESCRIPTION CHARACTER COUNTER */
const descriptionInput = document.getElementById("description");
const descriptionCount = document.getElementById("descriptionCount");

function updateDescriptionCount() {
    descriptionCount.textContent = descriptionInput.value.length;
}

descriptionInput.addEventListener("input", updateDescriptionCount);
updateDescriptionCount();

/* IMAGE PREVIEW */
const imageInput = document.getElementById("event_image");
const imagePreview = document.getElementById("imagePreview");
const imageUploadBox = document.getElementById("imageUploadBox");
const fileName = document.getElementById("fileName");

let currentImageUrl = null;

imageInput.addEventListener("change", function() {

    const file = this.files[0];

    if (currentImageUrl) {
        URL.revokeObjectURL(currentImageUrl);
        currentImageUrl = null;
    }

    if (!file) {
        imagePreview.removeAttribute("src");
        imageUploadBox.classList.remove("has-image");
        fileName.textContent = "No image selected";
        return;
    }

    const allowedTypes = [
        "image/jpeg",
        "image/png",
        "image/webp"
    ];

    if (!allowedTypes.includes(file.type)) {
        alert("Please choose a JPG, PNG, or WEBP image.");
        this.value = "";
        imagePreview.removeAttribute("src");
        imageUploadBox.classList.remove("has-image");
        fileName.textContent = "No image selected";
        return;
    }

    if (file.size > 5 * 1024 * 1024) {
        alert("Image must be smaller than 5 MB.");
        this.value = "";
        imagePreview.removeAttribute("src");
        imageUploadBox.classList.remove("has-image");
        fileName.textContent = "No image selected";
        return;
    }

    currentImageUrl = URL.createObjectURL(file);

    imagePreview.src = currentImageUrl;
    imageUploadBox.classList.add("has-image");
    fileName.textContent = file.name;
});

/* PREVENT DOUBLE SUBMISSION */
const createEventForm = document.getElementById("createEventForm");
const saveEventBtn = document.getElementById("saveEventBtn");

createEventForm.addEventListener("submit", function() {
    saveEventBtn.disabled = true;
    saveEventBtn.innerHTML =
        '<i class="fa-solid fa-spinner fa-spin"></i> Creating Event...';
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
