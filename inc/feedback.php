<?php
/**
 * inc/feedback.php: Listing Feedback on the agent portal (2026-12-17).
 *
 * An agent picks one of their listings and an event (a broker open, an open
 * house, a showing) and gets a feedback form with its own QR code. The
 * WEBSITE stores the form, shows it at monthaus.com/feedback/{code}, keeps
 * what visitors send in and emails each one to the agent (the site's
 * api/feedback.php, AGENT_SYNC_TOKEN; its docs/HANDOFF-listing-feedback.md).
 * This side is the form, the list of responses and the QR code: an ordinary
 * qr.monthaus.com code (qr_codes), named after the form (lfb_qr_code()), so
 * it is drawn, counted and listed like any other. No table of its own.
 *
 * OPEN TO EVERY AGENT since 2026-12-17 (Nikki: "Let's make it live on the
 * agent portals now"), the evening it was made; it was the super admin's
 * alone for its first hours. lfb_open() is still the one test, used by the
 * pages and the menu: closing it again is that function and nothing else.
 */
require_once __DIR__ . '/boards.php';
require_once __DIR__ . '/qr.php';

/** May the signed-in person see Listing Feedback? Everyone who is signed in, since 2026-12-17. */
function lfb_open(): bool {
    return true;
}

/** The gate of the pages: a plain 404 for anyone it is not open to. */
function lfb_gate(): void {
    if (lfb_open()) return;
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo "<!DOCTYPE HTML PUBLIC \"-//IETF//DTD HTML 2.0//EN\">\n<html><head>\n<title>404 Not Found</title>\n</head><body>\n<h1>Not Found</h1>\n<p>The requested URL was not found on this server.</p>\n</body></html>\n";
    exit;
}

/** The site's api/feedback.php ('' when the site's address is not set). */
function lfb_api_url(): string {
    if (defined('SITE_FEEDBACK_URL') && SITE_FEEDBACK_URL !== '') return SITE_FEEDBACK_URL;
    $u = mk_boards_url();
    return $u === '' ? '' : preg_replace('~/[^/]*$~', '/feedback.php', $u);
}

/**
 * Ask the site: a GET with $get, or a POST of $post as JSON. The decoded
 * answer, or ['error' => why]. The site's own refusals ("Enter the date.")
 * come back as its `error` and are shown as they are.
 */
function lfb_call(array $get = [], ?array $post = null, int $timeout = 20): array {
    $url = lfb_api_url();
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
        error_log('lfb_call: ' . ($err ?: "HTTP {$code}"));
        return ['error' => 'The website did not answer. Please try again in a minute.'];
    }
    if ($code !== 200 && !isset($d['error'])) $d['error'] = 'The website did not answer. Please try again in a minute.';
    return $d;
}

/**
 * The listings a form can be for: the account's live MLS listings, then its
 * pocket listings. [choice key => [title, city, market, listing_key, text]].
 * The key ("m:aspen:123" / "p:7") is what the form posts; it is only ever
 * read back out of this list, never trusted on its own.
 */
function lfb_listing_choices(mysqli $conn, array $ctx): array {
    $out = [];
    $case = function (string $a): string {
        $a = trim(preg_replace('/\s+/', ' ', $a) ?? '');
        return $a !== '' && $a === mb_strtoupper($a) ? mb_convert_case(mb_strtolower($a), MB_CASE_TITLE) : $a;   // an address a board sends in capitals
    };
    foreach (portal_listings($conn, $ctx) as $l) {
        $t = $case((string)$l['address']);
        if ($t === '') continue;
        $city = $case((string)$l['city']);
        $out['m:' . $l['market'] . ':' . $l['listing_key']] = ['title' => $t, 'city' => $city, 'market' => (string)$l['market'], 'listing_key' => (string)$l['listing_key'],
            'text' => $t . ($city !== '' ? ', ' . $city : '') . (!empty($l['is_rental']) ? ' (rental)' : '')];
    }
    foreach (portal_pocket_listings($conn, $ctx) as $p) {
        $t = $case((string)$p['address']);
        if ($t === '') continue;
        $city = $case((string)$p['city']);
        $out['p:' . (int)$p['id']] = ['title' => $t, 'city' => $city, 'market' => '', 'listing_key' => '',
            'text' => $t . ($city !== '' ? ', ' . $city : '') . ' (pocket)'];
    }
    return $out;
}

