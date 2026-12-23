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
 * The slides (2026-11-29): up to five content slides in the slots c1 to c5
 * (ADS_SLOTS; always filled from c1 up: removing one moves the later ones
 * up), each a headline, a headline with the price or a photo alone, then
 * Presented by, ADS_MAX_SLIDES in all. Everything a slide has is a field
 * named name[slot]; the script speaks of slots, never of kinds.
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
    <?php foreach ($boxes as $k => $b): /* the brokers' name size on Presented by, each ad size its own (2026-11-29) */ ?><input type="hidden" name="pb_name_size[<?= $e($k) ?>]" value="100"><?php endforeach; ?>
    <?php // Every slide's photo and framing, by slot: the five content slots and Presented by (and the right-hand photo of each). ?>
    <?php // The background behind the slate, a slot of its own: its photo and framing (2026-11-29). ?>
    <input type="hidden" name="photo[bg]" value="stock:<?= $e(ADS_TEXTURE_DEFAULT) ?>"><input type="hidden" name="zoom[bg]" value="1"><input type="hidden" name="fx[bg]" value="50"><input type="hidden" name="fy[bg]" value="40">
    <?php foreach (array_merge(ADS_SLOTS, ['agent']) as $k): foreach (['', '2'] as $sfx): ?>
    <input type="hidden" name="photo<?= $sfx ?>[<?= $e($k) ?>]" value=""><input type="hidden" name="zoom<?= $sfx ?>[<?= $e($k) ?>]" value="1"><input type="hidden" name="fx<?= $sfx ?>[<?= $e($k) ?>]" value="50"><input type="hidden" name="fy<?= $sfx ?>[<?= $e($k) ?>]" value="50">
    <?php endforeach; endforeach; ?>
    <input type="hidden" name="lines_form" value="3">

    <?php // Saved ads (Nikki, 2026-11-29: "saving an ad for editing later"): the list, drawn by the script; Open fills the form again.
          // Above the Layout and size pills, which belong to the ad being designed below (her word, the same day). ?>
    <details class="sp-step ad-saved" id="adSaved" hidden>
      <summary class="sp-step-h">Saved ads <b id="adSavedN">0</b></summary>
      <div class="ad-saved-list" id="adSavedList"></div>
    </details>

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
      <?php // Listing Info (Nikki, 2026-11-29): the address, the beds, baths and square feet and the full description, to read and copy from. ?>
      <h2 class="sp-step-h">Listing <button type="button" class="sp-btn sp-btn-soft ad-info-btn" id="adInfoBtn">Listing Info</button></h2>
      <div class="ad-listing-row">
        <label class="sp-field">Listing
          <select name="listing" id="adListing">
            <?php $first = true; foreach (plan_listing_groups($ad_listings) as $gname => $group): ?>
            <optgroup label="<?= $e($gname) ?>">
              <?php foreach ($group as $l): ?>
              <option value="<?= $e($l['id']) ?>" <?php [$ag1, $ag2] = ads_agents_for_listing($conn, $l, $ad_agents); ?>data-agent="<?= (int)$ag1 ?>" data-agent2="<?= (int)$ag2 ?>" data-prefix="<?= $e(ads_prefix_for_listing($l)) ?>" data-addr="<?= $e(ads_address_caps($l)) ?>" data-specs="<?= $e(ads_specs_caps($l)) ?>" data-price="<?= $e(ads_price_for_listing($l)) ?>"<?= $first ? ' selected' : '' ?>><?= $e(implode('  ·  ', array_filter([($l['address'] !== '' ? $l['address'] : 'Address withheld') . ', ' . $l['city'], $l['price_text'], social_status_words((string)$l['status']), $l['agent']]))) ?></option>
              <?php $first = false; endforeach; ?>
            </optgroup>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="sp-field">File name prefix
          <input name="prefix" value="" maxlength="12">
        </label>
        <label class="sp-field">Seconds per slide
          <input type="number" name="hold" value="4" min="2" max="8" step="0.5">
        </label>
      </div>
    </section>

    <?php // One card a slide, its preview just above its text (Nikki, 2026-11-28). Every card is the same plain form
          // (2026-11-29: "don't worry about explaining what is what and over managing the form. Let's keep it simple: option
          // for Image only, option for logo or no logo, Headline, Text 1, Text 2"). The photo tools keep to the right. ?>
    <div class="ad-grid">
      <div class="ad-col" id="adSlideCol">
        <?php // Up to five content slides, one card a slot; the first two are in use to begin with. kind[slot] is hidden: it
              // says only that the second slide's Text 2 starts as the price and is drawn as one. ?>
        <?php foreach (ADS_SLOTS as $n => $slot): ?>
        <section class="sp-step ad-slide" data-slot="<?= $e($slot) ?>"<?= $n < 2 ? '' : ' hidden' ?>>
          <h2 class="sp-step-h"><i class="ad-slide-n">Slide <?= $n + 1 ?></i><?php if ($n > 0): ?><button type="button" class="ad-remove" data-slot="<?= $e($slot) ?>">Remove</button><?php endif; ?></h2>
          <input type="hidden" name="use[<?= $e($slot) ?>]" value="<?= $n < 2 ? '1' : '0' ?>">
          <input type="hidden" name="kind[<?= $e($slot) ?>]" value="<?= $slot === 'c2' ? 'price' : 'headline' ?>">
          <div class="ad-stages" data-slot="<?= $e($slot) ?>"></div>
          <div class="ad-opts">
            <label class="sp-check"><input type="checkbox" name="image[<?= $e($slot) ?>]" value="1"> Image only</label>
            <label class="sp-check"><input type="checkbox" name="logo[<?= $e($slot) ?>]" value="1" checked> Logo</label>
          </div>
          <div class="ad-f-text">
            <label class="sp-field">Headline
              <textarea name="headline[<?= $e($slot) ?>]" rows="2" maxlength="90"></textarea>
            </label>
            <div class="sp-two">
              <label class="sp-field">Text 1
                <input name="line1[<?= $e($slot) ?>]" maxlength="80">
              </label>
              <label class="sp-field">Text 2
                <input name="line2[<?= $e($slot) ?>]" maxlength="80">
              </label>
            </div>
          </div>
        </section>
        <?php endforeach; ?>
        <div class="ad-add">
          <button type="button" class="sp-btn sp-btn-soft" id="adAdd">+ Add a slide</button>
          <span class="sp-note" id="adAddNote"></span>
        </div>

        <section class="sp-step ad-slide" data-slot="agent">
          <h2 class="sp-step-h"><i class="ad-slide-n">Slide 3</i> Presented by</h2>
          <input type="hidden" name="pb_form" value="1">
          <div class="ad-opts">
            <label class="sp-check"><input type="checkbox" name="frame_agent" value="1" checked> Use this slide</label>
          </div>
          <div class="ad-only-agent">
            <div class="ad-stages" data-slot="agent"></div>
            <div class="ad-opts">
              <label class="sp-check"><input type="checkbox" name="pb_nophoto" value="1"> No photo</label>
              <label class="sp-check"><input type="checkbox" name="logo[agent]" value="1" checked> Logo</label>
              <label class="sp-check"><input type="checkbox" name="pb_heads" value="1" checked> Headshots</label>
              <div class="sp-ranges ad-head-size">
                <label class="sp-range">Headshot size <input type="range" name="pb_head_size" min="50" max="140" step="5" value="100"><output>100%</output></label>
              </div>
              <?php // The names' size, for the ad size in view (every size together on All sizes): pb_name_size[size]. ?>
              <div class="sp-ranges ad-head-size">
                <label class="sp-range"><span id="adNameL">Name size</span> <input type="range" id="adNameSize" min="70" max="160" step="5" value="100"><output id="adNameOut">100%</output></label>
              </div>
            </div>
            <div class="sp-two">
              <label class="sp-field">Broker
              <select name="agent" id="adAgent">
                  <option value="0">None</option>
                  <?php foreach ($ad_agents as $a): ?>
                  <option value="<?= (int)$a['id'] ?>" data-name="<?= $e($a['name']) ?>" data-phone="<?= $e($ad_phones[$a['id']] ?? '') ?>"><?= $e($a['name']) ?><?= isset($ad_phones[$a['id']]) ? ' · ' . $e($ad_phones[$a['id']]) : ' · no phone on the profile' ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label class="sp-field">Second broker
              <select name="agent2">
                  <option value="0">None</option>
                  <?php foreach ($ad_agents as $a): ?>
                  <option value="<?= (int)$a['id'] ?>" data-name="<?= $e($a['name']) ?>" data-phone="<?= $e($ad_phones[$a['id']] ?? '') ?>"><?= $e($a['name']) ?><?= isset($ad_phones[$a['id']]) ? ' · ' . $e($ad_phones[$a['id']]) : ' · no phone on the profile' ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
            </div>
            <div class="sp-two">
              <label class="sp-field">Text above the name
                <input name="pb_label" value="Presented by" maxlength="40">
              </label>
              <label class="sp-field">Website text
                <input name="pb_site" value="monthaus.com" maxlength="50">
              </label>
            </div>
            <?php // Each broker's name and phone as they read on the ad: the boxes hold the profile's, to edit. ?>
            <div class="sp-two">
              <label class="sp-field">Name
                <input name="pb_name[1]" maxlength="60">
              </label>
              <label class="sp-field">Phone
                <input name="pb_phone[1]" maxlength="40">
              </label>
            </div>
            <div class="sp-two">
              <label class="sp-field">Second name
                <input name="pb_name[2]" maxlength="60">
              </label>
              <label class="sp-field">Second phone
                <input name="pb_phone[2]" maxlength="40">
              </label>
            </div>
          </div>
        </section>

        <section class="sp-step">
          <h2 class="sp-step-h">Save and download</h2>
          <div class="ad-save">
            <label class="sp-field">Name
              <input id="adSaveName" maxlength="80" autocomplete="off">
            </label>
            <button type="button" class="sp-btn" id="adSave">Save</button>
            <button type="button" class="sp-btn sp-btn-soft" id="adSaveNew" hidden>Save as new</button>
          </div>
          <p class="ad-save-msg" id="adSaveMsg"></p>
          <?php // The GIF's own options (2026-11-29): twice the pixels for a high-density screen, and the 1 MB cap on or off.
                // Both ticked to start since 2026-11-30: the papers take a 2x file, and it still has to be under 1 MB. ?>
          <input type="hidden" name="gif_form" value="1">
          <div class="ad-opts">
            <label class="sp-check"><input type="checkbox" name="gif_scale" value="2" checked> GIF at 2x</label>
            <label class="sp-check"><input type="checkbox" name="gif_cap" value="1" checked> Keep under 1 MB</label>
          </div>
          <div class="sp-actions">
            <button type="submit" class="sp-btn" name="export" value="all">Download all sizes (ZIP)</button>
            <button type="submit" class="sp-btn sp-btn-soft ad-one" name="export" value="gif">Download GIF</button>
            <button type="submit" class="sp-btn sp-btn-soft ad-one" name="export" value="slides">Download slides (JPG, hi-res)</button>
            <button type="button" class="sp-btn sp-btn-soft ad-one" id="adProbe">Check GIF size</button>
          </div>
          <p class="sp-help" id="adSize"></p>
          <?php // Add to placement (Nikki, 2026-11-29): the GIF onto an agent's Advertising placement with its tagged link
                // (ad_place.php), then that placement opens in a new tab. No names on these boxes: they are not part of
                // the ad, so a saved ad does not keep them and the downloads do not post them. ?>
          <div class="ad-place" id="adPlace">
            <h3 class="ad-place-h">Add to placement</h3>
            <div class="sp-two">
              <label class="sp-field">Agent
                <select id="adPlaceAgent">
                  <option value="0">Choose an agent</option>
                  <?php if (!empty($ad_teams)): ?>
                  <optgroup label="Teams">
                    <?php foreach ($ad_teams as $tid => $tname): ?>
                    <option value="<?= (int)$tid ?>"><?= $e($tname) ?></option>
                    <?php endforeach; ?>
                  </optgroup>
                  <optgroup label="Agents">
                  <?php endif; ?>
                  <?php foreach ($ad_agents as $a): ?>
                  <option value="<?= (int)$a['id'] ?>"><?= $e($a['name']) ?></option>
                  <?php endforeach; ?>
                  <?php if (!empty($ad_teams)): ?></optgroup><?php endif; ?>
                </select>
              </label>
              <label class="sp-field">Placement
                <select id="adPlaceCamp"><option value="new">New placement</option></select>
              </label>
            </div>
            <div class="sp-two" id="adPlaceNew">
              <label class="sp-field">Outlet
                <select id="adPlaceOutlet">
                  <?php foreach (mk_ad_outlets() as $ok => $on): ?>
                  <option value="<?= $e($ok) ?>"><?= $e($on) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label class="sp-field">Name
                <input id="adPlaceName" maxlength="120" autocomplete="off">
              </label>
            </div>
            <div class="sp-actions">
              <button type="button" class="sp-btn" id="adPlaceAll">Add all sizes</button>
              <button type="button" class="sp-btn sp-btn-soft ad-one" id="adPlaceOne">Add this size</button>
            </div>
            <p class="sp-help" id="adPlaceMsg"></p>
          </div>
        </section>
      </div>

      <div class="ad-col ad-side">
        <section class="sp-step">
          <h2 class="sp-step-h">Photos</h2>
          <div class="ad-pills ad-for" id="adSlides">
            <span class="ad-pills-l">Photo for</span>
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
          <button type="button" class="ad-grad-reset" id="adBgNone" style="margin:0 0 6px" hidden>No background</button>
          <div class="sp-framing" style="margin-top:14px">
            <div class="sp-framer empty ad-framer" id="adFramer"><img id="adFramerImg" alt="" draggable="false"><span class="sp-framer-hint">Drag to move</span></div>
            <label class="sp-zoom">Zoom <input type="range" id="adZoom" min="1" max="3" step="0.02" value="1"></label>
          </div>
          <?php // Full Bleed's gradient behind the text (2026-11-28): how far it reaches and how dark it is, for the whole ad. ?>
          <?php // The Background's own gradient (2026-11-29): how far the slate covers the picture and how strongly. Shown with the Background pill. ?>
          <div class="ad-grad" id="adBgGrad" hidden>
            <span class="sp-look-l">Background gradient</span><button type="button" class="ad-grad-reset" id="adBgGradReset" hidden>Reset</button>
            <div class="sp-ranges">
              <label class="sp-range">Size <input type="range" name="bg_size" min="40" max="160" step="5" value="100"><output>100%</output></label>
              <label class="sp-range">Strength <input type="range" name="bg_strength" min="0" max="150" step="5" value="100"><output>100%</output></label>
            </div>
          </div>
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
        </section>

      </div>
    </div>
  </form>

  <dialog class="ad-info" id="adInfo" aria-labelledby="adInfoT">
    <div class="ad-info-h"><h2 id="adInfoT">Listing Info</h2><button type="button" class="ad-info-x" id="adInfoX" aria-label="Close">×</button></div>
    <div class="ad-info-b" id="adInfoB"></div>
  </dialog>

