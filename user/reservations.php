<?php
// =====================================================================================
// My Reservations: the player's court reservations and Open Play tournament registrations,
// with receipts, payment status and cancellation (within 1 hour after booking).
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_role('user');

$uid = $_SESSION['user']['id'];

// ---- Cancel (the server decides using the stored time and the database clock - nothing from the browser is trusted) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (($_POST['type'] ?? '') === 'registration') {
        if (player_cancel_registration((int)($_POST['id'] ?? 0), $uid)) {
            flash('Registration cancelled. Your slot is free for another player.');
        } else {
            flash('This registration can no longer be cancelled. Cancellation is only allowed within 1 hour after registering, before the tournament starts.', 'error');
        }
        redirect('reservations.php#open-play');
    }

    if (player_cancel((int)($_POST['id'] ?? 0), $uid)) {
        flash('Reservation cancelled.');
    } else {
        flash('This reservation can no longer be cancelled. Cancellation is only allowed within 1 hour after submitting.', 'error');
    }
    redirect('reservations.php');
}

// ---- Court reservations ----
$list = rows(
    "SELECT r.*, c.court_name, v.name venue_name,
            " . CAN_CANCEL_SQL . " AS can_cancel,
            DATE_ADD(r.submitted_at, INTERVAL 60 MINUTE) AS cancel_until,
            te.id event_id, te.name event_name, te.status event_status
     FROM reservations r
     JOIN courts c ON c.id = r.court_id
     JOIN venues v ON v.id = c.venue_id
     LEFT JOIN tournaments te ON te.reservation_id = r.id
     WHERE r.user_id = ?
     ORDER BY r.submitted_at DESC, r.id DESC",
    [$uid]
);
$active = count(array_filter($list, fn($r) => $r['status'] === 'reserved'));

// ---- Open Play registrations ----
$regs = rows(
    "SELECT tr.*, t.name tournament_name, t.tournament_date, t.start_time, t.end_time, t.start_at, t.end_at,
            t.status tournament_status, c.court_name, v.name venue_name,
            (" . REG_CAN_CANCEL_SQL . " AND t.start_at > NOW()) AS can_cancel,
            DATE_ADD(tr.registered_at, INTERVAL 60 MINUTE) AS cancel_until
     FROM tournament_registrations tr
     JOIN tournaments t ON t.id = tr.tournament_id
     JOIN courts c ON c.id = tr.court_id
     JOIN venues v ON v.id = t.venue_id
     WHERE tr.user_id = ?
     ORDER BY t.start_at DESC, tr.id DESC",
    [$uid]
);

// Registration status shown to the player
function reg_status_badge($r)
{
    if ($r['status'] === 'cancelled') {
        return badge('cancelled');
    }
    if ($r['tournament_status'] === 'cancelled') {
        return badge('cancelled', 'Tournament cancelled');
    }
    if (strtotime($r['end_at']) <= time()) {
        return badge('completed');
    }
    return badge('registered');
}

// GCash payment can still be submitted / updated by the player
function can_submit_payment($r, $type)
{
    $open = $type === 'reservation'
        ? $r['status'] !== 'cancelled'
        : $r['status'] === 'registered' && $r['tournament_status'] === 'scheduled' && (float)$r['amount'] > 0;
    return $open && $r['payment_method'] === 'gcash' && $r['payment_status'] !== 'paid';
}

$lead = $list || $regs
    ? "You have <b>$active</b> upcoming reservation" . ($active == 1 ? '' : 's') . '. You can cancel within 1 hour after booking.'
    : null;

page_start('My Reservations', 'reservations', null, $lead,
    '<a class="btn" href="find_court.php">' . icon('plus') . 'Book a court</a>'
    . '<a class="btn out" href="tournaments.php">' . icon('trophy') . 'Open Play</a>');
?>

