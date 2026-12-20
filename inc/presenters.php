<?php
/**
 * inc/presenters.php — a headshot or team logo on the agents' posts, stories
 * and reels (Nikki, 2026-12-07: "Headshot and/or logo on the Closing Card of
 * posts and stories, just like Reels" and "Headshot on the Opening card for
 * Posts, Stories, Reels").
 *
 * Who may be shown is who the Video tool's Presented by offers an agent
 * (inc/video.php, video_agents() / video_teams()): themselves, their teams,
 * and the brokers and teams their own listings name. mhp_lists() gives that
 * list on any agent page, whichever tool it is.
 *
 *   The opening card: one square headshot, placed like the person's own logo
 *   (inc/own_logo.php draws it). Fields: face (tick), face_who (a broker's
 *   id), face_place, face_size, face_dx, face_dy.
 *
 *   A post or story set's closing card: "Presented by" with one or two, each
 *   a broker (headshot, name, phone) or a team (its logo, or its name when
 *   it has no logo). Fields: by, by2 (a broker's id or t:{team key}),
 *   by_on (the closing card's Add a headshot tick).
 *
 * The reel's closing card keeps its own fields (inc/video.php): it had them
 * first.
 */
require_once __DIR__ . '/own_logo.php';

/** ['agents' => [id => roster row], 'teams' => [team], 'self' => the account's own id or 0], for the agent whose portal this is. */
function mhp_lists(mysqli $conn, array $ctx): array {
    static $cache = [];
    $k = (int)($ctx['acct']['id'] ?? 0);
    require_once __DIR__ . '/video.php';   // video_listing_presenters(), the team logos, the phones (inc/ads.php)
    // The admin's builder (2026-12-14, $ctx['mhp_all'], set by plan_mhp_ctx() in inc/plan.php): the whole roster and
    // every team, as the admin's Video page offers under Presented by.
    if (!empty($ctx['mhp_all'])) return ['agents' => plan_agents($conn), 'teams' => mk_site_teams(), 'self' => 0];
    if (isset($cache[$k])) return $cache[$k];
    $all = plan_agents($conn);
    $own = plan_own_listings($conn, $ctx);
    $ids = array_fill_keys(array_map('intval', (array)($ctx['ids'] ?? [])), true);
    $named = [];
    foreach ($own as $l) {
        foreach (video_listing_presenters($l, $all) as $i => $p) {
            if (ctype_digit($p) && $p !== '0') $ids[(int)$p] = true;
            if ($i === 0 && str_starts_with($p, 't:')) $named[substr($p, 2)] = true;
        }
    }
    $slug = (string)($ctx['acct']['slug'] ?? '');
    $mine = function_exists('portal_team_names') ? portal_team_names($ctx) : array_map(fn($t) => strtolower(trim((string)$t['name'])), (array)($ctx['teams'] ?? []));
    $teams = array_values(array_filter(mk_site_teams(), fn($t) => ($slug !== '' && in_array($slug, $t['members'], true)) || in_array(strtolower($t['name']), $mine, true) || isset($named[$t['key']])));
    // Every member of those teams may be picked too (Nikki, 2026-12-07: "The weber boxer group should show all members
    // in this option for a second broker"), whether or not one of the person's own listings names them.
    $members = [];
    foreach ($teams as $t) foreach ((array)$t['members'] as $m) $members[(string)$m] = true;
    foreach ($all as $id => $a) if ($a['slug'] !== '' && isset($members[$a['slug']])) $ids[(int)$id] = true;
    $agents = array_intersect_key($all, $ids);
    return $cache[$k] = ['agents' => $agents, 'teams' => $teams, 'self' => isset($agents[$k]) ? $k : 0];
}

