<?php
/**
 * test_ad_months.php — advertising by month (inc/ad_months.php).
 *
 *   php tests/test_ad_months.php
 *
 * The rule this suite exists for: bringing an ad made the old way onto a
 * month (Move here, mkad_move_plan()) must not change what anybody is
 * charged, for that month or for any month before it. Invoices for August to
 * November 2026 are already out. The cases are the ads that were running in
 * December 2026, as the database held them on 2026-12-02.
 *
 * It also pins the link every art file carries (its own mh_ad, her typed
 * tags kept), the cost of a month ad as Financials will compute it, and the
 * dates a creative ran. The real functions are loaded, not copies: the money
 * is mk_camp_resolve()'s from inc/financials.php.
 */
require_once __DIR__ . '/../inc/financials.php';
require_once __DIR__ . '/../inc/ad_clicks.php';
require_once __DIR__ . '/../inc/ad_months.php';
if (!defined('PUBLIC_SITE_URL')) define('PUBLIC_SITE_URL', 'https://monthaus.com');

$pass = 0; $fail = 0;
function ok(string $what, $got, $want): void {
    global $pass, $fail;
    $same = (is_float($got) || is_float($want))
          ? (is_numeric($got) && is_numeric($want) && abs((float)$got - (float)$want) < 0.005)
          : $got === $want;
    if ($same) { $pass++; echo "  ok   {$what}\n"; }
    else { $fail++; printf("  FAIL %s: got %s, want %s\n", $what, var_export($got, true), var_export($want, true)); }
}

/** A marketing_campaigns row as the database hands it back. */
function camp(array $over = []): array {
    return array_merge([
        'id' => 1, 'intake_id' => 5, 'platform' => 'vail_daily', 'name' => 'Ad', 'billing_mode' => 'monthly', 'budget' => null,
        'unit_rate' => null, 'unit_weekday' => null, 'unit_label' => null,
        'start_date' => '2026-12-01', 'end_date' => null, 'status' => 'active',
        'paid_by' => 'broker', 'paid_broker_amount' => null, 'paid_mh_amount' => null,
        'buy_id' => null, 'ym' => null, 'split_group' => null,
    ], $over);
}
function mrow(string $ym, array $over = []): array {
    return array_merge(['ym' => $ym, 'amount' => null, 'units' => null, 'unit_rate' => null,
                        'paid_by' => null, 'paid_broker_amount' => null, 'paid_mh_amount' => null, 'note' => null], $over);
}
function buy(array $over = []): array {
    return array_merge(['id' => 9, 'platform' => 'vail_daily', 'name' => 'Parallax', 'sold_by' => 'month', 'weekdays' => null,
                        'rate' => null, 'impressions' => null, 'sizes' => null, 'is_active' => 1], $over);
}
/** What a resolve says about the money, reduced to what an invoice shows. */
function money_of(?array $r): ?array {
    if ($r === null) return null;
    $p = mk_fin_split($r['paid_by'], (float)$r['amount'], $r['pb'], $r['pm']);
    return ['amount' => round((float)$r['amount'], 2), 'set' => $r['set'], 'broker' => round($p['broker'], 2), 'mh' => round($p['mh'], 2), 'unassigned' => round($p['unassigned'], 2)];
}
/**
 * Hold one move to the rule. Checks the plan was made, that $ym costs the
 * same on the month ad as it did on the old ad, and, when the old row stays,
 * that every earlier month of it is unchanged and $ym is no longer on it.
 */
function holds(string $what, array $c, array $ov, array $b, string $ym): ?array {
    $plan = mkad_move_plan($c, $ym, $ov, $b);
    ok("{$what}: can be moved", $plan['error'] ?? '', '');
    if (isset($plan['error'])) return null;
    $before = money_of(mk_camp_resolve($c, $ym, $ov));
    $after  = money_of(mk_camp_resolve(array_merge($c, $plan['slot']), $ym, $plan['row'] ? [$ym => mrow($ym, $plan['row'])] : []));
    ok("{$what}: {$ym} costs the same", $after, $before);
    ok("{$what}: its dates are inside the month", [substr($plan['slot']['start_date'], 0, 7), substr($plan['slot']['end_date'], 0, 7)], [$ym, $ym]);
    if (!$plan['in_place']) {
        $old = array_merge($c, ['end_date' => $plan['old_end']]);
        $ov2 = array_filter($ov, fn($m) => $m < $ym, ARRAY_FILTER_USE_KEY);
        $months = mk_campaign_months($c['start_date'], $plan['old_end']);
        ok("{$what}: the old ad no longer has {$ym}", in_array($ym, $months, true), false);
        $same = true;
        for ($m = substr($c['start_date'], 0, 7); $m < $ym; $m = mkad_ym_shift($m, 1)) {
            if (money_of(mk_camp_resolve($c, $m, $ov)) != money_of(mk_camp_resolve($old, $m, $ov2))) { $same = false; echo "       differs in {$m}\n"; }
        }
        ok("{$what}: every earlier month is unchanged", $same, true);
    }
    return $plan;
}

echo "\nMonths and days\n";
ok('December to January crosses the year', mkad_ym_shift('2026-12', 1), '2027-01');
ok('January back to December', mkad_ym_shift('2027-01', -1), '2026-12');
ok('thirteen months on', mkad_ym_shift('2026-12', 13), '2028-01');
ok('February 2028 has 29 days', mkad_month_bounds('2028-02'), ['2028-02-01', '2028-02-29']);
ok('"3,6" is Wednesday and Saturday', mkad_weekdays('3,6'), [3, 6]);
ok('junk in the days is dropped', mkad_weekdays('6, x, 9, 3, 3'), [3, 6]);
ok('a month ahead is planned', mkad_slot_status('2027-01', '2026-12'), 'planned');
ok('this month is active', mkad_slot_status('2026-12', '2026-12'), 'active');
ok('a month gone is ended', mkad_slot_status('2026-11', '2026-12'), 'ended');
ok('2026-13 is not a month', mkad_ym_ok('2026-13'), false);
ok('a figure: blank is not set', mkad_num(''), null);
ok('a figure: 0 is a decision', mkad_num('0'), '0');
ok('a figure: $1,360.00', mkad_num('$1,360.00'), '1360');
ok('a figure: words are refused', mkad_num('about 400'), false);
ok('a figure: negative is refused', mkad_num('-5'), false);

