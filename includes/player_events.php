<?php
// =====================================================================================
// Open Play events organized by PLAYERS
// =====================================================================================
// A player picks ONE eligible court and a time, and the event is saved together with a
// normal court reservation in the organizer's name (same hours, pricing, overlap checks and
// Court Admin payment verification as any booking). Both are saved in ONE transaction, so
// there is never an event without its court booking.
//
// Stored in the existing Open Play tables:
//   tournaments.organizer_id   = the organizer (player)
//   tournaments.reservation_id = the organizer's court booking
//   tournament_courts          = that one court (other players join on it)
//
// Two separate payments:
//   * Court rental          organizer -> court      (reservation; Court Admin marks it Paid)
//   * Player fee (optional) player    -> organizer  (registration; the organizer marks it Paid)
//
// Only the organizer can edit, open / close or cancel the event and manage its players.
// =====================================================================================

const SKILL_LEVELS = [
    'all'          => 'All levels',
    'beginner'     => 'Beginner',
    'intermediate' => 'Intermediate',
    'advanced'     => 'Advanced',
];

const PLAYER_EVENT_MAX_SLOTS = 100;


// ---------- Display ----------

function skill_label($level)
{
    return SKILL_LEVELS[$level] ?? SKILL_LEVELS['all'];
}

function is_player_event($t)
{
    return !empty($t['organizer_id']);
}

// GCash account that receives a registration fee: the organizer's for a player event,
// otherwise the venue's. Null = GCash not available.
function tournament_gcash($t)
{
    if (is_player_event($t)) {
        return venue_gcash([
            'gcash_name'   => $t['organizer_gcash_name'] ?? '',
            'gcash_number' => $t['organizer_gcash_number'] ?? '',
        ]);
    }
    return venue_gcash($t);
}

// Courts a player may choose for an event: bookable (court + venue available, venue not suspended).
function eligible_courts()
{
    return rows(
        "SELECT c.id, c.court_name, v.id AS venue_id, v.name AS venue_name, v.location
         FROM courts c
         JOIN venues v ON v.id = c.venue_id
         WHERE " . BOOKABLE_SQL . "
         ORDER BY v.name, c.id"
    );
}


// ---------- Form ----------

// Reads and checks the event details (everything except court, date and time).
// Returns [$data, $error].
function player_event_read_input($src)
{
    $d = [
        'name'                  => trim($src['name'] ?? ''),
        'description'           => trim($src['description'] ?? ''),
        'skill_level'           => $src['skill_level'] ?? 'all',
        'max_participants'      => trim((string)($src['max_participants'] ?? '')),
        'registration_fee'      => trim((string)($src['registration_fee'] ?? '')),
        'registration_deadline' => trim((string)($src['registration_deadline'] ?? '')),
        'contact_info'          => trim($src['contact_info'] ?? ''),
        'gcash_name'            => trim($src['gcash_name'] ?? ''),
        'gcash_number'          => trim($src['gcash_number'] ?? ''),
    ];

    if ($d['name'] === '' || mb_strlen($d['name']) > 150) {
        return [$d, 'Please enter the event name (up to 150 characters).'];
    }
    if (mb_strlen($d['description']) > 5000) {
        return [$d, 'The description is too long (5000 characters max).'];
    }
    if (!isset(SKILL_LEVELS[$d['skill_level']])) {
        return [$d, 'Please choose a skill level.'];
    }
    if (!ctype_digit($d['max_participants'])
        || (int)$d['max_participants'] < 1
        || (int)$d['max_participants'] > PLAYER_EVENT_MAX_SLOTS) {
        return [$d, 'Player slots must be a whole number from 1 to ' . PLAYER_EVENT_MAX_SLOTS . '.'];
    }
    if ($d['registration_fee'] === '') {
        $d['registration_fee'] = '0';
    }
    if (!valid_price($d['registration_fee'])) {
        return [$d, 'The player fee must be a valid amount (0 for free).'];
    }
    if (mb_strlen($d['contact_info']) > 255) {
        return [$d, 'Contact information is too long (255 characters max).'];
    }

    // Deadline: empty = until the event starts (checked against the start time later)
    $deadline = null;
    if ($d['registration_deadline'] !== '') {
        $deadline = parse_datetime_local($d['registration_deadline']);
        if (!$deadline) {
            return [$d, 'Please choose a valid registration deadline.'];
        }
    }

    // Organizer GCash (optional): where players send the player fee
    [$gName, $gNumber, $gErr] = gcash_read_input($d['gcash_name'], $d['gcash_number']);
    if ($gErr) {
        return [$d, $gErr];
    }

    $d['max_participants']       = (int)$d['max_participants'];
    $d['registration_fee']       = round((float)$d['registration_fee'], 2);
    $d['deadline_at']            = $deadline;
    $d['organizer_gcash_name']   = $gName;
    $d['organizer_gcash_number'] = $gNumber;

    return [$d, ''];
}

