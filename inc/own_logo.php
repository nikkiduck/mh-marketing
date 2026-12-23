<?php
/**
 * inc/own_logo.php — a person's own logo or mark on the templates (Nikki,
 * 2026-12-07: "A user should be able to upload their own logo or mark and
 * have similar controls as to placement, size etc as the MH logo. It
 * shouldn't replace the mh logo, but be another addition for the opening and
 * closing cards").
 *
 * The logos are the account's CONTENT LIBRARY's (inc/library.php, since
 * 2026-12-22: "If they upload logos, all the various logos should be options
 * for when client logos are used in templates"): as many as they like, added
 * from any builder or from the Content Library page and offered on every
 * template, each with a name. A builder posts which one in `own_logo_id`; a
 * design saved before then names none and draws the first one added, which
 * is the one logo a person had until that day. An admin previewing an
 * agent's portal sees her own.
 *
 * It is ALWAYS an addition: the Mont Haus logo's own controls are untouched
 * and no template lets this one stand in for it. On a set it is drawn on the
 * opening and the closing card only; on a video, on the closing card.
 *
 * The builders post these fields (ownlogo_controls() draws them):
 *   own_logo        ticked = draw it
 *   own_logo_id     which of the library's logos (none = the first one added)
 *   own_logo_place  one of ownlogo_places()
 *   own_logo_size   OWNLOGO_SIZE_MIN .. OWNLOGO_SIZE_MAX, percent
 *   own_logo_dx/dy  a nudge across and down, px of the card (-300 .. 300); not on print
 *   own_logo_white  ticked = shown in white (a dark logo over a photo); said
 *                   by the person, never worked out from the file
 * ownlogo_from_request() turns them into the array a renderer is given, and
 * ownlogo_inject() puts the picture into a finished card's HTML, so no
 * renderer's own layout is changed. portal/own_logo.php serves, takes and
 * removes the file.
 */
// No require here: the drawing half (ownlogo_html()) is loaded by inc/video_render.php, which the video worker runs
// standalone. The store and the controls call inc/social.php's helpers; every page that uses them has it loaded.

const OWNLOGO_TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];
const OWNLOGO_MAX_BYTES = 2 * 1048576;
const OWNLOGO_MAX = 40;                 // logos one person is offered
const OWNLOGO_SIZE_MIN = 50;
const OWNLOGO_SIZE_MAX = 250;

/** Where it may sit: the four corners and the middle of the top or bottom edge. */
function ownlogo_places(): array {
    return ['tl' => 'Upper left', 'tc' => 'Top center', 'tr' => 'Upper right', 'bl' => 'Lower left', 'bc' => 'Bottom center', 'br' => 'Lower right'];
}

/** On a printed page it sits in the footer, at one side or the other of the contact lines. */
function ownlogo_print_places(): array {
    return ['left' => 'Beside the Mont Haus logo', 'right' => 'Right of the contact info'];
}

/**
 * The logos of every library this person reads, the first one added first
 * (it is the one drawn when a form names none):
 * [id => ['id', 'file', 'ext', 'v' (changes when the file does), 'name', 'owner']].
 */
function ownlogos(array $ctx): array {
    if (!function_exists('lib_dirs')) return [];
    $out = [];
    foreach (lib_dirs($ctx, 'logos') as $owner => $dir) {
        foreach (array_keys(OWNLOGO_TYPES) as $ext) foreach (glob("{$dir}/*.{$ext}") ?: [] as $f) {
            $id = basename($f, '.' . $ext);
            if (!lib_id_ok($id)) continue;
            $m = lib_meta($dir, $id);
            // realpath: the export hands it to Chromium as file://
            $out[$id] = ['id' => $id, 'file' => realpath($f) ?: $f, 'ext' => $ext, 'v' => (int)filemtime($f), 'name' => (string)($m['name'] ?? 'Logo'), 'owner' => $owner, 'at' => (int)($m['at'] ?? filemtime($f))];
        }
    }
    uasort($out, fn($a, $b) => [$a['at'], $a['id']] <=> [$b['at'], $b['id']]);
    return $out;
}

