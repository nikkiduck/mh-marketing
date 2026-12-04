<?php
/**
 * inc/ad_clicks.php — an ad's tagged link, and the clicks and leads the
 * website counted for it (Nikki, 2026-11-29: "I'd love to see how these ads
 * are really performing").
 *
 * The link. An ad's Target URL carries four UTM tags: source = the outlet
 * (vaildaily, adn, or the short word she types: vdn), medium = web,
 * campaign = the position or the size, content = the property or the ad.
 * A link the Digital Ads tool made (ad_place.php) also carries `mh_ad` = the
 * file's id (marketing_campaign_assets.id).
 *
 * The counts. monthaus.com records every landing that carries the tags
 * (site webroot/_ads.php) and ties a lead to the click it came by; its
 * api/ad_clicks.php (Bearer AGENT_SYNC_TOKEN, beside boards.php) gives one
 * row per link per day, each with its four tags and its `mh_ad` when it had
 * one. **Clicks belong to the link's four tags** (Nikki, 2026-12-04: "why
 * are the clicks tied to the art file? We don't want that. They should be
 * tied to the target url with UTMs so I can see the content tag"): a click
 * counts for a link when its four tags are the link's, letter case aside,
 * whatever file the link sits on and whether or not it carried an id. A link
 * that has an `mh_ad` also counts the clicks that came in with that id (one
 * the Digital Ads tool retagged, or a click that lost its tags on the way).
 * Never by a name or a file. mk_ad_stats() sums a link's days inside a
 * placement's run, so RoS August and RoS September, which share a link, each
 * show their own month. Two ads with the same link in the same days each
 * show its clicks: the tags are what tells links apart.
 *
 * Cache: CREATIVES_DIR/ads/ad_clicks.json (a page writes it, and Apache
 * cannot write /var/log/mh-marketing, where the cron-made caches are),
 * (the feed's rows, each with its tags) refreshed when it is older than fifteen minutes; the old copy is used when
 * the site does not answer. No database: agent.php includes it for the
 * Advertising tab.
 */

const AD_CLICKS_MAX_AGE = 900;

/** Where the counts are kept between fetches; MH_AD_CLICKS_CACHE moves it (the tests). */
function mk_ad_clicks_cache_file(): string {
    if (($f = (string)getenv('MH_AD_CLICKS_CACHE')) !== '') return $f;
    $dir = defined('CREATIVES_DIR') ? rtrim(CREATIVES_DIR, '/') . '/ads' : sys_get_temp_dir();
    if (!is_dir($dir)) @mkdir($dir, 02775, true);
    return $dir . '/ad_clicks.json';
}

/** The outlet as the link's utm_source: the words her links already use, else the outlet's key without its underscores. */
function mk_ad_source(string $platform): string {
    $known = ['vail_daily' => 'vaildaily', 'aspen_daily' => 'adn', 'aspen_times' => 'aspentimes'];
    return $known[$platform] ?? preg_replace('/[^a-z0-9]+/', '', strtolower($platform));
}

/** A listing's address as the link's utm_content: "1100-N-Frontage-Rd-W-1513". */
function mk_ad_content(string $address): string {
    return substr(trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', $address), '-'), 0, 100);
}

/** $base with the four tags and the creative's id on it. Tags $base already has are replaced. */
function mk_ad_tagged_url(string $base, string $platform, string $size, string $content, int $asset_id): string {
    $p = parse_url($base);
    if (!is_array($p) || empty($p['host'])) return $base;
    $q = [];
    parse_str((string)($p['query'] ?? ''), $q);
    foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'mh_ad'] as $k) unset($q[$k]);
    $q += ['utm_source' => mk_ad_source($platform), 'utm_medium' => 'web', 'utm_campaign' => $size, 'utm_content' => $content];
    if ($asset_id > 0) $q['mh_ad'] = $asset_id;
    return ($p['scheme'] ?? 'https') . '://' . $p['host'] . ($p['path'] ?? '/') . '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
}

/**
 * $url with these tags changed ([utm_campaign => 'leaderboard', …]); every
 * other part of the link, `mh_ad` included, stays as it is and in its place.
 */
