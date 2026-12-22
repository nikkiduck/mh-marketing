<?php
/**
 * inc/video.php — the Video tool (Nikki, 2026-11-26: "is it possible to
 * include video in our Admin and Agent social templates so we can build
 * video stories and reels? ... Let's start with Admin-only for right now"),
 * super admin only, a page of its own so the picture templates are not
 * touched. On the Social Media Plan's foundation (inc/plan.php: the gate,
 * the listings in the feed, the brokers, the photo tiles and the photo
 * check), with its own drawing (inc/video_render.php) and its own export
 * (inc/video_export.php: Chromium for the layers, ffmpeg for the rest).
 *
 *   template_video.php  the page (inc/video_body.php): the preview at the
 *                       left, the controls at the right
 *   video_render.php    POST → the preview, one page that plays the video
 *   video_export.php    POST → starts the MP4 in the background, JSON {job};
 *                       GET ?job= → JSON progress; GET ?job=&file=1 → the MP4
 *   video_clip.php      an uploaded clip: POST its bytes in pieces, GET it
 *                       back for the preview, POST delete= to remove it
 *   cron/video_job.php  the worker one export runs in (started by
 *                       video_job_start(), never by cron)
 *
 * Two kinds of video: `photos` (a listing's photos, each moving slowly, with
 * cross-fades) and `clip` (one uploaded video cut to the frame). Both carry
 * the logo, the words and an optional closing card.
 *
 * WHY A BACKGROUND JOB: a video takes one to several minutes and the box has
 * under 1 GB of memory, so the page never waits on the request. The export
 * request writes job.json and starts the worker; the page asks for progress
 * every two seconds. One video is made at a time (a lock in the worker).
 *
 * Everything is kept under CREATIVES_DIR/video/admin-<user id>/: jobs/<id>/
 * (job.json, status.json, out.mp4, the logs; a week) and clips/ (the
 * uploads; thirty days).
 */
require_once __DIR__ . '/plan.php';
require_once __DIR__ . '/ads.php';            // the brokers' phones, the address slug
require_once __DIR__ . '/video_export.php';   // includes video_render.php
require_once __DIR__ . '/captions.php';       // caption_clean(), caption_units()

// ── Whose side ───────────────────────────────────────────────────────────────
// The tool has two doors (Nikki, 2026-11-28: "let's get it live for the
// agents"): the admin pages at the root (template_video.php, video_*.php,
// super admin) and the agents' under portal/ (portal/video.php and thin
// portal/video_*.php files that define VIDEO_PORTAL and include the root
// one). Everything below asks video_portal() and nothing else: an agent sees
// their own listings (the Templates tools' list), is presented by themselves,
// their teams and whoever their listings name, and keeps their uploads, clips,
// jobs and saved videos in a folder of their own.

/** True on the agents' side. */
function video_portal(): bool { return defined('VIDEO_PORTAL') && VIDEO_PORTAL; }

/** The gate of every Video page and endpoint: the super admin's (plan_gate()) or the agent's portal. */
function video_gate(mysqli $conn): array {
    if (!video_portal()) return plan_gate($conn);
    $ctx = portal_context($conn);
    social_gate();
    return $ctx;
}

/** A Video endpoint's address from the page: beside the admin page, or under /portal/ carrying ?preview= as every portal link does. */
function video_url(array $ctx, string $file, array $q = []): string {
    return video_portal() ? portal_url($ctx, '/portal/' . $file, $q) : $file . ($q ? '?' . http_build_query($q) : '');
}

/**
 * The listings offered, keyed "market|listing_key", in plan_listings()'s
 * shape: every Mont Haus listing in the feed for the admin, the agent's own
 * for an agent (plan_own_listings() in inc/plan.php: theirs and their teams').
 */
function video_listings(mysqli $conn, array $ctx): array {
    return video_portal() ? plan_own_listings($conn, $ctx) : plan_listings($conn);
}

function video_listing(mysqli $conn, array $ctx, string $id): ?array { return video_listings($conn, $ctx)[$id] ?? null; }

/** Who may be picked under Presented by: the roster for the admin; for an agent, themselves, their teams' accounts, every member of their teams and the brokers their own listings name. */
function video_agents(mysqli $conn, array $ctx): array {
    $all = plan_agents($conn);
    if (!video_portal()) return $all;
    $ids = array_fill_keys(array_map('intval', $ctx['ids']), true);
    foreach (video_listings($conn, $ctx) as $l) foreach (video_listing_presenters($l, $all) as $p) if (ctype_digit($p) && $p !== '0') $ids[(int)$p] = true;
    $members = [];   // every member of the person's teams (2026-12-07), as in mhp_lists() (inc/presenters.php)
    foreach (video_teams($conn, $ctx) as $t) foreach ((array)$t['members'] as $m) $members[(string)$m] = true;
    foreach ($all as $id => $a) if ($a['slug'] !== '' && isset($members[$a['slug']])) $ids[(int)$id] = true;
    return array_intersect_key($all, $ids);
}

/** The teams that may be picked there: the site's list for the admin; for an agent, the teams they are in and those their listings name. */
function video_teams(mysqli $conn, array $ctx): array {
    $all = mk_site_teams();
    if (!video_portal()) return $all;
    $slug = (string)($ctx['acct']['slug'] ?? '');
    $mine = function_exists('portal_team_names') ? portal_team_names($ctx) : array_map(fn($t) => strtolower(trim((string)$t['name'])), (array)$ctx['teams']);
    $named = [];
    foreach (video_listings($conn, $ctx) as $l) { $p = video_listing_presenters($l, [])[0]; if (str_starts_with($p, 't:')) $named[substr($p, 2)] = true; }
    return array_values(array_filter($all, fn($t) => ($slug !== '' && in_array($slug, $t['members'], true)) || in_array(strtolower($t['name']), $mine, true) || isset($named[$t['key']])));
}

