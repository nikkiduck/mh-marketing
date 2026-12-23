<?php
/**
 * inc/market_post_body.php — the Market Snapshot builder's body (2026-10-18),
 * drawn by portal/market_post.php (the Templates area, under the portal
 * header) and market_snapshot.php (the admin side). See inc/market.php.
 *
 * Expects: $render_url, $export_url (POST endpoints), $report_url (the
 * report, for the way back), $csrf, $months (market_months()), $month (the
 * one preselected), $market (preselected card), $stock (social_stock():
 * name => caption; empty on a Mac, where the photos are not on disk),
 * $board_names (market id => name, the picker's groups); and $uploads
 * (social_uploads(): the person's own photos), $upload_url, $delete_url and
 * $upload_thumb (the portal since 2026-10-19; the admin page since
 * 2026-12-01, with the admin's own social context; without $upload_url,
 * the test harness, the library is drawn alone). $market is a card
 * key (market_card_key() turns the report's market ids into one). The places
 * are a dropdown grouped by board (the counties, the towns, Denver Metro);
 * three Figures pickers choose the rows under the average from
 * market_stat_catalog(), each location greying out what its source lacks
 * (data-sf / data-tc on its option); the background photos are thumbnails
 * with the location under each (market_stock_location()) under a heading
 * per region (social_stock_region(), 2026-10-19), and the person's own
 * (the same uploads as the Instagram tool, portal/social_upload.php and
 * social_delete.php). Since 2026-12-01 the Background photo step is the
 * Instagram tool's tabs, Upload Your Own (shown first) and Stock Library,
 * with None as a pill beside the step's name: the drop box used to sit
 * under the folded library, where nobody found it, and the admin page had
 * none (Nikki: "Only getting Stock Library right now. Agent and Admin").
 * Since 2026-12-23 the four tabs every chooser has (Nikki: "the Market
 * Snapshot template doesn't offer the content library"): Upload, Listing
 * Photos, Stock Photos, Content Library; it still opens on the stock photos.
 * No logo on the card (Nikki, 2026-10-18).
 *
 * Like the Instagram tool: the form on the left, a live preview on the right
 * (an iframe whose srcdoc is what portal/market_render.php returns for the
 * form as it stands, fetched on every change, debounced, scaled to fit), and
 * Download PNG posts the same form to portal/market_export.php. The post is
 * never drawn here; the social.css classes are reused.
 */
