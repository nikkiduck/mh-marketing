<?php
/**
 * inc/client_hotsheets_ctl.php: what a Client Hot Sheets page does before it
 * draws anything: the POSTs (save, status, recipients, send) and the data
 * the page shows. Shared by the agent's portal page
 * (portal/client_hotsheets.php) and the admin page (template_hotsheets.php),
 * which set, before requiring it:
 *   $ctx        the portal context of the agent the sheets belong to
 *   $chs_self   the page's own address
 *   $chs_edit   fn(int $id): the address that opens a sheet in the form
 * A POST that worked redirects to $chs_self and stops.
 */
$slug = (string)($ctx['acct']['slug'] ?? '');
$team = ($ctx['acct']['entity_type'] ?? '') === 'team';
$self = $chs_self;

// ── POST ────────────────────────────────────────────────────────────────────
$form = null;      // a refused save: the form comes back as typed
$form_err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $by = strtolower((string)($ctx['user']['email'] ?? ''));
    if (!portal_csrf_ok()) {
        $_SESSION['pt_chs_flash'] = ['err', 'That page had been open too long. Please try again.'];
    } elseif ($ctx['preview'] && !is_super_admin()) {
        $_SESSION['pt_chs_flash'] = ['err', 'This is a preview: their Hot Sheets are theirs to change.'];
    } elseif ($slug === '' || $team) {
        $_SESSION['pt_chs_flash'] = ['err', 'A Hot Sheet belongs to one agent.'];
    } elseif ($action === 'save') {
        $f = chs_read_form($_POST);
        $fc = chs_call(['facets' => 1], null, 12);
        if (!isset($fc['error'])) $f['query'] = chs_narrow_towns($f['query'], chs_tree($fc, mk_areas()));
        $id = (int)($_POST['id'] ?? 0);
        $r = chs_call([], ['action' => 'save', 'agent' => $slug, 'id' => $id, 'name' => $f['name'], 'mode' => $f['mode'], 'query' => $f['query'], 'by' => $by]);
        if (isset($r['error'])) {
            $form = $f + ['id' => $id];
            $form_err = (string)$r['error'];
        } else {
            $_SESSION['pt_chs_flash'] = ['ok', $id ? 'Saved.' : 'Saved. Its link is ready to share.'];
        }
    } elseif ($action === 'status') {
        $to = (string)($_POST['status'] ?? '');
        $r = chs_call([], ['action' => 'status', 'agent' => $slug, 'id' => (int)($_POST['id'] ?? 0), 'status' => $to]);
        $_SESSION['pt_chs_flash'] = isset($r['error']) ? ['err', (string)$r['error']]
            : ['ok', ['active' => 'It is on again.', 'paused' => 'Paused. Its page says it is no longer active.', 'deleted' => 'Deleted.'][$to] ?? 'Done.'];
    } elseif ($action === 'recipient_add') {
        $id = (int)($_POST['id'] ?? 0);
        if (empty($_POST['asked'])) {
            $_SESSION['pt_chs_flash'] = ['err', 'Tick the box to confirm they asked to receive this.'];
        } else {
            $r = chs_call([], ['action' => 'recipient_add', 'agent' => $slug, 'id' => $id, 'email' => trim((string)($_POST['email'] ?? '')), 'name' => trim((string)($_POST['rname'] ?? '')), 'by' => $by], 30);
            $_SESSION['pt_chs_flash'] = isset($r['error']) ? ['err', (string)$r['error']] : ['ok', 'Added.' . (!empty($r['in_fub']) ? ' They are in your Follow Up Boss.' : '')];
        }
    } elseif ($action === 'recipient_me') {
        // The "Me" tick: the agent gets their own Hot Sheet. The website uses the agent's own address.
        $on = !empty($_POST['on']);
        $r = chs_call([], ['action' => $on ? 'recipient_add' : 'recipient_remove', 'agent' => $slug, 'id' => (int)($_POST['id'] ?? 0), 'me' => true, 'by' => $by], 30);
        $_SESSION['pt_chs_flash'] = isset($r['error']) ? ['err', (string)$r['error']] : ['ok', $on ? 'Added.' : 'Taken off.'];
    } elseif ($action === 'recipient_remove') {
        $r = chs_call([], ['action' => 'recipient_remove', 'agent' => $slug, 'id' => (int)($_POST['id'] ?? 0), 'recipient' => (int)($_POST['recipient'] ?? 0)]);
        $_SESSION['pt_chs_flash'] = isset($r['error']) ? ['err', (string)$r['error']] : ['ok', 'Taken off.'];
    } elseif ($action === 'schedule') {
        // How often the sheet sends itself: the website's sender reads it at 8:00 Mountain
        $r = chs_call([], ['action' => 'schedule', 'agent' => $slug, 'id' => (int)($_POST['id'] ?? 0), 'frequency' => (string)($_POST['frequency'] ?? ''), 'send_day' => (int)($_POST['send_day'] ?? 1)]);
        $_SESSION['pt_chs_flash'] = isset($r['error']) ? ['err', (string)$r['error']] : ['ok', 'Saved.'];
    } elseif ($action === 'send') {
        $r = chs_call([], ['action' => 'send', 'agent' => $slug, 'id' => (int)($_POST['id'] ?? 0)], 90);
        if (isset($r['error'])) $_SESSION['pt_chs_flash'] = ['err', (string)$r['error']];
        else {
            $n = (int)($r['sent'] ?? 0); $bad = (array)($r['failed'] ?? []);
            $msg = 'Sent to ' . $n . ($n === 1 ? ' person.' : ' people.');
            foreach ($bad as $b) $msg .= ' Not sent to ' . (string)($b['email'] ?? '') . ': ' . (string)($b['why'] ?? '');
            $_SESSION['pt_chs_flash'] = [$n || !$bad ? 'ok' : 'err', $msg];
        }
    } elseif ($action === 'send_test') {
        $r = chs_call([], ['action' => 'send_test', 'agent' => $slug, 'id' => (int)($_POST['id'] ?? 0), 'to' => $by], 40);
        $_SESSION['pt_chs_flash'] = isset($r['error']) ? ['err', (string)$r['error']] : ['ok', 'A test is on its way to ' . $by . '.'];
    }
    // The sheet worked on stays open in the list when the page comes back
    if ($action !== 'save' && ($_POST['status'] ?? '') !== 'deleted') $_SESSION['pt_chs_open'] = (int)($_POST['id'] ?? 0);
    if ($form === null) { header('Location: ' . $self); exit; }
}

