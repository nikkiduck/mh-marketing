<?php
/**
 * inc/own_logo.php — a person's own logo or mark on the templates (Nikki,
 * 2026-12-07: "A user should be able to upload their own logo or mark and
 * have similar controls as to placement, size etc as the MH logo. It
 * shouldn't replace the mh logo, but be another addition for the opening and
 * closing cards").
 *
 * One logo a person, uploaded once from any builder and offered on all of
 * them: CREATIVES_DIR/social/users/{user id}/logo/logo.{ext}. Keyed by the
 * person signed in, as their photo uploads are (social_upload_dir()), so an
 * admin previewing an agent's portal sees her own.
 *
 * It is ALWAYS an addition: the Mont Haus logo's own controls are untouched
 * and no template lets this one stand in for it. On a set it is drawn on the
 * opening and the closing card only; on a video, on the closing card.
 *
 * The builders post four fields (ownlogo_controls() draws them):
 *   own_logo        ticked = draw it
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

function ownlogo_dir(array $ctx, bool $make = false): string {
    if (!defined('CREATIVES_DIR') || (int)($ctx['user']['id'] ?? 0) <= 0) return '';
    $dir = rtrim(CREATIVES_DIR, '/') . '/social/users/' . (int)$ctx['user']['id'] . '/logo';
    if (!is_dir($dir)) {
        if (!$make || !@mkdir($dir, 02775, true)) return '';
        social_open_dirs($dir);
    }
    return $dir;
}

/** This person's logo: ['file', 'ext', 'v' (changes when the file does)], or null. */
function ownlogo(array $ctx): ?array {
    if (($dir = ownlogo_dir($ctx)) === '') return null;
    foreach (array_keys(OWNLOGO_TYPES) as $ext) {
        $f = "{$dir}/logo.{$ext}";
        if (is_file($f)) return ['file' => realpath($f) ?: $f, 'ext' => $ext, 'v' => (int)filemtime($f)];   // realpath: the export hands it to Chromium as file://
    }
    return null;
}

/** The portal address that serves it. */
function ownlogo_url(array $ctx, ?array $lg = null): string {
    $lg ??= ownlogo($ctx);
    return social_url($ctx, '/portal/own_logo.php', ['v' => $lg['v'] ?? 0]);
}

