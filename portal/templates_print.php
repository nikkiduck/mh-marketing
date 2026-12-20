<?php
/**
 * portal/templates_print.php — Print Templates (Nikki, 2026-12-20: its own
 * page, "Saved Designs for print should be only in this section"): a card
 * for each print template (portal/flyer.php with its three layouts,
 * leave_behind.php, brochure.php) and, under them, the saved flyers,
 * brochures and leave-behinds (inc/designs.php, DESIGN_PRINT_TOOLS). The
 * social ones are on portal/templates_social.php.
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/social.php';
require_once __DIR__ . '/../inc/designs.php';

$ctx = portal_context($conn);
social_gate();
if (!tpl_flow($ctx)) { header('Location: ' . portal_url($ctx, '/portal/templates.php')); exit; }
$csrf = (string)$_SESSION['csrf_token'];
$u = fn(string $page, array $q = []) => portal_url($ctx, '/portal/' . $page, $q);
$tp_items = design_list_for($ctx, true);
$tp_none = 'A flyer or brochure you save for later shows here.';
$tp_print = [
    ['Listing Flyer', $u('flyer.php'), 'A printed letter-sized flyer for a window or a sign: up to six photos, the details, your contact info and a QR code. Download the PDF.', 'Make a flyer ›'],
    ['One-Page Brochure', $u('flyer.php', ['layout' => 'brochure']), 'A single-sided brochure of a listing: three photos, the details and the full description, with your contact info and a QR code. Download the PDF.', 'Make a brochure ›'],
    ['Two-Page Brochure', $u('flyer.php', ['layout' => 'twopage']), 'A front and a back: up to seven photos, the details and the full description, with your contact info and a QR code on both sides. Download the PDF.', 'Make a brochure ›'],   // 2026-12-11
    ['Listing Leave-Behind', $u('leave_behind.php'), 'A two-sided landscape sheet: a full photo on the front, and the description, the details, your contact info and a QR code on the back. Save it and come back to it. Download the PDF.', 'Make a leave-behind ›'],   // 2026-12-14
    ['Multi-Page Brochure', $u('brochure.php'), 'A landscape brochure built from pages: a cover, full-page photos, photos with text, a details page and a closing page with your contact info and a QR code. Save it and come back to it. Download the PDF.', 'Build a brochure ›'],   // 2026-12-12
];

portal_header($ctx, 'Print Templates', 'social');
?>
<link rel="stylesheet" href="/assets/css/social.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/social.css') ?>">
  <h1 class="pt-h1">Print Templates</h1>
  <p class="pt-lead">Flyers and brochures of your listings, as a PDF ready to print.</p>
  <p class="tp-back"><a href="<?= ph($u('templates.php')) ?>">‹ Templates</a></p>
  <div class="pt-cards">
    <?php foreach ($tp_print as [$title, $href, $sub, $go]): ?>
    <a class="pt-card" href="<?= ph($href) ?>">
      <h2 class="pt-card-h"><?= ph($title) ?></h2>
      <p class="pt-card-sub"><?= ph($sub) ?></p>
      <span class="pt-card-go"><?= ph($go) ?></span>
    </a>
    <?php endforeach; ?>
  </div>

<?php include __DIR__ . '/../inc/templates_saved.php';
portal_footer();
