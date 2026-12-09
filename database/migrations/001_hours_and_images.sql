-- =====================================================================================
-- MIGRATION 001: opening hours, overnight reservations, court logo and cover photo
-- =====================================================================================
-- For a database that has venues / courts / reservations but NOT yet the columns
-- venues.open_time ... and reservations.start_at / end_at.
-- New installs do not need this: database/schema.sql already has everything.
--
-- BEFORE running: phpMyAdmin > pickleball > Export > Go (keep the backup file).
--
-- Safe to run more than once ("IF NOT EXISTS" skips anything already there).
-- Written for MariaDB, the database that comes with XAMPP.
-- Nothing is deleted. Existing venues keep 6:00 AM - 10:00 PM with no maximum length.
-- =====================================================================================

USE pickleball;


-- ---------- Venues: logo, cover photo and opening hours ----------

ALTER TABLE venues
  ADD COLUMN IF NOT EXISTS profile_image     VARCHAR(255) NULL AFTER `description`,              -- court logo
  ADD COLUMN IF NOT EXISTS cover_image       VARCHAR(255) NULL AFTER profile_image,              -- cover photo
  ADD COLUMN IF NOT EXISTS open_time         TIME NOT NULL DEFAULT '06:00:00' AFTER night_price,
  ADD COLUMN IF NOT EXISTS close_time        TIME NOT NULL DEFAULT '22:00:00' AFTER open_time,   -- earlier than open_time = closes the next day
  ADD COLUMN IF NOT EXISTS open_24h          TINYINT(1) NOT NULL DEFAULT 0 AFTER close_time,     -- 1 = no fixed closing time
  ADD COLUMN IF NOT EXISTS max_booking_hours INT NULL AFTER open_24h;                            -- NULL = no limit


-- ---------- Reservations: real start and end date-time (end may be the next day) ----------

ALTER TABLE reservations
  ADD COLUMN IF NOT EXISTS start_at DATETIME NULL AFTER end_time,
  ADD COLUMN IF NOT EXISTS end_at   DATETIME NULL AFTER start_at;

-- Older reservations all start and end on the same day
UPDATE reservations
SET start_at = DATE_ADD(reservation_date, INTERVAL TIME_TO_SEC(start_time) SECOND),
    end_at   = DATE_ADD(reservation_date, INTERVAL TIME_TO_SEC(end_time)   SECOND)
WHERE start_at IS NULL OR end_at IS NULL;

ALTER TABLE reservations
  MODIFY start_at DATETIME NOT NULL,
  MODIFY end_at   DATETIME NOT NULL;

ALTER TABLE reservations
  ADD INDEX IF NOT EXISTS court_time (court_id, start_at, end_at);
