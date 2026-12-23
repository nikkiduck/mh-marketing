<?php
/**
 * inc/flyer_body.php — the Listing Flyer builder's body (the form and its script),
 * split out of portal/flyer.php on 2026-10-21 so the admin side can draw the same
 * tool for a chosen agent (template_flyer.php; inc/admin_tool_shell.php).
 * Expects what portal/flyer.php computes: $ctx, $listings and the rest of its
 * variables, the endpoint URLs ($render_url, $export_url, $photos_url,
 * $upload_url) built with portal_url() so an admin's ?preview= carries
 * through, and $_SESSION['csrf_token']. $tp_no_listings (HTML) replaces the
 * "under your name" message when set. Nothing here is page-specific; the
 * heading, lead and back link stay in the shells.
 *
 * Save for later (Nikki, 2026-12-12; the portal only: $fl_save, and
 * $fl_design for a saved one opened with ?open=): the form as posted is kept
 * as a Saved Design (inc/designs.php, tool `flyer`), all three templates.
 * Opening one puts back the template, the listing, every box and the photos
 * in their order; a photo no longer offered is left out.
 */
$fl_ds   = !empty($fl_save) && function_exists('design_button');
$fl_form = $fl_ds ? ($fl_design['form'] ?? null) : null;
$fl_gone = $fl_form && !in_array((string)($fl_form['listing'] ?? ''), array_column($listings, 'id'), true);
?>
<?php if (!$listings): ?>
  <div class="pt-flash err"><?= $tp_no_listings ?? 'We do not see any live listings under your name yet. If that is wrong, email <a href="mailto:' . PORTAL_MARKETING_EMAIL . '">' . PORTAL_MARKETING_EMAIL . '</a>.' ?></div>
