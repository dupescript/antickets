<?php
/**
 * ANTICKETS shared ticket-tier + seat-plan catalog.
 *
 * Single source of truth for:
 *   - admin create/edit event forms (multi ticket pricing)
 *   - concert & sports seat maps
 *   - event details pricing fallback
 *   - admin seat-plan preview
 */

function antickets_tiers(string $category): array
{
    $sports = [
        'SVIP'      => ['label' => 'SVIP ( Court Side )', 'color' => '#1a1a1a', 'fallback' => 4500],
        'Lower Box' => ['label' => 'Lower Box',           'color' => '#6f6f6f', 'fallback' => 3500],
        'Upper Box' => ['label' => 'Upper Box',           'color' => '#7a7a7a', 'fallback' => 2500],
    ];

    $concert = [
        'SVIP'               => ['label' => 'SVIP',               'color' => '#7a7a7a', 'fallback' => 21000],
        'VIP Floor Standing' => ['label' => 'VIP Floor Standing', 'color' => '#121c3d', 'fallback' => 18000],
        'Floor Standing'     => ['label' => 'Floor Standing',     'color' => '#2a5f7a', 'fallback' => 15000],
        'Upper Box'          => ['label' => 'Upper Box',          'color' => '#d6d3ee', 'fallback' => 12000],
        'General Admission'  => ['label' => 'General Admission',  'color' => '#8f8f8f', 'fallback' => 8000],
    ];

    return strtoupper(trim($category)) === 'SPORTS' ? $sports : $concert;
}

function antickets_tier_names(string $category): array
{
    return array_keys(antickets_tiers($category));
}

function antickets_category_key(string $category): string
{
    return strtoupper(trim($category)) === 'SPORTS' ? 'SPORTS' : 'MUSICAL';
}

function antickets_normalize_tier(string $name, string $category): ?string
{
    $name = trim($name);

    if ($name === '') {
        return null;
    }

    foreach (antickets_tier_names($category) as $key) {
        if (strcasecmp($name, $key) === 0) {
            return $key;
        }
    }

    $aliases = [
        'SVIP' => ['COURTSIDE', 'COURT SIDE', 'COURTSIDE SEATING'],
        'Lower Box' => ['LOWERBOX', 'LOWER BOX SECTION'],
        'Upper Box' => ['UPPERBOX', 'UPPER BOX SECTION'],
        'VIP Floor Standing' => ['VIP', 'VIP FLOOR', 'VIP STANDING'],
        'General Admission' => ['GA', 'GEN AD', 'GENAD', 'GEN. AD', 'GENERAL AD'],
        'Floor Standing' => ['STANDING', 'FLOOR'],
    ];

    $upper = strtoupper($name);

    foreach ($aliases as $key => $list) {
        foreach ($list as $alias) {
            if ($upper === $alias) {
                return in_array($key, antickets_tier_names($category), true) ? $key : null;
            }
        }
    }

    return null;
}

