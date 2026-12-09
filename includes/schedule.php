<?php
// =====================================================================================
// Flexible operating hours and overnight reservations
// =====================================================================================
// Every venue has its own hours (venues.open_time / close_time / open_24h / max_booking_hours),
// set by its Court Admin.
//
// A "booking day" D is the opening that STARTS on date D. Times in it are hour offsets from D 00:00:
//   offset 23 = D 11:00 PM, offset 24 = D+1 12:00 AM, offset 28 = D+1 4:00 AM.
//   * Fixed hours:   open o .. close c. If c <= o the court closes the NEXT day (c + 24),
//                    e.g. 4 PM - 4 AM = 16..28.
//   * Open 24 hours: a booking may start at any hour of D (0..23) and run past midnight into D+1.
//
// Reservations store their real start and end (reservations.start_at / end_at), so overlaps are checked
// across midnight, and reservation_date / start_time / end_time keep holding the start date and the clock times.
//
// A court used by a scheduled Open Play tournament (tournament_courts) is also taken for the
// tournament's start_at .. end_at, so players cannot reserve it for that time.
// =====================================================================================


// ---------- Venue hours ----------

// Hours of ONE venue as numbers.
function venue_schedule($v)
{
    $o = (int)substr($v['open_time'] ?? sprintf('%02d:00:00', OPEN_HOUR), 0, 2);
    $c = (int)substr($v['close_time'] ?? sprintf('%02d:00:00', CLOSE_HOUR), 0, 2);
    $is24 = !empty($v['open_24h']);

    if (!$is24 && $c <= $o) {
        $c += 24;                                   // closes after midnight
    }

    $len   = $is24 ? BOOKING_MAX_HOURS_CAP : $c - $o; // longest possible booking in this opening
    $limit = (int)($v['max_booking_hours'] ?? 0);
    $max   = min($limit > 0 ? $limit : $len, $len, BOOKING_MAX_HOURS_CAP);

    return [
        'is24'       => $is24,
        'open'       => $o,
        'close'      => $is24 ? null : $c,
        'first'      => $is24 ? 0 : $o,             // first start offset
        'last_start' => $is24 ? 23 : $c - 1,        // last start offset
        'window_end' => $is24 ? null : $c,          // nothing may end after this offset (fixed hours)
        'max'        => $max,
        'limit_set'  => $limit > 0,
        'overnight'  => !$is24 && $c > 24,
    ];
}

// "6:00 AM – 10:00 PM", "4:00 PM – 4:00 AM (next day)" or "Open 24 hours"
function hours_text($v)
{
    $s = venue_schedule($v);
    if ($s['is24']) {
        return 'Open 24 hours';
    }
    return hour_label($s['open']) . ' – ' . hour_label($s['close'] % 24) . ($s['close'] > 24 ? ' (next day)' : '');
}

function max_booking_text($v)
{
    $s = venue_schedule($v);
    return $s['limit_set'] ? 'Up to ' . hrs($s['max']) . ' per booking' : 'No maximum booking length';
}

// Date-time of an hour offset of booking day $date
function offset_dt($date, $off)
{
    return date('Y-m-d H:i:s', strtotime("$date 00:00:00 +" . (int)$off . ' hours'));
}

// Day or night price for the hour that starts at offset $off (by clock hour, so after midnight = night)
function price_period($off)
{
    $h = ((int)$off) % 24;
    return ($h >= OPEN_HOUR && $h < NIGHT_START_HOUR) ? 'day' : 'night';
}


// ---------- Quotes and availability ----------

// Checks a booking against the venue's hours and prices it hour by hour.
// $s / $e are hour offsets of booking day $date. Returns the quote or ['error' => ...].
function quote_range($v, $date, $s, $e)
{
    $sch = venue_schedule($v);

    if ($s < $sch['first'] || $s > $sch['last_start']) {
        return ['error' => 'Please choose a start time within the opening hours (' . hours_text($v) . ').'];
    }
    if ($e <= $s) {
        return ['error' => 'End time must be later than start time.'];
    }
    if ($sch['window_end'] !== null && $e > $sch['window_end']) {
        $closes = hour_label($sch['window_end'] % 24) . ($sch['window_end'] > 24 ? ' (next day)' : '');
        return ['error' => 'The court closes at ' . $closes . '. Please choose an earlier end time.'];
    }
    if ($e - $s > $sch['max']) {
        return ['error' => 'Bookings at this court can be at most ' . hrs($sch['max']) . '.'];
    }

    $day = 0;
    $night = 0;
    for ($h = $s; $h < $e; $h++) {
        if (price_period($h) === 'day') {
            $day++;
        } else {
            $night++;
        }
    }
    $total = round($day * (float)$v['day_price'] + $night * (float)$v['night_price'], 2);

    return [
        'hours'       => $e - $s,
        'day_hours'   => $day,
        'night_hours' => $night,
        'total'       => $total,
        'start_at'    => offset_dt($date, $s),
        'end_at'      => offset_dt($date, $e),
    ];
}

