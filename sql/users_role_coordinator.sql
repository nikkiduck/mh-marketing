-- ============================================================================
--  users_role_coordinator.sql — the Social Media Coordinator role (2026-12-20)
--
--  STATUS: not run
--
--  1. Adds 'coordinator' to users.role: staff who have the portal's Templates,
--     Market Report and Brand Tools for the account their login is linked to
--     (an agent's or a team's), and no other page (inc/auth.php,
--     COORDINATOR_PAGES).
--  2. Adds coordinator_accounts: the OTHER accounts a coordinator works for,
--     ticked on Portal Users under "Also works for" (Nikki, 2026-12-21: "we
--     may offer his services to other agents"). Empty until one is ticked.
--
--  Safe to run before OR after the code is deployed: until it has run, Portal
--  Users does not offer the role (it reads the column's values first), and
--  nobody holds it. Existing values keep their positions, so no row changes.
--
--  Run against dbmarketing_monthaus, as master.
-- ============================================================================

ALTER TABLE users
  MODIFY COLUMN role ENUM('agent','admin','super_admin','coordinator') NOT NULL DEFAULT 'agent';

CREATE TABLE coordinator_accounts (
  user_id    INT UNSIGNED NOT NULL COMMENT 'users.id, role = coordinator',
  intake_id  INT UNSIGNED NOT NULL COMMENT 'marketing_intakes.id: an agent or a team they also work for',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, intake_id),
  KEY idx_ca_intake (intake_id),
  CONSTRAINT fk_ca_user   FOREIGN KEY (user_id)   REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_ca_intake FOREIGN KEY (intake_id) REFERENCES marketing_intakes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Verify: the type lists four values, nobody's role is blank, and the new table is there and empty.
SHOW COLUMNS FROM users LIKE 'role';
SELECT role, COUNT(*) FROM users GROUP BY role;
SELECT COUNT(*) FROM coordinator_accounts;