function antickets_seat_blocks(string $category): array
{
    if (antickets_category_key($category) === 'SPORTS') {
        $blocks = [];
        $add = function (string $tier, string $label, array $points) use (&$blocks) {
            $blocks[] = ['tier' => $tier, 'label' => $label, 'points' => $points];
        };

        $add('Upper Box', 'Upper Box, 501', [[85,33], [147,33], [153,63], [91,63]]);
        $add('Upper Box', 'Upper Box, 502', [[149,33], [209,33], [213,63], [155,63]]);
        $add('Upper Box', 'Upper Box, 503', [[211,33], [277,33], [273,63], [215,63]]);
        $add('Upper Box', 'Upper Box, 504', [[279,33], [339,33], [333,63], [275,63]]);
        $add('Upper Box', 'Upper Box, 506', [[341,33], [403,33], [397,63], [335,63]]);

        $add('Upper Box', 'Upper Box, 501', [[88,325], [153,325], [145,370], [86,371]]);
        $add('Upper Box', 'Upper Box, 502', [[155,326], [213,325], [209,371], [147,371]]);
        $add('Upper Box', 'Upper Box, 503', [[215,325], [274,325], [277,371], [211,371]]);
        $add('Upper Box', 'Upper Box, 504', [[276,325], [334,326], [341,371], [279,371]]);
        $add('Upper Box', 'Upper Box, 506', [[336,325], [401,325], [410,371], [343,371]]);

        $add('Upper Box', 'Upper Box, 520', [[59,101], [59,146], [13,149], [13,95]]);
        $add('Upper Box', 'Upper Box, 519', [[59,148], [59,200], [13,201], [13,151]]);
        $add('Upper Box', 'Upper Box, 518', [[59,202], [59,254], [13,253], [13,203]]);
        $add('Upper Box', 'Upper Box, 517', [[59,256], [59,308], [13,307], [13,255]]);

        $add('Upper Box', 'Upper Box, 507', [[439,101], [439,146], [485,149], [485,95]]);
        $add('Upper Box', 'Upper Box, 508', [[439,148], [439,200], [485,201], [485,151]]);
        $add('Upper Box', 'Upper Box, 509', [[439,202], [439,254], [485,253], [485,203]]);
        $add('Upper Box', 'Upper Box, 510', [[439,256], [439,308], [485,307], [485,255]]);

        $add('Lower Box', 'Lower Box, 401', [[91,63], [153,63], [161,99], [113,98]]);
        $add('Lower Box', 'Lower Box, 402', [[155,63], [213,63], [217,99], [163,99]]);
        $add('Lower Box', 'Lower Box, 403', [[215,63], [273,63], [269,99], [219,99]]);
        $add('Lower Box', 'Lower Box, 404', [[275,63], [333,63], [325,99], [271,99]]);
        $add('Lower Box', 'Lower Box, 406', [[335,63], [397,63], [375,98], [327,99]]);

        $add('Lower Box', 'Lower Box, 201', [[105,293], [159,293], [155,325], [99,325]]);
        $add('Lower Box', 'Lower Box, 202', [[161,293], [215,293], [215,325], [157,325]]);
        $add('Lower Box', 'Lower Box, 203', [[217,293], [271,293], [273,325], [217,325]]);
        $add('Lower Box', 'Lower Box, 204', [[273,293], [327,293], [331,325], [275,325]]);
        $add('Lower Box', 'Lower Box, 206', [[329,293], [383,293], [390,325], [333,325]]);

        $add('Lower Box', 'Lower Box, 301', [[61,105], [113,110], [113,155], [61,155]]);
        $add('Lower Box', 'Lower Box, 302', [[61,157], [113,157], [113,203], [61,203]]);
        $add('Lower Box', 'Lower Box, 303', [[61,205], [113,205], [113,249], [61,249]]);
        $add('Lower Box', 'Lower Box, 304', [[61,251], [113,251], [113,297], [61,297]]);

        $add('Lower Box', 'Lower Box, 305', [[385,110], [437,105], [437,155], [385,155]]);
        $add('Lower Box', 'Lower Box, 306', [[385,157], [437,157], [437,203], [385,203]]);
        $add('Lower Box', 'Lower Box, 307', [[385,205], [437,205], [437,249], [385,249]]);
        $add('Lower Box', 'Lower Box, 308', [[385,251], [437,251], [437,297], [385,297]]);

        $add('SVIP', 'SVIP, Courtside North', [[163,119], [321,119], [321,137], [163,137]]);
        $add('SVIP', 'SVIP, Courtside South', [[163,262], [321,262], [321,281], [163,281]]);

        return $blocks;
    }

    $blocks = [];
    $add = function (string $tier, string $label, array $points) use (&$blocks) {
        $blocks[] = ['tier' => $tier, 'label' => $label, 'points' => $points];
    };

    $add('SVIP', 'SVIP B, 102', [[291,241], [352,241], [352,292], [291,292]]);
    $add('SVIP', 'SVIP A, 105', [[291,303], [352,303], [352,367], [291,367]]);
    $add('VIP Floor Standing', 'VIP Floor Standing, 220', [[133,153], [197,153], [197,209], [133,209]]);
    $add('VIP Floor Standing', 'VIP Floor Standing, 219', [[127,214], [201,214], [201,258], [127,258]]);
    $add('VIP Floor Standing', 'VIP Floor Standing, 218', [[123,264], [201,264], [201,322], [123,322]]);
    $add('VIP Floor Standing', 'VIP Floor Standing, 217', [[123,328], [201,328], [201,388], [123,388]]);
    $add('VIP Floor Standing', 'VIP Floor Standing, 203', [[441,152], [513,152], [513,210], [441,210]]);
    $add('VIP Floor Standing', 'VIP Floor Standing, 204', [[441,214], [513,214], [513,258], [441,258]]);
    $add('VIP Floor Standing', 'VIP Floor Standing, 205', [[441,264], [513,264], [513,322], [441,322]]);
    $add('VIP Floor Standing', 'VIP Floor Standing, 206', [[441,329], [513,329], [513,387], [441,387]]);
    $add('Floor Standing', 'Floor Standing, 101', [[218,241], [281,241], [281,292], [218,292]]);
    $add('Floor Standing', 'Floor Standing, 103', [[363,241], [424,241], [424,292], [363,292]]);
    $add('Floor Standing', 'Floor Standing, 104', [[218,303], [281,303], [281,357], [218,357]]);
    $add('Floor Standing', 'Floor Standing, 106', [[363,303], [424,303], [424,357], [363,357]]);
    $add('Floor Standing', 'Floor Standing, 221', [[203,128], [249,128], [249,165], [203,165]]);
    $add('Floor Standing', 'Floor Standing, 222', [[257,127], [305,127], [305,166], [257,166]]);
    $add('Floor Standing', 'Floor Standing, 201', [[277,128], [311,128], [311,165], [277,165]]);
    $add('Floor Standing', 'Floor Standing, 202', [[317,128], [351,128], [351,165], [317,165]]);
    $add('Upper Box', 'Upper Box, 421', [[178,49], [235,49], [235,107], [178,107]]);
    $add('Upper Box', 'Upper Box, 422', [[248,59], [317,59], [317,117], [248,117]]);
    $add('Upper Box', 'Upper Box, 420B', [[108,93], [175,93], [175,149], [108,149]]);
    $add('Upper Box', 'Upper Box, 420A', [[73,132], [139,132], [139,180], [73,180]]);
    $add('Upper Box', 'Upper Box, 401', [[308,58], [365,58], [365,112], [308,112]]);
    $add('Upper Box', 'Upper Box, 402', [[398,58], [457,58], [457,117], [398,117]]);
    $add('Upper Box', 'Upper Box, 419', [[58,169], [115,169], [115,235], [58,235]]);
    $add('Upper Box', 'Upper Box, 418', [[55,265], [99,265], [99,319], [55,319]]);
    $add('Upper Box', 'Upper Box, 417', [[54,331], [100,331], [100,392], [54,392]]);
    $add('Upper Box', 'Upper Box, 404', [[528,183], [574,183], [574,245], [528,245]]);
    $add('Upper Box', 'Upper Box, 405', [[528,265], [573,265], [573,319], [528,319]]);
    $add('Upper Box', 'Upper Box, 406', [[527,331], [574,331], [574,392], [527,392]]);
    $add('General Admission', 'General Admission, 521', [[153,14], [239,14], [239,44], [153,44]]);
    $add('General Admission', 'General Admission, 522', [[248,14], [319,14], [319,54], [248,54]]);
    $add('General Admission', 'General Admission, 520B', [[78,50], [159,50], [159,88], [78,88]]);
    $add('General Admission', 'General Admission, 520A', [[25,84], [95,84], [95,128], [25,128]]);
    $add('General Admission', 'General Admission, 501', [[308,14], [365,14], [365,53], [308,53]]);
    $add('General Admission', 'General Admission, 502', [[395,14], [459,14], [459,53], [395,53]]);
    $add('General Admission', 'General Admission, 519', [[4,169], [50,169], [50,235], [4,235]]);
    $add('General Admission', 'General Admission, 518', [[8,265], [50,265], [50,319], [8,319]]);
    $add('General Admission', 'General Admission, 517', [[8,331], [50,331], [50,392], [8,392]]);
    $add('General Admission', 'General Admission, 504', [[579,183], [635,183], [635,245], [579,245]]);
    $add('General Admission', 'General Admission, 505', [[579,265], [635,265], [635,319], [579,319]]);
    $add('General Admission', 'General Admission, 506', [[579,331], [635,331], [635,392], [579,392]]);

    return $blocks;
}

