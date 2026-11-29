<?php
/**
 * inc/ads_styles.php — the digital ads' second LAYOUT, Full Bleed (Nikki,
 * 2026-11-18: "try creating some new layouts for the property ads ... think
 * outside the box design wise"; of six concepts shown that day she chose
 * this one: "Let's go with the Full Bleed. Some adjustments may have to be
 * made for readability on the really small ads"). The five she passed on
 * (Lower Third, Paper, Diagonal, Mosaic, Monogram) are in this file's git
 * history, commit d2f1be9.
 *
 *   classic   her InDesign set's layouts, inc/ads_render.php's own
 *   bleed     Full Bleed: the photo is the whole ad; the words sit on a soft
 *             scrim in the website's serif (Cormorant Garamond) over a thin
 *             slate rule and the spaced capitals; the white logo in a corner
 *
 * Full Bleed has all seven sizes; ads_bleed_sizes() is the whole design per
 * size. What changes as the ad shrinks, for readability: the serif goes from
 * weight 500 to 600, the scrim from a fade that is gone by two thirds of the
 * width to one that reaches further across (the two mobile sizes keep about
 * a quarter of it at the far edge), the lines under the headline drop away
 * (address, then specs) as Classic's do, and the rule goes. The serif is set
 * with lining figures at every size.
 *
 * Same contract as ads_render_frame(): one HTML document per slide, exactly
 * w x h, the preview and the export alike. ads_render_frame() hands a slide
 * here when the ad's `style` is bleed.
 */

/** The layouts, in menu order. */
function ads_styles(): array { return ['bleed' => 'Full Bleed', 'classic' => 'Classic']; }
const ADS_STYLE_DEFAULT = 'bleed';

/** The sizes a layout is built for (both have every size; kept so a layout in progress can have fewer). */
function ads_style_sizes(string $style): array { return array_keys(ads_sizes()); }

/** The layout a slide is really drawn in: the ad's, when its size is built for it; else Classic. */
function ads_style_for(array $ad): string {
    $style = (string)($ad['style'] ?? 'classic');
    return (isset(ads_styles()[$style]) && in_array((string)($ad['size'] ?? ''), ads_style_sizes($style), true)) ? $style : 'classic';
}

/**
 * Full Bleed, per size. `mode` where the words sit: mid (left, centred on the
 * height), bottom (lower left: the rectangle). `left` their inset, `tw` the
 * column's width. `h` the headline: size, weight, 1 or 2 lines. `rule` the
 * slate rule under it [width, gap above, gap below] or null. `caps` size and
 * letter-spacing; `gap` the space above the first line of capitals when there
 * is no rule, `gap2` between lines. `rows` which lines follow the headline:
 * full (address + city, then specs or price), strip (address, then specs or
 * price), last (specs or price alone), none; `price_leads` = the price
 * slide's headline is the price and the short specs follow (320 x 50).
 * `scrim` the fade behind the words, [opacity, % across] stops running right
 * (up, in bottom mode); `lscrim` the small one behind the logo [direction,
 * opacity, reach %]. `logo` [corner (br | tr | mr), right, bottom or top,
 * height]. `ag` one broker [headshot, name, phone, label, site, gap, room for
 * the name] (label / site 0 = not shown); `ag2` two [headshot, name, phone,
 * room] and `ag2_row` = the two side by side; `head_flush` = the headshots
 * sit flush left at the ad's full height, name and phone on one line each.
 */
function ads_bleed_sizes(): array {
    return [
        '970x250' => ['mode' => 'mid', 'left' => 38, 'tw' => 430, 'h' => [40, 500, 2], 'rule' => [40, 14, 12], 'caps' => [11.5, .16], 'gap' => 12, 'gap2' => 2, 'rows' => 'full',
            'scrim' => [[.93, 0], [.84, 26], [.35, 52], [0, 68]], 'lscrim' => ['to top left', .72, 24], 'logo' => ['br', 24, 18, 62],
            'ag' => [96, 34, 13.5, 10.5, 10.5, 20, 300], 'ag2' => [66, 27, 12, 330]],
        '300x250' => ['mode' => 'bottom', 'left' => 16, 'tw' => 268, 'h' => [25, 500, 2], 'rule' => [28, 8, 7], 'caps' => [8.5, .16], 'gap' => 7, 'gap2' => 1, 'rows' => 'full',
            'scrim' => [[.95, 0], [.84, 34], [.22, 62], [0, 76]], 'lscrim' => ['to bottom left', .62, 30], 'logo' => ['tr', 12, 12, 40],
            'ag' => [58, 21, 9.5, 8, 8, 11, 190], 'ag2' => [38, 17, 8.5, 210]],
        '728x90' => ['mode' => 'mid', 'left' => 22, 'tw' => 470, 'h' => [25, 600, 1], 'rule' => null, 'caps' => [9.5, .14], 'gap' => 5, 'gap2' => 0, 'rows' => 'strip',
            'scrim' => [[.94, 0], [.88, 40], [.45, 66], [0, 82]], 'lscrim' => ['to left', .78, 20], 'logo' => ['mr', 16, 0, 54],
            'ag' => [62, 23, 11, 9, 0, 14, 300], 'ag2' => [52, 18, 10, 150], 'ag2_row' => true],
        '970x90' => ['mode' => 'mid', 'left' => 26, 'tw' => 560, 'h' => [27, 600, 1], 'rule' => null, 'caps' => [10, .14], 'gap' => 5, 'gap2' => 0, 'rows' => 'strip',
            'scrim' => [[.94, 0], [.86, 36], [.4, 58], [0, 72]], 'lscrim' => ['to left', .78, 16], 'logo' => ['mr', 18, 0, 56],
            'ag' => [62, 24, 11, 9, 0, 14, 360], 'ag2' => [52, 19, 10, 180], 'ag2_row' => true],
        '320x100' => ['mode' => 'mid', 'left' => 13, 'tw' => 226, 'h' => [18, 600, 2], 'rule' => null, 'caps' => [8.5, .1], 'gap' => 5, 'gap2' => 0, 'rows' => 'last',
            'scrim' => [[.95, 0], [.9, 45], [.7, 68], [.26, 100]], 'lscrim' => ['to top left', .62, 34], 'logo' => ['br', 9, 9, 32],
            'ag' => [52, 17, 10.5, 0, 0, 9, 160], 'ag2' => [34, 14, 9, 170]],
        '320x50' => ['mode' => 'mid', 'left' => 10, 'tw' => 244, 'h' => [15.5, 600, 2], 'rule' => null, 'caps' => [8, .06], 'gap' => 2, 'gap2' => 0, 'rows' => 'none', 'price_leads' => true,
            'scrim' => [[.95, 0], [.9, 50], [.7, 72], [.3, 100]], 'lscrim' => ['to left', .62, 26], 'logo' => ['mr', 8, 0, 34],
            'ag' => [50, 15, 12, 0, 0, 10, 190], 'ag2' => [50, 10.5, 10.5, 150], 'head_flush' => true],
        '1920x400' => ['mode' => 'mid', 'left' => 64, 'tw' => 780, 'h' => [68, 500, 2], 'rule' => [66, 24, 20], 'caps' => [19, .16], 'gap' => 20, 'gap2' => 4, 'rows' => 'full',
            'scrim' => [[.93, 0], [.84, 24], [.35, 48], [0, 62]], 'lscrim' => ['to top left', .72, 20], 'logo' => ['br', 44, 34, 104],
            'ag' => [156, 58, 23, 17, 17, 34, 520], 'ag2' => [108, 46, 20, 560]],
    ];
}

