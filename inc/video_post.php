<?php
/**
 * inc/video_post.php — the Post version of a saved video (Nikki, 2026-11-28:
 * "create an Insta Post from one of the videos ... an Insta portrait post
 * with static images (no text except for cover) and suggested caption").
 * An experiment, ADMIN SIDE ONLY: there is no file for it under portal/.
 *
 * A saved photo video (Listing or My Photos; a clip has no photos) becomes a
 * carousel of 1080 x 1350 JPGs, one for each photo, in the video's order and
 * with each photo's own zoom and position. The first is the cover and carries
 * what the video's cover does (logo, badge, headline, texts, watermark); the
 * rest are the photos alone. No closing card. The caption is the one saved
 * with the video, or the listing's.
 *
 * Nothing new is kept about a post: it is made from the saved video each
 * time, and the pictures are held in the person's video folder
 * (post/{saved id}-{when it was saved}-{VIDEO_POST_VERSION}/01.jpg …) so a
 * second look or the ZIP does not make them again. Saving the video again
 * makes a new set; a set is dropped after VIDEO_POST_DAYS.
 *
 * The saved form is not trusted here either: it goes through
 * video_from_request() like a posted one.
 */
require_once __DIR__ . '/video.php';

const VIDEO_POST_W = 1080;
const VIDEO_POST_H = 1350;
const VIDEO_POST_TOP = 80;       // the logo's top, and a corner badge's
const VIDEO_POST_BOTTOM = 90;    // the text is centered between the logo's foot and this far from the bottom
const VIDEO_POST_DAYS = 7;
const VIDEO_POST_VERSION = 1;    // raise when the pictures are drawn differently: the sets already made are left behind
const VIDEO_POST_MAX_PIXELS = 60000000;   // a photo larger than this is not opened (its memory)

/**
 * A saved video as the post is made from it: ['v' => the normalised video
 * (photos only, no closing card), 'listing' => its listing or null, 'lost' =>
 * photos that are no longer there, 'caption' => the caption saved with it],
 * or a sentence saying why there is no post.
 */
function video_post_from_saved(mysqli $conn, array $ctx, array $saved): array|string {
    $d = is_array($saved['data'] ?? null) ? $saved['data'] : [];
    $f = array_filter(is_array($d['fields'] ?? null) ? $d['fields'] : [], 'is_scalar');
    $src = (string)($f['kind'] ?? 'listing');
    if ($src === 'clip') return 'A video made from a clip has no photos to make a post from.';
    $mine = $src === 'mine';
    $listing = video_listing($conn, $ctx, (string)($f['listing'] ?? ''));
    if (!$mine && !$listing) return 'That listing is no longer in the feed, so its photos cannot be loaded.';

    // The listing's photos as the site lists them now (this also puts them in the session, where plan_photo() checks a photo against them).
    $allowed = [];
    if (!$mine) {
        $allowed = (array)($_SESSION['social_photos'][$listing['id']] ?? []);
        if (!$allowed) { plan_listing_tiles($listing); $allowed = (array)($_SESSION['social_photos'][$listing['id']] ?? []); }
        if ((string)$listing['primary_photo'] !== '') $allowed[] = (string)$listing['primary_photo'];
    }
    $there = function (string $id) use ($ctx, $mine, $allowed): bool {
        if (str_starts_with($id, 'upload:')) return (bool)social_upload_file($ctx, substr($id, 7));
        if (str_starts_with($id, 'stock:'))  return (bool)social_stock_file(substr($id, 6));
        return !$mine && in_array($id, $allowed, true);
    };
    $map = fn($k) => is_array($d[$k] ?? null) ? $d[$k] : [];
    $zooms = $map('zooms'); $focus = $map('focus'); $logos = $map('logos');
    $in = array_intersect_key($f, array_flip(['kind', 'listing', 'label', 'headline', 'line1', 'line2', 'line3', 'logo_kind', 'mark', 'badge', 'badge_color', 'logo_scale', 'logo_dx', 'logo_dy', 'logo_shadow']));
    $in += ['photos' => [], 'captions' => [], 'zooms' => [], 'focus_x' => [], 'focus_y' => [], 'logos' => []];
    $lost = 0;
    foreach (array_values(array_filter(is_array($d['order'] ?? null) ? $d['order'] : [], 'is_string')) as $n => $id) {
        if (!$there($id)) { $lost++; continue; }
        $at = is_array($focus[$id] ?? null) ? array_values($focus[$id]) : [50, 50];
        $in['photos'][] = $id;
        $in['captions'][] = '';                                  // only the cover has text
        $in['zooms'][] = is_numeric($zooms[$id] ?? null) ? $zooms[$id] : 100;
        $in['focus_x'][] = is_numeric($at[0] ?? null) ? $at[0] : 50;
        $in['focus_y'][] = is_numeric($at[1] ?? null) ? $at[1] : 50;
        $in['logos'][] = array_key_exists($id, $logos) ? (!empty($logos[$id]) ? 1 : 0) : ($n === 0 ? 1 : 0);   // as the page reads a tick nobody set: on for the cover
    }
    if (!$in['photos']) return $lost ? 'The photos this video was made from are no longer there.' : 'This video has no photos picked yet.';
    $v = video_from_request($conn, $ctx, $in);
    if (is_string($v)) return $v;
    $v['frame'] = [VIDEO_POST_H, VIDEO_POST_TOP, VIDEO_POST_BOTTOM];   // video_frame(): where the cover's layers sit in a post
    return ['v' => $v, 'listing' => $listing, 'lost' => $lost, 'caption' => trim(str_replace("\r", '', (string)($f['caption'] ?? '')))];
}

