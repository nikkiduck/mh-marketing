<?php
/**
 * template_ad.php — Digital Ads (PROTOTYPE, Nikki, 2026-11-09): a property
 * ad for the newspapers' web sites as an animated GIF of up to three slides
 * (headline, headline + price, Presented by), in seven sizes since
 * 2026-11-11, each under 1 MB, plus the slides as 2x JPGs for Photoshop. Super admin only; see inc/ads.php.
 * Its own area, reached from the Digital Ads card on Admin Home (Nikki,
 * 2026-11-18: "it doesn't belong in Social Media"); it was a card on
 * social_media.php until then. Since 2026-11-28 the Admin Home card is
 * Digital + Print (digital_print.php), which lists this beside the print
 * pieces.
 */
require_once __DIR__ . '/inc/ads.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_once __DIR__ . '/inc/ad_clicks.php';   // mk_ad_outlets(): Add to placement (2026-11-29)
$ctx = plan_gate($conn);

$ad_listings = plan_listings($conn);
$ad_agents   = plan_agents($conn);
$ad_phones   = ads_agent_phones($conn);
$csrf = (string)$_SESSION['csrf_token'];
$render_url = 'ad_render.php'; $export_url = 'ad_export.php'; $photos_url = 'plan_photos.php';
$info_url = 'ad_listing_info.php';   // Listing Info (2026-11-29)
$place_url = 'ad_place.php'; $ad_teams = ads_place_teams($conn);   // Add to placement (2026-11-29): the agents, then the team accounts
$saved_url = 'ad_saved.php'; $ad_saved = ads_saved_list($conn, $ctx);   // saved ads (2026-11-29)
$ad_open = (string)($_GET['open'] ?? ''); if (!ads_saved_id_ok($ad_open)) $ad_open = '';   // ?open=<id>: a saved ad opened from the Digital + Print page
$upload_url = social_url($ctx, '/portal/social_upload.php'); $delete_url = social_url($ctx, '/portal/social_delete.php');   // her own photos, the Instagram tools' uploads (2026-11-28)

