<?php
/**
 * ad_sheet.php — one paper's ads for a month, for the paper to traffic them:
 * each position, each ad's name and its days or share, the files to download
 * by size, the link each goes to and when it last changed. Never who an ad
 * is for (Nikki, 2026-12-04: "they don't need to know"). It replaces the Google
 * Sheet the paper read (Nikki, 2026-12-02). PUBLIC: no sign-in.
 *
 *   ad_sheet.php?k=KEY            this month
 *   ad_sheet.php?k=KEY&m=2026-11  another month (the months that have ads
 *                                 are listed, as the sheet's tabs were)
 *   ad_sheet.php?k=KEY&file=123   download one art file of this paper's
 *
 * The key (marketing_ad_sheets.token, 32 hex, one per paper, made the first
 * time Sheet for the paper is clicked on advertising.php) is the only way
 * in, and it opens that one paper's month ads and nothing else: never a
 * cost, who pays, a click count, an agent's page or another paper. A file
 * is sent only when it belongs to a month ad at this paper.
 */
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/schema.php';
require_once __DIR__ . '/inc/financials.php';
require_once __DIR__ . '/inc/creatives.php';
require_once __DIR__ . '/inc/ad_clicks.php';
require_once __DIR__ . '/inc/ad_months.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$e     = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$key   = (string)($_GET['k'] ?? '');
$plat  = mkad_ready($conn) ? mkad_sheet_platform($conn, $key) : '';
$label = mkad_outlets()[$plat] ?? '';
if ($plat === '' || $label === '') {
    http_response_code(404);
    exit('This link does not open anything. Please ask Mont Haus for the current one.');
}

