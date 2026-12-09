<?php
// =====================================================================================
// Court Admin dashboard: counts, today's schedule, latest bookings and upcoming Open Play
// for the venue being managed (sidebar switcher), plus where to pay that venue's monthly system fee.
// Owners of several venues also see a one-line summary of each venue at the top.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
$venueId = require_court_admin();

$me = $_SESSION['user'];
$ownerId = (int)$me['id'];
$from = "FROM reservations r JOIN courts c ON c.id = r.court_id WHERE c.venue_id = ?";

$cards = [
    ["Today's Reservations", 'calendar', 'plain', scalar("SELECT COUNT(*) $from AND r.reservation_date = CURDATE() AND r.status <> 'cancelled'", [$venueId])],
    ['Reservations Paid', 'check-circle', 'paid', scalar("SELECT COUNT(*) $from AND r.payment_status = 'paid' AND r.status <> 'cancelled'", [$venueId])],
    ['Reservations Unpaid', 'alert', 'unpaid', scalar("SELECT COUNT(*) $from AND r.payment_status = 'unpaid' AND r.status <> 'cancelled'", [$venueId])],
    ['Total Reservations', 'list', 'plain', scalar("SELECT COUNT(*) $from", [$venueId])],
];

// Today's schedule (also overnight bookings that started yesterday)
$today = rows(
    "SELECT r.*, pl.name player, pl.contact_number player_contact, c.court_name
     FROM reservations r
     JOIN users pl ON pl.id = r.user_id
     JOIN courts c ON c.id = r.court_id
     WHERE c.venue_id = ? AND r.start_at < ? AND r.end_at > ? AND r.status <> 'cancelled'
     ORDER BY r.start_at, c.id",
    [$venueId, date('Y-m-d', strtotime('+1 day')) . ' 00:00:00', date('Y-m-d') . ' 00:00:00']
);

$recent = rows(
    "SELECT r.id, r.reservation_date, r.start_time, r.end_time, r.end_at, r.status, r.payment_status, pl.name player, c.court_name
     FROM reservations r
     JOIN users pl ON pl.id = r.user_id
     JOIN courts c ON c.id = r.court_id
     WHERE c.venue_id = ?
     ORDER BY r.submitted_at DESC, r.id DESC
     LIMIT 5",
    [$venueId]
);

$events = rows(
    TOURNAMENT_SELECT_SQL . " WHERE t.venue_id = ? AND t.status = 'scheduled' AND t.end_at > NOW() ORDER BY t.start_at LIMIT 5",
    [$venueId]
);

// Monthly system fee: this month's status and the Main Admin's GCash
$month = this_month();
$feePaid = scalar("SELECT status FROM venue_payments WHERE venue_id = ? AND payment_month = ?", [$venueId, $month]) === 'paid';
$adminGcash = admin_gcash();
$myGcash = venue_gcash(row("SELECT gcash_name, gcash_number FROM venues WHERE id = ?", [$venueId]));

// Every venue of this owner: status, this month's fee and today's bookings (shown when there are 2 or more)
$myVenues = count($me['venues']) > 1 ? rows(
    "SELECT v.id, v.name, v.profile_image, v.status, v.system_status,
            CASE WHEN p.status = 'paid' THEN 'paid' ELSE 'unpaid' END AS fee_status,
            (SELECT COUNT(*) FROM reservations r JOIN courts c ON c.id = r.court_id
              WHERE c.venue_id = v.id AND r.reservation_date = CURDATE() AND r.status <> 'cancelled') AS today
     FROM venues v
     LEFT JOIN venue_payments p ON p.venue_id = v.id AND p.payment_month = ?
     WHERE v.owner_id = ?
     ORDER BY v.name, v.id",
    [$month, $ownerId]
) : [];

page_start('Dashboard', 'dashboard', null, 'Welcome back, ' . e($me['name']) . '. You are viewing <b>' . e($me['venue_name']) . '</b>.',
    '<a class="btn out" href="reservations.php">' . icon('list') . 'Reservations</a>'
    . '<a class="btn out" href="tournaments.php">' . icon('trophy') . 'Open Play</a>');
?>

<?php if ($myVenues): ?>
  <div class="venue-strip" aria-label="Your courts">
    <?php foreach ($myVenues as $mv): ?>
      <a class="vchip<?= (int)$mv['id'] === $venueId ? ' on' : '' ?>" href="dashboard.php?venue=<?= (int)$mv['id'] ?>"<?= (int)$mv['id'] === $venueId ? ' aria-current="true"' : '' ?>>
        <?= venue_logo($mv, 'sm') ?>
        <span class="vchip-text" title="<?= e(ucfirst(venue_publication($mv))) ?>">
          <b><i class="dot <?= venue_publication($mv) ?>"></i><?= e($mv['name']) ?></b>
          <small><?= (int)$mv['today'] ?> today · fee <?= e($mv['fee_status']) ?></small>
        </span>
      </a>
    <?php endforeach; ?>
    <a class="vchip add" href="courts.php?add=1"><?= icon('plus') ?><span class="vchip-text"><b>Add court</b></span></a>
  </div>
