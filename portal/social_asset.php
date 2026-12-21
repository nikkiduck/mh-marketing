<?php
/**
 * portal/social_asset.php — one of the agent's uploaded photos.
 * GET ?id=<hex>&w=400|1600 → image/jpeg (400 = the thumbnail). Only files
 * under THIS account's upload folder are ever served (social_upload_file()).
 * GET ?pocket=<id>&w=400|1600 → the photo of one of THIS account's pocket
 * listings, as the templates use it (social_pocket_copy(); the id is looked
 * up among the context's own, so another account's is a 404). 2026-12-21.
 * See inc/social.php.
 */
require_once __DIR__ . '/../inc/social.php';

$ctx = social_context($conn);   // or the admin's own context with ?preview=admin (2026-10-28)
social_gate();

$id = (string)($_GET['id'] ?? '');
$w  = (int)($_GET['w'] ?? 1600);
if (isset($_GET['pocket'])) {
    $p = social_pocket_rows($conn, $ctx)[(int)$_GET['pocket']] ?? null;
    $f = $p ? (social_pocket_copy($p, $w) ?? social_pocket_original($p)) : null;   // the photo as uploaded when no copy can be made
} else {
    $f = social_upload_file($ctx, $id, $w <= 400);
}
if (!$f) { http_response_code(404); header('Content-Type: text/plain'); echo 'Not found'; exit; }

header('Content-Type: ' . (preg_match('/\.(png|gif)$/i', $f, $m) ? 'image/' . strtolower($m[1]) : 'image/jpeg'));
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($f));
header('Cache-Control: private, max-age=86400');
header('X-Robots-Tag: noindex');
readfile($f);
