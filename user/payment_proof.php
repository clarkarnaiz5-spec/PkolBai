<?php
// =====================================================================================
// Shows the GCash screenshot of ONE of the logged-in player's own bookings, or of a registration
// for an Open Play event this player organizes (the organizer verifies those payments).
// uploads/payments/ is closed to direct web access, so this page is the only way to see it.
// =====================================================================================
require '../config.php';
require_role('user');

$uid = $_SESSION['user']['id'];
$id  = (int)($_GET['id'] ?? 0);

if (($_GET['type'] ?? '') === 'registration') {
    $path = scalar(
        "SELECT tr.payment_proof
         FROM tournament_registrations tr
         JOIN tournaments t ON t.id = tr.tournament_id
         WHERE tr.id = ? AND (tr.user_id = ? OR t.organizer_id = ?)",
        [$id, $uid, $uid]
    );
} else {
    $path = scalar("SELECT payment_proof FROM reservations WHERE id = ? AND user_id = ?", [$id, $uid]);
}

send_payment_proof((string)$path);
