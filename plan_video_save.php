<?php
/**
 * plan_video_save.php — the Video tool's save, for a video being made FOR A
 * DAY of Weekly Plans (Nikki, 2026-11-30: "the Weekly plan isn't accounting
 * for my posts and stories created directly from the Video tool"). The week
 * page's Video button opens template_video.php with ?week=&slot=, and that
 * page points its saves here instead of video_saved.php:
 *
 *   POST ?week=<YYYY-Www>&slot=<n>  data=<JSON> [+ id] [+ name] + csrf_token
 *        → saved exactly as video_saved.php saves it, then filed with that
 *          day (plan_video_set()); JSON {id, saved: [...]}
 *   anything else                   → video_saved.php, unchanged
 *
 * Admin side only: the agents' Video page never names this file, and
 * video_saved.php (shared with them) is not changed.
 */
require_once __DIR__ . '/inc/video.php';

$ctx = plan_gate($conn);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || isset($_POST['delete']) || !isset($_POST['data']) || !portal_csrf_ok()) {
    require __DIR__ . '/video_saved.php';   // the list, one video, a delete, or a stale page: its own answers
    exit;
}
session_write_close();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$raw = (string)$_POST['data'];
$data = strlen($raw) <= VIDEO_SAVED_MAX_BYTES ? json_decode($raw, true) : null;
$id = is_array($data) ? video_saved_write($ctx, (string)($_POST['id'] ?? ''), (string)($_POST['name'] ?? ''), $data) : null;
if ($id === null) { http_response_code(is_array($data) ? 500 : 400); echo json_encode(['error' => 'That could not be saved. Please try again.']); exit; }
if (isset($_POST['job'])) video_job_bind($ctx, (string)$_POST['job'], $id);   // the cover frame, when this video finishes (as video_saved.php)
$week = (string)($_GET['week'] ?? ''); $slot = (int)($_GET['slot'] ?? -1);
if (plan_store_key_ok($week) && ($s = video_saved_read($ctx, $id))) {
    plan_video_set($week, $slot, ['id' => $id, 'name' => $s['name'], 'secs' => (float)($s['data']['secs'] ?? 0), 'uid' => (int)$ctx['user']['id']]);   // a day that cannot take it (Market Stats, gone) leaves the video saved and unfiled
}
echo json_encode(['id' => $id, 'saved' => video_saved_list($ctx)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
