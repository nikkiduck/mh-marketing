<?php
/**
 * market_snapshot.php — the Market Snapshot builder on the admin side
 * (2026-10-18), for admins whose login has no linked agent account. The same
 * body as the portal's Templates > Market Snapshot (inc/market_post_body.php)
 * under the admin header; the preview and the PNG come from the portal's
 * endpoints, called with ?preview=admin (market_gate(): the admin's own
 * social context, so a background can be one of the admin's own photos).
 * ?market=aspen&month=2026-09 preselects, and ?ptype=TC the property type
 * (the Weekly Plans slide links, 2026-11-09). See inc/market.php. Reached from
 * templates.php (the admin Templates page) and the Market Report.
 */
require_once __DIR__ . '/inc/market.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';   // the admin page frame, shared with the template tools (2026-10-21)
require_login();
require_role('admin');
require_once __DIR__ . '/inc/plan.php';   // plan_listings(), plan_listing_tiles(): the chooser's Listing Photos tab (2026-12-16)
// ?listing=<id>: that Mont Haus listing's photos, for the Listing Photos tab (remembered in the session, so a posted one can be checked).
if (isset($_GET['listing'])) {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $l = plan_listings($conn)[(string)$_GET['listing']] ?? null;
    echo json_encode(['photos' => $l ? array_values(plan_listing_tiles($l)) : []], JSON_UNESCAPED_SLASHES);
    exit;
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$months = market_months();
$month  = market_pick_month((string)($_GET['month'] ?? ''));
$data   = $month !== '' ? market_load($month) : null;
if ($data) market_attach_feed($data);   // the feed towns join the Location list
$market = market_card_key((string)($_GET['market'] ?? ''), $data ?? []);   // a card key, or a market id from the report's links
$ptype  = (string)($_GET['ptype'] ?? 'SF') === 'TC' ? 'TC' : 'SF';          // Weekly Plans' slide links carry the property type (2026-11-09)
$stock  = social_stock();
// The admin's own photos (2026-12-01; Nikki: "the ability to upload our own photo for the market stats background"): the
// uploads of the plan tools and the Instagram tool, through the admin's own social context (?preview=admin on each call).
$_GET['preview'] = 'admin';
$ctx = social_context($conn);
unset($_GET['preview']);
$uploads      = social_uploads($ctx);
$upload_url   = social_url($ctx, '/portal/social_upload.php');
$delete_url   = social_url($ctx, '/portal/social_delete.php');
$upload_thumb = fn(string $id) => social_upload_url($ctx, $id, 400);
$mp_listings = array_map(fn($l) => ['id' => (string)$l['id'], 'label' => ((string)$l['address'] !== '' ? (string)$l['address'] : 'Address withheld') . ', ' . (string)$l['city'] . (!empty($l['closed']) ? ' (' . social_status_words((string)$l['status']) . ')' : '')], array_values(plan_listings($conn)));
$mp_listing_url = '/market_snapshot.php';
$board_names = [];   // the picker's groups, from the month's boards.json
foreach (($data['boards'] ?? []) as $b) $board_names[(string)$b['market']] = (string)$b['name'];
$csrf   = (string)$_SESSION['csrf_token'];
$render_url = social_url($ctx, '/portal/market_render.php');
$export_url = social_url($ctx, '/portal/market_export.php');
$report_url = '/market_report.php' . ($month !== '' ? '?m=' . rawurlencode($month) : '');

admin_tool_header([
    'title'   => 'Market Snapshot',
    'hint'    => "One place's month on an Instagram card, from the Market Report's figures. Agents have the same tool under Templates on their portal.",
    'actions' => '<a class="btn btn-outline btn-sm" href="social_media.php"><i class="ti ti-brand-instagram"></i> Social Media</a>'
               . '<a class="btn btn-outline btn-sm" href="' . htmlspecialchars($report_url, ENT_QUOTES) . '"><i class="ti ti-chart-bar"></i> Market Report</a>'
               . '<a class="btn btn-outline btn-sm" href="agents.php"><i class="ti ti-users"></i> Agent Roster</a>',
]);
?>
    <?php if ($month === ''): ?>
      <div class="note"><strong>No market data on file yet.</strong> The cards appear once a month's figures are published to <code>inc/market_data/</code>.</div>
    <?php else: include __DIR__ . '/inc/market_post_body.php'; endif; ?>
<?php admin_tool_footer();
