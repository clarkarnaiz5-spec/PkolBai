<?php
// =====================================================================================
// Venues (pickleball courts) and their owners
// =====================================================================================
// One Court Admin (court owner) can own many venues: venues.owner_id = users.id.
// Everything that matters to players and payments belongs to ONE venue:
//   * prices, opening hours and GCash account     -> columns of venues
//   * the individual courts (Court 1, Court 2 …)  -> courts.venue_id
//   * reservations / Open Play                    -> through courts / tournaments.venue_id
//   * monthly system fee (subscription)           -> venue_payments.venue_id
//   * publication (Published / Unpublished)       -> venues.status (set by the owner)
//   * suspension                                  -> venues.system_status (Main Admin only)
// So suspending, unpublishing or re-pricing one venue never touches the owner's other venues.
//
// Owner pages never trust a venue id from the request: owned_venue() always adds
// "AND owner_id = <logged-in account>" to the query.
// =====================================================================================


// ---------- Status ----------

// 'published' | 'unpublished' | 'suspended' (suspension by the Main Admin wins)
function venue_publication($v)
{
    if (($v['system_status'] ?? '') === 'suspended') {
        return 'suspended';
    }
    return ($v['status'] ?? '') === 'available' ? 'published' : 'unpublished';
}

function publication_badge($v)
{
    return badge(venue_publication($v));
}

// Monthly system fee (subscription) of one venue for $month: 'paid' or 'unpaid' (no record = unpaid)
function venue_fee_status($venueId, $month = null)
{
    $s = scalar(
        "SELECT status FROM venue_payments WHERE venue_id = ? AND payment_month = ?",
        [$venueId, $month ?? this_month()]
    );
    return $s === 'paid' ? 'paid' : 'unpaid';
}


// ---------- Owner queries ----------

// One venue of this owner, or null. Use it for EVERY venue id that comes from a request on owner pages.
function owned_venue($venueId, $ownerId)
{
    return row("SELECT * FROM venues WHERE id = ? AND owner_id = ?", [(int)$venueId, (int)$ownerId]) ?: null;
}

// All venues of one owner with the numbers shown on My Courts.
function owner_venues($ownerId, $q = '', $filter = '')
{
    $where = 'v.owner_id = ?';
    $p = [this_month(), $ownerId];

    if ($q !== '') {
        $where .= ' AND (v.name LIKE ? OR v.location LIKE ?)';
        array_push($p, "%$q%", "%$q%");
    }
    $filters = [
        'published'   => "v.status = 'available' AND v.system_status = 'active'",
        'unpublished' => "v.status = 'unavailable' AND v.system_status = 'active'",
        'suspended'   => "v.system_status = 'suspended'",
        'unpaid'      => "(fee.status IS NULL OR fee.status <> 'paid')",
    ];
    if (isset($filters[$filter])) {
        $where .= ' AND ' . $filters[$filter];
    }

    return rows(
        "SELECT v.*,
                CASE WHEN fee.status = 'paid' THEN 'paid' ELSE 'unpaid' END AS fee_status,
                (SELECT COUNT(*) FROM courts c WHERE c.venue_id = v.id) AS total_courts,
                (SELECT COUNT(*) FROM courts c WHERE c.venue_id = v.id AND c.status = 'available') AS open_courts,
                (SELECT COUNT(*) FROM reservations r JOIN courts c ON c.id = r.court_id
                  WHERE c.venue_id = v.id AND r.status = 'reserved' AND r.end_at > NOW()) AS upcoming
         FROM venues v
         LEFT JOIN venue_payments fee ON fee.venue_id = v.id AND fee.payment_month = ?
         WHERE $where
         ORDER BY v.name, v.id",
        $p
    );
}


// ---------- Individual courts of a venue ----------

