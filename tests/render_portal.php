<?php
/**
 * render_portal.php — the agent portal's security model as assertions.
 *
 *   php tests/render_portal.php
 *
 * docs/AGENT_PORTAL_PLAN.md section 8. Renders the real portal pages under a
 * PHP server, signed in as different people, against a stub database, and
 * asserts that nobody ever sees or changes another account's data: Jackson sees
 * only his codes, Weber Boxer Group sees the team's and its members', a code id
 * from someone else is refused on GET and on POST, an agent's ?preview= is
 * ignored, and every refusal names its reason.
 *
 * The stub is STRICT, like the other render harnesses: an unexpected SQL
 * statement throws, bind_param() checks its count, values come back as strings.
 * It evaluates the scoping clauses the pages write (`intake_id IN (...)`,
 * `q.id = N`, bound ids) against fixture rows, so a page that forgot its scope
 * would show another account's rows and fail here.
 *
 * Needs a PHP whose `php -n` has no mysqli built in (the servers' Debian PHP;
 * Homebrew's PHP compiles mysqli in, so run it on a server: copy the repo to
 * /tmp and run it there).
 */

$ROOT = dirname(__DIR__);
$pass = 0; $fail = 0;
function ok(string $what, bool $cond, string $detail = ''): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "  ok   {$what}\n"; }
    else { $fail++; echo "  FAIL {$what}" . ($detail !== '' ? " — " . substr($detail, 0, 300) : '') . "\n"; }
}
function has(string $hay, string $needle): bool { return strpos($hay, $needle) !== false; }

// The pages run under `php -n`; that PHP must not have its own mysqli class.
if (stripos((string)shell_exec('php -n -m 2>/dev/null'), 'mysqli') !== false) {
    fwrite(STDERR, "`php -n` here has mysqli built in, which the stub cannot replace: run this on a server (see header).\n");
    exit(1);
}

// ── Sandbox ──────────────────────────────────────────────────────────────────
$SB = sys_get_temp_dir() . '/pt_render_' . bin2hex(random_bytes(4));
mkdir($SB . '/inc', 0777, true);
mkdir($SB . '/portal', 0777, true);
foreach (['portal/index.php', 'portal/qr.php', 'portal/spend.php', 'portal/receipt.php', 'portal/advertising.php', 'portal/orders.php', 'portal/memberships.php',
          'portal/asset.php', 'portal/hotsheets.php', 'portal/brand.php', 'portal/profile.php', 'portal/elevation.php', 'portal/elevation_save.php', 'portal/elevation_print.php', 'portal/elevation_pdf.php', 'portal/contact.php', 'portal/brand_guidelines.php', 'portal/business_cards.php', 'portal/yard_signs.php', 'inc/brand_embed.php', 'brand-guidelines/index.html', 'brand-guidelines/assets/css/brand-guidelines.css', 'inc/portal.php', 'inc/elevation.php', 'inc/portal_hotsheets.php', 'inc/qr.php', 'inc/schema.php', 'inc/config.php', 'inc/financials.php',
          'portal/approvals.php', 'inc/approvals.php',
          'inc/creatives.php', 'inc/whats_new.php', 'inc/boards.php', 'inc/agent_lifecycle.php', 'inc/_onboarding.php'] as $f) {
    if (!is_file("{$ROOT}/{$f}")) { fwrite(STDERR, "FATAL: missing {$f}\n"); exit(1); }
    @mkdir(dirname("{$SB}/{$f}"), 0777, true);
    copy("{$ROOT}/{$f}", "{$SB}/{$f}");
}

// The registry cache the pages read (inc/boards.php): no boards, so the built-in
// copy applies; the site's two team listings pages (2026-11-15).
file_put_contents($SB . '/boards.json', json_encode(['teams' => [
    ['key' => 'weberboxergroup', 'name' => 'Weber Boxer Group', 'label' => 'Weber Boxer Group', 'members' => ['jonathan-boxer', 'scott-weber', 'sara-perkowski']],
    ['key' => 'coates-horn', 'name' => 'Coates Horn Team', 'label' => 'Coates Horn', 'members' => ['jackson-horn', 'kim-coates']],
]]));

file_put_contents($SB . '/inc/auth.php', <<<'PHP'
<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
$scen = json_decode(file_get_contents(__DIR__ . '/../scenario.json'), true);
$who  = $scen['people'][$scen['as']];
$_SESSION['user_id']    = $who['id'];
$_SESSION['user_email'] = $who['email'];
$_SESSION['user_role']  = $who['role'];
$_SESSION['csrf_token'] = 'tok';
function require_login(): void {}
function require_role(string $r): void {}
function is_elevated_admin(): bool { return in_array($_SESSION['user_role'] ?? '', ['admin', 'super_admin'], true); }
function is_super_admin(): bool { return ($_SESSION['user_role'] ?? '') === 'super_admin'; }
PHP);

file_put_contents($SB . '/inc/db.php', <<<'PHP'
<?php
const MYSQLI_ASSOC = 1; const MYSQLI_NUM = 2;
define('SENDGRID_API_KEY', 'test-key');
class mh_result {
    private int $i = 0;
    public function __construct(private array $rows) {}
    public function fetch_assoc() { return $this->rows[$this->i++] ?? null; }
    public function fetch_row()   { $r = $this->rows[$this->i++] ?? null; return $r === null ? null : array_values($r); }
    public function fetch_all(int $mode = MYSQLI_NUM): array {
        return $mode === MYSQLI_ASSOC ? $this->rows : array_map('array_values', $this->rows);
    }
}
class mh_stmt {
    private array $vars = [];
    public function __construct(private string $sql, private mysqli $db) {}
    public function bind_param(string $types, &...$vars): bool {
        if (strlen($types) !== count($vars)) throw new RuntimeException("bind_param: {$types} for " . count($vars) . " args");
        $this->vars = $vars; return true;
    }
    public function execute(): bool { $this->db->affected_rows = 0; $this->res = $this->db->run($this->sql, $this->vars); $this->affected_rows = $this->db->affected_rows; return true; }
    public $res = [];
    public int $affected_rows = 0;
    public function get_result() { return new mh_result($this->res); }
    public function close(): bool { return true; }
}
class mysqli {
    public int $insert_id = 0;
    public int $affected_rows = 0;
    public string $error = '';
    private array $D;
    public function __construct() { $this->D = json_decode(file_get_contents(__DIR__ . '/../scenario.json'), true)['db']; }
    private static function s(array $rows): array {
        return array_map(fn($r) => array_map(fn($v) => $v === null ? null : (string)$v, $r), $rows);
    }
    private static function in_list(string $sql): ?array {
        return preg_match('/intake_id IN \(([0-9, ]+)\)/', $sql, $m) ? array_map('intval', explode(',', $m[1])) : null;
    }
    /** qr_scope_sql(): the code is owned by one of $in, or (only when the query names qr_code_shares) shared with one. */
    private function qr_visible(array $q, array $in, string $sql): bool {
        if (in_array((int)$q['intake_id'], $in, true)) return true;
        if (stripos($sql, 'qr_code_shares') === false) return false;
        foreach ($this->D['shares'] ?? [] as $sh) if ((int)$sh['qr_id'] === (int)$q['id'] && in_array((int)$sh['intake_id'], $in, true)) return true;
        return false;
    }
    public function begin_transaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollback(): bool { return true; }
    private function write(string $what, array $vals): void {
        file_put_contents(__DIR__ . '/../writes.log', json_encode([$what, $vals]) . "\n", FILE_APPEND);
    }
    public function run(string $sql, array $p): array {
        $D = $this->D;
        if (stripos($sql, 'information_schema') !== false) {
            if (in_array('intake_id', $p, true) && in_array('users', $p, true)) return $D['migrated'] ? [[1]] : [];
            if (in_array('qr_code_shares', $p, true)) return $D['shares_migrated'] ? [[1]] : [];
            return [[1]];
        }
        if (preg_match('/FROM users WHERE id = \?/', $sql)) {
            return self::s(array_values(array_filter($D['users'], fn($u) => (int)$u['id'] === (int)$p[0])));
        }
        if (preg_match('/FROM marketing_intakes WHERE id = \?/', $sql)) {
            return self::s(array_values(array_filter($D['intakes'], fn($a) => (int)$a['id'] === (int)$p[0])));
        }
        // qr_names_by_slug() (2026-11-16): the names of a person's teammates, by web address.
        if (preg_match('/SELECT slug, agent_name FROM marketing_intakes WHERE .* slug IN \(/', $sql)) {
            return self::s(array_values(array_map(fn($a) => ['slug' => $a['slug'], 'agent_name' => $a['agent_name']],
                array_filter($D['intakes'], fn($a) => in_array((string)$a['slug'], array_map('strval', $p), true)))));
        }
        if (preg_match('/FROM team_members WHERE team_id = \?/', $sql)) {
            return self::s(array_map(fn($m) => ['member_id' => $m], $D['teams'][(string)$p[0]] ?? []));
        }
        // The teams a person belongs to (portal_context, 2026-10-08): each is a section on their portal.
        if (preg_match('/FROM team_members tm JOIN marketing_intakes t ON t\.id = tm\.team_id\s+WHERE tm\.member_id = \?/', $sql)) {
            $by = array_column($D['intakes'], null, 'id'); $rows = [];
            foreach ($D['teams'] as $tid => $members) if (in_array((int)$p[0], $members, true)) $rows[] = ['id' => (int)$tid, 'agent_name' => $by[$tid]['agent_name'] ?? '', 'initials' => $by[$tid]['initials'] ?? null];
            return self::s($rows);
        }
        if (preg_match('/SELECT COUNT\(\*\) FROM qr_codes q WHERE/', $sql)) {
            $in = self::in_list($sql);
            if ($in === null) throw new RuntimeException("UNSCOPED qr_codes count:\n{$sql}");
            return [[ (string)count(array_filter($D['qr'], fn($q) => $this->qr_visible($q, $in, $sql))) ]];
        }
        if (preg_match('/FROM qr_codes q LEFT JOIN marketing_intakes mi/', $sql)) {
            $in = self::in_list($sql);
            if ($in === null) throw new RuntimeException("UNSCOPED qr_codes query:\n{$sql}");
            $one = preg_match('/q\.id = (\d+)/', $sql, $m) ? (int)$m[1] : null;
            $by  = array_column($D['intakes'], null, 'id');
            $rows = [];
            foreach ($D['qr'] as $q) {
                if (!$this->qr_visible($q, $in, $sql)) continue;
                if ($one !== null && (int)$q['id'] !== $one) continue;
                $a = $by[$q['intake_id']] ?? [];
                $rows[] = $q + ['agent_name' => $a['agent_name'] ?? null, 'slug' => $a['slug'] ?? null, 'entity_type' => $a['entity_type'] ?? 'agent'];
            }
            return self::s($rows);
        }
        // Creatives (sql/creatives_v1.sql): the portal asks for them by the campaign ids its
        // scoped list gave it; the ids asked for are logged so the test can check the list.
        if (preg_match('/FROM marketing_campaign_assets WHERE campaign_id IN \(([0-9, ]+)\)/', $sql, $m)) {
            $in = array_map('intval', explode(',', $m[1]));
            $this->write('assets_in', $in);
            return self::s(array_values(array_filter($D['assets'], fn($a) => in_array((int)$a['campaign_id'], $in, true))));
        }
        // Files (asset.php, receipt.php): the id from the request, the owners from the context (the person and their teams).
        if (preg_match('/FROM marketing_campaign_assets a\s+JOIN marketing_campaigns c ON c\.id = a\.campaign_id\s+WHERE a\.id = \?\s+AND \(c\.intake_id IN \(([0-9, ]+)\)/', $sql, $m)) {
            $in = array_map('intval', explode(',', $m[1]));
            $camps = array_column($D['campaigns'], null, 'id');
            return self::s(array_values(array_filter($D['assets'], fn($a) => (int)$a['id'] === (int)$p[0]
                && in_array((int)($camps[$a['campaign_id']]['intake_id'] ?? 0), $in, true))));
        }
        // Pocket listings (sql/pocket_listings_v1.sql): the profile's scoped list, and one photo by id for the owners only.
        if (preg_match('/FROM pocket_listings WHERE id = \? AND intake_id IN \(([0-9, ]+)\)/', $sql, $m)) {
            $in = array_map('intval', explode(',', $m[1]));
            return self::s(array_values(array_filter($D['pocket'] ?? [], fn($x) => (int)$x['id'] === (int)$p[0] && in_array((int)$x['intake_id'], $in, true))));
        }
        if (preg_match('/FROM pocket_listings WHERE intake_id IN \(([0-9, ]+)\)/', $sql, $m)) {
            $in = array_map('intval', explode(',', $m[1]));
            return self::s(array_values(array_filter($D['pocket'] ?? [], fn($x) => in_array((int)$x['intake_id'], $in, true) && in_array($x['status'], ['available', 'under_contract'], true))));
        }
        if (preg_match('/FROM marketing_collateral_orders WHERE id = \? AND intake_id IN \(([0-9, ]+)\)/', $sql, $m)) {
            $in = array_map('intval', explode(',', $m[1]));
            return self::s(array_values(array_filter($D['orders'], fn($o) => (int)$o['id'] === (int)$p[0] && in_array((int)$o['intake_id'], $in, true))));
        }
        if (preg_match('/FROM marketing_collateral_orders\s+WHERE intake_id = (\d+)/', $sql, $m)) {
            return self::s(array_values(array_filter($D['orders'], fn($o) => (int)$o['intake_id'] === (int)$m[1])));
        }
        if (preg_match('/FROM marketing_campaign_months m/', $sql)) {
            if (!preg_match('/c\.intake_id = (\d+)/', $sql)) throw new RuntimeException("UNSCOPED campaign months:\n{$sql}");
            return [];
        }
        if (preg_match('/FROM marketing_campaigns\s+WHERE intake_id = (\d+)/', $sql, $m)) {
            return self::s(array_values(array_filter($D['campaigns'], fn($c) => (int)$c['intake_id'] === (int)$m[1])));
        }
        if (preg_match('/INSERT INTO marketing_requests/', $sql)) { $this->insert_id = 501; $this->write('request', $p); return []; }
        // My Profile (2026-10-12): the account's row, its MLS identities, its listings, and what it writes.
        if (preg_match('/SELECT cell_phone, mh_email FROM marketing_intakes WHERE id = (\d+)/', $sql, $m)) {
            return self::s(array_values(array_filter($D['intakes'], fn($a) => (int)$a['id'] === (int)$m[1])));
        }
        if (preg_match('/FROM agent_mls_ids WHERE intake_id = \?/', $sql)) {
            return self::s(array_values(array_filter($D['mls'], fn($x) => (int)$x['intake_id'] === (int)$p[0])));
        }
        if (preg_match('/FROM agent_mls_ids WHERE intake_id IN/', $sql)) {
            $in = self::in_list($sql);
            return self::s(array_values(array_filter($D['mls'], fn($x) => in_array((int)$x['intake_id'], $in, true))));
        }
        if (preg_match('/FROM hs_listing_state/', $sql)) {
            // whose: the names bound (LOWER(list_agent_name) = ?), in pairs after any (market, id, id) triples
            $names = array_values(array_filter($p, fn($v) => is_string($v) && preg_match('/^[a-z][a-z .-]+ [a-z .-]+$/', $v)));
            return self::s(array_values(array_filter($D['listings'], fn($l) => in_array(strtolower($l['list_agent_name']), $names, true))));
        }
        if (preg_match('/^UPDATE marketing_intakes SET/', $sql)) { $this->write('intake_update', $p); return []; }
        if (preg_match('/INSERT INTO marketing_notes/', $sql)) { $this->insert_id = 701; $this->write('note', $p); return []; }
        if (preg_match('/UPDATE marketing_requests SET email_status/', $sql)) { $this->write('request_email', $p); return []; }
        if (preg_match('/^\s*UPDATE qr_codes SET dest_type/', $sql)) { $this->write('update_qr', $p); return []; }
        if (preg_match('/INSERT INTO qr_code_changes/', $sql))       { $this->write('log_change', $p); return []; }
        // Hot Sheets (portal/hotsheets.php, home card): the person's own row by sign-in address. Only Nikki (the
        // admin) has one, every area, so a preview that read the ADMIN's row would list every area (the 2026-10-08 bug);
        // Jackson's row is found by intake id (mk_hs_subscription), which is how a preview must look it up.
        if (preg_match('/FROM hs_subscribers WHERE email = \?/', $sql)) {
            return ($p[0] ?? '') === 'nikki.boxer@monthaus.com'
                ? self::s([['id' => 603, 'email' => 'nikki.boxer@monthaus.com', 'intake_id' => 36, 'frequency' => 'daily',
                            'areas' => '["roaring-fork-valley","vail-valley","summit-county","gunnison-valley","southwest-colorado","front-range"]',
                            'is_active' => 1, 'unsubscribed_at' => null, 'unsubscribe_token' => 'nt']])
                : [];
        }
        if (preg_match('/FROM hs_subscribers WHERE intake_id = \?/', $sql)) {
            return (int)($p[0] ?? 0) === 6
                ? self::s([['id' => 606, 'email' => 'jackson.horn@monthaus.com', 'intake_id' => 6, 'frequency' => 'twice_weekly',
                            'areas' => '["vail-valley"]', 'is_active' => 1, 'unsubscribed_at' => null, 'unsubscribe_token' => 'jt']])
                : [];
        }
        if (preg_match('/FROM marketing_intakes WHERE is_active = 1 AND \(LOWER\(mh_email\) = \?/', $sql)) return [];
        if (preg_match('/SELECT 1 FROM hs_subscribers WHERE is_active = 1/', $sql)) return [];   // mk_hs_subscribed(), for the checklist
        if (preg_match('/SELECT mh_email, mls_email FROM marketing_intakes WHERE id = (\d+)/', $sql, $m)) {
            return self::s(array_values(array_filter($D['intakes'], fn($a) => (int)$a['id'] === (int)$m[1])));
        }
        if (preg_match('/INSERT INTO hs_subscribers/', $sql)) { $this->insert_id = 601; $this->write('hs_subscribe', $p); return []; }
        if (preg_match('/UPDATE hs_subscribers SET/', $sql))  { $this->write('hs_update', $p); return []; }
        if (preg_match('/UPDATE marketing_tasks SET/', $sql)) { return []; }
        // Elevation Planner (sql/elevation_plans_v1.sql, 2026-10-17): the person's own rows only. Every read binds the
        // owner, so a plan id with someone else's owner is simply not found; writes are logged for the assertions.
        if (preg_match("/FROM elevation_plans WHERE intake_id = \\? AND kind = 'working'/", $sql)) {
            return self::s(array_values(array_filter($D['plans'] ?? [], fn($x) => (int)$x['intake_id'] === (int)$p[0] && $x['kind'] === 'working')));
        }
        if (preg_match("/FROM elevation_plans WHERE intake_id = \\? AND kind = 'saved'/", $sql)) {
            return self::s(array_values(array_filter($D['plans'] ?? [], fn($x) => (int)$x['intake_id'] === (int)$p[0] && $x['kind'] === 'saved')));
        }
        if (preg_match('/^SELECT .* FROM elevation_plans WHERE id = \\? AND intake_id = \\?/', $sql)) {   // ^SELECT: the DELETE carries the same WHERE
            return self::s(array_values(array_filter($D['plans'] ?? [], fn($x) => (int)$x['id'] === (int)$p[0] && (int)$x['intake_id'] === (int)$p[1])));
        }
        if (preg_match('/^INSERT INTO elevation_plans/', $sql))        { $this->insert_id = 801; $this->write('plan_insert', $p); return []; }
        if (preg_match('/^UPDATE elevation_plans SET plan = /', $sql)) { $this->write('plan_update', $p); return []; }
        if (preg_match('/^UPDATE elevation_plans SET name = /', $sql)) { $this->write('plan_rename', $p); return []; }
        if (preg_match('/^DELETE FROM elevation_plans/', $sql))        { $this->write('plan_delete', $p); return []; }
        // Approvals (sql/approvals_v1.sql, 2026-11-29): the list is scoped by the context's ids; one file by id for
        // the owners only; an answer only lands on an item that is still waiting.
        if (preg_match('/FROM approvals a JOIN marketing_intakes i ON i\.id = a\.intake_id\s+WHERE a\.intake_id IN \(([0-9, ]+)\)/', $sql, $m)) {
            $in = array_map('intval', explode(',', $m[1]));
            $by = array_column($D['intakes'], null, 'id');
            $rows = array_values(array_filter($D['approvals'] ?? [], fn($a) => in_array((int)$a['intake_id'], $in, true)));
            usort($rows, fn($x, $y) => [$y['status'] === 'sent', $y['id']] <=> [$x['status'] === 'sent', $x['id']]);
            return self::s(array_map(fn($a) => $a + ['agent_name' => $by[$a['intake_id']]['agent_name'] ?? '', 'entity_type' => $by[$a['intake_id']]['entity_type'] ?? 'agent'], $rows));
        }
        if (preg_match('/FROM approval_files f JOIN approvals a ON a\.id = f\.approval_id\s+WHERE f\.id = \? AND a\.intake_id IN \(([0-9, ]+)\)/', $sql, $m)) {
            $in = array_map('intval', explode(',', $m[1]));
            $aps = array_column($D['approvals'] ?? [], null, 'id'); $rows = [];
            foreach ($D['approval_files'] ?? [] as $f) {
                $a = $aps[$f['approval_id']] ?? null;
                if ((int)$f['id'] === (int)$p[0] && $a && in_array((int)$a['intake_id'], $in, true))
                    $rows[] = ['image_file' => $f['file'], 'image_orig_name' => $f['orig_name'], 'image_thumb' => $f['thumb'], 'f_round' => $f['round'], 'round' => $a['round'], 'status' => $a['status']];
            }
            return self::s($rows);
        }
        if (preg_match('/FROM approval_files WHERE approval_id = \?/', $sql)) {
            return self::s(array_values(array_filter($D['approval_files'] ?? [], fn($f) => (int)$f['approval_id'] === (int)$p[0])));
        }
        if (preg_match('/FROM approval_files WHERE approval_id IN \(([0-9, ]+)\)/', $sql, $m)) {
            $in = array_map('intval', explode(',', $m[1]));
            return self::s(array_values(array_filter($D['approval_files'] ?? [], fn($f) => in_array((int)$f['approval_id'], $in, true))));
        }
        if (preg_match('/FROM approval_events WHERE approval_id = \?/', $sql)) {
            return self::s(array_values(array_filter($D['approval_events'] ?? [], fn($x) => (int)$x['approval_id'] === (int)$p[0])));
        }
        // Everyone signs off (2026-11-29): ap_decide() locks the item, adds the person's answer, then sets where the
        // item stands. The answer is added to this request's rows, so the count after it sees it.
        if (preg_match('/^SELECT status, round FROM approvals WHERE id = \? FOR UPDATE/', $sql)) {
            return self::s(array_values(array_map(fn($a) => ['status' => $a['status'], 'round' => $a['round']], array_filter($D['approvals'] ?? [], fn($a) => (int)$a['id'] === (int)$p[0]))));
        }
        if (preg_match('/FROM approvals a JOIN marketing_intakes i ON i\.id = a\.intake_id WHERE a\.id = \?/', $sql)) {
            $by = array_column($D['intakes'], null, 'id');
            return self::s(array_values(array_map(fn($a) => $a + ['agent_name' => $by[$a['intake_id']]['agent_name'] ?? '', 'entity_type' => $by[$a['intake_id']]['entity_type'] ?? 'agent'],
                array_filter($D['approvals'] ?? [], fn($a) => (int)$a['id'] === (int)$p[0]))));
        }
        if (preg_match('/^UPDATE approvals SET status = \?, decided_at = NOW\(\), .* WHERE id = \?$/', $sql)) { $this->write('ap_decide', $p); return []; }
        if (preg_match('/^UPDATE approvals SET status = \? WHERE id = \?$/', $sql)) { $this->write('ap_status', $p); return []; }
        if (preg_match('/^UPDATE approval_events SET detail = \? WHERE id = \?$/', $sql)) return [];
        if (preg_match('/^INSERT INTO approval_events/', $sql)) {
            $this->insert_id = 9001;
            $this->D['approval_events'][] = ['id' => 9001, 'approval_id' => $p[0], 'round' => $p[1], 'kind' => $p[2], 'user_id' => $p[3], 'who' => $p[4], 'notes' => $p[5], 'detail' => $p[6], 'created_at' => '2026-11-29 19:00:00'];
            $this->write('ap_event', $p); return [];
        }
        // ap_people(): a team's members, the sign-ins of the people asked; ap_signoffs(): whose answer is whose.
        if (preg_match('/FROM team_members tm JOIN marketing_intakes m ON m\.id = tm\.member_id\s+WHERE tm\.team_id = \?/', $sql)) {
            $by = array_column($D['intakes'], null, 'id'); $rows = [];
            foreach ($D['teams'][(string)$p[0]] ?? [] as $mid) if (isset($by[$mid])) $rows[] = ['id' => $mid, 'agent_name' => $by[$mid]['agent_name'], 'mh_email' => $by[$mid]['mh_email'] ?? null];
            return self::s($rows);
        }
        if (preg_match('/SELECT intake_id, email, first_name FROM users WHERE is_active = 1 AND intake_id IN \(([0-9, ]+)\)/', $sql, $m)) {
            $in = array_map('intval', explode(',', $m[1]));
            return self::s(array_values(array_map(fn($u) => ['intake_id' => $u['intake_id'], 'email' => $u['email'], 'first_name' => $u['first_name']],
                array_filter($D['users'], fn($u) => in_array((int)$u['intake_id'], $in, true)))));
        }
        if (preg_match('/SELECT id, intake_id FROM users WHERE id IN \(([0-9, ]+)\)/', $sql, $m)) {
            $in = array_map('intval', explode(',', $m[1]));
            return self::s(array_values(array_map(fn($u) => ['id' => $u['id'], 'intake_id' => $u['intake_id']], array_filter($D['users'], fn($u) => in_array((int)$u['id'], $in, true)))));
        }
        if (preg_match('/SELECT cell_phone FROM marketing_intakes WHERE mh_email = \?/', $sql)) {
            return ($p[0] ?? '') === 'nikki.boxer@monthaus.com' ? [['9705550199']] : [];
        }
        throw new RuntimeException("stub mysqli: no fixture for SQL:\n" . trim($sql));
    }
    public function query(string $sql) { return new mh_result($this->run($sql, [])); }
    public function prepare(string $sql) { return new mh_stmt($sql, $this); }
    public function close(): bool { return true; }
}
$conn = new mysqli();
PHP);

