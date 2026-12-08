<?php
/**
 * portal/own_logo.php — a person's own logo for the templates (inc/own_logo.php).
 *
 *   GET                                  → the logo itself (the person signed in)
 *   POST logo (a file) + csrf_token      → JSON {ok, src}
 *   POST remove=1 + csrf_token           → JSON {ok}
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
    if (!empty($_POST['remove'])) { ownlogo_remove($ctx); $json(['ok' => true]); }
    $r = ownlogo_store($ctx, (array)($_FILES['logo'] ?? []));
    if (!empty($r['error'])) $json($r, 400);
    $json(['ok' => true, 'src' => ownlogo_url($ctx)]);
}

$lg = ownlogo($ctx);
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
