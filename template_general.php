<?php
/**
 * template_general.php — General Social on the admin side (2026-10-28): the
 * portal's tool (portal/general.php; inc/social_body.php with $sp_general,
 * the same form, script and endpoints) for the admin THEMSELVES, no agent
 * (Nikki: it should not depend on choosing one). The endpoints run in
 * social_context() with ?preview=admin: a synthetic account with id 0, the
 * uploads the admin's own (keyed by users.id anyway), the download kept
 * under CREATIVES_DIR/social/admin-<user id>/. Admins only. See
 * templates.php and inc/admin_tool_shell.php. Its chooser's Listing Photos tab
 * (2026-12-23) takes any Mont Haus listing's photos: ?listing= below.
 */
require_once __DIR__ . '/inc/social.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_login();
require_role('admin');
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

// ?listing=<id>: that Mont Haus listing's photos, for the chooser's Listing Photos tab (2026-12-23; remembered in the
// session, so a posted one can be checked by social_post_from_request()). As market_snapshot.php has it.
require_once __DIR__ . '/inc/plan.php';   // plan_listings(), plan_listing_tiles()
if (isset($_GET['listing'])) {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $l = plan_listings($conn)[(string)$_GET['listing']] ?? null;
    echo json_encode(['photos' => $l ? array_values(plan_listing_tiles($l)) : []], JSON_UNESCAPED_SLASHES);
    exit;
}

$_GET['preview'] = 'admin';
$ctx = social_context($conn);
social_gate();
$listings   = [];
$sp_general = true;
$sp_from     = array_map(fn($l) => ['id' => (string)$l['id'], 'label' => ((string)$l['address'] !== '' ? (string)$l['address'] : 'Address withheld') . ', ' . (string)$l['city'] . (!empty($l['closed']) ? ' (' . social_status_words((string)$l['status']) . ')' : '')], array_values(plan_listings($conn)));
$sp_from_url = '/template_general.php';
$templates  = social_templates_offered();
$themes     = social_themes();
$labels     = social_labels();
$styles     = social_line_styles();
$defaults   = social_line_defaults();
$render_url = social_url($ctx, '/portal/social_render.php');
$export_url = social_url($ctx, '/portal/social_export.php');
$photos_url = social_url($ctx, '/portal/social_photos.php');
$upload_url = social_url($ctx, '/portal/social_upload.php');
$next_sat   = (new DateTimeImmutable('next saturday'))->format('Y-m-d');
$line_names = ['Text 1', 'Text 2', 'Text 3', 'Text 4'];

admin_tool_header([
    'title'   => 'General Social',
    'hint'    => 'A post, square or story that is not about a listing: a stock photo or your own, the text lower left or centered, the logo where you want it.',
    'actions' => '<a class="btn btn-outline btn-sm" href="social_media.php"><i class="ti ti-brand-instagram"></i> Social Media</a>'
               . '<a class="btn btn-outline btn-sm" href="agents.php"><i class="ti ti-users"></i> Agent Roster</a>',
    'styles'  => ['/assets/css/social.css'],
]);
include __DIR__ . '/inc/social_body.php';
admin_tool_footer();