/** One of this person's logos: the one named, else the first one added; null when they have none. */
function ownlogo(array $ctx, string $id = ''): ?array {
    $all = ownlogos($ctx);
    if (!$all) return null;
    return $all[$id] ?? reset($all);
}

/** The portal address that serves one (the first one added when none is given). */
function ownlogo_url(array $ctx, ?array $lg = null): string {
    $lg ??= ownlogo($ctx);
    $q = ['id' => $lg['id'] ?? '', 'v' => $lg['v'] ?? 0];
    if (function_exists('lib_asked') && ($ask = lib_asked($ctx)) !== '') $q['lib'] = $ask;
    return social_url($ctx, '/portal/own_logo.php', $q);
}

/** What a page is told about the logos: [['id', 'src', 'name']], in ownlogos()'s order. */
function ownlogos_public(array $ctx): array {
    return array_values(array_map(fn($lg) => ['id' => $lg['id'], 'src' => ownlogo_url($ctx, $lg), 'name' => $lg['name']], ownlogos($ctx)));
}

/** Add an uploaded logo ($_FILES entry) to the library. ['ok' => true, 'id' => its id] or ['error' => sentence]. */
function ownlogo_store(array $ctx, array $up): array {
    $big = 'That file is too large: a logo can be up to 2 MB.';
    if (($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($up['tmp_name'] ?? ''))) {
        return ['error' => in_array($up['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? $big : 'The logo did not arrive. Please try again.'];
    }
    if ((int)$up['size'] > OWNLOGO_MAX_BYTES) return ['error' => $big];
    $tmp = (string)$up['tmp_name'];
    if (($ext = ownlogo_type($tmp)) === '') return ['error' => 'That file is not a logo this tool can use. PNG, JPG and SVG work; a PNG or SVG with a clear background looks best.'];
    if (count(ownlogos($ctx)) >= OWNLOGO_MAX) return ['error' => 'The library holds ' . OWNLOGO_MAX . ' logos. Remove one to add another.'];
    if (($dir = lib_dir(lib_owner($ctx), 'logos', true)) === '') return ['error' => 'The logo could not be saved. Please try again.'];
    $id = bin2hex(random_bytes(8));
    if (!move_uploaded_file($tmp, "{$dir}/{$id}.{$ext}")) return ['error' => 'The logo could not be saved. Please try again.'];
    @chmod("{$dir}/{$id}.{$ext}", 0664);
    lib_meta_save($dir, $id, ['name' => lib_name((string)($up['name'] ?? ''), 'Logo'), 'by' => (int)($ctx['user']['id'] ?? 0), 'at' => time()]);
    return ['ok' => true, 'id' => $id];
}

/** What kind of logo a file is ('png', 'jpg', 'webp', 'svg'), or '' when it is none this tool takes. */
function ownlogo_type(string $file): string {
    $info = @getimagesize($file);
    $ext = $info ? ([IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? '') : '';
    if ($ext === '') {
        // An SVG: text that opens as an svg and carries nothing that runs (as the Video tool's team logos are checked).
        $text = (string)file_get_contents($file);
        if (preg_match('/<svg[\s>]/i', substr($text, 0, 4000)) && !preg_match('/<script|\bon[a-z]+\s*=|javascript:|<foreignObject|<iframe/i', $text)) $ext = 'svg';
    }
    return $ext;
}

/** Remove one logo from the library it is in. */
function ownlogo_remove(array $ctx, string $id): bool {
    return function_exists('lib_remove') && lib_remove($ctx, 'logos', $id);
}

/**
 * What a renderer is given, from a posted builder form: null when the box is
 * not ticked or the person has no logo.
 * ['url', 'file', 'place', 'size' (percent), 'white'].
 */
function ownlogo_from_request(array $ctx, array $in, string $default_place = 'tl', bool $print = false, string $p = 'own_logo'): ?array {
    if (empty($in[$p]) || !($lg = ownlogo($ctx, (string)($in["{$p}_id"] ?? '')))) return null;   // a logo since removed: the first one added
    $place = (string)($in["{$p}_place"] ?? '');
    $places = $print ? ownlogo_print_places() : ownlogo_places();
    return [
        'url'   => ownlogo_url($ctx, $lg),
        'file'  => $lg['file'],
        'place' => isset($places[$place]) ? $place : $default_place,
        'size'  => max(OWNLOGO_SIZE_MIN, min(OWNLOGO_SIZE_MAX, (int)($in["{$p}_size"] ?? 100))),
        'white' => !empty($in["{$p}_white"]),
        'dx'    => $print ? 0 : max(-300, min(300, (int)($in["{$p}_dx"] ?? 0))),
        'dy'    => $print ? 0 : max(-300, min(300, (int)($in["{$p}_dy"] ?? 0))),
    ];
}

/**
 * The picture itself, placed inside a box that is position:relative (every
 * card's body is). $unit is the logo's height at 100 % in the card's own
 * units; $edge the gap to the card's edges; $top / $bot what the format keeps
 * clear above and below (a story's safe areas). $css_unit is 'px' on a
 * screen card and 'in' on a printed page.
 */
function ownlogo_html(?array $ol, bool $export, float $unit = 130, float $edge = 64, float $top = 0, float $bot = 0, string $css_unit = 'px'): string {
    if (!$ol) return '';
    $src = ($export && !empty($ol['file'])) ? 'file://' . $ol['file'] : (string)$ol['url'];
    if ($src === '') return '';
    $n = fn(float $v) => rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') . $css_unit;
    $h = $unit * $ol['size'] / 100;
    $sq = !empty($ol['square']);                      // a headshot (inc/presenters.php): square, filled, never a circle
    $w = $sq ? $h : $h * 3.2;                         // a wide wordmark gets room; contain keeps its shape
    $place = (string)$ol['place'];
    $v = $place[0] === 't' ? 'top:' . $n($edge + $top) : 'bottom:' . $n($edge + $bot);
    [$hpos, $anchor] = match ($place[1]) {
        'l' => ['left:' . $n($edge), 'left'],
        'r' => ['right:' . $n($edge), 'right'],
        default => ['left:50%', 'center'],
    };
    $dx = (int)($ol['dx'] ?? 0); $dy = (int)($ol['dy'] ?? 0);
    $move = ($place[1] === 'c' ? 'translateX(-50%) ' : '') . (($dx || $dy) ? "translate({$dx}{$css_unit},{$dy}{$css_unit})" : '');
    if (trim($move) !== '') $hpos .= ';transform:' . trim($move);
    $style = "position:absolute;z-index:5;{$v};{$hpos};height:{$n($h)};width:{$n($w)};" . ($sq ? 'object-fit:cover;' : "max-width:70%;object-fit:contain;object-position:{$anchor} " . ($place[0] === 't' ? 'top' : 'bottom') . ';')
           . ($ol['white'] ? 'filter:brightness(0) invert(1);' : '');
    return '<img class="ownlogo" alt="" src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" style="' . $style . '">';
}

/**
 * Two pictures given the same place (Nikki, 2026-12-07: "If I select bottom center for both headshot and logo, the
 * spacing should find a way to accommodate"): one row in that place, side by side with a gap, centered on each
 * other, instead of one on top of the other. $items is a list of [overlay, unit] in the order drawn, left to right;
 * each keeps its own size and nudge. Null when they do not share a place (each is then drawn by ownlogo_html()).
 */
function ownlogo_row_html(array $items, bool $export, float $edge = 64, float $top = 0, float $bot = 0, float $gap = 32): ?string {
    $items = array_values(array_filter($items, fn($it) => !empty($it[0]) && (($export && !empty($it[0]['file'])) || (string)$it[0]['url'] !== '')));
    if (count($items) < 2) return null;
    $place = (string)$items[0][0]['place'];
    foreach ($items as $it) if ((string)$it[0]['place'] !== $place) return null;
    $n = fn(float $v) => rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') . 'px';
    $v = $place[0] === 't' ? 'top:' . $n($edge + $top) : 'bottom:' . $n($edge + $bot);
    $hpos = match ($place[1]) {
        'l' => 'left:' . $n($edge) . ';justify-content:flex-start',
        'r' => 'right:' . $n($edge) . ';justify-content:flex-end',
        default => 'left:' . $n($edge) . ';right:' . $n($edge) . ';justify-content:center',
    };
    $out = '<div class="ownrow" style="position:absolute;z-index:5;' . $v . ';' . $hpos . ';display:flex;align-items:center;gap:' . $n($gap) . ';max-width:calc(100% - ' . $n(2 * $edge) . ')">';
    foreach ($items as [$ol, $unit]) {
        $src = ($export && !empty($ol['file'])) ? 'file://' . $ol['file'] : (string)$ol['url'];
        $h = $unit * $ol['size'] / 100;
        $dx = (int)($ol['dx'] ?? 0); $dy = (int)($ol['dy'] ?? 0);
        $style = 'display:block;height:' . $n($h) . ';'
               . (!empty($ol['square']) ? 'width:' . $n($h) . ';flex:none;object-fit:cover;' : 'width:auto;max-width:' . $n($h * 3.2) . ';min-width:0;flex:0 1 auto;object-fit:contain;')
               . (($dx || $dy) ? "transform:translate({$dx}px,{$dy}px);" : '')
               . (!empty($ol['white']) ? 'filter:brightness(0) invert(1);' : '');
        $out .= '<img class="ownlogo" alt="" src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" style="' . $style . '">';
    }
    return $out . '</div>';
}

/**
 * Pictures as a row in a card's own text block, above the text (2026-12-16: a headshot or logo placed lower left where
 * the text is lower left stacks on the text, never over it). $items as ownlogo_row_html()'s; each keeps its size and nudge.
 */
function ownlogo_flow_html(array $items, bool $export, float $gap = 32, float $below = 30): string {
    $n = fn(float $v) => rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') . 'px';
    $out = '';
    foreach ($items as [$ol, $unit]) {
        $src = ($export && !empty($ol['file'])) ? 'file://' . $ol['file'] : (string)($ol['url'] ?? '');
        if ($src === '') continue;
        $h = $unit * $ol['size'] / 100;
        $dx = (int)($ol['dx'] ?? 0); $dy = (int)($ol['dy'] ?? 0);
        $style = 'display:block;height:' . $n($h) . ';'
               . (!empty($ol['square']) ? 'width:' . $n($h) . ';flex:none;object-fit:cover;' : 'width:auto;max-width:' . $n($h * 3.2) . ';min-width:0;flex:0 1 auto;object-fit:contain;')
               . (($dx || $dy) ? "transform:translate({$dx}px,{$dy}px);" : '')
               . (!empty($ol['white']) ? 'filter:brightness(0) invert(1);' : '');
        $out .= '<img class="ownlogo" alt="" src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" style="' . $style . '">';
    }
    return $out === '' ? '' : '<div class="ownflow" style="display:flex;align-items:flex-end;justify-content:flex-start;gap:' . $n($gap) . ';margin:0 0 ' . $n($below) . '">' . $out . '</div>';
}

/** The picture as one item of a printed page's footer row (a flex row): $pt is its height at 100 %, in points. */
function ownlogo_print_html(?array $ol, bool $export, float $pt = 40): string {
    if (!$ol) return '';
    $src = ($export && !empty($ol['file'])) ? 'file://' . $ol['file'] : (string)$ol['url'];
    if ($src === '') return '';
    $h = round($pt * $ol['size'] / 100, 1);
    return '<img class="ownlogo" alt="" src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" style="display:block;flex:none;align-self:center;height:' . $h . 'pt;width:auto;max-width:' . round($h * 3.2, 1) . 'pt;object-fit:contain">';
}

/** A finished card's HTML with the logo put in, just before </body>. */
function ownlogo_inject(string $html, ?array $ol, bool $export, float $unit = 130, float $edge = 64, float $top = 0, float $bot = 0): string {
    $img = ownlogo_html($ol, $export, $unit, $edge, $top, $bot);
    if ($img === '') return $html;
    $at = strripos($html, '</body>');
    return $at === false ? $html . $img : substr($html, 0, $at) . $img . substr($html, $at);
}

/**
 * The builder's "Add my logo" rows: the tick first, and under it once it is
 * ticked the logo itself (Upload, or the logo with Replace and Remove), the
 * place, the size, the nudge and the white tick. $form_id is the builder's
 * form: a change fires its `input`, which redraws the preview. $note says
 * where it is drawn on that template. $prefix names the fields: a form with
 * a logo on two cards (a post's opening and closing cards) calls this twice,
 * 'own_logo' and 'end_logo'; an upload or removal in one shows in the other.
 */
function ownlogo_controls(array $ctx, string $form_id, string $note = '', string $default_place = 'tl', bool $print = false, string $prefix = 'own_logo'): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $logos = ownlogos_public($ctx);
    $q = (function_exists('lib_asked') && ($ask = lib_asked($ctx)) !== '') ? ['lib' => $ask] : [];
    $post = social_url($ctx, '/portal/own_logo.php', $q);
    $p = preg_replace('/[^a-z_]/', '', $prefix);
    $cfg = json_encode(['url' => $post, 'form' => $form_id, 'csrf' => (string)($_SESSION['csrf_token'] ?? ''), 'p' => $p, 'logos' => $logos],
                       JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
    $f = ' form="' . $e($form_id) . '"';
    $h  = '<div class="ol-box" id="olBox_' . $p . '">';
    $h .= '<div class="sp-look"><label class="sp-check"><input type="checkbox" name="' . $p . '" value="1"' . $f . '> Add a logo' . ($note !== '' ? ' <span class="ol-note">' . $e($note) . '</span>' : '') . '</label></div>';
    $h .= '<div class="ol-in" hidden>';
    // The library's logos, one picked (a radio a logo, drawn by the script below so an upload here shows in the page's other "Add my logo" too).
    $h .= '<div class="sp-look"><span class="sp-look-l">Logo</span>'
        . '<span class="ol-picks" data-form="' . $e($form_id) . '"></span>'
        . '<label class="ol-btn ol-up"><input type="file" class="ol-file" accept="image/png,image/jpeg,image/webp,image/svg+xml,.svg" hidden><span class="ol-uptext">' . ($logos ? 'Upload another' : 'Upload a logo') . '</span></label>'
        . '<button type="button" class="ol-btn ol-remove"' . ($logos ? '' : ' hidden') . '>Remove</button>'
        . '<span class="ds-msg ol-msg" role="status"></span></div>';
    $h .= '<div class="ol-has"' . ($logos ? '' : ' hidden') . '>';
    $h .= '<div class="sp-look"><span class="sp-look-l">Position</span>';
    foreach (($print ? ownlogo_print_places() : ownlogo_places()) as $k => $t) {
        $h .= '<label class="sp-pillopt"><input type="radio" name="' . $p . '_place" value="' . $e($k) . '"' . $f . ($k === $default_place ? ' checked' : '') . '><span>' . $e($t) . '</span></label>';
    }
    $h .= '</div>';
    // The sliders in one soft panel, as the builders' other sliders are (Nikki, 2026-12-22: the same look as the rest of the controls).
    $h .= '<div class="sp-ranges ol-ranges"><label class="sp-range">Size <input type="range" name="' . $p . '_size" min="' . OWNLOGO_SIZE_MIN . '" max="' . OWNLOGO_SIZE_MAX . '" step="5" value="100"' . $f . '><output>100%</output></label>';
    if (!$print) {
        $h .= '<label class="sp-range">Nudge across <input type="range" name="' . $p . '_dx" min="-300" max="300" step="5" value="0"' . $f . '><output>0</output></label>'
            . '<label class="sp-range">Nudge down <input type="range" name="' . $p . '_dy" min="-300" max="300" step="5" value="0"' . $f . '><output>0</output></label>';
    }
    $h .= '</div>';
    if (!$print) $h .= '<div class="sp-look"><label class="sp-check ol-white"><input type="checkbox" name="' . $p . '_white" value="1"' . $f . '> Show in white</label></div>';   // paper is white: the logo prints as it is
    $h .= '</div></div></div>';
    $h .= <<<JS
<script>
(function () {
  const C = {$cfg}, form = document.getElementById(C.form), box = document.getElementById('olBox_' + C.p);
  if (!form || !box) return;
  const q = s => box.querySelector(s), msg = q('.ol-msg'), picks = q('.ol-picks'), tick = q('input[name="' + C.p + '"]');
  const redraw = () => form.dispatchEvent(new Event('input', { bubbles: true }));
  const say = (t, bad) => { msg.textContent = t || ''; msg.classList.toggle('err', !!bad); };
  const picked = () => { const r = picks.querySelector('input:checked'); return r ? r.value : ''; };
  function sync() {
    q('.ol-in').hidden = !tick.checked;
    if (!picks.querySelector('input:checked') && picks.querySelector('input')) picks.querySelector('input').checked = true;   // a saved design naming a logo since removed: the first one added
    box.querySelectorAll('.sp-range input').forEach(r => { r.parentElement.querySelector('output').textContent = r.value + (/_size$/.test(r.name) ? '%' : ''); });
  }
  const prev = window.mhOwnLogoSync;   // a saved design put back into the form calls it: every "Add my logo" on the page follows
  window.mhOwnLogoSync = () => { if (prev) prev(); sync(); };
  // The logos as picks. `pick`: the one to stand on; else the one picked before, else the first (the first one added).
  function draw(list, pick) {
    const was = pick || picked();
    picks.textContent = '';
    list.forEach((lg, i) => {
      const l = document.createElement('label'); l.className = 'ol-pick'; l.title = lg.name;
      const r = document.createElement('input'); r.type = 'radio'; r.name = C.p + '_id'; r.value = lg.id; r.setAttribute('form', C.form);
      r.checked = was ? lg.id === was : i === 0;
      const im = document.createElement('img'); im.className = 'ol-thumb'; im.alt = lg.name; im.src = lg.src;
      l.append(r, im); picks.append(l);
    });
    if (list.length && !picks.querySelector('input:checked')) picks.querySelector('input').checked = true;
    q('.ol-uptext').textContent = list.length ? 'Upload another' : 'Upload a logo';
    q('.ol-remove').hidden = !list.length; q('.ol-has').hidden = !list.length;
    sync();
  }
  // An upload or a removal, here or in the page's other "Add my logo": both show the same logos; only the one it was made in moves to the new one.
  document.addEventListener('mh-ownlogo', e => draw(e.detail.logos, e.detail.from === C.p ? e.detail.pick : ''));
  const tell = (logos, pick) => document.dispatchEvent(new CustomEvent('mh-ownlogo', { detail: { logos: logos, pick: pick || '', from: C.p } }));
  async function send(fd) {
    fd.append('csrf_token', C.csrf);
    const r = await fetch(C.url, { method: 'POST', body: fd, credentials: 'same-origin' });
    let j = null; try { j = await r.json(); } catch (e) {}
    if (!r.ok || !j || j.error) throw new Error((j && j.error) || 'That did not work. Please try again.');
    return j;
  }
  q('.ol-file').addEventListener('change', async e => {
    const f = e.target.files[0]; e.target.value = ''; if (!f) return;
    e.stopPropagation(); say('Uploading…');
    try { const fd = new FormData(); fd.append('logo', f); const j = await send(fd); tell(j.logos, j.id); say(''); redraw(); }
    catch (err) { say(err.message, true); }
  });
  q('.ol-file').addEventListener('input', e => e.stopPropagation());
  q('.ol-remove').addEventListener('click', async () => {
    const id = picked(); if (!id) return;
    if (!confirm('Remove this logo? It leaves your Content Library and every template.')) return;
    try { const fd = new FormData(); fd.append('remove', id); const j = await send(fd); tell(j.logos, ''); say(''); redraw(); }
    catch (err) { say(err.message, true); }
  });
  box.addEventListener('input', sync); box.addEventListener('change', sync);
  draw(C.logos, '');
})();
</script>
JS;
    return $h;
}
