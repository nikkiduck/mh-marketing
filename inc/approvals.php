<?php
/**
 * inc/approvals.php — creative sent to an agent for approval (Nikki,
 * 2026-11-29). sql/approvals_v1.sql has the tables and the model.
 *
 * Used by approvals.php (the admin side: upload, notes, Send for Approval),
 * portal/approvals.php (the agent's side: Approved / Not Approved with
 * notes), creative.php and portal/asset.php (the files), and the two home
 * pages (what is waiting).
 *
 * The rules:
 *  - An item is for ONE account (an agent or a team). On a team the sender
 *    ticks which members get the email (Nikki: "let me tick who gets the
 *    email"); every member sees the item on their portal, as with all team
 *    marketing.
 *  - EVERYONE it was sent to signs off (Nikki, 2026-11-29: "if I send to
 *    multiple people, I need everyone to sign off and the comments all to be
 *    logged"). Each person answers once per sending, with their own notes
 *    (an approval_events row each; ap_signoffs() reads them). The item is
 *    Approved only when every one of them has approved; one Not Approved
 *    makes it Changes requested at once, and the others can still add their
 *    answer until the next version is started. A team member who was not
 *    ticked sees it and the answers, and cannot answer.
 *  - The sender can record an answer FOR a person, Approved or Not
 *    Approved, with notes of the conversation (Nikki, 2026-11-29: agents
 *    "will email or call me to discuss and then give me a verbal approval";
 *    then "so I can override a previous not approved and so that I can mark
 *    something not approved"): ap_record(). It is that person's answer from
 *    then on, in place of anything they or the sender said before (the
 *    earlier answers stay in the history), kept with who recorded it
 *    (approval_events.for_intake_id, sql/approvals_v2.sql); both sides say
 *    it was recorded.
 *  - The request email comes FROM THE SENDER, by name, with their phone and
 *    address (Nikki: "this needs to come directly from me so that the agents
 *    don't feel like they're being automated"). This is the one place agent
 *    copy names a person rather than "the marketing team".
 *  - An agent never sees a draft. While a later round is being prepared they
 *    still see the rounds already sent (ap_visible_round()).
 *  - Answers are taken one at a time (ap_decide() locks the item's row), so
 *    two people answering at the same moment are both recorded, in order,
 *    and nobody answers twice.
 *  - Times are stored in UTC and printed in Mountain time (ap_when()).
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/creatives.php';

/** Status => what the admin side calls it. */
const AP_STATES = ['draft' => 'Draft', 'sent' => 'Waiting', 'approved' => 'Approved', 'changes' => 'Changes requested'];
/** Files are attached to the email when together they are no bigger than this; over it, the email has the link only. */
const AP_ATTACH_MAX_BYTES = 7 * 1024 * 1024;
const AP_HEADER_IMAGE = SITE_URL . '/assets/images/email/header-aspen-slate.jpg';
/** The answer email to the sender comes from the portal's address, Reply-To the agent (as portal_send_mail() does). */
const AP_PORTAL_FROM = 'portal@monthaus.com';

