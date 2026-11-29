<?php
/**
 * inc/ad_clicks.php — an ad's tagged link, and the clicks and leads the
 * website counted for it (Nikki, 2026-11-29: "I'd love to see how these ads
 * are really performing").
 *
 * The link. A creative's Target URL carries four UTM tags and, when the
 * Digital Ads tool made it (ad_place.php), `mh_ad` = the creative's own id
 * (marketing_campaign_assets.id). Her tags as they already ran in the papers
 * are kept: source = the outlet (vaildaily, adn), medium = web, campaign =
 * the ad size, content = the property.
 *
 * The counts. monthaus.com records every landing that carries the tags
 * (site webroot/_ads.php) and ties a lead to the click it came by; its
 * api/ad_clicks.php (Bearer AGENT_SYNC_TOKEN, beside boards.php) gives one
 * row per link per day. A link is matched BY RECORD: by `mh_ad` when it has
 * one, else by its four tags exactly. Never by a name or a file.
 * mk_ad_stats() sums a link's days inside a placement's run, so RoS August
 * and RoS September, which share a link, each show their own month.
 *
 * Cache: CREATIVES_DIR/ads/ad_clicks.json (a page writes it, and Apache
 * cannot write /var/log/mh-marketing, where the cron-made caches are),
 * refreshed when it is older than fifteen minutes; the old copy is used when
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

/** True for a link the Digital Ads tool made: it carries the creative's id. */
function mk_ad_link_is_ours(?string $url): bool {
    return str_starts_with(mk_ad_link_key($url), 'ad:');
}

/** How the site files a link's clicks: "ad:123", or "utm:source|medium|campaign|content"; '' for a link with no tags. */
function mk_ad_link_key(?string $url): string {
    $q = [];
    parse_str((string)parse_url((string)$url, PHP_URL_QUERY), $q);
    if (isset($q['mh_ad']) && is_string($q['mh_ad']) && preg_match('/^[1-9][0-9]{0,8}$/', $q['mh_ad'])) return 'ad:' . (int)$q['mh_ad'];
    $t = [];
    foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'] as $k) $t[] = is_string($q[$k] ?? null) ? mb_substr(trim($q[$k]), 0, 100) : '';
    return $t[0] === '' ? '' : 'utm:' . mb_strtolower(implode('|', $t));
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
 * The counts: ['ready' => bool, 'fetched' => unix time, 'links' => [key =>
 * [day => ['clicks', 'visitors', 'leads']]]], or null when there is no copy
 * at all. `ready` is false until the site's table exists.
 */
function mk_ad_clicks(): ?array {
    static $memo = false;
    if ($memo !== false) return $memo;
    $file = mk_ad_clicks_cache_file();
    $read = function () use ($file): ?array {
        $d = json_decode((string)@file_get_contents($file), true);
        return is_array($d) && is_array($d['links'] ?? null) ? $d : null;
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
    $links = [];
    foreach ($d['rows'] as $r) {
        if (!is_array($r) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($r['day'] ?? ''))) continue;
        $key = ($r['ad_id'] ?? null) !== null
             ? 'ad:' . (int)$r['ad_id']
             : 'utm:' . mb_strtolower(implode('|', [(string)($r['utm_source'] ?? ''), (string)($r['utm_medium'] ?? ''), (string)($r['utm_campaign'] ?? ''), (string)($r['utm_content'] ?? '')]));
        $day = &$links[$key][(string)$r['day']];
        $day ??= ['clicks' => 0, 'visitors' => 0, 'leads' => 0];
        foreach (['clicks', 'visitors', 'leads'] as $f) $day[$f] += max(0, (int)($r[$f] ?? 0));
        unset($day);
    }
    $out = ['ready' => !empty($d['ready']), 'fetched' => time(), 'links' => $links];
    $tmp = $file . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, json_encode($out)) === false || !@rename($tmp, $file)) @unlink($tmp);
    else @chmod($file, 0664);
    return $memo = $out;
}

/**
 * What the site counted for these links between two dates (Y-m-d, either may
 * be null: no start = from the first click, no end = to today):
 * ['clicks', 'leads'], or null when none of the links carries tags or there
 * are no counts to read. A link named twice is counted once.
 */
function mk_ad_stats(array $urls, ?string $from = null, ?string $to = null): ?array {
    $keys = array_values(array_unique(array_filter(array_map('mk_ad_link_key', $urls), fn($k) => $k !== '')));
    $feed = $keys ? mk_ad_clicks() : null;
    if (!$feed || empty($feed['ready'])) return null;
    $from = $from ? substr($from, 0, 10) : null;
    $to   = $to   ? substr($to, 0, 10)   : null;
    $n = ['clicks' => 0, 'leads' => 0];
    foreach ($keys as $k) {
        foreach ($feed['links'][$k] ?? [] as $day => $c) {
            if (($from !== null && $day < $from) || ($to !== null && $day > $to)) continue;
            $n['clicks'] += (int)$c['clicks'];
            $n['leads']  += (int)$c['leads'];
        }
    }
    return $n;
}

/** "42 clicks · 1 lead". */
function mk_ad_stats_text(array $n): string {
    return number_format($n['clicks']) . ' click' . ($n['clicks'] === 1 ? '' : 's') . ' · ' . number_format($n['leads']) . ' lead' . ($n['leads'] === 1 ? '' : 's');
}

/** The outlets the Digital Ads tool places an ad with: keys and names as agent.php's $platform_labels has them. */
function mk_ad_outlets(): array {
    return ['vail_daily' => 'Vail Daily', 'aspen_daily' => 'Aspen Daily News', 'aspen_times' => 'Aspen Times'];
}
