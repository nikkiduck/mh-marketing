<?php
/**
 * portal/design_page.php — a saved PRINT design's first page as HTML, for
 * its card on the Print Templates page (Nikki, 2026-12-20: "an actual
 * scaled down image of the item proportionally"; the card had the first
 * photo, cut tall, which looked nothing like the brochure). GET ?id=<design>
 * → text/html: the document the builder's preview shows, drawn from the
 * saved form by the same renderer (flyer_render() / brochure_render()). The
 * card shows it in a frame scaled to the card and cut to one page
 * (inc/templates_saved.php). Nothing is stored: the card is always what the
 * design would print now.
 */
require_once __DIR__ . '/../inc/brochure.php';   // flyer.php, designs.php with it

$ctx = portal_context($conn);
social_gate();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex');

$d = design_read($ctx, (string)($_GET['id'] ?? ''));
if (!$d || !design_is_print($d['tool'])) { http_response_code(404); echo brochure_placeholder_html(''); exit; }
$form = $d['form'];
// The listing's photos have to be known to this session before a picked one is drawn (the builder's photo list does the same).
$l = social_listing($conn, $ctx, (string)($form['listing'] ?? ''));
if ($l && empty($_SESSION['social_photos'][$l['id']])) social_photos((string)$l['market'], (string)$l['listing_key']);

if ($d['tool'] === 'flyer') {
    $p = flyer_post_from_request($conn, $ctx, $form);
    $html = is_string($p) ? flyer_placeholder_html('This listing is no longer one of yours.') : flyer_render($p);
} else {
    $b = brochure_from_request($conn, $ctx, $form);
    $html = is_string($b) ? brochure_placeholder_html('This listing is no longer one of yours.') : brochure_render($b);
}
session_write_close();
// A picture, not a page: nothing scrolls, and the grey between pages is not seen (the card cuts to the first).
echo str_replace('</head>', '<style>html{overflow:hidden}</style></head>', $html);
