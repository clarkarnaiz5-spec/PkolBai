<?php
// =====================================================================================
// Open Play (Court Admin): this venue's tournaments and the form that creates a new one.
// Every query is limited to the venue of the logged-in Court Admin.
// Events organized by players at this venue are listed read-only at the bottom: their organizer
// manages them, and their court booking appears on Reservations like any other booking.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
$venueId = require_court_admin();

$suspended = venue_is_suspended();
$v = row("SELECT * FROM venues WHERE id = ?", [$venueId]);
$courts = rows("SELECT id, court_name, status FROM courts WHERE venue_id = ? ORDER BY id", [$venueId]);
$err = '';
$in = [];


// =====================================================================================
// Create / quick actions
// =====================================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        if ($suspended) {
            $err = 'Your venue is suspended. You cannot create tournaments until the Main Admin activates it again.';
        } else {
            [$in, $err] = tournament_read_input($_POST, $v);
            if (!$err) {
                [$newId, $err] = save_tournament($venueId, $in);
                if (!$err) {
                    flash('Tournament ' . tournament_code($newId) . ' created. Registration is open for players.');
                    redirect("tournament.php?id=$newId");
                }
            }
        }
    } elseif (in_array($action, ['open', 'close'], true)) {
        [$msg, $type] = tournament_admin_action($venueId, (int)($_POST['id'] ?? 0), $action);
        flash($msg, $type);
        redirect('tournaments.php?' . http_build_query(['show' => $_POST['show'] ?? 'upcoming']));
    }
}


// =====================================================================================
// List
// =====================================================================================
$show = $_GET['show'] ?? 'upcoming';
$filters = [
    'upcoming'  => "t.status = 'scheduled' AND t.end_at > NOW()",
    'past'      => "t.status = 'scheduled' AND t.end_at <= NOW()",
    'cancelled' => "t.status = 'cancelled'",
    'all'       => '1 = 1',
];
if (!isset($filters[$show])) {
    $show = 'upcoming';
}
$order = $show === 'upcoming' ? 't.start_at ASC' : 't.start_at DESC';

$list = rows(
    TOURNAMENT_SELECT_SQL . " WHERE t.venue_id = ? AND t.organizer_id IS NULL AND {$filters[$show]} ORDER BY $order, t.id DESC",
    [$venueId]
);

// Upcoming events organized by players on this venue's courts (read-only here)
$playerEvents = rows(
    TOURNAMENT_SELECT_SQL . "
     WHERE t.venue_id = ? AND t.organizer_id IS NOT NULL AND t.status = 'scheduled' AND t.end_at > NOW()
     ORDER BY t.start_at",
    [$venueId]
);

$counts = row(
    "SELECT
        SUM(t.status = 'scheduled' AND t.end_at > NOW()) AS upcoming,
        (SELECT COUNT(*) FROM tournament_registrations tr JOIN tournaments x ON x.id = tr.tournament_id
          WHERE x.venue_id = ? AND x.organizer_id IS NULL AND x.status = 'scheduled' AND x.end_at > NOW()
            AND tr.status = 'registered') AS players,
        (SELECT COUNT(*) FROM tournament_registrations tr JOIN tournaments x ON x.id = tr.tournament_id
          WHERE x.venue_id = ? AND x.organizer_id IS NULL AND tr.status = 'registered'
            AND tr.payment_status = 'unpaid' AND tr.amount > 0) AS unpaid
     FROM tournaments t
     WHERE t.venue_id = ? AND t.organizer_id IS NULL",
    [$venueId, $venueId, $venueId]
);

page_start('Open Play', 'tournaments', 'Open Play Tournaments', 'Create open play tournaments at ' . e($v['name']) . ' and manage player registrations.',
    $suspended ? '' : '<button type="button" class="btn" data-modal-open="newTournament">' . icon('plus') . 'Create Tournament</button>');
?>

<div class="cards">
  <div class="stat plain"><?= icon('trophy') ?><b><?= (int)$counts['upcoming'] ?></b><span>Upcoming tournaments</span></div>
  <div class="stat"><?= icon('users') ?><b><?= (int)$counts['players'] ?></b><span>Registered players (upcoming)</span></div>
  <div class="stat unpaid"><?= icon('alert') ?><b><?= (int)$counts['unpaid'] ?></b><span>Registrations unpaid</span></div>
</div>

<?php if ($suspended): ?>
  <?= alert_html('Creating and reopening tournaments is disabled while this court is suspended. You can still manage existing registrations.', 'warn') ?>
