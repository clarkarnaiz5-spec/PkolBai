<?php
// =====================================================================================
// Printable receipt of ONE of the logged-in player's own bookings:
//   ?id=..            court reservation receipt
//   ?registration=..  Open Play tournament registration confirmation
// ?download=1 saves it as a file; otherwise it opens in the browser with a Print / Save as PDF button.
// =====================================================================================
require '../config.php';
require_role('user');

$uid = $_SESSION['user']['id'];

if (isset($_GET['registration'])) {
    // ---- Open Play registration ----
    $r = row(
        "SELECT tr.*, pl.name player, t.name tournament_name, t.tournament_date, t.start_time, t.end_time, t.end_at,
                t.status tournament_status, c.court_name, v.name venue_name, v.location, o.name organizer
         FROM tournament_registrations tr
         JOIN users pl ON pl.id = tr.user_id
         JOIN tournaments t ON t.id = tr.tournament_id
         LEFT JOIN users o ON o.id = t.organizer_id
         JOIN courts c ON c.id = tr.court_id
         JOIN venues v ON v.id = t.venue_id
         WHERE tr.id = ? AND tr.user_id = ?",
        [(int)$_GET['registration'], $uid]
    );
    if (!$r || $r['status'] === 'cancelled') {
        flash('Confirmation not available for this registration.', 'error');
        redirect('reservations.php#open-play');
    }

    $code    = registration_code($r['id']);
    $heading = 'Open Play registration';
    $free    = (float)$r['amount'] <= 0;
    $lines   = [
        'Registration ID'  => $code,
        'Player Name'      => $r['player'],
        'Tournament'       => $r['tournament_name'],
        'Organizer'        => $r['organizer'] ?: null,
        'Pickleball Court' => $r['venue_name'],
        'Preferred Court'  => $r['court_name'],
        'Location'         => $r['location'],
        'Date'             => fmt_d($r['tournament_date']),
        'Time'             => tournament_span($r),
        'Registration Fee' => $free ? 'Free' : money($r['amount']),
        'Payment Method'   => $free ? '—' : pay_method_label($r['payment_method']),
        'GCash Reference'  => $r['payment_reference'] ?: null,
        'Payment Status'   => $free ? 'Free' : payment_state_label($r),
        'Registration Status' => $r['tournament_status'] === 'cancelled' ? 'Tournament cancelled' : 'Registered',
        'Registered'       => fmt_dt($r['registered_at']),
    ];
    $totalKey = 'Registration Fee';
    $back = 'reservations.php#open-play';
} else {
    // ---- Court reservation ----
    $r = row(
        "SELECT r.*, pl.name player, c.court_name, v.name venue_name, v.location, te.name event_name
         FROM reservations r
         JOIN users pl ON pl.id = r.user_id
         LEFT JOIN tournaments te ON te.reservation_id = r.id
         JOIN courts c ON c.id = r.court_id
         JOIN venues v ON v.id = c.venue_id
         WHERE r.id = ? AND r.user_id = ?",
        [(int)($_GET['id'] ?? 0), $uid]
    );
    if (!$r || $r['status'] === 'cancelled') {
        flash('Receipt not available for this reservation.', 'error');
        redirect('reservations.php');
    }

    $nextDay = res_end_date($r) !== $r['reservation_date'] ? ', ' . fmt_d(res_end_date($r)) . ' (next day)' : '';
    $code    = res_code($r['id']);
    $heading = 'Reservation receipt';
    $lines   = [
        'Reservation ID'      => $code,
        'Player Name'         => $r['player'],
        'Pickleball Court'    => $r['venue_name'],
        'Court'               => $r['court_name'],
        'Open Play Event'     => $r['event_name'] ?: null,
        'Location'            => $r['location'],
        'Reservation Date'    => fmt_d($r['reservation_date']),
        'Start Time'          => fmt_t($r['start_time']),
        'End Time'            => fmt_t($r['end_time']) . $nextDay,
        'Duration'            => hrs($r['duration_hours']),
        'Day / Night pricing' => day_night_label($r['day_hours'], $r['night_hours']),
        'Total Amount'        => money($r['total_amount']),
        'Payment Method'      => pay_method_label($r['payment_method']),
        'GCash Reference'     => $r['payment_reference'] ?: null,
        'Payment Status'      => payment_state_label($r),
        'Reservation Status'  => ucfirst($r['status']),
        'Submitted'           => fmt_dt($r['submitted_at']),
    ];
    $totalKey = 'Total Amount';
    $back = 'reservations.php';
}

