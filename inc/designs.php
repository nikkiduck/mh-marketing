<?php
/**
 * inc/designs.php — an agent's SAVED DESIGNS (Nikki, 2026-12-03: "the ability
 * to save a design for later and the ability to duplicate"): a post or story
 * kept to open again with every box, photo and placement as it was left, as
 * a saved video is (inc/video.php > Saved videos), for the three picture
 * builders of the agents' Templates page:
 *
 *   listing  portal/post.php         (inc/plan_body.php: a post, a story, a set)
 *   general  portal/general.php      (inc/social_body.php)
 *   market   portal/market_post.php  (inc/market_post_body.php)
 * and, since 2026-12-12, for the print templates too (Nikki: "make all
 * templates save-able"):
 *   flyer    portal/flyer.php        (inc/flyer_body.php: the Display Flyer,
 *            the One-Page and the Two-Page Brochure; `layout` says which)
 *   brochure portal/brochure.php     (inc/brochure_body.php, the Multi-Page)
 *
 * One JSON file per design in the person's own folder, beside their uploads
 * (CREATIVES_DIR/social/users/{user id}/designs/{id}.json), no table:
 * id, tool, name, saved (unix time), size, thumb, caption, form. `form` is
 * the builder's FORM as it was posted (the names as PHP reads them, so
 * `line_text[]` is the list `line_text`), kept by design_form_from_post()
 * and put back by the page (restoreSaved() in plan_body.php, mhDesignApply()
 * elsewhere). Nothing in it is trusted: a picture is still drawn from the
 * posted form by the builder's own renderer.
 *
 * portal/design_saved.php writes; the Templates page lists (Open, Duplicate,
 * Rename, Delete); a builder opened with ?open=<id> shows one. A duplicate is
 * a second file with " copy" on the name.
 */
require_once __DIR__ . '/social.php';

const DESIGN_MAX = 200;                 // a person's saved designs; the oldest go when there are more
const DESIGN_MAX_BYTES = 200 * 1024;    // one saved form

/** tool => [what it is called, its page under /portal/]. */
function design_tools(): array {
    return ['listing' => ['Listing', 'post.php'], 'general' => ['General', 'general.php'], 'market' => ['Market Report', 'market_post.php'],
            'flyer' => ['Listing Flyer', 'flyer.php'],   // its three templates (the saved form's `layout`), 2026-12-12
            'brochure' => ['Multi-Page Brochure', 'brochure.php'],   // the print brochure keeps its pages here too (inc/brochure.php, 2026-12-12)
            'leave' => ['Listing Leave-Behind', 'leave_behind.php']];   // the two-sided landscape sheet, the same form with two fixed pages (2026-12-14)
}

function design_id_ok(string $id): bool { return (bool)preg_match('/^[a-f0-9]{12}$/', $id); }

/** This person's folder of saved designs (made when missing), or '' when CREATIVES_DIR is not set up. */
function design_root(array $ctx): string {
    if (!defined('CREATIVES_DIR')) return '';
    $dir = rtrim(CREATIVES_DIR, '/') . '/social/users/' . (int)$ctx['user']['id'] . '/designs';
    if (!is_dir($dir)) { if (!@mkdir($dir, 02775, true)) return ''; social_open_dirs($dir); }
    return $dir;
}

/** The posted builder form as it is kept: every box by name, lists as lists; not the token, not this file's own fields. */
function design_form_from_post(array $in): array {
    $out = [];
    foreach ($in as $k => $v) {
        $k = (string)$k;
        if ($k === 'csrf_token' || $k === 'caption' || $k === 'preview' || str_starts_with($k, '_') || str_starts_with($k, 'design_')) continue;
        $out[$k] = is_array($v) ? array_values(array_map(fn($x) => is_scalar($x) ? (string)$x : '', $v)) : (string)$v;
    }
    return $out;
}

