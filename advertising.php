<?php
/**
 * advertising.php — advertising by month, for the company and the agents
 * alike (Nikki, 2026-12-02: "How can we overhaul the advertising tracking in
 * Marketing to make it easy and clear ... December advertising: Vail Daily
 * Marquee, Wed = this ad; Sat = another ad"). Admin only.
 *
 *   advertising.php?m=2026-12   one month: each paper, each position, who has
 *                               it, what is running, what it costs, its
 *                               clicks and leads. Copy to next month. The
 *                               paper's own page for each paper.
 *   advertising.php?view=buys   the positions bought: set up once.
 *
 * Everything it keeps and why is in inc/ad_months.php. In one line: a
 * position given to an account for a month is an ordinary ad row with buy_id
 * and ym, so Financials, Billing, the agent's Advertising tab and the portal
 * read it with no code of their own; the cost shown here is
 * mk_camp_resolve()'s, the one Financials bills.
 *
 * POSTs come back here: csrf_token + ad_action =
 *   buy_add | buy_set          a position
 *   slot_add | slot_set | slot_del   who has a position this month
 *   cr_add | cr_set | cr_del   the art: add or replace, change, remove
 *   copy                       this month's ads to the next month
 *   move                       an ad made the old way, onto this month
 *   sheet                      open the paper's page (makes its key once)
 *
 * Until sql/ad_months_v1.sql has been run the page says so and does nothing.
 */
require_once __DIR__ . '/inc/auth.php';
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/schema.php';
require_once __DIR__ . '/inc/agent_roster.php';     // mk_account_type()
require_once __DIR__ . '/inc/financials.php';       // mk_camp_resolve(): the money
require_once __DIR__ . '/inc/receipts.php';         // a removed ad's receipt file goes with it
require_once __DIR__ . '/inc/creatives.php';
require_once __DIR__ . '/inc/ad_clicks.php';
require_once __DIR__ . '/inc/ad_months.php';
require_once __DIR__ . '/inc/admin_tool_shell.php';
require_role('admin');          // calls require_login() itself

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf  = (string)$_SESSION['csrf_token'];
$e     = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$ready = mkad_ready($conn);
$view  = ($_GET['view'] ?? '') === 'buys' ? 'buys' : 'month';
$ym    = mkad_ym_ok((string)($_GET['m'] ?? '')) ? (string)$_GET['m'] : date('Y-m');
$outlets = mkad_outlets();