function antickets_seat_map_view_box(string $category): string
{
    return antickets_category_key($category) === 'SPORTS'
        ? '0 0 498 395'
        : '0 0 645 515';
}

function antickets_seat_map_image(string $category): string
{
    return antickets_category_key($category) === 'SPORTS'
        ? 'assets/images/sports_map_transparent.png'
        : 'assets/images/concert_map_transparent.png';
}

function antickets_seat_map_svg(string $category, array $configured = [], bool $preview = false): string
{
    $tiers      = antickets_tiers($category);
    $blocks     = antickets_seat_blocks($category);
    $configured = array_map('strval', $configured);

    $svg = '<svg viewBox="' . antickets_seat_map_view_box($category) . '"'
        . ' xmlns="http://www.w3.org/2000/svg"'
        . ($preview ? ' class="admin-seatmap" role="img" aria-label="Seat plan preview"' : '')
        . '>';

    foreach ($blocks as $block) {
        $tier   = $block['tier'];
        $active = in_array($tier, $configured, true);
        $color  = $tiers[$tier]['color'] ?? '#94A3B8';

        $extra = '';
        if ($preview) {
            $extra = ' style="--seat-color:' . htmlspecialchars($color, ENT_QUOTES) . '"';
        }

        $svg .= '<polygon class="seat-block"'
            . ' data-type="' . htmlspecialchars($tier, ENT_QUOTES) . '"'
            . ' data-label="' . htmlspecialchars($block['label'], ENT_QUOTES) . '"'
            . ' points="' . implode(' ', array_map(function ($p) {
                return $p[0] . ',' . $p[1];
            }, $block['points'])) . '"'
            . $extra . '>'
            . '<title>' . htmlspecialchars($block['label'], ENT_QUOTES) . '</title>'
            . '</polygon>';
    }

    $svg .= '</svg>';
    return $svg;
}

function antickets_seat_map_html(string $category, array $configured = [], bool $preview = false): string
{
    return '<img src="' . antickets_seat_map_image($category) . '" alt="Arena seating map">'
        . antickets_seat_map_svg($category, $configured, $preview);
}

function antickets_seat_map_legend(string $category, array $configured = []): string
{
    $html = '<div class="seatmap-legend">';
    foreach (antickets_tiers($category) as $key => $tier) {
        $active = in_array($key, $configured, true);
        $html .= '<span class="seatmap-legend-item' . ($active ? ' is-active' : '') . '"'
            . ' data-tier="' . htmlspecialchars($key, ENT_QUOTES) . '">'
            . '<i style="background:' . $tier['color'] . '"></i>'
            . htmlspecialchars($tier['label'], ENT_QUOTES)
            . '</span>';
    }
    $html .= '</div>';
    return $html;
}
