<?php
/**
 * inc/ads_compress_body.php — Compress your own GIF, as a card (Nikki,
 * 2026-11-28: "an uploader so I can add a gif I've created myself on my
 * computer"; the same evening: "move this tool to the landing page for
 * Digital + Print"). Drawn by digital_print.php in the Digital group, for a
 * super admin. A GIF from her computer goes to ad_compress.php and comes
 * back smaller, shown with what it weighed and weighs and a download link.
 *
 * The file is read into memory before it is sent (a file the browser cannot
 * read, one still in iCloud say, is said so at once and nothing half-sent
 * goes up), the upload shows how far it is, and a failure says what failed:
 * her first try on the live page ended in a bare "did not come back" with
 * nothing in the server's log to explain it.
 *
 * Expects: $csrf, $compress_url. Needs inc/ads_export.php (the levels, the cap).
 */
require_once __DIR__ . '/ads_export.php';
$gc_e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$gc_mb = (int)(ADS_UPLOAD_MAX / 1000000);
?>
<style>
  .gc.tl-card:hover { border-color:#dfe3e8; box-shadow:none; }
  .gc label { display:block; font-size:13px; font-weight:600; color:#1f242c; margin:0 0 6px; }
  .gc select { display:block; width:100%; max-width:320px; font-size:14px; padding:8px 36px 8px 10px; border:1px solid #c9d0d9; border-radius:8px; background-color:#fff; cursor:pointer; margin:0 0 14px; }
  .gc-row { display:flex; flex-wrap:wrap; gap:10px; align-items:center; }
  .gc-btn { display:inline-block; font:600 14px/1 inherit; padding:11px 18px; border-radius:999px; border:1.5px solid #4a5566; background:#4a5566; color:#fff; cursor:pointer; text-decoration:none; }
  .gc-btn:hover { background:#3b4554; border-color:#3b4554; color:#fff; text-decoration:none; }
  .gc-btn.soft { background:#fff; color:#1f242c; }
  .gc-btn.soft:hover { background:#eceff3; color:#1f242c; }
  .gc-btn:disabled { opacity:.45; cursor:not-allowed; }
  .gc .gc-out { font-size:14px; color:#434b57; margin:12px 0 0; line-height:1.5; }
  .gc .gc-out:empty { display:none; }
  .gc .gc-out.bad { color:#8f2424; }
  .gc-img { display:block; max-width:100%; height:auto; margin-top:12px; border-radius:6px; }
</style>
<div class="tl-card gc" id="gc">
  <h3>Compress your own GIF</h3>
  <p>Made a GIF yourself, in Photoshop for one? Upload it here and get it back smaller. Up to <?= $gc_mb ?> MB.</p>
  <label for="gcLevel">How much to take off</label>
  <select id="gcLevel">
    <?php foreach (ads_shrink_levels() as $k => $t): ?>
    <option value="<?= $gc_e($k) ?>"><?= $gc_e($t) ?></option>
    <?php endforeach; ?>
  </select>
  <div class="gc-row">
    <input type="file" id="gcFile" accept="image/gif,.gif" hidden>
    <button type="button" class="gc-btn" id="gcPick">Upload a GIF</button>
    <a class="gc-btn soft" id="gcGet" hidden>Download the smaller GIF</a>
  </div>
  <p class="gc-out" id="gcOut"></p>
  <img class="gc-img" id="gcImg" alt="" hidden>
</div>
<script>
(function () {
  const COMPRESS = <?= json_encode($compress_url) ?>, CSRF = <?= json_encode($csrf) ?>, MAX = <?= (int)ADS_UPLOAD_MAX ?>, MAX_MB = <?= $gc_mb ?>;
  const file = document.getElementById('gcFile'), pick = document.getElementById('gcPick'), level = document.getElementById('gcLevel');
  const out = document.getElementById('gcOut'), get = document.getElementById('gcGet'), img = document.getElementById('gcImg');
  const size = n => n >= 1e6 ? (n / 1e6).toFixed(2) + ' MB' : Math.round(n / 1e3).toLocaleString('en-US') + ' KB';
  let mine = null, url = '', busy = false;   // mine: { name, blob }, the file held in memory so another setting needs no second upload
  const say = (t, bad) => { out.textContent = t; out.classList.toggle('bad', !!bad); };
  const clear = () => { if (url) URL.revokeObjectURL(url); url = ''; get.hidden = true; get.removeAttribute('href'); img.hidden = true; img.removeAttribute('src'); };

  // The upload: resolves with the XHR when the server answered (whatever it said), rejects with a sentence when nothing came back.
  const send = fd => new Promise((ok, fail) => {
    const x = new XMLHttpRequest();
    x.open('POST', COMPRESS);
    x.responseType = 'blob';
    x.upload.onprogress = e => { if (e.lengthComputable) say(e.loaded < e.total ? 'Uploading ' + mine.name + ': ' + Math.round(e.loaded / e.total * 100) + '%' : 'Uploaded. Compressing ' + mine.name + '… a big one can take a minute.'); };
    x.onload = () => ok(x);
    x.onerror = () => fail('The connection dropped before the server answered. Check your internet and try again.');
    x.onabort = () => fail('The upload was stopped. Try again.');
    x.send(fd);
  });

  async function run() {
    if (!mine || busy) return;
    clear();
    busy = true; pick.disabled = true; level.disabled = true;
    say('Uploading ' + mine.name + ' (' + size(mine.blob.size) + ')…');
    try {
      const fd = new FormData(); fd.set('csrf_token', CSRF); fd.set('level', level.value); fd.set('gif', mine.blob, mine.name);
      const x = await send(fd);
      const type = x.getResponseHeader('Content-Type') || '';
      if (x.status === 200 && type.indexOf('image/gif') === 0) {
        const h = n => x.getResponseHeader('X-Ad-' + n) || '';
        const before = +h('Before'), after = +h('After'), fits = h('Fits') === '1', changed = h('Changed') === '1';
        const facts = h('Size').replace('x', ' x ') + ', ' + h('Frames') + (h('Frames') === '1' ? ' frame' : ' frames');
        url = URL.createObjectURL(x.response);
        img.src = url; img.hidden = false;
        if (!changed) {
          say(facts + ': ' + size(before) + (fits ? ', already under 1 MB, so it was left as it is. Choose Light, Medium or Strong to make it smaller anyway.' : '. It could not be made any smaller.'), !fits);
        } else {
          get.href = url; get.download = h('Name') || 'ad_small.gif'; get.hidden = false;
          say(facts + ': ' + size(before) + ' down to ' + size(after) + ' (' + Math.round((1 - after / before) * 100) + '% smaller, ' + h('How') + ').'
            + (fits ? ' Under the 1 MB cap.' : ' Still over the 1 MB cap: it needs fewer frames or a smaller size.'), !fits);
        }
      } else if (type.indexOf('application/json') === 0) {
        let j = null; try { j = JSON.parse(await x.response.text()); } catch (e) {}
        say((j && j.error) || 'The server answered, but not with a GIF. Try again.', true);
      } else if ((x.responseURL || '').indexOf('login.php') !== -1) {
        say('You have been signed out. Reload this page, sign in, and upload again.', true);
      } else if (x.status === 413) {
        say('That file is too big for the server. The limit is ' + MAX_MB + ' MB.', true);
      } else {
        say('The server could not finish that one (answer ' + x.status + (x.response && x.response.size ? '' : ', nothing in it') + '). Try again; if it happens twice, tell the marketing team what the file was.', true);
      }
    } catch (e) { say(typeof e === 'string' ? e : 'Something went wrong in the browser: ' + (e && e.message ? e.message : 'unknown') + '.', true); }
    busy = false; pick.disabled = false; level.disabled = false;
  }

  pick.addEventListener('click', () => file.click());
  file.addEventListener('change', async () => {
    const f = file.files[0]; file.value = '';
    if (!f || busy) return;
    clear(); mine = null;
    if (f.size > MAX) { say('That file is ' + size(f.size) + '. The limit is ' + MAX_MB + ' MB.', true); return; }
    if (f.size === 0) { say('That file is empty. If it lives in iCloud or Dropbox, open it once so it downloads, then choose it again.', true); return; }
    say('Reading ' + f.name + '…');
    try { mine = { name: f.name, blob: new Blob([await f.arrayBuffer()], { type: 'image/gif' }) }; }
    catch (e) { say('That file could not be read from your computer. If it lives in iCloud or Dropbox, open it once so it downloads, then choose it again.', true); return; }
    run();
  });
  level.addEventListener('change', run);   // the same file again at the new setting
})();
</script>
