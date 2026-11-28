<?php
/**
 * inc/ads_export.php — the digital ads' exports (prototype, 2026-11-09),
 * standalone (no portal.php, no database) so tests/render_ads_sample.php
 * can make a real GIF on the server: headless Chromium screenshots each
 * slide (the Instagram export's command with the ad's window size and a
 * device scale factor), Imagick quantises the frames, sets the hold, loops
 * for ever and trims each frame to what changed, and gifsicle's lossy mode
 * packs a file that is over the cap; or writes the slides as 2x
 * JPGs into a ZIP for Photoshop. Needs inc/ads_render.php.
 */
require_once __DIR__ . '/ads_render.php';

if (!defined('SOCIAL_CHROMIUM')) define('SOCIAL_CHROMIUM', '/usr/bin/chromium');
const ADS_SLIDE_SCALE = 2;   // the Photoshop slides: 2x (1940 x 500 for the marquee)

if (!defined('ADS_GIFSICLE')) define('ADS_GIFSICLE', '/usr/bin/gifsicle');   // Debian's package (1.93), installed 2026-11-28

/**
 * The GIF settings tried, in order, until the file fits ADS_GIF_MAX: [colours,
 * dither, lossy]. A file that fits as Imagick made it is left alone. One that
 * does not is first packed by gifsicle's lossy mode at all 256 colours (20 to
 * 80: a faint grain in flat areas, far kinder than giving up colours; the
 * Impact fits at 40 where it used to drop to 128 colours), then with fewer
 * colours, then without dither (flat areas pack small, skies band). Without
 * gifsicle on the box the lossy steps are left out and the rest is as it was
 * before 2026-11-28.
 */
function ads_gif_steps(): array {
    $plain = [[256, true, 0], [192, true, 0], [128, true, 0], [96, true, 0], [64, true, 0], [128, false, 0], [64, false, 0], [32, false, 0]];
    if (!is_executable(ADS_GIFSICLE)) return $plain;
    return [[256, true, 0], [256, true, 20], [256, true, 40], [256, true, 60], [256, true, 80],
            [192, true, 80], [128, true, 80], [96, true, 80], [64, true, 80], [128, false, 80], [64, false, 80], [32, false, 80]];
}

/**
 * A GIF packed smaller by gifsicle: the same frames, timing and loop, the
 * pixels nudged so they compress ($lossy 20 light to 200 heavy; 0 = only
 * what costs nothing), and, when $colors is given, the palette cut to that
 * many. Null when gifsicle is missing or fails (the caller keeps what it had).
 */
function ads_gif_lossy(string $gif, int $lossy, int $colors = 0): ?string {
    if (!is_executable(ADS_GIFSICLE)) return null;
    $in = tempnam(sys_get_temp_dir(), 'mh-gif-');
    if ($in === false || file_put_contents($in, $gif) === false) { error_log('ads_export: cannot write a GIF for gifsicle'); return null; }
    $out = $in . '.out';
    exec('/usr/bin/timeout 90 /usr/bin/nice -n 10 ' . escapeshellarg(ADS_GIFSICLE) . ' -O3'
       . ($lossy > 0 ? ' --lossy=' . min(200, $lossy) : '') . ($colors > 0 ? ' --colors ' . max(2, min(256, $colors)) : '')
       . ' ' . escapeshellarg($in) . ' -o ' . escapeshellarg($out) . ' 2>&1', $lines, $rc);
    $bytes = ($rc === 0 && is_file($out)) ? file_get_contents($out) : false;
    @unlink($in); @unlink($out);
    if ($bytes === false || $bytes === '') { error_log('ads_export: gifsicle rc=' . $rc . ' ' . implode(' | ', array_slice($lines, -2))); return null; }
    return $bytes;
}

const ADS_UPLOAD_MAX = 20000000;   // a GIF brought from her own computer (ad_compress.php): 20 MB

/** How much to take off a GIF of her own: the choice on the page → what it does. */
function ads_shrink_levels(): array {
    return ['fit' => 'Enough to fit under 1 MB', 'light' => 'Light', 'medium' => 'Medium', 'strong' => 'Strong'];
}

