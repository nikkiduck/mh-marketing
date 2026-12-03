-- ad_months_v3_qty.sql
-- STATUS: run 2026-12-03 (Nikki, TablePlus; checked: marketing_ad_buys.qty is there, 1 on every position)
--
-- Advertising by month: a position can be bought more than once (Nikki,
-- 2026-12-02: "I'd like to be able to say 'x 2' for something like the footer
-- where we have two rotations"). advertising.php shows a "How many" box on
-- Buys once this has run, and the position then reads "$750 per month x 2".
-- The rate stays the price of ONE.
--
-- One new column, 1 for every position. No ad and no bill is changed; she
-- types 2 on the position herself.
-- Run after ad_months_v2_week.sql (run 2026-12-02).

ALTER TABLE marketing_ad_buys
  ADD COLUMN qty TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER rate;
