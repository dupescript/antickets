<?php
ob_start();
require_once __DIR__ . '/includes/config.php';
antickets_session_start();

if (!isset($_SESSION['username']) && !isset($_SESSION['id']) && !isset($_SESSION['user_id']) && !isset($_SESSION['user'])) {
    $redir = 'eventsurvey.php' . (!empty($_GET['event_id']) ? ('?event_id=' . (int)$_GET['event_id']) : '');
    header("Location: login.php?redirect=" . urlencode($redir));
    exit();
}

$conn = antickets_db_connect();

$event_id = (int)($_GET['event_id'] ?? 0);
$user_id = (int)($_SESSION['id'] ?? $_SESSION['user_id'] ?? 0);
if ($user_id <= 0 && !empty($_SESSION['username'])) {
    $us = $conn->prepare("SELECT id FROM login WHERE username = ? LIMIT 1");
    if ($us) {
        $us->bind_param("s", $_SESSION['username']);
        $us->execute();
        $user_id = (int)($us->get_result()->fetch_assoc()['id'] ?? 0);
        $us->close();
    }
}
if ($user_id <= 0) {
    header("Location: login.php");
    exit();
}
$is_logged_in = true;

$notice = '';
$notice_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!antickets_verify_csrf()) {
        $notice = "Invalid security token. Please refresh and try again.";
        $notice_type = "error";
    } else {
        $overall_satisfaction = intval($_POST['overall_satisfaction'] ?? 0);
        $location             = intval($_POST['aspect_location'] ?? 0);
        $event_org            = intval($_POST['aspect_organization'] ?? 0);
        $ticket_process       = intval($_POST['aspect_ticket'] ?? 0);
        $venue                = intval($_POST['aspect_venue'] ?? 0);
        $experience           = intval($_POST['aspect_experience'] ?? 0);
        $feedback             = trim($_POST['feedback'] ?? '');

        if ($overall_satisfaction > 0) {
            try {
                $conn->query("CREATE TABLE IF NOT EXISTS event_surveys (
                    id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    event_id INT(11) NOT NULL DEFAULT 0,
                    user_id INT(11) NOT NULL,
                    overall_satisfaction INT(11) NOT NULL,
                    rating_location INT(11) NOT NULL DEFAULT 0,
                    rating_organization INT(11) NOT NULL DEFAULT 0,
                    rating_ticket_process INT(11) NOT NULL DEFAULT 0,
                    rating_venue INT(11) NOT NULL DEFAULT 0,
                    rating_experience INT(11) NOT NULL DEFAULT 0,
                    feedback TEXT DEFAULT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

                $stmt = $conn->prepare("INSERT INTO event_surveys (event_id, user_id, overall_satisfaction, rating_location, rating_organization, rating_ticket_process, rating_venue, rating_experience, feedback, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                if ($stmt) {
                    $stmt->bind_param("iiiiiiiis", $event_id, $user_id, $overall_satisfaction, $location, $event_org, $ticket_process, $venue, $experience, $feedback);
                    if ($stmt->execute()) {
                        $notice = "Thank you! Your feedback has been successfully submitted.";
                        $notice_type = "success";
                    } else {
                        $notice = "Failed to submit survey. Please try again.";
                        $notice_type = "error";
                    }
                    $stmt->close();
                } else {
                    $notice = "Failed to submit survey. Please try again.";
                    $notice_type = "error";
                }
            } catch (Throwable $e) {
                error_log('ANTICKETS survey error: ' . $e->getMessage());
                $notice = "Failed to submit survey. Please try again.";
                $notice_type = "error";
            }
        } else {
            $notice = "Please select an overall satisfaction rating.";
            $notice_type = "error";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Satisfaction Survey - ANTICKETS</title>
    <!-- Google Fonts: Fredoka & DM Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,100..1000;1,9..40,100..1000&family=Fredoka:wght@300..700&display=swap" rel="stylesheet">

    <style>
        :root {
            /* ANTICKETS Brand Palette */
            --marquee-red: #E67400;
            --ticket-yellow: #FF8A00;
            --popcorn-cream: #F4F7FA;
            --night-navy: #102A43;
            --retro-blue: #1976D2;
            --kraft-tan: #D9E2EC;
            --cinema-brown: #102A43;

            /* Visual Mappings */
            --bg-main: #ffffff;
            --navbar-bg: var(--night-navy);
            --text-dark: var(--cinema-brown);
            --ink: #102A43;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'DM Sans', sans-serif;
        }

        body {
            background-color: var(--bg-main);
            color: var(--text-dark);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            width: 100%;
            overflow-x: hidden;
        }

        /* Top Navigation Bar */
        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background-color: var(--navbar-bg);
            padding: 10px 24px;
            gap: 20px;
            width: 100%;
        }

        .logo {
            display: inline-block;
            line-height: 0;
        }

        .logo img {
            height: 50px;
            width: auto;
            display: block;
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .nav-link {
            text-decoration: none;
            color: #fff;
            font-size: 15px;
            font-weight: 700;
            text-transform: uppercase;
            white-space: nowrap;
            transition: color 0.2s;
        }

        .nav-link:hover {
            color: var(--ticket-yellow);
        }

        .search-box {
            padding: 8px 22px;
            border-radius: 10px;
            border: 2px solid #ddd;
            outline: none;
            font-size: 15px;
            font-weight: 700;
            width: 265px;
            background-color: #fff;
            text-align: center;
            margin: 0 8px;
        }

        .nav-user-btn {
            display: flex;
            align-items: center;
            gap: 6px;
            background-color: transparent;
            color: #ffffff !important;
            text-decoration: none;
            font-size: 15px;
            font-weight: 700;
            text-transform: uppercase;
            white-space: nowrap;
            padding: 8px 4px;
            transition: color 0.2s;
        }

        .nav-user-btn:hover {
            color: var(--ticket-yellow) !important;
        }

        .nav-user-btn svg {
            width: 20px;
            height: 20px;
        }

        /* Main Workspace Container */
        .main-container {
            flex: 1;
            width: 100%;
            max-width: 820px;
            margin: 0 auto;
            padding: 24px 20px 60px;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .top-row {
            align-self: flex-start;
            display: flex;
            align-items: center;
            margin-bottom: 12px;
        }

        .back-btn {
            width: 44px;
            height: 44px;
            border: 2px solid var(--ink);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--ink);
            text-decoration: none;
            background: #fff;
            transition: all 0.2s;
        }

        .back-btn:hover {
            background: var(--ink);
            color: #fff;
        }

        .back-btn svg {
            width: 24px;
            height: 24px;
        }

        /* Header Title Block */
        .header-block {
            text-align: center;
            margin-bottom: 24px;
        }

        .survey-title {
            font-family: 'DM Sans', sans-serif;
            font-size: 32px;
            font-weight: 700;
            text-transform: uppercase;
            color: var(--ink);
            margin-bottom: 6px;
        }

        .survey-subtitle {
            font-size: 14px;
            color: #243B53;
            line-height: 1.4;
        }

        /* Notice Banners */
        .notice {
            width: 100%;
            padding: 12px 18px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 20px;
            text-align: center;
        }
        .notice.success { background: #d1fae5; color: #065f46; border: 1.5px solid #34d399; }
        .notice.error { background: #fee2e2; color: #991b1b; border: 1.5px solid #f87171; }

        /* Main Survey Outer Card */
        .survey-card {
            width: 100%;
            border: 2px solid #000;
            border-radius: 24px;
            padding: 36px 32px;
            background-color: var(--popcorn-cream);
            display: flex;
            flex-direction: column;
            gap: 28px;
        }

        .section-title {
            font-family: 'DM Sans', sans-serif;
            font-size: 24px;
            font-weight: 700;
            color: #102A43;
            margin-bottom: 12px;
        }

        .section-subtitle {
            font-size: 13px;
            color: #243B53;
            margin-bottom: 14px;
        }

        /* Overall Satisfaction Radio Scale */
        .scale-container {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 16px;
            margin-top: 8px;
            flex-wrap: wrap;
        }

        .scale-label {
            font-family: 'DM Sans', sans-serif;
            font-size: 17px;
            font-weight: 700;
            color: #102A43;
        }

        .scale-option {
            display: flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            font-weight: 700;
            font-size: 15px;
        }

        .scale-option input[type="radio"] {
            width: 20px;
            height: 20px;
            accent-color: var(--night-navy);
            cursor: pointer;
        }

        /* Aspects Table */
        .aspects-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            background-color: transparent;
            margin-top: 6px;
            border: 1.5px solid #000;
            border-radius: 14px;
            overflow: hidden;
        }

        .aspects-table th,
        .aspects-table td {
            border: none;
            border-bottom: 1.5px solid #000;
            padding: 16px 14px;
            text-align: center;
            vertical-align: middle;
        }

        .aspects-table tr:last-child td { border-bottom: none; }

        .aspects-table th {
            font-family: 'DM Sans', sans-serif;
            font-size: 18px;
            font-weight: 700;
            color: #102A43;
        }

        .aspects-table th:first-child,
        .aspects-table td:first-child {
            text-align: left;
            border-right: 1.5px solid #000;
            font-family: 'DM Sans', sans-serif;
            font-size: 17px;
            font-weight: 400;
            width: 38%;
        }

        .aspects-table th:first-child { font-weight: 700; }

        .aspects-table input[type="radio"] {
            width: 20px;
            height: 20px;
            accent-color: var(--night-navy);
            cursor: pointer;
        }

        /* Additional Feedback Textarea */
        .feedback-textarea {
            width: 100%;
            height: 100px;
            border: 2px solid #000;
            border-radius: 12px;
            padding: 12px 16px;
            font-size: 14px;
            background-color: #fff;
            outline: none;
            resize: vertical;
            color: #102A43;
        }

        .feedback-textarea::placeholder {
            color: #aaa;
        }

        /* Red Submit Button */
        .btn-submit {
            width: 100%;
            height: 48px;
            border: 2px solid #000;
            border-radius: 24px;
            background-color: var(--marquee-red);
            color: #fff;
            font-family: 'DM Sans', sans-serif;
            font-size: 18px;
            font-weight: 700;
            text-transform: uppercase;
            cursor: pointer;
            transition: background-color 0.2s;
        }

        .btn-submit:hover {
            background-color: #8c0000;
        }

        /* Footer */
        .footer {
            background-color: var(--navbar-bg);
            padding: 10px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-top: auto;
        }

        .footer-links {
            display: flex;
            gap: 56px;
            flex-wrap: wrap;
            padding-right: 40px;
        }

        .footer-link {
            text-decoration: none;
            color: #fff;
            font-size: 15px;
            font-weight: 700;
            text-transform: uppercase;
            transition: color 0.2s;
        }

        .footer-link:hover {
            color: var(--ticket-yellow);
        }

        @media (max-width: 768px) {
            .navbar { flex-direction: column; padding: 14px 16px; }
            .nav-right { flex-wrap: wrap; justify-content: center; }
            .search-box { width: 100%; order: 5; }
            .survey-card { padding: 24px 16px; }
            .aspects-table th, .aspects-table td { padding: 8px 4px; font-size: 13px; }
            .scale-container { gap: 10px; }
            .footer { flex-direction: column; }
            .footer-links { justify-content: center; gap: 20px; padding-right: 0; }
        }
    </style>
</head>

<body>

    <!-- Top Navigation Bar -->
    <div class="navbar">
        <a href="<?php echo $is_logged_in ? 'homelogin.php' : 'homenotloggedin.php'; ?>" class="logo"><img src="assets/images/antickets_logo.png" alt="Antickets"></a>
        <div class="nav-right">
            <a href="<?php echo $is_logged_in ? 'homelogin.php' : 'homenotloggedin.php'; ?>" class="nav-link">HOME</a>
            <a href="<?php echo $is_logged_in ? 'event.php' : 'eventnotloggedin.php'; ?>" class="nav-link">EVENTS</a>
            <input type="text" class="search-box" placeholder="Search">
            <a href="<?php echo $is_logged_in ? 'account.php' : 'login.php'; ?>" class="nav-user-btn">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"></circle><path d="M4 21c0-4 3.5-7 8-7s8 3 8 7z"></path></svg> 
                <?php echo $is_logged_in ? 'ACCOUNT' : 'LOGIN/CREATE'; ?>
            </a>
        </div>
    </div>

    <!-- Main Container -->
    <div class="main-container">

        <div class="top-row">
            <a href="homelogin.php" class="back-btn" title="Back">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M11 5l-7 7 7 7"></path></svg>
            </a>
        </div>

        <div class="header-block">
            <h1 class="survey-title">EVENT SATISFACTION SURVEY</h1>
            <p class="survey-subtitle">Thank you for attending! Please take a few minutes to share your feedback.<br>Your input will help us improve our future events.</p>
        </div>

        <?php if ($notice !== ''): ?>
            <div class="notice <?php echo $notice_type; ?>">
                <?php echo htmlspecialchars($notice); ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="survey-card">
            <?php echo antickets_csrf_field(); ?>

            <!-- Section 1: Overall Satisfaction -->
            <div>
                <h2 class="section-title">Overall Satisfaction</h2>
                <div class="scale-container">
                    <span class="scale-label">Very Unsatisfied</span>
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                        <label class="scale-option">
                            <input type="radio" name="overall_satisfaction" value="<?php echo $i; ?>" required>
                            <span><?php echo $i; ?></span>
                        </label>
                    <?php endfor; ?>
                    <span class="scale-label">Very Satisfied</span>
                </div>
            </div>

            <!-- Section 2: Specific Aspects Matrix -->
            <div>
                <h2 class="section-title">Please rate the following aspects of the event.</h2>
                <p class="section-subtitle">Check a rating 1-5, with 1 being extremely unsatisfied and 5 being extremely satisfied</p>

                <table class="aspects-table">
                    <thead>
                        <tr>
                            <th>Aspects</th>
                            <th>1</th>
                            <th>2</th>
                            <th>3</th>
                            <th>4</th>
                            <th>5</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Location</td>
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <td><input type="radio" name="aspect_location" value="<?php echo $i; ?>"></td>
                            <?php endfor; ?>
                        </tr>
                        <tr>
                            <td>Event Organization</td>
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <td><input type="radio" name="aspect_organization" value="<?php echo $i; ?>"></td>
                            <?php endfor; ?>
                        </tr>
                        <tr>
                            <td>Ticket Purchase Process</td>
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <td><input type="radio" name="aspect_ticket" value="<?php echo $i; ?>"></td>
                            <?php endfor; ?>
                        </tr>
                        <tr>
                            <td>Venue</td>
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <td><input type="radio" name="aspect_venue" value="<?php echo $i; ?>"></td>
                            <?php endfor; ?>
                        </tr>
                        <tr>
                            <td>Event Experience</td>
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <td><input type="radio" name="aspect_experience" value="<?php echo $i; ?>"></td>
                            <?php endfor; ?>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Section 3: Additional Feedback -->
            <div>
                <h2 class="section-title">Additional Feedback</h2>
                <textarea name="feedback" class="feedback-textarea" placeholder="Type your feedback here..."></textarea>
            </div>

            <button type="submit" class="btn-submit">SUBMIT FEEDBACK</button>

        </form>

    </div>

    <!-- Footer Bar -->
    <div class="footer">
        <a href="<?php echo $is_logged_in ? 'homelogin.php' : 'homenotloggedin.php'; ?>" class="logo"><img src="assets/images/antickets_logo.png" alt="Antickets"></a>
        <div class="footer-links">
            <a href="about.php" class="footer-link">ABOUT US</a>
            <a href="contact.php" class="footer-link">CONTACT US</a>
            <a href="faqs.php" class="footer-link">FAQS</a>
            <a href="privacy.php" class="footer-link">PRIVACY AND POLICY</a>
            <a href="terms.php" class="footer-link">TERMS AND CONDITION</a>
        </div>
    </div>

</body>
</html>
<?php ob_end_flush(); ?>