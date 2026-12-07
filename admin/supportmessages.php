<?php
ob_start();
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();

require_once __DIR__ . '/../includes/config.php';
$conn = antickets_db_connect();
require_once __DIR__ . '/../includes/mail_config.php';

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

/* ===== SEND REPLY TO USER ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_reply'], $_POST['message_id'], $_POST['reply'])) {
    if (!antickets_verify_csrf()) {
        http_response_code(403);
        die('Invalid security token.');
    }
    $rid = (int)$_POST['message_id'];
    $reply = trim($_POST['reply']);
    $rs = $conn->prepare("SELECT name, email, subject FROM support_messages WHERE id = ? LIMIT 1");
    $rs->bind_param("i", $rid);
    $rs->execute();
    $rr = $rs->get_result()->fetch_assoc();
    $rs->close();

    if ($rr && $reply !== '') {
        $ins = $conn->prepare("INSERT INTO support_replies (message_id, sender, reply) VALUES (?, 'Admin', ?)");
        $ins->bind_param("is", $rid, $reply);
        $ins->execute();
        $ins->close();

        $subject = 'Re: ' . ($rr['subject'] ?: 'Your ANTICKETS support message');
        $body = '<div style="font-family:Arial,sans-serif;background:#F4F7FA;padding:24px;">'
              . '<div style="max-width:560px;margin:auto;background:#fff;border-radius:12px;padding:24px;">'
              . '<h2 style="color:#102A43;margin-top:0;">ANTICKETS Support Reply</h2>'
              . '<p>Hi ' . htmlspecialchars($rr['name']) . ',</p>'
              . '<p>Thank you for contacting ANTICKETS Support. Here is our reply to your message:</p>'
              . '<div style="background:#F4F7FA;border-left:4px solid #FF8A00;padding:14px 16px;border-radius:8px;color:#243B53;white-space:pre-wrap;">' . nl2br(htmlspecialchars($reply)) . '</div>'
              . '<p style="color:#627D98;font-size:13px;margin-top:18px;">If you need further assistance, please contact us again through the ANTICKETS Contact Support page.</p>'
              . '<p style="color:#94A3B8;font-size:12px;margin-top:14px;">This is an automated message. Please do not reply to this email.</p>'
              . '</div></div>';
        $sent = antickets_send_mail($rr['email'], $rr['name'], $subject, $body);
        header("Location: supportmessages.php?reply=" . ($sent['ok'] ? 'ok' : 'fail'));
        exit();
    }
    header("Location: supportmessages.php?reply=empty");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['message_id'], $_POST['new_status'])) {
    if (!antickets_verify_csrf()) {
        http_response_code(403);
        die('Invalid security token.');
    }
    $id = (int)$_POST['message_id'];
    $status = $_POST['new_status'];
    $allowed = ['Open', 'Ongoing', 'Resolved'];
    if (in_array($status, $allowed, true)) {
        $stmt = $conn->prepare("UPDATE support_messages SET status = ? WHERE id = ?");
        $stmt->bind_param("si", $status, $id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: supportmessages.php");
    exit();
}

$filter = $_GET['status'] ?? 'All';
$allowedFilters = ['All', 'Open', 'Ongoing', 'Resolved'];
if (!in_array($filter, $allowedFilters, true)) $filter = 'All';

if ($filter === 'All') {
    $messagesResult = $conn->query("SELECT * FROM support_messages ORDER BY created_at DESC");
} else {
    $stmt = $conn->prepare("SELECT * FROM support_messages WHERE status = ? ORDER BY created_at DESC");
    $stmt->bind_param("s", $filter);
    $stmt->execute();
    $messagesResult = $stmt->get_result();
}

$counts = ['Open' => 0, 'Ongoing' => 0, 'Resolved' => 0];
$cres = $conn->query("SELECT status, COUNT(*) c FROM support_messages GROUP BY status");
if ($cres) { while ($r = $cres->fetch_assoc()) { $counts[$r['status']] = (int)$r['c']; } }

/* Previous replies, grouped by message id */
$repliesByMessage = [];
$rres = $conn->query("SELECT message_id, sender, reply, created_at FROM support_replies ORDER BY created_at ASC");
if ($rres) { while ($r = $rres->fetch_assoc()) { $repliesByMessage[(int)$r['message_id']][] = $r; } }

