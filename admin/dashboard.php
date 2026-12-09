<?php
// =====================================================================================
// Main Admin dashboard: users, pickleball courts and this month's system fee.
// =====================================================================================
require '../config.php';
require '../includes/layout.php';
require_admin();

$month = this_month();

$totalUsers  = (int)scalar("SELECT COUNT(*) FROM users WHERE role = 'user'");
$totalCourts = (int)scalar("SELECT COUNT(*) FROM venues");

// A pickleball court (venue) is "paid" when it has a Paid monthly system payment for the current month
$paidCourts = (int)scalar(
    "SELECT COUNT(*)
     FROM venues v
     WHERE EXISTS (SELECT 1 FROM venue_payments p WHERE p.venue_id = v.id AND p.payment_month = ? AND p.status = 'paid')",
    [$month]
);
$unpaidCourts = $totalCourts - $paidCourts;

// Venues that still owe this month's fee
$unpaid = rows(
    "SELECT v.id, v.name, v.location, v.system_status, ca.name admin_name,
            (SELECT COUNT(*) FROM courts c WHERE c.venue_id = v.id) courts
     FROM venues v
     LEFT JOIN users ca ON ca.id = v.owner_id
     WHERE NOT EXISTS (SELECT 1 FROM venue_payments p WHERE p.venue_id = v.id AND p.payment_month = ? AND p.status = 'paid')
     ORDER BY v.name",
    [$month]
);

// Latest reservations across all venues
$recent = rows(
    "SELECT r.id, r.reservation_date, r.start_time, r.end_time, r.end_at, r.status, pl.name player, c.court_name, v.name venue_name
     FROM reservations r
     JOIN users pl ON pl.id = r.user_id
     JOIN courts c ON c.id = r.court_id
     JOIN venues v ON v.id = c.venue_id
     ORDER BY r.submitted_at DESC, r.id DESC
     LIMIT 6"
);

page_start('Dashboard', 'dashboard', null, 'Welcome back, ' . e($_SESSION['user']['name']) . '. Here is how the system looks for <b>' . e(fmt_month($month)) . '</b>.',
    '<a class="btn" href="courts.php?add=1">' . icon('plus') . 'Add Pickleball Court</a>');
?>

<div class="cards">
  <div class="stat plain"><?= icon('users') ?><b><?= $totalUsers ?></b><span>Total Users</span></div>
  <div class="stat plain"><?= icon('court') ?><b><?= $totalCourts ?></b><span>Total Pickleball Courts</span></div>
  <div class="stat paid"><?= icon('check-circle') ?><b><?= $paidCourts ?></b><span>Total Pickleball Courts Paid</span></div>
  <div class="stat unpaid"><?= icon('alert') ?><b><?= $unpaidCourts ?></b><span>Total Pickleball Courts Unpaid</span></div>
</div>

<?php if (!admin_gcash()): ?>
  <?= alert_html('Add your GCash account on <a href="settings.php">Settings</a> so Court Admins know where to pay the monthly system fee.', 'info', false, true) ?>
<?php endif; ?>

<div class="cols">
  <div class="panel">
    <div class="head">
      <h2>Unpaid system fee, <?= e(fmt_month($month)) ?></h2>
      <a class="btn out sm" href="courts.php">All courts</a>
    </div>
    <div class="tw">
      <table>
        <thead><tr><th>Pickleball court</th><th>Courts</th><th>System</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($unpaid as $v): ?>
            <tr>
              <td><b><?= e($v['name']) ?></b><br><small class="muted"><?= e($v['admin_name'] ?? 'No Court Admin') ?></small></td>
              <td><?= (int)$v['courts'] ?></td>
              <td><?= badge($v['system_status']) ?></td>
              <td class="actions"><a class="btn sm out" href="court.php?id=<?= (int)$v['id'] ?>">Manage</a></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$unpaid) echo empty_row(4, $totalCourts ? 'Every pickleball court has paid for this month.' : 'No pickleball courts yet.'); ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="panel">
    <div class="head">
      <h2>Latest reservations</h2>
      <a class="btn out sm" href="reservations.php">All reservations</a>
    </div>
    <div class="tw">
      <table>
        <thead><tr><th>Player</th><th>Court</th><th>Date</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($recent as $r): ?>
            <tr>
              <td><b><?= e($r['player']) ?></b><br><small class="muted"><?= res_code($r['id']) ?></small></td>
              <td><?= e($r['venue_name']) ?><br><small class="muted"><?= e($r['court_name']) ?></small></td>
              <td><?= fmt_d($r['reservation_date']) ?><br><small class="muted"><?= fmt_span($r) ?></small></td>
              <td><?= badge($r['status']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$recent) echo empty_row(4, 'No reservations yet.'); ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php page_end();
