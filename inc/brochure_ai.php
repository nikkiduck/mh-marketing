<?php
/**
 * inc/brochure_ai.php — the Multi-Page Brochure's Details page, written from
 * the listing (Nikki, 2026-12-12: "use the Anthropic API to read the Listing
 * details and description to automatically fill the details page which the
 * agent can then edit"). One request to the Claude API sorts what the listing
 * says of itself into up to four short lists, each with a heading.
 *
 *   brochure_ai_used()      how many times this person asked today (capped)
 *   brochure_ai_details()   the request: [['heading' => …, 'items' => […]], …]
 *   brochure_ai_shorten()   the Listing Leave-Behind's description, shortened
 *                           to fit its Back page (Nikki, 2026-12-14: "AI
 *                           Assistant available to shorten description as
 *                           necessary"); the same daily count
 *
 * Everything shared is inc/video_ai.php's: the client library (MH Send's
 * vendor folder), the key (ANTHROPIC_API_KEY in inc/db.php), the model and
 * effort, the listing's facts (video_listing_facts(): the public description
 * and details from the site's feed) and the refusal fallbacks. The rules of
 * the house voice and Fair Housing below are MH Send's inc/ai.php, rewritten
 * for short list items, as that file's are. A change to those rules is made
 * in all three.
 *
 * What goes to the model: the listing's PUBLIC remarks and details. Never an
 * agent's or a client's details. What comes back fills text boxes the agent
 * edits or clears; nothing is saved until they save the brochure.
 */
require_once __DIR__ . '/video_ai.php';
require_once __DIR__ . '/designs.php';

const BROCHURE_AI_DAILY = 30;     // requests a day for each person (every one is a paid request)
const BROCHURE_AI_LISTS = 4;      // the Details page has four lists
const BROCHURE_AI_ITEMS = 6;      // items kept in one list
const BROCHURE_AI_ITEM_MAX = 44;  // characters of one item as it is kept (a list column is narrow)

const BROCHURE_AI_SYSTEM = <<<'TXT'
You write the Details page of a printed listing brochure for Mont Haus International Realty, a luxury real estate brokerage in the Colorado mountains (Aspen, Vail, Telluride and beyond). The page shows up to four short lists side by side, each under a small heading, in narrow columns. The broker will read what you write, change it and decide what to use.

Facts
- Use only the listing's description and details as given. Never add a feature, a room, a view, a distance, a figure, a brand, a date or a claim that is not there. When in doubt, leave it out.
- Keep every name and number exactly as the listing gives it.
- If the listing says little, write fewer lists and fewer items. One good list is better than four thin ones. Never pad.

Shape
- Two to four lists. Sort the facts the way this property suggests: by floor or level when the description walks through the home that way, otherwise by theme (for example the home, the kitchen, outdoors, the building or community, the land, the location).
- Each heading is one to three words, in title case, with no punctuation.
- Each list has three to six items. Each item is one fact in two to five words, 36 characters or fewer, sentence case, with no period at the end.
- Do not repeat a fact in two lists. Do not list the price or the address: other pages carry them.

Fair Housing
- Describe the property, the land, the views, the features and the location. Never describe who lives somewhere, who a home is "perfect for", or the character of a neighborhood's residents.
- Avoid words that suggest a preference for or against any group: family status, age, religion, race, national origin, disability, sex. Common traps: "family-friendly", "great for families", "safe neighborhood", "exclusive community", "walking distance", "master bedroom" (say "primary bedroom").

Voice
- Plain and exact. No exclamation marks, no emoji, no quotation marks. No em dashes; use a comma.
- Avoid stock real estate phrases: "nestled", "boasts", "stunning", "dream home", "hidden gem", "one of a kind", "luxury living".

Reply only in the JSON format requested.
TXT;

/** How many times this person has asked today; $add counts one more. One small file beside their saved designs ({d, n}), no table. */
function brochure_ai_used(array $ctx, bool $add = false): int {
    if (($dir = design_root($ctx)) === '') return 0;
    $f = dirname($dir) . '/brochure_ai.json';
    $j = json_decode((string)@file_get_contents($f), true);
    $n = (is_array($j) && ($j['d'] ?? '') === date('Y-m-d')) ? (int)($j['n'] ?? 0) : 0;
    if ($add) { $n++; @file_put_contents($f, json_encode(['d' => date('Y-m-d'), 'n' => $n]), LOCK_EX); @chmod($f, 0664); }
    return $n;
}

/**
 * The request. $facts is video_listing_facts(). Returns up to four lists,
 * [['heading' => string, 'items' => [string, …]], …]. Throws RuntimeException
 * with a message fit to show.
 */
