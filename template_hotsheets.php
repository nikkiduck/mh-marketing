<?php
/**
 * template_hotsheets.php — Client Hot Sheets on the admin side (Nikki,
 * 2026-12-25: "there should be an admin tool for this as well"; never the
 * agent's portal in preview). The portal's own page
 * (inc/client_hotsheets_ctl.php + inc/client_hotsheets_body.php) in the
 * admin frame for the agent chosen in the picker: ?agent=<marketing account
 * id>. A Hot Sheet belongs to that agent (the website stores it under them
 * and its page and emails carry their name), so there is nothing of the
 * admin's own to save. Whoever chs_open() says: super admins while it is
 * being built.
 */
require_once __DIR__ . '/inc/portal.php';
require_once __DIR__ . '/inc/social.php';
require_once __DIR__ . '/inc/client_hotsheets.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_login();
require_role('admin');
chs_gate();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$agents   = social_agent_choices($conn);
$agent_id = (int)($_GET['agent'] ?? 0);
if (!isset($agents[$agent_id])) $agent_id = 0;

$ctx = null;
if ($agent_id) {
    $_GET['preview'] = $agent_id;          // the chosen agent's account, as the eye icon does
    $ctx = portal_context($conn);
    $chs_self  = 'template_hotsheets.php?agent=' . $agent_id;
    $chs_edit  = fn(int $id): string => 'template_hotsheets.php?agent=' . $agent_id . '&edit=' . $id;
    $chs_admin = true;
    require __DIR__ . '/inc/client_hotsheets_ctl.php';   // a POST saves and redirects before anything is drawn
}

admin_tool_header([
    'title'   => 'Client Hot Sheets',
    'hint'    => 'A saved search of every listing on the MLS, with its own page on monthaus.com and emails to the agent\'s clients.',
    'actions' => '<a class="btn btn-outline btn-sm" href="hot_sheet_preview.php"><i class="ti ti-mail"></i> Internal Hot Sheets</a>'
               . '<a class="btn btn-outline btn-sm" href="agents.php"><i class="ti ti-users"></i> Agent Roster</a>',
    'styles'  => ['/assets/css/feedback.css', '/assets/css/client-hotsheets.css'],
]);
admin_agent_picker($agents, $agent_id, 'template_hotsheets.php');
echo '<div class="lfb-admin chs-admin">';
if ($ctx) include __DIR__ . '/inc/client_hotsheets_body.php';
else echo '<div class="note">Choose an agent above to make a Hot Sheet or see theirs.</div>';
echo '</div>';
admin_tool_footer();