// ── Changes ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'advertising.php?m=' . $ym;
    $flash = function (bool $ok, string $text, string $to) { $_SESSION['ad_flash'] = ['ok' => $ok, 'text' => $text]; header('Location: ' . $to); exit; };
    // A post larger than PHP accepts arrives with nothing in it at all.
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) $flash(false, 'Those files are larger than this server accepts in one go (' . ini_get('post_max_size') . '). Add them a few at a time.', $back);
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) $flash(false, 'That page had been open too long. Nothing was changed: please try again.', $back);
    if (!$ready) $flash(false, 'sql/ad_months_v1.sql has not been run yet.', $back);

    $action = (string)($_POST['ad_action'] ?? '');
    $p      = fn(string $k): string => trim((string)($_POST[$k] ?? ''));
    $buys   = mkad_buys($conn);
    $date_in = function (string $v, array $slot): ?string {      // a posted date inside the month ad, or null
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return null;
        [$first, $last] = mkad_month_bounds((string)$slot['ym']);
        $lo = max($first, (string)($slot['start_date'] ?: $first)); $hi = min($last, (string)($slot['end_date'] ?: $last));
        return ($v >= $lo && $v <= $hi) ? $v : null;
    };

    try {
        // ── A position ──
        if ($action === 'buy_add' || $action === 'buy_set') {
            $to   = 'advertising.php?view=buys&m=' . $ym;
            $id   = (int)$p('id');
            $name = mb_substr((string)preg_replace('/\s+/', ' ', $p('name')), 0, 120);
            $plat = $p('platform');
            $sold = in_array($p('sold_by'), ['day', 'week'], true) ? $p('sold_by') : 'month';
            $rate = mkad_num($p('rate')); $imp = $p('impressions') === '' ? null : (int)str_replace(',', '', $p('impressions'));
            $days = $sold === 'day' ? implode(',', mkad_weekdays(implode(',', array_map('strval', (array)($_POST['weekdays'] ?? []))))) : '';
            $sizes = implode(', ', array_filter(array_map(fn($s) => mb_substr(trim((string)preg_replace('/[^A-Za-z0-9 ._-]+/', ' ', $s)), 0, 40), explode(',', $p('sizes'))), 'strlen'));
            if ($action === 'buy_set' && !isset($buys[$id])) $flash(false, 'That position was not found.', $to);
            if ($action === 'buy_set') $plat = (string)$buys[$id]['platform'];        // a position does not change papers: its ads carry the paper too
            if ($name === '')               $flash(false, 'Give the position a name.', $to);
            if (!isset($outlets[$plat]))    $flash(false, 'Choose the paper.', $to);
            if ($rate === false)            $flash(false, 'The rate is a number.', $to);
            if ($sold === 'week' && !mk_enum_has($conn, 'marketing_ad_buys', 'sold_by', 'week')) $flash(false, 'Per week needs sql/ad_months_v2_week.sql, which has not been run yet.', $to);
            if ($imp !== null && $imp <= 0) $imp = null;
            $has_qty = mk_column_exists($conn, 'marketing_ad_buys', 'qty');        // sql/ad_months_v3_qty.sql
            if ($has_qty && !preg_match('/^\d{0,2}$/', $p('qty')))                $flash(false, 'How many is a number.', $to);
            $f = ['name' => $name, 'sold_by' => $sold, 'weekdays' => $days !== '' ? $days : null, 'rate' => $rate, 'impressions' => $sold === 'month' ? $imp : null,
                  'sizes' => $sizes !== '' ? mb_substr($sizes, 0, 255) : null];
            if ($has_qty) $f['qty'] = max(1, (int)$p('qty'));
            if (mkad_has_2x($conn)) $f['want_2x'] = isset($_POST['want_2x']) ? 1 : 0;   // sql/ad_months_v6_2x.sql
            if ($action === 'buy_add') {
                $r = $conn->query("SELECT COALESCE(MAX(sort_order), 0) + 10 FROM marketing_ad_buys WHERE platform = '" . $conn->real_escape_string($plat) . "'");
                mkad_insert($conn, 'marketing_ad_buys', $f + ['platform' => $plat, 'sort_order' => (int)($r ? $r->fetch_row()[0] : 10)]);
                $flash(true, $outlets[$plat] . ' ' . $name . ' was added.', $to);
            }
            // How it is sold may change (2026-12-02: Impact went from by the month to per week). Each ad keeps its
            // own cost as it is; Edit on an ad in this month or a later one then asks for the new numbers.
            $r = $conn->query("SELECT COUNT(*) FROM marketing_campaigns WHERE buy_id = {$id}");
            $has_ads = (int)($r ? $r->fetch_row()[0] : 0) > 0 && $sold !== (string)$buys[$id]['sold_by'];
            mkad_update($conn, 'marketing_ad_buys', $id, $f + ['is_active' => isset($_POST['is_active']) ? 1 : 0]);
            $flash(true, $name . ' was saved.' . ($has_ads ? ' The ads already in it keep their cost until you edit them.' : ''), $to);
        }

        // ── The paper's page ──
        if ($action === 'sheet') {
            $plat = $p('platform');
            if (!isset($outlets[$plat])) $flash(false, 'That paper was not found.', $back);
            $t = mkad_sheet_token($conn, $plat, true);
            if ($t === '') $flash(false, 'The page could not be opened.', $back);
            header('Location: ad_sheet.php?k=' . $t . '&m=' . $ym); exit;
        }

        // ── Send to the paper (Nikki, 2026-12-03): an email that the ads changed, with a button to its page ──
        if ($action === 'send') {
            $plat = $p('platform');
            if (!isset($outlets[$plat])) $flash(false, 'That paper was not found.', $back);
            [$send_to, $bad] = mkad_emails($p('send_to'));
            if ($bad !== '') $flash(false, '"' . $bad . '" is not an email address. Nothing was sent.', $back);
            if (!$send_to) $flash(false, 'Type who at ' . $outlets[$plat] . ' gets the email. Nothing was sent.', $back);
            if (count($send_to) > 8) $flash(false, 'That is more than eight addresses. Nothing was sent.', $back);
            // What she ticked, kept to what this paper really has this month, in the order of the page.
            $items = mkad_update_items(array_filter($buys, fn($b) => $b['platform'] === $plat),
                                       mkad_fold_shared(mkad_slots($conn, "c.ym = '" . $conn->real_escape_string($ym) . "' AND c.platform = '" . $conn->real_escape_string($plat) . "'")));
            if (!$items) $flash(false, $outlets[$plat] . ' has no ads in ' . mkad_month_label($ym) . '. Nothing was sent.', $back);
            $ticked = array_filter((array)($_POST['upd'] ?? []), 'is_string');
            $keys   = array_values(array_filter(array_map('strval', array_keys($items)), fn($k) => in_array($k, $ticked, true)));
            $note   = mb_substr($p('note'), 0, 500);
            $t = mkad_sheet_token($conn, $plat, true);
            if ($t === '') $flash(false, 'The page could not be opened. Nothing was sent.', $back);
            mkad_sheet_remember($conn, $plat, implode(', ', $send_to));
            $now  = time();
            $mail = mkad_sheet_email($outlets[$plat], $ym, rtrim((string)SITE_URL, '/') . '/ad_sheet.php?k=' . $t . '&m=' . $ym, $now,
                                     trim(($_SESSION['user_first_name'] ?? '') . ' ' . ($_SESSION['user_last_name'] ?? '')),
                                     array_map(fn($k) => mkad_update_label($items[$k]), $keys), $note);
            [$ok, $why] = mkad_sheet_send($send_to, $mail);
            if (!$ok) $flash(false, 'The email was not sent: ' . $why, $back);
            mkad_sheet_stamp($conn, $plat, $ym, $keys, $note, $now);
            $flash(true, 'Sent to ' . implode(', ', $send_to) . (in_array(MKAD_SHEET_CC, $send_to, true) ? '.' : '. ' . MKAD_SHEET_CC . ' was copied.'), $back);
        }

        // ── Copy to next month ──
        if ($action === 'copy') {
            $n = mkad_copy_month($conn, $ym, $buys);
            $next = mkad_ym_shift($ym, 1);
            $flash($n > 0, $n > 0 ? ($n === 1 ? '1 ad was' : $n . ' ads were') . ' copied from ' . mkad_month_label($ym) . '. Edit what differs.'
                                  : 'Nothing was left to copy from ' . mkad_month_label($ym) . '.', 'advertising.php?m=' . $next);
        }

        // ── An ad made the old way, onto this month ──
        if ($action === 'move') {
            $buy = $buys[(int)$p('buy_id')] ?? null;
            if (!$buy) $flash(false, 'Choose the position.', $back);
            [$new, $why] = mkad_move_in($conn, (int)$p('cid'), $buy, $ym);
            $flash($why === '', $why === '' ? 'Moved to ' . mkad_month_label($ym) . '. Its cost for the month did not change.' : $why, $back . ($new ? '#slot-' . $new : ''));
        }

        // ── Who has a position this month ──
        if ($action === 'slot_add' || $action === 'slot_set') {
            $buy = $buys[(int)$p('buy_id')] ?? null;
            if (!$buy) $flash(false, 'That position was not found.', $back);
            $files = $action === 'slot_add' ? array_merge(mkad_posted_files('art'), mkad_posted_files('art2', true), mkad_posted_sized('more', 'more_size')) : [];
            if ($action === 'slot_set' && ($cur = mkad_slots($conn, 'c.id = ' . (int)$p('cid'))[(int)$p('cid')] ?? null)) $buy = mkad_form_terms($buy, $cur);
            $conn->begin_transaction();
            [$cid, $why] = mkad_slot_save($conn, $buy, $ym, $_POST, mkad_accounts($conn), $action === 'slot_set' ? (int)$p('cid') : 0);
            if ($why === '' && $action === 'slot_add' && ($why = mkad_unsized($files)) === '' && ($files || $p('cr_link') !== '')) {
                // Art has no name of its own since 2026-12-04: the ad's name is the one name there is.
                $crid = mkad_insert($conn, 'marketing_ad_creatives', ['campaign_id' => $cid, 'name' => null,
                                                                       'link' => mb_substr(mkad_whole_link($p('cr_link')), 0, 500) ?: null]);
                $slot = mkad_slots($conn, "c.id = {$cid}")[$cid];
                $why  = mkad_add_art($conn, $slot, $buy, $crid, (string)$slot['name'], $p('cr_link'), $files);
            }
            if ($why !== '') { $conn->rollback(); $flash(false, $why, $back . '#buy-' . (int)$buy['id']); }
            // A shared ad is one ad: its name is the same for everyone who has it.
            if ($action === 'slot_set' && ($sv = mkad_slots($conn, "c.id = {$cid}")[$cid] ?? null) && $sv['sharing']) {
                foreach ($sv['sharing'] as $m) if ($m['id'] !== $cid) mkad_update($conn, 'marketing_campaigns', $m['id'], ['name' => $sv['name']]);
            }
            $conn->commit();
            $flash(true, $action === 'slot_add' ? 'Added.' : 'Saved.', $back . '#slot-' . $cid);
        }

        // Everything below acts on one month ad.
        $cid  = (int)$p('cid');
        $slot = $cid > 0 ? (mkad_slots($conn, "c.id = {$cid}")[$cid] ?? null) : null;
        if (!$slot) $flash(false, 'That ad was not found.', $back);
        $buy  = $buys[(int)$slot['buy_id']] ?? ['id' => 0, 'name' => (string)$slot['name'], 'platform' => (string)$slot['platform'], 'sold_by' => 'month'];
        $back = 'advertising.php?m=' . $slot['ym'];
        $here = $back . '#slot-' . $cid;
        [$first, $last] = mkad_month_bounds((string)$slot['ym']);

        if ($action === 'slot_del') {
            $conn->begin_transaction();
            mkad_delete_slot($conn, $cid);
            $conn->commit();
            $stay = array_filter($slot['sharing'], fn($m) => $m['id'] !== $cid);
            $flash(true, 'Removed.' . ($stay ? ' ' . implode(' and ', array_column($stay, 'who')) . ' still ' . (count($stay) > 1 ? 'have' : 'has') . ' the ad, at the same amount as before.' : ''),
                   $back . '#buy-' . (int)$slot['buy_id']);
        }

        // ── Share an ad with another agent (2026-12-07): they get their part, this ad's amount comes down by it ──
        if ($action === 'slot_share') {
            $accounts = mkad_accounts($conn);
            $iid  = (int)$p('share_intake');
            $paid = in_array($p('share_paid_by'), ['broker', 'mont_haus'], true) ? $p('share_paid_by') : '';
            $conn->begin_transaction();
            [$new, $why] = mkad_share_with($conn, $slot, $buy, $iid, $p('share_amount'), $paid, $accounts);
            if ($why !== '') { $conn->rollback(); $flash(false, $why . ' Nothing was changed.', $here); }
            $conn->commit();
            $now = mkad_slots($conn, "c.id IN ({$cid}, {$new})");
            $fig = fn(array $s) => !$s['cost'] ? '' : mkad_money(mkad_ad_terms($s) === 'month' ? (float)$s['cost']['amount'] : (float)$s['cost']['rate']) . (mkad_ad_terms($s) === 'month' ? '' : ' per ' . mkad_ad_terms($s));
            $flash(true, 'Shared with ' . $now[$new]['who'] . ': ' . $fig($now[$new]) . '. ' . $now[$cid]['who'] . ' now has ' . $fig($now[$cid]) . '.', $back . '#slot-' . $new);
        }

        // A shared ad's art is on the ad that holds it, whichever agent's row was used.
        if (str_starts_with($action, 'cr_') && $slot['lead_id'] > 0 && ($lead = mkad_slots($conn, 'c.id = ' . (int)$slot['lead_id'])[(int)$slot['lead_id']] ?? null)) {
            $slot = $lead; $cid = (int)$lead['id']; $here = $back . '#slot-' . $cid;
        }

        // ── Art: add it, or replace what is running from a day on ──
        if ($action === 'cr_add') {
            $files = array_merge(mkad_posted_files('art'), mkad_posted_files('art2', true), mkad_posted_sized('more', 'more_size'));
            $name  = (string)$slot['name'];                // the ad's name: what a link's content tag is made from when it has none
            if (!$files) $flash(false, 'Choose the art files.', $here);
            if (($why = mkad_unsized($files)) !== '') $flash(false, $why, $here);
            $replace = isset($_POST['replace']);
            $from    = null; $kept = 0; $gone = 0;
            $conn->begin_transaction();
            mkad_join_loose_art($conn, $cid);                  // a file with no art record stays with the art it was shown in
            if ($replace) {
                $from = $date_in($p('from'), $slot);
                if ($from === null) { $conn->rollback(); $flash(false, 'Choose the day the new art starts, inside ' . mkad_month_label((string)$slot['ym']) . '.', $here); }
                mkad_adopt_loose_art($conn, $cid);
                $slot = mkad_slots($conn, "c.id = {$cid}")[$cid];
                foreach ($slot['creatives'] as $cr) {
                    $w = mkad_creative_window($cr, $slot);
                    if (!$w || $w[1] < $from) continue;                      // never ran here, or already ended before that day
                    if ($w[0] >= $from) {
                        // The new art starts on or before this art's first day. In a month that has not begun the
                        // art has not run here at all (it is a copy from the month before), so it simply goes.
                        if ((string)$slot['ym'] > date('Y-m')) { mkad_delete_creative($conn, $cid, (int)$cr['id']); $gone++; continue; }
                        $conn->rollback();
                        $flash(false, 'The art there now starts on ' . date('F j', strtotime($w[0])) . '. Pick a later day, or use Remove on that art if it never ran.', $here);
                    }
                    mkad_update($conn, 'marketing_ad_creatives', (int)$cr['id'], ['run_to' => date('Y-m-d', strtotime($from . ' -1 day'))]); $kept++;
                }
            }
            $lo   = max($first, (string)($slot['start_date'] ?: $first));
            $crid = mkad_insert($conn, 'marketing_ad_creatives', ['campaign_id' => $cid, 'name' => null, 'link' => mb_substr(mkad_whole_link($p('cr_link')), 0, 500) ?: null,
                                                                   'run_from' => ($from !== null && $from > $lo) ? $from : null]);
            $why = mkad_add_art($conn, $slot, $buy, $crid, $name, $p('cr_link'), $files);
            if ($why !== '') { $conn->rollback(); $flash(false, $why, $here); }
            $conn->commit();
            $flash(true, !$replace ? 'The art was added.' : 'The new art starts ' . date('F j', strtotime((string)$from)) . '.'
                . ($kept ? ' The art before it is kept, with its own clicks.' : ($gone ? ' It takes the place of the art copied from the month before.' : '')), $here);
        }

        if ($action === 'cr_set' || $action === 'cr_del') {
            $crid = (int)$p('crid');
            $conn->begin_transaction();
            mkad_join_loose_art($conn, $cid);                                      // on an ad with one piece of art, they are its sizes
            if ($crid === 0) $crid = mkad_adopt_loose_art($conn, $cid);            // files that had no creative yet
            $slot = mkad_slots($conn, "c.id = {$cid}")[$cid];
            $cr = null;
            foreach ($slot['creatives'] as $x) if ((int)$x['id'] === $crid && $crid > 0) $cr = $x;
            if (!$cr) { $conn->rollback(); $flash(false, 'That art was not found.', $here); }

            if ($action === 'cr_del') {
                mkad_delete_creative($conn, $cid, $crid);
                $conn->commit();
                $flash(true, 'The art was removed.', $here);
            }

            $name = (string)$slot['name'];
            $link = mb_substr(mkad_whole_link($p('cr_link')), 0, 500);
            $rf = $p('run_from') === '' ? null : $date_in($p('run_from'), $slot);
            $rt = $p('run_to')   === '' ? null : $date_in($p('run_to'), $slot);
            if (($p('run_from') !== '' && $rf === null) || ($p('run_to') !== '' && $rt === null) || ($rf !== null && $rt !== null && $rf > $rt)) {
                $conn->rollback(); $flash(false, 'The dates must be inside ' . mkad_month_label((string)$slot['ym']) . ', the first before the last.', $here);
            }
            mkad_update($conn, 'marketing_ad_creatives', $crid, ['link' => $link ?: null, 'run_from' => $rf, 'run_to' => $rt, 'updated_at' => date('Y-m-d H:i:s')]);
            $drop = array_map('intval', (array)($_POST['drop'] ?? []));
            foreach ($cr['assets'] as $a) {
                $aid = (int)$a['id'];
                if (in_array($aid, $drop, true)) {
                    $conn->query("DELETE FROM marketing_campaign_assets WHERE id = {$aid} AND campaign_id = {$cid}");
                    mk_delete_creative_files($a['image_file'] ?? null, $a['image_thumb'] ?? null);
                } elseif ($link !== (string)($cr['link'] ?? '')) {
                    // The link changed: every file gets the new one, with its tags. An unchanged link is left
                    // exactly as the paper has it.
                    $url = mkad_art_link($link, (string)$slot['platform'], trim((string)($a['label'] ?? '')) !== '' ? (string)$a['label'] : (string)$buy['name'], $name);
                    if (strlen($url) > 500) { $conn->rollback(); $flash(false, 'That link is too long (500 characters at most).', $here); }
                    mkad_update($conn, 'marketing_campaign_assets', $aid, ['target_url' => $url !== '' ? $url : null]);
                }
            }
            // A size typed over in the grid: the file stays, with its link (mkad_resize_files()).
            mkad_resize_files($conn, $cr['assets'], (array)($_POST['size'] ?? []), $drop);
            // Replace in the grid: the new file takes the old one's place and keeps its link (mkad_swap_files()).
            [$why, $swap_old, $swap_new] = mkad_swap_files($conn, $cr['assets'], mkad_posted_swaps(), $drop);
            if ($why !== '') { $conn->rollback(); $flash(false, $why . ' Nothing was saved.', $here); }
            $files = array_merge(mkad_posted_files('art'), mkad_posted_files('art2', true), mkad_posted_sized('more', 'more_size'));
            $why = $files ? mkad_add_art($conn, $slot, $buy, $crid, $name, $link, $files) : '';
            if ($why !== '') { $conn->rollback(); foreach ($swap_new as [$nf, $nt]) mk_delete_creative_files($nf, $nt); $flash(false, $why, $here); }
            mkad_pair_links($conn, $cid, $crid);          // a 2x file keeps its original's link, whatever changed above
            $conn->commit();
            foreach ($swap_old as [$of, $ot]) mk_delete_creative_files($of, $ot);
            $flash(true, 'Saved.', $here);
        }

        $flash(false, 'Nothing was changed.', $back);
    } catch (Throwable $ex) {
        @$conn->rollback();
        error_log('advertising.php: ' . $ex->getMessage());
        $flash(false, 'That could not be saved. Nothing was changed.', $back);
    }
}

// ── The page ───────────────────────────────────────────────────────────────
$flash = $_SESSION['ad_flash'] ?? null;
unset($_SESSION['ad_flash']);
$hid   = '<input type="hidden" name="csrf_token" value="' . $e($csrf) . '">';
$buys  = $ready ? mkad_buys($conn) : [];
$prev  = mkad_ym_shift($ym, -1); $next = mkad_ym_shift($ym, 1);
$day_names = mkad_weekday_names();

/** How a position is sold, in a few words: "Wednesday and Saturday · $150 per day", "80,000 impressions per month · $1,360 per month", "$750 per month x 2". */
$buy_terms = function (array $b) use ($day_names): string {
    $bits = [];
    if ($b['sold_by'] === 'day') {
        $d = array_map(fn($i) => $day_names[$i], mkad_weekdays($b['weekdays'] ?? ''));
        if ($d) $bits[] = count($d) > 1 ? implode(', ', array_slice($d, 0, -1)) . ' and ' . end($d) : $d[0];
        if ($b['rate'] !== null) $bits[] = mkad_money((float)$b['rate']) . ' per day';
        if (!$bits) $bits[] = 'Sold per day';
    } elseif ($b['sold_by'] === 'week') {
        $bits[] = $b['rate'] !== null ? mkad_money((float)$b['rate']) . ' per week' : 'Sold per week';
    } else {
        if (!empty($b['impressions'])) $bits[] = number_format((int)$b['impressions']) . ' impressions per month';
        if ($b['rate'] !== null) $bits[] = mkad_money((float)$b['rate']) . ' per month';
        if (!$bits) $bits[] = 'Sold per month';
    }
    return implode(' · ', $bits) . (mkad_qty($b) > 1 ? ' x ' . mkad_qty($b) : '');
};
/** The sizes a position's ad needs, as a list. */
$buy_sizes = fn(array $b): array => array_values(array_filter(array_map('trim', explode(',', (string)($b['sizes'] ?? ''))), 'strlen'));

