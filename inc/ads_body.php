<?php
/**
 * inc/ads_body.php — the Digital Ads builder (prototype, 2026-11-09; seven
 * sizes since 2026-11-11; the Layout choice, Full Bleed or Classic, since
 * 2026-11-18): the layout and size switches, the listing, then one card a
 * slide with that slide's preview just above its text (2026-11-28; one size
 * in view: the slide at that size; All sizes: the slide at every size), and
 * beside them the photo tools, which follow the page down. Nothing is drawn
 * here but the controls: each preview is ad_render.php's HTML in an iframe,
 * never shown larger than life.
 *
 * Expects: $ctx (the admin's social context), $csrf, $ad_listings
 * (plan_listings()), $ad_agents (plan_agents()), $ad_phones
 * (ads_agent_phones()), the endpoint URLs ($render_url, $export_url,
 * $photos_url, $upload_url, $delete_url).
 *
 * The photo picker (2026-11-28, Nikki: "separate the listing photos from
 * uploaded photos and stock library photos"): three kinds under folding
 * headers, the listing's own (open), Your photos (open once one is in use or
 * just added) and the stock library by area (every area shut until she opens
 * it); a drop zone adds her own, which are the Instagram tools' uploads.
 */
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$kinds = ads_frame_kinds();
$boxes = ads_size_boxes();
$style_list = [];   // key => {name, sizes}: the layouts (inc/ads_styles.php) and the sizes each is built for
foreach (ads_styles() as $k => $t) $style_list[$k] = ['name' => $t, 'sizes' => ads_style_sizes($k)];
?>
  <form id="adForm" class="ad-form" method="post" action="<?= $e($export_url) ?>" autocomplete="off">
    <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>">
    <input type="hidden" name="size" value="970x250">
    <input type="hidden" name="style" value="<?= $e(ADS_STYLE_DEFAULT) ?>">
    <?php foreach ($boxes as $k => $b): /* Classic's Photo size for each ad size, a per cent of the designed photo */ ?><input type="hidden" name="psize[<?= $e($k) ?>]" value="100"><?php endforeach; ?>
    <?php foreach ($kinds as $k => $t): foreach (['', '2'] as $sfx): ?>
    <input type="hidden" name="photo<?= $sfx ?>[<?= $e($k) ?>]" value=""><input type="hidden" name="zoom<?= $sfx ?>[<?= $e($k) ?>]" value="1"><input type="hidden" name="fx<?= $sfx ?>[<?= $e($k) ?>]" value="50"><input type="hidden" name="fy<?= $sfx ?>[<?= $e($k) ?>]" value="50">
    <?php endforeach; endforeach; ?>

    <div class="ad-bar">
      <div class="ad-pills" id="adStyles">
        <span class="ad-pills-l">Layout</span>
        <?php foreach ($style_list as $k => $st): ?>
        <button type="button" class="ad-pill<?= $k === ADS_STYLE_DEFAULT ? ' on' : '' ?>" data-style="<?= $e($k) ?>"><?= $e($st['name']) ?></button>
        <?php endforeach; ?>
      </div>
      <div class="ad-pills" id="adSizes">
        <button type="button" class="ad-pill on" data-size="all">All sizes</button>
        <?php foreach ($boxes as $k => $b): ?>
        <button type="button" class="ad-pill" data-size="<?= $e($k) ?>" title="<?= $e($b['name']) ?>"><?= $e(str_replace('x', ' × ', $k)) ?></button>
        <?php endforeach; ?>
      </div>
    </div>

    <section class="sp-step">
      <h2 class="sp-step-h">Listing</h2>
      <div class="ad-listing-row">
        <label class="sp-field">Which listing (every Mont Haus listing in the feed)
          <select name="listing" id="adListing">
            <?php $first = true; foreach (plan_listing_groups($ad_listings) as $gname => $group): ?>
            <optgroup label="<?= $e($gname) ?>">
              <?php foreach ($group as $l): ?>
              <option value="<?= $e($l['id']) ?>" <?php [$ag1, $ag2] = ads_agents_for_listing($conn, $l, $ad_agents); ?>data-agent="<?= (int)$ag1 ?>" data-agent2="<?= (int)$ag2 ?>" data-prefix="<?= $e(ads_prefix_for_listing($l)) ?>"<?= $first ? ' selected' : '' ?>><?= $e(implode('  ·  ', array_filter([($l['address'] !== '' ? $l['address'] : 'Address withheld') . ', ' . $l['city'], $l['price_text'], social_status_words((string)$l['status']), $l['agent']]))) ?></option>
              <?php $first = false; endforeach; ?>
            </optgroup>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="sp-field">File name prefix (the outlet; blank = none)
          <input name="prefix" value="" maxlength="12" placeholder="ADN, VD">
        </label>
        <label class="sp-field">Seconds per slide
          <input type="number" name="hold" value="4" min="2" max="8" step="0.5">
        </label>
      </div>
    </section>

    <?php // One card a slide, its preview just above its text (Nikki, 2026-11-28: "have the Text cards broken up by Slide with the
          // preview just above, so as I'm editing and resizing the headshots etc I get a visual of what's happening without
          // having to continuously scroll up and down"). The photo tools keep to the right and follow the page down. ?>
    <div class="ad-grid">
      <div class="ad-col" id="adSlideCol">
        <section class="sp-step ad-slide" data-kind="headline">
          <h2 class="sp-step-h"><i class="ad-slide-n">Slide 1</i> Headline</h2>
          <div class="ad-stages" data-kind="headline"></div>
          <label class="sp-field">Headline (Enter for a second line; blank = the address)
            <textarea name="headline" rows="2" maxlength="90" placeholder="Beautifully Renovated&#10;at Simba Run"></textarea>
          </label>
          <p class="sp-note" style="margin-top:10px">The strips set the headline on one line.</p>
        </section>

        <section class="sp-step ad-slide" data-kind="price">
          <h2 class="sp-step-h"><i class="ad-slide-n">Slide 2</i> Headline + price</h2>
          <label class="sp-check"><input type="checkbox" name="frame_price" value="1" checked> Use this slide: a second headline and the price</label>
          <div class="ad-only-price">
            <div class="ad-stages" data-kind="price"></div>
            <div class="sp-two">
              <label class="sp-field">Headline (blank = the price leads)
                <textarea name="headline2" rows="2" maxlength="90" placeholder="Desirable Location,&#10;Priced to Sell"></textarea>
              </label>
              <label class="sp-field">Price text (blank = the list price)
                <input name="price" maxlength="40" placeholder="Now $1,725,000">
              </label>
            </div>
            <p class="sp-note" style="margin-top:10px">The 320 × 50 has room for two lines only: this slide always leads with the price there.</p>
          </div>
        </section>

        <section class="sp-step ad-slide" data-kind="agent">
          <h2 class="sp-step-h"><i class="ad-slide-n">Slide 3</i> Presented by</h2>
          <label class="sp-check"><input type="checkbox" name="frame_agent" value="1" checked> Use this slide: the broker(s) with headshot, name and phone</label>
          <?php // Slide 3 is hers to edit (2026-11-28): the brokers, the text above the names, each name and phone as they read on the
                // ad, the website text, and the headshots. ?>
          <input type="hidden" name="pb_form" value="1">
          <div class="ad-only-agent">
            <div class="ad-stages" data-kind="agent"></div>
            <div class="sp-two">
              <label class="sp-field">Broker
              <select name="agent" id="adAgent">
                  <option value="0">None</option>
                  <?php foreach ($ad_agents as $a): ?>
                  <option value="<?= (int)$a['id'] ?>" data-name="<?= $e($a['name']) ?>" data-phone="<?= $e($ad_phones[$a['id']] ?? '') ?>"><?= $e($a['name']) ?><?= isset($ad_phones[$a['id']]) ? ' · ' . $e($ad_phones[$a['id']]) : ' · no phone on the profile' ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label class="sp-field">Second broker (optional)
              <select name="agent2">
                  <option value="0">None</option>
                  <?php foreach ($ad_agents as $a): ?>
                  <option value="<?= (int)$a['id'] ?>" data-name="<?= $e($a['name']) ?>" data-phone="<?= $e($ad_phones[$a['id']] ?? '') ?>"><?= $e($a['name']) ?><?= isset($ad_phones[$a['id']]) ? ' · ' . $e($ad_phones[$a['id']]) : ' · no phone on the profile' ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
            </div>
            <div class="ad-heads">
              <label class="sp-check"><input type="checkbox" name="pb_heads" value="1" checked> Show the headshot(s)</label>
              <div class="sp-ranges" style="grid-template-columns:1fr">
                <label class="sp-range">Headshot size <input type="range" name="pb_head_size" min="50" max="140" step="5" value="100"><output>100%</output></label>
              </div>
            </div>
            <div class="sp-two">
              <label class="sp-field">Text above the name (blank = none)
                <input name="pb_label" value="Presented by" maxlength="40">
              </label>
              <label class="sp-field">Website text (blank = none)
                <input name="pb_site" value="monthaus.com" maxlength="50">
              </label>
            </div>
            <div class="sp-two">
              <label class="sp-field">Name as it reads (blank = the broker's)
                <input name="pb_name[1]" maxlength="60" placeholder="Name">
              </label>
              <label class="sp-field">Phone as it reads (blank = the broker's)
                <input name="pb_phone[1]" maxlength="40" placeholder="Phone">
              </label>
            </div>
            <div class="sp-two">
              <label class="sp-field">Second name (blank = the second broker's)
                <input name="pb_name[2]" maxlength="60" placeholder="Name">
              </label>
              <label class="sp-field">Second phone
                <input name="pb_phone[2]" maxlength="40" placeholder="Phone">
              </label>
            </div>
            <p class="sp-note" style="margin-top:10px">A team's listing starts with the team's first two brokers. The smallest sizes leave out the text above the name and the website text.</p>
          </div>
        </section>

        <section class="sp-step">
          <h2 class="sp-step-h">Download</h2>
          <div class="sp-actions">
            <button type="submit" class="sp-btn" name="export" value="all">Download all sizes (ZIP)</button>
            <button type="submit" class="sp-btn sp-btn-soft ad-one" name="export" value="gif">Download GIF</button>
            <button type="submit" class="sp-btn sp-btn-soft ad-one" name="export" value="slides">Download slides (JPG, 2x)</button>
            <button type="button" class="sp-btn sp-btn-soft ad-one" id="adProbe">Check GIF size</button>
          </div>
          <p class="sp-help" id="adSize"></p>
        </section>
      </div>

      <div class="ad-col ad-side">
        <section class="sp-step">
          <h2 class="sp-step-h">Photos</h2>
          <div class="ad-pills ad-for" id="adSlides">
            <span class="ad-pills-l">Photo for</span>
            <?php $n = 1; foreach ($kinds as $k => $t): ?>
            <button type="button" class="ad-pill<?= $k === 'headline' ? ' on' : '' ?>" data-kind="<?= $e($k) ?>"><b><?= $n++ ?></b> <?= $e($t) ?></button>
            <?php endforeach; ?>
          </div>
          <p class="sp-note">Choose the slide, then a photo for it: one of the listing's, one of your own, or one from the stock library. Drag and zoom to frame it; the framing carries to every size.</p>
          <div class="sp-look" id="adSide">
            <span class="sp-look-l">Which photo</span>
            <label class="sp-pillopt"><input type="radio" name="_side" value="" checked><span>Left</span></label>
            <label class="sp-pillopt"><input type="radio" name="_side" value="2"><span>Right (970 × 90 and Impact)</span></label>
          </div>
          <?php // Classic's Photo size (2026-11-28): a slider for the size in view, every size together on All sizes. The three
                // Half / More photo / Most photo pills it replaces moved the marquee alone. ?>
          <div class="ad-grad" id="adShare">
            <span class="sp-look-l" id="adPsizeL">Photo size</span><b class="ad-psize-out" id="adPsizeOut"></b><button type="button" class="ad-grad-reset" id="adPsizeReset" hidden>Reset</button>
            <div class="sp-ranges" style="grid-template-columns:1fr">
              <label class="sp-range">Smaller <input type="range" id="adPsize" min="60" max="150" step="1" value="100"> Larger</label>
              <?php // How much of the ad the photo takes, in plain fractions (Nikki, 2026-11-28: "a way to see when I hit 50% or 33% of the width"):
                    // a click sets it exactly, and the slider catches on each as it passes. Drawn by psizeSync() for the size in view. ?>
              <div class="ad-marks" id="adMarks"></div>
            </div>
          </div>
          <div class="sp-framing" style="margin-top:14px">
            <div class="sp-framer empty ad-framer" id="adFramer"><img id="adFramerImg" alt="" draggable="false"><span class="sp-framer-hint">Drag to move</span></div>
            <label class="sp-zoom">Zoom <input type="range" id="adZoom" min="1" max="3" step="0.02" value="1"></label>
          </div>
          <?php // Full Bleed's gradient behind the text (2026-11-28): how far it reaches and how dark it is, for the whole ad. ?>
          <div class="ad-grad" id="adGrad">
            <span class="sp-look-l">Gradient behind the text</span><button type="button" class="ad-grad-reset" id="adGradReset" hidden>Reset</button>
            <div class="sp-ranges">
              <label class="sp-range">Size <input type="range" name="scrim_size" min="40" max="160" step="5" value="100"><output>100%</output></label>
              <label class="sp-range">Strength <input type="range" name="scrim_strength" min="0" max="150" step="5" value="100"><output>100%</output></label>
            </div>
          </div>
          <div class="sp-photos ad-photos" id="adPhotos"><div class="sp-wait">Loading photos…</div></div>
          <div class="sp-drop" id="adDrop">
            <span id="adDropMsg">Drop a photo of your own here, or <label class="sp-link" for="adFile">choose one</label>.</span>
            <input type="file" id="adFile" accept="image/jpeg,image/png,image/webp,image/*" hidden>
          </div>
          <label class="sp-field" id="adTexture" style="margin-top:14px">Panel texture (ghosted behind the text)
            <select name="texture">
              <?php foreach (ads_textures() as $k => $t): ?>
              <option value="<?= $e($k) ?>"<?= $k === ADS_TEXTURE_DEFAULT ? ' selected' : '' ?>><?= $e($t) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </section>

      </div>
    </div>
  </form>

<script>
(function () {
  const form = document.getElementById('adForm');
  const f = n => form.querySelector('[name="' + n + '"]');
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const RENDER = <?= json_encode($render_url) ?>, EXPORT = <?= json_encode($export_url) ?>, PHOTOS = <?= json_encode($photos_url) ?>;
  const UPLOAD = <?= json_encode($upload_url) ?>, DELETE_URL = <?= json_encode($delete_url) ?>;
  const KINDS = <?= json_encode(array_keys($kinds)) ?>, KIND_NAMES = <?= json_encode($kinds) ?>;
  const SIZES = <?= json_encode($boxes) ?>;   // key → {name, w, h, layout, pw (0 = from the Photo width choice), ph}
  const STYLES = <?= json_encode($style_list) ?>;   // key → {name, sizes}
  const stylePills = document.getElementById('adStyles');
  let style = <?= json_encode(ADS_STYLE_DEFAULT) ?>;   // the layout: bleed (Full Bleed, the photo is the whole ad) or classic
  const slideCol = document.getElementById('adSlideCol'), sizePills = document.getElementById('adSizes'), slidePills = document.getElementById('adSlides');
  const stagesOf = k => form.querySelector('.ad-stages[data-kind="' + k + '"]');   // a slide's previews, in its own card
  const photos = document.getElementById('adPhotos'), sideRow = document.getElementById('adSide');
  const framer = document.getElementById('adFramer'), fimg = document.getElementById('adFramerImg'), zoomCtl = document.getElementById('adZoom');
  const sizeOut = document.getElementById('adSize');
  let mode = '970x250', act = 'headline', tiles = [];   // one size to start: its preview and its text fit a screen together
  const agentTouched = { agent: false, agent2: false };   // a broker chosen by hand stays when the listing changes
  let prefixTouched = false;                               // and so does a prefix typed by hand
  const openGroups = new Set(['Listing photos']);   // the folding headers that are open; the stock library's areas start shut
  const HELP = {
    all: 'All sizes: one ZIP with a GIF for every size this layout has, each kept under 1 MB, and a list of what each weighs. It takes up to a minute. Pick one size above to download it alone, as a GIF or as 2x JPG slides for Photoshop.',
    one: 'The GIF loops, each slide held the seconds above, and is kept under 1 MB by dropping colors. The slides ZIP holds each slide at twice the size as a JPG, for Photoshop. Each takes about ten seconds.',
  };

  // ── Which slides are on; which photo (left or right) the tiles and the framer work on ──
  // Slide 3 is on when it is ticked and a broker is chosen.
  const anyone = () => f('agent').value !== '0' || f('agent2').value !== '0';
  const on = k => k === 'headline' || (k === 'price' ? f('frame_price').checked : (f('frame_agent').checked && anyone()));
  const visible = () => KINDS.filter(on);
  const cur = () => mode === 'all' ? '970x250' : mode;                      // the size the framer is shaped for
  const sizesNow = () => STYLES[style].sizes;
  const twoSided = () => style === 'classic' && (mode === 'all' || SIZES[mode].layout === 'tri');   // Classic's sizes with a photo either side of the panel
  const side = () => twoSided() ? (form.querySelector('input[name="_side"]:checked') || {}).value || '' : '';
  const fld = (n, k) => f(n + side() + '[' + (k || act) + ']');

  // ── The previews: each slide's, in its own card above its text. One size in view: that slide at that size. All sizes:
  // that slide at every size, the wide ones first, each at the same scale so they compare. ──
  const orderAll = () => { const z = sizesNow(); return z.filter(k => SIZES[k].w >= 700).concat(z.filter(k => SIZES[k].w < 700)); };
  function buildStages() {
    KINDS.forEach(k => {
      const el = stagesOf(k), isOn = on(k);
      const sig = isOn ? style + '|' + mode : (k === 'agent' && f('frame_agent').checked ? 'nobody' : 'off');
      if (el.dataset.sig === sig) return;   // the same previews as before: only their content changes
      el.dataset.sig = sig;
      if (!isOn) { el.innerHTML = sig === 'nobody' ? '<p class="ad-stage-none">Choose a broker below to see this slide.</p>' : ''; return; }
      el.innerHTML = (mode === 'all' ? orderAll() : [mode]).map(z => {
        const b = SIZES[z];
        return '<div class="ad-stage" data-size="' + z + '" data-kind="' + k + '"' + (mode === 'all' ? ' title="Click to work on this size"' : '') + '>'
             + (mode === 'all' ? '<div class="ad-stage-l">' + esc(b.name) + '  ·  ' + z.replace('x', ' × ') + '</div>' : '')
             + '<div class="ad-stage-box"><iframe title="Preview" width="' + b.w + '" height="' + b.h + '" style="width:' + b.w + 'px;height:' + b.h + 'px" scrolling="no"></iframe><div class="ad-busy"></div></div></div>';
      }).join('');
    });
    scale(); render();
  }
  // update(kind) redraws one slide's previews (its own text changed), update() every slide's.
  let timer; const dirty = new Set();
  function update(k) {
    (k ? [k] : KINDS).forEach(x => dirty.add(x));
    clearTimeout(timer); timer = setTimeout(() => { const ks = Array.from(dirty); dirty.clear(); render(ks); }, 250);
  }
  async function render(ks) {
    const vis = visible();
    await Promise.all(Array.from(form.querySelectorAll('.ad-stage')).filter(s => !ks || ks.includes(s.dataset.kind)).map(async s => {
      const i = vis.indexOf(s.dataset.kind); if (i < 0) return;
      const n = s._seq = (s._seq || 0) + 1;   // a later request for the same preview wins
      const busy = s.querySelector('.ad-busy'); busy.classList.add('on');
      try {
        const fd = new FormData(form); fd.set('size', s.dataset.size); fd.set('frame', String(i));
        const r = await fetch(RENDER, { method: 'POST', body: fd, credentials: 'same-origin' });
        const html = await r.text();
        if (n === s._seq && s.isConnected) s.querySelector('iframe').srcdoc = html;
      } catch (e) { /* the previous preview stays */ }
      finally { if (n === s._seq) busy.classList.remove('on'); }
    }));
  }
  function scale() {
    KINDS.forEach(k => {
      const el = stagesOf(k), colW = el.clientWidth; if (!colW) return;
      const s0 = Math.min(1, colW / 970);   // All sizes: one scale for every size, the marquee filling the column; the Impact fits the column
      el.querySelectorAll('.ad-stage').forEach(s => {
        const b = SIZES[s.dataset.size], w = Math.min(colW, mode === 'all' ? Math.round(b.w * s0) : b.w);   // never larger than life
        s.style.width = w + 'px';
        s.querySelector('iframe').style.transform = 'scale(' + (w / b.w) + ')';
        s.querySelector('.ad-stage-box').style.height = Math.round(b.h * w / b.w) + 'px';
      });
    });
  }
  new ResizeObserver(scale).observe(slideCol);

  // ── Size and slide ──
  function setMode(m) {
    if (m !== 'all' && !sizesNow().includes(m)) m = 'all';   // a size this layout is not built for
    mode = m;
    sizePills.querySelectorAll('.ad-pill').forEach(p => { p.classList.toggle('on', p.dataset.size === m); p.disabled = p.dataset.size !== 'all' && !sizesNow().includes(p.dataset.size); });
    f('size').value = cur();
    form.querySelectorAll('.ad-one').forEach(b => b.disabled = m === 'all');
    sideRow.hidden = !twoSided();
    sizeOut.textContent = m === 'all' ? HELP.all : HELP.one; sizeOut.classList.remove('bad');
    slideCol.classList.toggle('one', m !== 'all');   // one size: each preview keeps in view above its text
    psizeSync(); shapeFramer(); buildStages(); setActive(act);
  }
  function setStyle(k) {
    style = k;
    f('style').value = k;
    stylePills.querySelectorAll('.ad-pill').forEach(p => p.classList.toggle('on', p.dataset.style === k));
    // The Photo size slider and the panel texture are Classic's: Full Bleed has no panel.
    document.getElementById('adShare').hidden = k !== 'classic'; document.getElementById('adTexture').hidden = k !== 'classic';
    document.getElementById('adGrad').hidden = k !== 'bleed';   // and the gradient is Full Bleed's
    setMode(mode);
  }
  stylePills.addEventListener('click', e => { const p = e.target.closest('.ad-pill'); if (p) setStyle(p.dataset.style); });
  // The slide in hand: the one the photo tools work on. Its card is marked; a card that is off says so.
  function setActive(k) {
    if (!on(k)) k = 'headline';
    act = k;
    const vis = visible();
    slidePills.querySelectorAll('.ad-pill').forEach(p => { p.classList.toggle('on', p.dataset.kind === k); p.hidden = !on(p.dataset.kind); });
    vis.forEach((v, i) => { const p = slidePills.querySelector('[data-kind="' + v + '"] b'); if (p) p.textContent = i + 1; });
    form.querySelectorAll('.ad-slide').forEach(c => {
      const i = vis.indexOf(c.dataset.kind);
      c.classList.toggle('act', c.dataset.kind === k); c.classList.toggle('off', i < 0);
      c.querySelector('.ad-slide-n').textContent = i < 0 ? 'Off' : 'Slide ' + (i + 1);
    });
    framerLoad(); paintBadges();
  }
  sizePills.addEventListener('click', e => { const p = e.target.closest('.ad-pill'); if (p) setMode(p.dataset.size); });
  slidePills.addEventListener('click', e => { const p = e.target.closest('.ad-pill'); if (p) setActive(p.dataset.kind); });
  // A click on a preview, or working in a slide's card, puts that slide in hand; on All sizes a preview also opens its size.
  slideCol.addEventListener('click', e => {
    const s = e.target.closest('.ad-stage'); if (!s) return;
    if (mode === 'all') setMode(s.dataset.size);
    setActive(s.dataset.kind);
  });
  slideCol.addEventListener('focusin', e => { const c = e.target.closest('.ad-slide'); if (c && c.dataset.kind !== act && on(c.dataset.kind)) setActive(c.dataset.kind); });

  // ── Photos ──
  function badges(id) {
    const vis = visible(), out = [];
    vis.forEach((k, i) => { if (f('photo[' + k + ']').value === id) out.push(String(i + 1)); if (twoSided() && f('photo2[' + k + ']').value === id) out.push((i + 1) + 'R'); });
    return out;
  }
  function paintBadges() {
    const mine = fld('photo').value;
    photos.querySelectorAll('.sp-photo').forEach(el => {
      el.querySelector('.ad-badge').textContent = badges(el.dataset.id).join(' ');
      el.classList.toggle('on', el.dataset.id === mine);
    });
  }
  function setPhoto(k, sfx, id) { f('photo' + sfx + '[' + k + ']').value = id; f('zoom' + sfx + '[' + k + ']').value = 1; f('fx' + sfx + '[' + k + ']').value = 50; f('fy' + sfx + '[' + k + ']').value = 50; }
  const listingTiles = () => tiles.filter(p => !p.own && !p.stock);
  // The tiles under their headers: the listing's own, the person's uploads, then the stock library, one header an area.
  function drawTiles() {
    const groups = [];
    for (const p of tiles) { const name = p.own ? 'Your photos' : (p.stock ? p.group : 'Listing photos'); let g = groups.find(x => x.name === name); if (!g) groups.push(g = { name: name, stock: !!p.stock, list: [] }); g.list.push(p); }
    let html = listingTiles().length ? '' : '<p class="ad-none">This listing has no photos in the feed. Use one of your own or one from the stock library.</p>', lib = false;
    groups.forEach((g, gi) => {
      const open = openGroups.has(g.name);
      if (g.stock && !lib) { lib = true; html += '<div class="ad-lib">Stock library</div>'; }
      html += '<button type="button" class="sp-group sp-grp" data-grp="' + gi + '" data-name="' + esc(g.name) + '" aria-expanded="' + open + '">' + esc(g.name) + ' <b>' + g.list.length + '</b></button>'
            + g.list.map(p => '<label class="sp-photo' + (p.own ? ' own' : '') + '" data-grp="' + gi + '" data-id="' + esc(p.id) + '"' + (open ? '' : ' hidden') + (p.caption ? ' title="' + esc(p.caption) + '"' : '') + '><img src="' + esc(p.thumb) + '" alt="" loading="lazy"><span class="ad-badge"></span>'
                + (p.own ? '<button type="button" class="sp-del" data-id="' + esc(p.id) + '" title="Remove this photo" aria-label="Remove this photo">×</button>' : '') + '</label>').join('');
    });
    photos.innerHTML = html;
  }
  // keep = the tiles changed (a photo added or removed), not the listing: every slide keeps its photo and framing.
  async function loadPhotos(keep) {
    if (!keep) photos.innerHTML = '<div class="sp-wait">Loading photos…</div>';
    const u = new URL(PHOTOS, location.origin); u.searchParams.set('kind', 'property'); u.searchParams.set('subject', f('listing').value);
    let j = { photos: [] };
    try { j = await (await fetch(u, { credentials: 'same-origin' })).json(); } catch (e) {}
    tiles = j.photos || [];
    const mls = listingTiles(), fallback = i => (mls[i] || mls[0] || { id: '' }).id;
    if (!keep) {
      // A fresh listing: its first three photos on the three slides, in feed order, and the next three on their right-hand sides.
      KINDS.forEach((k, i) => { setPhoto(k, '', fallback(i)); setPhoto(k, '2', (mls[i + KINDS.length] || mls[(i + 1) % (mls.length || 1)] || { id: '' }).id); });
    } else {
      // A photo that is gone (removed from her uploads) gives its slide back to the listing's.
      KINDS.forEach((k, i) => ['', '2'].forEach(sfx => { const id = f('photo' + sfx + '[' + k + ']').value; if (id && !tiles.some(p => p.id === id)) setPhoto(k, sfx, fallback(i)); }));
    }
    // A header whose photo is on a slide is open, so what is in use can be seen.
    KINDS.forEach(k => ['', '2'].forEach(sfx => { const t = tiles.find(p => p.id === f('photo' + sfx + '[' + k + ']').value); if (t && t.own) openGroups.add('Your photos'); }));
    drawTiles(); framerLoad(); paintBadges(); update();
  }
  photos.addEventListener('click', async e => {
    const head = e.target.closest('.sp-grp');
    if (head) {   // a header folds or unfolds its photos
      const open = head.getAttribute('aria-expanded') !== 'true';
      head.setAttribute('aria-expanded', String(open));
      if (open) openGroups.add(head.dataset.name); else openGroups.delete(head.dataset.name);
      photos.querySelectorAll('.sp-photo[data-grp="' + head.dataset.grp + '"]').forEach(t => t.hidden = !open);
      return;
    }
    const del = e.target.closest('.sp-del');
    if (del) {   // remove one of her own
      e.preventDefault(); e.stopPropagation();
      if (!confirm('Remove this photo from your uploads? Ads you already downloaded are not affected.')) return;
      const fd = new FormData(); fd.append('csrf_token', f('csrf_token').value); fd.append('id', del.dataset.id);
      let j = {};
      try { j = await (await fetch(DELETE_URL, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); } catch (err) { j = { error: 'That did not work. Please try again.' }; }
      if (j.error) { alert(j.error); return; }
      loadPhotos(true); return;
    }
    const tile = e.target.closest('.sp-photo'); if (!tile) return;
    e.preventDefault();
    setPhoto(act, side(), tile.dataset.id); framerLoad(); paintBadges(); update(act);
  });
  // Her own photos: the Instagram tools' uploads. A new one lands under Your photos and goes on the slide in hand.
  const drop = document.getElementById('adDrop'), dropMsg = document.getElementById('adDropMsg'), fileIn = document.getElementById('adFile');
  async function upload(file) {
    if (!file) return;
    drop.classList.add('busy'); dropMsg.textContent = 'Uploading ' + file.name + '…';
    const fd = new FormData(); fd.append('csrf_token', f('csrf_token').value); fd.append('photo', file);
    let j = {};
    try { j = await (await fetch(UPLOAD, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); } catch (e) { j = { error: 'The upload did not go through. Please try again.' }; }
    drop.classList.remove('busy'); fileIn.value = '';
    if (j.error) { dropMsg.textContent = j.error; return; }
    dropMsg.innerHTML = 'Added to this slide. Drop another, or <label class="sp-link" for="adFile">choose one</label>.';
    openGroups.add('Your photos');
    setPhoto(act, side(), j.id);
    loadPhotos(true);
  }
  fileIn.addEventListener('change', e => upload(e.target.files[0]));
  ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
  ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
  drop.addEventListener('drop', e => upload(e.dataTransfer.files[0]));

  // ── The gradient: the readouts, and Reset once either has moved ──
  const gradReset = document.getElementById('adGradReset');
  function showGrad() {
    ['scrim_size', 'scrim_strength'].forEach(n => { f(n).parentElement.querySelector('output').textContent = f(n).value + '%'; });
    gradReset.hidden = f('scrim_size').value === '100' && f('scrim_strength').value === '100';
  }
  gradReset.addEventListener('click', () => { f('scrim_size').value = 100; f('scrim_strength').value = 100; showGrad(); update(); });

  // ── Framing: the same CSS the slide uses, as a control; drag and zoom write the active slide's fields ──
  // Classic's Photo size: each size's own, kept within that size's limits (SIZES[..].share = [designed, least, most] per cent of
  // the ad's width; of its height on the rectangle, whose panel is on top; of each photo on the sizes with two). The form
  // posts it as a per cent of the DESIGNED photo (psize[size], 100 = as designed), to two decimals so a third lands on the pixel.
  const psizeCtl = document.getElementById('adPsize'), psizeReset = document.getElementById('adPsizeReset'), psizeL = document.getElementById('adPsizeL'),
        psizeOut = document.getElementById('adPsizeOut'), marksEl = document.getElementById('adMarks');
  const MARKS = [[25, '1/4'], [100 / 3, '1/3'], [50, '1/2'], [200 / 3, '2/3']];   // the fractions she works to
  const psizeFld = z => f('psize[' + z + ']');
  const psizePct = z => { const [d, lo, hi] = SIZES[z].share; return Math.max(lo, Math.min(hi, d * (+psizeFld(z).value) / 100)); };   // the photo's share now
  const psizePut = (z, pct) => { const [d, lo, hi] = SIZES[z].share; pct = Math.max(lo, Math.min(hi, pct)); psizeFld(z).value = Math.abs(pct - d) < .01 ? 100 : Math.round(pct / d * 10000) / 100; };
  const fitsMark = (z, m) => m >= SIZES[z].share[1] - .01 && m <= SIZES[z].share[2] + .01;
  const markAt = z => MARKS.find(([m]) => Math.abs(psizePct(z) - m) < .06);
  const pctText = v => String(Math.round(v * 10) / 10);
  const ofWhat = z => SIZES[z].layout === 'top' ? 'of the height' : (SIZES[z].layout === 'tri' ? 'of the width, each photo' : 'of the width');
  function psizeSync() {   // the slider is the size in view, in per cent of the ad; on All sizes it is a per cent of the design and moves every size together
    const z = cur(), all = mode === 'all';
    if (all) { psizeCtl.min = 60; psizeCtl.max = 150; psizeCtl.step = 1; psizeCtl.value = Math.round(+psizeFld(z).value); }
    else { psizeCtl.min = SIZES[z].share[1]; psizeCtl.max = SIZES[z].share[2]; psizeCtl.step = 0.5; psizeCtl.value = psizePct(z); }
    psizeL.textContent = all ? 'Photo size, every size' : 'Photo size, ' + SIZES[z].name;
    // The fractions this size has room for (on All sizes, the ones at least one size has room for).
    marksEl.innerHTML = MARKS.filter(([m]) => all ? Object.keys(SIZES).some(k => fitsMark(k, m)) : fitsMark(z, m))
      .map(([m, t]) => '<button type="button" class="ad-mark" data-m="' + m + '">' + t + '</button>').join('');
    psizeShow();
  }
  function psizeShow() {
    const z = cur(), all = mode === 'all', hit = markAt(z);
    psizeOut.textContent = all ? (Object.keys(SIZES).every(k => +psizeFld(k).value === 100) ? 'as designed' : 'changed')
                               : (hit ? hit[1] + ' ' + ofWhat(z) + ' (' + pctText(hit[0]) + '%)' : pctText(psizePct(z)) + '% ' + ofWhat(z));
    marksEl.querySelectorAll('.ad-mark').forEach(b => b.classList.toggle('on', all ? Object.keys(SIZES).filter(k => fitsMark(k, +b.dataset.m)).every(k => Math.abs(psizePct(k) - b.dataset.m) < .06)
                                                                                   : Math.abs(psizePct(z) - b.dataset.m) < .06));
    psizeReset.hidden = all ? Object.keys(SIZES).every(k => +psizeFld(k).value === 100) : +psizeFld(z).value === 100;
  }
  const psizeDone = () => { psizeShow(); shapeFramer(); framerApply(); update(); };
  psizeCtl.addEventListener('input', () => {
    if (mode === 'all') { Object.keys(SIZES).forEach(k => psizePut(k, SIZES[k].share[0] * (+psizeCtl.value) / 100)); return psizeDone(); }
    let v = +psizeCtl.value;
    const near = MARKS.find(([m]) => fitsMark(mode, m) && Math.abs(v - m) <= 0.8);   // the slider catches on a fraction as it passes
    psizePut(mode, near ? near[0] : v); psizeDone();
  });
  marksEl.addEventListener('click', e => {
    const b = e.target.closest('.ad-mark'); if (!b) return;
    // On All sizes a fraction goes to every size that has room for it; the others stay as they are.
    (mode === 'all' ? Object.keys(SIZES).filter(k => fitsMark(k, +b.dataset.m)) : [mode]).forEach(k => psizePut(k, +b.dataset.m));
    psizeSync(); psizeDone();
  });
  psizeReset.addEventListener('click', () => { (mode === 'all' ? Object.keys(SIZES) : [mode]).forEach(k => { psizeFld(k).value = 100; }); psizeSync(); psizeDone(); });
  function shapeFramer() {
    const b = SIZES[cur()];
    // Full Bleed's photo is the whole ad, so it is framed in the whole ad; Classic's in its photo box, at the size it has now.
    if (style === 'bleed') framer.style.aspectRatio = b.w + ' / ' + b.h;
    else if (b.layout === 'top') framer.style.aspectRatio = b.w + ' / ' + Math.round(b.h * psizePct(cur()) / 100);
    else framer.style.aspectRatio = Math.round(b.w * psizePct(cur()) / 100) + ' / ' + b.h;
  }
  function framerLoad() {
    const t = tiles.find(p => p.id === fld('photo').value), src = t ? t.large : '';
    framer.classList.toggle('empty', !src); if (fimg.getAttribute('src') !== src) fimg.src = src || '';
    zoomCtl.value = fld('zoom').value; framerApply();
  }
  function framerApply() {
    const Z = parseFloat(fld('zoom').value), fx = +fld('fx').value, fy = +fld('fy').value, bw = framer.clientWidth, bh = framer.clientHeight;
    fimg.style.width = (Z * 100) + '%'; fimg.style.height = (Z * 100) + '%';
    fimg.style.objectPosition = fx + '% ' + fy + '%';
    fimg.style.transform = 'translate(' + (-(Z - 1) * fx / 100 * bw) + 'px,' + (-(Z - 1) * fy / 100 * bh) + 'px)';
  }
  zoomCtl.addEventListener('input', () => { fld('zoom').value = zoomCtl.value; framerApply(); update(act); });
  let drag = null;
  framer.addEventListener('pointerdown', e => { if (!fimg.getAttribute('src')) return; framer.setPointerCapture(e.pointerId); drag = { x: e.clientX, y: e.clientY, fx: +fld('fx').value, fy: +fld('fy').value }; framer.classList.add('dragging'); });
  framer.addEventListener('pointermove', e => {
    if (!drag) return;
    const Z = parseFloat(fld('zoom').value), bw = framer.clientWidth, bh = framer.clientHeight;
    const nat = (fimg.naturalWidth && fimg.naturalHeight) ? fimg.naturalWidth / fimg.naturalHeight : bw / bh;
    const ox = Math.max(1, Math.max(bw, bh * nat) * Z - bw), oy = Math.max(1, Math.max(bh, bw / nat) * Z - bh);
    fld('fx').value = Math.round(Math.max(0, Math.min(100, drag.fx - (e.clientX - drag.x) / ox * 100)));
    fld('fy').value = Math.round(Math.max(0, Math.min(100, drag.fy - (e.clientY - drag.y) / oy * 100)));
    framerApply(); update(act);
  });
  ['pointerup', 'pointercancel'].forEach(ev => framer.addEventListener(ev, () => { drag = null; framer.classList.remove('dragging'); }));

  // ── The listing drives the broker (until the broker is chosen by hand) and the photos ──
  // A team's listing starts with the team's first two brokers, any other with its list and co-list brokers (ads_agents_for_listing()).
  function syncAgent() {
    const d = (f('listing').selectedOptions[0] || {}).dataset || {};
    [['agent', d.agent], ['agent2', d.agent2]].forEach(([sel, want]) => {
      if (agentTouched[sel]) return;
      want = want || '0';
      f(sel).value = f(sel).querySelector('option[value="' + want + '"]') ? want : '0';
    });
    if (!prefixTouched) f('prefix').value = d.prefix || '';   // ADN for an Aspen MLS listing, VD for a Vail MLS one, else none
  }
  // The names and phones the brokers' profiles give, shown faintly in the boxes they would fill.
  function syncPb() {
    [['agent', 1], ['agent2', 2]].forEach(([sel, n]) => {
      const o = f(sel).selectedOptions[0] || {}, d = o.dataset || {};
      const none = f(sel).value === '0';   // nobody chosen: nothing for a name or phone to change
      [['pb_name', d.name, 'Name'], ['pb_phone', d.phone, 'Phone']].forEach(([fn, v, word]) => {
        const box = f(fn + '[' + n + ']');
        box.disabled = none; box.placeholder = none ? (n === 1 ? 'Choose a broker' : 'Choose a second broker') : (v || word);
      });
    });
    form.querySelectorAll('.ad-only-agent').forEach(el => el.hidden = !f('frame_agent').checked);
    f('pb_head_size').parentElement.querySelector('output').textContent = f('pb_head_size').value + '%';
  }
  function syncSlides() { form.querySelectorAll('.ad-only-price').forEach(el => el.hidden = !f('frame_price').checked); syncPb(); buildStages(); setActive(act); }
  form.addEventListener('change', e => {
    const n = e.target.name;
    if (n === 'listing') { syncAgent(); syncSlides(); loadPhotos(); return; }
    if (n === 'agent' || n === 'agent2') agentTouched[n] = true;
    if (n === '_side') { framerLoad(); paintBadges(); return; }
    if (n === 'agent' || n === 'agent2' || n === 'frame_price' || n === 'frame_agent') { syncSlides(); return; }
    if (n === 'prefix' || n === 'hold') return;   // the file's name and the GIF's pace: nothing a preview shows
    update(n === 'headline' ? 'headline' : ((n === 'headline2' || n === 'price') ? 'price' : (/^pb_/.test(n) ? 'agent' : null)));
  });
  form.addEventListener('input', e => {
    if (e.target.name === 'scrim_size' || e.target.name === 'scrim_strength') showGrad();
    if (e.target.name === 'prefix') prefixTouched = true;
    if (/^pb_/.test(e.target.name)) {   // slide 3's own fields
      if (e.target.name === 'pb_head_size') syncPb();
      update('agent');
      return;
    }
    if (e.target.name === 'headline') update('headline');
    else if (e.target.name === 'headline2' || e.target.name === 'price') update('price');
    else if (e.target.name === 'scrim_size' || e.target.name === 'scrim_strength') update();
  });

  // ── The size readout: the GIF made once on the server, nothing downloaded ──
  document.getElementById('adProbe').addEventListener('click', async () => {
    sizeOut.classList.remove('bad');
    sizeOut.textContent = 'Making the GIF to weigh it (about ten seconds, longer for the Impact)…';
    try {
      const fd = new FormData(form); fd.set('probe', '1');
      const j = await (await fetch(EXPORT, { method: 'POST', body: fd, credentials: 'same-origin' })).json();
      sizeOut.textContent = j.error ? j.error : (j.text + (j.fits ? '. Under the 1 MB cap.' : ''));
      sizeOut.classList.toggle('bad', !j.error && !j.fits);
    } catch (e) { sizeOut.textContent = 'The size check did not come back. Try again.'; }
  });
  form.addEventListener('submit', e => {
    const b = e.submitter; if (!b || b.name !== 'export') return;
    sizeOut.classList.remove('bad');
    sizeOut.textContent = b.value === 'all' ? 'Making all seven GIFs (about a minute)… the download starts when they are ready.'
                        : (b.value === 'gif' ? 'Making the GIF' : 'Making the slides') + ' (about ten seconds)… the download starts when it is ready.';
  });

  syncAgent(); syncPb();
  form.querySelectorAll('.ad-only-price').forEach(el => el.hidden = !f('frame_price').checked);
  setStyle(style); loadPhotos();
})();
</script>
