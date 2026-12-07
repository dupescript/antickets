<?php
ob_start();
require_once __DIR__ . '/includes/session.php';
antickets_session_start();

date_default_timezone_set("Asia/Manila");

$t = $_SESSION['last_ticket'] ?? [
    'ticket_no'   => 'ANT-A1001',
    'event_name'  => 'CONCERT / SPORTS TITLE',
    'venue'       => 'Philippine Arena',
    'date'        => '2026-09-29',
    'time'        => '19:00',
    'image'       => '',
    'ticket_type' => 'SVIP, 101',
    'quantity'    => 1,
    'unit_price'  => 5000,
    'total'       => 5000,
    'pay_method'  => 'Credit/Debit Card',
    'payment_status' => 'Paid',
    'payment_ref' => '',
    'name'        => 'John Doe',
    'email'       => 'johndoe@example.com',
    'phone'       => '09123456789'
];
$payment_status = $t['payment_status'] ?? 'Paid';
$is_pending_payment = strcasecmp($payment_status, 'Pending') === 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_email']) && antickets_verify_csrf()) {
    $_SESSION['last_ticket']['email_confirmed'] = true;
    $t['email_confirmed'] = true;
}
$email_confirmed = !empty($t['email_confirmed']);

$is_logged_in = isset($_SESSION['username']) || isset($_SESSION['user_id']) || isset($_SESSION['user']);

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

// Format seating and ticket data
$parts = array_map('trim', explode(',', $t['ticket_type'], 2));
$section = $parts[0];
$seat_no = $parts[1] ?? '';
$seat = $seat_no !== '' ? $section . ' ' . $seat_no : $section;
$row = (stripos($section, 'SVIP') !== false) ? 'FIRST' : 'OPEN';

$date_ts = strtotime($t['date'] ?? '');
$date_label = $date_ts ? strtoupper(date('F j, Y', $date_ts)) : strtoupper($t['date'] ?? '');
$time_ts = !empty($t['time']) ? strtotime($t['time']) : false;
$date_time_label = $date_label . ($time_ts ? ' AT ' . strtoupper(date(date('i', $time_ts) === '00' ? 'gA' : 'g:iA', $time_ts)) : '');

$img_val = $t['image'] ?? '';
$cover = (!empty($img_val) && file_exists(__DIR__ . '/uploads/' . basename($img_val))) ? 'uploads/' . rawurlencode(basename($img_val)) : null;

