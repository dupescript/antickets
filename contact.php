<?php
ob_start();
require_once __DIR__ . '/includes/session.php';
antickets_session_start();

$is_logged_in = isset($_SESSION['username']) || isset($_SESSION['user_id']) || isset($_SESSION['user']);

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$notice = '';
$notice_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!antickets_verify_csrf()) {
        $notice = "Invalid security token. Please refresh and try again.";
        $notice_type = "error";
    } else {
    $name    = trim($_POST['name'] ?? '');
    $email   = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (!empty($name) && !empty($email) && !empty($message)) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $notice = "Please enter a valid email address.";
            $notice_type = "error";
        } else {
            define('ANTICKETS_LAZY_DB', true);
            require_once __DIR__ . '/includes/config.php';
            $conn = antickets_db_connect(false);
            if (!$conn || $conn->connect_error) {
                $notice = "Could not send message right now. Please try again.";
                $notice_type = "error";
            } else {
                $stmt = $conn->prepare("INSERT INTO support_messages (name, email, subject, message, status) VALUES (?, ?, ?, ?, 'Open')");
                $stmt->bind_param("ssss", $name, $email, $subject, $message);
                if ($stmt->execute()) {
                    $notice = "Thank you for getting in touch! Your message was sent to support.";
                    $notice_type = "success";
                } else {
                    $notice = "Could not send message right now. Please try again.";
                    $notice_type = "error";
                }
                $stmt->close();
                $conn->close();
            }
        }
    } else {
        $notice = "Please fill in all required fields.";
        $notice_type = "error";
    }
    }
}

