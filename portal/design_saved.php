<?php
/**
 * portal/design_saved.php — an agent's saved designs (Nikki, 2026-12-03:
 * "save a design for later and the ability to duplicate"). See
 * inc/designs.php. POST only, with the CSRF token:
 *
 *   design_tool=listing|general|market + the builder's form [+ design_id]
 *     [+ design_name] [+ design_thumb]   → saved (a new one, or over the one
 *     named); JSON {id, name}. The builder's Save for later button.
 *   copy=<id>     → a second copy; the browser goes to the builder with it open
 *   rename=<id> + name=<text>   → back to the list it is on (Social or Print Templates)
 *   delete=<id>   → back to the list it is on
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/plan.php';
require_once __DIR__ . '/../inc/designs.php';

$ctx = portal_context($conn);
social_gate();
if (!plan_portal_allowed($ctx)) { http_response_code(404); exit; }
session_write_close();
$json = function (array $a, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
// Back to the list the design is on: Social Templates or Print Templates (Nikki, 2026-12-20).
$ds_named = (string)($_POST['delete'] ?? $_POST['rename'] ?? $_POST['copy'] ?? '');
$ds_was = $ds_named !== '' ? design_read($ctx, $ds_named) : null;
$list = $ds_was ? design_list_url($ctx, $ds_was['tool']) : portal_url($ctx, '/portal/templates.php');
if (($_POST['back'] ?? '') === 'admin' && is_elevated_admin()) $list = '/digital_print.php#dpSaved';   // the admins' own list (digital_print.php)
$is_save = isset($_POST['design_tool']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !portal_csrf_ok()) {
    if ($is_save) $json(['error' => 'That page had been open too long. Reload it and try again.'], 400);
    header('Location: ' . $list); exit;
}
if (isset($_POST['delete'])) { design_delete($ctx, (string)$_POST['delete']); header('Location: ' . $list); exit; }
if (isset($_POST['rename'])) { design_rename($ctx, (string)$_POST['rename'], (string)($_POST['name'] ?? '')); header('Location: ' . $list); exit; }
if (isset($_POST['copy'])) {
    $id = design_copy($ctx, (string)$_POST['copy']);
    $d = $id !== null ? design_read($ctx, $id) : null;
    header('Location: ' . ($d ? design_href($ctx, $d) : $list)); exit;
}
if (!$is_save) { header('Location: ' . $list); exit; }

$tool = (string)$_POST['design_tool'];
$thumb = (string)($_POST['design_thumb'] ?? '');
if (!preg_match('~^(https://|/)[^\s"<>]{1,600}$~', $thumb)) $thumb = '';
$id = design_write($ctx, (string)($_POST['design_id'] ?? ''), $tool, (string)($_POST['design_name'] ?? ''),
                   design_form_from_post($_POST), (string)($_POST['caption'] ?? ''), $thumb);
$d = $id !== null ? design_read($ctx, $id) : null;
if (!$d) $json(['error' => 'That could not be saved. Please try again.'], 500);
$json(['id' => $d['id'], 'name' => $d['name']]);
