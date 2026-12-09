-- =====================================================================================
-- Pickleball Court Scheduling System - starting data
-- =====================================================================================
-- Import AFTER database/schema.sql on a new install.
-- Creates the first Main Admin account:  admin@pickle.test / Admin@123
-- Demo password only: replace it before the system is used for real.
-- Safe to import again: an existing account with this email is left unchanged.
-- =====================================================================================

USE pickleball;

INSERT IGNORE INTO users (name, email, password, role, contact_number)
VALUES ('Administrator', 'admin@pickle.test', '$2y$10$egHd.IZnWrjbzSIjadE5BuC8D.ZkiE3xO.tQ5rhr83ZK6YvYBmZx6', 'admin', '0000000000');
