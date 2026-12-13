<?php
/**
 * Specialties (2026-12-12): the website's property collections an agent is
 * the go-to for. Ticked by an admin on the agent profile (agent.php; never on
 * the agent portal), sent in the roster feed as `specialties`, and shown on
 * monthaus.com/commercial, /equestrian and /ranch as the collection's
 * specialist. The keys are the site's MH_COLLECTIONS keys
 * (site webroot/_collections.php): a collection added there is added here.
 */
const MK_SPECIALTIES = [
    'commercial' => 'Commercial',
    'equestrian' => 'Equestrian',
    'ranch'      => 'Ranch',
];

/** The specialty keys stored for an agent (a JSON list), known keys only. */
function mk_specialties_decode(?string $json): array {
    $v = json_decode((string)$json, true);
    return is_array($v) ? array_values(array_intersect(array_keys(MK_SPECIALTIES), array_map('strval', $v))) : [];
}
