<?php
/**
 * inc/listing_kit.php: LISTING KIT (Nikki, 2026-12-20): one page per listing
 * that gathers the tools an agent has for marketing it and, under each, what
 * they have already made for that listing. "The tools are options, not
 * required or even recommendations. Just an easy place to centralize
 * marketing efforts": so there are no ticks, no order and no "done".
 *
 * NOTHING NEW IS STORED for the saved work. Every builder already keeps the
 * listing a piece was made for:
 *   a saved design   its form's `listing` (inc/designs.php)
 *   a saved video    its data's fields.listing (inc/video.php)
 *   a feedback form  market + listing_key, on the website (inc/feedback.php)
 * and the kit reads those. A listing's id is the builders' own,
 * "market|listing_key"; the Listing Post and the video read the admin's list
 * (plan_listings()), whose id for a property on two boards may be the other
 * board's, so a kit listing carries both (`ids`). A pocket listing ("p:{id}")
 * is in no builder's list: its kit has the options that need no MLS listing.
 *
 * The one thing written here is the request about digital ad space, a
 * marketing_requests row of kind `ad_space` emailed to the marketing team,
 * as the QR code request is (portal/qr.php).
 *
 * Pages: portal/kit.php (agents) and template_kit.php (admins, for the agent
 * in the picker), both drawing inc/kit_body.php. WHO SEES IT is kit_open()
 * in inc/portal.php, beside the menu test.
 */
require_once __DIR__ . '/portal.php';
require_once __DIR__ . '/plan.php';
require_once __DIR__ . '/designs.php';
require_once __DIR__ . '/video.php';
require_once __DIR__ . '/feedback.php';
require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/market_data.php';

/** The papers a request about digital ad space can name (Nikki, 2026-12-20). */
const KIT_AD_PAPERS = ['aspen' => 'Aspen Daily News', 'vail' => 'Vail Daily'];

/** The gate of the kit's pages: a plain 404 for anyone it is not open to. */
function kit_gate(): void {
    if (kit_open()) return;
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo "<!DOCTYPE HTML PUBLIC \"-//IETF//DTD HTML 2.0//EN\">\n<html><head>\n<title>404 Not Found</title>\n</head><body>\n<h1>Not Found</h1>\n<p>The requested URL was not found on this server.</p>\n</body></html>\n";
    exit;
}

/** An address a board sends in capitals, in ordinary case. */
function kit_case(string $a): string {
    $a = trim(preg_replace('/\s+/', ' ', $a) ?? '');
    return $a !== '' && $a === mb_strtoupper($a) ? mb_convert_case(mb_strtolower($a), MB_CASE_TITLE) : $a;
}

/**
 * The account's listings a kit can be opened for, the MLS ones first (as the
 * templates list them: live, and closed within the week), then the pocket
 * ones. [kit id => ['id', 'ids' => every id a builder may have saved it
 * under, 'pocket', 'address', 'city', 'price', 'status', 'rental', 'closed',
 * 'thumb', 'url' (its page on monthaus.com, '' when it has none), 'market',
 * 'listing_key']].
 */
function kit_listings(mysqli $conn, array $ctx): array {
    $out = [];
    $key = fn(array $l) => strtolower(preg_replace('/\s+/', ' ', trim((string)$l['address']))) . '|' . strtolower(trim((string)$l['city'])) . '|' . (int)$l['is_rental'];
    $all = plan_listings($conn);
    $by = [];
    foreach ($all as $pid => $l) $by[$key($l)] ??= (string)$pid;
    foreach (social_listings($conn, $ctx) as $id => $l) {
        $id = (string)$id;
        $pid = isset($all[$id]) ? $id : ($by[$key($l)] ?? '');
        $out[$id] = [
            'id' => $id, 'ids' => array_values(array_unique(array_filter([$id, $pid]))), 'plan_id' => $pid, 'pocket' => false,
            'address' => kit_case((string)$l['address']), 'city' => kit_case((string)$l['city']),
            'price' => (string)$l['price_text'], 'status' => social_status_words((string)$l['status']),
            'rental' => (bool)(int)$l['is_rental'], 'closed' => !empty($l['closed']),
            'thumb' => (string)$l['thumb'], 'url' => preg_match('~^https://~', (string)$l['url']) ? (string)$l['url'] : '',
            'market' => (string)$l['market'], 'listing_key' => (string)$l['listing_key'],
        ];
    }
    foreach (portal_pocket_listings($conn, $ctx) as $p) {
        if (trim((string)$p['address']) === '') continue;
        $id = 'p:' . (int)$p['id'];
        $out[$id] = [
            'id' => $id, 'ids' => [], 'plan_id' => '', 'pocket' => true,
            'address' => kit_case((string)$p['address']), 'city' => kit_case((string)($p['city'] ?? '')),
            'price' => !empty($p['list_price']) && empty($p['is_rental']) ? social_price_text($p['list_price']) : '',
            'status' => portal_pocket_state($p)[0] . ' · Pocket listing',
            'rental' => !empty($p['is_rental']), 'closed' => false, 'thumb' => '', 'url' => '', 'market' => '', 'listing_key' => '',
        ];
    }
    return $out;
}

