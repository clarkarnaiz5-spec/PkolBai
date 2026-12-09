<?php
// =====================================================================================
// ONE Open Play tournament or player-organized event: details, preferred court, payment and
// registration. The registration is checked again on the server inside a transaction (register_player()).
// For a player event the fee is paid to the organizer, who also sees a link to manage it.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_role('user');

$uid = $_SESSION['user']['id'];
$id  = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$t = load_tournament($id);
if (!$t) {
    flash('Tournament not found.', 'error');
    redirect('tournaments.php');
}

$gcash   = tournament_gcash($t);
$fee     = (float)$t['registration_fee'];
$byPlayer = is_player_event($t);
$payee   = $byPlayer ? 'organizer' : 'court';
$verifier = $byPlayer ? 'the organizer' : 'the Court Admin';


// =====================================================================================
// Register
// =====================================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $fromList = ($_POST['back'] ?? '') === 'list';     // the Join popup on the Open Play list

    $courtId = (int)($_POST['court_id'] ?? 0);
    $pm = 'cash';
    $ref = null;
    $proof = null;
    $error = '';

    if (!$courtId) {
        $error = 'Please choose your preferred court.';
    } elseif ($fee > 0) {
        [$pm, $ref, $error] = payment_read_input($gcash);
        if (!$error && $pm === 'gcash') {
            $up = save_image_upload('payment_proof', 'proof');
            if (isset($up['error'])) {
                $error = $up['error'];
            } elseif ($up) {
                $proof = $up['path'];
            }
        }
    }

    if (!$error) {
        [$regId, $error] = register_player($uid, $id, $courtId, $pm, $ref, $proof);
    }

    if ($error) {
        delete_upload($proof);
        flash($error, 'error');
        redirect($fromList ? "tournaments.php?view=$id" : "tournament.php?id=$id#register");
    }

    $code = registration_code($regId);
    if ($fee <= 0) {
        $how = ' This tournament is free – see you on the court!';
    } elseif ($pm === 'cash') {
        $how = ' Total: ' . money($fee) . ' – please pay ' . ($byPlayer ? 'the organizer in cash at the event.' : 'in cash at the venue.');
    } elseif ($ref || $proof) {
        $how = ' Total: ' . money($fee) . " – your GCash payment is pending verification by $verifier.";
    } else {
        $how = ' Total: ' . money($fee) . ' – send your GCash payment and add the reference number from My Reservations.';
    }
    flash("You joined {$t['name']} ($code)." . $how);
    redirect($fromList ? 'tournaments.php' : 'reservations.php#open-play');
}


// =====================================================================================
// Page
// =====================================================================================
[$code, $why] = tournament_player_state($t);
$courts = tournament_court_list($id);
$cap    = court_capacity($t, count($courts));
$venueBookable = $t['system_status'] === 'active' && $t['venue_status'] === 'available';

$isOrganizer = $byPlayer && (int)$t['organizer_id'] === (int)$uid;

$mine = row(
    "SELECT * FROM tournament_registrations WHERE tournament_id = ? AND user_id = ? AND status = 'registered'",
    [$id, $uid]
);
if ($mine) {
    $mine['court_name'] = scalar("SELECT court_name FROM courts WHERE id = ?", [$mine['court_id']]);
}

$header = [
    'name'          => $t['name'],
    'location'      => $t['venue_name'] . ', ' . $t['location'],
    'profile_image' => $t['profile_image'],
    'cover_image'   => $t['cover_image'],
];
$meta = '<div class="fb-meta">' . tournament_player_badge($t)
    . '<span>' . icon('calendar') . e(date('D, M j, Y', strtotime($t['tournament_date']))) . '</span>'
    . '<span>' . icon('clock') . tournament_span($t) . '</span></div>';
if ($isOrganizer) {
    $actions = '<a class="btn" href="open_play_manage.php?id=' . $id . '">' . icon('users') . 'Manage event</a>';
} else {
    $actions = $code === 'open' && !$mine ? '<a class="btn" href="#register">' . icon('trophy') . 'Register now</a>' : '';
}
$lead = $byPlayer
    ? 'Open Play organized by <b>' . e($t['organizer_name']) . '</b> at <b>' . e($t['venue_name']) . '</b>'
    : 'Open Play tournament at <b>' . e($t['venue_name']) . '</b>';

page_start($t['name'], 'tournaments', 'Open Play', $lead);
?>

<a class="back" href="tournaments.php"><?= icon('back') ?>Back to Open Play</a>

<?= venue_profile_header($header, ['meta' => $meta, 'actions' => $actions]) ?>

