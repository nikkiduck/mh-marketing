<?php
/**
 * inc/feedback_body.php: the Listing Feedback page itself, after
 * inc/feedback_ctl.php: each form as its own block (QR code, link, tally,
 * every response), then the form for a new one. Drawn inside the agent
 * portal's frame (portal/feedback.php) or the admin frame
 * (template_feedback.php); assets/css/feedback.css styles both.
 */
?>
<div class="lfb">
  <?php if ($flash): ?><div class="pt-flash <?= $flash[0] === 'ok' ? 'ok' : 'err' ?>"><?= ph($flash[1]) ?></div><?php endif; ?>

  <?php if ($team): ?>
    <p class="pt-none">A feedback form belongs to one agent. Open a member's portal to make one.</p>
  <?php elseif ($load_err !== ''): ?>
    <div class="pt-flash err"><?= ph($load_err) ?></div>
  <?php else: ?>

  <?php if (!$form['id'] && $form_err === ''): ?>
  <section class="pt-section">
    <h2 class="pt-h2">Existing Forms</h2>
    <?php if (!$forms): ?><p class="pt-none">None yet. Make your first one below.</p>
    <?php else: // one form at a time (Nikki, 2026-12-17: they build up, so not a block for each) ?>
    <select class="lfb-pick" id="lfbPick" aria-label="Existing Forms">
      <option value="">Choose a form</option>
      <?php foreach ($forms as $x): $pn = (int)(((array)$x['tally'])['n'] ?? 0); ?>
      <option value="<?= (int)$x['id'] ?>" <?= (int)$x['id'] === $lfb_open_id ? 'selected' : '' ?>><?= ph(implode(' · ', array_filter([(string)$x['title'], (string)$x['kind_label'], (string)$x['when'], $pn === 1 ? '1 response' : $pn . ' responses', $x['status'] === 'active' ? '' : 'Closed']))) ?></option>
      <?php endforeach; ?>
    </select>
    <?php endif; ?>
    <?php foreach ($forms as $x):
        $on  = $x['status'] === 'active';
        $qr  = lfb_qr_ensure($conn, $ctx, $x);
        $qurl = $qr ? qr_public_url((string)$qr['code']) : '';
        $t   = (array)$x['tally'];
        $n   = (int)($t['n'] ?? 0);
        $lab = (array)$x['labels'];
        $rs  = (array)$x['responses']; ?>
    <div class="pt-card lfb-form" data-form="<?= (int)$x['id'] ?>"<?= (int)$x['id'] === $lfb_open_id ? '' : ' hidden' ?>>
      <div class="lfb-top">
        <div>
          <h3 class="pt-card-h"><?= ph($x['title']) ?></h3>
          <p class="lfb-sub"><?= ph($x['kind_label']) ?><?= $x['when'] !== '' ? ' · ' . ph($x['when']) : '' ?></p>
        </div>
        <span class="lfb-top-r">
          <span class="pt-status <?= $on ? '' : 'off' ?>"><?= $on ? 'Open' : 'Closed' ?></span>
          <a class="pt-btn main lfb-edit" href="<?= ph($lfb_edit((int)$x['id'])) ?>#form">Edit</a>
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
            <a class="pt-btn main" href="<?= ph($lfb_sign((int)$x['id'])) ?>" target="_blank" rel="noopener">Print QR Code Sign</a>
            <a class="pt-btn main" href="<?= ph($lfb_sign((int)$x['id']) . '&paper=1') ?>" target="_blank" rel="noopener">Print Feedback Form</a>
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
          <?php if ($form['listing'] === 'keep'): ?><option value="keep" data-title="<?= ph($form['title']) ?>" data-l="<?= ph($form['lk'] ?? '') ?>" selected><?= ph($form['title']) ?></option>
          <?php elseif ($form['listing'] === ''): ?><option value="" data-title="">Choose a listing</option><?php endif; ?>
          <?php foreach ($choices as $k => $c): ?>
          <option value="<?= ph($k) ?>" data-title="<?= ph($c['title']) ?>" data-l="<?= $c['market'] !== '' ? ph($c['market'] . '|' . $c['listing_key']) : '' ?>" <?= $form['listing'] === $k ? 'selected' : '' ?>><?= ph($c['text']) ?></option>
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

      <div class="lfb-photo" id="lfbPhoto" data-url="<?= ph($lfb_photos) ?>" hidden>
        <p class="lfb-photo-h">Feature photo</p>
        <input type="hidden" name="photo" id="lfbPhotoIn" value="<?= ph($form['photo'] ?? '') ?>">
        <div class="lfb-photo-grid" id="lfbPhotoGrid"></div>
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
  <script>
  (function () {
    var sel = document.getElementById('lfbListing'), box = document.getElementById('lfbPhoto');
    if (!sel || !box) return;
    var grid = document.getElementById('lfbPhotoGrid'), inp = document.getElementById('lfbPhotoIn'), first = true, run = 0;
    function load() {
      var o = sel.options[sel.selectedIndex], l = o ? (o.dataset.l || '') : '', mine = ++run;
      if (!first) inp.value = '';          // another listing: its first photo until one is chosen
      first = false;
      grid.textContent = ''; box.hidden = true;
      if (!l) return;
      var u = box.dataset.url; u += (u.indexOf('?') < 0 ? '?' : '&') + 'listing=' + encodeURIComponent(l);
      fetch(u, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.json() : { photos: [] }; }).then(function (j) {
        if (mine !== run) return;
        var ph = (j.photos || []).filter(function (p) { return !p.own && !p.stock; });
        if (ph.length < 2) return;
        var on = ph.some(function (p) { return p.id === inp.value; }) ? inp.value : ph[0].id;
        ph.forEach(function (p) {
          var b = document.createElement('button'); b.type = 'button'; b.className = 'lfb-photo-t' + (p.id === on ? ' on' : '');
          b.setAttribute('aria-pressed', p.id === on ? 'true' : 'false');
          var im = document.createElement('img'); im.src = p.thumb; im.alt = ''; im.loading = 'lazy'; b.appendChild(im);
          b.addEventListener('click', function () {
            inp.value = p.id;
            grid.querySelectorAll('.lfb-photo-t').forEach(function (x) { x.classList.remove('on'); x.setAttribute('aria-pressed', 'false'); });
            b.classList.add('on'); b.setAttribute('aria-pressed', 'true');
          });
          grid.appendChild(b);
        });
        box.hidden = false;
      }).catch(function () {});
    }
    sel.addEventListener('change', load);
    load();
  })();
  </script>
  <script>
  (function () {
    var pick = document.getElementById('lfbPick');
    if (!pick) return;
    pick.addEventListener('change', function () {
      document.querySelectorAll('.lfb-form[data-form]').forEach(function (c) { c.hidden = c.dataset.form !== pick.value; });
    });
  })();
  </script>
</div>
