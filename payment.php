<?php
ob_start();
session_start();

date_default_timezone_set("Asia/Manila");

if (!isset($_SESSION['username']) && !isset($_SESSION['user_id']) && !isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

/* =========================================
   DATABASE CONNECTION
========================================= */

$conn = new mysqli("localhost", "root", "", "user");
if ($conn->connect_error) { 
    die("Connection failed: " . $conn->connect_error); 
}
$conn->set_charset("utf8mb4");

/* =========================================
   HELPERS & PARAMETERS
========================================= */

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

/* Demo mode: a confirmed QR payment is treated as paid instantly so the
   demo can show the success page without real payment verification. */
define('PAYMENT_DEMO_MODE', true);

$event_id = $_POST['event_id'] ?? $_GET['id'] ?? 1;
$ticket_type = $_POST['ticket_type'] ?? $_GET['ticket_type'] ?? 'SVIP';
// Server-side price: look up from ticket_types instead of trusting the client
$pt_stmt = $conn->prepare("SELECT price, available_quantity, total_quantity FROM ticket_types WHERE ticket_name = ? AND id = ?");
$pt_stmt->bind_param("si", $ticket_type, $event_id);
$pt_stmt->execute();
$pt_row = $pt_stmt->get_result()->fetch_assoc() ?: [];
$unit_price = (float)($pt_row['price'] ?? 0);
$available_qty  = (int)($pt_row['available_quantity'] ?? 0);
$total_ticket_qty = (int)($pt_row['total_quantity'] ?? 0);
// Clamp quantity to available stock and at least 1
$quantity = max(1, min(
    (int)($_POST['quantity'] ?? $_GET['quantity'] ?? 1),
    $available_qty > 0 ? $available_qty : $total_ticket_qty
));
$subtotal = $unit_price * $quantity;
$vat_rate = 0.12;
$vat_amount = $subtotal * $vat_rate;
$total_price = $subtotal + $vat_amount;

// Decrement available_quantity atomically if we have a live connection and stock remains
if ($conn->connect_error === false && $available_qty > 0) {
    $new_avail = $available_qty - $quantity;
    $conn->prepare("UPDATE ticket_types SET available_quantity = ? WHERE ticket_name = ? AND id = ?")
        ->bind_param("iii", $new_avail, $ticket_type, $event_id)
        ->execute();
}

$stmt = $conn->prepare("SELECT * FROM events WHERE id = ?");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();

if (!$event) {
    die("Event not found.");
}

/* =========================================
   CURRENT USER & EMAIL VERIFICATION STATE
   ========================================= */

require_once __DIR__ . '/verification.php';

$current_user = [];
if (!empty($_SESSION['username'])) {
    $cu = $conn->prepare("SELECT id, fullname, email, email_verified FROM login WHERE username = ? LIMIT 1");
    $cu->bind_param("s", $_SESSION['username']);
    $cu->execute();
    $current_user = $cu->get_result()->fetch_assoc() ?: [];
    $cu->close();
} elseif (!empty($_SESSION['id'])) {
    $cu = $conn->prepare("SELECT id, fullname, email, email_verified FROM login WHERE id = ? LIMIT 1");
    $cu->bind_param("i", $_SESSION['id']);
    $cu->execute();
    $current_user = $cu->get_result()->fetch_assoc() ?: [];
    $cu->close();
}

$current_user_id = (int)($current_user['id'] ?? $_SESSION['id'] ?? 0);
$user_is_verified = !empty($current_user['email_verified']);

$verification_required = !$user_is_verified;
$verification_notice = '';
$verification_notice_type = '';

/* Where the verification link should return the user after success. */
$checkout_return = 'payment.php?id=' . urlencode((string)$event_id)
    . '&ticket_type=' . urlencode((string)$ticket_type)
    . '&unit_price=' . urlencode((string)$unit_price)
    . '&quantity=' . urlencode((string)$quantity);

/* "Resend Verification Email" button in the modal. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend_verification'])) {
    if ($current_user_id > 0 && !empty($current_user['email'])) {
        $verify = antickets_send_verification_email(
            $conn,
            $current_user_id,
            (string)$current_user['email'],
            (string)($current_user['fullname'] ?? ''),
            $checkout_return
        );

        if ($verify['ok']) {
            $verification_notice = 'Verification email sent. Please check your inbox.';
            $verification_notice_type = 'success';
        } else {
            $verification_notice = 'We could not send the verification email right now. Please try again.';
            $verification_notice_type = 'error';
            error_log('ANTICKETS payment verification email failed: ' . $verify['error']);
        }
    }
    $verification_required = !$user_is_verified;
}

/* =========================================
   PROCESS PAYMENT SUBMISSION
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_payment'])) {
    if (!$user_is_verified) {
        /* Backend gate: block payment and auto-send a verification email. */
        $verification_required = true;

        if ($verification_notice === '' && $current_user_id > 0 && !empty($current_user['email'])) {
            $verify = antickets_send_verification_email(
                $conn,
                $current_user_id,
                (string)$current_user['email'],
                (string)($current_user['fullname'] ?? ''),
                $checkout_return
            );

            if ($verify['ok']) {
                $verification_notice = 'Verify your email to continue. We just sent a verification link to ' . $current_user['email'] . '.';
                $verification_notice_type = 'success';
            } else {
                $verification_notice = 'Verify your email to continue. We could not send the verification email — please use Resend below.';
                $verification_notice_type = 'error';
                error_log('ANTICKETS payment verification email failed: ' . $verify['error']);
            }
        } elseif ($current_user_id <= 0) {
            $verification_notice = 'Please log in again so we can verify your email before payment.';
            $verification_notice_type = 'error';
        }
    } else {
    $ticket_no = "ANT-" . rand(1000, 9999);
    $user_name = trim($_POST['fullname'] ?? '');
    $user_email = trim($_POST['email'] ?? '');
    $user_phone = preg_replace('/\D/', '', trim($_POST['phone'] ?? ''));
    if (strlen($user_phone) !== 11) {
        die("Contact number must be exactly 11 digits.");
    }
    
    $order_event_id = (int)($event['id'] ?? $event_id);
    $order_user_id = (int)($_SESSION['id'] ?? $_SESSION['user_id'] ?? 0);
    $order_qty = (int)$quantity;
    $order_total = (float)$total_price;

    $pay_labels = ['credit' => 'Credit Card', 'debit' => 'Debit Card', 'qr' => 'QR Payment'];
    $pay_key = $_POST['pay_method'] ?? 'credit';
    $order_method = $pay_labels[$pay_key] ?? 'Credit Card';

    $card_digits = preg_replace('/\D/', '', $_POST['card_number'] ?? '');
    $card_last4 = ($order_method !== 'QR Payment' && strlen($card_digits) >= 4) ? substr($card_digits, -4) : '';

    $payment_status = ($pay_key === 'qr' && !PAYMENT_DEMO_MODE) ? 'Pending' : 'Paid';
    $payment_ref = ($pay_key === 'qr') ? ('QR-' . strtoupper(substr(md5($ticket_no . time()), 0, 10))) : null;

    $ins = $conn->prepare("INSERT INTO orders (event_id, user_id, ticket_type, quantity, total_price, pay_method, payment_status, payment_ref, ticket_no) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $ins->bind_param("iisidssss", $order_event_id, $order_user_id, $ticket_type, $order_qty, $order_total, $order_method, $payment_status, $payment_ref, $ticket_no);
    $ins->execute();
    $ins->close();

    $att = $conn->prepare("INSERT INTO attendees (event_id, name, email, ticket_type, ticket_no) VALUES (?, ?, ?, ?, ?)");
    $att->bind_param("issss", $order_event_id, $user_name, $user_email, $ticket_type, $ticket_no);
    $att->execute();
    $att->close();

    if ($order_user_id > 0) {
        $notifTitle = ($payment_status === 'Pending') ? 'Ticket booking submitted' : 'Ticket purchase confirmed';
        $notifMsg = ($payment_status === 'Pending')
            ? 'Your booking for ' . ($event['title'] ?? 'an event') . ' was submitted and is pending payment verification. Ref: ' . $ticket_no
            : 'You successfully booked ' . $quantity . ' ticket(s) for ' . ($event['title'] ?? 'an event') . '. Ref: ' . $ticket_no;
        $notifType = 'ticket';
        $n = $conn->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)");
        if ($n) { $n->bind_param("isss", $order_user_id, $notifTitle, $notifMsg, $notifType); $n->execute(); $n->close(); }
    }

    require_once __DIR__ . '/mail_config.php';
    $body = '<div style="font-family:Arial,sans-serif;background:#F4F7FA;padding:24px;"><div style="max-width:560px;margin:auto;background:#fff;border-radius:12px;padding:24px;"><h2 style="color:#102A43;margin-top:0;">Order Confirmation</h2><p>Hi '.htmlspecialchars($user_name).',</p><p>Your order has been received.</p><p><strong>Ticket No:</strong> '.htmlspecialchars($ticket_no).'<br><strong>Event:</strong> '.htmlspecialchars($event['title'] ?? '').'<br><strong>Section:</strong> '.htmlspecialchars($ticket_type).'<br><strong>Qty:</strong> '.(int)$quantity.'<br><strong>Subtotal:</strong> ₱'.number_format($subtotal,2).'<br><strong>VAT (12%):</strong> ₱'.number_format($vat_amount,2).'<br><strong>Total:</strong> ₱'.number_format($total_price,2).'<br><strong>Payment Status:</strong> '.htmlspecialchars($payment_status).'</p><p style="color:#627D98;font-size:13px;">Please confirm this email before printing your e-ticket.</p><p style="color:#94A3B8;font-size:12px;margin-top:14px;">This is an automated message. Please do not reply to this email.</p></div></div>';
    $mailResult = antickets_send_mail($user_email, $user_name, 'ANTICKETS Order Confirmation (' . $ticket_no . ')', $body);
    $email_sent = $mailResult['ok'];
    $email_error = $mailResult['error'];
    if (!$email_sent) error_log('ANTICKETS order email failed: ' . $email_error);

    $_SESSION['last_ticket'] = [
        'ticket_no'      => $ticket_no,
        'event_id'       => $order_event_id,
        'event_name'     => $event['title'] ?? $event['event_name'] ?? 'EVENT NAME',
        'venue'          => $event['venue'] ?? 'Philippine Arena',
        'date'           => $event['event_date'] ?? $event['date'] ?? 'Tue, Sep 29, 2026',
        'time'           => $event['event_time'] ?? '',
        'image'          => $event['image'] ?? $event['image_path'] ?? '',
        'pay_method'     => $order_method,
        'payment_status' => $payment_status,
        'payment_ref'    => $payment_ref,
        'card_last4'     => $card_last4,
        'ticket_type'    => $ticket_type,
        'quantity'       => $quantity,
        'unit_price'     => $unit_price,
        'subtotal'       => $subtotal,
        'vat_rate'       => $vat_rate,
        'vat_amount'     => $vat_amount,
        'total'          => $total_price,
        'name'           => $user_name,
        'email'          => $user_email,
        'phone'          => $user_phone,
        'email_sent'     => $email_sent,
        'email_error'    => $email_error
    ];
    if ($pay_key === 'qr' && PAYMENT_DEMO_MODE) {
        header("Location: payment_success.php");
    } else {
        header("Location: eticket.php");
    }
    exit();
    }
}

