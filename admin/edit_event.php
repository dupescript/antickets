<?php
ob_start();
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();
date_default_timezone_set('Asia/Manila');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/ticket_tiers.php';
$conn = antickets_db_connect();

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirectEvent($id, $suffix = '') {
    header("Location: edit_event.php?id=" . (int)$id . $suffix);
    exit;
}

$event_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$event_id || $event_id < 1) {
    header("Location: eventmanagement.php");
    exit;
}

if (empty($_SESSION['edit_event_csrf'])) {
    $_SESSION['edit_event_csrf'] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION['edit_event_csrf'];
$message = '';
$message_type = '';

$upload_dir = __DIR__ . '/../uploads/';

if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}

/* DATABASE DESCRIPTION */
$column = $conn->query("SHOW COLUMNS FROM events LIKE 'description'");

if ($column->num_rows === 0) {
    $conn->query("ALTER TABLE events ADD COLUMN description TEXT NULL");
}

/* TICKET TABLE */
$conn->query("
    CREATE TABLE IF NOT EXISTS ticket_types (
        id INT AUTO_INCREMENT PRIMARY KEY,
        event_id INT NOT NULL,
        ticket_name VARCHAR(100) NOT NULL,
        total_quantity INT NOT NULL DEFAULT 0,
        available_quantity INT NOT NULL DEFAULT 0,
        sold_quantity INT NOT NULL DEFAULT 0,
        price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        status VARCHAR(20) NOT NULL DEFAULT 'Available'
    )
");

/* LOAD EVENT */
$stmt = $conn->prepare("SELECT * FROM events WHERE id=? LIMIT 1");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) {
    header("Location: eventmanagement.php");
    exit;
}

