<?php
ob_start();
session_start();

// Database Connection
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'user'; // Matches your database name

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Mail helper (uses PHPMailer from /PHPMailer/src)
require_once __DIR__ . '/mail_config.php';

$alert_message = '';
$alert_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $email    = trim($_POST['email']);

    // Check user in 'login' table
    $stmt = $conn->prepare("SELECT id, username, email FROM login WHERE username = ? AND email = ?");
    $stmt->bind_param("ss", $username, $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        // Generate 64-char secure token
        $token = bin2hex(random_bytes(32));
        $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));

        // Delete old tokens for this email
        $del_stmt = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
        $del_stmt->bind_param("s", $email);
        $del_stmt->execute();

        // Save new token
        $ins_stmt = $conn->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)");
        $ins_stmt->bind_param("sss", $email, $token, $expires_at);
        $ins_stmt->execute();

        // Build reset URL
        $reset_link = "http://" . $_SERVER['HTTP_HOST'] . "/reset_password.php?token=" . $token;

        // Send Email
        $body = "<div style='font-family: Arial, sans-serif; padding: 20px; color: #243B53;'>
                    <h2>Password Reset Request</h2>
                    <p>Hello <strong>" . htmlspecialchars($username) . "</strong>,</p>
                    <p>We received a request to reset your password for ANTICKETS.</p>
                    <p>Click the link below to set a new password (valid for 1 hour):</p>
                    <p style='margin: 25px 0;'>
                        <a href='{$reset_link}' style='background-color: #FF8A00; color: #102A43; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: bold;'>Reset Password</a>
                    </p>
                    <p>Or copy and paste this link into your browser:</p>
                    <p><a href='{$reset_link}'>{$reset_link}</a></p>
                    <p style='color:#94A3B8;font-size:12px;margin-top:14px;'>This is an automated message. Please do not reply to this email.</p>
                </div>";
        $mailResult = antickets_send_mail($email, $username, 'ANTICKETS - Password Reset Link', $body);
        if ($mailResult['ok']) {
            $alert_message = "A reset link has been sent to your email!";
            $alert_type = "success";
        } else {
            $alert_message = "Email could not be sent: " . $mailResult['error'];
            $alert_type = "error";
        }
    } else {
        // Generic message prevents username/email enumeration
        $alert_message = "If an account matching those credentials exists, a password reset link has been sent.";
        $alert_type = "success";
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - ANTICKETS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,100..1000;1,9..40,100..1000&family=Fredoka:wght@300..700&display=swap" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'DM Sans', sans-serif;
        }

        body {
            background-color: #f4f4f5;
            color: #243B53;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background-color: #d1d5db;
            padding: 18px 60px;
            gap: 20px;
        }

        .logo {
            font-family: 'Fredoka', sans-serif;
            font-weight: 700;
            font-size: 32px;
            letter-spacing: 1px;
            white-space: nowrap;
            text-decoration: none;
            color: #102A43;
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 24px;
        }

        .nav-link {
            text-decoration: none;
            color: #243B53;
            font-size: 14px;
            font-weight: 700;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .search-box {
            padding: 10px 22px;
            border-radius: 25px;
            border: 2px solid #627D98;
            outline: none;
            font-size: 15px;
            width: 240px;
            background-color: #fff;
            text-align: center;
        }

        .login-btn-link {
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            color: #243B53;
            font-size: 14px;
            font-weight: 700;
            text-transform: uppercase;
            white-space: nowrap;
            transition: opacity 0.2s;
        }

        .login-btn-link:hover { opacity: 0.75; }

        .main-container {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 60px 20px;
        }

        .forgot-card {
            background-color: #ffffff;
            border: 3px solid #4a3b63;
            border-radius: 28px;
            width: 100%;
            max-width: 520px;
            padding: 55px 48px;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.07);
        }

        .card-title {
            font-family: 'Fredoka', sans-serif;
            font-size: 28px;
            font-weight: 600;
            letter-spacing: 1px;
            color: #102A43;
            text-transform: uppercase;
            margin-bottom: 24px;
        }

        .alert-box {
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 14px;
            margin-bottom: 20px;
            text-align: center;
        }

        .alert-box.success {
            background-color: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .alert-box.error {
            background-color: #fee2e2;
            color: #991b1b;
            border: 1px solid #fca5a5;
        }

        .form-group {
            text-align: left;
            margin-bottom: 22px;
        }

        .form-group label {
            display: block;
            font-size: 15px;
            font-weight: 700;
            margin-bottom: 8px;
            color: #243B53;
        }

        .form-group input {
            width: 100%;
            padding: 14px 18px;
            border: 2px solid #627D98;
            border-radius: 14px;
            font-size: 15px;
            outline: none;
            transition: border-color 0.2s;
        }

        .form-group input:focus { border-color: #4a3b63; }

        .btn-submit {
            font-family: 'Fredoka', sans-serif;
            background: none;
            border: none;
            font-weight: 600;
            font-size: 18px;
            cursor: pointer;
            letter-spacing: 1px;
            color: #102A43;
            margin-top: 10px;
            margin-bottom: 10px;
            transition: color 0.2s;
        }

        .btn-submit:hover { color: #f87171; }
    </style>
</head>

<body>

    <div class="navbar">
        <a href="homenotloggedin.php" class="logo">LOGO</a>
        <div class="nav-right">
            <a href="homenotloggedin.php" class="nav-link">HOME</a>
            <a href="eventnotloggedin.php" class="nav-link">EVENTS</a>
            <input type="text" class="search-box" placeholder="Search">
            <a href="login.php" class="login-btn-link">
                <span>&#128100;</span> LOGIN/CREATE
            </a>
        </div>
    </div>

    <div class="main-container">
        <div class="forgot-card">

            <div class="card-title">FORGOT PASSWORD</div>

            <?php if (!empty($alert_message)): ?>
                <div class="alert-box <?= $alert_type; ?>">
                    <?= htmlspecialchars($alert_message); ?>
                </div>
            <?php endif; ?>

            <form action="" method="POST">
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" placeholder="Enter your username" required>
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" placeholder="Enter your email" required>
                </div>

                <div>
                    <input type="submit" class="btn-submit" value="RESET">
                </div>
            </form>

        </div>
    </div>

</body>
</html>
<?php ob_end_flush(); ?>