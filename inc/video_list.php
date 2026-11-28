<?php
/**
 * inc/video_list.php — the Video tool's first page: the saved videos (Nikki,
 * 2026-11-27: "a separate landing page with the saved videos. A user can
 * click a create new button or select one to edit ... Replicate an existing
 * video with its settings"). Included by template_video.php when no video is
 * being edited.
 *
 * Expects: $ctx, $csrf, $saved_url, $vd_href (this page's address with a query: the admin's or the agents'). Each card: Edit (?open=<id>), Replicate
 * (?copy=<id>: the editor opens with everything that video holds, as a NEW
 * video; the one copied is not touched) and Delete. On the admin side they
 * are a three dot menu on the card, with Create Post version for a video of a
 * listing's photos: it opens the Property Post + Set page with the video's
 * listing, photos and cover filled in (template_property.php?video=<id>,
 * video_property_form()).
 */
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$vd_saved = video_saved_list($ctx);
$vd_kinds = ['listing' => 'Listing', 'mine' => 'My Photos', 'clip' => 'Video Clip'];
$vd_menu = !video_portal();   // the three dot menu: the admin side only for now; the agents' cards keep their pills
$vd_post = video_portal() && plan_portal_allowed($ctx);   // Create Post version on an agent's cards: once their Listing Post + Set is open (PLAN_PORTAL_OPEN), until then an admin previewing
?>
<div class="vl-top">
  <a class="sp-btn" href="<?= $e($vd_href(['new' => 1])) ?>">Create new video</a>
</div>
<p class="sp-help" id="vlMsg" hidden></p>
<p class="sp-note" id="vlNone"<?= $vd_saved ? ' hidden' : '' ?>>No saved videos yet. A video is saved each time you make one, or with Save for later.</p>
<div class="vl-grid" id="vlGrid">
  <?php foreach ($vd_saved as $s):
      $about = array_filter([
          $vd_kinds[$s['kind']] ?? '',
          $s['kind'] !== 'clip' && $s['photos'] > 0 ? $s['photos'] . ($s['photos'] === 1 ? ' photo' : ' photos') : '',
          $s['secs'] > 0 ? rtrim(rtrim(number_format($s['secs'], 1), '0'), '.') . ' seconds' : '',
      ]);
  ?>
  <article class="vl-card" data-id="<?= $e($s['id']) ?>">
    <a class="vl-thumb" href="<?= $e($vd_href(['open' => $s['id']])) ?>" aria-label="Edit <?= $e($s['name']) ?>"><?php if ($s['thumb'] !== ''): ?><img src="<?= $e($s['thumb']) ?>" alt="" loading="lazy"><?php endif; ?></a>
    <div class="vl-body">
      <h2 class="vl-name"><?= $e($s['name']) ?></h2>
      <p class="vl-about"><?= $e(implode('  ·  ', $about)) ?></p>
      <p class="vl-when">Saved <time data-t="<?= (int)$s['saved'] ?>"><?= $e(date('M j, Y', $s['saved'])) ?></time></p>
      <?php if ($vd_menu): /* The card's menu (Nikki, 2026-11-28: "a three dot menu instead of pills so more options like this can be included"). */ ?>
      <div class="vl-more">
        <button type="button" class="vl-dots" aria-haspopup="true" aria-expanded="false" aria-label="Options for <?= $e($s['name']) ?>"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="5" r="1.9"/><circle cx="12" cy="12" r="1.9"/><circle cx="12" cy="19" r="1.9"/></svg></button>
        <div class="vl-menu" hidden>
          <a href="<?= $e($vd_href(['open' => $s['id']])) ?>">Edit</a>
          <a href="<?= $e($vd_href(['copy' => $s['id']])) ?>" title="Start a new video with everything this one holds">Replicate</a>
          <?php if ($s['kind'] === 'listing' && $s['photos'] > 0): ?><a href="template_property.php?video=<?= $e(rawurlencode($s['id'])) ?>" title="Open Property Post + Set with this video's listing, photos and cover">Create Post version</a><?php endif; ?>
          <button type="button" class="vl-del">Delete</button>
        </div>
      </div>
      <?php else: ?>
      <div class="vl-acts">
        <a class="vd-mini" href="<?= $e($vd_href(['open' => $s['id']])) ?>">Edit</a>
        <a class="vd-mini" href="<?= $e($vd_href(['copy' => $s['id']])) ?>" title="Start a new video with everything this one holds">Replicate</a>
        <?php if ($vd_post && $s['kind'] === 'listing' && $s['photos'] > 0): ?><a class="vd-mini" href="<?= $e(plan_portal_href($ctx, ['video' => $s['id']])) ?>" title="Open Listing Post + Set with this video's listing, photos and cover">Create Post version</a><?php endif; ?>
        <button type="button" class="vd-mini vl-del">Delete</button>
      </div>
      <?php endif; ?>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<script>
(function () {
  const SAVED = <?= json_encode($saved_url) ?>, CSRF = <?= json_encode($csrf) ?>;
  const grid = document.getElementById('vlGrid'), msg = document.getElementById('vlMsg');
  // The time each was saved, on the reader's own clock.
  grid.querySelectorAll('time[data-t]').forEach(t => { t.textContent = new Date(+t.dataset.t * 1000).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }); });
  // The card's menu: one open at a time; a click elsewhere or Escape shuts it.
  const shut = keep => grid.querySelectorAll('.vl-menu:not([hidden])').forEach(m => { if (m !== keep) { m.hidden = true; m.previousElementSibling.setAttribute('aria-expanded', 'false'); m.closest('.vl-card').classList.remove('open'); } });
  document.addEventListener('click', e => { if (!e.target.closest('.vl-more')) shut(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') shut(); });
  grid.addEventListener('click', async e => {
    const dots = e.target.closest('.vl-dots');
    if (dots) { const m = dots.nextElementSibling; shut(m); m.hidden = !m.hidden; dots.setAttribute('aria-expanded', String(!m.hidden)); dots.closest('.vl-card').classList.toggle('open', !m.hidden); return; }
    const b = e.target.closest('.vl-del'); if (!b) return;
    shut();
    const card = b.closest('.vl-card');
    if (!confirm('Delete "' + card.querySelector('.vl-name').textContent + '"? Videos you already downloaded are not affected.')) return;
    const fd = new FormData(); fd.append('csrf_token', CSRF); fd.append('delete', card.dataset.id);
    let j;
    try { j = await (await fetch(SAVED, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); } catch (err) { j = null; }
    if (!j || j.error) { msg.hidden = false; msg.classList.add('bad'); msg.textContent = (j && j.error) || 'That could not be deleted. Please try again.'; return; }
    card.remove(); msg.hidden = true;
    document.getElementById('vlNone').hidden = !!grid.querySelector('.vl-card');
  });
})();
</script>