<?php endif; ?>

<div class="cards">
  <?php foreach ($cards as [$label, $ic, $cls, $n]): ?>
    <div class="stat <?= $cls ?>"><?= icon($ic) ?><b><?= (int)$n ?></b><span><?= e($label) ?></span></div>
  <?php endforeach; ?>
</div>

<?php if (!$myGcash): ?>
  <?= alert_html('Players of ' . e($me['venue_name']) . ' cannot pay by GCash yet. Add a GCash account on <a href="court.php#payment">Court Settings</a>.', 'warn', false, true) ?>
<?php endif; ?>

<div class="cols wide-left">
  <!-- Today -->
  <div class="panel">
    <div class="head">
      <h2>Today's schedule</h2>
      <span class="muted"><?= e(date('l, M j')) ?></span>
    </div>
    <div class="tw">
      <table>
        <thead><tr><th>Time</th><th>Court</th><th>Player</th><th>Payment</th></tr></thead>
        <tbody>
          <?php foreach ($today as $r): ?>
            <tr>
              <td><b><?= fmt_span($r) ?></b></td>
              <td><?= e($r['court_name']) ?></td>
              <td><?= e($r['player']) ?><br><small class="muted"><?= e($r['player_contact']) ?></small></td>
              <td><?= payment_badge($r) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$today) echo empty_row(4, 'No reservations for today.'); ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Monthly system fee -->
  <div class="panel">
    <div class="head">
      <h2>Monthly system fee</h2>
      <?= badge($feePaid ? 'paid' : 'unpaid') ?>
    </div>
    <p class="muted" style="margin-top:0"><?= e(fmt_month($month)) ?> for <b><?= e($me['venue_name']) ?></b>: <?= $feePaid ? 'paid – thank you!' : 'not paid yet. An unpaid court can be suspended by the Main Admin; your other courts are not affected.' ?></p>
    <?php if (!$feePaid && $adminGcash): ?>
      <?= gcash_card($adminGcash) ?>
      <p class="muted" style="font-size:.88rem;margin:10px 0 0">Send the fee to the Main Admin's GCash, then send them the reference number. The Main Admin marks the month as Paid.</p>
    <?php elseif (!$feePaid): ?>
      <p class="muted">Contact the Main Admin for payment details.</p>
    <?php endif; ?>
  </div>
</div>

<!-- Latest bookings / Upcoming Open Play -->
<div class="panel tabs-panel" data-tabs>
  <div class="tab-list" role="tablist">
    <button type="button" role="tab" data-tab="latest" aria-selected="true"><?= icon('list') ?><span>Latest bookings</span></button>
    <button type="button" role="tab" data-tab="events" aria-selected="false"><?= icon('trophy') ?><span>Upcoming Open Play</span><em class="count"><?= count($events) ?></em></button>
  </div>

  <section class="tab-panel" role="tabpanel" data-panel="latest">
    <div class="tw">
      <table>
        <thead><tr><th>Player</th><th>Court</th><th>Date</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($recent as $r): ?>
            <tr>
              <td><b><?= e($r['player']) ?></b><br><small class="muted"><?= res_code($r['id']) ?></small></td>
              <td><?= e($r['court_name']) ?></td>
              <td><?= fmt_d($r['reservation_date']) ?><br><small class="muted"><?= fmt_span($r) ?></small></td>
              <td><?= badge($r['status']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$recent) echo empty_row(4, 'No bookings yet. They appear here as soon as players reserve.'); ?>
        </tbody>
      </table>
    </div>
    <div class="panel-foot"><a class="btn ghost sm" href="reservations.php">View all reservations <?= icon('chevron-right') ?></a></div>
  </section>

  <section class="tab-panel" role="tabpanel" data-panel="events" hidden>
    <div class="tw">
      <table>
        <thead><tr><th>Tournament</th><th>Date</th><th>Players</th></tr></thead>
        <tbody>
          <?php foreach ($events as $t): ?>
            <tr>
              <td>
                <?php if (is_player_event($t)): ?>
                  <b><?= e($t['name']) ?></b><br><small class="muted">Player event by <?= e($t['organizer_name']) ?></small>
                <?php else: ?>
                  <b><a href="tournament.php?id=<?= (int)$t['id'] ?>"><?= e($t['name']) ?></a></b><br><small class="muted"><?= tournament_code($t['id']) ?></small>
                <?php endif; ?>
              </td>
              <td><?= fmt_d($t['tournament_date']) ?><br><small class="muted"><?= tournament_span($t) ?></small></td>
              <td><?= (int)$t['registered'] ?> / <?= (int)$t['max_participants'] ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$events) echo empty_row(3, 'No upcoming tournaments.'); ?>
        </tbody>
      </table>
    </div>
    <div class="panel-foot"><a class="btn ghost sm" href="tournaments.php?add=1"><?= icon('plus') ?>New tournament</a></div>
  </section>
</div>

<?php page_end();
