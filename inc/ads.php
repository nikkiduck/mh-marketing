<?php
/**
 * inc/ads.php — Digital Ads (PROTOTYPE, Nikki, 2026-11-09), super admin
 * only, its own area on Admin Home since 2026-11-18 (not part of Social
 * Media), on the Social Media Plan's foundation (inc/plan.php: the gate, the
 * listings in the feed, the approved brokers, the photo tiles and the photo
 * check) with its own renderer (inc/ads_render.php) and its own exports:
 *
 *   template_ad.php    the page: the slides previewed at the top, the controls
 *                      under them (inc/ads_body.php)
 *   ad_render.php      POST → one slide as HTML, for a preview iframe
 *   ad_listing_info.php  GET → a listing's address, details and description (the Listing Info window)
 *   ad_saved.php       the saved ads: list, read, save, delete (see "Saved ads" below)
 *   ad_export.php      POST → the animated GIF (under ADS_GIF_MAX, colours
 *                      dropped until it fits), or a ZIP of the slides as 2x
 *                      JPGs for Photoshop (Nikki: "so if I choose I can port
 *                      into Photoshop for gif creation"); ?probe=1 → JSON with
 *                      the GIF's byte count and colours, for the size readout
 *   plan_photos.php    reused as is for the listing's photos (?kind=property)
 *
 * The GIF: Chromium screenshots each slide (ads_export_png(), the Instagram
 * export's command with the ad's window size and a device scale factor), then
 * Imagick quantises each frame, sets the hold, loops for ever and trims the
 * frames to what changed (optimizeImageLayers). A newspaper's cap is 1 MB,
 * so the export tries 256 colours, then fewer, and reports what it landed on.
 */
require_once __DIR__ . '/plan.php';
require_once __DIR__ . '/ads_render.php';
require_once __DIR__ . '/ads_export.php';   // Chromium + Imagick: the GIF and the slides (standalone, so the harness can make a real GIF)

const ADS_MAX_FRAMES = 3;

/** Every approved broker's phone as the ads print it ("970.274.1497"): the profile's cell, else the MLS phone. Cached per request. */
function ads_agent_phones(mysqli $conn): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    $cols = ['id'];
    foreach (['cell_phone', 'mls_phone'] as $c) if (mk_column_exists($conn, 'marketing_intakes', $c)) $cols[] = $c;
    if (count($cols) === 1) return $cache;
    $r = $conn->query("SELECT " . implode(', ', $cols) . " FROM marketing_intakes WHERE is_active = 1");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $row) {
        $p = trim((string)($row['cell_phone'] ?? '')) ?: trim((string)($row['mls_phone'] ?? ''));
        if ($p !== '') $cache[(int)$row['id']] = ads_phone_text($p);
    }
    return $cache;
}

/** Every board id on the roster: [ "market|mls agent id" => [profile ids] ] (a team's id belongs to several brokers). */
function ads_board_brokers(mysqli $conn): array {
    static $map = null;
    if ($map !== null) return $map;
    $map = [];
    if (!mk_table_exists($conn, 'agent_mls_ids')) return $map;
    $r = $conn->query("SELECT market, mls_agent_id, intake_id FROM agent_mls_ids WHERE mls_agent_id <> '' ORDER BY id");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $i) $map[$i['market'] . '|' . $i['mls_agent_id']][] = (int)$i['intake_id'];
    return $map;
}

/**
 * The brokers a listing's Presented by slide starts with: [first, second]
 * roster ids, 0 = none. A listing in a team's name starts with the team's
 * first two members, in the team's own order (Nikki, 2026-11-28: "for Weber
 * Boxer Group the default should be Jonathan Boxer and Scott Weber"; the
 * teams are the site's, webroot/_teams.php, through mk_site_teams()). Any
 * other listing: its list agent, then its co-list agent, each found by the
 * board id on the listing (so "Emma K Casson" is Emma Casson and "Kimberlee
 * Coates" is Kim Coates), then any roster broker the agent text names. Two
 * at most.
 */
