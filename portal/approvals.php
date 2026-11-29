<?php
/**
 * portal/approvals.php — creative sent to the agent for approval (Nikki,
 * 2026-11-29). The admin side is approvals.php; the rules are in
 * inc/approvals.php; the tables in sql/approvals_v1.sql.
 *
 *   approvals.php         what is waiting for them, then everything earlier
 *   approvals.php?id=5    one item: the files, the sender's notes, and
 *                         Approved / Not Approved with notes of their own
 *
 * Scope: the portal's scopes (the person and their teams), like Collateral.
 * The item is picked out of the already-scoped list, so an id from the
 * address bar or an email never reaches another account's item. A round
 * that is still the sender's draft is not shown (ap_visible_round()); an
 * admin's ?preview= shows it, marked, so the sender can see the page before
 * sending. Nothing can be answered in a preview.
 *
 * The page names the sender and gives their phone and address: this is the
 * one place agent copy names a person (Nikki: it "needs to come directly
 * from me"). Not Approved needs notes, so the sender knows what to change.
 *
 * Sent to several people of a team, everyone signs off (Nikki, 2026-11-29):
 * each has their own answer and notes, the page lists where everyone
 * stands, and a member it was not sent to sees it without the buttons.
 */
require_once __DIR__ . '/../inc/portal.php';

$ctx = portal_context($conn);
if (!ap_ready($conn)) portal_stop('Not ready yet', 'Approvals are not switched on yet.');

$items = ap_portal_items($conn, $ctx);
$want  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$one   = $want > 0 && isset($items[$want]) ? $items[$want] : null;
$self  = fn(array $q = []) => portal_url($ctx, '/portal/approvals.php', $q);

// ── Their answer ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $flash = null;
    $say = (string)($_POST['decision'] ?? '');
    $notes = mb_substr(trim((string)($_POST['notes'] ?? '')), 0, 4000);
    if (!portal_csrf_ok())            $flash = ['err', 'That page had been open too long. Nothing was sent: please try again.'];
    elseif ($ctx['preview'])          $flash = ['err', 'This is a preview: nothing was sent.'];
    elseif (!$one)                    $flash = ['err', 'That item could not be found.'];
    elseif (!in_array($say, ['approved', 'changes'], true)) $flash = ['err', 'Choose Approved or Not Approved.'];
    elseif ($say === 'changes' && $notes === '') { $flash = ['err', 'Please add a note about what you would like changed, so it can be fixed.']; }
    else {
        $got = ap_decide($conn, $one, $ctx['user'], $say === 'approved', $notes, (int)$ctx['acct']['id']);
        if ($got === 'ok') {
            $from = ap_sender($conn, (int)$one['sent_by'])['first'];
            $left = ap_signoffs($conn, ap_get($conn, (int)$one['id']) ?? $one)['left'];
            $flash = ['ok', $say === 'approved' ? "Thank you. {$from} has been told you approved it." . ($left ? ' Still to answer: ' . implode(', ', $left) . '.' : '')
                                                : "Thank you. {$from} has your notes and will be in touch."];
        } else {
            $flash = ['err', ['answered' => 'You have already answered this.', 'not_asked' => 'This was sent to your teammates for their answer.'][$got] ?? 'This is not open for answers any more.'];
        }
    }
    $_SESSION['pt_ap_flash'] = $flash + [2 => $flash[0] === 'err' ? $notes : ''];
    header('Location: ' . $self($one ? ['id' => (int)$one['id']] : []));
    exit;
}

$flash = $_SESSION['pt_ap_flash'] ?? null; unset($_SESSION['pt_ap_flash']);

