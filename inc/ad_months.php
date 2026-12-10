<?php
/**
 * inc/ad_months.php — advertising by month (Nikki, 2026-12-02: "How can we
 * overhaul the advertising tracking in Marketing to make it easy and clear,
 * both for corporate and for agent ads?"). advertising.php is the page,
 * ad_sheet.php the paper's read-only copy; sql/ad_months_v1.sql the tables.
 *
 * How she buys: a BUY is a paper's position at a rate (Vail Daily Marquee,
 * Wednesday and Saturday, $150 a day; Parallax, 80,000 impressions a month).
 * Each MONTH every position is given out to the company or an agent, by days
 * or by dollars. Each part runs a CREATIVE, which is sometimes replaced
 * mid-month.
 *
 * How it is kept:
 *
 *  - A buy is a row of marketing_ad_buys.
 *  - One account's part of a position in one month (a "month ad") is an
 *    ORDINARY marketing_campaigns row with buy_id and ym set. That is the
 *    whole trick: mh_agent_financials() (inc/financials.php), Billing, the
 *    agent's Advertising tab and the agent's portal read it as they read any
 *    ad, so the money has one implementation and nothing downstream changed.
 *    A month ad has one of two shapes, written only by mkad_slot_save():
 *        sold per day    billing_mode per_unit, unit_rate, unit_weekday; a
 *                        typed number of days is its month row's `units`
 *        sold by month   billing_mode monthly; the dollars are its month
 *                        row's `amount` (budget mirrors it for the portal's
 *                        "$400/mo"). No amount = not set = bills nothing.
 *    Its dates are inside its month. Its cost on the page is
 *    mk_camp_resolve()'s, the function Financials uses, never a second sum.
 *  - A creative is a row of marketing_ad_creatives on a month ad, with its
 *    files in marketing_campaign_assets (creative_id). Replacing art ends one
 *    (run_to) and starts the next (run_from); both stay. A file's link is
 *    the art's Link with the four UTM tags (mkad_art_link()), and its clicks
 *    are the clicks the website counted for those tags inside the art's days
 *    (inc/ad_clicks.php). Since 2026-12-04 a link is NOT given the file's id
 *    (`mh_ad`): Nikki, "why are the clicks tied to the art file? We don't
 *    want that. They should be tied to the target url with UTMs". Links saved
 *    before that day still carry one and are left as the paper has them.
 *  - Copy to next month (mkad_copy_month()) makes next month's rows from this
 *    month's: who, days or dollars, who pays, and the art that is still
 *    running, with the SAME links, so the paper has nothing to re-traffic and
 *    each month counts its own clicks by date.
 *  - Move here (mkad_move_plan(), mkad_move_in()) brings an ad made the old
 *    way onto a month. The month's money must not move: the plan is a pure
 *    function and tests/test_ad_months.php holds it to that.
 *
 * Needs inc/financials.php (mk_camp_resolve), inc/creatives.php,
 * inc/ad_clicks.php and inc/schema.php loaded by the page.
 */

/** True once sql/ad_months_v1.sql has been run. */
function mkad_ready(mysqli $conn): bool {
    return mk_table_exists($conn, 'marketing_ad_buys') && mk_table_exists($conn, 'marketing_ad_creatives')
        && mk_column_exists($conn, 'marketing_campaigns', 'buy_id') && mk_column_exists($conn, 'marketing_campaign_assets', 'creative_id');
}

// ── Months and days ────────────────────────────────────────────────────────

function mkad_ym_ok(string $ym): bool { return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym); }

/** $ym moved by $n months. */
function mkad_ym_shift(string $ym, int $n): string {
    $t = (int)substr($ym, 0, 4) * 12 + (int)substr($ym, 5, 2) - 1 + $n;
    return sprintf('%04d-%02d', intdiv($t, 12), $t % 12 + 1);
}

/** [first day, last day] of a month, Y-m-d. */
function mkad_month_bounds(string $ym): array {
    return [$ym . '-01', $ym . '-' . date('t', strtotime($ym . '-01'))];
}

/** "December 2026". */
function mkad_month_label(string $ym): string { return date('F Y', strtotime($ym . '-01')); }

function mkad_weekday_names(): array {
    return ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
}

/** "3,6" as [3, 6]: the days a per-day position runs. */
function mkad_weekdays(?string $csv): array {
    $out = [];
    foreach (explode(',', (string)$csv) as $d) {
        $d = trim($d);
        if ($d !== '' && ctype_digit($d) && (int)$d <= 6 && !in_array((int)$d, $out, true)) $out[] = (int)$d;
    }
    sort($out);
    return $out;
}

/** Planned, active or ended, by where the month sits against today. */
function mkad_slot_status(string $ym, ?string $today_ym = null): string {
    $now = $today_ym ?? date('Y-m');
    return $ym > $now ? 'planned' : ($ym < $now ? 'ended' : 'active');
}

/** "$1,360" or "$266.13". */
function mkad_money(float $n): string {
    return '$' . number_format($n, abs($n - round($n)) < 0.005 ? 0 : 2);
}

/** The papers a buy can be at: [key => name]. */
function mkad_outlets(): array { return mk_ad_outlets(); }

/** How one ad is charged, read from its own row: 'day', 'week' or 'month'. */
function mkad_ad_terms(array $slot): string {
    if (($slot['billing_mode'] ?? '') !== 'per_unit') return 'month';
    return strtolower(trim((string)($slot['unit_label'] ?? ''))) === 'week' ? 'week' : 'day';
}
/**
 * The terms an ad's form uses: the position's, as it is sold today. So when a position changes (Impact, by the
 * month, then by the week) an ad keeps its cost until it is edited, and Edit asks for the new numbers. An ad in
 * a month already past that was charged another way keeps its own terms: history is edited as it was billed.
 */
function mkad_form_terms(array $buy, ?array $slot, ?string $today_ym = null): array {
    if (!$slot) return $buy;
    $own = mkad_ad_terms($slot);
    if ($own === (string)($buy['sold_by'] ?? 'month') || (string)($slot['ym'] ?? '') >= ($today_ym ?? date('Y-m'))) return $buy;
    return ['sold_by' => $own] + $buy;
}

/** A month ad's name on the agent's tab and portal: the position, and the day for a per-day one. */
function mkad_slot_name(array $buy, $weekday): string {
    $n = trim((string)$buy['name']);
    if (($buy['sold_by'] ?? '') === 'day' && $weekday !== null && $weekday !== '') $n .= ' ' . mkad_weekday_names()[(int)$weekday];
    return $n;
}

// ── Links ──────────────────────────────────────────────────────────────────

/** A tag value: lower case, runs of anything else as one hyphen. "Run of Site" = run-of-site; "970x250" stays. */
function mkad_tag(string $s): string {
    return substr(trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-'), 0, 100);
}

/** A link as typed, made whole: "/aspen" and "monthaus.com/aspen" are pages on the website. '' stays ''. */
function mkad_whole_link(string $link): string {
    $link = trim($link);
    if ($link === '') return '';
    if (preg_match('~^https?://~i', $link)) return $link;
    $site = defined('PUBLIC_SITE_URL') ? rtrim((string)PUBLIC_SITE_URL, '/') : 'https://monthaus.com';
    if ($link[0] === '/') return $site . $link;
    return 'https://' . $link;
}

/**
 * The link one art file carries. On monthaus.com (the only site that counts
 * clicks) it gets the four tags where the typed link has none: source = the
 * paper, medium = web, campaign = the file's size or else the position,
 * content = the Ad name. A tag she typed is kept. **Nothing ties it to the
 * file** (2026-12-04): no `mh_ad` is added, and one pasted in with a link
 * from somewhere else is taken off, so it cannot bring that ad's clicks with
 * it. A link to any other site is used as typed.
 */
function mkad_art_link(string $link, string $platform, string $campaign, string $content): string {
    $link = mkad_whole_link($link);
    $p = $link !== '' ? parse_url($link) : false;
    if (!is_array($p) || empty($p['host'])) return $link;
    $host = strtolower((string)$p['host']);
    if ($host !== 'monthaus.com' && !str_ends_with($host, '.monthaus.com')) return $link;
    $q = [];
    parse_str((string)($p['query'] ?? ''), $q);
    unset($q['mh_ad']);
    $fill = ['utm_source' => mk_ad_source($platform), 'utm_medium' => 'web', 'utm_campaign' => mkad_tag($campaign), 'utm_content' => mk_ad_content($content)];
    foreach ($fill as $k => $v) {
        if ($v !== '' && (!isset($q[$k]) || !is_string($q[$k]) || trim($q[$k]) === '')) $q[$k] = $v;
    }
    return ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . ($p['path'] ?? '/')
         . ($q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '') . (isset($p['fragment']) ? '#' . $p['fragment'] : '');
}

// ── A creative's dates ─────────────────────────────────────────────────────

/** The days a creative ran inside its month ad: [from, to], Y-m-d, or null when its dates fall outside. */
function mkad_creative_window(array $cr, array $slot): ?array {
    [$first, $last] = mkad_month_bounds((string)$slot['ym']);
    $from = max($first, (string)($slot['start_date'] ?: $first), (string)(($cr['run_from'] ?? '') ?: $first));
    $to   = min($last,  (string)($slot['end_date']   ?: $last),  (string)(($cr['run_to']   ?? '') ?: $last));
    return $from <= $to ? [$from, $to] : null;
}

/** "Dec 1 to 14", "Dec 15 to 31", "Dec 9". */
function mkad_window_words(array $w): string {
    [$a, $b] = [strtotime($w[0]), strtotime($w[1])];
    if ($w[0] === $w[1]) return date('M j', $a);
    return date('M j', $a) . ' to ' . (date('Y-m', $a) === date('Y-m', $b) ? date('j', $b) : date('M j', $b));
}

/** Is a creative the one running on $day (default: the last day it could be, the end of its month ad)? */
function mkad_creative_runs_on(array $cr, array $slot, ?string $day = null): bool {
    $w = mkad_creative_window($cr, $slot);
    if (!$w) return false;
    $day ??= mkad_month_bounds((string)$slot['ym'])[1];
    $end = (string)($slot['end_date'] ?: $day);
    $day = min($day, $end);
    return $w[0] <= $day && $day <= $w[1];
}

// ── The money of one month ad ──────────────────────────────────────────────

/**
 * What a month ad costs in its month: mk_camp_resolve()'s answer (amount,
 * units, rate, unit_src, set, zeroed, paid_by, pb, pm, note), with `parts`
 * = who carries it (broker, mh, unassigned) and `split_off` when a split's
 * two amounts do not add up to the cost. Null when a per-day ad has no such
 * day in its month.
 */
function mkad_slot_cost(array $slot, ?array $row): ?array {
    $ym  = (string)$slot['ym'];
    $res = mk_camp_resolve($slot, $ym, $row ? [$ym => $row] : []);
    if ($res === null) return null;
    $res['parts'] = mk_fin_split($res['paid_by'], (float)$res['amount'], $res['pb'], $res['pm']);
    $res['split_off'] = $res['paid_by'] === 'split'
        && abs((float)$res['parts']['broker'] + (float)$res['parts']['mh'] - (float)$res['amount']) > 0.005;
    $res['parts'] = mk_fin_direct($res['parts'], !empty($slot['paid_direct']));   // paid directly by agent: `direct`, not `broker`
    return $res;
}

// ── Move here: an ad made the old way, onto a month ───────────────────────

/**
 * The plan for bringing ad $c (a marketing_campaigns row that is not a month
 * ad) onto position $buy in month $ym. $ov is its month rows, [ym => row].
 * PURE: it reads nothing and writes nothing, so the test can hold it to the
 * one rule that matters: what the account is charged for $ym, and for every
 * month before it, is the same after as before.
 *
 * Returns ['error' => text] when it cannot be moved, else:
 *   in_place  true: the ad starts in $ym, so its own row becomes the month ad
 *             false: it started earlier. Its row ends the day before the
 *             month (the months before stay as they are, invoices and all)
 *             and a new row carries $ym
 *   slot      the month ad's columns
 *   row       its month row (amount / units / note), or null for none
 *   old_end   !in_place: the old row's new end date
 */
function mkad_move_plan(array $c, string $ym, array $ov, array $buy): array {
    [$first, $last] = mkad_month_bounds($ym);
    $mode  = (string)($c['billing_mode'] ?: 'one_time');
    $start = (string)($c['start_date'] ?? '');
    $end   = (string)($c['end_date'] ?? '');
    if (!empty($c['buy_id']))                      return ['error' => 'It is already on a month.'];
    if (!empty($c['split_group']))                 return ['error' => 'It is shared among agents the old way.'];
    if ($start === '')                             return ['error' => 'It has no dates.'];
    if ($start > $last || ($end !== '' && $end < $first)) return ['error' => 'It does not run in this month.'];
    if ($mode === 'annual')                        return ['error' => 'It is billed by the year.'];
    if ((string)$buy['platform'] !== (string)$c['platform']) return ['error' => 'That position is at another paper.'];
    $by_day = ($buy['sold_by'] ?? 'month') === 'day';
    if ($by_day !== ($mode === 'per_unit'))        return ['error' => $by_day ? 'That position is sold per day and this ad is not.' : 'That position is sold per month and this ad is billed per day.'];
    $in_place = substr($start, 0, 7) === $ym;
    if ($mode === 'one_time' && !$in_place)        return ['error' => 'It was billed once, in the month it started.'];
    foreach ($ov as $m => $r) {
        $has = fn($k) => isset($r[$k]) && $r[$k] !== null && $r[$k] !== '';
        if ((string)$m > $ym && ($has('amount') || $has('units'))) return ['error' => 'It has amounts entered after this month.'];
    }
    $res = mk_camp_resolve($c, $ym, $ov);
    if ($res === null)                             return ['error' => 'It has no days in this month.'];

    $slot = [
        'buy_id'     => (int)$buy['id'],
        'ym'         => $ym,
        'start_date' => $in_place ? $start : $first,
        'end_date'   => ($end !== '' && $end <= $last) ? $end : $last,
        'status'     => mkad_slot_status($ym),
        'paid_by'            => $res['paid_by'],
        'paid_broker_amount' => $res['paid_by'] === 'split' ? $res['pb'] : null,
        'paid_mh_amount'     => $res['paid_by'] === 'split' ? $res['pm'] : null,
    ];
    $row = ['amount' => null, 'units' => null, 'note' => $res['note']];
    if ($by_day) {
        $slot += ['billing_mode' => 'per_unit', 'budget' => null, 'unit_rate' => $res['rate'],
                  'unit_weekday' => ($c['unit_weekday'] ?? '') === '' ? null : $c['unit_weekday'], 'unit_label' => $c['unit_label'] ?: 'day'];
        if ($res['unit_src'] === 'override') $row['units'] = $res['units'];
    } else {
        $amount = $res['set'] ? (float)$res['amount'] : null;
        $slot += ['billing_mode' => 'monthly', 'budget' => $amount, 'unit_rate' => null, 'unit_weekday' => null, 'unit_label' => null];
        $row['amount'] = $amount;
    }
    if ($row['amount'] === null && $row['units'] === null && ($row['note'] === null || $row['note'] === '')) $row = null;

    return [
        'in_place' => $in_place,
        'slot'     => $slot,
        'row'      => $row,
        'old_end'  => $in_place ? null : date('Y-m-d', strtotime($first . ' -1 day')),
    ];
}

// ── Reading ────────────────────────────────────────────────────────────────

/** The buys: [id => row], by paper, then her order, then name. */
function mkad_buys(mysqli $conn): array {
    $out = [];
    $r = $conn->query("SELECT * FROM marketing_ad_buys ORDER BY platform, sort_order, name, id");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $b) $out[(int)$b['id']] = $b;
    return $out;
}

