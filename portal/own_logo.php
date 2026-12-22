<?php
/**
 * portal/own_logo.php — a person's own logos for the templates (inc/own_logo.php),
 * kept in the account's Content Library (inc/library.php).
 *
 *   GET ?id=<logo>                       → that logo (none = the first one added)
 *   POST logo (a file) + csrf_token      → JSON {ok, id, logos}: it is added
 *   POST remove=<logo> + csrf_token      → JSON {ok, logos}
 * `logos` is every logo the person is offered now: [{id, src, name}].
 */
require_once __DIR__ . '/../inc/social.php';
require_once __DIR__ . '/../inc/own_logo.php';

$ctx = social_context($conn);
social_gate();
$json = function (array $a, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($a);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!portal_csrf_ok()) $json(['error' => 'That page had been open too long. Reload it and try again.'], 400);
    if (!empty($_POST['remove'])) {
        if (!ownlogo_remove($ctx, (string)$_POST['remove'])) $json(['error' => 'That logo was not found.'], 404);
        $json(['ok' => true, 'logos' => ownlogos_public($ctx)]);
    }
    $r = ownlogo_store($ctx, (array)($_FILES['logo'] ?? []));
    if (!empty($r['error'])) $json($r, 400);
    $json(['ok' => true, 'id' => $r['id'], 'logos' => ownlogos_public($ctx)]);
}

$id = (string)($_GET['id'] ?? '');
$lg = $id !== '' ? (ownlogos($ctx)[$id] ?? null) : ownlogo($ctx);
if (!$lg) { http_response_code(404); exit; }
while (ob_get_level()) ob_end_clean();
// An SVG is only ever shown as a picture; these keep it from running anything if it is opened by its address.
header('Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; sandbox');
header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . OWNLOGO_TYPES[$lg['ext']]);
header('Content-Length: ' . filesize($lg['file']));
header('Cache-Control: private, max-age=86400');
header('X-Robots-Tag: noindex');
readfile($lg['file']);
