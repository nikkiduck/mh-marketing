<?php
/**
 * inc/kit_body.php: the Listing Kit's page (inc/listing_kit.php), drawn for
 * the agents' portal (portal/kit.php) and for the admin side
 * (template_kit.php). Expects:
 *
 *   $ctx, $csrf
 *   $kit_all    kit_listings(): the listings to pick from
 *   $kit        the one open, or null: the picker
 *   $kit_admin  true on the admin side
 *   $kit_self   fn(string $id = ''): this page for a listing, or the picker
 *   $kit_new    the builders' addresses for this listing:
 *               reel, carousel, post, story, leave, brochure, flyer, feedback,
 *               market_post, market_report, qr ('' = not offered here)
 *   $kit_item   fn(array $item, string $group): [open href, duplicate href or '']
 *   $kit_form   fn(array $form): the address that opens one feedback form
 *   $kit_flash  ['ok' | 'err', text] or null
 *   $kit_ad     fn(array $ad): the address that opens one ad
 * and, with a listing open: $kit_saved, $kit_forms, $kit_codes, $kit_asked,
 * $kit_ads (kit_ads()) and $kit_place (the report place's title).
 *
 * Every tool is an option (Nikki, 2026-12-20): no ticks, no order, no "done".
 */
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$kit_day = fn(int $t) => (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone('America/Denver'))->format('M j');
$kit_line = fn(array $k) => implode('  ·  ', array_filter([$k['city'], $k['price'], $k['status']]));

if ($kit_flash): ?>
  <div class="kit-flash <?= $kit_flash[0] === 'ok' ? 'ok' : 'err' ?>"><?= $e($kit_flash[1]) ?></div>
<?php endif;

if (!$kit): /* ── The picker ── */ ?>
  <?php if (!$kit_all): ?>
  <p class="kit-none"><?= $kit_admin ? 'This agent has no listings in the feed and no pocket listings.' : 'A kit opens for each of your listings. You have none in the MLS feed right now.' ?></p>
  <?php else: ?>
  <div class="kit-pick">
    <?php foreach ($kit_all as $k): ?>
    <a class="kit-pick-card" href="<?= $e($kit_self($k['id'])) ?>">
      <span class="kit-pick-pic"><?php if ($k['thumb'] !== ''): ?><img src="<?= $e($k['thumb']) ?>" alt="" loading="lazy"><?php endif; ?></span>
      <span class="kit-pick-text">
        <b><?= $e($k['address']) ?></b>
        <span><?= $e($kit_line($k)) ?></span>
      </span>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif;
  return;
endif;

/* ── One listing ── */

