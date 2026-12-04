<?php
/**
 * portal/templates.php — Templates (My Tools). Since 2026-12-03 (Nikki: "We
 * should not need all the different cards ... on the Template home screen")
 * the social tools are one set of choices, not a card each: Create a new
 * social post > Post, Story or Reel > (a story: Video or Static) > Listing,
 * Market Report or General / Other. The last choice opens the builder that
 * makes it, already set to the size and source chosen:
 *
 *   a post or static story of a listing   portal/post.php (one picture or a set)
 *   of the market report                  portal/market_post.php
 *   of anything else                      portal/general.php
 *   a video story, a reel                 portal/video.php (?new=1)
 *
 * A reel is of a listing; a video story is of a listing or the person's own
 * photos or clip (there is no market report video). The print templates
 * (portal/flyer.php) keep their cards under it.
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/social.php';

$ctx = portal_context($conn);
social_gate();

$u = fn(string $page, array $q = []) => portal_url($ctx, '/portal/' . $page, $q);
// "what|how|about" => the builder. "how" is blank except for a story.
$tp_go = [
    'post||listing'        => $u('post.php', ['size' => 'post']),
    'post||market'         => $u('market_post.php', ['format' => 'post']),
    'post||general'        => $u('general.php', ['size' => 'post']),
    'story|static|listing' => $u('post.php', ['size' => 'story']),
    'story|static|market'  => $u('market_post.php', ['format' => 'story']),
    'story|static|general' => $u('general.php', ['size' => 'story']),
    'story|video|listing'  => $u('video.php', ['new' => 1, 'kind' => 'listing', 'for' => 'story']),
    'story|video|general'  => $u('video.php', ['new' => 1, 'kind' => 'mine', 'for' => 'story']),
    'reel||listing'        => $u('video.php', ['new' => 1, 'kind' => 'listing', 'for' => 'reel']),
];
$tp_print = [
    ['Listing Flyer', $u('flyer.php'), 'A printed letter-sized flyer for a window or a sign: up to six photos, the details, your contact info and a QR code. Download the PDF.', 'Make a flyer ›'],
    ['One-Page Brochure', $u('flyer.php', ['layout' => 'brochure']), 'A single-sided brochure of a listing: three photos, the details and the full description, with your contact info and a QR code. Download the PDF.', 'Make a brochure ›'],
];

portal_header($ctx, 'Templates', 'social');
?>
<link rel="stylesheet" href="/assets/css/social.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/social.css') ?>">
  <h1 class="pt-h1">Templates</h1>
  <p class="pt-lead">Ready-made Mont Haus designs for social media and print.</p>

  <section class="sp-step tp-create" id="tpNew">
    <h2 class="sp-step-h">Create a New Social Post</h2>
    <div class="tp-row" data-row="what">
      <p class="tp-q">What are you making?</p>
      <div class="tp-opts">
        <button type="button" class="tp-opt" data-v="post"><b>Post</b><small>A picture or a carousel</small></button>
        <button type="button" class="tp-opt" data-v="story"><b>Story</b><small>A picture, a set or a video</small></button>
        <button type="button" class="tp-opt" data-v="reel"><b>Reel</b><small>A video</small></button>
      </div>
    </div>
    <div class="tp-row" data-row="how" hidden>
      <p class="tp-q">Video or static?</p>
      <div class="tp-opts">
        <button type="button" class="tp-opt" data-v="static"><b>Static</b><small>A picture or a set</small></button>
        <button type="button" class="tp-opt" data-v="video"><b>Video</b><small>Photos in motion, or a clip</small></button>
      </div>
    </div>
    <div class="tp-row" data-row="about" hidden>
      <p class="tp-q">What is it about?</p>
      <div class="tp-opts">
        <a class="tp-opt" data-v="listing"><b>Listing</b><small>One of your listings</small></a>
        <a class="tp-opt" data-v="market"><b>Market Report</b><small>A place's month in figures</small></a>
        <a class="tp-opt" data-v="general"><b>General / Other</b><small>Your own photo or video, or the stock library</small></a>
      </div>
    </div>
    <p class="tp-saved"><a href="<?= ph($u('video.php')) ?>">Saved videos ›</a></p>
  </section>

  <h2 class="tp-group">Print Templates</h2>
  <div class="pt-cards">
    <?php foreach ($tp_print as [$title, $href, $sub, $go]): ?>
    <a class="pt-card" href="<?= ph($href) ?>">
      <h3 class="pt-card-h"><?= ph($title) ?></h3>
      <p class="pt-card-sub"><?= ph($sub) ?></p>
      <span class="pt-card-go"><?= ph($go) ?></span>
    </a>
    <?php endforeach; ?>
  </div>
<script>
(function () {
  const GO = <?= json_encode($tp_go, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const box = document.getElementById('tpNew'), row = k => box.querySelector('.tp-row[data-row="' + k + '"]');
  const pick = { what: '', how: '' };
  function draw() {
    ['what', 'how'].forEach(k => row(k).querySelectorAll('.tp-opt').forEach(b => { const on = b.dataset.v === pick[k]; b.classList.toggle('on', on); b.setAttribute('aria-pressed', String(on)); }));
    const story = pick.what === 'story';
    row('how').hidden = !story;
    const ready = pick.what !== '' && (!story || pick.how !== '');
    row('about').hidden = !ready;
    row('about').querySelectorAll('.tp-opt').forEach(a => {
      const href = GO[pick.what + '|' + (story ? pick.how : '') + '|' + a.dataset.v];
      a.hidden = !href; if (href) a.href = href; else a.removeAttribute('href');
    });
  }
  box.addEventListener('click', e => {
    const b = e.target.closest('button.tp-opt'); if (!b) return;
    const k = b.closest('.tp-row').dataset.row;
    pick[k] = b.dataset.v; if (k === 'what') pick.how = '';
    draw();
    const next = row(k === 'what' && pick.what === 'story' ? 'how' : 'about');
    if (!next.hidden && next.getBoundingClientRect().bottom > innerHeight) next.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  });
  draw();
})();
</script>
<?php portal_footer();
