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
    <title>About Us | ANTICKETS</title>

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

        /* Main Content Container */
        .main-container {
            flex: 1;
            max-width: 1280px;
            width: 100%;
            margin: 0 auto;
            padding: 50px 30px 80px;
        }

        /* Content Grid */
        .content-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 40px;
            align-items: center;
        }

        /* Left Card - Get to Know Us */
        .about-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 44px;
            box-shadow: var(--shadow);
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .card-subheading {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: var(--red);
            margin-bottom: 6px;
        }

        .card-heading {
            font-family: "Lora", serif;
            font-size: 32px;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 20px;
        }

        .card-description {
            font-size: 15px;
            line-height: 1.7;
            color: var(--muted);
        }

        .card-description strong {
            color: var(--navy);
        }

        /* Right Section - We Offer */
        .offers-section {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .offers-title {
            font-family: "Lora", serif;
            font-size: 24px;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 10px;
        }

        .offer-item {
            background: white;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px 24px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: flex-start;
            gap: 20px;
            transition: transform 200ms cubic-bezier(0.23, 1, 0.32, 1), border-color 160ms ease;
        }

        .offer-item:hover {
            transform: translateY(-2px);
            border-color: var(--tan);
        }

        .offer-icon-box {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            background: var(--cream);
            border: 1px solid #D9E2EC;
            color: var(--red);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 20px;
        }

        .offer-content h3 {
            font-family: "Lora", serif;
            font-size: 18px;
            font-weight: 600;
            color: var(--navy);
            margin-bottom: 6px;
        }

        .offer-content p {
            font-size: 13px;
            line-height: 1.6;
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

        @media (max-width: 950px) {
            .content-grid { grid-template-columns: 1fr; }
            .about-card { padding: 32px; }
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
            <h1>About Us</h1>
        </div>
    </div>

    <!-- Main Content Container -->
    <main class="main-container">

        <!-- Content Grid -->
        <div class="content-grid">

            <!-- Left Card -->
            <div class="about-card">
                <div class="card-subheading">We are ANTICKETS</div>
                <h2 class="card-heading">Get to Know Us</h2>
                <p class="card-description">
                    <strong>ANTICKETS</strong> is a modern event ticketing platform designed to make discovering, reserving, and purchasing tickets simple and convenient. From exciting sports competitions to unforgettable concerts, theater shows, and live performances, we bring people closer to the events they love.
                </p>
            </div>

            <!-- Right Offers Section -->
            <div class="offers-section">
                <h2 class="offers-title">What We Stand For</h2>

                <!-- Offer 1 -->
                <div class="offer-item">
                    <div class="offer-icon-box">
                        <i class="fa-solid fa-scale-balanced"></i>
                    </div>
                    <div class="offer-content">
                        <h3>Honesty & Fairness</h3>
                        <p>We value fair ticketing practices and aim to provide a reliable experience for every customer.</p>
                    </div>
                </div>

                <!-- Offer 2 -->
                <div class="offer-item">
                    <div class="offer-icon-box">
                        <i class="fa-regular fa-file-lines"></i>
                    </div>
                    <div class="offer-content">
                        <h3>Clarity & Transparency</h3>
                        <p>We provide clear event information, ticket prices, and reservation details so customers can make informed decisions.</p>
                    </div>
                </div>

                <!-- Offer 3 -->
                <div class="offer-item">
                    <div class="offer-icon-box">
                        <i class="fa-solid fa-users"></i>
                    </div>
                    <div class="offer-content">
                        <h3>Focus on Customers</h3>
                        <p>We prioritize the needs of our customers by making ticket reservations easy, accessible, and convenient.</p>
                    </div>
                </div>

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