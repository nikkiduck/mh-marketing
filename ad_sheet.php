<?php
/**
 * ad_sheet.php — one paper's ads for a month, for the paper to traffic them:
 * each position, its days or share, who it is for, the files to download,
 * the link each goes to and when it last changed. It replaces the Google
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
$slots  = mkad_slots($conn, "c.ym = '" . $conn->real_escape_string($ym) . "' AND c.platform = '" . $conn->real_escape_string($plat) . "'");
$by_buy = [];
foreach ($slots as $cid => $s) $by_buy[(int)$s['buy_id']][$cid] = $s;
$day_names = mkad_weekday_names();
$self = 'ad_sheet.php?k=' . $key;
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
    .box { background:#fff; border:1px solid #dfe3e8; border-radius:14px; padding:16px 20px; margin:0 0 14px; }
    .box h2 { font-size:18px; font-weight:600; margin:0; }
    .terms { font-size:13px; color:#6b7a8f; margin:2px 0 0; }
    .slot { border-top:1px solid #e6e9ee; margin-top:14px; padding-top:14px; }
    .who { font-size:15px; font-weight:600; }
    .part { font-size:14px; color:#434b57; margin:2px 0 0; }
    .cr { margin-top:12px; padding:12px 14px; background:#f6f7f9; border:1px solid #e6e9ee; border-radius:10px; }
    .cr.past { opacity:.62; }
    .cr-h { display:flex; gap:10px; flex-wrap:wrap; align-items:baseline; }
    .cr-h b { font-size:15px; }
    .tag { font-size:11px; font-weight:700; letter-spacing:.04em; text-transform:uppercase; border-radius:4px; padding:2px 7px; background:#e9f3ec; color:#1f5a35; }
    .tag.past { background:#eceff3; color:#555f6d; }
    .tag.next { background:#fdf3d6; color:#7a5200; }
    .upd { font-size:12px; color:#6b7a8f; margin-left:auto; }
    table { width:100%; border-collapse:collapse; margin-top:8px; }
    td { padding:7px 8px 7px 0; border-top:1px solid #e6e9ee; font-size:14px; vertical-align:top; }
    td.sz { white-space:nowrap; font-weight:600; width:1%; padding-right:16px; }
    td.dl { white-space:nowrap; width:1%; padding-right:16px; }
    td.url { word-break:break-all; font-size:13px; color:#434b57; }
    td.cp { width:1%; padding-right:0; }
    a.btn, button.btn { display:inline-block; font:inherit; font-size:13px; font-weight:600; color:#4a5569; background:#fff; border:1px solid #c9d0d9; border-radius:999px; padding:4px 12px; text-decoration:none; cursor:pointer; white-space:nowrap; }
    a.btn:hover, button.btn:hover { border-color:#4a5566; color:#1f242c; }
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

  <?php if (!$slots): ?><div class="box"><p class="empty" style="margin:0;">No ads for <?= $e(mkad_month_label($ym)) ?> yet.</p></div><?php endif; ?>

  <?php foreach ($buys as $bid => $buy):
      $rows = $by_buy[$bid] ?? [];
      if (!$rows) continue;
      $sizes = array_values(array_filter(array_map('trim', explode(',', (string)($buy['sizes'] ?? ''))), 'strlen')); ?>
  <div class="box">
    <h2><?= $e($buy['name']) ?></h2>
    <?php if ($sizes): ?><p class="terms"><?= $e(implode(', ', $sizes)) ?></p><?php endif; ?>
    <?php foreach ($rows as $cid => $s):
        if (($own = mkad_ad_terms($s)) !== 'month') {
            $days = $own === 'day' ? mkad_run_days($s) : [];
            $n    = $s['cost'] ? (float)$s['cost']['units'] : 0.0;
            $nd   = rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
            $part = $days ? $day_names[(int)$s['unit_weekday']] . 's: ' . implode(', ', $days)
                          : ($n > 0 ? $nd . ' ' . $own . ($n == 1.0 ? '' : 's') : '');
            if ($days && $n > 0 && abs($n - count($days)) > 0.001) $part = $nd . ($n == 1.0 ? ' day' : ' days') . ' on a ' . $day_names[(int)$s['unit_weekday']];
        } else {
            // A share is shown only for a position bought as a number of impressions, which its ads divide.
            $sh   = !empty($buy['impressions']) ? mkad_share($s, $rows, $buy['rate'] !== null ? (float)$buy['rate'] : null) : null;
            $part = $sh === null ? '' : round($sh * 100) . '% of the position: ' . number_format((int)round($sh * (int)$buy['impressions'])) . ' of ' . number_format((int)$buy['impressions']) . ' impressions';
        } ?>
    <div class="slot">
      <div class="who"><?= $e($s['who']) ?></div>
      <?php if ($part !== ''): ?><p class="part"><?= $e($part) ?></p><?php endif; ?>
      <?php if (!$s['creatives']): ?><p class="empty">Art to come.</p><?php endif; ?>
      <?php foreach ($s['creatives'] as $cr):
          $w = mkad_creative_window($cr, $s);
          if (!$w) continue;
          $today = date('Y-m-d');
          $state = $w[1] < $today ? 'past' : ($w[0] > $today ? 'next' : 'now');
          $whole = $w[0] === max($first, (string)($s['start_date'] ?: $first)) && $w[1] === min($last, (string)($s['end_date'] ?: $last));
          $upd = (string)($cr['updated_at'] ?? '');
          foreach ($cr['assets'] as $a) $upd = max($upd, (string)($a['image_uploaded_at'] ?? ''), (string)($a['uploaded_at'] ?? '')); ?>
      <div class="cr<?= $state === 'past' ? ' past' : '' ?>">
        <div class="cr-h">
          <b><?= $e(trim((string)($cr['name'] ?? '')) !== '' ? $cr['name'] : 'Ad') ?></b>
          <span><?= $e($whole ? 'All month' : mkad_window_words($w)) ?></span>
          <span class="tag <?= $state === 'now' ? '' : $state ?>"><?= $state === 'past' ? 'Ended' : ($state === 'next' ? 'Starts ' . $e(date('M j', strtotime($w[0]))) : 'Running') ?></span>
          <?php if ($upd !== ''): ?><span class="upd">Updated <?= $e(date('M j, Y, g:i a', strtotime($upd))) ?></span><?php endif; ?>
        </div>
        <?php if (!$cr['assets']): ?><p class="empty">Files to come.</p><?php else: ?>
        <table>
          <?php foreach ($cr['assets'] as $a):
              $sz = trim((string)($a['label'] ?? '')) !== '' && $a['label'] !== 'Ad file' ? (string)$a['label'] : '';
              $url = mkad_file_link($a, $cr); ?>
          <tr>
            <td class="sz"><?= $e($sz !== '' ? $sz : 'File') ?></td>
            <td class="dl">
              <?php if (!empty($a['image_file'])): ?><a class="btn" href="<?= $e($self . '&file=' . (int)$a['id']) ?>">Download</a>
                <a class="btn" href="<?= $e($self . '&file=' . (int)$a['id'] . '&view=1') ?>" target="_blank" rel="noopener">View</a>
              <?php elseif (trim((string)($a['file_url'] ?? '')) !== ''): ?><a class="btn" href="<?= $e($a['file_url']) ?>" target="_blank" rel="noopener">Open file</a>
              <?php else: ?>File to come<?php endif; ?>
            </td>
            <td class="url"><?= $url !== '' ? $e($url) : 'No link' ?></td>
            <td class="cp"><?php if ($url !== ''): ?><button type="button" class="btn js-copy" data-copy="<?= $e($url) ?>">Copy link</button><?php endif; ?></td>
          </tr>
          <?php endforeach; ?>
        </table>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>

  <p class="foot">Questions about an ad: the Mont Haus marketing team, <a href="mailto:nikki.boxer@monthaus.com" style="color:#4a5569;">nikki.boxer@monthaus.com</a>.</p>
</div>
<script>
document.querySelectorAll('.js-copy').forEach(function (b) {
  b.addEventListener('click', function () {
    var t = b.getAttribute('data-copy');
    (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () {
      b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy link'; }, 1500);
    }, function () { window.prompt('Copy this link', t); });
  });
});
</script>
</body>
</html>
