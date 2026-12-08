<?php
/**
 * portal/asset.php — an agent's own creative: the image or PDF on one of
 * their advertising creatives, or the proof on one of their print orders.
 * docs/AGENT_PORTAL_PLAN.md section 5; sql/creatives_v1.sql.
 *
 *   asset.php?asset=12[&thumb=1|&dl=1]   a creative on one of THEIR placements
 *   asset.php?order=42[&thumb=1|&dl=1]   the proof on one of THEIR orders
 *   asset.php?approval_file=7[&thumb=1|&dl=1]   a file sent for THEIR approval (portal/approvals.php)
 *
 * Takes an id only (never a path or a file name). The query itself is scoped
 * to the portal's scopes (the person and their teams, 2026-10-08), so an id
 * belonging to someone else finds no row and is a 404 with nothing in it. The admin creative.php asks "is this an
 * admin" instead; the two questions stay in two files on purpose, exactly as
 * receipt.php and portal/receipt.php do. Streaming (basename(), MIME
 * allowlist, nosniff, no-store) is mk_send_creative().
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/creatives.php';

$ctx  = portal_context($conn);
$in   = portal_scope_in($ctx);   // ints from the context, never the request
$aid  = (int)($_GET['asset'] ?? 0);
$oid  = (int)($_GET['order'] ?? 0);
$pid  = (int)($_GET['pocket'] ?? 0);   // a pocket listing's photo (sql/pocket_listings_v1.sql, 2026-10-14)
$fid  = (int)($_GET['approval_file'] ?? 0);   // a file sent for their approval (sql/approvals_v1.sql, 2026-11-29)

$row = null;
if ($aid > 0 && mk_column_exists($conn, 'marketing_campaign_assets', 'image_file')) {
    $st = $conn->prepare("SELECT a.image_file, a.image_orig_name, a.image_thumb
                            FROM marketing_campaign_assets a
                            JOIN marketing_campaigns c ON c.id = a.campaign_id
                           WHERE a.id = ?
                             AND (c.intake_id IN ({$in})
                                  -- a month ad shared among agents: the art is on the ad their own row's split_group names (2026-12-07)
                                  OR c.id IN (SELECT g FROM (SELECT split_group AS g FROM marketing_campaigns
                                                              WHERE intake_id IN ({$in}) AND buy_id IS NOT NULL AND split_group IS NOT NULL) x))
                           LIMIT 1");
    $st->bind_param('i', $aid);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
} elseif ($oid > 0 && mk_column_exists($conn, 'marketing_collateral_orders', 'proof_file')) {
    $st = $conn->prepare("SELECT proof_file, proof_orig_name, proof_thumb
                            FROM marketing_collateral_orders WHERE id = ? AND intake_id IN ({$in}) LIMIT 1");
    $st->bind_param('i', $oid);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
} elseif ($pid > 0 && mk_table_exists($conn, 'pocket_listings')) {
    $st = $conn->prepare("SELECT photo_file, photo_orig_name, photo_thumb
                            FROM pocket_listings WHERE id = ? AND intake_id IN ({$in}) LIMIT 1");
    $st->bind_param('i', $pid);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
} elseif ($fid > 0 && mk_table_exists($conn, 'approvals')) {
    // Theirs or their team's, and never a round that is still the sender's draft (an admin's preview sees those too).
    $st = $conn->prepare("SELECT f.file AS image_file, f.orig_name AS image_orig_name, f.thumb AS image_thumb, f.round AS f_round, a.round, a.status
                            FROM approval_files f JOIN approvals a ON a.id = f.approval_id
                           WHERE f.id = ? AND a.intake_id IN ({$in}) LIMIT 1");
    $st->bind_param('i', $fid);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    if ($row && (int)$row['f_round'] > ((int)$row['round'] - ($row['status'] === 'draft' && !$ctx['preview'] ? 1 : 0))) $row = null;
}
$file  = (string)($row['image_file'] ?? $row['proof_file'] ?? $row['photo_file'] ?? '');
$name  = (string)($row['image_orig_name'] ?? $row['proof_orig_name'] ?? $row['photo_orig_name'] ?? '');
$tfile = (string)($row['image_thumb'] ?? $row['proof_thumb'] ?? $row['photo_thumb'] ?? '');
if ($file === '') { http_response_code(404); exit('That file could not be found.'); }

$thumb = !empty($_GET['thumb']);
if ($thumb && $tfile === '') { http_response_code(404); exit('That file could not be found.'); }
mk_send_creative($thumb ? $tfile : $file, $thumb ? null : $name, !empty($_GET['dl']) && !$thumb);
