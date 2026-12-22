<?php
/**
 * api/roster.php — the agent feed monthaus.com reads.
 *
 * Read-only JSON of every agent with a slug, inactive ones included (the site
 * needs them to take people down). Shape: docs/HANDOFF-public-site-agent-integration.md.
 *
 * NO sign-in and NO allowlist — this page deliberately does not include
 * inc/auth.php. Access is a shared secret instead:
 *
 *   Authorization: Bearer <ROSTER_FEED_TOKEN>        (constant in inc/db.php)
 *   Authorization: Bearer <SEND_ROSTER_TOKEN>        (the B2B email tool's own, 2026-10-21)
 *
 * Two tokens, one per consumer (the website; send.monthaus.com), so either
 * can be rotated or revoked without touching the other. Same feed either way.
 *
 * Header only, never ?token= — query strings are written to the Apache access
 * log. An undefined or empty token refuses everything (fail closed).
 *
 *   curl -s -H "Authorization: Bearer $TOKEN" https://marketing.monthaus.com/api/roster.php | head
 */

require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/agent_roster.php';
require_once __DIR__ . '/../inc/linkinbio.php';   // bio_feed(): the Link in Bio covers (2026-11-12)
require_once __DIR__ . '/../inc/former_slugs.php';   // former_keys: the addresses an agent used to have (2026-11-14)
require_once __DIR__ . '/../inc/team_pages.php';     // teams: the teams with a listings page on the site (2026-11-29)

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

function feed_fail(int $code, string $msg): never {
    http_response_code($code);
    echo json_encode(['error' => $msg]);
    exit;
}

// db.php both defines ROSTER_FEED_TOKEN and opens the connection, so the
// connection exists before the check. Nothing is queried until it passes.
$bearer = '';
$hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if ($hdr === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $k => $v) if (strcasecmp($k, 'Authorization') === 0) $hdr = $v;
}
if (preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $hdr, $m)) $bearer = $m[1];

require_once __DIR__ . '/../inc/db.php';

if (!defined('ROSTER_FEED_TOKEN') || strlen((string)ROSTER_FEED_TOKEN) < 24) {
    feed_fail(503, 'feed not configured');
}
$for_send = false;   // MH Send is asking: its agents also carry alt_email (2026-12-07)
$ok = $bearer !== '' && hash_equals((string)ROSTER_FEED_TOKEN, $bearer);
if (!$ok && $bearer !== '' && defined('SEND_ROSTER_TOKEN') && strlen((string)SEND_ROSTER_TOKEN) >= 24) {
    $ok = hash_equals((string)SEND_ROSTER_TOKEN, $bearer);   // the B2B tool (send.monthaus.com)
    $for_send = $ok;
}
if (!$ok) {
    feed_fail(401, 'unauthorized');
}

$chk = $conn->query("SHOW COLUMNS FROM marketing_intakes LIKE 'web_status'");
if (!$chk || !$chk->fetch_row()) feed_fail(503, 'roster migration not applied');
// Service areas for FUB routing (sql/agent_fub_areas.sql, 2026-10-06). Before
// the migration the key is absent, which the site reads as "keep what you have".
$chk_fa = $conn->query("SHOW COLUMNS FROM marketing_intakes LIKE 'fub_areas'");
$has_fub_areas = $chk_fa && $chk_fa->fetch_row();
// Specialties (sql/agent_specialties.sql, 2026-12-12): the website collections an
// agent is the go-to for. Absent before the migration: the site keeps its own.
$chk_sp = $conn->query("SHOW COLUMNS FROM marketing_intakes LIKE 'specialties'");
$has_specialties = $chk_sp && $chk_sp->fetch_row();
require_once __DIR__ . '/../inc/specialties.php';

