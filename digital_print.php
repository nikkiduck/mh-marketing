<?php
/**
 * digital_print.php — Digital + Print: the landing for what is made for a
 * newspaper's site or for paper (Nikki, 2026-11-28: "Move the Print
 * Templates to the Digital Ads card and change title to Digital + Print.
 * Create a landing page here with my options").
 *
 * Digital Ads (template_ad.php) was a card of its own on Admin Home since
 * 2026-11-18; Listing Flyer and One-Page Brochure (template_flyer.php) were
 * the Print Templates group on templates.php. Who may open each did not
 * change: Digital Ads is the super admin's (plan_gate()), the flyer and the
 * brochure are every admin's and work from one agent's listings, so the
 * Print group carries the agent picker (inc/admin_tool_shell.php). A group
 * with no card for this person is not drawn.
 *
 * Compress your own GIF (2026-11-28, the evening it was made: "move this
 * tool to the landing page for Digital + Print") is not a link but the tool
 * itself, a card beside Digital Ads in the Digital group, the super admin's
 * (inc/ads_compress_body.php, ad_compress.php).
 *
 * Saved ads (2026-11-29, "Show me my saved ads here on the landing page"):
 * the Digital Ads card lists the ads she saved in the tool (ads_saved_list()
 * in inc/ads.php, her own, newest first), each a link that opens the tool
 * with that ad in it (template_ad.php?open=<id>). With one or more the card
 * is a box holding links, not one link. Deleting stays in the tool.
 *
 * To add a tool: one row in $groups.
 */
require_once __DIR__ . '/inc/social.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_login();
require_role('admin');

$super    = is_super_admin();
$agents   = social_agent_choices($conn);
$agent_id = (int)($_GET['agent'] ?? 0);
if (!isset($agents[$agent_id])) $agent_id = 0;
$q = $agent_id ? '?agent=' . $agent_id : '';
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf = (string)$_SESSION['csrf_token']; $compress_url = 'ad_compress.php';
$ad_saved = [];
if ($super) { require_once __DIR__ . '/inc/ads.php'; $ad_saved = ads_saved_list($conn, ['user' => ['id' => (int)($_SESSION['user_id'] ?? 0)]]); }
$dp_when = function (int $t): string {
    try { return (new DateTime('@' . $t))->setTimezone(new DateTimeZone('America/Denver'))->format('M j, g:i A'); } catch (Throwable $x) { return ''; }
};

// The admin's own saved print pieces (Nikki, 2026-12-16): flyers, brochures and leave-behinds saved on the admin pages or in an agent's preview.
require_once __DIR__ . '/inc/designs.php';
$dp_designs = array_values(array_filter(design_list(['user' => ['id' => (int)($_SESSION['user_id'] ?? 0)]]), fn($d) => in_array($d['tool'], ['flyer', 'brochure', 'leave'], true)));
$dp_del_url = $agents ? '/portal/design_saved.php?preview=' . (int)array_key_first($agents) : '';   // the portal's endpoint needs an account to stand on; the design is the admin's own