function ads_agents_for_listing(mysqli $conn, array $l, array $agents): array {
    $words = strtolower((string)($l['agent'] ?? ''));
    if ($words === '') return [0, 0];
    foreach (mk_site_teams() as $t) {
        if (!str_contains($words, strtolower($t['name']))) continue;
        $bySlug = [];
        foreach ($agents as $a) $bySlug[(string)$a['slug']] = (int)$a['id'];
        $ids = [];
        foreach ($t['members'] as $m) if (isset($bySlug[$m])) $ids[] = $bySlug[$m];
        if ($ids) return [$ids[0], $ids[1] ?? 0];
    }
    $ids = [];
    $byPlace = function (string $text) use ($agents): callable {   // several brokers on one id: in the order the text names them
        return fn(int $a, int $b) => (($pa = strpos($text, strtolower($agents[$a]['name']))) === false ? PHP_INT_MAX : $pa)
                                 <=> (($pb = strpos($text, strtolower($agents[$b]['name']))) === false ? PHP_INT_MAX : $pb);
    };
    $map = ads_board_brokers($conn);
    foreach (['list', 'colist'] as $side) {
        $mine = array_values(array_filter($map[(string)($l['market'] ?? '') . '|' . (string)($l[$side . '_agent_mls_id'] ?? '')] ?? [], fn($id) => isset($agents[$id])));
        usort($mine, $byPlace(strtolower((string)($l[$side . '_agent_name'] ?? ''))));
        foreach ($mine as $id) if (!in_array($id, $ids, true)) $ids[] = $id;
    }
    $named = array_values(array_filter(array_keys($agents), fn($id) => str_contains($words, strtolower($agents[$id]['name']))));
    usort($named, $byPlace($words));
    foreach ($named as $id) if (!in_array($id, $ids, true)) $ids[] = (int)$id;
    return [$ids[0] ?? 0, $ids[1] ?? 0];
}

/**
 * The file name prefix a listing starts with, the newspaper its board's town
 * reads: an Aspen MLS listing = ADN (Aspen Daily News), a Vail MLS listing =
 * VD (Vail Daily), any other board = none (Nikki, 2026-11-28). By the
 * listing's board, never its town.
 */
function ads_prefix_for_listing(array $l): string {
    return ['aspen' => 'ADN', 'vail' => 'VD'][(string)($l['market'] ?? '')] ?? '';
}

/** The price a listing's ad starts with: the list price as the feed words it ('' for a rental or a closed listing). */
function ads_price_for_listing(array $l): string {
    return (string)($l['price_text'] ?? '');
}

/**
 * A listing's details to look at and copy from while writing an ad (Nikki,
 * 2026-11-29: "a Listing Info button that opens a modal with the details I
 * can reference and copy as needed: address, beds/baths/SF, full
 * description"). The description is the public remarks, asked of the site as
 * the photos are (its feed's photos scope carries them), paragraphs kept.
 */
function ads_listing_info(array $l): array {
    $remarks = '';
    if (defined('LISTINGS_FEED_URL') && defined('LISTINGS_FEED_TOKEN') && (string)LISTINGS_FEED_TOKEN !== '') {
        $ch = curl_init(LISTINGS_FEED_URL . '?scope=photos&market=' . rawurlencode((string)$l['market']) . '&key=' . rawurlencode((string)$l['listing_key']));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . LISTINGS_FEED_TOKEN, 'Accept: application/json']]);
        $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $j = ($code === 200 && $body) ? json_decode($body, true) : null;
        $remarks = trim((string)($j['remarks'] ?? ''));
    }
    if ($remarks === '') $remarks = trim((string)($_SESSION['social_remarks'][$l['market'] . '|' . $l['listing_key']] ?? ''));
    $remarks = trim(preg_replace("/\n{3,}/", "\n\n", preg_replace("/[ \t]+\n/", "\n", str_replace("\r", '', $remarks))));
    $addr = trim((string)($l['address'] ?? '')); $city = trim((string)($l['city'] ?? ''));
    return [
        'address' => implode(', ', array_filter([$addr !== '' ? $addr : 'Address withheld', $city, 'Colorado'])),
        'specs' => preg_replace('/\s+/', ' ', ads_specs_caps($l)),
        'price' => ads_price_for_listing($l),
        'description' => $remarks,
        'url' => (string)($l['url'] ?? ''),
    ];
}

/**
 * The team accounts an ad can be placed with ([id => name], by name): a team
 * has an Advertising tab and placements of its own (Weber Boxer Group), and
 * plan_agents() lists people only (Nikki, 2026-11-29: "we need Weber Boxer
 * Group to show up in the drop down for Add to placement").
 */
