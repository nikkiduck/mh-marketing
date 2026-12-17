<?php
/**
 * template_brochure.php — the Multi-Page Brochure and the Listing
 * Leave-Behind (?kind=leave) on the admin side (Nikki, 2026-12-16: the cards
 * had opened the agent's portal in preview, and she was "no longer working
 * and saving as my admin self"). The portal's own form
 * (inc/brochure_body.php, the same script and endpoints) in the admin frame
 * for the agent chosen in the picker, as template_flyer.php is for the
 * flyers: ?agent=<marketing account id>, and the endpoints act on that agent
 * through ?preview=. What is saved is the admin's own Saved Design (it
 * records the agent it was made for) and is listed on digital_print.php;
 * ?open=<id> puts one back and chooses its agent. Admins only.
 */
require_once __DIR__ . '/inc/brochure.php';
require_once __DIR__ . '/inc/brochure_ai.php';
require_once __DIR__ . '/inc/designs.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_login();
require_role('admin');
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$agents   = social_agent_choices($conn);
$agent_id = (int)($_GET['agent'] ?? 0);
$br_saved = design_admin_opened(['brochure', 'leave']);
if ($br_saved && !isset($agents[$agent_id])) $agent_id = $br_saved['agent'];   // a saved one opens for the agent it was made for
if (!isset($agents[$agent_id])) $agent_id = 0;
$br_kind  = ($br_saved ? $br_saved['tool'] === 'leave' : ($_GET['kind'] ?? '') === 'leave') ? 'leave' : '';
$br_title = $br_kind === 'leave' ? 'Listing Leave-Behind' : 'Multi-Page Brochure';

$ctx = null;
if ($agent_id) {
    $_GET['preview'] = $agent_id;          // the chosen agent's account, as the eye icon does
    $ctx = portal_context($conn);
    social_gate();
    $listings    = array_values(social_listings($conn, $ctx));
    $agent       = flyer_agent($conn, $ctx);
    $render_url  = portal_url($ctx, '/portal/brochure_render.php');
    $export_url  = portal_url($ctx, '/portal/brochure_export.php');
    $photos_url  = portal_url($ctx, '/portal/social_photos.php');
    $upload_url  = portal_url($ctx, '/portal/social_upload.php');
    $save_url    = portal_url($ctx, '/portal/design_saved.php');
    $details_url = portal_url($ctx, '/portal/brochure_details.php');
    $shorten_url = portal_url($ctx, '/portal/brochure_shorten.php');
    $details_ai  = video_ai_enabled();
    $br_saved_where = 'It is under Saved on the Digital + Print page.';
    $qr_by_listing = [];
    foreach ($listings as $l) $qr_by_listing[$l['id']] = array_map(fn($o) => $o[0], flyer_qr_options($conn, $ctx, $l));
    $tp_no_listings = 'We do not see any live listings under ' . htmlspecialchars($ctx['acct']['agent_name'], ENT_QUOTES, 'UTF-8') . '\'s name in the feed.';
}

admin_tool_header([
    'title'   => $br_title,
    'hint'    => $br_kind === 'leave'
        ? 'A two-sided sheet of one of the agent\'s listings, Letter size, landscape: a full photo on the front, and the description, the details and their contact info on the back.'
        : 'A printed brochure of one of the agent\'s listings, Letter size, landscape. Add pages, choose a design for each, pick its photos, check the text, and download the PDF.',
    'actions' => '<a class="btn btn-outline btn-sm" href="digital_print.php' . ($agent_id ? '?agent=' . $agent_id : '') . '"><i class="ti ti-ad-2"></i> Digital + Print</a>'
               . '<a class="btn btn-outline btn-sm" href="agents.php"><i class="ti ti-users"></i> Agent Roster</a>',
    'styles'  => ['/assets/css/social.css', '/assets/css/flyer.css', '/assets/css/brochure.css'],
]);
admin_agent_picker($agents, $agent_id, 'template_brochure.php', array_filter(['kind' => $br_kind, 'open' => $br_saved['id'] ?? '']));
if ($ctx) {
    include __DIR__ . '/inc/brochure_body.php';
} else {
    echo '<div class="note">Choose an agent above to load their listings.</div>';
}
admin_tool_footer();