/** A slide's file name: MH_{address}_post_01.jpg. */
function video_post_name(array $v, int $n): string {
    return preg_replace('/_video$/', '', (string)($v['name'] ?? 'MH')) . '_post_' . str_pad((string)$n, 2, '0', STR_PAD_LEFT) . '.jpg';
}

/** The folder this saved video's pictures are kept in (made when missing; older sets of the same video and sets past VIDEO_POST_DAYS are removed), or ''. */
function video_post_dir(array $ctx, array $saved): string {
    if (!video_saved_id_ok((string)($saved['id'] ?? '')) || ($root = video_root($ctx, 'post')) === '') return '';
    $name = $saved['id'] . '-' . (int)$saved['saved'] . '-' . VIDEO_POST_VERSION;
    $dir = "{$root}/{$name}";
    if (is_dir($dir)) return $dir;
    foreach (glob("{$root}/*", GLOB_ONLYDIR) ?: [] as $old) {
        $b = basename($old);
        if (!preg_match('/^[a-f0-9]{12}-\d+-\d+$/', $b)) continue;
        if (str_starts_with($b, $saved['id'] . '-') || (int)@filemtime($old) < time() - VIDEO_POST_DAYS * 86400) { array_map('unlink', glob("{$old}/*") ?: []); @rmdir($old); }
    }
    if (!@mkdir($dir, 02775, true) && !is_dir($dir)) return '';
    social_open_dirs($dir);
    return $dir;
}

/**
 * One photo cut to the post's shape, as the video frames it: filling the
 * frame, then its own zoom about its own position (a zoom's
 * `object-position` and `transform-origin` in the preview).
 */
function video_post_crop(string $file, float $z, array $at): ?GdImage {
    $info = @getimagesize($file);
    if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > VIDEO_POST_MAX_PIXELS) return null;
    $src = @imagecreatefromstring((string)@file_get_contents($file));
    if (!$src) return null;
    [$iw, $ih] = [imagesx($src), imagesy($src)];
    [$W, $H] = [VIDEO_POST_W, VIDEO_POST_H];
    [$fx, $fy] = $at;
    $s = max($W / $iw, $H / $ih);                    // the photo fills the frame
    $left = ($W - $iw * $s) * $fx; $top = ($H - $ih * $s) * $fy;
    $sw = $W / ($z * $s); $sh = $H / ($z * $s);      // what the frame sees of it, in the photo's own pixels
    $sx = max(0.0, min($iw - $sw, ($fx * $W * (1 - 1 / $z) - $left) / $s));
    $sy = max(0.0, min($ih - $sh, ($fy * $H * (1 - 1 / $z) - $top) / $s));
    $out = imagecreatetruecolor($W, $H);
    imagecopyresampled($out, $src, 0, 0, (int)round($sx), (int)round($sy), $W, $H, (int)round($sw), (int)round($sh));
    imagedestroy($src);
    return $out;
}

