<?php
// =====================================================================================
// Open Play tournaments
// =====================================================================================
// * A Court Admin creates tournaments for THEIR venue only (venue id from the login).
//   A tournament uses one or more courts of the venue; for its start_at .. end_at those
//   courts are blocked for reservations (see court_time_conflict() / taken_offsets()).
// * Players register for ONE slot and choose their preferred court among the tournament's
//   courts. Slots per court = max participants shared evenly between the courts.
// * Registrations run inside a transaction that locks the tournament row, so two players
//   can never take the last slot at the same moment; UNIQUE(tournament_id, user_id) stops
//   duplicates.
// * A suspended or unavailable venue / court never accepts new registrations (BOOKABLE_SQL).
// * Players can organize their own Open Play events too (organizer_id set): see
//   includes/player_events.php. The Court Admin functions below only touch the venue's own
//   tournaments (organizer_id IS NULL); player events are managed by their organizer.
// =====================================================================================

// A player can cancel a registration within 60 minutes after registering (same rule as reservations),
// and only while the tournament has not started.
const REG_CAN_CANCEL_SQL = "(tr.status = 'registered' AND tr.registered_at >= NOW() - INTERVAL 60 MINUTE)";

// Columns used by every tournament list (venue details + number of registered players and courts)
const TOURNAMENT_SELECT_SQL = "
    SELECT t.*,
           v.name AS venue_name, v.location, v.profile_image, v.cover_image,
           v.status AS venue_status, v.system_status, v.gcash_name, v.gcash_number,
           o.name AS organizer_name,
           (SELECT COUNT(*) FROM tournament_registrations tr
             WHERE tr.tournament_id = t.id AND tr.status = 'registered') AS registered,
           (SELECT COUNT(*) FROM tournament_courts tc
             WHERE tc.tournament_id = t.id) AS court_count
    FROM tournaments t
    JOIN venues v ON v.id = t.venue_id
    LEFT JOIN users o ON o.id = t.organizer_id";


// ---------- Codes and display ----------

function tournament_code($id)
{
    return 'OPT-' . str_pad((int)$id, 5, '0', STR_PAD_LEFT);
}

function registration_code($id)
{
    return 'OPR-' . str_pad((int)$id, 5, '0', STR_PAD_LEFT);
}

// "8:00 AM – 12:00 PM" or "10:00 PM – 2:00 AM (Oct 26)"
function tournament_span($t)
{
    return fmt_span([
        'reservation_date' => $t['tournament_date'],
        'start_time'       => $t['start_time'],
        'end_time'         => $t['end_time'],
        'end_at'           => $t['end_at'],
    ]);
}

function tournament_hours($t)
{
    return round((strtotime($t['end_at']) - strtotime($t['start_at'])) / 3600, 2);
}

function slots_left($t)
{
    return max(0, (int)$t['max_participants'] - (int)$t['registered']);
}

// Slots on each court: max participants shared evenly between the courts (rounded up).
function court_capacity($t, $courtCount = null)
{
    $n = max(1, (int)($courtCount ?? $t['court_count'] ?? 1));
    return (int)ceil((int)$t['max_participants'] / $n);
}


// ---------- Loading ----------

// $venueId given = Court Admin: only the venue's own tournaments (not player events).
function load_tournament($id, $venueId = null)
{
    $sql = TOURNAMENT_SELECT_SQL . " WHERE t.id = ?";
    $p = [(int)$id];
    if ($venueId !== null) {
        $sql .= " AND t.venue_id = ? AND t.organizer_id IS NULL";
        $p[] = (int)$venueId;
    }
    return row($sql, $p);
}

// The courts of a tournament with their status and number of registered players.
function tournament_court_list($tournamentId)
{
    return rows(
        "SELECT c.id, c.court_name, c.status,
                (SELECT COUNT(*) FROM tournament_registrations tr
                  WHERE tr.tournament_id = tc.tournament_id AND tr.court_id = c.id AND tr.status = 'registered') AS registered
         FROM tournament_courts tc
         JOIN courts c ON c.id = tc.court_id
         WHERE tc.tournament_id = ?
         ORDER BY c.id",
        [(int)$tournamentId]
    );
}


// ---------- State ----------