// ── Scenario ─────────────────────────────────────────────────────────────────
function scenario(array $over = []): array {
    return array_replace_recursive([
        'as' => 'jackson',
        'people' => [
            'jackson' => ['id' => 101, 'email' => 'jackson.horn@monthaus.com', 'role' => 'agent'],
            'jon'     => ['id' => 102, 'email' => 'jonathan.boxer@monthaus.com', 'role' => 'agent'],
            'nolink'  => ['id' => 103, 'email' => 'new.agent@monthaus.com', 'role' => 'agent'],
            'nikki'   => ['id' => 1,   'email' => 'nikki.boxer@monthaus.com', 'role' => 'super_admin'],
            'sierrah' => ['id' => 105, 'email' => 'sierrah.smith@monthaus.com', 'role' => 'agent'],
            'teamlink' => ['id' => 106, 'email' => 'scott.weber@monthaus.com', 'role' => 'agent'],
        ],
        'db' => [
            'migrated' => true,
            'users' => [
                ['id' => 101, 'first_name' => 'Jackson', 'last_name' => 'Horn', 'email' => 'jackson.horn@monthaus.com', 'role' => 'agent', 'is_active' => 1, 'intake_id' => 6],
                ['id' => 102, 'first_name' => 'Jonathan', 'last_name' => 'Boxer', 'email' => 'jonathan.boxer@monthaus.com', 'role' => 'agent', 'is_active' => 1, 'intake_id' => 30],
                ['id' => 106, 'first_name' => 'Scott', 'last_name' => 'Weber', 'email' => 'scott.weber@monthaus.com', 'role' => 'agent', 'is_active' => 1, 'intake_id' => 8],
                ['id' => 103, 'first_name' => 'New', 'last_name' => 'Agent', 'email' => 'new.agent@monthaus.com', 'role' => 'agent', 'is_active' => 1, 'intake_id' => null],
                ['id' => 105, 'first_name' => 'Sierrah', 'last_name' => 'Smith', 'email' => 'sierrah.smith@monthaus.com', 'role' => 'agent', 'is_active' => 1, 'intake_id' => 40],
                ['id' => 1,   'first_name' => 'Nikki', 'last_name' => 'Boxer', 'email' => 'nikki.boxer@monthaus.com', 'role' => 'super_admin', 'is_active' => 1, 'intake_id' => null],
            ],
            'intakes' => [
                ['id' => 6,  'agent_name' => 'Jackson Horn', 'slug' => 'jackson-horn', 'is_active' => 1, 'status' => 'active', 'headshot_url' => '', 'headshot_face_url' => '', 'entity_type' => 'agent', 'mh_email' => 'jackson.horn@monthaus.com', 'cell_phone' => '(970) 555-0100', 'web_status' => 'approved',
                 'email_forwarded' => 1, 'alt_email' => 'jackson.secret@gmail.com', 'fub_areas' => '["avon","vail"]'],
                ['id' => 7,  'agent_name' => 'Kimberlee Coates', 'slug' => 'kim-coates', 'is_active' => 1, 'status' => 'active', 'headshot_url' => '', 'headshot_face_url' => '', 'entity_type' => 'agent'],
                ['id' => 8,  'agent_name' => 'Weber Boxer Group', 'slug' => '', 'is_active' => 1, 'status' => 'active', 'headshot_url' => '', 'headshot_face_url' => '', 'entity_type' => 'team', 'initials' => 'WB'],
                ['id' => 40, 'agent_name' => 'Sierrah Smith', 'slug' => 'sierrah-smith', 'is_active' => 1, 'status' => 'active', 'headshot_url' => '', 'headshot_face_url' => '', 'entity_type' => 'agent'],
                ['id' => 30, 'agent_name' => 'Jonathan Boxer', 'slug' => 'jonathan-boxer', 'is_active' => 1, 'status' => 'active', 'headshot_url' => '', 'headshot_face_url' => '', 'entity_type' => 'agent'],
            ],
            'teams' => ['8' => [21, 23, 30]],
            'mls' => [
                ['id' => 1, 'intake_id' => 6, 'market' => 'aspen', 'mls_agent_id' => 'JHORN1'],
                ['id' => 2, 'intake_id' => 7, 'market' => 'vail', 'mls_agent_id' => 'KCSECRET'],
            ],
            'listings' => [
                ['market' => 'aspen', 'listing_key' => 'k1', 'mls_id' => '100', 'status' => 'Active', 'is_rental' => 0, 'property_type' => 'Residential', 'address' => '30 Smith Way', 'city' => 'Aspen',
                 'list_price' => 4500000, 'beds' => 4, 'baths' => 3, 'sqft' => 3000, 'primary_photo' => '', 'url' => 'https://site.monthaus.com/listing/1/30-smith-way', 'list_agent_name' => 'Jackson Horn'],
                ['market' => 'vail', 'listing_key' => 'k2', 'mls_id' => '200', 'status' => 'Active', 'is_rental' => 0, 'property_type' => 'Residential', 'address' => '9 Secret Ln', 'city' => 'Vail',
                 'list_price' => 1, 'beds' => 1, 'baths' => 1, 'sqft' => 1, 'primary_photo' => '', 'url' => 'https://site.monthaus.com/listing/2/kc', 'list_agent_name' => 'Kimberlee Coates'],
            ],
            'orders' => [
                ['id' => 11, 'intake_id' => 6, 'type' => 'business_cards', 'label' => 'JH cards', 'vendor' => 'Oakley', 'cost' => 250, 'ordered_at' => '2026-09-02', 'created_at' => '2026-09-02 10:00:00', 'billed_with_order_id' => null, 'receipt_file' => 'JHRECEIPT.pdf', 'receipt_orig_name' => 'jh-cards.pdf', 'paid_by' => 'broker', 'paid_broker_amount' => null, 'paid_mh_amount' => null,
                 'paid_direct' => 1,   // he paid the vendor himself (2026-11-16): still his spend, in the same words and the same totals
                 'status' => 'shipped', 'qty' => '500', 'tracking_number' => '1Z999JH', 'tracking_url' => 'https://www.ups.com/track?t=1Z999JH', 'delivered_at' => null, 'file_url' => 'https://www.dropbox.com/jh-cards-final',
                 'proof_file' => 'JHPROOF.png', 'proof_orig_name' => 'jh-cards-proof.png', 'proof_thumb' => 'JHPROOF_thumb.jpg', 'proof_uploaded_at' => '2026-09-01 10:00:00'],
                ['id' => 12, 'intake_id' => 6, 'type' => 'other', 'label' => 'JH flyers', 'vendor' => 'Local', 'cost' => 99.5, 'ordered_at' => '2026-09-10', 'created_at' => '2026-09-10 10:00:00', 'billed_with_order_id' => null, 'receipt_file' => null, 'receipt_orig_name' => null, 'paid_by' => '', 'paid_broker_amount' => null, 'paid_mh_amount' => null,
                 'status' => 'delivered', 'qty' => null, 'tracking_number' => null, 'tracking_url' => null, 'delivered_at' => '2026-09-20', 'file_url' => null,
                 'proof_file' => null, 'proof_orig_name' => null, 'proof_thumb' => null, 'proof_uploaded_at' => null],
                ['id' => 13, 'intake_id' => 7, 'type' => 'postcards', 'label' => 'KC postcards', 'vendor' => 'Oakley', 'cost' => 7777, 'ordered_at' => '2026-09-05', 'created_at' => '2026-09-05 10:00:00', 'billed_with_order_id' => null, 'receipt_file' => 'KCRECEIPT.pdf', 'receipt_orig_name' => 'kc.pdf', 'paid_by' => 'broker', 'paid_broker_amount' => null, 'paid_mh_amount' => null,
                 'status' => 'in_production', 'qty' => '250', 'tracking_number' => 'KCTRACK', 'tracking_url' => null, 'delivered_at' => null, 'file_url' => null,
                 'proof_file' => 'KCPROOF.png', 'proof_orig_name' => 'kc-secret-proof.png', 'proof_thumb' => 'KCPROOF_thumb.jpg', 'proof_uploaded_at' => '2026-09-01 10:00:00'],
                ['id' => 14, 'intake_id' => 8, 'type' => 'yard_signs', 'label' => 'WB signs', 'vendor' => 'Oakley', 'cost' => 4321, 'ordered_at' => '2026-08-20', 'created_at' => '2026-08-20 10:00:00', 'billed_with_order_id' => null, 'receipt_file' => null, 'receipt_orig_name' => null, 'paid_by' => 'split', 'paid_broker_amount' => 3000, 'paid_mh_amount' => 1321,
                 'status' => 'ordered', 'qty' => '6', 'tracking_number' => null, 'tracking_url' => null, 'delivered_at' => null, 'file_url' => null,
                 'proof_file' => null, 'proof_orig_name' => null, 'proof_thumb' => null, 'proof_uploaded_at' => null],
            ],
            'campaigns' => [
                ['id' => 21, 'intake_id' => 6, 'platform' => 'aspen_times', 'name' => 'JH Ad', 'budget' => 1234, 'billing_mode' => 'one_time', 'unit_rate' => null, 'unit_weekday' => null, 'unit_label' => null, 'start_date' => '2026-03-05', 'end_date' => null, 'created_at' => '2026-03-01 10:00:00', 'paid_by' => 'mont_haus', 'paid_broker_amount' => null, 'paid_mh_amount' => null,
                 'status' => 'active', 'medium' => 'print', 'ad_size' => 'Half page', 'split_group' => null, 'notes' => 'JH SECRET NOTE', 'sent' => 1],
                ['id' => 22, 'intake_id' => 7, 'platform' => 'vail_daily', 'name' => 'KC Ad', 'budget' => 8888, 'billing_mode' => 'one_time', 'unit_rate' => null, 'unit_weekday' => null, 'unit_label' => null, 'start_date' => '2026-03-05', 'end_date' => null, 'created_at' => '2026-03-01 10:00:00', 'paid_by' => 'broker', 'paid_broker_amount' => null, 'paid_mh_amount' => null,
                 'status' => 'active', 'medium' => 'digital', 'ad_size' => null, 'split_group' => null, 'notes' => 'KC SECRET NOTE', 'sent' => 1],
                ['id' => 23, 'intake_id' => 8, 'platform' => 'vail_daily', 'name' => 'WB Ad', 'budget' => null, 'billing_mode' => 'one_time', 'unit_rate' => null, 'unit_weekday' => null, 'unit_label' => null, 'start_date' => null, 'end_date' => null, 'created_at' => '2026-09-01 10:00:00', 'paid_by' => null, 'paid_broker_amount' => null, 'paid_mh_amount' => null,
                 'status' => 'planned', 'medium' => 'digital', 'ad_size' => null, 'split_group' => null, 'notes' => '', 'sent' => 0],
                // Memberships (sql/campaign_membership_v1.sql, 2026-10-14): Jackson's chamber, dues Mont Haus paid in
                // July 2026 (a month no other assertion counts), renewing next July; Kim's, which must never show for
                // anyone else; and one the team holds, shared.
                ['id' => 24, 'intake_id' => 6, 'platform' => 'membership', 'name' => 'Ridgway Chamber of Commerce', 'budget' => 350, 'billing_mode' => 'annual', 'unit_rate' => null, 'unit_weekday' => null, 'unit_label' => null, 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'created_at' => '2026-07-01 10:00:00', 'paid_by' => 'mont_haus', 'paid_broker_amount' => null, 'paid_mh_amount' => null,
                 'status' => 'active', 'medium' => 'membership', 'ad_size' => null, 'split_group' => null, 'notes' => 'JH MEMBER SECRET', 'sent' => 0, 'target_url' => 'https://www.ridgwaycolorado.com/chamber'],
                ['id' => 25, 'intake_id' => 7, 'platform' => 'membership', 'name' => 'KC Secret Club', 'budget' => 5555, 'billing_mode' => 'one_time', 'unit_rate' => null, 'unit_weekday' => null, 'unit_label' => null, 'start_date' => '2026-07-01', 'end_date' => '2027-06-30', 'created_at' => '2026-07-01 10:00:00', 'paid_by' => 'broker', 'paid_broker_amount' => null, 'paid_mh_amount' => null,
                 'status' => 'active', 'medium' => 'membership', 'ad_size' => null, 'split_group' => null, 'notes' => '', 'sent' => 0, 'target_url' => ''],
                ['id' => 26, 'intake_id' => 8, 'platform' => 'membership', 'name' => 'Vail Valley Partnership', 'budget' => null, 'billing_mode' => 'one_time', 'unit_rate' => null, 'unit_weekday' => null, 'unit_label' => null, 'start_date' => null, 'end_date' => null, 'created_at' => '2026-10-01 10:00:00', 'paid_by' => null, 'paid_broker_amount' => null, 'paid_mh_amount' => null,
                 'status' => 'planned', 'medium' => 'membership', 'ad_size' => null, 'split_group' => 26, 'notes' => '', 'sent' => 0, 'target_url' => ''],
            ],
            // Creatives on the placements (sql/creatives_v1.sql): an uploaded image with a
            // thumbnail, a PDF without one, and Kim's, which must never show for anyone else.
            'assets' => [
                ['id' => 31, 'campaign_id' => 21, 'label' => 'Half page', 'file_url' => 'https://www.dropbox.com/jh-ad-original', 'target_url' => null, 'file_type' => 'file', 'uploaded_at' => '2026-03-01 10:00:00',
                 'image_file' => 'JHAD.jpg', 'image_orig_name' => 'jh-ad.jpg', 'image_thumb' => 'JHAD_thumb.jpg', 'image_uploaded_at' => '2026-03-01 10:00:00'],
                ['id' => 33, 'campaign_id' => 21, 'label' => '', 'file_url' => '', 'target_url' => null, 'file_type' => 'file', 'uploaded_at' => '2026-03-02 10:00:00',
                 'image_file' => 'JHAD2.pdf', 'image_orig_name' => 'jh-ad-2.pdf', 'image_thumb' => null, 'image_uploaded_at' => '2026-03-02 10:00:00'],
                ['id' => 32, 'campaign_id' => 22, 'label' => 'KC Secret Creative', 'file_url' => 'https://www.dropbox.com/kc-ad-original', 'target_url' => null, 'file_type' => 'file', 'uploaded_at' => '2026-03-01 10:00:00',
                 'image_file' => 'KCAD.jpg', 'image_orig_name' => 'kc-ad.jpg', 'image_thumb' => 'KCAD_thumb.jpg', 'image_uploaded_at' => '2026-03-01 10:00:00'],
            ],
            // Pocket (off-MLS) listings: Jackson's, with a photo; one he sold (admin page only); Kim's, never his.
            'pocket' => [
                ['id' => 41, 'intake_id' => 6, 'address' => '77 Hidden Lane', 'city' => 'Ridgway', 'list_price' => 1250000, 'beds' => 3, 'baths' => 2.5, 'sqft' => 2100, 'is_rental' => 0, 'status' => 'available', 'notes' => 'JH POCKET SECRET NOTE',
                 'photo_file' => 'PKT.jpg', 'photo_orig_name' => 'hidden-lane.jpg', 'photo_thumb' => 'PKT_thumb.jpg', 'photo_uploaded_at' => '2026-10-14 10:00:00'],
                ['id' => 43, 'intake_id' => 6, 'address' => '9 Sold Pocket Way', 'city' => 'Ouray', 'list_price' => 500000, 'beds' => null, 'baths' => null, 'sqft' => null, 'is_rental' => 0, 'status' => 'sold', 'notes' => '',
                 'photo_file' => null, 'photo_orig_name' => null, 'photo_thumb' => null, 'photo_uploaded_at' => null],
                ['id' => 42, 'intake_id' => 7, 'address' => 'KC Secret Pocket Rd', 'city' => 'Vail', 'list_price' => 9999999, 'beds' => null, 'baths' => null, 'sqft' => null, 'is_rental' => 0, 'status' => 'available', 'notes' => '',
                 'photo_file' => 'KCPKT.jpg', 'photo_orig_name' => 'kc.jpg', 'photo_thumb' => null, 'photo_uploaded_at' => null],
            ],
            // Approvals (sql/approvals_v1.sql): one waiting for Jackson; Kim's, never his; a draft he must not see;
            // the team's, for its members; and one whose second version is still a draft (he sees version 1 only).
            'approvals' => [
                ['id' => 91, 'intake_id' => 6, 'title' => 'Vail Daily Half Page', 'notes' => 'JH NOTE: check the phone number', 'round' => 1, 'status' => 'sent', 'recipients' => '',
                 'sent_at' => '2026-11-29 18:00:00', 'sent_by' => 1, 'decided_at' => null, 'decided_by' => null, 'decided_name' => '', 'decision_notes' => null, 'created_by' => 1, 'created_at' => '2026-11-29 17:00:00', 'updated_at' => '2026-11-29 18:00:00'],
                ['id' => 92, 'intake_id' => 7, 'title' => 'KC SECRET BROCHURE', 'notes' => 'KC SECRET NOTES', 'round' => 1, 'status' => 'sent', 'recipients' => '',
                 'sent_at' => '2026-11-29 18:00:00', 'sent_by' => 1, 'decided_at' => null, 'decided_by' => null, 'decided_name' => '', 'decision_notes' => null, 'created_by' => 1, 'created_at' => '2026-11-29 17:00:00', 'updated_at' => '2026-11-29 18:00:00'],
                ['id' => 93, 'intake_id' => 6, 'title' => 'JH DRAFT POSTCARD', 'notes' => 'DRAFT NOTES', 'round' => 1, 'status' => 'draft', 'recipients' => '',
                 'sent_at' => null, 'sent_by' => null, 'decided_at' => null, 'decided_by' => null, 'decided_name' => '', 'decision_notes' => null, 'created_by' => 1, 'created_at' => '2026-11-29 17:00:00', 'updated_at' => '2026-11-29 17:00:00'],
                ['id' => 94, 'intake_id' => 8, 'title' => 'WB Summer Ad', 'notes' => '', 'round' => 1, 'status' => 'sent', 'recipients' => '30',
                 'sent_at' => '2026-11-28 18:00:00', 'sent_by' => 1, 'decided_at' => null, 'decided_by' => null, 'decided_name' => '', 'decision_notes' => null, 'created_by' => 1, 'created_at' => '2026-11-28 17:00:00', 'updated_at' => '2026-11-28 18:00:00'],
                ['id' => 95, 'intake_id' => 6, 'title' => 'JH Sign Rider', 'notes' => 'V2 DRAFT NOTES', 'round' => 2, 'status' => 'draft', 'recipients' => '',
                 'sent_at' => '2026-11-20 18:00:00', 'sent_by' => 1, 'decided_at' => '2026-11-21 18:00:00', 'decided_by' => 101, 'decided_name' => 'Jackson Horn', 'decision_notes' => 'Make the logo bigger', 'created_by' => 1, 'created_at' => '2026-11-20 17:00:00', 'updated_at' => '2026-11-22 17:00:00'],
            ],
            'approval_files' => [
                ['id' => 911, 'approval_id' => 91, 'round' => 1, 'file' => 'AP91.jpg', 'orig_name' => 'vail-daily-half.jpg', 'thumb' => 'AP91_thumb.jpg', 'bytes' => 2000000, 'sort_order' => 1],
                ['id' => 912, 'approval_id' => 91, 'round' => 1, 'file' => 'AP91.pdf', 'orig_name' => 'vail-daily-half-print.pdf', 'thumb' => null, 'bytes' => 9000000, 'sort_order' => 2],
                ['id' => 921, 'approval_id' => 92, 'round' => 1, 'file' => 'KCAP.pdf', 'orig_name' => 'kc-secret.pdf', 'thumb' => null, 'bytes' => 1, 'sort_order' => 1],
                ['id' => 931, 'approval_id' => 93, 'round' => 1, 'file' => 'JHDRAFT.jpg', 'orig_name' => 'draft-postcard.jpg', 'thumb' => null, 'bytes' => 1, 'sort_order' => 1],
                ['id' => 941, 'approval_id' => 94, 'round' => 1, 'file' => 'WBAD.gif', 'orig_name' => 'wb-summer.gif', 'thumb' => 'WBAD_thumb.jpg', 'bytes' => 1, 'sort_order' => 1],
                ['id' => 951, 'approval_id' => 95, 'round' => 1, 'file' => 'RIDER1.jpg', 'orig_name' => 'rider-v1.jpg', 'thumb' => null, 'bytes' => 1, 'sort_order' => 1],
                ['id' => 952, 'approval_id' => 95, 'round' => 2, 'file' => 'RIDER2.jpg', 'orig_name' => 'rider-v2-unsent.jpg', 'thumb' => null, 'bytes' => 1, 'sort_order' => 1],
            ],
            'approval_events' => [
                ['id' => 1, 'approval_id' => 95, 'round' => 1, 'kind' => 'sent', 'user_id' => 1, 'who' => 'Nikki Boxer', 'notes' => 'FIRST TRY NOTES', 'detail' => 'Emailed Jackson Horn', 'created_at' => '2026-11-20 18:00:00'],
                ['id' => 2, 'approval_id' => 95, 'round' => 1, 'kind' => 'changes', 'user_id' => 101, 'who' => 'Jackson Horn', 'notes' => 'Make the logo bigger', 'detail' => '', 'created_at' => '2026-11-21 18:00:00'],
                ['id' => 3, 'approval_id' => 91, 'round' => 1, 'kind' => 'sent', 'user_id' => 1, 'who' => 'Nikki Boxer', 'notes' => 'JH NOTE: check the phone number', 'detail' => 'Emailed Jackson Horn', 'created_at' => '2026-11-29 18:00:00'],
            ],
            // Elevation plans (sql/elevation_plans_v1.sql): Jackson's working plan and one he saved; Kim's, never his.
            'plans' => [
                ['id' => 81, 'intake_id' => 6, 'kind' => 'working', 'name' => '', 'plan' => '{"goal":450000,"tax":30,"expenses":60000,"split":70,"price":4000000,"rate":2.5,"weeks":48,"apptRate":10,"agreeRate":40,"closeRate":75,"q1":20,"q2":25,"q3":30,"q4":25,"markets":["Aspen"],"n1":"JH WORKING NOTE","n2":"","n3":""}',
                 'leads' => '{"need":350,"budget":15000,"weeks":48,"channels":[{"id":"social","name":"Social media","custom":false,"hint":"","rows":[{"id":"r1","name":"DMs","qty":40,"unit":"messages","hours":6,"cost":0,"conv":3,"note":""}]}],"tools":[]}',
                 'created_at' => '2026-10-17 09:00:00', 'updated_at' => '2026-10-17 10:00:00'],
                ['id' => 82, 'intake_id' => 6, 'kind' => 'saved', 'name' => 'JH 2027 plan', 'plan' => '{"goal":400000,"tax":30,"expenses":60000,"split":70,"price":4000000,"rate":2.5,"weeks":48,"apptRate":10,"agreeRate":40,"closeRate":75,"q1":20,"q2":25,"q3":30,"q4":25,"markets":["Vail"],"n1":"","n2":"","n3":""}',
                 'leads' => '{"need":350,"budget":15000,"weeks":48,"channels":[],"tools":[]}', 'created_at' => '2026-10-16 09:00:00', 'updated_at' => '2026-10-16 09:00:00'],
                ['id' => 83, 'intake_id' => 7, 'kind' => 'saved', 'name' => 'KC SECRET PLAN', 'plan' => '{"goal":999,"tax":30,"expenses":0,"split":70,"price":1,"rate":2.5,"weeks":48,"apptRate":10,"agreeRate":40,"closeRate":75,"q1":25,"q2":25,"q3":25,"q4":25,"markets":[],"n1":"KC SECRET NOTE","n2":"","n3":""}',
                 'leads' => '{"need":1,"budget":1,"weeks":48,"channels":[],"tools":[]}', 'created_at' => '2026-10-16 09:00:00', 'updated_at' => '2026-10-16 09:00:00'],
            ],
            'qr' => [
                ['id' => 1, 'code' => 'jhorn-yard', 'intake_id' => 6,  'label' => 'JH Yard Sign',     'dest_type' => 'profile', 'dest_url' => null, 'is_active' => 1, 'scan_count' => 4],
                ['id' => 5, 'code' => 'jhorn-oh',   'intake_id' => 6,  'label' => 'JH Open House',    'dest_type' => 'url', 'dest_url' => 'https://monthaus.com/oh', 'is_active' => 0, 'scan_count' => 0],
                ['id' => 2, 'code' => 'wb-office',  'intake_id' => 8,  'label' => 'WB Office Window', 'dest_type' => 'url', 'dest_url' => 'https://monthaus.com/weber-boxer', 'is_active' => 1, 'scan_count' => 9],
                ['id' => 3, 'code' => 'jboxer-yard','intake_id' => 30, 'label' => 'JB Yard Sign',     'dest_type' => 'profile', 'dest_url' => null, 'is_active' => 1, 'scan_count' => 1],
                ['id' => 4, 'code' => 'kcoates-oh', 'intake_id' => 7,  'label' => 'KC Secret Sign',   'dest_type' => 'url', 'dest_url' => 'https://monthaus.com/kc', 'is_active' => 1, 'scan_count' => 2],
                ['id' => 6, 'code' => 'kc-open',    'intake_id' => 7,  'label' => 'Open House',       'dest_type' => 'url', 'dest_url' => 'https://monthaus.com/listing/24972', 'is_active' => 1, 'scan_count' => 3],
            ],
            // qr_code_shares (sql/qr_code_shares_v1.sql, 2026-10-26): Kim's open house code on Jackson's portal too.
            'shares' => [['qr_id' => 6, 'intake_id' => 6]],
            'shares_migrated' => true,
        ],
    ], $over);
}

