<?php
/**
 * api/library.php — the Content Library for MH Send (Nikki, 2026-12-22: the
 * library "should be available on MH Send for emails and blogs"; inc/library.php).
 * MH Send's editor (Client Emails and Blog, one editor) lists a person's
 * library photos on its Upload tab, copies the one chosen into its own image
 * store, and sends every photo uploaded there to the library too.
 *
 * Whose library: the PERSON signed in to MH Send, as marketing knows them:
 *   ?key=<their web address>   an agent: their account's library and each
 *                              team's they are in (marketing_intakes.slug)
 *   ?admin=<their email>       an admin (users.role admin or super_admin),
 *                              sent with the key and read first: their own
 *                              library, as on the admin side here; an admin
 *                              whose login is linked to an account has that
 *                              account's, as on their portal
 * A coordinator working as a broker in MH Send is that broker there, so the
 * broker's key arrives and the broker's library is read.
 *
 *   GET  …&list=1                    → { libraries: [ { owner, name, photos: [ { id, name, at } ],
 *                                         logos: [ { id, name, ext } ] } ] }, the person's own first
 *   GET  …&photo=<id>&w=400|2000|print → the JPEG (400 = thumbnail, print = the 3300 px copy)
 *   GET  …&logo=<id>                 → the logo file
 *   POST …&add=photo, multipart `photo` (+ `name`, `to`=<owner>) → { id, owner }
 *
 * NO sign-in and NO allowlist, like api/roster.php. Access is the shared
 * secret MH Send already holds:
 *
 *   Authorization: Bearer <SEND_ROSTER_TOKEN>        (constant in inc/db.php)
 *
 * Header only, never ?token=. An undefined or short token refuses everything
 * (fail closed). inc/social.php is deliberately not loaded: it opens a
 * session, and this is not a signed-in page.
 */

require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/photos.php';     // mk_photo_scale(), mk_photo_srgb()
require_once __DIR__ . '/../inc/library.php';

header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

function lib_api_out(array $a, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$bearer = '';
$hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if ($hdr === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $k => $v) if (strcasecmp($k, 'Authorization') === 0) $hdr = $v;
}
if (preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $hdr, $m)) $bearer = $m[1];

require_once __DIR__ . '/../inc/db.php';   // SEND_ROSTER_TOKEN and $conn

if (!defined('SEND_ROSTER_TOKEN') || strlen((string)SEND_ROSTER_TOKEN) < 24) lib_api_out(['error' => 'feed not configured'], 503);
if ($bearer === '' || !hash_equals((string)SEND_ROSTER_TOKEN, $bearer)) lib_api_out(['error' => 'unauthorized'], 401);
unset($_GET['lib'], $_POST['lib'], $_GET['lib_to'], $_POST['lib_to']);   // the signed-in pages' own switches mean nothing here

