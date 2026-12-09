<?php
// =====================================================================================
// Court profile: ONE pickleball court (venue) with its cover photo and circular logo,
// details, prices, opening hours, the free hours of each court and upcoming Open Play tournaments.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_role('user');

// Only venues players may see: published and not suspended
$v = row("SELECT v.* FROM venues v WHERE v.id = ? AND " . PLAYER_VISIBLE_SQL, [(int)($_GET['id'] ?? 0)]);
if (!$v) {
    flash('This pickleball court is not available right now.', 'error');
    redirect('find_court.php');
}

$courts = rows("SELECT id, court_name, status FROM courts WHERE venue_id = ? ORDER BY id", [$v['id']]);
$open = count(array_filter($courts, fn($c) => $c['status'] === 'available'));
$why = venue_unavailable_reason($v['status'], $v['system_status'], $open);
$ok = $why === '';

// ---- Day shown in "Available times" (today .. MAX_ADVANCE_DAYS) ----
$minDate = booking_min_date($v);
$maxDate = date('Y-m-d', strtotime('+' . MAX_ADVANCE_DAYS . ' days'));
$date = $_GET['date'] ?? date('Y-m-d');
if (!valid_date($date) || $date < $minDate || $date > $maxDate) {
    $date = date('Y-m-d');
}

// Free start hours of each court on that day
$free = [];
foreach ($courts as $c) {
    $free[$c['id']] = array_values(array_filter(
        slot_states($c['id'], $v, $date),
        fn($x) => $x['state'] === 'free' && $x['start']
    ));
}

// ---- Upcoming Open Play tournaments of this venue ----
$events = rows(
    TOURNAMENT_SELECT_SQL . " WHERE t.venue_id = ? AND t.status = 'scheduled' AND t.end_at > NOW() ORDER BY t.start_at LIMIT 6",
    [$v['id']]
);

// ---- Header ----
$meta = '<div class="fb-meta">'
    . badge($ok ? 'available' : 'unavailable')
    . '<span>' . icon('court') . count($courts) . ' court' . (count($courts) == 1 ? '' : 's') . '</span>'
    . '<span>' . icon('clock') . e(hours_text($v)) . '</span>'
    . '</div>';
$actions = $ok
    ? '<a class="btn" href="reserve.php?venue=' . (int)$v['id'] . '">' . icon('calendar') . 'Reserve a court</a>'
      . '<a class="btn out" href="tournaments.php?create=1&amp;court_venue=' . (int)$v['id'] . '">' . icon('trophy') . 'Create Open Play here</a>'
    : '<button class="btn" disabled>Unavailable</button>';

page_start($v['name'], 'find_court', 'Court Details', icon('pin') . ' ' . e($v['location']));
?>

<a class="back" href="find_court.php"><?= icon('back') ?>Back to Find Court</a>

<?= venue_profile_header($v, ['meta' => $meta, 'actions' => $actions]) ?>

<div class="avail <?= $ok ? 'yes' : 'no' ?>">
  <?= icon($ok ? 'check-circle' : 'ban') ?>
  <div>
    <?php if ($ok): ?>
      <b>Available for booking</b>
      <span><?= $open ?> of <?= count($courts) ?> court<?= count($courts) == 1 ? '' : 's' ?> open for reservations.</span>
    <?php else: ?>
      <b>Court unavailable</b>
      <span><?= e($why) ?></span>
    <?php endif; ?>
  </div>
</div>