$v = fn(string $f) => (int)@filemtime(__DIR__ . '/../' . $f);
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$defs = market_cards($data ?? []);   // the static cards plus the feed towns of the month
$market = market_card_key($market, $data ?? []);
$stock_thumb = $stock_thumb ?? fn(string $name) => social_stock_url($name, 400);   // the harness points this at a local picture
$boards = (array)($board_names ?? []);
// The library by region (social_stock_grouped()), grouped from whatever $stock holds so the harness's list groups too (2026-10-19).
$stock_groups = array_fill_keys(social_stock_region_order(), []);
foreach ($stock as $name => $caption) $stock_groups[social_stock_region($name)][$name] = $caption;
$stock_groups = array_filter($stock_groups);
$uploads = (array)($uploads ?? []); $upload_url = (string)($upload_url ?? ''); $delete_url = (string)($delete_url ?? '');
$upload_thumb = $upload_thumb ?? fn(string $id) => '';
$suggest = [];   // market => its suggested backdrop, when that photo is on the server
$catalog = market_stat_catalog();
$avail = [];     // card key => ['SF' => keys offered, 'TC' => keys offered], for the pickers
foreach ($defs as $k => $d) $avail[$k] = ['SF' => market_card_stats_available($data ?? [], $k, 'SF'), 'TC' => market_card_stats_available($data ?? [], $k, 'TC')];
$defaults = fn(array $keys) => array_values(array_filter(['sold', 'dom', in_array('inventory', $keys, true) ? 'inventory' : 'ppsf'], fn($x) => in_array($x, $keys, true)));
foreach ($defs as $k => $d) if (!empty($d['photo']) && isset($stock[$d['photo']])) $suggest[$k] = $d['photo'];
?>
<link rel="stylesheet" href="/assets/css/social.css?v=<?= $v('assets/css/social.css') ?>">
<style>
  .sp-kind:first-of-type { margin-top: 0; }
  .sp-form .sp-field.sp-kind { margin-bottom: 18px; }   /* room under the Location dropdown before Leads with (Nikki, 2026-10-18) */
  .mp-rows { display: grid; grid-template-columns: 1fr; gap: 10px; }   /* stacked: the form column is never wide enough for three */
  .sp-form .mp-rows .sp-field select { font-size: 15px; padding: 8px 34px 8px 12px; max-width: 340px; appearance: none; -webkit-appearance: none;
      background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%238a6d36' stroke-width='1.6'/%3E%3C/svg%3E") no-repeat right 12px center; }
  .sp-form .mp-rows .sp-field { font-size: 13px; letter-spacing: .06em; text-transform: uppercase; color: var(--muted, #6b7a8f); }
  .mp-rows option:disabled { color: #9aa2ad; }
  .sp-form .sp-field.sp-kind select { font-size: 15px; padding: 8px 34px 8px 12px; max-width: 340px; width: 100%; appearance: none; -webkit-appearance: none;
      background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='%238a6d36' stroke-width='1.6'/%3E%3C/svg%3E") no-repeat right 12px center; }
  .sp-form .sp-field.sp-kind { font-size: 13px; letter-spacing: .06em; text-transform: uppercase; color: var(--muted, #6b7a8f); }
  .mp-photos { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px 12px; margin-top: 10px; }
  @media (min-width: 560px) { .mp-photos { grid-template-columns: repeat(5, 1fr); } }
  .mp-photo { position: relative; cursor: pointer; display: block; text-align: center; }
  .mp-photo input { position: absolute; opacity: 0; width: 0; height: 0; }
  .mp-photo img, .mp-none { display: block; width: 100%; aspect-ratio: 4 / 3; object-fit: cover; border-radius: 8px; border: 3px solid transparent; background: #dfe3e8; transition: border-color .15s; }
  .mp-none { background: linear-gradient(135deg, #1f242c 50%, #f6f7f9 50%); }
  .mp-photo input:checked + img, .mp-photo input:checked + .mp-none { border-color: var(--slate-deep, #4a5569); }
  .mp-photo input:focus-visible + img, .mp-photo input:focus-visible + .mp-none { outline: 2px solid var(--slate-deep, #4a5569); outline-offset: 2px; }
  .mp-group { grid-column: 1 / -1; font-size: 13px; font-weight: 500; letter-spacing: .08em; text-transform: uppercase; color: var(--muted, #6b7a8f); margin: 8px 0 -2px; }
  .mp-grp { display: flex; align-items: center; gap: 9px; width: 100%; background: none; border: 0; border-bottom: 1px solid var(--line, #dfe3e8); padding: 10px 0; margin: 0; cursor: pointer; text-align: left; font-family: inherit; }
  .mp-grp::before { content: ""; flex: 0 0 auto; width: 7px; height: 7px; margin-left: 3px; border-right: 1.5px solid currentColor; border-bottom: 1.5px solid currentColor; transform: rotate(-45deg); transition: transform .15s; }
  .mp-grp[aria-expanded="true"]::before { transform: rotate(45deg); }
  .mp-grp b { font-weight: 400; opacity: .65; letter-spacing: 0; text-transform: none; }
  .mp-photos [hidden] { display: none !important; }
  .mp-photo:hover .sp-del, .mp-photo .sp-del:focus-visible { opacity: 1; }   /* the x on an own photo, as on the Instagram grid */
  .mp-photo small { display: block; margin-top: 5px; font-size: 12.5px; line-height: 1.25; color: var(--muted, #6b7a8f); }
  .mp-photo input:checked ~ small { color: var(--slate-deep, #4a5569); font-weight: 500; }
  .mp-note { color: var(--muted, #6b7a8f); font-size: 14px; margin: 12px 0 0; }
  .mp-note a { color: var(--slate-deep, #4a5569); }
  .sp-stage.story { max-width: 300px; }
  .sp-pane .mp-photos { margin-top: 0; }
  .sp-pane .sp-drop + .mp-photos { margin-top: 14px; }
  .sp-pane .mp-photos:has(.mp-grp) { row-gap: 0; }
  .sp-pane .mp-photos:has(.mp-grp) .mp-photo { margin-top: 10px; }
  .mp-own-h { margin-top: 0; }
</style>
  <div class="sp-grid">
    <form id="mpForm" class="sp-form" method="post" action="<?= $e($export_url) ?>" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>">

      <section class="sp-step">
        <h2 class="sp-step-h"><span>1</span>Location</h2>
        <label class="sp-field sp-kind">Location
          <select name="market" id="mpMarket">
            <?php foreach (market_areas($data ?? []) as $area): $cards = $area['cards'];   // grouped as the website's Communities menu is (market_areas()) ?>
            <optgroup label="<?= $e($area['name']) ?>">
              <?php foreach ($cards as $k => $d): ?>
              <option value="<?= $e($k) ?>"<?= $k === $market && !in_array($k, $area['also'], true) ? ' selected' : '' ?> data-suggest="<?= $e($suggest[$k] ?? '') ?>" data-sf="<?= $e(implode(',', $avail[$k]['SF'])) ?>" data-tc="<?= $e(implode(',', $avail[$k]['TC'])) ?>"><?= $e($d['title']) ?></option>
              <?php endforeach; ?>
            </optgroup>
            <?php endforeach; ?>
          </select>
        </label>
        <?php if (count($months) > 1): ?>
        <label class="sp-field sp-kind">Month
          <select name="month">
            <?php foreach ($months as $mm): ?><option value="<?= $e($mm) ?>"<?= $mm === $month ? ' selected' : '' ?>><?= $e(market_month_label($mm)) ?></option><?php endforeach; ?>
          </select>
        </label>
        <?php else: ?>
        <input type="hidden" name="month" value="<?= $e($month) ?>">
        <?php endif; ?>
        <div class="sp-look">
          <span class="sp-look-l">Leads with</span>
          <?php foreach (market_card_ptypes() as $k => $t): ?>
          <label class="sp-pillopt"><input type="radio" name="ptype" value="<?= $e($k) ?>"<?= $k === ($ptype ?? 'SF') ? ' checked' : '' ?>><span><?= $e($t) ?></span></label>
          <?php endforeach; ?>
        </div>
        <p class="mp-note">The figures are <?= $e(market_month_label($month)) ?>'s, from the <a href="<?= $e($report_url) ?>">Market Report</a>.</p>
      </section>

      <section class="sp-step">
        <h2 class="sp-step-h"><span>2</span>Figures</h2>
        <p class="sp-hint">The average sale price leads every card. Choose the three figures under it: <?= $e(market_month_name($month)) ?>'s, the year to date's, or a mix.</p>
        <div class="mp-rows">
          <?php $start = $defaults($avail[$market]['SF'] ?? []); foreach ([0, 1, 2] as $i): ?>
          <label class="sp-field">Row <?= $i + 1 ?>
            <select name="stats[]" class="mp-stat">
              <?php foreach ([false, true] as $ytd_group): /* the month's figures, then the year to date's (2026-11-13) */ ?>
              <optgroup label="<?= $ytd_group ? 'Year to date' : $e(market_month_label($month)) ?>">
              <?php foreach ($catalog as $k => $name): if (market_stat_is_ytd($k) !== $ytd_group) continue; ?>
              <option value="<?= $e($k) ?>"<?= ($start[$i] ?? '') === $k ? ' selected' : '' ?>><?= $e($name) ?></option>
              <?php endforeach; ?>
              </optgroup>
              <?php endforeach; ?>
            </select>
          </label>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="sp-step">
        <h2 class="sp-step-h"><span>3</span>Look</h2>
        <div class="sp-look">
          <span class="sp-look-l">Size</span>
          <?php foreach (market_card_formats() as $k => $t): ?>
          <label class="sp-pillopt"><input type="radio" name="format" value="<?= $e($k) ?>"<?= $k === (isset(market_card_formats()[$mp_format ?? '']) ? $mp_format : 'post') ? ' checked' : '' ?>><span><?= $e($t) ?></span></label>
          <?php endforeach; ?>
        </div>
        <div class="sp-look">
          <span class="sp-look-l">Watermark</span>
          <?php foreach (social_marks() as $k => $t): ?>
          <label class="sp-pillopt"><input type="radio" name="mark" value="<?= $e($k) ?>"<?= $k === 'triangle' ? ' checked' : '' ?>><span><?= $e($t) ?></span></label>
          <?php endforeach; ?>
        </div>
        <?php // The person's own logo, beside the Mont Haus logo (inc/own_logo.php, 2026-12-07).
        if (!empty($mp_flow) && function_exists('ownlogo_controls')): ?>
        <div class="ol-plain"><?= ownlogo_controls($ctx, 'mpForm', '', 'tr') ?></div>
        <?php endif; ?>
        <?php // None is a pill beside the step's name; the photos are two tabs, as on the Instagram tool (2026-12-01).
        // Four tabs since 2026-12-23 (Nikki: every chooser has Upload, Listing Photos, Stock Photos, Content Library).
        $mp_listings = $mp_listings ?? [];
        $mp_tabs = ($upload_url !== '' ? ['own' => 'Upload'] : []) + ['mls' => 'Listing Photos', 'stock' => 'Stock Photos'] + ($upload_url !== '' ? ['lib' => 'Content Library'] : []);
        // Its own card since 2026-12-23 (Nikki: easier to read than as the last rows of Look).
        ?>
      </section>

      <section class="sp-step">
        <h2 class="sp-step-h"><span>4</span>Background photo</h2>
        <div class="sp-look">
          <label class="sp-pillopt"><input type="radio" name="backdrop" value=""<?= ($suggest[$market] ?? '') === '' ? ' checked' : '' ?>><span>None</span></label>
        </div>
        <?php if (count($mp_tabs) > 1): ?>
        <div class="sp-tabs pt-tabs" id="mpTabs" role="tablist">
          <?php foreach ($mp_tabs as $k => $t): ?>
          <button type="button" class="sp-tab<?= $k === 'stock' ? ' on' : '' ?>" role="tab" data-tab="<?= $e($k) ?>" aria-selected="<?= $k === 'stock' ? 'true' : 'false' ?>"><?= $e($t) ?></button>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div id="mpPhotos">
          <div class="sp-pane" data-pane="mls" hidden>
            <?php if (!$mp_listings): ?><div class="pt-note">No listings to choose from.</div><?php else: ?>
            <label class="sp-field pt-from">
              <select name="photo_from" id="mpFrom" aria-label="Choose a listing">
                <option value="">Choose a listing…</option>
                <?php foreach ($mp_listings as $l): ?><option value="<?= $e($l['id']) ?>"><?= $e($l['label']) ?></option><?php endforeach; ?>
              </select>
            </label>
            <div class="mp-photos" id="mpMls"></div>
            <?php endif; ?>
          </div>
          <?php if ($upload_url !== ''): ?>
          <div class="sp-pane" data-pane="own" hidden>
            <div class="sp-drop" id="mpDrop">
              <label class="sp-btn sp-btn-sm sp-upbtn" for="mpFile">Choose a Photo</label>
              <span id="mpDropMsg" data-idle="From your phone or computer. On a computer you can also drop a photo here.">From your phone or computer. On a computer you can also drop a photo here.</span>
              <small>JPG, PNG or WEBP, up to <?= SOCIAL_UPLOAD_MAX_MB ?> MB.</small>
              <input type="file" id="mpFile" accept="image/jpeg,image/png,image/webp,image/*" hidden>
            </div>
          </div>
          <div class="sp-pane" data-pane="lib" hidden>
            <div class="pt-note mp-own-none"<?= $uploads ? ' hidden' : '' ?>>Your Content Library has no photos yet. A photo you upload is kept in it.</div>
            <div class="mp-photos" id="mpOwn">
              <?php foreach ($uploads as $id): ?>
              <label class="mp-photo own"><input type="radio" name="backdrop" value="upload:<?= $e($id) ?>"><img src="<?= $e($upload_thumb($id)) ?>" alt="" loading="lazy"><button type="button" class="sp-del" data-id="upload:<?= $e($id) ?>" title="Remove this photo" aria-label="Remove this photo">×</button><small>Your photo</small></label>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>
          <div class="sp-pane" data-pane="stock">
            <div class="mp-photos">
              <?php // Each region folds under its header (Nikki, 2026-11-24: too much to scroll through) and every one starts shut, the
              // one holding the suggested photo too (Nikki, 2026-11-28: the library is "collapsed by default" everywhere).
              $gi = 0; foreach ($stock_groups as $region => $list): $gi++; $open = false; ?>
              <button type="button" class="mp-group mp-grp" data-grp="<?= $gi ?>" aria-expanded="<?= $open ? 'true' : 'false' ?>"><?= $e($region) ?> <b><?= count($list) ?></b></button>
              <?php foreach ($list as $name => $caption): ?>
              <label class="mp-photo" data-grp="<?= $gi ?>"<?= $open ? '' : ' hidden' ?> title="<?= $e($caption) ?>"><input type="radio" name="backdrop" value="<?= $e($name) ?>"<?= ($suggest[$market] ?? '') === $name ? ' checked' : '' ?>><img src="<?= $e($stock_thumb($name)) ?>" alt="<?= $e($caption) ?>" loading="lazy"><small><?= $e(market_stock_location($name, $caption)) ?></small></label>
              <?php endforeach; endforeach; ?>
            </div>
          </div>
        </div>
        <?php if (!$stock): ?><p class="mp-note">The Mont Haus stock photos are on the server; on this copy the ground is plain.</p><?php endif; ?>
      </section>

      <div class="sp-actions">
        <button type="submit" class="sp-btn">Download PNG</button>
        <?php $mp_ds = !empty($mp_flow) && function_exists('design_button');   /* Save for later (inc/designs.php, 2026-12-03) */
        if ($mp_ds) echo design_button(), design_note($ctx); ?>
        <p class="sp-help">The download is a 1080 × 1350 PNG for a post, or 1080 × 1920 for a story.</p>
      </div>
    </form>

    <aside class="sp-preview">
      <div class="sp-stage" id="mpStage">
        <iframe id="mpFrame" title="Preview" width="1080" height="1350" scrolling="no"></iframe>
        <div class="sp-busy" id="mpBusy"></div>
      </div>
      <p class="sp-cap">This is a preview. Click Download to save as a PNG.</p>
      <p class="sp-cap-btn"><button type="submit" form="mpForm" class="sp-btn sp-btn-sm">Download PNG</button></p>
    </aside>
  </div>

<script src="/assets/js/template-save.js?v=<?= (int)@filemtime(__DIR__ . '/../assets/js/template-save.js') ?>"></script>
<?php if ($mp_ds) echo design_script($ctx, 'market', 'mpForm', $mp_design ?? null, ['#mpMarket option:checked'], '.mp-photo input:checked'); ?>
<script>
(async function () {
  const SAVED = <?= json_encode($mp_ds ? ($mp_design['form'] ?? null) : null, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;   // a saved design (inc/designs.php)
  const RENDER = <?= json_encode($render_url) ?>;
  const form = document.getElementById('mpForm'), frame = document.getElementById('mpFrame'),
        stage = document.getElementById('mpStage'), busy = document.getElementById('mpBusy'),
        photos = document.getElementById('mpPhotos'), tabs = document.getElementById('mpTabs');
  const f = n => form.elements[n];
  const height = () => f('format').value === 'story' ? 1920 : 1350;
  let timer, seq = 0, backdropTouched = false;
  function update() { clearTimeout(timer); timer = setTimeout(render, 200); }
  async function render() {
    const n = ++seq; busy.classList.add('on');
    try {
      const r = await fetch(RENDER, { method: 'POST', body: new FormData(form), credentials: 'same-origin' });
      const html = await r.text();
      if (n === seq) frame.srcdoc = html;
    } catch (e) { /* the previous preview stays */ }
    finally { if (n === seq) busy.classList.remove('on'); }
  }
  function scale() {
    const w = stage.clientWidth, H = height();
    frame.height = H; frame.style.height = H + 'px';
    frame.style.transform = 'scale(' + (w / 1080) + ')';
    stage.style.height = Math.round(H * w / 1080) + 'px';
    stage.classList.toggle('story', H === 1920);
  }
  // The figures a location offers (data-sf / data-tc on its option): the rest are greyed out, and a
  // pick that is not offered falls back to the defaults (closed sales, days on market, homes for sale
  // or price per sq ft). Runs on load and whenever the location or Leads with changes.
  function syncStats() {
    const opt = form.querySelector('#mpMarket option:checked'); if (!opt) return;
    const pt = f('ptype').value === 'TC' ? 'tc' : 'sf';
    const offered = (opt.dataset[pt] || '').split(',').filter(Boolean);
    const defaults = ['sold', 'dom', offered.includes('inventory') ? 'inventory' : 'ppsf'].filter(k => offered.includes(k));
    const picks = [...form.querySelectorAll('select.mp-stat')];
    const used = [];
    picks.forEach((sel, i) => {
      [...sel.options].forEach(o => { o.disabled = !offered.includes(o.value); });
      if (!offered.includes(sel.value) || used.includes(sel.value)) {
        const next = [defaults[i]].concat(defaults, offered.filter(k => !k.endsWith('_ytd'))).find(k => k && offered.includes(k) && !used.includes(k));   // never falls back to a year-to-date row: those are picked
        if (next) sel.value = next;
      }
      used.push(sel.value);
    });
  }
  // The suggested photo follows the location until the person picks one themselves.
  function suggestBackdrop() {
    if (backdropTouched) return;
    const m = form.querySelector('#mpMarket option:checked');
    const want = m ? m.dataset.suggest : '';
    const tile = photos.querySelector('input[name="backdrop"][value="' + want.replace(/"/g, '') + '"]');
    if (tile) tile.checked = true;   // its region stays as the person left it: shut until they open it (2026-11-28)
  }
  // A region's header folds or unfolds its photos (2026-11-24).
  function fold(g, open) {
    photos.querySelector('.mp-grp[data-grp="' + g + '"]').setAttribute('aria-expanded', String(open));
    photos.querySelectorAll('.mp-photo[data-grp="' + g + '"]').forEach(t => t.hidden = !open);
  }
  photos.addEventListener('click', e => { const h = e.target.closest('.mp-grp'); if (h) fold(h.dataset.grp, h.getAttribute('aria-expanded') !== 'true'); });
  // The tabs: Upload, Listing Photos, Stock Photos, Content Library. Every pane's tiles and the None pill are one radio group, so the choice holds across them.
  function showTab(k) {
    tabs.querySelectorAll('.sp-tab').forEach(b => { const on = b.dataset.tab === k; b.classList.toggle('on', on); b.setAttribute('aria-selected', String(on)); });
    photos.querySelectorAll('.sp-pane').forEach(p => p.hidden = p.dataset.pane !== k);
  }
  if (tabs) tabs.addEventListener('click', e => { const b = e.target.closest('.sp-tab'); if (b) showTab(b.dataset.tab); });
  // Listing Photos (2026-12-16): a listing is chosen, its photos join the same radio group as the other tabs' tiles.
  const fromSel = document.getElementById('mpFrom'), mlsBox = document.getElementById('mpMls'), LISTING_URL = <?= json_encode($mp_listing_url ?? '') ?>;
  async function loadListing(want) {
    if (!fromSel) return;
    const was = want !== undefined ? want : ((form.querySelector('input[name="backdrop"]:checked') || {}).value || '');
    if (!fromSel.value) { mlsBox.innerHTML = ''; return; }
    mlsBox.innerHTML = '<div class="sp-wait" style="grid-column:1 / -1">Loading photos…</div>';
    const u = new URL(LISTING_URL, location.origin); u.searchParams.set('listing', fromSel.value);
    let j = { photos: [] };
    try { j = await (await fetch(u, { credentials: 'same-origin' })).json(); } catch (e) {}
    const list = (j.photos || []).filter(p => /^https:/.test(p.id));
    mlsBox.innerHTML = list.length ? list.map(p => '<label class="mp-photo"><input type="radio" name="backdrop" value="' + esc(p.id) + '"' + (p.id === was ? ' checked' : '') + '><img src="' + esc(p.thumb) + '" alt="" loading="lazy"></label>').join('')
                                   : '<div class="sp-wait" style="grid-column:1 / -1">This listing has no photos in the feed yet.</div>';
  }
  if (fromSel) fromSel.addEventListener('change', async e => {
    e.stopPropagation();   // the form's own listener would draw the preview before the photos are here
    const cur = form.querySelector('#mpMls input[name="backdrop"]:checked');
    await loadListing('');
    if (cur) { form.querySelector('input[name="backdrop"][value=""]').checked = true; update(); }   // the photo in use was the other listing's
  });
  // ── Your own photos: the Content Library's (inc/library.php). A new one is added on Upload, is chosen, and its tile lands
  //    on Content Library; the x there removes it (a confirm first) and falls back to None when it was the one in use. ──
  const UPLOAD = <?= json_encode($upload_url) ?>, DELETE_URL = <?= json_encode($delete_url) ?>;
  const drop = document.getElementById('mpDrop'), dropMsg = document.getElementById('mpDropMsg'), fileIn = document.getElementById('mpFile');
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  function ownTile(id, thumb) {
    const l = document.createElement('label'); l.className = 'mp-photo own';
    l.innerHTML = '<input type="radio" name="backdrop" value="' + esc(id) + '"><img src="' + esc(thumb) + '" alt="">' +
                  '<button type="button" class="sp-del" data-id="' + esc(id) + '" title="Remove this photo" aria-label="Remove this photo">×</button><small>Your photo</small>';
    return l;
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
    dropMsg.textContent = 'Added, and chosen for your post. ' + dropMsg.dataset.idle;
    photos.querySelector('.mp-own-none').hidden = true;
    const tile = ownTile(j.id, j.thumb); document.getElementById('mpOwn').prepend(tile);   // newest first, as the library orders them
    tile.querySelector('input').checked = true; backdropTouched = true; update();
  }
  if (drop) {
    fileIn.addEventListener('change', e => upload(e.target.files[0]));
    ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
    ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
    drop.addEventListener('drop', e => upload(e.dataTransfer.files[0]));
    photos.addEventListener('click', async e => {
      const b = e.target.closest('.sp-del'); if (!b) return;
      e.preventDefault(); e.stopPropagation();
      if (!confirm('Remove this photo from your Content Library? Posts you already downloaded are not affected.')) return;
      const fd = new FormData(); fd.append('csrf_token', f('csrf_token').value); fd.append('id', b.dataset.id);
      let j = {};
      try { j = await (await fetch(DELETE_URL, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); } catch (err) { j = { error: 'That did not work. Please try again.' }; }
      if (j.error) { alert(j.error); return; }
      const tile = b.closest('.mp-photo'), was = tile.querySelector('input').checked;
      tile.remove();
      if (!photos.querySelector('.mp-photo.own')) photos.querySelector('.mp-own-none').hidden = false;
      if (was) { form.querySelector('input[name="backdrop"][value=""]').checked = true; update(); }
    });
  }
  form.addEventListener('input', e => {
    const n = e.target.name;
    if (n === 'backdrop') backdropTouched = true;
    if (n === 'market' || n === 'ptype') syncStats();
    if (n === 'market') suggestBackdrop();
    if (n === 'format') scale();
    update();
  });
  form.addEventListener('submit', () => { busy.classList.add('on'); setTimeout(() => busy.classList.remove('on'), 10000); });
  if (window.mhTemplateSave) mhTemplateSave(form);   // iPhone and iPad: the picture with a Save to Photos button
  new ResizeObserver(scale).observe(stage); scale();
  if (SAVED) {
    // A saved design: every box as it was left (the month is the page's: the saved one while it is still on file).
    mhDesignApply(form, SAVED, ['month', 'market']);
    if (window.mhOwnLogoSync) window.mhOwnLogoSync();
    backdropTouched = true;
    if (fromSel && fromSel.value && /^https:/.test(String(SAVED.backdrop || ''))) await loadListing(String(SAVED.backdrop));   // a listing's photo: its tiles first
    let b = form.querySelector('input[name="backdrop"]:checked');
    if (!b) { b = form.querySelector('input[name="backdrop"][value=""]'); if (b) b.checked = true; }   // a photo since removed: None
    const pane = b && b.closest('.sp-pane'); if (pane && tabs) showTab(pane.dataset.pane);
    if (b && b.closest('.mp-photo') && b.closest('.mp-photo').dataset.grp !== undefined) fold(b.closest('.mp-photo').dataset.grp, true);
    scale();
  }
  syncStats();
  render();
})();
</script>