// Is ONE court already taken between $startAt and $endAt (date-times)?
// Returns '' when free, 'reservation' or 'tournament' when something overlaps.
// $ignoreTournamentId lets a tournament being edited ignore its own time.
function court_time_conflict($courtId, $startAt, $endAt, $ignoreTournamentId = 0)
{
    $res = scalar(
        "SELECT COUNT(*)
         FROM reservations
         WHERE court_id = ? AND status <> 'cancelled' AND start_at < ? AND end_at > ?",
        [$courtId, $endAt, $startAt]
    );
    if ($res) {
        return 'reservation';
    }

    $event = scalar(
        "SELECT COUNT(*)
         FROM tournament_courts tc
         JOIN tournaments t ON t.id = tc.tournament_id
         WHERE tc.court_id = ? AND t.status = 'scheduled' AND t.id <> ?
           AND t.start_at < ? AND t.end_at > ?",
        [$courtId, (int)$ignoreTournamentId, $endAt, $startAt]
    );
    return $event ? 'tournament' : '';
}

// Offsets of booking day $date (from $from up to $to) that are already taken on this court,
// including reservations that started the evening before and run past midnight.
// Value: 'booked' (a reservation) or 'event' (an Open Play tournament).
function taken_offsets($courtId, $date, $from, $to)
{
    $a = offset_dt($date, $from);
    $b = offset_dt($date, $to);
    $taken = [];

    $blocks = [];
    $reservations = rows(
        "SELECT start_at, end_at
         FROM reservations
         WHERE court_id = ? AND status <> 'cancelled' AND start_at < ? AND end_at > ?",
        [$courtId, $b, $a]
    );
    foreach ($reservations as $r) {
        $blocks[] = [$r['start_at'], $r['end_at'], 'booked'];
    }

    $events = rows(
        "SELECT t.start_at, t.end_at
         FROM tournament_courts tc
         JOIN tournaments t ON t.id = tc.tournament_id
         WHERE tc.court_id = ? AND t.status = 'scheduled' AND t.start_at < ? AND t.end_at > ?",
        [$courtId, $b, $a]
    );
    foreach ($events as $t) {
        $blocks[] = [$t['start_at'], $t['end_at'], 'event'];
    }

    foreach ($blocks as [$startAt, $endAt, $kind]) {
        $rs = strtotime($startAt);
        $re = strtotime($endAt);
        for ($o = $from; $o < $to; $o++) {
            $t = strtotime(offset_dt($date, $o));
            if ($t < $re && $t + 3600 > $rs && !isset($taken[$o])) {
                $taken[$o] = $kind;
            }
        }
    }
    return $taken;
}

// Every hour a player can see for booking day $date: start hours plus the hours a booking may run into.
//   state: free / booked / event / past
//   start = may be chosen as a start time
//   next  = falls on the next calendar day
function slot_states($courtId, $v, $date)
{
    $sch  = venue_schedule($v);
    $last = $sch['is24'] ? $sch['last_start'] + $sch['max'] : $sch['window_end'];   // exclusive
    $taken = taken_offsets($courtId, $date, $sch['first'], $last);
    $now = time();
    $out = [];

    for ($o = $sch['first']; $o < $last; $o++) {
        if (isset($taken[$o])) {
            $state = $taken[$o];
        } elseif (strtotime(offset_dt($date, $o)) < $now) {
            $state = 'past';
        } else {
            $state = 'free';
        }

        $out[] = [
            'h'     => $o,
            'off'   => $state !== 'free',
            'state' => $state,
            'night' => price_period($o) === 'night',
            'start' => $o <= $sch['last_start'],
            'next'  => $o >= 24,
            'label' => hour_label($o % 24),
        ];
    }
    return $out;
}

// Earliest booking day a player may pick: yesterday while yesterday's after-midnight opening is still running.
function booking_min_date($v)
{
    $sch = venue_schedule($v);
    $y = date('Y-m-d', strtotime('-1 day'));
    if ($sch['overnight'] && strtotime(offset_dt($y, $sch['window_end'] - 1)) >= time()) {
        return $y;
    }
    return date('Y-m-d');
}


// ---------- Display ----------

// Reservation times for display: "11:00 PM – 4:00 AM (Oct 21)" when it ends on the next day.
function res_end_date($r)
{
    return !empty($r['end_at']) ? substr($r['end_at'], 0, 10) : $r['reservation_date'];
}

function fmt_end($r)
{
    $d = res_end_date($r);
    return fmt_t($r['end_time']) . ($d !== $r['reservation_date'] ? ' (' . date('M j', strtotime($d)) . ')' : '');
}

function fmt_span($r)
{
    return fmt_t($r['start_time']) . ' – ' . fmt_end($r);
}
