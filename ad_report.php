<?php
/**
 * ad_report.php — the advertising buys of one year, to read down (Nikki,
 * 2026-12-08: "a quick report by date, separated by outlet and with space
 * between months, showing: start/end dates, placement name (ie, Run of
 * Site), billed to (agent name, MH), amount, check if Paid Directly by
 * Agent. Simple and clean"). Admin only. Reads; changes nothing.
 *
 *   ad_report.php?y=2026    each outlet, each month, one row per ad
 *
 * Every ad of every account (the company's and the agents'; memberships are
 * not ads and are left out), whether it was made on the Advertising page (a
 * month ad: its placement is its position) or on an account's Advertising
 * tab (its placement is the ad's name). A row is one ad in one month, at
 * what that month costs: mk_camp_resolve(), mk_fin_split() and
 * mk_fin_direct(), the same three the money function bills with
 * (inc/financials.php). Unlike Financials it also lists a month that has not
 * begun, since a buy made ahead is still a buy.
 */
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/schema.php';
require_once __DIR__ . '/inc/agent_roster.php';
require_once __DIR__ . '/inc/financials.php';
require_once __DIR__ . '/inc/ad_clicks.php';
require_once __DIR__ . '/inc/ad_months.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_role('admin');

$e    = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$year = preg_match('/^20\d\d$/', (string)($_GET['y'] ?? '')) ? (string)$_GET['y'] : date('Y');

/** An outlet's name, as the ad forms show it. */
$outlet_name = function (string $p): string {
    return (mk_ad_outlets() + ['vail_bc_mag' => 'Vail BC Mag', 'social_meta' => 'Meta (FB/IG)', 'social_instagram' => 'Instagram',
                               'google' => 'Google', 'other' => 'Other'])[$p] ?? ucwords(str_replace('_', ' ', $p));
};

// ── Every ad, with its account and, for a month ad, its position ───────────
$has_buys   = mkad_ready($conn);
$has_medium = mk_column_exists($conn, 'marketing_campaigns', 'medium');
$r = $conn->query(
    "SELECT c.*, mi.agent_name AS who, mi.entity_type AS who_type" . ($has_buys ? ", b.name AS position" : ", NULL AS position") . "
       FROM marketing_campaigns c
       JOIN marketing_intakes mi ON mi.id = c.intake_id" .
    ($has_buys ? " LEFT JOIN marketing_ad_buys b ON b.id = c.buy_id" : "") .
    ($has_medium ? " WHERE c.medium <> 'membership'" : "")
);
$ads = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];

$month_rows = [];                                   // [ad id][ym] => its month row
$r = $conn->query("SELECT * FROM marketing_campaign_months");
foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $m) $month_rows[(int)$m['campaign_id']][(string)$m['ym']] = $m;

// ── One row per ad per month ───────────────────────────────────────────────
$report = [];                                       // [outlet][ym] => rows
$years  = [date('Y') => true];
foreach ($ads as $c) {
    $cid   = (int)$c['id'];
    $mode  = (string)($c['billing_mode'] ?: 'one_time');
    $start = $c['start_date'] ?: ($c['created_at'] ? substr((string)$c['created_at'], 0, 10) : null);
    if (!$start) continue;
    $months = in_array($mode, ['monthly', 'monthly_flat', 'per_unit'], true) ? mk_campaign_months($start, $c['end_date'] ?: null)
            : ($mode === 'annual' ? mk_campaign_years($start, $c['end_date'] ?: null) : [substr($start, 0, 7)]);
    $covs = $month_rows[$cid] ?? [];
    foreach ($months as $ym) {
        $years[substr($ym, 0, 4)] = true;
        if (substr($ym, 0, 4) !== $year) continue;
        $res = mk_camp_resolve($c, $ym, $covs);
        if ($res === null) continue;                // a per-day ad with no such day that month
        $amount = (float)$res['amount'];
        if ($mode === 'one_time' && $amount <= 0 && (string)$res['paid_by'] === '') continue;   // an empty one-off: nothing bought
        // A position sold per day says which day ("Marquee Sat", "Marquee Wed"): a month has four of one and five of
        // the other, which is why the two cost differently (Nikki, 2026-12-09).
        $pos = trim((string)($c['position'] ?? ''));
        if ($pos !== '' && $mode === 'per_unit' && ($c['unit_weekday'] ?? '') !== '' && $c['unit_weekday'] !== null)
            $pos .= ' ' . substr(mkad_weekday_names()[(int)$c['unit_weekday']] ?? '', 0, 3);
        $parts = mk_fin_direct(mk_fin_split($res['paid_by'] ?: null, $amount, $res['pb'], $res['pm']), !empty($c['paid_direct']));
        $report[(string)$c['platform']][$ym][] = [
            'start'    => (string)$start,
            'end'      => (string)($c['end_date'] ?? ''),
            'place'    => $pos !== '' ? trim($pos) : trim((string)$c['name']),
            'name'     => $pos !== '' ? trim((string)$c['name']) : '',
            'who'      => (string)$c['who'],
            'corp'     => (string)$c['who_type'] === 'corporate',
            'paid_by'  => (string)$res['paid_by'],
            'parts'    => $parts,
            'amount'   => $amount,
            'set'      => !empty($res['set']),
        ];
    }
}
ksort($years);
uksort($report, fn($a, $b) => strcasecmp($outlet_name($a), $outlet_name($b)));
foreach ($report as &$_months) {
    ksort($_months);
    foreach ($_months as &$_rows) usort($_rows, fn($a, $b) => [$a['start'], $a['place'], $a['name'], $a['who']] <=> [$b['start'], $b['place'], $b['name'], $b['who']]);
    unset($_rows);
}
unset($_months);

