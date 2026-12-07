<?php
ob_start();
require_once __DIR__ . '/includes/config.php';
antickets_session_start();

date_default_timezone_set("Asia/Manila");

// 1. Ensure user is logged in
if (!isset($_SESSION['username']) && !isset($_SESSION['user_id']) && !isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'] ?? '';
$is_logged_in = true;

/* =========================================
   DATABASE CONNECTION
========================================= */

$conn = antickets_db_connect();
require_once __DIR__ . '/includes/verification.php';

/* =========================================
   HELPERS & DATA FETCH
========================================= */

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$message = '';
$message_type = '';

// Fetch current user row from 'login' table
$stmt = $conn->prepare("SELECT * FROM login WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc() ?: [];

$user_id = (int)($user['id'] ?? ($_SESSION['id'] ?? 0));
$notifications = [];
if ($user_id > 0) {
    $nq = $conn->prepare("SELECT id, title, message, type, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
    if ($nq) { $nq->bind_param("i", $user_id); $nq->execute(); $nr = $nq->get_result(); while ($row = $nr->fetch_assoc()) { $notifications[] = $row; } $nq->close(); }
}

// Initialize session DOB if not present
if (!isset($_SESSION['dob'])) {
    $_SESSION['dob'] = '';
}

/* =========================================
   PROCESS FORM SUBMISSION
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !antickets_verify_csrf()) {
    $message = 'Invalid security token. Please refresh and try again.';
    $message_type = 'error';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_verification'])) {

    if ($user_id > 0 && !empty($user['email'])) {
        $verify = antickets_send_verification_email(
            $conn,
            $user_id,
            (string)$user['email'],
            (string)($user['fullname'] ?? $username),
            'profile.php'
        );

        if ($verify['ok']) {
            $message = 'Verification email sent. Please check your inbox.';
            $message_type = 'success';
        } else {
            $message = 'We could not send the verification email right now. Please try again in a moment.';
            $message_type = 'error';
            error_log('ANTICKETS profile verification email failed: ' . $verify['error']);
        }
    }

} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $dob      = trim($_POST['dob'] ?? '');
    $_SESSION['dob'] = $dob;

    $old_password     = $_POST['old_password'] ?? '';
    $new_password     = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $has_error = false;
    $email_changed = strcasecmp($email, $user['email'] ?? '') !== 0;
    $new_email_verified = $email_changed ? 0 : null;

    // Validate email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $message_type = "error";
        $has_error = true;
    } elseif ($email_changed) {
        $chk = $conn->prepare("SELECT id FROM login WHERE email = ? AND id <> ? LIMIT 1");
        $chk->bind_param("si", $email, $user_id);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows > 0) {
            $message = "That email is already registered to another account.";
            $message_type = "error";
            $has_error = true;
        }
        $chk->close();
    }

    // Validate strong password when changing it
    if (!$has_error && !empty($new_password)) {
        $db_pw = (string)($user['password'] ?? '');
        $pw_info = password_get_info($db_pw);
        $is_hashed = ($pw_info['algo'] ?? null) !== null;
        $old_ok = $is_hashed
            ? password_verify($old_password, $db_pw)
            : ($db_pw !== '' && hash_equals($db_pw, $old_password));

        if (!$old_ok) {
            $message = "Incorrect old password.";
            $message_type = "error";
            $has_error = true;
        } elseif ($new_password !== $confirm_password) {
            $message = "New passwords do not match.";
            $message_type = "error";
            $has_error = true;
        } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}$/', $new_password)) {
            $message = "Password must be at least 8 characters and include uppercase, lowercase, number, and special character.";
            $message_type = "error";
            $has_error = true;
        }
    }

    if (!$has_error && $user_id > 0) {
        if (!empty($new_password)) {
            $hashed_new_password = password_hash($new_password, PASSWORD_DEFAULT);
            $update_stmt = $conn->prepare("UPDATE login SET fullname = ?, email = ?, password = ?, email_verified = COALESCE(?, email_verified) WHERE id = ?");
            $update_stmt->bind_param("sssii", $fullname, $email, $hashed_new_password, $new_email_verified, $user_id);
        } else {
            $update_stmt = $conn->prepare("UPDATE login SET fullname = ?, email = ?, email_verified = COALESCE(?, email_verified) WHERE id = ?");
            $update_stmt->bind_param("ssii", $fullname, $email, $new_email_verified, $user_id);
        }
        $update_stmt->execute();
        $update_stmt->close();

        $_SESSION['email'] = $email;

        if ($email_changed) {
            $_SESSION['email_verified'] = 0;
            $verify = antickets_send_verification_email($conn, $user_id, $email, $fullname, 'profile.php');
            $mailResult = ['ok' => $verify['ok']];
            if (!$verify['ok']) error_log('ANTICKETS profile email verification failed: ' . $verify['error']);
        }

        if (!empty($new_password)) {
            $n_token = bin2hex(random_bytes(16));
            $n_stmt = $conn->prepare("INSERT INTO password_resets (email, token, status, expires_at) VALUES (?, ?, 'completed', NOW())");
            $n_stmt->bind_param("ss", $email, $n_token);
            $n_stmt->execute();
            $n_stmt->close();

            if ($user_id > 0) {
                $nt='Password changed'; $nm='Your account password was changed from your profile.'; $nty='security';
                $nn = $conn->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)");
                if ($nn) { $nn->bind_param("isss", $user_id, $nt, $nm, $nty); $nn->execute(); $nn->close(); }
            }
        }

        if ($email_changed) {
            $message = $mailResult['ok']
                ? "Profile updated. We sent a verification link to your new email. Verification is required before you can pay for tickets."
                : "Profile updated, but the verification email could not be sent. Please try again from Account Settings.";
        } else {
            $message = !empty($new_password) ? "Profile and password updated successfully!" : "Profile details updated successfully!";
        }
        $message_type = "success";
    }

    // Refresh user data from DB to immediately display updated info
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc() ?: [];
}

$first_name = !empty($user['fullname']) ? explode(' ', trim($user['fullname']))[0] : $username;
$is_verified = !empty($user['email_verified']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Profile | ANTICKETS</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Lora:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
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
        }

        body {
            font-family: "DM Sans", sans-serif;
            background: var(--background);
            color: var(--navy);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        a { text-decoration: none; color: inherit; }
        button, input { font-family: inherit; }
        button { cursor: pointer; }

        /* Navigation Header */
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

        .logo { display: inline-flex; align-items: center; flex-shrink: 0; }
        .logo img { width: 160px; height: 58px; object-fit: contain; }

        .nav-links { display: flex; align-items: center; gap: 34px; margin-left: auto; }
        .nav-link { color: #E7EAF1; font-size: 12px; font-weight: 700; letter-spacing: 1px; padding: 12px 0; transition: color .2s; }
        .nav-link:hover { color: white; }

        .nav-actions { display: flex; align-items: center; gap: 16px; }
        .login-btn {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 12px 18px;
            border-radius: 8px;
            background: var(--yellow);
            color: var(--navy);
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap;
        }

        /* Title / Breadcrumb Bar */
        .title-bar {
            background: var(--cream);
            border-bottom: 1px solid #D9E2EC;
            padding: 20px 0;
        }

        .title-inner {
            max-width: 1280px;
            margin: auto;
            padding: 0 30px;
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .back-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: white;
            border: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--navy);
            transition: .2s;
        }

        .back-btn:hover { background: var(--red); color: white; border-color: var(--red); }

        .title-inner h1 {
            font-family: "Lora", serif;
            font-size: 26px;
            font-weight: 700;
        }

        /* Main Profile Layout */
        .main-container {
            flex: 1;
            width: 100%;
            max-width: 1280px;
            margin: 0 auto;
            padding: 40px 30px 80px;
        }

        .profile-wrapper {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 30px;
            align-items: start;
        }

        .profile-wrapper > * { min-width: 0; }

        .profile-stack {
            display: flex;
            flex-direction: column;
            gap: 24px;
            min-width: 0;
        }

        /* Left Navigation Sidebar */
        .profile-sidebar {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 24px;
            box-shadow: var(--shadow);
        }

        .welcome-box {
            padding-bottom: 20px;
            margin-bottom: 20px;
            border-bottom: 1px solid var(--border);
        }

        .welcome-box small {
            font-size: 11px;
            font-weight: 800;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 1px;
            display: block;
            margin-bottom: 4px;
        }

        .welcome-title {
            font-family: "Lora", serif;
            font-size: 22px;
            font-weight: 700;
            color: var(--navy);
            word-break: break-word;
        }

        .sidebar-menu {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .menu-item a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            border-radius: 8px;
            color: var(--navy);
            font-size: 13px;
            font-weight: 700;
            transition: .2s;
        }

        .menu-item a:hover {
            background: var(--cream);
            color: var(--red);
        }

        .menu-item.active a {
            background: var(--navy);
            color: white;
        }

        .menu-item a i {
            width: 18px;
            text-align: center;
            font-size: 14px;
        }

        /* Profile Content Panel */
        .profile-content {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 32px;
            box-shadow: var(--shadow);
        }

        .profile-content-title {
            font-family: "Lora", serif;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 24px;
            color: var(--navy);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Feedback Alerts */
        .alert-message {
            padding: 14px 18px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-message.success { background: #E6F4EA; color: #137333; border: 1px solid #CEEAD6; }
        .alert-message.error { background: #FFE9D6; color: #E67400; border: 1px solid #FFE9D6; }

        /* Form Grid */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px 24px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group label {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--muted);
        }

        .form-control {
            width: 100%;
            height: 48px;
            padding: 0 16px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--background);
            font-size: 13px;
            font-weight: 600;
            outline: none;
            color: var(--navy);
            transition: border-color .2s, background .2s;
        }

        .form-control::placeholder { color: var(--muted); opacity: 0.7; }
        .form-control:focus { border-color: var(--red); background: white; }

        .form-actions {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: flex-end;
        }

        .btn-save {
            height: 48px;
            padding: 0 32px;
            border: none;
            border-radius: 8px;
            background: var(--red);
            color: white;
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            transition: background .2s, transform .2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-save:hover { background: var(--red-dark); transform: translateY(-1px); }

        /* Email Verification */
        .verify-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .verify-email {
            font-size: 15px;
            font-weight: 700;
            color: var(--navy);
            word-break: break-word;
        }

        .verify-copy {
            margin-top: 6px;
            font-size: 13px;
            line-height: 1.6;
            color: var(--muted);
            max-width: 60ch;
        }

        .verify-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .5px;
            white-space: nowrap;
        }

        .verify-badge.verified { background: #E6F4EA; color: #137333; }
        .verify-badge.unverified { background: #FEF3C7; color: #92400E; }

        .btn-verify {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            min-height: 44px;
            padding: 0 20px;
            border: none;
            border-radius: 9px;
            background: var(--red);
            color: #fff;
            font-size: 13px;
            font-weight: 800;
            transition: background .2s;
        }

        .btn-verify:hover { background: var(--red-dark); }

        /* Responsive Breakpoints */
        @media (max-width: 950px) {
            .profile-wrapper { grid-template-columns: 1fr; }
            .form-grid { grid-template-columns: 1fr; }
        }

        @media (max-width: 768px) {
            .navbar-inner { min-height: 72px; padding: 0 16px; gap: 12px; }
            .logo img { width: 118px; height: 46px; }
            .nav-links { gap: 16px; }
            .nav-link { font-size: 11px; letter-spacing: .5px; }
            .login-btn { padding: 10px 13px; font-size: 11px; }
            .title-inner { padding: 0 16px; }
            .title-inner h1 { font-size: 21px; }
            .main-container { padding: 24px 16px 60px; }
            .profile-content { padding: 20px; border-radius: 12px; }
            .profile-content-title { font-size: 19px; margin-bottom: 18px; }
            .profile-sidebar { padding: 18px; border-radius: 12px; }
            .form-control { font-size: 16px; }
            .form-actions { justify-content: stretch; }
            .btn-save { width: 100%; justify-content: center; }
        }
    </style>
</head>

<body>

    <!-- NAVBAR HEADER -->
    <header class="navbar">
        <div class="navbar-inner">
            <a href="homelogin.php" class="logo">
                <img src="assets/images/antickets_logo.png" alt="ANTICKETS">
            </a>

            <nav class="nav-links">
                <a href="homelogin.php" class="nav-link">HOME</a>
                <a href="event.php" class="nav-link">EVENTS</a>
            </nav>

            <div class="nav-actions">
                <a href="profile.php" class="login-btn">
                    <i class="fa-regular fa-user"></i>
                    Account
                </a>
            </div>
        </div>
    </header>

    <!-- TITLE BAR -->
    <div class="title-bar">
        <div class="title-inner">
            <a href="homelogin.php" class="back-btn" title="Back to Home">
                <i class="fa-solid fa-arrow-left"></i>
            </a>
            <h1>Account Settings</h1>
        </div>
    </div>

    <!-- MAIN CONTAINER -->
    <main class="main-container">
        <div class="profile-wrapper">
            
            <!-- SIDEBAR MENU -->
            <aside class="profile-sidebar">
                <div class="welcome-box">
                    <small>Welcome back</small>
                    <h2 class="welcome-title"><?php echo e(strtoupper($first_name)); ?></h2>
                </div>

                <ul class="sidebar-menu">
                    <li class="menu-item active">
                        <a href="profile.php">
                            <i class="fa-regular fa-user"></i>
                            Profile Details
                        </a>
                    </li>
                    <li class="menu-item">
                        <a href="activetickets.php">
                            <i class="fa-solid fa-ticket"></i>
                            Active Tickets
                        </a>
                    </li>
                    <li class="menu-item">
                        <a href="eventhistory.php">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                            Order History
                        </a>
                    </li>
                    <li class="menu-item" style="margin-top: 12px; border-top: 1px solid var(--border); padding-top: 12px;">
                        <a href="logout.php" style="color: var(--red);">
                            <i class="fa-solid fa-right-from-bracket"></i>
                            Sign Out
                        </a>
                    </li>
                </ul>
            </aside>

            <!-- MAIN FORM PANEL -->
            <div class="profile-stack">
            <section class="profile-content">
                <h2 class="profile-content-title">
                    <i class="fa-regular fa-id-card" style="color: var(--red);"></i> Personal Information
                </h2>

                <?php if (!empty($message)): ?>
                    <div class="alert-message <?php echo e($message_type); ?>">
                        <i class="fa-solid <?php echo $message_type === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
                        <?php echo e($message); ?>
                    </div>
                <?php endif; ?>

                <form action="profile.php" method="POST">
                    <?php echo antickets_csrf_field(); ?>
                    <div class="form-grid">
                        <!-- Full Name -->
                        <div class="form-group">
                            <label for="name">Full Name</label>
                            <input type="text" id="name" name="name" class="form-control" placeholder="Enter full name" value="<?php echo e($user['fullname'] ?? ''); ?>">
                        </div>

                        <!-- Old Password -->
                        <div class="form-group">
                            <label for="old_password">Current Password</label>
                            <input type="password" id="old_password" name="old_password" class="form-control" placeholder="Required to set new password">
                        </div>

                        <!-- Email -->
                        <div class="form-group">
                            <label for="email">Email Address</label>
                            <input type="email" id="email" name="email" class="form-control" placeholder="Enter email" value="<?php echo e($user['email'] ?? ''); ?>">
                        </div>

                        <!-- New Password -->
                        <div class="form-group">
                            <label for="new_password">New Password</label>
                            <input type="password" id="new_password" name="new_password" class="form-control" placeholder="Leave blank to keep current" minlength="8" pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}" title="At least 8 characters with uppercase, lowercase, number, and special character">
                            <small style="color:#627D98; font-size:12px; display:block; margin-top:5px;">Use 8+ characters with uppercase, lowercase, number, and special character.</small>
                        </div>

                        <!-- Date of Birth -->
                        <div class="form-group">
                            <label for="dob">Date of Birth</label>
                            <input type="date" id="dob" name="dob" class="form-control" value="<?php echo e($_SESSION['dob'] ?? ''); ?>">
                        </div>

                        <!-- Confirm Password -->
                        <div class="form-group">
                            <label for="confirm_password">Confirm New Password</label>
                            <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Re-enter new password">
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn-save">
                            <i class="fa-solid fa-check"></i> Save Changes
                        </button>
                    </div>
                </form>
            </section>

            <section class="profile-content">
                <h2 class="profile-content-title">
                    <i class="fa-regular fa-envelope-open" style="color: var(--red);"></i> Email Verification
                </h2>

                <div class="verify-row">
                    <div>
                        <p class="verify-email"><?php echo e($user['email'] ?? ''); ?></p>
                        <p class="verify-copy">
                            <?php if ($is_verified): ?>
                                Your email address is verified. You can complete ticket payments.
                            <?php else: ?>
                                Verify your email to unlock payments and checkout. You can keep browsing and booking while it is unverified.
                            <?php endif; ?>
                        </p>
                    </div>

                    <span class="verify-badge <?php echo $is_verified ? 'verified' : 'unverified'; ?>">
                        <i class="fa-solid <?php echo $is_verified ? 'fa-circle-check' : 'fa-clock'; ?>"></i>
                        <?php echo $is_verified ? 'Verified' : 'Unverified'; ?>
                    </span>
                </div>

                <?php if (!$is_verified): ?>
                    <form method="POST" action="profile.php" style="margin-top:16px;">
                        <?php echo antickets_csrf_field(); ?>
                        <button type="submit" name="send_verification" value="1" class="btn-verify">
                            <i class="fa-solid fa-paper-plane"></i> Verify Email
                        </button>
                    </form>
                <?php endif; ?>
            </section>

            <section class="profile-content">
                <h3 class="section-title" style="margin-bottom:16px;"><i class="fa-regular fa-bell" style="color: var(--red);"></i> Notifications</h3>
                <?php if (empty($notifications)): ?>
                    <p style="color:#627D98;">No notifications yet.</p>
                <?php else: ?>
                    <div style="display:flex; flex-direction:column; gap:12px;">
                        <?php foreach ($notifications as $n): ?>
                            <div style="padding:14px 16px; border:1px solid #D9E2EC; border-radius:12px; background:<?php echo ((int)$n['is_read']===0)?'#F8FBFF':'#fff'; ?>;">
                                <div style="display:flex; justify-content:space-between; gap:12px; align-items:flex-start;">
                                    <strong style="color:#102A43;"><?php echo e($n['title']); ?></strong>
                                    <span style="font-size:12px; color:#627D98; white-space:nowrap;"><?php echo e($n['created_at']); ?></span>
                                </div>
                                <p style="margin:6px 0 0; color:#486581; font-size:14px; line-height:1.6;"><?php echo e($n['message']); ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
            </div>

        </div>
    </main>

</body>
</html>
<?php ob_end_flush(); ?>