$home_link = 'homelogin.php';
$events_link = 'event.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us | ANTICKETS</title>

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
        button, input, textarea { font-family: inherit; }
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
        .nav-link { color: #E7EAF1; font-size: 12px; font-weight: 700; letter-spacing: 1px; min-height: 44px; display: inline-flex; align-items: center; padding: 10px 0; transition: color 160ms ease; }
        .nav-link:hover { color: white; }

        .nav-actions { display: flex; align-items: center; gap: 16px; }
        .login-btn {
            display: inline-flex;
            align-items: center;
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
        .login-btn:active { transform: scale(0.97); }

        /* Title / Breadcrumb Bar */
        .title-bar {
            background: var(--cream);
            border-bottom: 1px solid #D9E2EC;
            padding: 24px 0;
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
            width: 44px;
            height: 44px;
            min-width: 44px;
            min-height: 44px;
            border-radius: 50%;
            background: white;
            border: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--navy);
            transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1), background-color 160ms ease, color 160ms ease, border-color 160ms ease;
        }

        .back-btn:hover { background: var(--red); color: white; border-color: var(--red); }
        .back-btn:active { transform: scale(0.97); }

        .title-inner h1 {
            font-family: "Lora", serif;
            font-size: 28px;
            font-weight: 700;
        }

        /* Main Workspace Container */
        .main-container {
            flex: 1;
            max-width: 1280px;
            width: 100%;
            margin: 0 auto;
            padding: 50px 30px 80px;
        }

        .contact-grid {
            display: grid;
            grid-template-columns: 1fr 1.2fr;
            gap: 40px;
            align-items: start;
        }

        /* Left Info Column */
        .contact-info-panel {
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        .info-card-main {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 36px;
            box-shadow: var(--shadow);
        }

        .info-card-main .sub-title {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: var(--red);
            margin-bottom: 6px;
        }

        .info-card-main h2 {
            font-family: "Lora", serif;
            font-size: 28px;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 14px;
        }

        .info-card-main p {
            font-size: 14px;
            line-height: 1.6;
            color: var(--muted);
        }

        .info-channels {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .channel-item {
            background: white;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px 24px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .channel-icon {
            width: 46px;
            height: 46px;
            border-radius: 10px;
            background: var(--cream);
            border: 1px solid #D9E2EC;
            color: var(--red);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            flex-shrink: 0;
        }

        .channel-details small {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--muted);
            display: block;
            margin-bottom: 2px;
        }

        .channel-details strong {
            font-size: 14px;
            color: var(--navy);
        }

        /* Right Form Panel */
        .contact-form-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 40px;
            box-shadow: var(--shadow);
        }

        .form-header { margin-bottom: 24px; }

        .form-header h2 {
            font-family: "Lora", serif;
            font-size: 24px;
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
            line-height: 1.4;
        }

        .status-box.success { background: #E6F4EA; color: #137333; border: 1px solid #CEEAD6; }
        .status-box.error { background: #FFE9D6; color: #E67400; border: 1px solid #FFE9D6; }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 20px;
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
            font-size: 16px;
            font-weight: 600;
            color: var(--navy);
            outline: none;
            transition: border-color 160ms ease, background-color 160ms ease;
        }

        textarea.form-control {
            height: 130px;
            padding: 14px 16px;
            resize: vertical;
        }

        .form-control::placeholder { color: var(--muted); opacity: 0.7; }
        .form-control:focus { border-color: var(--red); background: white; }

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
            transition: background-color 160ms ease, transform 160ms cubic-bezier(0.23, 1, 0.32, 1);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-submit:hover { background: var(--red-dark); transform: translateY(-1px); }
        .btn-submit:active { transform: scale(0.97); }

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

        @media (max-width: 950px) {
            .contact-grid { grid-template-columns: 1fr; }
            .contact-form-card { padding: 30px 20px; }
        }

        @media (max-width: 768px) {
            .navbar-inner { flex-direction: column; padding: 14px 20px; gap: 12px; }
            .nav-links { margin-left: 0; }
            .main-container { padding: 30px 20px; }
            .footer-inner { flex-direction: column; text-align: center; }
            .footer-links { justify-content: center; gap: 16px; }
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

    <!-- Top Navigation Bar -->
    <header class="navbar">
        <div class="navbar-inner">
            <a href="<?php echo $home_link; ?>" class="logo">
                <img src="assets/images/antickets_logo.png" alt="ANTICKETS" width="160" height="58">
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

    <!-- Title / Breadcrumb Bar -->
    <div class="title-bar">
        <div class="title-inner">
            <a href="<?php echo $home_link; ?>" class="back-btn" title="Back to Home" aria-label="Back to Home">
                <i class="fa-solid fa-arrow-left"></i>
            </a>
            <h1>Contact Support</h1>
        </div>
    </div>

    <!-- Main Workspace -->
    <main class="main-container">
        <div class="contact-grid">

            <!-- Information Panel -->
            <div class="contact-info-panel">
                <div class="info-card-main">
                    <div class="sub-title">We're Here to Help</div>
                    <h2>Get in Touch</h2>
                    <p>We'd love to talk about how we can work together. Send us a message below and we'll respond as soon as possible.</p>
                </div>

                <div class="info-channels">
                    <div class="channel-item">
                        <div class="channel-icon">
                            <i class="fa-solid fa-envelope"></i>
                        </div>
                        <div class="channel-details">
                            <small>Email Support</small>
                            <strong>email@antickets.com</strong>
                        </div>
                    </div>

                    <div class="channel-item">
                        <div class="channel-icon">
                            <i class="fa-solid fa-phone"></i>
                        </div>
                        <div class="channel-details">
                            <small>Phone Line</small>
                            <strong>+1234 56789</strong>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Form Panel -->
            <div class="contact-form-card">
                <div class="form-header">
                    <h2>Send Us a Message</h2>
                </div>

                <?php if ($notice !== ''): ?>
                    <div class="status-box <?= e($notice_type); ?>">
                        <i class="fa-solid <?= $notice_type === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
                        <div><?= e($notice); ?></div>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <?php echo antickets_csrf_field(); ?>

                    <div class="form-group">
                        <label for="name">Name</label>
                        <input type="text" id="name" name="name" class="form-control" placeholder="Enter your full name" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" class="form-control" placeholder="Enter your email" required>
                    </div>

                    <div class="form-group">
                        <label for="subject">Subject</label>
                        <input type="text" id="subject" name="subject" class="form-control" placeholder="Enter your Subject">
                    </div>

                    <div class="form-group">
                        <label for="message">Message</label>
                        <textarea id="message" name="message" class="form-control" placeholder="Enter your message" required></textarea>
                    </div>

                    <button type="submit" class="btn-submit">
                        <i class="fa-solid fa-paper-plane"></i> Send Message
                    </button>

                </form>
            </div>

        </div>
    </main>

    <!-- Footer Bar -->
    <footer class="footer">
        <div class="footer-inner">
            <a href="<?php echo $home_link; ?>" class="footer-brand">
                <img src="assets/images/antickets_logo.png" alt="ANTICKETS" width="160" height="58">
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