admin_tool_header([
    'title'   => 'Digital Ads',
    'hint'    => 'A property ad for the Vail Daily and Aspen Daily News sites in seven sizes: up to five slides as a looping GIF under 1 MB, or the slides as hi-res JPGs. Two layouts: Full Bleed and Classic.',
    'actions' => '<a class="btn btn-outline btn-sm" href="digital_print.php"><i class="ti ti-ad-2"></i> Digital + Print</a>',   // its landing since 2026-11-28
    'styles'  => ['/assets/css/social.css'],
    'css'     => plan_admin_css() . '
    .wrap { max-width:1180px; }
    .ad-bar { display:flex; flex-wrap:wrap; gap:10px 24px; align-items:center; justify-content:space-between; margin:0 0 14px; }
    .ad-pills { display:flex; flex-wrap:wrap; gap:6px; align-items:center; }
    .ad-pills-l { font-size:12px; font-weight:600; letter-spacing:.08em; text-transform:uppercase; color:#6b7a8f; margin-right:4px; }
    .ad-pill { font:500 13px/1 var(--sans); padding:8px 13px; border:1.5px solid #dfe3e8; border-radius:999px; background:#fff; color:#1f242c; cursor:pointer; white-space:nowrap; }
    .ad-pill:hover { border-color:#4a5566; }
    .ad-pill.on { border-color:#4a5566; background:#4a5566; color:#fff; }
    .ad-pill b { font-weight:600; opacity:.7; margin-right:2px; }
    .ad-stages { display:flex; flex-wrap:wrap; align-items:flex-start; gap:10px 12px; margin:0 0 14px; }
    .ad-stages:empty { display:none; }
    .ad-pill:disabled { opacity:.35; cursor:not-allowed; }
    .ad-stage { cursor:pointer; flex:none; max-width:100%; }
    .ad-stage-none { width:100%; box-sizing:border-box; margin:0; padding:14px; border:1px dashed #cfd5dd; border-radius:6px; font-size:13px; color:#6b7a8f; }
    .ad-stage-l { font-size:11px; font-weight:600; letter-spacing:.08em; text-transform:uppercase; color:#6b7a8f; margin:0 0 5px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .ad-stage-box { position:relative; width:100%; overflow:hidden; border-radius:6px; background:#2b3038; box-shadow:0 0 0 2px transparent; transition:box-shadow .15s; }
    .ad-stage-box iframe { position:absolute; left:0; top:0; border:0; transform-origin:0 0; pointer-events:none; background:#2b3038; }
    .sp-btn:disabled { opacity:.4; cursor:not-allowed; }
    .ad-busy { position:absolute; right:10px; top:10px; width:10px; height:10px; border-radius:50%; background:#aebbcc; opacity:0; transition:opacity .2s; }
    .ad-busy.on { opacity:1; animation:adpulse 1s infinite; }
    @keyframes adpulse { 50% { opacity:.3; } }
    .ad-grid { display:grid; grid-template-columns:1fr; gap:0 20px; }
    .ad-listing-row { display:grid; grid-template-columns:1fr; gap:12px 16px; align-items:end; }
    /* The slides, each with its preview above its text, take the wider column; the photo tools keep beside them down the page. */
    @media (min-width:900px) {
      .ad-grid { grid-template-columns:minmax(0, 1.5fr) minmax(0, 1fr); align-items:start; }
      .ad-listing-row { grid-template-columns:3fr 1.3fr 1fr; }
      .ad-side { position:sticky; top:80px; max-height:calc(100vh - 96px); overflow-y:auto; border-radius:14px; }
      .ad-side .sp-step:last-child { margin-bottom:0; }
    }
    .ad-slide-n { flex:none; font:600 12px/1 var(--sans); font-style:normal; letter-spacing:.08em; text-transform:uppercase; padding:7px 11px; border-radius:999px; background:#dfe3e8; color:#1f242c; }
    .ad-slide.act .ad-slide-n { background:#4a5566; color:#fff; }
    .ad-slide.off .ad-slide-n { background:#f0f1f3; color:#8a94a3; }
    .ad-slide .sp-two { margin-bottom:10px; }
    .ad-for { margin:0 0 12px; }
    .ad-slide .sp-step-h { margin-bottom:12px; }
    .ad-remove { margin-left:auto; background:none; border:0; padding:0; font:400 13px/1 var(--sans); color:#4a5569; text-decoration:underline; cursor:pointer; }
    .ad-remove:hover { color:#8f2424; }
    .ad-opts { display:flex; flex-wrap:wrap; align-items:center; gap:8px 22px; margin:0 0 12px; }
    .ad-opts .sp-check { margin:0; }
    .ad-head-size { flex:1 1 220px; grid-template-columns:1fr; margin:0; }
    .ad-f-text .sp-two { margin-top:10px; }
    .ad-info-btn { margin-left:auto; font:500 13px/1 var(--sans); padding:9px 14px; }
    .ad-info { width:min(720px, calc(100vw - 32px)); max-height:calc(100vh - 64px); padding:0; border:0; border-radius:14px; box-shadow:0 24px 60px rgba(20,24,30,.35); color:#1f242c; }
    .ad-info::backdrop { background:rgba(20,24,30,.55); }
    .ad-info-h { display:flex; align-items:center; justify-content:space-between; padding:18px 22px 12px; border-bottom:1px solid #dfe3e8; position:sticky; top:0; background:#fff; }
    .ad-info-h h2 { margin:0; font-family:var(--sans); font-size:18px; font-weight:500; color:var(--slate-deep); }
    .ad-info-x { background:none; border:0; font-size:28px; line-height:1; color:#4a5569; cursor:pointer; padding:0 4px; }
    .ad-info-b { padding:6px 22px 22px; }
    .ad-info-b section { padding:14px 0; border-bottom:1px solid #eef0f3; }
    .ad-info-b section:last-child { border-bottom:0; padding-bottom:0; }
    .ad-info-l { display:flex; align-items:center; justify-content:space-between; gap:12px; margin:0 0 6px; }
    .ad-info-l span { font-size:12px; font-weight:600; letter-spacing:.08em; text-transform:uppercase; color:#6b7a8f; }
    .ad-copy { font:500 13px/1 var(--sans); padding:7px 12px; border:1.5px solid #dfe3e8; border-radius:999px; background:#fff; color:#1f242c; cursor:pointer; }
    .ad-copy:hover { border-color:#4a5566; }
    .ad-info-t { margin:0; font-size:15px; line-height:1.55; white-space:pre-wrap; }
    .ad-info-wait { margin:16px 0 0; font-size:14px; color:#6b7a8f; }
    .ad-add { display:flex; flex-wrap:wrap; align-items:center; gap:8px 14px; margin:0 0 16px; }
    .ad-saved { margin:0 0 16px; }
    .ad-saved > summary { cursor:pointer; list-style:none; margin:0; }   /* its type comes from .sp-step-h, the same as the Listing heading */
    .ad-saved > summary::-webkit-details-marker { display:none; }
    .ad-saved > summary::before { content:"›"; font:400 18px/1 var(--sans); color:#6b7a8f; transition:transform .15s; }
    .ad-saved[open] > summary::before { transform:rotate(90deg); }
    .ad-saved > summary b { font:600 11px/1 var(--sans); padding:4px 8px; border-radius:999px; background:#dfe3e8; color:#1f242c; }
    .ad-saved-list { margin:12px 0 0; max-height:330px; overflow-y:auto; }
    .ad-saved-row { display:grid; grid-template-columns:72px minmax(0, 1fr) auto; gap:12px; align-items:center; padding:8px 0; border-top:1px solid #eef0f3; }
    .ad-saved-row:first-child { border-top:0; }
    .ad-saved-row img, .ad-saved-row .ad-saved-ph { width:72px; height:48px; object-fit:cover; border-radius:5px; background:#dfe3e8; display:block; }
    .ad-saved-row.on .ad-saved-n { font-weight:600; }
    .ad-saved-n { font-size:15px; color:#1f242c; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .ad-saved-m { font-size:13px; color:#6b7a8f; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .ad-saved-a { display:flex; gap:14px; align-items:center; }
    .ad-saved-a button { background:none; border:0; padding:0; font:500 13px/1 var(--sans); color:#4a5569; text-decoration:underline; cursor:pointer; }
    .ad-saved-a button.del:hover { color:#8f2424; }
    .ad-saved-a button:disabled { color:#aab2bd; text-decoration:none; cursor:default; }
    .ad-save { display:grid; grid-template-columns:minmax(0, 1fr) auto auto; gap:10px; align-items:end; margin:0 0 6px; }
    .ad-save .sp-btn { white-space:nowrap; font-size:14px; padding:9px 18px; min-height:0; line-height:1.3; margin:0 0 1px; }
    .ad-save-msg { margin:0 0 14px; font-size:13px; color:#6b7a8f; min-height:1.2em; }
    .ad-add .sp-note { margin:0; }
    .ad-place { margin:18px 0 0; padding:16px 0 0; border-top:1px solid #dfe3e8; }
    .ad-place-h { margin:0 0 12px; font:600 12px/1 var(--sans); letter-spacing:.08em; text-transform:uppercase; color:#6b7a8f; }
    .ad-place .sp-two { margin-bottom:10px; }
    .ad-place .sp-two[hidden] { display:none; }
    .ad-place .sp-help a { color:#1f242c; }
    .ad-side .ad-grad .sp-ranges { grid-template-columns:1fr; }
    /* One size in view: each preview stays under the header while its card scrolls, so a change shows as it is made. */
    .ad-col.one .ad-stages { position:sticky; top:64px; z-index:3; background:var(--card, #fff); padding:8px 0 10px; margin:-8px 0 4px; }
    .ad-framer { max-width:none; }
    .ad-photos { display:grid; grid-template-columns:repeat(auto-fill, minmax(92px, 1fr)); gap:8px; margin-top:14px; }
    .ad-photos .sp-photo { position:relative; display:block; aspect-ratio:4 / 3; overflow:hidden; border-radius:6px; cursor:pointer; outline:3px solid transparent; outline-offset:-3px; }
    .ad-photos .sp-photo img { display:block; width:100%; height:100%; object-fit:cover; }
    .ad-photos .sp-photo.on { outline-color:#4a5566; }
    .ad-photos .sp-photo img { aspect-ratio:auto; border:0; border-radius:0; }
    .ad-photos .sp-grp, .ad-photos .ad-lib { grid-column:1 / -1; }
    .ad-photos .ad-lib { font-size:12px; font-weight:600; letter-spacing:.08em; text-transform:uppercase; color:#6b7a8f; margin:12px 0 0; padding-top:12px; border-top:1px solid #dfe3e8; }
    .ad-photos .ad-none { grid-column:1 / -1; font-size:13px; color:#6b7a8f; margin:0 0 4px; }
    .ad-grad { margin-top:14px; }
    .ad-grad .sp-ranges { margin-top:8px; }
    .ad-psize-out { font-weight:600; font-size:13px; color:#1f242c; margin-left:8px; }
    .ad-marks { display:flex; flex-wrap:wrap; gap:6px; align-items:center; padding:2px 0 4px; }
    .ad-marks:empty { display:none; }
    .ad-mark { font:500 14px/1 var(--sans); padding:6px 12px; border:1.5px solid #dfe3e8; border-radius:999px; background:#fff; color:#1f242c; cursor:pointer; font-variant-numeric:diagonal-fractions; }
    .ad-mark:hover { border-color:#4a5566; }
    .ad-mark.on { border-color:#4a5566; background:#4a5566; color:#fff; }
    .ad-grad-reset { background:none; border:0; padding:0; margin-left:8px; font:inherit; font-size:13px; color:#4a5569; text-decoration:underline; cursor:pointer; }
    .ad-badge { position:absolute; left:6px; top:6px; font:600 11px/1 var(--sans); letter-spacing:.1em; color:#fff; background:rgba(43,48,56,.9); border-radius:999px; padding:4px 7px; }
    .ad-badge:empty { display:none; }
    .sp-help.bad { color:#8f2424; }
    .sp-field textarea { font-family:inherit; }
    ',
]);
if (!$ad_listings) {
    echo '<div class="note">No Mont Haus listings are in the feed right now (hs_listing_state is empty or the sync has not run).</div>';
} else {
    include __DIR__ . '/inc/ads_body.php';
}
admin_tool_footer();
