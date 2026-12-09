<?php
// =====================================================================================
// Reservation helpers (shared by the Court Admin and Player pages)
// =====================================================================================

function res_code($id)
{
    return 'PCR-' . str_pad((int)$id, 5, '0', STR_PAD_LEFT);
}

function hrs($n)
{
    return (int)$n . ' Hour' . ((int)$n === 1 ? '' : 's');
}

function hour_label($h)
{
    return date('g:i A', mktime((int)$h, 0, 0));
}

function pay_method_label($m)
{
    return $m === 'gcash' ? 'GCash' : 'Cash';
}

function day_night_label($day, $night)
{
    if ($day && $night) {
        return "Day {$day}h + Night {$night}h";
    }
    return $night ? "Night {$night}h" : "Day {$day}h";
}

// SQL piece that is true while a reservation can still be cancelled by the player.
// It uses the DATABASE clock and the stored submitted_at, so the browser's clock or an edited request has no effect.
// The court booking of a scheduled player Open Play event is cancelled through that event instead
// (My Open Play > Cancel event), so the event and its booking never get out of step.
const CAN_CANCEL_SQL = "(r.status = 'reserved' AND r.submitted_at >= NOW() - INTERVAL 60 MINUTE
    AND NOT EXISTS (SELECT 1 FROM tournaments te WHERE te.reservation_id = r.id AND te.status = 'scheduled'))";

