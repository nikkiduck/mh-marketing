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
// Short on purpose (Nikki, 2026-12-20: "just the short first part", not the photos, the QR code and the PDF on every one).
$tp_print = [
    ['Listing Flyer', $u('flyer.php'), 'A letter-sized flyer for a window or a sign.', 'Make a flyer ›'],
    ['One-Page Brochure', $u('flyer.php', ['layout' => 'brochure']), 'A single-sided brochure of a listing.', 'Make a brochure ›'],
    ['Two-Page Brochure', $u('flyer.php', ['layout' => 'twopage']), 'A brochure with a front and a back.', 'Make a brochure ›'],   // 2026-12-11
    ['Listing Leave-Behind', $u('leave_behind.php'), 'A two-sided landscape sheet.', 'Make a leave-behind ›'],   // 2026-12-14
    ['Multi-Page Brochure', $u('brochure.php'), 'A landscape brochure built from pages.', 'Build a brochure ›'],   // 2026-12-12
];

portal_header($ctx, 'Print Templates', 'social');
?>
<link rel="stylesheet" href="/assets/css/social.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/social.css') ?>">
  <h1 class="pt-h1">Print Templates</h1>
  <p class="pt-lead">Flyers and brochures of your listings, as a PDF ready to print.</p>
  <p class="tp-back"><a href="<?= ph($u('templates.php')) ?>">‹ Back to Templates</a></p>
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