$replyNotice = '';
if (isset($_GET['reply'])) {
    if ($_GET['reply'] === 'ok') $replyNotice = '<div class="notice ok"><i class="fa-solid fa-circle-check"></i> Reply saved and sent to the user\'s email.</div>';
    elseif ($_GET['reply'] === 'fail') $replyNotice = '<div class="notice err"><i class="fa-solid fa-circle-exclamation"></i> Reply saved, but the email could not be sent. Check mail_config.php.</div>';
    else $replyNotice = '<div class="notice err"><i class="fa-solid fa-circle-exclamation"></i> Please write a reply before sending.</div>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Support Messages | ANTICKETS Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Lora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root { --navy:#102A43; --blue:#1976D2; --orange:#FF8A00; --bg:#F4F7FA; --border:#D9E2EC; --muted:#627D98; --text:#243B53; }
        * { box-sizing:border-box; margin:0; padding:0; }
        body { font-family:"DM Sans",sans-serif; background:var(--bg); color:var(--text); }
        .sidebar { width:250px; height:100vh; position:fixed; top:0; left:0; background:var(--navy); color:#fff; display:flex; flex-direction:column; z-index:300; transition:transform 240ms cubic-bezier(0.32, 0.72, 0, 1); }
        .sidebar-logo { height:90px; display:flex; align-items:center; padding:15px 25px; border-bottom:1px solid rgba(255,255,255,.12); }
        .sidebar-logo img { width:150px; max-height:65px; object-fit:contain; }
        .admin-profile { display:flex; align-items:center; gap:13px; padding:25px 20px; border-bottom:1px solid rgba(255,255,255,.12); }
        .profile-icon { width:43px; height:43px; border:1px solid rgba(255,255,255,.6); border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:21px; }
        .profile-name { font-weight:700; font-size:16px; }
        .profile-role { font-size:12px; color:#B9C2D0; margin-top:4px; }
        .sidebar-menu { padding:20px 12px; }
        .sidebar-menu a { display:flex; align-items:center; gap:15px; padding:15px 17px; color:#E7EAF1; font-size:14px; border-radius:9px; margin-bottom:7px; transition:background-color 150ms ease, color 150ms ease; text-decoration:none; }
        .sidebar-menu a i { width:20px; font-size:18px; text-align:center; }
        .sidebar-menu a:hover { background:rgba(255,255,255,.12); }
        .sidebar-menu a.active { background:#F4F7FA; color:var(--navy); font-weight:700; border-left:4px solid var(--orange); }
        .main { margin-left:250px; min-height:100vh; }
        .menu-toggle { display:none; width:44px; height:44px; border:none; border-radius:9px; background:var(--navy); color:#fff; font-size:17px; cursor:pointer; align-items:center; justify-content:center; }
        .sidebar-overlay { display:none; position:fixed; inset:0; background:rgba(16,42,67,.45); z-index:200; }
        .topbar { height:75px; background:#F4F7FA; border-bottom:1px solid var(--border); display:flex; align-items:center; justify-content:space-between; gap:14px; padding:0 35px; }
        .topbar-left { display:flex; align-items:center; gap:12px; min-width:0; }
        .topbar-title { font-size:16px; font-weight:700; color:var(--navy); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .topbar-right { display:flex; align-items:center; gap:22px; margin-left:auto; }
        .table-scroll { width:100%; overflow-x:auto; }
        .wrap { max-width:1200px; margin:28px auto; padding:0 20px; }
        h1 { font-family:"Lora",serif; color:var(--navy); font-size:32px; margin-bottom:6px; }
        .sub { color:var(--muted); margin-bottom:20px; }
        .stats { display:flex; gap:12px; margin-bottom:18px; flex-wrap:wrap; }
        .stat { background:#fff; border:1px solid var(--border); border-radius:12px; padding:14px 18px; min-width:140px; }
        .stat span { display:block; font-size:12px; color:var(--muted); font-weight:700; text-transform:uppercase; }
        .stat strong { font-size:26px; color:var(--navy); font-variant-numeric:tabular-nums; }
        .filters { display:flex; gap:8px; margin-bottom:16px; flex-wrap:wrap; }
        .filters a { min-height:44px; display:inline-flex; align-items:center; padding:9px 14px; border-radius:8px; border:1px solid var(--border); background:#fff; color:var(--navy); text-decoration:none; font-weight:700; font-size:13px; }
        .filters a.active { background:var(--navy); color:#fff; border-color:var(--navy); }
        .card { background:#fff; border:1px solid var(--border); border-radius:14px; overflow:hidden; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:14px 14px; border-bottom:1px solid var(--border); text-align:left; vertical-align:top; font-size:14px; }
        th { background:#F8FAFC; color:var(--navy); font-size:12px; text-transform:uppercase; letter-spacing:.5px; }
        .badge { display:inline-block; padding:5px 10px; border-radius:999px; font-size:11px; font-weight:800; }
        .b-open { background:#FEF3C7; color:#92400E; }
        .b-ongoing { background:#DBEAFE; color:#1D4ED8; }
        .b-resolved { background:#D1FAE5; color:#065F46; }
        .msg { max-width:420px; white-space:pre-wrap; color:#334E68; }
        select, button { font:inherit; }
        .actions { display:flex; gap:8px; align-items:center; }
        .actions select { min-height:44px; padding:8px 10px; border:1px solid var(--border); border-radius:8px; font-size:16px; }
        .actions button { min-height:44px; padding:8px 14px; border:none; border-radius:8px; background:var(--blue); color:#fff; font-weight:700; cursor:pointer; transition:background-color 150ms ease, transform 150ms cubic-bezier(0.23, 1, 0.32, 1); }
        .actions button:active { transform:scale(0.97); }
        .empty { padding:28px; color:var(--muted); text-align:center; }
        .notice { padding:12px 16px; border-radius:10px; margin-bottom:16px; font-size:14px; font-weight:700; }
        .notice.ok { background:#D1FAE5; color:#065F46; border:1px solid #34D399; }
        .notice.err { background:#FFE9D6; color:#92400E; border:1px solid #FF8A00; }
        .reply-box { margin-top:12px; min-width:260px; }
        .reply-box textarea { width:100%; min-height:70px; padding:10px 12px; border:1px solid var(--border); border-radius:8px; font:inherit; font-size:16px; resize:vertical; color:var(--text); }
        .reply-box button { min-height:44px; margin-top:8px; padding:8px 14px; border:none; border-radius:8px; background:var(--orange); color:#102A43; font-weight:800; cursor:pointer; transition:transform 150ms cubic-bezier(0.23, 1, 0.32, 1); }
        .reply-box button:active { transform:scale(0.97); }
        .reply-history { margin-top:10px; border-top:1px dashed var(--border); padding-top:8px; }
        .reply-history .r { font-size:12px; color:#334E68; background:#F8FAFC; border-radius:8px; padding:8px 10px; margin-top:6px; white-space:pre-wrap; }
        .reply-history .r strong { color:var(--navy); }
        @media (max-width:900px) {
            .sidebar { transform:translateX(-100%); }
            .sidebar.open { transform:translateX(0); }
            .sidebar-overlay.show { display:block; }
            .main { margin-left:0; }
            .menu-toggle { display:inline-flex; }
            .topbar { padding:0 16px; height:64px; }
            .wrap { margin:18px auto; padding:0 12px; }
            h1 { font-size:26px; }
            .stats { gap:8px; }
            .stat { flex:1 1 110px; min-width:0; padding:12px; }
            .stat strong { font-size:21px; }
            .filters { gap:6px; }
            .filters a { padding:8px 11px; font-size:12px; }
            table, thead, tbody, th, td, tr { display:block; width:100%; }
            thead { display:none; }
            tr { border-bottom:2px solid var(--border); padding:12px 14px; }
            td { border:none; padding:6px 0; display:flex; gap:10px; align-items:flex-start; font-size:13px; }
            td::before { content:attr(data-label); flex:0 0 110px; font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:.4px; color:var(--muted); padding-top:2px; }
            .msg { max-width:none; white-space:pre-wrap; }
            .reply-box { width:100%; min-width:0; }
            .actions { flex-wrap:wrap; }
        }
        @media (max-width:480px) {
            .topbar-right { gap:10px; }
            td::before { flex-basis:90px; font-size:10px; }
            .stat span { font-size:10px; }
        }
        @media (prefers-reduced-motion:reduce) {
            *, *::before, *::after { scroll-behavior:auto !important; transition-duration:0.01ms !important; animation-duration:0.01ms !important; }
        }
    </style>
</head>
<body>
    <aside class="sidebar">
        <div class="sidebar-logo">
            <img src="../assets/images/antickets_logo.png" alt="ANTICKETS Logo">
        </div>
        <div class="admin-profile">
            <div class="profile-icon"><i class="fa-solid fa-user"></i></div>
            <div>
                <div class="profile-name">Administrator</div>
                <div class="profile-role">Admin Account</div>
            </div>
        </div>
        <nav class="sidebar-menu">
            <a href="admindashboard.php"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
            <a href="eventmanagement.php"><i class="fa-regular fa-calendar-days"></i><span>Event Management</span></a>
            <a href="ticketinventory.php"><i class="fa-solid fa-ticket"></i><span>Ticket Inventory</span></a>
            <a href="usermanagement.php"><i class="fa-solid fa-users"></i><span>User Management</span></a>
            <a href="sales.php"><i class="fa-solid fa-chart-column"></i><span>Sales</span></a>
            <a href="supportmessages.php" class="active"><i class="fa-solid fa-envelope-open-text"></i><span>Support Messages</span></a>
            <a href="adminaccount.php"><i class="fa-solid fa-gear"></i><span>Account</span></a>
        </nav>
    </aside>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <div class="main">
    <header class="topbar">
        <div class="topbar-left">
            <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle menu"><i class="fa-solid fa-bars"></i></button>
            <div class="topbar-title">Support Messages</div>
        </div>
        <div class="topbar-right">
            <?php include 'admin_topbar.php'; ?>
        </div>
    </header>
    <div class="wrap">
        <h1>Support Messages</h1>
        <p class="sub">Messages sent by users from the Contact Support page.</p>
        <?php echo $replyNotice; ?>
        <div class="stats">
            <div class="stat"><span>Open</span><strong><?php echo (int)$counts['Open']; ?></strong></div>
            <div class="stat"><span>Ongoing</span><strong><?php echo (int)$counts['Ongoing']; ?></strong></div>
            <div class="stat"><span>Resolved</span><strong><?php echo (int)$counts['Resolved']; ?></strong></div>
        </div>
        <div class="filters">
            <?php foreach ($allowedFilters as $f): ?>
                <a href="supportmessages.php?status=<?php echo urlencode($f); ?>" class="<?php echo $filter === $f ? 'active' : ''; ?>"><?php echo e($f); ?></a>
            <?php endforeach; ?>
        </div>
        <div class="card">
            <?php if ($messagesResult && $messagesResult->num_rows > 0): ?>
            <div class="table-scroll">
            <table>
                <thead><tr><th>ID</th><th>Sender</th><th>Subject</th><th>Message</th><th>Status</th><th>Date</th><th>Reply / History</th><th>Action</th></tr></thead>
                <tbody>
                    <?php while ($row = $messagesResult->fetch_assoc()):
                        $st = $row['status'] ?? 'Open';
                        $cls = $st === 'Resolved' ? 'b-resolved' : ($st === 'Ongoing' ? 'b-ongoing' : 'b-open');
                    ?>
                    <tr>
                        <td data-label="ID">#<?php echo (int)$row['id']; ?></td>
                        <td data-label="Sender"><strong><?php echo e($row['name']); ?></strong><br><span style="color:var(--muted); font-size:12px;"><?php echo e($row['email']); ?></span></td>
                        <td data-label="Subject"><?php echo e($row['subject'] ?: '(No subject)'); ?></td>
                        <td class="msg" data-label="Message"><?php echo e($row['message']); ?></td>
                        <td data-label="Status"><span class="badge <?php echo $cls; ?>"><?php echo e($st); ?></span></td>
                        <td data-label="Date" style="white-space:nowrap; color:var(--muted); font-size:12px;"><?php echo e($row['created_at']); ?></td>
                        <td data-label="Reply / History">
                            <div class="reply-box">
                                <form method="POST">
                                    <?php echo antickets_csrf_field(); ?>
                                    <input type="hidden" name="message_id" value="<?php echo (int)$row['id']; ?>">
                                    <textarea name="reply" placeholder="Type your reply to this user..." aria-label="Reply to user" required></textarea>
                                    <button type="submit" name="send_reply" value="1"><i class="fa-solid fa-paper-plane"></i> Send Reply</button>
                                </form>
                                <?php if (!empty($repliesByMessage[(int)$row['id']])): ?>
                                    <div class="reply-history">
                                        <?php foreach ($repliesByMessage[(int)$row['id']] as $rep): ?>
                                            <div class="r"><strong><?php echo e($rep['sender']); ?> · <?php echo e($rep['created_at']); ?></strong><br><?php echo nl2br(e($rep['reply'])); ?></div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td data-label="Action">
                            <form method="POST" class="actions">
                                <?php echo antickets_csrf_field(); ?>
                                <input type="hidden" name="message_id" value="<?php echo (int)$row['id']; ?>">
                                <select name="new_status" aria-label="Message status">
                                    <?php foreach (['Open','Ongoing','Resolved'] as $opt): ?>
                                        <option value="<?php echo $opt; ?>" <?php echo $st === $opt ? 'selected' : ''; ?>><?php echo $opt; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit">Save</button>
                            </form>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
            </div>
            <?php else: ?>
                <div class="empty">No support messages found.</div>
            <?php endif; ?>
        </div>
    </div>
    </div>
    <script>
    (function () {
        var btn = document.getElementById('menuToggle');
        var sidebar = document.querySelector('.sidebar');
        var overlay = document.getElementById('sidebarOverlay');
        function close() { sidebar.classList.remove('open'); overlay.classList.remove('show'); }
        if (btn) btn.addEventListener('click', function () {
            var open = !sidebar.classList.contains('open');
            sidebar.classList.toggle('open', open);
            overlay.classList.toggle('show', open);
        });
        if (overlay) overlay.addEventListener('click', close);
        window.addEventListener('resize', function () { if (window.innerWidth > 900) close(); });
    })();
    </script>
</body>
</html>
<?php $conn->close(); ob_end_flush(); ?>