/**
 * What the signed-in person has saved for one listing, newest first in each
 * group: ['reel' => [], 'carousel' => [], 'post' => [], 'leave' => [],
 * 'brochure' => [], 'flyer' => []], each item ['id', 'name', 'saved',
 * 'label', 'thumb', 'video' => bool, 'tall' => bool, 'design' => the design
 * as design_read() gives it without its form (a design only)].
 * The designs are the person's own and those an admin made for the account
 * (design_list()); the videos are the person's own (the agents' folder under
 * VIDEO_PORTAL, else the admin's).
 */
function kit_saved(array $ctx, array $k): array {
    $out = ['reel' => [], 'carousel' => [], 'post' => [], 'leave' => [], 'brochure' => [], 'flyer' => []];
    if (!$k['ids']) return $out;
    foreach (design_list($ctx) as $d) {
        if ($d['tool'] === 'general' || $d['tool'] === 'market') continue;
        $full = design_read($ctx, $d['id']);
        if (!$full || !in_array((string)($full['form']['listing'] ?? ''), $k['ids'], true)) continue;
        $group = $d['tool'] === 'listing' ? ($d['set'] && $d['size'] !== 'story' ? 'carousel' : 'post') : $d['tool'];
        if (!isset($out[$group])) continue;
        $out[$group][] = ['id' => $d['id'], 'name' => $d['name'], 'saved' => $d['saved'], 'label' => design_kind_label($d), 'thumb' => $d['thumb'],
                          'video' => false, 'tall' => $d['size'] === 'story', 'design' => $d];
    }
    foreach (video_saved_list($ctx) as $v) {
        if ($v['kind'] !== 'listing') continue;
        $full = video_saved_read($ctx, $v['id']);
        $f = is_array($full['data']['fields'] ?? null) ? $full['data']['fields'] : [];
        if (!in_array((string)($f['listing'] ?? ''), $k['ids'], true)) continue;
        $out['reel'][] = ['id' => $v['id'], 'name' => $v['name'], 'saved' => $v['saved'], 'label' => 'Listing Video', 'thumb' => $v['thumb'], 'video' => true, 'tall' => true];
    }
    return $out;
}

/** The agent's feedback forms for one MLS listing, as the website gives them (id, kind_label, when, status, url, tally…). [] for a pocket listing, a team's account, or when the website does not answer. */
function kit_feedback(array $ctx, array $k): array {
    $slug = trim((string)($ctx['acct']['slug'] ?? ''));
    if ($k['pocket'] || $slug === '' || ($ctx['acct']['entity_type'] ?? 'agent') === 'team' || !lfb_open()) return [];
    $r = lfb_call(['agent' => $slug]);
    $out = [];
    foreach ((array)($r['forms'] ?? []) as $x) {
        if ((string)($x['status'] ?? '') === 'deleted') continue;
        if ((string)($x['market'] ?? '') . '|' . (string)($x['listing_key'] ?? '') === $k['market'] . '|' . $k['listing_key']) $out[] = $x;
    }
    return $out;
}