/** "Post", "Square" or "Story", from a saved form (the market card calls the size its format). */
function design_size(array $form): string {
    $s = (string)($form['size'] ?? $form['format'] ?? 'post');
    return in_array($s, ['post', 'square', 'story'], true) ? $s : 'post';
}

/** One saved design, whole: ['id', 'tool', 'name', 'saved', 'size', 'thumb', 'caption', 'form'], or null. */
function design_read(array $ctx, string $id): ?array {
    if (!design_id_ok($id) || ($dir = design_root($ctx)) === '') return null;
    $s = json_decode((string)@file_get_contents("{$dir}/{$id}.json"), true);
    if (!is_array($s) || !is_array($s['form'] ?? null) || !isset(design_tools()[(string)($s['tool'] ?? '')])) return null;
    $thumb = is_string($s['thumb'] ?? null) && preg_match('~^(https://|/)[^\s"<>]{1,600}$~', $s['thumb']) ? $s['thumb'] : '';
    return ['id' => $id, 'tool' => (string)$s['tool'], 'name' => (string)($s['name'] ?? 'Design'), 'saved' => (int)($s['saved'] ?? 0),
            'size' => design_size($s['form']), 'set' => !empty($s['form']['set']), 'layout' => is_string($s['form']['layout'] ?? null) ? $s['form']['layout'] : '', 'thumb' => $thumb, 'agent' => (int)($s['agent'] ?? 0), 'caption' => (string)($s['caption'] ?? ''), 'form' => $s['form']];
}

/** This person's saved designs, newest first (each as design_read() gives it, without the form). */
function design_list(array $ctx): array {
    if (($dir = design_root($ctx)) === '') return [];
    $out = [];
    foreach (glob($dir . '/*.json') ?: [] as $file) {
        $d = design_read($ctx, basename($file, '.json'));
        if ($d) { unset($d['form'], $d['caption']); $out[] = $d; }
    }
    usort($out, fn($a, $b) => $b['saved'] <=> $a['saved']);
    return $out;
}

/** Save one: over $id when it is this person's, else a new one. Its id, or null. */
function design_write(array $ctx, string $id, string $tool, string $name, array $form, string $caption = '', string $thumb = '', int $agent = 0): ?string {
    if (!isset(design_tools()[$tool]) || ($dir = design_root($ctx)) === '') return null;
    if (!design_id_ok($id) || !is_file("{$dir}/{$id}.json")) $id = bin2hex(random_bytes(6));
    $name = mb_substr(trim((string)preg_replace('/\s+/', ' ', $name)), 0, 80);
    $json = json_encode(['id' => $id, 'tool' => $tool, 'name' => $name !== '' ? $name : design_tools()[$tool][0], 'saved' => time(),
                         'agent' => $agent ?: (int)($ctx['acct']['id'] ?? 0),   // the account it was made for: how an admin's own list opens it for the right agent (2026-12-16)
                         'thumb' => mb_substr($thumb, 0, 600), 'caption' => mb_substr($caption, 0, 2200), 'form' => $form], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || strlen($json) > DESIGN_MAX_BYTES) return null;
    $tmp = "{$dir}/{$id}.tmp";
    if (file_put_contents($tmp, $json) === false || !rename($tmp, "{$dir}/{$id}.json")) { @unlink($tmp); return null; }
    @chmod("{$dir}/{$id}.json", 0664);
    foreach (array_slice(design_list($ctx), DESIGN_MAX) as $old) @unlink("{$dir}/{$old['id']}.json");
    return $id;
}

function design_delete(array $ctx, string $id): bool {
    return design_id_ok($id) && ($dir = design_root($ctx)) !== '' && @unlink("{$dir}/{$id}.json");
}

/** A second copy of one, named "{name} copy". The new id, or null. */
function design_copy(array $ctx, string $id): ?string {
    $d = design_read($ctx, $id);
    return $d ? design_write($ctx, '', $d['tool'], mb_substr($d['name'], 0, 75) . ' copy', $d['form'], $d['caption'], $d['thumb'], $d['agent']) : null;
}

