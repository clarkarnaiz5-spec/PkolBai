<?php
// =====================================================================================
// Open Play on the PLAYER side: list status, the Create Open Play popup (4 steps),
// court availability for that popup, and the shared cards / popups of the player pages
// (user/tournaments.php, user/my_open_play.php).
//
// Nothing here changes how Open Play works: creating still books the court through
// create_player_event() (same hours, prices, overlap and payment rules), and joining still
// goes through register_player() on user/tournament.php (capacity, duplicates, deadline,
// the player's own schedule – all checked again on the server inside a transaction).
// =====================================================================================


// ---------- Status shown to players ----------

// [badge colour, label]: Open, Full, Upcoming (registration closed), In progress, Completed, Cancelled
function open_play_status($t)
{
    [$code] = tournament_player_state($t);
    $map = [
        'open'        => ['open', 'Open'],
        'full'        => ['full', 'Full'],
        'closed'      => ['scheduled', 'Upcoming'],
        'deadline'    => ['scheduled', 'Upcoming'],
        'unavailable' => ['scheduled', 'Upcoming'],
        'started'     => ['scheduled', 'In progress'],
        'ended'       => ['completed', 'Completed'],
        'cancelled'   => ['cancelled', 'Cancelled'],
    ];
    return $map[$code];
}

function open_play_badge($t)
{
    [$c, $label] = open_play_status($t);
    return badge($c, $label);
}

// Registered players of several events at once: [tournament_id => [rows]]
function open_play_players($ids)
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $out = [];
    foreach (rows(
        "SELECT tr.id, tr.tournament_id, tr.user_id, tr.status, tr.registered_at, tr.cancelled_at,
                tr.payment_status, tr.amount, u.name, c.court_name
         FROM tournament_registrations tr
         JOIN users u ON u.id = tr.user_id
         JOIN courts c ON c.id = tr.court_id
         WHERE tr.tournament_id IN ($marks)
         ORDER BY tr.status = 'cancelled', tr.registered_at, tr.id",
        $ids
    ) as $r) {
        $out[(int)$r['tournament_id']][] = $r;
    }
    return $out;
}

// Courts of several events with players per court: [tournament_id => [rows]]
function open_play_courts($ids)
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $out = [];
    foreach (rows(
        "SELECT tc.tournament_id, c.id, c.court_name, c.status,
                (SELECT COUNT(*) FROM tournament_registrations tr
                  WHERE tr.tournament_id = tc.tournament_id AND tr.court_id = c.id AND tr.status = 'registered') AS registered
         FROM tournament_courts tc
         JOIN courts c ON c.id = tc.court_id
         WHERE tc.tournament_id IN ($marks)
         ORDER BY c.id",
        $ids
    ) as $r) {
        $out[(int)$r['tournament_id']][] = $r;
    }
    return $out;
}


// ---------- Create Open Play: courts and availability ----------

// Every court a player may book, grouped by venue (published, not suspended, court available).
function open_play_venues()
{
    $venues = [];
    foreach (rows(
        "SELECT c.id AS court_id, c.court_name, v.*
         FROM courts c
         JOIN venues v ON v.id = c.venue_id
         WHERE " . BOOKABLE_SQL . "
         ORDER BY v.name, v.id, c.id"
    ) as $r) {
        $vid = (int)$r['id'];
        if (!isset($venues[$vid])) {
            $venues[$vid] = $r + ['courts' => []];
        }
        $venues[$vid]['courts'][] = ['id' => (int)$r['court_id'], 'court_name' => $r['court_name']];
    }
    return $venues;
}

// The event's real start / end from the date and clock hours chosen by the player.
// An end hour at or before the start hour means the next day (e.g. 10 PM – 1 AM).
function open_play_times($date, $sH, $eH)
{
    $e = $eH <= $sH ? $eH + 24 : $eH;
    return [offset_dt($date, $sH), offset_dt($date, $e)];
}

// Which "booking day" and hour offsets of this venue match the chosen times (see includes/schedule.php).
// Normally the same date; for a venue that closes after midnight, 1 AM may belong to the opening
// that started the evening before. Returns ['date', 'start', 'end', 'quote'] or ['error' => ...].
function event_booking_window($v, $date, $sH, $eH)
{
    $e = $eH <= $sH ? $eH + 24 : $eH;
    $qt = quote_range($v, $date, $sH, $e);
    if (!isset($qt['error'])) {
        return ['date' => $date, 'start' => $sH, 'end' => $e, 'quote' => $qt];
    }
    $sch = venue_schedule($v);
    if ($sch['overnight'] && $sH + 24 <= $sch['last_start']) {
        $prev = date('Y-m-d', strtotime("$date -1 day"));
        $qt2 = quote_range($v, $prev, $sH + 24, $e + 24);
        if (!isset($qt2['error'])) {
            return ['date' => $prev, 'start' => $sH + 24, 'end' => $e + 24, 'quote' => $qt2];
        }
    }
    return ['error' => $qt['error']];
}