// Deadline to store: the chosen one, or the start when empty. Returns [$deadline, $error].
function player_event_deadline($d, $startAt)
{
    $deadline = $d['deadline_at'] ?: $startAt;
    if ($deadline > $startAt) {
        return [null, 'The registration deadline must be before the event starts.'];
    }
    if (strtotime($deadline) <= time()) {
        return [null, 'The registration deadline has already passed. Choose a later deadline or leave it empty.'];
    }
    return [$deadline, ''];
}


// ---------- Create ----------

// Books the court and creates the event in ONE transaction.
//   $start / $end = hour offsets of booking day $date (as on the reservation page).
//   $pm / $ref / $proof = the organizer's court rental payment.
// Returns [$tournamentId, $reservationId, $quote, $error].
function create_player_event($userId, $courtId, $date, $start, $end, $d, $pm, $ref, $proof)
{
    global $pdo;

    try {
        $pdo->beginTransaction();

        // ---- The organizer cannot be in two places at once ----
        $clash = player_time_conflict($userId, offset_dt($date, $start), offset_dt($date, $end), 0);
        if ($clash) {
            $pdo->rollBack();
            return [0, 0, null, 'You already have a court reservation or Open Play registration at this time. Please choose another time.'];
        }

        // ---- Court booking through the normal reservation rules (locks the court) ----
        [$resId, $qt, $error] = book_court($userId, $courtId, $date, $start, $end, $pm, $ref, $proof);
        if ($error) {
            $pdo->rollBack();
            return [0, 0, null, $error];
        }

        [$deadline, $error] = player_event_deadline($d, $qt['start_at']);
        if ($error) {
            $pdo->rollBack();
            return [0, 0, null, $error];
        }

        // ---- The event ----
        $venueId = (int)scalar("SELECT venue_id FROM courts WHERE id = ?", [$courtId]);
        $pdo->prepare(
            "INSERT INTO tournaments
                (venue_id, organizer_id, reservation_id, name, description, skill_level, contact_info,
                 tournament_date, start_time, end_time, start_at, end_at,
                 registration_fee, max_participants, registration_deadline,
                 organizer_gcash_name, organizer_gcash_number, registration_status, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', 'scheduled')"
        )->execute([
            $venueId, $userId, $resId, $d['name'], $d['description'] !== '' ? $d['description'] : null,
            $d['skill_level'], $d['contact_info'] !== '' ? $d['contact_info'] : null,
            substr($qt['start_at'], 0, 10), substr($qt['start_at'], 11), substr($qt['end_at'], 11),
            $qt['start_at'], $qt['end_at'],
            $d['registration_fee'], $d['max_participants'], $deadline,
            $d['organizer_gcash_name'], $d['organizer_gcash_number'],
        ]);
        $tournamentId = (int)$pdo->lastInsertId();

        $pdo->prepare("INSERT INTO tournament_courts (tournament_id, court_id) VALUES (?, ?)")
            ->execute([$tournamentId, $courtId]);

        $pdo->commit();
        return [$tournamentId, $resId, $qt, ''];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('create_player_event: ' . $ex->getMessage());
        return [0, 0, null, 'Something went wrong while creating your event. Please try again.'];
    }
}


// ---------- Organizer: load, edit, actions ----------

// One event of THIS organizer with its court booking, or false.
function load_player_event($id, $organizerId)
{
    $t = row(
        TOURNAMENT_SELECT_SQL . " WHERE t.id = ? AND t.organizer_id = ?",
        [(int)$id, (int)$organizerId]
    );
    if (!$t) {
        return false;
    }

    $t['booking'] = row(
        "SELECT r.*, c.court_name
         FROM reservations r
         JOIN courts c ON c.id = r.court_id
         WHERE r.id = ?",
        [(int)$t['reservation_id']]
    );
    return $t;
}

// Saves the details an organizer may change. Court, date and time stay fixed because they are
// the court booking (to move an event: cancel it and create a new one). Returns an error or ''.
function save_player_event_details($id, $organizerId, $d)
{
    global $pdo;

    try {
        $pdo->beginTransaction();

        $t = row("SELECT * FROM tournaments WHERE id = ? AND organizer_id = ? FOR UPDATE", [$id, $organizerId]);
        if (!$t) {
            $pdo->rollBack();
            return 'Event not found.';
        }
        if (!tournament_editable($t)) {
            $pdo->rollBack();
            return 'This event can no longer be edited (it was cancelled or has already started).';
        }

        $registered = (int)scalar(
            "SELECT COUNT(*) FROM tournament_registrations WHERE tournament_id = ? AND status = 'registered'",
            [$id]
        );
        if ($d['max_participants'] < $registered) {
            $pdo->rollBack();
            return "$registered players are already registered, so the slots cannot be lower than $registered.";
        }

        [$deadline, $error] = player_event_deadline($d, $t['start_at']);
        if ($error) {
            $pdo->rollBack();
            return $error;
        }

        $pdo->prepare(
            "UPDATE tournaments
             SET name = ?, description = ?, skill_level = ?, contact_info = ?,
                 registration_fee = ?, max_participants = ?, registration_deadline = ?,
                 organizer_gcash_name = ?, organizer_gcash_number = ?
             WHERE id = ? AND organizer_id = ?"
        )->execute([
            $d['name'], $d['description'] !== '' ? $d['description'] : null,
            $d['skill_level'], $d['contact_info'] !== '' ? $d['contact_info'] : null,
            $d['registration_fee'], $d['max_participants'], $deadline,
            $d['organizer_gcash_name'], $d['organizer_gcash_number'],
            $id, $organizerId,
        ]);

        $pdo->commit();
        return '';
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('save_player_event_details: ' . $ex->getMessage());
        return 'Something went wrong while saving the event. Please try again.';
    }
}

// Open / close registration or cancel the event. Returns [message, type].
function player_event_action($id, $organizerId, $action)
{
    global $pdo;

    $t = row("SELECT * FROM tournaments WHERE id = ? AND organizer_id = ?", [$id, $organizerId]);
    if (!$t) {
        return ['Event not found.', 'error'];
    }
    if ($t['status'] === 'cancelled') {
        return ['This event is cancelled and cannot be changed.', 'error'];
    }
    if (!tournament_editable($t)) {
        return ['This event has already started.', 'error'];
    }

    if ($action === 'open') {
        $pdo->prepare("UPDATE tournaments SET registration_status = 'open' WHERE id = ?")->execute([$id]);
        $late = strtotime($t['registration_deadline']) <= time();
        return [
            'Registration opened.' . ($late ? ' Note: the registration deadline has passed - edit it so players can join.' : ''),
            $late ? 'warn' : 'success',
        ];
    }

    if ($action === 'close') {
        $pdo->prepare("UPDATE tournaments SET registration_status = 'closed' WHERE id = ?")->execute([$id]);
        return ['Registration closed. Registered players keep their slots.', 'success'];
    }

    if ($action === 'cancel') {
        // The event is cancelled first, so its booking is no longer protected by CAN_CANCEL_SQL.
        // The booking then follows the normal rule: cancellable within 1 hour after booking.
        $pdo->prepare(
            "UPDATE tournaments SET status = 'cancelled', registration_status = 'closed' WHERE id = ?"
        )->execute([$id]);

        $bookingFreed = player_cancel((int)$t['reservation_id'], $organizerId);
        $code = res_code($t['reservation_id']);

        if ($bookingFreed) {
            return ["Event cancelled. Your court booking $code was cancelled too. Registrations and payment records are kept.", 'success'];
        }
        return [
            "Event cancelled. Your court booking $code is past its 1-hour cancellation period, so it stays booked "
            . 'in your name - contact the Court Admin if you need to change it. Registrations and payment records are kept.',
            'warn',
        ];
    }

    return ['Unknown action.', 'error'];
}

// Mark a player's fee Paid / Unpaid or cancel a registration - only for THIS organizer's events.
function organizer_registration_action($tournamentId, $organizerId)
{
    global $pdo;

    $id = (int)($_POST['reg_id'] ?? 0);
    $r = row(
        "SELECT tr.*
         FROM tournament_registrations tr
         JOIN tournaments t ON t.id = tr.tournament_id
         WHERE tr.id = ? AND t.id = ? AND t.organizer_id = ?",
        [$id, $tournamentId, $organizerId]
    );

    if (!$r) {
        flash('Registration not found.', 'error');
        return;
    }
    if ($r['status'] === 'cancelled') {
        flash('A cancelled registration cannot be changed.', 'error');
        return;
    }

    if (isset($_POST['payment'])) {
        $to = $_POST['payment'] === 'paid' ? 'paid' : 'unpaid';
        $pdo->prepare("UPDATE tournament_registrations SET payment_status = ? WHERE id = ?")->execute([$to, $id]);
        flash(registration_code($id) . ' marked as ' . ucfirst($to) . '.');
    } elseif (($_POST['reg_action'] ?? '') === 'cancel') {
        $pdo->prepare(
            "UPDATE tournament_registrations SET status = 'cancelled', cancelled_at = NOW() WHERE id = ? AND status = 'registered'"
        )->execute([$id]);
        flash(registration_code($id) . ' cancelled. The slot is free for another player.');
    }
}


// ---------- Form fields ----------

// Event details for the create / edit forms. $d = current values.
function player_event_fields($d)
{
    $d += [
        'name' => '', 'description' => '', 'skill_level' => 'all', 'max_participants' => '',
        'registration_fee' => '', 'registration_deadline' => '', 'contact_info' => '',
        'gcash_name' => $d['organizer_gcash_name'] ?? '', 'gcash_number' => $d['organizer_gcash_number'] ?? '',
    ];
    $deadline = (string)$d['registration_deadline'];
    if ($deadline !== '' && strpos($deadline, ' ') !== false) {
        $deadline = date('Y-m-d\TH:i', strtotime($deadline));   // stored value -> datetime-local value
    }

    ob_start(); ?>
    <div class="grid">
      <div class="full">
        <label for="eName">Event name</label>
        <input name="name" id="eName" required maxlength="150" placeholder="e.g. Friday Night Social Open Play" value="<?= e($d['name']) ?>">
      </div>
      <div class="full">
        <label for="eDesc">Description and rules</label>
        <textarea name="description" id="eDesc" rows="3" maxlength="5000" placeholder="Format, rules, what to bring…"><?= e($d['description']) ?></textarea>
      </div>
      <div>
        <label for="eSkill">Skill level</label>
        <select name="skill_level" id="eSkill">
          <?php foreach (SKILL_LEVELS as $k => $label): ?>
            <option value="<?= $k ?>" <?= $d['skill_level'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="eSlots">Player slots</label>
        <input type="number" name="max_participants" id="eSlots" required min="1" max="<?= PLAYER_EVENT_MAX_SLOTS ?>" step="1" value="<?= e($d['max_participants']) ?>">
        <span class="hint">Players who can join (not counting you).</span>
      </div>
      <div>
        <label for="eFee">Player fee (₱)</label>
        <input type="number" name="registration_fee" id="eFee" min="0" max="100000" step="0.01" placeholder="0 = free" value="<?= e($d['registration_fee']) ?>">
        <span class="hint">Paid by each player to you, separate from the court rental.</span>
      </div>
      <div>
        <label for="eDeadline">Registration deadline</label>
        <input type="datetime-local" name="registration_deadline" id="eDeadline" value="<?= e($deadline) ?>">
        <span class="hint">Leave empty to accept players until the start.</span>
      </div>
      <div class="full">
        <label for="eContact">Contact information / instructions</label>
        <input name="contact_info" id="eContact" maxlength="255" placeholder="e.g. Message me at 0917 123 4567. Bring your own paddle." value="<?= e($d['contact_info']) ?>">
      </div>
      <div>
        <label for="eGcName">Your GCash name (optional)</label>
        <input name="gcash_name" id="eGcName" maxlength="100" value="<?= e($d['gcash_name']) ?>">
      </div>
      <div>
        <label for="eGcNum">Your GCash number (optional)</label>
        <input name="gcash_number" id="eGcNum" maxlength="20" placeholder="09XX XXX XXXX" value="<?= e($d['gcash_number'] ? gcash_format($d['gcash_number']) : '') ?>">
        <span class="hint">Lets players pay the player fee by GCash. Empty = cash only.</span>
      </div>
    </div>
    <?php
    return ob_get_clean();
}
