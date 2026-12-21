<?php
/**
 * portal/kit.php: LISTING KIT (Nikki, 2026-12-20). Pick one of your listings
 * and get one page for it: its address, price and page on monthaus.com, the
 * tools for marketing it, each opening with this listing already chosen, and
 * under each what you have already made for it. See inc/listing_kit.php.
 *
 * Open to every agent since 2026-12-21: kit_open() (inc/portal.php).
 *
 *   GET          the picker (the kit itself when there is one listing)
 *   GET  ?l=ID   that listing's kit
 *   POST ?l=ID   action=ad_space: ask the marketing team about digital ad space
 */
define('VIDEO_PORTAL', true);   // the saved videos read are the agent's own (inc/video.php)
require_once __DIR__ . '/../inc/listing_kit.php';

$ctx = portal_context($conn);
kit_gate();
social_gate();
$csrf = (string)$_SESSION['csrf_token'];
$kit_admin = false;
$kit_self = fn(string $id = ''): string => portal_url($ctx, '/portal/kit.php', $id !== '' ? ['l' => $id] : []);
$u = fn(string $page, array $q = []): string => portal_url($ctx, '/portal/' . $page, $q);

$kit_all = kit_listings($conn, $ctx);
$want = (string)($_GET['l'] ?? '');
$kit = $kit_all[$want] ?? (count($kit_all) === 1 && $want === '' ? reset($kit_all) : null);
if ($want !== '' && !$kit) { header('Location: ' . $kit_self()); exit; }   // a listing that is no longer one of theirs

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$kit) { header('Location: ' . $kit_self()); exit; }
    if (!portal_csrf_ok()) $_SESSION['pt_kit_flash'] = ['err', 'That page had been open too long. Please try again.'];
    elseif (($_POST['action'] ?? '') === 'ad_space') $_SESSION['pt_kit_flash'] = kit_ad_send($conn, $ctx, $kit, array_map('strval', (array)($_POST['papers'] ?? [])), (string)($_POST['note'] ?? ''));
    header('Location: ' . $kit_self($kit['id'])); exit;
}
$kit_flash = $_SESSION['pt_kit_flash'] ?? null;
unset($_SESSION['pt_kit_flash']);

$kit_new = []; $kit_saved = []; $kit_forms = []; $kit_codes = []; $kit_asked = []; $kit_ads = []; $kit_place = '';
if ($kit) {
    $pid = $kit['plan_id'];   // the Listing Post's and the video's own id for it ('' when their list does not have it)
    $social = plan_portal_allowed($ctx);
    [$mkey, $kit_place] = $kit['pocket'] ? ['', ''] : kit_market_place($kit);
    $kit_new = [
        'reel'     => $pid !== '' ? $u('video.php', ['new' => 1, 'kind' => 'listing', 'listing' => $pid]) : '',
        'carousel' => $pid !== '' && $social ? $u('post.php', ['listing' => $pid, 'size' => 'post', 'set' => 1]) : '',
        'post'     => $pid !== '' && $social ? $u('post.php', ['listing' => $pid, 'size' => 'post']) : '',
        'story'    => $pid !== '' && $social ? $u('post.php', ['listing' => $pid, 'size' => 'story']) : '',
        'leave'    => $u('leave_behind.php', ['listing' => $kit['id']]),
        'brochure' => $u('brochure.php', ['listing' => $kit['id']]),
        'flyer'    => $u('flyer.php', ['listing' => $kit['id']]),
        'feedback' => kit_can_feedback($ctx) ? $u('feedback.php', ['listing' => $kit['pocket'] ? $kit['id'] : 'm:' . $kit['market'] . ':' . $kit['listing_key']]) : '',
        'market_post'   => $mkey !== '' ? $u('market_post.php', ['market' => $mkey, 'format' => 'post']) : '',
        'market_report' => $u('market.php'),
        'qr'       => $u('qr.php'),
    ];
    $kit_saved = kit_saved($ctx, $kit);
    $kit_forms = kit_feedback($ctx, $kit);
    $kit_codes = kit_qr_codes($conn, $ctx, $kit);
    $kit_asked = kit_ad_requests($conn, $ctx, $kit);
    $kit_ads   = kit_ads($conn, $ctx, $kit);
}
$kit_item = fn(array $it, string $group): array => $it['video']
    ? [$u('video.php', ['open' => $it['id']]), $u('video.php', ['copy' => $it['id']])]
    : [design_href($ctx, $it['design']), ''];
$kit_ad = fn(array $ad): string => $u('advertising.php', ['id' => (int)$ad['id']]);
$kit_form = fn(array $x): string => $u('feedback.php', ['form' => (int)$x['id']]);

portal_header($ctx, 'Listing Kit', 'kit');
?>
<link rel="stylesheet" href="/assets/css/kit.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/kit.css') ?>">
  <h1 class="pt-h1">Listing Kit</h1>
  <p class="pt-lead"><?= $kit ? 'Everything for marketing this listing, in one spot.' : ($kit_all ? 'Choose a listing.' : 'A kit opens for each of your listings.') ?></p>
<?php if (!$kit_all): /* No listing at all (the kit is in the menu for everyone since 2026-12-21): what My Listings says, and the way to add a pocket listing. */ ?>
  <section class="pt-section pl-section">
    <h2 class="pt-h2">MLS Listings</h2>
    <div class="pt-card"><p class="pt-card-sub">We do not see any live listings under your name in the MLS right now. If that is wrong, email <a href="mailto:<?= PORTAL_MARKETING_EMAIL ?>"><?= PORTAL_MARKETING_EMAIL ?></a>.</p></div>
  </section>
  <section class="pt-section pl-section">
    <div class="pl-head">
      <h2 class="pt-h2">Pocket Listings</h2>
      <a class="pt-btn main pl-btn" href="<?= ph($u('listings.php', ['add' => 1])) ?>#form">Add a Pocket Listing</a>
    </div>
    <p class="pt-card-sub">Your listings that are not on the MLS. They are never shown on the website.</p>
    <div class="pt-card"><p class="pt-card-sub">You have no pocket listings.</p></div>
  </section>
<?php
else: include __DIR__ . '/../inc/kit_body.php';
endif;
portal_footer();