/** Give one another name. A new name is not a new save: the design keeps its place in the list. */
function design_rename(array $ctx, string $id, string $name): bool {
    $name = mb_substr(trim((string)preg_replace('/\s+/', ' ', $name)), 0, 80);
    if ($name === '' || !design_read($ctx, $id)) return false;
    $file = design_root($ctx) . "/{$id}.json";
    $s = json_decode((string)@file_get_contents($file), true);
    if (!is_array($s)) return false;
    $s['name'] = $name;
    return @file_put_contents($file, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
}

/** The builder's address for one saved design. */
function design_href(array $ctx, array $d): string {
    return portal_url($ctx, '/portal/' . design_tools()[$d['tool']][1], ['open' => $d['id']]);
}

/** What a card calls it: "Listing Post", "Listing Story Set", "Market Report Story". */
function design_kind_label(array $d): string {
    if ($d['tool'] === 'brochure' || $d['tool'] === 'leave') return design_tools()[$d['tool']][0];
    if ($d['tool'] === 'flyer') return ['brochure' => 'One-Page Brochure', 'twopage' => 'Two-Page Brochure'][$d['layout'] ?? ''] ?? 'Listing Flyer';
    return design_tools()[$d['tool']][0] . ' ' . ['post' => 'Post', 'square' => 'Post', 'story' => 'Story'][$d['size']] . (!empty($d['set']) ? ' Set' : '');
}

/**
 * The design a builder was opened for (?open=<id>), when it is this person's
 * and this builder's; a design of another builder sends the browser there.
 */
function design_opened(array $ctx, string $tool): ?array {
    if (!isset($_GET['open'])) return null;
    $d = design_read($ctx, (string)$_GET['open']);
    if ($d && $d['tool'] !== $tool) { header('Location: ' . design_href($ctx, $d)); exit; }
    return $d;
}

/**
 * A saved design for an ADMIN page (template_flyer.php, template_brochure.php;
 * Nikki, 2026-12-16: she works and saves as herself there). The admin's own
 * design named by ?open=, when it is one of $tools; else null. Read before
 * the agent is known: it says which agent it was made for.
 */
function design_admin_opened(array $tools): ?array {
    if (!isset($_GET['open'])) return null;
    $d = design_read(['user' => ['id' => (int)($_SESSION['user_id'] ?? 0)]], (string)$_GET['open']);
    return $d && in_array($d['tool'], $tools, true) ? $d : null;
}
/** Where an admin opens one of their saved print designs: the admin page, for the agent it was made for. */
function design_admin_href(array $d): string {
    $q = array_filter(['agent' => $d['agent'] ?: null, 'layout' => $d['tool'] === 'flyer' ? ($d['layout'] ?: null) : null, 'kind' => $d['tool'] === 'leave' ? 'leave' : null]) + ['open' => $d['id']];
    return ($d['tool'] === 'flyer' ? 'template_flyer.php' : 'template_brochure.php') . '?' . http_build_query($q);
}

/** The Save for later button of a builder's action row. */
function design_button(): string {
    return '<button type="button" class="sp-btn sp-btn-soft ds-save">Save for later</button>';
}

/** Where the button's answer shows ("Saved."), once in a builder. */
function design_note(array $ctx): string {
    return '<p class="sp-help ds-msg" id="dsMsg" data-list="' . ph($GLOBALS['DESIGN_LIST_URL'] ?? portal_url($ctx, '/portal/templates.php') . '#tpSaved') . '" hidden></p>';
}

/**
 * The script every builder with the button carries: mhDesignApply(form,
 * saved, skip) puts a saved form back into the controls, and the button posts
 * the form to portal/design_saved.php. $name_from and $thumb_from are CSS
 * selectors inside the form: the first that gives text names a new design,
 * the first checked photo tile gives the card its picture.
 */
function design_script(array $ctx, string $tool, string $form_id, ?array $open, array $name_from, string $thumb_from): string {
    $cfg = ['url' => portal_url($ctx, '/portal/design_saved.php'), 'tool' => $tool, 'form' => $form_id, 'id' => $open['id'] ?? '', 'name' => $open['name'] ?? '',
            'nameFrom' => $name_from, 'thumbFrom' => $thumb_from, 'fallback' => design_tools()[$tool][0]];
    $json = json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
    return <<<JS
<script>
// A saved form back into the controls: every box by name; a list ("name[]") by its place; a tick is on when the form kept it.
window.mhDesignApply = function (form, saved, skip) {
  const seen = {};
  for (const el of form.elements) {
    const name = el.name; if (!name || name === 'csrf_token' || /^(file|submit|button)$/.test(el.type) || el.tagName === 'BUTTON' || el.tagName === 'FIELDSET') continue;
    const isList = /\[\]$/.test(name), key = name.replace(/\[\]$/, '');
    if ((skip || []).includes(key)) continue;
    const has = Object.prototype.hasOwnProperty.call(saved, key), v = saved[key];
    if (el.type === 'radio') { if (has) el.checked = el.value === String(v); continue; }
    if (el.type === 'checkbox') { el.checked = isList ? (Array.isArray(v) && v.includes(el.value)) : has; continue; }
    if (!has) continue;
    if (isList) { const i = seen[key] = (seen[key] ?? -1) + 1; el.value = Array.isArray(v) ? (v[i] ?? '') : ''; }
    else if (!Array.isArray(v)) el.value = v;
  }
};
(function () {
  const D = {$json};
  const form = document.getElementById(D.form), msg = document.getElementById('dsMsg'); if (!form) return;
  const text = sel => { const el = form.querySelector(sel); if (!el) return ''; return (el.tagName === 'OPTION' ? el.textContent : (el.value || el.textContent || '')).replace(/\s+/g, ' ').trim(); };
  function name() { if (D.name) return D.name; for (const s of D.nameFrom) { const t = text(s); if (t) return t.slice(0, 80); } return D.fallback; }
  function thumb() { if (typeof window.mhDesignThumb === 'function') return window.mhDesignThumb() || '';   // a builder with its own idea of the card's picture
    const fr = form.querySelector('input[name="frames[]"]'); const t = (fr && [...form.querySelectorAll('.sp-photo input')].find(i => i.value === fr.value)) || form.querySelector(D.thumbFrom); const img = t && t.closest('label') ? t.closest('label').querySelector('img') : null; return img ? (img.getAttribute('src') || '') : ''; }
  let busy = false;
  async function save(btn) {
    if (busy) return; busy = true;
    const was = btn.textContent; btn.textContent = 'Saving…';
    const fd = new FormData(form); fd.set('design_tool', D.tool); fd.set('design_id', D.id); fd.set('design_name', name()); fd.set('design_thumb', thumb());
    let j = {};
    try { j = await (await fetch(D.url, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); } catch (e) { j = { error: 'That could not be saved. Please try again.' }; }
    busy = false; btn.textContent = was;
    if (msg) { msg.hidden = false; msg.classList.toggle('err', !!j.error); }
    if (j.error) { if (msg) msg.textContent = j.error; else alert(j.error); return; }
    D.id = j.id; D.name = j.name;
    if (msg) { msg.textContent = 'Saved as "' + j.name + '". '; const a = document.createElement('a'); a.className = 'sp-link'; a.href = msg.dataset.list; a.textContent = 'Saved designs'; msg.append(a); }
    try { const u = new URL(location.href); u.searchParams.set('open', j.id); history.replaceState(null, '', u); } catch (e) {}
  }
  document.querySelectorAll('.ds-save').forEach(b => b.addEventListener('click', () => save(b)));
})();
</script>
JS;
}
