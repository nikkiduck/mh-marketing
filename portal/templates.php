<?php
/**
 * portal/templates.php — Templates (My Tools). Since 2026-12-20 (Nikki: "2
 * cards side by side: Social Templates, Print Templates. These take you to
 * dedicated pages for each") this page is only the two doors:
 *
 *   Social Templates  portal/templates_social.php: the Post / Story / Reel
 *                     choices, and the saved posts, stories and videos
 *   Print Templates   portal/templates_print.php: the print cards, and the
 *                     saved flyers and brochures
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/social.php';

$ctx = portal_context($conn);
social_gate();
if (!tpl_flow($ctx)) { require __DIR__ . '/../inc/templates_cards.php'; return; }   // the cards page of before 2026-12-03, while the flow is shut

portal_header($ctx, 'Templates', 'social');
?>
<link rel="stylesheet" href="/assets/css/social.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/social.css') ?>">
  <h1 class="pt-h1">Templates</h1>
  <p class="pt-lead">Ready-made Mont Haus designs for social media and print.</p>
  <div class="pt-cards">
    <a class="pt-card" href="<?= ph(portal_url($ctx, '/portal/templates_social.php')) ?>">
      <h2 class="pt-card-h">Social Templates</h2>
      <p class="pt-card-sub">Posts, stories and reels, as pictures or video: a listing, the market report or anything else.</p>
      <span class="pt-card-go">Open Social Templates ›</span>
    </a>
    <a class="pt-card" href="<?= ph(portal_url($ctx, '/portal/templates_print.php')) ?>">
      <h2 class="pt-card-h">Print Templates</h2>
      <p class="pt-card-sub">Listing flyers, brochures and a leave-behind, as a PDF ready to print.</p>
      <span class="pt-card-go">Open Print Templates ›</span>
    </a>
  </div>
<?php portal_footer();
