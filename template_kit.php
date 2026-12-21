<?php
/**
 * template_kit.php: LISTING KIT on the admin side (Nikki, 2026-12-20: "in
 * the Agent Marketing Portal (and the Admin as well)"). The portal's page
 * (inc/kit_body.php) in the admin frame for the agent chosen in the picker:
 * ?agent=<marketing account id>, then ?l=<listing>. Every tool opens the
 * ADMIN page for that agent and listing, where the admin works and saves as
 * themself; what is listed under a tool is what this admin has saved for the
 * listing (the print pieces show on the agent's portal too, inc/designs.php).
 * The request about ad space is the agents' to send: here it is only shown.
 * See inc/listing_kit.php. Open to whoever kit_open() says (inc/portal.php).
 */
require_once __DIR__ . '/inc/listing_kit.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_login();
require_role('admin');
kit_gate();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf = (string)$_SESSION['csrf_token'];

$agents   = social_agent_choices($conn);
$agent_id = (int)($_GET['agent'] ?? 0);
if (!isset($agents[$agent_id])) $agent_id = 0;

$ctx = null; $kit = null; $kit_all = []; $kit_flash = null; $kit_admin = true;
$kit_new = []; $kit_saved = []; $kit_forms = []; $kit_codes = []; $kit_asked = []; $kit_ads = []; $kit_place = '';
$kit_self = fn(string $id = ''): string => 'template_kit.php?' . http_build_query(['agent' => $agent_id] + ($id !== '' ? ['l' => $id] : []));
if ($agent_id) {
    $_GET['preview'] = $agent_id;          // the chosen agent's account, as the eye icon does
    $ctx = portal_context($conn);
    $kit_all = kit_listings($conn, $ctx);
    $want = (string)($_GET['l'] ?? '');
    $kit = $kit_all[$want] ?? (count($kit_all) === 1 && $want === '' ? reset($kit_all) : null);
    if ($kit) {
        $pid = $kit['plan_id'];
        $a = fn(string $page, array $q = []): string => $page . '?' . http_build_query(['agent' => $agent_id] + $q);
        [$mkey, $kit_place] = $kit['pocket'] ? ['', ''] : kit_market_place($kit);
        $social = is_super_admin();   // the Social Media area's pages are a super admin's (plan_gate())
        // A pocket listing (2026-12-21) is in the agent's own list and not in the company-wide one the Property Post and the
        // video read here: its post and story open the agent's Listing Post/Story (template_social.php); no video or set here.
        $pk = $kit['pocket'];
        $kit_new = [
            'reel'     => $pid !== '' && $social && !$pk ? 'template_video.php?' . http_build_query(['new' => 1, 'listing' => $pid]) : '',
            'carousel' => $pid !== '' && $social && !$pk ? 'template_property.php?' . http_build_query(['listing' => $pid, 'size' => 'post', 'set' => 1]) : '',
            'post'     => $pk ? ($pid !== '' ? $a('template_social.php', ['listing' => $pid]) : '') : ($pid !== '' && $social ? 'template_property.php?' . http_build_query(['listing' => $pid, 'size' => 'post']) : ''),
            'story'    => $pk ? ($pid !== '' ? $a('template_social.php', ['listing' => $pid, 'size' => 'story']) : '') : ($pid !== '' && $social ? 'template_property.php?' . http_build_query(['listing' => $pid, 'size' => 'story']) : ''),
            'leave'    => $kit['tpl'] !== '' ? $a('template_brochure.php', ['kind' => 'leave', 'listing' => $kit['tpl']]) : '',
            'brochure' => $kit['tpl'] !== '' ? $a('template_brochure.php', ['listing' => $kit['tpl']]) : '',
            'flyer'    => $kit['tpl'] !== '' ? $a('template_flyer.php', ['listing' => $kit['tpl']]) : '',
            'feedback' => kit_can_feedback($ctx) ? $a('template_feedback.php', ['listing' => $kit['pocket'] ? $kit['id'] : 'm:' . $kit['market'] . ':' . $kit['listing_key']]) : '',
            'market_post'   => $mkey !== '' && $social ? 'market_snapshot.php?' . http_build_query(['market' => $mkey]) : '',
            'market_report' => 'market_report.php',
            'qr'       => 'qr_codes.php?intake=' . $agent_id,
        ];
        $kit_saved = kit_saved($ctx, $kit);
        $kit_forms = kit_feedback($ctx, $kit);
        $kit_codes = kit_qr_codes($conn, $ctx, $kit);
        $kit_asked = kit_ad_requests($conn, $ctx, $kit);
        $kit_ads   = kit_ads($conn, $ctx, $kit);
    }
}
$kit_item = fn(array $it, string $group): array => $it['video']
    ? ['template_video.php?open=' . rawurlencode($it['id']), 'template_video.php?copy=' . rawurlencode($it['id'])]
    : [design_is_print($it['design']['tool']) ? design_admin_href($it['design']) : design_href($ctx, $it['design']), ''];
$kit_ad = fn(array $ad): string => 'agent.php?' . http_build_query(['id' => $agent_id, 'tab' => 'advertising']);
$kit_form = fn(array $x): string => 'template_feedback.php?' . http_build_query(['agent' => $agent_id, 'form' => (int)$x['id']]);

admin_tool_header([
    'title'   => 'Listing Kit',
    'hint'    => 'One page per listing: every tool for marketing it, and what has been made for it.',
    'actions' => '<a class="btn btn-outline btn-sm" href="digital_print.php' . ($agent_id ? '?agent=' . $agent_id : '') . '"><i class="ti ti-ad-2"></i> Digital + Print</a>'
               . '<a class="btn btn-outline btn-sm" href="agents.php"><i class="ti ti-users"></i> Agent Roster</a>',
    'styles'  => ['/assets/css/kit.css'],
]);
admin_agent_picker($agents, $agent_id, 'template_kit.php');
echo '<div class="kit-admin">';
if ($ctx) include __DIR__ . '/inc/kit_body.php';
else echo '<div class="note">Choose an agent above to open a kit for one of their listings.</div>';
echo '</div>';
admin_tool_footer();