// ── Server ───────────────────────────────────────────────────────────────────
$PORT = 8931 + (getmypid() % 200);
// A stand-in for SendGrid: records each payload, answers as the scenario says.
file_put_contents($SB . '/fake_sendgrid.php', <<<'PHP'
<?php
file_put_contents(__DIR__ . '/mail.log', file_get_contents('php://input') . "\n", FILE_APPEND);
$scen = json_decode(file_get_contents(__DIR__ . '/scenario.json'), true);
http_response_code(!empty($scen['mail_fails']) ? 500 : 202);
PHP);
$log  = $SB . '/server.log';
file_put_contents($SB . '/scenario.json', json_encode(scenario()));
@mkdir($SB . '/apmail');
$pid = (int)trim(shell_exec(sprintf('PHP_CLI_SERVER_WORKERS=4 MH_AP_MAIL_DIR=' . escapeshellarg($SB . '/apmail') . ' MH_BOARDS_CACHE=' . escapeshellarg($SB . '/boards.json') . ' MH_SENDGRID_URL=%s php -n -d extension=curl -d extension=mbstring -d session.save_path=%s -S 127.0.0.1:%d -t %s > %s 2>&1 & echo $!',
    escapeshellarg("http://127.0.0.1:{$PORT}/fake_sendgrid.php"), escapeshellarg($SB), $PORT, escapeshellarg($SB), escapeshellarg($log))));
