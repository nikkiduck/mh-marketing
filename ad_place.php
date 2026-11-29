<?php
/**
 * ad_place.php — a digital ad onto an agent's Advertising placement (Nikki,
 * 2026-11-29: "I create a digital ad ... I can choose to Add to existing
 * advertising placement or Add to new advertising placement for a selected
 * Agent"). Super admin only, as the Digital Ads page is.
 *
 *   GET ?agent=<id>  → JSON {placements: [{id, text}]}: that agent's digital
 *                      placements, newest first.
 *   POST             → the builder form (csrf_token, `size` in view) with
 *                      place_agent, place_campaign (an id, or "new" with
 *                      place_platform and place_name) and place_sizes (one |
 *                      all). Each GIF is made as a download is, stored as a
 *                      creative on the placement (inc/creatives.php, so the
 *                      agent's portal shows it) labelled with its size, and
 *                      given its tagged link: the listing's page on
 *                      monthaus.com with the outlet, the size, the address
 *                      and the creative's own id (inc/ad_clicks.php); a UTM
 *                      box filled on an existing placement replaces that
 *                      tag. JSON
 *                      {ok, url, added}; `url` is the placement on the
 *                      agent's Advertising tab, open for editing.
 *
 * A new placement is saved with its outlet and name only, Planned, with no
 * dates and no budget: nothing reaches Financials until she types the buy.
 * A shared placement's other copies get each creative too (mk_mirror_asset_add()).
 */
require_once __DIR__ . '/inc/ads.php';
require_once __DIR__ . '/inc/creatives.php';
require_once __DIR__ . '/inc/ad_clicks.php';

