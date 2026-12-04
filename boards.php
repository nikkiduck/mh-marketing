<?php
/**
 * boards.php — the MLS boards in the listings feed (Nikki, 2026-12-03: "I'd
 * rather have this be a system I can update from the Marketing Admin").
 * Super admins only.
 *
 * The list lives on the public site (its anyprop_boards.php mh_boards(), kept
 * in its data/boards.json): the website reads it for every listing, and this
 * portal reads it back hourly (inc/boards.php). This page shows that list and
 * saves ONE board at a time to it through the site's api/boards_admin.php
 * (mk_boards_admin()); nothing about a board is stored here.
 *
 *   boards.php     the boards in their order, each with a Change form; on
 *                  top, any board Anyprop sends that is not set up yet, with
 *                  a Set Up form filled from Anyprop's own profile of it
 *
 * POSTs come back here: csrf_token + bd_action = add (osn) | set (slug), with
 * label, name, status, office, area, position, aliases (commas), towns (one
 * per line), disclaimer, closed_disclaimer. The site checks all of it (a town
 * under one board only, no spelling meaning two boards, a live board needs
 * its name and disclaimer) and its message is shown as it comes.
 *
 * A board's key and its Anyprop name are never changed, and no board is
 * removed: one that should rest is set to Pending. The order is the standing
 * of a board when one property is on two: the earlier board's copy is shown,
 * unless the other board has the town.
 *
 * After a board is added its agents join the roster at the next roster sync
 * (hourly at :20), which is also when this portal's own copy of the list is
 * written; the website has the board the moment it is saved.
 */
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/boards.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_role('super_admin');          // calls require_login() itself

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf = (string)$_SESSION['csrf_token'];
$e    = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

/** The form's fields as the site takes them. */
function bd_posted(): array {
    $lines = fn(string $v, string $cut) => array_values(array_filter(array_map('trim', preg_split($cut, $v)), 'strlen'));
    return [
        'label'   => mb_substr(trim((string)($_POST['label'] ?? '')), 0, 40),
        'name'    => mb_substr(trim((string)($_POST['name'] ?? '')), 0, 200),
        'status'  => (string)($_POST['status'] ?? '') === 'pending' ? 'pending' : 'live',
        'office'  => trim((string)($_POST['office'] ?? '')),
        'area'    => trim((string)($_POST['area'] ?? '')),
        'aliases' => $lines((string)($_POST['aliases'] ?? ''), '/[,\r\n]+/'),
        'towns'   => $lines((string)($_POST['towns'] ?? ''), '/[\r\n]+/'),
        'disclaimer'        => trim((string)($_POST['disclaimer'] ?? '')),
        'closed_disclaimer' => trim((string)($_POST['closed_disclaimer'] ?? '')),
    ];
}

// ── Changes ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['bd_action'] ?? '');
    $key    = strtolower(trim((string)($_POST['key'] ?? '')));
    $board  = bd_posted();
    $ok = false; $text = '';
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $text = 'That page had been open too long. Nothing was changed: please try again.';
    } elseif (($action !== 'add' && $action !== 'set') || $key === '') {
        $text = 'Nothing was changed.';
    } else {
        $r = mk_boards_admin([($action === 'add' ? 'osn' : 'slug') => $key, 'board' => $board,
                              'position' => (int)($_POST['position'] ?? 0), 'by' => (string)($_SESSION['user_email'] ?? $_SESSION['email'] ?? '')]);
        $ok   = !empty($r['ok']);
        $text = (string)($r['message'] ?? $r['error'] ?? 'That could not be saved. Nothing was changed.');
        if ($ok && $action === 'add') {
            $text .= ' The website has it now. Its agents join the roster at the next roster sync, within the hour.';
            if (empty($r['logo'])) $text .= ' Anyprop has no logo for it yet.';
        }
    }
    $_SESSION['bd_flash'] = $ok ? ['ok' => true, 'text' => $text]
                                : ['ok' => false, 'text' => $text, 'keep' => ['action' => $action, 'key' => $key, 'position' => (int)($_POST['position'] ?? 0)] + $board];
    header('Location: boards.php'); exit;
}

// ── The page ───────────────────────────────────────────────────────────────
$flash = $_SESSION['bd_flash'] ?? null;
unset($_SESSION['bd_flash']);
$keep = (!empty($flash) && empty($flash['ok'])) ? (array)($flash['keep'] ?? []) : [];

