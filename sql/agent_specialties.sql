-- agent_specialties.sql (2026-12-12): the website collections an agent is the
-- go-to for (commercial, equestrian, ranch), ticked by an admin on the agent
-- profile, as a JSON list. The roster feed sends it to the site as
-- `specialties`; monthaus.com/equestrian etc. show the agent as the specialist.
-- Megan Walz is Equestrian (Nikki, 2026-11-24): set here so the first feed
-- with the new key keeps her on the site's page.
-- Run once as master in TablePlus.
ALTER TABLE marketing_intakes
    ADD COLUMN specialties VARCHAR(255) NULL COMMENT 'JSON list of website collection keys this agent is the go-to for' AFTER fub_areas;
UPDATE marketing_intakes SET specialties = '["equestrian"]' WHERE slug = 'megan-walz';