/** One file, shown large with its buttons. A GIF is shown as it is (it moves); other pictures as the thumbnail made at upload; a PDF as its first page. */
function portal_ap_figure(array $ctx, array $f): string {
    $src  = ['approval_file' => (int)$f['id']];
    $open = portal_url($ctx, '/portal/asset.php', $src);
    $ext  = strtolower(pathinfo((string)$f['file'], PATHINFO_EXTENSION));
    $pdf  = $ext === 'pdf';
    $name = (string)($f['orig_name'] ?: $f['file']);
    if ($ext === 'gif' || (!$pdf && ($f['thumb'] ?? '') === '')) $img = '<img src="' . ph($open) . '" alt="' . ph($name) . '" loading="lazy">';
    elseif (($f['thumb'] ?? '') !== '')                          $img = '<img src="' . ph(portal_url($ctx, '/portal/asset.php', $src + ['thumb' => 1])) . '" alt="' . ph($name) . '" loading="lazy">';
    else                                                         $img = '<span class="pt-pic large tile"><span>PDF</span></span>';
    return '<figure class="pt-fig"><a href="' . ph($open) . '" target="_blank" rel="noopener" title="' . ($pdf ? 'Open the PDF' : 'Open full size') . '">' . $img . '</a>'
         . '<figcaption><b>' . ph($name) . '</b><span class="pt-row">'
         . '<a class="pt-btn quiet" href="' . ph($open) . '" target="_blank" rel="noopener">' . ($pdf ? 'Open PDF' : 'Open full size') . '</a>'
         . '<a class="pt-btn quiet" href="' . ph(portal_url($ctx, '/portal/asset.php', $src + ['dl' => 1])) . '">Download</a>'
         . '</span></figcaption></figure>';
}

/** The team an item belongs to, '' for the person's own. */
function portal_ap_team(array $ctx, array $ap): string {
    foreach ($ctx['scopes'] as $s) if ($s['team'] && (int)$s['id'] === (int)$ap['intake_id']) return (string)$s['name'];
    return '';
}

if ($want > 0 && !$one) http_response_code(404);
portal_header($ctx, 'Approvals', 'approvals');

if ($want > 0 && !$one):
?>
  <p class="pt-back"><a href="<?= ph($self()) ?>">← All approvals</a></p>
  <h1 class="pt-h1">That item could not be found</h1>
  <p class="pt-lead">It may have been removed. If you expected to see it here, email <a href="mailto:<?= PORTAL_MARKETING_EMAIL ?>"><?= PORTAL_MARKETING_EMAIL ?></a>.</p>

<?php elseif ($one):
    $ap     = $one;
    $vis    = ap_visible_round($ap, $ctx['preview']);
    $draft  = $ap['status'] === 'draft';
    $all    = ap_files($conn, (int)$ap['id']);
    $files  = ap_round_files($all, $vis);
    $events = ap_events($conn, (int)$ap['id']);
    $sender = ap_sender($conn, (int)($ap['sent_by'] ?: $ap['created_by']));
    $team   = portal_ap_team($ctx, $ap);
    // What the agent is looking at: the current round, or (while a new one is being prepared) the last one sent.
    $showing_old = $draft && !$ctx['preview'];
    $notes  = $showing_old ? '' : trim((string)$ap['notes']);
    $state  = $draft && $ctx['preview'] ? 'Draft' : ap_portal_state($ap);
    $tel    = preg_replace('/\D+/', '', $sender['phone']);
    // Who has to sign off and what each has said; $me is this person's own line (null: sent to teammates, not to them).
    $so      = $draft ? ['people' => [], 'answers' => [], 'left' => [], 'declined' => false, 'done' => false] : ap_signoffs($conn, $ap, $events);
    $me      = ap_signoff_of($so, $ap, (int)$ctx['acct']['id']);
    $several = count($so['people']) > 1;
    $open    = in_array($ap['status'], ['sent', 'changes'], true);
    $waiting = $open && $me && !$me['answer'];
    $state   = $draft ? $state : ap_portal_state($ap, (string)($ap['mine'] ?? 'none'));
    $said    = fn(?array $a) => !$a ? 'Waiting' : ($a['kind'] === 'approved' ? 'Approved' : 'Not approved');
