<?php
/**
 * inc/brochure_render.php — the MULTI-PAGE BROCHURE as HTML (Nikki,
 * 2026-12-12, after her 12 Elkstone brochure): landscape Letter pages
 * (792 x 612 pt), each one of nine fixed page designs, in the order the
 * agent put them. Standalone (no portal.php, no database), as
 * inc/flyer_render.php is: the same document is the live preview and what
 * headless Chromium prints (brochure_render(..., true)).
 *
 * Every page keeps half an inch of white on all four sides (Nikki,
 * 2026-12-12: "letter-sized with white margin", no trimming, room for a
 * spiral binding), so a "full-page" photo fills the 720 x 540 pt inside it.
 *
 * The designs (brochure_designs(): key => name, photos, text boxes):
 *   cover    one photo, the area, the address and a tagline over its foot,
 *            the Mont Haus logo in white
 *   intro    a short paragraph, the three figures, the price
 *   photo    one photo with a small label in a corner
 *   feature  a large photo, then a second photo beside a heading and text
 *            (with neither typed: a pale hint in the preview, and in the PDF
 *            the second photo takes the whole row, so nothing prints empty)
 *   two      two photos stacked
 *   three    a large photo, then two photos side by side
 *   four     four photos, two over two
 *   details  a heading, up to four short lists, three photos along the foot
 *   closing  one photo over a strip: the address and price, the agent, the
 *            logo and the QR code
 * Every page but the cover and the closing carries a thin footer: the firm
 * and the agent. A page with no photo picked shows a pale panel in its place.
 *
 * Captions (Nikki, 2026-12-12: "little captions on the lower corner of every
 * photo (optional)"): a design's `caps` lists, per photo box, the text key
 * that is that photo's caption. It is drawn small and white in the photo's
 * lower corner over a soft shade; blank = nothing. The cover has none: its
 * title sits there. The form shows each caption box under its photo.
 *
 * A photo's view (Nikki, 2026-12-12: "zoom and drag to move"): each photo
 * may carry `pos` = [x, y, zoom]: x and y are 0 to 100 (which part of the
 * photo sits in the box, 50 = the middle), zoom 1 to 3. It is drawn as
 * object-position plus a scale about that same point, so every x and y is
 * a view inside the photo and never shows an empty edge. The form's Adjust
 * box draws the photo the same way. Each box carries data-ph (its number
 * on the page), which the form reads to learn the box's shape.
 */
require_once __DIR__ . '/flyer_render.php';

const BROCHURE_W = 792;   // pt, landscape Letter
const BROCHURE_H = 612;
const BROCHURE_MAX_PAGES = 16;
const BROCHURE_BACK_ROOM = [1400, 2000];   // the Back page's description: the characters that fit at 10 pt beside the lists, with photos and without (measured)

