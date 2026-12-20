-- ============================================================================
--  users_role_coordinator.sql — the Social Media Coordinator role (2026-12-20)
--
--  STATUS: not run
--
--  Adds 'coordinator' to users.role: staff who have the portal's Templates,
--  Market Report and Brand Tools for the one account their login is linked to
--  (an agent's or a team's), and no other page (inc/auth.php,
--  COORDINATOR_PAGES).
--
--  Safe to run before OR after the code is deployed: until it has run, Portal
--  Users does not offer the role (it reads the column's values first), and
--  nobody holds it. Existing values keep their positions, so no row changes.
--
--  Run against dbmarketing_monthaus, as master.
-- ============================================================================

ALTER TABLE users
  MODIFY COLUMN role ENUM('agent','admin','super_admin','coordinator') NOT NULL DEFAULT 'agent';

-- Verify: the type lists four values, and nobody's role is blank.
SHOW COLUMNS FROM users LIKE 'role';
SELECT role, COUNT(*) FROM users GROUP BY role;
