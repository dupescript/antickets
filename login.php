<?php
ob_start();
require_once __DIR__ . '/includes/session.php';
antickets_session_start();

// Handle Form Submission before rendering HTML
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!antickets_verify_csrf()) {
        echo "<script>alert('Invalid security token. Please refresh and try again.');</script>";
    } else {
    require_once __DIR__ . '/includes/config.php';
    $data = antickets_db_connect();

    $userInput = trim((string)($_POST["username"] ?? ''));
    $password  = (string)($_POST["password"] ?? '');

    // Check by username OR email using prepared statements
    $stmt = $data->prepare("SELECT * FROM login WHERE username = ? OR email = ? LIMIT 1");
    $stmt->bind_param("ss", $userInput, $userInput);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $row = $result->fetch_assoc()) {

        $db_password = (string)($row['password'] ?? '');

        // Verify password: password_hash() digests use password_verify(); legacy plaintext uses hash_equals() and upgrades on login
        $pw_info = password_get_info($db_password);
        $is_hashed = ($pw_info['algo'] ?? null) !== null;
        $is_valid = $is_hashed
            ? password_verify($password, $db_password)
            : ($db_password !== '' && hash_equals($db_password, $password));

        if ($is_valid && strtoupper($row['status'] ?? 'ACTIVE') === 'INACTIVE') {
            echo "<script>alert('This account has been deactivated. Please contact the administrator.');</script>";
        } elseif ($is_valid) {
            if (!$is_hashed || password_needs_rehash($db_password, PASSWORD_DEFAULT)) {
                $rehash = password_hash($password, PASSWORD_DEFAULT);
                $upPw = $data->prepare("UPDATE login SET password = ? WHERE id = ?");
                if ($upPw) {
                    $upPw->bind_param("si", $rehash, $row["id"]);
                    $upPw->execute();
                    $upPw->close();
                }
            }

            // Prevent session fixation
            session_regenerate_id(true);

            // Remember when the user last logged in
            $lastLogin = $data->prepare("UPDATE login SET last_login = NOW() WHERE id = ?");
            $lastLogin->bind_param("i", $row["id"]);
            $lastLogin->execute();

            // Save user info to session dynamically
            $_SESSION["id"]       = $row["id"];
            $_SESSION["username"] = $row["username"];
            $_SESSION["email"]    = $row["email"] ?? '';
            $_SESSION["usertype"] = strtolower(trim($row["usertype"]));
            $_SESSION["email_verified"] = (int)($row["email_verified"] ?? 0);

            $next = (string)($_GET['redirect'] ?? '');
            if ($_SESSION["usertype"] === "admin") {
                if (preg_match('/^admin\/[A-Za-z0-9_]+\.php(\?[A-Za-z0-9_=&%-]*)?$/', $next)) {
                    header("Location: " . $next);
                } else {
                    header("Location: admin/admindashboard.php");
                }
                exit();
            } else {
                // Return to the page the user was heading to
                if (preg_match('/^[A-Za-z0-9_]+\.php(\?[A-Za-z0-9_=&%-]*)?$/', $next)) {
                    header("Location: " . $next);
                } else {
                    header("Location: homelogin.php");
                }
                exit();
            }
        } else {
            echo "<script>alert('Username or password incorrect');</script>";
        }
    } else {
        echo "<script>alert('Username or password incorrect');</script>";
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
    <title>Login | ANTICKETS</title>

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

        /* Main Login Section */
        .main-container {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 70px 20px 60px;
        }

        .signup-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            width: 100%;
            max-width: 480px;
            min-height: 625px;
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

        .forgot-wrapper { text-align: right; margin: -8px 0 24px; }
        .forgot-link { font-size: 12px; color: var(--navy); text-decoration: none; font-weight: 700; transition: color 0.2s; }
        .forgot-link:hover { color: var(--red); }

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

        .login-text { font-size: 13px; color: var(--muted); }

        .login-text a {
            color: var(--red);
            text-decoration: none;
            font-weight: 800;
        }

        .login-text a:hover { text-decoration: underline; }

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
            .signup-card { padding: 30px 20px; min-height: 0; }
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
                <a href="create.php" class="login-btn">
                    <i class="fa-regular fa-user"></i> Login / Sign Up
                </a>
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <main class="main-container">
        <div class="signup-card">

            <div class="card-header">
                <div class="welcome-text">Welcome Back</div>
                <div class="title-text">Sign In to ANTICKETS</div>
            </div>

            <form action="" method="POST">
                <?php echo antickets_csrf_field(); ?>

                <div class="form-group">
                    <label for="username">Username / Email</label>
                    <input type="text" id="username" name="username" placeholder="Enter your username or email" required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Enter your password" required>
                </div>

                <div class="forgot-wrapper">
                    <a href="forgot.php" class="forgot-link">Forgot Password?</a>
                </div>

                <div>
                    <input type="submit" class="btn-submit" value="Log In">
                </div>

                <p class="login-text">
                    Don't have an account? <a href="create.php">Sign up</a>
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
