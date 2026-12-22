<?php
/**
 * portal.php — shared code for the agent portal (portal/*.php).
 * Plan: docs/AGENT_PORTAL_PLAN.md. Built 2026-10-01.
 *
 * THE RULE: a portal page never takes an agent or account id from the request.
 * portal_context() works out whose portal this is from the signed-in user
 * (users.intake_id, read from the database on every request) and every query on
 * every portal page is scoped by the ids it returns. When a page acts on one
 * item it was handed an id for (a QR code, say), it checks that item belongs to
 * the context's ids before touching it.
 *
 * Admins may preview any account with ?preview=<intake id>; the page then
 * carries a banner, and portal_url() keeps the parameter on every link and
 * form. A non-admin's ?preview= is ignored.
 *
 * Every refusal is a 403 page that says which gate stopped the person, never a
 * redirect (see require_role() in auth.php for why a guard must not redirect).
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/whats_new.php';   // What's New: the bell and the banner in the header (2026-11-14)
require_once __DIR__ . '/approvals.php';   // Approvals: what is waiting for the person, for the menu and Home (2026-11-29)

/** Where agents' questions and requests go (Nikki, 2026-10-01: the team inbox, not a person). */
if (!defined('PORTAL_MARKETING_EMAIL')) define('PORTAL_MARKETING_EMAIL', 'marketing@monthaus.com');

/**
 * Email the marketing inbox from the portal: SendGrid's API from a monthaus.com
 * address, with Reply-To set to the agent so marketing can simply reply.
 * Deliberately NOT hs_send_email(): that one only mails
 * HOT_SHEET_ALLOWED_RECIPIENTS until Hot Sheets go live, and would silently
 * block marketing@. Returns ['sent'|'failed', detail].
 */
