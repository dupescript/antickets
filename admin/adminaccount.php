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
   ADMIN SESSION
========================= */

/*
    Support common session names used
    by existing login systems.

    The account must still be an admin
    in the database.
*/

$admin_id = 0;

if (!empty($_SESSION['admin_id'])) {

    $admin_id = (int) $_SESSION['admin_id'];

} elseif (!empty($_SESSION['user_id'])) {

    $admin_id = (int) $_SESSION['user_id'];

} elseif (!empty($_SESSION['id'])) {

    $admin_id = (int) $_SESSION['id'];

}

/* =========================
   FETCH ADMIN PROFILE
========================= */

$admin_data = null;

if ($admin_id > 0) {

    $stmt = $conn->prepare("
        SELECT
            id,
            fullname,
            email,
            password
        FROM login
        WHERE id = ?
          AND LOWER(usertype) = 'admin'
        LIMIT 1
    ");

    $stmt->bind_param("i", $admin_id);

    $stmt->execute();

    $result = $stmt->get_result();

    $admin_data = $result->fetch_assoc();

    $stmt->close();

}

/* =========================
   VERIFY ADMIN ACCESS
========================= */

if (!$admin_data) {

    http_response_code(403);

    die("
        <div style='
            font-family:Arial,sans-serif;
            max-width:500px;
            margin:100px auto;
            padding:30px;
            border:1px solid #D9E2EC;
            border-radius:12px;
            text-align:center;
            background:#F4F7FA;
            color:#102A43;
        '>
            <h2>Admin Session Not Recognized</h2>
            <p>
                Your current login session does not
                contain a valid administrator ID.
            </p>
            <p>
                Please sign in with your admin account.
            </p>
            <a href='../login.php'
               style='color:#FF8A00;font-weight:bold;'>
                Go to Login
            </a>
        </div>
    ");

}

$admin_id = (int) $admin_data['id'];

$_SESSION['admin_id'] = $admin_id;

/* =========================
   FORM NOTICES
========================= */

$notice = '';
$notice_type = '';

/* =========================
   CSRF TOKEN
========================= */

if (empty($_SESSION['admin_account_csrf'])) {

    $_SESSION['admin_account_csrf'] =
        bin2hex(random_bytes(32));

}

/* =========================
   HANDLE PROFILE UPDATE
========================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'update_profile'
) {

    $token = $_POST['csrf_token'] ?? '';

    $fullname = trim($_POST['fullname'] ?? '');
    $email = trim($_POST['email'] ?? '');

    $old_password = $_POST['old_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals(
            $_SESSION['admin_account_csrf'],
            $token
        )
    ) {

        $notice = "Invalid request. Please refresh the page.";
        $notice_type = "error";

    } elseif ($fullname === '' || $email === '') {

        $notice = "Name and email cannot be empty.";
        $notice_type = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $notice = "Please enter a valid email address.";
        $notice_type = "error";

    } else {

        $changing_password =
            $old_password !== '' ||
            $new_password !== '' ||
            $confirm_password !== '';

        $can_update = true;

        if ($changing_password) {

            if (
                $old_password === '' ||
                $new_password === '' ||
                $confirm_password === ''
            ) {

                $notice = "Complete all password fields.";
                $notice_type = "error";
                $can_update = false;

            } elseif ($new_password !== $confirm_password) {

                $notice = "New passwords do not match.";
                $notice_type = "error";
                $can_update = false;

            } elseif (strlen($new_password) < 8) {

                $notice = "Password must have at least 8 characters.";
                $notice_type = "error";
                $can_update = false;

            } else {

                $stored_password = (string)$admin_data['password'];

                $password_info = password_get_info(
                    $stored_password
                );

                $is_hashed = $password_info['algo'] !== null;

                if ($is_hashed) {

                    $password_correct = password_verify(
                        $old_password,
                        $stored_password
                    );

                } else {

                    /*
                        Compatibility with existing
                        plaintext password records.
                    */

                    $password_correct = hash_equals(
                        $stored_password,
                        $old_password
                    );

                }

                if (!$password_correct) {

                    $notice = "Current password is incorrect.";
                    $notice_type = "error";
                    $can_update = false;

                }

            }

        }

        if ($can_update) {

            try {

                if ($changing_password) {

                    $hashed_password = password_hash(
                        $new_password,
                        PASSWORD_DEFAULT
                    );

                    $update = $conn->prepare("
                        UPDATE login
                        SET
                            fullname = ?,
                            email = ?,
                            password = ?
                        WHERE id = ?
                          AND LOWER(usertype) = 'admin'
                    ");

                    $update->bind_param(
                        "sssi",
                        $fullname,
                        $email,
                        $hashed_password,
                        $admin_id
                    );

                } else {

                    $update = $conn->prepare("
                        UPDATE login
                        SET
                            fullname = ?,
                            email = ?
                        WHERE id = ?
                          AND LOWER(usertype) = 'admin'
                    ");

                    $update->bind_param(
                        "ssi",
                        $fullname,
                        $email,
                        $admin_id
                    );

                }

                if ($update->execute()) {

                    $admin_data['fullname'] = $fullname;
                    $admin_data['email'] = $email;

                    if ($changing_password) {

                        $admin_data['password'] =
                            $hashed_password;

                    }

                    $notice = $changing_password
                        ? "Profile and password updated successfully!"
                        : "Profile updated successfully!";

                    $notice_type = "success";

                } else {

                    $notice = "Unable to save changes.";
                    $notice_type = "error";

                }

                $update->close();

            } catch (Throwable $exception) {

                $notice = "Unable to update account.";
                $notice_type = "error";

            }

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Admin Account | ANTICKETS</title>

<link rel="preconnect"
      href="https://fonts.googleapis.com">

<link rel="preconnect"
      href="https://fonts.gstatic.com"
      crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Lora:wght@500;600;700&display=swap"
      rel="stylesheet">

<link rel="stylesheet"
      href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>

/* =========================
   BRAND PALETTE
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
    align-items: center;
    justify-content: center;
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
    max-width: 1400px;
    margin: auto;
}

.page-heading {
    margin-bottom: 28px;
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
   PROFILE BANNER
========================= */

.profile-banner {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 28px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 25px;
    box-shadow: 0 3px 10px rgba(58,31,22,0.04);
}

.profile-details {
    display: flex;
    align-items: center;
    gap: 20px;
    min-width: 0;
}

.large-avatar {
    width: 80px;
    height: 80px;
    min-width: 80px;
    border-radius: 50%;
    background: var(--cream);
    border: 2px solid var(--tan);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 31px;
    color: var(--brown);
}

.profile-details h2 {
    font-family: 'Lora', serif;
    font-size: 24px;
    margin-bottom: 6px;
    overflow-wrap: anywhere;
}

.profile-details p {
    font-size: 13px;
    color: var(--muted);
    margin-bottom: 10px;
    overflow-wrap: anywhere;
}

.role-label {
    display: inline-block;
    background: #E8EFF6;
    color: var(--brown);
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 700;
}

.logout-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    min-height: 44px;
    padding: 10px 18px;
    background: white;
    border: 1px solid var(--red);
    color: var(--red);
    border-radius: 9px;
    font-size: 14px;
    font-weight: 700;
    white-space: nowrap;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.logout-btn:hover {
    background: var(--red);
    color: white;
}

.logout-btn:active {
    transform: scale(0.97);
}

/* =========================
   FORM SECTIONS
========================= */

.form-card {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 28px;
    margin-bottom: 23px;
    box-shadow: 0 3px 10px rgba(58,31,22,0.04);
}

.section-heading {
    display: flex;
    align-items: center;
    gap: 13px;
    padding-bottom: 20px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 23px;
}

.section-icon {
    width: 42px;
    height: 42px;
    min-width: 42px;
    background: var(--red);
    color: white;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 17px;
}

.section-icon.navy {
    background: var(--navy);
}

.section-heading h2 {
    font-family: 'Lora', serif;
    font-size: 20px;
    margin-bottom: 5px;
}

.section-heading p {
    font-size: 12px;
    color: var(--muted);
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.password-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 20px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 9px;
    min-width: 0;
}

.form-group label {
    font-size: 13px;
    font-weight: 700;
    color: var(--brown);
}

.form-control {
    width: 100%;
    min-height: 47px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: #F4F7FA;
    color: var(--navy);
    padding: 0 15px;
    font-size: 14px;
    outline: none;
    transition: border-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.form-control:focus {
    border-color: var(--red);
    background: white;
}

.form-control::placeholder {
    color: #94A3B8;
}

.password-note {
    font-size: 12px;
    color: var(--muted);
    margin-top: 18px;
    line-height: 1.6;
}

/* =========================
   SAVE BUTTON
========================= */

.form-actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 8px;
}

.cancel-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 44px;
    padding: 12px 22px;
    background: white;
    border: 1px solid var(--border);
    border-radius: 9px;
    color: var(--brown);
    font-size: 14px;
    font-weight: 700;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.cancel-btn:hover {
    background: #E8EFF6;
}

.cancel-btn:active {
    transform: scale(0.97);
}

.save-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    min-height: 44px;
    padding: 12px 25px;
    border: none;
    border-radius: 9px;
    background: var(--red);
    color: white;
    font-size: 14px;
    font-weight: 700;
    transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
}

.save-btn:hover {
    background: #E67400;
}

.save-btn:active {
    transform: scale(0.97);
}

/* =========================
   NOTICES
========================= */

.notice {
    padding: 15px 18px;
    border-radius: 10px;
    margin-bottom: 22px;
    font-size: 13px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 11px;
}

.notice.success {
    background: #E1F1E1;
    color: #276331;
}

.notice.error {
    background: #FFE9D6;
    color: #E67400;
}

/* =========================
   RESPONSIVE
========================= */

@media (max-width: 1100px) {
    .password-grid {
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

    .page-heading h1 {
        font-size: 27px;
    }

    .profile-banner {
        flex-direction: column;
        align-items: flex-start;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-control {
        font-size: 16px;
    }

    .form-card {
        padding: 20px;
    }

    .form-actions {
        flex-direction: column;
    }

    .cancel-btn,
    .save-btn,
    .logout-btn {
        width: 100%;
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

    <div class="admin-profile">

        <div class="profile-icon">
            <i class="fa-solid fa-user"></i>
        </div>

        <div>

            <div class="profile-name">
                <?php echo e($admin_data['fullname']); ?>
            </div>

            <div class="profile-role">
                Administrator
            </div>

        </div>

    </div>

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

        <a href="sales.php">
            <i class="fa-solid fa-chart-column"></i>
            <span>Sales</span>
        </a>

                <a href="supportmessages.php">
            <i class="fa-solid fa-envelope-open-text"></i>
            <span>Support Messages</span>
        </a>

<a href="adminaccount.php" class="active">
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

    <header class="topbar">

        <div class="topbar-left">
            <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Toggle navigation" aria-expanded="false" onclick="toggleSidebar()">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="topbar-title">
                Account Settings
            </div>
        </div>

        <div class="topbar-right" style="display:flex;align-items:center;gap:22px;">
            <?php include 'admin_topbar.php'; ?>
        </div>

    </header>

    <main class="content">

        <!-- PAGE HEADING -->

        <section class="page-heading">

            <div class="page-label">
                ADMINISTRATION
            </div>

            <h1>Account Settings</h1>

            <p>
                Manage your administrator profile and account security.
            </p>

        </section>

        <!-- NOTIFICATION -->

        <?php if ($notice !== ''): ?>

            <div class="notice <?php echo e($notice_type); ?>">

                <i class="fa-solid <?php
                    echo $notice_type === 'success'
                        ? 'fa-circle-check'
                        : 'fa-circle-exclamation';
                ?>"></i>

                <span>
                    <?php echo e($notice); ?>
                </span>

            </div>

        <?php endif; ?>

        <!-- PROFILE BANNER -->

        <section class="profile-banner">

            <div class="profile-details">

                <div class="large-avatar">
                    <i class="fa-solid fa-user"></i>
                </div>

                <div>

                    <h2>
                        <?php echo e($admin_data['fullname']); ?>
                    </h2>

                    <p>
                        <?php echo e($admin_data['email']); ?>
                    </p>

                    <span class="role-label">
                        Administrator
                    </span>

                </div>

            </div>

            <a
                href="../logout.php"
                class="logout-btn"
                onclick="return confirm('Are you sure you want to log out?');"
            >

                <i class="fa-solid fa-right-from-bracket"></i>

                Log Out

            </a>

        </section>

        <!-- PROFILE FORM -->

        <form method="POST" action="adminaccount.php">

            <input
                type="hidden"
                name="action"
                value="update_profile"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?php
                    echo e($_SESSION['admin_account_csrf']);
                ?>"
            >

            <!-- PERSONAL INFORMATION -->

            <section class="form-card">

                <div class="section-heading">

                    <div class="section-icon">
                        <i class="fa-regular fa-id-card"></i>
                    </div>

                    <div>

                        <h2>Personal Information</h2>

                        <p>
                            Update your administrator details.
                        </p>

                    </div>

                </div>

                <div class="form-grid">

                    <div class="form-group">

                        <label for="fullname">
                            Full Name
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="fullname"
                            name="fullname"
                            value="<?php
                                echo e($admin_data['fullname']);
                            ?>"
                            placeholder="Enter your full name"
                            maxlength="150"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label for="email">
                            Email Address
                        </label>

                        <input
                            type="email"
                            class="form-control"
                            id="email"
                            name="email"
                            value="<?php
                                echo e($admin_data['email']);
                            ?>"
                            placeholder="Enter your email address"
                            maxlength="255"
                            required
                        >

                    </div>

                </div>

            </section>

            <!-- PASSWORD SETTINGS -->

            <section class="form-card">

                <div class="section-heading">

                    <div class="section-icon navy">
                        <i class="fa-solid fa-lock"></i>
                    </div>

                    <div>

                        <h2>Password & Security</h2>

                        <p>
                            Update your password to secure your account.
                        </p>

                    </div>

                </div>

                <div class="password-grid">

                    <div class="form-group">

                        <label for="old_password">
                            Current Password
                        </label>

                        <input
                            type="password"
                            class="form-control"
                            id="old_password"
                            name="old_password"
                            placeholder="Current password"
                            autocomplete="current-password"
                        >

                    </div>

                    <div class="form-group">

                        <label for="new_password">
                            New Password
                        </label>

                        <input
                            type="password"
                            class="form-control"
                            id="new_password"
                            name="new_password"
                            placeholder="New password"
                            autocomplete="new-password"
                            minlength="8"
                        >

                    </div>

                    <div class="form-group">

                        <label for="confirm_password">
                            Confirm New Password
                        </label>

                        <input
                            type="password"
                            class="form-control"
                            id="confirm_password"
                            name="confirm_password"
                            placeholder="Confirm new password"
                            autocomplete="new-password"
                        >

                    </div>

                </div>

                <p class="password-note">

                    <i class="fa-solid fa-circle-info"></i>

                    Leave the password fields blank if you only
                    want to update your name or email.
                    To change your password, enter your current
                    password and a new password with at least
                    8 characters.

                </p>

            </section>

            <!-- FORM ACTIONS -->

            <div class="form-actions">

                <a
                    href="adminaccount.php"
                    class="cancel-btn"
                >
                    Cancel
                </a>

                <button
                    type="submit"
                    class="save-btn"
                >

                    <i class="fa-solid fa-floppy-disk"></i>

                    Save Changes

                </button>

            </div>

        </form>

    </main>

</div>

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
z