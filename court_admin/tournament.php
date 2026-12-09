<?php
// =====================================================================================
// Manage ONE Open Play tournament of this venue: edit, open / close registration, cancel,
// and the list of registered players with their payments (Mark Paid / Unpaid, cancel a registration).
// The tournament is always looked up together with the Court Admin's own venue id.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
$venueId = require_court_admin();

$suspended = venue_is_suspended();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$t = load_tournament($id, $venueId);
if (!$t) {
    flash('Tournament not found.', 'error');
    redirect('tournaments.php');
}

$v = row("SELECT * FROM venues WHERE id = ?", [$venueId]);
$courts = rows("SELECT id, court_name, status FROM courts WHERE venue_id = ? ORDER BY id", [$venueId]);
$err = '';
$in = [];


// =====================================================================================
// Actions
// =====================================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'edit') {
        if ($suspended) {
            $err = 'Your venue is suspended. You cannot edit tournaments until the Main Admin activates it again.';
        } else {
            [$in, $err] = tournament_read_input($_POST, $v);
            if (!$err) {
                [, $err] = save_tournament($venueId, $in, $id);
                if (!$err) {
                    flash('Tournament updated.');
                    redirect("tournament.php?id=$id");
                }
            }
        }
    } elseif (in_array($action, ['open', 'close', 'cancel'], true)) {
        [$msg, $type] = tournament_admin_action($venueId, $id, $action);
        flash($msg, $type);
        redirect("tournament.php?id=$id");
    } elseif ($action === 'registration') {
        court_admin_registration_action($venueId);
        redirect("tournament.php?id=$id#players");
    }
}


// =====================================================================================
// Page
// =====================================================================================
$editable = tournament_editable($t);
$tCourts = tournament_court_list($id);
$cap = court_capacity($t, count($tCourts));

$regs = rows(
    "SELECT tr.*, pl.name player, pl.email player_email, pl.contact_number player_contact, c.court_name
     FROM tournament_registrations tr
     JOIN users pl ON pl.id = tr.user_id
     JOIN courts c ON c.id = tr.court_id
     WHERE tr.tournament_id = ?
     ORDER BY tr.status = 'cancelled', tr.registered_at, tr.id",
    [$id]
);
$active = array_filter($regs, fn($r) => $r['status'] === 'registered');
$paidTotal = array_sum(array_map(fn($r) => $r['payment_status'] === 'paid' ? (float)$r['amount'] : 0, $active));
$dueTotal  = array_sum(array_map(fn($r) => $r['payment_status'] !== 'paid' ? (float)$r['amount'] : 0, $active));
$usedCourts = array_values(array_unique(array_map('intval', array_column($active, 'court_id'))));

$form = $in ?: $t + ['courts' => array_column($tCourts, 'id')];

page_start($t['name'], 'tournaments', 'Tournament', tournament_code($t['id']) . ' · ' . e(fmt_d($t['tournament_date'])) . ', ' . tournament_span($t));
?>

<a class="back" href="tournaments.php"><?= icon('back') ?>Back to Open Play</a>

<!-- Status and actions -->
<div class="panel">
  <div class="head">
    <h2>Tournament</h2>
    <div class="status-line">
      <?= tournament_admin_badge($t) ?>
      <?php if ($editable && !$suspended): ?>
        <button type="button" class="btn sm out" data-modal-open="editTournament"><?= icon('edit') ?>Edit tournament</button>
      <?php endif; ?>

      <?php if ($editable && $t['registration_status'] === 'open'): ?>
        <form method="post" class="inline">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="close">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn sm out">Close registration</button>
        </form>
      <?php elseif ($editable && !$suspended): ?>
        <form method="post" class="inline">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="open">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn sm">Open registration</button>
        </form>
      <?php endif; ?>

      <?php if ($t['status'] === 'scheduled' && strtotime($t['end_at']) > time()): ?>
        <form method="post" class="inline" data-confirm="Cancel <?= e($t['name']) ?>? Players can no longer register and the courts become free for reservations. Registrations and payment records are kept. This cannot be undone.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="cancel">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn sm red"><?= icon('ban') ?>Cancel tournament</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="detail">
    <div><span>Date</span><b><?= icon('calendar') ?><?= e(fmt_d($t['tournament_date'])) ?></b></div>
    <div><span>Time</span><b><?= icon('clock') ?><?= tournament_span($t) ?></b></div>
    <div><span>Registration fee</span><b><?= icon('wallet') ?><?= (float)$t['registration_fee'] > 0 ? money($t['registration_fee']) : 'Free' ?></b></div>
    <div><span>Players</span><b><?= icon('users') ?><?= (int)$t['registered'] ?> / <?= (int)$t['max_participants'] ?></b><small class="muted"><?= slots_left($t) ?> slots left, <?= $cap ?> per court</small></div>
    <div><span>Registration deadline</span><b><?= e(fmt_dt($t['registration_deadline'])) ?></b></div>
    <div><span>Courts</span><b><?= icon('court') ?><?= e(implode(', ', array_column($tCourts, 'court_name'))) ?></b></div>
    <div><span>Collected</span><b><?= money($paidTotal) ?></b><small class="muted"><?= money($dueTotal) ?> not yet paid</small></div>
  </div>

  <?php if ($t['description']): ?>
    <p style="margin:18px 0 0"><?= nl2br(e($t['description'])) ?></p>
  <?php endif; ?>
