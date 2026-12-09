<?php
// =====================================================================================
// Create Open Play now opens as a step-by-step popup on the Open Play page
// (user/tournaments.php, includes/open_play.php). Old links keep working: they open that popup,
// with the chosen court's venue shown first.
// =====================================================================================
require '../config.php';
require_role('user');

$venue = (int)($_GET['venue'] ?? 0);
if (!$venue && ($court = (int)($_GET['court'] ?? 0))) {
    $venue = (int)scalar("SELECT venue_id FROM courts WHERE id = ?", [$court]);
}
redirect('tournaments.php?create=1' . ($venue ? '&court_venue=' . $venue : ''));
