-- ============================================================================
--  offboard_sara_perkowski.sql — Sara Perkowski leaves Mont Haus (2026-12)
--
--  STATUS: not run
--
--  Run AFTER Offboard on her agent page (roster: archives her, takes her off
--  the website, stops her Hot Sheet emails). Offboard does not touch the two
--  things below. Checked 2026-12-20: user id 9, account (marketing_intakes) id
--  23, Weber Boxer Group = team id 8. She has no QR codes.
--
--  Run against dbmarketing_monthaus, as master.
-- ============================================================================

-- 1 ── Her sign-in. The portal already refuses an archived account; this
--      closes the login itself (see offboard_bonnie_scott.sql for why each).
UPDATE users
   SET is_active = 0, password = NULL, entra_object_id = NULL, sso_linked_at = NULL
 WHERE id = 9 AND email = 'sara.perkowski@monthaus.com';

-- 2 ── Off the Weber Boxer Group: Jonathan and Scott remain.
DELETE FROM team_members WHERE team_id = 8 AND member_id = 23;

-- 3 ── Verify. Expect is_active 0; then two members, Jonathan Boxer and Scott Weber.
SELECT id, email, role, is_active, entra_object_id FROM users WHERE id = 9;
SELECT tm.team_id, m.agent_name FROM team_members tm JOIN marketing_intakes m ON m.id = tm.member_id WHERE tm.team_id = 8;