/** The QR code a form has: "fb" and the first six characters of its address on the site. Eight characters, so the triangle fits. */
function lfb_qr_code(string $form_code): string {
    return 'fb' . substr($form_code, 0, 6);
}

/**
 * The form's QR code row, made when it has none: owned by the agent's
 * account, pointed at the form's page, labelled "Feedback: {title}". A code
 * of that name that belongs to someone else or goes elsewhere is left alone
 * (null: the page then shows the link without a code). The label follows
 * the form's title; a code that was paused when its form was deleted stays so.
 */
function lfb_qr_ensure(mysqli $conn, array $ctx, array $form): ?array {
    if (!mk_table_exists($conn, 'qr_codes')) return null;
    $code = lfb_qr_code((string)$form['code']);
    if (qr_code_error($code) !== '' || qr_dest_error((string)$form['url']) !== '') return null;
    $acct  = (int)$ctx['acct']['id'];
    $uid   = (int)($ctx['user']['id'] ?? 0) ?: null;
    $label = mb_substr('Feedback: ' . (string)$form['title'], 0, 120);
    $find = function () use ($conn, $code): ?array {
        $st = $conn->prepare("SELECT * FROM qr_codes WHERE code = ?");
        $st->bind_param('s', $code); $st->execute();
        $r = $st->get_result()->fetch_assoc(); $st->close();
        return $r ?: null;
    };
    $row = $find();
    if (!$row) {
        $url = (string)$form['url'];
        $st = $conn->prepare("INSERT INTO qr_codes (code, intake_id, label, dest_type, dest_url, is_active, created_by) VALUES (?, ?, ?, 'url', ?, 1, ?)");
        $st->bind_param('sissi', $code, $acct, $label, $url, $uid);
        try { $st->execute(); } catch (Throwable $e) { error_log('lfb_qr_ensure: ' . $e->getMessage()); $st->close(); return null; }
        $id = (int)$conn->insert_id; $st->close();
        qr_log_change($conn, $id, 'created', null, $url, $uid);
        return $find();
    }
    if ((int)$row['intake_id'] !== $acct) return null;
    if ((string)$row['label'] !== $label && str_starts_with((string)$row['label'], 'Feedback: ')) {
        $id = (int)$row['id'];
        $st = $conn->prepare("UPDATE qr_codes SET label = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?");
        $st->bind_param('si', $label, $id); $st->execute(); $st->close();
        qr_log_change($conn, $id, 'label', (string)$row['label'], $label, $uid);
        $row['label'] = $label;
    }
    return $row;
}

/** A deleted form's code is paused (scans go to the fallback); it is never deleted, it may be in print. */
function lfb_qr_pause(mysqli $conn, array $ctx, string $form_code): void {
    if (!mk_table_exists($conn, 'qr_codes')) return;
    $code = lfb_qr_code($form_code); $acct = (int)$ctx['acct']['id'];
    $st = $conn->prepare("SELECT id FROM qr_codes WHERE code = ? AND intake_id = ? AND is_active = 1");
    $st->bind_param('si', $code, $acct); $st->execute();
    $id = (int)($st->get_result()->fetch_row()[0] ?? 0); $st->close();
    if ($id <= 0) return;
    $conn->query("UPDATE qr_codes SET is_active = 0, updated_at = UTC_TIMESTAMP() WHERE id = {$id}");
    qr_log_change($conn, $id, 'paused', null, 'its feedback form was deleted', (int)($ctx['user']['id'] ?? 0) ?: null);
}

/** A UTC time as the agent reads it: "Dec 18, 4:12 PM" (Mountain). */
function lfb_at(?string $utc): string {
    if (!$utc) return '';
    try { $d = new DateTime($utc, new DateTimeZone('UTC')); } catch (Throwable $e) { return ''; }
    $d->setTimezone(new DateTimeZone('America/Denver'));
    return $d->format($d->format('Y') === date('Y') ? 'M j, g:i A' : 'M j, Y, g:i A');
}
