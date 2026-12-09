-- =====================================================================================
-- MIGRATION 003: Open Play events created by players
-- =====================================================================================
-- Run AFTER 002_open_play_and_gcash.sql.
-- New installs do not need this: database/schema.sql already has everything.
--
-- BEFORE running: phpMyAdmin > pickleball > Export > Go (keep the backup file).
--
-- Safe to run more than once ("IF NOT EXISTS" skips anything already there).
-- Written for MariaDB, the database that comes with XAMPP.
-- Nothing is deleted. Existing tournaments stay Court Admin tournaments (organizer_id = NULL).
--
-- How a player event is stored (no new tables, the Open Play tables are reused):
--   tournaments.organizer_id    = the player who created it (NULL = created by the Court Admin)
--   tournaments.reservation_id  = the organizer's court booking in `reservations`
--                                 (normal pricing, payment and Court Admin verification)
--   tournament_courts           = the one court of that booking
--   tournament_registrations    = players who joined; their fee is paid to the ORGANIZER
-- =====================================================================================

USE pickleball;


-- ---------- New tournament columns ----------

ALTER TABLE tournaments
  ADD COLUMN IF NOT EXISTS organizer_id           INT          NULL AFTER venue_id,
  ADD COLUMN IF NOT EXISTS reservation_id         INT          NULL AFTER organizer_id,
  ADD COLUMN IF NOT EXISTS skill_level            ENUM('all','beginner','intermediate','advanced') NOT NULL DEFAULT 'all' AFTER `description`,
  ADD COLUMN IF NOT EXISTS contact_info           VARCHAR(255) NULL AFTER skill_level,
  ADD COLUMN IF NOT EXISTS organizer_gcash_name   VARCHAR(100) NULL AFTER registration_deadline,
  ADD COLUMN IF NOT EXISTS organizer_gcash_number VARCHAR(11)  NULL AFTER organizer_gcash_name;


-- ---------- Indexes and links ----------

ALTER TABLE tournaments
  ADD INDEX IF NOT EXISTS tournament_organizer (organizer_id),
  ADD UNIQUE INDEX IF NOT EXISTS uq_tournament_reservation (reservation_id);

-- Foreign keys: the old one (if any) is dropped first so the file can run again safely.
ALTER TABLE tournaments DROP FOREIGN KEY IF EXISTS fk_tournaments_organizer;
ALTER TABLE tournaments DROP FOREIGN KEY IF EXISTS fk_tournaments_reservation;

ALTER TABLE tournaments
  ADD CONSTRAINT fk_tournaments_organizer   FOREIGN KEY (organizer_id)   REFERENCES users(id),
  ADD CONSTRAINT fk_tournaments_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id);