function ads_place_teams(mysqli $conn): array {
    if (!mk_column_exists($conn, 'marketing_intakes', 'entity_type')) return [];
    $where = "entity_type = 'team' AND is_active = 1" . (mk_column_exists($conn, 'marketing_intakes', 'status') ? " AND COALESCE(status, '') <> 'archived'" : '');
    $r = $conn->query("SELECT id, agent_name FROM marketing_intakes WHERE {$where} ORDER BY agent_name");
    $out = [];
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $t) if (trim((string)$t['agent_name']) !== '') $out[(int)$t['id']] = trim((string)$t['agent_name']);
    return $out;
}

/** A short file-name slug from the listing's address: "1100-N-Frontage-Rd-W-1513". */
function ads_slug(string $s): string {
    $s = social_short_address($s);
    $s = preg_replace('/[^A-Za-z0-9]+/', '-', $s);
    return trim($s, '-') ?: 'ad';
}

// ── Saved ads ────────────────────────────────────────────────────────────────
// An ad saved for editing later (Nikki, 2026-11-29: "saving an ad for editing
// later. That would help me out a lot"). One JSON file per saved ad in the
// person's own folder (CREATIVES_DIR/ads/admin-{user id}/saved/{id}.json: id,
// name, saved, data), no table, as the Video tool's saved videos. `data` is the
// FORM as the page holds it (every box and tick by name, the layout and size in
// view, which text was still the listing's own), written and read back by the
// page alone (snapshot() and restore() in inc/ads_body.php); the server only
// keeps it. Nothing in it is trusted: an ad is still made from the posted form,
// through ads_from_request().

const ADS_SAVED_MAX = 300;                 // a person's saved ads; the oldest go when there are more
const ADS_SAVED_MAX_BYTES = 200 * 1024;    // one saved form

function ads_saved_id_ok(string $id): bool { return (bool)preg_match('/^[a-f0-9]{12}$/', $id); }

/** This person's folder of saved ads, made when it is not there; '' when it cannot be. */
function ads_saved_dir(array $ctx): string {
    if (!defined('CREATIVES_DIR')) return '';
    $dir = rtrim(CREATIVES_DIR, '/') . '/ads/admin-' . (int)$ctx['user']['id'] . '/saved';
    if (!is_dir($dir) && !@mkdir($dir, 02775, true)) return '';
    return $dir;
}

/**
 * This person's saved ads, newest first: [['id', 'name', 'saved' => unix
 * time, 'listing' => its id, 'label' => the listing as it read when saved,
 * 'here' => whether that listing is in the feed now, 'slides', 'thumb'], …].
 */
function ads_saved_list(mysqli $conn, array $ctx): array {
    if (($dir = ads_saved_dir($ctx)) === '') return [];
    $listings = plan_listings($conn);
    $out = [];
    foreach (glob($dir . '/*.json') ?: [] as $file) {
        $s = json_decode((string)@file_get_contents($file), true);
        if (!is_array($s) || !ads_saved_id_ok((string)($s['id'] ?? ''))) continue;
        $d = is_array($s['data'] ?? null) ? $s['data'] : [];
        $listing = is_array($d['fields'] ?? null) && is_string($d['fields']['listing'] ?? null) ? $d['fields']['listing'] : '';
        $thumb = is_string($d['thumb'] ?? null) && preg_match('~^(https://|/)[^\s"<>]{1,600}$~', $d['thumb']) ? $d['thumb'] : '';
        $out[] = ['id' => $s['id'], 'name' => (string)($s['name'] ?? 'Ad'), 'saved' => (int)($s['saved'] ?? 0),
                  'listing' => $listing, 'label' => is_string($d['label'] ?? null) ? mb_substr($d['label'], 0, 120) : '',
                  'here' => isset($listings[$listing]), 'slides' => is_numeric($d['slides'] ?? null) ? max(1, min(ADS_MAX_SLIDES, (int)$d['slides'])) : 0,
                  'thumb' => $thumb];
    }
    usort($out, fn($a, $b) => $b['saved'] <=> $a['saved']);
    return $out;
}

/** One saved ad: ['id', 'name', 'saved', 'data'], or null. */
function ads_saved_read(array $ctx, string $id): ?array {
    if (!ads_saved_id_ok($id) || ($dir = ads_saved_dir($ctx)) === '') return null;
    $s = json_decode((string)@file_get_contents("{$dir}/{$id}.json"), true);
    return is_array($s) && is_array($s['data'] ?? null) ? ['id' => $id, 'name' => (string)($s['name'] ?? 'Ad'), 'saved' => (int)($s['saved'] ?? 0), 'data' => $s['data']] : null;
}

