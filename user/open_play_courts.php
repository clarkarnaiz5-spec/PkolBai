<?php
// =====================================================================================
// Create Open Play, step 2: which courts are free for the chosen date and time (JSON).
// Read-only. Creating the event checks everything again inside a transaction.
// =====================================================================================
require '../config.php';
require_role('user');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

[$when, $err] = open_play_when_input($_GET);
if ($err) {
    echo json_encode(['error' => $err]);
    exit;
}
echo json_encode(open_play_availability((int)$_SESSION['user']['id'], $when) + [
    'label' => date('D, M j, Y', strtotime($when['date'])) . ', ' . fmt_t(substr($when['start_at'], 11)) . ' – '
        . fmt_t(substr($when['end_at'], 11)) . (substr($when['end_at'], 0, 10) !== $when['date'] ? ' (next day)' : ''),
]);
