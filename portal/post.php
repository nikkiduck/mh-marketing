<?php
/**
 * portal/post.php — Listing Post + Set for agents (Nikki, 2026-11-28: agents
 * "should have the same capabilities vis-a-vis Post Sets etc."; "Same page as
 * mine"): the admin side's Property Post + Set (template_property.php) on
 * the portal. A post, square or story of one of the agent's listings, as one
 * picture or as a set: the photos in order as one carousel or story, each
 * framed by itself, an optional closing card, a ZIP with the caption.
 * ?video=<saved video id> opens it filled in from one of the agent's saved
 * videos (Video > Create Post version; video_property_form()).
 *
 * The same body and endpoints as the admin's (inc/plan_body.php;
 * portal/post_render.php, post_export.php and post_photos.php are doors to
 * the root files). PLAN_PORTAL is what makes it the agent's: their own
 * listings, their own uploads, no Weekly Plans, no saved captions. See
 * "Whose side" in inc/plan.php. Until PLAN_PORTAL_OPEN (inc/social.php) is
 * true only an admin previewing an agent's portal gets in.
 */
define('PLAN_PORTAL', true);
define('VIDEO_PORTAL', true);   // a saved video is read from the agent's own folder (inc/video.php)
require_once __DIR__ . '/../inc/plan.php';
require_once __DIR__ . '/../inc/designs.php';

$ctx = plan_gate($conn);
$pk = 'property';
$pk_listings = plan_listings_for($conn, $ctx);
$pk_preset = ['listing' => (string)($_GET['listing'] ?? ''), 'variant' => 'featured', 'size' => (string)($_GET['size'] ?? 'post')];
$pk_plan = null; $pk_saved = null; $pk_video = null; $pk_video_note = '';
if (isset($_GET['video'])) {
    require_once __DIR__ . '/../inc/video.php';
    $pk_video = video_saved_read($ctx, (string)$_GET['video']);
    $vf = $pk_video ? video_property_form($pk_video) : null;
    if ($vf && isset($pk_listings[$vf['form']['listing']])) {
        $pk_saved = $vf;
        $pk_preset = plan_preset_from_form($pk, $vf['form']) + $pk_preset;
    } else {
        $pk_video = null;
        $pk_video_note = 'That video has no listing of yours to make a post from, so this page opened on its own.';
    }
}
// A saved design (?open=<id>, inc/designs.php) opens as a week's saved piece does on the admin side: its form into the controls, its caption into the box.
$pk_design = !$pk_video ? design_opened($ctx, 'listing') : null;
if ($pk_design) {
    if (isset($pk_listings[(string)($pk_design['form']['listing'] ?? '')])) {
        $pk_saved = ['form' => $pk_design['form'], 'caption' => $pk_design['caption']];
        $pk_preset = plan_preset_from_form($pk, $pk_design['form']) + $pk_preset;
    } else {
        $pk_video_note = 'The listing of that saved design is no longer one of your live listings, so this page opened on its own.';
        $pk_design = null;
    }
}
$csrf = (string)$_SESSION['csrf_token'];
$render_url = portal_url($ctx, '/portal/post_render.php'); $export_url = portal_url($ctx, '/portal/post_export.php'); $photos_url = portal_url($ctx, '/portal/post_photos.php');
$upload_url = portal_url($ctx, '/portal/social_upload.php'); $delete_url = portal_url($ctx, '/portal/social_delete.php');

$pk_title = $pk_preset['size'] === 'story' ? 'Listing Story' : 'Listing Post';   // "a post (or story) with a set option, like the Admin" (Nikki, 2026-12-03)
portal_header($ctx, $pk_title, 'social');
?>
<link rel="stylesheet" href="/assets/css/social.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/social.css') ?>">
<style>
<?= plan_admin_css() ?>
    /* The portal's page is narrower than the builder needs, and its header scrolls away. */
    .pt-main { max-width:1180px; }
    @media (min-width:900px) { .sp-preview { top:16px; } }
</style>
  <h1 class="pt-h1"><?= ph($pk_title) ?></h1>
  <p class="pt-lead">A post or story from one of your listings: one picture, or tick Make a set for several photos as one carousel or story.</p>
  <p class="tp-back"><?php if ($pk_video): ?><a href="<?= ph(portal_url($ctx, '/portal/video.php')) ?>">‹ Saved videos</a><?php else: ?><a href="<?= ph(portal_url($ctx, '/portal/templates.php')) ?>">‹ Templates</a><?php endif; ?></p>
<?php if (!$pk_listings): ?>
  <div class="pt-flash err">We do not see any live listings under your name yet. If that is wrong, email <a href="mailto:<?= ph(PORTAL_MARKETING_EMAIL) ?>"><?= ph(PORTAL_MARKETING_EMAIL) ?></a>.</div>
<?php else:
    if ($pk_video_note !== '') echo '<p class="sp-note">' . ph($pk_video_note) . '</p>';
    include __DIR__ . '/../inc/plan_body.php';
endif;
portal_footer();
