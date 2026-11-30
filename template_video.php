<?php
/**
 * template_video.php — Video (Nikki, 2026-11-26: "build video stories and
 * reels ... start with Admin-only for right now"): a 1080 x 1920 MP4 for a
 * story or a reel, from a listing's photos (each moving slowly, with
 * cross-fades) or from one uploaded video clip, with the logo, the words
 * and a closing card. A page of its own, a card on social_media.php; the
 * picture templates are not touched. Super admin only; see inc/video.php.
 *
 * With Weekly Plans and Link in Bio (Nikki, 2026-11-30: "They all need to
 * work together"), all on this admin page, nothing in the files shared with
 * the agents (inc/video_body.php, inc/video_list.php, video_saved.php):
 *   ?week=<YYYY-Www>&slot=<n> (the week page's Video button) → the video is
 *     for that day: its saves go to plan_video_save.php, which files it there;
 *   an open saved video's header, and each card's menu on the first page,
 *     have Add to Weekly Plan (social_plan.php?video=<id>: choose its day)
 *     and Link in bio (social_linkinbio.php?video=<id>), and say where the
 *     video already is.
 */
require_once __DIR__ . '/inc/video.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
$ctx = video_gate($conn);

// The first page is the saved videos (inc/video_list.php). The editor (inc/video_body.php) opens with ?new=1 (a blank
// one), ?open=<id> (a saved one, saved over when it is saved again) or ?copy=<id> (Replicate: everything a saved one
// holds, as a new video).
$vd_edit = isset($_GET['new']) || isset($_GET['open']) || isset($_GET['copy']);
$vd_copy = !isset($_GET['open']) && isset($_GET['copy']);
$vd_open = null;
if (isset($_GET['open']) || isset($_GET['copy'])) {
    $vd_open = video_saved_read($ctx, (string)($_GET['open'] ?? $_GET['copy']));
    if (!$vd_open) { header('Location: template_video.php'); exit; }
}
$vd_listings = video_listings($conn, $ctx);
// ?new=1&listing=<id> (the Weekly Plans' Video button, 2026-11-30): the new video starts on that listing.
$vd_pick = isset($_GET['new']) && isset($vd_listings[(string)($_GET['listing'] ?? '')]) ? (string)$_GET['listing'] : '';
$vd_agents   = video_agents($conn, $ctx);
$vd_href     = fn(array $q) => 'template_video.php?' . http_build_query($q);   // this page with a query (the agents' is portal/video.php)
$vd_clips    = video_clips($ctx);
$csrf = (string)$_SESSION['csrf_token'];
$render_url = 'video_render.php'; $export_url = 'video_export.php'; $clip_url = 'video_clip.php'; $logo_url = 'video_team_logo.php'; $photos_url = 'plan_photos.php'; $saved_url = 'video_saved.php'; $caption_url = 'video_caption.php';
// Made for a day of Weekly Plans (?week=&slot=): the saves go through plan_video_save.php, which files the video with that day.
$vd_day = null;
if ($vd_edit && plan_store_key_ok((string)($_GET['week'] ?? '')) && isset($_GET['slot'])) {
    $ds = plan_week_slots(plan_week_load((string)$_GET['week']))[(int)$_GET['slot']] ?? null;
    if ($ds && $ds['type'] !== 'market') {
        $vd_day = ['week' => (string)$_GET['week'], 'slot' => (int)$_GET['slot'], 'day' => $ds['day'], 'words' => $ds['words']];
        $saved_url = 'plan_video_save.php?' . http_build_query(['week' => $vd_day['week'], 'slot' => $vd_day['slot']]);
    }
}
// Where a saved video already is: the days it is filed with, and its cover on the link in bio page.
$vd_bio = bio_items();
$vd_where = function (string $id) use ($vd_bio): array {
    $pl = plan_video_places($id)[0] ?? null;
    return ['plan' => $pl ? $pl['day'] . ', ' . plan_week_words($pl['week']) : '', 'week' => $pl['week'] ?? '', 'bio' => (bool)bio_find_video($id, $vd_bio)];
};
$vd_acts = '';
if ($vd_day) $vd_acts .= '<a class="btn btn-outline btn-sm" href="social_plan.php?week=' . rawurlencode($vd_day['week']) . '"><i class="ti ti-calendar-week"></i> Back to the week</a> ';
if ($vd_open && !$vd_copy) {
    $w = $vd_where($vd_open['id']);
    $vd_acts .= $w['plan'] !== '' ? '<a class="btn btn-outline btn-sm" href="social_plan.php?week=' . rawurlencode($w['week']) . '" title="Open that week"><i class="ti ti-calendar-week"></i> In the plan: ' . htmlspecialchars($w['plan'], ENT_QUOTES, 'UTF-8') . '</a> '
                                  : '<a class="btn btn-outline btn-sm" href="social_plan.php?video=' . rawurlencode($vd_open['id']) . '"><i class="ti ti-calendar-plus"></i> Add to Weekly Plan</a> ';
    $vd_acts .= '<a class="btn btn-outline btn-sm" href="social_linkinbio.php?video=' . rawurlencode($vd_open['id']) . '"><i class="ti ti-link"></i> ' . ($w['bio'] ? 'In bio ✓' : 'Link in bio') . '</a> ';
}
// My Photos: the person's own uploads go through the social tools' endpoints, into the same folder those tools read.
require_once __DIR__ . '/inc/video_ai.php';
$suggest_url = video_ai_enabled() ? 'video_suggest.php' : '';   // Suggest Texts, when the Claude API key and client are there
$upload_url = social_url($ctx, '/portal/social_upload.php'); $delete_url = social_url($ctx, '/portal/social_delete.php');