function portal_send_mail(string $subject, string $html, string $reply_email, string $reply_name): array {
    if (!defined('SENDGRID_API_KEY') || SENDGRID_API_KEY === '') return ['failed', 'SENDGRID_API_KEY not set'];
    $text = trim(html_entity_decode(strip_tags(preg_replace(['#<br\s*/?>#i', '#</(tr|div|p)>#i'], ["\n", "\n"], $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $payload = [
        'personalizations' => [['to' => [['email' => PORTAL_MARKETING_EMAIL]]]],
        'from'     => ['email' => 'portal@monthaus.com', 'name' => 'Mont Haus Agent Portal'],
        'subject'  => $subject,
        'content'  => [['type' => 'text/plain', 'value' => $text], ['type' => 'text/html', 'value' => $html]],
    ];
    if (filter_var($reply_email, FILTER_VALIDATE_EMAIL)) $payload['reply_to'] = ['email' => $reply_email, 'name' => $reply_name];
    $ch = curl_init(getenv('MH_SENDGRID_URL') ?: 'https://api.sendgrid.com/v3/mail/send');   // env: test harness only
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . SENDGRID_API_KEY, 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
    ]);
    $body = (string)curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch);
    if ($code >= 200 && $code < 300) return ['sent', "HTTP {$code}"];
    error_log("portal_send_mail: HTTP {$code} {$err} " . substr($body, 0, 300));
    return ['failed', "HTTP {$code}" . ($err ? " {$err}" : '')];
}

/**
 * Change alert (Nikki, 2026-10-12): anything an agent changes on their portal
 * (phone, bio, social handles, Hot Sheet subscription) is emailed to
 * marketing@ with who, what, before, after and when, and left as a note on
 * their agent page (marketing_notes), so the admin side sees it too.
 * $changes: [[field label, before, after], ...]; nothing is sent for [].
 * A before/after pair of strings is one row of a What / Before / After
 * table. A pair of ARRAYS is a list (towns served, Hot Sheet areas) and
 * reads as words instead (Nikki, 2026-11-04: the towns alert printed the
 * raw JSON keys): what was added, what was removed, then the whole list as
 * it stands now. A list is flat names, or [group => [names]] (towns by
 * area), in which case "now" is printed one group per line.
 * Returns 'sent' | 'failed' | 'none'.
 */
function portal_change_alert(mysqli $conn, array $ctx, string $what, array $changes): string {
    if (!$changes) return 'none';
    $u    = $ctx['user'];
    $who  = trim((string)$u['first_name'] . ' ' . (string)$u['last_name']) ?: (string)$u['email'];
    $acct = (string)$ctx['acct']['agent_name'];
    $when = (new DateTime('now', new DateTimeZone('America/Denver')))->format('D, M j, Y g:i A T');
    $cut  = fn($v) => mb_strlen((string)$v) > 600 ? mb_substr((string)$v, 0, 600) . '…' : (string)$v;
    $e    = fn($v) => nl2br(htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'), false);
    $lines = []; $rows = ''; $blocks = '';
    foreach ($changes as [$label, $before, $after]) {
        if (is_array($before) || is_array($after)) {
            [$bflat, ]        = portal_list_items((array)$before);
            [$aflat, $groups] = portal_list_items((array)$after);
            $added   = array_values(array_diff($aflat, $bflat));
            $removed = array_values(array_diff($bflat, $aflat));
            $n   = count($aflat);
            $now = $groups ? array_map(fn($g, $items) => $g . ': ' . implode(', ', $items), array_keys($groups), $groups) : [implode(', ', $aflat)];
            $lines[] = "- {$label}: " . implode('; ', array_filter([
                $added   ? 'added ' . implode(', ', $added)     : '',
                $removed ? 'removed ' . implode(', ', $removed) : '',
                $n ? "now {$n}: " . implode(' | ', $now) : 'now none',
            ]));
            $blocks .= '<p style="margin:18px 0 4px;"><strong>' . $e($label) . '</strong></p>'
                     . ($added   ? '<p style="margin:0 0 4px;"><span style="color:#6b7280;">Added:</span> ' . $e(implode(', ', $added)) . '</p>' : '')
                     . ($removed ? '<p style="margin:0 0 4px;"><span style="color:#6b7280;">Removed:</span> ' . $e(implode(', ', $removed)) . '</p>' : '')
                     . '<p style="margin:10px 0 2px;color:#6b7280;">' . ($n ? "Now ({$n}):" : 'None now.') . '</p>';
            foreach ($n ? $now : [] as $line) $blocks .= '<p style="margin:0 0 2px 12px;">' . $e($line) . '</p>';
            continue;
        }
        $b = trim(html_entity_decode(strip_tags((string)$before), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $a = trim(html_entity_decode(strip_tags((string)$after),  ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $lines[] = "- {$label}: " . ($b === '' ? '(blank)' : '"' . $cut($b) . '"') . ' → ' . ($a === '' ? '(blank)' : '"' . $cut($a) . '"');
        $rows .= '<tr><td style="padding:6px 12px 6px 0;color:#6b7280;vertical-align:top;white-space:nowrap;">' . $e($label) . '</td>'
               . '<td style="padding:6px 12px 6px 0;vertical-align:top;color:#6b7280;">' . ($b === '' ? '—' : $e($cut($b))) . '</td>'
               . '<td style="padding:6px 0;vertical-align:top;">' . ($a === '' ? '—' : $e($cut($a))) . '</td></tr>';
    }
    // The note on their agent page.
    if (mk_table_exists($conn, 'marketing_notes')) {
        $content = "Portal: {$who} changed their {$what} ({$when})\n" . implode("\n", $lines);
        $iid = (int)$ctx['acct']['id']; $uid = (int)$u['id'];
        $st = $conn->prepare("INSERT INTO marketing_notes (intake_id, content, created_by) VALUES (?, ?, ?)");
        if ($st) { $st->bind_param('isi', $iid, $content, $uid); $st->execute(); $st->close(); }
    }
    $html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#111;">'
          . '<p><strong>' . $e($who) . '</strong> (' . $e($acct) . ') changed their <strong>' . $e($what) . '</strong> on the agent portal, ' . $e($when) . '.</p>'
          . ($rows === '' ? '' : '<table style="border-collapse:collapse;font-size:14px;"><tr><th style="text-align:left;padding:0 12px 6px 0;color:#6b7280;font-weight:normal;">What</th>'
          . '<th style="text-align:left;padding:0 12px 6px 0;color:#6b7280;font-weight:normal;">Before</th><th style="text-align:left;padding:0 0 6px;color:#6b7280;font-weight:normal;">After</th></tr>'
          . $rows . '</table>')
          . $blocks
          . '<p style="margin-top:18px;"><a href="' . htmlspecialchars(rtrim(SITE_URL, '/') . '/agent.php?id=' . (int)$ctx['acct']['id']) . '" '
          . 'style="background:#2b3038;color:#fff;text-decoration:none;padding:10px 16px;border-radius:4px;display:inline-block;">Open their agent page</a></p>'
          . '<p style="color:#6b7280;font-size:12px;">The website picks profile changes up within the hour. Reply to this email to reach ' . $e($who) . ' directly.</p></div>';
    [$status] = portal_send_mail("Profile change: {$acct} ({$what})", $html, (string)$u['email'], $who);
    return $status;
}

/** A change-alert list: flat names, or [group => [names]]. Returns [every name in order, the groups with their names ([] when flat)]. */
function portal_list_items(array $v): array {
    $flat = []; $groups = [];
    foreach ($v as $k => $x) {
        if (is_array($x)) {
            $items = array_values(array_map('strval', $x));
            if (!$items) continue;
            $groups[(string)$k] = $items; array_push($flat, ...$items);
        } else {
            $flat[] = (string)$x;
        }
    }
    return [$flat, $groups];
}

/**
 * The account's live listings (and its teams'), from the Hot Sheet feed copy
 * (hs_listing_state): matched by MLS identity, else by name, like the
 * Instagram tool's social_listings(); one property on two boards is one row.
 */
function portal_listings(mysqli $conn, array $ctx): array {
    if (!mk_table_exists($conn, 'hs_listing_state')) return [];
    $ids = implode(',', array_map('intval', $ctx['ids']));   // from portal_context, never the request
    $conds = []; $types = ''; $vals = [];
    $r = $conn->query("SELECT DISTINCT market, mls_agent_id FROM agent_mls_ids WHERE intake_id IN ({$ids}) AND mls_agent_id <> ''");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $i) {
        $conds[] = '(market = ? AND (list_agent_mls_id = ? OR colist_agent_mls_id = ?))';
        $types .= 'sss'; array_push($vals, $i['market'], $i['mls_agent_id'], $i['mls_agent_id']);
    }
    foreach ($ctx['scopes'] as $sc) {
        $n = strtolower(trim((string)$sc['name']));
        if ($n === '') continue;
        $conds[] = '(LOWER(list_agent_name) = ? OR LOWER(colist_agent_name) = ?)';
        $types .= 'ss'; array_push($vals, $n, $n);
    }
    if (!$conds) return [];
    $st = $conn->prepare("SELECT market, listing_key, mls_id, status, is_rental, property_type, address, city, list_price, beds, baths, sqft, primary_photo, url
                            FROM hs_listing_state
                           WHERE in_feed = 1 AND status IN ('Active','Active Under Contract','Pending','Coming Soon')
                             AND (" . implode(' OR ', $conds) . ")
                           ORDER BY (market = 'recolorado'), is_rental, list_price DESC, address");
    $st->bind_param($types, ...$vals); $st->execute();
    $out = []; $seen = [];
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $l) {
        $k = strtolower(preg_replace('/\s+/', ' ', trim((string)$l['address']))) . '|' . strtolower(trim((string)$l['city'])) . '|' . (int)$l['is_rental'];
        if (isset($seen[$k])) continue;
        $seen[$k] = true; $out[] = $l;
    }
    $st->close();
    return $out;
}

/**
 * The account's pocket (off-MLS) listings (sql/pocket_listings_v1.sql,
 * 2026-10-14): entered by admins on the agent page, shown after the MLS
 * listings on My Profile, never on the website. Available and Under Contract
 * only; sold and withdrawn stay on the admin page. Scoped by the context's
 * ids (the person and their teams), never the request.
 */
function portal_pocket_listings(mysqli $conn, array $ctx): array {
    if (!mk_table_exists($conn, 'pocket_listings')) return [];
    $ids = implode(',', array_map('intval', $ctx['ids']));
    $r = $conn->query("SELECT * FROM pocket_listings WHERE intake_id IN ({$ids}) AND status IN ('available', 'under_contract')
                        ORDER BY FIELD(status, 'available', 'under_contract'), is_rental, list_price DESC, id DESC");
    return $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
}

/** A pocket listing's state for the card: [label, css class]. */
function portal_pocket_state(array $p): array {
    return (string)($p['status'] ?? '') === 'under_contract' ? ['Under Contract', 'pending'] : ['Available', 'active'];
}

/** A plain, branded 403 that names the reason. */
function portal_stop(string $title, string $why): never {
    http_response_code(403);
    $email = htmlspecialchars((string)($_SESSION['user_email'] ?? ''), ENT_QUOTES);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . htmlspecialchars($title) . '</title>'
       . '<style>body{font-family:"Public Sans",system-ui,-apple-system,sans-serif;max-width:34rem;'
       . 'margin:16vh auto;padding:0 1.5rem;color:#1f242c;line-height:1.6;background:#f6f7f9}'
       . 'h1{font-family:"Cormorant Garamond",Georgia,serif;font-weight:500;font-size:2rem;margin:0 0 .6rem}'
       . 'p{color:#434b57}code{background:#eceff3;padding:.1rem .35rem;border-radius:3px;font-size:.9em}'
       . 'a{color:#4a5569}</style></head><body>'
       . '<h1>' . htmlspecialchars($title) . '</h1>'
       . '<p>' . $why . '</p>'
       . ($email !== '' ? '<p style="font-size:.9em;color:#848d99">Signed in as <code>' . $email . '</code>. '
       . '<a href="/logout.php">Sign out</a></p>' : '')
       . '</body></html>';
    exit;
}

/**
 * Whose portal this is. Returns:
 *   user     the signed-in users row
 *   acct     the marketing_intakes row being shown (an agent, or a team)
 *   ids      account id plus, for a team, its members' ids: what QR codes are
 *            scoped by (a code belongs to a sign, not to billing)
 *   preview  true when an admin is looking at someone else's portal
 */
function portal_context(mysqli $conn): array {
    require_login();   // includes the ACCESS_ALLOWLIST gate

    if (!mk_column_exists($conn, 'users', 'intake_id')) {
        portal_stop('Not ready yet', 'The agent portal is not switched on yet '
            . '(<code>sql/portal_identity_v1.sql</code> has not been run).');
    }

    $uid = (int)($_SESSION['user_id'] ?? 0);
    $send_col = mk_column_exists($conn, 'users', 'send_access') ? ', send_access' : '';   // sql/users_send_access.sql (2026-12-22)
    $st = $conn->prepare("SELECT id, first_name, last_name, email, role, is_active, intake_id{$send_col} FROM users WHERE id = ? LIMIT 1");
    $st->bind_param('i', $uid);
    $st->execute();
    $user = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$user || !(int)$user['is_active']) {
        portal_stop('No access', 'This account is not active. Please email ' . PORTAL_MARKETING_EMAIL . '.');
    }

    // A Social Media Coordinator (inc/auth.php): the role as the database has it NOW, so a login that was made a
    // coordinator after it signed in is held to the coordinator's pages at once, not at its next sign-in.
    $coord = ($user['role'] ?? '') === 'coordinator';
    if ($coord) coordinator_gate(true);
    // VIEW AS a coordinator (Nikki, 2026-12-22: "see what he sees"): an admin's ?as=<user id>, opened from Portal Users
    // or the roster's Staff list, shows the portal exactly as that coordinator gets it: their accounts and dropdown,
    // their menu, no Spend, no amounts, MH Send only if ticked. It is a preview like an agent's (?preview=<account>,
    // which says which of their accounts): look only. Nothing is kept in the session; portal_url() carries both.
    $view_as = null;
    if (!$coord && is_elevated_admin() && isset($_GET['as'])) {
        $st = $conn->prepare("SELECT id, first_name, last_name, email, role, is_active, intake_id{$send_col} FROM users WHERE id = ? AND role = 'coordinator' AND is_active = 1 LIMIT 1");
        $as_id = (int)$_GET['as'];
        $st->bind_param('i', $as_id);
        $st->execute();
        $view_as = $st->get_result()->fetch_assoc() ?: null;
        $st->close();
        if (!$view_as) portal_stop('Nobody to view as', 'That login is not an active Social Media Coordinator. <a href="/users.php">Back to Portal Users</a>');
        coordinator_gate(true);   // a page that is closed to them is closed in the preview too
    }
    $GLOBALS['PORTAL_NO_SPEND'] = $coord || (bool)$view_as;   // portal_no_spend(): a coordinator is shown no amount on any page (2026-12-22)

    $preview = false;
    $iid = (int)($user['intake_id'] ?? 0);
    // A coordinator may work for several accounts (2026-12-21), one at a time: the one picked in the bar at the top,
    // kept in the session; the Portal account on Portal Users until they pick, and again if the pick is taken away.
    $coord_accts = [];
    if ($coord) {
        $coord_accts = coordinator_accounts($conn, (int)$user['id'], $iid);
        if (isset($_GET['work_for']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            if (isset($coord_accts[(int)$_GET['work_for']])) $_SESSION['coord_account'] = (int)$_GET['work_for'];
            header('Location: /portal/', true, 302);
            exit();
        }
        $pick = (int)($_SESSION['coord_account'] ?? 0);
        if (isset($coord_accts[$pick])) $iid = $pick;
        elseif ($coord_accts && !isset($coord_accts[$iid])) $iid = (int)array_key_first($coord_accts);
    }
    if ($view_as) {
        // The coordinator's accounts; ?preview= picks one of them, else their Portal account.
        $preview = true;
        $coord_accts = coordinator_accounts($conn, (int)$view_as['id'], (int)($view_as['intake_id'] ?? 0));
        $iid = (int)($_GET['preview'] ?? 0);
        if (!isset($coord_accts[$iid])) $iid = isset($coord_accts[(int)$view_as['intake_id']]) ? (int)$view_as['intake_id'] : (int)(array_key_first($coord_accts) ?? 0);
        if ($iid <= 0) portal_stop('Nothing to show', 'This coordinator has no active account to work for yet. <a href="/users.php">Back to Portal Users</a>');
        $coord = true;   // from here on the portal is built as theirs
    } elseif (!$coord && is_elevated_admin() && isset($_GET['preview'])) {
        $iid = (int)$_GET['preview'];
        $preview = true;
    }
    if ($iid <= 0) {
        if (is_elevated_admin()) {
            portal_stop('Choose an agent to preview', 'Admins see the portal through an agent\'s eyes. '
                . 'Open it from an agent with <code>/portal/?preview=&lt;id&gt;</code>, '
                . 'or link your own login to an account on the <a href="/users.php">Users</a> page.');
        }
        portal_stop('Almost there', 'Your sign-in works, but it is not connected to your marketing '
            . 'account yet. The marketing team will set that up; there is nothing you need to do.');
    }

    $cols = 'id, agent_name, slug, is_active, status, headshot_url, headshot_face_url'
          . (mk_column_exists($conn, 'marketing_intakes', 'entity_type') ? ', entity_type' : '');
    $st = $conn->prepare("SELECT {$cols} FROM marketing_intakes WHERE id = ? LIMIT 1");
    $st->bind_param('i', $iid);
    $st->execute();
    $acct = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$acct || !(int)$acct['is_active'] || ($acct['status'] ?? '') === 'archived') {
        portal_stop('No access', 'This marketing account is no longer active. Please email ' . PORTAL_MARKETING_EMAIL . '.');
    }
    if (in_array($acct['entity_type'] ?? 'agent', ['staff', 'corporate'], true)) {   // corporate: the company's own account, admin side only
        portal_stop('No access', 'The agent portal is for agents.');
    }
    // A login is linked to a PERSON (Nikki, 2026-10-08): team marketing is shown
    // on each member's own portal, so a login pointed at a team row is a setup
    // mistake, not a way in. An admin may still preview a team row (the roster's
    // eye icon), which shows the team's own section alone.
    // A coordinator is the exception: they work FOR an account, and a team's is the usual one. Their portal is
    // then the team's own (its listings are every member's), without Spend (COORDINATOR_CLOSED in inc/auth.php).
    if (($acct['entity_type'] ?? 'agent') === 'team' && !$preview && !$coord) {   // ($coord covers a View as of one too)
        portal_stop('Almost there', 'Your sign-in is linked to the team account <strong>' . ph($acct['agent_name'])
            . '</strong> rather than to you. The marketing team will point it at your own account; the team\'s '
            . 'marketing then appears on your portal as its own section. Nothing you need to do.');
    }

    // The teams this person belongs to: each becomes a section on their portal
    // (advertising, print orders, spend, QR codes), seen by every member alike.
    $teams = [];
    if (($acct['entity_type'] ?? 'agent') !== 'team' && mk_table_exists($conn, 'team_members')) {
        $st = $conn->prepare("SELECT t.id, t.agent_name, t.initials FROM team_members tm JOIN marketing_intakes t ON t.id = tm.team_id
                               WHERE tm.member_id = ? AND t.is_active = 1 AND t.status <> 'archived' ORDER BY t.agent_name, t.id");
        $mid = (int)$acct['id'];
        $st->bind_param('i', $mid);
        $st->execute();
        // 'short': the team's initials from its roster row ("WB"), else its name; headings read "WB Marketing Spend" (Nikki, 2026-10-14).
        foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $t) $teams[] = ['id' => (int)$t['id'], 'name' => (string)$t['agent_name'], 'short' => trim((string)($t['initials'] ?? '')) ?: (string)$t['agent_name']];
        $st->close();
    }

    // ids: whose QR codes this portal lists. A person: their own and their teams'.
    // A team (preview only): the team's and its members'.
    $ids = [(int)$acct['id']];
    foreach ($teams as $t) $ids[] = $t['id'];
    if (($acct['entity_type'] ?? 'agent') === 'team' && mk_table_exists($conn, 'team_members')) {
        $st = $conn->prepare("SELECT member_id FROM team_members WHERE team_id = ?");
        $tid = (int)$acct['id'];
        $st->bind_param('i', $tid);
        $st->execute();
        foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $m) $ids[] = (int)$m['member_id'];
        $st->close();
    }

    // scopes: the accounts whose advertising, orders, spend and files this
    // portal shows, the person first, then each team. Every page scopes its
    // queries to these ids and nothing else.
    $scopes = [['id' => (int)$acct['id'], 'name' => (string)$acct['agent_name'], 'short' => '', 'team' => false]];
    foreach ($teams as $t) $scopes[] = ['id' => $t['id'], 'name' => $t['name'], 'short' => $t['short'], 'team' => true];

    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    // The boards the person (and their teams) hold an identity on: My Tools shows MH Send
    // to Aspen and Vail members only, for now (Nikki, 2026-10-25).
    $markets = [];
    $in = implode(',', array_map('intval', array_values(array_unique($ids))));
    $r  = $conn->query("SELECT DISTINCT market FROM agent_mls_ids WHERE intake_id IN ({$in}) AND mls_agent_id <> ''");
    while ($r && ($m = $r->fetch_row())) $markets[] = (string)$m[0];
    $ctx = ['user' => $user, 'acct' => $acct, 'ids' => array_values(array_unique($ids)), 'preview' => $preview,
            'teams' => $teams, 'scopes' => $scopes, 'markets' => $markets, 'coordinator' => $coord, 'coord_accounts' => $coord_accts, 'view_as' => $view_as];
    // What's New (2026-11-14): worked out here, while the connection is open; portal_header() only draws it.
    try { $ctx['whats_new'] = wn_portal_state($conn, $ctx); }
    catch (Throwable $e) { error_log('whats_new: ' . $e->getMessage()); $ctx['whats_new'] = ['items' => [], 'new' => [], 'new_more' => 0, 'latest' => 0, 'can_mark' => false]; }
    // Approvals (2026-11-29): what has been sent to them, and what is waiting for an answer. null until sql/approvals_v1.sql has run.
    try { $ctx['approvals'] = ap_ready($conn) ? ap_portal_summary($conn, $ctx) : null; }
    catch (Throwable $e) { error_log('approvals: ' . $e->getMessage()); $ctx['approvals'] = null; }
    // Memberships (2026-12-19): in the menu only for a person, or a team of theirs, that has one on record.
    $ctx['memberships'] = 0;
    try {
        $sin = implode(',', array_map(fn($s) => (int)$s['id'], $scopes)) ?: '0';
        $r = $conn->query("SELECT COUNT(*) FROM marketing_campaigns WHERE medium = 'membership' AND intake_id IN ({$sin})");
        $ctx['memberships'] = $r ? (int)$r->fetch_row()[0] : 0;
    } catch (Throwable $e) { error_log('memberships: ' . $e->getMessage()); }
    // Listings (2026-12-21): how many MLS and pocket listings the account and its teams have: [MLS, pocket]. The home
    // page says the numbers.
    $ctx['listings_n'] = [0, 0];
    try { $ctx['listings_n'] = [count(portal_listings($conn, $ctx)), count(portal_pocket_listings($conn, $ctx))]; }
    catch (Throwable $e) { error_log('listings_n: ' . $e->getMessage()); }
    return $ctx;
}

/**
 * The accounts a Social Media Coordinator works for, [id => name]: the Portal account of their login (users.intake_id)
 * first, then the ones ticked for them on Portal Users (coordinator_accounts, sql/users_role_coordinator.sql), by name.
 * Only accounts that are active and an agent's or a team's. Without the table, the Portal account alone.
 */
function coordinator_accounts(mysqli $conn, int $user_id, int $main): array {
    $ids = [$main];
    try {
        if (mk_table_exists($conn, 'coordinator_accounts') && ($r = $conn->query('SELECT intake_id FROM coordinator_accounts WHERE user_id = ' . $user_id))) {
            foreach ($r->fetch_all(MYSQLI_ASSOC) as $row) $ids[] = (int)$row['intake_id'];
        }
    } catch (Throwable $e) { error_log('coordinator_accounts: ' . $e->getMessage()); }
    $ids = array_values(array_unique(array_filter($ids, fn($i) => $i > 0)));
    if (!$ids) return [];
    $out = [];
    $et = mk_column_exists($conn, 'marketing_intakes', 'entity_type');
    $r = $conn->query('SELECT id, agent_name FROM marketing_intakes WHERE id IN (' . implode(',', $ids) . ") AND is_active = 1 AND status <> 'archived'"
                    . ($et ? " AND entity_type NOT IN ('staff', 'corporate')" : '') . ' ORDER BY (id = ' . $main . ') DESC, agent_name, id');
    while ($r && ($row = $r->fetch_assoc())) $out[(int)$row['id']] = (string)$row['agent_name'];
    return $out;
}

/**
 * The names, lower case, of the teams this portal works for: the person's teams, and the account itself when it is a
 * team's (an admin's preview of a team, a coordinator's portal). What the Presented by lists match a team by.
 */
function portal_team_names(array $ctx): array {
    $out = array_map(fn($t) => strtolower(trim((string)$t['name'])), (array)($ctx['teams'] ?? []));
    if (($ctx['acct']['entity_type'] ?? 'agent') === 'team') $out[] = strtolower(trim((string)$ctx['acct']['agent_name']));
    return array_values(array_unique(array_filter($out, 'strlen')));
}

/** The account ids whose items this portal may show (the person and their teams), as a SQL IN list. Ints from the context only. */
function portal_scope_in(array $ctx): string {
    return implode(',', array_map(fn($s) => (int)$s['id'], $ctx['scopes']));
}

/**
 * The scope a page is asked for: ?team=<id> when it is one of the person's
 * teams, else the person's own account. Never an id the context did not list.
 */
function portal_scope(array $ctx, int $team_id): array {
    foreach ($ctx['scopes'] as $s) if ($s['team'] && $s['id'] === $team_id) return $s;
    return $ctx['scopes'][0];
}

/** "Weber Boxer Group" for a team scope, '' for the person's own. */
function portal_scope_name(array $scope): string {
    return $scope['team'] ? (string)$scope['name'] : '';
}

/** Who the broker-side figure belongs to, in the spend words: "You" or "The team". */
function portal_scope_you(array $scope): string {
    return $scope['team'] ? 'The team' : 'You';
}

/** Link inside the portal, keeping an admin's ?preview= on it. */
function portal_url(array $ctx, string $path, array $q = []): string {
    if ($ctx['preview']) $q = ['preview' => (int)$ctx['acct']['id']] + (!empty($ctx['view_as']) ? ['as' => (int)$ctx['view_as']['id']] : []) + $q;   // 'as': an admin's View as a coordinator
    return $path . ($q ? '?' . http_build_query($q) : '');
}

function portal_csrf_ok(): bool {
    return hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($_POST['csrf_token'] ?? ''));
}

function ph($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** $1,234, or $1,234.50 when the cents matter. */
function portal_money(float $v): string {
    $v = round($v, 2);
    return '$' . number_format($v, abs($v - round($v)) < 0.005 ? 0 : 2);
}

/** Outlet names, as agent.php's $platform_labels shows them. Keep in step. */
function portal_platform_label(string $p): string {
    return [
        'vail_daily' => 'Vail Daily', 'aspen_daily' => 'Aspen Daily News',
        'aspen_times' => 'Aspen Times', 'vail_bc_mag' => 'Vail BC Mag', 'social_meta' => 'Meta (Facebook/Instagram)',
        'social_instagram' => 'Instagram', 'google' => 'Google', 'other' => 'Advertising', 'membership' => 'Membership',
    ][$p] ?? ucwords(str_replace('_', ' ', $p));
}

/** A placement row that is a membership (campaign_membership_v1.sql, 2026-10-14), not an ad. */
function portal_is_membership(array $c): bool {
    return (string)($c['medium'] ?? '') === 'membership';
}

/** "March 5, 2026" (US order since 2026-10-09, Nikki), or '' for no date. */
function portal_date(?string $d): string {
    $d = trim((string)$d);
    if ($d === '' || $d === '0000-00-00') return '';
    $t = strtotime($d);
    return $t ? date('F j, Y', $t) : '';
}

/**
 * When a placement ran, in plain words (US order, Nikki 2026-10-09):
 * "August 13-31, 2026", "August 13 - September 2, 2026", "December 20, 2026 -
 * January 5, 2027", "From March 5, 2026", or "Dates to be confirmed".
 */
function portal_run_words(?string $start, ?string $end): string {
    $s = ($start ?? '') !== '' && $start !== '0000-00-00' ? strtotime($start) : false;
    $e = ($end ?? '') !== '' && $end !== '0000-00-00' ? strtotime($end) : false;
    if (!$s && !$e) return 'Dates to be confirmed';
    if ($s && !$e)  return 'From ' . date('F j, Y', $s);
    if (!$s && $e)  return 'Until ' . date('F j, Y', $e);
    if (date('Y-m', $s) === date('Y-m', $e)) return date('j', $s) === date('j', $e) ? date('F j, Y', $s) : date('F j', $s) . '-' . date('j, Y', $e);
    if (date('Y', $s) === date('Y', $e)) return date('F j', $s) . ' - ' . date('F j, Y', $e);
    return date('F j, Y', $s) . ' - ' . date('F j, Y', $e);
}

/**
 * What an item cost, as one figure for the header line (Nikki, 2026-10-09:
 * "$400 spent"): everything on the spend for it, whoever pays. "Amount being
 * finalised" while the figure is not set; '' when there is nothing yet.
 */
function portal_spend_total_words(array $sp): string {
    if ($sp['billed_with'] !== '') return 'Included in ' . $sp['billed_with'];
    $total = (float)$sp['broker'] + (float)$sp['mh'] + (float)$sp['unassigned'] + (float)($sp['direct'] ?? 0);
    if ($total > 0) return portal_money($total) . ' spent';
    if ($sp['pending']) return 'Amount being finalised';
    if ($sp['lines'] > 0) return 'No charge';
    return '';
}

/**
 * What an ad costs, as it was set up: "$750/mo", "$400", "$125 per Saturday"
 * (Nikki, 2026-11-30: the running total confused, so the Advertising pages
 * show the rate; what was paid month by month stays on Spend). Read from the
 * ad's own billing mode and amount, never worked out from its months; an ad
 * with no amount recorded shows nothing. $sp is portal_item_spend()'s.
 */
function portal_campaign_cost_words(array $c, array $sp): string {
    if (portal_no_spend()) return '';
    if (($sp['billed_with'] ?? '') !== '') return 'Included in ' . $sp['billed_with'];
    $mode   = (string)($c['billing_mode'] ?? 'one_time');
    $budget = (float)($c['budget'] ?? 0);
    if ($mode === 'per_unit') {
        $rate = (float)($c['unit_rate'] ?? 0);
        if ($rate <= 0) return '';
        $unit = trim((string)($c['unit_label'] ?? ''));
        $w = portal_money($rate) . ($unit !== '' ? ' per ' . $unit : ' each');
    } elseif ($budget <= 0) {
        return '';
    } elseif ($mode === 'monthly' || $mode === 'monthly_flat') {
        $w = portal_money($budget) . '/mo';
    } elseif ($mode === 'annual') {
        $w = portal_money($budget) . '/yr';
    } else {
        $w = portal_money($budget);
    }
    return $w;
}

/** A placement's state in the agent's words: Active / Starts 5 March 2026 / Planned / Ended. ("Active" was "Running now" until 2026-12-03; the pages draw it green: .pt-state.pt-on.) */
function portal_campaign_state(array $c): string {
    $today  = date('Y-m-d');
    $status = (string)($c['status'] ?? 'planned');
    $start  = (string)($c['start_date'] ?? ''); $end = (string)($c['end_date'] ?? '');
    if ($status === 'ended' || ($end !== '' && $end !== '0000-00-00' && $end < $today)) return 'Ended';
    if ($start !== '' && $start !== '0000-00-00' && $start > $today) return 'Starts ' . portal_date($start);
    if ($status === 'active' || ($start !== '' && $start !== '0000-00-00')) return 'Active';
    return 'Planned';
}

/**
 * A membership's state in the agent's words (2026-10-14): Active member /
 * Renews soon (60 days out) / Renewal due (the date has passed and nobody has
 * marked it ended) / Starts March 5, 2026 / Ended / Being set up.
 */
function portal_membership_state(array $c): string {
    $today  = date('Y-m-d');
    $status = (string)($c['status'] ?? 'planned');
    $start  = (string)($c['start_date'] ?? ''); $end = (string)($c['end_date'] ?? '');
    $has_s  = $start !== '' && $start !== '0000-00-00';
    $has_e  = $end !== '' && $end !== '0000-00-00';
    if ($status === 'ended') return 'Ended';
    if ($has_e && $end < $today) return 'Renewal due';
    if ($has_s && $start > $today) return 'Starts ' . portal_date($start);
    if ($has_e && (strtotime($end) - strtotime($today)) <= 60 * 86400) return 'Renews soon';
    if ($status === 'active' || $has_s) return 'Active member';
    return 'Being set up';
}

/** "Member since March 5, 2026 · Renews March 5, 2027", either half alone, or "Dates to be confirmed". */
function portal_membership_term(array $c): string {
    $s = portal_date($c['start_date'] ?? null); $e = portal_date($c['end_date'] ?? null);
    $out = [];
    if ($s !== '') $out[] = 'Member since ' . $s;
    if ($e !== '') $out[] = 'Renews ' . $e;
    return $out ? implode(' · ', $out) : 'Dates to be confirmed';
}

/** An order's status in the agent's words (agent.php's statuses, reworded). */
function portal_order_state(array $o): string {
    return [
        'pending'       => 'Being prepared',
        'ordered'       => 'Ordered',
        'in_production' => 'Being printed',
        'shipped'       => 'On its way',
        'delivered'     => 'Delivered',
    ][(string)($o['status'] ?? 'pending')] ?? ucwords(str_replace('_', ' ', (string)$o['status']));
}

/** Collateral type in plain words (mk_coll_type_label from inc/financials.php, when loaded). */
function portal_order_kind(string $type): string {
    if (function_exists('mk_coll_type_label')) return mk_coll_type_label($type);
    return ['business_cards' => 'Business Cards', 'yard_signs' => 'Yard Signs', 'oh_signs' => 'Open House Signs',
            'postcards' => 'Postcards', 'brochures' => 'Brochures', 'other' => 'Other'][$type] ?? ucwords(str_replace('_', ' ', $type));
}

/**
 * What one placement or order cost, from the same mh_agent_financials() pass
 * the Spend page shows: every line whose ref_id is this item, summed.
 * Returns broker / mh / unassigned / direct ('direct' = the agent's share of a
 * print order they paid the vendor for themselves; inc/financials.php keeps
 * it out of `broker`, which is what Mont Haus bills), 'lines' (how many months carried it),
 * 'pending' (a line still awaiting its figure) and 'billed_with' (a print
 * order included in another order's cost). Spend only, never billing state.
 */
function portal_item_spend(array $fin, string $kind, int $ref_id): array {
    $r = ['broker' => 0.0, 'mh' => 0.0, 'unassigned' => 0.0, 'direct' => 0.0, 'lines' => 0, 'pending' => false, 'billed_with' => ''];
    foreach ($fin['months'] as $m) {
        foreach ($m['items'] as $it) {
            if (($it['kind'] ?? '') !== $kind || (int)($it['ref_id'] ?? 0) !== $ref_id) continue;
            $r['lines']++;
            foreach (['broker', 'mh', 'unassigned', 'direct'] as $f) $r[$f] += (float)($it[$f] ?? 0);
            if ($kind === 'Advertising' && empty($it['set']) && (float)($it['total'] ?? 0) == 0.0) $r['pending'] = true;
            if (!empty($it['billed_with'])) $r['billed_with'] = (string)$it['billed_with'];
        }
    }
    return $r;
}

/**
 * True when this portal shows no amounts: a Social Media Coordinator's (Nikki, 2026-12-22: "everything except
 * Spend"). Set by portal_context() from the role in the database. The Spend page and receipts are closed to them
 * (COORDINATOR_CLOSED in inc/auth.php); this keeps what an ad, an order or a membership cost off the other pages.
 * A page that prints an amount asks here first.
 */
function portal_no_spend(): bool {
    return !empty($GLOBALS['PORTAL_NO_SPEND']);
}

/** The three spend figures for one item, as a short line; nothing when there is no spend yet. */
function portal_item_spend_html(array $sp, string $you = 'You'): string {
    if (portal_no_spend()) return '';
    if ($sp['billed_with'] !== '') return '<span class="muted">Included in ' . ph($sp['billed_with']) . '</span>';
    $out = [];
    if ($sp['broker'] > 0)     $out[] = ph($you) . ' paid <b>' . ph(portal_money($sp['broker'])) . '</b>';
    if (($sp['direct'] ?? 0) > 0) $out[] = ph($you) . ' paid <b>' . ph(portal_money($sp['direct'])) . '</b> directly';   // their own card, to the vendor
    if ($sp['mh'] > 0)         $out[] = 'Mont Haus paid <b>' . ph(portal_money($sp['mh'])) . '</b>';
    if ($sp['unassigned'] > 0) $out[] = '<span class="tbd">Being finalised <b>' . ph(portal_money($sp['unassigned'])) . '</b></span>';
    if (!$out && $sp['pending']) $out[] = '<span class="tbd">Amount being finalised</span>';
    if (!$out && $sp['lines'] > 0) $out[] = '<span class="muted">No charge</span>';
    return implode('<span class="pt-sep"></span>', $out);
}

/**
 * The picture on a card or page: the thumbnail made at upload, a PDF tile
 * when the file is a PDF (or too big for a thumbnail), or a plain tile with
 * a word on it when nothing has been uploaded. $src is the portal/asset.php
 * query for this item (['asset' => id] or ['order' => id]).
 */
function portal_picture(array $ctx, array $src, ?string $file, ?string $thumb, string $word, bool $large = false): string {
    $cls = 'pt-pic' . ($large ? ' large' : '');
    if (($thumb ?? '') !== '') {
        $url = portal_url($ctx, '/portal/asset.php', $src + ['thumb' => 1]);
        return '<span class="' . $cls . '"><img src="' . ph($url) . '" alt="" loading="lazy"></span>';
    }
    if (($file ?? '') !== '') {
        $pdf = strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'pdf';
        return '<span class="' . $cls . ' tile"><span>' . ($pdf ? 'PDF' : 'Image') . '</span></span>';
    }
    // Nothing uploaded: no placeholder picture at all (Nikki, 2026-10-09); the
    // caller writes portal_no_creative_html() in words instead.
    return '';
}

/**
 * The line shown wherever a creative or proof has not been uploaded yet
 * (Nikki, 2026-10-09). $link = false inside a card that is itself a link
 * (the list cards): a link inside a link is invalid HTML and the browser
 * closes the card at the mail link, spilling the rest of it out (seen
 * 2026-10-10). The address is still shown, just not clickable there.
 */
function portal_no_creative_html(bool $link = true): string {
    $addr = $link ? '<a href="mailto:' . PORTAL_MARKETING_EMAIL . '">' . PORTAL_MARKETING_EMAIL . '</a>' : '<b>' . PORTAL_MARKETING_EMAIL . '</b>';
    return '<span class="pt-nopic">Contact ' . $addr . ' to see the creative.</span>';
}

/** First name for the greeting; a team shows its own name. */
function portal_greeting_name(array $ctx): string {
    if (($ctx['acct']['entity_type'] ?? 'agent') === 'team') return (string)$ctx['acct']['agent_name'];
    $fn = trim((string)($ctx['user']['first_name'] ?? ''));
    if ($ctx['preview'] || $fn === '') $fn = strtok(trim((string)$ctx['acct']['agent_name']), ' ') ?: '';
    return $fn;
}

/**
 * Page top: dark header with the logo, the nav, and the preview banner.
 * $active is the nav key of the current page.
 */
/**
 * The portal's menu (Nikki, 2026-10-12): main tabs with sub-menus. A group
 * has no page of its own; its first item stands in for it. Active keys are
 * the leaf keys; 'hotsheets' counts as My Profile (the subscription lives
 * there). Shared by the header and the sub-tab row.
 */
function portal_nav(): array {
    // No "My" on the menu's names (Nikki, 2026-12-20: "to save room"). The home page's headings and the Profile page's title keep theirs.
    return [
        'home'      => ['Home', '/portal/'],
        'profile'   => ['Profile', '/portal/profile.php'],
        'marketing' => ['Marketing', null, [
            'spend'  => ['Spend', '/portal/spend.php'],
            'ads'    => ['Advertising', '/portal/advertising.php'],
            'orders' => ['Collateral', '/portal/orders.php'],
            'memberships' => ['Memberships', '/portal/memberships.php'],   // chambers, associations, clubs Mont Haus joined for them (2026-10-14); portal_header() leaves it out for a person with none
            'approvals' => ['Approvals', '/portal/approvals.php'],   // creative sent for their approval (2026-11-29); in every agent's menu since 2026-12-20 (Nikki), sent anything or not
        ]],
        // Listings and Tools are two menus since 2026-12-21 (Nikki: the one Tools list "is getting SO long").
        // Listings: My Listings here; Listing Kit, Listing Feedback and Client Hot Sheets are added by portal_header(), each under its own test.
        'listings'  => ['Listings', null, [
            'mylistings' => ['My Listings', '/portal/listings.php'],   // the name is hers: every MLS and pocket listing, and the form to add a pocket listing
        ]],
        'tools'     => ['Tools', null, [
            'social'    => ['Templates', '/portal/templates.php'],   // "Templates" (Nikki, 2026-10-13): Social Templates and Print Templates. First under Tools since 2026-11-28 (Nikki)
            'library'   => ['Content Library', '/portal/library.php'],   // the account's photos, logos and video for every template (2026-12-22; inc/library.php)
            'brand'     => ['Brand Tools', '/portal/brand.php'],
            'qr'        => ['QR Codes', '/portal/qr.php'],
            'market'    => ['Market Report', '/portal/market.php'],   // the monthly report of the markets Mont Haus serves (2026-10-18)
            'elevation' => ['Elevation Planner', '/portal/elevation.php'],
        ]],
    ];
}

/**
 * LISTING KIT (inc/listing_kit.php): who may see it. OPEN TO EVERY AGENT
 * since 2026-12-21 (Nikki: "Let's make this live on the agent portals");
 * super admin only on 2026-12-20 while it was built. This function is the
 * one switch.
 */
function kit_open(): bool {
    return true;
}

/**
 * Listing Kit is in the menu and on the home page for everyone it is open to, with a listing or without (Nikki,
 * 2026-12-21: "regardless of whether or not they have listings"; until then only with one). With none the kit page
 * says so.
 */
function portal_kit_in_menu(array $ctx): bool {
    return kit_open();
}

/** The group key a leaf belongs to ('' for a top-level page). */
function portal_nav_group(string $active): string {
    if ($active === 'hotsheets') return 'profile';
    if ($active === 'kit') return 'listings';        // Listing Kit (added to the menu in portal_header())
    if ($active === 'feedback') return 'listings';   // Listing Feedback (added to the menu in portal_header())
    if ($active === 'clienths') return 'listings';   // Client Hot Sheets: in the menu for a super admin only (portal_header())
    foreach (portal_nav() as $k => $item) {
        if ($k === $active) return $k;
        foreach ($item[2] ?? [] as $lk => $_) if ($lk === $active) return $k;
    }
    return '';
}

/**
 * Page top: dark header with the logo, the menu, and the preview banner.
 * $active is the nav key of the current page (a leaf key).
 */
/**
 * The B2B Portal (MH Send, send.monthaus.com) for Aspen and Vail members: first
 * under My Tools (Nikki, 2026-10-25; labelled "B2B Portal" at go-live,
 * 2026-11-02) AND a top-level "B2B Portal ↗" in the dark menu next to My Tools
 * (Nikki, 2026-11-03: "I want to make it obvious"). Both open in a new window;
 * other boards see neither.
 */
/**
 * Which parts of MH Send this portal's menu gives the agent, and their addresses: ['b2b' => bool, 'emails' => bool,
 * 'b2b_url', 'emails_url']. One test for the menu (portal_send_item()) and for What's New (wn_portal_areas()), so a
 * notice about B2Bs or Client Emails reaches exactly the people whose menu has it.
 */
function portal_send_access(array $ctx): array {
    $on     = defined('MH_SEND_LINK') && MH_SEND_LINK;
    $boards = defined('MH_SEND_BOARDS') ? MH_SEND_BOARDS : ['aspen', 'vail'];
    $emails = $on && defined('MH_SEND_CLIENT_EMAILS') && MH_SEND_CLIENT_EMAILS;
    $base   = defined('MH_SEND_HOME_URL') ? rtrim((string)MH_SEND_HOME_URL, '/') : 'https://send.monthaus.com';
    // A Social Media Coordinator has MH Send only when it is ticked for them on Portal Users (users.send_access,
    // Nikki 2026-12-22: "it shouldn't be included by default"). What they have there is MH Send's to say: the B2Bs,
    // emails and blogs of the people they work for (its inc/coordinator.php). Here they get one link, to its home.
    if (!empty($ctx['coordinator'])) {
        $ok = $on && !empty(($ctx['view_as'] ?? null ?: $ctx['user'])['send_access']);   // in a View as, the coordinator's own tick
        return ['b2b' => false, 'emails' => false, 'blog' => false, 'coordinator' => $ok,
                'b2b_url' => $base . '/', 'emails_url' => $base . '/', 'home_url' => $base . '/', 'blog_url' => $base . '/'];
    }
    return [
        'b2b'        => $on && (bool)array_intersect($boards, $ctx['markets'] ?? []),
        'emails'     => $emails,
        // Blog (2026-11-24): only when it would open for this person, which MH Send knows and says (portal_send_blog()).
        'blog'       => $emails && portal_send_blog($ctx),
        'b2b_url'    => defined('MH_SEND_URL') ? MH_SEND_URL : 'https://send.monthaus.com/b2b/',
        'emails_url' => defined('MH_SEND_EMAILS_URL') ? MH_SEND_EMAILS_URL : 'https://send.monthaus.com/newsletters.php',
        'home_url'   => $base . '/',
        'blog_url'   => $base . '/blog.php',
    ];
}

/**
 * Would Blog open for this person in MH Send? MH Send owns the answer (its blog.php: blogs open to every agent, a
 * Send admin's switch, or this agent's own blog set up) and publishes it at api/blog_state.php, {open, keys}, which
 * is asked for with SEND_ROSTER_TOKEN (the token MH Send presents to our feeds, so both sides hold it) and kept for
 * five minutes in a file. Nothing is decided here: no switch of our own to keep in step with theirs (Nikki,
 * 2026-11-24: the menu "include ... Blog below client emails"). When MH Send does not answer, the last answer
 * stands; with none ever, no Blog link: a link must never land an agent on a refusal.
 */
function portal_send_blog(array $ctx): bool {
    static $state = null;
    if ($state === null) {
        $state = ['open' => false, 'keys' => []];
        $dir  = is_dir('/var/log/mh-marketing') && is_writable('/var/log/mh-marketing') ? '/var/log/mh-marketing' : sys_get_temp_dir();
        $file = (defined('MH_SEND_BLOG_CACHE') ? (string)MH_SEND_BLOG_CACHE : $dir . '/send_blog_state.json');
        $have = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
        if (is_array($have)) $state = $have;
        if (!is_array($have) || filemtime($file) < time() - 300) {
            $token = defined('SEND_ROSTER_TOKEN') ? (string)SEND_ROSTER_TOKEN : '';
            $url = (defined('MH_SEND_HOME_URL') ? rtrim((string)MH_SEND_HOME_URL, '/') : 'https://send.monthaus.com') . '/api/blog_state.php';
            $j = null;
            if (strlen($token) >= 24 && function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/json']]);
                $body = curl_exec($ch);
                if ((int)curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 && is_string($body)) $j = json_decode($body, true);
                curl_close($ch);
            }
            if (is_array($j) && array_key_exists('open', $j)) {
                $state = ['open' => !empty($j['open']), 'keys' => array_values(array_filter(array_map('strval', (array)($j['keys'] ?? []))))];
                @file_put_contents($file, json_encode($state), LOCK_EX); @chmod($file, 0664);
            } elseif (is_file($file)) @touch($file, time() - 240);   // no answer: the last one stands, and MH Send is asked again in a minute, not on every page
        }
    }
    if (($ctx['acct']['entity_type'] ?? 'agent') === 'team') return false;   // a blog is an agent's own
    return !empty($state['open']) || in_array((string)($ctx['acct']['slug'] ?? ''), (array)$state['keys'], true);
}

function portal_send_item(array $ctx): array {
    // Off until MH Send goes live (Nikki, 2026-10-27: it showed on agents' portals before the
    // cutover). To switch on: define('MH_SEND_LINK', true) in inc/config.php on the server.
    if (!defined('MH_SEND_LINK') || !MH_SEND_LINK) return [];
    $a = portal_send_access($ctx);
    if (!empty($a['coordinator'])) return ['send' => ['MH Send', $a['home_url']]];   // a coordinator ticked for MH Send: its home shows what is theirs
    $b2b = $a['b2b']; $b2b_url = $a['b2b_url'];
    // Once Client Emails is open to agents (MH_SEND_CLIENT_EMAILS in inc/config.php, switched on with
    // NEWSLETTER_AGENTS_OPEN on send.monthaus.com), EVERY agent has one menu, "MH Send" (Nikki, 2026-11-14):
    // "B2Bs" and "Client Emails" for Aspen and Vail members, "Client Emails" alone for everyone else. B2B is
    // for those two boards; the email system is for agents on every board. It replaces both B2B Portal links.
    if ($a['emails']) {
        // Home first, Blog after Client Emails (Nikki, 2026-11-24): MH Send's own home shows the same places as cards.
        $subs = ['send_home' => ['Home', $a['home_url']]];
        if ($b2b) $subs['send_b2b'] = ['B2Bs', $b2b_url];
        $subs['send_emails'] = ['Client Emails', $a['emails_url']];
        if ($a['blog']) $subs['send_blog'] = ['Blog', $a['blog_url']];
        return ['send' => ['MH Send', null, $subs]];
    }
    if (!$b2b) return [];
    return ['send' => ['B2B Portal', $b2b_url]];
}

function portal_header(array $ctx, string $title, string $active, array $jump = []): void {
    $nav   = portal_nav();
    $coord = !empty($ctx['coordinator']);
    if (($ctx['approvals'] ?? null) === null && $active !== 'approvals') unset($nav['marketing'][2]['approvals']);   // Approvals: in everyone's menu (Nikki, 2026-12-20: a spot to go and see if anything is waiting); left out only while the tables are missing
    if (empty($ctx['memberships']) && $active !== 'memberships') unset($nav['marketing'][2]['memberships']);   // Memberships: in the menu only for someone who has one (Nikki, 2026-12-19: it confused everyone else)
    if ($coord) unset($nav['marketing'][2]['spend']);   // a Social Media Coordinator has every page but Spend (COORDINATOR_CLOSED in inc/auth.php)
    if ($send = portal_send_item($ctx)) {
        if (empty($send['send'][2]) && !$coord) $nav['tools'][2] = $send + $nav['tools'][2];   // the single B2B Portal link: in Tools too
        $nav += $send;                                                              // and after My Tools: that link, or the MH Send menu
    }
    // The Listings menu, in this order: My Listings, Listing Kit, Listing Feedback, Client Hot Sheets.
    // Listing Kit (2026-12-20): one page per listing with every tool for it; only for a person with a listing (Nikki: "if someone has no listings, they shouldn't even see this section").
    if ($active === 'kit' || portal_kit_in_menu($ctx)) $nav['listings'][2]['kit'] = ['Listing Kit', '/portal/kit.php'];
    // Listing Feedback (2026-12-17): for every agent since the evening it was made (Nikki). A team's own section has none: a form belongs to one agent.
    if (($ctx['acct']['entity_type'] ?? 'agent') !== 'team') $nav['listings'][2]['feedback'] = ['Listing Feedback', '/portal/feedback.php'];
    // Client Hot Sheets (2026-12-10): being built, in the menu for a super admin only (Nikki). The page has the same test (chs_open(), inc/client_hotsheets.php).
    if (is_super_admin()) $nav['listings'][2]['clienths'] = ['Client Hot Sheets', '/portal/client_hotsheets.php'];
    $group = portal_nav_group($active);
    // What's New (2026-11-14): the bell is in the bar on every page; every notice the person has not seen is also in
    // a banner at the top of the page (several at once, one close for all), on the first page they open only: shown once, closed or not (2026-11-29). Worked out by portal_context() (wn_portal_state()).
    $wn = $ctx['whats_new'] ?? ['items' => [], 'new' => [], 'new_more' => 0, 'latest' => 0, 'can_mark' => false];
    $wn_send = portal_send_access($ctx);
    $wn_tag = fn(array $it): string => $it['area'] === 'portal' ? '' : '<span class="pt-wn-tag">' . ph(WN_AREAS[$it['area']][0]) . '</span>';
    $wn_link = fn(array $it): string => $it['area'] === 'portal' ? '' : '<a class="pt-wn-go" href="' . ph($wn_send[$it['area'] . '_url']) . '" target="_blank" rel="noopener">Open ' . ph(WN_AREAS[$it['area']][0]) . ' <span aria-hidden="true">&#8599;</span></a>';
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= ph($title) ?> · Mont Haus</title>
<link rel="icon" href="/assets/images/favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600&family=Public+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/portal.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/portal.css') ?>">
</head>
<body>
<?php if ($coord && !empty($ctx['view_as'])): $va = $ctx['view_as']; // an admin's View as a coordinator: their bar, said to be a preview ?>
  <div class="pt-preview">Preview: the portal as <strong><?= ph(trim($va['first_name'] . ' ' . $va['last_name'])) ?></strong> sees it, working for
    <?php if (count($ctx['coord_accounts'] ?? []) > 1): ?>
    <select class="pt-work-for" aria-label="Working for" onchange="location.href='/portal/?as=<?= (int)$va['id'] ?>&preview='+encodeURIComponent(this.value)">
      <?php foreach ($ctx['coord_accounts'] as $ca_id => $ca_name): ?>
      <option value="<?= (int)$ca_id ?>"<?= (int)$ca_id === (int)$ctx['acct']['id'] ? ' selected' : '' ?>><?= ph($ca_name) ?></option>
      <?php endforeach; ?>
    </select>
    <?php else: ?><strong><?= ph($ctx['acct']['agent_name']) ?></strong>.<?php endif; ?>
    <a href="/users.php#u-<?= (int)$va['id'] ?>">Back to Portal Users</a></div>
<?php elseif ($coord): ?>
  <?php if (count($ctx['coord_accounts'] ?? []) > 1): // several accounts (2026-12-21): the one they work for now, changed here ?>
  <div class="pt-preview"><label for="pt-work-for">You are working for</label>
    <select id="pt-work-for" class="pt-work-for" onchange="location.href='/portal/?work_for='+encodeURIComponent(this.value)">
      <?php foreach ($ctx['coord_accounts'] as $ca_id => $ca_name): ?>
      <option value="<?= (int)$ca_id ?>"<?= (int)$ca_id === (int)$ctx['acct']['id'] ? ' selected' : '' ?>><?= ph($ca_name) ?></option>
      <?php endforeach; ?>
    </select></div>
  <?php else: ?>
  <div class="pt-preview">You are working for <strong><?= ph($ctx['acct']['agent_name']) ?></strong>.</div>
  <?php endif; ?>
<?php elseif ($ctx['preview']): ?>
  <div class="pt-preview">Preview: you are seeing <strong><?= ph($ctx['acct']['agent_name']) ?></strong>'s portal as they see it.
    <a href="/agent.php?id=<?= (int)$ctx['acct']['id'] ?>">Back to their page</a></div>
<?php elseif (is_elevated_admin()): // an admin on their OWN portal (Nikki, 2026-10-08: admins have both) ?>
  <div class="pt-preview">This is your own agent portal. <a href="/">Back to the admin pages</a></div>
<?php endif; ?>
<header class="pt-top">
  <div class="pt-top-in">
    <a class="pt-logo" href="<?= ph(portal_url($ctx, '/portal/')) ?>"><img src="/assets/images/logo-white.svg" alt="Mont Haus"></a>
    <div class="pt-top-right">
      <button class="pt-bell" type="button" id="ptBell" aria-expanded="false" aria-controls="ptBellPanel" title="What's new" aria-label="What's new<?= $wn['new'] ? ' (there is something new)' : '' ?>">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 5a2 2 0 1 1 4 0a7 7 0 0 1 4 6v3a4 4 0 0 0 2 3H4a4 4 0 0 0 2-3v-3a7 7 0 0 1 4-6"/><path d="M9 17v1a3 3 0 0 0 6 0v-1"/></svg>
        <?php if ($wn['new']): ?><span class="pt-bell-dot" id="ptBellDot"></span><?php endif; ?>
      </button>
      <a class="pt-signout" href="/logout.php">Sign out</a>
      <button class="pt-menu-btn" type="button" aria-expanded="false" aria-controls="ptNav" onclick="document.body.classList.toggle('pt-nav-open');this.setAttribute('aria-expanded',document.body.classList.contains('pt-nav-open'))">
        <span></span><span></span><span></span><b>Menu</b>
      </button>
    </div>
    <div class="pt-bell-panel" id="ptBellPanel" hidden data-latest="<?= (int)$wn['latest'] ?>" data-mark="<?= $wn['can_mark'] ? '1' : '0' ?>" data-csrf="<?= ph($_SESSION['csrf_token'] ?? '') ?>">
      <p class="pt-bell-h">What's New</p>
      <?php if (!$wn['items']): ?><p class="pt-bell-none">No updates yet.</p><?php else: ?>
      <ul class="pt-bell-list">
        <?php foreach ($wn['items'] as $it): ?>
        <li><span class="pt-wn-ic" aria-hidden="true"><?= ph($it['icon']) ?></span>
          <div><p class="pt-wn-t"><?= ph($it['title']) ?> <?= $wn_tag($it) ?></p>
            <p class="pt-wn-m"><?= nl2br(ph($it['message'])) ?></p>
            <p class="pt-wn-d"><?= ph(wn_date($it['created'])) ?><?= $wn_link($it) !== '' ? ' &middot; ' . $wn_link($it) : '' ?></p></div></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
  </div>
  <nav class="pt-nav" id="ptNav" aria-label="Portal">
    <?php foreach ($nav as $k => $item): [$label, $path] = $item; $subs = $item[2] ?? []; ?>
      <?php if (!$subs && str_starts_with((string)$path, 'http')): // another site (the B2B Portal): a new window, never "on" ?>
        <a href="<?= ph($path) ?>" class="pt-nav-a pt-nav-ext" target="_blank" rel="noopener"><?= ph($label) ?> <span aria-hidden="true">&#8599;</span></a>
      <?php elseif (!$subs): ?>
        <a href="<?= ph(portal_url($ctx, $path)) ?>" class="pt-nav-a <?= $k === $group ? 'on' : '' ?>"><?= ph($label) ?></a>
      <?php else: ?>
        <div class="pt-group <?= $k === $group ? 'on' : '' ?>">
          <button type="button" class="pt-nav-a pt-group-btn" aria-expanded="false"
                  onclick="var g=this.parentNode;g.classList.toggle('open');this.setAttribute('aria-expanded',g.classList.contains('open'))"><?= ph($label) ?> <i class="pt-caret"></i></button>
          <div class="pt-sub">
            <?php foreach ($subs as $lk => [$l2, $p2]): ?>
              <?php if (str_starts_with($p2, 'http')): // another site (MH Send): a new window ?>
              <a href="<?= ph($p2) ?>" target="_blank" rel="noopener"><?= ph($l2) ?> <span aria-hidden="true">&#8599;</span></a>
              <?php else: ?>
              <a href="<?= ph(portal_url($ctx, $p2)) ?>" class="<?= $lk === $active ? 'on' : '' ?>"><?= ph($l2) ?></a>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>
</header>
<?php if ($group !== '' && !empty($nav[$group][2])): // the group's pages, as a row of sub-tabs under the header ?>
<div class="pt-subnav-wrap"><nav class="pt-subnav" aria-label="<?= ph($nav[$group][0]) ?>">
  <?php foreach ($nav[$group][2] as $lk => [$l2, $p2]): ?>
    <a href="<?= ph(portal_url($ctx, $p2)) ?>" class="<?= $lk === $active ? 'on' : '' ?>"><?= ph($l2) ?></a>
  <?php endforeach; ?>
</nav></div>
<?php endif; ?>
<?php if ($jump): // a long page's own sections, as anchors in a row (My Profile; the Brand pages under their group's tabs); sticks while scrolling ?>
<div class="pt-subnav-wrap sticky jump"><nav class="pt-subnav" aria-label="On this page">
  <?php foreach ($jump as $id => $label): ?><a href="#<?= ph($id) ?>"><?= ph($label) ?></a><?php endforeach; ?>
</nav></div>
<?php endif; ?>
<script>
// Desktop: a tap outside closes an open dropdown; Esc too.
document.addEventListener('click', function (e) {
  document.querySelectorAll('.pt-group.open').forEach(function (g) { if (!g.contains(e.target)) { g.classList.remove('open'); g.querySelector('.pt-group-btn').setAttribute('aria-expanded', 'false'); } });
});
document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { document.body.classList.remove('pt-nav-open'); document.querySelectorAll('.pt-group.open').forEach(function (g) { g.classList.remove('open'); }); } });
// What's New: the bell opens its list; opening it, or the banner being shown, records that the person has seen what is there.
(function () {
  var bell = document.getElementById('ptBell'), panel = document.getElementById('ptBellPanel');
  if (!bell || !panel) return;
  function record(id) {
    if (panel.dataset.mark !== '1' || !id) return;
    var fd = new FormData(); fd.append('csrf_token', panel.dataset.csrf); fd.append('id', id);
    fetch('/portal/whats_new_seen.php', { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
  }
  function seen(id) {
    var dot = document.getElementById('ptBellDot'); if (dot) dot.remove();
    record(id);
  }
  // The banner is shown once (Nikki, 2026-11-29): being on screen records it as seen, so it stays for this page and
  // is gone on the next one, closed or not. A page opened in a tab nobody is looking at waits until it is looked at.
  document.addEventListener('DOMContentLoaded', function () {
    var b = document.querySelector('.pt-new'); if (!b) return;
    function shown() {
      if (document.visibilityState !== 'visible') return;
      document.removeEventListener('visibilitychange', shown);
      record(b.dataset.id);
    }
    document.addEventListener('visibilitychange', shown); shown();
  });
  function open(on) { panel.hidden = !on; bell.setAttribute('aria-expanded', on ? 'true' : 'false'); }
  bell.addEventListener('click', function (e) {
    e.stopPropagation();
    var on = panel.hidden; open(on);
    if (on && document.getElementById('ptBellDot')) seen(panel.dataset.latest);
  });
  document.addEventListener('click', function (e) { if (!panel.hidden && !panel.contains(e.target)) open(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { open(false); bell.focus(); } });
  document.addEventListener('click', function (e) {
    var x = e.target.closest('.pt-new-x'); if (!x) return;
    var b = x.closest('.pt-new'); seen(b.dataset.id); b.remove();
  });
})();
</script>
<main class="pt-main">
<?php if (!empty($wn['new'])): // one box, one close: closing it records everything up to the newest notice as seen ?>
  <div class="pt-new" data-id="<?= (int)$wn['latest'] ?>" role="status">
    <div class="pt-new-list">
    <?php foreach ($wn['new'] as $it): ?>
      <div class="pt-new-it">
        <span class="pt-wn-ic" aria-hidden="true"><?= ph($it['icon']) ?></span>
        <div><p class="pt-wn-t">What's new: <?= ph($it['title']) ?> <?= $wn_tag($it) ?></p>
          <p class="pt-wn-m"><?= nl2br(ph($it['message'])) ?></p>
          <?php if ($wn_link($it) !== ''): ?><p class="pt-wn-d"><?= $wn_link($it) ?></p><?php endif; ?></div>
      </div>
    <?php endforeach; ?>
    <?php if (!empty($wn['new_more'])): ?><p class="pt-new-more"><?= (int)$wn['new_more'] ?> more under the bell at the top of the page.</p><?php endif; ?>
    </div>
    <button type="button" class="pt-new-x" title="Got it, close" aria-label="Got it, close">&times;</button>
  </div>
<?php endif; ?>
    <?php
}

/**
 * Page bottom: the Contact marketing form on every page (Nikki, 2026-10-13;
 * it was a section of My Profile). Posts to portal/contact.php, which sends
 * the person back to the page they wrote from. Reads the page's $ctx; an
 * admin preview shows the form as the agent sees it, with its fields
 * disabled (Nikki, 2026-10-13: hidden, it looked as if it had not rendered).
 */
function portal_footer(): void {
    global $ctx;
    $flash = $_SESSION['pt_contact_flash'] ?? null; unset($_SESSION['pt_contact_flash']);
    $back  = (string)($_SERVER['REQUEST_URI'] ?? '/portal/');
    if (!str_starts_with($back, '/portal/')) $back = '/portal/';
    $preview = !empty($ctx['preview']);
    ?>
</main>
<footer class="pt-foot" id="contact-marketing">
  <div class="pt-foot-in">
    <h2 class="pt-h2">Contact marketing</h2>
    <p class="pt-foot-sub">A question, a change we should make, something you need. Email <a href="mailto:<?= PORTAL_MARKETING_EMAIL ?>"><?= PORTAL_MARKETING_EMAIL ?></a> or write here.</p>
    <?php if ($flash): ?><div class="pt-flash <?= $flash[0] === 'ok' ? 'ok' : 'err' ?>"><?= ph($flash[1]) ?></div><?php endif; ?>
    <?php if (!empty($_SESSION['csrf_token'])): $dis = $preview ? ' disabled' : ''; ?>
    <form method="post" class="pt-form pt-foot-form" action="/portal/contact.php">
      <input type="hidden" name="csrf_token" value="<?= ph($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="back" value="<?= ph($back) ?>">
      <label>Subject <input type="text" name="subject" maxlength="200" required placeholder="e.g. New headshot"<?= $dis ?>></label>
      <label>Message <textarea name="message" rows="4" maxlength="4000" required<?= $dis ?>></textarea></label>
      <div class="pt-row"><button type="submit" class="pt-btn main"<?= $dis ?>>Send to marketing</button><?php if ($preview): ?><span class="pt-help" style="align-self:center">Preview: the form is turned off.</span><?php endif; ?></div>
    </form>
    <?php endif; ?>
  </div>
</footer>
</body>
</html>
    <?php
}

/** A picture tapped in a gallery opens large (the Brand pages, 2026-10-18); Esc or a tap outside closes it. Call before portal_footer().
 *  data-lb="url" opens that file instead of the picture's own (an ad's card shows a thumbnail, 2026-11-30); a picture inside a link does not follow it. */
function portal_lightbox(): void {
    ?>
<div class="pt-lb" id="ptLb" role="dialog" aria-modal="true" hidden><button type="button" class="pt-lb-x" aria-label="Close">&times;</button><img src="" alt=""></div>
<script>
(function () {
  var lb = document.getElementById('ptLb'), im = lb.querySelector('img');
  function close() { lb.hidden = true; im.src = ''; }
  document.querySelectorAll('img[data-lb]').forEach(function (i) { i.addEventListener('click', function (e) { e.preventDefault(); im.src = i.getAttribute('data-lb') || i.src; im.alt = i.alt; lb.hidden = false; }); });
  lb.addEventListener('click', function (e) { if (e.target === lb || e.target.classList.contains('pt-lb-x')) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
})();
</script>
    <?php
}

/** "970.555.0100" (Nikki, 2026-10-13: periods), or the text as given when it is not a 10-digit number. */
function portal_phone(?string $raw): string {
    $raw = trim((string)$raw);
    $d = preg_replace('/\D+/', '', $raw);
    if (strlen($d) === 11 && $d[0] === '1') $d = substr($d, 1);
    return strlen($d) === 10 ? substr($d, 0, 3) . '.' . substr($d, 3, 3) . '.' . substr($d, 6) : $raw;
}