?>
  <p class="pt-back"><a href="<?= ph($self()) ?>">← All approvals</a></p>
  <?php if ($draft && $ctx['preview']): ?><p class="pt-note">Draft: not sent yet. Only you see this. This is the page <?= ph($ap['agent_name']) ?> will open from the email.</p><?php endif; ?>
  <?php if ($flash): ?><div class="pt-flash <?= $flash[0] === 'ok' ? 'ok' : 'err' ?>"><?= ph($flash[1]) ?></div><?php endif; ?>
  <h1 class="pt-h1 pt-ap-title"><?= ph($ap['title']) ?></h1>
  <p class="pt-lead" style="margin-bottom:18px">
    <span class="pt-state pt-ap-state <?= ph($ap['status']) ?>"><?= ph($state) ?></span>
    <?php if ($team !== ''): ?><span class="pt-state"><?= ph($team) ?></span><?php endif; ?>
    <?php if ($vis > 1): ?>Version <?= (int)$vis ?> · <?php endif; ?>
    <?php if (ap_when($ap['sent_at']) !== ''): ?>Sent by <?= ph($sender['name']) ?>, <?= ph(ap_when($ap['sent_at'], 'M j, Y')) ?><?php else: ?>From <?= ph($sender['name']) ?><?php endif; ?>
  </p>

  <?php if ($showing_old): ?>
  <p class="pt-note"><?= ph($sender['first']) ?> is working on a new version. You will get an email when it is ready; the version below is the one you saw last.</p>
  <?php endif; ?>

  <?php if ($notes !== ''): ?>
  <div class="pt-card pt-ap-notes">
    <h2 class="pt-card-h">From <?= ph($sender['first']) ?></h2>
    <p><?= nl2br(ph($notes), false) ?></p>
  </div>
  <?php endif; ?>

  <?php if ($files): ?>
  <div class="pt-gallery<?= count($files) === 1 ? ' one' : '' ?>">
    <?php foreach ($files as $f) echo portal_ap_figure($ctx, $f); ?>
  </div>
  <?php endif; ?>

  <?php if ($several): ?>
  <div class="pt-card pt-ap-signoff">
    <h2 class="pt-card-h">Sign-off</h2>
    <p class="pt-card-sub"><?= $ap['status'] === 'approved' ? 'Everyone has approved.' : 'This needs an answer from everyone it was sent to.' ?></p>
    <?php foreach ($so['people'] as $p): $a = $p['answer']; ?>
    <div class="pt-ap-who">
      <b><?= ph($p['name']) ?></b>
      <span class="pt-state pt-ap-state <?= !$a ? 'sent' : ph($a['kind']) ?>"><?= $said($a) ?></span>
      <?php if ($a): ?><small><?= ph(ap_when($a['created_at'])) ?><?= ap_was_recorded($a) ? ' · ' . ph(lcfirst((string)$a['detail'])) : '' ?></small><?php endif; ?>
      <?php if ($a && trim((string)$a['notes']) !== ''): ?><p class="pt-ap-said"><?= nl2br(ph($a['notes']), false) ?></p><?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php if ($ap['status'] === 'changes'): ?><p class="pt-card-sub" style="margin-top:12px"><?= ph($sender['first']) ?> has the notes. Everyone gets an email when the new version is ready.</p><?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($waiting || ($draft && $ctx['preview'])): $dis = $ctx['preview'] ? ' disabled' : ''; ?>
  <form method="post" class="pt-card pt-form pt-ap-answer" action="<?= ph($self()) ?>" id="apAnswer">
    <input type="hidden" name="csrf_token" value="<?= ph($_SESSION['csrf_token'] ?? '') ?>">
    <input type="hidden" name="id" value="<?= (int)$ap['id'] ?>">
    <h2 class="pt-card-h">Your answer</h2>
    <?php if ($ap['status'] === 'changes'): ?><p class="pt-card-sub">Changes have been asked for, so a new version is coming. You can still add your own answer.</p><?php endif; ?>
    <label>Notes <textarea name="notes" id="apNotes" rows="4" maxlength="4000"<?= $dis ?>><?= ph($flash[2] ?? '') ?></textarea></label>
    <p class="pt-help" id="apNeed" hidden>Please add a note about what you would like changed.</p>
    <div class="pt-row">
      <button type="submit" name="decision" value="approved" class="pt-btn main pt-ap-yes"<?= $dis ?>>Approved</button>
      <button type="submit" name="decision" value="changes" class="pt-btn quiet pt-ap-no" id="apNo"<?= $dis ?>>Not Approved</button>
      <?php if ($ctx['preview']): ?><span class="pt-help" style="align-self:center">Preview: the buttons are turned off.</span><?php endif; ?>
    </div>
    <p class="pt-help" style="margin:14px 0 0">Not approved? Say what you would like changed in the notes and <?= ph($sender['first']) ?> will send a new version.</p>
  </form>
  <script>
  // Not Approved needs a note (the server checks too).
  document.getElementById('apNo').addEventListener('click', function (e) {
    var n = document.getElementById('apNotes');
    if (n.value.trim() === '') { e.preventDefault(); document.getElementById('apNeed').hidden = false; n.focus(); }
  });
  </script>

  <?php elseif (!$several && !empty($so['people'][0]['answer'])): $a = $so['people'][0]['answer']; // one person asked: their answer ?>
  <div class="pt-card pt-ap-done <?= ph($a['kind']) ?>">
    <h2 class="pt-card-h"><?= $a['kind'] === 'approved' ? 'Approved' : 'Not approved: changes requested' ?></h2>
    <?php if (ap_was_recorded($a)): ?><p class="pt-card-sub"><?= ph($a['detail']) ?> for <?= ph($a['who']) ?> on <?= ph(ap_when($a['created_at'])) ?>.</p>
    <?php else: ?><p class="pt-card-sub"><?= (int)$a['user_id'] === (int)$ctx['user']['id'] && !$ctx['preview'] ? 'You' : ph($a['who']) ?> answered on <?= ph(ap_when($a['created_at'])) ?>.</p><?php endif; ?>
    <?php if (trim((string)$a['notes']) !== ''): ?><p class="pt-ap-said"><?= nl2br(ph($a['notes']), false) ?></p><?php endif; ?>
    <?php if ($a['kind'] === 'changes'): ?><p class="pt-card-sub" style="margin-top:10px"><?= ph($sender['first']) ?> has your notes. You will get an email when the new version is ready.</p><?php endif; ?>
  </div>
  <?php elseif ($open && !$me && !$several && $so['people']): ?>
  <p class="pt-note">This was sent to <?= ph($so['people'][0]['name']) ?> for an answer.</p>
  <?php endif; ?>

  <div class="pt-card pt-ap-talk">
    <h2 class="pt-card-h">Questions? Talk to <?= ph($sender['first']) ?></h2>
    <p class="pt-card-sub">Questions, concerns, or would you rather talk it through<?= in_array($ap['status'], ['approved', 'changes'], true) ? ', or have you changed your mind' : '' ?>? Call or email <?= ph($sender['first']) ?> any time.</p>
    <span class="pt-row">
      <?php if ($tel !== ''): ?><a class="pt-btn quiet" href="tel:<?= ph($tel) ?>">Call <?= ph($sender['phone']) ?></a><?php endif; ?>
      <?php if ($sender['email'] !== ''): ?><a class="pt-btn quiet" href="mailto:<?= ph($sender['email']) ?>?subject=<?= rawurlencode((string)$ap['title']) ?>">Email <?= ph($sender['email']) ?></a><?php endif; ?>
    </span>
  </div>

  <?php // Earlier versions: what was sent, and what was answered, newest first.
  $rounds = [];
  foreach ($events as $ev) {
      $r = (int)$ev['round'];
      if ($r >= $vis && !$showing_old) continue;
      if ($r > $vis) continue;
      if ($ev['kind'] === 'sent' || $ev['kind'] === 'taken_back') { if ($ev['kind'] === 'sent') $rounds[$r]['sent'] = $ev; $rounds[$r]['answers'] = []; }
      elseif (in_array($ev['kind'], ['approved', 'changes'], true)) $rounds[$r]['answers'][] = $ev;
  }
  krsort($rounds);
  if ($rounds): ?>
  <h2 class="pt-h2 pt-home-h">Earlier versions</h2>
  <div class="pt-lines">
    <?php foreach ($rounds as $r => $evs): $old = $r === $vis ? [] : ap_round_files($all, $r); ?>
    <div class="pt-line">
      <div class="pt-line-h"><b>Version <?= (int)$r ?></b>
        <?php if (!empty($evs['sent'])): ?><small>Sent <?= ph(ap_when($evs['sent']['created_at'], 'M j, Y')) ?></small><?php endif; ?></div>
      <?php if (!empty($evs['sent']) && trim((string)$evs['sent']['notes']) !== ''): ?><p class="pt-ap-old"><span><?= ph($evs['sent']['who']) ?>:</span> <?= nl2br(ph($evs['sent']['notes']), false) ?></p><?php endif; ?>
      <?php if ($old): ?><p class="pt-ap-old"><?php foreach ($old as $i => $f): ?><?= $i ? ' · ' : '' ?><a href="<?= ph(portal_url($ctx, '/portal/asset.php', ['approval_file' => (int)$f['id']])) ?>" target="_blank" rel="noopener"><?= ph($f['orig_name'] ?: $f['file']) ?></a><?php endforeach; ?></p><?php endif; ?>
      <?php foreach ($evs['answers'] ?? [] as $an): ?><p class="pt-ap-old"><span><?= ph($an['who']) ?>, <?= $an['kind'] === 'approved' ? 'approved' : 'not approved' ?>:</span> <?= trim((string)$an['notes']) !== '' ? nl2br(ph($an['notes']), false) : 'No notes.' ?></p><?php endforeach; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

