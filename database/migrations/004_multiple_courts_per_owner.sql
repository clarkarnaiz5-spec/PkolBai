-- =====================================================================================
-- MIGRATION 004: one Court Admin (court owner) can own and manage MANY pickleball courts
-- =====================================================================================
-- Run AFTER 003_player_open_play.sql.
-- New installs do not need this: database/schema.sql already has everything.
--
-- BEFORE running: phpMyAdmin > pickleball > Export > Go (keep the backup file).
--
-- What changes
--   Before: users.venue_id linked a Court Admin to ONE venue (UNIQUE, so one venue per account).
--   After:  venues.owner_id links every venue to the Court Admin who owns it, so one account
--           can own any number of venues. Each venue keeps its OWN prices, opening hours,
--           GCash account, monthly system payments (venue_payments), publication status
--           (venues.status) and suspension (venues.system_status) - nothing is shared.
--
-- Steps
--   1. Add venues.owner_id (+ index + foreign key to users).
--   2. Copy every existing Court Admin -> venue link into venues.owner_id.
--   3. Remove the old users.venue_id link (its data now lives in venues.owner_id).
--
-- Nothing else is touched: venues, courts, reservations, tournaments, registrations and
-- payments keep their ids and rows, so every existing record stays connected to the same venue.
--
-- Safe to run more than once ("IF NOT EXISTS" / "IF EXISTS", and step 2 only runs while the
-- old column still exists). Written for MariaDB, the database that comes with XAMPP.
-- =====================================================================================

USE pickleball;


-- ---------- 1. Owner of each venue ----------

ALTER TABLE venues
  ADD COLUMN IF NOT EXISTS owner_id INT NULL AFTER id;              -- Court Admin who owns this venue

ALTER TABLE venues
  ADD INDEX IF NOT EXISTS venue_owner (owner_id);

ALTER TABLE venues DROP FOREIGN KEY IF EXISTS fk_venues_owner;
ALTER TABLE venues
  ADD CONSTRAINT fk_venues_owner FOREIGN KEY (owner_id) REFERENCES users(id);


-- ---------- 2. Copy the existing Court Admin -> venue links ----------
-- Runs only while users.venue_id still exists (the first time this file is imported).

SET @has_old_link := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'venue_id'
);
SET @copy_sql := IF(@has_old_link > 0,
  'UPDATE venues v
     JOIN users u ON u.venue_id = v.id AND u.role = ''court_admin''
      SET v.owner_id = u.id
    WHERE v.owner_id IS NULL',
  'DO 0');
PREPARE copy_owner FROM @copy_sql;
EXECUTE copy_owner;
DEALLOCATE PREPARE copy_owner;


-- ---------- 3. Remove the old one-venue-per-account link ----------

ALTER TABLE users DROP FOREIGN KEY IF EXISTS fk_users_venue;
ALTER TABLE users DROP INDEX IF EXISTS uq_users_venue;
ALTER TABLE users DROP COLUMN IF EXISTS venue_id;


-- ---------- Check (optional) ----------
-- Venues without an owner after this migration had no Court Admin before it either.
-- Assign one on Main Admin > Courts > Manage > Court Owner.
--   SELECT id, name FROM venues WHERE owner_id IS NULL;
