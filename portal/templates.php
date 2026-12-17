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
 * A reel or a video story is of a listing or of the person's own photos or
 * clip (there is no market report video). The print templates
 * (portal/flyer.php) keep their cards under it.
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/social.php';
require_once __DIR__ . '/../inc/designs.php';

$ctx = portal_context($conn);
social_gate();
if (!tpl_flow($ctx)) { require __DIR__ . '/../inc/templates_cards.php'; return; }   // agents keep the cards until the new flow opens
$tp_saved = design_list($ctx);
// An admin viewing as an agent sees their OWN saved designs (they are kept per person): leave out the ones made for
// another agent (Nikki, 2026-12-16). One with no agent recorded (saved before that day) still shows.
if (!empty($ctx['preview'])) $tp_saved = array_values(array_filter($tp_saved, fn($d) => !$d['agent'] || $d['agent'] === (int)$ctx['acct']['id']));
$tp_save_url = portal_url($ctx, '/portal/design_saved.php');
$csrf = (string)$_SESSION['csrf_token'];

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
    'reel||general'        => $u('video.php', ['new' => 1, 'kind' => 'mine', 'for' => 'reel']),   // Nikki, 2026-12-03: "We need a General reel template as well"
];
$tp_print = [
    ['Listing Flyer', $u('flyer.php'), 'A printed letter-sized flyer for a window or a sign: up to six photos, the details, your contact info and a QR code. Download the PDF.', 'Make a flyer ›'],
    ['One-Page Brochure', $u('flyer.php', ['layout' => 'brochure']), 'A single-sided brochure of a listing: three photos, the details and the full description, with your contact info and a QR code. Download the PDF.', 'Make a brochure ›'],
    ['Two-Page Brochure', $u('flyer.php', ['layout' => 'twopage']), 'A front and a back: up to seven photos, the details and the full description, with your contact info and a QR code on both sides. Download the PDF.', 'Make a brochure ›'],   // 2026-12-11
    ['Listing Leave-Behind', $u('leave_behind.php'), 'A two-sided landscape sheet: a full photo on the front, and the description, the details, your contact info and a QR code on the back. Save it and come back to it. Download the PDF.', 'Make a leave-behind ›'],   // 2026-12-14
    ['Multi-Page Brochure', $u('brochure.php'), 'A landscape brochure built from pages: a cover, full-page photos, photos with text, a details page and a closing page with your contact info and a QR code. Save it and come back to it. Download the PDF.', 'Build a brochure ›'],   // 2026-12-12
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
        <button type="button" class="tp-opt" data-v="post">Post</button>
        <button type="button" class="tp-opt" data-v="story">Story</button>
        <button type="button" class="tp-opt" data-v="reel">Reel</button>
      </div>
    </div>
    <div class="tp-row" data-row="how" hidden>
      <p class="tp-q">Video or static?</p>
      <div class="tp-opts">
        <button type="button" class="tp-opt" data-v="static">Static</button>
        <button type="button" class="tp-opt" data-v="video">Video</button>
      </div>
    </div>
    <div class="tp-row" data-row="about" hidden>
      <p class="tp-q">What is it about?</p>
      <div class="tp-opts">
        <a class="tp-opt" data-v="listing">Listing</a>
        <a class="tp-opt" data-v="market">Market Report</a>
        <a class="tp-opt" data-v="general">General / Other</a>
      </div>
    </div>
  </section>

  <h2 class="tp-group" id="tpSaved">Saved Designs</h2>
  <?php if (!$tp_saved): ?>
  <p class="tp-none">A post, story, flyer or brochure you save for later shows here.</p>
  <?php else: ?>
  <div class="tp-designs">
    <?php foreach ($tp_saved as $d): $open = design_href($ctx, $d); ?>
    <article class="tp-design">
      <a class="tp-design-pic<?= $d['size'] === 'story' ? ' story' : '' ?>" href="<?= ph($open) ?>"><?php if ($d['thumb'] !== ''): ?><img src="<?= ph($d['thumb']) ?>" alt="" loading="lazy"><?php endif; ?></a>
      <h3 class="tp-design-h"><a href="<?= ph($open) ?>"><?= ph($d['name']) ?></a></h3>
      <p class="tp-design-meta"><?= ph(design_kind_label($d)) ?> · <?= ph((new DateTimeImmutable('@' . $d['saved']))->setTimezone(new DateTimeZone('America/Denver'))->format('M j')) ?></p>
      <form class="tp-design-acts" method="post" action="<?= ph($tp_save_url) ?>">
        <input type="hidden" name="csrf_token" value="<?= ph($csrf) ?>">
        <a href="<?= ph($open) ?>">Open</a>
        <button type="submit" name="copy" value="<?= ph($d['id']) ?>">Duplicate</button>
        <button type="submit" name="rename" value="<?= ph($d['id']) ?>" data-name="<?= ph($d['name']) ?>">Rename</button>
        <button type="submit" name="delete" value="<?= ph($d['id']) ?>" data-name="<?= ph($d['name']) ?>">Delete</button>
        <input type="hidden" name="name" value="">
      </form>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <p class="tp-saved"><a href="<?= ph($u('video.php')) ?>">Saved videos ›</a></p>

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
// Saved designs: Rename asks for the name, Delete asks first.
document.querySelectorAll('.tp-design-acts').forEach(f => f.addEventListener('submit', e => {
  const b = e.submitter; if (!b) return;
  if (b.name === 'delete' && !confirm('Delete "' + b.dataset.name + '"? Pictures you already downloaded are not affected.')) e.preventDefault();
  if (b.name === 'rename') { const n = prompt('Name', b.dataset.name); if (n === null || !n.trim()) { e.preventDefault(); return; } f.elements['name'].value = n.trim(); }
}));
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
