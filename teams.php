<?php
/**
 * teams.php — the team accounts (Nikki, 2026-11-29: "Add Team button, Select
 * Brokers, functions like Weber Boxer Group"). Admin only.
 *
 * A team is a marketing_intakes row with entity_type = 'team' and its people
 * in team_members (sql/agent_roster_v2_teams.sql). Until this page Weber
 * Boxer Group was the only one, made by cron/split_team.php. Everything that
 * already works for it works for a team added here, because it all reads
 * those two tables: Approvals' "Email to" ticks (inc/approvals.php
 * ap_people()), the team's section on each member's portal (inc/portal.php
 * portal_context()), the roster's Team tag, billing, QR codes.
 *
 *   teams.php            the teams, each with a Change form; Add Team on top
 *
 * POSTs come back here: csrf_token + tm_action = add | set, with name,
 * initials, page, members[] (account ids) and order (the ids in the order
 * they were ticked: that is team_members.sort_order, the order Approvals,
 * the portal and the listings page list them in).
 *
 * page is the team's listings page on the public site,
 * monthaus.com/{page}-listings (inc/team_pages.php keeps it; the roster feed
 * sends it as `teams`; the site draws the page). Add Team fills the box from
 * the name as it is typed; blank = no page. The site has the page after its
 * next agent sync (the roster's Sync to Website, or hourly at :30).
 *
 * Not here: a team's MLS id (an alias identity on each credited member,
 * agent.php), and removing a team (its campaigns and billing hang off the
 * row).
 */
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/schema.php';
require_once __DIR__ . '/inc/team_pages.php';     // the team's listings page on the site: tp_all(), tp_set()
require_once __DIR__ . '/inc/qr.php';             // qr_site_team_of(): the page the site already has for these members
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_role('admin');          // calls require_login() itself

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf  = (string)$_SESSION['csrf_token'];
$e     = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$uid   = (int)($_SESSION['user_id'] ?? 0);
$ready = mk_column_exists($conn, 'marketing_intakes', 'entity_type') && mk_table_exists($conn, 'team_members');

/** The brokers a team can have: active agents, never staff or another team. [id => name], by name. */
function tm_brokers(mysqli $conn): array {
    $r = $conn->query("SELECT id, agent_name FROM marketing_intakes
                        WHERE entity_type = 'agent' AND is_active = 1 AND status <> 'archived' AND TRIM(agent_name) <> ''
                        ORDER BY agent_name, id");
    $out = [];
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $a) $out[(int)$a['id']] = (string)$a['agent_name'];
    return $out;
}

/** The teams, by name: [ ['id', 'name', 'initials', 'members' => [id => name] in their order] ]. */
function tm_teams(mysqli $conn): array {
    $r = $conn->query("SELECT id, agent_name, initials FROM marketing_intakes
                        WHERE entity_type = 'team' AND is_active = 1 AND status <> 'archived' ORDER BY agent_name, id");
    $out = [];
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $t) {
        $out[(int)$t['id']] = ['id' => (int)$t['id'], 'name' => (string)$t['agent_name'], 'initials' => trim((string)($t['initials'] ?? '')), 'members' => []];
    }
    if ($out) {
        $r = $conn->query("SELECT tm.team_id, m.id, m.agent_name FROM team_members tm JOIN marketing_intakes m ON m.id = tm.member_id
                            WHERE tm.team_id IN (" . implode(',', array_keys($out)) . ") ORDER BY tm.team_id, tm.sort_order, m.agent_name");
        foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $m) $out[(int)$m['team_id']]['members'][(int)$m['id']] = (string)$m['agent_name'];
    }
    return array_values($out);
}

/** The ticked brokers from the form, in the order they were ticked, kept to $allowed. */
function tm_posted_members(array $allowed): array {
    $ticked = array_values(array_unique(array_map('intval', (array)($_POST['members'] ?? []))));
    $order  = array_map('intval', array_filter(explode(',', (string)($_POST['order'] ?? '')), 'strlen'));
    $out = [];
    foreach (array_merge($order, $ticked) as $id) {
        if (in_array($id, $ticked, true) && isset($allowed[$id]) && !in_array($id, $out, true)) $out[] = $id;
    }
    return $out;
}

