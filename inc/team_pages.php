<?php
/**
 * inc/team_pages.php — a team's listings page on the public site (Nikki,
 * 2026-11-29: a team added on teams.php gets its page on monthaus.com by
 * itself).
 *
 * The page is monthaus.com/{key}-listings (site webroot/agent-listings.php):
 * the members' live listings together. The key is the "Listings page" box on
 * teams.php. It is kept here, not in marketing_intakes.slug: a slug means "an
 * agent's profile address" everywhere it is read, and a team has no profile.
 *
 * Store: one JSON file, CREATIVES_DIR/roster/team_pages.json (the former
 * addresses' pattern: no table, changed under a lock): { "<team id>": "key" }.
 * No entry = no page from here.
 *
 * The roster feed sends them as `teams` (tp_for_feed()): [ { key, name,
 * label, members: [agent slugs, in the team's order] } ]. The site keeps its
 * own short list too (webroot/_teams.php: teams with a page that are not
 * team accounts here, such as Coates Horn Team) and a feed team replaces the
 * entry with the same key. It publishes the result back as `teams` in its
 * api/boards.php, which is what mk_site_teams() (inc/boards.php) reads: the
 * QR code dropdowns, the Video tool's presenters.
 */
require_once __DIR__ . '/config.php';   // CREATIVES_DIR

/** The store's path. $set: another path, for a test. */
function tp_path(?string $set = null): string {
    static $path = null;
    if ($set !== null) $path = $set;
    if ($path !== null) return $path;
    $dir = rtrim(CREATIVES_DIR, '/') . '/roster';
    if (!is_dir($dir)) { @mkdir($dir, 02775, true); @chmod($dir, 02775); }
    return $dir . '/team_pages.json';
}

/** A key the site can serve as /{key}-listings. */
function tp_valid($s): bool {
    return is_string($s) && (bool)preg_match('/^[a-z0-9][a-z0-9-]{1,59}$/', $s) && !str_ends_with($s, '-')
        && !str_ends_with($s, '-listings') && !in_array($s, ['blog', 'mont-haus', 'monthaus'], true);   // monthaus-listings is an old Lofty path on the site
}

/** A name as a key: "Coates Horn Team" → coates-horn-team. '' when nothing is left. */
function tp_slugify(string $name): string {
    $s = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    return substr($s, 0, 59);
}

/** The store made safe to use: [team id => key], bad entries dropped. */
function tp_clean($j): array {
    $out = [];
    foreach (is_array($j) ? $j : [] as $id => $key) if ((int)$id > 0 && tp_valid($key) && !in_array($key, $out, true)) $out[(int)$id] = $key;
    return $out;
}

/** Every team's key: [team id => key]. Empty when there are none or the file cannot be read. */
function tp_all(): array {
    $raw = @file_get_contents(tp_path());
    return ($raw === false || trim($raw) === '') ? [] : tp_clean(json_decode($raw, true));
}

/** Set a team's key ('' = no page). False when it could not be written; a file that cannot be read is never written over. */
function tp_set(int $id, string $key): bool {
    if ($id <= 0 || ($key !== '' && !tp_valid($key))) return false;
    $fh = @fopen(tp_path(), 'c+');
    if (!$fh) return false;
    flock($fh, LOCK_EX);
    $raw = (string)stream_get_contents($fh);
    $j = trim($raw) === '' ? [] : json_decode($raw, true);
    if (!is_array($j)) { flock($fh, LOCK_UN); fclose($fh); return false; }
    $store = tp_clean($j);
    unset($store[$id]);
    if ($key !== '') $store[$id] = $key;
    ftruncate($fh, 0); rewind($fh);
    $ok = fwrite($fh, json_encode((object)$store, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)) !== false;
    fflush($fh); flock($fh, LOCK_UN); fclose($fh);
    @chmod(tp_path(), 0664);
    return $ok;
}

/**
 * Why $key cannot be team $id's page, or '' when it can: its shape, an
 * address an account holds (monthaus.com/{slug}, and no agent's listings
 * page may be taken), or another team's.
 */
function tp_problem(mysqli $conn, int $id, string $key): string {
    if ($key === '') return '';
    if (!tp_valid($key)) return 'The listings page address can use small letters, numbers and dashes only.';
    $st = $conn->prepare("SELECT agent_name FROM marketing_intakes WHERE slug = ? LIMIT 1");
    $st->bind_param('s', $key);
    $st->execute();
    $held = $st->get_result()->fetch_row();
    $st->close();
    if ($held) return 'The address ' . $key . ' is ' . trim((string)$held[0]) . '\'s. Choose another for the listings page.';
    foreach (tp_all() as $tid => $k) if ($k === $key && $tid !== $id) return 'Another team has the listings page ' . $key . '-listings.';
    return '';
}

/**
 * The feed's `teams`: every live team with a key and at least one member who
 * has a web address, as [ { key, name, label, members } ]; members in the
 * team's order (active agents only). Throws when a query fails, so the
 * caller can leave the key out (the site then keeps what it has).
 */
function tp_for_feed(mysqli $conn): array {
    $keys = tp_all();
    if (!$keys) return [];
    $in = implode(',', array_map('intval', array_keys($keys)));
    $r = $conn->query("SELECT t.id, t.agent_name, m.slug
                         FROM marketing_intakes t
                         JOIN team_members tm ON tm.team_id = t.id
                         JOIN marketing_intakes m ON m.id = tm.member_id
                        WHERE t.id IN ({$in}) AND t.entity_type = 'team' AND t.is_active = 1 AND t.status <> 'archived'
                          AND m.entity_type = 'agent' AND m.is_active = 1 AND m.status <> 'archived' AND m.slug IS NOT NULL AND m.slug <> ''
                        ORDER BY t.agent_name, t.id, tm.sort_order, m.agent_name");
    if (!$r) throw new RuntimeException('teams query failed');
    $out = [];
    foreach ($r->fetch_all(MYSQLI_ASSOC) as $row) {
        $id = (int)$row['id']; $name = trim((string)$row['agent_name']);
        if ($name === '') continue;
        $out[$id] ??= ['key' => $keys[$id], 'name' => $name, 'label' => $name, 'members' => []];
        $out[$id]['members'][] = (string)$row['slug'];
    }
    return array_values($out);
}