// heading => [ note under the heading, the agent picker above the cards?, cards ]
// a card: title, href, what it is, the link's words, shown, needs an agent
$groups = [
    'Digital' => ['', false, [
        ['Digital Ads', 'template_ad.php', 'A property ad for the Vail Daily and Aspen Daily News sites in seven sizes: up to five slides as a looping GIF under 1 MB, or the slides as hi-res JPGs.', 'Make an ad ›', $super, false],
    ]],
    // Listing Kit (2026-12-20): one page per listing with every tool for it; shown to whoever kit_open() says.
    'Listing Kit' => ['', false, [
        ['Listing Kit', 'template_kit.php' . $q, 'One page for one of an agent\'s listings: every tool for marketing it, each opening with the listing chosen, and what has been made for it.', 'Open a kit ›', kit_open(), false],
    ]],
    'Print' => ['Made from one agent\'s listings, with their contact info. Choose the agent, then the piece.', true, [
        ['Listing Flyer', 'template_flyer.php' . $q, 'A printed letter-sized flyer of one of the agent\'s listings, for a window or a sign: up to six photos, the details, their contact info and a QR code.', 'Make a flyer ›', true, true],
        ['One-Page Brochure', 'template_flyer.php' . ($q !== '' ? $q . '&layout=brochure' : '?layout=brochure'), 'A single-sided brochure of one of the agent\'s listings: three photos, the details and the full description, with their contact info and a QR code.', 'Make a brochure ›', true, true],
        ['Two-Page Brochure', 'template_flyer.php' . ($q !== '' ? $q . '&layout=twopage' : '?layout=twopage'), 'A front and a back of one of the agent\'s listings: up to seven photos, the details and the full description, with their contact info and a QR code on both sides.', 'Make a brochure ›', true, true],
        // Their own admin page (template_brochure.php, 2026-12-16): the portal's form for the chosen agent, saved under the admin's own name.
        ['Listing Leave-Behind', 'template_brochure.php' . ($q !== '' ? $q . '&kind=leave' : '?kind=leave'), 'A two-sided landscape sheet of one of the agent\'s listings: a full photo on the front, and the description, the details, their contact info and a QR code on the back.', 'Make a leave-behind ›', true, true],
        ['Multi-Page Brochure', 'template_brochure.php' . $q, 'A landscape brochure of one of the agent\'s listings built from pages: a cover, full-page photos, photos with text, a details page and a closing page with their contact info and a QR code.', 'Build a brochure ›', true, true],
        // Listing Feedback (2026-12-17): a feedback form with its QR code and printed sign; its own admin page, every admin's since it was opened to agents the same day.
        ['Listing Feedback', 'template_feedback.php' . $q, 'A feedback form for a broker open, an open house or a showing of one of the agent\'s listings, with its QR code, a printed sign and every response.', 'Make a form ›', true, true],
    ]],
];

