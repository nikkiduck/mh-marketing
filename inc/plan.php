<?php
/**
 * inc/plan.php — the Social Media Plan templates on the admin side (Nikki,
 * 2026-11-02): a series of admin-only tools built on the Instagram template
 * foundation (inc/social.php, inc/social_render.php) that follow Nikki's
 * "Mont Haus Social Media Plan" (the docx of 2026-11-02; its words are in
 * plan_definition() and docs/HANDOFF-social-plan.md): eight pieces a week,
 * three property posts and stories, a market stats story, a location
 * feature, a broker feature and two branding stories.
 *
 *   social_plan.php          the plan: this week's six days, each with the
 *                            rotation's pick and a button to its tool
 *   template_property.php    Property post + SET (a multi-frame slideshow at
 *                            any size, a story or a carousel, downloaded as a
 *                            ZIP of PNGs), from EVERY Mont Haus listing in the
 *                            feed, not one agent's
 *   template_broker.php      Broker Feature: a hook with the broker's name
 *                            and market swapped in, their headshot or a
 *                            lifestyle shot, post or story
 *   template_location.php    Location Feature: an office, an area or a town;
 *                            the office or a view, the team based there, or
 *                            a local real estate angle
 *   template_branding.php    Branding: the seasonal taglines on a stock photo
 *   plan_render.php          POST → one frame as HTML, for the preview
 *   plan_export.php          POST → the PNG, or the story set as a ZIP
 *   plan_photos.php          GET  → the photos to pick from, by subject
 *
 * Every page and endpoint is the super admin's only (require_role('super_admin'), 2026-11-03; admin before) and acts in
 * the admin's OWN social context (social_context() with ?preview=admin, as
 * General Social does): the uploads are the person's (users.id), the stock
 * library is shared, the export copies go to CREATIVES_DIR/social/admin-<uid>/.
 * The portal's upload, delete and asset endpoints are reused unchanged
 * through social_url(). The pictures are drawn by social_render() wherever
 * the existing look fits (full photo, centred words) and by
 * plan_render_split() (inc/plan_render.php) for the split layout the broker
 * and location features add: the photo on top, the words on the ground
 * below, an optional row of the team's faces. ONE render path per picture,
 * as everywhere: the preview iframe and Chromium's PNG are the same HTML.
 */
require_once __DIR__ . '/social.php';
require_once __DIR__ . '/captions.php';   // the Suggested Caption (2026-11-12)
require_once __DIR__ . '/plan_render.php';
require_once __DIR__ . '/plan_agent_render.php';   // the Featured Agent designs (2026-11-02 evening)
require_once __DIR__ . '/boards.php';          // mk_areas(): the website's Communities, the locations and the brokers' markets
require_once __DIR__ . '/market_data.php';     // market_card_defs(): the Market Snapshot's places, for the stats rotation
require_once __DIR__ . '/plan_store.php';      // the Weekly Plans store: saved pieces per week (2026-11-03)
require_once __DIR__ . '/cutout.php';          // the broker cutouts: found by the headshot's name, made by remove.bg on upload (2026-11-05)
require_once __DIR__ . '/own_logo.php';        // a person's own logo on the opening and closing cards (2026-12-07)
require_once __DIR__ . '/presenters.php';      // a headshot on the opening card, Presented by on a set's closing card (2026-12-07)
require_once __DIR__ . '/linkinbio.php';       // the Link in Bio store: the covers on monthaus.com/linkinbio (2026-11-12)

const PLAN_NEW_DAYS    = 21;   // a listing is "new" this long after the feed first saw it (or its new_listing change)
const PLAN_CLOSED_DAYS = 30;   // a closing stays in the Just Sold list this long (the agents' tools keep the same since 2026-12-25: SOCIAL_CLOSED_DAYS)
const PLAN_MAX_FRAMES  = 10;   // photos in a set: the cover plus up to 9 more, the end card extra (9 until 2026-11-28; ten is a video's limit, so a video opened as a post keeps every photo)
const PLAN_FRAME_TEXT_MAX = 140;  // a set photo's own text (2026-12-13), as a video photo's
const PLAN_TEXT1_MAX   = 160;  // Text 1 takes line breaks since 2026-11-11 (up to four rows); the other lines stay one line of 90

// ── Access ───────────────────────────────────────────────────────────────────

/**
 * The admin-side look of the plan builders (Nikki, 2026-11-02, "just for me,
 * the admin"): smaller pills, lighter numbers in the step circles, room
 * between a dropdown and the row under it, and the logo sliders. Passed as
 * `css` to admin_tool_header() by the four template pages; the agents' tools
 * keep social.css as it is.
 */
