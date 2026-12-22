<?php
/**
 * One-off (2026-12-22): bring what each PERSON had uploaded into the CONTENT
 * LIBRARY of their ACCOUNT (inc/library.php; Nikki: "Share by account").
 *
 *   photos  creatives/social/users/{user}/uploads/{id}[-thumb|-print].jpg
 *           → creatives/library/{owner}/photos/   (same id, so every saved
 *             design and every "upload:{id}" keeps working)
 *   logo    creatives/social/users/{user}/logo/logo.{ext}
 *           → creatives/library/{owner}/logos/{id}.{ext}  (the one logo a
 *             person had; first in the list, so it is still the one drawn)
 *   clips   creatives/video/user-{user}/clips/{id}.clip + .json   (agents' side)
 *           creatives/video/admin-{user}/clips/…                  (admin side)
 *           → creatives/library/{owner}/video/
 *
 * {owner}: an admin's own library (u{user id}) for an admin or super admin,
 * and for the admin side's clips; otherwise the account the login is linked
 * to (a{users.intake_id}); a login linked to nothing keeps u{user id}.
 *
 * Files are hard-LINKED, not moved (copied where a link is refused): the old
 * folders stay exactly as they were, so going back is only putting the old
 * code back. Safe to run twice: a file already there is left alone.
 *
 *   php cron/library_migrate.php            dry run: prints the plan, writes nothing
 *   php cron/library_migrate.php --apply    does it
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/library.php';

$apply = in_array('--apply', $argv, true);
$root  = rtrim(CREATIVES_DIR, '/');
if (!is_dir($root)) { fwrite(STDERR, "No creatives folder at {$root}\n"); exit(1); }

$users = [];
$r = $conn->query('SELECT id, role, intake_id, email FROM users');
foreach ($r->fetch_all(MYSQLI_ASSOC) as $u) $users[(int)$u['id']] = $u;

/** The library a person's uploads belong to. $admin_side: a file made on the admin side is the admin's own whatever the login is linked to. */
$owner_of = function (int $uid, bool $admin_side = false) use ($users): string {
    $u = $users[$uid] ?? null;
    if (!$u || $admin_side || in_array($u['role'], ['admin', 'super_admin'], true) || (int)$u['intake_id'] <= 0) return 'u' . $uid;
    return 'a' . (int)$u['intake_id'];
};

$n = ['photos' => 0, 'logos' => 0, 'video' => 0, 'there' => 0, 'failed' => 0];
/** Link (or copy) one file into a library folder. */
$bring = function (string $src, string $owner, string $kind, string $name) use ($apply, &$n): bool {
    $dir = lib_dir($owner, $kind, $apply);
    if ($apply && $dir === '') { $n['failed']++; echo "  ! could not make the {$kind} folder of {$owner}\n"; return false; }
    if ($dir !== '' && is_file("{$dir}/{$name}")) { $n['there']++; return true; }
    if (!$apply) return true;
    if (!@link($src, "{$dir}/{$name}") && !@copy($src, "{$dir}/{$name}")) { $n['failed']++; echo "  ! {$src} could not be brought to {$owner}/{$kind}\n"; return false; }
    @chmod("{$dir}/{$name}", 0664);
    return true;
};
/** Write a thing's {id}.json when it has none yet. */
$note = function (string $owner, string $kind, string $id, array $meta) use ($apply): void {
    if (!$apply || ($dir = lib_dir($owner, $kind)) === '' || is_file("{$dir}/{$id}.json")) return;
    lib_meta_save($dir, $id, $meta);
};

// ── Photos and the one logo ──────────────────────────────────────────────────
foreach (glob("{$root}/social/users/*", GLOB_ONLYDIR) ?: [] as $udir) {
    $uid = (int)basename($udir);
    if ($uid <= 0) continue;
    $owner = $owner_of($uid);
    $who = ($users[$uid]['email'] ?? 'no such login') . " (user {$uid})";
    $photos = array_values(array_filter(glob("{$udir}/uploads/*.jpg") ?: [], fn($f) => !str_ends_with($f, '-thumb.jpg') && !str_ends_with($f, '-print.jpg')));
    $logo = null;
    foreach (['png', 'jpg', 'webp', 'svg'] as $ext) if (is_file("{$udir}/logo/logo.{$ext}")) { $logo = ["{$udir}/logo/logo.{$ext}", $ext]; break; }
    if (!$photos && !$logo) continue;
    echo "{$who} → {$owner}: " . count($photos) . ' photo' . (count($photos) === 1 ? '' : 's') . ($logo ? ', 1 logo' : '') . "\n";
    foreach ($photos as $f) {
        $id = basename($f, '.jpg');
        if (!lib_id_ok($id)) { echo "  - skipped {$f} (not an upload's name)\n"; continue; }
        $ok = $bring($f, $owner, 'photos', "{$id}.jpg");
        foreach (['-thumb', '-print'] as $k) if (is_file("{$udir}/uploads/{$id}{$k}.jpg")) $bring("{$udir}/uploads/{$id}{$k}.jpg", $owner, 'photos', "{$id}{$k}.jpg");
        if ($ok) { $n['photos']++; $note($owner, 'photos', $id, ['name' => '', 'by' => $uid, 'at' => (int)filemtime($f)]); }
    }
    if ($logo) {
        $id = substr(md5('logo-of-user-' . $uid), 0, 16);   // the same id on a second run
        if ($bring($logo[0], $owner, 'logos', "{$id}.{$logo[1]}")) { $n['logos']++; $note($owner, 'logos', $id, ['name' => 'Logo', 'by' => $uid, 'at' => (int)filemtime($logo[0])]); }
    }
}

// ── Video clips ──────────────────────────────────────────────────────────────
foreach (glob("{$root}/video/{user,admin}-*", GLOB_ONLYDIR | GLOB_BRACE) ?: [] as $vdir) {
    if (!preg_match('~/(user|admin)-(\d+)$~', $vdir, $m)) continue;
    $uid = (int)$m[2];
    $owner = $owner_of($uid, $m[1] === 'admin');
    $clips = glob("{$vdir}/clips/*.clip") ?: [];
    if (!$clips) continue;
    echo ($users[$uid]['email'] ?? 'no such login') . " (user {$uid}, {$m[1]} side) → {$owner}: " . count($clips) . ' clip' . (count($clips) === 1 ? '' : 's') . "\n";
    foreach ($clips as $f) {
        $id = basename($f, '.clip');
        $meta = is_file("{$vdir}/clips/{$id}.json") ? json_decode((string)file_get_contents("{$vdir}/clips/{$id}.json"), true) : null;
        if (!lib_id_ok($id) || !is_array($meta)) { echo "  - skipped {$f} (no record of it)\n"; continue; }
        if ($bring($f, $owner, 'video', "{$id}.clip")) { $n['video']++; $note($owner, 'video', $id, $meta + ['by' => $uid, 'at' => (int)filemtime("{$vdir}/clips/{$id}.json")]); }
    }
}

echo "\n" . ($apply ? 'Done' : 'Dry run, nothing written') . ": {$n['photos']} photos, {$n['logos']} logos, {$n['video']} clips"
   . ($n['there'] ? ", {$n['there']} files already there" : '') . ($n['failed'] ? ", {$n['failed']} FAILED" : '') . ".\n";
if (!$apply) echo "Run it again with --apply to do it.\n";
exit($n['failed'] ? 1 : 0);