<?php endif; ?>

<div class="tabs" role="tablist" aria-label="Show tournaments">
  <?php foreach (['upcoming' => 'Upcoming', 'past' => 'Past', 'cancelled' => 'Cancelled', 'all' => 'All'] as $k => $label): ?>
    <a href="?show=<?= $k ?>" role="tab" aria-selected="<?= $show === $k ? 'true' : 'false' ?>" class="<?= $show === $k ? 'on' : '' ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>

<div class="panel">
  <div class="tw">
    <table>
      <thead>
        <tr>
          <th>Tournament</th>
          <th>Date and time</th>
          <th>Courts</th>
          <th>Fee</th>
          <th>Players</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($list as $t): ?>
          <?php $editable = tournament_editable($t); ?>
          <tr>
            <td>
              <b><a href="tournament.php?id=<?= (int)$t['id'] ?>"><?= e($t['name']) ?></a></b><br>
              <small class="muted"><?= tournament_code($t['id']) ?></small>
            </td>
            <td>
              <?= fmt_d($t['tournament_date']) ?><br>
              <small class="muted"><?= tournament_span($t) ?></small>
            </td>
            <td><?= e(implode(', ', array_column(tournament_court_list($t['id']), 'court_name'))) ?></td>
            <td><?= (float)$t['registration_fee'] > 0 ? money($t['registration_fee']) : 'Free' ?></td>
            <td><b><?= (int)$t['registered'] ?></b> / <?= (int)$t['max_participants'] ?></td>
            <td><?= tournament_admin_badge($t) ?></td>
            <td class="actions">
              <div class="act-wrap">
                <a class="btn sm out" href="tournament.php?id=<?= (int)$t['id'] ?>"><?= icon('users') ?>Manage</a>
                <?php if ($editable && $t['registration_status'] === 'open'): ?>
                  <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="close">
                    <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                    <input type="hidden" name="show" value="<?= e($show) ?>">
                    <button class="btn sm out">Close registration</button>
                  </form>
                <?php elseif ($editable && !$suspended): ?>
                  <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="open">
                    <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                    <input type="hidden" name="show" value="<?= e($show) ?>">
                    <button class="btn sm">Open registration</button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$list) echo empty_row(7, $show === 'upcoming' ? 'No upcoming tournaments. Use “Create Tournament” above to add one.' : 'No tournaments here.'); ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Player-organized events (read-only) -->
<div class="panel">
  <div class="head">
    <h2>Open Play organized by players</h2>
    <span class="muted">Booked like normal reservations; the organizer manages players and fees</span>
  </div>
  <div class="tw">
    <table>
      <thead>
        <tr>
          <th>Event</th>
          <th>Organizer</th>
          <th>Date and time</th>
          <th>Court</th>
          <th>Court booking</th>
          <th>Players</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($playerEvents as $t): ?>
          <tr>
            <td><b><?= e($t['name']) ?></b><br><small class="muted"><?= tournament_code($t['id']) ?> · <?= e(skill_label($t['skill_level'])) ?></small></td>
            <td><?= e($t['organizer_name']) ?></td>
            <td><?= fmt_d($t['tournament_date']) ?><br><small class="muted"><?= tournament_span($t) ?></small></td>
            <td><?= e(implode(', ', array_column(tournament_court_list($t['id']), 'court_name'))) ?></td>
            <td><a href="reservations.php?q=<?= urlencode($t['organizer_name']) ?>"><?= res_code($t['reservation_id']) ?></a></td>
            <td><b><?= (int)$t['registered'] ?></b> / <?= (int)$t['max_participants'] ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$playerEvents) echo empty_row(6, 'No upcoming events organized by players at your venue.'); ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (!$suspended): ?>
  <?php modal_begin('newTournament', 'Create Open Play Tournament', [
      'size' => 'lg',
      'open' => $err || isset($_GET['add']),
      'sub'  => 'Opening hours of ' . e($v['name']) . ': ' . e(hours_text($v)) . '. Registration opens right away; you can close it at any time.',
  ]); ?>
    <input type="hidden" name="action" value="create">
    <?php if ($err): ?><?= alert_html($err, 'error') ?><?php endif; ?>
    <?= tournament_fields($in ?: ['courts' => array_column(array_filter($courts, fn($c) => $c['status'] === 'available'), 'id')], $courts) ?>
  <?php modal_finish('Create tournament'); ?>
<?php endif; ?>

<?php page_end();
