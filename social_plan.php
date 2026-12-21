<?php
/**
 * social_plan.php — Weekly Plans (This Week's Plan until 2026-11-03; the
 * Social Media Plan, Nikki, 2026-11-02): the plan's sample week, Monday to
 * Saturday, with the week's suggested pick for each piece and a button that
 * opens the right template with it preselected. Since 2026-11-03 each piece
 * can be SAVED to the week (inc/plan_store.php): the builder's Save to the
 * week keeps its form, the row then shows what was saved with Edit,
 * Download and Reset (a post piece and a story piece side by side since
 * 2026-11-09, each with its own), the market slot has a Done tick, the week can be
 * marked planned and the next one opened, and the strip at the top shows
 * this week and the four ahead with how many of their eight pieces are
 * ready. Since 2026-11-09 the Content column is a dropdown: a day's piece
 * can be another of the plan's kinds for this week, or Other with typed
 * words (plan_week_slots()); the suggestions follow the choice. The Market
 * Stats row is a list of slides (place + property type, each with its own
 * Story link into the Market Snapshot and its own Done tick; + Add slide,
 * x to remove), suggested two places a week (plan_market_pairs()). The
 * Branding Story bar above the table ticks the days that get a Branding
 * slot this week (plan_branding_days(); Tuesday and Friday until changed).
 * Since 2026-11-12 the Day column is a picker too: a piece can sit under
 * another day of the week, with everything saved for it
 * (plan_slot_set_day()). The picks step through rotations by the ISO week
 * (plan_week(): markets through the Market Snapshot's places, brokers
 * through the approved roster, locations through the offices and areas,
 * hooks through the plan's six), so the same week always suggests the same
 * thing and next week moves on by one; ?week=YYYY-Www looks ahead or back.
 * The listing suggestions are the feed's newest new listing, the highest
 * priced live one and the latest closing. The plan's words and notes sit
 * under the table. Since 2026-11-12 a saved post has a Link in bio button
 * (social_linkinbio.php: its cover on monthaus.com/linkinbio) and a saved
 * story shows its sticker link (bio_plan_dest()). Admins only; the tools are
 * in inc/plan.php. Since 2026-11-30 a Property row has a dropdown of every
 * listing in the feed: the one chosen is the week's own for that day
 * (plan_slot_set_pick()) and the row's buttons open with it; a Video button
 * beside Post and Story opens the Video tool on a new video of that listing
 * (template_video.php?new=1&listing=); and the buttons are small and in one
 * row. The same day a day became able to hold a VIDEO, one of the Video
 * tool's saved videos (plan_item_video()): the Video button names the day
 * (&week=&slot=), so the video is filed with it when saved; ?video=<saved
 * video id> is this page in PLACING mode (the Video tool's Add to Weekly
 * Plan): a bar names the video and every day but Market Stats has a Put it
 * here button. A filed video has Edit video, Link in bio and Reset.
 */
require_once __DIR__ . '/inc/plan.php';
require_once __DIR__ . '/inc/video.php';   // the saved videos (2026-11-30)
require_once __DIR__ . '/inc/admin_tool_shell.php';
$ctx = plan_gate($conn);
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

$week  = plan_week((string)($_GET['week'] ?? ''));
$idx   = $week['index'];
$def   = plan_definition();
$agents = plan_agents($conn);
$withPhoto = array_values(array_filter($agents, fn($a) => mk_photo_file($a['headshot_url']) !== ''));
$locs = plan_locations();
$locPool = array_values(array_filter($locs, fn($l) => in_array($l['kind'], ['office', 'area'], true)));
$angles = ['office', 'team', 'local'];
$cards = market_card_defs();
$listings = plan_listings($conn);
$groups = plan_listing_groups($listings);
$season = plan_seasons()[$week['season']];
$lwords = fn(?array $l) => $l ? (($l['address'] !== '' ? $l['address'] : 'Address withheld') . ', ' . $l['city'] . ($l['agent'] !== '' ? ' · ' . $l['agent'] : '')) : 'Nothing in the feed to suggest';   // no price here (Nikki, 2026-11-09)
$plan  = plan_week_load($week['key']);
$slots = plan_week_slots($plan);   // the week's own content choices (2026-11-09)
$ready = plan_week_ready($plan);
$strip = plan_week_strip($week);
$csrf  = (string)$_SESSION['csrf_token'];
$wq    = '&week=' . rawurlencode($week['key']) . '&slot=';   // appended to a builder link with the slot index
$lq = fn(?array $l, string $v, string $size) => $l ? 'template_property.php?' . http_build_query(['listing' => $l['id'], 'variant' => $v, 'size' => $size]) : '';

