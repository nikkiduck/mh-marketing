<?php
/**
 * inc/client_hotsheets.php: Client Hot Sheets on the agent portal (2026-12-10).
 *
 * An agent saves a listings filter ("Condos in the Aspen Core under $12M")
 * and shares its page, monthaus.com/hot-sheets/{code}. The WEBSITE stores the
 * sheet, runs it against every board's listings, draws the page and counts
 * the visits; this portal is only the form. Everything here goes through the
 * site's api/hot_sheets.php with AGENT_SYNC_TOKEN (the site's
 * docs/HANDOFF-client-hot-sheets.md). No table on this side.
 *
 * SUPER ADMIN ONLY while it is being built (Nikki, 2026-12-10): chs_open()
 * is the one test, used by the pages and the menu. To open it to agents,
 * change that function and nothing else.
 */
require_once __DIR__ . '/boards.php';

/** May the signed-in person see Client Hot Sheets? The real person's role, also in "View as agent". */
function chs_open(): bool {
    return is_super_admin();
}

/** The gate of both pages: a plain 404 for anyone it is not open to. */
function chs_gate(): void {
    if (chs_open()) return;
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo "<!DOCTYPE HTML PUBLIC \"-//IETF//DTD HTML 2.0//EN\">\n<html><head>\n<title>404 Not Found</title>\n</head><body>\n<h1>Not Found</h1>\n<p>The requested URL was not found on this server.</p>\n</body></html>\n";
    exit;
}

/** The site's api/hot_sheets.php ('' when the site's address is not set). */
function chs_url(): string {
    if (defined('SITE_HOT_SHEETS_URL') && SITE_HOT_SHEETS_URL !== '') return SITE_HOT_SHEETS_URL;
    $u = mk_boards_url();
    return $u === '' ? '' : preg_replace('~/[^/]*$~', '/hot_sheets.php', $u);
}

/**
 * Ask the site: a GET with $get, or a POST of $post as JSON. The decoded
 * answer, or ['error' => why]. The site's own refusals ("Give the Hot Sheet a
 * name.") come back as its `error` and are shown as they are.
 */
function chs_call(array $get = [], ?array $post = null, int $timeout = 20): array {
    $url = chs_url();
    if ($url === '') return ['error' => 'The website\'s address is not set.'];
    if (!defined('AGENT_SYNC_TOKEN') || strlen((string)AGENT_SYNC_TOKEN) < 24) return ['error' => 'The website token is missing.'];
    if ($get) $url .= '?' . http_build_query($get);
    $ch = curl_init($url);
    $head = ['Authorization: Bearer ' . AGENT_SYNC_TOKEN, 'Accept: application/json'];
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => $timeout, CURLOPT_FOLLOWLOCATION => false];
    if ($post !== null) {
        $head[] = 'Content-Type: application/json';
        $opt += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($post, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)];
    }
    curl_setopt_array($ch, $opt + [CURLOPT_HTTPHEADER => $head]);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    $d = json_decode($body, true);
    if ($err || !is_array($d)) {
        error_log('chs_call: ' . ($err ?: "HTTP {$code}"));
        return ['error' => 'The website did not answer. Please try again in a minute.'];
    }
    if ($code !== 200 && !isset($d['error'])) $d['error'] = 'The website did not answer. Please try again in a minute.';
    return $d;
}

/**
 * The form as posted → [name, mode, query]. `query` is the filter in the
 * site's own terms (its hs_clean_query() checks every value again): town[]
 * (Communities town keys), loc[] (a board's areas, "maj:Aspen" /
 * "min:01-Central Core"), kind[], status[], and the numbers.
 */
