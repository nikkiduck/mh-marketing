<?php
/**
 * ad_listing_info.php — a listing's details for the Digital Ads page's
 * Listing Info window (Nikki, 2026-11-29: "a Listing Info button that opens a
 * modal with the details I can reference and copy as needed"). GET
 * ?listing=<market|listing key> → JSON {address, specs, price, description,
 * url}; the description is the public remarks, asked of the site. Super
 * admin only. See ads_listing_info() in inc/ads.php.
 */
require_once __DIR__ . '/inc/ads.php';

$ctx = plan_gate($conn);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$l = plan_listing($conn, (string)($_GET['listing'] ?? ''));
if (!$l) { http_response_code(404); echo json_encode(['error' => 'That listing is not in the feed.']); exit; }
echo json_encode(ads_listing_info($l), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
