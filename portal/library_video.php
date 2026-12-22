<?php
/**
 * portal/library_video.php — a video clip of the Content Library
 * (inc/library.php; the store is inc/video.php's video_clip*()). The Video
 * tool has its own door to the same clips (video_clip.php), which on the
 * admin side is the super admin's alone; this one is for the Content Library
 * page, on the portal and on the admin side.
 *
 *   GET ?id=<clip>                       → the clip, byte ranges honoured
 *   POST ?id=<16 hex>&offset=&last=0|1&name=, the body one piece of the file
 *        (application/octet-stream), the CSRF token in X-CSRF-Token
 *                                        → JSON {ok, done, clip}
 * A new clip goes to the person's own library, or to ?lib_to=<one of theirs>.
 */
require_once __DIR__ . '/../inc/social.php';
require_once __DIR__ . '/../inc/video.php';

$ctx = social_context($conn);   // or the admin's own context with ?preview=admin
social_gate();
$json = function (array $a, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($a);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) $json(['error' => 'That page had been open too long. Reload it and upload again.'], 400);
    session_write_close();   // the pieces of one upload must not queue behind the page's other requests
    $bytes = (string)file_get_contents('php://input');
    if ($bytes === '') $json(['error' => 'A piece of the upload arrived empty. Please try again.'], 400);
    $json(video_clip_chunk($ctx, (string)($_GET['id'] ?? ''), (int)($_GET['offset'] ?? -1), !empty($_GET['last']), (string)($_GET['name'] ?? ''), $bytes));
}

$c = video_clip($ctx, (string)($_GET['id'] ?? ''));
if (!$c) { http_response_code(404); exit('Not found'); }
video_send_file($c['file'], 'video/mp4');