$home_link = $is_logged_in ? 'homelogin.php' : 'homenotloggedin.php';
$events_link = 'event.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>E-Ticket | ANTICKETS</title>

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
        button { cursor: pointer; font-family: inherit; }

        /* Navigation */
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

        /* Title / Breadcrumb */
        .title-bar {
            background: var(--cream);
            border-bottom: 1px solid #D9E2EC;
            padding: 20px 0;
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
            font-size: 26px;
            font-weight: 700;
        }

        /* Page Layout */
        .page {
            flex: 1;
            width: 100%;
            max-width: 1280px;
            margin: 0 auto;
            padding: 40px 30px 80px;
        }

        /* Ticket Outer Frame */
        .ticket-outer {
            --r: 36px;
            --b: 6px;
            max-width: 1100px;
            margin: 0 auto;
            background: var(--navy);
            padding: var(--b);
            border-radius: 16px;
            box-shadow: 0 12px 36px rgba(17, 30, 58, 0.12);
        }

        .ticket-inner {
            background: white;
            border-radius: 12px;
            display: grid;
            grid-template-columns: 1fr 340px;
            overflow: hidden;
        }

        .ticket-main {
            padding: 30px;
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        .ticket-stub {
            border-left: 2px dashed var(--border);
            background: var(--background);
            padding: 30px 24px;
            text-align: center;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        /* Header / Brand */
        .brand-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-bottom: 16px;
            border-bottom: 2px solid var(--border);
        }

        .brand-row .brand {
            font-family: "Lora", serif;
            font-size: 22px;
            font-weight: 700;
            color: var(--red);
            letter-spacing: 1px;
        }

        .brand-row .tag {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            background: var(--cream);
            color: var(--navy);
            padding: 6px 14px;
            border-radius: 20px;
            border: 1px solid #D9E2EC;
        }

        /* Event Block */
        .event-row {
            display: flex;
            gap: 20px;
        }

        .cover {
            width: 140px;
            height: 140px;
            border-radius: 12px;
            flex-shrink: 0;
            background: var(--cream);
            border: 1px solid var(--border);
            overflow: hidden;
        }

        .cover img { width: 100%; height: 100%; object-fit: cover; display: block; }

        .event-info h2 {
            font-family: "Lora", serif;
            font-size: 22px;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 12px;
            line-height: 1.3;
        }

        .info-line {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            color: var(--muted);
            margin-bottom: 6px;
        }

        .info-line i { color: var(--red); width: 16px; }

        /* Seat Grid */
        .seat-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            background: var(--background);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 14px;
            text-align: center;
        }

        .seat-cell small { display: block; font-size: 10px; font-weight: 800; text-transform: uppercase; color: var(--muted); letter-spacing: 0.5px; margin-bottom: 4px; }
        .seat-cell strong { font-size: 16px; font-weight: 800; color: var(--navy); }

        /* Pricing Table */
        .price-row {
            display: grid;
            grid-template-columns: 1.3fr 0.7fr 1fr 1fr;
            border-bottom: 1px solid var(--border);
            padding-bottom: 14px;
            text-align: center;
            font-size: 13px;
        }

        .price-row small { display: block; font-size: 10px; font-weight: 800; text-transform: uppercase; color: var(--muted); margin-bottom: 4px; }
        .price-row strong { color: var(--navy); font-size: 14px; }

        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 14px;
            font-weight: 700;
        }

        .total-row span { font-size: 22px; color: var(--red); font-weight: 800; }

        .pay-row {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 12px;
            color: var(--muted);
            background: var(--background);
            padding: 10px 14px;
            border-radius: 8px;
            border: 1px solid var(--border);
        }

        .pay-row i { font-size: 18px; color: var(--navy); }

        /* Stub Details */
        .stub-label { font-size: 10px; font-weight: 800; letter-spacing: 1px; color: var(--muted); text-transform: uppercase; }
        .stub-no { font-size: 16px; font-weight: 800; color: var(--red); margin: 4px 0 14px; }
        .qr { width: 150px; height: 150px; display: block; margin: 0 auto 16px; border-radius: 8px; border: 1px solid var(--border); padding: 8px; background: white; }

        .summary-grid {
            text-align: left;
            display: flex;
            flex-direction: column;
            gap: 8px;
            font-size: 11px;
            padding-top: 14px;
            border-top: 1px solid var(--border);
        }

        .summary-grid div { display: flex; flex-direction: column; }
        .summary-grid span { color: var(--muted); font-size: 10px; font-weight: 800; text-transform: uppercase; }
        .summary-grid strong { color: var(--navy); font-size: 12px; word-break: break-all; }

        /* Actions */
        .actions { display: flex; justify-content: center; margin-top: 30px; }

        .btn-download {
            background: var(--red);
            color: white;
            border: none;
            border-radius: 10px;
            padding: 14px 36px;
            font-size: 13px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            transition: background .2s, transform .2s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }

        .btn-download:hover { background: var(--red-dark); transform: translateY(-1px); }

        /* Print Override */
        @media print {
            .navbar, .title-bar, .actions { display: none !important; }
            body { background: white !important; }
            .page { padding: 0 !important; }
            .ticket-outer { box-shadow: none !important; }
        }

        @media (max-width: 900px) {
            .ticket-inner { grid-template-columns: 1fr; }
            .ticket-stub { border-left: none; border-top: 2px dashed var(--border); }
        }
    </style>
