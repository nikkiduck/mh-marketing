<?php
/**
 * inc/video_post_body.php — the Post version of a saved video, on the page
 * (Nikki, 2026-11-28; see inc/video_post.php). Included by template_video.php
 * for ?post=<id>.
 *
 * Expects: $vd_saved_one (the saved video), $vd_post (video_post_from_saved():
 * the post, or a sentence), $vd_post_caption, $post_url, $csrf, $vd_href.
 */
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$vp_edit = $vd_href(['open' => $vd_saved_one['id']]);
if (is_string($vd_post)): ?>
<p class="sp-help bad"><?= $e($vd_post) ?></p>
<p><a class="sp-btn sp-btn-soft" href="<?= $e($vp_edit) ?>">Open the video</a></p>
<?php return; endif;
$vp_n = count($vd_post['v']['photos']);
$vp_src = fn(int $n, bool $dl = false) => $post_url . '?' . http_build_query(['id' => $vd_saved_one['id'], 'n' => $n, 't' => $vd_saved_one['saved']] + ($dl ? ['dl' => 1] : []));
?>
<p class="sp-help">An Instagram portrait post (1080 x 1350) from <?= $e($vd_saved_one['name']) ?>: <?= $vp_n === 1 ? 'its photo' : 'its ' . $vp_n . ' photos, in the video\'s order' ?>. Only the cover has text. To change a photo, its crop or the cover, <a href="<?= $e($vp_edit) ?>">edit the video</a> and save it.</p>
<?php if ($vd_post['lost'] > 0): ?><p class="sp-help bad"><?= $vd_post['lost'] === 1 ? 'One photo is' : $vd_post['lost'] . ' photos are' ?> no longer there and <?= $vd_post['lost'] === 1 ? 'was' : 'were' ?> left out.</p><?php endif; ?>
<div class="vp">
  <div class="vp-grid" id="vpGrid">
    <?php for ($n = 1; $n <= $vp_n; $n++): ?>
    <figure class="vp-slide">
      <a href="<?= $e($vp_src($n, true)) ?>" title="Download this picture"><img src="<?= $e($vp_src($n)) ?>" alt="" width="1080" height="1350"></a>
      <figcaption><span><?= $n ?><?= $n === 1 ? '  ·  Cover' : '' ?></span><a href="<?= $e($vp_src($n, true)) ?>">Download</a></figcaption>
    </figure>
    <?php endfor; ?>
  </div>
  <form class="vp-side" method="post" action="<?= $e($post_url) ?>">
    <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>">
    <input type="hidden" name="id" value="<?= $e($vd_saved_one['id']) ?>">
    <label class="sp-field"><span class="sp-label">Caption</span>
      <textarea name="caption" id="vpCaption" rows="14" maxlength="6000"><?= $e($vd_post_caption) ?></textarea></label>
    <p class="vp-acts"><button type="button" class="sp-btn sp-btn-soft" id="vpCopy">Copy caption</button><button type="submit" class="sp-btn" title="A ZIP of the pictures in order, with the caption as caption.txt">Download all (ZIP)</button></p>
  </form>
</div>
<script>
(function () {
  const box = document.getElementById('vpCaption'), copy = document.getElementById('vpCopy');
  copy.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(box.value); } catch (e) { box.select(); document.execCommand('copy'); }
    copy.textContent = 'Copied'; setTimeout(() => { copy.textContent = 'Copy caption'; }, 1500);
  });
  // A picture that could not be made says so in its place.
  document.querySelectorAll('#vpGrid img').forEach(i => i.addEventListener('error', () => { const f = i.closest('.vp-slide'); f.classList.add('bad'); f.querySelector('figcaption').textContent = 'This picture could not be made.'; }));
})();
</script>