/** design => ['name', 'photos' (how many), 'caps' => [the caption's text key per photo box], 'text' => [key => [label, max characters, rows (1 = a single box)]]]. */
function brochure_designs(): array {
    $col = fn(int $n) => ["c{$n}h" => ["List {$n} heading", 30, 1], "c{$n}" => ["List {$n}, one item on each row", 300, 5]];
    $cap = ['Caption', 60, 1];
    return [
        'cover'   => ['name' => 'Cover', 'photos' => 1, 'text' => ['eyebrow' => ['Small text above', 60, 1], 'title' => ['Title', 60, 1], 'tagline' => ['Tagline', 90, 1]]],
        'intro'   => ['name' => 'Introduction', 'photos' => 0, 'text' => ['eyebrow' => ['Small text above', 60, 1], 'text' => ['Text', 1500, 7],
                      'beds' => ['Bedrooms', 12, 1], 'baths' => ['Baths', 12, 1], 'sqft' => ['Sq ft', 12, 1], 'price' => ['Price', 40, 1], 'note' => ['Small text under the price', 60, 1]]],
        'photo'   => ['name' => 'Full-Page Photo', 'photos' => 1, 'caps' => ['label'], 'text' => ['label' => $cap]],
        'feature' => ['name' => 'Photo with Text', 'photos' => 2, 'caps' => ['cap1', 'cap2'], 'text' => ['label' => ['Heading', 60, 1], 'text' => ['Text', 400, 4], 'cap1' => $cap, 'cap2' => $cap]],
        'two'     => ['name' => 'Two Photos', 'photos' => 2, 'caps' => ['label1', 'label2'], 'text' => ['label1' => $cap, 'label2' => $cap]],
        'three'   => ['name' => 'Three Photos', 'photos' => 3, 'caps' => ['cap1', 'cap2', 'cap3'], 'text' => ['cap1' => $cap, 'cap2' => $cap, 'cap3' => $cap]],
        'four'    => ['name' => 'Four Photos', 'photos' => 4, 'caps' => ['cap1', 'cap2', 'cap3', 'cap4'], 'text' => ['cap1' => $cap, 'cap2' => $cap, 'cap3' => $cap, 'cap4' => $cap]],
        'details' => ['name' => 'Details', 'photos' => 3, 'caps' => ['cap1', 'cap2', 'cap3'], 'text' => ['title' => ['Heading', 40, 1], 'sub' => ['Small text beside it', 90, 1]] + $col(1) + $col(2) + $col(3) + $col(4) + ['cap1' => $cap, 'cap2' => $cap, 'cap3' => $cap]],
        // The back of the Listing Leave-Behind (inc/brochure.php): the Details page, the description and the Closing page's strip on one side. `only`: not offered in the Multi-Page Brochure.
        'back'    => ['name' => 'Back', 'only' => 'leave', 'photos' => 3, 'caps' => ['cap1', 'cap2', 'cap3'], 'text' => ['title' => ['Heading', 40, 1], 'sub' => ['Small text beside it', 90, 1], 'desc' => ['Description', 3500, 9]]
                      + $col(1) + $col(2) + $col(3) + $col(4) + ['addr' => ['Address', 60, 1], 'place' => ['Small text under it', 90, 1], 'price' => ['Price', 40, 1], 'cap1' => $cap, 'cap2' => $cap, 'cap3' => $cap]],
        'closing' => ['name' => 'Closing Page', 'photos' => 1, 'caps' => ['cap1'], 'text' => ['title' => ['Title', 60, 1], 'sub' => ['Small text under it', 90, 1], 'price' => ['Price', 40, 1], 'cap1' => $cap]],
    ];
}

/**
 * $b: ['pages' => [['type', 'photos' => [['url', 'file', 'pos' => [x, y, zoom] | null, 'slot'] | null, ...], 't' => [key => text]], ...],
 *      'agent' => ['name', 'phone', 'email'], 'qr_svg' => string]
 */