$css = '
    .av-flash { border-radius:10px; padding:10px 14px; font-size:14px; margin:0 0 16px; background:#e9f3ec; border:1px solid #bfe0c9; color:#1f5a35; }
    .av-flash.err { background:#fbeaea; border-color:#f0c9c9; color:#8f2424; }
    .av-bar { display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin:0 0 14px; }
    .av-bar h2 { font-family:"Cormorant Garamond",Georgia,serif; font-weight:500; font-size:30px; margin:0 6px; color:#1f242c; }
    .av-bar .sp { flex:1; }
    .av-btn { display:inline-block; font:inherit; font-size:13px; font-weight:600; color:#fff; background:#4a5566; border:1px solid #4a5566; border-radius:999px; padding:7px 15px; cursor:pointer; text-decoration:none; white-space:nowrap; }
    .av-btn:hover { background:#353e4b; border-color:#353e4b; color:#fff; text-decoration:none; }
    .av-btn.soft { background:#fff; color:#4a5569; border-color:#dfe3e8; padding:5px 12px; }
    .av-btn.soft:hover { border-color:#4a5566; background:#fff; color:#4a5569; }
    .av-btn.danger { background:#fff; color:#8f2424; border-color:#f0c9c9; padding:5px 12px; }
    .av-totals { display:flex; gap:22px; flex-wrap:wrap; background:#fff; border:1px solid #dfe3e8; border-radius:14px; padding:14px 20px; margin:0 0 22px; font-size:14px; color:#434b57; }
    .av-totals b { display:block; font-size:20px; font-weight:600; color:#1f242c; }
    .av-totals .warn b { color:#9a6700; }
    .av-paper { display:flex; align-items:center; gap:10px; flex-wrap:wrap; margin:28px 0 10px; }
    .av-paper h3 { font-family:"Cormorant Garamond",Georgia,serif; font-weight:500; font-size:26px; margin:0; color:#1f242c; flex:1; }
    .av-paper form { margin:0; }
    /* A tab per paper, in the heading type of the papers; the heading of each paper is then not repeated under it. */
    .av-tabs { display:none; gap:26px; flex-wrap:wrap; margin:26px 0 0; border-bottom:1px solid #dfe3e8; }
    .av-tabs.on { display:flex; }
    .av-tab { font-family:"Cormorant Garamond",Georgia,serif; font-weight:500; font-size:26px; line-height:1.2; color:#8a94a3; background:none; border:0; border-bottom:3px solid transparent; margin:0 0 -1px; padding:0 2px 8px; cursor:pointer; }
    .av-tab:hover { color:#4a5566; }
    .av-tab.on { color:#1f242c; border-bottom-color:#4a5566; }
    .av-pane.tabbed .av-paper { margin-top:16px; justify-content:flex-end; min-height:0; }
    .av-pane.tabbed .av-paper h3 { display:none; }
    .av-sent { font-size:13px; color:#6b7a8f; }
    .av-send { margin:0 0 14px; }
    .av-send .av-row { margin:0; }
    .av-upd { margin:12px 0; }
    .av-upd-h { display:block; font-size:12px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; color:#6b7a8f; margin:0 0 4px; }
    .av-upd label { display:flex; align-items:center; gap:7px; font-size:14px; color:#1f242c; padding:3px 0; margin:0; cursor:pointer; }
    .av-upd label input { accent-color:#4a5566; margin:0; }
    .av-upd label span { font-size:13px; color:#6b7a8f; }
    .av-cc { font-size:14px; color:#6b7a8f; padding-bottom:8px; }
    .av-send-go { margin-bottom:1px; }
    .av-box { background:#fff; border:1px solid #dfe3e8; border-radius:14px; padding:16px 20px; margin:0 0 14px; }
    .av-head { display:flex; align-items:baseline; gap:10px; flex-wrap:wrap; margin:0 0 4px; }
    .av-head h4 { font-size:17px; font-weight:600; margin:0; color:#1f242c; }
    .av-head .terms { font-size:13px; color:#6b7a8f; flex:1; }
    .av-head .tot { font-size:15px; font-weight:600; color:#1f242c; }
    .av-off { font-size:11px; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:#6b7280; background:#eceff3; border-radius:4px; padding:2px 6px; }
    .av-slot { display:grid; grid-template-columns:minmax(150px,1.1fr) minmax(220px,2.2fr) minmax(130px,1fr); gap:6px 18px; padding:14px 0; border-top:1px solid #e6e9ee; align-items:start; scroll-margin-top:90px; }
    .av-slot:target { background:#fafbe9; box-shadow:0 0 0 8px #fafbe9; }
    .av-who a { font-size:15px; font-weight:600; color:#1f242c; text-decoration:none; }
    .av-who a:hover { text-decoration:underline; }
    .av-sub { font-size:13px; color:#6b7a8f; margin-top:2px; }
    .av-adn { font-size:14px; color:#1f242c; margin-top:2px; }
    .av-cr { margin:0 0 8px; }
    .av-cr:last-child { margin-bottom:0; }
    .av-cr .nm { font-size:14px; font-weight:600; color:#1f242c; }
    .av-cr .when { font-size:12px; color:#6b7a8f; }
    .av-cr.past .nm, .av-cr.past .when { color:#8a94a3; font-weight:500; }
    .av-files { display:flex; gap:6px; flex-wrap:wrap; margin-top:4px; align-items:center; }
    .av-file { font-size:12px; color:#4a5569; border:1px solid #dfe3e8; border-radius:6px; padding:2px 8px; text-decoration:none; background:#f6f7f9; }
    .av-file:hover { border-color:#4a5566; color:#1f242c; text-decoration:none; }
    button.av-copy { font:inherit; font-size:12px; line-height:inherit; background:#fff; cursor:pointer; }
    .av-clicks { font-size:12px; font-weight:600; color:#1f5a35; background:#e9f3ec; border-radius:999px; padding:2px 9px; }
    .av-link { display:flex; flex-wrap:wrap; align-items:center; gap:6px 8px; margin-top:6px; }
    .av-tags { font-size:12px; color:#4a5569; overflow-wrap:anywhere; }
    .av-tags b { color:#1f242c; font-weight:600; }
    .av-tags.none { color:#9aa4b2; }
    .av-clicks.grey { color:#4a5569; background:#eef0f3; }
    .av-other .av-head { margin-bottom:4px; }
    .av-other .av-tags { font-size:13px; }
    .av-none { font-size:13px; color:#9a6700; }
    .av-cost { text-align:right; }
    .av-cost b { font-size:17px; font-weight:600; color:#1f242c; }
    .av-cost .pays { font-size:12px; color:#6b7a8f; margin-top:2px; }
    .av-chip { display:inline-block; font-size:11px; font-weight:700; border-radius:4px; padding:2px 6px; margin-top:4px; }
    .av-chip.amber { background:#fdf3d6; color:#7a5200; }
    .av-chip.grey { background:#eceff3; color:#555f6d; }
    .av-tools { grid-column:1 / -1; display:flex; gap:6px; flex-wrap:wrap; align-items:flex-start; }
    .av-tools details[open] { flex-basis:100%; order:9; }
    .av-tools details > summary, .av-add > summary { display:inline-block; list-style:none; cursor:pointer; }
    .av-tools details > summary::-webkit-details-marker, .av-add > summary::-webkit-details-marker { display:none; }
    .av-tools details[open] > summary, .av-add[open] > summary { margin-bottom:10px; }
    .av-form { background:#f6f7f9; border:1px solid #e6e9ee; border-radius:10px; padding:14px; }
    .av-add { border-top:1px solid #e6e9ee; padding-top:12px; margin-top:2px; }
    .av-box > .av-add:nth-child(2) { border-top:0; padding-top:6px; }
    .av-row { display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end; margin:0 0 12px; }
    .av-row label { display:block; font-size:12px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; color:#6b7a8f; margin:0; }
    .av-row label.grow { flex:1; min-width:220px; }
    .av-row input[type=text], .av-row input[type=url], .av-row input[type=date], .av-row select {
        display:block; width:100%; margin-top:4px; font:inherit; font-size:14px; font-weight:400; letter-spacing:0; text-transform:none; color:#1f242c;
        border:1px solid #c9d0d9; border-radius:8px; padding:7px 10px; background:#fff; }
    .av-row input.num { width:110px; }
    .av-row input[type=file] { display:block; margin-top:4px; font-size:13px; font-weight:400; letter-spacing:0; text-transform:none; max-width:240px; }
    .av-row label.tick { display:flex; align-items:center; gap:7px; font-size:14px; font-weight:400; letter-spacing:0; text-transform:none; color:#1f242c; padding-bottom:8px; }
    .av-row label.tick input { accent-color:#4a5566; margin:0; }
    .av-grid { background:#fff; border:1px solid #dfe3e8; border-radius:10px; margin:0 0 12px; overflow:hidden; }
    .av-grid table { width:100%; border-collapse:collapse; }
    .av-grid th { text-align:left; font-size:12px; font-weight:600; letter-spacing:.06em; text-transform:uppercase; color:#6b7a8f; padding:9px 14px; background:#f1f4f7; border-bottom:1px solid #dfe3e8; }
    .av-grid td { padding:9px 14px; border-bottom:1px solid #eef0f3; font-size:14px; vertical-align:middle; }
    .av-grid tr:last-child td { border-bottom:0; }
    .av-grid td.sz { font-weight:600; color:#1f242c; width:190px; white-space:nowrap; }
    .av-grid td.sz input { font:inherit; font-size:14px; font-weight:400; width:150px; color:#1f242c; border:1px solid #c9d0d9; border-radius:8px; padding:6px 10px; background:#fff; }
    .av-grid td.fl { overflow-wrap:anywhere; }
    .av-grid td.fl a { color:#1f242c; text-decoration:underline; text-decoration-color:#c9d0d9; text-underline-offset:3px; }
    .av-grid .no { color:#9a6700; }
    .av-grid .js-picked { color:#1f5a35; font-weight:600; }
    .av-grid .js-picked:not(:empty) { display:block; margin-top:2px; }
    .av-grid td.ac { white-space:nowrap; text-align:right; width:1%; }
    .av-grid .av-pick { cursor:pointer; margin:0; }
    .av-grid label.rm { display:inline-flex; align-items:center; gap:6px; font-size:13px; color:#8f2424; margin:0 0 0 12px; cursor:pointer; }
    .av-grid label.rm input { accent-color:#8f2424; margin:0; }
    .av-grid .js-more-size { margin-left:6px; }
    .av-go { display:flex; gap:10px; align-items:center; }
    .av-empty { font-size:14px; color:#6b7a8f; margin:10px 0 0; }
    .av-build { align-self:flex-end; margin-bottom:3px; }
    .av-builder { background:#fff; border:1px solid #dfe3e8; border-radius:10px; padding:14px 14px 2px; margin:0 0 12px; }
    .av-builder h5 { font-size:12px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#6b7a8f; margin:0 0 10px; }
    .av-builder .av-row label { flex:1; min-width:150px; }
    .av-builder .av-row label.narrow { flex:none; min-width:150px; }
    .av-preview { flex:1; min-width:240px; font-family:ui-monospace, SFMono-Regular, Menlo, monospace; font-size:12.5px; color:#1f242c; background:#f6f7f9; border:1px solid #e6e9ee; border-radius:8px; padding:9px 11px; word-break:break-all; }
    .av-loose { background:#fffaf0; border:1px solid #f0dfb8; border-radius:14px; padding:14px 20px; margin:0 0 22px; }
    .av-loose > summary { font-size:15px; font-weight:600; color:#1f242c; cursor:pointer; }
    .av-loose-row { display:flex; gap:12px; flex-wrap:wrap; align-items:center; padding:10px 0; border-top:1px solid #f0e6cc; font-size:14px; color:#1f242c; }
    .av-loose-row:first-of-type { margin-top:10px; }
    .av-loose-row .what { flex:1; min-width:240px; }
    .av-loose-row .what small { display:block; font-size:12px; color:#6b7a8f; }
    .av-loose-row form { display:flex; gap:8px; align-items:center; margin:0; }
    .av-loose-row select { font:inherit; font-size:14px; border:1px solid #c9d0d9; border-radius:8px; padding:6px 10px; background:#fff; }
    .av-days label.tick { padding-bottom:0; }
    @media (max-width:760px) { .av-slot { grid-template-columns:1fr; } .av-cost { text-align:left; } }
';

if ($view === 'buys') {
    admin_tool_header([
        'title'   => 'Buys',
        'hint'    => 'The positions you buy at each paper. Set up once; each month gives them out.',
        'actions' => '<a class="av-btn soft" href="advertising.php?m=' . $e($ym) . '"><i class="ti ti-arrow-left"></i> Advertising</a>',
        'css'     => $css,
    ]);
    if ($flash) echo '<p class="av-flash' . ($flash['ok'] ? '' : ' err') . '">' . $e($flash['text']) . '</p>';
    if (!$ready) { echo '<p class="av-flash err">Not set up yet. Run <code>sql/ad_months_v1.sql</code> in TablePlus, then open this page again.</p>'; admin_tool_footer(); exit; }

    /** A buy's form fields. $b: the row, or [] for a new one. */
    $week_ok = mk_enum_has($conn, 'marketing_ad_buys', 'sold_by', 'week');      // sql/ad_months_v2_week.sql
    $qty_ok  = mk_column_exists($conn, 'marketing_ad_buys', 'qty');           // sql/ad_months_v3_qty.sql
    $x2_ok   = mkad_has_2x($conn);                                              // sql/ad_months_v6_2x.sql
    $buy_fields = function (array $b, string $n) use ($e, $outlets, $day_names, $week_ok, $qty_ok, $x2_ok): string {
        $sold = (string)($b['sold_by'] ?? 'day');
        $on   = mkad_weekdays($b['weekdays'] ?? '');
        ob_start(); ?>
        <div class="av-row">
          <?php if (!$b): ?>
          <label>Paper
            <select name="platform" required><option value="">Choose</option>
              <?php foreach ($outlets as $k => $l): ?><option value="<?= $e($k) ?>"><?= $e($l) ?></option><?php endforeach; ?>
            </select></label>
          <?php endif; ?>
          <label class="grow">Position <input type="text" name="name" maxlength="120" value="<?= $e($b['name'] ?? '') ?>" required autocomplete="off"></label>
          <label>Sold
            <select name="sold_by" class="js-sold">
              <option value="day"<?= $sold === 'day' ? ' selected' : '' ?>>Per day</option>
              <?php if ($week_ok || $sold === 'week'): ?><option value="week"<?= $sold === 'week' ? ' selected' : '' ?>>Per week</option><?php endif; ?>
              <option value="month"<?= $sold === 'month' ? ' selected' : '' ?>>Per month</option>
            </select></label>
          <label>Rate <input type="text" name="rate" class="num" inputmode="decimal" value="<?= $e(isset($b['rate']) ? rtrim(rtrim((string)$b['rate'], '0'), '.') : '') ?>" autocomplete="off"></label>
          <?php if ($qty_ok): ?><label>How many <input type="text" name="qty" class="num" inputmode="numeric" maxlength="2" value="<?= mkad_qty($b) ?>" autocomplete="off"></label><?php endif; ?>
          <label class="js-month-only">Impressions <input type="text" name="impressions" class="num" inputmode="numeric" value="<?= $e($b['impressions'] ?? '') ?>" autocomplete="off"></label>
        </div>
        <div class="av-row av-days js-day-only">
          <?php foreach ($day_names as $i => $d): ?>
          <label class="tick"><input type="checkbox" name="weekdays[]" value="<?= $i ?>"<?= in_array($i, $on, true) ? ' checked' : '' ?>> <?= $e($d) ?></label>
          <?php endforeach; ?>
        </div>
        <div class="av-row">
          <label class="grow">Art sizes <input type="text" name="sizes" maxlength="255" value="<?= $e($b['sizes'] ?? '') ?>" placeholder="970x250, 320x50" autocomplete="off"></label>
          <?php if ($x2_ok): ?><label class="tick"><input type="checkbox" name="want_2x" value="1"<?= !empty($b['want_2x']) ? ' checked' : '' ?>> Original and 2x</label><?php endif; ?>
          <?php if ($b): ?><label class="tick"><input type="checkbox" name="is_active" value="1"<?= !empty($b['is_active']) ? ' checked' : '' ?>> Still buying</label><?php endif; ?>
        </div>
        <?php return (string)ob_get_clean();
    };
    ?>
    <form method="post" action="advertising.php?view=buys&amp;m=<?= $e($ym) ?>" class="av-box">
      <?= $hid ?><input type="hidden" name="ad_action" value="buy_add">
      <div class="av-head"><h4>Add a position</h4></div>
      <?= $buy_fields([], 'new') ?>
      <div class="av-go"><button type="submit" class="av-btn">Add</button></div>
    </form>
    <?php foreach ($outlets as $plat => $label):
        $mine = array_filter($buys, fn($b) => $b['platform'] === $plat);
        if (!$mine) continue; ?>
    <div class="av-paper"><h3><?= $e($label) ?></h3></div>
    <div class="av-box">
      <?php $i = 0; foreach ($mine as $b): ?>
      <div class="av-slot" style="grid-template-columns:1fr;<?= $i++ ? '' : 'border-top:0;padding-top:0;' ?>">
        <div class="av-head"><h4><?= $e($b['name']) ?></h4><span class="terms"><?= $e($buy_terms($b)) ?><?= $buy_sizes($b) ? ' · ' . $e(implode(', ', $buy_sizes($b))) : '' ?></span>
          <?php if (empty($b['is_active'])): ?><span class="av-off">Not buying</span><?php endif; ?></div>
        <div class="av-tools">
          <details><summary class="av-btn soft">Edit</summary>
            <form method="post" action="advertising.php?view=buys&amp;m=<?= $e($ym) ?>" class="av-form">
              <?= $hid ?><input type="hidden" name="ad_action" value="buy_set"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
              <?= $buy_fields($b, (string)$b['id']) ?>
              <div class="av-go"><button type="submit" class="av-btn">Save</button></div>
            </form>
          </details>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
    <script>
    (function () {
      // Per day shows the days; by the month shows Impressions.
      function sync(form) {
        var sold = form.querySelector('.js-sold').value;
        form.querySelectorAll('.js-day-only').forEach(function (x) { x.style.display = sold === 'day' ? '' : 'none'; });
        form.querySelectorAll('.js-month-only').forEach(function (x) { x.style.display = sold === 'month' ? '' : 'none'; });
      }
      document.querySelectorAll('form').forEach(function (f) {
        var s = f.querySelector('.js-sold');
        if (!s) return;
        s.addEventListener('change', function () { sync(f); });
        sync(f);
      });
    })();
    </script>
    <?php
    admin_tool_footer();
    exit;
}

// ── A month ────────────────────────────────────────────────────────────────
admin_tool_header([
    'title'   => 'Advertising',
    'hint'    => 'Each month by paper and position: who has it, what is running, what it costs and how it did.',
    'actions' => '<a class="av-btn soft" href="ad_report.php?y=' . $e(substr($ym, 0, 4)) . '"><i class="ti ti-report"></i> Report</a> <a class="av-btn soft" href="advertising.php?view=buys&amp;m=' . $e($ym) . '"><i class="ti ti-settings"></i> Buys</a>',
    'css'     => $css,
]);
if ($flash) echo '<p class="av-flash' . ($flash['ok'] ? '' : ' err') . '">' . $e($flash['text']) . '</p>';
if (!$ready) { echo '<p class="av-flash err">Not set up yet. Run <code>sql/ad_months_v1.sql</code> in TablePlus, then open this page again.</p>'; admin_tool_footer(); exit; }

$slots    = mkad_month($conn, $ym);
$accounts = mkad_accounts($conn);
$loose    = mkad_loose_ads($conn, $ym, $buys);
[$first, $last] = mkad_month_bounds($ym);
$today    = date('Y-m-d');

$by_buy = [];
foreach ($slots as $cid => $s) $by_buy[(int)$s['buy_id']][$cid] = $s;

// Months already invoiced, per account: a change here will show on Billing as a changed invoice.
$invoiced = [];
if ($slots && mk_table_exists($conn, 'marketing_billing_months')) {
    $r = $conn->query("SELECT intake_id FROM marketing_billing_months WHERE ym = '" . $conn->real_escape_string($ym) . "' AND billed_at IS NOT NULL");
    foreach ($r ? $r->fetch_all(MYSQLI_ASSOC) : [] as $x) $invoiced[(int)$x['intake_id']] = true;
}

// The month in figures, and each creative's clicks inside the days it ran.
$tot = ['all' => 0.0, 'mh' => 0.0, 'broker' => 0.0, 'unassigned' => 0.0, 'direct' => 0.0, 'unset' => 0];
$has_direct = mk_column_exists($conn, 'marketing_campaigns', 'paid_direct');   // Paid directly by agent (sql/campaign_paid_direct_v1.sql)
$clicks = ['clicks' => 0, 'leads' => 0]; $any_clicks = false; $click_sets = [];
$page_links = [];                               // every link an ad on this page uses, whatever its days
$stats = [];                                    // [cid][creative id] => ['clicks', 'leads'] or null
foreach ($slots as $cid => $s) {
    if ($s['cost']) {
        $tot['all'] += (float)$s['cost']['amount'];
        foreach (['mh', 'broker', 'unassigned', 'direct'] as $k) $tot[$k] += (float)($s['cost']['parts'][$k] ?? 0);
        if (!$s['cost']['set']) $tot['unset']++;
    }
    if ($s['lead_id'] > 0) continue;            // a shared ad's art is drawn and counted on the ad that holds it
    foreach ($s['creatives'] as $cr) {
        $w = mkad_creative_window($cr, $s);
        foreach (mkad_creative_links($cr) as $u) $page_links[$u] = true;
        $n = $w ? mk_ad_stats(mkad_creative_links($cr), $w[0], $w[1]) : null;
        $stats[$cid][(int)$cr['id']] = $n;
        if (!$n) continue;
        $any_clicks = true;
        $click_sets[] = [mkad_creative_links($cr), $w[0], $w[1]];
    }
}
// The month's total counts a click once: two ads that share one link (the Wednesday and the Saturday Marquee
// with the same link) each show its clicks, and the total does not add them twice.
if ($any_clicks) $clicks = mk_ad_stats_sets($click_sets) ?? $clicks;
$prev_has = in_array($prev, mkad_months_with_ads($conn), true);

/** Who pays, in a few words. */
$pays_words = function (array $s): string {
    $c = $s['cost'];
    if (($s['who_type'] ?? '') === 'corporate') return 'Mont Haus pays';
    $direct = !empty($s['paid_direct']);   // the agent paid the paper on their own card: recorded, never billed
    return match ($c['paid_by'] ?? null) {
        'broker'    => $direct ? 'Paid directly by agent' : 'Agent pays',
        'mont_haus' => 'Mont Haus pays',
        'split'     => $direct ? 'Agent ' . mkad_money((float)$c['parts']['direct']) . ' paid directly, Mont Haus ' . mkad_money((float)$c['parts']['mh'])
                               : 'Agent ' . mkad_money((float)$c['parts']['broker']) . ', Mont Haus ' . mkad_money((float)$c['parts']['mh']),
        default     => '',
    };
};

/** The art fields of a form: the link, one file box per size the position needs, and a Size + File row for any other. */
/*  No Art name since 2026-12-04 ("I only need to see the Ad name"); $ad is the ad's name, which the link builder
    makes the content tag from. No file goes up without a size ("Make dimensions required when I add an ad"). */
/*  The files are a grid (2026-12-04: "Uploaded files exist for these sizes but I wouldn't know it looking here"): one row per
    size the position needs, with the file already there ($assets, the art's files; none on Add) and Replace, or "No file
    yet" and Upload; the art's other files; then Size + file rows for anything else. A browser's own "No file chosen"
    is never shown: the file boxes are hidden behind the buttons and the chosen file's name is printed beside them. */
$art_fields = function (array $buy, string $link = '', bool $need = false, int $who = 0, array $tags = [], string $ad = '', array $assets = []) use ($e, $buy_sizes): string {
    // "Build with UTMs" opens the link builder under this row (the script at the foot of the page). It starts
    // from the link in the box, else from the tags the page would give the link by itself: the paper, web,
    // the position. $who: the ad's account, for its listings; 0 = the form's own Who box. $tags: the tags the
    // art's files carry already (mkad_common_tags()), which come before those.
    ob_start(); ?>
      <div class="av-row">
        <label class="grow">Link <input type="text" name="cr_link" maxlength="500" value="<?= $e($link) ?>" placeholder="https://monthaus.com/…" autocomplete="off" spellcheck="false"></label>
        <button type="button" class="av-btn soft av-build js-build" data-who="<?= (int)$who ?>" data-source="<?= $e(mk_ad_source((string)$buy['platform'])) ?>" data-campaign="<?= $e(mkad_tag((string)$buy['name'])) ?>" data-name="<?= $e($ad) ?>" data-tags="<?= $e(json_encode((object)$tags)) ?>">Build with UTMs</button>
      </div>
      <?php $acc = 'accept=".jpg,.jpeg,.png,.gif,.pdf"'; ?>
      <div class="av-grid">
        <table>
          <thead><tr><th>Size</th><th>File</th><th></th></tr></thead>
          <tbody>
            <?php foreach (mkad_art_grid($buy_sizes($buy), !empty($buy['want_2x']), $assets) as $g): $a = $g['asset']; ?>
            <tr>
              <td class="sz"><?php if ($a && !empty($g['edit'])): /* a file that is not one of the position's sizes: its size is typed here */ ?><input type="text" name="size[<?= (int)$a['id'] ?>]" value="<?= $e($g['value']) ?>" maxlength="80" placeholder="Size" aria-label="Size" autocomplete="off"><?= $g['x2'] ? ' 2x' : '' ?><?php else: ?><?= $e($g['label']) ?><?php endif; ?></td>
              <?php if ($a): /* a file is there: its name, Replace (it keeps its link), Remove */ ?>
              <td class="fl"><?php if (!empty($a['image_file'])): ?><a href="creative.php?asset=<?= (int)$a['id'] ?>" target="_blank" rel="noopener"><?= $e(trim((string)($a['image_orig_name'] ?? '')) !== '' ? $a['image_orig_name'] : 'File') ?></a><?php else: ?><span class="no">No file yet</span><?php endif; ?><span class="js-picked"></span></td>
              <td class="ac"><label class="av-btn soft av-pick"><input type="file" name="swap[<?= (int)$a['id'] ?>]" data-says="Replace with " hidden <?= $acc ?>><?= !empty($a['image_file']) ? 'Replace' : 'Upload' ?></label>
                <label class="rm"><input type="checkbox" name="drop[]" value="<?= (int)$a['id'] ?>"> Remove</label></td>
              <?php else: ?>
              <td class="fl"><span class="no">No file yet</span><span class="js-picked"></span></td>
              <td class="ac"><label class="av-btn soft av-pick"><input type="file" name="<?= $g['x2'] ? 'art2' : 'art' ?>[<?= $e($g['size']) ?>]" hidden <?= $acc ?>>Upload</label></td>
              <?php endif; ?>
            </tr>
            <?php endforeach; ?>
            <tr class="js-sized">
              <td class="sz"><input type="text" name="more_size[]" maxlength="80" placeholder="<?= $buy_sizes($buy) ? 'Other size' : 'Size' ?>" aria-label="Size" autocomplete="off"></td>
              <td class="fl"><span class="js-picked"></span></td>
              <td class="ac"><label class="av-btn soft av-pick"><input type="file" name="more[]" hidden <?= $acc ?>>Upload</label>
                <button type="button" class="av-btn soft js-more-size"><i class="ti ti-plus"></i> Size</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    <?php return (string)ob_get_clean();
};

/** The money fields of a month ad's form. $s: the month ad, or null for a new one. */
/*  $left: for a new one in a position with a monthly rate, what is left of that rate this month. It fills the
    Amount box, to be changed when the share differs. */
$money_fields = function (array $buy, ?array $s, ?float $left = null) use ($e, $accounts, $day_names, $has_direct): string {
    $iid  = (int)($s['intake_id'] ?? 0);
    $list = $accounts;
    if ($s && !isset($list[$iid])) $list[$iid] = ['name' => (string)$s['who'], 'type' => (string)$s['who_type']];   // an account since archived keeps its ad
    $paid = (string)($s['paid_by'] ?? '');
    $num  = fn($v) => $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float)$v, 2, '.', ''), '0'), '.');
    $corp = $s && ($s['who_type'] ?? '') === 'corporate';
    $buy  = mkad_form_terms($buy, $s);                      // the position's terms today (a past month keeps its own)
    $own  = $s ? mkad_ad_terms($s) : '';                    // how this ad is charged now
    ob_start(); ?>
      <?php /* The ad's name: the one name it has, here, on the paper's page, on the agent's Advertising tab and in their portal.
               On Add too since 2026-12-04 (art has no name of its own any more); left empty, a new ad is named for its position. */ ?>
      <div class="av-row"><label class="grow">Ad name <input type="text" name="name" maxlength="160" value="<?= $e($s['name'] ?? '') ?>" autocomplete="off"></label></div>
      <div class="av-row">
        <label class="grow">Who
          <select name="intake_id" class="js-who" required>
            <?php if (!$s): ?><option value="">Choose</option><?php endif; ?>
            <?php foreach ($list as $id => $a): ?><option value="<?= (int)$id ?>" data-type="<?= $e($a['type']) ?>"<?= $id === $iid ? ' selected' : '' ?>><?= $e($a['name']) ?></option><?php endforeach; ?>
          </select></label>
        <?php if ($buy['sold_by'] === 'day'): $days = mkad_weekdays($buy['weekdays'] ?? ''); $wd = $s['unit_weekday'] ?? ''; ?>
        <?php if ($days): ?>
        <label>Day
          <select name="weekday">
            <?php if (!$s): ?><option value="">Choose</option><?php endif; ?>
            <?php foreach ($days as $d): ?><option value="<?= $d ?>"<?= (string)$wd === (string)$d ? ' selected' : '' ?>><?= $e($day_names[$d]) ?></option><?php endforeach; ?>
            <?php if ($s && ($wd === null || $wd === '')): ?><option value="" selected>By number of days</option><?php endif; ?>
          </select></label>
        <?php endif; ?>
        <label>Per day <input type="text" name="rate" class="num" inputmode="decimal" value="<?= $e($num($own === 'day' ? $s['unit_rate'] : $buy['rate'])) ?>" autocomplete="off"></label>
        <label>Days <input type="text" name="days" class="num" inputmode="decimal" value="<?= $e($num($own === 'day' ? ($s['row']['units'] ?? null) : null)) ?>" placeholder="<?= $days ? 'calendar' : '' ?>" autocomplete="off"></label>
        <?php elseif ($buy['sold_by'] === 'week'):
            // Weeks: what was typed. An ad still charged by the month whose amount is a whole number of weeks at
            // the position's rate ($2,000 at $500 a week) opens as that many weeks, to be checked and saved.
            $wk = $own === 'week' ? ($s['row']['units'] ?? null) : null;
            $wr = (float)($buy['rate'] ?? 0); $wa = (float)($s['row']['amount'] ?? 0);
            if ($own === 'month' && $wr > 0 && $wa > 0 && abs($wa / $wr - round($wa / $wr)) < 0.0001) $wk = round($wa / $wr); ?>
        <label>Per week <input type="text" name="rate" class="num" inputmode="decimal" value="<?= $e($num($own === 'week' ? $s['unit_rate'] : $buy['rate'])) ?>" autocomplete="off"></label>
        <label>Weeks <input type="text" name="weeks" class="num" inputmode="decimal" value="<?= $e($num($wk)) ?>" autocomplete="off"></label>
        <?php else: ?>
        <label>Amount <input type="text" name="amount" class="num" inputmode="decimal" value="<?= $e($num($s ? ($own === 'month' ? ($s['row']['amount'] ?? null) : null) : $left)) ?>"<?= $buy['rate'] !== null ? ' placeholder="' . $e($num($buy['rate'])) . '"' : '' ?> autocomplete="off"></label>
        <?php endif; ?>
        <label class="js-pays"<?= $corp ? ' style="display:none"' : '' ?>>Who pays
          <select name="paid_by" class="js-paid">
            <option value="">Choose</option>
            <option value="broker"<?= $paid === 'broker' ? ' selected' : '' ?>>Agent</option>
            <option value="mont_haus"<?= $paid === 'mont_haus' ? ' selected' : '' ?>>Mont Haus</option>
            <option value="split"<?= $paid === 'split' ? ' selected' : '' ?>>Split</option>
          </select></label>
        <label class="js-split"<?= $paid === 'split' && !$corp ? '' : ' style="display:none"' ?>>Agent <input type="text" name="paid_broker_amount" class="num" inputmode="decimal" value="<?= $e($num($s['paid_broker_amount'] ?? null)) ?>" autocomplete="off"></label>
        <label class="js-split"<?= $paid === 'split' && !$corp ? '' : ' style="display:none"' ?>>Mont Haus <input type="text" name="paid_mh_amount" class="num" inputmode="decimal" value="<?= $e($num($s['paid_mh_amount'] ?? null)) ?>" autocomplete="off"></label>
      </div>
      <?php if ($has_direct): ?><div class="av-row js-direct"<?= !$corp && in_array($paid, ['broker', 'split'], true) ? '' : ' style="display:none"' ?>><label class="tick"><input type="checkbox" name="paid_direct" value="1"<?= !empty($s['paid_direct']) ? ' checked' : '' ?>> Paid directly by agent</label></div><?php endif; ?>
      <div class="av-row"><label class="grow">Note <input type="text" name="note" maxlength="255" value="<?= $e($s['row']['note'] ?? '') ?>" autocomplete="off"></label></div>
    <?php return (string)ob_get_clean();
};
?>
    <div class="av-bar">
      <a class="av-btn soft" href="advertising.php?m=<?= $e($prev) ?>"><i class="ti ti-chevron-left"></i> <?= $e(date('M Y', strtotime($prev . '-01'))) ?></a>
      <h2><?= $e(mkad_month_label($ym)) ?></h2>
      <a class="av-btn soft" href="advertising.php?m=<?= $e($next) ?>"><?= $e(date('M Y', strtotime($next . '-01'))) ?> <i class="ti ti-chevron-right"></i></a>
      <?php if ($ym !== date('Y-m')): ?><a class="av-btn soft" href="advertising.php">This month</a><?php endif; ?>
      <span class="sp"></span>
      <?php if ($slots): ?>
      <form method="post" action="advertising.php?m=<?= $e($ym) ?>" style="margin:0;"><?= $hid ?><input type="hidden" name="ad_action" value="copy">
        <button type="submit" class="av-btn"><i class="ti ti-copy"></i> Copy to <?= $e(date('F', strtotime($next . '-01'))) ?></button></form>
      <?php endif; ?>
    </div>

    <?php if ($slots): ?>
    <div class="av-totals">
      <div><b><?= $e(mkad_money($tot['all'])) ?></b>Total</div>
      <div><b><?= $e(mkad_money($tot['mh'])) ?></b>Mont Haus</div>
      <div><b><?= $e(mkad_money($tot['broker'])) ?></b>Agents</div>
      <?php if ($tot['direct'] > 0): ?><div><b><?= $e(mkad_money($tot['direct'])) ?></b>Paid directly by agents</div><?php endif; ?>
      <?php if ($tot['unassigned'] > 0): ?><div class="warn"><b><?= $e(mkad_money($tot['unassigned'])) ?></b>Who pays not chosen</div><?php endif; ?>
      <?php if ($tot['unset'] > 0): ?><div class="warn"><b><?= (int)$tot['unset'] ?></b><?= $tot['unset'] === 1 ? 'Amount not set' : 'Amounts not set' ?></div><?php endif; ?>
      <?php if ($any_clicks): ?><div><b><?= number_format($clicks['clicks']) ?></b><?= $clicks['clicks'] === 1 ? 'Click' : 'Clicks' ?></div>
      <div><b><?= number_format($clicks['leads']) ?></b><?= $clicks['leads'] === 1 ? 'Lead' : 'Leads' ?></div><?php endif; ?>
    </div>
    <?php elseif ($prev_has): ?>
    <form method="post" action="advertising.php?m=<?= $e($prev) ?>" class="av-box" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;">
      <?= $hid ?><input type="hidden" name="ad_action" value="copy">
      <span style="flex:1;font-size:15px;color:#1f242c;">Nothing in <?= $e(mkad_month_label($ym)) ?> yet.</span>
      <button type="submit" class="av-btn"><i class="ti ti-copy"></i> Copy from <?= $e(date('F', strtotime($prev . '-01'))) ?></button>
    </form>
    <?php endif; ?>

    <?php if ($loose): // ads made on an account's Ads tab before month pages, running this month ?>
    <details class="av-loose"<?= $ym >= date('Y-m') ? ' open' : '' ?>>
      <summary><?= count($loose) === 1 ? '1 ad running this month is' : count($loose) . ' ads running this month are' ?> not on this page yet</summary>
      <?php foreach ($loose as $lid => $c):
          $res  = mk_camp_resolve($c, $ym, $c['ov']);
          $opts = []; $why = '';
          foreach ($buys as $b) {
              if ($b['platform'] !== $c['platform']) continue;
              $plan = mkad_move_plan($c, $ym, $c['ov'], $b);
              if (isset($plan['error'])) { if ($why === '' || ($b['sold_by'] === 'day') === ($c['billing_mode'] === 'per_unit')) $why = $plan['error']; continue; }
              $opts[(int)$b['id']] = (string)$b['name'];
          }
          $runs_on = ($c['end_date'] ?: '') === '' || $c['end_date'] > $last; ?>
      <div class="av-loose-row">
        <div class="what"><a href="agent.php?id=<?= (int)$c['intake_id'] ?>&amp;tab=advertising#camp-<?= (int)$lid ?>" style="color:#1f242c;font-weight:600;"><?= $e($c['who']) ?></a>
          · <?= $e($outlets[$c['platform']] ?? $c['platform']) ?> · <?= $e($c['name'] ?: 'Ad') ?>
          <small><?= $res === null ? 'No days this month' : ($res['set'] ? $e(mkad_money((float)$res['amount'])) . ' this month' : 'Amount not set this month') ?>
            · <?= $e(date('M j, Y', strtotime((string)$c['start_date']))) ?> to <?= ($c['end_date'] ?: '') === '' ? 'no end date' : $e(date('M j, Y', strtotime((string)$c['end_date']))) ?><?= $opts && $runs_on ? '. Moved, it ends with this month; the next month comes from Copy.' : '' ?></small></div>
        <?php if ($opts): ?>
        <form method="post" action="advertising.php?m=<?= $e($ym) ?>"><?= $hid ?><input type="hidden" name="ad_action" value="move"><input type="hidden" name="cid" value="<?= (int)$lid ?>">
          <select name="buy_id" required aria-label="Position"><option value="">Position</option>
            <?php foreach ($opts as $bid => $bn): ?><option value="<?= $bid ?>"><?= $e($bn) ?></option><?php endforeach; ?></select>
          <button type="submit" class="av-btn soft">Move here</button></form>
        <?php else: ?><span class="av-sub"><?= $e($why !== '' ? $why : 'No position at this paper yet.') ?></span><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </details>
    <?php endif; ?>

    <?php if (!$buys): ?>
    <div class="av-box"><p class="av-empty" style="margin:0;">No positions yet. <a href="advertising.php?view=buys&amp;m=<?= $e($ym) ?>">Add the first on Buys.</a></p></div>
    <?php endif; ?>

    <?php // A tab per paper (Nikki, 2026-12-04: "It's visually confusing to scroll down through all the VD to see the
          // ADN ads"). The papers are the ones drawn below; with one paper there are no tabs. The script under the
          // loop shows one paper at a time; without it every paper is shown, one under the other, as before.
          $paper_tabs = [];
          foreach ($outlets as $plat => $label) {
              if (array_filter($buys, fn($b) => $b['platform'] === $plat && (!empty($b['is_active']) || !empty($by_buy[(int)$b['id']])))) $paper_tabs[$plat] = $label;
          }
          if (count($paper_tabs) > 1): ?>
    <div class="av-tabs" role="tablist">
      <?php foreach ($paper_tabs as $plat => $label): ?>
      <button type="button" class="av-tab" role="tab" data-paper="<?= $e($plat) ?>" aria-controls="paper-<?= $e($plat) ?>"><?= $e($label) ?></button>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php foreach ($outlets as $plat => $label):
        // A position shows while it is being bought, or when it has ads this month.
        $mine = array_filter($buys, fn($b) => $b['platform'] === $plat && (!empty($b['is_active']) || !empty($by_buy[(int)$b['id']])));
        if (!$mine) continue;
        $has_ads = (bool)array_filter($mine, fn($b) => !empty($by_buy[(int)$b['id']]));
        $key = mkad_sheet_token($conn, $plat);
        $sent = mkad_sheet_sent($conn, $plat);
        // What Send to {paper} can point at, ticked already for what changed since the last send.
        $pslots = []; foreach ($mine as $b_id => $_b) $pslots += $by_buy[(int)$b_id] ?? [];
        $upd_items = mkad_update_items($mine, $pslots);
        $upd_on    = array_map('strval', mkad_changed_since($upd_items, $sent['sent_at'])); ?>
    <section class="av-pane" id="paper-<?= $e($plat) ?>" data-paper="<?= $e($plat) ?>">
    <div class="av-paper">
      <h3><?= $e($label) ?></h3>
      <?php if ($has_ads): ?>
      <?php if ($sent['sent_at'] !== ''): ?><span class="av-sent">Sent <?= $e(mkad_when_mt($sent['sent_at'])) ?></span><?php endif; ?>
      <button type="button" class="av-btn soft js-send" data-for="send-<?= $e($plat) ?>" aria-expanded="false"><i class="ti ti-send"></i> Send to <?= $e($label) ?></button>
      <?php if ($key !== ''): ?><button type="button" class="av-btn soft js-copy" data-copy="<?= $e(rtrim((string)SITE_URL, '/') . '/ad_sheet.php?k=' . $key) ?>"><i class="ti ti-link"></i> Copy the paper's link</button><?php endif; ?>
      <form method="post" action="advertising.php?m=<?= $e($ym) ?>" target="_blank"><?= $hid ?><input type="hidden" name="ad_action" value="sheet"><input type="hidden" name="platform" value="<?= $e($plat) ?>">
        <button type="submit" class="av-btn soft"><i class="ti ti-external-link"></i> Sheet for the paper</button></form>
      <?php endif; ?>
    </div>
    <?php if ($has_ads): ?>
    <form method="post" action="advertising.php?m=<?= $e($ym) ?>" class="av-form av-send" id="send-<?= $e($plat) ?>" hidden><?= $hid ?><input type="hidden" name="ad_action" value="send"><input type="hidden" name="platform" value="<?= $e($plat) ?>">
      <div class="av-row">
        <label class="grow">To <input type="text" name="send_to" value="<?= $e($sent['send_to']) ?>" required autocomplete="off"></label>
        <span class="av-cc">Cc <?= $e(MKAD_SHEET_CC) ?></span>
      </div>
      <div class="av-upd">
        <span class="av-upd-h">This update</span>
        <?php foreach ($upd_items as $uk => $it): ?>
        <label><input type="checkbox" name="upd[]" value="<?= $e($uk) ?>"<?= in_array((string)$uk, $upd_on, true) ? ' checked' : '' ?>> <?= $e(mkad_update_label($it)) ?><?php
            ?> <span><?= $e($it['who']) ?></span><?php
            if ($it['state'] === 'past'): ?> <span>Ended</span><?php elseif ($it['state'] === 'none'): ?> <span>Art to come</span><?php endif; ?></label>
        <?php endforeach; ?>
      </div>
      <div class="av-row">
        <label class="grow">Note <input type="text" name="note" maxlength="500" autocomplete="off"></label>
        <button type="submit" class="av-btn av-send-go"><i class="ti ti-send"></i> Send</button>
      </div>
    </form>
    <?php endif; ?>
    <?php foreach ($mine as $bid => $buy):
        $rows = $by_buy[$bid] ?? [];
        $sum  = 0.0; foreach ($rows as $s) $sum += (float)($s['cost']['amount'] ?? 0); ?>
    <div class="av-box" id="buy-<?= (int)$bid ?>">
      <div class="av-head">
        <h4><?= $e($buy['name']) ?></h4>
        <span class="terms"><?= $e($buy_terms($buy)) ?></span>
        <?php if (empty($buy['is_active'])): ?><span class="av-off">Not buying</span><?php endif; ?>
        <?php if ($rows): ?><span class="tot"><?= $e(mkad_money($sum)) ?></span><?php endif; ?>
      </div>

      <?php foreach ($rows as $cid => $s):
          $c = $s['cost'];
          // What it has of the position: its days, or its share of the dollars.
          if (($own = mkad_ad_terms($s)) !== 'month') {
              $n = $c ? (float)$c['units'] : 0.0;
              $nd = rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
              $part = (($s['unit_weekday'] ?? '') !== '' && $s['unit_weekday'] !== null ? $day_names[(int)$s['unit_weekday']] . ' · ' : '')
                    . (!$c ? 'No days this month'
                       : (!$c['set'] ? mkad_money((float)$c['rate']) . ' per ' . $own
                                     : $nd . ' ' . $own . ($n == 1.0 ? '' : 's') . ' at ' . mkad_money((float)$c['rate'])));
          } else {
              // A share is shown only for a position bought as a number of impressions, which its ads divide.
              $sh = !empty($buy['impressions']) ? mkad_share($s, $rows, $buy['rate'] !== null ? (float)$buy['rate'] : null) : null;
              $part = $sh === null ? '' : round($sh * 100) . '% · ' . number_format((int)round($sh * (int)$buy['impressions'])) . ' impressions';
          }
          $running = array_filter($s['creatives'], fn($cr) => mkad_creative_runs_on($cr, $s, $ym === date('Y-m') ? $today : null));
          $slot_n = ['clicks' => 0, 'leads' => 0]; $slot_has = false;
          foreach ($stats[$cid] ?? [] as $n2) if ($n2) { $slot_has = true; $slot_n['clicks'] += $n2['clicks']; $slot_n['leads'] += $n2['leads']; } ?>
      <div class="av-slot" id="slot-<?= (int)$cid ?>">
        <div class="av-who">
          <a href="agent.php?id=<?= (int)$s['intake_id'] ?>&amp;tab=advertising#camp-<?= (int)$cid ?>"><?= $e($s['who']) ?></a>
          <?php if (trim((string)($s['name'] ?? '')) !== ''): ?><div class="av-adn"><?= $e($s['name']) ?></div><?php endif; /* the Ad name of its Edit form: the one name an ad has on this page (2026-12-04) */ ?>
          <?php if ($part !== ''): ?><div class="av-sub"><?= $e($part) ?></div><?php endif; ?>
          <?php if (trim((string)($s['row']['note'] ?? '')) !== ''): ?><div class="av-sub"><?= $e($s['row']['note']) ?></div><?php endif; ?>
          <?php // One ad shared among agents (2026-12-07): each has a row here with their own amount; the art is drawn once, on the ad that holds it.
                $with = array_filter($s['sharing'], fn($m) => $m['id'] !== (int)$cid);
                $is_follower = $s['lead_id'] > 0;
                if ($with): ?><div class="av-sub">Shared with <?= implode(', ', array_map(fn($m) => '<a href="#slot-' . (int)$m['id'] . '">' . $e($m['who']) . '</a>', $with)) ?></div><?php endif; ?>
        </div>
        <div>
          <?php if ($is_follower): ?><span class="av-none">The same ad as <a href="#slot-<?= (int)$s['lead_id'] ?>"><?= $e($s['sharing'][$s['lead_id']]['who'] ?? 'the ad it is shared with') ?></a>: one set of art and one link</span>
          <?php elseif (!$s['creatives']): ?><span class="av-none">No art yet</span><?php endif; ?>
          <?php foreach ($is_follower ? [] : $s['creatives'] as $cr):
              $w = mkad_creative_window($cr, $s);
              $whole = $w && $w[0] === max($first, (string)($s['start_date'] ?: $first)) && $w[1] === min($last, (string)($s['end_date'] ?: $last));
              $past = !$w || ($w[1] < min($last, (string)($s['end_date'] ?: $last)) && ($ym < date('Y-m') || $w[1] < $today));
              $n3 = $stats[$cid][(int)$cr['id']] ?? null; ?>
          <div class="av-cr<?= $past ? ' past' : '' ?>">
            <?php if ($w && !$whole): ?><span class="when"><?= $e(mkad_window_words($w)) ?></span><?php elseif (!$w): ?><span class="when">did not run</span><?php endif; ?>
            <div class="av-files">
              <?php foreach ($cr['assets'] as $a):
                  $fl = mkad_file_label($a); ?>
              <?php if (!empty($a['image_file'])): ?><a class="av-file" href="creative.php?asset=<?= (int)$a['id'] ?>" target="_blank" rel="noopener"><?= $e($fl) ?></a>
              <?php elseif (trim((string)($a['file_url'] ?? '')) !== ''): ?><a class="av-file" href="<?= $e($a['file_url']) ?>" target="_blank" rel="noopener"><?= $e($fl) ?></a>
              <?php else: ?><span class="av-file"><?= $e($fl) ?></span><?php endif; ?>
              <?php endforeach; ?>
              <?php if (!$cr['assets']): ?><span class="av-none">No files</span><?php endif; ?>
            </div>
            <?php // The link, by its UTM tags, and the clicks the website counted for those tags inside this art's days
                  // (Nikki, 2026-12-04: "tied to the target url with UTMs so I can see the content tag and determine
                  // clicks"). Art whose files carry different tags (a size as the campaign) has a row for each.
                  $by_tags = [];
                  foreach (mkad_creative_links($cr) as $u) $by_tags[mk_ad_link_key($u)] ??= $u;
                  foreach ($by_tags as $u):
                      $tt = mk_ad_link_tags($u);
                      $n4 = $w ? mk_ad_stats([$u], $w[0], $w[1]) : null; ?>
            <div class="av-link">
              <?php if ($tt['utm_source'] !== ''): ?><span class="av-tags" title="Source / medium / campaign / content"><?= $e(implode(' / ', array_filter([$tt['utm_source'], $tt['utm_medium'], $tt['utm_campaign']], 'strlen'))) ?><?php if ($tt['utm_content'] !== ''): ?> / <b><?= $e($tt['utm_content']) ?></b><?php endif; ?></span>
              <?php else: ?><span class="av-tags none">No UTM tags</span><?php endif; ?>
              <?php if ($n4): ?><span class="av-clicks"><?= $e(mk_ad_stats_text($n4)) ?></span><?php endif; ?>
              <button type="button" class="av-file av-copy js-copy" data-copy="<?= $e($u) ?>" title="<?= $e($u) ?>"><i class="ti ti-copy"></i> Copy link</button>
            </div>
            <?php endforeach; ?>
            <?php if (count($by_tags) > 1 && $n3): ?><div class="av-link"><span class="av-clicks"><?= $e(mk_ad_stats_text($n3)) ?> in all</span></div><?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
        <div class="av-cost">
          <?php if (!$c): ?><b>$0</b>
          <?php elseif (!$c['set']): ?><span class="av-chip amber"><?= ['week' => 'Weeks not set', 'day' => 'Days not set'][mkad_ad_terms($s)] ?? 'Amount not set' ?></span>
          <?php else: ?><b><?= $e(mkad_money((float)$c['amount'])) ?></b><?php endif; ?>
          <?php if ($c && ($pw = $pays_words($s)) !== ''): ?><div class="pays"><?= $e($pw) ?></div><?php endif; ?>
          <?php if ($c && ($s['who_type'] ?? '') !== 'corporate' && empty($c['paid_by'])): ?><div><span class="av-chip amber">Who pays not chosen</span></div><?php endif; ?>
          <?php if ($c && $c['split_off']): ?><div><span class="av-chip amber">The split does not add up</span></div><?php endif; ?>
          <?php if (!empty($invoiced[(int)$s['intake_id']])): ?><div><span class="av-chip grey">Invoiced</span></div><?php endif; ?>
          <?php if ($slot_has && count($s['creatives']) > 1): ?><div class="pays"><?= $e(mk_ad_stats_text($slot_n)) ?> in all</div><?php endif; ?>
        </div>
        <div class="av-tools">
          <details><summary class="av-btn soft">Edit</summary>
            <form method="post" action="advertising.php?m=<?= $e($ym) ?>" class="av-form">
              <?= $hid ?><input type="hidden" name="ad_action" value="slot_set"><input type="hidden" name="cid" value="<?= (int)$cid ?>"><input type="hidden" name="buy_id" value="<?= (int)$bid ?>">
              <?= $money_fields($buy, $s) ?>
              <div class="av-go"><button type="submit" class="av-btn">Save</button></div>
            </form>
          </details>
          <?php // Share: another agent takes part of this ad. They get a row of their own; this ad's amount comes down by theirs.
                $sh_own  = mkad_ad_terms($s);
                $sh_base = $sh_own === 'month' ? ($s['row']['amount'] ?? null) : ($s['unit_rate'] ?? null);
                $sh_has  = array_column($s['sharing'] ?: [['intake_id' => (int)$s['intake_id']]], 'intake_id');
                if ($sh_base !== null && (float)$sh_base > 0): ?>
          <details><summary class="av-btn soft">Share</summary>
            <form method="post" action="advertising.php?m=<?= $e($ym) ?>" class="av-form">
              <?= $hid ?><input type="hidden" name="ad_action" value="slot_share"><input type="hidden" name="cid" value="<?= (int)$cid ?>">
              <div class="av-row">
                <label class="grow">Share with
                  <select name="share_intake" required>
                    <option value="">Choose</option>
                    <?php foreach ($accounts as $aid => $a): if (in_array((int)$aid, $sh_has, true) || $a['type'] === 'corporate') continue; ?><option value="<?= (int)$aid ?>"><?= $e($a['name']) ?></option><?php endforeach; ?>
                  </select></label>
                <label>Their amount<?= $sh_own === 'month' ? '' : ' per ' . $sh_own ?> <input type="text" name="share_amount" class="num" inputmode="decimal" value="<?= $e(rtrim(rtrim(number_format(floor((float)$sh_base * 50) / 100, 2, '.', ''), '0'), '.')) ?>" autocomplete="off" required></label>
                <label>Who pays
                  <select name="share_paid_by">
                    <option value="broker"<?= ($s['paid_by'] ?? '') !== 'mont_haus' ? ' selected' : '' ?>>Agent</option>
                    <option value="mont_haus"<?= ($s['paid_by'] ?? '') === 'mont_haus' ? ' selected' : '' ?>>Mont Haus</option>
                  </select></label>
              </div>
              <p class="av-sub" style="margin:0 0 10px;"><?= $e($s['who']) ?> has <?= $e(mkad_money((float)$sh_base)) ?><?= $sh_own === 'month' ? '' : ' per ' . $sh_own ?> now and keeps the rest.</p>
              <div class="av-go"><button type="submit" class="av-btn">Share</button></div>
            </form>
          </details>
          <?php endif; ?>
          <?php if (!$is_follower): ?>
          <details><summary class="av-btn soft"><?= $running ? 'Replace art' : 'Add art' ?></summary>
            <form method="post" action="advertising.php?m=<?= $e($ym) ?>" enctype="multipart/form-data" class="av-form">
              <?= $hid ?><input type="hidden" name="ad_action" value="cr_add"><input type="hidden" name="cid" value="<?= (int)$cid ?>">
              <?php if ($running):
                  $from_default = ($today >= $first && $today <= $last) ? $today : $first; ?>
              <div class="av-row">
                <label>New art starts <input type="date" name="from" value="<?= $e($from_default) ?>" min="<?= $e($first) ?>" max="<?= $e($last) ?>"></label>
                <label class="tick"><input type="checkbox" name="replace" value="1" checked> Replaces the art running now</label>
              </div>
              <?php endif; ?>
              <?= $art_fields($buy, $running ? (string)(array_values($running)[0]['link'] ?? '') : '', who: (int)$s['intake_id'], tags: $running ? mkad_common_tags(array_values($running)[0]['assets'] ?? []) : [], ad: (string)$s['name']) /* the link of the art running now: new art most often keeps it */ ?>
              <div class="av-go"><button type="submit" class="av-btn"><?= $running ? 'Replace art' : 'Add art' ?></button></div>
            </form>
          </details>
          <?php foreach ($s['creatives'] as $cr): $crw = mkad_creative_window($cr, $s); $crn = $crw ? mkad_window_words($crw) : 'did not run'; /* several arts are told apart by their days */ ?>
          <details><summary class="av-btn soft">Edit art<?= count($s['creatives']) > 1 ? ': ' . $e($crn) : '' ?></summary>
            <form method="post" action="advertising.php?m=<?= $e($ym) ?>" enctype="multipart/form-data" class="av-form">
              <?= $hid ?><input type="hidden" name="ad_action" value="cr_set"><input type="hidden" name="cid" value="<?= (int)$cid ?>"><input type="hidden" name="crid" value="<?= (int)$cr['id'] ?>">
              <?= $art_fields($buy, (string)($cr['link'] ?? ''), who: (int)$s['intake_id'], tags: mkad_common_tags($cr['assets'] ?? []), ad: (string)$s['name'], assets: $cr['assets'] ?? []) ?>
              <div class="av-row">
                <label>From <input type="date" name="run_from" value="<?= $e($cr['run_from'] ?? '') ?>" min="<?= $e($first) ?>" max="<?= $e($last) ?>"></label>
                <label>To <input type="date" name="run_to" value="<?= $e($cr['run_to'] ?? '') ?>" min="<?= $e($first) ?>" max="<?= $e($last) ?>"></label>
              </div>
              <div class="av-go"><button type="submit" class="av-btn">Save</button>
                <button type="submit" class="av-btn danger" name="ad_action" value="cr_del" formnovalidate onclick="return confirm('Remove this art and its files from <?= $e(mkad_month_label($ym)) ?>?')">Remove this art</button></div>
            </form>
          </details>
          <?php endforeach; ?>
          <?php endif; // !$is_follower ?>
          <form method="post" action="advertising.php?m=<?= $e($ym) ?>" style="margin:0;" onsubmit="return confirm('Remove <?= $e(addslashes((string)$s['who'])) ?> from <?= $e(addslashes((string)$buy['name'])) ?> in <?= $e(mkad_month_label($ym)) ?><?= $with ? '? The ad and its art stay with ' . $e(addslashes(implode(' and ', array_column($with, 'who')))) . ', whose amount does not change.' : ', with its art?' ?><?= !empty($invoiced[(int)$s['intake_id']]) ? ' This month is already invoiced.' : '' ?>')">
            <?= $hid ?><input type="hidden" name="ad_action" value="slot_del"><input type="hidden" name="cid" value="<?= (int)$cid ?>">
            <button type="submit" class="av-btn danger">Remove</button></form>
        </div>
      </div>
      <?php endforeach; ?>

      <?php if (!empty($buy['is_active'])): ?>
      <details class="av-add"><summary class="av-btn soft"><i class="ti ti-plus"></i> Add</summary>
        <form method="post" action="advertising.php?m=<?= $e($ym) ?>" enctype="multipart/form-data" class="av-form">
          <?= $hid ?><input type="hidden" name="ad_action" value="slot_add"><input type="hidden" name="buy_id" value="<?= (int)$bid ?>">
          <?= $money_fields($buy, null, mkad_left($buy, $sum)) ?>
          <?= $art_fields($buy) ?>
          <div class="av-go"><button type="submit" class="av-btn">Add</button></div>
        </form>
      </details>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php // Links with this paper's source that got clicks this month and that no ad on the page uses (Nikki,
          // 2026-12-04, "Yes, add it"): an old ad's link the paper still runs, or tags typed one way here and
          // another at the paper. The paper's sources are its own word and the ones its ads' links carry.
          $psrc = [mk_ad_source((string)$plat) => true];
          foreach ($pslots as $_s) foreach ($_s['creatives'] as $_cr) foreach (mkad_creative_links($_cr) as $_u) {
              if (($_t = mk_ad_link_tags($_u)['utm_source']) !== '') $psrc[mb_strtolower($_t)] = true;
          }
          $pm = mkad_month_bounds($ym);
          $others = mk_ad_other_links(array_keys($page_links), array_keys($psrc), $pm[0], $pm[1]);
          if ($others): ?>
    <div class="av-box av-other">
      <div class="av-head"><h4>Other links with clicks</h4></div>
      <?php foreach ($others as $o): $tt = $o['tags']; ?>
      <div class="av-link">
        <span class="av-tags" title="Source / medium / campaign / content"><?= $e(implode(' / ', array_filter([$tt['utm_source'], $tt['utm_medium'], $tt['utm_campaign']], 'strlen'))) ?><?php if ($tt['utm_content'] !== ''): ?> / <b><?= $e($tt['utm_content']) ?></b><?php endif; ?></span>
        <span class="av-clicks grey"><?= $e(mk_ad_stats_text($o)) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    </section>
    <?php endforeach; ?>

    <script>
    (function () {
      // The paper tabs: one paper shown at a time. Which one: the paper holding the row the address points at
      // (#slot-N after a save), else the one last looked at in this browser tab, else the first.
      var tabs = [].slice.call(document.querySelectorAll('.av-tab')), panes = [].slice.call(document.querySelectorAll('.av-pane'));
      if (tabs.length < 2) return;
      document.querySelector('.av-tabs').classList.add('on');
      panes.forEach(function (p) { p.classList.add('tabbed'); });
      function show(paper) {
        panes.forEach(function (p) { p.hidden = p.getAttribute('data-paper') !== paper; });
        tabs.forEach(function (t) { var on = t.getAttribute('data-paper') === paper; t.classList.toggle('on', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
        try { sessionStorage.setItem('mhAdPaper', paper); } catch (e) {}
      }
      function ofHash() {
        var el = null;
        try { el = location.hash.length > 1 ? document.getElementById(decodeURIComponent(location.hash.slice(1))) : null; } catch (e) {}
        var pane = el && el.closest ? el.closest('.av-pane') : null;
        return pane ? pane.getAttribute('data-paper') : '';
      }
      var first = ofHash();
      if (!first) { try { first = sessionStorage.getItem('mhAdPaper') || ''; } catch (e) {} }
      if (!panes.some(function (p) { return p.getAttribute('data-paper') === first; })) first = tabs[0].getAttribute('data-paper');
      show(first);
      tabs.forEach(function (t) { t.addEventListener('click', function () { show(t.getAttribute('data-paper')); }); });
      window.addEventListener('hashchange', function () { var p = ofHash(); if (p) show(p); });
    })();
    </script>
    <script>
    (function () {
      // Who pays: the company's own account has no choice to make; Split shows the two amounts.
      function sync(form) {
        var who = form.querySelector('.js-who'), paid = form.querySelector('.js-paid');
        if (!who || !paid) return;
        var opt = who.options[who.selectedIndex];
        var corp = opt && opt.getAttribute('data-type') === 'corporate';
        form.querySelectorAll('.js-pays').forEach(function (x) { x.style.display = corp ? 'none' : ''; });
        form.querySelectorAll('.js-split').forEach(function (x) { x.style.display = (!corp && paid.value === 'split') ? '' : 'none'; });
        // Paid directly by agent: only while the agent has a share; hidden, it is also unticked.
        var has = !corp && (paid.value === 'broker' || paid.value === 'split');
        form.querySelectorAll('.js-direct').forEach(function (x) { x.style.display = has ? '' : 'none'; if (!has) x.querySelector('input').checked = false; });
      }
      document.querySelectorAll('form').forEach(function (f) {
        if (!f.querySelector('.js-who')) return;
        f.addEventListener('change', function () { sync(f); });
        sync(f);
      });
      // The file grid: a chosen file's name is printed beside its button; a file in a Size row needs its size (the
      // server refuses it otherwise); "+ Size" adds a row.
      document.addEventListener('change', function (ev) {
        var f = ev.target;
        if (!f || !f.matches || !f.matches('.av-pick input[type=file]')) return;
        var row = f.closest('tr'), out = row.querySelector('.js-picked'), size = row.querySelector('[name="more_size[]"]');
        if (out) out.textContent = f.files.length ? (f.getAttribute('data-says') || '') + f.files[0].name : '';
        if (size) size.required = f.files.length > 0;
      });
      document.addEventListener('click', function (ev) {
        var b = ev.target && ev.target.closest ? ev.target.closest('.js-more-size') : null;
        if (!b) return;
        var row = b.closest('tr'), n = row.cloneNode(true), all = row.parentNode.querySelectorAll('.js-sized');
        n.querySelector('.js-more-size').remove();
        var size = n.querySelector('[name="more_size[]"]');
        size.value = ''; size.required = false; n.querySelector('[name="more[]"]').value = ''; n.querySelector('.js-picked').textContent = '';
        all[all.length - 1].after(n);
        size.focus();
      });
      // Send to the paper: the button opens its form, with the box ready to type in.
      document.querySelectorAll('.js-send').forEach(function (b) {
        b.addEventListener('click', function () {
          var f = document.getElementById(b.getAttribute('data-for'));
          if (!f) return;
          f.hidden = !f.hidden;
          b.setAttribute('aria-expanded', f.hidden ? 'false' : 'true');
          if (!f.hidden) f.querySelector('[name=send_to]').focus();
        });
      });
      document.querySelectorAll('.av-send').forEach(function (f) {
        f.addEventListener('submit', function () { var g = f.querySelector('.av-send-go'); g.disabled = true; g.textContent = 'Sending'; });
      });
      // Copy the paper's link.
      document.querySelectorAll('.js-copy').forEach(function (b) {
        b.addEventListener('click', function () {
          var t = b.getAttribute('data-copy'), was = b.innerHTML;
          (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () {
            b.textContent = 'Copied'; setTimeout(function () { b.innerHTML = was; }, 1500);
          }, function () { window.prompt('Copy this link', t); });
        });
      });
      // A row linked to by #slot-N opens with its month's form shut, in view.
      if (location.hash && document.querySelector(location.hash)) document.querySelector(location.hash).scrollIntoView({ block: 'center' });
    })();
    </script>
    <?php /* The link builder (Nikki, 2026-12-03: "the UTM target URL builder ... as we have on the old version"):
             agent.php's Target URL Builder, one copy, put under the Link box of whichever form asks for it.
             Its boxes have no name, so nothing of it is posted: only "Use this" writes the Link box. */ ?>
    <template id="av-builder">
      <div class="av-builder">
        <h5>Target URL Builder</h5>
        <div class="av-row">
          <label class="narrow">Destination
            <select class="b-type"><option value="home">Homepage</option><option value="listing">Agent Listing</option><option value="custom">Any URL</option></select></label>
          <label class="b-listing-wrap">Listing <select class="b-listing"></select></label>
          <label class="b-custom-wrap">URL <input type="text" class="b-custom" placeholder="https://… or a monthaus.com page, e.g. our-agents" autocomplete="off" spellcheck="false"></label>
        </div>
        <div class="av-row">
          <label>UTM Source <input type="text" class="b-utm" data-k="utm_source" autocomplete="off" spellcheck="false"></label>
          <label>UTM Medium <input type="text" class="b-utm" data-k="utm_medium" autocomplete="off" spellcheck="false"></label>
          <label>UTM Campaign <input type="text" class="b-utm" data-k="utm_campaign" autocomplete="off" spellcheck="false"></label>
          <label>UTM Content <input type="text" class="b-utm" data-k="utm_content" autocomplete="off" spellcheck="false"></label>
        </div>
        <div class="av-row" style="align-items:center;">
          <div class="av-preview"></div>
          <button type="button" class="av-btn b-use">Use this</button>
          <button type="button" class="av-btn soft b-copy">Copy</button>
        </div>
      </div>
    </template>
    <script>
    (function () {
      var DATA = <?= json_encode(mkad_account_listings($conn), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{"list":[],"by":{}}' ?>;
      var HOME = 'https://monthaus.com/', TAGS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'];
      var tpl = document.getElementById('av-builder');
      function keyOf(p) { var k = p.split('=')[0]; try { return decodeURIComponent(k).toLowerCase(); } catch (e) { return k.toLowerCase(); } }
      function valOf(p) { var i = p.indexOf('='), v = i === -1 ? '' : p.slice(i + 1).replace(/\+/g, ' '); try { return decodeURIComponent(v); } catch (e) { return v; } }
      // A link in three parts: before the ?, the query's pieces, the #section.
      function parts(u) {
        var hash = '', query = '', hi = u.indexOf('#');
        if (hi !== -1) { hash = u.slice(hi); u = u.slice(0, hi); }
        var qi = u.indexOf('?');
        if (qi !== -1) { query = u.slice(qi + 1); u = u.slice(0, qi); }
        return { base: u, q: query.split('&').filter(function (p) { return p !== ''; }), hash: hash };
      }
      function open(btn) {
        var form = btn.closest('form'), row = btn.closest('.av-row'), link = form.querySelector('[name=cr_link]');
        var box = tpl.content.firstElementChild.cloneNode(true);
        row.parentNode.insertBefore(box, row.nextSibling);
        var type = box.querySelector('.b-type'), lsel = box.querySelector('.b-listing'), cust = box.querySelector('.b-custom');
        var lwrap = box.querySelector('.b-listing-wrap'), cwrap = box.querySelector('.b-custom-wrap'), prev = box.querySelector('.av-preview');
        var utm = {}; box.querySelectorAll('.b-utm').forEach(function (i) { utm[i.getAttribute('data-k')] = i; });
        var whoSel = form.querySelector('.js-who');
        function who() { return +btn.getAttribute('data-who') || (whoSel ? +whoSel.value : 0); }
        // The chosen account's listings; with none, "Agent Listing" cannot be picked.
        function fill() {
          var was = lsel.value, idx = DATA.by[who()] || [];
          lsel.innerHTML = '';
          idx.forEach(function (i) { var o = document.createElement('option'); o.value = DATA.list[i][1]; o.textContent = DATA.list[i][0]; lsel.appendChild(o); });
          if (was) lsel.value = was;
          if (lsel.selectedIndex === -1 && lsel.options.length) lsel.selectedIndex = 0;
          type.querySelector('[value=listing]').disabled = !idx.length;
          if (!idx.length && type.value === 'listing') type.value = 'home';
        }
        function show() {
          lwrap.style.display = type.value === 'listing' ? '' : 'none';
          cwrap.style.display = type.value === 'custom' ? '' : 'none';
        }
        // The tags typed here replace the same tags in the address; the rest of its query stays; the #section stays last.
        function build() {
          var base = HOME, v = cust.value.trim();
          if (type.value === 'listing' && lsel.value) base = lsel.value;
          else if (type.value === 'custom' && v) base = /^https?:\/\//i.test(v) ? v : HOME + v.replace(/^\/+/, '');
          var p = parts(base), set = TAGS.filter(function (k) { return utm[k].value.trim() !== ''; });
          var all = p.q.filter(function (x) { return set.indexOf(keyOf(x)) === -1; })
                       .concat(set.map(function (k) { return k + '=' + encodeURIComponent(utm[k].value.trim()); }));
          prev.textContent = p.base + (all.length ? '?' + all.join('&') : '') + p.hash;
        }
        // Start from the link in the box: its tags fill the boxes and the rest is the destination.
        fill();
        var start = link.value.trim(), had = {};
        if (start !== '') {
          if (!/^https?:\/\//i.test(start)) start = HOME + start.replace(/^(https?:\/\/)?(www\.)?monthaus\.com/i, '').replace(/^\/+/, '');
          var p = parts(start), rest = [];
          p.q.forEach(function (x) { var k = keyOf(x); if (TAGS.indexOf(k) !== -1) had[k] = valOf(x); else if (k !== 'mh_ad') rest.push(x); });
          var plain = p.base + (rest.length ? '?' + rest.join('&') : '') + p.hash;
          var mine = Array.prototype.filter.call(lsel.options, function (o) { return o.value === plain; })[0];
          if (mine) { type.value = 'listing'; lsel.value = plain; }
          else if (plain.replace(/\/+$/, '') === HOME.replace(/\/+$/, '')) type.value = 'home';
          else { type.value = 'custom'; cust.value = plain; }
        }
        var name = form.querySelector('input[name=name]') || { value: btn.getAttribute('data-name') || '' };   // the Ad name: the form's own box, else the ad's
        var dflt = { utm_source: btn.getAttribute('data-source') || '', utm_medium: 'web', utm_campaign: btn.getAttribute('data-campaign') || '',
                     utm_content: name ? name.value.replace(/[^A-Za-z0-9]+/g, '-').replace(/^-+|-+$/g, '') : '' };
        var onFiles = {}; try { onFiles = JSON.parse(btn.getAttribute('data-tags') || '{}') || {}; } catch (e) {}
        TAGS.forEach(function (k) { utm[k].value = had[k] !== undefined ? had[k] : (typeof onFiles[k] === 'string' ? onFiles[k] : dflt[k]); });
        show(); build();
        type.addEventListener('change', function () { show(); build(); });
        box.addEventListener('input', build);
        lsel.addEventListener('change', build);
        if (whoSel) whoSel.addEventListener('change', function () { fill(); show(); build(); });
        // Enter in one of these boxes must not send the whole form.
        box.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && ev.target.tagName === 'INPUT') ev.preventDefault(); });
        box.querySelector('.b-use').addEventListener('click', function () {
          var b = this; link.value = prev.textContent.trim();
          b.textContent = 'Added'; setTimeout(function () { b.textContent = 'Use this'; }, 1500);
        });
        box.querySelector('.b-copy').addEventListener('click', function () {
          var b = this, t = prev.textContent.trim();
          (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () {
            b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy'; }, 1500);
          }, function () { window.prompt('Copy this link', t); });
        });
        return box;
      }
      document.querySelectorAll('.js-build').forEach(function (btn) {
        var box = null;
        btn.addEventListener('click', function () {
          if (!box) box = open(btn); else box.style.display = box.style.display === 'none' ? '' : 'none';
          btn.textContent = box.style.display === 'none' ? 'Build with UTMs' : 'Hide builder';
        });
      });
    })();
    </script>
<?php admin_tool_footer();
