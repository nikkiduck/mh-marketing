<?php
/**
 * inc/social_render.php — the social post templates (Nikki, 2026-10-11;
 * reworked 2026-10-12 to her notes, full-photo family added the same day).
 *
 * One function turns a normalised post (see social_post_from_request() in
 * inc/social.php) into a complete HTML document sized exactly
 * SOCIAL_W x SOCIAL_H. The SAME document is the live preview on the portal
 * (an iframe's srcdoc) and the page headless Chromium screenshots for the
 * PNG, so what the agent sees is what they download. There is no second
 * render path: never draw the post in JavaScript.
 *
 * This file is deliberately standalone (no portal.php, no database) so a
 * harness can render sample data locally: tests/render_social_sample.php.
 *
 * Two families, each with a plain and an Open House member:
 *   featured / openhouse        photo on top, a text block below it
 *   photo / photo_openhouse     the photo fills the whole post, the words sit
 *                               over a fade at the bottom, fewer lines (two)
 * Every post: an optional LABEL pill on the photo (solid gold, big enough to
 * read in a fast scroll: Nikki, 2026-10-12), a short rule, a HEADLINE, then
 * SUB LINES each in a style the agent picks (small capitals gold, large
 * serif, light, italic serif, plain), blank lines simply absent so nothing
 * leaves a gap; the Mont Haus logo top-right over the photo on a soft top
 * fade (2026-10-13, Nikki: full width for the words, and no drop shadow),
 * bottom-right of the text block on the split family. No agent row (Nikki,
 * 2026-10-12: no headshot or contact details). Open House adds a date and a
 * time line above the headline. Two looks: dark (ink) and light (the
 * brand's cream). The photo is framed by zoom + focus (drag on the portal):
 * the image box is zoom x the frame, object-fit cover inside it,
 * object-position = focus, and the box is pulled by (zoom - 1) x focus so
 * focus 50/50 stays centred at any zoom. The framing widget on the portal
 * mirrors exactly this CSS, which is the only place the post is "drawn"
 * twice, and only as a control.
 *
 * Format: Instagram portrait, 1080 x 1440 (a square, 1080 x 1080, and a story,
 * 1080 x 1920, follow the template: social_formats()). Assets by absolute URL under
 * $base: self-hosted fonts (assets/fonts/mh), the vertical-stack logo in
 * white or black, the photo through the public site's img.php or (an
 * upload) the portal's own asset endpoint; for the export the upload is
 * read straight from disk (file://).
 */

const SOCIAL_W = 1080;
const SOCIAL_H = 1440;

/**
 * The two Instagram sizes (Nikki, 2026-10-15; the size follows the template,
 * never a switch): a post, 1080 x 1440; a story,
 * 1080 x 1920 with a safe area of about 190 px at the top and 170 at the
 * bottom that carries only the photo (Instagram's own chrome sits there), so
 * the label and words are inset by that much. A story carries no logo: a
 * large ghosted triangle mark bleeds off the lower right instead, like the
 * brochure cover, and the label pill sits upper right (Nikki, 2026-10-15).
 */
function social_formats(): array {
    return ['post' => 'Post', 'square' => 'Square', 'story' => 'Story'];
}
/** 1440 for a post, 1080 for a square (General Social, 2026-10-28), 1920 for a story. */
function social_format_height(string $format): int {
    return match ($format) { 'story' => 1920, 'square' => 1080, default => SOCIAL_H };
}
/** [top, bottom] insets in px. */
function social_format_insets(string $format): array {
    return $format === 'story' ? [190, 170] : [0, 0];
}

/**
 * Every template, in menu order. `offered` = on the picker. The split
 * family (photo on top, text block below) is kept but not offered since
 * 2026-10-12 (Nikki: keep the full-photo versions, hide the others for now).
 */
function social_templates(): array {
    return [
        'photo'           => ['name' => 'Post: Listing',    'blurb' => 'The photo fills the post; a headline and up to two lines over it.', 'offered' => true],
        'photo_openhouse' => ['name' => 'Post: Open House', 'blurb' => 'The same, with the date and time above the headline.',             'offered' => true],
        'story'           => ['name' => 'Story',            'blurb' => 'A 9:16 story: the photo fills it, a watermark lower right, the label upper right.', 'offered' => true],
        'story_openhouse' => ['name' => 'Story: Open House', 'blurb' => 'The story, with the date and time under the badge.', 'offered' => true],
        'photo_other'     => ['name' => 'Post: General',    'blurb' => 'A post from a stock photo or your own; every line is yours.', 'offered' => true],
        'square_other'    => ['name' => 'Square: General',  'blurb' => 'The same at 1:1, 1080 x 1080 (2026-10-28).', 'offered' => true],
        'story_other'     => ['name' => 'Story: General',   'blurb' => 'A story from a stock photo or your own; every line is yours.', 'offered' => true],
        'featured'        => ['name' => 'Featured Listing',      'blurb' => 'Photo on top, a text block below: headline and up to four lines.', 'offered' => false],
        'openhouse'       => ['name' => 'Open House',            'blurb' => 'Photo on top; the date and time lead the text block.',            'offered' => false],
    ];
}

/** The templates on the picker. */
function social_templates_offered(): array {
    return array_filter(social_templates(), fn($t) => !empty($t['offered']));
}

/** True for the two Open House templates. */
function social_is_openhouse(string $type): bool {
    return str_contains($type, 'openhouse');
}

/** True for the full-photo templates (post, square and story). */
function social_is_full(string $type): bool {
    return str_starts_with($type, 'photo') || str_starts_with($type, 'square') || str_starts_with($type, 'story');
}

/** 'listing', 'openhouse' or 'other' (no listing: the agent's own photo and words; Nikki, 2026-10-15). */
function social_template_kind(string $type): string {
    if (str_ends_with($type, '_other')) return 'other';
    return social_is_openhouse($type) ? 'openhouse' : 'listing';
}

/** 'story' for the story templates (1080 x 1920), 'square' for the 1:1 ones (1080 x 1080), 'post' for the rest (1080 x 1440). */
function social_template_format(string $type): string {
    if (str_starts_with($type, 'story')) return 'story';
    if (str_starts_with($type, 'square')) return 'square';
    return 'post';
}

