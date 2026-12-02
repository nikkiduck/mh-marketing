-- ad_months_v1.sql
-- STATUS: run 2026-12-02 (Nikki, TablePlus; tables created 16:53 UTC)
--
-- Advertising by month (Nikki, 2026-12-02: "How can we overhaul the
-- advertising tracking in Marketing to make it easy and clear, both for
-- corporate and for agent ads?"; her answer to the plan: "Yes to all five").
-- advertising.php, inc/ad_months.php, ad_sheet.php.
--
-- What it adds:
--   marketing_ad_buys       a position bought at a paper: Vail Daily Marquee,
--                           sold per day on named weekdays, or by the month
--   marketing_ad_creatives  what ran in one account's part of a position, and
--                           when: replacing art ends one and starts the next,
--                           and both stay, each with its own link and clicks
--   marketing_ad_sheets     the private key of each paper's read-only page
--   marketing_campaigns     buy_id + ym: an ad that is one account's part of
--                           a position in one month. It stays an ordinary ad
--                           row, so Financials, Billing and the agent's
--                           portal read it exactly as before.
--   marketing_campaign_assets.creative_id   which creative a file belongs to
--
-- No existing row is changed. The page moves December's running ads onto
-- itself one at a time, when Nikki clicks Move here (it copies art files,
-- which SQL cannot do).
--
-- Run once, top to bottom, in TablePlus. The two ALTERs are not repeatable:
-- "Duplicate column name" on a second run means they are already in.
-- Check afterwards:  SHOW COLUMNS FROM marketing_campaigns LIKE 'buy_id';

CREATE TABLE IF NOT EXISTS marketing_ad_buys (
  id           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  platform     VARCHAR(50)   NOT NULL COMMENT 'the paper, as marketing_campaigns.platform: vail_daily, aspen_daily',
  name         VARCHAR(120)  NOT NULL COMMENT 'the position: Marquee, Run of Site, Parallax',
  sold_by      ENUM('day','month') NOT NULL DEFAULT 'month',
  weekdays     VARCHAR(20)   DEFAULT NULL COMMENT 'day: the days it runs, 0=Sun..6=Sat: 3,6',
  rate         DECIMAL(10,2) DEFAULT NULL COMMENT 'day: a day. month: the whole position a month',
  impressions  INT UNSIGNED  DEFAULT NULL COMMENT 'month: impressions bought a month, when it is sold that way',
  sizes        VARCHAR(255)  DEFAULT NULL COMMENT 'the files an ad here needs: 970x250, 320x50',
  sort_order   INT           NOT NULL DEFAULT 0,
  is_active    TINYINT(1)    NOT NULL DEFAULT 1,
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_adbuy_platform (platform)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS marketing_ad_creatives (
  id           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  campaign_id  INT UNSIGNED  NOT NULL COMMENT 'the month ad it ran in',
  name         VARCHAR(160)  DEFAULT NULL COMMENT 'what the ad is: Simba Run, Long Lat brand ad',
  link         VARCHAR(500)  DEFAULT NULL COMMENT 'where it goes, as typed; each file carries its own tagged copy',
  run_from     DATE          DEFAULT NULL COMMENT 'NULL = from the first of the month',
  run_to       DATE          DEFAULT NULL COMMENT 'NULL = to the end of the month',
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_adcreative_campaign (campaign_id),
  CONSTRAINT fk_adcreative_campaign FOREIGN KEY (campaign_id) REFERENCES marketing_campaigns (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS marketing_ad_sheets (
  platform     VARCHAR(50)   NOT NULL,
  token        CHAR(32)      NOT NULL,
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (platform),
  UNIQUE KEY uq_adsheet_token (token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE marketing_campaigns
  ADD COLUMN buy_id         INT UNSIGNED DEFAULT NULL COMMENT 'marketing_ad_buys.id: this ad is one account''s part of that position in month ym',
  ADD COLUMN ym             CHAR(7)      DEFAULT NULL COMMENT 'YYYY-MM, with buy_id',
  ADD COLUMN copied_from_id INT UNSIGNED DEFAULT NULL COMMENT 'the month ad this one was copied forward from',
  ADD KEY idx_campaign_ym_buy (ym, buy_id);

ALTER TABLE marketing_campaign_assets
  ADD COLUMN creative_id INT UNSIGNED DEFAULT NULL COMMENT 'marketing_ad_creatives.id; NULL on an ad that is not a month ad',
  ADD KEY idx_asset_creative (creative_id);

-- The positions to start with (Nikki, 2026-12-02). A rate left empty here is
-- one her buys sheet has and this file's writer did not: type it on
-- Advertising > Buys. Everything here can be changed there.
INSERT INTO marketing_ad_buys (platform, name, sold_by, weekdays, rate, impressions, sizes, sort_order) VALUES
  ('vail_daily',  'Marquee',       'day',   '3,6', 150.00,  NULL,   '970x250, 320x50',                                   10),
  ('vail_daily',  'Run of Site',   'month', NULL,  NULL,    100000, '300x250, 320x50, 320x100, 728x90, 970x90, 970x250', 20),
  ('vail_daily',  'Parallax',      'month', NULL,  1360.00, 80000,  'Foreground, Background',                            30),
  ('aspen_daily', 'Impact',        'month', NULL,  2000.00, NULL,   NULL,                                                10),
  ('aspen_daily', 'Leaderboard',   'month', NULL,  1000.00, NULL,   NULL,                                                20),
  ('aspen_daily', 'Sticky Anchor', 'month', NULL,  NULL,    NULL,   NULL,                                                30);