// Makes the venue have exactly $target courts. Adding creates "Court N" rows. Removing only deletes the
// newest courts that have NO reservation records and are not used by any Open Play tournament
// (history is never deleted). Returns '' on success or an error message. Call inside a transaction.
function set_court_count($venueId, $target)
{
    global $pdo;

    $courts = rows(
        "SELECT c.id, c.court_name,
                (SELECT COUNT(*) FROM reservations r WHERE r.court_id = c.id) AS res,
                (SELECT COUNT(*) FROM tournament_courts tc WHERE tc.court_id = c.id) AS events
         FROM courts c
         WHERE c.venue_id = ?
         ORDER BY c.id",
        [$venueId]
    );
    $have = count($courts);

    if ($target > $have) {
        $used = array_map('mb_strtolower', array_column($courts, 'court_name'));
        $ins = $pdo->prepare("INSERT INTO courts (venue_id, court_name, status) VALUES (?, ?, 'available')");
        for ($n = 1, $added = 0; $added < $target - $have; $n++) {
            $name = "Court $n";
            if (in_array(mb_strtolower($name), $used, true)) {
                continue;
            }
            $ins->execute([$venueId, $name]);
            $added++;
        }
    } elseif ($target < $have) {
        $remove = array_slice($courts, $target);
        foreach ($remove as $c) {
            if ($c['res'] > 0) {
                return "Cannot reduce to $target court(s): \"{$c['court_name']}\" has reservation records. Set that court to Unavailable instead.";
            }
            if ($c['events'] > 0) {
                return "Cannot reduce to $target court(s): \"{$c['court_name']}\" is used by an Open Play tournament. Set that court to Unavailable instead.";
            }
        }
        $del = $pdo->prepare("DELETE FROM courts WHERE id = ? AND venue_id = ?");
        foreach ($remove as $c) {
            $del->execute([$c['id'], $venueId]);
        }
    }
    return '';
}

// Rename / set the status of ONE court. $venueId limits the change to that venue's courts.
function update_court($venueId, $courtId, $name, $status)
{
    global $pdo;

    $name = trim($name);
    if (!row("SELECT id FROM courts WHERE id = ? AND venue_id = ?", [$courtId, $venueId])) {
        return 'Court not found.';
    }
    if ($name === '' || mb_strlen($name) > 100) {
        return 'Please enter the court name.';
    }
    if (!in_array($status, ['available', 'unavailable'], true)) {
        return 'Invalid court status.';
    }
    if (scalar("SELECT COUNT(*) FROM courts WHERE venue_id = ? AND court_name = ? AND id <> ?", [$venueId, $name, $courtId])) {
        return "Another court is already named \"$name\".";
    }

    $pdo->prepare("UPDATE courts SET court_name = ?, status = ? WHERE id = ? AND venue_id = ?")
        ->execute([$name, $status, $courtId, $venueId]);
    return '';
}

function venue_courts($venueId)
{
    return rows(
        "SELECT c.*, (SELECT COUNT(*) FROM reservations r WHERE r.court_id = c.id) AS res
         FROM courts c
         WHERE c.venue_id = ?
         ORDER BY c.id",
        [$venueId]
    );
}


// ---------- Suspension (Main Admin only) ----------

// Suspend / activate ONE venue. Only venues.system_status of that venue changes: the owner's other venues,
// courts, reservations, tournaments, payments and the account are never touched or deleted.
function set_venue_system_status($venueId, $status)
{
    global $pdo;

    if (!in_array($status, ['active', 'suspended'], true)) {
        return false;
    }
    $q = $pdo->prepare("UPDATE venues SET system_status = ? WHERE id = ?");
    $q->execute([$status, $venueId]);
    return true;
}


// ---------- Owner: add / edit a venue ----------

// Saves the logo / cover chosen in a venue form BEFORE anything is written to the database,
// so an invalid photo stops the whole save. Returns [['profile_image' => path|null, 'cover_image' => ...], errors].
function venue_form_uploads()
{
    $paths = ['profile_image' => null, 'cover_image' => null];
    $errors = [];
    foreach (['profile' => 'profile_image', 'cover' => 'cover_image'] as $kind => $col) {
        $up = save_image_upload($col, $kind);
        if (isset($up['error'])) {
            $errors[$col] = $up['error'];
        } elseif ($up) {
            $paths[$col] = $up['path'];
        }
    }
    if ($errors) {
        array_map('delete_upload', array_filter($paths));     // keep nothing from a failed save
        $paths = ['profile_image' => null, 'cover_image' => null];
    }
    return [$paths, $errors];
}

