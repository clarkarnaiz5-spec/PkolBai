<?php
// =====================================================================================
// Shows a player's GCash screenshot to the Court Admin - only for reservations of this
// venue's courts and registrations of this venue's tournaments.
// =====================================================================================
require '../config.php';
$venueId = require_court_admin();

$id = (int)($_GET['id'] ?? 0);

if (($_GET['type'] ?? '') === 'registration') {
    $path = scalar(
        "SELECT tr.payment_proof
         FROM tournament_registrations tr
         JOIN tournaments t ON t.id = tr.tournament_id
         WHERE tr.id = ? AND t.venue_id = ? AND t.organizer_id IS NULL",
        [$id, $venueId]
    );
} else {
    $path = scalar(
        "SELECT r.payment_proof
         FROM reservations r
         JOIN courts c ON c.id = r.court_id
         WHERE r.id = ? AND c.venue_id = ?",
        [$id, $venueId]
    );
}

send_payment_proof((string)$path);
