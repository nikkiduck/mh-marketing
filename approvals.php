<?php
/**
 * approvals.php — creative sent to an agent for approval, the admin side
 * (Nikki, 2026-11-29). inc/approvals.php has the rules; sql/approvals_v1.sql
 * the tables. The agent's side is portal/approvals.php.
 *
 *   approvals.php                 everything, grouped by where it stands
 *   approvals.php?agent=12        one account's
 *   approvals.php?new=1[&agent=]  the form for a new one
 *   approvals.php?id=5            one item: edit a draft, send, send again,
 *                                 take back, start the next round, history
 *   approvals.php?id=5&email=1    the email as the agent will get it
 *
 * POSTs come back here: csrf_token + ap_action = create | save | remind |
 * take_back | new_round | delete | test. create and save carry go = save |
 * send (the button pressed). Only a draft can be edited.
 *
 * The sender is whoever is signed in: the email goes out from their address
 * with their phone, and the agent's answer is emailed back to them.
 */
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/schema.php';
require_once __DIR__ . '/inc/approvals.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_role('admin');          // calls require_login() itself

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf = (string)$_SESSION['csrf_token'];
$e    = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$uid  = (int)($_SESSION['user_id'] ?? 0);
$ready = ap_ready($conn);

/** The accounts an item can be for: active agents and teams, by name. */
function ap_admin_accounts(mysqli $conn): array {
    $r = $conn->query("SELECT id, agent_name, entity_type FROM marketing_intakes
                        WHERE is_active = 1 AND status <> 'archived' AND entity_type IN ('agent','team') ORDER BY agent_name, id");
    $out = [];
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $a) $out[(int)$a['id']] = $a;
    return $out;
}

/** The ticked member ids from the form, kept to the team's real members, as the stored comma list. */
function ap_admin_ticks(mysqli $conn, int $intake_id): string {
    $p = ap_people($conn, $intake_id);
    if (!$p['team']) return '';
    $ok = array_map(fn($x) => $x['id'], $p['people']);
    $got = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['recipients'] ?? [])), fn($i) => in_array($i, $ok, true))));
    return implode(',', $got);
}

