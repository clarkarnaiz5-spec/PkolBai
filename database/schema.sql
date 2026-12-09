-- =====================================================================================
-- Pickleball Court Scheduling System - database structure (fresh install)
-- =====================================================================================
-- Import order for a NEW install (phpMyAdmin > Import):
--   1. database/schema.sql   (this file: database + tables)
--   2. database/seed.sql     (the first Main Admin account)
--
-- Already have a working database? Do NOT import this file - it would fail on the
-- existing tables. Use the files in database/migrations/ instead (see README.md).
--
-- Tables, grouped by purpose:
--   Accounts & venues : users, venues (owner_id = the Court Admin who owns it), courts
--   Bookings          : reservations
--   Open Play         : tournaments (Court Admin or player events), tournament_courts,
--                       tournament_registrations
--   Main Admin        : venue_payments (monthly system fee), settings
-- =====================================================================================

CREATE DATABASE IF NOT EXISTS pickleball CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pickleball;


-- -------------------------------------------------------------------------------------
-- All accounts: the Main Admin, Court Admins (court owners) and players.
-- A Court Admin owns venues through venues.owner_id (one account, any number of venues).
-- -------------------------------------------------------------------------------------
CREATE TABLE users (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(100) NOT NULL,
  email          VARCHAR(150) NOT NULL UNIQUE,
  password       VARCHAR(255) NOT NULL,
  role           ENUM('admin','court_admin','user') NOT NULL DEFAULT 'user',
  contact_number VARCHAR(30)  NOT NULL,
  status         ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at     TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  INDEX (role, status)
) ENGINE=InnoDB;


-- -------------------------------------------------------------------------------------
-- A registered pickleball venue, e.g. "ARD". Prices are per hour and apply to every
-- court of the venue. Everything here belongs to THIS venue only (prices, hours, GCash,
-- publication, suspension), so one owner's venues never affect each other.
--   owner_id      = the Court Admin who owns and manages the venue (one owner, many venues)
--   status        = publication, set by the owner / Main Admin:
--                   'available' = Published (players can see and book it), 'unavailable' = Unpublished
--   system_status = set ONLY by the Main Admin (monthly system fee).
--                   'suspended' = no new player reservations or tournament registrations.
-- -------------------------------------------------------------------------------------
CREATE TABLE venues (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  owner_id          INT           NULL,                       -- users.id of the Court Admin (owner)
  name              VARCHAR(150)  NOT NULL,
  location          VARCHAR(255)  NOT NULL,
  description       TEXT          NULL,
  profile_image     VARCHAR(255)  NULL,                       -- court logo, e.g. uploads/courts/<random>.png
  cover_image       VARCHAR(255)  NULL,                       -- court cover photo / banner
  day_price         DECIMAL(10,2) NOT NULL DEFAULT 0,
  night_price       DECIMAL(10,2) NOT NULL DEFAULT 0,
  -- Operating hours set by the Court Admin. close_time earlier than open_time = closes the next day.
  open_time         TIME          NOT NULL DEFAULT '06:00:00',
  close_time        TIME          NOT NULL DEFAULT '22:00:00',
  open_24h          TINYINT(1)    NOT NULL DEFAULT 0,          -- 1 = no fixed daily closing time
  max_booking_hours INT           NULL,                        -- NULL = no limit set by the owner
  -- GCash account players pay to (set by the Court Admin)
  gcash_name        VARCHAR(100)  NULL,
  gcash_number      VARCHAR(11)   NULL,                        -- 09XXXXXXXXX
  status            ENUM('available','unavailable') NOT NULL DEFAULT 'available',
  system_status     ENUM('active','suspended')      NOT NULL DEFAULT 'active',
  created_at        TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  INDEX venue_owner (owner_id),
  CONSTRAINT fk_venues_owner FOREIGN KEY (owner_id) REFERENCES users(id)
) ENGINE=InnoDB;


-- -------------------------------------------------------------------------------------
-- The individual courts of a venue (Court 1, Court 2, ...). A reservation books ONE of
-- these, so two players can play at the same venue at the same hour on different courts.
-- -------------------------------------------------------------------------------------
CREATE TABLE courts (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  venue_id   INT          NOT NULL,
  court_name VARCHAR(100) NOT NULL,
  status     ENUM('available','unavailable') NOT NULL DEFAULT 'available',
  created_at TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_courts_venue FOREIGN KEY (venue_id) REFERENCES venues(id)
) ENGINE=InnoDB;


-- -------------------------------------------------------------------------------------
-- Venue MONTHLY SYSTEM payments (the fee the venue pays the Main Admin). Not player payments.
-- payment_month is the 1st day of the month (e.g. 2026-10-01); one row per venue per month.
-- -------------------------------------------------------------------------------------
CREATE TABLE venue_payments (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  venue_id      INT           NOT NULL,
  amount        DECIMAL(10,2) NOT NULL,
  payment_month DATE          NOT NULL,
  payment_date  DATE          NULL,
  status        ENUM('paid','unpaid') NOT NULL DEFAULT 'unpaid',
  reference     VARCHAR(100)  NULL,
  created_at    TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY venue_month (venue_id, payment_month),
  CONSTRAINT fk_payments_venue FOREIGN KEY (venue_id) REFERENCES venues(id)
) ENGINE=InnoDB;


