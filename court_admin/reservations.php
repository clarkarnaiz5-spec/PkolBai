<?php
// =====================================================================================
// Reservations of the CURRENT venue's courts only (the venue chosen in the sidebar switcher). The Court Admin can mark them Paid / Unpaid or cancel them.
// GCash reservations show the player's reference number and screenshot so the payment can be verified.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
$venueId = require_court_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    court_admin_reservation_action($venueId);
    redirect('reservations.php?' . http_build_query(array_filter([
        'q'      => $_POST['q'] ?? '',
        'status' => $_POST['f'] ?? '',
        'court'  => $_POST['c'] ?? '',
        'pay'    => $_POST['p'] ?? '',
        'page'   => $_POST['page'] ?? '',
    ])));
}

// ---- Filters ----
$q   = trim($_GET['q'] ?? '');
$st  = $_GET['status'] ?? '';
$cid = (int)($_GET['court'] ?? 0);
$pay = $_GET['pay'] ?? '';

$where = 'c.venue_id = ?';
$p = [$venueId];
if ($q !== '') {
    $where .= " AND (pl.name LIKE ? OR c.court_name LIKE ?)";
    array_push($p, "%$q%", "%$q%");
}
if (in_array($st, ['reserved', 'completed', 'cancelled'], true)) {
    $where .= " AND r.status = ?";
    $p[] = $st;
}
if ($cid) {
    $where .= " AND c.id = ?";
    $p[] = $cid;
}
if ($pay === 'paid' || $pay === 'unpaid') {
    $where .= " AND r.payment_status = ?";
    $p[] = $pay;
} elseif ($pay === 'pending') {
    $where .= " AND r.payment_status = 'unpaid' AND r.payment_method = 'gcash'
                AND (r.payment_reference IS NOT NULL OR r.payment_proof IS NOT NULL)";
}

$from = "FROM reservations r
         JOIN users pl ON pl.id = r.user_id
         JOIN courts c ON c.id = r.court_id
         WHERE $where";
$total = (int)scalar("SELECT COUNT(*) $from", $p);
$pg = paginate($total, 20);
$list = rows(
    "SELECT r.*, pl.name player, pl.contact_number player_contact, c.court_name,
            (SELECT te.name FROM tournaments te WHERE te.reservation_id = r.id) AS event_name
     $from
     ORDER BY r.reservation_date DESC, r.start_time DESC, r.id DESC
     LIMIT {$pg['limit']} OFFSET {$pg['offset']}",
    $p
);
$courts = rows("SELECT id, court_name FROM courts WHERE venue_id = ? ORDER BY id", [$venueId]);
$filtered = $q !== '' || $st !== '' || $cid || $pay !== '';

page_start('Reservations', 'reservations', null, 'Bookings at ' . e($_SESSION['user']['venue_name']) . '. Check GCash references, then mark payments once received.');
?>

<form class="filters" method="get" role="search">
  <div class="search">
    <?= icon('search') ?>
    <input type="search" name="q" aria-label="Search" placeholder="Search player or court" value="<?= e($q) ?>">
  </div>
  <select name="court" aria-label="Court">
    <option value="">All courts</option>
    <?php foreach ($courts as $c): ?>
      <option value="<?= (int)$c['id'] ?>" <?= $cid === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['court_name']) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="status" aria-label="Status">
    <option value="">All statuses</option>
    <?php foreach (['reserved', 'completed', 'cancelled'] as $s): ?>
      <option value="<?= $s ?>" <?= $st === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
    <?php endforeach; ?>
  </select>
  <select name="pay" aria-label="Payment">
    <option value="">All payments</option>
    <?php foreach (['pending' => 'Pending verification', 'unpaid' => 'Unpaid', 'paid' => 'Paid'] as $k => $label): ?>
      <option value="<?= $k ?>" <?= $pay === $k ? 'selected' : '' ?>><?= $label ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn out"><?= icon('filter') ?>Filter</button>
  <a class="btn ghost" href="reservations.php">Reset</a>
</form>

<div class="panel">
  <div class="tw">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Player</th>
          <th>Court</th>
          <th>Date</th>
          <th>Time</th>
          <th>Total</th>
          <th>Method</th>
          <th>Payment</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($list as $r): ?>
          <?php
          $hid = csrf_field()
              . '<input type="hidden" name="id" value="' . (int)$r['id'] . '">'
              . '<input type="hidden" name="q" value="' . e($q) . '">'
              . '<input type="hidden" name="f" value="' . e($st) . '">'
              . '<input type="hidden" name="c" value="' . ($cid ?: '') . '">'
              . '<input type="hidden" name="p" value="' . e($pay) . '">'
              . '<input type="hidden" name="page" value="' . $pg['page'] . '">';
          ?>
          <tr>
            <td><b><?= res_code($r['id']) ?></b></td>
            <td>
              <b><?= e($r['player']) ?></b><br>
              <small class="muted"><?= e($r['player_contact']) ?></small>
            </td>
            <td>
              <?= e($r['court_name']) ?>
              <?php if ($r['event_name']): ?>
                <br><small class="muted"><?= icon('trophy') ?>Open Play: <?= e($r['event_name']) ?></small>
              <?php endif; ?>
            </td>
            <td><?= fmt_d($r['reservation_date']) ?></td>
            <td>
              <?= fmt_span($r) ?><br>
              <small class="muted"><?= hrs($r['duration_hours']) ?> · <?= day_night_label($r['day_hours'], $r['night_hours']) ?></small>
            </td>
            <td><b><?= money($r['total_amount']) ?></b></td>
            <td><?= payment_details_html($r, 'court_admin', 'reservation') ?></td>
            <td><?= payment_badge($r) ?></td>
            <td><?= badge($r['status']) ?></td>
            <td class="actions">
              <?php if ($r['status'] !== 'cancelled'): ?>
                <?php $to = $r['payment_status'] === 'paid' ? 'unpaid' : 'paid'; ?>
                <div class="act-row">
                  <form method="post"<?= $to === 'paid' && $r['payment_method'] === 'gcash' ? ' data-confirm="Mark ' . res_code($r['id']) . ' as Paid? Check that ' . e(money($r['total_amount'])) . ' arrived in your GCash' . ($r['payment_reference'] ? ' (ref ' . e($r['payment_reference']) . ')' : '') . ' first."' : '' ?>>
                    <?= $hid ?>
                    <button name="payment" value="<?= $to ?>" class="btn sm <?= $to === 'paid' ? '' : 'out' ?>"><?= $to === 'paid' ? icon('check') : '' ?>Mark <?= ucfirst($to) ?></button>
                  </form>
                  <?php if ($r['status'] === 'reserved'): ?>
                    <?= action_menu(
                        '<form method="post" data-confirm="' . e('Cancel reservation ' . res_code($r['id']) . ' for ' . $r['player'] . '? The time becomes free for other players. This cannot be undone.') . '">'
                        . $hid . '<button name="status" value="cancelled" class="menu-item red" role="menuitem">' . icon('x') . 'Cancel reservation</button></form>',
                        'More actions for ' . res_code($r['id'])
                    ) ?>
                  <?php endif; ?>
                </div>
              <?php else: ?>
                <small class="muted">No actions</small>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$list) echo empty_row(10, $filtered ? 'No reservations match these filters.' : 'No reservations yet. They appear here as soon as players book your courts.'); ?>
      </tbody>
    </table>
  </div>
  <?= pager($pg, $total) ?>
</div>

<?php page_end();
