<?php
// =====================================================================================
// Read-only list of all player reservations. The Admin does not create or edit reservations.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_admin();

// ---- Filters ----
$q    = trim($_GET['q'] ?? '');
$st   = $_GET['status'] ?? '';
$date = $_GET['date'] ?? '';
$vid  = (int)($_GET['venue'] ?? 0);

$where = '1=1';
$p = [];
if ($q !== '') {
    $where .= " AND (pl.name LIKE ? OR pl.email LIKE ? OR c.court_name LIKE ? OR v.name LIKE ?)";
    array_push($p, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($vid) {
    $where .= " AND v.id = ?";
    $p[] = $vid;
}
if (in_array($st, ['reserved', 'completed', 'cancelled'], true)) {
    $where .= " AND r.status = ?";
    $p[] = $st;
}
if ($date !== '' && valid_date($date)) {
    $where .= " AND r.reservation_date = ?";
    $p[] = $date;
}

$from = "FROM reservations r
         JOIN users pl ON pl.id = r.user_id
         JOIN courts c ON c.id = r.court_id
         JOIN venues v ON v.id = c.venue_id
         WHERE $where";
$pg = paginate(scalar("SELECT COUNT(*) $from", $p), 20);
$list = rows(
    "SELECT r.*, pl.name player, c.court_name, v.name venue_name,
            (SELECT te.name FROM tournaments te WHERE te.reservation_id = r.id) AS event_name
     $from
     ORDER BY r.reservation_date DESC, r.start_time DESC, r.id DESC
     LIMIT {$pg['limit']} OFFSET {$pg['offset']}",
    $p
);

$venues = rows("SELECT id, name FROM venues ORDER BY name");
$filtered = $q !== '' || $st !== '' || $date !== '' || $vid;

page_start('Reservations', 'reservations', null, 'Every player reservation, read-only. Court Admins manage payments and cancellations.');
?>

<form class="filters" method="get" role="search">
  <div class="search">
    <?= icon('search') ?>
    <input type="search" name="q" aria-label="Search" placeholder="Search player, pickleball court or court" value="<?= e($q) ?>">
  </div>
  <select name="venue" aria-label="Pickleball court">
    <option value="">All pickleball courts</option>
    <?php foreach ($venues as $v): ?>
      <option value="<?= (int)$v['id'] ?>" <?= $vid === (int)$v['id'] ? 'selected' : '' ?>><?= e($v['name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="status" aria-label="Status">
    <option value="">All statuses</option>
    <?php foreach (['reserved', 'completed', 'cancelled'] as $s): ?>
      <option value="<?= $s ?>" <?= $st === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
    <?php endforeach; ?>
  </select>
  <input type="date" name="date" aria-label="Date" value="<?= e($date) ?>">
  <button class="btn out"><?= icon('filter') ?>Filter</button>
  <a class="btn ghost" href="reservations.php">Reset</a>
</form>

<div class="panel">
  <div class="tw">
    <table>
      <thead>
        <tr>
          <th>Ref</th>
          <th>Player</th>
          <th>Pickleball court</th>
          <th>Court</th>
          <th>Date</th>
          <th>Time</th>
          <th>Total</th>
          <th>Payment</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($list as $r): ?>
          <tr>
            <td><b><?= res_code($r['id']) ?></b></td>
            <td><?= e($r['player']) ?></td>
            <td><b><?= e($r['venue_name']) ?></b></td>
            <td>
              <?= e($r['court_name']) ?>
              <?php if ($r['event_name']): ?>
                <br><small class="muted">Open Play: <?= e($r['event_name']) ?></small>
              <?php endif; ?>
            </td>
            <td><?= fmt_d($r['reservation_date']) ?></td>
            <td><?= fmt_span($r) ?></td>
            <td><?= money($r['total_amount']) ?></td>
            <td><?= badge($r['payment_status']) ?></td>
            <td><?= badge($r['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$list) echo empty_row(9, $filtered ? 'No reservations match these filters.' : 'No reservations yet.'); ?>
      </tbody>
    </table>
  </div>
  <?= pager($pg) ?>
</div>

<?php page_end();
