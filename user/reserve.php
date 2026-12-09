<?php
// =====================================================================================
// Reserve ONE specific court of a pickleball venue.
//   ?court=ID, or ?venue=ID to start with its first bookable court.
// The hours follow the venue's own schedule (includes/schedule.php): a booking may run past midnight,
// e.g. 11:00 PM to 4:00 AM, and is stored with its real start and end date-time (start_at / end_at).
// Hours used by an Open Play tournament on this court are shown as taken.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_role('user');

$uid = $_SESSION['user']['id'];

// ---- Which court ----
$courtId = (int)($_GET['court'] ?? $_POST['court'] ?? 0);
if (!$courtId && ($vid = (int)($_GET['venue'] ?? 0))) {
    $courtId = (int)scalar(
        "SELECT c.id FROM courts c WHERE c.venue_id = ? ORDER BY (c.status = 'available') DESC, c.id LIMIT 1",
        [$vid]
    );
}

$court = row(
    "SELECT c.id, c.venue_id, c.court_name, c.status,
            v.name venue_name, v.location, v.description, v.day_price, v.night_price,
            v.open_time, v.close_time, v.open_24h, v.max_booking_hours, v.profile_image, v.cover_image,
            v.gcash_name, v.gcash_number,
            v.status venue_status, v.system_status,
            ca.name admin_name, ca.contact_number admin_contact
     FROM courts c
     JOIN venues v ON v.id = c.venue_id
     LEFT JOIN users ca ON ca.id = v.owner_id AND ca.role = 'court_admin'
     WHERE c.id = ?",
    [$courtId]
);
if (!$court) {
    flash('Court not found.', 'error');
    redirect('find_court.php');
}
if ($why = court_unavailable_reason($court['status'], $court['venue_status'], $court['system_status'])) {
    flash($why, 'error');
    redirect("court.php?id={$court['venue_id']}");
}

$venueCourts = rows("SELECT id, court_name, status FROM courts WHERE venue_id = ? ORDER BY id", [$court['venue_id']]);
$gcash = venue_gcash($court);

// ---- Date = the day the opening STARTS (today or later, within MAX_ADVANCE_DAYS) ----
// Yesterday is allowed only while yesterday's after-midnight opening is still running.
$today   = date('Y-m-d');
$last    = date('Y-m-d', strtotime('+' . MAX_ADVANCE_DAYS . ' days'));
$minDate = booking_min_date($court);
$date    = $_GET['date'] ?? $_POST['date'] ?? $today;
if (!valid_date($date) || $date < $minDate || $date > $last) {
    $date = $today;
}


// =====================================================================================
// Save the reservation
// =====================================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $start = (int)($_POST['start'] ?? 0);
    $end   = (int)($_POST['end'] ?? 0);
    $qt = null;
    $code = null;
    $proof = null;

    [$pm, $ref, $error] = payment_read_input($gcash);

    // Optional GCash screenshot (saved first; removed again if the booking fails)
    if (!$error && $pm === 'gcash') {
        $up = save_image_upload('payment_proof', 'proof');
        if (isset($up['error'])) {
            $error = $up['error'];
        } elseif ($up) {
            $proof = $up['path'];
        }
    }

    if (!$error) {
        try {
            $pdo->beginTransaction();

            [$resId, $qt, $error] = book_court($uid, $courtId, $date, $start, $end, $pm, $ref, $proof);

            if ($error) {
                $pdo->rollBack();
            } else {
                $code = res_code($resId);
                $pdo->commit();
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('reserve.php: ' . $ex->getMessage());
            $error = 'Something went wrong while saving your reservation. Please try again.';
        }
    }

    if ($error) {
        delete_upload($proof);
        flash($error, 'error');
        redirect("reserve.php?court=$courtId&date=$date");
    }

    if ($pm === 'cash') {
        $how = ' – please pay in cash at the venue.';
    } elseif ($ref || $proof) {
        $how = ' – your GCash payment is pending verification by the Court Admin.';
    } else {
        $how = ' – send your GCash payment and add the reference number from My Reservations.';
    }
    flash("Reservation $code submitted! Total: " . money($qt['total']) . $how . ' You can cancel it within 1 hour from My Reservations.');
    redirect('reservations.php');
}