$d       = mk_boards_admin();
$down    = isset($d['error']) || !is_array($d['boards'] ?? null);
$boards  = $down ? [] : $d['boards'];
$waiting = $down ? [] : (array)($d['waiting'] ?? []);
$areas   = $down ? [] : (array)($d['areas'] ?? []);

// The offices a board's agents can default to: the ones accounts already use, and the boards' own.
$offices = [];
$r = $conn->query("SELECT DISTINCT office FROM marketing_intakes WHERE office IS NOT NULL AND office <> '' AND office <> 'other' ORDER BY office");
foreach ($r ? $r->fetch_all(MYSQLI_NUM) : [] as [$o]) $offices[(string)$o] = true;
foreach ($boards as $b) if (!empty($b['office'])) $offices[(string)$b['office']] = true;
ksort($offices);
$office_name = fn(string $o) => ucwords(str_replace('-', ' ', $o));

$hid = '<input type="hidden" name="csrf_token" value="' . $e($csrf) . '">';

/** One board form's fields. $v: the values. $count: how many places the order has. $n keeps the ids apart. */
$fields = function (array $v, int $count, string $n) use ($e, $areas, $offices, $office_name): string {
    $office = (string)($v['office'] ?? ''); $area = (string)($v['area'] ?? '');
    $pos    = max(1, min($count, (int)($v['position'] ?? $count)));
    $closed = (string)($v['closed_disclaimer'] ?? '') !== '' ? (string)$v['closed_disclaimer'] : (string)($v['disclaimer'] ?? '');
    ob_start(); ?>
      <div class="bd-fields">
        <div><label for="bdLabel<?= $e($n) ?>">Short name</label>
          <input type="text" id="bdLabel<?= $e($n) ?>" name="label" maxlength="40" value="<?= $e($v['label'] ?? '') ?>" required autocomplete="off"></div>
        <div class="bd-wide"><label for="bdName<?= $e($n) ?>">Full name</label>
          <input type="text" id="bdName<?= $e($n) ?>" name="name" maxlength="200" value="<?= $e($v['name'] ?? '') ?>" autocomplete="off"></div>
        <div><label for="bdStatus<?= $e($n) ?>">Status</label>
          <select id="bdStatus<?= $e($n) ?>" name="status">
            <option value="live"<?= ($v['status'] ?? 'live') !== 'pending' ? ' selected' : '' ?>>Live</option>
            <option value="pending"<?= ($v['status'] ?? '') === 'pending' ? ' selected' : '' ?>>Pending</option>
          </select></div>
        <div><label for="bdOffice<?= $e($n) ?>">Office</label>
          <select id="bdOffice<?= $e($n) ?>" name="office">
            <option value="">None</option>
            <?php foreach (array_keys($offices + ($office !== '' ? [$office => true] : [])) as $o): ?>
            <option value="<?= $e($o) ?>"<?= $o === $office ? ' selected' : '' ?>><?= $e($office_name($o)) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div><label for="bdArea<?= $e($n) ?>">Area</label>
          <select id="bdArea<?= $e($n) ?>" name="area">
            <option value="">None</option>
            <?php foreach ($areas as $a): ?>
            <option value="<?= $e($a['key']) ?>"<?= $a['key'] === $area ? ' selected' : '' ?>><?= $e($a['area']) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div><label for="bdPos<?= $e($n) ?>">Order</label>
          <select id="bdPos<?= $e($n) ?>" name="position">
            <?php for ($i = 1; $i <= $count; $i++): ?><option value="<?= $i ?>"<?= $i === $pos ? ' selected' : '' ?>><?= $i ?></option><?php endfor; ?>
          </select></div>
        <div class="bd-full"><label for="bdAlias<?= $e($n) ?>">Other spellings</label>
          <input type="text" id="bdAlias<?= $e($n) ?>" name="aliases" value="<?= $e(implode(', ', (array)($v['aliases'] ?? []))) ?>" autocomplete="off" spellcheck="false"></div>
        <div class="bd-full"><label for="bdTowns<?= $e($n) ?>">Towns</label>
          <textarea id="bdTowns<?= $e($n) ?>" name="towns" rows="6" spellcheck="false"><?= $e(implode("\n", array_map('ucwords', (array)($v['towns'] ?? [])))) ?></textarea></div>
        <div class="bd-full"><label for="bdDisc<?= $e($n) ?>">Disclaimer</label>
          <textarea id="bdDisc<?= $e($n) ?>" name="disclaimer" rows="5"><?= $e($v['disclaimer'] ?? '') ?></textarea></div>
        <div class="bd-full"><label for="bdClosed<?= $e($n) ?>">Disclaimer on sold pages</label>
          <textarea id="bdClosed<?= $e($n) ?>" name="closed_disclaimer" rows="5"><?= $e($closed) ?></textarea></div>
      </div>
    <?php return (string)ob_get_clean();
};

