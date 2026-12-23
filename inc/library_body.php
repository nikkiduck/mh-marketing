<?php
/**
 * inc/library_body.php — the Content Library page's body (inc/library.php),
 * drawn inside the agent portal (portal/library.php) and inside the admin
 * frame (library.php). Wants $ctx; on the admin side the library is the
 * admin's own, or an account's with ?lib=a{id}.
 *
 * Three tabs: Photos, Logos, Video. Each lists what the person's libraries
 * hold (their own, then each team's under its name), newest first, with Add
 * at the top. A thing can be renamed, moved to another of the person's
 * libraries and removed. The files are added through the stores' own
 * endpoints (social_upload.php, own_logo.php, library_video.php) and changed
 * through library_do.php.
 */
require_once __DIR__ . '/video.php';   // the clip limits, video_bytes_text()
require_once __DIR__ . '/own_logo.php';

$lb_e      = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$lb_ask    = lib_asked($ctx);
$lb_u      = fn(string $file, array $q = []) => social_url($ctx, '/portal/' . $file, $q + ($lb_ask !== '' ? ['lib' => $lb_ask] : []));
$lb_owners = lib_owners($ctx);
$lb_all    = lib_all($ctx);
$lb_home   = (string)array_key_first($lb_owners);
$lb_many   = count($lb_owners) > 1;
$lb_count  = ['photos' => 0, 'logos' => 0, 'video' => 0];
foreach ($lb_all as $lib) foreach ($lb_count as $k => $_) $lb_count[$k] += count($lib[$k]);
$lb_secs   = fn(float $s): string => intdiv((int)round($s), 60) . ':' . str_pad((string)((int)round($s) % 60), 2, '0', STR_PAD_LEFT);
$lb_when   = fn(int $t): string => $t > 0 ? date('M j, Y', $t) : '';
$lb_video_used = 0;
foreach (array_keys($lb_owners) as $o) if ($o === $lb_home) $lb_video_used = lib_video_bytes($o);