function mk_ad_retag(string $url, array $tags): string {
    $p = parse_url($url);
    if (!is_array($p) || empty($p['host'])) return $url;
    $q = [];
    parse_str((string)($p['query'] ?? ''), $q);
    foreach ($tags as $k => $v) {
        if (!in_array($k, ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'], true) || trim((string)$v) === '') continue;
        $q[$k] = mb_substr(trim((string)$v), 0, 100);
    }
    return ($p['scheme'] ?? 'https') . '://' . $p['host'] . ($p['path'] ?? '/') . ($q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '')
         . (isset($p['fragment']) ? '#' . $p['fragment'] : '');
}

/** True for a link the Digital Ads tool made: it carries the file's id. */
function mk_ad_link_is_ours(?string $url): bool {
    return mk_ad_link_id($url) > 0;
}

/** A link's four tags as typed: ['utm_source' => 'vdn', 'utm_medium' => 'web', 'utm_campaign' => 'marquee', 'utm_content' => 'longlat']; '' for one it has not. */
function mk_ad_link_tags(?string $url): array {
    $q = [];
    parse_str((string)parse_url((string)$url, PHP_URL_QUERY), $q);
    $t = [];
    foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'] as $k) $t[$k] = is_string($q[$k] ?? null) ? mb_substr(trim($q[$k]), 0, 100) : '';
    return $t;
}

/** A link's `mh_ad`, or 0. */
function mk_ad_link_id(?string $url): int {
    $q = [];
    parse_str((string)parse_url((string)$url, PHP_URL_QUERY), $q);
    return isset($q['mh_ad']) && is_string($q['mh_ad']) && preg_match('/^[1-9][0-9]{0,8}$/', $q['mh_ad']) ? (int)$q['mh_ad'] : 0;
}

/** Four tags as the counts are filed: "vdn|web|marquee|longlat", lower case. */
function mk_ad_tags_key(array $t): string {
    return mb_strtolower(implode('|', [(string)($t['utm_source'] ?? ''), (string)($t['utm_medium'] ?? ''), (string)($t['utm_campaign'] ?? ''), (string)($t['utm_content'] ?? '')]));
}

/**
 * What a link's clicks are counted under: "utm:source|medium|campaign|content"
 * (its tags, which is what tells one link from another), or "ad:123" for a
 * link with an id and no tags; '' for a link with neither.
 */
function mk_ad_link_key(?string $url): string {
    $t = mk_ad_link_tags($url);
    if ($t['utm_source'] !== '') return 'utm:' . mk_ad_tags_key($t);
    return ($id = mk_ad_link_id($url)) > 0 ? 'ad:' . $id : '';
}
/** The site's api/ad_clicks.php: AD_CLICKS_URL, else beside boards.php. */
function mk_ad_clicks_url(): string {
    if (defined('AD_CLICKS_URL') && AD_CLICKS_URL !== '') return AD_CLICKS_URL;
    foreach (['SITE_BOARDS_URL', 'SITE_AGENT_SYNC_URL'] as $c) {
        if (defined($c) && constant($c) !== '') return preg_replace('~/[^/]*$~', '/ad_clicks.php', (string)constant($c));
    }
    return '';
}

/**
 * The counts: ['ready' => bool, 'fetched' => unix time, 'rows' => [['ad' =>
 * id or null, 'utm' => "source|medium|campaign|content" in lower case, 'day',
 * 'tags' => the four as the visitor's link had them, 'clicks', 'visitors',
 * 'leads'], …]], or null when there is no copy at all.
 * `ready` is false until the site's table exists.
 */
function mk_ad_clicks(): ?array {
    static $memo = false;
    if ($memo !== false) return $memo;
    $file = mk_ad_clicks_cache_file();
    $read = function () use ($file): ?array {
        $d = json_decode((string)@file_get_contents($file), true);
        return is_array($d) && is_array($d['rows'] ?? null) ? $d : null;   // a copy from before 2026-12-04 has no rows: fetched again
    };
    $have = $read();
    if ($have && time() - (int)($have['fetched'] ?? 0) < AD_CLICKS_MAX_AGE) return $memo = $have;

    $url = mk_ad_clicks_url();
    if ($url === '' || !defined('AGENT_SYNC_TOKEN') || !function_exists('curl_init')) return $memo = $have;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . AGENT_SYNC_TOKEN, 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 6,      // the page waits for this: short, and the old copy serves when it is missed
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $d = $code === 200 ? json_decode($body, true) : null;
    if (!is_array($d) || !is_array($d['rows'] ?? null)) {
        error_log("ad clicks: {$url} answered HTTP {$code}; the last copy is used");
        return $memo = $have;
    }
    $rows = [];
    foreach ($d['rows'] as $r) {
        if (!is_array($r) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($r['day'] ?? ''))) continue;
        $rows[] = ['ad' => ($r['ad_id'] ?? null) !== null ? (int)$r['ad_id'] : null, 'utm' => mk_ad_tags_key($r), 'day' => (string)$r['day'],
                   'tags' => [(string)($r['utm_source'] ?? ''), (string)($r['utm_medium'] ?? ''), (string)($r['utm_campaign'] ?? ''), (string)($r['utm_content'] ?? '')],
                   'clicks' => max(0, (int)($r['clicks'] ?? 0)), 'visitors' => max(0, (int)($r['visitors'] ?? 0)), 'leads' => max(0, (int)($r['leads'] ?? 0))];
    }
    $out = ['ready' => !empty($d['ready']), 'fetched' => time(), 'rows' => $rows];
    $tmp = $file . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, json_encode($out)) === false || !@rename($tmp, $file)) @unlink($tmp);
    else @chmod($file, 0664);
    return $memo = $out;
}

/**
 * What the site counted for these links between two dates (Y-m-d, either may
 * be null: no start = from the first click, no end = to today):
 * ['clicks', 'leads'], or null when none of the links carries tags or there
 * are no counts to read. A click is counted once however many of the links
 * it matches.
 */
function mk_ad_stats(array $urls, ?string $from = null, ?string $to = null): ?array {
    return mk_ad_stats_sets([[$urls, $from, $to]]);
}

