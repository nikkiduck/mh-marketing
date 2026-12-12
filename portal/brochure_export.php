<?php
/**
 * portal/brochure_export.php — the multi-page brochure as a PDF download.
 * POST (the builder form, with csrf_token) → application/pdf attachment,
 * printed by headless Chromium from the same HTML the preview shows. A copy
 * is kept beside the other exports. See inc/brochure.php.
 */
require_once __DIR__ . '/../inc/brochure.php';

$ctx = portal_context($conn);
social_gate();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !portal_csrf_ok()) {
    portal_stop('Please try again', 'That page had been open too long. Go back, reload it, and download again.');
}
$b = brochure_from_request($conn, $ctx, $_POST);
if (is_string($b)) portal_stop('Nothing to download yet', ph($b));

$pdf = flyer_export_pdf(brochure_render($b, null, true));
if ($pdf === null) {
    portal_stop('The brochure could not be made', 'Something went wrong making the PDF. Please try again in a minute; if it keeps happening, email '
        . PORTAL_MARKETING_EMAIL . ' and we will sort it out.');
}
$name = brochure_filename($b);
social_keep_copy($ctx, $name, $pdf);

header('Content-Type: application/pdf');
header('Content-Length: ' . strlen($pdf));
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
echo $pdf;