// Listing credits (sql/agent_listing_credits.sql, 2026-11-05): sold deals the
// board credits to someone else, entered per MLS number on the profile. Key
// present = the site replaces its copy (empty = none); absent = older marketing,
// the site keeps what it has.
require_once __DIR__ . '/../inc/schema.php';   // mk_table_exists()
$credits_by = []; $has_credits = mk_table_exists($conn, 'agent_listing_credits');
if ($has_credits) {
    $rc = $conn->query("SELECT intake_id, market, mls_number, side, note FROM agent_listing_credits ORDER BY market, mls_number");
    if ($rc) foreach ($rc->fetch_all(MYSQLI_ASSOC) as $c)
        $credits_by[(int)$c['intake_id']][] = ['market' => $c['market'], 'mls_number' => $c['mls_number'], 'side' => $c['side'], 'note' => $c['note']];
}
// Listing photos (sql/listing_photos.sql, 2026-11-05): one uploaded photo per
// listing the board sends none for, keyed by board + MLS number (not by agent:
// the photo belongs to the listing). Key present = the site replaces its set;
// absent = older marketing, the site keeps what it has. Read HERE: the
// connection is closed before the output is assembled.
$listing_photos_out = null;
if (mk_table_exists($conn, 'listing_photos')) {
    $listing_photos_out = [];
    $rp = $conn->query("SELECT market, mls_number, url FROM listing_photos ORDER BY market, mls_number");
    if ($rp) foreach ($rp->fetch_all(MYSQLI_ASSOC) as $p) {
        $u = feed_photo($p['url']);
        if ($u !== '') $listing_photos_out[] = ['market' => $p['market'], 'mls_number' => $p['mls_number'], 'url' => $u];
    }
}

