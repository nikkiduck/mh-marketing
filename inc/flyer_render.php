<?php
/**
 * inc/flyer_render.php — the printed listing flyer (Nikki, 2026-10-13), after
 * the InDesign display_template.pdf in "Listings Display Flyer": US Letter,
 * a headline, the address, the price and a beds / baths / sq ft box at the
 * top; optional notes; up to six photos (one hero, then rows of two and
 * three); a footer with the logo, the agent's name and contact lines, and a
 * QR code.
 *
 * A second layout, the BROCHURE (Nikki, 2026-11-17: "less for window display
 * and more as a one-pager"): the same header and footer, three photos (the
 * big one with two stacked beside it) and the listing's full description in
 * two columns under them. `$p['layout']` = 'brochure' picks it; the photos
 * give way to the description, whose type steps down as it gets longer.
 *
 * A third layout, the TWO-PAGE BROCHURE (Nikki, 2026-12-11: "front and
 * back"), `$p['layout']` = 'twopage': two Letter pages in one document. The
 * front is the header, the big photo with two under it and the footer; the
 * back is the address and price on one line, up to four more photos, the full
 * description in two columns and the footer again, so either side stands
 * alone. Every layout keeps the half-inch white margin (her word: no
 * trimming, room for a spiral binding).
 *
 * Each page is a `.page` box of exactly 612 x 792 pt; the preview stacks two
 * with a gap (`body.screen`), the PDF breaks between them.
 *
 * One function turns a normalised flyer (see flyer_post_from_request() in
 * inc/flyer.php) into a complete HTML document of exactly 612 x 792 pt. The
 * SAME document is the live preview on the portal (an iframe's srcdoc) and
 * the page headless Chromium prints to PDF, so what the agent sees is what
 * they download. Standalone (no portal.php, no database), like
 * inc/social_render.php.
 *
 * Photos: the board's own file (the site's img.php at 2048, which it does not
 * save again); an upload's print copy read from disk for the export (file://). Fonts: the Instagram
 * template's pair, Jost and Cormorant Garamond, self-hosted, by URL for the
 * preview and embedded for the export. The QR code is an inline
 * SVG made by qrencode (inc/flyer.php) with the Mont Haus triangle mark in
 * the centre, like the dynamic QR codes (mh-qr.js) and the template.
 */

const FLYER_W = 612;   // pt
const FLYER_H = 792;
const FLYER_DESC_MAX = 3000;   // characters of description the brochure takes (the longest Mont Haus listing on 2026-11-17 was 2,820)

/** The photo grid for N photos: the hero first, then rows of two and three (the template's six). */
function flyer_photo_layout(int $n): array {
    // Each entry: [grid-column, grid-row]; rows are 1-based in order of appearance.
    $rowsByRest = [
        0 => [],
        1 => [[1, 7]],
        2 => [[1, 4], [4, 7]],
        3 => [[1, 3], [3, 5], [5, 7]],
        4 => [[1, 4], [4, 7], [1, 4], [4, 7]],
        5 => [[1, 4], [4, 7], [1, 3], [3, 5], [5, 7]],
    ];
    $n = max(0, min(6, $n));
    if ($n === 0) return ['rows' => '', 'cells' => []];
    $rest = $rowsByRest[$n - 1];
    $cells = [['1 / 7', 1]];
    $rowHeights = [255];
    $row = 1; $inRow = 0; $perRow = null;
    foreach ($rest as $i => [$c0, $c1]) {
        $width = $c1 - $c0;                       // 6 = full, 3 = half, 2 = third
        if ($perRow === null || $inRow >= $perRow) {
            $row++; $inRow = 0; $perRow = $width === 6 ? 1 : ($width === 3 ? 2 : 3);
            $rowHeights[] = $width === 6 ? 200 : ($width === 3 ? 143 : 107);
        }
        $cells[] = ["{$c0} / {$c1}", $row];
        $inRow++;
    }
    return ['rows' => implode(' ', array_map(fn($h) => "{$h}fr", $rowHeights)), 'cells' => $cells];
}

