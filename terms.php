<?php
ob_start();
require_once __DIR__ . '/includes/session.php';
antickets_session_start();

$is_logged_in = isset($_SESSION['username']) || isset($_SESSION['user_id']) || isset($_SESSION['user']);

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$home_link = 'homelogin.php';
$events_link = 'event.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terms & Conditions | ANTICKETS</title>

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
            font-size: 28px;
            font-weight: 700;
        }

        /* Main Workspace Container */
        .main-container {
            flex: 1;
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            padding: 50px 30px 80px;
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        /* Intro Welcome Notice Box */
        .intro-box {
            background: white;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 24px 30px;
            box-shadow: var(--shadow);
            font-size: 14px;
            line-height: 1.6;
            color: var(--muted);
        }

        .intro-box strong {
            color: var(--navy);
        }

        /* Terms Card Section */
        .term-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 32px 32px 32px 84px;
            box-shadow: var(--shadow);
            position: relative;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .term-icon {
            position: absolute;
            left: 28px;
            top: 32px;
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: var(--cream);
            border: 1px solid #D9E2EC;
            color: var(--red);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }

        .term-heading {
            font-family: "Lora", serif;
            font-size: 20px;
            font-weight: 700;
            color: var(--navy);
        }

        .term-text {
            font-size: 14px;
            line-height: 1.7;
            color: var(--muted);
        }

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
            .main-container { padding: 30px 20px; }
            .term-card { padding: 26px 20px 26px 68px; }
            .term-icon { left: 18px; top: 26px; width: 36px; height: 36px; font-size: 16px; }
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

    <!-- Title / Breadcrumb Bar -->
    <div class="title-bar">
        <div class="title-inner">
            <a href="<?php echo $home_link; ?>" class="back-btn" title="Back to Home">
                <i class="fa-solid fa-arrow-left"></i>
            </a>
            <h1>Terms & Conditions</h1>
        </div>
    </div>

    <!-- Main Workspace Container -->
    <main class="main-container">

        <!-- Welcome Introductory Box -->
        <div class="intro-box">
            Welcome to <strong>ANTICKETS</strong>, a ticketing management and reservation system that allows users to browse events, reserve tickets, manage purchases, and view transaction information. By using ANTICKETS, you agree to the following Terms and Conditions.
        </div>

        <!-- Term Item 1 -->
        <div class="term-card">
            <div class="term-icon">
                <i class="fa-solid fa-user-shield"></i>
            </div>
            <h2 class="term-heading">1. Account Registration and Security</h2>
            <p class="term-text">Users must provide accurate and complete information when creating an ANTICKETS account. Users are responsible for keeping their account information and login credentials secure and must not share their credentials with others.</p>
        </div>

        <!-- Term Item 2 -->
        <div class="term-card">
            <div class="term-icon">
                <i class="fa-regular fa-calendar-check"></i>
            </div>
            <h2 class="term-heading">2. Event Information and Availability</h2>
            <p class="term-text">ANTICKETS provides information such as event names, dates, schedules, venues, ticket categories, prices, and availability. Event details may change when necessary. Ticket availability is not guaranteed until a reservation or purchase has been successfully completed.</p>
        </div>

        <!-- Term Item 3 -->
        <div class="term-card">
            <div class="term-icon">
                <i class="fa-solid fa-ticket"></i>
            </div>
            <h2 class="term-heading">3. Ticket Reservation and Purchase</h2>
            <p class="term-text">Users may select available events and ticket types through the system. A reservation is considered confirmed after the required booking process has been successfully completed. Reserved tickets must be paid in full within 24 hours after the reservation is made. If payment is not completed within 24 hours, the reservation will be automatically cancelled and the tickets may be released for other users.</p>
        </div>

        <!-- Term Item 4 -->
        <div class="term-card">
            <div class="term-icon">
                <i class="fa-regular fa-credit-card"></i>
            </div>
            <h2 class="term-heading">4. Payment and Order Confirmation</h2>
            <p class="term-text">Users must provide the required payment information through the available payment method during checkout. A transaction is considered successful only after payment has been processed and confirmed. Users should review their order or reservation confirmation and report incorrect information to ANTICKETS Customer Service.</p>
        </div>

        <!-- Term Item 5 -->
        <div class="term-card">
            <div class="term-icon">
                <i class="fa-solid fa-rotate-left"></i>
            </div>
            <h2 class="term-heading">5. Cancellation, Refunds, and Event Changes</h2>
            <p class="term-text">All ticket purchases are considered final once confirmed. Refunds or event date alterations are subject to the specific organizer's policies and system administration approval in the event of unforeseen cancellations.</p>
        </div>

        <!-- Term Item 6 -->
        <div class="term-card">
            <div class="term-icon">
                <i class="fa-solid fa-id-card"></i>
            </div>
            <h2 class="term-heading">6. Purchased Tickets and User Responsibility</h2>
            <p class="term-text">Ticket holders are responsible for presenting their digital E-Ticket or QR pass at the venue entrance. ANTICKETS is not liable for unauthorized copies or duplicated passes shared outside the platform.</p>
        </div>

        <!-- Term Item 7 -->
        <div class="term-card">
            <div class="term-icon">
                <i class="fa-solid fa-ban"></i>
            </div>
            <h2 class="term-heading">7. Prohibited Activities & System Availability</h2>
            <p class="term-text">Users must not create fraudulent reservations, provide false information, misuse another user's account, interfere with the system, or perform activities that may affect the operation or security of ANTICKETS. ANTICKETS processes personal information according to its Privacy Policy and applicable provisions of the Data Privacy Act of 2012. Temporary service interruptions may occur due to maintenance, technical issues, updates, or circumstances beyond the system's control.</p>
        </div>

        <!-- Term Item 8 -->
        <div class="term-card">
            <div class="term-icon">
                <i class="fa-regular fa-comments"></i>
            </div>
            <h2 class="term-heading">8. Customer Support and Acceptance of Terms</h2>
            <p class="term-text">For questions, concerns, or assistance regarding ANTICKETS services, users may contact ANTICKETS Online Customer Service through the official website. By registering, browsing events, making reservations, purchasing tickets, or using ANTICKETS services, users acknowledge that they have read, understood, and agreed to these Terms and Conditions.</p>
        </div>

    </main>

    <!-- Footer Bar -->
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