/** The logo placements: upper right over the photo, lower left above the rule, centred above centred words, or none (2026-10-28; was the story's alone). */
function social_logo_places(): array {
    return ['top' => 'Upper right', 'bottom' => 'Lower left', 'center' => 'Center', 'none' => 'None'];
}

/** Where the label badge sits (Nikki, 2026-10-28): upper left (a post's default) or upper right (a story's; under the logo when that is upper right too). */
function social_badge_places(): array {
    return ['left' => 'Upper left', 'right' => 'Upper right'];
}

/** What the logo is: the full vertical stack, or the M mark alone (2026-10-28). */
function social_logo_kinds(): array {
    return ['full' => 'Full logo', 'mark' => 'M mark'];
}

/** Where the words sit on a full-photo post: lower left over the fade (every template), or centred on the photo (General Social, 2026-10-28). */
function social_layouts(): array {
    return ['corner' => 'Lower left', 'center' => 'Centered'];
}

/** How many sub lines a template shows (the form hides the rest). */
function social_line_count(string $type): int {
    return social_is_full($type) ? 2 : 4;
}

/**
 * The region a stock photo belongs to, from the start of its name (the file
 * names begin with the place), so the pickers can group the library by
 * location (Nikki, 2026-10-19). Groups follow the site's Communities areas
 * where one fits; photos from outside Colorado end up under Beyond Colorado.
 */
function social_stock_region(string $name): string {
    static $map = [
        'aspen' => 'Aspen & Roaring Fork Valley', 'snowmass' => 'Aspen & Roaring Fork Valley', 'carbondale' => 'Aspen & Roaring Fork Valley',
        'glenwood-springs' => 'Aspen & Roaring Fork Valley', 'independence-pass' => 'Aspen & Roaring Fork Valley', 'basalt' => 'Aspen & Roaring Fork Valley',
        'vail' => 'Vail Valley', 'beaver-creek' => 'Vail Valley', 'avon' => 'Vail Valley', 'edwards' => 'Vail Valley', 'eagle' => 'Vail Valley',
        'breckenridge' => 'Summit County', 'arapahoe-basin' => 'Summit County', 'dillon-silverthorne' => 'Summit County', 'dillon' => 'Summit County',
        'silverthorne' => 'Summit County', 'frisco' => 'Summit County', 'keystone' => 'Summit County', 'copper' => 'Summit County',
        'steamboat' => 'Steamboat & Routt County',
        'crested-butte' => 'Crested Butte & Gunnison County', 'gunnison' => 'Crested Butte & Gunnison County',
        'telluride' => 'Telluride, Ridgway & the San Juans', 'ridgway' => 'Telluride, Ridgway & the San Juans', 'ouray' => 'Telluride, Ridgway & the San Juans',
        'last-dollar-road' => 'Telluride, Ridgway & the San Juans', 'montrose' => 'Telluride, Ridgway & the San Juans', 'durango' => 'Telluride, Ridgway & the San Juans',
        'silverton' => 'Telluride, Ridgway & the San Juans', 'million-dollar-highway' => 'Telluride, Ridgway & the San Juans',
        'cimarron' => 'Telluride, Ridgway & the San Juans',
        'denver' => 'Front Range', 'red-rocks' => 'Front Range', 'golden' => 'Front Range', 'boulder' => 'Front Range',
        'fort-collins' => 'Front Range', 'colorado-springs' => 'Front Range', 'evergreen' => 'Front Range',
        'grand-valley' => 'Grand Valley', 'grand-junction' => 'Grand Valley', 'palisade' => 'Grand Valley', 'fruita' => 'Grand Valley', 'clifton' => 'Grand Valley',   // the site's tenth area (2026-12-23); the group added 2026-12-25
        'southeast-colorado' => 'Southeast Colorado', 'pueblo' => 'Southeast Colorado', 'trinidad' => 'Southeast Colorado', 'walsenburg' => 'Southeast Colorado', 'la-veta' => 'Southeast Colorado',
        'la-junta' => 'Southeast Colorado', 'spanish-peaks' => 'Southeast Colorado',   // the site's ninth area (2026-12-03, with the Pueblo board)
        'colorado' => 'Colorado', 'mountain-highway' => 'Colorado', 'twin-lakes' => 'Colorado', 'leadville' => 'Colorado', 'winter-park' => 'Colorado',
        'lifestyle' => 'Lifestyle',   // people and things rather than a place (Nikki, 2026-11-14)
        'branded' => 'Mont Haus Branded',   // corporate images with the logo already on them (Nikki, 2026-11-14)
    ];
    foreach ($map as $prefix => $region) if ($name === $prefix || str_starts_with($name, $prefix . '-')) return $region;
    return 'Beyond Colorado';
}

/** The order the regions are shown in: the mountain markets first, then the Front Range, Colorado at large, then abroad. */
function social_stock_region_order(): array {
    return ['Aspen & Roaring Fork Valley', 'Vail Valley', 'Summit County', 'Steamboat & Routt County', 'Crested Butte & Gunnison County',
        'Telluride, Ridgway & the San Juans', 'Grand Valley', 'Front Range', 'Southeast Colorado', 'Colorado', 'Beyond Colorado', 'Lifestyle', 'Mont Haus Branded'];
}

/** The watermark, lower right (Nikki, 2026-10-15): the ghosted triangle (default), the M mark flush to the corner, or none. ("Faint triangle", a half-strength copy, was offered for one evening on 2026-10-28 and dropped: too close to the plain one.) */
function social_marks(): array {
    return ['triangle' => 'Triangle', 'mmark' => 'M mark', 'none' => 'None'];
}

/** The looks on offer: dark only (Nikki, 2026-12-10: "remove the light option on all templates"). The
 *  builders have no Look row, and a design saved as light is drawn dark. */
function social_themes(): array {
    return ['dark' => 'Dark'];
}

/**
 * The badge's colors (Nikki, 2026-11-24: "add the behavior to change the color"): key => [name, fill, text].
 * Slate is the look's own badge tone and the default; the same four on the dark and the light look.
 */
function social_badge_colors(): array {
    return [
        'slate'    => ['Slate',    '#4A5566', '#FFFFFF'],
        'charcoal' => ['Charcoal', '#1F242C', '#FFFFFF'],
        'white'    => ['White',    '#FFFFFF', '#1F242C'],
        'brick'    => ['Brick',    '#8A2B2B', '#FFFFFF'],
    ];
}

