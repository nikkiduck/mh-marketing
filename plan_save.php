<?php
/**
 * plan_save.php — writes to the Weekly Plans store (inc/plan_store.php,
 * 2026-11-03) and returns to the week page. POST with the CSRF token,
 * plan_week (YYYY-Www), plan_slot (0 to 7) and plan_action:
 *   item    the builder's form (its Save to the week button): kept as the
 *           slot's post or story piece by the form's size (2026-11-09; the
 *           other piece stays), with the caption and a one-line summary
 *   done    tick or untick an Other slot: done=1|0 (the market slot's ticks
 *           are per slide, below)
 *   slides  the market slot's slide list (2026-11-09): slide_action=done|
 *           undone|remove with slide=<index>, or add with place (a
 *           market_card_defs() key) + ptype (SF|TC); the first change to a
 *           slot still on its suggestion keeps the suggestion as the list
 *   clear   drop the slot's piece (back to the suggestion); with
 *           plan_piece=post|story only that piece
 *   kind    give the slot another content kind for this week (the Content
 *           dropdown, 2026-11-09): slot_kind (a plan_slot_options() key),
 *           slot_words for Other; a piece saved under another kind is dropped
 *   day     show the slot's piece under another day of the week (the Day
 *           picker, 2026-11-12): day (a PLAN_DAYS name); nothing saved is
 *           lost; a Branding story cannot go to a day that has one
 *   pick    the listing a Property slot uses this week (the listing
 *           dropdown, 2026-11-30): listing (a plan_listings() id, or
 *           nothing for the suggestion); nothing saved is touched
 *   video   file one of the Video tool's saved videos with the slot
 *           (2026-11-30): video=<saved video id>; clear with
 *           plan_piece=video takes it off the day (the video itself stays)
 *   branding_days  the week's Branding Story days (2026-11-09): days[] of
 *           PLAN_DAYS names; an unticked day's Branding slot goes, with
 *           anything saved in it
 *   status  the week: status=planned|open
 * A builder that was NOT opened from a week (2026-11-30) names the day in
 * plan_target ("<week>|<slot>", from plan_targets(): the Save to the week
 * picker of inc/plan_admin_extras.php). The builders' Link in bio button
 * posts here with then=bio: opened from a week, the post is saved to its day
 * and the Link in Bio page opens for it; opened on its own, the form is
 * handed to the Link in Bio page as it is (bio_offer in the session) and
 * nothing is saved to a week.
 * Super admin only (plan_gate()).
 */
require_once __DIR__ . '/inc/plan.php';

$ctx = plan_gate($conn);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !portal_csrf_ok()) {
    portal_stop('Please try again', 'That page had been open too long. Go back, reload it, and save again.');
}
$week = (string)($_POST['plan_week'] ?? '');
$slot = (int)($_POST['plan_slot'] ?? -1);
$then_bio = (string)($_POST['then'] ?? '') === 'bio';
// A builder on its own: Link in bio hands the form over as it is; Save to the week names its day in the picker.
if ($week === '' && $then_bio) {
    $kind = (string)($_POST['kind'] ?? '');
    $form = plan_form_from_post($_POST);
    if (plan_piece_bucket($form) === 'story') portal_stop('A story has no cover', 'A story is gone in a day, so it is not put on the link in bio page: its link goes in the story\'s sticker. Choose Post or Square Post, then Link in bio.');
    $r = plan_post_from_request($conn, $ctx, $form);
    if (is_string($r)) portal_stop('Nothing to add yet', ph($r));
    $_SESSION['bio_offer'] = ['kind' => $kind, 'form' => $form, 'summary' => plan_item_summary($conn, $kind, $form), 'at' => time()];
    header('Location: social_linkinbio.php?offer=post'); exit;
}
if ($week === '' && preg_match('/^(\d{4}-W\d{2})\|(\d{1,3})$/', (string)($_POST['plan_target'] ?? ''), $tm)) { $week = $tm[1]; $slot = (int)$tm[2]; }
if ($week === '' && isset($_POST['plan_target'])) portal_stop('Which day?', 'Choose the day in the list beside Save to the week, then save again.');
if (!plan_store_key_ok($week)) portal_stop('Which week?', 'The week was missing from the request. Go back to Weekly Plans and try again.');
$plan  = plan_week_load($week);
$slots = plan_week_slots($plan);   // the week's own content choices (2026-11-09)
$action = (string)($_POST['plan_action'] ?? 'item');
$back = 'social_plan.php?week=' . rawurlencode($week);

if ($action === 'branding_days') {
    plan_week_set_branding_days($week, (array)($_POST['days'] ?? []));
    header('Location: ' . $back); exit;
}
if ($action === 'status') {
    plan_week_set_status($week, (string)($_POST['status'] ?? 'open'));
    header('Location: ' . $back); exit;
}
if (!isset($slots[$slot])) portal_stop('Which piece?', 'That day and piece are not in the plan\'s week. Go back to Weekly Plans and try again.');
$def = $slots[$slot];

