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
    <title>Privacy Policy | ANTICKETS</title>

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
            width: 100%;
            max-width: 820px;
            margin: 0 auto;
            padding: 50px 30px 80px;
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        /* Policy Card Section */
        .policy-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 36px 36px 36px 88px;
            box-shadow: var(--shadow);
            position: relative;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .card-icon {
            position: absolute;
            left: 32px;
            top: 36px;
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

        .card-heading {
            font-family: "Lora", serif;
            font-size: 22px;
            font-weight: 700;
            color: var(--navy);
        }

        .card-text {
            font-size: 14px;
            line-height: 1.7;
            color: var(--muted);
            max-width: 68ch;
        }

        .policy-list {
            padding-left: 20px;
            font-size: 14px;
            line-height: 1.7;
            color: var(--navy);
            font-weight: 600;
            max-width: 68ch;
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
            .navbar-inner { flex-direction: column; padding: 14px 20px; gap: 12px; }
            .nav-links { margin-left: 0; }
            .main-container { padding: 30px 20px; }
            .policy-card { padding: 22px 20px; }
            .card-icon { position: static; margin-bottom: 4px; width: 38px; height: 38px; font-size: 16px; }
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
            <h1>Privacy & Policy</h1>
        </div>
    </div>

    <!-- Main Container -->
    <main class="main-container">

        <!-- Statement of Policy -->
        <div class="policy-card">
            <div class="card-icon">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <h2 class="card-heading">Statement of Policy</h2>
            <p class="card-text">
                ANTICKETS (the "Company" or "ANTICKETS") is committed to protecting the privacy of personal information you may provide us through this website (the "Site"). We recognize our responsibilities as a "Data Controller" under Republic Act No. 10173, otherwise known as the "Data Privacy Act of 2012". We believe it is important for you to understand how we collect, use, store, and protect your personal information. The terms of this Privacy Policy apply to all users of the Site. If you do not agree with the terms of this Privacy Policy, you should immediately stop using the Site. Your continued use of the Site shall be construed as your acceptance of the terms of this Privacy Policy.
            </p>
        </div>

        <!-- Personal Information -->
        <div class="policy-card">
            <div class="card-icon">
                <i class="fa-regular fa-user"></i>
            </div>
            <h2 class="card-heading">Personal Information</h2>
            <p class="card-text">
                Personal information refers to any information that can be used to identify an individual. ANTICKETS may request personal information whenever you interact with our website, use our services, make a reservation, purchase tickets, or contact us regarding inquiries, concerns, or requests.
            </p>
            <p class="card-text">
                Providing your personal information is voluntary. However, choosing not to provide the requested information may prevent ANTICKETS from properly processing your reservation, ticket purchases, requests, or inquiries, and from providing our services available through the system.
            </p>
            <p class="card-text">
                ANTICKETS may collect the following personal information that you voluntarily provide when submitting inquiries, complaints, requests, reservations, or other transactions through the system:
            </p>
            <ul class="policy-list">
                <li>Full Name</li>
                <li>Email Address</li>
            </ul>
        </div>

        <!-- Use and Disclosure -->
        <div class="policy-card">
            <div class="card-icon">
                <i class="fa-regular fa-file-lines"></i>
            </div>
            <h2 class="card-heading">Use and Disclosure of Information</h2>
            <p class="card-text">
                The personal information collected by ANTICKETS is used for reservation transaction processing, and addressing customer concerns and requests. The information may be handled by authorized personnel within ANTICKETS to properly review concerns, forward them to the appropriate department when necessary, and provide users with relevant updates, notifications, or responses in a proper and timely manner, in accordance with the Data Privacy Act of 2012.
            </p>
            <p class="card-text">
                ANTICKETS may share or process personal information with authorized third parties when necessary to provide and improve its ticketing, reservation, and customer support services. Any collection, use, storage, or sharing of personal information will be carried out in accordance with this Privacy Policy and the Data Privacy Act of 2012.
            </p>
        </div>

        <!-- Access, Correction and Opt-out -->
        <div class="policy-card">
            <div class="card-icon">
                <i class="fa-solid fa-sliders"></i>
            </div>
            <h2 class="card-heading">Access, Correction and Opt-out</h2>
            <p class="card-text">
                You have the right to request access to, correction of, or updating of your personal data stored within our system. Users may manage their personal profile details or request account information updates through their account dashboard or by reaching out to our support team.
            </p>
        </div>

        <!-- Feedback on Privacy Notice -->
        <div class="policy-card">
            <div class="card-icon">
                <i class="fa-regular fa-comments"></i>
            </div>
            <h2 class="card-heading">Feedback on our Privacy Notice</h2>
            <p class="card-text">
                If you have any questions, concerns, comments, or feedback regarding this Privacy Policy, you may contact the ANTICKETS Customer Service Team through the official customer support channels provided on our website. Our customer service team will assist you with your concerns and inquiries regarding your personal information and the use of our services.
            </p>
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