</div>

<?php if ($err && !($editable && !$suspended)): ?>
  <?= alert_html($err, 'error') ?>
<?php endif; ?>

<!-- Players per court -->
<div class="panel">
  <h2>Courts</h2>
  <div class="tw">
    <table>
      <thead><tr><th>Court</th><th>Players</th><th>Slots left</th></tr></thead>
      <tbody>
        <?php foreach ($tCourts as $c): ?>
          <tr>
            <td><b><?= e($c['court_name']) ?></b> <?= $c['status'] !== 'available' ? badge('unavailable') : '' ?></td>
            <td><?= (int)$c['registered'] ?></td>
            <td><?= max(0, $cap - (int)$c['registered']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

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
          <th>Court</th>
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
            <td><?= e($r['court_name']) ?></td>
            <td><b><?= (float)$r['amount'] > 0 ? money($r['amount']) : 'Free' ?></b></td>
            <td><?= (float)$r['amount'] > 0 ? payment_details_html($r, 'court_admin', 'registration') : '—' ?></td>
            <td><?= (float)$r['amount'] > 0 ? payment_badge($r) : badge('paid', 'Free') ?></td>
            <td><?= badge($r['status']) ?></td>
            <td class="actions">
              <?php if ($r['status'] === 'registered'): ?>
                <div class="act-wrap">
                  <?php if ((float)$r['amount'] > 0): ?>
                    <?php $to = $r['payment_status'] === 'paid' ? 'unpaid' : 'paid'; ?>
                    <form method="post"<?= $to === 'paid' && $r['payment_method'] === 'gcash' ? ' data-confirm="Mark ' . registration_code($r['id']) . ' as Paid? Check that ' . e(money($r['amount'])) . ' arrived in your GCash' . ($r['payment_reference'] ? ' (ref ' . e($r['payment_reference']) . ')' : '') . ' first."' : '' ?>>
                      <?= $hid ?>
                      <button name="payment" value="<?= $to ?>" class="btn sm <?= $to === 'paid' ? '' : 'out' ?>"><?= $to === 'paid' ? icon('check') : '' ?>Mark <?= ucfirst($to) ?></button>
                    </form>
                  <?php endif; ?>
                  <form method="post" data-confirm="Cancel <?= registration_code($r['id']) ?> for <?= e($r['player']) ?>? The slot becomes free for another player.">
                    <?= $hid ?>
                    <input type="hidden" name="reg_action" value="cancel">
                    <button class="btn sm red">Cancel</button>
                  </form>
                </div>
              <?php else: ?>
                <small class="muted">No actions</small>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$regs) echo empty_row(8, 'No players have registered yet.'); ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($editable && !$suspended): ?>
  <?php modal_begin('editTournament', 'Edit tournament', [
      'size' => 'lg',
      'open' => $err !== '',
      'sub'  => 'Registered players keep their slot and the fee they registered with.',
  ]); ?>
    <input type="hidden" name="action" value="edit">
    <input type="hidden" name="id" value="<?= $id ?>">
    <?php if ($err): ?><?= alert_html($err, 'error') ?><?php endif; ?>
    <?= tournament_fields($form, $courts, $usedCourts) ?>
  <?php modal_finish('Save changes'); ?>
<?php endif; ?>

<?php page_end();
