-- ad_months_v6_2x.sql
-- STATUS: run 2026-12-03 (Nikki, TablePlus; checked: want_2x is 1 on the three Vail Daily positions, is_2x is there and 0 on every file)
--
-- Advertising by month: the original and the 2x of each size (Nikki,
-- 2026-12-03: "the Vail Daily requires two sizes (desktop and mobile) for
-- the Marquee, 2x and original of all ... multiple downloads per spot").
-- Once this has run:
--   - Buys has an "Original and 2x" tick on each position;
--   - the art form of a ticked position has a second file box per size
--     ("970x250" and "970x250 2x");
--   - the paper's page shows one row per size with Original and 2x to
--     download, and one Target URL for the two.
-- Before it has run nothing on either page changes.
--
-- Two new columns, then the tick is set for the Vail Daily's positions
-- (she said "of all"). No ad, no file, no link and no bill is changed.
-- Run after ad_months_v5_update.sql (run 2026-12-03).

ALTER TABLE marketing_ad_buys
  ADD COLUMN want_2x TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'the paper wants the original and the 2x of each size' AFTER sizes;

ALTER TABLE marketing_campaign_assets
  ADD COLUMN is_2x TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'the 2x of the file with the same label in the same art (month ads only)' AFTER creative_id;

UPDATE marketing_ad_buys SET want_2x = 1 WHERE platform = 'vail_daily';