/** Save one: over $id when it is this person's, else a new one. Its id, or null. */
function ads_saved_write(mysqli $conn, array $ctx, string $id, string $name, array $data): ?string {
    if (($dir = ads_saved_dir($ctx)) === '') return null;
    if (!ads_saved_id_ok($id) || !is_file("{$dir}/{$id}.json")) $id = bin2hex(random_bytes(6));
    $name = mb_substr(trim(preg_replace('/\s+/', ' ', $name)), 0, 80);
    $json = json_encode(['id' => $id, 'name' => $name !== '' ? $name : 'Ad', 'saved' => time(), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || strlen($json) > ADS_SAVED_MAX_BYTES + 1024) return null;
    $tmp = "{$dir}/{$id}.tmp";
    if (file_put_contents($tmp, $json) === false || !rename($tmp, "{$dir}/{$id}.json")) { @unlink($tmp); return null; }
    @chmod("{$dir}/{$id}.json", 0664);
    foreach (array_slice(ads_saved_list($conn, $ctx), ADS_SAVED_MAX) as $old) @unlink("{$dir}/{$old['id']}.json");
    return $id;
}

function ads_saved_delete(array $ctx, string $id): bool {
    if (!ads_saved_id_ok($id) || ($dir = ads_saved_dir($ctx)) === '') return false;
    return @unlink("{$dir}/{$id}.json");
}

/** The form's slots for content slides, in play order, and the most slides an ad has (Presented by included). */
const ADS_SLOTS = ['c1', 'c2', 'c3', 'c4', 'c5'];
const ADS_MAX_SLIDES = 5;

/**
 * The form → the normalised ad, or a sentence saying what is missing. Every
 * posted value is checked: the listing is one in the feed, the broker one on
 * the approved roster, each slide's photo one the site listed for that
 * listing, one of the person's uploads or a stock photo (plan_photo()), the
 * texture one of ads_textures().
 */
function ads_from_request(mysqli $conn, array $ctx, array $in): array|string {
    $size = isset(ads_sizes()[(string)($in['size'] ?? '')]) ? (string)$in['size'] : '970x250';
    $listing = plan_listing($conn, (string)($in['listing'] ?? ''));
    if (!$listing) return 'Choose a listing to see the ad.';
    $roster = plan_agents($conn);
    $agent  = $roster[(int)($in['agent'] ?? 0)] ?? null;
    $agent2 = $roster[(int)($in['agent2'] ?? 0)] ?? null;   // a second broker on the Presented by slide (Nikki, 2026-11-09)
    if ($agent2 && $agent && $agent2['id'] === $agent['id']) $agent2 = null;
    // The Presented by slide is hers to edit (Nikki, 2026-11-28: "the option to edit the 3rd slide with the headshots"): the
    // line above the names, each broker's name and phone as they read on the ad (blank = the profile's), the website line, and
    // the headshots (shown or not, and how large). A name or phone only changes how a CHOSEN broker reads: a name with no
    // broker made a slide of its own for a day, and she dropped it ("that really isn't going to be a thing").
    $pbNames = (array)($in['pb_name'] ?? []); $pbPhones = (array)($in['pb_phone'] ?? []);
    $phones = ads_agent_phones($conn);
    $ags = [];
    foreach ([1 => $agent, 2 => $agent2] as $slot => $x) {
        $name = mb_substr(trim((string)($pbNames[$slot] ?? '')), 0, 60); $phone = mb_substr(trim((string)($pbPhones[$slot] ?? '')), 0, 40);
        if (!$x) continue;
        $u = $x['face_url'] !== '' ? $x['face_url'] : $x['headshot_url'];
        $f = $u !== '' ? mk_photo_file($u) : '';
        $ags[] = ['id' => $x['id'], 'name' => $name !== '' ? $name : $x['name'], 'phone' => $phone !== '' ? $phone : ($phones[$x['id']] ?? ''),
                  'headshot_url' => $u, 'headshot_file' => ($f !== '' && is_file($f)) ? (realpath($f) ?: $f) : null];
    }
    // The form posts pb_form with these; without it (the harness, an older page) the slide reads as it always has.
    $posted = !empty($in['pb_form']);
    $pb = ['label' => $posted ? mb_substr(trim((string)($in['pb_label'] ?? '')), 0, 40) : 'Presented by',
           'site' => $posted ? mb_substr(trim((string)($in['pb_site'] ?? '')), 0, 50) : 'monthaus.com',
           'heads' => $posted ? !empty($in['pb_heads']) : true,
           'head_scale' => max(50, min(140, (int)($in['pb_head_size'] ?? 100))) / 100];
    // The brokers' names, larger or smaller, EACH AD SIZE ITS OWN (2026-11-29: "will need to be able to adjust depending
    // on ad dimensions"): pb_name_size[size], a per cent of the designed name (ads_name_scale()).
    $pb['name_scales'] = [];
    foreach ((array)($in['pb_name_size'] ?? []) as $k => $v) if (isset(ads_sizes()[(string)$k])) $pb['name_scales'][(string)$k] = max(70, min(160, (int)$v)) / 100;
    $share = isset(ads_shares()[(string)($in['share'] ?? '')]) ? (string)$in['share'] : ADS_SHARE_DEFAULT;
    // Classic's Photo size, per ad size: a per cent of the designed photo (100 = as designed); ads_photo_pct() keeps it in bounds.
    $psize = [];
    foreach ((array)($in['psize'] ?? []) as $k => $v) if (isset(ads_sizes()[(string)$k])) $psize[(string)$k] = max(30.0, min(250.0, round((float)$v, 2)));   // two decimals, so 1/3 and 1/2 of the ad land on the pixel
    $style = isset(ads_styles()[(string)($in['style'] ?? '')]) ? (string)$in['style'] : ADS_STYLE_DEFAULT;   // the layout (2026-11-18): Full Bleed unless Classic is asked for

    // Full Bleed's gradient: its size (40 to 160 % of the designed reach) and strength (0 to 150 % of the designed darkness).
    $scrimSize = max(40, min(160, (int)($in['scrim_size'] ?? 100)));
    $scrimStrength = max(0, min(150, (int)($in['scrim_strength'] ?? 100)));
    // The slate's veil over its background picture (2026-11-29): the same two sliders, for the Background (ads_veil()).
    $veilSize = max(40, min(160, (int)($in['bg_size'] ?? 100)));
    $veilStrength = max(0, min(150, (int)($in['bg_strength'] ?? 100)));
    $texture = (string)($in['texture'] ?? ADS_TEXTURE_DEFAULT);
    if (!isset(ads_textures()[$texture])) $texture = ADS_TEXTURE_DEFAULT;
    // The background behind the slate is hers to pick (2026-11-29): any photo in the picker, posted like a slide's as
    // photo[bg] with zoom[bg], fx[bg], fy[bg] ('none' = the plain slate). A page without it names a texture, as before.
    $bg = [];
    $bgIn = is_array($in['photo'] ?? null) ? ($in['photo']['bg'] ?? null) : null;
    if ($bgIn !== null) {
        $bgIn = (string)$bgIn;
        [$bgUrl, $bgFile] = ($bgIn === '' || $bgIn === 'none') ? ['', null] : plan_photo($ctx, $bgIn, $listing);
        $bg = ['texture_url' => $bgUrl, 'texture_file' => $bgFile,
               'texture_fit' => [max(1.0, min(3.0, (float)($in['zoom']['bg'] ?? 1))), max(0, min(100, (int)($in['fx']['bg'] ?? 50))), max(0, min(100, (int)($in['fy']['bg'] ?? 40)))]];
    }
    $hold = max(2.0, min(8.0, round((float)($in['hold'] ?? 4), 1)));
    // The GIF's own options (Nikki, 2026-11-29: the leaderboard "still fuzzy ... what if we removed that 1MB limit just for
    // experimenting"): `gif_scale` 2 = twice the ad's pixels, for sharp type on a high-density screen (at its own size the
    // GIF already matched the true-color slide: the softness was the 728 x 90 pixels themselves); `gif_cap` off = never
    // compressed, whatever it weighs. 2x IS THE DEFAULT since 2026-11-30 (both papers take a 2x file for a 1x spot:
    // "Vail Daily and Aspen Daily have both confirmed they can accommodate 2x sizes. So, let's build this as the
    // default"), still under the cap. The form posts gif_form with its two ticks; without it the GIF is 2x under the cap.
    $gifScale = empty($in['gif_form']) ? 2 : ((int)($in['gif_scale'] ?? 1) === 2 ? 2 : 1);
    $gifCap = empty($in['gif_form']) ? true : !empty($in['gif_cap']);
    // The file name's prefix is the outlet (ADN, VD); the page starts it from the listing's board, and left blank the
    // name has none (Nikki, 2026-11-28: "any Aspen MLS listing = ADN; any Vail MLS listing = VD; other = blank").
    $prefix = mb_substr(preg_replace('/[^A-Za-z0-9]+/', '', (string)($in['prefix'] ?? 'MH')), 0, 12);
    $pre = $prefix !== '' ? $prefix . '_' : '';

    // The slides (Nikki, 2026-11-29: "the option to add more slides, up to 5 total. I should be able to have just image
    // slides with no text (but logo) and be able to keep the same format as the slides prior"): up to five content slides,
    // in the form's slots c1 to c5, each a headline, a headline with the price, or an image alone; then Presented by when
    // it is ticked and a broker is chosen. ADS_MAX_SLIDES in all. Everything a slide has is posted BY SLOT (kind[c2],
    // headline[c2], photo[c2], zoom[agent], …), so a slide keeps its text and photo while others come and go.
    if (!is_array($in['kind'] ?? null)) {
        // A page opened before 2026-11-29 posts the three fixed slides: headline, headline2 + price (frame_price), by kind.
        $old = $in;
        $in['kind'] = ['c1' => 'headline', 'c2' => 'price']; $in['use'] = ['c2' => !empty($old['frame_price']) ? '1' : ''];
        $in['headline'] = ['c1' => (string)($old['headline'] ?? ''), 'c2' => (string)($old['headline2'] ?? '')];
        $in['price'] = ['c2' => (string)($old['price'] ?? '')];
        foreach (['photo', 'zoom', 'fx', 'fy', 'photo2', 'zoom2', 'fx2', 'fy2'] as $n) {
            $v = (array)($old[$n] ?? []);
            $in[$n] = ['c1' => $v['headline'] ?? null, 'c2' => $v['price'] ?? null, 'agent' => $v['agent'] ?? null];
        }
    }
    // The form as it is since the slides were made plain (Nikki, 2026-11-29: "don't worry about explaining what is what
    // and over managing the form. Let's keep it simple: option for Image only, option for logo or no logo, Headline,
    // Text 1, Text 2"): lines_form 3. Every slide posts image[slot] and logo[slot] (ticks) and headline, line1 and line2;
    // kind[slot] is hidden and says only whether Text 2 is drawn as the price (the second slide starts so). Older values
    // of lines_form are pages opened earlier that day (2: a kind chosen by pill and a price box; 1: ticks beside blank boxes).
    $linesForm = (int)($in['lines_form'] ?? 0);
    $plain = $linesForm >= 3;
    $kindsIn = (array)$in['kind']; $use = (array)($in['use'] ?? []); $images = (array)($in['image'] ?? []); $logos = (array)($in['logo'] ?? []);
    $slots = [];
    foreach (ADS_SLOTS as $slot) {
        if ($slot !== 'c1' && empty($use[$slot])) continue;
        $k = (string)($kindsIn[$slot] ?? 'headline');
        if ($plain) $k = !empty($images[$slot]) ? 'image' : ($k === 'price' ? 'price' : 'headline');
        $slots[$slot] = in_array($k, ['headline', 'price', 'image'], true) ? $k : 'headline';
    }
    if (!empty($in['frame_agent']) && $ags) $slots['agent'] = 'agent';
    $slots = array_slice($slots, 0, ADS_MAX_SLIDES, true);

    $heads = (array)($in['headline'] ?? []); $prices = (array)($in['price'] ?? []);
    // Text 1 and Text 2 arrive holding what the listing gives ("so I can just spell out Street instead of St"): left as it
    // is = the listing's own text on every size, as designed (null); edited = her text; emptied = none (''). Without
    // lines_form (a harness) both are the listing's.
    $l1on = (array)($in['l1on'] ?? []); $l2on = (array)($in['l2on'] ?? []); $line1s = (array)($in['line1'] ?? []); $line2s = (array)($in['line2'] ?? []);
    $same = fn(string $a, string $b) => mb_strtoupper(preg_replace('/\s+/u', ' ', trim($a))) === mb_strtoupper(preg_replace('/\s+/u', ' ', trim($b)));
    $line = function (array $on, array $text, string $slot, string $given) use ($linesForm, $same): ?string {
        if ($linesForm < 1) return null;
        $t = mb_substr(trim((string)($text[$slot] ?? '')), 0, 80);
        if ($linesForm === 1) return empty($on[$slot]) ? '' : ($t !== '' ? $t : null);
        return ($t !== '' && $same($t, $given)) ? null : $t;
    };
    $given1 = ads_address_caps($listing); $given2 = ads_specs_caps($listing);   // what the page put in the boxes
    $photos = (array)($in['photo'] ?? []); $zooms = (array)($in['zoom'] ?? []); $fxs = (array)($in['fx'] ?? []); $fys = (array)($in['fy'] ?? []);
    // The sizes with a photo either side of the panel (970 x 90, the Impact) take a second one per slide: photo2[slot] …
    $photos2 = (array)($in['photo2'] ?? []); $zooms2 = (array)($in['zoom2'] ?? []); $fxs2 = (array)($in['fx2'] ?? []); $fys2 = (array)($in['fy2'] ?? []);
    $frames = [];
    foreach ($slots as $slot => $kind) {
        [$url, $file] = plan_photo($ctx, (string)($photos[$slot] ?? ''), $listing);
        [$url2, $file2] = (string)($photos2[$slot] ?? '') !== '' ? plan_photo($ctx, (string)$photos2[$slot], $listing) : ['', null];   // blank = the first photo again
        $text = $kind === 'headline' || $kind === 'price';
        $price = ''; $line2 = $kind === 'headline' ? $line($l2on, $line2s, $slot, $given2) : null;
        if ($kind === 'price' && $plain) {
            // Text 2 of the slide that carries the price: what is in the box (it starts as the list price), drawn as the
            // price; emptied = no second text at all (never the beds and baths in its place).
            $price = mb_substr(trim((string)($line2s[$slot] ?? '')), 0, 80);
            $line2 = '';
        } elseif ($kind === 'price') {
            $priceIn = mb_substr(trim((string)($prices[$slot] ?? '')), 0, 40);
            $price = $priceIn !== '' ? $priceIn : ads_price_for_listing($listing);
        }
        $frames[] = [
            'kind' => $kind, 'slot' => $slot, 'photo_url' => $url, 'photo_file' => $file,
            'zoom' => max(1.0, min(3.0, (float)($zooms[$slot] ?? 1))), 'fx' => max(0, min(100, (int)($fxs[$slot] ?? 50))), 'fy' => max(0, min(100, (int)($fys[$slot] ?? 50))),
            'photo2_url' => $url2, 'photo2_file' => $file2,
            'zoom2' => max(1.0, min(3.0, (float)($zooms2[$slot] ?? 1))), 'fx2' => max(0, min(100, (int)($fxs2[$slot] ?? 50))), 'fy2' => max(0, min(100, (int)($fys2[$slot] ?? 50))),
            'headline' => $text ? mb_substr(trim(str_replace("\r", '', (string)($heads[$slot] ?? ''))), 0, 90) : '',
            'price' => $price,
            'line1' => $text ? $line($l1on, $line1s, $slot, $given1) : null,
            'line2' => $line2,
            'nophoto' => $kind === 'agent' && !empty($in['pb_nophoto']),   // Presented by on the slate alone, the brokers side by side
            'logo' => $plain ? !empty($logos[$slot]) : true,               // each slide with the logo or without ("option for logo or no logo")
        ];
    }

    $preview = max(0, min(count($frames) - 1, (int)($in['frame'] ?? 0)));
    return $bg + [
        'size' => $size, 'style' => $style, 'share' => $share, 'psize' => $psize, 'scrim_size' => $scrimSize, 'scrim_strength' => $scrimStrength, 'veil_size' => $veilSize, 'veil_strength' => $veilStrength, 'texture' => $texture, 'hold' => $hold, 'gif_scale' => $gifScale, 'gif_cap' => $gifCap, 'prefix' => $prefix,
        'listing' => $listing, 'agents' => $ags, 'pb' => $pb, 'frames' => $frames, 'preview' => $preview,
        'name_base' => $pre . ads_slug((string)$listing['address']) . ($style !== ADS_STYLE_DEFAULT ? '_' . $style : ''),
        'name' => $pre . ads_slug((string)$listing['address']) . ($style !== ADS_STYLE_DEFAULT ? '_' . $style : '') . '_' . $size,
    ];
}