/** The cover as a page: the photo already cut ($photo, a file) under the video's cover layers, placed for the post's frame. */
function video_post_cover_html(array $v, string $photo): string {
    $W = VIDEO_POST_W; $H = VIDEO_POST_H; $top = VIDEO_POST_TOP;
    $k = video_look($v);
    $keys = array_merge(video_has_words($v) ? ['shade'] : [], $k['mark'] !== 'none' ? ['mark'] : [],
                        ($k['logo'] !== 'none' && ($v['logos'][0] ?? true)) ? ['logo0'] : [], video_has_words($v) ? ['words'] : []);
    if (!in_array('logo0', $keys, true)) $v['logo'] = 'none';   // no logo on the cover: the text is centered in the whole frame
    $html = '';
    foreach ($keys as $key) $html .= video_layer_html($v, $key, null, true);
    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>cover</title><style>' . social_font_css('', true)
         . "html,body{margin:0;padding:0}body{position:relative;width:{$W}px;height:{$H}px;overflow:hidden;background:#14181e}"
         . "img.ph{position:absolute;left:0;top:0;width:{$W}px;height:{$H}px}" . video_layer_css()
         . ".L-logo .logo{top:{$top}px}.L-logo .fade{height:520px}.L-words .pill.up{top:{$top}px}"
         . '</style></head><body><img class="ph" src="file://' . htmlspecialchars($photo, ENT_QUOTES, 'UTF-8') . '" alt="">' . $html . '</body></html>';
}

/** Slide $n (1 = the cover) of the post as a JPG on disk, made when it is not there yet. Its path, or null. */
function video_post_slide(array $ctx, array $saved, array $v, int $n): ?string {
    $i = $n - 1;
    if (!isset($v['photos'][$i]) || ($dir = video_post_dir($ctx, $saved)) === '') return null;
    $jpg = $dir . '/' . str_pad((string)$n, 2, '0', STR_PAD_LEFT) . '.jpg';
    if (is_file($jpg) && filesize($jpg) > 1000) { @touch($dir); return $jpg; }
    set_time_limit(180);
    $tag = bin2hex(random_bytes(4));
    $raw = "{$dir}/src-{$n}-{$tag}";
    $got = video_fetch_photo($v['photos'][$i], $raw);
    $img = $got ? video_post_crop($raw, video_photo_zoom($v, $i), video_photo_focus($v, $i)) : null;
    @unlink($raw);
    if (!$img) { error_log("video_post: slide {$n} of {$saved['id']} could not be made"); return null; }
    $tmp = "{$dir}/tmp-{$n}-{$tag}.jpg";
    if ($i === 0) {
        // The cover: the cut photo under the video's cover layers, captured as the picture templates are.
        $base = "{$dir}/base-{$tag}.jpg";
        imagejpeg($img, $base, 96); imagedestroy($img);
        $png = social_export_png(video_post_cover_html($v, $base), VIDEO_POST_H);
        @unlink($base);
        $img = $png !== null ? @imagecreatefromstring($png) : null;
        if (!$img) return null;
    }
    $ok = imagejpeg($img, $tmp, 92); imagedestroy($img);
    if (!$ok || !@rename($tmp, $jpg)) { @unlink($tmp); return null; }
    @chmod($jpg, 0664);
    return $jpg;
}

/** Every slide and the caption (caption.txt, when there is one) as ZIP bytes, or null when a slide could not be made. */
function video_post_zip(array $ctx, array $saved, array $v, string $caption): ?string {
    if (!class_exists('ZipArchive')) { error_log('video_post: ZipArchive is not available'); return null; }
    $tmp = tempnam(sys_get_temp_dir(), 'mh-post-');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { @unlink($tmp); return null; }
    foreach (array_keys($v['photos']) as $i) {
        $jpg = video_post_slide($ctx, $saved, $v, $i + 1);
        if ($jpg === null) { $zip->close(); @unlink($tmp); return null; }
        $zip->addFile($jpg, video_post_name($v, $i + 1));
    }
    $caption = trim(str_replace("\r", '', $caption));
    if ($caption !== '') $zip->addFromString('caption.txt', $caption . "\n");
    $zip->close();
    $bytes = (string)file_get_contents($tmp);
    @unlink($tmp);
    return $bytes !== '' ? $bytes : null;
}