/**
 * A slide's words, worked out once: `kind`; `head` (the headline's lines, two
 * at most; the address or the price when none was typed); `rows` (what
 * follows it: [class, text], class c = capitals, p = the price) and `rows0`
 * (the same with the address alone, no city); `price` and `short` (the price
 * as typed or listed, and "2 BD | 2 BA | 1,116 SF", for the smallest size);
 * `agents` (one or two).
 */
function ads_content(array $ad, int $i): array {
    $f = $ad['frames'][$i] ?? ($ad['frames'][0] ?? []);
    $kind = isset(ads_frame_kinds()[(string)($f['kind'] ?? '')]) ? (string)$f['kind'] : 'headline';
    $l = (array)($ad['listing'] ?? []);
    $headline = trim(str_replace("\r", '', (string)($f['headline'] ?? '')));
    $price = $price0 = trim((string)($f['price'] ?? ''));
    $short = social_short_address((string)($l['address'] ?? ''));
    $city = mb_strtoupper(trim((string)($l['city'] ?? '')));
    $addr = ads_address_caps($l); $addr0 = mb_strtoupper($short); $specs = ads_specs_caps($l);
    if ($kind !== 'agent' && $headline === '') {
        // No headline typed: the address leads (the price on the price slide), and the capitals below do not repeat it.
        if ($kind === 'price' && $price !== '') { $headline = $price; $price = ''; }
        else { $headline = $short; $addr = $city !== '' ? $city . ', COLORADO' : ''; $addr0 = $addr; }
    }
    // The text under the headline, hers to change or leave out (2026-11-29): `line1` for the address, `line2` for the
    // beds, baths and square feet; null = as the listing gives it, '' = none.
    $specsShort = ads_specs_parts($l)['short'];
    if (($f['line1'] ?? null) !== null) $addr = $addr0 = trim((string)$f['line1']);
    if (($f['line2'] ?? null) !== null) $specs = $specsShort = trim((string)$f['line2']);
    $last = ['p', ($kind === 'price' && $price !== '') ? $price : $specs];   // Text 2 in one style on every slide, the price's white (2026-11-29)
    $rows = array_values(array_filter([['c', $addr], $last], fn($r) => $r[1] !== ''));
    $rows0 = array_values(array_filter([['c', $addr0], $last], fn($r) => $r[1] !== ''));
    $head = array_slice(array_values(array_filter(array_map('trim', preg_split('/\n+/', $headline) ?: []), fn($x) => $x !== '')), 0, 2);
    $agents = array_slice(array_values(array_filter((array)($ad['agents'] ?? []))), 0, 2);
    return ['kind' => $kind, 'f' => $f, 'head' => $head, 'rows' => $rows, 'rows0' => $rows0, 'last' => $last[1] !== '' ? [$last] : [],
            'price' => $price0, 'short' => $specsShort, 'agents' => $agents];
}