// Step 1 values: date, start hour, end hour. Returns [$data, $error].
function open_play_when_input($src)
{
    $date = (string)($src['date'] ?? '');
    $sH = (string)($src['start_hour'] ?? '');
    $eH = (string)($src['end_hour'] ?? '');
    $okHour = fn($h) => ctype_digit($h) && (int)$h >= 0 && (int)$h <= 23;

    if (!valid_date($date)) {
        return [null, 'Please choose the playing date.'];
    }
    if (!$okHour($sH) || !$okHour($eH)) {
        return [null, 'Please choose the start and end time.'];
    }
    if ((int)$sH === (int)$eH) {
        return [null, 'The end time must be different from the start time.'];
    }
    $last = date('Y-m-d', strtotime('+' . MAX_ADVANCE_DAYS . ' days'));
    if ($date < date('Y-m-d') || $date > $last) {
        return [null, 'Please choose a date from today up to ' . MAX_ADVANCE_DAYS . ' days ahead.'];
    }
    [$startAt, $endAt] = open_play_times($date, (int)$sH, (int)$eH);
    if (strtotime($startAt) <= time()) {
        return [null, 'That start time has already passed.'];
    }
    if ((strtotime($endAt) - strtotime($startAt)) / 3600 > BOOKING_MAX_HOURS_CAP) {
        return [null, 'An Open Play can be at most ' . BOOKING_MAX_HOURS_CAP . ' hours long.'];
    }
    return [['date' => $date, 'start_hour' => (int)$sH, 'end_hour' => (int)$eH, 'start_at' => $startAt, 'end_at' => $endAt], ''];
}

// Availability of every bookable court for the chosen time (used by step 2 of the popup).
// Read-only: the real check happens again when the event is created.
function open_play_availability($userId, $when)
{
    $out = ['courts' => [], 'venues' => [], 'clash' => ''];
    $out['clash'] = player_time_conflict($userId, $when['start_at'], $when['end_at'], 0)
        ? 'You already have a court reservation or Open Play registration at this time.'
        : '';

    foreach (open_play_venues() as $vid => $v) {
        $gc = venue_gcash($v);
        $out['venues'][$vid] = ['gcash' => $gc ? ['name' => $gc['name'], 'number' => gcash_format($gc['number']), 'raw' => $gc['number']] : null];

        $win = event_booking_window($v, $when['date'], $when['start_hour'], $when['end_hour']);
        foreach ($v['courts'] as $c) {
            $info = ['free' => false, 'reason' => '', 'total' => 0, 'hours' => 0];
            if (isset($win['error'])) {
                $info['reason'] = 'Closed at this time (' . hours_text($v) . ')';
            } elseif ($win['quote']['hours'] > venue_schedule($v)['max']) {
                $info['reason'] = 'Too long for this court';
            } else {
                $hit = court_time_conflict($c['id'], $win['quote']['start_at'], $win['quote']['end_at']);
                if ($hit) {
                    $info['reason'] = $hit === 'tournament' ? 'Used by Open Play' : 'Already booked';
                } else {
                    $info = ['free' => true, 'reason' => '', 'total' => $win['quote']['total'], 'hours' => $win['quote']['hours'],
                             'day' => $win['quote']['day_hours'], 'night' => $win['quote']['night_hours']];
                }
            }
            $out['courts'][$c['id']] = $info;
        }
    }
    return $out;
}


// ---------- Create Open Play: save ----------

