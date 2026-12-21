<?php
/**
 * portal/brochure.php — Multi-Page Brochure (Nikki, 2026-12-12): a landscape
 * Letter PDF of one of the agent's listings, built from pages of seven
 * designs. inc/brochure.php has the rules, inc/brochure_render.php the page
 * designs, inc/brochure_body.php the form and its script. Photos and uploads
 * come through the Instagram tool's endpoints, as the Listing Flyer's do. A
 * brochure is saved as a Saved Design (?open=<id> puts one back).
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
$details_ai  = video_ai_enabled();   // the Details page written from the listing (inc/brochure_ai.php)
$br_saved   = design_opened($ctx, 'brochure');

$qr_by_listing = [];
foreach ($listings as $l) $qr_by_listing[$l['id']] = array_map(fn($o) => $o[0], flyer_qr_options($conn, $ctx, $l));

portal_header($ctx, 'Multi-Page Brochure', 'social');
?>
<link rel="stylesheet" href="/assets/css/social.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/social.css') ?>">
<link rel="stylesheet" href="/assets/css/flyer.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/flyer.css') ?>">
<link rel="stylesheet" href="/assets/css/brochure.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/brochure.css') ?>">
  <p class="pt-soon">Print Templates</p>
  <h1 class="pt-h1">Multi-Page Brochure</h1>
  <p class="pt-lead">A printed brochure of one of your listings, Letter size, landscape. Add pages, choose a design for each, pick its photos, check the text, and download the PDF. Save it to come back later.</p>
  <p class="tp-back"><a href="<?= ph(portal_url($ctx, '/portal/templates_print.php')) ?>">‹ Back to Print Templates</a></p>
<?php include __DIR__ . '/../inc/brochure_body.php';
portal_footer();
