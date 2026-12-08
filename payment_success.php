<?php
ob_start();
require_once __DIR__ . '/includes/session.php';
antickets_session_start();

date_default_timezone_set("Asia/Manila");

if (!isset($_SESSION['username']) && !isset($_SESSION['user_id']) && !isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

/* Demo mode: this page only simulates a successful payment. */
define('PAYMENT_DEMO_MODE', true);

$ticket = $_SESSION['last_ticket'] ?? [];

if (empty($ticket)) {
    header("Location: homelogin.php");
    exit();
}

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

$event_name  = $ticket['event_name'] ?? 'Event';
$venue       = $ticket['venue'] ?? 'Venue TBA';
$ticket_no   = $ticket['ticket_no'] ?? 'ANT-0000';
$tier        = trim(explode(',', (string)($ticket['ticket_type'] ?? 'General'))[0]);
$quantity    = (int)($ticket['quantity'] ?? 1);
$pay_method  = $ticket['pay_method'] ?? 'QR Payment';
$payment_ref = $ticket['payment_ref'] ?? '';
$total       = (float)($ticket['total'] ?? 0);
$buyer_name  = $ticket['name'] ?? '';
$buyer_email = $ticket['email'] ?? '';

$date_label = '';
if (!empty($ticket['date'])) {
    $date_ts = strtotime($ticket['date']);
    if ($date_ts) {
        $date_label = date('F j, Y', $date_ts);
    }
}
$time_label = '';
if (!empty($ticket['time'])) {
    $time_ts = strtotime($ticket['time']);
    if ($time_ts) {
        $time_label = date('g:i A', $time_ts);
    }
}

$is_logged_in = true;
$home_page = 'homelogin.php';
$events_page = 'event.php';

$cover = null;
$img_val = $ticket['image'] ?? '';
if (!empty($img_val) && file_exists(__DIR__ . '/uploads/' . basename($img_val))) {
    $cover = 'uploads/' . rawurlencode(basename($img_val));
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Successful | ANTICKETS</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        :root {
            --orange: #FF8A00;
            --orange-dark: #E67400;
            --navy: #102A43;
            --background: #F4F7FA;
            --border: #D9E2EC;
            --muted: #627D98;
            --green: #1E8E4E;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: "DM Sans", sans-serif;
            background: var(--background);
            color: var(--navy);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        a { text-decoration: none; color: inherit; }

        /* Navbar */
        .navbar {
            background: var(--navy);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .navbar-inner {
            max-width: 1400px;
            min-height: 78px;
            margin: auto;
            padding: 0 42px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
        }

        .logo img { width: 150px; height: 54px; object-fit: contain; display: block; }

        .nav-links { display: flex; align-items: center; gap: 32px; margin-left: auto; }

        .nav-link {
            color: #E7EAF1;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
            transition: color .2s;
        }

        .nav-link:hover { color: #fff; }

        .login-btn {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 11px 18px;
            border-radius: 8px;
            background: var(--orange);
            color: var(--navy);
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap;
        }

        /* Layout */
        .main-container {
            flex: 1;
            width: 100%;
            max-width: 760px;
            margin: 0 auto;
            padding: 48px 24px 72px;
        }

        .success-card {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(17, 30, 58, .06);
            overflow: hidden;
        }

        .success-head {
            padding: 40px 32px 28px;
            text-align: center;
            border-bottom: 1px solid var(--border);
        }

        .success-icon {
            width: 76px;
            height: 76px;
            margin: 0 auto 20px;
            border-radius: 50%;
            background: #E6F4EA;
            color: var(--green);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 34px;
        }

        .success-head h1 {
            font-size: 28px;
            font-weight: 800;
            margin-bottom: 8px;
            letter-spacing: -.3px;
        }

        .success-head p {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.6;
        }

        .demo-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 18px;
            padding: 8px 14px;
            border-radius: 999px;
            background: #FEF3C7;
            color: #92400E;
            border: 1px solid #FDE68A;
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .8px;
        }

        .success-body { padding: 28px 32px 34px; }

        .amount-box {
            background: #F8FBFF;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 18px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 24px;
        }

        .amount-box span {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .6px;
            color: var(--muted);
        }

        .amount-box strong {
            font-size: 26px;
            font-weight: 800;
            color: var(--orange-dark);
            font-variant-numeric: tabular-nums;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px 24px;
        }

        .detail-grid > div { min-width: 0; }

        .detail-grid small {
            display: block;
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .7px;
            color: var(--muted);
            margin-bottom: 5px;
        }

        .detail-grid strong {
            font-size: 14px;
            font-weight: 700;
            color: var(--navy);
            word-break: break-word;
        }

        .ticket-strip {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 24px;
            padding: 14px;
            border: 1px dashed var(--border);
            border-radius: 12px;
            background: #FFFDF8;
        }

        .ticket-strip img,
        .ticket-strip .ticket-strip-fallback {
            width: 54px;
            height: 54px;
            border-radius: 8px;
            object-fit: cover;
            flex-shrink: 0;
        }

        .ticket-strip .ticket-strip-fallback {
            background: var(--navy);
            color: var(--orange);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .ticket-strip h2 {
            font-size: 16px;
            font-weight: 800;
            margin-bottom: 4px;
        }

        .ticket-strip p {
            font-size: 12px;
            color: var(--muted);
            line-height: 1.5;
        }

        .actions {
            display: flex;
            gap: 12px;
            margin-top: 28px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            min-height: 46px;
            padding: 0 22px;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 800;
            letter-spacing: .4px;
            transition: .2s;
        }

        .btn-primary { background: var(--orange); color: var(--navy); flex: 1; }
        .btn-primary:hover { background: var(--orange-dark); color: #fff; }

        .btn-ghost {
            background: #fff;
            border: 1px solid var(--border);
            color: var(--navy);
        }

        .btn-ghost:hover { background: var(--background); }

        .foot-note {
            margin-top: 22px;
            text-align: center;
            font-size: 12px;
            color: var(--muted);
            line-height: 1.6;
        }

        @media (max-width: 640px) {
            .navbar-inner { min-height: 68px; padding: 0 16px; gap: 12px; }
            .logo img { width: 116px; height: 44px; }
            .nav-links { gap: 16px; }
            .nav-link { font-size: 11px; }
            .login-btn { padding: 10px 13px; font-size: 11px; }
            .main-container { padding: 28px 14px 52px; }
            .success-head { padding: 32px 20px 24px; }
            .success-head h1 { font-size: 23px; }
            .success-body { padding: 22px 20px 26px; }
            .detail-grid { grid-template-columns: 1fr; gap: 14px; }
            .amount-box { flex-direction: column; align-items: flex-start; }
            .actions { flex-direction: column; }
            .btn { width: 100%; }
        }
    </style>
</head>

<body>

    <header class="navbar">
        <div class="navbar-inner">
            <a href="<?php echo $home_page; ?>" class="logo">
                <img src="assets/images/antickets_logo.png" alt="ANTICKETS">
            </a>

            <nav class="nav-links">
                <a href="<?php echo $home_page; ?>" class="nav-link">HOME</a>
                <a href="<?php echo $events_page; ?>" class="nav-link">EVENTS</a>
            </nav>

            <div class="nav-actions">
                <a href="profile.php" class="login-btn">
                    <i class="fa-regular fa-user"></i> Account
                </a>
            </div>
        </div>
    </header>

    <main class="main-container">
        <div class="success-card">

            <div class="success-head">
                <div class="success-icon">
                    <i class="fa-solid fa-check"></i>
                </div>

                <h1>Payment Successful</h1>

                <p>You have successfully paid for your tickets.</p>

                <?php if (PAYMENT_DEMO_MODE): ?>
                    <div class="demo-badge">
                        <i class="fa-solid fa-flask"></i>
                        Demo only — no real payment was processed
                    </div>
                <?php endif; ?>
            </div>

            <div class="success-body">

                <div class="amount-box">
                    <span>Amount Paid</span>
                    <strong>₱<?php echo number_format($total, 2); ?></strong>
                </div>

                <div class="ticket-strip">
                    <?php if ($cover): ?>
                        <img src="<?php echo e($cover); ?>" alt="Event Poster">
                    <?php else: ?>
                        <div class="ticket-strip-fallback"><i class="fa-solid fa-ticket"></i></div>
                    <?php endif; ?>

                    <div>
                        <h2><?php echo e($event_name); ?></h2>
                        <p>
                            <?php echo e($venue); ?>
                            <?php if ($date_label): ?>
                                <br><?php echo e($date_label); ?><?php echo $time_label ? ' · ' . e($time_label) : ''; ?>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>

                <div class="detail-grid">
                    <div>
                        <small>Ticket Number</small>
                        <strong><?php echo e($ticket_no); ?></strong>
                    </div>

                    <div>
                        <small>Payment Method</small>
                        <strong><?php echo e($pay_method); ?></strong>
                    </div>

                    <div>
                        <small>Ticket Tier</small>
                        <strong><?php echo e($tier); ?></strong>
                    </div>

                    <div>
                        <small>Quantity</small>
                        <strong><?php echo $quantity; ?> Seat(s)</strong>
                    </div>

                    <div>
                        <small>Buyer</small>
                        <strong><?php echo e($buyer_name); ?></strong>
                    </div>

                    <div>
                        <small>Email</small>
                        <strong><?php echo e($buyer_email); ?></strong>
                    </div>

                    <?php if ($payment_ref): ?>
                        <div>
                            <small>Payment Reference</small>
                            <strong><?php echo e($payment_ref); ?></strong>
                        </div>
                    <?php endif; ?>

                    <div>
                        <small>Status</small>
                        <strong style="color: var(--green);">Paid</strong>
                    </div>
                </div>

                <div class="actions">
                    <a href="eticket.php" class="btn btn-primary">
                        <i class="fa-solid fa-ticket"></i> View E-Ticket
                    </a>
                    <a href="<?php echo $home_page; ?>" class="btn btn-ghost">
                        <i class="fa-solid fa-house"></i> Back to Home
                    </a>
                </div>

                <p class="foot-note">
                    This confirmation is shown for demonstration purposes only.
                    In a live system, payments would be verified before tickets are issued.
                </p>

            </div>
        </div>
    </main>

</body>

</html>
<?php ob_end_flush(); ?>
