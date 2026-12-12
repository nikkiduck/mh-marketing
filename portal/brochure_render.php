<?php
/**
 * portal/brochure_render.php — the multi-page brochure as HTML for the
 * preview frame. POST (the builder form, with csrf_token) → text/html, the
 * same document brochure_export.php prints. See inc/brochure.php.
 */
require_once __DIR__ . '/../inc/brochure.php';

$ctx = portal_context($conn);
social_gate();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !portal_csrf_ok()) {
    http_response_code(400);
    echo brochure_placeholder_html('That page had been open too long. Please reload it.');
    exit;
}
$b = brochure_from_request($conn, $ctx, $_POST);
echo is_string($b) ? brochure_placeholder_html($b) : brochure_render($b);
