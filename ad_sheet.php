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
    .box { background:#fff; border:1px solid #dfe3e8; border-radius:14px; padding:16px 20px; margin:0 0 14px; }
    .box h2 { font-size:18px; font-weight:600; margin:0; }
    .terms { font-size:13px; color:#6b7a8f; margin:2px 0 0; }
    /* One table per position (Nikki, 2026-12-03: "more of a table style ... make it a little more clear for them"). */
    table.ads { width:100%; border-collapse:collapse; margin-top:12px; }
    .ads th { text-align:left; font-size:11px; font-weight:700; letter-spacing:.07em; text-transform:uppercase; color:#6b7a8f; padding:0 14px 8px 0; border-bottom:1px solid #dfe3e8; white-space:nowrap; }
    .ads td { padding:12px 14px 12px 0; border-top:1px solid #eef0f3; font-size:14px; vertical-align:top; }
    .ads tr.first td { border-top:1px solid #dfe3e8; }
    .ads tbody tr:first-child td { border-top:0; }
    .ads th:last-child, .ads td:last-child { padding-right:0; }
    .ads tr.past td { opacity:.6; }
    .ads td.ad { width:28%; }
    .ads td.fl { font-weight:600; word-break:break-word; min-width:84px; }
    .ads td.fl div + div { margin-top:6px; }
    .ads td.act { white-space:nowrap; width:1%; }
    .who { font-size:15px; font-weight:600; }
    .nm { margin-top:2px; }
    .part, .upd { font-size:13px; color:#6b7a8f; margin:2px 0 0; }
    .tag { display:inline-block; font-size:11px; font-weight:700; letter-spacing:.04em; text-transform:uppercase; border-radius:4px; padding:2px 7px; margin-left:4px; background:#e9f3ec; color:#1f5a35; vertical-align:1px; }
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
    .none.tc { font-size:13px; margin-left:6px; white-space:nowrap; }
    @media (max-width:760px) {
      table.ads thead { display:none; }
      table.ads, .ads tbody, .ads tr, .ads td { display:block; width:auto; }
      .ads td { border:0 !important; padding:4px 0; white-space:normal; }
      .ads td.ad { width:auto; padding-bottom:8px; }
      .ads td[data-label]::before { content:attr(data-label); display:block; font-size:11px; font-weight:700; letter-spacing:.07em; text-transform:uppercase; color:#6b7a8f; margin:6px 0 4px; }
      .ads tr { border-top:1px solid #eef0f3; padding:10px 0; }
      .ads tr.first { border-top:1px solid #dfe3e8; }
      .ads tbody tr:first-child { border-top:0; }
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
  /** The first cell of an ad's rows: who it is for, the art, its days or share, when it runs and when it last changed. */
  $ad_cell = function (array $s, string $part, int $span, string $art = '', string $when = '') use ($e): string {
      return '<td class="ad"' . ($span > 1 ? ' rowspan="' . $span . '"' : '') . '><div class="who">' . $e($s['who']) . '</div>' . $art
           . ($part !== '' ? '<p class="part">' . $e($part) . '</p>' : '') . $when . '</td>';
  };
  foreach ($buys as $bid => $buy):
      $rows = $by_buy[$bid] ?? [];
      if (!$rows) continue;
      $sizes = array_values(array_filter(array_map('trim', explode(',', (string)($buy['sizes'] ?? ''))), 'strlen')); ?>
  <div class="box" id="pos-<?= (int)$bid ?>">
    <h2><?= $e($buy['name']) ?></h2>
    <?php if ($sizes): ?><p class="terms"><?= $e(implode(', ', $sizes)) ?><?= !empty($buy['want_2x']) ? ' · original and 2x of each' : '' ?></p><?php endif; ?>
    <table class="ads">
      <thead><tr><th>Ad</th><th>File</th><th>Download Ad File</th><th>View Ad</th><th>Target URL</th></tr></thead>
      <tbody>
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
          $art = '<div class="nm">' . $e(trim((string)($cr['name'] ?? '')) !== '' ? $cr['name'] : 'Ad')
                 . ' <span class="tag ' . ($state === 'now' ? '' : $state) . '">' . ($state === 'past' ? 'Ended' : ($state === 'next' ? 'Starts ' . $e(date('n/j', strtotime($w[0]))) : 'Active')) . '</span>'
                 . (isset($told[(int)$cr['id'] > 0 ? 'c' . (int)$cr['id'] : 's' . (int)$cid]) ? ' <span class="tag new">Updated</span>' : '') . '</div>';
          // Art that ran part of the month says which days, short ("12/15 to 12/31"); art that ran all of it says nothing ("All month" came out 2026-12-03).
          $days_w = $whole ? '' : date('n/j', strtotime($w[0])) . ($w[0] === $w[1] ? '' : ' to ' . date('n/j', strtotime($w[1])));
          $bits = array_filter([$days_w, $upd !== '' ? 'Updated ' . mkad_when_mt($upd, 'M j, Y, g:i a') : ''], 'strlen');
          $when = $bits ? '<p class="upd">' . $e(implode(' · ', $bits)) . '</p>' : '';
          $tr = 'first' . ($state === 'past' ? ' past' : '');
          if (!$cr['assets']): ?>
        <tr class="<?= $tr ?>"><?= $ad_cell($s, $part, 1, $art, $when) ?><td colspan="4" class="none">Files to come.</td></tr>
          <?php endif;
          // One row per size: the original and its 2x share it, and share one link (mkad_file_rows()).
          $frows = mkad_file_rows($cr['assets']);
          foreach ($frows as $i => $fr):
              $a    = $fr['file'] ?? $fr['x2'];                 // the file the row is named for, whose link it carries
              $x2   = $fr['file'] ? $fr['x2'] : null;           // its 2x, when the row has both
              $only = !$fr['file'];                             // a 2x whose original has not come
              $url  = mkad_file_link($a, $cr);
              $ext  = trim((string)($a['file_url'] ?? ''));
              // "to come" is said only where the position asks for both and the file was added for a size.
              $want = !empty($buy['want_2x']) && trim((string)($a['label'] ?? '')) !== '' && !$x2;
              $miss = $want ? '<span class="none tc">' . ($only ? 'Original' : '2x') . ' to come</span>' : '';
              $dl = fn(array $f, string $t) => !empty($f['image_file']) ? '<a class="btn" href="' . $e($self . '&file=' . (int)$f['id']) . '">' . $ico('download') . ' ' . $t . '</a>' : '';
              $vw = fn(array $f, string $t) => !empty($f['image_file']) ? '<a class="btn" href="' . $e($self . '&file=' . (int)$f['id'] . '&view=1') . '" target="_blank" rel="noopener">' . $ico('eye') . ' ' . $t . '</a>' : ''; ?>
        <tr class="<?= $i === 0 ? $tr : ($state === 'past' ? 'past' : '') ?>">
          <?= $i === 0 ? $ad_cell($s, $part, count($frows), $art, $when) : '' ?>
          <td class="fl" data-label="File"><div><?= $e(mkad_file_name($a)) ?></div><?php if ($x2): ?><div><?= $e(mkad_file_name($x2)) ?></div><?php endif; ?></td>
          <td class="act" data-label="Download Ad File">
            <?php if (!empty($a['image_file'])): ?><?= $x2 ? $dl($a, 'Original') . $dl($x2, '2x') : $dl($a, $only ? '2x' : 'Download') . $miss ?>
            <?php else: ?><span class="none"><?= $ext !== '' ? '' : 'File to come' ?></span><?php endif; ?>
          </td>
          <td class="act" data-label="View Ad">
            <?php if (!empty($a['image_file'])): ?><?= $x2 ? $vw($a, 'Original') . $vw($x2, '2x') : $vw($a, $only ? '2x' : 'View') ?>
            <?php elseif ($ext !== ''): ?><a class="btn" href="<?= $e($ext) ?>" target="_blank" rel="noopener"><?= $ico('eye') ?> View</a><?php endif; ?>
          </td>
          <td class="act" data-label="Target URL">
            <?php if ($url !== ''): ?><button type="button" class="btn js-copy" data-copy="<?= $e($url) ?>" title="<?= $e($url) ?>"><?= $ico('copy') ?> <span>Copy</span></button><a class="btn" href="<?= $e($url) ?>" target="_blank" rel="noopener" title="<?= $e($url) ?>"><?= $ico('open') ?> Open</a>
            <?php else: ?><span class="none">No link</span><?php endif; ?>
          </td>
        </tr>
          <?php endforeach;
        endforeach;
        if (!$drawn): ?>
        <tr class="first"><?= $ad_cell($s, $part, 1, isset($told['s' . (int)$cid]) ? '<div class="nm"><span class="tag new" style="margin-left:0;">Updated</span></div>' : '') ?><td colspan="4" class="none">Art to come.</td></tr>
        <?php endif;
    endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endforeach; ?>

  <svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>
    <g id="i-download"><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/><path d="M7 11l5 5l5-5"/><path d="M12 4v12"/></g>
    <g id="i-eye"><path d="M10 12a2 2 0 1 0 4 0a2 2 0 0 0-4 0"/><path d="M21 12c-2.400 4-5.400 6-9 6c-3.600 0-6.600-2-9-6c2.400-4 5.400-6 9-6c3.600 0 6.600 2 9 6"/></g>
    <g id="i-copy"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/></g>
    <g id="i-open"><path d="M12 6H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6"/><path d="M11 13l9-9"/><path d="M15 4h5v5"/></g>
  </defs></svg>
  <p class="foot">Questions about an ad: the Mont Haus marketing team, <a href="mailto:nikki.boxer@monthaus.com" style="color:#4a5569;">nikki.boxer@monthaus.com</a>.</p>
</div>
<script>
document.querySelectorAll('.js-copy').forEach(function (b) {
  b.addEventListener('click', function () {
    var t = b.getAttribute('data-copy');
    (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () {
      var l = b.querySelector('span'); l.textContent = 'Copied'; setTimeout(function () { l.textContent = 'Copy'; }, 1500);
    }, function () { window.prompt('Copy this link', t); });
  });
});
</script>
</body>
</html>
