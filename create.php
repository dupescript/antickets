<?php
ob_start();
require_once __DIR__ . '/includes/session.php';
antickets_session_start();

$is_logged_in = isset($_SESSION['username']) || isset($_SESSION['user_id']) || isset($_SESSION['user']);

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// Handle Form Submission before rendering HTML
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!antickets_verify_csrf()) {
        header("Location: create.php?error=" . urlencode('Invalid security token. Please refresh and try again.'));
        exit();
    }

    require_once __DIR__ . '/includes/config.php';
    $data = antickets_db_connect();

    $username = trim($_POST['username'] ?? '');
    $fullname = trim($_POST['fullname'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Validate email and password strength
    $error = '';
    if ($username === '' || $fullname === '') {
        $error = 'Please complete all fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}$/', $password)) {
        $error = 'Password must be at least 8 characters and include uppercase, lowercase, number, and special character.';
    }
    if ($error !== '') {
        header("Location: create.php?error=" . urlencode($error));
        exit();
    }

    // 1. Check if username or email already exists in 'login' table
    $check_stmt = mysqli_prepare($data, "SELECT id FROM login WHERE username = ? OR email = ?");
    mysqli_stmt_bind_param($check_stmt, "ss", $username, $email);
    mysqli_stmt_execute($check_stmt);
    mysqli_stmt_store_result($check_stmt);

    if (mysqli_stmt_num_rows($check_stmt) > 0) {
        mysqli_stmt_close($check_stmt);
        header("Location: create.php?taken=1");
        exit();
    } else {
        mysqli_stmt_close($check_stmt);

        // 2. Default user role. Email verification is optional at sign-up.
        $usertype = "user";
        $email_verified = 0;

        // 3. Hash password and insert user into 'login' table
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $insert_stmt = mysqli_prepare($data, "INSERT INTO login (username, fullname, email, email_verified, password, usertype) VALUES (?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($insert_stmt, "sssiss", $username, $fullname, $email, $email_verified, $hashed_password, $usertype);

if (mysqli_stmt_execute($insert_stmt)) {
            $new_user_id = (int)mysqli_insert_id($data);

            require_once __DIR__ . '/includes/verification.php';
            $verify = antickets_send_verification_email($data, $new_user_id, $email, $fullname);
            if (!$verify['ok']) error_log('ANTICKETS verify email failed: ' . $verify['error']);

            $msg = 'Account created! You can log in now. We also sent a verification link to your email — you can verify it anytime in Account Settings. Email verification is required before paying for tickets.';
            echo "<script>alert(" . json_encode($msg) . "); window.location.href='login.php';</script>";
            mysqli_stmt_close($insert_stmt);
            exit();
        } else {
            echo "<script>alert('Error creating account. Please try again.');</script>";
        }

        mysqli_stmt_close($insert_stmt);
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
    <title>Create Account | ANTICKETS</title>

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

        /* Main Registration Section */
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
        .field-error { display:none; margin-top:6px; color:#E67400; font-size:12px; font-weight:700; }
        .field-error.show { display:block; }
        .field-ok { display:none; margin-top:6px; color:#065F46; font-size:12px; font-weight:700; }
        .field-ok.show { display:block; }
        .form-note { font-size:11px; color:var(--muted); margin-top:6px; line-height:1.5; }
        .page-notice { padding:12px 14px; border-radius:9px; margin-bottom:18px; font-size:13px; font-weight:700; background:#FFE9D6; color:#92400E; border:1px solid #FF8A00; }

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
            .signup-card { padding: 30px 20px; }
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
                <a href="login.php" class="login-btn">
                    <i class="fa-regular fa-user"></i> Login / Sign Up
                </a>
            </div>
        </div>
    </header>

    <!-- Registration Form Section -->
    <main class="main-container">
        <div class="signup-card">

            <div class="card-header">
                <div class="welcome-text">Get Started</div>
                <div class="title-text">Create Account</div>
            </div>

            <?php if (isset($_GET['taken'])): ?>
                <div class="page-notice">That username or email is already taken. Please choose another.</div>
            <?php elseif (isset($_GET['error'])): ?>
                <div class="page-notice"><?php echo e($_GET['error']); ?></div>
            <?php endif; ?>

            <form action="create.php" method="POST" id="signupForm">
                <?php echo antickets_csrf_field(); ?>

                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" placeholder="Choose a username" required autocomplete="username">
                    <span class="field-error" id="usernameError">Username is already taken.</span>
                    <span class="field-ok" id="usernameOk">Username is available.</span>
                </div>

                <div class="form-group">
                    <label for="fullname">Full Name</label>
                    <input type="text" id="fullname" name="fullname" placeholder="Enter your full name" required>
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" placeholder="Enter your email address" required autocomplete="email">
                    <span class="field-error" id="emailError">Email is already registered.</span>
                    <span class="field-ok" id="emailOk">Email looks good.</span>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Create a password" required autocomplete="new-password" minlength="8">
                    <span class="field-error" id="passwordError"></span>
                    <p class="form-note">At least 8 characters with uppercase, lowercase, number, and special character.</p>
                </div>

                <div>
                    <input type="submit" class="btn-submit" value="Sign Up">
                </div>

                <p class="login-text">
                    Already have an account? <a href="login.php">Log in</a>
                </p>

            </form>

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

    <script>
    (function () {
        var form = document.getElementById('signupForm');
        var user = document.getElementById('username');
        var email = document.getElementById('email');
        var pass = document.getElementById('password');
        var uErr = document.getElementById('usernameError');
        var uOk = document.getElementById('usernameOk');
        var eErr = document.getElementById('emailError');
        var eOk = document.getElementById('emailOk');
        var pErr = document.getElementById('passwordError');
        var taken = { username: false, email: false };

        function show(el, msg) { if (!el) return; if (msg) el.textContent = msg; el.classList.add('show'); }
        function hide(el) { if (el) el.classList.remove('show'); }

        function checkAvailability(field, input, err, ok) {
            var val = (input.value || '').trim();
            if (val.length < 2) { taken[field] = false; hide(err); hide(ok); return; }
            fetch('check_username.php?field=' + field + '&value=' + encodeURIComponent(val))
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.exists) {
                        taken[field] = true;
                        show(err, field === 'username' ? 'Username is already taken.' : 'Email is already registered.');
                        hide(ok);
                    } else {
                        taken[field] = false;
                        hide(err);
                        show(ok, field === 'username' ? 'Username is available.' : 'Email looks good.');
                    }
                })
                .catch(function () {});
        }

        function debounce(fn, ms) {
            var t;
            return function () { clearTimeout(t); t = setTimeout(fn, ms); };
        }

        if (user) {
            user.addEventListener('input', debounce(function () { checkAvailability('username', user, uErr, uOk); }, 250));
            user.addEventListener('blur', function () { checkAvailability('username', user, uErr, uOk); });
        }
        if (email) {
            email.addEventListener('input', debounce(function () { checkAvailability('email', email, eErr, eOk); }, 250));
            email.addEventListener('blur', function () { checkAvailability('email', email, eErr, eOk); });
        }

        function validatePass() {
            var v = pass.value || '';
            var ok = v.length >= 8 && /[a-z]/.test(v) && /[A-Z]/.test(v) && /\d/.test(v) && /[^A-Za-z0-9]/.test(v);
            if (v && !ok) show(pErr, 'Use 8+ characters with uppercase, lowercase, number, and special character.');
            else hide(pErr);
            return ok;
        }
        if (pass) pass.addEventListener('input', validatePass);

        if (form) form.addEventListener('submit', function (e) {
            var ok = true;
            if (taken.username) { show(uErr, 'Username is already taken.'); ok = false; }
            if (taken.email) { show(eErr, 'Email is already registered.'); ok = false; }
            if (!validatePass()) ok = false;
            if (!ok) e.preventDefault();
        });
    })();
    </script>
</body>

</html>
<?php ob_end_flush(); ?>