if ($action === 'kind') {
    if (!plan_slot_set_kind($week, $slot, (string)($_POST['slot_kind'] ?? ''), (string)($_POST['slot_words'] ?? ''))) {
        portal_stop('That content is not one of the plan\'s', 'Go back to Weekly Plans and choose again.');
    }
    header('Location: ' . $back); exit;
}
if ($action === 'day') {
    $to = plan_slot_set_day($week, $slot, (string)($_POST['day'] ?? ''));
    if ($to < 0) portal_stop('That day cannot take it', 'A Branding story is already on that day. Go back to Weekly Plans and choose another day.');
    header('Location: ' . $back . '&moved=' . $to); exit;
}
if ($action === 'pick') {
    $lid = (string)($_POST['listing'] ?? '');
    if ($def['type'] !== 'property' || ($lid !== '' && !plan_listing($conn, $lid)) || !plan_slot_set_pick($week, $slot, $lid)) {
        portal_stop('That listing cannot be chosen', 'It is no longer in the feed, or the day is not a Property piece. Go back to Weekly Plans and choose again.');
    }
    header('Location: ' . $back); exit;
}
if ($action === 'video') {
    require_once __DIR__ . '/inc/video.php';
    $vs = video_saved_read($ctx, (string)($_POST['video'] ?? ''));
    if (!$vs) portal_stop('That video is not in Saved videos', 'Open Video, save the video, and add it to the week from there.');
    if (!plan_video_set($week, $slot, ['id' => $vs['id'], 'name' => $vs['name'], 'secs' => (float)($vs['data']['secs'] ?? 0), 'uid' => (int)$ctx['user']['id']])) {
        portal_stop('That day cannot take a video', 'A Market Stats day is a list of slides. Go back to Weekly Plans and choose another day.');
    }
    header('Location: ' . $back . '&saved=' . $slot); exit;
}
if ($action === 'clear') {
    $pc = (string)($_POST['plan_piece'] ?? '');
    if ($pc === 'video') plan_video_clear($week, $slot);
    elseif ($pc === 'post' || $pc === 'story') plan_piece_clear($week, $slot, $pc); else plan_item_clear($week, $slot);
    header('Location: ' . $back . '&cleared=' . $slot); exit;
}
if ($action === 'slides') {
    if ($def['type'] !== 'market') portal_stop('Not a Market Stats day', 'Slides belong to a Market Stats day. Go back to Weekly Plans and try again.');
    $n = 0; foreach ($slots as $j => $s2) if ($j < $slot && $s2['type'] === 'market') $n++;   // the nth market slot of the week steps the suggested pair on
    $slides = plan_market_slides($plan['items'][$slot] ?? null, plan_week($week)['index'], $n);
    $what = (string)($_POST['slide_action'] ?? ''); $k = (int)($_POST['slide'] ?? -1);
    if ($what === 'add') $slides[] = ['place' => (string)($_POST['place'] ?? ''), 'ptype' => (string)($_POST['ptype'] ?? ''), 'done' => false];
    elseif (isset($slides[$k]) && ($what === 'done' || $what === 'undone')) $slides[$k]['done'] = $what === 'done';
    elseif (isset($slides[$k]) && $what === 'remove') array_splice($slides, $k, 1);
    else portal_stop('Which slide?', 'That slide is not on the day any more. Go back to Weekly Plans and try again.');
    plan_market_slides_save($week, $slot, $slides);
    header('Location: ' . $back); exit;
}
if ($action === 'done') {
    $vid = plan_item_video($plan['items'][$slot] ?? null);   // a video filed with the day stays through the tick (2026-11-30)
    if (!empty($_POST['done'])) plan_item_save($week, $slot, ['kind' => $def['type'], 'done' => true, 'saved_at' => date('c')] + ($vid ? ['video' => $vid] : []));
    elseif ($vid) plan_item_save($week, $slot, ['kind' => $def['type'], 'video' => $vid, 'saved_at' => (string)$vid['saved_at']]);
    else plan_item_clear($week, $slot);
    header('Location: ' . $back); exit;
}

// A builder's piece: the form must render (the same check the download makes) before it is kept.
$kind = (string)($_POST['kind'] ?? '');
if ($kind !== $def['type']) portal_stop('Wrong tool for the day', 'This slot is a ' . ph($def['words']) . '; the form came from the ' . ph(plan_kinds()[$kind] ?? $kind) . ' tool.');
$form = plan_form_from_post($_POST);
$r = plan_post_from_request($conn, $ctx, $form);
if (is_string($r)) portal_stop('Nothing to save yet', ph($r));
$piece = [
    'form'     => $form,
    'caption'  => mb_substr(trim(str_replace("\r", '', (string)($_POST['caption'] ?? ''))), 0, 2200),
    'summary'  => plan_item_summary($conn, $kind, $form),
    'frames'   => count($r['frames']),
    'saved_at' => date('c'),
];
if (!plan_piece_save($week, $slot, $kind, plan_piece_bucket($form), $piece)) {
    portal_stop('The week could not be saved', 'The plans folder on the server would not take the file. Email ' . PORTAL_MARKETING_EMAIL . ' and we will sort it out.');
}
// Link in bio from a builder opened for a week: the post is saved, now its cover (the Add this post box, with the week's piece behind it).
if ($then_bio && plan_piece_bucket($form) === 'post') { header('Location: social_linkinbio.php?week=' . rawurlencode($week) . '&slot=' . $slot); exit; }
header('Location: ' . $back . '&saved=' . $slot);
exit;