echo "\nThe link an art file carries\n";
$l = mkad_art_link('https://monthaus.com/listing/5482/970-powder-lane-aspen-co', 'aspen_daily', 'Impact', '970 Powder Lane');
parse_str((string)parse_url($l, PHP_URL_QUERY), $q);
ok('the paper is the source', $q['utm_source'] ?? '', 'adn');
ok('medium is web', $q['utm_medium'] ?? '', 'web');
ok('the position is the campaign when the file has no size', $q['utm_campaign'] ?? '', 'impact');
ok('the name is the content', $q['utm_content'] ?? '', '970-Powder-Lane');
ok('nothing ties it to a file: no id', isset($q['mh_ad']), false);
ok('its clicks are counted under its four tags', mk_ad_link_key($l), 'utm:adn|web|impact|970-powder-lane');
$l = mkad_art_link('https://monthaus.com/aspen?utm_campaign=leaderboard&utm_source=adn&mh_ad=12#homes', 'aspen_daily', '728x90', 'Clarendon');
parse_str((string)parse_url($l, PHP_URL_QUERY), $q);
ok('a tag she typed is kept', $q['utm_campaign'] ?? '', 'leaderboard');
ok('another ad\'s id pasted in with a link is taken off', isset($q['mh_ad']), false);
ok('the section stays last', substr($l, -6), '#homes');
ok('a size is the campaign', (function () { parse_str((string)parse_url(mkad_art_link('monthaus.com/vail', 'vail_daily', '970x250', 'Long Lat'), PHP_URL_QUERY), $q); return $q['utm_campaign'] ?? ''; })(), '970x250');
ok('"/vail" is a page on the website', strtok(mkad_art_link('/vail', 'vail_daily', 'Marquee', ''), '?'), 'https://monthaus.com/vail');
ok('a link to another site is used as typed', mkad_art_link('https://example.com/page?x=1', 'vail_daily', 'Marquee', 'Thing'), 'https://example.com/page?x=1');
ok('no link is no link', mkad_art_link('', 'vail_daily', 'Marquee', 'Thing'), '');
ok('two files with her own tags share one link', mkad_art_link('/search?utm_source=vdn&utm_medium=web&utm_campaign=marquee&utm_content=longlat', 'vail_daily', '970x250', 'A'),
   mkad_art_link('/search?utm_source=vdn&utm_medium=web&utm_campaign=marquee&utm_content=longlat', 'vail_daily', '320x50', 'A'));

echo "\nClicks follow the link's UTM tags (Nikki, 2026-12-04)\n";
$ccf = sys_get_temp_dir() . '/mh_ad_clicks_test_' . getmypid() . '.json';
putenv('MH_AD_CLICKS_CACHE=' . $ccf);
file_put_contents($ccf, json_encode(['ready' => true, 'fetched' => time(), 'rows' => [
    ['ad' => null, 'utm' => 'vdn|web|marquee|longlat', 'day' => '2026-12-01', 'clicks' => 2,  'visitors' => 2,  'leads' => 0],
    ['ad' => null, 'utm' => 'vdn|web|marquee|longlat', 'day' => '2026-12-02', 'clicks' => 41, 'visitors' => 40, 'leads' => 1],
    ['ad' => 32,   'utm' => 'adn|web|leaderboard|clarendon-12', 'day' => '2026-12-02', 'clicks' => 10, 'visitors' => 9, 'leads' => 0],
    ['ad' => 32,   'utm' => '|||', 'day' => '2026-12-02', 'clicks' => 1, 'visitors' => 1, 'leads' => 0],
    ['ad' => null, 'utm' => 'vdn|web|marquee|longlat', 'day' => '2027-01-06', 'clicks' => 7, 'visitors' => 7, 'leads' => 0],
]]));
$plain = 'https://monthaus.com/search?utm_source=vdn&utm_medium=web&utm_campaign=marquee&utm_content=longlat';
ok('a link is counted by its four tags', mk_ad_stats([$plain], '2026-12-01', '2026-12-31'), ['clicks' => 43, 'leads' => 1]);
ok('the same link with a file id on it counts the same clicks', mk_ad_stats([$plain . '&mh_ad=55'], '2026-12-01', '2026-12-31'), ['clicks' => 43, 'leads' => 1]);
ok('letter case does not matter', mk_ad_stats(['https://monthaus.com/search?utm_source=VDN&utm_medium=web&utm_campaign=Marquee&utm_content=LongLat'], '2026-12-01', '2026-12-31'), ['clicks' => 43, 'leads' => 1]);
ok('two files with the same link are counted once', mk_ad_stats([$plain . '&mh_ad=55', $plain . '&mh_ad=56', $plain], '2026-12-01', '2026-12-31'), ['clicks' => 43, 'leads' => 1]);
ok('only inside the days asked for', mk_ad_stats([$plain], '2026-12-02', '2026-12-02'), ['clicks' => 41, 'leads' => 1]);
ok('next month counts its own', mk_ad_stats([$plain], '2027-01-01', '2027-01-31'), ['clicks' => 7, 'leads' => 0]);
ok('other tags are another link', mk_ad_stats(['https://monthaus.com/search?utm_source=vdn&utm_medium=web&utm_campaign=marquee&utm_content=longlat-sat'], '2026-12-01', '2026-12-31'), ['clicks' => 0, 'leads' => 0]);
ok('the tags the paper runs find its clicks', mk_ad_stats(['https://monthaus.com/x?utm_source=adn&utm_medium=web&utm_campaign=leaderboard&utm_content=clarendon-12'], '2026-12-01', '2026-12-31'), ['clicks' => 10, 'leads' => 0]);
ok('a link that has an id also counts what came in with that id', mk_ad_stats(['https://monthaus.com/x?utm_source=adn&utm_medium=web&utm_campaign=728x90&utm_content=New&mh_ad=32'], '2026-12-01', '2026-12-31'), ['clicks' => 11, 'leads' => 0]);
ok('a link with no tags counts nothing', mk_ad_stats(['https://monthaus.com/search'], '2026-12-01', '2026-12-31'), null);
ok('a month total counts a shared link once', mk_ad_stats_sets([[[$plain . '&mh_ad=55'], '2026-12-01', '2026-12-31'], [[$plain], '2026-12-01', '2026-12-31']]), ['clicks' => 43, 'leads' => 1]);
ok('and adds links that differ', mk_ad_stats_sets([[[$plain], '2026-12-01', '2026-12-31'], [['https://monthaus.com/x?utm_source=adn&utm_medium=web&utm_campaign=leaderboard&utm_content=clarendon-12'], '2026-12-01', '2026-12-31']]), ['clicks' => 53, 'leads' => 1]);
ok('the tags to read', mk_ad_tags_text($plain . '&mh_ad=55'), 'vdn / web / marquee / longlat');
$oth = fn(array $l) => array_map(fn($o) => implode('/', $o['tags']) . ' ' . $o['clicks'], $l);
ok('other links: this paper\'s source, used by no ad, most clicks first', $oth(mk_ad_other_links([$plain . '&mh_ad=55'], ['adn'], '2026-12-01', '2026-12-31')), ['adn/web/leaderboard/clarendon-12 10']);
ok('other links: a link an ad uses is not listed', $oth(mk_ad_other_links([$plain], ['vdn', 'vaildaily'], '2026-12-01', '2026-12-31')), []);
ok('other links: nor one whose id an ad\'s link carries', $oth(mk_ad_other_links(['https://monthaus.com/x?utm_source=adn&utm_medium=web&utm_campaign=728x90&utm_content=New&mh_ad=32'], ['adn'], '2026-12-01', '2026-12-31')), []);
ok('other links: another source is left out', $oth(mk_ad_other_links([], ['vdn'], '2026-12-01', '2026-12-31')), ['vdn/web/marquee/longlat 43']);
ok('other links: only this month', $oth(mk_ad_other_links([], ['vdn'], '2027-01-01', '2027-01-31')), ['vdn/web/marquee/longlat 7']);
ok('other links: a click with no tags is never listed', $oth(mk_ad_other_links([], [''], '2026-12-01', '2026-12-31')), []);
ok('a link the Digital Ads tool made is still known by its id', [mk_ad_link_is_ours($plain . '&mh_ad=55'), mk_ad_link_is_ours($plain)], [true, false]);
@unlink($ccf);
putenv('MH_AD_CLICKS_CACHE');