/** Keep an uploaded logo ($_FILES entry). ['ok' => true] or ['error' => sentence]. */
function ownlogo_store(array $ctx, array $up): array {
    $big = 'That file is too large: a logo can be up to 2 MB.';
    if (($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($up['tmp_name'] ?? ''))) {
        return ['error' => in_array($up['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? $big : 'The logo did not arrive. Please try again.'];
    }
    if ((int)$up['size'] > OWNLOGO_MAX_BYTES) return ['error' => $big];
    $tmp = (string)$up['tmp_name'];
    $info = @getimagesize($tmp);
    $ext = $info ? ([IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? '') : '';
    if ($ext === '') {
        // An SVG: text that opens as an svg and carries nothing that runs (as the Video tool's team logos are checked).
        $text = (string)file_get_contents($tmp);
        if (preg_match('/<svg[\s>]/i', substr($text, 0, 4000)) && !preg_match('/<script|\bon[a-z]+\s*=|javascript:|<foreignObject|<iframe/i', $text)) $ext = 'svg';
    }
    if ($ext === '') return ['error' => 'That file is not a logo this tool can use. PNG, JPG and SVG work; a PNG or SVG with a clear background looks best.'];
    if (($dir = ownlogo_dir($ctx, true)) === '') return ['error' => 'The logo could not be saved. Please try again.'];
    ownlogo_remove($ctx);
    if (!move_uploaded_file($tmp, "{$dir}/logo.{$ext}")) return ['error' => 'The logo could not be saved. Please try again.'];
    @chmod("{$dir}/logo.{$ext}", 0664);
    return ['ok' => true];
}

function ownlogo_remove(array $ctx): void {
    if (($dir = ownlogo_dir($ctx)) === '') return;
    foreach (array_keys(OWNLOGO_TYPES) as $ext) @unlink("{$dir}/logo.{$ext}");
}

/**
 * What a renderer is given, from a posted builder form: null when the box is
 * not ticked or the person has no logo.
 * ['url', 'file', 'place', 'size' (percent), 'white'].
 */
function ownlogo_from_request(array $ctx, array $in, string $default_place = 'tl', bool $print = false, string $p = 'own_logo'): ?array {
    if (empty($in[$p]) || !($lg = ownlogo($ctx))) return null;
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
    $lg = ownlogo($ctx);
    $post = social_url($ctx, '/portal/own_logo.php');
    $p = preg_replace('/[^a-z_]/', '', $prefix);
    $cfg = json_encode(['url' => $post, 'form' => $form_id, 'csrf' => (string)($_SESSION['csrf_token'] ?? ''), 'p' => $p],
                       JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS);
    $f = ' form="' . $e($form_id) . '"';
    $h  = '<div class="ol-box" id="olBox_' . $p . '">';
    $h .= '<div class="sp-look"><label class="sp-check"><input type="checkbox" name="' . $p . '" value="1"' . $f . '> Add my logo' . ($note !== '' ? ' <span class="ol-note">' . $e($note) . '</span>' : '') . '</label></div>';
    $h .= '<div class="ol-in" hidden>';
    $h .= '<div class="sp-look"><span class="sp-look-l">Your logo</span>'
        . '<img class="ol-thumb" alt="Your logo"' . ($lg ? ' src="' . $e(ownlogo_url($ctx, $lg)) . '"' : ' hidden') . '>'
        . '<label class="ol-btn ol-up"><input type="file" class="ol-file" accept="image/png,image/jpeg,image/webp,image/svg+xml,.svg" hidden><span class="ol-uptext">' . ($lg ? 'Replace' : 'Upload your logo') . '</span></label>'
        . '<button type="button" class="ol-btn ol-remove"' . ($lg ? '' : ' hidden') . '>Remove</button>'
        . '<span class="ds-msg ol-msg" role="status"></span></div>';
    $h .= '<div class="ol-has"' . ($lg ? '' : ' hidden') . '>';
    $h .= '<div class="sp-look"><span class="sp-look-l">Position</span>';
    foreach (($print ? ownlogo_print_places() : ownlogo_places()) as $k => $t) {
        $h .= '<label class="sp-pillopt"><input type="radio" name="' . $p . '_place" value="' . $e($k) . '"' . $f . ($k === $default_place ? ' checked' : '') . '><span>' . $e($t) . '</span></label>';
    }
    $h .= '</div>';
    $h .= '<div class="sp-look"><label class="sp-range">Size <input type="range" name="' . $p . '_size" min="' . OWNLOGO_SIZE_MIN . '" max="' . OWNLOGO_SIZE_MAX . '" step="5" value="100"' . $f . '><output>100%</output></label>'
        . ($print ? '' : '<label class="sp-check"><input type="checkbox" name="' . $p . '_white" value="1"' . $f . '> Show in white</label>') . '</div>';   // paper is white: the logo prints as it is
    if (!$print) {
        $h .= '<div class="sp-look"><label class="sp-range">Nudge across <input type="range" name="' . $p . '_dx" min="-300" max="300" step="5" value="0"' . $f . '><output>0</output></label>'
            . '<label class="sp-range">Nudge down <input type="range" name="' . $p . '_dy" min="-300" max="300" step="5" value="0"' . $f . '><output>0</output></label></div>';
    }
    $h .= '</div></div></div>';
    $h .= <<<JS
<script>
(function () {
  const C = {$cfg}, form = document.getElementById(C.form), box = document.getElementById('olBox_' + C.p);
  if (!form || !box) return;
  const q = s => box.querySelector(s), msg = q('.ol-msg'), thumb = q('.ol-thumb'), tick = q('input[name="' + C.p + '"]');
  const redraw = () => form.dispatchEvent(new Event('input', { bubbles: true }));
  const say = (t, bad) => { msg.textContent = t || ''; msg.classList.toggle('err', !!bad); };
  function sync() {
    q('.ol-in').hidden = !tick.checked;
    box.querySelectorAll('.sp-range input').forEach(r => { r.parentElement.querySelector('output').textContent = r.value + (/_size$/.test(r.name) ? '%' : ''); });
  }
  const prev = window.mhOwnLogoSync;   // a saved design put back into the form calls it: every "Add my logo" on the page follows
  window.mhOwnLogoSync = () => { if (prev) prev(); sync(); };
  function has(src) {
    thumb.hidden = !src; if (src) thumb.src = src;
    q('.ol-uptext').textContent = src ? 'Replace' : 'Upload your logo';
    q('.ol-remove').hidden = !src; q('.ol-has').hidden = !src;
    sync();
  }
  document.addEventListener('mh-ownlogo', e => has(e.detail || ''));   // an upload or a removal, here or in the page's other "Add my logo"
  const tell = src => document.dispatchEvent(new CustomEvent('mh-ownlogo', { detail: src }));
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
    try { const fd = new FormData(); fd.append('logo', f); const j = await send(fd); tell(j.src); say(''); redraw(); }
    catch (err) { say(err.message, true); }
  });
  q('.ol-file').addEventListener('input', e => e.stopPropagation());
  q('.ol-remove').addEventListener('click', async () => {
    if (!confirm('Remove your logo? It comes off every template until you upload one again.')) return;
    try { const fd = new FormData(); fd.append('remove', '1'); await send(fd); tell(''); say(''); redraw(); }
    catch (err) { say(err.message, true); }
  });
  box.addEventListener('input', sync); box.addEventListener('change', sync);
  sync();
})();
</script>
JS;
    return $h;
}
