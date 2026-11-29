-- STATUS: run (2026-11-29; for_intake_id confirmed on the live database)
--
-- approvals_v2.sql — an approval recorded FOR a person (Nikki, 2026-11-29:
-- agents "will email or call me to discuss and then give me a verbal
-- approval"). On approvals.php each person still waiting has Mark approved;
-- the answer is kept as theirs, with who recorded it.
--
--   approval_events.for_intake_id   marketing_intakes.id of the person the
--                                   answer was recorded for; NULL for an
--                                   answer given on the portal (user_id is
--                                   then the person's own sign-in)
--
-- Until this has run, Mark approved is not shown and nothing else changes
-- (inc/approvals.php ap_can_record()).
--
-- Run once, as the master user. Check after:
--   SHOW COLUMNS FROM approval_events;   -- 10 rows

ALTER TABLE approval_events
  ADD COLUMN for_intake_id INT UNSIGNED NULL COMMENT 'marketing_intakes.id: the person an admin recorded this answer for; NULL = given on the portal' AFTER user_id;