echo "\nWhat a month ad costs (December 2026: five Wednesdays, four Saturdays)\n";
$sat = camp(['billing_mode' => 'per_unit', 'unit_rate' => '150.00', 'unit_weekday' => '6', 'end_date' => '2026-12-31', 'ym' => '2026-12', 'buy_id' => 1, 'paid_by' => 'mont_haus']);
$wed = array_merge($sat, ['unit_weekday' => '3']);
ok('Marquee Saturday is $600', mkad_slot_cost($sat, null)['amount'], 600.0);
ok('Marquee Wednesday is $750', mkad_slot_cost($wed, null)['amount'], 750.0);
ok('Mont Haus carries it', mkad_slot_cost($wed, null)['parts']['mh'], 750.0);
ok('two typed days is $300', mkad_slot_cost($sat, mrow('2026-12', ['units' => '2.00']))['amount'], 300.0);
$par = camp(['billing_mode' => 'monthly', 'budget' => '400.00', 'end_date' => '2026-12-31', 'ym' => '2026-12', 'buy_id' => 2]);
ok('a by-month ad with no amount is not set', mkad_slot_cost($par, null)['set'], false);
ok('and bills nothing, whatever its budget says', mkad_slot_cost($par, null)['amount'], 0.0);
ok('$400 typed is $400 to the agent', mkad_slot_cost($par, mrow('2026-12', ['amount' => '400.00']))['parts']['broker'], 400.0);
ok('0 typed is no charge, decided', mkad_slot_cost($par, mrow('2026-12', ['amount' => '0.00']))['zeroed'], true);
$spl = array_merge($par, ['paid_by' => 'split', 'paid_broker_amount' => '100.00', 'paid_mh_amount' => '200.00']);
ok('a split that does not add up is flagged', mkad_slot_cost($spl, mrow('2026-12', ['amount' => '400.00']))['split_off'], true);
ok('a split that adds up is not', mkad_slot_cost(array_merge($spl, ['paid_mh_amount' => '300.00']), mrow('2026-12', ['amount' => '400.00']))['split_off'], false);
ok('no who pays is undecided', mkad_slot_cost(array_merge($par, ['paid_by' => null]), mrow('2026-12', ['amount' => '400.00']))['parts']['unassigned'], 400.0);
$siblings = [['cost' => ['amount' => 960.0]], ['cost' => ['amount' => 400.0]]];
ok('$960 of $1,360 is 71%', round(mkad_share($siblings[0], $siblings) * 100), 71.0);
ok('$400 of $1,360 is 29%', round(mkad_share($siblings[1], $siblings) * 100), 29.0);
ok('$965 alone in a $1,360 position is 71%', round(mkad_share(['cost' => ['amount' => 965.0]], [['cost' => ['amount' => 965.0]]], 1360.0) * 100), 71.0);
ok('ads that go over the rate share what they add up to', round(mkad_share(['cost' => ['amount' => 1000.0]], [['cost' => ['amount' => 1000.0]], ['cost' => ['amount' => 1000.0]]], 1360.0) * 100), 50.0);
// Per week: the rate for a week times the weeks typed; no weeks typed bills nothing and says so.
$wk = ['billing_mode' => 'per_unit', 'unit_rate' => '500.00', 'unit_weekday' => null, 'unit_label' => 'week', 'budget' => null,
       'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'ym' => '2026-12', 'paid_by' => 'broker', 'paid_broker_amount' => null, 'paid_mh_amount' => null];
$cw = mkad_slot_cost($wk, ['units' => '4', 'amount' => null]);
ok('4 weeks at $500 is $2,000', $cw['amount'], 2000.0);
ok('all of it the agent\'s', $cw['parts']['broker'], 2000.0);
$cw0 = mkad_slot_cost($wk, null);
ok('no weeks typed bills nothing', $cw0['amount'], 0.0);
ok('and is flagged as not set', $cw0['set'], false);
ok('an ad per week reads as week', mkad_ad_terms($wk), 'week');
ok('an ad per day reads as day', mkad_ad_terms(['billing_mode' => 'per_unit', 'unit_label' => 'day']), 'day');
// The link builder's listings: each account's own, a team's being its members' too.
$lm = mkad_listings_map(
    [['market' => 'aspen', 'address' => '633 W Main Street', 'city' => 'Aspen', 'status' => 'Active', 'url' => 'https://monthaus.com/listing/24972/633-w-main-street-aspen-co', 'list_agent_mls_id' => 'A1', 'colist_agent_mls_id' => ''],
     ['market' => 'aspen', 'address' => '30 Smith Hill Way', 'city' => 'Woody Creek', 'status' => 'Active Under Contract', 'url' => 'https://monthaus.com/listing/5755/30-smith-hill-way-woody-creek-co', 'list_agent_mls_id' => 'B2', 'colist_agent_mls_id' => 'a1'],
     ['market' => 'vail', 'address' => '1 Vail Road', 'city' => '', 'status' => 'Pending', 'url' => 'https://monthaus.com/listing/9/1-vail-road', 'list_agent_mls_id' => 'A1', 'colist_agent_mls_id' => null],
     ['market' => 'aspen', 'address' => 'No page yet', 'city' => 'Aspen', 'status' => 'Active', 'url' => '', 'list_agent_mls_id' => 'A1', 'colist_agent_mls_id' => ''],
     ['market' => 'aspen', 'address' => 'Somebody else', 'city' => 'Aspen', 'status' => 'Active', 'url' => 'https://monthaus.com/listing/1/x', 'list_agent_mls_id' => 'Z9', 'colist_agent_mls_id' => '']],
    [['intake_id' => 6, 'market' => 'aspen', 'mls_agent_id' => 'A1'], ['intake_id' => 7, 'market' => 'aspen', 'mls_agent_id' => 'B2'], ['intake_id' => 7, 'market' => 'aspen', 'mls_agent_id' => '']],
    [8 => [7]]);
ok('listings: two have an owner and a page', count($lm['list']), 2);
ok('listings: the label is address, city (status)', $lm['list'][0][0], '633 W Main Street, Aspen (Active)');
ok('listings: Under Contract is said short', $lm['list'][1][0], '30 Smith Hill Way, Woody Creek (Under Contract)');
ok('listings: the agent has the listing and the co-listing', $lm['by'][6], [0, 1]);
ok('listings: the same id on another board is not theirs', in_array('https://monthaus.com/listing/9/1-vail-road', array_column($lm['list'], 1), true), false);
ok('listings: the other agent has one', $lm['by'][7], [1]);
ok('listings: the team has its member\'s', $lm['by'][8], [1]);
ok('listings: nothing to go on is nothing', mkad_listings_map([], [], []), ['list' => [], 'by' => []]);
// The tags the art's files share: what the link builder opens with when the art's link has none.
ok('one file: its tags', mkad_common_tags([['target_url' => 'https://monthaus.com/listing/1/x?utm_source=adn&utm_medium=web&utm_campaign=leaderboard&utm_content=clarendon-12&mh_ad=32']]),
   ['utm_source' => 'adn', 'utm_medium' => 'web', 'utm_campaign' => 'leaderboard', 'utm_content' => 'clarendon-12']);
ok('sizes differ: the campaign is left out', mkad_common_tags([['target_url' => 'https://monthaus.com/a?utm_source=vaildaily&utm_medium=web&utm_campaign=970x250&utm_content=SimbaRun&mh_ad=10'],
                                                              ['target_url' => 'https://monthaus.com/a?utm_source=vaildaily&utm_medium=web&utm_campaign=320x50&utm_content=SimbaRun&mh_ad=6'],
                                                              ['target_url' => '']]),
   ['utm_source' => 'vaildaily', 'utm_medium' => 'web', 'utm_content' => 'SimbaRun']);
ok('no linked file: no tags', mkad_common_tags([['target_url' => null], []]), []);
// How many of a position are bought ("x 2"), and what a new ad's Amount opens with.
ok('a position is one unless it says more', mkad_qty(buy()), 1);
ok('a position bought twice', mkad_qty(buy(['qty' => '2'])), 2);
ok('zero is still one', mkad_qty(buy(['qty' => 0])), 1);
ok('an empty position opens with its rate', mkad_left(buy(['rate' => '1360.00']), 0.0), 1360.0);
ok('a split opens with what is left', mkad_left(buy(['rate' => '1360.00']), 965.0), 395.0);
ok('a full position opens blank', mkad_left(buy(['rate' => '750.00']), 750.0), null);
ok('x 2: the first opens with one', mkad_left(buy(['rate' => '750.00', 'qty' => 2]), 0.0), 750.0);
ok('x 2: the second opens with one', mkad_left(buy(['rate' => '750.00', 'qty' => 2]), 750.0), 750.0);
ok('x 2: both taken opens blank', mkad_left(buy(['rate' => '750.00', 'qty' => 2]), 1500.0), null);
ok('x 2: a part left opens with the part', mkad_left(buy(['rate' => '750.00', 'qty' => 2]), 1100.0), 400.0);
ok('no rate opens blank', mkad_left(buy(['qty' => 2]), 0.0), null);
ok('a per-week position opens blank', mkad_left(buy(['sold_by' => 'week', 'rate' => '500.00']), 0.0), null);
ok('an ad by the month reads as month', mkad_ad_terms(['billing_mode' => 'monthly']), 'month');
$impact = ['id' => 4, 'name' => 'Impact', 'sold_by' => 'week', 'rate' => '500.00', 'weekdays' => null];
$old_m  = ['billing_mode' => 'monthly', 'ym' => '2026-12'];
ok('this month: the form asks for the position\'s new terms', mkad_form_terms($impact, $old_m, '2026-12')['sold_by'], 'week');
ok('a later month too', mkad_form_terms($impact, ['billing_mode' => 'monthly', 'ym' => '2027-01'], '2026-12')['sold_by'], 'week');
ok('a month already past keeps its own terms', mkad_form_terms($impact, ['billing_mode' => 'monthly', 'ym' => '2026-11'], '2026-12')['sold_by'], 'month');
ok('a new ad follows the position', mkad_form_terms($impact, null)['sold_by'], 'week');
ok('nothing given out has no share', mkad_share(['cost' => ['amount' => 0.0]], [['cost' => ['amount' => 0.0]]]), null);
ok('the Saturdays of December 2026, short', mkad_run_days($sat), ['12/5', '12/12', '12/19', '12/26']);

echo "\nMove here: December 2026's seven running ads\n";
$marquee = buy(['id' => 1, 'name' => 'Marquee', 'sold_by' => 'day', 'weekdays' => '3,6', 'rate' => '150.00']);
$impact  = buy(['id' => 4, 'platform' => 'aspen_daily', 'name' => 'Impact']);
$leader  = buy(['id' => 5, 'platform' => 'aspen_daily', 'name' => 'Leaderboard']);
$sticky  = buy(['id' => 6, 'platform' => 'aspen_daily', 'name' => 'Sticky Anchor']);

// 23: the company's Impact, a standing $2,000 from December 1 with no end and no month row.
$p = holds('Corporate Impact', camp(['id' => 23, 'intake_id' => 41, 'platform' => 'aspen_daily', 'billing_mode' => 'monthly_flat', 'budget' => '2000.00', 'paid_by' => 'mont_haus']), [], $impact, '2026-12');
ok('Corporate Impact: its own row becomes the month ad', $p['in_place'] ?? null, true);
ok('Corporate Impact: the $2,000 is written down for the month', $p['row']['amount'] ?? null, 2000.0);
ok('Corporate Impact: it ends with the month', $p['slot']['end_date'] ?? '', '2026-12-31');

// 17: Weber Boxer Group's Leaderboard, standing, no budget, December entered as $1,000.
$p = holds('WBG Leaderboard', camp(['id' => 17, 'intake_id' => 8, 'platform' => 'aspen_daily', 'billing_mode' => 'monthly_flat']),
           ['2026-12' => mrow('2026-12', ['amount' => '1000.00', 'note' => 'Replacing McSkimming'])], $leader, '2026-12');
ok('WBG Leaderboard: the note stays', $p['row']['note'] ?? '', 'Replacing McSkimming');

// 18: their part of the company's Impact, entered as $0, Mont Haus pays.
$p = holds('WBG Split Impact', camp(['id' => 18, 'intake_id' => 8, 'platform' => 'aspen_daily', 'billing_mode' => 'monthly_flat', 'paid_by' => 'mont_haus']),
           ['2026-12' => mrow('2026-12', ['amount' => '0.00', 'note' => 'Shared placement with MH Corporate'])], $impact, '2026-12');
ok('WBG Split Impact: $0 stays a decision, not a blank', $p['row']['amount'] ?? null, 0.0);

// 1 and 2: Jackson Horn's two Sticky Anchor ads, July 20 to December 31, a different amount each month.
$jh = ['2026-07' => mrow('2026-07', ['amount' => '266.13']), '2026-08' => mrow('2026-08', ['amount' => '750.00']), '2026-09' => mrow('2026-09', ['amount' => '750.00']),
       '2026-10' => mrow('2026-10', ['amount' => '750.00']), '2026-11' => mrow('2026-11', ['amount' => '750.00']), '2026-12' => mrow('2026-12', ['amount' => '750.00', 'note' => 'Full month'])];
$p = holds('Jackson Horn Sticky Anchor', camp(['id' => 1, 'intake_id' => 6, 'platform' => 'aspen_daily', 'budget' => '750.00', 'start_date' => '2026-07-20', 'end_date' => '2026-12-31']), $jh, $sticky, '2026-12');
ok('Jackson Horn Sticky Anchor: the old ad stays and ends November 30', [$p['in_place'] ?? null, $p['old_end'] ?? ''], [false, '2026-11-30']);
ok('Jackson Horn Sticky Anchor: December starts on the 1st', $p['slot']['start_date'] ?? '', '2026-12-01');

// 24 and 25: the company's Marquee, October 1 to December 31 at $150 a day.
$p = holds('Corporate Marquee Sat', camp(['id' => 24, 'intake_id' => 41, 'billing_mode' => 'per_unit', 'unit_rate' => '150.00', 'unit_weekday' => '6',
           'start_date' => '2026-10-01', 'end_date' => '2026-12-31', 'paid_by' => 'mont_haus']), [], $marquee, '2026-12');
ok('Corporate Marquee Sat: no day count is typed, the calendar counts', $p['row'] ?? null, null);
ok('Corporate Marquee Sat: the rate goes with it', $p['slot']['unit_rate'] ?? null, 150.0);
holds('Corporate Marquee Wed', camp(['id' => 25, 'intake_id' => 41, 'billing_mode' => 'per_unit', 'unit_rate' => '150.00', 'unit_weekday' => '3',
      'start_date' => '2026-10-01', 'end_date' => '2026-12-31', 'paid_by' => 'mont_haus']), [], $marquee, '2026-12');

echo "\nMove here: the harder shapes\n";
// A per-day ad whose month has a typed day count and its own rate (the company's August Marquee, two days at $125).
$p = holds('typed days at their own rate', camp(['id' => 26, 'billing_mode' => 'per_unit', 'unit_rate' => '150.00', 'start_date' => '2026-08-01', 'end_date' => '2026-08-31', 'paid_by' => null]),
           ['2026-08' => mrow('2026-08', ['units' => '2.00', 'unit_rate' => '125.00', 'paid_by' => 'mont_haus'])], $marquee, '2026-08');
ok('typed days: the two days are kept', $p['row']['units'] ?? null, 2.0);
ok('typed days: the month\'s rate becomes the ad\'s', $p['slot']['unit_rate'] ?? null, 125.0);
ok('typed days: the month\'s who pays becomes the ad\'s', $p['slot']['paid_by'] ?? null, 'mont_haus');
// A per-day ad that starts mid-month keeps its start, so the calendar still counts only its days.
$p = holds('starts on the 22nd', camp(['billing_mode' => 'per_unit', 'unit_rate' => '125.00', 'unit_weekday' => '6', 'start_date' => '2026-08-22', 'end_date' => '2026-08-31']), [], $marquee, '2026-08');
ok('starts on the 22nd: the start is kept', $p['slot']['start_date'] ?? '', '2026-08-22');
// A one-time ad wholly inside its month (RoS August 2026, $400).
$ros = buy(['id' => 2, 'name' => 'Run of Site']);
holds('a one-time ad in its month', camp(['billing_mode' => 'one_time', 'budget' => '400.00', 'start_date' => '2026-08-13', 'end_date' => '2026-08-31']), [], $ros, '2026-08');
// A split month.
holds('a month paid by both', camp(['budget' => '500.00', 'paid_by' => 'split', 'paid_broker_amount' => '300.00', 'paid_mh_amount' => '200.00', 'end_date' => '2026-12-31']),
      ['2026-12' => mrow('2026-12', ['amount' => '500.00'])], buy(), '2026-12');
// A by-month ad whose month nobody entered stays not set.
$p = holds('a month nobody entered', camp(['budget' => '750.00', 'start_date' => '2026-11-01', 'end_date' => '2026-12-31']), ['2026-11' => mrow('2026-11', ['amount' => '750.00'])], buy(), '2026-12');
ok('a month nobody entered: still not set, the budget is not billed', [array_key_exists('budget', $p['slot'] ?? []) ? $p['slot']['budget'] : 'missing', $p['row'] ?? null], [null, null]);

echo "\nMove here: what it refuses\n";
$why = fn(array $c, array $ov, array $b, string $ym) => mkad_move_plan($c, $ym, $ov, $b)['error'] ?? '';
ok('an ad already on a month', $why(camp(['buy_id' => 3, 'ym' => '2026-12']), [], buy(), '2026-12'), 'It is already on a month.');
ok('an ad shared the old way', $why(camp(['split_group' => 12]), [], buy(), '2026-12'), 'It is shared among agents the old way.');
ok('an ad with no dates', $why(camp(['start_date' => null]), [], buy(), '2026-12'), 'It has no dates.');
ok('an ad that ended in November', $why(camp(['start_date' => '2026-09-01', 'end_date' => '2026-11-30']), [], buy(), '2026-12'), 'It does not run in this month.');
ok('a position at another paper', $why(camp(), [], buy(['platform' => 'aspen_daily']), '2026-12'), 'That position is at another paper.');
ok('a by-month ad on a per-day position', $why(camp(), [], $marquee, '2026-12'), 'That position is sold per day and this ad is not.');
ok('a per-day ad on a by-month position', $why(camp(['billing_mode' => 'per_unit', 'unit_rate' => '150.00', 'unit_weekday' => '3']), [], buy(), '2026-12'), 'That position is sold per month and this ad is billed per day.');
ok('a one-time ad after its first month', $why(camp(['billing_mode' => 'one_time', 'budget' => '1000.00', 'start_date' => '2026-11-15', 'end_date' => '2027-03-15']), [], buy(), '2026-12'), 'It was billed once, in the month it started.');
ok('yearly dues', $why(camp(['billing_mode' => 'annual', 'budget' => '325.00']), [], buy(), '2026-12'), 'It is billed by the year.');
ok('an ad with a later month already entered', $why(camp(['start_date' => '2026-11-01', 'end_date' => '2027-01-31']), ['2027-01' => mrow('2027-01', ['amount' => '750.00'])], buy(), '2026-12'), 'It has amounts entered after this month.');
ok('a Wednesday ad in a month it never reaches', $why(camp(['billing_mode' => 'per_unit', 'unit_rate' => '150.00', 'unit_weekday' => '3', 'start_date' => '2026-12-31', 'end_date' => '2027-01-05']), [], $marquee, '2026-12'), 'It has no days in this month.');

echo "\nWhen a creative ran\n";
$slot = ['ym' => '2026-12', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'];
$a = ['run_from' => null, 'run_to' => '2026-12-14']; $b = ['run_from' => '2026-12-15', 'run_to' => null]; $whole = ['run_from' => null, 'run_to' => null];
ok('the first ran December 1 to 14', mkad_creative_window($a, $slot), ['2026-12-01', '2026-12-14']);
ok('its replacement ran 15 to 31', mkad_creative_window($b, $slot), ['2026-12-15', '2026-12-31']);
ok('in words', [mkad_window_words(mkad_creative_window($a, $slot)), mkad_window_words(mkad_creative_window($b, $slot))], ['Dec 1 to 14', 'Dec 15 to 31']);
ok('one day in words', mkad_window_words(['2026-12-09', '2026-12-09']), 'Dec 9');
ok('the replaced one is not running at the end of the month', mkad_creative_runs_on($a, $slot), false);
ok('the replacement is: it is the one copied forward', mkad_creative_runs_on($b, $slot), true);
ok('art with no dates runs the whole month', mkad_creative_runs_on($whole, $slot), true);
ok('on the 10th the first was running', mkad_creative_runs_on($a, $slot, '2026-12-10'), true);
ok('dates outside the month ad are nothing', mkad_creative_window(['run_from' => '2027-01-02', 'run_to' => null], $slot), null);
ok('an ad that starts on the 22nd clips its art', mkad_creative_window($whole, ['ym' => '2026-08', 'start_date' => '2026-08-22', 'end_date' => '2026-08-31']), ['2026-08-22', '2026-08-31']);

echo "\nNames\n";
ok('a per-day ad is named for its day', mkad_slot_name($marquee, '6'), 'Marquee Saturday');
ok('a by-month ad for its position', mkad_slot_name($ros, null), 'Run of Site');
ok('money without cents', mkad_money(1360.0), '$1,360');
ok('money with cents', mkad_money(266.13), '$266.13');

echo "\nSend to the paper\n";
if (!defined('SITE_URL')) define('SITE_URL', 'https://marketing.monthaus.com');
ok('two addresses, a comma between', mkad_emails('Ads@VailDaily.com, web@vaildaily.com'), [['ads@vaildaily.com', 'web@vaildaily.com'], '']);
ok('a semicolon, a line and a space do too', mkad_emails("a@x.com; b@x.com\nc@x.com d@x.com"), [['a@x.com', 'b@x.com', 'c@x.com', 'd@x.com'], '']);
ok('an address typed twice is once', mkad_emails('a@x.com, A@x.com'), [['a@x.com'], '']);
ok('an address in angle brackets', mkad_emails('<a@x.com>'), [['a@x.com'], '']);
ok('something that is not an address is named, and nothing is kept', mkad_emails('a@x.com, vaildaily'), [[], 'vaildaily']);
ok('nothing typed', mkad_emails('  '), [[], '']);
$m = mkad_sheet_email('Vail Daily', '2026-12', 'https://marketing.monthaus.com/ad_sheet.php?k=KEY&m=2026-12', gmmktime(21, 14, 0, 12, 3, 2026), 'Nikki Boxer');
ok('the subject', $m['subject'], 'Mont Haus digital ads updated');
ok('the time is Mountain time', str_contains($m['text'], 'Updated December 3, 2026 at 2:14 PM Mountain Time'), true);
ok('the paper and the month', str_contains($m['text'], 'Vail Daily, December 2026'), true);
ok('the button goes to the page', str_contains($m['html'], 'href="https://marketing.monthaus.com/ad_sheet.php?k=KEY&amp;m=2026-12"') && str_contains($m['html'], '>View the ads</a>'), true);
ok('the text version has the link', str_contains($m['text'], 'View the ads: https://marketing.monthaus.com/ad_sheet.php?k=KEY&m=2026-12'), true);
ok('no dollar amount and no em dash', !str_contains($m['html'], '$') && !str_contains($m['html'] . $m['text'], "\u{2014}"), true);
ok('summer is Mountain daylight time', str_contains(mkad_sheet_email('Vail Daily', '2027-07', 'u', gmmktime(18, 5, 0, 7, 1, 2027))['text'], 'Updated July 1, 2027 at 12:05 PM Mountain Time'), true);
ok('a stored UTC time in Mountain time', mkad_when_mt('2026-12-03 21:14:00'), 'Dec 3, 2:14 PM');
ok('no time is nothing', [mkad_when_mt(null), mkad_when_mt('')], ['', '']);

echo "\nWhich ads a send points at\n";
$ub = [5 => ['name' => 'Leaderboard'], 1 => ['name' => 'Marquee'], 6 => ['name' => 'Sticky Anchor']];
$us = [
    30 => ['buy_id' => 1, 'ym' => '2026-12', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'who' => 'Mont Haus Corporate', 'created_at' => '2026-12-02 17:00:00', 'creatives' => [
        ['id' => 7, 'name' => 'Marquee: Wed', 'run_from' => null, 'run_to' => '2026-12-14', 'updated_at' => '2026-12-02 17:14:06', 'assets' => []],
        ['id' => 11, 'name' => 'Marquee: Wed, new', 'run_from' => '2026-12-15', 'run_to' => null, 'updated_at' => '2026-12-03 10:00:00', 'assets' => [['uploaded_at' => '2026-12-04 02:00:00', 'image_uploaded_at' => null]]],
        ['id' => 12, 'name' => 'Outside the month', 'run_from' => '2027-01-05', 'run_to' => null, 'updated_at' => '2026-12-03 10:00:00', 'assets' => []],
    ]],
    17 => ['buy_id' => 5, 'ym' => '2026-12', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'who' => 'Weber Boxer Group', 'created_at' => '2026-12-02 17:00:00', 'creatives' => [
        ['id' => 0, 'name' => null, 'run_from' => null, 'run_to' => null, 'updated_at' => null, 'assets' => [['uploaded_at' => '2026-12-02 18:00:00', 'image_uploaded_at' => '2026-12-02 18:05:00']]],
    ]],
    27 => ['buy_id' => 6, 'ym' => '2026-12', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'who' => 'Jackson Horn', 'created_at' => '2026-12-03 09:00:00', 'creatives' => []],
    99 => ['buy_id' => 44, 'ym' => '2026-12', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'who' => 'Another paper', 'created_at' => '2026-12-03 09:00:00', 'creatives' => []],
];
$ui = mkad_update_items($ub, $us, '2026-12-20');
ok('in the order of the positions, art by art; art outside the month and another paper left out', array_map('strval', array_keys($ui)), ['s17', 'c7', 'c11', 's27']);
ok('named for the position; an art name is not shown', mkad_update_label($ui['c7']), 'Marquee');
ok('files with no art name are named for the position alone, never who', mkad_update_label($ui['s17']), 'Leaderboard');
ok('an ad with art to come too', [mkad_update_label($ui['s27']), $ui['s27']['state']], ['Sticky Anchor', 'none']);
ok('replaced art has ended, its replacement is running', [$ui['c7']['state'], $ui['c11']['state']], ['past', 'now']);
ok('art changed when its newest file arrived', $ui['c11']['changed'], '2026-12-04 02:00:00');
ok('nameless files by their upload', $ui['s17']['changed'], '2026-12-02 18:05:00');
ok('an ad with no art by when it was made', $ui['s27']['changed'], '2026-12-03 09:00:00');
ok('nothing sent yet: everything is ticked', array_map('strval', mkad_changed_since($ui, '')), ['s17', 'c7', 'c11', 's27']);
ok('after a send, only what changed since', array_map('strval', mkad_changed_since($ui, '2026-12-03 08:00:00')), ['c11', 's27']);
ok('nothing changed since the last send', mkad_changed_since($ui, '2026-12-04 03:00:00'), []);
$m = mkad_sheet_email('Vail Daily', '2026-12', 'https://x/ad_sheet.php?k=KEY&m=2026-12', gmmktime(21, 14, 0, 12, 3, 2026), 'Nikki Boxer', ['Marquee · Marquee: Wed', 'Leaderboard · Café <b>'], "Saturday's comes down after the 14th.\nThanks");
ok('the email lists what was ticked', str_contains($m['text'], "This update:\n- Marquee · Marquee: Wed\n- Leaderboard · Café <b>\n\nSaturday's comes down after the 14th.\nThanks\n\nView the ads: "), true);
ok('in the HTML too, escaped', str_contains($m['html'], '>This update</div><div>Marquee · Marquee: Wed</div><div>Leaderboard · Café &lt;b&gt;</div>') && str_contains($m['html'], "Saturday&#039;s comes down after the 14th.<br />\nThanks"), true);
ok('a note alone', str_contains(mkad_sheet_email('Vail Daily', '2026-12', 'u', 0, '', [], 'Hello')['text'], "Mountain Time\n\nHello\n\nView the ads: u"), true);
ok('neither: the email is as it was', str_contains(mkad_sheet_email('Vail Daily', '2026-12', 'u', 0)['html'], 'This update'), false);
echo "\nOriginal and 2x\n";
$fa = ['id' => 1, 'label' => '970x250', 'is_2x' => 0, 'image_orig_name' => 'a.jpg'];
$fb = ['id' => 2, 'label' => '320x50',  'is_2x' => 0, 'image_orig_name' => 'b.gif'];
$fc = ['id' => 3, 'label' => '970x250', 'is_2x' => 1, 'image_orig_name' => 'a_2x.jpg'];
$fd = ['id' => 4, 'label' => '320x50',  'is_2x' => 1, 'image_orig_name' => 'b_2x.gif'];
$fe = ['id' => 5, 'label' => null,      'is_2x' => 0, 'image_orig_name' => 'MH_LongLat_Vail-970x250_2x.jpg'];
$ff = ['id' => 6, 'label' => '300x250', 'is_2x' => 1, 'image_orig_name' => 'c_2x.jpg'];
$ids = fn(array $rows) => array_map(fn($r) => [$r['file']['id'] ?? null, $r['x2']['id'] ?? null], $rows);
ok('two sizes, each with its 2x: two rows', $ids(mkad_file_rows([$fa, $fb, $fc, $fd])), [[1, 3], [2, 4]]);
ok('whatever order they were added in', $ids(mkad_file_rows([$fd, $fc, $fb, $fa])), [[2, 4], [1, 3]]);
ok('a 2x with no original is a row alone', $ids(mkad_file_rows([$fa, $ff])), [[1, null], [null, 6]]);
ok('a file is never a 2x by its name', $ids(mkad_file_rows([$fe, $fc])), [[5, null], [null, 3]]);
ok('a second original of a size takes the second 2x', $ids(mkad_file_rows([$fa, ['id' => 7] + $fa, $fc, ['id' => 8] + $fc, ['id' => 9] + $fc])), [[1, 3], [7, 8], [null, 9]]);
ok('files with no 2x are as they were', $ids(mkad_file_rows([$fa, $fb, $fe])), [[1, null], [2, null], [5, null]]);
ok('a file is named for its size, the 2x says so', [mkad_file_label($fa), mkad_file_label($fc), mkad_file_label($fc, true)], ['970x250', '970x250 2x', '970x250']);
ok('with no size, by the name it was uploaded with', mkad_file_label($fe), 'MH_LongLat_Vail-970x250_2x.jpg');
ok('a row of mkad_posted_files() says which box it came from', array_column((function () { $_FILES = ['art2' => ['name' => ['970x250' => 'a.jpg'], 'tmp_name' => ['970x250' => '/tmp/x'], 'error' => ['970x250' => 0]]]; return mkad_posted_files('art2', true); })(), 'x2', 'size'), ['970x250' => true]);
echo "\nThe paper's page: names and sizes\n";
$pb = ['name' => 'Marquee', 'sold_by' => 'day'];
ok('the Ad name, as typed', mkad_paper_names($pb, ['name' => ' MH Corporate LongLat ', 'unit_weekday' => 3]), ['MH Corporate LongLat']);
ok('an automatic Ad name is still the ad name', mkad_paper_names($pb, ['name' => 'Marquee Wednesday', 'unit_weekday' => 3]), ['Marquee Wednesday']);
ok('no name: nothing', mkad_paper_names($pb, ['name' => '']), []);
ok('a send names the position and the ad', mkad_update_label(['position' => 'Marquee', 'who' => 'Mont Haus Corporate', 'name' => 'Marquee: Wed', 'names' => ['MH Corporate LongLat']]), 'Marquee · MH Corporate LongLat');
ok('an Ad name that only repeats the position is said once', mkad_update_label(['position' => 'Leaderboard', 'who' => 'x', 'name' => '', 'names' => ['leaderboard']]), 'Leaderboard');
ok('a typed size is tidied', [mkad_size_clean(' 970 x 250 '), mkad_size_clean('970X250'), mkad_size_clean('1920×400'), mkad_size_clean('Foreground')], ['970x250', '970x250', '1920x400', 'Foreground']);
ok('a file with no size is refused by name', mkad_unsized([['size' => '970x250', 'name' => 'a.jpg'], ['size' => '', 'name' => 'b.gif']]), 'Type the size of b.gif. Nothing was saved.');
ok('files that all have a size are let through', mkad_unsized([['size' => '970x250', 'name' => 'a.jpg']]), '');
ok('a Size + File row: the size typed beside the file, by its place in the form', (function () {
    $_POST = ['more_size' => ['', '1920 x 400', '']];
    $_FILES = ['more' => ['name' => ['', 'impact.jpg', 'loose.gif'], 'tmp_name' => ['', '/tmp/a', '/tmp/b'], 'error' => [UPLOAD_ERR_NO_FILE, 0, 0]]];
    return array_map(fn($u) => [$u['size'], $u['name']], mkad_posted_sized('more', 'more_size'));
})(), [['1920x400', 'impact.jpg'], ['', 'loose.gif']]);
$two = ['970x250', '320x50'];
ok('a size, and its 2x', [mkad_size_text($fa, $two), mkad_size_text($fc, $two)], ['970x250', '970x250 @ 2x']);
ok('a file with no size, in a position with two: the name it was uploaded with', mkad_size_text($fe, $two, true), 'MH_LongLat_Vail-970x250_2x.jpg');
ok('a position with one size: that size, whatever the file was called', mkad_size_text(['label' => '30 Smith Hill', 'image_orig_name' => 'a.gif'], ['728x90'], true), '728x90');
ok('but not when the art has several files', mkad_size_text(['label' => '30 Smith Hill', 'image_orig_name' => 'a.gif'], ['728x90'], false), '30 Smith Hill');
ok('a position with no sizes: the label as typed', mkad_size_text(['label' => 'Foreground'], [], true), 'Foreground');
ok('no label, no sizes: the file name', mkad_size_text(['label' => null, 'image_orig_name' => 'x_1920x400.jpg'], [], true), 'x_1920x400.jpg');
// A size she typed is never printed as another one (2026-12-10: a mobile 800x250 on the Impact read "1920x400" on the paper's page).
ok('a typed size that is not the position\'s: shown as typed', mkad_size_text(['label' => '800x250', 'image_orig_name' => 'm.jpg'], ['1920x400'], true), '800x250');
ok('and its 2x', mkad_size_text(['label' => '800x250', 'is_2x' => 1], ['1920x400'], true), '800x250 @ 2x');

// Files with no art record on an ad with ONE piece of art are sizes of that art (2026-12-10).
$one = [3 => ['id' => 3, 'link' => 'https://monthaus.com/search?utm_source=adn', 'assets' => [['id' => 73, 'label' => '1920x400']]],
        0 => ['id' => 0, 'link' => null, 'assets' => [['id' => 85, 'label' => '800x250'], ['id' => 60, 'label' => '300x250']]]];
$fold = mkad_fold_loose($one);
ok('one piece of art and loose files: one piece of art', array_keys($fold), [3]);
ok('holding every file, oldest first', array_column($fold[3]['assets'], 'id'), [60, 73, 85]);
ok('with its own link', $fold[3]['link'], 'https://monthaus.com/search?utm_source=adn');
$two = $one + [4 => ['id' => 4, 'link' => null, 'assets' => []]];
ok('two pieces of art: a loose file is not given to either', array_keys(mkad_fold_loose($two)), [3, 0, 4]);
ok('no loose files: nothing changes', mkad_fold_loose([3 => $one[3]]), [3 => $one[3]]);
ok('only loose files: they stay one nameless piece of art', array_keys(mkad_fold_loose([0 => $one[0]])), [0]);

echo "\nThe art form's file grid\n";
$gr = fn(array $rows) => array_map(fn($r) => [$r['label'], $r['asset']['id'] ?? null], $rows);
ok('every size and its 2x, with the file on hand or none', $gr(mkad_art_grid(['970x250', '320x50'], true, [$fa, $fc])), [['970x250', 1], ['970x250 2x', 3], ['320x50', null], ['320x50 2x', null]]);
ok('a position that does not want 2x has no 2x rows', $gr(mkad_art_grid(['728x90'], false, [])), [['728x90', null]]);
ok('but a 2x file already there is still shown', $gr(mkad_art_grid(['970x250'], false, [$fc])), [['970x250', null], ['970x250 2x', 3]]);
ok('a file with no size comes after the sizes and says so', $gr(mkad_art_grid(['970x250'], false, [$fe, $fa])), [['970x250', 1], ['No size', 5]]);
$ge = fn(array $rows) => array_map(fn($g) => [$g['asset'] ? (int)$g['asset']['id'] : null, !empty($g['edit']), $g['value'] ?? null], $rows);
ok('a size of the position is not a box; any other file\'s size is, opening with what it has', $ge(mkad_art_grid(['970x250'], false, [['id' => 1, 'label' => '970x250', 'is_2x' => 0], ['id' => 8, 'label' => '970 Powder Impact New', 'is_2x' => 0], ['id' => 9, 'label' => null, 'is_2x' => 0], ['id' => 10, 'label' => 'Ad file', 'is_2x' => 0]])),
   [[1, false, null], [8, true, '970 Powder Impact New'], [9, true, ''], [10, true, '']]);
ok('a position with no sizes: every file\'s size is a box', $ge(mkad_art_grid([], false, [['id' => 33, 'label' => '970 Powder Impact New', 'is_2x' => 0]])), [[33, true, '970 Powder Impact New']]);
ok('a file of another size comes after them by that size', $gr(mkad_art_grid(['970x250'], false, [['id' => 8, 'label' => '300x250', 'is_2x' => 0]])), [['970x250', null], ['300x250', 8]]);
ok('two files of one size are two rows', $gr(mkad_art_grid(['970x250'], false, [$fa, ['id' => 7] + $fa])), [['970x250', 1], ['970x250', 7]]);
ok('no sizes on the position: only the files there', $gr(mkad_art_grid([], false, [['id' => 9, 'label' => 'Foreground', 'is_2x' => 0]])), [['Foreground', 9]]);
ok('a file posted to replace another is keyed by the file it replaces', (function () {
    $_FILES = ['swap' => ['name' => [55 => 'new.jpg', 56 => ''], 'tmp_name' => [55 => '/tmp/n', 56 => ''], 'error' => [55 => 0, 56 => UPLOAD_ERR_NO_FILE]]];
    return array_map(fn($u) => $u['name'], mkad_posted_swaps());
})(), [55 => 'new.jpg']);

echo "\nOne ad shared among agents\n";
ok('an ad that holds its own art has no lead', mkad_lead_id(['id' => 27, 'buy_id' => 6, 'split_group' => null]), 0);
ok('the ad that holds a shared ad\'s art is its own lead', mkad_lead_id(['id' => 27, 'buy_id' => 6, 'split_group' => 27]), 0);
ok('another agent\'s part points at it', mkad_lead_id(['id' => 38, 'buy_id' => 6, 'split_group' => 27]), 27);
ok('an ad shared the old way (not a month ad) is left alone', mkad_lead_id(['id' => 38, 'buy_id' => null, 'split_group' => 27]), 0);
$sh = [27 => ['lead_id' => 0, 'cost' => ['amount' => 375.0]], 38 => ['lead_id' => 27, 'cost' => ['amount' => 250.0]],
       39 => ['lead_id' => 27, 'cost' => ['amount' => 125.0]], 28 => ['lead_id' => 0, 'cost' => ['amount' => 750.0]]];
ok('the paper sees a shared ad once, at the whole ad\'s dollars', array_map(fn($x) => $x['cost']['amount'], mkad_fold_shared($sh)), [27 => 750.0, 28 => 750.0]);
ok('a part whose lead is not among them stays', array_keys(mkad_fold_shared([38 => ['lead_id' => 27, 'cost' => null]])), [38]);

echo "\n── Paid directly by agent, on an ad (2026-12-08) ──\n";
$pd  = camp(['billing_mode' => 'monthly', 'buy_id' => 9, 'ym' => '2026-12', 'paid_by' => 'broker', 'paid_direct' => '1']);
$pdc = mkad_slot_cost($pd, mrow('2026-12', ['amount' => '750.00']));
ok('the ad still costs $750', $pdc['amount'], 750.0);
ok('nothing is billed to the agent', $pdc['parts']['broker'], 0.0);
ok('the $750 is paid directly', $pdc['parts']['direct'], 750.0);
$pds = mkad_slot_cost(camp(['billing_mode' => 'monthly', 'buy_id' => 9, 'ym' => '2026-12', 'paid_by' => 'split', 'paid_broker_amount' => '500.00', 'paid_mh_amount' => '250.00', 'paid_direct' => '1']), mrow('2026-12', ['amount' => '750.00']));
ok('a split: the agent\'s $500 is paid directly', $pds['parts']['direct'], 500.0);
ok('…Mont Haus still carries its $250', $pds['parts']['mh'], 250.0);
ok('…nothing billed to the agent', $pds['parts']['broker'], 0.0);
ok('…and the split still adds up', $pds['split_off'], false);
$pdm = mkad_slot_cost(camp(['billing_mode' => 'monthly', 'buy_id' => 9, 'ym' => '2026-12', 'paid_by' => 'mont_haus', 'paid_direct' => '1']), mrow('2026-12', ['amount' => '750.00']));
ok('Mont Haus pays: a stray tick moves nothing', [$pdm['parts']['mh'], $pdm['parts']['direct']], [750.0, 0.0]);
ok('not ticked: billed to the agent as before', mkad_slot_cost(camp(['billing_mode' => 'monthly', 'buy_id' => 9, 'ym' => '2026-12']), mrow('2026-12', ['amount' => '750.00']))['parts'], ['broker' => 750.0, 'mh' => 0.0, 'unassigned' => 0.0, 'direct' => 0.0]);
ok('an ad with no who pays stays unassigned', mk_fin_direct(mk_fin_split(null, 300.0, null, null), true)['unassigned'], 300.0);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