</head>
<body>

    <!-- NAVBAR -->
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
                    <?php echo $is_logged_in ? 'ACCOUNT' : 'LOGIN / SIGN UP'; ?>
                </a>
            </div>
        </div>
    </header>

    <!-- TITLE BAR -->
    <div class="title-bar">
        <div class="title-inner">
            <a href="javascript:history.back()" class="back-btn" title="Back">
                <i class="fa-solid fa-arrow-left"></i>
            </a>
            <h1>Official E-Ticket</h1>
        </div>
    </div>

    <!-- MAIN PASS DISPLAY -->
    <main class="page">
        <div class="ticket-outer">
            <div class="ticket-inner">

                <!-- MAIN TICKET PANEL -->
                <div class="ticket-main">
                    <div class="brand-row">
                        <span class="brand">ANTICKETS</span>
                        <span class="tag">Verified Pass</span>
                    </div>

                    <div class="event-row">
                        <div class="cover">
                            <?php if ($cover): ?>
                                <img src="<?php echo e($cover); ?>" alt="Event Cover">
                            <?php else: ?>
                                <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:var(--tan);"><i class="fa-solid fa-ticket fa-2x"></i></div>
                            <?php endif; ?>
                        </div>
                        <div class="event-info">
                            <h2><?php echo e($t['event_name']); ?></h2>
                            <div class="info-line">
                                <i class="fa-regular fa-calendar-check"></i>
                                <span><?php echo e($date_time_label); ?></span>
                            </div>
                            <div class="info-line">
                                <i class="fa-solid fa-location-dot"></i>
                                <span><?php echo e($t['venue']); ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="seat-row">
                        <div class="seat-cell">
                            <small>Section</small>
                            <strong><?php echo e($section); ?></strong>
                        </div>
                        <div class="seat-cell">
                            <small>Row</small>
                            <strong><?php echo e($row); ?></strong>
                        </div>
                        <div class="seat-cell">
                            <small>Seat</small>
                            <strong><?php echo e($seat); ?></strong>
                        </div>
                    </div>

                    <div class="price-row">
                        <div><small>Ticket Tier</small><strong><?php echo e($section); ?></strong></div>
                        <div><small>QTY</small><strong><?php echo (int)$t['quantity']; ?></strong></div>
                        <div><small>Unit Price</small><strong>₱<?php echo number_format((float)$t['unit_price']); ?></strong></div>
                        <div><small>Subtotal</small><strong>₱<?php echo number_format((float)($t['subtotal'] ?? ($t['unit_price'] * $t['quantity']))); ?></strong></div>
                    </div>
                    <div class="price-row" style="grid-template-columns:1fr 1fr; margin-top:-10px;">
                        <div><small>VAT (12%)</small><strong>₱<?php echo number_format((float)($t['vat_amount'] ?? (($t['unit_price'] * $t['quantity']) * 0.12))); ?></strong></div>
                        <div><small><?php echo $is_pending_payment ? 'Total Due' : 'Total Paid'; ?></small><strong>₱<?php echo number_format((float)$t['total']); ?></strong></div>
                    </div>
                    <?php if ($is_pending_payment && !empty($t['payment_ref'])): ?>
                    <div class="pay-row"><i class="fa-solid fa-clock"></i><div><strong>Payment Status:</strong> Pending (Ref: <?php echo e($t['payment_ref']); ?>)</div></div>
                    <?php endif; ?>

                    <div class="pay-row">
                        <i class="fa-regular fa-credit-card"></i>
                        <div>
                            <strong>Payment Method:</strong> 
                            <?php echo e($t['pay_method'] ?? 'Credit/Debit Card'); ?>
                            <?php if (!empty($t['card_last4'])): ?> (**** <?php echo e($t['card_last4']); ?>)<?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- STUB / VERIFICATION SIDEBAR -->
                <div class="ticket-stub">
                    <div>
                        <div class="stub-label">Ticket Reference</div>
                        <div class="stub-no"><?php echo e($t['ticket_no']); ?></div>
                        <img class="qr" src="https://api.qrserver.com/v1/create-qr-code/?size=300x300&margin=0&data=<?php echo urlencode($t['ticket_no']); ?>" alt="Pass QR Code">
                    </div>

                    <div class="summary-grid">
                        <div>
                            <span>Customer Name</span>
                            <strong><?php echo e($t['name']); ?></strong>
                        </div>
                        <div>
                            <span>Email</span>
                            <strong><?php echo e($t['email']); ?></strong>
                        </div>
                        <div>
                            <span>Phone</span>
                            <strong><?php echo e($t['phone']); ?></strong>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <?php if (!$email_confirmed): ?>
        <div style="max-width:980px;margin:20px auto 0;background:#F4F7FA;border:1px solid #F5D57A;border-radius:14px;padding:20px;color:#627D98;">
            <h3 style="margin:0 0 8px;font-size:18px;color:#102A43;"><i class="fa-solid fa-envelope-circle-check"></i> Confirm your email before printing</h3>
            <p style="margin:0 0 12px;font-size:14px;line-height:1.7;">A confirmation email should be sent to <strong><?php echo e($t['email']); ?></strong>. Please confirm your email first, then you can print/save your e-ticket.</p>
            <form method="POST" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                <?php echo antickets_csrf_field(); ?>
                <button type="submit" name="confirm_email" value="1" style="background:#102A43;color:#fff;border:none;padding:12px 16px;border-radius:8px;font-weight:700;cursor:pointer;">I have confirmed my email</button>
                <span style="font-size:12px;color:#627D98;">(Email delivery depends on SMTP setup.)</span>
            </form>
        </div>
        <?php endif; ?>

        <div class="actions">
            <button type="button" class="btn-download" onclick="<?php echo $email_confirmed ? 'window.print()' : "alert('Please confirm your email first before printing your e-ticket.'); return false;"; ?>" style="<?php echo $email_confirmed ? '' : 'opacity:.55;cursor:not-allowed;'; ?>">
                <i class="fa-solid fa-print"></i> Print / Save E-Ticket
            </button>
        </div>
    </main>

</body>
</html>
<?php ob_end_flush(); ?>