<script src="/assets/js/photo-tabs.js?v=<?= (int)@filemtime(__DIR__ . '/../assets/js/photo-tabs.js') ?>"></script>
<script>
(function () {
  const form = document.getElementById('adForm');
  const f = n => form.querySelector('[name="' + n + '"]');
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const RENDER = <?= json_encode($render_url) ?>, EXPORT = <?= json_encode($export_url) ?>, PHOTOS = <?= json_encode($photos_url) ?>;
  const UPLOAD = <?= json_encode($upload_url) ?>, DELETE_URL = <?= json_encode($delete_url) ?>;
  // The slides: up to five content slides in the slots c1 to c5 (always filled from c1 up), then Presented by. MAX in all.
  const CONTENT = <?= json_encode(ADS_SLOTS) ?>, SLOTS = CONTENT.concat(['agent']), MAX = <?= (int)ADS_MAX_SLIDES ?>;
  const INFO = <?= json_encode($info_url) ?>, SAVED = <?= json_encode($saved_url) ?>;
  const OPEN = <?= json_encode($ad_open ?? '') ?>;   // a saved ad to open as the page loads (the Digital + Print page's links)
  let savedList = <?= json_encode($ad_saved) ?>, savedId = '';   // the saved ads, and the one in hand ('' = not yet saved)
  const SIZES = <?= json_encode($boxes) ?>;   // key → {name, w, h, layout, pw (0 = from the Photo width choice), ph}
  const STYLES = <?= json_encode($style_list) ?>;   // key → {name, sizes}
  const stylePills = document.getElementById('adStyles');
  let style = <?= json_encode(ADS_STYLE_DEFAULT) ?>;   // the layout: bleed (Full Bleed, the photo is the whole ad) or classic
  const slideCol = document.getElementById('adSlideCol'), sizePills = document.getElementById('adSizes'), slidePills = document.getElementById('adSlides');
  const cardOf = s => form.querySelector('.ad-slide[data-slot="' + s + '"]');
  const stagesOf = s => form.querySelector('.ad-stages[data-slot="' + s + '"]');   // a slide's previews, in its own card
  const photos = document.getElementById('adPhotos'), sideRow = document.getElementById('adSide');
  const framer = document.getElementById('adFramer'), fimg = document.getElementById('adFramerImg'), zoomCtl = document.getElementById('adZoom');
  const sizeOut = document.getElementById('adSize'), addBtn = document.getElementById('adAdd'), addNote = document.getElementById('adAddNote');
  let mode = '970x250', act = 'c1', tiles = [];   // one size to start: its preview and its text fit a screen together
  const agentTouched = { agent: false, agent2: false };   // a broker chosen by hand stays when the listing changes
  let prefixTouched = false;                               // and so does a prefix typed by hand
  const openGroups = new Set(['Listing photos']);   // the folding headers that are open; the stock library's areas start shut
  const HELP = {
    all: 'One ZIP with a GIF for every size. A minute or two, longer at 2x.',
    one: 'Check GIF size shows what the GIF weighs and what it took. The JPGs are the slides at four times the size.',
  };

  // ── Which slides are on, and what each is ──
  const used = s => s === 'c1' || f('use[' + s + ']').value === '1';
  const textKind = s => f('kind[' + s + ']').value;   // headline, or price: its Text 2 starts as the price and is drawn as one
  const kindOf = s => s === 'agent' ? 'agent' : (f('image[' + s + ']').checked ? 'image' : textKind(s));
  const anyone = () => f('agent').value !== '0' || f('agent2').value !== '0';   // Presented by needs a broker
  const noPhoto = () => f('pb_nophoto').checked;
  // The slate has a picture ghosted on it in Classic, and on Presented by with no photo in either layout: the "Background" slot.
  const bgOn = () => style === 'classic' || (f('frame_agent').checked && anyone() && noPhoto());
  const BG_DEFAULT = <?= json_encode('stock:' . ADS_TEXTURE_DEFAULT) ?>;
  const on = s => s === 'bg' ? bgOn() : (s === 'agent' ? (f('frame_agent').checked && anyone()) : used(s));
  const visible = () => SLOTS.filter(on);
  const contentCount = () => CONTENT.filter(used).length;
  const cur = () => mode === 'all' ? '970x250' : mode;                      // the size the framer is shaped for
  const sizesNow = () => STYLES[style].sizes;
  const wholeAd = s => s !== 'bg' && (kindOf(s) === 'image' || (s === 'agent' && noPhoto()));   // a slide with no panel: one photo (or none) across the ad
  const twoSided = () => style === 'classic' && act !== 'bg' && !wholeAd(act) && (mode === 'all' || SIZES[mode].layout === 'tri');   // Classic's sizes with a photo either side of the panel
  const side = () => twoSided() ? (form.querySelector('input[name="_side"]:checked') || {}).value || '' : '';
  const fld = (n, s) => f(n + side() + '[' + (s || act) + ']');

  // ── The previews: each slide's, in its own card above its text. One size in view: that slide at that size. All sizes:
  // that slide at every size, the wide ones first, each at the same scale so they compare. ──
  const orderAll = () => { const z = sizesNow(); return z.filter(k => SIZES[k].w >= 700).concat(z.filter(k => SIZES[k].w < 700)); };
  function buildStages() {
    SLOTS.forEach(s => {
      const el = stagesOf(s), isOn = on(s);
      const sig = isOn ? style + '|' + mode : (s === 'agent' && f('frame_agent').checked ? 'nobody' : 'off');
      if (el.dataset.sig === sig) return;   // the same previews as before: only their content changes
      el.dataset.sig = sig;
      if (!isOn) { el.innerHTML = sig === 'nobody' ? '<p class="ad-stage-none">Choose a broker below to see this slide.</p>' : ''; return; }
      el.innerHTML = (mode === 'all' ? orderAll() : [mode]).map(z => {
        const b = SIZES[z];
        return '<div class="ad-stage" data-size="' + z + '" data-slot="' + s + '"' + (mode === 'all' ? ' title="Click to work on this size"' : '') + '>'
             + (mode === 'all' ? '<div class="ad-stage-l">' + esc(b.name) + '  ·  ' + z.replace('x', ' × ') + '</div>' : '')
             + '<div class="ad-stage-box"><iframe title="Preview" width="' + b.w + '" height="' + b.h + '" style="width:' + b.w + 'px;height:' + b.h + 'px" scrolling="no"></iframe><div class="ad-busy"></div></div></div>';
      }).join('');
    });
    scale(); render();
  }
  // update(slot) redraws one slide's previews (its own text or photo changed), update() every slide's.
  let timer; const dirty = new Set();
  function update(s) {
    (s ? [s] : SLOTS).forEach(x => dirty.add(x));
    clearTimeout(timer); timer = setTimeout(() => { const ks = Array.from(dirty); dirty.clear(); render(ks); }, 250);
  }
  async function render(ks) {
    const vis = visible();
    await Promise.all(Array.from(form.querySelectorAll('.ad-stage')).filter(s => !ks || ks.includes(s.dataset.slot)).map(async s => {
      const i = vis.indexOf(s.dataset.slot); if (i < 0) return;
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
    SLOTS.forEach(k => {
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
    sizeOut.textContent = m === 'all' ? HELP.all : HELP.one; sizeOut.classList.remove('bad');
    slideCol.classList.toggle('one', m !== 'all');   // one size: each preview keeps in view above its text
    psizeSync(); nameSync(); buildStages(); setActive(act);
  }
  function setStyle(k) {
    style = k;
    f('style').value = k;
    stylePills.querySelectorAll('.ad-pill').forEach(p => p.classList.toggle('on', p.dataset.style === k));
    // The Photo size slider is Classic's: Full Bleed has no panel. The gradient is Full Bleed's.
    document.getElementById('adGrad').hidden = k !== 'bleed';
    setMode(mode);
  }
  const upd = () => update(act === 'bg' ? undefined : act);   // the background is on every slide: all of them redraw
  stylePills.addEventListener('click', e => { const p = e.target.closest('.ad-pill'); if (p) setStyle(p.dataset.style); });
  // The slide in hand: the one the photo tools work on. Its card is marked; each card's chip says where it plays.
  function setActive(s) {
    if (!on(s)) s = 'c1';
    act = s;
    const vis = visible();
    // "Photo for": every slide in use that shows a photo.
    slidePills.innerHTML = '<span class="ad-pills-l">Photo for</span>' + vis.filter(v => !(v === 'agent' && noPhoto())).map(v =>
      '<button type="button" class="ad-pill' + (v === s ? ' on' : '') + '" data-slot="' + v + '">Slide ' + (vis.indexOf(v) + 1) + '</button>').join('')
      + (bgOn() ? '<button type="button" class="ad-pill' + (s === 'bg' ? ' on' : '') + '" data-slot="bg">Background</button>' : '');
    document.getElementById('adBgNone').hidden = s !== 'bg';
    document.getElementById('adBgGrad').hidden = s !== 'bg';
    document.getElementById('adShare').hidden = style !== 'classic' || s === 'bg';   // Classic's Photo size; not while the background is in hand
    form.querySelectorAll('.ad-slide').forEach(c => {
      const i = vis.indexOf(c.dataset.slot);
      c.classList.toggle('act', c.dataset.slot === s); c.classList.toggle('off', i < 0);
      c.querySelector('.ad-slide-n').textContent = i < 0 ? 'Off' : 'Slide ' + (i + 1);
    });
    sideRow.hidden = !twoSided();
    shapeFramer(); framerLoad(); paintBadges();
  }
  sizePills.addEventListener('click', e => { const p = e.target.closest('.ad-pill'); if (p) setMode(p.dataset.size); });
  slidePills.addEventListener('click', e => { const p = e.target.closest('.ad-pill'); if (p) setActive(p.dataset.slot); });
  // A click on a preview, or working in a slide's card, puts that slide in hand; on All sizes a preview also opens its size.
  slideCol.addEventListener('click', e => {
    const s = e.target.closest('.ad-stage'); if (!s) return;
    if (mode === 'all') setMode(s.dataset.size);
    setActive(s.dataset.slot);
  });
  slideCol.addEventListener('focusin', e => { const c = e.target.closest('.ad-slide'); if (c && c.dataset.slot !== act && on(c.dataset.slot)) setActive(c.dataset.slot); });

  // ── Text 1 and Text 2 start as what the listing gives: the address, then the beds, baths and square feet (the price on
  // the slide that carries it) ──
  const given = () => { const d = (f('listing').selectedOptions[0] || {}).dataset || {}; return { addr: d.addr || '', specs: d.specs || '', price: d.price || '' }; };
  function fillText(s) { const g = given(); f('line1[' + s + ']').value = g.addr; f('line2[' + s + ']').value = textKind(s) === 'price' ? g.price : g.specs; }

  // ── Adding and removing slides (Nikki, 2026-11-29: "the option to add more slides, up to 5 total") ──
  // What a content slide carries, by field name; a slot's fields are name[slot].
  const TEXTS = ['kind', 'headline', 'line1', 'line2'], TICKS = ['image', 'logo'];
  const FRAMING = ['photo', 'zoom', 'fx', 'fy', 'photo2', 'zoom2', 'fx2', 'fy2'];
  function copySlot(from, to) {
    TEXTS.concat(FRAMING).forEach(n => { f(n + '[' + to + ']').value = f(n + '[' + from + ']').value; });
    TICKS.forEach(n => { f(n + '[' + to + ']').checked = f(n + '[' + from + ']').checked; });
  }
  // A slot as a new slide finds it: a text slide's fields, the logo on.
  function clearSlot(s) {
    f('kind[' + s + ']').value = 'headline'; f('headline[' + s + ']').value = '';
    f('image[' + s + ']').checked = false; f('logo[' + s + ']').checked = true;
    fillText(s);
  }
  addBtn.addEventListener('click', () => {
    const s = CONTENT.find(x => !used(x)); if (!s || visible().length >= MAX) return;
    clearSlot(s);
    f('use[' + s + ']').value = '1';
    f('image[' + s + ']').checked = true;   // a new slide starts as a photo alone; untick Image only for a headline and text
    syncSlides(); setActive(s);
    cardOf(s).scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  });
  slideCol.addEventListener('click', e => {
    const b = e.target.closest('.ad-remove'); if (!b) return;
    const n = CONTENT.indexOf(b.dataset.slot), last = contentCount() - 1; if (n < 1) return;
    for (let i = n; i < last; i++) copySlot(CONTENT[i + 1], CONTENT[i]);   // the slides after it move up one
    f('use[' + CONTENT[last] + ']').value = '0'; clearSlot(CONTENT[last]);
    if (CONTENT.indexOf(act) >= n) act = CONTENT[Math.max(0, Math.min(n, last - 1))];
    SLOTS.forEach(s => { delete stagesOf(s).dataset.sig; });   // every card after it shows another slide now
    syncSlides();
  });
  // A card in use shows; its text boxes hide while it is an image alone.
  function syncCards() {
    CONTENT.forEach(s => { const c = cardOf(s); c.hidden = !used(s); c.querySelector('.ad-f-text').hidden = kindOf(s) === 'image'; });
    const full = visible().length >= MAX || contentCount() >= CONTENT.length;
    addBtn.disabled = full;
    addNote.textContent = full ? 'Five slides is the most.' : '';
  }

  // ── Photos ──
  function badges(id) {
    const vis = visible(), out = [];
    const rights = style === 'classic' && (mode === 'all' || SIZES[mode].layout === 'tri');   // the sizes in view have a right-hand photo
    vis.forEach((s, i) => {
      if (s === 'agent' && noPhoto()) return;   // that slide shows no photo
      if (f('photo[' + s + ']').value === id) out.push(String(i + 1));
      if (rights && !wholeAd(s) && f('photo2[' + s + ']').value === id) out.push((i + 1) + 'R');
    });
    if (bgOn() && f('photo[bg]').value === id) out.push('BG');
    return out;
  }
  function paintBadges() {
    const mine = fld('photo').value;
    photos.querySelectorAll('.sp-photo').forEach(el => {
      el.querySelector('.ad-badge').textContent = badges(el.dataset.id).join(' ');
      el.classList.toggle('on', el.dataset.id === mine);
    });
  }
  function setPhoto(s, sfx, id) { f('photo' + sfx + '[' + s + ']').value = id; f('zoom' + sfx + '[' + s + ']').value = 1; f('fx' + sfx + '[' + s + ']').value = 50; f('fy' + sfx + '[' + s + ']').value = 50; }
  const listingTiles = () => tiles.filter(p => !p.own && !p.stock);
  // The tiles under their headers: the listing's own, the person's uploads, then the stock library, one header an area.
  function drawTiles() {
    const groups = [];
    for (const p of tiles) { const name = p.own ? 'Your photos' : (p.stock ? p.group : 'Listing photos'); let g = groups.find(x => x.name === name); if (!g) groups.push(g = { name: name, stock: !!p.stock, list: [] }); g.list.push(p); }
    let html = '';   // the chooser's tabs say when a listing has no photos (assets/js/photo-tabs.js, 2026-12-16)
    groups.forEach((g, gi) => {
      const open = openGroups.has(g.name);
      html += '<button type="button" class="sp-group sp-grp" data-grp="' + gi + '" data-name="' + esc(g.name) + '" aria-expanded="' + open + '">' + esc(g.name) + ' <b>' + g.list.length + '</b></button>'
            + g.list.map(p => '<label class="sp-photo' + (p.own ? ' own' : '') + '" data-grp="' + gi + '" data-id="' + esc(p.id) + '"' + (open ? '' : ' hidden') + (p.caption ? ' title="' + esc(p.caption) + '"' : '') + '><img src="' + esc(p.thumb) + '" alt="" loading="lazy"><span class="ad-badge"></span>'
                + (p.own ? '<button type="button" class="sp-del" data-id="' + esc(p.id) + '" title="Remove this photo" aria-label="Remove this photo">×</button>' : '') + '</label>').join('');
    });
    photos.innerHTML = html;
  }
  // A fresh listing gives each slot a photo in feed order: the first two slides, then Presented by, then the slides she may add.
  const PHOTO_ORDER = ['c1', 'c2', 'agent', 'c3', 'c4', 'c5'];
  // keep = the tiles changed (a photo added or removed), not the listing: every slide keeps its photo and framing.
  async function loadPhotos(keep) {
    if (!keep) photos.innerHTML = '<div class="sp-wait">Loading photos…</div>';
    const u = new URL(PHOTOS, location.origin); u.searchParams.set('kind', 'property'); u.searchParams.set('subject', f('listing').value);
    let j = { photos: [] };
    try { j = await (await fetch(u, { credentials: 'same-origin' })).json(); } catch (e) {}
    tiles = j.photos || [];
    const mls = listingTiles(), pick = i => (mls.length ? mls[i % mls.length] : { id: '' }).id;
    if (!keep) {
      // Its photos in feed order down the slides, and the ones three on for the right-hand sides.
      PHOTO_ORDER.forEach((s, i) => { setPhoto(s, '', pick(i)); setPhoto(s, '2', pick(i + 3)); });
    } else {
      // A photo that is gone (removed from her uploads) gives its slide back to the listing's.
      PHOTO_ORDER.forEach((s, i) => ['', '2'].forEach(sfx => { const id = f('photo' + sfx + '[' + s + ']').value; if (id && !tiles.some(p => p.id === id)) setPhoto(s, sfx, pick(i)); }));
    }
    // A background that is not among these photos (another listing's, or one removed) goes back to the usual one.
    { const id = f('photo[bg]').value; if (id && id !== 'none' && !tiles.some(p => p.id === id)) { setPhoto('bg', '', BG_DEFAULT); f('fy[bg]').value = 40; } }
    // A header whose photo is on a slide is open, so what is in use can be seen.
    SLOTS.forEach(s => ['', '2'].forEach(sfx => { const t = tiles.find(p => p.id === f('photo' + sfx + '[' + s + ']').value); if (t && t.own && on(s)) openGroups.add('Your photos'); }));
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
      if (!confirm('Remove this photo from your Content Library? Ads you already downloaded are not affected.')) return;
      const fd = new FormData(); fd.append('csrf_token', f('csrf_token').value); fd.append('id', del.dataset.id);
      let j = {};
      try { j = await (await fetch(DELETE_URL, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); } catch (err) { j = { error: 'That did not work. Please try again.' }; }
      if (j.error) { alert(j.error); return; }
      loadPhotos(true); return;
    }
    const tile = e.target.closest('.sp-photo'); if (!tile) return;
    e.preventDefault();
    setPhoto(act, side(), tile.dataset.id); framerLoad(); paintBadges(); upd();
  });
  // Her own photos: the Instagram tools' uploads. A new one lands under Your photos and goes on the slide in hand.
  const drop = document.getElementById('adDrop'), dropMsg = document.getElementById('adDropMsg'), fileIn = document.getElementById('adFile');
  // The chooser's tabs: Upload, Listing Photos, Stock Photos, Content Library. The tab follows the photo of the slide in hand.
  if (window.MHPhotoTabs) MHPhotoTabs(photos, { drop: drop, id: t => t.dataset.id || '',
    picked: () => { const i = f('photo' + side() + '[' + act + ']'); return i && i.value ? [i.value] : []; },
    empty: { listing: 'This listing has no photos in the feed. Use Stock Photos or upload your own.' } });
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

  // ── Presented by: the names' size, each ad size its own. The slider is the size in view; on All sizes it moves every size. ──
  const nameCtl = document.getElementById('adNameSize'), nameL = document.getElementById('adNameL'), nameOut = document.getElementById('adNameOut');
  const nameFld = z => f('pb_name_size[' + z + ']');
  function nameSync() {
    const all = mode === 'all', same = Object.keys(SIZES).every(k => nameFld(k).value === nameFld(cur()).value);
    nameCtl.value = nameFld(cur()).value;
    nameL.textContent = all ? 'Name size, every size' : 'Name size, ' + SIZES[cur()].name;
    nameOut.textContent = (all && !same) ? 'varies' : nameCtl.value + '%';
  }
  nameCtl.addEventListener('input', () => {
    (mode === 'all' ? Object.keys(SIZES) : [mode]).forEach(k => { nameFld(k).value = nameCtl.value; });
    nameOut.textContent = nameCtl.value + '%'; update('agent');
  });

  // ── The background: none at all, at a click (any tile brings one back) ──
  document.getElementById('adBgNone').addEventListener('click', () => { f('photo[bg]').value = 'none'; framerLoad(); paintBadges(); update(); });

  // ── The gradient: the readouts, and Reset once either has moved ──
  const gradReset = document.getElementById('adGradReset');
  const bgGradReset = document.getElementById('adBgGradReset');
  function showGrad() {
    ['scrim_size', 'scrim_strength', 'bg_size', 'bg_strength'].forEach(n => { f(n).parentElement.querySelector('output').textContent = f(n).value + '%'; });
    gradReset.hidden = f('scrim_size').value === '100' && f('scrim_strength').value === '100';
    bgGradReset.hidden = f('bg_size').value === '100' && f('bg_strength').value === '100';
  }
  gradReset.addEventListener('click', () => { f('scrim_size').value = 100; f('scrim_strength').value = 100; showGrad(); update(); });
  bgGradReset.addEventListener('click', () => { f('bg_size').value = 100; f('bg_strength').value = 100; showGrad(); update(); });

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
    psizeL.textContent = all ? 'Photo size: all slides, all sizes' : 'Photo size: all slides';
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
    // Full Bleed's photo is the whole ad, and so is an image-only slide's, so it is framed in the whole ad; Classic's in
    // its photo box, at the size it has now.
    if (act === 'bg') {   // the slate's own shape: the panel in Classic (what the photo leaves), the whole ad on a no-photo slide alone
      const p = psizePct(cur()) / 100;
      if (style !== 'classic') framer.style.aspectRatio = b.w + ' / ' + b.h;
      else if (b.layout === 'top') framer.style.aspectRatio = b.w + ' / ' + Math.round(b.h * (1 - p));
      else framer.style.aspectRatio = Math.round(b.w * (1 - p * (b.layout === 'tri' ? 2 : 1))) + ' / ' + b.h;
    }
    else if (style === 'bleed' || wholeAd(act)) framer.style.aspectRatio = b.w + ' / ' + b.h;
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
  zoomCtl.addEventListener('input', () => { fld('zoom').value = zoomCtl.value; framerApply(); upd(); });
  let drag = null;
  framer.addEventListener('pointerdown', e => { if (!fimg.getAttribute('src')) return; framer.setPointerCapture(e.pointerId); drag = { x: e.clientX, y: e.clientY, fx: +fld('fx').value, fy: +fld('fy').value }; framer.classList.add('dragging'); });
  framer.addEventListener('pointermove', e => {
    if (!drag) return;
    const Z = parseFloat(fld('zoom').value), bw = framer.clientWidth, bh = framer.clientHeight;
    const nat = (fimg.naturalWidth && fimg.naturalHeight) ? fimg.naturalWidth / fimg.naturalHeight : bw / bh;
    const ox = Math.max(1, Math.max(bw, bh * nat) * Z - bw), oy = Math.max(1, Math.max(bh, bw / nat) * Z - bh);
    fld('fx').value = Math.round(Math.max(0, Math.min(100, drag.fx - (e.clientX - drag.x) / ox * 100)));
    fld('fy').value = Math.round(Math.max(0, Math.min(100, drag.fy - (e.clientY - drag.y) / oy * 100)));
    framerApply(); upd();
  });
  ['pointerup', 'pointercancel'].forEach(ev => framer.addEventListener(ev, () => { drag = null; framer.classList.remove('dragging'); }));

  // ── The listing drives the broker (until the broker is chosen by hand), the prefix, the text shown faintly and the photos ──
  // A team's listing starts with the team's first two brokers, any other with its list and co-list brokers (ads_agents_for_listing()).
  function syncAgent() {
    const d = (f('listing').selectedOptions[0] || {}).dataset || {};
    [['agent', d.agent], ['agent2', d.agent2]].forEach(([sel, want]) => {
      if (agentTouched[sel]) return;
      want = want || '0';
      f(sel).value = f(sel).querySelector('option[value="' + want + '"]') ? want : '0';
    });
    if (!prefixTouched) f('prefix').value = d.prefix || '';   // ADN for an Aspen MLS listing, VD for a Vail MLS one, else none
    CONTENT.forEach(fillText);   // Text 1 and Text 2 start afresh with another listing
  }
  // The name and phone boxes hold what the chosen broker's profile gives, to edit; another broker starts them afresh.
  const pbBroker = { 1: null, 2: null };
  function syncPb() {
    [['agent', 1], ['agent2', 2]].forEach(([sel, n]) => {
      const d = (f(sel).selectedOptions[0] || {}).dataset || {}, none = f(sel).value === '0';
      const fresh = pbBroker[n] !== f(sel).value; pbBroker[n] = f(sel).value;
      [['pb_name', d.name], ['pb_phone', d.phone]].forEach(([fn, v]) => {
        const box = f(fn + '[' + n + ']');
        box.disabled = none;
        if (fresh) box.value = none ? '' : (v || '');
      });
    });
    form.querySelectorAll('.ad-only-agent').forEach(el => el.hidden = !f('frame_agent').checked);
    f('pb_head_size').parentElement.querySelector('output').textContent = f('pb_head_size').value + '%';
  }
  function syncSlides() { syncCards(); syncPb(); buildStages(); setActive(act); }
  const slotOf = n => (/\[(c\d|agent)\]$/.exec(n) || [])[1] || (/^pb_/.test(n) ? 'agent' : null);   // the slide a field belongs to
  form.addEventListener('change', e => {
    const n = e.target.name || '';
    if (n === 'listing') { syncAgent(); syncSlides(); loadPhotos(); return; }
    if (n === 'agent' || n === 'agent2') agentTouched[n] = true;
    if (n === '_side') { framerLoad(); paintBadges(); return; }
    if (n === 'frame_agent' && e.target.checked && contentCount() >= MAX) {   // no room: five content slides already
      e.target.checked = false; addNote.textContent = 'Five slides is the most: remove one to use Presented by.'; return;
    }
    if (n === 'agent' || n === 'agent2' || n === 'frame_agent' || n === 'pb_nophoto' || /^image\[/.test(n)) {
      syncSlides(); return;
    }
    if (n === 'prefix' || n === 'hold') return;   // the file's name and the GIF's pace: nothing a preview shows
    update(slotOf(n));
  });
  form.addEventListener('input', e => {
    const n = e.target.name || '';
    if (n === 'scrim_size' || n === 'scrim_strength' || n === 'bg_size' || n === 'bg_strength') { showGrad(); update(); return; }
    if (n === 'prefix') { prefixTouched = true; return; }
    if (n === 'pb_head_size') syncPb();
    if (/^(headline|line1|line2)\[/.test(n) || /^pb_/.test(n)) update(slotOf(n));
  });

  // ── The size readout: the GIF made once on the server, nothing downloaded ──
  document.getElementById('adProbe').addEventListener('click', async () => {
    sizeOut.classList.remove('bad');
    sizeOut.textContent = 'Making the GIF to weigh it (about fifteen seconds, longer for the Impact)…';
    try {
      const fd = new FormData(form); fd.set('probe', '1');
      const j = await (await fetch(EXPORT, { method: 'POST', body: fd, credentials: 'same-origin' })).json();
      sizeOut.textContent = j.error ? j.error : (j.text + (j.fits ? '. Under 1 MB.' : ''));
      sizeOut.classList.toggle('bad', !j.error && !j.fits);
    } catch (e) { sizeOut.textContent = 'The size check did not come back. Try again.'; }
  });
  form.addEventListener('submit', e => {
    const b = e.submitter; if (!b || b.name !== 'export') return;
    sizeOut.classList.remove('bad');
    sizeOut.textContent = b.value === 'all' ? 'Making all seven GIFs (a minute or two)… the download starts when they are ready.'
                        : (b.value === 'gif' ? 'Making the GIF (about fifteen seconds)' : 'Making the hi-res JPGs (about half a minute)') + '… the download starts when it is ready.';
  });

  // ── Add to placement: the GIF onto an agent's Advertising placement, with its tagged link (ad_place.php) ──
  (function () {
    const PLACE = <?= json_encode($place_url) ?>, OUTLET = { ADN: 'aspen_daily', VD: 'vail_daily' };
    const box = document.getElementById('adPlace'), pAgent = document.getElementById('adPlaceAgent'), pCamp = document.getElementById('adPlaceCamp'),
          pNew = document.getElementById('adPlaceNew'), pOutlet = document.getElementById('adPlaceOutlet'), pName = document.getElementById('adPlaceName'),
          pMsg = document.getElementById('adPlaceMsg');
    let agentPicked = false, namePicked = false, outletPicked = false;
    const showNew = () => { pNew.hidden = pCamp.value !== 'new'; };
    async function loadPlacements() {
      const id = pAgent.value;
      let j = { placements: [] };
      if (id !== '0') { try { j = await (await fetch(PLACE + '?agent=' + encodeURIComponent(id), { credentials: 'same-origin' })).json(); } catch (e) {} }
      if (pAgent.value !== id) return;   // she moved on while it loaded
      pCamp.innerHTML = (j.placements || []).map(p => '<option value="' + p.id + '">' + esc(p.text) + '</option>').join('') + '<option value="new">New placement</option>';
      showNew();
    }
    // Until she chooses otherwise: the ad's own broker, the listing as the new placement's name, the outlet its board's paper.
    function follow() {
      const opt = f('listing').selectedOptions[0];
      if (!agentPicked) {
        const a = f('agent').value;
        if (pAgent.value !== a && [...pAgent.options].some(o => o.value === a)) { pAgent.value = a; loadPlacements(); }
      }
      if (!namePicked) pName.value = listingLabel();
      if (!outletPicked && opt && OUTLET[opt.dataset.prefix]) pOutlet.value = OUTLET[opt.dataset.prefix];
    }
    pAgent.addEventListener('change', () => { agentPicked = true; loadPlacements(); });
    pCamp.addEventListener('change', showNew);
    pName.addEventListener('input', () => { namePicked = true; });
    pOutlet.addEventListener('change', () => { outletPicked = true; });
    form.addEventListener('change', e => { if (!box.contains(e.target)) follow(); });
    box.addEventListener('pointerenter', follow);
    box.addEventListener('focusin', e => { if (e.target !== pAgent && e.target !== pName && e.target !== pOutlet) follow(); });
    setTimeout(follow, 0);
    showNew();

    async function place(all) {
      follow();
      pMsg.classList.remove('bad');
      if (pAgent.value === '0') { pMsg.classList.add('bad'); pMsg.textContent = 'Choose an agent.'; return; }
      // The tab is opened now, on the click, and sent to the placement when the ad is on it: one opened later is blocked.
      const tab = window.open('', '_blank');
      if (tab) tab.document.write('<title>Adding the ad</title><p style="font:16px/1.5 system-ui,sans-serif;padding:48px;color:#1f242c">Adding the ad to the placement. This tab opens it when it is ready.</p>');
      pMsg.textContent = all ? 'Making all seven GIFs (a minute or two)…' : 'Making the GIF (about fifteen seconds)…';
      const fd = new FormData(form);
      fd.set('place_agent', pAgent.value); fd.set('place_campaign', pCamp.value); fd.set('place_platform', pOutlet.value);
      fd.set('place_name', pName.value.trim()); fd.set('place_sizes', all ? 'all' : 'one');
      let j;
      try { j = await (await fetch(PLACE, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); } catch (e) { j = { error: 'That did not go through. Please try again.' }; }
      if (!j.ok) { if (tab) tab.close(); pMsg.classList.add('bad'); pMsg.textContent = j.error || 'That did not go through. Please try again.'; if (j.url) loadPlacements(); return; }
      pMsg.innerHTML = 'Added ' + (j.added === 1 ? 'the ad' : j.added + ' sizes') + (j.added < j.asked ? ' of ' + j.asked + ' (the rest could not be made)' : '') + '. <a href="' + esc(j.url) + '" target="_blank">Open the placement</a>';
      if (tab) tab.location = j.url;
      const was = pCamp.value;
      await loadPlacements();
      if (was !== 'new') pCamp.value = was; else if (pCamp.options.length > 1) pCamp.selectedIndex = 0;   // the one just made is the newest
      showNew();
    }
    document.getElementById('adPlaceAll').addEventListener('click', () => place(true));
    document.getElementById('adPlaceOne').addEventListener('click', () => place(false));
  })();

  // ── Listing Info: the listing's details in a window, each with a Copy button ──
  const info = document.getElementById('adInfo'), infoB = document.getElementById('adInfoB');
  let infoParts = [];
  document.getElementById('adInfoBtn').addEventListener('click', async () => {
    infoB.innerHTML = '<p class="ad-info-wait">Loading…</p>';
    info.showModal();
    let j = {};
    try { j = await (await fetch(INFO + '?listing=' + encodeURIComponent(f('listing').value), { credentials: 'same-origin' })).json(); } catch (e) { j = { error: 'The details did not come back. Try again.' }; }
    if (j.error) { infoB.innerHTML = '<p class="ad-info-wait">' + esc(j.error) + '</p>'; return; }
    infoParts = [['Address', j.address], ['Beds / Baths / SF', j.specs], ['Description', j.description]];
    infoB.innerHTML = infoParts.map(([l, t], i) => '<section><div class="ad-info-l"><span>' + l + '</span>' + (t ? '<button type="button" class="ad-copy" data-i="' + i + '">Copy</button>' : '') + '</div>'
      + '<p class="ad-info-t">' + (t ? esc(t) : 'None in the feed.') + '</p></section>').join('');
  });
  document.getElementById('adInfoX').addEventListener('click', () => info.close());
  info.addEventListener('click', async e => {
    if (e.target === info) { info.close(); return; }   // a click on the backdrop
    const b = e.target.closest('.ad-copy'); if (!b) return;
    const text = (infoParts[+b.dataset.i] || [])[1] || '';
    try { await navigator.clipboard.writeText(text); }
    catch (err) { const t = document.createElement('textarea'); t.value = text; info.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); }
    b.textContent = 'Copied'; setTimeout(() => { b.textContent = 'Copy'; }, 1500);
  });

  // ── Saved ads: the form as it stands, kept under a name, and put back ──
  const saveName = document.getElementById('adSaveName'), saveMsg = document.getElementById('adSaveMsg'), saveNew = document.getElementById('adSaveNew');
  const savedBox = document.getElementById('adSaved'), savedRows = document.getElementById('adSavedList');
  const listingLabel = () => ((f('listing').selectedOptions[0] || {}).textContent || '').split('  ·  ')[0].trim();
  let nameTouched = false;
  saveName.addEventListener('input', () => { nameTouched = true; });
  const syncSaveName = () => { if (!nameTouched && !savedId) saveName.value = listingLabel(); };
  // Text that is still what the listing or the broker's profile gives is remembered as such, so it follows a change
  // (a new price, a new phone) when the ad is opened again; what she typed stays as typed.
  function ownDefaults() {
    const g = given(), d = {};
    CONTENT.forEach(s => {
      if (f('line1[' + s + ']').value.trim() === g.addr) d['line1[' + s + ']'] = 1;
      if (f('line2[' + s + ']').value.trim() === (textKind(s) === 'price' ? g.price : g.specs)) d['line2[' + s + ']'] = 1;
    });
    [['agent', 1], ['agent2', 2]].forEach(([sel, n]) => {
      const o = (f(sel).selectedOptions[0] || {}).dataset || {};
      if (f('pb_name[' + n + ']').value.trim() === (o.name || '')) d['pb_name[' + n + ']'] = 1;
      if (f('pb_phone[' + n + ']').value.trim() === (o.phone || '')) d['pb_phone[' + n + ']'] = 1;
    });
    return d;
  }
  function snapshot() {
    const fields = {}, checks = {};
    Array.from(form.elements).forEach(el => {
      if (!el.name || el.name === 'csrf_token' || el.name === '_side' || el.type === 'file' || el.type === 'submit' || el.type === 'button') return;
      if (el.type === 'checkbox') checks[el.name] = el.checked; else fields[el.name] = el.value;
    });
    const first = tiles.find(p => p.id === f('photo[c1]').value);
    return { v: 2, fields: fields, checks: checks, own: ownDefaults(), style: style, mode: mode, agentTouched: agentTouched, prefixTouched: prefixTouched,
             label: listingLabel(), slides: visible().length, thumb: first ? first.thumb : '' };
  }
  async function restore(d) {
    const fields = d.fields || {}, checks = d.checks || {}, own = d.own || {};
    if (!f('listing').querySelector('option[value="' + CSS.escape(fields.listing || '') + '"]')) return false;
    Array.from(form.elements).forEach(el => {
      if (!el.name || el.name === 'csrf_token' || el.name === '_side') return;
      if ((el.name === 'gif_scale' || el.name === 'gif_cap') && (d.v || 1) < 2) return;   // saved before 2x under 1 MB was the default (2026-11-30), some with the limit off from the experiments: it takes the defaults
      if (el.type === 'checkbox') { if (el.name in checks) el.checked = !!checks[el.name]; }
      else if (el.name in fields && el.type !== 'file') el.value = fields[el.name];
    });
    ['agent', 'agent2'].forEach(n => { if (f(n).selectedIndex < 0) f(n).value = '0'; });   // a broker no longer on the roster
    // What was the listing's or the profile's own text takes today's.
    const g = given();
    CONTENT.forEach(s => {
      if (own['line1[' + s + ']']) f('line1[' + s + ']').value = g.addr;
      if (own['line2[' + s + ']']) f('line2[' + s + ']').value = textKind(s) === 'price' ? g.price : g.specs;
    });
    [['agent', 1], ['agent2', 2]].forEach(([sel, n]) => {
      const o = (f(sel).selectedOptions[0] || {}).dataset || {};
      if (own['pb_name[' + n + ']']) f('pb_name[' + n + ']').value = o.name || '';
      if (own['pb_phone[' + n + ']']) f('pb_phone[' + n + ']').value = o.phone || '';
      pbBroker[n] = f(sel).value;   // the boxes are filled: syncPb() leaves them
    });
    Object.assign(agentTouched, d.agentTouched || { agent: true, agent2: true }); prefixTouched = !!d.prefixTouched;
    style = STYLES[d.style] ? d.style : style; mode = (d.mode === 'all' || SIZES[d.mode]) ? d.mode : mode; act = 'c1';
    SLOTS.forEach(s => { delete stagesOf(s).dataset.sig; });
    await loadPhotos(true);   // this listing's photos; every slide keeps the one it was saved with
    syncCards(); syncPb(); showGrad(); nameSync(); setStyle(style);
    return true;
  }
  const when = t => { const d = new Date(t * 1000); return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' }) + ', ' + d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }); };
  function drawSaved() {
    savedBox.hidden = !savedList.length;
    document.getElementById('adSavedN').textContent = savedList.length;
    savedRows.innerHTML = savedList.map(s => '<div class="ad-saved-row' + (s.id === savedId ? ' on' : '') + '">'
      + (s.thumb ? '<img src="' + esc(s.thumb) + '" alt="" loading="lazy">' : '<span class="ad-saved-ph"></span>')
      + '<div><div class="ad-saved-n">' + esc(s.name) + '</div><div class="ad-saved-m">' + esc([s.label !== s.name ? s.label : '', s.slides ? s.slides + ' slides' : '', when(s.saved), s.here ? '' : 'listing no longer in the feed'].filter(Boolean).join('  ·  ')) + '</div></div>'
      + '<div class="ad-saved-a"><button type="button" data-open="' + s.id + '"' + (s.here ? '' : ' disabled') + '>Open</button><button type="button" class="del" data-del="' + s.id + '">Delete</button></div></div>').join('');
    saveNew.hidden = !savedId;
  }
  async function save(asNew) {
    const fd = new FormData(); fd.append('csrf_token', f('csrf_token').value);
    fd.append('name', saveName.value.trim() || listingLabel()); fd.append('data', JSON.stringify(snapshot()));
    if (savedId && !asNew) fd.append('id', savedId);
    saveMsg.textContent = 'Saving…';
    let j = {};
    try { j = await (await fetch(SAVED, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); } catch (e) { j = { error: 'That could not be saved. Please try again.' }; }
    if (j.error) { saveMsg.textContent = j.error; return; }
    savedId = j.id; savedList = j.saved || savedList; nameTouched = true;
    if (!saveName.value.trim()) saveName.value = listingLabel();
    saveMsg.textContent = 'Saved ' + new Date().toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }) + '.';
    drawSaved();
  }
  document.getElementById('adSave').addEventListener('click', () => save(false));
  saveNew.addEventListener('click', () => save(true));
  async function openSaved(id) {
    let j = {};
    try { j = await (await fetch(SAVED + '?id=' + id, { credentials: 'same-origin' })).json(); } catch (err) { j = { error: 'That did not open. Please try again.' }; }
    if (j.error) { alert(j.error); return false; }
    if (!(await restore(j.data || {}))) { alert('That listing is no longer in the feed, so this ad cannot be opened.'); return false; }
    savedId = j.id; saveName.value = j.name; nameTouched = true; saveMsg.textContent = 'Opened "' + j.name + '".';
    savedBox.open = false; drawSaved();
    return true;
  }
  savedRows.addEventListener('click', async e => {
    const open = e.target.closest('[data-open]'), del = e.target.closest('[data-del]');
    if (open) {
      if (await openSaved(open.dataset.open)) window.scrollTo({ top: 0, behavior: 'smooth' });
    } else if (del) {
      const s = savedList.find(x => x.id === del.dataset.del);
      if (!confirm('Delete the saved ad "' + (s ? s.name : '') + '"? GIFs you already downloaded are not affected.')) return;
      const fd = new FormData(); fd.append('csrf_token', f('csrf_token').value); fd.append('delete', del.dataset.del);
      let j = {};
      try { j = await (await fetch(SAVED, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); } catch (err) { j = { error: 'That did not work. Please try again.' }; }
      if (j.error) { alert(j.error); return; }
      if (savedId === del.dataset.del) { savedId = ''; saveMsg.textContent = ''; }
      savedList = j.saved || []; drawSaved();
    }
  });
  f('listing').addEventListener('change', syncSaveName);

  syncAgent(); syncCards(); syncPb(); syncSaveName(); drawSaved();
  setStyle(style);
  // Come from a saved ad's link on the Digital + Print page: that ad, as it was saved. The address then loses the id, so a reload is a new ad as before.
  if (OPEN) openSaved(OPEN).then(ok => { history.replaceState(null, '', location.pathname); if (!ok) loadPhotos(); });
  else loadPhotos();
})();
</script>