<div class="cols">
  <!-- Court information -->
  <div class="panel">
    <h2>Court information</h2>
    <div class="detail">
      <div><span>Number of Courts</span><b><?= icon('court') ?><?= count($courts) ?></b></div>
      <div>
        <span>Opening hours</span>
        <b><?= icon('clock') ?><?= e(hours_text($v)) ?></b>
        <small class="muted"><?= e(max_booking_text($v)) ?></small>
      </div>
      <div>
        <span>Day Price</span>
        <b><?= icon('sun') ?><?= money($v['day_price']) ?>/hr</b>
        <small class="muted"><?= hour_label(OPEN_HOUR) ?> – <?= hour_label(NIGHT_START_HOUR) ?></small>
      </div>
      <div>
        <span>Night Price</span>
        <b><?= icon('moon') ?><?= money($v['night_price']) ?>/hr</b>
        <small class="muted"><?= hour_label(NIGHT_START_HOUR) ?> – <?= hour_label(OPEN_HOUR) ?></small>
      </div>
      <div><span>Payment</span><b><?= icon('wallet') ?><?= venue_gcash($v) ? 'GCash or Cash' : 'Cash' ?></b></div>
    </div>

    <?php if ($v['description']): ?>
      <h2 class="sub-h" style="margin-top:22px">About this court</h2>
      <p style="margin:0"><?= nl2br(e($v['description'])) ?></p>
    <?php endif; ?>
  </div>

  <!-- Upcoming Open Play -->
  <div class="panel">
    <div class="head">
      <h2>Open Play tournaments</h2>
      <a class="btn out sm" href="tournaments.php?q=<?= urlencode($v['name']) ?>">See all</a>
    </div>
    <?php if ($events): ?>
      <ul class="event-list">
        <?php foreach ($events as $t): ?>
          <li>
            <div>
              <b><a href="tournament.php?id=<?= (int)$t['id'] ?>"><?= e($t['name']) ?></a></b>
              <small class="muted">
                <?= fmt_d($t['tournament_date']) ?>, <?= tournament_span($t) ?> ·
                <?= (float)$t['registration_fee'] > 0 ? money($t['registration_fee']) : 'Free' ?> ·
                <?= slots_left($t) ?> slot<?= slots_left($t) == 1 ? '' : 's' ?> left
              </small>
            </div>
            <?= tournament_player_badge($t) ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <div class="empty-in"><?= icon('trophy') ?><span>No upcoming Open Play tournaments at this court.</span></div>
    <?php endif; ?>
  </div>
</div>

<!-- Courts and free hours -->
<div class="panel" id="schedule">
  <div class="head">
    <h2>Choose a court</h2>
    <form method="get" class="inline-date">
      <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
      <label for="dSel" class="sr">Day</label>
      <input type="date" name="date" id="dSel" value="<?= e($date) ?>" min="<?= e($minDate) ?>" max="<?= e($maxDate) ?>" onchange="this.form.submit()">
      <noscript><button class="btn sm out">Show</button></noscript>
    </form>
  </div>
  <p class="muted">Free start times on <b><?= e(fmt_d($date)) ?></b>. Pick a court to choose your hours.</p>

  <div class="tw">
    <table>
      <thead>
        <tr><th>Court</th><th>Availability</th><th>Free start times</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($courts as $c): ?>
          <?php
          $cok = $ok && $c['status'] === 'available';
          $slots = $free[$c['id']];
          ?>
          <tr>
            <td><b><?= e($c['court_name']) ?></b></td>
            <td><?= badge($cok ? 'available' : 'unavailable') ?></td>
            <td>
              <?php if (!$cok): ?>
                <small class="muted">—</small>
              <?php elseif (!$slots): ?>
                <small class="muted">Fully booked</small>
              <?php else: ?>
                <div class="time-chips">
                  <?php foreach (array_slice($slots, 0, 6) as $x): ?>
                    <span><?= e($x['label']) ?><?= $x['next'] ? ' +1' : '' ?></span>
                  <?php endforeach; ?>
                  <?php if (count($slots) > 6): ?>
                    <span class="more">+<?= count($slots) - 6 ?> more</span>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </td>
            <td class="actions">
              <?php if ($cok): ?>
                <a class="btn sm" href="reserve.php?court=<?= (int)$c['id'] ?>&amp;date=<?= e($date) ?>"><?= icon('calendar') ?>Reserve this Court</a>
              <?php else: ?>
                <button class="btn sm" disabled>Unavailable</button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$courts) echo empty_row(4, 'This venue has no courts yet.'); ?>
      </tbody>
    </table>
  </div>
</div>

<?php page_end();