// ── Changes ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $err = ''; $done = '';
    $action = (string)($_POST['tm_action'] ?? '');
    $id     = (int)($_POST['id'] ?? 0);
    $name   = mb_substr(trim(preg_replace('/\s+/', ' ', (string)($_POST['name'] ?? ''))), 0, 150);
    $short  = mb_substr(trim((string)($_POST['initials'] ?? '')), 0, 4);
    $page   = strtolower(trim((string)($_POST['page'] ?? '')));
    $page   = (string)preg_replace('~^(https?://)?(www\.)?monthaus\.com/~', '', $page);   // a pasted address
    $page   = (string)preg_replace('~-listings/?$~', '', trim($page, '/'));

    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $err = 'That page had been open too long. Nothing was changed: please try again.';
    } elseif (!$ready) {
        $err = 'sql/agent_roster_v2_teams.sql has not been run yet.';
    } elseif ($action !== 'add' && $action !== 'set') {
        $err = 'Nothing was changed.';
    } else {
        $brokers = tm_brokers($conn);
        $team = null;
        if ($action === 'set') {
            foreach (tm_teams($conn) as $t) if ($t['id'] === $id) $team = $t;
            // A member who has since gone inactive stays tickable on their own team.
            if ($team) $brokers += $team['members'];
        }
        $members = tm_posted_members($brokers);

        // The name must be nobody else's: an agent, staff or another team.
        $st = $conn->prepare("SELECT COUNT(*) FROM marketing_intakes WHERE LOWER(TRIM(agent_name)) = LOWER(?) AND status <> 'archived' AND id <> ?");
        $st->bind_param('si', $name, $id);
        $st->execute();
        $taken = (int)$st->get_result()->fetch_row()[0];
        $st->close();

        if ($action === 'set' && !$team)  $err = 'That team was not found.';
        elseif ($name === '')             $err = 'Give the team a name.';
        elseif ($taken)                   $err = 'There is already an account named ' . $name . '.';
        elseif (count($members) < 2)      $err = 'Tick at least two brokers.';
        elseif (($why = tp_problem($conn, $id, $page)) !== '') $err = $why;
        else {
            try {
                $conn->begin_transaction();
                $ini = $short !== '' ? $short : null;
                if ($action === 'add') {
                    $st = $conn->prepare("INSERT INTO marketing_intakes (agent_name, entity_type, initials, intake_date, status, is_active, created_by)
                                          VALUES (?, 'team', ?, CURDATE(), 'active', 1, ?)");
                    $st->bind_param('ssi', $name, $ini, $uid);
                    $st->execute();
                    $id = (int)$conn->insert_id;
                    $st->close();
                } else {
                    $st = $conn->prepare("UPDATE marketing_intakes SET agent_name = ?, initials = ? WHERE id = ? AND entity_type = 'team'");
                    $st->bind_param('ssi', $name, $ini, $id);
                    $st->execute();
                    $st->close();
                    $conn->query("DELETE FROM team_members WHERE team_id = {$id} AND member_id NOT IN (" . implode(',', $members) . ")");
                }
                $st = $conn->prepare("INSERT INTO team_members (team_id, member_id, sort_order) VALUES (?, ?, ?)
                                      ON DUPLICATE KEY UPDATE sort_order = VALUES(sort_order)");
                foreach ($members as $i => $mid) { $st->bind_param('iii', $id, $mid, $i); $st->execute(); }
                $st->close();
                $conn->commit();
                $done = $action === 'add' ? $name . ' was added.' : $name . ' was saved.';
                $had  = tp_all()[$id] ?? '';
                if ($page !== $had && !tp_set($id, $page)) $done .= ' Its listings page could not be saved: try Change again.';
                elseif ($page !== '') $done .= ' Its listings page, monthaus.com/' . $page . '-listings, follows the website\'s next agent sync: Sync to Website on the roster, or by itself within the hour.';
            } catch (Throwable $ex) {
                $conn->rollback();
                error_log('teams.php: ' . $ex->getMessage());
                $err = 'That could not be saved. Nothing was changed.';
            }
        }
    }
    $_SESSION['tm_flash'] = $err !== '' ? ['ok' => false, 'text' => $err, 'keep' => ['id' => $action === 'set' ? $id : 0, 'name' => $name, 'initials' => $short, 'page' => $page,
                                                                                         'members' => array_map('intval', (array)($_POST['members'] ?? [])), 'order' => (string)($_POST['order'] ?? '')]]
                                        : ['ok' => true, 'text' => $done];
    header('Location: teams.php'); exit;
}

// ── The page ───────────────────────────────────────────────────────────────
$flash = $_SESSION['tm_flash'] ?? null;
unset($_SESSION['tm_flash']);
$keep    = (!empty($flash) && empty($flash['ok'])) ? (array)($flash['keep'] ?? []) : [];
$brokers = $ready ? tm_brokers($conn) : [];
$teams   = $ready ? tm_teams($conn) : [];
$hid     = '<input type="hidden" name="csrf_token" value="' . $e($csrf) . '">';
$pages   = $ready ? tp_all() : [];
// A team with no page saved here whose members the site already has a page for (Weber Boxer Group's,
// from the site's own list): the box shows that page, and Save keeps it here.
if ($ready && $teams) {
    $ids = [];
    foreach ($teams as $t) foreach ($t['members'] as $mid => $_) $ids[$mid] = true;
    $slug_of = [];
    if ($ids) {
        $r = $conn->query("SELECT id, slug FROM marketing_intakes WHERE slug <> '' AND id IN (" . implode(',', array_map('intval', array_keys($ids))) . ")");
        foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $row) $slug_of[(int)$row['id']] = (string)$row['slug'];
    }
    foreach ($teams as $t) {
        if (isset($pages[$t['id']])) continue;
        $site = qr_site_team_of(array_values(array_intersect_key($slug_of, $t['members'])));
        if ($site && !in_array($site['key'], $pages, true)) $pages[$t['id']] = $site['key'];
    }
}

