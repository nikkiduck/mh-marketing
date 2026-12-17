<?php
/**
 * portal/feedback.php: Listing Feedback (2026-12-17).
 *
 * An agent picks a listing and an event (broker open, open house, showing)
 * and gets a feedback form on monthaus.com with its own QR code. This page
 * is the list of the agent's forms (QR code, link, tally, every response)
 * and the form for a new one. The website stores the forms and what is sent
 * in and emails each response to the agent (inc/feedback.php, the site's
 * api/feedback.php); the QR code is an ordinary qr.monthaus.com code.
 *
 * SUPER ADMIN ONLY while it is being tried (Nikki, 2026-12-17): lfb_gate().
 * She works in "View as agent" (?preview=), and what she saves belongs to
 * that agent.
 *
 *   GET            the agent's forms, then the form for a new one
 *   GET  ?edit=ID  the form filled with that one
 *   POST action=save | status (active, closed, deleted)
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/feedback.php';

$ctx = portal_context($conn);
lfb_gate();

$lfb_self = portal_url($ctx, '/portal/feedback.php');
$lfb_edit = fn(int $id): string => portal_url($ctx, '/portal/feedback.php', ['edit' => $id]);
$lfb_sign = fn(int $id): string => portal_url($ctx, '/portal/feedback_sign.php', ['id' => $id]);
$lfb_photos = portal_url($ctx, '/portal/social_photos.php');
require __DIR__ . '/../inc/feedback_ctl.php';

portal_header($ctx, 'Listing Feedback', 'feedback');
?>
<link rel="stylesheet" href="/assets/css/feedback.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/feedback.css') ?>">

  <h1 class="pt-h1">Listing Feedback</h1>
  <p class="pt-lead">A feedback form for a broker open, an open house or a showing, opened by a QR code at the property.</p>
<?php
include __DIR__ . '/../inc/feedback_body.php';
portal_footer();