<?php else: ?>
  <?php if ($fl_gone): ?><div class="pt-flash err">The listing this was made for is no longer in your list. Choose a listing to start again.</div><?php endif; ?>
  <div class="sp-grid fl-grid">
    <form id="flForm" class="sp-form" method="post" action="<?= ph($export_url) ?>" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= ph($_SESSION['csrf_token']) ?>">
      <div id="flOrder"></div>
      <?php // The templates (Nikki, 2026-11-17 and 2026-12-11): the display flyer, the one-page brochure and the two-page one. ?layout=brochure or ?layout=twopage opens on that tab.
      $fl_layout = flyer_layout((string)($_GET['layout'] ?? '')); ?>
      <input type="hidden" name="layout" value="<?= $fl_layout ?>">
      <section class="sp-step">
        <h2 class="sp-step-h">Template</h2>
        <div class="fl-tabs fl-layouts">
          <button type="button" class="fl-tab<?= $fl_layout === 'display' ? ' on' : '' ?>" data-layout="display">Display Flyer<em>Up to six photos, for a window or a sign</em></button>
          <button type="button" class="fl-tab<?= $fl_layout === 'brochure' ? ' on' : '' ?>" data-layout="brochure">One-Page Brochure<em>Three photos and the full description</em></button>
          <button type="button" class="fl-tab<?= $fl_layout === 'twopage' ? ' on' : '' ?>" data-layout="twopage">Two-Page Brochure<em>Front and back: up to seven photos and the full description</em></button>
        </div>
      </section>

      <section class="sp-step">
        <h2 class="sp-step-h"><span>1</span>Listing</h2>
        <label class="sp-field">Which listing
          <select name="listing">
            <?php // Same groups as the Instagram tool: sales, rentals, then the last week's closings (2026-10-24).
            $groups = ['Listings'    => array_filter($listings, fn($l) => !(int)$l['is_rental'] && empty($l['closed'])),
                       'Rentals'     => array_filter($listings, fn($l) => (int)$l['is_rental'] && empty($l['closed'])),
                       'Just Closed' => array_filter($listings, fn($l) => !empty($l['closed']))];
            foreach ($groups as $gname => $group): if (!$group) continue; ?>
            <optgroup label="<?= ph($gname) ?>">
              <?php foreach ($group as $l): ?>
              <option value="<?= ph($l['id']) ?>"<?= (string)$l['id'] === (string)($_GET['listing'] ?? '') ? ' selected' : '' /* opened for this listing (Listing Kit, 2026-12-20) */ ?>><?= ph(implode('  ·  ', array_filter([$l['address'] . ', ' . $l['city'], $l['price_text'], flyer_status_words((string)$l['status'])]))) ?></option>
              <?php endforeach; ?>
            </optgroup>
            <?php endforeach; ?>
          </select>
        </label>
      </section>

      <section class="sp-step">
        <?php // The note sits ABOVE the heading and the two sources are tabs (Nikki, 2026-11-17: nobody should miss that their own photos print better). ?>
        <div class="fl-tip">
          <strong>PRINTING? For the best result, upload the original, high-resolution photos.</strong>
          The MLS photos are small and can appear pixelated when printed. Photos you upload are kept at full print quality.
          <button type="button" class="fl-tip-go" data-tab="own">Upload your own ›</button>
        </div>
        <h2 class="sp-step-h"><span>2</span>Photos</h2>
        <?php // Four tabs, as every chooser has since 2026-12-23 (Nikki): Upload, Listing Photos, Stock Photos, Content Library.
              // A print template opens on Upload (Nikki, 2026-12-21: "always"); the listing's first photos are still on the flyer. ?>
        <div class="fl-tabs fl-tabs-4" role="tablist">
          <button type="button" class="fl-tab on" role="tab" data-tab="own" aria-selected="true">Upload<em></em></button>
          <button type="button" class="fl-tab" role="tab" data-tab="mls" aria-selected="false">Listing Photos<em></em></button>
          <button type="button" class="fl-tab" role="tab" data-tab="stock" aria-selected="false">Stock Photos<em></em></button>
          <button type="button" class="fl-tab" role="tab" data-tab="lib" aria-selected="false">Content Library<em></em></button>
        </div>
        <p class="fl-hint" id="flOrderHint"></p>
        <div class="fl-pane" id="flPaneMls" role="tabpanel" hidden>
          <div class="sp-photos fl-photos" id="flPhotos"><div class="sp-wait">Loading photos…</div></div>
        </div>
        <div class="fl-pane" id="flPaneStock" role="tabpanel" hidden>
          <div class="sp-photos fl-photos" id="flStock"></div>
        </div>
        <div class="fl-pane" id="flPaneOwn" role="tabpanel">
          <div class="sp-drop fl-drop" id="flDrop">
            <span id="flDropMsg">Drop your photos here, or <label class="sp-link" for="flFile">choose them</label>.</span>
            <small>JPG, PNG or WEBP, up to <?= SOCIAL_UPLOAD_MAX_MB ?> MB each. Original, full-size files print best.</small>
            <input type="file" id="flFile" accept="image/jpeg,image/png,image/webp,image/*" multiple hidden>
          </div>
        </div>
        <div class="fl-pane" id="flPaneLib" role="tabpanel" hidden>
          <div class="pt-note" id="flOwnNone" hidden>Your Content Library has no photos yet. A photo you upload is kept in it.</div>
          <div class="sp-photos fl-photos" id="flOwn"></div>
        </div>
      </section>

      <section class="sp-step">
        <h2 class="sp-step-h"><span>3</span>Text</h2>
        <div class="sp-fields">
          <label class="sp-field">Headline (optional) <input name="title" maxlength="80" placeholder="Beautiful Simba Run Update"></label>
          <label class="sp-field">Address line <input name="address" maxlength="90"></label>
          <div class="fl-four">
            <label class="sp-field">Price <input name="price" maxlength="40"></label>
            <label class="sp-field">Beds <input name="beds" maxlength="10"></label>
            <label class="sp-field">Baths <input name="baths" maxlength="10"></label>
            <label class="sp-field">Sq Ft <input name="sqft" maxlength="12"></label>
          </div>
          <label class="sp-field">Banner under the details
            <select name="banner" id="flBanner">
              <?php foreach (flyer_banners() as $k => [$w, $c]): ?><option value="<?= ph($k) ?>"><?= ph($w) ?></option><?php endforeach; ?>
              <option value="__none">No banner</option>
              <option value="__custom">Custom…</option>
            </select>
          </label>
          <div class="sp-two" id="flBannerCustom" hidden>
            <label class="sp-field">Banner text <input name="banner_custom" maxlength="24" placeholder="Coming Soon"></label>
            <label class="sp-field">Banner colour
              <select name="banner_color"><?php foreach (flyer_banner_colors() as $k => $hex): ?><option value="<?= ph($k) ?>"><?= ph(flyer_banner_color_label($k)) ?></option><?php endforeach; ?></select>
            </label>
          </div>
          <label class="sp-field" id="flNotesWrap">Notes under the details (optional) <textarea name="notes" maxlength="900" rows="3" placeholder="A few lines about the home, or leave this empty."></textarea></label>
          <label class="sp-field" id="flDescWrap" hidden>Description <textarea name="description" maxlength="<?= FLYER_DESC_MAX ?>" rows="12" placeholder="The description of the home. It starts as the one on the MLS; edit it as you like."></textarea>
            <small class="fl-desc-note" id="flDescNote"></small></label>
          <h3 class="sp-sub">Contact</h3>
          <div class="fl-three">
            <label class="sp-field">Name <input name="agent_name" maxlength="60" value="<?= ph($agent['name']) ?>"></label>
            <label class="sp-field">Phone <input name="agent_phone" maxlength="30" value="<?= ph($agent['phone']) ?>"></label>
            <label class="sp-field">Email <input name="agent_email" maxlength="80" value="<?= ph($agent['email']) ?>"></label>
          </div>
          <label class="sp-field">QR code opens <select name="qr" id="flQr"></select></label>
          <label class="sp-field" id="flQrUrlWrap" hidden>Web address <input name="qr_url" inputmode="url" autocapitalize="off" spellcheck="false" maxlength="1000" placeholder="https://">
            <small class="fl-desc-note" id="flQrNote"></small></label>
          <?php // The person's own logo in the footer, beside the Mont Haus logo (inc/own_logo.php, 2026-12-07).
          if (!empty($ctx['user']['id']) && function_exists('ownlogo_controls')): ?>
          <div class="ol-wrap"><?= ownlogo_controls($ctx, 'flForm', 'In the footer', 'right', true) ?></div>
          <?php endif; ?>
        </div>
      </section>

      <div class="sp-actions">
        <button type="submit" class="sp-btn">Download PDF</button>
        <?php if ($fl_ds) echo design_button(), design_note($ctx); ?>
        <p class="sp-help" id="flHelp">The download is a letter-sized PDF (8.5 × 11 in), ready to print or email.</p>
      </div>
    </form>

    <aside class="sp-preview">
      <div class="sp-stage fl-stage" id="flStage">
        <iframe id="flFrame" title="Preview" width="816" height="1056" scrolling="no"></iframe>
        <div class="sp-busy" id="flBusy"></div>
      </div>
      <p class="sp-cap">This is a preview. Click Download to save as a PDF.</p>
      <p class="sp-cap-btn"><button type="submit" form="flForm" class="sp-btn sp-btn-sm">Download PDF</button></p>
    </aside>
  </div>