// Books ONE court for a player. Runs inside the CALLER's transaction (reserve.php, player Open Play events).
//   Locks the court row so two players cannot book the same hour of the SAME court at the same moment,
//   re-checks that the court is STILL bookable (not suspended / closed), checks the venue's hours and
//   maximum length, prices hour by hour and refuses any overlap with a reservation or Open Play tournament.
//   $start / $end are hour offsets of booking day $date (see includes/schedule.php).
// Returns [$reservationId, $quote, $error].
function book_court($userId, $courtId, $date, $start, $end, $method, $ref, $proof)
{
    global $pdo;

    $locked = row(
        "SELECT c.id, v.day_price, v.night_price, v.open_time, v.close_time, v.open_24h, v.max_booking_hours
         FROM courts c
         JOIN venues v ON v.id = c.venue_id
         WHERE c.id = ? AND " . BOOKABLE_SQL . "
         FOR UPDATE",
        [$courtId]
    );
    if (!$locked) {
        return [0, null, 'This court is no longer available for booking.'];
    }

    $qt = quote_range($locked, $date, $start, $end);
    if (isset($qt['error'])) {
        return [0, null, $qt['error']];
    }
    if (strtotime($qt['start_at']) < time()) {
        return [0, null, 'That time has already passed.'];
    }

    // Overlap by real date-time, so 11 PM - 4 AM also blocks the next morning
    $hit = court_time_conflict($courtId, $qt['start_at'], $qt['end_at']);
    if ($hit === 'reservation') {
        return [0, null, 'Part of that time is already reserved. Please choose different times.'];
    }
    if ($hit === 'tournament') {
        return [0, null, 'Part of that time is used by an Open Play tournament. Please choose different times.'];
    }

    // reservation_date = real start date; start_time / end_time = clock times; start_at / end_at = full date-times
    $pdo->prepare(
        "INSERT INTO reservations
            (user_id, court_id, reservation_date, start_time, end_time, start_at, end_at,
             duration_hours, day_hours, night_hours, total_amount,
             payment_method, payment_status, payment_reference, payment_proof, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', ?, ?, 'reserved')"
    )->execute([
        $userId, $courtId,
        substr($qt['start_at'], 0, 10), substr($qt['start_at'], 11), substr($qt['end_at'], 11),
        $qt['start_at'], $qt['end_at'],
        $qt['hours'], $qt['day_hours'], $qt['night_hours'], $qt['total'],
        $method, $ref, $proof,
    ]);

    return [(int)$pdo->lastInsertId(), $qt, ''];
}

// Allowed only for reservations of this player; returns true when the cancellation was applied.
function player_cancel($reservationId, $userId)
{
    global $pdo;
    $q = $pdo->prepare(
        "UPDATE reservations r
         SET r.status = 'cancelled'
         WHERE r.id = ? AND r.user_id = ? AND " . CAN_CANCEL_SQL
    );
    $q->execute([$reservationId, $userId]);
    return $q->rowCount() === 1;
}

// Payment toggle / cancel by the Court Admin - only for reservations of courts in THEIR venue.
function court_admin_reservation_action($venueId)
{
    global $pdo;

    $id = (int)($_POST['id'] ?? 0);
    $r = row(
        "SELECT r.*
         FROM reservations r
         JOIN courts c ON c.id = r.court_id
         WHERE r.id = ? AND c.venue_id = ?",
        [$id, $venueId]
    );

    if (!$r) {
        flash('Reservation not found.', 'error');
        return;
    }
    if ($r['status'] === 'cancelled') {
        flash('A cancelled reservation cannot be changed.', 'error');
        return;
    }

    if (isset($_POST['payment'])) {
        $to = $_POST['payment'] === 'paid' ? 'paid' : 'unpaid';
        $pdo->prepare("UPDATE reservations SET payment_status = ? WHERE id = ?")->execute([$to, $id]);
        flash(res_code($id) . ' marked as ' . ucfirst($to) . '.');
    } elseif (($_POST['status'] ?? '') === 'cancelled' && $r['status'] === 'reserved') {
        $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ? AND status = 'reserved'")->execute([$id]);

        // A player's Open Play event on this booking cannot take place without the court: cancel it too.
        $event = row("SELECT id, name FROM tournaments WHERE reservation_id = ? AND status = 'scheduled'", [$id]);
        if ($event) {
            $pdo->prepare(
                "UPDATE tournaments SET status = 'cancelled', registration_status = 'closed' WHERE id = ?"
            )->execute([$event['id']]);
            flash(res_code($id) . ' cancelled. The player\'s Open Play event "' . $event['name'] . '" on this booking was cancelled too.');
        } else {
            flash(res_code($id) . ' cancelled.');
        }
    }
}

// ---------- Time picker (reserve.php and the player Open Play form) ----------

// The hour grid with Start / End lists. $slots = slot_states(), $sch = venue_schedule(),
// $cfg = settings passed to slot_picker_script(). Needs a summary with #sum, #total and #go on the page.
function slot_picker_html($slots, $sch, $cfg, $courtName, $date)
{
    $freeCount = count(array_filter($slots, fn($x) => $x['state'] === 'free' && $x['start']));
    $stateLabels = ['booked' => 'Booked', 'event' => 'Open Play', 'past' => 'Unavailable'];

    ob_start(); ?>
      <div class="legend" aria-hidden="true">
        <span><i></i>Available</span>
        <span><i class="sel"></i>Selected</span>
        <span><i class="booked"></i>Booked</span>
        <span><i class="event"></i>Open Play</span>
        <span><i class="past"></i>Unavailable</span>
      </div>

      <?php if (!$freeCount): ?>
        <?= alert_html('No free hours on this court for ' . fmt_d($date) . '. Try another court or date above.', 'warn') ?>
      <?php endif; ?>

      <div class="slots" id="slots" role="group" aria-label="Hours of <?= e($courtName) ?>">
        <?php foreach ($slots as $x): ?>
          <?php
          if (!$x['start']) {
              continue;
          }
          $label = $stateLabels[$x['state']] ?? ($x['night'] ? 'Night' : 'Day');
          $when = $x['label'] . ($x['next'] ? ', ' . $cfg['nextShort'] : '');
          ?>
          <button type="button"
                  class="slot <?= $x['state'] === 'free' ? '' : $x['state'] ?><?= $x['next'] ? ' next' : '' ?>"
                  data-h="<?= $x['h'] ?>"
                  <?= $x['state'] !== 'free' ? 'disabled' : 'aria-pressed="false"' ?>
                  aria-label="<?= e($when . ', ' . strtolower($label)) ?>">
            <?= e($x['label']) ?>
            <small><?= $x['next'] ? e($cfg['nextShort']) . ', ' : '' ?><?= $label ?></small>
          </button>
        <?php endforeach; ?>
      </div>

      <p class="muted" style="font-size:.9rem;margin:0 0 16px">
        Tap a start hour, then tap a later hour to make the booking longer. Or use the lists below.
        <?= $sch['overnight'] || $sch['is24'] ? 'Bookings can run past midnight; the end time shows the next day’s date.' : '' ?>
      </p>

      <div class="grid">
        <div><label for="start">Start time</label><select name="start" id="start" required></select></div>
        <div><label for="end">End time</label><select name="end" id="end" required></select></div>
      </div>
<?php
    return ob_get_clean();
}

// The script behind the time picker: builds the Start / End lists and the live price summary.
// $cfg: court, date, dateShort, nextShort, windowEnd, maxLen, dayPrice, nightPrice, slots.
function slot_picker_script($cfg)
{
    ob_start(); ?>
<script>
// ---------- Reservation form: time selection and live summary ----------
const C = <?= json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

const $ = id => document.getElementById(id);
const esc = s => String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
const clock = h => {
  const c = h % 24;
  return ((c % 12) || 12) + ':00 ' + (c < 12 ? 'AM' : 'PM');
};
const fmt = h => clock(h) + (h >= 24 ? ' (' + C.nextShort + ')' : '');    // offsets of 24+ fall on the next day
const peso = n => '₱' + n.toLocaleString('en-PH', {minimumFractionDigits: Number.isInteger(n) ? 0 : 2, maximumFractionDigits: 2});

// hour offset -> booked/past, night price, start allowed
const off = {}, night = {}, canStart = {};
C.slots.forEach(x => {
  off[x.h] = x.off;
  night[x.h] = x.night;
  canStart[x.h] = x.start;
});

const isNight = h => night[h] === true;
const opt = (h, text) => {
  const o = document.createElement('option');
  o.value = h;
  o.textContent = text ?? fmt(h);
  return o;
};
const sel = id => parseInt($(id).value);

function buildStarts() {
  const s = $('start');
  s.innerHTML = '';
  C.slots.filter(x => !x.off && x.start).forEach(x => s.appendChild(opt(x.h)));
  if (!s.options.length) s.appendChild(opt('', 'No free times'));
  buildEnds();
}

function buildEnds(keepEnd) {
  const e = $('end');
  const s = sel('start');
  e.innerHTML = '';
  // every consecutive free hour, up to the closing time and the court's maximum booking length (may pass midnight)
  if (!isNaN(s)) {
    for (let t = s + 1; t - s <= C.maxLen && (C.windowEnd === null || t <= C.windowEnd) && off[t - 1] === false; t++) {
      e.appendChild(opt(t));
    }
  }
  if (!e.options.length) e.appendChild(opt('', '—'));
  if (keepEnd && [...e.options].some(o => o.value == keepEnd)) e.value = keepEnd;
  summary();
}

// Highlight the chosen hours in the slot grid
function paint() {
  const s = sel('start'), e = sel('end');
  document.querySelectorAll('#slots .slot[data-h]').forEach(b => {
    const h = +b.dataset.h;
    const on = !isNaN(s) && !isNaN(e) && h >= s && h < e;
    b.classList.toggle('sel', on);
    if (!b.disabled) b.setAttribute('aria-pressed', on ? 'true' : 'false');
  });
}

function summary() {
  paint();
  const s = sel('start'), e = sel('end'), rows = $('sum');
  const amount = $('gcAmount');

  if (isNaN(s) || isNaN(e) || e <= s) {
    rows.innerHTML = '<tr><td colspan="2">Select a start and end time.</td></tr>';
    $('total').textContent = peso(0);
    if (amount) amount.textContent = peso(0);
    $('go').disabled = true;
    return;
  }

  let d = 0, n = 0;
  for (let t = s; t < e; t++) isNight(t) ? n++ : d++;

  const rate = d && n
    ? `Day ${d} h × ${peso(C.dayPrice)}<br>Night ${n} h × ${peso(C.nightPrice)}`
    : peso(d ? C.dayPrice : C.nightPrice) + ' per hour (' + (d ? 'day' : 'night') + ')';
  const at = h => (h >= 24 ? C.nextShort : C.dateShort) + ', ' + clock(h);
  const nextNote = (e >= 24) !== (s >= 24) ? ' <small class="muted">(next day)</small>' : '';

  rows.innerHTML =
    `<tr><td>Court</td><td>${esc(C.court)}</td></tr>` +
    `<tr><td>Start</td><td>${esc(at(s))}</td></tr>` +
    `<tr><td>End</td><td>${esc(at(e))}${nextNote}</td></tr>` +
    `<tr><td>Duration</td><td>${d + n} hour${d + n > 1 ? 's' : ''}</td></tr>` +
    `<tr><td>Rate</td><td>${rate}</td></tr>`;

  const total = peso(d * C.dayPrice + n * C.nightPrice);
  $('total').textContent = total;
  if (amount) amount.textContent = total;
  $('go').disabled = false;
}

// Slot grid: first tap = start (1 hour). A later free hour with no booked hour in between extends the booking.
document.querySelectorAll('#slots .slot[data-h]:not(:disabled)').forEach(b => b.addEventListener('click', () => {
  const h = +b.dataset.h, s = sel('start'), e = sel('end');
  let free = !isNaN(s) && h >= e && h > s && h + 1 - s <= C.maxLen;
  for (let t = s; free && t <= h; t++) {
    if (off[t] !== false) free = false;
  }
  if (free && e - s >= 1) {
    buildEnds(h + 1);
  } else {
    $('start').value = h;
    buildEnds(h + 1);
  }
}));

$('start').addEventListener('change', () => buildEnds());
$('end').addEventListener('change', summary);
buildStarts();
</script>
<?php
    return ob_get_clean();
}
