<?php
/**
 * inc/brochure_body.php — the Multi-Page Brochure form and its script
 * (portal/brochure.php). Needs: $ctx, $listings, $agent, $qr_by_listing,
 * $render_url, $export_url, $photos_url, $upload_url, $save_url, $br_saved
 * (a saved design opened with ?open=, or null), $details_url, $details_ai.
 *
 * The Details page writes its own lists from the listing (inc/brochure_ai.php,
 * one Claude API request): by itself the first time the page is opened with
 * its lists empty (the page then carries `ai: 1`, so it is asked once), and
 * again from Write from the listing. It never writes over what was typed
 * without asking.
 *
 * The brochure lives in the script as `pages` (a list of { type, photos,
 * t }) and is posted whole as the hidden `doc` (JSON). The pages are a row
 * of tabs (number and design, then Add a page) and ONE page is open at a
 * time (Nikki, 2026-12-12: no long scroll): its design, its photo boxes (a
 * click opens the photo chooser: MLS photos or the person's uploads) and
 * the text boxes of that design (brochure_designs()). The preview shows the
 * page that is open. Under a photo, Adjust opens the photo in a box of the
 * shape it has on the page (measured in the preview): drag to move, the
 * slider to zoom. That view is the page's `crop` ([x, y, zoom] per photo),
 * drawn by the renderer's own rule. A click on the preview opens the same
 * page large (#brView, as big as the window allows), with its own arrows.
 *
 * $br_kind = 'leave' (portal/leave_behind.php, 2026-12-14) is the LISTING
 * LEAVE-BEHIND: the same form with two fixed pages, the Cover as the front
 * and the Back design, so no Add a page, no design choice, no moving or
 * removing. Its Description box has Shorten the description
 * ($shorten_url, inc/brochure_ai.php), and the form says when the
 * description is longer than the page holds (measured in the preview).
 * It is saved as its own tool (`leave`).
 */
$br_kind    = $br_kind ?? '';
$br_leave   = $br_kind === 'leave';
$br_noun    = $br_leave ? 'leave-behind' : 'brochure';
$br_designs = brochure_designs();
$br_form    = $br_saved['form'] ?? null;
$br_gone    = $br_form && !in_array((string)($br_form['listing'] ?? ''), array_column($listings, 'id'), true);
?>
<?php if (!$listings): ?>
  <div class="pt-flash err"><?= $tp_no_listings ?? 'We do not see any live listings under your name yet. If that is wrong, email <a href="mailto:' . PORTAL_MARKETING_EMAIL . '">' . PORTAL_MARKETING_EMAIL . '</a>.' ?></div>
