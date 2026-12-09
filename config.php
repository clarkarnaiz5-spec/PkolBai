<?php
// =====================================================================================
// Settings, database connection and shared includes. Every page starts with this file.
// =====================================================================================

// ---- Database login: edit these if your MySQL login is different ----
const DB_HOST = 'localhost';
const DB_NAME = 'pickleball';
const DB_USER = 'root';
const DB_PASS = '';

// ---- Operating schedule used for booking and Day/Night pricing (24-hour clock) ----
// Day price: OPEN_HOUR up to NIGHT_START_HOUR. Night price: every other hour.
// Each venue has its own opening / closing time, set by its Court Admin (OPEN_HOUR / CLOSE_HOUR are the defaults).
// An overnight booking is priced hour by hour (after midnight = night price).
const OPEN_HOUR        = 6;
const NIGHT_START_HOUR = 18;
const CLOSE_HOUR       = 22;

const BOOKING_MAX_HOURS_CAP = 24;   // longest single booking the system accepts (also for "open 24 hours" courts)
const MAX_ADVANCE_DAYS      = 60;   // how far ahead a player may book
const CANCEL_WINDOW_MINUTES = 60;   // player may cancel only this long after submitting

// ---- Upload limits ----
const PROFILE_IMAGE_MAX_MB = 2;     // court logo / profile image
const COVER_IMAGE_MAX_MB   = 5;     // court cover photo
const PAYMENT_PROOF_MAX_MB = 5;     // GCash payment screenshot

// ---- Open Play tournaments ----
const TOURNAMENT_MAX_HOURS    = 24; // longest tournament a Court Admin can schedule
const TOURNAMENT_ADVANCE_DAYS = 365;

// ---- Session and time zone ----
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();
date_default_timezone_set('Asia/Manila');

// ---- Database connection (PDO, exceptions, real prepared statements) ----
try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    $pdo->exec("SET time_zone = '+08:00'");
} catch (PDOException $e) {
    die('Database connection failed. Import database/schema.sql and check the settings in config.php.');
}

// ---- URL path of the project folder (e.g. "/pickleball" in XAMPP, "" at the web root) ----
// Taken from the running script's URL, so it works from the root and from admin/, court_admin/ and user/.
$__dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
if (preg_match('#/(admin|court_admin|user)$#', $__dir)) {
    $__dir = substr($__dir, 0, strrpos($__dir, '/'));
}
define('BASE', $__dir);

// ---- Shared code ----
require __DIR__ . '/includes/helpers.php';
require __DIR__ . '/includes/booking.php';
require __DIR__ . '/includes/ui.php';
require __DIR__ . '/includes/schedule.php';
require __DIR__ . '/includes/court_media.php';
require __DIR__ . '/includes/venues.php';
require __DIR__ . '/includes/payments.php';
require __DIR__ . '/includes/tournaments.php';
require __DIR__ . '/includes/player_events.php';
require __DIR__ . '/includes/open_play.php';