admin_tool_header([
    'title'   => 'Digital + Print',
    'hint'    => 'Ads for the newspapers\' sites, and the printed pieces: the listing flyer and the one-page brochure.',
    'actions' => '<a class="btn btn-outline btn-sm" href="social_media.php"><i class="ti ti-brand-instagram"></i> Social Media</a>'
               . '<a class="btn btn-outline btn-sm" href="agents.php"><i class="ti ti-users"></i> Agent Roster</a>',
    'css'     => '.tl-sub { font-size:13px; color:#6b7280; margin:-4px 0 12px; }
    .dp-ads.tl-card:hover { border-color:#dfe3e8; box-shadow:none; }
    .dp-ads h3 a { color:inherit; text-decoration:none; }
    .dp-go { font-size:13px; font-weight:600; color:#4a5569; text-decoration:none; }
    .dp-go:hover { color:#1f242c; text-decoration:underline; }
    .dp-saved-h { font-size:12px; font-weight:600; letter-spacing:.08em; text-transform:uppercase; color:#6b7a8f; margin:18px 0 4px; padding-top:16px; border-top:1px solid #eef0f3; }
    .dp-saved { max-height:300px; overflow-y:auto; }
    .dp-saved-row { display:grid; grid-template-columns:72px minmax(0, 1fr) auto; gap:12px; align-items:center; padding:8px 0; border-top:1px solid #eef0f3; color:inherit; text-decoration:none; }
    .dp-saved-row:first-child { border-top:0; }
    .dp-saved-row img, .dp-saved-ph { width:72px; height:48px; object-fit:cover; border-radius:5px; background:#dfe3e8; display:block; }
    .dp-saved-n { font-size:15px; color:#1f242c; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .dp-saved-m { font-size:13px; color:#6b7a8f; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .dp-saved-o { font-size:13px; font-weight:600; color:#4a5569; }
    a.dp-saved-row:hover { text-decoration:none; color:inherit; }
    a.dp-saved-row:hover .dp-saved-n { text-decoration:underline; }
    .dp-saved-row.off .dp-saved-n { color:#6b7a8f; }
    .dp-design-a { color:inherit; text-decoration:none; min-width:0; }
    .dp-design-a:hover { color:inherit; text-decoration:none; }
    .dp-design-a:hover .dp-saved-n { text-decoration:underline; }
    .dp-design-do { display:flex; align-items:center; gap:14px; }
    .dp-design-do form { margin:0; }
    .dp-design-x { border:0; background:none; padding:0; font-size:13px; color:#8f2424; cursor:pointer; }
    .dp-design-x:hover { text-decoration:underline; }',
]);

$first = true;
foreach ($groups as $heading => [$sub, $picker, $cards]):
    $cards = array_values(array_filter($cards, fn($c) => $c[4]));
    if (!$cards) continue;
?>
    <div class="tl-group"<?= $first ? ' style="margin-top:0"' : '' ?>><?= $e($heading) ?></div>
    <?php if ($sub !== ''): ?><p class="tl-sub"><?= $e($sub) ?></p><?php endif; ?>
    <?php if ($picker) admin_agent_picker($agents, $agent_id, 'digital_print.php'); ?>
    <div class="tl-cards">
      <?php foreach ($cards as [$title, $href, $text, $go, , $needsAgent]): $off = $needsAgent && !$agent_id; ?>
      <?php if ($href === 'template_ad.php' && $ad_saved): ?>
      <div class="tl-card dp-ads">
        <h3><a href="<?= $e($href) ?>"><?= $e($title) ?></a></h3>
        <p><?= $e($text) ?></p>
        <a class="dp-go" href="<?= $e($href) ?>"><?= $e($go) ?></a>
        <div class="dp-saved-h">Saved ads</div>
        <div class="dp-saved">
          <?php foreach ($ad_saved as $s):
              $meta = implode('  ·  ', array_filter([$s['label'] !== $s['name'] ? $s['label'] : '', $s['slides'] ? $s['slides'] . ' slides' : '', $dp_when($s['saved']), $s['here'] ? '' : 'listing no longer in the feed']));
              $pic  = $s['thumb'] !== '' ? '<img src="' . $e($s['thumb']) . '" alt="" loading="lazy">' : '<div class="dp-saved-ph"></div>';
              $body = $pic . '<div><div class="dp-saved-n">' . $e($s['name']) . '</div><div class="dp-saved-m">' . $e($meta) . '</div></div>'; ?>
          <?php if ($s['here']): ?>
          <a class="dp-saved-row" href="<?= $e($href . '?open=' . $s['id']) ?>"><?= $body ?><div class="dp-saved-o">Open ›</div></a>
          <?php else: ?>
          <div class="dp-saved-row off"><?= $body ?></div>
          <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>
      <?php continue; endif; ?>
      <a class="tl-card<?= $off ? ' off' : '' ?>" href="<?= $e($href) ?>"<?= $off ? ' aria-disabled="true" tabindex="-1"' : '' ?>>
        <h3><?= $e($title) ?></h3>
        <p><?= $e($text) ?></p>
        <span><?= $e($go) ?></span>
      </a>
      <?php endforeach; ?>
      <?php if ($heading === 'Digital' && $super) include __DIR__ . '/inc/ads_compress_body.php'; ?>
    </div>
    <?php if ($heading === 'Print' && $dp_designs): // the admin's own saved print pieces, each opened for the agent it was made for ?>
    <div class="tl-card dp-ads" id="dpSaved" style="margin-top:16px">
      <div class="dp-saved-h" style="margin-top:0;padding-top:0;border-top:0">Saved</div>
      <div class="dp-saved" style="max-height:420px">
        <?php foreach ($dp_designs as $d):
            $who  = $d['agent'] && isset($agents[$d['agent']]) ? $agents[$d['agent']]['agent_name'] : '';
            $meta = implode('  ·  ', array_filter([design_kind_label($d), $who, $dp_when($d['saved'])]));
            $th   = $d['thumb'];   // a photo the agent uploaded and saved it with: served through the agent's portal, so it needs the agent
            if ($d['agent'] && str_starts_with($th, '/portal/') && !str_contains($th, 'preview=')) $th .= (str_contains($th, '?') ? '&' : '?') . 'preview=' . $d['agent'];
            $pic  = $th !== '' ? '<img src="' . $e($th) . '" alt="" loading="lazy">' : '<div class="dp-saved-ph"></div>'; ?>
        <div class="dp-saved-row dp-design">
          <a href="<?= $e(design_admin_href($d)) ?>"><?= $pic ?></a>
          <a href="<?= $e(design_admin_href($d)) ?>" class="dp-design-a"><div class="dp-saved-n"><?= $e($d['name']) ?></div><div class="dp-saved-m"><?= $e($meta) ?></div></a>
          <div class="dp-design-do">
            <a class="dp-saved-o" href="<?= $e(design_admin_href($d)) ?>">Open ›</a>
            <?php if ($dp_del_url !== ''): ?>
            <form method="post" action="<?= $e($dp_del_url) ?>" onsubmit="return confirm('Delete this saved piece?')">
              <input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>"><input type="hidden" name="back" value="admin"><input type="hidden" name="delete" value="<?= $e($d['id']) ?>">
              <button type="submit" class="dp-design-x">Delete</button>
            </form>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
<?php
    $first = false;
endforeach;
admin_tool_footer();