register_shutdown_function(function () use ($pid, $SB) { if ($pid > 0) @exec("kill {$pid} 2>/dev/null"); @exec('rm -rf ' . escapeshellarg($SB)); });
for ($i = 0, $up = false; $i < 60 && !$up; $i++) { $fp = @fsockopen('127.0.0.1', $PORT, $e, $s, 0.2); if ($fp) { fclose($fp); $up = true; } else usleep(120000); }
if (!$up) { fwrite(STDERR, "FATAL: server did not start\n" . @file_get_contents($log)); exit(1); }

/** Request as $who; returns [status, location, body]. */
function req(string $who, string $path, ?array $post = null, array $over = []): array {
    global $PORT, $SB;
    file_put_contents($SB . '/scenario.json', json_encode(scenario(['as' => $who] + $over)));
    @unlink($SB . '/writes.log');
    @unlink($SB . '/mail.log');
    usleep(30000);   // let the file settle before the server reads it
    $ch = curl_init("http://127.0.0.1:{$PORT}{$path}");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 10]);
    if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $raw = (string)curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hlen = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $hdr = substr($raw, 0, $hlen); $body = substr($raw, $hlen);
    $loc = preg_match('/^Location:\s*(.+)$/mi', $hdr, $m) ? trim($m[1]) : '';
    return [$code, $loc, $body];
}
function writes(): array {
    global $SB;
    return is_file($SB . '/writes.log') ? array_map(fn($l) => json_decode($l, true), file($SB . '/writes.log', FILE_IGNORE_NEW_LINES)) : [];
}
function mails(): array {
    global $SB;
    return is_file($SB . '/mail.log') ? array_map(fn($l) => json_decode($l, true), file($SB . '/mail.log', FILE_IGNORE_NEW_LINES)) : [];
}
function no_fatal(string $body): bool { return !has($body, 'Fatal error') && !has($body, 'Uncaught') && !has($body, 'Warning:'); }

echo "render_portal.php\n\nWHO SEES WHAT\n";
[$c, , $b] = req('jackson', '/portal/qr.php');
ok('Jackson: page renders', $c === 200 && no_fatal($b), $b);
ok('Jackson sees his code', has($b, 'jhorn-yard') && has($b, 'JH Yard Sign'), $b);
ok('Jackson sees NOTHING of Kim\'s', !has($b, 'kcoates') && !has($b, 'KC Secret'));
ok('Jackson sees NOTHING of Weber Boxer\'s', !has($b, 'wb-office') && !has($b, 'jboxer-yard') && !has($b, 'Weber'));
ok('his paused code says paused and has no change button', has($b, 'JH Open House') && has($b, 'Paused')
   && substr_count($b, 'Change where it goes') === 2);   // his live yard sign and Kim's shared code (2026-10-26), never the paused one
ok('plain words for a profile destination', has($b, 'Your profile page on monthaus.com'));

[$c, , $b] = req('jackson', '/portal/');
ok('Jackson home renders and counts his codes and the one shared with him', $c === 200 && no_fatal($b) && has($b, 'You have 3 QR codes'), $b);
ok('home (2026-10-12): Profile card with the Hot Sheet line, Marketing, Listings and Tools sections', has($b, '>Profile<') && has($b, 'See and update')
   && has($b, 'Your public-facing info, Hot Sheet subscriptions, service areas and MLS boards.') && has($b, '>Marketing<') && has($b, '>Listings<') && has($b, '>Tools<') && has($b, 'Elevation Planner') && has($b, '>Templates<') && has($b, 'More coming soon') && has($b, 'Brand Tools')
   && has($b, 'href="mailto:jackson.horn@monthaus.com">jackson.horn@monthaus.com<') && has($b, 'href="tel:9705550100">970.555.0100<') && !has($b, 'Your marketing at Mont Haus') && !has($b, 'See the creative'), $b);
ok('every page ends with the Contact marketing form, posting back to the page it is on', has($b, 'action="/portal/contact.php"') && has($b, 'name="subject"') && has($b, 'name="back" value="/portal/"'), $b);
ok('the menu: Home, Profile, Marketing (Spend, Advertising, Collateral), Listings (My Listings), Tools (Templates, Brand Tools, QR Codes, Market Report, Elevation Planner)',
   has($b, 'class="pt-group ') && substr_count($b, 'class="pt-nav-a pt-group-btn"') === 3 && has($b, '>My Listings</a>') && has($b, '>Spend<') && has($b, '>Advertising<') && has($b, '>Collateral<')
   && has($b, '>Elevation Planner<') && has($b, '>Templates<') && has($b, '>QR Codes<') && has($b, '>Brand Tools<') && has($b, 'pt-menu-btn') && !has($b, 'Internal Hot Sheets</a>') && !has($b, 'Social Templates') && has($b, '>Profile</a>') && !has($b, '>My Profile</a>') && !has($b, 'My Marketing <i') && !has($b, 'My Tools <i'), $b);
[$c, , $b] = req('jackson', '/portal/advertising.php');
ok('a page in a group shows the group\'s sub-tabs with its own tab on', has($b, 'pt-subnav') && preg_match('#<a href="/portal/advertising.php" class="on">Advertising</a>#', $b) && has($b, '/portal/orders.php" class="">Collateral'), $b);
// Elevation Planner (2026-10-17): the page embeds the person's working plan and their saved plans, never anyone else's;
// every save names the owner; print and PDF answer only for the owner's ids. The old demo link is gone.
[$c, , $b] = req('jackson', '/portal/elevation.php');
ok('Elevation Planner: the three tabs, with Jackson\'s working plan and saved list embedded', $c === 200 && no_fatal($b)
   && has($b, 'id="ev-tab-planner"') && has($b, 'id="ev-tab-leads"') && has($b, 'id="ev-tab-saved"') && has($b, '"ready":true') && has($b, '"preview":false')
   && has($b, '"goal":450000') && has($b, 'JH WORKING NOTE') && has($b, 'JH 2027 plan') && has($b, '/assets/js/elevation.js') && !has($b, 'elevation-plan/'), $b);
ok('Jackson sees NOTHING of Kim\'s plans', !has($b, 'KC SECRET'), $b);
[$c, , $b] = req('nikki', '/portal/elevation.php?preview=6');
ok('an admin preview shows the agent\'s plan read-only', $c === 200 && no_fatal($b) && has($b, 'Preview: you can look through') && has($b, '"preview":true') && has($b, 'JH 2027 plan'), $b);
[$c, , $b] = req('nikki', '/portal/elevation_save.php?preview=6', ['csrf_token' => 'tok', 'action' => 'working', 'plan' => '{}', 'leads' => '{}']);
ok('a preview cannot save', $c === 403 && has($b, 'Preview') && !writes(), $b);
[$c, , $b] = req('jackson', '/portal/elevation_save.php', ['action' => 'working', 'plan' => '{}', 'leads' => '{}']);
ok('a save without the token is refused', $c === 400 && !writes(), $b);
$plan = '{"goal":500000,"tax":30,"expenses":60000,"split":70,"price":4000000,"rate":2.5,"weeks":48,"apptRate":10,"agreeRate":40,"closeRate":75,"q1":20,"q2":25,"q3":30,"q4":25,"markets":["Aspen","Vail"],"n1":"x","n2":"","n3":""}';
$leads = '{"need":350,"budget":15000,"weeks":48,"channels":[{"id":"social","name":"Social media","custom":false,"hint":"","rows":[{"id":"r1","name":"DMs","qty":40,"unit":"messages","hours":6,"cost":0,"conv":3,"note":""}]}],"tools":[{"id":"t1","name":"CRM","use":"","cost":99}]}';
[$c, , $b] = req('jackson', '/portal/elevation_save.php', ['csrf_token' => 'tok', 'action' => 'working', 'plan' => $plan, 'leads' => $leads]);
$w = writes();
ok('the working plan is rewritten on Jackson\'s own row', $c === 200 && has($b, '"ok":true') && count($w) === 1 && $w[0][0] === 'plan_update'
   && (int)$w[0][1][2] === 81 && (int)$w[0][1][3] === 6 && has($w[0][1][0], '"goal":500000') && has($w[0][1][1], '"name":"CRM"'), $b . json_encode($w));
[$c, , $b] = req('jackson', '/portal/elevation_save.php', ['csrf_token' => 'tok', 'action' => 'snapshot', 'name' => '  My   2027 plan ', 'plan' => $plan, 'leads' => $leads]);
$w = writes();
ok('a snapshot inserts a saved row for Jackson with the trimmed name', $c === 200 && has($b, '"ok":true') && count($w) === 1 && $w[0][0] === 'plan_insert'
   && (int)$w[0][1][0] === 6 && $w[0][1][1] === 'My 2027 plan', $b . json_encode($w));
[$c, , $b] = req('jackson', '/portal/elevation_save.php', ['csrf_token' => 'tok', 'action' => 'snapshot', 'plan' => 'not json', 'leads' => $leads]);
ok('a plan that is not a plan is refused', $c === 422 && !writes(), $b);
[$c, , $b] = req('jackson', '/portal/elevation_save.php', ['csrf_token' => 'tok', 'action' => 'rename', 'id' => 83, 'name' => 'Mine now']);
ok('renaming Kim\'s plan: not found, nothing written', $c === 404 && !writes(), $b);
[$c, , $b] = req('jackson', '/portal/elevation_save.php', ['csrf_token' => 'tok', 'action' => 'delete', 'id' => 83]);
ok('deleting Kim\'s plan: not found, nothing written', $c === 404 && !writes(), $b);
[$c, , $b] = req('jackson', '/portal/elevation_save.php', ['csrf_token' => 'tok', 'action' => 'delete', 'id' => 82]);
$w = writes();
ok('deleting his own plan binds his id and owner', $c === 200 && count($w) === 1 && $w[0][0] === 'plan_delete' && (int)$w[0][1][0] === 82 && (int)$w[0][1][1] === 6, $b);
[$c, , $b] = req('jackson', '/portal/elevation_print.php?id=82');
ok('the print view of his own saved plan', $c === 200 && no_fatal($b) && has($b, 'JH 2027 plan') && has($b, 'renderDocument') && has($b, 'Download PDF') && !has($b, 'KC SECRET'), $b);
[$c, , $b] = req('jackson', '/portal/elevation_print.php?id=working');
ok('the print view of the working plan', $c === 200 && no_fatal($b) && has($b, 'JH WORKING NOTE') && has($b, 'Working plan'), $b);
[$c, , $b] = req('jackson', '/portal/elevation_print.php?id=83');
ok('Kim\'s plan id on the print view: refused, nothing of hers shown', $c !== 200 && !has($b, 'KC SECRET'), $b);
[$c, , $b] = req('jackson', '/portal/elevation_pdf.php?id=83');
ok('Kim\'s plan id on the PDF: refused, nothing of hers shown', $c !== 200 && !has($b, 'KC SECRET'), $b);
[$c, , $b] = req('jackson', '/portal/brand.php');
ok('Brand Tools: the three open inside the portal (2026-10-18), the logo link at the guidelines\' Downloads', $c === 200 && no_fatal($b)
   && has($b, 'href="/portal/brand_guidelines.php"') && !has($b, 'brand_guidelines.php#') && has($b, 'See the guidelines') && has($b, 'href="/portal/business_cards.php"') && has($b, 'href="/portal/yard_signs.php"')
   && !has($b, 'target="_blank"'), $b);
[$c, , $b] = req('jackson', '/portal/brand_guidelines.php');
ok('Brand Guidelines inside the portal: the portal header and menu, the page\'s own sections and anchors, assets made absolute, styles scoped', $c === 200 && no_fatal($b)
   && has($b, 'class="pt-nav"') && has($b, 'id="downloads"') && has($b, 'href="#downloads"') && has($b, 'href="#logos"') && has($b, '/brand-guidelines/assets/logos/') && !has($b, 'src="assets/')
   && has($b, '.bg-embed{') && !preg_match('/^\s*body\s*\{/m', $b) && !has($b, 'class="bg-header"')
   && strpos($b, 'class="pt-jump"') > strpos($b, '<h1 class="pt-h1">Brand Guidelines</h1>') && !has($b, 'pt-subnav-wrap sticky jump'), $b);
[$c, , $b] = req('jackson', '/portal/business_cards.php');
ok('Business card templates inside the portal, with a lightbox and the section pills under the title', $c === 200 && no_fatal($b) && has($b, 'class="pt-nav"') && has($b, 'Front option 12') && has($b, 'Back option 5') && has($b, 'data-lb') && has($b, 'id="ptLb"')
   && strpos($b, 'class="pt-jump"') > strpos($b, '<h1 class="pt-h1">') && !has($b, 'pt-subnav-wrap sticky jump'), $b);
[$c, , $b] = req('jackson', '/portal/yard_signs.php');
ok('Yard sign templates inside the portal, section pills under the title', $c === 200 && no_fatal($b) && has($b, 'class="pt-nav"') && has($b, 'option-3-broker.png') && has($b, 'href="#option-3"') && has($b, 'id="option-3"') && substr_count($b, 'loading="lazy" data-lb') === 6, $b);

// Hot Sheets: the signed-in person's own subscription, never an id from the request. Since 2026-10-12 the form is on My Profile.
[$c, $loc, ] = req('jackson', '/portal/hotsheets.php');
ok('the old Hot Sheets page sends you to My Profile', $c === 302 && $loc === '/portal/profile.php#hotsheets', "{$c} {$loc}");
[$c, , $b] = req('jackson', '/portal/profile.php');
ok('Jackson: My Profile renders with Hot Sheets, not subscribed, every area offered', $c === 200 && no_fatal($b) && has($b, 'Not subscribed')
   && has($b, 'Roaring Fork Valley') && has($b, 'Front Range') && has($b, 'Twice a week'), $b);
