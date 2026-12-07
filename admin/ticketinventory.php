<?php
ob_start();
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();

/* =========================
   DATABASE CONNECTION
========================= */

require_once __DIR__ . '/../includes/config.php';
$conn = antickets_db_connect();

/* =========================
   HELPER FUNCTION
========================= */

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

/* =========================
   CSRF PROTECTION
========================= */

if (empty($_SESSION['ticket_csrf_token'])) {
    $_SESSION['ticket_csrf_token'] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION['ticket_csrf_token'];

/* =========================
   FETCH EVENTS
========================= */

$events = [];

$event_result = $conn->query("
    SELECT id, title
    FROM events
    ORDER BY title ASC
");

if ($event_result) {
    while ($row = $event_result->fetch_assoc()) {
        $events[] = $row;
    }
}

/* =========================
   SELECT EVENT
========================= */

$event_ids = array_map('intval', array_column($events, 'id'));

$requested_event_id = filter_var($_GET['event_id'] ?? null, FILTER_VALIDATE_INT);

if ($requested_event_id !== false && in_array($requested_event_id, $event_ids, true)) {
    $selected_event_id = $requested_event_id;
} else {
    $selected_event_id = (int)($events[0]['id'] ?? 0);
}

/* =========================
   STATUS TOGGLE
========================= */

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action          = $_POST['action'] ?? '';
    $category_id     = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
    $posted_event_id = filter_var($_POST['event_id'] ?? null, FILTER_VALIDATE_INT);
    $submitted_token = $_POST['csrf_token'] ?? '';

    if (!is_string($submitted_token) || !hash_equals($csrf_token, $submitted_token)) {
        http_response_code(403);
        $error_message = "Invalid request token.";

    } elseif (
        $action === 'toggle_ticket_status' &&
        $category_id &&
        $category_id > 0 &&
        $posted_event_id &&
        in_array($posted_event_id, $event_ids, true)
    ) {

        try {
            $stmt = $conn->prepare("
                UPDATE ticket_types
                SET status = CASE
                    WHEN UPPER(IFNULL(status, 'AVAILABLE')) = 'AVAILABLE'
                    THEN 'UNAVAILABLE'
                    ELSE 'AVAILABLE'
                END
                WHERE id = ? AND event_id = ?
            ");

            $stmt->bind_param("ii", $category_id, $posted_event_id);

            if ($stmt->execute()) {
                $stmt->close();
                header("Location: ticketinventory.php?event_id=" . $posted_event_id . "&message=updated");
                exit;
            }

            $error_message = "Unable to update ticket status.";
            $stmt->close();

        } catch (Throwable $exception) {
            $error_message = "Unable to update ticket status: " . $exception->getMessage();
        }

    } else {
        $error_message = "Invalid ticket request.";
    }
}

/* =========================
   FETCH TICKET INVENTORY
========================= */

$tickets = [];

$total_tickets   = 0;
$total_available = 0;
$total_sold      = 0;

if ($selected_event_id > 0) {

    try {
        $stmt = $conn->prepare("SELECT * FROM ticket_types WHERE event_id = ? ORDER BY id ASC");
        $stmt->bind_param("i", $selected_event_id);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $category_name = $row['ticket_name'] 
                ?? $row['type'] 
                ?? $row['ticket_type'] 
                ?? $row['category_name'] 
                ?? $row['title'] 
                ?? 'General Admission';

            $total_qty = (int)($row['total_quantity'] ?? $row['quantity'] ?? 0);
            $avail_qty = (int)($row['available_quantity'] ?? $row['quantity'] ?? 0);
            $sold_qty  = (int)($row['sold_quantity'] ?? 0);
            $status    = $row['status'] ?? 'AVAILABLE';

            $tickets[] = [
                'id'                 => $row['id'],
                'category_name'      => $category_name,
                'total_quantity'     => $total_qty,
                'available_quantity' => $avail_qty,
                'sold_quantity'      => $sold_qty,
                'status'             => $status
            ];

            $total_tickets   += $total_qty;
            $total_available += $avail_qty;
            $total_sold      += $sold_qty;
        }

        $stmt->close();

    } catch (Throwable $exception) {
        $error_message = "Unable to load ticket inventory: " . $exception->getMessage();
    }
}

$message = $_GET['message'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ticket Inventory | ANTICKETS</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Lora:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        :root {
            --red: #FF8A00;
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
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--background);
            color: var(--navy);
            min-height: 100vh;
        }

        a { text-decoration: none; color: inherit; }
        button, select { font-family: inherit; }
        button { cursor: pointer; }

        /* SIDEBAR */
        .sidebar {
            width: 250px;
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            background: var(--brown);
            color: white;
            display: flex;
            flex-direction: column;
            z-index: 100;
        }

        .sidebar-logo {
            height: 90px;
            display: flex;
            align-items: center;
            padding: 15px 25px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
        }

        .sidebar-logo img {
            width: 150px;
            max-height: 65px;
            object-fit: contain;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 25px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
        }

        .profile-icon {
            width: 43px;
            height: 43px;
            border: 1px solid rgba(255, 255, 255, 0.6);
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 21px;
        }

        .profile-name { font-weight: 700; font-size: 16px; }
        .profile-role { font-size: 12px; color: var(--tan); margin-top: 4px; }

        .sidebar-menu { padding: 20px 12px; }
        .sidebar-menu a {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 15px 17px;
            color: #E8EFF6;
            font-size: 14px;
            border-radius: 9px;
            margin-bottom: 7px;
            transition: background-color 150ms ease, color 150ms ease;
        }

        .sidebar-menu a i { width: 20px; font-size: 18px; text-align: center; }
        .sidebar-menu a:hover { background: rgba(255, 255, 255, 0.12); }
        .sidebar-menu a.active {
            background: var(--cream);
            color: var(--brown);
            font-weight: 700;
            border-left: 4px solid var(--yellow);
        }

        /* MAIN LAYOUT */
        .main {
            margin-left: 250px;
            min-height: 100vh;
        }

        .topbar {
            height: 75px;
            background: #F4F7FA;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 35px;
        }

        .topbar-title { font-size: 15px; font-weight: 700; color: var(--brown); }
        .topbar-right { display: flex; align-items: center; gap: 24px; }

        .notification {
            background: none;
            border: none;
            color: var(--brown);
            font-size: 18px;
            position: relative;
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }

        .menu-toggle {
            display: none;
            width: 44px;
            height: 44px;
            border: none;
            border-radius: 9px;
            background: var(--navy);
            color: #fff;
            font-size: 18px;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(16, 42, 67, 0.45);
            z-index: 200;
        }
        .sidebar-overlay.show { display: block; }

        .topbar-admin {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            font-weight: 700;
            color: var(--navy);
        }

        .topbar-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: var(--brown);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
        }

        .content {
            padding: 35px;
            max-width: 1600px;
            margin: auto;
        }

        .page-heading {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 30px;
        }

        .page-label {
            color: #627D98;
            font-size: 11px;
            letter-spacing: 3px;
            font-weight: 800;
            margin-bottom: 8px;
            text-transform: uppercase;
        }

        .page-heading h1 {
            font-family: 'Lora', serif;
            font-size: 34px;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 6px;
        }

        .page-heading p { font-size: 14px; color: var(--muted); }

        .event-filter { display: flex; align-items: center; gap: 12px; }
        .event-filter label { font-size: 13px; font-weight: 700; color: var(--brown); white-space: nowrap; }

        .event-select {
            min-width: 220px;
            height: 42px;
            padding: 0 16px;
            background: white;
            border: 1px solid var(--border);
            border-radius: 12px;
            font-size: 13px;
            font-weight: 700;
            color: var(--navy);
            outline: none;
            cursor: pointer;
        }

        .event-select:focus { border-color: var(--red); }

        /* STATISTICS */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 24px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 24px 28px;
            display: flex;
            align-items: center;
            gap: 20px;
            box-shadow: 0 4px 14px rgba(58, 31, 22, 0.03);
        }

        .stat-icon {
            width: 44px;
            height: 44px;
            min-width: 44px;
            border-radius: 10px;
            border: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .stat-icon.yellow { background: #FFF4E5; color: #B45309; border-color: #FFD9B3; }
        .stat-icon.navy { background: #E8EFF6; color: var(--navy); }
        .stat-icon.red { background: #FFF4E5; color: var(--red); border-color: #FFD9B3; }

        .stat-info h3 { font-size: 13px; font-weight: 600; color: var(--muted); margin-bottom: 6px; }
        .stat-info h2 { font-family: 'DM Sans', sans-serif; font-size: 26px; font-weight: 800; font-variant-numeric: tabular-nums; color: var(--navy); }

        /* INVENTORY SECTION */
        .inventory-section {
            background: white;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 28px;
            box-shadow: 0 4px 14px rgba(58, 31, 22, 0.03);
        }

        .inventory-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 24px;
        }

        .inventory-title { display: flex; align-items: center; gap: 12px; }
        .inventory-title-icon {
            width: 36px;
            height: 36px;
            background: var(--red);
            color: white;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
        }

        .inventory-title h2 { font-family: 'Lora', serif; font-size: 20px; font-weight: 700; color: var(--navy); }
        .inventory-count { font-size: 12px; font-weight: 600; color: var(--muted); }

        .table-wrapper { width: 100%; overflow-x: auto; }
        .inventory-table { width: 100%; min-width: 680px; border-collapse: collapse; }
        .inventory-table thead { background: #E8EFF6; }
        .inventory-table th { padding: 16px 20px; text-align: left; font-size: 12px; font-weight: 700; color: var(--brown); white-space: nowrap; }
        .inventory-table td { padding: 18px 20px; font-size: 13px; font-variant-numeric: tabular-nums; color: var(--navy); border-bottom: 1px solid #E8EFF6; }
        .inventory-table tbody tr:hover { background: #FFFAF2; }

        .ticket-type { font-weight: 700; color: var(--navy); }
        .quantity { font-weight: 700; }

        .status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            border: none;
            cursor: pointer;
            transition: opacity 150ms ease, transform 150ms cubic-bezier(0.23, 1, 0.32, 1);
        }
        .status-badge:active { transform: scale(0.97); }

        .status-badge.available { background: #DCEEDB; color: #276331; }
        .status-badge.unavailable { background: #FFE9D6; color: #E67400; }
        .status-badge:hover { filter: brightness(0.95); }

        .empty-state { text-align: center; padding: 45px 20px !important; color: var(--muted) !important; }
        .empty-state i { display: block; font-size: 30px; margin-bottom: 12px; }

        .alert {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 13px;
            font-weight: 600;
        }

        .alert.success { background: #DCEEDB; color: #276331; border: 1px solid #CEEAD6; }
        .alert.error { background: #FFE9D6; color: #E67400; border: 1px solid #FFE9D6; }

        @media (max-width: 850px) {
            .sidebar { z-index: 300; transform: translateX(-100%); transition: transform 240ms cubic-bezier(0.32, 0.72, 0, 1); }
            .sidebar.open { transform: translateX(0); }
            .menu-toggle { display: inline-flex; }
            .main { margin-left: 0; }
            .topbar { padding: 0 16px; }
            .content { padding: 24px 16px; }
            .page-heading { flex-direction: column; align-items: stretch; }
            .event-select { width: 100%; font-size: 16px; min-height: 44px; }
            .stats-grid { grid-template-columns: 1fr; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                scroll-behavior: auto !important;
                transition-duration: 0.01ms !important;
                animation-duration: 0.01ms !important;
            }
        }
    </style>
</head>

<body>

<aside class="sidebar">
    <div class="sidebar-logo">
        <img src="../assets/images/antickets_logo.png" alt="ANTICKETS Logo">
    </div>

    <a href="adminaccount.php" class="admin-profile" title="Admin Profile">
        <div class="profile-icon"><i class="fa-solid fa-user"></i></div>
        <div>
            <div class="profile-name">Admin</div>
            <div class="profile-role">Administrator</div>
        </div>
    </a>

    <nav class="sidebar-menu">
        <a href="admindashboard.php"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
        <a href="eventmanagement.php"><i class="fa-regular fa-calendar-days"></i><span>Event Management</span></a>
        <a href="ticketinventory.php" class="active"><i class="fa-solid fa-ticket"></i><span>Ticket Inventory</span></a>
        <a href="usermanagement.php"><i class="fa-solid fa-users"></i><span>User Management</span></a>
        <a href="sales.php"><i class="fa-solid fa-chart-column"></i><span>Sales</span></a>
                <a href="supportmessages.php"><i class="fa-solid fa-envelope-open-text"></i><span>Support Messages</span></a>
<a href="adminaccount.php"><i class="fa-solid fa-gear"></i><span>Account</span></a>
    </nav>
</aside>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="document.querySelector('.sidebar').classList.remove('open');this.classList.remove('show');"></div>
<div class="main">

    <header class="topbar">
        <div style="display:flex;align-items:center;gap:12px;min-width:0;">
            <button type="button" class="menu-toggle" aria-label="Toggle navigation menu" onclick="document.querySelector('.sidebar').classList.toggle('open');document.getElementById('sidebarOverlay').classList.toggle('show');">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="topbar-title">Ticket Inventory</div>
        </div>
        <div class="topbar-right">
            <button type="button" class="notification" title="Notifications" aria-label="Notifications">
                <i class="fa-solid fa-bell"></i>
            </button>
            <div class="topbar-admin">
                <div class="topbar-avatar"><i class="fa-solid fa-user"></i></div>
                <span>Admin</span>
                <i class="fa-solid fa-chevron-down" style="font-size: 11px;"></i>
            </div>
        </div>
    </header>

    <main class="content">

        <section class="page-heading">
            <div>
                <div class="page-label">TICKET INVENTORY</div>
                <h1>Ticket Inventory</h1>
                <p>Monitor ticket availability and sales for your events.</p>
            </div>

            <form method="GET" class="event-filter">
                <label for="event_id">Select Event</label>
                <select name="event_id" id="event_id" class="event-select" onchange="this.form.submit()">
                    <?php foreach ($events as $event): ?>
                        <option value="<?php echo (int)$event['id']; ?>" <?php echo $selected_event_id === (int)$event['id'] ? 'selected' : ''; ?>>
                            <?php echo e($event['title']); ?>
                        </option>
                    <?php endforeach; ?>

                    <?php if (empty($events)): ?>
                        <option value="0">No Events Found</option>
                    <?php endif; ?>
                </select>
            </form>
        </section>

        <?php if ($message === 'updated'): ?>
            <div class="alert success">Ticket status updated successfully.</div>
        <?php endif; ?>

        <?php if (!empty($error_message)): ?>
            <div class="alert error"><?php echo e($error_message); ?></div>
        <?php endif; ?>

        <section class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon yellow"><i class="fa-solid fa-ticket"></i></div>
                <div class="stat-info">
                    <h3>Total Tickets</h3>
                    <h2><?php echo number_format($total_tickets); ?></h2>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon navy"><i class="fa-solid fa-circle-check"></i></div>
                <div class="stat-info">
                    <h3>Available Tickets</h3>
                    <h2><?php echo number_format($total_available); ?></h2>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon red"><i class="fa-solid fa-ticket-simple"></i></div>
                <div class="stat-info">
                    <h3>Sold Tickets</h3>
                    <h2><?php echo number_format($total_sold); ?></h2>
                </div>
            </div>
        </section>

        <section class="inventory-section">
            <div class="inventory-header">
                <div class="inventory-title">
                    <div class="inventory-title-icon"><i class="fa-solid fa-list"></i></div>
                    <h2>Ticket List</h2>
                </div>
                <div class="inventory-count">
                    <?php echo count($tickets); ?> Ticket Type(s)
                </div>
            </div>

            <div class="table-wrapper">
                <table class="inventory-table">
                    <thead>
                        <tr>
                            <th>Ticket Type</th>
                            <th>Total Quantity</th>
                            <th>Available</th>
                            <th>Sold</th>
                            <th>Set Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!empty($tickets)): ?>
                        <?php foreach ($tickets as $ticket): ?>
                        <?php
                            $ticket_id = (int)$ticket['id'];
                            $status = strtoupper($ticket['status'] ?? 'AVAILABLE');
                            $status_class = ($status === 'AVAILABLE') ? 'available' : 'unavailable';
                        ?>
                        <tr>
                            <td class="ticket-type"><?php echo e($ticket['category_name']); ?></td>
                            <td class="quantity"><?php echo number_format((int)$ticket['total_quantity']); ?></td>
                            <td><?php echo number_format((int)$ticket['available_quantity']); ?></td>
                            <td><?php echo number_format((int)$ticket['sold_quantity']); ?></td>
                            <td>
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                                    <input type="hidden" name="action" value="toggle_ticket_status">
                                    <input type="hidden" name="event_id" value="<?php echo $selected_event_id; ?>">
                                    <input type="hidden" name="category_id" value="<?php echo $ticket_id; ?>">
                                    <button type="submit" class="status-badge <?php echo $status_class; ?>" title="Click to change ticket availability">
                                        <?php echo e($status); ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="empty-state">
                                <i class="fa-solid fa-ticket"></i>
                                No ticket types configured for this event.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

    </main>

</div>

</body>
</html>
<?php
$conn->close();
ob_end_flush();
?>