// Reads the whole popup and creates the event (court booking + event in one transaction).
// Returns [$eventId, $reservationId, $quote, $error, $step] – $step = popup step to show for the error.
function create_open_play_from_form($userId, $src)
{
    [$when, $err] = open_play_when_input($src);
    if ($err) {
        return [0, 0, null, $err, 1];
    }

    // Step 1 + 3: event details (title, description, players, fee, skill, instructions, deadline, GCash)
    [$d, $err] = player_event_read_input($src);
    if ($err) {
        $step = preg_match('/event name|description/i', $err) ? 1 : 3;
        return [0, 0, null, $err, $step];
    }

    // Step 2: the court (must still be bookable)
    $courtId = (int)($src['court'] ?? 0);
    $v = $courtId ? row(
        "SELECT v.* FROM courts c JOIN venues v ON v.id = c.venue_id WHERE c.id = ? AND " . BOOKABLE_SQL,
        [$courtId]
    ) : null;
    if (!$v) {
        return [0, 0, null, 'Please choose an available court.', 2];
    }
    $win = event_booking_window($v, $when['date'], $when['start_hour'], $when['end_hour']);
    if (isset($win['error'])) {
        return [0, 0, null, $win['error'], 2];
    }

    // Step 4: court rental payment (to the court, verified by its Court Admin)
    $gcash = venue_gcash($v);
    [$pm, $ref, $err] = payment_read_input($gcash);
    if ($err) {
        return [0, 0, null, $err, 4];
    }
    $proof = null;
    if ($pm === 'gcash') {
        $up = save_image_upload('payment_proof', 'proof');
        if (isset($up['error'])) {
            return [0, 0, null, $up['error'], 4];
        }
        $proof = $up['path'] ?? null;
    }

    [$eventId, $resId, $qt, $err] = create_player_event($userId, $courtId, $win['date'], $win['start'], $win['end'], $d, $pm, $ref, $proof);
    if ($err) {
        delete_upload($proof);
        return [0, 0, null, $err, 2];
    }
    return [$eventId, $resId, $qt, '', 0];
}


// ---------- Markup: cards and popups ----------

// "Sat, Nov 7 · 6:00 PM – 9:00 PM"
function open_play_when($t)
{
    return date('D, M j', strtotime($t['tournament_date'])) . ' · ' . tournament_span($t);
}

function open_play_fee($t)
{
    return (float)$t['registration_fee'] > 0 ? money($t['registration_fee']) : 'Free';
}

// Players bar: "5 / 12 players"
function open_play_meter($t)
{
    $max = max(1, (int)$t['max_participants']);
    $pct = min(100, round((int)$t['registered'] / $max * 100));
    return '<div class="meter" title="' . (int)$t['registered'] . ' of ' . (int)$t['max_participants'] . ' players">'
        . '<span style="width:' . $pct . '%"' . ($pct >= 100 ? ' class="full"' : '') . '></span></div>'
        . '<small class="meter-label"><b>' . (int)$t['registered'] . '</b> / ' . (int)$t['max_participants'] . ' players · '
        . slots_left($t) . ' slot' . (slots_left($t) == 1 ? '' : 's') . ' left</small>';
}

// The player's relation to an event: 'organizer', 'joined' (with registration id) or ''.
function open_play_role($t, $uid, $mine)
{
    if (is_player_event($t) && (int)$t['organizer_id'] === (int)$uid) {
        return 'organizer';
    }
    return isset($mine[$t['id']]) ? 'joined' : '';
}

// Main action button of a card / details popup
function open_play_action($t, $role, $mine)
{
    [$code] = tournament_player_state($t);
    if ($role === 'organizer') {
        return '<a class="btn" href="open_play_manage.php?id=' . (int)$t['id'] . '">' . icon('users') . 'Manage</a>';
    }
    if ($role === 'joined') {
        return '<a class="btn out" href="receipt.php?registration=' . (int)$mine[$t['id']] . '">' . icon('check-circle') . 'Joined</a>';
    }
    if ($code === 'open') {
        return '<button type="button" class="btn" data-modal-open="join' . (int)$t['id'] . '">' . icon('trophy') . 'Join Open Play</button>';
    }
    return '<button type="button" class="btn" disabled>' . e(open_play_status($t)[1]) . '</button>';
}

// Compact card on the Open Play list
function open_play_card($t, $role, $mine)
{
    $id = (int)$t['id'];
    ob_start(); ?>
<article class="op-card<?= open_play_status($t)[1] === 'Open' ? '' : ' dim' ?>">
  <div class="op-cover">
    <?= venue_cover(['name' => $t['venue_name']] + $t) ?>
    <span class="date-tag"><b><?= date('d', strtotime($t['tournament_date'])) ?></b><small><?= date('M', strtotime($t['tournament_date'])) ?></small></span>
    <span class="op-badges"><?= open_play_badge($t) ?><?= $role === 'joined' ? badge('registered', 'Joined') : ($role === 'organizer' ? badge('pending', 'Yours') : '') ?></span>
  </div>
  <div class="op-body">
    <div class="op-id">
      <?= venue_logo(['name' => $t['venue_name']] + $t, 'md') ?>
      <div>
        <h3><button type="button" class="link-btn" data-modal-open="op<?= $id ?>"><?= e($t['name']) ?></button></h3>
        <p><?= e($t['venue_name']) ?> · <?= e($t['location']) ?></p>
      </div>
    </div>
    <ul class="op-facts">
      <li><?= icon('calendar') ?><?= e(open_play_when($t)) ?></li>
      <li><?= icon('wallet') ?><?= open_play_fee($t) ?><span class="sep">·</span><?= e(skill_label($t['skill_level'])) ?></li>
    </ul>
    <?= open_play_meter($t) ?>
    <div class="op-actions">
      <button type="button" class="btn out" data-modal-open="op<?= $id ?>"><?= icon('eye') ?>View Details</button>
      <?= open_play_action($t, $role, $mine) ?>
    </div>
  </div>
</article>
<?php
    return ob_get_clean();
}