/** One team form's fields. $v: name, initials, members (ids, in order). $list: the brokers offered. $n keeps the ids apart. */
$fields = function (array $v, array $list, string $n) use ($e): string {
    $picked = array_values(array_map('intval', (array)($v['members'] ?? [])));
    ob_start(); ?>
      <div class="tm-fields">
        <div><label for="tmName<?= $e($n) ?>">Team name</label>
          <input type="text" id="tmName<?= $e($n) ?>" name="name" maxlength="150" value="<?= $e($v['name'] ?? '') ?>" required autocomplete="off"></div>
        <div class="tm-short"><label for="tmShort<?= $e($n) ?>">Short name</label>
          <input type="text" id="tmShort<?= $e($n) ?>" name="initials" maxlength="4" value="<?= $e($v['initials'] ?? '') ?>" autocomplete="off"></div>
        <div class="tm-page"><label for="tmPage<?= $e($n) ?>">Listings page</label>
          <div class="tm-url"><span>monthaus.com/</span><input type="text" id="tmPage<?= $e($n) ?>" name="page" maxlength="59" value="<?= $e($v['page'] ?? '') ?>" autocomplete="off" spellcheck="false"><span>-listings</span></div></div>
      </div>
      <label class="tm-label">Brokers</label>
      <div class="tm-ticks">
        <?php foreach ($list as $bid => $bname): $at = array_search((int)$bid, $picked, true); ?>
        <label class="tm-tick"><input type="checkbox" name="members[]" value="<?= (int)$bid ?>"<?= $at !== false ? ' checked' : '' ?>>
          <span><?= $e($bname) ?></span><b class="tm-num"><?= $at !== false ? $at + 1 : '' ?></b></label>
        <?php endforeach; ?>
      </div>
      <input type="hidden" name="order" value="<?= $e(implode(',', $picked)) ?>">
    <?php return (string)ob_get_clean();
};

