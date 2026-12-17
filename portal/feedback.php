<?php
/**
 * portal/feedback.php: Listing Feedback (2026-12-17).
 *
 * An agent picks a listing and an event (broker open, open house, showing)
 * and gets a feedback form on monthaus.com with its own QR code. This page
 * is the list of the agent's forms (QR code, link, tally, every response)
 * and the form for a new one. The website stores the forms and what is sent
 * in and emails each response to the agent (inc/feedback.php, the site's
 * api/feedback.php); the QR code is an ordinary qr.monthaus.com code.
 *
 * SUPER ADMIN ONLY while it is being tried (Nikki, 2026-12-17): lfb_gate().
 * She works in "View as agent" (?preview=), and what she saves belongs to
 * that agent.
 *
 *   GET            the agent's forms, then the form for a new one
 *   GET  ?edit=ID  the form filled with that one
 *   POST action=save | status (active, closed, deleted)
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/feedback.php';

$ctx = portal_context($conn);
lfb_gate();

$slug = (string)($ctx['acct']['slug'] ?? '');
$team = ($ctx['acct']['entity_type'] ?? '') === 'team';
$self = portal_url($ctx, '/portal/feedback.php');
$choices = ($slug !== '' && !$team) ? lfb_listing_choices($conn, $ctx) : [];

// ── POST ────────────────────────────────────────────────────────────────────
$form = null;      // a refused save: the form comes back as typed
$form_err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $by = strtolower((string)($ctx['user']['email'] ?? ''));
    if (!portal_csrf_ok()) {
        $_SESSION['pt_lfb_flash'] = ['err', 'That page had been open too long. Please try again.'];
    } elseif ($ctx['preview'] && !is_super_admin()) {
        $_SESSION['pt_lfb_flash'] = ['err', 'This is a preview: their forms are theirs to change.'];
    } elseif ($slug === '' || $team) {
        $_SESSION['pt_lfb_flash'] = ['err', 'A feedback form belongs to one agent.'];
    } elseif ($action === 'save') {
        $id   = (int)($_POST['id'] ?? 0);
        $pick = (string)($_POST['listing'] ?? '');
        $f = [
            'id' => $id, 'listing' => $pick,
            'kind'  => (string)($_POST['kind'] ?? ''),
            'title' => trim((string)($_POST['title'] ?? '')),
            'city'  => '', 'market' => '', 'listing_key' => '',
            'date'  => trim((string)($_POST['date'] ?? '')),
            'from'  => trim((string)($_POST['from'] ?? '')),
            'to'    => trim((string)($_POST['to'] ?? '')),
        ];
        if (isset($choices[$pick])) {
            $c = $choices[$pick];
            if ($f['title'] === '') $f['title'] = $c['title'];
            $f['city'] = $c['city']; $f['market'] = $c['market']; $f['listing_key'] = $c['listing_key'];
        } elseif ($id > 0 && $pick === 'keep') {
            // The listing the form already has (it may have closed since and left the list)
            $cur = lfb_call(['agent' => $slug]);
            foreach ((array)($cur['forms'] ?? []) as $x) if ((int)$x['id'] === $id) {
                $f['city'] = (string)$x['city']; $f['market'] = (string)$x['market']; $f['listing_key'] = (string)$x['listing_key'];
                if ($f['title'] === '') $f['title'] = (string)$x['title'];
            }
        } else {
            $f['title'] = '';   // no listing chosen: the website answers "Choose the listing."
        }
        $r = lfb_call([], ['action' => 'save', 'agent' => $slug, 'id' => $id, 'kind' => $f['kind'], 'title' => $f['title'], 'city' => $f['city'],
                           'market' => $f['market'], 'listing_key' => $f['listing_key'], 'date' => $f['date'], 'from' => $f['from'], 'to' => $f['to'], 'by' => $by]);
        if (isset($r['error'])) {
            $form = $f;
            $form_err = (string)$r['error'];
        } else {
            lfb_qr_ensure($conn, $ctx, ['code' => (string)$r['code'], 'url' => (string)$r['url'], 'title' => $f['title']]);
            $_SESSION['pt_lfb_flash'] = ['ok', $id ? 'Saved.' : 'Saved. Its QR code is ready.'];
        }
    } elseif ($action === 'status') {
        $to = (string)($_POST['status'] ?? '');
        $r = lfb_call([], ['action' => 'status', 'agent' => $slug, 'id' => (int)($_POST['id'] ?? 0), 'status' => $to]);
        if (!isset($r['error']) && $to === 'deleted' && preg_match('~/([a-z0-9]{12})$~', (string)($r['url'] ?? ''), $m)) lfb_qr_pause($conn, $ctx, $m[1]);
        $_SESSION['pt_lfb_flash'] = isset($r['error']) ? ['err', (string)$r['error']]
            : ['ok', ['active' => 'It is open again.', 'closed' => 'Closed. Its page says the form is closed.', 'deleted' => 'Deleted.'][$to] ?? 'Done.'];
    }
    if ($form === null) { header('Location: ' . $self); exit; }
}

// ── What the page shows ─────────────────────────────────────────────────────
$flash = $_SESSION['pt_lfb_flash'] ?? null;
unset($_SESSION['pt_lfb_flash']);

$forms = []; $load_err = ''; $kinds = ['broker_open' => 'Broker Open', 'open_house' => 'Open House', 'showing' => 'Showing'];
if ($slug !== '' && !$team) {
    $r = lfb_call(['agent' => $slug]);
    if (isset($r['error'])) $load_err = $r['error'] === 'agent not found' ? 'This agent is not on the website yet, so there is no page to put a form on.' : (string)$r['error'];
    else { $forms = (array)($r['forms'] ?? []); if (!empty($r['kinds'])) $kinds = (array)$r['kinds']; }
}
$edit_id = (int)($_GET['edit'] ?? 0);
if ($form === null) {
    $form = ['id' => 0, 'listing' => '', 'kind' => 'broker_open', 'title' => '', 'date' => '', 'from' => '', 'to' => ''];
    foreach ($forms as $x) if ((int)$x['id'] === $edit_id) {
        $k = 'm:' . $x['market'] . ':' . $x['listing_key'];
        $form = ['id' => $edit_id, 'listing' => isset($choices[$k]) ? $k : 'keep', 'kind' => (string)$x['kind'], 'title' => (string)$x['title'],
                 'date' => (string)($x['date'] ?? ''), 'from' => (string)($x['from'] ?? ''), 'to' => (string)($x['to'] ?? '')];
    }
}
$csrf = '<input type="hidden" name="csrf_token" value="' . ph($_SESSION['csrf_token']) . '">';

portal_header($ctx, 'Listing Feedback', 'feedback');
?>
<link rel="stylesheet" href="/assets/css/feedback.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/feedback.css') ?>">

  <h1 class="pt-h1">Listing Feedback</h1>
  <p class="pt-lead">A feedback form for a broker open, an open house or a showing, opened by a QR code at the property.</p>

  <?php if ($flash): ?><div class="pt-flash <?= $flash[0] === 'ok' ? 'ok' : 'err' ?>"><?= ph($flash[1]) ?></div><?php endif; ?>

  <?php if ($team): ?>
    <p class="pt-none">A feedback form belongs to one agent. Open a member's portal to make one.</p>
  <?php elseif ($load_err !== ''): ?>
    <div class="pt-flash err"><?= ph($load_err) ?></div>
  <?php else: ?>

  <?php if (!$form['id'] && $form_err === ''): ?>
  <section class="pt-section">
    <h2 class="pt-h2">Your Forms</h2>
    <?php if (!$forms): ?><p class="pt-none">None yet. Make your first one below.</p><?php endif; ?>
    <?php foreach ($forms as $x):
        $on  = $x['status'] === 'active';
        $qr  = lfb_qr_ensure($conn, $ctx, $x);
        $qurl = $qr ? qr_public_url((string)$qr['code']) : '';
        $t   = (array)$x['tally'];
        $n   = (int)($t['n'] ?? 0);
        $lab = (array)$x['labels'];
        $rs  = (array)$x['responses']; ?>
    <div class="pt-card lfb-form">
      <div class="lfb-top">
        <div>
          <h3 class="pt-card-h"><?= ph($x['title']) ?></h3>
          <p class="lfb-sub"><?= ph($x['kind_label']) ?><?= $x['when'] !== '' ? ' · ' . ph($x['when']) : '' ?></p>
        </div>
        <span class="lfb-top-r">
          <span class="pt-status <?= $on ? '' : 'off' ?>"><?= $on ? 'Open' : 'Closed' ?></span>
          <a class="pt-btn main lfb-edit" href="<?= ph(portal_url($ctx, '/portal/feedback.php', ['edit' => (int)$x['id']])) ?>#form">Edit</a>
        </span>
      </div>

      <dl class="lfb-nums">
        <?php if ($qr): ?><div><dt>Scans</dt><dd><?= number_format((int)$qr['scan_count']) ?></dd></div><?php endif; ?>
        <div><dt>Responses</dt><dd><?= number_format($n) ?></dd></div>
        <div><dt>Impression</dt><dd><?= $t['impression_avg'] !== null ? ph(number_format((float)$t['impression_avg'], 1)) . ' <small>of 5</small>' : '&ndash;' ?></dd></div>
        <?php if (!empty($x['public'])): ?><div><dt>Leads</dt><dd><?= number_format((int)$x['leads']) ?></dd></div><?php endif; ?>
      </dl>
      <?php if ($n): ?>
      <div class="lfb-tally">
        <div><h4>The price is</h4>
          <?php foreach ((array)$lab['price'] as $k => $txt): $c = (int)($t['price'][$k] ?? 0); ?>
          <p><span><?= ph($txt) ?></span><b><?= $c ?></b><i style="width:<?= $n ? round(100 * $c / $n) : 0 ?>%"></i></p>
          <?php endforeach; ?>
        </div>
        <div><h4><?= ph($lab['buyer_q']) ?></h4>
          <?php foreach ((array)$lab['buyer'] as $k => $txt): $c = (int)($t['buyer'][$k] ?? 0); ?>
          <p><span><?= ph($txt) ?></span><b><?= $c ?></b><i style="width:<?= $n ? round(100 * $c / $n) : 0 ?>%"></i></p>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <div class="lfb-share">
        <?php if ($qr): ?>
        <div class="lfb-qr">
          <div class="pt-qr-img" data-qr="<?= ph($qurl) ?>"></div>
          <?php if (!(int)$qr['is_active']): ?><p class="lfb-sub">This code is paused.</p><?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="lfb-share-r">
          <?php if ($qr): ?>
          <div class="lfb-btns">
            <a class="pt-btn main" href="<?= ph(portal_url($ctx, '/portal/feedback_sign.php', ['id' => (int)$x['id']])) ?>" target="_blank" rel="noopener">Print Sign</a>
            <button type="button" class="pt-btn quiet" data-dl="png" data-code="<?= ph($qr['code']) ?>" data-url="<?= ph($qurl) ?>">QR Code PNG</button>
            <button type="button" class="pt-btn quiet" data-dl="svg" data-code="<?= ph($qr['code']) ?>" data-url="<?= ph($qurl) ?>">QR Code SVG</button>
          </div>
          <?php endif; ?>
          <div class="lfb-link">
            <input type="text" readonly value="<?= ph($x['url']) ?>" aria-label="Link" onfocus="this.select()">
            <button type="button" class="pt-btn quiet lfb-copy" data-url="<?= ph($x['url']) ?>">Copy link</button>
            <a class="pt-btn quiet" href="<?= ph($x['url']) ?>" target="_blank" rel="noopener">View form</a>
          </div>
        </div>
      </div>

      <?php if ($rs): ?>
      <details class="lfb-responses" <?= count($rs) <= 3 ? 'open' : '' ?>>
        <summary>Responses <span><?= count($rs) ?></span></summary>
        <?php foreach ($rs as $p): ?>
        <div class="lfb-r">
          <div class="lfb-r-top">
            <p class="lfb-r-name"><?= ph($p['name']) ?><?= $p['brokerage'] !== '' ? ' <small>' . ph($p['brokerage']) . '</small>' : '' ?></p>
            <p class="lfb-r-at"><?= ph(lfb_at($p['at'])) ?></p>
          </div>
          <?php if ($p['email'] !== '' || $p['phone'] !== ''): ?>
          <p class="lfb-r-reach">
            <?php if ($p['email'] !== ''): ?><a href="mailto:<?= ph($p['email']) ?>"><?= ph($p['email']) ?></a><?php endif; ?>
            <?php if ($p['phone'] !== ''): ?><span><?= ph($p['phone']) ?></span><?php endif; ?>
          </p>
          <?php endif; ?>
          <dl class="lfb-r-a">
            <?php if (!empty($x['public']) && $p['has_agent']): ?><div><dt>Working with an agent</dt><dd><?= $p['has_agent'] === 'yes' ? 'Yes' : 'No' ?></dd></div><?php endif; ?>
            <?php if ($p['price']): ?><div><dt>The price is</dt><dd><?= ph($lab['price'][$p['price']] ?? '') ?></dd></div><?php endif; ?>
            <?php if ($p['impression']): ?><div><dt>Impression</dt><dd><?= (int)$p['impression'] ?> of 5</dd></div><?php endif; ?>
            <?php if ($p['buyer']): ?><div><dt><?= ph($lab['buyer_q']) ?></dt><dd><?= ph($lab['buyer'][$p['buyer']] ?? '') ?></dd></div><?php endif; ?>
          </dl>
          <?php if ($p['stood_out'] !== ''): ?><p class="lfb-r-q">What stood out most</p><p class="lfb-r-t"><?= nl2br(ph($p['stood_out']), false) ?></p><?php endif; ?>
          <?php if ($p['pause'] !== ''): ?><p class="lfb-r-q"><?= !empty($x['public']) ? 'What would give them pause' : 'What would give a buyer pause' ?></p><p class="lfb-r-t"><?= nl2br(ph($p['pause']), false) ?></p><?php endif; ?>
        </div>
        <?php endforeach; ?>
      </details>
      <?php endif; ?>

      <div class="pt-actions lfb-acts">
        <form method="post" action="<?= ph($self) ?>">
          <?= $csrf ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
          <input type="hidden" name="status" value="<?= $on ? 'closed' : 'active' ?>">
          <button type="submit" class="pt-btn quiet"><?= $on ? 'Close form' : 'Open again' ?></button>
        </form>
        <form method="post" action="<?= ph($self) ?>" onsubmit="return confirm('Delete this form and its responses from your list? Its QR code will stop working.');">
          <?= $csrf ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
          <input type="hidden" name="status" value="deleted">
          <button type="submit" class="pt-btn quiet">Delete</button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <section class="pt-section" id="form">
    <h2 class="pt-h2"><?= $form['id'] ? 'Edit Form' : 'New Form' ?></h2>
    <?php if ($form_err !== ''): ?><div class="pt-flash err"><?= ph($form_err) ?></div><?php endif; ?>
    <?php if (!$choices && !$form['id']): ?>
      <p class="pt-none">There are no current listings on this account to make a form for.</p>
    <?php else: ?>
    <form method="post" class="pt-form lfb-new" action="<?= ph($self) ?>#form">
      <?= $csrf ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">

      <label>Listing
        <select name="listing" id="lfbListing" required>
          <?php if ($form['listing'] === 'keep'): ?><option value="keep" data-title="<?= ph($form['title']) ?>" selected><?= ph($form['title']) ?></option>
          <?php elseif ($form['listing'] === ''): ?><option value="" data-title="">Choose a listing</option><?php endif; ?>
          <?php foreach ($choices as $k => $c): ?>
          <option value="<?= ph($k) ?>" data-title="<?= ph($c['title']) ?>" <?= $form['listing'] === $k ? 'selected' : '' ?>><?= ph($c['text']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <div class="lfb-pills">
        <?php foreach ($kinds as $k => $txt): ?>
        <label><input type="radio" name="kind" value="<?= ph($k) ?>" <?= $form['kind'] === $k ? 'checked' : '' ?>><span><?= ph($txt) ?></span></label>
        <?php endforeach; ?>
      </div>

      <label>Name on the form
        <input type="text" name="title" id="lfbTitle" maxlength="160" value="<?= ph($form['title']) ?>">
      </label>

      <div class="lfb-when">
        <label>Date
          <input type="date" name="date" value="<?= ph($form['date']) ?>">
        </label>
        <label>From
          <input type="time" name="from" step="900" value="<?= ph($form['from']) ?>">
        </label>
        <label>To
          <input type="time" name="to" step="900" value="<?= ph($form['to']) ?>">
        </label>
      </div>

      <div class="pt-actions">
        <button type="submit" class="pt-btn main"><?= $form['id'] ? 'Save' : 'Create Form' ?></button>
        <?php if ($form['id']): ?><a class="pt-btn quiet" href="<?= ph($self) ?>">Cancel</a><?php endif; ?>
      </div>
    </form>
    <?php endif; ?>
  </section>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js"></script>
  <script src="/assets/js/mh-qr.js?v=<?= (int)@filemtime(__DIR__ . '/../assets/js/mh-qr.js') ?>"></script>
  <script>
  (function () {
    // The form's name follows the listing until the agent types their own
    var sel = document.getElementById('lfbListing'), title = document.getElementById('lfbTitle');
    if (sel && title) {
      var last = (sel.selectedOptions[0] || {}).dataset ? sel.selectedOptions[0].dataset.title : '';
      sel.addEventListener('change', function () {
        var t = sel.selectedOptions[0].dataset.title || '';
        if (title.value === '' || title.value === last) title.value = t;
        last = t;
      });
    }
    // The QR codes: the triangle, as printed (assets/js/mh-qr.js, the same drawing as the QR Codes page)
    var ready = !!(window.qrcode && window.MHQR);
    function markFor(t) { return MHQR.canMark(t) ? 'triangle' : ''; }
    if (ready) document.querySelectorAll('[data-qr]').forEach(function (el) { var t = el.dataset.qr; el.innerHTML = MHQR.svg(t, markFor(t)); });
    function save(blob, name) {
      var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name;
      document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
    }
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-dl]');
      if (b) {
        if (!ready) { alert('The QR code could not be drawn. Check the connection and reload the page.'); return; }
        var t = b.dataset.url, m = markFor(t);
        // Every download is scanned on this page before it is saved; a code that does not read back is never handed over.
        var ok = MHQR.verify(t, m);
        if (ok === false) { alert('This code did not scan back correctly, so it was not downloaded. Please tell the marketing team.'); return; }
        if (ok === null && m) { alert('The scan check did not load. Please reload the page and try again.'); return; }
        var name = 'monthaus-qr-' + b.dataset.code;
        if (b.dataset.dl === 'svg') save(new Blob([MHQR.svg(t, m)], { type: 'image/svg+xml' }), name + '.svg');
        else MHQR.canvas(t, m, Math.max(1, Math.floor(2400 / MHQR.layout(t, m).size))).toBlob(function (blob) { save(blob, name + '.png'); }, 'image/png');
        return;
      }
      var c = e.target.closest('.lfb-copy');
      if (c && navigator.clipboard) navigator.clipboard.writeText(c.dataset.url).then(function () { var o = c.textContent; c.textContent = 'Copied'; setTimeout(function () { c.textContent = o; }, 1400); });
    });
  })();
  </script>
  <?php endif; ?>
<?php
portal_footer();
