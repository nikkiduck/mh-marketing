<?php
/**
 * inc/templates_saved.php — the Saved Designs list of the agents' Social
 * Templates and Print Templates pages (portal/templates_social.php,
 * portal/templates_print.php; Nikki, 2026-12-20: each page lists only its
 * own). Expects $ctx, $csrf, $tp_none (the text when there are none) and
 * $tp_items, newest first: saved designs as design_list() gives them and,
 * on the social page, saved videos (`video` => true, with id, name, saved,
 * thumb, label, post).
 *
 * A print design's card is its first page, drawn small by
 * portal/design_page.php in a frame; a social one's is its photo.
 *
 * A design: Open, Duplicate, Rename, Delete (portal/design_saved.php).
 * A video: Open, Duplicate (the editor opens with all of it as a new
 * video), Post version for a listing's, Delete (portal/video_saved.php).
 */
$tp_save_url = portal_url($ctx, '/portal/design_saved.php');
$tp_day = fn(int $t) => (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone('America/Denver'))->format('M j');
?>
  <h2 class="tp-group tp-group-saved" id="tpSaved">Saved Designs</h2>
  <p class="tp-none" id="tpNone"<?= $tp_items ? ' hidden' : '' ?>><?= ph($tp_none) ?></p>
  <div class="tp-designs" id="tpDesigns">
    <?php foreach ($tp_items as $d):
        if (!empty($d['video'])): $open = portal_url($ctx, '/portal/video.php', ['open' => $d['id']]); ?>
    <article class="tp-design" data-video="<?= ph($d['id']) ?>">
      <a class="tp-design-pic story" href="<?= ph($open) ?>"><?php if ($d['thumb'] !== ''): ?><img src="<?= ph($d['thumb']) ?>" alt="" loading="lazy"><?php endif; ?></a>
      <h3 class="tp-design-h"><a href="<?= ph($open) ?>"><?= ph($d['name']) ?></a></h3>
      <p class="tp-design-meta"><?= ph($d['label']) ?> · <?= ph($tp_day($d['saved'])) ?></p>
      <div class="tp-design-acts">
        <a href="<?= ph($open) ?>">Open</a>
        <a href="<?= ph(portal_url($ctx, '/portal/video.php', ['copy' => $d['id']])) ?>">Duplicate</a>
        <?php if ($d['post']): ?><a href="<?= ph(plan_portal_href($ctx, ['video' => $d['id']])) ?>" title="Open a listing post with this video's listing, photos and cover">Post version</a><?php endif; ?>
        <button type="button" name="delete" class="tp-vdel" data-name="<?= ph($d['name']) ?>">Delete</button>
      </div>
    </article>
    <?php else: $open = design_href($ctx, $d); ?>
    <article class="tp-design">
      <?php if (design_is_print($d['tool'])): $wide = $d['tool'] !== 'flyer';   /* the design's own first page, small: a Letter page, upright (816 x 1056) or on its side */ ?>
      <a class="tp-design-pic page<?= $wide ? ' wide' : '' ?>" href="<?= ph($open) ?>" aria-label="Open <?= ph($d['name']) ?>"><iframe src="<?= ph(portal_url($ctx, '/portal/design_page.php', ['id' => $d['id']])) ?>" width="<?= $wide ? 1056 : 816 ?>" height="<?= $wide ? 816 : 1056 ?>" loading="lazy" scrolling="no" tabindex="-1" aria-hidden="true"></iframe></a>
      <?php else: ?>
      <a class="tp-design-pic<?= $d['size'] === 'story' ? ' story' : '' ?>" href="<?= ph($open) ?>"><?php if ($d['thumb'] !== ''): ?><img src="<?= ph($d['thumb']) ?>" alt="" loading="lazy"><?php endif; ?></a>
      <?php endif; ?>
      <h3 class="tp-design-h"><a href="<?= ph($open) ?>"><?= ph($d['name']) ?></a></h3>
      <p class="tp-design-meta"><?= ph(design_kind_label($d)) ?> · <?= ph($tp_day($d['saved'])) ?></p>
      <form class="tp-design-acts" method="post" action="<?= ph($tp_save_url) ?>">
        <input type="hidden" name="csrf_token" value="<?= ph($csrf) ?>">
        <a href="<?= ph($open) ?>">Open</a>
        <button type="submit" name="copy" value="<?= ph($d['id']) ?>">Duplicate</button>
        <button type="submit" name="rename" value="<?= ph($d['id']) ?>" data-name="<?= ph($d['name']) ?>">Rename</button>
        <button type="submit" name="delete" value="<?= ph($d['id']) ?>" data-name="<?= ph($d['name']) ?>">Delete</button>
        <input type="hidden" name="name" value="">
      </form>
    </article>
    <?php endif; endforeach; ?>
  </div>
<script>
// A print design's card is its first page in a frame, scaled to the card's width.
(function () {
  const fit = a => { const f = a.firstElementChild; f.style.transform = 'scale(' + (a.clientWidth / f.width) + ')'; };
  const ro = new ResizeObserver(es => es.forEach(e => fit(e.target)));
  document.querySelectorAll('.tp-design-pic.page').forEach(a => { fit(a); ro.observe(a); });
})();
// Saved designs: Rename asks for the name, Delete asks first.
document.querySelectorAll('form.tp-design-acts').forEach(f => f.addEventListener('submit', e => {
  const b = e.submitter; if (!b) return;
  if (b.name === 'delete' && !confirm('Delete "' + b.dataset.name + '"? Files you already downloaded are not affected.')) e.preventDefault();
  if (b.name === 'rename') { const n = prompt('Name', b.dataset.name); if (n === null || !n.trim()) { e.preventDefault(); return; } f.elements['name'].value = n.trim(); }
}));
// A saved video is deleted through its own endpoint, and its card taken away.
document.querySelectorAll('.tp-vdel').forEach(b => b.addEventListener('click', async () => {
  const card = b.closest('.tp-design');
  if (!confirm('Delete "' + b.dataset.name + '"? Videos you already downloaded are not affected.')) return;
  const fd = new FormData(); fd.append('csrf_token', <?= json_encode($csrf) ?>); fd.append('delete', card.dataset.video);
  let j;
  try { j = await (await fetch(<?= json_encode(portal_url($ctx, '/portal/video_saved.php'), JSON_UNESCAPED_SLASHES) ?>, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); } catch (err) { j = null; }
  if (!j || j.error) { alert((j && j.error) || 'That could not be deleted. Please try again.'); return; }
  card.remove();
  document.getElementById('tpNone').hidden = !!document.querySelector('#tpDesigns .tp-design');
}));
</script>