/** A GIF's width, height and number of frames, or null when the bytes are not a GIF Imagick can read. */
function ads_gif_facts(string $gif): ?array {
    if (strncmp($gif, 'GIF8', 4) !== 0) return null;
    $i = @getimagesizefromstring($gif);
    if (!$i || $i[2] !== IMAGETYPE_GIF) return null;
    $n = 1;
    if (class_exists('Imagick')) {
        try { $im = new Imagick(); $im->pingImageBlob($gif); $n = max(1, $im->getNumberImages()); $im->clear(); }
        catch (Throwable $e) { return null; }
    }
    return ['w' => (int)$i[0], 'h' => (int)$i[1], 'frames' => $n];
}

/**
 * A GIF made elsewhere (Photoshop, say), packed by gifsicle. $level 'fit':
 * left alone when it is already under ADS_GIF_MAX; else the lightest of
 * gifsicle's settings that gets it there (what costs nothing first, then
 * lossy 20 to 200, then fewer colors as well). 'light' | 'medium' | 'strong'
 * = lossy 40 | 80 | 120 whatever it weighs. ['gif' => bytes, 'bytes' => n,
 * 'before' => n, 'changed' => bool, 'how' => "compression 40" | "as it was",
 * 'fits' => bool]; null when gifsicle is missing or could not read the file.
 */
function ads_gif_shrink(string $gif, string $level): ?array {
    $before = strlen($gif);
    $res = fn(string $g, string $how) => ['gif' => $g, 'bytes' => strlen($g), 'before' => $before, 'changed' => $g !== $gif, 'how' => $how, 'fits' => strlen($g) <= ADS_GIF_MAX];
    $fixed = ['light' => 40, 'medium' => 80, 'strong' => 120];
    if (isset($fixed[$level])) {
        $g = ads_gif_lossy($gif, $fixed[$level]);
        if ($g === null) return null;
        return strlen($g) < $before ? $res($g, 'compression ' . $fixed[$level]) : $res($gif, 'as it was');
    }
    if ($before <= ADS_GIF_MAX) return $res($gif, 'as it was');
    $best = null;
    foreach ([[0, 0], [20, 0], [40, 0], [60, 0], [80, 0], [120, 0], [160, 0], [200, 0], [200, 128], [200, 64]] as [$lossy, $colors]) {
        $g = ads_gif_lossy($gif, $lossy, $colors);
        if ($g === null) return null;
        if ($best !== null && strlen($g) >= $best['bytes']) continue;
        $best = $res($g, $lossy === 0 ? 'repacked, nothing lost' : 'compression ' . $lossy . ($colors > 0 ? ', ' . $colors . ' colors' : ''));
        if ($best['fits']) break;
    }
    return $best !== null && $best['bytes'] < $before ? $best : $res($gif, 'as it was');
}

/** The ad as it is for another size: the size and the file name follow. */
function ads_for_size(array $ad, string $size): array {
    $ad['size'] = isset(ads_sizes()[$size]) ? $size : '970x250';
    $ad['name'] = ($ad['name_base'] ?? 'MH_ad') . '_' . $ad['size'];
    return $ad;
}

/**
 * One slide screenshotted by headless Chromium at $scale device pixels per
 * CSS pixel (1 for the GIF, 2 for the Photoshop slides); the Instagram
 * export's command (social_export_png()) with the ad's window size. Same
 * lock, so one Chromium runs at a time on the box.
 */
