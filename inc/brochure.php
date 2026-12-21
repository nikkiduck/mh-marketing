<?php
/**
 * inc/brochure.php — the MULTI-PAGE BROCHURE on the agent portal (Nikki,
 * 2026-12-12): a landscape Letter PDF of one of the agent's listings, built
 * from pages. The agent adds pages, picks one of seven designs for each
 * (inc/brochure_render.php > brochure_designs()), puts them in order and
 * gives each its own photos and text. Shares the Listing Flyer's data layer
 * (inc/flyer.php: the listing, its photos and the agent's uploads, the QR
 * choices, the Chromium export).
 *
 *   portal/brochure.php          the page (inc/brochure_body.php)
 *   portal/brochure_render.php   POST → the brochure as HTML, for the preview
 *   portal/brochure_export.php   POST → the same HTML printed to PDF
 *   inc/brochure_render.php      the page designs (standalone, no DB)
 *
 * The form posts the whole brochure as one JSON text, `doc`:
 *   { "pages": [ { "type": "cover", "photos": ["<photo id>", ""], "crop": [[x, y, zoom], null], "t": { "title": "…" } }, … ] }
 * (`crop`: a photo's view, see inc/brochure_render.php; null = the middle, not zoomed)
 * with the listing, the contact boxes and the QR choice beside it. Nothing
 * in it is trusted: brochure_from_request() keeps only known designs, their
 * own text boxes (capped) and photos that are the listing's or the
 * account's uploads.
 *
 * SAVED: a brochure is kept as a Saved Design (inc/designs.php, tool
 * `brochure`: the form as posted, one JSON file in the person's folder, no
 * table), written by portal/design_saved.php and listed on the Templates
 * page with Open, Duplicate, Rename and Delete. ?open=<id> puts it back.
 */
require_once __DIR__ . '/flyer.php';
require_once __DIR__ . '/brochure_render.php';
require_once __DIR__ . '/designs.php';

/** The posted `doc` as clean pages: [['type', 'photos' => [id | '', …], 'crop' => [[x, y, zoom] | null, …], 't' => [key => text]], …]. */
function brochure_pages(string $doc): array {
    $j = json_decode($doc, true);
    $designs = brochure_designs();
    $out = [];
    foreach (array_slice(is_array($j) && is_array($j['pages'] ?? null) ? array_values($j['pages']) : [], 0, BROCHURE_MAX_PAGES) as $pg) {
        $type = is_array($pg) ? (string)($pg['type'] ?? '') : '';
        if (!isset($designs[$type])) continue;
        $d = $designs[$type];
        $photos = [];
        $crop = [];
        for ($i = 0; $i < $d['photos']; $i++) {
            $photos[] = is_string($pg['photos'][$i] ?? null) ? mb_substr($pg['photos'][$i], 0, 600) : '';
            $c = $pg['crop'][$i] ?? null;
            $ok = is_array($c) && count($c) === 3 && array_is_list($c) && !array_filter($c, fn($v) => !is_int($v) && !is_float($v));
            $c = $ok ? [round(max(0, min(100, $c[0])), 1), round(max(0, min(100, $c[1])), 1), round(max(1, min(3, $c[2])), 2)] : null;
            $crop[] = ($c && $c != [50, 50, 1]) ? $c : null;
        }
        $t = [];
        foreach ($d['text'] as $k => [, $max]) {
            $v = is_string($pg['t'][$k] ?? null) ? trim($pg['t'][$k]) : '';
            if ($v !== '') $t[$k] = mb_substr($v, 0, $max);
        }
        $out[] = ['type' => $type, 'photos' => $photos, 'crop' => $crop, 't' => $t];
    }
    return $out;
}

/**
 * The posted form as a brochure for brochure_render(), or a message (string)
 * when there is nothing to draw yet.
 */
function brochure_from_request(mysqli $conn, array $ctx, array $in): array|string {
    $l = social_listing($conn, $ctx, (string)($in['listing'] ?? ''));
    if (!$l) return 'Choose one of your listings to start your brochure.';
    $pages = brochure_pages((string)($in['doc'] ?? ''));
    if (!$pages) return 'Add a page to start your brochure.';

    $allowed = (array)($_SESSION['social_photos'][$l['id']] ?? []);
    if ((string)$l['primary_photo'] !== '') $allowed[] = (string)$l['primary_photo'];
    foreach ($pages as &$pg) {
        foreach ($pg['photos'] as $i => $ph) {
            if (str_starts_with($ph, 'upload:') && ($f = social_upload_print_file($ctx, substr($ph, 7)))) {   // the print copy goes in the PDF
                $pg['photos'][$i] = ['id' => $ph, 'url' => social_upload_url($ctx, substr($ph, 7), 1600), 'file' => $f, 'pos' => $pg['crop'][$i], 'slot' => $i];
            } elseif (str_starts_with($ph, 'stock:') && ($f = social_stock_file(substr($ph, 6)))) {   // the Stock Library tab (2026-12-16): the library's 2048 file
                $pg['photos'][$i] = ['id' => $ph, 'url' => social_stock_url(substr($ph, 6), 2048), 'file' => $f, 'pos' => $pg['crop'][$i], 'slot' => $i];
            } elseif ($ph !== '' && in_array($ph, $allowed, true) && ([$u, $f] = social_listing_photo($ctx, $ph, 2048, true)) && $u !== '') {
                $pg['photos'][$i] = ['id' => $ph, 'url' => $u, 'file' => $f, 'pos' => $pg['crop'][$i], 'slot' => $i];   // the board's own file, untouched; a pocket listing's photo from disk
            } else {
                $pg['photos'][$i] = null;
            }
        }
    }
    unset($pg);

    $txt   = fn(string $k, int $max, string $default = '') => mb_substr(trim((string)($in[$k] ?? $default)), 0, $max);
    $agent = flyer_agent($conn, $ctx);
    $qrs   = flyer_qr_options($conn, $ctx, $l);
    $qk    = (string)($in['qr'] ?? '');
    if (!isset($qrs[$qk])) $qk = array_key_first($qrs);
    $qurl  = $qk === 'custom' ? flyer_qr_custom_url((string)($in['qr_url'] ?? '')) : $qrs[$qk][1];
    return [
        'listing' => $l,
        'pages'   => $pages,
        'agent'   => ['name' => $txt('agent_name', 60, $agent['name']), 'phone' => $txt('agent_phone', 30, $agent['phone']), 'email' => $txt('agent_email', 80, $agent['email'])],
        'qr_svg'  => flyer_qr_svg($qurl),
    ];
}

/** "12-elkstone-pl-101-multi-page-brochure-20261212.pdf" */
function brochure_filename(array $b): string {
    $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', (string)$b['listing']['address']), '-')) ?: 'listing';
    $leave = array_column($b['pages'], 'type') === ['cover', 'back'];   // the Listing Leave-Behind (portal/leave_behind.php)
    return mb_substr($slug, 0, 60) . ($leave ? '-leave-behind-' : '-multi-page-brochure-') . date('Ymd') . '.pdf';
}