// "View Details" popup: everything about one event, its players and the Join button.
function open_play_details_modal($t, $players, $courts, $role, $mine, $open = false)
{
    $id = (int)$t['id'];
    [$code, $why] = tournament_player_state($t);
    $joined = array_values(array_filter($players, fn($p) => $p['status'] === 'registered'));
    ob_start(); ?>
<dialog class="modal lg" id="op<?= $id ?>" aria-labelledby="op<?= $id ?>Title"<?= $open ? ' data-open-on-load' : '' ?>>
  <div class="modal-card">
    <div class="op-hero">
      <?= venue_cover(['name' => $t['venue_name']] + $t) ?>
      <button type="button" class="icon-btn modal-x on-photo" data-modal-close aria-label="Close"><?= icon('x') ?></button>
    </div>
    <header class="modal-head op-head">
      <?= venue_logo(['name' => $t['venue_name']] + $t, 'lg') ?>
      <div>
        <div class="fb-meta" style="margin:0 0 6px"><?= open_play_badge($t) ?><span><?= e(skill_label($t['skill_level'])) ?></span></div>
        <h2 id="op<?= $id ?>Title"><?= e($t['name']) ?></h2>
        <p><?= icon('pin', 'sm') ?><?= e($t['venue_name']) ?> · <?= e($t['location']) ?><?= is_player_event($t) ? ' · by ' . e($t['organizer_name']) : '' ?></p>
      </div>
    </header>
    <div class="modal-body">
      <div class="op-info">
        <div><span>Date</span><b><?= e(date('D, M j, Y', strtotime($t['tournament_date']))) ?></b></div>
        <div><span>Time</span><b><?= tournament_span($t) ?></b></div>
        <div><span>Playing fee</span><b><?= open_play_fee($t) ?></b></div>
        <div><span>Capacity</span><b><?= (int)$t['max_participants'] ?> players</b></div>
        <div><span>Available slots</span><b class="<?= slots_left($t) ? 'ok' : 'bad' ?>"><?= slots_left($t) ?></b></div>
        <div><span>Court<?= count($courts) == 1 ? '' : 's' ?></span><b><?= e(implode(', ', array_column($courts, 'court_name')) ?: '—') ?></b></div>
      </div>

      <?php if ($t['description']): ?>
        <h3 class="form-sub">About this Open Play</h3>
        <p class="desc-text"><?= nl2br(e($t['description'])) ?></p>
      <?php endif; ?>
      <?php if (!empty($t['contact_info'])): ?>
        <div class="soft-note info"><?= icon('info') ?><span><?= e($t['contact_info']) ?></span></div>
      <?php endif; ?>

      <h3 class="form-sub">Joined players <em class="count-pill"><?= count($joined) ?></em></h3>
      <?php if ($joined): ?>
        <ul class="people">
          <?php foreach ($joined as $p): ?>
            <li><span class="avatar sm"><?= e(initials($p['name'])) ?></span><span><b><?= e($p['name']) ?></b><small class="muted">Joined <?= e(date('M j', strtotime($p['registered_at']))) ?><?= count($courts) > 1 ? ' · ' . e($p['court_name']) : '' ?></small></span></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p class="muted" style="margin:0">No players yet – be the first to join!</p>
      <?php endif; ?>

      <?php if ($code !== 'open' && $role === ''): ?>
        <div class="unavail-note" style="margin-top:16px"><?= icon('ban') ?><span><?= e($why) ?></span></div>
      <?php endif; ?>
    </div>
    <footer class="modal-foot">
      <a class="btn ghost" href="tournament.php?id=<?= $id ?>">Full page</a>
      <span class="grow"></span>
      <button type="button" class="btn out" data-modal-close>Close</button>
      <?php if ($role === '' && $code === 'open'): ?>
        <button type="button" class="btn" data-modal-close data-modal-open="join<?= $id ?>"><?= icon('trophy') ?>Join Open Play</button>
      <?php else: ?>
        <?= open_play_action($t, $role, $mine) ?>
      <?php endif; ?>
    </footer>
  </div>
</dialog>
<?php
    return ob_get_clean();
}