/** The ready-made labels for the pill on the photo (the form adds "No label" and "Custom"). */
function social_labels(): array {
    return ['Featured Listing', 'Just Listed', 'New Price', 'Under Contract', 'Just Sold', 'Just Closed', 'Featured Rental', 'Coming Soon', 'Open House'];
}

/** The styles a sub line can take: key => what the dropdown says (short descriptors: Nikki, 2026-10-12; "Gold" dropped with the slate scheme, 2026-10-28). */
function social_line_styles(): array {
    return [
        'town'    => 'Small Caps',
        'price'   => 'Large Serif',
        'details' => 'Light',
        'note'    => 'Italic Serif',
        'plain'   => 'Plain',
    ];
}

/** The default style of each of the four sub lines. */
function social_line_defaults(): array {
    return ['town', 'price', 'details', 'note'];
}

/** The photo's height for a template; the text block has the rest (the full-photo family: all of it). */
function social_photo_height(string $type): int {
    if (social_is_full($type)) return social_format_height(social_template_format($type));
    return social_is_openhouse($type) ? 900 : 960;
}

/** "$9,500,000" from a decimal, '' for none. */
function social_price_text($v): string {
    if ($v === null || $v === '' || (float)$v <= 0) return '';
    return '$' . number_format((float)$v);
}

/** "3 Bed · 3.5 Bath · 2,969 Sq Ft", skipping what the board left blank. */
function social_specs_text($beds, $baths, $sqft): string {
    $parts = [];
    if ($beds !== null && (float)$beds > 0)   $parts[] = social_num($beds) . ' Bed';
    if ($baths !== null && (float)$baths > 0) $parts[] = social_num($baths) . ' Bath';
    if ($sqft !== null && (int)$sqft > 0)     $parts[] = number_format((int)$sqft) . ' Sq Ft';
    return implode(' · ', $parts);
}

/** 3.0 → "3", 3.5 → "3.5". */
function social_num($v): string {
    $f = (float)$v;
    return $f == floor($f) ? (string)(int)$f : rtrim(rtrim(number_format($f, 1), '0'), '.');
}

/** "Saturday, October 18" from Y-m-d, '' when it does not parse. */
function social_date_text(string $ymd): string {
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', trim($ymd));
    return $d ? $d->format('l, F j') : '';
}

/** "11 AM", "2:30 PM" from H:i, '' when it does not parse. */
function social_time_text(string $hm): string {
    $t = DateTimeImmutable::createFromFormat('!H:i', trim($hm));
    if (!$t) return '';
    return $t->format('i') === '00' ? $t->format('g A') : $t->format('g:i A');
}

/** "11 AM to 2 PM", "From 11 AM", or ''. */
function social_time_range_text(string $start, string $end): string {
    $s = social_time_text($start); $e = social_time_text($end);
    if ($s !== '' && $e !== '') return "$s to $e";
    if ($s !== '') return "From $s";
    return '';
}

/**
 * The address as the headline pre-fills it (Nikki, 2026-10-12): street words
 * abbreviated (Street → St, Road → Rd …), "Unit K103" / "Apt 5" → "#K103" /
 * "#5". "610 S West End Street Unit K103" → "610 S West End St #K103". The
 * agent can still type the long form.
 */
function social_short_address(string $address): string {
    $a = preg_replace('/\s+/', ' ', trim($address));
    $a = preg_replace('/\b(?:Unit|Apt\.?|Apartment|Suite|Ste\.?)\s*#?\s*([A-Za-z0-9-]+)/i', '#$1', $a);
    $a = preg_replace('/\s*#\s*/', ' #', $a);
    $map = ['Street' => 'St', 'Road' => 'Rd', 'Avenue' => 'Ave', 'Drive' => 'Dr', 'Lane' => 'Ln', 'Court' => 'Ct', 'Place' => 'Pl',
            'Circle' => 'Cir', 'Boulevard' => 'Blvd', 'Trail' => 'Trl', 'Terrace' => 'Ter', 'Highway' => 'Hwy', 'Parkway' => 'Pkwy',
            'Square' => 'Sq', 'Point' => 'Pt', 'Ridge' => 'Rdg', 'Heights' => 'Hts', 'Mountain' => 'Mtn'];
    foreach ($map as $long => $short) $a = preg_replace('/\b' . $long . '\b/i', $short, $a);
    return trim($a);
}

/** A font size that keeps a line on one line: the first threshold the text exceeds wins. */
function social_fit_size(string $text, int $size, array $steps): int {
    $n = mb_strlen($text);
    foreach ($steps as $chars => $smaller) if ($n > $chars) $size = $smaller;
    return $size;
}

/**
 * A sub line's words as HTML. $multi (the admin plan tools, 2026-11-11: Nikki, "give me the ability to add
 * line breaks") breaks the line where Enter was pressed; without it the words are one line, as ever.
 */
function social_line_html(string $text, bool $multi = false): string {
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    if (!$multi) return $e($text);
    $rows = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $text)), fn($x) => $x !== ''));
    return implode('<br>', array_map($e, $rows));
}

/**
 * The three @font-face rules (Cormorant Garamond roman and italic, Jost), by
 * URL for the preview; EMBEDDED as data URIs for the export. The export page
 * is a local file and web fonts are the one resource a browser fetches under
 * cross-origin rules, so from file:// they can silently fall back to
 * Liberation (the download had Times-like type, 2026-10-12). Base64 of the
 * three woff2 files is about 140 KB and needs no network at all. Shared with
 * the plan templates (inc/plan_render.php) since 2026-11-02.
 */
function social_font_css(string $base, bool $export): string {
    $fontUrl = function (string $file) use ($base, $export): string {
        $disk = __DIR__ . '/../assets/fonts/mh/' . $file;
        if ($export && is_file($disk)) return 'data:font/woff2;base64,' . base64_encode((string)file_get_contents($disk));
        return $base . '/assets/fonts/mh/' . $file;
    };
    return "@font-face{font-family:'Cormorant Garamond';font-style:normal;font-weight:300 700;src:url(" . $fontUrl('CormorantGaramond-normal.woff2') . ") format('woff2')}\n"
         . "@font-face{font-family:'Cormorant Garamond';font-style:italic;font-weight:300 700;src:url(" . $fontUrl('CormorantGaramond-italic.woff2') . ") format('woff2')}\n"
         . "@font-face{font-family:'Jost';font-style:normal;font-weight:100 900;src:url(" . $fontUrl('Jost-normal.woff2') . ") format('woff2')}";
}

