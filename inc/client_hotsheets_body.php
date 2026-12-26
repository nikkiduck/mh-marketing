<?php
/**
 * inc/client_hotsheets_body.php: a Client Hot Sheets page's body, after
 * inc/client_hotsheets_ctl.php: the flash, the agent's sheets with their
 * recipients (a list: one row each, opened on a click; Nikki, 2026-12-25),
 * and the form with its live preview. $chs_admin is true on the
 * admin page (template_hotsheets.php).
 */
?>
  <?php if ($flash): ?><div class="pt-flash <?= $flash[0] === 'ok' ? 'ok' : 'err' ?>"><?= ph($flash[1]) ?></div><?php endif; ?>

  <?php if ($team): ?>
    <p class="pt-none">A Hot Sheet belongs to one agent. Open a member's portal to make one.</p>
  <?php elseif ($load_err !== ''): ?>
    <div class="pt-flash err"><?= ph($load_err) ?></div>
  <?php else: ?>

  <?php if (!$form['id'] && $form_err === ''): ?>
  <section class="pt-section">
    <div class="chs-head">
      <h2 class="pt-h2"><?= !empty($chs_admin) ? 'Hot Sheets' : 'Your Hot Sheets' ?></h2>
      <a class="pt-btn main chs-new" href="#form">Create New</a>
    </div>
    <?php if (!$sheets): ?><p class="pt-none">None yet.</p><?php else: ?>
    <div class="chs-cols" aria-hidden="true"><span>Name</span><span>Properties</span><span>Recipients</span><span>Visits</span><span>Status</span><span></span></div>
    <?php endif; ?>
    <?php foreach ($sheets as $s): $on = $s['status'] === 'active';
        $n_rcpt = count(array_filter((array)($s['recipients'] ?? []), fn($p) => ($p['status'] ?? '') === 'active')); ?>
    <details class="pt-card chs-sheet" <?= (int)$s['id'] === $chs_open_id ? 'open' : '' ?>>
      <summary class="chs-row">
        <span class="chs-row-n"><?= ph($s['name']) ?></span>
        <span class="chs-row-v" data-l="Properties"><?= $s['matches'] === null ? '&ndash;' : number_format((int)$s['matches']) ?></span>
        <span class="chs-row-v" data-l="Recipients"><?= $email_ready ? number_format($n_rcpt) : '&ndash;' ?></span>
        <span class="chs-row-v" data-l="Visits"><?= number_format((int)$s['visits']) ?></span>
        <span class="chs-row-v"><span class="pt-status <?= $on ? '' : 'off' ?>"><?= $on ? 'On' : 'Paused' ?></span></span>
        <span class="chs-row-r">
          <a class="pt-btn main chs-edit" href="<?= ph($chs_edit((int)$s['id'])) ?>#form">Edit</a>
          <span class="chs-chev" aria-hidden="true"></span>
        </span>
      </summary>
      <div class="chs-body">
      <p class="chs-sum"><?= ph($s['summary']) ?></p>
      <dl class="chs-nums">
        <div><dt>Properties now</dt><dd><?= $s['matches'] === null ? '&ndash;' : number_format((int)$s['matches']) ?></dd></div>
        <div><dt>Visits</dt><dd><?= number_format((int)$s['visits']) ?></dd></div>
        <div><dt>Visitors</dt><dd><?= number_format((int)$s['visitors']) ?></dd></div>
        <div><dt>Leads</dt><dd><?= number_format((int)$s['leads']) ?></dd></div>
        <div><dt>Last visit</dt><dd><?= $s['last_visit'] ? ph(chs_day($s['last_visit'])) : '&ndash;' ?></dd></div>
        <?php if ($email_ready): ?>
        <div><dt>Emails sent</dt><dd><?= number_format((int)($s['emails_sent'] ?? 0)) ?></dd></div>
        <div><dt>Email clicks</dt><dd><?= number_format((int)($s['clicks'] ?? 0)) ?></dd></div>
        <?php endif; ?>
      </dl>
      <div class="chs-link">
        <input type="text" readonly value="<?= ph($s['url']) ?>" aria-label="Link" onfocus="this.select()">
        <button type="button" class="pt-btn main chs-copy" data-url="<?= ph($s['url']) ?>">Copy link</button>
        <a class="pt-btn quiet" href="<?= ph($s['url']) ?>" target="_blank" rel="noopener">View page</a>
      </div>
      <?php if ($email_ready):
          $all = (array)($s['recipients'] ?? []);
          $active = array_values(array_filter($all, fn($p) => ($p['status'] ?? '') === 'active'));
          $is_me = fn($p) => $my_email !== '' && strtolower((string)($p['email'] ?? '')) === $my_email;
          $me_on = (bool)array_filter($active, $is_me);
          $people = array_values(array_filter($all, fn($p) => !$is_me($p)));   // "Me" is the tick, not a row
          $csrf = '<input type="hidden" name="csrf_token" value="' . ph($_SESSION['csrf_token']) . '"><input type="hidden" name="id" value="' . (int)$s['id'] . '">'; ?>
      <div class="chs-email">
        <h4 class="chs-email-h">Recipients</h4>
        <?php if ($my_email !== '' && ($me_on || count($active) < $max_rcpt)): ?>
        <form method="post" action="<?= ph($self) ?>" class="chs-me">
          <?= $csrf ?><input type="hidden" name="action" value="recipient_me">
          <label><input type="checkbox" name="on" value="1" <?= $me_on ? 'checked' : '' ?> onchange="this.form.submit()"> <?= !empty($chs_admin) ? 'The agent' : 'Me' ?> <small><?= ph($my_email) ?></small></label>
        </form>
        <?php endif; ?>
        <?php if ($people): ?>
        <table class="chs-people">
          <thead><tr><th>Name</th><th>Email</th><th>Last sent</th><th>Clicks</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($people as $p): $st_txt = ['unsubscribed' => 'Unsubscribed', 'bounced' => 'Bounced'][$p['status']] ?? ''; ?>
            <tr class="<?= $st_txt !== '' ? 'off' : '' ?>">
              <td><?= ph($p['name']) !== '' ? ph($p['name']) : '&ndash;' ?></td>
              <td><?= ph($p['email']) ?></td>
              <td><?= $st_txt !== '' ? ph($st_txt) : ($p['last_sent_at'] ? ph(chs_day($p['last_sent_at'])) : 'Not yet') ?></td>
              <td><?= number_format((int)$p['clicks']) ?><?= $p['last_click'] ? ' <small>' . ph(chs_day($p['last_click'])) . '</small>' : '' ?></td>
              <td>
                <form method="post" action="<?= ph($self) ?>" onsubmit="return confirm('Take this person off the Hot Sheet?');">
                  <?= $csrf ?><input type="hidden" name="action" value="recipient_remove"><input type="hidden" name="recipient" value="<?= (int)$p['id'] ?>">
                  <button type="submit" class="chs-x">Remove</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
        <?php if (count($active) < $max_rcpt): ?>
        <form method="post" action="<?= ph($self) ?>" class="chs-add">
          <?= $csrf ?><input type="hidden" name="action" value="recipient_add">
          <span class="chs-add-h">Client or other</span>
          <input type="text" name="rname" maxlength="120" placeholder="Name" aria-label="Name">
          <input type="email" name="email" maxlength="190" required placeholder="Email" aria-label="Email">
          <button type="submit" class="pt-btn quiet">Add</button>
          <label class="chs-asked"><input type="checkbox" name="asked" value="1" required> They asked to receive this from me</label>
        </form>
        <?php endif; ?>
        <?php $fq = (string)($s['frequency'] ?? 'none'); $sd = (int)($s['send_day'] ?? 1); ?>
        <form method="post" action="<?= ph($self) ?>" class="chs-sched">
          <?= $csrf ?><input type="hidden" name="action" value="schedule">
          <label>Send automatically
            <select name="frequency" onchange="this.form.submit()">
              <option value="none" <?= $fq === 'none' ? 'selected' : '' ?>>Off</option>
              <option value="updates" <?= $fq === 'updates' ? 'selected' : '' ?>>When there are updates, 8:00 am</option>
              <option value="daily" <?= $fq === 'daily' ? 'selected' : '' ?>>Daily, 8:00 am</option>
              <option value="weekly" <?= $fq === 'weekly' ? 'selected' : '' ?>>Weekly, 8:00 am</option>
            </select>
          </label>
          <?php if ($fq === 'weekly'): ?>
          <label>On
            <select name="send_day" onchange="this.form.submit()">
              <?php foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $di => $dn): ?>
              <option value="<?= $di ?>" <?= $sd === $di ? 'selected' : '' ?>><?= $dn ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <?php endif; ?>
        </form>
        <div class="pt-row chs-acts">
          <?php if ($on && $active): ?>
          <form method="post" action="<?= ph($self) ?>" onsubmit="return confirm('Send this Hot Sheet now to <?= count($active) ?> <?= count($active) === 1 ? 'person' : 'people' ?>?');">
            <?= $csrf ?><input type="hidden" name="action" value="send">
            <button type="submit" class="pt-btn main">Send now</button>
          </form>
          <?php endif; ?>
          <?php if ($on): ?>
          <a class="pt-btn quiet" href="<?= ph(portal_url($ctx, '/portal/client_hotsheets_email.php', ['id' => (int)$s['id']])) ?>" target="_blank" rel="noopener">Preview email</a>
          <form method="post" action="<?= ph($self) ?>">
            <?= $csrf ?><input type="hidden" name="action" value="send_test">
            <button type="submit" class="pt-btn quiet">Send me a test</button>
          </form>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>
      <div class="pt-row chs-acts">
        <form method="post" action="<?= ph($self) ?>">
          <input type="hidden" name="csrf_token" value="<?= ph($_SESSION['csrf_token']) ?>">
          <input type="hidden" name="action" value="status">
          <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <input type="hidden" name="status" value="<?= $on ? 'paused' : 'active' ?>">
          <button type="submit" class="pt-btn quiet"><?= $on ? 'Pause' : 'Turn on' ?></button>
        </form>
        <form method="post" action="<?= ph($self) ?>" onsubmit="return confirm('Delete this Hot Sheet? Its link will stop working.');">
          <input type="hidden" name="csrf_token" value="<?= ph($_SESSION['csrf_token']) ?>">
          <input type="hidden" name="action" value="status">
          <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <input type="hidden" name="status" value="deleted">
          <button type="submit" class="pt-btn quiet">Delete</button>
        </form>
      </div>
      </div>
    </details>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>

  <section class="pt-section" id="form">
    <?php if ($form['id']): ?><a class="chs-back" href="<?= ph($self) ?>">&lsaquo; Back to Hot Sheets</a><?php endif; ?>
    <h2 class="pt-h2"><?= $form['id'] ? 'Edit Hot Sheet' : 'New Hot Sheet' ?></h2>
    <?php if ($form_err !== ''): ?><div class="pt-flash err"><?= ph($form_err) ?></div><?php endif; ?>
    <div class="chs-grid">
      <form method="post" class="pt-form chs-form" id="chsForm" action="<?= ph($self) ?>#form">
        <input type="hidden" name="csrf_token" value="<?= ph($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">

        <label>Name
          <input type="text" name="name" maxlength="120" required value="<?= ph($form['name']) ?>" placeholder="Enter Hot Sheet name">
        </label>

        <div class="chs-pills">
          <label><input type="radio" name="mode" value="sale" <?= $form['mode'] !== 'rental' ? 'checked' : '' ?>><span>For sale</span></label>
          <label><input type="radio" name="mode" value="rental" <?= $form['mode'] === 'rental' ? 'checked' : '' ?>><span>For rent</span></label>
        </div>

        <h3 class="pt-h3">Property type</h3>
        <div class="chs-ticks chs-open">
          <?php foreach ((array)$facets['kinds'] as $k): ?>
          <label data-rental="<?= !empty($k['rental']) ? '1' : '0' ?>"><input type="checkbox" name="kind[]" value="<?= ph($k['key']) ?>" <?= $has('kind', (string)$k['key']) ? 'checked' : '' ?>> <?= ph($k['label']) ?></label>
          <?php endforeach; ?>
        </div>

        <h3 class="pt-h3">Price</h3>
        <div class="chs-pair">
          <label>Min <input type="text" name="minp" inputmode="numeric" class="chs-money" value="<?= ph($numv('minp')) ?>"></label>
          <label>Max <input type="text" name="maxp" inputmode="numeric" class="chs-money" value="<?= ph($numv('maxp')) ?>"></label>
        </div>

        <div class="chs-pair">
          <label>Beds, at least <input type="text" name="beds" inputmode="decimal" value="<?= ph($numv('beds')) ?>"></label>
          <label>Baths, at least <input type="text" name="baths" inputmode="decimal" value="<?= ph($numv('baths')) ?>"></label>
        </div>

        <h3 class="pt-h3">Square feet</h3>
        <div class="chs-pair">
          <label>Min <input type="text" name="minsf" inputmode="numeric" value="<?= ph($numv('minsf')) ?>"></label>
          <label>Max <input type="text" name="maxsf" inputmode="numeric" value="<?= ph($numv('maxsf')) ?>"></label>
        </div>

        <h3 class="pt-h3">Status</h3>
        <div class="chs-ticks chs-open">
          <?php foreach ((array)$facets['statuses'] as $st): ?>
          <label><input type="checkbox" name="status[]" value="<?= ph($st['key']) ?>" <?= (!isset($q['status']) || $has('status', (string)$st['key'])) ? 'checked' : '' ?>> <?= ph($st['label']) ?></label>
          <?php endforeach; ?>
        </div>

        <h3 class="pt-h3">Location</h3>
        <?php
        $tree = chs_tree($facets, mk_areas());
        $shown = [];
        $sub = function (array $list, string $town) use ($has, &$shown) {
            foreach ($list as $x) { $shown[$x['value']] = true; ?>
            <label><input type="checkbox" name="loc[]" value="<?= ph($x['value']) ?>" <?= $town !== '' ? 'data-town="' . ph($town) . '"' : '' ?> <?= $has('loc', $x['value']) ? 'checked' : '' ?>> <?= ph($x['label']) ?> <small><?= number_format($x['n']) ?></small></label>
            <?php }
        };
        foreach (mk_areas() as $a):
            $vals = array_column($tree['other'][$a['key']] ?? [], 'value');
            foreach ($a['towns'] as $t) $vals = array_merge($vals, array_column($tree['subs'][$t['key']] ?? [], 'value')); ?>
        <details class="chs-group" <?= $open(array_column($a['towns'], 'key'), 'town') || $open($vals, 'loc') ? 'open' : '' ?>>
          <summary><?= ph($a['area']) ?> <span class="chs-n"></span></summary>
          <div class="chs-towns">
            <?php foreach ($a['towns'] as $t): $subs = $tree['subs'][$t['key']] ?? []; ?>
            <div class="chs-town">
              <label class="chs-major"><input type="checkbox" name="town[]" value="<?= ph($t['key']) ?>" <?= $has('town', (string)$t['key']) ? 'checked' : '' ?>> <?= ph($t['label']) ?></label>
              <?php if ($subs): ?>
              <details class="chs-sub" <?= $open(array_column($subs, 'value'), 'loc') ? 'open' : '' ?>>
                <summary>Sub-areas <span class="chs-n"></span></summary>
                <div class="chs-ticks chs-minors"><?php $sub($subs, (string)$t['key']); ?></div>
              </details>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php if (!empty($tree['other'][$a['key']])): ?>
            <div class="chs-town">
              <details class="chs-sub" <?= $open(array_column($tree['other'][$a['key']], 'value'), 'loc') ? 'open' : '' ?>>
                <summary>Other sub-areas <span class="chs-n"></span></summary>
                <div class="chs-ticks chs-minors"><?php $sub($tree['other'][$a['key']], ''); ?></div>
              </details>
            </div>
            <?php endif; ?>
          </div>
        </details>
        <?php endforeach; ?>
        <?php if ($tree['loose']): ?>
        <details class="chs-group" <?= $open(array_column($tree['loose'], 'value'), 'loc') ? 'open' : '' ?>>
          <summary>Other sub-areas <span class="chs-n"></span></summary>
          <div class="chs-ticks"><?php $sub($tree['loose'], ''); ?></div>
        </details>
        <?php endif; ?>
        <?php foreach ((array)($q['loc'] ?? []) as $L): if (!isset($shown[(string)$L])): /* a place saved earlier that the list no longer offers: kept */ ?>
        <input type="hidden" name="loc[]" value="<?= ph((string)$L) ?>">
        <?php endif; endforeach; ?>

        <div class="pt-row">
          <button type="submit" class="pt-btn main"><?= $form['id'] ? 'Save changes' : 'Save Hot Sheet' ?></button>
          <?php if ($form['id']): ?><a class="pt-btn quiet" href="<?= ph($self) ?>">Cancel</a><?php endif; ?>
        </div>
      </form>

      <aside class="chs-preview" id="chsPreview" aria-live="polite">
        <p class="chs-count" id="chsCount">&nbsp;</p>
        <p class="chs-sum" id="chsSummary"></p>
        <div class="chs-cards" id="chsCards"></div>
      </aside>
    </div>
  </section>