// Creates a venue owned by $ownerId with its courts (Court 1 … N), in one transaction.
// $v comes from owner_venue_read_input(). Returns [$venueId, $errors].
function create_owner_venue($ownerId, $v)
{
    global $pdo;

    [$img, $errors] = venue_form_uploads();
    if ($errors) {
        return [0, $errors];
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare(
            "INSERT INTO venues
                (owner_id, name, location, description, profile_image, cover_image, day_price, night_price,
                 open_time, close_time, open_24h, max_booking_hours, gcash_name, gcash_number, status, system_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')"
        )->execute([
            $ownerId, $v['name'], $v['location'], $v['description'], $img['profile_image'], $img['cover_image'],
            $v['day_price'], $v['night_price'],
            $v['open_time'], $v['close_time'], $v['open_24h'], $v['max_booking_hours'],
            $v['gcash_name'], $v['gcash_number'], $v['status'],
        ]);
        $venueId = (int)$pdo->lastInsertId();
        set_court_count($venueId, $v['number_of_courts']);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        array_map('delete_upload', array_filter($img));
        throw $ex;
    }
    return [$venueId, []];
}

// Updates ONE venue of this owner: information, prices, hours, GCash, number of courts, publication and photos.
// $venue = the owned_venue() row (already checked), $v = owner_venue_read_input(). Returns $errors (empty = saved).
// Existing reservations keep the price they were booked with.
function update_owner_venue($venue, $v)
{
    global $pdo;
    $id = (int)$venue['id'];

    [$img, $errors] = venue_form_uploads();
    if ($errors) {
        return $errors;
    }

    try {
        $pdo->beginTransaction();
        // owner_id and system_status are NOT in this query: an owner can never move a venue or lift a suspension.
        $pdo->prepare(
            "UPDATE venues
             SET name = ?, location = ?, description = ?, day_price = ?, night_price = ?,
                 open_time = ?, close_time = ?, open_24h = ?, max_booking_hours = ?,
                 gcash_name = ?, gcash_number = ?, status = ?
             WHERE id = ?"
        )->execute([
            $v['name'], $v['location'], $v['description'], $v['day_price'], $v['night_price'],
            $v['open_time'], $v['close_time'], $v['open_24h'], $v['max_booking_hours'],
            $v['gcash_name'], $v['gcash_number'], $v['status'], $id,
        ]);

        $courtErr = set_court_count($id, $v['number_of_courts']);
        if ($courtErr) {
            $pdo->rollBack();
            array_map('delete_upload', array_filter($img));
            return ['number_of_courts' => $courtErr];
        }

        // Photos: a new file replaces the old one; "Remove" goes back to the default image
        $old = [];
        foreach ($img as $col => $path) {
            if ($path) {
                $pdo->prepare("UPDATE venues SET $col = ? WHERE id = ?")->execute([$path, $id]);
                $old[] = $venue[$col];
            } elseif (!empty($_POST['remove_' . $col]) && $venue[$col]) {
                $pdo->prepare("UPDATE venues SET $col = NULL WHERE id = ?")->execute([$id]);
                $old[] = $venue[$col];
            }
        }
        $pdo->commit();
        array_map('delete_upload', array_filter($old));
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        array_map('delete_upload', array_filter($img));
        throw $ex;
    }
    return [];
}

// Publish / unpublish ONE venue of this owner. A suspended venue cannot be changed by its owner.
function set_venue_publication($venue, $publish)
{
    global $pdo;
    if ($venue['system_status'] === 'suspended') {
        return 'This pickleball court is suspended by the Main Admin, so it cannot be published or unpublished.';
    }
    $pdo->prepare("UPDATE venues SET status = ? WHERE id = ?")
        ->execute([$publish ? 'available' : 'unavailable', $venue['id']]);
    return '';
}
