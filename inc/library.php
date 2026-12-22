<?php
/**
 * inc/library.php — the CONTENT LIBRARY (Nikki, 2026-12-22: "a content
 * library for myself and for the agents ... Anything they upload in any
 * template should show here. And they can also upload more things to this
 * library from the content library page"; "Share by account"; "should
 * include Video").
 *
 * One library an ACCOUNT, not a person: what a Social Media Coordinator
 * uploads while working for the Weber Boxer Group is the group's, and its
 * members see it. Three kinds of thing, each in its own folder:
 *
 *   CREATIVES_DIR/library/{owner}/photos/{id}.jpg  + -thumb.jpg, -print.jpg, {id}.json
 *   CREATIVES_DIR/library/{owner}/logos/{id}.{png|jpg|webp|svg} + {id}.json
 *   CREATIVES_DIR/library/{owner}/video/{id}.clip  + {id}.json ({id}.part while it arrives)
 *
 * {owner} is `a{marketing_intakes.id}` for an account (an agent, or a team)
 * and `u{users.id}` for an admin, who has no account: an admin working on
 * the admin side, or looking at an agent's portal in a preview, is in their
 * OWN library, as their uploads always were (an admin's test photos once
 * landed in the agent's folder: inc/social.php > social_upload_dir()).
 * {id} is 16 hex characters, random, so an id is found in whichever of a
 * person's libraries holds it.
 *
 * A person READS their account's library and the library of each team they
 * are in (lib_owners()); what they add goes to the first of those, the
 * account they are working as (lib_owner()). The Content Library page can
 * move a thing to another of them.
 *
 * The three stores keep their own functions, which now look here:
 *   photos  inc/social.php    social_upload_*(), social_uploads(), social_store_upload()
 *   logos   inc/own_logo.php  ownlogos(), ownlogo(), ownlogo_store()
 *   video   inc/video.php     video_clip*()
 * so every template that took a person's upload takes the account's library
 * with no change of its own. {id}.json beside a thing is what the library
 * knows about it: name, by (users.id), at (unix time); a clip's also holds
 * what ffprobe said.
 *
 * An admin may open an account's library from the admin Content Library
 * page: ?lib=a{id} on any of the endpoints (lib_owner() honours it for an
 * elevated admin alone).
 *
 * MH Send reads and adds to the same libraries through api/library.php.
 * cron/library_migrate.php brought the uploads, logos and clips kept per
 * person before 2026-12-22 here.
 */

const LIB_KINDS = ['photos' => 'Photos', 'logos' => 'Logos', 'video' => 'Video'];
const LIB_PHOTOS_MAX = 2000;                          // photos listed for one person, newest first
const LIB_PHOTO_PRINT_PX = 3300;                       // the long side of a photo's print copy: a Letter page at 300 dpi (inc/social.php says why)
const LIB_PHOTO_MAX_PX = 100000000;                   // width x height; past this a photo does not fit in memory to be prepared
const LIB_VIDEO_QUOTA = 5 * 1024 * 1024 * 1024;       // video kept by one account; a clip is up to 600 MB (VIDEO_CLIP_MAX_BYTES)

/** CREATIVES_DIR/library, or '' when the creatives folder is not set up. */
function lib_root(): string {
    return defined('CREATIVES_DIR') ? rtrim(CREATIVES_DIR, '/') . '/library' : '';
}

function lib_owner_ok(string $owner): bool { return (bool)preg_match('/^[au][1-9][0-9]{0,9}$/', $owner); }
function lib_id_ok(string $id): bool { return (bool)preg_match('/^[a-f0-9]{16}$/', $id); }

/** True when the person signed in is acting as an admin here: the admin side (account 0) or a preview of someone's portal. */
function lib_as_admin(array $ctx): bool {
    return !empty($ctx['preview']) || (int)($ctx['acct']['id'] ?? 0) <= 0;
}

