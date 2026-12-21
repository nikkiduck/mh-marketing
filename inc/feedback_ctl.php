<?php
/**
 * inc/feedback_ctl.php: what both Listing Feedback pages do before they draw
 * (2026-12-17): the agent's portal page (portal/feedback.php) and the admin
 * page (template_feedback.php, for the agent chosen in its picker). Handles
 * the POST (save | status) and loads the agent's forms from the website.
 * inc/feedback_body.php then draws them. The page sets, before including:
 *   $ctx        portal_context() of the agent the forms belong to
 *   $lfb_self   this page's address (the forms post to it; a POST redirects to it)
 *   $lfb_edit   fn(int id): the address that opens a form for editing
 *   $lfb_sign   fn(int id): the address of a form's printed sign
 *   $lfb_admin  true on the admin page (optional)
 *   $lfb_photos the address that lists a listing's photos (portal/social_photos.php for this agent)
 */
$slug = (string)($ctx['acct']['slug'] ?? '');
$team = ($ctx['acct']['entity_type'] ?? '') === 'team';
$self = $lfb_self;
$choices = ($slug !== '' && !$team) ? lfb_listing_choices($conn, $ctx) : [];

// ── POST ────────────────────────────────────────────────────────────────────
$form = null;      // a refused save: the form comes back as typed
$form_err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $by = strtolower((string)($ctx['user']['email'] ?? ''));
    if (!portal_csrf_ok()) {
        $_SESSION['pt_lfb_flash'] = ['err', 'That page had been open too long. Please try again.'];
    } elseif ($ctx['preview'] && !is_super_admin() && empty($lfb_admin)) {   // an admin looking at an agent's portal; on the admin page ($lfb_admin) admins make forms for agents
        $_SESSION['pt_lfb_flash'] = ['err', 'This is a preview: their forms are theirs to change.'];
    } elseif ($slug === '' || $team) {
        $_SESSION['pt_lfb_flash'] = ['err', 'A feedback form belongs to one agent.'];
    } elseif ($action === 'save') {
        $id   = (int)($_POST['id'] ?? 0);
        $pick = (string)($_POST['listing'] ?? '');
        $f = [
            'id' => $id, 'listing' => $pick,
            'kind'  => (string)($_POST['kind'] ?? ''),
            'title' => trim((string)($_POST['title'] ?? '')),
            'city'  => '', 'market' => '', 'listing_key' => '',
            'date'  => trim((string)($_POST['date'] ?? '')),
            'from'  => trim((string)($_POST['from'] ?? '')),
            'to'    => trim((string)($_POST['to'] ?? '')),
            'photo' => trim((string)($_POST['photo'] ?? '')),   // one of the listing's photos, checked by the website
        ];
        if (isset($choices[$pick])) {
            $c = $choices[$pick];
            if ($f['title'] === '') $f['title'] = $c['title'];
            $f['city'] = $c['city']; $f['market'] = $c['market']; $f['listing_key'] = $c['listing_key'];
        } elseif ($id > 0 && $pick === 'keep') {
            // The listing the form already has (it may have closed since and left the list)
            $cur = lfb_call(['agent' => $slug]);
            foreach ((array)($cur['forms'] ?? []) as $x) if ((int)$x['id'] === $id) {
                $f['city'] = (string)$x['city']; $f['market'] = (string)$x['market']; $f['listing_key'] = (string)$x['listing_key'];
                if ($f['title'] === '') $f['title'] = (string)$x['title'];
            }
        } else {
            $f['title'] = '';   // no listing chosen: the website answers "Choose the listing."
        }
        $r = lfb_call([], ['action' => 'save', 'agent' => $slug, 'id' => $id, 'kind' => $f['kind'], 'title' => $f['title'], 'city' => $f['city'],
                           'market' => $f['market'], 'listing_key' => $f['listing_key'], 'date' => $f['date'], 'from' => $f['from'], 'to' => $f['to'], 'photo' => $f['photo'], 'by' => $by]);
        if (isset($r['error'])) {
            $form = $f;
            $form_err = (string)$r['error'];
        } else {
            lfb_qr_ensure($conn, $ctx, ['code' => (string)$r['code'], 'url' => (string)$r['url'], 'title' => $f['title']]);
            $_SESSION['pt_lfb_flash'] = ['ok', $id ? 'Saved.' : 'Saved. Its QR code is ready.'];
            $_SESSION['pt_lfb_open'] = (int)($r['id'] ?? 0);   // the page comes back with this form open
        }
    } elseif ($action === 'status') {
        $to = (string)($_POST['status'] ?? '');
        $r = lfb_call([], ['action' => 'status', 'agent' => $slug, 'id' => (int)($_POST['id'] ?? 0), 'status' => $to]);
        if (!isset($r['error']) && $to === 'deleted' && preg_match('~/([a-z0-9]{12})$~', (string)($r['url'] ?? ''), $m)) lfb_qr_pause($conn, $ctx, $m[1]);
        if (!isset($r['error']) && $to !== 'deleted') $_SESSION['pt_lfb_open'] = (int)($r['id'] ?? 0);
        $_SESSION['pt_lfb_flash'] = isset($r['error']) ? ['err', (string)$r['error']]
            : ['ok', ['active' => 'It is open again.', 'closed' => 'Closed. Its page says the form is closed.', 'deleted' => 'Deleted.'][$to] ?? 'Done.'];
    }
    if ($form === null) { header('Location: ' . $self); exit; }
}

