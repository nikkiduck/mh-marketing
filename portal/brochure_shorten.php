<?php
/**
 * portal/brochure_shorten.php — the Listing Leave-Behind's description,
 * shortened to fit its Back page (see inc/brochure_ai.php).
 *
 *   POST listing=<id> + text=<the description as it stands> + max=<characters> + csrf_token
 *   → JSON {ok, text}, or {error}.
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
if (!video_ai_enabled()) $json(['error' => 'Shortening is not switched on.'], 400);
if (!social_listing($conn, $ctx, (string)($_POST['listing'] ?? ''))) $json(['error' => 'Choose a listing first.'], 400);
$text = trim((string)($_POST['text'] ?? ''));
if ($text === '') $json(['error' => 'There is no description to shorten.'], 400);
if (brochure_ai_used($ctx) >= BROCHURE_AI_DAILY) $json(['error' => 'You have used today\'s ' . BROCHURE_AI_DAILY . ' writing requests. They are back tomorrow; the description can still be shortened by hand.'], 429);
$max = (int)($_POST['max'] ?? 0) ?: BROCHURE_BACK_ROOM[0];
session_write_close();   // the long request does not keep the page's preview waiting

try { $out = brochure_ai_shorten($text, $max); }
catch (RuntimeException $e) { $json(['error' => $e->getMessage()], 422); }

brochure_ai_used($ctx, true);
$json(['ok' => true, 'text' => $out]);