// "Join Open Play" confirmation popup. Posts to tournament.php, which registers through register_player().
function open_play_join_modal($t, $courts)
{
    $id = (int)$t['id'];
    $fee = (float)$t['registration_fee'];
    $gc = tournament_gcash($t);
    $cap = court_capacity($t, count($courts));
    $usable = array_values(array_filter($courts, fn($c) => $c['status'] === 'available' && $cap - (int)$c['registered'] > 0));
    $byPlayer = is_player_event($t);

    ob_start();
    modal_begin('join' . $id, 'Join Open Play', [
        'size' => 'sm',
        'sub'  => 'Please check the details and confirm your participation.',
        'form' => 'method="post" action="tournament.php"',
    ]); ?>
      <input type="hidden" name="id" value="<?= $id ?>">
      <input type="hidden" name="back" value="list">
      <dl class="confirm-list">
        <div><dt>Open Play</dt><dd><?= e($t['name']) ?></dd></div>
        <div><dt>Date</dt><dd><?= e(date('D, M j, Y', strtotime($t['tournament_date']))) ?></dd></div>
        <div><dt>Time</dt><dd><?= tournament_span($t) ?></dd></div>
        <div><dt>Court</dt><dd><?= e($t['venue_name']) ?><?= count($courts) === 1 ? ' · ' . e($courts[0]['court_name']) : '' ?></dd></div>
        <div><dt>Fee</dt><dd class="amount"><?= open_play_fee($t) ?></dd></div>
      </dl>

      <?php if (count($usable) === 1): ?>
        <input type="hidden" name="court_id" value="<?= (int)$usable[0]['id'] ?>">
      <?php elseif ($usable): ?>
        <label>Preferred court</label>
        <div class="court-choice" role="radiogroup" aria-label="Preferred court">
          <?php foreach ($courts as $c): ?>
            <?php $left = max(0, $cap - (int)$c['registered']); $ok = $c['status'] === 'available' && $left > 0; ?>
            <label class="choice<?= $ok ? '' : ' off' ?>">
              <input type="radio" name="court_id" value="<?= (int)$c['id'] ?>" required <?= $ok ? '' : 'disabled' ?>>
              <span><b><?= e($c['court_name']) ?></b><small><?= $ok ? $left . ' left' : 'Full' ?></small></span>
            </label>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($fee > 0): ?>
        <label style="margin-top:14px">How will you pay?</label>
        <div class="seg" role="radiogroup" aria-label="Payment method" data-toggle-group>
          <label class="seg-opt"><input type="radio" name="payment_method" value="cash" data-shows="j<?= $id ?>cash" required><span>Cash</span></label>
          <label class="seg-opt"><input type="radio" name="payment_method" value="gcash" data-shows="j<?= $id ?>gcash" required <?= $gc ? '' : 'disabled' ?>><span>GCash</span></label>
        </div>
        <div id="j<?= $id ?>cash" class="toggle-box soft-note info" hidden><?= icon('info') ?><span><?= $byPlayer ? 'Pay the organizer in cash at the event.' : 'Pay in cash at the venue.' ?> It shows as Unpaid until it is received.</span></div>
        <?php if ($gc): ?>
          <div id="j<?= $id ?>gcash" class="toggle-box" hidden>
            <?= gcash_card($gc, $fee) ?>
            <label for="j<?= $id ?>ref">GCash reference number <small class="muted">(optional now)</small></label>
            <input name="payment_reference" id="j<?= $id ?>ref" maxlength="30" placeholder="e.g. 1234 567 890123">
            <span class="hint">You can also add it later from My Reservations. It stays “Pending verification” until <?= $byPlayer ? 'the organizer' : 'the court' ?> checks it.</span>
          </div>
        <?php else: ?>
          <p class="hint">GCash is not available for this Open Play – please choose Cash.</p>
        <?php endif; ?>
      <?php endif; ?>

      <p class="hint" style="margin-top:14px">One slot per player. You can leave within 1 hour after joining, before it starts.</p>
    <?php
    modal_finish('Confirm & Join', ['icon' => 'trophy']);
    return ob_get_clean();
}