// ── What the page shows ─────────────────────────────────────────────────────
$flash = $_SESSION['pt_lfb_flash'] ?? null;
unset($_SESSION['pt_lfb_flash']);

$forms = []; $load_err = ''; $kinds = ['broker_open' => 'Broker Open', 'open_house' => 'Open House', 'showing' => 'Showing'];
if ($slug !== '' && !$team) {
    $r = lfb_call(['agent' => $slug]);
    if (isset($r['error'])) $load_err = $r['error'] === 'agent not found' ? 'This agent is not on the website yet, so there is no page to put a form on.' : (string)$r['error'];
    else { $forms = (array)($r['forms'] ?? []); if (!empty($r['kinds'])) $kinds = (array)$r['kinds']; }
}
// The form shown under Existing Forms: the one just saved, opened or closed, or ?form=<id>; none until one is chosen.
$lfb_open_id = (int)($_SESSION['pt_lfb_open'] ?? ($_GET['form'] ?? 0));
unset($_SESSION['pt_lfb_open']);
$edit_id = (int)($_GET['edit'] ?? 0);
if ($form === null) {
    $form = ['id' => 0, 'listing' => isset($choices[(string)($_GET['listing'] ?? '')]) ? (string)$_GET['listing'] : '',   // opened for this listing (Listing Kit, 2026-12-20)
             'kind' => 'broker_open', 'title' => '', 'date' => '', 'from' => '', 'to' => '', 'photo' => ''];
    if ($form['listing'] !== '') $form['title'] = $choices[$form['listing']]['title'];
    foreach ($forms as $x) if ((int)$x['id'] === $edit_id) {
        $k = 'm:' . $x['market'] . ':' . $x['listing_key'];
        $form = ['id' => $edit_id, 'listing' => isset($choices[$k]) ? $k : 'keep', 'kind' => (string)$x['kind'], 'title' => (string)$x['title'],
                 'date' => (string)($x['date'] ?? ''), 'from' => (string)($x['from'] ?? ''), 'to' => (string)($x['to'] ?? ''), 'photo' => (string)($x['photo'] ?? ''),
                 'lk' => $x['market'] !== '' ? $x['market'] . '|' . $x['listing_key'] : ''];
    }
}
$csrf = '<input type="hidden" name="csrf_token" value="' . ph($_SESSION['csrf_token']) . '">';

