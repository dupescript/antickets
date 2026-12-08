<?php
ob_start();
require_once __DIR__ . '/includes/config.php';
antickets_session_start();

// Set default timezone
date_default_timezone_set('Asia/Manila');

// Check if user is logged in
$is_logged_in = isset($_SESSION['username']) || isset($_SESSION['user_id']) || isset($_SESSION['user']);

// Database Connection
$conn = antickets_db_connect();

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$status_message = '';
$status_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!antickets_verify_csrf()) {
        $status_message = "Invalid security token. Please refresh and try again.";
        $status_type = "error";
    } else {
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email'] ?? '');

    // Validate email format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $status_message = "Please enter a valid email address.";
        $status_type = "error";
    } else {
        // Check if user exists in the 'login' table
        $stmt = $conn->prepare("SELECT id, username, email FROM login WHERE username = ? AND email = ?");
        $stmt->bind_param("ss", $username, $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            // Generate cryptographically secure token
            $token = bin2hex(random_bytes(32));
            // Expiry set 1 hour from now
            $expires_at = date('Y-m-d H:i:s', time() + 3600);

            // Clear previous requests for this email
            $del_stmt = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
            $del_stmt->bind_param("s", $email);
            $del_stmt->execute();
            $del_stmt->close();

            // Insert new request with status = 'pending'
            $ins_stmt = $conn->prepare("INSERT INTO password_resets (email, token, status, expires_at) VALUES (?, ?, 'pending', ?)");
            $ins_stmt->bind_param("sss", $email, $token, $expires_at);

            if ($ins_stmt->execute()) {
                $status_message = "Your password reset request has been submitted to the administrator for approval.";
                $status_type = "success";
            } else {
                $status_message = "An error occurred while submitting your request. Please try again.";
                $status_type = "error";
            }
            $ins_stmt->close();
        } else {
            // Standard generic message to prevent user enumeration
            $status_message = "Your password reset request has been submitted to the administrator for approval.";
            $status_type = "success";
        }
        $stmt->close();
    }
    }
}

$home_link = 'homelogin.php';
$events_link = 'event.php';
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | ANTICKETS</title>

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

        /* Main Workspace Section */
        .main-container {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 70px 20px 60px;
        }

        .forgot-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            width: 100%;
            max-width: 480px;
            padding: 40px;
            box-shadow: var(--shadow);
            text-align: center;
        }

        .card-header { margin-bottom: 28px; }

        .card-header .welcome-text {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: var(--red);
            margin-bottom: 6px;
        }

        .card-header .title-text {
            font-family: "Lora", serif;
            font-size: 30px;
            font-weight: 700;
            color: var(--navy);
        }

        .status-box {
            padding: 14px 18px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
            text-align: left;
            line-height: 1.4;
        }
        
        .status-box.success { background: #E6F4EA; color: #137333; border: 1px solid #CEEAD6; }
        .status-box.error { background: #FFE9D6; color: #E67400; border: 1px solid #FFE9D6; }

        .form-group { text-align: left; margin-bottom: 20px; }

        .form-group label {
            display: block;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--muted);
            margin-bottom: 8px;
        }

        .form-group input {
            width: 100%;
            height: 48px;
            padding: 0 16px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--background);
            font-size: 13px;
            font-weight: 600;
            color: var(--navy);
            outline: none;
            transition: border-color 0.2s, background 0.2s;
        }

        .form-group input:focus { border-color: var(--red); background: white; }
        .form-group input::placeholder { color: var(--muted); opacity: 0.7; }

        .btn-submit {
            width: 100%;
            height: 50px;
            border: none;
            border-radius: 10px;
            background: var(--red);
            color: white;
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            cursor: pointer;
            margin-top: 10px;
            margin-bottom: 20px;
            transition: background 0.2s, transform 0.2s;
        }

        .btn-submit:hover { background: var(--red-dark); transform: translateY(-1px); }

        .back-login-text { font-size: 13px; color: var(--muted); }
        .back-login-text a { color: var(--red); text-decoration: none; font-weight: 800; }

        .back-login-text a {
            color: var(--red);
            text-decoration: none;
            font-weight: 800;
        }

        .back-login-text a:hover { text-decoration: underline; }

        /* Footer */
        .footer {
            background: var(--navy);
            color: white;
            margin-top: auto;
        }

        .footer-inner {
            max-width: 1280px;
            margin: auto;
            padding: 40px 30px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
        }

        .footer-brand img {
            width: 140px;
            height: 50px;
            object-fit: contain;
        }

        .footer-links {
            display: flex;
            gap: 30px;
            flex-wrap: wrap;
        }

        .footer-link {
            color: #B9C2D0;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            transition: color 0.2s;
        }

        .footer-link:hover { color: var(--yellow); }

        @media (max-width: 768px) {
            .navbar-inner { flex-direction: column; padding: 14px 20px; }
            .nav-links { margin-left: 0; }
            .forgot-card { padding: 30px 20px; }
            .footer-inner { flex-direction: column; text-align: center; }
            .footer-links { justify-content: center; gap: 16px; }
        }
    </style>
</head>

<body>

    <!-- Top Navigation Bar -->
    <header class="navbar">
        <div class="navbar-inner">
            <a href="<?php echo $home_link; ?>" class="logo">
                <img src="assets/images/antickets_logo.png" alt="ANTICKETS">
            </a>

            <nav class="nav-links">
                <a href="<?php echo $home_link; ?>" class="nav-link">HOME</a>
                <a href="<?php echo $events_link; ?>" class="nav-link">EVENTS</a>
            </nav>

            <div class="nav-actions">
                <a href="<?php echo $is_logged_in ? 'profile.php' : 'login.php'; ?>" class="login-btn">
                    <i class="fa-regular fa-user"></i>
                    <?php echo $is_logged_in ? 'Account' : 'Login / Sign Up'; ?>
                </a>
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <main class="main-container">
        <div class="forgot-card">

            <div class="card-header">
                <div class="welcome-text">Account Recovery</div>
                <div class="title-text">Reset Password</div>
            </div>

            <!-- Message Banner -->
            <?php if (!empty($status_message)): ?>
                <div class="status-box <?= e($status_type); ?>">
                    <i class="fa-solid <?= $status_type === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
                    <div><?= e($status_message); ?></div>
                </div>
            <?php endif; ?>

            <form action="" method="POST">
                <?php echo antickets_csrf_field(); ?>

                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" placeholder="Enter your registered username" required>
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" placeholder="Enter your registered email" required>
                </div>

                <div>
                    <input type="submit" class="btn-submit" value="Submit Request">
                </div>

                <p class="back-login-text">
                    Remember your password? <a href="login.php">Back to Login</a>
                </p>

            </form>

        </div>
    </main>

    <!-- Footer -->
    <footer class="footer">
        <div class="footer-inner">
            <a href="<?php echo $home_link; ?>" class="footer-brand">
                <img src="assets/images/antickets_logo.png" alt="ANTICKETS">
            </a>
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