/** The page's own CSS (the admin shell's `css`, the agents' page in a <style>). */
function video_page_css(): string {
    return plan_admin_css() . '
    .wrap { max-width:1180px; }
    .vd { display:grid; grid-template-columns:minmax(0,1fr); gap:20px; align-items:start; }
    /* Two columns: the preview is pinned while the form scrolls (--vd-top: the room above it, the admin header; the portal page
       sets its own), sized so it and its two buttons always fit the window; the caption sits at the foot of the column, beside
       Make video. Nothing scrolls inside the column (Nikki, 2026-11-28: the column had its own scroll on a short window, and
       the caption and its buttons looked cut off at the bottom of the page). */
    .vd { --vd-top:82px; }
    @media (min-width:900px) {
        .vd { grid-template-columns:340px minmax(0,1fr); align-items:stretch; }
        .vd-side { display:flex; flex-direction:column; }
        .vd-pinbox { flex:1 1 auto; }
        .vd-pin { position:sticky; top:var(--vd-top); }
        .vd-side .vd-stage { max-width:max(190px, min(340px, calc((100vh - var(--vd-top) - 124px) * 9 / 16))); }
        .vd-side .vd-capbox { margin-top:28px; width:100%; }
    }
    .vd-stage { position:relative; width:100%; max-width:340px; margin:0 auto; aspect-ratio:9 / 16; overflow:hidden; border-radius:14px; background:#14181e; }
    .vd-stage iframe, .vd-stage video { position:absolute; left:0; top:0; border:0; }
    .vd-stage iframe { width:100%; height:100%; pointer-events:none; background:#14181e; }
    .vd-stage video { width:100%; height:100%; background:#000; }
    /* A photo is moved by dragging the preview, or its thumbnail in its row. */
    .vd-stage { cursor:grab; user-select:none; -webkit-user-select:none; }
    .vd-stage.drag, .vd-stage.drag ~ * { cursor:grabbing; }
    .vd-cap-p[data-move] { cursor:grab; touch-action:none; user-select:none; -webkit-user-select:none; }
    .vd-cap-p[data-move] img { -webkit-user-drag:none; pointer-events:none; }
    .vd-tabs { display:flex; gap:6px; justify-content:center; margin:12px 0 0; }
    .vd-tab { font:500 13px/1 var(--sans); padding:8px 14px; border:1.5px solid #dfe3e8; border-radius:999px; background:#fff; color:#1f242c; cursor:pointer; }
    .vd-tab.on { border-color:#4a5566; background:#4a5566; color:#fff; }
    .vd-tab:disabled { opacity:.35; cursor:not-allowed; }
    /* The caption for the post, under the preview: written from the listing, then changed and copied by hand. */
    .vd-capbox { max-width:340px; margin:16px auto 2px; }
    .vd-capbox label { display:block; font:600 13px/1.2 var(--sans); color:#1f242c; margin:0 0 6px; }
    .vd-capbox textarea { display:block; width:100%; box-sizing:border-box; min-height:120px; resize:vertical; font:400 14px/1.45 var(--sans); color:#1f242c; padding:10px 12px; border:1.5px solid #dfe3e8; border-radius:8px; background:#fff; }
    .vd-capbox p { display:flex; flex-wrap:wrap; gap:8px; margin:8px 0 0; }
    .vd-capbox .sp-btn { font-size:13px; padding:8px 14px; }
    .vd-len { text-align:center; font-size:13px; color:#6b7a8f; margin:10px 0 0; }
    .vd-photos { display:grid; grid-template-columns:repeat(auto-fill, minmax(92px, 1fr)); gap:8px; margin-top:14px; }
    .vd-photos .sp-photo { position:relative; display:block; aspect-ratio:4 / 3; overflow:hidden; border-radius:6px; cursor:pointer; outline:3px solid transparent; outline-offset:-3px; }
    .vd-photos .sp-photo img { display:block; width:100%; height:100%; object-fit:cover; border:0; border-radius:0; aspect-ratio:auto; }
    .vd-photos .sp-photo.on { outline-color:#4a5566; }
    .vd-n { position:absolute; left:6px; top:6px; min-width:22px; height:22px; padding:0 6px; box-sizing:border-box; display:flex; align-items:center; justify-content:center; font:600 12px/1 var(--sans); color:#fff; background:rgba(43,48,56,.92); border-radius:999px; }
    .vd-n:empty { display:none; }
    .vd-subrow { display:flex; flex-wrap:wrap; align-items:center; gap:6px 20px; margin:22px 0 4px; }
    #vdSlidesStep .vd-subrow { margin-top:0; }
    .vd-sub { font:600 14px/1.3 var(--sans); color:#1f242c; margin:0; }
    .vd-caps { display:grid; gap:10px; margin-top:10px; }
    .vd-cap { display:grid; grid-template-columns:22px 76px minmax(0,1fr); gap:10px; align-items:start; }
    /* The grip a row is dragged by to change the play order. */
    .vd-grip { width:22px; height:57px; padding:0; border:0; background:none; color:#9aa5b5; font:600 16px/1 var(--sans); letter-spacing:-2px; cursor:grab; touch-action:none; }
    .vd-grip:hover { color:#4a5566; }
    .vd-caps.sorting { user-select:none; -webkit-user-select:none; cursor:grabbing; }
    .vd-caps.sorting .vd-grip { cursor:grabbing; }
    .vd-cap.sorting { background:#f1f3f6; outline:2px dashed #9aa5b5; outline-offset:4px; border-radius:6px; }
    .vd-cap-p { position:relative; display:block; aspect-ratio:4 / 3; border-radius:6px; overflow:hidden; background:#e6e9ee; }
    .vd-cap-p img { display:block; width:100%; height:100%; object-fit:cover; }
    .vd-cap-p b { position:absolute; left:4px; top:4px; min-width:18px; height:18px; padding:0 5px; box-sizing:border-box; display:flex; align-items:center; justify-content:center; font:600 10.5px/1 var(--sans); letter-spacing:.04em; color:#fff; background:rgba(43,48,56,.92); border-radius:999px; }
    .vd-cap-b { display:grid; grid-template-columns:minmax(0,1fr); gap:6px; }
    .vd-zoom { display:flex; align-items:center; gap:10px; max-width:100%; box-sizing:border-box; font-size:13px; color:#6b7a8f; }
    .vd-zoom input { flex:0 1 180px; width:180px; min-width:0; accent-color:#4a5566; }
    .vd-zoom select { font:inherit; font-size:14px; color:#1f242c; padding:5px 8px; border:1.5px solid #dfe3e8; border-radius:8px; background:#fff; max-width:100%; }
    .vd-zoom output { min-width:44px; font-variant-numeric:tabular-nums; color:#1f242c; }
    .vd-cap textarea { width:100%; box-sizing:border-box; font:inherit; font-size:16px; line-height:1.35; padding:8px 10px; border:1.5px solid #dfe3e8; border-radius:8px; resize:vertical; }
    .vd-caps.no-text textarea { display:none; }
    .vd-row { display:flex; flex-wrap:wrap; align-items:center; gap:6px 22px; }
    .vd-logo { display:inline-flex; align-items:center; gap:6px; font-size:13px; color:#1f242c; white-space:nowrap; cursor:pointer; }
    .vd-logo input { width:auto; max-width:none; accent-color:#4a5566; }
    .vd-caps.no-logo .vd-logo { display:none; }
    .vd-bar { height:8px; border-radius:999px; background:#e6e9ee; overflow:hidden; margin:14px 0 8px; }
    .vd-bar i { display:block; height:100%; width:0; background:#4a5566; transition:width .4s; }
    .vd-up { display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin-top:12px; }
    /* The small buttons (upload, replace, remove): the size and line of the option pills beside them. */
    .vd-mini { font:inherit; font-size:15px; line-height:1.35; padding:7px 16px; border:2px solid var(--line, #dfe3e8); border-radius:999px; background:#fff; color:inherit; white-space:nowrap; cursor:pointer; }
    .vd-mini:hover { border-color:#4a5566; }
    .vd-mini:disabled { opacity:.45; cursor:not-allowed; }
    .sp-help.bad { color:#8f2424; }
    .sp-btn:disabled { opacity:.45; cursor:not-allowed; }
    .sp-field textarea { font-family:inherit; }
    /* The first page: the saved videos. */
    .vl-top { display:flex; align-items:center; gap:14px; margin:0 0 18px; }
    .vl-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(230px, 1fr)); gap:16px; }
    .vl-card { background:var(--card, #fff); border:1px solid var(--line, #dfe3e8); border-radius:14px; overflow:hidden; display:flex; flex-direction:column; }
    .vl-thumb { display:block; aspect-ratio:4 / 3; background:#14181e; }
    .vl-thumb img { display:block; width:100%; height:100%; object-fit:cover; }
    .vl-body { padding:14px 16px 16px; display:flex; flex-direction:column; gap:4px; flex:1; }
    .vl-name { font-family:var(--serif); font-size:22px; font-weight:500; line-height:1.2; margin:0; overflow-wrap:anywhere; }
    .vl-about, .vl-when { font-size:13px; color:#6b7a8f; margin:0; }
    .vl-acts { display:flex; flex-wrap:wrap; gap:8px; margin-top:auto; padding-top:12px; }
    .vl-acts .vd-mini { text-decoration:none; font-size:14px; padding:6px 14px; }
    /* A card with the three dot menu: the menu hangs past the card, so the card does not clip. */
    .vl-card:has(.vl-more) { overflow:visible; position:relative; }
    .vl-card:has(.vl-more) .vl-thumb { border-radius:13px 13px 0 0; overflow:hidden; }
    .vl-card.open { z-index:5; }
    .vl-more { position:absolute; right:8px; bottom:10px; }
    .vl-dots { display:flex; align-items:center; justify-content:center; width:36px; height:36px; border:0; border-radius:50%; background:none; color:#4a5569; cursor:pointer; }
    .vl-dots:hover, .vl-dots[aria-expanded="true"] { background:#eef1f5; }
    .vl-dots svg { fill:currentColor; }
    .vl-menu { position:absolute; right:0; top:calc(100% + 4px); min-width:210px; background:#fff; border:1px solid var(--line, #dfe3e8); border-radius:12px; box-shadow:0 10px 30px rgba(20,24,30,.16); padding:6px; display:flex; flex-direction:column; }
    .vl-menu a, .vl-menu button { font:inherit; font-size:15px; line-height:1.3; text-align:left; text-decoration:none; color:inherit; background:none; border:0; border-radius:8px; padding:9px 12px; cursor:pointer; white-space:nowrap; }
    .vl-menu a:hover, .vl-menu button:hover { background:#eef1f5; }
    .vl-menu .vl-del { color:#8f2424; border-top:1px solid var(--line, #dfe3e8); border-radius:0 0 8px 8px; margin-top:4px; padding-top:11px; }
    [hidden] { display:none !important; }

    ';
}

/**
 * The Caption box's text for a listing (Nikki's own caption for 89 Bunker
 * Loop, 2026-11-27, is the shape):
 *
 *   Presenting <address>, <town>          (a closing: Just Sold: … / Just Leased: …)
 *   Offered at $<price>                   (a sale that is not closed; a rental shows no rate)
 *
 *   the listing's description, its paragraphs kept
 *
 * No hashtags and nobody tagged: hers had none. $remarks '' = no description.
 */
function video_caption(array $l, string $remarks): string {
    $rental = (int)($l['is_rental'] ?? 0) === 1;
    $closed = !empty($l['closed']);
    $where  = implode(', ', array_filter([trim((string)($l['address'] ?? '')), trim((string)($l['city'] ?? ''))], 'strlen'));
    $head   = [($closed ? ($rental ? 'Just Leased: ' : 'Just Sold: ') : 'Presenting ') . $where];
    if (!$closed && !$rental && (float)($l['list_price'] ?? 0) > 0) $head[] = 'Offered at $' . number_format((float)$l['list_price']);
    $body = trim((string)preg_replace("/\n{3,}/", "\n\n", caption_clean($remarks)));
    return caption_clean(caption_units(implode("\n", $head) . ($body !== '' ? "\n\n" . $body : '')));
}

const VIDEO_CLIP_MAX_BYTES = 600 * 1024 * 1024;   // one uploaded clip
const VIDEO_CHUNK_BYTES    = 4 * 1024 * 1024;     // a piece of an upload (PHP's post_max_size here is 8M)
const VIDEO_JOB_DAYS  = 7;

/** This person's video folder (made when missing), or '' when CREATIVES_DIR is not set up: admin-{user id} on the admin side, user-{user id} on the agents' (the person signed in, as the uploads are kept; an admin previewing a portal works in their own). */
function video_root(array $ctx, string $sub = ''): string {
    if (!defined('CREATIVES_DIR')) return '';
    $dir = rtrim(CREATIVES_DIR, '/') . '/video/' . (video_portal() ? 'user-' : 'admin-') . (int)$ctx['user']['id'] . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($dir)) { if (!@mkdir($dir, 02775, true)) return ''; social_open_dirs($dir); }
    return $dir;
}

// ── Saved videos ─────────────────────────────────────────────────────────────
// A video saved for editing later (Nikki, 2026-11-27: "if the price changes on
// a reel I've created, I can open up the editor and all my settings and photos
// are there"). One JSON file per saved video in the person's own folder
// (video/admin-{id}/saved/{id}.json: id, name, saved, data), no table. `data`
// is the FORM as the page holds it (the boxes by name, the photos picked in
// order and what was set on each), written and read back by the page alone
// (snapshot() and restore() in inc/video_body.php); the server only keeps it.
// Nothing in it is trusted: a video is still made from the posted form, through
// video_from_request(). The page saves by itself when Make video is pressed.

const VIDEO_SAVED_MAX = 200;                 // a person's saved videos; the oldest go when there are more
const VIDEO_SAVED_MAX_BYTES = 300 * 1024;    // one saved form

function video_saved_id_ok(string $id): bool { return (bool)preg_match('/^[a-f0-9]{12}$/', $id); }

/**
 * A coordinator works for one account at a time (2026-12-21): of their saved videos, only the ones made for it
 * (`acct`, recorded on every save since that day). Everyone else's videos are all theirs.
 */
function video_saved_mine(array $ctx, array $s): bool {
    if (empty($ctx['coordinator'])) return true;
    $was = (int)($s['acct'] ?? 0);
    return $was === 0 || $was === (int)($ctx['acct']['id'] ?? 0);
}

/** This person's saved videos, newest first: [['id', 'name', 'saved' => unix time, 'kind', 'photos', 'secs', 'thumb'], …]. */
function video_saved_list(array $ctx): array {
    if (($dir = video_root($ctx, 'saved')) === '') return [];
    $out = [];
    foreach (glob($dir . '/*.json') ?: [] as $file) {
        $s = json_decode((string)@file_get_contents($file), true);
        if (!is_array($s) || !video_saved_id_ok((string)($s['id'] ?? ''))) continue;
        if (!video_saved_mine($ctx, $s)) continue;
        // What a card on the first page shows, from what the page saved: the source, the photos picked, the length, the cover's small picture.
        $d = is_array($s['data'] ?? null) ? $s['data'] : [];
        $thumb = is_string($d['thumb'] ?? null) && preg_match('~^(https://|/)[^\s"<>]{1,600}$~', $d['thumb']) ? $d['thumb'] : '';
        $out[] = ['id' => $s['id'], 'name' => (string)($s['name'] ?? 'Video'), 'saved' => (int)($s['saved'] ?? 0),
                  'kind' => (string)(is_array($d['fields'] ?? null) && is_string($d['fields']['kind'] ?? null) ? $d['fields']['kind'] : ''),
                  'photos' => is_array($d['order'] ?? null) ? count($d['order']) : 0,
                  'secs' => is_numeric($d['secs'] ?? null) ? max(0.0, min(600.0, round((float)$d['secs'], 1))) : 0.0,
                  'thumb' => $thumb];
    }
    usort($out, fn($a, $b) => $b['saved'] <=> $a['saved']);
    return $out;
}

/** One saved video: ['id', 'name', 'saved', 'data'], or null. */
function video_saved_read(array $ctx, string $id): ?array {
    if (!video_saved_id_ok($id) || ($dir = video_root($ctx, 'saved')) === '') return null;
    $s = json_decode((string)@file_get_contents("{$dir}/{$id}.json"), true);
    if (is_array($s) && !video_saved_mine($ctx, $s)) return null;
    return is_array($s) && is_array($s['data'] ?? null) ? ['id' => $id, 'name' => (string)($s['name'] ?? 'Video'), 'saved' => (int)($s['saved'] ?? 0), 'data' => $s['data']] : null;
}

/** Save one: over $id when it is this person's, else a new one. Its id, or null. */
function video_saved_write(array $ctx, string $id, string $name, array $data): ?string {
    if (($dir = video_root($ctx, 'saved')) === '') return null;
    if (!video_saved_id_ok($id) || !is_file("{$dir}/{$id}.json")) $id = bin2hex(random_bytes(6));
    $name = mb_substr(trim(preg_replace('/\s+/', ' ', $name)), 0, 80);
    $json = json_encode(['id' => $id, 'name' => $name !== '' ? $name : 'Video', 'saved' => time(), 'acct' => (int)($ctx['acct']['id'] ?? 0), 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false || strlen($json) > VIDEO_SAVED_MAX_BYTES + 1024) return null;
    $tmp = "{$dir}/{$id}.tmp";
    if (file_put_contents($tmp, $json) === false || !rename($tmp, "{$dir}/{$id}.json")) { @unlink($tmp); return null; }
    @chmod("{$dir}/{$id}.json", 0664);
    foreach (array_slice(video_saved_list($ctx), VIDEO_SAVED_MAX) as $old) { @unlink("{$dir}/{$old['id']}.json"); @unlink("{$dir}/{$old['id']}.jpg"); }
    return $id;
}

function video_saved_delete(array $ctx, string $id): bool {
    if (!video_saved_id_ok($id) || ($dir = video_root($ctx, 'saved')) === '') return false;
    @unlink("{$dir}/{$id}.jpg");   // its cover frame, when it has one
    return @unlink("{$dir}/{$id}.json");
}

/**
 * A saved video's COVER FRAME (Nikki, 2026-11-30: a reel's cover on the link
 * in bio page should be "a frame of the finished video"): saved/{id}.jpg, a
 * still of the video as it was last MADE (video_cover_grab()), kept on the
 * admin side only. The file's path, or '' when the video has not been made
 * since then.
 */
function video_saved_cover(array $ctx, string $id): string {
    if (!video_saved_id_ok($id) || ($dir = video_root($ctx, 'saved')) === '') return '';
    return is_file("{$dir}/{$id}.jpg") ? "{$dir}/{$id}.jpg" : '';
}

/**
 * Tie a video being made to the saved video it is (the page saves right
 * after it starts the job, and sends the job's id with that save): the job's
 * folder gets saved.txt, which the worker reads when it finishes, to keep
 * the cover frame. A video that finished first gets its cover here. Both the
 * job and the saved video must be this person's.
 */
function video_job_bind(array $ctx, string $job, string $saved): void {
    if (!video_saved_id_ok($saved) || ($dir = video_job_dir($ctx, $job)) === '' || ($sd = video_root($ctx, 'saved')) === '' || !is_file("{$sd}/{$saved}.json")) return;
    @file_put_contents("{$dir}/saved.txt", $saved);
    $s = json_decode((string)@file_get_contents("{$dir}/status.json"), true);
    $v = json_decode((string)@file_get_contents("{$dir}/job.json"), true);
    if (is_array($s) && ($s['state'] ?? '') === 'done' && is_array($v) && is_file("{$dir}/out.mp4")) video_cover_grab("{$dir}/out.mp4", $v, "{$sd}/{$saved}.jpg");
}

// ── Uploaded clips ───────────────────────────────────────────────────────────
// Kept in the account's CONTENT LIBRARY since 2026-12-22 (inc/library.php:
// library/{owner}/video/{id}.clip + {id}.json), read by everyone who works as
// the account and by a team's members, and no longer removed after 30 days:
// a clip stays until someone removes it. One account keeps up to
// LIB_VIDEO_QUOTA of video.

/** A clip's id is 16 hex characters, nothing else. */
function video_clip_id_ok(string $id): bool { return (bool)preg_match('/^[a-f0-9]{16}$/', $id); }

/** One uploaded clip, from any library this person reads: ['id', 'file', 'name', 'duration', 'w', 'h', 'audio', 'hdr', 'bytes', 'at'], or null. */
function video_clip(array $ctx, string $id): ?array {
    if (!video_clip_id_ok($id) || !($at = lib_find($ctx, 'video', $id, '.clip'))) return null;
    $file = "{$at[1]}/{$id}.clip";
    $meta = lib_meta($at[1], $id);
    if (!$meta) return null;
    return ['id' => $id, 'file' => $file, 'bytes' => (int)filesize($file), 'at' => (int)($meta['at'] ?? filemtime($file))] + $meta;
}

/** Every clip in the libraries this person reads, newest first; uploads abandoned part way are removed on the way. */
function video_clips(array $ctx): array {
    $out = [];
    foreach (lib_dirs($ctx, 'video') as $dir) {
        foreach (glob($dir . '/*.clip') ?: [] as $f) {
            $id = basename($f, '.clip');
            if ($c = video_clip($ctx, $id)) $out[$id] = $c;
        }
        foreach (glob($dir . '/*.part') ?: [] as $p) if (filemtime($p) < time() - 86400) @unlink($p);
    }
    uasort($out, fn($a, $b) => $b['at'] <=> $a['at']);
    return $out;
}

function video_clip_delete(array $ctx, string $id): void {
    if (video_clip_id_ok($id)) lib_remove($ctx, 'video', $id);
}

/**
 * One piece of an upload appended to <id>.part; the piece must begin where
 * the file ends, so a repeated or lost piece is refused, not written twice.
 * On the last piece the file is checked with ffprobe and kept, or thrown
 * away. ['ok' => true, 'done' => bool, 'clip' => {...} on the last] or
 * ['error' => sentence].
 */
function video_clip_chunk(array $ctx, string $id, int $offset, bool $last, string $name, string $bytes): array {
    $owner = lib_owner($ctx);
    if (!video_clip_id_ok($id) || ($dir = lib_dir($owner, 'video', true)) === '') return ['error' => 'The upload could not start. Reload the page and try again.'];
    $part = "{$dir}/{$id}.part";
    $have = is_file($part) ? (int)filesize($part) : 0;
    if ($offset !== $have) return ['error' => 'The upload lost its place. Please choose the file again.'];
    if ($have + strlen($bytes) > VIDEO_CLIP_MAX_BYTES) { @unlink($part); return ['error' => 'That file is over ' . (int)(VIDEO_CLIP_MAX_BYTES / 1048576) . ' MB. Trim it on your phone or computer first.']; }
    if ($have === 0 && lib_video_bytes($owner) + strlen($bytes) > LIB_VIDEO_QUOTA) return ['error' => 'Your Content Library is holding ' . (int)(LIB_VIDEO_QUOTA / 1073741824) . ' GB of video, which is all it keeps. Remove a clip you no longer need, then upload this one.'];
    if (strlen($bytes) > VIDEO_CHUNK_BYTES + 1024 || file_put_contents($part, $bytes, FILE_APPEND | LOCK_EX) === false) return ['error' => 'A piece of the upload could not be saved. Please try again.'];
    if (!$last) return ['ok' => true, 'done' => false];
    $p = video_probe($part);
    if (!$p) { @unlink($part); return ['error' => 'That file is not a video this tool can read. MP4 and MOV from a phone or camera work.']; }
    if ($p['duration'] < VIDEO_CLIP_MIN_SECONDS) { @unlink($part); return ['error' => 'That clip is under ' . VIDEO_CLIP_MIN_SECONDS . ' seconds: too short to make a video from.']; }
    rename($part, "{$dir}/{$id}.clip"); @chmod("{$dir}/{$id}.clip", 0664);
    lib_meta_save($dir, $id, $p + ['name' => lib_name($name, 'Clip'), 'by' => (int)($ctx['user']['id'] ?? 0), 'at' => time()]);
    return ['ok' => true, 'done' => true, 'clip' => video_clip_public(video_clip($ctx, $id))];
}

/** What the page is told about a clip (never its path). */
function video_clip_public(array $c): array {
    return ['id' => $c['id'], 'name' => $c['name'], 'duration' => $c['duration'], 'w' => $c['w'], 'h' => $c['h'], 'audio' => $c['audio'],
            'text' => $c['name'] . '  ·  ' . video_seconds_text((float)$c['duration']) . '  ·  ' . $c['w'] . ' × ' . $c['h'] . '  ·  ' . video_bytes_text((int)$c['bytes'])];
}

// ── Team logos (the quick version, Nikki 2026-11-26) ─────────────────────────
//
// A team (the site's list, mk_site_teams(): Weber Boxer Group, Coates Horn
// Team) can stand in Presented by, with its logo where a headshot goes. The
// logo is uploaded on the Video page and kept, one a team, in
// CREATIVES_DIR/video/team-logos/{key}.{ext} beside {key}.json
// ({ext, dark}). `dark` is said by the person uploading, never worked out
// from the picture: a dark logo is shown in white on the card. This store is
// a stopgap for a Teams screen that would hold a team's logo once for every
// template; move it there when that is built.

const VIDEO_LOGO_TYPES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];
const VIDEO_LOGO_MAX_BYTES = 2 * 1048576;

function video_team(string $key): ?array {
    foreach (mk_site_teams() as $t) if ($t['key'] === $key) return $t;
    return null;
}

function video_team_logo_dir(bool $make = false): string {
    if (!defined('CREATIVES_DIR')) return '';
    $dir = rtrim(CREATIVES_DIR, '/') . '/video/team-logos';
    if (!is_dir($dir) && (!$make || !@mkdir($dir, 02775, true))) return '';
    return $dir;
}

/** A team's logo: ['file', 'ext', 'dark', 'v' (changes when the file does)], or null. */
function video_team_logo(string $key): ?array {
    if (!video_team($key) || ($dir = video_team_logo_dir()) === '') return null;
    $m = is_readable("{$dir}/{$key}.json") ? json_decode((string)file_get_contents("{$dir}/{$key}.json"), true) : null;
    $ext = is_array($m) ? (string)($m['ext'] ?? '') : '';
    if (!isset(VIDEO_LOGO_TYPES[$ext]) || !is_file("{$dir}/{$key}.{$ext}")) return null;
    return ['file' => "{$dir}/{$key}.{$ext}", 'ext' => $ext, 'dark' => !empty($m['dark']), 'v' => (int)filemtime("{$dir}/{$key}.{$ext}")];
}

/** Keep an uploaded logo ($_FILES entry) for a team. ['ok' => true] or ['error' => sentence]. */
function video_team_logo_store(string $key, array $up, bool $dark): array {
    if (!video_team($key)) return ['error' => 'Choose a team first.'];
    if (($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($up['tmp_name'] ?? ''))) {
        return ['error' => in_array($up['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'That file is too large: a logo can be up to 2 MB.' : 'The logo did not arrive. Please try again.'];
    }
    if ((int)$up['size'] > VIDEO_LOGO_MAX_BYTES) return ['error' => 'That file is too large: a logo can be up to 2 MB.'];
    $tmp = (string)$up['tmp_name'];
    $info = @getimagesize($tmp);
    $ext = $info ? ([IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? '') : '';
    if ($ext === '') {
        // An SVG: text that opens as an svg and carries nothing that runs.
        $text = (string)file_get_contents($tmp);
        if (preg_match('/<svg[\s>]/i', substr($text, 0, 4000)) && !preg_match('/<script|\bon[a-z]+\s*=|javascript:|<foreignObject|<iframe/i', $text)) $ext = 'svg';
    }
    if ($ext === '') return ['error' => 'That file is not a logo this tool can use. PNG, JPG and SVG work.'];
    if (($dir = video_team_logo_dir(true)) === '') return ['error' => 'The logo could not be saved. Please try again.'];
    video_team_logo_remove($key);
    if (!move_uploaded_file($tmp, "{$dir}/{$key}.{$ext}")) return ['error' => 'The logo could not be saved. Please try again.'];
    @chmod("{$dir}/{$key}.{$ext}", 0664);
    file_put_contents("{$dir}/{$key}.json", json_encode(['ext' => $ext, 'dark' => $dark])); @chmod("{$dir}/{$key}.json", 0664);
    return ['ok' => true];
}

function video_team_logo_remove(string $key): void {
    if (!video_team($key) || ($dir = video_team_logo_dir()) === '') return;
    foreach (array_keys(VIDEO_LOGO_TYPES) as $ext) @unlink("{$dir}/{$key}.{$ext}");
    @unlink("{$dir}/{$key}.json");
}

/**
 * Who a listing is presented by, as the form's two dropdowns take it:
 * ['t:{team key}' | '{agent id}' | '0', same]. A team the listing names
 * stands alone; otherwise our brokers it names, in the order named, two at
 * most. (By name, as ads_agent_for_listing(): plan_listings() has already
 * cut the agent words down to our own side.)
 */
function video_listing_presenters(array $l, array $agents): array {
    $words = strtolower((string)($l['agent'] ?? ''));
    if ($words === '') return ['0', '0'];
    foreach (mk_site_teams() as $t) if (str_contains($words, strtolower($t['name']))) return ['t:' . $t['key'], '0'];
    $found = [];
    foreach ($agents as $a) { $at = strpos($words, strtolower($a['name'])); if ($at !== false) $found[(int)$a['id']] = $at; }
    asort($found);
    $ids = array_map('strval', array_slice(array_keys($found), 0, 2));
    return [$ids[0] ?? '0', $ids[1] ?? '0'];
}

/** "0:42". */
function video_seconds_text(float $s): string { $s = (int)round($s); return intdiv($s, 60) . ':' . str_pad((string)($s % 60), 2, '0', STR_PAD_LEFT); }

// ── The form ─────────────────────────────────────────────────────────────────

/**
 * The form → the normalised video (inc/video_render.php), or a sentence
 * saying what is missing. Every posted value is checked: the listing is one
 * in the feed, each photo one the site listed for it or one of this
 * person's uploads (plan_photo()), the clip one of this person's, the broker
 * one on the approved roster.
 */
function video_from_request(mysqli $conn, array $ctx, array $in): array|string {
    // The form's three sources (Nikki, 2026-11-26): listing (a listing's photos), mine (My Photos: the person's uploads
    // and the stock library, no listing needed) and clip. The first two are both the `photos` kind of video.
    $src = (string)($in['kind'] ?? 'listing');
    $kind = $src === 'clip' ? 'clip' : 'photos';
    $mine = $src === 'mine';
    $listing = video_listing($conn, $ctx, (string)($in['listing'] ?? ''));
    $one = fn(string $k, int $max) => mb_substr(trim(preg_replace('/\s+/', ' ', (string)($in[$k] ?? ''))), 0, $max);

    $v = ['kind' => $kind, 'photos' => [], 'clip' => null];
    if ($kind === 'photos') {
        if (!$mine && !$listing) return 'Choose a listing to see the video.';
        // My Photos borrowing its listing's photos: a saved video opened in a later session asks the site for them again.
        if ($mine && $listing && empty($_SESSION['social_photos'][$listing['id']])) plan_listing_tiles($listing);
        // captions[] and zooms[] run beside photos[]: each photo's own text (three rows at most, blank for none), its own zoom (100 to 200) and whether it shows the logo (1 or 0).
        $ids = array_values(array_map('strval', (array)($in['photos'] ?? [])));
        $texts = array_values(array_map('strval', (array)($in['captions'] ?? [])));
        $zooms = array_values((array)($in['zooms'] ?? []));
        $logos = array_values((array)($in['logos'] ?? []));
        $moves = array_values((array)($in['moves'] ?? []));   // each photo's own movement (video_moves()), '' = the video's
        // focus_x[] and focus_y[] run beside them too: where the photo sits in the frame, 0 to 100 each way, 50 = centered (video_photo_focus()).
        $fxs = array_values((array)($in['focus_x'] ?? [])); $fys = array_values((array)($in['focus_y'] ?? []));
        $v['captions'] = []; $v['zooms'] = []; $v['logos'] = []; $v['focus'] = []; $v['moves'] = [];
        foreach ($ids as $n => $id) {
            if ($id === '' || count($v['photos']) >= VIDEO_MAX_PHOTOS) continue;
            // My Photos takes an upload of this person's or a stock photo and nothing else; a listing may be chosen there only to fill the text in.
            // Since 2026-12-16 also a photo of the listing chosen there (the chooser's Listing Photos tab): one the site listed for it.
            if ($mine && !(str_starts_with($id, 'upload:') ? social_upload_file($ctx, substr($id, 7)) : (str_starts_with($id, 'stock:') ? social_stock_file(substr($id, 6)) : ($listing && in_array($id, (array)($_SESSION['social_photos'][$listing['id']] ?? []), true))))) continue;
            [$url, $file] = plan_photo($ctx, $id, $listing);
            // A board photo has no file here: the preview takes the site's 1600 copy, the export its 2048 (the board's own file).
            $v['photos'][] = [$url, $file, $file ? '' : str_replace('&w=1600', '&w=2048', $url)];
            $rows = array_slice(array_values(array_filter(array_map(fn($r) => trim(preg_replace('/\s+/', ' ', $r)), explode("\n", str_replace("\r", '', $texts[$n] ?? ''))), 'strlen')), 0, 3);
            $v['captions'][] = mb_substr(implode("\n", $rows), 0, 140);
            $v['zooms'][] = max(1.0, min(2.0, round((float)($zooms[$n] ?? 100) / 100, 2)));
            $v['logos'][] = !empty($logos[$n]);
            $v['moves'][] = is_string($moves[$n] ?? null) && isset(video_moves()[$moves[$n]]) ? $moves[$n] : '';
            $v['focus'][] = [max(0.0, min(1.0, round((float)($fxs[$n] ?? 50) / 100, 4))), max(0.0, min(1.0, round((float)($fys[$n] ?? 50) / 100, 4)))];
        }
        if (!$v['photos']) return 'Pick at least one photo. Click the photos in the order they should play.';
        $hold = (string)($in['hold'] ?? '3');
        $v['hold'] = isset(video_holds()[$hold]) ? (float)$hold : 3.0;
        $ch = (string)($in['cover_hold'] ?? '');
        $v['cover_hold'] = isset(video_card_holds()[$ch]) ? (float)$ch : VIDEO_COVER_SECONDS;
        $v['motion'] = isset(video_motions()[(string)($in['motion'] ?? '')]) ? (string)$in['motion'] : 'mix';
    } else {
        $c = video_clip($ctx, (string)($in['clip'] ?? ''));
        if (!$c) return 'Upload a video clip, or choose one you uploaded before.';
        $start = max(0.0, min((float)$c['duration'] - VIDEO_CLIP_MIN_SECONDS, round((float)($in['clip_start'] ?? 0), 1)));
        $room = (float)$c['duration'] - $start - 0.2;   // never ask for frames the file does not have
        $len = max(VIDEO_CLIP_MIN_SECONDS, min(VIDEO_CLIP_MAX_SECONDS, $room, round((float)($in['clip_length'] ?? 15), 1)));
        if ($len > $room) return 'That clip is too short from that starting point. Start it earlier.';
        $v['clip'] = ['id' => $c['id'], 'file' => $c['file'], 'start' => $start, 'length' => $len, 'fit' => ($in['clip_fit'] ?? 'fill') === 'blur' ? 'blur' : 'fill',
                      'audio' => !empty($c['audio']), 'mute' => !empty($in['clip_mute']), 'hdr' => !empty($c['hdr']), 'w' => (int)$c['w'], 'h' => (int)$c['h']];
    }

    $v['label'] = ($in['label'] ?? '') === '__custom' ? $one('label_custom', 28) : $one('label', 28);   // Badge > Custom: the text typed beside it
    $v['headline'] = mb_substr(trim(implode("\n", array_slice(array_map('trim', explode("\n", str_replace("\r", '', (string)($in['headline'] ?? '')))), 0, 2))), 0, 70);
    $v['lines'] = [$one('line1', 60), $one('line2', 60), $one('line3', 60)];
    // The cover text is on the cover alone, or kept for the whole video: one tick on the form, beside the photos' own text
    // boxes (which it hides) or, for a clip, in the clip's section.
    $v['words_show'] = !empty($in[$kind === 'clip' ? 'words_all_clip' : 'words_all']) ? 'all' : 'open';
    foreach (['logo_kind', 'mark', 'badge', 'badge_color'] as $k) $v[$k] = (string)($in[$k] ?? '');
    $v = array_merge($v, video_look($v));
    // The logo's size, nudge and shadow: the picture templates' sliders (the size a percentage, 130 to start).
    $v['logo_scale'] = round((int)($in['logo_scale'] ?? 130) / 100, 2);
    $v['logo_dx'] = (int)($in['logo_dx'] ?? 0); $v['logo_dy'] = (int)($in['logo_dy'] ?? 0); $v['logo_shadow'] = (int)($in['logo_shadow'] ?? 0);

    // The closing card. Everything on it is what the form holds (Nikki,
    // 2026-11-26: "make the contact details editable, as well as the choice
    // for headshot or no headshot"): the page fills the boxes from the listing
    // and the broker picked, and a cleared box leaves that part off, so a card
    // can be left bare for Instagram's own stickers. The broker picked only
    // supplies the headshot here.
    $v['end'] = !empty($in['end']);
    $eh = (string)($in['end_hold'] ?? '');
    $v['end_hold'] = isset(video_card_holds()[$eh]) ? (float)$eh : VIDEO_END_SECONDS;
    $v['end_address'] = '';
    $v['end_site'] = '';
    $v['end_extra'] = '';
    // A ghosted photo behind the closing card (Nikki, 2026-11-27): one of the video's own photos, by its place (the form's end_bg, 1 = the cover), or none.
    $bg = (int)($in['end_bg'] ?? 0);
    $v['end_bg'] = ($v['end'] && $kind === 'photos' && $bg >= 1 && isset($v['photos'][$bg - 1])) ? $bg - 1 : null;
    $v['agent'] = null;
    $v['agent2'] = null;
    // A headshot on the opening (inc/presenters.php, 2026-12-07): the agents' side.
    if (video_portal() && ($face = mhp_face_from_request($conn, $ctx, $in, 'tl'))) $v['face'] = $face;
    if ($v['end']) {
        $v['end_address'] = mb_substr(trim(implode("\n", array_slice(array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', (string)($in['end_address'] ?? '')))), 'strlen')), 0, 2))), 0, 90);
        $v['end_site'] = $one('end_site', 40);
        $v['end_extra'] = $one('end_extra', 50);
        // Up to two presenters (Nikki, 2026-11-26: "the option for 2 agents ... Jackson Horn and Kim Coates"). Each is a
        // broker on the roster or a team ('t:{key}'); the choice supplies only the picture (a square headshot, or the
        // team's logo), the name and phone are what the boxes hold.
        $shots = !empty($in['end_headshot']);
        $who = function (string $pick, string $name, string $phone) use ($conn, $ctx, $shots): ?array {
            $by = ['name' => $name, 'phone' => $phone, 'headshot_url' => '', 'headshot_file' => null, 'logo' => false, 'dark' => false];
            if ($shots && str_starts_with($pick, 't:')) {
                $key = substr($pick, 2);
                $may = in_array($key, array_column(video_teams($conn, $ctx), 'key'), true);
                if ($may && ($lg = video_team_logo($key))) $by = ['headshot_url' => video_url($ctx, 'video_team_logo.php', ['team' => $key, 'v' => $lg['v']]), 'headshot_file' => $lg['file'], 'logo' => true, 'dark' => $lg['dark']] + $by;
            } elseif ($shots && ($a = video_agents($conn, $ctx)[(int)$pick] ?? null)) {
                $u = $a['face_url'] !== '' ? $a['face_url'] : $a['headshot_url'];
                $f = $u !== '' ? mk_photo_file($u) : '';
                $by['headshot_url'] = $u;
                $by['headshot_file'] = ($f !== '' && is_file($f)) ? (realpath($f) ?: $f) : null;
            }
            return ($by['name'] !== '' || $by['phone'] !== '' || $by['headshot_url'] !== '') ? $by : null;
        };
        $both = array_values(array_filter([$who((string)($in['agent'] ?? '0'), $one('end_name', 50), $one('end_phone', 40)),
                                           $who((string)($in['agent2'] ?? '0'), $one('end_name2', 50), $one('end_phone2', 40))]));
        $v['agent'] = $both[0] ?? null;
        $v['agent2'] = $both[1] ?? null;
        // The person's own logo on the closing card, beside the Mont Haus logo (inc/own_logo.php, 2026-12-07): the agents' side.
        if (video_portal() && ($own = ownlogo_from_request($ctx, $in, 'bc'))) $v['own_logo'] = $own;
    }
    $v['name'] = 'MH_' . ($listing && trim((string)$listing['address']) !== '' ? ads_slug((string)$listing['address']) : ($kind === 'clip' ? 'clip' : ($mine ? 'photos' : 'listing'))) . '_video';
    return $v;
}

// ── A saved video as a post ──────────────────────────────────────────────────

/**
 * A saved listing video as the Property Post + Set form (inc/plan_body.php)
 * would post it, so "Create Post version" opens template_property.php with
 * the video's listing, photos and cover filled in and everything still to
 * edit (Nikki, 2026-11-28: "it just opens the template_property.php with the
 * listing, photo choices, and cover design pre-filled"). Returns ['form' =>
 * the fields restoreSaved() reads, 'caption' => the caption saved with the
 * video ('' = the listing's Suggested Caption)], or null for a video with no
 * listing or no photos (My Photos, a clip). Nothing here is trusted later:
 * the form is posted through plan_post_from_request() like any other.
 *
 * What carries: the photos in order as a post set (the video's limit and the
 * set's are both ten), each photo's zoom and position, the cover's badge,
 * headline and first two texts, the logo with its size, nudge and shadow,
 * the watermark, and a photo's logo tick (ticked = the logo, not = none, so
 * only the cover has anything on it unless she ticked more). What does not:
 * the photos' own text, the third text (a Centered cover holds two), the
 * badge's color, the motion and the closing card.
 */
function video_property_form(array $saved): ?array {
    $d = is_array($saved['data'] ?? null) ? $saved['data'] : [];
    $f = array_filter(is_array($d['fields'] ?? null) ? $d['fields'] : [], 'is_scalar');
    $s = fn(string $k, string $def = '') => trim((string)($f[$k] ?? $def));
    if ($s('kind', 'listing') !== 'listing' || $s('listing') === '') return null;
    $order = array_slice(array_values(array_filter(is_array($d['order'] ?? null) ? $d['order'] : [], fn($x) => is_string($x) && $x !== '')), 0, PLAN_MAX_FRAMES);
    if (!$order) return null;
    $map = fn(string $k) => is_array($d[$k] ?? null) ? $d[$k] : [];
    $zooms = $map('zooms'); $focus = $map('focus'); $logos = $map('logos');
    $caps = !empty($f['words_all']) ? [] : $map('caps');   // each photo's own text goes with it (a set photo carries text since 2026-12-13); none when the opening text ran the whole video
    $kind = in_array($s('logo_kind', 'full'), ['full', 'mark', 'none'], true) ? $s('logo_kind', 'full') : 'full';
    $ticked = fn(string $id, int $n): bool => array_key_exists($id, $logos) ? !empty($logos[$id]) : $n === 0;   // as the video page reads a tick nobody set: on for the cover
    $zoom = fn(string $id) => max(1.0, min(3.0, round((is_numeric($zooms[$id] ?? null) ? (float)$zooms[$id] : 100) / 100, 2)));
    $at = function (string $id) use ($focus): array {
        $p = is_array($focus[$id] ?? null) ? array_values($focus[$id]) : [];
        return [max(0, min(100, (int)round(is_numeric($p[0] ?? null) ? (float)$p[0] : 50))), max(0, min(100, (int)round(is_numeric($p[1] ?? null) ? (float)$p[1] : 50)))];
    };
    $label = $s('label') === '__custom' ? $s('label_custom') : $s('label');
    $form = [
        'kind' => 'property', 'listing' => $s('listing'), 'variant' => 'featured', 'size' => 'post', 'set' => '1',
        'layout' => 'center', 'theme' => 'dark',
        'headline' => str_replace("\r", '', (string)($f['headline'] ?? '')),
        'line_text' => [$s('line1'), $s('line2'), $s('line3'), ''], 'line_style' => ['town', 'price', 'details', 'note'],
        'label' => $label === '' ? '__none' : (in_array($label, plan_labels(), true) ? $label : '__custom'), 'label_custom' => $label,
        'badge' => in_array($s('badge'), ['left', 'right'], true) ? $s('badge') : 'body',
        'badge_color' => isset(social_badge_colors()[$s('badge_color')]) ? $s('badge_color') : 'slate',
        'logo_kind' => ($kind === 'none' || !$ticked($order[0], 0)) ? 'none' : $kind, 'logo' => 'center', 'logo_color' => 'auto',
        'logo_scale' => (string)max(50, min(200, (int)$s('logo_scale', '130'))), 'logo_dx' => (string)(int)$s('logo_dx', '0'),
        'logo_dy' => (string)(int)$s('logo_dy', '0'), 'logo_shadow' => (string)max(0, min(100, (int)$s('logo_shadow', '0'))),
        'text_shadow' => '35', 'mark' => isset(social_marks()[$s('mark')]) ? $s('mark') : 'none',
        'photo' => $order[0], 'frame' => '0', 'frames' => $order, 'frame_logo' => [], 'frame_zoom' => [], 'frame_fx' => [], 'frame_fy' => [], 'frame_text' => [],
    ];
    foreach ($order as $n => $id) {
        [$x, $y] = $at($id);
        $form['frame_logo'][] = ($n > 0 && $kind !== 'none' && $ticked($id, $n)) ? $kind : 'none';
        $form['frame_text'][] = ($n > 0 && is_string($caps[$id] ?? null)) ? mb_substr(trim(str_replace("\r", '', $caps[$id])), 0, PLAN_FRAME_TEXT_MAX) : '';
        $form['frame_zoom'][] = (string)$zoom($id); $form['frame_fx'][] = (string)$x; $form['frame_fy'][] = (string)$y;
    }
    [$form['cover_zoom'], $form['cover_fx'], $form['cover_fy']] = [$form['frame_zoom'][0], $form['frame_fx'][0], $form['frame_fy'][0]];
    return ['form' => $form, 'caption' => trim(str_replace("\r", '', (string)($f['caption'] ?? '')))];
}

// ── The job ──────────────────────────────────────────────────────────────────

function video_job_id_ok(string $id): bool { return (bool)preg_match('/^\d{8}-\d{6}-[a-f0-9]{6}$/', $id); }

/** A job's folder, or '' when it is not this person's or does not exist. */
function video_job_dir(array $ctx, string $id): string {
    if (!video_job_id_ok($id) || ($root = video_root($ctx, 'jobs')) === '') return '';
    return is_dir("{$root}/{$id}") ? "{$root}/{$id}" : '';
}

/** Write a job's status so a reader never sees half a file. */
function video_status_write(string $dir, array $status): void {
    $tmp = "{$dir}/status.json." . getmypid();
    if (file_put_contents($tmp, json_encode($status + ['updated' => time()])) !== false) { @chmod($tmp, 0664); rename($tmp, "{$dir}/status.json"); }
}

/**
 * Start a video in the background: the folder, job.json, and the worker,
 * detached from this request. The job's id, or null. Jobs older than
 * VIDEO_JOB_DAYS are removed first.
 */
function video_job_start(array $ctx, array $v): ?string {
    if (($root = video_root($ctx, 'jobs')) === '') return null;
    foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $old) {
        if (!video_job_id_ok(basename($old)) || filemtime($old) > time() - VIDEO_JOB_DAYS * 86400) continue;
        foreach (glob($old . '/{,.}*', GLOB_BRACE) ?: [] as $f) if (is_file($f)) @unlink($f);
        video_tidy($old); @rmdir($old);
    }
    $id = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $dir = "{$root}/{$id}";
    if (!@mkdir($dir, 02775)) return null;
    @chmod($dir, 02775);
    if (file_put_contents("{$dir}/job.json", json_encode($v, JSON_UNESCAPED_SLASHES)) === false) return null;
    video_status_write($dir, ['state' => 'queued', 'step' => 'Starting', 'pct' => 0, 'pid' => 0]);
    $worker = realpath(__DIR__ . '/../cron/video_job.php');
    // setsid: the worker and everything it starts (ffmpeg, Chromium) are one session, which video_job_stop() ends as a whole.
    exec('nohup /usr/bin/setsid /usr/bin/php ' . escapeshellarg((string)$worker) . ' ' . escapeshellarg($dir) . ' > ' . escapeshellarg("{$dir}/job.log") . ' 2>&1 &');
    return $id;
}

/**
 * Stop a video that is being made (Nikki, 2026-11-27: "if I click Make the
 * Video and then realise I've forgotten something, I need to be able to say
 * Stop"). The worker and what it started are ended, its working files
 * removed, and the job reads 'stopped'. Nothing on the page is touched: the
 * form is as the person left it. True when the job is no longer running
 * (stopped now, or already over).
 */
function video_job_stop(array $ctx, string $id): bool {
    if (($dir = video_job_dir($ctx, $id)) === '') return false;
    $s = json_decode((string)@file_get_contents("{$dir}/status.json"), true);
    if (!is_array($s)) return false;
    if (!in_array((string)($s['state'] ?? ''), ['queued', 'running'], true)) return true;
    $pid = (int)($s['pid'] ?? 0);
    // Only ever a process that is this job's own worker: its command line names the worker and this folder.
    $cmd = $pid > 1 ? str_replace("\0", ' ', (string)@file_get_contents("/proc/{$pid}/cmdline")) : '';
    if ($cmd !== '' && str_contains($cmd, 'video_job.php') && str_contains($cmd, $dir)) {
        $own = function_exists('posix_getsid') && posix_getsid($pid) === $pid;   // started with setsid: the whole session is this video
        foreach (['TERM', 'KILL'] as $n => $sig) {
            if ($own) exec('/usr/bin/pkill -' . $sig . ' -s ' . $pid . ' 2>/dev/null');
            else exec('/usr/bin/pkill -' . $sig . ' -P ' . $pid . ' 2>/dev/null; /bin/kill -' . $sig . ' ' . $pid . ' 2>/dev/null');
            for ($k = 0; $k < 10 && is_dir("/proc/{$pid}"); $k++) usleep(100000);
            if (!is_dir("/proc/{$pid}")) break;
        }
    }
    video_tidy($dir);
    video_status_write($dir, ['state' => 'stopped', 'step' => 'Stopped', 'pct' => 0, 'pid' => 0]);
    return true;
}

/**
 * Where a job stands, for the page: ['state' => queued|running|stopped|done|failed,
 * 'step', 'pct', and when done 'name', 'size', 'seconds'; when failed
 * 'error']. A worker that is gone without finishing (the box ran out of
 * memory, Apache restarted) reads as failed. Null when there is no such job.
 */
function video_job_status(array $ctx, string $id): ?array {
    if (($dir = video_job_dir($ctx, $id)) === '') return null;
    $s = json_decode((string)@file_get_contents("{$dir}/status.json"), true);
    if (!is_array($s)) return null;
    $state = (string)($s['state'] ?? 'queued');
    if (in_array($state, ['queued', 'running'], true)) {
        $pid = (int)($s['pid'] ?? 0);
        $gone = $pid > 0 ? !is_dir('/proc/' . $pid) : (time() - (int)($s['updated'] ?? 0) > 30);   // no pid yet: the worker never started
        if ($gone) {
            clearstatcache();
            $s2 = json_decode((string)@file_get_contents("{$dir}/status.json"), true);   // it may have finished between the two looks
            if (is_array($s2) && in_array((string)($s2['state'] ?? ''), ['done', 'failed'], true)) $s = $s2;
            else $s = ['state' => 'failed', 'error' => 'The video stopped before it was finished (the server was busy). Please try again in a minute.'];
            $state = $s['state'];
        }
    }
    $out = ['state' => $state, 'step' => (string)($s['step'] ?? ''), 'pct' => (int)($s['pct'] ?? 0)];
    if ($state === 'failed') $out['error'] = (string)($s['error'] ?? 'The video could not be made. Please try again in a minute.');
    if ($state === 'done' && is_file("{$dir}/out.mp4")) {
        $out += ['name' => (string)($s['name'] ?? 'MH_video') . '.mp4', 'size' => video_bytes_text((int)filesize("{$dir}/out.mp4")), 'seconds' => (float)($s['seconds'] ?? 0), 'took' => (int)($s['took'] ?? 0)];
    }
    return $out;
}

/**
 * A file sent with byte ranges honoured, which a <video> needs to seek (and
 * Safari needs to play at all). $download = a file name → sent as a download.
 */
function video_send_file(string $path, string $mime, ?string $download = null): never {
    $size = (int)filesize($path); $from = 0; $to = $size - 1;
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . $mime);
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');
    if ($download !== null) header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $download) . '"');
    if (preg_match('/^bytes=(\d*)-(\d*)$/', (string)($_SERVER['HTTP_RANGE'] ?? ''), $m) && ($m[1] !== '' || $m[2] !== '')) {
        if ($m[1] === '') { $from = max(0, $size - (int)$m[2]); } else { $from = (int)$m[1]; if ($m[2] !== '') $to = min($to, (int)$m[2]); }
        if ($from > $to || $from >= $size) { http_response_code(416); header("Content-Range: bytes */{$size}"); exit; }
        http_response_code(206);
        header("Content-Range: bytes {$from}-{$to}/{$size}");
    }
    header('Content-Length: ' . ($to - $from + 1));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;
    session_write_close();   // a long download must not hold the session: the page keeps asking for progress
    set_time_limit(0);
    $fh = fopen($path, 'rb'); fseek($fh, $from); $left = $to - $from + 1;
    while ($left > 0 && !feof($fh) && !connection_aborted()) { $buf = fread($fh, (int)min(1048576, $left)); if ($buf === false) break; echo $buf; flush(); $left -= strlen($buf); }
    fclose($fh);
    exit;
}