/** One option: its name, its Create buttons, and what is saved for it. */
$kit_option = function (string $title, array $buttons, array $items, string $group) use ($e, $kit_day, $kit_item, $csrf, $kit_admin, $ctx) {
    $buttons = array_filter($buttons);   // [label => href]; an empty href is a tool not offered here
    if (!$buttons && !$items) return;
    ?>
    <div class="kit-opt">
      <div class="kit-opt-top">
        <h3 class="kit-opt-h"><?= $e($title) ?></h3>
        <div class="kit-opt-go"><?php foreach ($buttons as $label => $href): ?><a class="kit-btn" href="<?= $e($href) ?>"><?= $e($label) ?></a><?php endforeach; ?></div>
      </div>
      <?php if ($items): ?>
      <ul class="kit-made">
        <?php foreach ($items as $it): [$open, $copy] = $kit_item($it, $group); ?>
        <li class="kit-made-item">
          <a class="kit-made-pic<?= $it['tall'] ? ' tall' : '' ?>" href="<?= $e($open) ?>" aria-label="Open <?= $e($it['name']) ?>"><?php if ($it['thumb'] !== ''): ?><img src="<?= $e($it['thumb']) ?>" alt="" loading="lazy"><?php endif; ?></a>
          <div class="kit-made-text">
            <a class="kit-made-name" href="<?= $e($open) ?>"><?= $e($it['name']) ?></a>
            <span class="kit-made-meta"><?= $e($it['label']) ?> · <?= $e($kit_day($it['saved'])) ?><?= !$it['video'] && !empty($it['design']['shared']) ? ' · made for you by the marketing team' : '' ?></span>
            <div class="kit-made-acts">
              <a href="<?= $e($open) ?>">Open</a>
              <?php if ($it['video'] && $copy !== ''): ?><a href="<?= $e($copy) ?>">Duplicate</a>
              <?php elseif (!$it['video'] && !$kit_admin): ?>
              <form method="post" action="<?= $e(portal_url($ctx, '/portal/design_saved.php')) ?>"><input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>"><button type="submit" name="copy" value="<?= $e($it['id']) ?>">Duplicate</button></form>
              <?php endif; ?>
            </div>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
    <?php
};
?>
  <?php if (count($kit_all) > 1): ?><p class="kit-back"><a href="<?= $e($kit_self()) ?>">‹ All listings</a></p><?php endif; ?>

  <header class="kit-head">
    <span class="kit-head-pic"><?php if ($kit['thumb'] !== ''): ?><img src="<?= $e($kit['thumb']) ?>" alt=""><?php endif; ?></span>
    <div class="kit-head-text">
      <h2 class="kit-head-h"><?= $e($kit['address']) ?></h2>
      <p class="kit-head-line"><?= $e($kit_line($kit)) ?></p>
      <?php if ($kit['url'] !== ''): ?><p class="kit-head-link"><a href="<?= $e($kit['url']) ?>" target="_blank" rel="noopener">View on monthaus.com <span aria-hidden="true">&#8599;</span></a></p><?php endif; ?>
    </div>
  </header>

  <?php /* A pocket listing has these too since 2026-12-21: every builder lists it (inc/social.php). */ ?>
  <?php if (array_filter([$kit_new['reel'], $kit_new['carousel'], $kit_new['post'], $kit_new['story']]) || $kit_saved['reel'] || $kit_saved['carousel'] || $kit_saved['post']): ?>
  <section class="kit-sec">
    <h2 class="kit-sec-h">Social</h2>
    <?php $kit_option('Reel or video story', ['Create' => $kit_new['reel']], $kit_saved['reel'], 'reel');
          $kit_option('Carousel', ['Create' => $kit_new['carousel']], $kit_saved['carousel'], 'carousel');
          $kit_option('Post or story', ['Post' => $kit_new['post'], 'Story' => $kit_new['story']], $kit_saved['post'], 'post'); ?>
  </section>
  <?php endif; ?>

  <?php if (array_filter([$kit_new['leave'], $kit_new['brochure'], $kit_new['flyer']]) || $kit_saved['leave'] || $kit_saved['brochure'] || $kit_saved['flyer']): ?>
  <section class="kit-sec">
    <h2 class="kit-sec-h">Print</h2>
    <?php $kit_option('Listing Leave-Behind', ['Create' => $kit_new['leave']], $kit_saved['leave'], 'leave');
          $kit_option('Multi-Page Brochure', ['Create' => $kit_new['brochure']], $kit_saved['brochure'], 'brochure');
          $kit_option('Listing Flyer', ['Create' => $kit_new['flyer']], $kit_saved['flyer'], 'flyer'); ?>
  </section>
  <?php endif; ?>

  <?php if ($kit_new['feedback'] !== '' || $kit_forms): ?>
  <section class="kit-sec">
    <h2 class="kit-sec-h">Open houses and showings</h2>
    <div class="kit-opt">
      <div class="kit-opt-top">
        <h3 class="kit-opt-h">Feedback form</h3>
        <div class="kit-opt-go"><?php if ($kit_new['feedback'] !== ''): ?><a class="kit-btn" href="<?= $e($kit_new['feedback']) ?>">Create</a><?php endif; ?></div>
      </div>
      <?php if ($kit_forms): ?>
      <ul class="kit-rows">
        <?php foreach ($kit_forms as $x): $n = (int)(((array)($x['tally'] ?? []))['n'] ?? ($x['responses'] ?? 0)); ?>
        <li>
          <a class="kit-rows-name" href="<?= $e($kit_form($x)) ?>"><?= $e(implode(' · ', array_filter([(string)($x['kind_label'] ?? ''), (string)($x['when'] ?? '')])) ?: 'Feedback form') ?></a>
          <span class="kit-rows-meta"><?= $n === 1 ? '1 response' : $n . ' responses' ?><?= ($x['status'] ?? 'active') === 'active' ? '' : ' · Closed' ?></span>
          <a class="kit-rows-go" href="<?= $e($kit_form($x)) ?>">Open</a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($kit_codes): ?>
  <section class="kit-sec">
    <h2 class="kit-sec-h">QR codes</h2>
    <ul class="kit-rows kit-codes">
      <?php foreach ($kit_codes as $c): ?>
      <li>
        <span class="kit-rows-name"><?= $e($c['label']) ?><?php if ($c['owner'] !== ''): ?> <small><?= $e($c['owner']) ?></small><?php endif; ?></span>
        <span class="kit-rows-meta"><?= $c['active'] ? 'Goes to ' . $e($c['goes']) : 'Paused' ?></span>
        <?php if ($kit_admin): ?>
        <a class="kit-rows-go" href="<?= $e($kit_new['qr']) ?>">Change</a>
        <?php elseif ($c['active'] && !$c['here'] && $kit['url'] !== ''): ?>
        <form class="kit-rows-go" method="post" action="<?= $e($kit_new['qr']) ?>" data-confirm="Point &quot;<?= $e($c['label']) ?>&quot; at this listing? It goes to <?= $e($c['goes']) ?> now.">
          <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
          <input type="hidden" name="dest" value="custom"><input type="hidden" name="dest_url" value="<?= $e($kit['url']) ?>">
          <button type="submit">Point at this listing</button>
        </form>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php if (!$kit_admin): ?><p class="kit-more"><a href="<?= $e($kit_new['qr']) ?>">All QR codes</a></p><?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($kit_new['market_post'] !== '' || $kit_new['market_report'] !== ''): ?>
  <section class="kit-sec">
    <h2 class="kit-sec-h">Market Report</h2>
    <div class="kit-opt">
      <div class="kit-opt-top">
        <h3 class="kit-opt-h"><?= $e($kit_place !== '' ? $kit_place : ($kit['city'] !== '' ? $kit['city'] : 'This market')) ?></h3>
        <div class="kit-opt-go">
          <?php if ($kit_new['market_post'] !== ''): ?><a class="kit-btn" href="<?= $e($kit_new['market_post']) ?>">Snapshot post</a><?php endif; ?>
          <?php if ($kit_new['market_report'] !== ''): ?><a class="kit-btn" href="<?= $e($kit_new['market_report']) ?>">Report and PDF</a><?php endif; ?>
        </div>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <section class="kit-sec">
    <h2 class="kit-sec-h">Digital ads</h2>
    <?php if ($kit_ads): ?>
    <ul class="kit-rows">
      <?php foreach ($kit_ads as $ad): ?>
      <li>
        <a class="kit-rows-name" href="<?= $e($kit_ad($ad)) ?>"><?= $e($ad['title'] !== '' ? $ad['title'] : 'Ad') ?><?php if ($ad['team'] !== ''): ?> <small><?= $e($ad['team']) ?></small><?php endif; ?></a>
        <span class="kit-rows-meta"><span class="kit-on<?= $ad['state'] === 'Active' ? ' live' : '' ?>"><?= $e($ad['state'] === 'Active' ? 'Running now' : $ad['state']) ?></span></span>
        <a class="kit-rows-go" href="<?= $e($kit_ad($ad)) ?>">Open</a>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php if ($kit_asked): ?>
    <ul class="kit-rows">
      <?php foreach ($kit_asked as $a): ?>
      <li><span class="kit-rows-name">Asked <?= $e($a['when']) ?></span><span class="kit-rows-meta"><?= $e(strtok($a['details'], "\n")) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php if (!$kit_admin): ?>
    <form class="kit-ad" method="post" action="<?= $e($kit_self($kit['id'])) ?>">
      <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>">
      <input type="hidden" name="action" value="ad_space">
      <p class="kit-ad-q">Ask the marketing team what is available online for this listing.</p>
      <div class="kit-ad-papers">
        <?php foreach (KIT_AD_PAPERS as $pk => $pn): ?>
        <label class="kit-check"><input type="checkbox" name="papers[]" value="<?= $e($pk) ?>"> <?= $e($pn) ?></label>
        <?php endforeach; ?>
      </div>
      <label class="kit-ad-note">Note
        <textarea name="note" rows="2" maxlength="2000"></textarea></label>
      <button type="submit" class="kit-btn main">Send</button>
    </form>
    <?php elseif (!$kit_asked && !$kit_ads): ?>
    <p class="kit-none">No ad is running for this listing, and no request about ad space has been sent.</p>
    <?php endif; ?>
  </section>
<script>
document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));
</script>