// The week's slots, each with its suggestion: [piece words, the pick's words, [[button words, href], …]].
// Since 2026-11-09 a slot's content can be changed for the week (plan_week_slots(); the Content dropdown), so the
// suggestion is built per slot by kind; the nth slot of a kind in the week steps its rotation on by n (two broker
// slots suggest two brokers, two branding slots the season's first and second tagline).
$pickOf = function (array $keys, int $n) use ($groups): ?array {
    $pool = [];
    foreach ($keys as $g) foreach ($groups[$g] ?? [] as $l) if (!isset($pool[$l['id']])) $pool[$l['id']] = $l;
    return array_values($pool)[$n] ?? null;
};
// A Property slot's suggested listing: [the listing or null, the variant its builder opens with, the words].
$propSug = function (array $slot, int $n) use ($pickOf, $lwords): array {
    $v = (string)($slot['variant'] ?? 'featured');
    if ($v === 'new') { $l = $pickOf(['New Listings', 'Listings'], $n); return [$l, 'new', $lwords($l)]; }
    if ($v === 'sold') {
        $l = $pickOf(['Just Sold'], $n); $r = $l ? null : $pickOf(['Rentals'], $n);
        return [$l ?: $r, $l ? 'sold' : 'rental', $l ? 'Just Sold: ' . $lwords($l) : ($r ? 'Rental: ' . $lwords($r) : 'No closing in the last ' . PLAN_CLOSED_DAYS . ' days and no rental in the feed')];
    }
    $l = $pickOf(['Listings', 'New Listings'], $n); return [$l, 'featured', $lwords($l)];
};
// The variant for a listing chosen by hand (the listing dropdown, 2026-11-30): what the listing is decides before the slot does.
$pickVariant = fn(array $l, string $v): string => $l['closed'] ? 'sold' : ((int)$l['is_rental'] ? 'rental' : ($v === 'sold' || $v === 'rental' ? ($l['new'] ? 'new' : 'featured') : $v));
$suggest = function (array $slot, int $n) use ($propSug, $idx, $cards, $pickOf, $lwords, $lq, $season, $week, $withPhoto, $agents, $locPool, $angles, $e): array {
    switch ($slot['type']) {
        case 'property':
            [$l, $v, $words] = $propSug($slot, $n);
            return [$words, $l ? [['Post', $lq($l, $v, 'post')], ['Story', $lq($l, $v, 'story')]] : []];   // the story size starts with the set ticked
        case 'market':
            return ['', []];   // a list of slides, drawn by the row (plan_market_slides(), 2026-11-09)
        case 'branding':
            $t = $season['taglines'][$n % max(1, count($season['taglines']))] ?? $season['taglines'][0];   // the week's nth Branding story takes the nth tagline, round again after the last
            return [$season['name'] . ': "' . str_replace("\n", ' ', $t) . '"', [['Story', 'template_branding.php?season=' . rawurlencode($week['season']) . '&size=story']]];
        case 'location':
            $loc = plan_rotate($locPool, $idx + $n);
            $angle = $loc ? ($loc['kind'] === 'office' ? plan_rotate($angles, intdiv($idx + $n, max(1, count($locPool)))) : plan_rotate(['team', 'local'], intdiv($idx + $n, max(1, count($locPool))))) : 'office';
            return [$loc ? (($loc['kind'] === 'office' ? $loc['label'] . ' office' : $loc['label']) . ' · ' . ['office' => 'the office', 'team' => 'team in place', 'local' => 'local angle'][$angle]) : '',
                    $loc ? [['Story', 'template_location.php?' . http_build_query(['loc' => $loc['key'], 'angle' => $angle, 'size' => 'story'])]] : []];
        case 'broker':
            $broker = plan_rotate($withPhoto ?: array_values($agents), $idx + $n);
            $hooks = plan_hooks(); $hookIdx = count($hooks) ? ((($idx + $n) % count($hooks)) + count($hooks)) % count($hooks) : 0;
            $hook = $broker ? plan_fill($hooks[$hookIdx], ['name' => $broker['name'], 'first' => $broker['first'], 'market' => $broker['market']]) : '';
            return [$broker ? $broker['name'] . ' · ' . $broker['market'] . ' · "' . $hook . '"' : 'No approved broker on the roster',
                    $broker ? [['Story', 'template_broker.php?' . http_build_query(['agent' => $broker['id'], 'hook' => $hookIdx, 'size' => 'story'])], ['Post', 'template_broker.php?' . http_build_query(['agent' => $broker['id'], 'hook' => $hookIdx, 'size' => 'post'])]] : []];
    }
    return ['Made outside the plan tools; tick Done when it is up.', []];   // other
};
// The nth of a kind is counted in the plan's own order (each slot's usual day), not the order on screen: moving a
// piece to another day (the Day picker, 2026-11-12) must not change what the other days suggest.
$homeOrder = array_keys($slots);
usort($homeOrder, fn($a, $b) => [array_search(plan_slot_base($a)['day'], PLAN_DAYS, true), $a >= PLAN_BRANDING_BASE ? 1 : 0, $a] <=> [array_search(plan_slot_base($b)['day'], PLAN_DAYS, true), $b >= PLAN_BRANDING_BASE ? 1 : 0, $b]);
$nthOf = []; $seen = [];
foreach ($homeOrder as $i) { $t = $slots[$i]['type']; $nthOf[$i] = $seen[$t] ?? 0; $seen[$t] = $nthOf[$i] + 1; }
$rows = []; $prop = [];
foreach ($slots as $i => $slot) {
    $n = $nthOf[$i];
    [$pick, $buttons] = $suggest($slot, $n);
    if ($slot['type'] === 'property') {
        // The listing the row works with: the week's own choice while it is in the feed, else the suggestion. $prop[$i] = [listing or null, chosen by hand?, the suggestion's words].
        [$sl] = $propSug($slot, $n);
        $own = plan_listing($conn, (string)($plan['picks'][$i] ?? ''));
        $prop[$i] = [$own ?: $sl, (bool)$own, $pick];
        if ($own) { $v = $pickVariant($own, (string)($slot['variant'] ?? 'featured')); $buttons = [['Post', $lq($own, $v, 'post')], ['Story', $lq($own, $v, 'story')]]; }
    }
    $rows[$i] = [$slot['day'], $slot['words'], $pick, $buttons, $n];
}
$slotOpts = plan_slot_options();
// Placing a saved video (?video=<id>, 2026-11-30): the week's links keep it until a day is chosen.
$place = isset($_GET['video']) ? video_saved_read($ctx, (string)$_GET['video']) : null;
$pq = $place ? '&video=' . rawurlencode($place['id']) : '';
$bioItems = bio_items();   // the Link in Bio covers (inc/linkinbio.php, 2026-11-12): a saved post's row says whether it is in the bio