<?php else:
    // The list: the first file of each item's visible round is its picture.
    $pics = [];
    if ($items) {
        $in = implode(',', array_map('intval', array_keys($items)));
        $r = $conn->query("SELECT id, approval_id, round, file, thumb FROM approval_files WHERE approval_id IN ({$in}) ORDER BY approval_id, round, sort_order, id");
        foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $f) {
            $aid = (int)$f['approval_id'];
            if ((int)$f['round'] === ap_visible_round($items[$aid], $ctx['preview'])) $pics[$aid] ??= $f;
        }
    }
    $mine    = fn($a) => $a['status'] === 'sent' && ($a['mine'] ?? '') === 'waiting';   // their own answer is wanted
    $waiting = array_filter($items, $mine);
    $rest    = array_filter($items, fn($a) => !$mine($a));
    $card = function (array $a) use ($ctx, $pics, $self): string {
        $f    = $pics[(int)$a['id']] ?? null;
        $team = portal_ap_team($ctx, $a);
        $when = $a['status'] === 'sent' ? 'Sent ' . ap_when($a['sent_at'], 'M j, Y')
              : (in_array($a['status'], ['approved', 'changes'], true) ? 'Answered ' . ap_when($a['decided_at'], 'M j, Y') : '');
        $state = $a['status'] === 'draft' && $ctx['preview'] && (int)$a['round'] === 1 ? 'Draft' : ap_portal_state($a, (string)($a['mine'] ?? 'none'));
        return '<a class="pt-card pt-item pt-ap-card" href="' . ph($self(['id' => (int)$a['id']])) . '">'
             . ($f ? portal_picture($ctx, ['approval_file' => (int)$f['id']], $f['file'], $f['thumb'], '') : '')
             . '<span class="pt-item-body"><span class="pt-state pt-ap-state ' . ph($a['status']) . '">' . ph($state) . '</span>'
             . '<h2 class="pt-card-h">' . ph($a['title']) . '</h2>'
             . '<p class="pt-card-sub">' . ph(implode(' · ', array_filter([$team, $when]))) . '</p>'
             . '<span class="pt-card-go">' . ($a['status'] === 'sent' && ($a['mine'] ?? '') === 'waiting' ? 'Review and respond ›' : 'See it ›') . '</span></span></a>';
    };
?>
  <?php if ($flash): ?><div class="pt-flash <?= $flash[0] === 'ok' ? 'ok' : 'err' ?>"><?= ph($flash[1]) ?></div><?php endif; ?>
  <h1 class="pt-h1">Approvals</h1>
  <p class="pt-lead">Creative sent to you to look over before it goes out.</p>

  <?php if (!$items): ?>
    <div class="pt-card"><p class="pt-card-sub" style="margin:0">Nothing is waiting for you. When something needs your approval you will get an email, and it will appear here.</p></div>
  <?php else: ?>
    <?php if ($waiting): ?>
    <h2 class="pt-h2">Waiting for you</h2>
    <div class="pt-cards"><?php foreach ($waiting as $a) echo $card($a); ?></div>
    <?php elseif ($rest): ?>
    <p class="pt-note">Nothing is waiting for you right now.</p>
    <?php endif; ?>
    <?php if ($rest): ?>
    <h2 class="pt-h2<?= $waiting ? ' pt-home-h' : '' ?>">Earlier</h2>
    <div class="pt-cards"><?php foreach ($rest as $a) echo $card($a); ?></div>
    <?php endif; ?>
  <?php endif; ?>
<?php endif;
portal_footer();