<?php else: ?>
  <?php if ($br_gone): ?><div class="pt-flash err">The listing this <?= $br_noun ?> was made for is no longer in your list. Its pages and text are here; choose a listing and pick the photos again.</div><?php endif; ?>
  <div class="sp-grid br-grid">
    <form id="brForm" class="sp-form" method="post" action="<?= ph($export_url) ?>" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= ph($_SESSION['csrf_token']) ?>">
      <input type="hidden" name="doc" value="">

      <section class="sp-step">
        <h2 class="sp-step-h"><span>1</span>Listing</h2>
        <label class="sp-field">Which listing
          <select name="listing">
            <?php $groups = ['Listings'    => array_filter($listings, fn($l) => !(int)$l['is_rental'] && empty($l['closed'])),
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
        <div class="fl-tip">
          <strong>PRINTING? For the best result, upload the original, high-resolution photos.</strong>
          The MLS photos are small and can appear pixelated when printed. Photos you upload are kept at full print quality.
          <button type="button" class="fl-tip-go" id="brTipGo">Upload your own ›</button>
        </div>
        <h2 class="sp-step-h"><span>2</span><?= $br_leave ? 'Front and back' : 'Pages' ?></h2>
        <div class="br-tabs" id="brTabs"></div>
        <div id="brPages"></div>
        <div class="br-add" id="brAdd" hidden>
          <h3 class="sp-sub">Add a page</h3>
          <div class="br-add-btns">
            <?php foreach ($br_designs as $k => $d): if (!empty($d['only'])) continue; ?>
            <button type="button" class="br-add-btn" data-add="<?= ph($k) ?>"><i class="br-ico br-ico-<?= ph($k) ?>"></i><?= ph($d['name']) ?></button>
            <?php endforeach; ?>
          </div>
          <p class="sp-help" id="brFull" hidden>A brochure takes up to <?= BROCHURE_MAX_PAGES ?> pages.</p>
        </div>
      </section>

      <section class="sp-step">
        <h2 class="sp-step-h"><span>3</span>Contact</h2>
        <div class="sp-fields">
          <div class="fl-three">
            <label class="sp-field">Name <input name="agent_name" maxlength="60" value="<?= ph($agent['name']) ?>"></label>
            <label class="sp-field">Phone <input name="agent_phone" maxlength="30" value="<?= ph($agent['phone']) ?>"></label>
            <label class="sp-field">Email <input name="agent_email" maxlength="80" value="<?= ph($agent['email']) ?>"></label>
          </div>
          <label class="sp-field">QR code on the <?= $br_leave ? 'back' : 'closing page' ?> opens <select name="qr" id="brQr"></select></label>
          <label class="sp-field" id="brQrUrlWrap" hidden>Web address <input name="qr_url" inputmode="url" autocapitalize="off" spellcheck="false" maxlength="1000" placeholder="https://">
            <small class="fl-desc-note" id="brQrNote"></small></label>
        </div>
      </section>

      <div class="sp-actions">
        <button type="submit" class="sp-btn">Download PDF</button>
        <button type="button" class="sp-btn sp-btn-soft" id="brSave">Save</button>
        <p class="sp-help" id="brMsg"><?= $br_leave ? 'The download is a letter-sized PDF (11 × 8.5 in) of two pages, the front and the back. Print it two-sided, flipped on the short edge.' : 'The download is a letter-sized PDF (11 × 8.5 in), one page of the brochure on each sheet.' ?></p>
      </div>
    </form>

    <aside class="sp-preview">
      <div class="br-nav">
        <button type="button" id="brPrev" aria-label="Previous page">‹</button>
        <span id="brAt"></span>
        <button type="button" id="brNext" aria-label="Next page">›</button>
      </div>
      <div class="sp-stage br-stage" id="brStage">
        <iframe id="brFrame" title="Preview" scrolling="no"></iframe>
        <div class="sp-busy" id="brBusy"></div>
        <button type="button" class="br-big" id="brBig" aria-label="See this page larger"></button>
      </div>
      <p class="sp-cap">This is a preview. Click it to see the page larger.</p>
      <p class="sp-cap-btn"><button type="submit" form="brForm" class="sp-btn sp-btn-sm">Download PDF</button></p>
    </aside>
  </div>

  <div class="br-pick br-view" id="brView" hidden>
    <div class="br-view-box" role="dialog" aria-label="The page, larger">
      <div class="br-view-top">
        <div class="br-nav">
          <button type="button" id="brViewPrev" aria-label="Previous page">‹</button>
          <span id="brViewAt"></span>
          <button type="button" id="brViewNext" aria-label="Next page">›</button>
        </div>
        <button type="button" class="br-pick-x" data-close aria-label="Close">×</button>
      </div>
      <div class="br-view-stage" id="brViewStage"><iframe id="brViewFrame" title="The page, larger" scrolling="no"></iframe></div>
    </div>
  </div>

  <div class="br-pick" id="brCrop" hidden>
    <div class="br-pick-box br-crop-box" role="dialog" aria-label="Adjust the photo">
      <div class="br-pick-top">
        <h2 id="brCropH">Adjust the photo</h2>
        <button type="button" class="br-pick-x" data-close aria-label="Close">×</button>
      </div>
      <div class="br-crop-view" id="brCropView"><img id="brCropImg" alt="" draggable="false"></div>
      <label class="br-crop-zoom">Zoom <input type="range" id="brCropZoom" min="1" max="3" step="0.01" value="1"></label>
      <div class="br-pick-foot br-crop-foot"><span class="sp-help">Drag the photo to move it.</span><button type="button" class="sp-btn sp-btn-sm" data-close>Done</button></div>
    </div>
  </div>

  <div class="br-pick" id="brPick" hidden>
    <div class="br-pick-box" role="dialog" aria-label="Choose a photo">
      <div class="br-pick-top">
        <h2 id="brPickH">Choose a photo</h2>
        <button type="button" class="br-pick-x" data-close aria-label="Close">×</button>
      </div>
      <?php // Four tabs, as every chooser has since 2026-12-23 (Nikki): Upload, Listing Photos, Stock Photos, Content Library.
            // A print template opens on Upload (Nikki, 2026-12-21: "always"), then on the tab the person last went to. ?>
      <div class="fl-tabs fl-tabs-4" role="tablist">
        <button type="button" class="fl-tab on" role="tab" data-tab="own">Upload</button>
        <button type="button" class="fl-tab" role="tab" data-tab="mls">Listing Photos</button>
        <button type="button" class="fl-tab" role="tab" data-tab="stock">Stock Photos</button>
        <button type="button" class="fl-tab" role="tab" data-tab="lib">Content Library</button>
      </div>
      <div class="br-pick-body">
        <div id="brPaneMls" hidden><div class="sp-photos fl-photos" id="brMls"><div class="sp-wait">Loading photos…</div></div></div>
        <div id="brPaneStock" hidden><div class="sp-photos fl-photos" id="brStock"></div></div>
        <div id="brPaneOwn">
          <div class="sp-drop fl-drop" id="brDrop">
            <span id="brDropMsg">Drop a photo here, or <label class="sp-link" for="brFile">choose one</label>.</span>
            <small>JPG, PNG or WEBP, up to <?= SOCIAL_UPLOAD_MAX_MB ?> MB. Original, full-size files print best.</small>
            <input type="file" id="brFile" accept="image/jpeg,image/png,image/webp,image/*" hidden>
          </div>
        </div>
        <div id="brPaneLib" hidden>
          <div class="pt-note" id="brOwnNone" hidden>Your Content Library has no photos yet. A photo you upload is kept in it.</div>
          <div class="sp-photos fl-photos" id="brOwn"></div>
        </div>
      </div>
      <div class="br-pick-foot"><button type="button" class="sp-btn sp-btn-soft sp-btn-sm" data-clear>No photo here</button></div>
    </div>
  </div>

<?php if ($br_leave): // the description's editor: Quill, as on the profile's bio ?>
<link rel="stylesheet" href="/assets/vendor/quill.snow.css">
<script src="/assets/vendor/quill.js"></script>
<?php endif; ?>
<script>
(function () {
  const LISTINGS = <?= json_encode(array_values($listings), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const QR = <?= json_encode($qr_by_listing ?: new stdClass, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const DESIGNS = <?= json_encode($br_designs, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const SAVED = <?= json_encode($br_form ? ['id' => $br_saved['id'], 'form' => $br_form] : null, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const RENDER = <?= json_encode($render_url) ?>, PHOTOS = <?= json_encode($photos_url) ?>, UPLOAD = <?= json_encode($upload_url) ?>, SAVE = <?= json_encode($save_url) ?>, DETAILS = <?= json_encode($details_url ?? '') ?>, AI = <?= !empty($details_ai) ? 'true' : 'false' ?>,
        SHORTEN = <?= json_encode($shorten_url ?? '') ?>, LEAVE = <?= $br_leave ? 'true' : 'false' ?>, TOOL = <?= json_encode($br_leave ? 'leave' : 'brochure') ?>, ROOM = <?= json_encode(BROCHURE_BACK_ROOM) ?>;
  const SIDES = ['Front', 'Back'], pageName = (pg, n) => LEAVE ? SIDES[n] || '' : DESIGNS[pg.type].name;
  const hasLists = pg => pg.type === 'details' || pg.type === 'back';
  const MAX = <?= BROCHURE_MAX_PAGES ?>, PW = 1056, PH = 816, GAP = 24;   // a page in the frame, px, and the renderer's 18 pt gap

  const form = document.getElementById('brForm'), list = document.getElementById('brPages'), tabs = document.getElementById('brTabs'), addBox = document.getElementById('brAdd'), frame = document.getElementById('brFrame'),
        stage = document.getElementById('brStage'), busy = document.getElementById('brBusy'), msg = document.getElementById('brMsg'),
        qrSel = document.getElementById('brQr'), pick = document.getElementById('brPick'), mlsBox = document.getElementById('brMls'),
        ownBox = document.getElementById('brOwn'), drop = document.getElementById('brDrop'), dropMsg = document.getElementById('brDropMsg'),
        fileIn = document.getElementById('brFile');
  const f = n => form.elements[n];
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const listing = () => LISTINGS.find(l => l.id === f('listing').value);

  let pages = [];          // [{ type, photos: [id | ''], crop: [[x, y, zoom] | null], t: { key: text } }]
  let thumbs = {}, larges = {};   // photo id => thumbnail and large address, for the listing chosen
  let remarks = '';        // the listing's description
  let at = 0;              // the page the preview shows
  let slot = null;         // [page, photo box] the chooser is open for
  let savedId = SAVED ? SAVED.id : '', dirty = false, touched = false;

  // ── A new page of a design, and the brochure a listing starts with ──
  function blank(type) { return { type, photos: Array(DESIGNS[type].photos).fill(''), crop: [], t: {} }; }
  function cutText(t, max) {   // the description, cut at the end of a sentence
    t = String(t || '').trim();
    if (t.length <= max) return t;
    const c = t.slice(0, max), end = Math.max(c.lastIndexOf('. '), c.lastIndexOf('.\n'), c.lastIndexOf('! '));
    return end > max * .5 ? c.slice(0, end + 1) : c;
  }
  function starter(l, mls) {
    const ids = mls.map(p => p.id); let i = 0;
    const take = n => { const out = []; while (n-- > 0) out.push(ids[i] !== undefined ? ids[i++] : ''); return out; };
    const addr = l.headline || l.address, place = l.city ? l.city + ', Colorado' : '';
    const out = [];
    out.push({ type: 'cover', photos: take(1), t: { eyebrow: place, title: addr } });
    if (LEAVE) {   // the front and the back: the whole description goes in, and the form says when it is too long
      out.push({ type: 'back', photos: take(3), t: { title: 'The Details', desc: String(remarks || '').trim().slice(0, 3000), addr, place, price: l.price_text || '' } });
      out.forEach(p => p.crop = []);
      return out;
    }
    out.push({ type: 'intro', photos: [], t: { text: cutText(remarks, 1500),
      beds: l.beds && +l.beds > 0 ? String(+l.beds) : '', baths: l.baths && +l.baths > 0 ? String(+l.baths) : '',
      sqft: l.sqft && +l.sqft > 0 ? (+l.sqft).toLocaleString('en-US') : '', price: l.price_text || '' } });
    if (ids.length - i >= 1) out.push({ type: 'photo', photos: take(1), t: {} });
    if (ids.length - i >= 2) out.push({ type: 'feature', photos: take(2), t: {} });
    if (ids.length - i >= 2) out.push({ type: 'two', photos: take(2), t: {} });
    out.push({ type: 'details', photos: take(3), t: { title: 'The Details', sub: addr + (l.city ? ' · ' + l.city : '') } });
    out.push({ type: 'closing', photos: [ids[i] !== undefined ? ids[i] : (ids[0] || '')], t: { title: addr, sub: place, price: l.price_text || '' } });
    out.forEach(p => p.crop = []);
    return out;
  }

  // ── The page tabs and the one page that is open ──
  function card(pg, n) {
    const d = DESIGNS[pg.type], caps = d.caps || [];
    let h = '<article class="br-page" data-n="' + n + '"><header class="br-page-top"><b>' + (LEAVE ? SIDES[n] : 'Page ' + (n + 1)) + '</b>'
      + (LEAVE ? '</header>' : '<select data-design aria-label="Design of page ' + (n + 1) + '">' + Object.entries(DESIGNS).filter(([k, v]) => !v.only).map(([k, v]) => '<option value="' + k + '"' + (k === pg.type ? ' selected' : '') + '>' + esc(v.name) + '</option>').join('') + '</select>'
      + '<span class="br-page-acts"><button type="button" data-move="-1"' + (n === 0 ? ' disabled' : '') + '>Move earlier</button>'
      + '<button type="button" data-move="1"' + (n === pages.length - 1 ? ' disabled' : '') + '>Move later</button>'
      + '<button type="button" data-remove>Remove</button></span></header>');
    if (d.photos) {
      h += '<div class="br-slots">' + pg.photos.map((id, i) => '<div class="br-slot-w"><button type="button" class="br-slot' + (id ? ' has' : '') + '" data-slot="' + i + '">'
        + (id && thumbs[id] ? '<img src="' + esc(thumbs[id]) + '" alt="">' : '') + '<span>' + (id ? 'Change' : 'Choose photo') + '</span></button>'
        + (id ? '<button type="button" class="br-adj" data-adjust="' + i + '">Adjust</button>' : '')
        + (id && caps[i] ? '<input class="br-cap" data-t="' + caps[i] + '" maxlength="' + d.text[caps[i]][1] + '" value="' + esc(pg.t[caps[i]] || '') + '" placeholder="Caption" aria-label="Caption on photo ' + (i + 1) + '">' : '') + '</div>').join('') + '</div>';
    }
    if (hasLists(pg) && AI) {
      const st = aiState.get(pg) || {};
      h += '<div class="br-ai"><button type="button" class="br-adj" data-write' + (st.busy ? ' disabled' : '') + '>Write from the listing</button>'
        + '<span class="sp-help">' + esc(st.busy ? 'Writing the lists from the listing…' : (st.msg || '')) + '</span></div>';
    }
    h += '<div class="br-texts">';
    for (const [k, [label, max, rows]] of Object.entries(d.text)) {
      if (caps.includes(k)) continue;   // a caption's box is under its photo
      const v = esc(pg.t[k] || '');
      if (pg.type === 'back' && k === 'desc') {   // the description is the portal's usual editor (Quill, as the profile's bio), mounted by mountRich()
        h += '<div class="sp-field wide br-rich-w"><span>' + esc(label) + '</span><div class="br-rich" data-rich></div></div>';
      } else
      h += '<label class="sp-field' + (rows > 1 ? ' wide' : '') + (max <= 12 ? ' tiny' : '') + '">' + esc(label)
        + (rows > 1 ? '<textarea data-t="' + k + '" maxlength="' + max + '" rows="' + rows + '">' + v + '</textarea>'
                    : '<input data-t="' + k + '" maxlength="' + max + '" value="' + v + '">') + '</label>';
      if (pg.type === 'back' && k === 'desc') {   // under the Description: is it too long, and Shorten the description
        const st = shortState.get(pg) || {};
        h += '<div class="br-ai br-fit wide">' + (AI && SHORTEN ? '<button type="button" class="br-adj" data-shorten' + (st.busy ? ' disabled' : '') + '>Shorten the description</button>' : '')
          + (st.was !== undefined && !st.busy ? '<button type="button" class="br-adj" data-unshorten>Put it back</button>' : '')
          + '<span class="sp-help" id="brFit">' + esc(st.busy ? 'Shortening the description…' : (st.msg || fitText())) + '</span></div>';
      }
    }
    return h + '</div></article>';
  }
  function draw() {
    at = Math.max(0, Math.min(at, pages.length - 1));
    if (!pages.length) addBox.hidden = false;
    if (LEAVE) addBox.hidden = true;
    tabs.innerHTML = pages.map((pg, n) => '<button type="button" class="br-tab' + (n === at ? ' on' : '') + '" data-go="' + n + '"><b>' + (n + 1) + '</b>' + esc(pageName(pg, n)) + '</button>').join('')
      + (LEAVE ? '' : '<button type="button" class="br-tab br-tab-add' + (addBox.hidden ? '' : ' on') + '" data-add-open>+ Add a page</button>');
    list.innerHTML = pages.length ? card(pages[at], at) : '<p class="sp-help">This brochure has no pages yet. Add one below.</p>';
    if (pages.length) mountRich(pages[at]);
    document.querySelectorAll('.br-add-btn').forEach(b => b.disabled = pages.length >= MAX);
    document.getElementById('brFull').hidden = pages.length < MAX;
    show(at);
    const pg = pages[at];   // a Details page with nothing in its lists writes them from the listing, once
    if (pg && hasLists(pg) && AI && !pg.ai && !listsFilled(pg)) writeDetails(pg, true);
  }

  // ── The description's editor (Nikki, 2026-12-16: "a classic wysiwyg editor", the one the portal already has) ──
  // Stored as text with a few tags written in it and nothing else: <b> <i> <u> <small> <big> <huge> (the renderer's brochure_rich()).
  const RICH = { b: ['<strong>', '</strong>'], i: ['<em>', '</em>'], u: ['<u>', '</u>'], small: ['<span class="ql-size-small">', '</span>'],
                 big: ['<span class="ql-size-large">', '</span>'], huge: ['<span class="ql-size-huge">', '</span>'] };
  const richPlain = t => String(t || '').replace(/<\/?(?:b|i|u|small|big|huge)>/g, '');
  function richIn(text) {   // the stored text as the editor's paragraphs; what is open at a line's end is closed and opened again on the next
    let open = [], html = '<p>', empty = true;
    const end = () => { html += open.slice().reverse().map(t => RICH[t][1]).join('') + (empty ? '<br>' : '') + '</p>'; };
    String(text || '').split(/(<\/?(?:b|i|u|small|big|huge)>|\n)/).forEach(part => {
      if (part === '') return;
      if (part === '\n') { end(); html += '<p>' + open.map(t => RICH[t][0]).join(''); empty = true; return; }
      const m = /^<(\/?)(b|i|u|small|big|huge)>$/.exec(part);
      if (!m) { html += esc(part); empty = false; return; }
      if (!m[1]) { if (!open.includes(m[2])) { open.push(m[2]); html += RICH[m[2]][0]; } return; }
      if (!open.includes(m[2])) return;
      let t; const again = [];
      while ((t = open.pop())) { html += RICH[t][1]; if (t === m[2]) break; again.unshift(t); }
      again.forEach(a => { open.push(a); html += RICH[a][0]; });
    });
    end();
    return html;
  }
  function richOut(el) {   // the editor's paragraphs back to the stored text
    let out = '';
    const walk = node => node.childNodes.forEach(c => {
      if (c.nodeType === 3) { out += c.nodeValue.replace(/\u00a0/g, ' ').replace(/[\r\n]/g, ''); return; }
      if (c.nodeType !== 1) return;
      if (c.tagName === 'BR') return;   // an empty paragraph's own
      const block = c.tagName === 'P' || c.tagName === 'DIV', tags = [];
      if (/^(B|STRONG)$/.test(c.tagName)) tags.push('b');
      if (/^(I|EM)$/.test(c.tagName)) tags.push('i');
      if (c.tagName === 'U') tags.push('u');
      const size = /ql-size-(small|large|huge)/.exec(c.className || '');
      if (size) tags.push(size[1] === 'large' ? 'big' : size[1]);
      tags.forEach(t => out += '<' + t + '>'); walk(c); tags.reverse().forEach(t => out += '</' + t + '>');
      if (block) out += '\n';
    });
    walk(el);
    return out.replace(/<(b|i|u|small|big|huge)><\/\1>/g, '').replace(/\n+$/, '');
  }
  function mountRich(pg) {
    const holder = list.querySelector('[data-rich]'); if (!holder) return;
    const max = (DESIGNS[pg.type].text.desc || [0, 3500])[1];
    if (typeof Quill === 'undefined') {   // the editor's files did not load: the plain box, tags and all
      holder.outerHTML = '<textarea data-t="desc" rows="9" maxlength="' + max + '">' + esc(pg.t.desc || '') + '</textarea>'; return;
    }
    const q = new Quill(holder, { theme: 'snow', formats: ['bold', 'italic', 'underline', 'size'],   // pasted text keeps these and nothing else
      modules: { toolbar: [['bold', 'italic', 'underline'], [{ size: ['small', false, 'large', 'huge'] }], ['clean']] } });
    q.clipboard.dangerouslyPasteHTML(richIn(pg.t.desc || ''), 'silent');
    q.history.clear();
    q.on('text-change', (a, b, source) => {
      if (source !== 'user') return;
      pg.t.desc = richOut(q.root).slice(0, max);
      const st = shortState.get(pg); if (st && st.msg) { delete st.msg; const note = document.getElementById('brFit'); if (note) note.textContent = fitText(pg); }
      changed();
    });
  }

  // ── The Back page's description: does it fit, and Shorten the description ──
  const shortState = new WeakMap();   // page => { busy, msg, was: the text before it was shortened }
  let fitOver = false;                // the preview shows the description cut off
  const backRoom = pg => Math.round(ROOM[pg.photos.some(Boolean) ? 0 : 1] * (listsFilled(pg) ? 1 : 2));   // characters that sit well on the page
  const fitText = () => fitOver ? 'The description is longer than the page holds and is cut off. Shorten it here, or use Shorten the description.' : '';
  function checkFit() {
    const d = frame.contentDocument, el = d && d.querySelector('.back .desc');
    fitOver = !!el && el.scrollHeight > el.clientHeight + 2;
    const note = document.getElementById('brFit'), pg = pages[at];
    if (note && pg && !(shortState.get(pg) || {}).busy && !(shortState.get(pg) || {}).msg) note.textContent = fitText();
  }
  async function shorten(pg) {
    const text = (pg.t.desc || '').trim(), lid = f('listing').value;   // sent plain; what comes back has no formatting
    if ((shortState.get(pg) || {}).busy) return;
    if (!richPlain(text).trim()) { shortState.set(pg, { msg: 'There is no description to shorten.' }); draw(); return; }
    shortState.set(pg, { busy: true }); if (shown(pg)) draw();
    const fd = new FormData(); fd.append('csrf_token', f('csrf_token').value); fd.append('listing', lid); fd.append('text', richPlain(text)); fd.append('max', backRoom(pg));
    let j = {};
    try { j = await (await fetch(SHORTEN, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); }
    catch (e) { j = { error: 'The description could not be shortened. Try again, or shorten it by hand.' }; }
    if (!pages.includes(pg) || f('listing').value !== lid) { shortState.delete(pg); return; }
    if (j.error || typeof j.text !== 'string') { shortState.set(pg, { msg: j.error || 'The description could not be shortened. Try again, or shorten it by hand.' }); if (shown(pg)) draw(); return; }
    if ((pg.t.desc || '').trim() !== text) { shortState.delete(pg); if (shown(pg)) draw(); return; }   // changed while it was being shortened: theirs stays
    pg.t.desc = j.text;
    shortState.set(pg, { was: text, msg: 'Shortened. Check it against the listing before you print.' });
    if (shown(pg)) draw();
    changed();
  }

  // ── The Details page, written from the listing ──
  const aiState = new WeakMap();   // page => { busy, msg }
  const LISTKEYS = ['c1h', 'c1', 'c2h', 'c2', 'c3h', 'c3', 'c4h', 'c4'];
  const listsFilled = pg => LISTKEYS.some(k => (pg.t[k] || '').trim() !== '');
  const shown = pg => pages[at] === pg;
  async function writeDetails(pg, auto) {
    if ((aiState.get(pg) || {}).busy) return;
    if (!auto && listsFilled(pg) && !confirm('Replace the lists on this page with new ones from the listing?')) return;
    const lid = f('listing').value;
    pg.ai = 1; aiState.set(pg, { busy: true }); if (shown(pg)) draw();
    const fd = new FormData(); fd.append('csrf_token', f('csrf_token').value); fd.append('listing', lid);
    let j = {};
    try { j = await (await fetch(DETAILS, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); }
    catch (e) { j = { error: 'The lists could not be written. Try again, or type them in.' }; }
    if (!pages.includes(pg) || !hasLists(pg) || f('listing').value !== lid) { aiState.delete(pg); return; }   // the page or the listing is gone
    if (j.error || !Array.isArray(j.lists)) { aiState.set(pg, { msg: j.error || 'The lists could not be written. Try again, or type them in.' }); if (shown(pg)) draw(); return; }
    if (auto && listsFilled(pg)) { aiState.delete(pg); if (shown(pg)) draw(); return; }   // typed in while it was being written: theirs stay
    for (let i = 1; i <= 4; i++) {
      const l = j.lists[i - 1];
      pg.t['c' + i + 'h'] = l ? String(l.heading || '') : '';
      pg.t['c' + i] = l ? (l.items || []).join('\n').slice(0, 300) : '';
    }
    aiState.set(pg, { msg: 'Written from the listing. Check each item before you print.' });
    if (shown(pg)) draw();
    changed();
  }
  function go(n) { at = n; draw(); }
  tabs.addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    if ('addOpen' in b.dataset) { addBox.hidden = !addBox.hidden; draw(); if (!addBox.hidden) addBox.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
    else go(+b.dataset.go);
  });
  function changed() { dirty = true; touched = true; update(); }

  list.addEventListener('input', e => {
    const c = e.target.closest('.br-page'); if (!c || !e.target.dataset.t) return;
    const pg = pages[+c.dataset.n];
    pg.t[e.target.dataset.t] = e.target.value;
    if (e.target.dataset.t === 'desc' && (shortState.get(pg) || {}).msg) { const st = shortState.get(pg); delete st.msg; const note = document.getElementById('brFit'); if (note) note.textContent = fitText(); }
    changed();
  });
  list.addEventListener('change', e => {
    const c = e.target.closest('.br-page'); if (!c || !('design' in e.target.dataset)) return;
    const n = +c.dataset.n, old = pages[n], nu = blank(e.target.value);
    nu.photos = nu.photos.map((x, i) => old.photos[i] || '');           // the photos stay, as many as the new design takes
    nu.crop = nu.photos.map((x, i) => x ? (old.crop || [])[i] || null : null);
    for (const k of Object.keys(DESIGNS[nu.type].text)) if (old.t[k]) nu.t[k] = old.t[k].slice(0, DESIGNS[nu.type].text[k][1]);
    pages[n] = nu; draw(); changed();
  });
  list.addEventListener('click', e => {
    const c = e.target.closest('.br-page'); if (!c) return;
    const n = +c.dataset.n, b = e.target.closest('button');
    if (!b) return;
    if (b.dataset.move) { const to = n + +b.dataset.move; [pages[n], pages[to]] = [pages[to], pages[n]]; at = to; draw(); changed(); }
    else if ('remove' in b.dataset) { if (!confirm('Remove page ' + (n + 1) + '?')) return; pages.splice(n, 1); at = Math.min(at, Math.max(0, pages.length - 1)); draw(); changed(); }
    else if (b.dataset.slot !== undefined) openPick(n, +b.dataset.slot);
    else if (b.dataset.adjust !== undefined) openCrop(n, +b.dataset.adjust);
    else if ('write' in b.dataset) writeDetails(pages[n], false);
    else if ('shorten' in b.dataset) shorten(pages[n]);
    else if ('unshorten' in b.dataset) { const st = shortState.get(pages[n]) || {}; if (st.was !== undefined) { pages[n].t.desc = st.was; shortState.delete(pages[n]); draw(); changed(); } }
  });
  document.querySelector('.br-add-btns').addEventListener('click', e => {
    const b = e.target.closest('[data-add]'); if (!b || pages.length >= MAX) return;
    pages.push(blank(b.dataset.add)); at = pages.length - 1; addBox.hidden = true; draw(); changed();
    tabs.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  });

  // ── The photo chooser ──
  const tile = p => '<button type="button" class="fl-photo" data-id="' + esc(p.id) + '"><img src="' + esc(p.thumb) + '" alt="" loading="lazy"><i></i></button>';
  function showTab(name) {
    pick.querySelectorAll('.fl-tab').forEach(t => t.classList.toggle('on', t.dataset.tab === name));
    document.getElementById('brPaneMls').hidden = name !== 'mls';
    document.getElementById('brPaneStock').hidden = name !== 'stock';
    document.getElementById('brPaneOwn').hidden = name !== 'own';
    document.getElementById('brPaneLib').hidden = name !== 'lib';
    document.getElementById('brOwnNone').hidden = !!ownBox.querySelector('.fl-photo');
  }
  let pickTab = 'own';   // where the chooser opens: Upload, until the person goes to another tab
  const stockBox = document.getElementById('brStock'), PICKED = () => slot ? [pages[slot[0]].photos[slot[1]]] : [];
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

  // The alert's Upload your own: the chooser on its upload tab, for the first photo of the open page (or of the first page that takes one).
  document.getElementById('brTipGo').addEventListener('click', () => {
    let n = at; if (!pages[n] || !DESIGNS[pages[n].type].photos) n = pages.findIndex(p => DESIGNS[p.type].photos);
    if (n < 0) return;
    if (n !== at) go(n);
    let i = (pages[n].photos || []).findIndex(id => !id || String(id).indexOf('upload:') !== 0); if (i < 0 || i >= DESIGNS[pages[n].type].photos) i = 0;
    openPick(n, i); showTab('own');
  });
  function openPick(n, i) {
    slot = [n, i];
    const cur = pages[n].photos[i];
    document.getElementById('brPickH').textContent = LEAVE ? 'Photo for the ' + SIDES[n].toLowerCase() : 'Photo for page ' + (n + 1) + ', ' + DESIGNS[pages[n].type].name;
    pick.querySelectorAll('.fl-photo').forEach(el => el.classList.toggle('on', el.dataset.id === cur));
    showTab(pickTab);
    if (cur && cur.indexOf('stock:') === 0) { const t = [...stockBox.querySelectorAll('.fl-photo')].find(el => el.dataset.id === cur); const h = t && stockBox.querySelector('.sp-grp[data-grp="' + t.dataset.grp + '"]'); if (h && h.getAttribute('aria-expanded') !== 'true') h.click(); }   // its area open
    pick.hidden = false; document.body.classList.add('br-lock');
  }
  function closePick() { pick.hidden = true; slot = null; document.body.classList.remove('br-lock'); }
  function setPhoto(id) {
    if (!slot) return;
    const pg = pages[slot[0]];
    pg.photos[slot[1]] = id; (pg.crop = pg.crop || [])[slot[1]] = null; at = slot[0];   // a new photo starts in the middle, not zoomed
    closePick(); draw(); changed();
  }
  pick.addEventListener('click', e => {
    if (e.target === pick || e.target.closest('[data-close]')) return closePick();
    if (e.target.closest('[data-clear]')) return setPhoto('');
    const t = e.target.closest('[data-tab]'); if (t) { pickTab = t.dataset.tab; return showTab(pickTab); }
    const p = e.target.closest('.fl-photo'); if (p) setPhoto(p.dataset.id);
  });
  document.addEventListener('keydown', e => {
    if (!view.hidden && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) { const to = at + (e.key === 'ArrowLeft' ? -1 : 1); if (to >= 0 && to < pages.length) go(to); return; }
    if (e.key !== 'Escape') return;
    if (!pick.hidden) closePick(); else if (!cropBox.hidden) closeCrop(); else if (!view.hidden) closeView();
  });

  // ── Adjust: drag to move, the slider to zoom (the renderer's rule: object-position plus a scale about the same point) ──
  const cropBox = document.getElementById('brCrop'), cropView = document.getElementById('brCropView'), cropImg = document.getElementById('brCropImg'), cropZoom = document.getElementById('brCropZoom');
  let crop = null;   // { n, i, c: [x, y, zoom], el: the same photo in the preview }
  const paint = (img, c) => { if (!img) return; const p = c[0] + '% ' + c[1] + '%'; img.style.objectPosition = p; img.style.transformOrigin = p; img.style.transform = c[2] > 1 ? 'scale(' + c[2] + ')' : ''; };
  const previewBox = (n, i) => { const d = frame.contentDocument, pg = d && d.querySelectorAll('.page')[n]; return pg ? pg.querySelector('.ph[data-ph="' + i + '"]') : null; };
  async function openCrop(n, i) {
    const pg = pages[n], id = pg.photos[i]; if (!id) return;
    if (stale) { clearTimeout(timer); await render(); }
    const box = previewBox(n, i), w = box ? box.offsetWidth : 4, h = box ? box.offsetHeight : 3;
    const maxW = Math.min(700, window.innerWidth - 72), maxH = Math.max(160, window.innerHeight - 300);
    const k = Math.min(maxW / w, maxH / h);
    cropView.style.width = Math.round(w * k) + 'px'; cropView.style.height = Math.round(h * k) + 'px';
    crop = { n, i, c: ((pg.crop || [])[i] || [50, 50, 1]).slice(), el: box ? box.querySelector('img') : null, was: JSON.stringify((pg.crop || [])[i] || null) };
    cropImg.src = larges[id] || thumbs[id] || '';
    cropZoom.value = crop.c[2]; paint(cropImg, crop.c);
    document.getElementById('brCropH').textContent = LEAVE ? 'Adjust the photo on the ' + SIDES[n].toLowerCase() : 'Adjust the photo on page ' + (n + 1);
    cropBox.hidden = false; document.body.classList.add('br-lock');
  }
  function setCrop(c) {
    c = [Math.round(Math.max(0, Math.min(100, c[0])) * 10) / 10, Math.round(Math.max(0, Math.min(100, c[1])) * 10) / 10, Math.round(Math.max(1, Math.min(3, c[2])) * 100) / 100];
    crop.c = c; paint(cropImg, c); paint(crop.el, c);   // the preview follows as it moves
    const pg = pages[crop.n]; (pg.crop = pg.crop || [])[crop.i] = (c[0] === 50 && c[1] === 50 && c[2] === 1) ? null : c;
  }
  function closeCrop() {
    if (!crop) return;
    const moved = JSON.stringify((pages[crop.n].crop || [])[crop.i] || null) !== crop.was;
    cropBox.hidden = true; crop = null; document.body.classList.remove('br-lock');
    if (moved) changed();
  }
  let grab = null;
  cropView.addEventListener('pointerdown', e => { if (!crop) return; e.preventDefault(); try { cropView.setPointerCapture(e.pointerId); } catch (x) {} grab = { x: e.clientX, y: e.clientY, c: crop.c.slice() }; cropView.classList.add('drag'); });
  cropView.addEventListener('pointermove', e => {
    if (!grab || !crop || !cropImg.naturalWidth) return;
    const W = cropView.clientWidth, H = cropView.clientHeight, s = Math.max(W / cropImg.naturalWidth, H / cropImg.naturalHeight), z = grab.c[2];
    const ox = cropImg.naturalWidth * s * z - W, oy = cropImg.naturalHeight * s * z - H;   // how far the photo reaches past the box
    setCrop([ox > 1 ? grab.c[0] - (e.clientX - grab.x) / ox * 100 : grab.c[0], oy > 1 ? grab.c[1] - (e.clientY - grab.y) / oy * 100 : grab.c[1], z]);
  });
  ['pointerup', 'pointercancel'].forEach(ev => cropView.addEventListener(ev, () => { grab = null; cropView.classList.remove('drag'); }));
  cropView.addEventListener('wheel', e => { if (!crop) return; e.preventDefault(); setCrop([crop.c[0], crop.c[1], crop.c[2] - e.deltaY * .002]); cropZoom.value = crop.c[2]; }, { passive: false });
  cropZoom.addEventListener('input', () => { if (crop) setCrop([crop.c[0], crop.c[1], +cropZoom.value]); });
  cropBox.addEventListener('click', e => { if (e.target === cropBox || e.target.closest('[data-close]')) closeCrop(); });
  async function upload(file) {
    if (!file) return;
    drop.classList.add('busy'); dropMsg.textContent = 'Uploading ' + file.name + '…';
    const fd = new FormData(); fd.append('csrf_token', f('csrf_token').value); fd.append('photo', file);
    let j = {};
    try { j = await (await fetch(UPLOAD, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); }
    catch (e) { j = { error: 'The upload did not go through. Please try again.' }; }
    drop.classList.remove('busy'); fileIn.value = '';
    dropMsg.innerHTML = (j.error ? esc(j.error) + ' ' : '') + 'Drop a photo here, or <label class="sp-link" for="brFile">choose one</label>.';
    if (j.error) return;
    thumbs[j.id] = j.thumb; larges[j.id] = j.large || j.thumb;
    ownBox.insertAdjacentHTML('afterbegin', tile({ id: j.id, thumb: j.thumb }));
    setPhoto(j.id);   // a new upload goes in the box the chooser was opened for
  }
  fileIn.addEventListener('change', e => upload(e.target.files[0]));
  ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
  ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
  drop.addEventListener('drop', e => upload(e.dataTransfer.files[0]));

  // ── The listing: its photos, its description, its QR choices ──
  function fillQr(l, keep) {
    const was = keep !== undefined ? keep : qrSel.value;
    qrSel.innerHTML = Object.entries(QR[l.id] || {}).map(([k, v]) => '<option value="' + esc(k) + '">' + esc(v) + '</option>').join('');
    if (was && (QR[l.id] || {})[was] !== undefined) qrSel.value = was;
    showQr();
  }
  function showQr() {
    const on = qrSel.value === 'custom', v = f('qr_url').value.trim();
    document.getElementById('brQrUrlWrap').hidden = !on;
    const full = /^[a-z][a-z0-9+.-]*:\/\//i.test(v) ? v : 'https://' + v;
    document.getElementById('brQrNote').textContent = !on || v === '' ? (on ? 'Type the full address the code should open.' : '')
      : (/^https:\/\/[a-z0-9]([a-z0-9.-]*[a-z0-9])?\.[a-z]{2,}([\/?#:].*)?$/i.test(full) ? '' : 'That is not an address a code can open. It should look like https://example.com/page');
  }
  async function loadListing(fresh) {
    const l = listing(); if (!l) return;
    mlsBox.innerHTML = '<div class="sp-wait">Loading photos…</div>';
    const u = new URL(PHOTOS, location.origin); u.searchParams.set('listing', l.id); u.searchParams.set('stock', '1');
    let j = { photos: [] };
    try { j = await (await fetch(u, { credentials: 'same-origin' })).json(); } catch (e) {}
    const all = j.photos || [], mls = all.filter(p => !p.own && !p.stock);
    stockBox.innerHTML = stockHtml(all.filter(p => p.stock));
    thumbs = {}; larges = {}; all.forEach(p => { thumbs[p.id] = p.thumb; larges[p.id] = p.large || p.thumb; });
    remarks = j.remarks || '';
    mlsBox.innerHTML = mls.length ? mls.map(tile).join('') : '<div class="sp-wait">This listing has no photos in the feed yet. Use Stock Photos or upload your own.</div>';
    ownBox.innerHTML = all.filter(p => p.own).map(tile).join('');
    if (fresh) { pages = starter(l, mls); at = 0; dirty = false; touched = false; }
    else pages.forEach(pg => { pg.photos = pg.photos.map(id => thumbs[id] ? id : ''); pg.crop = pg.photos.map((id, i) => id ? (pg.crop || [])[i] || null : null); });   // a saved photo that is no longer offered leaves its box empty
    draw(); update();
  }

  // ── The preview: one page at a time ──
  function show(n) {
    at = Math.max(0, Math.min(n, Math.max(0, pages.length - 1)));
    const k = stage.clientWidth / PW;
    frame.style.transform = 'translateY(' + (-at * (PH + GAP) * k) + 'px) scale(' + k + ')';
    frame.style.height = (Math.max(1, pages.length) * (PH + GAP)) + 'px';
    stage.style.height = Math.round(PH * k) + 'px';
    document.getElementById('brAt').textContent = pages.length ? (LEAVE ? SIDES[at] : 'Page ' + (at + 1) + ' of ' + pages.length) : '';
    document.getElementById('brPrev').disabled = at <= 0;
    document.getElementById('brNext').disabled = at >= pages.length - 1;
    if (!view.hidden) sizeView();
  }

  // ── The page, large: the same document as the preview, as big as the window allows ──
  const view = document.getElementById('brView'), viewStage = document.getElementById('brViewStage'), viewFrame = document.getElementById('brViewFrame');
  let lastHtml = '';
  function sizeView() {
    const k = Math.max(.2, Math.min((window.innerWidth - 48) / PW, (window.innerHeight - 110) / PH));
    viewStage.style.width = Math.round(PW * k) + 'px'; viewStage.style.height = Math.round(PH * k) + 'px';
    viewFrame.style.height = (Math.max(1, pages.length) * (PH + GAP)) + 'px';
    viewFrame.style.transform = 'translateY(' + (-at * (PH + GAP) * k) + 'px) scale(' + k + ')';
    document.getElementById('brViewAt').textContent = pages.length ? (LEAVE ? SIDES[at] : 'Page ' + (at + 1) + ' of ' + pages.length) : '';
    document.getElementById('brViewPrev').disabled = at <= 0;
    document.getElementById('brViewNext').disabled = at >= pages.length - 1;
  }
  function openView() { if (!pages.length) return; view.hidden = false; document.body.classList.add('br-lock'); viewFrame.srcdoc = lastHtml; sizeView(); }
  function closeView() { view.hidden = true; document.body.classList.remove('br-lock'); }
  document.getElementById('brBig').addEventListener('click', openView);
  document.getElementById('brViewPrev').addEventListener('click', () => go(at - 1));
  document.getElementById('brViewNext').addEventListener('click', () => go(at + 1));
  view.addEventListener('click', e => { if (e.target === view || e.target.closest('[data-close]')) closeView(); });
  window.addEventListener('resize', () => { if (!view.hidden) sizeView(); });
  document.getElementById('brPrev').addEventListener('click', () => go(at - 1));
  document.getElementById('brNext').addEventListener('click', () => go(at + 1));
  let timer, seq = 0, stale = false;   // stale: the preview is behind the form
  function update() { f('doc').value = JSON.stringify({ pages }); stale = true; clearTimeout(timer); timer = setTimeout(render, 350); }
  async function render() {
    const n = ++seq; busy.classList.add('on');
    try {
      const r = await fetch(RENDER, { method: 'POST', body: new FormData(form), credentials: 'same-origin' });
      const html = await r.text();
      if (n === seq) { lastHtml = html; if (!view.hidden) viewFrame.srcdoc = html; await new Promise(done => { frame.onload = done; frame.srcdoc = html; setTimeout(done, 4000); }); stale = false;
        if (LEAVE) { try { await frame.contentDocument.fonts.ready; } catch (e) {} checkFit(); } }
    } catch (e) {}
    finally { if (n === seq) busy.classList.remove('on'); }
  }

  // ── Save (a Saved Design, on the Templates page) ──
  async function save() {
    const l = listing(), btn = document.getElementById('brSave');
    f('doc').value = JSON.stringify({ pages });
    const fd = new FormData(form);
    const cover = pages.find(p => p.type === 'cover'), first = pages.map(p => p.photos.find(Boolean)).find(Boolean);
    fd.append('design_tool', TOOL); fd.append('design_id', savedId);
    fd.append('design_name', (cover && cover.t.title) || (l ? l.headline || l.address : (LEAVE ? 'Leave-Behind' : 'Brochure')));
    fd.append('design_thumb', first && thumbs[first] ? thumbs[first] : '');
    btn.disabled = true; msg.textContent = 'Saving…';
    let j = {};
    try { j = await (await fetch(SAVE, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); }
    catch (e) { j = { error: 'That could not be saved. Please try again.' }; }
    btn.disabled = false;
    if (j.error || !j.id) { msg.textContent = j.error || 'That could not be saved. Please try again.'; return; }
    savedId = j.id; dirty = false;
    const u = new URL(location.href); u.searchParams.set('open', j.id); history.replaceState(null, '', u);
    msg.textContent = 'Saved as "' + j.name + '". ' + <?= json_encode($br_saved_where ?? 'It is under Saved Designs on the Templates page.') ?>;
  }
  document.getElementById('brSave').addEventListener('click', save);
  window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

  // ── Wiring ──
  let lastListing = f('listing').value;
  form.addEventListener('input', e => {
    if (e.target.name === 'listing') {
      if (touched && !confirm('Start over with this listing? The pages you have made will be replaced.')) { f('listing').value = lastListing; return; }
      lastListing = f('listing').value; fillQr(listing()); loadListing(true); return;
    }
    if (e.target.name === 'qr' || e.target.name === 'qr_url') showQr();
    if (e.target.name && e.target.name !== 'doc') { dirty = true; update(); }
  });
  form.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') e.preventDefault(); });
  form.addEventListener('submit', () => { f('doc').value = JSON.stringify({ pages }); busy.classList.add('on'); setTimeout(() => busy.classList.remove('on'), 20000); });
  new ResizeObserver(() => show(at)).observe(stage);

  if (SAVED) {
    const s = SAVED.form;
    if (LISTINGS.some(l => l.id === s.listing)) f('listing').value = s.listing;
    lastListing = f('listing').value;
    ['agent_name', 'agent_phone', 'agent_email', 'qr_url'].forEach(k => { if (typeof s[k] === 'string') f(k).value = s[k]; });
    fillQr(listing(), s.qr || '');
    try { pages = (JSON.parse(s.doc || '{}').pages || []).filter(p => p && DESIGNS[p.type]).slice(0, MAX)
            .map(p => ({ type: p.type, photos: blank(p.type).photos.map((x, i) => (p.photos || [])[i] || ''), crop: (p.crop || []).slice(), t: Object.assign({}, p.t || {}), ...(p.ai ? { ai: 1 } : {}) })); } catch (e) { pages = []; }
    const whole = !LEAVE ? pages.every(p => !DESIGNS[p.type].only) : (pages.length === 2 && pages[0].type === 'cover' && pages[1].type === 'back');
    touched = whole;
    loadListing(!whole);   // a saved form that is not this tool's shape starts fresh from the listing
  } else {
    fillQr(listing());
    loadListing(true);
  }
})();
</script>
<?php endif;
