<?php
/**
 * video_post.php — the Post version of a saved video (Nikki, 2026-11-28; see
 * inc/video_post.php). Admin side only: an experiment, with no file under
 * portal/.
 *
 *   GET  ?id=<saved id>&n=<1…>[&dl=1]        → that slide as a JPG (1 = the cover)
 *   POST id=<saved id> + caption + csrf_token → every slide and caption.txt as a ZIP
 */
require_once __DIR__ . '/inc/video_post.php';

$ctx = video_gate($conn);
$fail = function (string $text, int $code): never {
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $text;
    exit;
};
if (video_portal()) $fail('Not found.', 404);
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && !portal_csrf_ok()) $fail('That page had been open too long. Reload it and try again.', 400);
$saved = video_saved_read($ctx, (string)($post ? ($_POST['id'] ?? '') : ($_GET['id'] ?? '')));
if (!$saved) $fail('That saved video is no longer here.', 404);
$p = video_post_from_saved($conn, $ctx, $saved);
if (is_string($p)) $fail($p, 400);
session_write_close();   // the page asks for every slide at once

if ($post) {
    set_time_limit(600);
    $zip = video_post_zip($ctx, $saved, $p['v'], mb_substr((string)($_POST['caption'] ?? ''), 0, 6000));
    if ($zip === null) $fail('The post could not be made. Please try again.', 500);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', preg_replace('/_video$/', '', (string)$p['v']['name']) . '_post.zip') . '"');
    header('Content-Length: ' . strlen($zip));
    header('Cache-Control: private, no-store');
    echo $zip;
    exit;
}

$n = (int)($_GET['n'] ?? 0);
$jpg = video_post_slide($ctx, $saved, $p['v'], $n);
if ($jpg === null) $fail('That picture could not be made.', isset($p['v']['photos'][$n - 1]) ? 500 : 404);
video_send_file($jpg, 'image/jpeg', !empty($_GET['dl']) ? video_post_name($p['v'], $n) : null);
