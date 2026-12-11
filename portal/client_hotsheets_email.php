<?php
/**
 * portal/client_hotsheets_email.php?id=N: a Client Hot Sheet's email as it
 * would go out today (2026-12-11), in a tab of its own. The website builds
 * it (its _hot_sheet_email.php): this is the test copy, with plain links and
 * no unsubscribe, shown as a first email (no "new" or "changed" counts).
 * Nothing is sent or recorded. Super admin only for now (chs_gate()).
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/client_hotsheets.php';

$ctx = portal_context($conn);
chs_gate();
$slug = (string)($ctx['acct']['slug'] ?? '');
$r = $slug === '' ? ['error' => 'A Hot Sheet belongs to one agent.']
   : chs_call([], ['action' => 'email_preview', 'agent' => $slug, 'id' => (int)($_GET['id'] ?? 0)], 30);
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
if (isset($r['error']) || empty($r['html'])) {
    http_response_code(isset($r['error']) ? 400 : 502);
    header('Content-Type: text/plain; charset=utf-8');
    echo (string)($r['error'] ?? 'The preview did not load.');
    exit;
}
header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; img-src https: data:; style-src 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com");
echo $r['html'];
