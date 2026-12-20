<?php
/**
 * portal/leave_behind.php — Listing Leave-Behind (Nikki, 2026-12-14, an
 * agent's request): a two-sided landscape Letter sheet of one listing. The
 * front is the Multi-Page Brochure's Cover; the back is its own design
 * (`back` in inc/brochure_render.php): the description, the details lists,
 * up to three photos and the closing strip (address, price, agent, QR code).
 * It IS the Multi-Page Brochure's form with two fixed pages
 * (inc/brochure_body.php, $br_kind = 'leave'), and shares its preview,
 * export and Details writer; portal/brochure_shorten.php shortens the
 * description. Saved as a Saved Design, tool `leave`.
 */
require_once __DIR__ . '/../inc/brochure.php';
require_once __DIR__ . '/../inc/brochure_ai.php';

$ctx = portal_context($conn);
social_gate();

$listings   = array_values(social_listings($conn, $ctx));
$agent      = flyer_agent($conn, $ctx);
$render_url = portal_url($ctx, '/portal/brochure_render.php');
$export_url = portal_url($ctx, '/portal/brochure_export.php');
$photos_url = portal_url($ctx, '/portal/social_photos.php');
$upload_url = portal_url($ctx, '/portal/social_upload.php');
$save_url   = portal_url($ctx, '/portal/design_saved.php');
$details_url = portal_url($ctx, '/portal/brochure_details.php');
$shorten_url = portal_url($ctx, '/portal/brochure_shorten.php');
$details_ai  = video_ai_enabled();
$br_saved   = design_opened($ctx, 'leave');
$br_kind    = 'leave';

$qr_by_listing = [];
foreach ($listings as $l) $qr_by_listing[$l['id']] = array_map(fn($o) => $o[0], flyer_qr_options($conn, $ctx, $l));

portal_header($ctx, 'Listing Leave-Behind', 'social');
?>
<link rel="stylesheet" href="/assets/css/social.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/social.css') ?>">
<link rel="stylesheet" href="/assets/css/flyer.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/flyer.css') ?>">
<link rel="stylesheet" href="/assets/css/brochure.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/brochure.css') ?>">
  <p class="pt-soon">Print Templates</p>
  <h1 class="pt-h1">Listing Leave-Behind</h1>
  <p class="pt-lead">A two-sided sheet of one of your listings, Letter size, landscape: a full photo on the front, and the description, the details and your contact info on the back. Save it to come back later.</p>
  <p class="tp-back"><a href="<?= ph(portal_url($ctx, '/portal/templates_print.php')) ?>">‹ Back to Print Templates</a></p>
<?php include __DIR__ . '/../inc/brochure_body.php';
portal_footer();