// =====================================================================================
// Page
// =====================================================================================

// Every hour of this opening (start hours + the hours a booking may run into, also after midnight)
$sch = venue_schedule($court);
$slots = slot_states($courtId, $court, $date);
$nextDay = date('Y-m-d', strtotime("$date +1 day"));

$cfg = [
    'court'      => $court['venue_name'] . ' – ' . $court['court_name'],
    'date'       => fmt_d($date),
    'dateShort'  => date('M j', strtotime($date)),
    'nextShort'  => date('M j', strtotime($nextDay)),
    'windowEnd'  => $sch['window_end'],
    'maxLen'     => $sch['max'],
    'dayPrice'   => (float)$court['day_price'],
    'nightPrice' => (float)$court['night_price'],
    'slots'      => $slots,
];

page_start('Reserve a court', 'find_court', 'Find Court', '<b>' . e($court['venue_name']) . '</b>, ' . e($court['location']));
?>

<a class="back" href="court.php?id=<?= (int)$court['venue_id'] ?>"><?= icon('back') ?>Back to <?= e($court['venue_name']) ?></a>

<!-- Court and date -->
<div class="panel">
  <form method="get" class="grid" style="margin-bottom:0" id="pick">
    <div>
      <label for="courtSel">Court</label>
      <select name="court" id="courtSel" onchange="this.form.submit()">
        <?php foreach ($venueCourts as $vc): ?>
          <option value="<?= (int)$vc['id'] ?>" <?= (int)$vc['id'] === (int)$courtId ? 'selected' : '' ?> <?= $vc['status'] !== 'available' ? 'disabled' : '' ?>>
            <?= e($vc['court_name']) ?><?= $vc['status'] !== 'available' ? ' (unavailable)' : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="dateSel">Date</label>
      <input type="date" name="date" id="dateSel" value="<?= e($date) ?>" min="<?= e($minDate) ?>" max="<?= e($last) ?>" onchange="this.form.submit()">
      <span class="hint">The day your booking starts.</span>
    </div>
    <div>
      <label>Prices</label>
      <div class="prices" style="margin:0">
        <span class="price-chip"><?= icon('sun') ?>Day <b><?= money($court['day_price']) ?>/hr</b></span>
        <span class="price-chip"><?= icon('moon') ?>Night <b><?= money($court['night_price']) ?>/hr</b></span>
      </div>
    </div>
    <noscript><div><button class="btn out">Show times</button></div></noscript>
  </form>

  <div class="prices" style="margin:14px 0 0">
    <span class="price-chip"><?= icon('clock') ?>Opening hours <b><?= e(hours_text($court)) ?></b></span>
    <span class="price-chip"><?= icon('calendar') ?><?= e(max_booking_text($court)) ?></span>
  </div>

  <?php if ($court['description']): ?>
    <p class="muted" style="margin:16px 0 0"><?= e($court['description']) ?></p>
  <?php endif; ?>
</div>

<form method="post" id="rf" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <input type="hidden" name="court" value="<?= $courtId ?>">
  <input type="hidden" name="date" value="<?= e($date) ?>">

  <div class="res-layout">
    <!-- Time and payment -->
    <div class="panel">
      <div class="head">
        <h2>Choose your time</h2>
        <span class="muted"><?= e($court['court_name']) ?>, <?= fmt_d($date) ?></span>
      </div>

      <?= slot_picker_html($slots, $sch, $cfg, $court['court_name'], $date) ?>

      <?= payment_fields($gcash, 0, 'gcAmount') ?>

      <div class="notice">
        <?= icon('clock') ?>
        <div>You can cancel within <b>1 hour</b> after booking. After that, only the Court Admin can change the reservation.</div>
      </div>
    </div>

    <!-- Summary -->
    <div class="panel summary">
      <h2>Reservation summary</h2>
      <table><tbody id="sum"></tbody></table>
      <div class="total"><span>Total amount</span><b id="total">₱0</b></div>
      <button class="btn block lg" id="go"><?= icon('check') ?>Confirm Reservation</button>
      <a class="btn out block" href="court.php?id=<?= (int)$court['venue_id'] ?>" style="margin-top:10px">Back</a>
    </div>
  </div>
</form>

<?= slot_picker_script($cfg) ?>

<?php page_end();