/** The Add to choice, when the person has more than one library. */
$lb_to = function (string $kind) use ($lb_owners, $lb_many, $lb_e): string {
    if (!$lb_many) return '';
    $h = '<label class="lb-to">Add to <select data-to="' . $kind . '">';
    foreach ($lb_owners as $o => $name) $h .= '<option value="' . $lb_e($o) . '">' . $lb_e($name) . '</option>';
    return $h . '</select></label>';
};
/** A thing's name and its three actions. */
$lb_foot = function (string $kind, string $owner, array $it, string $extra = '') use ($lb_owners, $lb_many, $lb_e, $lb_when): string {
    $h = '<figcaption><button type="button" class="lb-name" data-act="rename" title="Rename">' . ($it['name'] !== '' ? $lb_e($it['name']) : '<i>Add a name</i>') . '</button>';
    if ($extra !== '') $h .= '<span class="lb-meta">' . $lb_e($extra) . '</span>';
    $h .= '<span class="lb-meta">Added ' . $lb_e($lb_when((int)$it['at'])) . '</span><span class="lb-acts">';
    if ($lb_many) {
        $h .= '<select class="lb-move" data-act="move" aria-label="Move to"><option value="">Move to…</option>';
        foreach ($lb_owners as $o => $name) if ($o !== $owner) $h .= '<option value="' . $lb_e($o) . '">' . $lb_e($name) . '</option>';
        $h .= '</select>';
    }
    return $h . '<button type="button" class="lb-x" data-act="remove">Remove</button></span></figcaption>';
};
?>
<div class="lb" id="lb">
  <div class="lb-tabs" role="tablist">
    <?php foreach (LIB_KINDS as $k => $t): ?>
    <button type="button" role="tab" data-tab="<?= $k ?>"><?= $lb_e($t) ?> <span class="lb-n"><?= (int)$lb_count[$k] ?></span></button>
    <?php endforeach; ?>
  </div>

  <section class="lb-card" data-pane="photos" hidden>
    <div class="lb-add">
      <input type="file" id="lbPhotoFile" accept="image/jpeg,image/png,image/webp" multiple hidden>
      <button type="button" class="lb-btn" data-add="photos">Add photos</button>
      <?= $lb_to('photos') ?>
      <span class="lb-msg" data-msg="photos" role="status"></span>
    </div>
    <p class="lb-help">JPG, PNG or WEBP, up to <?= SOCIAL_UPLOAD_MAX_MB ?> MB each. Every photo here is on the Upload Your Own tab of every template, and a photo uploaded in a template shows here.</p>
    <?php foreach ($lb_all as $o => $lib): ?>
      <?php if ($lb_many): ?><h2 class="lb-h"><?= $lb_e($lib['name']) ?></h2><?php endif; ?>
      <?php if (!$lib['photos']): ?><p class="lb-none">No photos yet.</p><?php else: ?>
      <div class="lb-grid">
        <?php foreach ($lib['photos'] as $it): ?>
        <figure class="lb-item" data-kind="photos" data-id="<?= $lb_e($it['id']) ?>" data-name="<?= $lb_e($it['name']) ?>">
          <a class="lb-pic" data-full href="<?= $lb_e(social_upload_url($ctx, $it['id'], 1600)) ?>"><img src="<?= $lb_e(social_upload_url($ctx, $it['id'], 400)) ?>" alt="<?= $lb_e($it['name']) ?>" loading="lazy"></a>
          <?= $lb_foot('photos', $o, $it) ?>
        </figure>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    <?php endforeach; ?>
  </section>

  <section class="lb-card" data-pane="logos" hidden>
    <div class="lb-add">
      <input type="file" id="lbLogoFile" accept="image/png,image/jpeg,image/webp,image/svg+xml,.svg" multiple hidden>
      <button type="button" class="lb-btn" data-add="logos">Add a logo</button>
      <?= $lb_to('logos') ?>
      <span class="lb-msg" data-msg="logos" role="status"></span>
    </div>
    <p class="lb-help">PNG, JPG or SVG, up to 2 MB; a clear background looks best. Every logo here is a choice wherever a template has Add my logo.</p>
    <?php foreach ($lb_all as $o => $lib): ?>
      <?php if ($lb_many): ?><h2 class="lb-h"><?= $lb_e($lib['name']) ?></h2><?php endif; ?>
      <?php if (!$lib['logos']): ?><p class="lb-none">No logos yet.</p><?php else: ?>
      <div class="lb-grid lb-grid-logos">
        <?php foreach ($lib['logos'] as $it): ?>
        <figure class="lb-item" data-kind="logos" data-id="<?= $lb_e($it['id']) ?>" data-name="<?= $lb_e($it['name']) ?>">
          <a class="lb-pic lb-pic-logo" data-full href="<?= $lb_e($lb_u('own_logo.php', ['id' => $it['id'], 'v' => $it['v']])) ?>"><img src="<?= $lb_e($lb_u('own_logo.php', ['id' => $it['id'], 'v' => $it['v']])) ?>" alt="<?= $lb_e($it['name']) ?>" loading="lazy"></a>
          <?= $lb_foot('logos', $o, $it) ?>
        </figure>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    <?php endforeach; ?>
  </section>

  <section class="lb-card" data-pane="video" hidden>
    <div class="lb-add">
      <input type="file" id="lbVideoFile" accept="video/*,.mp4,.mov,.m4v" hidden>
      <button type="button" class="lb-btn" data-add="video">Add a video</button>
      <?= $lb_to('video') ?>
      <span class="lb-msg" data-msg="video" role="status"></span>
    </div>
    <p class="lb-help">MP4 or MOV from a phone or camera, up to <?= (int)(VIDEO_CLIP_MAX_BYTES / 1048576) ?> MB each. Every clip here is a choice in the Video tool, and a clip uploaded there shows here. <?= $lb_e(video_bytes_text($lb_video_used)) ?> of <?= (int)(LIB_VIDEO_QUOTA / 1073741824) ?> GB used.</p>
    <?php foreach ($lb_all as $o => $lib): ?>
      <?php if ($lb_many): ?><h2 class="lb-h"><?= $lb_e($lib['name']) ?></h2><?php endif; ?>
      <?php if (!$lib['video']): ?><p class="lb-none">No video yet.</p><?php else: ?>
      <div class="lb-grid lb-grid-video">
        <?php foreach ($lib['video'] as $it): ?>
        <figure class="lb-item" data-kind="video" data-id="<?= $lb_e($it['id']) ?>" data-name="<?= $lb_e($it['name']) ?>">
          <span class="lb-pic lb-pic-video"><video src="<?= $lb_e($lb_u('library_video.php', ['id' => $it['id']])) ?>#t=0.5" preload="metadata" controls muted playsinline></video></span>
          <?= $lb_foot('video', $o, $it, $lb_secs((float)$it['duration']) . '  ·  ' . (int)$it['w'] . ' × ' . (int)$it['h'] . '  ·  ' . video_bytes_text((int)$it['bytes'])) ?>
        </figure>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    <?php endforeach; ?>
  </section>