function brochure_render(array $b, ?string $base = null, bool $export = false): string {
    $base = rtrim($base ?? (defined('SITE_URL') ? SITE_URL : ''), '/');
    $e    = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $W = BROCHURE_W; $H = BROCHURE_H;
    $fontUrl = function (string $file) use ($base, $export): string {
        $disk = __DIR__ . '/../assets/fonts/mh/' . $file;
        if ($export && is_file($disk)) return 'data:font/woff2;base64,' . base64_encode((string)file_get_contents($disk));
        return $base . '/assets/fonts/mh/' . $file;
    };
    $fJost = $fontUrl('Jost-normal.woff2');
    $fCorm = $fontUrl('CormorantGaramond-normal.woff2');
    $logoB = $base . '/assets/images/MH_vert-stack_black.svg';
    $logoW = $base . '/assets/images/MH_vert-stack_white.svg';
    $mark  = $base . '/assets/images/triangle_mark-black.svg';

    $css = <<<CSS
@page{size:{$W}pt {$H}pt;margin:0}
@font-face{font-family:'Jost';font-style:normal;font-weight:100 900;src:url({$fJost}) format('woff2')}
@font-face{font-family:'Cormorant Garamond';font-style:normal;font-weight:300 700;src:url({$fCorm}) format('woff2')}
*{box-sizing:border-box}
html,body{margin:0;padding:0}
body{width:{$W}pt;background:#fff;color:#231F20;font-family:'Jost','Helvetica Neue',Arial,sans-serif;-webkit-font-smoothing:antialiased;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.page{width:{$W}pt;height:{$H}pt;overflow:hidden;background:#fff;padding:36pt;display:flex;flex-direction:column;break-after:page}
.page:last-child{break-after:auto}
body.screen{background:#c9d0d9}
body.screen .page + .page{margin-top:18pt}
.serif{font-family:'Cormorant Garamond',Georgia,serif}
.caps{font-size:7.5pt;font-weight:500;letter-spacing:.24em;text-transform:uppercase}
.ph{position:relative;min-height:0;min-width:0;overflow:hidden;background:#e4e7ec}
.ph img{display:block;width:100%;height:100%;object-fit:cover}
.fill{flex:1 1 0}
.lab{position:absolute;bottom:14pt;color:#fff;text-shadow:0 0 6pt rgba(0,0,0,.55)}
.lab.l{left:16pt}.lab.r{right:16pt}
.ph.shade::after{content:'';position:absolute;left:0;right:0;bottom:0;height:22%;background:linear-gradient(to top,rgba(20,24,30,.45),rgba(20,24,30,0))}
.ph.shade .lab{z-index:1}
.run{flex:none;display:flex;justify-content:space-between;align-items:center;margin-top:10pt;font-size:6.5pt;font-weight:500;letter-spacing:.22em;text-transform:uppercase;color:#5d6675}

.cover .ph::after{content:'';position:absolute;left:0;right:0;bottom:0;height:62%;background:linear-gradient(to top,rgba(16,20,26,.86),rgba(16,20,26,.5) 45%,rgba(16,20,26,0))}
.cover .over{position:absolute;left:30pt;right:30pt;bottom:30pt;z-index:1;color:#fff;display:flex;align-items:flex-end;justify-content:space-between;gap:24pt}
.cover .over .w{min-width:0}
.cover h1{font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:40pt;line-height:1.05;margin:9pt 0 0}
.cover .rule{width:26pt;height:.75pt;background:rgba(255,255,255,.7);margin:13pt 0 10pt}
.cover .tag{font-family:'Cormorant Garamond',Georgia,serif;font-style:italic;font-size:15pt}
.cover .logo{height:62pt;width:auto;flex:none}

.intro .mid{flex:1 1 0;min-height:0;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center}
.intro .text{font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;line-height:1.55;max-width:520pt;margin:18pt 0 0;white-space:pre-line}
.intro .stats{display:flex;justify-content:center;gap:0;margin-top:26pt;border-top:.75pt solid #aab1bd;border-bottom:.75pt solid #aab1bd;padding:13pt 0;width:440pt}
.intro .stats div{flex:1}
.intro .stats b{display:block;font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:22pt;line-height:1.1}
.intro .stats span{display:block;font-size:6.5pt;font-weight:500;letter-spacing:.22em;text-transform:uppercase;margin-top:5pt;color:#5d6675}
.intro .offer{margin-top:22pt}
.intro .offer b{display:block;font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:24pt;line-height:1.1}
.intro .offer span{display:block;font-size:6.5pt;font-weight:500;letter-spacing:.22em;text-transform:uppercase;margin-top:6pt;color:#5d6675}

.feature .big,.three .big{flex:1.75 1 0}
.feature .row,.three .row{flex:1 1 0;min-height:0;display:flex;gap:10pt;margin-top:10pt}
.three .row .ph{flex:1 1 0}
.four .grid{flex:1 1 0;min-height:0;display:grid;grid-template-columns:1fr 1fr;grid-template-rows:1fr 1fr;gap:10pt}
.feature .row .ph{flex:1.9 1 0}
.feature .tx.hint .caps,.feature .tx.hint p{color:#a3abb8}
.feature .row .tx{flex:1 1 0;min-width:0;background:#f3f4f7;padding:0 22pt;display:flex;flex-direction:column;justify-content:center}
.feature .tx p{font-size:9.5pt;font-weight:300;line-height:1.55;margin:9pt 0 0;white-space:pre-line;color:#3b424d}

.two .ph + .ph{margin-top:10pt}

.details .top,.back .top{flex:none;display:flex;justify-content:space-between;align-items:baseline;gap:24pt;border-bottom:.75pt solid #aab1bd;padding-bottom:12pt}
.details h2,.back .top h2{font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:28pt;line-height:1;margin:0;white-space:nowrap}
.details .top span,.back .top span{text-align:right;min-width:0}
.details .cols{flex:1 1 0;min-height:0;overflow:hidden;display:grid;gap:22pt;padding-top:20pt}
.details .cols h3,.back .cols h3{font-size:7.5pt;font-weight:500;letter-spacing:.22em;text-transform:uppercase;margin:0 0 11pt;color:#5d6675}
.details .cols p{font-size:11pt;font-weight:300;line-height:1.3;margin:0 0 8pt}
.details .strip{flex:none;height:150pt;display:grid;gap:10pt;margin-top:12pt}

.back .mid{flex:1 1 0;min-height:0;display:flex;gap:28pt;padding-top:16pt}
.back .desc{flex:1.1 1 0;min-width:0;min-height:0;overflow:hidden;margin:0;font-weight:300;line-height:1.5;color:#3b424d;white-space:pre-line}
.back .desc b{font-weight:600}
.back .desc big{font-size:1.3em;line-height:1.25}
.back .desc small{font-size:.8em}
.back .desc .huge{font-size:1.7em;line-height:1.2}
.back .desc.wide{columns:2;column-gap:28pt}
.back .cols{flex:1 1 0;min-width:0;min-height:0;overflow:hidden;display:grid;grid-template-columns:1fr 1fr;gap:14pt 20pt;align-content:start}
.back .cols.wide{grid-template-columns:repeat(4,1fr);gap:22pt}
.back .cols h3{margin-bottom:8pt}
.back .cols p{font-size:9.5pt;font-weight:300;line-height:1.3;margin:0 0 5pt}
.back .strip{flex:none;height:112pt;display:grid;gap:10pt;margin-top:14pt}
.back .bar{padding-top:14pt}
.back .bar.line{margin-top:14pt;border-top:.75pt solid #aab1bd}

.bar{flex:none;display:flex;align-items:center;gap:20pt;padding-top:16pt}
.bar .logo{height:58pt;width:auto;flex:none}
.bar .t{flex:1 1 0;min-width:0;border-left:.75pt solid #aab1bd;padding-left:20pt}
.bar h2{font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:22pt;line-height:1.1;margin:0;white-space:nowrap;overflow:hidden}
.bar .t .caps{margin-top:4.5pt;line-height:1;color:#5d6675}
.bar .t .p{font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:15pt;line-height:1;white-space:nowrap;margin-top:2pt}
.bar .who{flex:none;text-align:right}
.bar .who b{display:block;font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:17pt;line-height:1.1;white-space:nowrap}
.bar .who span{display:block;font-size:7pt;letter-spacing:.14em;text-transform:uppercase;line-height:1.5;margin-top:3pt}
.qr{position:relative;width:58pt;height:58pt;flex:none}
.qr svg{display:block;width:100%;height:100%}
.qr .mark{position:absolute;left:50%;top:50%;width:17pt;height:17pt;transform:translate(-50%,-50%);background:#fff;padding:2.2pt}
.qr .mark img{display:block;width:100%;height:100%}
CSS;

    $agent = (array)($b['agent'] ?? []);
    $name  = trim((string)($agent['name'] ?? ''));
    $phone = trim((string)($agent['phone'] ?? ''));
    $email = trim((string)($agent['email'] ?? ''));
    $run   = '<div class="run"><span>Mont Haus International Realty</span><span>' . $e(implode('  ·  ', array_filter([$name, $phone]))) . '</span></div>';
    $t     = fn(array $pg, string $k) => trim((string)($pg['t'][$k] ?? ''));
    $ph    = function (array $pg, int $i, string $class = '', string $inner = '') use ($e, $export): string {
        $p = $pg['photos'][$i] ?? null;
        $img = '';
        if (is_array($p) && (string)($p['url'] ?? '') !== '') {
            $src = ($export && !empty($p['file'])) ? 'file://' . $p['file'] : (string)$p['url'];
            $style = '';
            if (is_array($p['pos'] ?? null)) {
                [$x, $y, $z] = $p['pos'];
                $at = round((float)$x, 1) . '% ' . round((float)$y, 1) . '%';
                $style = ' style="object-position:' . $at . ((float)$z > 1 ? ';transform-origin:' . $at . ';transform:scale(' . round((float)$z, 2) . ')' : '') . '"';
            }
            $img = '<img src="' . $e($src) . '" alt=""' . $style . '>';
        }
        return '<div class="ph' . ($class !== '' ? ' ' . $class : '') . '" data-ph="' . (int)(is_array($p) ? ($p['slot'] ?? $i) : $i) . '">' . $img . $inner . '</div>';
    };
    $lab = fn(string $s, string $side) => $s !== '' ? '<span class="lab caps ' . $side . '">' . $e($s) . '</span>' : '';
    $designs = brochure_designs();
    // A photo box with its caption (the design's `caps` key for that box), in the lower left or right corner.
    $pc = function (array $pg, int $i, string $class = '', string $side = 'l') use ($ph, $lab, $t, $designs): string {
        $p = $pg['photos'][$i] ?? null;
        $on = is_array($p) && (string)($p['url'] ?? '') !== '';
        $k = $designs[$pg['type']]['caps'][$on ? (int)($p['slot'] ?? $i) : $i] ?? '';
        $c = ($on && $k !== '') ? $t($pg, $k) : '';
        return $ph($pg, $i, trim($class . ($c !== '' ? ' shade' : '')), $lab($c, $side));
    };

    // Up to four short lists (c1h/c1 … c4h/c4): [the columns' HTML, how many].
    $lists = function (array $pg, int $max) use ($e, $t): array {
        $cols = '';  $nc = 0;
        for ($i = 1; $i <= 4; $i++) {
            $rows = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $t($pg, "c{$i}")))), fn($s) => $s !== ''));
            if (!$rows && $t($pg, "c{$i}h") === '') continue;
            $nc++;
            $cols .= '<div>' . ($t($pg, "c{$i}h") !== '' ? '<h3>' . $e($t($pg, "c{$i}h")) . '</h3>' : '')
                   . implode('', array_map(fn($s) => '<p>' . $e($s) . '</p>', array_slice($rows, 0, $max))) . '</div>';
        }
        return [$cols, $nc];
    };
    // The photos picked, side by side; each keeps its `slot`, so its own caption and view. '' with none picked.
    $strip = function (array $pg) use ($pc): string {
        foreach ((array)($pg['photos'] ?? []) as $i => $p) if (is_array($p) && !isset($p['slot'])) $pg['photos'][$i]['slot'] = $i;
        $shown = array_values(array_filter((array)($pg['photos'] ?? []), fn($p) => is_array($p) && (string)($p['url'] ?? '') !== ''));
        if (!$shown) return '';
        $one = ['type' => $pg['type'], 't' => $pg['t'] ?? [], 'photos' => $shown];
        return '<div class="strip" style="grid-template-columns:repeat(' . count($shown) . ',1fr)">' . implode('', array_map(fn($i) => $pc($one, $i), range(0, count($shown) - 1))) . '</div>';
    };
    // The closing strip: the logo, the address with the town and the price under it, the agent, the QR code.
    $bar = function (string $title, string $sub, string $price, string $class = '') use ($e, $b, $logoB, $mark, $name, $phone, $email): string {
        $qr = trim((string)($b['qr_svg'] ?? ''));
        return '<div class="bar' . ($class !== '' ? ' ' . $class : '') . '">'
             . '<img class="logo" src="' . $e($logoB) . '" alt="Mont Haus International Realty">'
             . '<div class="t">' . ($title !== '' ? '<h2>' . $e($title) . '</h2>' : '')
             . ($sub !== '' ? '<div class="caps">' . $e($sub) . '</div>' : '')
             . ($price !== '' ? '<div class="p">' . $e($price) . '</div>' : '') . '</div>'   // the price under the address (Nikki, 2026-12-12)
             . '<div class="who">' . ($name !== '' ? '<b>' . $e($name) . '</b>' : '')
             . '<span>' . implode('<br>', array_map($e, array_filter([$phone, $email, 'monthaus.com']))) . '</span></div>'
             . ($qr !== '' ? '<div class="qr">' . $qr . '<span class="mark"><img src="' . $e($mark) . '" alt=""></span></div>' : '')
             . '</div>';
    };

    $html = '';
    foreach (array_slice(array_values((array)($b['pages'] ?? [])), 0, BROCHURE_MAX_PAGES) as $pg) {
        $type = (string)($pg['type'] ?? '');
        switch ($type) {
        case 'cover':
            $title = $t($pg, 'title');
            $size  = mb_strlen($title) > 34 ? 28 : (mb_strlen($title) > 24 ? 34 : 40);
            $over  = '<div class="over"><div class="w">'
                   . ($t($pg, 'eyebrow') !== '' ? '<div class="caps">' . $e($t($pg, 'eyebrow')) . '</div>' : '')
                   . ($title !== '' ? '<h1 style="font-size:' . $size . 'pt">' . $e($title) . '</h1>' : '')
                   . ($t($pg, 'tagline') !== '' ? '<div class="rule"></div><div class="tag">' . $e($t($pg, 'tagline')) . '</div>' : '')
                   . '</div><img class="logo" src="' . $e($logoW) . '" alt="Mont Haus International Realty"></div>';
            $html .= '<div class="page cover">' . $ph($pg, 0, 'fill', $over) . '</div>';
            break;
        case 'intro':
            $text = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $t($pg, 'text'))));
            $n    = mb_strlen($text);
            // Short text is centred and large; a long one (a whole MLS description) is two columns, read from the left.
            $pt   = $n <= 260 ? 17 : ($n <= 450 ? 15 : ($n <= 700 ? 13 : ($n <= 1000 ? 11.5 : ($n <= 1250 ? 11 : 10.5))));
            $stats = '';
            foreach (['beds' => 'Bedrooms', 'baths' => 'Baths', 'sqft' => 'Sq Ft'] as $k => $w) {
                if ($t($pg, $k) !== '') $stats .= '<div><b>' . $e($t($pg, $k)) . '</b><span>' . $w . '</span></div>';
            }
            $html .= '<div class="page intro"><div class="mid">'
                   . ($t($pg, 'eyebrow') !== '' ? '<div class="caps" style="color:#5d6675">' . $e($t($pg, 'eyebrow')) . '</div>' : '')
                   . ($text !== '' ? '<p class="text" style="font-size:' . $pt . 'pt' . ($n > 700 ? ';max-width:none;width:620pt;columns:2;column-gap:28pt;text-align:left;line-height:1.45' : '') . '">' . $e($text) . '</p>' : '')
                   . ($stats !== '' ? '<div class="stats">' . $stats . '</div>' : '')
                   . ($t($pg, 'price') !== '' ? '<div class="offer"><b>' . $e($t($pg, 'price')) . '</b>' . ($t($pg, 'note') !== '' ? '<span>' . $e($t($pg, 'note')) . '</span>' : '') . '</div>' : '')
                   . '</div>' . $run . '</div>';
            break;
        case 'photo':
            $html .= '<div class="page photo">' . $pc($pg, 0, 'fill') . $run . '</div>';
            break;
        case 'feature':
            // Beside the second photo: the heading and text. With neither typed, the preview says where they go and the PDF gives the photo the row.
            if ($t($pg, 'label') !== '' || $t($pg, 'text') !== '') {
                $tx = '<div class="tx">' . ($t($pg, 'label') !== '' ? '<div class="caps">' . $e($t($pg, 'label')) . '</div>' : '')
                    . ($t($pg, 'text') !== '' ? '<p>' . $e($t($pg, 'text')) . '</p>' : '') . '</div>';
            } else {
                $tx = $export ? '' : '<div class="tx hint"><div class="caps">Heading</div><p>The heading and text you type for this page show here.</p></div>';
            }
            $html .= '<div class="page feature">' . $pc($pg, 0, 'big') . '<div class="row">' . $pc($pg, 1) . $tx . '</div>' . $run . '</div>';
            break;
        case 'two':
            $html .= '<div class="page two">' . $pc($pg, 0, 'fill') . $pc($pg, 1, 'fill') . $run . '</div>';
            break;
        case 'three':
            $html .= '<div class="page three">' . $pc($pg, 0, 'big') . '<div class="row">' . $pc($pg, 1) . $pc($pg, 2) . '</div>' . $run . '</div>';
            break;
        case 'four':
            $html .= '<div class="page four"><div class="grid">' . $pc($pg, 0) . $pc($pg, 1) . $pc($pg, 2) . $pc($pg, 3) . '</div>' . $run . '</div>';
            break;
        case 'details':
            [$cols, $nc] = $lists($pg, 9);
            $html .= '<div class="page details"><div class="top"><h2>' . $e($t($pg, 'title') !== '' ? $t($pg, 'title') : 'The Details') . '</h2>'
                   . ($t($pg, 'sub') !== '' ? '<span class="caps" style="color:#5d6675">' . $e($t($pg, 'sub')) . '</span>' : '') . '</div>'
                   . '<div class="cols" style="grid-template-columns:repeat(' . max(1, $nc, 4) . ',1fr)">' . $cols . '</div>' . $strip($pg) . $run . '</div>';
            break;
        case 'back':
            // The Leave-Behind's back: the description beside the lists, the photos, then the closing strip. Without photos the text has their room.
            [$cols, $nc] = $lists($pg, 6);
            $st   = $strip($pg);
            $desc = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $t($pg, 'desc'))));
            $n    = mb_strlen(brochure_rich_plain($desc));
            $room = ($st === '' ? BROCHURE_BACK_ROOM[1] : BROCHURE_BACK_ROOM[0]) * ($nc ? 1 : 2);   // characters at 10 pt; twice that across the page
            $pt   = $n <= $room * .45 ? 12 : ($n <= $room * .7 ? 11 : ($n <= $room ? 10 : ($n <= $room * 1.12 ? 9.5 : ($n <= $room * 1.25 ? 9 : 8.5))));   // a short one is set larger
            $html .= '<div class="page back"><div class="top"><h2>' . $e($t($pg, 'title') !== '' ? $t($pg, 'title') : 'The Details') . '</h2>'
                   . ($t($pg, 'sub') !== '' ? '<span class="caps" style="color:#5d6675">' . $e($t($pg, 'sub')) . '</span>' : '') . '</div>'
                   . '<div class="mid">'
                   . ($desc !== '' ? '<p class="desc' . ($nc ? '' : ' wide') . '" style="font-size:' . $pt . 'pt">' . brochure_rich($desc) . '</p>' : '')
                   . ($nc ? '<div class="cols' . ($desc !== '' ? '' : ' wide') . '">' . $cols . '</div>' : '')
                   . '</div>' . $st . $bar($t($pg, 'addr'), $t($pg, 'place'), $t($pg, 'price'), $st === '' ? 'line' : '') . '</div>';
            break;
        case 'closing':
            $html .= '<div class="page closing">' . $pc($pg, 0, 'fill') . $bar($t($pg, 'title'), $t($pg, 'sub'), $t($pg, 'price')) . '</div>';
            break;
        }
    }
    if ($html === '') return brochure_placeholder_html('Add a page to start your brochure.');
    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Brochure</title><style>' . $css . '</style></head>'
         . '<body' . ($export ? '' : ' class="screen"') . '>' . $html . '</body></html>';
}

/**
 * A text box that takes formatting (the Back page's description; Nikki,
 * 2026-12-16: bold, italic, larger, from the form's editor): the text as it
 * is stored, with <b> <i> <u> <small> <big> <huge> written in it and nothing
 * else, as safe HTML. Everything is escaped, only those tags come back, a
 * closing tag with no opening one is dropped and an open one is closed at
 * the end.
 */
const BROCHURE_RICH = 'b|i|u|small|big|huge';
function brochure_rich(string $s): string {
    $out = '';  $open = [];
    $tagHtml = fn(string $t, bool $close) => $t === 'huge' ? ($close ? '</span>' : '<span class="huge">') : ($close ? "</$t>" : "<$t>");
    foreach (preg_split('~(</?(?:' . BROCHURE_RICH . ')>)~', $s, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
        if ($i % 2 === 0) { $out .= htmlspecialchars($part, ENT_QUOTES, 'UTF-8'); continue; }
        $tag = trim($part, '</>');
        if ($part[1] !== '/') { if (!in_array($tag, $open, true)) { $open[] = $tag; $out .= $tagHtml($tag, false); } continue; }
        if (!in_array($tag, $open, true)) continue;
        $again = [];
        while (($t = array_pop($open)) !== null) { $out .= $tagHtml($t, true); if ($t === $tag) break; array_unshift($again, $t); }
        foreach ($again as $t) { $open[] = $t; $out .= $tagHtml($t, false); }   // what was opened inside it goes on
    }
    while (($t = array_pop($open)) !== null) $out .= $tagHtml($t, true);
    return $out;
}
/** The same text with the tags taken out: what is counted and what a writing request is sent. */
function brochure_rich_plain(string $s): string { return preg_replace('~</?(?:' . BROCHURE_RICH . ')>~', '', $s); }

function brochure_placeholder_html(string $msg): string {
    return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>html,body{margin:0}body{width:' . BROCHURE_W . 'pt;height:' . BROCHURE_H . 'pt;'
         . 'display:flex;align-items:center;justify-content:center;background:#fff;color:#6b7a8f;font:300 18pt/1.4 Jost,Arial,sans-serif;text-align:center;padding:0 60pt;box-sizing:border-box}'
         . '</style></head><body>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</body></html>';
}
