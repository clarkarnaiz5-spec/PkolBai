<?php
// =====================================================================================
// Submit a GCash payment for ONE of the player's own unpaid bookings:
//   ?type=reservation&id=..   court reservation
//   ?type=registration&id=..  Open Play registration
// The player sends the reference number and (optionally) a screenshot. The payment stays
// Unpaid / "Pending verification" until the Court Admin (or, for a player-organized event,
// the organizer) checks it and marks it Paid.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_role('user');

$uid  = $_SESSION['user']['id'];
$type = ($_GET['type'] ?? $_POST['type'] ?? '') === 'registration' ? 'registration' : 'reservation';
$id   = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

// ---- Load the booking (only the player's own) ----
if ($type === 'reservation') {
    $r = row(
        "SELECT r.*, r.total_amount AS amount, v.name venue_name, v.gcash_name, v.gcash_number, c.court_name
         FROM reservations r
         JOIN courts c ON c.id = r.court_id
         JOIN venues v ON v.id = c.venue_id
         WHERE r.id = ? AND r.user_id = ? AND r.status <> 'cancelled'",
        [$id, $uid]
    );
    $table = 'reservations';
    $code  = $r ? res_code($r['id']) : '';
    $what  = $r ? $r['venue_name'] . ', ' . $r['court_name'] . ' – ' . fmt_d($r['reservation_date']) . ' ' . fmt_span($r) : '';
} else {
    $r = row(
        "SELECT tr.*, t.name tournament_name, t.tournament_date, t.organizer_id, t.organizer_gcash_name, t.organizer_gcash_number,
                v.name venue_name, v.gcash_name, v.gcash_number
         FROM tournament_registrations tr
         JOIN tournaments t ON t.id = tr.tournament_id
         JOIN venues v ON v.id = t.venue_id
         WHERE tr.id = ? AND tr.user_id = ? AND tr.status = 'registered' AND t.status = 'scheduled' AND tr.amount > 0",
        [$id, $uid]
    );
    $table = 'tournament_registrations';
    $code  = $r ? registration_code($r['id']) : '';
    $what  = $r ? $r['tournament_name'] . ' at ' . $r['venue_name'] . ' – ' . fmt_d($r['tournament_date']) : '';
}

if (!$r || $r['payment_method'] !== 'gcash' || $r['payment_status'] === 'paid') {
    flash('A GCash payment cannot be submitted for this booking.', 'error');
    redirect('reservations.php' . ($type === 'registration' ? '#open-play' : ''));
}

$byOrganizer = $type === 'registration' && is_player_event($r);
$gcash = $type === 'registration' ? tournament_gcash($r) : venue_gcash($r);
$checker = $byOrganizer ? 'the organizer' : 'the court';
$err = '';

// ---- Save ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $ref = trim($_POST['payment_reference'] ?? '');
    $up  = null;

    if ($ref !== '' && !valid_reference($ref)) {
        $err = 'GCash reference number should be 6–30 letters/numbers.';
    } else {
        $up = save_image_upload('payment_proof', 'proof');
        if (isset($up['error'])) {
            $err = $up['error'];
        } elseif ($ref === '' && !$up && empty($r['payment_proof'])) {
            $err = 'Please enter the GCash reference number or attach a screenshot.';
        }
    }

    if (!$err) {
        $proof = $up['path'] ?? $r['payment_proof'];
        // payment_status is NOT changed here: only the Court Admin marks a payment as Paid.
        $q = $pdo->prepare("UPDATE $table SET payment_reference = ?, payment_proof = ? WHERE id = ? AND user_id = ? AND payment_status = 'unpaid'");
        $q->execute([$ref !== '' ? $ref : $r['payment_reference'], $proof, $id, $uid]);

        if ($up && $r['payment_proof'] && $r['payment_proof'] !== $proof) {
            delete_upload($r['payment_proof']);
        }
        flash("Payment details sent for $code. " . ucfirst($checker) . ' will verify your GCash payment and mark it as Paid.');
        redirect('reservations.php' . ($type === 'registration' ? '#open-play' : ''));
    }
}

page_start('Submit GCash payment', 'reservations', null, e($code) . ' · ' . e($what));
?>

<a class="back" href="reservations.php<?= $type === 'registration' ? '#open-play' : '' ?>"><?= icon('back') ?>Back to My Reservations</a>

<div class="narrow">
  <div class="panel">
    <?php if ($err): ?><?= alert_html($err, 'error') ?><?php endif; ?>

    <?php if (!$gcash): ?>
      <?= alert_html($byOrganizer
          ? 'The organizer has not added GCash details, so the GCash number cannot be shown. Please contact the organizer or pay in cash at the event.'
          : 'This court has not added its GCash account details yet, so the GCash number cannot be shown. Please contact the court or pay in cash at the venue.', 'warn') ?>
    <?php else: ?>
      <?= gcash_card($gcash, $r['amount']) ?>
    <?php endif; ?>

    <p class="muted">Current status: <?= payment_badge($r) ?></p>

    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="type" value="<?= $type ?>">
      <input type="hidden" name="id" value="<?= $id ?>">

      <div class="grid">
        <div>
          <label for="ref">GCash reference number</label>
          <input name="payment_reference" id="ref" maxlength="30" placeholder="e.g. 1234 567 890123" value="<?= e($_POST['payment_reference'] ?? $r['payment_reference'] ?? '') ?>">
          <span class="hint">Shown on your GCash receipt.</span>
        </div>
        <div>
          <label for="proof">Payment screenshot <?= $r['payment_proof'] ? '(replace)' : '(optional)' ?></label>
          <input type="file" name="payment_proof" id="proof" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-max="<?= PAYMENT_PROOF_MAX_MB * 1048576 ?>">
          <span class="hint">
            JPG, PNG or WebP, up to <?= PAYMENT_PROOF_MAX_MB ?> MB.
            <?php if ($r['payment_proof']): ?><?= proof_link('user', $type, $r['id']) ?> already sent.<?php endif; ?>
          </span>
        </div>
      </div>

      <div class="form-actions">
        <button class="btn"><?= icon('check') ?>Send payment details</button>
        <small class="muted">Your payment stays <b>Pending verification</b> until <?= $checker ?> marks it as Paid.</small>
      </div>
    </form>
  </div>
</div>

<?php page_end();
