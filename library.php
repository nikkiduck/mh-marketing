<?php
/**
 * library.php — the Content Library on the admin side (Nikki, 2026-12-22: "a
 * content library for myself and for the agents"; inc/library.php). The
 * admin's own library, the one every admin template's Upload Your Own tab
 * reads; or, chosen in the box at the top, an account's (?lib=a{account id}),
 * to see what an agent or a team has and to add a photo, a logo or a video
 * for them. Every admin. The page itself is inc/library_body.php, which the
 * agents' portal/library.php draws too.
 */
require_once __DIR__ . '/inc/portal.php';
require_once __DIR__ . '/inc/social.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_login();
require_role('admin');
$_GET['preview'] = 'admin';          // the admin's own context: no agent account (social_context())
$ctx = social_context($conn);
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// Whose library: the admin's own, or an account's (agents, then teams).
$lb_accounts = [];
$type = mk_column_exists($conn, 'marketing_intakes', 'entity_type') ? "COALESCE(entity_type, 'agent')" : "'agent'";
$r = $conn->query("SELECT id, agent_name, {$type} AS kind FROM marketing_intakes
                    WHERE is_active = 1 AND COALESCE(status, '') <> 'archived' AND {$type} IN ('agent', 'team')
                    ORDER BY ({$type} = 'team'), agent_name");
foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $a) $lb_accounts['a' . (int)$a['id']] = $a;
$lb_lib = (string)($_GET['lib'] ?? '');
if (!isset($lb_accounts[$lb_lib])) { $lb_lib = ''; unset($_GET['lib']); }

admin_tool_header([
    'title'   => 'Content Library',
    'hint'    => 'Photos, logos and video for the templates. Yours, or an agent\'s or a team\'s.',
    'actions' => '<a class="btn btn-outline btn-sm" href="social_media.php"><i class="ti ti-brand-instagram"></i> Social Media</a>'
               . '<a class="btn btn-outline btn-sm" href="digital_print.php"><i class="ti ti-ad-2"></i> Digital + Print</a>',
    'styles'  => ['/assets/css/social.css'],
]);
?>
    <form class="tl-agent" method="get" action="library.php">
      <label for="lbLib">Library</label>
      <select name="lib" id="lbLib" onchange="this.form.submit()">
        <option value=""<?= $lb_lib === '' ? ' selected' : '' ?>>Mine</option>
        <?php $grp = ''; foreach ($lb_accounts as $key => $a):
            if ($a['kind'] !== $grp) { if ($grp !== '') echo '</optgroup>'; $grp = $a['kind']; echo '<optgroup label="' . ($grp === 'team' ? 'Teams' : 'Agents') . '">'; } ?>
        <option value="<?= $e($key) ?>"<?= $key === $lb_lib ? ' selected' : '' ?>><?= $e($a['agent_name']) ?></option>
        <?php endforeach; if ($grp !== '') echo '</optgroup>'; ?>
      </select>
      <noscript><button type="submit" class="btn btn-sm btn-outline">Go</button></noscript>
    </form>
<?php
include __DIR__ . '/inc/library_body.php';
admin_tool_footer();
