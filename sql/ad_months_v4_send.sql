-- ad_months_v4_send.sql
-- STATUS: run 2026-12-03 (Nikki, TablePlus; checked: marketing_ad_sheets.send_to and sent_at are there, empty for both papers)
--
-- Advertising by month: "Send to {paper}" (Nikki, 2026-12-03: "a button to
-- 'Send to {paper name}' that sends an email saying 'Mont Haus digital ads
-- updated' with the updated date/time and a button for them to access their
-- page"). The button works without this. Once it has run, advertising.php
-- remembers who each paper's email goes to and shows when it was last sent.
--
-- Two new columns on the table that holds each paper's page key, both empty.
-- No ad and no bill is changed.
-- Run after ad_months_v3_qty.sql (run 2026-12-03).

ALTER TABLE marketing_ad_sheets
  ADD COLUMN send_to VARCHAR(500) DEFAULT NULL COMMENT 'who at the paper gets Send to {paper}: addresses, comma between' AFTER token,
  ADD COLUMN sent_at DATETIME     DEFAULT NULL COMMENT 'UTC: when Send to {paper} last went' AFTER send_to;