</div>
<?php /* A photo or logo clicked opens large over the page (Nikki, 2026-12-22: "open in a lightbox for larger viewing ... rather than a new tab"). */ ?>
<div class="lb-box" id="lbBox" role="dialog" aria-modal="true" aria-label="Larger view" hidden>
  <button type="button" class="lb-box-x" data-box="close" aria-label="Close">&times;</button>
  <button type="button" class="lb-box-nav lb-box-prev" data-box="prev" aria-label="Previous">&lsaquo;</button>
  <figure><img src="" alt=""><figcaption></figcaption></figure>
  <button type="button" class="lb-box-nav lb-box-next" data-box="next" aria-label="Next">&rsaquo;</button>
</div>
<script>
(function () {
  const L = <?= json_encode([
      'csrf'  => (string)($_SESSION['csrf_token'] ?? ''),
      'photo' => $lb_u('social_upload.php'),
      'logo'  => $lb_u('own_logo.php'),
      'video' => $lb_u('library_video.php'),
      'do'    => $lb_u('library_do.php'),
      'chunk' => VIDEO_CHUNK_BYTES,
      'maxVideo' => VIDEO_CLIP_MAX_BYTES,
      'maxPhoto' => SOCIAL_UPLOAD_MAX,
  ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;
  const box = document.getElementById('lb'); if (!box) return;
  const tabs = [...box.querySelectorAll('[data-tab]')], panes = [...box.querySelectorAll('[data-pane]')];
  function show(tab) {
    if (!tabs.some(t => t.dataset.tab === tab)) tab = 'photos';
    tabs.forEach(t => t.setAttribute('aria-selected', t.dataset.tab === tab ? 'true' : 'false'));
    panes.forEach(p => { p.hidden = p.dataset.pane !== tab; });
    history.replaceState(null, '', '#' + tab);
  }
  tabs.forEach(t => t.addEventListener('click', () => show(t.dataset.tab)));
  show(location.hash.slice(1));
  window.addEventListener('hashchange', () => show(location.hash.slice(1)));

  const say = (kind, text, bad) => { const m = box.querySelector('[data-msg="' + kind + '"]'); m.textContent = text || ''; m.classList.toggle('err', !!bad); };
  const withTo = (url, kind) => { const s = box.querySelector('[data-to="' + kind + '"]'); return s && s.value ? url + (url.includes('?') ? '&' : '?') + 'lib_to=' + encodeURIComponent(s.value) : url; };
  const again = kind => { location.hash = kind; location.reload(); };
  async function post(url, fd) {
    fd.append('csrf_token', L.csrf);
    const r = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' });
    let j = null; try { j = await r.json(); } catch (e) {}
    if (!j) throw new Error('That did not work. Please try again.');
    if (j.error) throw new Error(j.error);
    return j;
  }

  // Adding: the files one after another, then the page again with them in it.
  const files = { photos: document.getElementById('lbPhotoFile'), logos: document.getElementById('lbLogoFile'), video: document.getElementById('lbVideoFile') };
  box.querySelectorAll('[data-add]').forEach(b => b.addEventListener('click', () => files[b.dataset.add].click()));
  let busy = false;
  async function addMany(kind, list, one) {
    if (busy || !list.length) return;
    busy = true;
    let done = 0; const bad = [];
    for (const f of list) {
      say(kind, 'Uploading ' + (done + bad.length + 1) + ' of ' + list.length + '…');
      try { await one(f); done++; } catch (err) { bad.push(f.name + ': ' + err.message); }
    }
    busy = false;
    if (bad.length) { say(kind, bad.join(' '), true); if (done) setTimeout(() => again(kind), 4000); return; }
    again(kind);
  }
  files.photos.addEventListener('change', e => {
    const list = [...e.target.files]; e.target.value = '';
    addMany('photos', list, f => {
      if (f.size > L.maxPhoto) throw new Error('over ' + Math.round(L.maxPhoto / 1048576) + ' MB.');
      const fd = new FormData(); fd.append('photo', f); return post(withTo(L.photo, 'photos'), fd);
    });
  });
  files.logos.addEventListener('change', e => {
    const list = [...e.target.files]; e.target.value = '';
    addMany('logos', list, f => { const fd = new FormData(); fd.append('logo', f); return post(withTo(L.logo, 'logos'), fd); });
  });
  // A video arrives in pieces (the server's own upload limits are far under a phone clip), as it does in the Video tool.
  files.video.addEventListener('change', async e => {
    const f = e.target.files[0]; e.target.value = ''; if (!f || busy) return;
    if (f.size > L.maxVideo) { say('video', 'That file is over ' + Math.round(L.maxVideo / 1048576) + ' MB. Trim it on your phone or computer first.', true); return; }
    busy = true;
    const id = [...crypto.getRandomValues(new Uint8Array(8))].map(b => b.toString(16).padStart(2, '0')).join('');
    const base = withTo(L.video, 'video');
    try {
      for (let at = 0; at < f.size; at += L.chunk) {
        const end = Math.min(f.size, at + L.chunk), last = end >= f.size;
        say('video', 'Uploading… ' + Math.round(100 * at / f.size) + '%');
        const u = base + (base.includes('?') ? '&' : '?') + 'id=' + id + '&offset=' + at + '&last=' + (last ? 1 : 0) + '&name=' + encodeURIComponent(f.name);
        let j = null, tries = 0;
        for (;;) {
          try { j = await (await fetch(u, { method: 'POST', body: f.slice(at, end), headers: { 'Content-Type': 'application/octet-stream', 'X-CSRF-Token': L.csrf }, credentials: 'same-origin' })).json(); }
          catch (err) { j = null; }
          if (j || ++tries >= 3) break;
          await new Promise(r => setTimeout(r, 1500));
        }
        if (!j || j.error) throw new Error((j && j.error) || 'The upload was interrupted. Please try again.');
      }
      busy = false; again('video');
    } catch (err) { busy = false; say('video', err.message, true); }
  });

  // A photo or logo, large over the page: arrows (and the arrow keys) step through the ones on the tab; Esc, the x or a click outside closes.
  const big = document.getElementById('lbBox'), bigImg = big.querySelector('img'), bigCap = big.querySelector('figcaption');
  let bigSet = [], bigAt = 0, bigFrom = null;
  function bigShow(i) {
    bigAt = (i + bigSet.length) % bigSet.length;
    const a = bigSet[bigAt], it = a.closest('.lb-item');
    big.classList.toggle('lb-box-logo', a.classList.contains('lb-pic-logo'));
    bigImg.src = a.href; bigImg.alt = it.dataset.name || '';
    bigCap.textContent = it.dataset.name || ''; bigCap.hidden = !it.dataset.name;
    big.querySelectorAll('.lb-box-nav').forEach(b => { b.hidden = bigSet.length < 2; });
  }
  function bigClose() { big.hidden = true; bigImg.src = ''; document.body.style.overflow = ''; if (bigFrom) bigFrom.focus(); bigFrom = null; }
  box.addEventListener('click', e => {
    const a = e.target.closest('a.lb-pic[data-full]');
    if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.button) return;   // a new tab still works when it is asked for
    e.preventDefault();
    bigSet = [...a.closest('[data-pane]').querySelectorAll('a.lb-pic[data-full]')]; bigFrom = a;
    bigShow(bigSet.indexOf(a)); big.hidden = false; document.body.style.overflow = 'hidden';
    big.querySelector('.lb-box-x').focus();
  });
  big.addEventListener('click', e => {
    const b = e.target.closest('[data-box]');
    if (b && b.dataset.box === 'prev') bigShow(bigAt - 1);
    else if (b && b.dataset.box === 'next') bigShow(bigAt + 1);
    else if (b || e.target === big || e.target.tagName === 'FIGURE') bigClose();
  });
  document.addEventListener('keydown', e => {
    if (big.hidden) return;
    if (e.key === 'Escape') bigClose();
    else if (e.key === 'ArrowLeft' && bigSet.length > 1) bigShow(bigAt - 1);
    else if (e.key === 'ArrowRight' && bigSet.length > 1) bigShow(bigAt + 1);
  });

  // One thing: rename, move, remove.
  const item = el => el.closest('.lb-item');
  const fdOf = (it, action) => { const fd = new FormData(); fd.append('action', action); fd.append('kind', it.dataset.kind); fd.append('id', it.dataset.id); return fd; };
  box.addEventListener('click', async e => {
    const b = e.target.closest('[data-act]'); if (!b || b.tagName === 'SELECT') return;
    const it = item(b), kind = it.dataset.kind;
    if (b.dataset.act === 'rename') {
      const name = prompt('Name', it.dataset.name || ''); if (name === null || !name.trim()) return;
      try { const fd = fdOf(it, 'rename'); fd.append('name', name); const j = await post(L.do, fd); it.dataset.name = j.name; b.textContent = j.name; say(kind, ''); }
      catch (err) { say(kind, err.message, true); }
    }
    if (b.dataset.act === 'remove') {
      const what = { photos: 'photo', logos: 'logo', video: 'video' }[kind];
      try {
        const j = await post(L.do, fdOf(it, 'remove'));   // asks first: how many saved designs use it
        const ask = j.used ? 'This ' + what + ' is used in ' + j.used + ' saved ' + (j.used === 1 ? 'design' : 'designs') + ', which will lose it. Remove it anyway?'
                           : 'Remove this ' + what + ' from the library? It leaves every template too.';
        if (!confirm(ask)) return;
        const fd = fdOf(it, 'remove'); fd.append('sure', '1'); await post(L.do, fd);
        const n = box.querySelector('[data-tab="' + kind + '"] .lb-n'); n.textContent = Math.max(0, parseInt(n.textContent, 10) - 1);
        it.remove(); say(kind, '');
      } catch (err) { say(kind, err.message, true); }
    }
  });
  box.addEventListener('change', async e => {
    const s = e.target.closest('select[data-act="move"]'); if (!s || !s.value) return;
    const it = item(s), kind = it.dataset.kind;
    try { const fd = fdOf(it, 'move'); fd.append('to', s.value); await post(L.do, fd); again(kind); }
    catch (err) { s.value = ''; say(kind, err.message, true); }
  });
})();
</script>
