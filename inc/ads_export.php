<?php
/**
 * inc/ads_export.php — the digital ads' exports (prototype, 2026-11-09),
 * standalone (no portal.php, no database) so tests/render_ads_sample.php
 * can make a real GIF on the server.
 *
 * Since 2026-11-29 everything starts from MASTERS (Nikki: "build these at
 * really high (almost print) resolution and then we can reduce from there
 * when compressing and saving as GIF"): headless Chromium screenshots each
 * slide larger than life, with the listing's photos at the board's full
 * ADS_PHOTO_W: at ADS_SLIDE_SCALE (4x) for the JPG download, which is the
 * masters themselves, and at ADS_GIF_SCALE (2x) for the GIF. The GIF is its
 * masters scaled down to the ad's own size, each
 * frame given its own 256-color palette by ffmpeg (palettegen + paletteuse,
 * sierra dither), joined and packed by gifsicle, and, only when that is over
 * the cap, gifsicle's lossy mode at the LIGHTEST level that fits, found to
 * the single step. (Until then Imagick reduced the colors, in linear RGB:
 * it crushed the dark tones and left grain, and used 379 KB of the 1 MB.)
 * Needs inc/ads_render.php.
 */
require_once __DIR__ . '/ads_render.php';

if (!defined('SOCIAL_CHROMIUM')) define('SOCIAL_CHROMIUM', '/usr/bin/chromium');
const ADS_SLIDE_SCALE = 4;    // the JPG masters: 4x (3880 x 1000 for the marquee, 7680 x 1600 for the Impact); print is about 3x
const ADS_GIF_SCALE = 2;      // the GIF's masters: 2x, then scaled down. 4x gave the same GIF to the eye and to the measure, and
                              // took four times as long to draw (all seven sizes: over four minutes for five slides)
const ADS_PHOTO_W = 2048;     // a listing photo for an export: the board's own file, the largest there is (the preview asks for 1600)

if (!defined('ADS_GIFSICLE')) define('ADS_GIFSICLE', '/usr/bin/gifsicle');   // Debian's package (1.93), installed 2026-11-28
if (!defined('ADS_FFMPEG')) define('ADS_FFMPEG', '/usr/bin/ffmpeg');         // Debian's package (5.1), the video tool's

/**
 * THE FALLBACK ONLY (a box without ffmpeg or gifsicle; see ads_export_gif()).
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

/**
 * The lightest of gifsicle's lossy levels, 1 to 200, that brings a GIF under
 * ADS_GIF_MAX: [bytes, level], found by halving (eight tries at most), or
 * null when even 200 does not.
 */
