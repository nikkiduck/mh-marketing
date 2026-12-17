<?php
/**
 * portal/feedback_sign.php?id=N: the printed sign of a Listing Feedback form
 * (2026-12-17): a Letter page of two half sheets, cut apart, each with the
 * event, the property, the QR code and the agent. Drawn in the browser with
 * the same QR drawing as every other code (assets/js/mh-qr.js); Print is the
 * browser's own. The agent's own forms only (inc/feedback.php, lfb_gate()).
 */
require_once __DIR__ . '/../inc/portal.php';
require_once __DIR__ . '/../inc/feedback.php';

$ctx = portal_context($conn);
lfb_gate();

$slug = (string)($ctx['acct']['slug'] ?? '');
$id   = (int)($_GET['id'] ?? 0);
$r    = $slug !== '' ? lfb_call(['agent' => $slug]) : ['error' => 'no agent'];
$form = null;
foreach ((array)($r['forms'] ?? []) as $x) if ((int)$x['id'] === $id) $form = $x;
$qr = $form ? lfb_qr_ensure($conn, $ctx, $form) : null;
if (!$form || !$qr) { http_response_code(404); portal_stop('Sign not found', 'That form was not found among yours.'); }

$qurl  = qr_public_url((string)$qr['code']);
$agent = (array)($r['agent'] ?? []);
$foot  = implode(' · ', array_filter([(string)($agent['name'] ?? ''), 'Mont Haus International Realty', (string)($agent['phone'] ?? ''), (string)($agent['email'] ?? '')]));
$eyebrow = $form['kind_label'] . ($form['when'] !== '' ? ' · ' . $form['when'] : '');

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= ph($form['title']) ?> · Feedback sign</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500&family=Public+Sans:wght@400;500;600&display=swap" rel="stylesheet">
<style>
  @page { size: letter portrait; margin: 0; }
  * { box-sizing: border-box; }
  body { margin: 0; background: #e9ecf0; color: #1f242c; font-family: "Public Sans", system-ui, sans-serif; }
  .bar { display: flex; gap: 12px; justify-content: center; padding: 18px; }
  .bar button, .bar a { font: 500 16px "Public Sans", system-ui, sans-serif; padding: 12px 22px; border-radius: 10px; border: 0; cursor: pointer; text-decoration: none; }
  .bar button { background: #4a5566; color: #fff; }
  .bar a { background: #fff; color: #1f242c; border: 1px solid #d5dae1; }
  .sheet { width: 8.5in; height: 11in; margin: 0 auto 30px; background: #fff; display: grid; grid-template-rows: 1fr 1fr; }
  .half { position: relative; padding: 0.55in 0.65in 0.4in; display: flex; flex-direction: column; overflow: hidden; }
  .half + .half { border-top: 1px dashed #9aa2ad; }
  .cut { position: absolute; top: -9px; left: 0.2in; font-size: 9px; color: #6b7280; background: #fff; padding: 0 4px; }
  .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; padding-bottom: 12px; border-bottom: 1.5px solid #8a8272; }
  .eyebrow { font-size: 10.5px; letter-spacing: .12em; text-transform: uppercase; color: #5a6b55; margin: 0 0 6px; }
  h1 { font-family: "Cormorant Garamond", Georgia, serif; font-weight: 400; font-size: 31px; line-height: 1.12; margin: 0; overflow-wrap: anywhere; }
  .head img { height: 0.72in; width: auto; flex: none; }
  .mid { flex: 1; display: flex; align-items: center; justify-content: center; gap: 0.6in; }
  .qr { width: 2.35in; height: 2.35in; flex: none; }
  .qr svg { width: 100%; height: 100%; display: block; }
  .scan { max-width: 3.1in; }
  .scan b { display: block; font-family: "Cormorant Garamond", Georgia, serif; font-weight: 500; font-size: 34px; line-height: 1.1; }
  .scan span { display: block; margin-top: 12px; font-size: 14px; line-height: 1.5; color: #434b57; }
  .foot { text-align: center; font-size: 10.5px; color: #6b6558; margin: 0; }
  @media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0; } }
</style>
</head>
<body>
<div class="bar">
  <button type="button" onclick="window.print()">Print</button>
  <a href="<?= ph(($_GET['back'] ?? '') === 'admin' ? '/template_feedback.php?agent=' . (int)$ctx['acct']['id'] : portal_url($ctx, '/portal/feedback.php')) ?>">Back</a>
</div>
<div class="sheet">
  <?php for ($i = 0; $i < 2; $i++): ?>
  <section class="half">
    <?php if ($i): ?><span class="cut">cut</span><?php endif; ?>
    <div class="head">
      <div>
        <p class="eyebrow"><?= ph($eyebrow) ?></p>
        <h1><?= ph($form['title']) ?> · Feedback</h1>
      </div>
      <img src="/assets/images/MH_vert-stack_black.svg" alt="Mont Haus International Realty">
    </div>
    <div class="mid">
      <div class="qr" data-qr="<?= ph($qurl) ?>"></div>
      <div class="scan">
        <b>Scan to share your feedback</b>
        <span>Two minutes, and honest is best.<?= empty($form['public']) ? ' It helps me and my sellers.' : '' ?></span>
      </div>
    </div>
    <p class="foot">Thank you! <?= ph($foot) ?></p>
  </section>
  <?php endfor; ?>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js"></script>
<script src="/assets/js/mh-qr.js?v=<?= (int)@filemtime(__DIR__ . '/../assets/js/mh-qr.js') ?>"></script>
<script>
  if (window.qrcode && window.MHQR) document.querySelectorAll('[data-qr]').forEach(function (el) {
    var t = el.dataset.qr; el.innerHTML = MHQR.svg(t, MHQR.canMark(t) ? 'triangle' : '');
  });
  else document.querySelectorAll('[data-qr]').forEach(function (el) { el.textContent = 'The QR code could not be drawn. Reload the page.'; });
</script>
</body>
</html>