/**
 * The two looks: the colours every template draws with (the label pill is
 * solid on both: it has to read in a fast scroll). $base prefixes the logo
 * and M mark URLs. Shared with the plan templates since 2026-11-02; the
 * Market Snapshot keeps its own copy of the same tones.
 */
function social_palette(string $theme, string $base = ''): array {
    return $theme === 'light'
        // Light (Slate, deeper buttons, the website's scheme since 2026-10-28; was espresso brown on
        // warm paper from 2026-10-12): the scheme's page, type and accent, the black logo and M mark, and a fade that
        // starts higher and lands almost solid cream, because the words were hard to read.
        ? ['bg' => '#F6F7F9', 'text' => '#1F242C', 'accent' => '#55637A', 'muted' => '#434B57', 'soft' => '#3A414C', 'pill' => '#4A5566', 'pilltext' => '#FFFFFF',
           // Rebalanced 2026-10-28 (Nikki): the bottom no longer lands on solid white, so more of the photo and the ghosted
           // mark show through; the top fade is stronger so the logo reads on a dark sky; a centred layout gets a veil instead.
           'fade' => 'rgba(246,247,249,.42)', 'shadow' => 'none', 'topfade' => 'rgba(246,247,249,.82) 0%, rgba(246,247,249,.38) 55%, rgba(246,247,249,0) 100%',
           'fullfade' => 'rgba(246,247,249,0) 0%, rgba(246,247,249,.56) 40%, rgba(246,247,249,.78) 70%, rgba(246,247,249,.86) 100%', 'fullfrac' => 0.54,
           'veil' => 'rgba(246,247,249,.68)', 'ghost' => '.13',   // .50 until 2026-11-02 (Nikki: centred text on light unreadable)
           'logo' => $base . '/assets/images/MH_vert-stack_black.svg', 'mark' => $base . '/assets/images/M-mark_black.svg']
        : ['bg' => '#1F242C', 'text' => '#ffffff', 'accent' => '#D6DEE8', 'muted' => '#E3E8EE', 'soft' => '#EEF1F5', 'pill' => '#4A5566', 'pilltext' => '#FFFFFF',   // Slate, deeper buttons (2026-10-28): the light slate on the photo, the button tone for the badge
           'fade' => 'rgba(31,36,44,.62)', 'shadow' => '0 2px 16px rgba(0,0,0,.35)', 'topfade' => 'rgba(20,24,30,.5) 0%, rgba(20,24,30,0) 100%',
           'fullfade' => 'rgba(0,0,0,0) 0%, rgba(20,24,30,.86) 100%', 'fullfrac' => 0.58,
           'veil' => 'rgba(20,24,30,.42)', 'ghost' => '.20',   // .16 was all but lost, .26 too prominent (Nikki, 2026-10-28)
           'logo' => $base . '/assets/images/MH_vert-stack_white.svg', 'mark' => $base . '/assets/images/M-mark_white.svg'];
}

/**
 * The admin tools' logo and shadow options (2026-11-02), checked: color auto |
 * white | black (auto = the look's), scale 0.5 to 1.6, dx / dy a nudge in px,
 * text_shadow 0 to 100 (null = the look's own), logo_shadow 0 to 100. The
 * agents' forms post none of these, so every default leaves their posts as
 * they were.
 */
function social_logo_options(array $p): array {
    $color = (string)($p['logo_color'] ?? 'auto');
    return [
        'color'       => in_array($color, ['white', 'black'], true) ? $color : 'auto',
        'scale'       => max(0.5, min(2.0, round((float)($p['logo_scale'] ?? 1), 2))),   // the plan builders' slider runs to 200 % (2026-11-05)
        'dx'          => max(-300, min(300, (int)($p['logo_dx'] ?? 0))),
        'dy'          => max(-300, min(300, (int)($p['logo_dy'] ?? 0))),
        'text_shadow' => isset($p['text_shadow']) && $p['text_shadow'] !== '' ? max(0, min(100, (int)$p['text_shadow'])) : null,
        'logo_shadow' => max(0, min(100, (int)($p['logo_shadow'] ?? 0))),
    ];
}

/** A shadow for a strength 0 to 100: "0 2px 16px rgba(0,0,0,.35)" at 35; 'none' at 0. */
function social_shadow_css(int $pct): string {
    if ($pct <= 0) return 'none';
    return '0 2px ' . (int)round(6 + $pct * 0.28) . 'px rgba(0,0,0,' . round($pct / 100, 2) . ')';
}

/**
 * A shade made lighter or heavier: every rgba() alpha in $css times $k, never past 1. "rgba(20,24,30,.42)" at 1.5 is
 * "rgba(20,24,30,0.63)"; at 0 the shade is gone. For the Photo overlay slider (social_render()).
 */
function social_shade_scale(string $css, float $k): string {
    return preg_replace_callback('/rgba\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*,\s*([0-9.]+)\s*\)/',
        fn($m) => 'rgba(' . $m[1] . ',' . $m[2] . ',' . $m[3] . ',' . round(max(0, min(1, (float)$m[4] * $k)), 3) . ')', $css);
}

/**
 * The complete HTML document for one post.
 * $export = true swaps an uploaded photo's URL for its file on disk, which
 * is how Chromium reads it (it has no portal session).
 */
