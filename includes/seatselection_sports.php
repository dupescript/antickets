<?php
// Seat selection page for SPORTS events.
if (!isset($event, $is_logged_in)) {
    header('Location: ../seatselection.php' . (isset($_GET['id']) ? '?id=' . (int)$_GET['id'] : ''));
    exit;
}

require_once __DIR__ . '/config.php';
$db_conn = antickets_db_connect();

$all_tiers = [
    'SVIP'              => ['label' => 'SVIP ( Court Side )', 'color' => '#1a1a1a'],
    'Upper Box'         => ['label' => 'Upper Box',           'color' => '#7a7a7a'],
    'Lower Box'         => ['label' => 'Lower Box',           'color' => '#6f6f6f'],
    'General Admission' => ['label' => 'General Admission',   'color' => '#909090'],
];

$active_tiers = [];
$tier_prices = [];

if ($db_conn && !$db_conn->connect_error) {
    $db_conn->set_charset("utf8mb4");
    $tt_stmt = $db_conn->prepare("SELECT ticket_name, price FROM ticket_types WHERE event_id = ? ORDER BY price DESC");
    $tt_stmt->bind_param("i", $event['id']);
    $tt_stmt->execute();
    $db_types = $tt_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $tt_stmt->close();
    $db_conn->close();

    if (!empty($db_types)) {
        foreach ($db_types as $dt) {
            $name_clean = trim($dt['ticket_name']);
            foreach ($all_tiers as $tier_key => $t_info) {
                if (strcasecmp($name_clean, $tier_key) === 0 || stripos($name_clean, $tier_key) !== false || stripos($t_info['label'], $name_clean) !== false) {
                    $active_tiers[$tier_key] = [
                        'label' => $t_info['label'],
                        'price' => (float)$dt['price'],
                        'color' => $t_info['color']
                    ];
                    $tier_prices[$tier_key] = (float)$dt['price'];
                }
            }
        }
    }
}

if (empty($active_tiers)) {
    $base = (float)($event['price'] ?? 0);
    $active_tiers['General Admission'] = [
        'label' => 'General Admission',
        'price' => $base,
        'color' => '#909090'
    ];
    $tier_prices['General Admission'] = $base;
}

