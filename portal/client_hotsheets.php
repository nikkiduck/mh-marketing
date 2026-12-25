<?php
/**
 * portal/client_hotsheets.php: Client Hot Sheets (2026-12-10).
 *
 * An agent saves a listings filter across every board ("Condos in the Aspen
 * Core under $12M") and shares its page, monthaus.com/hot-sheets/{code}: the
 * agent on top, the listings that match today. This page is the list of the
 * agent's sheets and the form; the website stores and runs them
 * (inc/client_hotsheets.php, the site's api/hot_sheets.php).
 *
 * SUPER ADMIN ONLY while it is being built (Nikki, 2026-12-10): chs_gate().
 * She has no agent account of her own, so she works in "View as agent"
 * (?preview=), and what she saves belongs to that agent.
 *
 * The work is inc/client_hotsheets_ctl.php (POSTs, data) and
 * inc/client_hotsheets_body.php (the page), shared with the admin page
 * template_hotsheets.php (2026-12-25).
 *
 *   GET            the agent's sheets, then the form for a new one
 *   GET  ?edit=ID  the form filled with that sheet
 *   POST action=save | status (active, paused, deleted)
 *   POST action=recipient_add | recipient_remove | send | send_test   (the emails, 2026-12-11)
 *
 * The email (stage 3): each sheet has up to ten people; Send now emails them
 * the sheet as it is today, Send me a test sends one copy to the person
 * signed in, Preview shows it (client_hotsheets_email.php). The website
 * builds and sends it and keeps who was sent what.
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/client_hotsheets.php';

$ctx = portal_context($conn);
chs_gate();

$chs_self = portal_url($ctx, '/portal/client_hotsheets.php');
$chs_edit = fn(int $id): string => portal_url($ctx, '/portal/client_hotsheets.php', ['edit' => $id]);
require __DIR__ . '/../inc/client_hotsheets_ctl.php';

portal_header($ctx, 'Client Hot Sheets', 'clienths');
?>
<link rel="stylesheet" href="/assets/css/client-hotsheets.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/client-hotsheets.css') ?>">

  <h1 class="pt-h1">Client Hot Sheets</h1>
  <p class="pt-lead">Save a search of every listing on the MLS and share its page with a client.</p>
<?php
include __DIR__ . '/../inc/client_hotsheets_body.php';
portal_footer();