// ── One file ───────────────────────────────────────────────────────────────
if (isset($_GET['file'])) {
    $aid = (int)$_GET['file'];
    $s = $conn->prepare("SELECT a.image_file, a.image_orig_name FROM marketing_campaign_assets a
                           JOIN marketing_campaigns c ON c.id = a.campaign_id
                          WHERE a.id = ? AND c.platform = ? AND c.buy_id IS NOT NULL AND a.image_file IS NOT NULL LIMIT 1");
    $s->bind_param('is', $aid, $plat); $s->execute();
    $f = $s->get_result()->fetch_assoc(); $s->close();
    if (!$f) { http_response_code(404); exit('That file could not be found.'); }
    mk_send_creative($f['image_file'], $f['image_orig_name'], empty($_GET['view']));
}

// ── The month ──────────────────────────────────────────────────────────────
$ym     = mkad_ym_ok((string)($_GET['m'] ?? '')) ? (string)$_GET['m'] : date('Y-m');
$months = mkad_months_with_ads($conn, $plat);
$buys   = array_filter(mkad_buys($conn), fn($b) => $b['platform'] === $plat);
// An ad shared among agents is one ad to the paper: listed once, with the whole ad's part of its position (2026-12-07).
$slots  = mkad_fold_shared(mkad_slots($conn, "c.ym = '" . $conn->real_escape_string($ym) . "' AND c.platform = '" . $conn->real_escape_string($plat) . "'"));
$by_buy = [];
foreach ($slots as $cid => $s) $by_buy[(int)$s['buy_id']][$cid] = $s;
$day_names = mkad_weekday_names();
$self = 'ad_sheet.php?k=' . $key;
// What the last "Send to {paper}" pointed at (advertising.php), while this is the month it was about.
$sent = mkad_sheet_sent($conn, $plat);
$told = $sent['sent_ym'] === $ym ? array_intersect_key(mkad_update_items($buys, $slots), array_flip($sent['sent_keys'])) : [];
$told_note = $sent['sent_ym'] === $ym ? trim($sent['sent_note']) : '';
[$first, $last] = mkad_month_bounds($ym);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Mont Haus ads, <?= $e($label) ?>, <?= $e(mkad_month_label($ym)) ?></title>
  <link rel="icon" href="/assets/images/favicon.svg" type="image/svg+xml">
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500&family=Public+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    * { box-sizing:border-box; }
    body { margin:0; background:#f6f7f9; color:#1f242c; font-family:'Public Sans','Helvetica Neue',Helvetica,Arial,sans-serif; font-size:15px; line-height:1.45; }
    .wrap { max-width:1040px; margin:0 auto; padding:28px 20px 60px; }
    .top { font-size:12px; font-weight:600; letter-spacing:.1em; text-transform:uppercase; color:#6b7a8f; }
    h1 { font-family:'Cormorant Garamond',Georgia,serif; font-weight:500; font-size:36px; margin:2px 0 4px; }
    .lead { font-size:14px; color:#6b7a8f; margin:0 0 18px; }
    .months { display:flex; gap:6px; flex-wrap:wrap; margin:0 0 22px; }
    .months a { font-size:13px; font-weight:600; color:#4a5569; background:#fff; border:1px solid #dfe3e8; border-radius:999px; padding:5px 12px; text-decoration:none; }
    .months a.on { background:#4a5566; border-color:#4a5566; color:#fff; }
    .box { background:#fff; border:1px solid #dfe3e8; border-radius:14px; padding:22px 26px 26px; margin:0 0 18px; }
    .box h2 { font-size:22px; font-weight:700; margin:0; }
    .terms { font-size:14px; color:#6b7a8f; margin:3px 0 0; }
    /* Color to tell things apart (Nikki, 2026-12-04: "use some color to delineate items if that helps"): a position is a
       slate band across the top of its box, an ad's name and details a tinted panel with a slate edge. */
    .box.pos { padding:0; overflow:hidden; }
    .pos .ph { background:#4a5566; padding:16px 26px; }
    .pos .ph h2 { color:#fff; }
    .pos .ph .terms { color:#d3d9e1; }
    .pos .pb { padding:2px 26px 28px; }
    /* Nothing here is squeezed (Nikki, 2026-12-04: "no reason to try to compress this paper view ... as simple and clear as
       possible"). A position, then each of its ads as a block of its own: the Ad name, its details under it one to a line,
       and under those its own table, set in a little so it plainly belongs to the name above. The next ad starts again
       with its own name and its own table headers. */
    .adb { margin-top:24px; }
    .adb + .adb { margin-top:34px; }
    .adh { background:#f1f4f7; border-left:4px solid #4a5566; border-radius:6px; padding:14px 18px; }
    .adn { display:flex; flex-wrap:wrap; align-items:center; gap:6px 10px; font-size:18px; font-weight:600; }
    .part { font-size:15px; font-weight:600; color:#1f242c; margin:8px 0 0; }   /* the buy, dark: "this is important" */
    .upd { font-size:13px; color:#6b7a8f; margin:4px 0 0; }
    table.ads { width:calc(100% - 28px); margin:16px 0 0 28px; border-collapse:collapse; table-layout:fixed; }
    .ads th { text-align:left; font-size:11px; font-weight:700; letter-spacing:.07em; text-transform:uppercase; color:#6b7a8f; padding:0 14px 9px 0; border-bottom:1px solid #dfe3e8; white-space:nowrap; width:20%; }
    .ads th:first-child { width:40%; }
    .ads td { padding:12px 14px 12px 0; border-bottom:1px solid #eef0f3; font-size:15px; vertical-align:middle; }
    .ads th:last-child, .ads td:last-child { padding-right:0; }
    .ads td.szc { font-weight:600; overflow-wrap:anywhere; }
    .ads td.act { white-space:nowrap; }
    .adb.past table.ads, .adb.past .tocome, .adb.past .adh { opacity:.6; }
    .tocome { margin:14px 0 0 28px; font-size:15px; color:#6b7a8f; }
    .btn .m { display:none; }
    .tag { display:inline-block; font-size:11px; font-weight:700; letter-spacing:.04em; text-transform:uppercase; border-radius:4px; padding:3px 8px; background:#e9f3ec; color:#1f5a35; }
    .tag.past { background:#eceff3; color:#555f6d; }
    .tag.next { background:#fdf3d6; color:#7a5200; }
    .tag.new { background:#4a5566; color:#fff; }
    .told { border-color:#4a5566; }
    .told ul { margin:8px 0 0; padding:0; list-style:none; }
    .told li { font-size:15px; font-weight:600; padding:2px 0; }
    .told li a { color:#1f242c; text-decoration:underline; text-decoration-color:#c9d0d9; text-underline-offset:3px; }
    .told-note { font-size:15px; margin:8px 0 0; }
    .box:target { border-color:#4a5566; }
    a.btn, button.btn { display:inline-flex; align-items:center; gap:6px; font:inherit; font-size:13px; font-weight:600; color:#4a5569; background:#fff; border:1px solid #c9d0d9; border-radius:999px; padding:5px 13px; text-decoration:none; cursor:pointer; white-space:nowrap; }
    a.btn:hover, button.btn:hover { border-color:#4a5566; color:#1f242c; }
    .btn svg { width:15px; height:15px; flex:none; }
    .btn + .btn { margin-left:6px; }
    .none { color:#6b7a8f; }
    @media (max-width:760px) {
      .pos .ph { padding:14px 16px; }
      .pos .pb { padding:0 16px 20px; }
      table.ads { width:calc(100% - 14px); margin-left:14px; }
      .tocome { margin-left:14px; }
      table.ads thead { display:none; }
      table.ads, .ads tbody { display:block; }
      .ads tr { display:flex; flex-wrap:wrap; align-items:center; gap:6px; padding:10px 0; border-bottom:1px solid #eef0f3; }
      .ads tr td { border:0; padding:0; }
      .ads tr td:empty { display:none; }
      .ads tr td.szc { flex:0 0 100%; }
      .btn .m { display:inline; }
    }
    .empty { font-size:14px; color:#6b7a8f; margin:10px 0 0; }
    .foot { font-size:13px; color:#6b7a8f; margin-top:22px; }
  </style>
</head>
<body>
<div class="wrap">
  <div class="top">Mont Haus International Realty</div>
  <h1><?= $e($label) ?>, <?= $e(mkad_month_label($ym)) ?></h1>
  <p class="lead">The ads to run this month: the files, the link each one goes to and when each last changed.</p>

  <?php if (count($months) > 1 || ($months && $months[0] !== $ym)): ?>
  <div class="months">
    <?php foreach ($months as $m): ?><a href="<?= $e($self . '&m=' . $m) ?>"<?= $m === $ym ? ' class="on"' : '' ?>><?= $e(date('M Y', strtotime($m . '-01'))) ?></a><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($told || $told_note !== ''): ?>
  <div class="box told">
    <div class="top">This update · <?= $e(mkad_when_mt($sent['sent_at'], 'M j, Y, g:i a')) ?> Mountain Time</div>
    <?php if ($told): ?><ul><?php foreach ($told as $it): ?><li><a href="#pos-<?= (int)$it['buy_id'] ?>"><?= $e(mkad_update_label($it)) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
    <?php if ($told_note !== ''): ?><p class="told-note"><?= nl2br($e($told_note)) ?></p><?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if (!$slots): ?><div class="box"><p class="empty" style="margin:0;">No ads for <?= $e(mkad_month_label($ym)) ?> yet.</p></div><?php endif; ?>

  <?php
  $ico = fn(string $id) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="#i-' . $id . '"/></svg>';
  /** The top of an ad's block: the Ad name with its tags, then what was bought, then when it runs or last changed, one to a line. */
  $head = function (array $names, string $tags, string $part, string $when) use ($e): string {
      return '<div class="adh">' . ($names || $tags !== '' ? '<div class="adn">' . ($names ? '<span>' . $e($names[0]) . '</span>' : '') . $tags . '</div>' : '')
           . ($part !== '' ? '<p class="part">' . $e($part) . '</p>' : '')
           . ($when !== '' ? '<p class="upd">' . $e($when) . '</p>' : '') . '</div>';
  };
  foreach ($buys as $bid => $buy):
      $rows = $by_buy[$bid] ?? [];
      if (!$rows) continue;
      $sizes = array_values(array_filter(array_map('trim', explode(',', (string)($buy['sizes'] ?? ''))), 'strlen')); ?>
  <div class="box pos" id="pos-<?= (int)$bid ?>">
    <div class="ph">
      <h2><?= $e($buy['name']) ?></h2>
      <?php if ($sizes): ?><p class="terms"><?= $e(implode(', ', $sizes)) ?><?= !empty($buy['want_2x']) ? ' · original and 2x of each' : '' ?></p><?php endif; ?>
    </div>
    <div class="pb">
    <?php foreach ($rows as $cid => $s):
        // What was bought: the day of the week ("Wednesdays", the dates came off 2026-12-04) or a share. An ad bought by
        // the week says nothing here (Nikki, 2026-12-04: "remove 4 weeks ... this page is really for the papers' reps to
        // get the files ... it's possible it will run into next month"): how long it was bought for is ours, not theirs.
        if (($own = mkad_ad_terms($s)) !== 'month') {
            $days = $own === 'day' ? mkad_run_days($s) : [];
            $n    = $s['cost'] ? (float)$s['cost']['units'] : 0.0;
            $nd   = rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
            $part = $days ? $day_names[(int)$s['unit_weekday']] . 's' : '';
            // Fewer days bought than the month has of that weekday: say how many.
            if ($days && $n > 0 && abs($n - count($days)) > 0.001) $part = $nd . ($n == 1.0 ? ' day' : ' days') . ' on a ' . $day_names[(int)$s['unit_weekday']];
        } else {
            // A share is shown only for a position bought as a number of impressions, which its ads divide.
            $sh   = !empty($buy['impressions']) ? mkad_share($s, $rows, $buy['rate'] !== null ? (float)$buy['rate'] : null) : null;
            $part = $sh === null ? '' : round($sh * 100) . '% of the position: ' . number_format((int)round($sh * (int)$buy['impressions'])) . ' of ' . number_format((int)$buy['impressions']) . ' impressions';
        }
        $drawn = 0;
        foreach ($s['creatives'] as $cr):
          $w = mkad_creative_window($cr, $s);
          if (!$w) continue;
          $drawn++;
          $today = date('Y-m-d');
          $state = $w[1] < $today ? 'past' : ($w[0] > $today ? 'next' : 'now');
          $whole = $w[0] === max($first, (string)($s['start_date'] ?: $first)) && $w[1] === min($last, (string)($s['end_date'] ?: $last));
          $upd = mkad_creative_changed($cr);   // stored in UTC, shown in Mountain time
          $tags = '<span class="tag ' . ($state === 'now' ? '' : $state) . '">' . ($state === 'past' ? 'Ended' : ($state === 'next' ? 'Starts ' . $e(date('n/j', strtotime($w[0]))) : 'Active')) . '</span>'
                . (isset($told[(int)$cr['id'] > 0 ? 'c' . (int)$cr['id'] : 's' . (int)$cid]) ? '<span class="tag new">Updated</span>' : '');
          // Art that ran part of the month says which days, short ("12/15 to 12/31"); art that ran all of it says nothing ("All month" came out 2026-12-03).
          $days_w = $whole ? '' : date('n/j', strtotime($w[0])) . ($w[0] === $w[1] ? '' : ' to ' . date('n/j', strtotime($w[1])));
          $when = implode(' · ', array_filter([$days_w, $upd !== '' ? 'Updated ' . mkad_when_mt($upd, 'M j, Y, g:i a') : ''], 'strlen'));
          // One row per file (Nikki, 2026-12-04: "a row for each available size: 970x250, 970x250 @ 2x"): a size's original, then
          // its 2x, which carries the original's link (mkad_file_rows()). A size with no 2x has the one row.
          $files = [];
          foreach (mkad_file_rows($cr['assets']) as $fr) {
              if ($fr['file']) $files[] = [$fr['file'], $fr['file']];
              if ($fr['x2'])   $files[] = [$fr['x2'], $fr['file'] ?? $fr['x2']];
          }
          $alone = count(array_filter($cr['assets'], fn($x) => empty($x['is_2x']))) <= 1; ?>
    <div class="adb<?= $state === 'past' ? ' past' : '' ?>">
      <?= $head(mkad_paper_names($buy, $s), $tags, $part, $when) ?>
      <?php if (!$files): ?><p class="tocome">Files to come.</p><?php else: ?>
      <table class="ads">
        <thead><tr><th>Size</th><th>Download</th><th>View</th><th>Target URL</th></tr></thead>
        <tbody>
          <?php foreach ($files as [$a, $lf]):
              $url = mkad_file_link($lf, $cr);
              $ext = trim((string)($a['file_url'] ?? ''));
              $has = !empty($a['image_file']);
              $src = $self . '&file=' . (int)$a['id']; ?>
          <tr>
            <td class="szc"><?= $e(mkad_size_text($a, $sizes, $alone)) ?></td>
            <td class="act"><?php if ($has): ?><a class="btn" href="<?= $e($src) ?>"><?= $ico('download') ?> Download</a><?php elseif ($ext === ''): ?><span class="none">File to come</span><?php endif; ?></td>
            <td class="act"><?php if ($has): ?><a class="btn" href="<?= $e($src . '&view=1') ?>" target="_blank" rel="noopener"><?= $ico('eye') ?> View</a><?php elseif ($ext !== ''): ?><a class="btn" href="<?= $e($ext) ?>" target="_blank" rel="noopener"><?= $ico('eye') ?> View</a><?php endif; ?></td>
            <td class="act"><?php if ($url !== ''): ?><button type="button" class="btn js-copy" data-copy="<?= $e($url) ?>" title="<?= $e($url) ?>"><?= $ico('copy') ?> <span><span class="lbl">Copy</span><span class="m"> link</span></span></button><?php else: ?><span class="none">No link</span><?php endif; ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
        <?php endforeach;
        if (!$drawn): ?>
    <div class="adb">
      <?= $head(mkad_paper_names($buy, $s), isset($told['s' . (int)$cid]) ? '<span class="tag new">Updated</span>' : '', $part, '') ?>
      <p class="tocome">Art to come.</p>
    </div>
        <?php endif;
    endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>
  <svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>
    <g id="i-download"><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/><path d="M7 11l5 5l5-5"/><path d="M12 4v12"/></g>
    <g id="i-eye"><path d="M10 12a2 2 0 1 0 4 0a2 2 0 0 0-4 0"/><path d="M21 12c-2.400 4-5.400 6-9 6c-3.600 0-6.600-2-9-6c2.400-4 5.400-6 9-6c3.600 0 6.600 2 9 6"/></g>
    <g id="i-copy"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></g>
  </defs></svg>
  <p class="foot">Questions about an ad: the Mont Haus marketing team, <a href="mailto:nikki.boxer@monthaus.com" style="color:#4a5569;">nikki.boxer@monthaus.com</a>.</p>
</div>
<script>
document.querySelectorAll('.js-copy').forEach(function (b) {
  b.addEventListener('click', function () {
    var t = b.getAttribute('data-copy');
    (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () {
      var l = b.querySelector('.lbl'); l.textContent = 'Copied'; setTimeout(function () { l.textContent = 'Copy'; }, 1500);
    }, function () { window.prompt('Copy this link', t); });
  });
});
</script>
</body>
</html>