/** Who a position can be given to: the company first, then teams, then agents. [id => ['name', 'type']]. */
function mkad_accounts(mysqli $conn): array {
    $out = [];
    $r = $conn->query("SELECT id, agent_name, entity_type FROM marketing_intakes
                        WHERE is_active = 1 AND status <> 'archived' AND entity_type <> 'staff' AND TRIM(COALESCE(agent_name, '')) <> ''
                        ORDER BY (entity_type = 'corporate') DESC, (entity_type = 'team') DESC, agent_name, id");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $a) $out[(int)$a['id']] = ['name' => (string)$a['agent_name'], 'type' => (string)$a['entity_type']];
    return $out;
}

/**
 * Month ads with everything the pages draw: [campaign id => the row + who,
 * who_type, row (its month row or null), cost (mkad_slot_cost()), creatives
 * (each: its row + assets; files with no creative yet are one nameless
 * creative with id 0)]. $where is trusted SQL over alias c.
 */
function mkad_slots(mysqli $conn, string $where): array {
    $slots = [];
    $r = $conn->query("SELECT c.*, mi.agent_name AS who, mi.entity_type AS who_type
                         FROM marketing_campaigns c JOIN marketing_intakes mi ON mi.id = c.intake_id
                        WHERE c.buy_id IS NOT NULL AND c.ym IS NOT NULL AND {$where}
                        ORDER BY (mi.entity_type = 'corporate') DESC, c.unit_weekday, mi.agent_name, c.id");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $c) $slots[(int)$c['id']] = $c + ['row' => null, 'creatives' => []];
    if (!$slots) return [];
    $in = implode(',', array_keys($slots));

    $r = $conn->query("SELECT m.* FROM marketing_campaign_months m JOIN marketing_campaigns c ON c.id = m.campaign_id AND c.ym = m.ym WHERE m.campaign_id IN ({$in})");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $m) $slots[(int)$m['campaign_id']]['row'] = $m;

    // One ad shared among agents (2026-12-07): the art is on one of them (mkad_lead_id()); the others show it.
    $leads = [];
    foreach ($slots as $s) if (($l = mkad_lead_id($s)) > 0 && !isset($slots[$l])) $leads[$l] = true;
    $crs = mkad_creatives_of($conn, array_merge(array_keys($slots), array_keys($leads)));
    $sharing = mkad_sharing($conn, $slots);
    foreach ($slots as $cid => &$s) {
        $s['cost']      = mkad_slot_cost($s, $s['row']);
        $s['lead_id']   = mkad_lead_id($s);
        $s['creatives'] = $crs[$s['lead_id'] ?: $cid] ?? [];
        $s['sharing']   = $sharing[(int)($s['split_group'] ?? 0)] ?? [];
    }
    unset($s);
    return $slots;
}

/**
 * One ad's art as [creative id => creative with its assets], where 0 holds
 * the files that have no art record. When the ad has ONE piece of art, those
 * files are more sizes of it and are shown in it (Nikki, 2026-12-10: a
 * mobile size added from the account's page drew as a second, linkless piece
 * of art with a second "Edit art" button, "really confusing"). With several
 * pieces of art nothing says which one a loose file belongs to, so it stays
 * apart. Reads only: mkad_join_loose_art() stores it.
 */
function mkad_fold_loose(array $set): array {
    if (!isset($set[0]) || count($set) !== 2) return $set;
    $loose = $set[0]['assets'] ?? [];
    unset($set[0]);
    foreach ($set as $k => $cr) {
        $all = array_merge($cr['assets'] ?? [], $loose);
        usort($all, fn($a, $b) => (int)$a['id'] <=> (int)$b['id']);
        $set[$k]['assets'] = $all;
    }
    return $set;
}

/** The art of month ads: [campaign id => its creatives, each with its assets; files with no creative are one nameless creative with id 0, unless the ad has one piece of art (mkad_fold_loose())]. */
function mkad_creatives_of(mysqli $conn, array $cids): array {
    if (!$cids) return [];
    $in = implode(',', array_map('intval', $cids));
    $crs = [];
    $r = $conn->query("SELECT * FROM marketing_ad_creatives WHERE campaign_id IN ({$in}) ORDER BY campaign_id, COALESCE(run_from, '0000-01-01'), id");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $cr) $crs[(int)$cr['campaign_id']][(int)$cr['id']] = $cr + ['assets' => []];
    $r = $conn->query("SELECT * FROM marketing_campaign_assets WHERE campaign_id IN ({$in}) ORDER BY campaign_id, id");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $a) {
        $cid = (int)$a['campaign_id']; $crid = (int)($a['creative_id'] ?? 0);
        if (!isset($crs[$cid][$crid])) {
            $crid = 0;
            $crs[$cid][0] ??= ['id' => 0, 'campaign_id' => $cid, 'name' => null, 'link' => null, 'run_from' => null, 'run_to' => null,
                               'updated_at' => null, 'assets' => []];
        }
        $crs[$cid][$crid]['assets'][] = $a;
    }
    return array_map(fn($set) => array_values(mkad_fold_loose($set)), $crs);
}

// ── One ad shared among agents (2026-12-07) ────────────────────────────────
//
// Nikki: "Whether the agent pays or Mont Haus pays, I need to be able to split
// the cost between two (or more) agents." A shared month ad is one row per
// agent in the same position and month, each with its own amount and who
// pays, so Billing, Financials, the agent's tab and the portal read each
// agent's part with no change. The rows carry one split_group: the id of the
// ad that HOLDS THE ART (the lead). The others hold none and show the lead's,
// so there is one set of files and links to keep, the paper's page lists the
// ad once and its clicks are counted once. (The ads shared the old way on
// the agent's tab are copies with art of their own; these are not.)

/** The ad holding a shared month ad's art, when that is another ad; 0 for an ad that holds its own. */
function mkad_lead_id(array $c): int {
    $g = (int)($c['split_group'] ?? 0);
    return !empty($c['buy_id']) && $g > 0 && $g !== (int)($c['id'] ?? 0) ? $g : 0;
}