/** The <option>s of a Presented by dropdown: nobody, the teams, the brokers. $teams false leaves the teams out (a headshot is a person's). */
function mhp_options(mysqli $conn, array $ctx, string $picked = '0', bool $teams = true): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $L = mhp_lists($conn, $ctx);
    $sel = fn(string $v) => $v === $picked ? ' selected' : '';
    // data-name / data-phone: what the closing card's Name and Phone boxes start with (2026-12-16), as on the Video page:
    // a team with a logo on file needs no name.
    $phones = $L['agents'] ? ads_agent_phones($conn) : [];
    $h = '<option value="0" data-name="" data-phone=""' . $sel('0') . '>None</option>';
    $withTeams = $teams && $L['teams'];
    if ($withTeams) {
        $h .= '<optgroup label="Teams">';
        foreach ($L['teams'] as $t) $h .= '<option value="t:' . $e($t['key']) . '" data-name="' . $e(video_team_logo((string)$t['key']) ? '' : $t['name']) . '" data-phone=""' . $sel('t:' . $t['key']) . '>' . $e($t['name']) . '</option>';
        $h .= '</optgroup><optgroup label="Brokers">';
    }
    foreach ($L['agents'] as $a) $h .= '<option value="' . (int)$a['id'] . '" data-name="' . $e($a['name']) . '" data-phone="' . $e($phones[$a['id']] ?? '') . '"' . $sel((string)(int)$a['id']) . '>' . $e($a['name']) . '</option>';
    return $h . ($withTeams ? '</optgroup>' : '');
}

/**
 * One pick as it is drawn: ['name', 'phone', 'headshot_url', 'headshot_file',
 * 'logo' (a team's logo, not a face), 'dark'], or null when the pick is not
 * one this agent may show. $pic false = the name alone.
 */
function mhp_pick(mysqli $conn, array $ctx, string $pick, bool $pic = true): ?array {
    $L = mhp_lists($conn, $ctx);
    $by = ['name' => '', 'phone' => '', 'headshot_url' => '', 'headshot_file' => null, 'logo' => false, 'dark' => false];
    if (str_starts_with($pick, 't:')) {
        $key = substr($pick, 2);
        $t = null; foreach ($L['teams'] as $x) if ($x['key'] === $key) $t = $x;
        if (!$t) return null;
        $lg = $pic ? video_team_logo($key) : null;
        if ($lg) return ['headshot_url' => mhp_team_logo_url($ctx, $key, $lg), 'headshot_file' => $lg['file'], 'logo' => true, 'dark' => $lg['dark']] + $by;
        return ['name' => (string)$t['name']] + $by;   // no logo on file: the team's name
    }
    $a = $L['agents'][(int)$pick] ?? null;
    if (!$a) return null;
    $by['name'] = (string)$a['name'];
    $by['phone'] = (string)(ads_agent_phones($conn)[$a['id']] ?? '');
    if ($pic) {
        $u = $a['face_url'] !== '' ? $a['face_url'] : $a['headshot_url'];   // the square crop first: a headshot is always square
        $f = $u !== '' ? mk_photo_file($u) : '';
        $by['headshot_url'] = $u;
        $by['headshot_file'] = ($f !== '' && is_file($f)) ? (realpath($f) ?: $f) : null;
    }
    return $by;
}

/** A team logo's address: the admin's own door, or the agents'. */
function mhp_team_logo_url(array $ctx, string $key, array $lg): string {
    return !empty($ctx['mhp_all']) ? '/video_team_logo.php?' . http_build_query(['team' => $key, 'v' => $lg['v']])
                                   : social_url($ctx, '/portal/video_team_logo.php', ['team' => $key, 'v' => $lg['v']]);
}

// ── A team's logo on the opening card, the admin's builder (2026-12-14) ──────
//
// Nikki, 2026-12-14: "on the post and story covers and closing card we need
// the ability to include an agent logo and headshot as with videos". The
// agents' side has the person's own logo (inc/own_logo.php); the admin's has
// the teams' logos, uploaded on the Video page (video_team_logo()). The fields
// are own_logo's, plus own_logo_team, and the renderers are given the same
// shape, so nothing that draws is changed. A dark logo is shown in white, as
// said when it was uploaded.