/** One slide in Full Bleed, as a complete HTML document. */
function ads_render_style(array $ad, int $i, ?string $base = null, bool $export = false): string {
    $base = rtrim($base ?? (defined('SITE_URL') ? SITE_URL : ''), '/');
    $e    = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $size = (string)$ad['size'];
    $S = ads_size($size); $W = $S['w']; $H = $S['h'];
    $B = ads_bleed_sizes()[$size] ?? ads_bleed_sizes()['970x250'];
    $x = ads_content($ad, $i);
    $kind = $x['kind']; $f = $x['f']; $agents = $x['agents']; $two = $kind === 'agent' && count($agents) >= 2;
    if ($kind === 'agent' && !empty($f['nophoto'])) return ads_render_presenters($ad, $i, $base, $export);   // no photo: the brokers side by side
    $pal = ads_palette($base);
    $ink = '22,26,33';   // the scrim's near-black slate
    $logoFile = realpath(__DIR__ . '/../assets/images/MH_vert-stack_white.svg');
    $logo = ($export && $logoFile) ? 'file://' . $logoFile : $base . '/assets/images/MH_vert-stack_white.svg';   // from disk for the export, as Classic's

    // The photo, framed over the whole ad: zoom and focus as the Instagram tools' CSS (social_render.php's header).
    $src = ($export && !empty($f['photo_file'])) ? 'file://' . $f['photo_file'] : (string)($f['photo_url'] ?? '');
    $zoom = max(1.0, min(3.0, (float)($f['zoom'] ?? 1))); $fx = max(0, min(100, (int)($f['fx'] ?? 50))); $fy = max(0, min(100, (int)($f['fy'] ?? 50)));
    $photo = $src === '' ? '' : '<img src="' . $e($src) . '" alt="" style="display:block;width:' . round($zoom * 100, 2) . '%;height:' . round($zoom * 100, 2) . '%;object-fit:cover;object-position:' . $fx . '% ' . $fy . '%;'
           . 'transform:translate(' . -round(($zoom - 1) * $fx / 100 * $W, 1) . 'px,' . -round(($zoom - 1) * $fy / 100 * $H, 1) . 'px)">';

    // The words. On the smallest size the price slide has no room for a second headline: the price leads, the short specs follow.
    $head = $x['head'];
    $rows = match ($B['rows']) { 'full' => $x['rows'], 'strip' => $x['rows'],   /* the strips showed the address without its town (rows0) until 2026-11-29: Text 1 shows as it reads in its box */ 'last' => $x['last'], default => [] };
    if (!empty($B['price_leads']) && $kind === 'price') {
        if ($x['price'] !== '') $head = [$x['price']];
        $rows = $x['short'] !== '' ? [['c', $x['short']]] : [];
    }
    [$hSize, $hWeight, $hLines] = $B['h']; [$cSize, $ls] = $B['caps']; $tw = $B['tw'];
    $oneLine = $hLines === 1;
    $lines = $oneLine ? [implode(' ', $head)] : $head;
    // Fitted to the column: the longest line as typed, or about 0.58 of one long line the browser will break in two.
    // Cormorant runs at about .45 em a character at 500 and .47 at 600 (at .41 a headline broke mid-word).
    $per = $hWeight >= 600 ? .47 : .45;
    $long = max(array_map('mb_strlen', $lines ?: ['']));
    if (!$oneLine && count($lines) === 1 && $long * $hSize * $per > $tw) $long = (int)ceil($long * .58);
    $hs = ads_fit((float)$hSize, $long, $tw, $per, .66);
    $cs = (float)$cSize;
    foreach ($rows as [$cls, $text]) $cs = min($cs, ads_fit((float)$cSize, mb_strlen($text), $tw, .54 + $ls, .72));
    // Two typed lines stay two lines (never a third); one long line breaks where the browser balances it.
    $hHtml = '<h1 class="h"' . ((count($lines) === 2 || $oneLine) ? ' style="white-space:nowrap"' : '') . '>' . implode('<br>', array_map($e, $lines)) . '</h1>';
    $rule = $B['rule'];
    $wordsHtml = $hHtml . ($rule ? '<div class="rule"></div>' : '');
    foreach ($rows as [$cls, $text]) $wordsHtml .= '<p class="' . $cls . '">' . $e($text) . '</p>';

    // The Presented by block.
    $hsrc = fn(array $a) => ($export && !empty($a['headshot_file'])) ? 'file://' . $a['headshot_file'] : (string)($a['headshot_url'] ?? '');
    $tel = fn(array $a) => trim((string)($a['phone'] ?? '')) !== '' ? ads_phone_text((string)$a['phone']) : '';
    [$hd, $nm, $tl, $lb, $st, $gap, $room] = $B['ag']; [$hd2, $nm2, $tl2, $room2] = $B['ag2'];
    // What she set for this slide (ads_from_request()): the line above the names, the website line, the headshots shown or
    // not and their size. Unset = as designed.
    $pb = (array)($ad['pb'] ?? []) + ['label' => 'Presented by', 'site' => 'monthaus.com', 'heads' => true, 'head_scale' => 1.0];
    if (empty($pb['heads'])) foreach ($agents as &$ag0) { $ag0['headshot_url'] = ''; $ag0['headshot_file'] = null; } unset($ag0);
    $anyHead = (bool)array_filter($agents, fn($a) => $hsrc($a) !== '');
    $hk = max(.5, min(1.4, (float)$pb['head_scale']));
    $flushCfg = !empty($B['head_flush']);            // the smallest size: two brokers read name and phone on one line each
    $flush = $flushCfg && $anyHead;                  // and the headshots sit flush left at full height; with none the words sit as on a headline slide
    if (!$flush) { $hd = (int)round($hd * $hk); $hd2 = (int)round($hd2 * $hk); }
    if (!$anyHead) { $room += $hd + $gap; $room2 += $hd2 + $gap; }   // the headshot's room goes to the name
    if ($pb['label'] === '') $lb = 0;
    if ($pb['site'] === '') $st = 0;
    // The headshot grows with her slider but stops where the block would leave the ad: a little air is kept above and
    // below it (two brokers one above the other: the text above them, both headshots and the gaps between, which grow
    // with the headshot). The designed size is always allowed.
    if ($anyHead && !$flush) {
        $air = max(4, round($H * .07));
        $tall = $B['mode'] === 'bottom' ? $H - 14 - $air : $H - 2 * $air;
        $hd = min($hd, max((int)$B['ag'][0], (int)$tall));
        $cap2 = !empty($B['ag2_row']) ? $tall : ($lb > 0 ? ($tall - $lb * 1.4) / 2.27 : $tall / 2.13);
        $hd2 = min($hd2, max((int)$B['ag2'][0], (int)floor($cap2)));
    }
    // The names as large as she set them for this size (ads_name_scale()), but a larger one never taller than the ad has room for.
    $nameBase = (float)($two ? $nm2 : $nm);
    $nameSize = round($nameBase * ($kind === 'agent' ? ads_name_scale($ad) : 1), 1);
    if ($nameSize > $nameBase) {
        $airN = max(4, round($H * .07)); $tallN = $B['mode'] === 'bottom' ? $H - 14 - $airN : $H - 2 * $airN;
        if ($two && $flushCfg) $capN = ($H - 7) / 2 / 1.1;                                                   // two lines, name and phone on each
        elseif ($two && !empty($B['ag2_row'])) $capN = ($tallN - $tl2 * 1.55) / 1.08;                        // side by side: a name over its phone
        elseif ($two) $capN = (($tallN - ($lb > 0 ? $lb * 1.4 + $hd2 * .14 : 0) - $hd2 * .13) / 2 - $tl2 * 1.55) / 1.08;   // one above the other
        else $capN = ($tallN - ($lb > 0 ? $lb * 1.85 : 0) - $tl * 1.8 - ($st > 0 ? $st * 1.7 : 0)) / 1.08;
        $nameSize = round(max($nameBase, min($nameSize, $capN)), 1);
    }
    foreach ($agents as $a) {
        $n = mb_strlen((string)($a['name'] ?? ''));
        if ($two && $flushCfg) $n += 1 + (int)round(mb_strlen($tel($a)) * 1.15);   // name and phone share a line
        $nameSize = min($nameSize, ads_fit($nameSize, $n, (float)($two ? $room2 : $room), ($two && $flushCfg) ? .5 : $per, .7));
    }
    $agHtml = '';
    if ($kind === 'agent') {
        $one = function (array $a, bool $extra, bool $img) use ($hsrc, $tel, $e, $lb, $st, $two, $flushCfg, $pb): string {
            $inline = $two && $flushCfg;
            return (($img && $hsrc($a) !== '') ? '<img class="hd" src="' . $e($hsrc($a)) . '" alt="">' : '') . '<div>' . (($extra && $lb > 0) ? '<p class="lbl">' . $e($pb['label']) . '</p>' : '')
                 . '<p class="nm">' . $e((string)($a['name'] ?? '')) . ($inline && $tel($a) !== '' ? '<span class="tl">' . $e($tel($a)) . '</span>' : '') . '</p>'
                 . (!$inline && $tel($a) !== '' ? '<p class="tl">' . $e($tel($a)) . '</p>' : '') . (($extra && $st > 0) ? '<p class="st">' . $e($pb['site']) . '</p>' : '') . '</div>';
        };
        if (!$two) $agHtml = '<div class="ag">' . $one($agents[0] ?? [], true, true) . '</div>';
        elseif ($flushCfg) {   // the two headshots side by side at the ad's full height, then a line each
            $agHtml = '<div class="ag two">';
            foreach ($agents as $a) if ($hsrc($a) !== '') $agHtml .= '<img class="hd" src="' . $e($hsrc($a)) . '" alt="">';
            $agHtml .= '<div class="rows">';
            foreach ($agents as $a) $agHtml .= '<div class="row">' . $one($a, false, false) . '</div>';
            $agHtml .= '</div></div>';
        } else {
            $agHtml = '<div class="ag two">' . (($lb > 0 && empty($B['ag2_row'])) ? '<p class="lbl">' . $e($pb['label']) . '</p>' : '');
            foreach ($agents as $a) $agHtml .= '<div class="row">' . $one($a, false, true) . '</div>';
            $agHtml .= '</div>';
        }
    }

    // The scrims: the one behind the words runs right from the left edge (up from the bottom on the rectangle); a small
    // one in the logo's corner where the first has already cleared.
    // Its size and strength are the ad's (Nikki, 2026-11-28: "allow for me to adjust the size and strength of the gradient"):
    // `scrim_size` moves every stop along the fade (100 = as designed, 50 = it clears in half the distance), `scrim_strength`
    // multiplies its darkness (100 = as designed, 0 = no gradient at all). The logo's own keeps its reach and takes the strength.
    $gs = max(40, min(160, (int)($ad['scrim_size'] ?? 100))) / 100;
    $gk = max(0, min(150, (int)($ad['scrim_strength'] ?? 100))) / 100;
    $op = fn(float $o) => round(min(1, $o * $gk), 3);
    $stops = implode(',', array_map(fn($s) => "rgba({$ink}," . $op($s[0]) . ') ' . round($s[1] * $gs, 1) . '%', $B['scrim']));
    // The logo is this layout's own, or where Classic keeps its (`_logo`, from ads_render_frame(), for a slide Classic hands over).
    [$lpos, $lr, $lv, $lh] = $ad['_logo'] ?? $B['logo'];
    // An image-only slide (Nikki, 2026-11-29: "just image slides with no text (but logo)"): no text, so no gradient
    // behind it; the logo keeps the small shade in its corner.
    $layers = $kind === 'image' ? [] : ['linear-gradient(' . ($B['mode'] === 'bottom' ? 'to top' : 'to right') . ',' . $stops . ')'];
    $showLogo = (bool)($f['logo'] ?? true);   // a slide can go without the logo (2026-11-29), and then without its shade
    if ($B['lscrim'] && $showLogo) $layers[] = 'linear-gradient(' . (['tr' => 'to bottom left', 'mr' => 'to left'][$lpos] ?? 'to top left') . ",rgba({$ink}," . $op($B['lscrim'][1]) . ") 0%,rgba({$ink},0) {$B['lscrim'][2]}%)";
    $scrim = $layers ? implode(',', $layers) : 'none';
    $logoCss = match ($lpos) { 'tr' => "right:{$lr}px;top:{$lv}px", 'mr' => "right:{$lr}px;top:50%;transform:translateY(-50%)", default => "right:{$lr}px;bottom:{$lv}px" };
    $place = $B['mode'] === 'bottom' ? "left:{$B['left']}px;bottom:14px" : "left:{$B['left']}px;top:50%;transform:translateY(-50%)";
    $hdNow = $two ? $hd2 : $hd; $tlNow = $two ? $tl2 : $tl;
    // Lining figures: Cormorant's own numerals are old-style (a 0 the height of an o), which reads badly in an address or a
    // price at these sizes.
    $serif = "font-family:'Cormorant Garamond',Georgia,serif;font-variant-numeric:lining-nums;font-feature-settings:'lnum' 1";
    $soft = '#d6dee8';

    $css = "html,body{margin:0;padding:0;width:{$W}px;height:{$H}px;overflow:hidden;background:{$pal['panel']}}\n" . social_font_css($base, $export) . "\n"
         . ".ad{position:relative;width:{$W}px;height:{$H}px;overflow:hidden;font-family:'Jost','Helvetica Neue',Helvetica,Arial,sans-serif;color:#fff;-webkit-font-smoothing:antialiased}"
         . "p,h1{margin:0}.ph{position:absolute;left:0;top:0;width:{$W}px;height:{$H}px;overflow:hidden;background:{$pal['photo_bg']}}"
         . ".scrim{position:absolute;left:0;top:0;right:0;bottom:0;background:{$scrim}}"
         . ".w{position:absolute;{$place};width:{$tw}px}"
         . ".h{{$serif};font-weight:{$hWeight};font-size:{$hs}px;line-height:" . ($hSize >= 30 ? 1.04 : 1.07) . ";text-wrap:balance}"
         . ($rule ? ".rule{width:{$rule[0]}px;height:1px;background:{$pal['accent']};margin:{$rule[1]}px 0 {$rule[2]}px}" : '')
         . ".c,.p{font-weight:500;text-transform:uppercase;letter-spacing:{$ls}em;line-height:1.5;white-space:nowrap}"
         . ".c{font-size:{$cs}px;color:{$soft}}.p{font-size:" . round($cs + max(1, $cSize * .17), 1) . "px}"
         . ($rule ? '' : ".h+.c,.h+.p{margin-top:{$B['gap']}px}") . ".c+.c,.c+.p{margin-top:{$B['gap2']}px}"
         . ".logo{position:absolute;{$logoCss};height:{$lh}px}"
         // Presented by.
         . ".ag{position:absolute;{$place};display:flex;align-items:center;gap:{$gap}px}"
         . ".hd{flex:none;display:block;width:{$hdNow}px;height:{$hdNow}px;object-fit:cover;object-position:50% 18%}"
         . ".lbl{font-size:{$lb}px;font-weight:500;letter-spacing:.2em;text-transform:uppercase;color:{$soft};line-height:1.4;margin-bottom:" . round($lb * .45) . "px;white-space:nowrap}"
         . ".nm{{$serif};font-weight:{$hWeight};font-size:{$nameSize}px;line-height:1.08;white-space:nowrap}"
         . ".tl{font-size:{$tlNow}px;font-weight:500;letter-spacing:.14em;line-height:1.35;margin-top:" . round($tlNow * ($two ? .2 : .45)) . "px;white-space:nowrap}"
         . ".st{font-size:{$st}px;font-weight:500;letter-spacing:.2em;color:{$soft};line-height:1.4;margin-top:" . round($st * .3) . "px}";
    if ($two && $flushCfg) {
        $css .= ".ag{left:0;gap:0}.rows{margin-left:{$gap}px}.row+.row{margin-top:3px}"
              . ".nm{font-family:inherit;font-weight:500;font-size:{$nameSize}px}.nm .tl{display:inline;margin:0 0 0 .5em;font-size:{$nameSize}px;font-weight:400;letter-spacing:.02em;color:{$soft}}";
    } elseif ($two && !empty($B['ag2_row'])) {
        $css .= ".ag{gap:" . round($gap * 1.9) . "px}.row{display:flex;align-items:center;gap:" . round($gap * .75) . "px}";
    } elseif ($two) {
        $css .= ".ag{display:block}.ag .lbl{margin-bottom:" . round($hd2 * .14) . "px}.row{display:flex;align-items:center;gap:" . round($gap * .7) . "px;margin-top:" . round($hd2 * .13) . "px}.row:first-of-type{margin-top:0}";
    } elseif ($flush) {
        $css .= ".ag{left:0}";
    }

    return "<!DOCTYPE html>\n<html><head><meta charset=\"utf-8\"><title>Ad</title><style>{$css}</style></head><body><div class=\"ad\">"
         . '<div class="ph">' . $photo . '</div><div class="scrim"></div>'
         . ($kind === 'agent' ? $agHtml : ($kind === 'image' ? '' : '<div class="w">' . $wordsHtml . '</div>'))
         . ($showLogo ? '<img class="logo" src="' . $e($logo) . '" alt="">' : '') . '</div></body></html>';
}