function plan_admin_css(): string {
    return '
    .sp-step-h span { color:#d6dee8; }
    .sp-pillopt span { padding:4px 11px; font-size:12.5px; border-width:1.5px; }
    .sp-look { margin-top:9px; gap:6px; }
    .sp-look-l { font-size:13px; min-width:98px; }
    /* Elements (2026-11-12): the badge, the logo and the watermark as three groups, a rule between them; the dropdown of the badge label sits in its row. */
    .sp-look-rule { margin-top:16px; padding-top:14px; border-top:1px solid #e6e9ee; }
    .sp-inline { flex:0 1 230px; margin:0; }
    .sp-inline select, .sp-inline input { margin-top:0; }
    .sp-look[hidden] { display:none; }
    .sp-field + .sp-look, .sp-two + .sp-look, .sp-field + .sp-hint, .sp-two + .sp-hint, .sp-look + .sp-team { margin-top:18px; }
    .sp-set { margin-top:18px; }
    .sp-ranges { display:grid; grid-template-columns:1fr; gap:4px 18px; margin-top:12px; padding:10px 12px 8px; background:#f6f7f9; border-radius:10px; }
    @media (min-width:640px) { .sp-ranges { grid-template-columns:1fr 1fr; } }
    .sp-range { display:flex; align-items:center; gap:10px; font-size:12.5px; color:#6b7a8f; margin:0; }
    .sp-range input[type=range] { flex:1; min-width:0; accent-color:#4a5569; }
    .sp-range output { min-width:40px; text-align:right; color:#1f242c; font-variant-numeric:tabular-nums; }
    .sp-reset { background:none; border:0; padding:4px 0 0; font:inherit; font-size:12.5px; text-align:left; }
    .sp-btn-soft { background:#fff; color:#4a5569; border:1.5px solid #dfe3e8; }
    .sp-btn-soft:hover { border-color:#4a5566; background:#fff; }
    .sp-actions { gap:8px 10px; }
    .sp-actions .sp-btn, .sp-cap-btn .sp-btn { font-size:14px; padding:9px 18px; border:1.5px solid transparent; }
    .sp-cap-btn { display:flex; flex-wrap:wrap; justify-content:center; gap:8px; }
    .sp-tabbtn { font:inherit; font-size:12.5px; padding:4px 11px; border:1.5px dashed #c9d0da; border-radius:999px; background:#fff; color:#4a5569; cursor:pointer; }
    .sp-tabbtn:hover { border-color:#4a5566; }
    .sp-tabhint { flex-basis:100%; text-align:center; font-size:12.5px; color:#6b7a8f; margin:2px 0 0; }
    /* The text of one photo of a set and Suggest Texts, under the frame tabs (2026-12-13). */
    .sp-frametext { max-width:360px; margin:10px auto 0; text-align:center; }
    .sp-frametext[hidden] { display:none !important; }
    .sp-frametext label { display:block; font-size:12.5px; color:#6b7a8f; margin:0 0 4px; }
    .sp-frametext textarea { display:block; width:100%; box-sizing:border-box; font:inherit; font-size:16px; line-height:1.35; padding:8px 10px; border:1.5px solid #dfe3e8; border-radius:8px; resize:vertical; text-align:center; }
    .sp-frametext textarea:focus { outline:none; border-color:#4a5566; }
    .sp-frametext .sp-tabbtn { margin-top:8px; }
    .sp-frametext .sp-tabbtn:disabled { opacity:.6; cursor:default; }
    .sp-frametext .sp-tabhint { margin-top:6px; }
    .sp-frametext .sp-tabhint.err { color:#a23b3b; }
    /* The photo groups fold (Nikki, 2026-11-05: "way too much to keep scrolling through"): the header is a button with an arrow; the group of the chosen photo starts open. */
    .sp-grp { display:flex; align-items:center; gap:9px; width:100%; background:none; border:0; padding:8px 0 6px; cursor:pointer; text-align:left; font:inherit; color:inherit; }
    .sp-grp::before { content:""; flex:0 0 auto; width:7px; height:7px; margin-left:3px; border-right:1.5px solid currentColor; border-bottom:1.5px solid currentColor; transform:rotate(-45deg); transition:transform .15s; }
    .sp-grp[aria-expanded="true"]::before { transform:rotate(45deg); }
    .sp-grp b { font-weight:400; opacity:.65; letter-spacing:0; text-transform:none; }
    .sp-grp:hover { color:#1f242c; }
    .sp-photo[hidden] { display:none; }
    /* The builder sections without step numbers or hints (2026-11-05); the page header rides inside the form column; the preview sticks right under the fixed 70px header. */
    .sp-field + .sp-two, .sp-field + .sp-look, .sp-two + .sp-framing, .sp-look + .sp-framing { margin-top:16px; }
    .sp-step-h { font-size:23px; margin-bottom:12px; }
    .mk-page-header.sp-head-in { margin:0 0 22px; }
    .mk-page-header.sp-head-in .hint { display:none; }
    @media (min-width:900px) { .sp-preview { top:82px; } }
    ';
}

// Whose side (Nikki, 2026-11-28: agents "should have the same capabilities vis-a-vis Post Sets etc."; "Same page as
// mine"). Property Post + Set has two doors, as Video has: the admin pages at the root (super admin) and the agents'
// under portal/ (portal/post.php and thin portal/post_*.php files that define PLAN_PORTAL and include the root one).
// On the agents' side the kind is always property, the listings are the agent's own (plan_own_listings()), the
// uploads and export copies are theirs, and nothing of Weekly Plans, the saved captions or the other kinds is reachable.
// PLAN_PORTAL_OPEN (inc/social.php): false while Nikki tests it as an agent (View as agent: an admin previewing a
// portal gets in, an agent gets a 404 and sees no link to it); true opens it to every agent, puts it on the Templates
// card in place of the old Listing Post/Story page (portal/social.php redirects) and shows Create Post version on their videos.

/** True on the agents' side. */
function plan_portal(): bool { return defined('PLAN_PORTAL') && PLAN_PORTAL; }
/** The context inc/presenters.php is given: on the admin's side the whole roster and every team may be shown (2026-12-14). */
function plan_mhp_ctx(array $ctx): array { return plan_portal() ? $ctx : $ctx + ['mhp_all' => true]; }

/** May this portal context open the agents' Property Post + Set: everyone once it is open, until then an admin previewing an agent's portal. */
function plan_portal_allowed(array $ctx): bool { return PLAN_PORTAL_OPEN || !empty($ctx['preview']); }

/**
 * A GENERAL post on the agents' side (Nikki, 2026-12-03: "Carousel sets should be available on General template as
 * well"): portal/general.php is the same builder as the Listing Post with no listing. The form's listing is
 * PLAN_GENERAL_ID and this row stands in for one: nothing of a listing to print, no photos of its own (the person's
 * uploads and the stock library), the Mont Haus words to start from. The agents' side only.
 */
const PLAN_GENERAL_ID = '__general';
function plan_general_listing(): array {
    return ['id' => PLAN_GENERAL_ID, 'general' => true, 'market' => '', 'listing_key' => '', 'address' => '', 'city' => '', 'status' => '', 'list_price' => 0,
            'is_rental' => 0, 'closed' => false, 'new' => false, 'headline' => 'Alpine Roots. Global Vision.', 'town' => 'Mont Haus International Realty',
            'price_text' => '', 'specs_text' => '', 'agent' => '', 'primary_photo' => '', 'thumb' => '', 'beds' => null, 'baths' => null, 'sqft' => null];
}
/** Is this posted listing id the General stand-in (the agents' side alone)? */
function plan_is_general(string $id): bool { return plan_portal() && $id === PLAN_GENERAL_ID; }

/** The address of the agents' page, with ?preview= carried as every portal link does. */
function plan_portal_href(array $ctx, array $q = []): string { return portal_url($ctx, '/portal/post.php', $q); }

/** The gate of every plan page and endpoint: the super admin's own social context (uploads, stock, export copies), or on the agents' side the agent's portal. A CSRF token made. */
function plan_gate(mysqli $conn): array {
    if (plan_portal()) {
        $ctx = portal_context($conn);
        social_gate();
        if (!plan_portal_allowed($ctx)) {
            http_response_code(404);
            header('Content-Type: text/html; charset=utf-8');
            echo "<!DOCTYPE HTML PUBLIC \"-//IETF//DTD HTML 2.0//EN\">\n<html><head>\n<title>404 Not Found</title>\n</head><body>\n<h1>Not Found</h1>\n<p>The requested URL was not found on this server.</p>\n</body></html>\n";
            exit;
        }
        if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        return $ctx;
    }
    require_login();
    require_role('super_admin');   // the Social Media area is Nikki's alone (2026-11-03; was admin)
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_GET['preview'] = 'admin';
    $ctx = social_context($conn);
    social_gate();
    return $ctx;
}

// ── The plan itself ──────────────────────────────────────────────────────────

/**
 * The plan's content types, as the docx states them: key => words. `tool` is
 * the admin page; `per_week` the frequency line; `notes` the guidelines.
 */
function plan_definition(): array {
    return [
        'property' => ['name' => 'Property Posts + Stories', 'per_week' => '3 per week (post and story)', 'tool' => 'template_property.php',
                       'what' => 'New Listings, Featured Listings, Just Sold; sales and/or rentals.',
                       'notes' => ['Each story should be a multi-image slideshow, not a single photo.']],
        'market'   => ['name' => 'Market Stats', 'per_week' => '1 story per week', 'tool' => 'market_snapshot.php',
                       'what' => 'Stats from our key markets, including submarkets.',
                       'notes' => ['Each market gets its own story: Aspen is one story and Basalt is a separate story.', 'Rotate through markets week to week.']],
        'location' => ['name' => 'Location Feature', 'per_week' => '1 story per week', 'tool' => 'template_location.php',
                       'what' => 'An office, the team in place, or a local real estate angle.',
                       'notes' => ['Office feature: images of the office or views from the office.', 'Team in place: brokers based at that location.',
                                   'Local real estate angle: something specific to that market (a neighborhood, a notable sale, a local trend).']],
        'broker'   => ['name' => 'Broker Feature', 'per_week' => '1 story per week', 'tool' => 'template_broker.php',
                       'what' => 'Spotlight one broker and tie them to their market.',
                       'notes' => ['Celebrate broker milestones: notable closings, production recognition, awards, designations, or other industry achievements.',
                                   'Rotate through the hooks, swapping in the broker\'s name and market.',
                                   'Broker photography: show brokers in their element (at listings, around town, outdoors, with recognizable local backdrops), not just straight headshots. Plan seasonal lifestyle shoots to build a photo library for each broker.']],
        'branding' => ['name' => 'Branding', 'per_week' => '2 stories per week', 'tool' => 'template_branding.php',
                       'what' => 'Follows the Mont Haus seasonal branding strategy.', 'notes' => []],
    ];
}

/**
 * The sample week from the plan: day => the pieces. Each piece: type (a
 * plan_definition() key), variant (the property kind), and the words.
 */
function plan_sample_week(): array {
    return [
        'Monday'    => [['type' => 'property', 'variant' => 'new',      'words' => 'Property (New Listing)']],
        'Tuesday'   => [['type' => 'market',   'words' => 'Market Stats'], ['type' => 'branding', 'words' => 'Branding']],
        'Wednesday' => [['type' => 'property', 'variant' => 'featured', 'words' => 'Property (Featured Listing)']],
        'Thursday'  => [['type' => 'location', 'words' => 'Location Feature']],
        'Friday'    => [['type' => 'property', 'variant' => 'sold',     'words' => 'Property (Just Sold or Rental)'], ['type' => 'branding', 'words' => 'Branding']],
        'Saturday'  => [['type' => 'broker',   'words' => 'Broker Feature']],
    ];
}

/**
 * The broker hooks from the plan, with {name}, {first} and {market} to fill.
 * The plan's examples read "Jackson Horn" and "Montrose".
 */
function plan_hooks(): array {
    return [
        // Without "with Mont Haus" since 2026-11-02 (Nikki): the logo carries the brand on every design.
        'Thinking of buying or selling in {market}? Call {name}.',
        'Know {market} like a local? {name} does.',
        'Your {market} real estate expert: {name}.',
        'Looking for the right home in {market}? Start with {name}.',
        'Curious what your {market} home is worth? Ask {name}.',
        'Local knowledge. Global reach. Meet {name}.',
    ];
}

/** Milestone openers for the broker feature (the plan: notable closings, production recognition, awards, designations). */
function plan_milestones(): array {
    return [
        'Congratulations, {first}.',
        'Just closed: another one for {name}.',
        'Top producer: {name}, {market}.',
        'Award winning: {name}, {market}.',
        'Newly designated: {name}, {market}.',
    ];
}

/** "{name}" → words. Unknown keys are left as they are. */
function plan_fill(string $tpl, array $vars): string {
    foreach ($vars as $k => $v) $tpl = str_replace('{' . $k . '}', (string)$v, $tpl);
    return $tpl;
}

/**
 * The seasonal branding presets: key => season words, taglines (the first is
 * the default), and the stock file-name words that suggest a photo for it.
 * The taglines are drafts for Nikki to edit (the plan's "seasonal branding
 * strategy" lives outside this tool); the brand line "Alpine Roots. Global
 * Vision." is the one the General Social tool starts with.
 */
function plan_seasons(): array {
    return [
        'winter'   => ['name' => 'Winter',   'months' => [12, 1, 2], 'words' => ['winter', 'ski', 'snow', 'chairlift', 'gondola'],
                       'taglines' => ["Alpine Roots.\nGlobal Vision.", "Home is where\nthe snow falls.", "First tracks.\nFirst call.", "Winter, the way\nColorado does it."]],
        'spring'   => ['name' => 'Spring',   'months' => [3, 4, 5],  'words' => ['summer', 'river', 'lake', 'ranch'],
                       'taglines' => ["Alpine Roots.\nGlobal Vision.", "New season.\nNew address.", "The valley wakes up.\nSo does the market.", "Mud season is\nmoving season."]],
        'summer'   => ['name' => 'Summer',   'months' => [6, 7, 8],  'words' => ['summer', 'panorama', 'lake', 'river', 'ranch'],
                       'taglines' => ["Alpine Roots.\nGlobal Vision.", "Long days.\nHigh country.", "Summer in\nthe mountains.", "Find your\nhigh ground."]],
        'fall'     => ['name' => 'Fall',     'months' => [9, 10, 11], 'words' => ['fall', 'aspens', 'colour', 'color'],
                       'taglines' => ["Alpine Roots.\nGlobal Vision.", "Gold season.", "Fall for\nthe mountains.", "The aspens turn.\nSo does the market."]],
        'holidays' => ['name' => 'Holidays', 'months' => [],         'words' => ['winter', 'snow', 'dusk', 'twilight'],
                       'taglines' => ["Happy Holidays\nfrom all of us\nat Mont Haus.", "Warm wishes from\nthe mountains.", "Here's to home.", "Happy New Year\nfrom Mont Haus."]],
        'always'   => ['name' => 'Any season', 'months' => [],       'words' => ['bw', 'highway', 'aerial'],
                       'taglines' => ["Alpine Roots.\nGlobal Vision.", "Local knowledge.\nGlobal reach.", "Mountain real estate,\ndone properly.", "Where you live\nis how you live."]],
    ];
}

/** The season for a date: by month (late November and December lean to Holidays after the 20th of November). */
function plan_season_for(DateTimeImmutable $d): string {
    $m = (int)$d->format('n'); $day = (int)$d->format('j');
    if ($m === 12 || ($m === 11 && $day >= 20)) return 'holidays';
    foreach (plan_seasons() as $k => $s) if (in_array($m, $s['months'], true)) return $k;
    return 'always';
}

/**
 * The week the plan page shows: the Monday of ?week=YYYY-Www (ISO) or of this
 * week; `index` counts weeks from the Monday of ISO week 1 of 2026, which is
 * what every rotation steps by (markets, brokers, locations, hooks), so the
 * same week always suggests the same picks and the next week moves on by one.
 */
function plan_week(string $want = ''): array {
    $tz = new DateTimeZone('America/Denver');
    $now = new DateTimeImmutable('now', $tz);
    if (preg_match('/^(\d{4})-W(\d{2})$/', $want, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 53) {
        $mon = (new DateTimeImmutable('now', $tz))->setISODate((int)$m[1], (int)$m[2], 1)->setTime(0, 0);
    } else {
        $mon = $now->setISODate((int)$now->format('o'), (int)$now->format('W'), 1)->setTime(0, 0);
    }
    $anchor = (new DateTimeImmutable('2025-12-29 00:00', $tz));   // Monday of ISO week 1, 2026
    $index  = (int)floor(($mon->getTimestamp() - $anchor->getTimestamp()) / 604800);
    $sat    = $mon->modify('+5 days');
    $label  = $mon->format('F j') . ' to ' . ($sat->format('n') === $mon->format('n') ? $sat->format('j') : $sat->format('F j')) . ', ' . $sat->format('Y');
    return ['monday' => $mon, 'saturday' => $sat, 'index' => $index, 'key' => $mon->format('o-\WW'), 'label' => $label,
            'prev' => $mon->modify('-7 days')->format('o-\WW'), 'next' => $mon->modify('+7 days')->format('o-\WW'),
            'this' => $now->format('o-\WW'), 'season' => plan_season_for($mon->modify('+3 days'))];
}

/** The rotation's pick from a list for a week index: the (index mod count)th item, or null for an empty list. */
function plan_rotate(array $list, int $index) {
    $list = array_values($list);
    if (!$list) return null;
    return $list[(($index % count($list)) + count($list)) % count($list)];
}

// ── The brokers ──────────────────────────────────────────────────────────────

/**
 * The brokers a feature can spotlight: every active, approved agent (not a
 * team, not staff), with the words the templates pre-fill. Keyed by id.
 *   name, first, slug, title, office (slug), service_area, areas (the
 *   Communities town keys ticked on the profile), market (plan_agent_market()),
 *   headshot_url, face_url (absolute, this portal's), region (the stock
 *   library's group for their market).
 */
function plan_agents(mysqli $conn): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    $has = fn(string $c) => mk_column_exists($conn, 'marketing_intakes', $c);
    $cols = ['id', 'agent_name', 'slug', 'headshot_url', 'headshot_face_url'];
    foreach (['agent_title', 'office', 'service_area', 'fub_areas', 'web_status', 'entity_type', 'status'] as $c) if ($has($c)) $cols[] = $c;
    $where = "is_active = 1" . ($has('status') ? " AND COALESCE(status, '') <> 'archived'" : '')
           . ($has('entity_type') ? " AND COALESCE(entity_type, 'agent') = 'agent'" : '')
           . ($has('web_status') ? " AND web_status = 'approved'" : '');
    $r = $conn->query("SELECT " . implode(', ', $cols) . " FROM marketing_intakes WHERE {$where} ORDER BY agent_name");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $a) {
        $name = trim((string)$a['agent_name']);
        if ($name === '') continue;
        $areas = json_decode((string)($a['fub_areas'] ?? ''), true);
        $areas = is_array($areas) ? array_values(array_filter(array_map('strval', $areas))) : [];
        $entry = [
            'id'           => (int)$a['id'],
            'name'         => $name,
            'first'        => explode(' ', $name)[0],
            'slug'         => (string)$a['slug'],
            'title'        => trim(preg_replace('/\s*\n\s*/', ' · ', (string)($a['agent_title'] ?? ''))),   // "CEO\nEmploying Broker" → one line
            'office'       => (string)($a['office'] ?? ''),
            'service_area' => trim((string)($a['service_area'] ?? '')),
            'areas'        => $areas,
            'headshot_url' => trim((string)$a['headshot_url']),
            'face_url'     => trim((string)$a['headshot_face_url']),
        ];
        // The cutout: the headshot with its background removed, agent-photos/<headshot name>-cutout.png (made on upload since
        // 2026-11-05, inc/cutout.php), else the <slug>-cutout.png made by hand on 2026-11-02, when either exists.
        $cut = mk_cutout_find($entry['headshot_url'], $entry['slug']);
        $entry['cutout_url'] = $cut !== '' ? mk_cutout_url($cut) : '';
        $entry['market'] = plan_agent_market($entry);
        // The stock library leads with the market's region (Jackson Horn: Montrose, so the San Juans, though
        // his ticked towns begin alphabetically with Aspen), else the first ticked town's, else the office's.
        $entry['region'] = plan_region_for_market($entry['market']) ?? plan_region_for_towns($areas) ?? plan_office_region($entry['office']);
        $cache[$entry['id']] = $entry;
    }
    return $cache;
}

/**
 * The market words a broker is tied to ("Montrose" in the plan's examples):
 * the first place named in the profile's service area text ("Montrose and the
 * Western Slope; Aspen and the Roaring Fork Valley" → "Montrose"; "Telluride ·
 * Ridgway · Ouray" → "Telluride"), else the first ticked town, else the office.
 */
function plan_agent_market(array $a): string {
    $t = (string)($a['service_area'] ?? '');
    if ($t !== '') {
        $first = preg_split('/\s*(?:;|,|·|\/|\band\b|&)\s*/u', $t)[0] ?? '';
        $first = trim(preg_replace('/^(the|greater)\s+/i', '', trim($first)));
        $first = preg_replace('/\s+(metro|area|valley|county)$/i', '', $first);   // "Denver Metro" → "Denver"
        if ($first !== '' && mb_strlen($first) <= 30) return $first;
    }
    $towns = plan_town_labels();
    foreach ((array)($a['areas'] ?? []) as $k) if (isset($towns[$k])) return $towns[$k];
    return plan_office_label((string)($a['office'] ?? '')) ?: 'Colorado';
}

/** The Communities town keys → labels, every area. */
function plan_town_labels(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    foreach (mk_areas() as $a) foreach ($a['towns'] as $t) $cache[$t['key']] = $t['label'];
    return $cache;
}

/** The office slugs the roster uses (marketing_intakes.office) → words. */
function plan_offices(): array {
    return ['aspen' => 'Aspen', 'vail' => 'Vail', 'colorado-springs' => 'Colorado Springs', 'denver' => 'Denver'];
}
function plan_office_label(string $slug): string { return plan_offices()[$slug] ?? ''; }

/** The Communities area key → the stock library's region name (social_stock_region_order()). */
function plan_area_region(string $area_key): string {
    return ['roaring-fork-valley' => 'Aspen & Roaring Fork Valley', 'vail-valley' => 'Vail Valley', 'summit-county' => 'Summit County',
            'routt-county' => 'Steamboat & Routt County', 'lake-county' => 'Summit County', 'gunnison-valley' => 'Crested Butte & Gunnison County',
            'southwest-colorado' => 'Telluride, Ridgway & the San Juans', 'grand-valley' => 'Grand Valley', 'front-range' => 'Front Range',
            'southeast-colorado' => 'Southeast Colorado'][$area_key] ?? 'Colorado';
}
function plan_office_region(string $office): string {
    return ['aspen' => 'Aspen & Roaring Fork Valley', 'vail' => 'Vail Valley', 'colorado-springs' => 'Front Range', 'denver' => 'Front Range'][$office] ?? 'Colorado';
}
/** The region of the Communities town or area whose label is these words ("Montrose", "Vail Valley"), or null. */
function plan_region_for_market(string $words): ?string {
    $w = mb_strtolower(trim($words));
    if ($w === '') return null;
    foreach (mk_areas() as $a) {
        if (mb_strtolower($a['area']) === $w) return plan_area_region($a['key']);
        foreach ($a['towns'] as $t) if (mb_strtolower($t['label']) === $w) return plan_area_region($a['key']);
    }
    return null;
}

/** The region of the first ticked town's area, or null when none is ticked. */
function plan_region_for_towns(array $town_keys): ?string {
    foreach ($town_keys as $k) { $a = mk_town_area($k); if ($a !== null && $a !== '') return plan_area_region($a); }
    return null;
}

// ── The locations ────────────────────────────────────────────────────────────

/**
 * What a Location Feature can be about, keyed "office:aspen", "area:vail-valley",
 * "town:telluride": label, kind, the Communities town keys it covers (how the
 * team based there is found), the stock region, a suggested stock photo, and
 * the words the headline starts with. Offices first (the plan: "images of the
 * office or views from the office"), then the website's areas, then towns.
 */
function plan_locations(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    $areas = mk_areas();
    $office_area = ['aspen' => 'roaring-fork-valley', 'vail' => 'vail-valley', 'colorado-springs' => 'front-range', 'denver' => 'front-range'];
    $office_town = ['aspen' => 'aspen', 'vail' => 'vail', 'colorado-springs' => 'colorado-springs', 'denver' => 'greater-denver'];
    foreach (plan_offices() as $slug => $label) {
        $ak = $office_area[$slug];
        $towns = [];
        foreach ($areas as $a) if ($a['key'] === $ak) $towns = array_column($a['towns'], 'key');
        $cache['office:' . $slug] = ['key' => 'office:' . $slug, 'kind' => 'office', 'label' => $label, 'office' => $slug, 'towns' => $towns,
                                     'town' => $office_town[$slug], 'region' => plan_office_region($slug), 'group' => 'Offices'];
    }
    foreach ($areas as $a) {
        $cache['area:' . $a['key']] = ['key' => 'area:' . $a['key'], 'kind' => 'area', 'label' => $a['area'], 'office' => '', 'towns' => array_column($a['towns'], 'key'),
                                       'town' => '', 'region' => plan_area_region($a['key']), 'group' => 'Areas'];
    }
    foreach ($areas as $a) foreach ($a['towns'] as $t) {
        $cache['town:' . $t['key']] = ['key' => 'town:' . $t['key'], 'kind' => 'town', 'label' => $t['label'], 'office' => '', 'towns' => [$t['key']],
                                       'town' => $t['key'], 'region' => plan_area_region($a['key']), 'group' => $a['area']];
    }
    foreach ($cache as &$l) $l['photo'] = plan_location_photo($l);
    unset($l);
    return $cache;
}

/** A location by key, or null. */
function plan_location(string $key): ?array { return plan_locations()[$key] ?? null; }

/**
 * The stock photo suggested for a location: the first library photo whose
 * name starts with the town (vail-, telluride-), else the Market Snapshot's
 * suggestion for a card with that title, else the first of the region.
 */
function plan_location_photo(array $loc): string {
    $stock = social_stock();
    if (!$stock) return '';
    $town = (string)($loc['town'] ?? '');
    $prefixes = [];
    if ($town !== '') $prefixes[] = $town === 'greater-denver' ? 'denver' : ($town === 'steamboat-springs' ? 'steamboat' : ($town === 'snowmass-village' ? 'snowmass' : $town));
    foreach ($prefixes as $pre) foreach ($stock as $name => $cap) if (str_starts_with($name, $pre . '-')) return $name;
    foreach (market_card_defs() as $d) if (strcasecmp((string)$d['title'], (string)$loc['label']) === 0 && isset($stock[$d['photo']])) return $d['photo'];
    foreach (social_stock_grouped()[$loc['region']] ?? [] as $name => $cap) return $name;
    return '';
}

/**
 * The brokers based at a location: for an office, the agents whose roster
 * office is that one; for an area or a town, the agents who ticked one of its
 * towns under Service areas on their profile. In roster order (by name).
 */
function plan_location_team(array $loc, array $agents): array {
    $out = [];
    foreach ($agents as $a) {
        $in = $loc['kind'] === 'office' ? ($a['office'] === $loc['office']) : (bool)array_intersect($a['areas'], $loc['towns']);
        if ($in) $out[] = $a;
    }
    return $out;
}

// ── The listings: every Mont Haus listing in the feed ────────────────────────

/**
 * The Mont Haus listings a property post can be about, company-wide (the
 * admin's tool, not one agent's): hs_listing_state rows in the feed and live
 * (Active, Active Under Contract, Pending, Coming Soon), or closed within
 * PLAN_CLOSED_DAYS. Keyed "market|listing_key" like social_listings(), with
 * the same pre-fill words plus `agent` (the list agent, and co-list), `new`
 * (first seen, or a new_listing change, within PLAN_NEW_DAYS) and `closed`.
 * Cross-board copies collapsed. Live new ones first, then live by price,
 * closings last.
 */
function plan_listings(mysqli $conn): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    if (!mk_table_exists($conn, 'hs_listing_state')) return $cache;
    $since_d  = gmdate('Y-m-d', time() - PLAN_CLOSED_DAYS * 86400);
    $since_dt = gmdate('Y-m-d H:i:s', time() - PLAN_CLOSED_DAYS * 86400);
    $new_dt   = gmdate('Y-m-d H:i:s', time() - PLAN_NEW_DAYS * 86400);
    $has_changes = mk_table_exists($conn, 'hs_listing_changes');
    $new_sql = $has_changes
        ? "(st.first_seen_at >= '{$new_dt}' OR EXISTS (SELECT 1 FROM hs_listing_changes hn WHERE hn.market = st.market AND hn.listing_key = st.listing_key
                                                         AND hn.change_type = 'new_listing' AND hn.detected_at >= '{$new_dt}'))"
        : "(st.first_seen_at >= '{$new_dt}')";
    $closed_sql = "(LOWER(st.status) IN ('closed','sold','leased') AND (st.close_date >= '{$since_d}'"
                . ($has_changes ? " OR EXISTS (SELECT 1 FROM hs_listing_changes hc WHERE hc.market = st.market AND hc.listing_key = st.listing_key
                                                 AND hc.change_type = 'closed' AND hc.detected_at >= '{$since_dt}')" : '') . "))";
    $r = $conn->query("SELECT st.market, st.listing_key, st.mls_id, st.status, st.is_rental, st.property_type, st.address, st.city,
                              st.list_price, st.close_price, st.close_date, st.beds, st.baths, st.sqft, st.primary_photo, st.url,
                              st.list_agent_name, st.colist_agent_name, st.list_agent_mls_id, st.colist_agent_mls_id, st.first_seen_at, {$new_sql} AS is_new
                         FROM hs_listing_state st
                        WHERE st.in_feed = 1 AND (st.status IN ('Active','Active Under Contract','Pending','Coming Soon') OR {$closed_sql})
                        ORDER BY (LOWER(st.status) IN ('closed','sold','leased')), is_new DESC, (st.market = 'recolorado'), st.list_price DESC, st.address");
    // The roster's board identities and names, so a listing's agent words name only OUR side(s) (Nikki, 2026-11-09:
    // "only show Mont Haus broker(s), not external co-list agents": 970 Powder Lane's A. Scott Davidson is Christie's).
    $ours = []; $names = [];
    if (mk_table_exists($conn, 'agent_mls_ids')) { $q = $conn->query("SELECT DISTINCT market, mls_agent_id FROM agent_mls_ids WHERE mls_agent_id <> ''"); foreach ($q ? $q->fetch_all(MYSQLI_ASSOC) : [] as $i) $ours[$i['market'] . '|' . $i['mls_agent_id']] = true; }
    $q = $conn->query("SELECT agent_name FROM marketing_intakes WHERE agent_name <> ''"); foreach ($q ? $q->fetch_all(MYSQLI_ASSOC) : [] as $i) $names[strtolower(trim((string)$i['agent_name']))] = true;
    $isOurs = function (string $market, string $id, string $name) use ($ours, $names): bool {
        if ($id !== '' && isset($ours[$market . '|' . $id])) return true;
        foreach (explode('|', $name) as $seg) if (isset($names[strtolower(trim($seg))])) return true;   // "Weber Boxer Group | Jonathan Boxer Scott Weber"
        return false;
    };
    $seen = [];
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $l) {
        $k = strtolower(preg_replace('/\s+/', ' ', trim((string)$l['address']))) . '|' . strtolower(trim((string)$l['city'])) . '|' . (int)$l['is_rental'] . '|' . (string)$l['list_price'];
        if (isset($seen[$k])) continue;
        $seen[$k] = true;
        $id = $l['market'] . '|' . $l['listing_key'];
        $closed = social_is_closed((string)$l['status']);
        $addr = trim((string)$l['address']);
        // A team's feed name reads "Weber Boxer Group | Jonathan Boxer Scott Weber": the team name alone. Only the sides that are
        // ours; when neither is known to the roster (an office listing by someone not on it), the listing side as before.
        $side = fn(string $n) => trim(explode('|', $n)[0]);
        $sides = [];
        if ($isOurs((string)$l['market'], (string)$l['list_agent_mls_id'], (string)$l['list_agent_name']) && $side((string)$l['list_agent_name']) !== '') $sides[] = $side((string)$l['list_agent_name']);
        if ($isOurs((string)$l['market'], (string)$l['colist_agent_mls_id'], (string)$l['colist_agent_name']) && $side((string)$l['colist_agent_name']) !== '') $sides[] = $side((string)$l['colist_agent_name']);
        $agent = $sides ? implode(' & ', $sides) : $side((string)$l['list_agent_name']);
        $cache[$id] = $l + [
            'id'         => $id,
            'closed'     => $closed,
            'new'        => !$closed && (int)$l['is_new'] === 1,
            'headline'   => $addr !== '' ? social_short_address($addr) : trim((string)$l['city']),   // a confidential listing has no address in the feed
            'address'    => $addr,
            'price_text' => ((int)$l['is_rental'] || $closed) ? '' : social_price_text($l['list_price']),
            'specs_text' => social_specs_text($l['beds'], $l['baths'], $l['sqft']),
            'town'       => trim((string)$l['city']) !== '' ? trim((string)$l['city']) . ', Colorado' : '',
            'agent'      => $agent,
            'thumb'      => (string)$l['primary_photo'] !== '' ? social_img((string)$l['primary_photo'], 400) : '',
        ];
    }
    return $cache;
}

/** One listing by "market|listing_key", or null. */
function plan_listing(mysqli $conn, string $id): ?array { return plan_listings($conn)[$id] ?? null; }

/**
 * An agent's own listings in plan_listings()'s shape (the agents' side of Video and of Property Post + Set): theirs
 * and their teams' (social_listings()). The two lists drop a second board's copy by rules of their own, so an agent's
 * listing is found by its id, then by its address.
 */
function plan_own_listings(mysqli $conn, array $ctx): array {
    $all = plan_listings($conn);
    $key = fn(array $l) => strtolower(preg_replace('/\s+/', ' ', trim((string)$l['address']))) . '|' . strtolower(trim((string)$l['city'])) . '|' . (int)$l['is_rental'];
    $by = [];
    foreach ($all as $id => $l) $by[$key($l)] ??= $id;
    $out = [];
    foreach (social_listings($conn, $ctx) as $id => $l) {
        $at = isset($all[$id]) ? $id : ($by[$key($l)] ?? null);
        if ($at !== null) $out[$at] = $all[$at];
    }
    return $out;
}

/** The listings a Property Post + Set page offers and its endpoints accept: every Mont Haus listing for the admin, the agent's own on the agents' side. */
function plan_listings_for(mysqli $conn, array $ctx): array { return plan_portal() ? plan_own_listings($conn, $ctx) : plan_listings($conn); }

/** The dropdown's groups, in order: New Listings, Listings, Rentals, Just Sold (each only when it has rows). */
function plan_listing_groups(array $listings): array {
    $g = ['New Listings' => [], 'Listings' => [], 'Rentals' => [], 'Just Sold' => []];
    foreach ($listings as $l) {
        if ($l['closed'])             $g['Just Sold'][] = $l;
        elseif ((int)$l['is_rental']) $g['Rentals'][] = $l;
        elseif ($l['new'])            $g['New Listings'][] = $l;
        else                          $g['Listings'][] = $l;
    }
    return array_filter($g);
}

/** The property variants (the plan's content types) → the default label. */
function plan_property_variants(): array {
    return ['new' => 'New Listing', 'featured' => 'Featured Listing', 'sold' => 'Just Sold', 'rental' => 'Featured Rental'];
}

/** The ready-made labels the plan tools offer (the Instagram tool's plus the plan's own). */
function plan_labels(): array {
    return array_values(array_unique(array_merge(['New Listing'], social_labels(),
        ['Broker Spotlight', 'Meet the Team', 'Milestone', 'Office Feature', 'Our Team', 'Local Market', 'Now Open'])));
}

// ── Photos ───────────────────────────────────────────────────────────────────

/** A photo tile for the picker: {id, thumb, large, own, caption, group}. */
function plan_tile(string $id, string $thumb, string $large, string $group, string $caption = '', bool $own = false): array {
    return ['id' => $id, 'thumb' => $thumb, 'large' => $large, 'own' => $own, 'caption' => $caption, 'group' => $group];
}

/** The person's own uploads as tiles. */
function plan_upload_tiles(array $ctx): array {
    $out = [];
    foreach (social_uploads($ctx) as $id) $out[] = plan_tile('upload:' . $id, social_upload_url($ctx, $id, 400), social_upload_url($ctx, $id, 1600), 'Your photos', '', true);
    return $out;
}

/** The stock library as tiles, one group per region, $first region ahead of the rest. */
function plan_stock_tiles(?string $first = null): array {
    $groups = social_stock_grouped();
    if ($first !== null && isset($groups[$first])) $groups = [$first => $groups[$first]] + $groups;
    $out = [];
    foreach ($groups as $region => $list) foreach ($list as $name => $caption) {
        $out[] = plan_tile('stock:' . $name, social_stock_url($name, 400), social_stock_url($name, 2048), $region, $caption) + ['stock' => true];   // so a picker can tell the library from the rest (2026-11-28)
    }
    return $out;
}

/** The stock photos whose names carry any of the season's words, as one "Suggested for {season}" group (at most 12). */
function plan_season_tiles(string $season): array {
    $s = plan_seasons()[$season] ?? null;
    if (!$s) return [];
    $out = [];
    foreach (social_stock() as $name => $caption) {
        foreach ($s['words'] as $w) if (str_contains($name, '-' . $w)) { $out[] = plan_tile('stock:' . $name, social_stock_url($name, 400), social_stock_url($name, 2048), 'Suggested for ' . strtolower($s['name']), $caption); break; }
        if (count($out) >= 12) break;
    }
    return $out;
}

/** A broker's headshot and face crop as tiles (only the ones this portal hosts). */
function plan_agent_tiles(array $a): array {
    $out = [];
    if ($a['cutout_url'] !== '') $out[] = plan_tile('cutout:' . $a['id'], $a['cutout_url'], $a['cutout_url'], 'Headshot', $a['name'] . ', cut out (for the Cutout style)');
    if (mk_photo_file($a['headshot_url']) !== '') $out[] = plan_tile('headshot:' . $a['id'], $a['headshot_url'], $a['headshot_url'], 'Headshot', $a['name'] . ', the profile headshot');
    if (mk_photo_file($a['face_url']) !== '' && $a['face_url'] !== $a['headshot_url']) $out[] = plan_tile('face:' . $a['id'], $a['face_url'], $a['face_url'], 'Headshot', $a['name'] . ', the square crop');
    return $out;
}

/** A listing's photos from the site as tiles (primary first), remembered in the session so a posted one can be checked. */
function plan_listing_tiles(array $l): array {
    $urls = social_photos((string)$l['market'], (string)$l['listing_key']);
    if (!$urls && (string)$l['primary_photo'] !== '') $urls = [(string)$l['primary_photo']];
    return array_map(fn($u) => plan_tile($u, social_img($u, 400), social_img($u, 1600), 'Listing photos'), $urls);
}

/**
 * The photo a form posted, resolved to [url for the preview, file on disk for
 * the export or null]: one of this person's uploads, a stock photo, a broker's
 * headshot or face crop (when $agent is given), one the site listed for the
 * listing (when $listing is given; else its primary), or the Mont Haus
 * mountains placeholder. Never a free URL.
 */
function plan_photo(array $ctx, string $photo, ?array $listing = null, ?array $agent = null): array {
    if (str_starts_with($photo, 'upload:') && ($f = social_upload_file($ctx, substr($photo, 7)))) {
        return [social_upload_url($ctx, substr($photo, 7), 1600), $f];
    }
    if (str_starts_with($photo, 'stock:') && ($f = social_stock_file(substr($photo, 6)))) {
        return [social_stock_url(substr($photo, 6), 2048), $f];
    }
    if ($agent && preg_match('/^(headshot|face|cutout):(\d+)$/', $photo, $m) && (int)$m[2] === (int)$agent['id']) {
        $u = $m[1] === 'face' ? $agent['face_url'] : ($m[1] === 'cutout' ? $agent['cutout_url'] : $agent['headshot_url']);
        $f = mk_photo_file($u);
        if ($f !== '' && is_file($f)) return [$u, realpath($f) ?: $f];
    }
    // A photo of another listing this person was shown in this session (the chooser's Listing Photos tab on a post with
    // no listing of its own, 2026-12-16): one the site listed, never a free URL.
    if ($photo !== '' && (!$listing || !in_array($photo, (array)($_SESSION['social_photos'][$listing['id']] ?? []), true))) {
        foreach ((array)($_SESSION['social_photos'] ?? []) as $offered) if (in_array($photo, (array)$offered, true)) return [social_img($photo, 1600), null];
    }
    if ($listing) {
        $allowed = (array)($_SESSION['social_photos'][$listing['id']] ?? []);
        if ((string)$listing['primary_photo'] !== '') $allowed[] = (string)$listing['primary_photo'];
        if (!in_array($photo, $allowed, true)) $photo = (string)$listing['primary_photo'];
        if ($photo !== '') return [social_img($photo, 1600), null];
    }
    return [rtrim(SITE_URL, '/') . '/assets/images/social-placeholder.jpg', realpath(__DIR__ . '/../assets/images/social-placeholder.jpg') ?: null];
}

// ── The post ─────────────────────────────────────────────────────────────────

/** The plan tools' kinds. */
function plan_kinds(): array { return ['property' => 'Property', 'broker' => 'Broker Feature', 'location' => 'Location Feature', 'branding' => 'Branding']; }

/** The layouts: the full photo with the words lower left (the Instagram look), the framed photo (a band, the photo window, the words; inc/plan_render.php), or centred words. The full photo's pill reads "Lower Left" since 2026-11-12 (Nikki: it says where the words sit, as Centered does); it read "Full photo". */
function plan_layouts(): array { return ['photo' => 'Lower Left', 'split' => 'Framed', 'center' => 'Centered']; }

/** Where the label badge may sit in the plan tools: the Instagram tool's two corners, or above the headline (2026-11-02: a badge in the corner covered a broker's face). */
function plan_badge_places(): array { return social_badge_places() + ['body' => 'Above headline']; }

/**
 * The agents' badge places (Nikki, 2026-12-03: "Badge can be center/upper right/lower left"), the logo's own three.
 * Center is above the centred headline (offered on the Centered text only); Lower left is above the headline when
 * the text is lower left, and the picture's lower left corner when the text is centred (social_render()).
 */
function plan_portal_badge_places(): array { return ['center' => 'Center', 'right' => 'Upper right', 'bottom' => 'Lower left']; }

/** The looks a tool offers: both, everywhere. (The Broker Feature was dark only for a few hours on 2026-11-02, until its designs stopped fading the photo.) */
function plan_themes(string $kind): array { return social_themes(); }

/** The logo colours the plan tools offer: the look's own (white on dark, black on light), or forced. */
function plan_logo_colors(): array { return ['auto' => 'Auto', 'white' => 'White', 'black' => 'Black']; }

/** The social_render() template key for a size: the "other" family (no listing rules, no open house). */
function plan_social_type(string $format): string {
    return match ($format) { 'story' => 'story_other', 'square' => 'square_other', default => 'photo_other' };
}

/**
 * The posted form as the frames to draw, or a message (string) when there is
 * nothing to draw yet. Every value is checked here: the kind, the size, the
 * look, the subject (a listing, a broker or a location this portal knows),
 * the photo (plan_photo()), the label, the words and their styles, lengths,
 * the frame. Returns:
 *   kind, set (true for a story set), preview (the frame index to show),
 *   frames: [['renderer' => 'social' | 'split', 'post' => the normalised
 *            post, 'name' => the file's name without extension], …]
 */
function plan_post_from_request(mysqli $conn, array $ctx, array $in): array|string {
    $kind   = isset(plan_kinds()[(string)($in['kind'] ?? '')]) ? (string)$in['kind'] : 'property';
    if (plan_portal()) $kind = 'property';   // the agents' side makes property posts, of the agent's own listings, and nothing else
    // The listing whose photos the chooser's Listing Photos tab lent this post (photo_from, 2026-12-16): a saved piece
    // opened in a later session asks the site for them again, so plan_photo() knows them.
    $pf = (string)(is_scalar($in['photo_from'] ?? '') ? ($in['photo_from'] ?? '') : '');
    if ($pf !== '' && empty($_SESSION['social_photos'][$pf]) && ($pfl = plan_listings_for($conn, $ctx)[$pf] ?? null)) plan_listing_tiles($pfl);
    $format = isset(social_formats()[(string)($in['size'] ?? '')]) ? (string)$in['size'] : 'post';
    $theme  = isset(plan_themes($kind)[(string)($in['theme'] ?? '')]) ? (string)$in['theme'] : 'dark';
    $mark   = isset(social_marks()[(string)($in['mark'] ?? '')]) ? (string)$in['mark'] : 'triangle';
    $logoKind = isset(social_logo_kinds()[(string)($in['logo_kind'] ?? '')]) ? (string)$in['logo_kind'] : 'full';
    $layout = isset(plan_layouts()[(string)($in['layout'] ?? '')]) ? (string)$in['layout'] : ($kind === 'branding' ? 'center' : 'photo');
    // The Broker Feature has its own designs (inc/plan_agent_render.php) in place of the layouts: `style`.
    $style = $kind === 'broker' ? (isset(plan_agent_styles()[(string)($in['style'] ?? '')]) ? (string)$in['style'] : 'cutout') : '';
    $hook2 = $kind === 'broker' ? (isset(plan_hook_styles()[(string)($in['hook2'] ?? '')]) ? (string)$in['hook2'] : 'sans') : '';   // the call line's face (2026-11-02; sans since the mock-up of 2026-11-05)
    // The Broker Feature's arrangement, the first sentence's face and the badge's tone (2026-11-05, Nikki's mock-up).
    $agentLook = $kind === 'broker' ? ['arrange' => ($in['arrange'] ?? 'stack') === 'left' ? 'left' : 'stack', 'hook1' => ($in['hook1'] ?? 'italic') === 'serif' ? 'serif' : 'italic',
                                       'badge_tone' => in_array($in['badge_tone'] ?? '', ['slate', 'glass'], true) ? (string)$in['badge_tone'] : 'white'] : [];
    $agent = null;   // set below; the Cutout style reads it
    $logo   = (string)($in['logo'] ?? '');
    if (!isset(social_logo_places()[$logo])) $logo = ($format === 'story' && $kind !== 'broker') ? 'bottom' : 'top';   // the Broker Feature's logo sits with the words by default (2026-11-05)
    if ($layout === 'split' && !in_array($logo, ['top', 'none'], true)) $logo = 'top';
    if ($logo === 'center' && $layout !== 'center') $logo = 'top';
    if (($in['logo_kind'] ?? '') === 'none') $logo = 'none';   // None is one of the Logo pills since 2026-11-12; a piece saved before posts it as the place, which still reads
    $badge  = isset((plan_badge_places() + plan_portal_badge_places())[(string)($in['badge'] ?? '')]) ? (string)$in['badge'] : ($format === 'story' && $logo !== 'top' ? 'right' : 'left');
    // The logo's colour, size, nudge and the shadows (2026-11-02): checked by social_logo_options() in the renderers; carried as posted.
    $logoOpts = ['logo_color' => (string)($in['logo_color'] ?? 'auto'), 'logo_scale' => round((int)($in['logo_scale'] ?? 130) / 100, 2),   // 130 since 2026-11-05 (Nikki: the starting size was too small)
                 'logo_dx' => (int)($in['logo_dx'] ?? 0), 'logo_dy' => (int)($in['logo_dy'] ?? 0),
                 'text_shadow' => ($in['text_shadow'] ?? '') === '' ? null : (int)$in['text_shadow'], 'logo_shadow' => (int)($in['logo_shadow'] ?? 0)];
    // The photo's overlay and the sizes of the headline and the texts (2026-12-25; social_render() has the rules), as
    // percentages: the post, a set's cover and its closing card. A piece saved before posts none and is drawn as it was.
    if (($in['overlay'] ?? '') !== '')   $logoOpts['overlay']    = max(0, min(200, (int)$in['overlay']));
    if (($in['head_size'] ?? '') !== '') $logoOpts['head_scale'] = max(50, min(200, (int)$in['head_size']));
    if (($in['text_size'] ?? '') !== '') $logoOpts['text_scale'] = max(50, min(200, (int)$in['text_size']));

    // The subject.
    $listing = null; $loc = null; $team = [];
    if ($kind === 'property') {
        $listing = plan_is_general((string)($in['listing'] ?? '')) ? plan_general_listing() : (plan_listings_for($conn, $ctx)[(string)($in['listing'] ?? '')] ?? null);
        if (!$listing) return 'Choose a listing to see the post.';
    } elseif ($kind === 'broker') {
        $agent = plan_agents($conn)[(int)($in['agent'] ?? 0)] ?? null;
        if (!$agent) return 'Choose a broker to see the feature.';
    } elseif ($kind === 'location') {
        $loc = plan_location((string)($in['loc'] ?? ''));
        if (!$loc) return 'Choose a location to see the feature.';
        $agents = plan_agents($conn);
        foreach (array_slice(array_map('intval', (array)($in['team'] ?? [])), 0, 8) as $id) if (isset($agents[$id])) $team[] = $agents[$id];
    }

    // The label on the photo: a ready-made one, none, or the admin's own words.
    $pick = (string)($in['label'] ?? '');
    if ($pick === '__custom')                     $label = mb_substr(trim((string)($in['label_custom'] ?? '')), 0, 28);
    elseif ($pick === '__none' || $pick === '')   $label = '';
    elseif (in_array($pick, plan_labels(), true)) $label = $pick;
    else                                          $label = '';

    // The words: a headline and up to four lines, each in a style. Enter is a new line in the headline on every
    // layout and in Text 1 (2026-11-11, Nikki: "give me the ability to add line breaks"); Text 1 runs to four rows.
    $styles = social_line_styles(); $defaults = social_line_defaults();
    $texts = (array)($in['line_text'] ?? []); $kinds = (array)($in['line_style'] ?? []);
    $nlines = $kind === 'broker' ? 0 : (($layout === 'split' || !empty($listing['general'])) ? 4 : 2);   // a General post keeps the four texts the agents' General Social had   // the Broker Feature draws no lines (2026-11-05 evening)
    $lines = [];
    for ($i = 0; $i < $nlines; $i++) {
        $s = (string)($kinds[$i] ?? $defaults[$i]);
        $t = trim(str_replace("\r", '', (string)($texts[$i] ?? '')));
        if ($i === 0) {
            $rows = array_slice(array_values(array_filter(array_map('trim', explode("\n", $t)), fn($x) => $x !== '')), 0, 4);
            $t = mb_substr(implode("\n", $rows), 0, PLAN_TEXT1_MAX);
        } else {
            $t = mb_substr(trim(preg_replace('/\s*\n\s*/', ' ', $t)), 0, 90);
        }
        $lines[] = ['text' => $t, 'style' => isset($styles[$s]) ? $s : $defaults[$i]];
    }
    $headline = mb_substr(trim(str_replace("\r", '', (string)($in['headline'] ?? ''))), 0, 140);

    $photoIn = (string)($in['photo'] ?? '');
    // The Broker tool (2026-11-02, Nikki): the picked photo is the BACKDROP; the figure is always the broker's cutout (the headshot when none exists).
    $bdIn = '';
    if ($kind === 'broker' && $agent) { $bdIn = $photoIn; $photoIn = $agent['cutout_url'] !== '' ? 'cutout:' . $agent['id'] : 'headshot:' . $agent['id']; }
    [$photo_url, $photo_file] = plan_photo($ctx, $photoIn, $listing, $agent);
    $frame = [
        'zoom' => max($kind === 'broker' ? 0.6 : 1.0, min(3.0, round((float)($in['zoom'] ?? 1), 2))),   // the broker's figure can shrink (2026-11-05: zooming out did nothing, the clamp at 1 ate it)
        'focus_x' => max(0, min(100, (int)($in['focus_x'] ?? 50))),
        'focus_y' => max(0, min(100, (int)($in['focus_y'] ?? ($kind === 'broker' ? 0 : 50)))),   // a headshot starts from the top: the head is never cut
    ];
    $common = ['theme' => $theme, 'mark' => $mark, 'logo_kind' => $logoKind, 'logo' => $logo, 'badge' => $badge, 'format' => $format,
               'label' => $label, 'photo' => (string)($in['photo'] ?? ''), 'photo_url' => $photo_url, 'photo_file' => $photo_file] + $frame + $logoOpts;
    // The badge's color on a property post (2026-11-28, from the agents' Listing Post): one of social_badge_colors(); slate is the look's own.
    if ($kind === 'property' && isset(social_badge_colors()[(string)($in['badge_color'] ?? '')])) $common['badge_color'] = (string)$in['badge_color'];
    // An open house (2026-11-28, from the agents' Listing Post): the date and time above the headline of a property post, the
    // person's own words when typed (Enter is a new line), else built from the pickers.
    $oh = ['openhouse' => false, 'date_text' => '', 'time_text' => '', 'when_text' => ''];
    if ($kind === 'property' && !empty($in['openhouse'])) {
        $oh = ['openhouse' => true, 'date_text' => social_date_text((string)($in['oh_date'] ?? '')),
               'time_text' => social_time_range_text((string)($in['oh_start'] ?? ''), (string)($in['oh_end'] ?? '')),
               'when_text' => mb_substr(trim(str_replace("\r", '', (string)($in['oh_when'] ?? ''))), 0, 90)];
        // Its position, size and shadow (2026-12-23; social_render() has the rules). A piece saved before has none of the
        // three: its position is then the old rule (a story under a corner badge, a post above the headline).
        if (in_array((string)($in['oh_place'] ?? ''), ['badge', 'body'], true)) $oh['when_place'] = (string)$in['oh_place'];
        if (($in['oh_size'] ?? '') !== '')   $oh['when_size']   = max(20, min(64, (int)$in['oh_size']));
        if (($in['oh_shadow'] ?? '') !== '') $oh['when_shadow'] = max(0, min(100, (int)$in['oh_shadow']));
    }
    $slug = fn(string $s) => mb_substr(strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $s), '-')), 0, 60) ?: 'post';

    if ($kind === 'broker') $headline = mb_substr(trim(str_replace("\r", '', (string)($in['headline'] ?? ''))), 0, 140);   // the hook keeps its line breaks in every agent style
    // The Cutout style's backdrop (2026-11-02): a stock location photo or one of the person's uploads (the tool's photo pick), under a veil; none = the plain ground.
    $backdrop = ['backdrop_url' => '', 'backdrop_file' => null, 'backdrop_veil' => max(30, min(97, (int)($in['backdrop_veil'] ?? 70))),   // 70 since 2026-11-05 (was 82)
                 'bd_zoom' => max(1.0, min(3.0, round((float)($in['bd_zoom'] ?? 1), 2))), 'bd_fx' => max(0, min(100, (int)($in['bd_fx'] ?? 50))), 'bd_fy' => max(0, min(100, (int)($in['bd_fy'] ?? 50)))];   // the backdrop's own framing (2026-11-05)
    // The text sizes on the Broker Feature (2026-11-05 evening): the hook, the call line and the badge, px.
    $sizes = ['hook_size' => max(30, min(120, (int)($in['hook_size'] ?? ($format === 'story' ? 70 : ($format === 'square' ? 50 : 62))))),
              'call_size' => max(24, min(100, (int)($in['call_size'] ?? 0))) ?: null, 'badge_size' => max(14, min(40, (int)($in['badge_size'] ?? 22)))];
    if ($sizes['call_size'] === null) $sizes['call_size'] = (int)round($sizes['hook_size'] * 0.9);
    if ($kind === 'broker' && (str_starts_with($bdIn, 'stock:') || str_starts_with($bdIn, 'upload:'))) {
        [$bu, $bf] = plan_photo($ctx, $bdIn, null, null);
        if (!str_ends_with($bu, '/social-placeholder.jpg')) { $backdrop['backdrop_url'] = $bu; $backdrop['backdrop_file'] = $bf; }   // the placeholder means an id that is not theirs
    }
    $main = $kind === 'broker'
        ? ['renderer' => 'agent', 'post' => $common + $backdrop + $sizes + $agentLook + ['style' => $style, 'hook2' => $hook2, 'headline' => $headline, 'lines' => []]]
        : ($layout === 'split'
        ? ['renderer' => 'split', 'post' => $common + ['headline' => $headline, 'lines' => $lines, 'team' => plan_team_for_render($team), 'kind' => $kind]]
        : ['renderer' => 'social', 'post' => $common + ['type' => plan_social_type($format), 'layout' => $layout === 'center' ? 'center' : 'corner', 'multiline' => true, 'logo_corner' => true,
                                                         'headline' => $headline, 'lines' => $lines] + $oh]);
    $main['name'] = $slug($headline !== '' ? $headline : ($label ?: $kind));
    // The person's own logo (inc/own_logo.php, 2026-12-07), the agents' side: on the post, or a set's opening card (the
    // closing card has its own tick, end_logo). Never in $common: the photo frames between take everything in it.
    // The admin's property post (2026-12-14): a team's logo in the same place, and the headshot and Presented by below.
    $mctx = plan_mhp_ctx($ctx); $cards = plan_portal() || $kind === 'property';
    $own = plan_portal() ? ownlogo_from_request($ctx, $in) : ($cards ? mhp_team_logo_from_request($conn, $mctx, $in) : null);
    if ($own) $main['post']['own_logo'] = $own;
    // A headshot on the opening card (inc/presenters.php): the post itself, or a set's cover; never the closing card,
    // which has Presented by.
    $face = $cards ? mhp_face_from_request($conn, $mctx, $in) : null;
    if ($face) $main['post']['face'] = $face;

    $out = ['kind' => $kind, 'set' => false, 'preview' => 0, 'frames' => [$main]];

    // The property SET (the plan: "each story should be a multi-image slideshow, not a single photo"; a post
    // or square set is a carousel, 2026-11-02): the cover is the post's words on the first photo (centred, no
    // logo by default since 2026-11-09); each further photo is the photo alone, the M mark lower right from the
    // third slide on (plan_render_photo_frame()); an end card, when asked for, closes with the logo centred, the
    // address and the broker.
    if ($kind === 'property' && !empty($in['set'])) {
        $frames = [];
        $seen = [];
        $choices = (array)($in['frame_logo'] ?? []);   // per frame (2026-11-02, Nikki): auto | none | full | mark, aligned with frames[]
        $fz = (array)($in['frame_zoom'] ?? []); $fxs = (array)($in['frame_fx'] ?? []); $fys = (array)($in['frame_fy'] ?? []);   // per frame framing (2026-11-03), aligned too
        // Per frame text (2026-12-13, an agent's request, modeled on the Video tool's): a few words centered on a photo after
        // the cover, three rows and PLAN_FRAME_TEXT_MAX characters at most, aligned with frames[] too. The cover's text is the post's.
        $ftx = (array)($in['frame_text'] ?? []);
        foreach (array_values((array)($in['frames'] ?? [])) as $idx => $pid) {
            $pid = (string)$pid;
            if ($pid === '' || isset($seen[$pid]) || count($frames) >= PLAN_MAX_FRAMES) continue;
            $seen[$pid] = true;
            [$u, $f] = plan_photo($ctx, $pid, $listing, null);
            $choice = (string)($choices[$idx] ?? 'auto');
            $rows = array_slice(array_values(array_filter(array_map(fn($r) => trim(preg_replace('/\s+/', ' ', $r)), explode("\n", str_replace("\r", '', (string)(is_scalar($ftx[$idx] ?? '') ? ($ftx[$idx] ?? '') : '')))), 'strlen')), 0, 3);
            $frames[] = ['id' => $pid, 'url' => $u, 'file' => $f, 'choice' => in_array($choice, ['none', 'full', 'mark'], true) ? $choice : 'auto',
                         'text' => mb_substr(implode("\n", $rows), 0, PLAN_FRAME_TEXT_MAX),
                         'zoom' => max(1.0, min(3.0, round((float)($fz[$idx] ?? 1), 2))), 'fx' => max(0, min(100, (int)($fxs[$idx] ?? 50))), 'fy' => max(0, min(100, (int)($fys[$idx] ?? 50)))];
        }
        // The cover's framing is its own (cover_*): the form's zoom and focus fields hold whichever frame's tab was open.
        if (isset($in['cover_zoom'])) {
            $main['post']['zoom'] = max(1.0, min(3.0, round((float)$in['cover_zoom'], 2)));
            $main['post']['focus_x'] = max(0, min(100, (int)($in['cover_fx'] ?? 50)));
            $main['post']['focus_y'] = max(0, min(100, (int)($in['cover_fy'] ?? 50)));
        }
        if (!$frames) $frames[] = ['id' => (string)($in['photo'] ?? ''), 'url' => $photo_url, 'file' => $photo_file, 'choice' => 'auto'];
        $cover = $main;
        $cover['post']['photo'] = $frames[0]['id']; $cover['post']['photo_url'] = $frames[0]['url']; $cover['post']['photo_file'] = $frames[0]['file'];
        $cover['name'] = '01-cover';
        $set = [$cover];
        $addrLine = $headline !== '' ? $headline : (string)$listing['headline'];
        $n = 2;
        foreach (array_slice($frames, 1) as $i => $fr) {
            // The photo alone. The logo lower right as the admin chose for the frame (none, the stack or the M mark), or on
            // Auto (Nikki, 2026-11-09): nothing on the slide after the cover, the M mark on every slide from the third
            // ($i is the index after the cover: 0 = the second slide). Mirrored by effLogo() in inc/plan_body.php.
            $eff = $fr['choice'] === 'auto' ? ($i >= 1 ? 'mark' : 'none') : $fr['choice'];
            $set[] = ['renderer' => 'frame', 'name' => sprintf('%02d', $n++),
                      // The frame's own photo and framing FIRST: + keeps the left side, and $common carries the cover's zoom and focus.
                      'post' => ['logo_kind' => $eff === 'mark' ? 'mark' : 'full', 'show_logo' => $eff !== 'none', 'caption' => (string)($fr['text'] ?? ''),
                                 'photo' => $fr['id'], 'photo_url' => $fr['url'], 'photo_file' => $fr['file'], 'zoom' => $fr['zoom'], 'focus_x' => $fr['fx'], 'focus_y' => $fr['fy']] + $common];
        }
        if (!empty($in['endcard'])) {
            $agentName = (string)$listing['agent'];
            // Presented by (inc/presenters.php, 2026-12-07, "just like Reels"): one or two, a headshot or a team's logo
            // each. It takes the place of the "Listed by" text.
            $by = $cards ? mhp_end_from_request($conn, $mctx, $in) : [];
            // The closing card's own logo tick and place (fields end_logo…; Nikki, 2026-12-07: each card asks for its own).
            $endLogo = plan_portal() ? ownlogo_from_request($ctx, $in, 'bc', false, 'end_logo') : null;
            $endLines = [['text' => $lines[1]['text'] ?? '', 'style' => 'price']];
            if (!$by) $endLines[] = ['text' => $agentName !== '' ? 'Listed by ' . $agentName : 'Mont Haus International Realty', 'style' => 'note'];
            $set[] = ['renderer' => 'social', 'name' => sprintf('%02d-end', $n),
                      'post' => $common + ['type' => plan_social_type($format), 'layout' => 'center', 'logo' => 'center', 'label' => $label, 'badge' => in_array($badge, ['body', 'center', 'bottom'], true) ? $badge : 'left',
                                           'photo' => $frames[0]['id'], 'photo_url' => $frames[0]['url'], 'photo_file' => $frames[0]['file'],
                                           'headline' => trim($addrLine . "\n" . trim((string)$listing['city'])),
                                           'lines' => $endLines, 'date_text' => '', 'time_text' => '', 'when_text' => ''] + ($endLogo ? ['own_logo' => $endLogo] : []) + ($by ? ['presenters' => $by] : [])];
        }
        $out['set'] = true;
        $out['frames'] = $set;
        $out['preview'] = max(0, min(count($set) - 1, (int)($in['frame'] ?? 0)));
        $out['name'] = $slug(!empty($listing['general']) && $headline !== '' ? $headline : (string)$listing['headline']) . '-' . ($format === 'story' ? 'story' : ($format === 'square' ? 'square' : 'post')) . '-set';
    }
    return $out;
}

/** The team row for plan_render_split(): name, the face crop's URL and its file for the export. */
function plan_team_for_render(array $team): array {
    $out = [];
    foreach ($team as $a) {
        $u = $a['face_url'] !== '' ? $a['face_url'] : $a['headshot_url'];
        if ($u === '') continue;
        $f = mk_photo_file($u);
        $out[] = ['name' => $a['name'], 'first' => $a['first'], 'url' => $u, 'file' => ($f !== '' && is_file($f)) ? (realpath($f) ?: $f) : null];
    }
    return $out;
}

/** One frame as HTML through its renderer (the preview, or the export with the photo read from disk). */
function plan_render_frame(array $frame, ?string $base = null, bool $export = false): string {
    $html = match ($frame['renderer']) {
        'agent' => plan_render_agent($frame['post'], $base, $export),
        'split' => plan_render_split($frame['post'], $base, $export),
        'frame' => plan_render_photo_frame($frame['post'], $base, $export),
        default => social_render($frame['post'], $base, $export),
    };
    if (empty($frame['post']['own_logo']) && empty($frame['post']['face'])) return $html;
    [$top, $bot] = social_format_insets((string)($frame['post']['format'] ?? 'post'));   // a story keeps its top and bottom clear
    // An upper corner that already holds the badge or the Mont Haus logo (social_render()'s mh-corner comment): the
    // picture starts under it, never over it (Nikki, 2026-12-14: "stack rather than overlay each other"). Its own
    // nudge still moves it from there.
    if (preg_match('/<!--mh-corner tl=(\d+) tr=(\d+) bl=(\d+) flow=([01])-->/', $html, $m)) {
        $inflow = [];
        foreach (['face' => 220, 'own_logo' => 130] as $k => $unit) {
            if (empty($frame['post'][$k])) continue;
            $pl = (string)($frame['post'][$k]['place'] ?? '');
            // Lower left, where the text is (2026-12-16): the picture goes above the text, in the text's own block, so it
            // clears a headline of any length; beside each other when the headshot and the logo are both there.
            if ($pl === 'bl' && $m[4] === '1') { $inflow[] = [$frame['post'][$k], $unit]; unset($frame['post'][$k]); continue; }
            $down = $pl === 'tl' ? (int)$m[1] : ($pl === 'tr' ? (int)$m[2] : ($pl === 'bl' ? -(int)$m[3] : 0));
            if ($down !== 0) $frame['post'][$k]['dy'] = (int)($frame['post'][$k]['dy'] ?? 0) + $down;
        }
        if ($inflow && ($at = strpos($html, '<div class="body">')) !== false) {
            $at += strlen('<div class="body">');
            $html = substr($html, 0, $at) . ownlogo_flow_html($inflow, $export) . substr($html, $at);
        }
    }
    // The headshot and the logo in the same place share it, side by side (2026-12-07), never one over the other.
    $row = ownlogo_row_html([[$frame['post']['face'] ?? null, 220], [$frame['post']['own_logo'] ?? null, 130]], $export, 64, $top, $bot);
    if ($row !== null) { $at = strripos($html, '</body>'); return $at === false ? $html . $row : substr($html, 0, $at) . $row . substr($html, $at); }
    $html = ownlogo_inject($html, $frame['post']['own_logo'] ?? null, $export, 130, 64, $top, $bot);
    return ownlogo_inject($html, $frame['post']['face'] ?? null, $export, 220, 64, $top, $bot);   // the opening card's headshot
}

/** The frame's height in px. */
function plan_frame_height(array $frame): int { return social_format_height((string)($frame['post']['format'] ?? 'post')); }

/** "jackson-horn-broker-spotlight-story-20261102-1432.png" */
function plan_filename(array $r, array $frame): string {
    $fmt = (string)($frame['post']['format'] ?? 'post');
    $label = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', (string)($frame['post']['label'] ?? '')), '-'));
    return $frame['name'] . ($label !== '' ? '-' . $label : '') . ($fmt !== 'post' ? '-' . $fmt : '') . '-' . date('Ymd-Hi') . '.png';
}

/**
 * The set as a ZIP of PNGs (01-cover.png, 02.png, …, 0N-end.png), each
 * frame screenshotted by Chromium in turn (social_export_png(); one at a
 * time, about 3 s each). Null when any frame failed or ZipArchive is missing.
 * $caption (Nikki, 2026-11-12: "the Caption ... in the zip along with the
 * images"): the post's caption as caption.txt, plain text so it pastes into
 * Instagram with nothing attached; UTF-8 with a mark at the start, so
 * TextEdit and Notepad read its dashes and accents right.
 */
function plan_export_zip(array $r, string $caption = ''): ?string {
    if (!class_exists('ZipArchive')) { error_log('plan_export: ZipArchive is not available'); return null; }
    $tmp = tempnam(sys_get_temp_dir(), 'mh-set-');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { @unlink($tmp); return null; }
    set_time_limit(300);
    foreach ($r['frames'] as $frame) {
        $png = social_export_png(plan_render_frame($frame, null, true), plan_frame_height($frame));
        if ($png === null) { $zip->close(); @unlink($tmp); return null; }
        $zip->addFromString($frame['name'] . '.png', $png);
    }
    $caption = trim(str_replace("\r", '', $caption));
    if ($caption !== '') $zip->addFromString('caption.txt', "\xEF\xBB\xBF" . str_replace("\n", "\r\n", $caption) . "\r\n");
    $zip->close();
    $bytes = (string)file_get_contents($tmp);
    @unlink($tmp);
    return $bytes !== '' ? $bytes : null;
}
