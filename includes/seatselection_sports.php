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
    $tt_stmt = $db_conn->prepare("SELECT ticket_name, price, available_quantity, status FROM ticket_types WHERE event_id = ? ORDER BY price DESC");
    $tt_stmt->bind_param("i", $event['id']);
    $tt_stmt->execute();
    $db_types = $tt_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $tt_stmt->close();

    if (!empty($db_types)) {
        foreach ($db_types as $dt) {
            if (strtoupper(trim((string)($dt['status'] ?? 'AVAILABLE'))) !== 'AVAILABLE' || (int)($dt['available_quantity'] ?? 0) <= 0) {
                continue;
            }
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

if (empty($active_tiers) && empty($db_types)) {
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
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,100..1000;1,9..40,100..1000&display=swap" rel="stylesheet">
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
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            transition: color 160ms ease;
        }

        .nav-link:hover { color: var(--ticket-yellow); }

        .search-box {
            padding: 10px 15px;
            min-height: 44px;
            border-radius: 8px;
            border: 1px solid rgba(255,255,255,.14);
            outline: none;
            font-size: 14px;
            width: 235px;
            background-color: rgba(255,255,255,.10);
            color: #fff;
            transition: border-color 160ms ease;
        }
        .search-box:focus { border-color: var(--ticket-yellow); }

        .nav-user-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            min-height: 44px;
            padding: 10px 18px;
            border-radius: 8px;
            background: var(--ticket-yellow);
            color: var(--night-navy) !important;
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap;
            text-decoration: none;
            transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1), background-color 160ms ease;
        }
        .nav-user-btn:active { transform: scale(0.97); }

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
            width: 44px;
            height: 44px;
            min-width: 44px;
            min-height: 44px;
            border: 1px solid var(--border);
            background: #fff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--night-navy);
            text-decoration: none;
            transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1), background-color 160ms ease, color 160ms ease;
        }

        .back-btn:hover { background: var(--marquee-red); color: #fff; }
        .back-btn:active { transform: scale(0.97); }

        .title-row h1 {
            font-family: 'DM Sans', sans-serif;
            font-size: 32px;
            font-weight: 800;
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
            gap: 12px;
            min-width: 0;
        }

        .legend-item { 
            display: flex; 
            align-items: center; 
            gap: 14px; 
            white-space: normal;
            min-width: 0;
            min-height: 44px;
            overflow-wrap: anywhere;
            font-size: 15px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            padding: 12px 16px;
            background: var(--bg-main);
            border: 1px solid var(--border);
            border-radius: 10px;
            cursor: pointer;
            transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1), border-color 160ms ease;
        }
        .legend-item:hover { border-color: var(--marquee-red); }
        .legend-item:active { transform: scale(0.99); }
        
        .legend-color { width: 36px; height: 20px; border-radius: 4px; flex-shrink: 0; }

        .map-scroll { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; min-width: 0; }
        .map-wrap { position: relative; width: 100%; max-width: 580px; aspect-ratio: 498 / 395; margin: 0 auto; background: #E8EFF6; border-radius: 10px; overflow: hidden; }
        .map-wrap img { width: 100%; height: 100%; object-fit: contain; display: block; }
        .map-wrap svg { position: absolute; inset: 0; width: 100%; height: 100%; }

        /* Clean SVG seating block highlight styling */
        .seat-block { cursor: pointer; fill: transparent; stroke: none; transition: fill 150ms ease; }
        .seat-block:hover { fill: rgba(255, 138, 0, 0.2); }
        .seat-block:focus-visible { outline: 3px solid var(--night-navy); outline-offset: 2px; fill: rgba(255, 138, 0, 0.35); }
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
            font-variant-numeric: tabular-nums;
            color: var(--night-navy);
        }

        .qty-select {
            appearance: none;
            width: 100px;
            min-height: 44px;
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
            min-height: 48px;
            background: var(--marquee-red);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            padding: 14px 16px;
            font-size: 14px;
            font-weight: 800;
            letter-spacing: 1px;
            text-transform: uppercase;
            text-decoration: none;
            cursor: pointer;
            transition: transform 160ms cubic-bezier(0.23, 1, 0.32, 1), background-color 160ms ease;
        }

        .btn-proceed:hover { background: var(--red-dark); }
        .btn-proceed:active { transform: scale(0.97); }

        @media (max-width: 950px) {
            .select-area { grid-template-columns: 1fr; padding: 20px; }
            .booking-bar { grid-template-columns: 1fr 1fr; }
            .booking-bar > div:last-child { grid-column: 1 / -1; }
        }

        @media (max-width: 850px) {
            .navbar { padding: 12px 16px; flex-wrap: wrap; gap: 12px; }
            .logo img { height: 44px; }
            .nav-right { width: 100%; flex-wrap: wrap; justify-content: space-between; gap: 10px; }
            .search-box { width: 100%; order: 4; font-size: 16px; }
        }

        @media (max-width: 600px) {
            .page { padding: 20px 14px 44px; }
            .title-row h1 { font-size: 24px; }
            .map-wrap { min-width: 480px; }
            .booking-bar { padding: 18px 16px; }
            .bar-value { font-size: 20px; }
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

    <div class="navbar">
        <a href="<?php echo $home_link; ?>" class="logo"><img src="assets/images/antickets_logo.png" alt="ANTICKETS" width="140" height="58"></a>
        <div class="nav-right">
            <a href="<?php echo $home_link; ?>" class="nav-link">HOME</a>
            <a href="<?php echo $events_link; ?>" class="nav-link">EVENTS</a>
            <input type="text" class="search-box" placeholder="Search events..." aria-label="Search events">
            <a href="<?php echo $is_logged_in ? 'profile.php' : 'login.php'; ?>" class="nav-user-btn">
                <i class="fa-regular fa-user"></i>
                <?php echo $is_logged_in ? 'ACCOUNT' : 'LOGIN / SIGN UP'; ?>
            </a>
        </div>
    </div>

    <div class="page">
        <div class="title-row">
            <a href="eventdetails.php?id=<?php echo (int)$event['id']; ?>" class="back-btn" title="Back" aria-label="Back to event details">
                <i class="fa-solid fa-arrow-left"></i>
            </a>
            <h1>Seat Selection</h1>
        </div>

        <div class="select-area">
            <div class="legend">
                <?php foreach ($active_tiers as $name => $t): ?>
                    <div class="legend-item" data-tier="<?php echo htmlspecialchars($name); ?>" role="button" tabindex="0">
                        <div class="legend-color" style="background:<?php echo $t['color']; ?>;"></div>
                        <span><?php echo htmlspecialchars($t['label']); ?></span>
                        <span style="margin-left: auto; color: var(--marquee-red);">&#8369;<?php echo number_format($t['price']); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="map-scroll">
                <div class="map-wrap">
                    <img src="assets/images/sports_map_transparent.png" alt="Arena seating map" width="498" height="395">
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
                <label class="bar-label" for="qtySelect">Quantity</label>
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

            document.querySelectorAll('.seat-block').forEach(b => {
                b.classList.remove('selected');
                if (b.hasAttribute('aria-pressed')) b.setAttribute('aria-pressed', 'false');
            });
            block.classList.add('selected');
            block.setAttribute('aria-pressed', 'true');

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
            const label = block.getAttribute('data-label') || tier;
            if (!(tier in tierPrices)) {
                block.classList.add('disabled');
                block.setAttribute('aria-disabled', 'true');
            } else {
                block.setAttribute('role', 'button');
                block.setAttribute('tabindex', '0');
                block.setAttribute('aria-pressed', 'false');
                block.setAttribute('aria-label', label + ' — ' + formatPeso(tierPrices[tier] || 0));
                block.addEventListener('click', () => selectBlock(block));
                block.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        selectBlock(block);
                    }
                });
            }
        });

        document.querySelectorAll('.legend-item[data-tier]').forEach(item => {
            const pick = () => {
                const t = item.getAttribute('data-tier');
                const match = Array.from(document.querySelectorAll('.seat-block:not(.disabled)')).find(b => b.getAttribute('data-type') === t);
                if (match) selectBlock(match);
            };
            item.addEventListener('click', pick);
            item.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    pick();
                }
            });
        });

        const firstBlock = document.querySelector('.seat-block:not(.disabled)');
        if (firstBlock) selectBlock(firstBlock);
    </script>
</body>
</html>