/**
 * Presented by with no photo (Nikki, 2026-11-29: "if there are two brokers,
 * the headshot etc are way too small as-is. Without a photo they can be
 * spaced horizontally not vertically"): the slate ground across the whole ad
 * and the brokers side by side, far larger than beside a photo. One design
 * for both layouts; the type is the layout's own (serif in Full Bleed, sans
 * in Classic). Per size: `mode` row (headshot, then name and phone beside
 * it), cols (headshot above them, the rectangle) or flush (the headshots at
 * the ad's full height, the smallest size); `head`, the gap beside it and
 * `between` two brokers; `name` [serif, sans]; `tel`; `lbl` and `site` (0 =
 * this size carries none).
 */
function ads_presenter_sizes(): array {
    return [
        '970x250'  => ['mode' => 'row',   'left' => 44, 'head' => 128, 'gap' => 20, 'between' => 44, 'name' => [34, 29],   'tel' => 14,   'lbl' => 11,  'site' => 11],
        '300x250'  => ['mode' => 'cols',  'left' => 14, 'head' => 92,  'gap' => 9,  'between' => 12, 'name' => [19, 16],   'tel' => 9.5,  'lbl' => 8.5, 'site' => 8.5],
        '728x90'   => ['mode' => 'row',   'left' => 22, 'head' => 68,  'gap' => 12, 'between' => 26, 'name' => [22, 18],   'tel' => 10.5, 'lbl' => 0,   'site' => 0],
        '970x90'   => ['mode' => 'row',   'left' => 26, 'head' => 68,  'gap' => 14, 'between' => 40, 'name' => [25, 20],   'tel' => 11,   'lbl' => 0,   'site' => 0],
        '320x100'  => ['mode' => 'row',   'left' => 10, 'head' => 38,  'gap' => 6,  'between' => 10, 'name' => [14, 12],   'tel' => 8.5,  'lbl' => 0,   'site' => 0],
        '320x50'   => ['mode' => 'flush', 'left' => 9,  'head' => 50,  'gap' => 9,  'between' => 0,  'name' => [15, 13],   'tel' => 12,   'lbl' => 0,   'site' => 0],
        '1920x400' => ['mode' => 'row',   'left' => 64, 'head' => 212, 'gap' => 34, 'between' => 80, 'name' => [58, 48],   'tel' => 24,   'lbl' => 17,  'site' => 17],
    ];
}