ok('…his name and email read-only, his board id, his listing as a card, and nothing of Kim\'s', has($b, 'Jackson Horn') && has($b, 'jackson.horn@monthaus.com')
   && has($b, 'JHORN1') && has($b, '30 Smith Way') && has($b, '$4,500,000') && has($b, 'View on the website') && has($b, 'pt-lstatus active">Active<')
   && !has($b, 'KCSECRET') && !has($b, 'Secret Ln') && !has($b, 'bio_short') && !has($b, 'name="cell_phone"')
   && has($b, 'site.monthaus.com/jackson-horn') && has($b, 'Profile page ↗') && has($b, '/jackson-horn-listings') && has($b, 'Listings page ↗') && has($b, 'Social + Digital') && has($b, 'Personal Website'), $b);
ok('…an anchors row in the header band (above the title), listings last, no message section (the form is the footer now)', has($b, 'href="#hotsheets"') && has($b, 'href="#areas"') && has($b, 'href="#listings"')
   && strpos($b, 'pt-subnav-wrap sticky') < strpos($b, '<main class="pt-main">') && strpos($b, 'id="listings"') > strpos($b, 'id="hotsheets"') && !has($b, 'id="message"') && has($b, 'id="contact-marketing"'), $b);
[$c, $loc, ] = req('jackson', '/portal/hotsheets.php', ['csrf_token' => 'tok', 'action' => 'save', 'frequency' => 'daily', 'areas' => ['vail-valley', 'bogus']]);
$w = writes(); $m = mails();
ok('saving creates his row and keeps only real areas', ($w[0][0] ?? '') === 'hs_subscribe' && ($w[1][0] ?? '') === 'hs_update'
   && ($w[1][1] ?? []) === ['daily', '["vail-valley"]', 601], json_encode($w));
ok('…marketing@ is told what changed, and a note goes on his agent page', ($m[0]['subject'] ?? '') === 'Profile change: Jackson Horn (Hot Sheet subscription)'
   && has($m[0]['content'][1]['value'] ?? '', 'Vail Valley') && has($m[0]['content'][1]['value'] ?? '', 'Daily') && ($m[0]['reply_to']['email'] ?? '') === 'jackson.horn@monthaus.com'
   && ($note = array_values(array_filter($w, fn($x) => $x[0] === 'note'))[0] ?? null) && (int)$note[1][0] === 6 && has($note[1][1], 'Hot Sheet subscription'), json_encode($w) . json_encode($m));
ok('…then back to My Profile', $c === 302 && $loc === '/portal/profile.php#hotsheets', "{$c} {$loc}");
req('jackson', '/portal/hotsheets.php', ['csrf_token' => 'bad', 'action' => 'save', 'areas' => ['vail-valley']]);
ok('a bad form token saves nothing', writes() === [] && mails() === [], json_encode(writes()));

echo "\nMY PROFILE\n";
[$c, , $b] = req('jackson', '/portal/profile.php');
ok('a forwarded Mont Haus email says where it goes (Nikki, 2026-10-14); the service-areas hint no longer says one per line',
   $c === 200 && has($b, 'Your Mont Haus email forwards to jackson.secret@gmail.com.') && !has($b, 'One area per line'), $b);
[, , $b] = req('sierrah', '/portal/profile.php');
ok('no forwarding, no note', !has($b, 'forwards to') && !has($b, 'jackson.secret'), $b);
ok('no listings: the card offers an off-market listing by email (Nikki, 2026-10-14)', has($b, "If that is wrong or if you'd like to add an Off-Market Listing, email") && has($b, 'mailto:marketing@monthaus.com'), $b);
[, , $b] = req('jackson', '/portal/profile.php');
ok('his pocket listing sits with his listings: badge, photo by thumbnail, specs, no MLS link, no admin note (2026-10-14)',
   has($b, '77 Hidden Lane') && has($b, 'Pocket listing') && has($b, 'asset.php?pocket=41&amp;thumb=1') && has($b, '3 bd · 2.5 ba · 2,100 sq ft') && has($b, '$1,250,000')
   && has($b, 'Not on the MLS or the website.') && !has($b, 'POCKET SECRET'), $b);
ok('…his sold one and Kim\'s stay off', !has($b, 'Sold Pocket') && !has($b, 'KC Secret Pocket') && !has($b, 'pocket=42') && !has($b, 'pocket=43'), $b);
[$c, $loc] = req('jackson', '/portal/profile.php', ['csrf_token' => 'tok', 'action' => 'social',
    'social_instagram' => 'https://www.instagram.com/@jhorn/?hl=en', 'social_facebook' => 'www.facebook.com/monthaus/', 'social_linkedin' => 'https://www.linkedin.com/in/jackson-horn/',
    'social_tiktok' => '@jh', 'website_url' => 'jacksonhorn.com']);
$w = writes(); $m = mails();
ok('handles are parsed from whatever was pasted and stored bare; the website gets https://; HIS row only', $c === 302 && $loc === '/portal/profile.php#social'
   && ($w[0][0] ?? '') === 'intake_update' && ($w[0][1] ?? []) === ['jhorn', 'monthaus', 'jackson-horn', 'jh', 'https://jacksonhorn.com', 6], json_encode($w));
ok('…noted on his agent page and emailed to marketing@ with before and after', ($w[1][0] ?? '') === 'note' && has($w[1][1][1] ?? '', 'Instagram') && (int)($w[1][1][2] ?? 0) === 101
   && ($m[0]['subject'] ?? '') === 'Profile change: Jackson Horn (social media links)' && has($m[0]['content'][1]['value'] ?? '', 'jackson-horn') && has($m[0]['content'][1]['value'] ?? '', 'Before'), json_encode($w) . json_encode($m));
req('jackson', '/portal/profile.php', ['csrf_token' => 'tok', 'action' => 'social', 'social_instagram' => 'mont.haus']);
ok('a handle with a dot in it is still a handle', (writes()[0][1] ?? []) === ['mont.haus', 6], json_encode(writes()));
req('jackson', '/portal/profile.php', ['csrf_token' => 'tok', 'action' => 'bio', 'bio_text' => '<p>Hi <script>x()</script><b onclick="y()">there</b></p>', 'bio_short' => 'ignored']);
$w = writes();
ok('the bio keeps safe tags only, and there is no short bio any more', ($w[0][0] ?? '') === 'intake_update' && ($w[0][1] ?? []) === ['<p>Hi x()<b>there</b></p>', 6], json_encode($w));
req('jackson', '/portal/profile.php', ['csrf_token' => 'tok', 'action' => 'social', 'social_instagram' => '']);
ok('nothing changed: nothing written, nothing sent', writes() === [] && mails() === [], json_encode(writes()));
req('jackson', '/portal/profile.php', ['csrf_token' => 'tok', 'action' => 'phone', 'cell_phone' => '970 555 0100']);
ok('the phone is not editable on the portal: a posted phone writes nothing', writes() === [] && mails() === [], json_encode(writes()));
req('jackson', '/portal/profile.php', ['csrf_token' => 'nope', 'action' => 'social', 'social_instagram' => 'x']);
ok('a bad form token writes nothing', writes() === [] && mails() === [], json_encode(writes()));
req('nikki', '/portal/profile.php?preview=6', ['csrf_token' => 'tok', 'action' => 'social', 'social_instagram' => 'x']);
ok('an admin preview cannot change their details', writes() === [] && mails() === [], json_encode(writes()));
req('jackson', '/portal/profile.php', ['csrf_token' => 'tok', 'action' => 'areas', 'service_area' => "Aspen\r\nVail Valley\n\n"]);
$w = writes();
ok('service areas: one per line in the box, stored the admin way with semicolons', ($w[0][0] ?? '') === 'intake_update' && ($w[0][1] ?? []) === ['Aspen; Vail Valley', 6], json_encode($w));
req('jackson', '/portal/profile.php', ['csrf_token' => 'tok', 'action' => 'towns', 'fub_areas' => ['vail', 'breckenridge', 'avon', 'bogus']]);
$w = writes(); $m = mails(); $h = $m[0]['content'][1]['value'] ?? '';
ok('towns served: real keys only, sorted, stored as JSON', ($w[0][0] ?? '') === 'intake_update' && ($w[0][1] ?? []) === ['["avon","breckenridge","vail"]', 6], json_encode($w));
ok('…and the alert reads as town names by area with what was added, never the JSON keys (Nikki, 2026-11-04)', ($m[0]['subject'] ?? '') === 'Profile change: Jackson Horn (towns served)'
   && has($h, 'Added:</span> Breckenridge') && !has($h, 'Removed:') && has($h, 'Now (3):') && has($h, 'Vail Valley: Vail, Avon') && has($h, 'Summit County: Breckenridge')
   && !has($h, '"avon"') && !has($h, '<th') && ($note = array_values(array_filter($w, fn($x) => $x[0] === 'note'))[0] ?? null) && has($note[1][1], 'Towns: added Breckenridge; now 3: Vail Valley: Vail, Avon | Summit County: Breckenridge'), json_encode($m) . json_encode($w));
[$c, $loc] = req('jackson', '/portal/contact.php', ['csrf_token' => 'tok', 'back' => '/portal/spend.php', 'subject' => 'New headshot', 'message' => 'Can we book one?']);
$w = writes(); $m = mails();
ok('the footer form saves a request, emails marketing@ with Reply-To him, and returns to the page it was sent from', $c === 302 && $loc === '/portal/spend.php#contact-marketing'
   && ($w[0][0] ?? '') === 'request' && ($w[0][1][2] ?? '') === 'contact' && (int)($w[0][1][0] ?? 0) === 6
   && has($m[0]['subject'] ?? '', 'Portal message: New headshot') && ($m[0]['reply_to']['email'] ?? '') === 'jackson.horn@monthaus.com' && ($w[1][1][0] ?? '') === 'sent', json_encode($w) . json_encode($m));
[$c, $loc] = req('jackson', '/portal/contact.php', ['csrf_token' => 'tok', 'back' => 'https://evil.example.com/', 'subject' => 'x', 'message' => 'y']);
ok('…a back address off the portal is ignored', $loc === '/portal/#contact-marketing', $loc);
req('nikki', '/portal/contact.php?preview=6', ['csrf_token' => 'tok', 'back' => '/portal/', 'subject' => 'x', 'message' => 'y']);
ok('…a preview sends nothing', writes() === [] && mails() === [], json_encode(writes()));

// 2026-10-08 (Nikki): a login is the PERSON's; the team's marketing is a section on each member's portal.
[$c, , $b] = req('jon', '/portal/qr.php');
ok('Jonathan: his own code and the team\'s code shown', has($b, 'wb-office') && has($b, 'jboxer-yard'), $b);
ok('Jonathan: his own code is "Your profile page"', has($b, 'Your profile page on monthaus.com'), $b);
ok('Jonathan sees NOTHING of Jackson\'s or Kim\'s', !has($b, 'jhorn') && !has($b, 'kcoates'));
[, , $b] = req('jon', '/portal/');
ok('Jonathan\'s home greets HIM and counts both codes', has($b, 'Hello, Jonathan') && !has($b, 'Hello, Weber') && has($b, 'You have 2 QR codes'), $b);
ok('…with the team\'s cards under My Marketing, prefixed with its initials (2026-10-14)', has($b, '>WB Advertising<') && has($b, '>WB Collateral<') && has($b, '>WB Marketing Spend<')
   && strpos($b, '>WB Advertising<') > strpos($b, '>Marketing<') && strpos($b, '>WB Advertising<') < strpos($b, '>Tools<') && !has($b, 'pt-team'), $b);
[$c, , $b] = req('teamlink', '/portal/');
ok('a login pointed at the team row is refused with the reason', $c === 403 && has($b, 'linked to the team account') && has($b, 'Weber Boxer Group'), "{$c} {$b}");
[, , $b] = req('nikki', '/portal/?preview=8');
ok('an admin previewing the team row sees the team alone, no team section', has($b, 'Hello, Weber Boxer Group') && !has($b, 'pt-team'), $b);

echo "\nSOMEONE ELSE'S CODE\n";
[$c, , $b] = req('jackson', '/portal/qr.php?edit=4');
ok('?edit= with Kim\'s code id shows no form and none of her data', !has($b, 'Where should') && !has($b, 'KC Secret'), $b);
[$c, $loc] = req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 4, 'dest_type' => 'url', 'dest_url' => 'https://monthaus.com/hijack']);
ok('POST for Kim\'s code writes nothing', writes() === [], json_encode(writes()));
ok('…and redirects back without an edit form', $c === 302 && !has($loc, 'edit='), "{$c} {$loc}");
[$c, $loc] = req('jon', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest_type' => 'profile']);
ok('Weber Boxer cannot change Jackson\'s code', writes() === [], json_encode(writes()));

echo "\nA SHARED CODE (qr_code_shares, 2026-10-26)\n";
[$c, , $b] = req('jackson', '/portal/qr.php');
ok('Jackson sees Kim\'s open house code, named as hers and shared', has($b, 'kc-open') && has($b, 'Kimberlee Coates · shared with you'), $b);
ok('…but still nothing of her unshared code', !has($b, 'kcoates') && !has($b, 'KC Secret'));
ok('each card: Profile page (My profile or his teammate), Listings page (My listings or the team\'s), Other (2026-11-16)', substr_count($b, 'value="profile"') === 2
   && substr_count($b, '>My profile</option>') === 2 && substr_count($b, '<option value="kim-coates">Kimberlee Coates</option>') === 2
   && substr_count($b, '>My listings</option>') === 2 && substr_count($b, '<option value="team:coates-horn">Coates Horn listings</option>') === 2
   && substr_count($b, 'value="custom"') === 2 && !has($b, 'Weber Boxer Group listings') && !has($b, 'Custom URL'), $b);
ok('"Your pages" links every choice once, above the cards', has($b, 'class="pt-qr-ref"') && has($b, '/jackson-horn" target="_blank" rel="noopener">My profile ↗')
   && has($b, '/jackson-horn-listings" target="_blank" rel="noopener">My listings ↗') && has($b, '/coates-horn-listings" target="_blank" rel="noopener">Coates Horn listings ↗')
   && has($b, '/kim-coates" target="_blank" rel="noopener">Kimberlee Coates&#039;s profile ↗'), $b);
[$c, , $b] = req('jackson', '/portal/qr.php?edit=6');
ok('the old ?edit= address shows the list, not a separate page', $c === 200 && !has($b, 'Where should') && has($b, 'Your QR codes'), $b);
[$c, $loc] = req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 6, 'dest_type' => 'url', 'dest_url' => 'https://monthaus.com/listing/25001']);
$w = writes();
ok('…and change where it goes: the one shared row is updated, logged with his user id', ($w[0][0] ?? '') === 'update_qr' && ($w[0][1] ?? []) === ['url', 'https://monthaus.com/listing/25001', 6]
   && ($w[1][0] ?? '') === 'log_change' && (int)($w[1][1][4] ?? 0) === 101 && $c === 302 && $loc === '/portal/qr.php', json_encode($w) . " {$c} {$loc}");
[, , $b] = req('jon', '/portal/qr.php');
ok('a share reaches only the agent named: Jonathan does not see it', !has($b, 'kc-open'), $b);
req('jon', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 6, 'dest_type' => 'url', 'dest_url' => 'https://monthaus.com/hijack']);
ok('…and cannot change it', writes() === [], json_encode(writes()));
[, , $b] = req('jackson', '/portal/qr.php', null, ['db' => ['shares_migrated' => false]]);
ok('before qr_code_shares_v1.sql: the page works and the share simply is not there', has($b, 'jhorn-yard') && !has($b, 'kc-open'), $b);
[, , $b] = req('jackson', '/portal/', null, ['db' => ['shares_migrated' => false]]);
ok('…and home counts two', has($b, 'You have 2 QR codes'), $b);
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 6, 'dest_type' => 'url', 'dest_url' => 'https://monthaus.com/x'], ['db' => ['shares_migrated' => false]]);
ok('…and a POST for it writes nothing', writes() === [], json_encode(writes()));

