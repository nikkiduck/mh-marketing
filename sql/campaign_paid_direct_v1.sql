-- STATUS: NOT RUN (written 2026-12-08; waiting for Nikki)
--
-- ============================================================
-- campaign_paid_direct_v1.sql
--
-- "Paid directly by agent" on an ad or a membership (Nikki, 2026-12-08: "We
-- need to add the 'Paid directly by agent' option into the advertising, like
-- Collateral has. This way I have a record of an advertising buy, even if
-- they pay with their own CC"). The tick sits under Who Pays on the ad's form
-- (agent.php, Advertising tab) and on a month ad's Edit form (advertising.php),
-- and applies to the agent's share: the whole ad when Who Pays is Broker, the
-- Broker amount of a Split.
--
-- With it set, inc/financials.php reports that share as `direct` instead of
-- `broker`, exactly as for a collateral order (collateral_paid_direct_v1.sql):
-- it never reaches Due from agent on billing.php, the roster's balance marker
-- or an invoiced total, and it still shows as the agent's own spend.
--
-- Until this has been run, neither form shows the tick and nothing reads the
-- column (mk_column_exists), so the code can be deployed first.
--
-- Run once in TablePlus. No IF NOT EXISTS on ALTER TABLE here; re-running
-- errors with "Duplicate column name", which means it was already applied.
-- ============================================================

ALTER TABLE marketing_campaigns
  ADD COLUMN paid_direct TINYINT(1) NOT NULL DEFAULT 0 AFTER paid_mh_amount;

-- Check:
-- SHOW COLUMNS FROM marketing_campaigns LIKE 'paid_direct';   -- 1 row
-- SELECT COUNT(*) FROM marketing_campaigns WHERE paid_direct = 1;   -- 0 until an ad is ticked