/** May this account make feedback forms? (Not a team's own section: a form belongs to one agent.) */
function kit_can_feedback(array $ctx): bool {
    return lfb_open() && trim((string)($ctx['acct']['slug'] ?? '')) !== '' && ($ctx['acct']['entity_type'] ?? 'agent') !== 'team';
}

/**
 * The QR codes on this portal (owned, a team's, or shared with it), each with
 * where it goes now in words and whether that is this listing's page:
 * [['id', 'code', 'label', 'active', 'goes', 'here' => bool, 'owner' ('' when it is the account's own)], …].
 */
function kit_qr_codes(mysqli $conn, array $ctx, array $k): array {
    if (!mk_table_exists($conn, 'qr_codes')) return [];
    $in = implode(',', array_map('intval', $ctx['ids']));   // from portal_context, never the request
    $acct = (int)$ctx['acct']['id'];
    $slug = trim((string)($ctx['acct']['slug'] ?? ''));
    $r = $conn->query("SELECT q.id, q.code, q.label, q.dest_type, q.dest_url, q.is_active, q.intake_id, mi.agent_name, mi.slug
                         FROM qr_codes q LEFT JOIN marketing_intakes mi ON mi.id = q.intake_id
                        WHERE " . qr_scope_sql($conn, $in) . "
                        ORDER BY (q.intake_id = {$acct}) DESC, mi.agent_name, q.label, q.code");
    $same = fn(string $a, string $b) => $a !== '' && $b !== '' && rtrim(strtok($a, '?#'), '/') === rtrim(strtok($b, '?#'), '/');
    $out = [];
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $c) {
        if (str_starts_with((string)$c['label'], 'Feedback: ')) continue;   // a feedback form's own code: shown with its form
        $mine = (int)$c['intake_id'] === $acct;
        $url = (string)$c['dest_type'] === 'profile' ? '' : trim((string)$c['dest_url']);
        $cslug = trim((string)($c['slug'] ?? ''));
        $first = strtok(trim((string)$c['agent_name']), ' ') ?: 'Their';
        $here = $same($url, $k['url']);
        if ((string)$c['dest_type'] === 'profile')                     $goes = ($mine ? 'Your' : $first . "'s") . ' profile page';
        elseif ($here)                                                 $goes = 'This listing';
        elseif ($slug !== '' && $same($url, qr_listings_url($slug)))   $goes = 'Your listings page';
        elseif ($slug !== '' && $same($url, qr_profile_url($slug)))    $goes = 'Your profile page';
        elseif ($cslug !== '' && $same($url, qr_listings_url($cslug))) $goes = $first . "'s listings page";
        else                                                           $goes = $url !== '' ? preg_replace('~^https?://(www\.)?~', '', $url) : 'Nowhere yet';
        $out[] = ['id' => (int)$c['id'], 'code' => (string)$c['code'], 'label' => (string)$c['label'] !== '' ? (string)$c['label'] : 'QR code',
                  'active' => (int)$c['is_active'] === 1, 'goes' => $goes, 'here' => $here, 'owner' => $mine ? '' : (string)$c['agent_name']];
    }
    return $out;
}

/** The Market Snapshot card of the listing's town ('' when the report has no page of its own for it: the link then opens the builder on the listing's board). */
function kit_market_key(array $k): string {
    $city = strtolower($k['city']);
    if ($city !== '') foreach (market_card_defs() as $key => $d) if (strtolower((string)($d['town'] ?? '')) === $city) return (string)$key;
    return $k['market'];
}

/** The title a request about ad space is kept under, which is also how the kit finds it again. */
function kit_ad_title(array $k): string {
    return mb_substr('Ad space: ' . $k['address'] . ($k['city'] !== '' ? ', ' . $k['city'] : ''), 0, 200);
}

