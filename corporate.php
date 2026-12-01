<?php
/**
 * corporate.php — Corporate Marketing: the way in to the company's own ads
 * and collateral (Nikki, 2026-11-30: "Do I have a spot in my Admin Marketing
 * Portal to manage Corporate ads and collateral? ... especially for creating
 * UTM target URLs for Corporate digital ads and managing creative").
 *
 * There is one account of type 'corporate' (sql/corporate_account_v1.sql),
 * and this page only finds it and opens it on agent.php, which shows it the
 * Ads, Collateral, Costs, Assets and Notes tabs: the same tools an agent's
 * page has, with Mont Haus as the one who pays. ?tab=collateral (or any of
 * its tabs) opens that one. Until the migration has been run it says so.
 */
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/schema.php';
require_once __DIR__ . '/inc/agent_roster.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_login();
require_role('admin');

$id = mk_enum_has($conn, 'marketing_intakes', 'entity_type', 'corporate') ? mk_corporate_account_id($conn) : 0;
if ($id > 0) {
    $tab = in_array($_GET['tab'] ?? '', ['advertising', 'collateral', 'financials', 'assets', 'notes'], true) ? $_GET['tab'] : 'advertising';
    header("Location: agent.php?id={$id}&tab={$tab}");
    exit;
}

admin_tool_header([
    'title' => 'Corporate Marketing',
    'hint'  => 'The company\'s own ads and collateral.',
]);
?>
    <div class="note">Not set up yet. Run <code>sql/corporate_account_v1.sql</code> in TablePlus, then open this page again.</div>
<?php admin_tool_footer();