function ads_gif_fit(string $gif): ?array {
    $lo = 1; $hi = 200; $fit = null;
    while ($lo <= $hi) {
        $mid = intdiv($lo + $hi, 2);
        $g = ads_gif_lossy($gif, $mid);
        if ($g !== null && strlen($g) <= ADS_GIF_MAX) { $fit = [$g, $mid]; $hi = $mid - 1; } else $lo = $mid + 1;
    }
    return $fit;
}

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
    // What costs nothing first; then the lightest lossy level that fits, found to the single step (2026-11-29: "max out
    // the quality of the GIF with finer steps"); then, at the heaviest level, fewer colors as well.
    $g = ads_gif_lossy($gif, 0);
    if ($g === null) return null;
    $best = strlen($g) < $before ? $res($g, 'repacked, nothing lost') : null;
    if ($best === null || !$best['fits']) {
        $fit = ads_gif_fit($gif);
        if ($fit !== null) $best = $res($fit[0], 'compression ' . $fit[1]);
        else foreach ([[200, 0], [200, 128], [200, 64]] as [$lossy, $colors]) {
            $g = ads_gif_lossy($gif, $lossy, $colors);
            if ($g === null) return null;
            if ($best !== null && strlen($g) >= $best['bytes']) continue;
            $best = $res($g, 'compression ' . $lossy . ($colors > 0 ? ', ' . $colors . ' colors' : ''));
            if ($best['fits']) break;
        }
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

/** The ad as an export draws it: each listing photo at the board's full width (img.php's w=2048 is the board's own file). */
function ads_for_export(array $ad): array {
    foreach ($ad['frames'] as &$f) foreach (['photo_url', 'photo2_url'] as $k) {
        if (!empty($f[$k])) $f[$k] = preg_replace('/([?&]w=)1600\b/', '${1}' . ADS_PHOTO_W, (string)$f[$k]);
    }
    unset($f);
    return $ad;
}

/** The masters: every slide as a PNG at $scale (the JPGs' 4x unless told the GIF's 2x), in play order; null when any failed. */
function ads_masters(array $ad, int $scale = ADS_SLIDE_SCALE): ?array { return ads_frame_pngs(ads_for_export($ad), $scale); }

/**
 * How much a slide is sharpened once it is reduced to the ad's own pixels
 * (unsharp mask: radius, sigma, amount, threshold), as Photoshop's "Bicubic
 * Sharper" does. The papers take a GIF at the ad's actual dimensions only, so
 * this is what crispness is left to gain (Nikki, 2026-11-29, from samples of
 * four strengths: "the medium sharpening looks good on everything except the
 * last slide ... the names are fuzzier", so Presented by takes the light
 * one). Strong (sigma .8, amount 1.4) outlined the letters.
 */
const ADS_SHARPEN = ['medium' => [0, 0.6, 0.9, 0.02], 'light' => [0, 0.5, 0.5, 0.02]];
/**
 * Which of those a slide gets: 'medium' | 'light' | '' (none), for a content
 * slide and for Presented by. OFF since the evening of 2026-11-29: after a few
 * hours of medium (light on Presented by) she found the text no better
 * ("let's remove that sharpening or lessen it for now. I don't think it's
 * working"). The strengths stay above for another try.
 */
const ADS_SHARPEN_USE = ['slide' => '', 'agent' => ''];

/** A master scaled down to $w x $h (Lanczos) and, when it was reduced, sharpened by $sharpen (a key of ADS_SHARPEN, '' = not), as a PNG; null on failure. */
function ads_scale_down(string $png, int $w, int $h, string $sharpen = ''): ?string {
    if (!class_exists('Imagick')) return null;
    try {
        $im = new Imagick();
        $im->readImageBlob($png);
        if ($im->getImageWidth() !== $w || $im->getImageHeight() !== $h) {
            $im->resizeImage($w, $h, Imagick::FILTER_LANCZOS, 1);
            if (isset(ADS_SHARPEN[$sharpen])) $im->unsharpMaskImage(...ADS_SHARPEN[$sharpen]);
        }
        $im->setImageFormat('png');
        $out = $im->getImageBlob();
        $im->clear();
        return $out !== '' ? $out : null;
    } catch (Throwable $e) { error_log('ads_export: scale down ' . $e->getMessage()); return null; }
}

/**
 * One true-color frame as a one-image GIF of $colors colors: a palette made
 * for that frame alone, error-diffusion dither (ffmpeg's palettegen and
 * paletteuse; sierra2_4a and Floyd-Steinberg measured alike, and both far
 * nearer the slide than Imagick's reduction). Null when ffmpeg is missing or fails.
 */
function ads_quantize(string $png, int $colors = 256, string $dither = 'sierra2_4a'): ?string {
    if (!in_array($dither, ['sierra2_4a', 'bayer:bayer_scale=5', 'none'], true)) $dither = 'sierra2_4a';
    if (!is_executable(ADS_FFMPEG)) return null;
    $in = tempnam(sys_get_temp_dir(), 'mh-fr-');
    if ($in === false || file_put_contents($in, $png) === false) return null;
    $out = $in . '.gif';
    exec('/usr/bin/timeout 60 /usr/bin/nice -n 10 ' . escapeshellarg(ADS_FFMPEG) . ' -v error -y -f png_pipe -i ' . escapeshellarg($in)
       . ' -filter_complex ' . escapeshellarg('split[a][b];[a]palettegen=max_colors=' . max(8, min(256, $colors)) . ':reserve_transparent=0:stats_mode=single[p];[b][p]paletteuse=dither=' . $dither)
       . ' -f gif ' . escapeshellarg($out) . ' 2>&1', $lines, $rc);
    $bytes = ($rc === 0 && is_file($out)) ? file_get_contents($out) : false;
    @unlink($in); @unlink($out);
    if ($bytes === false || $bytes === '') { error_log('ads_export: ffmpeg rc=' . $rc . ' ' . implode(' | ', array_slice($lines, -2))); return null; }
    return $bytes;
}

/** One-image GIFs joined into the animation: each held $hold seconds, looping for ever, packed without loss (gifsicle -O3). */
function ads_join_gif(array $gifs, float $hold): ?string {
    if (!is_executable(ADS_GIFSICLE) || !$gifs) return null;
    $files = [];
    foreach ($gifs as $g) { $f = tempnam(sys_get_temp_dir(), 'mh-gf-'); if ($f === false || file_put_contents($f, $g) === false) { array_map('unlink', $files); return null; } $files[] = $f; }
    $out = $files[0] . '.out';
    exec('/usr/bin/timeout 90 /usr/bin/nice -n 10 ' . escapeshellarg(ADS_GIFSICLE) . ' --no-warnings -O3 --delay=' . max(10, (int)round($hold * 100)) . ' --loopcount=forever '
       . implode(' ', array_map('escapeshellarg', $files)) . ' -o ' . escapeshellarg($out) . ' 2>&1', $lines, $rc);
    $bytes = ($rc === 0 && is_file($out)) ? file_get_contents($out) : false;
    array_map('unlink', $files); @unlink($out);
    if ($bytes === false || $bytes === '') { error_log('ads_export: gifsicle join rc=' . $rc . ' ' . implode(' | ', array_slice($lines, -2))); return null; }
    return $bytes;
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
            $f->quantizeImage(max(8, min(256, $colors)), Imagick::COLORSPACE_SRGB, 0, $dither, false);   // sRGB: in linear RGB (before 2026-11-29) the dark tones were crushed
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
 * The GIF's pixels for this ad: 2 unless the 2x tick is off (2x is the default
 * since 2026-11-30, when both papers said they take it), except on the Impact,
 * which is always made at its own size (at 3840 x 800 it is many megabytes and
 * minutes of work; she makes that one by hand or as one slide).
 */
function ads_gif_scale(array $ad): int {
    return ((int)($ad['gif_scale'] ?? 1) === 2 && (string)($ad['size'] ?? '') !== '1920x400') ? 2 : 1;
}

/**
 * The ad as a GIF, the best that fits ADS_GIF_MAX: the masters scaled down to
 * the ad's size, each frame at its own 256 colors, joined; if that is over
 * the cap, the lightest lossy level that fits (ads_gif_fit()); only if no
 * level does, fewer colors. ['gif' => bytes, 'bytes' => n, 'colors' => n,
 * 'dither' => bool, 'lossy' => 0 | gifsicle's level, 'how' => "256 colors" |
 * "256 colors, compression 13", 'fits' => bool, 'frames' => n], or null when
 * the frames could not be made. $masters = the slides already rendered
 * larger than the ad (ads_masters()), to save rendering them twice.
 * $ad['gif_scale'] 2 = the GIF at twice the ad's pixels; $ad['gif_cap']
 * false = never compressed ('fits' still says whether it is under the cap).
 */
function ads_export_gif(array $ad, ?array $masters = null): ?array {
    $S = ads_size($ad['size']);
    // Her two options (2026-11-29): the GIF at twice the ad's pixels (`gif_scale` 2: drawn at 2x and kept so; the default
    // since 2026-11-30), and the cap off (`gif_cap` false: all 256 colors and no compression, whatever it weighs).
    // Measured at 2x under the cap, three to five slides, both layouts: every size fits at 256 colors with little or no
    // compression except the Marquee (1940 x 500), which takes compression 50 to 70 at three slides and fewer colors
    // at five; the type stays sharp and the grain shows in dark areas only.
    $gs = ads_gif_scale($ad);
    $cap = ($ad['gif_cap'] ?? true) !== false;
    $masters ??= ads_masters($ad, max(ADS_GIF_SCALE, $gs));
    if ($masters === null) return null;
    $pngs = [];
    foreach (array_values($masters) as $i => $m) {
        // Sharpened on the way down as ADS_SHARPEN_USE says for this kind of slide (not at all, since she turned it off).
        $kind = (string)(($ad['frames'][$i] ?? [])['kind'] ?? '');
        $p = ads_scale_down($m, (int)$S['w'] * $gs, (int)$S['h'] * $gs, ADS_SHARPEN_USE[$kind === 'agent' ? 'agent' : 'slide']);
        if ($p === null) return null;
        $pngs[] = $p;
    }
    $res = fn(string $gif, int $colors, int $lossy, bool $dither = true) => ['gif' => $gif, 'bytes' => strlen($gif), 'colors' => $colors, 'dither' => $dither, 'lossy' => $lossy,
        'how' => $colors . ' colors' . ($dither ? '' : ', no dither') . ($lossy > 0 ? ', compression ' . $lossy : ''), 'fits' => strlen($gif) <= ADS_GIF_MAX, 'frames' => count($pngs)];

    if (is_executable(ADS_FFMPEG) && is_executable(ADS_GIFSICLE)) {
        $last = null;
        foreach ([256, 128, 64] as $colors) {
            $parts = [];
            foreach ($pngs as $p) { $q = ads_quantize($p, $colors); if ($q === null) { $parts = null; break; } $parts[] = $q; }
            $gif = $parts ? ads_join_gif($parts, (float)$ad['hold']) : null;
            if ($gif === null) { $last = null; break; }   // a tool failed: the fallback below
            if (!$cap || strlen($gif) <= ADS_GIF_MAX) return $res($gif, $colors, 0);
            $fit = ads_gif_fit($gif);
            if ($fit !== null) return $res($fit[0], $colors, $fit[1]);
            $heavy = ads_gif_lossy($gif, 200);
            $last = $res($heavy ?? $gif, $colors, $heavy !== null ? 200 : 0);
        }
        if ($last !== null) return $last;   // over the cap even at 64 colors and the heaviest level: said so on the page
    }

    // Without ffmpeg or gifsicle: Imagick reduces the colors, step by step (ads_gif_steps()).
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
        $best = $res($gif, $colors, $lossy, $dither);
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
        $list[] = sprintf('%-48s %10s  %s%s', ads_filename($a, 'gif'), ads_bytes_text($g['bytes']), $g['how'], $g['fits'] ? '' : '  OVER 1 MB');   // said so whether the cap was on or off
    }
    $zip->addFromString('sizes.txt', implode("\n", $list) . "\n");
    $zip->close();
    $bytes = (string)file_get_contents($tmp);
    @unlink($tmp);
    return $bytes !== '' ? $bytes : null;
}