/** The requests about ad space already sent for this listing, newest first: [['when' => "Dec 20", 'details'], …]. */
function kit_ad_requests(mysqli $conn, array $ctx, array $k): array {
    if (!mk_table_exists($conn, 'marketing_requests')) return [];
    $in = implode(',', array_map('intval', $ctx['ids']));
    $title = kit_ad_title($k);
    $st = $conn->prepare("SELECT UNIX_TIMESTAMP(created_at) AS t, details FROM marketing_requests WHERE intake_id IN ({$in}) AND kind = 'ad_space' AND title = ? ORDER BY id DESC LIMIT 10");
    $st->bind_param('s', $title); $st->execute();
    $out = [];
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $out[] = ['when' => (new DateTimeImmutable('@' . (int)$r['t']))->setTimezone(new DateTimeZone('America/Denver'))->format('M j'),
                  'details' => (string)$r['details']];
    }
    $st->close();
    return $out;
}

/**
 * Send a request about digital ad space for one listing: saved first, then
 * emailed to the marketing team with Reply-To the agent. $papers are keys of
 * KIT_AD_PAPERS. Returns ['ok' | 'err', the text to show].
 */
function kit_ad_send(mysqli $conn, array $ctx, array $k, array $papers, string $note): array {
    $papers = array_values(array_intersect(array_keys(KIT_AD_PAPERS), $papers));
    $note = mb_substr(trim($note), 0, 2000);
    if (!$papers) return ['err', 'Choose at least one paper.'];
    if (!empty($ctx['preview'])) return ['err', 'This is a preview: nothing was sent.'];
    $u = $ctx['user']; $who = trim($u['first_name'] . ' ' . $u['last_name']) ?: (string)$u['email'];
    $names = implode(', ', array_map(fn($p) => KIT_AD_PAPERS[$p], $papers));
    $title = kit_ad_title($k);
    $details = $names . ($note !== '' ? "\n" . $note : '');
    $rid = 0;
    if (mk_table_exists($conn, 'marketing_requests')) {
        $kind = 'ad_space'; $acct = (int)$ctx['acct']['id']; $uid = (int)$u['id']; $dest = $k['url'];
        $st = $conn->prepare("INSERT INTO marketing_requests (intake_id, user_id, kind, title, details, destination) VALUES (?, ?, ?, ?, ?, ?)");
        $st->bind_param('iissss', $acct, $uid, $kind, $title, $details, $dest);
        $st->execute(); $rid = (int)$conn->insert_id; $st->close();
    }
    $e = fn($v) => nl2br(htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'), false);
    $row = fn(string $l, string $v) => '<tr><td style="padding:4px 12px 4px 0;color:#6b7280;vertical-align:top;">' . $l . '</td><td>' . $v . '</td></tr>';
    $html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#111;">'
          . '<p><strong>' . $e($who) . '</strong> (' . $e($ctx['acct']['agent_name']) . ') asked about digital ad space from their Listing Kit.</p>'
          . '<table style="border-collapse:collapse;font-size:14px;">'
          . $row('Listing', $e($k['address'] . ($k['city'] !== '' ? ', ' . $k['city'] : '')) . ($k['price'] !== '' ? ' · ' . $e($k['price']) : ''))
          . ($k['url'] !== '' ? $row('Page', '<a href="' . htmlspecialchars($k['url'], ENT_QUOTES, 'UTF-8') . '">' . $e($k['url']) . '</a>') : '')
          . $row('Papers', $e($names))
          . $row('Note', $note !== '' ? $e($note) : '—')
          . $row('From', $e($u['email']))
          . '</table>'
          . '<p style="color:#6b7280;font-size:12px;">Reply to this email to reach ' . $e($who) . ' directly.' . ($rid ? " Request #{$rid}." : '') . '</p></div>';
    [$sent, $detail] = portal_send_mail('Ad space: ' . $k['address'] . ' (' . $ctx['acct']['agent_name'] . ')', $html, (string)$u['email'], $who);
    if ($rid) {
        $st = $conn->prepare("UPDATE marketing_requests SET email_status = ?, email_error = ? WHERE id = ?");
        $err = $sent === 'sent' ? null : mb_substr($detail, 0, 500);
        $st->bind_param('ssi', $sent, $err, $rid); $st->execute(); $st->close();
    }
    return $sent === 'sent' ? ['ok', 'Sent. The marketing team will get back to you about ' . $names . '.']
                            : ['err', 'Sorry, that could not be sent just now. Please email it to ' . PORTAL_MARKETING_EMAIL . '.'];
}
