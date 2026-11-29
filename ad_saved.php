<?php
/**
 * ad_saved.php — the Digital Ads page's saved ads (Nikki, 2026-11-29: "saving
 * an ad for editing later. That would help me out a lot"). Super admin only.
 * See "Saved ads" in inc/ads.php.
 *
 *   GET                                          → JSON {saved: [{id, name, saved, listing, label, here, slides, thumb}]}, newest first
 *   GET ?id=<id>                                 → JSON {id, name, saved, data}
 *   POST data=<JSON> [+ id] [+ name] + csrf_token → saved (a new one, or over the one named); JSON {id, saved: [...]}
 *   POST delete=<id> + csrf_token                → JSON {saved: [...]}
 *
 * What is saved is the form as the page holds it, not a GIF: opening one
 * fills the form again, and the ad is made from it as from any other.
 */
require_once __DIR__ . '/inc/ads.php';

$ctx = plan_gate($conn);
session_write_close();
$json = function (array $a, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!portal_csrf_ok()) $json(['error' => 'That page had been open too long. Reload it and try again.'], 400);
    if (isset($_POST['delete'])) { ads_saved_delete($ctx, (string)$_POST['delete']); $json(['saved' => ads_saved_list($conn, $ctx)]); }
    $raw = (string)($_POST['data'] ?? '');
    $data = strlen($raw) <= ADS_SAVED_MAX_BYTES ? json_decode($raw, true) : null;
    if (!is_array($data)) $json(['error' => 'That could not be saved. Please try again.'], 400);
    $id = ads_saved_write($conn, $ctx, (string)($_POST['id'] ?? ''), (string)($_POST['name'] ?? ''), $data);
    if ($id === null) $json(['error' => 'That could not be saved. Please try again.'], 500);
    $json(['id' => $id, 'saved' => ads_saved_list($conn, $ctx)]);
}

if (isset($_GET['id'])) {
    $s = ads_saved_read($ctx, (string)$_GET['id']);
    $json($s ?? ['error' => 'That saved ad is no longer here.'], $s ? 200 : 404);
}
$json(['saved' => ads_saved_list($conn, $ctx)]);