// Participants popup (organizer): name, registration date and status, in a scrolling list.
function open_play_participants_modal($t, $players)
{
    $id = (int)$t['id'];
    $active = count(array_filter($players, fn($p) => $p['status'] === 'registered'));
    ob_start(); ?>
<dialog class="modal" id="people<?= $id ?>" aria-labelledby="people<?= $id ?>Title">
  <div class="modal-card">
    <header class="modal-head">
      <div>
        <h2 id="people<?= $id ?>Title">Participants</h2>
        <p><?= e($t['name']) ?> · <?= $active ?> / <?= (int)$t['max_participants'] ?> players</p>
      </div>
      <button type="button" class="icon-btn modal-x" data-modal-close aria-label="Close"><?= icon('x') ?></button>
    </header>
    <div class="modal-body flush">
      <?php if ($players): ?>
        <div class="tw scroll-list">
          <table>
            <thead><tr><th>Player</th><th>Registered</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($players as $p): ?>
                <tr>
                  <td><span class="name-cell"><span class="avatar sm"><?= e(initials($p['name'])) ?></span><b><?= e($p['name']) ?></b></span></td>
                  <td><?= fmt_dt($p['registered_at']) ?></td>
                  <td><?= badge($p['status']) ?><?= (float)$p['amount'] > 0 && $p['status'] === 'registered' ? ' ' . badge($p['payment_status']) : '' ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div class="empty-in"><?= icon('users') ?><span>No players have joined yet.</span></div>
      <?php endif; ?>
    </div>
    <footer class="modal-foot">
      <button type="button" class="btn out" data-modal-close>Close</button>
      <a class="btn" href="open_play_manage.php?id=<?= $id ?>#players"><?= icon('users') ?>Manage players</a>
    </footer>
  </div>
</dialog>
<?php
    return ob_get_clean();
}

