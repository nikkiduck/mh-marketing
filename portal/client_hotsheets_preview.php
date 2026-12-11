<?php
/**
 * portal/client_hotsheets_preview.php: what the filter on the Client Hot
 * Sheets form finds right now (2026-12-10). The form posts itself here as it
 * changes; the website runs the filter and answers the count, the filter in
 * text and six listings. Nothing is saved. Super admin only for now
 * (chs_gate(), inc/client_hotsheets.php).
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/client_hotsheets.php';

$ctx = portal_context($conn);
chs_gate();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !portal_csrf_ok()) { http_response_code(400); echo json_encode(['error' => 'That page had been open too long. Please reload it.']); exit; }

$f = chs_read_form($_POST);
$r = chs_call([], ['action' => 'preview', 'mode' => $f['mode'], 'query' => $f['query']], 12);
if (isset($r['error'])) { echo json_encode(['error' => $r['error']]); exit; }
echo json_encode(['count' => (int)($r['count'] ?? 0), 'summary' => (string)($r['summary'] ?? ''), 'cards' => array_values((array)($r['cards'] ?? []))], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