echo "\nCHANGING A DESTINATION\n";
[$c, $loc] = req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest_type' => 'url', 'dest_url' => 'https://monthaus.com/listing.php?k=1']);
$w = writes();
ok('a monthaus.com page is saved', ($w[0][0] ?? '') === 'update_qr' && ($w[0][1] ?? []) === ['url', 'https://monthaus.com/listing.php?k=1', 1], json_encode($w));
ok('…and logged with his user id', ($w[1][0] ?? '') === 'log_change' && (int)($w[1][1][4] ?? 0) === 101, json_encode($w));
ok('…then back to the list', $c === 302 && $loc === '/portal/qr.php', "{$c} {$loc}");
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest_type' => 'url', 'dest_url' => 'monthaus.com/no-scheme']);
ok('an address without https:// gets it added', (writes()[0][1][1] ?? '') === 'https://monthaus.com/no-scheme', json_encode(writes()));
[$c, $loc] = req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest_type' => 'url', 'dest_url' => 'https://evil.example.com/']);
ok('a page on another site is allowed (any https address since 2026-11-16)', (writes()[0][1] ?? []) === ['url', 'https://evil.example.com/', 1] && $loc === '/portal/qr.php', json_encode(writes()) . " {$loc}");
[$c, $loc] = req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest' => 'custom', 'dest_url' => 'http://plain.example.com/']);
ok('…but not without https', writes() === [] && $loc === '/portal/qr.php', json_encode(writes()));
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest' => 'profile', 'profile_pick' => 'kim-coates']);
ok('Profile page: a teammate\'s profile can be chosen', (writes()[0][1] ?? []) === ['url', 'https://site.monthaus.com/kim-coates', 1] || str_ends_with((string)(writes()[0][1][1] ?? ''), '/kim-coates'), json_encode(writes()));
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest' => 'profile', 'profile_pick' => 'jonathan-boxer']);
ok('…someone who is not on his team cannot', writes() === [], json_encode(writes()));
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest' => 'listings', 'listings_pick' => 'team:coates-horn']);
ok('Listings page: the team\'s page by its dropdown', str_ends_with((string)(writes()[0][1][1] ?? ''), '/coates-horn-listings'), json_encode(writes()));
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest' => 'listings']);
$w = writes();
ok('My Listings saves the agent\'s own listings page as a url destination', ($w[0][1][0] ?? '') === 'url' && str_ends_with((string)($w[0][1][1] ?? ''), '/jackson-horn-listings') && ($w[0][1][2] ?? 0) === 1, json_encode($w));
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 6, 'dest' => 'listings']);
ok('…and on a code shared with him it is still HIS listings page', str_ends_with((string)(writes()[0][1][1] ?? ''), '/jackson-horn-listings'), json_encode(writes()));
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 6, 'dest' => 'profile']);
ok('My agent profile on a shared code is HIS profile, stored as an address', (writes()[0][1][0] ?? '') === 'url' && str_ends_with((string)(writes()[0][1][1] ?? ''), '/jackson-horn'), json_encode(writes()));
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest' => 'profile']);
ok('My agent profile on his own code, already there, is no change', writes() === [], json_encode(writes()));
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest' => 'team:coates-horn']);
ok('his team\'s listings page can be chosen', (writes()[0][1][0] ?? '') === 'url' && str_ends_with((string)(writes()[0][1][1] ?? ''), '/coates-horn-listings'), json_encode(writes()));
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest' => 'team:weberboxergroup']);
ok('…a team he is not in cannot', writes() === [], json_encode(writes()));
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 1, 'dest' => 'custom', 'dest_url' => 'https://monthaus.com/listing/25001']);
ok('Custom URL saves the typed address', (writes()[0][1] ?? []) === ['url', 'https://monthaus.com/listing/25001', 1], json_encode(writes()));
req('jon', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 2, 'dest' => 'team:weberboxergroup']);
ok('a member can point the team\'s code at the team\'s listings page', str_ends_with((string)(writes()[0][1][1] ?? ''), '/weberboxergroup-listings') && (writes()[0][1][2] ?? 0) === 2, json_encode(writes()));
req('jackson', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 5, 'dest_type' => 'url', 'dest_url' => 'https://monthaus.com/x']);
ok('a paused code cannot be changed', writes() === [], json_encode(writes()));
req('jon', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 2, 'dest_type' => 'profile']);
ok('My agent profile on a team\'s code is the member\'s own profile, as an address', (writes()[0][1][0] ?? '') === 'url' && str_ends_with((string)(writes()[0][1][1] ?? ''), '/jonathan-boxer'), json_encode(writes()));
req('jon', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 3, 'dest_type' => 'url', 'dest_url' => 'https://monthaus.com/jb']);
ok('a member\'s own code can be changed from his portal', (writes()[0][1][2] ?? 0) === 3, json_encode(writes()));
req('jon', '/portal/qr.php', ['csrf_token' => 'tok', 'id' => 2, 'dest_type' => 'url', 'dest_url' => 'https://monthaus.com/wb2']);
ok('…and so can the team\'s code', (writes()[0][1][2] ?? 0) === 2, json_encode(writes()));
req('jackson', '/portal/qr.php', ['csrf_token' => 'nope', 'id' => 1, 'dest_type' => 'profile']);
ok('a bad form token writes nothing', writes() === [], json_encode(writes()));
[, , $b] = req('jackson', '/portal/qr.php');
ok('his own code opens on Profile page with My profile selected', has($b, 'name="dest" value="profile" checked') && has($b, '<option value="me" selected>My profile</option>'), $b);
[, , $b] = req('jon', '/portal/qr.php');
ok('on a team\'s code a member has his own choices and the team\'s listings; it opens on Other with the address', has($b, '>Weber Boxer Group listings</option>')
   && has($b, 'name="dest" value="custom" checked') && has($b, 'value="https://monthaus.com/weber-boxer"') && !has($b, 'Coates Horn'), $b);

echo "\nSPEND\n";
[$c, , $b] = req('jackson', '/portal/spend.php');
ok('Jackson: spend renders', $c === 200 && no_fatal($b), $b);
ok('his figures: $250 he paid, $1,234 Mont Haus paid', has($b, '$250') && has($b, '$1,234'), $b);
ok('his undecided $99.50 shows as Being finalised', has($b, 'Being finalised') && has($b, '$99.50'), $b);
ok('NOTHING of Kim\'s or Weber Boxer\'s spend', !has($b, '7,777') && !has($b, '8,888') && !has($b, '4,321') && !has($b, '3,000'));
ok('no billing words anywhere', !preg_match('/invoic|billed|overdue|balance|unpaid/i', strip_tags($b)), $b);
[$c, , $b] = req('jackson', '/portal/spend.php?m=2026-09');
ok('a month opens with its lines in plain words', has($b, 'Business Cards: JH cards') && has($b, 'You paid') && has($b, 'JH flyers'), $b);
ok('an order he paid the vendor for himself says so, and still counts as his $250', has($b, 'You paid <b>$250</b> directly'), $b);
ok('…with a receipt link for his order only', has($b, 'receipt.php?order=11') && !has($b, 'order=13'), $b);
ok('…and no billing words', !preg_match('/invoic|billed|overdue|balance|unpaid/i', strip_tags($b)));
[$c, , $b] = req('jackson', '/portal/spend.php?m=2026-03');
ok('advertising lines name the outlet', has($b, 'Aspen Times: JH Ad') && has($b, 'Mont Haus paid'), $b);
[$c, , $b] = req('jackson', '/portal/spend.php?m=../../x');
ok('a nonsense month falls back to the overview', $c === 200 && has($b, 'By month'), "{$c}");
[, , $b] = req('jon', '/portal/spend.php');
ok('Jonathan: no spend of his own, the team\'s split in its section: $3,000 and $1,321', has($b, 'No marketing spend yet.') && has($b, 'pt-team') && has($b, '>WB Marketing Spend<')
   && has($b, '$3,000') && has($b, '$1,321') && has($b, 'The team paid') && !has($b, '$250') && !has($b, '7,777'), $b);
ok('…the team\'s months link with the team id', has($b, 'spend.php?m=2026-08&amp;team=8'), $b);
[$c, , $b] = req('jon', '/portal/spend.php?m=2026-08&team=8');
ok('the team\'s month opens, named as the team\'s', $c === 200 && has($b, 'August 2026 · Weber Boxer Group') && has($b, 'WB signs') && has($b, 'The team paid'), $b);
[$c, , $b] = req('jon', '/portal/spend.php?m=2026-08');
ok('…but not as his own month', $c === 200 && !has($b, 'WB signs'), $b);
[$c, , $b] = req('jon', '/portal/spend.php?m=2026-09&team=7');
ok('a team id that is not his is ignored: nothing of Kim\'s', $c === 200 && !has($b, 'KC postcards') && !has($b, '7,777'), $b);
[, , $b] = req('jackson', '/portal/');
// Mont Haus: the $1,234 ad plus the $350 chamber dues (a membership is marketing spend, 2026-10-14).
ok('home shows this year\'s spend in the new words', has($b, 'This year you&#039;ve spent $250 and Mont Haus $1,584, for a total of $1,834 on marketing and advertising.') || has($b, "This year you've spent \$250 and Mont Haus \$1,584, for a total of \$1,834 on marketing and advertising."), $b);
ok('…linked as See details', has($b, 'See details ›'));
ok('with codes, the QR card says Review + Edit', has($b, 'Review + Edit ›'));
ok('the footer sends questions to marketing@, with no phone and no personal email', has($b, 'marketing@monthaus.com') && !has($b, '948.4300') && !has($b, 'nikki.boxer@'));

echo "\nQR REQUESTS\n";
[, , $b] = req('sierrah', '/portal/');
ok('no codes: the card says Request and opens the form', has($b, 'Request ›') && has($b, 'qr.php?request=1'), $b);
[$c, , $b] = req('sierrah', '/portal/qr.php?request=1');
ok('the request form renders', $c === 200 && no_fatal($b) && has($b, 'QR Code Request') && has($b, 'Request a dynamic QR code for a marketing project.')
   && has($b, 'You can come back here to change the destination at any time'), $b);
[$c, $loc] = req('sierrah', '/portal/qr.php', ['csrf_token' => 'tok', 'action' => 'request', 'title' => 'Yard sign', 'details' => '', 'destination' => '']);
ok('no destination: refused, nothing saved or sent', writes() === [] && mails() === [] && has($loc, 'request=1'), json_encode(writes()) . $loc);
[$c, $loc] = req('sierrah', '/portal/qr.php', ['csrf_token' => 'tok', 'action' => 'request', 'title' => '45 Elm yard sign',
    'details' => 'Front lawn', 'destination' => 'https://site.monthaus.com/broker.php?s=sierrah-smith', 'intake_id' => 6]);
$w = writes(); $m = mails();
ok('a request is saved for HER account, whatever the form says', ($w[0][0] ?? '') === 'request' && (int)($w[0][1][0] ?? 0) === 40 && (int)($w[0][1][1] ?? 0) === 105, json_encode($w));
ok('…with the exact URL she pasted', ($w[0][1][5] ?? '') === 'https://site.monthaus.com/broker.php?s=sierrah-smith', json_encode($w));
ok('…emailed to marketing@monthaus.com', ($m[0]['personalizations'][0]['to'][0]['email'] ?? '') === 'marketing@monthaus.com', json_encode($m));
ok('…with Reply-To the agent and the project in the subject', ($m[0]['reply_to']['email'] ?? '') === 'sierrah.smith@monthaus.com' && has($m[0]['subject'] ?? '', '45 Elm yard sign'), json_encode($m));
ok('…the email outcome is recorded', ($w[1][0] ?? '') === 'request_email' && ($w[1][1][0] ?? '') === 'sent', json_encode($w));
ok('…and she sees the confirmation', $c === 302 && has($loc, 'sent=1'), "{$c} {$loc}");
[, , $b] = req('sierrah', '/portal/qr.php?sent=1');
ok('confirmation: your request has been sent', has($b, 'Your request has been sent!'), $b);
foreach (['My profile page' => 'not a web address', 'http://evil.example.com' => 'no https', 'https://qr.monthaus.com/x' => 'back at the QR address'] as $bad => $why) {
    [$c, $loc] = req('sierrah', '/portal/qr.php', ['csrf_token' => 'tok', 'action' => 'request', 'title' => 'X', 'details' => '', 'destination' => $bad]);
    ok("destination refused: {$why}", writes() === [] && mails() === [] && has($loc, 'request=1'), json_encode(writes()) . $loc);
}
req('sierrah', '/portal/qr.php', ['csrf_token' => 'tok', 'action' => 'request', 'title' => 'X', 'details' => '', 'destination' => 'monthaus.com/listing.php?k=9']);
ok('a pasted address without https:// gets it', (writes()[0][1][5] ?? '') === 'https://monthaus.com/listing.php?k=9', json_encode(writes()));
[$c, , $b] = req('sierrah', '/portal/qr.php?request=1');
ok('the form asks for the exact URL from the browser', has($b, 'Destination URL') && has($b, 'type="url"') && has($b, 'Copy the exact web address from your browser'), $b);
[$c, $loc] = req('sierrah', '/portal/qr.php', ['csrf_token' => 'tok', 'action' => 'request', 'title' => 'X', 'details' => '', 'destination' => 'https://monthaus.com/y'], ['mail_fails' => true]);
ok('email fails: saved, recorded as failed, and she is told to email marketing@', (writes()[1][1][0] ?? '') === 'failed' && has($loc, 'request=1'), json_encode(writes()) . " {$loc}");
[, , $b] = req('sierrah', '/portal/qr.php?request=1');
[$c, $loc] = req('sierrah', '/portal/qr.php', ['csrf_token' => 'nope', 'action' => 'request', 'title' => 'X', 'details' => '', 'destination' => 'https://monthaus.com/y']);
ok('a bad form token sends nothing', writes() === [] && mails() === [], json_encode(writes()));
[, , $b] = req('jackson', '/portal/qr.php');
ok('with codes: a small Request one link under the list', has($b, 'Need another QR code?') && has($b, 'request=1'), $b);