// ── Changes ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $err = ''; $done = ''; $go = 'approvals.php';
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        // PHP throws the whole form away when the upload is over post_max_size.
        $err = 'Those files are too large to upload together (' . ini_get('post_max_size') . ' at most at once). Nothing was saved: add them a few at a time.';
    } elseif (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $err = 'That page had been open too long. Nothing was changed: please try again.';
    } elseif (!$ready) {
        $err = 'sql/approvals_v1.sql has not been run yet.';
    } else {
        $action = (string)($_POST['ap_action'] ?? '');
        $id     = (int)($_POST['id'] ?? 0);
        $ap     = $id > 0 ? ap_get($conn, $id) : null;
        $who    = ap_sender($conn, $uid)['name'];
        if ($ap) $go = 'approvals.php?id=' . $id;

        if ($action === 'create') {
            $intake = (int)($_POST['intake_id'] ?? 0);
            $title  = trim((string)($_POST['title'] ?? ''));
            $notes  = trim((string)($_POST['notes'] ?? ''));
            $accts  = ap_admin_accounts($conn);
            if (!isset($accts[$intake]))  { $err = 'Choose an agent.'; $go = 'approvals.php?new=1'; }
            elseif ($title === '')        { $err = 'Give it a name.';  $go = 'approvals.php?new=1&agent=' . $intake; }
            else {
                $title = mb_substr($title, 0, 200);
                $ticks = ap_admin_ticks($conn, $intake);
                $st = $conn->prepare("INSERT INTO approvals (intake_id, title, notes, recipients, created_by) VALUES (?, ?, ?, ?, ?)");
                $st->bind_param('isssi', $intake, $title, $notes, $ticks, $uid);
                $st->execute();
                $id = (int)$st->insert_id;
                $st->close();
                $go = 'approvals.php?id=' . $id;
                [, $ferr] = ap_add_files($conn, $id, 1, 'files');
                if ($ferr) $err = implode(' ', $ferr);
                elseif ((string)($_POST['go'] ?? '') === 'send') { [$ok, $msg] = ap_send($conn, ap_get($conn, $id), $uid); if ($ok) $done = $msg; else $err = 'Saved as a draft. ' . $msg; }
                else $done = 'Saved as a draft.';
            }
        } elseif (!$ap) {
            $err = 'That approval could not be found.';
        } elseif ($action === 'save') {
            if ($ap['status'] !== 'draft') $err = 'Only a draft can be changed. Take it back first.';
            else {
                $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200);
                $notes = trim((string)($_POST['notes'] ?? ''));
                if ($title === '') $title = (string)$ap['title'];
                $ticks = ap_admin_ticks($conn, (int)$ap['intake_id']);
                $st = $conn->prepare("UPDATE approvals SET title = ?, notes = ?, recipients = ? WHERE id = ? AND status = 'draft'");
                $st->bind_param('sssi', $title, $notes, $ticks, $id);
                $st->execute();
                $st->close();
                $drop = array_map('intval', (array)($_POST['remove'] ?? []));
                foreach (ap_round_files(ap_files($conn, $id), (int)$ap['round']) as $f) if (in_array((int)$f['id'], $drop, true)) ap_remove_file($conn, $f);
                [, $ferr] = ap_add_files($conn, $id, (int)$ap['round'], 'files');
                if ($ferr) $err = implode(' ', $ferr);
                elseif ((string)($_POST['go'] ?? '') === 'send') { [$ok, $msg] = ap_send($conn, ap_get($conn, $id), $uid); if ($ok) $done = $msg; else $err = 'Saved. ' . $msg; }
                else $done = 'Saved.';
            }
        } elseif ($action === 'remind') {
            [$ok, $msg] = ap_send($conn, $ap, $uid, true);
            if ($ok) $done = $msg; else $err = $msg;
        } elseif ($action === 'test') {
            // The email as the first recipient will get it, to the sender's own inbox. Nothing is recorded.
            $files  = ap_round_files(ap_files($conn, $id), (int)$ap['round']);
            $sender = ap_sender($conn, $uid);
            $to     = ap_recipients($conn, $ap) ?: ap_people($conn, (int)$ap['intake_id'])['people'];
            if (!$files) $err = 'Add a file first.';
            elseif (!$to) $err = 'There is nobody to address it to.';
            else {
                $m = ap_request_email($ap, $files, $sender, $to[0]);
                $m['subject'] = '[Test] ' . $m['subject'];
                [$ok, $why] = ap_mail($m + ['to' => $sender['email'], 'to_name' => $sender['name'], 'from' => $sender['email'], 'from_name' => $sender['name'], 'reply' => $sender['email'], 'reply_name' => $sender['name']]);
                if ($ok) $done = 'A test was emailed to ' . $sender['email'] . ', written as ' . $to[0]['name'] . ' will get it.'; else $err = 'The test could not be sent: ' . $why;
            }
        } elseif ($action === 'record') {
            // An approval given by phone or email, recorded for the person (2026-11-29).
            $st = $conn->prepare("SELECT id, first_name, last_name, email FROM users WHERE id = ? LIMIT 1");
            $st->bind_param('i', $uid);
            $st->execute();
            $me = $st->get_result()->fetch_assoc() ?: ['id' => $uid];
            $st->close();
            $say = (string)($_POST['say'] ?? '');
            $got = in_array($say, ['approved', 'changes'], true)
                 ? ap_record($conn, $ap, $me, (int)($_POST['person'] ?? 0), $say === 'approved', mb_substr(trim((string)($_POST['notes'] ?? '')), 0, 4000)) : 'closed';
            if ($got === 'ok') { $left = ap_signoffs($conn, ap_get($conn, $id))['left']; $done = ($say === 'approved' ? 'Recorded as approved.' : 'Recorded as not approved.') . ($left ? ' Still to answer: ' . implode(', ', $left) . '.' : ''); }
            else $err = ['not_asked' => 'It was not sent to that person.', 'not_ready' => 'sql/approvals_v2.sql has not been run yet.'][$got] ?? 'A new version has been started, so this one is closed.';
        } elseif ($action === 'take_back') {
            if (ap_take_back($conn, $ap, $uid, $who)) $done = 'Taken back. It is a draft again and the agent no longer sees this version.';
            else $err = 'It was not waiting any more.';
        } elseif ($action === 'new_round') {
            if (ap_new_round($conn, $ap)) $done = 'Version ' . ((int)$ap['round'] + 1) . ' started with the same files. Swap in the new ones, then send.';
            else $err = 'A new version can only follow an answer.';
        } elseif ($action === 'delete') {
            ap_delete($conn, $id);
            $done = 'Deleted.'; $go = 'approvals.php?agent=' . (int)$ap['intake_id'];
        } else {
            $err = 'That is not something this page does.';
        }
    }
    $_SESSION['ap_flash'] = ['ok' => $err === '', 'text' => $err !== '' ? $err : $done];
    header('Location: ' . $go);
    exit;
}