// ── What the page shows ─────────────────────────────────────────────────────
$flash = $_SESSION['pt_chs_flash'] ?? null;
unset($_SESSION['pt_chs_flash']);

$chs_open_id = (int)($_SESSION['pt_chs_open'] ?? 0);   // the one sheet shown open in the list
unset($_SESSION['pt_chs_open']);

$sheets = []; $load_err = ''; $email_ready = false; $max_rcpt = 10; $my_email = '';
if ($slug !== '' && !$team) {
    $r = chs_call(['agent' => $slug]);
    if (isset($r['error'])) $load_err = $r['error'] === 'agent not found' ? 'This agent is not on the website yet, so there is no page to put a Hot Sheet on.' : (string)$r['error'];
    else { $sheets = (array)($r['sheets'] ?? []); $email_ready = !empty($r['email_ready']); $my_email = strtolower(trim((string)($r['agent']['email'] ?? ''))); $max_rcpt = (int)($r['max_recipients'] ?? 10); }
}
$facets = chs_call(['facets' => 1], null, 12);
if (isset($facets['error'])) $facets = ['kinds' => [], 'statuses' => [], 'areas' => []];

$edit_id = (int)($_GET['edit'] ?? 0);
if ($form === null) {
    $form = ['id' => 0, 'name' => '', 'mode' => 'sale', 'query' => []];
    foreach ($sheets as $s) if ((int)$s['id'] === $edit_id) $form = ['id' => $edit_id, 'name' => (string)$s['name'], 'mode' => (string)$s['mode'], 'query' => (array)$s['query']];
}
$q    = $form['query'];
$has  = fn(string $k, string $v): bool => in_array($v, array_map('strval', (array)($q[$k] ?? [])), true);
$numv = fn(string $k): string => isset($q[$k]) ? ((float)$q[$k] >= 1000 ? number_format((float)$q[$k]) : rtrim(rtrim(number_format((float)$q[$k], 1), '0'), '.')) : '';
$open = fn(array $values, string $k): bool => (bool)array_intersect($values, array_map('strval', (array)($q[$k] ?? [])));
