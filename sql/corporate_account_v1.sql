-- STATUS: already run (2026-12-01, by Nikki in TablePlus; the account is id 41; checked from the server the same day)
--
-- ============================================================
-- corporate_account_v1.sql
--
-- A place for the company's own ads and collateral (Nikki, 2026-11-30: "Do I
-- have a spot in my Admin Marketing Portal to manage Corporate ads and
-- collateral? ... especially for creating UTM target URLs for Corporate
-- digital ads and managing creative"). Until now every ad, order and tagged
-- link belonged to an agent or a team.
--
-- One account row of a new type, 'corporate'. Admin Home's "Corporate
-- Marketing" card (corporate.php) opens it on agent.php with the Ads,
-- Collateral, Financials, Assets and Notes tabs. It is not an agent:
-- mk_agents_only_sql() already keeps anything but 'agent' out of the roster
-- feed, MLS matching, Hot Sheets and the Pipeline, and the places that leave
-- staff out (the roster, Billing, the invoice split, Portal Users, the agent
-- portal, shared ads) leave it out too. Everything on it is paid by Mont Haus.
--
-- Until this has been run the card is not shown and nothing reads the type
-- (mk_enum_has), so the code can be deployed first.
--
-- Run once in TablePlus, both statements. The INSERT adds the account only
-- if there is none, so running it twice does not make two.
-- ============================================================

ALTER TABLE marketing_intakes
  MODIFY COLUMN entity_type ENUM('agent','team','staff','corporate') NOT NULL DEFAULT 'agent';

INSERT INTO marketing_intakes (agent_name, entity_type, initials, intake_date, status, is_active)
SELECT 'Mont Haus Corporate', 'corporate', 'MH', CURDATE(), 'active', 1
  FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM marketing_intakes WHERE entity_type = 'corporate');

-- Check:
-- SELECT id, agent_name, entity_type, status, is_active FROM marketing_intakes WHERE entity_type = 'corporate';   -- 1 row
