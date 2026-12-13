-- hot_sheets_area_southeast.sql (2026-12-13): the website's area "Southern
-- Colorado" is "Southeast Colorado" (Nikki), so its key changed from
-- southern-colorado to southeast-colorado. Run once, after the website's
-- rename is live. Checked 2026-12-13: 5 subscribers, 30 send rows, 2 listings.

-- 1. The subscribers who have the area keep it.
UPDATE hs_subscribers
   SET areas = REPLACE(areas, '"southern-colorado"', '"southeast-colorado"')
 WHERE areas LIKE '%"southern-colorado"%';

-- 2. The record of what was sent, so the history reads as one area.
UPDATE hs_sends SET area_key = 'southeast-colorado' WHERE area_key = 'southern-colorado';

-- 3. The listings' stamp (the hourly sync writes it too) and pocket listings.
UPDATE hs_listing_state   SET area_key = 'southeast-colorado', area = 'Southeast Colorado' WHERE area_key = 'southern-colorado';
UPDATE hs_manual_listings SET area_key = 'southeast-colorado' WHERE area_key = 'southern-colorado';

-- 4. Noah Sathre's service area text, shown on his page.
UPDATE marketing_intakes
   SET service_area = 'Colorado Springs and Southeast Colorado'
 WHERE slug = 'noah-sathre' AND service_area = 'Colorado Springs and Southern Colorado';

-- Check: each of these returns 0.
SELECT COUNT(*) FROM hs_subscribers   WHERE areas LIKE '%southern-colorado%';
SELECT COUNT(*) FROM hs_sends         WHERE area_key = 'southern-colorado';
SELECT COUNT(*) FROM hs_listing_state WHERE area_key = 'southern-colorado';
