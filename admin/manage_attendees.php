<?php
ob_start();
require_once __DIR__ . '/../includes/admin_guard.php';
require_admin();

require_once __DIR__ . '/../includes/config.php';
$conn = antickets_db_connect();

$event_id = isset($_GET['id']) ? intval($_GET['id']) : (isset($_POST['event_id']) ? intval($_POST['event_id']) : 0);

// Create Attendees table if missing
$conn->query("CREATE TABLE IF NOT EXISTS attendees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    ticket_type VARCHAR(100) NOT NULL,
    ticket_no VARCHAR(100) NOT NULL,
    status VARCHAR(50) DEFAULT 'UNUSED'
)");

// Check a ticket in / out: flip USED <-> UNUSED
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['attendee_id'])) {
    if (!antickets_verify_csrf()) {
        http_response_code(403);
        die('Invalid security token.');
    }
    $aid = intval($_POST['attendee_id']);
    if ($event_id > 0 && $aid > 0) {
        $up = $conn->prepare("UPDATE attendees SET status = IF(UPPER(status) = 'USED', 'UNUSED', 'USED') WHERE id = ? AND event_id = ?");
        if ($up) {
            $up->bind_param("ii", $aid, $event_id);
            $up->execute();
            $up->close();
        }
    }
    header("Location: manage_attendees.php?id=" . $event_id);
    exit();
}

// Event name for the page
$event_title = '';
if ($event_id > 0) {
    $es = $conn->prepare("SELECT title FROM events WHERE id = ?");
    $es->bind_param("i", $event_id);
    $es->execute();
    $event_title = $es->get_result()->fetch_assoc()['title'] ?? '';
}