/**
 * The same for several sets of links, each with its own dates ([[urls, from,
 * to], …]): a click that fits more than one set is counted once. This is a
 * month's total, where two ads may share one link.
 */
function mk_ad_stats_sets(array $sets): ?array {
    $want = [];
    foreach ($sets as $set) {
        $utm = []; $ads = [];
        foreach ((array)($set[0] ?? []) as $u) {
            $t = mk_ad_link_tags((string)$u);
            if ($t['utm_source'] !== '') $utm[mk_ad_tags_key($t)] = true;
            if (($id = mk_ad_link_id((string)$u)) > 0) $ads[$id] = true;
        }
        if (!$utm && !$ads) continue;
        $want[] = [$utm, $ads, !empty($set[1]) ? substr((string)$set[1], 0, 10) : null, !empty($set[2]) ? substr((string)$set[2], 0, 10) : null];
    }
    $feed = $want ? mk_ad_clicks() : null;
    if (!$feed || empty($feed['ready'])) return null;
    $n = ['clicks' => 0, 'leads' => 0];
    foreach ($feed['rows'] as $r) {
        foreach ($want as [$utm, $ads, $from, $to]) {
            if (($from !== null && $r['day'] < $from) || ($to !== null && $r['day'] > $to)) continue;
            if (!isset($utm[$r['utm']]) && !($r['ad'] !== null && isset($ads[(int)$r['ad']]))) continue;
            $n['clicks'] += (int)$r['clicks'];
            $n['leads']  += (int)$r['leads'];
            break;
        }
    }
    return $n;
}

/**
 * Tagged links that got clicks between two dates and that none of $urls
 * uses: what a paper is running that no ad on the page has (an old ad's
 * link, or tags typed one way on the page and another at the paper). Only
 * links whose source is one of $sources (a paper's own, "vdn", "adn"), so a
 * link in an Instagram bio is not listed with the newspapers. A link is used
 * when one of $urls has its four tags, or its id. [['tags' => ['utm_source'
 * => …, …], 'clicks', 'leads'], …], most clicks first; [] when there are no
 * counts to read.
 */
function mk_ad_other_links(array $urls, array $sources, ?string $from = null, ?string $to = null): array {
    $src = [];
    foreach ($sources as $s) if (($s = mb_strtolower(trim((string)$s))) !== '') $src[$s] = true;
    $feed = $src ? mk_ad_clicks() : null;
    if (!$feed || empty($feed['ready'])) return [];
    $utm = []; $ads = [];
    foreach ($urls as $u) {
        $t = mk_ad_link_tags((string)$u);
        if ($t['utm_source'] !== '') $utm[mk_ad_tags_key($t)] = true;
        if (($id = mk_ad_link_id((string)$u)) > 0) $ads[$id] = true;
    }
    $from = $from ? substr($from, 0, 10) : null;
    $to   = $to   ? substr($to, 0, 10)   : null;
    $out = [];
    foreach ($feed['rows'] as $r) {
        if (($from !== null && $r['day'] < $from) || ($to !== null && $r['day'] > $to)) continue;
        if (isset($utm[$r['utm']]) || ($r['ad'] !== null && isset($ads[(int)$r['ad']]))) continue;
        $t = is_array($r['tags'] ?? null) && count($r['tags']) === 4 ? array_values($r['tags']) : array_pad(explode('|', (string)$r['utm'], 4), 4, '');
        if (!isset($src[mb_strtolower(trim((string)$t[0]))])) continue;
        $o = &$out[$r['utm']];
        $o ??= ['tags' => ['utm_source' => (string)$t[0], 'utm_medium' => (string)$t[1], 'utm_campaign' => (string)$t[2], 'utm_content' => (string)$t[3]], 'clicks' => 0, 'leads' => 0];
        $o['clicks'] += (int)$r['clicks'];
        $o['leads']  += (int)$r['leads'];
        unset($o);
    }
    $out = array_values(array_filter($out, fn($o) => $o['clicks'] > 0 || $o['leads'] > 0));
    usort($out, fn($a, $b) => [$b['clicks'], mk_ad_tags_key($a['tags'])] <=> [$a['clicks'], mk_ad_tags_key($b['tags'])]);
    return $out;
}

/** A link's tags to read: "vdn / web / marquee / longlat" (a tag it has not is left out); '' for a link with none. */
function mk_ad_tags_text(?string $url): string {
    return implode(' / ', array_filter(mk_ad_link_tags($url), 'strlen'));
}

/** "42 clicks · 1 lead". */
function mk_ad_stats_text(array $n): string {
    return number_format($n['clicks']) . ' click' . ($n['clicks'] === 1 ? '' : 's') . ' · ' . number_format($n['leads']) . ' lead' . ($n['leads'] === 1 ? '' : 's');
}

/** The outlets the Digital Ads tool places an ad with: keys and names as agent.php's $platform_labels has them. */
function mk_ad_outlets(): array {
    return ['vail_daily' => 'Vail Daily', 'aspen_daily' => 'Aspen Daily News', 'aspen_times' => 'Aspen Times'];
}
