<?php
require_once __DIR__ . '/includes/session.php';
antickets_session_start();

require_once __DIR__ . '/includes/verification.php';

require_once __DIR__ . '/includes/config.php';
$conn = antickets_db_connect();

$token = trim($_GET['token'] ?? '');
$next_file = antickets_safe_next((string)($_GET['next'] ?? ''));
$status = 'invalid';

$has_expiry = false;
$column_check = $conn->query("SHOW COLUMNS FROM login LIKE 'verify_token_expires'");
if ($column_check && $column_check->num_rows > 0) {
    $has_expiry = true;
}

if ($token !== '') {
    $expiry_sql = $has_expiry
        ? "verify_token_expires, (verify_token_expires IS NOT NULL AND verify_token_expires < NOW()) AS token_expired"
        : "NULL AS verify_token_expires, 0 AS token_expired";
    $stmt = $conn->prepare("SELECT id, email_verified, $expiry_sql FROM login WHERE verify_token = ? LIMIT 1");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if ($row) {
        $expired = !empty($row['token_expired']);

        if ($expired) {
            $clear = $conn->prepare("UPDATE login SET verify_token = NULL, verify_token_expires = NULL WHERE id = ?");
            if ($clear) {
                $clear->bind_param("i", $row['id']);
                $clear->execute();
                $clear->close();
            }
            $status = 'expired';
        } elseif ((int)$row['email_verified'] === 1) {
            $status = 'already';
        } else {
            $expires_sql = $has_expiry ? ", verify_token_expires = NULL" : "";
            $upd = $conn->prepare("UPDATE login SET email_verified = 1, verify_token = NULL$expires_sql WHERE id = ?");
            $upd->bind_param("i", $row['id']);
            $upd->execute();
            $upd->close();
            $status = 'ok';
        }
    }
}

/* Send verified users straight back to where they came from. */
if (($status === 'ok' || $status === 'already') && $next_file !== '') {
    $separator = strpos($next_file, '?') !== false ? '&' : '?';
    $flag = $status === 'ok' ? 'verified=1' : 'verified=already';
    header("Location: " . $next_file . $separator . $flag);
    exit;
}

$is_logged_in = isset($_SESSION['username']) || isset($_SESSION['user_id']) || isset($_SESSION['user']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Account | ANTICKETS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Lora:wght@600&display=swap" rel="stylesheet">
    <style>
        body{font-family:"DM Sans",sans-serif;background:#F4F7FA;color:#243B53;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;}
        .card{background:#fff;border:1px solid #D9E2EC;border-radius:16px;max-width:520px;width:100%;padding:36px 32px;text-align:center;box-shadow:0 10px 30px rgba(16,42,67,.08);}
        .icon{width:72px;height:72px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 18px;font-size:32px;font-weight:700;}
        .icon.ok{background:#E6F4EA;color:#137333;}
        .icon.warn{background:#FEF3C7;color:#92400E;}
        .icon.bad{background:#FFE9D6;color:#B45309;}
        h1{font-family:"Lora",serif;color:#102A43;margin:0 0 10px;font-size:29px;}
        p{color:#627D98;line-height:1.7;margin:0 0 22px;font-size:14px;}
        .actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap;}
        a.btn{display:inline-block;background:#FF8A00;color:#102A43;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:700;font-size:14px;}
        a.btn.secondary{background:#fff;border:1px solid #D9E2EC;color:#102A43;}
    </style>
</head>
<body>
    <div class="card">
        <?php if ($status === 'ok'): ?>
            <div class="icon ok">&#10003;</div>
            <h1>Email Verified</h1>
            <p>Your email address has been verified successfully. You can now complete your ticket payment.</p>
        <?php elseif ($status === 'already'): ?>
            <div class="icon ok">&#10003;</div>
            <h1>Already Verified</h1>
            <p>This email address is already verified. You can continue to checkout.</p>
        <?php elseif ($status === 'expired'): ?>
            <div class="icon warn">!</div>
            <h1>Link Expired</h1>
            <p>This verification link has expired. Open your Account Settings and request a new verification email.</p>
        <?php else: ?>
            <div class="icon bad">!</div>
            <h1>Invalid Link</h1>
            <p>This verification link is invalid or has already been used. Open your Account Settings to send a new one.</p>
        <?php endif; ?>

        <div class="actions">
            <?php if ($status === 'ok' || $status === 'already'): ?>
                <?php if ($is_logged_in): ?>
                    <a class="btn" href="profile.php">Go to Account Settings</a>
                    <a class="btn secondary" href="event.php">Browse Events</a>
                <?php else: ?>
                    <a class="btn" href="login.php">Go to Login</a>
                <?php endif; ?>
            <?php else: ?>
                <?php if ($is_logged_in): ?>
                    <a class="btn" href="profile.php">Open Account Settings</a>
                <?php else: ?>
                    <a class="btn" href="login.php">Go to Login</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
<?php $conn->close(); ?>