/** Who shares each shared ad among $slots: [split_group => [ad id => ['id', 'intake_id', 'who']]], the lead first; only groups of two or more. */
function mkad_sharing(mysqli $conn, array $slots): array {
    $g = [];
    foreach ($slots as $s) if (!empty($s['buy_id']) && (int)($s['split_group'] ?? 0) > 0) $g[(int)$s['split_group']] = true;
    if (!$g) return [];
    $out = [];
    $r = $conn->query("SELECT c.id, c.intake_id, c.split_group, mi.agent_name AS who
                         FROM marketing_campaigns c JOIN marketing_intakes mi ON mi.id = c.intake_id
                        WHERE c.buy_id IS NOT NULL AND c.split_group IN (" . implode(',', array_keys($g)) . ")
                        ORDER BY (c.id = c.split_group) DESC, mi.agent_name, c.id");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $m) $out[(int)$m['split_group']][(int)$m['id']] = ['id' => (int)$m['id'], 'intake_id' => (int)$m['intake_id'], 'who' => (string)$m['who']];
    return array_filter($out, fn($m) => count($m) > 1);
}

/**
 * $slots as the paper sees them: a shared ad once, as the ad that holds the
 * art, its dollars the sum of everyone's part (so its share of a position
 * bought by impressions is the whole ad's). Who shares it is ours, not theirs.
 */
function mkad_fold_shared(array $slots): array {
    foreach ($slots as $cid => $s) {
        $l = (int)($s['lead_id'] ?? 0);
        if ($l <= 0) continue;
        if (isset($slots[$l]) && $s['cost'] && $slots[$l]['cost']) $slots[$l]['cost']['amount'] = (float)$slots[$l]['cost']['amount'] + (float)$s['cost']['amount'];
        if (isset($slots[$l])) unset($slots[$cid]);
    }
    return $slots;
}

/**
 * Share month ad $slot (a row of mkad_slots()) with account $iid: they get an
 * ad of their own in the same position and month at $amount (dollars for the
 * month, or the rate per day or per week of an ad charged that way, with the
 * same day and the same number of days or weeks), and this ad's figure comes
 * down by as much. $paid: broker | mont_haus. Returns [new ad id, ''] or
 * [0, what was wrong]. Caller wraps it in a transaction.
 */
function mkad_share_with(mysqli $conn, array $slot, array $buy, int $iid, $amount, string $paid, array $accounts): array {
    $cid = (int)$slot['id']; $ym = (string)$slot['ym'];
    if (!isset($accounts[$iid])) return [0, 'Choose who to share it with.'];
    foreach (($slot['sharing'] ?: [[ 'intake_id' => (int)$slot['intake_id'] ]]) as $m) {
        if ((int)$m['intake_id'] === $iid) return [0, $accounts[$iid]['name'] . ' already has this ad.'];
    }
    $amt = mkad_num($amount);
    if ($amt === false || $amt === null || (float)$amt <= 0) return [0, 'Type their amount.'];
    $own  = mkad_ad_terms($slot);                                   // day | week | month: how THIS ad is charged
    $base = $own === 'month' ? ($slot['row']['amount'] ?? null) : ($slot['unit_rate'] ?? null);
    if ($base === null || $base === '') return [0, 'This ad has no amount yet. Edit it first, then share it.'];
    if ((float)$amt > (float)$base + 0.004) return [0, 'Their amount is more than the ad costs (' . mkad_money((float)$base) . ').'];
    $rest = round((float)$base - (float)$amt, 2);

    $in = ['intake_id' => $iid, 'paid_by' => $paid, 'name' => (string)($slot['name'] ?? ''), 'note' => ''];
    if ($own === 'month') $in['amount'] = $amt;
    else $in += ['rate' => $amt, 'weekday' => (string)($slot['unit_weekday'] ?? ''), 'days' => $slot['row']['units'] ?? '', 'weeks' => $slot['row']['units'] ?? ''];
    [$new, $why] = mkad_slot_save($conn, ['sold_by' => $own] + $buy, $ym, $in, $accounts);
    if ($why !== '') return [0, $why];

    // This ad's own figure comes down; a split between its agent and Mont Haus keeps its proportions.
    $f = $own === 'month' ? ['budget' => $rest] : ['unit_rate' => $rest];
    if (($slot['paid_by'] ?? '') === 'split' && (float)$base > 0) {
        $pb = round((float)$slot['paid_broker_amount'] * $rest / (float)$base, 2);
        $f += ['paid_broker_amount' => $pb, 'paid_mh_amount' => round($rest - $pb, 2)];
    }
    $lead = (int)($slot['lead_id'] ?? 0) ?: $cid;
    mkad_update($conn, 'marketing_campaigns', $cid, $f + ['split_group' => $lead]);
    if ($own === 'month') mkad_set_month_row($conn, $cid, $ym, ['amount' => $rest, 'units' => $slot['row']['units'] ?? null, 'note' => $slot['row']['note'] ?? null]);
    mkad_update($conn, 'marketing_campaigns', $lead, ['split_group' => $lead]);
    $f2 = ['split_group' => $lead, 'start_date' => $slot['start_date'], 'end_date' => $slot['end_date']];
    mkad_update($conn, 'marketing_campaigns', $new, $f2);
    return [$new, ''];
}

/**
 * Before month ad $cid is removed: when it holds a shared ad's art, the art
 * (rows and files, untouched) moves to the next agent's ad, which becomes
 * the one that holds it; and an ad left with nobody to share with is an
 * ordinary ad again. Nobody's amount changes.
 */
function mkad_share_release(mysqli $conn, int $cid): void {
    $r = $conn->query("SELECT split_group FROM marketing_campaigns WHERE id = {$cid} AND buy_id IS NOT NULL");
    $g = (int)(($r ? $r->fetch_assoc() : null)['split_group'] ?? 0);
    if ($g <= 0) return;
    $r = $conn->query("SELECT id FROM marketing_campaigns WHERE split_group = {$g} AND buy_id IS NOT NULL AND id <> {$cid} ORDER BY id");
    $others = array_map(fn($x) => (int)$x['id'], $r ? $r->fetch_all(MYSQLI_ASSOC) : []);
    if ($g === $cid && $others) {
        $new = $others[0];
        $conn->query("UPDATE marketing_ad_creatives SET campaign_id = {$new} WHERE campaign_id = {$cid}");
        $conn->query("UPDATE marketing_campaign_assets SET campaign_id = {$new} WHERE campaign_id = {$cid}");
        $conn->query("UPDATE marketing_campaigns SET split_group = {$new} WHERE split_group = {$g} AND buy_id IS NOT NULL");
    }
    if (count($others) === 1) $conn->query("UPDATE marketing_campaigns SET split_group = NULL WHERE id = {$others[0]}");
}

/** One month's ads. */
function mkad_month(mysqli $conn, string $ym): array {
    return mkad_slots($conn, "c.ym = '" . $conn->real_escape_string($ym) . "'");
}

/** The months that have ads, newest first; $platform keeps it to one paper. */
function mkad_months_with_ads(mysqli $conn, string $platform = ''): array {
    $w = $platform !== '' ? " AND platform = '" . $conn->real_escape_string($platform) . "'" : '';
    $r = $conn->query("SELECT DISTINCT ym FROM marketing_campaigns WHERE buy_id IS NOT NULL AND ym IS NOT NULL{$w} ORDER BY ym DESC");
    return array_map(fn($x) => (string)$x['ym'], $r ? $r->fetch_all(MYSQLI_ASSOC) : []);
}

/**
 * Ads made the old way that run in $ym at a paper that has positions: the
 * ones Move here can bring onto the page. [id => row + who, who_type, ov
 * (its month rows)].
 */
function mkad_loose_ads(mysqli $conn, string $ym, array $buys): array {
    $papers = array_values(array_unique(array_map(fn($b) => (string)$b['platform'], $buys)));
    if (!$papers) return [];
    [$first, $last] = mkad_month_bounds($ym);
    $in  = "'" . implode("','", array_map([$conn, 'real_escape_string'], $papers)) . "'";
    $med = mk_column_exists($conn, 'marketing_campaigns', 'medium') ? " AND c.medium = 'digital'" : '';
    $out = [];
    $r = $conn->query("SELECT c.*, mi.agent_name AS who, mi.entity_type AS who_type
                         FROM marketing_campaigns c JOIN marketing_intakes mi ON mi.id = c.intake_id
                        WHERE c.buy_id IS NULL AND c.platform IN ({$in}){$med}
                          AND c.start_date IS NOT NULL AND c.start_date <= '{$last}' AND (c.end_date IS NULL OR c.end_date >= '{$first}')
                        ORDER BY c.platform, mi.agent_name, c.id");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $c) $out[(int)$c['id']] = $c + ['ov' => []];
    if ($out) {
        $r = $conn->query("SELECT * FROM marketing_campaign_months WHERE campaign_id IN (" . implode(',', array_keys($out)) . ")");
        foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $m) $out[(int)$m['campaign_id']]['ov'][(string)$m['ym']] = $m;
    }
    return $out;
}

// ── Writing ────────────────────────────────────────────────────────────────

/** INSERT one row from [column => value]; every value bound, NULL as NULL. Returns the new id. Throws on failure. */
function mkad_insert(mysqli $conn, string $table, array $f): int {
    $cols = array_keys($f);
    $s = $conn->prepare("INSERT INTO `{$table}` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")");
    if (!$s) throw new RuntimeException("{$table}: " . $conn->error);
    $vals = array_map(fn($v) => $v === null ? null : (string)$v, array_values($f));
    $s->bind_param(str_repeat('s', count($vals)), ...$vals);
    if (!$s->execute()) { $e = $s->error; $s->close(); throw new RuntimeException("{$table}: {$e}"); }
    $id = (int)$conn->insert_id;
    $s->close();
    return $id;
}

/** UPDATE one row by id from [column => value]. Throws on failure. */
function mkad_update(mysqli $conn, string $table, int $id, array $f): void {
    if (!$f) return;
    $s = $conn->prepare("UPDATE `{$table}` SET " . implode(', ', array_map(fn($c) => "`{$c}` = ?", array_keys($f))) . " WHERE id = ?");
    if (!$s) throw new RuntimeException("{$table}: " . $conn->error);
    $vals = array_map(fn($v) => $v === null ? null : (string)$v, array_values($f));
    $vals[] = (string)$id;
    $s->bind_param(str_repeat('s', count($vals)), ...$vals);
    if (!$s->execute()) { $e = $s->error; $s->close(); throw new RuntimeException("{$table}: {$e}"); }
    $s->close();
}

/** A month ad's month row: written from [amount, units, note]; all empty = no row at all (not set is no row, never a row of nothing). */
function mkad_set_month_row(mysqli $conn, int $cid, string $ym, ?array $row): void {
    $empty = fn($v) => $v === null || $v === '';
    $ymq = $conn->real_escape_string($ym);
    if ($row === null || ($empty($row['amount'] ?? null) && $empty($row['units'] ?? null) && $empty($row['note'] ?? null))) {
        $conn->query("DELETE FROM marketing_campaign_months WHERE campaign_id = {$cid} AND ym = '{$ymq}'");
        return;
    }
    $s = $conn->prepare("INSERT INTO marketing_campaign_months (campaign_id, ym, amount, units, unit_rate, paid_by, paid_broker_amount, paid_mh_amount, note)
                         VALUES (?, ?, ?, ?, NULL, NULL, NULL, NULL, ?)
                         ON DUPLICATE KEY UPDATE amount = VALUES(amount), units = VALUES(units), unit_rate = NULL,
                                                 paid_by = NULL, paid_broker_amount = NULL, paid_mh_amount = NULL, note = VALUES(note)");
    if (!$s) throw new RuntimeException('month row: ' . $conn->error);
    $a = $empty($row['amount'] ?? null) ? null : (string)$row['amount'];
    $u = $empty($row['units'] ?? null)  ? null : (string)$row['units'];
    $n = $empty($row['note'] ?? null)   ? null : mb_substr((string)$row['note'], 0, 255);
    $s->bind_param('issss', $cid, $ym, $a, $u, $n);   // 5: i + 4 s
    if (!$s->execute()) { $e = $s->error; $s->close(); throw new RuntimeException("month row: {$e}"); }
    $s->close();
}

/**
 * A posted dollar or day figure: '' = null (not set), a number = that number
 * as text ("0" is a decision: no charge), anything else = false (refused).
 */
function mkad_num($v) {
    $v = str_replace([',', '$', ' '], '', trim((string)$v));
    if ($v === '') return null;
    return is_numeric($v) && (float)$v >= 0 && (float)$v < 10000000 ? (string)round((float)$v, 2) : false;
}

/**
 * Add ($cid = 0) or change a month ad from the form's fields ($in: intake_id,
 * weekday, rate, days, amount, paid_by, paid_broker_amount, paid_mh_amount,
 * note). Returns [id, ''] or [0, what was wrong]. The company's own account
 * is always Mont Haus pays. Caller wraps it in a transaction.
 */
function mkad_slot_save(mysqli $conn, array $buy, string $ym, array $in, array $accounts, int $cid = 0): array {
    $iid = (int)($in['intake_id'] ?? 0);
    if ($cid === 0 && !isset($accounts[$iid])) return [0, 'Choose who has it.'];
    $old = null;
    if ($cid > 0) {
        $r = $conn->query("SELECT * FROM marketing_campaigns WHERE id = {$cid} AND buy_id = " . (int)$buy['id'] . " AND ym = '" . $conn->real_escape_string($ym) . "'");
        $old = $r ? $r->fetch_assoc() : null;
        if (!$old) return [0, 'That ad was not found.'];
        if (!isset($accounts[$iid])) $iid = (int)$old['intake_id'];   // an account since archived keeps its ad
    }
    $corp = ($accounts[$iid]['type'] ?? '') === 'corporate' || ($old && $iid === (int)$old['intake_id'] && mk_account_type($conn, $iid) === 'corporate');

    $paid = in_array($in['paid_by'] ?? '', ['broker', 'mont_haus', 'split'], true) ? (string)$in['paid_by'] : null;
    $pb = $pm = null;
    if ($corp) $paid = 'mont_haus';
    elseif ($paid === null) return [0, 'Choose who pays.'];
    elseif ($paid === 'split') {
        $pb = mkad_num($in['paid_broker_amount'] ?? ''); $pm = mkad_num($in['paid_mh_amount'] ?? '');
        if ($pb === false || $pm === false || $pb === null || $pm === null) return [0, 'A split needs both amounts.'];
    }

    [$first, $last] = mkad_month_bounds($ym);
    $f = [
        'intake_id' => $iid, 'platform' => (string)$buy['platform'], 'buy_id' => (int)$buy['id'], 'ym' => $ym,
        'paid_by' => $paid, 'paid_broker_amount' => $pb, 'paid_mh_amount' => $pm,
        'status' => mkad_slot_status($ym),
    ];
    // Paid directly by agent (sql/campaign_paid_direct_v1.sql, 2026-12-08): the tick under Who pays, kept only
    // while the agent has a share. Not carried by Copy to next month or to a new share: each is ticked itself.
    if (mk_column_exists($conn, 'marketing_campaigns', 'paid_direct'))
        $f['paid_direct'] = (!$corp && !empty($in['paid_direct']) && in_array($paid, ['broker', 'split'], true)) ? 1 : 0;
    $row = ['amount' => null, 'units' => null, 'note' => trim((string)($in['note'] ?? ''))];
    if (($buy['sold_by'] ?? 'month') === 'day') {
        $rate = mkad_num($in['rate'] ?? ''); $days = mkad_num($in['days'] ?? '');
        if ($rate === false || $rate === null) return [0, 'Type the amount per day.'];
        if ($days === false) return [0, 'Days is a number.'];
        $allowed = mkad_weekdays($buy['weekdays'] ?? '');
        $wd = ($in['weekday'] ?? '') === '' ? null : (int)$in['weekday'];
        if ($wd !== null && !in_array($wd, $allowed, true)) return [0, 'Choose one of the days this position runs.'];
        if ($wd === null && $days === null) return [0, $allowed ? 'Choose the day.' : 'Type how many days.'];
        $f += ['billing_mode' => 'per_unit', 'budget' => null, 'unit_rate' => $rate, 'unit_weekday' => $wd, 'unit_label' => 'day',
               'name' => mkad_slot_name($buy, $wd)];
        $row['units'] = $days;
    } elseif (($buy['sold_by'] ?? 'month') === 'week') {
        // Per week (Nikki, 2026-12-02: "the Impact space is billed weekly ... I put in the amount per week"):
        // the rate for a week and how many weeks, both typed. No calendar counts weeks: papers count them
        // their own way, so the number is hers.
        $rate = mkad_num($in['rate'] ?? ''); $weeks = mkad_num($in['weeks'] ?? '');
        if ($rate === false || $rate === null) return [0, 'Type the amount per week.'];
        if ($weeks === false) return [0, 'Weeks is a number.'];
        if ($weeks === null) return [0, 'Type how many weeks.'];
        $f += ['billing_mode' => 'per_unit', 'budget' => null, 'unit_rate' => $rate, 'unit_weekday' => null, 'unit_label' => 'week',
               'name' => mkad_slot_name($buy, null)];
        $row['units'] = $weeks;
    } else {
        $amount = mkad_num($in['amount'] ?? '');
        if ($amount === false) return [0, 'The amount is a number.'];
        $f += ['billing_mode' => 'monthly', 'budget' => $amount, 'unit_rate' => null, 'unit_weekday' => null, 'unit_label' => null,
               'name' => mkad_slot_name($buy, null)];
        $row['amount'] = $amount;
    }
    if ($paid === 'split' && abs((float)$pb + (float)$pm) < 0.005 && ($row['amount'] ?? null) !== null && (float)$row['amount'] > 0) return [0, 'The split amounts are both zero.'];

    if ($cid === 0) {
        $f += ['start_date' => $first, 'end_date' => $last];
        if (mk_column_exists($conn, 'marketing_campaigns', 'medium')) $f['medium'] = 'digital';
        // A name typed on Add is the ad's name (2026-12-04); with none it is named for its position and day.
        $typed = mb_substr(trim((string)preg_replace('/\s+/', ' ', (string)($in['name'] ?? ''))), 0, 160);
        if ($typed !== '') $f['name'] = $typed;
        $cid = mkad_insert($conn, 'marketing_campaigns', $f);
    } else {
        // The name: one made here follows its position and day; a moved ad keeps the name it was given; a name
        // typed in Edit is used as typed. A typed name that is only the old automatic one still follows the day.
        $was_auto = trim((string)$old['name']) === '' || (string)$old['name'] === mkad_slot_name($buy, $old['unit_weekday']);
        $typed    = array_key_exists('name', $in) ? mb_substr(trim((string)preg_replace('/\s+/', ' ', (string)$in['name'])), 0, 160) : null;
        if ($typed !== null && $typed !== '' && $typed !== (string)$old['name']) $f['name'] = $typed;
        elseif ($typed === '') { /* cleared: back to the position's own name */ }
        elseif (!$was_auto) unset($f['name']);
        mkad_update($conn, 'marketing_campaigns', $cid, $f);
    }
    mkad_set_month_row($conn, $cid, $ym, $row);
    return [$cid, ''];
}

/** The uploaded files of one form field, flat: [['size' => key or '', 'tmp', 'name', 'error']]. `art[970x250]` gives size 970x250; `more[]` gives ''. */
function mkad_posted_files(string $field, bool $x2 = false): array {
    $F = $_FILES[$field] ?? null;
    if (!is_array($F) || !isset($F['name'])) return [];
    $out = [];
    if (!is_array($F['name'])) {
        if ((int)$F['error'] !== UPLOAD_ERR_NO_FILE) $out[] = ['size' => '', 'tmp' => (string)$F['tmp_name'], 'name' => (string)$F['name'], 'error' => (int)$F['error'], 'x2' => $x2];
        return $out;
    }
    foreach ($F['name'] as $k => $name) {
        if (is_array($name)) continue;
        $err = (int)($F['error'][$k] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['size' => is_int($k) ? '' : mb_substr(trim((string)$k), 0, 80), 'tmp' => (string)($F['tmp_name'][$k] ?? ''), 'name' => (string)$name, 'error' => $err, 'x2' => $x2];
    }
    return $out;
}

// ── Original and 2x ────────────────────────────────────────────────────────
// The Vail Daily wants every size as the original and at 2x (Nikki,
// 2026-12-03). A position says so (marketing_ad_buys.want_2x, the "Original
// and 2x" tick on Buys); its art form then has a second box per size, and a
// file from that box is marked marketing_campaign_assets.is_2x. Which file is
// the 2x is what she chose in the form, never read from a file name. A 2x
// file is the same ad as its original, so it carries the original's link:
// one link, and one click count, per size. sql/ad_months_v6_2x.sql.

/** True once sql/ad_months_v6_2x.sql has run. */
function mkad_has_2x(mysqli $conn): bool {
    return mk_column_exists($conn, 'marketing_campaign_assets', 'is_2x') && mk_column_exists($conn, 'marketing_ad_buys', 'want_2x');
}

/** A file's name on screen: its size or label, else the name it was uploaded with; "2x" after it for a 2x file unless $plain. */
function mkad_file_label(array $a, bool $plain = false): string {
    $l  = trim((string)($a['label'] ?? ''));
    $fl = $l !== '' && $l !== 'Ad file' ? $l : (trim((string)($a['image_orig_name'] ?? '')) !== '' ? (string)$a['image_orig_name'] : 'File');
    return $fl . (!$plain && !empty($a['is_2x']) ? ' 2x' : '');
}

/**
 * A file's size as the paper's page prints it (Nikki, 2026-12-04: a Size
 * column, "970x250", then "970x250 @ 2x"). Its label when that is one of the
 * position's sizes ($sizes, as typed on Buys) or is itself a size ("800x250":
 * a size she typed is never printed as another one, 2026-12-10); else the
 * position's size when it has only one and the art has only this original
 * ($alone); else the
 * label as it was typed; else the name the file was uploaded with. Never a
 * size read out of a file name.
 */
function mkad_size_text(array $a, array $sizes, bool $alone = false): string {
    $l = trim((string)($a['label'] ?? ''));
    if ($l === 'Ad file') $l = '';
    $hit = '';
    foreach ($sizes as $s) if ($l !== '' && strcasecmp(trim((string)$s), $l) === 0) { $hit = trim((string)$s); break; }
    if ($hit === '' && preg_match('/^\d+\s*x\s*\d+$/i', $l)) $hit = $l;
    if ($hit === '' && $alone && count($sizes) === 1) $hit = trim((string)$sizes[0]);
    if ($hit === '') $hit = $l !== '' ? $l : (trim((string)($a['image_orig_name'] ?? '')) !== '' ? (string)$a['image_orig_name'] : 'File');
    return $hit . (!empty($a['is_2x']) ? ' @ 2x' : '');
}

/**
 * The name an ad goes by on the paper's page and in a send: its Ad name (the
 * ad's Edit form), as [name], or [] when it has none. The one name there is
 * to see (Nikki, 2026-12-04: "Ad name only", and "I only need to see the Ad
 * name on my admin side"): an art's own name is no longer typed or shown.
 * Until that day only the art's name was printed, so a changed Ad name
 * showed nowhere ("The Ad Name isn't updating when I change and hit save").
 * Never who the ad is for: the paper is not told.
 */
function mkad_paper_names(array $buy, array $slot): array {
    $ad = trim((string)($slot['name'] ?? ''));
    return $ad !== '' ? [$ad] : [];
}

/** A size as it is kept: "970 x 250", "970X250" and "970×250" are 970x250; other text is trimmed and left as typed. */
function mkad_size_clean(string $s): string {
    $s = trim((string)preg_replace('/\s+/u', ' ', $s));
    if (preg_match('/^(\d{2,5})\s*[x×X]\s*(\d{2,5})$/u', $s, $m)) return $m[1] . 'x' . $m[2];
    return mb_substr($s, 0, 80);
}

/**
 * The files of the art form's "Size + File" rows (Nikki, 2026-12-04: "Make
 * dimensions required when I add an ad"): input $field[] holds one file a
 * row and $size_field[] the size typed beside it, matched by their place in
 * the form. Same shape as mkad_posted_files(); a file with no size typed
 * keeps size '' and mkad_unsized() refuses it.
 */
function mkad_posted_sized(string $field, string $size_field): array {
    $sizes = (array)($_POST[$size_field] ?? []);
    $F = $_FILES[$field] ?? null;
    if (!is_array($F) || !is_array($F['name'] ?? null)) return [];
    $out = [];
    foreach ($F['name'] as $k => $name) {
        if (is_array($name)) continue;
        $err = (int)($F['error'][$k] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['size' => mkad_size_clean(is_string($sizes[$k] ?? null) ? $sizes[$k] : ''), 'tmp' => (string)($F['tmp_name'][$k] ?? ''), 'name' => (string)$name, 'error' => $err, 'x2' => false];
    }
    return $out;
}

/**
 * The rows of the art form's file grid (Nikki, 2026-12-04: "make this a
 * grid ... the required sizes, what file if any I have uploaded, a button to
 * replace or upload"): one row per size the position needs, and per 2x of it
 * when the position wants both, each with the file already there or null;
 * then the art's other files, by the size typed for them or "No size"
 * (those carry `edit`: their size is a box in the grid, mkad_resize_files()). [['label' => "970x250 2x", 'size' => '970x250'
 * | null for an other file, 'x2' => bool, 'asset' => row | null], …]. A size
 * that already has two files gets a row for each.
 */
function mkad_art_grid(array $sizes, bool $want_2x, array $assets): array {
    $rows = []; $used = [];
    $take = function (string $size, bool $x2) use ($assets, &$used): array {
        $hit = [];
        foreach ($assets as $a) {
            if (isset($used[(int)$a['id']]) || !empty($a['is_2x']) !== $x2 || strcasecmp(trim((string)($a['label'] ?? '')), $size) !== 0) continue;
            $used[(int)$a['id']] = true; $hit[] = $a;
        }
        return $hit;
    };
    foreach ($sizes as $size) {
        $size = trim((string)$size);
        if ($size === '') continue;
        foreach ([false, true] as $x2) {
            $have = $take($size, $x2);
            if ($x2 && !$want_2x && !$have) continue;
            foreach ($have ?: [null] as $a) $rows[] = ['label' => $size . ($x2 ? ' 2x' : ''), 'size' => $size, 'x2' => $x2, 'asset' => $a];
        }
    }
    foreach ($assets as $a) {
        if (isset($used[(int)$a['id']])) continue;
        $l = trim((string)($a['label'] ?? ''));           // a file from before sizes were required has none: say so, its name is in the next column
        // Its size can be typed over in the grid (`edit`; `value` is what the box opens with).
        $has = $l !== '' && $l !== 'Ad file';
        $rows[] = ['label' => $has ? $l . (!empty($a['is_2x']) ? ' 2x' : '') : 'No size', 'size' => null, 'x2' => !empty($a['is_2x']), 'asset' => $a, 'edit' => true, 'value' => $has ? $l : ''];
    }
    return $rows;
}

/**
 * The sizes typed over in the grid (Nikki, 2026-12-04: "why can't I just edit
 * the size here rather than adding new art with a size and removing what's
 * here?"): `size[<file id>]`, tidied as a size typed for a new file is. Gives
 * the art's files their new size and returns how many changed. The file, its
 * link and its clicks are not touched. An emptied box changes nothing (a
 * file's size is never taken away), and neither does a box for a file that is
 * not this art's or is in $skip (ticked Remove).
 */
function mkad_resize_files(mysqli $conn, array $assets, array $posted, array $skip = []): int {
    $n = 0;
    foreach ($assets as $a) {
        $aid = (int)$a['id'];
        if (in_array($aid, $skip, true) || !isset($posted[$aid]) || !is_string($posted[$aid])) continue;
        $new = mkad_size_clean($posted[$aid]);
        if ($new === '' || $new === trim((string)($a['label'] ?? ''))) continue;
        mkad_update($conn, 'marketing_campaign_assets', $aid, ['label' => $new]);
        $n++;
    }
    return $n;
}

/** The files posted to take the place of ones already there: [file id => ['tmp', 'name', 'error']], from `swap[<file id>]`. */
function mkad_posted_swaps(string $field = 'swap'): array {
    $F = $_FILES[$field] ?? null;
    if (!is_array($F) || !is_array($F['name'] ?? null)) return [];
    $out = [];
    foreach ($F['name'] as $k => $name) {
        if (is_array($name) || (int)$k <= 0) continue;
        $err = (int)($F['error'][$k] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        $out[(int)$k] = ['tmp' => (string)($F['tmp_name'][$k] ?? ''), 'name' => (string)$name, 'error' => $err];
    }
    return $out;
}

/**
 * Put a new file in the place of one an art already has (Replace in the
 * grid). **The row keeps its id**, so the link the paper was given (`mh_ad`
 * is the file's id), its tags and its clicks stay as they are: this is for a
 * corrected file, not new art (Replace art starts new art from a day on).
 * $assets: the art's files; $skip: ids being removed in the same save.
 * Returns [why ('' = done), the old files to delete once the save is
 * committed, the new files to delete if it is not]: each [file, thumb].
 */
function mkad_swap_files(mysqli $conn, array $assets, array $swaps, array $skip = []): array {
    $by = [];
    foreach ($assets as $a) $by[(int)$a['id']] = $a;
    $old = []; $made = [];
    foreach ($swaps as $aid => $up) {
        if (!isset($by[$aid]) || in_array($aid, $skip, true)) continue;
        $why = '';
        if ($up['error'] !== UPLOAD_ERR_OK || $up['tmp'] === '') {
            $why = in_array($up['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? $up['name'] . ' is too large (' . MK_CREATIVE_MAX_MB . ' MB at most).' : $up['name'] . ' did not upload. Please try again.';
        } else {
            $st = mk_store_creative_from_path($up['tmp'], $up['name'], true);
            if (isset($st['error'])) $why = $up['name'] . ': ' . $st['error'];
        }
        if ($why !== '') { foreach ($made as [$nf, $nt]) mk_delete_creative_files($nf, $nt); return [$why, [], []]; }
        $made[] = [$st['file'], $st['thumb']];
        mkad_update($conn, 'marketing_campaign_assets', $aid, ['image_file' => $st['file'], 'image_orig_name' => $st['orig'], 'image_thumb' => $st['thumb'], 'image_uploaded_at' => date('Y-m-d H:i:s')]);
        $old[] = [$by[$aid]['image_file'] ?? null, $by[$aid]['image_thumb'] ?? null];
    }
    return ['', $old, $made];
}

/** '' when every file to add has a size, else what to say. No file is stored without one. */
function mkad_unsized(array $files): string {
    foreach ($files as $up) if (trim((string)($up['size'] ?? '')) === '') return 'Type the size of ' . (string)($up['name'] ?? 'the file') . '. Nothing was saved.';
    return '';
}

/**
 * An art's files as the rows the paper sees: [['file' => the original or
 * null, 'x2' => its 2x or null], …]. A 2x file sits with the first original
 * of the same size that has none yet; with no original it is a row alone.
 */
function mkad_file_rows(array $assets): array {
    $rows = []; $by = [];
    $key  = fn(array $a) => strtolower(trim((string)($a['label'] ?? '')));
    foreach ($assets as $a) {
        if (!empty($a['is_2x'])) continue;
        $rows[] = ['file' => $a, 'x2' => null];
        if ($key($a) !== '') $by[$key($a)][] = count($rows) - 1;
    }
    foreach ($assets as $a) {
        if (empty($a['is_2x'])) continue;
        $hit = null;
        foreach ($by[$key($a)] ?? [] as $i) if ($rows[$i]['x2'] === null) { $hit = $i; break; }
        if ($hit !== null) $rows[$hit]['x2'] = $a; else $rows[] = ['file' => null, 'x2' => $a];
    }
    return $rows;
}

/** Give every 2x file of art $crid its original's link. */
function mkad_pair_links(mysqli $conn, int $cid, int $crid): void {
    if ($crid <= 0 || !mkad_has_2x($conn)) return;
    $r = $conn->query("SELECT * FROM marketing_campaign_assets WHERE campaign_id = {$cid} AND creative_id = {$crid} ORDER BY id");
    foreach (mkad_file_rows($r ? $r->fetch_all(MYSQLI_ASSOC) : []) as $row) {
        if (!$row['file'] || !$row['x2'] || (string)$row['x2']['target_url'] === (string)$row['file']['target_url']) continue;
        mkad_update($conn, 'marketing_campaign_assets', (int)$row['x2']['id'], ['target_url' => $row['file']['target_url']]);
    }
}

/**
 * Store uploaded files as the art of creative $crid on month ad $slot, each
 * with the art's tagged link (a 2x file then takes its original's:
 * mkad_pair_links()). Returns '' or what was wrong (files already stored by
 * this call are removed again).
 */
function mkad_add_art(mysqli $conn, array $slot, array $buy, int $crid, string $name, string $link, array $files): string {
    if (($why = mkad_unsized($files)) !== '') return $why;      // every file carries a size (2026-12-04)
    $made = [];
    $can2 = mkad_has_2x($conn);
    $fail = function (string $why) use (&$made, $conn) {
        foreach ($made as [$aid, $f, $t]) { $conn->query("DELETE FROM marketing_campaign_assets WHERE id = " . (int)$aid); mk_delete_creative_files($f, $t); }
        return $why;
    };
    foreach ($files as $up) {
        if ($up['error'] !== UPLOAD_ERR_OK || $up['tmp'] === '') {
            return $fail(in_array($up['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? $up['name'] . ' is too large (' . MK_CREATIVE_MAX_MB . ' MB at most).' : $up['name'] . ' did not upload. Please try again.');
        }
        $st = mk_store_creative_from_path($up['tmp'], $up['name'], true);
        if (isset($st['error'])) return $fail($up['name'] . ': ' . $st['error']);
        try {
            $aid = mkad_insert($conn, 'marketing_campaign_assets', [
                'campaign_id' => (int)$slot['id'], 'label' => $up['size'] !== '' ? $up['size'] : null, 'file_url' => '', 'file_type' => 'file',
                'image_file' => $st['file'], 'image_orig_name' => $st['orig'], 'image_thumb' => $st['thumb'], 'image_uploaded_at' => date('Y-m-d H:i:s'),
                'creative_id' => $crid,
            ] + ($can2 && !empty($up['x2']) && $up['size'] !== '' ? ['is_2x' => 1] : []));
        } catch (Throwable $e) { mk_delete_creative_files($st['file'], $st['thumb']); return $fail('The file could not be saved.'); }
        $made[] = [$aid, $st['file'], $st['thumb']];
        $url = mkad_art_link($link, (string)$slot['platform'], $up['size'] !== '' ? $up['size'] : (string)$buy['name'], $name);
        if (strlen($url) > 500) return $fail('That link is too long (500 characters at most).');
        if ($url !== '') mkad_update($conn, 'marketing_campaign_assets', $aid, ['target_url' => $url]);
    }
    mkad_pair_links($conn, (int)$slot['id'], $crid);
    return '';
}

/**
 * Store what mkad_fold_loose() shows: on a month ad with ONE piece of art,
 * the files that have no art record join it, and one with no link of its own
 * takes the art's (tagged as any file added on the Advertising page is).
 * Returns how many joined. Called before the Advertising page changes an
 * ad's art and when the account's page adds a file to a month ad.
 */
function mkad_join_loose_art(mysqli $conn, int $cid): int {
    $r = $conn->query("SELECT * FROM marketing_ad_creatives WHERE campaign_id = {$cid}");
    $crs = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
    if (count($crs) !== 1) return 0;
    $cr = $crs[0]; $crid = (int)$cr['id'];
    $r = $conn->query("SELECT a.* FROM marketing_campaign_assets a LEFT JOIN marketing_ad_creatives cr ON cr.id = a.creative_id AND cr.campaign_id = a.campaign_id
                        WHERE a.campaign_id = {$cid} AND cr.id IS NULL ORDER BY a.id");
    $loose = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
    if (!$loose) return 0;
    $r = $conn->query("SELECT c.platform, c.name, b.name AS pos FROM marketing_campaigns c JOIN marketing_ad_buys b ON b.id = c.buy_id WHERE c.id = {$cid}");
    $ad = $r ? $r->fetch_assoc() : null;
    if (!$ad) return 0;
    $link = trim((string)($cr['link'] ?? ''));
    foreach ($loose as $a) {
        $set = ['creative_id' => $crid];
        if (trim((string)($a['target_url'] ?? '')) === '' && $link !== '') {
            $size = trim((string)($a['label'] ?? ''));
            $url  = mkad_art_link($link, (string)$ad['platform'], $size !== '' && $size !== 'Ad file' ? $size : (string)$ad['pos'], (string)$ad['name']);
            if ($url !== '' && strlen($url) <= 500) $set['target_url'] = $url;
        }
        mkad_update($conn, 'marketing_campaign_assets', (int)$a['id'], $set);
    }
    return count($loose);
}

/** Files on month ad $cid that belong to no creative (the Digital Ads tool's Add to placement, or an ad moved here) become one creative. Returns its id, or 0 when there were none. */
function mkad_adopt_loose_art(mysqli $conn, int $cid, ?string $name = null, ?string $link = null): int {
    $r = $conn->query("SELECT COUNT(*) FROM marketing_campaign_assets a LEFT JOIN marketing_ad_creatives cr ON cr.id = a.creative_id AND cr.campaign_id = a.campaign_id
                        WHERE a.campaign_id = {$cid} AND cr.id IS NULL");
    if (!$r || (int)$r->fetch_row()[0] === 0) return 0;
    $crid = mkad_insert($conn, 'marketing_ad_creatives', ['campaign_id' => $cid, 'name' => $name !== null && trim($name) !== '' ? mb_substr(trim($name), 0, 160) : null,
                                                           'link' => $link !== null && trim($link) !== '' ? mb_substr(trim($link), 0, 500) : null]);
    $conn->query("UPDATE marketing_campaign_assets a LEFT JOIN marketing_ad_creatives cr ON cr.id = a.creative_id AND cr.campaign_id = a.campaign_id
                     SET a.creative_id = {$crid} WHERE a.campaign_id = {$cid} AND cr.id IS NULL");
    return $crid;
}

/** Remove a creative and its files from a month ad. */
function mkad_delete_creative(mysqli $conn, int $cid, int $crid): void {
    $r = $conn->query("SELECT id, image_file, image_thumb FROM marketing_campaign_assets WHERE campaign_id = {$cid} AND creative_id = {$crid}");
    $gone = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
    $conn->query("DELETE FROM marketing_campaign_assets WHERE campaign_id = {$cid} AND creative_id = {$crid}");
    $conn->query("DELETE FROM marketing_ad_creatives WHERE id = {$crid} AND campaign_id = {$cid}");
    foreach ($gone as $a) mk_delete_creative_files($a['image_file'] ?? null, $a['image_thumb'] ?? null);
}

/** Remove a month ad: its row (month row, creatives and file rows go with it), its art files and its receipt. */
function mkad_delete_slot(mysqli $conn, int $cid): void {
    mkad_share_release($conn, $cid);          // a shared ad's art stays with the agents who still have it
    $r = $conn->query("SELECT image_file, image_thumb FROM marketing_campaign_assets WHERE campaign_id = {$cid}");
    $gone = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
    $rc = null;
    if (mk_column_exists($conn, 'marketing_campaigns', 'receipt_file')) {
        $r = $conn->query("SELECT receipt_file FROM marketing_campaigns WHERE id = {$cid} AND buy_id IS NOT NULL");
        $rc = ($r ? $r->fetch_assoc() : null)['receipt_file'] ?? null;
    }
    $conn->query("DELETE FROM marketing_campaigns WHERE id = {$cid} AND buy_id IS NOT NULL");
    if ($conn->affected_rows < 1) return;
    foreach ($gone as $a) mk_delete_creative_files($a['image_file'] ?? null, $a['image_thumb'] ?? null);
    if ($rc && function_exists('mk_delete_receipt_file')) mk_delete_receipt_file($rc);
}

/** The columns of an ad row that a copy of it carries (never its id, dates, month, status, sent, receipt or share). */
const MKAD_COPY_COLS = ['intake_id', 'platform', 'medium', 'ad_size', 'name', 'budget', 'billing_mode', 'unit_rate', 'unit_weekday', 'unit_label',
                        'notes', 'target_url', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'ad_file_url',
                        'paid_by', 'paid_broker_amount', 'paid_mh_amount'];

/** Copy creative $cr (with its assets) onto month ad $to_cid, files and all, links unchanged. $dates keeps its run dates. */
function mkad_copy_creative(mysqli $conn, array $cr, int $to_cid, bool $dates = false): void {
    $crid = mkad_insert($conn, 'marketing_ad_creatives', [
        'campaign_id' => $to_cid, 'name' => $cr['name'] ?? null, 'link' => $cr['link'] ?? null,
        'run_from' => $dates ? ($cr['run_from'] ?? null) : null, 'run_to' => $dates ? ($cr['run_to'] ?? null) : null,
    ]);
    foreach ($cr['assets'] as $a) {
        $aid = mk_copy_asset_row($conn, $a, $to_cid);
        if ($aid > 0) $conn->query("UPDATE marketing_campaign_assets SET creative_id = {$crid}" . (!empty($a['is_2x']) ? ', is_2x = 1' : '') . " WHERE id = {$aid}");
    }
}

/**
 * Copy month $ym forward to the next month: every month ad of a position
 * still being bought that has not been copied already, with who, days or
 * dollars, who pays and the art running at the end of the month. A typed
 * number of days is not carried (it was that month's); the calendar counts
 * the new month's. Returns how many were copied. Throws on failure, having
 * rolled back.
 */
function mkad_copy_month(mysqli $conn, string $ym, array $buys): int {
    $next = mkad_ym_shift($ym, 1);
    [$first, $last] = mkad_month_bounds($next);
    $slots = mkad_month($conn, $ym);
    $done = [];
    $r = $conn->query("SELECT copied_from_id FROM marketing_campaigns WHERE ym = '" . $conn->real_escape_string($next) . "' AND buy_id IS NOT NULL AND copied_from_id IS NOT NULL");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $x) $done[(int)$x['copied_from_id']] = true;

    $n = 0; $made = [];
    $has_medium = mk_column_exists($conn, 'marketing_campaigns', 'medium');
    $conn->begin_transaction();
    try {
        foreach ($slots as $cid => $s) {
            $buy = $buys[(int)$s['buy_id']] ?? null;
            if (!$buy || empty($buy['is_active']) || isset($done[$cid])) continue;
            $f = [];
            foreach (MKAD_COPY_COLS as $col) {
                if (($col === 'medium' || $col === 'ad_size') && !$has_medium) continue;
                $f[$col] = $s[$col] ?? null;
            }
            $f += ['buy_id' => (int)$s['buy_id'], 'ym' => $next, 'copied_from_id' => $cid,
                   'start_date' => $first, 'end_date' => $last, 'status' => mkad_slot_status($next)];
            $new = mkad_insert($conn, 'marketing_campaigns', $f);
            // The dollars are what she is copying; a typed day count belonged to the month it was typed for.
            mkad_set_month_row($conn, $new, $next, ['amount' => $s['row']['amount'] ?? null, 'units' => null, 'note' => null]);
            $made[$cid] = $new;
            // A shared ad's art is copied once, with the ad that holds it.
            if (empty($s['lead_id'])) foreach ($s['creatives'] as $cr) {
                if (!$cr['assets'] || !mkad_creative_runs_on($cr, $s)) continue;
                mkad_copy_creative($conn, $cr, $new);
            }
            $n++;
        }
        // Shared ads stay shared: each copy points at the copy of the ad that holds the art (made now or earlier).
        foreach ($made as $cid => $new) {
            $g = (int)($slots[$cid]['split_group'] ?? 0);
            if ($g <= 0 || empty($slots[$cid]['sharing'])) continue;
            $to = $made[$g] ?? 0;
            if (!$to) {
                $r = $conn->query("SELECT id FROM marketing_campaigns WHERE copied_from_id = {$g} AND buy_id IS NOT NULL AND ym = '" . $conn->real_escape_string($next) . "' ORDER BY id LIMIT 1");
                $to = (int)(($r ? $r->fetch_assoc() : null)['id'] ?? 0);
            }
            if ($to) { mkad_update($conn, 'marketing_campaigns', $new, ['split_group' => $to]); mkad_update($conn, 'marketing_campaigns', $to, ['split_group' => $to]); }
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
    return $n;
}

/**
 * Move here: carry out mkad_move_plan() for ad $cid on $buy in $ym. Returns
 * [month ad id, ''] or [0, why not]. The art goes with it (a copy with files
 * of its own when the old row stays), as one creative named after the ad.
 */
function mkad_move_in(mysqli $conn, int $cid, array $buy, string $ym): array {
    $r = $conn->query("SELECT * FROM marketing_campaigns WHERE id = {$cid}");
    $c = $r ? $r->fetch_assoc() : null;
    if (!$c) return [0, 'That ad was not found.'];
    $ov = [];
    $r = $conn->query("SELECT * FROM marketing_campaign_months WHERE campaign_id = {$cid}");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $m) $ov[(string)$m['ym']] = $m;
    $plan = mkad_move_plan($c, $ym, $ov, $buy);
    if (isset($plan['error'])) return [0, $plan['error']];

    $has_medium = mk_column_exists($conn, 'marketing_campaigns', 'medium');
    $conn->begin_transaction();
    try {
        if ($plan['in_place']) {
            $new = $cid;
            mkad_update($conn, 'marketing_campaigns', $cid, $plan['slot']);
            mkad_set_month_row($conn, $cid, $ym, $plan['row']);
            mkad_adopt_loose_art($conn, $cid, (string)($c['name'] ?? ''), (string)($c['target_url'] ?? ''));
        } else {
            $f = [];
            foreach (MKAD_COPY_COLS as $col) {
                if (($col === 'medium' || $col === 'ad_size') && !$has_medium) continue;
                $f[$col] = $c[$col] ?? null;
            }
            $f = array_merge($f, $plan['slot']) + ['sent' => (int)($c['sent'] ?? 0)];
            $new = mkad_insert($conn, 'marketing_campaigns', $f);
            mkad_set_month_row($conn, $new, $ym, $plan['row']);
            $r = $conn->query("SELECT * FROM marketing_campaign_assets WHERE campaign_id = {$cid} ORDER BY id");
            $assets = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
            if ($assets) mkad_copy_creative($conn, ['name' => $c['name'] ?? null, 'link' => $c['target_url'] ?? null, 'assets' => $assets], $new);
            // The old row stops the day before; its earlier months are untouched.
            $conn->query("DELETE FROM marketing_campaign_months WHERE campaign_id = {$cid} AND ym >= '" . $conn->real_escape_string($ym) . "'");
            mkad_update($conn, 'marketing_campaigns', $cid, ['end_date' => $plan['old_end'], 'status' => 'ended']);
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('mkad_move_in: ' . $e->getMessage());
        return [0, 'That could not be moved. Nothing was changed.'];
    }
    return [$new, ''];
}

// ── The paper's page ───────────────────────────────────────────────────────

/** The key of a paper's read-only page; made on first use when $make. '' when there is none. */
function mkad_sheet_token(mysqli $conn, string $platform, bool $make = false): string {
    if (!mk_table_exists($conn, 'marketing_ad_sheets')) return '';
    $s = $conn->prepare("SELECT token FROM marketing_ad_sheets WHERE platform = ? LIMIT 1");
    $s->bind_param('s', $platform); $s->execute();
    $t = (string)($s->get_result()->fetch_row()[0] ?? '');
    $s->close();
    if ($t !== '' || !$make) return $t;
    $t = bin2hex(random_bytes(16));
    $s = $conn->prepare("INSERT IGNORE INTO marketing_ad_sheets (platform, token) VALUES (?, ?)");
    $s->bind_param('ss', $platform, $t); $s->execute(); $s->close();
    return mkad_sheet_token($conn, $platform, false);
}

/** The paper a key opens, or '' for a key that opens nothing. */
function mkad_sheet_platform(mysqli $conn, string $token): string {
    if (!preg_match('/^[a-f0-9]{32}$/', $token) || !mk_table_exists($conn, 'marketing_ad_sheets')) return '';
    $s = $conn->prepare("SELECT platform FROM marketing_ad_sheets WHERE token = ? LIMIT 1");
    $s->bind_param('s', $token); $s->execute();
    $p = (string)($s->get_result()->fetch_row()[0] ?? '');
    $s->close();
    return $p;
}

// ── Send to the paper (Nikki, 2026-12-03) ──────────────────────────────────
// A button on the month page emails the paper that the ads changed, with a
// button to its page. Who it goes to is typed on the page and remembered
// (sql/ad_months_v4_send.sql: send_to, sent_at).
//
// WHICH ads changed is Nikki's to say ("I somehow need to indicate to the
// paper's recipient which placement has been updated"): the form lists the
// paper's art for the month with a tick each, ticked already for what
// changed since the last send (mkad_update_items()). The ticks and a note go
// in the email and, once sql/ad_months_v5_update.sql has run (sent_ym,
// sent_keys, sent_note), on the paper's page until the next send.

/** Copied on every email to a paper. */
const MKAD_SHEET_CC = 'marketing@monthaus.com';

/** True once sql/ad_months_v4_send.sql has run. */
function mkad_sheet_remembers(mysqli $conn): bool { return mk_column_exists($conn, 'marketing_ad_sheets', 'send_to'); }

/**
 * Typed addresses, apart by commas, semicolons, spaces or lines:
 * [the addresses in lower case, once each, in the order typed; the first
 * thing typed that is not an address, or ''].
 */
function mkad_emails(string $typed): array {
    $good = [];
    foreach (preg_split('/[\s,;]+/', trim($typed), -1, PREG_SPLIT_NO_EMPTY) as $a) {
        $a = strtolower(trim($a, "<>\"'()"));
        if ($a === '') continue;
        if (!filter_var($a, FILTER_VALIDATE_EMAIL)) return [[], $a];
        $good[$a] = $a;
    }
    return [array_values($good), ''];
}

/** A stored UTC time in Mountain time: "Dec 3, 2:14 PM". '' for none. */
function mkad_when_mt(?string $utc, string $fmt = 'M j, g:i A'): string {
    if (!$utc || str_starts_with($utc, '0000')) return '';
    try { return (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Denver'))->format($fmt); }
    catch (Throwable $e) { return ''; }
}

/** True once sql/ad_months_v5_update.sql has run: what a send ticked is kept for the paper's page. */
function mkad_sheet_keeps_update(mysqli $conn): bool { return mk_column_exists($conn, 'marketing_ad_sheets', 'sent_keys'); }

/**
 * What is remembered for a paper: send_to ('a@x.com, b@x.com'), sent_at
 * (UTC), and of that last send its month (sent_ym), what was ticked
 * (sent_keys, a list) and the note (sent_note). '' and [] when nothing is.
 */
function mkad_sheet_sent(mysqli $conn, string $platform): array {
    $out = ['send_to' => '', 'sent_at' => '', 'sent_ym' => '', 'sent_keys' => [], 'sent_note' => ''];
    if (!mkad_sheet_remembers($conn)) return $out;
    $more = mkad_sheet_keeps_update($conn) ? ', sent_ym, sent_keys, sent_note' : '';
    $s = $conn->prepare("SELECT send_to, sent_at{$more} FROM marketing_ad_sheets WHERE platform = ? LIMIT 1");
    $s->bind_param('s', $platform); $s->execute();
    $r = $s->get_result()->fetch_assoc(); $s->close();
    if (!$r) return $out;
    return ['send_to' => (string)$r['send_to'], 'sent_at' => (string)$r['sent_at'], 'sent_ym' => (string)($r['sent_ym'] ?? ''),
            'sent_keys' => array_values(array_filter(explode(',', (string)($r['sent_keys'] ?? '')), 'strlen')), 'sent_note' => (string)($r['sent_note'] ?? '')];
}

/** Keep the addresses typed. Nothing before sql/ad_months_v4_send.sql has run. */
function mkad_sheet_remember(mysqli $conn, string $platform, string $send_to): void {
    if (!mkad_sheet_remembers($conn)) return;
    $send_to = mb_substr($send_to, 0, 500);
    $s = $conn->prepare("UPDATE marketing_ad_sheets SET send_to = ? WHERE platform = ?");
    $s->bind_param('ss', $send_to, $platform);
    $s->execute(); $s->close();
}

/**
 * Stamp a send that went: the time ($now, the one the email printed, so the
 * email and the paper's page say the same minute; stored in UTC), and (once
 * v5 has run) its month, what was ticked and the note.
 */
function mkad_sheet_stamp(mysqli $conn, string $platform, string $ym, array $keys, string $note, int $now): void {
    if (!mkad_sheet_remembers($conn)) return;
    $at = gmdate('Y-m-d H:i:s', $now);
    if (mkad_sheet_keeps_update($conn)) {
        $k = mb_substr(implode(',', $keys), 0, 1000); $n = mb_substr($note, 0, 500);
        $s = $conn->prepare("UPDATE marketing_ad_sheets SET sent_at = ?, sent_ym = ?, sent_keys = ?, sent_note = ? WHERE platform = ?");
        $s->bind_param('sssss', $at, $ym, $k, $n, $platform);
    } else {
        $s = $conn->prepare("UPDATE marketing_ad_sheets SET sent_at = ? WHERE platform = ?");
        $s->bind_param('ss', $at, $platform);
    }
    $s->execute(); $s->close();
}

/** When art last changed (UTC): its own stamp or its newest file's. '' for none. */
function mkad_creative_changed(array $cr): string {
    $upd = (string)($cr['updated_at'] ?? '');
    foreach ($cr['assets'] ?? [] as $a) $upd = max($upd, (string)($a['image_uploaded_at'] ?? ''), (string)($a['uploaded_at'] ?? ''));
    return $upd;
}

/**
 * What a send can point at, from one paper's positions ($buys, id => row)
 * and its month ads ($slots, as mkad_slots()), in the order of the page:
 * [key => buy_id, position, who, name (the art's, no longer shown), names
 * (what the paper reads: mkad_paper_names()), changed
 * (UTC), state (now | next | past | none)]. The key is 'c{art id}', or
 * 's{ad id}' for an ad whose art is still to come or has no name of its own.
 * These are the rows the paper's page draws, so a key can be marked there.
 */
function mkad_update_items(array $buys, array $slots, ?string $today = null): array {
    $today ??= date('Y-m-d');
    $out = [];
    foreach ($buys as $bid => $buy) {
        foreach ($slots as $cid => $s) {
            if ((int)$s['buy_id'] !== (int)$bid) continue;
            $base  = ['buy_id' => (int)$bid, 'position' => (string)$buy['name'], 'who' => (string)($s['who'] ?? '')];
            $made  = (string)($s['created_at'] ?? '');
            $drawn = 0;
            foreach ($s['creatives'] ?? [] as $cr) {
                $w = mkad_creative_window($cr, $s);
                if (!$w) continue;
                $drawn++;
                $out[(int)$cr['id'] > 0 ? 'c' . (int)$cr['id'] : 's' . (int)$cid] = $base + [
                    'name' => trim((string)($cr['name'] ?? '')), 'names' => mkad_paper_names($buy, $s),
                    'changed' => mkad_creative_changed($cr) ?: $made,
                    'state' => $w[1] < $today ? 'past' : ($w[0] > $today ? 'next' : 'now')];
            }
            if (!$drawn) $out['s' . (int)$cid] = $base + ['name' => '', 'names' => mkad_paper_names($buy, $s), 'changed' => $made, 'state' => 'none'];
        }
    }
    return $out;
}

/** One of those as the paper reads it, in the email and on its page: "Marquee · MH Corporate LongLat" (the position, then the Ad name unless it only repeats the position). Never who it is for. */
function mkad_update_label(array $it): string {
    $pos = (string)$it['position'];
    return implode(' · ', array_merge([$pos], array_values(array_filter($it['names'] ?? [], fn($n) => strcasecmp(trim((string)$n), trim($pos)) !== 0))));
}

/** The keys the form ticks by itself: what changed after the last send; everything when nothing was ever sent. */
function mkad_changed_since(array $items, string $sent_at): array {
    return array_keys(array_filter($items, fn($it) => $sent_at === '' || (string)$it['changed'] > $sent_at));
}

/**
 * The email to a paper: subject, html, text. $url is its page for the month,
 * $now the time of sending (shown in Mountain time), $sender who pressed the
 * button, $items what was ticked (mkad_update_label() of each) and $note
 * what was typed. Never a cost, who pays or a click count, as the page itself.
 */
function mkad_sheet_email(string $paper, string $ym, string $url, int $now, string $sender = '', array $items = [], string $note = ''): array {
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $subject = 'Mont Haus digital ads updated';
    $month   = mkad_month_label($ym);
    $when    = (new DateTime('@' . $now))->setTimezone(new DateTimeZone('America/Denver'))->format('F j, Y \a\t g:i A') . ' Mountain Time';
    $from    = $sender !== '' ? 'Sent by ' . $sender . ', Mont Haus International Realty.' : 'Mont Haus International Realty.';
    $font = 'font-family:Arial, Helvetica, sans-serif;'; $ink = '#1f242c'; $dim = '#5c6574'; $line = '#dfe3e8'; $page = '#f6f7f9'; $slate = '#4a5566';
    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
          . '<title>' . $h($subject) . '</title>'
          . '<style>body{margin:0;padding:0;} table,td{mso-table-lspace:0;mso-table-rspace:0;} img{border:0;} @media screen and (max-width:480px){.wrap{width:100% !important;} .px{padding-left:20px !important;padding-right:20px !important;}}</style></head>'
          . '<body style="margin:0;padding:0;background:' . $page . ';' . $font . '">'
          . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:' . $page . ';"><tr><td align="center" style="padding:24px 12px;">'
          . '<table role="presentation" class="wrap" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px;background:#ffffff;border:1px solid ' . $line . ';">'
          . '<tr><td style="padding:0;line-height:0;font-size:0;"><img src="' . $h(rtrim((string)SITE_URL, '/') . '/assets/images/email/header-aspen-slate.jpg') . '" width="600" alt="Mont Haus International Realty" style="display:block;width:100%;max-width:600px;height:auto;"></td></tr>'
          . '<tr><td class="px" style="padding:32px 40px 8px;' . $font . 'font-size:24px;line-height:1.25;color:' . $ink . ';">' . $h($subject) . '</td></tr>'
          . '<tr><td class="px" style="padding:0 40px 4px;' . $font . 'font-size:15px;line-height:1.5;color:' . $ink . ';">' . $h($paper) . ', ' . $h($month) . '</td></tr>'
          . '<tr><td class="px" style="padding:0 40px 24px;' . $font . 'font-size:15px;line-height:1.5;color:' . $dim . ';">Updated ' . $h($when) . '</td></tr>'
          . ($items || $note !== '' ? '<tr><td class="px" style="padding:0 40px 24px;' . $font . 'font-size:15px;line-height:1.6;color:' . $ink . ';">'
                . ($items ? '<div style="font-size:12px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:' . $dim . ';padding-bottom:4px;">This update</div>'
                          . implode('', array_map(fn($i) => '<div>' . $h($i) . '</div>', $items)) : '')
                . ($note !== '' ? '<div style="' . ($items ? 'padding-top:12px;' : '') . '">' . nl2br($h($note)) . '</div>' : '')
                . '</td></tr>' : '')
          . '<tr><td class="px" style="padding:0 40px 32px;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>'
          . '<td bgcolor="' . $slate . '" style="background:' . $slate . ';border-radius:4px;"><a href="' . $h($url) . '" target="_blank" style="display:inline-block;padding:13px 28px;' . $font . 'font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;">View the ads</a></td>'
          . '</tr></table></td></tr>'
          . '<tr><td class="px" style="padding:16px 40px 20px;border-top:1px solid ' . $line . ';' . $font . 'font-size:11px;line-height:1.5;color:' . $dim . ';">' . $h($from) . ' Reply to this email with any questions.</td></tr>'
          . '</table></td></tr></table></body></html>';
    $text = $subject . "\n\n" . $paper . ', ' . $month . "\nUpdated " . $when . "\n\n"
          . ($items ? "This update:\n" . implode('', array_map(fn($i) => '- ' . $i . "\n", $items)) . "\n" : '')
          . ($note !== '' ? $note . "\n\n" : '')
          . "View the ads: " . $url . "\n\n" . $from . " Reply to this email with any questions.\n";
    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/**
 * That email as a PHPMailer message, ready to send: To every address of the
 * paper's, MKAD_SHEET_CC copied, From and Reply-To the signed-in admin
 * ($from; MKAD_SHEET_CC when there is none), UTF-8. SendGrid's SMTP, as
 * inc/mailer.php and ap_mail(); send_email() there is not used because it
 * takes one To and sets no character set, and an art name can carry any letter.
 */
function mkad_sheet_message(array $to, array $mail, string $from = '', string $from_name = ''): PHPMailer\PHPMailer\PHPMailer {
    $m = new PHPMailer\PHPMailer\PHPMailer(true);
    $m->isSMTP();
    $m->Host = 'smtp.sendgrid.net'; $m->SMTPAuth = true; $m->Username = 'apikey'; $m->Password = defined('SENDGRID_API_KEY') ? SENDGRID_API_KEY : '';
    $m->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS; $m->Port = 587;
    $m->CharSet = 'UTF-8';
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) { $from = MKAD_SHEET_CC; $from_name = 'Mont Haus Marketing'; }
    $m->setFrom($from, $from_name !== '' ? $from_name : 'Mont Haus');
    $m->addReplyTo($from, $from_name !== '' ? $from_name : 'Mont Haus');
    foreach ($to as $a) $m->addAddress((string)$a);
    if (!in_array(MKAD_SHEET_CC, $to, true)) $m->addCC(MKAD_SHEET_CC);
    $m->isHTML(true);
    $m->Subject = (string)$mail['subject'];
    $m->Body    = (string)$mail['html'];
    $m->AltBody = (string)$mail['text'];
    return $m;
}

/**
 * Send it. Returns [ok, the mailer's error]. With the MH_AD_MAIL_DIR
 * environment variable set (tests only) the message is written there and
 * nothing is sent.
 */
function mkad_sheet_send(array $to, array $mail): array {
    $to = array_values($to);
    if (!$to) return [false, 'Nobody to send it to.'];
    $from = (string)($_SESSION['user_email'] ?? '');
    $name = trim(($_SESSION['user_first_name'] ?? '') . ' ' . ($_SESSION['user_last_name'] ?? ''));
    if (($dir = (string)getenv('MH_AD_MAIL_DIR')) !== '') {
        @file_put_contents(rtrim($dir, '/') . '/last.json', json_encode(['to' => $to, 'cc' => in_array(MKAD_SHEET_CC, $to, true) ? [] : [MKAD_SHEET_CC], 'from' => $from,
            'subject' => $mail['subject'], 'text' => $mail['text']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        @file_put_contents(rtrim($dir, '/') . '/last.html', (string)$mail['html']);
        return [true, 'captured'];
    }
    if (!defined('SENDGRID_API_KEY') || SENDGRID_API_KEY === '') return [false, 'The mail key is not set.'];
    require_once __DIR__ . '/../vendor/autoload.php';
    $m = null;
    try {
        $m = mkad_sheet_message($to, $mail, $from, $name);
        $m->send();
        return [true, ''];
    } catch (Throwable $e) {
        error_log('mkad_sheet_send: ' . (($m ? $m->ErrorInfo : '') ?: $e->getMessage()));
        return [false, ($m ? $m->ErrorInfo : '') ?: $e->getMessage()];
    }
}
/**
 * The link one art file opens: its own, else the one typed for the art it belongs to. An ad moved here from
 * before the month page often has one link for all its files and none on the files themselves.
 */
function mkad_file_link(array $asset, array $creative): string {
    $u = trim((string)($asset['target_url'] ?? ''));
    return $u !== '' ? $u : trim((string)($creative['link'] ?? ''));
}
/** Every link a piece of art uses, each once: what its clicks are counted for. */
function mkad_creative_links(array $creative): array {
    $out = [];
    foreach ($creative['assets'] ?? [] as $a) if (($u = mkad_file_link($a, $creative)) !== '') $out[$u] = true;
    if (!$out && trim((string)($creative['link'] ?? '')) !== '') $out[trim((string)$creative['link'])] = true;
    return array_keys($out);
}

/**
 * The link builder's listings (Nikki, 2026-12-03: the Target URL Builder of the agent's ad form, on the
 * Advertising page): each account's live listings on the website, found by the board ids on its profile, a
 * team's being its members' too, as agent.php finds them. Pure. $rows: hs_listing_state rows in the order to
 * show; $idents: agent_mls_ids rows (intake_id, market, mls_agent_id); $teams: [team id => [member ids]].
 * Returns ['list' => [[label, url], …], 'by' => [account id => [index into list, …]]].
 */
function mkad_listings_map(array $rows, array $idents, array $teams): array {
    $teams_of = [];                                          // member id => the teams it is in
    foreach ($teams as $tid => $members) foreach ($members as $m) $teams_of[(int)$m][] = (int)$tid;
    $owners = [];                                            // "market|board id" => account ids
    foreach ($idents as $i) {
        $aid = (int)($i['intake_id'] ?? 0); $mid = strtolower(trim((string)($i['mls_agent_id'] ?? '')));
        if ($aid <= 0 || $mid === '') continue;
        $k = strtolower((string)($i['market'] ?? '')) . '|' . $mid;
        foreach (array_merge([$aid], $teams_of[$aid] ?? []) as $o) $owners[$k][$o] = true;
    }
    $list = []; $by = [];
    foreach ($rows as $l) {
        $url = trim((string)($l['url'] ?? ''));
        if ($url === '') continue;
        $who = [];
        foreach (['list_agent_mls_id', 'colist_agent_mls_id'] as $col) {
            $mid = strtolower(trim((string)($l[$col] ?? '')));
            if ($mid !== '') $who += $owners[strtolower((string)($l['market'] ?? '')) . '|' . $mid] ?? [];
        }
        if (!$who) continue;
        $status = (string)($l['status'] ?? '');
        $list[] = [trim((string)($l['address'] ?? '')) . (trim((string)($l['city'] ?? '')) !== '' ? ', ' . trim((string)$l['city']) : '')
                   . ' (' . ($status === 'Active Under Contract' ? 'Under Contract' : $status) . ')', $url];
        foreach (array_keys($who) as $o) $by[$o][] = count($list) - 1;
    }
    return ['list' => $list, 'by' => $by];
}

/**
 * The UTM tags every linked file of one piece of art carries with the same value: what the link builder opens
 * with when the art's own link has none (the page tagged the files when they were saved). A tag that differs
 * from file to file (the size, as utm_campaign) is left out, so pressing "Use this" cannot flatten it unseen.
 */
function mkad_common_tags(array $assets): array {
    $common = null;
    foreach ($assets as $a) {
        $u = trim((string)($a['target_url'] ?? ''));
        if ($u === '') continue;
        $q = [];
        parse_str((string)parse_url($u, PHP_URL_QUERY), $q);
        $t = [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'] as $k) if (isset($q[$k]) && is_string($q[$k]) && trim($q[$k]) !== '') $t[$k] = trim($q[$k]);
        $common = $common === null ? $t : array_intersect_assoc($common, $t);
    }
    return $common ?? [];
}

/** mkad_listings_map() from the database. Nothing here may break the page: any failure is no listings. */
function mkad_account_listings(mysqli $conn): array {
    $none = ['list' => [], 'by' => []];
    try {
        if (!mk_table_exists($conn, 'hs_listing_state') || !mk_table_exists($conn, 'agent_mls_ids')) return $none;
        $r = $conn->query("SELECT market, address, city, status, url, list_agent_mls_id, colist_agent_mls_id
                             FROM hs_listing_state
                            WHERE in_feed = 1 AND status IN ('Coming Soon', 'Active', 'Active Under Contract', 'Pending')
                            ORDER BY FIELD(status, 'Coming Soon', 'Active', 'Active Under Contract', 'Pending'), is_rental, list_price DESC");
        $rows = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
        $r = $conn->query("SELECT intake_id, market, mls_agent_id FROM agent_mls_ids WHERE mls_agent_id <> ''");
        $idents = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
        $teams = [];
        if (mk_table_exists($conn, 'team_members')) {
            $r = $conn->query("SELECT team_id, member_id FROM team_members");
            foreach ($r ? $r->fetch_all(MYSQLI_NUM) : [] as $t) $teams[(int)$t[0]][] = (int)$t[1];
        }
        return mkad_listings_map($rows, $idents, $teams);
    } catch (Throwable $e) { return $none; }
}

/**
 * How many of a position are bought (Nikki, 2026-12-02: "x 2" for the footer, which has two rotations): 1
 * unless marketing_ad_buys.qty (sql/ad_months_v3_qty.sql) says more. The rate and impressions are for ONE.
 */
function mkad_qty(array $buy): int {
    return max(1, (int)($buy['qty'] ?? 1));
}

/**
 * The amount a new ad in a per-month position opens with, given what its ads already add up to: one of the
 * position, or what is left of them all when that is less. Null when there is no rate or nothing is left.
 */
function mkad_left(array $buy, float $sum): ?float {
    if (($buy['sold_by'] ?? '') !== 'month' || ($buy['rate'] ?? null) === null) return null;
    $rate = (float)$buy['rate'];
    $left = $rate * mkad_qty($buy) - $sum;
    return $left > 0.004 ? min($rate, $left) : null;
}

/**
 * A month ad's part of its position, for a by-month position: its share of the dollars, 0 to 1, or null when
 * there are none. The whole is the position's monthly rate when it has one and the ads do not go over it (so
 * $965 of a $1,360 position is 71% before the other ad is added), else what the ads add up to.
 */
function mkad_share(array $slot, array $siblings, ?float $rate = null): ?float {
    $tot = 0.0;
    foreach ($siblings as $s) $tot += (float)($s['cost']['amount'] ?? 0);
    if ($rate !== null && $rate > $tot) $tot = $rate;
    return $tot > 0 ? (float)($slot['cost']['amount'] ?? 0) / $tot : null;
}

/** The dates a per-day month ad runs on: ["12/5", "12/12", …] (short, to save room on the paper's page: Nikki, 2026-12-03) from its weekday and its dates; [] when its days were typed as a number. */
function mkad_run_days(array $slot): array {
    if (($slot['unit_weekday'] ?? '') === '' || $slot['unit_weekday'] === null) return [];
    [$first, $last] = mkad_month_bounds((string)$slot['ym']);
    $lo = max($first, (string)($slot['start_date'] ?: $first)); $hi = min($last, (string)($slot['end_date'] ?: $last));
    $out = [];
    for ($d = strtotime($lo); $d <= strtotime($hi); $d = strtotime('+1 day', $d)) {
        if ((int)date('w', $d) === (int)$slot['unit_weekday']) $out[] = date('n/j', $d);
    }
    return $out;
}