/* SAVE TICKET CATEGORY */
function saveTicketCategory($conn, $event_id, $category, $capacity, $price, $event_category = 'Musical') {
    if ($category === '' || $capacity < 0 || $price < 0) {
        throw new Exception("Invalid ticket details.");
    }
    $canonical = antickets_normalize_tier($category, $event_category);
    if ($canonical === null) {
        $allowedList = implode(', ', antickets_tier_names($event_category));
        throw new Exception("Ticket category must match a valid seat-map tier ({$allowedList}).");
    }
    $category = $canonical;

    $stmt = $conn->prepare("
        SELECT id, sold_quantity
        FROM ticket_types
        WHERE event_id=?
        AND LOWER(TRIM(ticket_name))=LOWER(TRIM(?))
        LIMIT 1
    ");
    $stmt->bind_param("is", $event_id, $category);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existing) {
        $sold = (int)$existing['sold_quantity'];

        if ($capacity < $sold) {
            throw new Exception(
                "Capacity cannot be lower than the $sold tickets already sold."
            );
        }

        $available = $capacity - $sold;
        $ticket_id = (int)$existing['id'];

        $stmt = $conn->prepare("
            UPDATE ticket_types
            SET total_quantity=?, available_quantity=?, price=?
            WHERE id=?
        ");
        $stmt->bind_param("iidi", $capacity, $available, $price, $ticket_id);
    } else {
        $available = $capacity;

        $stmt = $conn->prepare("
            INSERT INTO ticket_types
            (event_id,ticket_name,total_quantity,available_quantity,sold_quantity,price,status)
            VALUES (?,?,?,?,0,?,'Available')
        ");
        $stmt->bind_param(
            "isiid",
            $event_id,
            $category,
            $capacity,
            $available,
            $price
        );
    }

    $stmt->execute();
    $stmt->close();
}

/* HANDLE SAVE */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($csrf_token, $token)) {
        $message = "Invalid request token. Please refresh.";
        $message_type = "error";
    } else {
        $action = $_POST['action'] ?? 'save_event_changes';

        $event_name = trim($_POST['event_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $event_date = trim($_POST['event_date'] ?? '');
        $event_time = trim($_POST['event_time'] ?? '');
        $venue = trim($_POST['venue'] ?? '');
        $artist = trim($_POST['artist'] ?? '');
        $status = trim($_POST['status'] ?? 'Available');
        $description = trim($_POST['description'] ?? '');

        $ticket_category = trim($_POST['ticket_category'] ?? '');
        $capacity = (int)($_POST['ticket_capacity'] ?? 0);
        $price = (float)($_POST['ticket_price'] ?? 0);

        $new_image_path = null;

        try {
            if ($capacity < 0 || $price < 0) {
                throw new Exception("Ticket capacity and price cannot be negative.");
            }

            if ($action === 'save_ticket_category') {
                if ($ticket_category === '' || $capacity <= 0) {
                    throw new Exception("Enter a ticket category/section name and valid capacity.");
                }
                $target_cat = $category !== '' ? $category : (string)($event['category'] ?? 'Musical');
                $canonical_tier = antickets_normalize_tier($ticket_category, $target_cat);
                if ($canonical_tier === null) {
                    $allowedList = implode(', ', antickets_tier_names($target_cat));
                    throw new Exception("Ticket category must match a valid seat-map tier ({$allowedList}).");
                }
                $ticket_category = $canonical_tier;

                $conn->begin_transaction();

                try {
                    saveTicketCategory(
                        $conn,
                        $event_id,
                        $ticket_category,
                        $capacity,
                        $price,
                        $target_cat
                    );

                    $stmt = $conn->prepare("
                        UPDATE events
                        SET ticket_category=?,capacity=?,price=?
                        WHERE id=?
                    ");
                    $stmt->bind_param(
                        "sidi",
                        $ticket_category,
                        $capacity,
                        $price,
                        $event_id
                    );
                    $stmt->execute();
                    $stmt->close();

                    $conn->commit();
                } catch (Throwable $ex) {
                    $conn->rollback();
                    throw $ex;
                }

                redirectEvent($event_id, "&ticket_saved=1");

            } elseif ($action === 'save_event_changes') {
                if ($event_name === '' || $category === '' ||
                    $event_date === '' || $event_time === '' || $venue === '') {
                    throw new Exception("Please complete all required event details.");
                }

                if (!in_array($status, [
                    'Available','Unavailable','Upcoming','Cancelled'
                ], true)) {
                    throw new Exception("Invalid event status.");
                }

                if ($ticket_category !== '') {
                    $canonical_tier = antickets_normalize_tier($ticket_category, $category);
                    if ($canonical_tier === null) {
                        $allowedList = implode(', ', antickets_tier_names($category));
                        throw new Exception("Ticket category must match a valid seat-map tier ({$allowedList}).");
                    }
                    $ticket_category = $canonical_tier;
                }

                $image_name = $event['image'] ?? '';

                if (isset($_FILES['event_image']) &&
                    $_FILES['event_image']['error'] !== UPLOAD_ERR_NO_FILE) {

                    if ($_FILES['event_image']['error'] !== UPLOAD_ERR_OK) {
                        throw new Exception("Image upload failed.");
                    }

                    if ($_FILES['event_image']['size'] > 5 * 1024 * 1024) {
                        throw new Exception("Image must be 5MB or smaller.");
                    }

                    $info = @getimagesize($_FILES['event_image']['tmp_name']);
                    $allowed = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp'
                    ];

                    $mime = $info['mime'] ?? '';

                    if (!isset($allowed[$mime])) {
                        throw new Exception("Only JPG, PNG and WEBP images are allowed.");
                    }

                    $image_name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
                    $new_image_path = $upload_dir . $image_name;

                    if (!move_uploaded_file(
                        $_FILES['event_image']['tmp_name'],
                        $new_image_path
                    )) {
                        throw new Exception("Unable to save image.");
                    }
                }

                $conn->begin_transaction();

                try {
                    $stmt = $conn->prepare("
                        UPDATE events SET
                            title=?,
                            category=?,
                            event_date=?,
                            event_time=?,
                            venue=?,
                            artist=?,
                            ticket_category=?,
                            capacity=?,
                            price=?,
                            status=?,
                            description=?,
                            image=?
                        WHERE id=?
                    ");

                    $stmt->bind_param(
                        "sssssssidsssi",
                        $event_name,
                        $category,
                        $event_date,
                        $event_time,
                        $venue,
                        $artist,
                        $ticket_category,
                        $capacity,
                        $price,
                        $status,
                        $description,
                        $image_name,
                        $event_id
                    );

                    $stmt->execute();
                    $stmt->close();

                    if ($ticket_category !== '' && $capacity > 0) {
                        saveTicketCategory(
                            $conn,
                            $event_id,
                            $ticket_category,
                            $capacity,
                            $price,
                            $category
                        );
                    }

                    $conn->commit();
                } catch (Throwable $ex) {
                    $conn->rollback();

                    if ($new_image_path && is_file($new_image_path)) {
                        unlink($new_image_path);
                    }

                    throw $ex;
                }

                header("Location: eventmanagement.php?message=updated");
                exit;
            } else {
                throw new Exception("Invalid action.");
            }
        } catch (Throwable $ex) {
            $message = $ex->getMessage();
            $message_type = "error";
        }
    }
}

if (isset($_GET['ticket_saved'])) {
    $message = "Ticket category saved successfully.";
    $message_type = "success";
}

/* REFRESH EVENT */
$stmt = $conn->prepare("SELECT * FROM events WHERE id=? LIMIT 1");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

/* VENUE SUGGESTIONS */
$venues = [];
$result = $conn->query("
    SELECT DISTINCT venue FROM events
    WHERE venue IS NOT NULL AND venue!=''
    ORDER BY venue
");
while ($row = $result->fetch_assoc()) {
    $venues[] = $row['venue'];
}

/* TICKET TYPES */
$ticket_types = [];
$stmt = $conn->prepare("
    SELECT * FROM ticket_types WHERE event_id=? ORDER BY id ASC
");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $ticket_types[] = $row;
}
$stmt->close();

/* CURRENT IMAGE */
$image_src = '';

if (!empty($event['image'])) {
    $filename = basename($event['image']);

    if (is_file($upload_dir . $filename)) {
        $image_src = '../uploads/' . rawurlencode($filename);
    }
}

$current_description = $event['description'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Edit Event | ANTICKETS</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Lora:wght@500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
:root {
    --red:#FF8A00;
    --yellow:#FF8A00;
    --cream:#F4F7FA;
    --navy:#102A43;
    --blue:#1976D2;
    --tan:#D9E2EC;
    --brown:#102A43;
    --border:#D9E2EC;
    --muted:#627D98;
}

* {margin:0;padding:0;box-sizing:border-box}
body {
    font-family:'DM Sans',sans-serif;
    background:#F4F7FA;
    color:var(--navy);
}
a {text-decoration:none;color:inherit}
button,input,select,textarea {font-family:inherit}
button {cursor:pointer}

/* SIDEBAR */
.sidebar {
    width:250px;height:100vh;position:fixed;
    top:0;left:0;background:var(--brown);
    color:white;display:flex;flex-direction:column;z-index:100;
}
.sidebar-logo {
    height:90px;display:flex;align-items:center;
    padding:15px 25px;
    border-bottom:1px solid rgba(255,255,255,.12);
}
.sidebar-logo img {width:150px;height:auto;max-height:65px;object-fit:contain}
.admin-profile {
    display:flex;align-items:center;gap:13px;
    padding:25px 20px;
    border-bottom:1px solid rgba(255,255,255,.12);
}
.profile-icon {
    width:43px;height:43px;
    border:1px solid rgba(255,255,255,.6);
    border-radius:50%;display:flex;align-items:center;
    justify-content:center;font-size:21px;
}
.profile-name {font-weight:700;font-size:16px}
.profile-role {font-size:12px;color:var(--tan);margin-top:4px}
.sidebar-menu {padding:20px 12px}
.sidebar-menu a {
    display:flex;align-items:center;gap:15px;
    padding:15px 17px;color:#E8EFF6;
    font-size:14px;border-radius:9px;
    margin-bottom:7px;transition:background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1),color 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
}
.sidebar-menu a i {width:20px;font-size:18px;text-align:center}
.sidebar-menu a:hover {background:rgba(255,255,255,.12)}
.sidebar-menu a.active {
    background:var(--cream);color:var(--brown);
    font-weight:700;border-left:4px solid var(--yellow);
}

/* TOPBAR */
.main {margin-left:250px;min-height:100vh}
.topbar {
    height:75px;background:#F4F7FA;
    border-bottom:1px solid var(--border);
    display:flex;align-items:center;
    justify-content:space-between;padding:0 35px;
    position:sticky;top:0;z-index:90;
}
.topbar-left {display:flex;align-items:center;gap:12px}
.menu-toggle {
    display:none;width:44px;height:44px;
    align-items:center;justify-content:center;
    background:transparent;border:1px solid var(--border);
    border-radius:10px;color:var(--brown);font-size:18px;
    transition:background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1),transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}
.menu-toggle:hover {background:#E8EFF6}
.menu-toggle:active {transform:scale(.97)}
.sidebar-overlay {
    display:none;position:fixed;inset:0;
    background:rgba(16,42,67,.45);z-index:200;
}
.sidebar-overlay.active {display:block}
.topbar-title {font-size:16px;font-weight:700;color:var(--brown)}
.topbar-right {display:flex;align-items:center;gap:28px}
.topbar-admin {
    display:flex;align-items:center;gap:12px;
    border:0;background:transparent;
    border-radius:10px;min-height:44px;padding:6px 10px;
    font-size:14px;font-weight:600;color:var(--navy);
    transition:background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1),transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}
.topbar-admin:active {transform:scale(.97)}
.topbar-admin:hover,.topbar-admin.active {background:#E8EFF6}
.topbar-avatar {
    width:35px;height:35px;border-radius:50%;
    background:var(--brown);color:white;
    display:flex;align-items:center;justify-content:center;
}
.dropdown-wrapper {position:relative}
.dropdown-menu {
    display:none;position:absolute;
    top:calc(100% + 14px);right:0;
    background:white;border:1px solid var(--border);
    border-radius:14px;
    box-shadow:0 12px 35px rgba(58,31,22,.15);
    z-index:1000;overflow:hidden;
}
.dropdown-menu.show {display:block}
.admin-menu {width:245px}
.admin-menu-header {
    display:flex;align-items:center;gap:12px;padding:19px;
}
.admin-menu-avatar {
    width:43px;height:43px;min-width:43px;
    border-radius:50%;background:var(--brown);
    color:white;display:flex;align-items:center;
    justify-content:center;
}
.admin-menu-header strong {font-size:13px}
.admin-menu-header p {font-size:11px;color:var(--muted);margin-top:4px}
.dropdown-divider {height:1px;background:var(--border)}
.admin-menu-link {
    display:flex;align-items:center;gap:12px;
    padding:15px 19px;font-size:13px;font-weight:600;
    transition:background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
}
.admin-menu-link i {width:18px;color:var(--brown)}
.admin-menu-link:hover {background:#F4F7FA}
.logout-link,.logout-link i {color:var(--red)}
.notification {
    width:44px;height:44px;min-width:44px;min-height:44px;border:0;background:transparent;
    border-radius:10px;color:var(--brown);font-size:20px;
    display:flex;align-items:center;justify-content:center;
    transition:background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1),transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}
.notification:hover {background:#E8EFF6}
.notification:active {transform:scale(.97)}

/* CONTENT */
.content {padding:35px;max-width:1600px;margin:auto}
.page-heading {
    display:flex;justify-content:space-between;
    align-items:center;gap:20px;margin-bottom:30px;
}
.page-label {
    color:#627D98;font-size:12px;letter-spacing:4px;
    font-weight:700;margin-bottom:12px;
}
.page-heading h1 {
    font-family:'Lora',serif;font-size:34px;
    font-weight:700;color:var(--navy);margin-bottom:9px;
}
.page-heading p {font-size:14px;color:var(--muted)}
.back-btn {
    display:inline-flex;align-items:center;gap:10px;
    min-height:44px;padding:10px 20px;background:white;
    border:1px solid var(--border);border-radius:9px;
    color:var(--brown);font-size:14px;font-weight:700;
    transition:background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1),transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}
.back-btn:hover {background:#E8EFF6}
.back-btn:active {transform:scale(.97)}

/* EVENT SUMMARY */
.event-summary {
    background:white;border:1px solid var(--border);
    border-radius:14px;padding:22px 25px;
    margin-bottom:25px;display:flex;align-items:center;gap:17px;
}
.summary-icon {
    width:55px;height:55px;min-width:55px;
    border-radius:12px;background:var(--cream);
    color:var(--red);display:flex;
    align-items:center;justify-content:center;font-size:23px;
}
.event-summary h3 {font:700 19px 'Lora',serif;margin-bottom:7px}
.event-summary p {font-size:13px;color:var(--muted)}

/* FORM CARDS */
.form-card {
    background:white;border:1px solid var(--border);
    border-radius:15px;padding:25px;margin-bottom:25px;
    box-shadow:0 3px 10px rgba(58,31,22,.04);
}
.section-heading {
    display:flex;align-items:center;gap:12px;
    padding-bottom:20px;border-bottom:1px solid var(--border);
    margin-bottom:24px;
}
.section-icon {
    width:38px;height:38px;min-width:38px;
    background:var(--red);color:white;border-radius:9px;
    display:flex;align-items:center;justify-content:center;
}
.section-icon.navy {background:var(--navy)}
.section-heading h2 {
    font:700 21px 'Lora',serif;margin-bottom:5px;
}
.section-heading p {font-size:13px;color:var(--muted)}
.form-grid {
    display:grid;grid-template-columns:repeat(2,minmax(0,1fr));
    gap:22px;
}
.form-group {display:flex;flex-direction:column;gap:9px}
.form-group.full {grid-column:1/-1}
.form-group label {
    font-size:13px;font-weight:700;color:var(--brown);
}
.form-control {
    width:100%;min-height:46px;
    border:1px solid var(--border);border-radius:9px;
    background:#F4F7FA;color:var(--navy);
    padding:0 14px;font-size:14px;outline:none;
    transition:border-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1),background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1),box-shadow 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
}
.form-control:focus {
    border-color:var(--red);background:white;
    box-shadow:0 0 0 3px rgba(179,30,43,.08);
}
textarea.form-control {
    height:145px;padding:15px;
    resize:vertical;line-height:1.7;
}
.form-help {font-size:12px;color:var(--muted);line-height:1.6}

/* TICKET SETTINGS */
.ticket-layout {
    display:grid;grid-template-columns:1fr 1fr;gap:28px;
}
.ticket-fields {display:flex;flex-direction:column;gap:20px}
.save-ticket-btn {
    display:inline-flex;align-items:center;
    justify-content:center;gap:9px;min-height:44px;
    padding:12px 20px;background:var(--navy);
    border:0;border-radius:9px;color:white;
    font-size:14px;font-weight:700;
    transition:background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1),transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}
.save-ticket-btn:hover {background:#24385E}
.save-ticket-btn:active {transform:scale(.97)}
.image-preview {
    width:100%;height:230px;
    border:1px dashed var(--tan);
    background:#F4F7FA;border-radius:12px;
    overflow:hidden;display:flex;
    align-items:center;justify-content:center;
}
.image-preview img {
    width:100%;height:100%;object-fit:contain;
}
.image-placeholder {
    display:flex;flex-direction:column;
    align-items:center;gap:10px;color:#627D98;
}
.image-placeholder i {font-size:35px}
.image-placeholder p {font-size:13px}
.ticket-table {
    width:100%;border-collapse:collapse;
}
.ticket-table th {
    background:#E8EFF6;padding:14px;
    text-align:left;font-size:12px;color:var(--brown);
}
.ticket-table td {
    padding:14px;border-bottom:1px solid var(--border);
    font-size:13px;font-variant-numeric:tabular-nums;
}
.table-wrapper {overflow-x:auto}

/* ACTION BUTTONS */
.form-actions {
    display:flex;justify-content:flex-end;
    gap:12px;margin-bottom:25px;
}
.cancel-btn {
    display:inline-flex;align-items:center;justify-content:center;min-height:44px;
    padding:12px 22px;border:1px solid var(--border);
    background:white;color:var(--brown);
    border-radius:9px;font-size:14px;font-weight:700;
    transition:background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1),transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}
.cancel-btn:hover {background:#E8EFF6}
.cancel-btn:active {transform:scale(.97)}
.save-btn {
    display:inline-flex;align-items:center;justify-content:center;gap:10px;min-height:44px;
    padding:12px 25px;border:0;border-radius:9px;
    background:var(--red);color:white;
    font-size:14px;font-weight:700;
    transition:background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1),transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}
.save-btn:hover {background:#E67400}
.save-btn:active {transform:scale(.97)}
.notice {
    padding:15px 18px;border-radius:10px;
    margin-bottom:22px;font-size:13px;font-weight:600;
}
.notice.success {background:#DCEEDB;color:#276331}
.notice.error {background:#FFE9D6;color:#E67400}

@media(max-width:1000px) {
    .ticket-layout {grid-template-columns:1fr}
}
@media(max-width:850px) {
    .menu-toggle {display:inline-flex}
    .sidebar {
        width:250px;z-index:300;
        transform:translateX(-100%);
        transition:transform 240ms cubic-bezier(.32,.72,0,1);
    }
    .sidebar.open {transform:translateX(0)}
    .main {margin-left:0}
    .content {padding:22px}
    .form-grid {grid-template-columns:1fr}
    .form-group.full {grid-column:auto}
}
@media(max-width:550px) {
    .topbar {padding:0 18px}
    .page-heading {flex-direction:column;align-items:flex-start}
    .page-heading h1 {font-size:27px}
    .form-card {padding:18px}
    .content {padding:15px}
    .form-control {font-size:16px}
    .form-actions {flex-direction:column}
    .cancel-btn,.save-btn,.back-btn,.save-ticket-btn {width:100%;justify-content:center}
}
@media(prefers-reduced-motion:reduce) {
    *,*::before,*::after {
        animation-duration:.01ms!important;
        animation-iteration-count:1!important;
        transition-duration:.01ms!important;
        scroll-behavior:auto!important;
    }
}
</style>
</head>

<body>

<!-- SIDEBAR -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-logo">
        <img src="../assets/images/antickets_logo.png" alt="ANTICKETS" width="150" height="45">
    </div>

    <a href="adminaccount.php" class="admin-profile">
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
            <i class="fa-solid fa-house"></i><span>Dashboard</span>
        </a>
        <a href="eventmanagement.php" class="active">
            <i class="fa-regular fa-calendar-days"></i><span>Event Management</span>
        </a>
        <a href="ticketinventory.php">
            <i class="fa-solid fa-ticket"></i><span>Ticket Inventory</span>
        </a>
        <a href="usermanagement.php">
            <i class="fa-solid fa-users"></i><span>User Management</span>
        </a>
        <a href="sales.php">
            <i class="fa-solid fa-chart-column"></i><span>Sales</span>
        </a>
        <a href="adminaccount.php">
            <i class="fa-solid fa-gear"></i><span>Account</span>
        </a>
    </nav>
</aside>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<div class="main">

<!-- TOPBAR -->
<header class="topbar">
    <div class="topbar-left">
        <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Toggle navigation" aria-expanded="false" onclick="toggleSidebar()">
            <i class="fa-solid fa-bars"></i>
        </button>
        <div class="topbar-title">Event Management / Edit Event</div>
    </div>

    <div class="topbar-right">
        <a href="eventmanagement.php?open=notif" class="notification"
           title="Notifications" aria-label="Notifications">
            <i class="fa-solid fa-bell"></i>
        </a>

        <div class="dropdown-wrapper">
            <button type="button" class="topbar-admin" id="adminBtn">
                <div class="topbar-avatar">
                    <i class="fa-solid fa-user"></i>
                </div>
                <span>Admin</span>
                <i class="fa-solid fa-chevron-down"></i>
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
                    <i class="fa-solid fa-user-gear"></i> My Account
                </a>

                <a href="admindashboard.php" class="admin-menu-link">
                    <i class="fa-solid fa-house"></i> Dashboard
                </a>

                <div class="dropdown-divider"></div>

                <a href="../logout.php" class="admin-menu-link logout-link"
                   onclick="return confirm('Are you sure you want to log out?')">
                    <i class="fa-solid fa-right-from-bracket"></i> Log Out
                </a>
            </div>
        </div>
    </div>
</header>

<main class="content">

<!-- HEADING -->
<section class="page-heading">
    <div>
        <div class="page-label">EVENT MANAGEMENT</div>
        <h1>Edit Event</h1>
        <p>Update event details, description, ticket settings, and promotional image.</p>
    </div>

    <a href="eventmanagement.php" class="back-btn">
        <i class="fa-solid fa-arrow-left"></i> Back to Events
    </a>
</section>

<?php if ($message !== ''): ?>
    <div class="notice <?php echo e($message_type); ?>">
        <?php echo e($message); ?>
    </div>
<?php endif; ?>

<!-- EVENT SUMMARY -->
<div class="event-summary">
    <div class="summary-icon">
        <i class="fa-regular fa-calendar-days"></i>
    </div>
    <div>
        <h3><?php echo e($event['title'] ?? 'Untitled Event'); ?></h3>
        <p>
            Event ID: #<?php echo $event_id; ?>
            &nbsp; | &nbsp;
            <?php echo e($event['venue'] ?? 'No venue'); ?>
        </p>
    </div>
</div>

<!-- MAIN FORM -->
<form id="mainEventForm"
      method="POST"
      action="edit_event.php?id=<?php echo $event_id; ?>"
      enctype="multipart/form-data">

    <input type="hidden" name="csrf_token"
           value="<?php echo e($csrf_token); ?>">

    <input type="hidden" name="action" id="form_action"
           value="save_event_changes">

    <!-- EVENT INFORMATION -->
    <section class="form-card">
        <div class="section-heading">
            <div class="section-icon">
                <i class="fa-regular fa-calendar-days"></i>
            </div>
            <div>
                <h2>Event Information</h2>
                <p>Manage the event's basic information and description.</p>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group full">
                <label for="event_name">Event Name</label>
                <input type="text" id="event_name"
                       name="event_name" class="form-control"
                       value="<?php echo e($event['title'] ?? ''); ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="category">Event Category</label>
                <select id="category" name="category"
                        class="form-control" required>
                    <?php foreach (['Musical','Sports'] as $cat): ?>
                        <option value="<?php echo e($cat); ?>"
                            <?php echo strcasecmp($event['category'] ?? '', $cat) === 0 ? 'selected' : ''; ?>>
                            <?php echo e($cat); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="status">Event Status</label>
                <select id="status" name="status"
                        class="form-control" required>
                    <?php foreach (['Available','Unavailable','Upcoming','Cancelled'] as $s): ?>
                        <option value="<?php echo e($s); ?>"
                            <?php echo strcasecmp($event['status'] ?? '', $s) === 0 ? 'selected' : ''; ?>>
                            <?php echo e($s); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="artist">Artist / Team</label>
                <input type="text" id="artist" name="artist"
                       class="form-control"
                       value="<?php echo e($event['artist'] ?? ''); ?>">
            </div>

            <div class="form-group">
                <label for="event_date">Event Date</label>
                <input type="date" id="event_date" name="event_date"
                       class="form-control"
                       value="<?php echo e($event['event_date'] ?? ''); ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="event_time">Event Time</label>
                <input type="time" id="event_time" name="event_time"
                       class="form-control"
                       value="<?php echo e($event['event_time'] ?? ''); ?>"
                       required>
            </div>

            <div class="form-group full">
                <label for="venue">Event Venue</label>
                <input type="text" id="venue" name="venue"
                       list="venueList" class="form-control"
                       value="<?php echo e($event['venue'] ?? ''); ?>"
                       required>

                <datalist id="venueList">
                    <?php foreach ($venues as $v): ?>
                        <option value="<?php echo e($v); ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>

            <!-- DESCRIPTION -->
            <div class="form-group full">
                <label for="description">
                    About the Event (Description)
                </label>

                <textarea
                    id="description"
                    name="description"
                    class="form-control"
                    maxlength="10000"
                    placeholder="Write the event description here..."
                ><?php echo e($current_description); ?></textarea>

                <p class="form-help">
                    Describe the event, performances, highlights, and other
                    important information for ticket buyers.
                </p>
            </div>
        </div>
    </section>

    <!-- TICKET SETTINGS -->
    <section class="form-card">
        <div class="section-heading">
            <div class="section-icon navy">
                <i class="fa-solid fa-ticket"></i>
            </div>
            <div>
                <h2>Ticket Settings & Event Poster</h2>
                <p>Configure ticket pricing, capacity, and promotional image.</p>
            </div>
        </div>

        <div class="ticket-layout">
            <div class="ticket-fields">
                <div class="form-group">
                    <label for="ticket_category_input">Ticket Category / Section Name</label>
                    <input type="text" name="ticket_category" id="ticket_category_input" class="form-control" list="editTicketCategorySuggestions" placeholder="e.g. SVIP, VIP Floor Standing, Lower Box, Upper Box" value="<?php echo e($event['ticket_category'] ?? ''); ?>">
                    <datalist id="editTicketCategorySuggestions">
                        <?php foreach (antickets_tier_names((string)($event['category'] ?? '')) as $tierOpt): ?>
                            <option value="<?php echo e($tierOpt); ?>">
                        <?php endforeach; ?>
                    </datalist>
                    <small style="color:#627D98;">Available seat-map tiers: <?php echo e(implode(', ', antickets_tier_names((string)($event['category'] ?? '')))); ?>.</small>
                </div>

                <div class="form-group">
                    <label for="capacity_input">Ticket Capacity</label>
                    <input type="number" id="capacity_input"
                           name="ticket_capacity" class="form-control"
                           min="0"
                           value="<?php echo e($event['capacity'] ?? 0); ?>">
                </div>

                <div class="form-group">
                    <label for="price_input">Ticket Price (₱)</label>
                    <input type="number" id="price_input"
                           name="ticket_price" class="form-control"
                           min="0" step="0.01"
                           value="<?php echo e($event['price'] ?? 0); ?>">
                </div>

                <button type="button" class="save-ticket-btn"
                        id="saveTicketButton">
                    <i class="fa-solid fa-floppy-disk"></i>
                    Save Ticket Category
                </button>
            </div>

            <div>
                <div class="form-group">
                    <label>Event Poster</label>

                    <div class="image-preview" id="imagePreview">
                        <?php if ($image_src !== ''): ?>
                            <img src="<?php echo e($image_src); ?>"
                                 alt="Event Poster">
                        <?php else: ?>
                            <div class="image-placeholder">
                                <i class="fa-regular fa-image"></i>
                                <p>No event poster uploaded</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="form-group" style="margin-top:18px;">
                    <label for="event_image">Upload New Poster</label>
                    <input type="file" id="event_image"
                           name="event_image" class="form-control"
                           accept="image/jpeg,image/png,image/webp">
                    <p class="form-help">
                        JPG, PNG, or WEBP. Maximum 5MB.
                        Leave empty to keep the existing poster.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- EXISTING TICKETS -->
    <section class="form-card">
        <div class="section-heading">
            <div class="section-icon navy">
                <i class="fa-solid fa-list"></i>
            </div>
            <div>
                <h2>Existing Ticket Categories</h2>
                <p>Review the available ticket categories for this event.</p>
            </div>
        </div>

        <div class="table-wrapper">
            <table class="ticket-table">
                <thead>
                    <tr>
                        <th>Ticket Category</th>
                        <th>Total Capacity</th>
                        <th>Available</th>
                        <th>Sold</th>
                        <th>Price</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($ticket_types): ?>
                    <?php foreach ($ticket_types as $ticket): ?>
                        <tr>
                            <td><?php echo e($ticket['ticket_name']); ?></td>
                            <td><?php echo number_format($ticket['total_quantity']); ?></td>
                            <td><?php echo number_format($ticket['available_quantity']); ?></td>
                            <td><?php echo number_format($ticket['sold_quantity']); ?></td>
                            <td>₱<?php echo number_format($ticket['price'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" style="text-align:center;color:#627D98;">
                            No ticket categories configured yet.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- SAVE ACTIONS -->
    <div class="form-actions">
        <a href="eventmanagement.php" class="cancel-btn">
            Cancel
        </a>

        <button type="submit" class="save-btn">
            <i class="fa-solid fa-floppy-disk"></i>
            Save Event Changes
        </button>
    </div>

</form>
</main>
</div>

<script>
/* ADMIN DROPDOWN */
const adminBtn = document.getElementById("adminBtn");
const adminMenu = document.getElementById("adminMenu");

adminBtn.addEventListener("click", function(event) {
    event.stopPropagation();
    adminMenu.classList.toggle("show");
    adminBtn.classList.toggle("active");
});

document.addEventListener("click", function(event) {
    if (!event.target.closest(".dropdown-wrapper")) {
        adminMenu.classList.remove("show");
        adminBtn.classList.remove("active");
    }
});

/* IMAGE PREVIEW */
document.getElementById("event_image").addEventListener("change", function() {
    const file = this.files[0];

    if (!file) return;

    if (!['image/jpeg','image/png','image/webp'].includes(file.type)) {
        alert("Please select a JPG, PNG, or WEBP image.");
        this.value = "";
        return;
    }

    if (file.size > 5 * 1024 * 1024) {
        alert("Image must be 5MB or smaller.");
        this.value = "";
        return;
    }

    const reader = new FileReader();

    reader.onload = function(event) {
        const preview = document.getElementById("imagePreview");
        preview.innerHTML = "";

        const img = document.createElement("img");
        img.src = event.target.result;
        img.alt = "New Event Poster";

        preview.appendChild(img);
    };

    reader.readAsDataURL(file);
});

/* SAVE TICKET CATEGORY */
document.getElementById("saveTicketButton").addEventListener("click", function() {
    const category = document.getElementById("ticket_category_input").value;
    const capacity = Number(document.getElementById("capacity_input").value);
    const price = Number(document.getElementById("price_input").value);

    if (!category) {
        alert("Please enter a ticket category/section name.");
        return;
    }

    if (!Number.isInteger(capacity) || capacity <= 0) {
        alert("Please enter a valid ticket capacity.");
        return;
    }

    if (!Number.isFinite(price) || price < 0) {
        alert("Please enter a valid ticket price.");
        return;
    }

    if (confirm("Save this ticket category?")) {
        document.getElementById("form_action").value = "save_ticket_category";
        document.getElementById("mainEventForm").submit();
    }
});

/* NORMAL EVENT SAVE */
document.getElementById("mainEventForm").addEventListener("submit", function() {
    if (document.getElementById("form_action").value !== "save_ticket_category") {
        document.getElementById("form_action").value = "save_event_changes";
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