/** The complete HTML document for one flyer. $export swaps uploads for their files and embeds the fonts. */
function flyer_render(array $p, ?string $base = null, bool $export = false): string {
    $base = rtrim($base ?? (defined('SITE_URL') ? SITE_URL : ''), '/');
    $e    = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $W = FLYER_W; $H = FLYER_H;

    $fontUrl = function (string $file) use ($base, $export): string {
        $disk = __DIR__ . '/../assets/fonts/mh/' . $file;
        if ($export && is_file($disk)) return 'data:font/woff2;base64,' . base64_encode((string)file_get_contents($disk));
        return $base . '/assets/fonts/mh/' . $file;
    };
    $fJost = $fontUrl('Jost-normal.woff2');
    $fCorm = $fontUrl('CormorantGaramond-normal.woff2');   // the Instagram template's serif, for the headline, price, figures and name (Nikki, 2026-10-13)
    $logo  = $base . '/assets/images/MH_vert-stack_black.svg';
    $mark  = $base . '/assets/images/triangle_mark-black.svg';

    $brochure = (string)($p['layout'] ?? '') === 'brochure';
    $two      = (string)($p['layout'] ?? '') === 'twopage';
    $photos = array_values(array_filter((array)($p['photos'] ?? []), fn($ph) => (string)($ph['url'] ?? '') !== ''));
    if ($brochure) $photos = array_slice($photos, 0, 3);
    // Two pages: the first three photos on the front, up to four more on the back.
    $front = $two ? array_slice($photos, 0, 3) : [];
    $back  = $two ? array_slice($photos, 3, 4) : [];
    $layout = flyer_photo_layout(count($photos));
    // The brochure's description: paragraphs kept, runs of blank lines closed up; the type steps down with its length
    // so that FLYER_DESC_MAX characters still fit above the footer with the photos at their smallest.
    $desc = ($brochure || $two) ? trim(preg_replace("/\n{3,}/", "\n\n", preg_replace("/[ \t]+\n/", "\n", str_replace("\r", '', (string)($p['description'] ?? ''))))) : '';
    $dn   = mb_strlen($desc);
    $descPt = $dn <= 900 ? '10.5' : ($dn <= 1400 ? '10' : ($dn <= 1900 ? '9.5' : ($dn <= 2400 ? '9' : '8.5')));
    if ($two) $descPt = $dn <= 1500 ? '11' : ($dn <= 2000 ? '10.5' : ($dn <= 2400 ? '10' : ($dn <= 2700 ? '9.5' : '9')));   // the back page has more room for it
    $fcols = count($front) > 2 ? '1fr 1fr' : '1fr';
    $frows = count($front) > 1 ? '1.9fr 1fr' : '1fr';
    $gcols = [0 => '1fr', 1 => '1fr', 2 => '1fr 1fr', 3 => '1fr 1fr 1fr', 4 => '1fr 1fr'][count($back)];
    $grows = count($back) === 4 ? '1fr 1fr' : '1fr';
    $gmin  = count($back) === 4 ? ($dn > 2400 ? 190 : 230) : (count($back) ? 150 : 0);   // the least the back's photos keep when the description is long
    $bcols  = count($photos) > 1 ? '1.62fr 1fr' : '1fr';
    $brows  = count($photos) > 2 ? '1fr 1fr' : '1fr';

    $css = <<<CSS
@font-face{font-family:'Jost';font-style:normal;font-weight:100 900;src:url({$fJost}) format('woff2')}
@font-face{font-family:'Cormorant Garamond';font-style:normal;font-weight:300 700;src:url({$fCorm}) format('woff2')}
@page{size:{$W}pt {$H}pt;margin:0}
html,body{margin:0;padding:0}
body{width:{$W}pt;background:#fff;color:#231F20;font-family:'Jost','Helvetica Neue',Arial,sans-serif;
     -webkit-font-smoothing:antialiased;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.page{width:{$W}pt;height:{$H}pt;overflow:hidden;background:#fff;box-sizing:border-box;padding:36pt;display:flex;flex-direction:column;break-after:page}
.page:last-child{break-after:auto}
body.screen{background:#c9d0d9}
body.screen .page + .page{margin-top:18pt}
.fphotos{flex:1 1 0;min-height:0;display:grid;grid-template-columns:{$fcols};grid-template-rows:{$frows};gap:10pt;margin-top:18pt}
.fphotos .ph:first-child{grid-column:1 / -1}
.gphotos{flex:1 1 0;min-height:{$gmin}pt;display:grid;grid-template-columns:{$gcols};grid-template-rows:{$grows};gap:10pt;margin-top:16pt}
.fphotos .ph,.gphotos .ph{min-height:0;min-width:0;overflow:hidden;background:#dfe3e8}
.fphotos img,.gphotos img{display:block;width:100%;height:100%;object-fit:cover}
.bhead{flex:none;display:flex;justify-content:space-between;align-items:baseline;gap:18pt;border-bottom:.75pt solid #231F20;padding-bottom:9pt}
.bhead .a{font-size:12pt;letter-spacing:.12em;text-transform:uppercase;white-space:nowrap;overflow:hidden;min-width:0}
.bhead .p{font-family:'Cormorant Garamond',Georgia,serif;font-size:22pt;font-weight:500;line-height:1;white-space:nowrap;flex:none}
.page.back .desc{margin-top:18pt}
.page.back .desc.fill{flex:1 1 auto}
.head{display:flex;justify-content:space-between;align-items:flex-start;gap:24pt;flex:none}
.head .l{min-width:0;flex:1}
.title{font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;line-height:1.1;margin:0;white-space:nowrap;overflow:hidden}
.title.wrap{white-space:normal;line-height:1.08;text-wrap:balance}
.addr{font-weight:400;letter-spacing:.12em;text-transform:uppercase;margin:7pt 0 0;line-height:1.3;white-space:nowrap;overflow:hidden}
.price{font-family:'Cormorant Garamond',Georgia,serif;font-size:33pt;font-weight:500;line-height:1.05;margin:3pt 0 0;white-space:nowrap}
.right{flex:none;width:204pt}
.stats{border:.75pt solid #231F20;display:flex;height:57pt}
.banner{margin-top:8pt;height:28pt;display:flex;align-items:center;justify-content:center;color:#fff;font-size:15pt;font-weight:600;letter-spacing:.06em;text-transform:uppercase;white-space:nowrap;overflow:hidden;padding:0 8pt;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.stat{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:0 10pt;border-left:.75pt solid #231F20;white-space:nowrap}
.stat:first-child{border-left:0}
.stat b{font-family:'Cormorant Garamond',Georgia,serif;font-size:27pt;font-weight:500;line-height:1}
.stat small{font-size:9.5pt;letter-spacing:.2em;text-transform:uppercase;margin-top:3pt;color:#231F20}
.notes{flex:none;font-size:10.5pt;font-weight:300;line-height:1.5;margin:14pt 0 0;max-height:120pt;overflow:hidden;white-space:pre-line}
.photos{flex:1;min-height:0;display:grid;grid-template-columns:repeat(6,1fr);grid-template-rows:{$layout['rows']};gap:10pt;margin-top:18pt}
.photos .ph{min-height:0;min-width:0;overflow:hidden;background:#dfe3e8}
.photos img{display:block;width:100%;height:100%;object-fit:cover}
.bphotos{flex:1 1 0;min-height:170pt;display:grid;grid-template-columns:{$bcols};grid-template-rows:{$brows};gap:10pt;margin-top:18pt}
.bphotos .ph{min-height:0;min-width:0;overflow:hidden;background:#dfe3e8}
.bphotos .ph:first-child{grid-row:1 / -1}
.bphotos img{display:block;width:100%;height:100%;object-fit:cover}
.desc{flex:0 1 auto;min-height:0;overflow:hidden;margin:16pt 0 0;columns:2;column-gap:24pt;font-size:{$descPt}pt;font-weight:300;line-height:1.5;white-space:pre-line}
.desc.one{columns:1}
.foot{flex:none;border-top:.75pt solid #231F20;margin-top:18pt;padding-top:16pt;display:flex;align-items:flex-start;gap:14pt}
.foot .logo{height:74pt;width:auto;flex:none}
.foot .who{flex:1;min-width:0;padding-left:12pt}
.name{font-family:'Cormorant Garamond',Georgia,serif;font-size:26pt;font-weight:500;line-height:1.15;white-space:nowrap;overflow:hidden;margin-top:-3pt}
.contact{font-size:10pt;letter-spacing:.08em;text-transform:uppercase;line-height:1.38;margin-top:3pt}
.qr{position:relative;width:67pt;height:67pt;flex:none;align-self:center}
.qr svg{display:block;width:100%;height:100%}
.qr .mark{position:absolute;left:50%;top:50%;width:19pt;height:19pt;transform:translate(-50%,-50%);background:#fff;padding:2.5pt;box-sizing:border-box}
.qr .mark img{display:block;width:100%;height:100%}
CSS;

    $title = trim((string)($p['title'] ?? ''));
    $addr  = trim((string)($p['address'] ?? ''));
    // One line each, shrinking to fit the column beside the box (about 310 pt):
    // the headline from 28 pt, the address from 13 pt (Nikki, 2026-10-13).
    $fit = function (string $t, float $size, float $emPerChar, float $width = 310.0, float $min = 9.0): string {
        $need = mb_strlen($t) * $emPerChar * $size;
        return number_format($need > $width ? max($min, $size * $width / $need) : $size, 1, '.', '');
    };
    $head  = '<div class="head"><div class="l">';
    if ($title !== '') {
        $ts = $fit($title, 28, 0.46, 310.0, 22.0);
        $head .= '<h1 class="title' . ((float)$ts <= 22.0 ? ' wrap' : '') . '" style="font-size:' . $ts . 'pt">' . $e($title) . '</h1>';
        if ($addr !== '') $head .= '<p class="addr" style="font-size:' . $fit($addr, 14.5, 0.78) . 'pt">' . $e($addr) . '</p>';
    } elseif ($addr !== '') {
        $ts = $fit($addr, 28, 0.46, 310.0, 22.0);
        $head .= '<h1 class="title' . ((float)$ts <= 22.0 ? ' wrap' : '') . '" style="font-size:' . $ts . 'pt">' . $e($addr) . '</h1>';
    }
    if (trim((string)($p['price'] ?? '')) !== '') $head .= '<p class="price">' . $e($p['price']) . '</p>';
    $head .= '</div>';
    $stats = '';
    foreach ([['beds', 'Beds'], ['baths', 'Baths'], ['sqft', 'Sq Ft']] as [$k, $label]) {
        $v = trim((string)($p[$k] ?? ''));
        if ($v !== '') $stats .= '<div class="stat"><b>' . $e($v) . '</b><small>' . $label . '</small></div>';
    }
    $banner = trim((string)($p['banner_text'] ?? ''));
    $right  = ($stats !== '' ? '<div class="stats">' . $stats . '</div>' : '')
            . ($banner !== '' ? '<div class="banner" style="background:' . $e($p['banner_color'] ?? '#231F20') . '">' . $e($banner) . '</div>' : '');
    if ($right !== '') $head .= '<div class="right">' . $right . '</div>';
    $head .= '</div>';

    $notes = trim((string)($p['notes'] ?? ''));
    $notesHtml = $notes !== '' ? '<p class="notes">' . $e($notes) . '</p>' : '';

    $grid = '';
    foreach ($two ? [] : $photos as $i => $ph) {   // the display grid; the two-page brochure lays its own out below
        [$col, $row] = $layout['cells'][$i];
        $src = ($export && !empty($ph['file'])) ? 'file://' . $ph['file'] : (string)$ph['url'];
        $grid .= '<div class="ph" style="grid-column:' . $col . ';grid-row:' . $row . '"><img src="' . $e($src) . '" alt=""></div>';
    }
    $gridHtml = $grid !== '' ? '<div class="photos">' . $grid . '</div>' : '<div class="photos"></div>';
    if ($brochure) {
        $cells = '';
        foreach ($photos as $ph) {
            $src = ($export && !empty($ph['file'])) ? 'file://' . $ph['file'] : (string)$ph['url'];
            $cells .= '<div class="ph"><img src="' . $e($src) . '" alt=""></div>';
        }
        $notesHtml = '';
        $gridHtml  = '<div class="bphotos">' . $cells . '</div>'
                   . ($desc !== '' ? '<p class="desc' . ($dn <= 320 ? ' one' : '') . '">' . $e($desc) . '</p>' : '');
    }

    $a = (array)($p['agent'] ?? []);
    $lines = array_filter([(string)($a['phone'] ?? ''), 'monthaus.com', (string)($a['email'] ?? '')], fn($s) => trim($s) !== '');
    // The person's own logo (inc/own_logo.php, 2026-12-07): one more item of the footer row, at the side they chose.
    $own = (!empty($p['own_logo']) && function_exists('ownlogo_print_html')) ? ownlogo_print_html($p['own_logo'], $export, 40) : '';
    $ownLeft = $own !== '' && ($p['own_logo']['place'] ?? '') === 'left';
    $foot  = '<div class="foot"><img class="logo" src="' . $e($logo) . '" alt="Mont Haus International Realty">' . ($ownLeft ? $own : '')
           . '<div class="who"><div class="name">' . $e($a['name'] ?? '') . '</div>'
           . '<div class="contact">' . implode('<br>', array_map($e, $lines)) . '</div></div>' . ($ownLeft ? '' : $own);
    if ((string)($p['qr_svg'] ?? '') !== '') {
        $foot .= '<div class="qr">' . $p['qr_svg'] . '<span class="mark"><img src="' . $e($mark) . '" alt=""></span></div>';
    }
    $foot .= '</div>';

    $cell = function (array $ph) use ($e, $export): string {
        $src = ($export && !empty($ph['file'])) ? 'file://' . $ph['file'] : (string)$ph['url'];
        return '<div class="ph"><img src="' . $e($src) . '" alt=""></div>';
    };
    if ($two) {
        $price = trim((string)($p['price'] ?? ''));
        $bhead = '<div class="bhead"><span class="a">' . $e($addr !== '' ? $addr : $title) . '</span>' . ($price !== '' ? '<span class="p">' . $e($price) . '</span>' : '') . '</div>';
        $pages = '<div class="page front">' . $head . '<div class="fphotos">' . implode('', array_map($cell, $front)) . '</div>' . $foot . '</div>'
               . '<div class="page back">' . $bhead
               . ($back ? '<div class="gphotos">' . implode('', array_map($cell, $back)) . '</div>' : '')
               . ($desc !== '' ? '<p class="desc' . ($dn <= 320 ? ' one' : '') . ($back ? '' : ' fill') . '">' . $e($desc) . '</p>' : ($back ? '' : '<div style="flex:1"></div>'))
               . $foot . '</div>';
    } else {
        $pages = '<div class="page">' . $head . $notesHtml . $gridHtml . $foot . '</div>';
    }
    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex">'
         . '<title>' . $e($title !== '' ? $title : ($addr !== '' ? $addr : 'Flyer')) . '</title><style>' . $css . '</style></head><body' . ($export ? '' : ' class="screen"') . '>'
         . $pages
         . '</body></html>';
}

/** A small page for the preview frame when there is nothing to render yet. */
function flyer_placeholder_html(string $msg): string {
    $W = FLYER_W; $H = FLYER_H;
    return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>html,body{margin:0}body{width:' . $W . 'pt;height:' . $H . 'pt;'
         . 'display:flex;align-items:center;justify-content:center;background:#fff;color:#6b7a8f;font:300 18pt/1.4 Jost,Arial,sans-serif;text-align:center;padding:0 60pt;box-sizing:border-box}'
         . '</style></head><body>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</body></html>';
}
