<?php
/**
 * portal/library_do.php — the Content Library page's changes to one thing
 * (inc/library.php). POST, csrf_token, JSON back:
 *
 *   action=rename  kind, id, name            → {ok, name}
 *   action=move    kind, id, to=<a library>  → {ok}
 *   action=remove  kind, id                  → {used: n}: how many saved designs
 *                  and videos use it; nothing is removed
 *   action=remove  kind, id, sure=1          → {ok}
 *
 * kind is photos | logos | video. Only a thing in a library this person reads
 * is touched (lib_owners()); an admin names an account's with ?lib=a{id}.
 * Adding is done by the stores' own endpoints: social_upload.php (a photo),
 * own_logo.php (a logo), library_video.php (a clip).
 */
require_once __DIR__ . '/../inc/social.php';

$ctx = social_context($conn);   // or the admin's own context with ?preview=admin
social_gate();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$out = function (array $a, int $code = 200): never { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !portal_csrf_ok()) $out(['error' => 'That page had been open too long. Please reload it and try again.'], 400);
$kind = (string)($_POST['kind'] ?? '');
$id   = (string)($_POST['id'] ?? '');
if (!isset(LIB_KINDS[$kind]) || !lib_id_ok($id)) $out(['error' => 'That was not found.'], 404);

switch ((string)($_POST['action'] ?? '')) {
    case 'rename':
        $name = lib_name((string)($_POST['name'] ?? ''));
        if ($name === '') $out(['error' => 'Give it a name.'], 422);
        if (!lib_rename($ctx, $kind, $id, $name)) $out(['error' => 'That was not found.'], 404);
        $out(['ok' => true, 'name' => $name]);
    case 'move':
        if (!lib_move($ctx, $kind, $id, (string)($_POST['to'] ?? ''))) $out(['error' => 'That could not be moved.'], 422);
        $out(['ok' => true]);
    case 'remove':
        if (empty($_POST['sure'])) $out(['used' => lib_used($id)]);   // asked first, so the page can say what will lose it
        if (!lib_remove($ctx, $kind, $id)) $out(['error' => 'That was not found.'], 404);
        $out(['ok' => true]);
}
$out(['error' => 'Unknown request.'], 400);
