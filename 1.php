<?php 
ob_start(); 
session_start();

// Database Connection
$host = "localhost";
$user = "root";
$pass = "";
$db   = "user";

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Get selected category filter if passed in URL
$selected_category = $_GET['category'] ?? 'ALL';

if ($selected_category !== 'ALL' && !empty($selected_category)) {
    $stmt = $conn->prepare("SELECT * FROM events WHERE category = ? ORDER BY id DESC");
    $stmt->bind_param("s", $selected_category);
    $stmt->execute();
    $events_result = $stmt->get_result();
} else {
    $events_result = $conn->query("SELECT * FROM events ORDER BY id DESC");
}

$is_logged_in = isset($_SESSION['username']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Events - ANTICKETS</title>
    <!-- Google Fonts: Fredoka & DM Sans -->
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
            background-color: #ffffff;
            color: #243B53;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Top Navigation Bar */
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

        /* Notification Icon */
        .nav-notification {
            display: flex;
            align-items: center;
            justify-content: center;
            background: none;
            border: none;
            cursor: pointer;
            color: #243B53;
            text-decoration: none;
            padding: 4px;
        }

        .nav-notification svg {
            width: 24px;
            height: 24px;
        }

        /* Nav Account Button */
        .nav-user-btn {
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

        .nav-user-btn:hover {
            opacity: 0.75;
        }

        .nav-user-btn span {
            font-size: 18px;
        }

        /* Main Content Container */
        .main-container {
            flex: 1;
            max-width: 1350px;
            width: 95%;
            margin: 0 auto;
            padding: 40px 20px 80px;
        }

        .page-title {
            font-family: 'Fredoka', sans-serif;
            text-align: center;
            font-size: 32px;
            font-weight: 600;
            letter-spacing: 1px;
            margin-bottom: 25px;
            color: #102A43;
            text-transform: uppercase;
        }

        /* Search and Calendar Controls */
        .search-filter-row {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 12px;
            margin-bottom: 25px;
        }

        .event-search-input {
            padding: 10px 22px;
            border-radius: 25px;
            border: 2px solid #627D98;
            outline: none;
            font-size: 15px;
            width: 260px;
            text-align: center;
            background-color: #fff;
        }

        .date-picker-btn {
            padding: 9px 16px;
            border-radius: 14px;
            border: 2px solid #627D98;
            background-color: #fff;
            cursor: pointer;
            font-size: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.2s;
        }

        .date-picker-btn:hover {
            background-color: #e5e7eb;
        }

        /* Category Filters */
        .category-filters {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 14px;
            margin-bottom: 45px;
            flex-wrap: wrap;
        }

        .filter-btn {
            background-color: #6b7280;
            color: #fff;
            border: none;
            padding: 10px 22px;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            transition: background-color 0.2s, transform 0.1s;
            text-decoration: none;
        }

        .filter-btn:hover,
        .filter-btn.active {
            background-color: #374151;
        }

        /* Events Grid */
        .events-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 30px;
        }

        .event-card {
            border: 3px solid #243B53;
            border-radius: 24px;
            padding: 20px;
            background-color: #fff;
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
            transition: transform 0.2s;
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.04);
            position: relative;
            cursor: pointer;
        }

        .event-card:hover {
            transform: translateY(-4px);
        }

        .event-image {
            width: 100%;
            height: 180px;
            background: linear-gradient(to bottom, #bae6fd 0%, #bae6fd 60%, #86efac 60%, #4ade80 100%);
            border-radius: 18px;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .event-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .landscape-icon {
            width: 75px;
            height: 75px;
            opacity: 0.8;
        }

        .event-card h3 {
            font-family: 'Fredoka', sans-serif;
            font-size: 18px;
            font-weight: 600;
            color: #102A43;
            margin-bottom: 6px;
            text-transform: uppercase;
        }

        .event-card p {
            font-size: 13px;
            color: #627D98;
            margin-bottom: 18px;
            text-transform: uppercase;
        }

        .btn-event-details {
            border: 2px solid #243B53;
            border-radius: 12px;
            padding: 8px 26px;
            font-size: 13px;
            font-weight: 700;
            color: #102A43;
            text-decoration: none;
            background-color: transparent;
            transition: all 0.2s;
        }
        .btn-event-details::before { content:""; position:absolute; inset:0; }

        .btn-event-details:hover {
            background-color: #243B53;
            color: #fff;
        }

        /* Footer */
        .footer {
            background-color: #d1d5db;
            padding: 22px 60px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            border-top: 2px solid #c4c8cf;
        }

        .footer .logo {
            font-size: 26px;
        }

        .footer-links {
            display: flex;
            gap: 24px;
            flex-wrap: wrap;
        }

        .footer-link {
            text-decoration: none;
            color: #243B53;
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .footer-link:hover {
            text-decoration: underline;
        }

        @media (max-width: 1200px) {
            .events-grid { grid-template-columns: repeat(3, 1fr); }
        }

        @media (max-width: 900px) {
            .events-grid { grid-template-columns: repeat(2, 1fr); }
        }

        @media (max-width: 768px) {
            .navbar { flex-direction: column; gap: 14px; padding: 16px 20px; }
            .nav-right { flex-wrap: wrap; justify-content: center; gap: 16px; }
            .events-grid { grid-template-columns: 1fr; }
            .footer { flex-direction: column; text-align: center; }
            .footer-links { justify-content: center; gap: 14px; }
        }
    </style>
</head>

<body>

    <!-- Top Navigation Bar -->
    <div class="navbar">
        <a href="<?php echo $is_logged_in ? 'homelogin.php' : 'homenotloggedin.php'; ?>" class="logo">LOGO</a>
        <div class="nav-right">
            <a href="<?php echo $is_logged_in ? 'homelogin.php' : 'homenotloggedin.php'; ?>" class="nav-link">HOME</a>
            <a href="1.php" class="nav-link">EVENTS</a>
            <input type="text" class="search-box" id="topNavSearch" placeholder="Search" onkeyup="applyAllFilters()">

            <?php if ($is_logged_in): ?>
                <a href="#" class="nav-notification" title="Notifications">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                    </svg>
                </a>
            <?php endif; ?>

            <a href="<?php echo $is_logged_in ? 'account.php' : 'login.php'; ?>" class="nav-user-btn">
                <span>&#128100;</span> ACCOUNT
            </a>
        </div>
    </div>

    <!-- Main Content Container -->
    <div class="main-container">

        <h1 class="page-title">Upcoming Events</h1>

        <!-- Search and Calendar Controls -->
        <div class="search-filter-row">
            <input type="text" class="event-search-input" id="eventSearchInput" placeholder="Search" onkeyup="applyAllFilters()">
            
            <div class="date-picker-wrapper" style="position: relative; display: inline-block;">
                <button type="button" class="date-picker-btn" id="calendarTriggerBtn" title="Filter by date" onclick="document.getElementById('eventDatePicker').showPicker()">
                    &#128197;
                </button>
                <input type="date" id="eventDatePicker" style="position: absolute; opacity: 0; pointer-events: none; width: 0; height: 0;" onchange="applyAllFilters()">
            </div>
            <button type="button" id="clearDateBtn" class="filter-btn" style="display: none; padding: 6px 14px; font-size: 11px;" onclick="clearDateFilter()">Clear Date</button>
        </div>

        <!-- Category Filter Buttons -->
        <div class="category-filters">
            <button class="filter-btn <?php echo ($selected_category === 'ALL') ? 'active' : ''; ?>" data-cat="ALL" onclick="selectCategory('ALL', this)">ALL</button>
            <button class="filter-btn <?php echo ($selected_category === 'MUSICAL') ? 'active' : ''; ?>" data-cat="MUSICAL" onclick="selectCategory('MUSICAL', this)">MUSICAL EVENTS</button>
            <button class="filter-btn <?php echo ($selected_category === 'SPORTS') ? 'active' : ''; ?>" data-cat="SPORTS" onclick="selectCategory('SPORTS', this)">SPORTS EVENTS</button>
        </div>

        <!-- Dynamic Events Grid -->
        <div class="events-grid" id="eventsGrid">
            <?php if ($events_result && $events_result->num_rows > 0): ?>
                <?php while ($event = $events_result->fetch_assoc()): 
                    $cat = strtoupper($event['category'] ?? 'ALL');
                    $evt_date = $event['event_date'] ?? $event['date'] ?? '';
                ?>
                    <div class="event-card" data-category="<?php echo htmlspecialchars($cat); ?>" data-date="<?php echo htmlspecialchars($evt_date); ?>">
                        <div class="event-image">
                            <?php if (!empty($event['image']) && file_exists("uploads/" . $event['image'])): ?>
                                <img src="uploads/<?php echo htmlspecialchars($event['image']); ?>" alt="Event Cover">
                            <?php else: ?>
                                <svg class="landscape-icon" viewBox="0 0 24 24" fill="none" stroke="#38bdf8" stroke-width="1.5">
                                    <path d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            <?php endif; ?>
                        </div>
                        <h3><?php echo htmlspecialchars($event['event_name'] ?? $event['title'] ?? 'EVENT NAME'); ?></h3>
                        <p><?php echo htmlspecialchars($event['description'] ?? $event['event_details'] ?? 'EVENT DETAILS'); ?></p>
                        <a href="eventdetails.php?id=<?php echo $event['id']; ?>" class="btn-event-details">View Details</a>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p id="noEventsMsg" style="grid-column: span 4; text-align: center; font-weight: bold; color: #627D98; padding: 40px 0;">No upcoming events found.</p>
            <?php endif; ?>
        </div>

    </div>

    <!-- Footer -->
    <div class="footer">
        <a href="<?php echo $is_logged_in ? 'homelogin.php' : 'homenotloggedin.php'; ?>" class="logo">LOGO</a>
        <div class="footer-links">
            <a href="#" class="footer-link">ABOUT US</a>
            <a href="#" class="footer-link">CONTACT US</a>
            <a href="#" class="footer-link">FAQS</a>
            <a href="#" class="footer-link">PRIVACY AND POLICY</a>
            <a href="#" class="footer-link">TERMS AND CONDITION</a>
        </div>
    </div>

    <!-- JavaScript Filters -->
    <script>
        let currentCategory = 'ALL';

        function selectCategory(category, btnElement) {
            currentCategory = category;
            document.querySelectorAll('.filter-btn').forEach(btn => {
                if (btn.id !== 'clearDateBtn') btn.classList.remove('active');
            });
            if (btnElement) btnElement.classList.add('active');
            applyAllFilters();
        }

        function applyAllFilters() {
            const searchMain = document.getElementById('eventSearchInput').value.toLowerCase().trim();
            const searchNav = document.getElementById('topNavSearch').value.toLowerCase().trim();
            const query = searchMain || searchNav;

            const selectedDate = document.getElementById('eventDatePicker').value;
            const clearBtn = document.getElementById('clearDateBtn');
            if (clearBtn) clearBtn.style.display = selectedDate ? 'inline-block' : 'none';

            const cards = document.querySelectorAll('.event-card');

            cards.forEach(card => {
                const cardCat = card.getAttribute('data-category') || '';
                const cardDate = card.getAttribute('data-date') || '';
                const title = card.querySelector('h3').innerText.toLowerCase();
                const desc = card.querySelector('p').innerText.toLowerCase();

                const matchesCat = (currentCategory === 'ALL' || cardCat.includes(currentCategory));
                const matchesDate = (!selectedDate || cardDate.startsWith(selectedDate));
                const matchesText = (!query || title.includes(query) || desc.includes(query));

                if (matchesCat && matchesDate && matchesText) {
                    card.style.display = 'flex';
                } else {
                    card.style.display = 'none';
                }
            });
        }

        function clearDateFilter() {
            document.getElementById('eventDatePicker').value = '';
            applyAllFilters();
        }
    </script>

</body>

</html>
<?php ob_end_flush(); ?>