/** Anyprop's lower-case name for a board ("telluride mls") in title case, MLS kept in capitals. */
$title = fn(string $s) => preg_replace_callback('/\b(mls|idx|realtors)\b/i', fn($m) => strtoupper($m[0]),
                                                preg_replace_callback('/(?<=\s)(Of|And|The|For)(?=\s)/', fn($m) => strtolower($m[0]), ucwords($s)));

admin_tool_header([
    'title'   => 'MLS Boards',
    'actions' => '<a class="btn btn-outline btn-sm" href="agents.php"><i class="ti ti-users"></i> Agent Roster</a>',
    'active'  => 'roster',
    'css'     => '
    .bd-flash { border-radius:10px; padding:10px 14px; font-size:14px; margin:0 0 16px; background:#e9f3ec; border:1px solid #bfe0c9; color:#1f5a35; }
    .bd-flash.err { background:#fbeaea; border-color:#f0c9c9; color:#8f2424; }
    .bd-box { background:#fff; border:1px solid #dfe3e8; border-radius:14px; padding:18px 20px; margin:0 0 20px; }
    .bd-box.new { border-color:#4a5566; }
    .bd-fields { display:grid; grid-template-columns:repeat(4, 1fr); gap:12px; margin:0 0 14px; }
    .bd-wide { grid-column:span 3; }
    .bd-full { grid-column:1 / -1; }
    @media (max-width:640px) { .bd-fields { grid-template-columns:1fr 1fr; } .bd-wide { grid-column:1 / -1; } }
    .bd-fields label { display:block; font-size:12px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; color:#6b7a8f; margin:0 0 4px; }
    .bd-fields input[type=text], .bd-fields select, .bd-fields textarea { width:100%; font:inherit; font-size:14px; color:#1f242c; border:1px solid #c9d0d9; border-radius:8px; padding:8px 10px; background:#fff; }
    .bd-fields textarea { line-height:1.45; resize:vertical; }
    .bd-fields input:focus, .bd-fields select:focus, .bd-fields textarea:focus { border-color:#4a5566; outline:0; }
    .bd-go { display:flex; gap:10px; align-items:center; }
    .bd-btn { font:inherit; font-size:13px; font-weight:600; color:#fff; background:#4a5566; border:0; border-radius:999px; padding:8px 16px; cursor:pointer; text-decoration:none; }
    .bd-btn:hover { background:#353e4b; color:#fff; }
    .bd-btn.soft { background:#fff; color:#4a5569; border:1px solid #dfe3e8; padding:6px 12px; }
    .bd-btn.soft:hover { border-color:#4a5566; background:#fff; color:#4a5569; }
    .bd-list { list-style:none; margin:0; padding:0; }
    .bd-row { padding:16px 0; border-top:1px solid #e6e9ee; }
    .bd-row:first-child { border-top:0; padding-top:0; }
    .bd-row:last-child { padding-bottom:0; }
    .bd-head { display:flex; align-items:center; gap:14px; }
    .bd-logo { flex:0 0 72px; height:40px; display:flex; align-items:center; justify-content:center; }
    .bd-logo img { max-width:72px; max-height:40px; }
    .bd-t { font-size:16px; font-weight:600; color:#1f242c; margin:0 0 2px; }
    .bd-t small { font-size:11px; font-weight:700; letter-spacing:.04em; background:#6b7a8f; color:#fff; border-radius:4px; padding:2px 6px; margin-left:6px; vertical-align:2px; }
    .bd-t small.live { background:#2f7d4f; }
    .bd-m { font-size:14px; color:#434b57; margin:0; }
    .bd-row details, .bd-box.new details { margin-top:10px; }
    .bd-row details > summary, .bd-box.new details > summary { display:inline-block; list-style:none; cursor:pointer; }
    .bd-row details > summary::-webkit-details-marker, .bd-box.new details > summary::-webkit-details-marker { display:none; }
    details[open] > summary.bd-btn { margin-bottom:12px; }
    .bd-row details form, .bd-box.new details form { background:#f6f7f9; border:1px solid #e6e9ee; border-radius:10px; padding:14px; }
    ',
]);
?>
    <?php if ($flash): ?><p class="bd-flash<?= $flash['ok'] ? '' : ' err' ?>"><?= $e($flash['text']) ?></p><?php endif; ?>
    <?php if ($down): ?>
    <p class="bd-flash err"><?= $e($d['error'] ?? 'The website did not send its board list.') ?></p>
    <?php else: ?>
    <?php if (str_starts_with((string)($d['state'] ?? ''), 'bad')): ?>
    <p class="bd-flash err">The website cannot read its saved board list, so it is using the list it was built with and nothing can be saved here.</p>
    <?php endif; ?>

    <?php // A board Anyprop sends that is not set up: one box each, its form filled from Anyprop's profile.
    $count = count($boards);
    $first_wide = $count + 1;   // a new board goes in front of the first board with no towns of its own (CREN), else last
    foreach ($boards as $b) if (!$b['towns']) { $first_wide = (int)$b['position']; break; }
    foreach ($waiting as $w):
        $open = $keep && ($keep['action'] ?? '') === 'add' && ($keep['key'] ?? '') === $w['osn'];
        $p    = (array)($w['profile'] ?? []);
        $v    = $open ? $keep : ['label' => ucwords(str_replace('_', ' ', (string)$w['osn'])), 'name' => $title((string)($p['name'] ?? '')), 'status' => 'live',
                                 'position' => $first_wide, 'disclaimer' => (string)($p['disclaimer'] ?? ''), 'closed_disclaimer' => (string)($p['closed_disclaimer'] ?? '')]; ?>
    <div class="bd-box new">
      <p class="bd-t"><?= $e($w['osn']) ?> is in the Anyprop feed and is not set up</p>
      <p class="bd-m"><?= number_format((int)$w['listings']) ?> listings</p>
      <details<?= $open ? ' open' : '' ?>><summary class="bd-btn">Set Up</summary>
        <form method="post" action="boards.php"><?= $hid ?><input type="hidden" name="bd_action" value="add"><input type="hidden" name="key" value="<?= $e($w['osn']) ?>">
          <?= $fields($v, $count + 1, 'New' . $w['slug']) ?>
          <div class="bd-go"><button type="submit" class="bd-btn">Add Board</button></div>
        </form>
      </details>
    </div>
    <?php endforeach; ?>

    <div class="bd-box">
      <ul class="bd-list">
        <?php foreach ($boards as $b):
            $open = $keep && ($keep['action'] ?? '') === 'set' && ($keep['key'] ?? '') === $b['slug'];
            $v    = $open ? $keep : $b; ?>
        <li class="bd-row">
          <div class="bd-head">
            <div class="bd-logo"><?php if ($b['logo'] !== ''): ?><img src="<?= $e($b['logo']) ?>" alt=""><?php endif; ?></div>
            <div>
              <p class="bd-t"><?= $e($b['label']) ?><small class="<?= $b['status'] === 'live' ? 'live' : '' ?>"><?= $b['status'] === 'live' ? 'LIVE' : 'PENDING' ?></small></p>
              <p class="bd-m"><?= $e($b['name']) ?> · <?= $e($b['osn']) ?> · <?= number_format((int)$b['listings']) ?> listings · <?= (int)$b['agents'] ?> agent ids</p>
            </div>
          </div>
          <details<?= $open ? ' open' : '' ?>><summary class="bd-btn soft">Change</summary>
            <form method="post" action="boards.php"><?= $hid ?><input type="hidden" name="bd_action" value="set"><input type="hidden" name="key" value="<?= $e($b['slug']) ?>">
              <?= $fields($v, $count, $b['slug']) ?>
              <div class="bd-go"><button type="submit" class="bd-btn">Save</button></div>
            </form>
          </details>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
<?php admin_tool_footer();