function chs_read_form(array $p): array {
    $num  = fn($v) => ($n = preg_replace('/[^0-9.]/', '', (string)$v)) !== '' && (float)$n > 0 ? (float)$n : null;
    $list = fn($v) => array_values(array_unique(array_filter(array_map('strval', (array)$v), fn($s) => $s !== '' && strlen($s) <= 120)));
    $q = [
        'town'   => $list($p['town'] ?? []),
        'loc'    => $list($p['loc'] ?? []),
        'kind'   => $list($p['kind'] ?? []),
        'status' => $list($p['status'] ?? []),
        'minp'   => $num($p['minp'] ?? ''), 'maxp'  => $num($p['maxp'] ?? ''),
        'beds'   => $num($p['beds'] ?? ''), 'baths' => $num($p['baths'] ?? ''),
        'minsf'  => $num($p['minsf'] ?? ''), 'maxsf' => $num($p['maxsf'] ?? ''),
    ];
    return [
        'name'  => trim((string)($p['name'] ?? '')),
        'mode'  => ($p['mode'] ?? '') === 'rental' ? 'rental' : 'sale',
        'query' => array_filter($q, fn($v) => $v !== null && $v !== []),
    ];
}

/**
 * The Location picker: each board's areas (the site's facets, each with the
 * town most of its listings are in) placed under the Communities towns.
 * ['subs' => [town key => [[value, label, n]]], 'other' => [area key => [...]],
 *  'loose' => [...]]. An area with two or more parts is listed as its parts;
 * an area with the town's own name is the town, so it is not listed again.
 */
function chs_tree(array $facets, array $areas): array {
    $town_label = []; $area_ok = [];
    foreach ($areas as $a) { $area_ok[$a['key']] = true; foreach ($a['towns'] as $t) $town_label[$t['key']] = $t['label']; }
    $tree = ['subs' => [], 'other' => [], 'loose' => []];
    $put = function (array &$list, array $x) { $list[(string)$x['value']] = ['value' => (string)$x['value'], 'label' => (string)$x['label'], 'n' => (int)($x['n'] ?? 0) + (int)($list[(string)$x['value']]['n'] ?? 0)]; };
    foreach ((array)($facets['areas'] ?? []) as $b) {
        foreach ((array)($b['majors'] ?? []) as $mj) {
            $town = (string)($mj['town'] ?? ''); $area = (string)($mj['area'] ?? '');
            $minors = (array)($mj['minors'] ?? []);
            if ($town !== '' && isset($town_label[$town])) {
                if (!isset($tree['subs'][$town])) $tree['subs'][$town] = [];
                $list = &$tree['subs'][$town];
                $same = strcasecmp(trim((string)$mj['label']), $town_label[$town]) === 0;
            } elseif ($area !== '' && isset($area_ok[$area])) {
                if (!isset($tree['other'][$area])) $tree['other'][$area] = [];
                $list = &$tree['other'][$area]; $same = false;
            } else { $list = &$tree['loose']; $same = false; }
            if (count($minors) >= 2) foreach ($minors as $mn) $put($list, $mn);
            elseif (!$same) $put($list, $mj);
            unset($list);
        }
    }
    foreach ($tree['subs'] as $k => $l) if (!$l) unset($tree['subs'][$k]);
    return $tree;
}

/**
 * A town and one of its sub-areas ticked together would find the whole town
 * (any one place may match), so the sub-areas win: the town is dropped.
 */
function chs_narrow_towns(array $query, array $tree): array {
    $locs = array_flip(array_map('strval', (array)($query['loc'] ?? [])));
    if (!$locs || empty($query['town'])) return $query;
    $query['town'] = array_values(array_filter((array)$query['town'], function ($k) use ($tree, $locs) {
        foreach ($tree['subs'][$k] ?? [] as $s) if (isset($locs[$s['value']])) return false;
        return true;
    }));
    if (!$query['town']) unset($query['town']);
    return $query;
}

/** "Dec 10" or "Dec 10, 2025" from the site's UTC stamp, in Mountain time. */
function chs_day(?string $utc): string {
    if (!$utc) return '';
    try { $d = new DateTime($utc, new DateTimeZone('UTC')); } catch (Throwable $e) { return ''; }
    $d->setTimezone(new DateTimeZone('America/Denver'));
    return $d->format($d->format('Y') === date('Y') ? 'M j' : 'M j, Y');
}
