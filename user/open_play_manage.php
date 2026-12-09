<?php
// =====================================================================================
// Manage ONE Open Play event organized by the logged-in player:
// details, court booking and its payment, edit, open / close registration, cancel, and the
// registered players with their fees (Mark Paid / Unpaid, cancel a registration).
// The event is always looked up together with the organizer's own user id.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_role('user');

$uid = $_SESSION['user']['id'];
$id  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$t = load_player_event($id, $uid);
if (!$t) {
    flash('Event not found.', 'error');
    redirect('my_open_play.php');
}

$err = '';
$in = [];


// =====================================================================================
// Actions
// =====================================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'edit') {
        [$in, $err] = player_event_read_input($_POST);
        if (!$err) {
            $err = save_player_event_details($id, $uid, $in);
        }
        if (!$err) {
            flash('Event updated.');
            redirect("open_play_manage.php?id=$id");
        }
    } elseif (in_array($action, ['open', 'close', 'cancel'], true)) {
        [$msg, $type] = player_event_action($id, $uid, $action);
        flash($msg, $type);
        redirect("open_play_manage.php?id=$id");
    } elseif ($action === 'registration') {
        organizer_registration_action($id, $uid);
        redirect("open_play_manage.php?id=$id#players");
    }
}


// =====================================================================================
// Page
// =====================================================================================
$editable = tournament_editable($t);
$b = $t['booking'];
$fee = (float)$t['registration_fee'];
$gcash = tournament_gcash($t);

$regs = rows(
    "SELECT tr.*, pl.name player, pl.email player_email, pl.contact_number player_contact
     FROM tournament_registrations tr
     JOIN users pl ON pl.id = tr.user_id
     WHERE tr.tournament_id = ?
     ORDER BY tr.status = 'cancelled', tr.registered_at, tr.id",
    [$id]
);
$active = array_filter($regs, fn($r) => $r['status'] === 'registered');
$paidTotal = array_sum(array_map(fn($r) => $r['payment_status'] === 'paid' ? (float)$r['amount'] : 0, $active));
$dueTotal  = array_sum(array_map(fn($r) => $r['payment_status'] !== 'paid' ? (float)$r['amount'] : 0, $active));

$canPayBooking = $b && $b['status'] !== 'cancelled' && $b['payment_method'] === 'gcash' && $b['payment_status'] !== 'paid';

page_start($t['name'], 'my_open_play', 'My Open Play',
    tournament_code($t['id']) . ' · ' . e(fmt_d($t['tournament_date'])) . ', ' . tournament_span($t));
?>

<a class="back" href="my_open_play.php"><?= icon('back') ?>Back to My Open Play</a>

<!-- Status and actions -->
<div class="panel">
  <div class="head">
    <h2>Event</h2>
    <div class="status-line">
      <?= tournament_admin_badge($t) ?>
      <?php if ($editable): ?>
        <button type="button" class="btn sm out" data-modal-open="editEvent"><?= icon('edit') ?>Edit event details</button>
      <?php endif; ?>

      <?php if ($editable && $t['registration_status'] === 'open'): ?>
        <form method="post" class="inline">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="close">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn sm out">Close registration</button>
        </form>
      <?php elseif ($editable): ?>
        <form method="post" class="inline">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="open">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn sm">Open registration</button>
        </form>
      <?php endif; ?>

      <?php if ($editable): ?>
        <form method="post" class="inline" data-confirm="Cancel <?= e($t['name']) ?>? Players can no longer join. Your court booking is cancelled too only if it was made less than 1 hour ago. This cannot be undone.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="cancel">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn sm red"><?= icon('ban') ?>Cancel event</button>
        </form>
      <?php endif; ?>

      <a class="btn sm ghost" href="tournament.php?id=<?= $id ?>">Public page</a>
    </div>
  </div>

  <div class="detail">
    <div><span>Court</span><b><?= icon('court') ?><?= e($t['venue_name']) ?>, <?= e($b['court_name'] ?? '') ?></b><small class="muted"><?= e($t['location']) ?></small></div>
    <div><span>Date</span><b><?= icon('calendar') ?><?= e(fmt_d($t['tournament_date'])) ?></b></div>
    <div><span>Time</span><b><?= icon('clock') ?><?= tournament_span($t) ?></b></div>
    <div><span>Skill level</span><b><?= e(skill_label($t['skill_level'])) ?></b></div>
    <div><span>Players</span><b><?= icon('users') ?><?= (int)$t['registered'] ?> / <?= (int)$t['max_participants'] ?></b><small class="muted"><?= slots_left($t) ?> slots left</small></div>
    <div><span>Player fee</span><b><?= icon('wallet') ?><?= $fee > 0 ? money($fee) : 'Free' ?></b><small class="muted"><?= $gcash ? 'GCash or cash, paid to you' : 'Cash, paid to you' ?></small></div>
    <div><span>Registration deadline</span><b><?= e(fmt_dt($t['registration_deadline'])) ?></b></div>
    <div><span>Collected</span><b><?= money($paidTotal) ?></b><small class="muted"><?= money($dueTotal) ?> not yet paid</small></div>
  </div>

  <?php if ($t['contact_info']): ?>
    <p style="margin:18px 0 0"><b>Contact / instructions:</b> <?= e($t['contact_info']) ?></p>
  <?php endif; ?>
  <?php if ($t['description']): ?>
    <p style="margin:12px 0 0"><?= nl2br(e($t['description'])) ?></p>
  <?php endif; ?>
</div>