/** The teams with a logo on file: [key => ['name', 'lg']]. */
function mhp_logo_teams(mysqli $conn, array $ctx): array {
    $out = [];
    foreach (mhp_lists($conn, $ctx)['teams'] as $t) if ($lg = video_team_logo((string)$t['key'])) $out[(string)$t['key']] = ['name' => (string)$t['name'], 'lg' => $lg];
    return $out;
}

function mhp_team_logo_from_request(mysqli $conn, array $ctx, array $in, string $default_place = 'tl'): ?array {
    if (empty($in['own_logo'])) return null;
    $teams = mhp_logo_teams($conn, $ctx);
    $key = (string)($in['own_logo_team'] ?? '');
    if (!isset($teams[$key])) return null;
    $lg = $teams[$key]['lg'];
    $place = (string)($in['own_logo_place'] ?? '');
    return [
        'url' => mhp_team_logo_url($ctx, $key, $lg), 'file' => $lg['file'], 'white' => !empty($lg['dark']),
        'place' => isset(ownlogo_places()[$place]) ? $place : $default_place,
        'size'  => max(OWNLOGO_SIZE_MIN, min(OWNLOGO_SIZE_MAX, (int)($in['own_logo_size'] ?? 100))),
        'dx'    => max(-300, min(300, (int)($in['own_logo_dx'] ?? 0))),
        'dy'    => max(-300, min(300, (int)($in['own_logo_dy'] ?? 0))),
    ];
}

/** The builder's Add a team logo rows, or '' when no team has a logo on file. */
function mhp_team_logo_controls(mysqli $conn, array $ctx, string $default_place = 'tl'): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $teams = mhp_logo_teams($conn, $ctx);
    if (!$teams) return '';
    $h  = '<div class="ol-box" id="tlBox">';
    $h .= '<div class="sp-look"><label class="sp-check"><input type="checkbox" name="own_logo" value="1"> Add a team logo</label></div>';
    $h .= '<div class="sp-look tl-on"><span class="sp-look-l">Team</span><label class="sp-field sp-inline"><select name="own_logo_team" aria-label="Which team">';
    foreach ($teams as $k => $t) $h .= '<option value="' . $e($k) . '">' . $e($t['name']) . '</option>';
    $h .= '</select></label></div>';
    $h .= '<div class="sp-look tl-on"><span class="sp-look-l">Position</span>';
    foreach (ownlogo_places() as $k => $t) $h .= '<label class="sp-pillopt"><input type="radio" name="own_logo_place" value="' . $e($k) . '"' . ($k === $default_place ? ' checked' : '') . '><span>' . $e($t) . '</span></label>';
    $h .= '</div>';
    $h .= '<div class="sp-look tl-on"><label class="sp-range">Size <input type="range" name="own_logo_size" min="' . OWNLOGO_SIZE_MIN . '" max="' . OWNLOGO_SIZE_MAX . '" step="5" value="100"><output>100%</output></label></div>';
    $h .= '<div class="sp-look tl-on"><label class="sp-range">Nudge across <input type="range" name="own_logo_dx" min="-300" max="300" step="5" value="0"><output>0</output></label>'
        . '<label class="sp-range">Nudge down <input type="range" name="own_logo_dy" min="-300" max="300" step="5" value="0"><output>0</output></label></div>';
    $h .= '</div>';
    $h .= <<<'JS'
<script>
(function () {
  const box = document.getElementById('tlBox'); if (!box) return;
  function sync() {
    const on = box.querySelector('[name="own_logo"]').checked;
    box.querySelectorAll('.tl-on').forEach(x => x.hidden = !on);
    box.querySelectorAll('.sp-range input').forEach(r => { r.parentElement.querySelector('output').textContent = r.value + (r.name === 'own_logo_size' ? '%' : ''); });
  }
  const prev = window.mhFaceSync; window.mhFaceSync = () => { if (prev) prev(); sync(); };   // a saved piece put back into the form calls it
  box.addEventListener('input', sync); box.addEventListener('change', sync);
  sync();
})();
</script>
JS;
    return $h;
}

