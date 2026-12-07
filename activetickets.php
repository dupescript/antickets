<?php
ob_start();
session_start();

date_default_timezone_set("Asia/Manila");

if (!isset($_SESSION['username']) && !isset($_SESSION['user_id']) && !isset($_SESSION['user'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'] ?? '';
$is_logged_in = true;

/* =========================================
   DATABASE CONNECTION
========================================= */

$conn = new mysqli("localhost", "root", "", "user");
if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");

function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

/* =========================================
   DATA FETCHING
========================================= */

$stmt = $conn->prepare("SELECT id, fullname FROM login WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();

$user_id = (int)($user['id'] ?? 0);
$today = date('Y-m-d');

// Fetch active upcoming tickets
$stmt = $conn->prepare("SELECT o.id, o.ticket_type, o.total_price, o.created_at, o.ticket_no, e.title, e.artist, e.event_date
                        FROM orders o
                        JOIN events e ON e.id = o.event_id
                        WHERE o.user_id = ? AND (e.event_date IS NULL OR e.event_date = '' OR e.event_date >= ?)
                        ORDER BY e.event_date ASC, o.id DESC");
$stmt->bind_param("is", $user_id, $today);
$stmt->execute();
$tickets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

function short_date($d) {
    $ts = strtotime($d ?? '');
    return $ts ? date('M j, Y', $ts) : '-';
}

$first_name = !empty($user['fullname']) ? explode(' ', trim($user['fullname']))[0] : $username;
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Active Tickets | ANTICKETS</title>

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

        * { margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; }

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

        /* Navbar Header */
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

        /* Title / Breadcrumb Bar */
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

        /* Main Container */
        .main-container {
            flex: 1;
            width: 100%;
            max-width: 1280px;
            margin: 0 auto;
            padding: 40px 30px 80px;
        }

        .profile-wrapper {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 30px;
            align-items: start;
        }

        /* Left Sidebar Menu */
        .profile-sidebar {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 24px;
            box-shadow: var(--shadow);
        }

        .welcome-box {
            padding-bottom: 20px;
            margin-bottom: 20px;
            border-bottom: 1px solid var(--border);
        }

        .welcome-box small {
            font-size: 11px;
            font-weight: 800;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 1px;
            display: block;
            margin-bottom: 4px;
        }

        .welcome-title {
            font-family: "Lora", serif;
            font-size: 22px;
            font-weight: 700;
            color: var(--navy);
            word-break: break-word;
        }

        .sidebar-menu {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .menu-item a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            border-radius: 8px;
            color: var(--navy);
            font-size: 13px;
            font-weight: 700;
            transition: .2s;
        }

        .menu-item a:hover { background: var(--cream); color: var(--red); }
        .menu-item.active a { background: var(--navy); color: white; }
        .menu-item a i { width: 18px; text-align: center; font-size: 14px; }

        /* Main Tickets Panel */
        .profile-content {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 32px;
            box-shadow: var(--shadow);
        }

        .profile-content-title {
            font-family: "Lora", serif;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 24px;
            color: var(--navy);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Table Design */
        .profile-wrapper > * { min-width: 0; }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        .tickets-table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 13px;
        }

        .tickets-table th {
            background: var(--background);
            color: var(--muted);
            font-weight: 800;
            text-transform: uppercase;
            font-size: 11px;
            letter-spacing: 0.5px;
            padding: 16px 20px;
            border-bottom: 1px solid var(--border);
        }

        .tickets-table td {
            padding: 18px 20px;
            border-bottom: 1px solid var(--border);
            color: var(--navy);
            font-weight: 600;
        }

        .tickets-table tr:last-child td { border-bottom: none; }
        .tickets-table tr:hover td { background: var(--background); }

        .tickets-table td.amount { color: var(--red); font-weight: 800; }

        .btn-qr {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 6px;
            background: var(--cream);
            border: 1px solid #D9E2EC;
            color: var(--navy);
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            transition: .2s;
        }

        .btn-qr:hover { background: var(--yellow); }
        .empty-row { text-align: center; color: var(--muted); padding: 40px !important; }

        @media (max-width: 950px) {
            .profile-wrapper { grid-template-columns: 1fr; }
        }

        @media (max-width: 768px) {
            .navbar-inner { min-height: 72px; padding: 0 16px; gap: 12px; }
            .logo img { width: 118px; height: 46px; }
            .nav-links { gap: 16px; }
            .nav-link { font-size: 11px; letter-spacing: .5px; }
            .login-btn { padding: 10px 13px; font-size: 11px; }
            .title-inner { padding: 0 16px; }
            .title-inner h1 { font-size: 21px; }
            .main-container { padding: 24px 16px 60px; }
            .profile-content { padding: 20px; border-radius: 12px; }
            .profile-content-title { font-size: 19px; margin-bottom: 18px; }
            .profile-sidebar { padding: 18px; border-radius: 12px; }
        }

        @media (max-width: 700px) {
            .tickets-table thead { display: none; }

            .tickets-table,
            .tickets-table tbody,
            .tickets-table tr,
            .tickets-table td { display: block; width: 100%; }

            .tickets-table tr {
                border-bottom: 1px solid var(--border);
                padding: 8px 0;
            }

            .tickets-table tr:last-child { border-bottom: none; }
            .tickets-table tr:hover td { background: transparent; }

            .tickets-table td {
                display: grid;
                grid-template-columns: 96px minmax(0, 1fr);
                align-items: center;
                gap: 12px;
                padding: 8px 16px;
                border-bottom: none;
                text-align: right;
            }

            .tickets-table td::before {
                content: attr(data-label);
                text-align: left;
                font-size: 10px;
                font-weight: 800;
                letter-spacing: .5px;
                text-transform: uppercase;
                color: var(--muted);
            }

            .tickets-table td > * { min-width: 0; }
            .tickets-table td .btn-qr { justify-self: end; }

            .tickets-table td.empty-row {
                display: block;
                text-align: center;
                padding: 36px 16px !important;
            }

            .tickets-table td.empty-row::before { content: none; }
        }
    </style>
</head>

<body>

    <!-- NAVBAR HEADER -->
    <header class="navbar">
        <div class="navbar-inner">
            <a href="homelogin.php" class="logo">
                <img src="antickets_logo.png" alt="ANTICKETS">
            </a>

            <nav class="nav-links">
                <a href="homelogin.php" class="nav-link">HOME</a>
                <a href="event.php" class="nav-link">EVENTS</a>
            </nav>

            <div class="nav-actions">
                <a href="profile.php" class="login-btn">
                    <i class="fa-regular fa-user"></i> Account
                </a>
            </div>
        </div>
    </header>

    <!-- TITLE BAR -->
    <div class="title-bar">
        <div class="title-inner">
            <a href="homelogin.php" class="back-btn" title="Back to Home">
                <i class="fa-solid fa-arrow-left"></i>
            </a>
            <h1>Active Tickets</h1>
        </div>
    </div>

    <!-- MAIN CONTAINER -->
    <main class="main-container">
        <div class="profile-wrapper">
            
            <!-- SIDEBAR MENU -->
            <aside class="profile-sidebar">
                <div class="welcome-box">
                    <small>Welcome back</small>
                    <h2 class="welcome-title"><?php echo e(strtoupper($first_name)); ?></h2>
                </div>

                <ul class="sidebar-menu">
                    <li class="menu-item">
                        <a href="profile.php">
                            <i class="fa-regular fa-user"></i> Profile Details
                        </a>
                    </li>
                    <li class="menu-item active">
                        <a href="activetickets.php">
                            <i class="fa-solid fa-ticket"></i> Active Tickets
                        </a>
                    </li>
                    <li class="menu-item">
                        <a href="eventhistory.php">
                            <i class="fa-solid fa-clock-rotate-left"></i> Order History
                        </a>
                    </li>
                    <li class="menu-item" style="margin-top: 12px; border-top: 1px solid var(--border); padding-top: 12px;">
                        <a href="logout.php" style="color: var(--red);">
                            <i class="fa-solid fa-right-from-bracket"></i> Sign Out
                        </a>
                    </li>
                </ul>
            </aside>

            <!-- MAIN CONTENT PANEL -->
            <section class="profile-content">
                <h2 class="profile-content-title">
                    <i class="fa-solid fa-ticket" style="color: var(--red);"></i> Upcoming & Active Passes
                </h2>

                <div class="table-responsive">
                    <table class="tickets-table">
                        <thead>
                            <tr>
                                <th>Event</th>
                                <th>Event Date</th>
                                <th>Booked On</th>
                                <th>Tier</th>
                                <th>Amount</th>
                                <th style="text-align: right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($tickets)): ?>
                                <?php foreach ($tickets as $t): ?>
                                    <tr>
                                        <td data-label="Event"><strong><?php echo e(!empty($t['artist']) ? $t['artist'] : $t['title']); ?></strong></td>
                                        <td data-label="Event Date"><?php echo short_date($t['event_date']); ?></td>
                                        <td data-label="Booked On"><?php echo short_date($t['created_at']); ?></td>
                                        <td data-label="Tier"><?php echo e(trim(explode(',', $t['ticket_type'] ?? '')[0])); ?></td>
                                        <td data-label="Amount" class="amount">₱<?php echo number_format($t['total_price']); ?></td>
                                        <td data-label="Action" style="text-align: right;">
                                            <?php if (!empty($t['ticket_no'])): ?>
                                                <button type="button" class="btn-qr" data-ticket="<?php echo e($t['ticket_no']); ?>">
                                                    <i class="fa-solid fa-qrcode"></i> QR Pass
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="6" class="empty-row">You currently have no active tickets.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        </div>
    </main>

    <script>
        document.querySelectorAll('.btn-qr').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var no = btn.getAttribute('data-ticket');
                var url = 'https://api.qrserver.com/v1/create-qr-code/?size=500x500&data=' + encodeURIComponent(no);
                fetch(url).then(function (r) { return r.blob(); }).then(function (blob) {
                    var a = document.createElement('a');
                    a.href = URL.createObjectURL(blob);
                    a.download = no + '-QR.png';
                    a.click();
                    URL.revokeObjectURL(a.href);
                }).catch(function () { window.open(url, '_blank'); });
            });
        });
    </script>
</body>
</html>
<?php ob_end_flush(); ?>