// ── Agents ───────────────────────────────────────────────────────────────────
$res = $conn->query("
    SELECT id, slug, web_status, is_active, agent_name, mls_full_name, agent_title, bio_text,
           mh_email, mls_email, alt_email, cell_phone, mls_phone, sort_order, in_fub, office, service_area," . ($has_fub_areas ? ' fub_areas,' : '') . ($has_specialties ? ' specialties,' : '') . "
           social_instagram, social_facebook, social_linkedin, social_tiktok, website_url,
           headshot_url, headshot_face_url, updated_at
      FROM marketing_intakes
     WHERE slug IS NOT NULL AND slug <> ''" . mk_agents_only_sql($conn) . "   -- teams are marketing-only, never on the website
     ORDER BY sort_order, COALESCE(NULLIF(agent_name,''), mls_full_name)");
if (!$res) feed_fail(500, 'query failed');
$rows = $res->fetch_all(MYSQLI_ASSOC);

// The addresses each agent used to have (inc/former_slugs.php), an address anybody holds today
// left out: sent as `former_keys`, which the site 301s and matches by. Read HERE, while the
// connection is open (it is closed before the agents are assembled below). If the live addresses
// cannot be read the key is left out altogether, which the site reads as "keep what you have":
// this must never be the reason the feed fails.
$former_by = null;
try {
    $ls = $conn->query("SELECT slug FROM marketing_intakes WHERE slug IS NOT NULL AND slug <> ''");
    if ($ls) {
        $live_slugs = array_map(fn($x) => (string)$x[0], $ls->fetch_all());
        $former_by = fs_for_feed($live_slugs);
    }
} catch (Throwable $e) {
    error_log('roster feed: former_keys left out: ' . $e->getMessage());
    $former_by = null;
}

// The teams with a listings page (inc/team_pages.php, 2026-11-29): each { key, name, label, members: [agent keys] },
// the page being monthaus.com/{key}-listings. Read here, while the connection is open. Key present = the site replaces
// the teams it had from this feed (an empty list leaves it its own); left out when they cannot be read, never a failed feed.
$teams_out = null;
try { $teams_out = tp_for_feed($conn); }
catch (Throwable $e) { error_log('roster feed: teams left out: ' . $e->getMessage()); $teams_out = null; }

// ── Leadership (leadership_v1.sql) ───────────────────────────────────────────
// docs/HANDOFF-leadership-and-staff.md, Phase 3. Agents and staff marked for
// the Leadership page, in its order. Agents only while they are on the website;
// teams never. `agents` above is unchanged and contains no staff
// (mk_agents_only_sql). Before the migration there is no `leadership` key at
// all, which the site reads as "old feed, keep what you have".
$leaders = null;
$chk2 = $conn->query("SHOW COLUMNS FROM marketing_intakes LIKE 'leadership_show'");
if ($chk2 && $chk2->fetch_row()) {
    $lr = $conn->query("
        SELECT slug, entity_type, agent_name, mls_full_name, agent_title, bio_text, mh_email, mls_email, cell_phone, mls_phone,
               headshot_url, headshot_face_url, leadership_sort
          FROM marketing_intakes
         WHERE leadership_show = 1 AND is_active = 1 AND status <> 'archived'
           AND (entity_type = 'staff' OR (entity_type = 'agent' AND web_status = 'approved'))
           AND slug IS NOT NULL AND slug <> ''
         ORDER BY leadership_sort, COALESCE(NULLIF(agent_name,''), mls_full_name)");
    if (!$lr) feed_fail(500, 'leadership query failed');
    $leaders = $lr->fetch_all(MYSQLI_ASSOC);
}

$idents = [];
// 'Other brokerage' = the board still has the agent under their previous firm
// (cron/sync_anyprop_roster.php step 4b): kept off the website, or that firm's
// listings would be credited to a Mont Haus profile.
$r = $conn->query("SELECT intake_id, market, mls_agent_id, is_alias, member_status
                     FROM agent_mls_ids WHERE member_status <> 'Other brokerage'
                    ORDER BY market, is_alias, mls_agent_id");
if ($r) foreach ($r->fetch_all(MYSQLI_ASSOC) as $i) {
    $idents[(int)$i['intake_id']][] = [
        'market'        => $i['market'],
        'mls_agent_id'  => $i['mls_agent_id'],
        'is_alias'      => (bool)$i['is_alias'],
        'member_status' => $i['member_status'],
    ];
}
// ── Social Media Coordinators with MH Send (2026-12-22) ──────────────────────
// For MH Send alone: each active coordinator ticked "MH Send" on Portal Users (users.send_access), with the web
// addresses of the brokers they work for: their Portal account and every account ticked under "Also works for"
// (coordinator_accounts); a team counts as its members. MH Send lets them work as one of those brokers at a time
// (its inc/coordinator.php). Present, even empty, so Send replaces its list; absent before sql/users_send_access.sql.
$coordinators_out = null;
if ($for_send) {
    try {
        if (mk_column_exists($conn, 'users', 'send_access')) {
            $coordinators_out = [];
            $has_ca = mk_table_exists($conn, 'coordinator_accounts');
            $has_tm = mk_table_exists($conn, 'team_members');
            $cr = $conn->query("SELECT id, first_name, last_name, email, intake_id FROM users WHERE role = 'coordinator' AND is_active = 1 AND send_access = 1 ORDER BY id");
            foreach ($cr ? $cr->fetch_all(MYSQLI_ASSOC) : [] as $c) {
                $accts = [(int)$c['intake_id']];
                if ($has_ca && ($ar = $conn->query('SELECT intake_id FROM coordinator_accounts WHERE user_id = ' . (int)$c['id']))) {
                    while ($x = $ar->fetch_row()) $accts[] = (int)$x[0];
                }
                $accts = array_values(array_unique(array_filter($accts)));
                // In order: the Portal account first, then the ticked ones; a team is its members, by name.
                $keys = [];
                foreach ($accts as $aid) {
                    $sql = "SELECT slug FROM marketing_intakes WHERE id = {$aid} AND is_active = 1 AND status <> 'archived' AND COALESCE(slug, '') <> ''";
                    if ($has_tm) $sql = "({$sql}) UNION (SELECT m.slug FROM team_members tm JOIN marketing_intakes m ON m.id = tm.member_id
                                          WHERE tm.team_id = {$aid} AND m.is_active = 1 AND m.status <> 'archived' AND COALESCE(m.slug, '') <> '') ORDER BY 1";
                    if ($kr = $conn->query($sql)) while ($x = $kr->fetch_row()) $keys[(string)$x[0]] = true;
                }
                $em = strtolower(trim((string)$c['email']));
                if ($em === '') continue;
                $coordinators_out[] = ['email' => $em, 'first_name' => (string)$c['first_name'], 'last_name' => (string)$c['last_name'], 'agents' => array_keys($keys)];
            }
        }
    } catch (Throwable $e) { error_log('roster feed: coordinators left out: ' . $e->getMessage()); $coordinators_out = null; }
}

$conn->close();

/**
 * Social values are stored as handles by agent.php (it strips the site prefix).
 * The feed publishes full URLs, which is what the website's icons link to.
 */
function feed_social(?string $v, string $prefix): string {
    $v = trim((string)$v);
    if ($v === '') return '';
    if (preg_match('#^https?://#i', $v)) return $v;
    return $prefix . ltrim($v, '@/');
}

/** Only images this portal hosts are published. A Dropbox share link is a page, not an image. */
function feed_photo(?string $url): string {
    $u = trim((string)$url);
    if ($u === '') return '';
    if (str_starts_with($u, 'photo.php')) return rtrim(SITE_URL, '/') . '/' . $u;
    if (str_starts_with($u, rtrim(SITE_URL, '/') . '/')) return $u;
    return '';
}

$agents = [];
foreach ($rows as $a) {
    $status = (int)$a['is_active'] === 0 ? 'inactive' : $a['web_status'];   // archived in marketing = off the site
    $name   = trim((string)$a['agent_name']) ?: trim((string)$a['mls_full_name']);
    if ($name === '') continue;
    $entry = [
        'key'                => $a['slug'],
        'status'             => $status,
        'display_name'       => $name,
        'mls_full_name'      => (string)$a['mls_full_name'],
        'title'              => (string)$a['agent_title'],
        'bio'                => mk_clean_bio($a['bio_text']),
        'email'              => strtolower(trim((string)($a['mh_email'] ?: $a['mls_email']))),
        'phone'              => mk_e164($a['cell_phone'] ?: $a['mls_phone']),
        'sort_order'         => (int)$a['sort_order'],
        'in_fub'             => (bool)$a['in_fub'],
        'socials'            => [
            'instagram' => feed_social($a['social_instagram'], 'https://www.instagram.com/'),
            'facebook'  => feed_social($a['social_facebook'],  'https://www.facebook.com/'),
            'linkedin'  => feed_social($a['social_linkedin'],  'https://www.linkedin.com/in/'),
            'tiktok'    => feed_social($a['social_tiktok'],    'https://www.tiktok.com/@'),
            'website'   => feed_social($a['website_url'],      'https://'),
        ],
        'headshot_url'       => feed_photo($a['headshot_url']),
        'headshot_thumb_url' => feed_photo($a['headshot_face_url']),
        'offices'            => [],   // dropped 2026-10-05: the site derives region and office address from service_area
        'service_area'       => (string)$a['service_area'],
        'identities'         => $idents[(int)$a['id']] ?? [],
        'updated_at'         => $a['updated_at'] ? gmdate('Y-m-d\TH:i:s\Z', strtotime($a['updated_at'] . ' UTC')) : null,
    ];
    if ($has_fub_areas) {   // the Communities town keys ticked under Follow Up Boss > Service areas
        $fa = json_decode((string)$a['fub_areas'], true);
        $entry['fub_areas'] = is_array($fa) ? array_values(array_map('strval', $fa)) : [];
    }
    if ($has_specialties) $entry['specialties'] = mk_specialties_decode($a['specialties']);   // collection keys ticked by an admin under Specialties
    // The Alt Email on the profile, for MH Send alone (Nikki, 2026-12-07: Sierrah and Emma "exclusively use their alt emails"): its
    // recurring emails to the agents go there instead. Present, even empty, so Send knows the feed carries it. The website never gets it.
    if ($for_send) { $alt = strtolower(trim((string)($a['alt_email'] ?? ''))); $entry['alt_email'] = filter_var($alt, FILTER_VALIDATE_EMAIL) ? $alt : ''; }
    if ($has_credits) $entry['listing_credits'] = $credits_by[(int)$a['id']] ?? [];   // 2026-11-05
    if ($former_by !== null) $entry['former_keys'] = $former_by[(int)$a['id']] ?? [];   // old web addresses (2026-11-14): present, even empty = the site replaces its list
    $agents[] = $entry;
}

$out = ['generated_at' => gmdate('Y-m-d\TH:i:s\Z'), 'count' => count($agents), 'agents' => $agents];

if ($listing_photos_out !== null) $out['listing_photos'] = $listing_photos_out;   // read above, before the connection closed (2026-11-05)
// Link in Bio (inc/linkinbio.php, 2026-11-12): the covers on monthaus.com/linkinbio in page order, each { id, url, title,
// image }. Key present = the site replaces its list (an empty list empties the page); absent = older marketing, the site keeps its own.
$out['linkinbio'] = bio_feed();
if ($teams_out !== null) $out['teams'] = $teams_out;
if ($coordinators_out !== null) $out['coordinators'] = $coordinators_out;   // MH Send only (above)
if ($leaders !== null) {
    $out['leadership'] = [];
    foreach ($leaders as $l) {
        $name = trim((string)$l['agent_name']) ?: trim((string)$l['mls_full_name']);
        if ($name === '') continue;
        $is_staff = $l['entity_type'] === 'staff';
        $out['leadership'][] = [
            'key'                => $l['slug'],
            'type'               => $is_staff ? 'staff' : 'agent',
            'agent_key'          => $is_staff ? null : $l['slug'],   // links to the broker page; null for staff
            'name'               => $name,
            'title'              => (string)$l['agent_title'],
            'bio'                => mk_clean_bio($l['bio_text']),
            'email'              => strtolower(trim((string)($l['mh_email'] ?: $l['mls_email']))),
            'phone'              => mk_e164($l['cell_phone'] ?: $l['mls_phone']),
            'headshot_url'       => feed_photo($l['headshot_url']),
            'headshot_thumb_url' => feed_photo($l['headshot_face_url']),
            'sort'               => (int)$l['leadership_sort'],
        ];
    }
}
echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