// ── The opening card's headshot ──────────────────────────────────────────────

/** What a renderer is given for the opening card's headshot (ownlogo_html() draws it), or null. */
function mhp_face_from_request(mysqli $conn, array $ctx, array $in, string $default_place = 'bl'): ?array {
    if (empty($in['face'])) return null;
    $who = (string)($in['face_who'] ?? '');
    if (!ctype_digit($who) || !($p = mhp_pick($conn, $ctx, $who)) || $p['headshot_url'] === '') return null;
    $place = (string)($in['face_place'] ?? '');
    return [
        'url' => $p['headshot_url'], 'file' => $p['headshot_file'], 'square' => true, 'white' => false,
        'place' => isset(ownlogo_places()[$place]) ? $place : $default_place,
        'size'  => max(OWNLOGO_SIZE_MIN, min(OWNLOGO_SIZE_MAX, (int)($in['face_size'] ?? 100))),
        'dx'    => max(-300, min(300, (int)($in['face_dx'] ?? 0))),
        'dy'    => max(-300, min(300, (int)($in['face_dy'] ?? 0))),
    ];
}

/** The builder's Headshot rows. $note says where it is drawn. */
function mhp_face_controls(mysqli $conn, array $ctx, string $note = '', string $default_place = 'bl'): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $L = mhp_lists($conn, $ctx);
    $with = array_filter($L['agents'], fn($a) => ($a['face_url'] !== '' ? $a['face_url'] : $a['headshot_url']) !== '');
    if (!$with) return '';
    $self = isset($with[$L['self']]) ? $L['self'] : (int)array_key_first($with);
    $h  = '<div class="ol-box" id="fcBox">';
    $h .= '<div class="sp-look"><label class="sp-check"><input type="checkbox" name="face" value="1"> Add a headshot' . ($note !== '' ? ' <span class="ol-note">' . $e($note) . '</span>' : '') . '</label></div>';
    $h .= '<div class="sp-look fc-on"' . (count($with) > 1 ? '' : ' style="display:none"') . '><span class="sp-look-l">Whose</span><label class="sp-field sp-inline"><select name="face_who" aria-label="Whose headshot">';
    foreach ($with as $a) $h .= '<option value="' . (int)$a['id'] . '"' . ((int)$a['id'] === $self ? ' selected' : '') . '>' . $e($a['name']) . '</option>';
    $h .= '</select></label></div>';
    $h .= '<div class="sp-look fc-on"><span class="sp-look-l">Position</span>';
    foreach (ownlogo_places() as $k => $t) $h .= '<label class="sp-pillopt"><input type="radio" name="face_place" value="' . $e($k) . '"' . ($k === $default_place ? ' checked' : '') . '><span>' . $e($t) . '</span></label>';
    $h .= '</div>';
    $h .= '<div class="sp-look fc-on"><label class="sp-range">Size <input type="range" name="face_size" min="' . OWNLOGO_SIZE_MIN . '" max="' . OWNLOGO_SIZE_MAX . '" step="5" value="100"><output>100%</output></label></div>';
    $h .= '<div class="sp-look fc-on"><label class="sp-range">Nudge across <input type="range" name="face_dx" min="-300" max="300" step="5" value="0"><output>0</output></label>'
        . '<label class="sp-range">Nudge down <input type="range" name="face_dy" min="-300" max="300" step="5" value="0"><output>0</output></label></div>';
    $h .= '</div>';
    $h .= <<<'JS'