// Prefill contact details
$me = [];
if (isset($_SESSION['username'])) {
    $me_stmt = $conn->prepare("SELECT fullname, email FROM login WHERE username = ?");
    $me_stmt->bind_param("s", $_SESSION['username']);
    $me_stmt->execute();
    $me = $me_stmt->get_result()->fetch_assoc() ?: [];
}

// Ticket display formatting
$parts = array_map('trim', explode(',', $ticket_type, 2));
$section = $parts[0];
$seat = isset($parts[1]) && $parts[1] !== '' ? $section . ' ' . $parts[1] : $section;
$row_label = (stripos($section, 'SVIP') !== false) ? 'FIRST' : 'OPEN';
$date_ts = strtotime($event['event_date'] ?? $event['date'] ?? '');
$date_label = $date_ts ? date('F j, Y', $date_ts) : '';
$time_ts = !empty($event['event_time']) ? strtotime($event['event_time']) : false;

$img_val = $event['image'] ?? $event['image_path'] ?? '';
$cover = (!empty($img_val) && file_exists(__DIR__ . '/uploads/' . basename($img_val))) ? 'uploads/' . rawurlencode(basename($img_val)) : null;

$is_logged_in = true;
$home_page = 'homelogin.php';
$events_page = 'event.php';

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment | ANTICKETS</title>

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

        /* Breadcrumb / Title Bar */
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

        /* Main Grid */
        .main-container {
            width: 100%;
            max-width: 1280px;
            margin: 0 auto;
            padding: 40px 30px 80px;
            flex: 1;
        }

        .page-grid {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 30px;
            align-items: start;
        }

        .left-col {
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        /* Form Cards */
        .box {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 28px;
            box-shadow: var(--shadow);
        }

        .box h2 {
            font-family: "Lora", serif;
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--navy);
        }

        .field-group {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .pill-input {
            width: 100%;
            height: 48px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: var(--background);
            font-size: 13px;
            font-weight: 600;
            outline: none;
            padding: 0 16px;
            color: var(--navy);
            transition: border-color .2s;
        }

        .pill-input:focus { border-color: var(--red); background: white; }

        /* Payment Method Options */
        .pay-tiles {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-bottom: 24px;
        }

        .pay-tile {
            position: relative;
            padding: 16px 12px;
            border: 1px solid var(--border);
            border-radius: 10px;
            background: var(--background);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 8px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 700;
            transition: .2s;
        }

        .pay-tile input { position: absolute; opacity: 0; pointer-events: none; }
        .pay-tile i { font-size: 22px; color: var(--navy); }

        .pay-tile.selected {
            border-color: var(--red);
            background: white;
            box-shadow: 0 4px 12px rgba(179,30,43,0.1);
            color: var(--red);
        }

        .pay-tile.selected i { color: var(--red); }

        /* Card Section */
        .card-fields {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .card-fields label {
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--muted);
            margin-bottom: -6px;
        }

        .card-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }

        .total-summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-top: 20px;
            margin-top: 24px;
            border-top: 1px solid var(--border);
            font-size: 15px;
        }

        .total-summary strong {
            font-size: 24px;
            color: var(--red);
            font-weight: 800;
        }

        .btn-pay {
            width: 100%;
            height: 50px;
            margin-top: 20px;
            border: none;
            border-radius: 10px;
            background: var(--red);
            color: white;
            font-size: 14px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            transition: background .2s, transform .2s;
        }

        .btn-pay:hover { background: var(--red-dark); transform: translateY(-1px); }

        /* Right Column E-Ticket Card */
        .right-col {
            position: sticky;
            top: 110px;
        }

        .ticket-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            overflow: hidden;
            box-shadow: var(--shadow);
        }

        .ticket-header {
            background: var(--navy);
            color: white;
            padding: 16px 20px;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .ticket-body {
            padding: 24px;
        }

        .mini-event-info {
            display: flex;
            gap: 16px;
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--border);
        }

        .mini-cover {
            width: 70px;
            height: 70px;
            border-radius: 8px;
            overflow: hidden;
            background: var(--cream);
            flex-shrink: 0;
        }

        .mini-cover img { width: 100%; height: 100%; object-fit: cover; }

        .mini-event-info h4 {
            font-family: "Lora", serif;
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 6px;
            color: var(--navy);
        }

        .mini-event-info p {
            font-size: 12px;
            color: var(--muted);
            line-height: 1.5;
        }

        .ticket-meta-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
            margin-bottom: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid var(--border);
        }

        .meta-cell small {
            display: block;
            font-size: 10px;
            font-weight: 800;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 3px;
        }

        .meta-cell strong {
            font-size: 13px;
            color: var(--navy);
        }

        .customer-preview {
            background: var(--background);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 14px;
            font-size: 12px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .customer-preview div {
            display: flex;
            justify-content: space-between;
        }

        .customer-preview span { color: var(--muted); }
        .customer-preview strong { color: var(--navy); }

        .download-box {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            width: 100%;
            margin-top: 16px;
            padding: 14px;
            background: var(--cream);
            border: 1px solid #D9E2EC;
            border-radius: 10px;
            color: var(--navy);
            font-size: 12px;
            font-weight: 800;
            transition: .2s;
        }

        .download-box:hover { background: var(--yellow); }
        .download-note { margin-top: 8px; font-size: 11px; color: var(--red); text-align: center; }

        /* Email verification gate */
        .verify-banner {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 18px;
            padding: 14px 18px;
            border-radius: 10px;
            font-size: 13px;
            line-height: 1.6;
            font-weight: 600;
        }

        .verify-banner.success { background: #E6F4EA; border: 1px solid #CEEAD6; color: #137333; }
        .verify-banner.error { background: #FFE9D6; border: 1px solid #FFD3B0; color: #92400E; }

        .payment-locked {
            opacity: .55;
            pointer-events: none;
            user-select: none;
        }

        .verify-modal {
            position: fixed;
            inset: 0;
            z-index: 2000;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(16, 42, 67, .55);
        }

        .verify-modal-card {
            width: 100%;
            max-width: 480px;
            background: #fff;
            border-radius: 14px;
            border: 1px solid var(--border);
            box-shadow: 0 24px 60px rgba(16, 42, 67, .28);
            padding: 28px;
            text-align: center;
        }

        .verify-modal-icon {
            width: 60px;
            height: 60px;
            margin: 0 auto 16px;
            border-radius: 50%;
            background: #FEF3C7;
            color: #92400E;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
        }

        .verify-modal-card h2 {
            font-family: "Lora", serif;
            font-size: 22px;
            color: var(--navy);
            margin-bottom: 10px;
        }

        .verify-modal-card p {
            font-size: 13px;
            line-height: 1.7;
            color: var(--muted);
            margin: 0 0 16px;
        }

        .verify-modal-notice {
            padding: 11px 14px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.5;
            margin-bottom: 16px;
            text-align: left;
        }

        .verify-modal-notice.success { background: #E6F4EA; color: #137333; }
        .verify-modal-notice.error { background: #FFE9D6; color: #92400E; }

        .verify-modal-actions {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .verify-modal-actions .btn {
            min-height: 46px;
            border-radius: 9px;
            font-size: 13px;
            font-weight: 800;
            border: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
        }

        .verify-modal-actions .primary { background: var(--red); color: #fff; }
        .verify-modal-actions .primary:hover { background: var(--red-dark); }

        .verify-modal-actions .secondary {
            background: #fff;
            border: 1px solid var(--border);
            color: var(--navy);
        }

        .verify-modal-actions .secondary:hover { background: var(--background); }

        /* Responsive */
        @media (max-width: 950px) {
            .page-grid { grid-template-columns: 1fr; }
            .right-col { position: static; }
        }

        @media (max-width: 600px) {
            .navbar-inner {
                min-height: 68px;
                padding: 0 16px;
                gap: 12px;
            }

            .logo img { width: 112px; height: 42px; }

            .nav-links { gap: 14px; }

            .nav-link {
                font-size: 11px;
                letter-spacing: .5px;
                padding: 8px 0;
            }

            .login-btn {
                padding: 10px 12px;
                font-size: 11px;
                gap: 6px;
            }

            .title-inner { padding: 0 18px; }

            .main-container { padding: 20px 16px 40px; }
        }
    </style>
</head>
<body>

    <!-- NAVBAR -->
    <header class="navbar">
        <div class="navbar-inner">
            <a href="<?php echo $home_page; ?>" class="logo">
                <img src="antickets_logo.png" alt="ANTICKETS">
            </a>

            <nav class="nav-links">
                <a href="<?php echo $home_page; ?>" class="nav-link">HOME</a>
                <a href="<?php echo $events_page; ?>" class="nav-link">EVENTS</a>
            </nav>

            <div class="nav-actions">
                <a href="profile.php" class="login-btn">
                    <i class="fa-regular fa-user"></i>
                    Account
                </a>
            </div>
        </div>
    </header>

    <!-- TITLE / BREADCRUMB -->
    <div class="title-bar">
        <div class="title-inner">
            <a href="javascript:history.back()" class="back-btn" title="Back">
                <i class="fa-solid fa-arrow-left"></i>
            </a>
            <h1>Checkout & Payment</h1>
        </div>
    </div>

    <!-- MAIN FORM GRID -->
    <main class="main-container">
        <?php if (($_GET['verified'] ?? '') === '1'): ?>
            <div class="verify-banner success">
                <i class="fa-solid fa-circle-check"></i>
                <span>Email verified successfully. You can now complete your payment.</span>
            </div>
        <?php elseif (($_GET['verified'] ?? '') === 'already'): ?>
            <div class="verify-banner success">
                <i class="fa-solid fa-circle-check"></i>
                <span>This email address is already verified. You can now complete your payment.</span>
            </div>
        <?php endif; ?>

        <?php if ($verification_required): ?>
            <div class="verify-banner error">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>Email verification is required before you can pay. Please verify your email to continue.</span>
            </div>
        <?php endif; ?>

        <form method="POST" id="payForm" class="page-grid<?php echo $verification_required ? ' payment-locked' : ''; ?>">
            <input type="hidden" name="event_id" value="<?php echo (int)$event_id; ?>">
            <input type="hidden" name="ticket_type" value="<?php echo e($ticket_type); ?>">
            <input type="hidden" name="unit_price" value="<?php echo e($unit_price); ?>">
            <input type="hidden" name="quantity" value="<?php echo (int)$quantity; ?>">

            <!-- LEFT COLUMN: INPUTS -->
            <div class="left-col">
                
                <!-- CONTACT DETAILS -->
                <div class="box">
                    <h2><i class="fa-regular fa-address-card" style="color: var(--red); margin-right: 8px;"></i> Contact Details</h2>
                    <div class="field-group">
                        <input class="pill-input" type="text" name="fullname" id="fullname" required placeholder="Full Name" value="<?php echo e($me['fullname'] ?? ''); ?>">
                        <input class="pill-input" type="email" name="email" id="email" required placeholder="Email Address" value="<?php echo e($me['email'] ?? ''); ?>">
                        <input class="pill-input" type="text" name="phone" id="phone" required placeholder="09XXXXXXXXX" inputmode="numeric" maxlength="11" pattern="[0-9]{11}" title="Enter exactly 11 digits">
                    </div>
                </div>

                <!-- PAYMENT METHOD -->
                <div class="box">
                    <h2><i class="fa-regular fa-credit-card" style="color: var(--red); margin-right: 8px;"></i> Payment Method</h2>

                    <div class="pay-tiles">
                        <label class="pay-tile selected">
                            <input type="radio" name="pay_method" value="credit" checked>
                            <i class="fa-solid fa-credit-card"></i>
                            Credit Card
                        </label>
                        <label class="pay-tile">
                            <input type="radio" name="pay_method" value="debit">
                            <i class="fa-solid fa-money-check-dollar"></i>
                            Debit Card
                        </label>
                        <label class="pay-tile">
                            <input type="radio" name="pay_method" value="qr">
                            <i class="fa-solid fa-qrcode"></i>
                            QR Payment
                        </label>
                    </div>

                    <div id="cardSection" class="card-fields">
                        <div>
                            <label for="card_number">Card Number</label>
                            <input class="pill-input" type="text" id="card_number" name="card_number" inputmode="numeric" autocomplete="cc-number" placeholder="1234 5678 9101 1121" maxlength="23">
                        </div>

                        <div>
                            <label for="card_name">Name on Card</label>
                            <input class="pill-input" type="text" id="card_name" name="card_name" autocomplete="cc-name" placeholder="John Doe">
                        </div>

                        <div class="card-row">
                            <div>
                                <label for="card_exp">Expiration</label>
                                <input class="pill-input" type="text" id="card_exp" name="card_exp" autocomplete="cc-exp" placeholder="MM/YY" maxlength="5">
                            </div>
                            <div>
                                <label for="card_cvv">CVV</label>
                                <input class="pill-input" type="password" id="card_cvv" name="card_cvv" autocomplete="cc-csc" inputmode="numeric" placeholder="123" maxlength="4">
                            </div>
                        </div>
                    </div>

                    <div id="qrNote" style="display:none; margin-top: 14px; padding: 18px; border: 1px solid var(--border); border-radius: 14px; background: #F4F7FA; text-align: center;">
                        <p style="font-size: 13px; color: var(--muted); margin-bottom: 12px;">
                            <?php if (PAYMENT_DEMO_MODE): ?>
                                <i class="fa-solid fa-circle-info"></i> Demo mode: scan the QR, then confirm below. Your payment will be marked <strong>Paid</strong> instantly.
                            <?php else: ?>
                                <i class="fa-solid fa-circle-info"></i> Scan this QR to pay the exact amount, then confirm below. Your order will be marked <strong>Pending</strong> until verified.
                            <?php endif; ?>
                        </p>
                        <img id="qrPayImage" src="" alt="QR Payment Code" style="width:180px;height:180px;display:block;margin:0 auto 12px;border:1px solid var(--border);border-radius:10px;padding:8px;background:#fff;">
                        <div style="font-size:13px; color:#102A43; font-weight:700; margin-bottom:4px;">Amount: ₱<?php echo number_format($total_price, 2); ?></div>
                        <div style="font-size:12px; color:#627D98; margin-bottom:14px;">Ref: <span id="qrRefPreview"></span></div>
                        <label style="display:flex; align-items:flex-start; gap:10px; font-size:13px; color:#243B53; text-align:left; cursor:pointer;">
                            <input type="checkbox" id="qrPaidConfirm" style="margin-top:3px; width:16px; height:16px;">
                            <span>I have scanned the QR and completed the payment.</span>
                        </label>
                    </div>

                    <div class="total-summary" style="display:flex; flex-direction:column; align-items:stretch; gap:8px;">
                        <div style="display:flex; justify-content:space-between;"><span>Subtotal</span><strong>₱<?php echo number_format($subtotal, 2); ?></strong></div>
                        <div style="display:flex; justify-content:space-between; color:#627D98;"><span>VAT (12%)</span><strong>₱<?php echo number_format($vat_amount, 2); ?></strong></div>
                        <div style="display:flex; justify-content:space-between; border-top:1px solid #D9E2EC; padding-top:8px; font-size:18px; color:#102A43;"><span>Total</span><strong>₱<?php echo number_format($total_price, 2); ?></strong></div>
                    </div>

                    <button type="submit" name="complete_payment" class="btn-pay">
                        Complete Payment <i class="fa-solid fa-arrow-right" style="margin-left: 6px;"></i>
                    </button>
                </div>

            </div>

            <!-- RIGHT COLUMN: SUMMARY / E-TICKET PREVIEW -->
            <div class="right-col">
                <div class="ticket-card">
                    <div class="ticket-header">
                        <span>Order Summary</span>
                        <i class="fa-solid fa-ticket"></i>
                    </div>

                    <div class="ticket-body">
                        <div class="mini-event-info">
                            <div class="mini-cover">
                                <?php if ($cover): ?>
                                    <img src="<?php echo e($cover); ?>" alt="Event Poster">
                                <?php else: ?>
                                    <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:var(--tan);"><i class="fa-solid fa-ticket"></i></div>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h4><?php echo e($event['title'] ?? $event['event_name'] ?? 'Event Name'); ?></h4>
                                <p><?php echo e($date_label); ?><?php if ($time_ts): ?> · <?php echo date('g:i A', $time_ts); ?><?php endif; ?></p>
                                <p><?php echo e($event['venue'] ?? 'Venue TBA'); ?></p>
                            </div>
                        </div>

                        <div class="ticket-meta-grid">
                            <div class="meta-cell">
                                <small>Ticket Tier</small>
                                <strong><?php echo e($section); ?></strong>
                            </div>
                            <div class="meta-cell">
                                <small>Quantity</small>
                                <strong><?php echo (int)$quantity; ?> Seat(s)</strong>
                            </div>
                            <div class="meta-cell">
                                <small>Unit Price</small>
                                <strong>₱<?php echo number_format($unit_price, 2); ?></strong>
                            </div>
                            <div class="meta-cell">
                                <small>Payment Method</small>
                                <strong id="prevMethod">Credit Card</strong>
                                <span id="prevLast4" style="font-size: 11px; color: var(--muted); display: block;"></span>
                            </div>
                        </div>

                        <div class="customer-preview">
                            <div><span>Name:</span><strong id="prevName">&nbsp;</strong></div>
                            <div><span>Email:</span><strong id="prevEmail">&nbsp;</strong></div>
                            <div><span>Phone:</span><strong id="prevPhone">&nbsp;</strong></div>
                        </div>

                        <button type="button" class="download-box" id="downloadBtn">
                            <i class="fa-solid fa-download"></i> Download E-Tickets
                        </button>
                        <div class="download-note" id="downloadNote"></div>
                    </div>
                </div>
            </div>
        </form>

        <?php if ($verification_required): ?>
            <div class="verify-modal" role="dialog" aria-modal="true" aria-labelledby="verifyModalTitle">
                <div class="verify-modal-card">
                    <div class="verify-modal-icon">
                        <i class="fa-solid fa-envelope-circle-check"></i>
                    </div>

                    <h2 id="verifyModalTitle">Verify your email to continue</h2>

                    <p>
                        For your security, email verification is required before completing a payment.
                        <?php if (!empty($current_user['email'])): ?>
                            We sent a verification link to <strong><?php echo e($current_user['email']); ?></strong>.
                        <?php endif; ?>
                        Open the link in that email, then come back here to pay.
                    </p>

                    <?php if ($verification_notice !== ''): ?>
                        <div class="verify-modal-notice <?php echo e($verification_notice_type); ?>">
                            <?php echo e($verification_notice); ?>
                        </div>
                    <?php endif; ?>

                    <div class="verify-modal-actions">
                        <form method="POST" action="payment.php">
                            <input type="hidden" name="event_id" value="<?php echo (int)$event_id; ?>">
                            <input type="hidden" name="ticket_type" value="<?php echo e($ticket_type); ?>">
                            <input type="hidden" name="unit_price" value="<?php echo e($unit_price); ?>">
                            <input type="hidden" name="quantity" value="<?php echo (int)$quantity; ?>">

                            <button type="submit" name="resend_verification" value="1" class="btn primary" style="width:100%;">
                                <i class="fa-solid fa-paper-plane"></i> Resend Verification Email
                            </button>
                        </form>

                        <a href="profile.php" class="btn secondary">
                            <i class="fa-regular fa-user"></i> Open Account Settings
                        </a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <script>
        var form = document.getElementById('payForm');
        var tiles = document.querySelectorAll('.pay-tile');
        var cardFields = ['card_number', 'card_name', 'card_exp', 'card_cvv'].map(function (id) { return document.getElementById(id); });
        var labels = { credit: 'Credit Card', debit: 'Debit Card', qr: 'QR Payment' };

        function currentMethod() {
            var checked = form.querySelector('input[name="pay_method"]:checked');
            return checked ? checked.value : 'credit';
        }

        var qrRef = 'ANTQR-<?php echo e($ticket_type); ?>-<?php echo number_format($total_price, 2, '.', ''); ?>';
        function refreshPayment() {
            var m = currentMethod();
            tiles.forEach(function (t) {
                var radio = t.querySelector('input');
                t.classList.toggle('selected', radio && radio.checked);
            });
            var isQr = m === 'qr';
            document.getElementById('cardSection').style.display = isQr ? 'none' : 'flex';
            document.getElementById('qrNote').style.display = isQr ? 'block' : 'none';
            cardFields.forEach(function (f) { if (f) f.required = !isQr; });
            document.getElementById('prevMethod').textContent = labels[m];
            var qrImg = document.getElementById('qrPayImage');
            var qrRefPreview = document.getElementById('qrRefPreview');
            if (qrRefPreview) qrRefPreview.textContent = qrRef;
            if (qrImg) {
                var payload = 'ANTICKETS|' + qrRef + '|AMOUNT=<?php echo number_format($total_price, 2, '.', ''); ?>';
                qrImg.src = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=0&data=' + encodeURIComponent(payload);
            }
            var submitBtn = form.querySelector('button[name="complete_payment"]');
            if (submitBtn) submitBtn.innerHTML = (isQr ? 'I Have Paid via QR ' : 'Complete Payment ') + '<i class="fa-solid fa-arrow-right" style="margin-left: 6px;"></i>';
            refreshLast4();
        }

        function refreshLast4() {
            var digits = document.getElementById('card_number').value.replace(/\D/g, '');
            document.getElementById('prevLast4').textContent = (currentMethod() !== 'qr' && digits.length >= 4) ? '(**** ' + digits.slice(-4) + ')' : '';
        }

        function bindPreview(inputId, prevId) {
            var input = document.getElementById(inputId), prev = document.getElementById(prevId);
            if (!input || !prev) return;
            function sync() { prev.textContent = input.value || '\u00a0'; }
            input.addEventListener('input', sync);
            sync();
        }

        tiles.forEach(function (t) { 
            t.addEventListener('click', function () { 
                setTimeout(refreshPayment, 0); 
            }); 
        });

        document.getElementById('card_number').addEventListener('input', function (e) {
            var d = e.target.value.replace(/\D/g, '').slice(0, 19);
            e.target.value = d.replace(/(.{4})/g, '$1 ').trim();
            refreshLast4();
        });

        document.getElementById('card_exp').addEventListener('input', function (e) {
            var d = e.target.value.replace(/\D/g, '').slice(0, 4);
            e.target.value = d.length > 2 ? d.slice(0, 2) + '/' + d.slice(2) : d;
        });

        document.getElementById('card_cvv').addEventListener('input', function (e) {
            e.target.value = e.target.value.replace(/\D/g, '').slice(0, 4);
        });

        bindPreview('fullname', 'prevName');
        bindPreview('email', 'prevEmail');
        bindPreview('phone', 'prevPhone');
        var phone = document.getElementById('phone');
        if (phone) phone.addEventListener('input', function(e){ e.target.value = e.target.value.replace(/\D/g,'').slice(0,11); });

        form.addEventListener('submit', function (e) {
            if (!<?php echo $user_is_verified ? 'true' : 'false'; ?>) {
                e.preventDefault();
                var verifyModal = document.querySelector('.verify-modal');
                if (verifyModal) verifyModal.style.display = 'flex';
                return;
            }

            if (currentMethod() === 'qr') {
                var ok = document.getElementById('qrPaidConfirm');
                if (!ok || !ok.checked) {
                    e.preventDefault();
                    alert('Please scan the QR and confirm that you have completed the payment before continuing.');
                }
            }
        });

        refreshPayment();
        var dlBtn = document.getElementById('downloadBtn');
        if (dlBtn) dlBtn.addEventListener('click', function () {
            var note = document.getElementById('downloadNote');
            if (note) note.textContent = 'Please complete your payment first to issue your e-ticket.';
        });
    </script>
</body>
</html>
<?php ob_end_flush(); ?>