$home_link = $is_logged_in ? 'homelogin.php' : 'homenotloggedin.php';
$events_link = 'event.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seat Selection - ANTICKETS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,100..1000;1,9..40,100..1000&family=Fredoka:wght@300..700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        :root {
            --marquee-red: #FF8A00;
            --red-dark: #E67400;
            --ticket-yellow: #FF8A00;
            --popcorn-cream: #F4F7FA;
            --night-navy: #102A43;
            --retro-blue: #1976D2;
            --kraft-tan: #D9E2EC;
            --cinema-brown: #102A43;

            --bg-main: #F4F7FA;
            --navbar-bg: var(--night-navy);
            --text-dark: var(--night-navy);
            --border: #D9E2EC;
        }

        html { overflow-y: scroll; }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'DM Sans', sans-serif;
        }

        body {
            background-color: var(--bg-main);
            color: var(--text-dark);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background-color: var(--navbar-bg);
            padding: 10px 42px;
            gap: 20px;
            width: 100%;
        }

        .logo { display: inline-block; line-height: 0; }
        .logo img { height: 58px; width: auto; display: block; }

        .nav-right { display: flex; align-items: center; gap: 16px; margin-left: auto; }

        .nav-link {
            text-decoration: none;
            color: #E7EAF1;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            white-space: nowrap;
            transition: color 0.2s;
        }

        .nav-link:hover { color: var(--ticket-yellow); }

        .search-box {
            padding: 8px 15px;
            border-radius: 8px;
            border: 1px solid rgba(255,255,255,.14);
            outline: none;
            font-size: 12px;
            width: 235px;
            background-color: rgba(255,255,255,.10);
            color: #fff;
        }

        .nav-user-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            padding: 12px 18px;
            border-radius: 8px;
            background: var(--ticket-yellow);
            color: var(--night-navy) !important;
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap;
            text-decoration: none;
        }

        .page {
            flex: 1;
            width: 100%;
            max-width: 1280px;
            margin: 0 auto;
            padding: 30px 24px 60px;
        }

        .title-row {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 30px;
        }

        .back-btn {
            width: 42px;
            height: 42px;
            border: 1px solid var(--border);
            background: #fff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--night-navy);
            text-decoration: none;
            transition: .2s;
        }

        .back-btn:hover { background: var(--marquee-red); color: #fff; }

        .title-row h1 {
            font-family: 'Lora', serif;
            font-size: 32px;
            font-weight: 700;
        }

        .select-area {
            display: grid;
            grid-template-columns: 0.9fr 1.1fr;
            gap: 30px;
            align-items: center;
            background: #fff;
            padding: 30px;
            border-radius: 16px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 28px rgba(17, 30, 58, .055);
        }

        .legend {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .legend-item { 
            display: flex; 
            align-items: center; 
            gap: 14px; 
            white-space: nowrap; 
            font-size: 15px;
            font-weight: 700;
            padding: 12px 16px;
            background: var(--bg-main);
            border: 1px solid var(--border);
            border-radius: 10px;
        }
        
        .legend-color { width: 36px; height: 20px; border-radius: 4px; flex-shrink: 0; }

        .map-wrap { position: relative; width: 100%; max-width: 580px; margin: 0 auto; }
        .map-wrap img { width: 100%; height: auto; display: block; }
        .map-wrap svg { position: absolute; inset: 0; width: 100%; height: 100%; }

        /* Clean SVG seating block highlight styling */
        .seat-block { cursor: pointer; fill: transparent; stroke: none; transition: fill 0.15s; }
        .seat-block:hover { fill: rgba(255, 138, 0, 0.2); }
        .seat-block.selected { fill: rgba(255, 138, 0, 0.42); stroke: none; }
        .seat-block.disabled { cursor: not-allowed; pointer-events: none; opacity: 0.15; }

        .booking-bar {
            background: var(--popcorn-cream);
            border: 1px solid var(--border);
            border-radius: 16px;
            max-width: 1280px;
            margin: 24px auto 0;
            padding: 24px 32px;
            display: grid;
            grid-template-columns: 1.2fr 1fr 1fr 1.1fr 1.2fr;
            gap: 16px;
            align-items: center;
            text-align: center;
        }

        .bar-label { font-size: 12px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; color: var(--cinema-brown); margin-bottom: 4px; }

        .bar-value {
            font-family: 'DM Sans', sans-serif;
            font-size: 24px;
            font-weight: 800;
            color: var(--night-navy);
        }

        .qty-select {
            appearance: none;
            width: 100px;
            padding: 10px 16px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: #fff;
            font-size: 16px;
            font-weight: 700;
            text-align: center;
            cursor: pointer;
        }

        .btn-proceed {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            background: var(--marquee-red);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            padding: 16px;
            font-size: 14px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            text-decoration: none;
            cursor: pointer;
            transition: background 0.2s;
        }

        .btn-proceed:hover { background: var(--red-dark); }

        @media (max-width: 950px) {
            .select-area { grid-template-columns: 1fr; }
            .booking-bar { grid-template-columns: 1fr 1fr; }
        }
    </style>
</head>
<body>

    <div class="navbar">
        <a href="<?php echo $home_link; ?>" class="logo"><img src="assets/images/antickets_logo.png" alt="ANTICKETS"></a>
        <div class="nav-right">
            <a href="<?php echo $home_link; ?>" class="nav-link">HOME</a>
            <a href="<?php echo $events_link; ?>" class="nav-link">EVENTS</a>
            <input type="text" class="search-box" placeholder="Search events...">
            <a href="<?php echo $is_logged_in ? 'profile.php' : 'login.php'; ?>" class="nav-user-btn">
                <i class="fa-regular fa-user"></i>
                <?php echo $is_logged_in ? 'ACCOUNT' : 'LOGIN / SIGN UP'; ?>
            </a>
        </div>
    </div>

    <div class="page">
        <div class="title-row">
            <a href="eventdetails.php?id=<?php echo (int)$event['id']; ?>" class="back-btn" title="Back">
                <i class="fa-solid fa-arrow-left"></i>
            </a>
            <h1>Seat Selection</h1>
        </div>

        <div class="select-area">
            <div class="legend">
                <?php foreach ($active_tiers as $name => $t): ?>
                    <div class="legend-item">
                        <div class="legend-color" style="background:<?php echo $t['color']; ?>;"></div>
                        <span><?php echo htmlspecialchars($t['label']); ?></span>
                        <span style="margin-left: auto; color: var(--marquee-red);">&#8369;<?php echo number_format($t['price']); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <div>
                <div class="map-wrap">
                    <img src="assets/images/sports_map_transparent.png" alt="Arena seating map">
                    <svg viewBox="2 2 498 395" xmlns="http://www.w3.org/2000/svg">
                        <!-- Courtside Seating Lines (North, South, East, West) -->
                        <rect class="seat-block" data-type="SVIP" data-label="SVIP, Courtside Row A" x="163" y="122" width="80" height="22" />
                        <rect class="seat-block" data-type="SVIP" data-label="SVIP, Courtside Row B" x="246" y="122" width="80" height="22" />
                        <rect class="seat-block" data-type="SVIP" data-label="SVIP, Courtside Row C" x="163" y="266" width="80" height="22" />
                        <rect class="seat-block" data-type="SVIP" data-label="SVIP, Courtside Row D" x="246" y="266" width="80" height="22" />
                        <rect class="seat-block" data-type="SVIP" data-label="SVIP, Courtside Corner 1" x="118" y="122" width="44" height="36" />
                        <rect class="seat-block" data-type="SVIP" data-label="SVIP, Courtside Corner 2" x="327" y="122" width="44" height="36" />
                        <rect class="seat-block" data-type="SVIP" data-label="SVIP, Courtside Corner 3" x="118" y="252" width="44" height="36" />
                        <rect class="seat-block" data-type="SVIP" data-label="SVIP, Courtside Corner 4" x="327" y="252" width="44" height="36" />
                        
                        <!-- Lower Box Sections -->
                        <rect class="seat-block" data-type="Lower Box" data-label="Lower Box, 301" x="58" y="111" width="50" height="50" />
                        <rect class="seat-block" data-type="Lower Box" data-label="Lower Box, 302" x="58" y="163" width="50" height="43" />
                        <rect class="seat-block" data-type="Lower Box" data-label="Lower Box, 303" x="58" y="208" width="50" height="43" />
                        <rect class="seat-block" data-type="Lower Box" data-label="Lower Box, 304" x="58" y="253" width="50" height="40" />
                        <rect class="seat-block" data-type="Lower Box" data-label="Lower Box, 305" x="386" y="111" width="50" height="50" />
                        
                        <!-- Upper Box Sections -->
                        <rect class="seat-block" data-type="Upper Box" data-label="Upper Box, 401" x="112" y="76" width="54" height="36" />
                        <rect class="seat-block" data-type="Upper Box" data-label="Upper Box, 402" x="168" y="76" width="54" height="36" />
                        
                        <!-- General Admission Sections -->
                        <rect class="seat-block" data-type="General Admission" data-label="General Admission, 501" x="90" y="32" width="62" height="32" />
                        <rect class="seat-block" data-type="General Admission" data-label="General Admission, 502" x="153" y="32" width="62" height="32" />
                    </svg>
                </div>
            </div>
        </div>

        <form action="payment.php" method="POST" class="booking-bar">
            <input type="hidden" name="event_id" value="<?php echo (int)$event['id']; ?>">
            <input type="hidden" name="ticket_type" id="inputTicketType" value="">
            <input type="hidden" name="unit_price" id="inputUnitPrice" value="0">

            <div>
                <div class="bar-label">Ticket Type</div>
                <div class="bar-value" id="dispTicketType">&mdash;</div>
            </div>
            <div>
                <div class="bar-label">Price</div>
                <div class="bar-value" id="dispPrice">&#8369;0</div>
            </div>
            <div>
                <div class="bar-label">Quantity</div>
                <select name="quantity" id="qtySelect" class="qty-select" onchange="calcTotal()">
                    <option value="1">1</option>
                    <option value="2">2</option>
                    <option value="3">3</option>
                    <option value="4">4</option>
                </select>
            </div>
            <div>
                <div class="bar-label">Total Price</div>
                <div class="bar-value" id="dispTotal">&#8369;0</div>
            </div>
            <div>
                <?php if ($is_logged_in): ?>
                    <button type="submit" class="btn-proceed">Proceed to Payment</button>
                <?php else: ?>
                    <a href="login.php?redirect=seatselection.php?id=<?php echo (int)$event['id']; ?>" class="btn-proceed">Log In to Proceed</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <script>
        const tierPrices = <?php echo json_encode($tier_prices); ?>;
        let currentPrice = 0;

        function formatPeso(n) {
            return '\u20B1' + n.toLocaleString('en-US');
        }

        function calcTotal() {
            const qty = parseInt(document.getElementById('qtySelect').value) || 1;
            document.getElementById('dispTotal').innerText = formatPeso(currentPrice * qty);
        }

        function selectBlock(block) {
            const tier = block.getAttribute('data-type');
            if (!(tier in tierPrices)) return;

            document.querySelectorAll('.seat-block').forEach(b => b.classList.remove('selected'));
            block.classList.add('selected');

            const label = block.getAttribute('data-label');
            currentPrice = tierPrices[tier] || 0;

            document.getElementById('inputTicketType').value = label;
            document.getElementById('inputUnitPrice').value = currentPrice;
            document.getElementById('dispTicketType').innerText = label;
            document.getElementById('dispPrice').innerText = formatPeso(currentPrice);
            calcTotal();
        }

        document.querySelectorAll('.seat-block').forEach(block => {
            const tier = block.getAttribute('data-type');
            if (!(tier in tierPrices)) {
                block.classList.add('disabled');
            } else {
                block.addEventListener('click', () => selectBlock(block));
            }
        });

        const firstBlock = document.querySelector('.seat-block:not(.disabled)');
        if (firstBlock) selectBlock(firstBlock);
    </script>
</body>
</html>