// Fetch attendees for this event
$attendees = [];
if ($event_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM attendees WHERE event_id = ? ORDER BY id DESC");
    $stmt->bind_param("i", $event_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $attendees[] = $row;
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Attendees - ANTICKETS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'DM Sans', sans-serif; }
        :root {
            --blue: #2c5a73;
            --cream: #fff3dc;
            --sand: #F4F7FA;
            --sand-border: #D9E2EC;
            --red: #E67400;
            --yellow: #FF8A00;
            --ink: #102A43;
        }

        body { background-color: #fff; color: var(--ink); min-height: 100vh; display: flex; flex-direction: column; }

        /* Top bar */
        .top-navbar {
            height: 58px; background-color: var(--sand); border: 3px solid var(--sand-border); display: flex; align-items: center; justify-content: space-between;
            padding: 0 14px; width: 100%; position: sticky; top: 0; z-index: 100;
        }
        .nav-left { display: flex; align-items: center; gap: 10px; }
        .menu-toggle {
            display: none; width: 44px; height: 44px; align-items: center; justify-content: center;
            background: transparent; border: 1.5px solid var(--sand-border); border-radius: 8px;
            color: var(--ink); font-size: 20px; cursor: pointer; flex-shrink: 0;
            transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1);
        }
        .menu-toggle:hover { background: #e8eef5; }
        .menu-toggle:active { transform: scale(0.97); }
        .sidebar-overlay {
            display: none; position: fixed; inset: 0; background: rgba(16, 42, 67, 0.45); z-index: 200;
        }
        .sidebar-overlay.active { display: block; }
        .nav-logo { display: inline-block; line-height: 0; }
        .nav-logo img { height: 42px; width: auto; display: block; }
        .nav-bell { background: none; border: none; cursor: pointer; color: #102A43; display: flex; align-items: center; justify-content: center; min-width: 44px; min-height: 44px; padding: 6px; border-radius: 8px; transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1); }
        .nav-bell:hover { background: #e8eef5; }
        .nav-bell:active { transform: scale(0.97); }
        .nav-bell svg { width: 28px; height: 28px; stroke-width: 1.5; }

        /* Sidebar */
        .app-body { display: flex; flex: 1; min-height: calc(100vh - 58px); }
        .sidebar { width: 262px; background-color: var(--blue); padding: 0 0 20px; display: flex; flex-direction: column; flex-shrink: 0; }
        .admin-profile-block { display: flex; align-items: center; gap: 18px; padding: 10px 24px; margin: 0 0 22px 0; border-bottom: 1.5px solid #12303f; }
        .admin-avatar { width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; }
        .admin-avatar svg { width: 40px; height: 40px; }
        .admin-name { font-size: 18px; color: #fff; }
        .sidebar-menu { display: flex; flex-direction: column; gap: 8px; list-style: none; }
        .menu-item a { display: flex; align-items: center; gap: 16px; min-height: 44px; padding: 8px 14px; color: var(--cream); text-decoration: none; font-family: 'DM Sans', sans-serif; font-weight: 600; font-size: 16px; transition: color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1); }
        .menu-item a:hover { color: #f7b21c; background: rgba(255, 255, 255, 0.08); }
        .menu-item svg { width: 28px; height: 28px; flex-shrink: 0; stroke-width: 1.5; stroke-linecap: round; stroke-linejoin: round; }

        /* Main */
        .main-workspace { flex: 1; padding: 12px 40px 40px 22px; min-width: 0; }
        .centered-container { width: 100%; max-width: 1060px; margin: 0 auto; }

        .header-bar { display: flex; justify-content: space-between; align-items: center; margin: 0 0 16px 0; gap: 12px; }
        .title-group { display: flex; align-items: center; gap: 12px; }
        .back-btn { min-width: 44px; min-height: 44px; width: 44px; height: 44px; border: 2px solid var(--ink); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: var(--ink); flex-shrink: 0; margin-right: 4px; transition: background-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), color 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1); }
        .back-btn:hover { background: var(--ink); color: var(--cream); }
        .back-btn:active { transform: scale(0.97); }
        .back-btn svg { width: 22px; height: 22px; }
        .page-title { display: flex; align-items: center; gap: 6px; font-size: 24px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.2px; }
        .page-title svg { width: 30px; height: 30px; stroke-width: 1.5; flex-shrink: 0; }
        .event-name { font-size: 15px; color: #627D98; margin: -10px 0 12px 60px; }

        .search-input { width: 340px; min-height: 44px; border: 2px solid #0b0b3a; border-radius: 10px; padding: 8px 14px; font-size: 16px; outline: none; background: #fff; transition: border-color 180ms cubic-bezier(0.25, 0.1, 0.25, 1); }
        .search-input:focus { border-color: var(--blue); }
        .search-input::placeholder { color: #627D98; }

        /* Attendee rows */
        .table-wrapper { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .attendees-table { width: 100%; border-collapse: separate; border-spacing: 0 8px; text-align: left; table-layout: fixed; }
        .attendees-table th { font-family: 'DM Sans', sans-serif; font-size: 14px; font-weight: 700; padding: 6px 12px; text-align: center; color: #486581; text-transform: uppercase; letter-spacing: 0.4px; }
        .attendees-table td { padding: 12px; font-size: 16px; border-top: 2px solid; border-bottom: 2px solid; vertical-align: middle; word-break: break-word; font-variant-numeric: tabular-nums; }
        .attendees-table td:first-child { border-left: 2px solid; border-radius: 12px 0 0 12px; padding-left: 16px; }
        .attendees-table td:last-child { border-right: 2px solid; border-radius: 0 12px 12px 0; text-align: center; }
        .attendees-table td:nth-child(3), .attendees-table td:nth-child(4) { text-align: center; }
        .attendees-table tr.att-row:nth-child(odd) td { background: var(--sand); border-color: var(--sand-border); }
        .attendees-table tr.att-row:nth-child(even) td { background: #fff; border-color: var(--ink); }
        .attendees-table col.c-name { width: 24%; } .attendees-table col.c-email { width: 29%; } .attendees-table col.c-type { width: 17%; }
        .attendees-table col.c-no { width: 18%; } .attendees-table col.c-st { width: 12%; }

        .status-form { margin: 0; }
        .status-pill { display: inline-flex; align-items: center; justify-content: center; min-width: 84px; min-height: 44px; padding: 6px 14px; border-radius: 8px; font-family: 'DM Sans', sans-serif; font-size: 14px; font-weight: 700; text-transform: uppercase; cursor: pointer; border: 2px solid transparent; transition: opacity 180ms cubic-bezier(0.25, 0.1, 0.25, 1), transform 150ms cubic-bezier(0.25, 0.1, 0.25, 1); }
        .status-pill.used { background: var(--red); color: #fff; }
        .status-pill.unused { background: var(--yellow); color: var(--ink); border-color: var(--ink); }
        .status-pill:hover { opacity: 0.88; }
        .status-pill:active { transform: scale(0.97); }

        .empty-note { text-align: center; color: #6b7280; padding: 36px 0; font-size: 16px; }

        @media (max-width: 992px) {
            .menu-toggle { display: inline-flex; }
            .sidebar {
                position: fixed; top: 58px; left: 0; bottom: 0; width: 262px; z-index: 300;
                transform: translateX(-100%);
                transition: transform 240ms cubic-bezier(0.32, 0.72, 0, 1);
                overflow-y: auto;
            }
            .sidebar.open { transform: translateX(0); }
            .main-workspace { padding: 14px 16px 32px; }
            .header-bar { flex-direction: column; align-items: stretch; gap: 14px; }
            .event-name { margin: 0 0 12px 0; }
            .search-input { width: 100%; font-size: 16px; }
            .attendees-table { min-width: 760px; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
                scroll-behavior: auto !important;
            }
        }
    </style>
</head>

<body>

    <header class="top-navbar">
        <div class="nav-left">
            <button type="button" class="menu-toggle" id="sidebarToggle" aria-label="Toggle navigation" aria-expanded="false" onclick="toggleSidebar()">&#9776;</button>
            <a href="admindashboard.php" class="nav-logo"><img src="../assets/images/antickets_logo.png" alt="Antickets" width="135" height="42"></a>
        </div>
        <button type="button" class="nav-bell" title="Notifications" aria-label="Notifications">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
        </button>
    </header>

    <div class="app-body">
        <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
        <aside class="sidebar" id="sidebar">
            <div class="admin-profile-block">
                <div class="admin-avatar">
                    <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.6">
                        <circle cx="12" cy="12" r="10.5"></circle>
                        <circle cx="12" cy="9.5" r="3.6"></circle>
                        <path d="M5.5 19.5c1.5-3.4 4-4.8 6.5-4.8s5 1.4 6.5 4.8"></path>
                    </svg>
                </div>
                <span class="admin-name">Admin</span>
            </div>

            <ul class="sidebar-menu">
                <li class="menu-item">
                    <a href="admindashboard.php">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                        Dashboard
                    </a>
                </li>
                <li class="menu-item active">
                    <a href="eventmanagement.php">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                        Event Management
                    </a>
                </li>
                <li class="menu-item">
                    <a href="ticketinventory.php">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v2z"></path></svg>
                        Ticket inventory
                    </a>
                </li>
                <li class="menu-item">
                    <a href="usermanagement.php">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle></svg>
                        User Management
                    </a>
                </li>
                <li class="menu-item">
                    <a href="sales.php">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><line x1="12" y1="20" x2="12" y2="10"></line><line x1="18" y1="20" x2="18" y2="4"></line><line x1="6" y1="20" x2="6" y2="16"></line></svg>
                        Sales
                    </a>
                </li>
                                <li class="menu-item">
                    <a href="supportmessages.php">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><rect x="2" y="4" width="20" height="16" rx="2"></rect><path d="M2 7l10 6 10-6"></path></svg>
                        Support Messages
                    </a>
                </li>
<li class="menu-item">
                    <a href="adminaccount.php">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                        Account
                    </a>
                </li>
            </ul>
        </aside>

        <main class="main-workspace">
            <div class="centered-container">
                <div class="header-bar">
                    <div class="title-group">
                        <a href="eventmanagement.php" class="back-btn" title="Back to Event Management" aria-label="Back to Event Management">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M11 5l-7 7 7 7"></path></svg>
                        </a>
                        <h1 class="page-title">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"></circle><path d="M4 21c0-4 3.5-7 8-7s8 3 8 7z"></path></svg>Manage Attendees
                        </h1>
                    </div>
                    <input type="text" id="searchInput" class="search-input" placeholder="Search" aria-label="Search attendees" onkeyup="filterAttendees()">
                </div>

                <?php if ($event_title !== ''): ?>
                    <div class="event-name"><?php echo htmlspecialchars($event_title); ?></div>
                <?php endif; ?>

                <div class="table-wrapper">
                <table class="attendees-table" id="attendeesTable">
                    <colgroup>
                        <col class="c-name"><col class="c-email"><col class="c-type"><col class="c-no"><col class="c-st">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Ticket type</th>
                            <th>Ticket NO.</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attendees as $att): ?>
                            <?php $is_used = strtoupper($att['status'] ?? '') === 'USED'; ?>
                            <tr class="att-row">
                                <td><?php echo htmlspecialchars($att['name']); ?></td>
                                <td><?php echo htmlspecialchars($att['email']); ?></td>
                                <td><?php echo htmlspecialchars(trim(explode(',', $att['ticket_type'])[0])); ?></td>
                                <td><?php echo htmlspecialchars($att['ticket_no']); ?></td>
                                <td>
                                    <form method="POST" class="status-form">
                                        <?php echo antickets_csrf_field(); ?>
                                        <input type="hidden" name="event_id" value="<?php echo (int)$event_id; ?>">
                                        <input type="hidden" name="attendee_id" value="<?php echo (int)$att['id']; ?>">
                                        <button type="submit" class="status-pill <?php echo $is_used ? 'used' : 'unused'; ?>" title="Click to mark as <?php echo $is_used ? 'unused' : 'used'; ?>">
                                            <?php echo $is_used ? 'Used' : 'Unused'; ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>

                <?php if (empty($attendees)): ?>
                    <p class="empty-note">No attendees yet for this event.</p>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script>
        function toggleSidebar() {
            var sidebar = document.getElementById('sidebar');
            var overlay = document.getElementById('sidebarOverlay');
            var toggle = document.getElementById('sidebarToggle');
            if (!sidebar || !overlay) return;
            var isOpen = sidebar.classList.toggle('open');
            overlay.classList.toggle('active', isOpen);
            if (toggle) toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                var sidebar = document.getElementById('sidebar');
                if (sidebar && sidebar.classList.contains('open')) toggleSidebar();
            }
        });
        function filterAttendees() {
            var input = document.getElementById('searchInput').value.toLowerCase();
            document.querySelectorAll('#attendeesTable tbody tr').forEach(function (row) {
                row.style.display = row.textContent.toLowerCase().indexOf(input) !== -1 ? '' : 'none';
            });
        }
    </script>
</body>
</html>
<?php ob_end_flush(); ?>