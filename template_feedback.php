<?php
/**
 * template_feedback.php — Listing Feedback on the admin side (Nikki,
 * 2026-12-17: under the Print group of Digital + Print, not a card of its
 * own, and never the agent's portal in preview). The portal's own page
 * (inc/feedback_ctl.php + inc/feedback_body.php) in the admin frame for the
 * agent chosen in the picker: ?agent=<marketing account id>. A form belongs
 * to that agent (the website stores it under them), so there is nothing of
 * the admin's own to save. With no agent chosen: every agent's forms, each a
 * link to its agent. Every admin, since it was opened to agents (2026-12-17).
 */
require_once __DIR__ . '/inc/portal.php';
require_once __DIR__ . '/inc/social.php';
require_once __DIR__ . '/inc/feedback.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_login();
require_role('admin');
lfb_gate();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$agents   = social_agent_choices($conn);
$agent_id = (int)($_GET['agent'] ?? 0);
if (!isset($agents[$agent_id])) $agent_id = 0;
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

$ctx = null; $all = [];
if ($agent_id) {
    $_GET['preview'] = $agent_id;          // the chosen agent's account, as the eye icon does
    $ctx = portal_context($conn);
    $lfb_self = 'template_feedback.php?agent=' . $agent_id;
    $lfb_edit = fn(int $id): string => 'template_feedback.php?agent=' . $agent_id . '&edit=' . $id;
    $lfb_sign = fn(int $id): string => '/portal/feedback_sign.php?preview=' . $agent_id . '&id=' . $id . '&back=admin';
    $lfb_photos = '/portal/social_photos.php?preview=' . $agent_id;
    $lfb_admin  = true;
    require __DIR__ . '/inc/feedback_ctl.php';   // a POST saves and redirects before anything is drawn
} else {
    $r = lfb_call(['all' => 1]);
    $all_err = (string)($r['error'] ?? '');
    $all = (array)($r['forms'] ?? []);
    // whose page each form opens: the marketing account with the agent's web address
    $by_slug = [];
    if ($all) {
        $res = $conn->query("SELECT id, slug FROM marketing_intakes WHERE slug <> ''");
        foreach ($res ? $res->fetch_all(MYSQLI_ASSOC) : [] as $x) if (isset($agents[(int)$x['id']])) $by_slug[(string)$x['slug']] = (int)$x['id'];
    }
}

admin_tool_header([
    'title'   => 'Listing Feedback',
    'hint'    => 'A feedback form for a broker open, an open house or a showing of one of the agent\'s listings, opened by a QR code at the property.',
    'actions' => '<a class="btn btn-outline btn-sm" href="digital_print.php' . ($agent_id ? '?agent=' . $agent_id : '') . '"><i class="ti ti-ad-2"></i> Digital + Print</a>'
               . '<a class="btn btn-outline btn-sm" href="agents.php"><i class="ti ti-users"></i> Agent Roster</a>',
    'styles'  => ['/assets/css/feedback.css'],
]);
admin_agent_picker($agents, $agent_id, 'template_feedback.php');
echo '<div class="lfb-admin">';
if ($ctx) {
    include __DIR__ . '/inc/feedback_body.php';
} else {
    echo '<div class="note">Choose an agent above to make a form or see their responses.</div>';
    if ($all_err !== '') echo '<div class="pt-flash err">' . $e($all_err) . '</div>';
    if ($all) { ?>
    <h2 class="pt-h2">Every Form</h2>
    <?php foreach ($all as $f): $aid = $by_slug[(string)$f['agent']] ?? 0; $on = $f['status'] === 'active'; ?>
    <div class="pt-card lfb-row">
      <div>
        <h3 class="pt-card-h"><?= $e($f['title']) ?></h3>
        <p class="lfb-sub"><?= $e($f['agent_name']) ?> · <?= $e($f['kind_label']) ?><?= $f['when'] !== '' ? ' · ' . $e($f['when']) : '' ?></p>
      </div>
      <div class="lfb-row-r">
        <span class="lfb-row-n"><?= (int)$f['responses'] ?> <small><?= (int)$f['responses'] === 1 ? 'response' : 'responses' ?></small></span>
        <span class="pt-status <?= $on ? '' : 'off' ?>"><?= $on ? 'Open' : 'Closed' ?></span>
        <?php if ($aid): ?><a class="pt-btn main" href="template_feedback.php?agent=<?= $aid ?>&amp;form=<?= (int)$f['id'] ?>">Open</a><?php endif; ?>
      </div>
    </div>
    <?php endforeach;
    }
}
echo '</div>';
admin_tool_footer();