<div class="res-layout">
  <!-- Details -->
  <div>
    <div class="panel">
      <h2><?= $byPlayer ? 'Event details' : 'Tournament details' ?></h2>
      <div class="detail">
        <?php if ($byPlayer): ?>
          <div><span>Organizer</span><b><?= icon('user') ?><?= e($t['organizer_name']) ?></b></div>
        <?php endif; ?>
        <div><span>Court</span><b><?= icon('court') ?><a href="court.php?id=<?= (int)$t['venue_id'] ?>"><?= e($t['venue_name']) ?></a></b><?= $byPlayer ? '<small class="muted">' . e(implode(', ', array_column($courts, 'court_name'))) . '</small>' : '' ?></div>
        <div><span>Location</span><b><?= icon('pin') ?><?= e($t['location']) ?></b></div>
        <div><span>Date</span><b><?= icon('calendar') ?><?= e(fmt_d($t['tournament_date'])) ?></b></div>
        <div><span>Time</span><b><?= icon('clock') ?><?= tournament_span($t) ?></b><small class="muted"><?= e(tournament_hours($t)) ?> hours</small></div>
        <div><span>Skill level</span><b><?= e(skill_label($t['skill_level'])) ?></b></div>
        <div><span><?= $byPlayer ? 'Player fee' : 'Registration fee' ?></span><b><?= icon('wallet') ?><?= $fee > 0 ? money($fee) : 'Free' ?></b><?= $byPlayer && $fee > 0 ? '<small class="muted">Paid to the organizer</small>' : '' ?></div>
        <div><span>Available slots</span><b><?= icon('users') ?><?= slots_left($t) ?> of <?= (int)$t['max_participants'] ?></b></div>
        <div><span>Registration deadline</span><b><?= icon('alert') ?><?= e(fmt_dt($t['registration_deadline'])) ?></b></div>
        <div><span>Reference</span><b><?= tournament_code($t['id']) ?></b></div>
      </div>

      <?php if ($t['description']): ?>
        <h2 class="sub-h" style="margin-top:22px"><?= $byPlayer ? 'Description and rules' : 'About this tournament' ?></h2>
        <p style="margin:0"><?= nl2br(e($t['description'])) ?></p>
      <?php endif; ?>
      <?php if ($t['contact_info']): ?>
        <h2 class="sub-h" style="margin-top:22px">Contact / instructions</h2>
        <p style="margin:0"><?= e($t['contact_info']) ?></p>
      <?php endif; ?>
    </div>

    <?php if (!$byPlayer): ?>
    <div class="panel">
      <h2>Courts used</h2>
      <p class="muted">Slots are shared evenly: up to <b><?= $cap ?></b> player<?= $cap == 1 ? '' : 's' ?> per court.</p>
      <div class="tw">
        <table>
          <thead><tr><th>Court</th><th>Players</th><th>Slots left</th></tr></thead>
          <tbody>
            <?php foreach ($courts as $c): ?>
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
    <?php endif; ?>
  </div>

  <!-- Registration -->
  <div class="panel summary no-stick" id="register">
    <?php if ($isOrganizer): ?>
      <h2>You are the organizer</h2>
      <p class="muted">Players join from this page. Manage registrations, payments and the event from My Open Play.</p>
      <div class="total"><span>Players</span><b><?= (int)$t['registered'] ?> / <?= (int)$t['max_participants'] ?></b></div>
      <a class="btn block" href="open_play_manage.php?id=<?= $id ?>"><?= icon('users') ?>Manage event</a>

    <?php elseif ($mine): ?>
      <h2>You are registered</h2>
      <table>
        <tbody>
          <tr><td>Registration</td><td><b><?= registration_code($mine['id']) ?></b></td></tr>
          <tr><td>Court</td><td><?= e($mine['court_name']) ?></td></tr>
          <tr><td>Status</td><td><?= badge('registered') ?></td></tr>
          <tr><td>Payment</td><td><?= $mine['amount'] > 0 ? payment_badge($mine) : badge('paid', 'Free') ?></td></tr>
        </tbody>
      </table>
      <div class="total"><span>Amount</span><b><?= $mine['amount'] > 0 ? money($mine['amount']) : 'Free' ?></b></div>
      <a class="btn block" href="receipt.php?registration=<?= (int)$mine['id'] ?>"><?= icon('receipt') ?>View confirmation</a>
      <?php if ($mine['amount'] > 0 && $mine['payment_method'] === 'gcash' && $mine['payment_status'] !== 'paid'): ?>
        <a class="btn out block" style="margin-top:10px" href="payment.php?type=registration&amp;id=<?= (int)$mine['id'] ?>"><?= icon('wallet') ?>Submit GCash payment</a>
      <?php endif; ?>

    <?php elseif ($code !== 'open'): ?>
      <h2>Registration</h2>
      <div class="unavail-note"><?= icon('ban') ?><span><?= e($why) ?></span></div>
      <a class="btn out block" style="margin-top:16px" href="tournaments.php">See other tournaments</a>

    <?php else: ?>
      <h2>Reserve your slot</h2>
      <form method="post" enctype="multipart/form-data" id="regForm"
            data-confirm="Register for <?= e($t['name']) ?> on <?= e(fmt_d($t['tournament_date'])) ?>? Total: <?= $fee > 0 ? e(money($fee)) : 'Free' ?>.">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">

        <h2 class="sub-h">Choose your court</h2>
        <div class="court-choice" role="radiogroup" aria-label="Preferred court">
          <?php foreach ($courts as $i => $c): ?>
            <?php
            $left = max(0, $cap - (int)$c['registered']);
            $usable = $venueBookable && $c['status'] === 'available' && $left > 0;
            ?>
            <label class="choice<?= $usable ? '' : ' off' ?>">
              <input type="radio" name="court_id" value="<?= (int)$c['id'] ?>" required <?= $usable ? '' : 'disabled' ?> <?= $usable && count($courts) === 1 ? 'checked' : '' ?>>
              <span>
                <b><?= e($c['court_name']) ?></b>
                <small><?= !$usable ? ($left < 1 ? 'Full' : 'Unavailable') : $left . ' slot' . ($left == 1 ? '' : 's') . ' left' ?></small>
              </span>
            </label>
          <?php endforeach; ?>
        </div>

        <?php if ($fee > 0): ?>
          <?= payment_fields($gcash, $fee, '', $byPlayer ? 'Pay the organizer in cash at the event.' : 'Pay in cash at the venue.', $payee) ?>
        <?php endif; ?>

        <div class="total"><span>Total amount</span><b><?= $fee > 0 ? money($fee) : 'Free' ?></b></div>
        <button class="btn block lg"><?= icon('check') ?>Confirm Registration</button>
        <p class="muted" style="font-size:.88rem;margin:12px 0 0">One slot per player. You can cancel within 1 hour after registering from My Reservations.</p>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php page_end();
