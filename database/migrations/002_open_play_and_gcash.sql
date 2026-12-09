-- =====================================================================================
-- MIGRATION 002: Open Play tournaments, GCash payment details, payment screenshots
-- =====================================================================================
-- Run AFTER 001_hours_and_images.sql.
-- New installs do not need this: database/schema.sql already has everything.
--
-- BEFORE running: phpMyAdmin > pickleball > Export > Go (keep the backup file).
--
-- Safe to run more than once ("IF NOT EXISTS" skips anything already there).
-- Written for MariaDB, the database that comes with XAMPP.
-- Nothing is deleted; new columns are empty (NULL) for existing rows.
-- =====================================================================================

USE pickleball;


-- ---------- 1. Venue GCash account (set by the Court Admin on My Court) ----------

ALTER TABLE venues
  ADD COLUMN IF NOT EXISTS gcash_name   VARCHAR(100) NULL AFTER max_booking_hours,
  ADD COLUMN IF NOT EXISTS gcash_number VARCHAR(11)  NULL AFTER gcash_name;          -- 09XXXXXXXXX


-- ---------- 2. GCash screenshot of a reservation payment (stored in uploads/payments/) ----------

ALTER TABLE reservations
  ADD COLUMN IF NOT EXISTS payment_proof VARCHAR(255) NULL AFTER payment_reference;


-- ---------- 3. Main Admin settings (admin_gcash_name, admin_gcash_number) ----------

CREATE TABLE IF NOT EXISTS settings (
  setting_key   VARCHAR(50)  NOT NULL PRIMARY KEY,
  setting_value VARCHAR(255) NULL,
  updated_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;


-- ---------- 4. Open Play tournaments of a venue ----------

CREATE TABLE IF NOT EXISTS tournaments (
  id                    INT AUTO_INCREMENT PRIMARY KEY,
  venue_id              INT           NOT NULL,
  name                  VARCHAR(150)  NOT NULL,
  description           TEXT          NULL,
  tournament_date       DATE          NOT NULL,
  start_time            TIME          NOT NULL,
  end_time              TIME          NOT NULL,
  start_at              DATETIME      NOT NULL,
  end_at                DATETIME      NOT NULL,
  registration_fee      DECIMAL(10,2) NOT NULL DEFAULT 0,
  max_participants      INT           NOT NULL,
  registration_deadline DATETIME      NOT NULL,
  registration_status   ENUM('open','closed')         NOT NULL DEFAULT 'open',
  status                ENUM('scheduled','cancelled') NOT NULL DEFAULT 'scheduled',
  created_at            TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  updated_at            TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX tournament_venue_time (venue_id, start_at),
  INDEX tournament_status_time (status, start_at),
  CONSTRAINT fk_tournaments_venue FOREIGN KEY (venue_id) REFERENCES venues(id)
) ENGINE=InnoDB;


-- ---------- 5. Courts used by a tournament (not bookable while it is scheduled) ----------

CREATE TABLE IF NOT EXISTS tournament_courts (
  tournament_id INT NOT NULL,
  court_id      INT NOT NULL,
  PRIMARY KEY (tournament_id, court_id),
  INDEX tournament_courts_court (court_id),
  CONSTRAINT fk_tc_tournament FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE,
  CONSTRAINT fk_tc_court      FOREIGN KEY (court_id)      REFERENCES courts(id)
) ENGINE=InnoDB;


-- ---------- 6. Player registrations (one per player per tournament) ----------

CREATE TABLE IF NOT EXISTS tournament_registrations (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  tournament_id     INT           NOT NULL,
  user_id           INT           NOT NULL,
  court_id          INT           NOT NULL,       -- preferred court
  amount            DECIMAL(10,2) NOT NULL DEFAULT 0,
  payment_method    ENUM('cash','gcash')            NOT NULL DEFAULT 'cash',
  payment_status    ENUM('paid','unpaid')           NOT NULL DEFAULT 'unpaid',
  payment_reference VARCHAR(50)   NULL,
  payment_proof     VARCHAR(255)  NULL,
  status            ENUM('registered','cancelled')  NOT NULL DEFAULT 'registered',
  registered_at     TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  cancelled_at      DATETIME      NULL,
  UNIQUE KEY uq_tournament_player (tournament_id, user_id),
  INDEX registration_court (court_id),
  INDEX registration_user (user_id),
  CONSTRAINT fk_tr_tournament FOREIGN KEY (tournament_id) REFERENCES tournaments(id),
  CONSTRAINT fk_tr_user       FOREIGN KEY (user_id)       REFERENCES users(id),
  CONSTRAINT fk_tr_court      FOREIGN KEY (court_id)      REFERENCES courts(id)
) ENGINE=InnoDB;