<?php if ($fl_ds) echo design_script($ctx, 'flyer', 'flForm', $fl_gone ? null : ($fl_design ?? null), ['input[name="address"]', 'select[name="listing"] option:checked'], '.fl-photo.on'); ?>
<script>
(function () {
  const SAVED = <?= json_encode($fl_form && !$fl_gone ? $fl_form : null, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;   // a saved flyer opened with ?open=
  const L = <?= json_encode($listings, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;
  const QR = <?= json_encode($qr_by_listing, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;
  const RENDER = <?= json_encode($render_url) ?>, PHOTOS = <?= json_encode($photos_url) ?>, UPLOAD = <?= json_encode($upload_url) ?>;
  const form = document.getElementById('flForm'), frame = document.getElementById('flFrame'), stage = document.getElementById('flStage'),
        photos = document.getElementById('flPhotos'), busy = document.getElementById('flBusy'), order = document.getElementById('flOrder'),
        drop = document.getElementById('flDrop'), dropMsg = document.getElementById('flDropMsg'), fileIn = document.getElementById('flFile'),
        qrSel = document.getElementById('flQr'), own = document.getElementById('flOwn'), step = photos.closest('.sp-step');
  const f = n => form.elements[n];
  const esc = s => String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
  const listing = () => L.find(l => l.id === f('listing').value);
  let picked = [];   // photo ids in order
  let restoring = SAVED;   // until its photos are put back

  // ── The two templates: the display flyer takes six photos and short notes, the brochure three and the full description ──
  const DESC_MAX = <?= FLYER_DESC_MAX ?>, desc = f('description'), descNote = document.getElementById('flDescNote');
  const LAYOUTS = { display: 6, brochure: 3, twopage: 7 };   // photos each takes (flyer_photo_max())
  const maxPhotos = () => LAYOUTS[f('layout').value] || 6;
  const pages = () => f('layout').value === 'twopage' ? 2 : 1;
  function setLayout(name) {
    const before = maxPhotos();
    f('layout').value = LAYOUTS[name] ? name : 'display';
    const b = f('layout').value !== 'display';   // both brochures carry the description, the display flyer its notes
    form.querySelectorAll('.fl-layouts .fl-tab').forEach(t => t.classList.toggle('on', t.dataset.layout === f('layout').value));
    document.getElementById('flNotesWrap').hidden = b;
    document.getElementById('flDescWrap').hidden = !b;
    document.getElementById('flOrderHint').textContent = {
      display:  'Tap photos in the order you want them: the first is the big one, then two across, then three. Up to six, from any tab. Tap again to take one out.',
      brochure: 'Tap photos in the order you want them: the first is the big one, the next two sit beside it. Up to three, from any tab. Tap again to take one out.',
      twopage:  'Tap photos in the order you want them: the first is the big one on the front with the next two under it, and up to four more go on the back. Up to seven, from any tab. Tap again to take one out.',
    }[f('layout').value];
    if (picked.length > maxPhotos()) picked = picked.slice(0, maxPhotos());
    // A template with more room takes the next MLS photos, in their order, to fill it.
    if (maxPhotos() > before) photos.querySelectorAll('.fl-photo').forEach(el => { if (picked.length < maxPhotos() && picked.indexOf(el.dataset.id) < 0) picked.push(el.dataset.id); });
    document.getElementById('flHelp').textContent = pages() === 2
      ? 'The download is a two-page, letter-sized PDF (8.5 × 11 in). Print it double-sided for a front and a back.'
      : 'The download is a letter-sized PDF (8.5 × 11 in), ready to print or email.';
    scale();
  }
  // The MLS description, cut at the end of a sentence when it is longer than the page takes.
  function fitDesc(t) {
    t = String(t || '').trim(); descNote.textContent = '';
    if (t.length <= DESC_MAX) return t;
    const head = t.slice(0, DESC_MAX), end = Math.max(head.lastIndexOf('. '), head.lastIndexOf('! '), head.lastIndexOf('.\n'));
    descNote.textContent = 'The MLS description is longer than the page holds, so the end was left off. Edit it as you like.';
    return end > DESC_MAX / 2 ? head.slice(0, end + 1) : head;
  }
  form.querySelector('.fl-layouts').addEventListener('click', e => {
    const t = e.target.closest('[data-layout]'); if (!t || t.dataset.layout === f('layout').value) return;
    setLayout(t.dataset.layout); syncOrder(); update();
  });

  const DEFAULT_BANNER = <?= json_encode(array_combine(array_column($listings, 'id'), array_map('flyer_default_banner', $listings)) ?: new stdClass) ?>;
  const bannerSel = document.getElementById('flBanner'), bannerCustom = document.getElementById('flBannerCustom');
  function showBanner() { bannerCustom.hidden = bannerSel.value !== '__custom'; }
  function fill(l) {
    if (!l) return;
    f('title').value = ''; f('title').dataset.touched = '';   // the suggestion arrives with the photos
    desc.value = ''; desc.dataset.touched = ''; descNote.textContent = '';   // so does the description
    bannerSel.value = DEFAULT_BANNER[l.id] || '__none'; showBanner();
    f('address').value = l.headline + (l.city ? ', ' + l.city : '');   // l.headline = the short address (St, Rd, #unit)
    f('price').value = l.price_text;
    f('beds').value = l.beds && +l.beds > 0 ? String(+l.beds) : '';
    f('baths').value = l.baths && +l.baths > 0 ? String(+l.baths) : '';
    f('sqft').value = l.sqft && +l.sqft > 0 ? (+l.sqft).toLocaleString('en-US') : '';
    const was = qrSel.value;   // the choice stays when the next listing offers it too (the profile page, Other, a dynamic code)
    qrSel.innerHTML = Object.entries(QR[l.id] || {}).map(([k, v]) => '<option value="' + esc(k) + '">' + esc(v) + '</option>').join('');
    if (was && was !== 'listing' && (QR[l.id] || {})[was] !== undefined) qrSel.value = was;
    showQr();
  }
  // "Other": a field for the address, and a word when what is typed cannot be made into a code (the server applies the same rule).
  function showQr() {
    const on = qrSel.value === 'custom', v = f('qr_url').value.trim();
    document.getElementById('flQrUrlWrap').hidden = !on;
    const full = /^[a-z][a-z0-9+.-]*:\/\//i.test(v) ? v : 'https://' + v;
    document.getElementById('flQrNote').textContent = !on || v === '' ? (on ? 'Type the full address the code should open.' : '')
      : (/^https:\/\/[a-z0-9]([a-z0-9.-]*[a-z0-9])?\.[a-z]{2,}([\/?#:].*)?$/i.test(full) ? '' : 'That is not an address a code can open. It should look like https://example.com/page');
  }
  let timer, seq = 0;
  function update() { clearTimeout(timer); timer = setTimeout(render, 300); }
  async function render() {
    const n = ++seq; busy.classList.add('on');
    try {
      const r = await fetch(RENDER, { method: 'POST', body: new FormData(form), credentials: 'same-origin' });
      const html = await r.text();
      if (n === seq) frame.srcdoc = html;
    } catch (e) {}
    finally { if (n === seq) busy.classList.remove('on'); }
  }
  function scale() {
    const w = stage.clientWidth, h = 1056 * pages() + 24 * (pages() - 1);   // two pages are stacked with the renderer's 18 pt gap
    frame.style.transform = 'scale(' + (w / 816) + ')';
    frame.style.height = h + 'px';
    stage.style.height = Math.round(h * w / 816) + 'px';
  }

  // ── Photos in order ──
  function tile(p) {
    return '<button type="button" class="fl-photo' + (p.own ? ' own' : '') + '" data-id="' + esc(p.id) + '"><img src="' + esc(p.thumb) + '" alt="" loading="lazy"><i></i></button>';
  }
  // The sources as tabs: Upload (the drop zone), the board's photos, the stock photos, the Content Library (the person's
  // own, where an upload lands). Each tab shows how many of its photos are on the flyer.
  function showTab(name) {
    step.querySelectorAll('.fl-tab').forEach(t => { const on = t.dataset.tab === name; t.classList.toggle('on', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
    document.getElementById('flPaneMls').hidden = name !== 'mls';
    document.getElementById('flPaneStock').hidden = name !== 'stock';
    document.getElementById('flPaneOwn').hidden = name !== 'own';
    document.getElementById('flPaneLib').hidden = name !== 'lib';
  }
  const stockBox = document.getElementById('flStock'), PICKED = () => picked;
  // The Stock Photos tab (2026-12-16): the library by area, each area shut until opened, as in every other chooser.
  function stockHtml(list) {
    const groups = [];
    for (const p of list) { const n = p.group || 'Stock Photos'; let g = groups.find(x => x[0] === n); if (!g) groups.push(g = [n, []]); g[1].push(p); }
    return groups.map(([name, l], gi) => { const open = l.some(p => PICKED().includes(p.id));
      return '<button type="button" class="sp-group sp-grp" data-grp="' + gi + '" aria-expanded="' + open + '">' + esc(name) + ' <b>' + l.length + '</b></button>'
        + l.map(p => tile(p).replace('class="fl-photo', 'data-grp="' + gi + '"' + (open ? '' : ' hidden') + ' class="fl-photo')).join(''); }).join('');
  }
  stockBox.addEventListener('click', e => {
    const h = e.target.closest('.sp-grp'); if (!h) return;
    const open = h.getAttribute('aria-expanded') !== 'true'; h.setAttribute('aria-expanded', String(open));
    stockBox.querySelectorAll('.fl-photo[data-grp="' + h.dataset.grp + '"]').forEach(t => t.hidden = !open);
  });

  step.addEventListener('click', e => { const t = e.target.closest('[data-tab]'); if (t) showTab(t.dataset.tab); });
  function syncOrder() {
    order.innerHTML = picked.map(id => '<input type="hidden" name="photo[]" value="' + esc(id) + '">').join('');
    step.querySelectorAll('.fl-photo').forEach(el => {
      const i = picked.indexOf(el.dataset.id);
      el.classList.toggle('on', i >= 0);
      el.querySelector('i').textContent = i >= 0 ? String(i + 1) : '';
    });
    const mine = picked.filter(id => id.indexOf('upload:') === 0).length, lib = picked.filter(id => id.indexOf('stock:') === 0).length;
    step.querySelector('.fl-tab[data-tab="stock"] em').textContent = lib ? lib + ' on flyer' : '';
    step.querySelector('.fl-tab[data-tab="mls"] em').textContent = picked.length - mine - lib ? (picked.length - mine - lib) + ' on flyer' : '';
    step.querySelector('.fl-tab[data-tab="lib"] em').textContent = mine ? mine + ' on flyer' : '';
    document.getElementById('flOwnNone').hidden = !!own.querySelector('.fl-photo');
  }
  step.addEventListener('click', e => {
    const el = e.target.closest('.fl-photo'); if (!el) return;
    const id = el.dataset.id, i = picked.indexOf(id);
    if (i >= 0) picked.splice(i, 1);
    else if (picked.length < maxPhotos()) picked.push(id);
    else return;
    syncOrder(); update();
  });
  async function loadPhotos() {
    const l = listing(); if (!l) return;
    photos.innerHTML = '<div class="sp-wait">Loading photos…</div>';
    const u = new URL(PHOTOS, location.origin); u.searchParams.set('listing', l.id); u.searchParams.set('stock', '1');
    let j = { photos: [] };
    try { j = await (await fetch(u, { credentials: 'same-origin' })).json(); } catch (e) {}
    const all = j.photos || [], mls = all.filter(p => !p.own && !p.stock), lib = all.filter(p => p.stock);
    setTimeout(() => { stockBox.innerHTML = stockHtml(lib); syncOrder(); }, 0);   // drawn once the picks are known, so an area in use starts open
    if (!desc.dataset.touched) desc.value = fitDesc(j.remarks);
    if (restoring && !mls.length) { const have = all.map(p => p.id); const keep = (Array.isArray(restoring.photo) ? restoring.photo : []).filter(id => have.includes(id)); restoring = null;
      photos.innerHTML = '<div class="sp-wait">This listing has no photos in the feed yet. Use Stock Photos or upload your own.</div>'; picked = keep.slice(0, maxPhotos()); showTab('own'); syncOrder(); update(); return; }   // the brochure's description starts as the listing's own
    own.innerHTML = all.filter(p => p.own).map(tile).join('');   // the agent's earlier uploads, whichever listing is chosen
    if (!mls.length) {
      photos.innerHTML = '<div class="sp-wait">This listing has no photos in the feed yet. Use Stock Photos or upload your own.</div>';
      picked = []; showTab('own'); syncOrder(); update(); return;
    }
    // A headline from the opening of the listing description, unless the agent has typed one.
    if (j.headline && !f('title').dataset.touched) f('title').value = j.headline;
    photos.innerHTML = mls.map(tile).join('');
    picked = mls.slice(0, maxPhotos()).map(p => p.id);   // the first board photos to start: six, or the brochure's three
    if (restoring) {   // a saved flyer: its own photos in its own order, those still offered
      const have = all.map(p => p.id);
      picked = (Array.isArray(restoring.photo) ? restoring.photo : []).filter(id => have.includes(id)).slice(0, maxPhotos());
      restoring = null;
    }
    syncOrder(); update();
  }
  // The card of a saved flyer shows its first photo.
  window.mhDesignThumb = () => { const el = [...step.querySelectorAll('.fl-photo')].find(t => t.dataset.id === picked[0]); const img = el && el.querySelector('img'); return img ? img.getAttribute('src') || '' : ''; };
  async function uploadAll(files) {   // several at once, one after the other
    for (const file of Array.from(files || [])) await upload(file);
  }
  async function upload(file) {
    if (!file) return;
    drop.classList.add('busy'); dropMsg.textContent = 'Uploading ' + file.name + '…';
    const fd = new FormData(); fd.append('csrf_token', f('csrf_token').value); fd.append('photo', file);
    let j = {};
    try { j = await (await fetch(UPLOAD, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); }
    catch (e) { j = { error: 'The upload did not go through. Please try again.' }; }
    drop.classList.remove('busy'); fileIn.value = '';
    if (j.error) { dropMsg.textContent = j.error; return; }
    dropMsg.innerHTML = 'Added to your flyer. Drop more here, or <label class="sp-link" for="flFile">choose them</label>.';
    own.insertAdjacentHTML('afterbegin', tile({ id: j.id, thumb: j.thumb, own: true }));
    // A new upload goes on the flyer: in the place of the first MLS photo still on it (the big one first), else at the end while there is room.
    const at = picked.findIndex(id => id.indexOf('upload:') !== 0);
    if (at >= 0) picked[at] = j.id; else if (picked.length < maxPhotos()) picked.push(j.id);
    syncOrder(); update();
  }
  fileIn.addEventListener('change', e => uploadAll(e.target.files));
  ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
  ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
  drop.addEventListener('drop', e => uploadAll(e.dataTransfer.files));

  // ── Wiring ──
  form.addEventListener('input', e => {
    if (e.target.name === 'listing') { fill(listing()); loadPhotos(); return; }
    if (e.target.name === 'title') f('title').dataset.touched = '1';
    if (e.target.name === 'description') { desc.dataset.touched = '1'; descNote.textContent = ''; }
    if (e.target.name === 'banner') showBanner();
    if (e.target.name === 'qr' || e.target.name === 'qr_url') showQr();
    update();
  });
  form.addEventListener('keydown', e => {
    if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'submit') e.preventDefault();
  });
  form.addEventListener('submit', () => { busy.classList.add('on'); setTimeout(() => busy.classList.remove('on'), 15000); });

  new ResizeObserver(scale).observe(stage); scale();
  if (SAVED && typeof window.mhDesignApply === 'function') {
    f('listing').value = SAVED.listing;
    setLayout(SAVED.layout || 'display');
    fill(listing());                                   // the listing's QR choices, then the saved boxes over its defaults
    window.mhDesignApply(form, SAVED, ['listing', 'layout']);
    f('title').dataset.touched = '1'; desc.dataset.touched = '1';
    showBanner(); showQr();
  } else {
    restoring = null;
    setLayout(f('layout').value);
    fill(listing());
  }
  loadPhotos();
})();
</script>
<?php endif;