/**
 * The slides as a ZIP of hi-res JPGs (Nikki, 2026-11-29: "give me hi-res JPGs
 * to download (no file size limit). The current 2X are still pixelated"): the
 * masters themselves, ADS_SLIDE_SCALE times the ad, quality 95 with no color
 * subsampling (so type keeps clean edges), tagged 300 px an inch, named
 * {name}_01.jpg …. Null when a frame failed or Imagick or ZipArchive is missing.
 */
function ads_export_slides_zip(array $ad): ?string {
    if (!class_exists('ZipArchive')) { error_log('ads_export: ZipArchive is not available'); return null; }
    if (!class_exists('Imagick')) { error_log('ads_export: Imagick is not available'); return null; }
    $pngs = ads_masters($ad);
    if ($pngs === null) return null;
    $tmp = tempnam(sys_get_temp_dir(), 'mh-ad-');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) { @unlink($tmp); return null; }
    try {
        foreach ($pngs as $i => $png) {
            $im = new Imagick();
            $im->readImageBlob($png);
            $im->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
            $im->stripImage();
            $im->setImageFormat('jpeg');
            $im->setSamplingFactors(['1x1', '1x1', '1x1']);
            $im->setImageCompressionQuality(95);
            $im->setImageUnits(Imagick::RESOLUTION_PIXELSPERINCH);
            $im->setImageResolution(300, 300);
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

/** "VD_1100-N-Frontage-Rd-W-1513_970x250.gif", or "…_slides-4x.zip". */
function ads_filename(array $ad, string $ext, string $suffix = ''): string {
    $at = ($ext === 'gif' && ads_gif_scale($ad) === 2) ? '@2x' : '';   // a GIF at twice the ad's pixels: "…_728x90@2x.gif"
    return $ad['name'] . $at . ($suffix !== '' ? '_' . $suffix : '') . '.' . $ext;
}

/** "612 KB" / "1.02 MB". */
function ads_bytes_text(int $n): string {
    return $n >= 1000000 ? number_format($n / 1000000, 2) . ' MB' : number_format($n / 1000) . ' KB';
}