// ── Who ──────────────────────────────────────────────────────────────────────
// The same shape portal_context() gives the signed-in pages, as far as inc/library.php reads it.
$ctx = null;
$key = strtolower(trim((string)($_GET['key'] ?? '')));
$admin = strtolower(trim((string)($_GET['admin'] ?? '')));
if (!preg_match('/^[a-z0-9-]{1,80}$/', $key)) $key = '';
$acct_id = 0;
// An admin first: MH Send sends both for one, and an admin's roster address may be an account their login is not linked to.
if ($admin !== '' && filter_var($admin, FILTER_VALIDATE_EMAIL)) {
    $st = $conn->prepare("SELECT id, COALESCE(intake_id, 0) AS intake_id FROM users WHERE LOWER(email) = ? AND is_active = 1 AND role IN ('admin', 'super_admin') LIMIT 1");
    $st->bind_param('s', $admin);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $st->close();
    if ($u && (int)$u['intake_id'] > 0) { $acct_id = (int)$u['intake_id']; $key = ''; }   // an admin who is an agent too: the account their portal shows
    elseif ($u) $ctx = ['user' => ['id' => (int)$u['id']], 'acct' => ['id' => 0], 'teams' => [], 'preview' => true];
}
if (!$ctx && ($key !== '' || $acct_id > 0)) {
    $st = $conn->prepare("SELECT id, agent_name, COALESCE(entity_type, 'agent') AS entity_type FROM marketing_intakes
                           WHERE (slug = ? OR id = ?) AND is_active = 1 AND COALESCE(status, '') <> 'archived' LIMIT 1");
    $st->bind_param('si', $key, $acct_id);
    $st->execute();
    $acct = $st->get_result()->fetch_assoc();
    $st->close();
    if ($acct && in_array($acct['entity_type'], ['agent', 'team'], true)) {
        $teams = [];
        if ($acct['entity_type'] !== 'team') {
            $st = $conn->prepare("SELECT t.id, t.agent_name FROM team_members tm JOIN marketing_intakes t ON t.id = tm.team_id
                                   WHERE tm.member_id = ? AND t.is_active = 1 AND COALESCE(t.status, '') <> 'archived' ORDER BY t.agent_name, t.id");
            $aid = (int)$acct['id'];
            $st->bind_param('i', $aid);
            $st->execute();
            foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $t) $teams[] = ['id' => (int)$t['id'], 'name' => (string)$t['agent_name']];
            $st->close();
        }
        $ctx = ['user' => ['id' => 0], 'acct' => $acct, 'teams' => $teams, 'preview' => false];
    }
}
if (!$ctx) lib_api_out(['error' => 'nobody by that key'], 404);

// ── A photo ──────────────────────────────────────────────────────────────────
if (isset($_GET['photo'])) {
    $id = (string)$_GET['photo'];
    $w = (string)($_GET['w'] ?? '2000');
    $name = $w === '400' ? '-thumb.jpg' : ($w === 'print' ? '-print.jpg' : '.jpg');
    $at = lib_find($ctx, 'photos', $id, $name) ?: ($w === 'print' ? lib_find($ctx, 'photos', $id, '.jpg') : null);   // an older photo has no print copy
    if (!$at) lib_api_out(['error' => 'not found'], 404);
    $f = is_file("{$at[1]}/{$id}{$name}") ? "{$at[1]}/{$id}{$name}" : "{$at[1]}/{$id}.jpg";
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($f));
    readfile($f);
    exit;
}

// ── A logo ───────────────────────────────────────────────────────────────────
if (isset($_GET['logo'])) {
    $id = (string)$_GET['logo'];
    $types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'svg' => 'image/svg+xml'];
    foreach ($types as $ext => $mime) {
        if (!($at = lib_find($ctx, 'logos', $id, '.' . $ext))) continue;
        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize("{$at[1]}/{$id}.{$ext}"));
        readfile("{$at[1]}/{$id}.{$ext}");
        exit;
    }
    lib_api_out(['error' => 'not found'], 404);
}

// ── Add a photo ──────────────────────────────────────────────────────────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_GET['add'] ?? '') === 'photo') {
    $up = $_FILES['photo'] ?? null;
    if (!$up || ($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$up['tmp_name'])) lib_api_out(['error' => 'no photo arrived'], 400);
    $owners = lib_owners($ctx);
    $to = (string)($_POST['to'] ?? '');
    $owner = isset($owners[$to]) ? $to : (string)array_key_first($owners);
    $r = lib_photo_store(lib_dir($owner, 'photos', true), (string)$up['tmp_name'], ['name' => lib_name((string)($_POST['name'] ?? $up['name'] ?? '')), 'by' => (int)$ctx['user']['id'], 'from' => 'send']);
    if (isset($r['error'])) lib_api_out(['error' => $r['error']], 422);
    lib_api_out(['id' => $r['id'], 'owner' => $owner]);
}

// ── The list ─────────────────────────────────────────────────────────────────
$out = [];
foreach (lib_all($ctx) as $owner => $lib) {
    $out[] = ['owner' => $owner, 'name' => $lib['name'],
              'photos' => array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name'], 'at' => $p['at']], $lib['photos']),
              'logos'  => array_map(fn($l) => ['id' => $l['id'], 'name' => $l['name'], 'ext' => $l['ext']], $lib['logos'])];
}
lib_api_out(['generated_at' => gmdate('Y-m-d\TH:i:s\Z'), 'libraries' => $out]);