admin_tool_header([
    'title'   => 'Weekly Plans',
    'hint'    => 'The Social Media Plan: six pieces a week (3 property, 1 market stats, 1 location, 1 broker) plus a Branding story on the days you tick. Open a day\'s piece, make it or change the suggestion, and save it to the week; mark the week planned and go on to the next.',
    'actions' => '<a class="btn btn-outline btn-sm" href="social_media.php"><i class="ti ti-brand-instagram"></i> Social Media</a>'
               . '<a class="btn btn-outline btn-sm" href="agents.php"><i class="ti ti-users"></i> Agent Roster</a>',
    'active'  => 'social',
    'css'     => '
    .pl-strip { display:flex; gap:8px; flex-wrap:wrap; margin:0 0 18px; }
    .pl-strip a { display:flex; flex-direction:column; gap:2px; min-width:118px; padding:9px 13px; border:1px solid #dfe3e8; border-radius:12px; background:#fff; text-decoration:none; color:#1f242c; }
    .pl-strip a:hover { border-color:#4a5566; }
    .pl-strip a.cur { border-color:#4a5566; box-shadow:0 0 0 2px rgba(74,85,102,.18); }
    .pl-strip b { font-size:14px; font-weight:600; }
    .pl-strip small { font-size:12px; color:#6b7a8f; }
    .pl-strip small.done { color:#2f7a4f; font-weight:600; }
    .pl-week { display:flex; align-items:center; gap:14px; margin:0 0 14px; flex-wrap:wrap; }
    .pl-week h2 { font-family:"Public Sans","Helvetica Neue",Helvetica,Arial,sans-serif; font-weight:500; font-size:18px; margin:0; color:#4a5569; }
    .pl-week a { font-size:13px; color:#4a5569; text-decoration:none; border:1px solid #dfe3e8; border-radius:999px; padding:5px 12px; background:#fff; }
    .pl-week a:hover { border-color:#4a5566; }
    .pl-week .pl-this { color:#6b7a8f; font-size:13px; }
    .pl-brand { display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin:0 0 14px; padding:9px 14px; background:#fff; border:1px solid #dfe3e8; border-radius:12px; font-size:13.5px; color:#434b57; }
    .pl-brand-l { font-weight:600; color:#1f242c; margin-right:6px; }
    .pl-brand label { display:inline-flex; align-items:center; gap:5px; padding:4px 10px; border:1px solid #dfe3e8; border-radius:999px; cursor:pointer; color:#6b7a8f; background:#fff; }
    .pl-brand label.on { border-color:#4a5566; color:#1f242c; background:#eceff3; }
    .pl-brand label:hover { border-color:#4a5566; }
    .pl-brand label input { margin:0; }
    .pl-brand-n { margin-left:auto; color:#6b7a8f; font-size:13px; }
    .pl-flash.pl-place { background:#eceff3; border-color:#c9d0d9; color:#1f242c; }
    .pl-flash.pl-place a { margin-left:10px; color:#4a5569; }
    .pl-table td.go button.pl-put { background:#1f5a35; }
    .pl-table td.go button.pl-put:hover { background:#17462a; }
    .pl-flash { background:#e9f3ec; border:1px solid #bfe0c9; color:#1f5a35; border-radius:10px; padding:9px 14px; font-size:13.5px; margin:0 0 14px; }
    .pl-table { width:100%; border-collapse:collapse; background:#fff; border:1px solid #dfe3e8; border-radius:14px; overflow:hidden; }
    .pl-table th, .pl-table td { text-align:left; padding:12px 14px; border-top:1px solid #dfe3e8; vertical-align:top; font-size:14px; }
    .pl-table th { font-size:12px; letter-spacing:.08em; text-transform:uppercase; color:#6b7a8f; font-weight:600; border-top:0; background:#eceff3; }
    .pl-table td.day { font-weight:600; color:#1f242c; white-space:nowrap; width:128px; }
    /* The Day picker (2026-11-12): the day reads as before, a quiet dropdown on every row; the second row of a day repeats it in grey. */
    .pl-day { margin:0; }
    .pl-day select { font:inherit; font-weight:600; color:#1f242c; -webkit-appearance:none; appearance:none; border:1px solid transparent; border-radius:8px; padding:4px 24px 4px 7px; margin:-5px 0 0 -8px; cursor:pointer;
      background:transparent url("data:image/svg+xml;utf8,<svg xmlns=%27http://www.w3.org/2000/svg%27 width=%2711%27 height=%2711%27 viewBox=%270 0 14 14%27><path d=%27M2.5 5l4.5 4.5L11.5 5%27 fill=%27none%27 stroke=%27%239aa5b5%27 stroke-width=%271.8%27/></svg>") no-repeat right 7px center; }
    /* Its own small chevron and room: mh-theme.css makes the shared ones !important, so these say so too, one step more specific. */
    .pl-day select:not([multiple]):not([size]) { padding-right:24px !important; background-position:right 7px center !important;
      background-image:url("data:image/svg+xml;utf8,<svg xmlns=%27http://www.w3.org/2000/svg%27 width=%2711%27 height=%2711%27 viewBox=%270 0 14 14%27><path d=%27M2.5 5l4.5 4.5L11.5 5%27 fill=%27none%27 stroke=%27%239aa5b5%27 stroke-width=%271.8%27/></svg>") !important; }
    .pl-day select:hover, .pl-day select:focus { border-color:#4a5566; background-color:#fff; outline:0; }
    .pl-day select.rep { font-weight:400; color:#9aa5b5; }
    .pl-table td.piece { color:#434b57; white-space:nowrap; width:230px; }
    .pl-kind select { font:inherit; font-size:13.5px; color:#434b57; background:#fff; border:1px solid #dfe3e8; border-radius:8px; padding:5px 8px; max-width:100%; cursor:pointer; }
    .pl-kind select:hover, .pl-kind select:focus { border-color:#4a5566; outline:0; }
    .pl-kind .pl-other { display:flex; gap:6px; margin-top:6px; }
    .pl-kind .pl-other[hidden] { display:none; }
    .pl-kind .pl-other input { font:inherit; font-size:13.5px; flex:1; min-width:0; border:1px solid #dfe3e8; border-radius:8px; padding:5px 8px; }
    .pl-kind .pl-other button { font:inherit; font-size:13px; font-weight:600; color:#4a5569; background:#fff; border:1px solid #dfe3e8; border-radius:999px; padding:5px 11px; cursor:pointer; }
    .pl-kind .pl-other button:hover { border-color:#4a5566; }
    .pl-table td.pick { color:#1f242c; }
    .pl-table td.pick .sug { color:#6b7a8f; }
    .pl-table td.pick .sug b { color:#434b57; font-weight:600; }
    .pl-table td.st { white-space:nowrap; width:120px; }
    .pl-st { display:inline-block; font-size:11.5px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; border-radius:999px; padding:3px 9px; }
    .pl-st.saved { background:#e9f3ec; color:#1f5a35; }
    .pl-st.sug { background:#eceff3; color:#6b7a8f; }
    .pl-st.part { background:#fbf1dc; color:#7a5a1f; }
    .pl-table td.st small { display:block; margin-top:4px; color:#6b7a8f; font-size:12px; }
    .pl-slides { list-style:none; margin:0; padding:0; }
    .pl-slides li { display:flex; align-items:center; gap:10px; padding:3px 0; }
    .pl-slides li + li { border-top:1px dashed #e6e9ee; }
    .pl-slides li.none { color:#6b7a8f; }
    .pl-slides form { display:inline; margin:0; }
    .pl-slides label.tick { cursor:pointer; color:#1f242c; }
    .pl-slides label.tick input { margin-right:6px; vertical-align:-1px; }
    .pl-slides li.done label.tick { color:#6b7a8f; text-decoration:line-through; text-decoration-color:#b8c0cc; }
    .pl-slides .pl-sl-go { font-size:13px; font-weight:600; color:#4a5569; text-decoration:none; white-space:nowrap; }
    .pl-slides .pl-sl-go:hover { text-decoration:underline; }
    .pl-slides .pl-sl-x { margin-left:auto; border:0; background:none; color:#9aa5b5; font-size:18px; line-height:1; padding:0 4px; cursor:pointer; font-family:inherit; }
    .pl-slides .pl-sl-x:hover { color:#4a5566; }
    .pl-sl-add { display:flex; gap:6px; align-items:center; margin-top:8px; flex-wrap:wrap; }
    .pl-sl-add select { font:inherit; font-size:13px; color:#434b57; background:#fff; border:1px solid #dfe3e8; border-radius:8px; padding:4px 7px; max-width:100%; }
    .pl-sl-add button { font:inherit; font-size:13px; font-weight:600; color:#4a5569; background:#fff; border:1px solid #dfe3e8; border-radius:999px; padding:4px 11px; cursor:pointer; }
    .pl-sl-add button:hover { border-color:#4a5566; }
    .pl-table td.pick .pl-slides + .pl-sl-add + .sug { display:block; margin-top:8px; }
    .pl-table td.go { white-space:nowrap; text-align:right; }
    .pl-table td.go a, .pl-table td.go button { display:inline-block; font-size:12px; font-weight:600; line-height:1.3; color:#fff; background:#4a5566; border:1px solid #4a5566; border-radius:999px; padding:3px 10px; text-decoration:none; margin-left:6px; cursor:pointer; font-family:inherit; }   /* small, one row for a day (Nikki, 2026-11-30) */
    .pl-table td.go a:hover, .pl-table td.go button:hover { background:#353e4b; border-color:#353e4b; }
    .pl-table td.go a.soft, .pl-table td.go button.soft { background:#fff; color:#4a5569; border:1px solid #dfe3e8; }
    .pl-table td.go a.soft:hover, .pl-table td.go button.soft:hover { border-color:#4a5566; background:#fff; }
    .pl-table td.go form { display:inline; }
    .pl-go-row { display:flex; justify-content:flex-end; align-items:center; gap:6px; }
    .pl-go-row + .pl-go-row { margin-top:6px; }
    .pl-go-row a, .pl-go-row button { margin-left:0 !important; }
    .pl-pick { margin:0; }
    .pl-pick select { font:inherit; font-size:13.5px; color:#1f242c; background-color:#fff; border:1px solid #dfe3e8; border-radius:8px; padding:5px 8px; width:100%; max-width:520px; cursor:pointer; }
    .pl-pick select:hover, .pl-pick select:focus { border-color:#4a5566; outline:0; }
    .pl-table td.pick .pl-piece + .pl-pick { margin-top:8px; }
    .pl-table td.pick .pl-piece + .pl-piece { margin-top:6px; }
    .pl-table td.pick .pl-piece b { color:#434b57; font-weight:600; }
    .pl-table td.pick .pl-piece + .sug { display:block; margin-top:6px; }
    .pl-table td.go a.pl-inbio { color:#1f5a35; border-color:#bfe0c9; background:#e9f3ec; }
    .pl-table td.pick .pl-stk { display:block; margin-top:4px; font-size:13px; color:#6b7a8f; word-break:break-all; }
    .pl-table td.pick .pl-stk a { color:#4a5569; }
    .pl-stk-copy { font:inherit; font-size:12px; font-weight:600; color:#4a5569; background:#fff; border:1px solid #dfe3e8; border-radius:999px; padding:2px 9px; margin-left:4px; cursor:pointer; }
    .pl-stk-copy:hover { border-color:#4a5566; }
    .pl-table td.go label.tick { font-size:13px; color:#434b57; margin-left:6px; cursor:pointer; }
    .pl-table tr.alt td { border-top-style:dashed; }
    .pl-foot { display:flex; align-items:center; gap:14px; flex-wrap:wrap; margin:16px 0 0; font-size:14px; color:#434b57; }
    .pl-foot form { display:inline; }
    .pl-foot button, .pl-foot a.go { font-size:13px; font-weight:600; color:#fff; background:#4a5566; border:0; border-radius:999px; padding:8px 16px; cursor:pointer; font-family:inherit; text-decoration:none; }
    .pl-foot button:hover, .pl-foot a.go:hover { background:#353e4b; }
    .pl-foot button.soft { background:#fff; color:#4a5569; border:1px solid #dfe3e8; }
    .pl-foot .planned { color:#1f5a35; font-weight:600; }
    .pl-types { display:grid; grid-template-columns:1fr; gap:14px; margin-top:30px; }
    @media (min-width:760px) { .pl-types { grid-template-columns:1fr 1fr; } }
    .pl-type { background:#fff; border:1px solid #dfe3e8; border-radius:14px; padding:16px 18px; }
    .pl-type h3 { font-family:"Cormorant Garamond",Georgia,serif; font-weight:500; font-size:22px; margin:0 0 2px; color:#1f242c; }
    .pl-type .freq { font-size:12px; letter-spacing:.08em; text-transform:uppercase; color:#55637a; margin:0 0 8px; }
    .pl-type p, .pl-type li { font-size:14px; color:#434b57; margin:0 0 6px; line-height:1.5; }
    .pl-type ul { margin:0; padding-left:18px; }
    .pl-type a.tool { font-size:13px; font-weight:600; color:#4a5569; text-decoration:none; }
    .pl-type a.tool:hover { text-decoration:underline; }
    .pl-rot { margin-top:26px; font-size:13px; color:#6b7a8f; line-height:1.6; }
    .pl-rot b { color:#434b57; font-weight:600; }
    @media (max-width:760px) { .pl-table td.piece, .pl-table td.day, .pl-table td.st { white-space:normal; width:auto; } .pl-table td.go { text-align:left; } .pl-table td.go a, .pl-table td.go button { margin:4px 6px 0 0; } .pl-go-row { justify-content:flex-start; } }
    ',
]);
// The Content dropdown (2026-11-09): a plan kind saves at once (a confirm when the day has a saved piece or a Done
// tick, which the change drops); Other opens the words box and saves on its button.
?>
<script>
function plBrandDay(box) {
  if (!box.checked && box.dataset.saved === '1' && !confirm('That day has a Branding story saved. Drop it and take the day out?')) { box.checked = true; return; }
  box.form.submit();
}
function plCopyLink(btn) {
  // A sticker link or a whole caption (2026-11-12): data-link is the text. Without the clipboard, a hidden box is selected and copied (a caption has line breaks, which prompt() would drop).
  var text = btn.dataset.link;
  var done = function () { var w = btn.textContent; btn.textContent = 'Copied'; setTimeout(function () { btn.textContent = w; }, 1400); };
  var byHand = function () {
    var t = document.createElement('textarea'); t.value = text; t.setAttribute('readonly', ''); t.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
    document.body.appendChild(t); t.select();
    try { if (document.execCommand('copy')) done(); else prompt('Copy this:', text); } catch (e) { prompt('Copy this:', text); }
    t.remove();
  };
  if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, byHand);
  else byHand();
}
function plKind(sel) {
  var other = sel.form.querySelector('.pl-other');
  if (sel.value === 'other') { other.hidden = false; other.querySelector('input').focus(); return; }
  other.hidden = true;
  if (sel.value === sel.dataset.was) return;
  if (sel.dataset.saved === '1' && !confirm('Changing the content drops what is saved for this day. Go on?')) { sel.value = sel.dataset.was; if (sel.value === 'other') other.hidden = false; return; }
  sel.form.submit();
}
</script>
<?php
$sv = (string)($_GET['saved'] ?? ''); $cl = (string)($_GET['cleared'] ?? ''); $mv = (string)($_GET['moved'] ?? '');
$flashSlot = $sv !== '' ? (int)$sv : ($cl !== '' ? (int)$cl : ($mv !== '' ? (int)$mv : -1));
$dayWords = fn(int $i) => isset($slots[$i]) ? $slots[$i]['day'] . '\'s ' . $slots[$i]['words'] : '';
?>
    <div class="pl-strip">
      <?php foreach ($strip as $w): $n = plan_week_ready($w['plan']); ?>
      <a href="social_plan.php?week=<?= $e($w['key']) ?><?= $e($pq) ?>" class="<?= $w['key'] === $week['key'] ? 'cur' : '' ?>">
        <b><?= $w['is_this'] ? 'This week' : ($w['ahead'] === 1 ? 'Next week' : ($w['ahead'] < 0 ? 'Past' : 'In ' . $w['ahead'] . ' weeks')) ?></b>
        <small><?= $e($w['short']) ?></small>
        <small class="<?= $w['plan']['status'] === 'planned' ? 'done' : '' ?>"><?= $w['plan']['status'] === 'planned' ? 'Planned ✓' : ($n ? $n . ' of ' . count(plan_week_slots($w['plan'])) . ' ready' : 'Nothing saved') ?></small>
      </a>
      <?php endforeach; ?>
    </div>
    <div class="pl-week">
      <a href="social_plan.php?week=<?= $e($week['prev']) ?><?= $e($pq) ?>">‹ Previous week</a>
      <h2>Week of <?= $e($week['label']) ?></h2>
      <a href="social_plan.php?week=<?= $e($week['next']) ?><?= $e($pq) ?>">Next week ›</a>
      <?php if ($week['key'] !== $week['this']): ?><a href="social_plan.php<?= $pq !== '' ? '?' . $e(ltrim($pq, '&')) : '' ?>">This week</a><?php else: ?><span class="pl-this">This week · <?= $e($season['name']) ?> season</span><?php endif; ?>
    </div>
    <?php $bdays = plan_branding_days($plan); $bsaved = []; foreach ($bdays as $d) { $bi = plan_branding_slot_id($d); $bsaved[$d] = isset($plan['items'][$bi]) && (!empty($plan['items'][$bi]['form']) || !empty($plan['items'][$bi]['done'])); } ?>
    <form method="post" action="plan_save.php" class="pl-brand" id="plBrand"><input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>"><input type="hidden" name="plan_week" value="<?= $e($week['key']) ?>"><input type="hidden" name="plan_action" value="branding_days">
      <span class="pl-brand-l">Branding Story</span>
      <?php foreach (PLAN_DAYS as $d): $on = in_array($d, $bdays, true); ?>
      <label class="<?= $on ? 'on' : '' ?>"><input type="checkbox" name="days[]" value="<?= $e($d) ?>"<?= $on ? ' checked' : '' ?> data-saved="<?= !empty($bsaved[$d]) ? 1 : 0 ?>" onchange="plBrandDay(this)"> <?= $e(substr($d, 0, 3)) ?></label>
      <?php endforeach; ?>
      <span class="pl-brand-n"><?= count($bdays) ?> <?= count($bdays) === 1 ? 'story' : 'stories' ?> this week</span>
    </form>
    <?php if ($flashSlot >= 0 && isset($slots[$flashSlot])): ?>
    <p class="pl-flash"><?= $sv !== '' ? 'Saved to the week: ' . $e($dayWords($flashSlot)) . '.' : ($mv !== '' ? 'Moved to ' . $e($slots[$flashSlot]['day']) . ': ' . $e($slots[$flashSlot]['words']) . '.' : 'Back to the suggestion: ' . $e($dayWords($flashSlot)) . '.') ?></p>
    <?php endif; ?>
    <?php if ($place): ?>
    <p class="pl-flash pl-place">Choose the day for the video <b><?= $e($place['name']) ?></b>: press Put it here on its day. <a href="social_plan.php?week=<?= $e(rawurlencode($week['key'])) ?>">Cancel</a></p>
    <?php elseif (isset($_GET['video'])): ?>
    <p class="pl-flash pl-place">That video is not in your Saved videos any more.</p>
    <?php endif; ?>
    <table class="pl-table">
      <thead><tr><th>Day</th><th>Content</th><th>Suggestion, or what is saved</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php $hid0 = fn(int $i) => '<input type="hidden" name="csrf_token" value="' . $e($csrf) . '"><input type="hidden" name="plan_week" value="' . $e($week['key']) . '"><input type="hidden" name="plan_slot" value="' . $i . '">';
      $prevDay = ''; foreach ($rows as $i => [$day, $piece, $pick, $buttons, $nth]):
        $slot = $slots[$i]; $item = $plan['items'][$i] ?? null; $tool = plan_slot_tool($slot);
        $pieces = plan_item_pieces($item); $video = plan_item_video($item); $done = $item && !empty($item['done']);   // a post and a story piece per slot (2026-11-09), and a video (2026-11-30)
        $saved = $pieces || $video;
        if ($video && (int)$video['uid'] === (int)$ctx['user']['id'] && ($vnow = video_saved_read($ctx, $video['id']))) { $video['name'] = $vnow['name']; $video['secs'] = (float)($vnow['data']['secs'] ?? $video['secs']); }   // as the video is now
        $videoLine = $video ? '<div class="pl-piece"><b>Video:</b> ' . $e($video['name']) . ((float)$video['secs'] > 0 ? ' · ' . $e(video_seconds_text((float)$video['secs'])) : '') . '</div>' : '';
        // The video's own buttons, and in placing mode the day's Put it here.
        $videoRow = '';
        if ($video) {
            $vbio = bio_find_video($video['id'], $bioItems);
            $videoRow = '<div class="pl-go-row"><a href="template_video.php?open=' . $e(rawurlencode($video['id'])) . '">Edit video ›</a>'
                      . '<a class="soft' . ($vbio ? ' pl-inbio' : '') . '" href="social_linkinbio.php?video=' . $e(rawurlencode($video['id'])) . '">' . ($vbio ? 'In bio ✓' : 'Link in bio ›') . '</a>'
                      . '<form method="post" action="plan_save.php" onsubmit="return confirm(\'Take the video off this day? It stays in Saved videos.\')">' . $hid0($i) . '<input type="hidden" name="plan_action" value="clear"><input type="hidden" name="plan_piece" value="video"><button type="submit" class="soft">Reset</button></form></div>';
        }
        $putRow = ($place && $slot['type'] !== 'market' && ($video['id'] ?? '') !== $place['id'])
            ? '<div class="pl-go-row"><form method="post" action="plan_save.php"' . ($video ? ' onsubmit="return confirm(\'This day has another video. Put this one here instead?\')"' : '') . '>' . $hid0($i) . '<input type="hidden" name="plan_action" value="video"><input type="hidden" name="video" value="' . $e($place['id']) . '"><button type="submit" class="pl-put">Put it here</button></form></div>' : '';
        $isMarket = $slot['type'] === 'market';
        $mslides = $isMarket ? plan_market_slides($item, $idx, $nth) : []; $msaved = $isMarket && $item && isset($item['slides']);
        $mdone = count(array_filter($mslides, fn($x) => !empty($x['done'])));
        if ($isMarket) { $done = $mslides && $mdone === count($mslides); }
        $hid = '<input type="hidden" name="csrf_token" value="' . $e($csrf) . '"><input type="hidden" name="plan_week" value="' . $e($week['key']) . '"><input type="hidden" name="plan_slot" value="' . $i . '">';
        // A Property day's listing (2026-11-30): the suggestion first, then every listing in the feed by group; the choice is the week's own and the buttons open with it.
        $isProp = $slot['type'] === 'property'; $pickSel = ''; $videoHref = '';
        if ($isProp) {
            [$pl, $picked, $sugWords] = $prop[$i];
            $pickSel = '<form method="post" action="plan_save.php" class="pl-pick">' . $hid . '<input type="hidden" name="plan_action" value="pick"><select name="listing" onchange="this.form.submit()" aria-label="' . $e($day) . ' listing">'
                     . '<option value="">Suggested: ' . $e($sugWords) . '</option>';
            foreach ($groups as $gname => $group) {
                $pickSel .= '<optgroup label="' . $e($gname) . '">';
                foreach ($group as $gl) $pickSel .= '<option value="' . $e($gl['id']) . '"' . ($picked && $gl['id'] === $pl['id'] ? ' selected' : '') . '>' . $e($lwords($gl)) . '</option>';
                $pickSel .= '</optgroup>';
            }
            $pickSel .= '</select></form>';
            if ($pl) $videoHref = 'template_video.php?' . http_build_query(['new' => 1, 'listing' => $pl['id'], 'week' => $week['key'], 'slot' => $i]);   // a reel or video story of the day's listing, filed with the day when it is saved (2026-11-30)
        } elseif ($tool === '') {
            $videoHref = 'template_video.php?' . http_build_query(['new' => 1, 'week' => $week['key'], 'slot' => $i]);   // an Other day's piece may be a video too
        }
        if ($video) $videoHref = '';   // the day has its video ?>
        <tr<?= $day === $prevDay ? ' class="alt"' : '' ?>>
          <td class="day">
            <form method="post" action="plan_save.php" class="pl-day"><?= $hid ?><input type="hidden" name="plan_action" value="day">
              <select name="day" class="<?= $day === $prevDay ? 'rep' : '' ?>" onchange="this.form.submit()" aria-label="Day for <?= $e($piece) ?>" title="Move this piece to another day">
                <?php foreach (PLAN_DAYS as $d): $taken = $i >= PLAN_BRANDING_BASE && $d !== $day && isset($slots[plan_branding_slot_id($d)]);   // one Branding story a day ?>
                <option value="<?= $e($d) ?>"<?= $d === $day ? ' selected' : '' ?><?= $taken ? ' disabled' : '' ?>><?= $e($d) ?></option>
                <?php endforeach; ?>
              </select>
            </form>
          </td>
          <td class="piece">
            <form method="post" action="plan_save.php" class="pl-kind"><input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>"><input type="hidden" name="plan_week" value="<?= $e($week['key']) ?>"><input type="hidden" name="plan_slot" value="<?= $i ?>"><input type="hidden" name="plan_action" value="kind">
              <?php $cur = plan_slot_option_key($slot); $usual = plan_slot_option_key(plan_slot_base($i)); ?>
              <select name="slot_kind" data-was="<?= $e($cur) ?>" data-saved="<?= $saved || $done ? 1 : 0 ?>" onchange="plKind(this)" aria-label="<?= $e($day) ?> content">
                <?php foreach ($slotOpts as $k => $o): ?><option value="<?= $e($k) ?>"<?= $k === $cur ? ' selected' : '' ?>><?= $e($o['words']) ?><?= $k === $usual ? ' *' : '' ?></option><?php endforeach; ?>
              </select>
              <span class="pl-other"<?= $cur === 'other' ? '' : ' hidden' ?>><input type="text" name="slot_words" maxlength="80" placeholder="What is it?" value="<?= $e($cur === 'other' ? $slot['words'] : '') ?>" aria-label="Other content"><button type="submit" class="soft">Save</button></span>
            </form>
          </td>
          <td class="pick">
            <?php if ($isMarket): ?>
              <ul class="pl-slides">
                <?php foreach ($mslides as $k => $sl): ?>
                <li<?= !empty($sl['done']) ? ' class="done"' : '' ?>>
                  <form method="post" action="plan_save.php"><?= $hid ?><input type="hidden" name="plan_action" value="slides"><input type="hidden" name="slide_action" value="<?= !empty($sl['done']) ? 'undone' : 'done' ?>"><input type="hidden" name="slide" value="<?= $k ?>">
                    <label class="tick"><input type="checkbox" onchange="this.form.submit()"<?= !empty($sl['done']) ? ' checked' : '' ?>> <?= $e(plan_market_slide_words($sl)) ?></label></form>
                  <a href="<?= $e(plan_market_slide_link($sl)) ?>" class="pl-sl-go">Story ›</a>
                  <form method="post" action="plan_save.php"><?= $hid ?><input type="hidden" name="plan_action" value="slides"><input type="hidden" name="slide_action" value="remove"><input type="hidden" name="slide" value="<?= $k ?>"><button type="submit" class="pl-sl-x" title="Remove this slide" aria-label="Remove this slide">×</button></form>
                </li>
                <?php endforeach; ?>
                <?php if (!$mslides): ?><li class="none">No slides this week</li><?php endif; ?>
              </ul>
              <form method="post" action="plan_save.php" class="pl-sl-add"><?= $hid ?><input type="hidden" name="plan_action" value="slides"><input type="hidden" name="slide_action" value="add">
                <select name="place" aria-label="Place"><?php foreach ($cards as $k => $d): ?><option value="<?= $e($k) ?>"><?= $e($d['title']) ?></option><?php endforeach; ?></select>
                <select name="ptype" aria-label="Property type"><?php foreach (market_card_ptypes() as $k => $t): ?><option value="<?= $e($k) ?>" title="<?= $e($t) ?>"><?= $e(plan_market_ptype_short($k)) ?></option><?php endforeach; ?></select>
                <button type="submit">+ Add slide</button>
              </form>
              <?php if ($msaved): ?><span class="sug"><b>Suggestion was:</b> <?= $e(implode(', ', array_map(fn($x) => plan_market_slide_words($x), plan_market_slides_suggest($idx, $nth)))) ?></span><?php endif; ?>
            <?php elseif ($saved): ?>
              <?php foreach ($pieces as $b => $pc): ?>
              <div class="pl-piece"><b><?= $b === 'story' ? 'Story' : 'Post' ?>:</b> <?= $e($pc['summary'] ?? '') ?>
                <?php if (trim((string)($pc['caption'] ?? '')) !== ''): // the caption is not shown (Nikki, 2026-11-12: "it is taking up too much space"): a button copies all of it ?>
                <button type="button" class="pl-stk-copy" data-link="<?= $e(trim((string)$pc['caption'])) ?>" onclick="plCopyLink(this)">Copy caption</button>
                <?php endif; ?>
                <?php if ($b === 'story' && ($stk = bio_plan_dest($conn, (string)($item['kind'] ?? ''), (array)$pc['form'])) !== ''): // a story carries its own link sticker (2026-11-12): the address to paste into it ?>
                <span class="pl-stk">Sticker link: <a href="<?= $e($stk) ?>" target="_blank" rel="noopener"><?= $e(preg_replace('~^https://~', '', $stk)) ?></a> <button type="button" class="pl-stk-copy" data-link="<?= $e($stk) ?>" onclick="plCopyLink(this)">Copy</button></span>
                <?php endif; ?></div>
              <?php endforeach; ?>
              <?= $videoLine ?>
              <?php if ($isProp): ?><?= $pickSel ?><?php elseif ($tool !== ''): ?><span class="sug"><b>Suggestion was:</b> <?= $e($pick) ?></span><?php endif; ?>
            <?php elseif ($isProp): ?>
              <?= $pickSel ?>
            <?php else: ?>
              <?= $e($pick) ?>
            <?php endif; ?>
          </td>
          <td class="st">
            <?php if ($isMarket): ?>
              <?php if ($done): ?><span class="pl-st saved">Done</span><?php elseif ($mdone): ?><span class="pl-st part"><?= $mdone ?> of <?= count($mslides) ?> done</span><?php else: ?><span class="pl-st sug"><?= $msaved ? count($mslides) . ' slides' : 'Suggested' ?></span><?php endif; ?>
              <?php if ($msaved): ?><small><?= $e(plan_when((string)($item['saved_at'] ?? ''))) ?></small><?php endif; ?>
            <?php elseif ($saved || $done): ?><span class="pl-st saved"><?= $done && !$saved ? 'Done' : 'Saved' ?></span><small><?= $e(plan_when((string)($item['saved_at'] ?? ''))) ?></small>
            <?php elseif ($isProp && $prop[$i][1]): ?><span class="pl-st part">Picked</span>
            <?php else: ?><span class="pl-st sug">Suggested</span><?php endif; ?>
          </td>
          <td class="go">
            <?php if ($isMarket): ?>
              <?php if ($msaved): ?><form method="post" action="plan_save.php" onsubmit="return confirm('Drop this week\'s slides and go back to the suggestion?')"><?= $hid ?><input type="hidden" name="plan_action" value="clear"><button type="submit" class="soft">Reset</button></form><?php endif; ?>
            <?php elseif ($tool === ''): ?>
              <?= $putRow ?><?= $videoRow ?>
              <?php foreach ($buttons as [$w, $href]): ?><a href="<?= $e($href) ?>"><?= $e($w) ?> ›</a><?php endforeach; ?>
              <?php if ($videoHref !== ''): ?><a href="<?= $e($videoHref) ?>">Video ›</a><?php endif; ?>
              <form method="post" action="plan_save.php"><input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>"><input type="hidden" name="plan_week" value="<?= $e($week['key']) ?>"><input type="hidden" name="plan_slot" value="<?= $i ?>"><input type="hidden" name="plan_action" value="done"><input type="hidden" name="done" value="<?= $done ? 0 : 1 ?>">
                <label class="tick"><input type="checkbox" onchange="this.form.submit()"<?= $done ? ' checked' : '' ?>> Done</label></form>
            <?php else: ?>
              <?= $putRow ?>
              <?php // One line per piece: a saved post or story has Edit, Download and Reset of its own; an unsaved one its suggestion button (2026-11-09)
              $byBucket = []; foreach ($buttons as [$w, $href]) $byBucket[$w === 'Story' ? 'story' : 'post'] = [$w, $href];
              foreach (['post', 'story'] as $b): $pc = $pieces[$b] ?? null; ?>
                <?php if ($pc): ?>
                <div class="pl-go-row">
                  <a href="<?= $e($tool . '?week=' . rawurlencode($week['key']) . '&slot=' . $i . '&piece=' . $b) ?>">Edit <?= $b ?> ›</a>
                  <form method="post" action="plan_export.php"><?= $hid ?><input type="hidden" name="plan_piece" value="<?= $b ?>"><button type="submit" class="soft"><?= (int)($pc['frames'] ?? 1) > 1 ? 'ZIP' : 'PNG' ?></button></form>
                  <form method="post" action="plan_save.php" onsubmit="return confirm('Drop the saved <?= $b ?> for this day?')"><?= $hid ?><input type="hidden" name="plan_action" value="clear"><input type="hidden" name="plan_piece" value="<?= $b ?>"><button type="submit" class="soft">Reset</button></form>
                </div>
                <?php if ($b === 'post'): $inBio = bio_find_plan($week['key'], $i, $bioItems); // the post's cover on monthaus.com/linkinbio (2026-11-12); stories have their sticker ?>
                <div class="pl-go-row"><a class="soft<?= $inBio ? ' pl-inbio' : '' ?>" href="social_linkinbio.php?week=<?= $e(rawurlencode($week['key'])) ?>&amp;slot=<?= $i ?>"><?= $inBio ? 'In bio ✓' : 'Link in bio ›' ?></a></div>
                <?php endif; ?>
                <?php endif; ?>
              <?php endforeach; ?>
              <?= $videoRow ?>
              <?php // What is still to make, in one row: Post and Story until each is saved, and Video for a Property day (2026-11-30)
              $make = []; foreach (['post', 'story'] as $b) if (empty($pieces[$b]) && isset($byBucket[$b])) $make[] = [$byBucket[$b][0], $byBucket[$b][1] . $wq . $i];
              if ($videoHref !== '') $make[] = ['Video', $videoHref];
              if ($make): ?>
              <div class="pl-go-row"><?php foreach ($make as [$w, $href]): ?><a href="<?= $e($href) ?>"><?= $e($w) ?> ›</a><?php endforeach; ?></div>
              <?php endif; ?>
              <?php if (!$buttons && !$pieces): ?><a href="<?= $e($tool . '?week=' . rawurlencode($week['key']) . '&slot=' . $i) ?>" class="soft">Choose ›</a><?php endif; ?>
            <?php endif; ?>
          </td>
        </tr>
      <?php $prevDay = $day; endforeach; ?>
      </tbody>
    </table>
    <div class="pl-foot">
      <span><?= $ready ?> of <?= count($slots) ?> pieces ready<?= $plan['updated_at'] !== '' ? ' · last saved ' . $e(plan_when($plan['updated_at'])) : '' ?></span>
      <?php if ($plan['status'] === 'planned'): ?>
        <span class="planned">This week is planned ✓</span>
        <form method="post" action="plan_save.php"><input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>"><input type="hidden" name="plan_week" value="<?= $e($week['key']) ?>"><input type="hidden" name="plan_action" value="status"><input type="hidden" name="status" value="open"><button type="submit" class="soft">Reopen</button></form>
        <a class="go" href="social_plan.php?week=<?= $e($week['next']) ?>">Plan next week ›</a>
      <?php else: ?>
        <form method="post" action="plan_save.php"><input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>"><input type="hidden" name="plan_week" value="<?= $e($week['key']) ?>"><input type="hidden" name="plan_action" value="status"><input type="hidden" name="status" value="planned"><button type="submit"<?= $ready < count($slots) ? ' onclick="return confirm(\'' . (count($slots) - $ready) . ' of the ' . count($slots) . ' pieces are not saved yet. Mark the week planned anyway?\')"' : '' ?>>Mark this week planned</button></form>
      <?php endif; ?>
    </div>

    <div class="pl-types">
      <?php foreach ($def as $k => $d): ?>
      <div class="pl-type">
        <h3><?= $e($d['name']) ?></h3>
        <p class="freq"><?= $e($d['per_week']) ?></p>
        <p><?= $e($d['what']) ?></p>
        <?php if ($d['notes']): ?><ul><?php foreach ($d['notes'] as $n): ?><li><?= $e($n) ?></li><?php endforeach; ?></ul><?php endif; ?>
        <p style="margin-top:10px"><a class="tool" href="<?= $e($d['tool']) ?>">Open the <?= $e($k === 'market' ? 'Market Snapshot' : $d['name']) ?> tool ›</a></p>
      </div>
      <?php endforeach; ?>
    </div>

    <p class="pl-rot">
      <b>How the suggestions rotate.</b> Market Stats take two places a week, both property types each (Aspen + Snowmass Village, then Basalt + Carbondale, Glenwood Springs + Missouri Heights, Woody Creek + Old Snowmass, then the other markets' counties in pairs),
      brokers through the <?= count($withPhoto) ?> approved agents with a headshot by name, locations through the <?= count($locPool) ?> offices and areas, hooks through the plan's six,
      and the branding season follows the calendar. Each is one week on from the week before, so a week always suggests the same thing whenever you look at it. A saved piece keeps what you chose; Reset returns the day to its suggestion.
    </p>
<?php admin_tool_footer();