// What a PLAYER can do with this tournament: ['open', ''] or [code, reason].
//   codes: open, cancelled, ended, started, closed, deadline, full, unavailable
function tournament_player_state($t)
{
    $now = time();

    if ($t['status'] === 'cancelled') {
        return ['cancelled', 'This tournament was cancelled by ' . (empty($t['organizer_id']) ? 'the court.' : 'the organizer.')];
    }
    if (strtotime($t['end_at']) <= $now) {
        return ['ended', 'This tournament has ended.'];
    }
    if (strtotime($t['start_at']) <= $now) {
        return ['started', 'This tournament has already started.'];
    }
    if ($t['system_status'] !== 'active' || $t['venue_status'] !== 'available') {
        return ['unavailable', 'This court is temporarily unavailable. Registrations are not accepted at the moment.'];
    }
    if ($t['registration_status'] !== 'open') {
        return ['closed', 'Registration for this tournament is closed.'];
    }
    if (strtotime($t['registration_deadline']) <= $now) {
        return ['deadline', 'The registration deadline has passed.'];
    }
    if (slots_left($t) < 1) {
        return ['full', 'This tournament is full.'];
    }
    return ['open', ''];
}

// Badge for a player list / details page
function tournament_player_badge($t)
{
    [$code] = tournament_player_state($t);
    $labels = [
        'open'        => ['open', 'Open'],
        'cancelled'   => ['cancelled', 'Cancelled'],
        'ended'       => ['ended', 'Ended'],
        'started'     => ['ended', 'In progress'],
        'unavailable' => ['unavailable', 'Unavailable'],
        'closed'      => ['closed', 'Registration closed'],
        'deadline'    => ['closed', 'Registration closed'],
        'full'        => ['full', 'Full'],
    ];
    [$s, $label] = $labels[$code];
    return badge($s, $label);
}

// Badge for the Court Admin list
function tournament_admin_badge($t)
{
    $now = time();
    if ($t['status'] === 'cancelled') {
        return badge('cancelled');
    }
    if (strtotime($t['end_at']) <= $now) {
        return badge('ended', 'Ended');
    }
    if (strtotime($t['start_at']) <= $now) {
        return badge('scheduled', 'In progress');
    }
    if ($t['registration_status'] !== 'open' || strtotime($t['registration_deadline']) <= $now) {
        return badge('closed', 'Registration closed');
    }
    return slots_left($t) < 1 ? badge('full', 'Full') : badge('open', 'Registration open');
}

// A tournament can be edited / re-opened only while it is scheduled and has not started.
function tournament_editable($t)
{
    return $t['status'] === 'scheduled' && strtotime($t['start_at']) > time();
}


// ---------- Court Admin: create / edit ----------

// "2026-10-25T18:30" (from <input type="datetime-local">) -> "2026-10-25 18:30:00", or null
function parse_datetime_local($s)
{
    $d = DateTime::createFromFormat('!Y-m-d\TH:i', (string)$s);
    if (!$d || $d->format('Y-m-d\TH:i') !== $s) {
        $d = DateTime::createFromFormat('!Y-m-d\TH:i:s', (string)$s);
        if (!$d || $d->format('Y-m-d\TH:i:s') !== $s) {
            return null;
        }
    }
    return $d->format('Y-m-d H:i:s');
}

// A tournament must fit in the venue's opening that starts on its date (no check for "Open 24 hours").
function tournament_hours_error($v, $date, $startAt, $endAt)
{
    $sch = venue_schedule($v);
    if ($sch['is24']) {
        return '';
    }

    $base = strtotime("$date 00:00:00");
    $s = (strtotime($startAt) - $base) / 3600;
    $e = (strtotime($endAt) - $base) / 3600;
    if ($s < $sch['open'] || $e > $sch['window_end']) {
        return 'The tournament must be within your opening hours (' . hours_text($v) . ').';
    }
    return '';
}

