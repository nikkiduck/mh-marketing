-- STATUS: run (2026-11-29; the three tables confirmed on the live database)
--
-- approvals_v1.sql — creative sent to an agent for approval (Nikki, 2026-11-29).
--
-- An admin uploads one or more files (a GIF ad, a print PDF, a brochure) for
-- an agent or a team on approvals.php, adds notes and presses Send for
-- Approval. The agent gets an email from the sender, opens
-- portal/approvals.php, and answers Approved or Not Approved with notes; the
-- sender is emailed the answer. A Not Approved is followed by a new round on
-- the SAME item, so the earlier versions and notes stay with it.
--
--   approvals         one row per piece of creative; status and round are
--                     where it stands NOW
--   approval_files    the files, each tagged with the round it belongs to. A
--                     file carried into the next round is a second row naming
--                     the same stored file (inc/approvals.php removes the
--                     stored file only when no row names it any more)
--   approval_events   what happened, in order: sent, reminder, taken back,
--                     approved, changes; each with the notes written then
--
-- Files live in CREATIVES_DIR like every other creative (inc/creatives.php),
-- served by creative.php?approval_file= (admin) and
-- portal/asset.php?approval_file= (the owning account and its team members).
--
-- Times are stored in UTC (MySQL's clock); the pages print Mountain time.
--
-- CREATE TABLE IF NOT EXISTS is standard MySQL (the rule is only about ALTER).
-- Run once, as the master user. Check after:
--   SHOW COLUMNS FROM approvals;         -- 16 rows
--   SHOW COLUMNS FROM approval_files;    -- 9 rows
--   SHOW COLUMNS FROM approval_events;   -- 9 rows

CREATE TABLE IF NOT EXISTS approvals (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  intake_id      INT UNSIGNED NOT NULL COMMENT 'marketing_intakes.id: the agent (or team) it is for',
  title          VARCHAR(200) NOT NULL,
  notes          TEXT NULL COMMENT 'the sender''s notes for the current round',
  round          SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  status         ENUM('draft','sent','approved','changes') NOT NULL DEFAULT 'draft',
  recipients     VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'a team: the member intake ids ticked to get the email, comma separated',
  sent_at        DATETIME NULL COMMENT 'the current round',
  sent_by        INT UNSIGNED NULL COMMENT 'users.id: who the agent is told to call, and who is emailed the answer',
  decided_at     DATETIME NULL,
  decided_by     INT UNSIGNED NULL COMMENT 'users.id',
  decided_name   VARCHAR(200) NOT NULL DEFAULT '',
  decision_notes TEXT NULL,
  created_by     INT UNSIGNED NULL COMMENT 'users.id',
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_approvals_intake (intake_id, status),
  KEY idx_approvals_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS approval_files (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  approval_id INT UNSIGNED NOT NULL,
  round       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  file        VARCHAR(255) NOT NULL COMMENT 'stored name in CREATIVES_DIR',
  orig_name   VARCHAR(255) NOT NULL DEFAULT '',
  thumb       VARCHAR(255) NULL,
  bytes       INT UNSIGNED NOT NULL DEFAULT 0,
  sort_order  INT NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_approval_files (approval_id, round),
  KEY idx_approval_files_file (file)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS approval_events (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  approval_id INT UNSIGNED NOT NULL,
  round       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  kind        ENUM('sent','reminder','taken_back','approved','changes') NOT NULL,
  user_id     INT UNSIGNED NULL COMMENT 'users.id: who did it',
  who         VARCHAR(200) NOT NULL DEFAULT '' COMMENT 'their name then',
  notes       TEXT NULL COMMENT 'sent: the sender''s notes; approved / changes: the agent''s',
  detail      VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'sent / reminder: who was emailed and how it went',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_approval_events (approval_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