admin_tool_header([
    'title'   => 'Video',
    'hint'    => ($vd_day ? 'Weekly Plans · ' . plan_week_words($vd_day['week']) . ' · ' . $vd_day['day'] . ', ' . $vd_day['words'] . '. It is added to that day when you make it or save it. ' : '') . 'A story or reel as a video: a listing\'s photos in motion, or a video clip you upload, with the logo, the text and a closing card. It downloads as an MP4; add music in Instagram when you post.',
    'actions' => $vd_acts . ($vd_edit ? '<a class="btn btn-outline btn-sm" href="template_video.php"><i class="ti ti-movie"></i> Saved videos</a> ' : '') . '<a class="btn btn-outline btn-sm" href="social_media.php"><i class="ti ti-brand-instagram"></i> Social Media</a>',
    'styles'  => ['/assets/css/social.css'],
    'active'  => 'social',
    'css'     => video_page_css(),
]);
include __DIR__ . ($vd_edit ? '/inc/video_body.php' : '/inc/video_list.php');
if ($vd_pick !== ''): // the editor has started on its first listing: choosing this one is the same as choosing it by hand ?>
<script>
(function () {
  var s = document.getElementById('vdListing'), id = <?= json_encode($vd_pick, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?>;
  if (!s || s.value === id) return;
  s.value = id;
  if (s.value === id) s.dispatchEvent(new Event('change', { bubbles: true }));
})();
</script>
<?php endif;
if (!$vd_edit): // the first page: each card's menu gets Add to Weekly Plan and Link in bio, and the card says where the video already is
    $vd_map = []; foreach (video_saved_list($ctx) as $s) $vd_map[$s['id']] = $vd_where($s['id']); ?>
<script>
(function () {
  var W = <?= json_encode($vd_map ?: new stdClass(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  document.querySelectorAll('.vl-card').forEach(function (card) {
    var id = card.dataset.id, w = W[id], menu = card.querySelector('.vl-menu'), del = menu && menu.querySelector('.vl-del');
    if (!w || !menu) return;
    var link = function (href, text) { var a = document.createElement('a'); a.href = href; a.textContent = text; menu.insertBefore(a, del); };
    link(w.plan ? 'social_plan.php?week=' + encodeURIComponent(w.week) : 'social_plan.php?video=' + encodeURIComponent(id), w.plan ? 'Open its week' : 'Add to Weekly Plan');
    link('social_linkinbio.php?video=' + encodeURIComponent(id), w.bio ? 'In bio ✓' : 'Link in bio');
    var said = [w.plan ? 'In the plan: ' + w.plan : '', w.bio ? 'In bio' : ''].filter(Boolean).join('  ·  ');
    if (said) { var p = document.createElement('p'); p.className = 'vl-when'; p.textContent = said; card.querySelector('.vl-body').insertBefore(p, card.querySelector('.vl-more')); }
  });
})();
</script>
<?php endif;
admin_tool_footer();