<!-- Court reservations -->
<div class="panel">
  <h2>Court reservations</h2>
  <div class="tw">
    <table>
      <thead>
        <tr>
          <th>Reservation</th>
          <th>Court</th>
          <th>Date and time</th>
          <th>Total</th>
          <th>Payment</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($list as $r): ?>
          <tr>
            <td>
              <b><?= res_code($r['id']) ?></b><br>
              <small class="muted">Booked <?= fmt_dt($r['submitted_at']) ?></small>
            </td>
            <td>
              <b><?= e($r['venue_name']) ?></b><br>
              <small class="muted"><?= e($r['court_name']) ?></small>
              <?php if ($r['event_id']): ?>
                <br><small><?= icon('trophy') ?>Open Play: <a href="open_play_manage.php?id=<?= (int)$r['event_id'] ?>"><?= e($r['event_name']) ?></a></small>
              <?php endif; ?>
            </td>
            <td>
              <?= fmt_d($r['reservation_date']) ?><br>
              <small class="muted"><?= fmt_span($r) ?>, <?= hrs($r['duration_hours']) ?> (<?= day_night_label($r['day_hours'], $r['night_hours']) ?>)</small>
            </td>
            <td>
              <b><?= money($r['total_amount']) ?></b><br>
              <small class="muted"><?= pay_method_label($r['payment_method']) ?><?= $r['payment_reference'] ? ', ref ' . e($r['payment_reference']) : '' ?></small>
              <?php if ($r['payment_proof']): ?><br><small><?= proof_link('user', 'reservation', $r['id']) ?></small><?php endif; ?>
            </td>
            <td><?= payment_badge($r) ?></td>
            <td><?= badge($r['status']) ?></td>
            <td class="actions">
              <div class="act-wrap">
                <?php if ($r['status'] !== 'cancelled'): ?>
                  <a class="btn sm out" href="receipt.php?id=<?= $r['id'] ?>"><?= icon('receipt') ?>Receipt</a>
                  <a class="btn sm out" href="receipt.php?id=<?= $r['id'] ?>&amp;download=1"><?= icon('download') ?>Download Receipt</a>
                <?php endif; ?>

                <?php if (can_submit_payment($r, 'reservation')): ?>
                  <a class="btn sm" href="payment.php?type=reservation&amp;id=<?= $r['id'] ?>"><?= icon('wallet') ?><?= payment_state($r) === 'pending' ? 'Update payment' : 'Submit GCash payment' ?></a>
                <?php endif; ?>

                <?php if ($r['can_cancel']): ?>
                  <form method="post" data-confirm="Cancel reservation <?= res_code($r['id']) ?> at <?= e($r['venue_name']) ?>, <?= fmt_d($r['reservation_date']) ?> <?= fmt_t($r['start_time']) ?>? This cannot be undone.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
                    <button class="btn sm red">Cancel reservation</button>
                  </form>
                  <small class="muted">You can cancel until <?= fmt_t($r['cancel_until']) ?></small>
                <?php elseif ($r['status'] === 'reserved' && $r['event_id'] && $r['event_status'] === 'scheduled'): ?>
                  <small class="muted">Court for your Open Play event – cancel it from My Open Play</small>
                <?php elseif ($r['status'] === 'reserved'): ?>
                  <small class="muted">Cancellation period ended</small>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$list) echo empty_row(7, 'You have no reservations yet.', '<a class="btn sm" href="find_court.php">' . icon('search') . 'Find a court</a>'); ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Open Play registrations -->
<div class="panel" id="open-play">
  <h2>Open Play tournament registrations</h2>
  <div class="tw">
    <table>
      <thead>
        <tr>
          <th>Registration</th>
          <th>Tournament</th>
          <th>Date and time</th>
          <th>Fee</th>
          <th>Payment</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($regs as $r): ?>
          <?php $t = ['tournament_date' => $r['tournament_date'], 'start_time' => $r['start_time'], 'end_time' => $r['end_time'], 'end_at' => $r['end_at']]; ?>
          <tr>
            <td>
              <b><?= registration_code($r['id']) ?></b><br>
              <small class="muted">Registered <?= fmt_dt($r['registered_at']) ?></small>
            </td>
            <td>
              <b><a href="tournament.php?id=<?= (int)$r['tournament_id'] ?>"><?= e($r['tournament_name']) ?></a></b><br>
              <small class="muted"><?= e($r['venue_name']) ?>, <?= e($r['court_name']) ?></small>
            </td>
            <td>
              <?= fmt_d($r['tournament_date']) ?><br>
              <small class="muted"><?= tournament_span($t) ?></small>
            </td>
            <td>
              <b><?= (float)$r['amount'] > 0 ? money($r['amount']) : 'Free' ?></b>
              <?php if ((float)$r['amount'] > 0): ?>
                <br><small class="muted"><?= pay_method_label($r['payment_method']) ?><?= $r['payment_reference'] ? ', ref ' . e($r['payment_reference']) : '' ?></small>
                <?php if ($r['payment_proof']): ?><br><small><?= proof_link('user', 'registration', $r['id']) ?></small><?php endif; ?>
              <?php endif; ?>
            </td>
            <td><?= (float)$r['amount'] > 0 ? payment_badge($r) : badge('paid', 'Free') ?></td>
            <td><?= reg_status_badge($r) ?></td>
            <td class="actions">
              <div class="act-wrap">
                <?php if ($r['status'] === 'registered'): ?>
                  <a class="btn sm out" href="receipt.php?registration=<?= $r['id'] ?>"><?= icon('receipt') ?>Confirmation</a>
                  <a class="btn sm out" href="receipt.php?registration=<?= $r['id'] ?>&amp;download=1"><?= icon('download') ?>Download</a>
                <?php endif; ?>

                <?php if (can_submit_payment($r, 'registration')): ?>
                  <a class="btn sm" href="payment.php?type=registration&amp;id=<?= $r['id'] ?>"><?= icon('wallet') ?><?= payment_state($r) === 'pending' ? 'Update payment' : 'Submit GCash payment' ?></a>
                <?php endif; ?>

                <?php if ($r['can_cancel']): ?>
                  <form method="post" data-confirm="Cancel your registration <?= registration_code($r['id']) ?> for <?= e($r['tournament_name']) ?>? Your slot will be given to another player.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="type" value="registration">
                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
                    <button class="btn sm red">Cancel registration</button>
                  </form>
                  <small class="muted">You can cancel until <?= fmt_t($r['cancel_until']) ?></small>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$regs) echo empty_row(7, 'You have not registered for an Open Play tournament yet.', '<a class="btn sm" href="tournaments.php">' . icon('trophy') . 'Browse Open Play</a>'); ?>
      </tbody>
    </table>
  </div>
</div>

<?php page_end();
