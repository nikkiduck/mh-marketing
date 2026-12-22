<?php
/**
 * portal/library.php — the agent's Content Library (Nikki, 2026-12-22;
 * inc/library.php): the photos, logos and video of the account they are
 * working as, and of each team they are in. Everything uploaded in any
 * template is here, and anything added here is offered in every template.
 * The page itself is inc/library_body.php; the admin side has it as
 * library.php.
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/social.php';

$ctx = portal_context($conn);
social_gate();

portal_header($ctx, 'Content Library', 'library');
?>
<link rel="stylesheet" href="/assets/css/social.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/social.css') ?>">
  <h1 class="pt-h1">Content Library</h1>
  <p class="pt-lead">Your photos, logos and video, in one place for every template.</p>
<?php include __DIR__ . '/../inc/library_body.php';
portal_footer();