<!-- Court booking (paid to the court) -->
<div class="panel">
  <div class="head">
    <h2>Court booking</h2>
    <span class="muted">Paid by you to the court, verified by the Court Admin</span>
  </div>
  <?php if ($b): ?>
    <div class="detail">
      <div><span>Booking</span><b><?= res_code($b['id']) ?></b></div>
      <div><span>Status</span><b><?= badge($b['status']) ?></b></div>
      <div><span>Court rental</span><b><?= money($b['total_amount']) ?></b><small class="muted"><?= hrs($b['duration_hours']) ?> (<?= day_night_label($b['day_hours'], $b['night_hours']) ?>)</small></div>
      <div><span>Payment</span><b><?= payment_badge($b) ?></b><small class="muted"><?= payment_details_html($b, 'user', 'reservation') ?></small></div>
    </div>
    <div class="act-wrap" style="margin-top:16px">
      <?php if ($b['status'] !== 'cancelled'): ?>
        <a class="btn sm out" href="receipt.php?id=<?= (int)$b['id'] ?>"><?= icon('receipt') ?>Receipt</a>
      <?php endif; ?>
      <?php if ($canPayBooking): ?>
        <a class="btn sm" href="payment.php?type=reservation&amp;id=<?= (int)$b['id'] ?>"><?= icon('wallet') ?><?= payment_state($b) === 'pending' ? 'Update payment' : 'Submit GCash payment' ?></a>
      <?php elseif ($b['status'] !== 'cancelled' && $b['payment_method'] === 'cash' && $b['payment_status'] !== 'paid'): ?>
        <small class="muted">Pay <?= money($b['total_amount']) ?> in cash at the venue.</small>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <p class="muted">No court booking found.</p>
  <?php endif; ?>
</div>

<?php if ($err && !$editable): ?>
  <?= alert_html($err, 'error') ?>
<?php endif; ?>

<!-- Registered players -->
<div class="panel" id="players">
  <div class="head">
    <h2>Registered players</h2>
    <span class="muted"><?= count($active) ?> registered<?= count($regs) > count($active) ? ', ' . (count($regs) - count($active)) . ' cancelled' : '' ?></span>
  </div>
  <div class="tw">
    <table>
      <thead>
        <tr>
          <th>Registration</th>
          <th>Player</th>
          <th>Fee</th>
          <th>Method</th>
          <th>Payment</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($regs as $r): ?>
          <?php $hid = csrf_field() . '<input type="hidden" name="action" value="registration"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="reg_id" value="' . (int)$r['id'] . '">'; ?>
          <tr>
            <td>
              <b><?= registration_code($r['id']) ?></b><br>
              <small class="muted"><?= fmt_dt($r['registered_at']) ?></small>
            </td>
            <td>
              <b><?= e($r['player']) ?></b><br>
              <small class="muted"><?= e($r['player_contact']) ?> · <?= e($r['player_email']) ?></small>
            </td>
            <td><b><?= (float)$r['amount'] > 0 ? money($r['amount']) : 'Free' ?></b></td>
            <td><?= (float)$r['amount'] > 0 ? payment_details_html($r, 'user', 'registration') : '—' ?></td>
            <td><?= (float)$r['amount'] > 0 ? payment_badge($r) : badge('paid', 'Free') ?></td>
            <td><?= badge($r['status']) ?></td>
            <td class="actions">
              <?php if ($r['status'] === 'registered' && $t['status'] === 'scheduled'): ?>
                <div class="act-wrap">
                  <?php if ((float)$r['amount'] > 0): ?>
                    <?php $to = $r['payment_status'] === 'paid' ? 'unpaid' : 'paid'; ?>
                    <form method="post"<?= $to === 'paid' && $r['payment_method'] === 'gcash' ? ' data-confirm="Mark ' . registration_code($r['id']) . ' as Paid? Check that ' . e(money($r['amount'])) . ' arrived in your GCash' . ($r['payment_reference'] ? ' (ref ' . e($r['payment_reference']) . ')' : '') . ' first."' : '' ?>>
                      <?= $hid ?>
                      <button name="payment" value="<?= $to ?>" class="btn sm <?= $to === 'paid' ? '' : 'out' ?>"><?= $to === 'paid' ? icon('check') : '' ?>Mark <?= ucfirst($to) ?></button>
                    </form>
                  <?php endif; ?>
                  <form method="post" data-confirm="Remove <?= e($r['player']) ?> (<?= registration_code($r['id']) ?>)? The slot becomes free for another player.">
                    <?= $hid ?>
                    <input type="hidden" name="reg_action" value="cancel">
                    <button class="btn sm red">Remove</button>
                  </form>
                </div>
              <?php else: ?>
                <small class="muted">No actions</small>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$regs) echo empty_row(7, 'No players have joined yet. Share the public page with your friends.'); ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($editable): ?>
  <?php modal_begin('editEvent', 'Edit event details', [
      'size' => 'lg',
      'open' => $err !== '' || (isset($_GET['edit']) && $_SERVER['REQUEST_METHOD'] !== 'POST'),
      'sub'  => 'The court, date and time are your court booking and cannot be changed here. Registered players keep the fee they joined with.',
  ]); ?>
    <input type="hidden" name="action" value="edit">
    <input type="hidden" name="id" value="<?= $id ?>">
    <?php if ($err): ?><?= alert_html($err, 'error') ?><?php endif; ?>
    <?= player_event_fields($in ?: $t) ?>
  <?php modal_finish('Save changes'); ?>
<?php endif; ?>

<?php page_end();