/**
 * The library that is this person's by default: the account they are working
 * as, or their own for an admin. An elevated admin may name an account's with
 * ?lib=a{id} (the admin Content Library page).
 */
function lib_home(array $ctx): string {
    if (($ask = lib_asked($ctx)) !== '') return $ask;
    if (lib_as_admin($ctx)) return (int)($ctx['user']['id'] ?? 0) > 0 ? 'u' . (int)$ctx['user']['id'] : '';
    return 'a' . (int)$ctx['acct']['id'];
}

/** The library an elevated admin asked for by name (?lib=a{id}, or their own u{id}); '' for everyone else. */
function lib_asked(array $ctx): string {
    $ask = (string)($_GET['lib'] ?? $_POST['lib'] ?? '');
    if ($ask === '' || !lib_owner_ok($ask) || !function_exists('is_elevated_admin') || !is_elevated_admin()) return '';
    return ($ask[0] === 'a' || $ask === 'u' . (int)($ctx['user']['id'] ?? 0)) ? $ask : '';
}

/**
 * The libraries this person reads, their own first: [owner => what it is
 * called]. An agent: theirs, then each team they are in. A coordinator
 * working for a team: the team's. An admin: their own.
 */
function lib_owners(array $ctx): array {
    $own = lib_home($ctx);
    if ($own === '') return [];
    if ($own[0] === 'u') return [$own => 'My library'];
    if (lib_asked($ctx) !== '' || lib_as_admin($ctx)) return [$own => lib_owner_name($own)];   // an admin in an account's library (?lib=)
    $team = ($ctx['acct']['entity_type'] ?? 'agent') === 'team';
    $out = [$own => $team ? (string)$ctx['acct']['agent_name'] : 'My library'];
    foreach ((array)($ctx['teams'] ?? []) as $t) if ((int)($t['id'] ?? 0) > 0) $out['a' . (int)$t['id']] = (string)$t['name'];
    return $out;
}

/**
 * The library an upload made now goes to: the person's own (lib_home()),
 * or another of theirs when the request names it (lib_to=a{team id}: the
 * Content Library page's "Add to").
 */
function lib_owner(array $ctx): string {
    $to = (string)($_GET['lib_to'] ?? $_POST['lib_to'] ?? '');
    if ($to !== '' && isset(lib_owners($ctx)[$to])) return $to;
    return lib_home($ctx);
}

/** An account's name, for an admin who has opened its library. */
function lib_owner_name(string $owner): string {
    $conn = $GLOBALS['conn'] ?? null;
    if ($owner === '' || $owner[0] !== 'a' || !($conn instanceof mysqli)) return 'Library';
    try {
        $id = (int)substr($owner, 1);
        $st = $conn->prepare('SELECT agent_name FROM marketing_intakes WHERE id = ? LIMIT 1');
        $st->bind_param('i', $id);
        $st->execute();
        $r = $st->get_result()->fetch_row();
        $st->close();
        return $r ? (string)$r[0] : 'Library';
    } catch (Throwable $e) { return 'Library'; }
}

/** One kind's folder in one library ('' when it is missing and $make is off, or cannot be made). */
function lib_dir(string $owner, string $kind, bool $make = false): string {
    if (($root = lib_root()) === '' || !lib_owner_ok($owner) || !isset(LIB_KINDS[$kind])) return '';
    $dir = "{$root}/{$owner}/{$kind}";
    if (!is_dir($dir)) {
        if (!$make || !@mkdir($dir, 02775, true)) return '';
        // mkdir's mode is cut by the umask (social_open_dirs() in inc/social.php says why it matters): set it outright.
        for ($d = $dir; str_starts_with($d, $root); $d = dirname($d)) { @chmod($d, 02775); if ($d === $root) break; }
    }
    return $dir;
}

/** The folder of each library this person reads that has this kind: [owner => folder], theirs first. */
function lib_dirs(array $ctx, string $kind): array {
    $out = [];
    foreach (array_keys(lib_owners($ctx)) as $o) if (($d = lib_dir($o, $kind)) !== '') $out[$o] = $d;
    return $out;
}