function ap_ready(mysqli $conn): bool { return mk_table_exists($conn, 'approvals'); }
/** True once sql/approvals_v2.sql has run: an approval can be recorded for a person (ap_record()). */
function ap_can_record(mysqli $conn): bool { return mk_column_exists($conn, 'approval_events', 'for_intake_id'); }
function ap_e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** A stored UTC time in Mountain time: "Nov 29, 2026 at 2:15 PM". '' for none. */
function ap_when(?string $utc, string $fmt = 'M j, Y \a\t g:i A'): string {
    if (!$utc || str_starts_with($utc, '0000')) return '';
    try { return (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Denver'))->format($fmt); }
    catch (Throwable $e) { return ''; }
}

/** "970.555.0100", or the text as given when it is not a 10-digit number (the portal's form, portal_phone()). */
function ap_phone(?string $raw): string {
    $d = preg_replace('/\D+/', '', (string)$raw);
    if (strlen($d) === 11 && $d[0] === '1') $d = substr($d, 1);
    return strlen($d) === 10 ? substr($d, 0, 3) . '.' . substr($d, 3, 3) . '.' . substr($d, 6) : trim((string)$raw);
}

/** "2.4 MB" */
function ap_size(int $bytes): string {
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 1) . ' MB' : max(1, (int)round($bytes / 1024)) . ' KB';
}

// ── Reading ──────────────────────────────────────────────────────────────────

/** One item with its account's name and kind, or null. */
function ap_get(mysqli $conn, int $id): ?array {
    $st = $conn->prepare("SELECT a.*, i.agent_name, i.entity_type FROM approvals a JOIN marketing_intakes i ON i.id = a.intake_id WHERE a.id = ? LIMIT 1");
    if (!$st) return null;
    $st->bind_param('i', $id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ?: null;
}

/** Every file of an item, oldest round first. */
function ap_files(mysqli $conn, int $id): array {
    $st = $conn->prepare("SELECT * FROM approval_files WHERE approval_id = ? ORDER BY round, sort_order, id");
    $st->bind_param('i', $id);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

/** The files of one round out of ap_files(). */
function ap_round_files(array $files, int $round): array {
    return array_values(array_filter($files, fn($f) => (int)$f['round'] === $round));
}

/** What happened to an item, oldest first. */
function ap_events(mysqli $conn, int $id): array {
    $st = $conn->prepare("SELECT * FROM approval_events WHERE approval_id = ? ORDER BY id");
    $st->bind_param('i', $id);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

/**
 * The people an item for this account can be emailed to: the agent, or each
 * member of the team. ['id', 'name', 'first', 'email'] per person; the email
 * is the address they sign in to the portal with, else their Mont Haus
 * address, else ''. Returns ['team' => bool, 'people' => [...]].
 */
function ap_people(mysqli $conn, int $intake_id): array {
    $st = $conn->prepare("SELECT id, agent_name, entity_type, mh_email FROM marketing_intakes WHERE id = ? LIMIT 1");
    $st->bind_param('i', $intake_id);
    $st->execute();
    $acct = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$acct) return ['team' => false, 'people' => []];
    $team = ($acct['entity_type'] ?? 'agent') === 'team';
    $rows = [$acct];
    if ($team) {
        $st = $conn->prepare("SELECT m.id, m.agent_name, m.mh_email FROM team_members tm JOIN marketing_intakes m ON m.id = tm.member_id
                               WHERE tm.team_id = ? AND m.is_active = 1 AND m.status <> 'archived' ORDER BY tm.sort_order, m.agent_name");
        $st->bind_param('i', $intake_id);
        $st->execute();
        $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
    }
    $logins = [];
    if ($rows) {
        $in = implode(',', array_map(fn($r) => (int)$r['id'], $rows));
        $r = $conn->query("SELECT intake_id, email, first_name FROM users WHERE is_active = 1 AND intake_id IN ({$in}) ORDER BY id");
        foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $u) $logins[(int)$u['intake_id']] ??= $u;
    }
    $people = [];
    foreach ($rows as $r) {
        $u = $logins[(int)$r['id']] ?? null;
        $email = trim((string)($u['email'] ?? '')) ?: trim((string)($r['mh_email'] ?? ''));
        $people[] = [
            'id'    => (int)$r['id'],
            'name'  => (string)$r['agent_name'],
            'first' => trim((string)($u['first_name'] ?? '')) ?: (strtok(trim((string)$r['agent_name']), ' ') ?: ''),
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '',
        ];
    }
    return ['team' => $team, 'people' => $people];
}

/** The ticked member ids of a team item, as ints. */
function ap_ticked(array $ap): array {
    return array_values(array_filter(array_map('intval', explode(',', (string)($ap['recipients'] ?? '')))));
}

/** Who an item's email goes to: the agent; on a team, the members ticked. */
function ap_recipients(mysqli $conn, array $ap): array {
    $p = ap_people($conn, (int)$ap['intake_id']);
    if (!$p['team']) return $p['people'];
    $ticked = ap_ticked($ap);
    return array_values(array_filter($p['people'], fn($x) => in_array($x['id'], $ticked, true)));
}

/**
 * The person an item comes from: ['id', 'name', 'first', 'email', 'phone'].
 * The phone is the mobile on their own roster row (matched by their sign-in
 * address), '' when they have none: the email and page then give the address alone.
 */
function ap_sender(mysqli $conn, int $user_id): array {
    $st = $conn->prepare("SELECT id, first_name, last_name, email FROM users WHERE id = ? LIMIT 1");
    $st->bind_param('i', $user_id);
    $st->execute();
    $u = $st->get_result()->fetch_assoc() ?: [];
    $st->close();
    $email = trim((string)($u['email'] ?? ''));
    $phone = '';
    if ($email !== '') {
        $st = $conn->prepare("SELECT cell_phone FROM marketing_intakes WHERE mh_email = ? AND cell_phone IS NOT NULL AND cell_phone <> '' ORDER BY is_active DESC, id LIMIT 1");
        $st->bind_param('s', $email);
        $st->execute();
        $phone = ap_phone((string)($st->get_result()->fetch_row()[0] ?? ''));
        $st->close();
    }
    $first = trim((string)($u['first_name'] ?? ''));
    return ['id' => (int)($u['id'] ?? 0), 'first' => $first !== '' ? $first : 'Marketing',
            'name' => trim($first . ' ' . (string)($u['last_name'] ?? '')) ?: 'Mont Haus Marketing', 'email' => $email, 'phone' => $phone];
}

// ── What an agent may see ────────────────────────────────────────────────────

/** The newest round an agent may see: a draft round is the sender's alone. An admin's preview sees everything. */
function ap_visible_round(array $ap, bool $preview): int {
    return $preview || $ap['status'] !== 'draft' ? (int)$ap['round'] : (int)$ap['round'] - 1;
}

/**
 * Who has to sign off the item as it was last sent, and what each has said.
 *   people    the people it was sent to, each with 'answer' (their
 *             approved / changes event) or null
 *   answers   every answer since it was last sent, oldest first
 *   left      the names still to answer
 *   declined  someone said Not Approved
 *   done      everyone has answered
 * An answer belongs to the person whose sign-in gave it (users.intake_id),
 * or the person it was recorded for (for_intake_id, ap_record()); an item
 * for one agent has one answer, whoever on that account gave it. A person's
 * answer is the LAST one recorded for them, else the one they gave.
 * Sending again after a take back starts the count afresh. $events saves
 * the query when the caller has them.
 */
function ap_signoffs(mysqli $conn, array $ap, ?array $events = null): array {
    $people = ap_recipients($conn, $ap);
    $team   = ($ap['entity_type'] ?? 'agent') === 'team';
    $answers = [];
    foreach ($events ?? ap_events($conn, (int)$ap['id']) as $ev) {
        if ((int)$ev['round'] !== (int)$ap['round']) continue;
        if ($ev['kind'] === 'sent' || $ev['kind'] === 'taken_back') $answers = [];
        elseif ($ev['kind'] === 'approved' || $ev['kind'] === 'changes') $answers[] = $ev;
    }
    $whose = [];
    if ($team && $answers) {
        $in = implode(',', array_unique(array_map(fn($a) => (int)$a['user_id'], $answers)));
        $r = $conn->query("SELECT id, intake_id FROM users WHERE id IN ({$in})");
        foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $u) $whose[(int)$u['id']] = (int)$u['intake_id'];
    }
    $by = [];
    foreach ($answers as $a) {
        $for = (int)($a['for_intake_id'] ?? 0);
        $k = !$team ? (int)$ap['intake_id'] : ($for ?: ($whose[(int)$a['user_id']] ?? 0));
        if ($for > 0) $by[$k] = $a;                                   // recorded for them: the latest stands
        else $by[$k] ??= $a;                                          // their own: the first, never over a recorded one
    }
    $left = []; $declined = false;
    foreach ($people as &$p) {
        $p['answer'] = $by[$team ? (int)$p['id'] : (int)$ap['intake_id']] ?? null;
        if (!$p['answer']) $left[] = $p['name'];
        elseif ($p['answer']['kind'] === 'changes') $declined = true;
    }
    unset($p);
    return ['people' => $people, 'answers' => $answers, 'left' => $left, 'declined' => $declined, 'done' => $people && !$left];
}

/** One person's line in the sign-off of an item: the row of ap_signoffs()['people'] for this portal account, or null when they were not asked. */
function ap_signoff_of(array $so, array $ap, int $person_id): ?array {
    $team = ($ap['entity_type'] ?? 'agent') === 'team';
    foreach ($so['people'] as $p) if (!$team || (int)$p['id'] === $person_id) return $p;
    return null;
}

/**
 * Where an item stands, in the agent's words. $mine is what ap_portal_items()
 * worked out for the person: 'waiting' (their answer is wanted), 'answered',
 * or 'none' (it was sent to teammates, not to them).
 */
function ap_portal_state(array $ap, string $mine = 'waiting'): string {
    $sent = ['waiting' => 'Waiting for you', 'answered' => 'Waiting for the others', 'none' => 'Waiting for sign-off'][$mine] ?? 'Waiting for you';
    return ['draft' => (int)$ap['round'] > 1 ? 'New version on its way' : 'Not sent yet', 'sent' => $sent,
            'approved' => 'Approved', 'changes' => 'Changes requested'][$ap['status']] ?? '';
}

/** The items this portal shows (the person's and their teams'), waiting ones first, then newest. Scoped by the context only. */
function ap_portal_items(mysqli $conn, array $ctx): array {
    $in = implode(',', array_map(fn($s) => (int)$s['id'], $ctx['scopes']));
    $r = $conn->query("SELECT a.*, i.agent_name, i.entity_type FROM approvals a JOIN marketing_intakes i ON i.id = a.intake_id
                        WHERE a.intake_id IN ({$in}) ORDER BY (a.status = 'sent') DESC, COALESCE(a.sent_at, a.created_at) DESC, a.id DESC");
    $out = []; $me = (int)($ctx['acct']['id'] ?? 0);
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $a) {
        if (ap_visible_round($a, !empty($ctx['preview'])) < 1) continue;
        // 'mine': is this person's own answer still wanted? Only an item that is out for answers needs the look.
        $a['mine'] = 'none';
        if ($a['status'] === 'sent' || $a['status'] === 'changes') {
            $p = ap_signoff_of(ap_signoffs($conn, $a), $a, $me);
            $a['mine'] = $p ? ($p['answer'] ? 'answered' : 'waiting') : 'none';
        }
        $out[(int)$a['id']] = $a;
    }
    return $out;
}

/** For the portal's menu and home: ['n' => items they can see, 'waiting' => the ones waiting for THEIR answer]. */
function ap_portal_summary(mysqli $conn, array $ctx): array {
    $items = ap_portal_items($conn, $ctx);
    return ['n' => count($items), 'waiting' => array_values(array_filter($items, fn($a) => $a['status'] === 'sent' && $a['mine'] === 'waiting'))];
}

// ── Files ────────────────────────────────────────────────────────────────────

/**
 * Store the files chosen in a multiple file field on the item's current
 * round. Returns [how many were added, the messages for the ones refused].
 */
function ap_add_files(mysqli $conn, int $approval_id, int $round, string $field): array {
    $f = $_FILES[$field] ?? null;
    if (!$f || !is_array($f['name'] ?? null)) return [0, []];
    $added = 0; $errors = [];
    $sort = (int)($conn->query("SELECT COALESCE(MAX(sort_order), 0) FROM approval_files WHERE approval_id = " . (int)$approval_id)->fetch_row()[0] ?? 0);
    foreach ($f['name'] as $i => $name) {
        $code = (int)($f['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($code === UPLOAD_ERR_NO_FILE) continue;
        $name = (string)$name;
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) { $errors[] = "{$name}: too large (" . MK_CREATIVE_MAX_MB . ' MB at most).'; continue; }
        if ($code !== UPLOAD_ERR_OK || empty($f['tmp_name'][$i])) { $errors[] = "{$name}: did not upload. Please try again."; continue; }
        $got = mk_store_creative_from_path((string)$f['tmp_name'][$i], $name, true);
        if (isset($got['error'])) { $errors[] = "{$name}: {$got['error']}"; continue; }
        $bytes = (int)@filesize(CREATIVES_DIR . $got['file']);
        $sort++;
        $st = $conn->prepare("INSERT INTO approval_files (approval_id, round, file, orig_name, thumb, bytes, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $st->bind_param('iisssii', $approval_id, $round, $got['file'], $got['orig'], $got['thumb'], $bytes, $sort);
        $st->execute();
        $st->close();
        $added++;
    }
    return [$added, $errors];
}

/** Take one file row away; the stored file goes with it only when no other row (an earlier round) still names it. */
function ap_remove_file(mysqli $conn, array $file): void {
    $id = (int)$file['id'];
    $conn->query("DELETE FROM approval_files WHERE id = {$id}");
    $st = $conn->prepare("SELECT COUNT(*) FROM approval_files WHERE file = ?");
    $st->bind_param('s', $file['file']);
    $st->execute();
    $left = (int)$st->get_result()->fetch_row()[0];
    $st->close();
    if ($left === 0) mk_delete_creative_files((string)$file['file'], $file['thumb'] ?? null);
}

/** Delete an item with its files and history. */
function ap_delete(mysqli $conn, int $id): void {
    foreach (ap_files($conn, $id) as $f) ap_remove_file($conn, $f);
    $conn->query("DELETE FROM approval_events WHERE approval_id = " . (int)$id);
    $conn->query("DELETE FROM approvals WHERE id = " . (int)$id);
}

// ── Changes of state ─────────────────────────────────────────────────────────

function ap_event(mysqli $conn, array $ap, string $kind, int $user_id, string $who, ?string $notes, string $detail = ''): void {
    $id = (int)$ap['id']; $round = (int)$ap['round'];
    $detail = mb_substr($detail, 0, 500);
    $st = $conn->prepare("INSERT INTO approval_events (approval_id, round, kind, user_id, who, notes, detail) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $st->bind_param('iisisss', $id, $round, $kind, $user_id, $who, $notes, $detail);
    $st->execute();
    $st->close();
}

/**
 * Send a draft for approval ($reminder = false), or email the same people
 * again about an item that is waiting ($reminder = true). Nothing changes
 * unless at least one email went out. Returns [ok, message for the sender].
 */
function ap_send(mysqli $conn, array $ap, int $user_id, bool $reminder = false): array {
    if ($ap['status'] !== ($reminder ? 'sent' : 'draft')) return [false, $reminder ? 'This is not waiting for an answer.' : 'This has already been sent.'];
    $files = ap_round_files(ap_files($conn, (int)$ap['id']), (int)$ap['round']);
    if (!$files) return [false, 'Add a file first.'];
    $people = ap_recipients($conn, $ap);
    if (!$people) return [false, ($ap['entity_type'] ?? '') === 'team' ? 'Tick who gets the email.' : 'This agent has no email address on record.'];
    if ($reminder) {   // only the people who have not answered yet
        $people = array_values(array_filter(ap_signoffs($conn, $ap)['people'], fn($p) => !$p['answer']));
        if (!$people) return [false, 'Everyone has answered.'];
    }
    $sender = ap_sender($conn, $user_id);
    if ($sender['email'] === '') return [false, 'Your sign-in has no email address.'];

    $sent = []; $failed = [];
    foreach ($people as $p) {
        if ($p['email'] === '') { $failed[] = $p['name'] . ' (no email address)'; continue; }
        $m = ap_request_email($ap, $files, $sender, $p, $reminder);
        [$ok, $why] = ap_mail($m + ['to' => $p['email'], 'to_name' => $p['name'], 'from' => $sender['email'], 'from_name' => $sender['name'],
                                    'reply' => $sender['email'], 'reply_name' => $sender['name']]);
        if ($ok) $sent[] = $p['name']; else { $failed[] = $p['name']; error_log("approvals: email to {$p['email']} failed: {$why}"); }
    }
    if (!$sent) return [false, 'The email could not be sent' . ($failed ? ' to ' . implode(', ', $failed) : '') . '. Nothing was changed.'];

    if (!$reminder) {
        $st = $conn->prepare("UPDATE approvals SET status = 'sent', sent_at = NOW(), sent_by = ?, decided_at = NULL, decided_by = NULL, decided_name = '', decision_notes = NULL WHERE id = ? AND status = 'draft'");
        $id = (int)$ap['id'];
        $st->bind_param('ii', $user_id, $id);
        $st->execute();
        $st->close();
    }
    $detail = 'Emailed ' . implode(', ', $sent) . ($failed ? '. Not sent: ' . implode(', ', $failed) : '');
    ap_event($conn, $ap, $reminder ? 'reminder' : 'sent', $user_id, $sender['name'], $reminder ? null : ($ap['notes'] ?? null), $detail);
    return [true, ($reminder ? 'Sent again. ' : 'Sent for approval. ') . $detail . '.'];
}

/** Pull a waiting item back to a draft, to fix it. Answers already given stay in the history; sending again asks everyone afresh. */
function ap_take_back(mysqli $conn, array $ap, int $user_id, string $who): bool {
    $conn->query("UPDATE approvals SET status = 'draft' WHERE id = " . (int)$ap['id'] . " AND status = 'sent'");
    if ($conn->affected_rows !== 1) return false;
    ap_event($conn, $ap, 'taken_back', $user_id, $who, null);
    return true;
}

/**
 * Start the next round of an item that has been answered: the current files
 * are carried over (a new row per file, the same stored file), the notes are
 * cleared for the new round, and it is a draft again.
 */
function ap_new_round(mysqli $conn, array $ap): bool {
    if (!in_array($ap['status'], ['changes', 'approved'], true)) return false;
    $id = (int)$ap['id']; $round = (int)$ap['round']; $next = $round + 1;
    $conn->query("UPDATE approvals SET status = 'draft', round = {$next}, notes = NULL WHERE id = {$id} AND round = {$round} AND status IN ('changes','approved')");
    if ($conn->affected_rows !== 1) return false;
    $conn->query("INSERT INTO approval_files (approval_id, round, file, orig_name, thumb, bytes, sort_order)
                  SELECT approval_id, {$next}, file, orig_name, thumb, bytes, sort_order FROM approval_files WHERE approval_id = {$id} AND round = {$round} ORDER BY sort_order, id");
    return true;
}

/**
 * Record one person's answer and email it to whoever sent the item. $user is
 * the signed-in portal user (id, first_name, last_name, email), $person_id
 * their own account ($ctx['acct']['id']). Returns 'ok', or why not:
 *   'closed'     the item is not out for answers (any more)
 *   'not_asked'  it was sent to teammates, not to this person
 *   'answered'   this person has already answered this sending
 * The item's row is locked while the answer is added, so answers arriving
 * together are taken one after the other. After each one the item is
 * Changes requested when anyone has said so, Approved when everyone has
 * approved, and still waiting otherwise.
 * $recorded_for (ap_record() only) is the name of the person an admin is
 * answering for: the answer is kept under that name with for_intake_id, the
 * detail says who recorded it, and no email goes to the sender (who did it).
 * A recorded answer may follow an earlier one, and may reopen an item that
 * was Approved.
 */
function ap_decide(mysqli $conn, array $ap, array $user, bool $approved, string $notes, int $person_id, string $recorded_for = ''): string {
    $id = (int)$ap['id']; $uid = (int)$user['id'];
    $who = trim((string)($user['first_name'] ?? '') . ' ' . (string)($user['last_name'] ?? '')) ?: (string)($user['email'] ?? '');
    $by  = $who;
    if ($recorded_for !== '') $who = $recorded_for;
    $kind = $approved ? 'approved' : 'changes';
    $notes = trim($notes);

    $conn->begin_transaction();
    try {
        $st = $conn->prepare("SELECT status, round FROM approvals WHERE id = ? FOR UPDATE");
        $st->bind_param('i', $id);
        $st->execute();
        $now = $st->get_result()->fetch_assoc();
        $st->close();
        $open = $recorded_for !== '' ? ['sent', 'changes', 'approved'] : ['sent', 'changes'];
        if (!$now || !in_array($now['status'], $open, true) || (int)$now['round'] !== (int)$ap['round']) { $conn->rollback(); return 'closed'; }
        $ap['status'] = $now['status'];
        $mine = ap_signoff_of(ap_signoffs($conn, $ap), $ap, $person_id);
        if (!$mine)           { $conn->rollback(); return 'not_asked'; }
        if ($mine['answer'] && $recorded_for === '') { $conn->rollback(); return 'answered'; }

        ap_event($conn, $ap, $kind, $uid, $who, $notes !== '' ? $notes : null, $recorded_for !== '' ? 'Recorded by ' . $by : '');
        $event_id = (int)$conn->insert_id;
        if ($recorded_for !== '') {
            $st = $conn->prepare("UPDATE approval_events SET for_intake_id = ? WHERE id = ?");
            $st->bind_param('ii', $person_id, $event_id);
            $st->execute();
            $st->close();
        }
        $so = ap_signoffs($conn, $ap);
        $status = $so['declined'] ? 'changes' : ($so['done'] ? 'approved' : 'sent');
        // The item's own answer columns (the lists read them): the Not Approved that asked for changes, or everyone who approved.
        if (!$approved || $status === 'approved') {
            $names = $approved ? mb_substr(implode(', ', array_map(fn($p) => (string)$p['name'], $so['people'])), 0, 200) : $who;
            $st = $conn->prepare("UPDATE approvals SET status = ?, decided_at = NOW(), decided_by = ?, decided_name = ?, decision_notes = ? WHERE id = ?");
            $st->bind_param('sissi', $status, $uid, $names, $notes, $id);
        } else {
            $st = $conn->prepare("UPDATE approvals SET status = ? WHERE id = ?");
            $st->bind_param('si', $status, $id);
        }
        $st->execute();
        $st->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log("approvals: answer for #{$id} failed: " . $e->getMessage());
        return 'closed';
    }

    if ($recorded_for !== '') return 'ok';
    $sender = ap_sender($conn, (int)($ap['sent_by'] ?? 0));
    if ($sender['email'] !== '') {
        $m = ap_decision_email($ap, $who, $approved, $notes, $so);
        [$ok, $why] = ap_mail($m + ['to' => $sender['email'], 'to_name' => $sender['name'], 'from' => AP_PORTAL_FROM, 'from_name' => $who . ' (Mont Haus Agent Portal)',
                                    'reply' => (string)($user['email'] ?? ''), 'reply_name' => $who]);
        $detail = $ok ? 'Emailed ' . $sender['name'] : 'The email to ' . $sender['name'] . ' failed';
        if (!$ok) error_log("approvals: answer email for #{$id} failed: {$why}");
        $st = $conn->prepare("UPDATE approval_events SET detail = ? WHERE id = ?");
        $st->bind_param('si', $detail, $event_id);
        $st->execute();
        $st->close();
    }
    return 'ok';
}

/**
 * Record an answer FOR a person, as they gave it by phone or email. $admin
 * is the signed-in admin's users row, $person_id the account it is recorded
 * for (the agent; on a team, one of the people it was sent to). It stands in
 * place of any earlier answer of theirs. Returns what ap_decide() does, or
 * 'not_ready' before sql/approvals_v2.sql.
 */
function ap_record(mysqli $conn, array $ap, array $admin, int $person_id, bool $approved, string $notes): string {
    if (!ap_can_record($conn)) return 'not_ready';
    $p = ap_signoff_of(ap_signoffs($conn, $ap), $ap, $person_id);
    if (!$p) return 'not_asked';
    return ap_decide($conn, $ap, $admin, $approved, $notes, ($ap['entity_type'] ?? 'agent') === 'team' ? $person_id : (int)$ap['intake_id'], (string)$p['name']);
}

/** True when an answer was recorded for the person by an admin rather than given on the portal. */
function ap_was_recorded(?array $answer): bool { return $answer && (int)($answer['for_intake_id'] ?? 0) > 0; }

// ── Email ────────────────────────────────────────────────────────────────────

/** The frame both emails share: the header band, the body rows, the footer. $rows is the HTML of the <tr>s between. */
function ap_email_frame(string $subject, string $rows, string $footer): string {
    $font = 'font-family:Arial, Helvetica, sans-serif;'; $dim = '#5c6574'; $line = '#dfe3e8'; $page = '#f6f7f9';
    return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
         . '<title>' . ap_e($subject) . '</title>'
         . '<style>body{margin:0;padding:0;} table,td{mso-table-lspace:0;mso-table-rspace:0;} img{border:0;} @media screen and (max-width:480px){.wrap{width:100% !important;} .px{padding-left:20px !important;padding-right:20px !important;}}</style></head>'
         . '<body style="margin:0;padding:0;background:' . $page . ';' . $font . '">'
         . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . $page . ';"><tr><td align="center" style="padding:24px 12px;">'
         . '<table role="presentation" class="wrap" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;background:#ffffff;border:1px solid ' . $line . ';">'
         . '<tr><td style="padding:0;line-height:0;font-size:0;"><img src="' . ap_e(AP_HEADER_IMAGE) . '" width="600" alt="Mont Haus International Realty" style="display:block;width:100%;max-width:600px;height:auto;"></td></tr>'
         . $rows
         . '<tr><td class="px" style="padding:16px 40px 20px;border-top:1px solid ' . $line . ';' . $font . 'font-size:11px;line-height:1.5;color:' . $dim . ';">' . $footer . '</td></tr>'
         . '</table></td></tr></table></body></html>';
}

/** True when the file is a GIF with more than one frame (an email program often shows an attached one standing still). */
function ap_is_animated_gif(string $path): bool {
    if (!is_file($path) || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'gif') return false;
    $fh = @fopen($path, 'rb'); if (!$fh) return false;
    $frames = 0; $tail = '';
    while (!feof($fh) && $frames < 2) {
        $chunk = $tail . fread($fh, 262144);
        $frames += preg_match_all('/\x21\xF9\x04.{4}\x00[\x2C\x21]/s', $chunk);
        $tail = substr($chunk, -9);
    }
    fclose($fh);
    return $frames > 1;
}

/**
 * The email that asks for an approval, to one person. Returns subject, html,
 * text, attachments and embeds for ap_mail(). $picture_url, when given,
 * stands in for the embedded thumbnail (the admin's on-screen preview, where
 * there is no email to embed it in).
 */
function ap_request_email(array $ap, array $files, array $sender, array $person, bool $reminder = false, string $picture_url = ''): array {
    $font = 'font-family:Arial, Helvetica, sans-serif;'; $ink = '#1f242c'; $dim = '#5c6574'; $slate = '#4a5566'; $line = '#dfe3e8'; $page = '#f6f7f9';
    $title = (string)$ap['title'];
    $again = (int)$ap['round'] > 1;
    $link  = rtrim(SITE_URL, '/') . '/portal/approvals.php?id=' . (int)$ap['id'];
    $notes = trim((string)($ap['notes'] ?? ''));
    $subject = ($reminder ? 'Reminder: ' : '') . ($again ? 'Updated creative for your approval: ' : 'New creative for your approval: ') . $title;
    $lead = $sender['first'] . ($again ? ' has uploaded an updated version for your approval' : ' has uploaded new creative for your approval');
    $hi   = $person['first'] !== '' ? 'Hi ' . $person['first'] . ',' : 'Hello,';

    // Attach the files when together they are small enough and all on disk; else the link does the work.
    $total = 0; $attachments = []; $all_there = true;
    foreach ($files as $f) {
        $path = CREATIVES_DIR . basename((string)$f['file']);
        if (!is_file($path)) { $all_there = false; continue; }
        $total += (int)filesize($path);
        $attachments[] = ['path' => $path, 'name' => (string)($f['orig_name'] ?: $f['file'])];
    }
    $attach = $attachments && $all_there && $total <= AP_ATTACH_MAX_BYTES;
    if (!$attach) $attachments = [];
    $n = count($files);
    $attach_line = $attach ? ($n === 1 ? 'The file is attached to this email.' : "The {$n} files are attached to this email.")
                           : ($n === 1 ? 'The file is too large to attach. The button below opens it.' : 'The files are too large to attach. The button below opens them.');

    // An attached animated GIF often stands still in an email program: a link opens it in the browser, where it plays
    // (Nikki, 2026-11-29). One such file: the link is the file itself; several: the Approvals page, which shows them all.
    $browser = '';
    if ($attach) {
        $gifs = [];
        foreach ($files as $f) if (ap_is_animated_gif(CREATIVES_DIR . basename((string)$f['file']))) $gifs[] = (int)$f['id'];
        if (count($gifs) === 1) $browser = rtrim(SITE_URL, '/') . '/portal/asset.php?approval_file=' . $gifs[0];
        elseif ($gifs)          $browser = $link;
    }

    // The picture: the first file that has a thumbnail, embedded in the email itself (the portal's copy needs a sign-in).
    $embeds = []; $pic = '';
    foreach ($files as $f) {
        $tp = ($f['thumb'] ?? '') !== '' ? CREATIVES_DIR . basename((string)$f['thumb']) : '';
        if ($tp === '' || !is_file($tp)) continue;
        $src = $picture_url !== '' ? $picture_url : 'cid:apthumb';
        if ($picture_url === '') $embeds[] = ['path' => $tp, 'cid' => 'apthumb', 'name' => 'preview.jpg'];
        $pic = '<tr><td class="px" style="padding:20px 40px 0;"><a href="' . ap_e($link) . '"><img src="' . ap_e($src) . '" width="360" alt="' . ap_e($title) . '" style="display:block;width:100%;max-width:360px;height:auto;border:1px solid ' . $line . ';"></a></td></tr>';
        break;
    }

    $names = '';
    foreach ($files as $f) $names .= '<div style="' . $font . 'font-size:13px;line-height:1.6;color:' . $dim . ';">' . ap_e($f['orig_name'] ?: $f['file']) . '</div>';

    $contact = ap_e($sender['email']);
    $contact_html = ($sender['phone'] !== '' ? '<a href="tel:' . ap_e(preg_replace('/\D+/', '', $sender['phone'])) . '" style="color:' . $ink . ';text-decoration:none;">' . ap_e($sender['phone']) . '</a> &nbsp;&middot;&nbsp; ' : '')
                  . '<a href="mailto:' . $contact . '" style="color:' . $ink . ';text-decoration:none;">' . $contact . '</a>';

    $h  = '<tr><td class="px" style="padding:28px 40px 0;' . $font . '">'
        . '<div style="font-size:11px;letter-spacing:2px;text-transform:uppercase;color:' . $slate . ';font-weight:bold;">' . ($reminder ? 'Reminder: for your approval' : 'For your approval') . '</div>'
        . '<div style="font-size:17px;line-height:1.35;color:' . $ink . ';font-weight:bold;margin-top:6px;">' . ap_e($title) . '</div>'
        . '<div style="font-size:15px;line-height:1.6;color:' . $ink . ';margin-top:18px;">' . ap_e($hi) . '</div>'
        . '<div style="font-size:15px;line-height:1.6;color:' . $ink . ';margin-top:8px;">' . ap_e($lead) . ': <strong>' . ap_e($title) . '</strong>.</div>'
        . '</td></tr>';
    if ($notes !== '') {
        $h .= '<tr><td class="px" style="padding:18px 40px 0;"><div style="background:' . $page . ';border:1px solid ' . $line . ';padding:14px 16px;">'
            . '<div style="' . $font . 'font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:' . $slate . ';font-weight:bold;margin-bottom:6px;">Notes from ' . ap_e($sender['first']) . '</div>'
            . '<div style="' . $font . 'font-size:15px;line-height:1.6;color:' . $ink . ';">' . nl2br(ap_e($notes), false) . '</div></div></td></tr>';
    }
    $h .= $pic;
    $h .= '<tr><td class="px" style="padding:14px 40px 0;">' . $names
        . '<div style="' . $font . 'font-size:13px;line-height:1.6;color:' . $dim . ';margin-top:4px;">' . ap_e($attach_line)
        . ($browser !== '' ? ' <a href="' . ap_e($browser) . '" style="color:' . $slate . ';text-decoration:underline;white-space:nowrap;">For best viewing, open in browser &gt;</a>' : '')
        . '</div></td></tr>';
    $h .= '<tr><td class="px" align="left" style="padding:24px 40px 0;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td style="background:' . $slate . ';">'
        . '<a href="' . ap_e($link) . '" style="display:inline-block;padding:14px 28px;' . $font . 'font-size:14px;font-weight:bold;letter-spacing:.5px;color:#ffffff;text-decoration:none;">Review and respond</a>'
        . '</td></tr></table><div style="' . $font . 'font-size:12px;line-height:1.5;color:' . $dim . ';margin-top:10px;">Opens your Approvals page on the agent portal, where you can choose Approved or Not Approved and add notes.</div></td></tr>';
    $h .= '<tr><td class="px" style="padding:26px 40px 30px;' . $font . '">'
        . '<div style="font-size:15px;line-height:1.6;color:' . $ink . ';">Questions, concerns, or would you rather talk it through? Call or email me any time.</div>'
        . '<div style="font-size:15px;line-height:1.6;color:' . $ink . ';margin-top:14px;font-weight:bold;">' . ap_e($sender['name']) . '</div>'
        . '<div style="font-size:14px;line-height:1.6;color:' . $ink . ';">' . $contact_html . '</div>'
        . '</td></tr>';
    $html = ap_email_frame($subject, $h, 'Mont Haus International Realty');

    $t  = $hi . "\n\n" . $lead . ': ' . $title . ".\n";
    if ($notes !== '') $t .= "\nNotes from {$sender['first']}:\n{$notes}\n";
    $t .= "\n" . $attach_line . "\n" . ($browser !== '' ? 'For best viewing, open in browser: ' . $browser . "\n" : '') . "\nReview and respond: " . $link . "\n";
    $t .= "\nQuestions, concerns, or would you rather talk it through? Call or email me any time.\n\n" . $sender['name'] . "\n"
        . ($sender['phone'] !== '' ? $sender['phone'] . "\n" : '') . $sender['email'] . "\n";

    return ['subject' => $subject, 'html' => $html, 'text' => $t, 'attachments' => $attachments, 'embeds' => $embeds, 'attached' => $attach];
}

/**
 * The email that tells the sender what one person answered. With $so
 * (ap_signoffs() after the answer) and more than one person asked, it also
 * says where everyone stands.
 */
function ap_decision_email(array $ap, string $who, bool $approved, string $notes, ?array $so = null): array {
    $font = 'font-family:Arial, Helvetica, sans-serif;'; $ink = '#1f242c'; $dim = '#5c6574'; $slate = '#4a5566'; $line = '#dfe3e8'; $page = '#f6f7f9';
    $title = (string)$ap['title'];
    $acct  = (string)($ap['agent_name'] ?? '');
    $link  = rtrim(SITE_URL, '/') . '/approvals.php?id=' . (int)$ap['id'];
    $subject = $who . ($approved ? ' approved: ' : ' asked for changes: ') . $title;
    $colour  = $approved ? '#2f6b45' : '#9a3412';
    $for     = $acct !== '' && strcasecmp($acct, $who) !== 0 ? ' (' . $acct . ')' : '';
    $version = (int)$ap['round'] > 1 ? ', version ' . (int)$ap['round'] : '';

    $h  = '<tr><td class="px" style="padding:28px 40px 0;' . $font . '">'
        . '<div style="font-size:11px;letter-spacing:2px;text-transform:uppercase;color:' . $colour . ';font-weight:bold;">' . ($approved ? 'Approved' : 'Not approved: changes requested') . '</div>'
        . '<div style="font-size:17px;line-height:1.35;color:' . $ink . ';font-weight:bold;margin-top:6px;">' . ap_e($title) . '</div>'
        . '<div style="font-size:15px;line-height:1.6;color:' . $ink . ';margin-top:14px;"><strong>' . ap_e($who) . '</strong>' . ap_e($for)
        . ($approved ? ' approved this' : ' did not approve this and asked for changes') . ap_e($version) . '.</div></td></tr>';
    $h .= '<tr><td class="px" style="padding:18px 40px 0;"><div style="background:' . $page . ';border:1px solid ' . $line . ';padding:14px 16px;">'
        . '<div style="' . $font . 'font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:' . $slate . ';font-weight:bold;margin-bottom:6px;">Their notes</div>'
        . '<div style="' . $font . 'font-size:15px;line-height:1.6;color:' . $ink . ';">' . ($notes !== '' ? nl2br(ap_e($notes), false) : '<span style="color:' . $dim . ';">No notes.</span>') . '</div></div></td></tr>';
    // Sent to several people: where each of them stands now.
    $stand_t = '';
    if ($so && count($so['people']) > 1) {
        $sum = $so['done'] && !$so['declined'] ? 'Everyone has approved.'
             : ($so['left'] ? 'Still to answer: ' . implode(', ', $so['left']) . '.' : 'Everyone has answered.');
        $rows = '';
        foreach ($so['people'] as $p) {
            $word = !$p['answer'] ? 'Waiting' : ($p['answer']['kind'] === 'approved' ? 'Approved' : 'Not approved');
            $c    = !$p['answer'] ? $dim : ($p['answer']['kind'] === 'approved' ? '#2f6b45' : '#9a3412');
            $rows .= '<div style="' . $font . 'font-size:14px;line-height:1.7;color:' . $ink . ';">' . ap_e($p['name']) . ': <span style="color:' . $c . ';font-weight:bold;">' . $word . '</span></div>';
            $stand_t .= $p['name'] . ': ' . $word . "\n";
        }
        $h .= '<tr><td class="px" style="padding:18px 40px 0;">'
            . '<div style="' . $font . 'font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:' . $slate . ';font-weight:bold;margin-bottom:6px;">Sign-off</div>' . $rows
            . '<div style="' . $font . 'font-size:14px;line-height:1.6;color:' . $ink . ';margin-top:8px;font-weight:bold;">' . ap_e($sum) . '</div></td></tr>';
        $stand_t = "\nSign-off:\n" . $stand_t . $sum . "\n";
        if ($so['done'] && !$so['declined']) $subject = 'Everyone has approved: ' . $title;
    }
    $h .= '<tr><td class="px" align="left" style="padding:24px 40px 30px;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td style="background:' . $slate . ';">'
        . '<a href="' . ap_e($link) . '" style="display:inline-block;padding:13px 24px;' . $font . 'font-size:13px;font-weight:bold;letter-spacing:.5px;color:#ffffff;text-decoration:none;">Open the approval</a>'
        . '</td></tr></table><div style="' . $font . 'font-size:12px;color:' . $dim . ';margin-top:10px;">Reply to this email to reach ' . ap_e($who) . ' directly.</div></td></tr>';
    $when = (new DateTime('now', new DateTimeZone('America/Denver')))->format('F j, Y \a\t g:i A');
    $html = ap_email_frame($subject, $h, 'Answered on the agent portal, ' . ap_e($when) . '<br>Mont Haus International Realty');

    $t = $who . $for . ($approved ? ' approved ' : ' did not approve and asked for changes to ') . '"' . $title . '"' . $version . ".\n\nTheir notes:\n"
       . ($notes !== '' ? $notes : 'No notes.') . "\n" . $stand_t . "\nOpen the approval: " . $link . "\n";
    return ['subject' => $subject, 'html' => $html, 'text' => $t, 'attachments' => [], 'embeds' => []];
}

/**
 * Send one email through SendGrid's SMTP (PHPMailer, as inc/mailer.php; its
 * send_email() cannot set a Reply-To apart from From or embed a picture).
 * $m: to, to_name, subject, html, text, from, from_name, reply, reply_name,
 * attachments [[path, name]], embeds [[path, cid, name]]. Returns [ok, detail].
 * With the MH_AP_MAIL_DIR environment variable set (tests only) the message
 * is written there as JSON and nothing is sent.
 */
function ap_mail(array $m): array {
    if (($dir = (string)getenv('MH_AP_MAIL_DIR')) !== '') {
        $keep = $m; unset($keep['html']);
        @file_put_contents(rtrim($dir, '/') . '/' . date('His') . '_' . bin2hex(random_bytes(3)) . '.json', json_encode($keep, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        @file_put_contents(rtrim($dir, '/') . '/last.html', (string)$m['html']);
        return [true, 'captured'];
    }
    if (!defined('SENDGRID_API_KEY') || SENDGRID_API_KEY === '') return [false, 'SENDGRID_API_KEY not set'];
    require_once __DIR__ . '/../vendor/autoload.php';
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.sendgrid.net'; $mail->SMTPAuth = true; $mail->Username = 'apikey'; $mail->Password = SENDGRID_API_KEY;
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS; $mail->Port = 587;
        $mail->CharSet = 'UTF-8';
        $mail->setFrom((string)$m['from'], (string)($m['from_name'] ?? ''));
        if (filter_var($m['reply'] ?? '', FILTER_VALIDATE_EMAIL)) $mail->addReplyTo((string)$m['reply'], (string)($m['reply_name'] ?? ''));
        $mail->addAddress((string)$m['to'], (string)($m['to_name'] ?? ''));
        $mail->isHTML(true);
        $mail->Subject = (string)$m['subject'];
        $mail->Body    = (string)$m['html'];
        $mail->AltBody = (string)($m['text'] ?? '') ?: strip_tags((string)$m['html']);
        foreach ($m['embeds'] ?? [] as $em) if (is_file((string)$em['path'])) $mail->addEmbeddedImage((string)$em['path'], (string)$em['cid'], (string)($em['name'] ?? 'image.jpg'));
        foreach ($m['attachments'] ?? [] as $att) if (is_file((string)$att['path'])) $mail->addAttachment((string)$att['path'], (string)($att['name'] ?? basename((string)$att['path'])));
        $mail->send();
        return [true, 'sent'];
    } catch (Throwable $e) {
        return [false, $mail->ErrorInfo ?: $e->getMessage()];
    }
}

/** For Admin Home and the agent page: how many are waiting, came back with changes, or are drafts. Optionally for one account. */
function ap_counts(mysqli $conn, int $intake_id = 0): array {
    $out = ['draft' => 0, 'sent' => 0, 'approved' => 0, 'changes' => 0];
    $r = $conn->query("SELECT status, COUNT(*) FROM approvals" . ($intake_id > 0 ? " WHERE intake_id = " . (int)$intake_id : '') . " GROUP BY status");
    while ($r && ($row = $r->fetch_row())) $out[(string)$row[0]] = (int)$row[1];
    return $out;
}
