<?php
/**
 * portal/templates_social.php — Social Templates (Nikki, 2026-12-20: "one
 * single social template page", video and static together). One set of
 * choices, in her order of the same day: What is it about? (Listing, Market
 * Report, General / Other) > for a listing or general one, Video or Static >
 * for a static one and for the market report, Post or Story. Video opens the
 * video editor at once (a story and a reel are the same video; it is not
 * asked). The last choice opens the builder already set:
 *
 *   a post or static story of a listing   portal/post.php (one picture or a set)
 *   of the market report                  portal/market_post.php
 *   of anything else                      portal/general.php
 *   a video of a listing or of the
 *   person's own photos or clip           portal/video.php (?new=1&kind=)
 *
 * There is no market report video, so that one is never asked Video or
 * Static. Under the choices, Saved Designs:
 * the saved posts and stories (inc/designs.php) and the saved videos
 * (inc/video.php) in ONE list, newest first. The print ones are on
 * portal/templates_print.php.
 */
define('VIDEO_PORTAL', true);   // the saved videos read are the agent's own (see "Whose side" in inc/video.php)
require_once __DIR__ . '/../inc/video.php';
require_once __DIR__ . '/../inc/designs.php';

$ctx = video_gate($conn);
if (!tpl_flow($ctx)) { header('Location: ' . portal_url($ctx, '/portal/templates.php')); exit; }
$csrf = (string)$_SESSION['csrf_token'];
$u = fn(string $page, array $q = []) => portal_url($ctx, '/portal/' . $page, $q);

$tp_post = plan_portal_allowed($ctx);   // Post version of a listing video
$tp_items = design_list_for($ctx, false);
foreach (video_saved_list($ctx) as $v) {
    $tp_items[] = ['video' => true, 'id' => $v['id'], 'name' => $v['name'], 'saved' => $v['saved'], 'thumb' => $v['thumb'], 'size' => 'story',
                   'label' => ['listing' => 'Listing Video', 'mine' => 'General Video', 'clip' => 'Video Clip'][$v['kind']] ?? 'Video',
                   'post' => $tp_post && $v['kind'] === 'listing' && $v['photos'] > 0];
}
usort($tp_items, fn($a, $b) => $b['saved'] <=> $a['saved']);
$tp_none = 'A post, story or video you save for later shows here.';

// "about|how|size" => the builder. A video has no size; the market report has no "how".
$tp_go = [
    'listing|video|'       => $u('video.php', ['new' => 1, 'kind' => 'listing']),
    'listing|static|post'  => $u('post.php', ['size' => 'post']),
    'listing|static|story' => $u('post.php', ['size' => 'story']),
    'general|video|'       => $u('video.php', ['new' => 1, 'kind' => 'mine']),
    'general|static|post'  => $u('general.php', ['size' => 'post']),
    'general|static|story' => $u('general.php', ['size' => 'story']),
    'market||post'         => $u('market_post.php', ['format' => 'post']),
    'market||story'        => $u('market_post.php', ['format' => 'story']),
];

portal_header($ctx, 'Social Templates', 'social');
?>
<link rel="stylesheet" href="/assets/css/social.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/social.css') ?>">
  <h1 class="pt-h1">Social Templates</h1>
  <p class="pt-lead">Posts, stories and reels, as pictures or video.</p>
  <p class="tp-back"><a href="<?= ph($u('templates.php')) ?>">‹ Back to Templates</a></p>

  <section class="sp-step tp-create" id="tpNew">
    <h2 class="sp-step-h">Create a New Social Post</h2>
    <div class="tp-row" data-row="about">
      <p class="tp-q">What is it about?</p>
      <div class="tp-opts">
        <button type="button" class="tp-opt" data-v="listing">Listing</button>
        <button type="button" class="tp-opt" data-v="market">Market Report</button>
        <button type="button" class="tp-opt" data-v="general">General / Other</button>
      </div>
    </div>
    <div class="tp-row" data-row="how" hidden>
      <p class="tp-q">Video or static?</p>
      <div class="tp-opts">
        <a class="tp-opt" data-v="video">Video</a>
        <button type="button" class="tp-opt" data-v="static">Static</button>
      </div>
    </div>
    <div class="tp-row" data-row="size" hidden>
      <p class="tp-q">Post or story?</p>
      <div class="tp-opts">
        <a class="tp-opt" data-v="post">Post</a>
        <a class="tp-opt" data-v="story">Story</a>
      </div>
    </div>
  </section>

<?php include __DIR__ . '/../inc/templates_saved.php'; ?>
<script>
(function () {
  const GO = <?= json_encode($tp_go, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const box = document.getElementById('tpNew'), row = k => box.querySelector('.tp-row[data-row="' + k + '"]');
  const pick = { about: '', how: '' };
  function draw() {
    ['about', 'how'].forEach(k => row(k).querySelectorAll('button.tp-opt').forEach(b => { const on = b.dataset.v === pick[k]; b.classList.toggle('on', on); b.setAttribute('aria-pressed', String(on)); }));
    const market = pick.about === 'market';
    row('how').hidden = pick.about === '' || market;   // the market report is a picture only
    row('how').querySelector('a.tp-opt').href = GO[pick.about + '|video|'] || '#';
    const how = market ? '' : pick.how;
    row('size').hidden = !(market || how === 'static');
    row('size').querySelectorAll('a.tp-opt').forEach(a => { const href = GO[pick.about + '|' + how + '|' + a.dataset.v]; if (href) a.href = href; else a.removeAttribute('href'); });
  }
  box.addEventListener('click', e => {
    const b = e.target.closest('button.tp-opt'); if (!b) return;
    const k = b.closest('.tp-row').dataset.row;
    pick[k] = b.dataset.v; if (k === 'about') pick.how = '';
    draw();
    const next = [row('size'), row('how')].find(r => !r.hidden);
    if (next && next.getBoundingClientRect().bottom > innerHeight) next.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  });
  draw();
})();
</script>
<?php portal_footer();