-- -------------------------------------------------------------------------------------
-- Player reservations of ONE specific court.
-- payment_method / payment_status are the PLAYER's payment.
-- submitted_at is set by MySQL; the 1-hour cancellation rule is checked with MySQL's clock.
-- -------------------------------------------------------------------------------------
CREATE TABLE reservations (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  user_id           INT           NOT NULL,
  court_id          INT           NOT NULL,
  reservation_date  DATE          NOT NULL,
  start_time        TIME          NOT NULL,
  end_time          TIME          NOT NULL,
  start_at          DATETIME      NOT NULL,       -- real start date + time
  end_at            DATETIME      NOT NULL,       -- real end date + time (may be the next day, e.g. 11 PM to 4 AM)
  duration_hours    INT           NOT NULL DEFAULT 1,
  day_hours         INT           NOT NULL DEFAULT 0,
  night_hours       INT           NOT NULL DEFAULT 0,
  total_amount      DECIMAL(10,2) NOT NULL DEFAULT 0,
  payment_method    ENUM('cash','gcash')                      NOT NULL DEFAULT 'cash',
  payment_status    ENUM('paid','unpaid')                     NOT NULL DEFAULT 'unpaid',
  payment_reference VARCHAR(50)   NULL,
  payment_proof     VARCHAR(255)  NULL,           -- GCash screenshot, uploads/payments/<random>.jpg
  status            ENUM('reserved','completed','cancelled')  NOT NULL DEFAULT 'reserved',
  submitted_at      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  created_at        TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  INDEX (court_id, reservation_date),
  INDEX court_time (court_id, start_at, end_at),
  INDEX (user_id),
  FOREIGN KEY (user_id)  REFERENCES users(id),
  FOREIGN KEY (court_id) REFERENCES courts(id)
) ENGINE=InnoDB;


-- -------------------------------------------------------------------------------------
-- System settings (Main Admin only), e.g. the Main Admin's GCash for the monthly system fee.
-- -------------------------------------------------------------------------------------
CREATE TABLE settings (
  setting_key   VARCHAR(50)  NOT NULL PRIMARY KEY,
  setting_value VARCHAR(255) NULL,
  updated_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;


-- -------------------------------------------------------------------------------------
-- Open Play tournaments / events.
--   Created by the Court Admin of the venue (organizer_id = NULL), or by a player
--   (organizer_id = that player, reservation_id = the player's booking of the court).
-- -------------------------------------------------------------------------------------
CREATE TABLE tournaments (
  id                    INT AUTO_INCREMENT PRIMARY KEY,
  venue_id              INT           NOT NULL,
  organizer_id          INT           NULL,               -- player organizer (NULL = Court Admin)
  reservation_id        INT           NULL,               -- court booking of a player event
  name                  VARCHAR(150)  NOT NULL,
  description           TEXT          NULL,
  skill_level           ENUM('all','beginner','intermediate','advanced') NOT NULL DEFAULT 'all',
  contact_info          VARCHAR(255)  NULL,
  tournament_date       DATE          NOT NULL,
  start_time            TIME          NOT NULL,
  end_time              TIME          NOT NULL,
  start_at              DATETIME      NOT NULL,
  end_at                DATETIME      NOT NULL,
  registration_fee      DECIMAL(10,2) NOT NULL DEFAULT 0,
  max_participants      INT           NOT NULL,
  registration_deadline DATETIME      NOT NULL,
  organizer_gcash_name   VARCHAR(100) NULL,               -- where players pay a player organizer
  organizer_gcash_number VARCHAR(11)  NULL,
  registration_status   ENUM('open','closed')         NOT NULL DEFAULT 'open',
  status                ENUM('scheduled','cancelled') NOT NULL DEFAULT 'scheduled',
  created_at            TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  updated_at            TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX tournament_venue_time (venue_id, start_at),
  INDEX tournament_status_time (status, start_at),
  INDEX tournament_organizer (organizer_id),
  UNIQUE KEY uq_tournament_reservation (reservation_id),
  CONSTRAINT fk_tournaments_venue       FOREIGN KEY (venue_id)       REFERENCES venues(id),
  CONSTRAINT fk_tournaments_organizer   FOREIGN KEY (organizer_id)   REFERENCES users(id),
  CONSTRAINT fk_tournaments_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id)
) ENGINE=InnoDB;

-- The courts used by a tournament (blocked for reservations while it is scheduled)
CREATE TABLE tournament_courts (
  tournament_id INT NOT NULL,
  court_id      INT NOT NULL,
  PRIMARY KEY (tournament_id, court_id),
  INDEX tournament_courts_court (court_id),
  CONSTRAINT fk_tc_tournament FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE,
  CONSTRAINT fk_tc_court      FOREIGN KEY (court_id)      REFERENCES courts(id)
) ENGINE=InnoDB;

-- Player registrations (one per player per tournament)
CREATE TABLE tournament_registrations (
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
