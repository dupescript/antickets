<?php
ob_start();
require_once __DIR__ . '/includes/config.php';
antickets_session_start();

// Set default timezone matching forgot.php
date_default_timezone_set('Asia/Manila');

// Database Connection
$conn = antickets_db_connect();

$token = trim($_GET['token'] ?? '');
$status_message = '';
$status_type = '';
$valid_token = false;
$email = '';

// Step 1: Validate Token
if (!empty($token)) {
    $stmt = $conn->prepare("SELECT email, expires_at FROM password_resets WHERE token = ? AND status = 'approved'");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $row = $result->fetch_assoc();
        
        // Accurate expiration check using explicit timestamps
        $expiry_timestamp = strtotime($row['expires_at']);
        $current_timestamp = time();

        if ($expiry_timestamp > $current_timestamp) {
            $valid_token = true;
            $email = $row['email'];
        } else {
            $status_message = "This password reset link has expired. Please request a new one.";
            $status_type = "error";
        }
    } else {
        $status_message = "This password reset link is invalid or has expired.";
        $status_type = "error";
    }
} else {
    $status_message = "No reset token provided.";
    $status_type = "error";
}

// Step 2: Process New Password Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid_token) {
    $new_password     = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (!antickets_verify_csrf()) {
        $status_message = "Invalid security token. Please refresh and try again.";
        $status_type = "error";
    } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}$/', $new_password)) {
        $status_message = "Password must be at least 8 characters and include uppercase, lowercase, number, and special character.";
        $status_type = "error";
    } elseif ($new_password !== $confirm_password) {
        $status_message = "Passwords do not match.";
        $status_type = "error";
    } else {
        // Hash password before updating the login table
        $new_password = password_hash($new_password, PASSWORD_DEFAULT);
        $update_stmt = $conn->prepare("UPDATE login SET password = ? WHERE email = ?");
        $update_stmt->bind_param("ss", $new_password, $email);

        if ($update_stmt->execute()) {
            // Keep row as 'completed' so the admin gets a notification
            $del_stmt = $conn->prepare("UPDATE password_resets SET status = 'completed' WHERE email = ?");
            $del_stmt->bind_param("s", $email);
            $del_stmt->execute();

            $uidStmt = $conn->prepare("SELECT id FROM login WHERE email = ? LIMIT 1");
            if ($uidStmt) {
                $uidStmt->bind_param("s", $email);
                $uidStmt->execute();
                $urow = $uidStmt->get_result()->fetch_assoc();
                $uidStmt->close();
                if ($urow) {
                    $uid = (int)$urow['id'];
                    $nt = 'Password changed';
                    $nm = 'Your account password was changed successfully.';
                    $nty = 'security';
                    $n = $conn->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)");
                    if ($n) { $n->bind_param("isss", $uid, $nt, $nm, $nty); $n->execute(); $n->close(); }
                }
            }

            $status_message = "Password updated successfully! You can now log in.";
            $status_type = "success";
            $valid_token = false; // Hide password form after successful reset
        } else {
            $status_message = "Failed to update password. Please try again.";
            $status_type = "error";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | ANTICKETS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Lora:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root {
            --red: #FF8A00; --red-dark: #E67400; --yellow: #FF8A00;
            --cream: #F4F7FA; --navy: #102A43; --blue: #1976D2;
            --white: #FFFFFF; --background: #F4F7FA; --border: #D9E2EC; --muted: #627D98;
            --shadow: 0 8px 28px rgba(17, 30, 58, .055);
        }
        * { margin:0; padding:0; box-sizing:border-box; }
        body { font-family:"DM Sans",sans-serif; background:var(--background); color:var(--navy); min-height:100vh; display:flex; flex-direction:column; }
        a { text-decoration:none; color:inherit; } button,input { font-family:inherit; }
        .navbar { background:var(--navy); position:sticky; top:0; width:100%; z-index:1000; box-shadow:0 2px 12px rgba(17,30,58,0.08); }
        .navbar-inner { max-width:1400px; min-height:86px; margin:auto; padding:0 42px; display:flex; align-items:center; justify-content:space-between; gap:35px; }
        .logo { display:inline-flex; align-items:center; flex-shrink:0; } .logo img { width:160px; height:58px; object-fit:contain; }
        .nav-links { display:flex; align-items:center; gap:34px; margin-left:auto; }
        .nav-link { color:#E7EAF1; font-size:12px; font-weight:700; letter-spacing:1px; padding:12px 0; transition:color .2s; } .nav-link:hover { color:white; }
        .nav-actions { display:flex; align-items:center; gap:16px; }
        .login-btn { display:inline-flex; align-items:center; gap:9px; padding:12px 18px; border-radius:8px; background:var(--yellow); color:var(--navy); font-size:12px; font-weight:800; white-space:nowrap; }
        .main-container { flex:1; display:flex; justify-content:center; align-items:flex-start; padding:70px 20px 60px; }
        .card { background:white; border:1px solid var(--border); border-radius:16px; width:100%; max-width:480px; padding:40px; box-shadow:var(--shadow); text-align:center; }
        .card-header { margin-bottom:28px; }
        .welcome-text { font-size:11px; font-weight:800; letter-spacing:1.5px; text-transform:uppercase; color:var(--red); margin-bottom:6px; }
        .title-text { font-family:"Lora",serif; font-size:30px; font-weight:700; color:var(--navy); }
        .form-group { text-align:left; margin-bottom:20px; }
        .form-group label { display:block; font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:.5px; color:var(--muted); margin-bottom:8px; }
        .form-group input { width:100%; height:48px; padding:0 16px; border:1px solid var(--border); border-radius:8px; background:var(--background); font-size:13px; font-weight:600; color:var(--navy); outline:none; transition:border-color .2s, background .2s; }
        .form-group input:focus { border-color:var(--red); background:white; }
        .btn-submit { width:100%; height:50px; border:none; border-radius:10px; background:var(--red); color:white; font-size:13px; font-weight:800; letter-spacing:1px; text-transform:uppercase; cursor:pointer; margin-top:10px; margin-bottom:20px; transition:background .2s, transform .2s; }
        .btn-submit:hover { background:var(--red-dark); transform:translateY(-1px); }
        .status-box { padding:12px 16px; border-radius:10px; font-size:14px; font-weight:600; margin-bottom:18px; line-height:1.5; text-align:left; }
        .status-box.success { background:#d1fae5; color:#065f46; border:1px solid #34d399; }
        .status-box.error { background:#fee2e2; color:#991b1b; border:1px solid #f87171; }
        .login-text { font-size:13px; color:var(--muted); } .login-text a { color:var(--red); font-weight:800; }
        .footer { background:var(--navy); color:white; margin-top:auto; }
        .footer-inner { max-width:1280px; margin:auto; padding:40px 30px; display:flex; align-items:center; justify-content:space-between; gap:20px; flex-wrap:wrap; }
        .footer-brand img { width:140px; height:50px; object-fit:contain; }
        .footer-links { display:flex; gap:30px; flex-wrap:wrap; }
        .footer-link { color:#B9C2D0; font-size:11px; font-weight:700; letter-spacing:1px; text-transform:uppercase; transition:color .2s; } .footer-link:hover { color:var(--yellow); }
        @media (max-width:768px){ .navbar-inner{flex-direction:column;padding:14px 20px;} .nav-links{margin-left:0;} .card{padding:30px 20px;} .footer-inner{flex-direction:column;text-align:center;} .footer-links{justify-content:center;gap:16px;} }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="navbar-inner">
            <a href="homelogin.php" class="logo"><img src="assets/images/antickets_logo.png" alt="ANTICKETS"></a>
            <nav class="nav-links">
                <a href="homelogin.php" class="nav-link">HOME</a>
                <a href="event.php" class="nav-link">EVENTS</a>
            </nav>
            <div class="nav-actions">
                <a href="login.php" class="login-btn"><i class="fa-regular fa-user"></i> Login / Sign Up</a>
            </div>
        </div>
    </header>
    <main class="main-container">
        <div class="card">
            <div class="card-header">
                <div class="welcome-text">Account Security</div>
                <div class="title-text">Reset Password</div>
            </div>
            <?php if (!empty($status_message)): ?>
                <div class="status-box <?php echo $status_type === 'success' ? 'success' : 'error'; ?>">
                    <?php echo htmlspecialchars($status_message); ?>
                    <?php if ($status_type === 'success'): ?>
                        <div style="margin-top:8px;"><a href="login.php" style="color:#065f46; font-weight:800; text-decoration:underline;">Go to Login</a></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($valid_token): ?>
                <form method="POST" action="reset_password.php?token=<?php echo htmlspecialchars(urlencode($token)); ?>">
                    <?php echo antickets_csrf_field(); ?>
                    <div class="form-group">
                        <label for="password">New Password</label>
                        <input type="password" id="password" name="password" placeholder="Enter new password" required>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm new password" required>
                    </div>
                    <button type="submit" class="btn-submit">Reset Password</button>
                </form>
            <?php elseif ($status_type !== 'success'): ?>
                <p class="login-text"><a href="forgot.php">Request a new reset link</a></p>
            <?php endif; ?>
            <p class="login-text" style="margin-top:10px;"><a href="login.php">Back to Login</a></p>
        </div>
    </main>
    <footer class="footer">
        <div class="footer-inner">
            <a href="homelogin.php" class="footer-brand"><img src="assets/images/antickets_logo.png" alt="ANTICKETS"></a>
            <div class="footer-links">
                <a href="about.php" class="footer-link">About Us</a>
                <a href="contact.php" class="footer-link">Contact Us</a>
                <a href="faqs.php" class="footer-link">FAQs</a>
                <a href="privacy.php" class="footer-link">Privacy Policy</a>
                <a href="terms.php" class="footer-link">Terms & Conditions</a>
            </div>
        </div>
    </footer>
</body>
</html>
<?php ob_end_flush(); ?>