admin_tool_header([
    'title'   => 'Teams',
    'actions' => '<a class="btn btn-outline btn-sm" href="agents.php"><i class="ti ti-users"></i> Agent Roster</a>'
               . ($ready ? '<button type="button" class="btn btn-primary" id="tmAddBtn"><i class="ti ti-plus"></i> Add Team</button>' : ''),
    'active'  => 'roster',
    'css'     => '
    .tm-flash { border-radius:10px; padding:10px 14px; font-size:14px; margin:0 0 16px; background:#e9f3ec; border:1px solid #bfe0c9; color:#1f5a35; }
    .tm-flash.err { background:#fbeaea; border-color:#f0c9c9; color:#8f2424; }
    .tm-box { background:#fff; border:1px solid #dfe3e8; border-radius:14px; padding:18px 20px; margin:0 0 20px; }
    .tm-box h2 { font-family:"Cormorant Garamond",Georgia,serif; font-weight:500; font-size:24px; margin:0 0 12px; color:#1f242c; }
    .tm-fields { display:grid; grid-template-columns:1fr 130px; gap:12px; margin:0 0 14px; }
    .tm-fields label, .tm-label { display:block; font-size:12px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; color:#6b7a8f; margin:0 0 4px; }
    .tm-fields input[type=text] { width:100%; font:inherit; font-size:14px; color:#1f242c; border:1px solid #c9d0d9; border-radius:8px; padding:8px 10px; background:#fff; }
    .tm-fields input:focus { border-color:#4a5566; outline:0; }
    .tm-page { grid-column:1 / -1; }
    .tm-url { display:flex; align-items:center; gap:4px; font-size:14px; color:#6b7a8f; }
    .tm-url input[type=text] { max-width:280px; }
    .tm-m a { color:#4a5569; }
    .tm-ticks { display:grid; grid-template-columns:1fr 1fr; gap:6px 14px; }
    @media (min-width:720px) { .tm-ticks { grid-template-columns:1fr 1fr 1fr; } }
    @media (min-width:980px) { .tm-ticks { grid-template-columns:1fr 1fr 1fr 1fr; } }
    .tm-tick { display:flex; align-items:center; gap:8px; margin:0; padding:6px 10px; border:1px solid #e6e9ee; border-radius:8px; font-size:14px; color:#1f242c; cursor:pointer; background:#fff; }
    .tm-tick:has(input:checked) { border-color:#4a5566; background:#f6f7f9; }
    .tm-tick input { accent-color:#4a5566; margin:0; }
    .tm-tick span { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .tm-num { font-size:11px; font-weight:700; color:#fff; background:#4a5566; border-radius:999px; min-width:18px; height:18px; line-height:18px; text-align:center; }
    .tm-num:empty { display:none; }
    .tm-go { margin-top:16px; display:flex; gap:10px; align-items:center; }
    .tm-btn { font:inherit; font-size:13px; font-weight:600; color:#fff; background:#4a5566; border:0; border-radius:999px; padding:8px 16px; cursor:pointer; text-decoration:none; }
    .tm-btn:hover { background:#353e4b; color:#fff; }
    .tm-btn.soft { background:#fff; color:#4a5569; border:1px solid #dfe3e8; padding:6px 12px; }
    .tm-btn.soft:hover { border-color:#4a5566; background:#fff; color:#4a5569; }
    .tm-list { list-style:none; margin:0; padding:0; }
    .tm-row { padding:16px 0; border-top:1px solid #e6e9ee; }
    .tm-row:first-child { border-top:0; padding-top:0; }
    .tm-row:last-child { padding-bottom:0; }
    .tm-t { font-size:16px; font-weight:600; color:#1f242c; margin:0 0 2px; }
    .tm-t small { font-size:11px; font-weight:700; letter-spacing:.04em; background:#111; color:#fff; border-radius:4px; padding:2px 6px; margin-left:6px; vertical-align:2px; }
    .tm-m { font-size:14px; color:#434b57; margin:0 0 10px; }
    .tm-tools { display:flex; gap:6px; flex-wrap:wrap; align-items:flex-start; }
    .tm-tools details[open] { flex-basis:100%; order:9; }
    .tm-tools details > summary { display:inline-block; list-style:none; cursor:pointer; }
    .tm-tools details > summary::-webkit-details-marker { display:none; }
    .tm-tools details[open] > summary { margin-bottom:12px; }
    .tm-tools details form { background:#f6f7f9; border:1px solid #e6e9ee; border-radius:10px; padding:14px; }
    .tm-empty { font-size:14px; color:#6b7a8f; margin:0; }
    ',
]);
?>
    <?php if ($flash): ?><p class="tm-flash<?= $flash['ok'] ? '' : ' err' ?>"><?= $e($flash['text']) ?></p><?php endif; ?>
    <?php if (!$ready): ?><p class="tm-flash err">sql/agent_roster_v2_teams.sql has not been run yet.</p><?php else: ?>

    <?php $adding = $keep && empty($keep['id']); ?>
    <form method="post" action="teams.php" class="tm-box" id="tmAdd"<?= $adding ? '' : ' hidden' ?>>
      <?= $hid ?><input type="hidden" name="tm_action" value="add">
      <h2>Add Team</h2>
      <?= $fields($adding ? $keep : [], $brokers, 'New') ?>
      <div class="tm-go"><button type="submit" class="tm-btn">Add Team</button>
        <button type="button" class="tm-btn soft" id="tmAddCancel">Cancel</button></div>
    </form>

    <div class="tm-box">
      <?php if (!$teams): ?>
      <p class="tm-empty">No teams yet.</p>
      <?php else: ?>
      <ul class="tm-list">
        <?php foreach ($teams as $t):
            $open = $keep && (int)($keep['id'] ?? 0) === $t['id'];
            $page = $pages[$t['id']] ?? '';
            $v    = $open ? $keep : ['name' => $t['name'], 'initials' => $t['initials'], 'page' => $page, 'members' => array_keys($t['members'])];
            if ($open) {   // the ticks as they were sent, in the order sent
                $ord = array_map('intval', array_filter(explode(',', (string)($keep['order'] ?? '')), 'strlen'));
                $v['members'] = array_values(array_unique(array_merge(array_values(array_intersect($ord, $keep['members'])), $keep['members'])));
            } ?>
        <li class="tm-row">
          <p class="tm-t"><?= $e($t['name']) ?><?php if ($t['initials'] !== ''): ?><small><?= $e($t['initials']) ?></small><?php endif; ?></p>
          <p class="tm-m"><?= $t['members'] ? $e(implode(', ', $t['members'])) : 'No brokers yet' ?><?php if ($page !== ''): ?>
            · <a href="<?= $e(qr_listings_url($page)) ?>" target="_blank" rel="noopener">monthaus.com/<?= $e($page) ?>-listings</a><?php endif; ?></p>
          <div class="tm-tools">
            <details<?= $open ? ' open' : '' ?>><summary class="tm-btn soft">Change</summary>
              <form method="post" action="teams.php"><?= $hid ?><input type="hidden" name="tm_action" value="set"><input type="hidden" name="id" value="<?= $t['id'] ?>">
                <?= $fields($v, $brokers + $t['members'], (string)$t['id']) ?>
                <div class="tm-go"><button type="submit" class="tm-btn">Save</button></div>
              </form>
            </details>
            <a class="tm-btn soft" href="agent.php?id=<?= $t['id'] ?>">Open account</a>
            <a class="tm-btn soft" href="approvals.php?new=1&amp;agent=<?= $t['id'] ?>">Send for approval</a>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>

    <script>
    (function () {
      // Add Team opens the form; Cancel shuts it.
      var add = document.getElementById('tmAdd'), btn = document.getElementById('tmAddBtn'), no = document.getElementById('tmAddCancel');
      if (add && btn) btn.addEventListener('click', function () { add.hidden = false; add.querySelector('input[name=name]').focus(); });
      if (add && no)  no.addEventListener('click', function () { add.hidden = true; });

      // Add Team: the listings page follows the name as it is typed, until the box is typed in itself.
      if (add) {
        var nm = add.querySelector('input[name=name]'), pg = add.querySelector('input[name=page]'), own = pg.value !== '';
        pg.addEventListener('input', function () { own = true; });
        nm.addEventListener('input', function () {
          if (!own) pg.value = nm.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 59);
        });
      }

      // The brokers keep the order they were ticked in: the number beside each
      // name, and the hidden "order" field the page saves.
      document.addEventListener('change', function (ev) {
        var box = ev.target;
        if (!box.matches || !box.matches('.tm-ticks input[type=checkbox]')) return;
        var form = box.form, field = form.querySelector('input[name=order]');
        var ids = field.value ? field.value.split(',') : [];
        ids = ids.filter(function (i) { return i !== box.value; });
        if (box.checked) ids.push(box.value);
        field.value = ids.join(',');
        form.querySelectorAll('.tm-ticks input[type=checkbox]').forEach(function (b) {
          var at = ids.indexOf(b.value);
          b.parentNode.querySelector('.tm-num').textContent = at < 0 ? '' : String(at + 1);
        });
      });
    })();
    </script>
    <?php endif; ?>
<?php admin_tool_footer();