/** Where one thing is, among the libraries this person reads: [owner, folder], or null. $file is its name after the id (".jpg", ".clip", ".json"). */
function lib_find(array $ctx, string $kind, string $id, string $file): ?array {
    if (!lib_id_ok($id)) return null;
    foreach (lib_dirs($ctx, $kind) as $o => $d) if (is_file("{$d}/{$id}{$file}")) return [$o, $d];
    return null;
}

/** What the library knows about a thing ({id}.json), [] when nothing. */
function lib_meta(string $dir, string $id): array {
    $m = is_file("{$dir}/{$id}.json") ? json_decode((string)@file_get_contents("{$dir}/{$id}.json"), true) : null;
    return is_array($m) ? $m : [];
}

/** Write (merge into) a thing's {id}.json. */
function lib_meta_save(string $dir, string $id, array $set): bool {
    $m = $set + lib_meta($dir, $id);
    $ok = @file_put_contents("{$dir}/{$id}.json", json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
    @chmod("{$dir}/{$id}.json", 0664);
    return $ok;
}

/** A name a person typed or a file's own name, made safe to keep and show: at most 80 characters. */
function lib_name(string $name, string $fallback = ''): string {
    $name = preg_replace('/\.(jpe?g|png|webp|svg|heic|mp4|mov|m4v)$/i', '', trim($name));
    $name = mb_substr(trim(preg_replace('/[^\p{L}\p{N} ._()&\'+,-]+/u', ' ', (string)$name)), 0, 80);
    return $name !== '' ? $name : $fallback;
}

/** Every file a thing is kept as, by kind: what a move or a removal takes with it. */
function lib_files(string $dir, string $kind, string $id): array {
    $names = match ($kind) {
        'photos' => ["{$id}.jpg", "{$id}-thumb.jpg", "{$id}-print.jpg", "{$id}.json"],
        'logos'  => ["{$id}.png", "{$id}.jpg", "{$id}.webp", "{$id}.svg", "{$id}.json"],
        'video'  => ["{$id}.clip", "{$id}.json", "{$id}.jpg"],
        default  => [],
    };
    return array_values(array_filter($names, fn($n) => is_file("{$dir}/{$n}")));
}

/** Remove a thing from the library this person found it in. False when it is not in any of theirs. */
function lib_remove(array $ctx, string $kind, string $id): bool {
    if (!lib_id_ok($id)) return false;
    foreach (lib_dirs($ctx, $kind) as $d) {
        if (!($files = lib_files($d, $kind, $id))) continue;
        foreach ($files as $n) @unlink("{$d}/{$n}");
        @unlink("{$d}/{$id}.part");
        return true;
    }
    return false;
}

/** Move a thing to another of this person's libraries (their own to a team's, or back). */
function lib_move(array $ctx, string $kind, string $id, string $to): bool {
    if (!lib_id_ok($id) || !isset(lib_owners($ctx)[$to])) return false;
    foreach (lib_dirs($ctx, $kind) as $o => $d) {
        if (!($files = lib_files($d, $kind, $id))) continue;
        if ($o === $to) return true;
        if (($dest = lib_dir($to, $kind, true)) === '') return false;
        foreach ($files as $n) if (!@rename("{$d}/{$n}", "{$dest}/{$n}")) return false;
        return true;
    }
    return false;
}

/** Rename a thing. */
function lib_rename(array $ctx, string $kind, string $id, string $name): bool {
    if (!lib_id_ok($id) || ($name = lib_name($name)) === '') return false;
    foreach (lib_dirs($ctx, $kind) as $d) if (lib_files($d, $kind, $id)) return lib_meta_save($d, $id, ['name' => $name]);
    return false;
}

/** The bytes of video one library holds. */
function lib_video_bytes(string $owner): int {
    if (($d = lib_dir($owner, 'video')) === '') return 0;
    $n = 0;
    foreach (array_merge(glob("{$d}/*.clip") ?: [], glob("{$d}/*.part") ?: []) as $f) $n += (int)@filesize($f);
    return $n;
}

/**
 * Everything in the libraries this person reads, for the Content Library
 * page and for MH Send: [owner => ['name', 'photos' => [...], 'logos' =>
 * [...], 'video' => [...]]], each thing ['id', 'name', 'at', 'by'] (a logo
 * with 'ext', a clip with 'duration', 'w', 'h', 'bytes'), newest first.
 */
function lib_all(array $ctx): array {
    $out = [];
    foreach (lib_owners($ctx) as $o => $label) {
        $out[$o] = ['name' => $label, 'photos' => [], 'logos' => [], 'video' => []];
        if (($d = lib_dir($o, 'photos')) !== '') {
            foreach (glob("{$d}/*.jpg") ?: [] as $f) {
                if (str_ends_with($f, '-thumb.jpg') || str_ends_with($f, '-print.jpg')) continue;
                $id = basename($f, '.jpg'); $m = lib_meta($d, $id);
                $out[$o]['photos'][] = ['id' => $id, 'name' => (string)($m['name'] ?? ''), 'at' => (int)($m['at'] ?? filemtime($f)), 'by' => (int)($m['by'] ?? 0)];
            }
        }
        if (($d = lib_dir($o, 'logos')) !== '') {
            foreach (glob("{$d}/*.{png,jpg,webp,svg}", GLOB_BRACE) ?: [] as $f) {
                $ext = pathinfo($f, PATHINFO_EXTENSION); $id = basename($f, '.' . $ext); $m = lib_meta($d, $id);
                $out[$o]['logos'][] = ['id' => $id, 'ext' => $ext, 'name' => (string)($m['name'] ?? 'Logo'), 'at' => (int)($m['at'] ?? filemtime($f)), 'by' => (int)($m['by'] ?? 0), 'v' => (int)filemtime($f)];
            }
        }
        if (($d = lib_dir($o, 'video')) !== '') {
            foreach (glob("{$d}/*.clip") ?: [] as $f) {
                $id = basename($f, '.clip'); $m = lib_meta($d, $id);
                if (!$m) continue;
                $out[$o]['video'][] = ['id' => $id, 'name' => (string)($m['name'] ?? 'Clip'), 'at' => (int)($m['at'] ?? filemtime($f)), 'by' => (int)($m['by'] ?? 0),
                                       'duration' => (float)($m['duration'] ?? 0), 'w' => (int)($m['w'] ?? 0), 'h' => (int)($m['h'] ?? 0), 'bytes' => (int)filesize($f)];
            }
        }
        foreach (['photos', 'logos', 'video'] as $k) usort($out[$o][$k], fn($a, $b) => $b['at'] <=> $a['at']);
    }
    return $out;
}

/**
 * How many saved designs and saved videos use a thing (its id is in their
 * saved form: "upload:{id}" for a photo, own_logo_id for a logo, the clip of
 * a video). Asked before a removal, so the page can say so first. Every
 * person's saved work is read: a design is shared across an account.
 */
function lib_used(string $id): int {
    if (!lib_id_ok($id) || !defined('CREATIVES_DIR')) return 0;
    $root = rtrim(CREATIVES_DIR, '/');
    $n = 0;
    foreach (array_merge(glob("{$root}/social/users/*/designs/*.json") ?: [], glob("{$root}/video/*/saved/*.json") ?: []) as $f) {
        if (str_contains((string)@file_get_contents($f), $id)) $n++;
    }
    return $n;
}

/**
 * Keep a photo in a library's photos folder ($dir, made already), from a
 * file on this server: JPG, PNG or WEBP, EXIF rotation applied, saved as
 * JPEG three times: the print copy (<id>-print.jpg, LIB_PHOTO_PRINT_PX on
 * the long side, never enlarged), the screen copy at 2000 px (<id>.jpg, what
 * the previews and the Instagram exports load) and a 400 px thumbnail.
 * $meta is kept beside it (name, by). ['id' => hex] or ['error' => sentence].
 * The caller has checked where the file came from and its size in bytes
 * (social_store_upload() in inc/social.php; api/library.php for MH Send).
 */
function lib_photo_store(string $dir, string $tmp, array $meta = []): array {
    $mail = defined('PORTAL_MARKETING_EMAIL') ? PORTAL_MARKETING_EMAIL : 'marketing@monthaus.com';
    if ($dir === '') return ['error' => 'The photo folder could not be created on the server. Please email ' . $mail . '.'];
    if (!is_writable($dir)) return ['error' => 'The photo folder on the server is not writable. Please email ' . $mail . '.'];
    $wh = @getimagesize($tmp);
    if ($wh && $wh[0] * $wh[1] > LIB_PHOTO_MAX_PX) return ['error' => 'That photo is too large to prepare (' . number_format($wh[0]) . ' x ' . number_format($wh[1]) . ' pixels). Export it at 10,000 pixels on the long side or smaller.'];
    @ini_set('memory_limit', '1536M');   // a 30 MB photographer's file opens to several hundred MB, and a turned one is held twice
    $mime = (string)@mime_content_type($tmp);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return ['error' => 'Please use a JPG, PNG or WEBP photo' . (in_array($mime, ['image/heic', 'image/heif'], true) ? ' (this one is HEIC; your phone can export it as JPG)' : '') . '.'];
    }
    $srgb = function_exists('mk_photo_srgb') ? mk_photo_srgb($tmp) : ['file' => $tmp];
    $img  = @imagecreatefromstring((string)file_get_contents($srgb['file']));
    if ($srgb['file'] !== $tmp) @unlink($srgb['file']);
    if (!$img) return ['error' => 'That file could not be read as a photo. Please use a JPG, PNG or WEBP.'];
    if (function_exists('exif_read_data') && $mime === 'image/jpeg') {
        $e = @exif_read_data($tmp);
        $o = (int)($e['Orientation'] ?? 0);
        if (in_array($o, [2, 4, 5, 7], true)) imageflip($img, IMG_FLIP_HORIZONTAL);
        $deg = [3 => 180, 4 => 180, 5 => -90, 6 => -90, 7 => 90, 8 => 90][$o] ?? 0;
        if ($deg) { $r = imagerotate($img, $deg, 0); if ($r) { imagedestroy($img); $img = $r; } }
    }
    $id = bin2hex(random_bytes(8));
    // Largest first, each made from the one before and the bigger one freed: a photographer's file is large in memory.
    $step = function (GdImage $from, int $px): GdImage { $to = mk_photo_scale($from, $px); if ($to !== $from) imagedestroy($from); return $to; };
    $img = $step($img, LIB_PHOTO_PRINT_PX);
    $ok  = @imagejpeg($img, "{$dir}/{$id}-print.jpg", 95);
    $img = $step($img, 2000);
    $ok  = $ok && @imagejpeg($img, "{$dir}/{$id}.jpg", 88);
    $img = $step($img, 400);
    $ok  = $ok && @imagejpeg($img, "{$dir}/{$id}-thumb.jpg", 82);
    imagedestroy($img);
    @chmod("{$dir}/{$id}-print.jpg", 0664);
    if (!$ok) { @unlink("{$dir}/{$id}.jpg"); @unlink("{$dir}/{$id}-thumb.jpg"); @unlink("{$dir}/{$id}-print.jpg"); return ['error' => 'The photo could not be saved on the server. Please email ' . $mail . '.']; }
    @chmod("{$dir}/{$id}.jpg", 0664); @chmod("{$dir}/{$id}-thumb.jpg", 0664);
    lib_meta_save($dir, $id, $meta + ['at' => time()]);
    return ['id' => $id];
}
