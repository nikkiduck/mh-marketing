<?php
/**
 * portal/brochure_details.php — the Multi-Page Brochure's Details page,
 * written from the listing (see inc/brochure_ai.php).
 *
 *   POST listing=<id> + csrf_token
 *   → JSON {ok, lists: [{heading, items: [...]}, ...]} (up to four), or {error}.
 */
require_once __DIR__ . '/../inc/brochure.php';
require_once __DIR__ . '/../inc/brochure_ai.php';

$ctx = portal_context($conn);
social_gate();
$json = function (array $a, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($a, JSON_UNESCAPED_UNICODE);
    exit;
};
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !portal_csrf_ok()) $json(['error' => 'That page had been open too long. Reload it and try again.'], 400);
if (!video_ai_enabled()) $json(['error' => 'Writing from the listing is not switched on.'], 400);

$listing = social_listing($conn, $ctx, (string)($_POST['listing'] ?? ''));
if (!$listing) $json(['error' => 'Choose a listing first.'], 400);
if (!empty($listing['pocket'])) $json(['error' => 'A pocket listing has no MLS details to write from. Type the lists in.'], 422);   // nothing to draw on but its address (2026-12-21)
if (brochure_ai_used($ctx) >= BROCHURE_AI_DAILY) $json(['error' => 'You have used today\'s ' . BROCHURE_AI_DAILY . ' writing requests. They are back tomorrow; the lists can still be typed in.'], 429);

// What the session holds is read before the long request, then the session is let go so the page's preview is not kept waiting.
$facts = video_listing_facts($listing);
session_write_close();

try { $lists = brochure_ai_details($facts); }
catch (RuntimeException $e) { $json(['error' => $e->getMessage()], 422); }

brochure_ai_used($ctx, true);
$json(['ok' => true, 'lists' => $lists]);