function ads_export_png(string $html, int $w, int $h, int $scale = 1): ?string {
    $dir = rtrim(sys_get_temp_dir(), '/') . '/mh-social';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) { error_log('ads_export: cannot create ' . $dir); return null; }
    $id  = bin2hex(random_bytes(8));
    $in  = "{$dir}/{$id}.html";
    $out = "{$dir}/{$id}.png";
    if (file_put_contents($in, $html) === false) { error_log('ads_export: cannot write ' . $in); return null; }
    // A short window comes back wrong from headless Chromium (the 90- and 100-high strips were blank but for a sliver,
    // 2026-11-11), so the window is never smaller than 600 x 400 and the picture is cut back to the ad afterwards.
    $ww = max((int)$w, 600); $wh = max((int)$h, 400);
    $lock = fopen("{$dir}/.lock", 'c');
    if ($lock) flock($lock, LOCK_EX);
    set_time_limit(120);
    $cmd = 'HOME=' . escapeshellarg($dir) . ' /usr/bin/timeout 60 ' . escapeshellarg(SOCIAL_CHROMIUM)
         . ' --headless=new --no-sandbox --disable-gpu --disable-dev-shm-usage --hide-scrollbars --no-first-run'
         . ' --disable-extensions --mute-audio --force-device-scale-factor=' . (int)$scale
         . ' --window-size=' . $ww . ',' . $wh . ' --virtual-time-budget=10000'
         . ' --user-data-dir=' . escapeshellarg("{$dir}/profile")
         . ' --screenshot=' . escapeshellarg($out) . ' ' . escapeshellarg('file://' . $in) . ' 2>&1';
    exec($cmd, $lines, $rc);
    if ($lock) { flock($lock, LOCK_UN); fclose($lock); }
    $png = is_file($out) ? file_get_contents($out) : false;
    @unlink($in);
    @unlink($out);
    if ($png === false || $png === '') {
        error_log('ads_export: chromium rc=' . $rc . ' ' . implode(' | ', array_slice($lines, -3)));
        return null;
    }
    if ($ww !== (int)$w || $wh !== (int)$h) {
        try {
            $im = new Imagick();
            $im->readImageBlob($png);
            $im->cropImage((int)$w * (int)$scale, (int)$h * (int)$scale, 0, 0);
            $im->setImagePage(0, 0, 0, 0);
            $im->setImageFormat('png');
            $png = $im->getImageBlob();
            $im->clear();
        } catch (Throwable $e) { error_log('ads_export: crop ' . $e->getMessage()); return null; }
    }
    return $png;
}

/** Every slide as a PNG at $scale, in play order; null when any failed. */
function ads_frame_pngs(array $ad, int $scale = 1): ?array {
    $S = ads_size($ad['size']);
    $out = [];
    set_time_limit(300);
    foreach ($ad['frames'] as $i => $f) {
        $png = ads_export_png(ads_render_frame($ad, $i, null, true), $S['w'], $S['h'], $scale);
        if ($png === null) return null;
        $out[] = $png;
    }
    return $out;
}

/**
 * The PNG frames as one animated GIF: each frame quantised to $colors (with
 * dither or without), held $hold seconds, the loop endless, the frames trimmed to what
 * changed. Null when Imagick is missing or fails.
 */
function ads_build_gif(array $pngs, float $hold, int $colors, bool $dither = true): ?string {
    if (!class_exists('Imagick')) { error_log('ads_export: Imagick is not available'); return null; }
    try {
        $gif = new Imagick();
        $delay = max(10, (int)round($hold * 100));   // 1/100 s
        foreach ($pngs as $png) {
            $f = new Imagick();
            $f->readImageBlob($png);
            $f->setImageFormat('gif');
            $f->quantizeImage(max(8, min(256, $colors)), Imagick::COLORSPACE_RGB, 0, $dither, false);
            $f->setImageDelay($delay);
            $f->setImageIterations(0);
            $gif->addImage($f);
            $f->clear();
        }
        $gif->setFormat('gif');
        $opt = $gif->optimizeImageLayers();
        $opt->setFormat('gif');
        $opt->setFirstIterator();
        $opt->setImageIterations(0);
        $bytes = $opt->getImagesBlob();
        $opt->clear(); $gif->clear();
        return $bytes !== '' ? $bytes : null;
    } catch (Throwable $e) {
        error_log('ads_export: imagick ' . $e->getMessage());
        return null;
    }
}

/**
 * The ad as a GIF under ADS_GIF_MAX where possible: the frames once, then
 * each step of ads_gif_steps() until it fits. ['gif' => bytes, 'bytes' => n,
 * 'colors' => n, 'dither' => bool, 'lossy' => 0 | gifsicle's level, 'how' =>
 * "256 colors" | "256 colors, compression 40" | "64 colors, no dither,
 * compression 80", 'fits' => bool, 'frames' => n], or null when the frames
 * could not be made.
 */