// Reads and checks the tournament form. Returns [$data, $error].
function tournament_read_input($src, $venue)
{
    $d = [
        'name'                  => trim($src['name'] ?? ''),
        'description'           => trim($src['description'] ?? ''),
        'tournament_date'       => $src['tournament_date'] ?? '',
        'start_time'            => $src['start_time'] ?? '',
        'end_time'              => $src['end_time'] ?? '',
        'registration_fee'      => trim((string)($src['registration_fee'] ?? '')),
        'max_participants'      => trim((string)($src['max_participants'] ?? '')),
        'registration_deadline' => trim((string)($src['registration_deadline'] ?? '')),
        'courts'                => array_values(array_unique(array_map('intval', (array)($src['courts'] ?? [])))),
    ];

    // ---- Name, description ----
    if ($d['name'] === '' || mb_strlen($d['name']) > 150) {
        return [$d, 'Please enter the tournament name (up to 150 characters).'];
    }
    if (mb_strlen($d['description']) > 5000) {
        return [$d, 'The description is too long (5000 characters max).'];
    }

    // ---- Date and times ----
    $start = valid_time($d['start_time']);
    $end   = valid_time($d['end_time']);
    if (!valid_date($d['tournament_date'])) {
        return [$d, 'Please choose a valid tournament date.'];
    }
    if (!$start || !$end) {
        return [$d, 'Please choose a valid start and end time.'];
    }
    if ($start === $end) {
        return [$d, 'The end time must be different from the start time.'];
    }

    $startAt = $d['tournament_date'] . ' ' . $start;
    $endAt   = $d['tournament_date'] . ' ' . $end;
    if ($end < $start) {
        // ends after midnight, e.g. 8:00 PM - 1:00 AM
        $endAt = date('Y-m-d', strtotime($d['tournament_date'] . ' +1 day')) . ' ' . $end;
    }

    if (strtotime($startAt) <= time()) {
        return [$d, 'The tournament must start in the future.'];
    }
    if ($d['tournament_date'] > date('Y-m-d', strtotime('+' . TOURNAMENT_ADVANCE_DAYS . ' days'))) {
        return [$d, 'Tournaments can be scheduled up to ' . TOURNAMENT_ADVANCE_DAYS . ' days ahead.'];
    }
    if ((strtotime($endAt) - strtotime($startAt)) / 3600 > TOURNAMENT_MAX_HOURS) {
        return [$d, 'A tournament can be at most ' . TOURNAMENT_MAX_HOURS . ' hours long.'];
    }
    $hoursErr = tournament_hours_error($venue, $d['tournament_date'], $startAt, $endAt);
    if ($hoursErr) {
        return [$d, $hoursErr];
    }

    // ---- Fee, participants ----
    if (!valid_price($d['registration_fee'])) {
        return [$d, 'The registration fee must be a valid amount (0 for free).'];
    }
    if (!ctype_digit($d['max_participants']) || (int)$d['max_participants'] < 2 || (int)$d['max_participants'] > 1000) {
        return [$d, 'Maximum participants must be a whole number from 2 to 1000.'];
    }

    // ---- Deadline (empty = until the tournament starts) ----
    if ($d['registration_deadline'] === '') {
        $deadline = $startAt;
    } else {
        $deadline = parse_datetime_local($d['registration_deadline']);
        if (!$deadline) {
            return [$d, 'Please choose a valid registration deadline.'];
        }
        if ($deadline > $startAt) {
            return [$d, 'The registration deadline must be before the tournament starts.'];
        }
    }

    // ---- Courts ----
    if (!$d['courts']) {
        return [$d, 'Please select at least one court for the tournament.'];
    }

    $d['start_time']            = $start;
    $d['end_time']              = $end;
    $d['start_at']              = $startAt;
    $d['end_at']                = $endAt;
    $d['registration_fee']      = round((float)$d['registration_fee'], 2);
    $d['max_participants']      = (int)$d['max_participants'];
    $d['registration_deadline'] = $deadline;

    return [$d, ''];
}