<script>
(function () {
  const box = document.getElementById('fcBox'); if (!box) return;
  function sync() {
    const on = box.querySelector('[name="face"]').checked;
    box.querySelectorAll('.fc-on').forEach(x => x.hidden = !on);
    box.querySelectorAll('.sp-range input').forEach(r => { r.parentElement.querySelector('output').textContent = r.value + (r.name === 'face_size' ? '%' : ''); });
  }
  const prev = window.mhFaceSync; window.mhFaceSync = () => { if (prev) prev(); sync(); };   // a saved design put back into the form calls it
  box.addEventListener('input', sync); box.addEventListener('change', sync);
  sync();
})();
</script>
JS;
    return $h;
}

// ── A post or story set's closing card ───────────────────────────────────────

/** The closing card's presenters from the form: a list of none, one or two (mhp_pick() rows). */
function mhp_end_from_request(mysqli $conn, array $ctx, array $in): array {
    if (empty($in['by_on'])) return [];   // the closing card's own Add a headshot tick (2026-12-07)
    $pic = true;
    $out = [];
    $one = fn(string $k, int $max) => mb_substr(trim((string)preg_replace('/\s+/', ' ', (string)(is_scalar($in[$k] ?? '') ? ($in[$k] ?? '') : ''))), 0, $max);
    foreach (['by', 'by2'] as $n) {
        $v = (string)($in[$n] ?? '0');
        if ($v === '0' || $v === '') continue;
        if (!($p = mhp_pick($conn, $ctx, $v, $pic))) continue;
        // The Name and Phone boxes (Nikki, 2026-12-16: "add the agent's name and info here, just like the Video
        // template"): the pick gives the picture, the boxes the text. A design saved before the boxes keeps the roster's.
        if (array_key_exists("{$n}_name", $in)) { $p['name'] = $one("{$n}_name", 50); $p['phone'] = $one("{$n}_phone", 40); }
        if ($p['name'] !== '' || $p['phone'] !== '' || $p['headshot_url'] !== '') $out[] = $p;
    }
    // More contact text and the website, under them: carried on the first.
    if ($out) { $out[0]['extra'] = $one('by_extra', 50); $out[0]['site'] = $one('by_site', 40); }
    return $out;
}

/** The closing card's Add a headshot rows: the tick, then who (one or two, a broker's headshot or a team's logo, drawn under Presented by). */
function mhp_end_controls(mysqli $conn, array $ctx): string {
    $L = mhp_lists($conn, $ctx);
    if (!$L['agents'] && !$L['teams']) return '';
    $self = $L['self'] ? (string)$L['self'] : '0';
    return '<div class="ol-box mhp-end" id="mhpEnd">'
         . '<div class="sp-look"><label class="sp-check"><input type="checkbox" name="by_on" value="1"> Add a headshot</label></div>'
         . '<div class="by-on" hidden>'
         . '<label class="sp-field">Presented by <select name="by">' . mhp_options($conn, $ctx, $self) . '</select></label>'
         . '<div class="sp-two" style="margin-top:12px"><label class="sp-field">Name <input name="by_name" maxlength="50"></label><label class="sp-field">Phone <input name="by_phone" maxlength="40"></label></div>'
         . '<label class="sp-field" style="margin-top:12px">Add a second broker or team (optional) <select name="by2">' . mhp_options($conn, $ctx, '0') . '</select></label>'
         . '<div class="sp-two by2-on" style="margin-top:12px" hidden><label class="sp-field">Name <input name="by2_name" maxlength="50"></label><label class="sp-field">Phone <input name="by2_phone" maxlength="40"></label></div>'
         . '<div class="sp-two" style="margin-top:12px"><label class="sp-field">More contact text (optional) <input name="by_extra" maxlength="50" placeholder="An email or an Instagram name"></label>'
         . '<label class="sp-field">Website <input name="by_site" maxlength="40" value="monthaus.com"></label></div>'
         . '</div></div>'
         . '<script>(function () { const box = document.getElementById("mhpEnd"); if (!box) return;'
         . ' const q = n => box.querySelector("[name=" + n + "]");'
         . ' const fill = n => { const d = (q(n).selectedOptions[0] || { dataset: {} }).dataset; q(n + "_name").value = d.name || ""; q(n + "_phone").value = d.phone || ""; };'   // the pick fills its Name and Phone; both stay editable
         . ' const sync = () => { box.querySelector(".by-on").hidden = !q("by_on").checked; box.querySelector(".by2-on").hidden = q("by2").value === "0"; };'
         . ' const prev = window.mhFaceSync; window.mhFaceSync = () => { if (prev) prev(); sync(); };'
         . ' window.mhByFill = () => { fill("by"); fill("by2"); sync(); };'   // the builder calls it when it picks the presenters itself
         . ' box.addEventListener("change", e => { if (e.target.name === "by" || e.target.name === "by2") fill(e.target.name); });'
         . ' box.addEventListener("input", sync); box.addEventListener("change", sync); fill("by"); fill("by2"); sync(); })();</script>';
}