// ── The email, as the agent will get it ─────────────────────────────────────
if ($ready && isset($_GET['email']) && ($ap = ap_get($conn, (int)($_GET['id'] ?? 0)))) {
    $files = ap_round_files(ap_files($conn, (int)$ap['id']), (int)$ap['round']);
    $to    = ap_recipients($conn, $ap) ?: ap_people($conn, (int)$ap['intake_id'])['people'];
    $thumb = '';
    foreach ($files as $f) if (($f['thumb'] ?? '') !== '') { $thumb = 'creative.php?approval_file=' . (int)$f['id'] . '&thumb=1'; break; }
    $sender = ap_sender($conn, $ap['status'] === 'draft' ? $uid : (int)($ap['sent_by'] ?: $uid));
    $m = ap_request_email($ap, $files, $sender, $to[0] ?? ['id' => 0, 'name' => '', 'first' => '', 'email' => ''], false, $thumb !== '' ? $thumb : 'about:blank');
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Robots-Tag: noindex');
    $bar = '<div style="font:13px Arial,Helvetica,sans-serif;background:#2b3038;color:#eef1f5;padding:10px 16px;">'
         . '<b>Subject:</b> ' . $e($m['subject']) . ' &nbsp;&middot;&nbsp; <b>From:</b> ' . $e($sender['name']) . ' &lt;' . $e($sender['email']) . '&gt;'
         . ' &nbsp;&middot;&nbsp; <b>To:</b> ' . $e(implode(', ', array_map(fn($p) => $p['name'], $to)) ?: 'nobody ticked yet')
         . ' &nbsp;&middot;&nbsp; ' . ($m['attached'] ? count($files) . (count($files) === 1 ? ' file attached' : ' files attached') : 'no attachment (too large): link only')
         . ' &nbsp;&middot;&nbsp; <a href="approvals.php?id=' . (int)$ap['id'] . '" style="color:#aebbcc;">Back</a></div>';
    // On screen the button opens the agent's page as a preview (the real link is for the agent's own sign-in, and stops an admin with a 403).
    $as   = (int)($to[0]['id'] ?? $ap['intake_id']);
    $html = str_replace(ap_e(rtrim(SITE_URL, '/') . '/portal/approvals.php?id=' . (int)$ap['id']), ap_e('/portal/approvals.php?preview=' . $as . '&id=' . (int)$ap['id']), $m['html']);
    $html = str_replace(ap_e(rtrim(SITE_URL, '/') . '/portal/asset.php?approval_file='), ap_e('creative.php?approval_file='), $html);   // the admin's copy of the file
    echo preg_replace('/<body[^>]*>/', '$0' . $bar, $html, 1);
    exit;
}

// ── The page ─────────────────────────────────────────────────────────────────
$flash = $_SESSION['ap_flash'] ?? null; unset($_SESSION['ap_flash']);
$hid   = '<input type="hidden" name="csrf_token" value="' . $e($csrf) . '">';
$accts = $ready ? ap_admin_accounts($conn) : [];
$agent = (int)($_GET['agent'] ?? 0);
$one   = $ready && isset($_GET['id']) ? ap_get($conn, (int)$_GET['id']) : null;
$new   = $ready && !$one && isset($_GET['new']);

/** A file row on the admin side: thumbnail, name, size, Open. $tick adds a Remove box. */
$file_row = function (array $f, bool $tick) use ($e): string {
    $href = 'creative.php?approval_file=' . (int)$f['id'];
    $pic  = ($f['thumb'] ?? '') !== '' ? '<img src="' . $e($href) . '&amp;thumb=1" alt="" loading="lazy">' : '<span>' . $e(strtoupper(pathinfo((string)$f['file'], PATHINFO_EXTENSION))) . '</span>';
    return '<li class="ap-file"><a class="ap-thumb" href="' . $e($href) . '" target="_blank" rel="noopener">' . $pic . '</a>'
         . '<div><a href="' . $e($href) . '" target="_blank" rel="noopener">' . $e($f['orig_name'] ?: $f['file']) . '</a><small>' . $e(ap_size((int)$f['bytes'])) . '</small></div>'
         . ($tick ? '<label class="ap-rm"><input type="checkbox" name="remove[]" value="' . (int)$f['id'] . '"> Remove</label>' : '') . '</li>';
};

/** The team's members as tick boxes, for one account; '' for an agent. */
$ticks = function (int $intake_id, array $ticked, bool $hidden = false) use ($conn, $e): string {
    $p = ap_people($conn, $intake_id);
    if (!$p['team']) return '';
    $h = '<div class="ap-field ap-team" data-team="' . $intake_id . '"' . ($hidden ? ' hidden' : '') . '><label>Email to</label><div class="ap-ticks">';
    foreach ($p['people'] as $m) {
        $h .= '<label><input type="checkbox" name="recipients[]" value="' . $m['id'] . '"' . (in_array($m['id'], $ticked, true) ? ' checked' : '') . ($hidden || $m['email'] === '' ? ' disabled' : '') . ($m['email'] === '' ? ' data-none="1"' : '') . '> '
            . $e($m['name']) . ($m['email'] === '' ? ' <small>(no email address)</small>' : '') . '</label>';
    }
    return $h . '</div></div>';
};

