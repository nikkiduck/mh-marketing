-- users.send_access: MH Send for a Social Media Coordinator (Nikki, 2026-12-22:
-- "the ability for me to grant access to MH Send so they can help with B2Bs,
-- Blogs, and emails, but it shouldn't be included by default").
-- Ticked on Portal Users, on the coordinator's Edit form. 0 for everyone until
-- then, and only a coordinator's is ever read (agents and admins have MH Send
-- by their own rules). Run once, as master.

ALTER TABLE users
  ADD COLUMN send_access TINYINT(1) NOT NULL DEFAULT 0
  COMMENT 'a coordinator ticked for MH Send (users.php); sent to MH Send in the roster feed';

-- Check: the column is there and nobody has it yet.
SHOW COLUMNS FROM users LIKE 'send_access';
SELECT COUNT(*) AS ticked FROM users WHERE send_access = 1;