function brochure_ai_details(array $facts): array {
    if (!video_ai_enabled()) throw new RuntimeException('Writing from the listing is not switched on.');
    if ($facts['remarks'] === '' && count($facts['details']) < 3) throw new RuntimeException('This listing has no description in the feed to draw on.');

    $lines = [];
    foreach ($facts['details'] as $k => $v) $lines[] = "- $k: $v";
    $prompt = "The listing's details:\n" . implode("\n", $lines) . "\n\n"
        . ($facts['remarks'] !== '' ? "The listing's public description:\n" . $facts['remarks'] . "\n\n" : "The listing has no written description: write from the details alone, and keep it short.\n\n")
        . 'Write the lists for the Details page. Return {"lists": [{"heading": ..., "items": [...]}, ...]} with two to four lists.';
    $schema = ['type' => 'object', 'properties' => ['lists' => ['type' => 'array', 'items' => ['type' => 'object',
        'properties' => ['heading' => ['type' => 'string'], 'items' => ['type' => 'array', 'items' => ['type' => 'string']]],
        'required' => ['heading', 'items'], 'additionalProperties' => false]]],
        'required' => ['lists'], 'additionalProperties' => false];

    require_once video_ai_autoload();
    @set_time_limit(180);
    try {
        $client = new \Anthropic\Client(apiKey: (string)ANTHROPIC_API_KEY, baseUrl: defined('MH_AI_BASE_URL') ? (string)MH_AI_BASE_URL : null, requestOptions: ['timeout' => 150.0, 'maxRetries' => 2]);
        // The beta endpoint, for server-side fallbacks, as inc/video_ai.php does.
        $message = $client->beta->messages->create(
            maxTokens: 16000,
            messages: [['role' => 'user', 'content' => $prompt]],
            model: VIDEO_AI_MODEL,
            system: BROCHURE_AI_SYSTEM,
            outputConfig: ['effort' => VIDEO_AI_EFFORT, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );
    } catch (\Anthropic\Core\Exceptions\AuthenticationException | \Anthropic\Core\Exceptions\PermissionDeniedException $e) {
        error_log('brochure_ai: key refused: ' . $e->getMessage());
        throw new RuntimeException('Writing from the listing is not set up correctly: the API key was refused. Please tell the marketing team.');
    } catch (\Anthropic\Core\Exceptions\RateLimitException | \Anthropic\Core\Exceptions\OverloadedException $e) {
        throw new RuntimeException('The writing assistant is busy right now. Try again in a minute.');
    } catch (\Anthropic\Core\Exceptions\APIConnectionException $e) {
        throw new RuntimeException('The writing assistant could not be reached. Try again in a minute.');
    } catch (\Anthropic\Core\Exceptions\APIStatusException $e) {
        error_log('brochure_ai: ' . get_class($e) . ': ' . $e->getMessage());
        throw new RuntimeException('The writing assistant returned an error. It has been logged; try again, or type the lists by hand.');
    }
    error_log(sprintf('brochure_ai: details, %d tokens in, %d out, %s', (int)$message->usage->inputTokens, (int)$message->usage->outputTokens, (string)$message->stopReason));

    if ($message->stopReason === 'refusal') throw new RuntimeException('The writing assistant declined that request. Type the lists by hand.');
    $text = '';
    foreach ($message->content as $block) if ($block->type === 'text') { $text = $block->text; break; }
    $data = json_decode($text, true);
    if ($message->stopReason === 'max_tokens' || !is_array($data) || !is_array($data['lists'] ?? null)) throw new RuntimeException('The answer came back incomplete. Try again.');

    // House rules applied to whatever came back: one line each, no em dash, no closing period, no quotation marks, the lengths kept.
    $clean = function ($s, int $max): string {
        $s = trim(preg_replace('/\s+/u', ' ', is_string($s) ? $s : ''));
        $s = preg_replace(['/\s*\x{2014}\s*/u', '/\s+\x{2013}\s+/u'], ', ', $s);
        return mb_substr(rtrim(trim($s, " \"\u{201C}\u{201D}"), '.!'), 0, $max);
    };
    $out = [];
    foreach ($data['lists'] as $l) {
        if (!is_array($l) || count($out) >= BROCHURE_AI_LISTS) continue;
        $items = array_slice(array_values(array_filter(array_map(fn($i) => $clean($i, BROCHURE_AI_ITEM_MAX), (array)($l['items'] ?? [])), 'strlen')), 0, BROCHURE_AI_ITEMS);
        if ($items) $out[] = ['heading' => $clean($l['heading'] ?? '', 30), 'items' => $items];
    }
    if (!$out) throw new RuntimeException('The answer was not in the expected form. Try again.');
    return $out;
}

const BROCHURE_AI_SHORTEN_SYSTEM = <<<'TXT'
You shorten the description of a property listing so it fits a printed leave-behind for Mont Haus International Realty, a luxury real estate brokerage in the Colorado mountains (Aspen, Vail, Telluride and beyond). The broker will read what you write, change it and decide what to use.

Facts
- Use only what the description says. Never add a feature, a room, a view, a distance, a figure, a brand, a date or a claim that is not there.
- Keep every name and number you keep exactly as given. Keep what matters most to a buyer: the kind of home, its rooms and size, its setting and views, what was renovated, what the building or land offers. Drop repetition, filler and the least important details first.
- Do not state the price or the address: the page carries them.

Shape
- Plain prose in full sentences, one to three paragraphs, a blank line between paragraphs. No lists, no headings.
- Stay within the character limit you are given, counting spaces. Use most of it: do not cut more than you need to.
- If the description already fits, return it with only the fixes these rules ask for.

Fair Housing
- Describe the property, the land, the views, the features and the location. Never describe who lives somewhere, who a home is "perfect for", or the character of a neighborhood's residents.
- Avoid words that suggest a preference for or against any group: family status, age, religion, race, national origin, disability, sex. Common traps: "family-friendly", "great for families", "safe neighborhood", "exclusive community", "walking distance", "master bedroom" (say "primary bedroom").

Voice
- Keep the description's own voice where it is plain. No exclamation marks, no emoji. No em dashes; use a comma or a period.
- Do not add stock real estate phrases: "nestled", "boasts", "stunning", "dream home", "hidden gem", "one of a kind", "luxury living".

Reply only in the JSON format requested.
TXT;

/**
 * The description in $max characters or fewer. Throws RuntimeException with a
 * message fit to show.
 */
function brochure_ai_shorten(string $text, int $max): string {
    if (!video_ai_enabled()) throw new RuntimeException('Shortening is not switched on.');
    $text = trim(mb_substr($text, 0, 6000));
    $max  = max(300, min(4000, $max));
    if ($text === '') throw new RuntimeException('There is no description to shorten.');
    $prompt = "The description:\n" . $text . "\n\nShorten it to " . $max . ' characters or fewer, counting spaces. Return {"text": ...}.';
    $schema = ['type' => 'object', 'properties' => ['text' => ['type' => 'string']], 'required' => ['text'], 'additionalProperties' => false];

    require_once video_ai_autoload();
    @set_time_limit(180);
    try {
        $client = new \Anthropic\Client(apiKey: (string)ANTHROPIC_API_KEY, baseUrl: defined('MH_AI_BASE_URL') ? (string)MH_AI_BASE_URL : null, requestOptions: ['timeout' => 150.0, 'maxRetries' => 2]);
        $message = $client->beta->messages->create(
            maxTokens: 16000,
            messages: [['role' => 'user', 'content' => $prompt]],
            model: VIDEO_AI_MODEL,
            system: BROCHURE_AI_SHORTEN_SYSTEM,
            outputConfig: ['effort' => VIDEO_AI_EFFORT, 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );
    } catch (\Anthropic\Core\Exceptions\AuthenticationException | \Anthropic\Core\Exceptions\PermissionDeniedException $e) {
        error_log('brochure_ai: key refused: ' . $e->getMessage());
        throw new RuntimeException('Shortening is not set up correctly: the API key was refused. Please tell the marketing team.');
    } catch (\Anthropic\Core\Exceptions\RateLimitException | \Anthropic\Core\Exceptions\OverloadedException $e) {
        throw new RuntimeException('The writing assistant is busy right now. Try again in a minute.');
    } catch (\Anthropic\Core\Exceptions\APIConnectionException $e) {
        throw new RuntimeException('The writing assistant could not be reached. Try again in a minute.');
    } catch (\Anthropic\Core\Exceptions\APIStatusException $e) {
        error_log('brochure_ai: ' . get_class($e) . ': ' . $e->getMessage());
        throw new RuntimeException('The writing assistant returned an error. It has been logged; try again, or shorten it by hand.');
    }
    error_log(sprintf('brochure_ai: shorten to %d, %d tokens in, %d out, %s', $max, (int)$message->usage->inputTokens, (int)$message->usage->outputTokens, (string)$message->stopReason));

    if ($message->stopReason === 'refusal') throw new RuntimeException('The writing assistant declined that request. Shorten it by hand.');
    $out = '';
    foreach ($message->content as $block) if ($block->type === 'text') { $out = $block->text; break; }
    $data = json_decode($out, true);
    if ($message->stopReason === 'max_tokens' || !is_array($data) || !is_string($data['text'] ?? null)) throw new RuntimeException('The answer came back incomplete. Try again.');

    // House rules applied to whatever came back: no em dash, tidy spacing and paragraphs, and never over the length asked for.
    $s = str_replace("\r", '', $data['text']);
    $s = preg_replace(['/[ \t]*\x{2014}[ \t]*/u', '/[ \t]+\x{2013}[ \t]+/u'], ', ', $s);
    $s = trim(preg_replace(['/[ \t]+/u', '/ ?\n ?/u', '/\n{3,}/'], [' ', "\n", "\n\n"], $s));
    if (mb_strlen($s) > $max) {   // cut at the end of a sentence
        $c = mb_substr($s, 0, $max);
        $end = max((int)mb_strrpos($c, '. '), (int)mb_strrpos($c, ".\n"));
        $s = rtrim($end > $max * .5 ? mb_substr($c, 0, $end + 1) : $c);
    }
    if ($s === '') throw new RuntimeException('The answer was not in the expected form. Try again.');
    return $s;
}