// Creates ($id = 0) or updates a tournament of THIS venue. Returns [$tournamentId, $error].
// Runs in a transaction that locks the chosen courts (the same lock the reservation page uses),
// so a player cannot book a court at the moment the tournament takes it.
function save_tournament($venueId, $d, $id = 0)
{
    global $pdo;

    try {
        $pdo->beginTransaction();

        // ---- Lock and check the chosen courts (they must belong to this venue) ----
        $marks  = implode(',', array_fill(0, count($d['courts']), '?'));
        $courts = rows(
            "SELECT id, court_name, status
             FROM courts
             WHERE venue_id = ? AND id IN ($marks)
             ORDER BY id
             FOR UPDATE",
            array_merge([$venueId], $d['courts'])
        );
        if (count($courts) !== count($d['courts'])) {
            $pdo->rollBack();
            return [0, 'Please select courts of your own venue only.'];
        }
        foreach ($courts as $c) {
            if ($c['status'] !== 'available') {
                $pdo->rollBack();
                return [0, '"' . $c['court_name'] . '" is marked Unavailable. Make it Available on My Court or choose another court.'];
            }
        }

        // ---- Editing: the tournament must be ours, scheduled and not started; keep existing registrations valid ----
        if ($id) {
            $old = row("SELECT * FROM tournaments WHERE id = ? AND venue_id = ? AND organizer_id IS NULL FOR UPDATE", [$id, $venueId]);
            if (!$old) {
                $pdo->rollBack();
                return [0, 'Tournament not found.'];
            }
            if (!tournament_editable($old)) {
                $pdo->rollBack();
                return [0, 'This tournament can no longer be edited (it was cancelled or has already started).'];
            }

            $perCourt = rows(
                "SELECT tr.court_id, c.court_name, COUNT(*) AS n
                 FROM tournament_registrations tr
                 JOIN courts c ON c.id = tr.court_id
                 WHERE tr.tournament_id = ? AND tr.status = 'registered'
                 GROUP BY tr.court_id, c.court_name",
                [$id]
            );
            $total = array_sum(array_column($perCourt, 'n'));
            $cap   = (int)ceil($d['max_participants'] / count($d['courts']));

            if ($d['max_participants'] < $total) {
                $pdo->rollBack();
                return [0, "$total players are already registered, so the maximum cannot be lower than $total."];
            }
            foreach ($perCourt as $pc) {
                if (!in_array((int)$pc['court_id'], $d['courts'], true)) {
                    $pdo->rollBack();
                    return [0, '"' . $pc['court_name'] . '" cannot be removed because players chose it as their court.'];
                }
                if ((int)$pc['n'] > $cap) {
                    $pdo->rollBack();
                    return [0, '"' . $pc['court_name'] . '" already has ' . $pc['n'] . ' players, more than the ' . $cap . ' slots per court these settings allow.'];
                }
            }
        }

        // ---- No overlap with reservations or other tournaments on these courts ----
        foreach ($courts as $c) {
            $hit = court_time_conflict($c['id'], $d['start_at'], $d['end_at'], $id);
            if ($hit === 'reservation') {
                $pdo->rollBack();
                return [0, '"' . $c['court_name'] . '" already has a player reservation during this time. Choose another time or court.'];
            }
            if ($hit === 'tournament') {
                $pdo->rollBack();
                return [0, '"' . $c['court_name'] . '" is already used by another tournament during this time.'];
            }
        }

        // ---- Save ----
        $values = [
            $d['name'], $d['description'] !== '' ? $d['description'] : null,
            $d['tournament_date'], $d['start_time'], $d['end_time'], $d['start_at'], $d['end_at'],
            $d['registration_fee'], $d['max_participants'], $d['registration_deadline'],
        ];

        if ($id) {
            $pdo->prepare(
                "UPDATE tournaments
                 SET name = ?, description = ?, tournament_date = ?, start_time = ?, end_time = ?,
                     start_at = ?, end_at = ?, registration_fee = ?, max_participants = ?, registration_deadline = ?
                 WHERE id = ? AND venue_id = ?"
            )->execute(array_merge($values, [$id, $venueId]));
        } else {
            $pdo->prepare(
                "INSERT INTO tournaments
                    (venue_id, name, description, tournament_date, start_time, end_time,
                     start_at, end_at, registration_fee, max_participants, registration_deadline,
                     registration_status, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', 'scheduled')"
            )->execute(array_merge([$venueId], $values));
            $id = (int)$pdo->lastInsertId();
        }

        // ---- Courts of the tournament ----
        $pdo->prepare("DELETE FROM tournament_courts WHERE tournament_id = ?")->execute([$id]);
        $ins = $pdo->prepare("INSERT INTO tournament_courts (tournament_id, court_id) VALUES (?, ?)");
        foreach ($courts as $c) {
            $ins->execute([$id, $c['id']]);
        }

        $pdo->commit();
        return [$id, ''];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('save_tournament: ' . $ex->getMessage());
        return [0, 'Something went wrong while saving the tournament. Please try again.'];
    }
}

// Open / close registration, or cancel the tournament (only tournaments of THIS venue).
// Returns a flash message and type.
function tournament_admin_action($venueId, $id, $action)
{
    global $pdo;

    $t = row("SELECT * FROM tournaments WHERE id = ? AND venue_id = ? AND organizer_id IS NULL", [$id, $venueId]);
    if (!$t) {
        return ['Tournament not found.', 'error'];
    }
    if ($t['status'] === 'cancelled') {
        return ['This tournament is cancelled and cannot be changed.', 'error'];
    }

    if ($action === 'open') {
        if (venue_is_suspended()) {
            return ['Your venue is suspended. Registrations cannot be opened until the Main Admin activates it again.', 'error'];
        }
        if (!tournament_editable($t)) {
            return ['This tournament has already started.', 'error'];
        }
        $pdo->prepare("UPDATE tournaments SET registration_status = 'open' WHERE id = ? AND venue_id = ?")->execute([$id, $venueId]);
        $late = strtotime($t['registration_deadline']) <= time();
        return ['Registration opened.' . ($late ? ' Note: the registration deadline has passed - edit it so players can register.' : ''), $late ? 'warn' : 'success'];
    }

    if ($action === 'close') {
        $pdo->prepare("UPDATE tournaments SET registration_status = 'closed' WHERE id = ? AND venue_id = ?")->execute([$id, $venueId]);
        return ['Registration closed. Registered players keep their slots.', 'success'];
    }

    if ($action === 'cancel') {
        if (strtotime($t['end_at']) <= time()) {
            return ['This tournament has already ended.', 'error'];
        }
        $pdo->prepare(
            "UPDATE tournaments SET status = 'cancelled', registration_status = 'closed' WHERE id = ? AND venue_id = ?"
        )->execute([$id, $venueId]);
        return ['Tournament cancelled. Its courts are free for reservations again. Registrations and payment records are kept.', 'success'];
    }

    return ['Unknown action.', 'error'];
}

// Mark a registration Paid / Unpaid or cancel it - only registrations of THIS venue's tournaments.
function court_admin_registration_action($venueId)
{
    global $pdo;

    $id = (int)($_POST['reg_id'] ?? 0);
    $r = row(
        "SELECT tr.*
         FROM tournament_registrations tr
         JOIN tournaments t ON t.id = tr.tournament_id
         WHERE tr.id = ? AND t.venue_id = ? AND t.organizer_id IS NULL",
        [$id, $venueId]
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


// ---------- Player: register / cancel ----------

// Does the player already have a reservation or another tournament at this time?
function player_time_conflict($userId, $startAt, $endAt, $exceptTournamentId)
{
    $res = scalar(
        "SELECT COUNT(*) FROM reservations
         WHERE user_id = ? AND status <> 'cancelled' AND start_at < ? AND end_at > ?",
        [$userId, $endAt, $startAt]
    );
    if ($res) {
        return 'You already have a court reservation during this tournament. Cancel it first or choose another tournament.';
    }

    $other = scalar(
        "SELECT COUNT(*)
         FROM tournament_registrations tr
         JOIN tournaments t ON t.id = tr.tournament_id
         WHERE tr.user_id = ? AND tr.status = 'registered' AND t.status = 'scheduled' AND t.id <> ?
           AND t.start_at < ? AND t.end_at > ?",
        [$userId, $exceptTournamentId, $endAt, $startAt]
    );
    if ($other) {
        return 'You are already registered for another tournament at the same time.';
    }
    return '';
}

// Registers a player for ONE slot. Returns [$registrationId, $error].
//   Locks the tournament row, then re-checks everything: tournament open, deadline, venue/court bookable
//   (not suspended), no duplicate, total slots, slots on the chosen court, and the player's own schedule.
function register_player($userId, $tournamentId, $courtId, $method, $ref, $proof)
{
    global $pdo;

    try {
        $pdo->beginTransaction();

        $t = row("SELECT * FROM tournaments WHERE id = ? FOR UPDATE", [$tournamentId]);
        if (!$t) {
            $pdo->rollBack();
            return [0, 'Tournament not found.'];
        }

        $venue = row("SELECT status, system_status FROM venues WHERE id = ?", [$t['venue_id']]);
        $t['venue_status']  = $venue['status'];
        $t['system_status'] = $venue['system_status'];
        $t['registered']    = (int)scalar(
            "SELECT COUNT(*) FROM tournament_registrations WHERE tournament_id = ? AND status = 'registered'",
            [$tournamentId]
        );
        $t['court_count']   = (int)scalar("SELECT COUNT(*) FROM tournament_courts WHERE tournament_id = ?", [$tournamentId]);

        // ---- The organizer of a player event runs it and does not take a slot ----
        if ((int)$t['organizer_id'] === (int)$userId) {
            $pdo->rollBack();
            return [0, 'You are the organizer of this event, so you do not need to register.'];
        }

        // ---- Tournament still open? ----
        [$code, $why] = tournament_player_state($t);
        if ($code !== 'open') {
            $pdo->rollBack();
            return [0, $why];
        }

        // ---- The chosen court belongs to the tournament and can be used (not suspended / unavailable) ----
        $court = row(
            "SELECT c.id, c.court_name
             FROM tournament_courts tc
             JOIN courts c ON c.id = tc.court_id
             JOIN venues v ON v.id = c.venue_id
             WHERE tc.tournament_id = ? AND c.id = ? AND " . BOOKABLE_SQL,
            [$tournamentId, $courtId]
        );
        if (!$court) {
            $pdo->rollBack();
            return [0, 'That court is not available for this tournament. Please choose another court.'];
        }

        // ---- Duplicate registration ----
        $existing = row(
            "SELECT id, status FROM tournament_registrations WHERE tournament_id = ? AND user_id = ? FOR UPDATE",
            [$tournamentId, $userId]
        );
        if ($existing && $existing['status'] === 'registered') {
            $pdo->rollBack();
            return [0, 'You are already registered for this tournament (' . registration_code($existing['id']) . ').'];
        }

        // ---- Slots on the chosen court ----
        $onCourt = (int)scalar(
            "SELECT COUNT(*) FROM tournament_registrations WHERE tournament_id = ? AND court_id = ? AND status = 'registered'",
            [$tournamentId, $courtId]
        );
        if ($onCourt >= court_capacity($t)) {
            $pdo->rollBack();
            return [0, '"' . $court['court_name'] . '" is full. Please choose another court.'];
        }

        // ---- The player's own schedule ----
        $clash = player_time_conflict($userId, $t['start_at'], $t['end_at'], $tournamentId);
        if ($clash) {
            $pdo->rollBack();
            return [0, $clash];
        }

        // ---- Save (free tournaments are marked Paid straight away) ----
        $fee    = (float)$t['registration_fee'];
        $status = $fee > 0 ? 'unpaid' : 'paid';
        if ($fee <= 0) {
            $method = 'cash';
            $ref    = null;
            $proof  = null;
        }

        if ($existing) {
            // re-registering after a cancellation: reuse the row (keeps one row per player and tournament)
            $pdo->prepare(
                "UPDATE tournament_registrations
                 SET court_id = ?, amount = ?, payment_method = ?, payment_status = ?, payment_reference = ?,
                     payment_proof = ?, status = 'registered', registered_at = NOW(), cancelled_at = NULL
                 WHERE id = ?"
            )->execute([$courtId, $fee, $method, $status, $ref, $proof, $existing['id']]);
            $regId = (int)$existing['id'];
        } else {
            $pdo->prepare(
                "INSERT INTO tournament_registrations
                    (tournament_id, user_id, court_id, amount, payment_method, payment_status,
                     payment_reference, payment_proof, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'registered')"
            )->execute([$tournamentId, $userId, $courtId, $fee, $method, $status, $ref, $proof]);
            $regId = (int)$pdo->lastInsertId();
        }

        $pdo->commit();
        return [$regId, ''];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($ex instanceof PDOException && $ex->getCode() == 23000) {
            return [0, 'You are already registered for this tournament.'];   // two clicks at the same moment
        }
        error_log('register_player: ' . $ex->getMessage());
        return [0, 'Something went wrong while saving your registration. Please try again.'];
    }
}

// Cancels a player's own registration within 60 minutes after registering, before the tournament starts.
function player_cancel_registration($registrationId, $userId)
{
    global $pdo;
    $q = $pdo->prepare(
        "UPDATE tournament_registrations
         SET status = 'cancelled', cancelled_at = NOW()
         WHERE id = ? AND user_id = ?
           AND status = 'registered' AND registered_at >= NOW() - INTERVAL 60 MINUTE
           AND tournament_id IN (SELECT id FROM tournaments WHERE start_at > NOW())"
    );
    $q->execute([$registrationId, $userId]);
    return $q->rowCount() === 1;
}


// ---------- Court Admin form ----------

// The create / edit form fields. $d = current values, $courts = the venue's courts,
// $usedCourts = court ids that players already chose (cannot be unticked).
function tournament_fields($d, $courts, $usedCourts = [])
{
    $d += [
        'name' => '', 'description' => '', 'tournament_date' => '', 'start_time' => '', 'end_time' => '',
        'registration_fee' => '', 'max_participants' => '', 'registration_deadline' => '', 'courts' => [],
    ];
    $deadline = $d['registration_deadline'];
    if ($deadline && strpos($deadline, ' ') !== false) {
        $deadline = date('Y-m-d\TH:i', strtotime($deadline));   // "2026-10-25 08:00:00" -> datetime-local value
    }
    $chosen = array_map('intval', (array)$d['courts']);

    ob_start(); ?>
    <div class="grid">
      <div class="full">
        <label for="tName">Tournament name</label>
        <input name="name" id="tName" required maxlength="150" placeholder="e.g. Saturday Open Play – Intermediate" value="<?= e($d['name']) ?>">
      </div>
      <div class="full">
        <label for="tDesc">Description / tournament details</label>
        <textarea name="description" id="tDesc" rows="3" maxlength="5000" placeholder="Format, skill level, prizes, what to bring…"><?= e($d['description']) ?></textarea>
      </div>
      <div>
        <label for="tDate">Date</label>
        <input type="date" name="tournament_date" id="tDate" required min="<?= date('Y-m-d') ?>" value="<?= e($d['tournament_date']) ?>">
      </div>
      <div>
        <label for="tStart">Start time</label>
        <input type="time" name="start_time" id="tStart" required step="900" value="<?= e(substr((string)$d['start_time'], 0, 5)) ?>">
      </div>
      <div>
        <label for="tEnd">End time</label>
        <input type="time" name="end_time" id="tEnd" required step="900" value="<?= e(substr((string)$d['end_time'], 0, 5)) ?>">
        <span class="hint">An end time earlier than the start time ends the next day.</span>
      </div>
      <div>
        <label for="tFee">Registration fee (₱)</label>
        <input type="number" name="registration_fee" id="tFee" required min="0" max="100000" step="0.01" placeholder="0 = free" value="<?= e($d['registration_fee']) ?>">
      </div>
      <div>
        <label for="tMax">Maximum participants</label>
        <input type="number" name="max_participants" id="tMax" required min="2" max="1000" step="1" value="<?= e($d['max_participants']) ?>">
        <span class="hint">Shared evenly between the selected courts.</span>
      </div>
      <div>
        <label for="tDeadline">Registration deadline</label>
        <input type="datetime-local" name="registration_deadline" id="tDeadline" value="<?= e($deadline) ?>">
        <span class="hint">Leave empty to accept registrations until the start.</span>
      </div>
      <div class="full">
        <label>Courts used for the tournament</label>
        <div class="court-choice">
          <?php foreach ($courts as $c): ?>
            <?php
            $isUsed = in_array((int)$c['id'], $usedCourts, true);
            $off = $c['status'] !== 'available' && !in_array((int)$c['id'], $chosen, true);
            ?>
            <label class="choice check-choice<?= $off ? ' off' : '' ?>">
              <input type="checkbox" name="courts[]" value="<?= (int)$c['id'] ?>"
                     <?= in_array((int)$c['id'], $chosen, true) ? 'checked' : '' ?>
                     <?= $off ? 'disabled' : '' ?>
                     <?= $isUsed ? 'data-locked="1"' : '' ?>>
              <span>
                <b><?= e($c['court_name']) ?></b>
                <small><?= $c['status'] !== 'available' ? 'Unavailable' : ($isUsed ? 'Chosen by players' : 'Available') ?></small>
              </span>
            </label>
          <?php endforeach; ?>
        </div>
        <span class="hint">These courts are blocked for player reservations during the tournament. Times that already have reservations cannot be used.</span>
      </div>
    </div>
    <?php
    return ob_get_clean();
}