<script>
(() => {
  const form = document.getElementById('chsForm');
  if (!form) return;
  const URL_PREVIEW = <?= json_encode(portal_url($ctx, '/portal/client_hotsheets_preview.php')) ?>;
  const count = document.getElementById('chsCount'), sum = document.getElementById('chsSummary'), cards = document.getElementById('chsCards');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // How many are ticked inside each closed-up group, and which kinds a rental can be
  function tidy() {
    form.querySelectorAll('.chs-group, .chs-sub').forEach(g => {
      const n = g.querySelectorAll('input:checked').length;
      g.querySelector('.chs-n').textContent = n ? n + ' chosen' : '';
    });
    const rental = form.querySelector('input[name=mode]:checked').value === 'rental';
    form.querySelectorAll('label[data-rental]').forEach(l => {
      const hide = rental && l.dataset.rental !== '1';
      l.hidden = hide;
      if (hide) l.querySelector('input').checked = false;
    });
  }

  let seq = 0, timer = null;
  async function preview() {
    const mine = ++seq;
    count.textContent = 'Looking…';
    try {
      const r = await fetch(URL_PREVIEW, { method: 'POST', body: new FormData(form), credentials: 'same-origin' });
      const j = await r.json();
      if (mine !== seq) return;
      if (j.error) { count.textContent = j.error; sum.textContent = ''; cards.innerHTML = ''; return; }
      count.textContent = j.count.toLocaleString() + (j.count === 1 ? ' property' : ' properties') + ' today';
      sum.textContent = j.summary;
      cards.innerHTML = j.cards.map(c => `<a class="chs-card" href="${esc(c.url)}" target="_blank" rel="noopener">
          ${c.photo ? `<img src="${esc(c.photo)}" alt="" loading="lazy">` : '<span class="chs-nopic"></span>'}
          <span class="chs-card-t"><b>${esc(c.price)}</b>${esc(c.address)}<br>${esc(c.city)}<small>${esc(c.specs)}${c.status !== 'Active' ? ' · ' + esc(c.status) : ''}</small></span></a>`).join('');
    } catch (_) {
      if (mine === seq) count.textContent = 'The preview did not load.';
    }
  }
  const later = () => { tidy(); clearTimeout(timer); timer = setTimeout(preview, 350); };
  // A town or its sub-areas, not both: together they would find the whole town
  form.addEventListener('change', e => {
    const t = e.target;
    if (!t.checked || t.type !== 'checkbox') return;
    if (t.name === 'loc[]' && t.dataset.town) {
      const town = form.querySelector('input[name="town[]"][value="' + t.dataset.town + '"]');
      if (town) town.checked = false;
    } else if (t.name === 'town[]') {
      form.querySelectorAll('input[name="loc[]"][data-town="' + t.value + '"]').forEach(i => { i.checked = false; });
    }
  });
  // A price gets its commas as it is typed
  form.querySelectorAll('.chs-money').forEach(i => i.addEventListener('input', () => {
    const digitsLeft = i.value.slice(0, i.selectionStart).replace(/\D/g, '').length;
    const d = i.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    i.value = d.replace(/\B(?=(\d{3})+$)/g, ',');
    let pos = 0, seen = 0;
    while (pos < i.value.length && seen < digitsLeft) { if (/\d/.test(i.value[pos])) seen++; pos++; }
    i.setSelectionRange(pos, pos);
  }));
  form.addEventListener('change', later);
  form.addEventListener('input', e => { if (e.target.type === 'text' && e.target.name !== 'name') later(); });
  tidy(); preview();
})();
document.querySelectorAll('.chs-copy').forEach(b => b.addEventListener('click', async () => {
  try { await navigator.clipboard.writeText(b.dataset.url); }
  catch (_) { const i = b.parentNode.querySelector('input'); i.select(); document.execCommand('copy'); }
  const t = b.textContent; b.textContent = 'Copied'; setTimeout(() => { b.textContent = t; }, 1600);
}));
</script>
  <?php endif; ?>