/**
 * The closing card's "Presented by" block for social_render()'s centered
 * layout, with its own CSS. $dark = a dark card: a team's dark logo is shown
 * in white, as on the reel's closing card.
 */
function mhp_end_html(array $list, bool $export, bool $dark, string $accent = ''): string {
    $list = array_values(array_slice($list, 0, 2));
    if (!$list) return '';
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $two = count($list) === 2;
    $s = $two ? 150 : 180;
    $css = '.by{margin-top:44px;display:flex;flex-direction:column;align-items:center;text-align:center}'
         . '.by small{font-size:20px;letter-spacing:.24em;text-transform:uppercase;opacity:.75}'
         . '.by .pair{display:flex;justify-content:center;align-items:flex-start;gap:36px;margin-top:22px}'
         . '.by .who{display:flex;flex-direction:column;align-items:center;width:' . ($two ? 400 : 760) . 'px}'
         . ".by img.shot{display:block;width:{$s}px;height:{$s}px;object-fit:cover;margin-bottom:18px}"   // square, never a circle
         . '.by img.tlogo{display:block;max-width:' . ($two ? 340 : 460) . "px;max-height:{$s}px;width:auto;height:auto;margin-bottom:18px}"
         . '.by img.tlogo.inv{filter:grayscale(1) invert(1) contrast(1.15);mix-blend-mode:screen}'
         . ".by b{font-family:'Cormorant Garamond',serif;font-weight:500;font-size:" . ($two ? 40 : 48) . 'px;line-height:1.15}'
         . '.by span{font-size:' . ($two ? 24 : 27) . 'px;letter-spacing:.08em;margin-top:6px;font-variant-numeric:lining-nums}'
         . '.by .more{display:flex;flex-direction:column;align-items:center;margin-top:20px;font-size:25px;letter-spacing:.08em;line-height:1.5;font-variant-numeric:lining-nums}';
    $more = '';
    foreach (['extra', 'site'] as $k) if (trim((string)($list[0][$k] ?? '')) !== '') $more .= '<i style="font-style:normal">' . $e(trim((string)$list[0][$k])) . '</i>';
    $h = '';
    foreach ($list as $a) {
        $src = ($export && !empty($a['headshot_file'])) ? 'file://' . $a['headshot_file'] : (string)$a['headshot_url'];
        $pic = $src === '' ? '' : (!empty($a['logo']) ? '<img class="tlogo' . ((!empty($a['dark']) && $dark) ? ' inv' : '') . '" src="' . $e($src) . '" alt="">' : '<img class="shot" src="' . $e($src) . '" alt="">');
        $h .= '<div class="who">' . $pic . (trim($a['name']) !== '' ? '<b>' . $e($a['name']) . '</b>' : '') . (trim($a['phone']) !== '' ? '<span>' . $e($a['phone']) . '</span>' : '') . '</div>';
    }
    return '<style>' . $css . '</style><div class="by"><small>Presented by</small><div class="pair">' . $h . '</div>' . ($more !== '' ? '<div class="more">' . $more . '</div>' : '') . '</div>';
}