/** Who the row is billed to: the agent, Mont Haus, or each with its amount. */
$billed_to = function (array $x) use ($e): string {
    $p = $x['parts'];
    if ($x['corp'] || $x['paid_by'] === 'mont_haus') return 'Mont Haus';
    if ($x['paid_by'] === 'broker') return $e($x['who']);
    if ($x['paid_by'] === 'split')  return $e($x['who']) . ' ' . $e(mkad_money((float)$p['broker'] + (float)$p['direct'])) . '<br>Mont Haus ' . $e(mkad_money((float)$p['mh']));
    return $e($x['who']) . ' <span class="ar-warn">who pays not chosen</span>';
};
$day = fn(string $d): string => $d !== '' && $d !== '0000-00-00' ? date('n/j/y', strtotime($d)) : '';

$css = <<<CSS
    .ar-years { display:flex; gap:6px; flex-wrap:wrap; margin:0 0 26px; }
    .ar-years a { font-size:13px; font-weight:600; color:#4a5569; background:#fff; border:1px solid #dfe3e8; border-radius:999px; padding:5px 14px; text-decoration:none; }
    .ar-years a.on { background:#4a5566; border-color:#4a5566; color:#fff; }
    .ar-tabs { display:none; gap:26px; flex-wrap:wrap; margin:0 0 22px; border-bottom:1px solid #dfe3e8; }
    .ar-tabs.on { display:flex; }
    .ar-tab { font-family:"Cormorant Garamond",Georgia,serif; font-weight:500; font-size:26px; line-height:1.2; color:#8a94a3; background:none; border:0; border-bottom:3px solid transparent; margin:0 0 -1px; padding:0 2px 8px; cursor:pointer; }
    .ar-tab:hover { color:#4a5566; }
    .ar-tab.on { color:#1f242c; border-bottom-color:#4a5566; }
    .ar-outlet.tabbed > h2 { display:none; }   /* the tab is its name */
    .ar-outlet { background:#fff; border:1px solid #dfe3e8; border-radius:14px; padding:22px 24px 8px; margin:0 0 28px; }
    .ar-outlet h2 { font-family:"Cormorant Garamond",Georgia,serif; font-weight:500; font-size:30px; margin:0 0 4px; color:#1f242c; }
    .ar-month { margin:0 0 34px; }
    .ar-month h3 { font-size:12px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:#4a5569; margin:18px 0 8px; padding-bottom:8px; border-bottom:2px solid #4a5566; }
    .ar-table { width:100%; border-collapse:collapse; font-size:14px; color:#1f242c; table-layout:fixed; }   /* fixed: the columns line up from month to month */
    .ar-table .who { width:30%; }
    .ar-table th { text-align:left; font-size:11px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; color:#6b7a8f; padding:6px 10px 6px 0; }
    .ar-table td { padding:10px 10px 10px 0; border-top:1px solid #eceff3; vertical-align:top; }
    .ar-table .d { white-space:nowrap; width:92px; }
    .ar-table .num { text-align:right; white-space:nowrap; width:110px; }
    .ar-table .chk { text-align:center; width:120px; padding-right:0; }
    .ar-table th.num { text-align:right; } .ar-table th.chk { text-align:center; }
    .ar-table small { display:block; font-size:12px; color:#6b7a8f; }
    .ar-table tfoot td { font-weight:700; border-top:2px solid #dfe3e8; }
    .ar-chk { color:#1f7a4d; font-size:18px; }
    .ar-warn { color:#9a6200; font-size:12px; }
    .ar-btn { display:inline-block; font-size:13px; font-weight:600; color:#4a5569; background:#fff; border:1px solid #dfe3e8; border-radius:999px; padding:5px 12px; text-decoration:none; }
    .ar-btn:hover { border-color:#4a5566; color:#4a5569; text-decoration:none; }
    .ar-empty { color:#6b7a8f; font-size:14px; }
CSS;

admin_tool_header([
    'title'   => 'Advertising Report',
    'actions' => '<a class="ar-btn" href="advertising.php"><i class="ti ti-chevron-left"></i> Advertising</a> <a class="ar-btn" href="billing.php"><i class="ti ti-chevron-left"></i> Billing</a>',
    'css'     => $css,
]);
?>
    <?php if (count($years) > 1): ?>
    <div class="ar-years"><?php foreach (array_keys($years) as $y): ?><a href="ad_report.php?y=<?= $e($y) ?>"<?= (string)$y === $year ? ' class="on"' : '' ?>><?= $e($y) ?></a><?php endforeach; ?></div>
    <?php endif; ?>

    <?php if (!$report): ?><p class="ar-empty">No ads in <?= $e($year) ?>.</p><?php endif; ?>

    <?php // A tab per outlet (2026-12-09), as on the Advertising month page: drawn shut, switched on by the script when there are two or more. ?>
    <div class="ar-tabs" role="tablist"><?php foreach ($report as $platform => $months): ?><button type="button" class="ar-tab" role="tab" data-outlet="<?= $e($platform) ?>"><?= $e($outlet_name((string)$platform)) ?></button><?php endforeach; ?></div>

    <?php foreach ($report as $platform => $months): ?>
    <section class="ar-outlet" data-outlet="<?= $e($platform) ?>">
      <h2><?= $e($outlet_name((string)$platform)) ?></h2>
      <?php foreach ($months as $ym => $rows): $sum = 0.0; $direct = 0.0; ?>
      <div class="ar-month">
        <h3><?= $e(mkad_month_label((string)$ym)) ?></h3>
        <table class="ar-table">
          <thead><tr><th class="d">Start</th><th class="d">End</th><th>Placement</th><th class="who">Billed to</th><th class="num">Amount</th><th class="chk">Paid directly</th></tr></thead>
          <tbody>
          <?php foreach ($rows as $x): $sum += $x['amount']; $direct += (float)$x['parts']['direct']; ?>
            <tr>
              <td class="d"><?= $e($day($x['start'])) ?></td>
              <td class="d"><?= $e($day($x['end'])) ?></td>
              <td><?= $e($x['place'] !== '' ? $x['place'] : 'Ad') ?><?php if ($x['name'] !== '' && strcasecmp($x['name'], $x['place']) !== 0): ?><small><?= $e($x['name']) ?></small><?php endif; ?></td>
              <td><?= $billed_to($x) ?></td>
              <td class="num"><?= $x['set'] ? $e(mkad_money($x['amount'])) : '<span class="ar-warn">not set</span>' ?></td>
              <td class="chk"><?php if ((float)$x['parts']['direct'] > 0): ?><i class="ti ti-check ar-chk" title="Paid directly by agent"></i><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <?php // One total: what the outlet bills Mont Haus, so the month less what agents paid the outlet themselves (Nikki, 2026-12-09: "99% of the time it will all be MH"). ?>
          <tfoot><tr><td colspan="4"><?= $e(mkad_month_label((string)$ym)) ?> Billed to Mont Haus</td><td class="num"><?= $e(mkad_money($sum - $direct)) ?></td><td></td></tr></tfoot>
        </table>
      </div>
      <?php endforeach; ?>
    </section>
    <?php endforeach; ?>
    <script>
    (function () {
      // One outlet shown at a time: the one last looked at in this browser tab, else the first.
      var tabs = [].slice.call(document.querySelectorAll('.ar-tab')), panes = [].slice.call(document.querySelectorAll('.ar-outlet'));
      if (tabs.length < 2) return;
      document.querySelector('.ar-tabs').classList.add('on');
      panes.forEach(function (p) { p.classList.add('tabbed'); });
      function show(o) {
        panes.forEach(function (p) { p.hidden = p.getAttribute('data-outlet') !== o; });
        tabs.forEach(function (t) { var on = t.getAttribute('data-outlet') === o; t.classList.toggle('on', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
        try { sessionStorage.setItem('mhAdReportOutlet', o); } catch (e) {}
      }
      var first = '';
      try { first = sessionStorage.getItem('mhAdReportOutlet') || ''; } catch (e) {}
      if (!panes.some(function (p) { return p.getAttribute('data-outlet') === first; })) first = tabs[0].getAttribute('data-outlet');
      show(first);
      tabs.forEach(function (t) { t.addEventListener('click', function () { show(t.getAttribute('data-outlet')); }); });
    })();
    </script>
<?php admin_tool_footer();
