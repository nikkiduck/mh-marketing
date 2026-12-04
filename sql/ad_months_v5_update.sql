-- ad_months_v5_update.sql
-- STATUS: run 2026-12-03 (Nikki, TablePlus; checked: marketing_ad_sheets.sent_ym, sent_keys and sent_note are there, empty for both papers)
--
-- Advertising by month: what a "Send to {paper}" pointed at (Nikki,
-- 2026-12-03: "I somehow need to indicate to the paper's recipient which
-- placement has been updated"). The Send form's ticks and note go in the
-- email without this. Once it has run, the paper's page shows them too:
-- "This update" at the top and an Updated tag on each ticked ad, until the
-- next send to that paper.
--
-- Three new columns beside the last send's time, all empty. No ad and no
-- bill is changed.
-- Run after ad_months_v4_send.sql (run 2026-12-03).

ALTER TABLE marketing_ad_sheets
  ADD COLUMN sent_ym   CHAR(7)       DEFAULT NULL COMMENT 'the month the last Send to {paper} was about' AFTER sent_at,
  ADD COLUMN sent_keys VARCHAR(1000) DEFAULT NULL COMMENT 'what it ticked: c{art id} or s{ad id}, comma between' AFTER sent_ym,
  ADD COLUMN sent_note VARCHAR(500)  DEFAULT NULL COMMENT 'the note typed with it' AFTER sent_keys;