echo "\nRECEIPTS\n";
$rdir = dirname($SB) . '/receipts/';
@mkdir($rdir, 0777, true);
file_put_contents($rdir . 'JHRECEIPT.pdf', 'JACKSON-RECEIPT-BYTES');
file_put_contents($rdir . 'KCRECEIPT.pdf', 'KIM-RECEIPT-BYTES');
[$c, , $b] = req('jackson', '/portal/receipt.php?order=11');
ok('Jackson opens his own receipt', $c === 200 && $b === 'JACKSON-RECEIPT-BYTES', "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/receipt.php?order=13');
ok('Kim\'s receipt is not found for Jackson', $c === 404 && !has($b, 'KIM-RECEIPT'), "{$c} {$b}");
[$c, , $b] = req('jon', '/portal/receipt.php?order=11');
ok('…nor for Weber Boxer', $c === 404 && !has($b, 'JACKSON'), "{$c} {$b}");
@unlink($rdir . 'JHRECEIPT.pdf'); @unlink($rdir . 'KCRECEIPT.pdf');

echo "\nADVERTISING\n";
[$c, , $b] = req('jackson', '/portal/advertising.php');
ok('Jackson: advertising renders', $c === 200 && no_fatal($b), $b);
ok('his placement, in plain words: outlet, print, size, Active in green (Nikki, 2026-12-03)', has($b, 'Aspen Times: JH Ad') && has($b, 'Print, Half page') && has($b, '<span class="pt-state pt-on">Active</span>') && !has($b, 'Running now') && has($b, 'From March 5, 2026'), $b);
ok('the card pictures his creative by its thumbnail', has($b, 'asset.php?asset=31&amp;thumb=1'), $b);
ok('…the whole ad, small, and a click opens the file itself over the page (Nikki, 2026-11-30)', has($b, 'class="pt-adpic"') && has($b, 'data-lb="/portal/asset.php?asset=31"') && has($b, 'id="ptLb"') && !has($b, 'class="pt-pic"'), $b);
ok('…what it costs in line with the dates, and no "paid" total on the card (Nikki, 2026-11-30)', has($b, 'From March 5, 2026 · Print, Half page · 2 creatives · $1,234</p>') && !has($b, 'paid <b>'), $b);
ok('NOTHING of Kim\'s or Weber Boxer\'s advertising', !has($b, 'KC Ad') && !has($b, 'asset=32') && !has($b, 'KC Secret') && !has($b, 'WB Ad'), $b);
ok('his membership is not an ad: it is left off this page (memberships have their own)', !has($b, 'Ridgway'), $b);
ok('the creatives were asked for by HIS campaign ids only', (writes()[0][0] ?? '') === 'assets_in' && (writes()[0][1] ?? []) === [21], json_encode(writes()));
ok('no budget, notes or billing words', !has($b, 'SECRET NOTE') && !has($b, '1,234.00') && !preg_match('/invoic|billed|overdue|balance|unpaid|budget/i', strip_tags($b)), $b);
[$c, , $b] = req('jackson', '/portal/advertising.php?id=21');
ok('his placement opens with every creative', $c === 200 && no_fatal($b) && has($b, 'Half page') && has($b, 'asset.php?asset=31&amp;thumb=1') && has($b, 'asset.php?asset=31&amp;dl=1'), $b);
ok('…the PDF creative gets a PDF tile and Open PDF, not a broken picture', has($b, '>PDF<') && has($b, 'Open PDF') && !has($b, 'asset=33&amp;thumb=1'), $b);
ok('…the Dropbox original is a secondary link', has($b, 'https://www.dropbox.com/jh-ad-original') && has($b, 'Open original'), $b);
ok('…one line under the title: state, dates, medium, what it costs, not a running total (Nikki, 2026-11-30); no cost card (Nikki, 2026-10-09)',
   has($b, '<span class="pt-state pt-on">Active</span>') && has($b, 'From March 5, 2026<span class="pt-sep"></span>Print, Half page<span class="pt-sep"></span>$1,234') && !has($b, '$1,234 spent')
   && !has($b, 'What it cost') && !has($b, 'Mont Haus paid') && !has($b, 'SECRET NOTE'), $b);
[$c, , $b] = req('jackson', '/portal/advertising.php?id=22');
ok('Kim\'s placement id is not found for Jackson, with none of her data', $c === 404 && has($b, 'could not be found') && !has($b, 'KC Ad') && !has($b, 'asset=32') && !has($b, 'SECRET'), "{$c} {$b}");
[$c, , $b] = req('jon', '/portal/advertising.php');
ok('Jonathan: the team\'s placement in the team section, nothing of Jackson\'s', has($b, 'No advertising yet.') && has($b, 'pt-team') && has($b, '>WB Advertising<') && has($b, 'Vail Daily: WB Ad') && has($b, 'Dates to be confirmed') && !has($b, 'JH Ad') && !has($b, 'asset=31'), $b);
[$c, , $b] = req('jon', '/portal/advertising.php?id=23');
ok('…and the team\'s placement opens, marked as the team\'s', $c === 200 && has($b, 'WB Ad') && has($b, 'Weber Boxer Group placement'), $b);
[$c, , $b] = req('jon', '/portal/advertising.php?id=21');
ok('…Jackson\'s placement is not found for him', $c === 404 && !has($b, 'JH Ad'), "{$c}");
[, , $b] = req('nikki', '/portal/advertising.php?preview=6');
ok('an admin previews Jackson\'s advertising, and links keep the preview', has($b, 'Preview:') && has($b, 'JH Ad') && has($b, 'advertising.php?preview=6&amp;id=21'), $b);

echo "\nMEMBERSHIPS\n";
[$c, , $b] = req('jackson', '/portal/memberships.php');
ok('Jackson: memberships render', $c === 200 && no_fatal($b), $b);
ok('his chamber, in plain words: active, member since, renews, the site, Mont Haus paid', has($b, 'Ridgway Chamber of Commerce') && has($b, '<span class="pt-state">Active member</span>')
   && has($b, 'Member since July 1, 2026 · Renews June 30, 2027') && has($b, 'href="https://www.ridgwaycolorado.com/chamber"') && has($b, 'Visit ridgwaycolorado.com') && has($b, 'Mont Haus paid <b>$350</b>'), $b);
ok('NOTHING of Kim\'s or the team\'s memberships, no notes or billing words', !has($b, 'KC Secret') && !has($b, '5,555') && !has($b, 'Vail Valley Partnership') && !has($b, 'MEMBER SECRET')
   && !preg_match('/invoic|billed|overdue|balance|unpaid|budget|dues/i', strip_tags($b)), $b);
ok('the menu lists Memberships under My Marketing', has($b, '/portal/memberships.php') && has($b, '>Memberships</a>'), $b);
[$c, , $b] = req('jon', '/portal/memberships.php');
ok('Jonathan: none of his own, the team\'s in its section, being set up, nothing of Jackson\'s', $c === 200 && has($b, 'No memberships yet.') && has($b, '>WB Memberships<') && has($b, 'Vail Valley Partnership')
   && has($b, 'Being set up') && has($b, 'Dates to be confirmed') && has($b, 'A Weber Boxer Group membership') && !has($b, 'Ridgway'), $b);
[, , $b] = req('nikki', '/portal/memberships.php?preview=6');
ok('an admin previews Jackson\'s memberships', has($b, 'Preview:') && has($b, 'Ridgway Chamber of Commerce') && !has($b, 'KC Secret'), $b);
[$c, , $b] = req('jackson', '/portal/spend.php?m=2026-07');
ok('on Spend the dues are a Membership line named for the organization', has($b, '>Membership</span>') && has($b, 'Ridgway Chamber of Commerce') && has($b, 'Mont Haus paid') && !has($b, 'Membership: Ridgway'), $b);

echo "\nPRINT ORDERS\n";
[$c, , $b] = req('jackson', '/portal/orders.php');
ok('Jackson: orders render', $c === 200 && no_fatal($b), $b);
ok('his orders in plain words: what, how many, where it is', has($b, 'Business Cards: JH cards') && has($b, 'On its way') && has($b, 'Quantity 500') && has($b, 'JH flyers') && has($b, 'Delivered September 20, 2026'), $b);
ok('the card pictures the proof by its thumbnail', has($b, 'asset.php?order=11&amp;thumb=1'), $b);
ok('NOTHING of Kim\'s or Weber Boxer\'s orders', !has($b, 'KC postcards') && !has($b, 'order=13') && !has($b, 'WB signs') && !has($b, 'Oakley'), $b);
ok('no vendor, order number or billing words', !preg_match('/invoic|billed|overdue|balance|unpaid|vendor/i', strip_tags($b)), $b);
[$c, , $b] = req('jackson', '/portal/orders.php?id=11');
ok('his order opens with the proof, tracking and cost', $c === 200 && no_fatal($b) && has($b, 'asset.php?order=11&amp;thumb=1') && has($b, 'Track the shipment') && has($b, 'https://www.ups.com/track?t=1Z999JH') && has($b, 'You paid') && has($b, '$250'), $b);
ok('…and no link to the original files (Nikki, 2026-12-09)', !has($b, 'https://www.dropbox.com/jh-cards-final') && !has($b, 'Open original files'), $b);
[$c, , $b] = req('jackson', '/portal/orders.php?id=12');
ok('an order with no proof shows no picture, just the contact line (Nikki, 2026-10-09)', $c === 200 && has($b, 'to see the creative.') && has($b, 'mailto:marketing@monthaus.com') && !has($b, 'pt-pic') && !has($b, 'order=12&amp;thumb=1'), $b);
[$c, , $b] = req('jon', '/portal/advertising.php');
ok('a placement with no creative: no picture tile on its card, the contact line instead', !has($b, 'pt-pic') && has($b, 'to see the creative.'), $b);
[$c, , $b] = req('jon', '/portal/advertising.php?id=23');
ok('…and its detail page says the same, no gallery', $c === 200 && has($b, 'to see the creative.') && !has($b, 'pt-gallery'), $b);
[$c, , $b] = req('jackson', '/portal/orders.php?id=13');
ok('Kim\'s order id is not found for Jackson, with none of her data', $c === 404 && has($b, 'could not be found') && !has($b, 'KC postcards') && !has($b, 'KCTRACK'), "{$c} {$b}");
[, , $b] = req('jon', '/portal/orders.php');
ok('Jonathan: the team\'s order in the team section only', has($b, 'No collateral yet.') && has($b, 'pt-team') && has($b, '>WB Collateral<') && has($b, 'Yard Signs: WB signs') && has($b, 'Ordered') && !has($b, 'JH cards') && !has($b, 'order=11'), $b);
[$c, , $b] = req('jon', '/portal/orders.php?id=14');
ok('…and the team\'s order opens with the team\'s figures', $c === 200 && has($b, 'WB signs') && has($b, 'The team paid') && has($b, '$3,000'), $b);

echo "\nCREATIVE FILES\n";
$cdir = dirname($SB) . '/creatives/';
@mkdir($cdir, 0777, true);
foreach (['JHAD.jpg' => 'JACKSON-AD-BYTES', 'JHAD_thumb.jpg' => 'JACKSON-AD-THUMB', 'JHAD2.pdf' => 'JACKSON-PDF-BYTES', 'KCAD.jpg' => 'KIM-AD-BYTES',
          'KCAD_thumb.jpg' => 'KIM-AD-THUMB', 'JHPROOF.png' => 'JACKSON-PROOF-BYTES', 'JHPROOF_thumb.jpg' => 'JACKSON-PROOF-THUMB', 'KCPROOF.png' => 'KIM-PROOF-BYTES',
          'PKT.jpg' => 'JACKSON-POCKET-BYTES', 'PKT_thumb.jpg' => 'JACKSON-POCKET-THUMB', 'KCPKT.jpg' => 'KIM-POCKET-BYTES'] as $f => $bytes) {
    file_put_contents($cdir . $f, $bytes);
}
[$c, , $b] = req('jackson', '/portal/asset.php?asset=31');
ok('Jackson opens his own creative', $c === 200 && $b === 'JACKSON-AD-BYTES', "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?asset=31&thumb=1');
ok('…and its thumbnail', $c === 200 && $b === 'JACKSON-AD-THUMB', "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?asset=33&thumb=1');
ok('a creative with no thumbnail: 404 for the thumbnail, the file still opens', $c === 404 && req('jackson', '/portal/asset.php?asset=33')[2] === 'JACKSON-PDF-BYTES', "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?asset=32');
ok('Kim\'s creative is not found for Jackson', $c === 404 && !has($b, 'KIM'), "{$c} {$b}");
[$c, , $b] = req('jon', '/portal/asset.php?asset=31');
ok('…nor Jackson\'s for Weber Boxer', $c === 404 && !has($b, 'JACKSON'), "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?pocket=41&thumb=1');
ok('Jackson opens his pocket listing\'s photo', $c === 200 && $b === 'JACKSON-POCKET-THUMB' && req('jackson', '/portal/asset.php?pocket=41')[2] === 'JACKSON-POCKET-BYTES', "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?pocket=42');
ok('Kim\'s pocket photo is not found for him', $c === 404 && !has($b, 'KIM'), "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?order=11');
ok('Jackson opens his own proof', $c === 200 && $b === 'JACKSON-PROOF-BYTES', "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?order=11&thumb=1');
ok('…and its thumbnail', $c === 200 && $b === 'JACKSON-PROOF-THUMB', "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?order=13');
ok('Kim\'s proof is not found for Jackson', $c === 404 && !has($b, 'KIM'), "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?order=12');
ok('an order without a proof: 404', $c === 404, "{$c}");
[$c, , $b] = req('jackson', '/portal/asset.php');
ok('no id at all: 404, nothing served', $c === 404 && !has($b, 'BYTES'), "{$c} {$b}");
foreach (array_keys(['JHAD.jpg' => 1, 'JHAD_thumb.jpg' => 1, 'JHAD2.pdf' => 1, 'KCAD.jpg' => 1, 'KCAD_thumb.jpg' => 1, 'JHPROOF.png' => 1, 'JHPROOF_thumb.jpg' => 1, 'KCPROOF.png' => 1]) as $f) @unlink($cdir . $f);

echo "\nHOME CARDS\n";
[, , $b] = req('jackson', '/portal/');
ok('home counts his advertising and orders in plain words', has($b, 'You have 1 ad running now') && has($b, 'You have 1 order on the way, and 1 delivered'), $b);
ok('…and his membership on its own card, not among the ads', has($b, 'You are a member of Ridgway Chamber of Commerce.') && has($b, 'See memberships ›') && !has($b, '2 ad'), $b);
[, , $b] = req('jon', '/portal/');
ok('Jonathan\'s home: one line for nothing of his own (2026-10-17), the team\'s placement and order in the team section', has($b, 'No advertising, collateral, memberships or marketing spend yet.') && has($b, '>WB Marketing<') && has($b, 'The team has 1 ad placement on record') && has($b, 'The team has 1 order on the way.'), $b);
[, , $b] = req('sierrah', '/portal/');
ok('nothing yet: one line in place of four empty cards (2026-10-17)', has($b, 'No advertising, collateral, memberships or marketing spend yet.') && !has($b, 'See advertising') && !has($b, 'See collateral') && !has($b, 'See memberships'), $b);

echo "\nPREVIEW AND REFUSALS\n";
[, , $b] = req('jackson', '/portal/qr.php?preview=8');
ok('an agent\'s ?preview= is ignored', has($b, 'jhorn-yard') && !has($b, 'wb-office') && !has($b, 'Preview:'), $b);
[, , $b] = req('nikki', '/portal/qr.php?preview=6');
ok('an admin previews Jackson with a banner', has($b, 'Preview:') && has($b, 'jhorn-yard') && !has($b, 'kcoates'), $b);
ok('…and links keep the preview', has($b, 'preview=6'));
[$c, , $b] = req('nikki', '/portal/');
ok('an admin without a preview gets a 403 that explains', $c === 403 && has($b, 'preview'), "{$c}");
// 2026-10-08: the home card showed the ADMIN's own Hot Sheet areas on every preview (Bryan's preview listed all six).
[, , $b] = req('nikki', '/portal/?preview=6');
ok('an admin previewing Jackson\'s home sees HIS home (email line, the footer form shown but turned off)',
   has($b, 'Preview:') && has($b, 'jackson.horn@monthaus.com') && !has($b, 'nikki.boxer@monthaus.com') && has($b, 'action="/portal/contact.php"') && has($b, 'placeholder="e.g. New headshot" disabled') && has($b, 'Preview: the form is turned off.'), $b);
[, , $b] = req('nikki', '/portal/profile.php?preview=6');
ok('…and the Hot Sheets tab agrees', has($b, 'Preview:') && has($b, 'value="vail-valley" checked') && !has($b, 'value="summit-county" checked'), $b);
[$c, , $b] = req('nolink', '/portal/');
ok('an unlinked agent gets a friendly 403', $c === 403 && has($b, 'not connected to your marketing'), "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/', null, ['db' => ['migrated' => false]]);
ok('before the migration: a 403 naming it', $c === 403 && has($b, 'portal_identity_v1.sql'), "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/', null, ['db' => ['intakes' => [0 => ['is_active' => 0]]]]);
ok('an archived account is refused', $c === 403 && has($b, 'no longer active'), "{$c}");

echo "\nAPPROVALS\n";
$apmail = fn() => array_values(array_filter(array_map(fn($f) => json_decode((string)file_get_contents($f), true), glob($SB . '/apmail/*.json') ?: [])));
$apclear = function () use ($SB) { foreach (glob($SB . '/apmail/*') ?: [] as $f) @unlink($f); };
[$c, , $b] = req('jackson', '/portal/');
ok('home leads with what is waiting for his approval, and the menu has Approvals', $c === 200 && no_fatal($b) && has($b, 'Waiting for your approval') && has($b, 'Vail Daily Half Page')
   && has($b, '/portal/approvals.php?id=91') && has($b, '>Approvals<') && !has($b, 'JH DRAFT POSTCARD') && !has($b, 'KC SECRET') && !has($b, 'WB Summer'), $b);
[$c, , $b] = req('sierrah', '/portal/');
ok('someone who has been sent nothing: no banner, and Approvals is in the menu all the same', $c === 200 && no_fatal($b) && !has($b, 'Waiting for your approval') && has($b, '>Approvals<'), $b);
[$c, , $b] = req('sierrah', '/portal/approvals.php');
ok('…and the page itself says nothing is waiting', $c === 200 && no_fatal($b) && has($b, 'Nothing is waiting for you') && !has($b, 'Vail Daily') && !has($b, 'KC SECRET'), $b);
[$c, , $b] = req('jackson', '/portal/approvals.php');
ok('his list: the waiting one first, the one being revised under Earlier, never a draft, Kim\'s or the team\'s', $c === 200 && no_fatal($b) && has($b, 'Waiting for you') && has($b, 'Vail Daily Half Page')
   && has($b, 'Review and respond') && has($b, 'JH Sign Rider') && has($b, 'New version on its way') && has($b, 'asset.php?approval_file=911&amp;thumb=1')
   && !has($b, 'JH DRAFT POSTCARD') && !has($b, 'KC SECRET') && !has($b, 'WB Summer') && !has($b, 'approval_file=952'), $b);
[$c, , $b] = req('jackson', '/portal/approvals.php?id=91');
ok('the item: both files, the sender\'s notes, the two buttons, and how to reach the sender', $c === 200 && no_fatal($b) && has($b, 'Vail Daily Half Page') && has($b, 'JH NOTE: check the phone number')
   && has($b, 'From Nikki') && has($b, 'asset.php?approval_file=911&amp;thumb=1') && has($b, 'asset.php?approval_file=912') && has($b, 'Open PDF') && has($b, 'asset.php?approval_file=911&amp;dl=1')
   && has($b, 'value="approved"') && has($b, 'value="changes"') && has($b, '>Approved<') && has($b, '>Not Approved<') && !has($b, 'disabled')
   && has($b, 'Call or email Nikki any time') && has($b, 'href="tel:9705550199"') && has($b, '970.555.0199') && has($b, 'mailto:nikki.boxer@monthaus.com'), $b);
[$c, , $b] = req('jackson', '/portal/approvals.php?id=92');
ok('Kim\'s item by id: 404, nothing of hers', $c === 404 && !has($b, 'KC SECRET'), "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/approvals.php?id=93');
ok('his own DRAFT by id: 404 until it is sent', $c === 404 && !has($b, 'DRAFT'), "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/approvals.php?id=94');
ok('the team\'s item is not his (he is not a member)', $c === 404 && !has($b, 'WB Summer'), "{$c} {$b}");
[$c, , $b] = req('jon', '/portal/approvals.php?id=94');
ok('a team member sees the team\'s item, with the team named, and can answer it', $c === 200 && no_fatal($b) && has($b, 'WB Summer Ad') && has($b, 'Weber Boxer Group') && has($b, 'value="approved"'), $b);
[$c, , $b] = req('jackson', '/portal/approvals.php?id=95');
ok('a new version being prepared: he sees version 1 and what he said, never the unsent version or its notes', $c === 200 && no_fatal($b) && has($b, 'New version on its way') && has($b, 'working on a new version')
   && has($b, 'approval_file=951') && has($b, 'Make the logo bigger') && has($b, 'FIRST TRY NOTES') && !has($b, 'approval_file=952') && !has($b, 'V2 DRAFT NOTES') && !has($b, 'value="approved"'), $b);
[$c, , $b] = req('nikki', '/portal/approvals.php?preview=6&id=93');
ok('the sender\'s preview shows the draft as the agent will see it, marked, with the buttons off', $c === 200 && no_fatal($b) && has($b, 'Draft: not sent yet') && has($b, 'JH DRAFT POSTCARD') && has($b, 'DRAFT NOTES')
   && has($b, '>Approved<') && has($b, 'disabled') && has($b, 'Preview: the buttons are turned off'), $b);
[$c, , $b] = req('nikki', '/portal/approvals.php?preview=6&id=95');
ok('…and the unsent second version', $c === 200 && no_fatal($b) && has($b, 'approval_file=952') && has($b, 'V2 DRAFT NOTES'), $b);

$apclear();
[$c, $loc, $b] = req('nikki', '/portal/approvals.php?preview=6', ['csrf_token' => 'tok', 'id' => 91, 'decision' => 'approved', 'notes' => '']);
ok('a preview cannot answer', $c === 302 && !writes() && !$apmail(), "{$c} " . json_encode(writes()));
[$c, $loc, $b] = req('jackson', '/portal/approvals.php', ['id' => 91, 'decision' => 'approved', 'notes' => '']);
ok('an answer without the token is refused', $c === 302 && !writes() && !$apmail(), "{$c} " . json_encode(writes()));
[$c, $loc, $b] = req('jackson', '/portal/approvals.php', ['csrf_token' => 'tok', 'id' => 92, 'decision' => 'approved', 'notes' => '']);
ok('he cannot answer Kim\'s item', $c === 302 && !writes() && !$apmail(), "{$c} " . json_encode(writes()));
[$c, $loc, $b] = req('jackson', '/portal/approvals.php', ['csrf_token' => 'tok', 'id' => 93, 'decision' => 'approved', 'notes' => '']);
ok('…nor a draft', $c === 302 && !writes() && !$apmail(), "{$c} " . json_encode(writes()));
[$c, $loc, $b] = req('jackson', '/portal/approvals.php', ['csrf_token' => 'tok', 'id' => 91, 'decision' => 'changes', 'notes' => '   ']);
ok('Not Approved without notes is not accepted', $c === 302 && !writes() && !$apmail(), "{$c} " . json_encode(writes()));
[$c, $loc, $b] = req('jackson', '/portal/approvals.php', ['csrf_token' => 'tok', 'id' => 91, 'decision' => 'changes', 'notes' => 'Wrong phone number']);
$w = writes(); $m = $apmail();
ok('Not Approved with notes: recorded as his, with the notes', $c === 302 && has($loc, 'approvals.php?id=91') && ($w[0][0] ?? '') === 'ap_event'
   && ($w[0][1] ?? []) === [91, 1, 'changes', 101, 'Jackson Horn', 'Wrong phone number', ''] && ($w[1] ?? []) === ['ap_decide', ['changes', 101, 'Jackson Horn', 'Wrong phone number', 91]], "{$c} {$loc} " . json_encode($w));
ok('…and the sender is emailed his answer, with replies going to him', count($m) === 1 && $m[0]['to'] === 'nikki.boxer@monthaus.com' && has($m[0]['subject'], 'Jackson Horn asked for changes: Vail Daily Half Page')
   && has($m[0]['text'], 'Wrong phone number') && $m[0]['reply'] === 'jackson.horn@monthaus.com' && has($m[0]['text'], '/approvals.php?id=91'), json_encode($m));
$apclear();
[$c, $loc, $b] = req('jackson', '/portal/approvals.php', ['csrf_token' => 'tok', 'id' => 91, 'decision' => 'approved', 'notes' => 'Looks great']);
$w = writes(); $m = $apmail();
ok('Approved: recorded and emailed', ($w[1][1] ?? []) === ['approved', 101, 'Jackson Horn', 'Looks great', 91] && count($m) === 1 && has($m[0]['subject'], 'Jackson Horn approved: Vail Daily Half Page'), json_encode($w) . json_encode($m));
$apclear();
[$c, $loc, $b] = req('jon', '/portal/approvals.php', ['csrf_token' => 'tok', 'id' => 94, 'decision' => 'approved', 'notes' => '']);
ok('a team member can approve the team\'s item, with no notes', (writes()[1][1] ?? []) === ['approved', 102, 'Jonathan Boxer', '', 94] && count($apmail()) === 1, json_encode(writes()));
$apclear();
// Everyone signs off (Nikki, 2026-11-29): the team's item sent to Sara AND Jon. Each answers for themselves, the item
// is approved only when both have, and every answer and its notes are kept.
$two = ['db' => ['intakes' => [5 => ['id' => 21, 'agent_name' => 'Sara Perkowski', 'slug' => 'sara-perkowski', 'is_active' => 1, 'status' => 'active', 'headshot_url' => '', 'headshot_face_url' => '', 'entity_type' => 'agent']],
                 'users' => [6 => ['id' => 107, 'first_name' => 'Sara', 'last_name' => 'Perkowski', 'email' => 'sara.perkowski@monthaus.com', 'role' => 'agent', 'is_active' => 1, 'intake_id' => 21]],
                 'approvals' => [3 => ['recipients' => '21,30']]]];
$sent94 = ['id' => 4, 'approval_id' => 94, 'round' => 1, 'kind' => 'sent', 'user_id' => 1, 'who' => 'Nikki Boxer', 'notes' => '', 'detail' => 'Emailed Sara Perkowski, Jonathan Boxer', 'created_at' => '2026-11-28 18:00:00'];
$sara = fn(string $kind, string $notes) => ['id' => 5, 'approval_id' => 94, 'round' => 1, 'kind' => $kind, 'user_id' => 107, 'who' => 'Sara Perkowski', 'notes' => $notes, 'detail' => '', 'created_at' => '2026-11-28 19:00:00'];
$with = fn(array ...$evs) => array_replace_recursive($two, ['db' => ['approval_events' => array_combine(range(3, 2 + count($evs)), $evs)]]);
[$c, , $b] = req('jon', '/portal/approvals.php?id=94', null, $with($sent94));
ok('sent to two: the page lists both as waiting and he can answer', $c === 200 && no_fatal($b) && has($b, 'Sign-off') && has($b, 'Sara Perkowski') && has($b, 'Jonathan Boxer') && has($b, 'value="approved"'), $b);
[$c, $loc, $b] = req('jon', '/portal/approvals.php', ['csrf_token' => 'tok', 'id' => 94, 'decision' => 'approved', 'notes' => 'Fine by me'], $with($sent94));
$w = writes(); $m = $apmail();
ok('…the first approval is recorded with its notes and the item keeps waiting', ($w[0] ?? []) === ['ap_event', [94, 1, 'approved', 102, 'Jonathan Boxer', 'Fine by me', '']] && ($w[1] ?? []) === ['ap_status', ['sent', 94]], json_encode($w));
ok('…and the sender is told who is still to answer', count($m) === 1 && has($m[0]['subject'], 'Jonathan Boxer approved') && has($m[0]['text'], 'Still to answer: Sara Perkowski') && has($m[0]['text'], 'Jonathan Boxer: Approved'), json_encode($m));
$apclear();
[$c, $loc, $b] = req('jon', '/portal/approvals.php', ['csrf_token' => 'tok', 'id' => 94, 'decision' => 'approved', 'notes' => ''], $with($sent94, $sara('approved', 'Love it')));
$w = writes(); $m = $apmail();
ok('the last approval makes it Approved, by both', ($w[1] ?? []) === ['ap_decide', ['approved', 102, 'Sara Perkowski, Jonathan Boxer', '', 94]] && count($m) === 1 && has($m[0]['subject'], 'Everyone has approved: WB Summer Ad'), json_encode($w) . json_encode($m));
$apclear();
[$c, $loc, $b] = req('jon', '/portal/approvals.php', ['csrf_token' => 'tok', 'id' => 94, 'decision' => 'changes', 'notes' => 'Wrong logo'], $with($sent94, $sara('approved', 'Love it')));
ok('one Not Approved beats an approval: changes requested', (writes()[1] ?? []) === ['ap_decide', ['changes', 102, 'Jonathan Boxer', 'Wrong logo', 94]], json_encode(writes()));
$apclear();
$chg = array_replace_recursive($with($sent94, $sara('changes', 'SARA WANTS A NEW PHOTO')), ['db' => ['approvals' => [3 => ['status' => 'changes', 'decided_name' => 'Sara Perkowski', 'decided_at' => '2026-11-28 19:00:00']]]]);
[$c, , $b] = req('jon', '/portal/approvals.php?id=94', null, $chg);
ok('after a teammate asked for changes he sees her notes and can still add his answer', $c === 200 && no_fatal($b) && has($b, 'SARA WANTS A NEW PHOTO') && has($b, 'Not approved') && has($b, 'value="approved"') && has($b, 'You can still add your own answer'), $b);
[$c, $loc, $b] = req('jon', '/portal/approvals.php', ['csrf_token' => 'tok', 'id' => 94, 'decision' => 'approved', 'notes' => 'I liked it'], $chg);
ok('…his approval is kept and does not undo her Not Approved', (writes()[0][1] ?? []) === [94, 1, 'approved', 102, 'Jonathan Boxer', 'I liked it', ''] && (writes()[1] ?? []) === ['ap_status', ['changes', 94]], json_encode(writes()));
$apclear();
$mine = ['id' => 6, 'approval_id' => 94, 'round' => 1, 'kind' => 'approved', 'user_id' => 102, 'who' => 'Jonathan Boxer', 'notes' => 'JON SAID YES', 'detail' => '', 'created_at' => '2026-11-28 20:00:00'];
[$c, , $b] = req('jon', '/portal/approvals.php?id=94', null, $with($sent94, $mine));
ok('once he has answered: his notes show, no buttons, and it waits for the others', $c === 200 && no_fatal($b) && has($b, 'JON SAID YES') && !has($b, 'value="approved"') && has($b, 'Waiting for the others'), $b);
[$c, $loc, $b] = req('jon', '/portal/approvals.php', ['csrf_token' => 'tok', 'id' => 94, 'decision' => 'changes', 'notes' => 'Changed my mind'], $with($sent94, $mine));
ok('…and he cannot answer twice', $c === 302 && !writes() && !$apmail(), json_encode(writes()));
[$c, , $b] = req('jon', '/portal/', null, $with($sent94, $mine));
ok('…and Home stops asking him', $c === 200 && no_fatal($b) && !has($b, 'Waiting for your approval'), $b);
$only_sara = array_replace_recursive($with($sent94), ['db' => ['approvals' => [3 => ['recipients' => '21']]]]);
[$c, , $b] = req('jon', '/portal/approvals.php?id=94', null, $only_sara);
ok('a member it was not sent to sees it without the buttons', $c === 200 && no_fatal($b) && has($b, 'WB Summer Ad') && !has($b, 'value="approved"') && has($b, 'sent to Sara Perkowski'), $b);
[$c, $loc, $b] = req('jon', '/portal/approvals.php', ['csrf_token' => 'tok', 'id' => 94, 'decision' => 'approved', 'notes' => ''], $only_sara);
ok('…and cannot answer it', $c === 302 && !writes() && !$apmail(), json_encode(writes()));
$apclear();
$cdir = dirname($SB) . '/creatives/';
foreach (['AP91.jpg' => 'JACKSON-AP-BYTES', 'AP91_thumb.jpg' => 'JACKSON-AP-THUMB', 'KCAP.pdf' => 'KIM-AP-BYTES', 'JHDRAFT.jpg' => 'JACKSON-DRAFT-BYTES', 'WBAD.gif' => 'WB-AP-BYTES',
          'RIDER1.jpg' => 'RIDER-ONE-BYTES', 'RIDER2.jpg' => 'RIDER-TWO-BYTES'] as $f => $bytes) file_put_contents($cdir . $f, $bytes);
[$c, , $b] = req('jackson', '/portal/asset.php?approval_file=911');
ok('files: he opens the one sent to him, and its thumbnail', $c === 200 && $b === 'JACKSON-AP-BYTES' && req('jackson', '/portal/asset.php?approval_file=911&thumb=1')[2] === 'JACKSON-AP-THUMB', "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?approval_file=921');
ok('files: Kim\'s is not found for him', $c === 404 && !has($b, 'KIM'), "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?approval_file=931');
ok('files: a draft\'s file is not found for him', $c === 404 && !has($b, 'DRAFT'), "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?approval_file=952');
ok('files: the unsent second version is not found, the first still opens', $c === 404 && !has($b, 'RIDER') && req('jackson', '/portal/asset.php?approval_file=951')[2] === 'RIDER-ONE-BYTES', "{$c} {$b}");
[$c, , $b] = req('jackson', '/portal/asset.php?approval_file=941');
ok('files: the team\'s is not his; a member opens it', $c === 404 && req('jon', '/portal/asset.php?approval_file=941')[2] === 'WB-AP-BYTES', "{$c} {$b}");
[$c, , $b] = req('nikki', '/portal/asset.php?preview=6&approval_file=931');
ok('files: the sender\'s preview opens the draft\'s file', $c === 200 && $b === 'JACKSON-DRAFT-BYTES', "{$c} {$b}");
foreach (['AP91.jpg', 'AP91_thumb.jpg', 'KCAP.pdf', 'JHDRAFT.jpg', 'WBAD.gif', 'RIDER1.jpg', 'RIDER2.jpg'] as $f) @unlink($cdir . $f);

// Optional: save rendered pages for a visual check
// (PORTAL_SNAPSHOTS=/some/dir php tests/render_portal.php).
if ($snap = getenv('PORTAL_SNAPSHOTS')) {
    @mkdir($snap, 0777, true);
    foreach (['home-jackson' => ['jackson', '/portal/'], 'profile-jackson' => ['jackson', '/portal/profile.php'], 'brand-jackson' => ['jackson', '/portal/brand_guidelines.php'], 'cards-jackson' => ['jackson', '/portal/business_cards.php'], 'qr-jackson' => ['jackson', '/portal/qr.php'],
              'qr-edit-jackson' => ['jackson', '/portal/qr.php?edit=1'], 'home-wb' => ['jon', '/portal/'],
              'qr-wb' => ['jon', '/portal/qr.php'], 'qr-preview' => ['nikki', '/portal/qr.php?preview=6'],
              'refused-nolink' => ['nolink', '/portal/'], 'spend-jackson' => ['jackson', '/portal/spend.php'],
              'spend-month-jackson' => ['jackson', '/portal/spend.php?m=2026-09'], 'spend-wb' => ['jon', '/portal/spend.php'],
              'home-sierrah' => ['sierrah', '/portal/'], 'qr-request' => ['sierrah', '/portal/qr.php?request=1'],
              'qr-sent' => ['sierrah', '/portal/qr.php?sent=1'],
              'ads-jackson' => ['jackson', '/portal/advertising.php'], 'ad-jackson' => ['jackson', '/portal/advertising.php?id=21'],
              'orders-jackson' => ['jackson', '/portal/orders.php'], 'order-jackson' => ['jackson', '/portal/orders.php?id=11'],
              'ads-wb' => ['jon', '/portal/advertising.php'], 'orders-wb' => ['jon', '/portal/orders.php'],
              'memberships-jackson' => ['jackson', '/portal/memberships.php'], 'memberships-wb' => ['jon', '/portal/memberships.php'],
              'approvals-jackson' => ['jackson', '/portal/approvals.php'], 'approval-jackson' => ['jackson', '/portal/approvals.php?id=91'],
              'approval-revising' => ['jackson', '/portal/approvals.php?id=95'], 'approval-draft-preview' => ['nikki', '/portal/approvals.php?preview=6&id=93']] as $name => [$who, $path]) {
        file_put_contents("{$snap}/{$name}.html", req($who, $path)[2]);
    }
    echo "  (snapshots saved to {$snap})\n";
}

$log_txt = (string)@file_get_contents($log);
ok('no PHP warnings or errors in the server log', !preg_match('/(Warning|Fatal|Deprecated|Notice):/', $log_txt), $log_txt);

echo "\n" . ($fail ? "FAIL — {$fail} failed, {$pass} passed" : "PASS — {$pass} assertions") . "\n";
exit($fail ? 1 : 0);