$title = $one ? (string)$one['title'] : ($new ? 'New Approval' : 'Approvals');
$actions = '';
if ($one || $new) $actions .= '<a class="btn btn-outline btn-sm" href="approvals.php' . ($one ? '?agent=' . (int)$one['intake_id'] : ($agent ? '?agent=' . $agent : '')) . '"><i class="ti ti-arrow-left"></i> All approvals</a>';
if ($one) $actions .= '<a class="btn btn-outline btn-sm" href="agent.php?id=' . (int)$one['intake_id'] . '"><i class="ti ti-user"></i> ' . $e($one['agent_name']) . '</a>';
if (!$one && !$new && $ready) $actions .= '<a class="btn btn-primary btn-sm" href="approvals.php?new=1' . ($agent ? '&amp;agent=' . $agent : '') . '"><i class="ti ti-plus"></i> New approval</a>';

admin_tool_header([
    'title'   => $title,
    'actions' => $actions,
    'active'  => $agent || $one ? 'roster' : 'home',
    'css'     => '
    .ap-flash { border-radius:10px; padding:10px 14px; font-size:14px; margin:0 0 16px; background:#e9f3ec; border:1px solid #bfe0c9; color:#1f5a35; }
    .ap-flash.err { background:#fbeaea; border-color:#f0c9c9; color:#8f2424; }
    .ap-box { background:#fff; border:1px solid #dfe3e8; border-radius:14px; padding:18px 20px; margin:0 0 20px; }
    .ap-box h2 { font-family:"Public Sans","Helvetica Neue",Helvetica,Arial,sans-serif; font-weight:500; font-size:18px; margin:0 0 12px; color:#4a5569; }
    .ap-field { margin:0 0 14px; }
    .ap-field > label { display:block; font-size:12px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; color:#6b7a8f; margin:0 0 4px; }
    .ap-field input[type=text], .ap-field textarea, .ap-field select { width:100%; font:inherit; font-size:14px; color:#1f242c; border:1px solid #c9d0d9; border-radius:8px; padding:8px 10px; background:#fff; }
    .ap-field select { max-width:420px; }
    .ap-field textarea { resize:vertical; line-height:1.5; }
    .ap-field input:focus, .ap-field textarea:focus, .ap-field select:focus { border-color:#4a5566; outline:0; }
    .ap-ticks { display:flex; flex-wrap:wrap; gap:8px 20px; font-size:14px; color:#1f242c; }
    .ap-ticks label { margin:0; cursor:pointer; }
    .ap-ticks input { accent-color:#4a5566; margin-right:4px; }
    .ap-ticks small { color:#8f2424; }
    .ap-files { list-style:none; margin:0 0 10px; padding:0; }
    .ap-file { display:flex; align-items:center; gap:12px; padding:8px 0; border-top:1px solid #e6e9ee; font-size:14px; }
    .ap-file:first-child { border-top:0; }
    .ap-file > div { flex:1; min-width:0; overflow-wrap:anywhere; }
    .ap-file small { display:block; color:#6b7a8f; font-size:12.5px; }
    .ap-thumb { flex:none; width:56px; height:56px; border:1px solid #dfe3e8; border-radius:8px; overflow:hidden; display:flex; align-items:center; justify-content:center; background:#f6f7f9; color:#6b7a8f; font-size:12px; font-weight:600; text-decoration:none; }
    .ap-thumb img { width:100%; height:100%; object-fit:cover; display:block; }
    .ap-rm { margin:0; font-size:13px; color:#8f2424; cursor:pointer; white-space:nowrap; }
    .ap-go { display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-top:16px; }
    .ap-go form { margin:0; }
    .ap-btn { font:inherit; font-size:13px; font-weight:600; color:#fff; background:#4a5566; border:0; border-radius:999px; padding:9px 18px; cursor:pointer; text-decoration:none; display:inline-block; }
    .ap-btn:hover { background:#353e4b; color:#fff; text-decoration:none; }
    .ap-btn.soft { background:#fff; color:#4a5569; border:1px solid #dfe3e8; padding:8px 14px; }
    .ap-btn.soft:hover { border-color:#4a5566; background:#fff; color:#4a5569; }
    .ap-btn.danger { background:#fff; color:#8f2424; border:1px solid #f0c9c9; padding:8px 14px; margin-left:auto; }
    .ap-pill { display:inline-block; font-size:11px; font-weight:600; letter-spacing:.05em; text-transform:uppercase; border-radius:999px; padding:3px 10px; background:#eceff3; color:#434b57; white-space:nowrap; }
    .ap-pill.sent { background:#fdf0bf; color:#735400; }
    .ap-pill.approved { background:#e9f3ec; color:#1f5a35; }
    .ap-pill.changes { background:#fbeaea; color:#8f2424; }
    .ap-box h2.ap-head { margin:0 0 10px; font:inherit; line-height:1; }
    .ap-head .ap-pill { font-size:12px; padding:5px 12px; }
    .ap-meta { font-size:13.5px; color:#6b7a8f; margin:0 0 16px; display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
    .ap-answer { border-left:3px solid #4a5566; background:#f6f7f9; padding:12px 16px; margin:0 0 4px; font-size:14.5px; color:#1f242c; line-height:1.55; white-space:pre-line; }
    .ap-answer.changes { border-color:#b4442f; }
    .ap-answer.approved { border-color:#2f6b45; }
    .ap-answer.waiting { border-color:#c9d0d9; color:#6b7a8f; }
    .ap-answer + .ap-answer, .ap-record + .ap-answer { margin-top:10px; }
    .ap-file-hidden { position:absolute; width:1px; height:1px; opacity:0; overflow:hidden; }
    .ap-picked { list-style:none; margin:0 0 10px; padding:0; }
    .ap-picked li { display:flex; align-items:center; gap:10px; padding:8px 12px; border:1px solid #dfe3e8; border-radius:8px; margin-bottom:6px; font-size:14px; }
    .ap-picked li span { flex:1; min-width:0; overflow-wrap:anywhere; }
    .ap-picked small { color:#6b7a8f; white-space:nowrap; }
    .ap-x { border:0; background:none; color:#8f2424; font:inherit; font-size:13px; cursor:pointer; padding:2px 4px; }
    .ap-record { margin:6px 0 0; }
    .ap-record summary { cursor:pointer; font-size:13px; color:#4a5566; padding:2px 0; }
    .ap-record textarea { display:block; width:100%; box-sizing:border-box; margin:8px 0; padding:8px 10px; border:1px solid #c9d0d9; border-radius:6px; font:inherit; font-size:14px; line-height:1.5; }
    .ap-record form div { display:flex; gap:8px; flex-wrap:wrap; }
    .ap-answer b { display:block; font-size:12px; letter-spacing:.06em; text-transform:uppercase; color:#6b7a8f; margin-bottom:4px; white-space:normal; }
    .ap-notes { font-size:14.5px; color:#1f242c; line-height:1.55; white-space:pre-line; margin:0 0 14px; }
    .ap-table { width:100%; border-collapse:collapse; font-size:14px; }
    .ap-table td { padding:10px 8px; border-top:1px solid #e6e9ee; vertical-align:middle; }
    .ap-table tr:first-child td { border-top:0; }
    .ap-table a.t { font-weight:600; color:#1f242c; }
    .ap-table small { color:#6b7a8f; }
    .ap-hist { list-style:none; margin:0; padding:0; font-size:14px; }
    .ap-hist li { padding:10px 0; border-top:1px solid #e6e9ee; }
    .ap-hist li:first-child { border-top:0; }
    .ap-hist small { color:#6b7a8f; }
    .ap-hist p { margin:4px 0 0; white-space:pre-line; color:#434b57; }
    .ap-empty { font-size:14px; color:#6b7a8f; margin:0; }
    ',
]);
?>
    <?php if ($flash): ?><p class="ap-flash<?= $flash['ok'] ? '' : ' err' ?>"><?= $e($flash['text']) ?></p><?php endif; ?>

<?php if (!$ready): ?>
    <p class="note">Approvals are not switched on yet: <code>sql/approvals_v1.sql</code> has not been run.</p>

<?php elseif ($new): // ── a new one ── ?>
    <form method="post" action="approvals.php" enctype="multipart/form-data" class="ap-box">
      <?= $hid ?><input type="hidden" name="ap_action" value="create">
      <div class="ap-field"><label for="apAgent">Agent</label>
        <select id="apAgent" name="intake_id" required>
          <option value="">Choose an agent…</option>
          <?php foreach ($accts as $a): ?>
          <option value="<?= (int)$a['id'] ?>"<?= (int)$a['id'] === $agent ? ' selected' : '' ?>><?= $e($a['agent_name']) ?><?= $a['entity_type'] === 'team' ? ' (team)' : '' ?></option>
          <?php endforeach; ?>
        </select></div>
      <?php foreach ($accts as $a) if ($a['entity_type'] === 'team') echo $ticks((int)$a['id'], [], (int)$a['id'] !== $agent); ?>
      <div class="ap-field"><label for="apTitle">Name</label>
        <input type="text" id="apTitle" name="title" maxlength="200" required></div>
      <div class="ap-field"><label for="apNotes">Notes</label>
        <textarea id="apNotes" name="notes" rows="5"></textarea></div>
      <div class="ap-field"><label for="apFiles">Files</label>
        <ul class="ap-picked" id="apPicked" hidden></ul>
        <button type="button" class="ap-btn soft ap-add" id="apAdd" hidden>Add files</button>
        <input type="file" id="apFiles" name="files[]" multiple accept="image/jpeg,image/png,image/gif,application/pdf"></div>
      <div class="ap-go">
        <button type="submit" name="go" value="send" class="ap-btn">Send for Approval</button>
        <button type="submit" name="go" value="save" class="ap-btn soft">Save as a draft</button>
      </div>
    </form>
    <script>
    // A team's members show as tick boxes when the team is the one chosen.
    (function () {
      var sel = document.getElementById('apAgent');
      function show() {
        document.querySelectorAll('.ap-team').forEach(function (t) {
          var on = t.dataset.team === sel.value;
          t.hidden = !on;
          t.querySelectorAll('input').forEach(function (i) { i.disabled = !on || i.dataset.none === '1'; });
        });
      }
      sel.addEventListener('change', show);
    })();
    </script>

<?php elseif ($one): // ── one item ──
    $ap     = $one;
    $files  = ap_files($conn, (int)$ap['id']);
    $now    = ap_round_files($files, (int)$ap['round']);
    $events = ap_events($conn, (int)$ap['id']);
    $people = ap_people($conn, (int)$ap['intake_id']);
    $to     = ap_recipients($conn, $ap);
    $so     = $ap['status'] === 'draft' ? null : ap_signoffs($conn, $ap, $events);   // who has to sign off, and what each has said
    $see    = '/portal/approvals.php?preview=' . (int)($people['team'] ? ($to[0]['id'] ?? $people['people'][0]['id'] ?? $ap['intake_id']) : $ap['intake_id']) . '&id=' . (int)$ap['id'];
    $post   = fn(string $action, string $label, string $class = 'soft', string $confirm = '') =>
        '<form method="post" action="approvals.php"' . ($confirm !== '' ? ' onsubmit="return confirm(' . $e(json_encode($confirm)) . ')"' : '') . '>' . $hid
        . '<input type="hidden" name="ap_action" value="' . $e($action) . '"><input type="hidden" name="id" value="' . (int)$ap['id'] . '">'
        . '<button type="submit" class="ap-btn ' . $e($class) . '">' . $e($label) . '</button></form>';
?>
    <p class="ap-meta">
      <span class="ap-pill <?= $e($ap['status']) ?>"><?= $e(AP_STATES[$ap['status']]) ?></span>
      <span>For <a href="agent.php?id=<?= (int)$ap['intake_id'] ?>"><?= $e($ap['agent_name']) ?></a></span>
      <?php if ((int)$ap['round'] > 1): ?><span>Version <?= (int)$ap['round'] ?></span><?php endif; ?>
      <?php if ($ap['status'] === 'sent'): ?><span>Sent <?= $e(ap_when($ap['sent_at'])) ?><?= $to ? ' to ' . $e(implode(', ', array_map(fn($p) => $p['name'], $to))) : '' ?></span><?php endif; ?>
      <?php if ($so && count($so['people']) > 1): ?><span><?= count($so['people']) - count($so['left']) ?> of <?= count($so['people']) ?> answered</span><?php endif; ?>
      <?php if (in_array($ap['status'], ['approved', 'changes'], true)): ?><span><?= $e(ap_when($ap['decided_at'])) ?></span><?php endif; ?>
    </p>

    <?php // Everyone it was sent to signs off: one line each, with their notes. Approved only when all have approved.
    $can_record = $so && in_array($ap['status'], ['sent', 'changes', 'approved'], true) && ap_can_record($conn);
    if ($so && $so['people']): ?>
    <div class="ap-box">
      <?php foreach ($so['people'] as $p): $a = $p['answer']; $k = $a ? $a['kind'] : 'waiting'; ?>
      <div class="ap-answer <?= $e($k) ?>"><b><?= $e(['approved' => 'Approved', 'changes' => 'Not approved', 'waiting' => 'Waiting'][$k]) ?>: <?= $e($p['name']) ?><?= $a ? ' · ' . $e(ap_when($a['created_at'])) : '' ?></b><?= !$a ? 'No answer yet.' : (trim((string)$a['notes']) !== '' ? $e($a['notes']) : 'No notes.') ?><?= ap_was_recorded($a) ? "\n" . $e($a['detail']) : '' ?></div>
      <?php if ($can_record): // an answer given by phone or email, recorded for them; it replaces any earlier one ?>
      <details class="ap-record"<?= !$a ? ' open' : '' ?>><summary><?= $a ? 'Change this answer' : 'Record an answer' ?></summary>
      <form method="post" action="approvals.php"><?= $hid ?><input type="hidden" name="ap_action" value="record"><input type="hidden" name="id" value="<?= (int)$ap['id'] ?>"><input type="hidden" name="person" value="<?= (int)$p['id'] ?>">
        <textarea name="notes" rows="3" maxlength="4000" placeholder="Notes" aria-label="Notes"></textarea>
        <div><button type="submit" name="say" value="approved" class="ap-btn soft">Mark approved</button>
          <button type="submit" name="say" value="changes" class="ap-btn soft">Mark not approved</button></div></form></details>
      <?php endif; ?>
      <?php endforeach; ?>
      <?php if (in_array($ap['status'], ['approved', 'changes'], true)): ?>
      <div class="ap-go"><?= $post('new_round', $ap['status'] === 'changes' ? 'Upload a new version' : 'Start a new version', $ap['status'] === 'changes' ? '' : 'soft') ?></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($ap['status'] === 'draft'): ?>
    <form method="post" action="approvals.php" enctype="multipart/form-data" class="ap-box">
      <?= $hid ?><input type="hidden" name="ap_action" value="save"><input type="hidden" name="id" value="<?= (int)$ap['id'] ?>">
      <?= $ticks((int)$ap['intake_id'], ap_ticked($ap)) ?>
      <div class="ap-field"><label for="apTitle">Name</label>
        <input type="text" id="apTitle" name="title" maxlength="200" value="<?= $e($ap['title']) ?>" required></div>
      <div class="ap-field"><label for="apNotes">Notes</label>
        <textarea id="apNotes" name="notes" rows="5"><?= $e($ap['notes']) ?></textarea></div>
      <div class="ap-field"><label for="apFiles">Files</label>
        <?php if ($now): ?><ul class="ap-files"><?php foreach ($now as $f) echo $file_row($f, true); ?></ul><?php endif; ?>
        <ul class="ap-picked" id="apPicked" hidden></ul>
        <button type="button" class="ap-btn soft ap-add" id="apAdd" hidden>Add files</button>
        <input type="file" id="apFiles" name="files[]" multiple accept="image/jpeg,image/png,image/gif,application/pdf"></div>
      <div class="ap-go">
        <button type="submit" name="go" value="send" class="ap-btn">Send for Approval</button>
        <button type="submit" name="go" value="save" class="ap-btn soft">Save</button>
        <a class="ap-btn soft" href="<?= $e($see) ?>" target="_blank" rel="noopener">See their page</a>
        <a class="ap-btn soft" href="approvals.php?id=<?= (int)$ap['id'] ?>&amp;email=1" target="_blank" rel="noopener">See the email</a>
      </div>
    </form>
    <div class="ap-go" style="margin:-8px 0 20px">
      <?= $post('test', 'Email me a test') ?>
      <?= $post('delete', 'Delete', 'danger', 'Delete this approval and its files for good?') ?>
    </div>

    <?php else: ?>
    <div class="ap-box">
      <?php if (trim((string)$ap['notes']) !== ''): ?><p class="ap-notes"><?= $e($ap['notes']) ?></p><?php endif; ?>
      <?php if ($now): ?><ul class="ap-files"><?php foreach ($now as $f) echo $file_row($f, false); ?></ul><?php else: ?><p class="ap-empty">No files.</p><?php endif; ?>
      <div class="ap-go">
        <?php if ($ap['status'] === 'sent'): ?>
          <?= $post('remind', 'Send again', '') ?>
          <?= $post('take_back', 'Take back to edit', 'soft', $so && $so['answers'] ? 'Someone has already answered. Taking it back means everyone is asked again when you send it. Take it back?' : '') ?>
        <?php endif; ?>
        <a class="ap-btn soft" href="<?= $e($see) ?>" target="_blank" rel="noopener">See their page</a>
        <a class="ap-btn soft" href="approvals.php?id=<?= (int)$ap['id'] ?>&amp;email=1" target="_blank" rel="noopener">See the email</a>
        <?= $post('delete', 'Delete', 'danger', 'Delete this approval, its files and its history for good?') ?>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($events): ?>
    <div class="ap-box">
      <h2>History</h2>
      <ul class="ap-hist">
        <?php $words = ['sent' => 'sent it for approval', 'reminder' => 'sent it again', 'taken_back' => 'took it back to edit', 'approved' => 'approved it', 'changes' => 'did not approve it'];
        foreach (array_reverse($events) as $ev): $old = ap_round_files($files, (int)$ev['round']); ?>
        <li><b><?= $e($ev['who']) ?></b> <?= $e($words[$ev['kind']] ?? $ev['kind']) ?><?= (int)$ap['round'] > 1 || (int)$ev['round'] > 1 ? ' (version ' . (int)$ev['round'] . ')' : '' ?>
          <small> · <?= $e(ap_when($ev['created_at'])) ?><?= $ev['detail'] !== '' ? ' · ' . $e($ev['detail']) : '' ?></small>
          <?php if (trim((string)$ev['notes']) !== ''): ?><p><?= $e($ev['notes']) ?></p><?php endif; ?>
          <?php if ($ev['kind'] === 'sent' && (int)$ev['round'] < (int)$ap['round'] && $old): ?>
            <p><?php foreach ($old as $i => $f): ?><?= $i ? ', ' : '' ?><a href="creative.php?approval_file=<?= (int)$f['id'] ?>" target="_blank" rel="noopener"><?= $e($f['orig_name'] ?: $f['file']) ?></a><?php endforeach; ?></p>
          <?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>

<?php else: // ── the list ──
    $where = $agent > 0 ? 'WHERE a.intake_id = ' . $agent : '';
    $r = $conn->query("SELECT a.*, i.agent_name, i.entity_type FROM approvals a JOIN marketing_intakes i ON i.id = a.intake_id {$where}
                        ORDER BY COALESCE(a.decided_at, a.sent_at, a.created_at) DESC, a.id DESC LIMIT 500");
    $by = ['changes' => [], 'sent' => [], 'draft' => [], 'approved' => []];
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $a) $by[$a['status']][] = $a;
    $heads = ['changes' => 'Not Approved', 'sent' => 'Waiting', 'draft' => 'Drafts', 'approved' => 'Approved'];   // badges: red, yellow, grey, green
?>
    <form class="tl-agent" method="get" action="approvals.php">
      <label for="apPick">Agent</label>
      <select name="agent" id="apPick" onchange="this.form.submit()">
        <option value="0">Everyone</option>
        <?php foreach ($accts as $a): ?><option value="<?= (int)$a['id'] ?>"<?= (int)$a['id'] === $agent ? ' selected' : '' ?>><?= $e($a['agent_name']) ?></option><?php endforeach; ?>
      </select>
    </form>
    <?php if (!array_filter($by)): ?>
    <div class="ap-box"><p class="ap-empty">Nothing here yet.</p></div>
    <?php endif; ?>
    <?php foreach ($by as $status => $rows): if (!$rows) continue; ?>
    <div class="ap-box">
      <h2 class="ap-head"><span class="ap-pill <?= $e($status) ?>"><?= $e($heads[$status]) ?></span></h2>
      <table class="ap-table">
        <?php foreach ($rows as $a): ?>
        <tr>
          <td><a class="t" href="approvals.php?id=<?= (int)$a['id'] ?>"><?= $e($a['title']) ?></a><?= (int)$a['round'] > 1 ? ' <small>version ' . (int)$a['round'] . '</small>' : '' ?>
            <?php if ($status === 'changes' && trim((string)$a['decision_notes']) !== ''): ?><br><small><?= $e(mb_strimwidth((string)$a['decision_notes'], 0, 140, '…')) ?></small><?php endif; ?></td>
          <td><a href="approvals.php?agent=<?= (int)$a['intake_id'] ?>"><?= $e($a['agent_name']) ?></a></td>
          <td style="text-align:right;white-space:nowrap"><small><?php
            if ($status === 'sent') { $n = ap_signoffs($conn, $a + ['entity_type' => $a['entity_type'] ?? 'agent']); echo 'Sent ' . $e(ap_when($a['sent_at'], 'M j')) . (count($n['people']) > 1 ? ' · ' . (count($n['people']) - count($n['left'])) . ' of ' . count($n['people']) . ' answered' : ''); }
            elseif ($status === 'draft') echo 'Saved ' . $e(ap_when($a['updated_at'], 'M j'));
            else echo $e($a['decided_name']) . ', ' . $e(ap_when($a['decided_at'], 'M j'));
          ?></small></td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>
    <?php endforeach; ?>
<?php endif; ?>
<script>
// Files: each pick ADDS to the ones already chosen (a plain file field replaces them), listed with a remove button.
(function () {
  var input = document.getElementById('apFiles'), list = document.getElementById('apPicked'), add = document.getElementById('apAdd');
  if (!input || !list || typeof DataTransfer === 'undefined') return;   // an old browser keeps the plain field
  input.classList.add('ap-file-hidden');
  add.hidden = false;
  add.addEventListener('click', function () { input.click(); });
  var kept = [];
  function size(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
  function draw() {
    var dt = new DataTransfer();
    kept.forEach(function (f) { dt.items.add(f); });
    input.files = dt.files;
    list.innerHTML = '';
    kept.forEach(function (f, i) {
      var li = document.createElement('li'), name = document.createElement('span'), small = document.createElement('small'), x = document.createElement('button');
      name.textContent = f.name; small.textContent = size(f.size);
      x.type = 'button'; x.textContent = 'Remove'; x.className = 'ap-x';
      x.addEventListener('click', function () { kept.splice(i, 1); draw(); });
      li.appendChild(name); li.appendChild(small); li.appendChild(x); list.appendChild(li);
    });
    list.hidden = kept.length === 0;
    add.textContent = kept.length ? 'Add more files' : 'Add files';
  }
  input.addEventListener('change', function () {
    Array.prototype.forEach.call(input.files, function (f) {
      if (!kept.some(function (k) { return k.name === f.name && k.size === f.size && k.lastModified === f.lastModified; })) kept.push(f);
    });
    draw();
  });
})();
</script>
<?php admin_tool_footer();
