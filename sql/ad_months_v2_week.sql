-- ad_months_v2_week.sql
-- STATUS: run 2026-12-02 (Nikki, TablePlus; checked: sold_by has week, Impact $500 per week, Sticky Anchor $750)
--
-- Advertising by month: a position can be sold PER WEEK (Nikki, 2026-12-02:
-- "the Impact space is billed weekly, so let's add a per week option and I
-- put in the amount per week"). advertising.php offers "Per week" on Buys
-- once this has run; an ad in such a position is the amount per week times
-- the number of weeks typed for its month.
--
-- 1. One column's list of values gets one more.
-- 2. The Aspen Daily News prices she gave the same day: "Impact = $500/week;
--    current buy is full month. Sticky Anchor = $750/month. Leaderboard =
--    $1000/month" (Leaderboard already says $1,000).
--
-- No ad is changed: December's two Impact ads keep their $2,000 until each
-- is opened with Edit and saved, where it shows as 4 weeks at $500.
-- Run after ad_months_v1.sql (run 2026-12-02).

ALTER TABLE marketing_ad_buys
  MODIFY COLUMN sold_by ENUM('day','week','month') NOT NULL DEFAULT 'month';

UPDATE marketing_ad_buys SET sold_by = 'week', rate = 500.00
 WHERE id = 4 AND platform = 'aspen_daily' AND name = 'Impact';

UPDATE marketing_ad_buys SET rate = 750.00
 WHERE id = 6 AND platform = 'aspen_daily' AND name = 'Sticky Anchor';