// The Create Open Play popup: 4 steps (information, court, player settings, review & create).
//   $in = values after an error, $err / $step = error message and the step to show it on,
//   $preVenue = venue to show first in step 2 (from "Create Open Play here" on a court page).
function open_play_create_modal($in, $err, $step, $open, $preVenue = 0)
{
    $venues = open_play_venues();
    if ($preVenue && isset($venues[$preVenue])) {
        $venues = [$preVenue => $venues[$preVenue]] + $venues;
    }
    $in += [
        'date' => '', 'start_hour' => '', 'end_hour' => '', 'court' => '', 'name' => '', 'description' => '',
        'max_participants' => '', 'registration_fee' => '', 'skill_level' => 'all', 'contact_info' => '',
        'registration_deadline' => '', 'gcash_name' => '', 'gcash_number' => '',
    ];
    $today = date('Y-m-d');
    $last = date('Y-m-d', strtotime('+' . MAX_ADVANCE_DAYS . ' days'));
    $hourOpts = function ($sel, $placeholder) {
        $o = '<option value="">' . e($placeholder) . '</option>';
        for ($h = 0; $h < 24; $h++) {
            $o .= '<option value="' . $h . '"' . ((string)$sel === (string)$h ? ' selected' : '') . '>' . hour_label($h) . '</option>';
        }
        return $o;
    };
    $steps = [1 => 'Information', 2 => 'Court', 3 => 'Players', 4 => 'Review'];

    ob_start();
    modal_begin('createOpenPlay', 'Create Open Play', [
        'size' => 'lg',
        'open' => $open,
        'sub'  => 'Book a court in your name and invite other players to join.',
        'form' => 'method="post" enctype="multipart/form-data" data-wizard data-start-step="' . (int)($step ?: 1) . '" data-availability="open_play_courts.php"',
    ]); ?>
      <input type="hidden" name="action" value="create">

      <ol class="wizard-steps" aria-label="Progress">
        <?php foreach ($steps as $n => $label): ?>
          <li data-step-dot="<?= $n ?>"><span><?= $n ?></span><b><?= e($label) ?></b></li>
        <?php endforeach; ?>
      </ol>

      <?php if ($err): ?><?= alert_html($err, 'error') ?><?php endif; ?>

      <!-- Step 1: information -->
      <section class="wizard-step" data-step="1">
        <div class="grid">
          <div class="full">
            <label for="opName">Open Play Title <span class="req">*</span></label>
            <input name="name" id="opName" required maxlength="150" placeholder="e.g. Friday Night Social Open Play" value="<?= e($in['name']) ?>">
          </div>
          <div class="full">
            <label for="opDesc">Description</label>
            <textarea name="description" id="opDesc" rows="3" maxlength="5000" placeholder="Format, rules, what to bring…"><?= e($in['description']) ?></textarea>
          </div>
          <div class="full grid three">
            <div>
              <label for="opDate">Playing Date <span class="req">*</span></label>
              <input type="date" name="date" id="opDate" required min="<?= $today ?>" max="<?= $last ?>" value="<?= e($in['date']) ?>">
            </div>
            <div>
              <label for="opStart">Start Time <span class="req">*</span></label>
              <select name="start_hour" id="opStart" required><?= $hourOpts($in['start_hour'], 'Start') ?></select>
            </div>
            <div>
              <label for="opEnd">End Time <span class="req">*</span></label>
              <select name="end_hour" id="opEnd" required><?= $hourOpts($in['end_hour'], 'End') ?></select>
            </div>
          </div>
          <p class="hint full" data-when-hint style="margin-top:-6px">Whole hours, like a court reservation. An end time earlier than the start means the next day.</p>
        </div>
      </section>

      <!-- Step 2: court -->
      <section class="wizard-step" data-step="2" hidden>
        <div class="filters tight">
          <div class="search">
            <?= icon('search') ?>
            <input type="search" data-court-search aria-label="Search courts" placeholder="Search court name or location">
          </div>
        </div>
        <p class="muted small" data-avail-status>Choose the date and time first.</p>
        <div class="op-venues" role="radiogroup" aria-label="Pickleball court">
          <?php foreach ($venues as $vid => $v): ?>
            <div class="op-venue" data-venue="<?= (int)$vid ?>" data-search="<?= e(mb_strtolower($v['name'] . ' ' . $v['location'])) ?>">
              <div class="op-venue-cover"><?= venue_cover($v) ?></div>
              <div class="op-venue-body">
                <div class="op-id">
                  <?= venue_logo($v, 'md') ?>
                  <div>
                    <h3><?= e($v['name']) ?></h3>
                    <p><?= e($v['location']) ?></p>
                  </div>
                </div>
                <small class="muted"><?= icon('sun', 'sm') ?><?= money_short($v['day_price']) ?> · <?= icon('moon', 'sm') ?><?= money_short($v['night_price']) ?> /hr · <?= e(hours_text($v)) ?></small>
                <div class="op-court-opts">
                  <?php foreach ($v['courts'] as $c): ?>
                    <label class="choice" data-court-opt="<?= (int)$c['id'] ?>">
                      <input type="radio" name="court" value="<?= (int)$c['id'] ?>" required <?= (string)$in['court'] === (string)$c['id'] ? 'checked' : '' ?>
                             data-venue-name="<?= e($v['name']) ?>" data-court-name="<?= e($c['court_name']) ?>" data-location="<?= e($v['location']) ?>">
                      <span><b><?= e($c['court_name']) ?></b><small data-court-note>—</small></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
          <?php if (!$venues): ?>
            <div class="empty-in"><?= icon('court') ?><span>No courts can be booked right now.</span></div>
          <?php endif; ?>
          <div class="empty-in" data-search-empty hidden><?= icon('search') ?><span>No courts match your search.</span></div>
        </div>
      </section>

      <!-- Step 3: player settings -->
      <section class="wizard-step" data-step="3" hidden>
        <div class="grid">
          <div>
            <label for="opSlots">Maximum Number of Players <span class="req">*</span></label>
            <input type="number" name="max_participants" id="opSlots" required min="1" max="<?= PLAYER_EVENT_MAX_SLOTS ?>" step="1" value="<?= e($in['max_participants']) ?>">
            <span class="hint">Players who can join (not counting you).</span>
          </div>
          <div>
            <label for="opFee">Playing Fee per player</label>
            <div class="money-input"><span>₱</span><input type="number" name="registration_fee" id="opFee" min="0" max="100000" step="0.01" placeholder="0 = free" value="<?= e($in['registration_fee']) ?>"></div>
            <span class="hint">Paid to you, separate from the court rental.</span>
          </div>
          <div class="full">
            <label>Skill Level</label>
            <div class="seg wrap" role="radiogroup" aria-label="Skill level">
              <?php foreach (['beginner', 'intermediate', 'advanced', 'all'] as $k): ?>
                <label class="seg-opt"><input type="radio" name="skill_level" value="<?= $k ?>" <?= $in['skill_level'] === $k ? 'checked' : '' ?>><span><?= e(SKILL_LEVELS[$k]) ?></span></label>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="full">
            <label for="opInfo">Additional Instructions</label>
            <input name="contact_info" id="opInfo" maxlength="255" placeholder="e.g. Bring your own paddle. Message me at 0917 123 4567." value="<?= e($in['contact_info']) ?>">
          </div>
        </div>
        <details class="acc">
          <summary><?= icon('settings') ?>More options: registration deadline and your GCash<?= icon('chevron', 'acc-caret') ?></summary>
          <div class="acc-body grid">
            <div class="full">
              <label for="opDeadline">Registration deadline</label>
              <input type="datetime-local" name="registration_deadline" id="opDeadline" value="<?= e($in['registration_deadline']) ?>">
              <span class="hint">Leave empty to accept players until the start.</span>
            </div>
            <div>
              <label for="opGcName">Your GCash name</label>
              <input name="gcash_name" id="opGcName" maxlength="100" value="<?= e($in['gcash_name']) ?>">
            </div>
            <div>
              <label for="opGcNum">Your GCash number</label>
              <input name="gcash_number" id="opGcNum" maxlength="20" placeholder="09XX XXX XXXX" value="<?= e($in['gcash_number']) ?>">
              <span class="hint">Lets players pay you the fee by GCash.</span>
            </div>
          </div>
        </details>
      </section>

      <!-- Step 4: review and create -->
      <section class="wizard-step" data-step="4" hidden>
        <div class="review">
          <div class="review-block">
            <div class="review-head"><b>Open Play</b><button type="button" class="link-btn" data-goto="1"><?= icon('edit', 'sm') ?>Edit</button></div>
            <dl><div><dt>Title</dt><dd data-review="name"></dd></div><div><dt>When</dt><dd data-review="when"></dd></div></dl>
          </div>
          <div class="review-block">
            <div class="review-head"><b>Court</b><button type="button" class="link-btn" data-goto="2"><?= icon('edit', 'sm') ?>Edit</button></div>
            <dl><div><dt>Court</dt><dd data-review="court"></dd></div><div><dt>Court rental</dt><dd data-review="rental" class="amount"></dd></div></dl>
          </div>
          <div class="review-block">
            <div class="review-head"><b>Players</b><button type="button" class="link-btn" data-goto="3"><?= icon('edit', 'sm') ?>Edit</button></div>
            <dl><div><dt>Players</dt><dd data-review="players"></dd></div><div><dt>Fee · Skill</dt><dd data-review="fee"></dd></div></dl>
          </div>
        </div>

        <h3 class="form-sub">Court rental payment</h3>
        <p class="hint" style="margin-top:-6px">You pay the court for the booking, like a normal reservation. The Court Admin marks it Paid after checking it.</p>
        <div class="seg" role="radiogroup" aria-label="Payment method" data-toggle-group>
          <label class="seg-opt"><input type="radio" name="payment_method" value="cash" data-shows="opPayCash" required><span>Cash at the venue</span></label>
          <label class="seg-opt"><input type="radio" name="payment_method" value="gcash" data-shows="opPayGcash" required data-gcash-radio><span>GCash</span></label>
        </div>
        <div id="opPayCash" class="toggle-box soft-note info" hidden><?= icon('info') ?><span>Pay the court in cash. Your booking shows as Unpaid until the Court Admin marks it paid.</span></div>
        <div id="opPayGcash" class="toggle-box" hidden>
          <div class="gcash-card">
            <div class="gcash-head"><?= icon('wallet') ?><b>Send the court rental by GCash</b></div>
            <dl>
              <div><dt>Account name</dt><dd data-gc="name"></dd></div>
              <div><dt>GCash number</dt><dd class="gcash-number"><span data-gc="number"></span></dd></div>
              <div><dt>Amount</dt><dd class="gcash-amount" data-review="rental"></dd></div>
            </dl>
          </div>
          <div class="grid tight">
            <div>
              <label for="opRef">GCash reference number</label>
              <input name="payment_reference" id="opRef" maxlength="30" placeholder="Optional now">
            </div>
            <div>
              <label for="opProof">Payment screenshot (optional)</label>
              <input type="file" name="payment_proof" id="opProof" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-max="<?= PAYMENT_PROOF_MAX_MB * 1048576 ?>">
            </div>
          </div>
        </div>
        <p class="hint" data-no-gcash hidden>This court has no GCash account, so the rental is paid in cash.</p>
        <div class="notice"><?= icon('clock') ?><div>You can cancel from My Open Play. The court booking is cancelled with it only within <b>1 hour</b> after booking.</div></div>
      </section>
    <?php
    modal_finish('Create Open Play', ['icon' => 'check', 'wizard' => true]);
    return ob_get_clean();
}