function social_render(array $p, ?string $base = null, bool $export = false): string {
    $base  = rtrim($base ?? (defined('SITE_URL') ? SITE_URL : ''), '/');
    $e     = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $W = SOCIAL_W;

    // Fonts: by URL for the preview; EMBEDDED for the export (social_font_css(), shared with the plan templates since 2026-11-02).
    $fontCss = social_font_css($base, $export);

    $type   = isset(social_templates()[(string)($p['type'] ?? '')]) ? (string)$p['type'] : 'featured';
    $oh     = social_is_openhouse($type) || !empty($p['openhouse']);   // the flag: a property post of the plan tools, at any size and layout (2026-11-28)
    $full   = social_is_full($type);
    $theme  = ($p['theme'] ?? 'dark') === 'light' ? 'light' : 'dark';
    $format = social_template_format($type);   // the story templates are 1080 x 1920 with a photo-only safe area
    $H = social_format_height($format);
    [$top, $bot] = social_format_insets($format);
    $photoH = social_photo_height($type);
    $bodyH  = $H - $photoH;
    // The logo (2026-10-28, every full-photo template; was the story's alone as story_logo): upper right over
    // the photo (a post's default), lower left above the rule (a story's default), centred above centred words
    // (the centred layout only), or none (Nikki: an option to remove it from the listing post).
    $layout = ($p['layout'] ?? 'corner') === 'center' ? 'center' : 'corner';
    $logo = (string)($p['logo'] ?? ($p['story_logo'] ?? ''));
    if (!isset(social_logo_places()[$logo])) $logo = $format === 'story' ? 'bottom' : 'top';
    if ($logo === 'center' && $layout !== 'center') $logo = 'top';
    // The logo itself (Nikki, 2026-10-28): the full vertical stack, or the M mark alone, in the same place.
    $logoKind = ($p['logo_kind'] ?? 'full') === 'mark' ? 'mark' : 'full';
    $badge = (string)($p['badge'] ?? '');
    // The agents' three places (2026-12-03, Nikki: "Badge can be center/upper right/lower left", the logo's own three):
    // Center is above the centred headline; Lower left is above the headline when the text is lower left, and the
    // picture's lower left corner when the text is centred.
    if ($badge === 'center') $badge = 'body';
    if ($badge === 'bottom' && ($layout !== 'center' || !$full)) $badge = 'body';
    if (!isset(social_badge_places()[$badge]) && $badge !== 'body' && $badge !== 'bottom') $badge = ($format === 'story' && $logo !== 'top') ? 'right' : 'left';   // 'body': above the headline (the plan tools, 2026-11-02)
    // The admin plan tools (logo_corner, 2026-11-12, Nikki: "selecting Lower Left for logo position should always place it
    // lower left, even if the general layout selected is Center"): on the centred layout the Lower left logo sits in the
    // picture's lower left corner. Without the flag (the agents' General Social) it stays above the centred words.
    $logoLL = $layout === 'center' && $logo === 'bottom' && !empty($p['logo_corner']);
    $opt = social_logo_options($p);   // the admin tools' logo colour, size, nudge and shadows (2026-11-02); defaults leave every agent post as it was

    // The photo frame: zoom 1 to 3, focus 0 to 100 on each axis (see the header).
    $zoom = max(1.0, min(3.0, (float)($p['zoom'] ?? 1)));
    $fx   = max(0, min(100, (int)($p['focus_x'] ?? 50)));
    $fy   = max(0, min(100, (int)($p['focus_y'] ?? 50)));
    $tx   = -round(($zoom - 1) * $fx / 100 * $W, 1);
    $ty   = -round(($zoom - 1) * $fy / 100 * $photoH, 1);
    $zpct = round($zoom * 100, 2);
    $photo = ($export && !empty($p['photo_file'])) ? 'file://' . $p['photo_file'] : (string)($p['photo_url'] ?? '');

    // The two looks (social_palette(), shared with the plan templates since 2026-11-02).
    $c = social_palette($theme, $base);
    // The badge's color, when one is picked (2026-11-24); otherwise the look's own.
    if (isset(social_badge_colors()[(string)($p['badge_color'] ?? '')])) [, $c['pill'], $c['pilltext']] = social_badge_colors()[(string)$p['badge_color']];
    if ($opt['color'] !== 'auto') { $c['logo'] = $base . '/assets/images/MH_vert-stack_' . $opt['color'] . '.svg'; $c['mark'] = $base . '/assets/images/M-mark_' . $opt['color'] . '.svg'; }
    if ($opt['text_shadow'] !== null) $c['shadow'] = social_shadow_css($opt['text_shadow']);
    // The photo's overlay and the text's size (2026-12-25, Nikki, on the General template: "control the strength of the
    // background photo overlay and the size of all the text"). overlay 0 to 200: a percentage of the look's own shade
    // over the photo (the veil behind centred text, the fade behind lower left text, the fade behind the logo and badge
    // up top). head_scale and text_scale 50 to 200: a percentage of the size the headline and the texts under it would
    // have had. 100, or none given (every post from before), leaves the picture as it was.
    $pct = fn(string $key, int $lo, int $hi) => (isset($p[$key]) && $p[$key] !== '' && $p[$key] !== null) ? max($lo, min($hi, (int)$p[$key])) : 100;
    $overlay = $pct('overlay', 0, 200);
    if ($overlay !== 100) foreach (['fullfade', 'veil', 'topfade'] as $shade) $c[$shade] = social_shade_scale($c[$shade], $overlay / 100);
    $headK = $pct('head_scale', 50, 200) / 100; $textK = $pct('text_scale', 50, 200) / 100;

    // The open house date and time (2026-12-23, Nikki: larger under an upper right badge, "just too small" above the
    // headline, and with the badge upper left it "doesn't follow the badge"): ONE look wherever it sits (bold capitals in
    // the text color, when_size px, 34 unless given), with its own shadow (when_shadow 0 to 100; without one, the text's).
    // when_place says where: 'badge' = under the badge in the badge's own corner (upper left or upper right; with the
    // badge above the headline it is above the headline too), 'body' = above the headline. Without when_place (a post
    // from before, the agents' older tool) a story keeps it under a corner badge and a post above the headline.
    $whenPlace  = (string)($p['when_place'] ?? '');
    $whenCorner = $full && ($badge === 'left' || $badge === 'right')
               && ($whenPlace === 'badge' || ($whenPlace !== 'body' && $format === 'story'));
    $whenSize   = max(20, min(64, (int)($p['when_size'] ?? 34) ?: 34));
    $whenShadow = (isset($p['when_shadow']) && $p['when_shadow'] !== '' && $p['when_shadow'] !== null)
                ? social_shadow_css(max(0, min(100, (int)$p['when_shadow']))) : ($full ? $c['shadow'] : 'none');
    // Where the badge starts in its corner (under the Mont Haus logo when both are upper right), and the date under it.
    $pillTopPx  = 64 + ($full ? $top : 0) + (($full && $badge === 'right' && $logo === 'top') ? (int)round(($logoKind === 'mark' ? 118 : 152) * $opt['scale']) + 28 : 0);
    $whenTopPx  = $pillTopPx + (trim((string)($p['label'] ?? '')) !== '' ? 67 + 25 : 0);   // the badge is 67 tall; no badge: the date takes its place

    // Open House text under a date block runs a size smaller (the split layout only).
    $k  = ($oh && !$full) ? 0.86 : 1.0;
    $sz = fn(int $px) => round($px * $k * $textK);

    // The text block: under the photo (split family) or over its bottom (full family).
    $bodyCss = $full
        ? ".body{position:absolute;left:0;right:0;bottom:0;padding:0 64px " . (64 + $bot) . "px;box-sizing:border-box;text-shadow:{$c['shadow']}}"
        . ".photo::after{height:" . (round(SOCIAL_H * $c['fullfrac']) + $bot) . "px;background:linear-gradient(to bottom,{$c['fullfade']})}"
        // The logo sits top-right over the photo (Nikki, 2026-10-13) so the words have the
        // full width. No drop shadow (Nikki): a soft fade across the top of the photo, the
        // bottom fade's lighter twin, carries both the label and the logo instead.
        . ".photo::before{content:'';position:absolute;left:0;right:0;top:0;height:" . (320 + $top) . "px;z-index:1;background:linear-gradient(to bottom,{$c['topfade']})}"
        . ".logo{top:" . (64 + $top) . "px;right:64px;bottom:auto;height:152px;z-index:2}.pill{top:" . (64 + $top) . "px}.lines{padding-right:0}.addr{padding-right:0}.rule{margin-bottom:22px}"
        . ".body{z-index:2}"
        . ".ghost{position:absolute;right:-220px;bottom:0;width:970px;z-index:1;opacity:{$c['ghost']}}"
        . ".ghost.m{right:0;width:745px}"
        . ".slogo{display:block;height:160px;margin:0 0 32px}"
        // The badge upper right (2026-10-28): flush right; under the logo when the logo is upper right too.
        . ($badge === 'right' ? ".pill{left:auto;right:64px" . ($logo === 'top' ? ";top:" . (64 + $top + (int)round(($logoKind === 'mark' ? 118 : 152) * $opt['scale']) + 28) . "px" : '') . "}" : '')   // the logo at the size it is drawn (2026-12-14: at 130% the badge sat on it)
        . ".whentop{position:absolute;" . ($badge === 'right' ? 'right:64px;text-align:right' : 'left:64px;text-align:left') . ";top:{$whenTopPx}px;z-index:2;max-width:820px;margin:0;text-wrap:balance}"
        // Centred (General Social, 2026-10-28): the words sit in the middle of the photo, centred, every line
        // of the headline in the headline serif; a soft veil over the whole photo carries them instead of the
        // bottom fade, and the logo may sit above the rule.
        . ($layout === 'center'
            ? ".body{top:{$top}px;bottom:{$bot}px;padding:0 90px;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center}"
            . ".photo::after{height:100%;background:{$c['veil']}}"
            . ".rule{margin:0 auto 30px}.addr{text-wrap:balance}.lines{padding:0}.ln{white-space:normal}"
            . ".slogo{margin:0 0 36px}.clogo{display:block;height:200px;margin:0 auto 40px}"
            . ($logoLL ? ".logo.ll{top:auto;right:auto;left:64px;bottom:" . (64 + $bot) . "px}" : '')
            . ($badge === 'bottom' ? ".pill{top:auto;left:64px;right:auto;bottom:" . (64 + $bot + ($logoLL ? ($logoKind === 'mark' ? 118 : 152) + 28 : 0)) . "px}" : '')
            . (($logo !== 'top' && (trim((string)($p['label'] ?? '')) === '' || $badge === 'body' || $badge === 'bottom')) ? ".photo::before{display:none}" : '')   // nothing up top: no top fade either
            : '')
        // The M mark is one glyph, nearly square: a touch shorter than the stack in each place.
        . ($logoKind === 'mark' ? ".logo{height:118px}.slogo{height:126px}.clogo{height:166px}" : '')
        : ".body{position:absolute;left:0;top:{$photoH}px;width:{$W}px;height:{$bodyH}px;padding:50px 64px 0;box-sizing:border-box}";
    // The logo's size, nudge and shadow (the plan tools' sliders; agents' posts post none of these, so the sizes above stand).
    $z = fn(int $px) => (int)round($px * $opt['scale']);
    $bodyCss .= ($opt['scale'] !== 1.0 ? ".logo{height:{$z($logoKind === 'mark' ? 118 : 152)}px}.slogo{height:{$z($logoKind === 'mark' ? 126 : 160)}px}.clogo{height:{$z($logoKind === 'mark' ? 166 : 200)}px}" : '')
             . (($opt['dx'] || $opt['dy']) ? ".logo,.slogo,.clogo{transform:translate({$opt['dx']}px,{$opt['dy']}px)}" : '')
             . ($opt['logo_shadow'] > 0 ? ".logo,.slogo,.clogo{filter:drop-shadow(" . social_shadow_css($opt['logo_shadow']) . ")}" : '')
             . ".pill.inbody{position:static;display:inline-block;margin:0 0 24px;box-shadow:none}" . ($layout === 'center' ? ".pill.inbody{margin:0 auto 28px}" : '')
             . ($textK > 1 ? ".ln{white-space:normal;overflow:visible;text-wrap:balance}" : '');   // a text made larger wraps; it is never cut at the edge

    $css = <<<CSS
{$fontCss}
html,body{margin:0;padding:0}
body{position:relative;width:{$W}px;height:{$H}px;overflow:hidden;background:{$c['bg']};color:{$c['text']};
     font-family:'Jost','Helvetica Neue',Arial,sans-serif;-webkit-font-smoothing:antialiased}
.photo{position:absolute;left:0;top:0;width:{$W}px;height:{$photoH}px;overflow:hidden;background:#2D333D}
.photo img.pic{display:block;width:{$zpct}%;height:{$zpct}%;object-fit:cover;object-position:{$fx}% {$fy}%;transform:translate({$tx}px,{$ty}px)}
.photo .none{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:{$c['bg']}}
.photo .none img{width:260px;opacity:.16}
.photo::after{content:'';position:absolute;left:0;right:0;bottom:0;height:220px;
     background:linear-gradient(to bottom,rgba(0,0,0,0) 0%,{$c['fade']} 100%)}
.pill{position:absolute;left:64px;top:64px;z-index:2;padding:21px 32px 19px;background:{$c['pill']};color:{$c['pilltext']};
     font-size:27px;font-weight:600;letter-spacing:.26em;text-transform:uppercase;line-height:1;white-space:nowrap;
     box-shadow:0 4px 18px rgba(0,0,0,.22)}
.rule{width:72px;height:3px;background:{$c['accent']};margin:0 0 26px}
.when{font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;line-height:1.16;margin:0 0 8px;white-space:nowrap;overflow:hidden}
.time{font-size:30px;font-weight:400;letter-spacing:.14em;text-transform:uppercase;color:{$c['accent']};margin:0 0 28px;white-space:nowrap;overflow:hidden}
.whentop,.whenline{font-size:{$whenSize}px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:{$c['text']};line-height:1.3;text-shadow:{$whenShadow}}
.whenline{margin:0 0 18px;text-wrap:balance}
.addr{font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;line-height:1.12;margin:0 0 20px;padding-right:260px;overflow-wrap:anywhere;text-wrap:balance}
.lines{padding-right:220px}
.ln{margin:0 0 10px;white-space:nowrap;overflow:hidden;line-height:1.25}
.ln-town{font-size:{$sz(31)}px;font-weight:400;letter-spacing:.08em;text-transform:uppercase;color:{$c['accent']};margin-bottom:10px}
.ln-price{font-family:'Cormorant Garamond',Georgia,serif;font-weight:500;font-size:{$sz(54)}px;line-height:1.18;margin-bottom:8px}
.ln-details{font-size:{$sz(26)}px;font-weight:300;color:{$c['muted']};letter-spacing:.03em}
.ln-note{font-family:'Cormorant Garamond',Georgia,serif;font-style:italic;font-size:{$sz(31)}px;line-height:1.3;color:{$c['soft']}}
.ln-plain{font-size:{$sz(30)}px;font-weight:400;color:{$c['text']}}
.logo{position:absolute;right:64px;bottom:56px;height:152px}
{$bodyCss}
CSS;

    $photoHtml = $photo !== ''
        ? '<img class="pic" src="' . $e($photo) . '" alt="">'
        : '<div class="none"><img src="' . $e($c['mark']) . '" alt=""></div>';

    $label = trim((string)($p['label'] ?? ''));
    $pill  = ($label !== '' && $badge !== 'body') ? '<div class="pill">' . $e($label) . '</div>' : '';

    $body = '';
    $logoSrc = $logoKind === 'mark' ? $c['mark'] : $c['logo'];
    if ($full && $logo === 'bottom' && !$logoLL) {        // the logo above the rule, lower left (Nikki, 2026-10-15; any full template since 2026-10-28)
        $body .= '<img class="slogo" src="' . $e($logoSrc) . '" alt="Mont Haus International Realty">';
    } elseif ($full && $logo === 'center') {  // centred above the rule and the centred words
        $body .= '<img class="clogo" src="' . $e($logoSrc) . '" alt="Mont Haus International Realty">';
    }
    if ($label !== '' && $badge === 'body') $body .= '<div class="pill inbody">' . $e($label) . '</div>';   // the badge above the headline, under the logo (2026-11-02)
    $body .= '<div class="rule"></div>';
    $whenTop = '';
    if ($oh) {
        $date = (string)($p['date_text'] ?? ''); $time = (string)($p['time_text'] ?? '');
        if ($full) {
            // One gold line, the agent's own words when given ("Today 11am-2pm"), else
            // "Saturday, October 18  ·  11 AM to 2 PM". On a story it sits under the badge.
            // The agent's own words break where they pressed Enter (a textarea, Nikki 2026-10-15);
            // without any, a story gets the date over the time and a post one line with a dot.
            $when = trim((string)($p['when_text'] ?? ''));
            $whenLines = $when !== ''
                ? array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $when)), fn($x) => $x !== ''))
                : (($format === 'story' || $whenCorner) ? array_values(array_filter([$date, $time], fn($s) => $s !== '')) : array_filter([implode('  ·  ', array_filter([$date, $time], fn($s) => $s !== ''))], fn($s) => $s !== ''));
            $whenHtml = implode('<br>', array_map($e, $whenLines));
            if ($whenHtml !== '' && $whenCorner) $whenTop = '<p class="whentop">' . $whenHtml . '</p>';   // under the badge, in the badge's corner ($whenCorner, above)
            elseif ($whenHtml !== '') $body .= '<p class="whenline">' . $whenHtml . '</p>';                // above the headline
        } else {
            if ($date !== '') $body .= '<h1 class="when" style="font-size:' . social_fit_size($date, 66, [24 => 56, 30 => 48]) . 'px">' . $e($date) . '</h1>';
            if ($time !== '') $body .= '<p class="time">' . $e($time) . '</p>';
        }
    }
    $multi = !empty($p['multiline']);   // set by the admin plan tools only (2026-11-11): Enter breaks the headline in every layout, and a sub line too
    $headline = (string)($p['headline'] ?? '');
    if ($headline !== '') {
        // The headline has the full width on the full-photo family (the logo is top-right)
        // and may wrap to a second line when still long after social_short_address().
        // When it wraps the two lines are balanced (text-wrap) and the unit number stays
        // with the word before it, so "#1513" is never a line by itself (Nikki, 2026-10-13).
        // Centred, the headline may run several lines (Enter in the form): sized by its longest line.
        $hlines = ($layout === 'center' || $multi) ? array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $headline)), fn($x) => $x !== '')) : [$headline];
        $longest = array_reduce($hlines, fn($m, $x) => mb_strlen($x) > mb_strlen($m) ? $x : $m, '');
        $size = ($oh && !$full) ? social_fit_size($headline, 46, [34 => 40, 42 => 34, 52 => 28])
                                : social_fit_size($longest, $layout === 'center' ? 84 : 76, $layout === 'center' ? [16 => 76, 22 => 66, 28 => 56, 36 => 48] : [20 => 68, 27 => 60, 36 => 52]);
        $size = (int)round($size * $headK);
        $tag  = ($oh && !$full) ? 'h2' : 'h1';
        $text = str_replace(' #', '&nbsp;#', implode('<br>', array_map($e, $hlines)));
        $body .= "<{$tag} class=\"addr\" style=\"font-size:{$size}px\">" . $text . "</{$tag}>";
    }
    $styles = social_line_styles();
    $lines  = '';
    foreach (array_slice((array)($p['lines'] ?? []), 0, social_line_count($type)) as $ln) {   // the template's slots only
        $t = trim((string)($ln['text'] ?? ''));
        if ($t === '') continue;                                   // a blank line takes no room
        $s = isset($styles[$ln['style'] ?? '']) ? $ln['style'] : 'plain';
        $lines .= '<p class="ln ln-' . $s . '">' . ($multi ? social_line_html($t, true) : $e($t)) . '</p>';
    }
    if ($lines !== '') $body .= '<div class="lines">' . $lines . '</div>';
    // The full-photo family carries the logo at page level (top-right over the photo);
    // the split family keeps it inside the text block, bottom-right.
    $logoHtml = '<img class="logo" src="' . $e($logoSrc) . '" alt="Mont Haus International Realty">';
    // The full-photo families also carry a ghosted watermark lower right (Nikki, 2026-10-15:
    // posts too): the triangle cut off by the edge, the M mark flush to the corner, or none.
    // The dark triangle is triangle_mark-dark.svg (tight canvas); triangle_mark-black.svg has a
    // square canvas with air around the shape, which floated it above the edge on light.
    $ghostHtml = '';
    if ($full) {
        $mark = isset(social_marks()[(string)($p['mark'] ?? '')]) ? (string)$p['mark'] : 'triangle';
        $ghostHtml = match ($mark) {
            'mmark' => '<img class="ghost m" src="' . $e($base . ($theme === 'light' ? '/assets/images/M-mark_black.svg' : '/assets/images/M-mark_white.svg')) . '" alt="">',
            'none'  => '',
            default => '<img class="ghost" src="' . $e($base . ($theme === 'light' ? '/assets/images/triangle_mark-dark.svg' : '/assets/images/triangle_mark-white.svg')) . '" alt="">',
        };
    }
    // Presented by, under a closing card's text (inc/presenters.php, 2026-12-07): the centered layout only.
    if ($full && $layout === 'center' && !empty($p['presenters']) && function_exists('mhp_end_html')) $body .= mhp_end_html((array)$p['presenters'], $export, $theme !== 'light');
    // Top-right logo over the photo, when the logo is set there.
    $topLogo = ($full && $logo === 'top') ? $logoHtml : (($full && $logoLL) ? str_replace('class="logo"', 'class="logo ll"', $logoHtml) : '');
    if (!$full) $body .= $logoHtml;

    // What already sits in each upper corner (Nikki, 2026-12-14: a logo and the badge in the same corner "stack rather
    // than overlay each other"): how far down a picture put there afterwards (a person's own logo, a team's logo, a
    // headshot; plan_render_frame() in inc/plan.php) has to start to clear the badge, the date under it and the Mont
    // Haus logo, with the gap the badge keeps under the logo. Written as a comment the caller reads; 0 = the corner is free.
    $cornerTop = 64 + ($full ? $top : 0); $low = ['tl' => 0, 'tr' => 0];
    $lh = ($logoKind === 'mark' ? 118 : 152);
    if ($full && $logo === 'top' && $topLogo !== '') $low['tr'] = $cornerTop + (int)round($lh * $opt['scale']);
    if ($pill !== '' && $badge !== 'bottom') {
        $pk_c = $badge === 'right' ? 'tr' : 'tl';
        $pillTop = ($full && $badge === 'right' && $logo === 'top') ? $cornerTop + (int)round($lh * $opt['scale']) + 28 : $cornerTop;
        $low[$pk_c] = max($low[$pk_c], $pillTop + 67);   // the badge: 27px text, 21 + 19 padding
    }
    if ($whenTop !== '') { $wc = $badge === 'right' ? 'tr' : 'tl'; $low[$wc] = max($low[$wc], $whenTopPx + (int)ceil($whenSize * 1.3) * (1 + substr_count($whenTop, '<br'))); }   // the badge's own corner and the size drawn (2026-12-23)
    // The lower left corner (2026-12-16, Nikki: "If I choose headshot and have the text lower left they overlap"): with
    // the text there (flow=1) the picture goes above the text, in the text's own block; on the centered layout bl says how
    // far up the corner is taken by a Lower left Mont Haus logo and a Lower left badge.
    $flow = ($full && $layout !== 'center') ? 1 : 0;
    $up = 0;
    if ($full && $logoLL && $topLogo !== '') $up = (int)round($lh * $opt['scale']);
    if ($pill !== '' && $badge === 'bottom') $up = ($logoLL ? $lh + 28 : 0) + 67;
    $corner = '<!--mh-corner tl=' . ($low['tl'] ? $low['tl'] + 28 - (64 + $top) : 0) . ' tr=' . ($low['tr'] ? $low['tr'] + 28 - (64 + $top) : 0)
            . ' bl=' . ($up ? $up + 28 : 0) . ' flow=' . $flow . '-->';

    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex">'
         . '<title>' . $e($headline !== '' ? $headline : 'Post') . '</title><style>' . $css . '</style></head><body>'
         . '<div class="photo">' . $photoHtml . '</div>' . $pill . $whenTop . $topLogo . ($full ? $ghostHtml : '')
         . '<div class="body">' . $body . '</div>' . $corner
         . '</body></html>';
}

/** A small page for the preview frame when there is nothing to render yet. */
function social_placeholder_html(string $msg): string {
    $W = SOCIAL_W; $H = SOCIAL_H;
    return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>html,body{margin:0}body{width:' . $W . 'px;height:' . $H . 'px;'
         . 'display:flex;align-items:center;justify-content:center;background:#1F242C;color:#C2C8D1;font:300 40px/1.4 Jost,Arial,sans-serif;text-align:center;padding:0 120px;box-sizing:border-box}'
         . '</style></head><body>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</body></html>';
}