/** The Presented by slide with no photo, as a complete HTML document (see ads_presenter_sizes()). */
function ads_render_presenters(array $ad, int $i, ?string $base = null, bool $export = false): string {
    $base = rtrim($base ?? (defined('SITE_URL') ? SITE_URL : ''), '/');
    $e    = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $size = (string)$ad['size'];
    $S = ads_size($size); $W = $S['w']; $H = $S['h'];
    $P = ads_presenter_sizes()[$size] ?? ads_presenter_sizes()['970x250'];
    $B = ads_bleed_sizes()[$size] ?? ads_bleed_sizes()['970x250'];
    $serif = ads_style_for($ad) !== 'classic';
    $c = ads_palette($base);
    $ink = $serif ? '#fff' : $c['text']; $soft = $serif ? '#d6dee8' : $c['accent'];
    $agents = array_slice(array_values(array_filter((array)($ad['agents'] ?? []))), 0, 2);
    $pb = (array)($ad['pb'] ?? []) + ['label' => 'Presented by', 'site' => 'monthaus.com', 'heads' => true, 'head_scale' => 1.0];
    if (empty($pb['heads'])) foreach ($agents as &$ag0) { $ag0['headshot_url'] = ''; $ag0['headshot_file'] = null; } unset($ag0);
    $hsrc = fn(array $a) => ($export && !empty($a['headshot_file'])) ? 'file://' . $a['headshot_file'] : (string)($a['headshot_url'] ?? '');
    $tel  = fn(array $a) => trim((string)($a['phone'] ?? '')) !== '' ? ads_phone_text((string)$a['phone']) : '';
    $n = max(1, count($agents)); $two = $n >= 2;
    $heads = count(array_filter($agents, fn($a) => $hsrc($a) !== ''));
    $hk = max(.5, min(1.4, (float)$pb['head_scale']));

    // The ground: the slate, the ghosted texture and the veil, as Classic's panel; the logo where the layout keeps it.
    [$texUrl, $texCss] = ads_texture($ad, $base, $export);
    $pn = $ad['_panel'] ?? null;   // Classic: the panel's own box, where every other slide has the picture
    // Where that box stops short of the ad's edge (a photo is there on the other slides), the picture fades into the slate
    // instead of ending in a line: to the right on the sizes with a photo either side, downward on the rectangle.
    $fade = [];
    if ($pn && $pn[0] + $pn[2] < $W - 1) $fade[] = "linear-gradient(to right,rgba({$c['panel_rgb']},0) 55%,rgba({$c['panel_rgb']},1) 100%)";
    elseif ($pn && $pn[1] + $pn[3] < $H - 1) $fade[] = "linear-gradient(to bottom,rgba({$c['panel_rgb']},0) 45%,rgba({$c['panel_rgb']},1) 100%)";
    // And at the box's left, where the brokers' plain slate begins: seamless as designed (the veil is solid there), so
    // it only matters once she has thinned the veil.
    if ($pn && $pn[0] > 0 && (int)($ad['veil_strength'] ?? 100) < 100) $fade[] = "linear-gradient(to right,rgba({$c['panel_rgb']},1) 0%,rgba({$c['panel_rgb']},0) 22%)";
    $fade = implode(',', $fade);
    $logoFile = realpath(__DIR__ . '/../assets/images/MH_vert-stack_white.svg');
    $logo = ($export && $logoFile) ? 'file://' . $logoFile : $base . '/assets/images/MH_vert-stack_white.svg';
    [$lpos, $lr, $lv, $lh] = $ad['_logo'] ?? $B['logo'];
    $logoW = $lh * 1.328;
    $logoCss = match ($lpos) { 'tr' => "right:{$lr}px;top:{$lv}px", 'mr' => "right:{$lr}px;top:50%;transform:translateY(-50%)", default => "right:{$lr}px;bottom:{$lv}px" };

    // The sizes: the headshot as her slider sets it, but never past the ad's height less a little air and what sits
    // above and below it; the name and the phone fitted to the room each broker has.
    $lb = $pb['label'] !== '' ? (float)$P['lbl'] : 0; $st = $pb['site'] !== '' ? (float)$P['site'] : 0;
    $lblH = $lb > 0 ? $lb * 1.4 + round($lb * .9) : 0; $stH = $st > 0 ? $st * 1.4 + round($st * .8) : 0;
    $nameBase = (float)$P['name'][$serif ? 0 : 1]; $tl = (float)$P['tel'];
    if ($P['mode'] === 'flush' && $two) { $nameBase = 10.5; $tl = 10.5; }   // the smallest size, two brokers: name and phone on one line each
    // The names as large as she set them for this size (ads_name_scale()), but a larger one never taller than the ad has room for.
    $nameSize = round($nameBase * ads_name_scale($ad), 1);
    if ($nameSize > $nameBase) {
        $airN = max(4, round($H * .07));
        $capN = match ($P['mode']) {
            'flush' => $two ? ($H - 7) / 2 / 1.1 : ($H - 4 - $tl * 1.75) / 1.1,
            'cols'  => ($H - (($ad['_logo'] ?? $B['logo'])[0] === 'tr' ? ($ad['_logo'] ?? $B['logo'])[2] + ($ad['_logo'] ?? $B['logo'])[3] + 4 : 8) - 8 - $lblH - $stH - $P['head'] - $P['gap'] - $tl * 1.75) / 1.12,
            default => ($H - 2 * $airN - $lblH - $stH - $tl * 1.75) / 1.1,
        };
        $nameSize = round(max($nameBase, min($nameSize, $capN)), 1);
    }
    $per = $serif ? .445 : .435;   // a name's width in em a character, measured on the marquee (.43 serif, .42 sans) with a little to spare
    $weight = $serif ? (int)$B['h'][1] : (int)$S['hl']['weight'];   // the names are the weight of the layout's headline (Classic: ads_sizes()'s `hl`), 2026-11-29
    $telW = 500;
    if (!$serif && ads_is_small($S)) { $telW = 600; if ($P['mode'] !== 'flush') $tl = $tl <= 10.5 && $tl > 10 ? 11.0 : $tl + 1; }   // and the phone 600, a pixel larger
    $air = max(4, round($H * .07));
    $mode = $P['mode']; $top = 0; $colW = 0;
    if ($mode === 'flush') {
        $hd = $H;
        $room = $W - $heads * $H - $P['gap'] - ($lr + $logoW + 8) - ($heads ? 0 : $P['left']);
    } elseif ($mode === 'cols') {
        $top = $lpos === 'tr' ? $lv + $lh + 4 : 8;
        $colW = ($W - 2 * $P['left'] - ($n - 1) * $P['between']) / $n;
        $room = $colW;
        $under = $P['gap'] + $nameSize * 1.12 + $tl * 1.75;
        $hd = $heads ? (int)min(round($P['head'] * $hk), max($P['head'], floor($H - $top - 8 - $lblH - $stH - $under))) : 0;
    } else {
        $hd = $heads ? (int)min(round($P['head'] * $hk), max($P['head'], floor($H - 2 * $air - $lblH - $stH))) : 0;
        $avail = $W - $P['left'] - ($lr + $logoW + 16);
        $roomFor = fn(int $hd) => ($avail - ($n - 1) * $P['between']) / $n - ($hd > 0 ? $hd + $P['gap'] : 0);
        // A larger headshot never squeezes the longest name below four fifths of its size. And a name she has set larger
        // comes first: the headshot gives way for it, down to three quarters of its designed size.
        $big = $nameSize > $nameBase;
        $need = max(array_map(fn($a) => mb_strlen((string)($a['name'] ?? '')), $agents ?: [[]])) * $nameSize * $per * ($big ? 1 : .8);
        $floor = $big ? (int)round($P['head'] * .75) : (int)$P['head'];
        while ($hd > $floor && $roomFor($hd) < $need) $hd -= 2;
        $room = $roomFor($hd);
    }
    $room = max(24, $room);
    $inline = $mode === 'flush' && $two;   // the smallest size, two brokers: name and phone on one line each
    $telN = 0;
    foreach ($agents as $a) {
        $chars = mb_strlen((string)($a['name'] ?? ''));
        if ($inline) $chars += 1 + (int)round(mb_strlen($tel($a)) * 1.15);
        $nameSize = min($nameSize, ads_fit($nameSize, $chars, (float)$room, $inline ? .5 : $per, .66));
        $telN = max($telN, mb_strlen($tel($a)));
    }
    if (!$inline) $tl = ads_fit($tl, $telN, (float)$room, .69, .8);

    $one = function (array $a, bool $img) use ($hsrc, $tel, $e, $inline): string {
        return (($img && $hsrc($a) !== '') ? '<img class="hd" src="' . $e($hsrc($a)) . '" alt="">' : '') . '<div class="t">'
             . '<p class="nm">' . $e((string)($a['name'] ?? '')) . ($inline && $tel($a) !== '' ? '<span class="tl">' . $e($tel($a)) . '</span>' : '') . '</p>'
             . (!$inline && $tel($a) !== '' ? '<p class="tl">' . $e($tel($a)) . '</p>' : '') . '</div>';
    };
    $html = '<div class="pb">';
    if ($mode === 'flush') {
        foreach ($agents as $a) if ($hsrc($a) !== '') $html .= '<img class="hd" src="' . $e($hsrc($a)) . '" alt="">';
        $html .= '<div class="rows">';
        foreach ($agents as $a) $html .= '<div class="b">' . $one($a, false) . '</div>';
        $html .= '</div>';
    } else {
        $html .= ($lb > 0 ? '<p class="lbl">' . $e($pb['label']) . '</p>' : '') . '<div class="row">';
        foreach ($agents as $a) $html .= '<div class="b">' . $one($a, true) . '</div>';
        $html .= '</div>' . ($st > 0 ? '<p class="st">' . $e($pb['site']) . '</p>' : '');
    }
    $html .= '</div>';

    $nameFont = $serif ? "font-family:'Cormorant Garamond',Georgia,serif;font-variant-numeric:lining-nums;font-feature-settings:'lnum' 1;" : '';
    $css = "html,body{margin:0;padding:0;width:{$W}px;height:{$H}px;overflow:hidden;background:{$c['panel']}}\n" . social_font_css($base, $export) . "\n"
         . ".ad{position:relative;width:{$W}px;height:{$H}px;overflow:hidden;background:{$c['panel']};font-family:'Jost','Helvetica Neue',Helvetica,Arial,sans-serif;color:{$ink};-webkit-font-smoothing:antialiased}"
         . "p{margin:0}"
         // The picture: across the whole ad, or (Classic) in the panel's box, so it neither moves nor changes scale from
         // slide to slide; outside it the plain slate.
         . ".pn{position:absolute;overflow:hidden;" . ($pn ? "left:{$pn[0]}px;top:{$pn[1]}px;width:{$pn[2]}px;height:{$pn[3]}px" : 'left:0;top:0;right:0;bottom:0') . "}"
         . ".tex{position:absolute;left:0;top:0;{$texCss};filter:grayscale(1) brightness(.78) contrast(1.05);opacity:.34}"
         . ".veil{position:absolute;left:0;top:0;right:0;bottom:0;background:" . ads_veil($ad, $c['panel_rgb']) . "}"
         . ".logo{position:absolute;{$logoCss};height:{$lh}px}"
         . ".hd{flex:none;display:block;width:{$hd}px;height:{$hd}px;object-fit:cover;object-position:50% 18%;background:{$c['photo_bg']}}"
         . ".lbl{font-size:{$lb}px;font-weight:500;letter-spacing:.2em;text-transform:uppercase;color:{$soft};line-height:1.4;margin-bottom:" . round($lb * .9) . "px;white-space:nowrap}"
         . ".nm{{$nameFont}font-weight:{$weight};font-size:{$nameSize}px;line-height:1.1;white-space:nowrap}"
         . ".tl{font-size:{$tl}px;font-weight:{$telW};letter-spacing:.14em;line-height:1.35;margin-top:" . round($tl * .4) . "px;white-space:nowrap}"
         . ".st{font-size:{$st}px;font-weight:500;letter-spacing:.2em;color:{$soft};line-height:1.4;margin-top:" . round($st * .8) . "px}";
    if ($mode === 'flush') {
        $css .= ".pb{position:absolute;left:0;top:0;height:{$H}px;display:flex;align-items:center}.rows{margin-left:" . ($heads ? $P['gap'] : $P['left']) . "px}.b+.b{margin-top:3px}"
              . ($inline ? ".nm{font-family:inherit;font-weight:500}.nm .tl{display:inline;margin:0 0 0 .5em;font-size:{$nameSize}px;font-weight:400;letter-spacing:.02em;color:{$soft}}" : '');
    } elseif ($mode === 'cols') {
        $css .= ".pb{position:absolute;left:0;right:0;top:{$top}px;bottom:8px;display:flex;flex-direction:column;align-items:center;justify-content:center}"
              . ".row{display:flex;justify-content:center;gap:{$P['between']}px}"
              . ".b{width:{$colW}px;display:flex;flex-direction:column;align-items:center;text-align:center;gap:{$P['gap']}px}";
    } else {
        $css .= ".pb{position:absolute;left:{$P['left']}px;top:50%;transform:translateY(-50%)}"
              . ".row{display:flex;align-items:center;gap:{$P['between']}px}"
              . ".b{display:flex;align-items:center;gap:{$P['gap']}px}";
    }

    return "<!DOCTYPE html>\n<html><head><meta charset=\"utf-8\"><title>Ad</title><style>{$css}</style></head><body><div class=\"ad\">"
         . '<div class="pn">' . ($texUrl !== '' ? '<img class="tex" src="' . $e($texUrl) . '" alt="">' : '') . '<div class="veil"></div>'
         . ($fade !== '' ? '<div class="veil" style="background:' . $fade . '"></div>' : '') . '</div>'
         . $html . ((($ad['frames'][$i] ?? [])['logo'] ?? true) ? '<img class="logo" src="' . $e($logo) . '" alt="">' : '') . '</div></body></html>';
}
