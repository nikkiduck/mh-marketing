<?php
/**
 * ad_compress.php — a GIF of her own made smaller (Nikki, 2026-11-28: "an
 * uploader so I can add a gif I've created myself on my computer"). POST
 * (multipart: csrf_token, `gif` = the file, up to ADS_UPLOAD_MAX; `level` =
 * one of ads_shrink_levels()) → the GIF as gifsicle packed it
 * (ads_gif_shrink() in inc/ads_export.php), with what happened in the
 * X-Ad-* headers (Before, After, Size "970x250", Frames, How, Fits 1|0,
 * Changed 1|0, Name); or JSON {error} when there is nothing to send back.
 * The file is never written to the site: it is read from PHP's upload
 * folder, and a copy of the smaller one is kept under
 * CREATIVES_DIR/social/admin-<user id>/. Super admin only. The page that
 * posts here is the card on digital_print.php (inc/ads_compress_body.php).
 * Every refusal is written to the error log with the body's size.
 */
require_once __DIR__ . '/inc/ads.php';

$ctx = plan_gate($conn);
$stop = function (string $msg): void {
    error_log('ad_compress: ' . $msg . ' [body ' . (int)($_SERVER['CONTENT_LENGTH'] ?? 0) . ' bytes, upload error ' . (is_array($_FILES['gif'] ?? null) && !is_array($_FILES['gif']['error'] ?? null) ? (int)$_FILES['gif']['error'] : -1) . ']');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['error' => $msg]);
    exit;
};
$cap = (int)(ADS_UPLOAD_MAX / 1000000) . ' MB';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $stop('Choose a GIF to upload.');
// A body over PHP's post_max_size arrives with no fields at all, the token included.
if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) $stop("That file is too big. The limit is {$cap}.");
if (!portal_csrf_ok()) $stop('This page has been open too long. Reload it and upload again.');

$up = $_FILES['gif'] ?? null;
if (!is_array($up) || is_array($up['error'] ?? null) || (int)($up['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) $stop('Choose a GIF to upload.');
if (in_array((int)$up['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int)$up['size'] > ADS_UPLOAD_MAX) $stop("That file is too big. The limit is {$cap}.");
if ((int)$up['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string)$up['tmp_name'])) $stop('The upload did not arrive. Try again.');
$gif = (string)file_get_contents((string)$up['tmp_name']);
$facts = ads_gif_facts($gif);
if ($facts === null) $stop('That file is not a GIF. Export it as a GIF and upload that.');

$level = isset(ads_shrink_levels()[(string)($_POST['level'] ?? '')]) ? (string)$_POST['level'] : 'fit';
set_time_limit(600);
$r = ads_gif_shrink($gif, $level);
if ($r === null) $stop('The GIF could not be compressed. Try again in a minute.');

// "VD_Summer-Ad.gif" → "VD_Summer-Ad_small.gif"; the letters, digits, dots, dashes and underscores of her own name are kept.
$base = preg_replace('/\.gif$/i', '', basename(str_replace('\\', '/', (string)($up['name'] ?? ''))));
$base = trim((string)preg_replace('/[^A-Za-z0-9._-]+/', '-', $base), '-.');
$name = mb_substr($base !== '' ? $base : 'ad', 0, 80) . '_small.gif';
if ($r['changed']) social_keep_copy($ctx, $name, $r['gif']);

header('Content-Type: image/gif');
header('Content-Length: ' . strlen($r['gif']));
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('X-Ad-Before: ' . $r['before']);
header('X-Ad-After: ' . $r['bytes']);
header('X-Ad-Size: ' . $facts['w'] . 'x' . $facts['h']);
header('X-Ad-Frames: ' . $facts['frames']);
header('X-Ad-How: ' . $r['how']);
header('X-Ad-Fits: ' . ($r['fits'] ? '1' : '0'));
header('X-Ad-Changed: ' . ($r['changed'] ? '1' : '0'));
header('X-Ad-Name: ' . $name);
echo $r['gif'];