function ads_export_gif(array $ad): ?array {
    $pngs = ads_frame_pngs($ad, 1);
    if ($pngs === null) return null;
    $best = null;
    $made = [];   // Imagick's GIF per colours + dither, made once however many lossy levels are tried on it
    foreach (ads_gif_steps() as [$colors, $dither, $lossy]) {
        $key = $colors . ($dither ? 'd' : 'n');
        $made[$key] ??= ads_build_gif($pngs, (float)$ad['hold'], $colors, $dither);
        if ($made[$key] === null) return null;
        $gif = $made[$key];
        if ($lossy > 0) {
            $packed = ads_gif_lossy($gif, $lossy);
            if ($packed === null || strlen($packed) >= strlen($gif)) continue;   // gifsicle failed or did not help: the next step
            $gif = $packed;
        }
        $best = ['gif' => $gif, 'bytes' => strlen($gif), 'colors' => $colors, 'dither' => $dither, 'lossy' => $lossy,
                 'how' => $colors . ' colors' . ($dither ? '' : ', no dither') . ($lossy > 0 ? ', compression ' . $lossy : ''),
                 'fits' => strlen($gif) <= ADS_GIF_MAX, 'frames' => count($pngs)];
        if ($best['fits']) break;
    }
    return $best;
}

/**
 * Every size's GIF in one ZIP, with sizes.txt listing what each weighs and
 * how it was made to fit. About 5 s a size, longer for the Impact. Null when
 * any size failed or ZipArchive is missing.
 */
function ads_export_all_zip(array $ad): ?string {
    if (!class_exists('ZipArchive')) { error_log('ads_export: ZipArchive is not available'); return null; }
    $tmp = tempnam(sys_get_temp_dir(), 'mh-ads-');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { @unlink($tmp); return null; }
    set_time_limit(600);
    $list = [];
    foreach (ads_style_sizes((string)($ad['style'] ?? 'classic')) as $size) {   // the sizes the ad's layout is built for
        $a = ads_for_size($ad, $size);
        $g = ads_export_gif($a);
        if ($g === null) { $zip->close(); @unlink($tmp); return null; }
        $zip->addFromString(ads_filename($a, 'gif'), $g['gif']);
        $list[] = sprintf('%-48s %10s  %s%s', ads_filename($a, 'gif'), ads_bytes_text($g['bytes']), $g['how'], $g['fits'] ? '' : '  OVER 1 MB');
    }
    $zip->addFromString('sizes.txt', implode("\n", $list) . "\n");
    $zip->close();
    $bytes = (string)file_get_contents($tmp);
    @unlink($tmp);
    return $bytes !== '' ? $bytes : null;
}

/**
 * The slides as a ZIP of JPGs at ADS_SLIDE_SCALE (quality 92, no metadata),
 * named {name}_01.jpg …, for Photoshop. Null when a frame failed or Imagick
 * or ZipArchive is missing.
 */
function ads_export_slides_zip(array $ad): ?string {
    if (!class_exists('ZipArchive')) { error_log('ads_export: ZipArchive is not available'); return null; }
    if (!class_exists('Imagick')) { error_log('ads_export: Imagick is not available'); return null; }
    $pngs = ads_frame_pngs($ad, ADS_SLIDE_SCALE);
    if ($pngs === null) return null;
    $tmp = tempnam(sys_get_temp_dir(), 'mh-ad-');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { @unlink($tmp); return null; }
    try {
        foreach ($pngs as $i => $png) {
            $im = new Imagick();
            $im->readImageBlob($png);
            $im->setImageFormat('jpeg');
            $im->setImageCompressionQuality(92);
            $im->stripImage();
            $zip->addFromString($ad['name'] . '_' . sprintf('%02d', $i + 1) . '.jpg', $im->getImageBlob());
            $im->clear();
        }
    } catch (Throwable $e) {
        error_log('ads_export: imagick jpeg ' . $e->getMessage());
        $zip->close(); @unlink($tmp); return null;
    }
    $zip->close();
    $bytes = (string)file_get_contents($tmp);
    @unlink($tmp);
    return $bytes !== '' ? $bytes : null;
}

/** "VD_1100-N-Frontage-Rd-W-1513_970x250.gif", or "…_slides-2x.zip". */
function ads_filename(array $ad, string $ext, string $suffix = ''): string {
    return $ad['name'] . ($suffix !== '' ? '_' . $suffix : '') . '.' . $ext;
}

/** "612 KB" / "1.02 MB". */
function ads_bytes_text(int $n): string {
    return $n >= 1000000 ? number_format($n / 1000000, 2) . ' MB' : number_format($n / 1000) . ' KB';
}
