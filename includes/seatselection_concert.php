<?php
// Seat selection page for concert (musical) events.
if (!isset($event, $is_logged_in)) {
    header('Location: ../seatselection.php' . (isset($_GET['id']) ? '?id=' . (int)$_GET['id'] : ''));
    exit;
}

require_once __DIR__ . '/config.php';
$db_conn = antickets_db_connect();

$all_tiers = [
    'SVIP'               => ['color' => '#7a7a7a'],
    'VIP Floor Standing' => ['color' => '#121c3d'],
    'Floor Standing'     => ['color' => '#2a5f7a'],
    'Upper Box'          => ['color' => '#d6d3ee'],
    'Lower Box'          => ['color' => '#c8d0d8'],
    'General Admission'  => ['color' => '#8f8f8f'],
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
                if (strcasecmp($name_clean, $tier_key) === 0 || stripos($name_clean, $tier_key) !== false) {
                    $active_tiers[$tier_key] = [
                        'price' => (float)$dt['price'],
                        'color' => $t_info['color']
                    ];
                    $tier_prices[$tier_key] = (float)$dt['price'];
                }
            }
        }
    }
}

// Fallback if no database rows exist at all: use standard single event price
if (empty($active_tiers)) {
    $base = (float)($event['price'] ?? 0);
    $active_tiers['General Admission'] = [
        'price' => $base,
        'color' => '#8f8f8f'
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
            grid-template-columns: 0.8fr 1.2fr;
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

        .map-wrap { position: relative; width: 100%; max-width: 650px; margin: 0 auto; }
        .map-wrap img { width: 100%; height: auto; display: block; }
        .map-wrap svg { position: absolute; inset: 0; width: 100%; height: 100%; }

        .seat-block { cursor: pointer; fill: transparent; stroke: none; transition: fill 0.15s; }
        .seat-block:hover { fill: rgba(255, 138, 0, 0.25); }
        .seat-block.selected { fill: rgba(255, 138, 0, 0.42); stroke: none; }
        .seat-block.disabled { cursor: not-allowed; pointer-events: none; opacity: 0.2; }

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
                        <span><?php echo htmlspecialchars($name); ?></span>
                        <span style="margin-left: auto; color: var(--marquee-red);">&#8369;<?php echo number_format($t['price']); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <div>
                <div class="map-wrap">
                    <img src="assets/images/concert_map_transparent.png" alt="Arena seating map">
                    <svg viewBox="0 0 645 515" xmlns="http://www.w3.org/2000/svg">
                        <rect class="seat-block" data-type="General Admission" data-section="519" x="8" y="170" width="44" height="92" />
                        <rect class="seat-block" data-type="General Admission" data-section="518" x="8" y="267" width="44" height="64" />
                        <rect class="seat-block" data-type="Upper Box" data-section="419" x="52" y="205" width="50" height="60" />
                        <rect class="seat-block" data-type="Upper Box" data-section="418" x="52" y="267" width="50" height="64" />
                        <rect class="seat-block" data-type="Floor Standing" data-section="220" x="135" y="145" width="80" height="52" />
                        <rect class="seat-block" data-type="VIP Floor Standing" data-section="219" x="120" y="202" width="26" height="40" />
                        <rect class="seat-block" data-type="SVIP" data-section="101" x="220" y="227" width="60" height="74" />
                        <rect class="seat-block" data-type="SVIP" data-section="102" x="292" y="227" width="60" height="74" />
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

            const section = block.getAttribute('data-section');
            const label = tier + ', ' + section.replace(/^SVIP [AB] /, '');
            currentPrice = tierPrices[tier] || 0;

            document.getElementById('inputTicketType').value = label;
            document.getElementById('inputUnitPrice').value = currentPrice;
            document.getElementById('dispTicketType').innerText = label;
            document.getElementById('dispPrice').innerText = formatPeso(currentPrice);
            calcTotal();
        }

        // Disable SVG blocks for unconfigured tiers
        document.querySelectorAll('.seat-block').forEach(block => {
            const tier = block.getAttribute('data-type');
            if (!(tier in tierPrices)) {
                block.classList.add('disabled');
            } else {
                block.addEventListener('click', () => selectBlock(block));
            }
        });

        // Auto select first available block
        const firstBlock = document.querySelector('.seat-block:not(.disabled)');
        if (firstBlock) selectBlock(firstBlock);
    </script>
</body>
</html>