$lines = array_filter($lines, fn($v) => $v !== null);

if (isset($_GET['download'])) {
    header('Content-Disposition: attachment; filename="receipt-' . $code . '.html"');
}

// The receipt is one self-contained page (styles and logo inside), so the downloaded file looks the same offline.
$logo = 'data:image/png;base64,' . base64_encode(file_get_contents(__DIR__ . '/../assets/img/logo-nav.png'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($heading) ?> <?= e($code) ?> | <?= APP_NAME ?></title>
  <style>
    * { box-sizing: border-box; }
    body { font-family: "Barlow", "Segoe UI", system-ui, Roboto, sans-serif; background: #05070A; margin: 0; padding: 32px 16px; color: #C3CAD3; }
    .r { max-width: 520px; margin: auto; background: #181D24; border: 1px solid #262D37; border-radius: 16px; overflow: hidden; }
    .top { background: #05070A; padding: 22px 28px; display: flex; align-items: center; justify-content: space-between; gap: 16px;
           border-bottom: 1px solid #262D37; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .top img { height: 64px; width: auto; display: block; }
    .top div { text-align: right; }
    .top b { display: block; color: #fff; font: 800 italic 1.15rem "Montserrat", "Segoe UI", sans-serif; }
    .top span { color: #91C900; font-weight: 600; }
    .in { padding: 24px 28px; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 9px 0; border-bottom: 1px dashed #343C48; vertical-align: top; }
    td:first-child { color: #8C96A4; width: 45%; }
    td:last-child { color: #fff; font-weight: 500; }
    tr.t td { border-bottom: 0; padding-top: 16px; }
    tr.t td:last-child { font: 800 italic 1.6rem "Montserrat", "Segoe UI", sans-serif; color: #91C900; }
    p.s { color: #8C96A4; font-size: .85rem; margin: 14px 0 0; }
    .b { display: flex; gap: 10px; justify-content: center; margin-top: 22px; flex-wrap: wrap; }
    .b a, .b button { background: #91C900; color: #0B1200; border: 1px solid #91C900; padding: 10px 18px; border-radius: 10px;
                      font: 700 .95rem "Barlow", system-ui, sans-serif; cursor: pointer; text-decoration: none; }
    .b a.o { background: transparent; color: #fff; border-color: #343C48; }
    .b a.o:hover { border-color: #91C900; color: #91C900; }
    :focus-visible { outline: 2px solid #91C900; outline-offset: 2px; }
    @media print {
      body { background: #fff; padding: 0; color: #111; }
      .r { border: 1px solid #ccc; max-width: none; background: #fff; }
      td:last-child { color: #111; }
      td:first-child { color: #555; }
      tr.t td:last-child { color: #3f5a00; }
      .b { display: none; }
    }
  </style>
</head>
<body>
<div class="r">
  <div class="top">
    <img src="<?= $logo ?>" alt="<?= e(LOGO_ALT) ?>">
    <div><b><?= e($heading) ?></b><span><?= e($code) ?></span></div>
  </div>
  <div class="in">
    <table>
      <?php foreach ($lines as $k => $v): ?>
        <tr class="<?= $k === $totalKey ? 't' : '' ?>"><td><?= e($k) ?></td><td><?= e($v) ?></td></tr>
      <?php endforeach; ?>
    </table>
    <p class="s"><?= e(APP_NAME) ?>. Generated <?= date('M j, Y g:i A') ?>.</p>
    <div class="b">
      <button type="button" onclick="window.print()">Print / Save as PDF</button>
      <a class="o" href="<?= e($back) ?>">Back to My Reservations</a>
    </div>
  </div>
</div>
</body>
</html>