$ctx = plan_gate($conn);
session_write_close();
$json = function (array $a, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
$outlets = mk_ad_outlets();
$has_medium = mk_column_exists($conn, 'marketing_campaigns', 'medium');

/** An agent's digital placements, newest first: [['id', 'text'], …]. */
$placements = function (int $agent) use ($conn, $outlets, $has_medium): array {
    $st = $conn->prepare("SELECT id, platform, name, status, start_date, end_date FROM marketing_campaigns
                           WHERE intake_id = ?" . ($has_medium ? " AND medium = 'digital'" : '') . "
                           ORDER BY COALESCE(start_date, created_at) DESC, id DESC");
    $st->bind_param('i', $agent); $st->execute();
    $out = [];
    foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $c) {
        $run = $c['start_date'] ? date('n/j/y', strtotime($c['start_date'])) . ($c['end_date'] ? ' to ' . date('n/j/y', strtotime($c['end_date'])) : '') : 'no dates';
        $out[] = ['id' => (int)$c['id'], 'text' => implode(' · ', array_filter([$outlets[$c['platform']] ?? ucwords(str_replace('_', ' ', (string)$c['platform'])), trim((string)$c['name']), $run, ucfirst((string)$c['status'])]))];
    }
    $st->close();
    return $out;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $json(['placements' => $placements((int)($_GET['agent'] ?? 0))]);
}
if (!portal_csrf_ok()) $json(['error' => 'That page had been open too long. Reload it and try again.'], 400);

$agent_id = (int)($_POST['place_agent'] ?? 0);
$st = $conn->prepare("SELECT id FROM marketing_intakes WHERE id = ? LIMIT 1");
$st->bind_param('i', $agent_id); $st->execute();
$agent_ok = (bool)$st->get_result()->fetch_row(); $st->close();
if (!$agent_ok) $json(['error' => 'Choose an agent.'], 400);

$ad = ads_from_request($conn, $ctx, $_POST);
if (is_string($ad)) $json(['error' => $ad], 400);
$base = (string)($ad['listing']['url'] ?? '');
if (!preg_match('~^https://[^\s]+$~', $base)) $json(['error' => 'This listing has no page on monthaus.com to link to.'], 400);

// The placement: one of this agent's digital ones, or a new one with its outlet and name.
$which = (string)($_POST['place_campaign'] ?? ''); $own_tags = [];
if ($which === 'new') {
    $platform = (string)($_POST['place_platform'] ?? '');
    $name = mb_substr(trim(preg_replace('/\s+/', ' ', (string)($_POST['place_name'] ?? ''))), 0, 255);
    if (!isset($outlets[$platform])) $json(['error' => 'Choose the outlet.'], 400);
    if ($name === '') $json(['error' => 'Give the placement a name.'], 400);
    $src = mk_ad_source($platform); $med = 'web'; $content = mk_ad_content((string)$ad['listing']['address']);
    $st = $conn->prepare("INSERT INTO marketing_campaigns (intake_id, platform, name, utm_source, utm_medium, utm_content, status) VALUES (?,?,?,?,?,?,'planned')");
    $st->bind_param('isssss', $agent_id, $platform, $name, $src, $med, $content);
    $st->execute();
    $cid = (int)$st->insert_id;
    $st->close();
    if ($cid <= 0) $json(['error' => 'The placement could not be saved. Please try again.'], 500);
} else {
    $cid = (int)$which;
    $st = $conn->prepare("SELECT platform, utm_source, utm_medium, utm_campaign, utm_content FROM marketing_campaigns WHERE id = ? AND intake_id = ?" . ($has_medium ? " AND medium = 'digital'" : '') . " LIMIT 1");
    $st->bind_param('ii', $cid, $agent_id); $st->execute();
    $row = $st->get_result()->fetch_assoc(); $st->close();
    if (!$row) $json(['error' => 'Choose a placement.'], 400);
    $platform = (string)$row['platform'];
    // The placement's own UTM boxes are the tags on its ads: one with something in it replaces the ad's own tag
    // (agent.php writes them onto these links on every save too).
    foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'] as $u) if (trim((string)$row[$u]) !== '') $own_tags[$u] = trim((string)$row[$u]);
}

$sizes = ($_POST['place_sizes'] ?? '') === 'all' ? ads_style_sizes((string)($ad['style'] ?? 'classic')) : [$ad['size']];
set_time_limit(600);
$content = mk_ad_content((string)$ad['listing']['address']);
$added = 0; $now = date('Y-m-d H:i:s');
foreach ($sizes as $size) {
    $a = ads_for_size($ad, $size);
    $g = ads_export_gif($a);
    if ($g === null) break;
    $tmp = tempnam(sys_get_temp_dir(), 'mh-adp-');
    if ($tmp === false || file_put_contents($tmp, $g['gif']) === false) break;
    $name = ads_filename($a, 'gif');
    $img = mk_store_creative_from_path($tmp, $name);
    if (isset($img['error'])) { @unlink($tmp); break; }
    social_keep_copy($ctx, $name, $g['gif']);   // the copy every download leaves

    $label = $size; $furl = '';
    $st = $conn->prepare("INSERT INTO marketing_campaign_assets (campaign_id, label, file_url, file_type, image_file, image_orig_name, image_thumb, image_uploaded_at)
                          VALUES (?, ?, ?, 'file', ?, ?, ?, ?)");
    $st->bind_param('issssss', $cid, $label, $furl, $img['file'], $img['orig'], $img['thumb'], $now);
    $st->execute();
    $aid = (int)$st->insert_id;
    $st->close();
    if ($aid <= 0) { mk_delete_creative_files($img['file'], $img['thumb']); break; }

    // The link carries the creative's own id, so it is written once the row has one.
    $link = mk_ad_retag(mk_ad_tagged_url($base, $platform, $size, $content, $aid), $own_tags);
    $st = $conn->prepare("UPDATE marketing_campaign_assets SET target_url = ? WHERE id = ?");
    $st->bind_param('si', $link, $aid);
    $st->execute();
    $st->close();
    mk_mirror_asset_add($conn, $cid, $aid);   // a shared placement: the other agents' copies get it too
    $added++;
}

$url = "agent.php?id={$agent_id}&tab=advertising&edit_camp={$cid}#camp-{$cid}";
if ($added === 0) $json(['error' => 'The GIF could not be made. Try again in a minute.'] + ($which === 'new' ? ['url' => $url] : []), 500);
$json(['ok' => true, 'url' => $url, 'added' => $added, 'asked' => count($sizes)]);
