<?php
/**
 * portal/logos.php — Logo Downloads (Nikki, 2026-12-19): the full logo, the
 * M mark, the triangle mark and the small triangles, in black and in white,
 * as a transparent PNG (web) and an EPS (print). Clicking a picture downloads
 * a ZIP of the two. The files are Nikki's own, from her Final Logos folder,
 * kept in brand-guidelines/assets/logos/downloads/ under the names below.
 * Only the files in $logos are ever served: the request picks a key and a
 * kind, never a path. A version with no EPS in the folder shows PNG alone
 * (and its picture downloads the PNG) until the EPS is added.
 */
require_once __DIR__ . '/../inc/portal.php';

$ctx = portal_context($conn);
$dir = __DIR__ . '/../brand-guidelines/assets/logos/downloads/';
$web = '/brand-guidelines/assets/logos/downloads/';

// key => [label, color, file name without extension]
$logos = [
    'full-black'      => ['Full logo',       'Black', 'monthaus_full-logo_black'],
    'full-white'      => ['Full logo',       'White', 'monthaus_full-logo_white'],
    'm-black'         => ['M mark',          'Black', 'M-mark_black'],
    'm-white'         => ['M mark',          'White', 'M-mark_white'],
    'triangle-black'  => ['Triangle mark',   'Black', 'triangle_mark-black'],
    'triangle-white'  => ['Triangle mark',   'White', 'triangle_mark-white'],
    'triangles-black' => ['Small triangles', 'Black', 'triangle_group_black'],
    'triangles-white' => ['Small triangles', 'White', 'triangle_group_white'],
];

$get = (string)($_GET['get'] ?? '');
if ($get !== '') {
    $kind = (string)($_GET['as'] ?? '');
    $base = isset($logos[$get]) ? $logos[$get][2] : '';
    $png  = $dir . $base . '.png';
    $eps  = $dir . $base . '.eps';
    $send = function (string $path, string $name, string $type): void {
        header('Content-Type: ' . $type);
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($path));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($path);
    };
    if ($base !== '' && $kind === 'png' && is_file($png)) {
        $send($png, $base . '.png', 'image/png');
    } elseif ($base !== '' && $kind === 'eps' && is_file($eps)) {
        $send($eps, $base . '.eps', 'application/postscript');
    } elseif ($base !== '' && $kind === 'zip' && is_file($png) && is_file($eps)) {
        $tmp = tempnam(sys_get_temp_dir(), 'mhlogo');
        $zip = new ZipArchive();
        if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            http_response_code(500);
            exit;
        }
        $zip->addFile($png, $base . '.png');
        $zip->addFile($eps, $base . '.eps');
        $zip->close();
        $send($tmp, $base . '.zip', 'application/zip');
        @unlink($tmp);
    } else {
        http_response_code(404);
    }
    exit;
}

$link = fn(string $key, string $as): string => portal_url($ctx, '/portal/logos.php', ['get' => $key, 'as' => $as]);

portal_header($ctx, 'Logo Downloads', 'brand');
?>
  <p class="pt-back"><a href="<?= ph(portal_url($ctx, '/portal/brand.php')) ?>">← Brand Tools</a></p>
  <h1 class="pt-h1">Logo Downloads</h1>
  <p class="pt-lead">Click a logo to download both files.</p>

  <table class="pt-logos">
    <thead><tr><th>Logo</th><th>Version</th><th>Web</th><th>Print</th></tr></thead>
    <tbody>
    <?php foreach ($logos as $key => [$label, $color, $base]):
        if (!is_file($dir . $base . '.png')) continue;
        $has_eps = is_file($dir . $base . '.eps');
        $name = $label . ', ' . strtolower($color); ?>
      <tr>
        <td class="pt-logos-pic<?= $color === 'White' ? ' dark' : '' ?>">
          <a href="<?= ph($link($key, $has_eps ? 'zip' : 'png')) ?>" title="Download <?= ph($name) ?>"><img src="<?= ph($web . $base . '.png') ?>" alt="<?= ph($name) ?>" loading="lazy"></a>
        </td>
        <td><b><?= ph($label) ?></b><span><?= ph($color) ?></span></td>
        <td><a href="<?= ph($link($key, 'png')) ?>">PNG</a></td>
        <td><?php if ($has_eps): ?><a href="<?= ph($link($key, 'eps')) ?>">EPS</a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
<?php portal_footer();
